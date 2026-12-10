<?php
declare(strict_types=1);

/**
 * Chat nội bộ: phòng toàn công ty, phòng theo phòng ban, nhóm tự tạo, nhắn riêng 1-1.
 * Tin nhắn lưu MySQL; trình duyệt hỏi tin mới mỗi vài giây (không cần máy chủ websocket).
 */
final class Chat
{
    /** Tạo phòng mặc định còn thiếu: Toàn công ty + mỗi phòng ban một phòng. */
    public static function ensureDefaults(): void
    {
        $pdo = Records::pdo();
        if (!(int) $pdo->query("SELECT COUNT(*) FROM ka_chat_rooms WHERE kind = 'all'")->fetchColumn()) {
            $pdo->exec("INSERT INTO ka_chat_rooms (name, kind, topic) VALUES ('Toàn công ty', 'all', 'Thông báo và trao đổi chung toàn tập đoàn')");
        }
        $pdo->exec("INSERT INTO ka_chat_rooms (name, kind, department_id, topic)
            SELECT d.name, 'dept', d.id, d.note FROM ka_departments d
            WHERE NOT EXISTS (SELECT 1 FROM ka_chat_rooms r WHERE r.kind = 'dept' AND r.department_id = d.id)");
    }

    /** Điều kiện SQL: các phòng người này được xem. */
    private static function visibleSql(): array
    {
        $me = Perm::me();
        if (Perm::isManager()) {
            // Quản lý thấy mọi phòng chung / phòng ban; nhóm & tin riêng chỉ khi là thành viên
            return ["(r.kind IN ('all','dept') OR r.members LIKE ?)", ['%,' . $me['username'] . ',%']];
        }
        return ["(r.kind = 'all' OR (r.kind = 'dept' AND r.department_id = ?) OR r.members LIKE ?)", [(int) $me['department_id'], '%,' . $me['username'] . ',%']];
    }

    public static function rooms(): array
    {
        self::ensureDefaults();
        $me = Perm::me()['username'];
        [$w, $p] = self::visibleSql();
        $rows = Records::query("SELECT r.*,
                (SELECT m.body FROM ka_chat_messages m WHERE m.room_id = r.id ORDER BY m.id DESC LIMIT 1) AS last_body,
                (SELECT m.username FROM ka_chat_messages m WHERE m.room_id = r.id ORDER BY m.id DESC LIMIT 1) AS last_user,
                (SELECT COUNT(*) FROM ka_chat_messages m WHERE m.room_id = r.id AND m.id > COALESCE((SELECT x.last_id FROM ka_chat_reads x WHERE x.room_id = r.id AND x.username = ?), 0) AND m.username <> ?) AS unread
            FROM ka_chat_rooms r WHERE $w ORDER BY r.kind = 'all' DESC, COALESCE(r.last_at, r.created_at) DESC", array_merge([$me, $me], $p));
        $names = Users::names();
        foreach ($rows as &$r) {
            $r['title'] = $r['name'];
            if ($r['kind'] === 'dm') {
                $other = array_values(array_diff(array_filter(explode(',', (string) $r['members'])), [$me]))[0] ?? $me;
                $r['title'] = $names[$other] ?? $other;
                $r['other'] = $other;
            }
            $r['last_name'] = $r['last_user'] ? ($names[$r['last_user']] ?? $r['last_user']) : '';
        }
        return $rows;
    }

    public static function room(int $id): ?array
    {
        foreach (self::rooms() as $r) {
            if ((int) $r['id'] === $id) {
                return $r;
            }
        }
        return null;
    }

    public static function members(array $room): array
    {
        $all = Users::all(true);
        return match ($room['kind']) {
            'all' => $all,
            'dept' => array_values(array_filter($all, static fn ($u) => (int) $u['department_id'] === (int) $room['department_id'] || $u['level'] !== 'staff')),
            default => array_values(array_filter($all, static fn ($u) => str_contains((string) $room['members'], ',' . $u['username'] . ','))),
        };
    }

    public static function messages(int $roomId, int $after = 0, int $limit = 80): array
    {
        $rows = Records::query('SELECT * FROM (SELECT id, username, body, file, created_at FROM ka_chat_messages WHERE room_id = ? AND id > ? ORDER BY id DESC LIMIT ' . $limit . ') x ORDER BY id', [$roomId, $after]);
        $names = Users::names();
        $me = Perm::me()['username'];
        $out = [];
        foreach ($rows as $m) {
            $out[] = ['id' => (int) $m['id'], 'user' => $names[$m['username']] ?? $m['username'], 'me' => $m['username'] === $me,
                'body' => $m['body'], 'file' => $m['file'] ? basename($m['file']) : null,
                'time' => date('d/m/Y') === date('d/m/Y', strtotime($m['created_at'])) ? date('H:i', strtotime($m['created_at'])) : date('d/m H:i', strtotime($m['created_at']))];
        }
        if ($out) {
            Records::pdo()->prepare('INSERT INTO ka_chat_reads (room_id, username, last_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE last_id = GREATEST(last_id, VALUES(last_id))')
                ->execute([$roomId, $me, end($out)['id']]);
        }
        return $out;
    }

    public static function send(int $roomId, string $body, ?string $file = null): void
    {
        $pdo = Records::pdo();
        $pdo->prepare('INSERT INTO ka_chat_messages (room_id, username, body, file) VALUES (?, ?, ?, ?)')
            ->execute([$roomId, Perm::me()['username'], mb_substr($body, 0, 4000), $file]);
        $pdo->prepare('UPDATE ka_chat_rooms SET last_at = NOW() WHERE id = ?')->execute([$roomId]);
    }

    /** Mở (hoặc tạo) cuộc trò chuyện riêng với một người. */
    public static function dm(string $other): int
    {
        $me = Perm::me()['username'];
        $pair = [$me, $other];
        sort($pair);
        $members = ',' . implode(',', $pair) . ',';
        $id = (int) Records::scalar("SELECT id FROM ka_chat_rooms WHERE kind = 'dm' AND members = ?", [$members]);
        if (!$id) {
            Records::pdo()->prepare("INSERT INTO ka_chat_rooms (name, kind, members, created_by) VALUES ('Tin nhắn riêng', 'dm', ?, ?)")->execute([$members, $me]);
            $id = (int) Records::pdo()->lastInsertId();
        }
        return $id;
    }

    public static function createGroup(string $name, array $usernames, string $topic = ''): int
    {
        $me = Perm::me()['username'];
        $valid = array_intersect(array_unique(array_merge([$me], $usernames)), array_keys(Users::names()));
        Records::pdo()->prepare("INSERT INTO ka_chat_rooms (name, kind, members, topic, created_by) VALUES (?, 'group', ?, ?, ?)")
            ->execute([mb_substr($name, 0, 120), ',' . implode(',', $valid) . ',', mb_substr($topic, 0, 255), $me]);
        return (int) Records::pdo()->lastInsertId();
    }

    public static function unreadTotal(): int
    {
        try {
            return array_sum(array_map(static fn ($r) => (int) $r['unread'], self::rooms()));
        } catch (Throwable) {
            return 0;
        }
    }
}

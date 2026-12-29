<?php
declare(strict_types=1);

/** Thông báo trong hệ thống (chuông trên thanh trên cùng + trang Thông báo). */
final class Notify
{
    /** Đổi hàng loạt: tắt thông báo từng dòng (route gửi 1 tin tổng hợp thay vì N tin). */
    public static bool $mute = false;

    public static function send(string $username, string $icon, string $body, string $link = ''): void
    {
        if (self::$mute) {
            return;
        }
        $body = mb_substr($body, 0, 500);
        try {
            $pdo = Records::pdo();
            if (!$pdo) {
                return;
            }
            // Cùng nội dung, người này chưa đọc, gửi trong 12 giờ qua => đưa tin cũ lên đầu thay vì thêm 1 dòng trùng
            $old = $pdo->prepare('SELECT id FROM ka_notifications WHERE username = ? AND read_at IS NULL AND body = ? AND created_at >= ? ORDER BY id DESC LIMIT 1');
            $old->execute([$username, $body, date('Y-m-d H:i:s', time() - 12 * 3600)]);
            if ($oid = (int) $old->fetchColumn()) {
                $pdo->prepare('UPDATE ka_notifications SET created_at = NOW(), link = ? WHERE id = ?')->execute([$link, $oid]);
                WebPush::queue($username, $oid, $icon, $body);
                return;
            }
            $pdo->prepare('INSERT INTO ka_notifications (username, icon, body, link) VALUES (?, ?, ?, ?)')->execute([$username, $icon, $body, $link]);
            WebPush::queue($username, (int) $pdo->lastInsertId(), $icon, $body);
        } catch (Throwable) {
        }
    }

    /**
     * Tin nhắn mới (chat nội bộ, khách nhắn): mỗi cuộc trò chuyện chỉ giữ 1 thông báo chưa đọc, tin sau thay tin trước
     * và luôn báo lại (khác send(): 2 tin "ok" liền nhau vẫn phải kêu 2 lần).
     */
    public static function message(string $username, string $body, string $link, string $title = 'Tin nhắn mới'): void
    {
        $body = mb_substr($body, 0, 500);
        try {
            $pdo = Records::pdo();
            if (!$pdo) {
                return;
            }
            $pdo->prepare("DELETE FROM ka_notifications WHERE username = ? AND icon = 'chat' AND link = ? AND read_at < ?")->execute([$username, $link, date('Y-m-d H:i:s', time() - 3600)]);
            $pdo->prepare("UPDATE ka_notifications SET read_at = NOW() WHERE username = ? AND read_at IS NULL AND icon = 'chat' AND link = ?")->execute([$username, $link]);
            $pdo->prepare("INSERT INTO ka_notifications (username, icon, body, link) VALUES (?, 'chat', ?, ?)")->execute([$username, $body, $link]);
            WebPush::queue($username, (int) $pdo->lastInsertId(), 'chat', $body, $title, 'ka-tin-' . substr(md5($link), 0, 16));
        } catch (Throwable $e) {
            error_log('Notify::message: ' . $e->getMessage());
        }
    }

    public static function unread(): int
    {
        return (int) Records::scalar('SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND read_at IS NULL', [Perm::me()['username']]);
    }

    public static function latest(int $limit = 8): array
    {
        return Records::query('SELECT * FROM ka_notifications WHERE username = ? ORDER BY id DESC LIMIT ' . max(1, $limit), [Perm::me()['username']]);
    }

    public static function markRead(?int $id = null): void
    {
        $sql = 'UPDATE ka_notifications SET read_at = NOW() WHERE username = ? AND read_at IS NULL' . ($id ? ' AND id = ?' : '');
        Records::pdo()?->prepare($sql)->execute($id ? [Perm::me()['username'], $id] : [Perm::me()['username']]);
    }

    /** Mở thẳng mục (không bấm qua chuông) cũng tính là đã xem các thông báo về mục đó. */
    public static function seen(string $link): void
    {
        try {
            Records::pdo()?->prepare('UPDATE ka_notifications SET read_at = NOW() WHERE username = ? AND read_at IS NULL AND link = ?')->execute([Perm::me()['username'], $link]);
        } catch (Throwable) {
        }
    }

    /**
     * Thông báo chưa đọc mới hơn $after cho khung hiện ngay trên màn hình.
     * $after < 0 (máy này mới mở lần đầu): chỉ lấy việc được giao trong 3 ngày qua, khỏi dội tin cũ.
     * @return list<array{id:int,icon:string,body:string,ago:string,url:string,task:int}>
     */
    public static function fresh(int $after, int $limit = 5): array
    {
        $me = Perm::me()['username'];
        $rows = $after >= 0
            ? Records::query('SELECT * FROM ka_notifications WHERE username = ? AND read_at IS NULL AND id > ? ORDER BY id DESC LIMIT ' . $limit, [$me, $after])
            : Records::query("SELECT * FROM ka_notifications WHERE username = ? AND read_at IS NULL AND icon = 'assign' AND created_at >= ? ORDER BY id DESC LIMIT " . $limit, [$me, date('Y-m-d H:i:s', time() - 3 * 86400)]);
        return self::cards($rows);
    }

    /** Tin nhắn nội bộ chưa đọc trong 24 giờ, mỗi cuộc trò chuyện 1 dòng: khung nhấp nháy ở góc giữ tới khi mở hoặc đóng, kể cả khi chuyển trang. */
    public static function chats(int $limit = 3): array
    {
        return self::cards(Records::query("SELECT * FROM ka_notifications WHERE username = ? AND read_at IS NULL AND icon = 'chat' AND link LIKE '%p=chat&%' AND created_at >= ? ORDER BY id DESC LIMIT " . $limit,
            [Perm::me()['username'], date('Y-m-d H:i:s', time() - 86400)]));
    }

    private static function cards(array $rows): array
    {
        return array_map(static function (array $n): array {
            parse_str((string) parse_url((string) $n['link'], PHP_URL_QUERY), $q);
            return ['id' => (int) $n['id'], 'icon' => (string) $n['icon'], 'body' => (string) $n['body'], 'ago' => self::ago((string) $n['created_at']), 'url' => url('thong-bao-mo', ['id' => $n['id']]),
                'task' => $n['icon'] === 'assign' && ($q['e'] ?? '') === 'tasks' ? (int) ($q['id'] ?? 0) : 0,
                'room' => ($q['p'] ?? '') === 'chat' ? (int) ($q['room'] ?? 0) : 0];
        }, $rows);
    }

    /** "5 phút trước", "Hôm qua 14:20"... */
    public static function ago(string $datetime): string
    {
        $t = strtotime($datetime);
        $s = time() - $t;
        return match (true) {
            $s < 60 => 'Vừa xong',
            $s < 3600 => floor($s / 60) . ' phút trước',
            date('Y-m-d', $t) === date('Y-m-d') => floor($s / 3600) . ' giờ trước',
            date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day')) => 'Hôm qua ' . date('H:i', $t),
            default => date('d/m H:i', $t),
        };
    }
}

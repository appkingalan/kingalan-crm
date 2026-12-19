<?php
declare(strict_types=1);

/**
 * Xin dời hạn việc: người làm đề xuất hạn mới + lý do, người giao (hoặc quản lý) đồng ý / không.
 * Lưu trong ka_activity action 'doi-han' (không cần bảng mới): dòng mới nhất bắt đầu "Xin dời hạn" = đang chờ.
 */
final class Extend
{
    private const DONE = ['Hoàn thành', 'Tạm dừng'];

    /** Người đang xem có thể xin dời hạn việc này? (là người làm, việc chưa xong, có người giao khác mình). */
    public static function canAsk(array $t): bool
    {
        $me = (string) Perm::me()['username'];
        return $me !== '' && ($t['assignee'] ?? '') === $me && !in_array($t['status'] ?? '', self::DONE, true)
            && ($t['created_by'] ?? '') !== '' && $t['created_by'] !== $me;
    }

    /** Người đang xem có quyền duyệt đề xuất dời hạn? */
    public static function canDecide(array $t): bool
    {
        $me = (string) Perm::me()['username'];
        return $me !== '' && ($t['assignee'] ?? '') !== $me && (($t['created_by'] ?? '') === $me || Perm::isManager());
    }

    /** Đề xuất đang chờ. @return array{to:string,why:string,by:string,at:string}|null */
    public static function pending(int $id): ?array
    {
        $l = Records::query("SELECT summary, username, created_at FROM ka_activity WHERE action = 'doi-han' AND entity = 'tasks' AND record_id = ? ORDER BY id DESC LIMIT 1", [$id])[0] ?? null;
        if (!$l || !preg_match('~^Xin dời hạn đến (\d{2})/(\d{2})/(\d{4}) (\d{2}:\d{2})(?:: (.*))?$~su', (string) $l['summary'], $m)) {
            return null;
        }
        return ['to' => "$m[3]-$m[2]-$m[1] $m[4]:00", 'why' => (string) ($m[5] ?? ''), 'by' => (string) $l['username'], 'at' => (string) $l['created_at']];
    }

    /** Đề xuất dời hạn đang chờ người này trả lời (việc do họ giao). @return list<array{id:int,title:string,to:string}> */
    public static function waiting(string $u): array
    {
        $rows = Records::query("SELECT t.id, t.title, a.summary FROM ka_activity a
            JOIN (SELECT record_id, MAX(id) mid FROM ka_activity WHERE action = 'doi-han' AND entity = 'tasks' GROUP BY record_id) m ON a.id = m.mid
            JOIN ka_tasks t ON t.id = a.record_id
            WHERE a.summary LIKE 'Xin dời hạn%' AND t.created_by = ? AND t.assignee <> ? AND t.status NOT IN ('Hoàn thành', 'Tạm dừng') ORDER BY a.id", [$u, $u]);
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'to' => (string) $r['summary']], $rows);
    }

    /** Gửi đề xuất. Trả lỗi hoặc null. */
    public static function ask(array $t, string $to, string $why): ?string
    {
        if (!self::canAsk($t)) {
            return 'Bạn không xin dời hạn việc này được.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $to) || ($ts = strtotime(str_replace('T', ' ', $to))) === false) {
            return 'Chọn hạn mới.';
        }
        if ($ts <= time() || (!empty($t['deadline']) && $ts <= strtotime((string) $t['deadline']))) {
            return 'Hạn mới phải sau hạn hiện tại và sau bây giờ.';
        }
        $why = trim(mb_substr(str_replace(["\r", "\n"], ' ', $why), 0, 200));
        if ($why === '') {
            return 'Ghi lý do để người giao dễ đồng ý.';
        }
        $id = (int) $t['id'];
        $text = 'Xin dời hạn đến ' . date('d/m/Y H:i', $ts) . ': ' . $why;
        Records::log('doi-han', 'tasks', $id, $text);
        self::comment($id, $text);
        $me = Perm::me();
        Notify::send((string) $t['created_by'], 'clock', $me['name'] . ' xin dời hạn "' . mb_strimwidth((string) $t['title'], 0, 60, '…') . '" đến ' . date('d/m H:i', $ts) . ': ' . $why, url('ql', ['e' => 'tasks', 'id' => $id]));
        return null;
    }

    /** Đồng ý (đổi hạn) hoặc không. Trả lỗi hoặc null. */
    public static function decide(array $t, bool $ok, string $note = ''): ?string
    {
        $id = (int) $t['id'];
        $p = self::pending($id);
        if (!$p || !self::canDecide($t)) {
            return 'Không có đề xuất dời hạn chờ bạn.';
        }
        $note = trim(mb_substr(str_replace(["\r", "\n"], ' ', $note), 0, 200));
        $when = date('d/m/Y H:i', strtotime($p['to']));
        if ($ok) {
            $err = Records::setField('tasks', $id, 'deadline', $p['to'], 'Đồng ý dời hạn');
            if ($err !== null) {
                return $err;
            }
        }
        $text = ($ok ? 'Đồng ý dời hạn đến ' . $when : 'Không đồng ý dời hạn đến ' . $when) . ($note !== '' ? ': ' . $note : '');
        Records::log('doi-han', 'tasks', $id, $text);
        self::comment($id, $text);
        Notify::send((string) $t['assignee'], $ok ? 'check' : 'clock', Perm::me()['name'] . ' ' . mb_strtolower(mb_substr($text, 0, 1)) . mb_substr($text, 1) . ' · việc "' . mb_strimwidth((string) $t['title'], 0, 60, '…') . '"', url('ql', ['e' => 'tasks', 'id' => $id]));
        return null;
    }

    /** Ghi vào bình luận để cả nhóm thấy (không gửi thêm thông báo bình luận; đã báo riêng). */
    private static function comment(int $id, string $text): void
    {
        Records::pdo()?->prepare('INSERT INTO ka_comments (entity, record_id, username, body) VALUES (?, ?, ?, ?)')
            ->execute(['tasks', $id, (string) Perm::me()['username'], $text]);
    }
}

<?php
declare(strict_types=1);

/**
 * Hạn xử lý yêu cầu hỗ trợ theo mức ưu tiên (tính từ lúc tạo): Khẩn cấp 4 giờ, Cao 8 giờ, Bình thường 24 giờ, Thấp 72 giờ.
 * Cron mỗi lần chạy: yêu cầu quá hạn chưa xử lý => báo người xử lý (chưa giao thì báo quản trị) một lần (ka_settings ticket_late_sent).
 */
final class TicketSla
{
    public const HOURS = ['Khẩn cấp' => 4, 'Cao' => 8, 'Bình thường' => 24, 'Thấp' => 72];

    /** SQL hạn xử lý (dùng trong cột tính toán, bảng alias t). */
    public static function dueSql(string $a = 't'): string
    {
        return "DATE_ADD($a.created_at, INTERVAL CASE $a.priority WHEN 'Khẩn cấp' THEN 4 WHEN 'Cao' THEN 8 WHEN 'Thấp' THEN 72 ELSE 24 END HOUR)";
    }

    /** @return list<array{id:int,title:string,assignee:string,created_by:string,priority:string,status:string,due:string,late_h:int}> */
    public static function late(?int $now = null): array
    {
        $now ??= time();
        $out = [];
        foreach (Records::query('SELECT t.id, t.title, t.assignee, t.created_by, t.priority, t.status, ' . self::dueSql() . " due FROM ka_tickets t
                WHERE t.status <> 'Đã xử lý' HAVING due < ? ORDER BY due", [date('Y-m-d H:i:s', $now)]) as $r) {
            $out[] = ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'assignee' => (string) ($r['assignee'] ?? ''), 'created_by' => (string) ($r['created_by'] ?? ''),
                'priority' => (string) ($r['priority'] ?? ''), 'status' => (string) $r['status'], 'due' => (string) $r['due'], 'late_h' => (int) floor(($now - strtotime((string) $r['due'])) / 3600)];
        }
        return $out;
    }

    /** @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $sent = json_decode((string) Settings::get('ticket_late_sent', ''), true);
        $sent = is_array($sent) ? $sent : [];
        $late = self::late($now);
        $open = array_flip(array_map(static fn ($t) => (string) $t['id'], $late));
        $sent = array_intersect_key($sent, $open); // yêu cầu đã xử lý: bỏ cờ
        $admins = array_column(Records::query("SELECT username FROM users WHERE active = 1 AND level = 'admin'"), 'username');
        $out = [];
        foreach ($late as $t) {
            if (!empty($sent[(string) $t['id']])) {
                continue;
            }
            $sent[(string) $t['id']] = 1;
            $msg = 'Yêu cầu hỗ trợ quá hạn xử lý (' . $t['priority'] . ', hạn ' . date('H:i d/m', strtotime($t['due'])) . '): "' . $t['title'] . '"' . ($t['assignee'] === '' ? ' · chưa giao người xử lý' : '');
            foreach ($t['assignee'] !== '' ? [$t['assignee']] : $admins as $u) {
                Notify::send((string) $u, 'headset', $msg, url('ql', ['e' => 'tickets', 'id' => $t['id']]));
                $out[] = $u . ': ' . $msg;
            }
        }
        Settings::set('ticket_late_sent', $sent ? json_encode($sent) : '');
        return $out;
    }
}

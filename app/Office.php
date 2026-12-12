<?php
/**
 * Trung tâm điều hành (văn phòng 3D): lễ chào cờ + điểm danh thật.
 * Điểm danh lưu vào nhật ký hoạt động (ka_activity, action = 'diem-danh', entity = 'chao-co'),
 * mỗi tài khoản tối đa 1 lần mỗi ngày, nên xem lại được ở trang Nhật ký thao tác.
 */
final class Office
{
    /** Tài khoản đã điểm danh hôm nay: username => 'H:i'. */
    public static function checkins(): array
    {
        if (!Records::ready()) {
            return [];
        }
        try {
            $rows = Records::query("SELECT username, MIN(created_at) t FROM ka_activity WHERE action = 'diem-danh' AND entity = 'chao-co'
                AND created_at >= CURDATE() GROUP BY username");
        } catch (Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['username']] = date('H:i', strtotime((string) $r['t']));
        }
        return $out;
    }

    /** Điểm danh cho tài khoản đang đăng nhập (bỏ qua nếu hôm nay đã điểm danh). */
    public static function checkin(array $user): array
    {
        if (!Records::ready()) {
            return ['ok' => false, 'msg' => 'Chưa kết nối cơ sở dữ liệu, chưa lưu được điểm danh.'];
        }
        $un = (string) ($user['username'] ?? '');
        $have = self::checkins();
        if (isset($have[$un])) {
            return ['ok' => true, 'already' => true, 'time' => $have[$un], 'checkins' => $have];
        }
        $emp = Records::query('SELECT id, code, name FROM ka_employees WHERE username = ? LIMIT 1', [$un])[0] ?? null;
        $who = $emp ? $emp['name'] . ($emp['code'] ? ' (' . $emp['code'] . ')' : '') : (string) ($user['name'] ?? $un);
        Records::log('diem-danh', 'chao-co', $emp ? (int) $emp['id'] : 0, $who . ' điểm danh chào cờ');
        $have = self::checkins();
        return ['ok' => isset($have[$un]), 'already' => false, 'time' => $have[$un] ?? date('H:i'), 'checkins' => $have];
    }

    /** Lịch chào cờ sắp tới (từ Lịch làm việc, tiêu đề có "chào cờ"); null nếu chưa đặt lịch. */
    public static function nextCeremony(): ?array
    {
        if (!Records::ready()) {
            return null;
        }
        try {
            $r = Records::query("SELECT id, title, start_at, location FROM ka_events WHERE title LIKE '%chào cờ%'
                AND start_at >= CURDATE() ORDER BY start_at ASC LIMIT 1")[0] ?? null;
        } catch (Throwable) {
            return null;
        }
        if (!$r) {
            return null;
        }
        $t = strtotime((string) $r['start_at']);
        $days = ['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'];
        $when = date('Y-m-d', $t) === date('Y-m-d') ? 'Hôm nay' : $days[(int) date('w', $t)] . ', ' . date('d/m', $t);
        return ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'time' => date('H:i', $t), 'when' => $when, 'url' => url('ql', ['e' => 'events', 'id' => $r['id']])];
    }
}

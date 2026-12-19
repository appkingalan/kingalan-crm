<?php
declare(strict_types=1);

/**
 * Nhắc lịch sắp tới (cron 10 phút): lịch làm việc trước 30 phút, livestream / booking KOL trước 2 giờ (báo người tạo),
 * và sau khi KOL lên sóng 1 ngày mà chưa nhập kết quả (số đơn / doanh thu) thì nhắc nhập để tính đúng hiệu quả KOL.
 * Đã nhắc lưu ở ka_settings up_sent (khoá => thời điểm), tự dọn sau 7 ngày.
 */
final class Upcoming
{
    /** @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $sent = json_decode((string) Settings::get('up_sent'), true);
        $sent = is_array($sent) ? array_filter($sent, static fn ($t) => (int) $t > $now - 7 * 86400) : [];
        $out = [];
        $fmt = static fn (string $dt) => date('H:i d/m', strtotime($dt));
        $send = static function (string $key, ?string $user, string $icon, string $msg, string $link) use (&$sent, &$out, $now): void {
            if (isset($sent[$key]) || !$user) {
                return;
            }
            $sent[$key] = $now;
            Notify::send($user, $icon, $msg, $link);
            $out[] = $user . ': ' . $msg;
        };
        $win = [date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + 30 * 60)];
        foreach (Records::query('SELECT id, title, start_at, location, created_by FROM ka_events WHERE start_at > ? AND start_at <= ?', $win) as $e) {
            $send('ev:' . $e['id'] . ':' . $e['start_at'], $e['created_by'], 'calendar', 'Sắp tới lúc ' . $fmt($e['start_at']) . ': ' . $e['title'] . ($e['location'] ? ' tại ' . $e['location'] : ''), url('ql', ['e' => 'events', 'id' => $e['id']]));
        }
        $win2 = [date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + 2 * 3600)];
        foreach (Records::query("SELECT b.id, b.title, b.air_at, b.created_by, k.name kol FROM ka_kol_bookings b LEFT JOIN ka_kols k ON k.id = b.kol_id
            WHERE b.air_at > ? AND b.air_at <= ? AND b.status <> 'Đã huỷ'", $win2) as $b) {
            $send('kb:' . $b['id'] . ':' . $b['air_at'], $b['created_by'], 'video', 'KOL ' . ($b['kol'] ?: '') . ' lên sóng lúc ' . $fmt($b['air_at']) . ': ' . $b['title'] . '. Kiểm tra mẫu, link sản phẩm, mã giảm giá.', url('ql', ['e' => 'kol_bookings', 'id' => $b['id']]));
        }
        foreach (Records::query("SELECT c.id, c.name, c.phone, c.interview_at, c.owner, r.position FROM ka_candidates c LEFT JOIN ka_recruitments r ON r.id = c.recruitment_id
            WHERE c.interview_at > ? AND c.interview_at <= ? AND c.stage IN ('Mới', 'Đã liên hệ', 'Hẹn phỏng vấn')", [date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + 3600)]) as $c) {
            $send('pv:' . $c['id'] . ':' . $c['interview_at'], $c['owner'], 'user-plus', 'Phỏng vấn ' . $c['name'] . ($c['position'] ? ' (' . $c['position'] . ')' : '') . ' lúc ' . $fmt($c['interview_at']) . ($c['phone'] ? ' · ' . $c['phone'] : '') . '. Xem CV và ghi đánh giá sau buổi.', url('ql', ['e' => 'candidates', 'id' => $c['id']]));
        }
        // Lên sóng 1–7 ngày trước, chưa có kết quả => nhắc nhập số đơn / doanh thu
        foreach (Records::query("SELECT b.id, b.title, b.air_at, b.created_by, k.name kol FROM ka_kol_bookings b LEFT JOIN ka_kols k ON k.id = b.kol_id
            WHERE b.air_at <= ? AND b.air_at > ? AND b.status NOT IN ('Đã huỷ', 'Hoàn thành') AND COALESCE(b.orders, 0) = 0 AND COALESCE(b.revenue, 0) = 0",
            [date('Y-m-d H:i:s', $now - 86400), date('Y-m-d H:i:s', $now - 7 * 86400)]) as $b) {
            if ((int) date('G', $now) < 8) {
                break; // nhắc trong giờ làm
            }
            $send('kr:' . $b['id'], $b['created_by'], 'chart', 'Nhập kết quả buổi KOL ' . ($b['kol'] ?: '') . ' "' . $b['title'] . '" (' . date('d/m', strtotime($b['air_at'])) . '): số đơn, doanh thu, chuyển Hoàn thành để tính đúng hiệu quả KOL.', url('ql', ['e' => 'kol_bookings', 'id' => $b['id']]));
        }
        Settings::set('up_sent', json_encode($sent));
        return $out;
    }
}

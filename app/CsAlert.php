<?php
declare(strict_types=1);

/**
 * Nhắc trả lời khách: 8h–22h, khách nhắn chờ quá 20 phút chưa ai trả lời (mọi kênh) => báo người trực CSKH
 * (tài khoản có quyền Kinh doanh / TMĐT) và quản lý. Tối đa 1 lần / giờ (ka_settings cs_alert_at), chạy từ cron 10 phút.
 */
final class CsAlert
{
    public const WAIT_MIN = 20;

    /** Hội thoại khách đang chờ (cũ nhất trước). @return list<array{name:string,platform:string,wait:int}> */
    public static function waiting(int $now): array
    {
        $rows = Records::query('SELECT platform, buyer_name, last_time FROM cs_convs WHERE last_from_buyer = 1 AND can_reply = 1 AND last_time BETWEEN ? AND ? ORDER BY last_time ASC LIMIT 50',
            [$now - 6 * 3600, $now - self::WAIT_MIN * 60]);
        return array_map(static fn ($r) => ['name' => (string) $r['buyer_name'], 'platform' => (string) $r['platform'], 'wait' => (int) floor(($now - (int) $r['last_time']) / 60)], $rows);
    }

    /** @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $h = (int) date('G', $now);
        if ($h < 8 || $h >= 22 || $now - (int) Settings::get('cs_alert_at') < 3600) {
            return [];
        }
        try {
            $w = self::waiting($now);
        } catch (Throwable) {
            return []; // chưa bật Tin nhắn khách hàng
        }
        if (!$w) {
            return [];
        }
        Settings::set('cs_alert_at', (string) $now);
        $names = array_slice(array_filter(array_column($w, 'name')), 0, 3);
        $max = $w[0]['wait'];
        $msg = count($w) . ' khách nhắn chờ trả lời hơn ' . self::WAIT_MIN . ' phút (lâu nhất ' . ($max >= 60 ? intdiv($max, 60) . ' giờ ' . ($max % 60) . ' phút' : $max . ' phút') . ')'
            . ($names ? ': ' . implode(', ', $names) . (count($w) > count($names) ? '...' : '') : '') . '. Trả lời sớm để không mất đơn.';
        $sent = 0;
        foreach (Users::all(true) as $u) {
            $mods = array_map('trim', explode(',', (string) $u['modules']));
            if (in_array($u['level'], ['admin', 'manager'], true) || array_intersect(['kinh-doanh', 'tmdt'], $mods)) {
                Notify::send((string) $u['username'], 'chat', $msg, url('tin-nhan-kh', ['tab' => $w[0]['platform'], 'loc' => 'unreplied']));
                $sent++;
            }
        }
        return [$msg . ' (gửi ' . $sent . ' người)'];
    }
}

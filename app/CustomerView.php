<?php
declare(strict_types=1);

/**
 * Hồ sơ khách 360° (khung bên phải khi mở 1 khách hàng / đại lý): nhịp mua hàng + ngày dự kiến mua lại,
 * cơ hội đang mở, phiếu CSKH và hội thoại có số điện thoại của khách. Chỉ đọc số liệu thật.
 */
final class CustomerView
{
    /** Chuẩn hoá SĐT về 0xxxxxxxxx (bỏ dấu cách, chấm, +84). */
    public static function phone(?string $p): string
    {
        $d = (string) preg_replace('/\D/', '', (string) $p);
        if (str_starts_with($d, '84') && strlen($d) >= 11) {
            $d = '0' . substr($d, 2);
        }
        return strlen($d) >= 9 ? $d : '';
    }

    /**
     * Nhịp mua: số đơn, tổng, đơn gần nhất, chu kỳ trung bình, ngày dự kiến mua lại và nhận định.
     * @param list<string> $dates ngày đặt (Y-m-d) của các đơn không huỷ
     */
    public static function rhythm(array $dates, float $total, int $now): array
    {
        sort($dates);
        $n = count($dates);
        $out = ['orders' => $n, 'total' => $total, 'avg' => $n ? $total / $n : 0.0, 'last' => $n ? $dates[$n - 1] : null,
            'since' => null, 'cycle' => null, 'next' => null, 'state' => 'none', 'note' => 'Khách chưa có đơn nào.'];
        if (!$n) {
            return $out;
        }
        $today = strtotime(date('Y-m-d', $now));
        $last = strtotime((string) $out['last']);
        $out['since'] = (int) round(($today - $last) / 86400);
        if ($n < 2) {
            $out['state'] = 'one';
            $out['note'] = 'Mới mua 1 lần, ' . self::ago($out['since']) . '. Nên hỏi thăm trải nghiệm để có đơn thứ 2.';
            return $out;
        }
        $first = strtotime($dates[0]);
        $cycle = max(1, (int) round(($last - $first) / 86400 / ($n - 1)));
        $out['cycle'] = $cycle;
        $out['next'] = date('Y-m-d', $last + $cycle * 86400);
        $late = $out['since'] - $cycle;
        if ($late > max(7, (int) round($cycle * 0.5))) {
            $out['state'] = 'late';
            $out['note'] = 'Thường mua ' . $cycle . ' ngày/lần nhưng đã ' . $out['since'] . ' ngày chưa mua (trễ ' . $late . ' ngày). Nên gọi chăm sóc ngay.';
        } elseif ($late >= -3) {
            $out['state'] = 'due';
            $out['note'] = 'Đến hạn mua lại (thường ' . $cycle . ' ngày/lần). Nên chủ động nhắn khách tuần này.';
        } else {
            $out['state'] = 'ok';
            $out['note'] = 'Nhịp mua đều, dự kiến mua lại khoảng ' . date('d/m', strtotime($out['next'])) . '.';
        }
        return $out;
    }

    private static function ago(int $days): string
    {
        return $days <= 0 ? 'hôm nay' : $days . ' ngày trước';
    }

    /** Toàn bộ dữ liệu cho khung 360° của 1 khách. */
    public static function data(array $c, ?int $now = null): array
    {
        $now ??= time();
        $id = (int) $c['id'];
        $o = Records::query("SELECT order_date, total FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ'", [$id]);
        $rhythm = self::rhythm(array_map(static fn ($r) => (string) $r['order_date'], $o), array_sum(array_map(static fn ($r) => (float) $r['total'], $o)), $now);
        $ph = self::phone($c['phone'] ?? '');
        $deals = Records::query("SELECT id, name, value, stage FROM ka_deals WHERE customer_id = ? AND stage NOT IN ('Chốt hợp đồng', 'Thất bại') ORDER BY value DESC LIMIT 5", [$id]);
        $where = 'customer_id = ?';
        $args = [$id];
        if ($ph !== '') {
            $where .= " OR REPLACE(REPLACE(REPLACE(phone, ' ', ''), '.', ''), '-', '') IN (?, ?)";
            array_push($args, $ph, '84' . substr($ph, 1));
        }
        $cases = Records::query("SELECT id, code, title, status, created_at FROM ka_cskh_cases WHERE ($where) ORDER BY created_at DESC LIMIT 6", $args);
        $openCases = count(array_filter($cases, static fn ($r) => !in_array($r['status'], ['Đã giải quyết', 'Đóng'], true)));
        $convs = [];
        if ($ph !== '' && Perm::canPage('tin-nhan-kh')) {
            try {
                $convs = Records::query("SELECT DISTINCT c.platform, c.account, c.id, c.buyer_name, c.last_time FROM cs_msgs m JOIN cs_convs c ON c.platform = m.platform AND c.account = m.account AND c.id = m.conv_id
                    WHERE m.from_buyer = 1 AND (m.content LIKE ? OR m.content LIKE ?) ORDER BY c.last_time DESC LIMIT 5", ['%' . $ph . '%', '%' . substr($ph, 1) . '%']);
            } catch (Throwable) {
                $convs = []; // chưa bật Tin nhắn khách hàng
            }
        }
        return ['rhythm' => $rhythm, 'phone' => $ph, 'deals' => $deals, 'cases' => $cases, 'openCases' => $openCases, 'convs' => $convs];
    }
}

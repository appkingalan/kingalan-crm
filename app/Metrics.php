<?php
declare(strict_types=1);

/**
 * Số liệu thật tổng hợp từ các sàn đã kết nối (bảng tiktok_orders, shopee_orders).
 * Không có bảng / chưa có đơn => has = false, các trang tự dùng dữ liệu mẫu.
 */
final class Metrics
{
    private static ?array $cache = null;
    private const SOURCES = ['TikTok Shop' => 'tiktok_orders', 'Shopee' => 'shopee_orders'];
    private const EXCLUDED = "('CANCELLED','CANCEL','UNPAID','IN_CANCEL')";

    public static function ecom(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $res = ['has' => false, 'revenue_today' => 0.0, 'orders_today' => 0, 'revenue_30d' => 0.0, 'orders_30d' => 0,
            'revenue_yesterday' => 0.0, 'daily' => [], 'channels' => []];
        $today = strtotime('today');
        $from = $today - 29 * 86400;
        for ($d = 0; $d < 30; $d++) { $res['daily'][date('Y-m-d', $from + $d * 86400)] = 0.0; }
        $pdo = Users::pdo();
        if ($pdo) {
            foreach (self::SOURCES as $name => $table) {
                try {
                    $st = $pdo->prepare("SELECT create_time, total_amount FROM {$table} WHERE create_time >= ? AND order_status NOT IN " . self::EXCLUDED);
                    $st->execute([$from - 86400]);
                    $sum = 0.0; $cnt = 0;
                    foreach ($st as $row) {
                        $t = (int) $row['create_time']; $v = (float) $row['total_amount'];
                        $day = date('Y-m-d', $t);
                        if (isset($res['daily'][$day])) { $res['daily'][$day] += $v; $sum += $v; $cnt++; }
                        if ($t >= $today) { $res['revenue_today'] += $v; $res['orders_today']++; }
                        elseif ($t >= $today - 86400) { $res['revenue_yesterday'] += $v; }
                    }
                    if ($cnt > 0) {
                        $res['channels'][$name] = $sum;
                        $res['revenue_30d'] += $sum;
                        $res['orders_30d'] += $cnt;
                        $res['has'] = true;
                    }
                } catch (Throwable) {
                    // bảng chưa tồn tại: bỏ qua
                }
            }
        }
        return self::$cache = $res;
    }

    /** Phần trăm thay đổi so với hôm qua (null nếu không so được). */
    public static function deltaToday(): ?float
    {
        $m = self::ecom();
        return $m['revenue_yesterday'] > 0 ? ($m['revenue_today'] - $m['revenue_yesterday']) / $m['revenue_yesterday'] * 100 : null;
    }
    /** Số SKU đang có trên các sàn đã kết nối (null nếu chưa có dữ liệu). */
    public static function skuCount(): ?int
    {
        $pdo = Users::pdo();
        if (!$pdo) {
            return null;
        }
        $total = 0; $found = false;
        foreach (['tiktok_products', 'shopee_products'] as $table) {
            try {
                $n = (int) $pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
                if ($n > 0) { $total += $n; $found = true; }
            } catch (Throwable) {
                // bảng chưa tồn tại
            }
        }
        return $found ? $total : null;
    }
}

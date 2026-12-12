<?php
declare(strict_types=1);

/**
 * Số liệu thật tổng hợp từ các sàn đã kết nối (bảng tiktok_orders, shopee_orders).
 * Một định nghĩa duy nhất cho cả app, giống trang Quảng cáo TikTok / Shopee:
 * - Doanh thu tổng (khách trả) = giá bán × số lượng từng dòng hàng của đơn, không tính đơn huỷ và đơn chưa thanh toán.
 * - Doanh thu thực = tiền về ví từng đơn (TikTokAds/ShopeeAds::dashboard).
 * Không có bảng / chưa có đơn => has = false; không bao giờ bịa số.
 */
final class Metrics
{
    private static ?array $cache = null;
    /** Bảng đơn của từng sàn + các trạng thái không tính doanh thu (giống TikTokAds/ShopeeAds::dashboard). */
    public const SOURCES = [
        'TikTok Shop' => ['tiktok_orders', "('CANCELLED','UNPAID')"],
        'Shopee' => ['shopee_orders', "('CANCELLED','IN_CANCEL','UNPAID')"],
    ];

    /** Giá trị khách trả của 1 đơn = tổng giá bán × số lượng các dòng hàng. */
    public static function orderValue(?string $itemsJson): float
    {
        $v = 0.0;
        foreach (json_decode((string) $itemsJson, true) ?: [] as $it) {
            $v += (float) ($it['price'] ?? 0) * (int) ($it['qty'] ?? 1);
        }
        return $v;
    }

    /** Đơn có doanh thu của 1 sàn từ thời điểm $fromTs: [[create_time, giá trị], ...]. Bảng chưa có => []. */
    private static function orders(string $channel, int $fromTs): array
    {
        $pdo = Users::pdo();
        if (!$pdo || !isset(self::SOURCES[$channel])) {
            return [];
        }
        [$table, $excluded] = self::SOURCES[$channel];
        try {
            $st = $pdo->prepare("SELECT create_time, items_json FROM {$table} WHERE create_time >= ? AND order_status NOT IN {$excluded}");
            $st->execute([$fromTs]);
            $out = [];
            foreach ($st as $row) {
                $out[] = [(int) $row['create_time'], self::orderValue($row['items_json'])];
            }
            return $out;
        } catch (Throwable) {
            return []; // bảng chưa tồn tại
        }
    }

    /** Doanh thu sàn theo tháng: ['TikTok Shop' => ['2026-12' => v, ...], 'Shopee' => [...]]. */
    public static function byMonth(int $fromTs): array
    {
        $res = [];
        foreach (array_keys(self::SOURCES) as $ch) {
            $res[$ch] = [];
            foreach (self::orders($ch, $fromTs) as [$t, $v]) {
                $k = date('Y-m', $t);
                $res[$ch][$k] = ($res[$ch][$k] ?? 0) + $v;
            }
        }
        return $res;
    }

    /** Số đơn có doanh thu + doanh thu tổng (khách trả) của 1 sàn từ thời điểm $fromTs. */
    public static function since(string $channel, int $fromTs): array
    {
        $rows = self::orders($channel, $fromTs);
        return ['c' => count($rows), 'v' => array_sum(array_column($rows, 1))];
    }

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
        foreach (array_keys(self::SOURCES) as $name) {
            $sum = 0.0; $cnt = 0;
            foreach (self::orders($name, $from - 86400) as [$t, $v]) {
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
        }
        return self::$cache = $res;
    }

    /** Phần trăm thay đổi so với hôm qua (null nếu không so được). */
    public static function deltaToday(): ?float
    {
        $m = self::ecom();
        return $m['revenue_yesterday'] > 0 ? ($m['revenue_today'] - $m['revenue_yesterday']) / $m['revenue_yesterday'] * 100 : null;
    }

    /**
     * Kết quả kinh doanh từng sàn trong khoảng ngày [from, to] cho dashboard CEO, tính bằng đúng hàm của
     * trang Quảng cáo (TikTokAds/ShopeeAds::dashboard) nên số khớp với trang đó.
     * Mỗi sàn: state = live | not_connected | waiting_app | error.
     */
    public static function marketplace(string $from, string $to): array
    {
        $out = ['channels' => [], 'total' => null];
        // TikTok Shop
        $tt = ['name' => 'TikTok Shop', 'page' => 'tiktok', 'ads' => 'tiktok-ads', 'state' => 'not_connected', 'note' => 'Chưa kết nối shop TikTok'];
        try {
            if (TikTokShop::shops()) {
                AutoSync::ensureAds($from); // ngày chưa có số QC => tải về (giống trang QC)
                $tt = array_merge($tt, self::pack(TikTokAds::dashboard($from, $to)));
            }
        } catch (Throwable $e) {
            $tt['state'] = 'error';
            $tt['note'] = $e->getMessage();
        }
        $out['channels']['tiktok'] = $tt;
        // Shopee
        $sp = ['name' => 'Shopee', 'page' => 'shopee', 'ads' => 'shopee-ads', 'state' => 'waiting_app', 'note' => 'Chờ kết nối: đang chờ Shopee duyệt tài khoản nhà phát triển'];
        try {
            if (Shopee::configured()) {
                $sp['state'] = 'not_connected';
                $sp['note'] = 'Chờ kết nối shop Shopee';
                if (Shopee::shops()) {
                    AutoSync::ensureShopeeAds($from);
                    $sp = array_merge($sp, self::pack(ShopeeAds::dashboard($from, $to)));
                }
            }
        } catch (Throwable $e) {
            $sp['state'] = 'error';
            $sp['note'] = $e->getMessage();
        }
        $out['channels']['shopee'] = $sp;

        $keys = ['orders', 'cancelled', 'all', 'tt_rev', 'tt_orders', 'rev', 'payout', 'fee', 'cost', 'cogs', 'vat', 'profit', 'fin_none', 'missing_cost'];
        foreach ($out['channels'] as $c) {
            if ($c['state'] !== 'live') {
                continue;
            }
            $out['total'] ??= array_fill_keys($keys, 0.0);
            foreach ($keys as $k) {
                $out['total'][$k] += $c[$k];
            }
        }
        return $out;
    }

    /** Rút gọn kết quả dashboard của trang Quảng cáo thành số toàn shop + phần đã gán cho chiến dịch QC. */
    private static function pack(array $d): array
    {
        $s = $d['shop'];
        return [
            'state' => 'live', 'note' => '',
            'orders' => $s['orders'], 'cancelled' => $s['cancelled'], 'unpaid' => $s['unpaid'], 'all' => $s['all'],
            'tt_rev' => $d['sum']['tt_rev'], 'tt_orders' => $d['sum']['tt_orders'],
            'rev' => $s['rev'], 'payout' => $s['payout'], 'fee' => $s['fee'], 'cost' => $s['cost'],
            'cogs' => $s['cogs'], 'vat' => $s['vat'], 'profit' => $s['profit'],
            'fin' => $d['fin'], 'fin_none' => $d['fin']['none'], 'avg_ratio' => $d['avgRatio'], 'fin_error' => $d['finError'],
            'missing_cost' => $d['missingCostCount'], 'vat_pct' => $d['settings']['vat_pct'],
            'ads_page' => $d['sum'], // phần doanh thu đã gán cho chiến dịch: đúng số trang Quảng cáo
            'rate_error' => $d['rateError'],
        ];
    }

    /**
     * Kỳ so sánh cùng độ dài: khoảng trong 1 tháng bắt đầu từ ngày 1 => cùng các ngày đó của tháng trước
     * (1–12/12 so với 1–12/11); còn lại => ngay trước, cùng số ngày.
     */
    public static function prevPeriod(string $from, string $to): array
    {
        if (substr($from, 8) === '01' && substr($from, 0, 7) === substr($to, 0, 7)) {
            $pf = date('Y-m-01', strtotime($from . ' -1 month'));
            $day = min((int) substr($to, 8), (int) date('t', strtotime($pf)));
            return [$pf, substr($pf, 0, 8) . sprintf('%02d', $day)];
        }
        $days = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
        return [date('Y-m-d', strtotime($from . " -{$days} day")), date('Y-m-d', strtotime($from . ' -1 day'))];
    }

    /** Đơn tay (đại lý / sỉ / bán lẻ ngoài sàn) trong khoảng ngày, không tính đơn huỷ. */
    public static function offline(string $from, string $to): array
    {
        $r = ['orders' => 0, 'rev' => 0.0, 'paid' => 0.0, 'cancelled' => 0, 'daily' => [], 'ok' => false];
        try {
            foreach (Records::query("SELECT order_date d, status, total, paid FROM ka_orders WHERE order_date BETWEEN ? AND ?", [$from, $to]) as $o) {
                if ($o['status'] === 'Đã huỷ') { $r['cancelled']++; continue; }
                $r['orders']++;
                $r['rev'] += (float) $o['total'];
                $r['paid'] += (float) $o['paid'];
                $d = substr((string) $o['d'], 0, 10);
                $r['daily'][$d] = ($r['daily'][$d] ?? 0) + (float) $o['total'];
            }
            $r['ok'] = true;
        } catch (Throwable) {
        }
        return $r;
    }

    /** Doanh thu tổng (khách trả) theo ngày của các sàn + đơn tay: ['Y-m-d' => v]. */
    public static function dailyAll(string $from, string $to): array
    {
        $out = [];
        for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) { $out[date('Y-m-d', $t)] = 0.0; }
        $end = strtotime($to . ' +1 day');
        foreach (array_keys(self::SOURCES) as $ch) {
            foreach (self::orders($ch, strtotime($from)) as [$t, $v]) {
                if ($t < $end && isset($out[date('Y-m-d', $t)])) { $out[date('Y-m-d', $t)] += $v; }
            }
        }
        foreach (self::offline($from, $to)['daily'] as $d => $v) {
            if (isset($out[$d])) { $out[$d] += $v; }
        }
        return $out;
    }

    /** SKU bán chạy trên các sàn trong khoảng ngày (không tính đơn huỷ / chưa thanh toán). */
    public static function topSkus(string $from, string $to, int $limit = 15): array
    {
        $pdo = Users::pdo();
        if (!$pdo) {
            return [];
        }
        $cost = [];
        try {
            foreach (Records::query('SELECT sku, tiktok_sku, shopee_sku, cost FROM ka_products WHERE cost IS NOT NULL AND cost > 0') as $p) {
                foreach ([(string) $p['tiktok_sku'], (string) $p['shopee_sku'], (string) $p['sku']] as $k) {
                    if ($k !== '' && !isset($cost[$k])) { $cost[$k] = (float) $p['cost']; }
                }
            }
        } catch (Throwable) {
        }
        $agg = [];
        foreach (self::SOURCES as $ch => [$table, $excluded]) {
            try {
                $st = $pdo->prepare("SELECT items_json FROM {$table} WHERE create_time >= ? AND create_time < ? AND order_status NOT IN {$excluded}");
                $st->execute([strtotime($from), strtotime($to . ' +1 day')]);
                foreach ($st as $row) {
                    foreach (json_decode((string) $row['items_json'], true) ?: [] as $it) {
                        $sku = (string) ($it['sku'] ?? '');
                        $k = $sku !== '' ? $sku : '#' . ($it['product_id'] ?? '');
                        $qty = (int) ($it['qty'] ?? 1);
                        $agg[$k] ??= ['sku' => $sku, 'name' => (string) ($it['name'] ?? ''), 'model' => (string) ($it['model'] ?? ''), 'channels' => [], 'qty' => 0, 'rev' => 0.0, 'cogs' => null];
                        $agg[$k]['qty'] += $qty;
                        $agg[$k]['rev'] += (float) ($it['price'] ?? 0) * $qty;
                        $agg[$k]['channels'][$ch] = true;
                        if (isset($cost[$sku])) { $agg[$k]['cogs'] = ($agg[$k]['cogs'] ?? 0) + $cost[$sku] * $qty; }
                    }
                }
            } catch (Throwable) {
            }
        }
        usort($agg, static fn ($a, $b) => $b['rev'] <=> $a['rev']);
        return ['rows' => array_slice($agg, 0, $limit), 'count' => count($agg), 'rev' => array_sum(array_column($agg, 'rev'))];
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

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

    /** Đơn huỷ (kể cả đang huỷ) trong khoảng ngày theo từng sàn: [kênh => ['don' => n, 'gia_tri' => giá bán × SL]]. */
    public static function cancelled(string $from, string $to): array
    {
        $pdo = Users::pdo();
        $out = [];
        foreach (self::SOURCES as $ch => [$table]) {
            try {
                $st = $pdo ? $pdo->prepare("SELECT items_json FROM {$table} WHERE create_time >= ? AND create_time < ? AND order_status IN ('CANCELLED','IN_CANCEL')") : null;
                if (!$st) {
                    continue;
                }
                $st->execute([strtotime($from . ' 00:00:00'), strtotime($to . ' 00:00:00 +1 day')]);
                $n = 0;
                $v = 0.0;
                foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $j) {
                    $n++;
                    $v += self::orderValue($j);
                }
                $out[$ch] = ['don' => $n, 'gia_tri' => round($v)];
            } catch (Throwable) {
                // bảng chưa tồn tại
            }
        }
        return $out;
    }

    /**
     * Doanh thu của 1 sàn trong [$fromTs, $toTs), gộp sẵn theo giờ: [[đầu giờ, giá trị, số đơn], ...]. Bảng chưa có => [].
     * Đọc cột items_value (giá bán × SL, ghi cùng lúc với đơn) nên không phải mở từng đơn; đơn cũ chưa có cột này vẫn tính từ items_json.
     */
    public static function orders(string $channel, int $fromTs, int $toTs = 4000000000): array
    {
        static $done = [];
        $memo = $channel . $fromTs . '-' . $toTs;
        if (isset($done[$memo]) && (PHP_SAPI !== 'cli' || defined('PAGE_CHECK'))) { // nhiều ô trên cùng một trang hỏi cùng một số
            return $done[$memo];
        }
        $pdo = Users::pdo();
        if (!$pdo || !isset(self::SOURCES[$channel])) {
            return [];
        }
        [$table, $excluded] = self::SOURCES[$channel];
        try {
            $channel === 'Shopee' ? Shopee::shops() : TikTokShop::shops(); // bảng đơn đã nâng cấp đủ cột
            $calc = static function () use ($pdo, $table, $excluded, $fromTs, $toTs): array {
                $where = "FROM {$table} WHERE create_time >= ? AND create_time < ? AND order_status NOT IN {$excluded}";
                $st = $pdo->prepare("SELECT create_time - MOD(create_time, 3600) h, SUM(items_value) v, COUNT(items_value) n, COUNT(*) a {$where} GROUP BY h");
                $st->execute([$fromTs, $toTs]);
                $out = [];
                $old = false;
                foreach ($st->fetchAll() as $r) {
                    if ((int) $r['n'] > 0) {
                        $out[] = [max($fromTs, (int) $r['h']), (float) $r['v'], (int) $r['n']];
                    }
                    $old = $old || $r['a'] > $r['n'];
                }
                if ($old) {
                    $st = $pdo->prepare("SELECT create_time, items_json {$where} AND items_value IS NULL");
                    $st->execute([$fromTs, $toTs]);
                    foreach ($st as $row) {
                        $out[] = [(int) $row['create_time'], self::orderValue($row['items_json']), 1];
                    }
                }
                return $out;
            };
            // Mốc đầu lẻ giây (60 ngày tính từ bây giờ...) thì không bao giờ gặp lại: khỏi nhớ
            $out = $fromTs % 60 === 0 ? DataCache::get('don ' . $memo, [$table], $calc) : $calc();
            return $done[$memo] = $out;
        } catch (Throwable) {
            return []; // bảng chưa tồn tại
        }
    }

    /** Thêm cột items_value + chỉ mục chứa đủ số cần đọc (gọi khi tạo / nâng cấp bảng đơn). */
    public static function addValueColumn(PDO $pdo, string $table): void
    {
        if (!$pdo->query("SHOW COLUMNS FROM {$table} LIKE 'items_value'")->fetch()) {
            try {
                $pdo->exec("ALTER TABLE {$table} ADD COLUMN items_value DECIMAL(15,2) NULL, ADD KEY idx_ban (create_time, order_status, items_value)");
            } catch (PDOException $e) {
                if (!$pdo->query("SHOW COLUMNS FROM {$table} LIKE 'items_value'")->fetch()) { // không phải do lượt khác vừa thêm xong
                    throw $e;
                }
            }
        }
    }

    /** Điền items_value cho đơn lưu trước khi có cột này (cron gọi, chạy tới khi hết). @return int số đơn đã điền */
    public static function fillValues(int $deadline): int
    {
        $pdo = Users::pdo();
        $n = 0;
        foreach (['tiktok_orders' => 'order_id', 'shopee_orders' => 'order_sn'] as $table => $id) {
            try {
                $sel = $pdo->prepare("SELECT shop_id, {$id} id, items_json FROM {$table} WHERE items_value IS NULL ORDER BY create_time DESC LIMIT 1000");
                // Chỉ ghi khi đơn chưa được đồng bộ lại giữa chừng; giữ nguyên giờ đồng bộ
                $up = $pdo->prepare("UPDATE {$table} SET items_value = ?, synced_at = synced_at WHERE shop_id = ? AND {$id} = ? AND items_value IS NULL");
                while (time() < $deadline) {
                    $sel->execute();
                    $rows = $sel->fetchAll();
                    if (!$rows) {
                        break;
                    }
                    $pdo->beginTransaction();
                    foreach ($rows as $r) {
                        $up->execute([self::orderValue($r['items_json']), $r['shop_id'], $r['id']]);
                        $n++;
                    }
                    $pdo->commit();
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }
        return $n;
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
        return ['c' => array_sum(array_column($rows, 2)), 'v' => array_sum(array_column($rows, 1))];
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
            foreach (self::orders($name, $from - 86400) as [$t, $v, $n]) {
                $day = date('Y-m-d', $t);
                if (isset($res['daily'][$day])) { $res['daily'][$day] += $v; $sum += $v; $cnt += $n; }
                if ($t >= $today) { $res['revenue_today'] += $v; $res['orders_today'] += $n; }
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

    /**
     * Phí sàn THỰC TẾ theo từng sàn trong N ngày gần nhất = (khách trả − tiền về ví) / khách trả.
     * Gồm phí sàn, phí thanh toán, affiliate, vận chuyển... đúng từng đơn (số quyết toán thật / số sàn ước tính).
     * Dùng cho các agent gợi ý giá thay cho mức ước tính cố định. Sàn chưa kết nối / chưa có đơn => không có trong kết quả.
     */
    public static function platformFees(int $days = 30): array
    {
        static $cache = [];
        if (isset($cache[$days])) {
            return $cache[$days];
        }
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' day'));
        $to = date('Y-m-d');
        $out = [];
        foreach (['tiktok' => ['TikTok Shop', 'TikTokShop', 'TikTokAds'], 'shopee' => ['Shopee', 'Shopee', 'ShopeeAds']] as $k => [$name, $shopCls, $adsCls]) {
            try {
                if ($k === 'shopee' && !Shopee::configured()) {
                    continue;
                }
                if (!$shopCls::shops()) {
                    continue;
                }
                $s = $adsCls::dashboard($from, $to)['shop'] ?? null;
                if (!$s || (float) $s['rev'] <= 0) {
                    continue;
                }
                $out[$k] = ['san' => $name, 'so_ngay' => $days, 'tu_ngay' => $from, 'den_ngay' => $to, 'don' => (int) $s['orders'],
                    'khach_tra' => round((float) $s['rev']), 'tien_ve_vi' => round((float) $s['payout']), 'phi_san' => round((float) $s['fee']),
                    'phi_san_pct' => round((float) $s['fee'] / (float) $s['rev'] * 100, 1)];
            } catch (Throwable) {
            }
        }
        return $cache[$days] = $out;
    }

    /** Câu mô tả phí sàn thực cho prompt agent; chưa có số thì nói rõ đang dùng mức ước tính. */
    public static function platformFeeText(int $days = 30): string
    {
        $f = self::platformFees($days);
        if (!$f) {
            return 'phí sàn ước 20–37% (CRM chưa có số phí sàn thực, nói rõ đây là giả định)';
        }
        $parts = array_map(static fn ($r) => $r['san'] . ' ' . str_replace('.', ',', (string) $r['phi_san_pct']) . '%', $f);
        return 'phí sàn THỰC TẾ ' . $days . ' ngày gần nhất trên CRM (khách trả − tiền về ví, gồm phí sàn, thanh toán, affiliate, vận chuyển): '
            . implode(', ', $parts) . ' (tính theo đúng sàn đang bán; sàn chưa có số thì lấy mức của TikTok Shop)';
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
            foreach (self::orders($ch, strtotime($from), $end) as [$t, $v]) {
                if (isset($out[date('Y-m-d', $t)])) { $out[date('Y-m-d', $t)] += $v; }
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

    /**
     * Xếp hạng TẤT CẢ SKU theo doanh số (trang Thương hiệu): gộp TikTok Shop + Shopee + đơn tay (ka_orders.items)
     * trong khoảng ngày [from, to]. SKU sàn nào khớp 1 sản phẩm CRM (sku / tiktok_sku / shopee_sku) thì gộp vào sản phẩm đó.
     * Doanh thu = giá bán × số lượng, không tính đơn huỷ / chưa thanh toán (giống mọi trang khác).
     * $withIdle = thêm sản phẩm "Đang bán" chưa có đơn trong kỳ (SL 0) ở cuối bảng.
     */
    public static function productRanking(string $from, string $to, string $brand = '', bool $withIdle = true): array
    {
        $res = ['rows' => [], 'rev' => 0.0, 'qty' => 0, 'sold' => 0, 'channels' => [], 'ok' => false];
        $pdo = Users::pdo();
        if (!$pdo) {
            return $res;
        }
        $prod = [];
        $byCode = [];
        try {
            foreach (Records::query("SELECT id, sku, tiktok_sku, shopee_sku, name, brand, status, image FROM ka_products") as $p) {
                $prod[(int) $p['id']] = $p;
                foreach ([(string) $p['sku'], (string) $p['tiktok_sku'], (string) $p['shopee_sku']] as $k) {
                    if ($k !== '') { $byCode[$k] ??= (int) $p['id']; }
                }
            }
        } catch (Throwable) {
        }
        $img = [];
        foreach (["SELECT seller_sku, MAX(NULLIF(image_thumb,'')) t, MAX(NULLIF(image_url,'')) u FROM tiktok_products WHERE seller_sku <> '' GROUP BY seller_sku",
                  "SELECT seller_sku, '' t, MAX(NULLIF(image_url,'')) u FROM shopee_products WHERE seller_sku <> '' GROUP BY seller_sku"] as $q) {
            try {
                foreach ($pdo->query($q) as $r) { $img[(string) $r['seller_sku']] ??= (string) ($r['t'] ?: $r['u']); }
            } catch (Throwable) {
            }
        }
        $agg = [];
        $add = static function (string $k, array $of, string $ch, int $qty, float $rev) use (&$agg, &$base): void {
            $agg[$k] ??= $base(...$of) + ['channels' => [], 'qty' => 0, 'rev' => 0.0];
            $agg[$k]['qty'] += $qty;
            $agg[$k]['rev'] += $rev;
            $agg[$k]['channels'][$ch] = ($agg[$k]['channels'][$ch] ?? 0) + $rev;
        };
        $base = static function (?int $pid, string $sku, string $name, string $model) use ($prod, $img): array {
            $p = $pid !== null ? $prod[$pid] : null;
            $code = $p ? ((string) $p['sku'] ?: $sku) : $sku;
            $src = '';
            if ($p && Records::fileOk((string) $p['image'])) {
                $src = url('tep', ['e' => 'products', 'id' => $p['id'], 'f' => 'image', 'xem' => 1, 'v' => substr(md5((string) $p['image']), 0, 6)]);
            } elseif ($sku !== '' && ($img[$sku] ?? '') !== '') {
                $src = $img[$sku];
            } elseif ($p && ($img[(string) $p['tiktok_sku']] ?? $img[(string) $p['shopee_sku']] ?? '') !== '') {
                $src = $img[(string) $p['tiktok_sku']] ?? $img[(string) $p['shopee_sku']];
            }
            return ['pid' => $pid, 'sku' => $code, 'name' => $p ? (string) $p['name'] : $name, 'model' => $p ? '' : $model,
                'brand' => $p ? (string) $p['brand'] : '', 'status' => $p ? (string) $p['status'] : '', 'img' => $src];
        };
        $t0 = strtotime($from);
        $t1 = strtotime($to . ' +1 day');
        foreach (self::SOURCES as $ch => [$table, $excluded]) {
            try {
                $st = $pdo->prepare("SELECT items_json FROM {$table} WHERE create_time >= ? AND create_time < ? AND order_status NOT IN {$excluded}");
                $st->execute([$t0, $t1]);
                $res['channels'][$ch] = true;
                foreach ($st as $row) {
                    foreach (json_decode((string) $row['items_json'], true) ?: [] as $it) {
                        $sku = trim((string) ($it['sku'] ?? ''));
                        $pid = $sku !== '' ? ($byCode[$sku] ?? null) : null;
                        $k = $pid !== null ? 'p' . $pid : ($sku !== '' ? 's' . $sku : 'n' . ($it['product_id'] ?? '') . '|' . ($it['name'] ?? ''));
                        $qty = (int) ($it['qty'] ?? 1);
                        $add($k, [$pid, $sku, (string) ($it['name'] ?? ''), (string) ($it['model'] ?? '')], $ch, $qty, (float) ($it['price'] ?? 0) * $qty);
                    }
                }
            } catch (Throwable) {
            }
        }
        try {
            foreach (Records::query("SELECT items FROM ka_orders WHERE order_date BETWEEN ? AND ? AND status <> 'Đã huỷ' AND items IS NOT NULL", [$from, $to]) as $o) {
                $res['channels']['Đơn tay'] = true;
                foreach (json_decode((string) $o['items'], true) ?: [] as $it) {
                    $pid = (int) ($it['product_id'] ?? 0);
                    if (!isset($prod[$pid])) {
                        continue;
                    }
                    $qty = (float) ($it['qty'] ?? 0);
                    $add('p' . $pid, [$pid, '', '', ''], 'Đơn tay', (int) round($qty), $qty * (float) ($it['price'] ?? 0));
                }
            }
        } catch (Throwable) {
        }
        if ($withIdle) {
            foreach ($prod as $id => $p) {
                if (!isset($agg['p' . $id]) && ($p['status'] ?: 'Đang bán') === 'Đang bán') {
                    $agg['p' . $id] = $base($id, '', '', '') + ['channels' => [], 'qty' => 0, 'rev' => 0.0];
                }
            }
        }
        if ($brand !== '') {
            $agg = array_filter($agg, static fn ($r) => $r['brand'] === $brand);
        }
        $rows = array_values($agg);
        usort($rows, static fn ($a, $b) => [$b['rev'], $b['qty'], $a['name']] <=> [$a['rev'], $a['qty'], $b['name']]);
        $res['rows'] = $rows;
        $res['rev'] = array_sum(array_column($rows, 'rev'));
        $res['qty'] = array_sum(array_column($rows, 'qty'));
        $res['sold'] = count(array_filter($rows, static fn ($r) => $r['qty'] > 0));
        $res['ok'] = true;
        return $res;
    }

    /**
     * Bảng bán hàng trực tiếp (Tổng quan): ngày $date so với hôm trước (cùng giờ nếu là hôm nay), theo giờ, 7 ngày,
     * xếp hạng shop và SKU. Lọc theo sàn ('tiktok'|'shopee'|''), shop ("tiktok:ID") và thương hiệu (ka_products.brand).
     * Doanh thu = giá bán × số lượng, không tính đơn huỷ / chưa thanh toán (giống mọi trang khác).
     */
    public static function live(string $date, string $platform = '', string $shop = '', string $brand = ''): array
    {
        $pdo = Users::pdo();
        $day0 = strtotime($date . ' 00:00:00');
        $isToday = $date === date('Y-m-d');
        $cut = $isToday ? time() - $day0 : 86400; // so hôm qua tới cùng giờ
        $from = $day0 - 29 * 86400; // 30 ngày cho biểu đồ xu hướng
        $end = $day0 + 86400;
        $res = [
            'date' => $date, 'isToday' => $isToday, 'shops' => [], 'channels' => [],
            'today' => ['rev' => 0.0, 'orders' => 0, 'units' => 0], 'ysame' => ['rev' => 0.0, 'orders' => 0, 'units' => 0], 'yfull' => ['rev' => 0.0, 'orders' => 0, 'units' => 0],
            'hourT' => array_fill(0, 24, 0.0), 'hourY' => array_fill(0, 24, 0.0), 'hourTo' => array_fill(0, 24, 0), 'hourYo' => array_fill(0, 24, 0),
            'days' => [], 'shopRank' => [], 'skuRank' => [], 'updated' => (int) Settings::get('tt_auto_at', '0'),
        ];
        for ($i = 0; $i < 30; $i++) { $res['days'][date('Y-m-d', $from + $i * 86400)] = ['rev' => 0.0, 'orders' => 0, 'units' => 0]; }
        if (!$pdo) {
            return $res;
        }
        // Thương hiệu theo mã SKU
        $brandOf = [];
        try {
            foreach (Records::query("SELECT sku, tiktok_sku, shopee_sku, brand FROM ka_products WHERE brand IS NOT NULL AND brand <> ''") as $p) {
                foreach ([(string) $p['tiktok_sku'], (string) $p['shopee_sku'], (string) $p['sku']] as $k) {
                    if ($k !== '') { $brandOf[$k] ??= (string) $p['brand']; }
                }
            }
        } catch (Throwable) {
        }
        $chDefs = [
            'tiktok' => ['TikTok Shop', 'tiktok_orders', 'tiktok_shops', 'order_id', "('CANCELLED','UNPAID')", 'TikTok'],
            'shopee' => ['Shopee', 'shopee_orders', 'shopee_shops', 'order_sn', "('CANCELLED','IN_CANCEL','UNPAID')", 'Shopee'],
        ];
        $img = [];
        try {
            foreach ($pdo->query("SELECT seller_sku, MAX(NULLIF(image_thumb,'')) t, MAX(NULLIF(image_url,'')) u FROM tiktok_products WHERE seller_sku <> '' GROUP BY seller_sku") as $r) {
                $img[(string) $r['seller_sku']] = (string) ($r['t'] ?: $r['u']);
            }
        } catch (Throwable) {
        }
        try {
            foreach ($pdo->query("SELECT seller_sku, MAX(NULLIF(image_url,'')) u FROM shopee_products WHERE seller_sku <> '' GROUP BY seller_sku") as $r) {
                $img[(string) $r['seller_sku']] ??= (string) $r['u'];
            }
        } catch (Throwable) {
        }
        $sku = [];
        foreach ($chDefs as $ch => [$label, $table, $shopTable, $idCol, $excluded, $short]) {
            $shops = [];
            try {
                foreach ($pdo->query("SELECT shop_id, shop_name FROM {$shopTable}") as $r) {
                    $shops[(string) $r['shop_id']] = (string) $r['shop_name'] ?: $label . ' #' . $r['shop_id'];
                }
            } catch (Throwable) {
            }
            $res['channels'][$ch] = ['name' => $label, 'connected' => (bool) $shops];
            foreach ($shops as $id => $n) {
                $res['shops'][$ch . ':' . $id] = ['name' => $n, 'channel' => $ch, 'label' => $short];
            }
            if (($platform !== '' && $platform !== $ch) || !$shops) {
                continue;
            }
            try {
                // 28 ngày trước hôm qua chỉ cần tổng từng ngày: nhớ lại tới khi có đơn mới
                $sql = "SELECT shop_id, create_time, items_json FROM {$table} WHERE create_time >= ? AND create_time < ? AND order_status NOT IN {$excluded}";
                $old = DataCache::get('ban-ngay ' . json_encode([$table, $from, $day0 - 86400, date('P'), $brand, $brand !== '' ? $brandOf : 0]), [$table], static function () use ($pdo, $sql, $from, $day0, $brand, $brandOf): array {
                    $st = $pdo->prepare($sql);
                    $st->execute([$from, $day0 - 86400]);
                    $sum = [];
                    foreach ($st as $o) {
                        if ($l = self::lines($o['items_json'], $brand, $brandOf)) {
                            $x = &$sum[(string) $o['shop_id']][date('Y-m-d', (int) $o['create_time'])];
                            $x ??= [0.0, 0, 0];
                            foreach ($l as [, , $q, $lv]) { $x[0] += $lv; $x[2] += $q; }
                            $x[1]++;
                            unset($x);
                        }
                    }
                    return $sum;
                });
                foreach ($old as $id => $days) {
                    $key = $ch . ':' . $id;
                    if ($shop !== '' && $shop !== $key) {
                        continue;
                    }
                    $res['shopRank'][$key] = ['name' => $res['shops'][$key]['name'] ?? $key, 'channel' => $ch, 'id' => (string) $id, 'label' => $short, 'rev' => 0.0, 'orders' => 0, 'rev_p' => 0.0, 'orders_p' => 0];
                    foreach ($days as $d => [$v, $n, $u]) {
                        if (isset($res['days'][$d])) { $res['days'][$d]['rev'] += $v; $res['days'][$d]['orders'] += $n; $res['days'][$d]['units'] += $u; }
                    }
                }
                $st = $pdo->prepare($sql);
                $st->execute([$day0 - 86400, $end]);
            } catch (Throwable) {
                continue;
            }
            foreach ($st as $o) {
                $key = $ch . ':' . $o['shop_id'];
                if ($shop !== '' && $shop !== $key) {
                    continue;
                }
                $t = (int) $o['create_time'];
                $lines = self::lines($o['items_json'], $brand, $brandOf);
                if (!$lines) {
                    continue;
                }
                $v = (float) array_sum(array_column($lines, 3));
                $u = (int) array_sum(array_column($lines, 2));
                $d = date('Y-m-d', $t);
                if (isset($res['days'][$d])) { $res['days'][$d]['rev'] += $v; $res['days'][$d]['orders']++; $res['days'][$d]['units'] += $u; }
                $res['shopRank'][$key] ??= ['name' => $res['shops'][$key]['name'] ?? $key, 'channel' => $ch, 'id' => (string) $o['shop_id'], 'label' => $short, 'rev' => 0.0, 'orders' => 0, 'rev_p' => 0.0, 'orders_p' => 0];
                $off = $t - $day0;
                $period = $off >= 0 ? 'T' : ($off >= -86400 ? 'Y' : '');
                if ($period === 'T') {
                    $h = (int) date('G', $t);
                    $res['hourT'][$h] += $v; $res['hourTo'][$h]++;
                    $res['today']['rev'] += $v; $res['today']['orders']++; $res['today']['units'] += $u;
                    $res['shopRank'][$key]['rev'] += $v; $res['shopRank'][$key]['orders']++;
                } elseif ($period === 'Y') {
                    $h = (int) date('G', $t);
                    $res['hourY'][$h] += $v; $res['hourYo'][$h]++;
                    $res['yfull']['rev'] += $v; $res['yfull']['orders']++; $res['yfull']['units'] += $u;
                    if ($off + 86400 <= $cut) {
                        $res['ysame']['rev'] += $v; $res['ysame']['orders']++; $res['ysame']['units'] += $u;
                        $res['shopRank'][$key]['rev_p'] += $v; $res['shopRank'][$key]['orders_p']++;
                    }
                }
                if ($period === 'T' || ($period === 'Y' && $off + 86400 <= $cut)) {
                    foreach ($lines as [$code, $name, $q, $lv]) {
                        $k = $key . '|' . $code;
                        $sku[$k] ??= ['sku' => $code, 'name' => $name, 'shop' => $res['shops'][$key]['name'] ?? $key, 'label' => $short, 'img' => $img[$code] ?? '',
                            'orders' => 0, 'qty' => 0, 'rev' => 0.0, 'orders_p' => 0, 'rev_p' => 0.0];
                        if ($period === 'T') { $sku[$k]['orders']++; $sku[$k]['qty'] += $q; $sku[$k]['rev'] += $lv; }
                        else { $sku[$k]['orders_p']++; $sku[$k]['rev_p'] += $lv; }
                    }
                }
            }
        }
        uasort($res['shopRank'], static fn ($a, $b) => $b['rev'] <=> $a['rev']);
        $sku = array_filter($sku, static fn ($r) => $r['rev'] > 0);
        usort($sku, static fn ($a, $b) => $b['rev'] <=> $a['rev']);
        $res['skuRank'] = array_slice($sku, 0, 30);
        $res['skuCount'] = count($sku);
        return $res;
    }

    /** Dòng hàng của 1 đơn (lọc theo thương hiệu nếu có). @return list<array{0:string,1:string,2:int,3:float}> mã, tên, số lượng, tiền */
    private static function lines(?string $json, string $brand, array $brandOf): array
    {
        $lines = [];
        foreach (json_decode((string) $json, true) ?: [] as $it) {
            $code = (string) ($it['sku'] ?? '');
            if ($brand !== '' && ($brandOf[$code] ?? '') !== $brand) {
                continue;
            }
            $q = (int) ($it['qty'] ?? 1);
            $lines[] = [$code !== '' ? $code : '#' . ($it['product_id'] ?? ''), (string) ($it['name'] ?? ''), $q, (float) ($it['price'] ?? 0) * $q];
        }
        return $lines;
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

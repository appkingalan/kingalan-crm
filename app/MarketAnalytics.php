<?php
declare(strict_types=1);

/**
 * Phân tích từng sàn (?p=phan-tich-san): số liệu như trang Phân tích dữ liệu của Seller Center + số thực CRM tính.
 * - GMV sàn = giá bán sau mọi giảm giá (shop + sàn), tính cả đơn huỷ và đơn chờ thanh toán, bỏ đơn 0đ (hàng mẫu).
 *   Đối chiếu Seller Center 27/12/2026: GMV trong ngày khớp từng đồng, số đơn / món ngày 26/12 khớp đúng.
 * - Số thực: trừ đơn huỷ, khách trả, tiền về ví từng đơn, tiền hoàn trong kỳ quyết toán. Cùng định nghĩa với trang Quảng cáo.
 * - Nguồn đơn: khớp từng đơn với đơn affiliate TikTok trả về. LIVE / Video / Thẻ sản phẩm toàn shop: Analytics API,
 *   cần quyền data.shop_analytics.public.read; chưa có quyền thì để trống, không ước đoán.
 */
final class MarketAnalytics
{
    public const MAX_DAYS = 92;
    private const PERF_DAYS = 35;
    private const KEYS = ['gmv', 'units', 'sku_orders', 'orders', 'rev', 'payout', 'cancel', 'cancel_gmv', 'unpaid_gmv'];
    public const CONTENT = ['LIVE' => 'LIVE', 'VIDEO' => 'Video', 'PRODUCT_CARD' => 'Thẻ sản phẩm'];
    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo() ?? throw new RuntimeException('Chưa kết nối được cơ sở dữ liệu.');
        if (!self::$ready) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mkt_shop_perf (
                platform VARCHAR(10) NOT NULL,
                shop_id VARCHAR(40) NOT NULL,
                day DATE NOT NULL,
                data_json TEXT NOT NULL,
                updated_at INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (platform, shop_id, day)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::$ready = true;
        }
        return $pdo;
    }

    // ------------------------------------------------------------------ Số TikTok Analytics (cần quyền)

    /** @return array{at:int,error:string,scope:bool} */
    public static function state(array $shop): array
    {
        $s = json_decode((string) Settings::get('mkt_shop_perf_' . $shop['key'], ''), true);
        return is_array($s) ? $s : ['at' => 0, 'error' => '', 'scope' => false];
    }

    /** Lịch chạy nền: 1 giờ / lần; đang thiếu quyền thì 3 giờ thử lại 1 lần. */
    public static function auto(int $deadline): array
    {
        $out = [];
        foreach (FlashSale::shops() as $s) {
            $st = self::state($s);
            if ($s['platform'] !== 'tiktok' || time() > $deadline - 20 || time() - $st['at'] < ($st['scope'] ? 10800 : 3600)) {
                continue;
            }
            try {
                $out[] = 'Phân tích shop ' . $s['name'] . ': ' . self::syncPerf($s) . ' ngày';
            } catch (Throwable $e) {
                $out[] = 'Phân tích shop ' . $s['name'] . ' LỖI: ' . mb_substr($e->getMessage(), 0, 160);
            }
        }
        return $out;
    }

    /** GMV theo loại nội dung, lượt hiển thị, khách mua từng ngày (GET /analytics/202405/shop/performance). */
    public static function syncPerf(array $shop): int
    {
        $save = static fn (string $err, bool $scope) => Settings::set('mkt_shop_perf_' . $shop['key'], json_encode(['at' => time(), 'error' => mb_substr($err, 0, 400), 'scope' => $scope], JSON_UNESCAPED_UNICODE));
        $db = self::db();
        try {
            $has = $db->prepare('SELECT COUNT(*) FROM mkt_shop_perf WHERE platform = ? AND shop_id = ?');
            $has->execute([$shop['platform'], $shop['id']]);
            $days = (int) $has->fetchColumn() ? 7 : self::PERF_DAYS;
            $s = TikTokShop::freshShop($shop['id']);
            $rows = [];
            $last = '';
            // Hỏi từng đoạn 28 ngày: kỳ dài hơn 30 ngày TikTok không nhận
            for ($a = strtotime("today -$days day"); $a < strtotime('tomorrow'); $a = strtotime('+28 day', $a)) {
                $d = TikTokShop::shopCall($s, 'GET', '/analytics/202405/shop/performance',
                    ['start_date_ge' => date('Y-m-d', $a), 'end_date_lt' => date('Y-m-d', min(strtotime('tomorrow'), strtotime('+28 day', $a))), 'granularity' => '1D', 'currency' => 'LOCAL']);
                array_push($rows, ...($d['performance']['intervals'] ?? []));
                $last = max($last, (string) ($d['latest_available_date'] ?? ''));
            }
        } catch (Throwable $e) {
            $save($e->getMessage(), FlashSale::isScope($e->getMessage()));
            throw $e;
        }
        $st = $db->prepare('REPLACE INTO mkt_shop_perf (platform, shop_id, day, data_json, updated_at) VALUES (?, ?, ?, ?, ?)');
        $n = 0;
        foreach ($rows as $i) {
            $day = substr((string) ($i['start_date'] ?? ''), 0, 10);
            if ($day === '' || ($last !== '' && $day > $last)) {
                continue; // TikTok chưa chốt ngày này
            }
            $types = [];
            foreach ($i['gmv_breakdowns'] ?? [] as $b) {
                $types[strtoupper((string) ($b['type'] ?? ''))] = (float) ($b['amount'] ?? $b['gmv']['amount'] ?? 0);
            }
            $st->execute([$shop['platform'], $shop['id'], $day, json_encode(['gmv' => (float) ($i['gmv']['amount'] ?? 0), 'types' => $types, 'views' => (int) ($i['product_impressions'] ?? 0),
                'page_views' => (int) ($i['product_page_views'] ?? 0), 'buyers' => (int) ($i['buyers'] ?? 0)]), time()]);
            $n++;
        }
        $save($n ? '' : 'TikTok chưa trả số ngày nào.', false);
        return $n;
    }

    /** Số Analytics của khoảng ngày; null nếu còn ngày nào chưa có số (không hiện số thiếu). */
    private static function perf(array $shop, string $from, string $to): ?array
    {
        $st = self::db()->prepare('SELECT data_json FROM mkt_shop_perf WHERE platform = ? AND shop_id = ? AND day BETWEEN ? AND ?');
        $st->execute([$shop['platform'], $shop['id'], $from, $to]);
        $rows = array_map(static fn ($j) => json_decode((string) $j, true) ?: [], $st->fetchAll(PDO::FETCH_COLUMN));
        if (count($rows) < self::days($from, $to)) {
            return null;
        }
        $out = ['gmv' => 0.0, 'types' => array_fill_keys(array_keys(self::CONTENT), 0.0), 'views' => 0, 'page_views' => 0, 'buyers' => count($rows) === 1 ? (int) ($rows[0]['buyers'] ?? 0) : null];
        foreach ($rows as $r) {
            foreach (['gmv', 'views', 'page_views'] as $k) {
                $out[$k] += $r[$k] ?? 0;
            }
            foreach ($r['types'] ?? [] as $t => $v) {
                $out['types'][$t] = ($out['types'][$t] ?? 0) + $v;
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ Báo cáo

    private static function days(string $from, string $to): int
    {
        return (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
    }

    /**
     * Toàn bộ số của trang. Kỳ so sánh = ngay trước, cùng số ngày; đang xem tới hôm nay thì chỉ so tới cùng giờ này.
     * @param ?float $ratio tỉ lệ tiền về ví / khách trả trung bình (TikTokAds::dashboard) cho đơn sàn chưa có số
     */
    public static function report(array $shop, string $from, string $to, ?float $ratio = null): array
    {
        $n = self::days($from, $to);
        $pFrom = date('Y-m-d', strtotime("$from -$n day"));
        $pTo = date('Y-m-d', strtotime("$from -1 day"));
        $live = $to === date('Y-m-d');
        $shift = strtotime($from) - strtotime($pFrom);
        $cur = self::period($shop, $from, $to, PHP_INT_MAX, $ratio);
        $prev = self::period($shop, $pFrom, $pTo, $live ? time() - $shift : PHP_INT_MAX, $ratio);
        foreach ($cur['products'] as $id => &$p) {
            $p['gmv_p'] = $prev['products'][$id]['gmv'] ?? 0.0;
        }
        unset($p);
        uasort($cur['products'], static fn ($a, $b) => [$b['gmv'], $b['units']] <=> [$a['gmv'], $a['units']]);
        unset($prev['products']);
        return ['from' => $from, 'to' => $to, 'pFrom' => $pFrom, 'pTo' => $pTo, 'days' => $n, 'live' => $live, 'hourly' => $n === 1, 'cur' => $cur, 'prev' => $prev,
            'perf' => $shop['platform'] === 'tiktok' ? self::perf($shop, $from, $to) : null, 'perfPrev' => $shop['platform'] === 'tiktok' ? self::perf($shop, $pFrom, $pTo) : null];
    }

    /** Một kỳ. Tổng (t) chỉ tính đơn đặt trước $cut; chuỗi theo giờ / ngày (s) và tổng cả kỳ (full) tính đủ. */
    private static function period(array $shop, string $from, string $to, int $cut, ?float $ratio): array
    {
        $tt = $shop['platform'] === 'tiktok';
        $a = strtotime($from . ' 00:00:00');
        $b = strtotime($to . ' 00:00:00 +1 day');
        $db = $tt ? TikTokShop::db() : Shopee::db();
        $hourly = $from === $to;
        $zero = array_fill_keys(self::KEYS, 0.0);
        $s = [];
        for ($i = 0, $m = $hourly ? 24 : self::days($from, $to); $i < $m; $i++) {
            $s[$hourly ? $i : date('Y-m-d', strtotime("$from +$i day"))] = $zero + ['refund' => 0.0, 'refund_known' => 0];
        }
        $out = ['t' => $zero, 'full' => $zero, 's' => $s, 'products' => [], 'status' => [], 'aff' => [], 'creators' => [], 'unpaid' => 0, 'free' => 0,
            'fin' => ['settled' => 0, 'est' => 0, 'avg' => 0, 'none' => 0, 'settled_amt' => 0.0, 'est_amt' => 0.0, 'avg_amt' => 0.0],
            'fee' => ['fee' => 0.0, 'affiliate' => 0.0, 'shipping' => 0.0], 'refund' => ['orders' => 0, 'amount' => 0.0, 'known' => 0]];

        [$settle, $id] = $tt ? ['tiktok_settlements', 'order_id'] : ['shopee_settlements', 'order_sn'];
        $fin = [];
        $st = $db->prepare("SELECT s.$id oid, s.status, s.revenue, s.settlement, s.fee_tax, s.affiliate, s.shipping, " . ($tt ? 's.refund' : 'NULL refund') . "
            FROM $settle s JOIN " . ($tt ? 'tiktok_orders' : 'shopee_orders') . " o ON o.shop_id = s.shop_id AND o.$id = s.$id WHERE o.shop_id = ? AND o.create_time >= ? AND o.create_time < ?");
        $st->execute([$shop['id'], $a, $b]);
        while ($r = $st->fetch()) {
            $fin[(string) $r['oid']] = $r;
        }
        $aff = [];
        if ($tt) {
            $st = TikTokAffiliate::db()->prepare('SELECT a.order_id, a.sku_id, a.content_type FROM tiktok_aff_orders a JOIN tiktok_orders o ON o.shop_id = a.shop_id AND o.order_id = a.order_id
                WHERE o.shop_id = ? AND o.create_time >= ? AND o.create_time < ?');
            $st->execute([$shop['id'], $a, $b]);
            while ($r = $st->fetch()) {
                $aff[$r['order_id'] . '|' . $r['sku_id']] = (string) $r['content_type'];
            }
        } else {
            $spAff = ShopeeAffiliate::map($shop['id'], $a, $b);
            $aff = array_map(static fn (array $r) => (string) $r['channel'], $spAff);
        }
        $st = $db->prepare("SELECT $id oid, order_status, create_time, items_json FROM " . ($tt ? 'tiktok_orders' : 'shopee_orders') . ' WHERE shop_id = ? AND create_time >= ? AND create_time < ?');
        $st->execute([$shop['id'], $a, $b]);
        while ($o = $st->fetch()) {
            $ts = (int) $o['create_time'];
            $items = json_decode((string) $o['items_json'], true) ?: [];
            $value = 0.0;
            $units = 0;
            foreach ($items as $it) {
                $value += (float) ($it['price'] ?? 0) * (int) ($it['qty'] ?? 1);
                $units += (int) ($it['qty'] ?? 1);
            }
            $cancel = in_array($o['order_status'], ['CANCELLED', 'IN_CANCEL'], true);
            $unpaid = $o['order_status'] === 'UNPAID';
            $lost = $cancel || $unpaid; // chưa / không thu được tiền
            $one = $value > 0 ? 1 : 0; // đơn 0đ (hàng mẫu): sàn không đếm, nhưng phí của nó vẫn trừ vào ví
            $f = $fin[(string) $o['oid']] ?? null;
            $payout = $lost ? 0.0 : ($f ? (float) $f['settlement'] : $value * ($ratio ?? 1.0));
            $v = ['gmv' => $value, 'units' => $units * $one, 'sku_orders' => count($items) * $one, 'orders' => $one, 'rev' => $lost ? 0.0 : $value, 'payout' => $payout,
                'cancel' => $cancel ? $one : 0, 'cancel_gmv' => $cancel ? $value : 0.0, 'unpaid_gmv' => $unpaid ? $value : 0.0];
            $refund = $lost ? 0.0 : ($tt ? self::refundOf($f, $value) : ($o['order_status'] === 'TO_RETURN' ? $value : 0.0));
            $slot = $hourly ? (int) date('G', $ts) : date('Y-m-d', $ts);
            foreach ($v as $k => $x) {
                $out['full'][$k] += $x;
                $out['s'][$slot][$k] += $x;
            }
            $out['s'][$slot]['refund'] += $refund;
            $out['s'][$slot]['refund_known'] += !$lost && $f && $f['refund'] !== null ? 1 : 0;
            if ($ts > $cut) {
                continue;
            }
            foreach ($v as $k => $x) {
                $out['t'][$k] += $x;
            }
            $out['free'] += 1 - $one;
            $out['unpaid'] += $unpaid ? $one : 0;
            if ($one) {
                $out['status'][$o['order_status']] = ($out['status'][$o['order_status']] ?? 0) + 1;
            }
            if (!$lost) {
                $kind = $f ? ($f['status'] === 'SETTLED' ? 'settled' : 'est') : ($ratio !== null ? 'avg' : 'none');
                $out['fin'][$kind]++;
                if ($kind !== 'none') {
                    $out['fin'][$kind . '_amt'] += $payout;
                }
                if ($f) {
                    $out['fee']['fee'] += (float) $f['fee_tax'] - (float) $f['affiliate'];
                    $out['fee']['affiliate'] += (float) $f['affiliate'];
                    $out['fee']['shipping'] += (float) $f['shipping'];
                }
                if (!$tt || ($f && $f['refund'] !== null)) {
                    $out['refund']['known']++;
                }
                if ($refund > 0) {
                    $out['refund']['orders']++;
                    $out['refund']['amount'] += $refund;
                }
            }
            if (!$one) {
                continue;
            }
            $seen = [];
            foreach ($items as $it) {
                $q = (int) ($it['qty'] ?? 1);
                $line = (float) ($it['price'] ?? 0) * $q;
                $pid = (string) ($it['product_id'] ?? $it['item_id'] ?? '');
                $out['products'][$pid] ??= ['id' => $pid, 'name' => (string) ($it['name'] ?? ''), 'gmv' => 0.0, 'units' => 0, 'orders' => 0, 'cancel' => 0, 'rev' => 0.0];
                $p = &$out['products'][$pid];
                $p['gmv'] += $line;
                $p['units'] += $q;
                $p['rev'] += $lost ? 0.0 : $line;
                if (!isset($seen[$pid])) {
                    $p['orders']++;
                    $p['cancel'] += $cancel ? 1 : 0;
                    $seen[$pid] = true;
                }
                unset($p);
                $type = $aff[$o['oid'] . '|' . ($it['sku_id'] ?? '')] ?? null;
                if ($type !== null) {
                    $out['aff'][$type] = ($out['aff'][$type] ?? 0) + $line;
                    if (!$tt) {
                        $c = $spAff[$o['oid'] . '|' . ($it['sku_id'] ?? '')];
                        $x = &$out['creators'][$c['creator']];
                        $x ??= ['name' => $c['creator_name'], 'gmv' => 0.0, 'units' => 0, 'comm' => 0.0, 'oids' => []];
                        $x['gmv'] += $line;
                        $x['units'] += $q;
                        $x['comm'] += $lost ? 0.0 : $line * (float) $c['comm_rate'];
                        $x['oids'][(string) $o['oid']] = true;
                        unset($x);
                    }
                }
            }
        }
        arsort($out['aff']);
        uasort($out['creators'], static fn ($x, $y) => $y['gmv'] <=> $x['gmv']);
        arsort($out['status']);
        return $out;
    }

    /** Tiền hoàn của đơn TikTok đã quyết toán, tính theo tiền khách trả. Doanh thu quyết toán bằng 0 = hoàn hết trước khi sàn trả tiền. */
    private static function refundOf(?array $f, float $value): float
    {
        if (!$f || $f['refund'] === null) {
            return 0.0;
        }
        return (float) $f['revenue'] <= 0 ? $value : min($value, (float) $f['refund']);
    }

    /** Ảnh đại diện từng sản phẩm. @return array<string,string> */
    public static function images(array $shop): array
    {
        try {
            $sql = $shop['platform'] === 'tiktok' ? "SELECT product_id id, MAX(NULLIF(image_thumb, '')) t, MAX(NULLIF(image_url, '')) u FROM tiktok_products WHERE shop_id = ? GROUP BY product_id"
                : "SELECT item_id id, NULL t, MAX(NULLIF(image_url, '')) u FROM shopee_products WHERE shop_id = ? GROUP BY item_id";
            $st = self::db()->prepare($sql);
            $st->execute([$shop['id']]);
            return array_filter(array_map(static fn ($r) => str_starts_with((string) ($r['t'] ?: $r['u']), 'http') ? (string) ($r['t'] ?: $r['u']) : '', array_column($st->fetchAll(), null, 'id')));
        } catch (Throwable) {
            return [];
        }
    }
}

<?php
declare(strict_types=1);

/**
 * Kế hoạch GMV Max (?p=ke-hoach-gmv): từng chiến dịch nên tăng, giữ hay cắt, ROI mục tiêu và trần ngân sách bao nhiêu.
 * Mọi số từ quảng cáo, đơn, tiền về ví thật. Trang KHÔNG tự đổi quảng cáo: người quản lý bấm Áp dụng từng chiến dịch.
 *
 * Ghi chú tính: 1đ doanh thu TikTok báo để lại $mk đồng trước quảng cáo (đã trừ đơn huỷ, phí sàn, giá vốn, VAT)
 * => ROI hoà vốn (theo cách TikTok báo) = 1 / $mk.
 */
final class GmvPlan
{
    /** ROI mục tiêu không hạ dưới mức này × ROI hoà vốn: luôn chừa ít nhất 1/3 phần lãi gộp. */
    public const SAFE = 1.5;
    /** Mỗi nấc hạ ROI mục tiêu 10%, giữ ít nhất 3 ngày trọn (TikTok: đừng đổi ROI trước 3 ngày). */
    public const STEP = 0.9;
    public const HOLD = 3;
    /** Dưới số đơn này trong 7 ngày thì chưa đủ để kết luận. */
    public const MIN_ORDERS = 20;
    /** Mức VAT 8% hết hạn 31/12/2026: tính ROI an toàn theo 10%. */
    private const VAT_2027 = 0.10;

    /**
     * Lãi gộp từng sản phẩm từ đơn có trả tiền; hàng mẫu 0đ để riêng vì không phải chi phí của mỗi đơn bán.
     * @return array<string, array{rev:float,payout:float,cogs:float,orders:int,no_cost:float,gift:int,gift_cost:float}>
     */
    public static function products(string $from, string $to, ?float $ratio): array
    {
        $costs = ProfitRadar::costs('tiktok');
        $a = strtotime($from . ' 00:00:00');
        $b = strtotime($to . ' 00:00:00 +1 day');
        return DataCache::get('gmv-sp ' . json_encode([$a, $b, $ratio, $costs]), ['tiktok_orders', 'tiktok_settlements'], static function () use ($a, $b, $ratio, $costs): array {
            $st = TikTokShop::db()->prepare("SELECT o.items_json, s.settlement FROM tiktok_orders o LEFT JOIN tiktok_settlements s ON s.shop_id = o.shop_id AND s.order_id = o.order_id
                WHERE o.create_time >= ? AND o.create_time < ? AND o.order_status NOT IN ('CANCELLED', 'UNPAID')");
            $st->execute([$a, $b]);
            $out = [];
            while ($o = $st->fetch()) {
                $items = json_decode((string) $o['items_json'], true) ?: [];
                $rev = $cogs = 0.0;
                $by = $miss = [];
                foreach ($items as $it) {
                    $pid = (string) ($it['product_id'] ?? '');
                    $q = (int) ($it['qty'] ?? 1);
                    $v = (float) ($it['price'] ?? 0) * $q;
                    $c = ($costs[(string) ($it['sku'] ?? '')] ?? 0.0) * $q;
                    $rev += $v;
                    $cogs += $c;
                    $by[$pid] = ($by[$pid] ?? 0.0) + $v;
                    if ($v > 0 && $c <= 0) {
                        $miss[$pid] = ($miss[$pid] ?? 0.0) + $v;
                    }
                }
                foreach ($by as $pid => $v) {
                    $r = &$out[$pid];
                    $r ??= ['rev' => 0.0, 'payout' => 0.0, 'cogs' => 0.0, 'orders' => 0, 'no_cost' => 0.0, 'gift' => 0, 'gift_cost' => 0.0];
                    if ($rev > 0) {
                        $r['orders'] += $v > 0 ? 1 : 0;
                        $r['rev'] += $v;
                        $r['payout'] += ($o['settlement'] !== null ? (float) $o['settlement'] : $rev * ($ratio ?? 1.0)) * $v / $rev;
                        $r['cogs'] += $cogs * $v / $rev; // quà kèm đơn tính vào đơn đó
                        $r['no_cost'] += $miss[$pid] ?? 0.0;
                    }
                    unset($r);
                }
                if ($rev <= 0) {
                    foreach ($items as $it) {
                        $q = (int) ($it['qty'] ?? 1);
                        $out[(string) ($it['product_id'] ?? '')]['gift'] += $q;
                        $out[(string) ($it['product_id'] ?? '')]['gift_cost'] += ($costs[(string) ($it['sku'] ?? '')] ?? 0.0) * $q;
                    }
                }
            }
            return $out;
        });
    }

    /** Gộp nhiều sản phẩm theo trọng số doanh thu quảng cáo => $mk (phần còn lại trước quảng cáo trên 1đ TikTok báo). null = thiếu giá vốn / chưa có đơn. */
    public static function keep(array $weights, array $products, array $ttRev, float $vat): ?float
    {
        $sum = $w = $all = 0.0;
        foreach ($weights as $pid => $x) {
            $all += $x;
            $p = $products[$pid] ?? null;
            if (!$p || $p['rev'] <= 0 || $p['no_cost'] > $p['rev'] * 0.05) {
                continue;
            }
            $real = ($ttRev[$pid] ?? 0) > 0 ? min(1.0, $p['rev'] / $ttRev[$pid]) : 1.0; // TikTok báo cả đơn sau đó bị huỷ
            $sum += $x * $real * ($p['payout'] - $p['rev'] * $vat - $p['cogs']) / $p['rev'];
            $w += $x;
        }
        return $w > 0 && $w >= $all * 0.7 ? $sum / $w : null;
    }

    /**
     * Quyết định cho 1 chiến dịch đang bật. $c: roi, target, budget, cost (7 ngày), rev (7 ngày), orders, peak (doanh thu ngày cao nhất 14 ngày), max (chi ngày cao nhất 7 ngày),
     * mk, changed (null hoặc kết quả lần chỉnh gần nhất từ self::effect).
     * @return array{act:string,roi_new:?float,budget_new:?float,need:?float,floor:?float,grow:?float,why:string}
     */
    public static function decide(array $c): array
    {
        $o = ['act' => 'giu', 'roi_new' => null, 'budget_new' => null, 'need' => null, 'floor' => null, 'grow' => null, 'why' => ''];
        if ($c['mk'] === null) {
            return ['act' => 'thieu', 'why' => 'Sản phẩm chạy trong chiến dịch này chưa đủ giá vốn nên chưa tính được ROI hoà vốn. Nhập giá vốn rồi hãy chỉnh.'] + $o;
        }
        if ($c['mk'] <= 0) {
            return ['act' => 'cat', 'why' => 'Mỗi đơn đã lỗ trước khi tính quảng cáo (phí sàn + giá vốn + VAT cao hơn tiền thu). Tạm dừng, tăng giá hoặc gộp combo rồi mới chạy lại.'] + $o;
        }
        $o['need'] = 1 / $c['mk'];
        $o['floor'] = round($o['need'] * self::SAFE, 1);
        $t = $c['target'];
        $roi = $c['roi'];
        if (($c['ran'] ?? self::HOLD) < self::HOLD) {
            return ['act' => 'cho', 'why' => 'Chiến dịch mới chạy ' . num($c['ran']) . ' ngày trọn. Để yên đủ ' . self::HOLD . ' ngày cho TikTok học xong rồi mới chỉnh ROI hay ngân sách.'] + $o;
        }
        if ($c['orders'] < self::MIN_ORDERS && !($c['cost'] * $c['mk'] > 0 && $c['cost'] > 500000 && $roi < $o['need'])) {
            return ['why' => 'Mới có ' . num($c['orders']) . ' đơn trong 7 ngày, chưa đủ để kết luận. Để nguyên, thêm video mới.'] + $o;
        }
        $ch = $c['changed'] ?? null;
        if ($ch && $ch['days'] < self::HOLD) {
            return ['act' => 'cho', 'why' => 'ROI mục tiêu vừa đổi ngày ' . date('d/m', strtotime($ch['date'])) . ' (' . num($ch['from'], 1) . ' thành ' . num($ch['to'], 1) . '). Chờ đủ ' . self::HOLD . ' ngày trọn rồi mới xét nấc tiếp.'] + $o;
        }
        if ($roi < $o['need']) {
            $up = round(max($o['floor'], ($t ?? 0) * 1.1), 1);
            if ($up > $roi * 2 || $up > 100) { // cách quá xa: nâng ROI mục tiêu thì chiến dịch cũng tự ngừng chi
                return ['act' => 'cat', 'why' => 'Đang lỗ nặng: ROI thật ' . num($roi, 1) . ', phải trên ' . num($o['need'], 1) . ' mới hoà vốn. Tạm dừng, đổi sản phẩm hoặc giá rồi mới chạy lại.'] + $o;
            }
            return ['act' => 'cat', 'roi_new' => $up, 'why' => 'Đang lỗ: ROI thật ' . num($roi, 1) . ', phải trên ' . num($o['need'], 1) . ' mới hoà vốn. Nâng ROI mục tiêu; sau 3 ngày vẫn lỗ thì dừng.'] + $o;
        }
        if ($ch && $ch['to'] < $ch['from'] && $ch['after'] < $ch['before']) {
            return ['act' => 'lui', 'roi_new' => $ch['from'], 'why' => 'Lần hạ ROI ngày ' . date('d/m', strtotime($ch['date'])) . ' làm phần còn lại sau quảng cáo giảm từ ' . vnd($ch['before']) . ' xuống ' . vnd($ch['after']) . ' mỗi ngày. Trả ROI mục tiêu về mức cũ.'] + $o;
        }
        if ($roi < $o['floor']) {
            return ['why' => 'Còn lãi nhưng sát mức an toàn ' . num($o['floor'], 1) . '. Giữ nguyên, muốn bán thêm thì thêm video tốt thay vì hạ ROI.'] + $o;
        }
        // Mục tiêu đặt cao hơn hẳn ROI đang đạt => TikTok siết chi: đưa về mức đang đạt. Còn lại hạ từng nấc 10%.
        $gap = $t !== null && $roi < $t * self::STEP;
        $new = $t === null ? round($roi, 1) : max($o['floor'], round($gap ? $roi : $t * self::STEP, 1));
        if ($t !== null && $new >= $t) {
            return ['why' => 'ROI mục tiêu ' . num($t, 1) . ' đã ở mức thấp nhất còn an toàn (' . num($o['floor'], 1) . '). Muốn bán thêm thì thêm video và sản phẩm.'] + $o;
        }
        $o['act'] = 'tang';
        $o['roi_new'] = $new;
        $o['budget_new'] = self::cap($c, $new);
        $r1 = min($new, $roi);
        $o['grow'] = max(0.0, ($c['mk'] - 1 / $roi) / ($c['mk'] - 1 / $r1) - 1);
        $use = $c['budget'] ? $c['max'] / $c['budget'] : null;
        $o['why'] = $gap
            ? 'ROI mục tiêu ' . num($t, 1) . ' cao hơn nhiều mức đang đạt ' . num($roi, 1) . ' nên TikTok siết, không chịu tiêu tiền. Đưa về mức đang đạt để mở lại phân phối.'
            : 'Hoà vốn chỉ cần ROI ' . num($o['need'], 1) . ' mà đang đạt ' . num($roi, 1) . ': còn dư chỗ để hạ một nấc 10% và lấy thêm đơn.';
        if ($use !== null) {
            $o['why'] .= $use >= 0.8 ? ' Ngày cao nhất đã dùng ' . num($use * 100) . '% ngân sách, cần nâng ngân sách.' : ' Ngân sách mới dùng cao nhất ' . num($use * 100, $use < 0.1 ? 1 : 0) . '% một ngày, nên thứ đang chặn doanh số là ROI mục tiêu, không phải ngân sách.';
        }
        return $o;
    }

    /** Trần ngân sách ngày: 2 × doanh thu ngày cao nhất ÷ ROI mục tiêu (công thức TikTok, lấy ngày cao nhất cho rộng). null = giữ nguyên. */
    private static function cap(array $c, float $roi): ?float
    {
        $b = max(500000.0, ceil(2 * $c['peak'] / $roi / 100000) * 100000);
        $now = $c['budget'];
        if ($now === null || $now > $b * 3) {
            return $b;
        }
        return $c['max'] >= $now * 0.8 ? max($b, ceil($now * 1.5 / 100000) * 100000) : null;
    }

    /** Ghi ROI mục tiêu + ngân sách mỗi ngày để biết lần chỉnh nào làm lãi tăng, kể cả chỉnh trên TikTok. */
    public static function snapshot(): void
    {
        $db = self::db();
        $db->exec("INSERT INTO tiktok_ads_targets (campaign_id, stat_date, roas_bid, budget) SELECT campaign_id, '" . date('Y-m-d') . "', roas_bid, budget FROM tiktok_ads_campaigns
            WHERE operation_status = 'ENABLE' ON DUPLICATE KEY UPDATE roas_bid = VALUES(roas_bid), budget = VALUES(budget)");
    }

    private static function db(): PDO
    {
        static $ready = false;
        $db = TikTokAds::db();
        if (!$ready) {
            $db->exec('CREATE TABLE IF NOT EXISTS tiktok_ads_targets (campaign_id VARCHAR(40) NOT NULL, stat_date DATE NOT NULL, roas_bid DECIMAL(8,2) NULL, budget DECIMAL(15,2) NULL,
                PRIMARY KEY (campaign_id, stat_date)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $ready = true;
        }
        return $db;
    }

    /**
     * Kết quả lần đổi ROI mục tiêu gần nhất (30 ngày): phần còn lại sau quảng cáo mỗi ngày, 7 ngày trước so với các ngày trọn sau đó.
     * @param array<string, array{0:float,1:float}> $daily ngày => [chi, doanh thu TikTok báo]
     */
    public static function effect(array $targets, array $daily, ?float $mk): ?array
    {
        ksort($targets);
        $prev = $hit = null;
        foreach ($targets as $d => $t) {
            if ($prev !== null && $t !== null && abs($t - $prev) >= 0.05) {
                $hit = ['date' => $d, 'from' => $prev, 'to' => $t];
            }
            $prev = $t ?? $prev;
        }
        if (!$hit || $mk === null) {
            return null;
        }
        $avg = static function (string $from, string $to) use ($daily, $mk): float {
            $s = 0.0;
            $n = 0;
            for ($x = $from; $x <= $to; $x = date('Y-m-d', strtotime("$x +1 day"))) {
                $s += ($daily[$x][1] ?? 0.0) * $mk - ($daily[$x][0] ?? 0.0);
                $n++;
            }
            return $n ? $s / $n : 0.0;
        };
        $y = date('Y-m-d', strtotime('-1 day'));
        $a = date('Y-m-d', strtotime($hit['date'] . ' +1 day'));
        $days = $a > $y ? 0 : (int) round((strtotime($y) - strtotime($a)) / 86400) + 1;
        return $hit + ['days' => $days, 'before' => $avg(date('Y-m-d', strtotime($hit['date'] . ' -7 day')), date('Y-m-d', strtotime($hit['date'] . ' -1 day'))), 'after' => $days ? $avg($a, $y) : 0.0];
    }

    /** Toàn bộ kế hoạch: 7 ngày trọn gần nhất cho quảng cáo, 30 ngày cho lãi gộp sản phẩm. */
    public static function build(): array
    {
        $y = date('Y-m-d', strtotime('-1 day'));
        $f7 = date('Y-m-d', strtotime('-7 day'));
        $f30 = date('Y-m-d', strtotime('-30 day'));
        AutoSync::ensureAds($f30);
        $db = self::db();
        $d30 = TikTokAds::dashboard($f30, $y);
        $set = $d30['settings']['vat_pct'] / 100;
        $vat = max($set, date('Y-m-d', strtotime('+7 day')) >= '2027-01-01' ? self::VAT_2027 : 0.0);
        $products = self::products($f30, $y, $d30['avgRatio']);
        $tt = array_column($d30['spu'], 'tt_rev', 'product_id');
        $title = array_column($d30['spu'], 'title', 'product_id');
        $rates = [];
        foreach (TikTokAds::accounts() as $a) {
            $rates[$a['advertiser_id']] = TikTokAds::rateFor((string) $a['currency']);
        }
        $daily = $w = [];
        $st = $db->prepare('SELECT campaign_id, advertiser_id, DATE(stat_hour) d, SUM(cost) c, SUM(revenue) r, SUM(orders) o FROM tiktok_ads_hourly WHERE stat_hour >= ? AND stat_hour < CURDATE() GROUP BY campaign_id, advertiser_id, DATE(stat_hour)');
        $st->execute([$f30 . ' 00:00:00']);
        foreach ($st->fetchAll() as $x) {
            $r = $rates[$x['advertiser_id']] ?? 1.0;
            $daily[$x['campaign_id']][$x['d']] = [(float) $x['c'] * $r, (float) $x['r'] * $r, (int) $x['o']];
        }
        $st = $db->prepare('SELECT campaign_id, item_group_id, SUM(revenue) r, SUM(cost) c FROM tiktok_ads_spu WHERE stat_date BETWEEN ? AND ? GROUP BY campaign_id, item_group_id');
        $st->execute([$f30, $y]);
        foreach ($st->fetchAll() as $x) {
            $w[$x['campaign_id']][(string) $x['item_group_id']] = (float) $x['r'] ?: (float) $x['c'];
        }
        $targets = [];
        $st = $db->prepare('SELECT campaign_id, stat_date, roas_bid FROM tiktok_ads_targets WHERE stat_date >= ?');
        $st->execute([$f30]);
        foreach ($st->fetchAll() as $x) {
            $targets[$x['campaign_id']][$x['stat_date']] = $x['roas_bid'] !== null ? (float) $x['roas_bid'] : null;
        }
        $shopKeep = self::keep($tt, $products, $tt, $vat);
        $running = []; // sản phẩm đang có chiến dịch bật
        foreach ($d30['campaigns'] as $c) {
            if ($c['status'] === 'ENABLE' && $c['type'] !== 'LIVE_GMV_MAX') {
                foreach ($c['items'] ?: array_keys($w[$c['id']] ?? []) as $p) {
                    $running[(string) $p] = $c['name'];
                }
            }
        }
        $on = $off = $idle = [];
        foreach ($d30['campaigns'] as $c) {
            $dd = $daily[$c['id']] ?? [];
            $live = $c['type'] === 'LIVE_GMV_MAX';
            $s7 = array_filter($dd, static fn ($k) => $k >= $f7, ARRAY_FILTER_USE_KEY);
            $x = ['id' => $c['id'], 'name' => $c['name'] !== '' ? $c['name'] : '#' . $c['id'], 'live' => $live, 'target' => $c['roas_bid'], 'budget' => $c['budget'], 'edits' => $c['edits']];
            $x['mk'] = $live ? $shopKeep : self::keep($w[$c['id']] ?? [], $products, $tt, $vat);
            if ($c['status'] === 'ENABLE') {
                $x['cost'] = array_sum(array_column($s7, 0));
                $x['rev'] = array_sum(array_column($s7, 1));
                $x['orders'] = array_sum(array_column($s7, 2));
                if ($x['cost'] <= 0) {
                    $idle[] = $x;
                    continue;
                }
                $x['roi'] = $x['rev'] / $x['cost'];
                $x['ran'] = count(array_filter($dd, static fn ($v) => $v[0] > 0)); // ngày trọn có tiêu tiền trong 30 ngày
                $x['max'] = max(array_column($s7, 0));
                $x['peak'] = max(array_column(array_filter($dd, static fn ($k) => $k >= date('Y-m-d', strtotime('-14 day')), ARRAY_FILTER_USE_KEY), 1));
                $x['changed'] = self::effect($targets[$c['id']] ?? [], $dd, $x['mk']);
                $x['gift'] = $x['gift_cost'] = 0;
                foreach (array_keys($w[$c['id']] ?? []) as $p) {
                    $x['gift'] += $products[$p]['gift'] ?? 0;
                    $x['gift_cost'] += $products[$p]['gift_cost'] ?? 0;
                }
                $on[] = $x + self::decide($x) + ['video' => self::videoSummary((string) $c['id'])];
            } elseif ($c['cost'] >= 1000000) {
                $act = array_filter($dd, static fn ($v) => $v[0] > 0);
                $last = max(array_keys($act));
                $x += ['cost' => $c['cost'], 'rev' => $c['tt_rev'], 'orders' => $c['tt_orders'], 'roi' => $c['tt_rev'] / $c['cost'], 'last' => $last, 'days' => count($act)];
                $x['need'] = $x['mk'] > 0 ? 1 / $x['mk'] : null;
                $x['left'] = $x['mk'] !== null ? ($x['rev'] * $x['mk'] - $x['cost']) / max(1, count($act)) : null;
                $x['by'] = $live ? [] : self::covered($w[$c['id']] ?? [], $running);
                $x['good'] = $x['need'] !== null && $x['roi'] >= $x['need'] * self::SAFE;
                $x['roi_new'] = $x['good'] ? max(round($x['need'] * self::SAFE, 1), round($x['roi'], 1)) : null;
                $x['budget_new'] = $x['good'] ? max(500000.0, ceil(2 * max(array_column($act, 1)) / $x['roi_new'] / 100000) * 100000) : null;
                $off[] = $x;
            }
        }
        $ord = ['cat' => 0, 'lui' => 1, 'tang' => 2, 'cho' => 3, 'giu' => 4, 'thieu' => 5];
        usort($on, static fn ($a, $b) => [$ord[$a['act']], -$a['cost']] <=> [$ord[$b['act']], -$b['cost']]);
        usort($off, static fn ($a, $b) => ($b['left'] ?? 0) <=> ($a['left'] ?? 0));
        return ['from' => $f7, 'to' => $y, 'from30' => $f30, 'vat' => $vat, 'vatSet' => $set, 'on' => $on, 'off' => $off, 'idle' => $idle, 'keep' => $shopKeep, 'titles' => $title,
            'weeks' => self::weeks($products, $set, array_sum($rates) > 0 ? $rates : []), 'write' => $d30['writeOk']];
    }

    /** Chiến dịch đang bật đã gánh từ 70% doanh thu của các sản phẩm này; dưới mức đó coi như chưa có thay thế. @return list<string> */
    public static function covered(array $weights, array $running): array
    {
        $on = array_intersect_key($weights, $running);
        return $on && array_sum($on) >= array_sum($weights) * 0.7 ? array_values(array_unique(array_intersect_key($running, $on))) : [];
    }

    /** 8 tuần gần nhất: tiêu quảng cáo nhiều hơn thì cả shop có lãi hơn không. Chỉ lấy tuần có đủ số quảng cáo và đơn. */
    private static function weeks(array $products, float $vat, array $rates): array
    {
        $rev = array_sum(array_column($products, 'rev'));
        if ($rev <= 0) {
            return [];
        }
        $m = (array_sum(array_column($products, 'payout')) - $rev * $vat - array_sum(array_column($products, 'cogs'))) / $rev;
        $cover = (string) Settings::get('tt_ads_cover', '');
        $st = self::db()->prepare('SELECT advertiser_id, SUM(cost) c, SUM(revenue) r FROM tiktok_ads_hourly WHERE stat_hour >= ? AND stat_hour < ? GROUP BY advertiser_id');
        $out = [];
        for ($i = 1; $i <= 8; $i++) {
            $a = date('Y-m-d', strtotime('-' . $i * 7 . ' day'));
            $b = date('Y-m-d', strtotime("$a +7 day"));
            if ($cover === '' || $a < $cover) {
                break;
            }
            $st->execute([$a . ' 00:00:00', $b . ' 00:00:00']);
            $cost = $tt = 0.0;
            foreach ($st->fetchAll() as $x) {
                $cost += (float) $x['c'] * ($rates[$x['advertiser_id']] ?? 1.0);
                $tt += (float) $x['r'] * ($rates[$x['advertiser_id']] ?? 1.0);
            }
            $sold = array_sum(array_column(Metrics::orders('TikTok Shop', strtotime($a), strtotime($b)), 1));
            if ($cost <= 0 || $sold <= 0) {
                break;
            }
            $out[] = ['from' => $a, 'to' => date('Y-m-d', strtotime("$b -1 day")), 'cost' => $cost / 7, 'roi' => $tt / $cost, 'rev' => $sold / 7, 'left' => ($sold * $m - $cost) / 7];
        }
        return $out;
    }

    /** Video nên nhân thêm / nên loại của 1 chiến dịch (bản tóm tắt làm sẵn khi đồng bộ, không đọc cả nghìn video lúc mở trang). */
    private static function videoSummary(string $cid): ?array
    {
        $st = self::db()->prepare('SELECT data, fetched_at FROM tiktok_ads_cache WHERE k = ?');
        $st->execute(['gp7:' . $cid]);
        $r = $st->fetch();
        $d = $r ? json_decode((string) $r['data'], true) : null;
        return is_array($d) ? $d + ['at' => (int) $r['fetched_at']] : null;
    }

    /** Chạy trong lượt tự đồng bộ: ghi mục tiêu hôm nay + tóm tắt video của chiến dịch đang tiêu tiền. */
    public static function auto(int $deadline): array
    {
        self::snapshot();
        $db = self::db();
        $f7 = date('Y-m-d', strtotime('-6 day'));
        $n = 0;
        $rows = $db->query("SELECT v.k, v.campaign_id, v.fetched_at, c.roas_bid, c.budget, a.currency FROM tiktok_ads_cache v JOIN tiktok_ads_campaigns c ON c.campaign_id = v.campaign_id AND c.operation_status = 'ENABLE'
            JOIN tiktok_ads_accounts a ON a.advertiser_id = c.advertiser_id LEFT JOIN tiktok_ads_cache g ON g.k = CONCAT('gp7:', v.campaign_id)
            WHERE v.k LIKE 'v7:%' AND v.data IS NOT NULL AND (g.k IS NULL OR g.fetched_at < v.fetched_at)")->fetchAll();
        foreach ($rows as $c) {
            if (time() > $deadline - 30) {
                break;
            }
            $cid = (string) $c['campaign_id'];
            $rate = TikTokAds::rateFor((string) $c['currency']);
            $st = $db->prepare('SELECT data FROM tiktok_ads_cache WHERE k = ?'); // từng dòng một: mỗi dòng nặng vài MB
            $st->execute([$c['k']]);
            $v = array_map(static fn (array $x): array => TikTokAds::deriveVideo($x, $rate), json_decode((string) $st->fetchColumn(), true) ?: []);
            $st = $db->prepare('SELECT SUM(cost) c, SUM(revenue) r, SUM(orders) o FROM tiktok_ads_hourly WHERE campaign_id = ? AND stat_hour >= ?');
            $st->execute([$cid, $f7 . ' 00:00:00']);
            $s = $st->fetch() ?: [];
            $vc = TikTokAds::countVideos($v);
            $ins = TikTokAds::videoInsights($v, $vc, ['roas_bid' => $c['roas_bid'] !== null ? (float) $c['roas_bid'] : null, 'budget' => $c['budget'] !== null ? (float) $c['budget'] * $rate : null,
                'cost7' => (float) ($s['c'] ?? 0) * $rate, 'rev7' => (float) ($s['r'] ?? 0) * $rate, 'orders7' => (int) ($s['o'] ?? 0), 'costToday' => 0.0]);
            unset($v);
            $save = $db->prepare('REPLACE INTO tiktok_ads_cache (k, campaign_id, data, error, fetched_at) VALUES (?, ?, ?, NULL, ?)');
            $save->execute(['gp7:' . $cid, $cid, json_encode(self::pick($ins, $vc), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), (int) $c['fetched_at']]);
            unset($ins);
            $n++;
        }
        return $n ? ['Kế hoạch GMV Max: tóm tắt video ' . $n . ' chiến dịch'] : [];
    }

    private static function pick(array $ins, array $vc): array
    {
        $f = static fn (array $x): array => ['id' => (string) $x['id'], 'account' => (string) $x['account'], 'title' => mb_substr((string) ($x['title'] ?? ''), 0, 90), 'cost' => round($x['cost']), 'rev' => round($x['rev']),
            'orders' => (int) $x['orders'], 'roi' => $x['roi'] !== null ? round($x['roi'], 1) : null];
        $bad = array_values(array_filter($ins['badAll'] ?? [], static fn ($x) => ($x['kind'] ?? '') === 'roi'));
        return ['good' => array_map($f, array_slice($ins['goodAll'] ?? $ins['good'] ?? [], 0, 5)), 'bad' => array_map($f, array_slice($bad, 0, 5)), 'nBad' => count($bad), 'badCost' => round(array_sum(array_column($bad, 'cost'))),
            'auth' => (int) ($vc['by']['AUTHORIZATION_NEEDED'] ?? 0)];
    }

    /** Áp dụng đúng số người quản lý vừa xem; kế hoạch đã đổi thì từ chối để xem lại. Hạ trần ngân sách trước rồi mới hạ ROI. */
    public static function apply(string $cid, string $roi, string $budget): string
    {
        foreach (self::build()['on'] as $x) {
            if ($x['id'] !== $cid) {
                continue;
            }
            if ($x['roi_new'] === null || (string) $x['roi_new'] !== $roi || (string) ($x['budget_new'] ?? '') !== $budget) {
                break;
            }
            $out = [];
            if ($x['budget_new'] !== null) {
                $out[] = TikTokAds::update($cid, 'budget', (string) (int) $x['budget_new']);
            }
            try {
                $out[] = TikTokAds::update($cid, 'roas_bid', (string) $x['roi_new']);
            } catch (TikTokAdsError $e) {
                throw new TikTokAdsError(($out ? implode(' ', $out) . ' ' : '') . 'Chưa đổi được ROI mục tiêu: ' . $e->getMessage());
            }
            self::snapshot();
            return implode(' ', $out);
        }
        throw new TikTokAdsError('Kế hoạch vừa cập nhật theo số mới, chưa đổi gì trên TikTok. Xem lại rồi bấm Áp dụng.');
    }

    /** Một dòng cho báo cáo sáng của CEO. */
    public static function text(): string
    {
        $p = self::build();
        $n = array_count_values(array_column($p['on'], 'act'));
        $l = [];
        foreach (['cat' => 'cần siết hoặc dừng', 'lui' => 'nên trả ROI về mức cũ', 'tang' => 'nên hạ ROI một nấc để bán thêm', 'cho' => 'đang chờ đủ 3 ngày'] as $k => $t) {
            if (!empty($n[$k])) {
                $l[] = $n[$k] . ' chiến dịch ' . $t;
            }
        }
        return $l ? 'GMV Max hôm nay: ' . implode(', ', $l) . '. Mở Kế hoạch GMV Max để duyệt.' : '';
    }
}

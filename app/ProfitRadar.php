<?php
declare(strict_types=1);

/**
 * Lợi nhuận & mục tiêu (?p=loi-nhuan): mỗi ngày chỉ ra tiền đang rò ở đâu và còn cách mục tiêu tháng bao xa.
 * Mọi số cộng từ đơn thật, tiền về ví thật và chi quảng cáo thật; cùng định nghĩa với Tổng quan (Metrics::marketplace):
 * lãi = tiền về ví − VAT − giá vốn − chi quảng cáo. CHƯA trừ lương, mặt bằng, vận hành (CRM chưa có số đó).
 * Trang này chỉ đọc: không tự đổi quảng cáo, giá hay tồn kho.
 */
final class ProfitRadar
{
    /** Khoảng giá trị đơn (khách trả): đơn nhỏ gánh phí cố định của sàn nặng hơn. */
    public const BANDS = [60000 => 'Dưới 60.000đ', 100000 => '60.000 - 99.999đ', 200000 => '100.000 - 199.999đ', PHP_INT_MAX => 'Từ 200.000đ'];

    private const SRC = [
        'tiktok' => ['tiktok_orders', 'tiktok_settlements', 'order_id', "('CANCELLED')", "('UNPAID')"],
        'shopee' => ['shopee_orders', 'shopee_settlements', 'order_sn', "('CANCELLED', 'IN_CANCEL')", "('UNPAID')"],
    ];

    /** Giá vốn theo mã SKU sàn (mã của đúng sàn được ưu tiên, giống trang Quảng cáo). @return array<string, float> */
    private static function costs(string $ch): array
    {
        $out = [];
        $keys = $ch === 'shopee' ? ['shopee_sku', 'sku', 'tiktok_sku'] : ['tiktok_sku', 'sku'];
        foreach (Records::query('SELECT sku, tiktok_sku, shopee_sku, cost FROM ka_products WHERE cost IS NOT NULL AND cost > 0') as $p) {
            foreach ($keys as $k) {
                if ((string) $p[$k] !== '') {
                    $out[(string) $p[$k]] ??= (float) $p['cost'];
                }
            }
        }
        return $out;
    }

    /**
     * Cộng từng đơn của 1 sàn trong [$from, $to]: theo SKU, theo cỡ đơn, đơn huỷ, phí tách loại.
     * $ratio = tỉ lệ tiền về ví ÷ khách trả cho đơn sàn chưa có số (Metrics::marketplace trả về).
     */
    public static function scan(string $ch, string $from, string $to, ?float $ratio): array
    {
        [$orders, $settle, $id, $cancelled, $unpaid] = self::SRC[$ch];
        $costs = self::costs($ch);
        $a = strtotime($from . ' 00:00:00');
        $b = strtotime($to . ' 00:00:00 +1 day');
        return DataCache::get('loi-nhuan ' . json_encode([$ch, $a, $b, $ratio, $costs]), [$orders, $settle], static function () use ($orders, $settle, $id, $cancelled, $unpaid, $costs, $a, $b, $ratio): array {
            $out = ['sku' => [], 'band' => [], 'cancel' => ['orders' => 0, 'rev' => 0.0], 'fee' => ['orders' => 0, 'rev' => 0.0, 'platform' => 0.0, 'affiliate' => 0.0, 'shipping' => 0.0, 'other' => 0.0]];
            $st = Users::pdo()->prepare("SELECT o.items_json, o.order_status IN $cancelled AS huy, s.settlement, s.fee_tax, s.affiliate, s.shipping
                FROM $orders o LEFT JOIN $settle s ON s.shop_id = o.shop_id AND s.$id = o.$id WHERE o.create_time >= ? AND o.create_time < ? AND o.order_status NOT IN $unpaid");
            $st->execute([$a, $b]);
            while ($o = $st->fetch()) {
                $items = json_decode((string) $o['items_json'], true) ?: [];
                $rev = 0.0;
                foreach ($items as $it) {
                    $rev += (float) ($it['price'] ?? 0) * (int) ($it['qty'] ?? 1);
                }
                $huy = (bool) $o['huy'];
                if ($huy) {
                    $out['cancel']['orders']++;
                    $out['cancel']['rev'] += $rev;
                }
                $pay = $o['settlement'] !== null ? (float) $o['settlement'] : $rev * ($ratio ?? 1.0);
                $cogs = 0.0;
                $known = true;
                foreach ($items as $it) {
                    $sku = (string) ($it['sku'] ?? '');
                    $k = $sku !== '' ? $sku : '#' . ($it['sku_id'] ?? '') . '|' . ($it['product_id'] ?? '');
                    $q = (int) ($it['qty'] ?? 1);
                    $v = (float) ($it['price'] ?? 0) * $q;
                    $r = &$out['sku'][$k];
                    $r ??= ['sku' => $sku, 'name' => (string) ($it['name'] ?? ''), 'model' => (string) ($it['model'] ?? ''), 'qty' => 0, 'gift' => 0, 'rev' => 0.0, 'payout' => 0.0, 'cogs' => 0.0,
                        'has_cost' => isset($costs[$sku]), 'cancel_qty' => 0, 'cancel_rev' => 0.0, 'pids' => []];
                    if ($huy) {
                        $r['cancel_qty'] += $q;
                        $r['cancel_rev'] += $v;
                        unset($r);
                        continue;
                    }
                    $r['qty'] += $q;
                    $r['gift'] += $v <= 0 ? $q : 0;
                    $r['rev'] += $v;
                    $r['payout'] += $rev > 0 ? $pay * $v / $rev : $pay / count($items);
                    $c = ($costs[$sku] ?? 0.0) * $q;
                    $r['cogs'] += $c;
                    $cogs += $c;
                    $known = $known && isset($costs[$sku]);
                    $pid = (string) ($it['product_id'] ?? '');
                    $r['pids'][$pid] = ($r['pids'][$pid] ?? 0.0) + $v;
                    unset($r);
                }
                if ($huy || $rev <= 0) {
                    continue; // đơn 0đ (hàng mẫu) không phải đơn bán
                }
                foreach (self::BANDS as $max => $label) {
                    if ($rev < $max) {
                        $g = &$out['band'][$label];
                        $g ??= ['orders' => 0, 'rev' => 0.0, 'payout' => 0.0, 'cogs' => 0.0, 'no_cost' => 0];
                        $g['orders']++;
                        $g['rev'] += $rev;
                        $g['payout'] += $pay;
                        $g['cogs'] += $cogs;
                        $g['no_cost'] += $known ? 0 : 1;
                        unset($g);
                        break;
                    }
                }
                if ($o['settlement'] !== null) {
                    $f = &$out['fee'];
                    $f['orders']++;
                    $f['rev'] += $rev;
                    $platform = (float) $o['fee_tax'];
                    // TikTok gộp hoa hồng vào tổng phí, Shopee ghi riêng
                    $platform = $orders === 'tiktok_orders' ? max(0.0, $platform - (float) $o['affiliate']) : $platform;
                    $f['platform'] += $platform;
                    $f['affiliate'] += (float) $o['affiliate'];
                    $f['shipping'] += (float) $o['shipping'];
                    $f['other'] += $rev - (float) $o['settlement'] - $platform - (float) $o['affiliate'] - (float) $o['shipping'];
                    unset($f);
                }
            }
            return $out;
        });
    }

    /** Lãi từng SKU gộp các sàn. Chi QC của sản phẩm chia cho SKU theo doanh thu; phần sàn không gắn sản phẩm (LIVE...) chia theo doanh thu cả sàn. */
    public static function skus(array $scans, array $ads, float $vat): array
    {
        $out = [];
        foreach ($scans as $ch => $s) {
            $byPid = [];
            $rev = 0.0;
            foreach ($s['sku'] as $r) {
                $rev += $r['rev'];
                foreach ($r['pids'] as $pid => $v) {
                    $byPid[$pid] = ($byPid[$pid] ?? 0.0) + $v;
                }
            }
            $spu = $ads[$ch]['spu'] ?? [];
            $placed = 0.0;
            foreach ($spu as $pid => $c) {
                $placed += ($byPid[$pid] ?? 0) > 0 ? $c : 0.0;
            }
            $rest = ($ads[$ch]['cost'] ?? 0.0) - $placed;
            foreach ($s['sku'] as $k => $r) {
                $ad = $rev > 0 ? $rest * $r['rev'] / $rev : 0.0;
                foreach ($r['pids'] as $pid => $v) {
                    $ad += ($byPid[$pid] ?? 0) > 0 ? ($spu[$pid] ?? 0.0) * $v / $byPid[$pid] : 0.0;
                }
                $x = &$out[$k];
                $x ??= ['sku' => $r['sku'], 'name' => $r['name'], 'model' => $r['model'], 'qty' => 0, 'gift' => 0, 'rev' => 0.0, 'payout' => 0.0, 'cogs' => 0.0, 'ads' => 0.0, 'has_cost' => true, 'cancel_qty' => 0, 'cancel_rev' => 0.0, 'ch' => []];
                foreach (['qty', 'gift', 'rev', 'payout', 'cogs', 'cancel_qty', 'cancel_rev'] as $f) {
                    $x[$f] += $r[$f];
                }
                $x['ads'] += $ad;
                $x['has_cost'] = $x['has_cost'] && $r['has_cost'];
                $x['ch'][$ch] = $r['rev'];
                unset($x);
            }
        }
        foreach ($out as &$x) {
            $x['profit'] = $x['payout'] - $x['rev'] * $vat - $x['cogs'] - $x['ads'];
            $sold = $x['qty'] - $x['gift'];
            $x['per'] = $sold > 0 ? $x['profit'] / $sold : null;
            $x['pct'] = $x['rev'] > 0 ? $x['profit'] / $x['rev'] * 100 : null;
        }
        unset($x);
        uasort($out, static fn ($a, $b) => $b['profit'] <=> $a['profit']);
        return $out;
    }

    /** Trang + bản tin sáng dùng chung. Kỳ mặc định: 30 ngày đã trọn (tới hết hôm qua). */
    public static function report(string $from, string $to): array
    {
        $days = (int) round((strtotime($to) - strtotime($from)) / 86400) + 1;
        $prevTo = date('Y-m-d', strtotime($from . ' -1 day'));
        $prevFrom = date('Y-m-d', strtotime($from . " -$days day"));
        $mk = Metrics::marketplace($from, $to);
        $t = $mk['total'];
        $vat = TikTokAds::settings()['vat_pct'] / 100;
        $scans = $ads = $camps = $prev = [];
        foreach ($mk['channels'] as $ch => $c) {
            if ($c['state'] !== 'live') {
                continue;
            }
            $d = $ch === 'tiktok' ? TikTokAds::dashboard($from, $to) : ShopeeAds::dashboard($from, $to);
            $scans[$ch] = self::scan($ch, $from, $to, $c['avg_ratio']);
            $ads[$ch] = ['cost' => (float) $c['cost'], 'spu' => array_column($d['spu'], 'cost', 'product_id')];
            foreach ($d['campaigns'] as $x) {
                if ($x['cost'] > 0) {
                    $camps[] = ['ch' => $ch, 'name' => $x['name'] !== '' ? $x['name'] : '#' . $x['id'], 'id' => $x['id'], 'on' => $x['status'] === 'ENABLE', 'live' => $x['type'] === 'LIVE_GMV_MAX',
                        'cost' => $x['cost'], 'rev' => $x['tt_rev'], 'profit' => $x['profit'], 'verdict' => $x['verdict'], 'real' => $x['payout'] > 0, 'last' => self::lastSpend($ch, (string) $x['id'], $from, $to)];
                }
            }
            $prev[$ch] = array_sum(array_column(Metrics::orders($ch === 'tiktok' ? 'TikTok Shop' : 'Shopee', strtotime($prevFrom), strtotime($from)), 1));
        }
        $r = ['from' => $from, 'to' => $to, 'days' => $days, 'prevFrom' => $prevFrom, 'prevTo' => $prevTo, 'mk' => $mk, 't' => $t, 'vat' => $vat, 'scans' => $scans, 'camps' => $camps, 'prev' => $prev,
            'skus' => self::skus($scans, $ads, $vat), 'bands' => self::bands($scans, $vat), 'notes' => []];
        // Phần còn lại trước tiền quảng cáo trên mỗi đồng khách trả: bán thêm 1đ thì được bấy nhiêu để trả quảng cáo và lãi
        $r['margin'] = $t && $t['rev'] > 0 ? ($t['profit'] + $t['cost']) / $t['rev'] : null;
        foreach (Shopee::configured() ? Shopee::shops() : [] as $shop) {
            $h = Shopee::history($shop);
            if (!$h['done'] && $h['from'] > strtotime($prevFrom)) {
                $r['notes'][] = 'Đơn Shopee của ' . $shop['shop_name'] . ' mới tải về tới ngày ' . date('d/m/Y', $h['from']) . ', nên so sánh với kỳ trước chưa đủ.';
                $r['prevPartial'] = true;
            }
        }
        $r['leaks'] = self::leaks($r);
        return $r;
    }

    /** Ngày cuối cùng chiến dịch còn tiêu tiền trong kỳ. */
    private static function lastSpend(string $ch, string $id, string $from, string $to): ?string
    {
        $q = $ch === 'tiktok'
            ? ['SELECT DATE(MAX(stat_hour)) FROM tiktok_ads_hourly WHERE campaign_id = ? AND cost > 0 AND stat_hour >= ? AND stat_hour < ? + INTERVAL 1 DAY']
            : ['SELECT MAX(stat_date) FROM shopee_ads_daily WHERE campaign_id = ? AND cost > 0 AND stat_date BETWEEN ? AND ?'];
        $st = Users::pdo()->prepare($q[0]);
        $st->execute([$id, $from, $to]);
        return $st->fetchColumn() ?: null;
    }

    private static function bands(array $scans, float $vat): array
    {
        $out = [];
        foreach (self::BANDS as $label) {
            foreach ($scans as $s) {
                foreach ($s['band'][$label] ?? [] as $k => $v) {
                    $out[$label][$k] = ($out[$label][$k] ?? 0) + $v;
                }
            }
            if (isset($out[$label])) {
                $o = &$out[$label];
                $o['fee_pct'] = $o['rev'] > 0 ? ($o['rev'] - $o['payout']) / $o['rev'] * 100 : null;
                $o['per'] = ($o['payout'] - $o['rev'] * $vat - $o['cogs']) / $o['orders']; // còn lại mỗi đơn, trước quảng cáo
                unset($o);
            }
        }
        return $out;
    }

    /** Chỗ rò tiền trong kỳ, nhiều tiền xếp trước. 'money' là số tính được, 'how' ghi rõ cách tính. */
    public static function leaks(array $r): array
    {
        $out = [];
        $t = $r['t'];
        if (!$t || $r['margin'] === null) {
            return [];
        }
        $m = max(0.0, $r['margin']);
        $p = static fn (float $x): string => num($x * 100, 1) . '%';
        $name = static fn (string $ch): string => $r['mk']['channels'][$ch]['name'];
        $add = static function (string $key, float $money, string $title, string $how, string $do, string $link) use (&$out): void {
            if ($money >= 100000) {
                $out[] = compact('key', 'money', 'title', 'how', 'do', 'link');
            }
        };
        // 1. Doanh số tụt so với kỳ trước
        $prev = array_sum($r['prev']);
        if ($prev > $t['rev'] && empty($r['prevPartial'])) {
            $add('giam', ($prev - $t['rev']) * $m, 'Doanh số giảm ' . $p(1 - $t['rev'] / $prev) . ' so với ' . $r['days'] . ' ngày trước đó',
                'Khách trả ' . vnd($t['rev']) . ', kỳ trước ' . vnd($prev) . '. Mỗi 100đ khách trả còn ' . num($m * 100, 1) . 'đ trước tiền quảng cáo, nên phần giảm tương đương số tiền bên cạnh.',
                'Mở từng sàn xem nguồn nào tụt (LIVE, video, thẻ sản phẩm) rồi giao người khôi phục.', url('phan-tich-san', ['san' => 'tiktok', 'from' => $r['from'], 'to' => $r['to']]));
        }
        // 2. Chênh lệch phí giữa hai sàn
        $c = array_filter($r['mk']['channels'], static fn ($x) => $x['state'] === 'live' && $x['rev'] > 0);
        if (count($c) > 1) {
            uasort($c, static fn ($a, $b) => $a['fee'] / $a['rev'] <=> $b['fee'] / $b['rev']);
            $lo = array_key_first($c);
            $hi = array_key_last($c);
            $fl = $c[$lo]['fee'] / $c[$lo]['rev'];
            $fh = $c[$hi]['fee'] / $c[$hi]['rev'];
            $f = $r['scans'][$hi]['fee'];
            $parts = $f['rev'] > 0 ? ' Trong đó: phí sàn ' . $p($f['platform'] / $f['rev']) . ', hoa hồng KOC ' . $p($f['affiliate'] / $f['rev']) . ', vận chuyển ' . $p($f['shipping'] / $f['rev']) . ', voucher shop và khoản khác ' . $p($f['other'] / $f['rev']) . '.' : '';
            $add('phi', ($fh - $fl) * $c[$hi]['rev'], 'Phí ' . $name($hi) . ' cao hơn ' . $name($lo) . ': ' . $p($fh) . ' so với ' . $p($fl),
                'Tiền chênh = (tỉ lệ phí ' . $name($hi) . ' − ' . $name($lo) . ') × khách trả ' . vnd($c[$hi]['rev']) . '.' . $parts,
                'Xem các gói đang đăng ký (Voucher Xtra, Freeship Xtra, voucher shop), bỏ gói không kéo thêm đơn, hoặc tính lại giá bán riêng cho ' . $name($hi) . '.', url('phan-tich-san', ['san' => $hi, 'from' => $r['from'], 'to' => $r['to']]) . '#so-thuc');
        }
        // 3. Đơn huỷ
        $n = array_sum(array_map(static fn ($s) => $s['cancel']['orders'], $r['scans']));
        $v = array_sum(array_map(static fn ($s) => $s['cancel']['rev'], $r['scans']));
        $add('huy', $v * $m, num($n) . ' đơn bị huỷ, trị giá ' . vnd($v),
            'Lãi trước quảng cáo nếu các đơn này giao được (' . num($m * 100, 1) . '% giá trị). Không thể cứu hết, đây là mức tối đa.',
            'Xem lý do huỷ ở bảng dưới, xác nhận và đóng gói nhanh hơn, nhắn khách ngay khi đơn chờ xử lý.', url('loi-nhuan') . '#don-huy');
        // 4. Chiến dịch có lãi nhưng đã dừng: lãi bình quân mỗi ngày đã chạy × số ngày đã dừng trong kỳ
        $off = 0.0;
        $ls = [];
        foreach ($r['camps'] as $x) {
            if ($x['on'] || !$x['real'] || $x['profit'] <= 0 || $x['cost'] < 1000000 || !$x['last'] || $x['last'] >= date('Y-m-d', strtotime($r['to'] . ' -2 day'))) {
                continue;
            }
            $ran = (int) round((strtotime($x['last']) - strtotime($r['from'])) / 86400) + 1;
            $idle = $r['days'] - $ran;
            $off += $x['profit'] / $ran * $idle;
            $ls[] = '"' . $x['name'] . '" (' . $name($x['ch']) . ', dừng từ ' . date('d/m', strtotime($x['last'])) . ', lãi ước tính ' . vnd($x['profit']) . ')';
        }
        $add('qc-tat', $off, count($ls) . ' chiến dịch đang có lãi đã bị dừng', implode('; ', array_slice($ls, 0, 5)) . '. Tính bằng lãi bình quân mỗi ngày trước khi dừng × số ngày đã dừng. Một phần đơn có thể đã chuyển sang chiến dịch khác nên số thật có thể thấp hơn.',
            'Hỏi người chạy quảng cáo vì sao dừng; nếu không có lý do rõ ràng thì bật lại với ngân sách nhỏ và xem 3 ngày.', url('tiktok-ads', ['from' => $r['from'], 'to' => $r['to']]));
        // 5. Chiến dịch lỗ
        $bad = array_filter($r['camps'], static fn ($x) => $x['profit'] < 0 && !($x['live'] && !$x['real']));
        usort($bad, static fn ($a, $b) => $a['profit'] <=> $b['profit']);
        $add('qc-lo', -array_sum(array_column($bad, 'profit')), count($bad) . ' chiến dịch quảng cáo lỗ',
            implode('; ', array_map(static fn ($x) => '"' . mb_strimwidth($x['name'], 0, 60, '…') . '" (' . $name($x['ch']) . ') lỗ ' . vnd(-$x['profit']), array_slice($bad, 0, 5))) . '.',
            'Tắt hoặc nâng ROI mục tiêu các chiến dịch này.', url($bad && $bad[0]['ch'] === 'shopee' ? 'shopee-ads' : 'tiktok-ads', ['from' => $r['from'], 'to' => $r['to']]));
        // 6. SKU lỗ
        $sk = array_filter($r['skus'], static fn ($x) => $x['has_cost'] && $x['rev'] > 0 && $x['profit'] < 0);
        $add('sku-lo', -array_sum(array_column($sk, 'profit')), count($sk) . ' SKU đang bán lỗ sau quảng cáo',
            implode('; ', array_map(static fn ($x) => ($x['sku'] ?: $x['name']) . ' lỗ ' . vnd(-$x['profit']), array_slice(array_reverse($sk), 0, 6))) . '.',
            'Tăng giá, gộp vào combo hoặc ngừng chạy quảng cáo cho SKU này.', url('loi-nhuan') . '#lai-sku');
        usort($out, static fn ($a, $b) => $b['money'] <=> $a['money']);
        return $out;
    }

    /**
     * Khoảng cách tới mục tiêu tháng $ym (ka_settings rev_target_YYYY-MM, khách trả mọi kênh).
     * Tốc độ hiện tại = trung bình 7 ngày đã trọn gần nhất.
     */
    public static function goal(string $ym): array
    {
        $y = date('Y-m-d', strtotime('-1 day'));
        $w = Metrics::dailyAll(date('Y-m-d', strtotime('-7 day')), $y);
        $m30 = Metrics::dailyAll(date('Y-m-d', strtotime('-30 day')), $y);
        $target = (float) Settings::get('rev_target_' . $ym, '0');
        $first = $ym . '-01';
        $dim = (int) date('t', strtotime($first));
        $future = $first > date('Y-m-d');
        $done = $future ? 0.0 : array_sum(Metrics::dailyAll($first, min(date('Y-m-d'), date('Y-m-t', strtotime($first)))));
        $left = $future ? $dim : max(0, $dim - (int) date('j') + 1);
        $rate = array_sum($w) / 7;
        arsort($m30);
        $ch = [];
        foreach (['TikTok Shop', 'Shopee'] as $c) {
            $ch[$c] = array_sum(array_column(Metrics::orders($c, strtotime(date('Y-m-d', strtotime('-7 day'))), strtotime('today')), 1)) / 7;
        }
        $ch['Đơn tay (đại lý / sỉ)'] = Metrics::offline(date('Y-m-d', strtotime('-7 day')), $y)['rev'] / 7;
        return ['ym' => $ym, 'target' => $target, 'done' => $done, 'left' => $left, 'days' => $dim, 'future' => $future, 'rate' => $rate, 'rate30' => array_sum($m30) / 30, 'channels' => $ch,
            'best' => [(string) array_key_first($m30), (float) reset($m30)], 'need' => $target > 0 && $left > 0 ? max(0.0, $target - $done) / $left : null, 'project' => $done + $rate * ($future ? $dim : max(0, $left - 1))];
    }

    /** Lý do huỷ sàn trả về, gộp theo sàn. @return array{rows: list<array>, known: int, all: int} */
    public static function cancelReasons(string $from, string $to): array
    {
        $rows = [];
        $known = $all = 0;
        foreach (self::SRC as $ch => [$table, , , $cancelled]) {
            try {
                self::cancelColumns($table);
                $st = Users::pdo()->prepare("SELECT cancel_by, cancel_reason, COUNT(*) n, SUM(items_value) v FROM $table WHERE create_time >= ? AND create_time < ? AND order_status IN $cancelled GROUP BY cancel_by, cancel_reason");
                $st->execute([strtotime($from), strtotime($to . ' +1 day')]);
                foreach ($st->fetchAll() as $x) {
                    $all += (int) $x['n'];
                    if ((string) $x['cancel_reason'] === '') {
                        continue;
                    }
                    $known += (int) $x['n'];
                    $rows[] = ['ch' => $ch, 'by' => (string) $x['cancel_by'], 'reason' => (string) $x['cancel_reason'], 'n' => (int) $x['n'], 'rev' => (float) $x['v']];
                }
            } catch (Throwable $e) {
                error_log('loi-nhuan huy: ' . $e->getMessage());
            }
        }
        usort($rows, static fn ($a, $b) => $b['n'] <=> $a['n']);
        return ['rows' => $rows, 'known' => $known, 'all' => $all];
    }

    /** Cột lý do huỷ: NULL = chưa hỏi sàn, '' = đã hỏi mà sàn không trả. */
    private static function cancelColumns(string $table): void
    {
        static $done = [];
        if (isset($done[$table])) {
            return;
        }
        $pdo = Users::pdo();
        if (!$pdo->query("SHOW COLUMNS FROM $table LIKE 'cancel_reason'")->fetch()) {
            $pdo->exec("ALTER TABLE $table ADD COLUMN cancel_by VARCHAR(30) NULL, ADD COLUMN cancel_reason VARCHAR(190) NULL");
        }
        $done[$table] = true;
    }

    /** Hỏi sàn lý do của đơn huỷ chưa có (mới nhất trước, 60 ngày, 50 đơn / lần gọi). $ask nhận danh sách mã đơn, trả [mã => [ai huỷ, lý do]]. */
    public static function fillCancel(string $table, string $id, int|string $shopId, int $deadline, callable $ask): int
    {
        self::cancelColumns($table);
        $pdo = Users::pdo();
        $sel = $pdo->prepare("SELECT $id FROM $table WHERE shop_id = ? AND order_status = 'CANCELLED' AND cancel_reason IS NULL AND create_time >= ? ORDER BY create_time DESC LIMIT 50");
        $up = $pdo->prepare("UPDATE $table SET cancel_by = ?, cancel_reason = ? WHERE shop_id = ? AND $id = ?");
        $n = 0;
        while (time() < $deadline) {
            $sel->execute([$shopId, time() - 60 * 86400]);
            $ids = array_map('strval', $sel->fetchAll(PDO::FETCH_COLUMN));
            if (!$ids) {
                break;
            }
            $got = $ask($ids);
            foreach ($ids as $x) {
                $up->execute([mb_substr($got[$x][0] ?? '', 0, 30), mb_substr($got[$x][1] ?? '', 0, 190), $shopId, $x]);
                $n++;
            }
        }
        return $n;
    }

    /** Chạy trong lượt tự đồng bộ. */
    public static function auto(int $deadline): array
    {
        $out = [];
        foreach (TikTokShop::configured() ? TikTokShop::shops() : [] as $s) {
            if (time() < $deadline - 60 && ($n = TikTokShop::cancelReasons((string) $s['shop_id'], min($deadline - 60, time() + 25)))) {
                $out[] = 'Lý do huỷ TikTok: ' . $n . ' đơn';
            }
        }
        foreach (Shopee::configured() ? Shopee::shops() : [] as $s) {
            if (time() < $deadline - 60 && ($n = Shopee::cancelReasons((int) $s['shop_id'], min($deadline - 60, time() + 25)))) {
                $out[] = 'Lý do huỷ Shopee: ' . $n . ' đơn';
            }
        }
        return $out;
    }

    /** Tháng đang nhắm tới: tháng này, hoặc tháng sau khi còn dưới 7 ngày và tháng sau đã có mục tiêu. */
    public static function month(): string
    {
        $next = date('Y-m', strtotime('first day of next month'));
        return (int) date('t') - (int) date('j') < 7 && (float) Settings::get('rev_target_' . $next, '0') > 0 ? $next : date('Y-m');
    }

    /** Phần Lợi nhuận trong báo cáo sáng của CEO. */
    public static function text(): string
    {
        $to = date('Y-m-d', strtotime('-1 day'));
        $r = self::report(date('Y-m-d', strtotime('-30 day')), $to);
        if (!$r['t']) {
            return '';
        }
        $l = ['Lợi nhuận 30 ngày tới ' . date('d/m', strtotime($to)) . ': lãi ' . vnd($r['t']['profit']) . ' trên khách trả ' . vnd($r['t']['rev']) . ' (chưa trừ lương, mặt bằng, vận hành)'];
        $g = self::goal(self::month());
        if ($g['target'] > 0) {
            $l[] = '   • Mục tiêu tháng ' . date('m/Y', strtotime($g['ym'] . '-01')) . ': ' . vnd($g['target']) . ', cần ' . vnd((float) $g['need']) . '/ngày, 7 ngày qua đang bán ' . vnd($g['rate']) . '/ngày';
        }
        foreach (array_slice($r['leaks'], 0, 3) as $i => $x) {
            $l[] = '   ' . ($i + 1) . '. ' . $x['title'] . ' (khoảng ' . vnd($x['money']) . '). ' . $x['do'];
        }
        return implode("\n", $l);
    }
}

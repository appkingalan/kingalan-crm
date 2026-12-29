<?php
declare(strict_types=1);

/**
 * Phân tích video TikTok (?p=phan-tich-video và khung trên Dashboard CEO).
 * Ghép 3 nguồn thật theo mã video:
 *  - TikTok Shop Analytics: GMV, đơn SKU, món bán, lượt xem, CTR từng video + GMV video từng ngày (quyền data.shop_analytics.public.read);
 *  - GMV Max: chi phí, doanh thu quảng cáo từng video => ROAS;
 *  - đơn affiliate + trạng thái đơn: món bị huỷ / hoàn. Chỉ video KOC có, vì TikTok không cho biết đơn của video kênh shop.
 * Lấy nền 2 lần / ngày rồi lưu gọn vào bảng riêng, trang chỉ đọc bảng nên mở nhanh. Thiếu nguồn nào thì ghi rõ, không ước đoán.
 */
final class VideoReport
{
    /** Kỳ xem (số ngày, tính tới ngày cuối TikTok đã chốt số). */
    public const WINDOWS = [7, 30];
    /** Kỳ phụ: 7 ngày liền trước, để biết video đang lên hay xuống. */
    private const BEFORE = -7;
    public const MIN_VIEWS = 5000;
    public const MIN_UNITS = 5;
    public const LOSS = 25.0;
    public const ROAS_LOW = 0.7;
    private const DAYS_KEPT = 62;
    private const EVERY = 43200;
    private const MAX_PAGES = 60;
    private static bool $ready = false;

    /** Các nhóm đề xuất: khoá => [mức: bad|warn|ok|info, tên bộ lọc]. */
    public const ACTIONS = [
        'hoan' => ['bad', 'Hoàn huỷ cao'], 'dot' => ['bad', 'Chi QC không ra đơn'], 'roas' => ['warn', 'ROAS thấp'], 'xem' => ['warn', 'Nhiều xem, chưa bán'],
        'giam' => ['warn', 'Đang giảm'], 'tot' => ['ok', 'Ra đơn tốt'], 'qc' => ['info', 'Bán tốt, chưa chạy QC'],
    ];

    public static function db(): PDO
    {
        $pdo = Records::pdo() ?? throw new RuntimeException('Chưa kết nối được cơ sở dữ liệu.');
        if (!self::$ready) {
            $t = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $pdo->exec("CREATE TABLE IF NOT EXISTS tiktok_video_perf (
                shop_id VARCHAR(40) NOT NULL,
                win SMALLINT NOT NULL,
                id VARCHAR(40) NOT NULL,
                title VARCHAR(300) NOT NULL DEFAULT '',
                username VARCHAR(120) NOT NULL DEFAULT '',
                product VARCHAR(255) NOT NULL DEFAULT '',
                posted INT UNSIGNED NOT NULL DEFAULT 0,
                gmv DECIMAL(16,2) NOT NULL DEFAULT 0,
                orders INT NOT NULL DEFAULT 0,
                units INT NOT NULL DEFAULT 0,
                views BIGINT NULL,
                ctr DECIMAL(8,2) NULL,
                cost DECIMAL(16,2) NOT NULL DEFAULT 0,
                ad_rev DECIMAL(16,2) NOT NULL DEFAULT 0,
                ad_orders INT NOT NULL DEFAULT 0,
                campaign_id VARCHAR(40) NOT NULL DEFAULT '',
                aff_units INT NOT NULL DEFAULT 0,
                lost_units INT NOT NULL DEFAULT 0,
                PRIMARY KEY (shop_id, win, id)
            )" . $t);
            $pdo->exec("CREATE TABLE IF NOT EXISTS tiktok_video_days (
                shop_id VARCHAR(40) NOT NULL,
                day DATE NOT NULL,
                gmv DECIMAL(16,2) NOT NULL DEFAULT 0,
                orders INT NOT NULL DEFAULT 0,
                units INT NOT NULL DEFAULT 0,
                PRIMARY KEY (shop_id, day)
            )" . $t);
            self::$ready = true;
        }
        return $pdo;
    }

    /** Shop đang xem: theo mã, không có thì shop đầu tiên có số. */
    public static function shop(string $id): ?array
    {
        if (!TikTokShop::configured()) {
            return null;
        }
        $all = array_column(TikTokShop::shops(), null, 'shop_id');
        foreach ($id === '' ? $all : [] as $s) {
            if (self::state((string) $s['shop_id'])['win']) {
                return $s;
            }
        }
        return $all[$id] ?? (reset($all) ?: null);
    }

    /** @return array{at:int,try:int,error:string,latest:string,win:array} */
    public static function state(string $shopId): array
    {
        $s = json_decode((string) Settings::get('tt_video_' . $shopId, ''), true);
        return (is_array($s) ? $s : []) + ['at' => 0, 'try' => 0, 'error' => '', 'latest' => '', 'win' => []];
    }

    private static function save(string $shopId, array $s): void
    {
        Settings::set('tt_video_' . $shopId, json_encode($s, JSON_UNESCAPED_UNICODE));
    }

    // ------------------------------------------------------------------ Lấy số (chạy nền)

    /** Cron 10 phút / lần gọi; mỗi shop chỉ lấy lại khi TikTok chốt thêm ngày mới hoặc số đã quá 12 giờ. */
    public static function cron(int $budget = 240, bool $force = false): array
    {
        if (!TikTokShop::configured()) {
            return [];
        }
        $db = self::db();
        if (!(int) $db->query("SELECT GET_LOCK('ka_video_report', 0)")->fetchColumn()) {
            return [];
        }
        $until = time() + $budget;
        $out = [];
        try {
            foreach (TikTokShop::shops() as $shop) {
                $s = self::state((string) $shop['shop_id']);
                // Lỗi thì 1 giờ sau thử lại; bình thường 1 giờ hỏi xem có ngày mới không
                if (time() > $until - 60 || (!$force && time() - $s['try'] < 3600 && !self::missing($s))) {
                    continue;
                }
                $out[] = self::sync((string) $shop['shop_id'], $until, $force);
            }
        } finally {
            $db->query("SELECT RELEASE_LOCK('ka_video_report')");
        }
        return $out;
    }

    /** Lượt trước hết giờ khi chưa đủ các kỳ (không lỗi): lượt sau làm tiếp ngay. */
    private static function missing(array $s): bool
    {
        return $s['error'] === '' && $s['latest'] !== '' && array_diff([...self::WINDOWS, self::BEFORE], array_keys(array_filter($s['win'], static fn ($w) => $w['to'] === $s['latest'] || $w['next'] === $s['latest'])));
    }

    private static function sync(string $shopId, int $until, bool $force): string
    {
        $s = self::state($shopId);
        $s['try'] = time();
        self::save($shopId, $s);
        try {
            $shop = TikTokShop::freshShop($shopId);
            $s['latest'] = self::syncDays($shop) ?: $s['latest'];
            if ($s['latest'] === '') {
                throw new RuntimeException('TikTok chưa trả số liệu video nào cho shop này.');
            }
            $done = 0;
            foreach ([...self::WINDOWS, self::BEFORE] as $w) {
                $to = $w === self::BEFORE ? date('Y-m-d', strtotime($s['latest'] . ' -7 day')) : $s['latest'];
                $have = $s['win'][$w] ?? null;
                if (!$force && $have && $have['to'] === $to && time() - $have['at'] < self::EVERY) {
                    continue;
                }
                if (time() > $until - 45) {
                    break;
                }
                $from = date('Y-m-d', strtotime($to . ' -' . (abs($w) - 1) . ' day'));
                $r = self::syncWindow($shop, $w, $from, $to, $until);
                $s['win'][$w] = ['from' => $from, 'to' => $to, 'next' => $s['latest'], 'at' => time()] + $r;
                $s['at'] = time();
                self::save($shopId, $s); // xong kỳ nào lưu kỳ đó
                $done += $r['n'];
            }
            $s['error'] = '';
            self::save($shopId, $s);
            return 'Phân tích video: ' . $done . ' dòng, số tới ' . $s['latest'];
        } catch (Throwable $e) {
            $s['error'] = mb_substr($e->getMessage(), 0, 400);
            self::save($shopId, $s);
            return 'Phân tích video LỖI: ' . mb_substr($e->getMessage(), 0, 200);
        }
    }

    /** Cấu trúc TikTok trả về (chỉ tên trường, kiểu, khác 0 hay không; không có giá trị) để dò khi số bị trống. @return string[] */
    public static function shapes(string $shopId): array
    {
        $shape = static function (mixed $v) use (&$shape): string {
            if (is_array($v)) {
                return array_is_list($v) ? '[' . count($v) . ($v ? ' x ' . $shape($v[0]) : '') . ']' : '{' . implode(', ', array_map(static fn ($k) => $k . ':' . $shape($v[$k]), array_keys($v))) . '}';
            }
            return is_numeric($v) ? ((float) $v != 0 ? 'số' : 'số 0') : ($v === null || $v === '' ? 'trống' : gettype($v));
        };
        $shop = TikTokShop::freshShop($shopId);
        $to = self::state($shopId)['latest'] ?: date('Y-m-d', strtotime('-2 day'));
        $q = ['start_date_ge' => date('Y-m-d', strtotime($to . ' -1 day')), 'end_date_lt' => date('Y-m-d', strtotime($to . ' +1 day')), 'currency' => 'LOCAL'];
        $out = [];
        foreach (['202409/shop_videos/overview_performance' => ['granularity' => '1D', 'account_type' => 'ALL'], '202509/shop_videos/overview_performance' => ['granularity' => '1D', 'account_type' => 'ALL'],
            '202409/shop_videos/performance' => ['page_size' => 2, 'sort_field' => 'views', 'sort_order' => 'DESC', 'account_type' => 'ALL'], '202405/shop/performance' => ['granularity' => '1D'], '202509/shop/performance' => ['granularity' => '1D']] as $path => $x) {
            try {
                $out[] = $path . ' ' . $shape(TikTokShop::shopCall($shop, 'GET', '/analytics/' . $path, $q + $x));
            } catch (Throwable $e) {
                $out[] = $path . ' LỖI ' . mb_substr($e->getMessage(), 0, 200);
            }
        }
        return $out;
    }

    private static function money(mixed $m): float
    {
        return (float) (is_array($m) ? ($m['amount'] ?? 0) : $m);
    }

    /** GMV, đơn, món từ video từng ngày. Trả về ngày cuối TikTok đã chốt số. */
    private static function syncDays(array $shop): string
    {
        $id = (string) $shop['shop_id'];
        $st = self::db()->prepare('SELECT COUNT(*) FROM tiktok_video_days WHERE shop_id = ?');
        $st->execute([$id]);
        $back = (int) $st->fetchColumn() >= self::DAYS_KEPT - 5 ? 14 : self::DAYS_KEPT; // số vài ngày gần nhất TikTok còn chỉnh
        $ins = self::db()->prepare('REPLACE INTO tiktok_video_days (shop_id, day, gmv, orders, units) VALUES (?, ?, ?, ?, ?)');
        $latest = '';
        for ($a = strtotime("-$back day"); $a < time(); $a += 28 * 86400) {
            $d = TikTokShop::shopCall($shop, 'GET', '/analytics/202409/shop_videos/overview_performance', ['start_date_ge' => date('Y-m-d', $a),
                'end_date_lt' => date('Y-m-d', min(strtotime('tomorrow'), $a + 28 * 86400)), 'granularity' => '1D', 'currency' => 'LOCAL', 'account_type' => 'ALL']);
            $latest = max($latest, substr((string) ($d['latest_available_date'] ?? ''), 0, 10));
            foreach ($d['performance']['intervals'] ?? [] as $i) {
                $day = substr((string) ($i['start_date'] ?? ''), 0, 10);
                if ($day !== '' && $latest !== '' && $day <= $latest) {
                    $ins->execute([$id, $day, self::money($i['gmv'] ?? 0), (int) ($i['sku_orders'] ?? 0), (int) ($i['units_sold'] ?? 0)]);
                }
            }
        }
        return min($latest, date('Y-m-d', strtotime('-1 day')));
    }

    /**
     * Danh sách video của 1 kỳ. Chỉ lấy video có bán (xếp theo GMV) và video từ 5.000 lượt xem (xếp theo lượt xem),
     * không tải hàng chục nghìn video không có gì để nói.
     */
    private static function fetchVideos(array $shop, string $from, string $to, bool $views, int $until, bool &$cut): array
    {
        $v = [];
        foreach ($views ? ['gmv', 'views'] : ['gmv'] as $sort) {
            $token = '';
            for ($page = 1; ; $page++) {
                $d = TikTokShop::shopCall($shop, 'GET', '/analytics/202409/shop_videos/performance', ['start_date_ge' => $from, 'end_date_lt' => date('Y-m-d', strtotime($to . ' +1 day')),
                    'page_size' => 100, 'sort_field' => $sort, 'sort_order' => 'DESC', 'currency' => 'LOCAL', 'account_type' => 'ALL'] + ($token !== '' ? ['page_token' => $token] : []));
                $end = false;
                foreach ($d['videos'] ?? [] as $x) {
                    $gmv = self::money($x['gmv'] ?? 0);
                    $n = (int) ($x['views'] ?? 0);
                    if ($sort === 'gmv' ? $gmv <= 0 : $n < self::MIN_VIEWS) {
                        $end = true;
                        break;
                    }
                    if (($id = (string) ($x['id'] ?? '')) === '') {
                        continue;
                    }
                    $posted = $x['video_post_time'] ?? 0;
                    $ctr = $x['click_through_rate'] ?? null;
                    $v[$id] = ['title' => (string) ($x['title'] ?? ''), 'username' => ltrim((string) ($x['username'] ?? ''), '@'), 'product' => implode(', ', array_filter(array_map(static fn ($p) => (string) ($p['name'] ?? ''), array_slice($x['products'] ?? [], 0, 2)))),
                        'posted' => is_numeric($posted) ? (int) $posted : (int) strtotime((string) $posted), 'gmv' => $gmv, 'orders' => (int) ($x['sku_orders'] ?? 0), 'units' => (int) ($x['units_sold'] ?? 0),
                        'views' => $n, 'ctr' => $ctr === null ? null : (float) $ctr];
                }
                $token = (string) ($d['next_page_token'] ?? '');
                if ($end || $token === '' || empty($d['videos'])) {
                    break;
                }
                if ($page >= self::MAX_PAGES || time() > $until - 20) {
                    $cut = true;
                    break;
                }
            }
        }
        return $v;
    }

    private static function syncWindow(array $shop, int $w, string $from, string $to, int $until): array
    {
        $id = (string) $shop['shop_id'];
        $cut = false;
        $v = self::fetchVideos($shop, $from, $to, $w !== self::BEFORE, $until, $cut);
        if (!$v && !$cut) {
            $st = self::db()->prepare('SELECT COALESCE(SUM(gmv), 0) FROM tiktok_video_days WHERE shop_id = ? AND day BETWEEN ? AND ?');
            $st->execute([$id, $from, $to]);
            if ((float) $st->fetchColumn() > 0) {
                throw new RuntimeException('TikTok chưa trả danh sách video của kỳ ' . $from . ' - ' . $to . '.');
            }
        }
        $ads = null;
        $adsError = '';
        if ($w !== self::BEFORE && TikTokAds::configured()) {
            try {
                $ads = TikTokAds::videoCosts($from, $to, count(TikTokShop::shops()) > 1 ? $id : '');
            } catch (Throwable $e) {
                $adsError = mb_substr($e->getMessage(), 0, 300);
            }
        }
        $blank = ['title' => '', 'username' => '', 'product' => '', 'posted' => 0, 'gmv' => 0.0, 'orders' => 0, 'units' => 0, 'views' => null, 'ctr' => null];
        foreach ($ads ?? [] as $vid => $a) {
            $v[$vid] ??= ['title' => $a['title'], 'username' => $a['account']] + $blank; // có tiêu tiền nhưng không bán, dưới 5.000 lượt xem
        }
        $loss = $w === self::BEFORE ? [] : self::losses($id, $from, $to);
        $db = self::db();
        $cols = ['title', 'username', 'product', 'posted', 'gmv', 'orders', 'units', 'views', 'ctr'];
        $ins = $db->prepare('REPLACE INTO tiktok_video_perf (shop_id, win, id, ' . implode(', ', $cols) . ', cost, ad_rev, ad_orders, campaign_id, aff_units, lost_units) VALUES (?, ?, ?' . str_repeat(', ?', count($cols) + 6) . ')');
        $db->beginTransaction();
        try {
            $db->prepare('DELETE FROM tiktok_video_perf WHERE shop_id = ? AND win = ?')->execute([$id, $w]);
            foreach ($v as $vid => $x) {
                $a = $ads[$vid] ?? null;
                $x['title'] = mb_substr($x['title'], 0, 300);
                $x['username'] = mb_substr($x['username'], 0, 120);
                $x['product'] = mb_substr($x['product'], 0, 255);
                $ins->execute([$id, $w, (string) $vid, ...array_map(static fn ($c) => $x[$c], $cols), $a['cost'] ?? 0, $a['rev'] ?? 0, $a['orders'] ?? 0, $a['campaign'] ?? '', $loss[$vid][0] ?? 0, $loss[$vid][1] ?? 0]);
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return ['n' => count($v), 'cut' => $cut, 'ads' => $ads !== null, 'ads_error' => $adsError];
    }

    /** Món bán qua đơn affiliate của từng video và số món bị huỷ / hoàn. @return array<string,array{0:int,1:int}> */
    private static function losses(string $shopId, string $from, string $to): array
    {
        TikTokAffiliate::db();
        TikTokShop::db();
        $st = self::db()->prepare("SELECT a.content_id id, SUM(a.quantity) n,
                SUM(IF(a.returned = 1 OR o.order_status IN ('CANCELLED','IN_CANCEL') OR (s.status = 'SETTLED' AND s.revenue <= 0), a.quantity, 0)) lost
            FROM tiktok_aff_orders a
            JOIN tiktok_orders o ON o.shop_id = a.shop_id AND o.order_id = a.order_id
            LEFT JOIN tiktok_settlements s ON s.shop_id = a.shop_id AND s.order_id = a.order_id
            WHERE a.shop_id = ? AND a.content_type = 'VIDEO' AND a.content_id <> '' AND a.gmv > 0 AND a.create_time >= ? AND a.create_time < ? AND o.order_status <> 'UNPAID'
            GROUP BY a.content_id");
        $st->execute([$shopId, strtotime($from . ' 00:00:00'), strtotime($to . ' 00:00:00 +1 day')]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(string) $r['id']] = [(int) $r['n'], (int) $r['lost']];
        }
        return $out;
    }

    // ------------------------------------------------------------------ Báo cáo

    /** Toàn bộ số của trang; null = chưa có số để hiện. */
    public static function report(string $shopId, int $win): ?array
    {
        $s = self::state($shopId);
        $w = $s['win'][$win] ?? null;
        if (!$w) {
            return null;
        }
        $db = self::db();
        $pTo = date('Y-m-d', strtotime($w['from'] . ' -1 day'));
        $pFrom = date('Y-m-d', strtotime($w['from'] . " -$win day"));
        $st = $db->prepare('SELECT day, gmv, orders, units FROM tiktok_video_days WHERE shop_id = ? AND day BETWEEN ? AND ? ORDER BY day');
        $st->execute([$shopId, $pFrom, $w['to']]);
        $days = [];
        $cur = $prev = ['gmv' => 0.0, 'orders' => 0, 'units' => 0, 'n' => 0];
        foreach ($st->fetchAll() as $r) {
            $isCur = $r['day'] >= $w['from'];
            if ($isCur) {
                $days[$r['day']] = (float) $r['gmv'];
                $t = &$cur;
            } else {
                $t = &$prev;
            }
            $t['gmv'] += (float) $r['gmv'];
            $t['orders'] += (int) $r['orders'];
            $t['units'] += (int) $r['units'];
            $t['n']++;
            unset($t);
        }
        $st = $db->prepare('SELECT * FROM tiktok_video_perf WHERE shop_id = ? AND win = ? ORDER BY gmv DESC, cost DESC, id');
        $st->execute([$shopId, $win]);
        $videos = [];
        $sum = ['gmv' => 0.0, 'cost' => 0.0, 'ad_rev' => 0.0, 'ad_orders' => 0, 'aff_units' => 0, 'lost_units' => 0, 'selling' => 0];
        while ($r = $st->fetch()) {
            foreach (['gmv', 'cost', 'ad_rev'] as $k) { $r[$k] = (float) $r[$k]; }
            foreach (['orders', 'units', 'ad_orders', 'aff_units', 'lost_units', 'posted'] as $k) { $r[$k] = (int) $r[$k]; }
            $r['views'] = $r['views'] === null ? null : (int) $r['views'];
            $r['ctr'] = $r['ctr'] === null ? null : (float) $r['ctr'];
            $r['roas'] = $r['cost'] > 0 ? $r['ad_rev'] / $r['cost'] : null;
            $r['loss'] = $r['aff_units'] > 0 ? 100.0 * $r['lost_units'] / $r['aff_units'] : null;
            $r['tags'] = [];
            foreach (['gmv', 'cost', 'ad_rev', 'ad_orders', 'aff_units', 'lost_units'] as $k) { $sum[$k] += $r[$k]; }
            $sum['selling'] += $r['gmv'] > 0 ? 1 : 0;
            $videos[$r['id']] = $r;
        }
        $roas = $sum['cost'] > 0 ? $sum['ad_rev'] / $sum['cost'] : null;
        $cpo = $sum['ad_orders'] > 0 ? $sum['cost'] / $sum['ad_orders'] : null;
        $before = [];
        // Chỉ ở kỳ 30 ngày: danh sách 7 ngày không còn những video đã tụt về 0
        if ($win === 30 && ($s['win'][self::BEFORE]['next'] ?? '') === ($s['win'][7]['to'] ?? '-')) {
            $st = $db->prepare('SELECT a.id, a.gmv p, a.units pu, COALESCE(b.gmv, 0) c FROM tiktok_video_perf a LEFT JOIN tiktok_video_perf b ON b.shop_id = a.shop_id AND b.win = 7 AND b.id = a.id WHERE a.shop_id = ? AND a.win = ? AND a.units >= ?');
            $st->execute([$shopId, self::BEFORE, 2 * self::MIN_UNITS]);
            foreach ($st->fetchAll() as $r) {
                $before[$r['id']] = [(float) $r['p'], (float) $r['c']];
            }
        }
        $act = array_fill_keys(array_keys(self::ACTIONS), ['n' => 0, 'gmv' => 0.0, 'cost' => 0.0]);
        foreach ($videos as $vid => &$x) {
            $lossBad = $x['aff_units'] >= self::MIN_UNITS && $x['loss'] >= self::LOSS;
            $enough = $cpo !== null && $x['cost'] >= $cpo; // chi chưa bằng 1 đơn trung bình thì chưa đủ để chê
            $roasLow = $enough && $x['ad_orders'] > 0 && $x['roas'] < $roas * self::ROAS_LOW;
            $burn = $cpo !== null && $x['ad_orders'] === 0 && $x['cost'] >= 2 * $cpo;
            $good = $x['units'] >= self::MIN_UNITS && !$lossBad && ($x['roas'] === null || $x['roas'] >= $roas);
            $x['before'] = $before[$vid] ?? null;
            $x['tags'] = array_keys(array_filter([
                'hoan' => $lossBad, 'dot' => $burn, 'roas' => $roasLow, 'xem' => $x['views'] !== null && $x['views'] >= self::MIN_VIEWS && $x['gmv'] <= 0 && $x['ad_orders'] === 0,
                'giam' => $x['before'] !== null && $x['before'][1] <= $x['before'][0] / 2, 'tot' => $good, 'qc' => $good && $w['ads'] && $x['cost'] <= 0,
            ]));
            foreach ($x['tags'] as $k) {
                $act[$k]['n']++;
                $act[$k]['gmv'] += $x['gmv'];
                $act[$k]['cost'] += $x['cost'];
            }
        }
        unset($x);
        return ['win' => $win, 'from' => $w['from'], 'to' => $w['to'], 'pFrom' => $pFrom, 'pTo' => $pTo, 'at' => $w['at'], 'cut' => $w['cut'], 'ads' => $w['ads'], 'adsError' => $w['ads_error'], 'error' => $s['error'],
            'days' => $days, 'cur' => $cur, 'prev' => $prev['n'] === $win ? $prev : null, 'videos' => $videos, 'sum' => $sum, 'roas' => $roas, 'cpo' => $cpo,
            'loss' => $sum['aff_units'] > 0 ? 100.0 * $sum['lost_units'] / $sum['aff_units'] : null, 'act' => $act, 'share' => self::share($shopId, $w['from'], $w['to']), 'creators' => self::creators($videos)];
    }

    /** Video chiếm bao nhiêu % GMV toàn shop (số TikTok theo loại nội dung); thiếu ngày thì không nói. */
    private static function share(string $shopId, string $from, string $to): ?float
    {
        $st = MarketAnalytics::db()->prepare("SELECT data_json FROM mkt_shop_perf WHERE platform = 'tiktok' AND shop_id = ? AND day BETWEEN ? AND ?");
        $st->execute([$shopId, $from, $to]);
        $rows = $st->fetchAll(PDO::FETCH_COLUMN);
        if (count($rows) < (int) round((strtotime($to) - strtotime($from)) / 86400) + 1) {
            return null;
        }
        $all = $vid = 0.0;
        foreach ($rows as $j) {
            $d = json_decode((string) $j, true) ?: [];
            $all += (float) ($d['gmv'] ?? 0);
            $vid += (float) ($d['types']['VIDEO'] ?? 0);
        }
        return $all > 0 && $vid > 0 ? 100 * $vid / $all : null;
    }

    /** Gộp theo kênh / KOC, xếp theo GMV. */
    private static function creators(array $videos): array
    {
        $out = [];
        foreach ($videos as $x) {
            if ($x['username'] === '' || $x['gmv'] <= 0) {
                continue;
            }
            $c = &$out[mb_strtolower($x['username'])];
            $c ??= ['name' => $x['username'], 'n' => 0, 'gmv' => 0.0, 'units' => 0, 'aff_units' => 0, 'lost_units' => 0, 'cost' => 0.0, 'ad_rev' => 0.0];
            $c['n']++;
            foreach (['gmv', 'units', 'aff_units', 'lost_units', 'cost', 'ad_rev'] as $k) { $c[$k] += $x[$k]; }
            unset($c);
        }
        usort($out, static fn ($a, $b) => $b['gmv'] <=> $a['gmv']);
        return $out;
    }

    /** Đề xuất hành động: [khoá, mức, tiêu đề, giải thích], việc gấp trước. Nhóm không có video thì bỏ. */
    public static function actions(array $r): array
    {
        $vnd = static fn (float $v): string => num(round($v)) . 'đ';
        $a = $r['act'];
        $n = static fn (string $k): string => num($a[$k]['n']);
        $rs = $r['roas'] !== null ? num($r['roas'], 2) : '';
        $text = [
            'hoan' => [$n('hoan') . ' video có tỷ lệ hoàn huỷ từ ' . num(self::LOSS) . '%', 'Tính trên video KOC bán từ ' . self::MIN_UNITS . ' món. Kiểm tra video có nói đúng về sản phẩm, giá và quà tặng không.'],
            'dot' => [$n('dot') . ' video tiêu tiền quảng cáo, không ra đơn', 'Đã chi ' . $vnd($a['dot']['cost']) . ', mỗi video đã chi ít nhất gấp đôi chi phí 1 đơn trung bình (' . $vnd($r['cpo'] ?? 0) . '). Nên loại khỏi chiến dịch.'],
            'roas' => [$n('roas') . ' video có ROAS thấp hơn ' . num(self::ROAS_LOW * 100) . '% mức chung', 'ROAS chung là ' . $rs . '. Nhóm này đã chi ' . $vnd($a['roas']['cost']) . '. Cân nhắc loại bớt hoặc thay video khác.'],
            'xem' => [$n('xem') . ' video: nhiều lượt xem, chưa bán được', 'Từ ' . num(self::MIN_VIEWS) . ' lượt xem nhưng chưa có GMV: kiểm tra sản phẩm gắn kèm, giá và lời kêu gọi mua trong video.'],
            'giam' => [$n('giam') . ' video đang giảm doanh số từ một nửa', 'So 7 ngày gần nhất với 7 ngày trước đó, tính video từng bán từ ' . 2 * self::MIN_UNITS . ' món / tuần. Nhờ KOC quay thêm bản mới cùng kiểu.'],
            'tot' => [$n('tot') . ' video ra đơn tốt', 'Bán từ ' . self::MIN_UNITS . ' món, hoàn huỷ không cao, ROAS từ mức chung trở lên (nếu có chạy quảng cáo). Giữ ngân sách và đặt thêm video cùng kiểu.'],
            'qc' => [$n('qc') . ' video bán tốt mà chưa tiêu tiền quảng cáo', 'Xin mã uỷ quyền của KOC rồi đưa vào chiến dịch GMV Max để kéo thêm đơn.'],
        ];
        $out = [];
        foreach (self::ACTIONS as $k => [$tone]) {
            if ($a[$k]['n'] > 0) {
                $out[] = [$k, $tone, $text[$k][0], $text[$k][1]];
            }
        }
        return $out;
    }

    /** Nhận xét bằng lời từ chính số trong kỳ. @return string[] */
    public static function insights(array $r): array
    {
        $out = [];
        $vnd = static fn (float $v): string => num(round($v)) . 'đ';
        $g = $r['cur']['gmv'];
        if ($g <= 0) {
            return [];
        }
        $avg = $g / max(1, count($r['days']));
        $line = 'Trung bình mỗi ngày video mang về ' . $vnd($avg);
        if ($r['prev'] && $r['prev']['gmv'] > 0) {
            $p = 100 * ($g - $r['prev']['gmv']) / $r['prev']['gmv'];
            $line .= ', ' . (abs($p) < 1 ? 'ngang với' : ($p > 0 ? 'tăng ' : 'giảm ') . num(abs($p), 1) . '% so với') . ' ' . $r['win'] . ' ngày trước đó';
        }
        $out[] = $line . ($r['share'] !== null ? '. Video chiếm ' . num($r['share'], 1) . '% GMV toàn shop.' : '.');
        if (count($r['days']) > 1) {
            $hi = array_keys($r['days'], max($r['days']))[0];
            $lo = array_keys($r['days'], min($r['days']))[0];
            $d = static fn (string $x): string => date('d/m', strtotime($x));
            $out[] = 'Ngày cao nhất ' . $d($hi) . ' đạt ' . $vnd($r['days'][$hi]) . ', thấp nhất ' . $d($lo) . ' đạt ' . $vnd($r['days'][$lo]) . '.';
        }
        if ($r['sum']['selling'] >= 20 && $r['sum']['gmv'] > 0) {
            $top = array_sum(array_column(array_slice($r['videos'], 0, 10), 'gmv')) / $r['sum']['gmv'] * 100;
            $out[] = '10 video đứng đầu tạo ' . num($top, 1) . '% GMV trong ' . num($r['sum']['selling']) . ' video có đơn.' . ($top >= 50 ? ' Doanh thu đang dồn vào ít video, một video hụt là cả kênh hụt theo.' : '');
        }
        if ($c = $r['creators'][0] ?? null) {
            $out[] = 'Kênh bán tốt nhất: @' . $c['name'] . ' với ' . num($c['n']) . ' video, ' . $vnd($c['gmv']) . ' (' . num(100 * $c['gmv'] / $r['sum']['gmv'], 1) . '% GMV video).';
        }
        $waste = $r['act']['dot']['cost'] + $r['act']['roas']['cost'];
        if ($r['sum']['cost'] > 0 && $waste > 0) {
            $out[] = 'Tiền quảng cáo đang nằm ở video kém: ' . $vnd($waste) . ', bằng ' . num(100 * $waste / $r['sum']['cost'], 1) . '% tổng chi cho video.';
        }
        return $out;
    }

    public static function link(array $x): string
    {
        return 'https://www.tiktok.com/@' . rawurlencode($x['username'] !== '' ? $x['username'] : 'tiktok') . '/video/' . rawurlencode((string) $x['id']);
    }
}

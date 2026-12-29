<?php
declare(strict_types=1);

/**
 * Số liệu phiên LIVE của shop TikTok (Studio Live KA), lấy tự động bằng TikTok Shop Open API:
 *   GET /analytics/{version}/shop_lives/performance  (scope data.shop_analytics.public.read, gói quyền "TikTok Shop Analytics")
 * Chỉ có số liệu SAU khi phiên live kết thúc (TikTok cập nhật theo ngày, latest_available_date), và chỉ cho tài khoản
 * TikTok chính thức / marketing đã liên kết với shop. Chưa được cấp quyền => lưu lỗi dễ hiểu, trang hiện hướng dẫn.
 */
final class TikTokLive
{
    /** Các phiên bản API đã thấy trong tài liệu TikTok, thử lần lượt; bản chạy được lưu ở ka_settings tt_live_ver. */
    public const VERSIONS = ['202509', '202609', '202508'];
    public const SCOPE = 'data.shop_analytics.public.read';

    private static function db(): PDO
    {
        $pdo = TikTokShop::db();
        static $made = false;
        if (!$made) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_lives (
                shop_id VARCHAR(40) NOT NULL, id VARCHAR(40) NOT NULL, title VARCHAR(300) NOT NULL DEFAULT \'\', username VARCHAR(120) NOT NULL DEFAULT \'\',
                start_time INT UNSIGNED NOT NULL DEFAULT 0, end_time INT UNSIGNED NOT NULL DEFAULT 0,
                gmv DECIMAL(16,2) NOT NULL DEFAULT 0, gmv_24h DECIMAL(16,2) NOT NULL DEFAULT 0, sku_orders INT NOT NULL DEFAULT 0, items_sold INT NOT NULL DEFAULT 0,
                customers INT NOT NULL DEFAULT 0, viewers INT NOT NULL DEFAULT 0, views INT NOT NULL DEFAULT 0, pcu INT NOT NULL DEFAULT 0, acu INT NOT NULL DEFAULT 0,
                avg_view_sec INT NOT NULL DEFAULT 0, comments INT NOT NULL DEFAULT 0, likes INT NOT NULL DEFAULT 0, shares INT NOT NULL DEFAULT 0, new_followers INT NOT NULL DEFAULT 0,
                product_impressions INT NOT NULL DEFAULT 0, product_clicks INT NOT NULL DEFAULT 0, ctr VARCHAR(16) NOT NULL DEFAULT \'\', click_to_order VARCHAR(16) NOT NULL DEFAULT \'\',
                raw_json MEDIUMTEXT NULL, synced_at INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (shop_id, id), KEY st (start_time)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $made = true;
        }
        return $pdo;
    }

    /** Tạo bảng nếu chưa có. */
    public static function ready(): void
    {
        self::db();
    }

    /** Lỗi gần nhất (VD chưa có quyền) để trang Studio Live hiện hướng dẫn. */
    public static function state(): array
    {
        return ['at' => (int) Settings::get('tt_live_at', '0'), 'error' => (string) Settings::get('tt_live_error', ''), 'latest' => (string) Settings::get('tt_live_latest', ''),
            'count' => (int) (TikTokShop::configured() ? self::db()->query('SELECT COUNT(*) FROM tiktok_lives')->fetchColumn() : 0)];
    }

    private static function money(mixed $m): float
    {
        return is_array($m) ? (float) ($m['amount'] ?? 0) : (float) $m;
    }

    /** Lưu các phiên TikTok trả về. */
    public static function save(string $shopId, array $sessions): int
    {
        $st = self::db()->prepare('REPLACE INTO tiktok_lives (shop_id, id, title, username, start_time, end_time, gmv, gmv_24h, sku_orders, items_sold, customers, viewers, views, pcu, acu,
            avg_view_sec, comments, likes, shares, new_followers, product_impressions, product_clicks, ctr, click_to_order, raw_json, synced_at) VALUES (' . implode(',', array_fill(0, 26, '?')) . ')');
        $n = 0;
        foreach ($sessions as $s) {
            if (empty($s['id'])) {
                continue;
            }
            $sp = $s['sales_performance'] ?? [];
            $ip = $s['interaction_performance'] ?? [];
            $st->execute([$shopId, (string) $s['id'], mb_substr((string) ($s['title'] ?? ''), 0, 300), (string) ($s['username'] ?? ''), (int) ($s['start_time'] ?? 0), (int) ($s['end_time'] ?? 0),
                self::money($sp['gmv'] ?? 0), self::money($sp['24h_live_gmv'] ?? 0), (int) ($sp['sku_orders'] ?? 0), (int) ($sp['items_sold'] ?? 0), (int) ($sp['customers'] ?? 0),
                (int) ($ip['viewers'] ?? 0), (int) ($ip['views'] ?? 0), (int) ($ip['pcu'] ?? 0), (int) ($ip['acu'] ?? 0), (int) ($ip['avg_viewing_duration'] ?? 0),
                (int) ($ip['comments'] ?? 0), (int) ($ip['likes'] ?? 0), (int) ($ip['shares'] ?? 0), (int) ($ip['new_followers'] ?? 0), (int) ($ip['product_impressions'] ?? 0),
                (int) ($ip['product_clicks'] ?? 0), (string) ($ip['click_through_rate'] ?? ''), (string) ($sp['click_to_order_rate'] ?? ''),
                json_encode($s, JSON_UNESCAPED_UNICODE), time()]);
            $n++;
        }
        return $n;
    }

    /** Đồng bộ (cron, tối đa 2 giờ / lần): lần đầu 60 ngày, sau đó 7 ngày gần nhất (TikTok cập nhật số liệu theo ngày). */
    public static function sync(bool $force = false): ?string
    {
        if (!TikTokShop::configured() || !TikTokShop::shops() || (!$force && time() - (int) Settings::get('tt_live_at', '0') < 7200)) {
            return null;
        }
        Settings::set('tt_live_at', (string) time());
        $days = self::db()->query('SELECT COUNT(*) FROM tiktok_lives')->fetchColumn() ? 7 : 60;
        $saved = 0;
        $errors = [];
        foreach (TikTokShop::shops() as $shop) {
            try {
                $shop = TikTokShop::freshShop((string) $shop['shop_id']);
                for ($from = strtotime("-$days day"); $from < time(); $from += 28 * 86400) { // mỗi lần hỏi tối đa 28 ngày
                    $q = ['start_date_ge' => date('Y-m-d', $from), 'end_date_lt' => date('Y-m-d', min(time() + 86400, $from + 28 * 86400)),
                        'page_size' => '50', 'sort_field' => 'gmv', 'sort_order' => 'DESC', 'currency' => 'LOCAL', 'account_type' => 'ALL'];
                    $token = '';
                    for ($page = 0; $page < 20; $page++) {
                        $data = self::fetch($shop, $q + ($token !== '' ? ['page_token' => $token] : []));
                        $saved += self::save((string) $shop['shop_id'], $data['live_stream_sessions'] ?? []);
                        if (!empty($data['latest_available_date'])) {
                            Settings::set('tt_live_latest', (string) $data['latest_available_date']);
                        }
                        $token = (string) ($data['next_page_token'] ?? '');
                        if ($token === '' || empty($data['live_stream_sessions'])) {
                            break;
                        }
                    }
                }
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }
        Settings::set('tt_live_error', $errors ? self::explain(implode(' | ', array_unique($errors))) : '');
        return 'Phiên LIVE TikTok: ' . ($errors ? 'LỖI ' . mb_substr($errors[0], 0, 160) : $saved . ' phiên');
    }

    /** Gọi API, thử các phiên bản cho tới khi TikTok nhận (lỗi không phải "sai đường dẫn" thì dừng luôn). */
    private static function fetch(array $shop, array $q): array
    {
        $known = (string) Settings::get('tt_live_ver', '');
        $vers = $known !== '' ? [$known] : self::VERSIONS;
        $last = null;
        foreach ($vers as $v) {
            try {
                $d = TikTokShop::shopCall($shop, 'GET', "/analytics/$v/shop_lives/performance", $q);
                Settings::set('tt_live_ver', $v);
                return $d;
            } catch (Throwable $e) {
                $last = $e;
                $m = strtolower($e->getMessage());
                if (!preg_match('/not found|404|invalid path|api.*not exist|version|no route|unknown api/', $m)) {
                    throw $e;
                }
            }
        }
        throw $last ?? new RuntimeException('Không gọi được API phiên LIVE.');
    }

    /** Lỗi quyền => hướng dẫn cụ thể cho chủ shop. */
    public static function explain(string $msg): string
    {
        $m = strtolower($msg);
        if (preg_match('/scope|permission|access denied|not authorized|unauthorized|105005|no access/', $m)) {
            return 'App CRM trên TikTok Shop chưa có quyền xem số liệu LIVE (' . self::SCOPE . ', gói "TikTok Shop Analytics"). Vào partner.tiktokshop.com > App & Service > app CRM > Manage API, bật quyền Analytics rồi bấm "Kết nối thêm shop" ở trang TikTok Shop để shop cấp quyền lại. Chi tiết: ' . mb_substr($msg, 0, 200);
        }
        if (preg_match('/official|marketing|creator account|bind/', $m)) {
            return 'TikTok chỉ trả số liệu LIVE của tài khoản TikTok chính thức / marketing đã liên kết với shop. Vào Seller Center > Tài khoản > Tài khoản TikTok liên kết để liên kết tài khoản đang live. Chi tiết: ' . mb_substr($msg, 0, 200);
        }
        return mb_substr($msg, 0, 400);
    }

    /** Ca của một giờ bắt đầu theo lịch Studio Live (Ca 1..n hoặc "Ngoài ca / đêm"). */
    public static function shiftOf(int $startTime, array $shifts): string
    {
        $h = (int) date('G', $startTime);
        foreach ($shifts as $s) {
            if ($h >= $s['tu'] && $h < $s['den']) {
                return $s['ten'];
            }
        }
        return ($h >= 23 || $h < 3) ? 'Ca đêm sale' : 'Ngoài ca';
    }

    /** Phiên live trong $days ngày (mới nhất trước). */
    public static function recent(int $days = 30, int $limit = 500): array
    {
        if (!TikTokShop::configured()) {
            return [];
        }
        $st = self::db()->prepare('SELECT * FROM tiktok_lives WHERE start_time >= ? ORDER BY start_time DESC LIMIT ' . max(1, $limit));
        $st->execute([time() - $days * 86400]);
        return $st->fetchAll();
    }
    /**
     * Tổng hợp phiên LIVE trong khoảng ngày [from, to] (giờ VN) theo từng tài khoản TikTok, kèm tình trạng đồng bộ.
     * Kênh chính = tài khoản có GMV LIVE lớn nhất trong kỳ.
     */
    public static function summary(string $from, string $to): array
    {
        $out = ['phien' => 0, 'gmv' => 0.0, 'gmv_24h' => 0.0, 'don' => 0, 'san_pham' => 0, 'khach' => 0, 'nguoi_xem' => 0, 'kenh' => [], 'state' => self::state()];
        if (!TikTokShop::configured()) {
            return $out;
        }
        $st = self::db()->prepare('SELECT username, COUNT(*) n, SUM(gmv) gmv, SUM(gmv_24h) g24, SUM(sku_orders) o, SUM(items_sold) it, SUM(customers) cu, SUM(viewers) v,
            SUM(GREATEST(end_time - start_time, 0)) sec, MAX(start_time) last FROM tiktok_lives WHERE start_time >= ? AND start_time < ? GROUP BY username ORDER BY SUM(gmv) DESC');
        $st->execute([strtotime($from . ' 00:00:00'), strtotime($to . ' 00:00:00 +1 day')]);
        foreach ($st->fetchAll() as $r) {
            $k = ['tai_khoan' => (string) $r['username'] !== '' ? '@' . $r['username'] : '(không rõ tài khoản)', 'phien' => (int) $r['n'], 'gmv' => round((float) $r['gmv']),
                'gmv_24h' => round((float) $r['g24']), 'don' => (int) $r['o'], 'san_pham' => (int) $r['it'], 'khach' => (int) $r['cu'], 'nguoi_xem' => (int) $r['v'],
                'gio_live' => round((int) $r['sec'] / 3600, 1), 'phien_gan_nhat' => date('d/m H:i', (int) $r['last'])];
            $out['kenh'][] = $k;
            $out['phien'] += $k['phien'];
            $out['gmv'] += $k['gmv'];
            $out['gmv_24h'] += $k['gmv_24h'];
            $out['don'] += $k['don'];
            $out['san_pham'] += $k['san_pham'];
            $out['khach'] += $k['khach'];
            $out['nguoi_xem'] += $k['nguoi_xem'];
        }
        return $out;
    }
}

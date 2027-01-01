<?php
declare(strict_types=1);

class TikTokAdsError extends RuntimeException
{
}

/** TikTok báo gọi quá dày (40000 / 40100 "Request too frequent"): tự thử lại sau, không phải lỗi cần người sửa. */
final class TikTokAdsRateLimit extends TikTokAdsError
{
}

/**
 * Quảng cáo TikTok Shop (GMV Max) qua TikTok API for Business (Marketing API v1.3).
 * Đây là app RIÊNG, khác app TikTok Shop Partner (đơn hàng/sản phẩm):
 *   business-api.tiktok.com > My Apps > tạo app, Advertiser redirect URL = {APP_URL}/tiktok-ads-callback.php
 *   .env: TIKTOK_ADS_APP_ID, TIKTOK_ADS_SECRET
 *
 * Chi phí, doanh thu "TikTok báo", đơn "TikTok báo" lấy từ báo cáo GMV Max.
 * Doanh thu / đơn / huỷ / giá vốn THỰC lấy từ đơn TikTok Shop đã đồng bộ về CRM (tiktok_orders)
 * và giá vốn trong Sản phẩm / SKU (ka_products.cost, ghép theo mã SKU TikTok hoặc mã SKU).
 */
final class TikTokAds
{
    private const API_HOST = 'https://business-api.tiktok.com';
    private const AUTH_URL = 'https://business-api.tiktok.com/portal/auth';
    public const MAX_EDITS_PER_DAY = 6; // sửa liên tục làm TikTok phải học lại
    private static bool $tablesReady = false;
    /** Giới hạn thời gian 1 lần gọi TikTok (trang chi tiết dùng ngắn hơn để không treo máy chủ). */
    public static int $timeout = 40;
    /** Số trang tối đa cho 1 báo cáo (1000 dòng/trang). */
    private static int $maxPages = 20;

    public static function configured(): bool
    {
        return (string) env('TIKTOK_ADS_APP_ID', '') !== '' && (string) env('TIKTOK_ADS_SECRET', '') !== '';
    }

    public static function redirectUrl(): string
    {
        return rtrim((string) env('APP_URL', 'https://app.kingalan.com.vn'), '/') . '/tiktok-ads-callback.php';
    }

    public static function authUrl(string $state): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'app_id' => (string) env('TIKTOK_ADS_APP_ID', ''),
            'state' => $state,
            'redirect_uri' => self::redirectUrl(),
        ]);
    }

    private static function apiBase(): string
    {
        return rtrim((string) env('TIKTOK_ADS_API_HOST', self::API_HOST), '/') . '/open_api/v1.3';
    }

    // ------------------------------------------------------------------ CSDL

    public static function db(): PDO
    {
        $pdo = Users::pdo();
        if (!$pdo) {
            throw new TikTokAdsError('Chưa kết nối được cơ sở dữ liệu: ' . (Users::lastError() ?? ''));
        }
        if (self::$tablesReady) {
            return $pdo;
        }
        $t = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_ads_accounts (
            advertiser_id VARCHAR(40) PRIMARY KEY,
            advertiser_name VARCHAR(190) NOT NULL DEFAULT \'\',
            currency VARCHAR(8) NOT NULL DEFAULT \'VND\',
            timezone VARCHAR(60) NOT NULL DEFAULT \'\',
            access_token VARCHAR(512) NOT NULL,
            stores_json TEXT NULL,
            synced_at INT UNSIGNED NOT NULL DEFAULT 0,
            last_error TEXT NULL,
            connected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        )' . $t);
        $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_ads_campaigns (
            campaign_id VARCHAR(40) PRIMARY KEY,
            advertiser_id VARCHAR(40) NOT NULL,
            campaign_name VARCHAR(255) NOT NULL DEFAULT \'\',
            promotion_type VARCHAR(40) NOT NULL DEFAULT \'\',
            operation_status VARCHAR(20) NOT NULL DEFAULT \'\',
            secondary_status VARCHAR(80) NOT NULL DEFAULT \'\',
            store_id VARCHAR(40) NOT NULL DEFAULT \'\',
            budget DECIMAL(15,2) NULL,
            roas_bid DECIMAL(8,2) NULL,
            item_group_ids TEXT NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_adv (advertiser_id)
        )' . $t);
        // Số liệu theo giờ của từng chiến dịch (tiền theo đơn vị tiền của tài khoản QC).
        $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_ads_hourly (
            campaign_id VARCHAR(40) NOT NULL,
            stat_hour DATETIME NOT NULL,
            advertiser_id VARCHAR(40) NOT NULL,
            cost DECIMAL(15,4) NOT NULL DEFAULT 0,
            revenue DECIMAL(15,4) NOT NULL DEFAULT 0,
            orders INT NOT NULL DEFAULT 0,
            PRIMARY KEY (campaign_id, stat_hour),
            KEY idx_hour (stat_hour)
        )' . $t);
        // Số liệu theo ngày của từng sản phẩm (SPU = item_group_id = product_id TikTok Shop) trong từng chiến dịch.
        $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_ads_spu (
            campaign_id VARCHAR(40) NOT NULL,
            item_group_id VARCHAR(40) NOT NULL,
            stat_date DATE NOT NULL,
            advertiser_id VARCHAR(40) NOT NULL,
            cost DECIMAL(15,4) NOT NULL DEFAULT 0,
            revenue DECIMAL(15,4) NOT NULL DEFAULT 0,
            orders INT NOT NULL DEFAULT 0,
            PRIMARY KEY (campaign_id, item_group_id, stat_date),
            KEY idx_date (stat_date)
        )' . $t);
        $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_product_groups (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            UNIQUE KEY uq_name (name)
        )' . $t);
        $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_product_group_map (
            product_id VARCHAR(40) PRIMARY KEY,
            group_id INT UNSIGNED NOT NULL,
            KEY idx_group (group_id)
        )' . $t);
        $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_ads_edits (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            campaign_id VARCHAR(40) NOT NULL,
            field VARCHAR(20) NOT NULL,
            old_value VARCHAR(60) NULL,
            new_value VARCHAR(60) NULL,
            username VARCHAR(60) NOT NULL DEFAULT \'\',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_c (campaign_id, created_at)
        )' . $t);
        // Báo cáo chi tiết chiến dịch (sản phẩm, video) đọc thẳng từ TikTok, lưu tạm để mở lại nhanh.
        $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_ads_cache (
            k VARCHAR(190) PRIMARY KEY,
            campaign_id VARCHAR(40) NOT NULL DEFAULT \'\',
            data MEDIUMTEXT NULL,
            error TEXT NULL,
            fetched_at INT UNSIGNED NOT NULL DEFAULT 0,
            KEY idx_c (campaign_id)
        )' . $t);
        self::$tablesReady = true;
        return $pdo;
    }

    /** @return list<array<string,mixed>> */
    public static function accounts(): array
    {
        return self::db()->query('SELECT * FROM tiktok_ads_accounts ORDER BY connected_at')->fetchAll();
    }

    public static function account(string $id): ?array
    {
        $st = self::db()->prepare('SELECT * FROM tiktok_ads_accounts WHERE advertiser_id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function disconnect(string $id): void
    {
        self::db()->prepare('DELETE FROM tiktok_ads_accounts WHERE advertiser_id = ?')->execute([$id]);
    }

    // ------------------------------------------------------------------ Gọi API

    private static function call(string $method, string $path, array $params, string $token = ''): array
    {
        $headers = ['Content-Type: application/json'];
        if ($token !== '') {
            $headers[] = 'Access-Token: ' . $token;
        }
        $url = self::apiBase() . $path;
        $json = null;
        if ($method === 'GET') {
            $q = [];
            foreach ($params as $k => $v) {
                $q[$k] = is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $v;
            }
            $url .= '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
        } else {
            $json = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        // Giãn nhịp gọi (TikTok giới hạn số lần gọi mỗi giây / phút cho mỗi app)
        static $last = 0.0;
        $gap = microtime(true) - $last;
        if ($gap < 0.25) {
            usleep((int) ((0.25 - $gap) * 1e6));
        }
        for ($attempt = 0; ; $attempt++) {
            $last = microtime(true);
            try {
                return self::callOnce($method, $url, $headers, $json);
            } catch (TikTokAdsRateLimit $e) {
                if ($attempt >= 2 || self::$background) {
                    throw $e;
                }
                sleep($attempt === 0 ? 2 : 5); // chờ rồi thử lại
            }
        }
    }

    private static function callOnce(string $method, string $url, array $headers, ?string $json): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::$timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
        ]);
        if ($json !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        }
        $raw = off_session(static fn () => curl_exec($ch));
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new TikTokAdsError('Không kết nối được tới TikTok Marketing API: ' . $err);
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            throw new TikTokAdsError('TikTok trả về dữ liệu không đọc được: ' . mb_substr(strip_tags((string) $raw), 0, 160));
        }
        $code = (int) ($data['code'] ?? -1);
        if ($code !== 0) {
            $msg = strtolower((string) ($data['message'] ?? ''));
            if ($code === 40100 || str_contains($msg, 'too frequent') || str_contains($msg, 'too many') || str_contains($msg, 'rate limit')) {
                throw new TikTokAdsRateLimit('TikTok đang giới hạn số lần gọi, hệ thống tự lấy lại sau ít phút (số đang hiện là lần lấy gần nhất).');
            }
            throw new TikTokAdsError(self::explain($code, (string) ($data['message'] ?? '')));
        }
        return is_array($data['data'] ?? null) ? $data['data'] : [];
    }

    private static function explain(int $code, string $msg): string
    {
        $m = strtolower($msg);
        return match (true) {
            $code === 40105 || str_contains($m, 'access token') => 'Mã truy cập quảng cáo không hợp lệ hoặc đã bị thu hồi: bấm "Kết nối tài khoản quảng cáo" lại.',
            $code === 40001 || str_contains($m, 'permission') || str_contains($m, 'scope') => 'App Marketing API chưa được cấp quyền này (TikTok báo: ' . $msg . '). Vào business-api.tiktok.com > My Apps > app của mình, xin thêm quyền Reporting / Ads Management / GMV Max rồi kết nối lại.',
            $code === 40100 || str_contains($m, 'too many') => 'TikTok đang giới hạn số lần gọi, thử lại sau ít phút.',
            default => 'TikTok báo lỗi ' . $code . ': ' . $msg,
        };
    }

    /** TikTok chuyển về sau khi chủ tài khoản QC cấp quyền. Trả về tên các tài khoản đã lưu. */
    public static function handleCallback(string $authCode): array
    {
        $tok = self::call('POST', '/oauth2/access_token/', [
            'app_id' => (string) env('TIKTOK_ADS_APP_ID', ''),
            'secret' => (string) env('TIKTOK_ADS_SECRET', ''),
            'auth_code' => $authCode,
        ]);
        $access = (string) ($tok['access_token'] ?? '');
        $ids = array_values(array_map('strval', $tok['advertiser_ids'] ?? []));
        if ($access === '' || !$ids) {
            throw new TikTokAdsError('TikTok không trả về tài khoản quảng cáo nào. Khi cấp quyền hãy tích chọn tài khoản QC chạy GMV Max của shop.');
        }
        $info = [];
        try {
            foreach (self::call('GET', '/advertiser/info/', ['advertiser_ids' => $ids], $access)['list'] ?? [] as $a) {
                $info[(string) ($a['advertiser_id'] ?? '')] = $a;
            }
        } catch (TikTokAdsError) {
            // Không có quyền đọc thông tin tài khoản vẫn lưu được (tên = mã).
        }
        $st = self::db()->prepare('INSERT INTO tiktok_ads_accounts (advertiser_id, advertiser_name, currency, timezone, access_token, last_error)
            VALUES (?, ?, ?, ?, ?, NULL) ON DUPLICATE KEY UPDATE advertiser_name = VALUES(advertiser_name), currency = VALUES(currency),
            timezone = VALUES(timezone), access_token = VALUES(access_token), last_error = NULL');
        $names = [];
        foreach ($ids as $id) {
            $a = $info[$id] ?? [];
            $name = (string) ($a['name'] ?? $id);
            $st->execute([$id, mb_substr($name, 0, 190), strtoupper((string) ($a['currency'] ?? 'VND')), (string) ($a['timezone'] ?? $a['display_timezone'] ?? ''), $access]);
            $names[] = $name;
        }
        return $names;
    }

    // ------------------------------------------------------------------ Đồng bộ

    /**
     * Lấy chiến dịch GMV Max + số liệu theo giờ và theo sản phẩm cho $days ngày gần nhất.
     * @return array{campaigns:int, hours:int, spu:int, warn:?string}
     */
    public static function sync(string $advertiserId, int $days = 3): array
    {
        $acc = self::account($advertiserId) ?? throw new TikTokAdsError('Không tìm thấy tài khoản quảng cáo ' . $advertiserId);
        $token = (string) $acc['access_token'];
        $err = self::db()->prepare('UPDATE tiktok_ads_accounts SET last_error = ? WHERE advertiser_id = ?');
        try {
            // 1) Cửa hàng TikTok Shop gắn với tài khoản QC (bắt buộc cho báo cáo GMV Max).
            $stores = [];
            foreach (self::call('GET', '/gmv_max/store/list/', ['advertiser_id' => $advertiserId], $token)['store_list'] ?? [] as $s) {
                // Mỗi shop chỉ 1 tài khoản QC được chạy GMV Max (is_gmv_max_available); tài khoản khác chỉ còn chiến dịch cũ.
                if (!empty($s['store_id']) && ($s['is_gmv_max_available'] ?? true)) {
                    $stores[(string) $s['store_id']] = (string) ($s['store_name'] ?? $s['store_id']);
                }
            }
            self::db()->prepare('UPDATE tiktok_ads_accounts SET stores_json = ? WHERE advertiser_id = ?')
                ->execute([json_encode($stores, JSON_UNESCAPED_UNICODE), $advertiserId]);
            if (!$stores) {
                self::db()->prepare('UPDATE tiktok_ads_accounts SET synced_at = ?, last_error = ? WHERE advertiser_id = ?')
                    ->execute([time(), 'Tài khoản này không phải tài khoản chạy GMV Max của shop nên bỏ qua.', $advertiserId]);
                return ['campaigns' => 0, 'hours' => 0, 'spu' => 0, 'warn' => 'không chạy GMV Max, bỏ qua', 'skipped' => true];
            }

            // 2) Danh sách chiến dịch GMV Max (sản phẩm + LIVE) và cấu hình ngân sách / ROI mục tiêu.
            $camps = [];
            $storeIds = array_map('strval', array_keys($stores));
            try {
                $page = 1;
                do {
                    $res = self::call('GET', '/gmv_max/campaign/get/', [
                        'advertiser_id' => $advertiserId, 'page' => $page, 'page_size' => 100,
                        'filtering' => ['gmv_max_promotion_types' => ['PRODUCT_GMV_MAX', 'LIVE_GMV_MAX']],
                    ], $token);
                    foreach ($res['list'] ?? [] as $c) {
                        if (!empty($c['campaign_id'])) {
                            $camps[(string) $c['campaign_id']] = $c;
                        }
                    }
                    $pages = (int) ($res['page_info']['total_page'] ?? 1);
                } while (++$page <= $pages && $page <= 20);
            } catch (TikTokAdsError) {
                // App chưa có quyền danh sách chiến dịch GMV Max: lấy mã chiến dịch từ báo cáo 31 ngày + các chiến dịch đã biết,
                // rồi đọc tên / trạng thái / ngân sách qua /campaign/gmv_max/info/.
                $from31 = date('Y-m-d', strtotime('-30 day'));
                try {
                    // Báo cáo GMV Max trả kèm thuộc tính chiến dịch (tên, trạng thái, ngân sách, ROI mục tiêu).
                    $rows = self::report($advertiserId, $token, $storeIds, ['campaign_id'], $from31, date('Y-m-d'), self::ATTRS);
                } catch (TikTokAdsError) {
                    $rows = self::report($advertiserId, $token, $storeIds, ['campaign_id', 'stat_time_day'], $from31, date('Y-m-d'));
                }
                foreach ($rows as $r) {
                    if (!empty($r['dimensions']['campaign_id'])) {
                        $m = $r['metrics'] ?? [];
                        $camps[(string) $r['dimensions']['campaign_id']] = array_filter([
                            'campaign_name' => $m['campaign_name'] ?? null, 'operation_status' => $m['operation_status'] ?? null,
                            'roas_bid' => $m['roas_bid'] ?? null, 'budget' => $m['target_roi_budget'] ?? $m['max_delivery_budget'] ?? $m['budget'] ?? null,
                        ], static fn ($v) => $v !== null && $v !== '' && $v !== '-');
                    }
                }
                $known = self::db()->prepare('SELECT campaign_id FROM tiktok_ads_campaigns WHERE advertiser_id = ?');
                $known->execute([$advertiserId]);
                foreach ($known->fetchAll(PDO::FETCH_COLUMN) as $id) {
                    $camps[(string) $id] ??= [];
                }
            }

            // Chiến dịch LIVE: báo cáo lọc riêng loại LIVE (báo cáo mặc định có thể chỉ gồm GMV Max sản phẩm)
            $liveIds = [];
            $liveOk = false;
            try {
                $from31 = date('Y-m-d', strtotime('-30 day'));
                try {
                    $lrows = self::report($advertiserId, $token, $storeIds, ['campaign_id'], $from31, date('Y-m-d'), self::ATTRS, self::LIVE_FILTER);
                } catch (TikTokAdsRateLimit $e) {
                    throw $e;
                } catch (TikTokAdsError) {
                    $lrows = self::report($advertiserId, $token, $storeIds, ['campaign_id', 'stat_time_day'], $from31, date('Y-m-d'), [], self::LIVE_FILTER);
                }
                $liveOk = true;
                foreach ($lrows as $r) {
                    $lid = (string) ($r['dimensions']['campaign_id'] ?? '');
                    if ($lid === '') {
                        continue;
                    }
                    $liveIds[$lid] = true;
                    $m = $r['metrics'] ?? [];
                    $camps[$lid] = ($camps[$lid] ?? []) + array_filter([
                        'campaign_name' => $m['campaign_name'] ?? null, 'operation_status' => $m['operation_status'] ?? null,
                        'roas_bid' => $m['roas_bid'] ?? null, 'budget' => $m['target_roi_budget'] ?? $m['max_delivery_budget'] ?? $m['budget'] ?? null,
                    ], static fn ($v) => $v !== null && $v !== '' && $v !== '-');
                }
            } catch (TikTokAdsRateLimit) {
                // lần sau
            } catch (TikTokAdsError $e) {
                error_log('TikTokAds LIVE report: ' . $e->getMessage());
            }

            $up = self::db()->prepare('INSERT INTO tiktok_ads_campaigns (campaign_id, advertiser_id, campaign_name, promotion_type, operation_status, secondary_status, store_id, budget, roas_bid, item_group_ids)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE campaign_name = VALUES(campaign_name), promotion_type = IF(VALUES(promotion_type) = \'\', promotion_type, VALUES(promotion_type)),
                operation_status = VALUES(operation_status), secondary_status = VALUES(secondary_status), store_id = VALUES(store_id),
                budget = VALUES(budget), roas_bid = VALUES(roas_bid), item_group_ids = VALUES(item_group_ids)');
            $infoOk = true;
            foreach ($camps as $id => $c) {
                $info = [];
                if ($infoOk) {
                    try {
                        $info = self::call('GET', '/campaign/gmv_max/info/', ['advertiser_id' => $advertiserId, 'campaign_id' => $id], $token);
                    } catch (TikTokAdsError $e) {
                        $infoOk = !str_contains($e->getMessage(), 'cấp quyền'); // thiếu quyền thì khỏi gọi tiếp
                    }
                }
                $info += array_filter(['budget' => $c['budget'] ?? null, 'roas_bid' => $c['roas_bid'] ?? null], static fn ($v) => $v !== null);
                // Không đọc được chi tiết: giữ ngân sách / sản phẩm đã lưu trước đó thay vì xoá trắng.
                if (!$info || !isset($info['item_group_ids'])) {
                    $old = self::db()->prepare('SELECT budget, roas_bid, item_group_ids, store_id FROM tiktok_ads_campaigns WHERE campaign_id = ?');
                    $old->execute([$id]);
                    if ($o = $old->fetch()) {
                        $info += array_filter(['budget' => $o['budget'], 'roas_bid' => $o['roas_bid'], 'store_id' => $o['store_id'] ?: null,
                            'item_group_ids' => json_decode((string) $o['item_group_ids'], true) ?: null], static fn ($v) => $v !== null);
                    }
                }
                $items = array_values(array_unique(array_map('strval', $info['item_group_ids'] ?? [])));
                $up->execute([
                    $id, $advertiserId, mb_substr((string) ($c['campaign_name'] ?? $info['campaign_name'] ?? self::storedName($id) ?? $id), 0, 255),
                    (string) ($c['gmv_max_promotion_type'] ?? $info['gmv_max_promotion_type'] ?? $c['promotion_type']
                        ?? (isset($liveIds[$id]) ? 'LIVE_GMV_MAX' : ($liveOk ? 'PRODUCT_GMV_MAX' : ''))),
                    (string) ($c['operation_status'] ?? $info['operation_status'] ?? ''), (string) ($c['secondary_status'] ?? ''),
                    (string) ($info['store_id'] ?? ''), isset($info['budget']) ? (float) $info['budget'] : null,
                    isset($info['roas_bid']) ? (float) $info['roas_bid'] : null, json_encode($items),
                ]);
            }

            if ($camps) { // app đã có quyền sửa GMV Max với mã kết nối hiện tại chưa (đọc chi tiết chiến dịch được = có quyền)
                Settings::set('tt_ads_write_' . $advertiserId, $infoOk ? '1' : '0');
            }

            // 3) Số liệu theo giờ từng chiến dịch, từng ngày (TikTok cập nhật chậm 1–3 giờ nên lấy lại vài ngày gần nhất).
            $hours = 0;
            $spuRows = 0;
            $warn = null;
            $hIns = self::db()->prepare('REPLACE INTO tiktok_ads_hourly (campaign_id, stat_hour, advertiser_id, cost, revenue, orders) VALUES (?, ?, ?, ?, ?, ?)');
            $sIns = self::db()->prepare('REPLACE INTO tiktok_ads_spu (campaign_id, item_group_id, stat_date, advertiser_id, cost, revenue, orders) VALUES (?, ?, ?, ?, ?, ?, ?)');
            for ($i = max(1, min(31, $days)) - 1; $i >= 0; $i--) {
                $day = date('Y-m-d', strtotime("-$i day"));
                $hrows = self::report($advertiserId, $token, $storeIds, ['campaign_id', 'stat_time_hour'], $day, $day);
                if ($liveOk) { // số theo giờ của chiến dịch LIVE (trùng thì ghi đè cùng dòng, không cộng hai lần)
                    try {
                        $hrows = array_merge($hrows, self::report($advertiserId, $token, $storeIds, ['campaign_id', 'stat_time_hour'], $day, $day, [], self::LIVE_FILTER));
                    } catch (TikTokAdsRateLimit $e) {
                        throw $e;
                    } catch (TikTokAdsError $e) {
                        error_log('TikTokAds LIVE hourly: ' . $e->getMessage());
                    }
                }
                foreach ($hrows as $r) {
                    $d = $r['dimensions'] ?? [];
                    $m = $r['metrics'] ?? [];
                    if (empty($d['campaign_id']) || empty($d['stat_time_hour'])) {
                        continue;
                    }
                    $hIns->execute([(string) $d['campaign_id'], date('Y-m-d H:00:00', strtotime((string) $d['stat_time_hour'])), $advertiserId,
                        (float) ($m['cost'] ?? 0), (float) ($m['gross_revenue'] ?? 0), (int) ($m['orders'] ?? 0)]);
                    $hours++;
                }
            }
            // 4) Theo sản phẩm (SPU): chi phí / doanh thu TikTok báo của từng sản phẩm trong từng chiến dịch.
            $from = date('Y-m-d', strtotime('-' . (max(1, min(31, $days)) - 1) . ' day'));
            try {
                // TikTok bắt buộc lọc theo chiến dịch khi xem theo sản phẩm: chỉ hỏi các chiến dịch có tiêu tiền trong khoảng.
                $spent = self::db()->prepare('SELECT campaign_id FROM tiktok_ads_hourly WHERE advertiser_id = ? AND stat_hour >= ? GROUP BY campaign_id HAVING SUM(cost) > 0');
                $spent->execute([$advertiserId, $from . ' 00:00:00']);
                $spuErr = [];
                foreach ($spent->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                    if (isset($liveIds[(string) $cid])) {
                        continue; // LIVE không có số theo sản phẩm
                    }
                    try {
                        $rows = self::report($advertiserId, $token, $storeIds, ['item_group_id', 'stat_time_day'], $from, date('Y-m-d'), [], ['campaign_ids' => [(string) $cid]]);
                    } catch (TikTokAdsError $e) { // 1 chiến dịch lỗi không làm hỏng các chiến dịch khác
                        if (!$e instanceof TikTokAdsRateLimit) { // gọi quá dày: lần sau tự lấy, không báo lỗi
                            $spuErr[] = $e->getMessage();
                        }
                        continue;
                    }
                    $items = [];
                    foreach ($rows as $r) {
                        $d = $r['dimensions'] ?? [];
                        $m = $r['metrics'] ?? [];
                        if (empty($d['item_group_id']) || empty($d['stat_time_day'])) {
                            continue;
                        }
                        $items[(string) $d['item_group_id']] = true;
                        $sIns->execute([(string) $cid, (string) $d['item_group_id'], date('Y-m-d', strtotime((string) $d['stat_time_day'])), $advertiserId,
                            (float) ($m['cost'] ?? 0), (float) ($m['gross_revenue'] ?? 0), (int) ($m['orders'] ?? 0)]);
                        $spuRows++;
                    }
                    if ($items) { // danh sách sản phẩm của chiến dịch lấy từ báo cáo khi không đọc được chi tiết chiến dịch
                        self::db()->prepare("UPDATE tiktok_ads_campaigns SET item_group_ids = ? WHERE campaign_id = ? AND (item_group_ids IS NULL OR item_group_ids IN ('', '[]'))")
                            ->execute([json_encode(array_keys($items)), (string) $cid]);
                    }
                }
                if ($spuErr) {
                    $warn = 'Chưa lấy được số liệu theo sản phẩm của ' . count($spuErr) . ' chiến dịch: ' . $spuErr[0];
                }
            } catch (TikTokAdsError $e) {
                $warn = $e instanceof TikTokAdsRateLimit ? null : 'Chưa lấy được số liệu theo sản phẩm: ' . $e->getMessage();
            }
            self::db()->prepare('UPDATE tiktok_ads_accounts SET synced_at = ?, last_error = ? WHERE advertiser_id = ?')->execute([time(), $warn, $advertiserId]);
            return ['campaigns' => count($camps), 'hours' => $hours, 'spu' => $spuRows, 'warn' => $warn];
        } catch (TikTokAdsError $e) {
            if (!$e instanceof TikTokAdsRateLimit) { // gọi quá dày: lần đồng bộ sau tự lấy lại, không báo lỗi tài khoản
                $err->execute([$e->getMessage(), $advertiserId]);
            }
            throw $e;
        }
    }

    /** Chẩn đoán (chỉ quản trị): gọi thử các API chính, trả về mã lỗi / cấu trúc dữ liệu (không lộ token). */
    public static function diagnose(string $adv): array
    {
        $acc = self::account($adv) ?? throw new TikTokAdsError('Không có tài khoản ' . $adv);
        $tok = (string) $acc['access_token'];
        $stores = array_map('strval', array_keys(json_decode((string) ($acc['stores_json'] ?? ''), true) ?: []));
        $cid = (string) (self::db()->query('SELECT campaign_id FROM tiktok_ads_campaigns WHERE advertiser_id = ' . self::db()->quote($adv) . ' LIMIT 1')->fetchColumn() ?: '');
        $today = date('Y-m-d');
        $tries = [
            'store_list' => ['/gmv_max/store/list/', ['advertiser_id' => $adv]],
            'gmv_campaign_get' => ['/gmv_max/campaign/get/', ['advertiser_id' => $adv, 'page_size' => 5, 'filtering' => ['gmv_max_promotion_types' => ['PRODUCT_GMV_MAX', 'LIVE_GMV_MAX']]]],
            'campaign_get' => ['/campaign/get/', ['advertiser_id' => $adv, 'page_size' => 5]],
            'gmv_info' => ['/campaign/gmv_max/info/', ['advertiser_id' => $adv, 'campaign_id' => $cid]],
            'report_hour' => ['/gmv_max/report/get/', ['advertiser_id' => $adv, 'store_ids' => $stores, 'dimensions' => ['campaign_id', 'stat_time_hour'], 'metrics' => ['cost', 'gross_revenue', 'orders'], 'start_date' => $today, 'end_date' => $today, 'page_size' => 5]],
            'report_day' => ['/gmv_max/report/get/', ['advertiser_id' => $adv, 'store_ids' => $stores, 'dimensions' => ['campaign_id', 'stat_time_day'], 'metrics' => ['cost', 'gross_revenue', 'orders'], 'start_date' => date('Y-m-d', strtotime('-6 day')), 'end_date' => $today, 'page_size' => 5]],
            'report_attr' => ['/gmv_max/report/get/', ['advertiser_id' => $adv, 'store_ids' => $stores, 'dimensions' => ['campaign_id'], 'metrics' => array_merge(['cost'], self::ATTRS), 'start_date' => date('Y-m-d', strtotime('-6 day')), 'end_date' => $today, 'page_size' => 5]],
            'report_item' => ['/gmv_max/report/get/', ['advertiser_id' => $adv, 'store_ids' => $stores, 'dimensions' => ['item_group_id', 'stat_time_day'], 'metrics' => ['cost', 'gross_revenue', 'orders'], 'start_date' => $today, 'end_date' => $today, 'page_size' => 5, 'filtering' => ['campaign_ids' => [$cid]]]],
        ];
        $out = ['stores' => $stores, 'sample_campaign' => $cid];
        foreach ($tries as $k => [$path, $params]) {
            try {
                $d = self::call('GET', $path, $params, $tok);
                $out[$k] = ['ok' => true, 'data' => self::trim($d)];
            } catch (Throwable $e) {
                $out[$k] = ['ok' => false, 'error' => $e->getMessage()];
            }
        }
        return $out;
    }

    private static function trim(mixed $v, int $depth = 0): mixed
    {
        if (!is_array($v)) {
            return is_string($v) && strlen($v) > 200 ? substr($v, 0, 200) . '…' : $v;
        }
        if ($depth > 5) {
            return '…';
        }
        $isList = array_is_list($v);
        $v = $isList ? array_slice($v, 0, 3) : $v;
        foreach ($v as $k => $x) {
            $v[$k] = self::trim($x, $depth + 1);
        }
        return $v;
    }

    /** Báo cáo GMV Max (tự lật trang). */
    /** Lọc báo cáo GMV Max chỉ lấy chiến dịch LIVE (báo cáo dùng PRODUCT / LIVE, khác danh sách chiến dịch dùng *_GMV_MAX). */
    private const LIVE_FILTER = ['gmv_max_promotion_types' => ['LIVE']];

    private const ATTRS = ['campaign_name', 'operation_status', 'roas_bid', 'target_roi_budget', 'max_delivery_budget'];

    private static function storedName(string $id): ?string
    {
        $st = self::db()->prepare('SELECT campaign_name FROM tiktok_ads_campaigns WHERE campaign_id = ?');
        $st->execute([$id]);
        $n = (string) ($st->fetchColumn() ?: '');
        return $n !== '' && $n !== $id ? $n : null;
    }

    /** Tổng số dòng TikTok báo (page_info.total_number) của lần gọi report() gần nhất. */
    private static int $lastTotal = 0;
    /** Số video đếm chính xác của lần lấy video gần nhất (lưu kèm bộ nhớ tạm). */
    private static ?array $lastCounts = null;

    private static function report(string $adv, string $token, array $storeIds, array $dims, string $from, string $to, array $extra = [], array $filtering = [], array $more = []): array
    {
        $rows = [];
        $page = 1;
        do {
            $params = [
                'advertiser_id' => $adv, 'store_ids' => $storeIds, 'dimensions' => $dims,
                'metrics' => array_values(array_unique(array_merge(['cost', 'gross_revenue', 'orders'], $extra))),
                'start_date' => $from, 'end_date' => $to, 'page' => $page, 'page_size' => 1000,
            ];
            if ($filtering) {
                $params['filtering'] = $filtering;
            }
            $params += $more;
            try {
                $res = self::call('GET', '/gmv_max/report/get/', $params, $token);
            } catch (TikTokAdsError $e) {
                // TikTok từ chối vài chỉ số ở kiểu báo cáo này: bỏ đúng các chỉ số đó rồi hỏi lại
                if (!preg_match("/Invalid metric\\(s\\): '\\[([^\\]]+)\\]'/", $e->getMessage(), $mm)) {
                    throw $e;
                }
                $bad = preg_split('/[\\s,]+/', trim($mm[1])) ?: [];
                $keep = array_values(array_diff($extra, $bad));
                if (count($keep) === count($extra)) {
                    throw $e;
                }
                return self::report($adv, $token, $storeIds, $dims, $from, $to, $keep, $filtering, $more);
            }
            if ($page === 1) {
                self::$lastTotal = (int) ($res['page_info']['total_number'] ?? 0);
            }
            array_push($rows, ...($res['list'] ?? []));
            $pages = (int) ($res['page_info']['total_page'] ?? 1);
        } while (++$page <= $pages && $page <= self::$maxPages);
        return $rows;
    }

    // ------------------------------------------------------------------ Thao tác trên chiến dịch

    public static function campaign(string $id): ?array
    {
        $st = self::db()->prepare('SELECT c.*, a.access_token, a.currency FROM tiktok_ads_campaigns c JOIN tiktok_ads_accounts a USING (advertiser_id) WHERE c.campaign_id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function editsToday(string $campaignId): int
    {
        $st = self::db()->prepare("SELECT COUNT(*) FROM tiktok_ads_edits WHERE campaign_id = ? AND created_at >= CURDATE() AND field IN ('budget', 'roas_bid', 'status', 'products')");
        $st->execute([$campaignId]);
        return (int) $st->fetchColumn();
    }

    /**
     * Sửa ngân sách ngày (đồng), ROI mục tiêu, hoặc bật / tạm dừng. Gửi lên TikTok rồi lưu lại.
     * $field: budget | roas_bid | status ; $value: số (budget theo VND) hoặc ENABLE / DISABLE.
     */
    public static function update(string $campaignId, string $field, string $value): string
    {
        $c = self::campaign($campaignId) ?? throw new TikTokAdsError('Không tìm thấy chiến dịch.');
        if (!in_array($field, ['name', 'fast'], true) && self::editsToday($campaignId) >= self::MAX_EDITS_PER_DAY) {
            throw new TikTokAdsError('Chiến dịch này đã sửa ' . self::MAX_EDITS_PER_DAY . ' lần hôm nay. Sửa liên tục làm TikTok phải học lại, để mai sửa tiếp.');
        }
        $adv = (string) $c['advertiser_id'];
        $token = (string) $c['access_token'];
        $rate = self::rateFor((string) $c['currency']);
        switch ($field) {
            case 'budget':
                $vnd = (float) $value;
                if ($vnd <= 0) {
                    throw new TikTokAdsError('Ngân sách phải lớn hơn 0.');
                }
                $native = round($vnd / $rate, $rate > 1 ? 2 : 0);
                self::call('POST', '/campaign/gmv_max/update/', ['advertiser_id' => $adv, 'campaign_id' => $campaignId, 'budget' => $native], $token);
                $old = $c['budget'] !== null ? (string) round((float) $c['budget'] * $rate) : null;
                self::db()->prepare('UPDATE tiktok_ads_campaigns SET budget = ? WHERE campaign_id = ?')->execute([$native, $campaignId]);
                $msg = 'Đã đổi ngân sách ngày "' . $c['campaign_name'] . '" thành ' . vnd($vnd) . '.';
                $new = (string) round($vnd);
                break;
            case 'roas_bid':
                $roi = round((float) str_replace(',', '.', $value), 2);
                if ($roi <= 0 || $roi > 100) {
                    throw new TikTokAdsError('ROI mục tiêu không hợp lệ.');
                }
                self::call('POST', '/campaign/gmv_max/update/', ['advertiser_id' => $adv, 'campaign_id' => $campaignId, 'roas_bid' => $roi], $token);
                $old = $c['roas_bid'] !== null ? (string) (float) $c['roas_bid'] : null;
                self::db()->prepare('UPDATE tiktok_ads_campaigns SET roas_bid = ? WHERE campaign_id = ?')->execute([$roi, $campaignId]);
                $msg = 'Đã đổi ROI mục tiêu "' . $c['campaign_name'] . '" thành ' . num($roi, 2) . '.';
                $new = (string) $roi;
                break;
            case 'status':
                $to = $value === 'ENABLE' ? 'ENABLE' : 'DISABLE';
                try {
                    self::call('POST', '/campaign/status/update/', ['advertiser_id' => $adv, 'campaign_ids' => [$campaignId], 'operation_status' => $to], $token);
                } catch (TikTokAdsError $e) {
                    if (str_contains($e->getMessage(), 'cấp quyền')) {
                        throw new TikTokAdsError('Bật / tắt chiến dịch cần quyền "Ads management > Campaign" (API /campaign/status/update/) mà app King Alan Ads Reporting chưa có. Vào business-api.tiktok.com > My Apps > King Alan Ads Reporting > Scope of permission, tích thêm mục Campaign, gửi duyệt, rồi bấm "Kết nối lại" ở trang này.');
                    }
                    throw $e;
                }
                $old = (string) $c['operation_status'];
                self::db()->prepare('UPDATE tiktok_ads_campaigns SET operation_status = ? WHERE campaign_id = ?')->execute([$to, $campaignId]);
                $msg = ($to === 'ENABLE' ? 'Đã bật lại' : 'Đã tạm dừng') . ' chiến dịch "' . $c['campaign_name'] . '".';
                $new = $to;
                break;
            case 'fast':
                $to = $value === 'ON' ? 'ON' : 'OFF';
                if ($c['promotion_type'] === 'LIVE_GMV_MAX') {
                    throw new TikTokAdsError('Tăng tốc video mới chỉ có ở chiến dịch GMV Max sản phẩm.');
                }
                self::call('POST', '/campaign/gmv_max/update/', ['advertiser_id' => $adv, 'campaign_id' => $campaignId, 'accelerate_testing_for_new_videos' => $to], $token);
                $old = Settings::get('tt_fast_' . $campaignId);
                Settings::set('tt_fast_' . $campaignId, $to);
                $msg = ($to === 'ON' ? 'Đã BẬT' : 'Đã TẮT') . ' tăng tốc thử video mới cho chiến dịch "' . $c['campaign_name'] . '".';
                $new = $to;
                break;
            case 'name':
                $name = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
                if ($name === '' || mb_strlen($name) > 512) {
                    throw new TikTokAdsError('Tên chiến dịch không hợp lệ.');
                }
                self::call('POST', '/campaign/gmv_max/update/', ['advertiser_id' => $adv, 'campaign_id' => $campaignId, 'campaign_name' => $name], $token);
                $old = mb_substr((string) $c['campaign_name'], 0, 60);
                self::db()->prepare('UPDATE tiktok_ads_campaigns SET campaign_name = ? WHERE campaign_id = ?')->execute([mb_substr($name, 0, 255), $campaignId]);
                $msg = 'Đã đổi tên chiến dịch "' . $c['campaign_name'] . '" thành "' . $name . '".';
                $new = mb_substr($name, 0, 60);
                break;
            default:
                throw new TikTokAdsError('Thao tác không hợp lệ.');
        }
        self::db()->prepare('INSERT INTO tiktok_ads_edits (campaign_id, field, old_value, new_value, username) VALUES (?, ?, ?, ?, ?)')
            ->execute([$campaignId, $field, $old, $new, Perm::me()['username'] ?? '']);
        Records::log('Sửa quảng cáo TikTok', 'tiktok_ads', 0, $msg);
        return $msg;
    }

    // ------------------------------------------------------------------ Tạo chiến dịch / sửa sản phẩm ngay trên CRM

    /** Tài khoản QC chạy GMV Max (có gắn shop). */
    public static function gmvAccounts(): array
    {
        return array_values(array_filter(self::accounts(), static fn ($a) => json_decode((string) ($a['stores_json'] ?? ''), true)));
    }

    private static function acct(string $adv): array
    {
        $a = self::account($adv) ?? throw new TikTokAdsError('Không tìm thấy tài khoản quảng cáo #' . $adv . '.');
        return $a;
    }

    /** Shop chạy GMV Max của tài khoản QC + mã Business Center có quyền với shop (cần khi tạo chiến dịch). */
    public static function storeInfo(string $adv): array
    {
        $a = self::acct($adv);
        $r = self::call('GET', '/gmv_max/store/list/', ['advertiser_id' => $adv], (string) $a['access_token']);
        $pick = null;
        foreach ($r['store_list'] ?? [] as $s) {
            $mine = (string) ($s['exclusive_authorized_advertiser_info']['advertiser_id'] ?? '') === $adv;
            if ($pick === null || $mine) {
                $pick = $s;
            }
            if ($mine) {
                break;
            }
        }
        if (!$pick) {
            throw new TikTokAdsError('Tài khoản quảng cáo này chưa gắn shop TikTok nào chạy được GMV Max.');
        }
        return ['store_id' => (string) $pick['store_id'], 'name' => (string) ($pick['store_name'] ?? ''),
            'bc_id' => (string) ($pick['store_authorized_bc_id'] ?? $pick['store_authorized_bc_info']['bc_id'] ?? ''),
            'mine' => (string) ($pick['exclusive_authorized_advertiser_info']['advertiser_id'] ?? $adv) === $adv];
    }

    /** Sản phẩm của shop dùng được cho GMV Max (đang bị chiến dịch khác chiếm thì occupied = true). */
    public static function storeProducts(string $adv, array $store, array $keep = []): array
    {
        $a = self::acct($adv);
        $out = [];
        for ($page = 1; $page <= 10; $page++) {
            $r = self::call('GET', '/store/product/get/', ['advertiser_id' => $adv, 'bc_id' => $store['bc_id'], 'store_id' => $store['store_id'],
                'filtering' => ['ad_creation_eligible' => 'GMV_MAX'], 'page' => $page, 'page_size' => 100], (string) $a['access_token']);
            foreach ($r['store_products'] ?? [] as $p) {
                $out[] = ['id' => (string) $p['item_group_id'], 'title' => self::clean($p['title'] ?? ''), 'image' => self::clean($p['product_image_url'] ?? ''),
                    'price' => (float) ($p['min_price'] ?? 0), 'price2' => (float) ($p['max_price'] ?? 0), 'sales' => (int) ($p['historical_sales'] ?? 0),
                    'status' => (string) ($p['status'] ?? ''), 'occupied' => ($p['gmv_max_ads_status'] ?? '') === 'OCCUPIED'];
            }
            if ($page >= (int) ($r['page_info']['total_page'] ?? 1)) {
                break;
            }
        }
        // Chỉ giữ sản phẩm đang bán + còn hàng (tồn kho từ TikTok Shop, đồng bộ 10 phút/lần).
        // Sản phẩm đang nằm trong chiến dịch đang sửa ($keep) luôn giữ để còn bỏ ra được.
        $stock = [];
        try {
            foreach (TikTokShop::db()->query("SELECT product_id, SUM(CASE WHEN product_status IN ('ACTIVATE','LIVE') AND stock > 0 THEN stock ELSE 0 END) s,
                    MAX(product_status IN ('ACTIVATE','LIVE')) a FROM tiktok_products WHERE product_id <> '' GROUP BY product_id")->fetchAll() as $r) {
                $stock[(string) $r['product_id']] = ['stock' => (int) $r['s'], 'active' => (bool) $r['a']];
            }
        } catch (Throwable) {
        }
        // Sản phẩm đang chạy quảng cáo: chiến dịch nào đang chứa (đang bật trước), luôn hiện kể cả hết hàng.
        $camps = [];
        try {
            foreach (self::db()->query("SELECT campaign_id, campaign_name, operation_status, item_group_ids FROM tiktok_ads_campaigns
                    WHERE item_group_ids IS NOT NULL AND item_group_ids NOT IN ('', '[]') ORDER BY operation_status = 'ENABLE' DESC, campaign_name")->fetchAll() as $c) {
                foreach (json_decode((string) $c['item_group_ids'], true) ?: [] as $g) {
                    $camps[(string) $g][] = ['id' => (string) $c['campaign_id'], 'name' => (string) $c['campaign_name'], 'on' => $c['operation_status'] === 'ENABLE'];
                }
            }
        } catch (Throwable) {
        }
        $keep = array_flip(array_map('strval', $keep));
        $hidden = 0;
        foreach ($out as $i => $p) {
            $k = $stock[$p['id']] ?? null;
            $out[$i]['stock'] = $k['stock'] ?? null;
            $out[$i]['camps'] = $camps[$p['id']] ?? [];
            $out[$i]['running'] = $p['occupied'] || in_array(true, array_column($out[$i]['camps'], 'on'), true);
            if ($out[$i]['running']) {
                continue; // đang chạy quảng cáo => luôn hiện
            }
            $sell = !in_array(strtoupper($p['status']), ['NOT_AVAILABLE', 'UNAVAILABLE', 'INACTIVE', 'DELETED'], true)
                && ($stock === [] || ($k !== null && $k['active'] && $k['stock'] > 0));
            if (!$sell && !isset($keep[$p['id']])) {
                unset($out[$i]);
                $hidden++;
            }
        }
        $out = array_values($out);
        self::$hiddenProducts = $hidden;
        // Đang chạy quảng cáo lên đầu, rồi theo số đã bán.
        usort($out, static fn ($x, $y) => [(int) $y['running'], $y['sales']] <=> [(int) $x['running'], $x['sales']]);
        return $out;
    }

    /** Số sản phẩm bị ẩn ở lần storeProducts() gần nhất (ngừng bán / hết hàng). */
    public static int $hiddenProducts = 0;

    /** Tài khoản TikTok (nguồn video / phát LIVE) dùng được cho GMV Max của shop. */
    public static function identities(string $adv, array $store): array
    {
        $a = self::acct($adv);
        $r = self::call('GET', '/gmv_max/identity/get/', ['advertiser_id' => $adv, 'store_id' => $store['store_id'], 'store_authorized_bc_id' => $store['bc_id']], (string) $a['access_token']);
        return array_values(array_map(static fn ($i) => [
            'id' => (string) ($i['identity_id'] ?? ''), 'type' => (string) ($i['identity_type'] ?? ''), 'name' => self::clean($i['display_name'] ?? ''),
            'user' => self::clean($i['user_name'] ?? ''), 'image' => self::clean($i['profile_image'] ?? ''),
            'product' => !empty($i['product_gmv_max_available']), 'live' => !empty($i['live_gmv_max_available']),
            'why' => self::clean($i['unavailable_reason'] ?? ''), 'raw' => array_filter([
                'identity_id' => $i['identity_id'] ?? null, 'identity_type' => $i['identity_type'] ?? null,
                'identity_authorized_bc_id' => $i['identity_authorized_bc_id'] ?? null, 'identity_authorized_shop_id' => $i['identity_authorized_shop_id'] ?? null,
                'store_id' => $i['store_id'] ?? null,
            ], static fn ($v) => $v !== null && $v !== ''),
        ], $r['identity_list'] ?? []));
    }

    /** Video có gắn sản phẩm mà GMV Max dùng được, mới đăng trước, kể cả video chưa từng chạy quảng cáo. @return array<string, array{title:string, user:string}> */
    public static function productVideos(string $spu): array
    {
        $out = [];
        $ran = false;
        foreach (self::accounts() as $a) {
            $adv = (string) $a['advertiser_id'];
            if (!json_decode((string) ($a['stores_json'] ?? ''), true)) {
                continue; // tài khoản không chạy GMV Max
            }
            $ran = true;
            $store = self::storeInfo($adv);
            $ids = array_column(array_filter(self::identities($adv, $store), static fn ($i) => $i['product']), 'raw');
            foreach (array_chunk($ids, 20) ?: [[]] as $chunk) {
                for ($page = 1, $pages = 1; $page <= $pages && $page <= 10; $page++) {
                    $r = self::call('GET', '/gmv_max/video/get/', ['advertiser_id' => $adv, 'store_id' => $store['store_id'], 'store_authorized_bc_id' => $store['bc_id'], 'spu_id_list' => [$spu],
                        'need_auth_code_video' => 'true', 'sort_field' => 'POST_TIME', 'sort_type' => 'DESC', 'page' => $page, 'page_size' => 50] + ($chunk ? ['identity_list' => $chunk] : []), (string) self::acct($adv)['access_token']);
                    foreach ($r['item_list'] ?? [] as $v) {
                        if (($id = (string) ($v['item_id'] ?? '')) !== '' && in_array($spu, array_map('strval', $v['spu_id_list'] ?? [$spu]), true)) {
                            $i = $v['identity_info'] ?? [];
                            $out[$id] = ['title' => self::clean($v['text'] ?? ''), 'user' => ltrim(self::clean($i['user_name'] ?? $i['display_name'] ?? ''), '@')];
                        }
                    }
                    $pages = (int) ($r['page_info']['total_page'] ?? 1);
                }
            }
        }
        if (!$ran) {
            throw new TikTokAdsError('Chưa có tài khoản quảng cáo chạy GMV Max.');
        }
        return $out;
    }

    /** ROI mục tiêu + ngân sách TikTok gợi ý (ngân sách đổi ra đồng). */
    public static function bidRecommend(string $adv, string $type, array $spus, string $identity = ''): array
    {
        $a = self::acct($adv);
        $store = self::storeInfo($adv);
        $p = ['advertiser_id' => $adv, 'store_id' => $store['store_id'], 'shopping_ads_type' => $type === 'LIVE' ? 'LIVE' : 'PRODUCT', 'optimization_goal' => 'VALUE'];
        if ($type === 'LIVE') {
            $p['identity_id'] = $identity;
        } elseif ($spus) {
            $p['item_group_ids'] = array_slice(array_values($spus), 0, 50);
        }
        $r = self::call('GET', '/gmv_max/bid/recommend/', $p, (string) $a['access_token']);
        $rate = self::rateFor((string) ($a['currency'] ?? 'VND'));
        return ['roi' => isset($r['roas_bid']) ? round((float) $r['roas_bid'], 2) : null, 'budget' => isset($r['budget']) ? round((float) $r['budget'] * $rate) : null];
    }

    /**
     * Tạo chiến dịch GMV Max mới (sản phẩm hoặc LIVE). Tiền nhập bằng đồng.
     * @param array{adv:string,type:string,name:string,budget:float,roi:float,spus:string[],identities:string[],affiliate:bool,fast:bool} $in
     */
    public static function createCampaign(array $in): string
    {
        $adv = preg_replace('/\D/', '', (string) $in['adv']);
        $a = self::acct($adv);
        $type = $in['type'] === 'LIVE' ? 'LIVE' : 'PRODUCT';
        $name = trim(preg_replace('/\s+/u', ' ', (string) $in['name']) ?? '');
        if ($name === '' || mb_strlen($name) > 512) {
            throw new TikTokAdsError('Nhập tên chiến dịch.');
        }
        $roi = round((float) $in['roi'], 2);
        if ($roi <= 0 || $roi > 100) {
            throw new TikTokAdsError('ROI mục tiêu không hợp lệ.');
        }
        $rate = self::rateFor((string) ($a['currency'] ?? 'VND'));
        $vnd = (float) $in['budget'];
        if ($vnd <= 0) {
            throw new TikTokAdsError('Nhập ngân sách ngày.');
        }
        $store = self::storeInfo($adv);
        $ids = self::identities($adv, $store);
        $byId = array_column($ids, null, 'id');
        $pickIds = array_values(array_filter(array_map('strval', $in['identities'] ?? []), static fn ($i) => isset($byId[$i])));
        $p = ['advertiser_id' => $adv, 'request_id' => (string) random_int(1000000000000000, PHP_INT_MAX), 'store_id' => $store['store_id'],
            'store_authorized_bc_id' => $store['bc_id'], 'campaign_name' => $name, 'shopping_ads_type' => $type, 'optimization_goal' => 'VALUE',
            'deep_bid_type' => 'VO_MIN_ROAS', 'roas_bid' => $roi, 'budget' => round($vnd / $rate, $rate > 1 ? 2 : 0),
            'schedule_type' => 'SCHEDULE_FROM_NOW', 'schedule_start_time' => gmdate('Y-m-d H:i:s', time() + 60)];
        if ($type === 'LIVE') {
            if (count($pickIds) !== 1 || !$byId[$pickIds[0]]['live']) {
                throw new TikTokAdsError('Chọn đúng 1 tài khoản TikTok phát LIVE (loại dùng được cho LIVE GMV Max).');
            }
            $p['identity_list'] = [$byId[$pickIds[0]]['raw']];
        } else {
            $spus = array_values(array_unique(array_filter(array_map(static fn ($s) => preg_replace('/[^\w-]/', '', (string) $s), $in['spus'] ?? []))));
            if (!$spus) {
                throw new TikTokAdsError('Chọn ít nhất 1 sản phẩm.');
            }
            if (count($spus) > 400) {
                throw new TikTokAdsError('Tối đa 400 sản phẩm mỗi chiến dịch.');
            }
            $p += ['product_specific_type' => 'CUSTOMIZED_PRODUCTS', 'item_group_ids' => $spus, 'product_video_specific_type' => 'AUTO_SELECTION',
                'affiliate_posts_enabled' => (bool) ($in['affiliate'] ?? true), 'accelerate_testing_for_new_videos' => !empty($in['fast']) ? 'ON' : 'OFF'];
            $prodIds = array_values(array_filter($pickIds, static fn ($i) => $byId[$i]['product']));
            if ($prodIds) {
                $p['identity_list'] = array_map(static fn ($i) => $byId[$i]['raw'], array_slice($prodIds, 0, 20));
            }
        }
        $r = self::call('POST', '/campaign/gmv_max/create/', $p, (string) $a['access_token']);
        $cid = (string) ($r['campaign_id'] ?? '');
        if ($cid === '') {
            throw new TikTokAdsError('TikTok không trả mã chiến dịch mới.');
        }
        self::db()->prepare('REPLACE INTO tiktok_ads_campaigns (campaign_id, advertiser_id, campaign_name, promotion_type, operation_status, store_id, budget, roas_bid, item_group_ids)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$cid, $adv, mb_substr($name, 0, 255), $type === 'LIVE' ? 'LIVE_GMV_MAX' : 'PRODUCT_GMV_MAX', 'ENABLE',
            $store['store_id'], $p['budget'], $roi, $type === 'LIVE' ? null : json_encode($p['item_group_ids'])]);
        if ($type === 'PRODUCT') {
            Settings::set('tt_fast_' . $cid, $p['accelerate_testing_for_new_videos']);
        }
        self::db()->prepare('INSERT INTO tiktok_ads_edits (campaign_id, field, old_value, new_value, username) VALUES (?, ?, ?, ?, ?)')
            ->execute([$cid, 'create', null, mb_substr('Tạo: ' . num($vnd) . 'đ/ngày, ROI ' . num($roi, 2), 0, 60), Perm::me()['username'] ?? '']);
        Records::log('Tạo chiến dịch QC TikTok', 'tiktok_ads', 0, 'Tạo chiến dịch GMV Max ' . ($type === 'LIVE' ? 'LIVE' : 'sản phẩm') . ' "' . $name . '": ngân sách '
            . vnd($vnd) . '/ngày, ROI mục tiêu ' . num($roi, 2) . ($type === 'LIVE' ? '' : ', ' . count($p['item_group_ids']) . ' sản phẩm') . '.');
        return $cid;
    }

    /** Đổi danh sách sản phẩm của chiến dịch GMV Max sản phẩm. */
    public static function updateProducts(string $campaignId, array $spus): string
    {
        $c = self::campaign($campaignId) ?? throw new TikTokAdsError('Không tìm thấy chiến dịch.');
        if ($c['promotion_type'] === 'LIVE_GMV_MAX') {
            throw new TikTokAdsError('Chiến dịch LIVE không có danh sách sản phẩm.');
        }
        if (self::editsToday($campaignId) >= self::MAX_EDITS_PER_DAY) {
            throw new TikTokAdsError('Chiến dịch này đã sửa ' . self::MAX_EDITS_PER_DAY . ' lần hôm nay. Sửa liên tục làm TikTok phải học lại, để mai sửa tiếp.');
        }
        $spus = array_values(array_unique(array_filter(array_map(static fn ($s) => preg_replace('/[^\w-]/', '', (string) $s), $spus))));
        if (!$spus) {
            throw new TikTokAdsError('Chiến dịch cần ít nhất 1 sản phẩm.');
        }
        self::call('POST', '/campaign/gmv_max/update/', ['advertiser_id' => (string) $c['advertiser_id'], 'campaign_id' => $campaignId, 'item_group_ids' => $spus], (string) $c['access_token']);
        $old = json_decode((string) ($c['item_group_ids'] ?? '[]'), true) ?: [];
        self::db()->prepare('UPDATE tiktok_ads_campaigns SET item_group_ids = ? WHERE campaign_id = ?')->execute([json_encode($spus), $campaignId]);
        $msg = 'Đã đổi sản phẩm của chiến dịch "' . $c['campaign_name'] . '": ' . count($spus) . ' sản phẩm (trước ' . count($old) . ').';
        self::db()->prepare('INSERT INTO tiktok_ads_edits (campaign_id, field, old_value, new_value, username) VALUES (?, ?, ?, ?, ?)')
            ->execute([$campaignId, 'products', count($old) . ' SP', count($spus) . ' SP', Perm::me()['username'] ?? '']);
        Records::log('Sửa quảng cáo TikTok', 'tiktok_ads', 0, $msg);
        return $msg;
    }

    // ------------------------------------------------------------------ Nhóm sản phẩm

    /** @return array<int,string> id => tên */
    public static function groups(): array
    {
        return array_column(self::db()->query('SELECT id, name FROM tiktok_product_groups ORDER BY name')->fetchAll(), 'name', 'id');
    }

    public static function addGroup(string $name): void
    {
        $name = trim(mb_substr($name, 0, 120));
        if ($name === '') {
            throw new TikTokAdsError('Nhập tên nhóm sản phẩm.');
        }
        self::db()->prepare('INSERT IGNORE INTO tiktok_product_groups (name) VALUES (?)')->execute([$name]);
        Records::log('Thêm nhóm SP TikTok', 'tiktok_ads', 0, $name);
    }

    public static function setGroup(string $productId, int $groupId): void
    {
        if ($productId === '') {
            throw new TikTokAdsError('Thiếu mã sản phẩm.');
        }
        if ($groupId <= 0) {
            self::db()->prepare('DELETE FROM tiktok_product_group_map WHERE product_id = ?')->execute([$productId]);
        } else {
            if (!isset(self::groups()[$groupId])) {
                throw new TikTokAdsError('Nhóm không tồn tại.');
            }
            self::db()->prepare('REPLACE INTO tiktok_product_group_map (product_id, group_id) VALUES (?, ?)')->execute([$productId, $groupId]);
        }
        Records::log('Ghép nhóm SP TikTok', 'tiktok_ads', 0, 'Sản phẩm ' . $productId . ' → ' . (self::groups()[$groupId] ?? 'chưa ghép'));
    }

    // ------------------------------------------------------------------ Cài đặt

    public static function settings(): array
    {
        // CEO 16/12/2026: VAT 8% tính trên giá bán ra (khách trả). Đổi một lần mức cũ 10% (mặc định trước đây) sang 8%.
        if (Records::ready() && Settings::get('vat_8pct_applied') === null) {
            try {
                if (in_array(Settings::get('tiktok_vat_pct'), [null, '', '10'], true)) {
                    Settings::set('tiktok_vat_pct', '8');
                }
                Settings::set('vat_8pct_applied', date('Y-m-d'));
            } catch (Throwable) {
            }
        }
        return [
            'usd_rate' => (float) Settings::get('tiktok_usd_rate', '0'),
            'vat_pct' => (float) Settings::get('tiktok_vat_pct', '8'),
        ];
    }

    /** Tỉ giá đổi tiền tài khoản QC sang đồng. */
    public static function rateFor(string $currency): float
    {
        if (strtoupper($currency) === 'VND' || $currency === '') {
            return 1.0;
        }
        $r = self::settings()['usd_rate'];
        if ($r <= 0) {
            throw new TikTokAdsError('Tài khoản QC tính bằng ' . $currency . ': nhập tỉ giá ở ô Cài đặt cuối trang trước.');
        }
        return $r;
    }

    private const GUARD_COST = 1000000; // dưới mức này số còn ít, chưa kết luận được
    private const GUARD_ROI = 4.0;      // quanh mức hoà vốn

    /**
     * Chiến dịch hôm nay chi nhiều mà doanh thu về thấp: báo chuông cho chủ CRM, mỗi chiến dịch 1 lần / ngày. Chỉ báo, không tự tắt.
     * @return string[] dòng log, chỉ có số lượng
     */
    public static function guardCron(): array
    {
        $today = date('Y-m-d');
        $s = json_decode((string) Settings::get('tt_ads_canh_chi'), true) ?: [];
        $told = ($s['day'] ?? '') === $today ? $s['ids'] : [];
        $st = self::db()->prepare("SELECT h.campaign_id, c.campaign_name, COALESCE(a.currency, 'VND') cur, SUM(h.cost) cost, SUM(h.revenue) rev FROM tiktok_ads_hourly h
            JOIN tiktok_ads_campaigns c USING (campaign_id) LEFT JOIN tiktok_ads_accounts a ON a.advertiser_id = h.advertiser_id
            WHERE h.stat_hour >= ? AND COALESCE(c.operation_status, '') <> 'DISABLE' GROUP BY h.campaign_id, c.campaign_name, a.currency HAVING SUM(h.cost) > 0");
        $st->execute([$today]);
        $rows = $st->fetchAll();
        $new = 0;
        foreach ($rows as $r) {
            $cost = (float) $r['cost'] * self::rateFor((string) $r['cur']);
            $roi = (float) $r['rev'] / (float) $r['cost'];
            if ($cost < self::GUARD_COST || $roi >= self::GUARD_ROI || in_array((string) $r['campaign_id'], $told, true)) {
                continue;
            }
            $told[] = (string) $r['campaign_id'];
            $new++;
            if (RevLock::owner() !== '') {
                Notify::send(RevLock::owner(), 'megaphone', 'Quảng cáo TikTok "' . mb_substr((string) $r['campaign_name'], 0, 80) . '" hôm nay đã chi ' . vnd($cost) . ' mà ROI mới ' . num($roi, 2)
                    . '. Xem có cần tạm dừng không.', url('tiktok-ads', ['c' => $r['campaign_id']]));
            }
        }
        if ($new) {
            Settings::set('tt_ads_canh_chi', json_encode(['day' => $today, 'ids' => $told]));
        }
        return ['Canh tiền quảng cáo TikTok: ' . count($rows) . ' chiến dịch có chi hôm nay, báo mới ' . $new . ', đã báo trong ngày ' . count($told)];
    }

    // ------------------------------------------------------------------ Báo cáo cho trang

    /**
     * Gộp số liệu quảng cáo với đơn thực trong CRM cho khoảng ngày [from, to].
     * Doanh thu / đơn / giá vốn thực của mỗi nhóm sản phẩm được chia cho các chiến dịch theo tỉ lệ
     * doanh thu TikTok báo của nhóm đó trong từng chiến dịch.
     */
    public static function dashboard(string $from, string $to): array
    {
        $db = self::db();
        $set = self::settings();
        $vat = $set['vat_pct'] / 100;
        $groups = self::groups();
        $map = array_column($db->query('SELECT product_id, group_id FROM tiktok_product_group_map')->fetchAll(), 'group_id', 'product_id');
        $gkey = static fn (string $pid): string => isset($map[$pid]) && isset($groups[(int) $map[$pid]]) ? 'g' . (int) $map[$pid] : 'p' . $pid;

        // Tỉ giá theo tài khoản (lỗi tỉ giá => báo cho trang, không bịa số).
        $rates = [];
        $rateError = null;
        foreach (self::accounts() as $a) {
            try {
                $rates[$a['advertiser_id']] = self::rateFor((string) $a['currency']);
            } catch (TikTokAdsError $e) {
                $rates[$a['advertiser_id']] = 0.0;
                $rateError = $e->getMessage();
            }
        }
        $rate = static fn (string $adv): float => $rates[$adv] ?? 1.0;

        // --- Chiến dịch + số liệu TikTok báo ---
        $camps = [];
        foreach ($db->query('SELECT * FROM tiktok_ads_campaigns ORDER BY campaign_name')->fetchAll() as $c) {
            $r = $rate((string) $c['advertiser_id']);
            $camps[$c['campaign_id']] = [
                'id' => (string) $c['campaign_id'], 'name' => (string) $c['campaign_name'], 'type' => (string) $c['promotion_type'],
                'status' => (string) $c['operation_status'], 'secondary' => (string) $c['secondary_status'],
                'budget' => $c['budget'] !== null ? (float) $c['budget'] * $r : null, 'roas_bid' => $c['roas_bid'] !== null ? (float) $c['roas_bid'] : null,
                'items' => json_decode((string) ($c['item_group_ids'] ?? '[]'), true) ?: [],
                'cost' => 0.0, 'tt_rev' => 0.0, 'tt_orders' => 0, 'groups' => [],
                'real_rev' => 0.0, 'payout' => 0.0, 'real_orders' => 0.0, 'cancelled' => 0.0, 'cogs' => 0.0, 'edits' => 0, 'videos' => null,
            ];
        }
        $st = $db->prepare('SELECT campaign_id, advertiser_id, SUM(cost) cost, SUM(revenue) rev, SUM(orders) o FROM tiktok_ads_hourly
            WHERE stat_hour >= ? AND stat_hour < ? GROUP BY campaign_id, advertiser_id');
        $toNext = date('Y-m-d', strtotime($to . ' +1 day'));
        $st->execute([$from . ' 00:00:00', $toNext . ' 00:00:00']);
        foreach ($st->fetchAll() as $h) {
            if (!isset($camps[$h['campaign_id']])) {
                continue;
            }
            $r = $rate((string) $h['advertiser_id']);
            $camps[$h['campaign_id']]['cost'] = (float) $h['cost'] * $r;
            $camps[$h['campaign_id']]['tt_rev'] = (float) $h['rev'] * $r;
            $camps[$h['campaign_id']]['tt_orders'] = (int) $h['o'];
        }
        foreach (self::videoCounts() as $cid => $vc) {
            if (isset($camps[$cid])) {
                $camps[$cid]['videos'] = $vc;
            }
        }
        foreach ($db->query("SELECT campaign_id, COUNT(*) n FROM tiktok_ads_edits WHERE created_at >= CURDATE() AND field IN ('budget', 'roas_bid', 'status', 'products') GROUP BY campaign_id")->fetchAll() as $e) {
            if (isset($camps[$e['campaign_id']])) {
                $camps[$e['campaign_id']]['edits'] = (int) $e['n'];
            }
        }

        // --- Theo sản phẩm (SPU) ---
        $titles = [];
        foreach ($db->query("SELECT product_id, MAX(title) t FROM tiktok_products GROUP BY product_id")->fetchAll() as $p) {
            $titles[(string) $p['product_id']] = (string) $p['t'];
        }
        $spu = [];
        $st = $db->prepare('SELECT campaign_id, item_group_id, advertiser_id, SUM(cost) cost, SUM(revenue) rev, SUM(orders) o FROM tiktok_ads_spu
            WHERE stat_date BETWEEN ? AND ? GROUP BY campaign_id, item_group_id, advertiser_id');
        $st->execute([$from, $to]);
        $spuRows = $st->fetchAll();
        $weights = []; // [campaign][groupKey] => doanh thu TikTok báo
        foreach ($spuRows as $s) {
            $pid = (string) $s['item_group_id'];
            $r = $rate((string) $s['advertiser_id']);
            $spu[$pid] ??= ['product_id' => $pid, 'title' => $titles[$pid] ?? ('Sản phẩm #' . $pid), 'group_id' => isset($map[$pid]) ? (int) $map[$pid] : 0,
                'campaigns' => [], 'cost' => 0.0, 'tt_rev' => 0.0, 'orders' => 0];
            $spu[$pid]['cost'] += (float) $s['cost'] * $r;
            $spu[$pid]['tt_rev'] += (float) $s['rev'] * $r;
            $spu[$pid]['orders'] += (int) $s['o'];
            if (isset($camps[$s['campaign_id']])) {
                $spu[$pid]['campaigns'][$s['campaign_id']] = $camps[$s['campaign_id']]['name'];
                $weights[$s['campaign_id']][$gkey($pid)] = ($weights[$s['campaign_id']][$gkey($pid)] ?? 0) + (float) $s['rev'] * $r;
            }
        }
        $hasSpu = (bool) $spuRows;
        // Chưa có số theo sản phẩm: dùng danh sách sản phẩm của chiến dịch, chia đều doanh thu TikTok báo cho các nhóm.
        foreach ($camps as $id => $c) {
            if (isset($weights[$id]) || !$c['items']) {
                continue;
            }
            $keys = array_values(array_unique(array_map(static fn ($p) => $gkey((string) $p), $c['items'])));
            foreach ($keys as $k) {
                $weights[$id][$k] = $c['tt_rev'] > 0 ? $c['tt_rev'] / count($keys) : 0.0;
            }
        }

        // --- Đơn thực trong CRM theo nhóm sản phẩm ---
        $costBySku = [];
        try {
            foreach (Records::query("SELECT sku, tiktok_sku, cost FROM ka_products WHERE cost IS NOT NULL AND cost > 0") as $p) {
                foreach ([(string) $p['tiktok_sku'], (string) $p['sku']] as $k) {
                    if ($k !== '' && !isset($costBySku[$k])) {
                        $costBySku[$k] = (float) $p['cost'];
                    }
                }
            }
        } catch (Throwable) {
        }
        // Phần nặng (đọc từng đơn): nhớ lại tới khi có đơn / tiền về ví mới
        [$real, $missingCost, $finCount, $avgRatio, $totalOrders, $totalCancelled, $totalUnpaid] = DataCache::get(
            'tta-don2 ' . json_encode([$from, $toNext, date('Y-m-d H'), $map, array_keys($groups), $costBySku]),
            ['tiktok_orders', 'tiktok_settlements'],
            static fn (): array => self::realOrders($db, $from, $toNext, $gkey, $costBySku)
        );

        // --- Chia đơn thực cho chiến dịch ---
        $groupTotal = [];
        foreach ($weights as $cid => $ws) {
            foreach ($ws as $k => $w) {
                $groupTotal[$k] = ($groupTotal[$k] ?? 0) + $w;
            }
        }
        foreach ($weights as $cid => $ws) {
            if (!isset($camps[$cid])) {
                continue;
            }
            foreach ($ws as $k => $w) {
                $share = ($groupTotal[$k] ?? 0) > 0 ? $w / $groupTotal[$k] : 0;
                $g = $real[$k] ?? ['rev' => 0, 'payout' => 0, 'orders' => 0, 'cancelled' => 0, 'cogs' => 0];
                $camps[$cid]['real_rev'] += $g['rev'] * $share;
                $camps[$cid]['payout'] += $g['payout'] * $share;
                $camps[$cid]['real_orders'] += $g['orders'] * $share;
                $camps[$cid]['cancelled'] += $g['cancelled'] * $share;
                $camps[$cid]['cogs'] += $g['cogs'] * $share;
                $label = str_starts_with($k, 'g') ? $groups[(int) substr($k, 1)] : 'Chưa phân loại';
                $camps[$cid]['groups'][$label] = ($camps[$cid]['groups'][$label] ?? 0) + $share;
            }
        }

        // --- Lãi lỗ, nhận định ---
        $sum = ['budget' => 0.0, 'cost' => 0.0, 'tt_rev' => 0.0, 'tt_orders' => 0, 'real_rev' => 0.0, 'payout' => 0.0, 'real_orders' => 0.0, 'cancelled' => 0.0, 'cogs' => 0.0, 'profit' => 0.0];
        $feeKnown = $finCount['none'] === 0;
        $counts = ['all' => 0, 'loss' => 0, 'thin' => 0, 'good' => 0, 'up' => 0, 'idle' => 0];
        foreach ($camps as &$c) {
            $c += self::judge($c, $vat, $feeKnown);
            $counts[$c['verdict']]++;
            if ($c['verdict'] !== 'idle') {
                $counts['all']++; // "Tất cả" = các chiến dịch có chạy quảng cáo trong khoảng ngày
            }
            if ($c['status'] === 'ENABLE' && $c['budget'] !== null) {
                $sum['budget'] += $c['budget'];
            }
            foreach (['cost', 'tt_rev', 'tt_orders', 'real_rev', 'payout', 'real_orders', 'cancelled', 'cogs', 'profit'] as $k) {
                $sum[$k] += $c[$k];
            }
        }
        unset($c);
        uasort($camps, static fn ($a, $b) => [$b['cost'], $b['status'] === 'ENABLE'] <=> [$a['cost'], $a['status'] === 'ENABLE']);
        $sum['fee'] = $sum['real_rev'] - $sum['payout']; // phí sàn + affiliate + vận chuyển... = khách trả − tiền về ví
        $sum['vat'] = $sum['real_rev'] * $vat;
        $finErr = null;
        $finAt = 0;
        try {
            foreach (TikTokShop::shops() as $sh) {
                $fs = TikTokShop::finance((string) $sh['shop_id']);
                $finErr ??= $fs['last_error'];
                $finAt = max($finAt, $fs['synced_at']);
            }
        } catch (Throwable) {
        }

        foreach ($spu as &$s) {
            $s['campaigns'] = implode(', ', $s['campaigns']);
            $s['roi'] = $s['cost'] > 0 ? $s['tt_rev'] / $s['cost'] : null;
        }
        unset($s);
        usort($spu, static fn ($a, $b) => $b['cost'] <=> $a['cost']);

        // --- Theo giờ (ngày cuối của khoảng) ---
        $hourly = array_fill(0, 24, ['cost' => 0.0, 'rev' => 0.0, 'orders' => 0, 'has' => false]);
        $st = $db->prepare('SELECT HOUR(stat_hour) h, advertiser_id, SUM(cost) cost, SUM(revenue) rev, SUM(orders) o FROM tiktok_ads_hourly
            WHERE stat_hour >= ? AND stat_hour < ? GROUP BY HOUR(stat_hour), advertiser_id');
        $st->execute([$to . ' 00:00:00', $toNext . ' 00:00:00']);
        foreach ($st->fetchAll() as $h) {
            $r = $rate((string) $h['advertiser_id']);
            $i = (int) $h['h'];
            $hourly[$i]['cost'] += (float) $h['cost'] * $r;
            $hourly[$i]['rev'] += (float) $h['rev'] * $r;
            $hourly[$i]['orders'] += (int) $h['o'];
            $hourly[$i]['has'] = true;
        }

        // GMV Max sản phẩm vs GMV Max LIVE (số TikTok báo)
        $byType = [];
        foreach (['product', 'live'] as $t) {
            $byType[$t] = ['cost' => 0.0, 'rev' => 0.0, 'orders' => 0, 'running' => 0, 'all' => 0, 'budget' => 0.0];
        }
        foreach ($camps as $c) {
            $t = $c['type'] === 'LIVE_GMV_MAX' ? 'live' : 'product';
            $byType[$t]['all']++;
            $byType[$t]['cost'] += $c['cost'];
            $byType[$t]['rev'] += $c['tt_rev'];
            $byType[$t]['orders'] += $c['tt_orders'];
            if ($c['cost'] > 0) {
                $byType[$t]['running']++;
                $byType[$t]['budget'] += (float) ($c['budget'] ?? 0);
            }
        }
        foreach ($byType as &$b) {
            $b['roi'] = $b['cost'] > 0 ? $b['rev'] / $b['cost'] : null;
            $b['cpo'] = $b['orders'] > 0 ? $b['cost'] / $b['orders'] : null;
        }
        unset($b);

        return [
            'byType' => $byType, 'liveKnown' => (bool) $db->query("SELECT 1 FROM tiktok_ads_campaigns WHERE promotion_type <> '' LIMIT 1")->fetchColumn(),
            'campaigns' => array_values($camps), 'counts' => $counts, 'sum' => $sum, 'spu' => $spu, 'hasSpu' => $hasSpu,
            'hourly' => $hourly, 'groups' => $groups, 'settings' => $set, 'rateError' => $rateError,
            'fin' => $finCount, 'avgRatio' => $avgRatio, 'finError' => $finErr, 'finAt' => $finAt,
            'writeOk' => array_map(static fn ($a) => self::canWrite((string) $a['advertiser_id']), array_filter(self::accounts(), static fn ($a) => json_decode((string) ($a['stores_json'] ?? ''), true))),
            'shopOrders' => $totalOrders, 'shopCancelled' => $totalCancelled,
            'shop' => self::shopTotals($real, $totalOrders, $totalCancelled, $totalUnpaid, $sum['cost'], $vat),
            'missingCost' => array_slice($missingCost, 0, 20, true), 'missingCostCount' => count($missingCost),
        ];
    }

    /**
     * Đơn thực theo nhóm sản phẩm trong [$from, $toNext): doanh thu, tiền về ví, đơn huỷ, giá vốn. Chỉ đọc tiktok_orders + tiktok_settlements (DataCache).
     * @return array{0:array,1:array,2:array,3:?float,4:int,5:int,6:int}
     */
    private static function realOrders(PDO $db, string $from, string $toNext, callable $gkey, array $costBySku): array
    {
        $real = []; // groupKey => rev, payout, orders, cancelled, cogs
        $missingCost = [];
        // Tiền về ví: đơn đã quyết toán = số thật, chưa quyết toán = TikTok ước tính; đơn TikTok chưa có số
        // thì tạm tính theo tỉ lệ (tiền về ví ÷ giá trị đơn) thực tế trung bình 30 ngày gần nhất.
        $fin = [];
        $avgRatio = null;
        try {
            $st = $db->prepare('SELECT s.order_id, s.status, s.settlement FROM tiktok_settlements s JOIN tiktok_orders o ON o.shop_id = s.shop_id AND o.order_id = s.order_id
                WHERE o.create_time >= ? AND o.create_time < ?');
            $st->execute([strtotime($from . ' 00:00:00'), strtotime($toNext . ' 00:00:00')]);
            foreach ($st->fetchAll() as $f) {
                $fin[(string) $f['order_id']] = [(string) $f['status'], (float) $f['settlement']];
            }
            $st = $db->prepare("SELECT SUM(s.settlement) st, SUM(COALESCE(o.items_value, o.total_amount)) tot, COUNT(*) n FROM tiktok_settlements s JOIN tiktok_orders o ON o.shop_id = s.shop_id AND o.order_id = s.order_id
                WHERE s.status = ? AND o.create_time >= ? AND o.order_status NOT IN ('CANCELLED', 'UNPAID') AND o.total_amount > 0 AND s.settlement > 0");
            static $ratio = null; // không phụ thuộc kỳ đang xem: trang so 2 kỳ chỉ tính 1 lần
            if ($ratio === null || $ratio[0] < time() - 60) {
                $ratio = [time(), null];
                foreach (['SETTLED', 'UNSETTLED'] as $stt) {
                    $st->execute([$stt, time() - 30 * 86400]);
                    $a = $st->fetch();
                    if ($a && (int) $a['n'] >= 5 && (float) $a['tot'] > 0) {
                        $ratio[1] = min(1.0, (float) $a['st'] / (float) $a['tot']);
                        break;
                    }
                }
            }
            $avgRatio = $ratio[1];
        } catch (Throwable) {
            DataCache::$skip = true;
        }
        $finCount = ['settled' => 0, 'est' => 0, 'avg' => 0, 'none' => 0];
        $st = $db->prepare('SELECT order_id, order_status, items_json FROM tiktok_orders WHERE create_time >= ? AND create_time < ?');
        $st->execute([strtotime($from . ' 00:00:00'), strtotime($toNext . ' 00:00:00')]);
        $totalOrders = 0;
        $totalCancelled = 0;
        $totalUnpaid = 0;
        foreach ($st->fetchAll() as $o) {
            $items = json_decode((string) $o['items_json'], true) ?: [];
            $status = (string) $o['order_status'];
            $isCancel = $status === 'CANCELLED';
            $skip = $status === 'UNPAID';
            $totalOrders++;
            $totalCancelled += $isCancel ? 1 : 0;
            $totalUnpaid += $skip ? 1 : 0;
            $lineRev = [];
            foreach ($items as $it) {
                $k = $gkey((string) ($it['product_id'] ?? ''));
                $lineRev[$k] = ($lineRev[$k] ?? 0) + (float) ($it['price'] ?? 0) * (int) ($it['qty'] ?? 1);
                $real[$k] ??= ['rev' => 0.0, 'payout' => 0.0, 'orders' => 0.0, 'cancelled' => 0.0, 'cogs' => 0.0];
                if (!$isCancel && !$skip) {
                    $sku = (string) ($it['sku'] ?? '');
                    if (isset($costBySku[$sku])) {
                        $real[$k]['cogs'] += $costBySku[$sku] * (int) ($it['qty'] ?? 1);
                    } else {
                        $missingCost[$sku !== '' ? $sku : ('#' . ($it['product_id'] ?? ''))] = (string) ($it['name'] ?? '');
                    }
                }
            }
            $v0 = array_sum($lineRev);
            $sum = $v0 ?: 1;
            $payout = null;
            if (!$isCancel && !$skip) {
                $f = $fin[(string) $o['order_id']] ?? null;
                if ($f !== null) {
                    $payout = $f[1];
                    $finCount[$f[0] === 'SETTLED' ? 'settled' : 'est']++;
                } elseif ($avgRatio !== null) {
                    $payout = array_sum($lineRev) * $avgRatio;
                    $finCount['avg']++;
                } else {
                    $finCount['none']++;
                }
            }
            foreach ($lineRev as $k => $v) {
                $share = count($lineRev) > 1 ? $v / $sum : 1.0; // đơn nhiều nhóm thì chia theo giá trị
                if ($isCancel) {
                    $real[$k]['cancelled'] += $share;
                } elseif (!$skip) {
                    $real[$k]['rev'] += $v;
                    // đơn 0đ (hàng mẫu) vẫn bị sàn trừ phí: chia đều cho các nhóm, không để mất
                    $real[$k]['payout'] += $payout === null ? $v : $payout * ($v0 > 0 ? $v / $v0 : 1 / count($lineRev));
                    $real[$k]['orders'] += $share;
                }
            }
        }
        return [$real, $missingCost, $finCount, $avgRatio, $totalOrders, $totalCancelled, $totalUnpaid];
    }

    /**
     * Lãi lỗ + nhận định cho 1 chiến dịch. Doanh thu thực = tiền về ví (đã trừ phí sàn, affiliate, vận chuyển theo từng đơn).
     * $feeKnown = false khi còn đơn chưa có số tiền về ví (chưa lấy được Finance API).
     */
    public static function judge(array $c, float $vat, bool $feeKnown = true): array
    {
        $gross = $c['real_rev'];
        $real = $c['payout'] ?? $gross;
        $margin = $real - $gross * $vat - $c['cogs']; // phần còn lại trước tiền QC
        $profit = $margin - $c['cost'];
        $roasReal = $c['cost'] > 0 ? $real / $c['cost'] : null;
        $breakeven = $margin > 0 ? $real / $margin : null;
        $roiNeed = $breakeven !== null && $real > 0 && $c['tt_rev'] > 0 ? $breakeven * $c['tt_rev'] / $real : null;
        $verdict = 'idle';
        $tip = null;
        $suggest = null;
        if ($c['cost'] > 0) {
            $pct = $real > 0 ? $profit / $real : -1;
            if ($profit < 0) {
                $verdict = 'loss';
                $tip = 'Đang lỗ: giảm ngân sách hoặc nâng ROI mục tiêu, theo dõi thêm 1–2 ngày rồi tắt nếu không cải thiện.';
                if ($roiNeed !== null) {
                    $suggest = round($roiNeed * 1.2, 1);
                    $tip = 'Đang lỗ: nâng ROI mục tiêu lên ~' . num($suggest, 1) . ' (hoặc giảm ngân sách), theo dõi 1–2 ngày rồi tắt nếu không cải thiện.';
                    if ($c['roas_bid'] !== null && $suggest <= $c['roas_bid']) {
                        $suggest = null;
                        $tip = 'Đang lỗ dù ROI mục tiêu đã cao: giảm ngân sách 20–30% hoặc tạm dừng, theo dõi thêm 1–2 ngày.';
                    }
                }
            } elseif ($roasReal !== null && $breakeven !== null && $roasReal >= 2 * $breakeven) {
                $verdict = 'up';
                if ($roiNeed !== null) {
                    $s = round($roiNeed * 1.2, 1);
                    if ($c['roas_bid'] === null || $s < $c['roas_bid']) {
                        // Hạ từng nấc 10%: hạ một lần về sát hoà vốn khi ngân sách còn mở rộng thì tiền quảng cáo tăng vọt không kiểm soát
                        $suggest = $c['roas_bid'] === null ? $s : max($s, round($c['roas_bid'] * 0.9, 1));
                        $tip = 'Đang lãi cao: hạ ROI mục tiêu về ' . num($suggest, 1) . ' để bán rộng hơn, giữ 3 ngày rồi xét tiếp' . ($suggest > $s ? ' (thấp nhất ~' . num($s, 1) . ')' : '') . '.';
                    } else {
                        $tip = 'Đang lãi cao: có thể tăng ngân sách ngày để bán thêm.';
                    }
                }
            } elseif ($pct >= 0.15) {
                $verdict = 'good';
            } else {
                $verdict = 'thin';
            }
            // Thiếu giá vốn hoặc tiền về ví thì lãi đang bị tính cao hơn thật: không gợi ý hạ ROI mục tiêu.
            $missing = array_filter([$c['cogs'] <= 0 && $real > 0 ? 'giá vốn' : null, !$feeKnown ? 'tiền về ví (phí sàn) của một số đơn' : null]);
            if ($missing && $verdict !== 'loss') {
                $suggest = null;
                $tip = 'Chưa có ' . implode(' và ', $missing) . ' nên lãi đang cao hơn thực tế; nhập đủ rồi hãy chỉnh ROI.';
            }
        }
        // LIVE: đơn từ livestream không gắn được vào nhóm sản phẩm => doanh thu thực đã nằm trong các chiến dịch sản phẩm.
        // Đánh giá LIVE theo ROI TikTok báo so với ROI mục tiêu, không tính lỗ ảo.
        if (($c['type'] ?? '') === 'LIVE_GMV_MAX' && $real <= 0 && $c['cost'] > 0) {
            $roiTt = $c['tt_rev'] / $c['cost'];
            $target = $c['roas_bid'] ?? null;
            $verdict = $target === null ? 'thin' : ($roiTt >= $target ? 'good' : ($roiTt < $target * 0.7 ? 'loss' : 'thin'));
            $tip = 'LIVE: đánh giá theo ROI TikTok báo ' . num($roiTt, 2) . ($target !== null ? ' so với mục tiêu ' . num($target, 2) : '')
                . '. Tiền về ví của đơn livestream đã tính chung trong doanh thu shop.';
            $suggest = null;
        }
        return ['profit' => $profit, 'profit_pct' => $real > 0 ? $profit / $real * 100 : null, 'roas_real' => $roasReal, 'breakeven' => $breakeven,
            'roi_tt' => $c['cost'] > 0 ? $c['tt_rev'] / $c['cost'] : null, 'roi_need' => $roiNeed,
            'verdict' => $verdict, 'tip' => $tip, 'suggest' => $suggest];
    }

    /**
     * Toàn shop trong khoảng ngày (không chia theo chiến dịch): cùng định nghĩa với từng chiến dịch.
     * Doanh thu tổng = giá bán × số lượng của đơn không huỷ / đã thanh toán; tiền về ví theo từng đơn;
     * lãi = tiền về ví − VAT − giá vốn − toàn bộ chi QC.
     */
    private static function shopTotals(array $real, int $all, int $cancelled, int $unpaid, float $adCost, float $vat): array
    {
        $t = ['rev' => 0.0, 'payout' => 0.0, 'cogs' => 0.0];
        foreach ($real as $g) {
            $t['rev'] += $g['rev'];
            $t['payout'] += $g['payout'];
            $t['cogs'] += $g['cogs'];
        }
        $t['orders'] = $all - $cancelled - $unpaid;
        $t['cancelled'] = $cancelled;
        $t['unpaid'] = $unpaid;
        $t['all'] = $all;
        $t['fee'] = $t['rev'] - $t['payout'];
        $t['vat'] = $t['rev'] * $vat;
        $t['cost'] = $adCost;
        $t['profit'] = $t['payout'] - $t['vat'] - $t['cogs'] - $adCost;
        return $t;
    }

    // ------------------------------------------------------------------ Chi tiết 1 chiến dịch (giống TikTok Ads Manager)

    /** Thuộc tính + số liệu của 1 video trong chiến dịch GMV Max sản phẩm. */
    private const CREATIVE_METRICS = ['title', 'tt_account_name', 'tt_account_profile_image_url', 'tt_account_authorization_type', 'shop_content_type',
        'creative_delivery_status', 'cost', 'orders', 'gross_revenue', 'product_impressions', 'product_clicks', 'ad_click_rate', 'ad_conversion_rate',
        'ad_video_view_rate_2s', 'ad_video_view_rate_6s', 'ad_video_view_rate_p25', 'ad_video_view_rate_p50', 'ad_video_view_rate_p75', 'ad_video_view_rate_p100'];

    /** Trạng thái video GMV Max => [nhãn, màu pill, có đang chạy không]. */
    public const VIDEO_STATUS = [
        'DELIVERING' => ['Đang phân phối', 'ok', true], 'LEARNING' => ['Đang học', 'gold', true], 'IN_QUEUE' => ['Chờ thử', 'info', true],
        'NOT_DELIVERING' => ['Không phân phối', 'warn', false], 'NOT_DELIVERYING' => ['Không phân phối', 'warn', false],
        'EXCLUDED' => ['Đã loại khỏi chiến dịch', 'bad', false], 'AUTHORIZATION_NEEDED' => ['Cần ủy quyền', 'warn', false],
        'UNAVAILABLE' => ['Không dùng được', 'bad', false], 'REJECTED' => ['Bị từ chối', 'bad', false], 'NOT_ACTIVE' => ['Ngừng (cũ, 30 ngày không bán)', 'info', false],
    ];

    /** Nguồn video theo kiểu ủy quyền TikTok trả về (giúp đoán lý do video không dùng được / cần ủy quyền). */
    public const AUTH_SOURCE = [
        'AFFILIATE' => 'Video KOC affiliate: thường do hết hợp tác / creator ẩn, xoá video',
        'AUTH_CODE' => 'Video dùng mã ủy quyền: thường do mã hết hạn hoặc creator huỷ ủy quyền',
        'TTS_TT' => 'Video tài khoản shop: thường do video bị ẩn / xoá / để riêng tư',
        'BC_AUTH_TT' => 'Video tài khoản liên kết BC: thường do video bị ẩn / xoá hoặc gỡ liên kết',
        'OFFICIAL_ACCOUNT' => 'Video tài khoản chính thức: thường do video bị ẩn / xoá / để riêng tư',
        'MARKETING_ACCOUNT' => 'Video tài khoản marketing: thường do video bị ẩn / xoá / để riêng tư',
    ];

    /**
     * Bằng chứng thật cho video không chạy được, từ đơn affiliate của shop (TikTok Shop API, đã đồng bộ về CRM):
     * video còn ra đơn => video còn công khai, lý do là quyền dùng làm quảng cáo; KOC còn bán nhưng video ngừng ra đơn
     * => video nhiều khả năng đã ẩn / xoá / hết ủy quyền; KOC ngừng bán cho shop => hết hợp tác.
     * @param string[] $ids @return array<string,array{k:string,why:string,creator:string}>
     */
    public static function evidence(array $ids, array $products = []): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids))));
        if (!$ids) {
            return [];
        }
        $now = time();
        $recent = $now - 14 * 86400;
        $vid = [];
        $creators = [];
        try {
            $db = TikTokAffiliate::db();
            foreach (array_chunk($ids, 1000) as $chunk) {
                $in = implode(',', array_fill(0, count($chunk), '?'));
                $q = $db->prepare("SELECT content_id, MAX(creator) cr, COUNT(DISTINCT order_id) n, MAX(create_time) last FROM tiktok_aff_orders WHERE content_id IN ($in) GROUP BY content_id");
                $q->execute($chunk);
                foreach ($q->fetchAll() as $r) {
                    $vid[(string) $r['content_id']] = ['cr' => (string) $r['cr'], 'n' => (int) $r['n'], 'last' => (int) $r['last']];
                    if ($r['cr'] !== '') {
                        $creators[(string) $r['cr']] = 0;
                    }
                }
            }
            foreach (array_chunk(array_keys($creators), 1000) as $chunk) {
                $in = implode(',', array_fill(0, count($chunk), '?'));
                $q = $db->prepare("SELECT creator, MAX(create_time) last FROM tiktok_aff_orders WHERE creator IN ($in) GROUP BY creator");
                $q->execute($chunk);
                foreach ($q->fetchAll() as $r) {
                    $creators[(string) $r['creator']] = (int) $r['last'];
                }
            }
        } catch (Throwable) {
            return [];
        }
        $off = array_filter($products, static fn ($p) => (bool) preg_match('/DEACT|DELETE|UNAVAIL|FROZEN|OUT_OF|BANNED/i', (string) ($p['status'] ?? '')));
        $offAll = $products && count($off) === count($products);
        $d = static fn (int $t): string => date('d/m', $t);
        $out = [];
        foreach ($ids as $id) {
            $v = $vid[$id] ?? null;
            if ($offAll) {
                $out[$id] = ['k' => 'sp', 'creator' => $v['cr'] ?? '', 'why' => 'Sản phẩm gắn trong chiến dịch đã ngừng bán / hết hàng trên TikTok Shop.'];
            } elseif ($v && $v['last'] >= $recent) {
                $out[$id] = ['k' => 'quyen', 'creator' => $v['cr'], 'why' => 'Video VẪN đang ra đơn affiliate (' . num($v['n']) . ' đơn, đơn gần nhất ' . $d($v['last']) . ') => video còn công khai. Lý do: chưa có / hết quyền dùng làm quảng cáo (KOC chưa bật hoặc đã tắt ủy quyền QC).'];
            } elseif ($v && $v['cr'] !== '' && ($creators[$v['cr']] ?? 0) >= $recent) {
                $out[$id] = ['k' => 'an', 'creator' => $v['cr'], 'why' => 'KOC @' . $v['cr'] . ' vẫn đang bán cho shop (đơn gần nhất ' . $d($creators[$v['cr']]) . ') nhưng video này ngừng ra đơn từ ' . $d($v['last'])
                    . ' => nhiều khả năng video đã bị ẩn / xoá / để riêng tư hoặc hết hạn ủy quyền.'];
            } elseif ($v && $v['cr'] !== '') {
                $out[$id] = ['k' => 'ngung', 'creator' => $v['cr'], 'why' => 'KOC @' . $v['cr'] . ' đã ngừng bán cho shop (đơn cuối ' . $d($creators[$v['cr']] ?: $v['last']) . ', không có đơn 14 ngày) => hết hợp tác / tài khoản ngừng hoạt động hoặc video đã gỡ.'];
            } else {
                $out[$id] = ['k' => 'none', 'creator' => '', 'why' => 'Video chưa từng ra đơn affiliate nào (từ 14/09) nên không có dữ liệu đối chiếu: thường là video cũ đã ẩn / xoá hoặc chưa từng được ủy quyền.'];
            }
        }
        return $out;
    }

    public const EVIDENCE_LABEL = [
        'quyen' => 'Còn ra đơn, thiếu quyền QC', 'an' => 'Video ngừng ra đơn (ẩn / xoá?)', 'ngung' => 'KOC ngừng bán cho shop',
        'none' => 'Chưa từng ra đơn', 'sp' => 'Sản phẩm ngừng bán',
    ];

    /** Vì sao video ở trạng thái này + nên làm gì (hiện dưới mỗi video và khi bấm lọc theo trạng thái). */
    public const STATUS_INFO = [
        'DELIVERING' => ['TikTok đang chi tiền chạy video này vì tín hiệu tốt (người xem dừng lại, bấm, ra đơn).', 'Giữ nguyên. Video ROI tốt thì đặt thêm video cùng kiểu.'],
        'LEARNING' => ['Video mới được chọn, TikTok đang chi thử để học xem có ra đơn không (thường 2–3 ngày).', 'Chưa đánh giá, chưa loại trong lúc đang học.'],
        'IN_QUEUE' => ['Video đã vào chiến dịch, đang xếp hàng chờ TikTok lấy ra chạy thử.', 'Không cần làm gì. Ngân sách thấp / ROI mục tiêu cao thì chờ lâu hơn.'],
        'NOT_DELIVERING' => ['TikTok đã thử nhưng tín hiệu sớm yếu (3 giây đầu, lượt bấm, ít đơn) nên hiện không chi tiền.', 'Không tốn tiền, không cần loại. Làm video mới có mở đầu mạnh hơn.'],
        'AUTHORIZATION_NEEDED' => ['Video của creator / KOC chưa cấp mã ủy quyền quảng cáo nên TikTok không được dùng để chạy.', 'Nhắn creator gửi mã ủy quyền quảng cáo (hoặc bật ủy quyền khi đăng).'],
        'UNAVAILABLE' => ['Video không dùng được: bị ẩn / xoá / để riêng tư, hết hạn ủy quyền, hoặc sản phẩm gắn trong video hết hàng / ngừng bán.', 'Kiểm tra video còn công khai, sản phẩm còn bán, gia hạn ủy quyền nếu là video KOC.'],
        'REJECTED' => ['Video không qua kiểm duyệt quảng cáo của TikTok (vi phạm chính sách quảng cáo).', 'Xem lý do trong TikTok Ads Manager, sửa hoặc dùng video khác.'],
        'NOT_ACTIVE' => ['Video cũ: 30 ngày liền không ra đơn nên TikTok cho ngừng.', 'Không tốn tiền, không cần loại. Cần đăng thêm video mới.'],
        'EXCLUDED' => ['Video đã bị loại khỏi chiến dịch (từ CRM hoặc TikTok Ads Manager).', 'Bấm "Thêm lại" nếu muốn chạy lại.'],
    ];

    /** true khi đang trả trang cho người xem: không gọi TikTok trực tiếp, xếp hàng lấy nền (xem runQueue). */
    public static bool $background = false;
    private static bool $skipCounts = false;
    /** Có phần chưa từng lấy (trang hiện "đang tải" và tự mở lại). */
    public static bool $pending = false;
    /** @var array<string,array{0:string,1:callable}> */
    private static array $queue = [];

    public static function queued(): bool
    {
        return self::$queue !== [];
    }

    /** Chạy các lần lấy số TikTok đã xếp hàng (sau khi trình duyệt đã nhận trang). Khoá theo từng mục để không lấy trùng. */
    public static function runQueue(int $budget = 150): void
    {
        $until = time() + $budget;
        $q = self::$queue;
        self::$queue = [];
        self::$background = false;
        foreach ($q as $key => [$cid, $fn]) {
            if (time() > $until) {
                break;
            }
            $lock = 'ka_ttc_' . substr(md5($key), 0, 20);
            if ((int) self::db()->query('SELECT GET_LOCK(' . self::db()->quote($lock) . ', 0)')->fetchColumn() !== 1) {
                continue; // tiến trình khác đang lấy đúng mục này
            }
            try {
                self::cached($key, $cid, 0, $fn, true);
            } catch (Throwable $e) {
                error_log('TikTokAds bg: ' . $e->getMessage());
            } finally {
                self::db()->query('SELECT RELEASE_LOCK(' . self::db()->quote($lock) . ')');
            }
        }
    }

    /** Bấm "Lấy số mới nhất": đánh dấu số đã lưu của chiến dịch (khoảng ngày này) là cũ => trang lấy lại nền. */
    public static function expire(string $campaignId, string $from, string $to): void
    {
        $keys = ['p:' . $campaignId . ':' . $from . ':' . $to, 'v:' . $campaignId . ':' . $from . ':' . $to, 'v7:' . $campaignId];
        $in = implode(',', array_fill(0, count($keys), '?'));
        self::db()->prepare("UPDATE tiktok_ads_cache SET fetched_at = 0 WHERE k IN ($in)")->execute($keys);
    }

    /** Dọn số tạm theo khoảng ngày lấy từ TikTok quá 14 ngày (mở lại kỳ đó thì tự tải lại). Không đụng bảng số liệu nào khác. @return int số dòng đã dọn */
    public static function pruneCache(): int
    {
        if (Settings::get('tt_ads_cache_don') === date('Y-m-d')) {
            return 0;
        }
        Settings::set('tt_ads_cache_don', date('Y-m-d'));
        $n = 0;
        foreach (['v:', 'nv:', 'ts:'] as $k) {
            $st = self::db()->prepare("DELETE FROM tiktok_ads_cache WHERE k LIKE ? AND fetched_at < ? LIMIT 5000");
            $st->execute([$k . '%', time() - 14 * 86400]);
            $n += $st->rowCount();
        }
        return $n;
    }

    /** Bộ nhớ tạm: khoảng ngày đã qua hết thì số không đổi nữa (6 giờ), có hôm nay thì 10 phút. */
    private static function ttlFor(string $to): int
    {
        return $to < date('Y-m-d') ? 21600 : 600;
    }

    /** Lấy dữ liệu từ bộ nhớ tạm; quá $ttl giây thì gọi $fn lấy mới (lỗi thì giữ số cũ + báo lỗi). */
    private static function cached(string $key, string $campaignId, int $ttl, callable $fn, bool $force = false): array
    {
        $st = self::db()->prepare('SELECT data, error, fetched_at FROM tiktok_ads_cache WHERE k = ?');
        $st->execute([$key]);
        $row = $st->fetch() ?: null;
        $old = $row ? (json_decode((string) $row['data'], true) ?: null) : null;
        if (!$force && $row && (int) $row['fetched_at'] > time() - $ttl && ($old !== null || $row['error'])) {
            return ['data' => $old ?? [], 'error' => $row['error'], 'at' => (int) $row['fetched_at']];
        }
        if (!$force && self::$background) {
            // Đang mở trang: không bắt người xem chờ TikTok. Trả số đã lưu ngay, lấy số mới chạy nền sau khi trả trang.
            self::$queue[$key] = [$campaignId, $fn];
            self::$pending = self::$pending || $old === null;
            return ['data' => $old ?? [], 'error' => $row['error'] ?? null, 'at' => $row ? (int) $row['fetched_at'] : 0, 'pending' => $old === null, 'stale' => true];
        }
        $save = self::db()->prepare('REPLACE INTO tiktok_ads_cache (k, campaign_id, data, error, fetched_at) VALUES (?, ?, ?, ?, ?)');
        try {
            self::$lastCounts = null;
            self::$skipCounts = false;
            if (str_starts_with($key, 'v')) { // đếm theo trạng thái tốn ~10 lần gọi: tối đa mỗi giờ 1 lần
                $nq = self::db()->prepare('SELECT fetched_at FROM tiktok_ads_cache WHERE k = ?');
                $nq->execute(['n' . $key]);
                self::$skipCounts = (int) $nq->fetchColumn() > time() - 3600;
            }
            $data = $fn();
            $save->execute([$key, $campaignId, json_encode($data, JSON_UNESCAPED_UNICODE), null, time()]);
            if (str_starts_with($key, 'v7:')) { // tóm tắt nhỏ cho bảng danh sách (khỏi đọc cả nghìn video mỗi lần mở)
                $save->execute(['c' . $key, $campaignId, json_encode(self::countVideosList($data)), null, time()]);
            }
            if (str_starts_with($key, 'v') && !self::$skipCounts) { // số video đếm chính xác (khi danh sách bị cắt bớt)
                $save->execute(['n' . $key, $campaignId, json_encode(self::$lastCounts), null, time()]);
            }
            return ['data' => $data, 'error' => null, 'at' => time()];
        } catch (TikTokAdsRateLimit $e) {
            // Gọi quá dày: giữ số cũ, không hiện lỗi, thử lại sau 2 phút
            $save->execute([$key, $campaignId, $old !== null ? json_encode($old, JSON_UNESCAPED_UNICODE) : null, $old !== null ? null : $e->getMessage(), time() - max(0, $ttl - 120)]);
            return ['data' => $old ?? [], 'error' => $old !== null ? null : $e->getMessage(), 'at' => $row ? (int) $row['fetched_at'] : 0];
        } catch (TikTokAdsError $e) {
            // Lỗi: giữ số cũ (nếu có) và thử lại sau 5 phút thay vì gọi TikTok mỗi lần mở trang.
            $save->execute([$key, $campaignId, $old !== null ? json_encode($old, JSON_UNESCAPED_UNICODE) : null, $e->getMessage(), time() - max(0, $ttl - 300)]);
            return ['data' => $old ?? [], 'error' => $e->getMessage(), 'at' => $row ? (int) $row['fetched_at'] : 0];
        }
    }

    private static function storeIdsOf(array $c): array
    {
        $acc = self::account((string) $c['advertiser_id']);
        $ids = array_map('strval', array_keys(json_decode((string) ($acc['stores_json'] ?? ''), true) ?: []));
        if (!$ids && !empty($c['store_id'])) {
            $ids = [(string) $c['store_id']];
        }
        if (!$ids) {
            throw new TikTokAdsError('Tài khoản quảng cáo này chưa gắn shop TikTok chạy GMV Max.');
        }
        return array_slice($ids, 0, 1);
    }

    /** Sản phẩm (SPU) trong chiến dịch: chi phí, doanh thu, đơn, ROI + tên, ảnh, trạng thái theo TikTok. */
    private static function fetchProducts(array $c, string $from, string $to): array
    {
        $adv = (string) $c['advertiser_id'];
        $tok = (string) $c['access_token'];
        $stores = self::storeIdsOf($c);
        $filter = ['campaign_ids' => [(string) $c['campaign_id']]];
        try {
            $rows = self::report($adv, $tok, $stores, ['item_group_id'], $from, $to, ['product_name', 'product_image_url', 'product_status'], $filter);
        } catch (TikTokAdsError) {
            $rows = self::report($adv, $tok, $stores, ['item_group_id'], $from, $to, [], $filter);
        }
        $out = [];
        foreach ($rows as $r) {
            $pid = (string) ($r['dimensions']['item_group_id'] ?? '');
            $m = $r['metrics'] ?? [];
            if ($pid === '') {
                continue;
            }
            $out[] = ['id' => $pid, 'name' => self::clean($m['product_name'] ?? ''), 'image' => self::clean($m['product_image_url'] ?? ''),
                'status' => self::clean($m['product_status'] ?? ''), 'cost' => (float) ($m['cost'] ?? 0), 'rev' => (float) ($m['gross_revenue'] ?? 0),
                'orders' => (int) ($m['orders'] ?? 0)];
        }
        return $out;
    }

    private static function clean(mixed $v): string
    {
        $v = trim((string) $v);
        return in_array($v, ['-', '-1', '0', 'null'], true) ? '' : $v;
    }

    /**
     * Video (bài đăng TikTok) trong chiến dịch: gộp theo item_id, kèm danh sách SPU của video (cần để loại / thêm lại video).
     * TikTok cho xem theo video khi lọc 1 chiến dịch; thử kiểu SPU + video trước, không được thì lọc theo danh sách SPU.
     */
    private static function fetchCreatives(array $c, string $from, string $to, array $spuIds, array $statuses = []): array
    {
        self::$maxPages = 6; // tối đa 6.000 video tốn tiền nhất (lấy nền); tổng thật vẫn đếm riêng
        self::$lastCounts = null;
        try {
            return self::fetchCreativesInner($c, $from, $to, $spuIds, $statuses);
        } finally {
            self::$maxPages = 20;
        }
    }

    private static function fetchCreativesInner(array $c, string $from, string $to, array $spuIds, array $statuses = []): array
    {
        $sf = $statuses ? ['creative_delivery_statuses' => array_values($statuses)] : [];
        $adv = (string) $c['advertiser_id'];
        $tok = (string) $c['access_token'];
        $stores = self::storeIdsOf($c);
        $cid = (string) $c['campaign_id'];
        $rows = null;
        $err = null;
        // Kiểu chính thức của TikTok: theo video, lọc 1 chiến dịch + danh sách SPU (đủ tên video, tài khoản, trạng thái)
        if ($spuIds) {
            try {
                $rows = [];
                $chunks = array_slice(array_chunk(array_values(array_unique($spuIds)), 100), 0, 2);
                $total = 0;
                foreach ($chunks as $chunk) {
                    // Lấy video tốn tiền nhất trước: nếu quá giới hạn dòng thì phần bị cắt là video không tiêu tiền
                    $rows = array_merge($rows, self::report($adv, $tok, $stores, ['item_id'], $from, $to, self::CREATIVE_METRICS,
                        ['campaign_ids' => [$cid], 'item_group_ids' => $chunk] + $sf, ['sort_field' => 'cost', 'sort_type' => 'DESC']));
                    $total += self::$lastTotal;
                }
                // Đếm chính xác theo trạng thái (mỗi lần chỉ hỏi 1 dòng, rất nhẹ)
                if (self::$skipCounts || $sf) {
                    // giữ số đếm theo trạng thái lần trước (chưa quá 1 giờ)
                } elseif (count($chunks) === 1 && $total > count($rows)) {
                    $cnt = static function (array $statuses) use ($adv, $tok, $stores, $from, $to, $cid, $chunks): ?int {
                        try {
                            $r = self::call('GET', '/gmv_max/report/get/', ['advertiser_id' => $adv, 'store_ids' => $stores, 'dimensions' => ['item_id'],
                                'metrics' => ['cost'], 'start_date' => $from, 'end_date' => $to, 'page' => 1, 'page_size' => 1,
                                'filtering' => ['campaign_ids' => [$cid], 'item_group_ids' => $chunks[0], 'creative_delivery_statuses' => $statuses]], $tok);
                            return (int) ($r['page_info']['total_number'] ?? 0);
                        } catch (TikTokAdsError) {
                            return null;
                        }
                    };
                    // Từng trạng thái (cho mục "phân phối kho video"): chạy nền nên hỏi đủ các trạng thái
                    $by = [];
                    foreach (['IN_QUEUE', 'LEARNING', 'DELIVERING', 'NOT_DELIVERING', 'AUTHORIZATION_NEEDED', 'EXCLUDED', 'UNAVAILABLE', 'REJECTED', 'NOT_ACTIVE'] as $stt) {
                        $n = $cnt([$stt]);
                        if ($n !== null) {
                            $by[$stt] = $n;
                        }
                    }
                    $act = isset($by['IN_QUEUE'], $by['LEARNING'], $by['DELIVERING']) ? $by['IN_QUEUE'] + $by['LEARNING'] + $by['DELIVERING'] : $cnt(['IN_QUEUE', 'LEARNING', 'DELIVERING']);
                    self::$lastCounts = ['total' => $total, 'active' => $act, 'excluded' => $by['EXCLUDED'] ?? $cnt(['EXCLUDED']), 'by' => $by];
                } elseif ($total > count($rows)) {
                    self::$lastCounts = ['total' => $total, 'active' => null, 'excluded' => null];
                }
            } catch (TikTokAdsError $e) {
                $rows = null;
                $err = $e;
            }
        }
        // SPU của từng video (cần khi loại / thêm lại video); không có danh sách SPU thì lấy luôn số theo kiểu này
        $map = [];
        try {
            $pairs = self::report($adv, $tok, $stores, ['item_group_id', 'item_id'], $from, $to, $rows === null ? self::CREATIVE_METRICS : [], ['campaign_ids' => [$cid]] + $sf);
            foreach ($pairs as $r) {
                $iid = (string) ($r['dimensions']['item_id'] ?? '');
                $gid = (string) ($r['dimensions']['item_group_id'] ?? '');
                if ($iid !== '' && $gid !== '') {
                    $map[$iid][$gid] = true;
                }
            }
            $rows ??= $pairs;
        } catch (TikTokAdsError $e) {
            $err ??= $e;
        }
        if ($rows === null) {
            throw $err ?? new TikTokAdsError('Không lấy được danh sách video.');
        }
        $v = [];
        foreach ($rows as $r) {
            $d = $r['dimensions'] ?? [];
            $m = $r['metrics'] ?? [];
            $id = (string) ($d['item_id'] ?? $m['item_id'] ?? '');
            if ($id === '' || $id === '-1' || ($m['shop_content_type'] ?? '') === 'PRODUCT_CARD') {
                continue; // thẻ sản phẩm không phải video
            }
            $impr = (int) ($m['product_impressions'] ?? 0);
            $clicks = (int) ($m['product_clicks'] ?? 0);
            $x = &$v[$id];
            $x ??= ['id' => $id, 'title' => '', 'account' => '', 'avatar' => '', 'auth' => '', 'status' => '', 'spu' => [],
                'cost' => 0.0, 'rev' => 0.0, 'orders' => 0, 'impr' => 0, 'clicks' => 0, 'w' => [], 'wsum' => 0];
            $x['title'] = $x['title'] ?: self::clean($m['title'] ?? '');
            $x['account'] = $x['account'] ?: self::clean($m['tt_account_name'] ?? '');
            $x['avatar'] = $x['avatar'] ?: self::clean($m['tt_account_profile_image_url'] ?? '');
            $x['auth'] = $x['auth'] ?: self::clean($m['tt_account_authorization_type'] ?? '');
            $stt = self::clean($m['creative_delivery_status'] ?? '');
            // Video gắn nhiều SPU: ưu tiên trạng thái "đang chạy" nhất
            $rank = static fn (string $s): int => ['DELIVERING' => 9, 'LEARNING' => 8, 'IN_QUEUE' => 7][$s] ?? ($s === '' ? 0 : 1);
            if ($rank($stt) > $rank($x['status'])) {
                $x['status'] = $stt;
            }
            if (!empty($d['item_group_id'])) {
                $x['spu'][(string) $d['item_group_id']] = true;
            }
            $x['cost'] += (float) ($m['cost'] ?? 0);
            $x['rev'] += (float) ($m['gross_revenue'] ?? 0);
            $x['orders'] += (int) ($m['orders'] ?? 0);
            $x['impr'] += $impr;
            $x['clicks'] += $clicks;
            // Tỉ lệ xem video: bình quân theo lượt hiển thị
            $wt = max(1, $impr);
            foreach (['ad_click_rate', 'ad_conversion_rate', 'ad_video_view_rate_2s', 'ad_video_view_rate_6s', 'ad_video_view_rate_p25', 'ad_video_view_rate_p50', 'ad_video_view_rate_p75', 'ad_video_view_rate_p100'] as $k) {
                $x['w'][$k] = ($x['w'][$k] ?? 0) + (float) ($m[$k] ?? 0) * $wt;
            }
            $x['wsum'] += $wt;
            unset($x);
        }
        $out = [];
        foreach ($v as $x) {
            if (isset($map[$x['id']])) {
                $x['spu'] = $map[$x['id']] + $x['spu'];
            }
            foreach ($x['w'] as $k => $sum) {
                $x[$k] = $x['wsum'] > 0 ? $sum / $x['wsum'] : 0.0;
            }
            $x['spu'] = array_keys($x['spu']) ?: array_keys($map[$x['id']] ?? []) ?: array_values($spuIds);
            unset($x['w'], $x['wsum']);
            $out[] = $x;
        }
        usort($out, static fn ($a, $b) => [$b['cost'], $b['rev']] <=> [$a['cost'], $a['rev']]);
        return $out;
    }

    /**
     * Chi phí + doanh thu quảng cáo của từng video trong khoảng ngày, cộng mọi chiến dịch GMV Max sản phẩm có tiêu tiền (đã đổi sang đồng).
     * Dùng cho Phân tích video, chạy nền. Lỗi ở một chiến dịch thì dừng luôn, không trả số thiếu.
     * @return array<string,array{cost:float,rev:float,orders:int,title:string,account:string,campaign:string,camps:array<string,array{st:string,spu:string[]}>}>
     */
    public static function videoCosts(string $from, string $to, string $storeId = ''): array
    {
        $st = self::db()->prepare("SELECT h.campaign_id FROM tiktok_ads_hourly h JOIN tiktok_ads_campaigns c USING (campaign_id)
            WHERE h.stat_hour >= ? AND h.stat_hour < ? AND c.promotion_type <> 'LIVE_GMV_MAX' GROUP BY h.campaign_id HAVING SUM(h.cost) > 0 ORDER BY SUM(h.cost) DESC");
        $st->execute([$from . ' 00:00:00', date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00']);
        $out = [];
        $top = [];
        self::$maxPages = 6;
        try {
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                $c = self::campaign((string) $cid);
                if (!$c) {
                    continue;
                }
                $stores = self::storeIdsOf($c);
                if ($storeId !== '' && !in_array($storeId, $stores, true)) {
                    continue;
                }
                $rate = self::rateFor((string) $c['currency']);
                $spu = array_values(array_unique(array_map('strval', json_decode((string) ($c['item_group_ids'] ?? '[]'), true) ?: [])));
                foreach ($spu ? array_chunk($spu, 100) : [[]] as $chunk) {
                    $rows = self::report((string) $c['advertiser_id'], (string) $c['access_token'], $stores, $chunk ? ['item_id'] : ['item_group_id', 'item_id'], $from, $to,
                        ['title', 'tt_account_name', 'shop_content_type', 'creative_delivery_status'], ['campaign_ids' => [(string) $cid]] + ($chunk ? ['item_group_ids' => $chunk] : []), ['sort_field' => 'cost', 'sort_type' => 'DESC']);
                    foreach ($rows as $r) {
                        $m = $r['metrics'] ?? [];
                        $id = (string) ($r['dimensions']['item_id'] ?? '');
                        $cost = (float) ($m['cost'] ?? 0) * $rate;
                        if ($id === '' || $id === '-1' || ($m['shop_content_type'] ?? '') === 'PRODUCT_CARD' || $cost <= 0) {
                            continue; // video không tiêu tiền thì không có ROAS
                        }
                        $x = &$out[$id];
                        $x ??= ['cost' => 0.0, 'rev' => 0.0, 'orders' => 0, 'title' => self::clean($m['title'] ?? ''), 'account' => self::clean($m['tt_account_name'] ?? ''), 'campaign' => (string) $cid, 'camps' => []];
                        $x['camps'][(string) $cid] ??= ['st' => self::clean($m['creative_delivery_status'] ?? ''), 'spu' => []];
                        $x['cost'] += $cost;
                        $x['rev'] += (float) ($m['gross_revenue'] ?? 0) * $rate;
                        $x['orders'] += (int) ($m['orders'] ?? 0);
                        if ($cost > ($top[$id] ?? 0)) { // chiến dịch chi nhiều nhất cho video này
                            $top[$id] = $cost;
                            $x['campaign'] = (string) $cid;
                        }
                        unset($x);
                    }
                }
                if ($c['operation_status'] !== 'DISABLE') { // sản phẩm gắn với từng video: TikTok bắt buộc khi loại / thêm lại
                    try {
                        self::$maxPages = 20;
                        foreach (self::report((string) $c['advertiser_id'], (string) $c['access_token'], $stores, ['item_group_id', 'item_id'], $from, $to, [], ['campaign_ids' => [(string) $cid]]) as $r) {
                            $id = (string) ($r['dimensions']['item_id'] ?? '');
                            if (isset($out[$id]['camps'][(string) $cid])) {
                                $out[$id]['camps'][(string) $cid]['spu'][] = (string) ($r['dimensions']['item_group_id'] ?? '');
                            }
                        }
                    } catch (TikTokAdsError $e) {
                        error_log('videoCosts spu ' . $cid . ': ' . $e->getMessage()); // chỉ thiếu danh sách sản phẩm, số tiền vẫn đúng
                    } finally {
                        self::$maxPages = 6;
                    }
                }
            }
        } finally {
            self::$maxPages = 20;
        }
        return $out;
    }

    /** Đếm video theo trạng thái. @return array{total:int, active:int, by:array<string,int>} */
    public static function countVideos(array $videos, ?array $exact = null): array
    {
        return self::applyExact(self::countVideosList($videos), $exact);
    }

    private static function applyExact(array $base, ?array $exact): array
    {
        if ($exact && (int) ($exact['total'] ?? 0) > $base['total']) {
            $base['shown'] = $base['total'];
            $base['total'] = (int) $exact['total'];
            if (isset($exact['active'])) {
                $base['active'] = (int) $exact['active'];
            }
            if (isset($exact['excluded'])) {
                $base['by']['EXCLUDED'] = (int) $exact['excluded'];
            }
            if (!empty($exact['by']) && is_array($exact['by'])) {
                $base['by'] = array_map('intval', $exact['by']) + $base['by'];
                $base['exactBy'] = true;
            }
        }
        return $base;
    }

    private static function countVideosList(array $videos): array
    {
        $by = [];
        $active = 0;
        foreach ($videos as $x) {
            $s = (string) ($x['status'] ?? '');
            $by[$s] = ($by[$s] ?? 0) + 1;
            $active += (self::VIDEO_STATUS[$s][2] ?? false) ? 1 : 0;
        }
        return ['total' => count($videos), 'active' => $active, 'by' => $by, 'shown' => count($videos)];
    }

    /** Số video của các chiến dịch có tiêu tiền 7 ngày qua (cho bảng danh sách), làm mới tối đa mỗi giờ. */
    public static function refreshVideoCounts(string $adv, int $max = 4, int $budget = 25): void
    {
        $until = time() + $budget;
        $oldT = self::$timeout;
        self::$timeout = 15;
        try {
            $st = self::db()->prepare('SELECT h.campaign_id FROM tiktok_ads_hourly h WHERE h.advertiser_id = ? AND h.stat_hour >= ? GROUP BY h.campaign_id HAVING SUM(h.cost) > 0 ORDER BY SUM(h.cost) DESC');
            $st->execute([$adv, date('Y-m-d', strtotime('-6 day')) . ' 00:00:00']);
            $n = 0;
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                if ($n >= $max || time() > $until) {
                    break;
                }
                $chk = self::db()->prepare('SELECT fetched_at FROM tiktok_ads_cache WHERE k = ?');
                $chk->execute(['v7:' . $cid]);
                if ((int) $chk->fetchColumn() > time() - 3600) {
                    continue;
                }
                $n++;
                self::videosFor((string) $cid, date('Y-m-d', strtotime('-6 day')), date('Y-m-d'));
            }
        } catch (Throwable) {
            // không làm hỏng đồng bộ chính
        } finally {
            self::$timeout = $oldT;
        }
    }

    /**
     * Làm nóng sẵn trang chi tiết (sản phẩm + video hôm nay) cho các chiến dịch đang tiêu tiền hôm nay,
     * để người xem mở là có số ngay. Chạy trong đồng bộ nền, có giới hạn thời gian.
     */
    public static function prewarm(string $adv, int $budget = 60): int
    {
        $until = time() + $budget;
        $oldT = self::$timeout;
        self::$timeout = 20;
        $n = 0;
        try {
            $today = date('Y-m-d');
            $st = self::db()->prepare('SELECT campaign_id FROM tiktok_ads_hourly WHERE advertiser_id = ? AND stat_hour >= ? GROUP BY campaign_id HAVING SUM(cost) > 0 ORDER BY SUM(cost) DESC LIMIT 15');
            $st->execute([$adv, $today . ' 00:00:00']);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                if (time() > $until) {
                    break;
                }
                try {
                    self::campaignDetail((string) $cid, $today, $today);
                    $n++;
                } catch (Throwable $e) {
                    error_log('TikTokAds prewarm ' . $cid . ': ' . $e->getMessage());
                }
            }
        } finally {
            self::$timeout = $oldT;
        }
        return $n;
    }

    /** Video của chiến dịch trong khoảng ngày (lưu tạm 20 phút). */
    public static function videosFor(string $campaignId, string $from, string $to, bool $force = false): array
    {
        $c = self::campaign($campaignId) ?? throw new TikTokAdsError('Không tìm thấy chiến dịch.');
        $key = ($from === date('Y-m-d', strtotime('-6 day')) && $to === date('Y-m-d')) ? 'v7:' . $campaignId : 'v:' . $campaignId . ':' . $from . ':' . $to;
        $spu = json_decode((string) ($c['item_group_ids'] ?? '[]'), true) ?: [];
        return self::cached($key, $campaignId, self::ttlFor($to), static fn () => self::fetchCreatives($c, $from, $to, array_map('strval', $spu)), $force);
    }

    private static function exactCounts(string $key): ?array
    {
        if ($key === '') {
            return null;
        }
        $st = self::db()->prepare('SELECT data FROM tiktok_ads_cache WHERE k = ?');
        $st->execute(['n' . $key]);
        return json_decode((string) ($st->fetchColumn() ?: ''), true) ?: null;
    }

    /** Số video (7 ngày) đã lưu cho từng chiến dịch. @return array<string,array{total:int,active:int}> */
    public static function videoCounts(): array
    {
        $out = [];
        $exact = [];
        foreach (self::db()->query("SELECT campaign_id, data FROM tiktok_ads_cache WHERE k LIKE 'nv7:%'")->fetchAll() as $r) {
            $exact[(string) $r['campaign_id']] = json_decode((string) $r['data'], true) ?: null;
        }
        $have = [];
        foreach (self::db()->query("SELECT campaign_id, data FROM tiktok_ads_cache WHERE k LIKE 'cv7:%'")->fetchAll() as $r) {
            $b = json_decode((string) $r['data'], true);
            if (is_array($b) && isset($b['total'])) {
                $cid = (string) $r['campaign_id'];
                $have[$cid] = true;
                $out[$cid] = self::applyExact($b, $exact[$cid] ?? null);
            }
        }
        // Lần đầu (chưa có bản tóm tắt): tính từ danh sách video rồi lưu tóm tắt
        $missing = self::db()->query("SELECT k, campaign_id FROM tiktok_ads_cache WHERE k LIKE 'v7:%'")->fetchAll();
        foreach ($missing as $m) {
            $cid = (string) $m['campaign_id'];
            if (isset($have[$cid])) {
                continue;
            }
            $q = self::db()->prepare('SELECT data, fetched_at FROM tiktok_ads_cache WHERE k = ?');
            $q->execute([$m['k']]);
            $row = $q->fetch();
            $v = json_decode((string) ($row['data'] ?? ''), true);
            if (is_array($v)) {
                $b = self::countVideosList($v);
                self::db()->prepare('REPLACE INTO tiktok_ads_cache (k, campaign_id, data, error, fetched_at) VALUES (?, ?, ?, NULL, ?)')
                    ->execute(['c' . $m['k'], $cid, json_encode($b), (int) $row['fetched_at']]);
                $out[$cid] = self::applyExact($b, $exact[$cid] ?? null);
            }
        }
        return $out;
    }

    /** App đã được quyền sửa GMV Max với mã kết nối hiện tại? null = chưa biết. */
    public static function canWrite(string $adv): ?bool
    {
        $v = (string) Settings::get('tt_ads_write_' . $adv, '');
        return $v === '' ? null : $v === '1';
    }

    /**
     * Mọi số liệu cho trang chi tiết chiến dịch trong khoảng ngày [from, to] (tiền đã đổi sang đồng).
     */
    /**
     * Video không hiệu quả: từng ngày trong 7 ngày (chi, doanh thu, đơn) để biết đã kém bao nhiêu ngày, từ ngày nào.
     * Số theo ngày lấy nền 1 lần / 10 phút (báo cáo video × ngày, xếp theo chi phí: video tốn tiền luôn có mặt).
     */
    private static function attachBadDays(array $ins, array $c, float $rate, array $spu): array
    {
        $cid = (string) $c['campaign_id'];
        $from7 = date('Y-m-d', strtotime('-6 day'));
        $today = date('Y-m-d');
        $r = self::cached('bd:' . $cid, $cid, self::ttlFor($today), static function () use ($c, $from7, $today, $spu): array {
            $prev = self::$maxPages;
            self::$maxPages = 3;
            try {
                $f = ['campaign_ids' => [(string) $c['campaign_id']]];
                if ($spu) {
                    $f['item_group_ids'] = array_slice(array_values($spu), 0, 100);
                }
                $rows = self::report((string) $c['advertiser_id'], (string) $c['access_token'], self::storeIdsOf($c), ['item_id', 'stat_time_day'], $from7, $today, [],
                    $f, ['sort_field' => 'cost', 'sort_type' => 'DESC']);
            } finally {
                self::$maxPages = $prev;
            }
            $out = [];
            foreach ($rows as $row) {
                $id = (string) ($row['dimensions']['item_id'] ?? '');
                $d = substr((string) ($row['dimensions']['stat_time_day'] ?? ''), 0, 10);
                $m = $row['metrics'] ?? [];
                if ($id === '' || $id === '-1' || $d === '' || (float) ($m['cost'] ?? 0) <= 0) {
                    continue;
                }
                $o = &$out[$id][$d];
                $o ??= [0.0, 0.0, 0];
                $o[0] += (float) ($m['cost'] ?? 0);
                $o[1] += (float) ($m['gross_revenue'] ?? 0);
                $o[2] += (int) ($m['orders'] ?? 0);
                unset($o);
            }
            return $out;
        });
        $map = $r['data'];
        $ins['daysAt'] = $r['at'];
        if (!$map) {
            return $ins;
        }
        $target = (float) $ins['target'];
        $days = [];
        for ($t = strtotime($from7); $t <= strtotime($today); $t += 86400) {
            $days[] = date('Y-m-d', $t);
        }
        $fill = static function (array $x) use ($map, $days, $rate, $target): array {
            $per = $map[$x['id']] ?? null;
            if (!$per) {
                return $x;
            }
            $line = [];
            $spend = $bad = $streak = 0;
            $since = null;
            foreach ($days as $d) {
                [$cost, $rev, $o] = $per[$d] ?? [0.0, 0.0, 0];
                $cost *= $rate;
                $rev *= $rate;
                $k = $cost <= 0 ? 'none' : (($o === 0 || $rev < $cost * $target) ? 'bad' : 'ok');
                $line[] = ['d' => $d, 'k' => $k, 'cost' => $cost, 'rev' => $rev, 'o' => $o];
                if ($k === 'none') {
                    continue;
                }
                $spend++;
                if ($k === 'bad') {
                    $bad++;
                    $streak++;
                    $since = $streak === 1 ? $d : $since;
                } else {
                    $streak = 0;
                    $since = null;
                }
            }
            $x['days'] = ['line' => $line, 'spend' => $spend, 'bad' => $bad, 'streak' => $streak, 'since' => $since];
            if ($spend > 0) {
                $txt = 'Kém ' . $bad . '/' . $spend . ' ngày chạy';
                if ($streak >= 2 && $since !== null) {
                    $txt .= ', liên tục ' . $streak . ' ngày từ ' . date('d/m', strtotime($since));
                } elseif ($streak === 0 && $bad > 0) {
                    $txt .= ', ngày gần nhất đã đạt';
                }
                $x['why'][] = $txt;
            }
            return $x;
        };
        $ins['badAll'] = array_map($fill, $ins['badAll']);
        $ins['bad'] = array_map($fill, $ins['bad']);
        return $ins;
    }

    /** Đổi tiền sang đồng + tính ROI, chi phí/đơn, CTR cho 1 video. */
    public static function deriveVideo(array $x, float $rate): array
    {
        $x['cost'] *= $rate;
        $x['rev'] *= $rate;
        $x['roi'] = $x['cost'] > 0 ? $x['rev'] / $x['cost'] : null;
        $x['cpo'] = $x['orders'] > 0 ? $x['cost'] / $x['orders'] : null;
        $x['ctr'] = $x['impr'] > 0 ? $x['clicks'] / $x['impr'] * 100 : null;
        return $x;
    }

    /**
     * Toàn bộ video của 1 trạng thái (vd. Không dùng được, Cần ủy quyền): danh sách chính chỉ giữ 6.000 video tốn tiền nhất,
     * video không tiêu tiền phần lớn nằm ngoài. Lấy riêng theo trạng thái (chạy nền, lưu như số khác).
     * @return array{data:array, error:?string, pending:bool}
     */
    public static function videosByStatus(string $campaignId, string $from, string $to, string $status): array
    {
        $c = self::campaign($campaignId);
        if (!$c || !isset(self::VIDEO_STATUS[$status]) || $c['promotion_type'] === 'LIVE_GMV_MAX') {
            return ['data' => [], 'error' => null, 'pending' => false];
        }
        $rate = self::rateFor((string) $c['currency']);
        $spu = array_values(array_unique(array_map('strval', json_decode((string) ($c['item_group_ids'] ?? '[]'), true) ?: [])));
        // Trạng thái là trạng thái hiện tại: xem 1 ngày thì vẫn lấy theo 7 ngày (báo cáo 1 ngày chỉ có video xuất hiện hôm đó)
        $from = min($from, date('Y-m-d', strtotime($to . ' -6 day')));
        $before = self::$pending;
        self::$pending = false;
        $r = self::cached('ts:' . $campaignId . ':' . $status . ':' . $from . ':' . $to, $campaignId, self::ttlFor($to),
            static fn () => self::fetchCreatives($c, $from, $to, $spu, [$status]));
        $pend = self::$pending;
        self::$pending = $before || $pend;
        $rows = array_values(array_filter($r['data'], static fn ($x) => $x['status'] === $status));
        return ['data' => array_map(static fn ($x) => self::deriveVideo($x, $rate), $rows), 'error' => $r['error'], 'pending' => $pend];
    }

    public static function campaignDetail(string $campaignId, string $from, string $to, bool $force = false): array
    {
        $c = self::campaign($campaignId) ?? throw new TikTokAdsError('Không tìm thấy chiến dịch #' . $campaignId . '.');
        $rate = self::rateFor((string) $c['currency']);
        $adv = (string) $c['advertiser_id'];
        $toNext = date('Y-m-d', strtotime($to . ' +1 day'));

        // Theo ngày (hoặc theo giờ nếu xem 1 ngày) từ số liệu đã đồng bộ
        $oneDay = $from === $to;
        $st = self::db()->prepare('SELECT ' . ($oneDay ? 'HOUR(stat_hour)' : 'DATE(stat_hour)') . ' k, SUM(cost) cost, SUM(revenue) rev, SUM(orders) o
            FROM tiktok_ads_hourly WHERE campaign_id = ? AND stat_hour >= ? AND stat_hour < ? GROUP BY k ORDER BY k');
        $st->execute([$campaignId, $from . ' 00:00:00', $toNext . ' 00:00:00']);
        $byKey = [];
        foreach ($st->fetchAll() as $r) {
            $byKey[(string) $r['k']] = $r;
        }
        $series = ['labels' => [], 'cost' => [], 'rev' => [], 'orders' => [], 'roi' => []];
        $keys = [];
        if ($oneDay) {
            $last = $to === date('Y-m-d') ? (int) date('G') : 23;
            for ($h = 0; $h <= $last; $h++) {
                $keys[(string) $h] = sprintf('%02dh', $h);
            }
        } else {
            for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
                $keys[date('Y-m-d', $t)] = date('d/m', $t);
            }
        }
        $tot = ['cost' => 0.0, 'rev' => 0.0, 'orders' => 0];
        foreach ($keys as $k => $label) {
            $r = $byKey[$k] ?? null;
            $cost = $r ? (float) $r['cost'] * $rate : 0.0;
            $rev = $r ? (float) $r['rev'] * $rate : 0.0;
            $o = $r ? (int) $r['o'] : 0;
            $series['labels'][] = $label;
            $series['cost'][] = round($cost);
            $series['rev'][] = round($rev);
            $series['orders'][] = $o;
            $series['roi'][] = $cost > 0 ? round($rev / $cost, 2) : null;
        }
        foreach ($byKey as $r) { // tổng lấy mọi dòng (kể cả giờ TikTok ghi trước giờ máy chủ)
            $tot['cost'] += (float) $r['cost'] * $rate;
            $tot['rev'] += (float) $r['rev'] * $rate;
            $tot['orders'] += (int) $r['o'];
        }

        // Sản phẩm + video: đọc thẳng TikTok (lưu tạm 20 phút)
        $prod = self::cached('p:' . $campaignId . ':' . $from . ':' . $to, $campaignId, self::ttlFor($to), static fn () => self::fetchProducts($c, $from, $to), $force);
        $titles = [];
        $images = [];
        if ($prod['data']) {
            $ids = array_column($prod['data'], 'id');
            $in = implode(',', array_fill(0, count($ids), '?'));
            try {
                $q = self::db()->prepare("SELECT product_id, MAX(title) t, MAX(image_thumb) i FROM tiktok_products WHERE product_id IN ($in) GROUP BY product_id");
                $q->execute($ids);
                foreach ($q->fetchAll() as $p) {
                    $titles[(string) $p['product_id']] = (string) $p['t'];
                    $images[(string) $p['product_id']] = (string) $p['i'];
                }
            } catch (Throwable) {
            }
        }
        $products = [];
        foreach ($prod['data'] as $p) {
            $p['name'] = $p['name'] !== '' ? $p['name'] : ($titles[$p['id']] ?? ('Sản phẩm #' . $p['id']));
            $p['image'] = $p['image'] !== '' ? $p['image'] : (($images[$p['id']] ?? '') !== '' && $images[$p['id']] !== '-' ? $images[$p['id']] : '');
            $p['cost'] *= $rate;
            $p['rev'] *= $rate;
            $p['roi'] = $p['cost'] > 0 ? $p['rev'] / $p['cost'] : null;
            $p['cpo'] = $p['orders'] > 0 ? $p['cost'] / $p['orders'] : null;
            $products[] = $p;
        }
        usort($products, static fn ($a, $b) => [$b['cost'], $b['rev']] <=> [$a['cost'], $a['rev']]);
        $spuIds = array_column($products, 'id');
        $stored = json_decode((string) ($c['item_group_ids'] ?? '[]'), true) ?: [];
        if (!$stored && $spuIds) {
            self::db()->prepare('UPDATE tiktok_ads_campaigns SET item_group_ids = ? WHERE campaign_id = ?')->execute([json_encode($spuIds), $campaignId]);
            $c['item_group_ids'] = json_encode($spuIds);
        }
        $vid = ['data' => [], 'error' => null, 'at' => 0];
        if ($c['promotion_type'] !== 'LIVE_GMV_MAX') {
            $key = ($from === date('Y-m-d', strtotime('-6 day')) && $to === date('Y-m-d')) ? 'v7:' . $campaignId : 'v:' . $campaignId . ':' . $from . ':' . $to;
            $allSpu = array_values(array_unique(array_merge(array_map('strval', $stored), $spuIds)));
            $pKey = 'p:' . $campaignId . ':' . $from . ':' . $to;
            $vid = self::cached($key, $campaignId, self::ttlFor($to), static function () use ($c, $from, $to, $allSpu, $pKey): array {
                if (!$allSpu) { // chạy nền: danh sách SPU vừa lấy xong ở bước sản phẩm
                    $q = self::db()->prepare('SELECT data FROM tiktok_ads_cache WHERE k = ?');
                    $q->execute([$pKey]);
                    $allSpu = array_values(array_filter(array_map('strval', array_column(json_decode((string) $q->fetchColumn(), true) ?: [], 'id'))));
                }
                return self::fetchCreatives($c, $from, $to, $allSpu);
            }, $force);
        }
        $videos = [];
        $vt = ['impr' => 0, 'clicks' => 0, 'orders' => 0];
        foreach ($vid['data'] as $x) {
            $x['cost'] *= $rate;
            $x['rev'] *= $rate;
            $x['roi'] = $x['cost'] > 0 ? $x['rev'] / $x['cost'] : null;
            $x['cpo'] = $x['orders'] > 0 ? $x['cost'] / $x['orders'] : null;
            $x['ctr'] = $x['impr'] > 0 ? $x['clicks'] / $x['impr'] * 100 : null;
            $vt['impr'] += $x['impr'];
            $vt['clicks'] += $x['clicks'];
            $vt['orders'] += $x['orders'];
            $videos[] = $x;
        }

        // Gợi ý tối ưu luôn dựa trên 7 ngày gần nhất ("kéo dài", không phụ thuộc khoảng ngày đang xem)
        $ins = null;
        if ($c['promotion_type'] !== 'LIVE_GMV_MAX') {
            $from7 = date('Y-m-d', strtotime('-6 day'));
            if (($key ?? '') === 'v7:' . $campaignId) {
                $v7 = $videos;
                $ex7 = self::exactCounts($key);
            } else {
                $r7 = self::videosFor($campaignId, $from7, date('Y-m-d'));
                $v7 = array_map(static function (array $x) use ($rate): array {
                    $x['cost'] *= $rate;
                    $x['rev'] *= $rate;
                    $x['roi'] = $x['cost'] > 0 ? $x['rev'] / $x['cost'] : null;
                    $x['cpo'] = $x['orders'] > 0 ? $x['cost'] / $x['orders'] : null;
                    $x['ctr'] = $x['impr'] > 0 ? $x['clicks'] / $x['impr'] * 100 : null;
                    return $x;
                }, $r7['data']);
                $ex7 = self::exactCounts('v7:' . $campaignId);
            }
            $st7 = self::db()->prepare('SELECT SUM(cost) cost, SUM(revenue) rev, SUM(orders) o FROM tiktok_ads_hourly WHERE campaign_id = ? AND stat_hour >= ?');
            $st7->execute([$campaignId, $from7 . ' 00:00:00']);
            $s7 = $st7->fetch() ?: [];
            $stT = self::db()->prepare('SELECT SUM(cost) FROM tiktok_ads_hourly WHERE campaign_id = ? AND stat_hour >= ?');
            $stT->execute([$campaignId, date('Y-m-d') . ' 00:00:00']);
            $ins = self::videoInsights($v7, self::countVideos($v7, $ex7), [
                'roas_bid' => $c['roas_bid'] !== null ? (float) $c['roas_bid'] : null,
                'budget' => $c['budget'] !== null ? (float) $c['budget'] * $rate : null,
                'cost7' => (float) ($s7['cost'] ?? 0) * $rate, 'rev7' => (float) ($s7['rev'] ?? 0) * $rate, 'orders7' => (int) ($s7['o'] ?? 0),
                'costToday' => (float) $stT->fetchColumn() * $rate,
            ]);
            if ($ins['badAll']) {
                $ins = self::attachBadDays($ins, $c, $rate, $allSpu ?? []);
            }
        }

        $hist = self::db()->prepare('SELECT field, old_value, new_value, username, created_at FROM tiktok_ads_edits WHERE campaign_id = ? ORDER BY id DESC LIMIT 50');
        $hist->execute([$campaignId]);

        return [
            'c' => [
                'id' => $campaignId, 'adv' => $adv, 'name' => (string) $c['campaign_name'], 'type' => (string) $c['promotion_type'],
                'status' => (string) $c['operation_status'], 'budget' => $c['budget'] !== null ? (float) $c['budget'] * $rate : null,
                'roas_bid' => $c['roas_bid'] !== null ? (float) $c['roas_bid'] : null, 'currency' => (string) $c['currency'],
                'edits' => self::editsToday($campaignId),
            ],
            'tot' => $tot + ['roi' => $tot['cost'] > 0 ? $tot['rev'] / $tot['cost'] : null, 'cpo' => $tot['orders'] > 0 ? $tot['cost'] / $tot['orders'] : null,
                'impr' => $vt['impr'], 'clicks' => $vt['clicks'], 'ctr' => $vt['impr'] > 0 ? $vt['clicks'] / $vt['impr'] * 100 : null,
                'cvr' => $vt['clicks'] > 0 ? min(100, $vt['orders'] / $vt['clicks'] * 100) : null],
            'series' => $series, 'hourly' => $oneDay,
            'products' => $products, 'productsError' => $prod['error'], 'productsAt' => $prod['at'],
            'videos' => $videos, 'videosError' => $vid['error'], 'videosAt' => $vid['at'], 'vcount' => self::countVideos($videos, self::exactCounts($key ?? '')),
            'history' => $hist->fetchAll(), 'canWrite' => self::canWrite($adv),
            'pending' => self::$pending, 'updating' => self::queued(), 'insights' => $ins,
        ];
    }

    /**
     * Gợi ý tối ưu video từ số thật 7 ngày: video nên tăng cường, video kém hiệu quả (ROI thấp kéo dài,
     * tiêu tiền không ra đơn, hiển thị yếu) và tình trạng phân phối kho video. Tiền đã đổi sang đồng.
     * @param array<int,array> $v @param array $vc số video theo trạng thái @param array $k số chiến dịch 7 ngày
     */
    public static function videoInsights(array $v, array $vc, array $k): array
    {
        $roi7 = $k['cost7'] > 0 ? $k['rev7'] / $k['cost7'] : null;
        $target = $k['roas_bid'] ?: ($roi7 ?: 1.0);
        $cpo7 = $k['orders7'] > 0 ? $k['cost7'] / $k['orders7'] : null;
        // Ngưỡng lấy từ chính số liệu video của chiến dịch (phân vị), không đặt cứng
        $pct = static function (array $xs, float $p): ?float {
            $xs = array_values(array_filter($xs, static fn ($x) => $x !== null));
            if (!$xs) {
                return null;
            }
            sort($xs);
            return (float) $xs[min(count($xs) - 1, (int) floor($p * (count($xs) - 1)))];
        };
        $med = static fn (array $xs): ?float => $pct($xs, 0.5);
        // Chỉ tính phân vị trên video đã chi ít nhất bằng chi phí/đơn trung bình (đủ dữ liệu); video chi vài trăm đồng
        // làm lệch phân bố và có ROI ảo do đơn tự nhiên.
        $floor = max(1000.0, (float) $cpo7);
        $S = array_values(array_filter($v, static fn ($x) => $x['cost'] >= $floor && !in_array($x['status'], ['UNAVAILABLE', 'REJECTED'], true)));
        $costs = array_column($S, 'cost');
        $cP25 = $pct($costs, 0.25) ?? 0.0;
        $cP50 = $pct($costs, 0.5) ?? 0.0;
        $cP75 = $pct($costs, 0.75) ?? 0.0;
        $iP25 = $pct(array_column($S, 'impr'), 0.25) ?? 0.0;
        $big = array_filter($S, static fn ($x) => $x['cost'] >= $cP50);
        $rP25 = $pct(array_map(static fn ($x) => $x['roi'] ?? 0.0, $big), 0.25) ?? 0.0;
        $oP50 = $pct(array_column(array_filter($S, static fn ($x) => $x['orders'] > 0), 'orders'), 0.5) ?? 2.0;
        $sample = array_filter($S, static fn ($x) => $x['impr'] >= $iP25);
        $mCtr = $med(array_column($sample, 'ctr'));
        $mCvr = $med(array_column($sample, 'ad_conversion_rate'));
        $m6s = $med(array_column($sample, 'ad_video_view_rate_6s'));
        $iP50 = $pct(array_column($S, 'impr'), 0.5) ?? 0.0;
        $v2P25 = $pct(array_column(array_filter($S, static fn ($x) => $x['impr'] >= $iP50), 'ad_video_view_rate_2s'), 0.25);
        $mCost = $cP50;
        $th = [
            'goodOrders' => max(2, (int) ceil($oP50)), 'goodCost' => max($cP25, $floor), 'goodImpr' => max($iP25, 100.0),
            'badCost' => max($cP75, $cpo7 ? 2 * $cpo7 : 0.0, 1000.0), 'badRoi' => min($rP25, $target), 'weakImpr' => max($iP25, 100.0), 'weak2s' => $v2P25,
            'ctr' => $mCtr, 'cvr' => $mCvr, 'n' => count($S),
        ];

        $good = $bad = [];
        $nWeak = 0;
        foreach ($v as $x) {
            $active = self::VIDEO_STATUS[$x['status']][2] ?? false;
            if (in_array($x['status'], ['UNAVAILABLE', 'REJECTED'], true)) {
                continue;
            }
            $roi = $x['roi'];
            // Nên tăng cường: có đơn đều, ROI đạt mục tiêu và nội dung giữ chân / chuyển đổi tốt hơn mặt bằng
            // (bỏ video gần như không tốn tiền: đơn tự nhiên làm ROI ảo hàng nghìn lần)
            if ($x['orders'] >= $th['goodOrders'] && $roi !== null && $roi >= $target && $x['cost'] >= $th['goodCost'] && $x['impr'] >= $th['goodImpr']) {
                $why = ['ROI ' . num($roi, 2) . ' ≥ mục tiêu ' . num($target, 2)];
                if ($mCtr !== null && $x['ctr'] !== null && $x['ctr'] >= $mCtr * 1.2) {
                    $why[] = 'CTR ' . num($x['ctr'], 1) . '% cao';
                }
                if ($mCvr !== null && $x['ad_conversion_rate'] !== null && $x['ad_conversion_rate'] >= $mCvr * 1.2) {
                    $why[] = 'chuyển đổi ' . num($x['ad_conversion_rate'], 1) . '% cao';
                }
                if ($m6s !== null && $x['ad_video_view_rate_6s'] !== null && $x['ad_video_view_rate_6s'] >= $m6s * 1.2) {
                    $why[] = 'giữ chân 6s tốt';
                }
                $under = $x['status'] === 'EXCLUDED' || !$active || ($mCost !== null && $x['cost'] < $mCost);
                if ($x['status'] === 'EXCLUDED') {
                    $why[] = 'đang bị loại, nên thêm lại';
                } elseif (!$active) {
                    $why[] = 'TikTok đang không phân phối';
                } elseif ($under) {
                    $why[] = 'mới được chi ít';
                }
                $x['why'] = $why;
                $x['score'] = min(3.0, $roi / $target) * sqrt($x['orders']) * ($under ? 1.3 : 1);
                $good[] = $x;
                continue;
            }
            if ($x['status'] === 'EXCLUDED') {
                continue;
            }
            // Kém hiệu quả: tiêu tiền đáng kể 7 ngày mà ROI dưới nửa mục tiêu / không ra đơn
            // (chi nhiều hơn 75% video của chiến dịch mà ROI thuộc nhóm 25% thấp nhất và dưới mục tiêu, hoặc 0 đơn)
            if ($x['cost'] >= $th['badCost'] && ($x['orders'] === 0 || $roi === null || $roi <= $th['badRoi'])) {
                $x['why'] = [$x['orders'] > 0 ? 'ROI ' . num((float) $roi, 2) . ' thấp suốt 7 ngày (mục tiêu ' . num($target, 2) . ')' : 'Chi ' . num(round($x['cost'])) . 'đ trong 7 ngày, chưa ra đơn'];
                $x['kind'] = 'roi';
                $x['score'] = $x['cost'] - $x['rev'] / $target;
                $bad[] = $x;
                continue;
            }
            // Hiển thị yếu: đang chạy nhưng gần như không ai xem / bấm (móc mở đầu yếu)
            // (đang chạy, có tốn tiền, lượt hiển thị và tỉ lệ xem 2s đều thuộc nhóm 25% thấp nhất, chưa ra đơn)
            if ($active && $x['cost'] > 0 && $x['impr'] >= 50 && $x['impr'] < $th['weakImpr'] && $x['orders'] === 0
                && $th['weak2s'] !== null && $x['ad_video_view_rate_2s'] !== null && $x['ad_video_view_rate_2s'] < $th['weak2s']) {
                $nWeak++;
                $x['why'] = ['Hiển thị yếu: ' . num($x['impr']) . ' lượt / 7 ngày, ' . ($x['ad_video_view_rate_2s'] !== null ? 'xem 2s ' . num($x['ad_video_view_rate_2s'], 1) . '%' : 'CTR thấp')];
                $x['kind'] = 'weak';
                $x['score'] = $x['cost'] / 1000;
                $bad[] = $x;
            }
        }
        usort($good, static fn ($a, $b) => $b['score'] <=> $a['score']);
        usort($bad, static fn ($a, $b) => [$a['kind'] === 'roi' ? 0 : 1, -$a['score']] <=> [$b['kind'] === 'roi' ? 0 : 1, -$b['score']]);
        $badCost = array_sum(array_column(array_filter($bad, static fn ($x) => $x['kind'] === 'roi'), 'cost'));

        // Video nổi bật: số ít video tạo ra phần lớn doanh thu (cộng dồn tới 60% doanh thu video, tối đa 20)
        $byRev = array_values(array_filter($S, static fn ($x) => $x['rev'] > 0));
        usort($byRev, static fn ($a, $b) => $b['rev'] <=> $a['rev']);
        $revAll = array_sum(array_column(array_filter($v, static fn ($x) => $x['rev'] > 0), 'rev'));
        $stars = [];
        $cum = 0.0;
        foreach ($byRev as $x) {
            if (count($stars) >= 20 || ($revAll > 0 && $cum >= $revAll * 0.6)) {
                break;
            }
            $cum += $x['rev'];
            $x['share'] = $revAll > 0 ? $x['rev'] / $revAll * 100 : 0;
            $stars[] = $x;
        }
        $starIds = array_flip(array_column($stars, 'id'));
        $others = array_filter($S, static fn ($x) => !isset($starIds[$x['id']]));
        $cmp = [];
        foreach (['ad_video_view_rate_2s' => 'Xem 2s', 'ad_video_view_rate_6s' => 'Xem 6s', 'ad_video_view_rate_p100' => 'Xem hết', 'ctr' => 'CTR', 'ad_conversion_rate' => 'Chuyển đổi'] as $f => $lb) {
            $cmp[] = [$lb, $med(array_column($stars, $f)), $med(array_column($others, $f))];
        }
        $creators = [];
        foreach ($stars as $x) {
            $a = $x['account'] !== '' ? $x['account'] : '—';
            $creators[$a] = ($creators[$a] ?? ['n' => 0, 'rev' => 0.0]);
            $creators[$a]['n']++;
            $creators[$a]['rev'] += $x['rev'];
        }
        uasort($creators, static fn ($a, $b) => $b['rev'] <=> $a['rev']);
        $top3 = $revAll > 0 ? array_sum(array_column(array_slice($byRev, 0, 3), 'rev')) / $revAll * 100 : 0;
        $starTips = [];
        if ($stars) {
            $starTips[] = num(count($stars)) . ' video tạo ' . num($revAll > 0 ? $cum / $revAll * 100 : 0) . '% doanh thu video 7 ngày; riêng 3 video đầu chiếm ' . num($top3) . '%.'
                . ($top3 >= 50 ? ' Doanh thu đang dồn vào quá ít video: nếu các video này giảm sức, cả chiến dịch giảm theo. Cần thêm video nổi bật mới.' : '');
            $c2 = $cmp[0];
            if ($c2[1] !== null && $c2[2] !== null && $c2[1] > $c2[2]) {
                $starTips[] = 'Video nổi bật giữ người xem 2 giây đầu tốt hơn rõ (' . num($c2[1], 1) . '% so với ' . num($c2[2], 1) . '% ở video khác): làm video mới mở đầu kiểu giống các video này, cho thấy sản phẩm / lợi ích ngay 3 giây đầu (theo TikTok, phần lớn video có CTR cao làm vậy).';
            }
            $multi = array_filter($creators, static fn ($c) => $c['n'] >= 2);
            if ($creators) {
                $names = array_slice(array_keys($creators), 0, 3);
                $starTips[] = 'Creator đang ra video nổi bật: @' . implode(', @', array_map('strval', $names)) . ($multi ? ' (có người ra nhiều video nổi bật)' : '') . '. Đặt thêm video với họ (gửi mẫu, hoa hồng affiliate cao hơn) và bật ủy quyền quảng cáo cho mỗi video mới.';
            }
        }
        $starTips[] = 'TikTok tự đẩy tiền cho video có tín hiệu sớm tốt (CTR, xem hết, ra đơn sớm). Muốn có nhiều video nổi bật: đều đặn thêm video mới có gắn sản phẩm (từ shop, tài khoản liên kết, KOC affiliate có ủy quyền), cho mỗi video mới 2–3 ngày rồi mới đánh giá, không thay đổi ROI / ngân sách liên tục.';

        // Phân phối kho video
        $by = $vc['by'];
        $tips = [];
        if (($by['AUTHORIZATION_NEEDED'] ?? 0) > 0) {
            $tips[] = num($by['AUTHORIZATION_NEEDED']) . ' video cần ủy quyền: nhắn creator / KOC gửi mã ủy quyền quảng cáo (hoặc bật ủy quyền khi đăng) thì TikTok mới được dùng chạy GMV Max.';
        }
        if ($k['roas_bid'] && $roi7 !== null && $k['roas_bid'] > $roi7 * 1.05) {
            $tips[] = 'ROI mục tiêu ' . num($k['roas_bid'], 2) . ' đang cao hơn ROI thực 7 ngày ' . num($roi7, 2) . ': TikTok sẽ siết chi tiêu và thử ít video. Hạ dần mỗi lần ~10% (vẫn trên mức hoà vốn), giữ ít nhất 3 ngày rồi mới đổi tiếp (khuyến nghị của TikTok).';
        }
        if ($k['budget'] && $k['costToday'] > 0 && $k['costToday'] >= $k['budget'] * 0.8) {
            $tips[] = 'Hôm nay đã dùng ' . num($k['costToday'] / $k['budget'] * 100) . '% ngân sách: nên tăng ngân sách để TikTok có tiền thử thêm video (TikTok khuyên giữ mức dùng dưới 80%).';
        }
        if ($badCost > 0) {
            $tips[] = 'Loại ' . num(count(array_filter($bad, static fn ($x) => $x['kind'] === 'roi'))) . ' video ROI thấp kéo dài (đã chi ' . num(round($badCost)) . 'đ / 7 ngày) để dồn tiền cho video tốt và video mới đang chờ thử.';
        }
        if (($by['NOT_ACTIVE'] ?? 0) > 0) {
            $tips[] = num($by['NOT_ACTIVE']) . ' video cũ đã ngừng vì 30 ngày không ra đơn. Chúng không tốn tiền, không cần loại. Muốn nhiều video chạy hơn thì cần video MỚI: đăng thêm video theo mẫu các video "nên tăng cường" (cùng kiểu mở đầu, góc quay), gắn đúng sản phẩm; video mới vào hàng "Chờ thử" và được TikTok thử tự động.';
        }
        if (($by['NOT_DELIVERING'] ?? 0) > 0) {
            $tips[] = num($by['NOT_DELIVERING']) . ' video TikTok đã thử nhưng chưa chọn chạy (thường do 3 giây đầu yếu, ít tương tác). Không tốn tiền.';
        }
        if (($by['UNAVAILABLE'] ?? 0) > 0) {
            $tips[] = num($by['UNAVAILABLE']) . ' video không dùng được (thường do video bị ẩn / xoá, hết quyền dùng hoặc sản phẩm gắn trong video không còn bán). Kiểm tra sản phẩm còn bán và quyền dùng video nếu là video của KOC.';
        }
        $tips[] = 'Giữ chế độ tự chọn video (Auto-select) và bật nguồn video affiliate trong chiến dịch: TikTok tự thử mọi video mới, không giới hạn số lượng.';

        return [
            'goodAll' => $good, 'badAll' => $bad,
            'target' => $target, 'roi7' => $roi7, 'cpo7' => $cpo7, 'good' => array_slice($good, 0, 30), 'goodN' => count($good),
            'bad' => array_slice($bad, 0, 60), 'badN' => count($bad), 'weakN' => $nWeak, 'badCost' => $badCost,
            'by' => $by, 'total' => $vc['total'], 'active' => $vc['active'], 'exactBy' => !empty($vc['exactBy']), 'tips' => $tips,
            'listed' => count($v), 'th' => $th,
            'stars' => $stars, 'starCmp' => $cmp, 'starCreators' => array_slice($creators, 0, 8, true), 'starTips' => $starTips, 'top3' => $top3,
        ];
    }

    /** Chiến dịch tự chọn video (AUTO_SELECTION) hay chọn tay; TikTok chỉ cho loại video ở kiểu tự chọn. */
    public static function videoMode(string $campaignId): string
    {
        try {
            $c = self::campaign($campaignId);
            $i = $c ? self::call('GET', '/campaign/gmv_max/info/', ['advertiser_id' => (string) $c['advertiser_id'], 'campaign_id' => $campaignId], (string) $c['access_token']) : [];
            return (string) ($i['product_video_specific_type'] ?? '') ?: 'không rõ';
        } catch (TikTokAdsError $e) {
            return 'lỗi: ' . mb_substr((string) preg_replace('/\d{6,}/', '#', $e->getMessage()), 0, 120);
        }
    }

    /** Loại video khỏi chiến dịch (REMOVE) hoặc thêm lại (ADD). $items = [item_id => [spu...]]. */
    public static function updateVideos(string $campaignId, string $action, array $items): string
    {
        $c = self::campaign($campaignId) ?? throw new TikTokAdsError('Không tìm thấy chiến dịch.');
        if (!in_array($action, ['REMOVE', 'ADD'], true) || !$items) {
            throw new TikTokAdsError('Chọn video cần loại / thêm lại.');
        }
        $list = [];
        foreach ($items as $id => $spu) {
            $row = ['item_id' => (string) $id];
            if ($c['promotion_type'] !== 'LIVE_GMV_MAX') {
                $row['spu_id_list'] = array_values(array_map('strval', $spu));
            }
            $list[] = $row;
        }
        foreach (array_chunk($list, 400) as $chunk) {
            try {
                self::call('POST', '/campaign/gmv_max/creative/update/', ['advertiser_id' => (string) $c['advertiser_id'], 'campaign_id' => $campaignId,
                    'action' => $action, 'item_list' => $chunk], (string) $c['access_token']);
            } catch (TikTokAdsError $e) {
                $m = $e->getMessage();
                if (!str_contains($m, 'Rule count must be below') && !str_contains($m, 'exceed upper limit')) {
                    throw $e;
                }
                // TikTok giới hạn 2.500 video trong danh sách loại / thêm của 1 chiến dịch: danh sách đã đầy thì API không cho sửa gì nữa
                $ex = (int) ((self::exactCounts('v7:' . $campaignId) ?? [])['by']['EXCLUDED'] ?? 0);
                throw new TikTokAdsError('TikTok không cho sửa danh sách video của chiến dịch này: danh sách loại / thêm video đã chạm giới hạn 2.500 video của TikTok'
                    . ($ex ? ' (đang loại ' . num($ex) . ' video)' : '') . ', kể cả thêm lại video cũ cũng bị từ chối. Cách xử lý: bớt danh sách loại ngay trong TikTok '
                    . '(Seller Center hoặc Ads Manager › GMV Max › chiến dịch › Video đã loại), hoặc tạo chiến dịch GMV Max mới cho sản phẩm này (danh sách loại mới trống). '
                    . '(TikTok báo: ' . $m . ')');
            }
        }
        $ids = array_keys($items);
        $label = count($ids) === 1 ? 'video ' . $ids[0] : count($ids) . ' video';
        $msg = ($action === 'REMOVE' ? 'Đã loại ' : 'Đã thêm lại ') . $label . ($action === 'REMOVE' ? ' khỏi' : ' vào') . ' chiến dịch "' . $c['campaign_name'] . '". TikTok cập nhật trạng thái sau khoảng 20 phút.';
        self::db()->prepare('INSERT INTO tiktok_ads_edits (campaign_id, field, old_value, new_value, username) VALUES (?, ?, ?, ?, ?)')
            ->execute([$campaignId, 'video', $action === 'REMOVE' ? 'Đang dùng' : 'Đã loại', mb_substr(($action === 'REMOVE' ? 'Loại ' : 'Thêm lại ') . $label, 0, 60), Perm::me()['username'] ?? '']);
        Records::log('Sửa video quảng cáo TikTok', 'tiktok_ads', 0, $msg);
        // Đánh dấu trạng thái mới ngay trong bộ nhớ tạm để trang hiện đúng trước khi TikTok cập nhật.
        // Mỗi khoảng ngày đã xem là một dòng vài MB: đọc từng dòng một (đọc hết một lượt từng làm máy chủ hết bộ nhớ, trang trắng lỗi 500).
        // Số quá 6 giờ thì bỏ qua vì mở lại là tự tải mới; riêng bản 7 ngày luôn sửa vì đang dùng để đánh giá video.
        $ks = self::db()->prepare("SELECT k FROM tiktok_ads_cache WHERE campaign_id = ? AND k LIKE 'v%' AND (fetched_at > ? OR k = ?)");
        $ks->execute([$campaignId, time() - 21600, 'v7:' . $campaignId]);
        $get = self::db()->prepare('SELECT data FROM tiktok_ads_cache WHERE k = ?');
        $put = self::db()->prepare('UPDATE tiktok_ads_cache SET data = ? WHERE k = ?');
        foreach ($ks->fetchAll(PDO::FETCH_COLUMN) as $k) {
            $get->execute([$k]);
            $v = json_decode((string) $get->fetchColumn(), true) ?: [];
            $get->closeCursor();
            $hit = false;
            foreach ($v as &$x) {
                if (isset($items[$x['id']])) {
                    $x['status'] = $action === 'REMOVE' ? 'EXCLUDED' : 'IN_QUEUE';
                    $hit = true;
                }
            }
            unset($x);
            if ($hit) {
                $put->execute([json_encode($v, JSON_UNESCAPED_UNICODE), $k]);
            }
            unset($v);
        }
        return $msg;
    }
}

<?php
declare(strict_types=1);

final class TikTokShopError extends RuntimeException
{
}

/**
 * Kết nối trực tiếp TikTok Shop Open API (phiên bản 202309), không qua BigSeller.
 *
 * Cấu hình trong .env trên server (KHÔNG commit):
 *   TIKTOK_APP_KEY, TIKTOK_APP_SECRET  – partner.tiktokshop.com > App & Service > app của mình
 *   TIKTOK_SERVICE_ID                  – số ID hiện ngay dưới tên app (dùng để mở trang cấp quyền)
 *   TIKTOK_AUTH_URL=                   – (tuỳ chọn) dán nguyên "Authorization link" của app nếu TikTok cấp link khác
 *   TIKTOK_NEW_APP_KEY / _APP_SECRET / _SERVICE_ID / _AUTH_URL – app mới đang chờ thay app cũ. Hai app chạy song song:
 *       mỗi shop nhớ app của mình (tiktok_shops.app_key, rỗng = app chính), chỉ đổi khi app mới đủ quyền như app cũ.
 *
 * Luồng: CEO bấm "Kết nối TikTok Shop" -> đăng nhập TikTok Shop Seller Center, đồng ý cấp quyền ->
 * TikTok chuyển về /tiktok-callback.php kèm code + state -> đổi lấy access_token (khoảng 7 ngày)
 * và refresh_token -> hỏi TikTok danh sách shop được cấp quyền (kèm shop_cipher) -> lưu vào bảng tiktok_shops.
 * Token tự làm mới khi sắp hết hạn (mỗi lần đồng bộ hoặc khi chạy cron).
 */
final class TikTokShop
{
    private const API_HOST = 'https://open-api.tiktokglobalshop.com';
    private const AUTH_HOST = 'https://auth.tiktok-shops.com';
    private const AUTHORIZE_URL = 'https://services.tiktokshop.com/open/authorize';
    private const VERSION = '202309';
    /** Lần đồng bộ đầu tiên lấy đơn của bao nhiêu ngày gần nhất. */
    private const FIRST_SYNC_DAYS = 30;

    private static bool $tablesReady = false;
    /** @var array<string,string> access token => app key */
    private static array $tokenApp = [];

    public static function configured(): bool
    {
        return self::appKey() !== '' && self::appSecret() !== '';
    }

    public static function redirectUrl(): string
    {
        return rtrim((string) env('APP_URL', 'https://app.kingalan.com.vn'), '/') . '/tiktok-callback.php';
    }

    private static function appKey(): string
    {
        return trim((string) env('TIKTOK_APP_KEY', ''));
    }

    private static function appSecret(): string
    {
        return trim((string) env('TIKTOK_APP_SECRET', ''));
    }

    private static function apiHost(): string
    {
        return rtrim((string) env('TIKTOK_API_HOST', self::API_HOST), '/');
    }

    private static function authHost(): string
    {
        return rtrim((string) env('TIKTOK_AUTH_HOST', self::AUTH_HOST), '/');
    }

    /** App mới (TIKTOK_NEW_*) chờ thay app chính; '' nếu chưa khai báo hoặc trùng app chính. */
    public static function newAppKey(): string
    {
        $k = trim((string) env('TIKTOK_NEW_APP_KEY', ''));
        return $k !== '' && $k !== self::appKey() && trim((string) env('TIKTOK_NEW_APP_SECRET', '')) !== '' ? $k : '';
    }

    /** @return array{0:string,1:string} [app key, app secret]; $key rỗng = app chính */
    private static function creds(string $key): array
    {
        if ($key === '' || $key === self::appKey()) {
            return [self::appKey(), self::appSecret()];
        }
        if ($key === self::newAppKey()) {
            return [$key, trim((string) env('TIKTOK_NEW_APP_SECRET', ''))];
        }
        throw new TikTokShopError('Shop đang dùng app TikTok ' . $key . ' nhưng file .env không còn khoá của app này.');
    }

    /** App đã cấp access token này (nhớ lúc đọc shop từ CSDL). Token không rõ nguồn = app chính. */
    private static function appOfToken(string $token): string
    {
        return self::$tokenApp[$token] ?? '';
    }

    /** @param array<string,mixed> $row dòng tiktok_shops */
    private static function remember(array $row): array
    {
        self::$tokenApp[(string) $row['access_token']] = (string) ($row['app_key'] ?? '');
        return $row;
    }

    /** Link mở trang TikTok Shop để chủ shop cấp quyền cho CRM. $state chống giả mạo. $new = cấp quyền cho app mới. */
    public static function authUrl(string $state, bool $new = false): string
    {
        if ($new && self::newAppKey() === '') {
            throw new TikTokShopError('Chưa khai báo TIKTOK_NEW_APP_KEY / TIKTOK_NEW_APP_SECRET trong file .env trên server.');
        }
        $pre = $new ? 'TIKTOK_NEW_' : 'TIKTOK_';
        $custom = trim((string) env($pre . 'AUTH_URL', ''));
        if ($custom !== '') {
            return $custom . (str_contains($custom, '?') ? '&' : '?') . 'state=' . rawurlencode($state);
        }
        $serviceId = trim((string) env($pre . 'SERVICE_ID', ''));
        if ($serviceId !== '') {
            return self::AUTHORIZE_URL . '?' . http_build_query(['service_id' => $serviceId, 'state' => $state]);
        }
        return self::authHost() . '/oauth/authorize?' . http_build_query(['app_key' => $new ? self::newAppKey() : self::appKey(), 'state' => $state]);
    }

    /**
     * Chữ ký TikTok Shop: bỏ sign/access_token, xếp tham số theo tên A-Z, nối {tên}{giá trị},
     * đặt path lên đầu, thêm body JSON (nếu có) vào cuối, kẹp app_secret 2 đầu, rồi HMAC-SHA256 bằng app_secret.
     */
    public static function sign(string $path, array $query, string $body = '', ?string $secret = null): string
    {
        unset($query['sign'], $query['access_token']);
        ksort($query, SORT_STRING);
        $s = $path;
        foreach ($query as $k => $v) {
            $s .= $k . $v;
        }
        $s .= $body;
        $secret ??= self::appSecret();
        return hash_hmac('sha256', $secret . $s . $secret, $secret);
    }

    // ------------------------------------------------------------------ DB

    public static function db(): PDO
    {
        $pdo = Users::pdo();
        if (!$pdo) {
            throw new TikTokShopError('Chưa kết nối được cơ sở dữ liệu: ' . (Users::lastError() ?? ''));
        }
        if (!self::$tablesReady) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_shops (
                shop_id VARCHAR(40) PRIMARY KEY,
                shop_cipher VARCHAR(255) NOT NULL DEFAULT \'\',
                shop_code VARCHAR(60) NOT NULL DEFAULT \'\',
                shop_name VARCHAR(190) NOT NULL DEFAULT \'\',
                region VARCHAR(8) NOT NULL DEFAULT \'\',
                open_id VARCHAR(120) NOT NULL DEFAULT \'\',
                seller_name VARCHAR(190) NOT NULL DEFAULT \'\',
                access_token VARCHAR(512) NOT NULL,
                refresh_token VARCHAR(512) NOT NULL,
                token_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
                refresh_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
                orders_synced_to INT UNSIGNED NOT NULL DEFAULT 0,
                products_synced_at INT UNSIGNED NOT NULL DEFAULT 0,
                last_error TEXT NULL,
                connected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_open (open_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_orders (
                shop_id VARCHAR(40) NOT NULL,
                order_id VARCHAR(40) NOT NULL,
                order_status VARCHAR(40) NOT NULL DEFAULT \'\',
                total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
                currency VARCHAR(8) NOT NULL DEFAULT \'VND\',
                buyer_name VARCHAR(190) NOT NULL DEFAULT \'\',
                buyer_phone VARCHAR(40) NOT NULL DEFAULT \'\',
                shipping_provider VARCHAR(120) NOT NULL DEFAULT \'\',
                item_count INT UNSIGNED NOT NULL DEFAULT 0,
                items_json MEDIUMTEXT NULL,
                create_time INT UNSIGNED NOT NULL DEFAULT 0,
                update_time INT UNSIGNED NOT NULL DEFAULT 0,
                paid_time INT UNSIGNED NOT NULL DEFAULT 0,
                synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, order_id),
                KEY idx_create (create_time),
                KEY idx_status (order_status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            // Mỗi dòng là 1 SKU (phân loại) để theo dõi tồn kho chính xác.
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_products (
                shop_id VARCHAR(40) NOT NULL,
                sku_id VARCHAR(40) NOT NULL,
                product_id VARCHAR(40) NOT NULL DEFAULT \'\',
                title VARCHAR(255) NOT NULL DEFAULT \'\',
                seller_sku VARCHAR(120) NOT NULL DEFAULT \'\',
                product_status VARCHAR(40) NOT NULL DEFAULT \'\',
                price DECIMAL(15,2) NULL,
                currency VARCHAR(8) NOT NULL DEFAULT \'VND\',
                stock INT NULL,
                update_time INT UNSIGNED NOT NULL DEFAULT 0,
                synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, sku_id),
                KEY idx_product (product_id),
                KEY idx_stock (stock)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            // Tiền về ví từng đơn (TikTok Shop Finance API): đã quyết toán = số thật, chưa quyết toán = TikTok ước tính.
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_settlements (
                shop_id VARCHAR(40) NOT NULL,
                order_id VARCHAR(40) NOT NULL,
                status VARCHAR(12) NOT NULL DEFAULT \'UNSETTLED\',
                revenue DECIMAL(15,2) NOT NULL DEFAULT 0,
                fee_tax DECIMAL(15,2) NOT NULL DEFAULT 0,
                affiliate DECIMAL(15,2) NOT NULL DEFAULT 0,
                shipping DECIMAL(15,2) NOT NULL DEFAULT 0,
                settlement DECIMAL(15,2) NOT NULL DEFAULT 0,
                currency VARCHAR(8) NOT NULL DEFAULT \'VND\',
                order_create_time INT UNSIGNED NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, order_id),
                KEY idx_ct (order_create_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_finance_state (
                shop_id VARCHAR(40) PRIMARY KEY,
                state_json TEXT NULL,
                since_ts INT UNSIGNED NOT NULL DEFAULT 0,
                synced_at INT UNSIGNED NOT NULL DEFAULT 0,
                last_error TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $has = $pdo->query("SHOW COLUMNS FROM tiktok_products LIKE 'variant'")->fetch();
            if (!$has) {
                $pdo->exec("ALTER TABLE tiktok_products ADD COLUMN variant VARCHAR(255) NOT NULL DEFAULT ''"); // tên phân loại (vd Combo 4 gói)
            }
            if (!$pdo->query("SHOW COLUMNS FROM tiktok_products LIKE 'image_url'")->fetch()) {
                $pdo->exec("ALTER TABLE tiktok_products ADD COLUMN image_url VARCHAR(1000) NOT NULL DEFAULT ''"); // ảnh gốc của SKU (ảnh phân loại, không có thì ảnh chính)
            }
            if (!$pdo->query("SHOW COLUMNS FROM tiktok_products LIKE 'image_thumb'")->fetch()) {
                $pdo->exec("ALTER TABLE tiktok_products ADD COLUMN image_thumb VARCHAR(1000) NOT NULL DEFAULT ''"); // ảnh nhỏ TikTok cho danh sách
            }
            if (!$pdo->query("SHOW COLUMNS FROM tiktok_orders LIKE 'gmv'")->fetch()) {
                // GMV như Seller Center = giá gốc sản phẩm - giảm giá của shop (chưa trừ giảm giá sàn, không gồm phí ship)
                $pdo->exec('ALTER TABLE tiktok_orders ADD COLUMN gmv DECIMAL(15,2) NULL, ADD COLUMN platform_discount DECIMAL(15,2) NULL');
            }
            Metrics::addValueColumn($pdo, 'tiktok_orders');
            Records::addIndex('tiktok_orders', 'idx_tien', 'create_time, order_status, total_amount'); // tỉ lệ tiền về ví 30 ngày
            if (!$pdo->query("SHOW COLUMNS FROM tiktok_settlements LIKE 'refund'")->fetch()) {
                // Tiền hàng hoàn của đơn đã quyết toán (NULL = chưa biết); đơn cũ được đọc lại trong syncFinance
                $pdo->exec('ALTER TABLE tiktok_settlements ADD COLUMN refund DECIMAL(15,2) NULL');
            }
            if (!$pdo->query("SHOW COLUMNS FROM tiktok_shops LIKE 'app_key'")->fetch()) {
                // app đã cấp token (rỗng = app chính trong .env) và kết nối cũ để quay lại được sau khi đổi app
                $pdo->exec("ALTER TABLE tiktok_shops ADD COLUMN app_key VARCHAR(60) NOT NULL DEFAULT '', ADD COLUMN prev_json TEXT NULL");
            }
            self::$tablesReady = true;
        }
        return $pdo;
    }

    /** @return list<array<string,mixed>> */
    public static function shops(): array
    {
        return array_map(self::remember(...), self::db()->query('SELECT * FROM tiktok_shops ORDER BY connected_at')->fetchAll());
    }

    public static function shop(string $shopId): ?array
    {
        $st = self::db()->prepare('SELECT * FROM tiktok_shops WHERE shop_id = ?');
        $st->execute([$shopId]);
        $row = $st->fetch();
        return $row ? self::remember($row) : null;
    }

    public static function disconnect(string $shopId): void
    {
        self::db()->prepare('DELETE FROM tiktok_shops WHERE shop_id = ?')->execute([$shopId]);
    }

    private static function setError(string $shopId, ?string $msg): void
    {
        self::db()->prepare('UPDATE tiktok_shops SET last_error = ? WHERE shop_id = ?')->execute([$msg, $shopId]);
    }

    // ------------------------------------------------------------------ HTTP

    /**
     * Gọi Open API. $shop = dòng trong tiktok_shops (API của shop) hoặc chỉ token (API cấp người bán).
     * @return array<string,mixed> phần "data" của kết quả
     */
    private static function call(string $method, string $path, array $query, string $token, ?string $cipher = null, ?array $body = null): array
    {
        [$query['app_key'], $secret] = self::creds(self::appOfToken($token));
        $query['timestamp'] = (string) time();
        if ($cipher !== null && $cipher !== '') {
            $query['shop_cipher'] = $cipher;
        }
        $json = $body === null ? '' : ($body === [] ? '{}' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $query = array_map('strval', $query);
        $query['sign'] = self::sign($path, $query, $method === 'GET' ? '' : $json, $secret);
        $url = self::apiHost() . $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        $raw = self::http($method, $url, $method === 'GET' ? null : $json, ['x-tts-access-token: ' . $token]);
        return self::unwrap($raw);
    }

    /** Gọi API của 1 shop (dùng cho module khác như Affiliate). */
    public static function shopCall(array $shop, string $method, string $path, array $query = [], ?array $body = null): array
    {
        // TikTok giới hạn tốc độ chung cho cả app (lỗi 36009002): giãn các lệnh gọi affiliate tối thiểu 0,4 giây
        static $last = 0.0;
        $wait = 0.4 - (microtime(true) - $last);
        if ($wait > 0) {
            usleep((int) ($wait * 1e6));
        }
        $last = microtime(true);
        return self::call($method, $path, $query, (string) $shop['access_token'], (string) $shop['shop_cipher'], $body);
    }

    /** Gọi máy chủ cấp token (auth.tiktok-shops.com). */
    private static function authCall(string $path, array $query, string $app = ''): array
    {
        [$key, $secret] = self::creds($app);
        $query += ['app_key' => $key, 'app_secret' => $secret];
        return self::unwrap(self::http('GET', self::authHost() . $path . '?' . http_build_query($query), null, []));
    }

    private static function unwrap(string $raw): array
    {
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new TikTokShopError('TikTok trả về dữ liệu không đọc được: ' . mb_substr(strip_tags($raw), 0, 160));
        }
        if ((int) ($data['code'] ?? -1) !== 0) {
            throw new TikTokShopError(self::explain((string) ($data['code'] ?? '?'), (string) ($data['message'] ?? '')));
        }
        return is_array($data['data'] ?? null) ? $data['data'] : [];
    }

    private static function http(string $method, string $url, ?string $json, array $headers): string
    {
        $headers[] = 'Content-Type: application/json';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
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
                throw new TikTokShopError('Không kết nối được tới TikTok Shop: ' . $err);
            }
            return (string) $raw;
        }
        $ctx = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers) . "\r\n",
            'content' => $json ?? '',
            'timeout' => 30,
            'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            throw new TikTokShopError('Không kết nối được tới TikTok Shop (PHP chưa bật curl).');
        }
        return $raw;
    }

    /** Dịch các lỗi hay gặp sang tiếng Việt dễ hiểu. */
    private static function explain(string $code, string $message): string
    {
        $m = strtolower($message);
        $hint = match (true) {
            str_contains($m, 'scope') || str_contains($m, 'access denied') || str_contains($m, 'permission') || str_contains($m, 'not authorized') || str_contains($m, 'unauthorized') => 'App chưa được cấp quyền API này: vào partner.tiktokshop.com > App & Service > app CRM > Manage API, tích quyền Order Information / Product Basic / Finance Information rồi bấm "Kết nối thêm shop" để shop cấp quyền lại.',
            str_contains($m, 'sign') => 'Sai TIKTOK_APP_KEY / TIKTOK_APP_SECRET trong .env (App secret mới đổi cần chờ khoảng 10 phút).',
            str_contains($m, 'app_key') || str_contains($m, 'app key') || str_contains($m, 'app_secret') => 'App key / App secret trong .env không đúng.',
            str_contains($m, 'auth_code') || str_contains($m, 'auth code') || str_contains($m, 'authorization code') => 'Mã cấp quyền đã hết hạn hoặc đã dùng, bấm "Kết nối TikTok Shop" lại.',
            str_contains($m, 'refresh') => 'Kết nối đã hết hạn, bấm "Kết nối TikTok Shop" lại.',
            str_contains($m, 'access token') || str_contains($m, 'access_token') || str_contains($m, 'expired') => 'Token hết hạn, bấm "Kết nối TikTok Shop" lại.',
            str_contains($m, 'cipher') => 'Mã shop (shop_cipher) không hợp lệ, bấm "Kết nối TikTok Shop" lại.',
            str_contains($m, 'too many') || str_contains($m, 'rate') => 'Gọi quá nhanh, chờ 1 phút rồi bấm lại.',
            default => '',
        };
        return trim("TikTok Shop báo lỗi {$code}: {$message}" . ($hint ? " — {$hint}" : ''));
    }

    // ------------------------------------------------------------------ Token

    /**
     * Xử lý TikTok chuyển về sau khi chủ shop cấp quyền.
     * @return list<string> tên các shop đã lưu
     */
    public static function handleCallback(string $code): array
    {
        $tok = self::authCall('/api/v2/token/get', ['auth_code' => $code, 'grant_type' => 'authorized_code']);
        [$access, $refresh, $exp, $rexp] = self::tokenParts($tok);

        $res = self::call('GET', '/authorization/' . self::VERSION . '/shops', [], $access);
        $shops = $res['shops'] ?? [];
        if (!$shops) {
            throw new TikTokShopError('Tài khoản TikTok này chưa có shop nào cấp quyền cho app.');
        }
        $st = self::db()->prepare('INSERT INTO tiktok_shops
                (shop_id, shop_cipher, shop_code, shop_name, region, open_id, seller_name, access_token, refresh_token, token_expires_at, refresh_expires_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE shop_cipher = VALUES(shop_cipher), shop_code = VALUES(shop_code), shop_name = VALUES(shop_name),
                    region = VALUES(region), open_id = VALUES(open_id), seller_name = VALUES(seller_name),
                    access_token = VALUES(access_token), refresh_token = VALUES(refresh_token),
                    token_expires_at = VALUES(token_expires_at), refresh_expires_at = VALUES(refresh_expires_at), last_error = NULL,
                    app_key = \'\', prev_json = NULL');
        $names = [];
        foreach ($shops as $s) {
            $id = (string) ($s['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $st->execute([
                $id, (string) ($s['cipher'] ?? ''), (string) ($s['code'] ?? ''), mb_substr((string) ($s['name'] ?? ''), 0, 190),
                (string) ($s['region'] ?? ''), (string) ($tok['open_id'] ?? ''), mb_substr((string) ($tok['seller_name'] ?? ''), 0, 190),
                $access, $refresh, $exp, $rexp,
            ]);
            $names[] = (string) ($s['name'] ?? $id);
            MarketProducts::rememberScopes($id, $tok['granted_scopes'] ?? null);
        }
        return $names;
    }

    // ------------------------------------------------------------------ Đổi sang app mới

    /** Mọi shop đã chạy app mới: "Kết nối thêm shop" (cấp quyền lại) cũng phải đi qua app mới. */
    public static function onNewApp(): bool
    {
        $app = self::newAppKey();
        $shops = $app === '' ? [] : self::shops();
        return $shops && !array_filter($shops, static fn ($s) => (string) $s['app_key'] !== $app);
    }

    /** Các cột kết nối đổi theo app (dữ liệu đơn, sản phẩm, mốc đồng bộ giữ nguyên). */
    private const LINK_COLS = ['app_key', 'shop_cipher', 'open_id', 'seller_name', 'access_token', 'refresh_token', 'token_expires_at', 'refresh_expires_at'];

    /**
     * Chủ shop vừa cấp quyền cho app mới: so quyền với app cũ rồi mới đổi. App mới thiếu quyền thì shop vẫn chạy app cũ.
     * @param bool $force vẫn đổi dù thiếu quyền
     * @return array{shops:list<string>,missing:list<string>} missing khác rỗng và shops rỗng = chưa đổi
     */
    public static function switchApp(string $code, bool $force = false): array
    {
        $app = self::newAppKey();
        if ($app === '') {
            throw new TikTokShopError('Chưa khai báo TIKTOK_NEW_APP_KEY / TIKTOK_NEW_APP_SECRET trong file .env trên server.');
        }
        $tok = self::authCall('/api/v2/token/get', ['auth_code' => $code, 'grant_type' => 'authorized_code'], $app);
        [$access, $refresh, $exp, $rexp] = self::tokenParts($tok);
        self::$tokenApp[$access] = $app;
        $moves = [];
        foreach (self::call('GET', '/authorization/' . self::VERSION . '/shops', [], $access)['shops'] ?? [] as $s) {
            $old = self::shop((string) ($s['id'] ?? ''));
            if ($old) {
                $moves[] = [$old, $s];
            }
        }
        if (!$moves) {
            throw new TikTokShopError('Tài khoản vừa cấp quyền không phải chủ của shop đang kết nối trong CRM. Shop vẫn dùng app cũ.');
        }
        $granted = array_map('strval', (array) ($tok['granted_scopes'] ?? []));
        $missing = [];
        foreach ($moves as [$old]) {
            if (!$force && (string) $old['app_key'] !== $app) {
                $missing = array_merge($missing, array_diff(self::currentScopes($old), $granted));
            }
        }
        $missing = array_values(array_unique($missing));
        if ($missing) {
            return ['shops' => [], 'missing' => $missing];
        }
        $names = [];
        foreach ($moves as [$old, $s]) {
            $id = (string) $old['shop_id'];
            // currentScopes() có thể vừa làm mới token cũ: đọc lại để bản lưu dùng được khi quay lại
            $old = self::shop($id);
            $prev = (string) $old['app_key'] === $app ? $old['prev_json'] : json_encode(array_intersect_key($old, array_flip(self::LINK_COLS)), JSON_UNESCAPED_UNICODE);
            self::relink($id, [$app, (string) ($s['cipher'] ?? ''), (string) ($tok['open_id'] ?? ''), mb_substr((string) ($tok['seller_name'] ?? ''), 0, 190), $access, $refresh, $exp, $rexp], $prev);
            MarketProducts::rememberScopes($id, $granted);
            $names[] = (string) $old['shop_name'] ?: $id;
        }
        return ['shops' => $names, 'missing' => []];
    }

    /** Quay lại app cũ bằng kết nối đã lưu lúc đổi. */
    public static function revertApp(string $shopId): void
    {
        $shop = self::shop($shopId) ?? throw new TikTokShopError('Không tìm thấy shop ' . $shopId);
        $prev = json_decode((string) $shop['prev_json'], true);
        if (!is_array($prev) || array_diff(self::LINK_COLS, array_keys($prev))) {
            throw new TikTokShopError('Không còn kết nối app cũ để quay lại.');
        }
        self::creds((string) $prev['app_key']); // app cũ phải còn khoá trong .env
        self::relink($shopId, array_map(static fn ($c) => $prev[$c], self::LINK_COLS), null);
        self::freshShop($shopId, true);
    }

    /** @param list<mixed> $link giá trị theo thứ tự LINK_COLS */
    private static function relink(string $shopId, array $link, ?string $prev): void
    {
        self::db()->prepare('UPDATE tiktok_shops SET ' . implode(' = ?, ', self::LINK_COLS) . ' = ?, prev_json = ?, last_error = NULL WHERE shop_id = ?')
            ->execute([...$link, $prev, $shopId]);
        // creator_open_id có thể khác nhau giữa các app: xoá để CRM tra lại khi cần nhắn / mời
        try {
            self::db()->exec("UPDATE tiktok_aff_creators SET open_id = ''");
        } catch (PDOException) { // chưa dùng phần Affiliate nên chưa có bảng
        }
    }

    /** Quyền TikTok đang cấp cho kết nối hiện tại; kết nối cũ đã hỏng thì không còn gì để so. @return list<string> */
    private static function currentScopes(array $shop): array
    {
        try {
            $tok = self::authCall('/api/v2/token/refresh', ['refresh_token' => $shop['refresh_token'], 'grant_type' => 'refresh_token'], (string) $shop['app_key']);
        } catch (TikTokShopError $e) {
            if ((int) $shop['token_expires_at'] > time()) { // token cũ còn sống mà không hỏi được: đừng đổi mù
                throw new TikTokShopError('Chưa so được quyền với app cũ nên shop vẫn dùng app cũ. ' . $e->getMessage());
            }
            return [];
        }
        [$access, $refresh, $exp, $rexp] = self::tokenParts($tok);
        self::db()->prepare('UPDATE tiktok_shops SET access_token = ?, refresh_token = ?, token_expires_at = ?, refresh_expires_at = ? WHERE shop_id = ?')
            ->execute([$access, $refresh, $exp, $rexp, $shop['shop_id']]);
        return array_map('strval', (array) ($tok['granted_scopes'] ?? []));
    }

    /** @return array{0:string,1:string,2:int,3:int} */
    private static function tokenParts(array $tok): array
    {
        $access = (string) ($tok['access_token'] ?? '');
        $refresh = (string) ($tok['refresh_token'] ?? '');
        if ($access === '' || $refresh === '') {
            throw new TikTokShopError('TikTok không trả về token.');
        }
        // TikTok trả thời điểm hết hạn dạng Unix timestamp (có app trả mili-giây, hoặc số rất lớn = gần như vĩnh viễn);
        // phòng khi là số giây thì cộng thêm thời gian hiện tại. Giới hạn tối đa 10 năm cho vừa cột INT UNSIGNED.
        $abs = static function (mixed $v, int $fallback): int {
            $v = (int) $v;
            if ($v <= 0) {
                return time() + $fallback;
            }
            if ($v < 1_000_000_000) {
                $v += time();
            } elseif ($v > 100_000_000_000) {
                $v = intdiv($v, 1000);
            }
            return min($v, time() + 10 * 365 * 86400);
        };
        return [$access, $refresh, $abs($tok['access_token_expire_in'] ?? 0, 6 * 86400), $abs($tok['refresh_token_expire_in'] ?? 0, 30 * 86400)];
    }

    /** Trả về dòng shop có access_token còn hạn (tự làm mới nếu còn dưới 1 ngày). */
    public static function freshShop(string $shopId, bool $force = false): array
    {
        $shop = self::shop($shopId) ?? throw new TikTokShopError('Không tìm thấy shop ' . $shopId);
        if (!$force && (int) $shop['token_expires_at'] > time() + 86400) {
            return $shop;
        }
        try {
            $tok = self::authCall('/api/v2/token/refresh', ['refresh_token' => $shop['refresh_token'], 'grant_type' => 'refresh_token'], (string) $shop['app_key']);
        } catch (TikTokShopError $e) {
            self::setError($shopId, 'Không làm mới được token, cần bấm "Kết nối TikTok Shop" lại. ' . $e->getMessage());
            throw $e;
        }
        [$access, $refresh, $exp, $rexp] = self::tokenParts($tok);
        MarketProducts::rememberScopes($shopId, $tok['granted_scopes'] ?? null);
        // 1 token dùng chung cho mọi shop của cùng tài khoản người bán.
        $where = $shop['open_id'] !== '' ? 'open_id = ?' : 'shop_id = ?';
        self::db()->prepare("UPDATE tiktok_shops SET access_token = ?, refresh_token = ?, token_expires_at = ?, refresh_expires_at = ? WHERE app_key = ? AND {$where}")
            ->execute([$access, $refresh, $exp, $rexp, (string) $shop['app_key'], $shop['open_id'] !== '' ? $shop['open_id'] : $shopId]);
        return self::shop($shopId);
    }

    // ------------------------------------------------------------------ Đồng bộ

    /**
     * Đồng bộ đơn hàng + sản phẩm/tồn kho của 1 shop. Dừng an toàn khi gần hết $budget giây;
     * lần sau chạy tiếp từ chỗ dừng.
     * @return array{orders:int, products:int, done:bool}
     */
    public static function sync(string $shopId, int $budget = 100): array
    {
        $deadline = time() + $budget;
        $t0 = time();
        $trace = [];
        // Mỗi phần chỉ được một phần thời gian (phần còn dở chạy tiếp lần sau), để Affiliate / tin nhắn creator lượt nào cũng được cập nhật
        $share = static fn (float $part) => min($deadline, time() + max(15, (int) (($deadline - time()) * $part)));
        $shop = self::freshShop($shopId);
        try {
            [$orders, $done] = self::syncOrders($shop, $share(0.45));
            $trace['orders'] = time() - $t0;
            $products = 0;
            if ((int) $shop['products_synced_at'] > time() - 1800) {
                // Sản phẩm vừa cập nhật trong 30 phút: bỏ qua để dồn thời gian cho đơn và tiền về ví.
            } elseif (time() < $deadline - 10) {
                [$products, $pDone] = self::syncProducts($shop, $share(0.4));
                $done = $done && $pDone;
            } else {
                $done = false;
            }
            self::setError($shopId, null);
        } catch (TikTokShopError $e) {
            self::setError($shopId, $e->getMessage());
            throw $e;
        }
        // Ảnh sản phẩm: lấy chi tiết những sản phẩm chưa có ảnh (mỗi lần tối đa vài chục), lỗi không làm hỏng đồng bộ
        if (time() < $deadline - 15) {
            try {
                self::syncImages($shop, min($deadline - 10, $share(0.2)));
            } catch (Throwable $e) {
                error_log('TikTok images: ' . $e->getMessage());
            }
        }
        if (time() < $deadline - 12) {
            try {
                $trace['gmv_backfill'] = self::backfillGmv($shop, min($deadline - 8, $share(0.25)));
            } catch (Throwable $e) {
                error_log('TikTok gmv backfill: ' . $e->getMessage());
            }
        }
        // Tiền về ví (Finance API): lỗi (VD chưa có quyền Finance) không làm hỏng đồng bộ đơn, chỉ ghi lại để trang báo.
        $fin = 0;
        if ($done && time() < $deadline - 8) {
            try {
                $tf = time();
                [$fin, $fDone] = self::syncFinance($shop, $share(0.4));
                $trace['finance'] = time() - $tf;
                $done = $fDone;
            } catch (TikTokShopError $e) {
                self::finFail($shopId, $e->getMessage());
                $trace['finance_error'] = mb_substr($e->getMessage(), 0, 200);
            }
        }
        // Affiliate (creator KOL/KOC, đơn affiliate, mẫu thử): lỗi (VD chưa có quyền Affiliate) ghi riêng, không làm hỏng phần khác.
        $aff = 0;
        $trace['before_aff'] = time() - $t0;
        if (time() < $deadline - 10) {
            $ta = time();
            try {
                $a = TikTokAffiliate::sync($shop, $deadline);
                $aff = $a['orders'];
                $trace['aff'] = array_diff_key($a, ['done' => 1]);
            } catch (Throwable $e) {
                error_log('TikTok affiliate: ' . $e->getMessage());
                $trace['aff_error'] = mb_substr($e->getMessage(), 0, 200);
            }
            $trace['aff_s'] = time() - $ta;
        } else {
            $trace['aff'] = 'bỏ qua: hết thời gian';
        }
        try { // xem ở ?p=tiktok-check: mỗi phần chạy bao lâu
            Settings::set('tt_sync_trace', json_encode(['at' => date('H:i:s d/m'), 'budget' => $budget] + $trace, JSON_UNESCAPED_UNICODE));
        } catch (Throwable) {
        }
        return ['orders' => $orders, 'products' => $products, 'finance' => $fin, 'affiliate' => $aff, 'done' => $done];
    }

    /** Chẩn đoán (chỉ quản trị): làm mới token để xem quyền TikTok đang cấp, gọi thử từng API tài chính. Không lộ token. */
    /** Đối chiếu với Seller Center: số theo ngày trong DB + dữ liệu gốc 2 đơn (?p=tiktok-doi-chieu). */
    public static function reconcile(string $shopId, int $days = 8): array
    {
        $db = self::db();
        $out = ['tz' => date_default_timezone_get(), 'days' => []];
        $st = $db->prepare('SELECT order_status, total_amount, items_json, paid_time, gmv, platform_discount FROM tiktok_orders WHERE shop_id = ? AND create_time >= ? AND create_time < ?');
        for ($i = 0; $i < $days; $i++) {
            $d0 = strtotime('today') - $i * 86400;
            $st->execute([$shopId, $d0, $d0 + 86400]);
            $r = ['all' => 0, 'paid' => 0, 'not_cancel' => 0, 'cancel' => 0, 'unpaid' => 0, 'paid_amount' => 0, 'paid_items' => 0, 'nc_amount' => 0, 'qty_paid' => 0, 'zero' => 0, 'gmv_null' => 0, 'gmv_all' => 0, 'gmv_nc' => 0, 'gmv_no_unpaid' => 0, 'plat_disc' => 0, 'n_gmv_pos' => 0, 'n_no_unpaid_pos' => 0];
            foreach ($st->fetchAll() as $o) {
                $r['all']++;
                $items = 0;
                $qty = 0;
                foreach (json_decode((string) $o['items_json'], true) ?: [] as $it) {
                    $items += (float) ($it['price'] ?? 0) * (int) ($it['qty'] ?? 1);
                    $qty += (int) ($it['qty'] ?? 1);
                }
                $g = $o['gmv'] === null ? null : (float) $o['gmv'];
                (float) $o['total_amount'] == 0.0 ? $r['zero']++ : null;
                if ($g === null) {
                    $r['gmv_null']++;
                } else {
                    $r['gmv_all'] += $g;
                    $r['plat_disc'] += (float) $o['platform_discount'];
                    $g > 0 ? $r['n_gmv_pos']++ : null;
                    if ($o['order_status'] !== 'UNPAID') {
                        $r['gmv_no_unpaid'] += $g;
                        $g > 0 ? $r['n_no_unpaid_pos']++ : null;
                    }
                    if (!in_array($o['order_status'], ['CANCELLED', 'UNPAID'], true)) {
                        $r['gmv_nc'] += $g;
                    }
                }
                $o['order_status'] === 'CANCELLED' ? $r['cancel']++ : null;
                $o['order_status'] === 'UNPAID' ? $r['unpaid']++ : null;
                if ((int) $o['paid_time'] > 0) {
                    $r['paid']++;
                    $r['paid_amount'] += (float) $o['total_amount'];
                    $r['paid_items'] += $items;
                    $r['qty_paid'] += $qty;
                }
                if (!in_array($o['order_status'], ['CANCELLED', 'UNPAID'], true)) {
                    $r['not_cancel']++;
                    $r['nc_amount'] += (float) $o['total_amount'];
                }
            }
            $out['days'][date('Y-m-d', $d0)] = $r;
        }
        $shop = self::shop($shopId);
        $ids = $db->query('SELECT order_id FROM tiktok_orders WHERE shop_id = ' . $db->quote($shopId) . " AND total_amount > 0 ORDER BY create_time DESC LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
        try {
            $d = self::call('GET', '/order/' . self::VERSION . '/orders', ['ids' => implode(',', $ids)], (string) $shop['access_token'], (string) $shop['shop_cipher']);
            foreach ($d['orders'] ?? [] as $o) {
                $li = array_map(static fn ($l) => array_intersect_key($l, array_flip(['sku_name', 'seller_sku', 'original_price', 'sale_price', 'seller_discount', 'platform_discount', 'display_status'])), $o['line_items'] ?? []);
                $out['sample'][] = ['id' => $o['id'] ?? '', 'status' => $o['status'] ?? '', 'payment' => $o['payment'] ?? null, 'line_items' => $li];
            }
        } catch (Throwable $e) {
            $out['sample_error'] = $e->getMessage();
        }
        return $out;
    }

    public static function diagnose(string $shopId): array
    {
        $shop = self::shop($shopId) ?? throw new TikTokShopError('Không có shop ' . $shopId);
        $out = ['shop' => $shop['shop_name'], 'token_updated' => $shop['updated_at'], 'token_expires' => date('Y-m-d H:i', (int) $shop['token_expires_at'])];
        try {
            $tok = self::authCall('/api/v2/token/refresh', ['refresh_token' => $shop['refresh_token'], 'grant_type' => 'refresh_token'], (string) $shop['app_key']);
            $out['granted_scopes'] = $tok['granted_scopes'] ?? null;
            MarketProducts::rememberScopes($shopId, $out['granted_scopes']);
            [$access, $refresh, $exp, $rexp] = self::tokenParts($tok);
            self::db()->prepare('UPDATE tiktok_shops SET access_token = ?, refresh_token = ?, token_expires_at = ?, refresh_expires_at = ? WHERE shop_id = ?')
                ->execute([$access, $refresh, $exp, $rexp, $shopId]);
            $shop = self::shop($shopId);
        } catch (Throwable $e) {
            $out['refresh_error'] = $e->getMessage();
        }
        $tk = (string) $shop['access_token'];
        $c = (string) $shop['shop_cipher'];
        $now = time();
        $oid = (string) (self::db()->query("SELECT order_id FROM tiktok_orders WHERE shop_id = " . self::db()->quote($shopId) . " AND order_status = 'COMPLETED' ORDER BY create_time DESC LIMIT 1")->fetchColumn() ?: '');
        $tries = [
            'statements' => ['/finance/202309/statements', ['sort_field' => 'statement_time', 'page_size' => 5, 'statement_time_ge' => $now - 30 * 86400, 'statement_time_lt' => $now]],
            'unsettled' => ['/finance/202507/orders/unsettled', ['sort_field' => 'order_create_time', 'page_size' => 5, 'search_time_ge' => $now - 30 * 86400, 'search_time_lt' => $now]],
            'order_tx_202501' => ['/finance/202501/orders/' . $oid . '/statement_transactions', []],
            'order_tx_202309' => ['/finance/202309/orders/' . $oid . '/statement_transactions', []],
            'payments' => ['/finance/202309/payments', ['sort_field' => 'create_time', 'page_size' => 5, 'create_time_ge' => $now - 30 * 86400, 'create_time_lt' => $now]],
        ];
        $out['wallet'] = self::diagnoseWallet($tk, $c);
        // Affiliate: xem nguyên dạng TikTok trả về (hội thoại, tin nhắn) để đọc đúng tên trường
        try {
            $conv = (string) (self::db()->query('SELECT id FROM tiktok_aff_convs ORDER BY last_time DESC LIMIT 1')->fetchColumn() ?: '');
        } catch (Throwable) {
            $conv = '';
        }
        $tries['aff_convs'] = ['/affiliate_seller/202412/conversations', ['page_size' => 2, 'only_need_conversation_id' => 'false']];
        if ($conv !== '') {
            $tries['aff_msgs'] = ['/affiliate_seller/202412/conversation/' . rawurlencode($conv) . '/messages', ['page_size' => 3]];
        }
        foreach ($tries as $k => [$path, $q]) {
            try {
                $d = self::call('GET', $path, $q, $tk, $c);
                $out[$k] = ['ok' => true, 'data' => mb_substr(json_encode($d, JSON_UNESCAPED_UNICODE), 0, 1500)];
            } catch (Throwable $e) {
                $out[$k] = ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 300)];
            }
        }
        try {
            $out['aff_creators'] = self::db()->query("SELECT COUNT(*) total, SUM(avatar_url <> '') has_url, SUM(avatar_file LIKE 'creators/%') has_file, SUM(avatar_file = '!') failed, SUM(market_at > 0) looked_up FROM tiktok_aff_creators")->fetch();
            $u = (string) (self::db()->query("SELECT avatar_url FROM tiktok_aff_creators WHERE avatar_url <> '' ORDER BY updated_at DESC LIMIT 1")->fetchColumn() ?: '');
            if ($u !== '') { // thử tải 1 ảnh để biết vì sao chưa có ảnh
                $ch = curl_init($u);
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 15, CURLOPT_USERAGENT => 'KingAlanCRM/1.0']);
                $data = off_session(static fn () => curl_exec($ch));
                $out['aff_avatar_try'] = ['http' => curl_getinfo($ch, CURLINFO_HTTP_CODE), 'type' => curl_getinfo($ch, CURLINFO_CONTENT_TYPE),
                    'bytes' => is_string($data) ? strlen($data) : 0, 'error' => curl_error($ch), 'dir_ok' => Records::ensureDir(Records::uploadDir() . '/creators')];
                curl_close($ch);
            }
                    } catch (Throwable) {
        }
        try {
            $sb = self::call('POST', '/affiliate_seller/202508/sample_applications/search', ['page_size' => 1], $tk, $c, []);
            $out['aff_sample'] = ['ok' => true, 'data' => mb_substr(json_encode($sb, JSON_UNESCAPED_UNICODE), 0, 1500)];
        } catch (Throwable $e) {
            $out['aff_sample'] = ['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 300)];
        }
        try { // sản phẩm mở affiliate: trang 1 và trang 2
            $pg = self::call('POST', '/affiliate_seller/202412/open_collaborations/search', ['page_size' => 3], $tk, $c, []);
            $out['aff_products'] = ['total' => $pg['total_count'] ?? null, 'first' => mb_substr(json_encode($pg['open_collaborations'] ?? [], JSON_UNESCAPED_UNICODE), 0, 1500)];
        } catch (Throwable $e) {
            $out['aff_products']['error'] = mb_substr($e->getMessage(), 0, 300);
        }
        try {
            $out['aff_state_errors'] = self::db()->query('SELECT errors_json FROM tiktok_aff_state')->fetchAll(PDO::FETCH_COLUMN);
            $out['sync_trace'] = json_decode((string) Settings::get('tt_sync_trace'), true);
        } catch (Throwable) {
        }
        return $out;
    }

    /** Sổ ví (Withdrawals API) + đơn chưa quyết toán: cộng theo loại / trạng thái để đối chiếu với trang Số tiền rút của Seller Center. */
    private static function diagnoseWallet(string $tk, string $c): array
    {
        $out = [];
        foreach (['WITHDRAW', 'SETTLE', 'TRANSFER', 'REVERSE'] as $type) {
            try {
                $sum = [];
                $token = '';
                $first = $last = null;
                for ($i = 0; $i < 60; $i++) {
                    $d = self::call('GET', '/finance/202309/withdrawals', ['types' => $type, 'page_size' => 100] + ($token !== '' ? ['page_token' => $token] : []), $tk, $c);
                    foreach ($d['withdrawals'] ?? [] as $w) {
                        $k = (string) ($w['status'] ?? '');
                        $sum[$k] = [($sum[$k][0] ?? 0) + 1, ($sum[$k][1] ?? 0) + (float) ($w['amount'] ?? 0)];
                        $first ??= $w;
                        $last = $w;
                    }
                    $token = (string) ($d['next_page_token'] ?? '');
                    if ($token === '' || !($d['withdrawals'] ?? [])) {
                        break;
                    }
                }
                $out[$type] = ['total' => $d['total_count'] ?? null, 'sum' => $sum, 'first' => $first, 'last' => $last];
            } catch (Throwable $e) {
                $out[$type] = ['error' => mb_substr($e->getMessage(), 0, 300)];
            }
        }
        // Toàn bộ kỳ quyết toán (gồm khoản trừ GMV Pay) và lệnh rút từ ngày mở shop: tổng thu - tổng rút có bằng số dư ví không?
        foreach (['all_statements' => ['/finance/202309/statements', 'statements', 'statement_time'], 'all_payments' => ['/finance/202309/payments', 'payments', 'create_time']] as $k => [$path, $list, $by]) {
            try {
                $sum = $recent = [];
                $token = '';
                $last = null;
                for ($i = 0; $i < 60; $i++) {
                    $d = self::call('GET', $path, ['sort_field' => $by, 'sort_order' => 'DESC', 'page_size' => 100] + ($token !== '' ? ['page_token' => $token] : []), $tk, $c);
                    foreach ($d[$list] ?? [] as $w) {
                        $amt = (float) ($w['settlement_amount']['value'] ?? $w['settlement_amount'] ?? 0);
                        $g = ($w['payment_status'] ?? $w['status'] ?? '') . ((float) ($w['revenue_amount'] ?? 1) == 0.0 && $amt < 0 ? ' trừ' : '');
                        $sum[$g] = [($sum[$g][0] ?? 0) + 1, ($sum[$g][1] ?? 0) + $amt];
                        if (count($recent) < 20) {
                            $recent[] = date('d/m H:i', (int) ($w[$by] ?? 0)) . ' ' . $amt;
                        }
                        $last = $w;
                    }
                    $token = (string) ($d['next_page_token'] ?? '');
                    if ($token === '' || !($d[$list] ?? [])) {
                        break;
                    }
                }
                $out[$k] = ['pages' => $i + 1, 'sum' => $sum, 'recent' => implode(' | ', $recent), 'last' => $last];
            } catch (Throwable $e) {
                $out[$k] = ['error' => mb_substr($e->getMessage(), 0, 300)];
            }
        }
        try {
            $d = self::call('GET', '/finance/202309/withdrawals', ['types' => 'SETTLE', 'page_size' => 30], $tk, $c);
            $out['settle_recent'] = implode(' | ', array_map(static fn ($w) => date('d/m H:i', (int) $w['create_time']) . ' ' . $w['amount'], $d['withdrawals'] ?? []));
        } catch (Throwable $e) {
            $out['settle_recent'] = mb_substr($e->getMessage(), 0, 300);
        }
        try {
            $d = self::call('GET', '/finance/202507/orders/unsettled', ['sort_field' => 'order_create_time', 'page_size' => 100], $tk, $c);
            $strip = static fn (array $t): array => array_diff_key($t, ['fee_tax_breakdown' => 1, 'revenue_breakdown' => 1, 'shipping_cost_breakdown' => 1, 'supplementary_component' => 1]);
            $kinds = [];
            foreach ($d['transactions'] ?? [] as $t) {
                $kinds[($t['type'] ?? '') . '|' . ($t['status'] ?? '') . '|' . json_encode($t['unsettled_reason'] ?? null) . '|' . (empty($t['order_delivery_time']) ? 'chưa giao' : 'đã giao')] = $strip($t);
            }
            $out['unsettled'] = array_diff_key($d, ['transactions' => 1, 'next_page_token' => 1]) + ['kinds' => $kinds];
        } catch (Throwable $e) {
            $out['unsettled'] = ['error' => mb_substr($e->getMessage(), 0, 300)];
        }
        try {
            $d = self::call('GET', '/finance/202309/statements', ['sort_field' => 'statement_time', 'sort_order' => 'DESC', 'page_size' => 6], $tk, $c);
            $out['statements'] = $d;
            $sid = (string) ($d['statements'][1]['id'] ?? '');
            $d = self::call('GET', '/finance/202501/statements/' . $sid . '/statement_transactions', ['sort_field' => 'order_create_time', 'page_size' => 2], $tk, $c);
            $out['statement_tx'] = ['of' => $sid] + $d;
        } catch (Throwable $e) {
            $out['statements_error'] = mb_substr($e->getMessage(), 0, 300);
        }
        return $out;
    }

    // ------------------------------------------------------------------ Tài chính (tiền về ví)

    /** @return array{state_json:?string,since_ts:int,synced_at:int,last_error:?string} */
    public static function finance(string $shopId): array
    {
        $st = self::db()->prepare('SELECT * FROM tiktok_finance_state WHERE shop_id = ?');
        $st->execute([$shopId]);
        $r = $st->fetch() ?: [];
        return ['state_json' => $r['state_json'] ?? null, 'since_ts' => (int) ($r['since_ts'] ?? 0),
            'synced_at' => (int) ($r['synced_at'] ?? 0), 'last_error' => $r['last_error'] ?? null];
    }

    private static function finState(string $shopId, array $set): void
    {
        $cur = self::finance($shopId);
        $row = array_merge($cur, $set);
        self::db()->prepare('REPLACE INTO tiktok_finance_state (shop_id, state_json, since_ts, synced_at, last_error) VALUES (?, ?, ?, ?, ?)')
            ->execute([$shopId, $row['state_json'], $row['since_ts'], $row['synced_at'], $row['last_error']]);
    }

    /**
     * Lỗi giữa chừng: giữ chỗ đang tải để lượt sau chạy tiếp (tải lại 95 ngày cần nhiều lượt, TikTok thỉnh thoảng báo lỗi).
     * Lỗi liền 3 lượt: đọc lại từ đầu danh sách đang đọc (mã trang có thể đã hết hạn). Liền 6 lượt: làm lại cả vòng.
     */
    public static function finFail(string $shopId, string $error): void
    {
        $state = json_decode((string) self::finance($shopId)['state_json'], true);
        if (is_array($state)) {
            $state['err'] = (int) ($state['err'] ?? 0) + 1;
            if ($state['err'] === 3) {
                $state['token'] = '';
                $state['stmts'] = $state['phase'] === 'statements' ? [] : $state['stmts'];
            }
        }
        self::finState($shopId, ['last_error' => $error, 'state_json' => is_array($state) && $state['err'] < 6 ? json_encode($state) : null]);
    }

    /**
     * Lấy tiền về ví từng đơn: (1) đơn chưa quyết toán (TikTok ước tính), (2) các kỳ quyết toán (số thật).
     * Chạy tiếp được nếu bị ngắt giữa chừng (lưu trạng thái sau mỗi trang).
     * @return array{0:int,1:bool}
     */
    public static function syncFinance(array $shop, int $deadline): array
    {
        $shopId = (string) $shop['shop_id'];
        $tok = (string) $shop['access_token'];
        $cipher = (string) $shop['shop_cipher'];
        if (!Settings::get('tt_fin_rollup_' . $shopId)) {
            // 1 lần: tính lại đơn cũ từ mọi giao dịch đã lưu (trước đây đơn có 2 giao dịch chỉ giữ giao dịch sau), khỏi đọc lại từng kỳ
            self::rollup($shopId);
            self::finState($shopId, ['state_json' => null, 'since_ts' => time() - 5 * 86400]);
            Settings::set('tt_fin_rollup_' . $shopId, (string) time());
        }
        $fs = self::finance($shopId);
        $now = time();
        $state = json_decode((string) $fs['state_json'], true) ?: ['phase' => 'unsettled', 'token' => '', 'stmts' => [], 'start' => $now];
        $since = $fs['since_ts'] > 0 ? $fs['since_ts'] : $now - 35 * 86400;
        $n = 0;
        $save = function () use (&$state, $shopId): void {
            unset($state['err']);
            self::finState($shopId, ['state_json' => json_encode($state), 'last_error' => null]); // gọi được API => xoá lỗi cũ
        };
        while (true) {
            if (time() > $deadline - 5) {
                $save();
                return [$n, false];
            }
            if ($state['phase'] === 'unsettled') {
                $q = ['sort_field' => 'order_create_time', 'sort_order' => 'DESC', 'page_size' => 100, 'search_time_lt' => (int) $state['start']]; // mọi đơn chưa trả tiền, kể cả đơn cũ đang khiếu nại
                if ($state['token'] !== '') {
                    $q['page_token'] = $state['token'];
                }
                $res = self::call('GET', '/finance/202507/orders/unsettled', $q, $tok, $cipher);
                $n += self::saveSettlements($shopId, $res['transactions'] ?? [], false);
                MarketWallet::saveLines($shopId, $res['transactions'] ?? [], '', (int) $state['start']);
                $state['token'] = (string) ($res['next_page_token'] ?? '');
                if ($state['token'] === '' || !($res['transactions'] ?? [])) {
                    MarketWallet::closeUnsettled('tiktok', $shopId, (int) $state['start'], is_numeric($res['sum_est_settlement_amount'] ?? null) ? (float) $res['sum_est_settlement_amount'] : null, isset($res['total_count']) ? (int) $res['total_count'] : null);
                    $state = ['phase' => 'statements', 'token' => '', 'stmts' => [], 'start' => $state['start']];
                }
            } elseif ($state['phase'] === 'statements') {
                $q = ['sort_field' => 'statement_time', 'sort_order' => 'ASC', 'page_size' => 100, 'statement_time_ge' => $since, 'statement_time_lt' => (int) $state['start']];
                if ($state['token'] !== '') {
                    $q['page_token'] = $state['token'];
                }
                $res = self::call('GET', '/finance/202309/statements', $q, $tok, $cipher);
                MarketWallet::saveStatements($shopId, $res['statements'] ?? []);
                foreach ($res['statements'] ?? [] as $s) {
                    if (!empty($s['id'])) {
                        $state['stmts'][] = (string) $s['id'];
                    }
                }
                $state['token'] = (string) ($res['next_page_token'] ?? '');
                if ($state['token'] === '' || !($res['statements'] ?? [])) {
                    $state['phase'] = 'stmt_tx';
                    $state['token'] = '';
                }
            } elseif ($state['phase'] === 'stmt_tx' && $state['stmts']) {
                $sid = $state['stmts'][0];
                $q = ['sort_field' => 'order_create_time', 'sort_order' => 'ASC', 'page_size' => 100];
                if ($state['token'] !== '') {
                    $q['page_token'] = $state['token'];
                }
                $res = self::call('GET', '/finance/202501/statements/' . rawurlencode($sid) . '/statement_transactions', $q, $tok, $cipher);
                $n += self::saveSettlements($shopId, $res['transactions'] ?? [], true);
                MarketWallet::saveLines($shopId, $res['transactions'] ?? [], (string) $sid, (int) $state['start']);
                self::rollup($shopId, array_column($res['transactions'] ?? [], 'order_id'));
                $state['token'] = (string) ($res['next_page_token'] ?? '');
                if ($state['token'] === '' || !($res['transactions'] ?? [])) {
                    MarketWallet::closeStatement($shopId, (string) $sid, (int) $state['start']);
                    array_shift($state['stmts']);
                    $state['token'] = '';
                }
            } else {
                // Xong 1 vòng: lần sau chỉ lấy các kỳ quyết toán từ 3 ngày trước mốc này.
                self::finState($shopId, ['state_json' => null, 'since_ts' => (int) $state['start'] - 3 * 86400, 'synced_at' => time(), 'last_error' => null]);
                return [$n, true];
            }
            $save();
        }
    }

    /** Tiền hàng hoàn trong 1 giao dịch quyết toán = giá gốc hàng hoàn - phần giảm giá của shop; null nếu TikTok không trả chi tiết. */
    public static function refundOf(array $t): ?float
    {
        $b = $t['revenue_breakdown'] ?? [];
        if (isset($b['refund_subtotal_before_discount_amount'])) {
            return max(0.0, abs((float) $b['refund_subtotal_before_discount_amount']) - abs((float) ($b['seller_discount_refund_amount'] ?? 0)));
        }
        $c = $t['supplementary_component']['customer_refund_amount'] ?? null;
        return $c === null ? null : abs((float) $c);
    }

    /**
     * Số đã quyết toán của đơn = cộng mọi giao dịch của đơn trong các kỳ quyết toán. Đơn trả tiền xong khách mới hoàn có 2 giao dịch
     * (+ tiền đơn, rồi − tiền hoàn): chỉ lấy 1 giao dịch là sai tiền về ví. Tiền hoàn = phần doanh thu bị trừ lại.
     * @param ?list<string> $ids null = mọi đơn đã lưu giao dịch
     */
    public static function rollup(string $shopId, ?array $ids = null): void
    {
        MarketWallet::db();
        $ids = $ids === null ? null : array_values(array_unique(array_filter(array_map('strval', $ids))));
        foreach ($ids === null ? [null] : array_chunk($ids, 200) as $chunk) {
            $in = $chunk === null ? '' : ' AND order_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')';
            self::db()->prepare("UPDATE tiktok_settlements s JOIN (
                    SELECT order_id, SUM(revenue) rev, SUM(fee) fee, SUM(affiliate) aff, SUM(shipping) ship, SUM(settlement) total,
                        GREATEST(SUM(COALESCE(refund, 0)), SUM(GREATEST(-revenue, 0))) refund
                    FROM mkt_fin_lines WHERE platform = 'tiktok' AND shop_id = ? AND state = 'S' AND type = 'ORDER' AND order_id <> ''$in GROUP BY order_id
                ) l ON l.order_id = s.order_id
                SET s.status = 'SETTLED', s.revenue = l.rev, s.fee_tax = -l.fee, s.affiliate = -l.aff, s.shipping = -l.ship, s.settlement = l.total, s.refund = l.refund
                WHERE s.shop_id = ?")->execute([$shopId, ...($chunk ?? []), $shopId]);
        }
    }

    /** Lưu giao dịch tài chính theo đơn. Số đã quyết toán không bị số ước tính ghi đè. */
    private static function saveSettlements(string $shopId, array $rows, bool $settled): int
    {
        $sql = 'INSERT INTO tiktok_settlements (shop_id, order_id, status, revenue, fee_tax, affiliate, shipping, settlement, currency, order_create_time, refund)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE ';
        $cols = ['status', 'revenue', 'fee_tax', 'affiliate', 'shipping', 'settlement', 'currency', 'order_create_time', 'refund'];
        $sql .= implode(', ', array_map(static fn ($c) => $settled ? "$c = VALUES($c)" : "$c = IF(status = 'SETTLED', $c, VALUES($c))", $cols));
        $st = self::db()->prepare($sql);
        $num = static fn ($v): float => (float) (is_numeric($v) ? $v : 0);
        $n = 0;
        foreach ($rows as $t) {
            $oid = (string) ($t['order_id'] ?? '');
            if ($oid === '' || (($t['type'] ?? 'ORDER') !== 'ORDER')) {
                continue; // điều chỉnh (phạt, bồi hoàn...) không gắn vào doanh thu đơn
            }
            $p = $settled ? '' : 'est_';
            $fees = $t['fee_tax_breakdown']['fee'] ?? [];
            $aff = 0.0;
            foreach (['affiliate_commission_amount', 'affiliate_partner_commission_amount', 'affiliate_ads_commission_amount'] as $k) {
                $aff += abs($num($fees[$k] ?? 0));
            }
            $st->execute([$shopId, $oid, $settled ? 'SETTLED' : 'UNSETTLED',
                $num($t[$p . 'revenue_amount'] ?? 0), abs($num($t[$p . 'fee_tax_amount'] ?? 0)), $aff,
                abs($num($t[$p . 'shipping_cost_amount'] ?? 0)), $num($t[$p . 'settlement_amount'] ?? 0),
                (string) ($t['currency'] ?? 'VND'), (int) ($t['order_create_time'] ?? 0), $settled ? self::refundOf($t) : null]);
            $n++;
        }
        return $n;
    }

    /**
     * Lấy đơn theo update_time tăng dần, lưu mốc sau mỗi trang 100 đơn: bị ngắt giữa chừng
     * (hết giờ, máy chủ cắt) thì lần sau chạy tiếp từ mốc đó, không phải làm lại từ đầu.
     * @return array{0:int,1:bool}
     */
    /** Chỉ kéo đơn mới (không SKU / tiền về ví / affiliate): dùng khi đang live để số đơn phiên cập nhật nhanh. */
    public static function syncOrdersQuick(string $shopId, int $budget = 20): int
    {
        return self::syncOrders(self::freshShop($shopId), time() + max(10, $budget))[0];
    }

    private static function syncOrders(array $shop, int $deadline): array
    {
        $shopId = (string) $shop['shop_id'];
        $now = time();
        $from = (int) $shop['orders_synced_to'] > 0
            ? (int) $shop['orders_synced_to'] - 600 // lùi 10 phút cho chắc không sót đơn
            : $now - self::FIRST_SYNC_DAYS * 86400;
        $count = 0;
        $pageToken = '';
        $mark = self::db()->prepare('UPDATE tiktok_shops SET orders_synced_to = ? WHERE shop_id = ?');
        do {
            if (time() > $deadline - 5) {
                return [$count, false];
            }
            $q = ['page_size' => 100, 'sort_field' => 'update_time', 'sort_order' => 'ASC'];
            if ($pageToken !== '') {
                $q['page_token'] = $pageToken;
            }
            $res = self::call('POST', '/order/' . self::VERSION . '/orders/search', $q,
                (string) $shop['access_token'], (string) $shop['shop_cipher'],
                ['update_time_ge' => $from, 'update_time_lt' => $now]);
            $orders = $res['orders'] ?? [];
            $count += self::saveOrders($shopId, $orders);
            $pageToken = (string) ($res['next_page_token'] ?? '');
            $last = $orders ? max(array_map(static fn($o) => (int) ($o['update_time'] ?? 0), $orders)) : 0;
            if ($pageToken !== '' && $last > 0) {
                $mark->execute([min($last + 600, $now), $shopId]); // +600 bù cho phần lùi 10 phút ở lần sau
            }
        } while ($pageToken !== '');
        $mark->execute([$now, $shopId]);
        return [$count, true];
    }

    /** Mọi đơn đang chờ giao / chờ ĐVVC lấy (trang In đơn sàn). @return array{0:list<string>,1:bool} mã đơn, đã tải hết chưa */
    public static function openOrders(string $shopId, int $deadline): array
    {
        $shop = self::freshShop($shopId);
        $ids = [];
        foreach (['AWAITING_SHIPMENT', 'PARTIALLY_SHIPPING', 'AWAITING_COLLECTION'] as $status) {
            $token = '';
            do {
                if (time() > $deadline) {
                    return [$ids, false];
                }
                $r = self::shopCall($shop, 'POST', '/order/' . self::VERSION . '/orders/search', ['page_size' => 100, 'sort_field' => 'create_time', 'sort_order' => 'ASC'] + ($token !== '' ? ['page_token' => $token] : []), ['order_status' => $status]);
                self::saveOrders($shopId, $r['orders'] ?? []);
                $ids = array_merge($ids, array_map('strval', array_column($r['orders'] ?? [], 'id')));
                $token = (string) ($r['next_page_token'] ?? '');
            } while ($token !== '' && !empty($r['orders']));
        }
        return [$ids, true];
    }

    /** Tải lại đúng các đơn này (tối đa 50). */
    public static function reloadOrders(string $shopId, array $ids): int
    {
        return self::saveOrders($shopId, self::shopCall(self::freshShop($shopId), 'GET', '/order/' . self::VERSION . '/orders', ['ids' => implode(',', $ids)])['orders'] ?? []);
    }

    /**
     * Tự đối chiếu với TikTok (mỗi giờ 1 lần): so số đơn từng ngày (7 ngày qua + hôm nay) trong CRM với số TikTok
     * trả về; lệch thì tải lại cả ngày đó; vẫn lệch thì báo admin. Kết quả lưu ka_settings tt_check (trang TikTok Shop hiện).
     */
    public static function selfCheck(array $shop, int $deadline, bool $force = false): array
    {
        $shopId = (string) $shop['shop_id'];
        $state = json_decode((string) Settings::get('tt_check', ''), true) ?: [];
        $st = $state[$shopId] ?? [];
        if (!$force && (int) ($st['at'] ?? 0) > time() - 3600) {
            return $st;
        }
        $db = self::db();
        $cnt = $db->prepare('SELECT COUNT(*) FROM tiktok_orders WHERE shop_id = ? AND create_time >= ? AND create_time < ?');
        $tk = (string) $shop['access_token'];
        $c = (string) $shop['shop_cipher'];
        $total = static function (int $a, int $b) use ($tk, $c): ?int {
            $r = self::call('POST', '/order/' . self::VERSION . '/orders/search', ['page_size' => 1], $tk, $c, ['create_time_ge' => $a, 'create_time_lt' => $b]);
            return isset($r['total_count']) ? (int) $r['total_count'] : null;
        };
        $upTo = min(time(), (int) $shop['orders_synced_to']) - 900; // hôm nay: chỉ so tới lúc đã đồng bộ (trừ 15 phút)
        $days = [];
        $bad = [];
        for ($i = 0; $i <= 7 && time() < $deadline - 5; $i++) {
            $a = strtotime('today') - $i * 86400;
            $b = min($a + 86400, $upTo);
            if ($b <= $a) {
                continue;
            }
            $tt = $total($a, $b);
            if ($tt === null) {
                break; // TikTok không trả tổng số: bỏ qua đối chiếu
            }
            $cnt->execute([$shopId, $a, $b]);
            $crm = (int) $cnt->fetchColumn();
            $fixed = 0;
            if ($crm < $tt && time() < $deadline - 15) {
                $fixed = self::repullRange($shop, $a, $b, $deadline);
                $cnt->execute([$shopId, $a, $b]);
                $crm = (int) $cnt->fetchColumn();
            }
            $day = date('Y-m-d', $a);
            $days[$day] = ['tiktok' => $tt, 'crm' => $crm, 'fixed' => $fixed];
            if ($crm < $tt) {
                $bad[] = $day . ' (TikTok ' . $tt . ', CRM ' . $crm . ')';
            }
        }
        $st = ['at' => time(), 'days' => $days, 'bad' => $bad, 'notified' => $st['notified'] ?? ''];
        if ($bad && ($st['notified'] ?? '') !== date('Y-m-d')) {
            foreach (array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin') as $u) {
                Notify::send($u['username'], 'bell', 'TikTok Shop: số đơn CRM chưa khớp TikTok ngày ' . implode(', ', $bad) . '. App sẽ tự tải lại lần sau.', url('tiktok'));
            }
            $st['notified'] = date('Y-m-d');
        }
        $state[$shopId] = $st;
        Settings::set('tt_check', json_encode($state));
        return $st;
    }

    /** Tải lại mọi đơn tạo trong [a, b) (dùng khi đối chiếu thấy thiếu). */
    private static function repullRange(array $shop, int $a, int $b, int $deadline): int
    {
        $n = 0;
        $token = '';
        do {
            $q = ['page_size' => 100];
            if ($token !== '') {
                $q['page_token'] = $token;
            }
            $r = self::call('POST', '/order/' . self::VERSION . '/orders/search', $q, (string) $shop['access_token'], (string) $shop['shop_cipher'], ['create_time_ge' => $a, 'create_time_lt' => $b]);
            $n += self::saveOrders((string) $shop['shop_id'], $r['orders'] ?? []);
            $token = (string) ($r['next_page_token'] ?? '');
        } while ($token !== '' && time() < $deadline - 5);
        return $n;
    }

    /** Kết quả tự đối chiếu gần nhất của các shop. */
    public static function checkState(): array
    {
        return json_decode((string) Settings::get('tt_check', ''), true) ?: [];
    }

    /** [gmv, giảm giá sàn] của 1 đơn; null nếu TikTok không trả các trường giá. */
    private static function gmvOf(array $o): array
    {
        $p = $o['payment'] ?? [];
        if (!isset($p['original_total_product_price'])) {
            return [null, null];
        }
        return [(float) $p['original_total_product_price'] - (float) ($p['seller_discount'] ?? 0), (float) ($p['platform_discount'] ?? 0)];
    }

    /** Đơn cũ (lưu trước khi có cột gmv): lấy lại chi tiết 50 đơn/lần, mới nhất trước, trong 35 ngày. */
    public static function backfillGmv(array $shop, int $deadline): int
    {
        $db = self::db();
        $shopId = (string) $shop['shop_id'];
        $sel = $db->prepare('SELECT order_id FROM tiktok_orders WHERE shop_id = ? AND gmv IS NULL AND create_time >= ? ORDER BY create_time DESC LIMIT 50');
        $up = $db->prepare('UPDATE tiktok_orders SET gmv = ?, platform_discount = ? WHERE shop_id = ? AND order_id = ?');
        $n = 0;
        while (time() < $deadline) {
            $sel->execute([$shopId, strtotime('today') - 35 * 86400]);
            $ids = $sel->fetchAll(PDO::FETCH_COLUMN);
            if (!$ids) {
                break;
            }
            $d = self::call('GET', '/order/' . self::VERSION . '/orders', ['ids' => implode(',', $ids)], (string) $shop['access_token'], (string) $shop['shop_cipher']);
            $seen = [];
            foreach ($d['orders'] ?? [] as $o) {
                [$g, $pd] = self::gmvOf($o);
                $seen[(string) ($o['id'] ?? '')] = true;
                $up->execute([$g ?? 0, $pd ?? 0, $shopId, (string) ($o['id'] ?? '')]);
                $n++;
            }
            foreach ($ids as $id) { // TikTok không trả đơn này: đánh dấu 0 để không hỏi lại mãi
                if (!isset($seen[$id])) {
                    $up->execute([0, 0, $shopId, $id]);
                }
            }
        }
        return $n;
    }

    /** Lý do huỷ của đơn đã huỷ (trang Lợi nhuận). */
    public static function cancelReasons(string $shopId, int $deadline): int
    {
        $shop = self::freshShop($shopId);
        return ProfitRadar::fillCancel('tiktok_orders', 'order_id', $shopId, $deadline, static function (array $ids) use ($shop): array {
            $d = self::call('GET', '/order/' . self::VERSION . '/orders', ['ids' => implode(',', $ids)], (string) $shop['access_token'], (string) $shop['shop_cipher']);
            $out = [];
            foreach ($d['orders'] ?? [] as $o) {
                $li = $o['line_items'][0] ?? [];
                $out[(string) ($o['id'] ?? '')] = [(string) ($o['cancellation_initiator'] ?? $li['cancel_user'] ?? ''), (string) ($o['cancel_reason'] ?? $li['cancel_reason'] ?? '')];
            }
            return $out;
        });
    }

    private static function saveOrders(string $shopId, array $orders): int
    {
        $st = self::db()->prepare('INSERT INTO tiktok_orders
                (shop_id, order_id, order_status, total_amount, currency, buyer_name, buyer_phone, shipping_provider, item_count, items_json, create_time, update_time, paid_time, gmv, platform_discount, items_value)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE order_status = VALUES(order_status), total_amount = VALUES(total_amount),
                    gmv = COALESCE(VALUES(gmv), gmv), platform_discount = COALESCE(VALUES(platform_discount), platform_discount),
                    currency = VALUES(currency), buyer_name = VALUES(buyer_name), buyer_phone = VALUES(buyer_phone),
                    shipping_provider = VALUES(shipping_provider), item_count = VALUES(item_count), items_json = VALUES(items_json),
                    update_time = VALUES(update_time), paid_time = VALUES(paid_time), items_value = VALUES(items_value)');
        $n = 0;
        foreach ($orders as $o) {
            if (empty($o['id'])) {
                continue;
            }
            // TikTok trả mỗi đơn vị hàng là 1 dòng; gộp theo SKU để có số lượng.
            $items = [];
            foreach ($o['line_items'] ?? [] as $li) {
                $key = (string) ($li['sku_id'] ?? $li['id'] ?? count($items));
                if (!isset($items[$key])) {
                    $items[$key] = [
                        'product_id' => (string) ($li['product_id'] ?? ''),
                        'sku_id' => (string) ($li['sku_id'] ?? ''),
                        'name' => (string) ($li['product_name'] ?? ''),
                        'model' => (string) ($li['sku_name'] ?? ''),
                        'sku' => (string) ($li['seller_sku'] ?? ''),
                        'qty' => 0,
                        'price' => (float) ($li['sale_price'] ?? 0),
                    ];
                }
                $items[$key]['qty'] += max(1, (int) ($li['quantity'] ?? 1));
            }
            $items = array_values($items);
            $addr = $o['recipient_address'] ?? [];
            $json = json_encode($items, JSON_UNESCAPED_UNICODE);
            $st->execute([
                $shopId, (string) $o['id'], (string) ($o['status'] ?? ''),
                (float) ($o['payment']['total_amount'] ?? 0), (string) ($o['payment']['currency'] ?? 'VND'),
                mb_substr((string) ($addr['name'] ?? ''), 0, 190), mb_substr((string) ($addr['phone_number'] ?? ''), 0, 40),
                mb_substr((string) ($o['shipping_provider'] ?? ''), 0, 120),
                array_sum(array_column($items, 'qty')), $json,
                (int) ($o['create_time'] ?? 0), (int) ($o['update_time'] ?? 0), (int) ($o['paid_time'] ?? 0),
                ...self::gmvOf($o), Metrics::orderValue($json ?: ''),
            ]);
            ShipPrint::remember('tiktok', $shopId, $o);
            $n++;
        }
        return $n;
    }

    /** Tải lại ngay sản phẩm, tồn, giá của 1 shop (nút "Tải lại từ sàn"). */
    public static function refreshProducts(string $shopId): int
    {
        return self::syncProducts(self::freshShop($shopId), time() + 90)[0];
    }

    /** @return array{0:int,1:bool} */
    private static function syncProducts(array $shop, int $deadline): array
    {
        $shopId = (string) $shop['shop_id'];
        $pageToken = '';
        $count = 0;
        $st = self::db()->prepare('INSERT INTO tiktok_products
                (shop_id, sku_id, product_id, title, seller_sku, product_status, price, currency, stock, update_time, variant)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE product_id = VALUES(product_id), variant = IF(VALUES(variant) <> \'\', VALUES(variant), variant), title = VALUES(title), seller_sku = VALUES(seller_sku),
                    product_status = VALUES(product_status), price = VALUES(price), currency = VALUES(currency),
                    stock = VALUES(stock), update_time = VALUES(update_time)');
        do {
            $q = ['page_size' => 100];
            if ($pageToken !== '') {
                $q['page_token'] = $pageToken;
            }
            $res = self::call('POST', '/product/' . self::VERSION . '/products/search', $q,
                (string) $shop['access_token'], (string) $shop['shop_cipher'], ['status' => 'ALL']);
            foreach ($res['products'] ?? [] as $p) {
                foreach ($p['skus'] ?? [] as $sku) {
                    if (empty($sku['id'])) {
                        continue;
                    }
                    $stock = null;
                    foreach ($sku['inventory'] ?? [] as $inv) {
                        $stock = ($stock ?? 0) + (int) ($inv['quantity'] ?? 0);
                    }
                    $price = $sku['price']['sale_price'] ?? $sku['price']['tax_exclusive_price'] ?? null;
                    $st->execute([
                        $shopId, (string) $sku['id'], (string) ($p['id'] ?? ''), mb_substr((string) ($p['title'] ?? ''), 0, 255),
                        mb_substr((string) ($sku['seller_sku'] ?? ''), 0, 120), (string) ($p['status'] ?? ''),
                        $price === null || $price === '' ? null : (float) $price, (string) ($sku['price']['currency'] ?? 'VND'),
                        $stock, (int) ($p['update_time'] ?? 0),
                        mb_substr(implode(' / ', array_filter(array_map(static fn ($a) => (string) ($a['value_name'] ?? ''), $sku['sales_attributes'] ?? []))), 0, 255),
                    ]);
                    $count++;
                }
            }
            $pageToken = (string) ($res['next_page_token'] ?? '');
        } while ($pageToken !== '' && time() < $deadline - 5);
        $done = $pageToken === '';
        if ($done) {
            self::db()->prepare('UPDATE tiktok_shops SET products_synced_at = ? WHERE shop_id = ?')->execute([time(), $shopId]);
            try {
                self::importProducts(); // SKU mới trên TikTok => tự có trong Sản phẩm / SKU
            } catch (Throwable $e) {
                error_log('TikTok importProducts: ' . $e->getMessage());
            }
        }
        return [$count, $done];
    }

    /** Ảnh rõ nhất của từng SKU từ chi tiết sản phẩm TikTok: ảnh phân loại (sku_img) nếu có, không thì ảnh chính đầu tiên. */
    public static function syncImages(array $shop, int $deadline, int $max = 40): int
    {
        $db = self::db();
        $shopId = (string) $shop['shop_id'];
        $st = $db->prepare("SELECT DISTINCT product_id FROM tiktok_products WHERE shop_id = ? AND (image_url = '' OR image_thumb = '') AND product_status <> 'DELETED' AND product_id <> '' LIMIT " . $max);
        $st->execute([$shopId]);
        $set = $db->prepare('UPDATE tiktok_products SET image_url = ?, image_thumb = ? WHERE shop_id = ? AND sku_id = ?');
        $setAll = $db->prepare("UPDATE tiktok_products SET image_url = IF(image_url = '', ?, image_url), image_thumb = IF(image_thumb = '', ?, image_thumb) WHERE shop_id = ? AND product_id = ?");
        $n = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $pid) {
            if (time() >= $deadline) {
                break;
            }
            $p = self::call('GET', '/product/' . self::VERSION . '/products/' . rawurlencode((string) $pid), [], (string) $shop['access_token'], (string) $shop['shop_cipher']);
            $main = (string) ($p['main_images'][0]['urls'][0] ?? '');
            $mainT = (string) ($p['main_images'][0]['thumb_urls'][0] ?? '') ?: $main;
            foreach ($p['skus'] ?? [] as $sku) {
                $img = $imgT = '';
                foreach ($sku['sales_attributes'] ?? [] as $a) {
                    if ($img === '' && !empty($a['sku_img']['urls'][0])) {
                        $img = (string) $a['sku_img']['urls'][0];
                        $imgT = (string) ($a['sku_img']['thumb_urls'][0] ?? '') ?: $img;
                    }
                }
                if (!empty($sku['id']) && ($img ?: $main) !== '') {
                    $set->execute([mb_substr($img ?: $main, 0, 1000), mb_substr($img !== '' ? $imgT : $mainT, 0, 1000), $shopId, (string) $sku['id']]);
                }
            }
            // '-' = TikTok không có ảnh, khỏi hỏi lại
            $setAll->execute([$main !== '' ? mb_substr($main, 0, 1000) : '-', $mainT !== '' ? mb_substr($mainT, 0, 1000) : '-', $shopId, (string) $pid]);
            $n++;
        }
        return $n;
    }

    // ------------------------------------------------------------------ Đưa SKU TikTok vào danh mục Sản phẩm / SKU

    /** Đoán thương hiệu theo tên sản phẩm (không đoán được => để trống). */
    private static function guessBrand(string $title): ?string
    {
        $t = mb_strtolower($title);
        foreach (['Q.P Cosmétique' => ['q.p', 'qp cosm', 'q.p.'], 'ALAN Farm' => ['alan farm', 'alanfarm'], 'Vua Mực' => ['vua mực', 'vua muc'],
            'KINGALAN Home' => ['kingalan home', 'king alan home']] as $brand => $keys) {
            foreach ($keys as $k) {
                if (str_contains($t, $k)) {
                    return $brand;
                }
            }
        }
        return null;
    }

    /**
     * Thêm mọi SKU TikTok Shop (trừ SKU đã xoá trên TikTok) vào ka_products. Không bao giờ ghi đè dữ liệu anh đã nhập:
     * SKU đã có (khớp Mã SKU hoặc Mã SKU TikTok) chỉ được điền thêm Mã SKU TikTok / Giá bán lẻ nếu đang trống. Giá vốn luôn để trống.
     * @return array{created: int, linked: int, existing: int}
     */
    public static function importProducts(): array
    {
        return Records::locked('nhap_san_pham', self::importProductsNow(...)); // cron và nút bấm chạy cùng lúc => không tạo trùng SKU
    }

    /** @return array{created: int, linked: int, existing: int} */
    private static function importProductsNow(): array
    {
        $pdo = Records::pdo();
        if (!$pdo || !Records::def('products')) {
            throw new TikTokShopError('Chưa kết nối được cơ sở dữ liệu.');
        }
        self::db();
        $d = Records::def('products');
        $table = $d['table'];
        $map = [];
        foreach ($pdo->query("SELECT id, sku, tiktok_sku, price, name, status, description FROM $table")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            foreach ([$r['tiktok_sku'], $r['sku']] as $k) {
                $k = mb_strtolower(trim((string) $k));
                if ($k !== '' && !isset($map[$k])) {
                    $map[$k] = $r;
                }
            }
        }
        // Một mã SKU có thể nằm ở nhiều tin đăng (vd bản [BKLIVE] đã tắt + bản đang trên kệ): tin đang bán, mới cập nhật đi trước.
        $rows = $pdo->query("SELECT sku_id, product_id, title, seller_sku, product_status, price FROM tiktok_products
            WHERE product_status <> 'DELETED' ORDER BY product_status IN ('ACTIVATE','LIVE') DESC, update_time DESC, title, seller_sku")->fetchAll(PDO::FETCH_ASSOC);
        $live = [];
        $seen = [];
        $perProduct = [];
        foreach ($rows as $r) {
            $perProduct[$r['product_id']] = ($perProduct[$r['product_id']] ?? 0) + 1;
        }
        $ins = $pdo->prepare("INSERT INTO $table (sku, name, brand, unit, price, cost, min_stock, tiktok_sku, status, description, created_by)
            VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?)");
        $by = Perm::me()['username'] ?: 'tiktok-sync';
        $out = ['created' => 0, 'linked' => 0, 'existing' => 0];
        foreach ($rows as $r) {
            $key = trim((string) $r['seller_sku']) !== '' ? trim((string) $r['seller_sku']) : (string) $r['sku_id'];
            $lk = mb_strtolower($key);
            $price = $r['price'] !== null ? (int) round((float) $r['price']) : null;
            $sell = in_array($r['product_status'], ['ACTIVATE', 'LIVE'], true);
            $live[$lk] = ($live[$lk] ?? false) || $sell;
            $first = !isset($seen[$lk]);
            $seen[$lk] = true;
            $title = trim((string) $r['title']) !== '' ? trim((string) $r['title']) : $key;
            $name = ($perProduct[$r['product_id']] ?? 1) > 1 ? $title . ' – ' . $key : $title; // đuôi " – mã" dùng để nhận SKU nhiều phân loại
            if (isset($map[$lk])) {
                $ex = $map[$lk];
                $sets = [];
                $args = [];
                if (trim((string) $ex['tiktok_sku']) === '') {
                    $sets[] = 'tiktok_sku = ?';
                    $args[] = $key;
                }
                if ($ex['price'] === null && $price !== null) {
                    $sets[] = 'price = ?';
                    $args[] = $price;
                }
                // Sản phẩm do app tự tạo: tên theo tin đăng đang bán (trước đây có thể lấy nhầm tin đã tắt)
                if ($first && str_starts_with((string) ($ex['description'] ?? ''), 'Đồng bộ từ TikTok Shop') && (string) $ex['name'] !== mb_substr($name, 0, 255)) {
                    $sets[] = 'name = ?';
                    $args[] = mb_substr($name, 0, 255);
                    $sets[] = 'description = ?';
                    $args[] = 'Đồng bộ từ TikTok Shop (sản phẩm ' . $r['product_id'] . ', SKU ' . $r['sku_id'] . ').';
                    $map[$lk]['name'] = mb_substr($name, 0, 255);
                }
                if ($sets) {
                    $pdo->prepare("UPDATE $table SET " . implode(', ', $sets) . ' WHERE id = ?')->execute([...$args, $ex['id']]);
                    $map[$lk]['tiktok_sku'] = $ex['tiktok_sku'] ?: $key;
                    $map[$lk]['price'] = $ex['price'] ?? $price;
                    Records::log('sua', 'products', (int) $ex['id'], 'Nối sản phẩm "' . $ex['sku'] . '" với SKU TikTok Shop ' . $key);
                    $out['linked']++;
                } else {
                    $out['existing']++;
                }
                continue;
            }
            $ins->execute([mb_substr($key, 0, 255), mb_substr($name, 0, 255), self::guessBrand($title), 'Hộp', $price, 10, mb_substr($key, 0, 255),
                $sell ? 'Đang bán' : 'Ngừng', 'Đồng bộ từ TikTok Shop (sản phẩm ' . $r['product_id'] . ', SKU ' . $r['sku_id'] . ').', $by]);
            $id = (int) $pdo->lastInsertId();
            $map[$lk] = ['id' => $id, 'sku' => $key, 'tiktok_sku' => $key, 'price' => $price, 'name' => $name, 'status' => $sell ? 'Đang bán' : 'Ngừng', 'description' => 'Đồng bộ từ TikTok Shop'];
            Records::log('tao', 'products', $id, 'Tạo sản phẩm "' . $name . '" từ TikTok Shop');
            $out['created']++;
        }
        // Trạng thái theo TikTok: còn ít nhất 1 tin đăng trên kệ => Đang bán, hết => Ngừng (không đụng Đang phát triển / Chuẩn bị ra mắt)
        $out['status'] = 0;
        $done = [];
        foreach ($live as $lk => $on) {
            $ex = $map[$lk] ?? null;
            if (!$ex || isset($done[$ex['id']]) || !in_array($ex['status'] ?? '', ['Đang bán', 'Ngừng'], true)) {
                continue;
            }
            $done[$ex['id']] = true;
            $want = $on ? 'Đang bán' : 'Ngừng';
            if ($ex['status'] !== $want) {
                $pdo->prepare("UPDATE $table SET status = ? WHERE id = ?")->execute([$want, $ex['id']]);
                Records::log('sua', 'products', (int) $ex['id'], 'Trạng thái "' . $ex['sku'] . '" theo TikTok Shop: ' . $want);
                $out['status']++;
            }
        }
        try {
            ProductImages::apply();
        } catch (Throwable $e) {
            error_log('ProductImages: ' . $e->getMessage());
        }
        try {
            self::rebuildSkuStats();
        } catch (Throwable $e) {
            error_log('SkuStats: ' . $e->getMessage());
        }
        try {
            CostRules::apply(); // SKU bông mới => tự có giá vốn theo quy cách
        } catch (Throwable $e) {
            error_log('CostRules: ' . $e->getMessage());
        }
        return $out;
    }

    /** Bảng tiktok_sku_stats, shopee_sku_stats: số món bán / doanh thu 30 ngày theo mã SKU (bỏ đơn huỷ, chưa thanh toán). Sản phẩm / SKU đọc bảng này. */
    public static function ensureStatsTable(PDO $pdo): void
    {
        foreach (['tiktok_sku_stats', 'shopee_sku_stats'] as $t) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS ' . $t . ' (
            sku VARCHAR(120) NOT NULL PRIMARY KEY,
            qty30 INT NOT NULL DEFAULT 0,
            rev30 BIGINT NOT NULL DEFAULT 0,
            orders30 INT NOT NULL DEFAULT 0,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        }
    }

    public static function rebuildSkuStats(string $san = 'tiktok'): int
    {
        [$san, $skip] = $san === 'shopee' ? ['shopee', "('UNPAID','CANCELLED','IN_CANCEL')"] : ['tiktok', self::NOT_REVENUE];
        $pdo = $san === 'shopee' ? Shopee::db() : self::db();
        self::ensureStatsTable($pdo);
        $agg = [];
        $st = $pdo->prepare("SELECT items_json FROM {$san}_orders WHERE create_time >= ? AND order_status NOT IN $skip");
        $st->execute([strtotime('today') - 29 * 86400]);
        while (($j = $st->fetchColumn()) !== false) {
            $once = [];
            foreach (json_decode((string) $j, true) ?: [] as $it) {
                $k = trim((string) ($it['sku'] ?? '')) ?: (string) ($it['sku_id'] ?? '');
                if ($k === '') {
                    continue;
                }
                $k = mb_substr($k, 0, 120);
                $agg[$k] ??= [0, 0.0, 0];
                $agg[$k][0] += (int) ($it['qty'] ?? 0);
                $agg[$k][1] += (float) ($it['price'] ?? 0) * (int) ($it['qty'] ?? 0);
                if (!isset($once[$k])) {
                    $agg[$k][2]++;
                    $once[$k] = true;
                }
            }
        }
        $pdo->beginTransaction();
        $pdo->exec("DELETE FROM {$san}_sku_stats");
        $ins = $pdo->prepare("INSERT INTO {$san}_sku_stats (sku, qty30, rev30, orders30) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE qty30 = qty30 + VALUES(qty30), rev30 = rev30 + VALUES(rev30), orders30 = orders30 + VALUES(orders30)");
        foreach ($agg as $k => [$q, $r, $o]) {
            $ins->execute([$k, $q, (int) round($r), $o]);
        }
        $pdo->commit();
        return count($agg);
    }

    // ------------------------------------------------------------------ Báo cáo cho trang CRM

    private const NOT_REVENUE = "('UNPAID','CANCELLED')";
    private const SELLING = "('ACTIVATE','LIVE')";

    public static function stats(): array
    {
        $db = self::db();
        $today = strtotime('today');
        $q = static function (string $sql, array $p = []) use ($db) {
            $st = $db->prepare($sql);
            $st->execute($p);
            return $st->fetchColumn();
        };
        return [
            'orders_today' => (int) $q('SELECT COUNT(*) FROM tiktok_orders WHERE create_time >= ?', [$today]),
            'revenue_today' => (float) $q('SELECT COALESCE(SUM(total_amount),0) FROM tiktok_orders WHERE create_time >= ? AND order_status NOT IN ' . self::NOT_REVENUE, [$today]),
            // GMV như Seller Center: tiền hàng sau mọi giảm giá (chưa gồm ship), tính cả đơn huỷ sau khi đặt
            'gmv_today' => (float) $q("SELECT COALESCE(SUM(gmv - COALESCE(platform_discount,0)),0) FROM tiktok_orders WHERE create_time >= ? AND order_status <> 'UNPAID'", [$today]),
            'revenue_30d' => (float) $q('SELECT COALESCE(SUM(total_amount),0) FROM tiktok_orders WHERE create_time >= ? AND order_status NOT IN ' . self::NOT_REVENUE, [$today - 29 * 86400]),
            'orders_30d' => (int) $q('SELECT COUNT(*) FROM tiktok_orders WHERE create_time >= ? AND order_status NOT IN ' . self::NOT_REVENUE, [$today - 29 * 86400]),
            'to_ship' => (int) $q("SELECT COUNT(*) FROM tiktok_orders WHERE order_status IN ('AWAITING_SHIPMENT','PARTIALLY_SHIPPING','AWAITING_COLLECTION')"),
            'products' => (int) $q('SELECT COUNT(DISTINCT shop_id, product_id) FROM tiktok_products WHERE product_status IN ' . self::SELLING),
            'low_stock' => (int) $q('SELECT COUNT(*) FROM tiktok_products WHERE product_status IN ' . self::SELLING . ' AND stock IS NOT NULL AND stock <= 10'),
        ];
    }

    public static function recentOrders(int $limit = 30): array
    {
        $st = self::db()->prepare('SELECT o.*, s.shop_name FROM tiktok_orders o LEFT JOIN tiktok_shops s USING (shop_id)
            ORDER BY o.create_time DESC LIMIT ' . max(1, min(200, $limit)));
        $st->execute();
        return $st->fetchAll();
    }

    public static function lowStock(int $limit = 15): array
    {
        $st = self::db()->prepare('SELECT p.*, s.shop_name FROM tiktok_products p LEFT JOIN tiktok_shops s USING (shop_id)
            WHERE p.product_status IN ' . self::SELLING . ' AND p.stock IS NOT NULL ORDER BY p.stock ASC LIMIT ' . max(1, min(100, $limit)));
        $st->execute();
        return $st->fetchAll();
    }

    /** Nhãn tiếng Việt cho trạng thái đơn TikTok Shop: [nhãn, màu]. */
    public static function statusLabel(string $s): array
    {
        return match ($s) {
            'UNPAID' => ['Chờ thanh toán', 'warn'],
            'ON_HOLD' => ['Đang giữ đơn', 'warn'],
            'AWAITING_SHIPMENT' => ['Chờ đóng gói', 'warn'],
            'PARTIALLY_SHIPPING' => ['Giao một phần', 'info'],
            'AWAITING_COLLECTION' => ['Chờ lấy hàng', 'info'],
            'IN_TRANSIT' => ['Đang giao', 'info'],
            'DELIVERED' => ['Đã giao', 'info'],
            'COMPLETED' => ['Hoàn thành', 'ok'],
            'CANCELLED' => ['Đã huỷ', 'bad'],
            default => [$s, 'info'],
        };
    }
}

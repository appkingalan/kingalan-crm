<?php
declare(strict_types=1);

final class ShopeeError extends RuntimeException
{
}

/**
 * Kết nối Shopee Open Platform (API v2).
 *
 * Cấu hình trong .env trên server (KHÔNG commit):
 *   SHOPEE_PARTNER_ID, SHOPEE_PARTNER_KEY  – lấy ở open.shopee.com > App Management
 *   SHOPEE_ENV=live | test                  – test dùng sandbox của Shopee
 *   SHOPEE_HOST=                             – (tuỳ chọn) ghi đè địa chỉ API
 *
 * Luồng: CEO bấm "Kết nối shop" -> đăng nhập Shopee, đồng ý cấp quyền -> Shopee chuyển về
 * /shopee-callback.php kèm code + shop_id -> đổi lấy access_token (4 giờ) và refresh_token (30 ngày)
 * -> lưu vào bảng shopee_shops. Token tự làm mới mỗi lần gọi API hoặc khi chạy cron.
 */
final class Shopee
{
    private const HOSTS = [
        'live' => 'https://partner.shopeemobile.com',
        'test' => 'https://openplatform.sandbox.test-stable.shopee.sg',
    ];
    /** Shopee chỉ cho lấy đơn theo khoảng tối đa 15 ngày mỗi lần gọi. */
    private const ORDER_WINDOW = 15 * 86400;
    /** Mỗi khoảng khi đồng bộ đơn: ngắn để 1 lượt bấm (40 giây) luôn xong ít nhất 1 khoảng và lưu mốc, không làm lại từ đầu. */
    private const SYNC_WINDOW = 6 * 3600;
    /** Lần đồng bộ đầu tiên lấy đơn của bao nhiêu ngày gần nhất. */
    private const FIRST_SYNC_DAYS = 30;

    /** Đơn cũ hơn lần đồng bộ đầu: lấy dần bằng cron tới từng này ngày, để so sánh với tháng trước. */
    private const HISTORY_DAYS = 90;

    private static bool $tablesReady = false;

    public static function configured(): bool
    {
        return self::partnerId() > 0 && (string) env('SHOPEE_PARTNER_KEY', '') !== '';
    }

    /**
     * Vì sao trang còn báo "Chưa cấu hình": chỉ nói về DẠNG của 2 dòng trong .env, không bao giờ in ra giá trị khoá.
     * @return list<string>
     */
    public static function configProblems(): array
    {
        $out = [];
        foreach (['SHOPEE_PARTNER_ID' => 'Live Partner_id', 'SHOPEE_PARTNER_KEY' => 'Live API Partner Key'] as $k => $label) {
            $v = array_key_exists($k, $_ENV) ? (string) $_ENV[$k] : (getenv($k) === false ? null : (string) getenv($k));
            if ($v === null) {
                $out[] = "Máy chủ chưa thấy dòng {$k} trong file .env (chưa bấm Save, hoặc sửa nhầm file khác).";
            } elseif ($v === '') {
                $out[] = "Dòng {$k} đang để trống. Nếu trong file có 2 dòng {$k} thì xoá dòng trống, vì máy chủ lấy dòng nằm dưới cùng.";
            } elseif ($k === 'SHOPEE_PARTNER_ID' && !ctype_digit($v)) {
                $out[] = "Dòng {$k} phải là dãy số ({$label}), không có chữ, dấu chấm hay dấu cách.";
            } elseif ($k === 'SHOPEE_PARTNER_KEY' && !preg_match('/^[A-Za-z0-9]{16,}$/', $v)) {
                $out[] = "Dòng {$k} chưa đúng dạng khoá ({$label}): đang có " . strlen($v) . ' ký tự, có thể còn chữ mẫu, dán thiếu hoặc dính ký tự lạ.';
            }
        }
        return $out;
    }

    public static function mode(): string
    {
        return env('SHOPEE_ENV', 'live') === 'test' ? 'test' : 'live';
    }

    public static function host(): string
    {
        return rtrim((string) env('SHOPEE_HOST', self::HOSTS[self::mode()]), '/');
    }

    public static function redirectUrl(): string
    {
        return rtrim((string) env('APP_URL', 'https://app.kingalan.com.vn'), '/') . '/shopee-callback.php';
    }

    private static function partnerId(): int
    {
        return (int) env('SHOPEE_PARTNER_ID', '0');
    }

    /** Chữ ký HMAC-SHA256: partner_id + path + timestamp [+ access_token + shop_id]. */
    private static function sign(string $path, int $ts, string $token = '', string $shopId = ''): string
    {
        $base = self::partnerId() . $path . $ts . $token . $shopId;
        return hash_hmac('sha256', $base, (string) env('SHOPEE_PARTNER_KEY', ''));
    }

    /** Link mở trang đăng nhập Shopee để chủ shop cấp quyền cho CRM. */
    public static function authUrl(): string
    {
        $path = '/api/v2/shop/auth_partner';
        $ts = time();
        return self::host() . $path . '?' . http_build_query([
            'partner_id' => self::partnerId(),
            'timestamp'  => $ts,
            'sign'       => self::sign($path, $ts),
            'redirect'   => self::redirectUrl(),
        ]);
    }

    // ------------------------------------------------------------------ DB

    public static function db(): PDO
    {
        $pdo = Users::pdo();
        if (!$pdo) {
            throw new ShopeeError('Chưa kết nối được cơ sở dữ liệu: ' . (Users::lastError() ?? ''));
        }
        if (!self::$tablesReady) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_shops (
                shop_id BIGINT UNSIGNED PRIMARY KEY,
                shop_name VARCHAR(190) NOT NULL DEFAULT \'\',
                region VARCHAR(8) NOT NULL DEFAULT \'\',
                access_token VARCHAR(255) NOT NULL,
                refresh_token VARCHAR(255) NOT NULL,
                token_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
                refresh_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
                orders_synced_to INT UNSIGNED NOT NULL DEFAULT 0,
                products_synced_at INT UNSIGNED NOT NULL DEFAULT 0,
                last_error TEXT NULL,
                connected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_orders (
                shop_id BIGINT UNSIGNED NOT NULL,
                order_sn VARCHAR(40) NOT NULL,
                order_status VARCHAR(40) NOT NULL DEFAULT \'\',
                total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
                currency VARCHAR(8) NOT NULL DEFAULT \'VND\',
                buyer_username VARCHAR(120) NOT NULL DEFAULT \'\',
                shipping_carrier VARCHAR(120) NOT NULL DEFAULT \'\',
                item_count INT UNSIGNED NOT NULL DEFAULT 0,
                items_json MEDIUMTEXT NULL,
                create_time INT UNSIGNED NOT NULL DEFAULT 0,
                update_time INT UNSIGNED NOT NULL DEFAULT 0,
                pay_time INT UNSIGNED NOT NULL DEFAULT 0,
                synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, order_sn),
                KEY idx_create (create_time),
                KEY idx_status (order_status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            Metrics::addValueColumn($pdo, 'shopee_orders');
            // Bản đầu lưu 1 dòng / sản phẩm; nay 1 dòng / SKU (phân loại) như TikTok. Bảng cũ còn trống thì đổi luôn.
            $old = $pdo->query("SHOW TABLES LIKE 'shopee_products'")->fetchColumn()
                && !$pdo->query("SHOW COLUMNS FROM shopee_products LIKE 'sku_id'")->fetch();
            if ($old) {
                $pdo->exec('RENAME TABLE shopee_products TO bak_shopee_products_' . date('YmdHis'));
            }
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_products (
                shop_id BIGINT UNSIGNED NOT NULL,
                sku_id VARCHAR(40) NOT NULL,
                item_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                model_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
                title VARCHAR(255) NOT NULL DEFAULT \'\',
                seller_sku VARCHAR(120) NOT NULL DEFAULT \'\',
                variant VARCHAR(255) NOT NULL DEFAULT \'\',
                product_status VARCHAR(40) NOT NULL DEFAULT \'\',
                price DECIMAL(15,2) NULL,
                currency VARCHAR(8) NOT NULL DEFAULT \'VND\',
                stock INT NULL,
                image_url VARCHAR(500) NOT NULL DEFAULT \'\',
                update_time INT UNSIGNED NOT NULL DEFAULT 0,
                synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, sku_id),
                KEY idx_item (item_id),
                KEY idx_stock (stock)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            if (!$pdo->query("SHOW COLUMNS FROM shopee_products LIKE 'original_price'")->fetch()) {
                $pdo->exec('ALTER TABLE shopee_products ADD COLUMN original_price DECIMAL(15,2) NULL AFTER price'); // giá niêm yết; price = giá đang bán (sau khuyến mãi)
            }
            // Tiền về ví từng đơn (Shopee Payment API, escrow): đơn hoàn thành = số thật, chưa hoàn thành = Shopee ước tính.
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_settlements (
                shop_id BIGINT UNSIGNED NOT NULL,
                order_sn VARCHAR(40) NOT NULL,
                status VARCHAR(12) NOT NULL DEFAULT \'UNSETTLED\',
                revenue DECIMAL(15,2) NOT NULL DEFAULT 0,
                fee_tax DECIMAL(15,2) NOT NULL DEFAULT 0,
                affiliate DECIMAL(15,2) NOT NULL DEFAULT 0,
                shipping DECIMAL(15,2) NOT NULL DEFAULT 0,
                settlement DECIMAL(15,2) NOT NULL DEFAULT 0,
                currency VARCHAR(8) NOT NULL DEFAULT \'VND\',
                order_create_time INT UNSIGNED NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, order_sn),
                KEY idx_ct (order_create_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_finance_state (
                shop_id BIGINT UNSIGNED PRIMARY KEY,
                synced_at INT UNSIGNED NOT NULL DEFAULT 0,
                last_error TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            self::$tablesReady = true;
        }
        return $pdo;
    }
    /** @return list<array<string,mixed>> */
    public static function shops(): array
    {
        return self::db()->query('SELECT * FROM shopee_shops ORDER BY connected_at')->fetchAll();
    }

    public static function shop(int $shopId): ?array
    {
        $st = self::db()->prepare('SELECT * FROM shopee_shops WHERE shop_id = ?');
        $st->execute([$shopId]);
        return $st->fetch() ?: null;
    }

    public static function disconnect(int $shopId): void
    {
        self::db()->prepare('DELETE FROM shopee_shops WHERE shop_id = ?')->execute([$shopId]);
    }

    private static function setError(int $shopId, ?string $msg): void
    {
        self::db()->prepare('UPDATE shopee_shops SET last_error = ? WHERE shop_id = ?')->execute([$msg, $shopId]);
    }

    // ------------------------------------------------------------------ HTTP

    /**
     * Gọi API Shopee. $shop = dòng trong shopee_shops (API của shop) hoặc null (API chung).
     * @return array<string,mixed>
     */
    public static function call(string $path, array $query = [], ?array $shop = null, ?array $body = null): array
    {
        return self::decode(self::raw($path, $query, $shop, $body));
    }

    /** Tải tệp (nhãn PDF): sàn trả tệp khi được, trả JSON khi lỗi. */
    public static function download(string $path, array $body, array $shop): string
    {
        $raw = self::raw($path, [], $shop, $body);
        if (str_starts_with(ltrim($raw), '{')) {
            self::decode($raw);
        }
        return $raw;
    }

    private static function raw(string $path, array $query, ?array $shop, ?array $body): string
    {
        $ts = time();
        $common = ['partner_id' => self::partnerId(), 'timestamp' => $ts];
        if ($shop) {
            $common += ['access_token' => $shop['access_token'], 'shop_id' => (int) $shop['shop_id']];
            $common['sign'] = self::sign($path, $ts, (string) $shop['access_token'], (string) $shop['shop_id']);
        } else {
            $common['sign'] = self::sign($path, $ts);
        }
        // Tham số dạng mảng gửi lặp lại: item_status=NORMAL&item_status=UNLIST
        $parts = [];
        foreach ($common + $query as $k => $v) {
            foreach ((array) $v as $one) {
                $parts[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $one);
            }
        }
        $url = self::host() . $path . '?' . implode('&', $parts);

        return self::http($url, $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE));
    }

    private static function decode(string $raw): array
    {
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new ShopeeError('Shopee trả về dữ liệu không đọc được: ' . mb_substr(strip_tags($raw), 0, 160));
        }
        if (!empty($data['error'])) {
            throw new ShopeeError(self::explain((string) $data['error'], (string) ($data['message'] ?? '')));
        }
        return $data;
    }

    private static function http(string $url, ?string $json): string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            ]);
            if ($json !== null) {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
            }
            $raw = off_session(static fn () => curl_exec($ch));
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                throw new ShopeeError('Không kết nối được tới Shopee: ' . $err);
            }
            return (string) $raw;
        }
        $ctx = stream_context_create(['http' => [
            'method' => $json === null ? 'GET' : 'POST',
            'header' => "Content-Type: application/json\r\n",
            'content' => $json ?? '',
            'timeout' => 30,
            'ignore_errors' => true,
        ]]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            throw new ShopeeError('Không kết nối được tới Shopee (PHP chưa bật curl).');
        }
        return $raw;
    }

    /** Dịch các lỗi hay gặp sang tiếng Việt dễ hiểu. */
    private static function explain(string $code, string $message): string
    {
        $hint = match (true) {
            str_contains($code, 'sign') || str_contains($message, 'sign') => 'Sai SHOPEE_PARTNER_ID / SHOPEE_PARTNER_KEY trong .env, hoặc đang dùng key test với SHOPEE_ENV=live (và ngược lại).',
            str_contains($code, 'invalid_access_token') || str_contains($code, 'invalid_acceess_token') => 'Token hết hạn, cần bấm "Kết nối lại".',
            str_contains($code, 'no_permission') || str_contains($message, 'permission') => 'App Shopee chưa được cấp quyền API này, hoặc shop chưa uỷ quyền (kết nối lại).',
            str_contains($code, 'ip_undeclared') || str_contains($code, 'ip_not') || str_contains(strtolower($message), 'ip address') => 'IP máy chủ 103.82.32.70 chưa có trong IP Whitelist của app trên open.shopee.com.',
            str_contains($code, 'invalid_partner') || str_contains($message, 'partner') => 'Partner ID không đúng hoặc app chưa được duyệt (Live).',
            default => '',
        };
        return trim("Shopee báo lỗi {$code}: {$message}" . ($hint ? " — {$hint}" : ''));
    }

    // ------------------------------------------------------------------ Token

    /**
     * Xử lý Shopee chuyển về sau khi chủ shop cấp quyền.
     * @return list<int> các shop_id đã lưu
     */
    public static function handleCallback(string $code, int $shopId, int $mainAccountId = 0): array
    {
        $body = ['code' => $code, 'partner_id' => self::partnerId()];
        if ($shopId > 0) {
            $body['shop_id'] = $shopId;
        } elseif ($mainAccountId > 0) {
            $body['main_account_id'] = $mainAccountId;
        } else {
            throw new ShopeeError('Shopee không gửi về mã shop.');
        }
        $res = self::call('/api/v2/auth/token/get', [], null, $body);
        $ids = $shopId > 0 ? [$shopId] : array_map('intval', $res['shop_id_list'] ?? []);
        if (!$ids) {
            throw new ShopeeError('Tài khoản này không có shop nào được cấp quyền.');
        }
        foreach ($ids as $id) {
            self::saveToken($id, $res);
            try {
                $shop = self::shop($id);
                $info = self::call('/api/v2/shop/get_shop_info', [], $shop);
                self::db()->prepare('UPDATE shopee_shops SET shop_name = ?, region = ?, last_error = NULL WHERE shop_id = ?')
                    ->execute([(string) ($info['shop_name'] ?? ''), (string) ($info['region'] ?? ''), $id]);
            } catch (ShopeeError $e) {
                self::setError($id, $e->getMessage());
            }
        }
        return $ids;
    }

    private static function saveToken(int $shopId, array $res): void
    {
        $access = (string) ($res['access_token'] ?? '');
        $refresh = (string) ($res['refresh_token'] ?? '');
        if ($access === '' || $refresh === '') {
            throw new ShopeeError('Shopee không trả về token.');
        }
        $exp = time() + (int) ($res['expire_in'] ?? 14400);
        self::db()->prepare('INSERT INTO shopee_shops (shop_id, access_token, refresh_token, token_expires_at, refresh_expires_at)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE access_token = VALUES(access_token), refresh_token = VALUES(refresh_token),
                    token_expires_at = VALUES(token_expires_at), refresh_expires_at = VALUES(refresh_expires_at), last_error = NULL')
            ->execute([$shopId, $access, $refresh, $exp, time() + 30 * 86400]);
    }

    /** Trả về dòng shop có access_token còn hạn (tự làm mới nếu sắp hết). */
    public static function freshShop(int $shopId, bool $force = false): array
    {
        $shop = self::shop($shopId) ?? throw new ShopeeError('Không tìm thấy shop ' . $shopId);
        if (!$force && (int) $shop['token_expires_at'] > time() + 600) {
            return $shop;
        }
        try {
            $res = self::call('/api/v2/auth/access_token/get', [], null, [
                'refresh_token' => $shop['refresh_token'],
                'partner_id' => self::partnerId(),
                'shop_id' => $shopId,
            ]);
        } catch (ShopeeError $e) {
            self::setError($shopId, 'Không làm mới được token, cần bấm "Kết nối lại". ' . $e->getMessage());
            throw $e;
        }
        self::saveToken($shopId, $res);
        return self::shop($shopId);
    }


    // ------------------------------------------------------------------ Đồng bộ

    /**
     * Đồng bộ đơn hàng + SKU/tồn kho + tiền về ví của 1 shop (giống TikTok Shop). Dừng an toàn khi gần hết
     * $budget giây; lần sau chạy tiếp từ chỗ dừng.
     * @return array{orders:int, products:int, finance:int, done:bool}
     */
    public static function sync(int $shopId, int $budget = 100): array
    {
        $deadline = time() + $budget;
        $shop = self::freshShop($shopId);
        try {
            [$orders, $done] = self::syncOrders($shop, $deadline);
            $products = 0;
            if ((int) $shop['products_synced_at'] > time() - 1800) {
                // SKU vừa cập nhật trong 30 phút: bỏ qua để dồn thời gian cho đơn và tiền về ví.
            } elseif (time() < $deadline - 10) {
                [$products, $pDone] = self::syncProducts($shop, $deadline);
                $done = $done && $pDone;
            } else {
                $done = false;
            }
            self::setError($shopId, null);
        } catch (ShopeeError $e) {
            self::setError($shopId, $e->getMessage());
            throw $e;
        }
        // Tiền về ví: lỗi (VD app chưa có quyền Payment) không làm hỏng đồng bộ đơn, chỉ ghi lại để trang báo.
        $fin = 0;
        if ($done && time() < $deadline - 8) {
            try {
                [$fin, $fDone] = self::syncFinance($shop, min($deadline, time() + 150));
                $done = $fDone;
            } catch (ShopeeError $e) {
                self::finState($shopId, ['last_error' => $e->getMessage()]);
            }
        }
        return ['orders' => $orders, 'products' => $products, 'finance' => $fin, 'done' => $done];
    }

    /**
     * Đơn theo update_time, từng khoảng 6 giờ, lưu mốc sau mỗi khoảng:
     * bị ngắt giữa chừng thì lần sau chạy tiếp từ mốc đó.
     * @return array{0:int,1:bool}
     */
    private static function syncOrders(array $shop, int $deadline): array
    {
        $shopId = (int) $shop['shop_id'];
        $now = time();
        $from = (int) $shop['orders_synced_to'] > 0
            ? (int) $shop['orders_synced_to'] - 600 // lùi 10 phút cho chắc không sót đơn
            : $now - self::FIRST_SYNC_DAYS * 86400;
        $mark = self::db()->prepare('UPDATE shopee_shops SET orders_synced_to = ? WHERE shop_id = ?');
        $count = 0;
        while ($from < $now) {
            if (time() > $deadline - 5) {
                return [$count, false];
            }
            $to = min($from + self::SYNC_WINDOW, $now);
            $cursor = '';
            do {
                $res = self::call('/api/v2/order/get_order_list', [
                    'time_range_field' => 'update_time',
                    'time_from' => $from,
                    'time_to' => $to,
                    'page_size' => 100,
                    'cursor' => $cursor,
                ], $shop);
                $r = $res['response'] ?? [];
                $sns = array_column($r['order_list'] ?? [], 'order_sn');
                foreach (array_chunk($sns, 50) as $chunk) {
                    $count += self::saveOrders($shopId, $chunk, $shop);
                }
                $cursor = (string) ($r['next_cursor'] ?? '');
                $more = !empty($r['more']) && $cursor !== '';
            } while ($more && time() < $deadline - 5);
            if ($more) {
                return [$count, false]; // hết giờ giữa chừng: lần sau làm lại khoảng này
            }
            $mark->execute([$to + 600, $shopId]); // +600 bù cho phần lùi 10 phút
            $from = $to;
        }
        $mark->execute([$now, $shopId]);
        return [$count, true];
    }

    /** Lý do huỷ của đơn đã huỷ (trang Lợi nhuận). */
    public static function cancelReasons(int $shopId, int $deadline): int
    {
        $shop = self::freshShop($shopId);
        return ProfitRadar::fillCancel('shopee_orders', 'order_sn', $shopId, $deadline, static function (array $ids) use ($shop): array {
            $d = self::call('/api/v2/order/get_order_detail', ['order_sn_list' => implode(',', $ids), 'response_optional_fields' => 'cancel_by,cancel_reason,buyer_cancel_reason'], $shop);
            $out = [];
            foreach ($d['response']['order_list'] ?? [] as $o) {
                $out[(string) ($o['order_sn'] ?? '')] = [(string) ($o['cancel_by'] ?? ''), (string) (($o['buyer_cancel_reason'] ?? '') ?: ($o['cancel_reason'] ?? ''))];
            }
            return $out;
        });
    }

    private static function saveOrders(int $shopId, array $sns, array $shop): int
    {
        $res = self::call('/api/v2/order/get_order_detail', [
            'order_sn_list' => implode(',', $sns),
            'response_optional_fields' => 'buyer_username,total_amount,item_list,pay_time,shipping_carrier,package_list,fulfillment_flag',
        ], $shop);
        $st = self::db()->prepare('INSERT INTO shopee_orders
                (shop_id, order_sn, order_status, total_amount, currency, buyer_username, shipping_carrier, item_count, items_json, create_time, update_time, pay_time, items_value)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE order_status = VALUES(order_status), total_amount = VALUES(total_amount),
                    currency = VALUES(currency), buyer_username = VALUES(buyer_username), shipping_carrier = VALUES(shipping_carrier),
                    item_count = VALUES(item_count), items_json = VALUES(items_json), update_time = VALUES(update_time), pay_time = VALUES(pay_time),
                    items_value = VALUES(items_value)');
        $n = 0;
        foreach ($res['response']['order_list'] ?? [] as $o) {
            if (empty($o['order_sn'])) {
                continue;
            }
            $items = array_map(static fn (array $i) => [
                'product_id' => (string) ($i['item_id'] ?? ''),
                'sku_id' => (string) (($i['model_id'] ?? 0) ?: ($i['item_id'] ?? '')),
                'name' => (string) ($i['item_name'] ?? ''),
                'model' => (string) ($i['model_name'] ?? ''),
                'sku' => (string) (($i['model_sku'] ?? '') ?: ($i['item_sku'] ?? '')),
                'qty' => max(1, (int) ($i['model_quantity_purchased'] ?? 1)),
                'price' => (float) (($i['model_discounted_price'] ?? 0) ?: ($i['model_original_price'] ?? 0)),
            ], $o['item_list'] ?? []);
            $json = json_encode($items, JSON_UNESCAPED_UNICODE);
            $st->execute([
                $shopId, (string) $o['order_sn'], (string) ($o['order_status'] ?? ''),
                (float) ($o['total_amount'] ?? 0), (string) ($o['currency'] ?? 'VND'),
                mb_substr((string) ($o['buyer_username'] ?? ''), 0, 120), mb_substr((string) ($o['shipping_carrier'] ?? ''), 0, 120),
                array_sum(array_column($items, 'qty')), $json,
                (int) ($o['create_time'] ?? 0), (int) ($o['update_time'] ?? 0), (int) ($o['pay_time'] ?? 0), Metrics::orderValue($json ?: ''),
            ]);
            ShipPrint::remember('shopee', (string) $shopId, $o);
            $n++;
        }
        return $n;
    }

    /** Mã đơn đặt trong [a, b). @return list<string> */
    private static function idsCreated(array $shop, int $a, int $b): array
    {
        $ids = [];
        $cursor = '';
        do {
            $r = self::call('/api/v2/order/get_order_list', ['time_range_field' => 'create_time', 'time_from' => $a, 'time_to' => $b - 1, 'page_size' => 100, 'cursor' => $cursor], $shop)['response'] ?? [];
            $ids = array_merge($ids, array_map('strval', array_column($r['order_list'] ?? [], 'order_sn')));
            $cursor = (string) ($r['next_cursor'] ?? '');
        } while (!empty($r['more']) && $cursor !== '');
        return array_values(array_unique($ids));
    }

    /** Trong các mã này, mã nào CRM chưa có. @param list<string> $ids @return list<string> */
    private static function missing(int $shopId, array $ids): array
    {
        $have = [];
        foreach (array_chunk($ids, 200) as $c) {
            $st = self::db()->prepare('SELECT order_sn FROM shopee_orders WHERE shop_id = ? AND order_sn IN (' . implode(',', array_fill(0, count($c), '?')) . ')');
            $st->execute([$shopId, ...$c]);
            $have = array_merge($have, $st->fetchAll(PDO::FETCH_COLUMN));
        }
        return array_values(array_diff($ids, $have));
    }

    /**
     * Tự đối chiếu với Shopee (mỗi giờ 1 lần, giống TikTok): 7 ngày qua + hôm nay, đơn Shopee có mà CRM thiếu thì tải bù;
     * vẫn thiếu thì báo admin. Kết quả lưu ka_settings sp_check (trang Shopee hiện).
     */
    public static function selfCheck(array $shop, int $deadline, bool $force = false): array
    {
        $shopId = (int) $shop['shop_id'];
        $state = self::checkState();
        $st = $state[$shopId] ?? [];
        if (!$force && (int) ($st['at'] ?? 0) > time() - 3600) {
            return $st;
        }
        $upTo = min(time(), (int) $shop['orders_synced_to']) - 900;
        $days = [];
        $bad = [];
        for ($i = 0; $i <= 7 && time() < $deadline - 5; $i++) {
            $a = strtotime('today') - $i * 86400;
            $b = min($a + 86400, $upTo);
            if ($b <= $a) {
                continue;
            }
            $ids = self::idsCreated($shop, $a, $b);
            $miss = self::missing($shopId, $ids);
            $fixed = 0;
            foreach (array_chunk($miss, 50) as $chunk) {
                $fixed += self::saveOrders($shopId, $chunk, $shop);
            }
            $left = $miss ? count(self::missing($shopId, $miss)) : 0;
            $day = date('Y-m-d', $a);
            $days[$day] = ['shopee' => count($ids), 'crm' => count($ids) - $left, 'fixed' => $fixed];
            if ($left) {
                $bad[] = $day . ' (Shopee ' . count($ids) . ', CRM ' . (count($ids) - $left) . ')';
            }
        }
        $st = ['at' => time(), 'days' => $days, 'bad' => $bad, 'notified' => $st['notified'] ?? ''];
        if ($bad && $st['notified'] !== date('Y-m-d')) {
            foreach (array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin') as $u) {
                Notify::send($u['username'], 'bell', 'Shopee: số đơn CRM chưa khớp Shopee ngày ' . implode(', ', $bad) . '. App sẽ tự tải lại lần sau.', url('shopee'));
            }
            $st['notified'] = date('Y-m-d');
        }
        $state[$shopId] = $st;
        Settings::set('sp_check', json_encode($state));
        return $st;
    }

    /** Kết quả tự đối chiếu gần nhất của các shop. */
    public static function checkState(): array
    {
        return json_decode((string) Settings::get('sp_check', ''), true) ?: [];
    }

    /** Lấy dần đơn cũ (trước 30 ngày của lần đồng bộ đầu), mỗi bước 1 ngày, nhớ mốc sau mỗi ngày. Trả về số đơn thêm. */
    public static function backfillOrders(array $shop, int $deadline): int
    {
        $shopId = (int) $shop['shop_id'];
        $key = 'sp_back_' . $shopId;
        $at = (int) Settings::get($key, '0') ?: strtotime('today') - (self::FIRST_SYNC_DAYS - 2) * 86400;
        $stop = strtotime((string) $shop['connected_at']) - self::HISTORY_DAYS * 86400;
        $n = 0;
        while ($at > $stop && time() < $deadline - 10) {
            foreach (array_chunk(self::missing($shopId, self::idsCreated($shop, $at - 86400, $at)), 50) as $chunk) {
                $n += self::saveOrders($shopId, $chunk, $shop);
            }
            $at -= 86400;
            Settings::set($key, (string) $at);
        }
        return $n;
    }

    /** Đơn đã về đủ từ mốc này; 'done' = đã lấy hết phần đơn cũ cần lấy. @return array{from:int,done:bool} */
    public static function history(array $shop): array
    {
        $at = (int) Settings::get('sp_back_' . (int) $shop['shop_id'], '0') ?: strtotime('today') - (self::FIRST_SYNC_DAYS - 2) * 86400;
        return ['from' => $at, 'done' => $at <= strtotime((string) $shop['connected_at']) - self::HISTORY_DAYS * 86400];
    }

    /** Mọi đơn đang chờ giao / chờ ĐVVC lấy đặt trong 30 ngày (trang In đơn sàn). @return array{0:list<string>,1:bool} */
    public static function openOrders(int $shopId, int $deadline): array
    {
        $shop = self::freshShop($shopId);
        $ids = [];
        foreach (['READY_TO_SHIP', 'PROCESSED'] as $status) {
            foreach ([0, 1] as $w) { // Shopee chỉ cho hỏi mỗi lần tối đa 15 ngày
                $to = time() - $w * self::ORDER_WINDOW;
                $cursor = '';
                do {
                    if (time() > $deadline) {
                        return [$ids, false];
                    }
                    $r = self::call('/api/v2/order/get_order_list', ['time_range_field' => 'create_time', 'time_from' => $to - self::ORDER_WINDOW + 1, 'time_to' => $to, 'page_size' => 100, 'cursor' => $cursor, 'order_status' => $status], $shop)['response'] ?? [];
                    $sns = array_map('strval', array_column($r['order_list'] ?? [], 'order_sn'));
                    foreach (array_chunk($sns, 50) as $chunk) {
                        self::saveOrders($shopId, $chunk, $shop);
                    }
                    $ids = array_merge($ids, $sns);
                    $cursor = (string) ($r['next_cursor'] ?? '');
                } while (!empty($r['more']) && $cursor !== '');
            }
        }
        return [$ids, true];
    }

    /** Tải lại đúng các đơn này (tối đa 50). */
    public static function reloadOrders(int $shopId, array $sns): int
    {
        return self::saveOrders($shopId, $sns, self::freshShop($shopId));
    }

    /** Tải lại ngay sản phẩm, tồn, giá của 1 shop (nút "Tải lại từ sàn"). */
    public static function refreshProducts(int $shopId): int
    {
        return self::syncProducts(self::freshShop($shopId), time() + 90)[0];
    }

    /** SKU = phân loại (model) của sản phẩm; sản phẩm không có phân loại thì chính nó là 1 SKU. @return array{0:int,1:bool} */
    private static function syncProducts(array $shop, int $deadline): array
    {
        $shopId = (int) $shop['shop_id'];
        $offset = 0;
        $count = 0;
        $st = self::db()->prepare('INSERT INTO shopee_products
                (shop_id, sku_id, item_id, model_id, title, seller_sku, variant, product_status, price, original_price, currency, stock, image_url, update_time)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE item_id = VALUES(item_id), model_id = VALUES(model_id), title = VALUES(title), seller_sku = VALUES(seller_sku),
                    variant = IF(VALUES(variant) <> \'\', VALUES(variant), variant), product_status = VALUES(product_status), price = VALUES(price), original_price = VALUES(original_price),
                    currency = VALUES(currency), stock = VALUES(stock), image_url = VALUES(image_url), update_time = VALUES(update_time)');
        do {
            $res = self::call('/api/v2/product/get_item_list', [
                'offset' => $offset,
                'page_size' => 100,
                'item_status' => ['NORMAL', 'UNLIST', 'BANNED'],
            ], $shop);
            $r = $res['response'] ?? [];
            $ids = array_column($r['item'] ?? [], 'item_id');
            foreach (array_chunk($ids, 50) as $chunk) {
                $info = self::call('/api/v2/product/get_item_base_info', ['item_id_list' => implode(',', $chunk)], $shop);
                foreach ($info['response']['item_list'] ?? [] as $it) {
                    $itemId = (int) ($it['item_id'] ?? 0);
                    if (!$itemId) {
                        continue;
                    }
                    $title = mb_substr((string) ($it['item_name'] ?? ''), 0, 255);
                    $status = (string) ($it['item_status'] ?? '');
                    $img = mb_substr((string) ($it['image']['image_url_list'][0] ?? ''), 0, 500);
                    $models = [];
                    if (!empty($it['has_model'])) {
                        $ml = self::call('/api/v2/product/get_model_list', ['item_id' => $itemId], $shop)['response'] ?? [];
                        $tiers = $ml['tier_variation'] ?? [];
                        foreach ($ml['model'] ?? [] as $m) {
                            $names = [];
                            foreach (($m['tier_index'] ?? []) as $ti => $oi) {
                                $names[] = (string) ($tiers[$ti]['option_list'][$oi]['option'] ?? '');
                            }
                            $models[] = ['model_id' => (int) ($m['model_id'] ?? 0), 'sku' => (string) ($m['model_sku'] ?? ''),
                                'variant' => implode(' / ', array_filter($names)), 'price' => $m['price_info'][0]['current_price'] ?? null, 'original' => $m['price_info'][0]['original_price'] ?? null,
                                'stock' => $m['stock_info_v2']['summary_info']['total_available_stock'] ?? null];
                        }
                    }
                    if (!$models) {
                        $models[] = ['model_id' => 0, 'sku' => (string) ($it['item_sku'] ?? ''), 'variant' => '',
                            'price' => $it['price_info'][0]['current_price'] ?? null, 'original' => $it['price_info'][0]['original_price'] ?? null,
                            'stock' => $it['stock_info_v2']['summary_info']['total_available_stock'] ?? null];
                    }
                    foreach ($models as $m) {
                        $st->execute([$shopId, (string) ($m['model_id'] ?: $itemId), $itemId, $m['model_id'], $title,
                            mb_substr(trim($m['sku']), 0, 120), mb_substr($m['variant'], 0, 255), $status,
                            $m['price'] === null ? null : (float) $m['price'], $m['original'] === null ? null : (float) $m['original'], (string) ($it['price_info'][0]['currency'] ?? 'VND'),
                            $m['stock'] === null ? null : (int) $m['stock'], $img, (int) ($it['update_time'] ?? 0)]);
                        $count++;
                    }
                }
            }
            $more = !empty($r['has_next_page']);
            $offset = (int) ($r['next_offset'] ?? ($offset + 100));
        } while ($more && time() < $deadline - 5);
        if (!$more) {
            self::db()->prepare('UPDATE shopee_shops SET products_synced_at = ? WHERE shop_id = ?')->execute([time(), $shopId]);
            try {
                self::importProducts(); // SKU mới trên Shopee => tự có trong Sản phẩm / SKU
            } catch (Throwable $e) {
                error_log('Shopee importProducts: ' . $e->getMessage());
            }
        }
        return [$count, !$more];
    }

    // ------------------------------------------------------------------ Tài chính (tiền về ví)

    /** @return array{synced_at:int,last_error:?string} */
    public static function finance(int $shopId): array
    {
        $st = self::db()->prepare('SELECT * FROM shopee_finance_state WHERE shop_id = ?');
        $st->execute([$shopId]);
        $r = $st->fetch() ?: [];
        return ['synced_at' => (int) ($r['synced_at'] ?? 0), 'last_error' => $r['last_error'] ?? null];
    }

    private static function finState(int $shopId, array $set): void
    {
        $row = array_merge(self::finance($shopId), $set);
        self::db()->prepare('REPLACE INTO shopee_finance_state (shop_id, synced_at, last_error) VALUES (?, ?, ?)')
            ->execute([$shopId, $row['synced_at'], $row['last_error']]);
    }

    /**
     * Tiền về ví từng đơn (Payment API get_escrow_detail_batch, 50 đơn/lần) cho đơn 90 ngày gần nhất, mới nhất trước:
     * đơn chưa có số, đơn đang ước tính mà đã hoàn thành, và số ước tính cũ hơn 6 giờ.
     * @return array{0:int,1:bool}
     */
    public static function syncFinance(array $shop, int $deadline): array
    {
        $shopId = (int) $shop['shop_id'];
        $db = self::db();
        $st = $db->prepare("SELECT o.order_sn, o.order_status, o.create_time FROM shopee_orders o
            LEFT JOIN shopee_settlements s ON s.shop_id = o.shop_id AND s.order_sn = o.order_sn
            WHERE o.shop_id = ? AND o.create_time >= ? AND o.order_status NOT IN ('UNPAID', 'CANCELLED', 'IN_CANCEL')
              AND (s.order_sn IS NULL OR (s.status <> 'SETTLED' AND (o.order_status = 'COMPLETED' OR s.updated_at < NOW() - INTERVAL 6 HOUR)))
            ORDER BY o.create_time DESC LIMIT 5000");
        $st->execute([$shopId, time() - self::HISTORY_DAYS * 86400]);
        $rows = $st->fetchAll();
        $n = 0;
        foreach (array_chunk($rows, 50) as $chunk) {
            if (time() > $deadline - 5) {
                return [$n, false];
            }
            $meta = array_column($chunk, null, 'order_sn');
            $res = self::call('/api/v2/payment/get_escrow_detail_batch', [], $shop, ['order_sn_list' => array_map('strval', array_keys($meta))]);
            $list = $res['response'] ?? [];
            $list = isset($list['order_income_list']) ? $list['order_income_list'] : $list;
            foreach ((array) $list as $row) {
                $d = $row['escrow_detail'] ?? $row;
                $sn = (string) ($d['order_sn'] ?? '');
                if ($sn === '' || !isset($meta[$sn])) {
                    continue;
                }
                $n += self::saveSettlement($shopId, $d, $meta[$sn]);
            }
            self::finState($shopId, ['last_error' => null]); // gọi được API => xoá lỗi cũ
        }
        self::finState($shopId, ['synced_at' => time(), 'last_error' => null]);
        return [$n, true];
    }

    private static function saveSettlement(int $shopId, array $d, array $order): int
    {
        $inc = $d['order_income'] ?? [];
        if (!$inc) {
            return 0;
        }
        $num = static fn ($v): float => (float) (is_numeric($v) ? $v : 0);
        $fee = 0.0;
        foreach (['commission_fee', 'service_fee', 'seller_transaction_fee', 'credit_card_transaction_fee', 'campaign_fee',
            'seller_order_processing_fee', 'fbs_fee', 'withholding_tax', 'withholding_vat_tax', 'withholding_pit_tax', 'withholding_cit_tax'] as $k) {
            $fee += abs($num($inc[$k] ?? 0));
        }
        // Phí vận chuyển người bán chịu = phí thực tế − Shopee trợ giá − khách trả; cộng phí trả hàng nếu có.
        $ship = max(0.0, $num($inc['actual_shipping_fee'] ?? 0) - $num($inc['shopee_shipping_rebate'] ?? 0) - $num($inc['buyer_paid_shipping_fee'] ?? 0)
            - $num($inc['shipping_fee_discount_from_3pl'] ?? 0)) + abs($num($inc['reverse_shipping_fee'] ?? 0)) + abs($num($inc['final_return_to_seller_shipping_fee'] ?? 0));
        $escrow = isset($inc['escrow_amount_after_adjustment']) && is_numeric($inc['escrow_amount_after_adjustment'])
            ? (float) $inc['escrow_amount_after_adjustment'] : $num($inc['escrow_amount'] ?? 0);
        $revenue = $num($inc['buyer_total_amount'] ?? ($d['buyer_payment_info']['buyer_total_amount'] ?? 0));
        $settled = (string) $order['order_status'] === 'COMPLETED';
        self::db()->prepare('INSERT INTO shopee_settlements (shop_id, order_sn, status, revenue, fee_tax, affiliate, shipping, settlement, currency, order_create_time)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), revenue = VALUES(revenue), fee_tax = VALUES(fee_tax),
                affiliate = VALUES(affiliate), shipping = VALUES(shipping), settlement = VALUES(settlement), currency = VALUES(currency),
                order_create_time = VALUES(order_create_time), updated_at = NOW()')
            ->execute([$shopId, (string) $order['order_sn'], $settled ? 'SETTLED' : 'UNSETTLED', $revenue, $fee,
                abs($num($inc['order_ams_commission_fee'] ?? 0)), $ship, $escrow, 'VND', (int) $order['create_time']]);
        return 1;
    }

    // ------------------------------------------------------------------ Đưa SKU Shopee vào danh mục Sản phẩm / SKU

    /**
     * Thêm mọi SKU Shopee (trừ SKU đã xoá) vào ka_products. Không ghi đè dữ liệu đã nhập: SKU đã có (khớp Mã SKU,
     * Mã SKU TikTok hoặc Mã SKU Shopee) chỉ được điền thêm Mã SKU Shopee / Giá bán lẻ nếu đang trống. Giá vốn để trống.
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
            throw new ShopeeError('Chưa kết nối được cơ sở dữ liệu.');
        }
        self::db();
        $table = Records::def('products')['table'];
        $map = [];
        foreach ($pdo->query("SELECT id, sku, tiktok_sku, shopee_sku, price FROM $table")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            foreach ([$r['shopee_sku'], $r['sku'], $r['tiktok_sku']] as $k) {
                $k = mb_strtolower(trim((string) $k));
                if ($k !== '' && !isset($map[$k])) {
                    $map[$k] = $r;
                }
            }
        }
        $rows = $pdo->query("SELECT sku_id, item_id, title, seller_sku, product_status, price FROM shopee_products
            WHERE product_status NOT IN ('DELETED', 'SELLER_DELETE', 'SHOPEE_DELETE') ORDER BY title, seller_sku")->fetchAll(PDO::FETCH_ASSOC);
        $perItem = [];
        foreach ($rows as $r) {
            $perItem[$r['item_id']] = ($perItem[$r['item_id']] ?? 0) + 1;
        }
        $ins = $pdo->prepare("INSERT INTO $table (sku, name, brand, unit, price, cost, min_stock, shopee_sku, status, description, created_by)
            VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?)");
        $by = Perm::me()['username'] ?: 'shopee-sync';
        $out = ['created' => 0, 'linked' => 0, 'existing' => 0];
        foreach ($rows as $r) {
            $key = trim((string) $r['seller_sku']) !== '' ? trim((string) $r['seller_sku']) : (string) $r['sku_id'];
            $lk = mb_strtolower($key);
            $price = $r['price'] !== null ? (int) round((float) $r['price']) : null;
            if (isset($map[$lk])) {
                $ex = $map[$lk];
                $sets = $args = [];
                if (trim((string) $ex['shopee_sku']) === '') {
                    $sets[] = 'shopee_sku = ?';
                    $args[] = $key;
                }
                if ($ex['price'] === null && $price !== null) {
                    $sets[] = 'price = ?';
                    $args[] = $price;
                }
                if ($sets) {
                    $pdo->prepare("UPDATE $table SET " . implode(', ', $sets) . ' WHERE id = ?')->execute([...$args, $ex['id']]);
                    $map[$lk]['shopee_sku'] = $ex['shopee_sku'] ?: $key;
                    $map[$lk]['price'] = $ex['price'] ?? $price;
                    Records::log('sua', 'products', (int) $ex['id'], 'Nối sản phẩm "' . $ex['sku'] . '" với SKU Shopee ' . $key);
                    $out['linked']++;
                } else {
                    $out['existing']++;
                }
                continue;
            }
            $title = trim((string) $r['title']) !== '' ? trim((string) $r['title']) : $key;
            $name = ($perItem[$r['item_id']] ?? 1) > 1 ? $title . ' – ' . $key : $title; // đuôi " – mã" = SKU nhiều phân loại
            $ins->execute([mb_substr($key, 0, 255), mb_substr($name, 0, 255), self::guessBrand($title), 'Hộp', $price, 10, mb_substr($key, 0, 255),
                $r['product_status'] === 'NORMAL' ? 'Đang bán' : 'Ngừng', 'Đồng bộ từ Shopee (sản phẩm ' . $r['item_id'] . ', SKU ' . $r['sku_id'] . ').', $by]);
            $id = (int) $pdo->lastInsertId();
            $map[$lk] = ['id' => $id, 'sku' => $key, 'tiktok_sku' => '', 'shopee_sku' => $key, 'price' => $price];
            Records::log('tao', 'products', $id, 'Tạo sản phẩm "' . $name . '" từ Shopee');
            $out['created']++;
        }
        try {
            CostRules::apply(); // SKU bông mới => tự có giá vốn theo quy cách
        } catch (Throwable $e) {
            error_log('CostRules: ' . $e->getMessage());
        }
        return $out;
    }

    private static function guessBrand(string $title): ?string
    {
        $t = mb_strtolower($title);
        foreach (['Q.P Cosmétique' => ['q.p', 'qp cosm'], 'ALAN Farm' => ['alan farm', 'alanfarm'], 'Vua Mực' => ['vua mực', 'vua muc'],
            'KINGALAN Home' => ['kingalan home', 'king alan home']] as $brand => $keys) {
            foreach ($keys as $k) {
                if (str_contains($t, $k)) {
                    return $brand;
                }
            }
        }
        return null;
    }

    // ------------------------------------------------------------------ Báo cáo cho trang CRM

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
            'orders_today' => (int) $q('SELECT COUNT(*) FROM shopee_orders WHERE create_time >= ?', [$today]),
            'revenue_today' => (float) $q("SELECT COALESCE(SUM(total_amount),0) FROM shopee_orders WHERE create_time >= ? AND order_status NOT IN ('CANCELLED','UNPAID')", [$today]),
            'revenue_30d' => (float) $q("SELECT COALESCE(SUM(total_amount),0) FROM shopee_orders WHERE create_time >= ? AND order_status NOT IN ('CANCELLED','UNPAID')", [$today - 29 * 86400]),
            'to_ship' => (int) $q("SELECT COUNT(*) FROM shopee_orders WHERE order_status IN ('READY_TO_SHIP','PROCESSED')"),
            'products' => (int) $q("SELECT COUNT(*) FROM shopee_products WHERE product_status = 'NORMAL'"),
            'low_stock' => (int) $q("SELECT COUNT(*) FROM shopee_products WHERE product_status = 'NORMAL' AND stock IS NOT NULL AND stock <= 10"),
        ];
    }

    public static function recentOrders(int $limit = 30): array
    {
        $st = self::db()->prepare('SELECT o.*, s.shop_name FROM shopee_orders o LEFT JOIN shopee_shops s USING (shop_id)
            ORDER BY o.create_time DESC LIMIT ' . max(1, min(200, $limit)));
        $st->execute();
        return $st->fetchAll();
    }

    public static function lowStock(int $limit = 15): array
    {
        $st = self::db()->prepare("SELECT p.*, s.shop_name FROM shopee_products p LEFT JOIN shopee_shops s USING (shop_id)
            WHERE p.product_status = 'NORMAL' AND p.stock IS NOT NULL ORDER BY p.stock ASC LIMIT " . max(1, min(100, $limit)));
        $st->execute();
        return $st->fetchAll();
    }

    /** Nhãn tiếng Việt cho trạng thái đơn Shopee: [nhãn, màu]. */
    public static function statusLabel(string $s): array
    {
        return match ($s) {
            'UNPAID' => ['Chờ thanh toán', 'warn'],
            'READY_TO_SHIP' => ['Chờ đóng gói', 'warn'],
            'PROCESSED' => ['Đã đóng gói', 'info'],
            'RETRY_SHIP' => ['Giao lại', 'warn'],
            'SHIPPED' => ['Đang giao', 'info'],
            'TO_CONFIRM_RECEIVE' => ['Đã giao', 'info'],
            'COMPLETED' => ['Hoàn thành', 'ok'],
            'IN_CANCEL' => ['Đang huỷ', 'bad'],
            'CANCELLED' => ['Đã huỷ', 'bad'],
            'TO_RETURN' => ['Trả hàng', 'bad'],
            default => [$s, 'info'],
        };
    }
}

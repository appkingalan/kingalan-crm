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
    /** Lần đồng bộ đầu tiên lấy đơn của bao nhiêu ngày gần nhất. */
    private const FIRST_SYNC_DAYS = 30;

    private static bool $tablesReady = false;

    public static function configured(): bool
    {
        return self::partnerId() > 0 && (string) env('SHOPEE_PARTNER_KEY', '') !== '';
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
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_products (
                shop_id BIGINT UNSIGNED NOT NULL,
                item_id BIGINT UNSIGNED NOT NULL,
                item_name VARCHAR(255) NOT NULL DEFAULT \'\',
                item_sku VARCHAR(120) NOT NULL DEFAULT \'\',
                item_status VARCHAR(30) NOT NULL DEFAULT \'\',
                price DECIMAL(15,2) NULL,
                stock INT NULL,
                has_model TINYINT(1) NOT NULL DEFAULT 0,
                image_url VARCHAR(500) NOT NULL DEFAULT \'\',
                update_time INT UNSIGNED NOT NULL DEFAULT 0,
                synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, item_id),
                KEY idx_stock (stock)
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
    private static function call(string $path, array $query = [], ?array $shop = null, ?array $body = null): array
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

        $raw = self::http($url, $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE));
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
            $raw = curl_exec($ch);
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
     * Đồng bộ đơn hàng + sản phẩm của 1 shop. Dừng an toàn khi gần hết $budget giây;
     * lần sau sẽ chạy tiếp từ chỗ dừng.
     * @return array{orders:int, products:int, done:bool}
     */
    public static function sync(int $shopId, int $budget = 100): array
    {
        $deadline = time() + $budget;
        $shop = self::freshShop($shopId);
        try {
            [$orders, $done] = self::syncOrders($shop, $deadline);
            $products = time() < $deadline - 10 ? self::syncProducts($shop, $deadline) : 0;
            self::setError($shopId, null);
        } catch (ShopeeError $e) {
            self::setError($shopId, $e->getMessage());
            throw $e;
        }
        return ['orders' => $orders, 'products' => $products, 'done' => $done];
    }

    /** @return array{0:int,1:bool} */
    private static function syncOrders(array $shop, int $deadline): array
    {
        $shopId = (int) $shop['shop_id'];
        $now = time();
        $from = (int) $shop['orders_synced_to'] > 0
            ? (int) $shop['orders_synced_to'] - 3600 // lùi 1 giờ cho chắc không sót đơn
            : $now - self::FIRST_SYNC_DAYS * 86400;
        $count = 0;
        while ($from < $now) {
            if (time() > $deadline - 5) {
                return [$count, false];
            }
            $to = min($from + self::ORDER_WINDOW - 60, $now);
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
                return [$count, false]; // hết giờ giữa chừng, lần sau làm lại cửa sổ này
            }
            self::db()->prepare('UPDATE shopee_shops SET orders_synced_to = ? WHERE shop_id = ?')->execute([$to, $shopId]);
            $from = $to;
        }
        return [$count, true];
    }

    private static function saveOrders(int $shopId, array $sns, array $shop): int
    {
        $res = self::call('/api/v2/order/get_order_detail', [
            'order_sn_list' => implode(',', $sns),
            'response_optional_fields' => 'buyer_username,total_amount,item_list,pay_time,shipping_carrier',
        ], $shop);
        $st = self::db()->prepare('INSERT INTO shopee_orders
                (shop_id, order_sn, order_status, total_amount, currency, buyer_username, shipping_carrier, item_count, items_json, create_time, update_time, pay_time)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE order_status = VALUES(order_status), total_amount = VALUES(total_amount),
                    currency = VALUES(currency), buyer_username = VALUES(buyer_username), shipping_carrier = VALUES(shipping_carrier),
                    item_count = VALUES(item_count), items_json = VALUES(items_json), update_time = VALUES(update_time), pay_time = VALUES(pay_time)');
        $n = 0;
        foreach ($res['response']['order_list'] ?? [] as $o) {
            $items = array_map(static fn(array $i) => [
                'item_id' => $i['item_id'] ?? null,
                'name' => $i['item_name'] ?? '',
                'sku' => ($i['model_sku'] ?? '') ?: ($i['item_sku'] ?? ''),
                'model' => $i['model_name'] ?? '',
                'qty' => (int) ($i['model_quantity_purchased'] ?? 0),
                'price' => (float) ($i['model_discounted_price'] ?? 0),
            ], $o['item_list'] ?? []);
            $st->execute([
                $shopId, (string) $o['order_sn'], (string) ($o['order_status'] ?? ''),
                (float) ($o['total_amount'] ?? 0), (string) ($o['currency'] ?? 'VND'),
                (string) ($o['buyer_username'] ?? ''), (string) ($o['shipping_carrier'] ?? ''),
                array_sum(array_column($items, 'qty')), json_encode($items, JSON_UNESCAPED_UNICODE),
                (int) ($o['create_time'] ?? 0), (int) ($o['update_time'] ?? 0), (int) ($o['pay_time'] ?? 0),
            ]);
            $n++;
        }
        return $n;
    }

    private static function syncProducts(array $shop, int $deadline): int
    {
        $shopId = (int) $shop['shop_id'];
        $offset = 0;
        $count = 0;
        do {
            $res = self::call('/api/v2/product/get_item_list', [
                'offset' => $offset,
                'page_size' => 100,
                'item_status' => ['NORMAL', 'UNLIST', 'BANNED'],
            ], $shop);
            $r = $res['response'] ?? [];
            $ids = array_column($r['item'] ?? [], 'item_id');
            foreach (array_chunk($ids, 50) as $chunk) {
                $count += self::saveProducts($shopId, $chunk, $shop);
            }
            $more = !empty($r['has_next_page']);
            $offset = (int) ($r['next_offset'] ?? ($offset + 100));
        } while ($more && time() < $deadline - 5);
        if (!$more) {
            self::db()->prepare('UPDATE shopee_shops SET products_synced_at = ? WHERE shop_id = ?')->execute([time(), $shopId]);
        }
        return $count;
    }

    private static function saveProducts(int $shopId, array $ids, array $shop): int
    {
        $res = self::call('/api/v2/product/get_item_base_info', ['item_id_list' => implode(',', $ids)], $shop);
        $st = self::db()->prepare('INSERT INTO shopee_products
                (shop_id, item_id, item_name, item_sku, item_status, price, stock, has_model, image_url, update_time)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE item_name = VALUES(item_name), item_sku = VALUES(item_sku), item_status = VALUES(item_status),
                    price = VALUES(price), stock = VALUES(stock), has_model = VALUES(has_model), image_url = VALUES(image_url),
                    update_time = VALUES(update_time)');
        $n = 0;
        foreach ($res['response']['item_list'] ?? [] as $it) {
            $price = $it['price_info'][0]['current_price'] ?? null;
            $stock = $it['stock_info_v2']['summary_info']['total_available_stock'] ?? null;
            $st->execute([
                $shopId, (int) $it['item_id'], mb_substr((string) ($it['item_name'] ?? ''), 0, 255),
                (string) ($it['item_sku'] ?? ''), (string) ($it['item_status'] ?? ''),
                $price === null ? null : (float) $price, $stock === null ? null : (int) $stock,
                !empty($it['has_model']) ? 1 : 0, (string) ($it['image']['image_url_list'][0] ?? ''),
                (int) ($it['update_time'] ?? 0),
            ]);
            $n++;
        }
        return $n;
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
            'products' => (int) $q("SELECT COUNT(*) FROM shopee_products WHERE item_status = 'NORMAL'"),
            'low_stock' => (int) $q("SELECT COUNT(*) FROM shopee_products WHERE item_status = 'NORMAL' AND stock IS NOT NULL AND stock <= 10"),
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
            WHERE p.item_status = 'NORMAL' AND p.stock IS NOT NULL ORDER BY p.stock ASC LIMIT " . max(1, min(100, $limit)));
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

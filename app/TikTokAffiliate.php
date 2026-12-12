<?php
declare(strict_types=1);

/**
 * TikTok Shop Affiliate (nhà sáng tạo KOL/KOC bán hàng cho shop), lấy thẳng từ TikTok Shop Open API:
 *   - Đơn affiliate từng SKU: POST /affiliate_seller/202410/orders/search (creator, video/live, hoa hồng ước tính/thực trả)
 *   - Yêu cầu mẫu thử:        POST /affiliate_seller/202508/sample_applications/search
 *   - Kế hoạch hợp tác riêng:  POST /affiliate_seller/202508/target_collaborations/search
 * Quyền cần tích trong Partner Center (app CRM): nhóm Affiliate (Read Seller Affiliate Collaboration, đơn affiliate),
 * rồi bấm "Kết nối thêm shop" để shop cấp quyền lại (TikTok cần ~20 phút để quyền mới có hiệu lực).
 * Chạy theo cron 10 phút (AutoSync), lưu MySQL; trang ?p=kol-koc chỉ đọc từ MySQL.
 */
final class TikTokAffiliate
{
    private const ORDERS = '/affiliate_seller/202410/orders/search';
    private const SAMPLES = '/affiliate_seller/202508/sample_applications/search';
    private const TARGETS = '/affiliate_seller/202508/target_collaborations/search';
    /** Lần đầu lấy bao nhiêu ngày (TikTok cho tối đa 3 tháng mỗi lần gọi). */
    private const BACKFILL_DAYS = 89;
    /** Quét lại 60 ngày mỗi 6 giờ để cập nhật trạng thái quyết toán / hoàn hàng; giữa các lần chỉ lấy 3 ngày gần nhất. */
    private const SWEEP_DAYS = 60;
    private const SWEEP_EVERY = 6 * 3600;
    private const RECENT_DAYS = 3;

    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = TikTokShop::db();
        if (!self::$ready) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_aff_orders (
                shop_id VARCHAR(40) NOT NULL,
                order_id VARCHAR(40) NOT NULL,
                sku_id VARCHAR(40) NOT NULL,
                creator VARCHAR(120) NOT NULL DEFAULT \'\',
                content_type VARCHAR(20) NOT NULL DEFAULT \'\',
                content_id VARCHAR(64) NOT NULL DEFAULT \'\',
                product_id VARCHAR(40) NOT NULL DEFAULT \'\',
                seller_sku VARCHAR(120) NOT NULL DEFAULT \'\',
                sku_name VARCHAR(255) NOT NULL DEFAULT \'\',
                quantity INT NOT NULL DEFAULT 0,
                price DECIMAL(15,2) NOT NULL DEFAULT 0,
                gmv DECIMAL(15,2) NOT NULL DEFAULT 0,
                rate DECIMAL(7,2) NULL,
                partner_rate DECIMAL(7,2) NULL,
                base_est DECIMAL(15,2) NOT NULL DEFAULT 0,
                comm_est DECIMAL(15,2) NOT NULL DEFAULT 0,
                partner_est DECIMAL(15,2) NOT NULL DEFAULT 0,
                base_act DECIMAL(15,2) NOT NULL DEFAULT 0,
                comm_act DECIMAL(15,2) NOT NULL DEFAULT 0,
                partner_act DECIMAL(15,2) NOT NULL DEFAULT 0,
                ads_act DECIMAL(15,2) NOT NULL DEFAULT 0,
                settlement VARCHAR(40) NOT NULL DEFAULT \'\',
                returned TINYINT NOT NULL DEFAULT 0,
                open_collab_id VARCHAR(40) NOT NULL DEFAULT \'\',
                target_collab_id VARCHAR(40) NOT NULL DEFAULT \'\',
                campaign_id VARCHAR(40) NOT NULL DEFAULT \'\',
                currency VARCHAR(8) NOT NULL DEFAULT \'VND\',
                create_time INT UNSIGNED NOT NULL DEFAULT 0,
                delivery_time INT UNSIGNED NOT NULL DEFAULT 0,
                synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, order_id, sku_id),
                KEY idx_ct (create_time),
                KEY idx_creator (creator, create_time),
                KEY idx_content (content_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_aff_samples (
                shop_id VARCHAR(40) NOT NULL,
                id VARCHAR(40) NOT NULL,
                status VARCHAR(40) NOT NULL DEFAULT \'\',
                creator VARCHAR(120) NOT NULL DEFAULT \'\',
                nickname VARCHAR(190) NOT NULL DEFAULT \'\',
                followers INT UNSIGNED NULL,
                creator_gmv DECIMAL(15,2) NULL,
                content_count INT UNSIGNED NULL,
                product_id VARCHAR(40) NOT NULL DEFAULT \'\',
                product_title VARCHAR(255) NOT NULL DEFAULT \'\',
                sku_name VARCHAR(255) NOT NULL DEFAULT \'\',
                rate DECIMAL(7,2) NULL,
                order_id VARCHAR(40) NOT NULL DEFAULT \'\',
                fulfillment VARCHAR(20) NOT NULL DEFAULT \'\',
                tracking VARCHAR(80) NOT NULL DEFAULT \'\',
                partner_name VARCHAR(190) NOT NULL DEFAULT \'\',
                approvable TINYINT NULL,
                why_not VARCHAR(255) NOT NULL DEFAULT \'\',
                approve_by INT UNSIGNED NOT NULL DEFAULT 0,
                ship_by INT UNSIGNED NOT NULL DEFAULT 0,
                first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, id),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            // Thêm cột cho bảng đã có (dữ liệu đồng bộ lại được, chỉ thêm cột, không xoá gì)
            foreach (['approvable' => 'TINYINT NULL AFTER partner_name', 'why_not' => "VARCHAR(255) NOT NULL DEFAULT '' AFTER approvable"] as $col => $def) {
                $has = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tiktok_aff_samples' AND COLUMN_NAME = '$col'")->fetchColumn();
                if (!(int) $has) {
                    $pdo->exec("ALTER TABLE tiktok_aff_samples ADD COLUMN $col $def");
                }
            }
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_aff_targets (
                shop_id VARCHAR(40) NOT NULL,
                id VARCHAR(40) NOT NULL,
                name VARCHAR(255) NOT NULL DEFAULT \'\',
                start_time INT UNSIGNED NOT NULL DEFAULT 0,
                end_time INT UNSIGNED NOT NULL DEFAULT 0,
                create_time INT UNSIGNED NOT NULL DEFAULT 0,
                invited INT UNSIGNED NOT NULL DEFAULT 0,
                showcase INT UNSIGNED NOT NULL DEFAULT 0,
                content_creators INT UNSIGNED NOT NULL DEFAULT 0,
                products INT UNSIGNED NOT NULL DEFAULT 0,
                free_sample TINYINT NOT NULL DEFAULT 0,
                seen_at INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (shop_id, id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_aff_state (
                shop_id VARCHAR(40) PRIMARY KEY,
                state_json TEXT NULL,
                orders_at INT UNSIGNED NOT NULL DEFAULT 0,
                samples_at INT UNSIGNED NOT NULL DEFAULT 0,
                targets_at INT UNSIGNED NOT NULL DEFAULT 0,
                errors_json TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            self::$ready = true;
        }
        return $pdo;
    }

    // ------------------------------------------------------------------ Trạng thái

    public static function state(string $shopId): array
    {
        $st = self::db()->prepare('SELECT * FROM tiktok_aff_state WHERE shop_id = ?');
        $st->execute([$shopId]);
        $r = $st->fetch() ?: [];
        return [
            'job' => json_decode((string) ($r['state_json'] ?? ''), true) ?: [],
            'orders_at' => (int) ($r['orders_at'] ?? 0), 'samples_at' => (int) ($r['samples_at'] ?? 0), 'targets_at' => (int) ($r['targets_at'] ?? 0),
            'errors' => json_decode((string) ($r['errors_json'] ?? ''), true) ?: [],
        ];
    }

    private static function save(string $shopId, array $s): void
    {
        self::db()->prepare('REPLACE INTO tiktok_aff_state (shop_id, state_json, orders_at, samples_at, targets_at, errors_json) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$shopId, $s['job'] ? json_encode($s['job']) : null, $s['orders_at'], $s['samples_at'], $s['targets_at'], $s['errors'] ? json_encode($s['errors'], JSON_UNESCAPED_UNICODE) : null]);
    }

    /** Lỗi gọn cho trang: thiếu quyền => chỉ đúng ô cần tích. */
    /** Lỗi tạm thời (TikTok giới hạn tốc độ, mạng chập chờn): không báo lên trang, lần chạy sau tự thử lại. */
    public static function transient(string $msg): bool
    {
        $m = strtolower($msg);
        return str_contains($m, '36009002') || str_contains($m, 'too many') || str_contains($m, 'timed out') || str_contains($m, 'không kết nối được')
            || str_contains($m, 'internal error') || str_contains($m, 'system busy');
    }

    public static function friendly(string $msg, string $part = 'orders'): string
    {
        $msg = preg_replace('/\s+— App chưa được cấp quyền API này:.*$/su', '', $msg); // gợi ý chung của đơn/sản phẩm/tài chính, không đúng cho Affiliate
        $m = strtolower($msg);
        if (str_contains($m, '16022020') || str_contains($m, 'agency sample')) {
            return 'Yêu cầu mẫu này do agency (đối tác TAP) gửi thay creator, TikTok không cho shop duyệt qua API. Duyệt trên Affiliate Center (nút "Duyệt trên TikTok" ở dòng đó); các yêu cầu creator tự gửi vẫn bấm Duyệt trên CRM bình thường.';
        }
        if (str_contains($m, '105005') || str_contains($m, 'scope') || str_contains($m, 'access denied') || str_contains($m, 'not authorized')) {
            $what = ['orders' => 'đơn affiliate', 'samples' => 'mẫu thử', 'targets' => 'kế hoạch hợp tác', 'inbox' => 'tin nhắn với creator',
                'creators' => 'hồ sơ creator (ảnh, follower, GMV)', 'products' => 'sản phẩm mở affiliate'][$part] ?? 'Affiliate';
            return 'Chưa lấy được ' . $what . ' vì app CRM trên TikTok Shop chưa có quyền Affiliate. Vào partner.tiktokshop.com > App & Service > app CRM (6m66o6lbpoh0t) > Manage API, tích 4 quyền: Read Seller Affiliate Collaboration, Manage Seller Affiliate Collaboration, Manage Affiliate Messages, Read Creator Marketplace, lưu, rồi vào trang TikTok Shop của CRM bấm "Kết nối thêm shop" để shop cấp quyền lại. Khoảng 20 phút sau dữ liệu tự về.';
        }
        return $msg;
    }

    // ------------------------------------------------------------------ Đồng bộ

    /**
     * Gọi từ TikTokShop::sync (cron 10 phút). Lỗi từng phần được ghi lại, không làm hỏng đồng bộ khác.
     * @return array{orders:int, samples:int, targets:int, done:bool}
     */
    public static function sync(array $shop, int $deadline): array
    {
        $shopId = (string) $shop['shop_id'];
        $s = self::state($shopId);
        $out = ['orders' => 0, 'samples' => 0, 'targets' => 0, 'done' => true];
        try {
            // Đơn affiliate (backfill / quét lại 60 ngày) chỉ dùng ~40% thời gian, phần còn lại cho mẫu thử, tin nhắn, sản phẩm
            $oDeadline = min($deadline, time() + max(20, (int) (($deadline - time()) * 0.4)));
            [$out['orders'], $out['done']] = self::syncOrders($shop, $s, $oDeadline);
            unset($s['errors']['orders']);
        } catch (TikTokShopError $e) {
            if (self::transient($e->getMessage())) {
                error_log('TikTok affiliate orders (thử lại sau): ' . $e->getMessage()); // giữ vị trí trang để chạy tiếp
            } else {
                $s['errors']['orders'] = self::friendly($e->getMessage());
                $s['job'] = [];
            }
            $out['done'] = false;
        }
        self::save($shopId, $s);
        if (time() < $deadline - 8 && $s['samples_at'] < time() - 1800) {
            try {
                $out['samples'] = self::syncSamples($shop, $deadline);
                $s['samples_at'] = time();
                unset($s['errors']['samples']);
            } catch (TikTokShopError $e) {
                if (!self::transient($e->getMessage())) {
                    $s['errors']['samples'] = self::friendly($e->getMessage(), 'samples');
                }
                $s['samples_at'] = time() - 1200; // thử lại sau ~10 phút
            }
            self::save($shopId, $s);
        }
        if (time() < $deadline - 8 && $s['targets_at'] < time() - 3600) {
            try {
                $out['targets'] = self::syncTargets($shop, $deadline);
                $s['targets_at'] = time();
                unset($s['errors']['targets']);
            } catch (TikTokShopError $e) {
                if (!self::transient($e->getMessage())) {
                    $s['errors']['targets'] = self::friendly($e->getMessage(), 'targets');
                }
                $s['targets_at'] = time() - 3000;
            }
            self::save($shopId, $s);
        }
        if (time() < $deadline - 8) {
            try {
                $out += TikTokCreators::sync($shop, $deadline, $s);
                unset($s['errors']['_creators_fail']);
            } catch (Throwable $e) {
                error_log('TikTok creators: ' . $e->getMessage());
                $s['errors']['_creators_fail'] = mb_substr(get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 0, 300);
            }
            self::save($shopId, $s);
        }
        return $out;
    }

    /** @return array{0:int,1:bool} */
    private static function syncOrders(array $shop, array &$s, int $deadline): array
    {
        $now = time();
        if (!$s['job']) {
            $kind = $s['orders_at'] === 0 ? 'backfill'
                : ((int) ($s['errors']['_sweep_at'] ?? 0) < $now - self::SWEEP_EVERY ? 'sweep' : 'recent');
            $days = ['backfill' => self::BACKFILL_DAYS, 'sweep' => self::SWEEP_DAYS, 'recent' => self::RECENT_DAYS][$kind];
            $s['job'] = ['kind' => $kind, 'ge' => $now - $days * 86400, 'lt' => $now, 'token' => ''];
        }
        $n = 0;
        while (true) {
            if (time() > $deadline - 5) {
                return [$n, false];
            }
            $q = ['page_size' => 100];
            if ($s['job']['token'] !== '') {
                $q['page_token'] = $s['job']['token'];
            }
            $res = TikTokShop::shopCall($shop, 'POST', self::ORDERS, $q, ['create_time_ge' => (int) $s['job']['ge'], 'create_time_lt' => (int) $s['job']['lt']]);
            $n += self::saveOrders((string) $shop['shop_id'], $res['orders'] ?? []);
            $s['job']['token'] = (string) ($res['next_page_token'] ?? '');
            if ($s['job']['token'] === '' || !($res['orders'] ?? [])) {
                if ($s['job']['kind'] !== 'recent') {
                    $s['errors']['_sweep_at'] = (int) $s['job']['lt']; // mốc quét đủ gần nhất (lưu chung errors_json cho gọn)
                }
                $s['job'] = [];
                $s['orders_at'] = time();
                return [$n, true];
            }
            self::save((string) $shop['shop_id'], $s);
        }
    }

    /** Số tiền TikTok trả dạng chuỗi hiển thị (có thể kèm ký hiệu tiền). */
    public static function money(mixed $m): float
    {
        $v = is_array($m) ? ($m['amount'] ?? '') : $m;
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $v = preg_replace('/[^0-9.,\-]/', '', (string) $v) ?? '';
        if ($v === '' || $v === '-') {
            return 0.0;
        }
        $cur = is_array($m) ? strtoupper((string) ($m['currency'] ?? 'VND')) : 'VND';
        if ($cur === 'VND' || $cur === '') {
            // VND không có số lẻ: "120,000" / "120.000" / "120000.00"
            if (preg_match('/^-?\d+[.,]\d{1,2}$/', $v)) {
                return (float) str_replace(',', '.', $v);
            }
            return (float) preg_replace('/[^0-9\-]/', '', $v);
        }
        if (str_contains($v, ',') && str_contains($v, '.')) {
            $v = strrpos($v, ',') > strrpos($v, '.') ? str_replace(['.', ','], ['', '.'], $v) : str_replace(',', '', $v);
        } else {
            $v = str_replace(',', '.', $v);
        }
        return (float) $v;
    }

    private static function saveOrders(string $shopId, array $orders): int
    {
        $cols = ['creator', 'content_type', 'content_id', 'product_id', 'seller_sku', 'sku_name', 'quantity', 'price', 'gmv', 'rate', 'partner_rate',
            'base_est', 'comm_est', 'partner_est', 'base_act', 'comm_act', 'partner_act', 'ads_act', 'settlement', 'returned',
            'open_collab_id', 'target_collab_id', 'campaign_id', 'currency', 'create_time', 'delivery_time'];
        $st = self::db()->prepare('INSERT INTO tiktok_aff_orders (shop_id, order_id, sku_id, ' . implode(', ', $cols) . ') VALUES (?, ?, ?' . str_repeat(', ?', count($cols)) . ')
            ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $cols)));
        $rate = static fn ($v): ?float => is_numeric($v) ? round((float) $v / 100, 2) : null; // 1550 = 15,50%
        $n = 0;
        foreach ($orders as $o) {
            $oid = (string) ($o['id'] ?? '');
            if ($oid === '') {
                continue;
            }
            foreach ($o['skus'] ?? [] as $k) {
                $sku = (string) ($k['sku_id'] ?? '');
                if ($sku === '') {
                    continue;
                }
                $qty = (int) ($k['quantity'] ?? 0);
                $price = self::money($k['price'] ?? null);
                $st->execute([$shopId, $oid, $sku,
                    mb_substr(ltrim((string) ($k['creator_username'] ?? ''), '@'), 0, 120),
                    strtoupper((string) ($k['content_type'] ?? '')), (string) ($k['content_id'] ?? ''),
                    (string) ($k['product_id'] ?? ''), mb_substr((string) ($k['seller_sku'] ?? ''), 0, 120), mb_substr((string) ($k['sku_name'] ?? ''), 0, 255),
                    $qty, $price, $price * max(1, $qty), $rate($k['commission_rate'] ?? null), $rate($k['partner_commission_rate'] ?? null),
                    self::money($k['estimated_commission_base'] ?? null), self::money($k['estimated_paid_commission'] ?? null), self::money($k['estimated_paid_partner_commission'] ?? null),
                    self::money($k['actual_commission_base'] ?? null), self::money($k['actual_paid_commission'] ?? null), self::money($k['actual_paid_partner_commission'] ?? null),
                    self::money($k['actual_paid_shop_ads_commission'] ?? null),
                    mb_substr((string) ($k['settlement_status'] ?? ''), 0, 40), strtolower((string) ($k['fully_return'] ?? '')) === 'yes' ? 1 : 0,
                    (string) ($k['open_collaboration_id'] ?? ''), (string) ($k['target_collaboration_id'] ?? ''), (string) ($k['campaign_id'] ?? ''),
                    strtoupper((string) ($k['price']['currency'] ?? 'VND')) ?: 'VND', (int) ($o['create_time'] ?? 0), (int) ($o['delivery_time'] ?? 0)]);
                $n++;
            }
        }
        return $n;
    }

    private static function syncSamples(array $shop, int $deadline): int
    {
        $cols = ['status', 'creator', 'nickname', 'followers', 'creator_gmv', 'content_count', 'product_id', 'product_title', 'sku_name', 'rate',
            'order_id', 'fulfillment', 'tracking', 'partner_name', 'approvable', 'why_not', 'approve_by', 'ship_by'];
        $st = self::db()->prepare('INSERT INTO tiktok_aff_samples (shop_id, id, ' . implode(', ', $cols) . ') VALUES (?, ?' . str_repeat(', ?', count($cols)) . ')
            ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $cols)));
        $n = 0;
        $token = '';
        for ($page = 0; $page < 40 && time() < $deadline - 5; $page++) {
            $q = ['page_size' => 50] + ($token !== '' ? ['page_token' => $token] : []);
            $res = TikTokShop::shopCall($shop, 'POST', self::SAMPLES, $q, []);
            foreach ($res['sample_applications'] ?? [] as $a) {
                if (empty($a['id'])) {
                    continue;
                }
                $c = $a['creator'] ?? [];
                $p = $a['product'] ?? [];
                $r = $a['commission_rate'] ?? null; // dạng thập phân: 0.2 = 20%
                $st->execute([(string) $shop['shop_id'], (string) $a['id'], (string) ($a['status'] ?? ''),
                    mb_substr(ltrim((string) ($c['username'] ?? ''), '@'), 0, 120), mb_substr((string) ($c['nickname'] ?? ''), 0, 190),
                    isset($c['follower_count']) ? (int) $c['follower_count'] : null, isset($c['gmv']) ? self::money($c['gmv']) : null,
                    isset($c['content_count']) && is_numeric($c['content_count']) ? (int) $c['content_count'] : null,
                    (string) ($p['id'] ?? ''), mb_substr((string) ($p['title'] ?? ''), 0, 255), mb_substr((string) ($p['sku_name'] ?? ''), 0, 255),
                    is_numeric($r) ? round((float) $r <= 1 ? (float) $r * 100 : (float) $r, 2) : null,
                    (string) ($a['order_id'] ?? ''), (string) ($a['fulfillment_status'] ?? ''), mb_substr((string) ($a['tracking_number'] ?? ''), 0, 80),
                    mb_substr((string) ($a['partner_name'] ?? ''), 0, 190),
                    array_key_exists('is_approvable', $a) ? (int) (bool) $a['is_approvable'] : null,
                    mb_substr(implode('; ', array_map('strval', (array) ($a['disapprovable_reasons'] ?? []))), 0, 255),
                    (int) ($a['approve_expiration_time'] ?? 0), (int) ($a['shipment_expiration_time'] ?? 0)]);
                TikTokCreators::upsertCreator((string) ($c['username'] ?? ''), [
                    'open_id' => (string) ($c['creator_open_id'] ?? ''), 'nickname' => mb_substr((string) ($c['nickname'] ?? ''), 0, 190),
                    'avatar_url' => TikTokCreators::pickUrl($c['avatar_url'] ?? $c['avatar'] ?? ''), 'followers' => isset($c['follower_count']) ? (int) $c['follower_count'] : null,
                    'gmv30' => isset($c['gmv']) ? self::money($c['gmv']) : null, 'content_count' => isset($c['content_count']) && is_numeric($c['content_count']) ? (int) $c['content_count'] : null,
                    'avg_video_views' => isset($c['ec_video_view']) && is_numeric($c['ec_video_view']) ? (int) $c['ec_video_view'] : null,
                    'fulfillment' => mb_substr((string) ($c['fulfillment_percentage'] ?? ''), 0, 20), 'info_at' => time()]);
                $n++;
            }
            $token = (string) ($res['next_page_token'] ?? '');
            if ($token === '' || !($res['sample_applications'] ?? [])) {
                break;
            }
        }
        return $n;
    }

    private static function syncTargets(array $shop, int $deadline): int
    {
        $cols = ['name', 'start_time', 'end_time', 'create_time', 'invited', 'showcase', 'content_creators', 'products', 'free_sample', 'seen_at'];
        $st = self::db()->prepare('INSERT INTO tiktok_aff_targets (shop_id, id, ' . implode(', ', $cols) . ') VALUES (?, ?' . str_repeat(', ?', count($cols)) . ')
            ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $cols)));
        $n = 0;
        $token = '';
        $now = time();
        for ($page = 0; $page < 20 && time() < $deadline - 5; $page++) {
            $q = ['page_size' => 50] + ($token !== '' ? ['page_token' => $token] : []);
            $res = TikTokShop::shopCall($shop, 'POST', self::TARGETS, $q, ['collaboration_status' => 'VALID']);
            foreach ($res['target_collaborations'] ?? [] as $t) {
                if (empty($t['id'])) {
                    continue;
                }
                $st->execute([(string) $shop['shop_id'], (string) $t['id'], mb_substr((string) ($t['name'] ?? ''), 0, 255),
                    (int) ($t['start_time'] ?? 0), (int) ($t['end_time'] ?? 0), (int) ($t['create_time'] ?? 0),
                    (int) ($t['creator_inivited_count'] ?? $t['creator_invited_count'] ?? 0), (int) ($t['showcase_creator_count'] ?? 0),
                    (int) ($t['content_creator_count'] ?? 0), (int) ($t['product_count'] ?? 0),
                    !empty($t['free_sample_rule']['has_free_sample']) ? 1 : 0, $now]);
                $n++;
            }
            $token = (string) ($res['next_page_token'] ?? '');
            if ($token === '' || !($res['target_collaborations'] ?? [])) {
                break;
            }
        }
        return $n;
    }

    // ------------------------------------------------------------------ Đọc cho trang

    public const TYPES = ['VIDEO' => 'Video', 'LIVE' => 'Livestream', 'SHOWCASE' => 'Giỏ hàng / Showcase', 'SHOP' => 'Thẻ sản phẩm'];
    public const SAMPLE_STATUS = [
        'PENDING' => 'Chờ duyệt', 'AWAITING_SHIPMENT' => 'Chờ gửi mẫu', 'SHIPPED' => 'Đang giao mẫu', 'CONTENT_PENDING' => 'Chờ đăng nội dung',
        'COMPLETED' => 'Hoàn thành', 'REJECT_CANCELLED' => 'Đã từ chối', 'OVERDUE_CANCELLED' => 'Quá hạn', 'WITHDRAW_CANCELLED' => 'Creator rút',
        'SELLER_NOT_SHIP_CANCELLED' => 'Shop không gửi', 'UNFULFILL_CANCELLED' => 'Không đăng nội dung', 'UNFULFILLABLE_CANCELLED' => 'Không thể thực hiện',
        'OPS_CANCELLED' => 'TikTok huỷ', 'OPS_COMPLETED' => 'TikTok đóng', 'OPS_FAILED' => 'Lỗi', 'DEL_OPEN_COLLAB' => 'Gói hợp tác đã xoá',
    ];

    public static function typeLabel(string $t): string
    {
        return self::TYPES[$t] ?? ($t !== '' ? ucfirst(strtolower($t)) : 'Khác');
    }

    public static function settleLabel(string $s): array
    {
        $u = strtoupper(str_replace(['-', ' '], '_', $s));
        return match (true) {
            $u === 'SETTLED' || $u === 'PAID' => ['ok', 'Đã quyết toán'],
            str_contains($u, 'TO_SETTLE') || str_contains($u, 'PENDING') => ['warn', 'Chờ quyết toán'],
            str_contains($u, 'AWAITING') => ['', 'Chờ thanh toán'],
            str_contains($u, 'INELIGIBLE') || str_contains($u, 'CANCEL') || str_contains($u, 'NO_COMMISSION') => ['bad', 'Không tính hoa hồng'],
            default => ['', $s !== '' ? $s : '—'],
        };
    }

    /** Hoa hồng đã quyết toán dùng số thực trả, còn lại dùng số TikTok ước tính. */
    public const COMM_SQL = '(CASE WHEN a.comm_act + a.partner_act > 0 THEN a.comm_act + a.partner_act ELSE a.comm_est + a.partner_est END)';

    /** Điều kiện lọc chung: kỳ, tìm kiếm, kiểu nội dung. @return array{0:string,1:array} */
    public static function where(array $f): array
    {
        $w = ['a.create_time >= ?', 'a.create_time < ?'];
        $p = [(int) $f['from'], (int) $f['to']];
        if (($f['type'] ?? '') !== '') {
            $w[] = 'a.content_type = ?';
            $p[] = $f['type'];
        }
        if (($f['q'] ?? '') !== '') {
            $w[] = '(a.creator LIKE ? OR a.order_id = ? OR a.seller_sku LIKE ? OR a.sku_name LIKE ?)';
            $like = '%' . $f['q'] . '%';
            array_push($p, $like, $f['q'], $like, $like);
        }
        if (($f['creator'] ?? '') !== '') {
            $w[] = 'a.creator = ?';
            $p[] = $f['creator'];
        }
        return [implode(' AND ', $w), $p];
    }

    private static function q(string $sql, array $p = []): array
    {
        $st = self::db()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    public static function summary(array $f): array
    {
        [$w, $p] = self::where($f);
        $c = self::COMM_SQL;
        $r = self::q("SELECT COUNT(DISTINCT NULLIF(a.creator,'')) creators, COUNT(DISTINCT a.order_id) orders, COALESCE(SUM(a.quantity),0) qty,
                COALESCE(SUM(IF(a.returned = 0, a.gmv, 0)),0) gmv, COALESCE(SUM(IF(a.returned = 0, $c, 0)),0) comm,
                COALESCE(SUM(a.comm_act + a.partner_act),0) paid, COUNT(DISTINCT IF(a.content_type = 'VIDEO', a.content_id, NULL)) videos,
                COUNT(DISTINCT IF(a.content_type = 'LIVE', a.content_id, NULL)) lives, COALESCE(SUM(a.returned),0) returned
            FROM tiktok_aff_orders a WHERE $w", $p)[0] ?? [];
        return array_map('floatval', $r);
    }

    /** GMV theo ngày (giờ VN theo múi giờ app). @return array<string,float> */
    public static function daily(array $f): array
    {
        [$w, $p] = self::where($f);
        $rows = self::q("SELECT DATE(FROM_UNIXTIME(a.create_time)) d, SUM(IF(a.returned = 0, a.gmv, 0)) g FROM tiktok_aff_orders a WHERE $w GROUP BY d", $p);
        $map = array_column($rows, 'g', 'd');
        $out = [];
        for ($t = strtotime(date('Y-m-d', (int) $f['from'])); $t < (int) $f['to']; $t += 86400) {
            $out[date('Y-m-d', $t)] = (float) ($map[date('Y-m-d', $t)] ?? 0);
        }
        return $out;
    }

    /**
     * Chuỗi số liệu cho biểu đồ tương tác: theo giờ (kỳ 1 ngày) hoặc theo ngày.
     * @return array{hourly:bool, keys:list<string>, gmv:list<float>, orders:list<int>, comm:list<float>, creators:list<int>, types:array<string,list<float>>}
     */
    public static function series(array $f): array
    {
        [$w, $p] = self::where($f);
        $from = (int) $f['from']; $to = (int) $f['to'];
        $hourly = $to - $from <= 86400 + 60;
        $bucket = $hourly ? 'HOUR(FROM_UNIXTIME(a.create_time))' : 'DATE(FROM_UNIXTIME(a.create_time))';
        $c = self::COMM_SQL;
        $rows = self::q("SELECT $bucket b, COUNT(DISTINCT a.order_id) orders, SUM(IF(a.returned = 0, a.gmv, 0)) gmv, SUM(IF(a.returned = 0, $c, 0)) comm,
                COUNT(DISTINCT NULLIF(a.creator,'')) creators FROM tiktok_aff_orders a WHERE $w GROUP BY b", $p);
        $byT = self::q("SELECT $bucket b, a.content_type t, SUM(IF(a.returned = 0, a.gmv, 0)) gmv FROM tiktok_aff_orders a WHERE $w GROUP BY b, t", $p);
        $keys = [];
        if ($hourly) {
            $last = $to >= strtotime('tomorrow', $from) ? 23 : (int) date('G', $to);
            for ($h = 0; $h <= $last; $h++) { $keys[] = (string) $h; }
        } else {
            for ($t = strtotime(date('Y-m-d', $from)); $t < $to; $t += 86400) { $keys[] = date('Y-m-d', $t); }
        }
        $map = [];
        foreach ($rows as $r) { $map[(string) $r['b']] = $r; }
        $out = ['hourly' => $hourly, 'keys' => $keys, 'gmv' => [], 'orders' => [], 'comm' => [], 'creators' => [], 'types' => []];
        foreach ($keys as $k) {
            $r = $map[$k] ?? null;
            $out['gmv'][] = round((float) ($r['gmv'] ?? 0));
            $out['orders'][] = (int) ($r['orders'] ?? 0);
            $out['comm'][] = round((float) ($r['comm'] ?? 0));
            $out['creators'][] = (int) ($r['creators'] ?? 0);
        }
        $idx = array_flip($keys);
        foreach ($byT as $r) {
            $t = (string) $r['t'];
            if (!isset($idx[(string) $r['b']])) { continue; }
            $out['types'][$t] ??= array_fill(0, count($keys), 0.0);
            $out['types'][$t][$idx[(string) $r['b']]] += round((float) $r['gmv']);
        }
        uasort($out['types'], static fn ($a, $b) => array_sum($b) <=> array_sum($a));
        return $out;
    }

    public static function byType(array $f): array
    {
        [$w, $p] = self::where(['type' => ''] + $f);
        return self::q("SELECT a.content_type t, COUNT(DISTINCT a.order_id) orders, SUM(IF(a.returned = 0, a.gmv, 0)) gmv FROM tiktok_aff_orders a WHERE $w GROUP BY a.content_type ORDER BY gmv DESC", $p);
    }

    /** Cột xếp bảng creator => biểu thức SQL (chiều tăng/giảm thêm khi gọi). */
    public const SORTS = ['gmv' => 'gmv', 'orders' => 'orders', 'comm' => 'comm', 'contents' => 'contents', 'last' => 'last_at', 'creator' => 'a.creator',
        'followers' => 'followers', 'qty' => 'qty', 'rate' => 'rate', 'videos' => 'videos', 'lives' => 'lives'];
    /** Cột xếp bảng mẫu thử. */
    public const SAMPLE_SORTS = ['creator' => 's.creator', 'followers' => 's.followers', 'gmv' => 's.creator_gmv', 'product' => 's.product_title', 'rate' => 's.rate',
        'status' => 's.status', 'due' => 'IF(s.approve_by > 0, s.approve_by, s.ship_by)', 'tracking' => 's.tracking', 'sent' => 's.first_seen'];

    /** Bảng xếp hạng creator. @return array{rows:list<array>, total:int} */
    public static function creators(array $f, string $sort, int $page, int $per = 20, string $dir = ''): array
    {
        [$w, $p] = self::where($f);
        $w .= " AND a.creator <> ''";
        $c = self::COMM_SQL;
        $total = (int) (self::q("SELECT COUNT(DISTINCT a.creator) n FROM tiktok_aff_orders a WHERE $w", $p)[0]['n'] ?? 0);
        $col = self::SORTS[$sort] ?? self::SORTS['gmv'];
        $dir = $dir === 'asc' || ($dir === '' && $sort === 'creator') ? 'ASC' : 'DESC';
        $order = ($sort === 'followers' || $sort === 'rate' ? "$col IS NULL, " : '') . "$col $dir";
        $rows = self::q("SELECT a.creator, MAX(cr.followers) followers, COUNT(DISTINCT a.order_id) orders, SUM(a.quantity) qty, SUM(IF(a.returned = 0, a.gmv, 0)) gmv,
                SUM(IF(a.returned = 0, $c, 0)) comm, COUNT(DISTINCT NULLIF(a.content_id,'')) contents,
                COUNT(DISTINCT IF(a.content_type = 'VIDEO', a.content_id, NULL)) videos, COUNT(DISTINCT IF(a.content_type = 'LIVE', a.content_id, NULL)) lives,
                MAX(a.create_time) last_at, AVG(a.rate) rate
            FROM tiktok_aff_orders a LEFT JOIN tiktok_aff_creators cr ON cr.username = a.creator WHERE $w GROUP BY a.creator ORDER BY $order, a.creator LIMIT " . (int) $per . ' OFFSET ' . (int) (max(0, $page - 1) * $per), $p);
        return ['rows' => $rows, 'total' => $total];
    }

    /** Video / live của creator (hoặc tất cả) có ra đơn. */
    public static function contents(array $f, int $limit = 50): array
    {
        [$w, $p] = self::where($f);
        $w .= " AND a.content_id <> ''";
        return self::q("SELECT a.creator, a.content_type, a.content_id, COUNT(DISTINCT a.order_id) orders, SUM(IF(a.returned = 0, a.gmv, 0)) gmv,
                MIN(a.create_time) first_at, MAX(a.create_time) last_at, GROUP_CONCAT(DISTINCT NULLIF(a.seller_sku,'') ORDER BY a.seller_sku SEPARATOR ', ') skus
            FROM tiktok_aff_orders a WHERE $w GROUP BY a.creator, a.content_type, a.content_id ORDER BY gmv DESC LIMIT " . (int) $limit, $p);
    }

    /** Đơn affiliate (từng SKU). @return array{rows:list<array>, total:int} */
    public static function orders(array $f, string $settle, int $page, int $per = 30): array
    {
        [$w, $p] = self::where($f);
        if ($settle === 'settled') {
            $w .= " AND a.settlement = 'SETTLED'";
        } elseif ($settle === 'pending') {
            $w .= " AND a.settlement <> 'SETTLED' AND a.returned = 0";
        } elseif ($settle === 'returned') {
            $w .= ' AND a.returned = 1';
        }
        $total = (int) (self::q("SELECT COUNT(*) n FROM tiktok_aff_orders a WHERE $w", $p)[0]['n'] ?? 0);
        $rows = self::q('SELECT a.*, ' . self::COMM_SQL . " comm FROM tiktok_aff_orders a WHERE $w ORDER BY a.create_time DESC, a.order_id LIMIT " . (int) $per . ' OFFSET ' . (int) (max(0, $page - 1) * $per), $p);
        return ['rows' => $rows, 'total' => $total];
    }

    /** @return array{rows:list<array>, total:int, counts:array<string,int>} */
    public static function samples(string $status, string $q, int $page, int $per = 20, string $sort = '', string $dir = ''): array
    {
        $w = ['1=1'];
        $p = [];
        if ($status !== '') {
            $w[] = 's.status = ?';
            $p[] = $status;
        }
        if ($q !== '') {
            $w[] = '(s.creator LIKE ? OR s.nickname LIKE ? OR s.product_title LIKE ?)';
            array_push($p, "%$q%", "%$q%", "%$q%");
        }
        $ws = implode(' AND ', $w);
        $total = (int) (self::q("SELECT COUNT(*) n FROM tiktok_aff_samples s WHERE $ws", $p)[0]['n'] ?? 0);
        $order = isset(self::SAMPLE_SORTS[$sort])
            ? self::SAMPLE_SORTS[$sort] . ' IS NULL, ' . self::SAMPLE_SORTS[$sort] . ($dir === 'asc' ? ' ASC' : ' DESC') . ', s.first_seen DESC'
            : "FIELD(s.status,'CONTENT_PENDING','SHIPPED','AWAITING_SHIPMENT','PENDING') DESC, (s.partner_name = '' AND COALESCE(s.approvable, 1) = 1) DESC, s.approve_by > 0 DESC, s.approve_by ASC, s.first_seen DESC";
        $rows = self::q("SELECT s.* FROM tiktok_aff_samples s WHERE $ws ORDER BY $order LIMIT " . (int) $per . ' OFFSET ' . (int) (max(0, $page - 1) * $per), $p);
        $counts = array_map('intval', array_column(self::q('SELECT status, COUNT(*) n FROM tiktok_aff_samples GROUP BY status'), 'n', 'status'));
        $counts['_agency'] = (int) (self::q("SELECT COUNT(*) n FROM tiktok_aff_samples WHERE status = 'PENDING' AND (partner_name <> '' OR approvable = 0)")[0]['n'] ?? 0);
        return ['rows' => $rows, 'total' => $total, 'counts' => $counts];
    }

    /** Mọi yêu cầu mẫu thử của 1 creator, mới nhất trước. */
    public static function creatorSamples(string $creator, int $limit = 50): array
    {
        return self::q("SELECT s.* FROM tiktok_aff_samples s WHERE s.creator = ? ORDER BY s.status = 'PENDING' DESC, s.first_seen DESC LIMIT " . (int) $limit, [ltrim($creator, '@')]);
    }

    public static function targets(int $limit = 8): array
    {
        return self::q('SELECT * FROM tiktok_aff_targets WHERE seen_at >= ? ORDER BY (end_time < UNIX_TIMESTAMP()) , create_time DESC LIMIT ' . (int) $limit, [time() - 3 * 86400]);
    }

    /** Mẫu thử đã duyệt, creator đang làm nội dung (tính là đang hợp tác dù chưa ra đơn). */
    public const ACTIVE_SAMPLE = ['AWAITING_SHIPMENT', 'SHIPPED', 'CONTENT_PENDING'];
    public const COLLAB_STATUS = ['ban' => 'Đang bán (có đơn ≤ 7 ngày)', 'cham' => 'Chậm lại (đơn cuối 8–30 ngày)', 'mau' => 'Đang làm mẫu thử, chưa ra đơn', 'ngung' => 'Ngừng bán (> 30 ngày)'];
    public const COLLAB_SORTS = ['creator', 'rate', 'comm', 'paid', 'gmv', 'orders', 'qty', 'contents', 'since', 'days', 'last', 'followers'];

    /**
     * Danh sách creator đang hợp tác với shop: có đơn affiliate trong kỳ hoặc đang có mẫu thử đã duyệt.
     * Mỗi dòng: % hoa hồng creator (và agency), hoa hồng hưởng, đã quyết toán, doanh số, đơn, hợp tác từ ngày nào / bao lâu.
     * "Hợp tác từ" = đơn affiliate hoặc mẫu thử đã duyệt sớm nhất CRM có (đơn lấy được tối đa ~90 ngày trước lần đồng bộ đầu).
     * @return array{rows:list<array>, total:int, all:int, counts:array<string,int>, sum:array<string,float>, floor:int}
     */
    public static function collabs(int $from, int $to, string $q = '', string $status = '', string $sort = 'gmv', string $dir = 'desc', int $page = 1, int $per = 25): array
    {
        $now = time();
        $cc = '(CASE WHEN a.comm_act > 0 THEN a.comm_act ELSE a.comm_est END)';
        $pc = '(CASE WHEN a.partner_act > 0 THEN a.partner_act ELSE a.partner_est END)';
        $rows = [];
        foreach (self::q("SELECT a.creator, COUNT(DISTINCT a.order_id) orders, SUM(IF(a.returned = 0, a.quantity, 0)) qty, SUM(IF(a.returned = 0, a.gmv, 0)) gmv,
                SUM(IF(a.returned = 0, $cc, 0)) comm, SUM(IF(a.returned = 0, $pc, 0)) pcomm, SUM(a.comm_act) paid,
                MIN(a.rate) rmin, MAX(a.rate) rmax, SUM(IF(a.rate IS NOT NULL AND a.returned = 0, a.gmv * a.rate, 0)) rw, SUM(IF(a.rate IS NOT NULL AND a.returned = 0, a.gmv, 0)) rg,
                MAX(a.partner_rate) prate, COUNT(DISTINCT IF(a.returned = 1, a.order_id, NULL)) ret,
                COUNT(DISTINCT NULLIF(a.content_id,'')) contents, COUNT(DISTINCT NULLIF(a.product_id,'')) products,
                MAX(a.target_collab_id <> '') target, MAX(a.open_collab_id <> '') open
            FROM tiktok_aff_orders a WHERE a.creator <> '' AND a.create_time >= ? AND a.create_time < ? GROUP BY a.creator", [$from, $to]) as $r) {
            $rows[mb_strtolower((string) $r['creator'])] = $r + ['samples' => 0];
        }
        foreach (self::q("SELECT creator, COUNT(*) n, MAX(rate) rate FROM tiktok_aff_samples WHERE creator <> '' AND status IN ('" . implode("','", self::ACTIVE_SAMPLE) . "') GROUP BY creator") as $s) {
            $k = mb_strtolower((string) $s['creator']);
            $rows[$k] ??= ['creator' => $s['creator'], 'orders' => 0, 'qty' => 0, 'gmv' => 0, 'comm' => 0, 'pcomm' => 0, 'paid' => 0, 'rmin' => $s['rate'], 'rmax' => $s['rate'],
                'rw' => 0, 'rg' => 0, 'prate' => null, 'ret' => 0, 'contents' => 0, 'products' => 0, 'target' => 0, 'open' => 0];
            $rows[$k]['samples'] = (int) $s['n'];
        }
        $floor = (int) (self::q('SELECT MIN(create_time) m FROM tiktok_aff_orders')[0]['m'] ?? 0);
        $keys = array_keys($rows);
        $first = $last = $since = [];
        if ($keys) {
            $in = implode(',', array_fill(0, count($keys), '?'));
            foreach (self::q("SELECT LOWER(creator) u, MIN(create_time) f, MAX(create_time) l FROM tiktok_aff_orders WHERE creator IN ($in) GROUP BY LOWER(creator)", $keys) as $r) {
                $first[$r['u']] = (int) $r['f'];
                $last[$r['u']] = (int) $r['l'];
            }
            foreach (self::q("SELECT LOWER(creator) u, MIN(UNIX_TIMESTAMP(first_seen)) f FROM tiktok_aff_samples WHERE creator IN ($in) AND status IN ('AWAITING_SHIPMENT','SHIPPED','CONTENT_PENDING','COMPLETED') GROUP BY LOWER(creator)", $keys) as $r) {
                $since[$r['u']] = (int) $r['f'];
            }
        }
        $pfs = class_exists('TikTokCreators') ? TikTokCreators::profiles($keys) : [];
        $counts = array_fill_keys(array_keys(self::COLLAB_STATUS), 0);
        $sum = ['gmv' => 0.0, 'comm' => 0.0, 'pcomm' => 0.0, 'paid' => 0.0, 'orders' => 0.0, 'rw' => 0.0, 'rg' => 0.0];
        foreach ($rows as $k => &$r) {
            $l = $last[$k] ?? 0;
            $start = min(array_filter([$first[$k] ?? 0, $since[$k] ?? 0]) ?: [$now]);
            $r['last_at'] = $l;
            $r['since'] = $start;
            $r['since_floor'] = $floor > 0 && isset($first[$k]) && $start <= $floor + 2 * 86400; // đơn đầu trùng mốc dữ liệu cũ nhất => hợp tác có thể lâu hơn
            $r['days'] = max(1, (int) floor(($now - $start) / 86400) + 1);
            $r['rate'] = (float) $r['rg'] > 0 ? (float) $r['rw'] / (float) $r['rg'] : ($r['rmax'] !== null ? (float) $r['rmax'] : null);
            $r['state'] = (int) $r['orders'] === 0 || $l === 0 ? 'mau' : ($l >= $now - 7 * 86400 ? 'ban' : ($l >= $now - 30 * 86400 ? 'cham' : 'ngung'));
            $r['followers'] = isset($pfs[$k]['followers']) ? (int) $pfs[$k]['followers'] : null;
            $r['profile'] = $pfs[$k] ?? null;
            $counts[$r['state']]++;
            foreach ($sum as $c => $_) {
                $sum[$c] += (float) $r[$c];
            }
        }
        unset($r);
        $all = count($rows);
        if ($q !== '') {
            $needle = mb_strtolower(ltrim($q, '@'));
            $rows = array_filter($rows, static fn ($r) => str_contains(mb_strtolower((string) $r['creator']), $needle) || str_contains(mb_strtolower((string) ($r['profile']['nickname'] ?? '')), $needle));
        }
        if (isset(self::COLLAB_STATUS[$status])) {
            $rows = array_filter($rows, static fn ($r) => $r['state'] === $status);
        }
        $sort = in_array($sort, self::COLLAB_SORTS, true) ? $sort : 'gmv';
        $col = ['last' => 'last_at'][$sort] ?? $sort;
        $sign = $dir === 'asc' ? 1 : -1;
        usort($rows, static function ($a, $b) use ($col, $sign) {
            if ($col === 'creator') {
                return $sign * strcasecmp((string) $a['creator'], (string) $b['creator']);
            }
            if (($a[$col] === null) !== ($b[$col] === null)) {
                return $a[$col] === null ? 1 : -1; // ô trống luôn xuống cuối
            }
            return $sign * ((float) $a[$col] <=> (float) $b[$col]) ?: ((float) $b['gmv'] <=> (float) $a['gmv']);
        });
        $total = count($rows);
        return ['rows' => array_slice($rows, max(0, $page - 1) * $per, $per), 'total' => $total, 'all' => $all, 'counts' => $counts, 'sum' => $sum, 'floor' => $floor];
    }

    /** "45 ngày", "3 tháng 5 ngày", "1 năm 2 tháng". */
    public static function duration(int $days): string
    {
        if ($days < 31) {
            return $days . ' ngày';
        }
        if ($days < 365) {
            $m = intdiv($days, 30);
            $d = $days - $m * 30;
            return $m . ' tháng' . ($d ? ' ' . $d . ' ngày' : '');
        }
        $y = intdiv($days, 365);
        $m = intdiv($days - $y * 365, 30);
        return $y . ' năm' . ($m ? ' ' . $m . ' tháng' : '');
    }

    /** Creator có trong Danh sách KOL/KOC (ka_kols.handle hoặc tên chứa username) => id. @return array<string,int> */
    public static function kolMap(array $usernames): array
    {
        if (!$usernames || !Records::ready()) {
            return [];
        }
        $out = [];
        foreach (Records::query("SELECT id, name, handle FROM ka_kols WHERE platform = 'TikTok' OR handle LIKE '%tiktok%'") as $k) {
            $hay = strtolower((string) $k['handle'] . ' ' . (string) $k['name']);
            foreach ($usernames as $u) {
                $u = strtolower((string) $u);
                if ($u !== '' && preg_match('/(^|[@\/\s])' . preg_quote($u, '/') . '($|[\s\/?])/', $hay)) {
                    $out[$u] = (int) $k['id'];
                }
            }
        }
        return $out;
    }

    /** Tình trạng đồng bộ để trang báo (lần cập nhật gần nhất + lỗi). */
    public static function status(): array
    {
        $shops = TikTokShop::configured() ? TikTokShop::shops() : [];
        $at = 0;
        $errors = [];
        $job = null;
        foreach ($shops as $s) {
            $st = self::state((string) $s['shop_id']);
            $at = max($at, $st['orders_at']);
            foreach ($st['errors'] as $k => $e) {
                if ($k[0] !== '_' && !self::transient((string) $e)) {
                    $errors[$e] = $e;
                }
            }
            $job = $job ?? ($st['job'] ?: null);
        }
        return ['connected' => (bool) $shops, 'orders_at' => $at, 'errors' => array_values($errors), 'job' => $job];
    }
}

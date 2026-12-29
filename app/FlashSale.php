<?php
declare(strict_types=1);

final class FlashSaleError extends RuntimeException
{
}

/**
 * Flash sale của shop + chương trình sàn (?p=flash-sale).
 * - TikTok Shop: Promotion API 202309 (activities loại FLASHSALE). App cần nhóm quyền Promotion.
 * - Shopee: shop_flash_sale v2 (chọn khung giờ có sẵn của Shopee).
 * - Chiến dịch do SÀN tổ chức không có API ở cả 2 sàn: người dùng copy trang Chiến dịch trong Seller Center rồi dán vào CRM,
 *   parsePrograms() đọc tên, hạn đăng ký, trạng thái; đăng ký thì mở thẳng Seller Center.
 */
final class FlashSale
{
    public const TT_CAMPAIGN_URL = 'https://seller-vn.tiktok.com/promotion/campaign-tools/all?page_index=1&page_size=50&shop_region=VN';
    public const SP_CAMPAIGN_URL = 'https://banhang.shopee.vn/portal/marketing';
    private const API = '/promotion/202309/activities';
    private const SP = '/api/v2/shop_flash_sale/';
    public const MAX_SKUS = 300;      // giới hạn 1 lần gọi của TikTok
    public const MAX_SLOTS = 12; // số khung giờ Shopee tạo trong 1 lần bấm
    public const MAX_HOURS = 72;      // flash sale của shop dài tối đa 3 ngày
    public const STATUS = [
        'ONGOING' => ['Đang chạy', 'ok'], 'NOT_START' => ['Sắp chạy', 'info'], 'DRAFT' => ['Nháp', 'warn'], 'EXPIRED' => ['Đã kết thúc', ''],
        'DEACTIVATED' => ['Đã dừng', 'bad'], 'NOT_EFFECTIVE' => ['Sàn đã chặn', 'bad'],
    ];
    /** Dòng trạng thái dưới nút của mỗi chiến dịch trên Seller Center. */
    private const NOTE = '/^(Hết hạn|Đã |Không |Còn )/u';
    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo() ?? throw new FlashSaleError('Chưa kết nối được cơ sở dữ liệu.');
        if (!self::$ready) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mkt_flash_sales (
                platform VARCHAR(10) NOT NULL,
                shop_id VARCHAR(40) NOT NULL,
                id VARCHAR(40) NOT NULL,
                title VARCHAR(190) NOT NULL DEFAULT '',
                status VARCHAR(20) NOT NULL DEFAULT '',
                begin_time INT UNSIGNED NOT NULL DEFAULT 0,
                end_time INT UNSIGNED NOT NULL DEFAULT 0,
                locked TINYINT NOT NULL DEFAULT 0,
                items_json MEDIUMTEXT NULL,
                update_time INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (platform, shop_id, id),
                KEY idx_time (begin_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS mkt_programs (
                id CHAR(40) PRIMARY KEY,
                platform VARCHAR(10) NOT NULL DEFAULT 'tiktok',
                group_name VARCHAR(255) NOT NULL DEFAULT '',
                name VARCHAR(255) NOT NULL DEFAULT '',
                benefit VARCHAR(255) NOT NULL DEFAULT '',
                tags VARCHAR(255) NOT NULL DEFAULT '',
                state VARCHAR(20) NOT NULL DEFAULT 'open',
                note VARCHAR(120) NOT NULL DEFAULT '',
                begin_time INT UNSIGNED NOT NULL DEFAULT 0,
                end_time INT UNSIGNED NOT NULL DEFAULT 0,
                deadline INT UNSIGNED NOT NULL DEFAULT 0,
                seen_at INT UNSIGNED NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::$ready = true;
        }
        return $pdo;
    }

    // ------------------------------------------------------------------ Shop

    /** @return list<array{key:string,platform:string,id:string,name:string}> */
    public static function shops(): array
    {
        $out = [];
        if (TikTokShop::configured()) {
            foreach (TikTokShop::shops() as $s) {
                $out[] = ['key' => 'tiktok:' . $s['shop_id'], 'platform' => 'tiktok', 'id' => (string) $s['shop_id'], 'name' => (string) ($s['shop_name'] ?: $s['shop_id'])];
            }
        }
        if (Shopee::configured()) {
            foreach (Shopee::shops() as $s) {
                $out[] = ['key' => 'shopee:' . $s['shop_id'], 'platform' => 'shopee', 'id' => (string) $s['shop_id'], 'name' => (string) ($s['shop_name'] ?: $s['shop_id'])];
            }
        }
        return $out;
    }

    /** Shop theo khoá "tiktok:ID"; để trống = shop đầu tiên. */
    public static function shop(string $key): ?array
    {
        $all = self::shops();
        foreach ($all as $s) {
            if ($s['key'] === $key) {
                return $s;
            }
        }
        return $key === '' ? ($all[0] ?? null) : null;
    }

    /** @return array{at:int,error:string,scope:bool} trạng thái lần tải gần nhất */
    public static function state(array $shop): array
    {
        $s = json_decode((string) Settings::get('flash_' . $shop['key'], ''), true);
        return is_array($s) ? $s : ['at' => 0, 'error' => '', 'scope' => false];
    }

    /** Lỗi do app chưa có quyền khuyến mãi (105005 / no_permission...). */
    public static function isScope(string $m): bool
    {
        return (bool) preg_match('/105005|\bscope\b|access denied|no_permission|not authorized/i', $m);
    }

    // ------------------------------------------------------------------ Tải danh sách

    /** Tải flash sale của shop từ sàn về CRM. Ghi lại lỗi để trang hiện đúng hướng dẫn. */
    public static function sync(array $shop): int
    {
        self::db();
        try {
            $n = $shop['platform'] === 'tiktok' ? self::syncTikTok($shop) : self::syncShopee($shop);
            Settings::set('flash_' . $shop['key'], json_encode(['at' => time(), 'error' => '', 'scope' => false]));
            return $n;
        } catch (Throwable $e) {
            Settings::set('flash_' . $shop['key'], json_encode(['at' => time(), 'error' => mb_substr($e->getMessage(), 0, 500), 'scope' => self::isScope($e->getMessage())], JSON_UNESCAPED_UNICODE));
            throw $e;
        }
    }

    /** Lịch chạy nền: tải lại mỗi shop 30 phút / lần, kể cả khi thiếu quyền, để shop vừa uỷ quyền lại là chạy ngay. */
    public static function auto(int $deadline): array
    {
        $out = [];
        foreach (self::shops() as $s) {
            $st = self::state($s);
            if (time() > $deadline - 20 || time() - $st['at'] < 1800) {
                continue;
            }
            try {
                $out[] = 'Flash sale ' . $s['name'] . ': ' . self::sync($s);
            } catch (Throwable $e) {
                $out[] = 'Flash sale ' . $s['name'] . ' LỖI: ' . mb_substr($e->getMessage(), 0, 160);
            }
        }
        return $out;
    }

    private static function save(array $shop, array $r): void
    {
        self::db()->prepare('INSERT INTO mkt_flash_sales (platform, shop_id, id, title, status, begin_time, end_time, locked, items_json, update_time) VALUES (?,?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE title = VALUES(title), status = VALUES(status), begin_time = VALUES(begin_time), end_time = VALUES(end_time), locked = VALUES(locked),
                items_json = COALESCE(VALUES(items_json), items_json), update_time = VALUES(update_time)')
            ->execute([$shop['platform'], $shop['id'], $r['id'], mb_substr($r['title'], 0, 190), $r['status'], $r['begin'], $r['end'], $r['locked'] ? 1 : 0,
                $r['items'] === null ? null : json_encode($r['items'], JSON_UNESCAPED_UNICODE), $r['update']]);
    }

    /** @return array<string,array{update_time:int,has:bool}> */
    private static function known(array $shop): array
    {
        $st = self::db()->prepare('SELECT id, update_time, items_json IS NOT NULL has FROM mkt_flash_sales WHERE platform = ? AND shop_id = ?');
        $st->execute([$shop['platform'], $shop['id']]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[(string) $r['id']] = ['update_time' => (int) $r['update_time'], 'has' => (bool) $r['has']];
        }
        return $out;
    }

    /** TikTok lúc trả giây, lúc trả mili giây (update_time thật là mili giây). */
    private static function sec(mixed $t): int
    {
        return (int) ((float) $t > 1e11 ? (float) $t / 1000 : $t);
    }

    private static function syncTikTok(array $shop): int
    {
        $tk = TikTokShop::freshShop($shop['id']);
        $known = self::known($shop);
        $token = '';
        $n = 0;
        $detail = 25; // số flash sale lấy chi tiết sản phẩm mỗi lượt
        for ($i = 0; $i < 5; $i++) {
            $res = TikTokShop::shopCall($tk, 'POST', self::API . '/search', [], ['activity_type' => 'FLASHSALE', 'page_size' => 50, 'page_token' => $token]);
            foreach ($res['activities'] ?? [] as $a) {
                if (empty($a['id'])) {
                    continue;
                }
                $id = (string) $a['id'];
                $up = self::sec($a['update_time'] ?? 0);
                $items = null;
                if ($detail > 0 && (!($known[$id]['has'] ?? false) || $known[$id]['update_time'] !== $up)) {
                    $detail--;
                    $items = self::tiktokItems(TikTokShop::shopCall($tk, 'GET', self::API . '/' . rawurlencode($id)));
                }
                self::save($shop, ['id' => $id, 'title' => (string) ($a['title'] ?? ''), 'status' => (string) ($a['status'] ?? ''), 'begin' => self::sec($a['begin_time'] ?? 0),
                    'end' => self::sec($a['end_time'] ?? 0), 'locked' => in_array('IMMUTABLE', (array) ($a['activity_commands'] ?? []), true), 'items' => $items, 'update' => $up]);
                $n++;
            }
            $token = (string) ($res['next_page_token'] ?? '');
            if ($token === '') {
                break;
            }
        }
        return $n;
    }

    /** @return list<array{product:string,sku:string,price:float,qty:int,per:int}> qty / per = -1 là không giới hạn */
    private static function tiktokItems(array $d): array
    {
        $out = [];
        foreach ($d['products'] ?? [] as $p) {
            foreach (($p['skus'] ?? []) ?: [null] as $s) {
                $x = $s ?? $p;
                $out[] = ['product' => (string) ($p['id'] ?? ''), 'sku' => (string) ($s['id'] ?? ''), 'price' => (float) ($x['activity_price']['amount'] ?? 0),
                    'qty' => (int) ($x['quantity_limit'] ?? -1), 'per' => (int) ($x['quantity_per_user'] ?? -1)];
            }
        }
        return $out;
    }

    private static function syncShopee(array $shop): int
    {
        $sp = Shopee::freshShop((int) $shop['id']);
        $known = self::known($shop);
        $old = 20; // số đợt đã xong lấy chi tiết mỗi lượt (chỉ cần lấy 1 lần) để dùng nút Tạo lại
        $n = 0;
        foreach ([1, 2, 3] as $type) { // 1 sắp chạy, 2 đang chạy, 3 đã xong
            $res = Shopee::call(self::SP . 'get_shop_flash_sale_list', ['type' => $type, 'offset' => 0, 'limit' => $type === 3 ? 20 : 100], $sp);
            foreach ($res['response']['flash_sale_list'] ?? $res['flash_sale_list'] ?? [] as $f) {
                $id = (string) ($f['flash_sale_id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $items = null;
                if ($type !== 3 || (!($known[$id]['has'] ?? false) && $old-- > 0)) {
                    $d = Shopee::call(self::SP . 'get_shop_flash_sale_items', ['flash_sale_id' => (int) $id, 'offset' => 0, 'limit' => 100], $sp)['response'] ?? [];
                    $items = [];
                    foreach ($d['models'] ?? [] as $m) {
                        $items[] = ['product' => (string) $m['item_id'], 'sku' => (string) $m['model_id'], 'price' => (float) ($m['input_promotion_price'] ?? 0), 'qty' => (int) ($m['campaign_stock'] ?? -1), 'per' => (int) ($m['purchase_limit'] ?? 0) ?: -1];
                    }
                    foreach ($d['item_info'] ?? [] as $m) {
                        if (isset($m['input_promotion_price'])) { // sản phẩm không có phân loại
                            $items[] = ['product' => (string) $m['item_id'], 'sku' => '', 'price' => (float) $m['input_promotion_price'], 'qty' => (int) ($m['campaign_stock'] ?? -1), 'per' => (int) ($m['purchase_limit'] ?? 0) ?: -1];
                        }
                    }
                }
                $status = match ((int) ($f['status'] ?? 1)) {
                    0, 2 => 'DEACTIVATED',
                    3 => 'NOT_EFFECTIVE',
                    default => [1 => 'NOT_START', 2 => 'ONGOING', 3 => 'EXPIRED'][$type],
                };
                self::save($shop, ['id' => $id, 'title' => 'Flash sale ' . date('H:i d/m', (int) ($f['start_time'] ?? 0)), 'status' => $status, 'begin' => (int) ($f['start_time'] ?? 0),
                    'end' => (int) ($f['end_time'] ?? 0), 'locked' => $status === 'NOT_EFFECTIVE', 'items' => $items, 'update' => 0]);
                $n++;
            }
        }
        return $n;
    }

    /** Danh sách đã lưu: đang chạy, sắp chạy trước rồi tới đã xong. Trạng thái tính lại theo giờ hiện tại. */
    public static function all(array $shop, int $limit = 60): array
    {
        $st = self::db()->prepare("SELECT * FROM mkt_flash_sales WHERE platform = ? AND shop_id = ?
            ORDER BY (status IN ('ONGOING','NOT_START','DRAFT') AND end_time > ?) DESC, begin_time DESC LIMIT " . max(1, min(300, $limit)));
        $st->execute([$shop['platform'], $shop['id'], time()]);
        $names = [];
        foreach (self::skuRows($shop) as $r) {
            $names[$r['product'] . ':' . $r['sku']] = $r;
            $names[$r['product'] . ':'] ??= $r;
        }
        $out = [];
        foreach ($st->fetchAll() as $r) {
            if ($r['status'] === 'NOT_START' && (int) $r['begin_time'] <= time()) {
                $r['status'] = 'ONGOING';
            }
            if ($r['status'] === 'ONGOING' && (int) $r['end_time'] <= time()) {
                $r['status'] = 'EXPIRED';
            }
            $r['items'] = [];
            foreach (json_decode((string) $r['items_json'], true) ?: [] as $i) {
                $p = $names[$i['product'] . ':' . $i['sku']] ?? null;
                $r['items'][] = $i + ['title' => $p['title'] ?? 'Sản phẩm ' . $i['product'], 'variant' => $i['sku'] !== '' ? ($p['variant'] ?? '') : '', 'code' => $p['code'] ?? '', 'list' => $p['price'] ?? null];
            }
            $out[] = $r;
        }
        return $out;
    }

    // ------------------------------------------------------------------ Sản phẩm để chọn

    /** SKU đang bán của shop (dữ liệu CRM đã đồng bộ). */
    private static function skuRows(array $shop, bool $selling = false): array
    {
        if ($shop['platform'] === 'tiktok') {
            $sql = 'SELECT product_id product, sku_id sku, title, variant, seller_sku code, price, stock, image_thumb image FROM tiktok_products WHERE shop_id = ?'
                . ($selling ? " AND product_status IN ('ACTIVATE','LIVE') AND stock > 0 AND price > 0" : '');
            $db = TikTokShop::db();
        } else {
            $sql = 'SELECT item_id product, model_id sku, title, variant, seller_sku code, price, stock, image_url image FROM shopee_products WHERE shop_id = ?'
                . ($selling ? " AND product_status = 'NORMAL' AND stock > 0 AND price > 0" : '');
            $db = Shopee::db();
        }
        $st = $db->prepare($sql . ' ORDER BY title, product, variant');
        $st->execute([$shop['id']]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $r['product'] = (string) $r['product'];
            $r['sku'] = (string) $r['sku'] === '0' ? '' : (string) $r['sku'];
            $r['price'] = $r['price'] === null ? null : (float) $r['price'];
            $r['stock'] = (int) $r['stock'];
            $r['image'] = str_starts_with((string) $r['image'], 'http') ? $r['image'] : '';
            $out[] = $r;
        }
        return $out;
    }

    /** SKU kèm giá vốn, giá bán thấp nhất + số bán 30 ngày. SKU bán chạy đứng trước. */
    public static function products(array $shop): array
    {
        $cost = [];
        foreach (Records::query('SELECT sku, tiktok_sku, shopee_sku, cost FROM ka_products WHERE cost IS NOT NULL AND cost > 0') as $p) {
            foreach ([(string) $p[$shop['platform'] . '_sku'], (string) $p['sku']] as $k) {
                if ($k !== '') {
                    $cost[$k] ??= (float) $p['cost'];
                }
            }
        }
        $tt = $shop['platform'] === 'tiktok';
        $st = self::db()->prepare('SELECT items_json FROM ' . ($tt ? 'tiktok_orders' : 'shopee_orders') . " WHERE shop_id = ? AND create_time >= ? AND order_status NOT IN ('CANCELLED','UNPAID','IN_CANCEL')");
        $st->execute([$shop['id'], time() - 30 * 86400]);
        $low = $sold = [];
        while (($j = $st->fetchColumn()) !== false) {
            foreach (json_decode((string) $j, true) ?: [] as $i) {
                $k = (string) ($i['sku'] ?? '');
                if ($k === '' || (float) ($i['price'] ?? 0) <= 0) {
                    continue; // quà tặng 0đ không tính là giá thấp nhất
                }
                $low[$k] = min($low[$k] ?? INF, (float) $i['price']);
                $sold[$k] = ($sold[$k] ?? 0) + (int) ($i['qty'] ?? 1);
            }
        }
        $rows = self::skuRows($shop, true);
        foreach ($rows as &$r) {
            $c = (string) $r['code'];
            $r['cost'] = $c !== '' ? ($cost[$c] ?? null) : null;
            $r['low30'] = $c !== '' ? ($low[$c] ?? null) : null;
            $r['sold30'] = $c !== '' ? ($sold[$c] ?? 0) : 0;
        }
        unset($r);
        usort($rows, static fn ($a, $b) => $b['sold30'] <=> $a['sold30']);
        return $rows;
    }

    /** Tỉ lệ tiền về ví / giá bán sản phẩm (trước voucher) của đơn đã quyết toán 30 ngày (null = chưa đủ số liệu). */
    public static function payoutRatio(array $shop): ?float
    {
        [$o, $s, $k] = $shop['platform'] === 'tiktok' ? ['tiktok_orders', 'tiktok_settlements', 'order_id'] : ['shopee_orders', 'shopee_settlements', 'order_sn'];
        $st = self::db()->prepare("SELECT SUM(s.settlement) st, SUM(COALESCE(o.items_value, o.total_amount)) tot, COUNT(*) n FROM $s s JOIN $o o ON o.shop_id = s.shop_id AND o.$k = s.$k
            WHERE s.shop_id = ? AND s.status = 'SETTLED' AND o.create_time >= ? AND o.total_amount > 0 AND s.settlement > 0");
        $st->execute([$shop['id'], time() - 30 * 86400]);
        $a = $st->fetch();
        return $a && (int) $a['n'] >= 5 && (float) $a['tot'] > 0 ? min(1.0, (float) $a['st'] / (float) $a['tot']) : null;
    }

    // ------------------------------------------------------------------ Tạo / dừng

    /** Khung giờ Shopee còn đăng ký được trong 7 ngày tới. */
    public static function slots(array $shop): array
    {
        $r = Shopee::call(self::SP . 'get_time_slot_id', ['start_time' => time() + 60, 'end_time' => time() + 7 * 86400], Shopee::freshShop((int) $shop['id']))['response'] ?? [];
        return array_values(array_filter($r['time_slot_list'] ?? $r, static fn ($s) => is_array($s) && !empty($s['timeslot_id'])));
    }

    /** Điều kiện Shopee đặt cho sản phẩm vào flash sale của shop, viết thành câu. @return list<string> */
    public static function criteria(array $shop): array
    {
        $r = Shopee::call(self::SP . 'get_item_criteria', [], Shopee::freshShop((int) $shop['id']))['response'] ?? [];
        $cats = [];
        foreach ($r['pair_ids'] ?? [] as $p) {
            foreach ($p['category_list'] ?? [] as $c) {
                $cats[(string) ($p['criteria_id'] ?? '')][] = (int) ($c['category_id'] ?? 0) === 0 ? 'Mọi ngành hàng' : (string) ($c['name'] ?? '');
            }
        }
        $out = [];
        foreach ($r['criteria'] ?? [] as $c) {
            if ($cats && empty($cats[(string) ($c['criteria_id'] ?? '')])) {
                continue; // điều kiện không áp cho ngành hàng nào của shop
            }
            $v = static fn (string $k): float => (float) ($c[$k] ?? -1);
            $t = [];
            $range = static function (string $a, string $b, string $label, callable $f) use ($v, &$t): void {
                [$x, $y] = [$v($a), $v($b)];
                if ($x > 0 && $y > 0) {
                    $t[] = $label . ' từ ' . $f($x) . ' đến ' . $f($y);
                } elseif ($x > 0 || $y > 0) {
                    $t[] = $label . ($x > 0 ? ' từ ' . $f($x) : ' tối đa ' . $f($y));
                }
            };
            $range('min_discount', 'max_discount', 'giảm', static fn ($n) => num($n) . '%');
            $range('min_discount_price', 'max_discount_price', 'giá flash', static fn ($n) => vnd($n / 100000));
            $range('min_promo_stock', 'max_promo_stock', 'số suất', static fn ($n) => num($n));
            if (!empty($c['need_lowest_price'])) {
                $t[] = 'giá thấp hơn mức thấp nhất 7 ngày qua';
            }
            foreach (['min_product_rating' => 'đánh giá từ %s sao', 'min_likes' => 'từ %s lượt thích', 'min_order_total' => 'từ %s đơn trong 30 ngày', 'max_days_to_ship' => 'giao hàng trong %s ngày',
                'min_repetition_day' => 'cùng sản phẩm phải cách nhau %s ngày'] as $k => $f) {
                if ($v($k) > 0) {
                    $t[] = sprintf($f, num($v($k), $k === 'min_product_rating' ? 1 : 0));
                }
            }
            if (!empty($c['must_not_pre_order'])) {
                $t[] = 'không phải hàng đặt trước';
            }
            if ($t) {
                $who = array_values(array_unique(array_filter($cats[(string) ($c['criteria_id'] ?? '')] ?? [])));
                $out[] = ($who ? implode(', ', array_slice($who, 0, 4)) . (count($who) > 4 ? ' và ' . (count($who) - 4) . ' ngành khác' : '') . ': ' : '') . implode(', ', $t) . '.';
            }
        }
        return $out;
    }

    /**
     * Đăng ký cùng sản phẩm cho nhiều khung giờ Shopee. Khung nào lỗi thì báo riêng, các khung khác vẫn tạo.
     * @param list<int> $slots @return array{ok:list<string>,bad:list<string>}
     */
    public static function createShopeeMany(array $shop, array $slots, array $items): array
    {
        $slots = array_values(array_unique(array_filter($slots)));
        if (!$slots) {
            throw new FlashSaleError('Chọn ít nhất 1 khung giờ flash sale của Shopee.');
        }
        if (count($slots) > self::MAX_SLOTS) {
            throw new FlashSaleError('Mỗi lần tạo tối đa ' . self::MAX_SLOTS . ' khung giờ.');
        }
        $name = [];
        foreach (self::slots($shop) as $s) {
            $name[(int) $s['timeslot_id']] = date('d/m H:i', (int) $s['start_time']);
        }
        $ok = $bad = [];
        foreach ($slots as $s) {
            if (!isset($name[$s])) {
                $bad[] = 'Có khung giờ đã qua hoặc không còn nhận đăng ký';
                continue;
            }
            try {
                [, $no] = self::createShopee($shop, $s, $items);
                $ok[] = $name[$s];
                foreach ($no as $x) {
                    $bad[] = $name[$s] . ' bỏ ' . $x;
                }
            } catch (Throwable $e) {
                $bad[] = $name[$s] . ' chưa tạo được: ' . $e->getMessage();
            }
        }
        if (!$ok) {
            throw new FlashSaleError(implode(' · ', array_unique($bad)));
        }
        return ['ok' => $ok, 'bad' => array_values(array_unique($bad))];
    }

    /**
     * Kiểm tra + gom dữ liệu form: $rows = ["product:sku" => ['price','qty','per']].
     * @return list<array{product:string,sku:string,price:int,qty:int,per:int}>
     */
    public static function clean(array $shop, array $picked, array $price, array $qty, array $per): array
    {
        $have = [];
        foreach (self::skuRows($shop, true) as $r) {
            $have[$r['product'] . ':' . $r['sku']] = $r;
        }
        $max = $shop['platform'] === 'tiktok' ? 99 : 1000000;
        $int = static fn ($v): int => (int) preg_replace('/\D/', '', (string) (is_scalar($v) ? $v : ''));
        $out = [];
        foreach (array_unique(array_filter($picked, 'is_string')) as $k) {
            $r = $have[$k] ?? throw new FlashSaleError('Có sản phẩm không còn bán hoặc hết hàng, tải lại trang rồi chọn lại.');
            $name = '"' . mb_strimwidth($r['title'], 0, 50, '…') . ($r['variant'] !== '' ? ' / ' . $r['variant'] : '') . '"';
            $p = $int($price[$k] ?? '');
            $q = $int($qty[$k] ?? '');
            $u = $int($per[$k] ?? '');
            if ($p < 1000) {
                throw new FlashSaleError("Nhập giá flash cho $name (tối thiểu 1.000đ).");
            }
            if ($p >= $r['price']) {
                throw new FlashSaleError("Giá flash của $name phải thấp hơn giá đang bán (" . vnd($r['price']) . ').');
            }
            if ($q > $max || $u > $max) {
                throw new FlashSaleError("$name: TikTok chỉ cho giới hạn số lượng từ 1 đến 99 mỗi SKU, hoặc bỏ trống = không giới hạn.");
            }
            if ($q > $r['stock']) {
                throw new FlashSaleError("$name chỉ còn {$r['stock']} trong kho sàn.");
            }
            if ($shop['platform'] === 'shopee' && $q < 1) {
                throw new FlashSaleError("Shopee bắt buộc nhập số lượng flash sale cho $name.");
            }
            $out[] = ['product' => $r['product'], 'sku' => $r['sku'], 'price' => $p, 'qty' => $q ?: -1, 'per' => $u ?: -1];
        }
        if (!$out) {
            throw new FlashSaleError('Chọn ít nhất 1 sản phẩm.');
        }
        if (count($out) > self::MAX_SKUS) {
            throw new FlashSaleError('Mỗi flash sale tối đa ' . self::MAX_SKUS . ' SKU.');
        }
        return $out;
    }

    /** Tạo flash sale trên TikTok Shop. Thêm sản phẩm lỗi => dừng luôn flash sale rỗng để không để lại rác. */
    public static function createTikTok(array $shop, string $title, int $begin, int $end, array $items): string
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 50) {
            throw new FlashSaleError('Tên flash sale từ 1 đến 50 ký tự.');
        }
        if ($begin < time() + 60) {
            throw new FlashSaleError('Giờ bắt đầu phải sau thời điểm hiện tại.');
        }
        if ($end - $begin < 600 || $end - $begin > self::MAX_HOURS * 3600) {
            throw new FlashSaleError('Flash sale dài từ 10 phút đến 3 ngày.');
        }
        $products = [];
        foreach ($items as $i) {
            $products[$i['product']] ??= ['id' => $i['product'], 'quantity_limit' => -1, 'quantity_per_user' => -1, 'skus' => []];
            $products[$i['product']]['skus'][] = ['id' => $i['sku'], 'activity_price_amount' => (string) $i['price'], 'quantity_limit' => $i['qty'], 'quantity_per_user' => $i['per']];
        }
        $tk = TikTokShop::freshShop($shop['id']);
        $id = (string) (TikTokShop::shopCall($tk, 'POST', self::API, [], ['title' => $title, 'activity_type' => 'FLASHSALE', 'product_level' => 'VARIATION',
            'begin_time' => $begin, 'end_time' => $end])['activity_id'] ?? '');
        if ($id === '') {
            throw new FlashSaleError('TikTok không trả mã flash sale. Mở Seller Center kiểm tra trước khi tạo lại.');
        }
        try {
            TikTokShop::shopCall($tk, 'PUT', self::API . '/' . $id . '/products', [], ['activity_id' => $id, 'products' => array_values($products)]);
        } catch (Throwable $e) {
            $left = '';
            try {
                TikTokShop::shopCall($tk, 'POST', self::API . '/' . $id . '/deactivate', [], []);
            } catch (Throwable) {
                $left = ' Flash sale "' . $title . '" vẫn còn trên TikTok (chưa đủ sản phẩm), vào Seller Center để dừng.';
            }
            throw new FlashSaleError('TikTok không nhận sản phẩm nên chưa tạo flash sale: ' . $e->getMessage() . $left);
        }
        return $id;
    }

    /** Đăng ký 1 khung giờ flash sale của shop trên Shopee. @return array{0:string,1:list<string>} [mã, sản phẩm bị từ chối] */
    public static function createShopee(array $shop, int $slot, array $items): array
    {
        if ($slot <= 0) {
            throw new FlashSaleError('Chọn khung giờ flash sale của Shopee.');
        }
        $list = [];
        foreach ($items as $i) {
            $p = $i['product'];
            $list[$p] ??= ['item_id' => (int) $p, 'purchase_limit' => 0];
            $list[$p]['purchase_limit'] = max($list[$p]['purchase_limit'], $i['per'] > 0 ? $i['per'] : 0);
            if ($i['sku'] === '') {
                $list[$p] += ['item_input_promo_price' => $i['price'], 'item_stock' => $i['qty']];
            } else {
                $list[$p]['models'][] = ['model_id' => (int) $i['sku'], 'input_promo_price' => $i['price'], 'stock' => $i['qty']];
            }
        }
        $sp = Shopee::freshShop((int) $shop['id']);
        $id = (int) (Shopee::call(self::SP . 'create_shop_flash_sale', [], $sp, ['timeslot_id' => $slot])['response']['flash_sale_id'] ?? 0);
        if (!$id) {
            throw new FlashSaleError('Shopee không trả mã flash sale. Mở Kênh Người Bán kiểm tra trước khi tạo lại.');
        }
        $bad = [];
        $err = null;
        try {
            foreach (Shopee::call(self::SP . 'add_shop_flash_sale_items', [], $sp, ['flash_sale_id' => $id, 'items' => array_values($list)])['response']['failed_items'] ?? [] as $f) {
                $why = implode('; ', array_filter(array_column((array) ($f['unqualified_conditions'] ?? []), 'unqualified_msg'))) ?: (string) ($f['err_msg'] ?? '');
                $bad[] = 'SP ' . ($f['item_id'] ?? '') . (!empty($f['model_id']) ? '/' . $f['model_id'] : '') . ': ' . $why;
            }
        } catch (Throwable $e) {
            $err = $e->getMessage();
        }
        if ($err !== null || count($bad) >= count($items)) {
            try {
                Shopee::call(self::SP . 'delete_shop_flash_sale', [], $sp, ['flash_sale_id' => $id]);
            } catch (Throwable) {
            }
            throw new FlashSaleError('Shopee không nhận sản phẩm nên chưa tạo flash sale: ' . ($err ?? implode(' · ', $bad)));
        }
        return [(string) $id, $bad];
    }

    /** Dừng flash sale trên sàn. Shopee: chưa chạy thì xoá khung giờ, đang chạy thì tắt. */
    public static function stop(array $shop, string $id): string
    {
        $st = self::db()->prepare('SELECT * FROM mkt_flash_sales WHERE platform = ? AND shop_id = ? AND id = ?');
        $st->execute([$shop['platform'], $shop['id'], $id]);
        $r = $st->fetch() ?: throw new FlashSaleError('Không tìm thấy flash sale này.');
        if ($shop['platform'] === 'tiktok') {
            TikTokShop::shopCall(TikTokShop::freshShop($shop['id']), 'POST', self::API . '/' . rawurlencode($id) . '/deactivate', [], []);
        } elseif ((int) $r['begin_time'] > time()) {
            Shopee::call(self::SP . 'delete_shop_flash_sale', [], Shopee::freshShop((int) $shop['id']), ['flash_sale_id' => (int) $id]);
        } else {
            Shopee::call(self::SP . 'update_shop_flash_sale', [], Shopee::freshShop((int) $shop['id']), ['flash_sale_id' => (int) $id, 'status' => 2]);
        }
        self::db()->prepare("UPDATE mkt_flash_sales SET status = 'DEACTIVATED' WHERE platform = ? AND shop_id = ? AND id = ?")->execute([$shop['platform'], $shop['id'], $id]);
        return (string) $r['title'];
    }

    // ------------------------------------------------------------------ Chương trình của sàn (dán từ Seller Center)

    /**
     * Đọc chữ copy từ trang TikTok Seller Center > Marketing > Chiến dịch.
     * Mỗi chiến dịch kết thúc bằng 1 nút (Đăng ký ngay / Xem lại / Quản lý / Xem chi tiết) và 1 dòng trạng thái ngay sau.
     * @return list<array<string,mixed>>
     */
    public static function parsePrograms(string $text, ?int $now = null): array
    {
        $now ??= time();
        $lines = array_values(array_filter(array_map(static fn ($l) => trim((string) preg_replace('/[\s\x{00a0}\x{200b}]+/u', ' ', $l)), preg_split('/\R/u', $text) ?: []), static fn ($l) => $l !== ''));
        $time = static function (string $s): int {
            $d = DateTime::createFromFormat('j/n/Y G:i', $s, new DateTimeZone('Asia/Ho_Chi_Minh'));
            return $d ? $d->getTimestamp() : 0;
        };
        $out = [];
        $group = '';
        $begin = $end = 0;
        $buf = [];
        $btn = '';
        foreach ($lines as $n => $l) {
            if (preg_match('~^Thời gian diễn ra.*?(\d+/\d+/\d{4} \d+:\d+).*?-\s*(\d+/\d+/\d{4} \d+:\d+)~u', $l, $m)) {
                $group = (string) ($lines[$n - 1] ?? '');
                [$begin, $end, $buf] = [$time($m[1]), $time($m[2]), []];
                continue;
            }
            if ($group === '') {
                continue;
            }
            if (preg_match('/^(Đăng ký trong một|Đăng ký cùng lúc|Đăng ký tất cả|Đăng ký sản phẩm của bạn|Xem tất cả)/u', $l)) {
                $buf = [];
                continue;
            }
            // Ctrl+C trên Chrome bỏ mất chữ trên nút, nên mỗi chiến dịch kết thúc ở dòng trạng thái; nút chỉ giúp đoán trạng thái chắc hơn.
            if (in_array($l, ['Đăng ký ngay', 'Xem lại', 'Quản lý', 'Xem chi tiết'], true)) {
                $btn = $l;
                if (preg_match(self::NOTE, (string) ($lines[$n + 1] ?? ''))) {
                    continue;
                }
                $note = '';
            } elseif ($buf && preg_match(self::NOTE, $l)) {
                $note = $l;
            } else {
                if ($btn === '' || !preg_match(self::NOTE, $l)) {
                    $buf[] = $l;
                }
                $btn = '';
                continue;
            }
            if (!$buf) {
                $btn = '';
                continue;
            }
            $deadline = preg_match('/^Hết hạn đăng ký sau (\d+) (ngày|giờ|phút)/u', $note, $m) ? $now + (int) $m[1] * ['ngày' => 86400, 'giờ' => 3600, 'phút' => 60][$m[2]] : 0;
            $state = match (true) {
                str_starts_with($note, 'Không đủ điều kiện') => 'no',
                str_starts_with($note, 'Đã đóng') => 'closed',
                $btn === 'Quản lý' || $note === 'Đã đăng ký' => 'joined',
                $btn === 'Xem lại' || ($btn === '' && str_starts_with($note, 'Đã xét duyệt')) => 'review',
                $btn === 'Đăng ký ngay' || ($btn === '' && str_starts_with($note, 'Hết hạn đăng ký sau')) => 'open',
                default => 'no',
            };
            $name = array_shift($buf);
            $benefit = '';
            $tags = [];
            foreach ($buf as $b) {
                if ($benefit === '' && preg_match('/voucher|giảm|%/iu', $b)) {
                    $benefit = $b;
                } else {
                    $tags[] = $b;
                }
            }
            $buf = [];
            $btn = '';
            $out[] = ['id' => sha1('tiktok|' . $group . '|' . $name), 'group_name' => mb_substr($group, 0, 255), 'name' => mb_substr($name, 0, 255), 'benefit' => mb_substr($benefit, 0, 255),
                'tags' => mb_substr(implode(' · ', $tags), 0, 255), 'state' => $state, 'note' => mb_substr($note, 0, 120),
                'begin_time' => $begin, 'end_time' => $end, 'deadline' => $deadline, 'seen_at' => $now];
        }
        return $out;
    }

    public static function savePrograms(string $text): int
    {
        if (preg_match('~^\s*https?://\S+\s*$~', $text)) {
            throw new FlashSaleError('Ô này cần nội dung trang, không phải đường link. Mở link đó, bấm Ctrl+A rồi Ctrl+C để copy nội dung trang, sau đó dán lại vào ô này.');
        }
        $rows = self::parsePrograms($text);
        if (!$rows) {
            throw new FlashSaleError('Không đọc được chiến dịch nào. Mở trang Chiến dịch trong Seller Center (tiếng Việt), bấm Ctrl+A rồi Ctrl+C và dán lại toàn bộ.');
        }
        $st = self::db()->prepare('REPLACE INTO mkt_programs (id, group_name, name, benefit, tags, state, note, begin_time, end_time, deadline, seen_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($rows as $r) {
            $st->execute(array_values($r));
        }
        return count($rows);
    }

    /** Chương trình còn hiệu lực: đăng ký được trước, gần hết hạn trước. */
    public static function programs(): array
    {
        $st = self::db()->prepare("SELECT * FROM mkt_programs WHERE (end_time = 0 OR end_time > ?) AND NOT (state = 'open' AND deadline > 0 AND deadline < ?)
            ORDER BY FIELD(state, 'open', 'review', 'joined', 'no', 'closed'), deadline = 0, deadline, name LIMIT 300");
        $st->execute([time(), time()]);
        return $st->fetchAll();
    }

    public static function removeProgram(string $id): void
    {
        self::db()->prepare('DELETE FROM mkt_programs WHERE id = ?')->execute([$id]);
    }
}

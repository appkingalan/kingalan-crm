<?php
declare(strict_types=1);

final class ShipPrintError extends RuntimeException
{
}

/**
 * In đơn sàn (?p=in-don-san): đơn cần giao của TikTok Shop / Shopee, lọc theo kho, gom đơn có sản phẩm và số lượng giống hệt nhau để in một lượt.
 * - Mỗi dòng mkt_ship_parts = phần của 1 đơn nằm trong 1 kiện (package). In nhãn theo kiện: đơn gộp dùng chung kiện, đơn tách có nhiều kiện.
 * - Dữ liệu đến cùng lúc đồng bộ đơn (remember() trong saveOrders), nút "Tải đơn mới" hỏi thẳng sàn các đơn đang chờ giao.
 * - Nhãn: TikTok = Get Package Shipping Document (cần quyền Fulfillment Basic); Shopee = create / result / download_shipping_document.
 * - "Chuẩn bị hàng" (ship) chỉ chạy khi người dùng bấm và xác nhận; CRM không tự xác nhận giao đơn nào.
 */
final class ShipPrint
{
    public const STATES = ['cho' => 'Cần chuẩn bị hàng', 'in' => 'Chờ lấy hàng (in nhãn)'];
    public const MAX = 200; // số kiện tối đa 1 lần in, để file nhãn không quá nặng
    public const SHIP_MAX = 20; // số kiện 1 lần gọi xác nhận giao
    private const TT_STATE = ['AWAITING_SHIPMENT' => 'cho', 'AWAITING_COLLECTION' => 'in', 'PARTIALLY_SHIPPING' => 'cho'];
    private const TT_PKG = ['TO_FULFILL' => 'cho', 'PROCESSING' => 'in', 'FULFILLING' => 'xong', 'COMPLETED' => 'xong', 'CANCELLED' => 'xong'];
    private const SP_STATE = ['READY_TO_SHIP' => 'cho', 'RETRY_SHIP' => 'cho', 'PROCESSED' => 'in'];
    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo() ?? throw new ShipPrintError('Chưa kết nối được cơ sở dữ liệu.');
        if (!self::$ready) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mkt_ship_parts (
                platform VARCHAR(10) NOT NULL,
                shop_id VARCHAR(40) NOT NULL,
                order_id VARCHAR(40) NOT NULL,
                package_id VARCHAR(60) NOT NULL DEFAULT '',
                state VARCHAR(8) NOT NULL DEFAULT 'cho',
                warehouse_id VARCHAR(40) NOT NULL DEFAULT '',
                provider VARCHAR(120) NOT NULL DEFAULT '',
                tracking VARCHAR(80) NOT NULL DEFAULT '',
                self_ship TINYINT NOT NULL DEFAULT 0,
                cancel_req TINYINT NOT NULL DEFAULT 0,
                note VARCHAR(500) NOT NULL DEFAULT '',
                items_json MEDIUMTEXT NULL,
                create_time INT UNSIGNED NOT NULL DEFAULT 0,
                due_time INT UNSIGNED NOT NULL DEFAULT 0,
                seen_at INT UNSIGNED NOT NULL DEFAULT 0,
                printed_at INT UNSIGNED NOT NULL DEFAULT 0,
                printed_by VARCHAR(80) NOT NULL DEFAULT '',
                print_count INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (platform, shop_id, order_id, package_id),
                KEY idx_state (state),
                KEY idx_pkg (package_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::$ready = true;
        }
        return $pdo;
    }

    // ------------------------------------------------------------------ Lưu đơn từ sàn

    /** Gọi khi vừa nhận đơn từ sàn (dữ liệu gốc của API). Lỗi ở đây không được làm hỏng đồng bộ đơn. */
    public static function remember(string $platform, string $shopId, array $order): void
    {
        try {
            $id = (string) ($platform === 'tiktok' ? ($order['id'] ?? '') : ($order['order_sn'] ?? ''));
            if ($id !== '') {
                self::store($platform, $shopId, $id, $platform === 'tiktok' ? self::partsTikTok($order) : self::partsShopee($order));
            }
        } catch (Throwable $e) {
            error_log('ShipPrint: ' . $e->getMessage());
        }
    }

    /** @return array<string,array<string,mixed>> mã kiện => phần đơn còn phải giao; rỗng = không còn gì để in */
    private static function partsTikTok(array $o): array
    {
        $state = self::TT_STATE[$o['status'] ?? ''] ?? null;
        if ($state === null || ($o['fulfillment_type'] ?? '') === 'FULFILLMENT_BY_TIKTOK') { // kho TikTok tự đóng gói
            return [];
        }
        $out = [];
        foreach ($o['line_items'] ?? [] as $li) {
            $st = self::TT_PKG[$li['package_status'] ?? ''] ?? $state;
            if ($st === 'xong') {
                continue;
            }
            $pkg = (string) (($li['package_id'] ?? '') ?: (count($o['packages'] ?? []) === 1 ? ($o['packages'][0]['id'] ?? '') : ''));
            $out[$pkg] ??= ['state' => $st, 'warehouse_id' => (string) ($o['warehouse_id'] ?? ''), 'provider' => (string) (($li['shipping_provider_name'] ?? '') ?: ($o['shipping_provider'] ?? '')),
                'tracking' => (string) (($li['tracking_number'] ?? '') ?: ($o['tracking_number'] ?? '')), 'self_ship' => (int) (($o['shipping_type'] ?? '') === 'SELLER'),
                'cancel_req' => (int) !empty($o['is_buyer_request_cancel']), 'note' => (string) ($o['buyer_message'] ?? ''),
                'create_time' => (int) ($o['create_time'] ?? 0), 'due_time' => (int) (($o['rts_sla_time'] ?? 0) ?: ($o['shipping_due_time'] ?? 0)), 'items' => []];
            self::add($out[$pkg]['items'], ['product_id' => (string) ($li['product_id'] ?? ''), 'sku_id' => (string) ($li['sku_id'] ?? ''), 'name' => (string) ($li['product_name'] ?? ''),
                'model' => (string) ($li['sku_name'] ?? ''), 'sku' => trim((string) ($li['seller_sku'] ?? '')), 'img' => (string) ($li['sku_image'] ?? ''), 'qty' => max(1, (int) ($li['quantity'] ?? 1))]);
        }
        return $out;
    }

    private static function partsShopee(array $o): array
    {
        $state = self::SP_STATE[$o['order_status'] ?? ''] ?? null;
        if ($state === null || ($o['fulfillment_flag'] ?? '') === 'fulfilled_by_shopee') {
            return [];
        }
        $lines = [];
        foreach ($o['item_list'] ?? [] as $i) {
            $lines[($i['item_id'] ?? '') . '_' . (int) ($i['model_id'] ?? 0)] = ['product_id' => (string) ($i['item_id'] ?? ''), 'sku_id' => (string) (($i['model_id'] ?? 0) ?: ($i['item_id'] ?? '')),
                'name' => (string) ($i['item_name'] ?? ''), 'model' => (string) ($i['model_name'] ?? ''), 'sku' => trim((string) (($i['model_sku'] ?? '') ?: ($i['item_sku'] ?? ''))),
                'img' => (string) ($i['image_info']['image_url'] ?? ''), 'qty' => max(1, (int) ($i['model_quantity_purchased'] ?? 1)), 'wh' => (string) (is_array($i['product_location_id'] ?? null) ? ($i['product_location_id'][0] ?? '') : ($i['product_location_id'] ?? ''))];
        }
        $out = [];
        foreach (($o['package_list'] ?? []) ?: [[]] as $p) {
            $items = [];
            $wh = '';
            foreach (($p['item_list'] ?? []) ?: [] as $i) {
                $l = $lines[($i['item_id'] ?? '') . '_' . (int) ($i['model_id'] ?? 0)] ?? null;
                if ($l) {
                    $wh = (string) ($i['product_location_id'] ?? '') ?: ($wh ?: $l['wh']);
                    self::add($items, ['qty' => max(1, (int) ($i['model_quantity'] ?? 1))] + $l);
                }
            }
            if (!$items) {
                foreach ($lines as $l) {
                    $wh = $wh ?: $l['wh'];
                    self::add($items, $l);
                }
            }
            $out[(string) ($p['package_number'] ?? '')] = ['state' => $state, 'warehouse_id' => $wh, 'provider' => (string) (($p['shipping_carrier'] ?? '') ?: ($o['shipping_carrier'] ?? '')), 'tracking' => '', 'self_ship' => 0,
                'cancel_req' => 0, 'note' => (string) ($o['message_to_seller'] ?? ''), 'create_time' => (int) ($o['create_time'] ?? 0), 'due_time' => (int) ($o['ship_by_date'] ?? 0), 'items' => $items];
        }
        return $out;
    }

    /** Cùng 1 SKU người bán = cùng 1 món phải đóng gói, kể cả khi bán ở nhiều link hoặc nhiều shop. */
    private static function skuKey(array $i): string
    {
        return $i['sku'] !== '' ? 'S' . mb_strtoupper($i['sku']) : 'I' . ($i['sku_id'] ?: $i['name'] . '|' . $i['model']);
    }

    private static function add(array &$items, array $i): void
    {
        unset($i['wh']);
        $k = self::skuKey($i);
        if (isset($items[$k])) {
            $items[$k]['qty'] += $i['qty'];
        } else {
            $items[$k] = $i;
        }
    }

    private static function store(string $platform, string $shopId, string $orderId, array $parts): void
    {
        $db = self::db();
        $at = [$platform, $shopId, $orderId];
        if (!$parts) {
            $db->prepare("UPDATE mkt_ship_parts SET state = 'xong', seen_at = ? WHERE platform = ? AND shop_id = ? AND order_id = ? AND state <> 'xong'")->execute([time(), ...$at]);
            return;
        }
        $keys = array_map('strval', array_keys($parts));
        $db->prepare('DELETE FROM mkt_ship_parts WHERE platform = ? AND shop_id = ? AND order_id = ? AND package_id NOT IN (' . implode(',', array_fill(0, count($keys), '?')) . ')')->execute([...$at, ...$keys]);
        $cols = ['state', 'warehouse_id', 'provider', 'tracking', 'self_ship', 'cancel_req', 'note', 'items_json', 'create_time', 'due_time', 'seen_at'];
        $st = $db->prepare('INSERT INTO mkt_ship_parts (platform, shop_id, order_id, package_id, ' . implode(', ', $cols) . ') VALUES (' . implode(',', array_fill(0, 4 + count($cols), '?')) . ')
            ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $cols)));
        foreach ($parts as $pkg => $p) {
            $st->execute([...$at, (string) $pkg, $p['state'], $p['warehouse_id'], mb_substr($p['provider'], 0, 120), mb_substr($p['tracking'], 0, 80), $p['self_ship'], $p['cancel_req'], mb_substr($p['note'], 0, 500),
                json_encode(array_values($p['items']), JSON_UNESCAPED_UNICODE), $p['create_time'], $p['due_time'], time()]);
        }
    }

    // ------------------------------------------------------------------ Tải từ sàn

    /** @return array{at:int,error:string} */
    public static function state(array $shop): array
    {
        $s = json_decode((string) Settings::get('ship_' . $shop['key'], ''), true);
        return is_array($s) ? $s : ['at' => 0, 'error' => ''];
    }

    /** Tải mọi đơn đang chờ giao của shop; đơn đã rời trạng thái chờ giao thì hỏi lại để bỏ khỏi danh sách. */
    public static function refresh(array $shop, int $budget = 100): int
    {
        $t0 = time();
        self::db();
        try {
            $tt = $shop['platform'] === 'tiktok';
            [$ids, $done] = $tt ? TikTokShop::openOrders($shop['id'], $t0 + $budget) : Shopee::openOrders((int) $shop['id'], $t0 + $budget);
            if ($done) {
                $st = self::db()->prepare("SELECT DISTINCT order_id FROM mkt_ship_parts WHERE platform = ? AND shop_id = ? AND state <> 'xong' AND seen_at < ?");
                $st->execute([$shop['platform'], $shop['id'], $t0]);
                $gone = array_values(array_diff($st->fetchAll(PDO::FETCH_COLUMN), $ids));
                foreach (array_chunk($gone, 50) as $chunk) {
                    if (time() > $t0 + $budget) {
                        break;
                    }
                    $tt ? TikTokShop::reloadOrders($shop['id'], $chunk) : Shopee::reloadOrders((int) $shop['id'], $chunk);
                }
            }
            self::loadWarehouses($shop);
            self::probe($shop);
            Settings::set('ship_' . $shop['key'], json_encode(['at' => time(), 'error' => $done ? '' : 'Nhiều đơn quá, mới tải được một phần. Bấm "Tải đơn mới" lần nữa.'], JSON_UNESCAPED_UNICODE));
            return count($ids);
        } catch (Throwable $e) {
            Settings::set('ship_' . $shop['key'], json_encode(['at' => time(), 'error' => mb_substr($e->getMessage(), 0, 400)], JSON_UNESCAPED_UNICODE));
            throw $e;
        }
    }

    /** Lịch chạy nền: đồng bộ đơn 10 phút / lần đã tự cập nhật, ở đây rà lại toàn bộ đơn chờ giao 30 phút / lần. */
    public static function auto(int $deadline): array
    {
        $out = [];
        foreach (FlashSale::shops() as $s) {
            if (time() > $deadline - 40 || time() - self::state($s)['at'] < 1800) {
                continue;
            }
            try {
                $out[] = 'Đơn chờ in ' . $s['name'] . ': ' . self::refresh($s, 60);
            } catch (Throwable $e) {
                $out[] = 'Đơn chờ in ' . $s['name'] . ' LỖI: ' . mb_substr($e->getMessage(), 0, 160);
            }
        }
        self::db()->prepare("DELETE FROM mkt_ship_parts WHERE state = 'xong' AND seen_at < ?")->execute([time() - 60 * 86400]);
        return $out;
    }

    // ------------------------------------------------------------------ Kho

    /** Tên kho lấy từ sàn (TikTok cần quyền Logistics). Không lấy được thì trang vẫn chạy với mã kho, quản lý tự đặt tên. */
    private static function loadWarehouses(array $shop): void
    {
        try {
            $names = [];
            if ($shop['platform'] === 'tiktok') {
                foreach (TikTokShop::shopCall(TikTokShop::freshShop($shop['id']), 'GET', '/logistics/202309/warehouses')['warehouses'] ?? [] as $w) {
                    $names[(string) $w['id']] = (string) ($w['name'] ?? '');
                }
            } else {
                foreach (Shopee::call('/api/v2/shop/get_warehouse_detail', [], Shopee::freshShop((int) $shop['id']))['response'] ?? [] as $w) {
                    $names[(string) ($w['location_id'] ?? '')] = (string) ($w['warehouse_name'] ?? '');
                }
            }
            if ($names = array_filter($names)) {
                Settings::set('ship_wh_' . $shop['key'], json_encode($names, JSON_UNESCAPED_UNICODE));
            }
        } catch (Throwable) {
        }
    }

    /** Tên do quản lý đặt, dùng thay tên trên sàn. @return array<string,string> */
    public static function customNames(): array
    {
        $a = json_decode((string) Settings::get('ship_wh_names', ''), true);
        return is_array($a) ? $a : [];
    }

    public static function rename(array $names): void
    {
        $all = self::customNames();
        foreach ($names as $id => $n) {
            if (!is_string($n) || !preg_match('/^[\w-]{1,40}$/', (string) $id)) {
                continue;
            }
            $all[$id] = mb_substr(trim($n), 0, 60);
        }
        Settings::set('ship_wh_names', json_encode((object) array_filter($all, static fn ($n) => $n !== ''), JSON_UNESCAPED_UNICODE));
    }

    public static function warehouseName(string $shopKey, string $id): string
    {
        static $cache = [];
        if ($id === '') {
            return 'Kho mặc định';
        }
        $cache[$shopKey] ??= json_decode((string) Settings::get('ship_wh_' . $shopKey, ''), true) ?: [];
        return self::customNames()[$id] ?? $cache[$shopKey][$id] ?? 'Kho mã …' . substr($id, -6);
    }

    // ------------------------------------------------------------------ Danh sách kiện, nhóm giống nhau

    /**
     * Kiện đang chờ giao, đơn gộp chung kiện nằm chung 1 dòng.
     * @param list<string>|null $only chỉ lấy các khoá này
     * @return array<string,array<string,mixed>>
     */
    public static function units(?array $only = null): array
    {
        $shops = array_column(FlashSale::shops(), null, 'key');
        $out = [];
        foreach (self::db()->query("SELECT * FROM mkt_ship_parts WHERE state <> 'xong' ORDER BY create_time, order_id")->fetchAll() as $r) {
            $sk = $r['platform'] . ':' . $r['shop_id'];
            if (!isset($shops[$sk])) { // shop đã ngắt kết nối
                continue;
            }
            $key = $sk . '|' . ($r['package_id'] !== '' ? $r['package_id'] : 'o' . $r['order_id']);
            if ($only !== null && !in_array($key, $only, true)) {
                continue;
            }
            $u = &$out[$key];
            $u ??= ['key' => $key, 'shop' => $shops[$sk], 'package' => (string) $r['package_id'], 'state' => $r['state'], 'wh' => (string) $r['warehouse_id'], 'provider' => (string) $r['provider'], 'tracking' => (string) $r['tracking'],
                'self_ship' => false, 'cancel' => false, 'notes' => [], 'orders' => [], 'items' => [], 'create' => (int) $r['create_time'], 'due' => 0,
                'printed_at' => (int) $r['printed_at'], 'printed_by' => (string) $r['printed_by'], 'print_count' => (int) $r['print_count']];
            $u['orders'][] = (string) $r['order_id'];
            $u['self_ship'] = $u['self_ship'] || $r['self_ship'];
            $u['cancel'] = $u['cancel'] || $r['cancel_req'];
            if ($r['note'] !== '') {
                $u['notes'][] = (string) $r['note'];
            }
            if ((int) $r['due_time'] > 0) {
                $u['due'] = $u['due'] ? min($u['due'], (int) $r['due_time']) : (int) $r['due_time'];
            }
            foreach (json_decode((string) $r['items_json'], true) ?: [] as $i) {
                self::add($u['items'], $i);
            }
            unset($u);
        }
        foreach ($out as &$u) {
            ksort($u['items'], SORT_STRING);
            $u['sig'] = implode('|', array_map(static fn ($k, $i) => $k . '*' . $i['qty'], array_keys($u['items']), $u['items']));
            $u['qty'] = array_sum(array_column($u['items'], 'qty'));
        }
        unset($u);
        return $out;
    }

    /**
     * Gom kiện cùng kho có danh sách sản phẩm và số lượng giống hệt nhau, nhóm nhiều đơn nhất lên trước.
     * @return list<array{id:string,wh:string,items:array,units:list<array>}>
     */
    public static function groups(array $units): array
    {
        $g = [];
        foreach ($units as $u) {
            $wh = self::warehouseName($u['shop']['key'], $u['wh']);
            $k = $wh . "\n" . $u['sig'];
            $g[$k] ??= ['id' => substr(sha1($k), 0, 12), 'wh' => $wh, 'items' => $u['items'], 'units' => []];
            $g[$k]['units'][] = $u;
        }
        $g = array_values($g);
        usort($g, static fn ($a, $b) => [count($b['units']), $a['units'][0]['create']] <=> [count($a['units']), $b['units'][0]['create']]);
        return $g;
    }

    /** Số trên trang Tổng quan. @return array{cho:int,in:int,late:int}|null null = chưa nối sàn nào */
    public static function counts(): ?array
    {
        if (!FlashSale::shops()) {
            return null;
        }
        $c = ['cho' => 0, 'in' => 0, 'late' => 0];
        foreach (self::units() as $u) {
            if ($u['state'] === 'cho') {
                $c['cho']++;
                $c['late'] += $u['due'] && $u['due'] < time() ? 1 : 0;
            } elseif (!$u['printed_at']) {
                $c['in']++;
            }
        }
        return $c;
    }

    // ------------------------------------------------------------------ Quyền

    /** true = app TikTok chắc chắn chưa có quyền lấy nhãn. */
    public static function labelBlocked(array $shop): bool
    {
        return Settings::get('ship_label_' . $shop['key'], '') === '0';
    }

    public static function rememberScopes(string $shopId, array $scopes): void
    {
        Settings::set('ship_label_tiktok:' . $shopId, str_contains(implode(' ', $scopes), 'fulfillment') ? '1' : '0');
    }

    /** Hỏi thử 1 kiện (chỉ đọc) để biết app đã có quyền Fulfillment chưa, khỏi đợi người dùng bấm in mới báo. */
    private static function probe(array $shop): void
    {
        if ($shop['platform'] !== 'tiktok' || Settings::get('ship_label_' . $shop['key'], '') === '1') {
            return;
        }
        try {
            TikTokShop::shopCall(TikTokShop::freshShop($shop['id']), 'POST', '/fulfillment/202309/packages/search', ['page_size' => 1], ['create_time_ge' => time() - 86400]);
            Settings::set('ship_label_' . $shop['key'], '1');
        } catch (Throwable $e) {
            self::friendly($shop, $e->getMessage());
        }
    }

    private static function friendly(array $shop, string $m): string
    {
        if (FlashSale::isScope($m)) {
            Settings::set('ship_label_' . $shop['key'], '0');
            return 'App CRM chưa có quyền Fulfillment (in nhãn, chuẩn bị hàng) của ' . $shop['name'] . '. Trong lúc chờ quyền, dùng "Sao chép mã đơn" rồi in trên sàn.';
        }
        return mb_substr($m, 0, 260);
    }

    // ------------------------------------------------------------------ Nhãn vận chuyển

    /** Nhãn PDF của 1 kiện. @return string nội dung PDF */
    public static function label(array $u, string $type, string $size): string
    {
        $shop = $u['shop'];
        if ($u['self_ship']) {
            throw new ShipPrintError('Đơn shop tự giao, sàn không cấp nhãn.');
        }
        if ($u['state'] !== 'in') {
            throw new ShipPrintError('Đơn chưa chuẩn bị hàng nên sàn chưa cấp nhãn.');
        }
        try {
            $pdf = $shop['platform'] === 'tiktok' ? self::labelTikTok($u, $type, $size) : self::labelShopee($u);
        } catch (ShipPrintError $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new ShipPrintError(self::friendly($shop, $e->getMessage()));
        }
        if (!str_contains(substr($pdf, 0, 1024), '%PDF')) {
            throw new ShipPrintError('Sàn trả về tệp không phải PDF.');
        }
        return $pdf;
    }

    private static function labelTikTok(array $u, string $type, string $size): string
    {
        if ($u['package'] === '') {
            throw new ShipPrintError('Đơn chưa có mã kiện, bấm "Tải đơn mới" rồi thử lại.');
        }
        $row = TikTokShop::freshShop($u['shop']['id']);
        $d = TikTokShop::shopCall($row, 'GET', '/fulfillment/202309/packages/' . rawurlencode($u['package']) . '/shipping_documents', ['document_type' => $type, 'document_size' => $size]);
        Settings::get('ship_label_' . $u['shop']['key']) === '1' || Settings::set('ship_label_' . $u['shop']['key'], '1');
        $url = (string) ($d['doc_url'] ?? '');
        if (!preg_match('~^https?://~', $url)) {
            throw new ShipPrintError('TikTok chưa tạo xong nhãn, thử lại sau ít giây.');
        }
        if (!empty($d['tracking_number'])) {
            self::db()->prepare("UPDATE mkt_ship_parts SET tracking = ? WHERE platform = 'tiktok' AND shop_id = ? AND package_id = ?")->execute([mb_substr((string) $d['tracking_number'], 0, 80), $u['shop']['id'], $u['package']]);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10]);
        $pdf = off_session(static fn () => curl_exec($ch));
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($pdf) || $code !== 200) {
            throw new ShipPrintError('Không tải được tệp nhãn từ TikTok, thử lại sau ít giây.');
        }
        return $pdf;
    }

    private static function labelShopee(array $u): string
    {
        $row = Shopee::freshShop((int) $u['shop']['id']);
        $o = ['order_sn' => $u['orders'][0]] + ($u['package'] !== '' ? ['package_number' => $u['package']] : []);
        $track = (string) (Shopee::call('/api/v2/logistics/get_tracking_number', $o, $row)['response']['tracking_number'] ?? '');
        if ($track === '') {
            throw new ShipPrintError('Shopee chưa cấp mã vận đơn, thử lại sau ít giây.');
        }
        self::db()->prepare("UPDATE mkt_ship_parts SET tracking = ? WHERE platform = 'shopee' AND shop_id = ? AND order_id = ? AND package_id = ?")->execute([mb_substr($track, 0, 80), $u['shop']['id'], $u['orders'][0], $u['package']]);
        $p = Shopee::call('/api/v2/logistics/get_shipping_document_parameter', [], $row, ['order_list' => [$o]])['response']['result_list'][0] ?? [];
        $can = $p['selectable_shipping_document_type'] ?? [];
        $doc = in_array('THERMAL_AIR_WAYBILL', $can, true) ? 'THERMAL_AIR_WAYBILL' : (string) (($p['suggest_shipping_document_type'] ?? '') ?: 'NORMAL_AIR_WAYBILL');
        $r = Shopee::call('/api/v2/logistics/create_shipping_document', [], $row, ['order_list' => [$o + ['tracking_number' => $track, 'shipping_document_type' => $doc]]])['response']['result_list'][0] ?? [];
        if (!empty($r['fail_error'])) {
            throw new ShipPrintError('Shopee chưa tạo được nhãn: ' . ($r['fail_message'] ?? $r['fail_error']));
        }
        for ($i = 0; $i < 8; $i++) {
            $r = Shopee::call('/api/v2/logistics/get_shipping_document_result', [], $row, ['order_list' => [$o + ['shipping_document_type' => $doc]]])['response']['result_list'][0] ?? [];
            if (($r['status'] ?? '') === 'READY') {
                return Shopee::download('/api/v2/logistics/download_shipping_document', ['shipping_document_type' => $doc, 'order_list' => [$o]], $row);
            }
            if (($r['status'] ?? '') === 'FAILED') {
                throw new ShipPrintError('Shopee không tạo được nhãn: ' . ($r['fail_message'] ?? ''));
            }
            usleep(800000);
        }
        throw new ShipPrintError('Shopee đang tạo nhãn, thử lại sau ít giây.');
    }

    // ------------------------------------------------------------------ Chuẩn bị hàng (xác nhận giao cho ĐVVC)

    /**
     * Xác nhận đã chuẩn bị hàng với TikTok Shop. Không hoàn tác được, chỉ gọi sau khi người dùng xác nhận.
     * @param list<string> $keys @return array{ok:list<string>,bad:array<string,string>}
     */
    public static function ship(array $keys, string $method): array
    {
        $res = ['ok' => [], 'bad' => []];
        $units = self::units($keys);
        $byShop = [];
        foreach ($keys as $k) {
            $u = $units[$k] ?? null;
            $why = match (true) {
                !$u => 'Đơn không còn chờ giao.',
                $u['state'] !== 'cho' => 'Đơn đã chuẩn bị hàng rồi.',
                $u['cancel'] => 'Khách đang xin huỷ, xử lý yêu cầu huỷ trên sàn trước.',
                $u['shop']['platform'] !== 'tiktok' => 'Đơn Shopee cần bấm Chuẩn bị hàng trên Shopee, sau đó in được ở đây.',
                $u['self_ship'] => 'Đơn shop tự giao, cần nhập mã vận đơn trên sàn.',
                $u['package'] === '' => 'Đơn chưa có mã kiện, bấm "Tải đơn mới" rồi thử lại.',
                default => null,
            };
            if ($why !== null) {
                $res['bad'][$k] = $why;
            } else {
                $byShop[$u['shop']['key']][$k] = $u;
            }
        }
        foreach ($byShop as $list) {
            $shop = reset($list)['shop'];
            foreach (array_chunk($list, self::SHIP_MAX, true) as $chunk) {
                try {
                    $d = TikTokShop::shopCall(TikTokShop::freshShop($shop['id']), 'POST', '/fulfillment/202309/packages/ship', [],
                        ['packages' => array_values(array_map(static fn ($u) => ['id' => $u['package'], 'handover_method' => $method], $chunk))]);
                } catch (Throwable $e) {
                    $msg = str_contains($e->getMessage(), 'Không kết nối được') || str_contains($e->getMessage(), 'không đọc được') // có thể TikTok đã nhận lệnh
                        ? 'Mất kết nối khi đang gửi, chưa rõ TikTok đã nhận chưa. Bấm "Tải đơn mới" để xem lại.' : self::friendly($shop, $e->getMessage());
                    $res['bad'] += array_fill_keys(array_keys($chunk), $msg);
                    continue;
                }
                $errs = [];
                foreach ($d['errors'] ?? [] as $e) {
                    $errs[(string) ($e['detail']['package_id'] ?? '')] = (string) ($e['message'] ?? 'TikTok từ chối');
                }
                foreach ($chunk as $k => $u) {
                    if ($m = $errs[$u['package']] ?? $errs[''] ?? null) {
                        $res['bad'][$k] = self::friendly($shop, $m);
                        continue;
                    }
                    self::db()->prepare("UPDATE mkt_ship_parts SET state = 'in' WHERE platform = 'tiktok' AND shop_id = ? AND package_id = ?")->execute([$shop['id'], $u['package']]);
                    $res['ok'][] = $k;
                }
            }
        }
        return $res;
    }

    // ------------------------------------------------------------------ Đánh dấu đã in

    /** @return int số kiện đã đổi */
    public static function mark(array $keys, bool $printed): int
    {
        $n = 0;
        $st = self::db()->prepare('UPDATE mkt_ship_parts SET ' . ($printed ? 'printed_at = ?, printed_by = ?, print_count = print_count + 1' : 'printed_at = 0, printed_by = ?')
            . ' WHERE platform = ? AND shop_id = ? AND package_id = ? AND order_id = ?');
        foreach (self::units($keys) as $u) {
            foreach ($u['orders'] as $o) {
                $st->execute([...($printed ? [time(), Perm::me()['username']] : ['']), $u['shop']['platform'], $u['shop']['id'], $u['package'], $o]);
            }
            $n++;
        }
        return $n;
    }

    /** Khoá kiện gửi từ trình duyệt (JSON). @return list<string> */
    public static function keys(mixed $json): array
    {
        $a = is_string($json) ? json_decode($json, true) : null;
        $a = array_values(array_unique(array_filter(is_array($a) ? $a : [], static fn ($k) => is_string($k) && preg_match('/^(tiktok|shopee):[\w-]{1,40}\|[\w-]{1,61}$/', $k))));
        if (!$a) {
            throw new ShipPrintError('Chưa chọn đơn nào.');
        }
        if (count($a) > self::MAX) {
            throw new ShipPrintError('Mỗi lần xử lý tối đa ' . self::MAX . ' đơn.');
        }
        return $a;
    }
}

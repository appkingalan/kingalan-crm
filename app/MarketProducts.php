<?php
declare(strict_types=1);

final class MarketProductError extends RuntimeException
{
}

/**
 * Quản lý sản phẩm trên sàn (?p=san-pham-san), tách riêng TikTok Shop và Shopee, hiển thị giống trang Quản lý sản phẩm của Seller Center.
 * - Sản phẩm, SKU, tồn, giá: bảng tiktok_products / shopee_products (đồng bộ từ sàn).
 * - Món bán ra, doanh số 28 ngày: tính từ đơn thật của sàn (tiktok_orders / shopee_orders).
 * - Hiển thị, lượt bấm...: TikTok = Analytics API (cần quyền data.shop_analytics.public.read), Shopee = get_item_extra_info (số cộng dồn từ trước tới nay).
 * - Sửa tồn / giá: gửi thẳng lên sàn, sàn nhận mới ghi vào CRM. TikTok cần quyền Product Edit (seller.product.write).
 */
final class MarketProducts
{
    public const DAYS = 28; // Seller Center tính hiệu suất 28 ngày qua
    public const TABS = ['on' => 'Trên kệ', 'review' => 'Đang xem xét', 'warn' => 'Cần chú ý', 'off' => 'Đã vô hiệu hoá', 'draft' => 'Bản nháp', 'deleted' => 'Đã xoá'];
    public const SORTS = ['ban' => 'Bán nhiều nhất', 'doanh-so' => 'Doanh số cao nhất', 'xem' => 'Hiển thị nhiều nhất', 'het' => 'Sắp hết hàng trước', 'ton' => 'Tồn nhiều nhất', 'gia' => 'Giá cao nhất', 'moi' => 'Cập nhật gần nhất'];
    private const STATUS = [
        'ACTIVATE' => ['on', 'Trên kệ'], 'PENDING' => ['review', 'Đang xem xét'], 'FAILED' => ['warn', 'Bị từ chối duyệt'], 'PLATFORM_DEACTIVATED' => ['warn', 'Bị sàn gỡ'],
        'FREEZE' => ['warn', 'Bị sàn khoá'], 'SELLER_DEACTIVATED' => ['off', 'Đã vô hiệu hoá'], 'DRAFT' => ['draft', 'Bản nháp'], 'DELETED' => ['deleted', 'Đã xoá'],
        'NORMAL' => ['on', 'Trên kệ'], 'REVIEWING' => ['review', 'Đang xem xét'], 'BANNED' => ['warn', 'Bị sàn khoá'], 'UNLIST' => ['off', 'Đã ẩn'],
        'SELLER_DELETE' => ['deleted', 'Đã xoá'], 'SHOPEE_DELETE' => ['deleted', 'Shopee đã xoá'],
    ];
    /** Các phiên bản Analytics API, thử lần lượt. */
    private const PERF_VERSIONS = ['202605', '202509', '202405'];
    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo() ?? throw new MarketProductError('Chưa kết nối được cơ sở dữ liệu.');
        if (!self::$ready) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS mkt_product_perf (
                platform VARCHAR(10) NOT NULL,
                shop_id VARCHAR(40) NOT NULL,
                product_id VARCHAR(40) NOT NULL,
                views BIGINT NOT NULL DEFAULT 0,
                clicks BIGINT NOT NULL DEFAULT 0,
                carts BIGINT NOT NULL DEFAULT 0,
                items INT NOT NULL DEFAULT 0,
                gmv DECIMAL(16,2) NOT NULL DEFAULT 0,
                likes INT NOT NULL DEFAULT 0,
                rating DECIMAL(4,2) NOT NULL DEFAULT 0,
                comments INT NOT NULL DEFAULT 0,
                updated_at INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (platform, shop_id, product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::$ready = true;
        }
        return $pdo;
    }

    /** Lần tải hiệu suất gần nhất của shop. @return array{at:int,error:string,scope:bool} */
    public static function state(array $shop): array
    {
        $s = json_decode((string) Settings::get('mkt_perf_' . $shop['key'], ''), true);
        return is_array($s) ? $s : ['at' => 0, 'error' => '', 'scope' => false];
    }

    /** true = app chắc chắn chưa có quyền sửa sản phẩm; false = có quyền hoặc chưa biết. */
    public static function writeBlocked(array $shop): bool
    {
        return Settings::get('mkt_write_' . $shop['key'], '') === '0';
    }

    /** Ghi nhớ quyền TikTok vừa trả về cùng token (sau khi cấp quyền / làm mới token). */
    public static function rememberScopes(string $shopId, mixed $scopes): void
    {
        if (is_array($scopes) && $scopes) {
            Settings::set('mkt_write_tiktok:' . $shopId, preg_match('/product\.(write|edit)/', implode(' ', $scopes)) ? '1' : '0');
            ShipPrint::rememberScopes($shopId, array_map('strval', $scopes));
        }
    }

    // ------------------------------------------------------------------ Tải từ sàn

    /** Bấm "Tải lại từ sàn": sản phẩm, tồn, giá, rồi hiệu suất. */
    public static function refresh(array $shop): int
    {
        $n = $shop['platform'] === 'tiktok' ? TikTokShop::refreshProducts($shop['id']) : Shopee::refreshProducts((int) $shop['id']);
        try {
            self::syncPerf($shop);
        } catch (Throwable) { // đã ghi vào state(), trang hiện hướng dẫn
        }
        return $n;
    }

    /** Lịch chạy nền: hiệu suất mỗi shop 3 giờ / lần. */
    public static function auto(int $deadline): array
    {
        $out = [];
        foreach (FlashSale::shops() as $s) {
            if (time() > $deadline - 20 || time() - self::state($s)['at'] < 10800) {
                continue;
            }
            if ($s['platform'] === 'shopee' && !(int) (Shopee::shop((int) $s['id'])['products_synced_at'] ?? 0)) {
                continue; // shop mới nối, chưa có sản phẩm: lượt sau lấy, đừng ghi là đã xong
            }
            try {
                $out[] = 'Hiệu suất sản phẩm ' . $s['name'] . ': ' . self::syncPerf($s);
            } catch (Throwable $e) {
                $out[] = 'Hiệu suất sản phẩm ' . $s['name'] . ' LỖI: ' . mb_substr($e->getMessage(), 0, 160);
            }
        }
        return $out;
    }

    public static function syncPerf(array $shop): int
    {
        $save = static fn (string $err, bool $scope) => Settings::set('mkt_perf_' . $shop['key'], json_encode(['at' => time(), 'error' => mb_substr($err, 0, 400), 'scope' => $scope], JSON_UNESCAPED_UNICODE));
        try {
            $rows = $shop['platform'] === 'tiktok' ? self::perfTikTok($shop) : self::perfShopee($shop);
        } catch (Throwable $e) {
            $save($e->getMessage(), FlashSale::isScope($e->getMessage()));
            throw $e;
        }
        $db = self::db();
        $st = $db->prepare('REPLACE INTO mkt_product_perf (platform, shop_id, product_id, views, clicks, carts, items, gmv, likes, rating, comments, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $db->beginTransaction();
        $db->prepare('DELETE FROM mkt_product_perf WHERE platform = ? AND shop_id = ?')->execute([$shop['platform'], $shop['id']]);
        foreach ($rows as $id => $r) {
            $st->execute([$shop['platform'], $shop['id'], (string) $id, $r['views'] ?? 0, $r['clicks'] ?? 0, $r['carts'] ?? 0, $r['items'] ?? 0, $r['gmv'] ?? 0, $r['likes'] ?? 0, $r['rating'] ?? 0, $r['comments'] ?? 0, time()]);
        }
        $db->commit();
        $save('', false);
        return count($rows);
    }

    private static function perfTikTok(array $shop): array
    {
        $row = TikTokShop::freshShop($shop['id']);
        $q = ['start_date_ge' => date('Y-m-d', strtotime('-' . self::DAYS . ' day')), 'end_date_lt' => date('Y-m-d'), 'page_size' => 100, 'currency' => 'LOCAL'];
        $last = null;
        foreach (self::PERF_VERSIONS as $v) {
            try {
                $out = [];
                $token = '';
                for ($i = 0; $i < 20; $i++) {
                    $d = TikTokShop::shopCall($row, 'GET', "/analytics/$v/shop_products/performance", $q + ($token !== '' ? ['page_token' => $token] : []));
                    foreach ($d['products'] ?? [] as $p) {
                        $t = $p['total_performance'] ?? $p; // bản cũ để số ngay ở sản phẩm
                        $gmv = $t['gmv'] ?? 0;
                        $out[(string) ($p['id'] ?? '')] = ['views' => (int) ($t['product_impressions'] ?? 0), 'clicks' => (int) ($t['product_clicks'] ?? 0), 'carts' => (int) ($t['add_cart_count'] ?? 0),
                            'items' => (int) ($t['items_sold'] ?? $t['units_sold'] ?? 0), 'gmv' => (float) (is_array($gmv) ? ($gmv['amount'] ?? 0) : $gmv)];
                    }
                    $token = (string) ($d['next_page_token'] ?? '');
                    if ($token === '' || empty($d['products'])) {
                        break;
                    }
                }
                unset($out['']);
                return $out;
            } catch (Throwable $e) {
                $last = $e;
                if (!preg_match('/not found|404|invalid path|not exist|version|no route|unknown api/i', $e->getMessage())) {
                    throw $e;
                }
            }
        }
        throw $last;
    }

    private static function perfShopee(array $shop): array
    {
        $row = Shopee::freshShop((int) $shop['id']);
        $st = self::db()->prepare("SELECT DISTINCT item_id FROM shopee_products WHERE shop_id = ? AND product_status NOT LIKE '%DELETE'");
        $st->execute([$shop['id']]);
        $out = [];
        foreach (array_chunk($st->fetchAll(PDO::FETCH_COLUMN), 50) as $ids) {
            foreach (Shopee::call('/api/v2/product/get_item_extra_info', ['item_id_list' => implode(',', $ids)], $row)['response']['item_list'] ?? [] as $i) {
                $out[(string) $i['item_id']] = ['views' => (int) ($i['views'] ?? 0), 'items' => (int) ($i['sale'] ?? 0), 'likes' => (int) ($i['likes'] ?? 0), 'rating' => (float) ($i['rating_star'] ?? 0), 'comments' => (int) ($i['comment_count'] ?? 0)];
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ Danh sách

    /** Mọi sản phẩm của shop kèm SKU, số bán 28 ngày, hiệu suất. @return list<array<string,mixed>> */
    public static function products(array $shop): array
    {
        $tt = $shop['platform'] === 'tiktok';
        $db = self::db();
        $tt ? TikTokShop::db() : Shopee::db();
        $sales = self::sales($shop);
        $st = $db->prepare($tt
            ? 'SELECT product_id pid, sku_id, title, seller_sku, variant, product_status st, price, NULL promo, stock, update_time, image_thumb img, image_url img2 FROM tiktok_products WHERE shop_id = ? ORDER BY product_id, price, sku_id'
            : "SELECT item_id pid, sku_id, title, seller_sku, variant, product_status st, COALESCE(original_price, price) price, price promo, stock, update_time, image_url img, '' img2 FROM shopee_products WHERE shop_id = ? ORDER BY item_id, price, sku_id");
        $st->execute([$shop['id']]);
        $perf = [];
        $pq = $db->prepare('SELECT * FROM mkt_product_perf WHERE platform = ? AND shop_id = ?');
        $pq->execute([$shop['platform'], $shop['id']]);
        foreach ($pq->fetchAll() as $r) {
            $perf[(string) $r['product_id']] = $r;
        }
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $id = (string) $r['pid'];
            $p = &$out[$id];
            if ($p === null) {
                [$tab, $label] = self::STATUS[$r['st']] ?? ['warn', $r['st'] !== '' ? (string) $r['st'] : 'Không rõ'];
                $s = $sales['p'][$id] ?? ['qty' => 0, 'rev' => 0.0, 'cancel' => 0, 'cancel_rev' => 0.0];
                $p = ['id' => $id, 'title' => (string) $r['title'], 'tab' => $tab, 'status' => $label, 'update_time' => (int) $r['update_time'], 'img' => '', 'stock' => null,
                    'qty' => $s['qty'], 'rev' => $s['rev'], 'cancel' => $s['cancel'], 'cancel_rev' => $s['cancel_rev'], 'perf' => $perf[$id] ?? null, 'skus' => []];
            }
            foreach (['img', 'img2'] as $k) {
                if ($p['img'] === '' && str_starts_with((string) $r[$k], 'http')) {
                    $p['img'] = (string) $r[$k];
                }
            }
            $s = $sales['s'][(string) $r['sku_id']] ?? ['qty' => 0, 'rev' => 0.0, 'price' => null];
            $price = $r['price'] === null ? null : (float) $r['price'];
            // Giá khuyến mãi: Shopee trả sẵn; TikTok lấy giá khách mua nhiều nhất 7 ngày qua, chỉ khi thấp hơn giá niêm yết
            $promo = $tt ? $s['price'] : ($r['promo'] === null ? null : (float) $r['promo']);
            $p['skus'][] = ['id' => (string) $r['sku_id'], 'code' => (string) $r['seller_sku'], 'variant' => (string) $r['variant'], 'price' => $price, 'stock' => $r['stock'] === null ? null : (int) $r['stock'],
                'promo' => $promo !== null && $price !== null && $promo < $price ? $promo : null, 'qty' => $s['qty'], 'rev' => $s['rev']];
            if ($r['stock'] !== null) {
                $p['stock'] = ($p['stock'] ?? 0) + (int) $r['stock'];
            }
        }
        unset($p);
        foreach ($out as &$p) { // đủ bán mấy ngày theo tốc độ 28 ngày
            $p['days'] = $p['stock'] !== null && $p['qty'] > $p['cancel'] ? (int) floor($p['stock'] / (($p['qty'] - $p['cancel']) / self::DAYS)) : null;
        }
        unset($p);
        return array_values($out);
    }

    /** Số bán theo sản phẩm và SKU từ đơn thật, 28 ngày tính đến hết hôm qua. Như Seller Center: tính cả đơn huỷ, bỏ đơn chưa thanh toán; phần huỷ để riêng ở cancel / cancel_rev. */
    private static function sales(array $shop): array
    {
        $tt = $shop['platform'] === 'tiktok';
        $today = strtotime('today');
        $st = self::db()->prepare('SELECT order_status, create_time, items_json FROM ' . ($tt ? 'tiktok_orders' : 'shopee_orders') . " WHERE shop_id = ? AND create_time >= ? AND order_status <> 'UNPAID'");
        $st->execute([$shop['id'], $today - self::DAYS * 86400]);
        $P = $S = $prices = [];
        while ($o = $st->fetch()) {
            $t = (int) $o['create_time'];
            $bad = in_array($o['order_status'], ['CANCELLED', 'IN_CANCEL'], true);
            foreach (json_decode((string) $o['items_json'], true) ?: [] as $i) {
                $pid = (string) ($i['product_id'] ?? '');
                $sid = (string) ($i['sku_id'] ?? '');
                $q = (int) ($i['qty'] ?? 0);
                $price = (float) ($i['price'] ?? 0);
                $P[$pid] ??= ['qty' => 0, 'rev' => 0.0, 'cancel' => 0, 'cancel_rev' => 0.0];
                $S[$sid] ??= ['qty' => 0, 'rev' => 0.0, 'price' => null];
                if (!$bad && $price > 0 && $t >= $today - 6 * 86400) {
                    $prices[$sid][(string) $price] = ($prices[$sid][(string) $price] ?? 0) + $q;
                }
                if ($t >= $today) {
                    continue;
                }
                if ($bad) {
                    $P[$pid]['cancel'] += $q;
                    $P[$pid]['cancel_rev'] += $price * $q;
                }
                $P[$pid]['qty'] += $q;
                $P[$pid]['rev'] += $price * $q;
                $S[$sid]['qty'] += $q;
                $S[$sid]['rev'] += $price * $q;
            }
        }
        foreach ($prices as $sid => $c) {
            arsort($c);
            $S[$sid]['price'] = (float) array_key_first($c);
        }
        return ['p' => $P, 's' => $S];
    }

    // ------------------------------------------------------------------ Sửa tồn / giá trên sàn

    /**
     * So giá trị nhập với giá trị lúc mở form: chỉ ô người dùng thật sự sửa mới gửi lên sàn (đơn mới về trong lúc sửa không bị ghi đè).
     * @return array<string,array{price?:int,stock?:int}>
     */
    public static function changes(array $product, array $in, array $old): array
    {
        $out = [];
        foreach ($product['skus'] as $s) {
            foreach (['price' => 'Giá', 'stock' => 'Tồn'] as $f => $label) {
                $raw = $in[$f][$s['id']] ?? null;
                if (!is_string($raw)) {
                    continue;
                }
                $v = preg_replace('/[\s.,₫đ]/u', '', $raw);
                if ($v === (string) ($old[$f][$s['id']] ?? '')) {
                    continue;
                }
                $name = $s['variant'] ?: ($s['code'] ?: $s['id']);
                if (!preg_match('/^\d{1,9}$/', (string) $v)) {
                    throw new MarketProductError("$label của \"$name\" không hợp lệ: chỉ nhập số.");
                }
                if ($f === 'price' && (int) $v < 1000) {
                    throw new MarketProductError("Giá của \"$name\" phải từ 1.000 ₫ trở lên.");
                }
                $out[$s['id']][$f] = (int) $v;
            }
        }
        return $out;
    }

    /**
     * Gửi thay đổi lên sàn. Tồn và giá gửi riêng: một phần bị từ chối không ảnh hưởng phần kia.
     * @return array{ok:list<string>,bad:list<string>}
     */
    public static function update(array $shop, array $product, array $changes): array
    {
        $names = [];
        foreach ($product['skus'] as $s) {
            $names[$s['id']] = $s;
        }
        $res = ['ok' => [], 'bad' => []];
        foreach (['stock' => 'tồn', 'price' => 'giá'] as $f => $label) {
            $set = array_filter(array_map(static fn (array $c) => $c[$f] ?? null, $changes), static fn ($v) => $v !== null);
            if (!$set) {
                continue;
            }
            try {
                $bad = $shop['platform'] === 'tiktok' ? self::sendTikTok($shop, $product['id'], $f, $set) : self::sendShopee($shop, $product, $f, $set);
            } catch (Throwable $e) {
                $res['bad'][] = 'Chưa sửa được ' . $label . ': ' . self::friendly($shop, $e->getMessage());
                continue;
            }
            foreach ($set as $sid => $v) {
                $s = $names[(string) $sid];
                $n = $s['variant'] ?: ($s['code'] ?: (string) $sid);
                if (isset($bad[$sid])) {
                    $res['bad'][] = "$n: chưa sửa được $label, " . self::friendly($shop, $bad[$sid]);
                    continue;
                }
                $col = $f === 'stock' ? 'stock' : ($shop['platform'] === 'tiktok' ? 'price' : 'original_price');
                self::db()->prepare('UPDATE ' . ($shop['platform'] === 'tiktok' ? 'tiktok_products' : 'shopee_products') . " SET $col = ? WHERE shop_id = ? AND sku_id = ?")->execute([$v, $shop['id'], (string) $sid]);
                $res['ok'][] = "$n: $label " . ($s[$f] === null ? '?' : number_format((float) $s[$f], 0, ',', '.')) . ' → ' . number_format($v, 0, ',', '.');
            }
        }
        return $res;
    }

    /** @return array<string,string> SKU bị từ chối => lý do */
    private static function sendTikTok(array $shop, string $pid, string $f, array $set): array
    {
        $row = TikTokShop::freshShop($shop['id']);
        $path = '/product/202309/products/' . rawurlencode($pid);
        $skus = [];
        if ($f === 'price') {
            foreach ($set as $sid => $v) {
                $skus[] = ['id' => (string) $sid, 'price' => ['amount' => (string) $v, 'currency' => 'VND']];
            }
        } else { // TikTok bắt gửi đủ mọi kho của SKU: đọc kho hiện tại, phần chênh lệch cộng / trừ dần từ kho nhiều hàng nhất
            foreach (TikTokShop::shopCall($row, 'GET', $path)['skus'] ?? [] as $s) {
                if (!isset($set[$s['id'] ?? ''])) {
                    continue;
                }
                $inv = array_map(static fn (array $i) => ['warehouse_id' => (string) ($i['warehouse_id'] ?? ''), 'quantity' => (int) ($i['quantity'] ?? 0)], $s['inventory'] ?? []);
                usort($inv, static fn (array $a, array $b) => $b['quantity'] <=> $a['quantity']);
                $diff = $set[$s['id']] - array_sum(array_column($inv, 'quantity'));
                foreach ($inv as &$i) {
                    $new = max(0, $i['quantity'] + $diff);
                    $diff -= $new - $i['quantity'];
                    $i['quantity'] = $new;
                    if ($i['warehouse_id'] === '') {
                        unset($i['warehouse_id']);
                    }
                }
                unset($i);
                $skus[] = ['id' => (string) $s['id'], 'inventory' => $inv ?: [['quantity' => $set[$s['id']]]]];
            }
            $missing = array_diff(array_map('strval', array_keys($set)), array_column($skus, 'id'));
            if ($missing) {
                throw new MarketProductError('SKU ' . implode(', ', $missing) . ' không còn trên TikTok Shop, bấm "Tải lại từ sàn" rồi thử lại.');
            }
        }
        $d = TikTokShop::shopCall($row, 'POST', $path . ($f === 'price' ? '/prices/update' : '/inventory/update'), [], ['skus' => $skus]);
        Settings::set('mkt_write_' . $shop['key'], '1');
        $bad = [];
        foreach ($d['errors'] ?? [] as $e) { // TikTok có thể báo thành công chung nhưng từ chối từng SKU
            $sid = (string) ($e['detail']['sku_id'] ?? '');
            $msg = (string) ($e['detail']['extra_errors'][0]['message'] ?? '') ?: (string) ($e['message'] ?? 'TikTok từ chối');
            foreach ($sid !== '' ? [$sid] : array_keys($set) as $k) {
                $bad[(string) $k] = $msg;
            }
        }
        return $bad;
    }

    /** @return array<string,string> SKU bị từ chối => lý do */
    private static function sendShopee(array $shop, array $product, string $f, array $set): array
    {
        $row = Shopee::freshShop((int) $shop['id']);
        $list = [];
        foreach ($set as $sid => $v) { // sản phẩm không phân loại: sku_id = item_id, model_id = 0
            $model = (string) $sid === $product['id'] ? 0 : (int) $sid;
            $list[] = ['model_id' => $model] + ($f === 'price' ? ['original_price' => $v] : ['seller_stock' => [['stock' => $v]]]);
        }
        $r = Shopee::call('/api/v2/product/' . ($f === 'price' ? 'update_price' : 'update_stock'), [], $row, ['item_id' => (int) $product['id'], $f === 'price' ? 'price_list' : 'stock_list' => $list])['response'] ?? [];
        $bad = [];
        foreach ($r['failure_list'] ?? [] as $x) {
            $bad[(string) (($x['model_id'] ?? 0) ?: $product['id'])] = (string) ($x['failed_reason'] ?? 'Shopee từ chối');
        }
        return $bad;
    }

    /** Lỗi sàn hay gặp khi sửa tồn / giá => câu dễ hiểu. */
    private static function friendly(array $shop, string $m): string
    {
        if (FlashSale::isScope($m)) {
            Settings::set('mkt_write_' . $shop['key'], '0');
            return 'app CRM chưa có quyền sửa sản phẩm trên sàn. Làm theo hướng dẫn bật quyền ở đầu trang.';
        }
        if (preg_match('/promotion|campaign|activity|flash ?sale/i', $m)) {
            return 'sản phẩm đang chạy khuyến mãi / chiến dịch nên sàn khoá, dừng khuyến mãi rồi sửa lại. (' . mb_substr($m, 0, 160) . ')';
        }
        return mb_substr($m, 0, 260);
    }
}

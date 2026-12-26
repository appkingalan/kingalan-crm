<?php
declare(strict_types=1);

/**
 * Quản lý sản phẩm trên sàn (?p=san-pham-san). Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var string $method @var array $shared
 */
if (in_array($page, ['san-pham-san-tai', 'san-pham-san-luu'], true)) {
    $q = [];
    parse_str((string) ($_POST['back'] ?? ''), $q); // giữ nguyên bộ lọc đang xem
    $q = array_filter(array_intersect_key($q, array_flip(['san', 'shop', 'tt', 'q', 'sort', 'trang', 'het'])), 'is_string');
    $to = url('san-pham-san', $q);
    if ($method !== 'POST' || !csrf_valid()) {
        flash('san-pham-san', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect($to);
    }
    if (!Perm::canPage('san-pham-san')) {
        flash('san-pham-san', 'bad|Tài khoản chưa được cấp quyền xem sản phẩm trên sàn.');
        redirect(url());
    }
    try {
        $shop = FlashSale::shop((string) ($_POST['shop_key'] ?? '')) ?? throw new MarketProductError('Không tìm thấy shop này.');
        set_time_limit(180);
        if ($page === 'san-pham-san-tai') {
            flash('san-pham-san', 'ok|Đã tải lại ' . MarketProducts::refresh($shop) . ' SKU của ' . $shop['name'] . ' từ sàn.');
            redirect($to);
        }
        if (!Perm::isManager()) {
            throw new MarketProductError('Chỉ quản lý / quản trị mới được sửa tồn kho và giá trên sàn.');
        }
        $id = (string) ($_POST['product_id'] ?? '');
        $product = array_column(MarketProducts::products($shop), null, 'id')[$id] ?? throw new MarketProductError('Không tìm thấy sản phẩm này, bấm "Tải lại từ sàn" rồi thử lại.');
        $arr = static fn (string $k): array => is_array($_POST[$k] ?? null) ? $_POST[$k] : [];
        $changes = MarketProducts::changes($product, ['price' => $arr('price'), 'stock' => $arr('stock')], ['price' => $arr('old_price'), 'stock' => $arr('old_stock')]);
        if (!$changes) {
            throw new MarketProductError('Chưa có ô nào thay đổi.');
        }
        $r = MarketProducts::update($shop, $product, $changes);
        if ($r['ok']) {
            Records::log('Sửa tồn / giá trên sàn', 'san_pham_san', 0, mb_substr($shop['name'] . ' · ' . mb_strimwidth($product['title'], 0, 60, '…') . ' (' . $id . '): ' . implode('; ', $r['ok']), 0, 480));
        }
        flash('san-pham-san', (!$r['bad'] ? 'ok|' : ($r['ok'] ? 'warn|' : 'bad|')) . ($r['ok'] ? 'Đã cập nhật lên sàn: ' . implode(' · ', $r['ok']) . '. ' : '') . implode(' · ', $r['bad']));
    } catch (Throwable $e) {
        flash('san-pham-san', 'bad|' . $e->getMessage());
    }
    redirect($to);
}

if ($page === 'san-pham-san') {
    $san = ($_GET['san'] ?? '') === 'shopee' ? 'shopee' : 'tiktok';
    $data = ['flash' => flash('san-pham-san'), 'error' => null, 'san' => $san, 'shops' => [], 'shop' => null, 'all' => [], 'state' => ['at' => 0, 'error' => '', 'scope' => false], 'synced' => 0, 'blocked' => false, 'canEdit' => Perm::isManager()];
    try {
        $data['shops'] = array_values(array_filter(FlashSale::shops(), static fn (array $s) => $s['platform'] === $san));
        $want = (string) ($_GET['shop'] ?? '');
        $data['shop'] = array_column($data['shops'], null, 'id')[$want] ?? ($data['shops'][0] ?? null);
        if ($shop = $data['shop']) {
            $data['all'] = MarketProducts::products($shop);
            $data['state'] = MarketProducts::state($shop);
            $data['blocked'] = MarketProducts::writeBlocked($shop);
            $row = $san === 'tiktok' ? TikTokShop::shop($shop['id']) : Shopee::shop((int) $shop['id']);
            $data['synced'] = (int) ($row['products_synced_at'] ?? 0);
        }
    } catch (Throwable $e) {
        $data['error'] = $e->getMessage();
    }
    echo view('layout', $shared + ['title' => 'Quản lý sản phẩm trên sàn', 'active' => 'san-pham-san', 'content' => view('market-products', $shared + $data), 'bodyClass' => 'is-module is-dash']);
    exit;
}

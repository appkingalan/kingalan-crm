<?php
// Kiểm thử ảnh sản phẩm từ TikTok Shop (máy chủ giả tests/mock_tiktok_shop.php). Chạy sau test_sp_tiktok.py.
require __DIR__ . '/../app/bootstrap.php';
$_ENV['TIKTOK_API_HOST'] = 'http://127.0.0.1:8092';
$_ENV['TIKTOK_APP_KEY'] = 'k';
$_ENV['TIKTOK_APP_SECRET'] = 's';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$db = TikTokShop::db();
$db->exec("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('IS', 'cph', 'Shop ảnh', 'fin-tok', 'r', " . (time() + 86400) . ")");
$db->exec("REPLACE INTO tiktok_products (shop_id, sku_id, product_id, title, seller_sku, product_status, price) VALUES
  ('IS','IK1','IP1','Bông ảnh','IMG-1','ACTIVATE',43000),('IS','IK2','IP1','Bông ảnh','IMG-2','ACTIVATE',76000),('IS','IK3','IP1','Bông ảnh','IMG-3','ACTIVATE',90000)");
$n = TikTokShop::syncImages(TikTokShop::shop('IS'), time() + 30);
$u = static fn (string $k) => (string) $db->query("SELECT image_url FROM tiktok_products WHERE sku_id = '$k'")->fetchColumn();
$ok($n === 1 && str_contains($u('IK1'), '/img/goi.png') && str_contains($u('IK2'), '/img/main.png') && str_contains($u('IK3'), '/img/main.png'), 'variant image, else main image');
$ok(TikTokShop::syncImages(TikTokShop::shop('IS'), time() + 30) === 0, 'no refetch once images known');
TikTokShop::importProducts();
$p = static fn (string $s) => Records::query('SELECT * FROM ka_products WHERE sku = ?', [$s])[0] ?? [];
$p1 = $p('IMG-1'); $p2 = $p('IMG-2');
$ok(!empty($p1['image']) && is_file(Records::uploadDir() . '/' . $p1['image']) && $p1['image'] !== $p2['image'], 'images downloaded to server and set');
$ok(is_file(Records::uploadDir() . '/' . $p1['image'] . '.nho.jpg') || (ProductImages::apply() && is_file(Records::uploadDir() . '/' . $p1['image'] . '.nho.jpg')), 'TikTok thumbnail saved for list');
$ok(str_contains(Records::display(Records::def('products'), 'image', $p1), 'xem=1'), 'list shows thumbnail');
// Ảnh anh tự tải lên được giữ
Records::pdo()->prepare('UPDATE ka_products SET image = ? WHERE id = ?')->execute(['products/2026-12/abc_tu-tai.jpg', $p2['id']]);
ProductImages::apply();
$ok($p('IMG-2')['image'] === 'products/2026-12/abc_tu-tai.jpg' && $p('IMG-1')['image'] === $p1['image'], 'manual image kept');
// SKU chỉ bán trên Shopee: lấy ảnh Shopee
Shopee::db()->exec("REPLACE INTO shopee_products (shop_id, sku_id, item_id, title, seller_sku, product_status, image_url) VALUES (1, 'SPI1', 1, 'Chỉ Shopee', 'IMG-SP', 'NORMAL', 'http://127.0.0.1:8092/img/goi.png')");
Records::pdo()->exec("INSERT INTO ka_products (sku, name, shopee_sku, status) VALUES ('IMG-SP', 'Chỉ Shopee', 'IMG-SP', 'Đang bán')");
ProductImages::apply();
$ok(str_starts_with((string) $p('IMG-SP')['image'], 'products/shopee/'), 'Shopee-only SKU gets the Shopee image');
Shopee::db()->exec('DELETE FROM shopee_products WHERE shop_id = 1');
// GMV như Seller Center cho đơn cũ: giá gốc - giảm giá shop
// Giữ trong hôm nay (không rơi sang hôm qua khi chạy lúc 0h–1h), để phần tự đối chiếu ngày hôm qua bên dưới đúng 2 đơn
$t = min(time() - 30, max(time() - 3600, strtotime('today') + 1));
foreach (['G1', 'G2', 'G3'] as $g) {
    $db->prepare("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, total_amount, create_time) VALUES ('IS', ?, 'COMPLETED', 85000, ?)")->execute([$g, $t]);
}
TikTokShop::backfillGmv(TikTokShop::shop('IS'), time() + 20);
$gm = $db->query("SELECT order_id, gmv FROM tiktok_orders WHERE shop_id = 'IS' AND order_id LIKE 'G%' ORDER BY order_id")->fetchAll(PDO::FETCH_KEY_PAIR);
$ok((float) $gm['G1'] === 90000.0 && (float) $gm['G2'] === 90000.0 && (float) $gm['G3'] === 0.0, 'GMV backfilled (original - seller discount), missing order marked');
$ok(isset(TikTokShop::reconcile('IS')['days'][date('Y-m-d', $t)]), 'reconcile report');
// Tự đối chiếu: CRM thiếu CK2 hôm qua => tải lại cả ngày
$db->exec("UPDATE tiktok_shops SET orders_synced_to = " . time() . " WHERE shop_id = 'IS'");
$db->prepare("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, total_amount, create_time) VALUES ('IS', 'CK1', 'COMPLETED', 50000, ?)")->execute([strtotime('yesterday 10:00')]);
$c = TikTokShop::selfCheck(TikTokShop::shop('IS'), time() + 30, true);
$y = date('Y-m-d', strtotime('yesterday'));
$ok(($c['days'][$y]['tiktok'] ?? 0) === 2 && $c['days'][$y]['crm'] === 2 && !$c['bad'] && (float) $db->query("SELECT gmv FROM tiktok_orders WHERE order_id = 'CK2'")->fetchColumn() === 60000.0, 'self-check finds missing order and re-pulls the day');
echo $fails ? "FAILS: $fails\n" : "IMAGES OK\n";
exit($fails ? 1 : 0);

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
echo $fails ? "FAILS: $fails\n" : "IMAGES OK\n";
exit($fails ? 1 : 0);

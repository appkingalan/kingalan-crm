<?php
// Kiểm thử Flash sale (TikTok Promotion API + Shopee shop_flash_sale) với máy chủ giả, và đọc trang chiến dịch dán từ Seller Center.
require __DIR__ . '/../app/bootstrap.php';
$_ENV['TIKTOK_API_HOST'] = 'http://127.0.0.1:8092';
$_ENV['TIKTOK_APP_KEY'] = 'k';
$_ENV['TIKTOK_APP_SECRET'] = 's';
$_ENV['SHOPEE_PARTNER_ID'] = '12345';
$_ENV['SHOPEE_PARTNER_KEY'] = 'testkey';
$_ENV['SHOPEE_HOST'] = 'http://127.0.0.1:8093';
@unlink('/tmp/ka_mock_flash.json');
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$err = static function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$db = TikTokShop::db();
Shopee::db();
FlashSale::db()->exec('DELETE FROM mkt_flash_sales');
$db->exec("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('FL', 'cph', 'Shop flash', 'fin-tok', 'r', " . (time() + 86400 * 30) . "), ('FN', 'cph', 'Shop thiếu quyền', 'noscope', 'r', " . (time() + 86400 * 30) . ")");
$db->exec("REPLACE INTO tiktok_products (shop_id, sku_id, product_id, title, variant, seller_sku, product_status, price, stock) VALUES
  ('FL','11','1','Bông tẩy trang','1 gói','FL-A','ACTIVATE',50000,30),('FL','12','1','Bông tẩy trang','Combo 2','FL-B','ACTIVATE',90000,5),('FL','21','2','Serum','','FL-C','ACTIVATE',400000,50),('FL','31','3','Hết hàng','','FL-D','ACTIVATE',50000,0)");
Records::pdo()->exec("INSERT INTO ka_products (sku, name, cost, tiktok_sku, status) VALUES ('FL-A', 'Bông flash', 13000, 'FL-A', 'Đang bán')");
$ins = $db->prepare("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, total_amount, items_json, create_time) VALUES ('FL', ?, ?, 50000, ?, ?)");
foreach ([['FO1', 'COMPLETED', 45000], ['FO2', 'COMPLETED', 48000], ['FO3', 'CANCELLED', 10000], ['FO4', 'COMPLETED', 0]] as [$o, $s, $p]) {
    $ins->execute([$o, $s, json_encode([['sku' => 'FL-A', 'price' => $p, 'qty' => 2]]), time() - 86400]);
}
$shop = FlashSale::shop('tiktok:FL');
$ok($shop !== null && FlashSale::shop('tiktok:khong-co') === null, 'shop lookup by key');
$p = array_column(FlashSale::products($shop), null, 'code');
$ok(count($p) === 3 && !isset($p['FL-D']), 'only selling, in-stock SKUs');
$ok((float) $p['FL-A']['low30'] === 45000.0 && $p['FL-A']['sold30'] === 4 && $p['FL-A']['cost'] === 13000.0 && $p['FL-B']['cost'] === null, '30-day low (no cancelled / gift), cost');

$c = static fn (array $k, array $pr, array $q = [], array $u = []) => FlashSale::clean($shop, $k, $pr, $q, $u);
$ok(str_contains($err(fn () => $c(['1:11'], ['1:11' => '50.000'])), 'thấp hơn'), 'price must be below list price');
$ok(str_contains($err(fn () => $c(['1:11'], [])), 'Nhập giá'), 'price required');
$ok(str_contains($err(fn () => $c(['1:12'], ['1:12' => '80.000'], ['1:12' => '6'])), 'chỉ còn 5'), 'quota <= stock');
$ok(str_contains($err(fn () => $c(['2:21'], ['2:21' => '300000'], ['2:21' => '100'])), '1 đến 99'), 'TikTok quota range');
$ok(str_contains($err(fn () => $c(['3:31'], ['3:31' => '1000'])), 'hết hàng'), 'out of stock refused');
$ok(str_contains($err(fn () => $c([], [])), 'Chọn ít nhất'), 'needs a SKU');
$items = $c(['1:11', '1:12'], ['1:11' => '40.000', '1:12' => '80.000'], ['1:11' => '20'], ['1:11' => '2']);
$ok($items[0] === ['product' => '1', 'sku' => '11', 'price' => 40000, 'qty' => 20, 'per' => 2] && $items[1]['qty'] === -1, 'clean items');
$b = time() + 3600;
$ok(str_contains($err(fn () => FlashSale::createTikTok($shop, 'X', $b, $b + 73 * 3600, $items)), '3 ngày'), 'max 3 days');
$ok(str_contains($err(fn () => FlashSale::createTikTok($shop, 'X', time() - 60, $b, $items)), 'sau thời điểm'), 'start in the future');
$id = FlashSale::createTikTok($shop, 'Đợt 1', $b, $b + 7200, $items);
$ok(FlashSale::sync($shop) === 1, 'synced from TikTok');
$l = FlashSale::all($shop);
$ok($l[0]['id'] === $id && $l[0]['status'] === 'NOT_START' && count($l[0]['items']) === 2 && $l[0]['items'][0]['price'] == 40000 && $l[0]['items'][0]['title'] === 'Bông tẩy trang', 'list with items');
$m = $err(fn () => FlashSale::createTikTok($shop, 'Đợt lỗi', $b, $b + 7200, $c(['2:21'], ['2:21' => '300000'])));
$mock = json_decode((string) file_get_contents('/tmp/ka_mock_flash.json'), true);
$ok(str_contains($m, 'chưa tạo flash sale') && end($mock)['status'] === 'DEACTIVATED', 'rejected products => empty activity deactivated');
FlashSale::stop($shop, $id);
FlashSale::sync($shop);
$ok(array_column(FlashSale::all($shop), 'status', 'id')[$id] === 'DEACTIVATED', 'stopped');
$no = FlashSale::shop('tiktok:FN');
$err(fn () => FlashSale::sync($no));
$ok(FlashSale::state($no)['scope'] === true && FlashSale::state($shop)['scope'] === false, 'missing scope detected');
$ok(FlashSale::auto(time() + 100) === [] || !str_contains(implode(' ', FlashSale::auto(time() + 100)), 'Shop flash:'), 'background sync not repeated within 30 minutes');

$sp = FlashSale::shop('shopee:777');
$ok($sp !== null && FlashSale::slots($sp)[0]['timeslot_id'] === 5001, 'Shopee time slots');
$si = FlashSale::clean($sp, ['101:1011', '102:'], ['101:1011' => '70000', '102:' => '150000'], ['101:1011' => '2', '102:' => '1'], ['101:1011' => '1']);
[$sid, $bad] = FlashSale::createShopee($sp, 5001, $si);
$ok($sid === '8001' && count($bad) === 1 && str_contains($bad[0], 'Promo stock too low'), 'Shopee created, rejected item reported');
$log = (string) file_get_contents('/tmp/ka_mock_shopee.log');
$ok(str_contains($log, '"item_input_promo_price":150000') && str_contains($log, '"model_id":1011,"input_promo_price":70000'), 'Shopee payload for models and single items');
$ok(str_contains($err(fn () => FlashSale::createShopee($sp, 5001, [$si[1]])), 'chưa tạo flash sale') && str_contains((string) file_get_contents('/tmp/ka_mock_shopee.log'), 'delete_shop_flash_sale '), 'all rejected => removed');
FlashSale::sync($sp);
$ok((FlashSale::all($sp)[0]['items'][0]['price'] ?? 0) == 70000, 'Shopee list');
$cr = FlashSale::criteria($sp);
$ok($cr === ['Mọi ngành hàng: giảm từ 5% đến 90%, giá flash từ ' . vnd(1000) . ', số suất từ 5 đến 1.000, giá thấp hơn mức thấp nhất 7 ngày qua, đánh giá từ 4,0 sao, không phải hàng đặt trước.'], 'Shopee criteria in words: ' . implode('|', $cr));
$many = FlashSale::createShopeeMany($sp, [5001, 5002, 5002, 4999], [$si[0]]);
$ok(count($many['ok']) === 2 && count($many['bad']) === 1 && str_contains($many['bad'][0], 'đã qua'), 'several slots, bad slot reported');
$ok(str_contains($err(fn () => FlashSale::createShopeeMany($sp, [], [$si[0]])), 'ít nhất 1 khung') && str_contains($err(fn () => FlashSale::createShopeeMany($sp, range(1, 13), [$si[0]])), 'tối đa 12'), 'slot count limits');
FlashSale::stop($sp, '8001');
$ok(FlashSale::all($sp)[0]['status'] === 'DEACTIVATED', 'Shopee stopped');

$t = 1800000000;
$pr = FlashSale::parsePrograms((string) file_get_contents(__DIR__ . '/fixtures/tiktok-chien-dich.txt'), $t);
$ok(array_column($pr, 'state') === ['review', 'closed', 'open', 'open', 'joined', 'no'], 'campaign states: ' . implode(',', array_column($pr, 'state')));
$ok($pr[2]['name'] === '【VN】Flash Sale Tháng 1/2027 - Dành Cho Nhà Bán Hàng Mall' && $pr[2]['tags'] === 'Flash Sale' && str_starts_with($pr[2]['benefit'], 'Voucher lên đến 22%') && $pr[2]['group_name'] === '【VN】ShopTab FlashSale Nomination Link', 'campaign fields');
$ok($pr[3]['deadline'] === $t + 3 * 86400 && date('d/m/Y', $pr[3]['begin_time']) === '23/09/2026' && $pr[0]['note'] === 'Đã xét duyệt 0/7 sản phẩm', 'deadline and dates');
// Ctrl+C trên Chrome không copy chữ trên nút: kết quả phải y như có nút
$noBtn = (string) preg_replace('/^(Đăng ký ngay|Xem lại|Quản lý|Xem chi tiết|Đăng ký tất cả|Xem tất cả.*)\R/mu', '', (string) file_get_contents(__DIR__ . '/fixtures/tiktok-chien-dich.txt'));
$ok(!str_contains($noBtn, 'Xem lại') && FlashSale::parsePrograms($noBtn . "\nChào bạn, báo cáo hàng ngày đã sẵn sàng.", $t) === $pr, 'copy without button labels');
$ok(str_contains($err(fn () => FlashSale::savePrograms('abc')), 'Không đọc được'), 'garbage refused');
$ok(str_contains($err(fn () => FlashSale::savePrograms(FlashSale::TT_CAMPAIGN_URL)), 'không phải đường link'), 'pasted URL explained');
FlashSale::db()->exec('DELETE FROM mkt_programs');
FlashSale::savePrograms((string) file_get_contents(__DIR__ . '/fixtures/tiktok-chien-dich.txt'));
$ok(count(FlashSale::programs()) === 6 && FlashSale::programs()[0]['name'] === 'Cổng CFV A', 'nearest deadline first');
echo $fails ? "$fails FAIL\n" : "ALL OK\n";
exit($fails ? 1 : 0);

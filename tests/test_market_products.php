<?php
// Kiểm thử Quản lý sản phẩm trên sàn: số bán 28 ngày, hiệu suất, sửa tồn / giá TikTok + Shopee với máy chủ giả.
require __DIR__ . '/../app/bootstrap.php';
foreach (['TIKTOK_API_HOST' => 'http://127.0.0.1:8092', 'TIKTOK_APP_KEY' => 'k', 'TIKTOK_APP_SECRET' => 's', 'SHOPEE_PARTNER_ID' => '12345', 'SHOPEE_PARTNER_KEY' => 'testkey', 'SHOPEE_HOST' => 'http://127.0.0.1:8093'] as $k => $v) { $_ENV[$k] = $v; }
$sent = '/tmp/ka_mock_products.json';
@unlink($sent);
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$err = static function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$lines = static function () use ($sent): array { $l = is_file($sent) ? array_map(static fn ($x) => json_decode($x, true), file($sent)) : []; @unlink($sent); return $l; };
$db = TikTokShop::db();
Shopee::db();
$exp = time() + 86400 * 30;
$db->exec("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('MP', 'cph', 'Shop quản lý SP', 'fin-tok', 'r', $exp), ('MN', 'cph', 'Shop thiếu quyền SP', 'noscope', 'r', $exp)");
$db->exec("REPLACE INTO tiktok_products (shop_id, sku_id, product_id, title, variant, seller_sku, product_status, price, stock) VALUES
  ('MP','91','9001','Bông quản lý','1 gói','MP-A','ACTIVATE',100000,50),('MP','92','9001','Bông quản lý','Combo 2','MP-B','ACTIVATE',180000,5),('MP','93','9002','Serum bị gỡ','','MP-C','PLATFORM_DEACTIVATED',400000,0),('MN','94','9003','SP thiếu quyền','','MN-A','ACTIVATE',50000,3)");
$ins = $db->prepare("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, items_json, create_time) VALUES ('MP', ?, ?, ?, ?)");
$it = static fn (string $sku, float $p, int $q) => json_encode([['product_id' => '9001', 'sku_id' => $sku, 'price' => $p, 'qty' => $q]]);
$y = strtotime('yesterday 10:00');
foreach ([['MO1', 'COMPLETED', $it('91', 79000, 3), $y], ['MO2', 'IN_TRANSIT', $it('91', 75000, 1), $y], ['MO3', 'CANCELLED', $it('91', 79000, 7), $y], ['MO4', 'UNPAID', $it('91', 79000, 9), $y],
    ['MO5', 'COMPLETED', $it('92', 180000, 2), $y - 40 * 86400], ['MO6', 'AWAITING_SHIPMENT', $it('92', 150000, 1), time()]] as $r) { $ins->execute($r); }
$shop = FlashSale::shop('tiktok:MP');
$ok(MarketProducts::syncPerf($shop) === 2, 'performance paged, falls back to an older API version');
$P = array_column(MarketProducts::products($shop), null, 'id');
$a = $P['9001'];
$ok($a['qty'] === 11 && $a['rev'] === 865000.0 && $a['cancel'] === 7 && $a['cancel_rev'] === 553000.0, '28-day units and revenue like Seller Center: cancelled included and split out, no unpaid, today or old orders');
$ok($a['tab'] === 'on' && $P['9002']['tab'] === 'warn' && $a['stock'] === 55 && $a['days'] === 385, 'status tabs, stock and days of cover');
$ok($a['skus'][0]['promo'] === 79000.0 && $a['skus'][1]['promo'] === 150000.0 && $a['skus'][0]['price'] === 100000.0, 'most common paid price shown next to list price');
$ok((int) $a['perf']['views'] === 12000 && (int) $a['perf']['clicks'] === 600, 'impressions and clicks from TikTok');

$old = ['price' => ['91' => '100000', '92' => '180000'], 'stock' => ['91' => '50', '92' => '5']];
$chg = static fn (array $in) => MarketProducts::changes($a, $in, $old);
$ok($chg(['price' => ['91' => '100.000'], 'stock' => ['91' => '50']]) === [], 'untouched fields are not sent');
$ok($chg(['price' => ['91' => '95.000 ₫'], 'stock' => ['92' => '0']]) === ['91' => ['price' => 95000], '92' => ['stock' => 0]], 'only edited fields');
$ok(str_contains($err(fn () => $chg(['price' => ['91' => '95']])), '1.000') && str_contains($err(fn () => $chg(['stock' => ['91' => '-5']])), 'không hợp lệ') && str_contains($err(fn () => $chg(['stock' => ['91' => '']])), 'không hợp lệ'), 'bad numbers refused');
$ok($chg(['price' => ['93' => '5000']]) === [], 'SKU of another product ignored');

$r = MarketProducts::update($shop, $a, ['91' => ['stock' => 5, 'price' => 95000]]);
$l = $lines();
$ok(count($r['ok']) === 2 && !$r['bad'], 'stock and price accepted');
$ok(array_column($l[0]['skus'][0]['inventory'], 'quantity', 'warehouse_id') === ['W2' => 0, 'W1' => 5], 'stock spread over every warehouse');
$ok($l[1]['skus'] === [['id' => '91', 'price' => ['amount' => '95000', 'currency' => 'VND']]], 'price payload');
$row = $db->query("SELECT price, stock FROM tiktok_products WHERE shop_id = 'MP' AND sku_id = '91'")->fetch();
$ok((float) $row['price'] === 95000.0 && (int) $row['stock'] === 5, 'CRM updated after TikTok accepts');
$r = MarketProducts::update($shop, $a, ['91' => ['stock' => 20, 'price' => 77000], '92' => ['stock' => 9]]);
$ok(count($r['ok']) === 1 && count($r['bad']) === 2 && str_contains(implode(' ', $r['bad']), 'khuyến mãi') && str_contains(implode(' ', $r['bad']), 'sku locked'), 'partial refusal: per-SKU error and promotion lock');
$row = $db->query("SELECT sku_id, price, stock FROM tiktok_products WHERE shop_id = 'MP' AND product_id = '9001' ORDER BY sku_id")->fetchAll();
$ok((float) $row[0]['price'] === 95000.0 && (int) $row[0]['stock'] === 20 && (int) $row[1]['stock'] === 5, 'refused values stay unchanged in CRM');

$no = FlashSale::shop('tiktok:MN');
$err(fn () => MarketProducts::syncPerf($no));
$ok(MarketProducts::state($no)['scope'] === true, 'missing analytics permission remembered');
$r = MarketProducts::update($no, MarketProducts::products($no)[0], ['94' => ['stock' => 9]]);
$ok(!$r['ok'] && str_contains($r['bad'][0], 'chưa có quyền') && MarketProducts::writeBlocked($no), 'missing write permission explained');
MarketProducts::rememberScopes('MN', ['seller.product.basic', 'seller.product.write']);
$ok(!MarketProducts::writeBlocked($no), 'write permission detected after re-authorization');

$db->exec("REPLACE INTO shopee_shops (shop_id, shop_name, access_token, refresh_token, token_expires_at) VALUES (778, 'Shopee quản lý SP', 'at', 'rt', $exp)");
$sp = FlashSale::shop('shopee:778');
MarketProducts::auto(time() + 200);
$ok(MarketProducts::state($sp)['at'] === 0, 'newly connected Shopee shop without products is retried next run');
$ok(MarketProducts::refresh($sp) === 3, 'Shopee products pulled');
Settings::set('mkt_perf_shopee:778', '');
MarketProducts::auto(time() + 200);
$ok(MarketProducts::state($sp)['at'] > 0, 'Shopee views load by themselves once products are there');
$S = array_column(MarketProducts::products($sp), null, 'id');
$sk = array_column($S['101']['skus'], null, 'id');
$ok($sk['1010']['price'] === 60000.0 && $sk['1010']['promo'] === 45000.0 && $sk['1011']['price'] === 80000.0 && $sk['1011']['promo'] === null, 'Shopee list price vs promotion price');
$ok((int) $S['101']['perf']['views'] === 9100 && (float) $S['101']['perf']['rating'] === 4.9, 'Shopee views, rating');
$lines();
$r = MarketProducts::update($sp, $S['102'], ['102' => ['stock' => 11, 'price' => 210000]]);
$l = $lines();
$ok(count($r['ok']) === 2 && $l[0] === ['item_id' => 102, 'stock_list' => [['model_id' => 0, 'seller_stock' => [['stock' => 11]]]]] && $l[1] === ['item_id' => 102, 'price_list' => [['model_id' => 0, 'original_price' => 210000]]], 'Shopee payloads, item without variations');
$r = MarketProducts::update($sp, $S['101'], ['1011' => ['stock' => 1]]);
$ok(!$r['ok'] && count($r['bad']) === 1, 'Shopee per-model refusal');
echo $fails ? "FAIL $fails\n" : "ALL OK\n";
exit($fails ? 1 : 0);

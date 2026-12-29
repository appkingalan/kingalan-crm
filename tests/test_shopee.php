<?php
// Kiểm thử Shopee (đơn, SKU theo phân loại, tiền về ví, đưa SKU vào Sản phẩm, Quảng cáo Shopee) với máy chủ giả tests/mock_shopee.php.
require __DIR__ . '/../app/bootstrap.php';
$_ENV['SHOPEE_PARTNER_ID'] = '12345';
$_ENV['SHOPEE_PARTNER_KEY'] = 'testkey';
$_ENV['SHOPEE_HOST'] = 'http://127.0.0.1:8093';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
// Gợi ý khi .env sai: nói đúng dòng nào, không in ra khoá
$keep = $_ENV;
[$_ENV['SHOPEE_PARTNER_ID'], $_ENV['SHOPEE_PARTNER_KEY']] = ['...', 'bimat!'];
$hint = implode(' ', Shopee::configProblems());
$ok(!Shopee::configured() && str_contains($hint, 'SHOPEE_PARTNER_ID') && str_contains($hint, '6 ký tự') && !str_contains($hint, 'bimat!'), 'config hint names the bad line, never prints the key');
[$_ENV['SHOPEE_PARTNER_ID'], $_ENV['SHOPEE_PARTNER_KEY']] = ['1234567', str_repeat('a1', 32)];
$ok(Shopee::configured() && Shopee::configProblems() === [], 'valid config: no hint');
$_ENV = $keep;
$db = Shopee::db();
$db->exec("REPLACE INTO shopee_shops (shop_id, shop_name, access_token, refresh_token, token_expires_at, refresh_expires_at) VALUES (777, 'Q.P Shopee', 'old', 'ref', 0, " . (time() + 86400 * 20) . ")");
// Sản phẩm đã có sẵn trong CRM với mã TikTok trùng mã Shopee => đồng bộ chỉ điền Mã SKU Shopee
$pdo = Records::pdo();
$pdo->exec("INSERT INTO ka_products (sku, name, cost, tiktok_sku, status) VALUES ('BONG-2H', 'Bông combo 2 hộp', NULL, 'QP-BONG-2H', 'Đang bán')");
$r = Shopee::sync(777, 60);
$ok($r['done'] && (int) $db->query('SELECT COUNT(*) FROM shopee_orders')->fetchColumn() === 4, 'orders synced');
preg_match_all('/get_order_list \S*time_range_field=update_time&time_from=(\d+)&time_to=(\d+)/', (string) @file_get_contents('/tmp/ka_mock_shopee.log'), $w, PREG_SET_ORDER);
$ok(count($w) >= 100 && max(array_map(static fn ($x) => $x[2] - $x[1], $w)) <= 6 * 3600, 'first sync asks 6-hour windows, so progress is saved between 40s runs (' . count($w) . ')');
$ok($r['products'] === 3, 'SKU rows: 2 models + 1 single item (' . $r['products'] . ')');
$ok($r['finance'] === 3, 'wallet payout for 3 non-cancelled orders (' . $r['finance'] . ')');
$ok(Shopee::shop(777)['access_token'] === 'new-tok', 'token refreshed');
$p = $db->query("SELECT * FROM shopee_products WHERE sku_id = '1011'")->fetch();
$ok($p && $p['seller_sku'] === 'QP-BONG-2H' && $p['variant'] === 'Combo 2 hộp' && (int) $p['stock'] === 3, 'model SKU with variant + stock');
$s1 = $db->query("SELECT * FROM shopee_settlements WHERE order_sn = 'SO1'")->fetch();
$ok($s1 && $s1['status'] === 'SETTLED' && (float) $s1['settlement'] === 60000.0 && (float) $s1['fee_tax'] === 15000.0 && (float) $s1['affiliate'] === 5000.0 && (float) $s1['shipping'] === 0.0, 'completed order: real escrow, fees, affiliate');
$s3 = $db->query("SELECT status FROM shopee_settlements WHERE order_sn = 'SO3'")->fetchColumn();
$ok($s3 === 'UNSETTLED', 'not completed order = estimate');
// SKU vào Sản phẩm / SKU: QP-BONG-2H đã có (mã TikTok trùng) => chỉ điền Mã SKU Shopee; còn lại tạo mới, giá vốn trống
$ok((int) $pdo->query("SELECT COUNT(*) FROM ka_products WHERE shopee_sku <> ''")->fetchColumn() === 3, 'product sync auto-imported 3 SKUs into Products/SKU');
$imp = Shopee::importProducts();
$ok($imp['created'] === 0 && $imp['existing'] === 3, 'manual import: nothing new (' . json_encode($imp) . ')');
$row = $pdo->query("SELECT shopee_sku, cost FROM ka_products WHERE sku = 'BONG-2H'")->fetch();
$ok($row['shopee_sku'] === 'QP-BONG-2H', 'existing product linked by shared SKU code');
$hana = $pdo->query("SELECT cost, shopee_sku, name FROM ka_products WHERE sku = 'SP-HANA'")->fetch();
$ok($hana && $hana['cost'] === null && $hana['shopee_sku'] === 'SP-HANA', 'new product with empty cost');
// Bán 30 ngày từng SKU, tự đối chiếu, lấy đơn cũ, tìm đơn
TikTokShop::rebuildSkuStats('shopee');
$ok((int) $pdo->query("SELECT qty30 FROM shopee_sku_stats WHERE sku = 'QP-BONG-2H'")->fetchColumn() === 2, 'Shopee 30-day units per SKU (cancelled excluded)');
$ok((int) (Records::find('products', (int) $pdo->query("SELECT id FROM ka_products WHERE sku = 'BONG-2H'")->fetchColumn())['sold30'] ?? 0) >= 2, 'product page 30-day sales include Shopee');
$db->exec("DELETE FROM shopee_orders WHERE order_sn = 'SO1'");
$chk = Shopee::selfCheck(Shopee::shop(777), time() + 30, true);
$ok(!$chk['bad'] && array_sum(array_column($chk['days'], 'fixed')) === 1 && (int) $db->query('SELECT COUNT(*) FROM shopee_orders')->fetchColumn() === 4, 'self-check re-pulls the missing order');
$db->exec("DELETE FROM shopee_orders WHERE order_sn = 'SO1'");
$ok(Shopee::backfillOrders(Shopee::shop(777), time() + 60) === 1 && Shopee::backfillOrders(Shopee::shop(777), time() + 60) === 0, 'older orders backfilled once');
$_SESSION['user'] = ['username' => 'hoang', 'name' => 'H', 'role' => '', 'initials' => 'H'];
$ok(str_contains(json_encode(Search::run('khach_SO1'), JSON_UNESCAPED_UNICODE), 'Đơn SO1'), 'search finds Shopee order by buyer');
unset($_SESSION['user']);
// Tiếp thị liên kết
$t0 = strtotime('today 09:30') > time() ? null : 1; // đơn giả đặt 9h30 hôm nay
ShopeeAffiliate::sync(Shopee::shop(777), time() + 60, true);
$af = MarketAnalytics::report(FlashSale::shop('shopee:777'), date('Y-m-d'), date('Y-m-d'))['cur'];
$ok($t0 === null || ($af['aff'] === ['VIDEO' => 80000.0] && abs($af['creators']['koc_linh']['comm'] - 8000) < 1 && count($af['creators']['koc_linh']['oids']) === 1), 'affiliate order matched to creator, channel, commission');
$ok(ShopeeAffiliate::sync(Shopee::shop(777), time() + 60) === null, 'affiliate sync waits an hour');
try { ShopeeAffiliate::sync(['access_token' => 'no-ams'] + Shopee::shop(777), time() + 60, true); } catch (ShopeeError) { }
$ok(ShopeeAffiliate::state(777)['scope'] === true && ShopeeAffiliate::state(777)['full'] > 0, 'missing AMS permission remembered');
ShopeeAffiliate::sync(Shopee::shop(777), time() + 60, true);
$ok(ShopeeAffiliate::state(777)['scope'] === false, 'permission granted later: warning gone');
// Quảng cáo
$a = ShopeeAds::sync(777, 1);
$ok($a['campaigns'] === 5 && $a['hours'] === 2, 'ads sync: rejected campaign ids are skipped, the rest still load');
$pdo->exec("UPDATE ka_products SET cost = 20000 WHERE sku = 'BONG-2H'");
$d = ShopeeAds::dashboard(date('Y-m-d'), date('Y-m-d'));
$c = array_column($d['campaigns'], null, 'id');
$ok(abs($c['9001']['cost'] - 20000) < 1 && abs($c['9001']['tt_rev'] - 240000) < 1, 'campaign cost + Shopee-reported revenue');
$ok(abs($c['9001']['real_rev'] - 160000) < 1 && abs($c['9001']['payout'] - 120000) < 1, 'real revenue = 2 orders, payout = escrow');
$ok(abs($c['9001']['cogs'] - 40000) < 1, 'COGS from Products/SKU cost (shared code)');
$ok($c['9001']['status'] === 'ENABLE' && $c['9003']['verdict'] === 'idle' && $d['counts']['all'] === 2, 'idle campaign counted separately');
$ok($c['9002']['verdict'] === 'loss', 'serum campaign losing (ads 150k vs payout 150k)');
$ok($d['hourly'][9]['has'] && abs($d['hourly'][9]['cost'] - 170000) < 1, 'hourly totals');
$db->exec("UPDATE shopee_orders SET total_amount = total_amount / 2"); // voucher sàn: khách trả ít hơn giá bán
for ($i = 1; $i <= 5; $i++) { $db->exec("INSERT INTO shopee_orders (shop_id, order_sn, order_status, total_amount, items_value, items_json, create_time) VALUES (777, 'RT$i', 'COMPLETED', 50000, 100000, '[]', " . (time() - 5 * 86400) . ')'); $db->exec("INSERT INTO shopee_settlements (shop_id, order_sn, status, settlement, order_create_time) VALUES (777, 'RT$i', 'SETTLED', 40000, " . (time() - 5 * 86400) . ')'); }
$rt = ShopeeAds::dashboard(date('Y-m-d'), date('Y-m-d'))['avgRatio'];
$ok(abs($rt - (200000 + 120000) / (500000 + 160000)) < 0.001, 'fallback payout ratio is per sale price, not per amount after vouchers (' . $rt . ')');
$db->exec("DELETE FROM shopee_orders WHERE order_sn LIKE 'RT%'");
$db->exec("DELETE FROM shopee_settlements WHERE order_sn LIKE 'RT%'");
$db->exec('UPDATE shopee_orders SET total_amount = total_amount * 2');
$ok($d['fin']['settled'] === 2 && $d['fin']['est'] === 1, 'payout sources counted');
$msg = ShopeeAds::update('9001', 'budget', '600000');
$ok(str_contains($msg, '600.000') && (float) ShopeeAds::campaign('9001')['budget'] === 600000.0, 'budget edit');
$ok(str_contains((string) file_get_contents('/tmp/ka_mock_shopee.log'), '/api/v2/ads/edit_auto_product_ads'), 'auto campaign edited via edit_auto_product_ads');
echo $fails ? "$fails FAIL\n" : "ALL OK\n";
exit($fails ? 1 : 0);

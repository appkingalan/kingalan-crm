<?php
// Kiểm thử Phân tích từng sàn: GMV gồm đơn huỷ, trừ huỷ, tiền về ví, hoàn, nguồn đơn liên kết, so cùng giờ, Analytics API.
require __DIR__ . '/../app/bootstrap.php';
foreach (['TIKTOK_API_HOST' => 'http://127.0.0.1:8092', 'TIKTOK_APP_KEY' => 'k', 'TIKTOK_APP_SECRET' => 's', 'SHOPEE_PARTNER_ID' => '12345', 'SHOPEE_PARTNER_KEY' => 'testkey', 'SHOPEE_HOST' => 'http://127.0.0.1:8093'] as $k => $v) { $_ENV[$k] = $v; }
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$db = TikTokShop::db();
Shopee::db();
TikTokAffiliate::db();
$exp = time() + 86400 * 30;
$db->exec("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('PA', 'cph', 'Shop phân tích', 'fin-tok', 'r', $exp), ('PN', 'cph', 'Shop thiếu quyền PT', 'noscope', 'r', $exp)");
$day = date('Y-m-d', strtotime('-3 day'));
$at = static fn (string $d, string $h) => strtotime("$d $h:00");
$it = static fn (array ...$l) => json_encode(array_map(static fn ($x) => ['product_id' => $x[0], 'sku_id' => $x[1], 'name' => 'SP ' . $x[0], 'price' => $x[2], 'qty' => $x[3]], $l));
$ins = $db->prepare("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, items_json, create_time, gmv) VALUES ('PA', ?, ?, ?, ?, ?)");
$before = date('Y-m-d', strtotime("$day -1 day"));
foreach ([['A1', 'COMPLETED', $it(['P1', 'K1', 90000, 2]), $at($day, '08'), 200000], ['A2', 'CANCELLED', $it(['P1', 'K1', 90000, 1]), $at($day, '09'), 100000],
    ['A3', 'IN_TRANSIT', $it(['P1', 'K1', 30000, 1], ['P2', 'K2', 90000, 1]), $at($day, '09'), 160000], ['A4', 'UNPAID', $it(['P1', 'K1', 90000, 1]), $at($day, '10'), 100000],
    ['A5', 'DELIVERED', $it(['P2', 'K2', 50000, 1]), $at($day, '23'), null], ['A6', 'COMPLETED', $it(['P2', 'K2', 0, 1]), $at($day, '23'), 0], ['B1', 'COMPLETED', $it(['P1', 'K1', 90000, 1]), $at($before, '12'), 100000]] as $r) { $ins->execute($r); }
$db->exec("REPLACE INTO tiktok_settlements (shop_id, order_id, status, revenue, fee_tax, affiliate, shipping, settlement, refund) VALUES
    ('PA','A1','SETTLED',160000,40000,12000,5000,115000,40000), ('PA','A3','UNSETTLED',160000,30000,0,0,130000,NULL), ('PA','A2','SETTLED',0,0,0,3000,-3000,NULL)");
$db->exec("REPLACE INTO tiktok_aff_orders (shop_id, order_id, sku_id, creator, content_type, gmv) VALUES ('PA','A1','K1','linh','VIDEO',180000), ('PA','A3','K2','an','LIVE',90000), ('PA','A2','K1','an','VIDEO',90000)");
$shop = FlashSale::shop('tiktok:PA');
$r = MarketAnalytics::report($shop, $day, $day, 0.5);
$t = $r['cur']['t'];
$ok($t['gmv'] === 530000.0 && (int) $t['orders'] === 5 && (int) $t['units'] === 7 && (int) $t['sku_orders'] === 6 && $r['cur']['free'] === 1, 'Seller Center totals: cancelled and unpaid in, zero-value samples out, SKU orders');
$ok((int) $t['cancel'] === 1 && $t['cancel_gmv'] === 90000.0 && $t['unpaid_gmv'] === 90000.0 && $t['rev'] === 350000.0, 'cancelled split out, customer-paid without them');
$ok($t['payout'] === 115000.0 + 130000 + 25000, 'wallet: settled + estimate + average ratio for the order without a figure');
$f = $r['cur']['fin'];
$ok($f['settled'] === 1 && $f['est'] === 1 && $f['avg'] === 2 && $f['none'] === 0 && $r['cur']['refund'] === ['orders' => 1, 'amount' => 40000.0, 'known' => 1], 'wallet sources and refund');
$db->exec("UPDATE tiktok_settlements SET revenue = 0, refund = 0 WHERE shop_id = 'PA' AND order_id = 'A1'");
$z = MarketAnalytics::report($shop, $day, $day, 0.5)['cur']['refund'];
$db->exec("UPDATE tiktok_settlements SET revenue = 160000, refund = 999000 WHERE shop_id = 'PA' AND order_id = 'A1'");
$ok($z['amount'] === 180000.0 && MarketAnalytics::report($shop, $day, $day, 0.5)['cur']['refund']['amount'] === 180000.0, 'settled with no revenue = fully refunded; refund never above what the customer paid');
$db->exec("UPDATE tiktok_settlements SET refund = 40000 WHERE shop_id = 'PA' AND order_id = 'A1'");
$ok($r['cur']['s'][8]['refund_known'] === 1 && $r['cur']['s'][9]['refund_known'] === 0, 'slot without refund data is unknown, not zero');
$ok($r['cur']['fee'] === ['fee' => 58000.0, 'affiliate' => 12000.0, 'shipping' => 5000.0], 'fees of cancelled orders left out, affiliate split from platform fee');
$ok($r['cur']['aff']['VIDEO'] === 270000.0 && $r['cur']['aff']['LIVE'] === 90000.0, 'affiliate GMV by content, mixed order split by value');
$ok($r['cur']['s'][8]['gmv'] === 180000.0 && $r['cur']['s'][9]['gmv'] === 210000.0 && $r['cur']['s'][23]['payout'] === 25000.0 && count($r['cur']['s']) === 24, 'hourly series');
$ok($r['prev']['t']['gmv'] === 90000.0 && $r['cur']['products']['P1']['gmv'] === 390000.0 && $r['cur']['products']['P1']['gmv_p'] === 90000.0 && $r['cur']['products']['P1']['cancel'] === 1, 'previous day and products');
$ok(abs(array_sum(array_column($r['cur']['products'], 'gmv')) - $t['gmv']) < 0.01, 'products add up to GMV');
$r2 = MarketAnalytics::report($shop, $before, $day);
$ok(!$r2['hourly'] && array_keys($r2['cur']['s']) === [$before, $day] && $r2['cur']['t']['gmv'] === 620000.0 && $r2['cur']['fin']['none'] === 3, 'daily series; no ratio => orders without wallet figure are counted');
// Hôm nay chỉ so tới cùng giờ hôm qua
$y = time() - 86400;
$ins->execute(['Y1', 'COMPLETED', $it(['P1', 'K1', 1000, 1]), $y - 60, 1000]);
$ins->execute(['Y2', 'COMPLETED', $it(['P1', 'K1', 5000, 1]), $y + 600, 5000]);
$r = MarketAnalytics::report($shop, date('Y-m-d'), date('Y-m-d'));
$in = static fn (int $ts): bool => date('Y-m-d', $ts) === date('Y-m-d', strtotime('-1 day'));
$ok($r['prev']['t']['gmv'] === ($in($y - 60) ? 1000.0 : 0.0) && $r['prev']['full']['gmv'] === ($in($y - 60) ? 1000.0 : 0.0) + ($in($y + 600) ? 5000.0 : 0.0), 'today compared up to the same time yesterday');
// Analytics API
MarketAnalytics::db()->exec("DELETE FROM mkt_shop_perf WHERE shop_id = 'PA'");
$ok($r['perf'] === null && MarketAnalytics::syncPerf($shop) === 35, 'analytics days stored, today not final yet');
$p = MarketAnalytics::report($shop, $before, $day)['perf'];
$ok($p['types'] === ['LIVE' => 500000.0, 'VIDEO' => 1200000.0, 'PRODUCT_CARD' => 300000.0] && $p['views'] === 10000 && $p['buyers'] === null, 'content split summed, distinct buyers not summed');
$ok(MarketAnalytics::report($shop, $day, date('Y-m-d'))['perf'] === null, 'no partial content numbers');
try { MarketAnalytics::syncPerf(FlashSale::shop('tiktok:PN')); } catch (Throwable) { }
$ok(MarketAnalytics::state(FlashSale::shop('tiktok:PN'))['scope'] === true, 'missing permission remembered');
// Shopee
$db->exec("REPLACE INTO shopee_shops (shop_id, shop_name, access_token, refresh_token, token_expires_at) VALUES (779, 'Shopee phân tích', 'at', 'rt', $exp)");
$st = $db->prepare('REPLACE INTO shopee_orders (shop_id, order_sn, order_status, items_json, create_time) VALUES (779, ?, ?, ?, ?)');
foreach ([['S1', 'COMPLETED', 70000], ['S2', 'IN_CANCEL', 30000], ['S3', 'TO_RETURN', 20000]] as [$sn, $s, $v]) { $st->execute([$sn, $s, $it(['9', '91', $v, 1]), $at($day, '08')]); }
$r = MarketAnalytics::report(FlashSale::shop('shopee:779'), $day, $day);
$ok($r['cur']['t']['gmv'] === 120000.0 && $r['cur']['t']['rev'] === 90000.0 && $r['cur']['refund']['amount'] === 20000.0 && $r['perf'] === null, 'Shopee: own orders, cancelling and returning');
echo $fails ? "FAIL $fails\n" : "ALL OK\n";
exit($fails ? 1 : 0);

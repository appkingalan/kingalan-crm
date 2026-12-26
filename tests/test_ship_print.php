<?php
// Kiểm thử In đơn sàn: kéo đơn chờ giao, kho, gom đơn giống nhau, chuẩn bị hàng, nhãn, đánh dấu đã in (máy chủ TikTok / Shopee giả).
require __DIR__ . '/../app/bootstrap.php';
foreach (['TIKTOK_API_HOST' => 'http://127.0.0.1:8092', 'TIKTOK_APP_KEY' => 'k', 'TIKTOK_APP_SECRET' => 's', 'SHOPEE_PARTNER_ID' => '12345', 'SHOPEE_PARTNER_KEY' => 'testkey', 'SHOPEE_HOST' => 'http://127.0.0.1:8093'] as $k => $v) { $_ENV[$k] = $v; }
$log = '/tmp/ka_mock_ship.json';
@unlink($log);
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$err = static function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$db = TikTokShop::db();
Shopee::db();
$exp = time() + 86400 * 30;
$db->exec("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('IN', 'cph-in', 'Shop in đơn', 'fin-tok', 'r', $exp), ('IX', 'cph', 'Shop thiếu quyền in', 'noscope', 'r', $exp)");
ShipPrint::db()->exec('DELETE FROM mkt_ship_parts');
Settings::set('ship_wh_names', null);
$shop = FlashSale::shop('tiktok:IN');
$mine = static fn () => array_filter(ShipPrint::units(), static fn ($u) => $u['shop']['id'] === 'IN');
$K = static fn (string $p) => "tiktok:IN|$p";

$ok(ShipPrint::refresh($shop) === 10, 'every open order pulled, page by page');
$ok(Settings::get('ship_label_tiktok:IN') === '1' && !ShipPrint::labelBlocked($shop), 'label permission checked while syncing');
$u = $mine();
$ok(count($u) === 8 && !isset($u[$K('PK6')]) && !isset($u[$K('PK10')]) && $u[$K('PK11')]['state'] === 'cho', 'TikTok-warehouse orders and shipped packages left out');
$ok($u[$K('PK7')]['orders'] === ['IN7', 'IN8'] && $u[$K('PK7')]['qty'] === 2 && $u[$K('PK7')]['sig'] === $u[$K('PK9')]['sig'], 'combined orders are one package; item order does not matter');
$ok(ShipPrint::warehouseName('tiktok:IN', 'W1') === 'Kho Bình Tân' && ShipPrint::warehouseName('tiktok:IN', 'LA123456') === 'Kho mã …123456', 'warehouse names, id shown when unknown');
$g = ShipPrint::groups(array_filter($u, static fn ($x) => $x['state'] === 'cho'));
$ok(count($g) === 4 && $g[0]['wh'] === 'Kho Bình Tân' && array_map(static fn ($x) => $x['package'], $g[0]['units']) === ['PK1', 'PK2', 'PK5'], 'same SKU + same quantity + same warehouse grouped, also across listings; biggest first');
$ok(reset($g[0]['items'])['qty'] === 2 && !array_filter(array_slice($g, 1), static fn ($x) => count($x['units']) > 1), 'other quantity or warehouse kept apart');
$c = ShipPrint::counts();
$ok($c['cho'] >= 6 && $c['in'] >= 2 && $c['late'] >= 1, 'overview counts');

$r = ShipPrint::ship([$K('PK1'), $K('PK3'), $K('PK5'), $K('PK7'), $K('LA')], 'PICKUP');
$sent = array_map(static fn ($l) => json_decode($l, true), file($log));
$ok($r['ok'] === [$K('PK1')] && count($r['bad']) === 4 && str_contains($r['bad'][$K('PK5')], 'xin huỷ') && str_contains($r['bad'][$K('PK3')], 'not allowed'), 'ship: accepted, refused by TikTok, cancel requested, already arranged, unknown');
$ok($sent === [['packages' => [['id' => 'PK1', 'handover_method' => 'PICKUP'], ['id' => 'PK3', 'handover_method' => 'PICKUP']]]], 'only eligible packages are sent');
$u = $mine();
$ok($u[$K('PK1')]['state'] === 'in' && $u[$K('PK3')]['state'] === 'cho', 'only accepted packages move to printing');

$pdf = ShipPrint::label($u[$K('PK1')], 'SHIPPING_LABEL', 'A6');
$ok(str_starts_with($pdf, '%PDF') && str_contains($pdf, '(PK1)') && $mine()[$K('PK1')]['tracking'] === 'VNPK1', 'label downloaded, tracking number stored');
$ok(str_contains($err(fn () => ShipPrint::label($u[$K('PK2')], 'SHIPPING_LABEL', 'A6')), 'chưa chuẩn bị hàng'), 'no label before arranging shipment');
$ok(ShipPrint::mark([$K('PK7')], true) === 1 && (int) $db->query("SELECT COUNT(*) FROM mkt_ship_parts WHERE package_id = 'PK7' AND printed_at > 0 AND print_count = 1")->fetchColumn() === 2, 'printed mark covers every order in the package');
ShipPrint::refresh($shop);
$ok($mine()[$K('PK7')]['printed_at'] > 0, 'mark survives a new sync');
ShipPrint::mark([$K('PK7')], false);
$ok($mine()[$K('PK7')]['printed_at'] === 0, 'mark removed');

$db->exec("INSERT INTO mkt_ship_parts (platform, shop_id, order_id, package_id, state, items_json, seen_at) VALUES ('tiktok', 'IN', 'G1', 'PKG1', 'cho', '[]', 1)");
ShipPrint::refresh($shop); // máy chủ giả trả G1 = COMPLETED
$ok(!isset($mine()[$K('PKG1')]), 'order finished on the platform leaves the list');
ShipPrint::remember('tiktok', 'IN', ['id' => 'IN9', 'status' => 'IN_TRANSIT']);
$ok(!isset($mine()[$K('PK9')]), 'normal order sync removes handed-over orders');

$no = FlashSale::shop('tiktok:IX');
$db->exec("INSERT INTO mkt_ship_parts (platform, shop_id, order_id, package_id, state, items_json, create_time) VALUES ('tiktok', 'IX', 'X1', 'PX1', 'in', '[]', 1)");
$x = ShipPrint::units(['tiktok:IX|PX1'])['tiktok:IX|PX1'];
$ok(str_contains($err(fn () => ShipPrint::label($x, 'SHIPPING_LABEL', 'A6')), 'chưa có quyền Fulfillment') && ShipPrint::labelBlocked($no), 'missing permission explained and remembered');
MarketProducts::rememberScopes('IX', ['seller.order.info', 'seller.fulfillment.basic']);
$ok(!ShipPrint::labelBlocked($no), 'permission detected after re-authorization');
MarketProducts::rememberScopes('IX', ['seller.order.info']);

ShipPrint::rename(['W2' => '  Kho miền Bắc ', 'bad id!' => 'x']);
$ok(ShipPrint::warehouseName('tiktok:IN', 'W2') === 'Kho miền Bắc' && count(ShipPrint::customNames()) === 1, 'manager names win');
ShipPrint::rename(['W2' => '']);
$ok(ShipPrint::warehouseName('tiktok:IN', 'W2') === 'Kho Hà Nội', 'cleared name falls back to the platform name');
$ok($err(fn () => ShipPrint::keys('["x"]')) !== '' && ShipPrint::keys(json_encode([$K('PK1'), $K('PK1')])) === [$K('PK1')] && str_contains($err(fn () => ShipPrint::keys(json_encode(array_map(static fn ($i) => $K("P$i"), range(1, 201))))), '200'), 'keys validated');

$db->exec("REPLACE INTO shopee_shops (shop_id, shop_name, access_token, refresh_token, token_expires_at) VALUES (780, 'Shopee in đơn', 'at', 'rt', $exp)");
$sp = FlashSale::shop('shopee:780');
$ok(ShipPrint::refresh($sp) === 2, 'Shopee open orders pulled');
$S = array_filter(ShipPrint::units(), static fn ($u) => $u['shop']['id'] === '780');
$a = $S['shopee:780|PNSP5'];
$ok($a['state'] === 'in' && $a['qty'] === 2 && $S['shopee:780|PNSO3']['state'] === 'cho' && ShipPrint::warehouseName('shopee:780', $a['wh']) === 'Kho Shopee HCM', 'Shopee packages with warehouse');
$ok(str_contains(ShipPrint::label($a, 'SHIPPING_LABEL', 'A6'), 'nhan SP5 PNSP5'), 'Shopee thermal label created and downloaded');
$ok(str_contains(ShipPrint::ship(['shopee:780|PNSO3'], 'PICKUP')['bad']['shopee:780|PNSO3'], 'trên Shopee'), 'Shopee shipment is arranged on Shopee');
echo $fails ? "FAIL $fails\n" : "ALL OK\n";
exit($fails ? 1 : 0);

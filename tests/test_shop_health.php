<?php
// Kiểm thử Tình trạng tài khoản shop Shopee (Account Health API) với máy chủ giả.
require __DIR__ . '/../app/bootstrap.php';
foreach (['SHOPEE_PARTNER_ID' => '12345', 'SHOPEE_PARTNER_KEY' => 'testkey', 'SHOPEE_HOST' => 'http://127.0.0.1:8093'] as $k => $v) { $_ENV[$k] = $v; }
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$err = static function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$exp = time() + 86400 * 20;
$db = ShopHealth::db();
$db->exec('DELETE FROM shopee_health');
$db->exec("REPLACE INTO shopee_shops (shop_id, shop_name, access_token, refresh_token, token_expires_at) VALUES (780, 'Shop sức khoẻ', 't', 'r', $exp), (781, 'Shop chưa có quyền', 't', 'r', $exp), (782, 'Shop thiếu phần', 't', 'r', $exp)");
$db->exec("REPLACE INTO shopee_products (shop_id, sku_id, item_id, title) VALUES (780, '1011', 101, 'Bông cần sửa')");
ShopHealth::sync(780);
$get = static fn (string $id) => array_column(ShopHealth::all(), null, 'id')[$id];
$d = $get('780')['data'];
$ok($d['rating'] === 2 && count($d['metrics']) === 5 && $get('780')['error'] === '', 'performance saved');
$ok(ShopHealth::points($d) === 3 && $d['points']['total'] === 101, 'penalty points: every page, value after appeal');
$ok(ShopHealth::failed($d) === 1 && ShopHealth::pass($d['metrics'][2]) === true && ShopHealth::pass($d['metrics'][4]) === null, 'targets: failed, met, no figure');
$ok(ShopHealth::value(12.5, 2) === '12,5%' && ShopHealth::value(null, 2) === '—' && ShopHealth::value(100, 1) === '100' && ShopHealth::target($d['metrics'][3]) === '≥ 80%', 'number format');
$ok(ShopHealth::metricName($d['metrics'][4]) === 'M9999' && str_contains(ShopHealth::violation(['violation_type' => 77]), 'mã 77'), 'unknown codes stay visible');
$ok($d['punish']['total'] === 1 && $d['late']['rows'][0]['order_sn'] === 'SOTRE1' && $d['issues']['rows'][0]['item_id'] === 101, 'punishments, late orders, listings');
$m = $err(fn () => ShopHealth::sync(781));
$ok(FlashSale::isScope($m) && $get('781')['data'] === null && $get('781')['error'] !== '', 'missing permission remembered');
ShopHealth::sync(782);
$x = $get('782')['data'];
$ok(ShopHealth::points($x) === null && isset($x['missing']['points']) && $x['late']['total'] === 1, 'a missing part is unknown, not 0');
$_ENV['SHOPEE_PARTNER_KEY'] = 'sai';
$err(fn () => ShopHealth::sync(780));
$_ENV['SHOPEE_PARTNER_KEY'] = 'testkey';
$ok($get('780')['data'] === $d && $get('780')['error'] !== '', 'failed refresh keeps the last figures');
$ok(!str_contains(implode(' ', ShopHealth::auto(time() + 100)), 'Shop sức khoẻ'), 'background sync not repeated within 3 hours');
echo $fails ? "CÓ LỖI\n" : "ALL OK\n";
exit($fails ? 1 : 0);

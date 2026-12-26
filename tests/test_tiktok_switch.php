<?php
// Kiểm thử đổi sang app TikTok Shop mới: so quyền trước khi đổi, giữ dữ liệu, quay lại được app cũ.
require __DIR__ . '/../app/bootstrap.php';
foreach (['TIKTOK_API_HOST' => 'http://127.0.0.1:8092', 'TIKTOK_AUTH_HOST' => 'http://127.0.0.1:8092', 'TIKTOK_APP_KEY' => 'k', 'TIKTOK_APP_SECRET' => 's', 'TIKTOK_SERVICE_ID' => '111'] as $k => $v) { $_ENV[$k] = $v; }
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$err = static function (callable $f): string { try { $f(); return ''; } catch (Throwable $e) { return $e->getMessage(); } };
$db = TikTokShop::db();
$reset = static fn (string $refresh = 'r1', int $exp = 5 * 86400) => $db->prepare("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, open_id, access_token, refresh_token, token_expires_at, orders_synced_to) VALUES ('SW', 'cph1', 'Shop đổi app', 'OID1', 'sw1-ok', ?, ?, 1234)")->execute([$refresh, time() + $exp]);
$ping = static fn (): array => TikTokShop::shopCall(TikTokShop::shop('SW'), 'POST', '/ping', [], ['a' => 'b']);
$reset();
TikTokCreators::upsertCreator('sw_koc', ['open_id' => 'OPEN-CU']);

$ok(TikTokShop::newAppKey() === '' && $err(static fn () => TikTokShop::switchApp('du')) !== '', 'no new app in .env: nothing to switch to');
$_ENV['TIKTOK_NEW_APP_KEY'] = 'k2';
$ok(TikTokShop::newAppKey() === '', 'new app needs its secret too');
$_ENV['TIKTOK_NEW_APP_SECRET'] = 's2';
$_ENV['TIKTOK_NEW_SERVICE_ID'] = '222';
$ok(TikTokShop::newAppKey() === 'k2' && str_contains(TikTokShop::authUrl('x'), '111') && str_contains(TikTokShop::authUrl('x', true), '222'), 'each app has its own authorization link');
$ok($ping()['app'] === 'k' && !TikTokShop::onNewApp(), 'adding the new keys leaves the shop on the old app');

$r = TikTokShop::switchApp('thieu');
$ok($r['shops'] === [] && $r['missing'] === ['seller.product.basic', 'seller.customer_service'], 'missing permissions are listed');
$ok($ping()['app'] === 'k' && TikTokShop::shop('SW')['app_key'] === '', 'shop stays on the old app when permissions are missing');
$ok(str_contains($err(static fn () => TikTokShop::switchApp('la')), 'không phải chủ') && $ping()['app'] === 'k', 'another seller account cannot take over');

$r = TikTokShop::switchApp('du');
$s = TikTokShop::shop('SW');
$ok($r['shops'] === ['Shop đổi app'] && $ping() === ['app' => 'k2', 'cipher' => 'cph2'], 'switched: calls signed with the new app');
$ok((int) $s['orders_synced_to'] === 1234 && $s['open_id'] === 'OID2', 'sync position kept');
$ok((TikTokCreators::profiles(['sw_koc'])['sw_koc']['open_id'] ?? 'x') === '', 'creator ids are looked up again');
TikTokShop::freshShop('SW', true);
$ok($ping()['app'] === 'k2', 'token refresh uses the new app');
$prev = TikTokShop::shop('SW')['prev_json'];
TikTokShop::switchApp('du');
$ok(TikTokShop::shop('SW')['prev_json'] === $prev, 're-authorizing the new app keeps the way back');

TikTokShop::revertApp('SW');
$ok($ping() === ['app' => 'k', 'cipher' => 'cph1'] && (int) TikTokShop::shop('SW')['orders_synced_to'] === 1234, 'back to the old app');
$ok($err(static fn () => TikTokShop::revertApp('SW')) !== '', 'cannot go back twice');

$reset('chet');
$ok(str_contains($err(static fn () => TikTokShop::switchApp('du')), 'Chưa so được quyền') && TikTokShop::shop('SW')['app_key'] === '', 'permissions unknown: not switched blindly');
$ok(TikTokShop::switchApp('thieu', true)['shops'] === ['Shop đổi app'] && $ping()['app'] === 'k2', 'manager can force it');
$reset('chet', -60);
$ok(TikTokShop::switchApp('du')['shops'] === ['Shop đổi app'], 'old connection already dead: switch allowed');
// Sau này đưa khoá mới thành khoá chính, bỏ khoá cũ
$_ENV['TIKTOK_APP_KEY'] = 'k2'; $_ENV['TIKTOK_APP_SECRET'] = 's2'; $_ENV['TIKTOK_NEW_APP_KEY'] = '';
$ok($ping()['app'] === 'k2', 'still works once the new keys become the main keys');

$db->exec("DELETE FROM tiktok_shops WHERE shop_id = 'SW'");
$db->exec("DELETE FROM tiktok_aff_creators WHERE username = 'sw_koc'");
exit($fails ? 1 : 0);

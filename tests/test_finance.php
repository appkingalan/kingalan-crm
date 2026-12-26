<?php
// Kiểm thử đồng bộ tiền về ví (TikTok Shop Finance API) với máy chủ giả tests/mock_tiktok_shop.php.
require __DIR__ . '/../app/bootstrap.php';
$_ENV['TIKTOK_API_HOST'] = 'http://127.0.0.1:8092';
$_ENV['TIKTOK_APP_KEY'] = 'k';
$_ENV['TIKTOK_APP_SECRET'] = 's';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$db = TikTokShop::db();
$db->exec("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('FS', 'cph', 'Shop tài chính', 'fin-tok', 'r', " . (time() + 86400) . ")");
$shop = TikTokShop::shop('FS');
[$n, $done] = TikTokShop::syncFinance($shop, time() + 60);
$ok($done && $n === 3, "finance sync done ($n rows)");
$row = static fn (string $o) => $db->query("SELECT * FROM tiktok_settlements WHERE shop_id = 'FS' AND order_id = '$o'")->fetch();
$f1 = $row('F1'); $f2 = $row('F2');
$ok($f1 && $f1['status'] === 'SETTLED' && (float) $f1['settlement'] === 140000.0 && (float) $f1['affiliate'] === 12000.0 && (float) $f1['shipping'] === 8000.0, 'settled order keeps real statement amount');
$ok((float) $f1['refund'] === 40000.0 && $f2['refund'] === null, 'refunded goods net of seller discount from the statement; unknown before settlement');
$ok($f2 && $f2['status'] === 'UNSETTLED' && (float) $f2['settlement'] === 80000.0 && (float) $f2['fee_tax'] === 15000.0, 'unsettled order has TikTok estimate');
$ok((int) $db->query("SELECT COUNT(*) FROM tiktok_settlements WHERE shop_id = 'FS' AND order_id = ''")->fetchColumn() === 0, 'adjustments not stored as orders');
// Lần 2: số ước tính không ghi đè số đã quyết toán
TikTokShop::syncFinance(TikTokShop::shop('FS'), time() + 60);
$ok((float) $row('F1')['settlement'] === 140000.0 && $row('F1')['status'] === 'SETTLED', 'estimate never overwrites settled amount');
$fs = TikTokShop::finance('FS');
$ok($fs['synced_at'] > 0 && $fs['last_error'] === null && $fs['since_ts'] > time() - 5 * 86400, 'finance state saved');
// Đơn quyết toán từ trước khi có cột tiền hoàn: đọc lại 1 lần dù mốc đã tới hôm nay, lần sau không đọc lại nữa
$db->exec("UPDATE tiktok_settlements SET refund = NULL WHERE shop_id = 'FS'");
$db->exec("UPDATE tiktok_finance_state SET since_ts = " . time() . ", state_json = NULL WHERE shop_id = 'FS'");
Settings::set('tt_refund_from_FS', null);
TikTokShop::syncFinance(TikTokShop::shop('FS'), time() + 3);
$since = TikTokShop::finance('FS')['since_ts'];
$ok($since < time() - 90 * 86400, 'old statements read again for refunds');
TikTokShop::syncFinance(TikTokShop::shop('FS'), time() + 60);
$ok((float) $row('F1')['refund'] === 40000.0 && TikTokShop::finance('FS')['since_ts'] > time() - 5 * 86400, 'refund filled in, then back to recent statements only');
// Hết giờ giữa chừng => lưu trạng thái, lần sau chạy tiếp
$db->exec("DELETE FROM tiktok_finance_state WHERE shop_id = 'FS'");
[, $d2] = TikTokShop::syncFinance(TikTokShop::shop('FS'), time() + 4);
$ok(!$d2 && TikTokShop::finance('FS')['state_json'] !== null, 'resumable state when out of time');
$db->exec("UPDATE tiktok_finance_state SET state_json = '" . json_encode(['phase' => 'stmt_tx', 'token' => 'x', 'stmts' => ['ST1'], 'start' => time()]) . "' WHERE shop_id = 'FS'");
$stt = static fn () => json_decode((string) TikTokShop::finance('FS')['state_json'], true);
TikTokShop::finFail('FS', 'lỗi tạm');
$ok($stt()['stmts'] === ['ST1'] && $stt()['token'] === 'x' && TikTokShop::finance('FS')['last_error'] === 'lỗi tạm', 'one error keeps the place');
TikTokShop::finFail('FS', 'e'); TikTokShop::finFail('FS', 'e');
$ok($stt()['stmts'] === ['ST1'] && $stt()['token'] === '', 'third error in a row reads the current list again');
[, $d3] = TikTokShop::syncFinance(TikTokShop::shop('FS'), time() + 60);
$ok($d3 && TikTokShop::finance('FS')['state_json'] === null, 'resume finishes');
$db->exec("UPDATE tiktok_finance_state SET state_json = '{\"phase\":\"stmt_tx\",\"token\":\"\",\"stmts\":[\"ST1\"],\"start\":1,\"err\":5}' WHERE shop_id = 'FS'");
TikTokShop::finFail('FS', 'e');
$ok(TikTokShop::finance('FS')['state_json'] === null, 'six errors in a row start over');
// Lỗi quyền => báo rõ cần tích Finance Information
$db->exec("UPDATE tiktok_shops SET access_token = 'bad' WHERE shop_id = 'FS'");
$db->exec("DELETE FROM tiktok_settlements WHERE shop_id = 'FS'");
$db->exec("DELETE FROM tiktok_finance_state WHERE shop_id = 'FS'");
try { TikTokShop::syncFinance(TikTokShop::shop('FS'), time() + 60); $ok(false, 'bad token error'); } catch (TikTokShopError $e) { $ok(str_contains($e->getMessage(), '105002'), 'bad token raises clear error'); }
$db->exec("UPDATE tiktok_shops SET access_token = 'noscope' WHERE shop_id = 'FS'");
try { TikTokShop::syncFinance(TikTokShop::shop('FS'), time() + 60); $ok(false, 'scope error'); } catch (TikTokShopError $e) { $ok(str_contains($e->getMessage(), 'Finance Information') && !str_contains($e->getMessage(), 'Token hết hạn'), 'missing Finance scope explained'); }
$db->exec("DELETE FROM tiktok_shops WHERE shop_id = 'FS'");
echo $fails ? "FAILS: $fails\n" : "FINANCE OK\n";
exit($fails ? 1 : 0);

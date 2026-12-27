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
// Đơn trả tiền xong khách mới hoàn: 2 giao dịch ở 2 kỳ => cộng cả hai, không chỉ lấy giao dịch sau; đơn cũ được tính lại 1 lần
$neg = ['type' => 'ORDER', 'revenue_amount' => '-200000', 'fee_tax_amount' => '30000', 'shipping_cost_amount' => '0', 'settlement_amount' => '-170000'];
MarketWallet::saveLines('FS', [$neg + ['id' => 'R1', 'order_id' => 'F1']], 'ST2', time());
MarketWallet::saveLines('FS', [['id' => 'C1', 'type' => 'LOGISTICS_REIMBURSEMENT', 'order_id' => 'F1', 'settlement_amount' => '99000']], 'ST2', time());
$db->exec("UPDATE tiktok_settlements SET settlement = -170000, refund = NULL WHERE shop_id = 'FS' AND order_id = 'F1'");
Settings::set('tt_fin_rollup_FS', null);
TikTokShop::syncFinance(TikTokShop::shop('FS'), time() + 3);
$f1 = $row('F1');
$ok((float) $f1['settlement'] === -30000.0 && (float) $f1['revenue'] === 0.0 && (float) $f1['refund'] === 200000.0 && (float) $f1['fee_tax'] === 10000.0, 'payout then refund: both transactions add up (' . $f1['settlement'] . ')');
TikTokShop::syncFinance(TikTokShop::shop('FS'), time() + 60);
$ok((float) $row('F1')['settlement'] === -30000.0, 'reading one statement again keeps the total');
$ok($row('F2')['status'] === 'UNSETTLED', 'unsettled orders untouched');
$db->exec("DELETE FROM mkt_fin_lines WHERE shop_id = 'FS' AND statement_id = 'ST2'");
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
$db->exec("DELETE FROM mkt_fin_lines WHERE shop_id = 'FS'");
Settings::set('tt_fin_rollup_FS', null);
echo $fails ? "FAILS: $fails\n" : "FINANCE OK\n";
exit($fails ? 1 : 0);

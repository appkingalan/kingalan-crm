<?php
// Kiểm thử Tiền trên các sàn (ví, sẽ quyết toán, đã quyết toán, từng đơn) với máy chủ giả TikTok Shop + Shopee.
require __DIR__ . '/../app/bootstrap.php';
foreach (['TIKTOK_API_HOST' => 'http://127.0.0.1:8092', 'TIKTOK_APP_KEY' => 'k', 'TIKTOK_APP_SECRET' => 's', 'SHOPEE_PARTNER_ID' => '12345', 'SHOPEE_PARTNER_KEY' => 'testkey', 'SHOPEE_HOST' => 'http://127.0.0.1:8093'] as $k => $v) {
    $_ENV[$k] = $v;
}
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$db = MarketWallet::db();
TikTokShop::db();
Shopee::db();
$clean = static function () use ($db): void {
    foreach (['mkt_fin_statements', 'mkt_fin_lines', 'mkt_fin_moves'] as $t) {
        $db->exec("DELETE FROM $t WHERE shop_id IN ('WS', '778')");
    }
    foreach (['tiktok_shops', 'tiktok_orders', 'tiktok_settlements', 'tiktok_finance_state'] as $t) {
        $db->exec("DELETE FROM $t WHERE shop_id = 'WS'");
    }
    foreach (['shopee_shops', 'shopee_orders', 'shopee_settlements'] as $t) {
        $db->exec("DELETE FROM $t WHERE shop_id = 778");
    }
    $db->exec("DELETE FROM ka_settings WHERE k LIKE 'mkt\\_%:WS' OR k LIKE 'mkt\\_%:778'");
    Settings::set('test_mkt_wallet', null); // xoá bộ nhớ đệm Settings
};
$clean();
$db->exec("INSERT INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('WS', 'cph', 'Shop ví', 'fin-tok', 'r', " . (time() + 864000) . ")");
$db->prepare("INSERT INTO tiktok_orders (shop_id, order_id, order_status, items_json, create_time) VALUES ('WS', 'F2', 'IN_TRANSIT', ?, ?)")->execute([json_encode([['name' => 'Bông tẩy trang <b>', 'qty' => 3, 'price' => 33000]]), time()]);
$shop = ['key' => 'tiktok:WS', 'platform' => 'tiktok', 'id' => 'WS', 'name' => 'Shop ví'];
$get = ['san' => 'tiktok', 'shop' => 'WS'];

// Đơn cũ không còn trong danh sách sàn => bị bỏ sau vòng tải
MarketWallet::saveLines('WS', [['id' => 'CU', 'type' => 'ORDER', 'order_id' => 'CU', 'est_settlement_amount' => '999', 'unsettled_reason' => 'X']], '', time() - 100);
[, $done] = TikTokShop::syncFinance(TikTokShop::shop('WS'), time() + 60);
$p = MarketWallet::pending($shop);
$ok($done && $p['count'] === 3 && $p['sum'] === 235000.0, 'pending = 80.000 + 160.000 - 5.000, stale order removed (' . $p['sum'] . ')');
$ok($p['by']['giao'] === ['sum' => 80000.0, 'count' => 1] && $p['by']['cho']['sum'] === 160000.0 && $p['by']['khac']['sum'] === -5000.0, 'pending split by reason');
$ok((float) $p['check']['sum'] === 235000.0 && $p['check']['count'] === 3, 'platform total kept for reconciliation');

$out = implode(' ', MarketWallet::auto(time() + 200));
$ok(!str_contains($out, 'LỖI WS') && !str_contains($out, 'Shop ví LỖI'), 'auto sync runs (' . $out . ')');
$today = date('Y-m-d'); $yest = date('Y-m-d', strtotime('-1 day'));
$s = MarketWallet::settled($shop, $yest, $today);
$ok($s['sum'] === 140000.0 && $s['ads'] === -30000.0 && count($s['rows']) === 1 && $s['missing'] === 0, 'settled excludes GMV Pay, which is reported apart');
$ok(abs($s['revenue'] + $s['fee'] + $s['shipping'] + $s['adjustment'] - $s['sum']) < 0.01, 'revenue + fee + shipping + adjustment = settlement');
$l = MarketWallet::lines($shop, ['state' => 'S', 'from' => $yest, 'to' => $today, 'stmt' => 'ST1', 'q' => '']);
$ok($l['total'] === 1 && $l['sum'] === $s['sum'] && $l['rows'][0]['order_id'] === 'F1' && (float) $l['rows'][0]['affiliate'] === -12000.0, 'orders of the statement add up to the statement');
$db->prepare("INSERT INTO mkt_fin_statements (platform, shop_id, id, stime, ptime, status, settlement) VALUES ('tiktok', 'WS', 'ADSX', ?, ?, 'SETTLED', -7000)")->execute([strtotime('-10 day 00:00'), strtotime('-9 day 04:15')]);
[$d10, $d9] = [date('Y-m-d', strtotime('-10 day')), date('Y-m-d', strtotime('-9 day'))];
$ok(MarketWallet::settled($shop, $d10, $d10)['ads'] === 0.0 && MarketWallet::settled($shop, $d9, $d9)['ads'] === -7000.0, 'GMV Pay counts on the day the money left the wallet, like Seller Center');
$db->exec("DELETE FROM mkt_fin_statements WHERE id = 'ADSX'");

// Ví: chưa có mốc thì không có số; có mốc thì cộng trừ khoản sau mốc
$ok(MarketWallet::wallet($shop)['balance'] === null, 'no wallet figure before the balance is entered');
Settings::set('mkt_wallet_anchor_tiktok:WS', json_encode(['at' => time() - 7200, 'amount' => 1000000, 'by' => 'x']));
$w = MarketWallet::wallet($shop);
$ok($w['balance'] === 1060000.0 && $w['in'] === 140000.0 && $w['out'] === -50000.0 && $w['ads'] === -30000.0, 'balance = anchor + settled - withdrawn - GMV Pay (' . $w['balance'] . ')');
Settings::set('mkt_wallet_anchor_tiktok:WS', json_encode(['at' => time(), 'amount' => 1060000, 'by' => 'x']));
$ok(MarketWallet::wallet($shop)['balance'] === 1060000.0, 'movements before the anchor are not counted twice');
$m = MarketWallet::moves($shop);
$ok($m['total'] === 3 && array_sum(array_map('floatval', array_column($m['rows'], 'amount'))) === 60000.0, 'wallet movements listed once (statement, ads, withdrawal)');

// Trang + bộ lọc
$pg = MarketWallet::page($get + ['xem' => 'se', 'ly' => 'giao', 'don' => 'F2']);
$ok($pg['error'] === '' && $pg['list']['total'] === 1 && ($pg['list']['rows'][0]['items'][0]['qty'] ?? 0) === 3, 'reason + order filter, product joined');
$ok(MarketWallet::eta($pg['list']['rows'][0]) === 'dự kiến 1 ngày sau khi giao', 'expected payout date text');
$ok(MarketWallet::page($get + ['xem' => 'se', 'don' => '%'])['list']['total'] === 0, 'wildcard in search is literal');
foreach (['se', 'da', 'vi'] as $tab) {
    $ts = MarketWallet::page($get + ['xem' => $tab, 'tu' => $yest]);
    $html = (static function () use ($ts): string { ob_start(); require APP_PATH . '/views/pages/_tien-san.php'; return (string) ob_get_clean(); })();
    $ok(str_contains($html, 'Sẽ quyết toán') && str_contains($html, '235.000đ') && str_contains($html, '1.060.000đ') && !str_contains($html, '<b>"'), "panel renders ($tab)");
    if ($tab === 'se') {
        $ok(str_contains($html, 'Bông tẩy trang &lt;b&gt;'), 'product name escaped');
    }
}

// Shopee: số dư thật trên giao dịch ví, đơn đã trả / chưa trả
$db->exec("INSERT INTO shopee_shops (shop_id, shop_name, access_token, refresh_token, token_expires_at, refresh_expires_at) VALUES (778, 'Shopee ví', 'new-tok', 'ref', " . (time() + 864000) . ', ' . (time() + 1728000) . ')');
foreach ([['SO1', 'COMPLETED', 'SETTLED', 60000], ['SX2', 'SHIPPED', 'UNSETTLED', 70000], ['SX3', 'CANCELLED', 'UNSETTLED', 10000]] as [$sn, $os, $fs, $amt]) {
    $db->prepare('INSERT INTO shopee_orders (shop_id, order_sn, order_status, create_time) VALUES (778, ?, ?, ?)')->execute([$sn, $os, time() - 86400]);
    $db->prepare('INSERT INTO shopee_settlements (shop_id, order_sn, status, revenue, fee_tax, affiliate, settlement, order_create_time) VALUES (778, ?, ?, ?, 15000, 5000, ?, ?)')->execute([$sn, $fs, $amt + 20000, $amt, time() - 86400]);
}
$ok(MarketWallet::runShopee('778', time() - 1) === false && MarketWallet::settled(['platform' => 'shopee', 'id' => '778'], $yest, $today)['rows'] === [], 'Shopee history unfinished: no partial settled figure');
$ok(MarketWallet::runShopee('778', time() + 60) === true, 'next run resumes and finishes');
MarketWallet::auto(time() + 200);
$sp = ['key' => 'shopee:778', 'platform' => 'shopee', 'id' => '778', 'name' => 'Shopee ví'];
$ok(MarketWallet::wallet($sp)['balance'] === 340000.0, 'Shopee balance = latest wallet transaction');
$p = MarketWallet::pending($sp);
$ok($p['count'] === 1 && $p['sum'] === 70000.0 && $p['by']['giao']['count'] === 1, 'Shopee pending: only unpaid live orders');
$s = MarketWallet::settled($sp, date('Y-m-d', strtotime('-3 day')), $today);
$ok($s['sum'] === 60000.0 && abs($s['revenue'] + $s['fee'] + $s['shipping'] + $s['adjustment'] - $s['sum']) < 0.01, 'Shopee settled by day from wallet');
$clean();
echo $fails ? "FAILS: $fails\n" : "MARKET WALLET OK\n";
exit($fails ? 1 : 0);

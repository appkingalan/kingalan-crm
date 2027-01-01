<?php
// Lợi nhuận & mục tiêu: lãi từng SKU, cỡ đơn, phí tách loại, đơn huỷ, chỗ rò tiền, lý do huỷ, khoảng cách tới mục tiêu.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$near = static fn (float $a, float $b): bool => abs($a - $b) < 0.01;
$db = TikTokShop::db();
Shopee::db();
Records::pdo()->exec("DELETE FROM ka_products WHERE sku IN ('PRA', 'PRB')");
Records::pdo()->exec("INSERT INTO ka_products (name, sku, cost) VALUES ('Combo thử', 'PRA', 40000), ('Lẻ thử', 'PRB', 30000)");
$day = date('Y-m-d', strtotime('-400 day')); // ngày không test nào khác dùng
$ts = strtotime("$day 09:00");
$it = static fn (array ...$l) => json_encode(array_map(static fn ($x) => ['product_id' => $x[0], 'sku_id' => $x[1], 'sku' => $x[1], 'name' => 'SP ' . $x[1], 'price' => $x[2], 'qty' => $x[3]], $l));
$ins = $db->prepare("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, items_json, create_time, items_value) VALUES ('PRS', ?, ?, ?, $ts, ?)");
foreach ([['R1', 'COMPLETED', $it(['P1', 'PRA', 150000, 1]), 150000], ['R2', 'COMPLETED', $it(['P2', 'PRB', 50000, 1]), 50000], ['R3', 'CANCELLED', $it(['P1', 'PRA', 150000, 1]), 150000],
    ['R4', 'DELIVERED', $it(['P1', 'PRA', 150000, 1], ['P2', 'PRB', 50000, 1]), 200000], ['R5', 'UNPAID', $it(['P1', 'PRA', 150000, 1]), 150000], ['R6', 'COMPLETED', $it(['P2', 'PRB', 0, 1]), 0]] as $r) { $ins->execute($r); }
$db->exec("REPLACE INTO tiktok_settlements (shop_id, order_id, status, revenue, fee_tax, affiliate, shipping, settlement) VALUES ('PRS','R1','SETTLED',150000,40000,15000,2000,108000), ('PRS','R2','SETTLED',50000,18000,0,2000,30000), ('PRS','R6','SETTLED',0,0,0,0,0)");
$s = ProfitRadar::scan('tiktok', $day, $day, 0.7);
$ok($s['cancel'] === ['orders' => 1, 'rev' => 150000.0], 'cancelled order counted apart, unpaid left out');
$ok($near($s['sku']['PRA']['rev'], 300000) && $near($s['sku']['PRA']['payout'], 108000 + 105000) && $near($s['sku']['PRA']['cogs'], 80000), 'mixed order split by value; order without a figure uses the average ratio');
$ok($s['sku']['PRB']['qty'] === 3 && $s['sku']['PRB']['gift'] === 1 && $near($s['sku']['PRB']['cogs'], 90000), 'free sample keeps its cost');
$f = $s['fee'];
$ok($f['orders'] === 2 && $near($f['platform'], 43000) && $near($f['affiliate'], 15000) && $near($f['shipping'], 4000) && $near($f['other'], 0), 'TikTok commission taken out of the platform fee; parts add up to the gap');
$b = $s['band'];
$ok($b['Dưới 60.000đ']['orders'] === 1 && $b['100.000 - 199.999đ']['orders'] === 1 && $b['Từ 200.000đ']['orders'] === 1 && count($b) === 3, 'order size bands, sample not a sale');
$k = ProfitRadar::skus(['tiktok' => $s], ['tiktok' => ['cost' => 40000.0, 'spu' => ['P1' => 30000.0, 'PX' => 5000.0]]], 0.08);
$ok($near($k['PRA']['ads'] + $k['PRB']['ads'], 40000) && $near($k['PRA']['ads'], 30000 + 7500), 'all ad spend is placed: own product first, the rest by revenue');
$ok($near($k['PRA']['profit'], 213000 - 24000 - 80000 - 37500) && array_key_first($k) === 'PRA', 'profit per SKU, best first');
// Chỗ rò: xếp theo tiền
$ch = static fn (string $n, float $rev, float $fee): array => ['state' => 'live', 'name' => $n, 'rev' => $rev, 'fee' => $fee];
$z = ['cancel' => ['orders' => 10, 'rev' => 20e6], 'fee' => $f];
$to = date('Y-m-d', strtotime('-1 day')); $from = date('Y-m-d', strtotime('-30 day'));
$camp = ['ch' => 'tiktok', 'id' => '1', 'live' => false, 'verdict' => '', 'rev' => 0, 'real' => true];
$rep = ['from' => $from, 'to' => $to, 'days' => 30, 't' => ['rev' => 200e6], 'margin' => 0.2, 'prev' => ['tiktok' => 300e6], 'skus' => $k, 'scans' => ['tiktok' => $z, 'shopee' => $z],
    'mk' => ['channels' => ['tiktok' => $ch('TikTok Shop', 100e6, 28e6), 'shopee' => $ch('Shopee', 100e6, 40e6)]],
    'camps' => [$camp + ['name' => 'Đã dừng', 'on' => false, 'cost' => 2e6, 'profit' => 10e6, 'last' => date('Y-m-d', strtotime("$from +9 day"))], $camp + ['name' => 'Lỗ', 'on' => true, 'cost' => 2e6, 'profit' => -1e6, 'last' => $to]]];
$l = array_column(ProfitRadar::leaks($rep), 'money', 'key');
$ok(array_map('round', $l) == ['giam' => 20e6, 'qc-tat' => 20e6, 'phi' => 12e6, 'huy' => 8e6, 'qc-lo' => 1e6] && array_values($l) === (static function ($x) { rsort($x); return $x; })(array_values($l)), 'leaks valued and ranked: ' . json_encode($l));
$ok(!in_array('giam', array_column(ProfitRadar::leaks(['prevPartial' => true] + $rep), 'key'), true), 'no drop claimed when the earlier period is not fully loaded');
// Lý do huỷ
$asked = 0;
$db->exec("UPDATE tiktok_orders SET create_time = " . (time() - 86400) . " WHERE shop_id = 'PRS' AND order_id = 'R3'");
$n = ProfitRadar::fillCancel('tiktok_orders', 'order_id', 'PRS', time() + 5, static function (array $ids) use (&$asked): array { $asked++; return ['R3' => ['BUYER', 'Đổi ý']]; });
$ok($n === 1 && $asked === 1 && ProfitRadar::fillCancel('tiktok_orders', 'order_id', 'PRS', time() + 5, static fn () => throw new Exception('asked twice')) === 0, 'cancel reason asked once per order');
$ok(in_array('Đổi ý', array_column(ProfitRadar::cancelReasons($from, date('Y-m-d'))['rows'], 'reason'), true), 'cancel reasons listed');
// Mục tiêu tháng sau
$next = date('Y-m', strtotime('first day of next month'));
$old = Settings::get('rev_target_' . $next);
Settings::set('rev_target_' . $next, '9000000000');
$g = ProfitRadar::goal($next);
$ok($g['future'] && $g['done'] === 0.0 && $g['left'] === $g['days'] && $near($g['need'], 9e9 / $g['days']), 'next month: need per day over the whole month');
Settings::set('rev_target_' . $next, $old);
// Trang Quảng cáo: phí sàn trừ trên đơn 0đ (hàng mẫu) phải nằm trong tiền về ví
$db->exec("UPDATE tiktok_settlements SET settlement = -25000 WHERE shop_id = 'PRS' AND order_id = 'R6'");
$pay = static fn (): float => array_sum(array_column((new ReflectionMethod('TikTokAds', 'realOrders'))->invoke(null, $db, $day, date('Y-m-d', strtotime("$day +1 day")), static fn (string $p): string => $p, [])[0], 'payout'));
$with = $pay();
$db->exec("UPDATE tiktok_settlements SET settlement = 0 WHERE shop_id = 'PRS' AND order_id = 'R6'");
$ok($near($pay() - $with, 25000), 'ads page: fee charged on a zero-value sample lowers the wallet money');
$db->exec("DELETE FROM tiktok_orders WHERE shop_id = 'PRS'");
$db->exec("DELETE FROM tiktok_settlements WHERE shop_id = 'PRS'");
Records::pdo()->exec("DELETE FROM ka_products WHERE sku IN ('PRA', 'PRB')");
echo $fails ? "FAIL $fails\n" : "ALL OK\n";
exit($fails ? 1 : 0);

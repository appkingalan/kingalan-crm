<?php
// Kế hoạch GMV Max: lãi gộp sản phẩm, ROI hoà vốn, quyết định tăng / giữ / cắt, kết quả lần chỉnh trước.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$near = static fn (?float $a, float $b): bool => $a !== null && abs($a - $b) < 0.01;
$db = TikTokShop::db();
Records::pdo()->exec("DELETE FROM ka_products WHERE sku IN ('GPA')");
Records::pdo()->exec("INSERT INTO ka_products (name, sku, cost) VALUES ('GMV thử', 'GPA', 40000)");
$day = date('Y-m-d', strtotime('-410 day'));
$ts = strtotime("$day 09:00");
$it = static fn (string $p, string $s, int $v, int $q = 1) => ['product_id' => $p, 'sku_id' => $s, 'sku' => $s, 'name' => $s, 'price' => $v, 'qty' => $q];
$ins = $db->prepare("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, items_json, create_time, items_value) VALUES ('GPS', ?, ?, ?, $ts, 0)");
foreach ([['G1', 'COMPLETED', [$it('Q1', 'GPA', 150000)]], ['G2', 'CANCELLED', [$it('Q1', 'GPA', 150000)]], ['G3', 'COMPLETED', [$it('Q1', 'GPA', 0, 2)]], ['G4', 'COMPLETED', [$it('Q2', 'GPX', 100000)]]] as $r) { $ins->execute([$r[0], $r[1], json_encode($r[2])]); }
$db->exec("REPLACE INTO tiktok_settlements (shop_id, order_id, status, revenue, fee_tax, affiliate, shipping, settlement) VALUES ('GPS','G1','SETTLED',150000,0,0,0,110000)");
$p = GmvPlan::products($day, $day, 0.7);
$ok($near($p['Q1']['rev'], 150000) && $near($p['Q1']['cogs'], 40000) && $p['Q1']['gift'] === 2 && $near($p['Q1']['gift_cost'], 80000), 'free samples kept apart from the cost of a sale, cancelled left out');
$ok($near($p['Q2']['payout'], 70000) && $near($p['Q2']['no_cost'], 100000), 'missing cost price noticed');
// 150k: còn 110k − 15k VAT − 40k vốn = 55k; TikTok báo 300k vì tính cả đơn huỷ => giữ lại 55/300
$mk = GmvPlan::keep(['Q1' => 1.0], $p, ['Q1' => 300000.0], 0.10);
$ok($near($mk, 55 / 300), 'margin per reported dong, cancelled sales taken out');
$ok(GmvPlan::keep(['Q1' => 1.0, 'Q2' => 1.0], $p, [], 0.10) === null, 'no advice when much of the campaign has no cost price');
$c = ['mk' => 0.2, 'target' => 12.0, 'budget' => 900e6, 'cost' => 8e6, 'rev' => 100e6, 'roi' => 12.5, 'orders' => 700, 'peak' => 20e6, 'max' => 1.5e6, 'changed' => null];
$d = GmvPlan::decide($c);
$ok($d['act'] === 'tang' && $near($d['need'], 5) && $d['floor'] === 7.5 && $d['roi_new'] === 10.8, 'healthy campaign: one 10% step, never below 1.5x break-even');
$ok($near($d['budget_new'], 3.8e6), 'huge unused budget gets a ceiling: ' . $d['budget_new']);
$ok(abs($d['grow'] - ((0.2 - 1 / 12.5) / (0.2 - 1 / 10.8) - 1)) < 1e-9 && $d['grow'] > 0.1, 'sales growth the step must bring');
$d = GmvPlan::decide(['target' => 15.0, 'roi' => 9.2] + $c);
$ok($d['act'] === 'tang' && $d['roi_new'] === 9.2 && $d['grow'] === 0.0, 'target far above reality is brought to the ROI being reached');
$ok(GmvPlan::decide(['target' => 7.5, 'roi' => 9.0] + $c)['act'] === 'giu', 'at the safe floor: hold');
$d = GmvPlan::decide(['roi' => 4.0, 'target' => 6.0] + $c);
$ok($d['act'] === 'cat' && $d['roi_new'] === 7.5 && $d['budget_new'] === null, 'losing campaign is tightened');
$d = GmvPlan::decide(['roi' => 2.0, 'target' => 6.0] + $c);
$ok($d['act'] === 'cat' && $d['roi_new'] === null, 'heavy loss: pause, no absurd ROI target');
$ok(GmvPlan::decide(['mk' => -0.1] + $c)['act'] === 'cat' && GmvPlan::decide(['mk' => null] + $c)['act'] === 'thieu' && GmvPlan::decide(['orders' => 5] + $c)['act'] === 'giu', 'loss before ads, missing cost, too few orders');
$d = GmvPlan::decide(['budget' => 2e6, 'max' => 1.8e6, 'peak' => 5e6] + $c);
$ok($near($d['budget_new'], 3e6), 'budget nearly used up is raised');
$ok(GmvPlan::decide(['ran' => 1] + $c)['act'] === 'cho', 'a campaign in its first days is left alone');
// Lần chỉnh trước
$x = static fn (int $n): string => date('Y-m-d', strtotime("-$n day"));
$daily = [];
for ($i = 1; $i <= 12; $i++) { $daily[$x($i)] = $i >= 5 ? [1e6, 12e6, 1] : [2e6, 13e6, 1]; }
$e = GmvPlan::effect([$x(8) => 12.0, $x(5) => 12.0, $x(4) => 10.8, $x(1) => 10.8], $daily, 0.2);
$ok($e['days'] === 3 && $near($e['before'], 1.4e6) && $near($e['after'], 0.6e6) && $e['date'] === $x(4), 'effect of the last change measured on full days only');
$ok(GmvPlan::decide(['target' => 10.8, 'changed' => $e] + $c)['act'] === 'lui' && GmvPlan::decide(['target' => 10.8, 'changed' => $e] + $c)['roi_new'] === 12.0, 'step that lowered profit is undone');
$ok(GmvPlan::decide(['changed' => ['days' => 2] + $e] + $c)['act'] === 'cho', 'wait three full days after a change');
$ok(GmvPlan::decide(['target' => 10.8, 'changed' => ['after' => 2e6] + $e] + $c)['roi_new'] === 9.7, 'step that raised profit: next one');
$ok(GmvPlan::effect([$x(3) => 12.0, $x(1) => 12.0], $daily, 0.2) === null, 'no change, no verdict');
$ok(GmvPlan::covered(['A' => 90.0, 'B' => 10.0], ['B' => 'phụ']) === [] && GmvPlan::covered(['A' => 90.0, 'B' => 10.0], ['A' => 'chính']) === ['chính'], 'a stopped best seller is not replaced by a side product');
GmvPlan::snapshot();
GmvPlan::snapshot();
$ok(is_array(GmvPlan::build()['on']), 'plan builds');
$db->exec("DELETE FROM tiktok_orders WHERE shop_id = 'GPS'");
$db->exec("DELETE FROM tiktok_settlements WHERE shop_id = 'GPS'");
Records::pdo()->exec("DELETE FROM ka_products WHERE sku = 'GPA'");
exit($fails ? 1 : 0);

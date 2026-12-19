<?php
// Dữ liệu còn thiếu: ?thieu= lọc đúng (bỏ khách Ngừng, chỉ SP đang bán), cột lạ bị bỏ qua, report đếm theo quyền.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::rows('customers', ['limit' => 1]);
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'DQT %'");
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'DQT%'");
$pdo->exec("INSERT INTO ka_customers (name, phone, status) VALUES ('DQT A', NULL, 'Đang hoạt động'), ('DQT B', '', 'Đang hoạt động'), ('DQT C', '0901', 'Đang hoạt động'), ('DQT D', NULL, 'Ngừng')");
$pdo->exec("INSERT INTO ka_products (sku, name, status, cost) VALUES ('DQT1', 'DQT 1', 'Đang bán', 0), ('DQT2', 'DQT 2', 'Đang bán', 5000), ('DQT3', 'DQT 3', 'Ngừng bán', NULL)");
$w = DataQuality::where(Records::def('customers'), ['thieu' => 'phone']);
$got = array_column(Records::query("SELECT t.name FROM ka_customers t WHERE t.name LIKE 'DQT %' AND " . $w['where'] . ' ORDER BY t.name'), 'name');
$ok($got === ['DQT A', 'DQT B'], 'customers missing phone, skip Ngừng: ' . json_encode($got));
$w = DataQuality::where(Records::def('products'), ['thieu' => 'cost']);
$got = array_column(Records::query("SELECT t.sku FROM ka_products t WHERE t.sku LIKE 'DQT%' AND " . $w['where']), 'sku');
$ok($got === ['DQT1'], 'selling products missing cost (0 counts as missing): ' . json_encode($got));
$ok(DataQuality::where(Records::def('customers'), ['thieu' => 'name']) === [] && DataQuality::where(Records::def('customers'), ['thieu' => 'x`; DROP']) === [] && DataQuality::label('customers', 'phone') !== null, 'unknown column ignored');
$rep = array_column(DataQuality::report(), 'n', 'label');
$ok(($rep['Khách hàng chưa có số điện thoại'] ?? 0) >= 2, 'report counts (CLI = admin)');
$td = array_values(array_filter(Today::items(), static fn ($i) => $i['key'] === 'thieu-gia'))[0] ?? null;
$ok($td !== null && str_contains($td['label'], 'thiếu giá vốn') && str_contains($td['link'], 'thieu=cost'), 'Today item for selling products without cost: ' . ($td['label'] ?? 'none'));
$ans = (string) AiOffline::answer('dữ liệu nào còn thiếu');
$ok(str_contains($ans, 'Dữ liệu còn thiếu:') && str_contains($ans, 'Khách hàng chưa có số điện thoại'), 'AI data gaps intent: ' . mb_substr($ans, 0, 120));
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'DQT %'");
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'DQT%'");
echo $fails ? "DATA QUALITY FAIL\n" : "DATA QUALITY OK\n";
exit($fails ? 1 : 0);

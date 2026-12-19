<?php
// Doanh số theo tỉnh: gộp cách viết tỉnh, bỏ đơn huỷ, tách phần khách chưa ghi tỉnh.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$ok(Regions::norm('tp hcm') === 'TP. Hồ Chí Minh' && Regions::norm('TP.HCM') === 'TP. Hồ Chí Minh' && Regions::norm('Sài Gòn') === 'TP. Hồ Chí Minh', 'HCM aliases');
$ok(Regions::norm('tỉnh bình dương') === 'Bình Dương' && Regions::norm(' hà  nội ') === 'Hà Nội' && Regions::norm('') === '', 'prefix + case + spaces');
$ok(count(Regions::PROVINCES) === 34 && count(array_unique(array_merge(Regions::PROVINCES, array_keys(Regions::MERGED)))) === 64, '34 new + 30 old names (Huế renamed)');
$ok(Regions::norm('binh duong') === 'Bình Dương' && Regions::norm('BR-VT') === 'Bà Rịa - Vũng Tàu' && Regions::norm('thanh hoá') === 'Thanh Hóa' && Regions::norm('Hue') === 'Huế', 'accentless / variant spelling to canonical');
$ok(Regions::current('Bình Dương') === 'TP. Hồ Chí Minh' && Regions::current('kiên giang') === 'An Giang' && Regions::current('Hà Nội') === 'Hà Nội' && Regions::norm('Xã Lạ') === 'Xã Lạ', 'old province maps to new');
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION['user'] = ['username' => $u, 'name' => 'RG', 'role' => '', 'initials' => 'R'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$_SESSION['ka_cost_ok'] = $_SESSION['ka_credit_ok'] = $_SESSION['ka_dup_order_ok'] = true;
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'RGT'");
    $pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'RGT %'");
};
$clean();
$before = Regions::sales(90, 'rgt-owner');
$ok($before['rows'] === [] && $before['total'] == 0, 'empty for unknown owner');
$pid = (int) Records::query('SELECT id FROM ka_products ORDER BY id LIMIT 1')[0]['id'];
$cs = [];
foreach ([['RGT A', 'tp hcm'], ['RGT B', 'Hồ Chí Minh'], ['RGT C', 'Cần Thơ'], ['RGT D', ''], ['RGT E', 'binh duong']] as [$n, $pv]) {
    [$cs[]] = Records::save('customers', ['name' => $n, 'kind' => 'Khách lẻ', 'province' => $pv, 'status' => 'Đang hoạt động']);
}
foreach ([[0, 'Mới', 1000000], [1, 'Đã xác nhận', 2000000], [2, 'Mới', 500000], [3, 'Mới', 300000], [2, 'Đã huỷ', 9000000], [4, 'Mới', 700000]] as [$i, $st, $amt]) {
    [, $e] = Records::save('orders', ['customer_id' => (string) $cs[$i], 'order_date' => date('Y-m-d'), 'items' => ['product_id' => [$pid], 'qty' => ['1'], 'price' => [(string) $amt]], 'status' => $st, 'owner' => $u, 'note' => 'RGT']);
    if ($e) { echo "save err $e\n"; }
}
$pdo->exec("UPDATE ka_orders SET owner = 'rgt-owner' WHERE note = 'RGT'");
$r = Regions::sales(90, 'rgt-owner');
$ok(count($r['rows']) === 2 && $r['rows'][0]['name'] === 'TP. Hồ Chí Minh' && $r['rows'][0]['rev'] == 3700000 && $r['rows'][0]['customers'] === 3 && $r['rows'][0]['old'] === ['Bình Dương'] && $r['rows'][1]['name'] === 'Cần Thơ', 'merged HCM, cancelled excluded: ' . json_encode($r['rows'], JSON_UNESCAPED_UNICODE));
$ok($r['none'] == 300000 && $r['total'] == 4500000, 'no-province share');
$ok(Records::query("SELECT province FROM ka_customers WHERE name = 'RGT A'")[0]['province'] === 'TP. Hồ Chí Minh' && Records::query("SELECT province FROM ka_customers WHERE name = 'RGT D'")[0]['province'] === null, 'province normalised on save');
$pdo->exec("UPDATE ka_orders SET owner = '$u' WHERE note = 'RGT'");
$ans = (string) AiOffline::answer('doanh số theo tỉnh 90 ngày');
$ok(str_contains($ans, 'Doanh số theo tỉnh 90 ngày') && str_contains($ans, 'TP. Hồ Chí Minh') && str_contains($ans, 'gồm Bình Dương'), 'AI region intent: ' . mb_substr($ans, 0, 200));
$ok(AiTools::regions(5)['so_ngay'] === 7 && isset(AiTools::regions(30)['tinh']), 'AI tool clamps days');
$pdo->exec("UPDATE ka_customers SET province = 'tp hcm' WHERE name = 'RGT B'");
$w = Regions::where(Records::def('customers'), ['tinh' => 'Hồ Chí Minh']);
$got = array_column(Records::query("SELECT t.name FROM ka_customers t WHERE t.name LIKE 'RGT %' AND " . $w['where'] . ' ORDER BY t.name'), 'name');
$ok($got === ['RGT A', 'RGT B', 'RGT E'], '?tinh= filter includes merged + variant spellings: ' . json_encode($got, JSON_UNESCAPED_UNICODE));
$ok(Regions::where(Records::def('customers'), ['tinh' => 'Lai Châu'])['where'] === '1 = 0' && Regions::where(Records::def('orders'), ['tinh' => 'Hà Nội']) === [], 'unknown / other entity');
$ok(isset(Regions::inUse()['TP. Hồ Chí Minh']), 'inUse lists new names');
$clean();
echo $fails ? "REGIONS FAIL\n" : "REGIONS OK\n";
exit($fails ? 1 : 0);

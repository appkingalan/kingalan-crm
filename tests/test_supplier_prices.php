<?php
// Giá nhập theo NCC: giá gần nhất mỗi NCC, rẻ nhất trước, NCC khác rẻ hơn, bỏ đơn huỷ.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION['user'] = ['username' => $u, 'name' => 'SP', 'role' => '', 'initials' => 'S'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_purchase_orders WHERE note = 'SPT'");
    $pdo->exec("DELETE FROM ka_suppliers WHERE name LIKE 'SPT %'");
    $pdo->exec("DELETE FROM ka_products WHERE sku = 'SPT-1'");
};
$clean();
[$p] = Records::save('products', ['sku' => 'SPT-1', 'name' => 'SPT Bông', 'price' => '50000', 'status' => 'Đang bán']);
[$s1] = Records::save('suppliers', ['name' => 'SPT NCC Một', 'rating' => 'Đạt']);
[$s2] = Records::save('suppliers', ['name' => 'SPT NCC Hai', 'rating' => 'Đạt']);
$po = static function (int $sid, string $price, string $date, string $st) use ($p): void {
    [, $err] = Records::save('purchase_orders', ['supplier_id' => (string) $sid, 'order_date' => $date, 'items' => ['product_id' => [$p], 'qty' => ['10'], 'price' => [$price]], 'status' => $st, 'note' => 'SPT']);
    if ($err) { echo "save err $err\n"; }
};
$po((int) $s1, '15000', date('Y-m-d', strtotime('-20 day')), 'Đã đặt');
$po((int) $s1, '14000', date('Y-m-d', strtotime('-5 day')), 'Đã đặt');
$po((int) $s2, '12000', date('Y-m-d', strtotime('-10 day')), 'Đã đặt');
$po((int) $s2, '9000', date('Y-m-d', strtotime('-1 day')), 'Đã huỷ');
$l = OrderPrint::supplierPrices((int) $p)[(int) $p] ?? [];
$f = array_values($l);
$ok(count($f) === 2 && $f[0]['sid'] === (int) $s2 && $f[0]['price'] === 12000.0 && $f[1]['price'] === 14000.0 && $f[1]['min'] === 14000.0 && $f[1]['n'] === 2, 'latest price per supplier, cheapest first, cancelled ignored: ' . json_encode($f));
$c1 = OrderPrint::cheaperElsewhere((int) $s1);
$c2 = OrderPrint::cheaperElsewhere((int) $s2);
$ok(($c1[(int) $p]['name'] ?? '') === 'SPT NCC Hai' && !isset($c2[(int) $p]), 'cheaper elsewhere only for the pricier supplier');
$ans = (string) AiOffline::answer('giá nhập SPT-1 ncc nào rẻ');
$ok(str_contains($ans, 'Giá nhập gần nhất: SPT NCC Hai'), 'AI offline supplier prices: ' . $ans);
$clean();
echo $fails ? "SUPPLIER PRICES FAIL\n" : "SUPPLIER PRICES OK\n";
exit($fails ? 1 : 0);

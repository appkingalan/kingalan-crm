<?php
// Biểu mẫu sản phẩm: giá bán lẻ / giá sỉ < giá vốn => nhắc 1 lần, Lưu lần 2 thì qua; đồng bộ (không phải biểu mẫu) không chặn.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$_SESSION = [];
$d = ['sku' => 'PLT1', 'unit' => 'Hộp', 'price' => 20000, 'wholesale_price' => 15000, 'cost' => 23000];
$ok(Profit::checkProduct($d, null) === null, 'not a form save => no warning');
$_POST['e'] = 'products';
$w = Profit::checkProduct($d, null);
$ok(is_string($w) && str_contains($w, 'Giá bán lẻ') && str_contains($w, 'Giá sỉ') && str_contains($w, 'Hộp'), 'warns both prices: ' . $w);
$ok(Profit::checkProduct($d, null) === null, 'second save passes');
$ok(Profit::checkProduct(['sku' => 'PLT2', 'price' => 30000, 'wholesale_price' => 25000, 'cost' => 23000], null) === null, 'prices above cost OK');
$ok(Profit::checkProduct(['sku' => 'PLT3', 'price' => 20000, 'cost' => 0], null) === null, 'no cost => no warning');
$old = ['sku' => 'PLT4', 'price' => 20000, 'wholesale_price' => 0, 'cost' => 23000, 'unit' => 'Gói'];
$ok(Profit::checkProduct($old + ['name' => 'x'], $old) === null, 'unchanged prices on edit => no warning');
$ok(is_string(Profit::checkProduct(['price' => 19000] + $old, $old)), 'edit lowering price warns');
$_SESSION['ka_price_low_ok'] = true;
$ok(Profit::checkProduct(['price' => 18000] + $old, $old) === null, 'bypass flag');
echo $fails ? "PRICE LOW FAIL\n" : "PRICE LOW OK\n";
exit($fails ? 1 : 0);

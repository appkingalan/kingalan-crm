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
// Việc mới hạn đã qua => nhắc 1 lần
$_POST['e'] = 'tasks';
$t = ['title' => 'PLT việc', 'deadline' => date('Y-m-d 17:00:00', time() - 3 * 86400), 'status' => 'Cần làm'];
$w = Hooks::before('tasks', $t, null);
$ok(is_string($w) && str_contains($w, 'đã qua'), 'past deadline warns: ' . (is_string($w) ? $w : 'none'));
$ok(is_array(Hooks::before('tasks', $t, null)), 'second save passes');
$ok(is_array(Hooks::before('tasks', ['deadline' => date('Y-m-d 17:00:00', time() + 86400)] + $t, null)), 'future deadline OK');
$ok(is_array(Hooks::before('tasks', ['deadline' => date('Y-m-d 08:00:00')] + $t, null)), 'today earlier hour OK');
$ok(is_array(Hooks::before('tasks', $t, ['id' => 1] + $t)), 'edit not checked');
// Phiếu xuất tay vượt tồn => nhắc 1 lần
unset($_POST['e']);
$pdo = Records::pdo();
$pdo->exec("DELETE FROM ka_products WHERE sku = 'PLT-SM'");
[$pid] = Records::save('products', ['sku' => 'PLT-SM', 'name' => 'PLT kho', 'status' => 'Đang bán']);
Records::save('stock_moves', ['move_date' => date('Y-m-d'), 'kind' => 'Nhập', 'product_id' => (string) $pid, 'qty' => '5']);
$_POST['e'] = 'stock_moves';
$mv = ['move_date' => date('Y-m-d'), 'kind' => 'Xuất', 'product_id' => (string) $pid, 'qty' => 10];
$w = Hooks::before('stock_moves', $mv, null);
$ok(is_string($w) && str_contains($w, 'tồn âm'), 'issue over stock warns: ' . (is_string($w) ? $w : 'none'));
$ok(is_array(Hooks::before('stock_moves', $mv, null)), 'second save passes');
$ok(is_array(Hooks::before('stock_moves', ['qty' => 3] + $mv, null)), 'within stock OK');
$in = ['move_date' => date('Y-m-d'), 'kind' => 'Nhập', 'product_id' => (string) $pid, 'qty' => 10, 'expiry' => date('Y-m-d', time() - 5 * 86400)];
$w = Hooks::before('stock_moves', $in, null);
$ok(is_string($w) && str_contains($w, 'đã qua'), 'expired lot warns: ' . (is_string($w) ? $w : 'none'));
$ok(is_array(Hooks::before('stock_moves', $in, null)), 'expired lot second save passes');
$ok(is_array(Hooks::before('stock_moves', ['expiry' => date('Y-m-d', time() + 400 * 86400)] + $in, null)), 'long expiry OK');
$pdo->exec("DELETE FROM ka_stock_moves WHERE product_id = " . (int) $pid);
$pdo->exec("DELETE FROM ka_products WHERE id = " . (int) $pid);
echo $fails ? "PRICE LOW FAIL\n" : "PRICE LOW OK\n";
exit($fails ? 1 : 0);

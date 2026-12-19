<?php
// Giao đơn mà kho xuất thiếu hàng: nhắc, gợi ý kho khác; Lưu lần nữa vẫn xuất; sản phẩm chưa theo dõi tồn thì bỏ qua.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION['user'] = ['username' => $u, 'name' => 'WH', 'role' => '', 'initials' => 'W'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$_SESSION['ka_cost_ok'] = $_SESSION['ka_credit_ok'] = $_SESSION['ka_dup_order_ok'] = true;
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE m FROM ka_stock_moves m JOIN ka_products p ON p.id = m.product_id WHERE p.sku LIKE 'WHC-%'");
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'WHC'");
    $pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'WHC-%'");
    $pdo->exec("DELETE FROM ka_warehouses WHERE name LIKE 'WHC %'");
    $pdo->exec("DELETE FROM ka_customers WHERE name = 'WHC khách'");
};
$clean();
[$wa] = Records::save('warehouses', ['name' => 'WHC Kho A']);
[$wb] = Records::save('warehouses', ['name' => 'WHC Kho B']);
[$p] = Records::save('products', ['sku' => 'WHC-1', 'name' => 'WHC Serum', 'price' => '200000', 'status' => 'Đang bán']);
[$q] = Records::save('products', ['sku' => 'WHC-2', 'name' => 'WHC Không theo dõi', 'price' => '200000', 'status' => 'Đang bán']);
[$c] = Records::save('customers', ['name' => 'WHC khách', 'kind' => 'Khách lẻ', 'status' => 'Đang hoạt động']);
foreach ([[$wa, 3], [$wb, 20]] as [$w, $n]) {
    [, $e] = Records::save('stock_moves', ['move_date' => date('Y-m-d'), 'kind' => 'Nhập', 'product_id' => (string) $p, 'warehouse_id' => (string) $w, 'qty' => (string) $n]);
    $ok($e === null, 'stock in ' . $e);
}
$in = ['customer_id' => (string) $c, 'order_date' => date('Y-m-d'), 'items' => ['product_id' => [$p, $q], 'qty' => ['5', '2'], 'price' => ['200000', '200000']], 'warehouse_id' => (string) $wa, 'status' => 'Đã giao', 'note' => 'WHC'];
[$id, $err] = Records::save('orders', $in);
$ok($id === null && str_contains((string) $err, 'WHC Kho A') && str_contains((string) $err, 'WHC Serum cần 5, còn 3') && str_contains((string) $err, 'kho WHC Kho B còn 20') && !str_contains((string) $err, 'Không theo dõi'), 'warns with other warehouse: ' . $err);
[$id, $err] = Records::save('orders', $in);
$ok($id && $err === null, 'second save goes through');
$ok((float) Records::scalar('SELECT SUM(qty) FROM ka_stock_moves WHERE product_id = ? AND warehouse_id = ?', [$p, $wa]) === -2.0, 'stock moved out of A anyway');
[$id2, $err2] = Records::save('orders', ['warehouse_id' => (string) $wb, 'items' => ['product_id' => [$p], 'qty' => ['5'], 'price' => ['200000']]] + $in);
$ok($id2 && $err2 === null, 'enough in B: no warning ' . $err2);
$clean();
echo $fails ? "WHCHECK FAIL\n" : "WHCHECK OK\n";
exit($fails ? 1 : 0);

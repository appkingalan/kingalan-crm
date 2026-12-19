<?php
// Chống nhập trùng đơn: đơn mới cùng khách + ngày + tổng với đơn tạo trong 24h => nhắc 1 lần, Lưu lại thì cho tạo; khác tổng / đơn huỷ / sửa đơn thì không nhắc.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION['user'] = ['username' => $u, 'name' => 'OD', 'role' => '', 'initials' => 'O'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$_SESSION['ka_cost_ok'] = $_SESSION['ka_credit_ok'] = true;
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'ODT'");
    $pdo->exec("DELETE FROM ka_customers WHERE name = 'ODT Khách'");
};
$clean();
[$cid] = Records::save('customers', ['name' => 'ODT Khách', 'kind' => 'Khách lẻ', 'status' => 'Đang hoạt động']);
$pid = (int) Records::query('SELECT id FROM ka_products ORDER BY id LIMIT 1')[0]['id'];
$in = ['customer_id' => (string) $cid, 'order_date' => date('Y-m-d'), 'items' => ['product_id' => [$pid], 'qty' => ['2'], 'price' => ['900000']], 'status' => 'Mới', 'owner' => $u, 'note' => 'ODT'];
[$id1, $e1] = Records::save('orders', $in);
$ok($e1 === null && $id1 > 0, 'first order saved');
[$id2, $e2] = Records::save('orders', $in);
$ok($id2 === null || $id2 === 0 ? str_contains((string) $e2, 'nhập trùng') : false, 'same order again => warning: ' . var_export($e2, true));
[$id3, $e3] = Records::save('orders', $in);
$ok($e3 === null && $id3 > 0, 'save again => allowed');
[$id4, $e4] = Records::save('orders', ['items' => ['product_id' => [$pid], 'qty' => ['3'], 'price' => ['900000']]] + $in);
$ok($e4 === null && $id4 > 0, 'different total => no warning');
[, $e5] = Records::save('orders', ['status' => 'Đã xác nhận'] + $in, $id1);
$ok($e5 === null, 'editing an order => no warning');
$_SESSION['ka_dup_order_ok'] = true;
$ok(OrderDup::check(['customer_id' => $cid, 'order_date' => date('Y-m-d'), 'total' => 1800000], null) === null, 'bypass flag');
unset($_SESSION['ka_dup_order_ok']);
$pdo->exec("UPDATE ka_orders SET status = 'Đã huỷ' WHERE note = 'ODT'");
$ok(OrderDup::find(['customer_id' => $cid, 'order_date' => date('Y-m-d'), 'total' => 1800000]) === null, 'cancelled orders ignored');
$clean();
echo $fails ? "ORDER DUP FAIL\n" : "ORDER DUP OK\n";
exit($fails ? 1 : 0);

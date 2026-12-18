<?php
// Thu tiền đơn: setField có lý do (cho phép trường money), cộng đã thanh toán, tự tạo phiếu thu đúng tài khoản.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$pdo->exec("DELETE FROM ka_transactions WHERE note LIKE '%PAYT1%'");
$pdo->exec("DELETE FROM ka_orders WHERE code = 'PAYT1'");
$pdo->exec("DELETE FROM ka_customers WHERE name = 'PAYT khách'");
$pdo->exec("INSERT INTO ka_customers (name) VALUES ('PAYT khách')");
$cid = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO ka_orders (code, customer_id, order_date, items, total, paid, status) VALUES ('PAYT1', ?, CURDATE(), ?, 9050000, 0, 'Đã giao')")->execute([$cid, json_encode([['product_id' => 0, 'name' => 'Hàng test', 'qty' => 1, 'price' => 9050000]])]);
$oid = (int) $pdo->lastInsertId();
$ok(Records::setField('orders', $oid, 'paid', '5000000') !== null, 'bulk mode still refuses money field');
Hooks::$payAccount = 'Tiền mặt';
$err = Records::setField('orders', $oid, 'paid', '5000000', 'thu tiền');
Hooks::$payAccount = null;
$ok($err === null, 'pay with reason allowed');
$ok((float) Records::query('SELECT paid FROM ka_orders WHERE id = ?', [$oid])[0]['paid'] === 5000000.0, 'paid updated');
$tx = Records::query("SELECT amount, account, kind, customer_id FROM ka_transactions WHERE note LIKE '%PAYT1%'");
$ok(count($tx) === 1 && (float) $tx[0]['amount'] === 5000000.0 && $tx[0]['account'] === 'Tiền mặt' && $tx[0]['kind'] === 'Thu' && (int) $tx[0]['customer_id'] === $cid, 'receipt created with chosen account');
Records::setField('orders', $oid, 'paid', '9050000', 'thu tiền');
$tx = Records::query("SELECT amount, account FROM ka_transactions WHERE note LIKE '%PAYT1%' ORDER BY id");
$ok(count($tx) === 2 && (float) $tx[1]['amount'] === 4050000.0 && $tx[1]['account'] === 'Ngân hàng', 'second payment = delta, default bank');
$ok(Records::setField('orders', $oid, 'code', 'X', 'thu tiền') !== null, 'readonly field refused');
$pdo->exec("DELETE FROM ka_transactions WHERE note LIKE '%PAYT1%'");
$pdo->exec("DELETE FROM ka_orders WHERE code = 'PAYT1'");
$pdo->exec("DELETE FROM ka_customers WHERE name = 'PAYT khách'");
// Tạo đơn giống đơn cũ: giữ SP + SL, giá theo giá sỉ hiện tại, bỏ SP ngừng bán
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'REOT%'");
$pdo->exec("INSERT INTO ka_products (sku, name, price, wholesale_price, status) VALUES ('REOT1', 'REOT Bông', 45000, 30000, 'Đang bán'), ('REOT2', 'REOT Cũ', 20000, 0, 'Ngừng'), ('REOT3', 'REOT Toner', 99000, 0, 'Đang bán')");
$ids = array_column(Records::query("SELECT id, sku FROM ka_products WHERE sku LIKE 'REOT%'"), 'id', 'sku');
$re = OrderPrint::reorderItems(json_encode([['product_id' => $ids['REOT1'], 'name' => 'x', 'qty' => 10, 'price' => 25000], ['product_id' => $ids['REOT2'], 'qty' => 5, 'price' => 1], ['product_id' => $ids['REOT3'], 'qty' => 2, 'price' => 1]]));
$ok(count($re) === 2 && $re[0]['price'] === 30000.0 && $re[0]['qty'] === 10.0 && $re[0]['name'] === 'REOT Bông' && $re[1]['price'] === 99000.0, 'reorder items: current prices, discontinued dropped');
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'REOT%'");
echo $fails ? "ORDER PAY FAIL\n" : "ORDER PAY OK\n";
exit($fails ? 1 : 0);

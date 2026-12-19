<?php
// Khách hay mua kèm: đếm cặp sản phẩm cùng đơn, ngưỡng tối thiểu, top 3, bỏ đơn huỷ.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$m = CrossSell::pairs([[1, 2], [1, 2, 3], [2, 1], [1, 3], [1, 4], [4], [5, 5, 1]]);
$ok(($m[1][0] ?? null) === [2, 3] && ($m[1][1] ?? null) === [3, 2] && count($m[1]) === 2, 'top pairs for 1 (4 and 5 below min): ' . json_encode($m[1] ?? null));
$ok(($m[2] ?? null) === [[1, 3]] && !isset($m[4]) && !isset($m[5]), 'symmetric, min 2 enforced');
$big = CrossSell::pairs(array_fill(0, 3, [10, 11, 12, 13, 14]));
$ok(count($big[10]) === CrossSell::TOP, 'max 3 suggestions');
// từ đơn thật trong DB: 2 đơn chung A+B => gợi ý; đơn huỷ không tính
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION['user'] = ['username' => $u, 'name' => 'XS', 'role' => '', 'initials' => 'X'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$_SESSION['ka_cost_ok'] = $_SESSION['ka_credit_ok'] = $_SESSION['ka_dup_order_ok'] = true;
$pdo = Records::pdo();
$pdo->exec("DELETE FROM ka_orders WHERE note = 'XST'");
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'XST-%'");
$pdo->exec("DELETE FROM ka_customers WHERE name = 'XST khách'");
[$a] = Records::save('products', ['sku' => 'XST-A', 'name' => 'XST Sữa rửa mặt', 'price' => '100000', 'status' => 'Đang bán']);
[$b] = Records::save('products', ['sku' => 'XST-B', 'name' => 'XST Bông tẩy trang', 'price' => '50000', 'status' => 'Đang bán']);
[$c] = Records::save('customers', ['name' => 'XST khách', 'kind' => 'Khách lẻ', 'status' => 'Đang hoạt động']);
$it = ['product_id' => [$a, $b], 'qty' => ['1', '1'], 'price' => ['100000', '50000']];
foreach (['Mới', 'Đã giao', 'Đã huỷ'] as $st) {
    [, $err] = Records::save('orders', ['customer_id' => (string) $c, 'order_date' => date('Y-m-d'), 'items' => $it, 'status' => $st, 'note' => 'XST']);
    $ok($err === null, 'order ' . $st . ' saved ' . $err);
}
$map = CrossSell::rebuild();
$ok(($map[(int) $a][0] ?? null) === [(int) $b, 2], 'A -> B with 2 orders (cancelled excluded)');
$fp = CrossSell::forProduct((int) $b);
$ok(($fp[0][1] ?? '') === 'XST Sữa rửa mặt' && $fp[0][2] === 2, 'forProduct names');
$pdo->exec("DELETE FROM ka_stock_moves WHERE product_id IN (" . (int) $a . ',' . (int) $b . ')');
$pdo->exec("DELETE FROM ka_orders WHERE note = 'XST'");
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'XST-%'");
$pdo->exec("DELETE FROM ka_customers WHERE name = 'XST khách'");
CrossSell::rebuild();
echo $fails ? "CROSS FAIL\n" : "CROSS OK\n";
exit($fails ? 1 : 0);

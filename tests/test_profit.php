<?php
// Lãi gộp đơn: doanh thu hàng (trừ ship) - giá vốn; thiếu giá vốn đếm riêng; tháng: tổng, SP lãi nhất, đơn lãi thấp; bán dưới giá vốn => nhắc, Lưu lần nữa mới tạo.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'PFT'");
    $pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'PFT-%'");
    $pdo->exec("DELETE FROM ka_customers WHERE name = 'PFT khách'");
};
$clean();
$pdo->exec("INSERT INTO ka_products (sku, name, cost, price) VALUES ('PFT-A', 'PFT bông A', 20000, 45000), ('PFT-B', 'PFT bông B', NULL, 30000)");
$a = (int) Records::query("SELECT id FROM ka_products WHERE sku = 'PFT-A'")[0]['id'];
$b = (int) Records::query("SELECT id FROM ka_products WHERE sku = 'PFT-B'")[0]['id'];
$pdo->exec("INSERT INTO ka_customers (name) VALUES ('PFT khách')");
$cid = (int) $pdo->lastInsertId();
$it = static fn (array $l) => json_encode($l);
$ins = $pdo->prepare("INSERT INTO ka_orders (customer_id, order_date, items, total, shipping, status, note, code) VALUES (?, CURDATE(), ?, ?, ?, ?, 'PFT', ?)");
$ins->execute([$cid, $it([['product_id' => $a, 'name' => 'PFT bông A', 'qty' => 10, 'price' => 40000]]), 430000, 30000, 'Đã giao', 'PFT1']);   // 400k - 200k = 200k (50%)
$ins->execute([$cid, $it([['product_id' => $a, 'name' => 'PFT bông A', 'qty' => 10, 'price' => 21000]]), 210000, 0, 'Mới', 'PFT2']);          // 210k - 200k = 10k (4.8%)
$ins->execute([$cid, $it([['product_id' => $b, 'name' => 'PFT bông B', 'qty' => 5, 'price' => 30000]]), 150000, 0, 'Mới', 'PFT3']);           // thiếu giá vốn
$ins->execute([$cid, $it([['product_id' => $a, 'name' => 'PFT bông A', 'qty' => 99, 'price' => 1000]]), 99000, 0, 'Đã huỷ', 'PFT4']);         // huỷ: bỏ
Profit::reset();
$p = Profit::order(Records::query("SELECT * FROM ka_orders WHERE code = 'PFT1'")[0]);
$ok($p['rev'] === 400000.0 && $p['cost'] === 200000.0 && $p['gp'] === 200000.0 && $p['pct'] === 50.0 && $p['missing'] === 0, 'order margin excludes shipping: ' . json_encode(array_slice($p, 0, 5)));
$p3 = Profit::order(Records::query("SELECT * FROM ka_orders WHERE code = 'PFT3'")[0]);
$ok($p3['missing'] === 1 && $p3['pct'] === null, 'missing cost counted, no %');
$m = Profit::month();
$mine = array_filter($m['low'], static fn ($o) => $o['code'] === 'PFT2');
$ok(count($mine) === 1 && reset($mine)['pct'] === 4.8, 'low-margin order listed');
$ok(isset($m['products'][$a]) && $m['products'][$a]['gp'] === 210000.0 && $m['products'][$a]['qty'] === 20.0, 'product gp aggregated (cancelled excluded)');
$ok($m['missing'] >= 1, 'month counts orders with missing cost');
// Dưới giá vốn => nhắc
unset($_SESSION['ka_cost_ok']);
$in = ['customer_id' => (string) $cid, 'order_date' => date('Y-m-d'), 'items' => ['product_id' => [$a], 'qty' => ['2'], 'price' => ['15000']], 'status' => 'Mới', 'note' => 'PFT'];
[, $err] = Records::save('orders', $in);
$ok(is_string($err) && str_contains($err, 'dưới giá vốn') && str_contains($err, 'PFT bông A'), 'below-cost warns: ' . var_export($err, true));
[$id, $err] = Records::save('orders', $in);
$ok($err === null && $id > 0, 'second save goes through');
[, $err] = Records::save('orders', ['status' => 'Đã xác nhận'] + $in, $id);
$ok($err === null, 'editing status only (items unchanged) not warned again');
$ok(Profit::belowCost(['items' => $it([['product_id' => $a, 'qty' => 1, 'price' => 20000]])]) === [], 'price = cost is fine');
$clean();
echo $fails ? "PROFIT FAIL\n" : "PROFIT OK\n";
exit($fails ? 1 : 0);

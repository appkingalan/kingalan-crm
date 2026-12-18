<?php
// Giá lần trước: đơn mới nhất (trừ huỷ) theo sản phẩm cho khách / NCC.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$pdo->exec("DELETE FROM ka_orders WHERE note = 'LPT'");
$pdo->exec("DELETE FROM ka_customers WHERE name = 'LPT khách'");
$pdo->exec("INSERT INTO ka_customers (name) VALUES ('LPT khách')");
$cid = (int) $pdo->lastInsertId();
$it = static fn (int $pid, int $price) => json_encode([['product_id' => $pid, 'name' => 'x', 'qty' => 1, 'price' => $price]]);
$ins = $pdo->prepare("INSERT INTO ka_orders (code, customer_id, order_date, items, total, status, note) VALUES (?, ?, ?, ?, 0, ?, 'LPT')");
$ins->execute(['LPT1', $cid, '2026-11-01', $it(901, 30000), 'Đã giao']);
$ins->execute(['LPT2', $cid, '2026-12-01', $it(901, 29000), 'Đã giao']);
$ins->execute(['LPT3', $cid, '2026-12-05', $it(901, 1000), 'Đã huỷ']);
$ins->execute(['LPT4', $cid, '2026-10-01', $it(902, 50000), 'Mới']);
$m = OrderPrint::lastPrices('kh', $cid);
$ok(($m[901]['price'] ?? 0) === 29000.0 && $m[901]['code'] === 'LPT2', 'latest non-cancelled price per product');
$ok(($m[902]['price'] ?? 0) === 50000.0 && $m[902]['date'] === '01/10/2026', 'other product kept');
$ok(OrderPrint::lastPrices('ncc', 999999) === [], 'unknown supplier empty');
$pdo->exec("DELETE FROM ka_orders WHERE note = 'LPT'");
$pdo->exec("DELETE FROM ka_customers WHERE name = 'LPT khách'");
echo $fails ? "LAST PRICE FAIL\n" : "LAST PRICE OK\n";
exit($fails ? 1 : 0);

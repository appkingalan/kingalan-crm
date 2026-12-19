<?php
// Dòng "Tổng" cuối danh sách: cộng cột tiền trên toàn bộ kết quả lọc, có điều kiện riêng (trừ đơn huỷ), không cộng cột ẩn.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::list('orders', [], 1);
$pdo->exec("DELETE FROM ka_orders WHERE note = 'LST'");
$ins = $pdo->prepare("INSERT INTO ka_orders (code, order_date, items, total, paid, status, note) VALUES (?, CURDATE(), '[]', ?, ?, ?, 'LST')");
$ins->execute(['LST-1', 1000000, 400000, 'Mới']);
$ins->execute(['LST-2', 2000000, 2000000, 'Đã giao']);
$ins->execute(['LST-3', 9000000, 0, 'Đã huỷ']);
$def = Records::def('orders');
$s = Records::sums('orders', ['q' => 'LST-', 'where' => $def['sums_where']], $def['sums']);
$ok($s === ['total' => 3000000.0, 'paid' => 2400000.0], 'search + skip cancelled: ' . json_encode($s));
$s = Records::sums('orders', ['q' => 'LST-', 'filters' => ['status' => 'Đã huỷ']], $def['sums']);
$ok(($s['total'] ?? 0) === 9000000.0, 'status filter wins');
$ok(Records::sums('products', [], ['name', 'stock']) === [], 'non-money / virtual columns ignored');
$ok(isset(Records::def('transactions')['sums_by']), 'Thu – Chi needs kind filter before summing');
$pdo->exec("DELETE FROM ka_orders WHERE note = 'LST'");
echo $fails ? "LISTSUMS FAIL\n" : "LISTSUMS OK\n";
exit($fails ? 1 : 0);

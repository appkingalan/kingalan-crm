<?php
// Đơn treo: Mới > 1 ngày, Đã xác nhận > 2 ngày, Đang giao > 5 ngày (theo lần cập nhật cuối); chuyển bước đúng thứ tự.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$clean = static function () use ($pdo): void { $pdo->exec("DELETE FROM ka_orders WHERE note = 'OFT'"); $pdo->exec("DELETE FROM ka_customers WHERE name = 'OFT khách'"); };
$clean();
$pdo->exec("INSERT INTO ka_customers (name) VALUES ('OFT khách')");
$cid = (int) $pdo->lastInsertId();
$now = time();
$ins = $pdo->prepare("INSERT INTO ka_orders (code, customer_id, order_date, items, total, status, owner, note, updated_at) VALUES (?, ?, CURDATE(), '[]', ?, ?, 'hoang', 'OFT', ?)");
$at = static fn (float $d) => date('Y-m-d H:i:s', (int) ($now - $d * 86400));
$ins->execute(['OFT1', $cid, 1000000, 'Mới', $at(1.5)]);          // treo
$ins->execute(['OFT2', $cid, 2000000, 'Mới', $at(0.2)]);          // chưa
$ins->execute(['OFT3', $cid, 3000000, 'Đã xác nhận', $at(3)]);    // treo
$ins->execute(['OFT4', $cid, 4000000, 'Đang giao', $at(4)]);      // chưa
$ins->execute(['OFT5', $cid, 5000000, 'Đang giao', $at(8)]);      // treo
$ins->execute(['OFT6', $cid, 6000000, 'Đã giao', $at(30)]);       // xong
$s = array_values(array_filter(OrderFlow::stuck(null, $now), static fn ($o) => str_starts_with($o['code'], 'OFT')));
$codes = array_column($s, 'code');
sort($codes);
$ok($codes === ['OFT1', 'OFT3', 'OFT5'], 'stuck orders: ' . implode(',', $codes));
$ok($s[0]['code'] === 'OFT5', 'most overdue first');
$ok(count(array_filter(OrderFlow::stuck('nobody', $now), static fn ($o) => str_starts_with($o['code'], 'OFT'))) === 0, 'owner filter');
$id3 = (int) Records::query("SELECT id FROM ka_orders WHERE code = 'OFT3'")[0]['id'];
$ok(OrderFlow::advance($id3, 'Đã giao') !== null, 'cannot skip steps');
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/routes.php'), "case 'don-buoc'"), 'route present');
$clean();
echo $fails ? "ORDERFLOW FAIL\n" : "ORDERFLOW OK\n";
exit($fails ? 1 : 0);

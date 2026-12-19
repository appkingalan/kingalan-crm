<?php
// Mã vạch sản phẩm: trùng / sai số kiểm tra EAN => nhắc 1 lần.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION = ['user' => ['username' => $u, 'name' => 'BC', 'role' => '', 'initials' => 'B']];
$pdo = Records::pdo();
Records::rows('products', ['limit' => 1]);
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'BCT%'");
$_POST['e'] = 'products';
[$a, $e0] = Records::save('products', ['sku' => 'BCT1', 'name' => 'BCT Một', 'barcode' => '8939999000017']);
$ok($e0 === null && $a > 0, 'valid EAN-13 saved');
[, $e1] = Records::save('products', ['sku' => 'BCT2', 'name' => 'BCT Hai', 'barcode' => '8939999000017']);
$ok(is_string($e1) && str_contains($e1, 'BCT1'), 'duplicate warns: ' . $e1);
[$b, $e2] = Records::save('products', ['sku' => 'BCT2', 'name' => 'BCT Hai', 'barcode' => '8939999000017']);
$ok($e2 === null && $b > 0, 'second save passes');
[, $e3] = Records::save('products', ['sku' => 'BCT3', 'name' => 'BCT Ba', 'barcode' => '8939999000018']);
$ok(is_string($e3) && str_contains($e3, 'số cuối phải là 7'), 'bad checksum warns: ' . $e3);
[, $e4] = Records::save('products', ['sku' => 'BCT1', 'name' => 'BCT Một sửa', 'barcode' => '8939999000017'], $a);
$ok($e4 === null, 'edit without barcode change passes');
[, $e5] = Records::save('products', ['sku' => 'BCT4', 'name' => 'BCT Bốn', 'barcode' => 'QP-INTERNAL-01']);
$ok($e5 === null, 'non-EAN internal code passes');
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'BCT%'");
unset($_POST['e']);
exit($fails ? 1 : 0);

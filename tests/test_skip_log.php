<?php
// "Lưu thêm lần nữa" vượt cảnh báo => ghi Nhật ký action bo-qua kèm tên cảnh báo.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION = ['user' => ['username' => $u, 'name' => 'SK', 'role' => '', 'initials' => 'S']];
$pdo = Records::pdo();
Records::rows('customers', ['limit' => 1]);
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'SKL %'");
$_POST['e'] = 'customers';
[, $e1] = Records::save('customers', ['name' => 'SKL A', 'phone' => '09012']);
$ok(is_string($e1) && str_contains($e1, 'chữ số'), 'first save warns');
[$id, $e2] = Records::save('customers', ['name' => 'SKL A', 'phone' => '09012']);
$ok($e2 === null && $id > 0, 'second save passes');
$log = Records::query("SELECT summary FROM ka_activity WHERE action = 'bo-qua' AND entity = 'customers' AND record_id = ? ORDER BY id DESC LIMIT 1", [$id])[0]['summary'] ?? '';
$ok(str_contains($log, 'số điện thoại sai'), 'bypass logged: ' . $log);
[$id2, $e3] = Records::save('customers', ['name' => 'SKL B', 'phone' => '0901234567']);
$ok($e3 === null && !(int) Records::scalar("SELECT COUNT(*) FROM ka_activity WHERE action = 'bo-qua' AND record_id = ? AND entity = 'customers'", [$id2]), 'normal save not logged as bypass');
$td = array_values(array_filter(Today::items(), static fn ($i) => $i['key'] === 'vuot-canh-bao'))[0] ?? null;
$ok($td !== null && str_contains($td['link'], 'hd=bo-qua'), 'Today item: ' . ($td['label'] ?? 'none'));
$ans = (string) AiOffline::answer('ai vượt cảnh báo tuần này');
$ok(str_contains($ans, 'SKL A'), 'AI skipped intent: ' . mb_substr($ans, 0, 120));
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'SKL %'");
unset($_POST['e']);
echo $fails ? "SKIP LOG FAIL\n" : "SKIP LOG OK\n";
exit($fails ? 1 : 0);

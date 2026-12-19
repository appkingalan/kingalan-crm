<?php
// Nhân sự: ngày sinh / vào làm / hết hạn HĐ vô lý => nhắc 1 lần; quản lý là chính mình => lỗi.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION = ['user' => ['username' => $u, 'name' => 'ED', 'role' => '', 'initials' => 'E']];
$pdo = Records::pdo();
Records::rows('employees', ['limit' => 1]);
$pdo->exec("DELETE FROM ka_employees WHERE name LIKE 'EDT %'");
$_POST['e'] = 'employees';
[$a, $e0] = Records::save('employees', ['name' => 'EDT Một', 'birthday' => '1995-03-10', 'start_date' => '2024-01-02']);
$ok($e0 === null && $a > 0, 'normal employee saved');
[, $e1] = Records::save('employees', ['name' => 'EDT Hai', 'birthday' => date('Y') . '-03-10']);
$ok(is_string($e1) && str_contains($e1, 'tuổi'), 'birthday this year warns: ' . $e1);
[$b, $e2] = Records::save('employees', ['name' => 'EDT Hai', 'birthday' => date('Y') . '-03-10']);
$ok($e2 === null && $b > 0, 'second save passes');
[, $e3] = Records::save('employees', ['name' => 'EDT Ba', 'start_date' => '2025-05-01', 'contract_end' => '2024-05-01']);
$ok(is_string($e3) && str_contains($e3, 'trước ngày vào làm'), 'contract end before start warns: ' . $e3);
[, $e4] = Records::save('employees', ['name' => 'EDT Một', 'manager_id' => $a], $a);
$ok(is_string($e4) && str_contains($e4, 'chính nhân viên'), 'self manager blocked');
$dep = (int) Records::scalar('SELECT id FROM ka_departments ORDER BY id LIMIT 1');
$ok(isset(Records::bulkFields(Records::def('employees'))['department_id']), 'department is bulk-editable');
$ok(!$dep || (Records::setField('employees', $a, 'department_id', (string) $dep) === null && (int) Records::find('employees', $a)['department_id'] === $dep), 'bulk set department');
$pdo->exec("DELETE FROM ka_employees WHERE name LIKE 'EDT %'");
unset($_POST['e'], $_SESSION['ka_emp_ok']);
exit($fails ? 1 : 0);

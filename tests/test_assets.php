<?php
// Tài sản công ty: giao người => Đang dùng, nhập kho => bỏ người giữ, nghỉ việc còn giữ tài sản => nhắc thu hồi.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_assets WHERE name LIKE 'AST %'");
    $pdo->exec("DELETE FROM ka_employees WHERE name LIKE 'AST %'");
    $pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%AST %'");
};
$clean();
$ok(Records::def('assets') !== null && str_contains((string) file_get_contents(__DIR__ . '/../app/navigation.php'), "'e' => 'assets'"), 'entity + menu');
[$eid, $e] = Records::save('employees', ['name' => 'AST Nhân viên', 'status' => 'Chính thức']);
$ok(!$e && $eid, 'employee saved ' . ($e ?? ''));
[$aid, $e] = Records::save('assets', ['name' => 'AST Laptop', 'category' => 'Máy tính', 'employee_id' => (string) $eid]);
$a = Records::find('assets', $aid);
$ok(!$e && $a['status'] === 'Đang dùng' && str_starts_with((string) $a['code'], 'TS'), 'assigned => Đang dùng, code TS');
Records::save('employees', ['name' => 'AST Nhân viên', 'status' => 'Nghỉ việc'], $eid);
$n = (int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE '%AST Nhân viên nghỉ việc, còn giữ 1 tài sản%'");
$ok($n >= 1, 'offboarding reminder sent to managers');
$ok(in_array('tai-san', array_column(Today::items(), 'key'), true), 'Today flags unreturned asset');
Records::save('assets', ['name' => 'AST Laptop', 'category' => 'Máy tính', 'employee_id' => (string) $eid, 'status' => 'Trong kho'], $aid);
$ok(Records::find('assets', $aid)['employee_id'] === null, 'back to stock => no holder');
$ok(!in_array('tai-san', array_column(Today::items(), 'key'), true) || (int) Records::scalar("SELECT COUNT(*) FROM ka_assets a JOIN ka_employees e ON e.id = a.employee_id WHERE e.status = 'Nghỉ việc' AND a.status IN ('Đang dùng', 'Đang sửa')") > 0, 'Today clears after return');
$clean();
echo $fails ? "ASSETS FAIL\n" : "ASSETS OK\n";
exit($fails ? 1 : 0);

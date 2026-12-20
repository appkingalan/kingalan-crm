<?php
// Bàn giao: nghỉ việc mà còn giữ việc / khách / cơ hội => nhắc quản lý; chuyển 1 lần sang người nhận, giữ nguyên việc đã xong.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$users = array_values(array_filter(Users::all(true), static fn ($u) => $u['username'] !== ''));
if (count($users) < 2) {
    echo "SKIP: cần ít nhất 2 tài khoản\nHANDOVER OK\n";
    exit(0);
}
$from = 'hv_left';
$to = $users[0]['username'];
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'HV %'");
    $pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'HV %'");
    $pdo->exec("DELETE FROM ka_employees WHERE name LIKE 'HV %'");
    $pdo->exec("DELETE FROM ka_projects WHERE name LIKE 'HV %'");
    $pdo->exec("DELETE FROM ka_warehouses WHERE name LIKE 'HV %'");
    $pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%HV Nhân viên%'");
};
$clean();
[$eid] = Records::save('employees', ['name' => 'HV Nhân viên', 'status' => 'Chính thức']);
$pdo->prepare('UPDATE ka_employees SET username = ? WHERE id = ?')->execute([$from, $eid]);
[$t1] = Records::save('tasks', ['title' => 'HV việc mở', 'status' => 'Mới']);
[$t2] = Records::save('tasks', ['title' => 'HV việc xong', 'status' => 'Hoàn thành']);
[$c1] = Records::save('customers', ['name' => 'HV Khách', 'phone' => '0900000' . random_int(100, 999)]);
$pdo->prepare("UPDATE ka_tasks SET assignee = ? WHERE title LIKE 'HV %'")->execute([$from]);
$pdo->prepare("UPDATE ka_customers SET owner = ? WHERE id = ?")->execute([$from, $c1]);
$c = Handover::counts($from);
$ok(($c['tasks'] ?? 0) === 1 && ($c['customers'] ?? 0) === 1, 'counts only open task + customer');
$old = Records::find('employees', $eid);
$pdo->prepare("UPDATE ka_employees SET status = 'Nghỉ việc' WHERE id = ?")->execute([$eid]);
Hooks::after('employees', $eid, $old, Records::find('employees', $eid)); // tài khoản thử không có trong users nên gọi hook trực tiếp
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE '%HV Nhân viên nghỉ việc, còn phụ trách%'") >= 1, 'managers told to hand over');
$ok(in_array('ban-giao', array_column(Today::items(), 'key'), true), 'Today lists pending handover');
$ok(Handover::transfer($from, $from, ['tasks']) === [] && Handover::transfer($from, 'khong_ton_tai', ['tasks']) === [], 'invalid receiver refused');
$d = Handover::transfer($from, $to, ['tasks']);
$ok(($d['tasks'] ?? 0) === 1 && Records::find('tasks', $t1)['assignee'] === $to && Records::find('tasks', $t2)['assignee'] === $from, 'open task moved, done task kept');
$ok(Handover::counts($from) === ['customers' => 1], 'customer stays until chosen');
Handover::transfer($from, $to, ['customers']);
[$p1] = Records::save('projects', ['name' => 'HV dự án chạy', 'status' => 'Đúng tiến độ']);
[$p2] = Records::save('projects', ['name' => 'HV dự án xong', 'status' => 'Hoàn thành']);
$pdo->prepare("UPDATE ka_projects SET owner = ? WHERE name LIKE 'HV %'")->execute([$from]);
$ok(Handover::counts($from) === ['projects' => 1], 'running project counted, finished one not');
Handover::transfer($from, $to, ['projects']);
$ok(Records::find('projects', $p1)['owner'] === $to && Records::find('projects', $p2)['owner'] === $from, 'running project moved, finished kept');
[$w1] = Records::save('warehouses', ['name' => 'HV Kho']);
$pdo->prepare('UPDATE ka_warehouses SET manager = ? WHERE id = ?')->execute([$from, $w1]);
$ok(Handover::counts($from) === ['warehouses' => 1], 'warehouse keeper counted');
Handover::transfer($from, $to, ['warehouses']);
$ok(Records::find('warehouses', $w1)['manager'] === $to, 'warehouse keeper moved');
$ok(Handover::counts($from) === [] && !in_array($from, array_column(Handover::pending(), 'user'), true), 'nothing left after handover');
$clean();
echo $fails ? "HANDOVER FAIL\n" : "HANDOVER OK\n";
exit($fails ? 1 : 0);

<?php
// Nhân viên mới => việc "Nhận việc: <tên>" cho người tạo, 7 bước, hạn = ngày vào làm (hoặc hôm nay) + 3; sửa hồ sơ không tạo thêm; tắt được.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION['user'] = ['username' => $u, 'name' => 'OB', 'role' => '', 'initials' => 'O'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'Nhận việc: OBT %' OR title LIKE 'Nghỉ việc: OBT %'");
    $pdo->exec("DELETE FROM ka_employees WHERE name LIKE 'OBT %'");
};
$clean();
Settings::set('onboarding_off', '');
$start = date('Y-m-d', strtotime('+5 day'));
[$eid, $err] = Records::save('employees', ['name' => 'OBT Lan', 'position' => 'Sale', 'start_date' => $start, 'status' => 'Thử việc']);
$ok($err === null && $eid > 0, 'employee saved: ' . var_export($err, true));
$t = Records::query("SELECT * FROM ka_tasks WHERE title = 'Nhận việc: OBT Lan'");
$ok(count($t) === 1 && $t[0]['assignee'] === $u && substr((string) $t[0]['deadline'], 0, 10) === date('Y-m-d', strtotime($start . ' +3 day')), 'task for creator, deadline start+3: ' . json_encode($t[0]['deadline'] ?? null));
$ok(count(Checklist::items($t[0])) === count(Onboarding::STEPS) && Checklist::count($t[0]) === '0/7', '7 unticked steps');
Records::save('employees', ['name' => 'OBT Lan', 'position' => 'Sale lead', 'start_date' => $start, 'status' => 'Thử việc'], $eid);
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE title = 'Nhận việc: OBT Lan'") === 1, 'edit does not create another');
Records::save('employees', ['name' => 'OBT Lan', 'position' => 'Sale lead', 'start_date' => $start, 'status' => 'Nghỉ việc'], $eid);
$off = Records::query("SELECT * FROM ka_tasks WHERE title = 'Nghỉ việc: OBT Lan'");
$ok(count($off) === 1 && Checklist::count($off[0]) === '0/' . count(Onboarding::OFF_STEPS), 'leaving => offboarding task with steps');
Records::save('employees', ['name' => 'OBT Lan', 'position' => 'Sale', 'start_date' => $start, 'status' => 'Nghỉ việc'], $eid);
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE title = 'Nghỉ việc: OBT Lan'") === 1, 'edit while left => no second task');
Settings::set('onboarding_off', '1');
Records::save('employees', ['name' => 'OBT Minh', 'status' => 'Thử việc']);
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE title = 'Nhận việc: OBT Minh'") === 0, 'switched off');
Settings::set('onboarding_off', '');
$clean();
echo $fails ? "ONBOARDING FAIL\n" : "ONBOARDING OK\n";
exit($fails ? 1 : 0);

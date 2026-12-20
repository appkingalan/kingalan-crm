<?php
// KA AI (không cần mạng): "ai cần bàn giao" liệt kê người nghỉ việc còn giữ việc; câu hỏi quy trình bàn giao không bị bắt nhầm.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$_SESSION = ['user' => ['username' => 'aihv_admin', 'name' => 'AIHV', 'role' => 'admin', 'initials' => 'A']];
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'AIHV %'");
    $pdo->exec("DELETE FROM ka_employees WHERE name LIKE 'AIHV %'");
};
$clean();
[$eid] = Records::save('employees', ['name' => 'AIHV Người nghỉ', 'status' => 'Chính thức']);
$pdo->prepare("UPDATE ka_employees SET username = 'aihv_left', status = 'Nghỉ việc' WHERE id = ?")->execute([$eid]);
[$t] = Records::save('tasks', ['title' => 'AIHV việc', 'status' => 'Mới']);
$pdo->prepare("UPDATE ka_tasks SET assignee = 'aihv_left' WHERE id = ?")->execute([$t]);
$a = (string) AiOffline::answer('ai cần bàn giao', true);
$ok(str_contains($a, 'AIHV Người nghỉ') && str_contains($a, 'ban-giao'), 'lists person who left with open work');
$a2 = (string) AiOffline::answer('người nghỉ việc còn giữ việc gì không', true);
$ok(str_contains($a2, 'AIHV Người nghỉ'), 'alternate wording');
AiOffline::answer('quy trình bàn giao ca live thế nào', true);
$ok(!in_array('handover', AiOffline::$used ?? [], true), 'process question not hijacked');
$clean();
echo $fails ? "AI HANDOVER FAIL\n" : "AI HANDOVER OK\n";
exit($fails ? 1 : 0);

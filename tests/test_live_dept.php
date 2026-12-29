<?php
// Phòng ban Livestream: tạo một lần, không tạo lại khi đã xoá / đổi tên, ngồi Studio Livestream, có phòng chat, tài khoản chuyển phòng theo hồ sơ.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$admin = Records::query("SELECT username, name FROM users WHERE level = 'admin' ORDER BY id LIMIT 1")[0];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, ['username' => $admin['username'], 'name' => $admin['name'], 'role' => '', 'initials' => 'A',
    'level' => 'admin', 'modules' => array_keys(Perm::MODULES), 'department_id' => null, 'active' => 1, 'id' => 0]);
$pdo = Records::pdo();
$count = static fn (): int => (int) Records::scalar("SELECT COUNT(*) FROM ka_departments WHERE name = 'Livestream'");
$add = static fn () => (new ReflectionMethod(Records::class, 'addLiveDept'))->invoke(null, $pdo);
$id = (int) Records::scalar("SELECT id FROM ka_departments WHERE name = 'Livestream'");
$ok($count() === 1, 'Livestream department seeded once');

$pdo->exec("UPDATE ka_departments SET name = 'Đội phát sóng' WHERE id = $id");
$add();
$ok($count() === 0, 'renamed department is not created again');
$pdo->exec("DELETE FROM ka_settings WHERE k = 'dept_live'");
$pdo->exec("UPDATE ka_departments SET name = 'Phòng Live' WHERE id = $id");
$add();
$ok($count() === 0, 'existing hand-made live department is kept, no duplicate');
$pdo->exec("UPDATE ka_departments SET name = 'Livestream' WHERE id = $id");

foreach (['Livestream', 'Live', 'Phòng Live', 'Studio Live'] as $n) {
    $ok(office_room_of($n)['id'] === 'live', "$n sits in the live studio");
}
$ok(office_room_of('Delivery')['id'] !== 'live' && office_room_of('Media')['id'] === 'media', 'other departments unchanged');
Chat::ensureDefaults();
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_chat_rooms WHERE kind = 'dept' AND department_id = ?", [$id]) === 1, 'department chat room');
$ok((Playbooks::deptMap()['live'] ?? 0) === $id && Playbooks::deptMap()['media'] !== $id, 'playbook maps live department');

$liveTasks = static fn () => array_filter(Playbooks::draft(['title' => 'Chiến dịch Tết set quà', 'description' => '', 'deadline' => null])['plan']['tasks'], static fn ($t) => $t['title'] === 'Livestream đêm sale');
$emp = Records::query("SELECT id, username, department_id FROM ka_employees WHERE code = 'KA012'")[0];
$old = (int) $emp['department_id'];
$t = array_values($liveTasks())[0] ?? null;
$ok($t && $t['department_id'] === Playbooks::deptMap()['media'], 'no live staff yet: live tasks stay with Media');
$move = static function (int $to) use ($emp): ?string {
    return Records::setField('employees', (int) $emp['id'], 'department_id', (string) $to, 'test');
};
$acc = static fn (): int => (int) Records::scalar('SELECT department_id FROM users WHERE username = ?', [$emp['username']]);
$ok($emp['username'] && $acc() === $old, 'staff account starts in the same department');
$ok($move($id) === null && $acc() === $id, 'moving the employee moves the login account');
$t = array_values($liveTasks())[0] ?? null;
$ok($t && $t['department_id'] === $id && $t['assignee'] === $emp['username'], 'live tasks go to live staff');
$other = (int) Playbooks::deptMap()['design'];
Users::update((int) Users::find($emp['username'])['id'], ['department_id' => $other]);
$move($old);
$ok($acc() === $other, 'account placed in another department by hand is kept');
Users::update((int) Users::find($emp['username'])['id'], ['department_id' => $old]);
exit($fails ? 1 : 0);

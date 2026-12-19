<?php
// Các bước của việc: thêm / tick / xoá, tiến độ tự tính, quyền, xong hết => hoàn thành, việc lặp mang bước sang kỳ sau (bỏ tick).
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$u1 = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$as = static function (string $u): void {
    $_SESSION['user'] = ['username' => $u, 'name' => 'CL ' . $u, 'role' => '', 'initials' => 'C'];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
};
$as($u1);
Records::list('tasks', [], 1); // cột ẩn checklist
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'CLT việc%'");
[$id, $err] = Records::save('tasks', ['title' => 'CLT việc thử', 'assignee' => $u1, 'status' => 'Đang làm', 'repeat' => 'Hằng tuần', 'deadline' => date('Y-m-d 17:00', strtotime('+1 day'))]);
$ok($err === null && $id, 'task saved');
$t = Records::find('tasks', (int) $id);
$ok(Checklist::items($t) === [] && Checklist::count($t) === '', 'empty checklist');
$ok(Checklist::apply($t, 'them', "Gọi NCC\n\n Chốt giá \nĐặt hàng") === null, 'add 3 lines');
$t = Records::find('tasks', (int) $id);
$ok(array_column(Checklist::items($t), 't') === ['Gọi NCC', 'Chốt giá', 'Đặt hàng'] && (int) $t['progress'] === 0, 'items stored, progress 0');
$ok(Checklist::apply($t, 'tick', '', 0) === null, 'tick 0');
$t = Records::find('tasks', (int) $id);
$ok(str_contains(Checklist::chip($t), '1/3') && !str_contains(Checklist::chip($t), ' all') && Checklist::chip(['checklist' => null]) === '', 'chip');
$ok(Checklist::count($t) === '1/3' && (int) $t['progress'] === 33, 'progress 33% after 1/3: ' . $t['progress']);
$ok(Checklist::apply($t, 'tick', '', 9) !== null && Checklist::apply($t, 'lam-bay', '') !== null && Checklist::apply($t, 'them', '   ') !== null, 'bad index / op / empty rejected');
Checklist::apply($t, 'xoa', '', 2);
$t = Records::find('tasks', (int) $id);
$ok(Checklist::count($t) === '1/2' && (int) $t['progress'] === 50, 'delete step -> 50%');
Checklist::apply($t, 'tick', '', 1);
$t = Records::find('tasks', (int) $id);
$ok((int) $t['progress'] === 100 && $t['status'] !== 'Hoàn thành', 'all ticked -> 100% but not auto-completed');
$ok(Checklist::apply($t, 'them', str_repeat("x\n", Checklist::MAX)) !== null, 'max steps enforced');
// người khác (không phải người làm / người giao / quản lý) không sửa được
$t2 = $t; $t2['assignee'] = 'ai-do-khac'; $t2['created_by'] = 'nguoi-giao-khac';
$_SESSION['user'] = ['username' => 'khach-la-clt', 'name' => 'X', 'role' => '', 'initials' => 'X'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$ok(!Perm::isManager() ? !Checklist::canEdit($t2) : true, 'stranger cannot edit');
$as($u1);
$ok(Checklist::apply($t, 'xong') === null, 'mark done');
$t = Records::find('tasks', (int) $id);
$ok($t['status'] === 'Hoàn thành', 'status Hoàn thành');
$next = Records::query("SELECT * FROM ka_tasks WHERE title = 'CLT việc thử' AND id <> ? ORDER BY id DESC LIMIT 1", [(int) $id])[0] ?? null;
$ok($next && Checklist::count($next) === '0/2' && $next['status'] === 'Cần làm', 'repeat copies steps unticked: ' . ($next ? Checklist::count($next) : 'none'));
[$dup, $de] = Checklist::duplicate($t);
$d = $dup ? Records::find('tasks', (int) $dup) : null;
$ok($de === null && $d && $d['title'] === 'CLT việc thử' && $d['status'] === 'Cần làm' && empty($d['deadline']) && Checklist::count($d) === '0/2', 'duplicate copies steps unticked, no deadline');
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'CLT việc%'");
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%CLT việc%'");
echo $fails ? "CHECKLIST FAIL\n" : "CHECKLIST OK\n";
exit($fails ? 1 : 0);

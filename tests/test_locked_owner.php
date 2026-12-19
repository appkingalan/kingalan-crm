<?php
// Việc / khách / cơ hội của người đã khoá tài khoản => Dữ liệu còn thiếu + Việc hôm nay.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION = ['user' => ['username' => $u, 'name' => 'LK', 'role' => 'admin', 'initials' => 'L']];
$pdo = Records::pdo();
Records::rows('tasks', ['limit' => 1]);
$pdo->exec("DELETE FROM users WHERE username = 'lkt_off'");
$pdo->exec("INSERT INTO users (username, name, role, active, password_hash) VALUES ('lkt_off', 'LKT Off', 'staff', 0, 'x')");
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'LKT %'");
$pdo->exec("INSERT INTO ka_tasks (title, assignee, status) VALUES ('LKT mở', 'lkt_off', 'Cần làm'), ('LKT xong', 'lkt_off', 'Hoàn thành')");
$w = DataQuality::where(Records::def('tasks'), ['thieu' => 'tk_khoa']);
$names = array_column(Records::query('SELECT title FROM ka_tasks t WHERE ' . $w['where']), 'title');
$ok(in_array('LKT mở', $names, true) && !in_array('LKT xong', $names, true), 'open task of locked user listed, done task not');
$td = array_values(array_filter(Today::items(), static fn ($i) => $i['key'] === 'tk-khoa-viec'))[0] ?? null;
$ok($td !== null && str_contains($td['label'], 'việc chưa xong') && (str_contains($td['link'], 'tk_khoa') || str_contains($td['link'], 'ban-giao')), 'Today item: ' . ($td['label'] ?? 'none'));
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'LKT %'");
$pdo->exec("DELETE FROM users WHERE username = 'lkt_off'");
exit($fails ? 1 : 0);

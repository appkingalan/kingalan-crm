<?php
// Việc lặp lại: xong việc => tự tạo kỳ sau, hạn dời đúng chu kỳ, không tạo trùng.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$now = strtotime('2026-12-18 10:00'); // thứ Sáu
$ok(Hooks::nextDeadline('Hằng ngày', '2026-12-18 17:00:00', $now) === '2026-12-19 17:00:00', 'daily');
$ok(Hooks::nextDeadline('Ngày làm việc (T2–T6)', '2026-12-18 17:00:00', $now) === '2026-12-21 17:00:00', 'weekdays skip weekend');
$ok(Hooks::nextDeadline('Hằng tuần', '2026-12-01 09:00:00', $now) === '2026-12-22 09:00:00', 'weekly catches up past now');
$ok(Hooks::nextDeadline('Hằng tháng', '2027-01-31 17:00:00', strtotime('2027-02-01')) === '2027-02-28 17:00:00', 'monthly 31/1 => 28/2');
$ok(Hooks::nextDeadline('Không lặp', '2026-12-18 17:00:00', $now) === null, 'no repeat');
$pdo = Records::pdo();
$pdo->exec("DELETE FROM ka_tasks WHERE title = 'RP test báo cáo'");
[$id, $err] = Records::save('tasks', ['title' => 'RP test báo cáo', 'repeat' => 'Hằng ngày', 'deadline' => date('Y-m-d 17:00', strtotime('-1 day')), 'status' => 'Đang làm']);
$row = Records::find('tasks', $id);
Records::setField('tasks', $id, 'status', 'Hoàn thành');
$n = Records::query("SELECT status, deadline FROM ka_tasks WHERE title = 'RP test báo cáo' AND id <> ?", [$id]);
$ok($err === null && count($n) === 1 && $n[0]['status'] === 'Cần làm' && strtotime($n[0]['deadline']) > time(), 'next occurrence created after done');
Records::setField('tasks', $id, 'status', 'Đang làm');
Records::setField('tasks', $id, 'status', 'Hoàn thành');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE title = 'RP test báo cáo'") === 2, 'reopen + done again does not duplicate');
$pdo->exec("DELETE FROM ka_tasks WHERE title = 'RP test báo cáo'");
echo $fails ? "REPEAT FAIL\n" : "REPEAT OK\n";
exit($fails ? 1 : 0);

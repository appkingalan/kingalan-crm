<?php
// Khối lượng việc: đếm việc mở / trễ / trong tuần theo người, kèm nghỉ phép; nhãn ô chọn người.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::list('approvals', [], 1);
$clean = static function () use ($pdo): void { $pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'WLT %'"); $pdo->exec("DELETE FROM ka_approvals WHERE title LIKE 'WLT %'"); };
$clean();
$now = strtotime('2026-12-19 10:00');
$u = 'wlt_user';
$ins = $pdo->prepare("INSERT INTO ka_tasks (title, assignee, deadline, status, priority) VALUES (?, ?, ?, ?, ?)");
$ins->execute(['WLT trễ', $u, '2026-12-18 17:00:00', 'Đang làm', 'Cao']);
$ins->execute(['WLT tuần', $u, '2026-12-22 17:00:00', 'Cần làm', 'Bình thường']);
$ins->execute(['WLT xa', $u, '2027-01-30 17:00:00', 'Cần làm', 'Bình thường']);
$ins->execute(['WLT xong', $u, '2026-12-10 17:00:00', 'Hoàn thành', 'Bình thường']);
$pdo->prepare("INSERT INTO ka_approvals (title, kind, status, created_by, leave_from, leave_to, leave_days) VALUES ('WLT nghỉ', 'Nghỉ phép', 'Đã duyệt', ?, '2026-12-19', '2026-12-21', 2)")->execute([$u]);
$w = Workload::all($now)[$u] ?? null;
$ok($w && $w['open'] === 3 && $w['late'] === 1 && $w['week'] === 1 && $w['high'] === 1, 'counts open/late/week/high: ' . json_encode($w));
$ok($w && $w['leave'] && $w['leave']['to'] === '2026-12-21', 'leave attached');
$l = Workload::label($w, $now);
$ok(str_contains($l, '3 việc mở') && str_contains($l, '1 trễ') && str_contains($l, 'đang nghỉ đến 21/12'), 'label: ' . $l);
$ok(Workload::label(null) === 'chưa có việc', 'empty label');
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/views/module.php'), 'id="khoi-luong"'), 'panel present');
$clean();
echo $fails ? "WORKLOAD FAIL\n" : "WORKLOAD OK\n";
exit($fails ? 1 : 0);

<?php
// Nghỉ phép: đếm ngày bỏ Chủ nhật, kiểm tra ngày, số dư phép năm, ai nghỉ hôm nay, nhắc khi giao việc cho người đang nghỉ.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::list('approvals', [], 1); // đảm bảo cột mới
$clean = static function () use ($pdo): void { $pdo->exec("DELETE FROM ka_approvals WHERE title LIKE 'LVT %'"); };
$clean();
$ok(Leave::days('2026-12-19', '2026-12-21') === 2.0, 'Sat-Mon = 2 days (Sunday skipped)');
$d = ['kind' => 'Nghỉ phép', 'leave_from' => '2026-12-22', 'leave_to' => ''];
$ok(Leave::prepare($d) === null && $d['leave_to'] === '2026-12-22' && $d['leave_days'] === 1.0, 'single day default');
$d = ['kind' => 'Nghỉ phép', 'leave_from' => '2026-12-22', 'leave_to' => '2026-12-20'];
$ok(Leave::prepare($d) !== null, 'reject reversed range');
$d = ['kind' => 'Nghỉ phép', 'leave_from' => '', 'leave_to' => ''];
$ok(Leave::prepare($d) !== null, 'require start date');
$d = ['kind' => 'Thanh toán'];
$ok(Leave::prepare($d) === null && !isset($d['leave_days']), 'other kinds untouched');
[$id, $err] = Records::save('approvals', ['title' => 'LVT nghỉ cưới', 'kind' => 'Nghỉ phép', 'leave_from' => '2026-12-21', 'leave_to' => '2026-12-26', 'level' => 'Bình thường']);
$ok($err === null && $id > 0, 'save leave request: ' . ($err ?? ''));
$row = Records::find('approvals', (int) $id);
$ok((float) $row['leave_days'] === 6.0, 'stored 6 days');
$me = (string) $row['created_by'];
$b = Leave::balance($me, 2026);
$ok($b['pending'] >= 6.0, 'pending counted');
$pdo->prepare("UPDATE ka_approvals SET status = 'Đã duyệt' WHERE id = ?")->execute([$id]);
$b2 = Leave::balance($me, 2026);
$ok($b2['used'] - $b['used'] === 6.0 && $b2['left'] === $b2['quota'] - $b2['used'], 'approved days used');
$ok(Leave::on($me, '2026-12-23') !== null && Leave::on($me, '2026-12-27') === null, 'on leave lookup');
$ok(count(array_filter(Leave::between('2026-12-24', '2026-12-24'), static fn ($l) => $l['id'] === (int) $id)) === 1, 'between finds it');
$src = (string) file_get_contents(__DIR__ . '/../app/Hooks.php');
$ok(str_contains($src, 'Leave::prepare') && str_contains($src, 'Leave::on('), 'hooks wired');
$clean();
echo $fails ? "LEAVE FAIL\n" : "LEAVE OK\n";
exit($fails ? 1 : 0);

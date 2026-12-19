<?php
// Chấm công: vào ca / ra ca, tính trễ / về sớm, sửa giờ có lý do, bảng công tháng, mục Việc cần xử lý.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Attendance::db();
$pdo->exec("DELETE FROM ka_attendance WHERE username LIKE 'att_%'");
$oldConf = Settings::get('att_conf');
Attendance::setConf(['start' => '08:00', 'end' => '17:30', 'grace' => 10, 'sat' => 1]);
$day = '2026-12-16'; // thứ 4
$r = Attendance::punch('att_a', strtotime($day . ' 08:25:00'));
$ok($r['kind'] === 'in' && $r['late'] === 25, 'punch in 08:25 => late 25');
$r = Attendance::punch('att_a', strtotime($day . ' 08:25:30'));
$ok($r['kind'] === 'none', 'double tap within 1 minute ignored');
$r = Attendance::punch('att_a', strtotime($day . ' 17:00:00'));
$ok($r['kind'] === 'out' && $r['early'] === 30 && abs($r['hours'] - 8.58) < 0.02, 'punch out 17:00 => early 30, 8.58h');
$ok(Attendance::late($day, $day . ' 08:09:00') === 0, 'within grace not late');
$ok(Attendance::workday('2026-12-19') && !Attendance::workday('2026-12-20'), 'Saturday works, Sunday off');
Attendance::setConf(['start' => '08:00', 'end' => '17:30', 'grace' => 10]);
$ok(!Attendance::workday('2026-12-19'), 'Saturday off when sat unchecked');
Attendance::setConf(['start' => '08:00', 'end' => '17:30', 'grace' => 10, 'sat' => 1]);
$ok(Attendance::fix('att_a', $day, '08:00', '17:30', '') !== null, 'fix requires reason');
$ok(Attendance::fix('att_a', $day, '18:00', '17:30', 'x') !== null, 'fix rejects out before in');
$m = Attendance::month('2026-12', 'att_a', strtotime('2026-12-18 20:00:00'));
$ok($m && $m[0]['present'] === 1 && $m[0]['late'] === 1 && $m[0]['early'] === 1, 'month counts late + early');
$ok(($m[0]['days']['2026-12-17'] ?? '') === 'V' && ($m[0]['days']['2026-12-16'] ?? '') === 'T', 'absent day after start marked V');
$st = $pdo->prepare('SELECT MIN(att_date) FROM ka_attendance'); $st->execute(); $since = (string) $st->fetchColumn();
$ok($since === '' || ($m[0]['days']['2026-12-01'] ?? '') === '' || $since <= '2026-12-01', 'days before first use not absent');
// sửa giờ với lý do => hết trễ
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$ok(Attendance::fix('att_a', $day, '07:58', '17:35', 'Quên bấm') === null, 'manager fix saved');
$m = Attendance::month('2026-12', 'att_a', strtotime('2026-12-18 20:00:00'));
$ok($m[0]['late'] === 0 && $m[0]['days'][$day] === 'X', 'after fix: full day X');
$row = Attendance::row('att_a', $day);
$ok($row['note'] === 'Quên bấm' && $row['edited_by'] !== '', 'fix keeps reason + editor');
$ok(file_exists(__DIR__ . '/../app/views/pages/cham-cong.php') && Perm::PAGES['cham-cong'] === 'cong-viec', 'page + permission');
$ai = (string) AiOffline::answer('Hôm nay ai đi trễ?');
$ok(str_contains($ai, 'Chấm công hôm nay') || str_contains($ai, 'chưa bắt đầu chấm công'), 'KA AI offline answers attendance');
$ok(isset(AiTools::attendance()['hom_nay']), 'AI tool cham_cong');
$pdo->exec("DELETE FROM ka_attendance WHERE username LIKE 'att_%'");
Settings::set('att_conf', $oldConf);
echo $fails ? "ATTENDANCE FAIL\n" : "ATTENDANCE OK\n";
exit($fails ? 1 : 0);

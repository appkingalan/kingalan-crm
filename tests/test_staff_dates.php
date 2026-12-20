<?php
// Mốc nhân sự: hết thử việc (ngày vào + 60), kỷ niệm năm làm việc, cron báo 1 lần.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$keep = Settings::get('staff_dates_sent');
$clean = static function () use ($pdo): void { $pdo->exec("DELETE FROM ka_employees WHERE name LIKE 'SDT %'"); $pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%SDT %'"); };
$clean();
Settings::set('staff_dates_sent', '');
$now = strtotime('2026-12-19 09:00');
$ins = $pdo->prepare("INSERT INTO ka_employees (name, status, start_date) VALUES (?, ?, ?)");
$ins->execute(['SDT Thử việc sắp hết', 'Thử việc', '2026-10-24']);   // +60 = 23/12 => còn 4 ngày
$ins->execute(['SDT Thử việc quá', 'Thử việc', '2026-10-01']);       // 30/11 => quá 19 ngày
$ins->execute(['SDT Thử việc mới', 'Thử việc', '2026-12-01']);       // 30/01 => ngoài 7 ngày
$ins->execute(['SDT Kỷ niệm', 'Chính thức', '2024-12-19']);          // 2 năm hôm nay
$ins->execute(['SDT Vào năm nay', 'Chính thức', '2026-12-19']);      // 0 năm: bỏ
$hd = $pdo->prepare("INSERT INTO ka_employees (name, status, contract_type, contract_end) VALUES (?, 'Chính thức', ?, ?)");
$hd->execute(['SDT HĐ sắp hết', 'Xác định thời hạn', '2026-12-24']);      // còn 5 ngày
$hd->execute(['SDT HĐ 20 ngày', 'Xác định thời hạn', '2027-01-08']);      // còn 20 ngày
$hd->execute(['SDT HĐ xa', 'Xác định thời hạn', '2027-03-01']);           // ngoài 30 ngày
$hd->execute(['SDT HĐ vô thời hạn', 'Không xác định thời hạn', '2026-12-20']); // không nhắc
$c = array_column(array_filter(StaffDates::contracts(30, $now), static fn ($r) => str_starts_with($r['name'], 'SDT')), 'in', 'name');
$ok($c === ['SDT HĐ sắp hết' => 5, 'SDT HĐ 20 ngày' => 20], 'contracts due in 30 days: ' . json_encode($c, JSON_UNESCAPED_UNICODE));
$hd->execute(['SDT HĐ đã hết', 'Xác định thời hạn', date('Y-m-d', strtotime('-3 day'))]);
$hd->execute(['SDT HĐ năm sau', 'Xác định thời hạn', date('Y-m-d', strtotime('+90 day'))]);
$hw = Records::staleWhere(Records::def('employees'), ['hd' => '1'])['where'] ?? '';
$hn = array_column(Records::query("SELECT t.name FROM ka_employees t WHERE t.name LIKE 'SDT HĐ%' AND $hw"), 'name');
$ok(in_array('SDT HĐ đã hết', $hn, true) && !in_array('SDT HĐ năm sau', $hn, true) && !in_array('SDT HĐ vô thời hạn', $hn, true), 'list filter ?hd=1: expired / due contracts only: ' . json_encode($hn, JSON_UNESCAPED_UNICODE));
$p = array_column(array_filter(StaffDates::probation(7, $now), static fn ($r) => str_starts_with($r['name'], 'SDT')), 'in', 'name');
$ok($p === ['SDT Thử việc quá' => -19, 'SDT Thử việc sắp hết' => 4], 'probation due list ordered: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
$a = array_values(array_filter(StaffDates::anniversaries(7, $now), static fn ($r) => str_starts_with($r['name'], 'SDT')));
$ok(count($a) === 1 && $a[0]['years'] === 2 && $a[0]['in'] === 0, 'anniversary 2 years today');
$m1 = StaffDates::cron($now);
$ok(count(array_filter($m1, static fn ($m) => str_contains($m, 'SDT Thử việc'))) >= 2 && count(array_filter($m1, static fn ($m) => str_contains($m, 'tròn 2 năm'))) >= 1, 'cron sends probation + anniversary');
$ok(count(array_filter($m1, static fn ($m) => str_contains($m, 'SDT HĐ sắp hết') && str_contains($m, 'còn 5 ngày'))) >= 1 && !array_filter($m1, static fn ($m) => str_contains($m, 'SDT HĐ xa') || str_contains($m, 'vô thời hạn')), 'cron sends contract reminders');
$m2 = StaffDates::cron($now + 600);
$ok(!array_filter($m2, static fn ($m) => str_contains($m, 'SDT')), 'cron does not repeat');
$ok(StaffDates::cron(strtotime('2026-12-19 20:00')) === [], 'outside 8-12h nothing');
$src = (string) file_get_contents(__DIR__ . '/../app/routes.php');
$ok(str_contains($src, "case 'ns-chinh-thuc'") && str_contains((string) file_get_contents(__DIR__ . '/../bin/tiktok-sync.php'), 'StaffDates::cron'), 'route + cron wired');
$clean();
Settings::set('staff_dates_sent', $keep);
echo $fails ? "STAFFDATES FAIL\n" : "STAFFDATES OK\n";
exit($fails ? 1 : 0);

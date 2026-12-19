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
$p = array_column(array_filter(StaffDates::probation(7, $now), static fn ($r) => str_starts_with($r['name'], 'SDT')), 'in', 'name');
$ok($p === ['SDT Thử việc quá' => -19, 'SDT Thử việc sắp hết' => 4], 'probation due list ordered: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
$a = array_values(array_filter(StaffDates::anniversaries(7, $now), static fn ($r) => str_starts_with($r['name'], 'SDT')));
$ok(count($a) === 1 && $a[0]['years'] === 2 && $a[0]['in'] === 0, 'anniversary 2 years today');
$m1 = StaffDates::cron($now);
$ok(count(array_filter($m1, static fn ($m) => str_contains($m, 'SDT Thử việc'))) >= 2 && count(array_filter($m1, static fn ($m) => str_contains($m, 'tròn 2 năm'))) >= 1, 'cron sends probation + anniversary');
$m2 = StaffDates::cron($now + 600);
$ok(!array_filter($m2, static fn ($m) => str_contains($m, 'SDT')), 'cron does not repeat');
$ok(StaffDates::cron(strtotime('2026-12-19 20:00')) === [], 'outside 8-12h nothing');
$src = (string) file_get_contents(__DIR__ . '/../app/routes.php');
$ok(str_contains($src, "case 'ns-chinh-thuc'") && str_contains((string) file_get_contents(__DIR__ . '/../bin/tiktok-sync.php'), 'StaffDates::cron'), 'route + cron wired');
$clean();
Settings::set('staff_dates_sent', $keep);
echo $fails ? "STAFFDATES FAIL\n" : "STAFFDATES OK\n";
exit($fails ? 1 : 0);

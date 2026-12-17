<?php
// Sinh nhật nhân sự: báo cả công ty đúng ngày, nhắc quản trị trước 1 ngày, mỗi ngày 1 lần.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$pdo->exec("DELETE FROM ka_employees WHERE name LIKE 'BD test%'");
$now = strtotime('today 09:00');
$pdo->prepare("INSERT INTO ka_employees (name, birthday, status) VALUES ('BD test hôm nay', ?, 'Đang làm'), ('BD test ngày mai', ?, 'Đang làm'), ('BD test nghỉ', ?, 'Nghỉ việc')")
    ->execute([date('1995-m-d', $now), date('1996-m-d', $now + 86400), date('1990-m-d', $now)]);
$names = array_column(Birthdays::on(date('Y-m-d', $now)), 'name');
$ok(in_array('BD test hôm nay', $names, true) && !in_array('BD test nghỉ', $names, true), 'today birthdays, skips staff who left');
Settings::set('birthday_sent', null);
$ok(Birthdays::cron(strtotime('today 07:00')) === [], 'nothing before 8h');
$msgs = Birthdays::cron($now);
$ok((bool) array_filter($msgs, static fn ($m) => str_contains($m, 'Hôm nay là sinh nhật BD test hôm nay')), 'company told on the day');
$ok((bool) array_filter($msgs, static fn ($m) => str_contains($m, 'Ngày mai') && str_contains($m, 'BD test ngày mai')), 'admins reminded a day before');
$admin = Records::query("SELECT username FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")[0]['username'];
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE '%BD test ngày mai%'", [$admin]) === 1, 'admin got the reminder');
$ok(Birthdays::cron($now + 3600) === [], 'sent once per day');
$pdo->exec("DELETE FROM ka_employees WHERE name LIKE 'BD test%'");
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%BD test%'");
echo $fails ? "BIRTHDAYS FAIL\n" : "BIRTHDAYS OK\n";
exit($fails ? 1 : 0);

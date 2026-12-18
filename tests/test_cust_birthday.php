<?php
// Sinh nhật khách hàng: danh sách 7 ngày tới, 29/2, tuổi, nhắc người phụ trách trong tin buổi sáng.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$now = strtotime('2027-02-26 09:00');
$admin = Records::query("SELECT username FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")[0]['username'];
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'BD test%'");
$ins = $pdo->prepare("INSERT INTO ka_customers (name, phone, owner, status, birthday) VALUES (?, '0901000111', ?, ?, ?)");
$ins->execute(['BD test hôm nay', $admin, 'Đang hoạt động', '1990-02-26']);
$ins->execute(['BD test 29/2', $admin, 'Đang hoạt động', '1992-02-29']);
$ins->execute(['BD test xa', $admin, 'Đang hoạt động', '1990-03-20']);
$ins->execute(['BD test ngừng', $admin, 'Ngừng', '1990-02-27']);
$ins->execute(['BD test năm sau', $admin, 'Đang hoạt động', '1985-02-20']);
$list = array_values(array_filter(Birthdays::customers(null, 7, $now), static fn ($c) => str_starts_with($c['name'], 'BD test')));
$names = array_column($list, 'name');
$ok($names === ['BD test hôm nay', 'BD test 29/2'], 'within 7 days, nearest first, skips Ngừng: ' . implode(', ', $names));
$ok($list[0]['in'] === 0 && $list[0]['age'] === 37 && Birthdays::when($list[0], $now) === 'Hôm nay', 'today + age');
$ok($list[1]['in'] === 2 && str_contains(Birthdays::when($list[1], $now), '28/02'), '29/2 falls on 28/2 in non-leap year');
$far = array_column(array_filter(Birthdays::customers(null, 366, $now), static fn ($c) => $c['name'] === 'BD test năm sau'), 'in');
$ok($far === [359], 'past birthday wraps to next year');
$ok(Birthdays::customers('nobody-xyz', 7, $now) === [], 'owner filter');
$d = Reminders::digest($now);
$ok(($d[$admin]['bday'] ?? 0) >= 2, 'morning digest counts upcoming customer birthdays for owner');
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'BD test%'");
echo $fails ? "CUST BIRTHDAY FAIL\n" : "CUST BIRTHDAY OK\n";
exit($fails ? 1 : 0);

<?php
// Cơ hội bán hàng cần chăm: quá hạn chốt / lâu chưa cập nhật, nhắc người phụ trách sáng thứ Hai một lần.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$admin = Records::query("SELECT username FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")[0]['username'];
$pdo->exec("DELETE FROM ka_deals WHERE name LIKE 'DL test%'");
$ins = $pdo->prepare('INSERT INTO ka_deals (name, value, stage, owner, expected_date, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), ?)');
$ins->execute(['DL test quá hạn', 50000000, 'Đàm phán', $admin, date('Y-m-d', strtotime('-3 day')), date('Y-m-d H:i:s')]);
$ins->execute(['DL test lâu', 20000000, 'Tiếp cận', $admin, null, date('Y-m-d H:i:s', strtotime('-20 day'))]);
$ins->execute(['DL test ổn', 10000000, 'Gửi báo giá', $admin, date('Y-m-d', strtotime('+5 day')), date('Y-m-d H:i:s')]);
$ins->execute(['DL test đã chốt', 10000000, 'Chốt hợp đồng', $admin, date('Y-m-d', strtotime('-5 day')), date('Y-m-d H:i:s', strtotime('-30 day'))]);
$names = array_column(Deals::attention($admin, 500), 'why', 'name');
$ok(isset($names['DL test quá hạn']) && str_starts_with($names['DL test quá hạn'], 'Quá hạn chốt 3'), 'overdue deal flagged with days');
$ok(isset($names['DL test lâu']) && str_contains($names['DL test lâu'], 'Chưa cập nhật'), 'stale deal flagged');
$ok(!isset($names['DL test ổn']) && !isset($names['DL test đã chốt']), 'on-track and closed deals skipped');
Settings::set('deals_sent', null);
$mon = strtotime('monday this week 09:00');
$ok(Deals::cron($mon + 86400) === [], 'only on Monday');
$out = Deals::cron($mon);
$ok((bool) array_filter($out, static fn ($m) => str_contains($m, 'DL test quá hạn')), 'owner reminded on Monday');
$ok(Deals::cron($mon + 1800) === [], 'once per week');
$pdo->exec("DELETE FROM ka_deals WHERE name LIKE 'DL test%'");
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%DL test%'");
echo $fails ? "DEALS FAIL\n" : "DEALS OK\n";
exit($fails ? 1 : 0);

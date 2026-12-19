<?php
// Khách trùng số điện thoại: mục Việc hôm nay + KA AI trả lời "khách trùng".
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query("SELECT username FROM users ORDER BY id LIMIT 1")[0]['username'];
$_SESSION = ['user' => ['username' => $u, 'name' => 'DP', 'role' => 'admin', 'initials' => 'D']];
$pdo = Records::pdo();
Records::rows('customers', ['limit' => 1]);
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'DPT %'");
$pdo->exec("INSERT INTO ka_customers (name, phone) VALUES ('DPT Một', '0987 111 222'), ('DPT Hai', '+84987111222')");
$td = array_values(array_filter(Today::items(), static fn ($i) => $i['key'] === 'khach-trung'))[0] ?? null;
$ok($td !== null && str_contains($td['link'], 'khach-trung'), 'Today item: ' . ($td['label'] ?? 'none'));
$ans = (string) AiOffline::answer('có khách hàng nào bị trùng không');
$ok(str_contains($ans, 'DPT Một') && str_contains($ans, 'DPT Hai'), 'AI dupes intent: ' . mb_substr($ans, 0, 140));
$did = (int) Records::scalar("SELECT id FROM ka_customers WHERE name = 'DPT Một'");
$ok(isset(Records::bulkFields(Records::def('customers'))['province']), 'province is bulk-editable');
$ok(Records::setField('customers', $did, 'province', 'hcm') === null && Records::find('customers', $did)['province'] === 'TP. Hồ Chí Minh', 'bulk province normalized by hook');
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'DPT %'");
exit($fails ? 1 : 0);

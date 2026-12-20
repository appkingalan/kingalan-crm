<?php
// Ngân sách chi: đặt theo khoản mục, đã chi / chờ duyệt trong tháng, trạng thái, báo 80% / 100% một lần.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$keep = [Settings::get('chi_budget'), Settings::get('budget_alert')];
$clean = static function () use ($pdo): void { $pdo->exec("DELETE FROM ka_transactions WHERE note = 'BGT'"); $pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%ngân sách chi \"Mặt bằng\" tháng 10/2026%'"); };
$clean();
$now = strtotime('2026-10-15 10:00');
$pdo->exec("DELETE FROM ka_transactions WHERE category = 'Mặt bằng' AND tx_date BETWEEN '2026-10-01' AND '2026-10-31'");
Settings::set('budget_alert', '');
$plan = Budget::setPlan(['Mặt bằng' => '10tr', 'Quảng cáo' => '', 'Bán hàng' => '5tr', 'Vàng' => '1tr']);
$ok($plan === ['Mặt bằng' => 10000000.0], 'only expense categories with amount kept');
$ins = $pdo->prepare("INSERT INTO ka_transactions (code, tx_date, kind, category, amount, account, status, note) VALUES (?, ?, 'Chi', 'Mặt bằng', ?, 'Ngân hàng', ?, 'BGT')");
$ins->execute(['BG1', '2026-10-03', 8500000, 'Đã ghi sổ']);
$ins->execute(['BG2', '2026-10-05', 3000000, 'Chờ duyệt']);
$ins->execute(['BG3', '2026-09-28', 9000000, 'Đã ghi sổ']); // tháng trước
$row = array_values(array_filter(Budget::status($now)['rows'], static fn ($r) => $r['cat'] === 'Mặt bằng'))[0] ?? null;
$ok($row && $row['spent'] === 8500000.0 && $row['pending'] === 3000000.0 && $row['pct'] === 85.0 && $row['state'] === 'warn', 'spent / pending / 85% warn');
$ok(Budget::alert('Mặt bằng', $now) === [80], 'alert 80% once');
$ok(Budget::alert('Mặt bằng', $now) === [], 'no repeat alert');
$ins->execute(['BG4', '2026-10-10', 2000000, 'Đã ghi sổ']);
$ok(Budget::alert('Mặt bằng', $now) === [100], 'alert 100%');
$row = array_values(array_filter(Budget::status($now)['rows'], static fn ($r) => $r['cat'] === 'Mặt bằng'))[0];
$ok($row['state'] === 'over' && Budget::status($now)['rows'][0]['cat'] === 'Mặt bằng', 'over budget first');
$ok($row['avg3'] >= 3000000.0 && $row['spike'] !== null && $row['spike'] > 30, 'avg of 3 previous months + spike vs avg: ' . $row['avg3'] . ' / ' . var_export($row['spike'], true));
$n = (int) Records::query("SELECT COUNT(*) n FROM ka_notifications WHERE body LIKE '%ngân sách chi \"Mặt bằng\" tháng 10/2026%'")[0]['n'];
$ok($n >= 2, 'notifications sent');
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/routes.php'), "case 'ngan-sach-luu'") && str_contains((string) file_get_contents(__DIR__ . '/../app/Hooks.php'), 'Budget::alert'), 'route + hook present');
$clean();
Settings::set('chi_budget', $keep[0]);
Settings::set('budget_alert', $keep[1]);
echo $fails ? "BUDGET FAIL\n" : "BUDGET OK\n";
exit($fails ? 1 : 0);

<?php
// Bảng lương: lương theo ngày công (trừ vắng không phép), phạt trễ, phụ cấp, chốt => phiếu chi Chờ duyệt, mở lại => huỷ phiếu.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Payroll::db();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_payroll WHERE username = 'pay_a'");
    $pdo->exec("DELETE FROM ka_attendance WHERE username = 'pay_a'");
    $pdo->exec("DELETE FROM ka_employees WHERE name = 'PAY Nhân viên'");
    $pdo->exec("DELETE FROM ka_transactions WHERE partner = 'PAY Nhân viên'");
    $pdo->exec("DELETE FROM ka_notifications WHERE username = 'pay_a'");
};
$clean();
$oldConf = Settings::get('att_conf');
$oldFine = Settings::get('payroll_late_fine');
Attendance::setConf(['start' => '08:00', 'end' => '17:30', 'grace' => 10, 'sat' => 1]);
Settings::set('payroll_late_fine', '50000');
[$eid, $e] = Records::save('employees', ['name' => 'PAY Nhân viên', 'username' => 'pay_a', 'salary' => '10400000', 'status' => 'Chính thức']);
$ok(!$e && $eid, 'employee saved ' . ($e ?? ''));
$pdo->prepare('UPDATE ka_employees SET username = ? WHERE id = ?')->execute(['pay_a', $eid]); // tài khoản thử, không cần có trong users
$ym = '2026-11';
$ok(Payroll::stdDays($ym) === 25, 'Nov 2026 Mon-Sat = 25 std days');
$now = strtotime('2026-12-05 10:00:00');
// bắt đầu dùng chấm công 23/11: 23 trễ, 24-25 đúng giờ, 26-28 + 30 vắng (4 ngày)
$min = (string) ($pdo->query('SELECT MIN(att_date) FROM ka_attendance')->fetchColumn() ?: '');
Attendance::punch('pay_a', strtotime('2026-11-23 08:30:00'));
Attendance::punch('pay_a', strtotime('2026-11-23 17:40:00'));
Attendance::punch('pay_a', strtotime('2026-11-24 07:55:00'));
Attendance::punch('pay_a', strtotime('2026-11-25 07:55:00'));
$row = null;
foreach (Payroll::month($ym, $now) as $r) {
    if ($r['user'] === 'pay_a') { $row = $r; }
}
$ok($row !== null, 'employee in payroll');
$expAbsent = ($min !== '' && $min < '2026-11-23') ? null : 4;
$ok($expAbsent === null || $row['absent'] === 4, 'absent after first use counted (4) got ' . ($row['absent'] ?? '?'));
$ok($row['late'] === 1 && $row['late_fine'] === 50000, 'late fine 1 × 50k');
$ok(abs($row['base'] - round(10400000 * $row['paid_days'] / 25)) < 1, 'base = salary × paid days / std');
$ok($row['paid_days'] === 25 - $row['absent'], 'paid days = std − absent');
Payroll::save($ym, ['pay_a' => ['allowance' => '1.000.000', 'bonus' => '0', 'deduction' => '200.000', 'note' => 'xăng xe']]);
foreach (Payroll::month($ym, $now) as $r) {
    if ($r['user'] === 'pay_a') { $row = $r; }
}
$ok($row['allowance'] == 1000000 && $row['deduction'] == 200000 && $row['net'] == $row['base'] + 1000000 - 50000 - 200000, 'net = base + allowance − fine − deduction');
$res = Payroll::lock($ym, $now);
$ok($res['n'] >= 1, 'lock creates slips');
$s = Payroll::saved($ym)['pay_a'] ?? null;
$tx = $s && $s['tx_id'] ? Records::find('transactions', (int) $s['tx_id']) : null;
$ok($tx && $tx['status'] === 'Chờ duyệt' && $tx['category'] === 'Lương & thưởng' && (float) $tx['amount'] == $row['net'], 'pending salary tx with net amount');
$ok(count(Payroll::slips('pay_a')) === 1, 'employee sees own slip');
Payroll::save($ym, ['pay_a' => ['allowance' => '9.000.000']]);
$ok((float) Payroll::saved($ym)['pay_a']['allowance'] == 1000000, 'locked row not editable');
$ok(Payroll::unlock($ym, 'pay_a') === null && Records::find('transactions', (int) $tx['id'])['status'] === 'Đã huỷ', 'unlock cancels pending tx');
$ok(Payroll::slips('pay_a') === [], 'slip gone after unlock');
$clean();
Settings::set('att_conf', $oldConf);
Settings::set('payroll_late_fine', $oldFine);
echo $fails ? "PAYROLL FAIL\n" : "PAYROLL OK\n";
exit($fails ? 1 : 0);

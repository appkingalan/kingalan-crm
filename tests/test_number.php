<?php
// Đọc số kiểu Việt, ngày có thật, xuất CSV an toàn, làm sạch tham số đường dẫn.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
foreach (['1.500' => 1500.0, '1,5' => 1.5, '1.5' => 1.5, '12.500' => 12500.0, '1.250.000' => 1250000.0, '1.250,75' => 1250.75, '0.500' => 0.5, '-1.500' => -1500.0, '1500' => 1500.0, '0' => 0.0, 'abc' => null, '' => null] as $in => $want) {
    $got = vn_number((string) $in);
    $ok($got === $want, 'vn_number("' . $in . '") = ' . json_encode($got));
}
$num = ['type' => 'number', 'label' => 'SL'];
foreach ([1500, 1234567, 12.5, 1.25, -2500] as $n) { // giá trị hiện trên biểu mẫu rồi lưu lại phải y nguyên
    $shown = num((float) $n, fmod((float) $n, 1) ? 2 : 0);
    $ok(Records::parse($num, $shown) === (float) $n, 'round trip ' . $n . ' shown as ' . $shown);
}
$ok(Records::parse(['type' => 'money'], '1.500.000') === 1500000 && Records::parse(['type' => 'money'], '1,5tr') === 1500000, 'money formats');
foreach (['500000.40' => 500000, '1500000.0' => 1500000, '1.250.000,50' => 1250001, '1,250,000.5' => 1250001, '1.250.000' => 1250000, '1,250,000' => 1250000, '1250000' => 1250000, '-15000,5' => -15001, '500' => 500] as $in => $want) {
    $ok(Records::parse(['type' => 'money'], (string) $in) === $want, 'tiền "' . $in . '" = ' . $want);
}
$ok(valid_date('2026-02-28') && !valid_date('2026-02-31') && !valid_date('2026-13-01'), 'valid_date');
$ok(str_starts_with(csv_safe('=HYPERLINK("x")'), "'") && csv_safe('Khách A') === 'Khách A' && csv_safe('-1500') === '-1500', 'csv_safe blocks formulas, keeps text and numbers');
$ok(clean_query(['p' => 'ql', 'tu' => '2026-13-45', 'den' => '2026-12-01', 'tab' => ['x'], 'q' => '']) === ['p' => 'ql', 'den' => '2026-12-01', 'q' => ''], 'clean_query');
$db = Users::pdo();
$who = (string) $db->query('SELECT username FROM users ORDER BY id LIMIT 1')->fetchColumn();
if ($who !== '') {
    $n = Payroll::save('2001-01', [$who => ['allowance' => '1.500.000', 'bonus' => '500000.40', 'deduction' => '200k'], 'khong-co-ai' => ['bonus' => '1'], 0 => 'x']);
    $r = $db->query("SELECT * FROM ka_payroll WHERE ym = '2001-01'")->fetchAll(PDO::FETCH_ASSOC);
    $ok($n === 1 && count($r) === 1 && [(int) $r[0]['allowance'], (int) $r[0]['bonus'], (int) $r[0]['deduction']] === [1500000, 500000, 200000], 'bảng lương: đọc đúng số tiền, bỏ tài khoản không có thật');
    $db->exec("DELETE FROM ka_payroll WHERE ym = '2001-01'");
}
echo $fails ? "FAIL\n" : "ALL OK\n";
exit($fails ? 1 : 0);

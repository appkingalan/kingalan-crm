<?php
// Hoa hồng nhân viên bán: mức chung / riêng, 3 cách tính, cài đặt an toàn.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$keep = Settings::get('sales_comm');
Settings::set('sales_comm', '');
$ok(!Commission::active(), 'inactive by default');
$row = ['user' => 'an', 'rev' => 10000000.0, 'paid' => 4000000.0, 'gp' => 3000000.0, 'cost' => 7000000.0];
Commission::set(['base' => 'doanh_so', 'pct' => '2', 'u' => ['an' => '', 'binh' => '3,5', 'bad user!' => '9']]);
$c = Commission::conf();
$ok(Commission::active() && $c['pct'] === 2.0 && $c['users'] === ['binh' => 3.5], 'saved: blank = default, comma decimal, bad username dropped');
$ok(Commission::of($row) === 200000.0, '2% of revenue');
$ok(Commission::of(['user' => 'binh'] + $row) === 350000.0, 'personal 3.5%');
Commission::set(['base' => 'da_thu', 'pct' => '5']);
$ok(Commission::of($row) === 200000.0, '5% of collected');
Commission::set(['base' => 'lai_gop', 'pct' => '10']);
$ok(Commission::of($row) === 300000.0, '10% of gross profit');
$ok(Commission::of(['cost' => 0.0] + $row) === null, 'gross profit unknown without cost');
Commission::set(['base' => 'xyz', 'pct' => '500']);
$ok(Commission::conf()['base'] === 'doanh_so' && Commission::conf()['pct'] === 100.0, 'clamped + bad base -> doanh_so');
Settings::set('sales_comm', (string) $keep);
echo $fails ? "COMMISSION FAIL\n" : "COMMISSION OK\n";
exit($fails ? 1 : 0);

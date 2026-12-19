<?php
// Chính sách giá theo loại khách: mặc định khách lẻ giá lẻ, đại lý giá sỉ; cài % chiết khấu; làm tròn trăm đồng.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$old = Settings::get('price_tiers');
Settings::set('price_tiers', null);
$c = PriceTier::conf();
$ok($c['Khách lẻ']['base'] === 'le' && $c['Đại lý']['base'] === 'si' && $c['Đại lý']['pct'] == 0, 'defaults: retail for Khách lẻ, wholesale for Đại lý');
$ok(PriceTier::price(100000, 70000, $c['Khách lẻ']) == 100000 && PriceTier::price(100000, 70000, $c['Đại lý']) == 70000, 'base price by kind');
$ok(PriceTier::price(100000, 0, $c['Đại lý']) == 100000, 'no wholesale => retail');
$kinds = PriceTier::kinds();
$in = ['base' => [], 'pct' => []];
foreach ($kinds as $i => $k) {
    $in['base'][$i] = $k === 'Khách lẻ' ? 'le' : 'si';
    $in['pct'][$i] = $k === 'Nhà phân phối' ? '5,5' : '';
}
$c = PriceTier::set($in);
$ok($c['Nhà phân phối']['pct'] == 5.5 && PriceTier::price(100000, 70333, $c['Nhà phân phối']) == 66500, 'NPP 5.5% off wholesale, rounded to 100đ');
$ok(PriceTier::label($c['Nhà phân phối']) === 'Giá sỉ − 5,5%' && PriceTier::label($c['Khách lẻ']) === 'Giá lẻ', 'labels');
[$cid, $e] = Records::save('customers', ['name' => 'PT Nhà phân phối', 'kind' => 'Nhà phân phối', 'phone' => '0911' . random_int(100000, 999999)]);
$t = PriceTier::forCustomer((int) $cid);
$ok($t['kind'] === 'Nhà phân phối' && $t['pct'] == 5.5, 'tier for customer');
Records::pdo()->prepare('DELETE FROM ka_customers WHERE id = ?')->execute([$cid]);
Settings::set('price_tiers', $old);
echo $fails ? "PRICETIER FAIL\n" : "PRICETIER OK\n";
exit($fails ? 1 : 0);

<?php
// Bảng giá gửi đại lý: giá sỉ (trừ chiết khấu thêm, làm tròn trăm), giá lẻ, theo thương hiệu; KHÔNG bao giờ có giá vốn.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$rows = [['id' => 1, 'sku' => 'PLT-1', 'name' => 'PLT bông', 'brand' => 'Q.P Cosmétique', 'unit' => 'Hộp', 'price' => 45000, 'wholesale_price' => 32000, 'barcode' => '893', 'image' => null, 'cost' => 13000]];
$html = view('records/price-list', ['rows' => $rows, 'co' => OrderPrint::company(), 'brand' => '', 'loai' => 'ca-hai', 'anh' => false, 'brands' => ['Q.P Cosmétique'], 'ck' => 5.0]);
$ok(str_contains($html, '30.400') && str_contains($html, '45.000'), 'wholesale minus 5% rounded, retail shown');
$ok(!str_contains($html, '13.000') && !str_contains($html, 'Giá vốn'), 'cost never shown');
$html = view('records/price-list', ['rows' => $rows, 'co' => OrderPrint::company(), 'brand' => 'Q.P Cosmétique', 'loai' => 'si', 'anh' => false, 'brands' => ['Q.P Cosmétique'], 'ck' => 0.0]);
$ok(str_contains($html, '32.000') && !str_contains($html, 'Giá bán lẻ'), 'wholesale-only mode hides retail');
echo $fails ? "PRICE LIST FAIL\n" : "PRICE LIST OK\n";
exit($fails ? 1 : 0);

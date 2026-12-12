<?php
// Kiểm thử đọc quy cách gói/hộp để tự tính giá vốn (không cần CSDL).
require __DIR__ . '/../app/Settings.php';
require __DIR__ . '/../app/CostRules.php';
$R = CostRules::DEFAULT;
$fails = 0;
$t = static function ($exp, string $name, string $variant, string $sku, bool $multi = false) use ($R, &$fails) {
    $got = CostRules::compute($name, $variant, $sku, $R, $multi);
    $ok = $got === $exp;
    $fails += $ok ? 0 : 1;
    echo ($ok ? 'OK  ' : 'FAIL') . " $name | $variant | $sku => " . var_export($got, true) . "\n";
};
$t(13000, 'Bông Tẩy Trang Quốc Dân Ép Định Hình Q.P Cosmétique', '1 Gói 150 miếng', 'QPCP150', true);
$t(52000, 'Combo 4 Gói | 600 Miếng Bông Tẩy Trang Q.P Cosmétique', '', 'CBCP04');
$t(104000, 'Combo 4 Gói & 8 Gói | 600-1200 Miếng Bông Tẩy Trang – CBCP08', 'Combo 8 Gói', 'CBCP08', true);
$t(null, 'Combo 4 Gói & 8 Gói | 600-1200 Miếng Bông Tẩy Trang – CBCP08', '', 'CBCP08', true);
$t(23000, 'Bông Tẩy Trang Q.P Cosmétique Hộp 220 Miếng', '', 'QPCP220');
$t(65000, 'Combo 5 Gói | 750 Miếng Bông Tẩy Trang – QP_COMBO1HOPx3GOI', '1 Hộp + 3 Gói', 'QP_COMBO1HOPx3GOI', true);
$t(65000, 'Combo 5 Gói | 750 Miếng Bông Tẩy Trang – QP_COMBO3HOP', '', 'QP_COMBO3HOP', true);
$t(65000, 'Combo 5 Gói | 750 Miếng Bông Tẩy Trang – QP_COMBO5GOI', '', 'QP_COMBO5GOI', true);
$t(null, 'Combo Nhanh Gọn Nước Tẩy Trang + Bông Tẩy Trang Q.P', '1 chai + 2 gói', 'QPCB1C2G', true);
$t(null, 'Nước Tẩy Trang 3in1 Q.P Cosmétique 300ml', '', 'QPRM');
$t(null, 'Bông Tẩy Trang – 1731184612272276581', '', '1731184612272276581', true);
$t(62000, 'Combo Bông Tẩy Trang – QP_COMBO1HOPx3GOI', '', 'QP_COMBO1HOPx3GOI', true);
$t(52000, '[Đặc Biệt] Combo 4 Gói | 600 Miếng Bông Tẩy Trang Q.P – CBCP03H', 'Combo 3 Hộp', 'CBCP03H', true);
$t(23000, 'Bông Tẩy Trang QP Hộp 220 Miếng – QPBTT-HOP', '', 'QPBTT-HOP', true);
$t(null, 'Bông Tẩy Trang QP Hộp 220 Miếng – QPBTT-150TRON', '', 'QPBTT-150TRON', true);
echo "FAILS: $fails\n";
exit($fails ? 1 : 0);

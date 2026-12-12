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
$t(49000, 'Combo Nhanh Gọn Nước Tẩy Trang + Bông Tẩy Trang Q.P', '1 chai + 2 gói', 'QPCB1C2G', true);
$t(23000, 'Nước Tẩy Trang 3in1 Q.P Cosmétique 300ml', '', 'QPRM');
$t(null, 'Bông Tẩy Trang – 1731184612272276581', '', '1731184612272276581', true);
$t(62000, 'Combo Bông Tẩy Trang – QP_COMBO1HOPx3GOI', '', 'QP_COMBO1HOPx3GOI', true);
$t(52000, '[Đặc Biệt] Combo 4 Gói | 600 Miếng Bông Tẩy Trang Q.P – CBCP03H', 'Combo 3 Hộp', 'CBCP03H', true);
$t(23000, 'Bông Tẩy Trang QP Hộp 220 Miếng – QPBTT-HOP', '', 'QPBTT-HOP', true);
$t(null, 'Bông Tẩy Trang QP Hộp 220 Miếng – QPBTT-150TRON', '', 'QPBTT-150TRON', true);
// Loại khác theo đơn giá CEO (12/12): nước tẩy trang 23k/chai, hộp 2in1 23k, giấy thấm dầu hộp 16k / tép 9k, bông dưỡng 23k, kem body 50k
$t(23000, 'HỘP 510 MIẾNG 2IN1 Gồm 110 Miếng Bông Tẩy Trang Kèm 400 Miếng Bông Đắp Toner Q.P Cosmétique – QPCP2IN1', '', 'QPCP2IN1', true);
$t(69000, 'HỘP 510 MIẾNG 2IN1 Gồm 110 Miếng Bông Tẩy Trang Kèm 400 Miếng Bông Đắp Toner – CB2IN103', 'Combo 3 Hộp', 'CB2IN103', true);
$t(16000, 'Giấy Thấm Dầu Q.P Cosmétique 150 Tờ – QPHGTD', 'Hộp 150 tờ', 'QPHGTD', true);
$t(27000, 'Giấy Thấm Dầu Q.P Cosmétique 150 Tờ – QPGTD', '3 tép', 'QPGTD', true);
$t(null, 'Giấy Thấm Dầu Q.P Cosmétique 150 Tờ – QPBP02', '', 'QPBP02', true);
$t(23000, 'Hộp 1000 Miếng Bông Dưỡng Da Siêu Mỏng Kéo Giãn Nhẹ Đắp Toner Lotion Mask Q.P Cosmétique – QPLM1000', '', 'QPLM1000', true);
$t(50000, 'Kem Body Q.P Cosmétique 180g Dưỡng Trắng Nâng Tông Tức Thì', '', 'QPBC');
$t(65000, 'Combo Chăm Da Q.P | Nước Tẩy Trang + 2 Gói Bông Tẩy Trang + Hộp Giấy Thấm Dầu', '', 'X1', false);
$t(null, 'Combo Bông Tẩy Trang + Nước Tẩy Trang + Hộp Giấy Thấm Dầu Q.P Cosmétique | Làm Sạch Dịu Nhẹ – CBCP12', '', 'CBCP12', true);
$t(null, 'Sữa rửa mặt 100ml', '', 'SRM-100');
$t(46000, '[Đặc Biệt] Nước Tẩy Trang 3in1 Q.P Cosmétique 300ml – QPRM02', 'Combo 2 Nước Tẩy Trang', 'QPRM02', true);
$t(49000, 'Combo Nhanh Gọn Nước Tẩy Trang + Bông Tẩy Trang Q.P Cosmétique | Làm Sạch – QPCB1C2G', 'ComBo 1 NTT+2 Gói BTT', 'QPCB1C2G', true);
$t(32000, 'Giấy Thấm Dầu Q.P Cosmétique 150 Tờ – QPBP02', 'Combo 2 Hộp GTD', 'QPBP02', true);
$t(9000, 'Giấy Thấm Dầu Q.P Cosmétique 150 Tờ – QPGTD', 'Tép Giấy Thấm Dầu', 'QPGTD', true);
$t(69000, 'Hộp 1000 Miếng Bông Dưỡng Da Siêu Mỏng – CBLM03', 'Combo 3 hộp', 'CBLM03', true);
$t(23000, 'Nước Tẩy Trang 3in1 Q.P Cosmétique 300ml', 'Mặc định', 'QPRM');
echo "FAILS: $fails\n";
exit($fails ? 1 : 0);

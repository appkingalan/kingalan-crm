<?php
// Đánh giá NCC: đúng hẹn theo ngày phiếu nhập vs ngày hẹn, đơn trễ chưa nhận, số ngày giao TB, tỷ lệ trả lại, xếp loại.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::rows('purchase_orders', ['limit' => 1]);
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_stock_moves WHERE ref_doc IN (SELECT code FROM ka_purchase_orders WHERE note = 'SST')");
    $pdo->exec("DELETE FROM ka_purchase_orders WHERE note = 'SST'");
    $pdo->exec("DELETE FROM ka_suppliers WHERE name = 'SST NCC'");
};
$clean();
$ok(SupplierScore::grade(null, null) === 'Chưa đủ dữ liệu' && SupplierScore::grade(95, 1.0) === 'Tốt' && SupplierScore::grade(80, null) === 'Khá' && SupplierScore::grade(95, 6.0) === 'Cần chú ý' && SupplierScore::grade(60, 0.0) === 'Cần chú ý', 'grades');
$pdo->exec("INSERT INTO ka_suppliers (name) VALUES ('SST NCC')");
$sid = (int) $pdo->lastInsertId();
$d = static fn (int $n) => date('Y-m-d', strtotime("$n day"));
$ins = $pdo->prepare("INSERT INTO ka_purchase_orders (code, supplier_id, order_date, expected_date, status, total, note) VALUES (?, ?, ?, ?, ?, ?, 'SST')");
$mv = $pdo->prepare("INSERT INTO ka_stock_moves (code, move_date, kind, product_id, qty, ref_doc) VALUES (?, ?, ?, 1, ?, ?)");
// A: đặt -20, hẹn -15, nhận -16 (đúng hẹn, 4 ngày), 100 cái, trả 3
$ins->execute(['SSTA', $sid, $d(-20), $d(-15), 'Đã nhận', 1000000]); $mv->execute(['PN-SSTA', $d(-16), 'Nhập', 100, 'SSTA']); $mv->execute(['TN-SSTA', $d(-10), 'Xuất', -3, 'SSTA']);
// B: đặt -12, hẹn -10, nhận -4 (trễ, 8 ngày)
$ins->execute(['SSTB', $sid, $d(-12), $d(-10), 'Đã nhận', 2000000]); $mv->execute(['PN-SSTB', $d(-4), 'Nhập', 100, 'SSTB']);
// C: đang đặt, hẹn -1 (đang trễ); D: huỷ (bỏ qua); E: đặt cũ hơn 1 năm (bỏ qua)
$ins->execute(['SSTC', $sid, $d(-5), $d(-1), 'Đã đặt', 500000]);
$ins->execute(['SSTD', $sid, $d(-5), $d(-1), 'Đã huỷ', 9000000]);
$ins->execute(['SSTE', $sid, $d(-400), $d(-390), 'Đã nhận', 9000000]);
$s = SupplierScore::of($sid);
$ok($s !== null && $s['orders'] === 3 && $s['spend'] == 3500000, 'orders + spend skip cancelled / old: ' . json_encode($s));
$ok($s['ontime'] === 1 && $s['timed'] === 3 && $s['pct'] === 33 && $s['late_open'] === 1, 'on-time 1/3 incl. open late');
$ok($s['lead'] === 6.0 && $s['ret_pct'] === 1.5, 'avg lead 6 days, returns 3/200 = 1.5%');
$ok($s['grade'] === 'Cần chú ý' && str_contains(SupplierScore::line($s), 'đúng hẹn 1/3 (33%)') && str_contains(SupplierScore::line($s), '1 đơn đang trễ'), 'grade + line: ' . SupplierScore::line($s));
$ok(isset(SupplierScore::all()[$sid]), 'listed in all()');
$ans = (string) AiOffline::answer('nhà cung cấp nào hay giao trễ');
$ok(str_contains($ans, 'Đánh giá nhà cung cấp 12 tháng') && str_contains($ans, 'SST NCC [Cần chú ý]'), 'AI supplier intent: ' . mb_substr($ans, 0, 160));
$ok(!str_contains((string) AiOffline::answer('ncc nào bán bông rẻ nhất'), 'Đánh giá nhà cung cấp'), 'price question still goes to stock intent');
$clean();
echo $fails ? "SUPPLIER SCORE FAIL\n" : "SUPPLIER SCORE OK\n";
exit($fails ? 1 : 0);

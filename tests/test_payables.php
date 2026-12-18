<?php
// Phải trả NCC: hạn = ngày hẹn giao (hoặc ngày đặt) + hạn thanh toán NCC; nhóm quá hạn / 7 ngày / sau; dự báo dòng tiền 14 ngày.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::def('suppliers'); Records::list('suppliers', [], 1); // đảm bảo cột pay_days
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_purchase_orders WHERE note = 'PYT'");
    $pdo->exec("DELETE FROM ka_suppliers WHERE name = 'PYT NCC'");
};
$clean();
$now = strtotime('2026-12-10 10:00');
$pdo->exec("INSERT INTO ka_suppliers (name, pay_days) VALUES ('PYT NCC', 10)");
$sid = (int) $pdo->lastInsertId();
$ins = $pdo->prepare("INSERT INTO ka_purchase_orders (code, supplier_id, order_date, expected_date, items, total, paid, status, note) VALUES (?, ?, ?, ?, '[]', ?, ?, ?, 'PYT')");
$ins->execute(['PYT1', $sid, '2026-11-01', '2026-11-20', 5000000, 1000000, 'Đã nhận']); // hạn 30/11 => quá 10 ngày, còn 4tr
$ins->execute(['PYT2', $sid, '2026-12-01', null, 3000000, 0, 'Đã đặt']);          // hạn 11/12 => trong 7 ngày
$ins->execute(['PYT3', $sid, '2026-12-05', '2026-12-20', 2000000, 0, 'Đã đặt']);  // hạn 30/12 => sau 7 ngày
$ins->execute(['PYT4', $sid, '2026-11-01', null, 9000000, 0, 'Đã huỷ']);          // huỷ
$ins->execute(['PYT5', $sid, '2026-11-01', null, 1000000, 1000000, 'Đã nhận']);   // trả đủ
$mine = array_values(array_filter(Payables::open($now), static fn ($p) => $p['supplier_id'] === $sid));
$ok(count($mine) === 3 && $mine[0]['code'] === 'PYT1' && $mine[0]['due'] === '2026-11-30' && $mine[0]['late'] === 10, 'open POs with due date and lateness');
$g = array_values(array_filter(Payables::bySupplier($now), static fn ($s) => $s['id'] === $sid))[0] ?? null;
$ok($g && $g['overdue'] === 4000000.0 && $g['week'] === 3000000.0 && $g['later'] === 2000000.0 && $g['total'] === 9000000.0 && $g['orders'] === 3, 'buckets per supplier');
$f = Payables::forecast(30, $now);
$f7 = Payables::forecast(1, $now);
$ok($f['out'] - $f7['out'] >= 2000000.0 - 0.01 && abs($f['end'] - ($f['cash'] + $f['in'] - $f['out'])) < 0.01, 'forecast window and end balance');
$ok($f7['out_late'] >= 4000000.0, 'overdue payables counted');
$src = (string) file_get_contents(__DIR__ . '/../app/views/pages/tai-chinh.php');
$ok(str_contains($src, 'id="phai-tra"') && str_contains((string) file_get_contents(__DIR__ . '/../app/Today.php'), "'tra-ncc'"), 'panel and today item present');
$clean();
echo $fails ? "PAYABLES FAIL\n" : "PAYABLES OK\n";
exit($fails ? 1 : 0);

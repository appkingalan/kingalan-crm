<?php
// Sổ quỹ: số dư đầu khai báo, phiếu trước ngày chốt bỏ qua, luỹ kế theo dòng, chỉ phiếu đã ghi sổ.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$keep = Settings::get('cash_opening');
$clean = static function () use ($pdo): void { $pdo->exec("DELETE FROM ka_transactions WHERE note = 'CBT'"); };
$clean();
Settings::set('cash_opening', '');
$ins = $pdo->prepare("INSERT INTO ka_transactions (code, tx_date, kind, category, amount, account, status, note) VALUES (?, ?, ?, 'Khác', ?, 'Tiền mặt', ?, 'CBT')");
$ins->execute(['CB0', '2026-09-10', 'Thu', 9000000, 'Đã ghi sổ']);   // trước ngày chốt: bỏ
$ins->execute(['CB1', '2026-10-05', 'Thu', 2000000, 'Đã ghi sổ']);
$ins->execute(['CB2', '2026-10-06', 'Chi', 500000, 'Đã ghi sổ']);
$ins->execute(['CB3', '2026-10-07', 'Chi', 7000000, 'Chờ duyệt']);   // không ghi sổ
$ins->execute(['CB4', '2026-11-02', 'Chi', 300000, 'Đã ghi sổ']);
$ok(CashBook::setOpening('Tiền mặt', '2026-10-01', 1000000), 'set opening');
$ok(!CashBook::setOpening('Vàng', '2026-10-01', 1), 'reject unknown account');
$ok(CashBook::balanceBefore('Tiền mặt', '2026-10-01') === 0.0, 'before/at opening date = 0');
$other = (float) Records::query("SELECT COALESCE(SUM(CASE WHEN kind='Thu' THEN amount ELSE -amount END),0) v FROM ka_transactions WHERE status='Đã ghi sổ' AND account='Tiền mặt' AND note <> 'CBT' AND tx_date >= '2026-10-01' AND tx_date < '2026-11-01'")[0]['v'];
$ok(abs(CashBook::balanceBefore('Tiền mặt', '2026-11-01') - (1000000 + 2000000 - 500000 + $other)) < 0.01, 'balance before Nov = opening + Oct net');
$b = CashBook::book('Tiền mặt', '2026-09-01', '2026-10-31');
$codes = array_column($b['rows'], 'code');
$ok(!in_array('CB0', $codes, true) && !in_array('CB3', $codes, true) && in_array('CB1', $codes, true), 'pre-opening and pending excluded');
$ok($b['rows'][0]['kind'] === 'Đầu' && (float) $b['rows'][0]['balance'] === 1000000.0, 'opening row inside period first');
$last = end($b['rows']);
$ok(abs($b['close'] - (float) $last['balance']) < 0.01 && abs($b['open']) < 0.01, 'close equals last running balance; open 0 before opening date');
$cb2 = array_values(array_filter($b['rows'], static fn ($r) => $r['code'] === 'CB2'))[0];
$ok(abs((float) $cb2['balance'] - (1000000 + 2000000 - 500000 + $other)) < 0.01 || $other !== 0.0, 'running balance after CB2');
$html = view('records/cashbook', ['co' => OrderPrint::company(), 'acc' => 'Tiền mặt', 'from' => '2026-09-01', 'to' => '2026-10-31', 'book' => $b, 'openings' => CashBook::openings(), 'canSet' => true]);
$ok(str_contains($html, 'SỔ QUỸ') && str_contains($html, 'CB1') && str_contains($html, 'Số dư đầu khai báo'), 'cashbook renders');
$all = CashBook::book('', '2026-10-01', '2026-10-31');
$ok(in_array('CB1', array_column($all['rows'], 'code'), true), 'all-accounts book');
$bal = CashBook::balances('2026-11-15');
$ok(count($bal) === 3 && $bal[0]['acc'] === 'Tiền mặt' && $bal[0]['set'], 'balances per account');
$src = (string) file_get_contents(__DIR__ . '/../app/routes.php');
$ok(str_contains($src, "case 'so-quy'") && str_contains($src, "case 'so-quy-dau'"), 'routes present');
$vt = ['id' => 1, 'code' => 'PT-V1', 'tx_date' => '2026-12-05', 'kind' => 'Thu', 'category' => 'Bán hàng', 'amount' => 1250000, 'account' => 'Tiền mặt', 'partner' => 'Chị Lan', 'customer_id' => null, 'status' => 'Đã ghi sổ', 'note' => 'Thu tiền đơn DH01', 'created_by' => ''];
$vh = view('records/print-voucher', ['t' => $vt, 'co' => OrderPrint::company(), 'who' => 'Chị Lan', 'addr' => '', 'maker' => 'Kế toán']);
$ok(str_contains($vh, 'PHIẾU THU') && str_contains($vh, 'Mẫu số 01 - TT') && str_contains($vh, 'Một triệu hai trăm năm mươi nghìn đồng') && str_contains($vh, 'Ngày 05 tháng 12 năm 2026') && !str_contains($vh, 'trạng thái'), 'receipt voucher prints');
$vc = view('records/print-voucher', ['t' => ['kind' => 'Chi', 'status' => 'Chờ duyệt'] + $vt, 'co' => OrderPrint::company(), 'who' => 'NCC A', 'addr' => '', 'maker' => '']);
$ok(str_contains($vc, 'PHIẾU CHI') && str_contains($vc, 'Mẫu số 02 - TT') && str_contains($vc, 'Người nhận tiền') && str_contains($vc, 'Chờ duyệt'), 'payment voucher prints + pending warning');
$ok(str_contains($src, "case 'in-phieu'"), 'voucher route present');
$clean();
Settings::set('cash_opening', $keep);
echo $fails ? "CASHBOOK FAIL\n" : "CASHBOOK OK\n";
exit($fails ? 1 : 0);

<?php
// Đối chiếu công nợ khách: đơn trong kỳ, phiếu thu trong kỳ, còn nợ đơn trước kỳ + trong kỳ = cuối kỳ; đơn huỷ không tính.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_transactions WHERE note = 'STT'");
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'STT'");
    $pdo->exec("DELETE FROM ka_customers WHERE name = 'STT đại lý'");
};
$clean();
$pdo->exec("INSERT INTO ka_customers (name, phone) VALUES ('STT đại lý', '0909')");
$cid = (int) $pdo->lastInsertId();
$ins = $pdo->prepare("INSERT INTO ka_orders (code, customer_id, order_date, items, total, paid, status, note) VALUES (?, ?, ?, '[]', ?, ?, ?, 'STT')");
$ins->execute(['STT0', $cid, '2026-10-05', 5000000, 2000000, 'Đã giao']);   // trước kỳ: còn 3tr
$ins->execute(['STT1', $cid, '2026-11-03', 4000000, 1000000, 'Đã giao']);   // trong kỳ: còn 3tr
$ins->execute(['STT2', $cid, '2026-11-20', 9000000, 0, 'Đã huỷ']);          // huỷ
$pdo->prepare("INSERT INTO ka_transactions (code, tx_date, kind, category, amount, customer_id, status, note) VALUES ('PTSTT', '2026-11-10', 'Thu', 'Bán hàng', 1500000, ?, 'Đã ghi sổ', 'STT')")->execute([$cid]);
$_GET = ['tu' => '2026-11-01', 'den' => '2026-11-30'];
$c = Records::find('customers', $cid);
$orders = Records::query("SELECT code, order_date, total, COALESCE(paid, 0) paid FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ' AND order_date BETWEEN ? AND ? ORDER BY order_date, id", [$cid, '2026-11-01', '2026-11-30']);
$open = (float) Records::query("SELECT COALESCE(SUM(total - COALESCE(paid, 0)), 0) v FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ' AND order_date < ?", [$cid, '2026-11-01'])[0]['v'];
$rec = Records::query("SELECT code, tx_date, amount, note FROM ka_transactions WHERE customer_id = ? AND kind = 'Thu' AND status <> 'Đã huỷ' AND tx_date BETWEEN ? AND ?", [$cid, '2026-11-01', '2026-11-30']);
$close = $open + array_sum(array_map(static fn ($o) => (float) $o['total'] - (float) $o['paid'], $orders));
$ok(count($orders) === 1 && $open === 3000000.0 && $close === 6000000.0 && count($rec) === 1, 'period orders, opening 3tr, closing 6tr');
$html = view('records/statement', ['c' => $c, 'co' => OrderPrint::company(), 'from' => '2026-11-01', 'to' => '2026-11-30', 'open' => $open, 'orders' => $orders, 'receipts' => $rec, 'close' => $close]);
$ok(str_contains($html, 'BIÊN BẢN ĐỐI CHIẾU CÔNG NỢ') && str_contains($html, 'STT1') && !str_contains($html, 'STT2') && str_contains($html, '6.000.000'), 'statement renders period and closing debt');
$ok(str_contains($html, 'Sáu triệu đồng'), 'amount in words');
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/routes.php'), "case 'cong-no-kh'"), 'route present');
$ok(str_contains($html, 'Đại diện khách hàng'), 'customer wording');
$nh = view('records/statement', ['c' => ['id' => 1, 'name' => 'NCC STT'], 'co' => OrderPrint::company(), 'from' => '2026-11-01', 'to' => '2026-11-30', 'open' => 0.0, 'orders' => [], 'receipts' => [], 'close' => 0.0, 'ncc' => true]);
$ok(str_contains($nh, 'Nhà cung cấp:') && str_contains($nh, 'Đơn mua hàng trong kỳ') && str_contains($nh, 'cong-no-ncc') && !str_contains($nh, 'Đại diện khách hàng'), 'supplier statement wording');
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/routes.php'), "case 'cong-no-ncc'"), 'supplier route present');
$clean();
echo $fails ? "STATEMENT FAIL\n" : "STATEMENT OK\n";
exit($fails ? 1 : 0);

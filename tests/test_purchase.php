<?php
// Đơn mua hàng NCC: tổng tiền, "Đã nhận" => phiếu nhập kho (1 lần, đơn giá mua, NCC), huỷ => gỡ; trả NCC => phiếu chi; hàng đang về trừ khỏi đề xuất nhập; trễ hẹn => Việc hôm nay.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::rows('purchase_orders', ['limit' => 1]);
Records::rows('suppliers', ['limit' => 1]);
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_stock_moves WHERE note = 'Tự động từ đơn mua hàng' AND ref_doc IN (SELECT code FROM ka_purchase_orders WHERE note = 'POT')");
    $pdo->exec("DELETE FROM ka_transactions WHERE note LIKE 'Trả tiền đơn mua %' AND partner = 'POT NCC'");
    $pdo->exec("DELETE FROM ka_purchase_orders WHERE note = 'POT'");
    $pdo->exec("DELETE FROM ka_suppliers WHERE name = 'POT NCC'");
    $pdo->exec("DELETE FROM ka_products WHERE sku = 'POT-SKU'");
};
$clean();
$pdo->exec("INSERT INTO ka_suppliers (name) VALUES ('POT NCC')");
$sid = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO ka_products (sku, name, min_stock, status, cost) VALUES ('POT-SKU', 'POT bông', 50, 'Đang bán', 13000)");
$pid = (int) $pdo->lastInsertId();
$in = ['supplier_id' => (string) $sid, 'order_date' => date('Y-m-d', strtotime('-10 day')), 'expected_date' => date('Y-m-d', strtotime('-2 day')),
    'items' => ['product_id' => [$pid], 'qty' => ['40'], 'price' => ['13000']], 'shipping' => '20000', 'status' => 'Đã đặt', 'note' => 'POT'];
[$id, $err] = Records::save('purchase_orders', $in);
$ok($err === null && $id > 0, 'create PO: ' . var_export($err, true));
$po = Records::find('purchase_orders', $id);
$ok((float) $po['total'] === 540000.0 && str_starts_with((string) $po['code'], 'MH'), 'total = 40×13k + ship, code MH: ' . $po['code']);
$ok((Live::incoming()[$pid] ?? 0) === 40.0, 'incoming counts ordered qty');
$ro = array_values(array_filter(Live::reorder(), static fn ($r) => $r['id'] === $pid));
$ok(count($ro) === 1 && $ro[0]['qty'] === 60 && $ro[0]['incoming'] === 40.0, 'reorder subtracts incoming (100 - 40 = 60)');
$ok(in_array('mua-tre', array_column(Today::items(), 'key'), true), 'late PO shows in Today');
$ok(Records::save('purchase_orders', ['expected_date' => date('Y-m-d', strtotime('-20 day'))] + $in)[1] !== null, 'expected before order date refused');
[, $err] = Records::save('purchase_orders', ['status' => 'Đã nhận', 'paid' => '200000'] + $in, $id);
$ok($err === null, 'mark received + pay');
$mv = Records::query("SELECT qty, unit_cost, supplier_id, kind FROM ka_stock_moves WHERE ref_doc = ?", [$po['code']]);
$ok(count($mv) === 1 && (float) $mv[0]['qty'] === 40.0 && (float) $mv[0]['unit_cost'] === 13000.0 && (int) $mv[0]['supplier_id'] === $sid && $mv[0]['kind'] === 'Nhập', 'stock-in move created');
$tx = Records::query("SELECT amount, kind, category FROM ka_transactions WHERE partner = 'POT NCC'");
$ok(count($tx) === 1 && (float) $tx[0]['amount'] === 200000.0 && $tx[0]['kind'] === 'Chi' && $tx[0]['category'] === 'Nhập hàng / nguyên liệu', 'payment => expense transaction');
$ok((float) Records::find('suppliers', $sid)['payable'] === 340000.0, 'supplier payable = 540k - 200k');
Records::save('purchase_orders', ['status' => 'Đã nhận', 'paid' => '200000', 'note' => 'POT'] + $in, $id);
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_stock_moves WHERE ref_doc = ?", [$po['code']]) === 1, 'saving again does not duplicate stock-in');
$ok(Records::save('purchase_orders', ['status' => 'Đã nhận', 'paid' => '200000', 'items' => ['product_id' => [$pid], 'qty' => ['50'], 'price' => ['13000']]] + $in, $id)[1] !== null, 'items locked after received');
$html = view('records/print-order', ['o' => Records::find('purchase_orders', $id), 'c' => Records::find('suppliers', $sid), 'co' => OrderPrint::company(), 'mau' => 'hoa-don', 'admin' => false, 'po' => true]);
$ok(str_contains($html, 'ĐƠN ĐẶT HÀNG') && str_contains($html, 'POT NCC') && !str_contains($html, 'CÒN PHẢI THU'), 'purchase order print renders');
Records::save('purchase_orders', ['status' => 'Đã huỷ', 'paid' => '200000'] + $in, $id);
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_stock_moves WHERE ref_doc = ?", [$po['code']]) === 0, 'cancel removes stock-in');
$clean();
echo $fails ? "PURCHASE FAIL\n" : "PURCHASE OK\n";
exit($fails ? 1 : 0);

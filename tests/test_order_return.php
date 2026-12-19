<?php
// Khách trả hàng: đơn giảm, hàng về kho (TH-), hoàn tiền thừa, huỷ/xoá/khôi phục giữ tồn kho đúng.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$pid = (int) Records::scalar('SELECT MIN(id) FROM ka_products');
$cid = (int) Records::scalar('SELECT MIN(id) FROM ka_customers');
if (!$pid || !$cid) {
    echo "SKIP no product/customer\nORDER RETURN OK\n";
    exit(0);
}
$stock = static fn (): float => (float) Records::scalar('SELECT COALESCE(SUM(qty),0) FROM ka_stock_moves WHERE product_id = ?', [$pid]);
$s0 = $stock();
$_SESSION['ka_cost_ok'] = $_SESSION['ka_credit_ok'] = $_SESSION['ka_dup_order_ok'] = true;
[$id, $err] = Records::save('orders', ['customer_id' => (string) $cid, 'order_date' => date('Y-m-d'), 'channel' => 'Bán lẻ', 'status' => 'Đã giao', 'paid' => '1000000', 'note' => 'DEMORET',
    'items' => ['product_id' => [(string) $pid], 'qty' => ['10'], 'price' => ['100000']]]);
if ($err) { // cảnh báo giá vốn / công nợ => lưu lại lần nữa
    [$id, $err] = Records::save('orders', ['customer_id' => (string) $cid, 'order_date' => date('Y-m-d'), 'channel' => 'Bán lẻ', 'status' => 'Đã giao', 'paid' => '1000000', 'note' => 'DEMORET',
        'items' => ['product_id' => [(string) $pid], 'qty' => ['10'], 'price' => ['100000']]]);
}
$ok(!$err && $id, 'demo order saved ' . ($err ?? ''));
$o = Records::find('orders', $id);
$ok((float) $o['total'] === 1000000.0 && $stock() === $s0 - 10, 'delivered: stock -10');
$ok(OrderReturn::apply($id, [0 => '3'], '')[0] !== null, 'reason required');
$ok(OrderReturn::apply($id, [0 => '11'], 'lỗi')[0] !== null, 'cannot return more than ordered');
$ok(str_contains((string) OrderReturn::apply($id, [0 => '10'], 'lỗi')[0], 'Đã huỷ'), 'full return => suggest cancel');
[$e, $val, $ref] = OrderReturn::apply($id, [0 => '3'], 'Hàng lỗi', true, 'Tiền mặt');
$o = Records::find('orders', $id);
$ok($e === null && $val == 300000 && $ref == 300000, 'return 3 -> value 300k, refund 300k ' . ($e ?? ''));
$ok((float) $o['total'] === 700000.0 && (float) $o['paid'] === 700000.0 && (float) $o['returned'] === 300000.0, 'order reduced, paid = new total');
$ok($stock() === $s0 - 7, 'stock back +3');
$ok((float) Records::scalar("SELECT amount FROM ka_transactions WHERE kind = 'Chi' AND note = ?", ['Hoàn tiền khách trả hàng đơn ' . $o['code']]) === 300000.0, 'refund payment voucher');
$ok(count(OrderReturn::history((string) $o['code'])) === 1, 'history row');
$rp = array_values(array_filter(Returns::byProduct(), static fn ($r) => $r['id'] === $pid))[0] ?? null;
$ok($rp && $rp['back'] >= 3 && $rp['value'] >= 300000, 'Returns::byProduct lists product');
$ok(Returns::product($pid)['back'] >= 3, 'Returns::product');
Records::delete('orders', $id);
$ok($stock() === $s0, 'delete removes issue + return moves');
$tid = (int) Records::scalar("SELECT id FROM ka_trash WHERE entity = 'orders' AND record_id = ? ORDER BY id DESC LIMIT 1", [$id]);
$r = Records::restore($tid);
$nid = is_array($r) ? (int) $r[1] : 0;
$ok($nid > 0 && $stock() === $s0 - 7, 'restore rebuilds issue with reduced qty');
$ok(Records::setField('orders', $nid, 'status', 'Đã huỷ', 'test') === null && $stock() === $s0, 'cancel returns all to stock');
$pdo->prepare('DELETE FROM ka_transactions WHERE note LIKE ?')->execute(['%' . $o['code'] . '%']);
$pdo->prepare('DELETE FROM ka_stock_moves WHERE ref_doc = ?')->execute([$o['code']]);
$pdo->prepare('DELETE FROM ka_orders WHERE id = ?')->execute([$nid]);
$pdo->prepare("DELETE FROM ka_trash WHERE entity = 'orders' AND record_id IN (?, ?)")->execute([$id, $nid]);
// Trả hàng NCC
$pdo->exec("INSERT INTO ka_suppliers (name) VALUES ('DEMORET NCC')");
$sid = (int) $pdo->lastInsertId();
$s1 = $stock();
[$po, $err] = Records::save('purchase_orders', ['supplier_id' => (string) $sid, 'order_date' => date('Y-m-d'), 'status' => 'Đã nhận', 'paid' => '500000', 'note' => 'DEMORET',
    'items' => ['product_id' => [(string) $pid], 'qty' => ['5'], 'price' => ['100000']]]);
$ok(!$err && $stock() === $s1 + 5, 'PO received +5 ' . ($err ?? ''));
$pc = (string) Records::find('purchase_orders', $po)['code'];
[$e, $val, $ref] = OrderReturn::toSupplier($po, [0 => '2'], 'Hàng lỗi', true, 'Tiền mặt');
$p2 = Records::find('purchase_orders', $po);
$ok($e === null && $val == 200000 && $ref == 200000 && (float) $p2['total'] === 300000.0 && (float) $p2['paid'] === 300000.0, 'supplier return 2, refund 200k ' . ($e ?? ''));
$ok($stock() === $s1 + 3 && count(OrderReturn::poHistory($pc)) === 1, 'stock -2 + history');
$rs = array_values(array_filter(Returns::bySupplier(), static fn ($r) => $r['id'] === $sid))[0] ?? null;
$ok($rs && $rs['back'] == 2 && $rs['sold'] == 5 && $rs['pct'] == 40.0, 'Returns::bySupplier 2/5 = 40%');
$ok(OrderReturn::toSupplier($po, [0 => '1'], '')[0] !== null, 'supplier reason required');
Records::setField('purchase_orders', $po, 'status', 'Đã huỷ', 'test');
$ok($stock() === $s1, 'cancel PO removes receipt + return');
$pdo->prepare('DELETE FROM ka_transactions WHERE note LIKE ?')->execute(['%' . $pc . '%']);
$pdo->prepare('DELETE FROM ka_stock_moves WHERE ref_doc = ?')->execute([$pc]);
$pdo->prepare('DELETE FROM ka_purchase_orders WHERE id = ?')->execute([$po]);
$pdo->prepare('DELETE FROM ka_suppliers WHERE id = ?')->execute([$sid]);
echo $fails ? "ORDER RETURN FAIL\n" : "ORDER RETURN OK\n";
exit($fails ? 1 : 0);

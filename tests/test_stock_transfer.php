<?php
// Chuyển kho: phiếu xuất kho đi + phiếu nhập kho nhận cùng chứng từ CK-, không chuyển quá tồn, tồn từng kho đúng.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::list('stock_moves', [], 1);
$clean = static function () use ($pdo): void {
    $ids = array_column(Records::query("SELECT id FROM ka_products WHERE sku = 'CKT-1'"), 'id');
    foreach ($ids as $i) { $pdo->prepare('DELETE FROM ka_stock_moves WHERE product_id = ?')->execute([(int) $i]); }
    $pdo->exec("DELETE FROM ka_products WHERE sku = 'CKT-1'");
    $pdo->exec("DELETE FROM ka_warehouses WHERE name IN ('CKT kho A', 'CKT kho B')");
};
$clean();
$pdo->exec("INSERT INTO ka_warehouses (name) VALUES ('CKT kho A')"); $a = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO ka_warehouses (name) VALUES ('CKT kho B')"); $b = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO ka_products (sku, name, cost, status) VALUES ('CKT-1', 'CKT bông', 20000, 'Đang bán')"); $p = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO ka_stock_moves (code, move_date, kind, product_id, warehouse_id, qty) VALUES ('PN-CKT', CURDATE(), 'Nhập', ?, ?, 10)")->execute([$p, $a]);
$st = static fn (int $w) => (float) Records::scalar('SELECT COALESCE(SUM(qty),0) FROM ka_stock_moves WHERE product_id = ? AND warehouse_id = ?', [$p, $w]);
$ok(StockTransfer::apply($a, $a, [$p => '1'])['errors'] !== [], 'same warehouse refused');
$r = StockTransfer::apply($a, $b, [$p => '12']);
$ok($r['lines'] === 0 && str_contains(implode(' ', $r['errors']), 'chỉ còn 10') && $st($a) === 10.0, 'cannot move more than stock');
$r = StockTransfer::apply($a, $b, [$p => '4', 999999 => '1'], 'xe 1');
$ok($r['lines'] === 1 && $r['qty'] === 4.0 && $r['errors'] === [], 'moved 4: ' . json_encode($r, JSON_UNESCAPED_UNICODE));
$ok($st($a) === 6.0 && $st($b) === 4.0, 'stock per warehouse after transfer: A=' . $st($a) . ' B=' . $st($b));
$mv = Records::query('SELECT kind, qty, ref_doc FROM ka_stock_moves WHERE product_id = ? AND ref_doc = ? ORDER BY qty', [$p, $r['ref']]);
$ok(count($mv) === 2 && $mv[0]['kind'] === 'Xuất' && $mv[1]['kind'] === 'Nhập' && str_starts_with($r['ref'], 'CK-'), 'paired moves with CK ref');
$h = array_values(array_filter(StockTransfer::history(), static fn ($x) => $x['ref_doc'] === $r['ref']));
$ok($h && $h[0]['src'] === 'CKT kho A' && $h[0]['dst'] === 'CKT kho B' && (float) $h[0]['q'] === 4.0, 'history row');
$ok(count(StockTransfer::stock($b)) >= 1, 'destination now lists the SKU');
$clean();
echo $fails ? "TRANSFER FAIL\n" : "TRANSFER OK\n";
exit($fails ? 1 : 0);

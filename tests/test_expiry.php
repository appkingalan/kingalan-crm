<?php
// Hạn sử dụng theo lô: tồn hiện tại = các lô nhập gần nhất (FIFO); lô cũ đã bán hết không báo; hết hạn / ≤30 / ≤90 ngày.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::list('stock_moves', [], 1);
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_stock_moves WHERE note = 'EXT'");
    $pdo->exec("DELETE FROM ka_products WHERE sku = 'EXT-SKU'");
};
$clean();
$now = strtotime('2026-12-19 10:00');
$pdo->exec("INSERT INTO ka_products (sku, name, cost, status) VALUES ('EXT-SKU', 'Serum test hạn', 50000, 'Đang bán')");
$pid = (int) $pdo->lastInsertId();
$ins = $pdo->prepare("INSERT INTO ka_stock_moves (code, move_date, kind, product_id, qty, lot, expiry, note) VALUES (?, ?, ?, ?, ?, ?, ?, 'EXT')");
$ins->execute(['EX1', '2026-01-10', 'Nhập', $pid, 100, 'L1', '2026-12-01']);   // lô cũ đã hết hạn
$ins->execute(['EX2', '2026-06-10', 'Nhập', $pid, 50, 'L2', '2027-01-10']);    // còn 22 ngày
$ins->execute(['EX3', '2026-11-10', 'Nhập', $pid, 30, 'L3', '2028-01-01']);    // xa
$ins->execute(['EX4', '2026-12-01', 'Xuất', $pid, -120, null, null]);          // tồn còn 60 = 30 (L3) + 30 (L2)
$mine = array_values(array_filter(Expiry::lots(90, $now), static fn ($l) => $l['product_id'] === $pid));
$ok(count($mine) === 1 && $mine[0]['lot'] === 'L2' && $mine[0]['qty'] === 30.0 && $mine[0]['days'] === 22 && $mine[0]['value'] === 1500000.0, 'FIFO: only L2 partly left, 22 days: ' . json_encode($mine));
$ins->execute(['EX5', '2026-12-02', 'Điều chỉnh', $pid, 60, null, null]);       // tồn 120 => 30 L3 + 50 L2 + 40 L1(hết hạn)
$mine = array_values(array_filter(Expiry::lots(90, $now), static fn ($l) => $l['product_id'] === $pid));
$ok(count($mine) === 2 && $mine[0]['lot'] === 'L1' && $mine[0]['qty'] === 40.0 && $mine[0]['days'] < 0 && $mine[1]['qty'] === 50.0, 'expired lot reappears when stock covers it');
$ok(Expiry::advice(-3)[1] === 'Đã hết hạn' && Expiry::advice(10)[0] === 'red' && Expiry::advice(60)[0] === 'gold', 'advice tiers');
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/views/pages/kho.php'), 'id="sap-het-han"'), 'panel present');
$r = (string) file_get_contents(__DIR__ . '/../app/routes.php');
$ok(str_contains($r, "SET lot = ?, expiry = ? WHERE ref_doc = ?") && str_contains((string) file_get_contents(__DIR__ . '/../app/views/records/form.php'), 'name="hsd['), 'PO receive form saves lot / expiry');
// KA AI: tồn kho theo mã sản phẩm, kèm lô sắp / đã hết hạn
$ans = (string) AiOffline::answer('tồn kho EXT-SKU');
$ok(str_contains($ans, 'Serum test hạn') && str_contains($ans, 'còn 120') && str_contains($ans, 'lô L2') && str_contains($ans, 'đã hết hạn từ 01/12/2026'), 'AI stock per product: ' . $ans);
$clean();
echo $fails ? "EXPIRY FAIL\n" : "EXPIRY OK\n";
exit($fails ? 1 : 0);

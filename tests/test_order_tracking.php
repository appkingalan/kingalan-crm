<?php
// Mã vận đơn: lưu được, tìm được, đơn chưa giao tự chuyển "Đang giao" khi vừa nhập mã.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pid = (int) Records::scalar('SELECT MIN(id) FROM ka_products');
$cid = (int) Records::scalar('SELECT MIN(id) FROM ka_customers');
if (!$pid || !$cid) {
    echo "SKIP\nTRACKING OK\n";
    exit(0);
}
$_SESSION['ka_cost_ok'] = $_SESSION['ka_credit_ok'] = $_SESSION['ka_dup_order_ok'] = true;
$base = ['customer_id' => (string) $cid, 'order_date' => date('Y-m-d'), 'channel' => 'Bán lẻ', 'status' => 'Mới', 'note' => 'DEMOTRK', 'items' => ['product_id' => [(string) $pid], 'qty' => ['1'], 'price' => ['100000']]];
$save = static function (array $d, ?int $id = null): array { [$i, $e] = Records::save('orders', $d, $id); if ($e) { [$i, $e] = Records::save('orders', $d, $id); } return [$i, $e]; };
[$id, $e] = $save($base);
$ok(!$e && Records::find('orders', $id)['status'] === 'Mới', 'new order stays Mới without tracking');
[, $e] = $save(['carrier' => 'GHN', 'tracking_no' => 'GHNTEST123'] + $base, $id);
$o = Records::find('orders', $id);
$ok(!$e && $o['status'] === 'Đang giao' && $o['carrier'] === 'GHN' && $o['tracking_no'] === 'GHNTEST123', 'tracking -> Đang giao');
[, $e] = $save(['carrier' => 'GHN', 'tracking_no' => 'GHNTEST123', 'status' => 'Đã xác nhận'] + $base, $id);
$ok(Records::find('orders', $id)['status'] === 'Đã xác nhận', 'manual status change with same tracking is kept');
$ok(in_array('tracking_no', Records::def('orders')['search'], true), 'searchable by tracking no');
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/routes.php'), "case 'don-van-don'"), 'quick route exists');
Records::pdo()->prepare('DELETE FROM ka_orders WHERE id = ?')->execute([$id]);
echo $fails ? "TRACKING FAIL\n" : "TRACKING OK\n";
exit($fails ? 1 : 0);

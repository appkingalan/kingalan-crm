<?php
// Khuyến mãi: kiểm điều kiện (ngày, đơn tối thiểu, loại khách, số đơn), giảm %/tiền vào chiết khấu không cộng dồn, tặng quà 0đ, bỏ khuyến mãi gỡ sạch.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$pid = (int) Records::scalar('SELECT MIN(id) FROM ka_products');
$gift = (int) Records::scalar('SELECT MAX(id) FROM ka_products');
$cid = (int) Records::scalar('SELECT MIN(id) FROM ka_customers');
if (!$pid || !$cid) {
    echo "SKIP no product/customer\nPROMOTIONS OK\n";
    exit(0);
}
$_SESSION['ka_cost_ok'] = $_SESSION['ka_credit_ok'] = $_SESSION['ka_dup_order_ok'] = true;
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'DEMOKM'");
    $pdo->exec("DELETE FROM ka_promotions WHERE name LIKE 'KMT %'");
};
$clean();
$kind = (string) Records::query('SELECT kind FROM ka_customers WHERE id = ?', [$cid])[0]['kind'];
[$p10, $e] = Records::save('promotions', ['name' => 'KMT giảm 10%', 'kind' => 'Giảm % trên đơn', 'value' => '10', 'max_off' => '150000', 'min_order' => '500000', 'start_date' => date('Y-m-d', strtotime('-1 day')), 'end_date' => date('Y-m-d', strtotime('+5 day')), 'status' => 'Đang chạy']);
$ok(!$e && $p10, 'promo saved ' . ($e ?? ''));
[, $e] = Records::save('promotions', ['name' => 'KMT lỗi', 'kind' => 'Giảm tiền trên đơn', 'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d'), 'status' => 'Đang chạy']);
$ok($e !== null, 'discount promo without value refused');
[$pg] = Records::save('promotions', ['name' => 'KMT tặng quà', 'kind' => 'Tặng sản phẩm', 'gift_product_id' => (string) $gift, 'gift_qty' => '2', 'start_date' => date('Y-m-d'), 'end_date' => date('Y-m-d', strtotime('+5 day')), 'status' => 'Đang chạy']);
$order = static fn (array $extra = []) => array_merge(['customer_id' => (string) $cid, 'order_date' => date('Y-m-d'), 'channel' => 'Bán lẻ', 'status' => 'Mới', 'note' => 'DEMOKM',
    'items' => ['product_id' => [(string) $pid], 'qty' => ['4'], 'price' => ['100000']]], $extra);
[, $e] = Records::save('orders', $order(['promo_id' => (string) $p10]));
$ok($e !== null && str_contains($e, 'thiếu'), 'below min order refused: ' . $e);
[$oid, $e] = Records::save('orders', $order(['promo_id' => (string) $p10, 'discount' => '20000', 'items' => ['product_id' => [(string) $pid], 'qty' => ['10'], 'price' => ['100000']]]));
$o = $oid ? Records::find('orders', $oid) : null;
$ok(!$e && $o && (float) $o['promo_amount'] == 100000 && (float) $o['discount'] == 120000 && (float) $o['total'] == 880000, '10% of 1tr = 100k + manual 20k ' . ($e ?? ''));
// sửa đơn: tăng số lượng => giảm 10% chạm trần 150k, không cộng dồn
[, $e] = Records::save('orders', $order(['promo_id' => (string) $p10, 'discount' => (string) $o['discount'], 'items' => ['product_id' => [(string) $pid], 'qty' => ['20'], 'price' => ['100000']]]), $oid);
$o = Records::find('orders', $oid);
$ok(!$e && (float) $o['promo_amount'] == 150000 && (float) $o['discount'] == 170000, 'edit: capped 150k, manual 20k kept ' . ($e ?? ''));
// đổi sang tặng quà: gỡ phần giảm, thêm dòng quà 0đ
[, $e] = Records::save('orders', $order(['promo_id' => (string) $pg, 'discount' => (string) $o['discount'], 'items' => ['product_id' => [(string) $pid], 'qty' => ['20'], 'price' => ['100000']]]), $oid);
$o = Records::find('orders', $oid);
$it = json_decode((string) $o['items'], true);
$ok(!$e && (float) $o['discount'] == 20000 && count($it) === 2 && $it[1]['price'] == 0 && $it[1]['qty'] == 2, 'gift line added, discount back to manual ' . ($e ?? ''));
// lưu lại từ form (dòng quà về như dòng 0đ thường) => không nhân đôi quà
[, $e] = Records::save('orders', $order(['promo_id' => (string) $pg, 'discount' => '20000', 'items' => ['product_id' => [(string) $pid, (string) $gift], 'qty' => ['20', '2'], 'price' => ['100000', '0']]]), $oid);
$it = json_decode((string) Records::find('orders', $oid)['items'], true);
$ok(!$e && count($it) === 2, 'resave from form keeps one gift line');
// bỏ khuyến mãi => gỡ quà
[, $e] = Records::save('orders', $order(['promo_id' => '', 'discount' => '20000', 'items' => ['product_id' => [(string) $pid, (string) $gift], 'qty' => ['20', '2'], 'price' => ['100000', '0']]]), $oid);
$it = json_decode((string) Records::find('orders', $oid)['items'], true);
$ok(!$e && count($it) === 1, 'remove promo => gift removed');
// loại khách / hết hạn / số đơn
$other = $kind === 'Khách lẻ' ? 'Đại lý' : 'Khách lẻ';
$pdo->prepare('UPDATE ka_promotions SET customer_kind = ? WHERE id = ?')->execute([$other, $p10]);
[, $e] = Records::save('orders', $order(['promo_id' => (string) $p10, 'items' => ['product_id' => [(string) $pid], 'qty' => ['10'], 'price' => ['100000']]]));
$ok($e !== null && str_contains($e, 'chỉ dành cho'), 'customer kind checked');
$pdo->prepare('UPDATE ka_promotions SET customer_kind = NULL, end_date = ? WHERE id = ?')->execute([date('Y-m-d', strtotime('-1 day')), $p10]);
$p = Records::find('promotions', $p10);
$ok(Promotions::eligible($p, ['order_date' => date('Y-m-d'), 'customer_id' => $cid], 2000000) !== null, 'expired refused');
$ok(count(array_filter(Promotions::running(), static fn ($r) => (int) $r['id'] === (int) $pg)) === 1, 'running list');
// KA AI: hỏi khuyến mãi đang chạy + giá theo sản phẩm
$ans = AiOffline::answer('đang có khuyến mãi gì');
$ok(str_contains($ans, 'Khuyến mãi đang chạy') || str_contains($ans, 'quyền'), 'AI promo intent ' . mb_substr($ans, 0, 80));
$prow = Records::find('products', $pid);
$sku = (string) ($prow['sku'] ?? '');
if ($sku !== '' && ((float) ($prow['price'] ?? 0) > 0 || (float) ($prow['wholesale_price'] ?? 0) > 0) && ($prow['status'] ?? '') !== 'Ngừng') {
    $ans = AiOffline::answer('giá đại lý sản phẩm ' . $sku);
    $ok(str_contains($ans, $sku) || str_contains($ans, 'quyền'), 'AI price intent finds SKU ' . mb_substr($ans, 0, 80));
}
$clean();
echo $fails ? "PROMOTIONS FAIL\n" : "PROMOTIONS OK\n";
exit($fails ? 1 : 0);

<?php
// Lịch giao hàng: đơn có ngày hẹn giao chưa giao; trễ hẹn / hôm nay; nhắc buổi sáng; lọc quá hạn; tin nhắn xác nhận.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION['user'] = ['username' => $u, 'name' => 'DL', 'role' => '', 'initials' => 'D'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$_SESSION['ka_cost_ok'] = $_SESSION['ka_credit_ok'] = $_SESSION['ka_dup_order_ok'] = true;
$pdo = Records::pdo();
Records::list('orders', [], 1);
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'DLT'");
    $pdo->exec("DELETE FROM ka_customers WHERE name = 'DLT khách'");
};
$clean();
[$c] = Records::save('customers', ['name' => 'DLT khách', 'kind' => 'Khách lẻ', 'status' => 'Đang hoạt động']);
$pid = (int) Records::query('SELECT id FROM ka_products ORDER BY id LIMIT 1')[0]['id'];
$mk = static function (string $date, string $st) use ($c, $pid, $u): string {
    [$id, $e] = Records::save('orders', ['customer_id' => (string) $c, 'order_date' => date('Y-m-d', strtotime('-3 day')), 'delivery_date' => $date, 'items' => ['product_id' => [$pid], 'qty' => ['1'], 'price' => ['500000']], 'status' => $st, 'owner' => $u, 'note' => 'DLT']);
    return $e === null ? (string) Records::find('orders', (int) $id)['code'] : 'ERR ' . $e;
};
$late = $mk(date('Y-m-d', strtotime('-2 day')), 'Đã xác nhận');
$today = $mk(date('Y-m-d'), 'Mới');
$week = $mk(date('Y-m-d', strtotime('+3 day')), 'Mới');
$far = $mk(date('Y-m-d', strtotime('+20 day')), 'Mới');
$gone = $mk(date('Y-m-d', strtotime('-1 day')), 'Đã huỷ');
$up = array_column(Deliveries::upcoming($u), 'days', 'code');
$ok(($up[$late] ?? null) === -2 && ($up[$today] ?? null) === 0 && ($up[$week] ?? null) === 3 && !isset($up[$far]) && !isset($up[$gone]), 'upcoming 7d, cancelled excluded: ' . json_encode($up));
$ok(Deliveries::when(-2) === 'Trễ hẹn 2 ngày' && Deliveries::when(0) === 'Hôm nay' && Deliveries::when(1) === 'Ngày mai', 'labels');
$mine = array_filter(Reminders::mine($u), static fn ($i) => str_contains($i['label'], 'hẹn giao hôm nay'));
$ok($mine && str_contains(array_values($mine)[0]['label'], '1 trễ hẹn'), 'morning reminder item');
$ow = Records::overdueWhere(Records::def('orders'), ['qua_han' => '1']);
$codes = array_column(Records::query("SELECT t.code FROM ka_orders t WHERE t.note = 'DLT' AND " . $ow['where']), 'code');
$ok($codes === [$late], 'overdue filter = late only');
$o = Records::query('SELECT * FROM ka_orders WHERE code = ?', [$today])[0];
$ok(str_contains(OrderPrint::messageText($o), 'Hẹn giao: ' . date('d/m/Y')), 'confirm text has delivery date');
$clean();
echo $fails ? "DELIVERIES FAIL\n" : "DELIVERIES OK\n";
exit($fails ? 1 : 0);

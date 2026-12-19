<?php
// Báo cáo kinh doanh tuần: tuần trước (T2–CN) so tuần trước nữa, lãi gộp khi có giá vốn, khách mới, người dẫn đầu; gửi 1 lần sáng thứ Hai.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'WST'");
    $pdo->exec("DELETE FROM ka_products WHERE sku = 'WST-A'");
    $pdo->exec("DELETE FROM ka_customers WHERE name = 'WST khách'");
    $pdo->exec("DELETE FROM ka_notifications WHERE body LIKE 'Kinh doanh tuần %'");
};
$clean();
$now = strtotime('2026-12-14 09:00:00'); // thứ Hai
$pdo->exec("INSERT INTO ka_products (sku, name, cost) VALUES ('WST-A', 'WST bông', 20000)");
$pid = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO ka_customers (name, created_at) VALUES ('WST khách', '2026-12-09 10:00:00')");
$cid = (int) $pdo->lastInsertId();
$it = json_encode([['product_id' => $pid, 'name' => 'WST bông', 'qty' => 100, 'price' => 30000]]);
$ins = $pdo->prepare("INSERT INTO ka_orders (customer_id, order_date, items, total, status, owner, note) VALUES (?, ?, ?, ?, ?, 'hoang', 'WST')");
$ins->execute([$cid, '2026-12-08', $it, 3000000, 'Đã giao']);  // tuần trước
$ins->execute([$cid, '2026-12-13', '[]', 1000000, 'Mới']);    // CN tuần trước
$ins->execute([$cid, '2026-12-10', '[]', 5000000, 'Đã huỷ']); // huỷ
$ins->execute([$cid, '2026-12-02', '[]', 2000000, 'Đã giao']); // tuần trước nữa
$ins->execute([$cid, '2026-12-14', '[]', 9000000, 'Mới']);    // tuần này: không tính
Profit::reset();
$s = WeeklySales::summary($now);
$ok($s['from'] === '2026-12-07' && $s['to'] === '2026-12-13', 'last week Mon–Sun');
$ok($s['rev'] >= 4000000.0 && $s['orders'] >= 2 && $s['prev'] >= 2000000.0, 'revenue excludes cancelled/this week: ' . json_encode(array_slice($s, 0, 6)));
$ok($s['newc'] >= 1 && ($s['top']['user'] ?? '') !== '', 'new customers + top seller');
$txt = WeeklySales::text(['from' => '2026-12-07', 'to' => '2026-12-13', 'rev' => 4000000.0, 'prev' => 2000000.0, 'orders' => 2, 'gp' => 1000000.0, 'cost' => 2000000.0, 'newc' => 1, 'top' => ['user' => 'hoang', 'name' => 'CEO Hoàng', 'rev' => 4000000.0], 'debt' => 0, 'overdue' => 0.0]);
$ok(str_contains($txt, '+100%') && str_contains($txt, 'lãi gộp') && str_contains($txt, 'dẫn đầu CEO Hoàng'), 'text: ' . $txt);
$txt2 = WeeklySales::text(['from' => '2026-12-07', 'to' => '2026-12-13', 'rev' => 0.0, 'prev' => 0.0, 'orders' => 0, 'gp' => 0.0, 'cost' => 0.0, 'newc' => 6, 'top' => null, 'debt' => 0, 'overdue' => 0.0, 'src' => ['name' => 'TikTok', 'n' => 4], 'won' => 3, 'lost' => 1]);
$ok(str_contains($txt2, '6 khách mới (nhiều nhất từ TikTok: 4)') && str_contains($txt2, 'cơ hội chốt 3 / thất bại 1 (tỷ lệ chốt 75%)'), 'text with source + deals: ' . $txt2);
$ok(array_key_exists('src', $s) && array_key_exists('won', $s), 'summary has source + deals keys');
Settings::set('sales_week_sent', '');
$sent = WeeklySales::cron($now);
$ok(count($sent) >= 1 && WeeklySales::cron($now) === [], 'sent once per Monday');
$ok(WeeklySales::cron(strtotime('2026-12-15 09:00:00')) === [], 'not on Tuesday');
$clean();
echo $fails ? "WEEKLY SALES FAIL\n" : "WEEKLY SALES OK\n";
exit($fails ? 1 : 0);

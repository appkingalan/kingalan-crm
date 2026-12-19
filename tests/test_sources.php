<?php
// Khách mới theo nguồn: đếm khách tạo trong N ngày theo nguồn, số đã mua (bỏ đơn huỷ), doanh số, "Chưa ghi nguồn" xếp cuối.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::rows('customers', ['limit' => 1]);
Records::rows('orders', ['limit' => 1]);
$ok(in_array('TikTok', Sources::OPTIONS, true) && (Records::def('customers')['fields']['source']['type'] ?? '') === 'select', 'field configured');
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'SRT'");
    $pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'SRT %'");
};
$clean();
$c = $pdo->prepare("INSERT INTO ka_customers (name, source, owner, created_at) VALUES (?, ?, 'srt-owner', ?)");
$now = date('Y-m-d H:i:s');
foreach ([['SRT A', 'TikTok', $now], ['SRT B', 'TikTok', $now], ['SRT C', 'Zalo', $now], ['SRT D', null, $now], ['SRT E', 'TikTok', date('Y-m-d H:i:s', strtotime('-200 day'))]] as $r) {
    $c->execute($r);
}
$id = static fn (string $n) => (int) Records::query('SELECT id FROM ka_customers WHERE name = ?', [$n])[0]['id'];
$o = $pdo->prepare("INSERT INTO ka_orders (code, customer_id, order_date, total, status, note) VALUES (?, ?, CURDATE(), ?, ?, 'SRT')");
$o->execute(['SRT1', $id('SRT A'), 500000, 'Mới']);
$o->execute(['SRT2', $id('SRT A'), 300000, 'Mới']);
$o->execute(['SRT3', $id('SRT B'), 900000, 'Đã huỷ']);
$o->execute(['SRT4', $id('SRT C'), 2000000, 'Mới']);
$r = Sources::report(90, 'srt-owner');
$by = array_column($r['rows'], null, 'source');
$ok($r['total'] === 4 && $r['blank'] === 1, 'counts new in window only: ' . json_encode($r, JSON_UNESCAPED_UNICODE));
$ok(($by['TikTok']['new'] ?? 0) === 2 && $by['TikTok']['buyers'] === 1 && $by['TikTok']['rev'] == 800000 && $by['TikTok']['conv'] === 50, 'TikTok: 2 new, 1 bought, cancelled ignored');
$ok($r['rows'][0]['source'] === 'Zalo' && end($r['rows'])['source'] === 'Chưa ghi nguồn', 'sorted by revenue, blank last');
$pdo->exec("UPDATE ka_customers SET owner = (SELECT username FROM users ORDER BY id LIMIT 1) WHERE name LIKE 'SRT %'");
$ans = (string) AiOffline::answer('khách mới đến từ đâu');
$ok(str_contains($ans, 'Khách mới 90 ngày qua theo nguồn') && str_contains($ans, 'Zalo:') && str_contains($ans, 'TikTok:'), 'AI source intent: ' . mb_substr($ans, 0, 160));
$clean();
echo $fails ? "SOURCES FAIL\n" : "SOURCES OK\n";
exit($fails ? 1 : 0);

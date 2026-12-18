<?php
// Phân hạng khách: VIP (nhóm đầu ~50% doanh số, ≤20% khách), Thân thiết, Mua 1 lần, Ngủ đông.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$own = 'tier-test-owner';
$pdo->exec("DELETE o FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id WHERE c.owner = '$own'");
$pdo->exec("DELETE FROM ka_customers WHERE owner = '$own'");
$now = strtotime('2027-01-15 10:00');
$c = $pdo->prepare("INSERT INTO ka_customers (name, owner, status) VALUES (?, '$own', 'Đang hoạt động')");
$o = $pdo->prepare("INSERT INTO ka_orders (code, customer_id, order_date, total, paid, status) VALUES (?, ?, ?, ?, 0, ?)");
$ids = [];
$seq = 0;
$mk = static function (string $name, array $orders) use ($c, $o, $pdo, &$ids, &$seq): void {
    $c->execute([$name]);
    $id = (int) $pdo->lastInsertId();
    $ids[$name] = $id;
    foreach ($orders as [$d, $t, $st]) {
        $o->execute(['TIER' . (++$seq), $id, $d, $t, $st ?? 'Hoàn thành']);
    }
};
$mk('Tier Big', [['2027-01-05', 50000000, null], ['2026-11-01', 20000000, null]]);
for ($i = 1; $i <= 6; $i++) {
    $mk("Tier Reg $i", [['2027-01-02', 5000000, null], ['2026-10-02', 2000000, null]]);
}
$mk('Tier One', [['2026-12-20', 3000000, null]]);
$mk('Tier Sleep', [['2026-05-01', 90000000, null]]);
$mk('Tier Cancel', [['2027-01-03', 99000000, 'Đã huỷ']]);
$r = CustomerView::tiers($own, $now);
$m = $r['map'];
$ok(($m[$ids['Tier Big']] ?? '') === 'vip', 'top revenue customer is VIP');
$ok(count(array_filter($m, static fn ($t) => $t === 'vip')) <= 2, 'VIP capped at 20% of buyers');
$ok(($m[$ids['Tier Reg 3']] ?? '') === 'than-thiet', '2 orders in 12 months = Thân thiết');
$ok(($m[$ids['Tier One']] ?? '') === 'moi', 'single order = Mua 1 lần');
$ok(($m[$ids['Tier Sleep']] ?? '') === 'ngu-dong', 'no order in 180 days = Ngủ đông');
$ok(!isset($m[$ids['Tier Cancel']]), 'cancelled orders ignored');
$ok(abs($r['total'] - (70000000 + 6 * 7000000 + 3000000)) < 1, 'total = active 12-month revenue');
$ok($r['tiers']['than-thiet']['n'] + $r['tiers']['vip']['n'] === 7 && $r['tiers']['ngu-dong']['n'] === 1, 'tier counts');
$ok(count($r['sleep']) === 1 && $r['sleep'][0]['name'] === 'Tier Sleep' && $r['sleep'][0]['tot'] === 90000000.0 && $r['sleep'][0]['days'] > 180, 'sleepers list with lifetime total + days');
// Today: khách ngủ đông chỉ báo khi ≥ 20% khách đã từng mua (ở đây 1/9 => không báo)
$keys = array_column(Today::items($now), 'key');
$ok(!in_array('ngu-dong', $keys, true) || CustomerView::tiers(null, $now)['tiers']['ngu-dong']['n'] > 1, 'today: dormant item only when share is large');
$pdo->exec("DELETE o FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id WHERE c.owner = '$own'");
$pdo->exec("DELETE FROM ka_customers WHERE owner = '$own'");
echo $fails ? "TIERS FAIL\n" : "TIERS OK\n";
exit($fails ? 1 : 0);

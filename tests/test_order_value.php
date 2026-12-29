<?php
declare(strict_types=1);
/** Doanh thu đọc từ cột items_value phải bằng đúng cách cộng từng đơn, kể cả đơn cũ chưa có cột này. */
require dirname(__DIR__) . '/app/bootstrap.php';
$bad = 0;
$ok = static function (string $m, bool $c) use (&$bad): void { echo $c ? 'OK   ' : 'FAIL ', $m, "\n"; $bad += $c ? 0 : 1; };
TikTokShop::shops();
Shopee::shops();
$db = Users::pdo();
$t0 = strtotime('2001-03-05 00:00:00');
$ins = $db->prepare("INSERT INTO tiktok_orders (shop_id, order_id, order_status, items_json, items_value, create_time, synced_at) VALUES ('THU', ?, ?, ?, ?, ?, '2001-03-05 10:00:00')");
$clean = static fn () => $db->exec("DELETE FROM tiktok_orders WHERE shop_id = 'THU'");
$clean();
$a = '[{"price":45000,"qty":2},{"price":"10000.5","qty":1}]';
foreach ([['a', 'COMPLETED', $a, 100000.5, 0], ['b', 'COMPLETED', $a, null, 3599], ['c', 'CANCELLED', $a, null, 50], ['d', 'UNPAID', $a, 100000.5, 60],
    ['e', 'DELIVERED', '[{"price":7000}]', null, 86399], ['f', 'DELIVERED', null, null, 86400], ['g', 'COMPLETED', $a, 100000.5, 86400 * 2]] as [$id, $s, $j, $v, $at]) {
    $ins->execute([$id, $s, $j, $v, $t0 + $at]);
}
$m = new ReflectionMethod(Metrics::class, 'orders');
$sum = static function (int $from, int $to) use ($m): array {
    $r = $m->invoke(null, 'TikTok Shop', $from, $to);
    return [round(array_sum(array_column($r, 1)), 2), array_sum(array_column($r, 2))];
};
$ok('có đơn cũ chưa điền: cộng đủ, bỏ đơn huỷ / chưa trả tiền', $sum($t0, $t0 + 86400) === [207001.0, 3]);
$ok('theo ngày', Metrics::dailyAll('2001-03-05', '2001-03-06') === ['2001-03-05' => 207001.0, '2001-03-06' => 0.0]);
$ok('điền đơn cũ', Metrics::fillValues(time() + 60) >= 4 && Metrics::fillValues(time() + 60) === 0);
$ok('sau khi điền số y nguyên', $sum($t0, $t0 + 86400) === [207001.0, 3] && $sum($t0, $t0 + 86400 * 3) === [307001.5, 5]);
$ok('mốc giữa giờ vẫn đúng', $sum($t0 + 10, $t0 + 86400) === [107000.5, 2]);
$ok('không đổi giờ đồng bộ của đơn', $db->query("SELECT COUNT(DISTINCT synced_at) FROM tiktok_orders WHERE shop_id = 'THU'")->fetchColumn() == 1);
$clean();
foreach (['tiktok_orders' => 'TikTok Shop', 'shopee_orders' => 'Shopee'] as $t => $ch) {
    $lech = 0;
    foreach ($db->query("SELECT items_json, items_value FROM $t") as $r) {
        $lech += abs((float) $r['items_value'] - Metrics::orderValue($r['items_json'])) > 0.01 ? 1 : 0;
    }
    $ok("$ch: mọi đơn đã đồng bộ khớp giá trị", $lech === 0);
}
echo $bad ? "FAIL\n" : "Giá trị đơn: đạt hết\n";
exit($bad ? 1 : 0);

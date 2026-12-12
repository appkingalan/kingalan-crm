<?php
// Kiểm thử đồng bộ TikTok Shop Affiliate (creator KOL/KOC) với máy chủ giả tests/mock_tiktok_shop.php + trang ?p=kol-koc.
require __DIR__ . '/../app/bootstrap.php';
$_ENV['TIKTOK_API_HOST'] = 'http://127.0.0.1:8092';
$_ENV['TIKTOK_APP_KEY'] = 'k';
$_ENV['TIKTOK_APP_SECRET'] = 's';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$db = TikTokAffiliate::db();
$db->exec("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('AF', 'cph', 'Shop affiliate', 'fin-tok', 'r', " . (time() + 86400) . ")");
foreach (['tiktok_aff_orders', 'tiktok_aff_samples', 'tiktok_aff_targets', 'tiktok_aff_state'] as $t) { $db->exec("DELETE FROM $t WHERE shop_id = 'AF'"); }

$ok(TikTokAffiliate::money(['amount' => '120,000', 'currency' => 'VND']) === 120000.0 && TikTokAffiliate::money(['amount' => '₫99.000', 'currency' => 'VND']) === 99000.0
    && TikTokAffiliate::money(['amount' => '12.50', 'currency' => 'USD']) === 12.5, 'money strings parsed');

// Hết giờ giữa chừng => lưu vị trí trang, lần sau chạy tiếp
$r = TikTokAffiliate::sync(TikTokShop::shop('AF'), time() + 4);
$s = TikTokAffiliate::state('AF');
$ok(!$r['done'] && $s['orders_at'] === 0, 'out of time keeps backfill pending');
$r = TikTokAffiliate::sync(TikTokShop::shop('AF'), time() + 60);
$s = TikTokAffiliate::state('AF');
$ok($r['done'] && $r['orders'] === 3 && $s['orders_at'] > 0 && !$s['job'] && !array_filter(array_keys($s['errors']), static fn ($k) => $k[0] !== '_'), 'backfill done (' . $r['orders'] . ' rows, samples ' . $r['samples'] . ', targets ' . $r['targets'] . ')');
$row = static fn (string $o) => $db->query("SELECT * FROM tiktok_aff_orders WHERE shop_id = 'AF' AND order_id = '$o'")->fetch();
$a1 = $row('AO1'); $a2 = $row('AO2'); $a3 = $row('AO3');
$ok($a1 && $a1['creator'] === 'beauty.linh' && (float) $a1['gmv'] === 240000.0 && (float) $a1['rate'] === 15.5 && $a1['content_type'] === 'VIDEO', 'order line: creator, GMV = price × qty, rate 1550 => 15.5%');
$ok($a2 && $a2['creator'] === 'beauty.linh' && (float) $a2['comm_act'] === 20000.0 && $a2['settlement'] === 'SETTLED', '@ stripped, actual commission stored');
$ok($a3 && (int) $a3['returned'] === 1, 'fully returned flagged');
$f = ['from' => strtotime('today') - 29 * 86400, 'to' => time(), 'q' => '', 'type' => '', 'creator' => ''];
$sum = TikTokAffiliate::summary($f);
$ok((int) $sum['creators'] === 2 && (int) $sum['orders'] === 3 && (float) $sum['gmv'] === 339000.0 && (float) $sum['comm'] === round(240000 * 0.155) + 20000.0, 'summary excludes returned GMV, uses actual commission when settled');
$c = TikTokAffiliate::creators($f, 'gmv', 1);
$ok($c['total'] === 2 && $c['rows'][0]['creator'] === 'beauty.linh' && (int) $c['rows'][0]['videos'] === 1 && (int) $c['rows'][0]['lives'] === 1, 'creator ranking');
$ok(TikTokAffiliate::creators(['q' => 'meo'] + $f, 'gmv', 1)['total'] === 1 && TikTokAffiliate::orders(['type' => 'LIVE'] + $f, '', 1)['total'] === 1
    && TikTokAffiliate::orders($f, 'returned', 1)['total'] === 1 && TikTokAffiliate::orders($f, 'settled', 1)['total'] === 1, 'search / type / settlement filters');
$smp = TikTokAffiliate::samples('', '', 1);
$sa1 = $db->query("SELECT * FROM tiktok_aff_samples WHERE id = 'SA1'")->fetch();
$ok($smp['total'] === 2 && ($smp['counts']['PENDING'] ?? 0) === 1 && (float) $sa1['rate'] === 20.0 && (int) $sa1['followers'] === 15200 && (float) $sa1['creator_gmv'] === 35000000.0, 'samples stored (rate 0.2 => 20%)');
$ok(count(TikTokAffiliate::targets()) === 1 && TikTokAffiliate::targets()[0]['invited'] == 12, 'target collaborations stored');
// Chạy lại: không nhân đôi dòng
TikTokAffiliate::sync(TikTokShop::shop('AF'), time() + 60);
$ok((int) $db->query("SELECT COUNT(*) FROM tiktok_aff_orders WHERE shop_id = 'AF'")->fetchColumn() === 3, 'resync does not duplicate');
$ok(TikTokAffiliate::state('AF')['job'] === [], 'recent window job finished');

// Trang ?p=kol-koc hiển thị số thật (render view trực tiếp, trong hàm riêng để không đè biến của test)
$render = static function (array $get): string {
    $_GET = $get;
    $info = []; $user = [];
    ob_start();
    include __DIR__ . '/../app/views/pages/kol-koc.php';
    return (string) ob_get_clean();
};
foreach (['', 'don', 'noi-dung', 'mau'] as $tab) {
    $html = $render(['p' => 'kol-koc', 'tab' => $tab]);
    $need = ['' => 'beauty.linh', 'don' => 'AO1', 'noi-dung' => '/video/7400000000000000001', 'mau' => 'Mèo Review'][$tab];
    $ok(str_contains($html, $need) && !str_contains($html, 'Chưa đọc được dữ liệu'), "page tab '$tab' shows real data");
}
$html = $render(['p' => 'kol-koc', 'creator' => 'meo.review', 'tab' => 'don']);
$ok(str_contains($html, 'AO3') && !str_contains($html, 'AO1') && str_contains($html, 'Thêm vào danh sách KOL'), 'creator detail filters orders');

// Thiếu quyền Affiliate => ghi lỗi dễ hiểu, không ném lỗi ra ngoài
$db->exec("UPDATE tiktok_shops SET access_token = 'noscope' WHERE shop_id = 'AF'");
$db->exec("DELETE FROM tiktok_aff_state WHERE shop_id = 'AF'");
$r = TikTokAffiliate::sync(TikTokShop::shop('AF'), time() + 60);
$e = TikTokAffiliate::state('AF')['errors'];
$ok(!$r['done'] && str_contains($e['orders'] ?? '', 'quyền Affiliate') && str_contains($e['orders'] ?? '', 'Kết nối thêm shop'), 'missing scope explained');
$ok(in_array($e['orders'], TikTokAffiliate::status()['errors'], true), 'status exposes error to page');

foreach (['tiktok_aff_orders', 'tiktok_aff_samples', 'tiktok_aff_targets', 'tiktok_aff_state', 'tiktok_shops'] as $t) { $db->exec("DELETE FROM $t WHERE shop_id = 'AF'"); }
echo $fails ? "FAILS: $fails\n" : "AFFILIATE OK\n";
exit($fails ? 1 : 0);

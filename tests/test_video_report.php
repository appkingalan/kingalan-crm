<?php
// Phân tích video TikTok: ghép số Analytics + quảng cáo + đơn KOC, phân nhóm đề xuất, không gọi lại TikTok khi chưa tới kỳ.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
foreach (['TIKTOK_API_HOST' => 'http://127.0.0.1:8092', 'TIKTOK_APP_KEY' => 'k', 'TIKTOK_APP_SECRET' => 's', 'TIKTOK_ADS_APP_ID' => 'test-app', 'TIKTOK_ADS_SECRET' => 'test-secret', 'TIKTOK_ADS_API_HOST' => 'http://127.0.0.1:8091'] as $k => $v) { $_ENV[$k] = $v; }
$fail = 0;
$ok = static function (bool $c, string $m) use (&$fail): void { echo ($c ? 'OK   ' : 'FAIL ') . $m . "\n"; $fail += $c ? 0 : 1; };
$shop = '7494000000000001';
$exp = time() + 86400 * 30;
$db = TikTokShop::db();
TikTokAffiliate::db();
$db->exec("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('$shop', 'cph', 'Shop video', 'fin-tok', 'r', $exp), ('VN0', 'cph', 'Shop thiếu quyền video', 'noscope', 'r', $exp)");
$db->exec("DELETE FROM ka_settings WHERE k LIKE 'tt_video_%'");
$ads = TikTokAds::db();
$ads->exec("REPLACE INTO tiktok_ads_accounts (advertiser_id, advertiser_name, currency, access_token, stores_json, synced_at) VALUES ('VR1', 'QC video', 'VND', 'tok-123', '{\"$shop\":\"Shop video\"}', " . time() . ")");
$ads->exec("REPLACE INTO tiktok_ads_campaigns (campaign_id, advertiser_id, campaign_name, promotion_type, item_group_ids) VALUES ('1880000000000077', 'VR1', 'CD video', 'PRODUCT_GMV_MAX', '[\"P1\"]')");
$h = $ads->prepare("REPLACE INTO tiktok_ads_hourly (campaign_id, stat_hour, advertiser_id, cost, revenue, orders) VALUES ('1880000000000077', ?, 'VR1', 461000, 600000, 6)");
$h->execute([date('Y-m-d', strtotime('-3 day')) . ' 09:00:00']);
// Video 02: 6 món qua KOC, 1 đơn huỷ (1 món), 1 đơn hoàn (1 món), 1 đơn hoàn hết tiền khi quyết toán (1 món); đơn chờ thanh toán và hàng mẫu không tính
$t = strtotime('-4 day 10:00');
foreach ([['V1', 'COMPLETED', 3, 0, 90000], ['V2', 'CANCELLED', 1, 0, 90000], ['V3', 'COMPLETED', 1, 1, 90000], ['V4', 'COMPLETED', 1, 0, 90000], ['V5', 'UNPAID', 9, 0, 90000], ['V6', 'COMPLETED', 9, 0, 0]] as [$o, $st, $n, $ret, $gmv]) {
    $db->exec("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, items_json, items_value, create_time) VALUES ('$shop', '$o', '$st', '[]', 0, $t)");
    $db->exec("REPLACE INTO tiktok_aff_orders (shop_id, order_id, sku_id, creator, content_type, content_id, quantity, gmv, returned, create_time) VALUES ('$shop', '$o', 'K1', 'an.koc', 'VIDEO', '7600000000000000002', $n, $gmv, $ret, $t)");
}
$db->exec("REPLACE INTO tiktok_settlements (shop_id, order_id, status, revenue, settlement) VALUES ('$shop', 'V4', 'SETTLED', 0, -3000)");

$log = VideoReport::cron(240);
$ok(count($log) >= 2, 'every shop is tried: ' . implode(' | ', $log));
$s = VideoReport::state($shop);
$to = date('Y-m-d', strtotime('-2 day'));
$ok($s['error'] === '' && $s['latest'] === $to && count($s['win']) === 3, 'all periods stored up to the last closed day ' . json_encode($s));
$ok(VideoReport::state('VN0')['error'] !== '' && VideoReport::report('VN0', 30) === null, 'missing permission: error kept, no numbers shown');
$r = VideoReport::report($shop, 30);
$ones = count(array_filter(array_keys($r['days']), static fn ($d) => str_ends_with($d, '-01')));
$ok(count($r['days']) === 30 && $r['to'] === $to && $r['cur']['gmv'] === 30e6 + $ones * 5e5 && $r['prev'] !== null && $r['prev']['orders'] === 270 && $r['sum']['units'] === 77, '30 closed days and the 30 before');
$id = static fn (string $n): string => '76000000000000000' . $n;
$V = $r['videos'];
$ok(count($V) === 7 && !isset($V[$id('06')]), 'sold, widely viewed or advertised videos only: ' . implode(',', array_keys($V)));
$ok($V[$id('01')]['cost'] === 100000.0 && $V[$id('01')]['roas'] === 5.0 && abs($r['roas'] - 600000 / 461000) < 1e-9 && $r['sum']['cost'] === 461000.0, 'ads matched by video, product cards left out');
$ok($V[$id('02')]['aff_units'] === 6 && $V[$id('02')]['lost_units'] === 3 && $V[$id('02')]['loss'] === 50.0, 'cancelled, returned and fully refunded items counted; unpaid and samples ignored');
$ok($V[$id('07')]['views'] === null && $V[$id('07')]['username'] === 'qc.koc' && $V[$id('07')]['gmv'] === 0.0, 'advertised only video kept, views unknown');
$tags = array_map(static fn ($x) => implode(',', $x['tags']), $V);
$ok($tags[$id('01')] === 'tot' && $tags[$id('02')] === 'hoan' && $tags[$id('03')] === 'roas' && $tags[$id('04')] === 'xem' && $tags[$id('05')] === 'giam' && $tags[$id('07')] === 'dot' && $tags[$id('08')] === '', 'each video in the right group ' . json_encode($tags));
$ok(array_column(VideoReport::actions($r), 0) === ['hoan', 'dot', 'roas', 'xem', 'giam', 'tot'], 'urgent actions first, empty groups hidden');
$ok($r['creators'][0]['name'] === 'linh.koc' && $r['creators'][1]['gmv'] === 1100000.0, 'channels ranked');
$ok(count(VideoReport::insights($r)) >= 4, implode(' / ', VideoReport::insights($r)));
$r7 = VideoReport::report($shop, 7);
$ok(count($r7['days']) === 7 && $r7['act']['giam']['n'] === 0, '7 day period');
$ok(VideoReport::cron(240) === [], 'not fetched again before it is due');
$db->exec("UPDATE tiktok_shops SET access_token = 'noscope' WHERE shop_id = '$shop'");
VideoReport::cron(240, true);
$ok(VideoReport::state($shop)['error'] !== '' && count(VideoReport::report($shop, 30)['videos']) === 7, 'a failed run keeps the old numbers');
$db->exec("UPDATE tiktok_shops SET access_token = 'fin-tok' WHERE shop_id = '$shop'");
VideoReport::cron(240, true);
$ok(VideoReport::state($shop)['error'] === '', 'recovers');
// Số lấy theo cách tính cũ (bản lưu cũ): vừa cập nhật là lấy lại, dù chưa tới giờ
$old = VideoReport::state($shop);
Settings::set('tt_video_' . $shop, json_encode(['v' => 1] + $old));
$db->exec("UPDATE tiktok_video_perf SET gmv = 1 WHERE shop_id = '$shop'");
VideoReport::cron(240);
$ok(VideoReport::report($shop, 30)['videos'][$id('01')]['gmv'] === 6000000.0 && VideoReport::report($shop, 7)['sum']['gmv'] > 100000, 'numbers saved by an older version are fetched again at once');
echo $fail ? "FAIL\n" : "ALL OK\n";
exit($fail ? 1 : 0);

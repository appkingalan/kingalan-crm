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
VideoReport::db()->exec('DELETE FROM tiktok_video_camps');
VideoReport::db()->exec('DELETE FROM tiktok_video_marks');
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
// Loại / thêm lại / ẩn
$C = '1880000000000077';
$ads->exec("REPLACE INTO tiktok_ads_campaigns (campaign_id, advertiser_id, campaign_name, promotion_type, operation_status, item_group_ids) VALUES ('1880000000000078', 'VR1', 'CD phụ', 'PRODUCT_GMV_MAX', 'ENABLE', '[\"P9\"]')");
$db->exec("DELETE FROM tiktok_video_camps WHERE campaign_id = '1880000000000078'");
$db->exec("DELETE FROM tiktok_video_marks WHERE shop_id = '$shop'");
$db->exec("UPDATE tiktok_video_camps SET status = '', spu = NULL, acted_at = 0 WHERE campaign_id = '$C'");
$camps = VideoReport::camps([$id('07'), $id('02')]);
$ok(count($camps[$id('07')]) === 1 && $camps[$id('07')][0]['campaign_id'] === $C && $camps[$id('02')] === [], 'campaigns with spend remembered for each video');
$cache = static function (string $cid, array $v) use ($ads): void { $ads->prepare('REPLACE INTO tiktok_ads_cache (k, campaign_id, data, error, fetched_at) VALUES (?, ?, ?, NULL, ?)')->execute(['v7:' . $cid, $cid, json_encode($v), time()]); };
$row = static fn (string $i, string $st, string $spu): array => ['id' => $i, 'status' => $st, 'spu' => [$spu]];
$cache('1880000000000078', [$row($id('07'), 'DELIVERING', 'P9'), $row($id('02'), 'NOT_DELIVERING', 'P9'), $row('7600000000009999999', 'DELIVERING', 'P9')]);
Settings::set('tt_video_idx', '{}');
VideoReport::cron(240);
$camps = VideoReport::camps([$id('07'), $id('02'), '7600000000009999999']);
$ok(count($camps[$id('07')]) === 2 && $camps[$id('02')][0]['status'] === 'NOT_DELIVERING' && $camps[$id('02')][0]['spu'] === 'P9' && $camps['7600000000009999999'] === [], 'status in each campaign read from the ads list, unknown videos skipped');
@unlink('/tmp/ka_mock_ads.log');
$x = VideoReport::toggle([$id('07')], 'REMOVE', '1880000000000078');
$v = VideoReport::report($shop, 30)['videos'][$id('07')];
$ok(count($x['ok']) === 1 && !$x['bad'] && $v['ex'] === 1 && !$v['out'] && in_array('dot', $v['tags'], true), 'removed from one campaign only, still advised');
$x = VideoReport::toggle([$id('07'), $id('01')], 'REMOVE');
$log = (string) file_get_contents('/tmp/ka_mock_ads.log');
$r = VideoReport::report($shop, 30);
$ok(!$x['bad'] && substr_count($log, 'creative/update') === 2 && str_contains($log, '"spu_id_list":["P9"]') && str_contains($log, '"spu_id_list":["P1"]') && $r['videos'][$id('07')]['out'] && $r['videos'][$id('07')]['tags'] === [] && $r['act']['dot']['n'] === 0 && $r['done']['loai'] === 2, 'removed everywhere, advice done');
$cache('1880000000000078', [$row($id('07'), 'DELIVERING', 'P9')]);
Settings::set('tt_video_idx', '{}');
VideoReport::cron(240);
$ok(VideoReport::report($shop, 30)['videos'][$id('07')]['out'], 'TikTok still showing the old status does not undo the click');
$x = VideoReport::toggle([$id('07'), $id('01'), $id('05')], 'ADD');
$ok($x['done'] === 2 && !$x['bad'] && count($x['skip']) === 1 && in_array('dot', VideoReport::report($shop, 30)['videos'][$id('07')]['tags'], true), 'added back; video never removed is reported');
// TikTok từ chối cả danh sách vì 1 video: các video khác vẫn được loại; chiến dịch đang tắt thì bỏ qua
$db->exec("REPLACE INTO tiktok_video_camps (id, campaign_id, status, spu) VALUES ('{$id('02')}', '1880000000000078', 'NOT_DELIVERING', 'P9'), ('{$id('04')}', '1880000000000078', 'DELIVERING', 'P9'), ('{$id('05')}', '1880000000000078', 'AUTHORIZATION_NEEDED', 'P9')");
$r = VideoReport::report($shop, 30);
$ok($r['videos'][$id('02')]['can'] === 1 && $r['videos'][$id('05')]['can'] === 0, 'videos TikTok would refuse get no button');
$x = VideoReport::toggle([$id('02'), $id('04'), $id('05'), $id('07')], 'REMOVE', '1880000000000078');
$r = VideoReport::report($shop, 30);
$ok($x['done'] === 2 && count($x['bad']) === 1 && str_contains($x['bad'][0], '1 video') && count($x['skip']) === 1 && $r['videos'][$id('02')]['tags'] === [] && $r['act']['hoan']['n'] === 0 && !$r['videos'][$id('04')]['out'], 'one refused video does not block the others: ' . json_encode($x, JSON_UNESCAPED_UNICODE));
VideoReport::toggle([$id('02'), $id('07')], 'ADD');
$ads->exec("UPDATE tiktok_ads_campaigns SET operation_status = 'DISABLE' WHERE campaign_id = '1880000000000078'");
@unlink('/tmp/ka_mock_ads.log');
$r = VideoReport::report($shop, 30);
$ok($r['videos'][$id('02')]['off'] === 'Chiến dịch đã tắt' && $r['act']['hoan']['n'] === 0, 'video of a paused campaign leaves the to-do group');
$x = VideoReport::toggle([$id('02')], 'REMOVE');
$ok($x['done'] === 0 && !$x['bad'] && str_contains($x['skip'][0], 'đang tắt') && !is_file('/tmp/ka_mock_ads.log'), 'paused campaign not called, reason given');
$ads->exec("UPDATE tiktok_ads_campaigns SET operation_status = 'ENABLE' WHERE campaign_id = '1880000000000078'");
$db->exec("DELETE FROM tiktok_video_camps WHERE id IN ('{$id('04')}', '{$id('05')}')");
VideoReport::mark($shop, [$id('07')], true);
VideoReport::mark($shop, [$id('07')], null, 'chờ bản mới');
$r = VideoReport::report($shop, 30);
$ok($r['videos'][$id('07')]['hide'] && $r['videos'][$id('07')]['note'] === 'chờ bản mới' && $r['act']['dot']['n'] === 0 && $r['done']['an'] === 1, 'hidden from advice, note kept');
VideoReport::mark($shop, [$id('07')], false);
$ok(VideoReport::report($shop, 30)['videos'][$id('07')]['note'] === 'chờ bản mới' && VideoReport::report($shop, 30)['act']['dot']['n'] === 1, 'shown again, note stays');
$db->exec("UPDATE tiktok_video_camps SET status = '', acted_at = 0");
$ads->exec("DELETE FROM tiktok_ads_cache WHERE campaign_id = '1880000000000078'");
// Số lấy theo cách tính cũ (bản lưu cũ): vừa cập nhật là lấy lại, dù chưa tới giờ
$old = VideoReport::state($shop);
Settings::set('tt_video_' . $shop, json_encode(['v' => 1] + $old));
$db->exec("UPDATE tiktok_video_perf SET gmv = 1 WHERE shop_id = '$shop'");
VideoReport::cron(240);
$ok(VideoReport::report($shop, 30)['videos'][$id('01')]['gmv'] === 6000000.0 && VideoReport::report($shop, 7)['sum']['gmv'] > 100000, 'numbers saved by an older version are fetched again at once');
// Canh video mới: video chưa có đơn vẫn thấy, mỗi video chỉ báo 1 lần
$db->exec("DELETE FROM ka_settings WHERE k LIKE 'tt_video_canh_%'");
$bell = static fn (): int => (int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE 'Canh thử%'");
$db->exec("DELETE FROM ka_notifications WHERE body LIKE 'Canh thử%'");
$log = NewVideos::cron(true, ['P9' => 'Canh thử A', 'P1' => 'Canh thử B']);
$a = NewVideos::state('P9');
$b = NewVideos::state('P1');
$ok(array_keys($a['videos']) === [7590000000000000001] && $a['videos'][7590000000000000001]['user'] === 'qp.official' && $a['ads_err'] === '', 'new ad-account video without orders is found: ' . implode(' | ', $log));
$ok(isset($b['videos'][7600000000000000006]) && count($b['videos']) === 6, 'KOC video with no sales is found');
$ok($bell() === 2, 'owner is told once per product');
$ok(str_contains(implode(NewVideos::cron(true, ['P9' => 'Canh thử A'])), 'mới 0') && $bell() === 2 && NewVideos::cron(false, ['P9' => 'Canh thử A']) === [], 'same video is not announced again, and not asked before it is due');
// Canh tiền quảng cáo: chi từ 1 triệu mà ROI dưới 4 thì báo 1 lần trong ngày
$db->exec("DELETE FROM ka_settings WHERE k = 'tt_ads_canh_chi'");
$db->exec("DELETE FROM ka_notifications WHERE body LIKE '%Canh chi %'");
foreach ([['1880000000000091', 'Canh chi lỗ', 2000000, 3000000], ['1880000000000092', 'Canh chi lãi', 2000000, 20000000], ['1880000000000093', 'Canh chi ít', 500000, 0]] as [$c, $n, $cost, $rev]) {
    $ads->exec("REPLACE INTO tiktok_ads_campaigns (campaign_id, advertiser_id, campaign_name, promotion_type, operation_status) VALUES ('$c', 'VR1', '$n', 'PRODUCT_GMV_MAX', 'ENABLE')");
    $ads->exec("REPLACE INTO tiktok_ads_hourly (campaign_id, stat_hour, advertiser_id, cost, revenue, orders) VALUES ('$c', '" . date('Y-m-d') . " 00:00:00', 'VR1', $cost, $rev, 1)");
}
$log = [...TikTokAds::guardCron(), ...TikTokAds::guardCron()];
$got = array_column(Records::query("SELECT body FROM ka_notifications WHERE body LIKE '%Canh chi %'"), 'body');
$ok(count($got) === 1 && str_contains($got[0], 'Canh chi lỗ') && str_contains($got[0], '1,5'), 'only the campaign that spends a lot with low ROI is reported, once: ' . implode(' | ', [...$got, ...$log]));
$ads->exec("DELETE FROM tiktok_ads_campaigns WHERE campaign_id IN ('1880000000000091', '1880000000000092', '1880000000000093')");
$ads->exec("DELETE FROM tiktok_ads_hourly WHERE campaign_id IN ('1880000000000091', '1880000000000092', '1880000000000093')");
echo $fail ? "FAIL\n" : "ALL OK\n";
exit($fail ? 1 : 0);

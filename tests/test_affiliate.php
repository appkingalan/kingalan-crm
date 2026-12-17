<?php
// Kiểm thử đồng bộ TikTok Shop Affiliate (creator KOL/KOC) với máy chủ giả tests/mock_tiktok_shop.php + trang ?p=kol-koc.
require __DIR__ . '/../app/bootstrap.php';
$_ENV['TIKTOK_API_HOST'] = 'http://127.0.0.1:8092';
$_ENV['TIKTOK_APP_KEY'] = 'k';
$_ENV['TIKTOK_APP_SECRET'] = 's';
$fails = 0;
$_SESSION = ['user' => ['username' => 'tester', 'name' => 'Tester', 'role' => '', 'initials' => 'T']];
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$db = TikTokAffiliate::db();
$db->exec("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('AF', 'cph', 'Shop affiliate', 'fin-tok', 'r', " . (time() + 7 * 86400) . ")");
TikTokCreators::db();
foreach (['tiktok_aff_orders', 'tiktok_aff_samples', 'tiktok_aff_targets', 'tiktok_aff_state', 'tiktok_aff_convs', 'tiktok_aff_msgs', 'tiktok_aff_products'] as $t) { $db->exec("DELETE FROM $t WHERE shop_id = 'AF'"); }
$db->exec('DELETE FROM tiktok_aff_creators');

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
$ok($smp['total'] === 3 && ($smp['counts']['PENDING'] ?? 0) === 2 && (float) $sa1['rate'] === 20.0 && (int) $sa1['followers'] === 15200 && (float) $sa1['creator_gmv'] === 35000000.0, 'samples stored (rate 0.2 => 20%)');
$ok(count(TikTokAffiliate::targets()) === 1 && TikTokAffiliate::targets()[0]['invited'] == 12, 'target collaborations stored');
// Chạy lại: không nhân đôi dòng
TikTokAffiliate::sync(TikTokShop::shop('AF'), time() + 60);
$ok((int) $db->query("SELECT COUNT(*) FROM tiktok_aff_orders WHERE shop_id = 'AF'")->fetchColumn() === 3, 'resync does not duplicate');
$ok(TikTokAffiliate::state('AF')['job'] === [], 'recent window job finished');

// Hộp thư, hồ sơ creator, ảnh, sản phẩm (chạy cùng lượt đồng bộ)
$cv = $db->query("SELECT * FROM tiktok_aff_convs WHERE shop_id = 'AF' AND id = 'CV1'")->fetch();
$ok($cv && (int) $cv['unread'] === 2 && $cv['username'] === 'meo.review' && (int) $cv['last_from_creator'] === 1 && str_contains($cv['last_text'], 'gửi mẫu'), 'conversation + last message from creator');
$msgs = TikTokCreators::messages('AF', 'CV1');
$ok(count($msgs) === 3 && $msgs[0]['id'] === 'M1' && !(int) $msgs[0]['from_creator'] && (int) $msgs[2]['from_creator'] === 1, 'messages stored oldest first, sender detected');
$ok(str_contains(TikTokCreators::preview('PRODUCT_CARD', '{"product_id":"AFP1"}'), 'Nước tẩy trang'), 'product card shows product title');
$ic = TikTokCreators::inboxCounts();
$ok($ic['total'] === 2 && $ic['unread_convs'] === 1 && $ic['unreplied'] === 1, 'inbox counts');
$pl = TikTokCreators::profiles(['beauty.linh', 'meo.review']);
$ok(($pl['beauty.linh']['followers'] ?? null) == 250000 && ($pl['beauty.linh']['mcn'] ?? '') === 'MCN Sao' && (float) $pl['beauty.linh']['gmv30'] === 1500000000.0 && ($pl['beauty.linh']['open_id'] ?? '') === 'OPEN-LINH', 'creator profile from marketplace (exact username match)');
$ok(($pl['meo.review']['nickname'] ?? '') === 'Mèo Review' && ($pl['meo.review']['followers'] ?? null) == 15200, 'creator profile from sample application');
$ok(($pl['meo.review']['avatar_file'] ?? '') !== '' && is_file(Records::uploadDir() . '/' . $pl['meo.review']['avatar_file']) && TikTokCreators::avatar($pl['meo.review']) !== '', 'avatar downloaded to server');
$pr = TikTokCreators::products();
$ok(count($pr) === 1 && (float) $pr[0]['rate'] === 15.0 && (float) $pr[0]['comm_amount'] === 18000.0, 'open collaboration products');
$ok((int) $pr[0]['showcase'] === 15 && (int) $pr[0]['content_creators'] === 10 && (int) $pr[0]['inventory'] === 1274, 'own open collaborations: showcase, content creators, stock');
TikTokCreators::send('AF', 'CV1', 'Dạ shop gửi mẫu hôm nay ạ');
$sent = $db->query("SELECT * FROM tiktok_aff_msgs WHERE shop_id = 'AF' AND id = 'SENT1'")->fetch();
$ok($sent && !(int) $sent['from_creator'] && str_contains((string) $sent['content'], 'shop gửi mẫu'), 'send message stored');
try { TikTokCreators::send('AF', 'CV1', '   '); $ok(false, 'empty message refused'); } catch (TikTokShopError $e) { $ok(true, 'empty message refused'); }
TikTokCreators::markRead('AF', 'CV1');
$ok((int) TikTokCreators::conversation('CV1')['unread'] === 0, 'mark read');
try { TikTokCreators::review('AF', 'SA1', false, ''); $ok(false, 'reject needs reason'); } catch (TikTokShopError $e) { $ok(true, 'reject needs reason'); }
TikTokCreators::review('AF', 'SA1', true);
$ok($db->query("SELECT status FROM tiktok_aff_samples WHERE id = 'SA1'")->fetchColumn() === 'AWAITING_SHIPMENT', 'approve sample');
// TikTok báo 98001004 (yêu cầu không còn chờ duyệt) => bỏ khỏi danh sách chờ, báo dễ hiểu, đồng bộ lại
$db->exec("INSERT INTO tiktok_aff_samples (shop_id, id, status, creator) VALUES ('AF', 'SA8', 'PENDING', 'old.kol'), ('AF', 'SA9', 'PENDING', 'gone.kol')");
TikTokAffiliate::markNotPending('AF', 'SA8');
$ok($db->query("SELECT status FROM tiktok_aff_samples WHERE id = 'SA8'")->fetchColumn() === 'NOT_PENDING' && TikTokAffiliate::state('AF')['samples_at'] === 0, 'state conflict: sample leaves pending list, resync scheduled');
$ok(str_contains(TikTokAffiliate::friendly('TikTok Shop báo lỗi 98001004: State Conflict.', 'samples'), 'không còn ở trạng thái Chờ duyệt'), 'state conflict explained');
TikTokAffiliate::sync(TikTokShop::shop('AF'), time() + 60);
$ok($db->query("SELECT status FROM tiktok_aff_samples WHERE id = 'SA9'")->fetchColumn() === 'NOT_PENDING' && $db->query("SELECT status FROM tiktok_aff_samples WHERE id = 'SA3'")->fetchColumn() === 'PENDING', 'pending rows TikTok no longer returns are cleared after full sync');
$ok($db->query("SELECT status FROM tiktok_aff_samples WHERE id = 'SA1'")->fetchColumn() === 'PENDING', 'resync restores real status');
TikTokCreators::review('AF', 'SA1', true);
$db->exec("DELETE FROM tiktok_aff_samples WHERE id IN ('SA8', 'SA9')");
// Duyệt xong tự nhắn cảm ơn + xin Zalo (1 lần / yêu cầu); creator chưa có hội thoại => tự mở hội thoại mới
$ok(TikTokCreators::sendThanks('AF', 'SA1') === 'meo.review', 'thanks message sent after approval');
$th = $db->query("SELECT content FROM tiktok_aff_msgs WHERE shop_id = 'AF' AND conv_id = 'CV1' AND content LIKE '%Zalo%'")->fetchColumn();
$ok($th !== false && str_contains((string) $th, 'Chân thành cảm ơn') && (int) $db->query("SELECT thanks_at FROM tiktok_aff_samples WHERE id = 'SA1'")->fetchColumn() > 0, 'thanks text stored + sample marked');
$ok(TikTokCreators::sendThanks('AF', 'SA1') === '', 'thanks not sent twice');
TikTokCreators::upsertCreator('tap.kol', ['open_id' => 'OPEN-TAP']);
$ok(TikTokCreators::openConversation('AF', 'tap.kol') === 'CV9' && TikTokCreators::openConversation('AF', 'tap.kol') === 'CV9', 'new conversation opened with creator_id, then reused');
$db->exec("DELETE FROM tiktok_aff_convs WHERE shop_id = 'AF' AND id = 'CV9'"); // trả lại như cũ cho các test sau
Settings::set('kol_mau_tin', '');
$db->exec("UPDATE tiktok_aff_samples SET thanks_at = 0 WHERE id = 'SA1'");
$ok(TikTokCreators::sendThanks('AF', 'SA1') === '', 'empty template = auto message off');
Settings::set('kol_mau_tin', TikTokCreators::THANKS_DEFAULT);
// Duyệt trên TikTok Seller Center (không qua CRM) => lượt đồng bộ tự nhắn cảm ơn
$db->exec("UPDATE tiktok_aff_samples SET thanks_at = 0, approved_at = UNIX_TIMESTAMP() WHERE id = 'SA1'");
$ok(TikTokCreators::autoThanks('AF', time() + 60) === 1 && (int) $db->query("SELECT thanks_at FROM tiktok_aff_samples WHERE id = 'SA1'")->fetchColumn() > 1, 'approved on TikTok: thanks sent by sync');
$ok(TikTokCreators::autoThanks('AF', time() + 60) === 0, 'auto thanks only once');
$db->exec("UPDATE tiktok_aff_samples SET thanks_at = UNIX_TIMESTAMP() WHERE id = 'SA1'");
// SĐT / email creator nhắn => lên danh sách
$fc = TikTokCreators::findContacts('Zalo em nè: 090.123.4567, mail Linh.B@gmail.com, đơn 5760123456789012');
$ok($fc['phone'] === '0901234567' && $fc['email'] === 'linh.b@gmail.com', 'phone + email found in text');
$ok(TikTokCreators::findContacts('+84 912 345 678')['phone'] === '0912345678' && TikTokCreators::findContacts('mã đơn 57601234567890')['phone'] === '', 'phone +84 normalized, long order ids ignored');
$db->exec("INSERT INTO tiktok_aff_msgs (shop_id, id, conv_id, idx, type, content, sender_id, from_creator, create_time) VALUES ('AF', 'MZ', 'CV1', 9, 'TEXT', '{\"content\":\"sdt zalo em 0987 654 321 nha shop\"}', 'IM-MEO', 1, UNIX_TIMESTAMP())");
$ok(TikTokCreators::scanContacts() >= 1 && (TikTokCreators::profiles(['meo.review'])['meo.review']['phone'] ?? '') === '0987654321', 'creator phone saved from inbox');

// Hàng gửi mẫu (ngày giờ + số lượng từ đơn mẫu TikTok) và Công việc mỗi ngày
$sa2 = $db->query("SELECT * FROM tiktok_aff_samples WHERE id = 'SA2'")->fetch();
$ok((int) $sa2['ord_qty'] === 2 && abs((int) $sa2['rts_time'] - (time() - 7200)) < 120 && (int) $sa2['collect_time'] > 0 && $sa2['ord_status'] === 'IN_TRANSIT' && str_contains((string) $sa2['raw_json'], 'SO2'), 'sample order: qty 2, ship time, raw kept');
$sh = TikTokAffiliate::shipments(time() - 86400, time() + 60);
$ok($sh['total'] === 1 && $sh['sum']['qty'] === 2 && $sh['sum']['creators'] === 1 && $sh['rows'][0]['id'] === 'SA2' && (int) $sh['rows'][0]['qty'] === 2 && $sh['sum']['delivered'] === 0, 'shipments list + totals');
$ok(TikTokAffiliate::shipments(time() - 86400, time() + 60, 'VN123')['total'] === 1 && TikTokAffiliate::shipments(time() - 86400, time() + 60, 'khong-co')['total'] === 0
    && TikTokAffiliate::shipments(time() - 86400, time() + 60, '', 'da-nhan')['total'] === 0, 'shipments search / delivery filter');
$ser = TikTokAffiliate::shipSeries(strtotime('today') - 6 * 86400, strtotime('tomorrow'));
$ok(count($ser['keys']) === 7 && array_sum($ser['qty']) === ((int) $sa2['rts_time'] >= strtotime('today') - 6 * 86400 ? 2 : 0), 'ship series by day');
$rq = TikTokAffiliate::realQty(1, 'Combo 2 hộp 80 miếng', '');
$ok($rq['units'] === 2 && $rq['unit'] === 'hộp' && $rq['pieces'] === 160 && TikTokAffiliate::realQty(1, '', 'Nước tẩy trang Chai 300ml')['text'] === '1 chai'
    && TikTokAffiliate::realQty(3, 'Mặc định', 'Kem')['text'] === '3 sp', 'real quantity from SKU / product name');
$wk = TikTokAffiliate::work(time() - 86400, time() + 60);
$ok($wk['approved'] === 1 && ($wk['staff']['tester']['approved'] ?? 0) === 1 && $wk['shipped'] === 1 && $wk['ship_qty'] === 2 && $wk['ship_units'] === '2 gói' && $wk['ship_pieces'] === '300 miếng', 'daily work: approvals by staff, samples shipped');
$ok($wk['replies'] === 3 && $wk['reply_convs'] === 2 && ($wk['staff']['tester']['replies'] ?? 0) === 1 && ($wk['staff']['']['replies'] ?? 0) === 2, 'daily work: replies (CRM by staff, rest on TikTok)');
// Trạng thái đổi khi đồng bộ (duyệt trên TikTok) => ghi giờ duyệt
$db->exec("UPDATE tiktok_aff_samples SET status = 'PENDING', approved_at = 0 WHERE id = 'SA2'");
$db->exec("UPDATE tiktok_aff_state SET samples_at = 0 WHERE shop_id = 'AF'");
TikTokAffiliate::sync(TikTokShop::shop('AF'), time() + 60);
$db->exec("UPDATE tiktok_aff_samples SET status = 'AWAITING_SHIPMENT' WHERE id = 'SA1'"); // máy giả luôn trả SA1 Chờ duyệt: giữ kết quả đã duyệt ở trên
$sa2 = $db->query("SELECT * FROM tiktok_aff_samples WHERE id = 'SA2'")->fetch();
$ok($sa2['status'] === 'COMPLETED' && (int) $sa2['approved_at'] > time() - 120 && (int) $sa2['shipped_at'] > time() - 120 && $sa2['approved_by'] === '', 'status change on sync stamps approve / ship time');

// Danh sách creator đang hợp tác (trang ?p=hoa-hong)
$cl = TikTokAffiliate::collabs(strtotime('today') - 29 * 86400, time() + 60);
$byU = array_column($cl['rows'], null, 'creator');
$bl = $byU['beauty.linh'] ?? null;
$ok($cl['all'] === 2 && $bl && (float) $bl['gmv'] === 339000.0 && (float) $bl['comm'] === round(240000 * 0.155) + 20000.0 && (float) $bl['paid'] === 20000.0
    && abs((float) $bl['rate'] - 15.5) < 0.01 && $bl['state'] === 'ban' && (int) $bl['orders'] === 2 && $bl['days'] >= 1, 'collab list: rate, commission, paid, GMV, state');
$mr = $byU['meo.review'] ?? null;
$ok($mr && (int) $mr['ret'] === 1 && (float) $mr['gmv'] === 0.0 && (int) $mr['samples'] === 1, 'collab list: returned order not counted, approved sample counted');
$ok(TikTokAffiliate::collabs(0, time() + 60, 'meo')['total'] === 1 && TikTokAffiliate::collabs(0, time() + 60, '', 'ban')['total'] === 2
    && TikTokAffiliate::collabs(0, time() + 60, '', '', 'creator', 'asc')['rows'][0]['creator'] === 'beauty.linh', 'collab list: search / status / sort');
$ok(TikTokAffiliate::duration(45) === '1 tháng 15 ngày' && TikTokAffiliate::duration(7) === '7 ngày' && TikTokAffiliate::duration(400) === '1 năm 1 tháng', 'duration text');
$_GET = ['p' => 'hoa-hong'];
$info = ['tables' => [['cols' => ['KOL/KOC'], 'rows' => [['Booking X']], 'links' => [], 'empty' => '']], 'period' => ['key' => '90', 'label' => '90 ngày']];
ob_start(); (static function () use ($info) { $user = []; include __DIR__ . '/../app/views/pages/hoa-hong.php'; })(); $html = (string) ob_get_clean();
$ok(str_contains($html, 'Creator đang hợp tác') && str_contains($html, '@beauty.linh') && str_contains($html, '15,5%') && str_contains($html, '57.200 đ')
    && str_contains($html, 'Đang bán') && str_contains($html, 'Gửi thêm mẫu SP khác') && str_contains($html, 'Booking X') && !str_contains($html, 'Chưa đọc được dữ liệu'), 'page hoa-hong shows collab list + bookings + next action');

// Trang ?p=kol-koc hiển thị số thật (render view trực tiếp, trong hàm riêng để không đè biến của test)
$render = static function (array $get): string {
    $_GET = $get;
    $info = []; $user = [];
    ob_start();
    include __DIR__ . '/../app/views/pages/kol-koc.php';
    return (string) ob_get_clean();
};
foreach (['', 'don', 'noi-dung', 'mau', 'gui-mau', 'cong-viec', 'tin-nhan', 'san-pham'] as $tab) {
    $html = $render(['p' => 'kol-koc', 'tab' => $tab]);
    $need = ['' => 'beauty.linh', 'don' => 'AO1', 'noi-dung' => '/video/7400000000000000001', 'mau' => 'Mèo Review', 'gui-mau' => 'VN123', 'cong-viec' => 'Trên TikTok Seller Center', 'tin-nhan' => 'meo.review', 'san-pham' => 'Nước tẩy trang Q.P 300ml'][$tab];
    $ok(str_contains($html, $need) && !str_contains($html, 'Chưa đọc được dữ liệu'), "page tab '$tab' shows real data");
}
$sa2 = $db->query("SELECT rts_time FROM tiktok_aff_samples WHERE id = 'SA2'")->fetch();
$html = $render(['p' => 'kol-koc', 'tab' => 'cong-viec', 'ngay' => date('Y-m-d', (int) $sa2['rts_time'])]);
$ok(str_contains($html, 'gửi cho ai, bao nhiêu') && str_contains($html, '@beauty.linh') && str_contains($html, '2 gói') && str_contains($html, '= 300 miếng (2 × 150)') && str_contains($html, 'VĐ VN123')
    && str_contains($html, 'Duyệt / từ chối mẫu') && str_contains($html, 'Xem hội thoại') && str_contains($html, '#ct-gui'), 'daily work detail: who got samples, real quantity, replies, reviews');
$html = $render(['p' => 'kol-koc', 'tab' => 'tin-nhan', 'c' => 'CV1']);
$ok(str_contains($html, 'Shop gửi mẫu giúp em nhé') && str_contains($html, 'name="text"') && str_contains($html, 'gửi từ CRM bởi tester'), 'conversation view with reply box');
$html = $render(['p' => 'kol-koc']);
$ok(str_contains($html, 'Các mục cần lưu ý') && str_contains($html, 'kol-anh') && str_contains($html, 'Hàng mẫu đã gửi hôm nay') && str_contains($html, 'Tin nhắn đã trả lời hôm nay'), 'need-attention row + avatars + today work cards');
$html = $render(['p' => 'kol-koc', 'creator' => 'beauty.linh']);
$ok(str_contains($html, '250.000') && str_contains($html, 'MCN Sao'), 'creator profile card');
$a = TikTokAffiliate::creators(['from' => 0, 'to' => time() + 86400], 'gmv', 1, 20, 'asc')['rows'];
$d = TikTokAffiliate::creators(['from' => 0, 'to' => time() + 86400], 'gmv', 1, 20, 'desc')['rows'];
$ok(count($a) > 1 && (float) $a[0]['gmv'] <= (float) end($a)['gmv'] && $a[0]['creator'] === end($d)['creator'], 'creator table sorts both ways');
$sf = TikTokAffiliate::samples('', '', 1, 20, 'followers', 'desc')['rows'];
$ok(($sf[0]['id'] ?? '') === 'SA1', 'samples sort by follower');
$html = $render(['p' => 'kol-koc', 'tab' => 'mau', 'xep' => 'followers', 'chieu' => 'giam']);
$ok(str_contains($html, 'Follower ▼') && str_contains($html, 'chieu=tang'), 'sortable headers with direction');
$html = $render(['p' => 'kol-koc', 'creator' => 'meo.review']);
$ok(str_contains($html, 'Yêu cầu mẫu thử của creator') && str_contains($html, 'Tin nhắn với creator') && str_contains($html, 'Mở hội thoại') && str_contains($html, 'Video &amp; live ra đơn cho shop'), 'creator detail: samples, chat, content');
$html = $render(['p' => 'kol-koc', 'creator' => 'tap.kol']);
$ok(str_contains($html, 'chưa bán đơn nào cho shop') && str_contains($html, 'Qua agency Agency ABC') && str_contains($html, 'chưa nhắn tin'), 'creator without orders explained');
$html = $render(['p' => 'kol-koc', 'creator' => 'meo.review', 'tab' => 'don']);
$ok(str_contains($html, 'AO3') && !str_contains($html, 'AO1') && str_contains($html, 'Thêm vào danh sách KOL'), 'creator detail filters orders');
$f = TikTokAffiliate::friendly("TikTok Shop báo lỗi 16022020: Permission Denied. You are not allowed to operate this 'agency sample request' — App chưa được cấp quyền API này: vào partner...", 'samples');
$ok(str_contains($f, 'Affiliate Center') && !str_contains($f, 'Finance Information'), 'agency-only sample review explained');
$html = $render(['p' => 'kol-koc', 'tab' => 'mau']);
$ok(str_contains($html, '0987 654 321') && str_contains($html, 'Tin nhắn tự gửi khi duyệt mẫu') && str_contains($html, 'Đã tự nhắn cảm ơn'), 'samples list shows phone, auto-message box');
$html = $render(['p' => 'kol-koc', 'tab' => 'mau', 'lh' => '1']);
$ok(str_contains($html, 'meo.review') && !str_contains($html, '@tap.kol') && str_contains($html, 'Có SĐT / Zalo (1)'), 'samples filter: only creators with phone');
$html = $render(['p' => 'kol-koc', 'lh' => '1']);
$ok(str_contains($html, 'Có SĐT / Zalo') && !str_contains($html, '@beauty.linh'), 'creator list filter: only creators with phone');
Records::pdo()->exec("INSERT INTO ka_kols (name, platform, handle, phone) VALUES ('Linh', 'TikTok', 'https://www.tiktok.com/@beauty.linh', '0912 000 111')");
$ok(TikTokCreators::importKolContacts() === 1 && (TikTokCreators::profiles(['beauty.linh'])['beauty.linh']['phone'] ?? '') === '0912000111', 'phone from internal KOL list copied under creator');
Records::pdo()->exec("DELETE FROM ka_kols WHERE handle LIKE '%beauty.linh%'");
$html = $render(['p' => 'kol-koc', 'tab' => 'mau']);
$ok(str_contains($html, 'Duyệt trên TikTok') && str_contains($html, 'Qua agency Agency ABC'), 'agency sample: TikTok link instead of buttons');
try { TikTokCreators::review('AF', 'SA3', true); $ok(false, 'agency review refused'); } catch (TikTokShopError $e) { $ok(str_contains($e->getMessage(), '16022020'), 'agency review refused'); }

// Tìm KOC đúng ngành bông tẩy trang + mời làm affiliate (KocFinder)
$db->exec("DELETE FROM tiktok_products WHERE shop_id = 'AF'");
$db->exec("INSERT INTO tiktok_products (shop_id, sku_id, product_id, title, seller_sku, product_status, price, stock) VALUES
    ('AF', 'BK1', 'BTT1', 'Bông Tẩy Trang Q.P Gói 150 Miếng', 'BTT-150', 'ACTIVATE', 29000, 500),
    ('AF', 'BK2', 'SRM1', 'Sữa rửa mặt Q.P 100ml', 'SRM-100', 'ACTIVATE', 89000, 80),
    ('AF', 'BK3', 'OLD1', 'Bông tẩy trang cũ', 'OLD', 'DELETED', 10000, 0)");
Settings::set('kol_tim_nganh', '');
KocFinder::db()->exec('DELETE FROM tiktok_aff_invites');
$fr = KocFinder::search(TikTokShop::shop('AF'), ['nganh' => 'dung', 'moi90' => true]);
$ok($fr['niche']['parent'] === '601450' && $fr['niche']['child'] === '848648' && $fr['niche']['child_name'] === 'Chăm sóc da mặt', 'niche category from cotton pad product');
$ok(array_column($fr['rows'], 'username') === ['bong.koc', 'skin.mai'] && $fr['next'] === 'n2' && $fr['key'] === 'SK1', 'exact niche search (child category) + paging token');
$pb = TikTokCreators::profiles(['bong.koc'])['bong.koc'] ?? [];
$ok(($pb['open_id'] ?? '') === 'OPEN-BONG' && (int) $pb['followers'] === 45000 && (float) $pb['gmv30'] === 85000000.0, 'found creators saved with open_id');
$wide = KocFinder::search(TikTokShop::shop('AF'), ['nganh' => 'rong', 'moi90' => true]);
$ok(count($wide['rows']) === 3, 'wider search = whole parent category');
$p2 = KocFinder::search(TikTokShop::shop('AF'), ['nganh' => 'dung', 'moi90' => true], 'SK1', 'n2');
$ok(array_column($p2['rows'], 'username') === ['da.dep.page2'] && $p2['next'] === '', 'page 2 uses search_key');
$pr = KocFinder::products();
$ok(count($pr) === 2 && $pr[0]['product_id'] === 'BTT1' && $pr[0]['niche'] && !$pr[1]['niche'], 'invite products: active only, cotton pad pre-selected');
try { KocFinder::invite('AF', ['bong.koc'], ['BTT1'], 15, 30, 'Mời', '', '', true, false); $ok(false, 'contact required'); } catch (TikTokShopError $e) { $ok(str_contains($e->getMessage(), 'SĐT hoặc email'), 'contact required'); }
$iv = KocFinder::invite('AF', ['@bong.koc', 'skin.mai'], ['BTT1', 'SRM1'], 17.5, 30, 'Mời bạn bán bông tẩy trang', '0901234567', '', true, false);
$sent = json_decode((string) @file_get_contents(sys_get_temp_dir() . '/ka_mock_invite.json'), true) ?: [];
$ok($iv['sent'] === ['bong.koc', 'skin.mai'] && $iv['ids'] === ['TCNEW2'] && $sent['creator_user_open_ids'] === ['OPEN-BONG', 'OPEN-MAI']
    && $sent['products'][0]['target_commission_rate'] === 1750 && $sent['seller_contact_info'] === ['phone_number' => '0901234567'] && $sent['free_sample_rule']['has_free_sample'] === true, 'invite sent to TikTok (17.5% => 1750)');
$ok(count(KocFinder::recent()) === 2 && Settings::get('kol_moi_sdt') === '0901234567' && Settings::get('kol_moi_hh') === '17.5', 'invites recorded, defaults remembered');
$again = KocFinder::search(TikTokShop::shop('AF'), ['nganh' => 'dung', 'moi90' => true]);
$ok($again['rows'][0]['invited_at'] > 0 && $again['rows'][0]['invited_by'] === 'tester', 'search marks invited creators');
try { KocFinder::invite('AF', ['son.moi.ha'], ['BTT1'], 15, 30, '', '0901234567', '', false, false); $ok(false, 'quota error'); } catch (TikTokShopError $e) { $ok(str_contains(KocFinder::friendly($e->getMessage()), 'Hết lượt mời'), 'quota error explained'); }
// Nhà sáng tạo TikTok gợi ý (mời hàng loạt), chỉ giữ ngành mỹ phẩm / làm đẹp
$rc = KocFinder::recommend(TikTokShop::shop('AF'), '', 'OVERALL', true);
$ok($rc['product_id'] === 'BTT1' && array_column($rc['rows'], 'username') === ['goi.y.da', 'goi.y.son', 'bong.koc'] && $rc['total'] === 4 && $rc['next'] === 'r2' && $rc['key'] === 'RK1', 'recommended creators for cotton pad, beauty only');
$gd = $rc['rows'][0];
$ok($gd['reason'] === 'Follower hay mua sản phẩm tẩy trang' && $gd['female'] === 82 && $gd['units'] === 1800 && (int) $gd['avg_video_views'] === 7600 && $gd['open_id'] === 'OPEN-GYD' && $rc['rows'][2]['invited_at'] > 0, 'recommended creator details saved');
$ok(count(KocFinder::recommend(TikTokShop::shop('AF'), 'BTT1', 'CONTENT', false)['rows']) === 4, 'beauty filter can be turned off');
$ok(array_column(KocFinder::recommend(TikTokShop::shop('AF'), 'BTT1', 'OVERALL', true, 'RK1', 'r2')['rows'], 'username') === ['goi.y.p2'], 'recommendation page 2 uses recommend_key');
$qt = KocFinder::quota(TikTokShop::shop('AF'));
$ok($qt && $qt['left'] === 180 && $qt['sum'] === 300, 'outreach quota');
$html = $render(['p' => 'kol-koc', 'tab' => 'tim']);
$ok(str_contains($html, 'Nhà sáng tạo TikTok gợi ý') && str_contains($html, '@goi.y.da') && !str_contains($html, '@goi.y.bep') && !str_contains($html, 'name="u[]" value="bong.koc"')
    && str_contains($html, 'Chọn tất cả 2 để mời') && str_contains($html, 'còn <b>180</b>') && str_contains($html, 'ẩn 1 creator'), 'suggested tab: beauty only, invited hidden, select all, quota');
$ok(str_contains($html, "kocOne('goi.y.da')") && str_contains($html, 'name="nhan" value="goi.y.da"') && str_contains($html, 'Mời hợp tác các creator đã chọn'), 'per-row invite + message buttons, sticky bar');
$ok(substr_count($html, 'class="koc-sort"') === 5 && str_contains($html, 'data-v="32000"') && str_contains($html, 'data-v="42000000"') && str_contains($html, 'data-v="1800"'), 'suggested table sortable (follower, GMV, views, sold)');
$ok(!KocFinder::isBeauty([['id' => '1', 'name' => 'Home Supplies'], ['id' => '2', 'name' => 'Beauty & Personal Care']]) && KocFinder::isBeauty([['id' => '2', 'name' => 'Beauty & Personal Care'], ['id' => '1', 'name' => 'Home Supplies']]), 'beauty = main category only');
$html = $render(['p' => 'kol-koc', 'tab' => 'tim', 'che' => 'loc']);
$ok(str_contains($html, 'Tìm KOC &amp; mời') && str_contains($html, '@bong.koc') && str_contains($html, 'Đúng ngành: Chăm sóc da mặt') && str_contains($html, 'Gửi lời mời cho creator đã chọn')
    && str_contains($html, 'Đã mời') && str_contains($html, 'Trang sau') && str_contains($html, 'Lời mời đã gửi từ CRM'), 'find tab renders results + invite form');
$db->exec("DELETE FROM tiktok_products WHERE shop_id = 'AF'");

// Thiếu quyền Affiliate => ghi lỗi dễ hiểu, không ném lỗi ra ngoài
$db->exec("UPDATE tiktok_shops SET access_token = 'noscope' WHERE shop_id = 'AF'");
$db->exec("DELETE FROM tiktok_aff_state WHERE shop_id = 'AF'");
$r = TikTokAffiliate::sync(TikTokShop::shop('AF'), time() + 60);
$e = TikTokAffiliate::state('AF')['errors'];
$ok(!$r['done'] && str_contains($e['orders'] ?? '', 'quyền Affiliate') && str_contains($e['orders'] ?? '', 'Kết nối thêm shop'), 'missing scope explained');
$ok(in_array($e['orders'], TikTokAffiliate::status()['errors'], true), 'status exposes error to page');

// Phiên LIVE TikTok (Studio Live KA)
$db->exec("UPDATE tiktok_shops SET access_token = 'fin-tok' WHERE shop_id = 'AF'");
Settings::set('tt_live_ver', '');
Settings::set('tt_live_at', '0');
$db->exec('DROP TABLE IF EXISTS tiktok_lives');
$lr = TikTokLive::sync(true);
$lv = $db->query("SELECT * FROM tiktok_lives WHERE shop_id = 'AF' ORDER BY id")->fetchAll();
$ok(count($lv) === 2 && (float) $lv[0]['gmv'] === 3200000.0 && (int) $lv[0]['viewers'] === 1800 && (int) $lv[0]['avg_view_sec'] === 52 && Settings::get('tt_live_ver') === '202609', 'live sessions synced (old API version falls back): ' . $lr);
$ok(TikTokLive::shiftOf((int) $lv[0]['start_time'], [['ten' => 'Ca 3', 'tu' => 19, 'den' => 23]]) === 'Ca 3' && TikTokLive::shiftOf(strtotime('today 23:30'), []) === 'Ca đêm sale', 'live session mapped to shift');
$ok(str_contains(TikTokLive::explain('TikTok Shop báo lỗi 105005: Access denied, scope not authorized'), 'data.shop_analytics.public.read'), 'missing scope explained with exact permission');
$ok(TikTokLive::sync() === null, 'live sync waits 2 hours between runs');
foreach (['tiktok_aff_orders', 'tiktok_aff_samples', 'tiktok_aff_targets', 'tiktok_aff_state', 'tiktok_aff_convs', 'tiktok_aff_msgs', 'tiktok_aff_products', 'tiktok_shops'] as $t) { $db->exec("DELETE FROM $t WHERE shop_id = 'AF'"); }
echo $fails ? "FAILS: $fails\n" : "AFFILIATE OK\n";
exit($fails ? 1 : 0);

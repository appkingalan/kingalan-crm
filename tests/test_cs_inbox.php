<?php
// Kiểm thử hộp thư khách hàng (TikTok Shop / Shopee / Facebook) với máy chủ giả + trang ?p=tin-nhan-kh.
require __DIR__ . '/../app/bootstrap.php';
$_ENV['TIKTOK_API_HOST'] = 'http://127.0.0.1:8092';
$_ENV['TIKTOK_APP_KEY'] = 'k';
$_ENV['TIKTOK_APP_SECRET'] = 's';
$_ENV['SHOPEE_PARTNER_ID'] = '12345';
$_ENV['SHOPEE_PARTNER_KEY'] = 'testkey';
$_ENV['SHOPEE_HOST'] = 'http://127.0.0.1:8093';
$_ENV['FB_APP_ID'] = 'fbapp';
$_ENV['FB_APP_SECRET'] = 'fbsecret';
$_ENV['FB_GRAPH_HOST'] = 'http://127.0.0.1:8094';
$fails = 0;
$_SESSION = ['user' => ['username' => 'tester', 'name' => 'Tester', 'role' => '', 'initials' => 'T']];
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$db = CsInbox::db();
TikTokShop::db()->exec("REPLACE INTO tiktok_shops (shop_id, shop_cipher, shop_name, access_token, refresh_token, token_expires_at) VALUES ('CS', 'cph', 'Shop TikTok CS', 'fin-tok', 'r', " . (time() + 7 * 86400) . ")");
Shopee::db()->exec("REPLACE INTO shopee_shops (shop_id, shop_name, access_token, refresh_token, token_expires_at, refresh_expires_at) VALUES (777, 'Q.P Shopee', 'tok', 'ref', " . (time() + 86400) . ', ' . (time() + 86400 * 20) . ')');
TikTokShop::db()->exec("REPLACE INTO tiktok_products (shop_id, sku_id, product_id, title, price) VALUES ('CS', 'SK-CS1', 'P-CS1', 'Serum Hana 30ml (CRM)', 250000)");
TikTokShop::db()->exec("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, total_amount) VALUES ('CS', 'O-CS1', 'IN_TRANSIT', 320000)");
foreach (['cs_convs', 'cs_msgs', 'cs_state'] as $t) { $db->exec("DELETE FROM $t"); }
Facebook::db()->exec('DELETE FROM fb_pages');

// ---- Facebook: đăng nhập => lưu token trang
$names = Facebook::handleCallback('code123');
$ok($names === ['Fanpage Q.P'] && Facebook::page('PG1')['access_token'] === 'page-tok', 'facebook callback stores page token');
$ok(str_contains(Facebook::authUrl('st'), 'pages_messaging') && str_contains(Facebook::authUrl('st'), 'facebook-callback.php'), 'facebook auth url has scopes + redirect');

$_ENV['FB_CONFIG_ID'] = 'cfg9';
$ok(str_contains(Facebook::authUrl('st'), 'config_id=cfg9') && !str_contains(Facebook::authUrl('st'), 'scope='), 'business app login uses config_id');
unset($_ENV['FB_CONFIG_ID']);

// ---- Đồng bộ cả 3 sàn
$lines = array_values(array_filter(CsInbox::syncAll(time() + 60), static fn ($l) => str_contains($l, 'Shop TikTok CS') || str_contains($l, 'Q.P Shopee') || str_contains($l, 'Fanpage Q.P'))); // bỏ qua shop của test khác
$ok(count($lines) === 3 && !array_filter($lines, static fn ($l) => str_contains($l, 'LỖI')), 'sync all platforms: ' . implode(' | ', $lines));

// TikTok
$c = CsInbox::conversation('tiktok', 'CS', 'TC1');
$ok($c && $c['buyer_name'] === 'Lan Anh' && (int) $c['unread'] === 2 && (int) $c['last_from_buyer'] === 1 && str_contains($c['last_text'], 'bao giờ giao'), 'tiktok conversation: buyer name, unread, last message');
$ok($c['avatar_file'] !== '' && CsInbox::avatarPath($c['avatar_file']) !== null, 'tiktok buyer avatar downloaded');
$m = CsInbox::messages('tiktok', 'CS', 'TC1');
$types = array_column($m, 'type');
$ok(count($m) === 5 && $types === ['TEXT', 'PRODUCT', 'IMAGE', 'ORDER', 'TEXT'], 'tiktok messages oldest first, invisible system msg dropped (' . implode(',', $types) . ')');
$ok(!(int) $m[0]['from_buyer'] && $m[0]['sender_name'] === 'Trả lời tự động' && (int) $m[2]['from_buyer'] === 1, 'tiktok sender roles');
$pc = json_decode($m[1]['content'], true);
$ok($pc['title'] === 'Serum Hana 30ml (CRM)' && $pc['product_id'] === 'P-CS1', 'tiktok product card uses CRM product title');
$c2 = CsInbox::conversation('tiktok', 'CS', 'TC2');
$ok($c2 && !(int) $c2['can_reply'] && $c2['avatar_url'] === '', 'tiktok conversation that cannot be replied');
$ok((int) $c['full_at'] > 0 && (int) $c2['full_at'] > 0 && !empty(CsInbox::job('tiktok', 'CS')['done']), 'tiktok full history: all conversation pages + all message pages');
$bf = CsInbox::backfill('tiktok');
$ok($bf['list_done'] && $bf['full'] === $bf['total'], 'backfill progress complete');

// Shopee
$s = CsInbox::conversation('shopee', '777', '9001');
$ok($s && $s['buyer_name'] === 'thuy_shopee' && $s['avatar_url'] === 'https://cf.shopee.vn/file/vn-11134233-abc' && (int) $s['last_time'] > time() - 400 && (int) $s['last_time'] <= time(), 'shopee conversation: name, avatar hash => URL, nano timestamp');
$sm = CsInbox::messages('shopee', '777', '9001');
$ok(count($sm) === 3 && $sm[0]['type'] === 'IMAGE' && !(int) $sm[0]['from_buyer'] && $sm[1]['type'] === 'PRODUCT' && (int) $sm[2]['from_buyer'] === 1, 'shopee messages: image from shop, product + text from buyer');
$ok(str_contains(json_decode($sm[1]['content'], true)['link'] ?? '', 'shopee.vn/product/777/101'), 'shopee product link');

// Facebook
$f = CsInbox::conversation('facebook', 'PG1', 't_100');
$ok($f && $f['buyer_name'] === 'Hà My' && $f['buyer_id'] === 'PSID9' && $f['avatar_file'] !== '' && (int) $f['unread'] === 1, 'facebook conversation: name, PSID, profile picture downloaded');
$old = CsInbox::conversation('facebook', 'PG1', 't_050');
$ok($old && $old['buyer_name'] === 'Khách Cũ' && (int) $old['full_at'] > 0 && count(CsInbox::messages('facebook', 'PG1', 't_050')) === 1 && !empty(CsInbox::job('facebook', 'PG1')['done']), 'facebook old conversations + full history fetched');
$fm = CsInbox::messages('facebook', 'PG1', 't_100');
$ok(count($fm) === 3 && !(int) $fm[0]['from_buyer'] && $fm[1]['type'] === 'IMAGE' && (int) $fm[2]['from_buyer'] === 1, 'facebook messages with image attachment');

// Đếm, lọc, tìm
$cn = CsInbox::counts();
$ok($cn['tiktok']['total'] === 2 && $cn['tiktok']['unread_convs'] === 1 && $cn['shopee']['unreplied'] === 1 && $cn['facebook']['unread_msgs'] === 1, 'counts per platform');
$ok(CsInbox::conversations('tiktok', 'unread', '', 1)['total'] === 1 && CsInbox::conversations('tiktok', '', 'Minh', 1)['total'] === 1
    && CsInbox::conversations('tiktok', '', 'chào bạn', 1)['total'] === 1 && CsInbox::conversations('tiktok', '', 'không có', 1)['total'] === 0, 'filter + search (name and message content)');

// Chạy lại không nhân đôi
CsInbox::syncAll(time() + 60);
$ok((int) $db->query('SELECT COUNT(*) FROM cs_msgs')->fetchColumn() === 12 && (int) $db->query('SELECT COUNT(*) FROM cs_convs')->fetchColumn() === 5, 'resync does not duplicate');

// Dò nhanh mỗi phút: tin mới của cả 3 kênh về mà không làm mới token, không đụng lịch sử cũ
$db->exec("DELETE FROM cs_msgs"); $db->exec("UPDATE cs_convs SET msgs_at = 0, unread = 0");
$tok = [TikTokShop::shop('CS')['token_expires_at'], Shopee::shop(777)['token_expires_at']];
$w = CsNotify::watch(time() + 40, true);
$ok(($w['tiktok']['ok'] ?? 0) >= 1 && ($w['shopee']['ok'] ?? 0) >= 1 && ($w['facebook']['ok'] ?? 0) === 1 && $w['tiktok']['msgs'] > 0 && $w['shopee']['msgs'] > 0 && $w['facebook']['msgs'] > 0, 'quick watch pulls new messages on 3 platforms: ' . json_encode($w, JSON_UNESCAPED_UNICODE));
$ok($tok == [TikTokShop::shop('CS')['token_expires_at'], Shopee::shop(777)['token_expires_at']], 'quick watch never refreshes tokens');
$db->exec("UPDATE cs_convs SET last_time = last_time + 60"); // giờ trong máy chủ giả trượt theo đồng hồ, coi như không có tin mới hơn
$again = CsNotify::watch(time() + 40, true);
$ok($again['facebook']['msgs'] === 0 && $again['shopee']['msgs'] === 0, 'nothing new => no message calls ' . json_encode($again, JSON_UNESCAPED_UNICODE));
$db->exec("DELETE FROM cs_convs"); $db->exec("DELETE FROM cs_msgs");
CsInbox::syncAll(time() + 60, true);

// Gửi / đọc
CsInbox::send('tiktok', 'CS', 'TC1', 'Dạ đơn đang giao chị nhé');
$sent = $db->query("SELECT * FROM cs_msgs WHERE id = 'TSENT1'")->fetch();
$ok($sent && $sent['sent_by'] === 'tester' && !(int) $sent['from_buyer'] && !(int) CsInbox::conversation('tiktok', 'CS', 'TC1')['last_from_buyer'], 'tiktok reply stored, conversation now replied');
CsInbox::send('shopee', '777', '9001', 'Còn hàng ạ');
$ok((bool) $db->query("SELECT 1 FROM cs_msgs WHERE id = 'SSENT1' AND sent_by = 'tester'")->fetch() && str_contains((string) file_get_contents('/tmp/ka_mock_shopee.log'), '"to_id":555'), 'shopee reply sent to buyer id');
CsInbox::send('facebook', 'PG1', 't_100', 'Dạ chị cần tư vấn gì ạ');
$ok((bool) $db->query("SELECT 1 FROM cs_msgs WHERE id = 'm_sent1'")->fetch() && str_contains((string) file_get_contents('/tmp/ka_mock_fb.log'), '"recipient":{"id":"PSID9"}'), 'facebook reply sent to PSID');
try { CsInbox::send('facebook', 'PG1', 't_100', 'qua24h'); $ok(false, '24h window error'); } catch (FacebookError $e) { $ok(str_contains($e->getMessage(), '24 giờ'), '24h window explained'); }
try { CsInbox::send('tiktok', 'CS', 'TC1', '  '); $ok(false, 'empty refused'); } catch (RuntimeException $e) { $ok(true, 'empty message refused'); }
foreach ([['tiktok', 'CS', 'TC1'], ['shopee', '777', '9001'], ['facebook', 'PG1', 't_100']] as [$p, $a, $id]) {
    CsInbox::markRead($p, $a, $id);
}
$ok((int) $db->query('SELECT SUM(unread) FROM cs_convs')->fetchColumn() === 0, 'mark read on all platforms');
$ok(CsInbox::reload('tiktok', 'CS', 'TC1') === 5, 'reload conversation');

// Trang
$render = static function (array $get): string {
    $_GET = $get;
    $info = []; $user = [];
    ob_start();
    include __DIR__ . '/../app/views/pages/tin-nhan-kh.php';
    return (string) ob_get_clean();
};
$h = $render(['tab' => 'tiktok']);
$ok(str_contains($h, 'Lan Anh') && str_contains($h, 'cs-anh') && str_contains($h, 'Shopee') && str_contains($h, 'Facebook') && !str_contains($h, 'Chưa đọc được dữ liệu'), 'page tiktok tab: list + avatars + platform tabs');
$h = $render(['tab' => 'tiktok', 'a' => 'CS', 'c' => 'TC1']);
$ok(str_contains($h, 'Serum Hana 30ml (CRM)') && str_contains($h, 'Đơn O-CS1') && str_contains($h, 'Đang giao') && str_contains($h, 'name="text"') && str_contains($h, 'gửi từ CRM bởi tester') && str_contains($h, 'Tạo phiếu CSKH'), 'conversation view: product card, order card with status, reply box');
$h = $render(['tab' => 'tiktok', 'a' => 'CS', 'c' => 'TC2']);
$ok(!str_contains($h, 'name="text"') && str_contains($h, 'không cho shop nhắn'), 'no reply box when platform blocks reply');
$h = $render(['tab' => 'shopee', 'a' => '777', 'c' => '9001']);
$ok(str_contains($h, 'thuy_shopee') && str_contains($h, 'Còn hàng không shop?'), 'shopee tab conversation');
$h = $render(['tab' => 'facebook']);
$ok(str_contains($h, 'Hà My') && str_contains($h, 'Fanpage Q.P'), 'facebook tab with connected page');

// Thiếu quyền => lỗi dễ hiểu, sàn khác vẫn chạy
TikTokShop::db()->exec("UPDATE tiktok_shops SET access_token = 'noscope' WHERE shop_id = 'CS'");
$lines = CsInbox::syncAll(time() + 60);
$st = CsInbox::status();
$err = array_column($st['tiktok']['accounts'], 'error', 'id')['CS'] ?? '';
$ok(str_contains($err, 'Customer Service') && str_contains($err, 'Kết nối thêm shop') && !str_contains(implode('|', $lines), 'Shopee Q.P Shopee LỖI'), 'missing TikTok scope explained, others unaffected');
$h = $render(['tab' => 'tiktok']);
$ok(str_contains($h, 'Customer Service'), 'page shows scope error');
unset($_ENV['FB_APP_ID']);
$h = $render(['tab' => 'facebook']);
$ok(str_contains($h, 'chờ kết nối'), 'facebook not configured => waiting message');

foreach (['cs_convs', 'cs_msgs', 'cs_state'] as $t) { $db->exec("DELETE FROM $t"); }
Facebook::db()->exec('DELETE FROM fb_pages');
TikTokShop::db()->exec("DELETE FROM tiktok_shops WHERE shop_id = 'CS'");
TikTokShop::db()->exec("DELETE FROM tiktok_products WHERE shop_id = 'CS'");
TikTokShop::db()->exec("DELETE FROM tiktok_orders WHERE shop_id = 'CS'");
echo $fails ? "FAILS: $fails\n" : "CS INBOX OK\n";
exit($fails ? 1 : 0);

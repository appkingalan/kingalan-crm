<?php
// Kiểm thử Zalo OA trong Tin nhắn khách hàng: kết nối OAuth v4 + PKCE, làm mới token, đồng bộ tin, webhook, trả lời, ZNS, trang.
require __DIR__ . '/../app/bootstrap.php';
$_ENV['ZALO_APP_ID'] = 'zapp';
$_ENV['ZALO_APP_SECRET'] = 'zsecret';
foreach (['ZALO_OAUTH_HOST', 'ZALO_API_HOST', 'ZALO_ZNS_HOST'] as $k) { $_ENV[$k] = 'http://127.0.0.1:8097'; }
$fails = 0;
$_SESSION = ['user' => ['username' => 'tester', 'name' => 'Tester', 'role' => '', 'initials' => 'T']];
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$db = CsInbox::db();
$db->exec("DELETE FROM cs_convs WHERE platform = 'zalo'");
$db->exec("DELETE FROM cs_msgs WHERE platform = 'zalo'");
$db->exec("DELETE FROM cs_state WHERE platform = 'zalo'");
Zalo::db()->exec('DELETE FROM zalo_oas');
@unlink('/tmp/ka_mock_zalo.log');

$u = Zalo::authUrl('st1', 'verifier123');
$ok(str_contains($u, '/v4/oa/permission?') && str_contains($u, 'app_id=zapp') && str_contains($u, 'code_challenge=') && str_contains($u, 'zalo-callback.php'), 'auth url: OAuth v4 + PKCE challenge + callback');
$name = Zalo::handleCallback('zcode', 'verifier123');
$oa = Zalo::oa('OA9');
$ok($name === 'Q.P Official' && $oa && $oa['access_token'] === 'zat1' && $oa['refresh_token'] === 'zrt1' && (int) $oa['expires_at'] > time() + 80000, 'callback stores OA token + name');

// Token sắp hết hạn => tự làm mới, lưu refresh_token mới
Zalo::db()->exec("UPDATE zalo_oas SET expires_at = " . (time() + 60));
$f = Zalo::fresh(Zalo::oa('OA9'));
$ok($f['access_token'] === 'zat2' && $f['refresh_token'] === 'zrt2', 'token refreshed before expiry, new refresh token kept');

// Đồng bộ
$lines = CsInbox::syncAll(time() + 60, true);
$c = CsInbox::conversation('zalo', 'OA9', 'U1');
$ok($c && $c['buyer_name'] === 'Thu Trang' && (int) $c['last_from_buyer'] === 1 && (int) $c['unread'] === 0, 'conversation from recent chats (first scan not marked unread)');
$ms = CsInbox::messages('zalo', 'OA9', 'U1');
$ok(count($ms) === 3 && !(int) $ms[0]['from_buyer'] && $ms[1]['type'] === 'IMAGE' && (int) $ms[2]['from_buyer'] === 1 && (int) $c['full_at'] > 0, 'full history with image, sides correct');
$c2 = CsInbox::conversation('zalo', 'OA9', 'U2');
$ok($c2 && $c2['buyer_name'] === 'Minh Khoa' && !(int) $c2['last_from_buyer'], 'OA-last conversation uses recipient as customer');
$ok(str_contains(implode('|', $lines), 'Zalo OA Q.P Official'), 'sync line for Zalo');

// Webhook: khách nhắn => ghi ngay, tăng chưa đọc, không trùng khi gửi lại
$ev = ['app_id' => 'zapp', 'event_name' => 'user_send_text', 'timestamp' => (string) (time() * 1000), 'sender' => ['id' => 'U1'], 'recipient' => ['id' => 'OA9'], 'message' => ['msg_id' => 'zwh1', 'text' => 'Em muốn đặt 2 hộp']];
$ok(CsZalo::webhook($ev) && CsZalo::webhook($ev), 'webhook accepted');
$c = CsInbox::conversation('zalo', 'OA9', 'U1');
$ok((int) $c['unread'] === 1 && str_contains($c['last_text'], 'đặt 2 hộp'), 'webhook message stored once, unread +1');
CsZalo::webhook(['event_name' => 'user_send_image', 'timestamp' => (string) (time() * 1000), 'sender' => ['id' => 'U7'], 'recipient' => ['id' => 'OA9'],
    'message' => ['msg_id' => 'zwh2', 'attachments' => [['type' => 'image', 'payload' => ['url' => 'http://127.0.0.1:8097/img/x.png']]]]]);
$n = CsInbox::conversation('zalo', 'OA9', 'U7');
$ok($n && $n['buyer_name'] === 'Khách Webhook' && CsInbox::messages('zalo', 'OA9', 'U7')[0]['type'] === 'IMAGE', 'webhook new customer: name fetched, image message');
$ok(!CsZalo::webhook(['event_name' => 'user_send_text', 'sender' => ['id' => 'U1'], 'recipient' => ['id' => 'OTHER'], 'message' => ['msg_id' => 'x', 'text' => 'a']]), 'webhook for unknown OA ignored');
$_ENV['ZALO_OA_SECRET'] = 'oasec';
$raw = json_encode($ev);
$ok(Zalo::verifyWebhook($raw, 'mac=' . hash('sha256', 'zapp' . $raw . $ev['timestamp'] . 'oasec')) && !Zalo::verifyWebhook($raw, 'mac=bad'), 'webhook signature checked when OA secret set');
unset($_ENV['ZALO_OA_SECRET']);

// Tốc độ trả lời: khách nhắn 2 tin liền rồi shop trả lời sau 10 phút => 1 lượt 600 giây
$db->exec("INSERT INTO cs_msgs (platform, account, id, conv_id, type, content, from_buyer, sent_by, create_time) VALUES
    ('zalo','OA9','rt1','RT','TEXT','{}',1,'',1000),('zalo','OA9','rt2','RT','TEXT','{}',1,'',1100),('zalo','OA9','rt3','RT','TEXT','{}',0,'tester',1600),('zalo','OA9','rt4','RT','TEXT','{}',1,'',2000)");
$rs = CsInbox::responseStats(1, 1000 + 86400 - 1);
$ok(($rs['platform']['zalo']['n'] ?? 0) === 1 && $rs['platform']['zalo']['median'] === 600 && ($rs['staff']['tester']['n'] ?? 0) === 1 && $rs['waiting'] === 1, 'response time per platform + staff, waiting customer counted');
$ok(CsInbox::dur(5400) === '1 giờ 30 phút' && CsInbox::dur(75) === '1 phút', 'duration text');
$db->exec("DELETE FROM cs_msgs WHERE conv_id = 'RT'");

// Số điện thoại khách gõ trong tin => nhận ra, khớp khách cũ
$pm = [['from_buyer' => 1, 'content' => json_encode(['text' => 'SĐT em 0912.345.678 nha, hoặc +84 98 765 4321'])], ['from_buyer' => 0, 'content' => json_encode(['text' => 'shop 0901111111'])]];
Records::pdo()->exec("DELETE FROM ka_customers WHERE name = 'PH test'");
Records::pdo()->exec("INSERT INTO ka_customers (name, phone, status) VALUES ('PH test', '0987 654 321', 'Đang hoạt động')");
$phs = CsInbox::phones($pm);
$ok(array_column($phs, 'phone') === ['0912345678', '0987654321'] && $phs[0]['customer'] === null && ($phs[1]['customer']['name'] ?? '') === 'PH test', 'phones from customer messages only, +84 normalized, existing customer matched');
Records::pdo()->exec("DELETE FROM ka_customers WHERE name = 'PH test'");

// Trả lời / đọc / tải lại
CsInbox::send('zalo', 'OA9', 'U1', 'Dạ còn hàng chị nhé');
$ok((bool) $db->query("SELECT 1 FROM cs_msgs WHERE platform = 'zalo' AND id = 'zsent1' AND sent_by = 'tester'")->fetch()
    && str_contains((string) file_get_contents('/tmp/ka_mock_zalo.log'), '"recipient":{"user_id":"U1"}'), 'reply sent via message/cs to user_id');
try { CsInbox::send('zalo', 'OA9', 'U1', 'quahan'); $ok(false, 'window error'); } catch (ZaloError $e) { $ok(str_contains($e->getMessage(), 'thời hạn'), 'reply window error explained'); }
CsInbox::markRead('zalo', 'OA9', 'U1');
$ok((int) CsInbox::conversation('zalo', 'OA9', 'U1')['unread'] === 0, 'mark read in CRM');
$ok(CsInbox::reload('zalo', 'OA9', 'U1') === 3, 'reload conversation');

// ZNS
$tp = Zalo::znsTemplates(Zalo::oa('OA9'));
$ok(count($tp) === 1 && $tp[0]['params'] === ['customer_name', 'order_code'], 'ZNS templates with params');
$ok(Zalo::znsSend(Zalo::oa('OA9'), '0912 345 678', '20001', ['customer_name' => 'An']) === 'zns-1' && str_contains((string) file_get_contents('/tmp/ka_mock_zalo.log'), '"phone":"84912345678"'), 'ZNS sent with 84 phone');
try { Zalo::phone84('12345'); $ok(false, 'bad phone'); } catch (ZaloError) { $ok(true, 'bad phone refused'); }

// Token bị thu hồi => lỗi dễ hiểu
Zalo::db()->exec("UPDATE zalo_oas SET access_token = 'dead', expires_at = " . (time() + 86400));
CsInbox::syncAll(time() + 30, true);
$err = array_column(CsInbox::status()['zalo']['accounts'], 'error', 'id')['OA9'] ?? '';
$ok(str_contains($err, 'Kết nối Zalo OA'), 'revoked token explained');

// Trang
$render = static function (array $get): string {
    $_GET = $get;
    $info = []; $user = [];
    ob_start();
    include __DIR__ . '/../app/views/pages/tin-nhan-kh.php';
    return (string) ob_get_clean();
};
CsInbox::saveMessages('zalo', 'OA9', 'U1', [['id' => 'zph1', 'type' => 'TEXT', 'content' => ['text' => 'Số em 0933 222 111'], 'from_buyer' => true, 'create_time' => time()]]);
$_SESSION['user']['level'] = 'admin';
$h = $render(['tab' => 'zalo', 'a' => 'OA9', 'c' => 'U1']);
$ok(str_contains($h, 'Thu Trang') && str_contains($h, 'Q.P Official') && str_contains($h, 'Zalo OA') && str_contains($h, 'name="text"') && str_contains($h, 'zalo-webhook.php') && str_contains($h, '0933222111'), 'zalo tab: conversation, OA strip, webhook hint, phone detected');
unset($_ENV['ZALO_APP_ID']);
$h = $render(['tab' => 'zalo']);
$ok(str_contains($h, 'Zalo OA: chờ kết nối'), 'not configured => waiting message');

$db->exec("DELETE FROM cs_convs WHERE platform = 'zalo'");
$db->exec("DELETE FROM cs_msgs WHERE platform = 'zalo'");
$db->exec("DELETE FROM cs_state WHERE platform = 'zalo'");
Zalo::db()->exec('DELETE FROM zalo_oas');
echo $fails ? "FAILS: $fails\n" : "ZALO OK\n";
exit($fails ? 1 : 0);

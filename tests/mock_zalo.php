<?php
// Máy chủ Zalo giả cho kiểm thử (OAuth v4, OpenAPI OA, ZNS): php -S 127.0.0.1:8097 tests/mock_zalo.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
$out = static function (array $d): never { echo json_encode($d); exit; };
$raw = (string) file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];
parse_str($raw, $form);
$tok = (string) ($_SERVER['HTTP_ACCESS_TOKEN'] ?? '');
$data = json_decode((string) ($_GET['data'] ?? ''), true) ?: [];
file_put_contents('/tmp/ka_mock_zalo.log', $_SERVER['REQUEST_METHOD'] . ' ' . $path . ' tok=' . $tok . ' ' . $raw . ' ' . ($_GET['data'] ?? '') . "\n", FILE_APPEND);
if (str_starts_with($path, '/img/')) { header('Content-Type: image/png'); echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==') . str_repeat("\0", 200); exit; }
if ($path === '/v4/oa/access_token') {
    if (($_SERVER['HTTP_SECRET_KEY'] ?? '') !== 'zsecret') { $out(['error' => -14002, 'error_name' => 'Invalid secret key']); }
    if (($form['grant_type'] ?? '') === 'authorization_code') {
        if (($form['code'] ?? '') !== 'zcode' || ($form['code_verifier'] ?? '') === '') { $out(['error' => -14019, 'error_description' => 'Invalid code']); }
        $out(['access_token' => 'zat1', 'refresh_token' => 'zrt1', 'expires_in' => '90000']);
    }
    if (($form['grant_type'] ?? '') === 'refresh_token' && ($form['refresh_token'] ?? '') === 'zrt1') { $out(['access_token' => 'zat2', 'refresh_token' => 'zrt2', 'expires_in' => '90000']); }
    $out(['error' => -14020, 'error_description' => 'Invalid refresh token']);
}
if (!in_array($tok, ['zat1', 'zat2'], true)) { $out(['error' => -216, 'message' => 'Access token is invalid']); }
$now = time() * 1000;
$u1 = ['from_id' => 'U1', 'from_display_name' => 'Thu Trang', 'from_avatar' => 'http://127.0.0.1:8097/img/u1.png', 'to_id' => 'OA9', 'to_display_name' => 'Q.P Official', 'to_avatar' => ''];
$oa1 = ['from_id' => 'OA9', 'from_display_name' => 'Q.P Official', 'from_avatar' => '', 'to_id' => 'U1', 'to_display_name' => 'Thu Trang', 'to_avatar' => 'http://127.0.0.1:8097/img/u1.png'];
switch ($path) {
    case '/v2.0/oa/getoa':
        $out(['error' => 0, 'data' => ['oa_id' => 'OA9', 'name' => 'Q.P Official', 'avatar' => 'http://127.0.0.1:8097/img/oa.png']]);
    case '/v2.0/oa/listrecentchat':
        if ((int) ($data['offset'] ?? 0) > 0) { $out(['error' => 0, 'data' => []]); }
        $out(['error' => 0, 'data' => [
            ['message_id' => 'zm3', 'src' => 1, 'time' => $now - 60000, 'type' => 'text', 'message' => 'Shop ơi bông còn hàng không?'] + $u1,
            ['message_id' => 'zm9', 'src' => 0, 'time' => $now - 86400000, 'type' => 'text', 'message' => 'Cảm ơn anh', 'from_id' => 'OA9', 'from_display_name' => 'Q.P Official', 'to_id' => 'U2', 'to_display_name' => 'Minh Khoa', 'to_avatar' => ''],
        ]]);
    case '/v2.0/oa/conversation':
        if ((int) ($data['offset'] ?? 0) > 0) { $out(['error' => 0, 'data' => []]); }
        if (($data['user_id'] ?? '') === 'U1') {
            $out(['error' => 0, 'data' => [
                ['message_id' => 'zm3', 'src' => 1, 'time' => $now - 60000, 'type' => 'text', 'message' => 'Shop ơi bông còn hàng không?'] + $u1,
                ['message_id' => 'zm2', 'src' => 1, 'time' => $now - 120000, 'type' => 'photo', 'message' => '', 'url' => 'http://127.0.0.1:8097/img/p.png', 'thumb' => 'http://127.0.0.1:8097/img/p.png'] + $u1,
                ['message_id' => 'zm1', 'src' => 0, 'time' => $now - 180000, 'type' => 'text', 'message' => 'Chào chị, Q.P xin nghe'] + $oa1,
            ]]);
        }
        $out(['error' => 0, 'data' => [['message_id' => 'zm9', 'src' => 0, 'time' => $now - 86400000, 'type' => 'text', 'message' => 'Cảm ơn anh', 'from_id' => 'OA9', 'to_id' => 'U2', 'to_display_name' => 'Minh Khoa']]]);
    case '/v3.0/oa/message/cs':
        if (($body['message']['text'] ?? '') === 'quahan') { $out(['error' => -230, 'message' => 'User has not interacted with the OA in the past 7 days']); }
        $out(['error' => 0, 'data' => ['message_id' => 'zsent1', 'user_id' => $body['recipient']['user_id'] ?? '']]);
    case '/v3.0/oa/user/detail':
        $out(['error' => 0, 'data' => ['user_id' => $data['user_id'] ?? '', 'display_name' => 'Khách Webhook', 'avatar' => 'http://127.0.0.1:8097/img/w.png']]);
    case '/template/all':
        $out(['error' => 0, 'data' => [['templateId' => '20001', 'templateName' => 'Xác nhận đơn hàng', 'status' => 'ENABLE']]]);
    case '/template/info/v2':
        $out(['error' => 0, 'data' => ['templateId' => '20001', 'listParams' => [['name' => 'customer_name'], ['name' => 'order_code']]]]);
    case '/message/template':
        $out(['error' => 0, 'data' => ['msg_id' => 'zns-1', 'sent_time' => (string) $now]]);
}
http_response_code(404);
$out(['error' => -404, 'message' => 'not found ' . $path]);

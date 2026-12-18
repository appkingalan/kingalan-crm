<?php
// Máy chủ Graph API giả cho kiểm thử: php -S 127.0.0.1:8094 tests/mock_facebook.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$q = $_GET;
header('Content-Type: application/json');
$out = static function (array $d): never { echo json_encode($d); exit; };
$body = json_decode((string) file_get_contents('php://input'), true) ?: [];
file_put_contents('/tmp/ka_mock_fb.log', $_SERVER['REQUEST_METHOD'] . ' ' . $path . ' ' . json_encode($body) . "\n", FILE_APPEND);
if (str_starts_with($path, '/img/')) { header('Content-Type: image/png'); echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==') . str_repeat("\0", 200); exit; }
$path = preg_replace('#^/v\d+\.\d+#', '', $path);
if ($path === '/oauth/access_token') {
    $out(['access_token' => isset($q['code']) ? 'short-user' : 'long-user', 'token_type' => 'bearer']);
}
$tok = (string) ($q['access_token'] ?? '');
if ($tok === '' && !str_contains($path, 'paged')) { $out(['error' => ['message' => 'An access token is required', 'code' => 104]]); }
if ($tok !== '' && !hash_equals(hash_hmac('sha256', $tok, 'fbsecret'), (string) ($q['appsecret_proof'] ?? ''))) { $out(['error' => ['message' => 'Invalid appsecret_proof', 'code' => 100]]); }
switch ($path) {
    case '/me/accounts':
        $out(['data' => [['id' => 'PG1', 'name' => 'Fanpage Q.P', 'access_token' => 'page-tok', 'tasks' => ['MESSAGING'], 'picture' => ['data' => ['url' => 'http://127.0.0.1:8094/img/pg.png']]]]]);
    case '/PG1/conversations':
        if (($q['after'] ?? '') === 'OLD') { // trang 2 = hội thoại cũ (lấy toàn bộ lịch sử)
            $out(['data' => [['id' => 't_050', 'updated_time' => gmdate('Y-m-d\TH:i:sO', time() - 90 * 86400), 'unread_count' => 0, 'snippet' => 'Cảm ơn shop', 'can_reply' => false,
                'participants' => ['data' => [['id' => 'PSID5', 'name' => 'Khách Cũ'], ['id' => 'PG1', 'name' => 'Fanpage Q.P']]]]], 'paging' => ['cursors' => ['after' => 'END']]]);
        }
        $out(['data' => [['id' => 't_100', 'updated_time' => gmdate('Y-m-d\TH:i:sO', time() - 120), 'unread_count' => 1, 'snippet' => 'Tư vấn giúp em với', 'can_reply' => true,
            'participants' => ['data' => [['id' => 'PSID9', 'name' => 'Hà My'], ['id' => 'PG1', 'name' => 'Fanpage Q.P']]]]],
            'paging' => ['cursors' => ['after' => 'OLD'], 'next' => 'http://127.0.0.1:8094/v26.0/PG1/conversations?after=OLD&access_token=' . $tok . '&appsecret_proof=' . hash_hmac('sha256', $tok, 'fbsecret')]]);
    case '/PSID5':
        $out(['name' => 'Khách Cũ', 'profile_pic' => '', 'id' => 'PSID5']);
    case '/t_050/messages':
        $out(['data' => [['id' => 'm_old1', 'created_time' => gmdate('Y-m-d\TH:i:sO', time() - 90 * 86400), 'from' => ['id' => 'PSID5', 'name' => 'Khách Cũ'], 'message' => 'Cảm ơn shop']], 'paging' => []]);
    case '/PSID9':
        $out(['name' => 'Hà My', 'profile_pic' => 'http://127.0.0.1:8094/img/ha.png?oh=1', 'id' => 'PSID9']);
    case '/t_100/messages':
        $out(['data' => [
            ['id' => 'm_3', 'created_time' => gmdate('Y-m-d\TH:i:sO', time() - 120), 'from' => ['id' => 'PSID9', 'name' => 'Hà My'], 'message' => 'Tư vấn giúp em với'],
            ['id' => 'm_2', 'created_time' => gmdate('Y-m-d\TH:i:sO', time() - 200), 'from' => ['id' => 'PSID9', 'name' => 'Hà My'], 'message' => '',
                'attachments' => ['data' => [['mime_type' => 'image/jpeg', 'image_data' => ['url' => 'http://127.0.0.1:8094/img/da.png']]]]],
            ['id' => 'm_1', 'created_time' => gmdate('Y-m-d\TH:i:sO', time() - 300), 'from' => ['id' => 'PG1', 'name' => 'Fanpage Q.P'], 'message' => 'Chào chị ạ'],
        ], 'paging' => []]);
    case '/PG1/messages':
        if (($body['message']['text'] ?? '') === 'qua24h') { $out(['error' => ['message' => 'This message is sent outside of allowed window.', 'code' => 10, 'error_subcode' => 2018278]]); }
        $out(['recipient_id' => $body['recipient']['id'] ?? '', 'message_id' => isset($body['message']) ? 'm_sent1' : null]);
}
// Bộ não nội dung: đăng bài / ảnh / video, bình luận (multipart => $_POST, $_FILES)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#^/(PG1|PG2)/(feed|photos|videos)$#', $path, $m)) {
    file_put_contents('/tmp/ka_mock_fb.log', 'POSTFORM ' . $path . ' ' . json_encode($_POST, JSON_UNESCAPED_UNICODE) . ' FILE=' . (isset($_FILES['source']) ? $_FILES['source']['size'] : '-') . "\n", FILE_APPEND);
    if ($m[1] === 'PG2') { $out(['error' => ['message' => '(#200) The user hasn\'t authorized the application to perform this action: pages_manage_posts', 'code' => 200]]); }
    if ($m[2] === 'feed') { $out(['id' => 'PG1_post' . substr(md5((string) ($_POST['message'] ?? '')), 0, 6)]); }
    if ($m[2] === 'photos') { $out(['id' => 'ph1', 'post_id' => 'PG1_photo1']); }
    $out(['id' => 'vid1']);
}
if (preg_match('#^/(PG1_[\w]+|vid1)/comments$#', $path)) {
    $out(['data' => [
        ['id' => 'cm1', 'from' => ['id' => 'U1', 'name' => 'Thu Trang'], 'message' => 'Bông này giá bao nhiêu vậy shop?', 'created_time' => gmdate('Y-m-d\TH:i:sO', time() - 300)],
        ['id' => 'cm2', 'from' => ['id' => 'PG1', 'name' => 'Fanpage Q.P'], 'message' => 'Shop trả lời', 'created_time' => gmdate('Y-m-d\TH:i:sO', time() - 200)],
    ]]);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && preg_match('#^/cm\d+/comments$#', $path)) {
    $out(['id' => 'rep1']);
}
$out(['error' => ['message' => 'Unknown path ' . $path, 'code' => 803]]);

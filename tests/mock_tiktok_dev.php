<?php
// Máy chủ TikTok for Developers giả (Login Kit + Display API): php -S 127.0.0.1:8120 tests/mock_tiktok_dev.php
// Mã "code-<tên kênh>" => token của kênh đó. Kênh kenh.a có 65 video, 3 ngày 1 video; kenh.b không cấp quyền video.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
header('Content-Type: application/json');
$out = static function (array $d): never { echo json_encode($d); exit; };
if ($path === '/v2/oauth/token/') {
    if (($_POST['client_secret'] ?? '') !== 'sandbox-secret') { $out(['error' => 'invalid_client', 'error_description' => 'Client key or secret is incorrect.', 'log_id' => '1']); }
    $u = ($_POST['grant_type'] ?? '') === 'refresh_token' ? (string) $_POST['refresh_token'] : (string) ($_POST['code'] ?? '');
    if (!preg_match('/^(?:code|rf\d*)-(.+)$/', $u, $m) || $m[1] === 'chet') { $out(['error' => 'invalid_grant', 'error_description' => 'Refresh token is invalid or expired.', 'log_id' => '1']); }
    $out(['open_id' => 'o-' . $m[1], 'scope' => 'user.info.basic,user.info.profile,user.info.stats' . ($m[1] === 'kenh.b' ? '' : ',video.list'), 'access_token' => 'tk-' . $m[1], 'expires_in' => 86400, 'refresh_token' => 'rf2-' . $m[1], 'refresh_expires_in' => 31536000, 'token_type' => 'Bearer']);
}
if ($path === '/v2/oauth/revoke/') { $out([]); }
$tok = preg_replace('/^Bearer tk-/', '', $_SERVER['HTTP_AUTHORIZATION'] ?? '');
$ok = ['code' => 'ok', 'message' => '', 'log_id' => '1'];
if (!in_array($tok, ['kenh.a', 'kenh.la'], true)) { http_response_code(401); $out(['data' => new stdClass(), 'error' => ['code' => 'access_token_invalid', 'message' => 'The access token is invalid']]); }
if ($path === '/v2/user/info/') {
    $out(['data' => ['user' => ['open_id' => 'o', 'username' => $tok, 'display_name' => 'Kênh A', 'avatar_url' => '', 'follower_count' => 12345, 'likes_count' => 2345678, 'video_count' => 65]], 'error' => $ok]);
}
if ($path === '/v2/video/list/' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $b = json_decode((string) file_get_contents('php://input'), true) ?: [];
    $day = strtotime('today 09:00') - 86400;
    $gone = is_file('/tmp/ka_mock_dev_gone'); // giả lập kênh vừa xoá video mới nhất
    $v = [];
    for ($i = $gone ? 1 : 0; $i < 65; $i++) {
        $at = $day - $i * 3 * 86400;
        if (!empty($b['cursor']) && $at * 1000 >= $b['cursor']) { continue; }
        $v[] = ['id' => (string) (7300000000000000000 + 65 - $i), 'create_time' => $at, 'title' => '', 'video_description' => 'Video số ' . (65 - $i), 'share_url' => 'https://www.tiktok.com/@kenh.a/video/' . $i, 'cover_image_url' => '',
            'duration' => 30, 'view_count' => 1000000 + $i, 'like_count' => 50, 'comment_count' => 5, 'share_count' => 2];
    }
    $page = array_slice($v, 0, min(20, (int) ($b['max_count'] ?? 10)));
    $out(['data' => ['videos' => $page, 'cursor' => $page ? end($page)['create_time'] * 1000 : 0, 'has_more' => count($v) > count($page)], 'error' => $ok]);
}
http_response_code(404);
$out(['error' => ['code' => 'not_found', 'message' => $path]]);

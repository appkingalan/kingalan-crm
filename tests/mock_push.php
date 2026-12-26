<?php
// Máy chủ thông báo giả (thay FCM / Apple): ghi lại yêu cầu cuối, /gone trả 410 như máy đã gỡ.
if ($_SERVER['REQUEST_URI'] === '/gone') {
    http_response_code(410);
    exit;
}
file_put_contents((string) getenv('PUSH_LOG'), json_encode(['auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? '', 'enc' => $_SERVER['HTTP_CONTENT_ENCODING'] ?? '', 'body' => base64_encode((string) file_get_contents('php://input'))]));
http_response_code(201);

<?php
declare(strict_types=1);

/**
 * Webhook Zalo OA: Zalo gửi sự kiện (khách nhắn tin, OA gửi tin...) dạng JSON POST về đây.
 * Khai báo https://app.kingalan.com.vn/zalo-webhook.php ở mục Webhook của app trên developers.zalo.me,
 * bật các sự kiện "Người dùng gửi tin nhắn ..." và "OA gửi tin nhắn ...". Không cần đăng nhập; có ZALO_OA_SECRET thì kiểm chữ ký.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    echo json_encode(['ok' => true, 'service' => 'KA CRM Zalo webhook']); // Zalo kiểm tra địa chỉ bằng GET
    exit;
}
$raw = (string) file_get_contents('php://input', false, null, 0, 1048576);
if (!Zalo::verifyWebhook($raw, (string) ($_SERVER['HTTP_X_ZEVENT_SIGNATURE'] ?? ''))) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'bad signature']);
    exit;
}
$e = json_decode($raw, true);
$saved = false;
if (is_array($e)) {
    try {
        $saved = CsZalo::webhook($e);
        if ($saved) {
            CsNotify::run(); // khách nhắn => báo người trực ngay
        }
    } catch (Throwable $ex) {
        error_log('Zalo webhook: ' . $ex->getMessage());
    }
}
echo json_encode(['ok' => true, 'saved' => $saved]); // luôn trả 200 để Zalo không gửi lại liên tục

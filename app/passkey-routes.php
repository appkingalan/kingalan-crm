<?php
declare(strict_types=1);

/** Mở CRM bằng khuôn mặt / vân tay, phần đã đăng nhập: bật, tắt (app/Passkey.php). @var string $page @var string $method @var array $user */
if ($page === 'khuon-mat-luu') {
    if ($method !== 'POST' || !csrf_valid()) {
        passkey_json(['error' => 'Phiên làm việc đã hết hạn, tải lại trang.'], 400);
    }
    try {
        if (($_POST['op'] ?? '') === 'tat') {
            Passkey::remove((string) $user['username'], (int) ($_POST['id'] ?? 0));
        } else {
            Passkey::register($user, $_POST);
        }
        passkey_json(['ok' => true]);
    } catch (Throwable $e) {
        passkey_json(['error' => $e instanceof PDOException ? 'Chưa lưu được, thử lại sau.' : $e->getMessage()], 422);
    }
}

function passkey_json(array $d, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

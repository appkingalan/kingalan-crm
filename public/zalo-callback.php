<?php
declare(strict_types=1);

/**
 * Zalo chuyển trình duyệt về đây sau khi quản lý OA cấp quyền cho app:
 *   /zalo-callback.php?code=...&oa_id=...&state=...
 * Địa chỉ này phải khai báo ở "Callback URL" của app (Đăng nhập > Official Account) trên developers.zalo.me.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

if (!Auth::check()) {
    flash('cs', 'bad|Phiên đăng nhập CRM đã hết. Hãy đăng nhập rồi bấm "Kết nối Zalo OA" lại.');
    redirect(url('login'));
}

$started = (int) ($_SESSION['zalo_auth_started'] ?? 0);
$state = (string) ($_SESSION['zalo_state'] ?? '');
$verifier = (string) ($_SESSION['zalo_verifier'] ?? '');
unset($_SESSION['zalo_auth_started'], $_SESSION['zalo_state'], $_SESSION['zalo_verifier']);
$code = (string) ($_GET['code'] ?? '');

if ($started < time() - 1200 || $state === '' || !hash_equals($state, (string) ($_GET['state'] ?? ''))) {
    flash('cs', 'bad|Yêu cầu kết nối Zalo đã hết hạn hoặc không hợp lệ. Bấm "Kết nối Zalo OA" lại.');
} elseif ($code === '' || strlen($code) > 2000) {
    flash('cs', 'bad|Zalo không gửi mã cấp quyền (có thể anh đã bấm Huỷ).');
} else {
    try {
        $name = Zalo::handleCallback($code, $verifier, preg_replace('/\D/', '', (string) ($_GET['oa_id'] ?? '')) ?? '');
        Records::log('create', 'zalo_oas', 0, 'Kết nối Zalo OA: ' . $name);
        flash('cs', 'ok|Đã kết nối Zalo OA ' . $name . '. Bấm "Cập nhật ngay" để lấy tin nhắn.');
    } catch (Throwable $e) {
        flash('cs', 'bad|' . ($e instanceof ZaloError ? $e->getMessage() : 'Lỗi khi lưu kết nối: ' . $e->getMessage()));
    }
}
redirect(url('tin-nhan-kh', ['tab' => 'zalo']));

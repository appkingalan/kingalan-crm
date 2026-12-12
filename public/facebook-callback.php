<?php
declare(strict_types=1);

/**
 * Facebook chuyển trình duyệt về đây sau khi quản lý trang cấp quyền:
 *   /facebook-callback.php?code=...&state=...
 * Địa chỉ này phải có trong "Valid OAuth Redirect URIs" của app trên developers.facebook.com.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

if (!Auth::check()) {
    flash('cs', 'bad|Phiên đăng nhập CRM đã hết. Hãy đăng nhập rồi bấm "Kết nối Facebook" lại.');
    redirect(url('login'));
}

$started = (int) ($_SESSION['fb_auth_started'] ?? 0);
$state = (string) ($_SESSION['fb_state'] ?? '');
unset($_SESSION['fb_auth_started'], $_SESSION['fb_state']);
$code = (string) ($_GET['code'] ?? '');

if ($started < time() - 1200 || $state === '' || !hash_equals($state, (string) ($_GET['state'] ?? ''))) {
    flash('cs', 'bad|Yêu cầu kết nối đã hết hạn hoặc không hợp lệ. Bấm "Kết nối Facebook" lại.');
} elseif ($code === '' || strlen($code) > 2000) {
    flash('cs', 'bad|Facebook không gửi mã cấp quyền (có thể anh đã bấm Huỷ).');
} else {
    try {
        $names = Facebook::handleCallback($code);
        Records::log('create', 'fb_pages', 0, 'Kết nối Fanpage: ' . implode(', ', $names));
        flash('cs', 'ok|Đã kết nối ' . count($names) . ' Fanpage: ' . implode(', ', $names) . '. Bấm "Cập nhật ngay" để lấy tin nhắn.');
    } catch (Throwable $e) {
        flash('cs', 'bad|' . ($e instanceof FacebookError ? $e->getMessage() : 'Lỗi khi lưu kết nối: ' . $e->getMessage()));
    }
}
redirect(url('tin-nhan-kh', ['tab' => 'facebook']));

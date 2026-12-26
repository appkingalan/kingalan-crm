<?php
declare(strict_types=1);

/**
 * TikTok Shop chuyển trình duyệt về đây sau khi chủ shop cấp quyền:
 *   /tiktok-callback.php?code=...&state=...
 * Địa chỉ này phải khớp "Redirect URL" khai báo trong app trên partner.tiktokshop.com.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

if (!Auth::check()) {
    flash('tiktok', 'bad|Phiên đăng nhập CRM đã hết. Hãy đăng nhập rồi bấm "Kết nối TikTok Shop" lại.');
    redirect(url('login'));
}

// Chỉ nhận khi chính người đang đăng nhập vừa bấm "Kết nối" (trong 20 phút), chống giả mạo.
$expected = (string) ($_SESSION['tiktok_state'] ?? '');
$started = (int) ($_SESSION['tiktok_auth_started'] ?? 0);
$mode = (string) ($_SESSION['tiktok_app_mode'] ?? ''); // 'moi' = đổi sang app mới, 'moi-ep' = đổi dù thiếu quyền
unset($_SESSION['tiktok_state'], $_SESSION['tiktok_auth_started'], $_SESSION['tiktok_app_mode']);

$code = (string) ($_GET['code'] ?? '');
$state = (string) ($_GET['state'] ?? '');

if ($expected === '' || $started < time() - 1200) {
    flash('tiktok', 'bad|Yêu cầu kết nối đã hết hạn. Bấm "Kết nối TikTok Shop" lại.');
} elseif (!hash_equals($expected, $state)) {
    flash('tiktok', 'bad|Mã xác nhận không khớp. Bấm "Kết nối TikTok Shop" lại từ trang CRM.');
} elseif ($code === '' || !preg_match('/^[A-Za-z0-9_\-.]{1,512}$/', $code)) {
    flash('tiktok', 'bad|TikTok không gửi mã cấp quyền (có thể anh đã bấm Huỷ).');
} else {
    try {
        if ($mode !== '') {
            if (!Perm::isManager()) {
                throw new TikTokShopError('Chỉ quản lý / quản trị mới được đổi app TikTok.');
            }
            $r = TikTokShop::switchApp($code, $mode === 'moi-ep');
            if (!$r['shops']) {
                $_SESSION['tiktok_app_missing'] = $r['missing'];
                flash('tiktok', 'bad|Chưa đổi, shop vẫn chạy app cũ. App mới còn thiếu ' . count($r['missing']) . ' quyền, xem danh sách ở mục "Đổi sang app TikTok mới" bên dưới.');
            } else {
                Records::log('Đổi app TikTok Shop', 'tiktok_shops', 0, implode(', ', $r['shops']) . ($mode === 'moi-ep' ? ' · chấp nhận thiếu quyền: ' . implode(', ', $_SESSION['tiktok_app_missing'] ?? []) : ''));
                unset($_SESSION['tiktok_app_missing']);
                flash('tiktok', 'ok|' . implode(', ', $r['shops']) . ' đang chạy bằng app TikTok mới. Đơn, sản phẩm và tin nhắn cũ giữ nguyên.');
            }
            redirect(url('tiktok'));
        }
        $names = TikTokShop::handleCallback($code);
        flash('tiktok', 'ok|Đã kết nối TikTok Shop: ' . implode(', ', $names) . '. Bấm "Đồng bộ ngay" để lấy đơn hàng, sản phẩm và tồn kho.');
    } catch (Throwable $e) {
        flash('tiktok', 'bad|' . ($e instanceof TikTokShopError ? $e->getMessage() : 'Lỗi khi lưu kết nối: ' . $e->getMessage()));
    }
}
redirect(url('tiktok'));

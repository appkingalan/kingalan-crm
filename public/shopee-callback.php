<?php
declare(strict_types=1);

/**
 * Shopee chuyển trình duyệt về đây sau khi chủ shop cấp quyền:
 *   /shopee-callback.php?code=...&shop_id=...   (hoặc main_account_id=... với tài khoản chính)
 * Địa chỉ này phải khớp "Redirect URL Domain" khai báo trên open.shopee.com.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

if (!Auth::check()) {
    flash('shopee', 'bad|Phiên đăng nhập CRM đã hết. Hãy đăng nhập rồi bấm "Kết nối shop Shopee" lại.');
    redirect(url('login'));
}

// Chỉ nhận khi chính người đang đăng nhập vừa bấm "Kết nối" (trong 20 phút), chống giả mạo.
$started = (int) ($_SESSION['shopee_auth_started'] ?? 0);
unset($_SESSION['shopee_auth_started']);

$code = (string) ($_GET['code'] ?? '');
$shopId = (int) ($_GET['shop_id'] ?? 0);
$mainId = (int) ($_GET['main_account_id'] ?? 0);

if ($started < time() - 1200) {
    flash('shopee', 'bad|Yêu cầu kết nối đã hết hạn. Bấm "Kết nối shop Shopee" lại.');
} elseif ($code === '' || !preg_match('/^[A-Za-z0-9]{1,128}$/', $code)) {
    flash('shopee', 'bad|Shopee không gửi mã cấp quyền (có thể anh đã bấm Huỷ).');
} else {
    try {
        $ids = Shopee::handleCallback($code, $shopId, $mainId);
        flash('shopee', 'ok|Đã kết nối ' . count($ids) . ' shop Shopee. Bấm "Đồng bộ ngay" để lấy đơn hàng và sản phẩm.');
    } catch (Throwable $e) {
        flash('shopee', 'bad|' . ($e instanceof ShopeeError ? $e->getMessage() : 'Lỗi khi lưu kết nối: ' . $e->getMessage()));
    }
}
redirect(url('shopee'));

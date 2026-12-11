<?php
declare(strict_types=1);

/**
 * TikTok API for Business chuyển trình duyệt về đây sau khi chủ tài khoản quảng cáo cấp quyền:
 *   /tiktok-ads-callback.php?auth_code=...&state=...
 * Địa chỉ này phải khớp "Advertiser redirect URL" của app trên business-api.tiktok.com.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

if (!Auth::check()) {
    flash('tiktok-ads', 'bad|Phiên đăng nhập CRM đã hết. Hãy đăng nhập rồi bấm "Kết nối tài khoản quảng cáo" lại.');
    redirect(url('login'));
}

$expected = (string) ($_SESSION['tiktok_ads_state'] ?? '');
$started = (int) ($_SESSION['tiktok_ads_started'] ?? 0);
unset($_SESSION['tiktok_ads_state'], $_SESSION['tiktok_ads_started']);

$code = (string) ($_GET['auth_code'] ?? $_GET['code'] ?? '');
$state = (string) ($_GET['state'] ?? '');

if ($expected === '' || $started < time() - 1200) {
    flash('tiktok-ads', 'bad|Yêu cầu kết nối đã hết hạn. Bấm "Kết nối tài khoản quảng cáo" lại.');
} elseif (!hash_equals($expected, $state)) {
    flash('tiktok-ads', 'bad|Mã xác nhận không khớp. Bấm "Kết nối tài khoản quảng cáo" lại từ trang CRM.');
} elseif ($code === '' || !preg_match('/^[A-Za-z0-9_\-.]{1,512}$/', $code)) {
    flash('tiktok-ads', 'bad|TikTok không gửi mã cấp quyền (có thể anh đã bấm Huỷ).');
} else {
    try {
        $names = TikTokAds::handleCallback($code);
        Records::log('Kết nối QC TikTok', 'tiktok_ads', 0, implode(', ', $names));
        flash('tiktok-ads', 'ok|Đã kết nối tài khoản quảng cáo: ' . implode(', ', $names) . '. Bấm "Đồng bộ ngay" để lấy chiến dịch và số liệu.');
    } catch (Throwable $e) {
        flash('tiktok-ads', 'bad|' . ($e instanceof TikTokAdsError ? $e->getMessage() : 'Lỗi khi lưu kết nối: ' . $e->getMessage()));
    }
}
redirect(url('tiktok-ads'));

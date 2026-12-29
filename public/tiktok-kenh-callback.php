<?php
declare(strict_types=1);

/**
 * TikTok chuyển trình duyệt về đây sau khi 1 kênh aff đăng nhập cấp quyền (Login Kit):
 *   /tiktok-kenh-callback.php?code=...&scopes=...&state=...
 * Địa chỉ này phải khai báo ở "Redirect URI" của Login Kit trên developers.tiktok.com.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

if (!Auth::check()) {
    flash('login', 'Phiên đăng nhập CRM đã hết. Đăng nhập rồi kết nối kênh lại.');
    redirect(url('login'));
}
$o = $_SESSION['kenh_aff_auth'] ?? null;
unset($_SESSION['kenh_aff_auth']);
$code = is_string($_GET['code'] ?? null) ? $_GET['code'] : '';
$state = is_string($_GET['state'] ?? null) ? $_GET['state'] : '';
$to = url('kenh-aff');
if (!is_array($o) || $o['at'] < time() - 1200 || !hash_equals($o['state'], $state) || !Perm::grants('marketing')) {
    flash('kenh-aff', 'bad|Yêu cầu kết nối đã hết hạn hoặc không hợp lệ. Bấm Kết nối ở kênh cần nối lại.');
} elseif ($code === '' || strlen($code) > 2000) {
    $why = is_string($_GET['error_description'] ?? null) ? mb_substr($_GET['error_description'], 0, 200) : '';
    flash('kenh-aff', 'bad|TikTok chưa cấp quyền cho kênh' . ($why !== '' ? ' (' . $why . ')' : '') . '. Kiểm tra kênh đã có trong Target users của Sandbox chưa rồi kết nối lại.');
} else {
    try {
        $c = AffChannels::connect((int) $o['id'], (int) $o['app'], $code);
        Records::log('Kết nối kênh aff', 'ka_aff_channels', (int) $c['id'], '@' . $c['username']);
        $msg = 'ok|Đã kết nối @' . $c['username'] . '.';
        try {
            $msg .= ' Đã lấy ' . num(AffChannels::sync((int) $c['id'], time() + 25)) . ' video, video cũ hơn tự lấy tiếp trong nền.';
        } catch (Throwable $e) {
            $msg = 'warn|Đã kết nối @' . $c['username'] . ' nhưng chưa lấy được video: ' . $e->getMessage();
        }
        flash('kenh-aff', $msg);
    } catch (Throwable $e) {
        flash('kenh-aff', 'bad|' . ($e instanceof AffChannelError ? $e->getMessage() : 'Lỗi khi lưu kết nối: ' . $e->getMessage()));
    }
}
redirect($to);

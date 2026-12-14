<?php
declare(strict_types=1);

/**
 * Kiểm tra quyền + đồng bộ số liệu phiên LIVE TikTok (Studio Live KA). Deploy chạy file này.
 * Log GitHub Actions là công khai (repo public): chỉ in có / không và số lượng, không in tên shop, doanh thu hay token.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
try {
    if (!TikTokShop::configured() || !TikTokShop::shops()) {
        echo "LIVE TikTok: chưa cấu hình / chưa kết nối shop.\n";
        exit(0);
    }
    foreach (TikTokShop::shops() as $i => $shop) {
        $d = TikTokShop::diagnose((string) $shop['shop_id']);
        $sc = is_array($d['granted_scopes'] ?? null) ? $d['granted_scopes'] : [];
        echo 'Shop #' . ($i + 1) . ': token cập nhật ' . $d['token_updated'] . ', quyền Analytics (' . TikTokLive::SCOPE . '): '
            . ($sc ? (in_array(TikTokLive::SCOPE, $sc, true) ? 'CÓ' : 'CHƯA') : 'không đọc được (' . mb_substr((string) ($d['refresh_error'] ?? ''), 0, 120) . ')') . "\n";
    }
    echo (TikTokLive::sync(true) ?? 'không chạy') . "\n";
    $s = TikTokLive::state();
    echo 'Số phiên LIVE đã lưu: ' . $s['count'] . ', TikTok có số liệu đến: ' . ($s['latest'] ?: '-') . ', phiên bản API: ' . (Settings::get('tt_live_ver') ?: '-') . "\n";
    if ($s['error'] !== '') {
        echo 'Lỗi: ' . $s['error'] . "\n";
    }
} catch (Throwable $e) {
    echo 'LIVE TikTok lỗi: ' . $e->getMessage() . "\n";
}

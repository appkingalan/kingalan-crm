<?php
declare(strict_types=1);

/**
 * Đồng bộ tự động TikTok Shop (đơn hàng + sản phẩm + tồn kho) cho tất cả shop đã kết nối,
 * đồng thời làm mới token để kết nối không bị hết hạn.
 *
 * aaPanel > Cron > Add Cron: Type "Shell Script", chạy mỗi 30 phút, nội dung:
 *   /www/server/php/83/bin/php /www/wwwroot/app.kingalan.com.vn/bin/tiktok-sync.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
set_time_limit(1500);

if (!TikTokShop::configured()) {
    fwrite(STDERR, "Chưa khai báo TIKTOK_APP_KEY / TIKTOK_APP_SECRET trong .env\n");
    exit(1);
}
$exit = 0;
foreach (TikTokShop::shops() as $shop) {
    $id = (string) $shop['shop_id'];
    try {
        $r = TikTokShop::sync($id, 600);
        printf("[%s] Shop %s %s: %d đơn, %d SKU%s\n", date('Y-m-d H:i'), $id, $shop['shop_name'],
            $r['orders'], $r['products'], $r['done'] ? '' : ' (còn tiếp, lần sau chạy tiếp)');
    } catch (Throwable $e) {
        $exit = 1;
        printf("[%s] Shop %s LỖI: %s\n", date('Y-m-d H:i'), $id, $e->getMessage());
    }
}
exit($exit);

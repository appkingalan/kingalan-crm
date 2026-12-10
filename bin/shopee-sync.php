<?php
declare(strict_types=1);

/**
 * Đồng bộ tự động Shopee (đơn hàng + sản phẩm) cho tất cả shop đã kết nối,
 * đồng thời làm mới token để kết nối không bị hết hạn.
 *
 * aaPanel > Cron > Add Cron: Type "Shell Script", chạy mỗi 30 phút, nội dung:
 *   /www/server/php/83/bin/php /www/wwwroot/app.kingalan.com.vn/bin/shopee-sync.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
set_time_limit(1500);

if (!Shopee::configured()) {
    fwrite(STDERR, "Chưa khai báo SHOPEE_PARTNER_ID / SHOPEE_PARTNER_KEY trong .env\n");
    exit(1);
}
$exit = 0;
foreach (Shopee::shops() as $shop) {
    $id = (int) $shop['shop_id'];
    try {
        $r = Shopee::sync($id, 600);
        printf("[%s] Shop %d %s: %d đơn, %d sản phẩm%s\n", date('Y-m-d H:i'), $id, $shop['shop_name'],
            $r['orders'], $r['products'], $r['done'] ? '' : ' (còn tiếp, lần sau chạy tiếp)');
    } catch (Throwable $e) {
        $exit = 1;
        printf("[%s] Shop %d LỖI: %s\n", date('Y-m-d H:i'), $id, $e->getMessage());
    }
}
exit($exit);

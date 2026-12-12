<?php
declare(strict_types=1);

/**
 * Tự đồng bộ TikTok Shop (đơn, SKU, tiền về ví, làm mới token) + Quảng cáo GMV Max 3 ngày gần nhất.
 * Deploy tự cài crontab chạy file này mỗi 10 phút (user SSH). Có thể thêm tay ở aaPanel > Cron:
 *   /www/server/php/83/bin/php /www/wwwroot/app.kingalan.com.vn/bin/tiktok-sync.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
set_time_limit(600);
foreach (AutoSync::run(540, true) as $line) {
    printf("[%s] %s\n", date('Y-m-d H:i'), $line);
}

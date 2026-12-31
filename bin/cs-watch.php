<?php
declare(strict_types=1);

/**
 * Dò tin nhắn khách mới mỗi phút và báo ngay cho người trực (app/CsNotify.php). Deploy tự cài crontab.
 * --kiem-tra: hỏi mọi kênh 1 lần và in số lượng (không in tên hay nội dung của khách).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
$check = in_array('--kiem-tra', $argv, true);
set_time_limit(120);
$pdo = Records::pdo();
$st = $pdo?->prepare('SELECT GET_LOCK(?, ?)');
$st?->execute(['ka_cs_watch', $check ? 55 : 0]);
if (!$st || (int) $st->fetchColumn() !== 1) {
    echo $check ? "Tin nhắn khách: đang có lượt dò khác chạy.\n" : '';
    exit; // lượt trước chưa xong
}
try {
    CsInbox::db();
    $res = CsNotify::watch(time() + 50, $check);
    $n = CsNotify::run();
    foreach ($res as $pf => $r) {
        if ($check || $r['errors']) {
            printf("[%s] Tin nhắn %s: %d tài khoản đọc được, %d lỗi%s\n", date('Y-m-d H:i'), CsInbox::PLATFORMS[$pf], $r['ok'], count($r['errors']), $r['errors'] ? ' (' . mb_substr($r['errors'][0], 0, 250) . ')' : '');
        }
    }
    if ($check || $n) {
        printf("[%s] Đã báo %d khách nhắn mới\n", date('Y-m-d H:i'), $n);
    }
    if ($check) {
        printf("[%s] Thông báo đẩy điện thoại: %s\n", date('Y-m-d H:i'), WebPush::health());
    }
} catch (Throwable $e) {
    printf("[%s] Dò tin nhắn khách lỗi: %s\n", date('Y-m-d H:i'), $e->getMessage());
    exit(1);
}

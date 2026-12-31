<?php
declare(strict_types=1);

/**
 * Thông báo nghỉ Tết Dương lịch 2027 tới mọi tài khoản đang dùng (chuông + đẩy điện thoại). Deploy gọi, mỗi người chỉ nhận 1 lần;
 * tài khoản cấp thêm trước hết ngày 1/1 vẫn nhận ở lần deploy sau. Log deploy công khai: chỉ in số lượng,
 * tên người chưa nhận được gửi riêng cho chủ công ty trong CRM.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/app/bootstrap.php';
if (date('Y-m-d') > '2027-01-01') {
    exit;
}
$body = 'THÔNG BÁO NGHỈ TẾT DƯƠNG LỊCH 2027: Công ty nghỉ thứ Sáu ngày 1/1/2027, đi làm lại từ thứ Bảy ngày 2/1/2027. Chúc cả nhà KING ALAN năm mới vui vẻ, nhiều sức khoẻ! 😄 Thơ vui cuối năm (đùa thôi nhé): "Trăm năm trong cõi người ta / Nhận xong thưởng Tết là ta cáo từ (nếu đứa nào muốn)"';
try {
    $has = static fn (): array => array_map('strval', array_column(Records::query('SELECT DISTINCT username FROM ka_notifications WHERE body = ?', [$body]), 'username'));
    $users = Records::query('SELECT username, name, last_seen FROM users WHERE active = 1');
    if (!$users) {
        throw new RuntimeException('không đọc được danh sách tài khoản');
    }
    $before = $has();
    $new = array_filter($users, static fn ($u) => !in_array((string) $u['username'], $before, true));
    foreach ($new as $u) {
        Notify::send((string) $u['username'], 'calendar', $body, url('thong-bao'));
    }
    $push = WebPush::flush();
    $after = $has();
    $miss = count(array_filter($users, static fn ($u) => !in_array((string) $u['username'], $after, true)));
    $on = WebPush::counts();
    $active = array_map(static fn ($u) => mb_strtolower((string) $u['username']), $users);
    $none = array_column(array_filter(Records::query("SELECT name, username FROM ka_employees WHERE COALESCE(status, '') <> 'Nghỉ việc'"),
        static fn ($e) => !in_array(mb_strtolower((string) $e['username']), $active, true)), 'name');
    $never = array_column(array_filter($users, static fn ($u) => empty($u['last_seen'])), 'name');
    $quiet = array_column(array_filter($users, static fn ($u) => !empty($u['last_seen']) && empty($on[$u['username']])), 'name');
    printf("Thông báo nghỉ Tết Dương lịch: %d tài khoản đang dùng, vừa gửi %d, thiếu %d; đẩy tới %d máy, lỗi %d.\n", count($users), count($new), $miss, $push['sent'], $push['failed']);
    printf("Chưa tới được ngay: %d nhân viên chưa có tài khoản, %d chưa từng vào CRM, %d đã vào nhưng chưa bật thông báo.\n", count($none), count($never), count($quiet));
    if ($new && !$before && ($owner = RevLock::owner()) !== '') {
        foreach (['chưa có tài khoản hoặc chưa từng vào CRM, cần báo qua Zalo' => array_merge($none, $never), 'chưa bật thông báo trên máy, chỉ thấy khi mở CRM' => $quiet] as $why => $list) {
            if ($list) {
                Notify::send($owner, 'users', 'Thông báo nghỉ Tết Dương lịch: ' . count($list) . ' người ' . $why . ': ' . implode(', ', $list) . '.', url('tai-khoan'));
            }
        }
        WebPush::flush();
    }
    exit($miss ? 1 : 0);
} catch (Throwable $e) {
    echo 'Thông báo nghỉ Tết Dương lịch lỗi: ' . $e->getMessage() . "\n";
    exit(1);
}

<?php
declare(strict_types=1);

/**
 * Phần xử lý của bin/dat-lai-mat-khau.sh (chạy tệp .sh, không chạy thẳng tệp này).
 *   --xem              các tài khoản quản trị + lần đăng nhập gần đây (để nhận ra máy lạ)
 *   --kiem-tra TÊN     có đúng là tài khoản quản trị đang mở không
 *   --dat TÊN          đọc mật khẩu mới (2 dòng) từ stdin rồi lưu, đăng xuất mọi máy của tài khoản đó
 * Deploy KHÔNG được gọi tệp này: log GitHub Actions là công khai.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
$stop = static function (string $msg): never {
    echo $msg, "\n";
    exit(1);
};
if (!Users::pdo() || !Records::ready()) {
    $stop('Chưa kết nối được cơ sở dữ liệu. ' . (Users::lastError() ?? ''));
}
$op = $argv[1] ?? '';
$admins = array_filter(Users::all(), static fn ($u) => $u['level'] === 'admin');
// Đi từ bản mới về cũ. Mật khẩu đang dùng có trong những bản sao lưu nào => biết nó bị đổi vào khoảng nào (chỉ so chuỗi băm, không in ra)
$since = static function (string $hash): string {
    $old = '';
    foreach (Backup::files(Backup::dir()) as $f) {
        if (!($h = @gzopen(Backup::dir() . '/' . $f, 'rb'))) {
            continue;
        }
        $has = false;
        for ($tail = ''; !gzeof($h) && !$has; $tail = substr($buf, -80)) {
            $buf = $tail . (string) gzread($h, 1 << 20);
            $has = str_contains($buf, $hash);
        }
        gzclose($h);
        if (!$has) {
            return 'ĐÃ ĐỔI sau bản sao lưu ' . $f . ($old !== '' ? ', trước bản ' . $old : '');
        }
        $old = $f;
    }
    return $old !== '' ? 'không đổi, ít nhất từ bản sao lưu ' . $old : 'không rõ (user này không có bản sao lưu để so)';
};
if ($op === '--xem') {
    echo "TÀI KHOẢN QUẢN TRỊ\n";
    foreach ($admins as $u) {
        $bad = (int) Security::q("SELECT COUNT(*) c FROM ka_security_events WHERE kind = 'sai-mat-khau' AND level = 'thap' AND username = ? AND created_at >= NOW() - INTERVAL 7 DAY", [$u['username']])[0]['c'];
        echo '  ', $u['username'], '  |  ', $u['name'], '  |  dùng gần nhất: ', $u['last_seen'] ?? 'chưa lần nào',
            '  |  sai mật khẩu 7 ngày qua: ', $bad, (int) $u['active'] ? '' : '  |  ĐANG BỊ KHOÁ', "\n";
        echo '      mật khẩu: ', $since((string) Users::find($u['username'])['password_hash']), "\n";
        foreach (Records::query("SELECT created_at, username, summary, ip FROM ka_activity WHERE entity = 'users' AND record_id = ? ORDER BY id DESC LIMIT 5", [$u['id']]) as $a) {
            echo '      thay đổi: ', $a['created_at'], ' bởi ', $a['username'], ' (IP ', $a['ip'] ?: '-', '): ', $a['summary'], "\n";
        }
        foreach (array_slice(Security::devices($u['username']), 0, 5) as $d) {
            echo '      máy: ', $d['label'], ', IP ', $d['ip'], ', dùng gần nhất ', $d['last_seen'], $d['status'] === 'blocked' ? ' (đã chặn)' : '', "\n";
        }
    }
    $env = mb_strtolower((string) env('KA_ADMIN_USER', ''));
    if (Auth::configured() && !Users::find($env)) {
        echo '  Ngoài ra "', $env, '" là tài khoản dự phòng khai báo trong tệp .env (mật khẩu ở dòng KA_ADMIN_PASSWORD), không đặt lại bằng lệnh này.', "\n";
    }
    exit($admins ? 0 : 1);
}
$name = mb_strtolower(trim((string) ($argv[2] ?? '')));
$u = array_values(array_filter($admins, static fn ($a) => $a['username'] === $name))[0] ?? null;
if (!$u) {
    $stop('Không có tài khoản quản trị tên "' . $name . '". Chưa đổi gì.');
}
if (!(int) $u['active']) {
    $stop('Tài khoản này đang bị khoá, đổi mật khẩu cũng không vào được. Chưa đổi gì.');
}
if ($op === '--kiem-tra') {
    exit(0);
}
if ($op !== '--dat') {
    $stop('Chạy: bash bin/dat-lai-mat-khau.sh');
}
$p1 = rtrim((string) fgets(STDIN), "\r\n");
$p2 = rtrim((string) fgets(STDIN), "\r\n");
if ($msg = Users::validate(null, $p1, $p2)) {
    $stop($msg . ' Chưa đổi gì, chạy lại lệnh để thử lại.');
}
Users::setPassword($name, $p1);
if (!password_verify($p1, (string) Users::find($name)['password_hash'])) {
    $stop('Chưa lưu được mật khẩu mới.');
}
// Gỡ mọi máy (trừ máy đã chặn) => phiên đang mở ở máy khác bị đăng xuất, phòng khi người khác đang vào bằng mật khẩu cũ
Security::q("DELETE FROM ka_devices WHERE username = ? AND status <> 'blocked'", [$name]);
Records::log('sua', 'users', (int) $u['id'], 'Đặt lại mật khẩu ' . $name . ' trên máy chủ');
$msg = 'Mật khẩu tài khoản ' . $name . ' vừa được đặt lại trên máy chủ, mọi máy đã bị đăng xuất.';
Security::event('dat-lai-mk', 'vua', $name, $msg);
Security::notifyAdmins('shield', $msg . ' Nếu không phải anh làm, kiểm tra ngay.', url('bao-mat'));
echo "Xong. Đăng nhập bằng tên \"$name\" và mật khẩu vừa đặt. Nếu trang đăng nhập đang báo khoá 5 phút thì chờ hết hoặc mở cửa sổ ẩn danh.\n";

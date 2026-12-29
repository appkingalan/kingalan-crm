<?php
declare(strict_types=1);
// Chờ máy chủ ngoài thì nhả khoá phiên: tab khác ghi được, xong mở lại phiên với dữ liệu mới nhất
require dirname(__DIR__) . '/app/bootstrap.php';
$bad = 0;
$ok = static function (bool $c, string $m) use (&$bad): void { $bad += $c ? 0 : 1; fwrite(STDERR, ($c ? 'OK   ' : 'FAIL ') . $m . "\n"); };
$dir = sys_get_temp_dir() . '/ka_ses_' . getmypid();
mkdir($dir);
session_save_path($dir);
session_id('kiemthu' . getmypid());
session_start(['use_cookies' => 0, 'cache_limiter' => '']);
$_SESSION['a'] = 1;
$file = $dir . '/sess_' . session_id();
$r = off_session(static function () use ($file, $ok): string {
    $ok(session_status() !== PHP_SESSION_ACTIVE, 'đang chờ: phiên đã nhả');
    $f = fopen($file, 'r+');
    $ok(flock($f, LOCK_EX | LOCK_NB), 'tab khác lấy được khoá phiên');
    $ok(str_contains((string) stream_get_contents($f), 'a|i:1'), 'dữ liệu trước lúc chờ đã lưu');
    file_put_contents($file, 'a|i:1;b|i:2;');
    fclose($f);
    return 'xong';
});
$ok($r === 'xong', 'trả đúng kết quả');
$ok(session_status() === PHP_SESSION_ACTIVE && ($_SESSION['b'] ?? 0) === 2, 'mở lại phiên, thấy dữ liệu tab khác vừa ghi');
try {
    off_session(static fn () => throw new RuntimeException('x'));
    $ok(false, 'lỗi phải được ném ra');
} catch (RuntimeException) {
    $ok(session_status() === PHP_SESSION_ACTIVE, 'gọi lỗi vẫn mở lại phiên');
}
session_write_close();
$ok(off_session(static fn () => 5) === 5 && session_status() !== PHP_SESSION_ACTIVE, 'phiên đã nhả từ trước thì giữ nguyên');
unlink($file);
rmdir($dir);
fwrite(STDERR, $bad ? "Khoá phiên: $bad lỗi\n" : "Khoá phiên: đạt hết\n");
exit($bad ? 1 : 0);

<?php
declare(strict_types=1);
/** Sổ lỗi: gộp đúng, không nhận báo cáo rác, không ghi nội dung lỗi có dữ liệu. */
$f = sys_get_temp_dir() . '/ka-loi-' . getmypid() . '.log';
putenv('ERROR_LOG_FILE=' . $f);
$_ENV['ERROR_LOG_FILE'] = $f;
require dirname(__DIR__) . '/app/bootstrap.php';
$bad = 0;
$ok = static function (string $m, bool $c) use (&$bad): void { echo $c ? 'OK   ' : 'FAIL ', $m, "\n"; $bad += $c ? 0 : 1; };
$_SESSION = [];
ErrorLog::crash(new RuntimeException('khách 0912345678'), 'kho');
ErrorLog::crash(new RuntimeException('khách khác'), 'kho');
$line = (string) file_get_contents($f);
$ok('không ghi nội dung lỗi máy chủ', !str_contains($line, '0912345678') && str_contains($line, 'RuntimeException tests/test_error_log.php:'));
ErrorLog::fromBrowser(['loai' => 'loi', 'trang' => 'ql orders', 'loi' => "x is undefined\tgiả\n dòng @ app.js:3"]);
ErrorLog::fromBrowser(['loai' => 'cham', 'trang' => 'kho', 'loi' => 'hiện sau 6.0s']);
ErrorLog::fromBrowser(['loai' => 'cham', 'trang' => 'kho', 'loi' => 'hiện sau 7.0s']);
ErrorLog::fromBrowser(['trang' => '<script>', 'loi' => 'x']);
ErrorLog::fromBrowser(['trang' => ['a'], 'loi' => ['b']]);
file_put_contents($f, "2001-01-01 00:00:00\tmay-chu\tcu\tcũ\nrác\n", FILE_APPEND);
$r = ErrorLog::recent();
$ok('gộp theo lỗi, lỗi trước trang chậm, bỏ dòng cũ và rác', count($r) === 4 && $r[count($r) - 1]['kind'] === 'cham' && $r[count($r) - 1]['n'] === 2 && !in_array('cu', array_column($r, 'page'), true));
for ($i = 0; $i < 40; $i++) {
    ErrorLog::fromBrowser(['trang' => 'kho', 'loi' => 'lặp ' . $i]);
}
$ok('mỗi phiên tối đa 20 dòng', $_SESSION['_err_n'] === 20);
ErrorLog::crash(new ErrorException('Allowed memory size of 134217728 bytes exhausted', 0, E_ERROR, BASE_PATH . '/app/X.php', 5), 'kho');
$ok('hết bộ nhớ được ghi rõ', str_contains((string) file_get_contents($f), 'Hết bộ nhớ app/X.php:5'));
$k = proc_open([PHP_BINARY, '-d', 'memory_limit=48M', '-r', 'putenv("ERROR_LOG_FILE=' . $f . '"); require "' . BASE_PATH . '/app/bootstrap.php"; $_GET["p"] = "thu-hm"; register_shutdown_function("fatal_guard"); $a = str_repeat("x", 60000000);'], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']], $pp);
$out = stream_get_contents($pp[1]);
proc_close($k);
$ok('hết bộ nhớ thật: vẫn hiện trang báo lỗi và ghi sổ', str_contains($out, 'Trang này đang gặp lỗi') && str_contains((string) file_get_contents($f), "thu-hm\tHết bộ nhớ"));
@unlink($f);
echo $bad ? "FAIL\n" : "Sổ lỗi: đạt hết\n";
exit($bad ? 1 : 0);

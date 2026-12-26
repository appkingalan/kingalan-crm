<?php
declare(strict_types=1);

/**
 * Sao lưu CSDL (tự chạy mỗi đêm trong bin/tiktok-sync.php). Chạy tay trên máy chủ, đúng user cài cron:
 *   php bin/backup.php                              sao lưu ngay
 *   php bin/backup.php --neu-chua                   chỉ chạy khi 24 giờ qua chưa có bản nào (deploy dùng)
 *   php bin/backup.php --danh-sach                  xem các bản đang giữ
 *   php bin/backup.php --khoi-phuc TEP --vao CSDL   khôi phục vào một CSDL TRỐNG khác (không bao giờ ghi đè CSDL đang có bảng)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
$arg = array_slice($argv, 1);
$opt = static fn (string $k): ?string => ($i = array_search($k, $arg, true)) !== false ? ($arg[$i + 1] ?? '') : null;
try {
    if (in_array('--danh-sach', $arg, true)) {
        foreach (Backup::files(Backup::dir()) as $f) {
            printf("%s  %.1f MB\n", $f, filesize(Backup::dir() . '/' . $f) / 1048576);
        }
        exit;
    }
    if (($file = $opt('--khoi-phuc')) !== null) {
        $db = (string) $opt('--vao');
        $path = str_contains($file, '/') ? $file : Backup::dir() . '/' . $file;
        if ($file === '' || $db === '' || !is_file($path)) {
            throw new RuntimeException('Cần: --khoi-phuc TEP --vao TEN_CSDL_TRONG (tạo CSDL trống ở aaPanel trước).');
        }
        $pdo = Backup::connect($db);
        if ($pdo->query('SHOW TABLES')->fetchAll()) {
            throw new RuntimeException('CSDL ' . $db . ' đang có bảng. Chỉ khôi phục vào CSDL trống để không ghi đè dữ liệu.');
        }
        echo 'Đã khôi phục ', Backup::restore($path, $pdo), " bảng vào $db. Kiểm tra xong thì đổi DB_DATABASE trong .env sang $db.\n";
        exit;
    }
    if (in_array('--neu-chua', $arg, true)) {
        $out = Backup::cron(true);
        $s = Backup::status();
        echo 'Sao lưu: ', $out ? implode("\n", $out) : ($s ? Backup::line($s) : 'chưa có bản nào.'), "\n";
        exit($out && str_starts_with($out[0], 'LỖI') ? 1 : 0);
    }
    $r = Backup::run();
    Settings::set('backup_ok', json_encode(['at' => time()] + $r));
    echo Backup::line(['at' => time()] + $r), "\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Sao lưu lỗi: ' . $e->getMessage() . "\n");
    exit(1);
}

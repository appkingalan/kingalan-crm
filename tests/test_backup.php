<?php
declare(strict_types=1);
/** Sao lưu + khôi phục: nội dung y nguyên, tệp hỏng bị phát hiện, giữ đúng số bản, không đè CSDL đang dùng. */
$dir = sys_get_temp_dir() . '/ka-backup-' . getmypid();
putenv('BACKUP_DIR=' . $dir);
$_ENV['BACKUP_DIR'] = $dir;
require dirname(__DIR__) . '/app/bootstrap.php';
$bad = 0;
$ok = static function (string $what, bool $c) use (&$bad): void {
    echo $c ? 'OK   ' : 'LỖI  ', $what, "\n";
    $bad += $c ? 0 : 1;
};
$throws = static function (callable $f): string {
    try { $f(); } catch (Throwable $e) { return $e->getMessage(); }
    return '';
};
$db = Users::pdo();
$other = env('DB_DATABASE') . '_kp';
$db->exec('DROP TABLE IF EXISTS thu_sl, bak_thu_sl');
$db->exec("CREATE TABLE thu_sl (id INT AUTO_INCREMENT PRIMARY KEY, t LONGTEXT NULL, b BLOB NULL, d DECIMAL(15,2) NULL, ts TIMESTAMP NULL, g DECIMAL(16,2) AS (d * 2) VIRTUAL, c VARCHAR(20) DEFAULT 'a;\nb') DEFAULT CHARSET=utf8mb4 COMMENT='dòng 1\ndòng 2'");
$db->exec('CREATE TABLE bak_thu_sl (id INT)');
$ins = $db->prepare('INSERT INTO thu_sl (t, b, d, ts) VALUES (?, ?, ?, ?)');
$long = str_repeat("Dòng dài 'nháy' \\ \"kép\";\n", 60000); // hơn 1 MB, dài hơn một lần đọc
foreach ([["Bông tẩy trang 😀\r\n'; DROP TABLE x; --\t\\", random_bytes(3000), '1500.50', '2026-12-27 02:00:00'], [null, null, null, null], ['', '', '0', '2026-01-01 00:00:00'], [$long, "\0\x1a\n", '-1', null]] as $r) {
    $ins->execute($r);
}
$db->exec("SET sql_mode = CONCAT(@@sql_mode, ',NO_AUTO_VALUE_ON_ZERO')");
$db->exec("INSERT INTO thu_sl (id, t) VALUES (0, 'mã số 0')");
$db->exec('CREATE DATABASE IF NOT EXISTS `' . $other . '`');
$sum = static fn (string $d): array => array_column($db->query('SELECT id, SHA2(t, 256) t, SHA2(b, 256) b, d, ts, g, c FROM `' . $d . '`.thu_sl ORDER BY id')->fetchAll(PDO::FETCH_NUM), null, 0);
try {
    $r = Backup::run();
    $path = $dir . '/' . $r['file'];
    $ok('tạo tệp sao lưu, chỉ chủ tệp đọc được', is_file($path) && (fileperms($path) & 0777) === 0600 && (fileperms($dir) & 0777) === 0700);
    $ok('không còn bảng tạm sau khi khôi phục thử', !$db->query("SHOW TABLES LIKE 'zz\\_thu%'")->fetchAll());
    $n = Backup::restore($path, Backup::connect($other));
    $ok('khôi phục vào CSDL khác đủ bảng (' . $n . ')', $n === $r['tables'] && $n === count($db->query("SHOW TABLES FROM `$other`")->fetchAll()));
    $ok('nội dung y nguyên (dấu, emoji, nháy, xuống dòng, nhị phân, NULL, số 0, giờ)', $sum((string) env('DB_DATABASE')) === $sum($other) && count($sum($other)) === 5);
    $ok('bỏ qua bảng bak_*', !$db->query("SHOW TABLES FROM `$other` LIKE 'bak\\_%'")->fetchAll());
    $ok('tài khoản đăng nhập cũng khôi phục đủ', $db->query('SELECT COUNT(*) FROM users')->fetchColumn() === $db->query("SELECT COUNT(*) FROM `$other`.users")->fetchColumn());

    $cli = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(BASE_PATH . '/bin/backup.php');
    exec("$cli --khoi-phuc " . escapeshellarg($r['file']) . ' --vao ' . escapeshellarg((string) env('DB_DATABASE')) . ' 2>&1', $o, $code);
    $ok('từ chối khôi phục đè lên CSDL đang có bảng', $code === 1 && str_contains(implode($o), 'đang có bảng'));

    $want = Backup::dump($dir . '/x.gz');
    file_put_contents($dir . '/cut.gz', gzencode(substr((string) gzdecode((string) file_get_contents($dir . '/x.gz')), 0, -12)));
    $ok('tệp cụt bị phát hiện', str_contains($throws(static fn () => Backup::verify($dir . '/cut.gz', $want)), 'cụt'));
    file_put_contents($dir . '/doi.gz', gzencode(str_replace('mã số 0', 'mã số 1', (string) gzdecode((string) file_get_contents($dir . '/x.gz')))));
    $ok('sai một chữ cũng bị phát hiện', str_contains($throws(static fn () => Backup::verify($dir . '/doi.gz', $want)), 'thu_sl'));
    $ok('khôi phục thử lỗi vẫn dọn bảng tạm', !$db->query("SHOW TABLES LIKE 'zz\\_thu%'")->fetchAll());

    putenv('VAULT_KEY=khoa-thu');
    $_ENV['VAULT_KEY'] = 'khoa-thu';
    $ok('chép kèm khoá Kho mật khẩu', Backup::run()['key'] === 'ok' && in_array('khoa-thu', array_map(static fn ($f) => trim((string) file_get_contents($f)), glob($dir . '/vault-*.key') ?: []), true));

    // Khoá do web tạo, cron không đọc được: web gói bằng khoá công khai của cron, cron mở ra
    $store = $dir . '/kho';
    mkdir($store);
    file_put_contents($store . '/vault.key', "khoa-web\n");
    $open = new ReflectionMethod(Backup::class, 'openSealed');
    $first = $open->invoke(null, $dir, $store);
    Backup::webShareKey($store);
    $goi = (string) @file_get_contents($store . '/vault.key.goi');
    $ok('web gói khoá, cron mở được, tệp gói không lộ khoá', $first === '' && $open->invoke(null, $dir, $store) === 'khoa-web'
        && $goi !== '' && !str_contains((string) base64_decode($goi), 'khoa-web') && (fileperms($dir . '/khoa-rieng.pem') & 0777) === 0600);
    array_map('unlink', glob($store . '/*') ?: []);
    rmdir($store);

    $all = [];
    for ($i = 0; $i < 300; $i++) {
        $all[] = 'ka-' . date('Ymd', strtotime("2026-12-27 -$i days")) . '-020000.sql.gz';
    }
    $keep = Backup::keep($all);
    $ok('giữ 14 ngày và bản đầu 6 tháng gần nhất', count($keep) === 20 && $keep[13] === $all[13] && in_array('ka-20260701-020000.sql.gz', $keep, true) && !in_array('ka-20260601-020000.sql.gz', $keep, true));

    touch($dir . '/ghi-chu.txt');
    foreach (array_slice($all, 0, 30) as $f) {
        touch($dir . '/' . $f);
    }
    Settings::set('backup_ok', '');
    Settings::set('backup_try', '0');
    $ok('trước 2h sáng chưa chạy', Backup::cron(false, strtotime('tomorrow 01:50')) === []);
    $t = strtotime('tomorrow 02:10');
    $out = Backup::cron(false, $t);
    $ok('sau 2h chạy 1 lần rồi thôi', count($out) === 1 && str_contains($out[0], 'khôi phục thử khớp') && Backup::cron(false, $t + 9000) === []);
    $ok('dọn bản cũ, không đụng tệp khác', count(Backup::files($dir)) < 20 && is_file($dir . '/ghi-chu.txt'));

    putenv('BACKUP_DIR=' . BASE_PATH . '/public/sao-luu');
    $_ENV['BACKUP_DIR'] = BASE_PATH . '/public/sao-luu';
    Settings::set('backup_warned', '');
    $out = Backup::cron(false, $t + 86400);
    $note = (int) $db->query("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE 'Sao lưu dữ liệu bị lỗi%'")->fetchColumn();
    $ok('không cho lưu trong public/, lỗi thì báo quản trị', str_contains($out[0] ?? '', 'LỖI') && $note > 0 && Settings::get('backup_err') !== '');
    @rmdir(BASE_PATH . '/public/sao-luu');
} finally {
    $db->exec('DROP DATABASE IF EXISTS `' . $other . '`');
    $db->exec('DROP TABLE IF EXISTS thu_sl, bak_thu_sl');
    $db->exec("DELETE FROM ka_notifications WHERE body LIKE 'Sao lưu dữ liệu bị lỗi%'");
    foreach (['backup_ok', 'backup_try', 'backup_err', 'backup_warned'] as $k) {
        Settings::set($k, '');
    }
    array_map('unlink', glob($dir . '/*') ?: []);
    @rmdir($dir);
}
echo $bad ? "$bad LỖI\n" : "Sao lưu: đạt hết\n";
exit($bad ? 1 : 0);

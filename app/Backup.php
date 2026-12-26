<?php
declare(strict_types=1);

/**
 * Sao lưu cơ sở dữ liệu mỗi đêm (cron bin/tiktok-sync.php gọi, sau 2 giờ sáng) + sao chép khoá Kho mật khẩu.
 * - Tệp nén .sql.gz nằm ngoài thư mục web và ngoài thư mục code: BACKUP_DIR trong .env, mặc định ~/ka-backup của user chạy cron.
 * - Mỗi bản sao lưu được khôi phục thử ngay vào bảng tạm rồi so từng bảng; khớp hết mới tính là xong và mới dọn bản cũ.
 * - Giữ 14 bản hằng ngày + bản đầu mỗi tháng của 6 tháng gần nhất.
 * Tệp chứa toàn bộ dữ liệu công ty nên không cho tải qua web; trang Cài đặt chỉ hiện tình trạng.
 */
final class Backup
{
    public const KEEP_DAYS = 14;
    public const KEEP_MONTHS = 6;
    /** Bảng tạm khi khôi phục thử. Chỉ bảng có tiền tố này mới bị phần sao lưu xoá. */
    private const TMP = 'zz_thu_sao_luu_';
    private const FILE_RE = '/^ka-(\d{4})(\d{2})(\d{2})-\d{6}\.sql\.gz$/';

    public static function dir(): string
    {
        $home = (string) (getenv('HOME') ?: '');
        return rtrim((string) env('BACKUP_DIR', $home !== '' ? $home . '/ka-backup' : BASE_PATH . '/storage/backup'), '/');
    }

    /** Kết nối riêng, đọc từng dòng (không nạp cả bảng vào bộ nhớ). */
    public static function connect(?string $db = null): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306'), $db ?? env('DB_DATABASE'));
        $pdo = new PDO($dsn, (string) env('DB_USERNAME'), (string) env('DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM,
            PDO::ATTR_STRINGIFY_FETCHES => true,
            PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false,
        ]);
        foreach (self::HEAD as $sql) {
            $pdo->exec($sql);
        }
        return $pdo;
    }

    /** Thiết lập phiên giống nhau khi ghi và khi khôi phục, để giờ và số 0 không bị đổi. */
    private const HEAD = ['SET NAMES utf8mb4', "SET time_zone = '+00:00'", "SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO'", 'SET foreign_key_checks = 0', 'SET unique_checks = 0'];

    /** @return list<string> mọi bảng, trừ bản chép cũ bak_* (đã có bảng gốc) và bảng tạm. */
    private static function tables(PDO $pdo): array
    {
        $all = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        return array_values(array_filter($all, static fn ($t) => !str_starts_with($t, 'bak_') && !str_starts_with($t, self::TMP)));
    }

    private static function id(string $name): string
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }

    /**
     * Đọc một bảng thành từng đoạn "(...),(...)" (tối đa ~500 KB / đoạn).
     * @return Generator<int, array{string, int}> [các dòng, số dòng]
     */
    private static function chunks(PDO $pdo, string $table, array $cols, array $pk): Generator
    {
        $list = implode(', ', array_map(self::id(...), $cols));
        $order = implode(', ', array_map(static fn ($c) => 'BINARY ' . self::id($c), $pk ?: $cols));
        $st = $pdo->query('SELECT ' . $list . ' FROM ' . self::id($table) . ' ORDER BY ' . ($pk ? implode(', ', array_map(self::id(...), $pk)) : $order));
        $buf = '';
        $n = 0;
        while ($row = $st->fetch()) {
            $vals = array_map(static fn ($v) => $v === null ? 'NULL' : ($v !== '' && !mb_check_encoding($v, 'UTF-8') ? '0x' . bin2hex($v) : $pdo->quote($v)), $row);
            $buf .= ($n ? ',' : '') . '(' . implode(',', $vals) . ')';
            $n++;
            if (strlen($buf) > 500000) {
                yield [$buf, $n];
                $buf = '';
                $n = 0;
            }
        }
        $st->closeCursor();
        if ($n) {
            yield [$buf, $n];
        }
    }

    /** @return array{list<string>, list<string>} [cột ghi được (bỏ cột tự tính), khoá chính] */
    private static function columns(PDO $pdo, string $table): array
    {
        $cols = [];
        $pk = [];
        foreach ($pdo->query('SHOW COLUMNS FROM ' . self::id($table))->fetchAll() as $c) {
            if (!preg_match('/(VIRTUAL|STORED|PERSISTENT) GENERATED|^(VIRTUAL|PERSISTENT)$/i', (string) $c[5])) {
                $cols[] = $c[0];
            }
            if ($c[3] === 'PRI') {
                $pk[] = $c[0];
            }
        }
        return [$cols, $pk];
    }

    /** Ghi toàn bộ CSDL ra tệp. @return array<string, array{int, string}> bảng => [số dòng, mã kiểm tra nội dung] */
    public static function dump(string $file, ?PDO $pdo = null): array
    {
        $pdo ??= self::connect();
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT'); // mọi bảng cùng một thời điểm, không khoá người đang dùng
        $gz = gzopen($file, 'wb6');
        if ($gz === false) {
            throw new RuntimeException('Không ghi được tệp sao lưu.');
        }
        $w = static function (string $s) use ($gz): void {
            if (gzwrite($gz, $s) !== strlen($s)) {
                throw new RuntimeException('Ghi tệp sao lưu bị lỗi (đầy ổ đĩa?).');
            }
        };
        $out = [];
        try {
            $w('-- KING ALAN CRM, sao luu ' . date('c') . "\n" . implode(";\n", self::HEAD) . ";\n");
            foreach (self::tables($pdo) as $t) {
                [$cols, $pk] = self::columns($pdo, $t);
                $create = $pdo->query('SHOW CREATE TABLE ' . self::id($t))->fetchAll()[0][1];
                $w(str_replace("\n", ' ', $create) . ";\n");
                $into = 'INSERT INTO ' . self::id($t) . ' (' . implode(', ', array_map(self::id(...), $cols)) . ') VALUES ';
                $rows = 0;
                $h = hash_init('sha256');
                foreach (self::chunks($pdo, $t, $cols, $pk) as [$vals, $n]) {
                    $w($into . $vals . ";\n");
                    hash_update($h, $vals);
                    $rows += $n;
                }
                $out[$t] = [$rows, hash_final($h)];
            }
            $w('-- HET ' . count($out) . "\n");
        } finally {
            gzclose($gz);
            $pdo->exec('COMMIT');
        }
        return $out;
    }

    /**
     * Chạy lại tệp sao lưu vào CSDL của $pdo. $rename: đổi tên bảng (khôi phục thử); $after: gọi khi xong mỗi bảng.
     * @return int số bảng đã tạo
     */
    public static function restore(string $file, PDO $pdo, ?callable $rename = null, ?callable $after = null): int
    {
        $gz = @gzopen($file, 'rb');
        if ($gz === false) {
            throw new RuntimeException('Không mở được tệp sao lưu.');
        }
        $n = 0;
        $cur = null;
        $end = null;
        try {
            while (!gzeof($gz)) {
                $line = '';
                do { // câu lệnh dài hơn một lần đọc
                    $part = gzgets($gz, 1 << 20);
                    $line .= (string) $part;
                } while ($part !== false && !str_ends_with($line, "\n"));
                if (str_starts_with($line, '-- HET ')) {
                    $end = (int) substr($line, 7);
                }
                if ($line === '' || str_starts_with($line, '--')) {
                    continue;
                }
                $sql = rtrim($line, ";\n");
                if (preg_match('/^(CREATE TABLE|INSERT INTO) `((?:[^`]|``)+)`/', $sql, $m)) {
                    $table = str_replace('``', '`', $m[2]);
                    if ($m[1] === 'CREATE TABLE') {
                        if ($cur !== null && $after) {
                            $after($cur);
                        }
                        $cur = $table;
                        $n++;
                    }
                    if ($rename) {
                        $sql = $m[1] . ' ' . self::id($rename($table)) . substr($sql, strlen($m[0]));
                    }
                }
                $pdo->exec($sql);
            }
            if ($cur !== null && $after) {
                $after($cur);
            }
        } finally {
            gzclose($gz);
        }
        if ($end !== $n) {
            throw new RuntimeException('Tệp sao lưu bị cụt (thiếu phần cuối).');
        }
        return $n;
    }

    /** Khôi phục thử từng bảng vào bảng tạm, đọc lại và so với lúc sao lưu; bảng tạm xoá ngay. Sai một dòng cũng báo lỗi. */
    public static function verify(string $file, array $want, ?PDO $pdo = null): void
    {
        $pdo ??= self::connect();
        self::dropTemp($pdo);
        $seen = [];
        try {
            self::restore($file, $pdo, static fn (string $t) => self::TMP . substr(md5($t), 0, 12), static function (string $t) use ($pdo, $want, &$seen): void {
                $tmp = self::TMP . substr(md5($t), 0, 12);
                [$cols, $pk] = self::columns($pdo, $tmp);
                $rows = 0;
                $h = hash_init('sha256');
                foreach (self::chunks($pdo, $tmp, $cols, $pk) as [$vals, $n]) {
                    hash_update($h, $vals);
                    $rows += $n;
                }
                if (($want[$t] ?? null) !== [$rows, hash_final($h)]) {
                    throw new RuntimeException('Khôi phục thử không khớp ở bảng ' . $t . '.');
                }
                $seen[] = $t;
                $pdo->exec('DROP TABLE ' . self::id($tmp));
            });
        } finally {
            self::dropTemp($pdo);
        }
        if (array_diff(array_keys($want), $seen)) {
            throw new RuntimeException('Tệp sao lưu thiếu bảng.');
        }
    }

    private static function dropTemp(PDO $pdo): void
    {
        foreach ($pdo->query("SHOW TABLES LIKE '" . str_replace('_', '\\_', self::TMP) . "%'")->fetchAll(PDO::FETCH_COLUMN) as $t) {
            if (str_starts_with($t, self::TMP)) {
                $pdo->exec('DROP TABLE ' . self::id($t));
            }
        }
    }

    /** Sao lưu + khôi phục thử + dọn bản cũ. @return array{file:string,size:int,tables:int,rows:int,key:string,kept:int} */
    public static function run(): array
    {
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            throw new RuntimeException('Không tạo được thư mục sao lưu.');
        }
        $web = realpath(BASE_PATH . '/public');
        if ($web !== false && str_starts_with(realpath($dir) . '/', $web . '/')) {
            throw new RuntimeException('Thư mục sao lưu không được nằm trong public/.');
        }
        @chmod($dir, 0700);
        $pdo = self::connect();
        if ((int) $pdo->query("SELECT GET_LOCK('ka_backup', 0)")->fetchAll()[0][0] !== 1) {
            throw new RuntimeException('Đang có lượt sao lưu khác chạy.');
        }
        foreach (glob($dir . '/*.dang-ghi') ?: [] as $old) { // tệp dở của lượt bị ngắt
            @unlink($old);
        }
        $files = self::files($dir);
        $need = max(500 * 1048576, $files ? 4 * (int) filesize($dir . '/' . $files[0]) : 0);
        $free = @disk_free_space($dir);
        if ($free !== false && $free < $need) {
            throw new RuntimeException('Ổ đĩa máy chủ còn ' . num($free / 1048576) . ' MB, không đủ để sao lưu.');
        }
        $name = 'ka-' . date('Ymd-His') . '.sql.gz';
        $tmp = $dir . '/' . $name . '.dang-ghi';
        $mask = umask(0077); // tệp chỉ user chạy cron đọc được
        try {
            $sum = self::dump($tmp, $pdo);
            self::verify($tmp, $sum, $pdo);
            if (!rename($tmp, $dir . '/' . $name)) {
                throw new RuntimeException('Không đổi tên được tệp sao lưu.');
            }
            $key = self::copyKey($dir);
        } finally {
            umask($mask);
            @unlink($tmp);
        }
        return ['file' => $name, 'size' => (int) filesize($dir . '/' . $name), 'tables' => count($sum), 'rows' => array_sum(array_column($sum, 0)), 'key' => $key, 'kept' => self::prune($dir)];
    }

    /**
     * Chép khoá Kho mật khẩu (thiếu khoá thì mật khẩu trong bản sao lưu không mở được). Khoá cũ khác khoá mới thì giữ cả hai.
     * @return string 'ok' | 'chua-co' (kho chưa dùng) | 'khong-doc-duoc'
     */
    private static function copyKey(string $dir): string
    {
        $src = BASE_PATH . '/storage/vault.key';
        $key = trim((string) env('VAULT_KEY', ''));
        if ($key === '') {
            if (!file_exists($src)) {
                return 'chua-co';
            }
            $key = is_readable($src) ? trim((string) file_get_contents($src)) : self::openSealed($dir);
            if ($key === '') {
                return 'khong-doc-duoc';
            }
        }
        $to = $dir . '/vault-' . substr(hash('sha256', $key), 0, 12) . '.key';
        if (!is_file($to)) {
            $mask = umask(0077);
            $done = file_put_contents($to, $key . "\n");
            umask($mask);
            return $done === false ? 'khong-doc-duoc' : 'ok';
        }
        return 'ok';
    }

    /**
     * Khoá do web tạo nên user chạy cron không đọc được. Cron đặt sẵn khoá công khai storage/sao-luu.pub, web gói khoá Kho mật khẩu
     * bằng khoá đó (webShareKey), cron mở bằng khoá riêng chỉ mình đọc được. Không lúc nào khoá nằm trần ở chỗ người khác đọc được.
     */
    private static function openSealed(string $dir, string $store = BASE_PATH . '/storage'): string
    {
        $priv = $dir . '/khoa-rieng.pem';
        if (!is_file($priv) || !is_file($store . '/sao-luu.pub')) {
            $pair = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            if ($pair === false || !openssl_pkey_export($pair, $pem)) {
                return '';
            }
            $mask = umask(0077);
            file_put_contents($priv, $pem);
            umask(0022);
            @unlink($store . '/sao-luu.pub');
            file_put_contents($store . '/sao-luu.pub', openssl_pkey_get_details($pair)['key']);
            umask($mask);
            return '';
        }
        $sealed = is_readable($store . '/vault.key.goi') ? base64_decode((string) file_get_contents($store . '/vault.key.goi')) : '';
        return $sealed !== '' && openssl_private_decrypt($sealed, $key, (string) file_get_contents($priv), OPENSSL_PKCS1_OAEP_PADDING) ? trim($key) : '';
    }

    /** Web gọi khi mở trang: gói khoá Kho mật khẩu cho cron (chỉ làm khi có khoá mới). */
    public static function webShareKey(string $store = BASE_PATH . '/storage'): void
    {
        $pub = $store . '/sao-luu.pub';
        $src = $store . '/vault.key';
        $out = $store . '/vault.key.goi';
        if (!is_file($pub) || !is_file($src) || (is_file($out) && filemtime($out) >= max(filemtime($pub), filemtime($src)))) {
            return;
        }
        // Chỉ tin khoá công khai do chính user cài code đặt vào
        if (fileowner($pub) === fileowner(__FILE__) && is_readable($src)
            && openssl_public_encrypt(trim((string) file_get_contents($src)), $sealed, (string) file_get_contents($pub), OPENSSL_PKCS1_OAEP_PADDING)) {
            @file_put_contents($out, base64_encode($sealed), LOCK_EX);
        }
    }

    /** @return list<string> tên tệp, mới nhất trước */
    public static function files(string $dir): array
    {
        $f = array_values(array_filter(is_dir($dir) ? (scandir($dir) ?: []) : [], static fn ($n) => preg_match(self::FILE_RE, $n) === 1));
        rsort($f);
        return $f;
    }

    /** Tệp được giữ: bản mới nhất của 14 ngày gần nhất có sao lưu + bản đầu tiên của 6 tháng gần nhất. @param list<string> $files mới nhất trước @return list<string> */
    public static function keep(array $files): array
    {
        $days = [];
        $months = [];
        foreach ($files as $f) {
            preg_match(self::FILE_RE, $f, $m);
            $days[$m[1] . $m[2] . $m[3]] ??= $f;
            $months[$m[1] . $m[2]] = $f; // ghi đè tới bản cũ nhất của tháng
        }
        return array_values(array_unique([...array_slice(array_values($days), 0, self::KEEP_DAYS), ...array_slice(array_values($months), 0, self::KEEP_MONTHS)]));
    }

    private static function prune(string $dir): int
    {
        $files = self::files($dir);
        $keep = self::keep($files);
        foreach (array_diff($files, $keep) as $f) {
            @unlink($dir . '/' . $f);
        }
        return count($keep);
    }

    /** Chạy nếu tới giờ (sau 2h sáng, mỗi ngày 1 bản; lỗi thì 2 giờ sau thử lại). $force: chạy khi 24 giờ qua chưa có bản nào. @return list<string> */
    public static function cron(bool $force = false, ?int $now = null): array
    {
        $now ??= time();
        $last = self::status();
        if (($last['key'] ?? '') === 'khong-doc-duoc' && is_dir(self::dir()) && ($k = self::copyKey(self::dir())) !== 'khong-doc-duoc') {
            $last['key'] = $k; // web vừa gói khoá xong => khỏi đợi đến lượt sao lưu sau
            Settings::set('backup_ok', json_encode($last));
        }
        $due = $force ? $now - ($last['at'] ?? 0) > 86400 : (int) date('G', $now) >= 2 && date('Y-m-d', $last['at'] ?? 0) !== date('Y-m-d', $now);
        if (!Records::ready() || !$due || (!$force && $now - (int) Settings::get('backup_try', '0') < 7200)) {
            return [];
        }
        Settings::set('backup_try', (string) $now);
        @set_time_limit(1800);
        try {
            $r = self::run();
            Settings::set('backup_ok', json_encode(['at' => $now] + $r));
            Settings::set('backup_err', '');
            if ($r['key'] === 'khong-doc-duoc') {
                self::warn('Sao lưu dữ liệu đã chạy nhưng không chép được khoá Kho mật khẩu (storage/vault.key). Cần xử lý, kẻo mất máy chủ thì không mở lại được mật khẩu đã lưu.', $now);
            }
            return [self::line(['at' => $now] + $r)];
        } catch (Throwable $e) {
            $msg = $e instanceof PDOException ? 'Lỗi cơ sở dữ liệu (mã ' . $e->getCode() . ').' : $e->getMessage(); // không đưa nội dung dòng dữ liệu vào log
            Settings::set('backup_err', $msg);
            self::warn('Sao lưu dữ liệu bị lỗi: ' . $msg . ' CRM sẽ tự thử lại sau 2 giờ.', $now);
            return ['LỖI: ' . $msg];
        }
    }

    /** Báo quản trị tối đa 1 lần / ngày. */
    private static function warn(string $msg, int $now): void
    {
        if (Settings::get('backup_warned') === date('Y-m-d', $now)) {
            return;
        }
        Settings::set('backup_warned', date('Y-m-d', $now));
        foreach (Records::query("SELECT username FROM users WHERE active = 1 AND level = 'admin'") as $u) {
            Notify::send((string) $u['username'], 'shield', $msg, url('cai-dat'));
        }
    }

    /** Lần sao lưu tốt gần nhất. @return array{at?:int,file?:string,size?:int,tables?:int,rows?:int,key?:string,kept?:int} */
    public static function status(): array
    {
        return json_decode((string) Settings::get('backup_ok', ''), true) ?: [];
    }

    /** Quá 2 ngày chưa có bản sao lưu tốt (kể cả khi cron ngừng chạy). */
    public static function stale(): bool
    {
        return time() - (self::status()['at'] ?? 0) > 2 * 86400;
    }

    public static function line(array $s): string
    {
        return 'Bản gần nhất ' . date('H:i d/m/Y', $s['at']) . ': ' . num($s['tables']) . ' bảng, ' . num($s['rows']) . ' dòng, ' . num($s['size'] / 1048576, 1) . ' MB, đã khôi phục thử khớp. Đang giữ ' . $s['kept'] . ' bản. '
            . match ($s['key']) { 'ok' => 'Có kèm khoá Kho mật khẩu.', 'chua-co' => 'Kho mật khẩu chưa dùng nên chưa có khoá.', default => 'CHƯA chép được khoá Kho mật khẩu.' };
    }
}

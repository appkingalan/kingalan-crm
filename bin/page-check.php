<?php
declare(strict_types=1);

/**
 * Mở thử mọi trang trong menu với dữ liệu thật (deploy chạy sau khi cập nhật). Chỉ in tên trang, thời gian, loại lỗi; không in dữ liệu.
 *   php bin/page-check.php              mọi trang, in trang lỗi + 12 trang chậm nhất + lỗi người dùng gặp 7 ngày qua
 *   php bin/page-check.php --mot "p=kho"   một trang (dòng lệnh trên gọi)
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__);

/** Đo thời gian từng câu lệnh CSDL để biết trang chậm vì đâu. Chỉ giữ chỗ gọi (tệp:dòng), không giữ nội dung. */
final class TimedPdo extends PDO
{
    /** @var array<string, array{0: float, 1: int}> */
    public static array $at = [];

    public function __construct(string $dsn, ?string $user = null, ?string $pass = null, ?array $opt = null)
    {
        parent::__construct($dsn, $user, $pass, $opt);
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [TimedStatement::class]);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        $t = microtime(true);
        try {
            return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
        } finally {
            self::add($t);
        }
    }

    public function exec(string $statement): int|false
    {
        $t = microtime(true);
        try {
            return parent::exec($statement);
        } finally {
            self::add($t);
        }
    }

    public static function add(float $t): void
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12) as $f) {
            $file = basename($f['file'] ?? '');
            if ($file !== '' && !in_array($file, ['page-check.php', 'Records.php'], true)) {
                $k = $file . ':' . $f['line'];
                self::$at[$k] = [(self::$at[$k][0] ?? 0) + microtime(true) - $t, (self::$at[$k][1] ?? 0) + 1];
                return;
            }
        }
    }
}

final class TimedStatement extends PDOStatement
{
    protected function __construct()
    {
    }

    public function execute(?array $params = null): bool
    {
        $t = microtime(true);
        try {
            return parent::execute($params);
        } finally {
            TimedPdo::add($t);
        }
    }
}
const PAGE_CHECK_PDO = TimedPdo::class;

if (($argv[1] ?? '') === '--mot') {
    parse_str((string) ($argv[2] ?? ''), $_GET);
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/?' . ($argv[2] ?? '');
    // Người xem ảo cấp quản trị, không gắn tài khoản nào: không đổi "đã đọc", "đang trực tuyến" của ai
    $_SESSION = ['user' => ['username' => '', 'name' => 'Kiểm tra', 'role' => '', 'initials' => 'K'], '_dev' => 1];
    $errs = [];
    $where = static fn (string $f, int $l): string => str_replace($root . '/', '', $f) . ':' . $l;
    set_error_handler(static function (int $no, string $m, string $f, int $l) use (&$errs, $where): bool {
        if (error_reporting() & $no) {
            $errs['Cảnh báo ' . $where($f, $l)] = 1;
        }
        return true;
    });
    $t = microtime(true);
    ob_start();
    register_shutdown_function(static function () use (&$errs, $t, $where): void {
        $e = error_get_last();
        if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            $errs['Lỗi nặng ' . $where($e['file'], $e['line'])] = 1;
        }
        $len = 0;
        while (ob_get_level() > 0) {
            $len += strlen((string) ob_get_clean());
        }
        $code = http_response_code();
        $at = TimedPdo::$at;
        arsort($at);
        $top = [];
        foreach (array_slice($at, 0, 4) as $k => [$s, $n]) {
            $top[] = $k . ' ' . round($s * 1000) . 'ms' . ($n > 1 ? ' x' . $n : '');
        }
        fwrite(STDERR, "\n@@" . json_encode(['ms' => (int) round((microtime(true) - $t) * 1000), 'kb' => intdiv($len, 1024), 'code' => is_int($code) ? $code : 200, 'err' => array_keys($errs), 'db' => (int) round(array_sum(array_column($at, 0)) * 1000), 'top' => implode(', ', $top),
            'q' => class_exists('Records', false) ? (int) (Records::query("SHOW SESSION STATUS LIKE 'Questions'")[0]['Value'] ?? 0) : 0], JSON_UNESCAPED_UNICODE) . "\n");
    });
    define('PAGE_CHECK', static function (Throwable $ex) use (&$errs, $where): void {
        $errs[$ex::class . ' ' . $where($ex->getFile(), $ex->getLine())] = 1;
    });
    require $root . '/public/index.php';
    exit;
}

require $root . '/app/bootstrap.php';
$t = microtime(true);
$filled = Metrics::fillValues(time() + 150); // đơn cũ chưa có giá trị tính sẵn thì điền luôn
if ($filled) {
    printf("Điền giá trị cho %d đơn cũ: %.0f giây\n", $filled, microtime(true) - $t);
}
$urls = ['p=404' => 1];
$walk = static function (array $items) use (&$walk, &$urls): void {
    foreach (array_filter($items, 'is_array') as $i) {
        if (!empty($i['page']) && empty($i['soon'])) {
            $urls[http_build_query(['p' => $i['page']] + ($i['q'] ?? []))] = 1;
        }
        $walk(is_array($i['sub'] ?? null) ? $i['sub'] : []);
    }
};
$nav = require APP_PATH . '/navigation.php';
foreach ($nav as $group) {
    if (is_array($group)) {
        $walk($group);
    }
}
foreach (array_keys(Records::defs()) as $e) {
    $urls['p=ql&e=' . $e] = 1;
}
$res = [];
$stop = time() + 200;
foreach (array_keys($urls) as $u) {
    if (time() > $stop) {
        echo 'Hết giờ, còn ' . (count($urls) - count($res)) . " trang chưa mở thử.\n";
        break;
    }
    $p = proc_open([PHP_BINARY, __FILE__, '--mot', $u], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[2]);
    proc_close($p);
    $res[$u] = preg_match('/^@@(.+)$/m', (string) $out, $m) ? json_decode($m[1], true) : ['ms' => 0, 'kb' => 0, 'q' => 0, 'db' => 0, 'top' => '', 'code' => 0, 'err' => ['Không chạy được']];
}
$base = $res['p=404']['ms'] ?? 0;
unset($res['p=404']);
$bad = array_filter($res, static fn ($r) => $r['err'] || $r['code'] >= 400);
printf("Mở thử %d trang: %d trang lỗi. Khởi động %d ms (đã trừ khỏi thời gian dưới đây).\n", count($res), count($bad), $base);
foreach ($bad as $u => $r) {
    echo "LỖI $u ({$r['code']}): " . implode('; ', array_slice($r['err'], 0, 4)) . "\n";
}
uasort($res, static fn ($a, $b) => $b['ms'] <=> $a['ms']);
foreach (array_slice($res, 0, 12) as $u => $r) {
    echo '  ' . max(0, $r['ms'] - $base) . " ms, {$r['q']} câu lệnh CSDL {$r['db']} ms, {$r['kb']} KB  $u  [{$r['top']}]\n";
}
if (is_readable('/proc/meminfo') && preg_match_all('/^(MemTotal|MemAvailable):\s+(\d+)/m', (string) file_get_contents('/proc/meminfo'), $m)) {
    echo 'Máy chủ: RAM ' . round($m[2][0] / 1048576, 1) . ' GB, còn trống ' . round($m[2][1] / 1048576, 1) . " GB\n";
}
// Máy chủ CSDL có đủ bộ nhớ đệm so với dữ liệu không (thiếu => mỗi lần mở trang phải đọc đĩa)
$v = Records::query("SELECT VERSION() v, @@innodb_buffer_pool_size b, (SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()) d")[0] ?? [];
if ($v) {
    echo 'CSDL ' . explode('-', (string) $v['v'])[0] . ', bộ nhớ đệm ' . round($v['b'] / 1048576) . ' MB, dữ liệu ' . round($v['d'] / 1048576) . ' MB, lớn nhất: ';
    echo implode(', ', array_map(static fn ($r) => $r['t'] . ' ' . $r['mb'] . ' MB', Records::query('SELECT table_name t, ROUND((data_length + index_length) / 1048576) mb FROM information_schema.tables WHERE table_schema = DATABASE() ORDER BY data_length + index_length DESC LIMIT 6'))) . "\n";
}
$log = ErrorLog::recent();
echo 'Lỗi người dùng gặp 7 ngày qua: ' . count($log) . "\n";
foreach (array_slice($log, 0, 15) as $l) {
    echo "  {$l['n']} lần, {$l['kind']}, {$l['page']}" . ', ' . preg_replace('/([\'"`])[^\'"`]*\1/u', '..', $l['what']) . ', lúc ' . substr($l['last'], 5, 11) . "\n"; // bỏ phần trong ngoặc kép: có thể là dữ liệu
}
exit($bad ? 1 : 0);

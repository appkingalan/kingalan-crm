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
        fwrite(STDERR, "\n@@" . json_encode(['ms' => (int) round((microtime(true) - $t) * 1000), 'kb' => intdiv($len, 1024), 'code' => is_int($code) ? $code : 200, 'err' => array_keys($errs),
            'q' => class_exists('Records', false) ? (int) (Records::query("SHOW SESSION STATUS LIKE 'Questions'")[0]['Value'] ?? 0) : 0], JSON_UNESCAPED_UNICODE) . "\n");
    });
    define('PAGE_CHECK', static function (Throwable $ex) use (&$errs, $where): void {
        $errs[$ex::class . ' ' . $where($ex->getFile(), $ex->getLine())] = 1;
    });
    require $root . '/public/index.php';
    exit;
}

require $root . '/app/bootstrap.php';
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
    $res[$u] = preg_match('/^@@(.+)$/m', (string) $out, $m) ? json_decode($m[1], true) : ['ms' => 0, 'kb' => 0, 'q' => 0, 'code' => 0, 'err' => ['Không chạy được']];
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
    echo '  ' . max(0, $r['ms'] - $base) . " ms, {$r['q']} câu lệnh CSDL, {$r['kb']} KB  $u\n";
}
$log = ErrorLog::recent();
echo 'Lỗi người dùng gặp 7 ngày qua: ' . count($log) . "\n";
foreach (array_slice($log, 0, 15) as $l) {
    echo "  {$l['n']} lần, {$l['kind']}, {$l['page']}" . ($l['kind'] === 'may-chu' || $l['kind'] === 'cham' ? ', ' . $l['what'] : '') . "\n";
}
exit($bad ? 1 : 0);

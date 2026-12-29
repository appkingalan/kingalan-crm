<?php
declare(strict_types=1);

/**
 * Sổ lỗi thật của người dùng: trang bị lỗi máy chủ, lỗi JavaScript trên máy nhân viên, trang tải quá lâu.
 * Ghi vào storage/loi.log (ngoài thư mục web). Chỉ ghi loại lỗi, trang, tệp và dòng; không ghi nội dung dữ liệu.
 */
final class ErrorLog
{
    private const MAX = 500000;

    public static function add(string $kind, string $page, string $what): void
    {
        $f = self::file();
        if (is_file($f) && filesize($f) > self::MAX) {
            @rename($f, $f . '.cu');
        }
        $clean = static fn (string $s, int $n): string => mb_substr(trim((string) preg_replace('/[\t\r\n]+/', ' ', $s)), 0, $n);
        $new = !is_file($f);
        @file_put_contents($f, implode("\t", [date('Y-m-d H:i:s'), $kind, $clean($page, 80), $clean($what, 200)]) . "\n", FILE_APPEND | LOCK_EX);
        if ($new) {
            @chmod($f, 0664);
        }
    }

    public static function crash(Throwable $e, string $page): void
    {
        $type = !$e instanceof ErrorException ? $e::class : match (true) {
            str_contains($e->getMessage(), 'Allowed memory size') => 'Hết bộ nhớ',
            str_contains($e->getMessage(), 'Maximum execution time') => 'Chạy quá giờ',
            default => 'Lỗi nặng',
        };
        self::add('may-chu', $page, $type . ' ' . str_replace(BASE_PATH . '/', '', $e->getFile()) . ':' . $e->getLine());
    }

    /** Trình duyệt báo về (mỗi phiên tối đa 20 dòng). */
    public static function fromBrowser(array $in): void
    {
        $kind = ($in['loai'] ?? '') === 'cham' ? 'cham' : 'trinh-duyet';
        $page = is_string($in['trang'] ?? null) ? $in['trang'] : '';
        $what = is_string($in['loi'] ?? null) ? $in['loi'] : '';
        if (($_SESSION['_err_n'] ?? 0) >= 20 || $what === '' || !preg_match('/^[a-z0-9-]{1,40}( [a-z0-9_-]{1,40})?$/', $page)) {
            return;
        }
        $_SESSION['_err_n'] = ($_SESSION['_err_n'] ?? 0) + 1;
        self::add($kind, $page, $what);
    }

    /** @return list<array{kind:string,page:string,what:string,n:int,last:string}> gộp theo lỗi, nhiều nhất trước */
    public static function recent(int $days = 7): array
    {
        $from = date('Y-m-d H:i:s', time() - $days * 86400);
        $out = [];
        foreach ([self::file() . '.cu', self::file()] as $f) {
            foreach (is_readable($f) ? (@file($f, FILE_IGNORE_NEW_LINES) ?: []) : [] as $l) {
                $p = explode("\t", $l);
                if (count($p) !== 4 || $p[0] < $from) {
                    continue;
                }
                $k = $p[1] === 'cham' ? $p[1] . $p[2] : $p[1] . $p[2] . $p[3];
                $out[$k] = ['kind' => $p[1], 'page' => $p[2], 'what' => $p[3], 'n' => ($out[$k]['n'] ?? 0) + 1, 'last' => $p[0]];
            }
        }
        usort($out, static fn ($a, $b) => [$b['kind'] !== 'cham', $b['n'], $b['last']] <=> [$a['kind'] !== 'cham', $a['n'], $a['last']]);
        return $out;
    }

    private static function file(): string
    {
        return (string) env('ERROR_LOG_FILE', BASE_PATH . '/storage/loi.log');
    }
}

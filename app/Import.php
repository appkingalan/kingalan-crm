<?php
declare(strict_types=1);

/**
 * Nhập dữ liệu hàng loạt từ Excel (lưu CSV) hoặc dán bảng: tự khớp cột theo tên trường, đổi tên → mã
 * (danh mục liên kết, người phụ trách, lựa chọn), ngày dd/mm/yyyy → yyyy-mm-dd, rồi lưu từng dòng qua Records::save
 * (đủ kiểm tra bắt buộc / trùng / Hooks, ghi nhật ký). Xem trước = chạy thật trong giao dịch rồi huỷ.
 */
final class Import
{
    public const MAX = 1000;

    /** @return list<list<string>> */
    public static function parse(string $text): array
    {
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text) ?? '';
        if (str_starts_with($text, "\xFF\xFE") || str_starts_with($text, "\xFE\xFF")) {
            $text = (string) mb_convert_encoding($text, 'UTF-8', 'UTF-16');
        } elseif (!mb_check_encoding($text, 'UTF-8')) {
            $text = (string) mb_convert_encoding($text, 'UTF-8', 'Windows-1258');
        }
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($text === '') {
            return [];
        }
        $first = strtok($text, "\n");
        $cnt = ["\t" => substr_count($first, "\t"), ';' => substr_count($first, ';'), ',' => substr_count($first, ',')];
        arsort($cnt);
        $sep = (string) array_key_first($cnt);
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        $rows = [];
        while (($r = fgetcsv($fh, 0, $sep, '"', '')) !== false) {
            if ($r === [null] || implode('', array_map('trim', array_map('strval', $r))) === '') {
                continue;
            }
            $rows[] = array_map(static fn ($v) => trim((string) $v), $r);
            if (count($rows) > self::MAX + 1) {
                break;
            }
        }
        fclose($fh);
        return $rows;
    }

    /** Trường nhập được của 1 phân hệ (bỏ mã tự sinh, tệp, dòng sản phẩm). */
    public static function fields(array $d): array
    {
        return array_filter($d['fields'], static fn ($f) => empty($f['readonly']) && empty($f['auto']) && !in_array($f['type'], ['file', 'lines'], true)
            && (empty($f['private']) || Perm::isManager()));
    }

    /** Khớp tiêu đề cột → mã trường. @return array<int,string> chỉ số cột => mã trường */
    public static function map(array $d, array $headers): array
    {
        $want = [];
        foreach (self::fields($d) as $k => $f) {
            $want[Search::fold($k)] = $k;
            $want[Search::fold((string) $f['label'])] = $k;
            $want[Search::fold(preg_replace('/\s*\(.*\)\s*/u', '', (string) $f['label']) ?? '')] = $k;
            foreach (explode('/', (string) $f['label']) as $part) {
                $want[Search::fold(trim($part))] = $want[Search::fold(trim($part))] ?? $k;
            }
        }
        $map = [];
        foreach ($headers as $i => $h) {
            $k = $want[Search::fold(trim((string) $h, " *:\t"))] ?? null;
            if ($k !== null && !in_array($k, $map, true)) {
                $map[$i] = $k;
            }
        }
        return $map;
    }

    /** Giá trị trong ô → giá trị form mà Records::save hiểu. */
    public static function cell(array $f, string $v): string
    {
        $v = trim($v);
        if ($v === '') {
            return '';
        }
        switch ($f['type']) {
            case 'date':
            case 'datetime':
                if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})(?:\s+(\d{1,2}):(\d{2}))?#', $v, $m)) {
                    $d = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
                    return $f['type'] === 'datetime' ? $d . ' ' . sprintf('%02d:%02d', $m[4] ?? 9, $m[5] ?? 0) : $d;
                }
                return $f['type'] === 'datetime' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v . ' 09:00' : $v;
            case 'select':
                foreach ($f['options'] as $o) {
                    if (Search::fold($o) === Search::fold($v)) {
                        return $o;
                    }
                }
                return $v;
            case 'ref':
                if (ctype_digit($v)) {
                    return $v;
                }
                foreach (Records::options($f['ref']) as $id => $label) {
                    if (Search::fold((string) $label) === Search::fold($v)) {
                        return (string) $id;
                    }
                }
                return '0';
            case 'user':
                foreach (Users::names() as $u => $name) {
                    if (Search::fold((string) $u) === Search::fold($v) || Search::fold((string) $name) === Search::fold($v)) {
                        return (string) $u;
                    }
                }
                return $v;
            case 'phone':
                return preg_match('/^[1-9]\d{8}$/', $v) ? '0' . $v : $v; // Excel hay mất số 0 đầu
            default:
                return $v;
        }
    }

    /**
     * Nhập các dòng (dòng đầu là tiêu đề). $dry = true: chạy trong giao dịch rồi huỷ (xem trước).
     * @return array{ok:int,errors:list<array{line:int,msg:string}>,map:array<int,string>,total:int}
     */
    public static function run(string $key, array $rows, bool $dry): array
    {
        $d = Records::def($key);
        $map = self::map($d, $rows[0] ?? []);
        $data = array_slice($rows, 1, self::MAX);
        $res = ['ok' => 0, 'errors' => [], 'map' => $map, 'total' => count($data)];
        if (!$map) {
            return $res;
        }
        $fields = self::fields($d);
        $pdo = Records::pdo();
        $dupOk = $_SESSION['ka_dup_ok'] ?? null;
        if ($dry) {
            $pdo->beginTransaction();
        }
        try {
            foreach ($data as $n => $r) {
                $in = Records::defaults($d);
                foreach ($map as $i => $k) {
                    $v = self::cell($fields[$k], (string) ($r[$i] ?? ''));
                    if ($v !== '') {
                        $in[$k] = $v;
                    }
                }
                unset($_SESSION['ka_dup_ok']); // trùng số điện thoại khi nhập => báo lỗi dòng, không tự bỏ qua
                [, $err] = Records::save($key, array_map(static fn ($v) => $v === null ? '' : (string) $v, $in));
                if ($err) {
                    $res['errors'][] = ['line' => $n + 2, 'msg' => $err];
                } else {
                    $res['ok']++;
                }
            }
        } finally {
            if ($dry && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($dupOk !== null) {
                $_SESSION['ka_dup_ok'] = $dupOk;
            } else {
                unset($_SESSION['ka_dup_ok']);
            }
        }
        return $res;
    }

    /** Dòng tiêu đề mẫu (nhãn các trường nhập được). */
    public static function template(array $d): string
    {
        return implode(',', array_map(static fn ($f) => '"' . str_replace('"', '""', (string) $f['label']) . '"', self::fields($d))) . "\n";
    }
}

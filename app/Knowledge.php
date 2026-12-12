<?php
declare(strict_types=1);

/**
 * Nhập bộ tri thức (gói .zip hoặc các tệp .md / .txt) vào Kho tri thức (bảng ka_docs).
 * - Mỗi tệp Markdown = 1 tài liệu. Tiêu đề lấy từ dòng "# ..." đầu tiên (hoặc tên thư mục / tệp).
 * - manifest.json (nếu có) cho biết quyền xem (internal / restricted) và trạng thái (pending_review...) của từng tệp.
 * - Nhập lại cùng gói: tài liệu cùng mã được cập nhật, không tạo trùng; tài liệu đã được duyệt thì giữ nguyên.
 * Nội dung tri thức chỉ nằm trong CSDL trên server, không đưa vào mã nguồn (repo công khai).
 */
final class Knowledge
{
    private const MAX_FILES = 300;
    private const MAX_BYTES = 20 * 1024 * 1024;
    private const ACCESS_RESTRICTED = 'Hạn chế (CEO/quản lý)';

    /** Tệp chỉ dùng cho máy (mục lục, hướng dẫn tích hợp) thì không nhập thành tài liệu. */
    private const SKIP = ['readme.md', 'manifest.json'];

    /**
     * Đọc gói tải lên. @param array $up phần tử của $_FILES (có thể nhiều tệp)
     * @return array<string,string> đường dẫn tương đối => nội dung
     */
    public static function readUpload(array $up): array
    {
        $names = (array) $up['name'];
        $tmps = (array) $up['tmp_name'];
        $errs = (array) $up['error'];
        $files = [];
        foreach ($names as $i => $name) {
            if (($errs[$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $tmps[$i])) {
                continue;
            }
            $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
            if ($ext === 'zip') {
                $files += self::readZip((string) $tmps[$i]);
            } elseif (in_array($ext, ['md', 'txt', 'json'], true)) {
                $files[basename((string) $name)] = (string) file_get_contents((string) $tmps[$i]);
            }
        }
        return $files;
    }

    /** Đọc tệp văn bản trong .zip (không giải nén ra đĩa, bỏ qua đường dẫn lạ, thư mục ẩn, .git). @return array<string,string> */
    public static function readZip(string $path): array
    {
        $out = [];
        $total = 0;
        $add = static function (string $name, callable $read) use (&$out, &$total): void {
            $name = str_replace('\\', '/', $name);
            if (str_ends_with($name, '/') || str_starts_with($name, '/') || str_contains($name, '../') || preg_match('#(^|/)(\.|__MACOSX)#i', $name)) {
                return;
            }
            if (!preg_match('/\.(md|txt|json)$/i', $name) || count($out) >= self::MAX_FILES) {
                return;
            }
            $data = (string) $read();
            $total += strlen($data);
            if ($total > self::MAX_BYTES) {
                throw new RuntimeException('Gói tri thức quá lớn (tối đa 20 MB văn bản).');
            }
            $out[$name] = $data;
        };
        if (class_exists(ZipArchive::class)) {
            $z = new ZipArchive();
            if ($z->open($path) !== true) {
                throw new RuntimeException('Không mở được tệp .zip.');
            }
            for ($i = 0; $i < $z->numFiles; $i++) {
                $st = $z->statIndex($i);
                $add((string) $st['name'], static fn () => $z->getFromIndex($i));
            }
            $z->close();
        } else {
            foreach (self::zipEntries($path) as [$name, $read]) {
                $add($name, $read);
            }
        }
        // Bỏ thư mục gốc chung (KINGALAN_KNOWLEDGE_CORE/...) cho gọn
        $roots = array_unique(array_map(static fn ($n) => strstr($n, '/', true) ?: '', array_keys($out)));
        if (count($roots) === 1 && $roots[0] !== '') {
            $out = array_combine(array_map(static fn ($n) => substr($n, strlen($roots[0]) + 1), array_keys($out)), array_values($out));
        }
        return $out;
    }

    /** Đọc .zip khi server không có tiện ích zip của PHP (chỉ cần zlib). @return list<array{0:string,1:callable}> */
    private static function zipEntries(string $path): array
    {
        $bin = (string) file_get_contents($path);
        $eocd = strrpos($bin, "PK\x05\x06");
        if ($eocd === false) {
            throw new RuntimeException('Tệp .zip hỏng.');
        }
        $e = unpack('vdisk/vcdisk/ventries/vtotal/Vsize/Voffset', substr($bin, $eocd + 4, 16));
        $pos = $e['offset'];
        $list = [];
        for ($i = 0; $i < $e['total']; $i++) {
            if (substr($bin, $pos, 4) !== "PK\x01\x02") {
                break;
            }
            $h = unpack('vmade/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/viattr/Veattr/Vloff', substr($bin, $pos + 4, 42));
            $name = substr($bin, $pos + 46, $h['nlen']);
            $pos += 46 + $h['nlen'] + $h['elen'] + $h['clen'];
            $list[] = [$name, static function () use ($bin, $h): string {
                $l = unpack('vnlen/velen', substr($bin, $h['loff'] + 26, 4));
                $raw = substr($bin, $h['loff'] + 30 + $l['nlen'] + $l['elen'], $h['csize']);
                return match ($h['method']) {
                    0 => $raw,
                    8 => (string) @gzinflate($raw),
                    default => '',
                };
            }];
        }
        return $list;
    }

    /**
     * Ghi vào Kho tri thức. @param array<string,string> $files
     * @return array{tao:int,cap_nhat:int,giu_nguyen:int,bo_qua:list<string>,tai_lieu:list<string>}
     */
    public static function import(array $files, string $pack = ''): array
    {
        $res = ['tao' => 0, 'cap_nhat' => 0, 'giu_nguyen' => 0, 'bo_qua' => [], 'tai_lieu' => [], 'ke_hoach' => []];
        $manifest = [];
        foreach ($files as $name => $data) {
            if (strtolower(basename($name)) === 'manifest.json') {
                foreach (json_decode($data, true) ?: [] as $m) {
                    if (!empty($m['path'])) {
                        $manifest[str_replace('\\', '/', (string) $m['path'])] = $m;
                    }
                }
            }
        }
        $pack = $pack !== '' ? $pack : 'tri-thuc';
        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]+/', '', $pack), 0, 12)) ?: 'KB';
        ksort($files);
        foreach ($files as $name => $data) {
            $base = strtolower(basename($name));
            $isRootReadme = $base === 'readme.md' && !str_contains($name, '/');
            if (in_array($base, self::SKIP, true) && ($base !== 'readme.md' || $isRootReadme)) {
                $res['bo_qua'][] = $name . ($base === 'manifest.json' ? ' (dùng làm danh mục quyền/trạng thái)' : ' (mục lục)');
                continue;
            }
            if (preg_match('/\.plan\.json$/i', $name)) {
                // Kế hoạch dự án thật => ý tưởng có sẵn bảng kế hoạch + phân công, gửi CEO duyệt (duyệt xong mới tạo dự án + giao việc)
                $j = json_decode(self::utf8($data), true);
                $r = is_array($j) ? Ideas::importPlan($j, mb_substr($prefix . ':' . $name, 0, 120)) : 'JSON lỗi';
                if (in_array($r, ['tao', 'cap_nhat', 'giu_nguyen'], true)) {
                    $res['ke_hoach'][] = ($j['title'] ?? $name) . ' (' . ['tao' => 'mới, chờ CEO duyệt', 'cap_nhat' => 'cập nhật, chờ CEO duyệt', 'giu_nguyen' => 'đã duyệt, giữ nguyên'][$r] . ')';
                } else {
                    $res['bo_qua'][] = $name . ' (' . $r . ')';
                }
                continue;
            }
            if (!preg_match('/\.(md|txt)$/i', $name)) {
                $res['bo_qua'][] = $name;
                continue;
            }
            $text = trim(self::utf8($data));
            if ($text === '') {
                $res['bo_qua'][] = $name . ' (trống)';
                continue;
            }
            $m = $manifest[$name] ?? [];
            // Quy định CEO 12/12: mọi người xem hết tri thức (dòng doanh thu / quảng cáo / giá vốn tự ẩn với nhân viên, xem redact()).
            // Chỉ tài liệu đánh dấu bí mật hẳn (secret) mới để Hạn chế.
            $restricted = in_array(strtolower((string) ($m['access'] ?? '')), ['secret', 'top_secret'], true);
            $pending = ($m['status'] ?? 'pending_review') !== 'approved';
            $code = $prefix . ':' . $name;
            $title = self::title($name, $text);
            $row = [
                'title' => mb_substr($title, 0, 250),
                'category' => in_array($m['category'] ?? '', Records::def('docs')['fields']['category']['options'], true) ? $m['category'] : self::category($name, $title), 'content' => $text, 'code' => mb_substr($code, 0, 250),
                'access' => $restricted ? self::ACCESS_RESTRICTED : 'Nội bộ', 'review' => $pending ? 'Chờ duyệt' : 'Đã duyệt',
                'source' => mb_substr(trim($pack . ' · ' . $name . (!empty($m['source']) ? ' · ' . $m['source'] : '')), 0, 250),
            ];
            $old = Records::query('SELECT id, content, review, title FROM ka_docs WHERE code = ? LIMIT 1', [$row['code']])[0] ?? null;
            if ($old && ($old['review'] === 'Đã duyệt' || trim((string) $old['content']) === $text)) {
                $res['giu_nguyen']++;
                $res['tai_lieu'][] = $old['title'];
                continue;
            }
            [, $err] = Records::save('docs', $row, $old ? (int) $old['id'] : null);
            if ($err) {
                $res['bo_qua'][] = $name . ' (' . $err . ')';
                continue;
            }
            $res[$old ? 'cap_nhat' : 'tao']++;
            $res['tai_lieu'][] = $row['title'];
        }
        Records::log('tao', 'docs', 0, 'Nhập bộ tri thức "' . $pack . '": ' . $res['tao'] . ' mới, ' . $res['cap_nhat'] . ' cập nhật, ' . $res['giu_nguyen'] . ' giữ nguyên');
        return $res;
    }

    /** Từ khoá số liệu chỉ CEO / quản lý được xem: doanh số, doanh thu, quảng cáo, giá vốn / cost, lợi nhuận. (so khớp trên chữ đã bỏ dấu) */
    private const SENSITIVE = '/doanh thu|doanh so|\bgmv\b|quang cao|\bads?\b|\broas\b|\bcpa\b|\bcpm\b|\bcpc\b|ngan sach (qc|ads|marketing)|chi phi (qc|mkt|marketing)|\bqc\b|gia von|\bvon \d|\d+k? von\b|\bcost\b|\bcogs\b|loi nhuan|\blai (gop|rong|thuan|\d)|\bp&l\b|tien ve vi|bien lai|\d[\d.,]*\s*(don|luot ban)\b|\bdon\/(ngay|thang)|trieu\/ngay|ty\/thang/u';

    /**
     * Ẩn với nhân viên các dòng / câu có số liệu doanh số, doanh thu, quảng cáo, giá vốn (dòng phải có chữ số mới ẩn; câu chữ thường vẫn xem được).
     */
    public static function redact(string $text): string
    {
        $out = [];
        $hidden = 0;
        foreach (preg_split('/\R/u', $text) as $line) {
            if (!preg_match('/^\s*#/u', $line) && preg_match('/\d/', $line) && preg_match(self::SENSITIVE, AiOffline::plain($line))) {
                // Dòng dài nhiều câu: chỉ bỏ câu nhạy cảm
                $parts = preg_split('/(?<=[.;])\s+/u', $line);
                $keep = array_filter($parts, static fn ($s) => !(preg_match('/\d/', $s) && preg_match(self::SENSITIVE, AiOffline::plain($s))));
                $hidden++;
                $prefix = preg_match('/^(\s*(?:[-*•]|\d+[.)])\s+)/u', $line, $m) ? $m[1] : '';
                $kept = trim(implode(' ', $keep));
                $out[] = ($kept !== '' && count($keep) < count($parts) ? ($prefix !== '' && !str_starts_with($kept, trim($prefix)) ? $prefix : '') . $kept . ' ' : $prefix)
                    . '[Ẩn: số liệu doanh thu / quảng cáo / giá vốn, chỉ CEO và quản lý xem]';
                continue;
            }
            $out[] = $line;
        }
        return implode("\n", $out);
    }

    private static function utf8(string $s): string
    {
        $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
        return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }

    /** Tiêu đề: thư mục đánh số + dòng "#" đầu tiên; thư mục không dấu (03_QP_Cosmetique) => "03 · QP Cosmetique". */
    private static function title(string $name, string $text): string
    {
        $h = preg_match('/^#\s+(.+)$/mu', $text, $mm) ? trim($mm[1]) : '';
        $dir = dirname($name) !== '.' ? basename(dirname($name)) : pathinfo($name, PATHINFO_FILENAME);
        $nice = trim(preg_replace('/^(\d+)[_\s-]+/', '$1 · ', str_replace('_', ' ', $dir)));
        // Tiêu đề trong tệp chỉ là tên thư mục viết lại (không dấu) => thêm dòng tên ngắn có dấu ngay sau dòng phiên bản (nếu có)
        if ($h === '' || preg_match('/^\d+\s*[—-]/u', $h)) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text)), static fn ($l) => $l !== '' && !str_starts_with($l, '# ') && !preg_match('/^Phiên bản\s/u', $l)));
            $first = $lines[0] ?? '';
            if ($first !== '' && !str_starts_with($first, '#') && !preg_match('/^[-*•]/u', $first) && mb_strlen($first) <= 60 && !str_contains($first, ':')) {
                return $nice . ' — ' . $first;
            }
            return $nice;
        }
        return str_contains($name, '/') ? $nice . ' — ' . $h : $h;
    }

    private static function category(string $name, string $title): string
    {
        $t = mb_strtolower($name . ' ' . $title);
        return match (true) {
            (bool) preg_match('/quy.?trinh|sop|quy trình/u', $t) => 'Quy trình (SOP)',
            (bool) preg_match('/dao.?tao|đào tạo/u', $t) => 'Đào tạo',
            (bool) preg_match('/phap.?ly|tai.?chinh|pháp lý|tài chính|chinh.?sach|chính sách|quy.?tac|quy tắc/u', $t) => 'Chính sách',
            (bool) preg_match('/san.?pham|sản phẩm|r&d|_rd/u', $t) => 'Sản phẩm',
            (bool) preg_match('/mau|mẫu/u', $t) => 'Mẫu biểu',
            (bool) preg_match('/chien.?luoc|du.?an|chiến lược|dự án/u', $t) => 'Kế hoạch dự án',
            (bool) preg_match('/ho.?so|tap.?doan|cosmetique|farm|van.?hoa|thuong.?hieu|hồ sơ|văn hoá|văn hóa|thương hiệu/u', $t) => 'Thương hiệu',
            default => 'Khác',
        };
    }
}

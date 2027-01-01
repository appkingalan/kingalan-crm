<?php
declare(strict_types=1);

/**
 * Giá vốn tự tính theo quy cách: bông tẩy trang 13.000đ/gói, 23.000đ/hộp, nước tẩy trang 23.000đ/chai, hộp 2in1,
 * giấy thấm dầu (hộp / tép), bông dưỡng, kem body...; combo tự cộng theo số lượng từng loại
 * đọc từ tên phân loại TikTok (vd "Combo 4 gói", "1 Hộp + 3 Gói"), mã SKU (QP_COMBO3HOP) hoặc tên sản phẩm.
 * Chỉ điền ô giá vốn đang trống hoặc do chính quy tắc này điền trước đó; giá anh nhập tay không bị đổi.
 */
final class CostRules
{
    /**
     * Từng loại sản phẩm: từ khoá nhận diện (trong tên / phân loại) + giá vốn theo đơn vị. Thứ tự = ưu tiên
     * (hộp 2in1 có chữ "bông tẩy trang" trong tên nên đứng trước bông tẩy trang). Đơn vị đầu tiên = mặc định khi
     * loại đó chỉ có 1 đơn vị (vd 1 chai nước tẩy trang).
     */
    public const DEFAULT = ['components' => [
        ['key' => 'hộp 2in1', 'match' => ['2in1', '2 in 1'], 'units' => ['hộp' => 23000]],
        ['key' => 'bông dưỡng 1000 miếng', 'match' => ['bong duong'], 'units' => ['hộp' => 23000]],
        ['key' => 'nước tẩy trang', 'match' => ['nuoc tay trang', ' ntt '], 'units' => ['chai' => 23000]],
        ['key' => 'giấy thấm dầu', 'match' => ['giay tham dau', ' gtd '], 'units' => ['hộp' => 16000, 'tép' => 9000]],
        ['key' => 'kem body', 'match' => ['kem body'], 'units' => ['hũ' => 50000]],
        ['key' => 'bông tẩy trang', 'match' => ['bong tay trang', ' btt '], 'units' => ['gói' => 13000, 'hộp' => 23000]],
    ]];
    /** Có những thứ này mà không thuộc loại nào ở trên (chưa biết giá vốn) thì không tự tính. */
    private const OTHER = ['sua rua', 'kem chong', 'kem duong', 'dau tay', 'tay te bao', 'den ', 'serum', 'mat na'];

    public static function get(): array
    {
        $r = json_decode((string) Settings::get('cost_rules', ''), true);
        if (is_array($r) && !empty($r['components'])) {
            return ['components' => $r['components']];
        }
        $out = self::DEFAULT;
        if (is_array($r) && !empty($r['units'])) { // bản cũ: chỉ có bông tẩy trang
            foreach ($out['components'] as &$c) {
                if ($c['key'] === 'bông tẩy trang') { $c['units'] = $r['units']; }
            }
            unset($c);
        }
        return $out;
    }

    /** Lưu bảng giá vốn: $rows = [[loại, đơn vị, giá], ...] theo thứ tự hiển thị. */
    public static function saveRows(array $rows): void
    {
        $known = [];
        foreach (self::get()['components'] as $c) { $known[$c['key']] = $c; }
        $comps = [];
        foreach ($rows as [$key, $unit, $cost]) {
            $key = mb_strtolower(trim((string) $key));
            $unit = mb_strtolower(trim((string) $unit));
            $cost = (int) preg_replace('/\D/', '', (string) $cost);
            if ($key === '' || $unit === '' || $cost <= 0) {
                continue;
            }
            $comps[$key] ??= ['key' => $key, 'match' => $known[$key]['match'] ?? [self::ascii($key)], 'units' => []];
            $comps[$key]['units'][$unit] = $cost;
        }
        Settings::set('cost_rules', json_encode(['components' => array_values($comps)], JSON_UNESCAPED_UNICODE));
    }

    /** Bản cũ (chỉ bông tẩy trang): đổi giá theo đơn vị của bông, giữ các loại khác. */
    public static function save(string $scope, array $units): void
    {
        $rows = [];
        $scope = mb_strtolower(trim($scope)) ?: 'bông tẩy trang';
        foreach (self::get()['components'] as $c) {
            if ($c['key'] === $scope) {
                foreach ($units as $u => $v) { $rows[] = [$scope, $u, $v]; }
            } else {
                foreach ($c['units'] as $u => $v) { $rows[] = [$c['key'], $u, $v]; }
            }
        }
        self::saveRows($rows);
    }

    public static function ascii(string $s): string
    {
        $s = mb_strtolower($s);
        $s = strtr($s, ['đ' => 'd']);
        $t = class_exists('Normalizer') ? Normalizer::normalize($s, Normalizer::FORM_D) : $s;
        $t = preg_replace('/\p{Mn}+/u', '', (string) $t);
        return (string) $t;
    }

    /** Số lượng từng đơn vị trong 1 đoạn chữ; null = đoạn này không nói gì hoặc mập mờ. */
    private static function count(string $text, array $units, bool $strict, bool $needNum = false): ?array
    {
        $t = ' ' . self::ascii($text) . ' ';
        $found = [];
        foreach (array_keys($units) as $u) {
            $a = preg_quote(self::ascii((string) $u), '/');
            preg_match_all('/(\d+)\s*' . $a . '\b/u', $t, $m);
            $nums = array_map('intval', $m[1]);
            if (count($nums) > 1 && $strict) {
                return null; // vd tên chung "Combo 4 Gói & 8 Gói": phải dựa vào tên phân loại
            }
            if ($nums) {
                $found[$u] = array_sum($nums);
            } elseif (!$needNum && preg_match('/\b' . $a . '\b/u', $t)) {
                $found[$u] = 1;
            }
        }
        return $found ?: null;
    }

    /** Loại sản phẩm đầu tiên (theo thứ tự ưu tiên) có từ khoá trong đoạn chữ. */
    private static function compOf(string $ascii, array $comps): ?array
    {
        $ascii = ' ' . preg_replace('/[^a-z0-9.]+/u', ' ', $ascii) . ' '; // " ntt " / " btt " là chữ viết tắt
        foreach ($comps as $c) {
            foreach ($c['match'] as $m) {
                if (str_contains($ascii, $m)) {
                    return $c;
                }
            }
        }
        return null;
    }

    /** Các loại sản phẩm có mặt trong tên (mỗi đoạn tách bởi + & chỉ tính 1 loại). */
    private static function present(string $text, array $comps): array
    {
        $out = [];
        foreach (preg_split('/[+&]/u', self::ascii($text)) as $seg) {
            if ($c = self::compOf($seg, $comps)) {
                $out[$c['key']] = $c;
            }
        }
        return $out;
    }

    /** Thuộc phạm vi tự tính (có ít nhất 1 loại sản phẩm đã biết giá vốn). */
    public static function inScope(string $text, ?array $rules = null): bool
    {
        return (bool) self::present($text, ($rules ?? self::get())['components']);
    }

    /** Giá vốn của 1 SKU, hoặc null nếu không thuộc phạm vi / không đọc được quy cách. */
    public static function compute(string $name, string $variant, string $sku, ?array $rules = null, bool $multi = false): ?int
    {
        $comps = ($rules ?? self::get())['components'];
        $all = self::ascii($name . ' ' . $variant);
        foreach (self::OTHER as $o) {
            $known = false;
            foreach ($comps as $c) {
                foreach ($c['match'] as $m) { $known = $known || str_contains($m, trim($o)) || str_contains(trim($o), $m); }
            }
            if (!$known && str_contains($all . ' ', $o)) {
                return null;
            }
        }
        $base = preg_replace('/ – \S+$/u', '', $name);
        $present = self::present($base . ' + ' . $variant, $comps);
        if (!$present) {
            return null;
        }
        if (count($present) > 1) {
            return self::combo($base, $variant, $present);
        }
        $c = reset($present);
        // Mã SKU: QP_COMBO3HOP / QPBTT-CBHOP => "3 hop", "hop"
        $skuText = preg_replace(['/[_\-]+/', '/x(?=\d)/i', '/(\d)([a-z])/i', '/([a-z])(\d)/i'], [' ', ' x ', '$1 $2', '$1 $2'], $sku);
        // Phân loại khách chọn có số rõ ràng ("Combo 3 hộp") đi trước, vì 1 tên sản phẩm "Combo 4 Gói" bán nhiều phân loại khác nhau;
        // sau đó tới tên có 1 số rõ ràng; tên có nhiều số ("4 Gói & 8 Gói") thì dựa vào phân loại / mã.
        // SKU nhiều phân loại: tên chung chỉ tính khi có số đứng trước đơn vị, không lấy chữ "Hộp 220 miếng" chung chung.
        foreach ([[$variant, true, true], [$base, true, $multi], [$variant, false, false], [(string) $skuText, false, false]] as [$src, $strict, $needNum]) {
            if (trim((string) $src) === '') {
                continue;
            }
            $n = self::count((string) $src, $c['units'], $strict, $needNum);
            if ($n) {
                $sum = 0;
                foreach ($n as $u => $q) {
                    $sum += $q * (int) $c['units'][$u];
                }
                return $sum;
            }
        }
        // Loại chỉ có 1 đơn vị (chai nước tẩy trang, hộp 2in1...): "Combo 2 Nước Tẩy Trang" / "Combo 2" => 2, không ghi số => 1.
        if (count($c['units']) !== 1) {
            return null;
        }
        $unit = (string) array_key_first($c['units']);
        $seg = ' ' . self::ascii($variant !== '' ? $variant : (string) $base) . ' ';
        $q = self::qty($seg, $unit, $c);
        if ($q === 1 && preg_match('/combo\s*(\d+)\b/u', $seg, $m)) {
            $q = (int) $m[1];
        }
        return $q * (int) $c['units'][$unit];
    }

    /** Số lượng trong 1 đoạn: số đứng trước đơn vị ("2 gói"), trước tên loại ("2 nước tẩy trang", "1 ntt"), hoặc đầu đoạn; không có => 1. */
    private static function qty(string $seg, string $unit, array $c): int
    {
        $t = ' ' . preg_replace('/[^a-z0-9.]+/u', ' ', self::ascii($seg)) . ' ';
        if (preg_match('/(\d+)\s*' . preg_quote(self::ascii($unit), '/') . '\b/u', $t, $m)) {
            return (int) $m[1];
        }
        foreach ($c['match'] as $k) {
            if (preg_match('/(\d+)\s*' . preg_quote(trim($k), '/') . '\b/u', $t, $m)) {
                return (int) $m[1];
            }
        }
        return preg_match('/^\s*(\d+)\s/u', $t, $m) ? (int) $m[1] : 1;
    }

    /**
     * Combo nhiều loại: tách theo + & ("1 chai + 2 gói", "Nước Tẩy Trang + 2 Gói Bông + Hộp Giấy Thấm Dầu"), mỗi đoạn
     * lấy loại theo từ khoá (hoặc theo đơn vị nếu chỉ 1 loại có đơn vị đó), số lượng = số đứng trước đơn vị / đầu đoạn.
     * Đoạn có loại mà không rõ đơn vị (vd "Bông Tẩy Trang" có cả gói lẫn hộp) => null, để anh nhập tay.
     */
    private static function combo(string $base, string $variant, array $present): ?int
    {
        foreach ([$variant, $base] as $src) {
            $segs = preg_split('/[+&|]/u', self::ascii((string) $src));
            if (trim((string) $src) === '' || count($segs) < 2) {
                continue;
            }
            $sum = 0;
            $ok = true;
            foreach ($segs as $seg) {
                $seg = ' ' . trim($seg) . ' ';
                $c = self::compOf($seg, $present);
                $byKey = $c !== null;
                $unit = null;
                foreach ($c ? [$c] : $present as $cand) {
                    foreach (array_keys($cand['units']) as $u) {
                        if (preg_match('/\b' . preg_quote(self::ascii((string) $u), '/') . '\b/u', $seg)) {
                            if (!$byKey && $unit !== null && $cand['key'] !== $c['key']) { $ok = false; } // đơn vị trùng nhiều loại
                            [$c, $unit] = [$cand, (string) $u];
                        }
                    }
                }
                if ($c === null) {
                    if (preg_match('/\d/', $seg)) { $ok = false; }
                    continue; // đoạn chữ mô tả, không phải hàng
                }
                if ($unit === null) {
                    if (count($c['units']) !== 1) { $ok = false; break; }
                    $unit = (string) array_key_first($c['units']);
                }
                $q = self::qty($seg, $unit, $c);
                $sum += $q * (int) $c['units'][$unit];
            }
            if ($ok && $sum > 0) {
                return $sum;
            }
        }
        return null;
    }

    /** Tên phân loại TikTok theo mã SKU: lấy từ danh sách sản phẩm, thiếu thì từ dòng hàng trong đơn gần đây. */
    public static function variants(PDO $pdo): array
    {
        $map = [];
        try {
            foreach ($pdo->query("SELECT seller_sku, sku_id, variant FROM tiktok_products WHERE variant <> ''")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $map[mb_strtolower(trim((string) $r['seller_sku']) ?: (string) $r['sku_id'])] = (string) $r['variant'];
            }
            try {
                foreach ($pdo->query("SELECT seller_sku, sku_id, variant FROM shopee_products WHERE variant <> ''")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $map[mb_strtolower(trim((string) $r['seller_sku']) ?: (string) $r['sku_id'])] ??= (string) $r['variant'];
                }
                foreach ($pdo->query('SELECT items_json FROM shopee_orders ORDER BY create_time DESC LIMIT 2000')->fetchAll(PDO::FETCH_COLUMN) as $j) {
                    foreach (json_decode((string) $j, true) ?: [] as $it) {
                        $k = mb_strtolower(trim((string) ($it['sku'] ?? '')) ?: (string) ($it['sku_id'] ?? ''));
                        if ($k !== '' && !isset($map[$k]) && trim((string) ($it['model'] ?? '')) !== '') {
                            $map[$k] = (string) $it['model'];
                        }
                    }
                }
            } catch (Throwable) {
                // chưa kết nối Shopee
            }
            foreach ($pdo->query('SELECT items_json FROM tiktok_orders ORDER BY create_time DESC LIMIT 4000')->fetchAll(PDO::FETCH_COLUMN) as $j) {
                foreach (json_decode((string) $j, true) ?: [] as $it) {
                    $k = mb_strtolower(trim((string) ($it['sku'] ?? '')) ?: (string) ($it['sku_id'] ?? ''));
                    if ($k !== '' && !isset($map[$k]) && trim((string) ($it['model'] ?? '')) !== '') {
                        $map[$k] = (string) $it['model'];
                    }
                }
            }
        } catch (Throwable) {
        }
        return $map;
    }

    /** Các SKU trong phạm vi: mã, tên, phân loại TikTok, giá tự tính (null = chưa đọc được), giá vốn hiện tại. */
    public static function preview(): array
    {
        $pdo = Records::pdo();
        $rules = self::get();
        $var = self::variants($pdo);
        $rows = [];
        foreach ($pdo->query('SELECT id, sku, name, cost, tiktok_sku, shopee_sku FROM ka_products ORDER BY name, sku')->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $code = (string) ($p['tiktok_sku'] ?: ($p['shopee_sku'] ?: $p['sku']));
            $v = $var[mb_strtolower(trim($code))] ?? '';
            if (!self::inScope($p['name'] . ' + ' . $v, $rules)) {
                continue;
            }
            $rows[] = ['id' => (int) $p['id'], 'sku' => (string) $p['sku'], 'name' => (string) $p['name'], 'variant' => $v,
                'auto' => self::compute((string) $p['name'], $v, $code, $rules, str_ends_with((string) $p['name'], ' – ' . $code)),
                'cost' => $p['cost'] === null ? null : (int) $p['cost']];
        }
        return $rows;
    }

    /** @return array{updated: int, kept: int, unknown: list<string>} */
    public static function apply(): array
    {
        $pdo = Records::pdo();
        $rules = self::get();
        $auto = json_decode((string) Settings::get('cost_auto', ''), true) ?: [];
        $var = self::variants($pdo);
        $out = ['updated' => 0, 'kept' => 0, 'unknown' => []];
        $up = $pdo->prepare('UPDATE ka_products SET cost = ? WHERE id = ?');
        foreach ($pdo->query('SELECT id, sku, name, cost, tiktok_sku, shopee_sku FROM ka_products')->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $key = mb_strtolower(trim((string) ($p['tiktok_sku'] ?: ($p['shopee_sku'] ?: $p['sku']))));
            $v = $var[$key] ?? '';
            $code = (string) ($p['tiktok_sku'] ?: ($p['shopee_sku'] ?: $p['sku']));
            // Tên có đuôi " – mã" = 1 trong nhiều phân loại của cùng sản phẩm: tên chung không nói được quy cách của mã này
            $cost = self::compute((string) $p['name'], $v, $code, $rules, str_ends_with((string) $p['name'], ' – ' . $code));
            $inScope = self::inScope((string) $p['name'] . ' + ' . $v, $rules);
            if ($cost === null) {
                if ($inScope) {
                    $out['unknown'][] = (string) $p['sku'];
                }
                continue;
            }
            $id = (string) $p['id'];
            $mine = isset($auto[$id]) && (string) $auto[$id] === (string) $p['cost'];
            if ($p['cost'] !== null && !$mine) {
                $out['kept']++; // giá anh nhập tay: giữ nguyên
                continue;
            }
            if ((string) $p['cost'] !== (string) $cost) {
                $up->execute([$cost, $p['id']]);
                Records::log('sua', 'products', (int) $p['id'], 'Giá vốn tự tính "' . $p['sku'] . '"' . ($v !== '' ? ' (' . $v . ')' : '') . ': ' . number_format($cost, 0, ',', '.') . 'đ');
                $out['updated']++;
            }
            $auto[$id] = $cost;
        }
        Settings::set('cost_auto', json_encode($auto));
        return $out;
    }
}

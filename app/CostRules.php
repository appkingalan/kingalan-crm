<?php
declare(strict_types=1);

/**
 * Giá vốn tự tính theo quy cách: vd bông tẩy trang 13.000đ/gói, 23.000đ/hộp; combo tự nhân theo số gói/hộp
 * đọc từ tên phân loại TikTok (vd "Combo 4 gói", "1 Hộp + 3 Gói"), mã SKU (QP_COMBO3HOP) hoặc tên sản phẩm.
 * Chỉ điền ô giá vốn đang trống hoặc do chính quy tắc này điền trước đó; giá anh nhập tay không bị đổi.
 */
final class CostRules
{
    public const DEFAULT = ['scope' => 'bông tẩy trang', 'units' => ['gói' => 13000, 'hộp' => 23000]];
    /** Combo lẫn sản phẩm khác (chưa biết giá vốn) thì không tự tính. */
    private const OTHER = ['nuoc tay trang', 'giay tham', 'sua rua', 'kem ', 'dau tay', 'tay te bao', 'bong duong', 'den '];

    public static function get(): array
    {
        $r = json_decode((string) Settings::get('cost_rules', ''), true);
        return is_array($r) && isset($r['units']) ? $r + self::DEFAULT : self::DEFAULT;
    }

    public static function save(string $scope, array $units): void
    {
        $clean = [];
        foreach ($units as $u => $c) {
            $u = mb_strtolower(trim((string) $u));
            $c = (int) preg_replace('/\D/', '', (string) $c);
            if ($u !== '' && $c > 0) {
                $clean[$u] = $c;
            }
        }
        Settings::set('cost_rules', json_encode(['scope' => mb_strtolower(trim($scope)), 'units' => $clean], JSON_UNESCAPED_UNICODE));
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
            $a = preg_quote(self::ascii($u), '/');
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

    /** Giá vốn của 1 SKU, hoặc null nếu không thuộc phạm vi / không đọc được quy cách. */
    public static function compute(string $name, string $variant, string $sku, ?array $rules = null, bool $multi = false): ?int
    {
        $rules ??= self::get();
        $all = self::ascii($name . ' ' . $variant);
        if ($rules['scope'] !== '' && !str_contains($all, self::ascii($rules['scope']))) {
            return null;
        }
        foreach (self::OTHER as $o) {
            if (str_contains($all . ' ', $o)) {
                return null;
            }
        }
        // Mã SKU: QP_COMBO3HOP / QPBTT-CBHOP => "3 hop", "hop"
        $skuText = preg_replace(['/[_\-]+/', '/x(?=\d)/i', '/(\d)([a-z])/i', '/([a-z])(\d)/i'], [' ', ' x ', '$1 $2', '$1 $2'], $sku);
        // Tên sản phẩm có số rõ ràng ("Combo 4 Gói | 600 Miếng") đi trước; tên có nhiều số ("4 Gói & 8 Gói") thì dựa vào phân loại / mã.
        // SKU nhiều phân loại: tên chung chỉ tính khi có số đứng trước gói/hộp, không lấy chữ "Hộp 220 miếng" chung chung.
        $base = preg_replace('/ – \S+$/u', '', $name);
        foreach ([[$base, true, $multi], [$variant, false, false], [(string) $skuText, false, false]] as [$src, $strict, $needNum]) {
            if (trim((string) $src) === '') {
                continue;
            }
            $c = self::count((string) $src, $rules['units'], $strict, $needNum);
            if ($c) {
                $sum = 0;
                foreach ($c as $u => $n) {
                    $sum += $n * (int) $rules['units'][$u];
                }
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
            if ($rules['scope'] !== '' && !str_contains(self::ascii($p['name'] . ' ' . $v), self::ascii($rules['scope']))) {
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
            $inScope = $rules['scope'] === '' || str_contains(self::ascii($p['name'] . ' ' . $v), self::ascii($rules['scope']));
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

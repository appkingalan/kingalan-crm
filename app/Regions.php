<?php
declare(strict_types=1);

/** Doanh số đơn bán (trừ huỷ) theo tỉnh / thành của khách, N ngày gần nhất. */
final class Regions
{
    private const ALIAS = [
        'hcm' => 'TP. Hồ Chí Minh', 'tphcm' => 'TP. Hồ Chí Minh', 'ho chi minh' => 'TP. Hồ Chí Minh', 'sai gon' => 'TP. Hồ Chí Minh', 'saigon' => 'TP. Hồ Chí Minh', 'sg' => 'TP. Hồ Chí Minh',
        'hn' => 'Hà Nội', 'ha noi' => 'Hà Nội', 'hanoi' => 'Hà Nội', 'dn' => 'Đà Nẵng', 'da nang' => 'Đà Nẵng', 'can tho' => 'Cần Thơ', 'hai phong' => 'Hải Phòng',
    ];

    /** 34 tỉnh / thành sau sắp xếp hành chính 01/07/2025 (gợi ý khi nhập). */
    public const PROVINCES = [
        'Hà Nội', 'TP. Hồ Chí Minh', 'Hải Phòng', 'Đà Nẵng', 'Cần Thơ', 'Huế',
        'An Giang', 'Bắc Ninh', 'Cà Mau', 'Cao Bằng', 'Đắk Lắk', 'Điện Biên', 'Đồng Nai', 'Đồng Tháp', 'Gia Lai', 'Hà Tĩnh', 'Hưng Yên',
        'Khánh Hòa', 'Lai Châu', 'Lâm Đồng', 'Lạng Sơn', 'Lào Cai', 'Nghệ An', 'Ninh Bình', 'Phú Thọ', 'Quảng Ngãi', 'Quảng Ninh',
        'Quảng Trị', 'Sơn La', 'Tây Ninh', 'Thái Nguyên', 'Thanh Hóa', 'Tuyên Quang', 'Vĩnh Long',
    ];

    /** Tỉnh cũ (trước 07/2025) => tỉnh mới đã gộp vào. */
    public const MERGED = [
        'Hà Giang' => 'Tuyên Quang', 'Yên Bái' => 'Lào Cai', 'Bắc Kạn' => 'Thái Nguyên', 'Vĩnh Phúc' => 'Phú Thọ', 'Hòa Bình' => 'Phú Thọ',
        'Bắc Giang' => 'Bắc Ninh', 'Thái Bình' => 'Hưng Yên', 'Hải Dương' => 'Hải Phòng', 'Hà Nam' => 'Ninh Bình', 'Nam Định' => 'Ninh Bình',
        'Quảng Bình' => 'Quảng Trị', 'Quảng Nam' => 'Đà Nẵng', 'Kon Tum' => 'Quảng Ngãi', 'Bình Định' => 'Gia Lai', 'Ninh Thuận' => 'Khánh Hòa',
        'Đắk Nông' => 'Lâm Đồng', 'Bình Thuận' => 'Lâm Đồng', 'Phú Yên' => 'Đắk Lắk', 'Bà Rịa - Vũng Tàu' => 'TP. Hồ Chí Minh', 'Bình Dương' => 'TP. Hồ Chí Minh',
        'Bình Phước' => 'Đồng Nai', 'Long An' => 'Tây Ninh', 'Sóc Trăng' => 'Cần Thơ', 'Hậu Giang' => 'Cần Thơ', 'Bến Tre' => 'Vĩnh Long',
        'Trà Vinh' => 'Vĩnh Long', 'Tiền Giang' => 'Đồng Tháp', 'Bạc Liêu' => 'Cà Mau', 'Kiên Giang' => 'An Giang', 'Thừa Thiên Huế' => 'Huế',
    ];

    private const EXTRA = ['vung tau' => 'Bà Rịa - Vũng Tàu', 'brvt' => 'Bà Rịa - Vũng Tàu', 'tth' => 'Thừa Thiên Huế', 'daklak' => 'Đắk Lắk', 'daknong' => 'Đắk Nông', 'hoa binh' => 'Hòa Bình', 'khanh hoa' => 'Khánh Hòa', 'thanh hoa' => 'Thanh Hóa'];

    /** @var array<string,string>|null khoá không dấu, không khoảng trắng => tên chuẩn */
    private static ?array $known = null;

    private static function key(string $s): string
    {
        return preg_replace('/[^a-z]/', '', strtolower(Search::fold($s))) ?? '';
    }

    private static function known(): array
    {
        if (self::$known === null) {
            self::$known = [];
            foreach (array_merge(self::PROVINCES, array_keys(self::MERGED)) as $n) {
                self::$known[self::key($n)] = $n;
            }
            foreach (self::ALIAS + self::EXTRA as $k => $n) {
                self::$known[str_replace(' ', '', $k)] = $n;
            }
            self::$known['hochiminh'] = 'TP. Hồ Chí Minh';
        }
        return self::$known;
    }

    /** Tên theo 34 tỉnh mới: "Bình Dương" => "TP. Hồ Chí Minh". */
    public static function current(string $p): string
    {
        $n = self::norm($p);
        return self::MERGED[$n] ?? $n;
    }

    /** Tỉnh (theo 34 tỉnh mới) đang có khách => [tên mới => [cách ghi trên hồ sơ...]]. @return array<string,list<string>> */
    public static function inUse(): array
    {
        $out = [];
        foreach (Records::query("SELECT DISTINCT province FROM ka_customers WHERE province IS NOT NULL AND province <> ''") as $r) {
            $raw = (string) $r['province'];
            $n = self::current($raw);
            if ($n !== '') {
                $out[$n][] = $raw;
            }
        }
        ksort($out);
        return $out;
    }

    /** Lọc khách theo tỉnh mới (?tinh=), gồm cả tỉnh cũ đã gộp và cách viết khác. */
    public static function where(array $d, array $get): array
    {
        $t = trim((string) ($get['tinh'] ?? ''));
        if (($d['key'] ?? '') !== 'customers' || $t === '') {
            return [];
        }
        $raws = self::inUse()[self::current($t)] ?? [];
        if (!$raws) {
            return ['where' => '1 = 0'];
        }
        return ['where' => 't.province IN (' . implode(', ', array_map(static fn ($v) => Records::pdo()->quote($v), $raws)) . ')'];
    }

    /** Gộp cách viết khác nhau: "tp hcm", "TP.HCM", "Sài Gòn" => "TP. Hồ Chí Minh"; "tỉnh Bình Dương" => "Bình Dương". */
    public static function norm(string $p): string
    {
        $p = trim(preg_replace('/\s+/u', ' ', $p) ?? '');
        if ($p === '') {
            return '';
        }
        $bare = preg_replace('/^(tỉnh|tinh|thành phố|thanh pho|tp\.?)\s*/iu', '', $p) ?? $p;
        $known = self::known();
        $k = self::key($bare);
        if (isset($known[$k])) {
            return $known[$k];
        }
        return mb_convert_case(mb_strtolower(trim($bare)), MB_CASE_TITLE);
    }

    /** @return array{rows:list<array{name:string,rev:float,orders:int,customers:int,old:list<string>}>,none:float,total:float} */
    public static function sales(int $days = 90, ?string $owner = null): array
    {
        $sql = "SELECT c.id cid, COALESCE(c.province, '') prov, o.total FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id WHERE o.status <> 'Đã huỷ' AND o.order_date >= ?";
        $args = [date('Y-m-d', strtotime('-' . ($days - 1) . ' day'))];
        if ($owner !== null) {
            $sql .= ' AND o.owner = ?';
            $args[] = $owner;
        }
        $agg = [];
        $none = 0.0;
        $total = 0.0;
        foreach (Records::query($sql, $args) as $r) {
            $t = (float) $r['total'];
            $total += $t;
            $raw = self::norm((string) $r['prov']);
            $n = self::MERGED[$raw] ?? $raw;
            if ($n === '') {
                $none += $t;
                continue;
            }
            $agg[$n] ??= ['name' => $n, 'rev' => 0.0, 'orders' => 0, 'cust' => [], 'old' => []];
            if ($raw !== $n) {
                $agg[$n]['old'][$raw] = true;
            }
            $agg[$n]['rev'] += $t;
            $agg[$n]['orders']++;
            $agg[$n]['cust'][(int) $r['cid']] = true;
        }
        $rows = array_map(static fn ($a) => ['name' => $a['name'], 'rev' => $a['rev'], 'orders' => $a['orders'], 'customers' => count($a['cust']), 'old' => array_keys($a['old'])], array_values($agg));
        usort($rows, static fn ($a, $b) => $b['rev'] <=> $a['rev']);
        return ['rows' => $rows, 'none' => $none, 'total' => $total];
    }
}

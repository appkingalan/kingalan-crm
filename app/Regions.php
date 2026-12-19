<?php
declare(strict_types=1);

/** Doanh số đơn bán (trừ huỷ) theo tỉnh / thành của khách, N ngày gần nhất. */
final class Regions
{
    private const ALIAS = [
        'hcm' => 'TP. Hồ Chí Minh', 'tphcm' => 'TP. Hồ Chí Minh', 'ho chi minh' => 'TP. Hồ Chí Minh', 'sai gon' => 'TP. Hồ Chí Minh', 'saigon' => 'TP. Hồ Chí Minh', 'sg' => 'TP. Hồ Chí Minh',
        'hn' => 'Hà Nội', 'ha noi' => 'Hà Nội', 'hanoi' => 'Hà Nội', 'dn' => 'Đà Nẵng', 'da nang' => 'Đà Nẵng', 'can tho' => 'Cần Thơ', 'hai phong' => 'Hải Phòng',
    ];

    /** Gộp cách viết khác nhau: "tp hcm", "TP.HCM", "Sài Gòn" => "TP. Hồ Chí Minh"; "tỉnh Bình Dương" => "Bình Dương". */
    public static function norm(string $p): string
    {
        $p = trim(preg_replace('/\s+/u', ' ', $p) ?? '');
        if ($p === '') {
            return '';
        }
        $bare = preg_replace('/^(tỉnh|tinh|thành phố|thanh pho|tp\.?)\s*/iu', '', $p) ?? $p;
        $key = trim(preg_replace('/[^a-z ]/', '', strtolower(Search::fold($bare))) ?? '');
        if (isset(self::ALIAS[$key]) || isset(self::ALIAS[str_replace(' ', '', $key)])) {
            return self::ALIAS[$key] ?? self::ALIAS[str_replace(' ', '', $key)];
        }
        return mb_convert_case(mb_strtolower(trim($bare)), MB_CASE_TITLE);
    }

    /** @return array{rows:list<array{name:string,rev:float,orders:int,customers:int}>,none:float,total:float} */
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
            $n = self::norm((string) $r['prov']);
            if ($n === '') {
                $none += $t;
                continue;
            }
            $agg[$n] ??= ['name' => $n, 'rev' => 0.0, 'orders' => 0, 'cust' => []];
            $agg[$n]['rev'] += $t;
            $agg[$n]['orders']++;
            $agg[$n]['cust'][(int) $r['cid']] = true;
        }
        $rows = array_map(static fn ($a) => ['name' => $a['name'], 'rev' => $a['rev'], 'orders' => $a['orders'], 'customers' => count($a['cust'])], array_values($agg));
        usort($rows, static fn ($a, $b) => $b['rev'] <=> $a['rev']);
        return ['rows' => $rows, 'none' => $none, 'total' => $total];
    }
}

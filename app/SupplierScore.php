<?php
declare(strict_types=1);

/** Đánh giá nhà cung cấp 12 tháng: số đơn, tiền mua, giao đúng hẹn, số ngày giao TB, tỷ lệ trả lại, đơn đang trễ. */
final class SupplierScore
{
    /** @return array<int,array{sid:int,name:string,orders:int,spend:float,received:int,ontime:int,timed:int,pct:?int,lead:?float,late_open:int,ret_pct:?float,grade:string}> */
    public static function all(int $days = 365, ?int $sid = null): array
    {
        $since = date('Y-m-d', strtotime('-' . $days . ' day'));
        $sql = "SELECT o.id, o.code, o.supplier_id sid, s.name, o.order_date, o.expected_date, o.status, o.total, DATE(o.updated_at) upd,
                (SELECT MIN(m.move_date) FROM ka_stock_moves m WHERE m.ref_doc = o.code AND m.kind = 'Nhập' AND m.code LIKE 'PN-%') recv,
                (SELECT COALESCE(SUM(m.qty), 0) FROM ka_stock_moves m WHERE m.ref_doc = o.code AND m.kind = 'Nhập' AND m.code LIKE 'PN-%') qin,
                (SELECT COALESCE(SUM(ABS(m.qty)), 0) FROM ka_stock_moves m WHERE m.ref_doc = o.code AND m.kind = 'Xuất' AND m.code LIKE 'TN-%') qback
            FROM ka_purchase_orders o JOIN ka_suppliers s ON s.id = o.supplier_id
            WHERE o.status IN ('Đã đặt', 'Đã nhận') AND o.order_date >= ?" . ($sid ? ' AND o.supplier_id = ?' : '');
        $today = date('Y-m-d');
        $out = [];
        foreach (Records::query($sql, $sid ? [$since, $sid] : [$since]) as $r) {
            $k = (int) $r['sid'];
            $a = &$out[$k];
            $a ??= ['sid' => $k, 'name' => (string) $r['name'], 'orders' => 0, 'spend' => 0.0, 'received' => 0, 'ontime' => 0, 'timed' => 0, 'leads' => [], 'late_open' => 0, 'qin' => 0.0, 'qback' => 0.0];
            $a['orders']++;
            $a['spend'] += (float) $r['total'];
            if ($r['status'] === 'Đã nhận') {
                $a['received']++;
                $got = (string) ($r['recv'] ?: $r['upd']);
                $a['leads'][] = max(0, (int) round((strtotime($got) - strtotime((string) $r['order_date'])) / 86400));
                if ($r['expected_date']) {
                    $a['timed']++;
                    $a['ontime'] += $got <= $r['expected_date'] ? 1 : 0;
                }
                $a['qin'] += (float) $r['qin'];
                $a['qback'] += (float) $r['qback'];
            } elseif ($r['expected_date'] && $r['expected_date'] < $today) {
                $a['late_open']++;
                $a['timed']++; // đang trễ = 1 lần không đúng hẹn
            }
            unset($a);
        }
        foreach ($out as &$a) {
            $a['pct'] = $a['timed'] ? (int) round($a['ontime'] * 100 / $a['timed']) : null;
            $a['lead'] = $a['leads'] ? round(array_sum($a['leads']) / count($a['leads']), 1) : null;
            $a['ret_pct'] = $a['qin'] > 0 ? round($a['qback'] * 100 / $a['qin'], 1) : null;
            $a['grade'] = self::grade($a['pct'], $a['ret_pct']);
            unset($a['leads'], $a['qin'], $a['qback']);
        }
        unset($a);
        uasort($out, static fn ($x, $y) => $y['spend'] <=> $x['spend']);
        return $out;
    }

    public static function of(int $sid): ?array
    {
        return self::all(365, $sid)[$sid] ?? null;
    }

    /** Tốt: đúng hẹn ≥ 90% và trả lại < 2%; Cần chú ý: đúng hẹn < 70% hoặc trả lại ≥ 5%; còn lại Khá. Chưa đủ dữ liệu khi chưa có đơn hẹn ngày. */
    public static function grade(?int $pct, ?float $ret): string
    {
        if ($pct === null && $ret === null) {
            return 'Chưa đủ dữ liệu';
        }
        if (($pct !== null && $pct < 70) || ($ret !== null && $ret >= 5)) {
            return 'Cần chú ý';
        }
        return ($pct ?? 100) >= 90 && ($ret ?? 0) < 2 ? 'Tốt' : 'Khá';
    }

    public static function tone(string $g): string
    {
        return ['Tốt' => 'ok', 'Khá' => 'info', 'Cần chú ý' => 'bad'][$g] ?? 'warn';
    }

    /** "8 đơn · mua 120tr · đúng hẹn 6/7 (86%) · giao TB 4,5 ngày · trả lại 1,2% · 1 đơn đang trễ" */
    public static function line(array $a): string
    {
        return implode(' · ', array_filter([
            $a['orders'] . ' đơn', 'mua ' . money_short($a['spend']),
            $a['pct'] !== null ? 'đúng hẹn ' . $a['ontime'] . '/' . $a['timed'] . ' (' . $a['pct'] . '%)' : 'chưa có đơn ghi ngày hẹn',
            $a['lead'] !== null ? 'giao TB ' . num($a['lead'], fmod($a['lead'], 1) ? 1 : 0) . ' ngày' : null,
            $a['ret_pct'] !== null ? 'trả lại ' . num($a['ret_pct'], fmod($a['ret_pct'], 1) ? 1 : 0) . '%' : null,
            $a['late_open'] ? $a['late_open'] . ' đơn đang trễ' : null,
        ]));
    }
}

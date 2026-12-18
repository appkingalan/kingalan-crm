<?php
declare(strict_types=1);

/**
 * Công nợ phải trả nhà cung cấp + dự báo dòng tiền ngắn hạn.
 * Hạn trả 1 đơn mua = (ngày hẹn giao, không có thì ngày đặt) + "Hạn thanh toán (ngày)" của NCC.
 * Dòng tiền N ngày = tồn quỹ hiện tại + tiền khách đến hạn trả trong N ngày (theo hạn thanh toán khách,
 * gồm nợ đã quá hạn) − tiền NCC đến hạn trong N ngày (gồm đã quá hạn).
 */
final class Payables
{
    /** @return list<array{id:int,code:string,supplier_id:int,supplier:string,left:float,due:string,late:int}> */
    public static function open(?int $now = null): array
    {
        $now ??= time();
        $today = strtotime(date('Y-m-d', $now));
        $out = [];
        foreach (Records::query("SELECT po.id, po.code, po.supplier_id, s.name supplier, COALESCE(s.pay_days, 0) days, COALESCE(po.expected_date, po.order_date) base,
                po.total - COALESCE(po.paid, 0) owe FROM ka_purchase_orders po JOIN ka_suppliers s ON s.id = po.supplier_id
                WHERE po.status IN ('Đã đặt', 'Đã nhận') AND po.total - COALESCE(po.paid, 0) > 0 ORDER BY base, po.id") as $r) {
            $due = date('Y-m-d', strtotime((string) $r['base'] . ' +' . max(0, (int) $r['days']) . ' day'));
            $out[] = ['id' => (int) $r['id'], 'code' => (string) $r['code'], 'supplier_id' => (int) $r['supplier_id'], 'supplier' => (string) $r['supplier'],
                'left' => (float) $r['owe'], 'due' => $due, 'late' => (int) round(($today - strtotime($due)) / 86400)];
        }
        usort($out, static fn ($a, $b) => [$a['due'], $a['id']] <=> [$b['due'], $b['id']]);
        return $out;
    }

    /**
     * Gom theo NCC: quá hạn, đến hạn trong 7 ngày, sau 7 ngày. Quá hạn nhiều nhất lên đầu.
     * @return list<array{id:int,name:string,total:float,overdue:float,week:float,later:float,next:string,orders:int,late:int}>
     */
    public static function bySupplier(?int $now = null): array
    {
        $g = [];
        foreach (self::open($now) as $p) {
            $s = &$g[$p['supplier_id']];
            $s ??= ['id' => $p['supplier_id'], 'name' => $p['supplier'], 'total' => 0.0, 'overdue' => 0.0, 'week' => 0.0, 'later' => 0.0, 'next' => $p['due'], 'orders' => 0, 'late' => 0];
            $s['total'] += $p['left'];
            $s['orders']++;
            $s['next'] = min($s['next'], $p['due']);
            if ($p['late'] > 0) {
                $s['overdue'] += $p['left'];
                $s['late'] = max($s['late'], $p['late']);
            } elseif ($p['late'] >= -7) {
                $s['week'] += $p['left'];
            } else {
                $s['later'] += $p['left'];
            }
            unset($s);
        }
        $out = array_values($g);
        usort($out, static fn ($a, $b) => [$b['overdue'], $a['next']] <=> [$a['overdue'], $b['next']]);
        return $out;
    }

    /**
     * Dự báo dòng tiền $days ngày tới.
     * @return array{cash:float,in:float,out:float,end:float,days:int,in_late:float,out_late:float}
     */
    public static function forecast(int $days = 14, ?int $now = null): array
    {
        $now ??= time();
        $today = date('Y-m-d', $now);
        $until = date('Y-m-d', strtotime($today . ' +' . $days . ' day'));
        $cash = array_sum(array_column(CashBook::balances($today), 'balance'));
        $in = $inLate = 0.0;
        foreach (Records::query("SELECT o.order_date, COALESCE(c.pay_days, 0) days, o.total - COALESCE(o.paid, 0) owe FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id
                WHERE o.status <> 'Đã huỷ' AND o.total - COALESCE(o.paid, 0) > 0") as $o) {
            $due = date('Y-m-d', strtotime((string) $o['order_date'] . ' +' . max(0, (int) $o['days']) . ' day'));
            if ($due <= $until) {
                $in += (float) $o['owe'];
                $inLate += $due < $today ? (float) $o['owe'] : 0.0;
            }
        }
        $out = $outLate = 0.0;
        foreach (self::open($now) as $p) {
            if ($p['due'] <= $until) {
                $out += $p['left'];
                $outLate += $p['late'] > 0 ? $p['left'] : 0.0;
            }
        }
        return ['cash' => $cash, 'in' => $in, 'out' => $out, 'end' => $cash + $in - $out, 'days' => $days, 'in_late' => $inLate, 'out_late' => $outLate];
    }
}

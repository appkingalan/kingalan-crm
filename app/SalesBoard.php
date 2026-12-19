<?php
declare(strict_types=1);

/**
 * Bảng thành tích bán hàng theo tháng, mỗi nhân viên bán: doanh số đơn (trừ huỷ), số đơn, đã thu trên các đơn đó,
 * khách mới phụ trách, cơ hội đang mở, lãi gộp (chỉ quản lý). So với cùng kỳ tháng trước (cùng số ngày).
 */
final class SalesBoard
{
    /** @return list<array{user:string,name:string,rev:float,orders:int,paid:float,newc:int,open:int,gp:?float,prev:float,calls:int,trend:?float}> */
    public static function month(?int $now = null): array
    {
        $now ??= time();
        $m0 = date('Y-m-01', $now);
        $m1 = date('Y-m-d', strtotime('+1 day', $now));
        $p0 = date('Y-m-01', strtotime('first day of last month', $now));
        $day = (int) date('j', $now);
        $p1 = date('Y-m-d', min(strtotime($p0 . ' +' . $day . ' day'), strtotime($m0))); // cùng kỳ tháng trước
        $rows = [];
        $get = static function (string $u) use (&$rows): array {
            return $rows[$u] ??= ['user' => $u, 'rev' => 0.0, 'orders' => 0, 'paid' => 0.0, 'newc' => 0, 'open' => 0, 'gp' => 0.0, 'cost' => 0.0, 'prev' => 0.0, 'calls' => 0];
        };
        foreach (Records::query("SELECT * FROM ka_orders WHERE status <> 'Đã huỷ' AND owner IS NOT NULL AND owner <> '' AND order_date >= ? AND order_date < ?", [$m0, $m1]) as $o) {
            $get((string) $o['owner']);
            $p = Profit::order($o);
            $rows[$o['owner']]['rev'] += (float) $o['total'];
            $rows[$o['owner']]['orders']++;
            $rows[$o['owner']]['paid'] += (float) $o['paid'];
            $rows[$o['owner']]['gp'] += $p['gp'];
            $rows[$o['owner']]['cost'] += $p['cost'];
        }
        foreach (Records::query("SELECT owner u, COALESCE(SUM(total),0) s FROM ka_orders WHERE status <> 'Đã huỷ' AND owner IS NOT NULL AND owner <> '' AND order_date >= ? AND order_date < ? GROUP BY owner", [$p0, $p1]) as $x) {
            $get((string) $x['u']);
            $rows[$x['u']]['prev'] = (float) $x['s'];
        }
        foreach (Records::query("SELECT owner u, COUNT(*) n FROM ka_customers WHERE owner IS NOT NULL AND owner <> '' AND created_at >= ? GROUP BY owner", [$m0]) as $x) {
            $get((string) $x['u']);
            $rows[$x['u']]['newc'] = (int) $x['n'];
        }
        foreach (Records::query("SELECT owner u, COUNT(*) n FROM ka_deals WHERE owner IS NOT NULL AND owner <> '' AND stage NOT IN ('Chốt hợp đồng', 'Thất bại') GROUP BY owner") as $x) {
            $get((string) $x['u']);
            $rows[$x['u']]['open'] = (int) $x['n'];
        }
        try { // liên hệ khách trong tháng: ghi cuộc gọi + tin Zalo soạn sẵn đã gửi
            foreach (Records::query("SELECT username u, COUNT(*) n FROM ka_activity WHERE action IN ('goi', 'zalo') AND created_at >= ? GROUP BY username", [$m0]) as $x) {
                $get((string) $x['u']);
                $rows[$x['u']]['calls'] = (int) $x['n'];
            }
        } catch (Throwable) {
        }
        $names = Users::names();
        $out = [];
        foreach ($rows as $u => $r) {
            if (!isset($names[$u]) || ($r['rev'] <= 0 && $r['prev'] <= 0 && !$r['newc'] && !$r['open'] && !$r['calls'])) {
                continue;
            }
            $r['name'] = $names[$u];
            $r['trend'] = $r['prev'] > 0 ? round(($r['rev'] - $r['prev']) * 100 / $r['prev']) : null;
            $out[] = $r;
        }
        usort($out, static fn ($a, $b) => [$b['rev'], $b['orders']] <=> [$a['rev'], $a['orders']]);
        return $out;
    }
}

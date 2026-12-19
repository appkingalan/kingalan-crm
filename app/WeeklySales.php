<?php
declare(strict_types=1);

/**
 * Báo cáo kinh doanh tuần (thứ Hai 8–12h, ka_settings sales_week_sent): gửi quản trị / quản lý 1 thông báo gọn
 * tuần trước so với tuần trước nữa: doanh số đơn, số đơn, lãi gộp (khi có giá vốn), khách mới, người bán dẫn đầu, nợ quá hạn.
 */
final class WeeklySales
{
    /** @return array{from:string,to:string,rev:float,prev:float,orders:int,gp:float,cost:float,newc:int,top:?array,debt:int,overdue:float} */
    public static function summary(?int $now = null): array
    {
        $now ??= time();
        $mon = strtotime('monday this week', $now);
        $from = date('Y-m-d', strtotime('-7 day', $mon));
        $to = date('Y-m-d', $mon);                       // [from, to)
        $pfrom = date('Y-m-d', strtotime('-14 day', $mon));
        $rows = Records::query("SELECT * FROM ka_orders WHERE status <> 'Đã huỷ' AND order_date >= ? AND order_date < ?", [$from, $to]);
        $rev = $gp = $cost = 0.0;
        $by = [];
        foreach ($rows as $o) {
            $p = Profit::order($o);
            $rev += (float) $o['total'];
            $gp += $p['gp'];
            $cost += $p['cost'];
            if ($o['owner']) {
                $by[$o['owner']] = ($by[$o['owner']] ?? 0) + (float) $o['total'];
            }
        }
        arsort($by);
        $topU = array_key_first($by);
        $prev = (float) (Records::query("SELECT COALESCE(SUM(total), 0) s FROM ka_orders WHERE status <> 'Đã huỷ' AND order_date >= ? AND order_date < ?", [$pfrom, $from])[0]['s'] ?? 0);
        $newc = (int) (Records::query('SELECT COUNT(*) n FROM ka_customers WHERE created_at >= ? AND created_at < ?', [$from . ' 00:00:00', $to . ' 00:00:00'])[0]['n'] ?? 0);
        $src = Records::query("SELECT source s, COUNT(*) n FROM ka_customers WHERE created_at >= ? AND created_at < ? AND source IS NOT NULL AND source <> '' GROUP BY source ORDER BY n DESC LIMIT 1", [$from . ' 00:00:00', $to . ' 00:00:00'])[0] ?? null;
        $dl = Records::query("SELECT SUM(stage = 'Chốt hợp đồng') w, SUM(stage = 'Thất bại') l FROM ka_deals WHERE stage IN ('Chốt hợp đồng', 'Thất bại') AND updated_at >= ? AND updated_at < ?", [$from . ' 00:00:00', $to . ' 00:00:00'])[0] ?? [];
        $risky = [];
        try {
            $risky = Credit::risky(null, $now);
        } catch (Throwable) {
        }
        return ['from' => $from, 'to' => date('Y-m-d', strtotime('-1 day', $mon)), 'rev' => $rev, 'prev' => $prev, 'orders' => count($rows), 'gp' => $gp, 'cost' => $cost, 'newc' => $newc,
            'top' => $topU !== null ? ['user' => (string) $topU, 'name' => Users::names()[$topU] ?? (string) $topU, 'rev' => (float) $by[$topU]] : null,
            'src' => $src ? ['name' => (string) $src['s'], 'n' => (int) $src['n']] : null, 'won' => (int) ($dl['w'] ?? 0), 'lost' => (int) ($dl['l'] ?? 0),
            'debt' => count($risky), 'overdue' => (float) array_sum(array_column($risky, 'overdue'))];
    }

    public static function text(array $s): string
    {
        $trend = $s['prev'] > 0 ? ' (' . ($s['rev'] >= $s['prev'] ? '+' : '') . round(($s['rev'] - $s['prev']) * 100 / $s['prev']) . '% so tuần trước nữa)' : '';
        $parts = ['Kinh doanh tuần ' . date('d/m', strtotime($s['from'])) . '–' . date('d/m', strtotime($s['to'])) . ': doanh số ' . money_short($s['rev']) . $trend . ', ' . $s['orders'] . ' đơn'];
        if ($s['cost'] > 0) {
            $parts[] = 'lãi gộp ' . money_short($s['gp']) . ($s['rev'] > 0 ? ' (' . round($s['gp'] * 100 / max(1, $s['rev'])) . '%)' : '');
        }
        $parts[] = $s['newc'] . ' khách mới' . (!empty($s['src']) ? ' (nhiều nhất từ ' . $s['src']['name'] . ': ' . $s['src']['n'] . ')' : '');
        if (($s['won'] ?? 0) + ($s['lost'] ?? 0) > 0) {
            $parts[] = 'cơ hội chốt ' . $s['won'] . ' / thất bại ' . $s['lost'] . ' (tỷ lệ chốt ' . round($s['won'] * 100 / ($s['won'] + $s['lost'])) . '%)';
        }
        if ($s['top']) {
            $parts[] = 'dẫn đầu ' . $s['top']['name'] . ' ' . money_short($s['top']['rev']);
        }
        if ($s['debt']) {
            $parts[] = $s['debt'] . ' khách nợ quá hạn / vượt hạn mức' . ($s['overdue'] > 0 ? ' (' . money_short($s['overdue']) . ' quá hạn)' : '');
        }
        return implode('; ', $parts) . '.';
    }

    /** @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $mon = date('Y-m-d', $now);
        if ((int) date('N', $now) !== 1 || (int) date('G', $now) < 8 || (int) date('G', $now) >= 12 || Settings::get('sales_week_sent') === $mon) {
            return [];
        }
        Settings::set('sales_week_sent', $mon);
        $s = self::summary($now);
        if ($s['orders'] === 0 && $s['prev'] <= 0 && !$s['debt']) {
            return []; // chưa dùng đơn sỉ: không gửi tin rỗng
        }
        $msg = self::text($s);
        $out = [];
        foreach (Records::query("SELECT username FROM users WHERE active = 1 AND level IN ('admin', 'manager')") as $u) {
            Notify::send((string) $u['username'], 'chart', $msg, url('kinh-doanh') . '#thanh-tich');
            $out[] = $u['username'] . ': ' . $msg;
        }
        return $out;
    }
}

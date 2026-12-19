<?php
declare(strict_types=1);

/**
 * Cơ hội bán hàng cần chăm: đang mở mà đã quá ngày dự kiến chốt, hoặc 14 ngày chưa cập nhật.
 * Trang Kinh doanh hiện danh sách; sáng thứ Hai mỗi người phụ trách nhận 1 thông báo tổng hợp.
 */
final class Deals
{
    public const STALE_DAYS = 14;

    public const LOST = ['Giá cao hơn đối thủ', 'Chọn nhà cung cấp khác', 'Chưa có nhu cầu / hoãn', 'Không liên lạc được', 'Sản phẩm chưa phù hợp', 'Chính sách / công nợ không đáp ứng', 'Khác'];

    /**
     * Kết quả cơ hội đã đóng trong N ngày (theo lần cập nhật cuối): chốt / thất bại, tỷ lệ thắng theo người, lý do thất bại.
     * @return array{won:int,won_value:float,lost:int,lost_value:float,rate:?int,people:list<array{owner:string,won:int,lost:int,won_value:float,rate:?int}>,reasons:list<array{reason:string,n:int,value:float}>}
     */
    public static function outcome(int $days = 90, ?string $owner = null): array
    {
        $rows = Records::query("SELECT COALESCE(owner, '') owner, stage, COALESCE(value, 0) value, COALESCE(NULLIF(lost_reason, ''), 'Chưa ghi lý do') reason FROM ka_deals
            WHERE stage IN ('Chốt hợp đồng', 'Thất bại') AND updated_at >= ?" . ($owner !== null ? ' AND owner = ?' : ''),
            $owner !== null ? [date('Y-m-d', strtotime('-' . $days . ' day')), $owner] : [date('Y-m-d', strtotime('-' . $days . ' day'))]);
        $out = ['won' => 0, 'won_value' => 0.0, 'lost' => 0, 'lost_value' => 0.0, 'rate' => null, 'people' => [], 'reasons' => []];
        $people = [];
        $reasons = [];
        foreach ($rows as $r) {
            $won = $r['stage'] === 'Chốt hợp đồng';
            $v = (float) $r['value'];
            $p = &$people[$r['owner']];
            $p ??= ['owner' => $r['owner'], 'won' => 0, 'lost' => 0, 'won_value' => 0.0];
            if ($won) {
                $out['won']++;
                $out['won_value'] += $v;
                $p['won']++;
                $p['won_value'] += $v;
            } else {
                $out['lost']++;
                $out['lost_value'] += $v;
                $p['lost']++;
                $x = &$reasons[$r['reason']];
                $x ??= ['reason' => $r['reason'], 'n' => 0, 'value' => 0.0];
                $x['n']++;
                $x['value'] += $v;
                unset($x);
            }
            unset($p);
        }
        $rate = static fn (int $w, int $l): ?int => $w + $l ? (int) round($w * 100 / ($w + $l)) : null;
        $out['rate'] = $rate($out['won'], $out['lost']);
        foreach ($people as &$p) {
            $p['rate'] = $rate($p['won'], $p['lost']);
        }
        unset($p);
        usort($people, static fn ($a, $b) => [$b['won_value'], $b['won']] <=> [$a['won_value'], $a['won']]);
        usort($reasons, static fn ($a, $b) => [$b['n'], $b['value']] <=> [$a['n'], $a['value']]);
        $out['people'] = array_values($people);
        $out['reasons'] = array_values($reasons);
        return $out;
    }

    /** @return list<array{id:int,name:string,customer:?string,value:float,stage:string,owner:?string,expected_date:?string,updated_at:string,why:string}> */
    public static function attention(?string $owner = null, int $limit = 50): array
    {
        $p = [date('Y-m-d'), date('Y-m-d H:i:s', strtotime('-' . self::STALE_DAYS . ' day'))];
        $sql = "SELECT d.id, d.name, c.name customer, d.value, d.stage, d.owner, d.expected_date, d.updated_at FROM ka_deals d LEFT JOIN ka_customers c ON c.id = d.customer_id
            WHERE d.stage NOT IN ('Chốt hợp đồng', 'Thất bại') AND ((d.expected_date IS NOT NULL AND d.expected_date < ?) OR d.updated_at < ?)";
        if ($owner !== null) {
            $sql .= ' AND d.owner = ?';
            $p[] = $owner;
        }
        $rows = Records::query($sql . ' ORDER BY d.expected_date IS NULL, d.expected_date, d.value DESC LIMIT ' . max(1, $limit), $p);
        $today = date('Y-m-d');
        return array_map(static function ($r) use ($today) {
            $late = $r['expected_date'] !== null && $r['expected_date'] < $today;
            $why = $late ? 'Quá hạn chốt ' . (int) ((strtotime($today) - strtotime($r['expected_date'])) / 86400) . ' ngày'
                : 'Chưa cập nhật ' . (int) ((time() - strtotime($r['updated_at'])) / 86400) . ' ngày';
            return ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'customer' => $r['customer'], 'value' => (float) $r['value'], 'stage' => (string) $r['stage'],
                'owner' => $r['owner'], 'expected_date' => $r['expected_date'], 'updated_at' => (string) $r['updated_at'], 'why' => $why];
        }, $rows);
    }

    /** Sáng thứ Hai 8–12h: mỗi người phụ trách nhận 1 thông báo tổng hợp cơ hội cần chăm. @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $mon = date('Y-m-d', $now);
        if ((int) date('N', $now) !== 1 || (int) date('G', $now) < 8 || (int) date('G', $now) >= 12 || Settings::get('deals_sent') === $mon) {
            return [];
        }
        Settings::set('deals_sent', $mon);
        $by = [];
        foreach (self::attention(null, 500) as $d) {
            if ($d['owner']) {
                $by[$d['owner']][] = $d;
            }
        }
        $out = [];
        foreach ($by as $u => $list) {
            $val = array_sum(array_column($list, 'value'));
            $names = implode(', ', array_map(static fn ($d) => $d['name'], array_slice($list, 0, 3))) . (count($list) > 3 ? '…' : '');
            $msg = count($list) . ' cơ hội bán hàng cần chăm (' . money_short($val) . '): ' . $names . '. Cập nhật giai đoạn hoặc dời ngày dự kiến chốt.';
            Notify::send((string) $u, 'target', $msg, url('kinh-doanh') . '#co-hoi-cham');
            $out[] = $u . ': ' . $msg;
        }
        return $out;
    }
}

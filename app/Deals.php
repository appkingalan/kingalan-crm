<?php
declare(strict_types=1);

/**
 * Cơ hội bán hàng cần chăm: đang mở mà đã quá ngày dự kiến chốt, hoặc 14 ngày chưa cập nhật.
 * Trang Kinh doanh hiện danh sách; sáng thứ Hai mỗi người phụ trách nhận 1 thông báo tổng hợp.
 */
final class Deals
{
    public const STALE_DAYS = 14;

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

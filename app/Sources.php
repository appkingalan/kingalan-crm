<?php
declare(strict_types=1);

/** Nguồn khách hàng: khách mới theo nguồn N ngày, bao nhiêu đã mua, doanh số mang về. */
final class Sources
{
    public const OPTIONS = ['TikTok', 'Shopee', 'Facebook / Fanpage', 'Zalo', 'Phiên live', 'Khách cũ giới thiệu', 'Đại lý / CTV giới thiệu', 'Website', 'Hội chợ / sự kiện', 'Sale tự tìm', 'Khác'];

    /** Nguồn theo kênh hộp thư CSKH. */
    public const FROM_INBOX = ['tiktok' => 'TikTok', 'shopee' => 'Shopee', 'facebook' => 'Facebook / Fanpage', 'zalo' => 'Zalo'];

    /** @return array{rows:list<array{source:string,new:int,buyers:int,rev:float,conv:int}>,total:int,blank:int} */
    public static function report(int $days = 90, ?string $owner = null): array
    {
        $since = date('Y-m-d', strtotime('-' . ($days - 1) . ' day'));
        $sql = "SELECT COALESCE(NULLIF(c.source, ''), '') src, COUNT(*) n,
                SUM(EXISTS(SELECT 1 FROM ka_orders o WHERE o.customer_id = c.id AND o.status <> 'Đã huỷ')) buyers,
                COALESCE(SUM((SELECT SUM(o.total) FROM ka_orders o WHERE o.customer_id = c.id AND o.status <> 'Đã huỷ')), 0) rev
            FROM ka_customers c WHERE c.created_at >= ?" . ($owner !== null ? ' AND c.owner = ?' : '') . ' GROUP BY src';
        $rows = [];
        $blank = 0;
        $total = 0;
        foreach (Records::query($sql, $owner !== null ? [$since, $owner] : [$since]) as $r) {
            $total += (int) $r['n'];
            if ($r['src'] === '') {
                $blank = (int) $r['n'];
            }
            $rows[] = ['source' => $r['src'] === '' ? 'Chưa ghi nguồn' : (string) $r['src'], 'new' => (int) $r['n'], 'buyers' => (int) $r['buyers'], 'rev' => (float) $r['rev'],
                'conv' => (int) round((int) $r['buyers'] * 100 / max(1, (int) $r['n']))];
        }
        usort($rows, static fn ($a, $b) => [$a['source'] === 'Chưa ghi nguồn', -$a['rev'], -$a['new']] <=> [$b['source'] === 'Chưa ghi nguồn', -$b['rev'], -$b['new']]);
        return ['rows' => $rows, 'total' => $total, 'blank' => $blank];
    }
}

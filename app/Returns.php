<?php
declare(strict_types=1);

/** Thống kê hàng trả: khách trả (phiếu TH-) so với đã giao (PX-), trả NCC (TN-) so với đã nhận (PN-). */
final class Returns
{
    /** @return list<array{id:int, sku:string, name:string, sold:float, back:float, value:float, pct:float}> */
    public static function byProduct(int $days = 90, ?int $now = null): array
    {
        $from = date('Y-m-d', strtotime('-' . $days . ' day', $now ?? time()));
        $rows = Records::query("SELECT p.id, p.sku, p.name,
                SUM(CASE WHEN m.code LIKE 'PX-%' THEN -m.qty ELSE 0 END) sold,
                SUM(CASE WHEN m.code LIKE 'TH-%' THEN m.qty ELSE 0 END) back,
                SUM(CASE WHEN m.code LIKE 'TH-%' THEN m.qty * COALESCE(m.unit_cost,0) ELSE 0 END) value
            FROM ka_stock_moves m JOIN ka_products p ON p.id = m.product_id
            WHERE m.move_date >= ? AND (m.code LIKE 'PX-%' OR m.code LIKE 'TH-%')
            GROUP BY p.id, p.sku, p.name HAVING back > 0", [$from]);
        return self::rate($rows);
    }

    /** @return list<array{id:int, name:string, sold:float, back:float, value:float, pct:float}> sold = đã nhận */
    public static function bySupplier(int $days = 90, ?int $now = null): array
    {
        $from = date('Y-m-d', strtotime('-' . $days . ' day', $now ?? time()));
        $rows = Records::query("SELECT s.id, '' sku, s.name,
                SUM(CASE WHEN m.code LIKE 'PN-%' THEN m.qty ELSE 0 END) sold,
                SUM(CASE WHEN m.code LIKE 'TN-%' THEN -m.qty ELSE 0 END) back,
                SUM(CASE WHEN m.code LIKE 'TN-%' THEN -m.qty * COALESCE(m.unit_cost,0) ELSE 0 END) value
            FROM ka_stock_moves m JOIN ka_suppliers s ON s.id = m.supplier_id
            WHERE m.move_date >= ? AND (m.code LIKE 'PN-%' OR m.code LIKE 'TN-%')
            GROUP BY s.id, s.name HAVING back > 0", [$from]);
        return self::rate($rows);
    }

    /** Một sản phẩm: [đã giao, khách trả, %] trong $days ngày. */
    public static function product(int $pid, int $days = 90): array
    {
        $from = date('Y-m-d', strtotime('-' . $days . ' day'));
        $r = Records::query("SELECT SUM(CASE WHEN code LIKE 'PX-%' THEN -qty ELSE 0 END) sold, SUM(CASE WHEN code LIKE 'TH-%' THEN qty ELSE 0 END) back
            FROM ka_stock_moves WHERE product_id = ? AND move_date >= ? AND (code LIKE 'PX-%' OR code LIKE 'TH-%')", [$pid, $from])[0] ?? [];
        $sold = (float) ($r['sold'] ?? 0);
        $back = (float) ($r['back'] ?? 0);
        return ['sold' => $sold, 'back' => $back, 'pct' => $sold > 0 ? round($back * 100 / $sold, 1) : null];
    }

    private static function rate(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $sold = (float) $r['sold'];
            $back = (float) $r['back'];
            $out[] = ['id' => (int) $r['id'], 'sku' => (string) $r['sku'], 'name' => (string) $r['name'], 'sold' => $sold, 'back' => $back, 'value' => (float) $r['value'],
                'pct' => $sold > 0 ? round($back * 100 / $sold, 1) : 100.0];
        }
        usort($out, static fn ($a, $b) => [$b['pct'], $b['value']] <=> [$a['pct'], $a['value']]);
        return $out;
    }
}

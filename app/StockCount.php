<?php
declare(strict_types=1);

/**
 * Kiểm kê kho: nhập số đếm thực tế từng SKU, CRM so với tồn hệ thống và tự tạo phiếu "Điều chỉnh" cho phần chênh lệch.
 * Tồn hệ thống = tổng phiếu kho (theo 1 kho, hoặc mọi kho khi không chọn kho).
 */
final class StockCount
{
    /** @return list<array{id:int,sku:string,name:string,unit:string,cost:float,system:float}> */
    public static function rows(?int $warehouse = null): array
    {
        $w = $warehouse ? ' AND m.warehouse_id = ' . (int) $warehouse : '';
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'sku' => (string) ($r['sku'] ?? ''), 'name' => (string) $r['name'], 'unit' => (string) ($r['unit'] ?? ''),
            'cost' => (float) ($r['cost'] ?? 0), 'system' => (float) $r['sys']],
            Records::query("SELECT p.id, p.sku, p.name, p.unit, p.cost, (SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = p.id$w) sys
                FROM ka_products p WHERE (p.status IS NULL OR p.status <> 'Ngừng') OR (SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = p.id$w) <> 0
                ORDER BY p.brand, p.name"));
    }

    /**
     * Ghi kết quả kiểm kê. $counts = product_id => số đếm (chuỗi; bỏ trống = không đếm).
     * @return array{lines:int,up:float,down:float,value:float,errors:list<string>}
     */
    public static function apply(array $counts, ?int $warehouse, string $note = ''): array
    {
        $byId = array_column(self::rows($warehouse), null, 'id');
        $ref = 'Kiểm kê ' . date('d/m/Y');
        $res = ['lines' => 0, 'up' => 0.0, 'down' => 0.0, 'value' => 0.0, 'errors' => []];
        foreach ($counts as $pid => $raw) {
            $raw = trim((string) $raw);
            $p = $byId[(int) $pid] ?? null;
            if ($raw === '' || !$p) {
                continue;
            }
            $real = Records::parse(['type' => 'number'], $raw);
            if ($real === null || (float) $real < 0) {
                $res['errors'][] = $p['name'] . ': số đếm không hợp lệ';
                continue;
            }
            $diff = round((float) $real - $p['system'], 3);
            if (abs($diff) < 0.0005) {
                continue;
            }
            [, $err] = Records::save('stock_moves', [
                'move_date' => date('Y-m-d'), 'kind' => 'Điều chỉnh', 'product_id' => (string) $p['id'], 'warehouse_id' => $warehouse ? (string) $warehouse : '',
                'qty' => (string) $diff, 'unit_cost' => $p['cost'] > 0 ? (string) round($p['cost']) : '', 'ref_doc' => $ref,
                'note' => 'Kiểm kê: hệ thống ' . self::n($p['system']) . ', đếm thực tế ' . self::n((float) $real) . ($note !== '' ? '. ' . $note : ''),
            ]);
            if ($err) {
                $res['errors'][] = $p['name'] . ': ' . $err;
                continue;
            }
            $res['lines']++;
            $diff > 0 ? $res['up'] += $diff : $res['down'] += -$diff;
            $res['value'] += $diff * $p['cost'];
        }
        return $res;
    }

    /** Các đợt kiểm kê gần đây (gom theo chứng từ + kho). */
    public static function history(int $limit = 8): array
    {
        return Records::query("SELECT m.ref_doc, m.warehouse_id, w.name wh, COUNT(*) n, SUM(m.qty) net, SUM(m.qty * COALESCE(m.unit_cost, 0)) val, MAX(m.created_by) who, MAX(m.created_at) at
            FROM ka_stock_moves m LEFT JOIN ka_warehouses w ON w.id = m.warehouse_id WHERE m.kind = 'Điều chỉnh' AND m.ref_doc LIKE 'Kiểm kê %'
            GROUP BY m.ref_doc, m.warehouse_id, w.name ORDER BY MAX(m.created_at) DESC LIMIT " . max(1, $limit));
    }

    public static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, ',', '.'), '0'), ',');
    }
}

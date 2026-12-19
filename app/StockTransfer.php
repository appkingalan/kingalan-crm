<?php
declare(strict_types=1);

/**
 * Chuyển kho: chuyển hàng từ kho A sang kho B = 1 phiếu Xuất ở kho A + 1 phiếu Nhập ở kho B cho từng SKU,
 * cùng chứng từ "CK-yymmdd-HHMMSS" để đối chiếu. Không cho chuyển quá tồn kho nguồn.
 */
final class StockTransfer
{
    /** Tồn theo SKU ở 1 kho (chỉ SKU còn hàng). @return list<array{id:int,sku:string,name:string,unit:string,cost:float,stock:float}> */
    public static function stock(int $wh): array
    {
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'sku' => (string) ($r['sku'] ?? ''), 'name' => (string) $r['name'], 'unit' => (string) ($r['unit'] ?? ''),
            'cost' => (float) ($r['cost'] ?? 0), 'stock' => (float) $r['st']],
            Records::query('SELECT p.id, p.sku, p.name, p.unit, p.cost, SUM(m.qty) st FROM ka_stock_moves m JOIN ka_products p ON p.id = m.product_id
                WHERE m.warehouse_id = ? GROUP BY p.id, p.sku, p.name, p.unit, p.cost HAVING st > 0 ORDER BY p.brand, p.name', [$wh]));
    }

    /** @return array{ref:string,lines:int,qty:float,errors:list<string>} */
    public static function apply(int $from, int $to, array $qtys, string $note = ''): array
    {
        $res = ['ref' => '', 'lines' => 0, 'qty' => 0.0, 'errors' => []];
        $whs = Records::options('warehouses');
        if (!isset($whs[$from], $whs[$to]) || $from === $to) {
            $res['errors'][] = 'Chọn kho chuyển đi và kho nhận khác nhau.';
            return $res;
        }
        $byId = array_column(self::stock($from), null, 'id');
        $ref = 'CK-' . date('ymd-His');
        $res['ref'] = $ref;
        $pdo = Records::pdo();
        foreach ($qtys as $pid => $raw) {
            $raw = trim((string) $raw);
            $p = $byId[(int) $pid] ?? null;
            if ($raw === '' || !$p) {
                continue;
            }
            $q = Records::parse(['type' => 'number'], $raw);
            if ($q === null || (float) $q <= 0) {
                $res['errors'][] = $p['name'] . ': số lượng không hợp lệ';
                continue;
            }
            if ((float) $q > $p['stock'] + 0.0005) {
                $res['errors'][] = $p['name'] . ': chỉ còn ' . StockCount::n($p['stock']) . ' ở ' . $whs[$from];
                continue;
            }
            $base = ['move_date' => date('Y-m-d'), 'product_id' => (string) $p['id'], 'qty' => (string) $q, 'unit_cost' => $p['cost'] > 0 ? (string) round($p['cost']) : '', 'ref_doc' => $ref];
            $pdo->beginTransaction();
            [, $e1] = Records::save('stock_moves', $base + ['kind' => 'Xuất', 'warehouse_id' => (string) $from, 'note' => 'Chuyển sang ' . $whs[$to] . ($note !== '' ? '. ' . $note : '')]);
            [, $e2] = $e1 ? [null, null] : Records::save('stock_moves', $base + ['kind' => 'Nhập', 'warehouse_id' => (string) $to, 'note' => 'Nhận từ ' . $whs[$from] . ($note !== '' ? '. ' . $note : '')]);
            if ($e1 || $e2) {
                $pdo->rollBack();
                $res['errors'][] = $p['name'] . ': ' . ($e1 ?: $e2);
                continue;
            }
            $pdo->commit();
            $res['lines']++;
            $res['qty'] += (float) $q;
        }
        if ($res['lines']) {
            Records::log('tao', 'stock_moves', 0, 'Chuyển kho ' . $ref . ': ' . $whs[$from] . ' → ' . $whs[$to] . ', ' . $res['lines'] . ' SKU, ' . StockCount::n($res['qty']) . ' sp');
        }
        return $res;
    }

    /** Các lần chuyển gần đây. */
    public static function history(int $limit = 8): array
    {
        return Records::query("SELECT m.ref_doc, SUM(m.qty > 0) n, SUM(CASE WHEN m.qty > 0 THEN m.qty ELSE 0 END) q, MAX(m.created_by) who, MAX(m.created_at) at,
                MAX(CASE WHEN m.qty < 0 THEN w.name END) src, MAX(CASE WHEN m.qty > 0 THEN w.name END) dst
            FROM ka_stock_moves m LEFT JOIN ka_warehouses w ON w.id = m.warehouse_id WHERE m.ref_doc LIKE 'CK-%'
            GROUP BY m.ref_doc ORDER BY MAX(m.created_at) DESC LIMIT " . max(1, $limit));
    }
}

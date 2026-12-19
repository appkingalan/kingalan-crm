<?php
declare(strict_types=1);

/**
 * Đơn chuyển "Đã giao" (sắp tự tạo phiếu xuất) mà kho xuất không đủ hàng => nhắc trước, gợi ý kho khác còn đủ.
 * Bấm Lưu lần nữa để vẫn xuất (tồn kho âm). Chỉ xét sản phẩm đã có phiếu kho (đang theo dõi tồn).
 */
final class WhCheck
{
    /** @return list<array{name:string,need:float,have:float,alt:?string}> */
    public static function short(array $data): array
    {
        $pdo = Records::pdo();
        $wh = (int) ($data['warehouse_id'] ?: ($pdo->query('SELECT MIN(id) FROM ka_warehouses')->fetchColumn() ?: 0));
        if ($wh <= 0) {
            return [];
        }
        $need = [];
        foreach (json_decode((string) ($data['items'] ?? ''), true) ?: [] as $i) {
            $p = (int) ($i['product_id'] ?? 0);
            if ($p > 0 && (float) ($i['qty'] ?? 0) > 0) {
                $need[$p] = ($need[$p] ?? 0) + (float) $i['qty'];
            }
        }
        if (!$need) {
            return [];
        }
        $by = [];
        foreach (Records::query('SELECT m.product_id, m.warehouse_id, w.name, SUM(m.qty) q FROM ka_stock_moves m LEFT JOIN ka_warehouses w ON w.id = m.warehouse_id
            WHERE m.product_id IN (' . implode(',', array_keys($need)) . ') GROUP BY m.product_id, m.warehouse_id, w.name') as $r) {
            $by[(int) $r['product_id']][(int) $r['warehouse_id']] = ['name' => (string) $r['name'], 'q' => (float) $r['q']];
        }
        $names = array_column(Records::query('SELECT id, name FROM ka_products WHERE id IN (' . implode(',', array_keys($need)) . ')'), 'name', 'id');
        $out = [];
        foreach ($need as $p => $q) {
            if (!isset($by[$p])) {
                continue; // chưa theo dõi tồn sản phẩm này
            }
            $have = $by[$p][$wh]['q'] ?? 0.0;
            if ($have + 1e-9 >= $q) {
                continue;
            }
            $alt = null;
            foreach ($by[$p] as $w => $x) {
                if ($w !== $wh && $x['q'] >= $q) {
                    $alt = $x['name'] . ' còn ' . StockCount::n($x['q']);
                    break;
                }
            }
            $out[] = ['name' => (string) ($names[$p] ?? ('#' . $p)), 'need' => $q, 'have' => $have, 'alt' => $alt];
        }
        return $out;
    }

    /** Gọi trong Hooks::before orders. Trả lời nhắc hoặc null. */
    public static function check(array $data, ?array $old): ?string
    {
        if (($data['status'] ?? '') !== 'Đã giao' || ($old && (int) ($old['stock_done'] ?? 0))) {
            return null;
        }
        $bad = self::short($data);
        if (!$bad) {
            return null;
        }
        $key = md5((string) $data['items'] . '|' . (string) ($data['warehouse_id'] ?? ''));
        if (($_SESSION['ka_wh_ok'] ?? '') === $key) {
            unset($_SESSION['ka_wh_ok']);
            Hooks::skip('kho xuất không đủ hàng');
            return null;
        }
        $_SESSION['ka_wh_ok'] = $key;
        $wn = (string) (Records::query('SELECT name FROM ka_warehouses WHERE id = ?', [(int) ($data['warehouse_id'] ?: Records::pdo()->query('SELECT MIN(id) FROM ka_warehouses')->fetchColumn())])[0]['name'] ?? 'kho xuất');
        return 'Kho "' . $wn . '" không đủ hàng để giao: ' . implode('; ', array_map(static fn ($b) => $b['name'] . ' cần ' . StockCount::n($b['need']) . ', còn ' . StockCount::n($b['have']) . ($b['alt'] ? ' (kho ' . $b['alt'] . ')' : ''), $bad))
            . '. Đổi "Xuất từ kho" hoặc chuyển kho trước; nếu vẫn xuất, bấm Lưu thêm lần nữa.';
    }
}

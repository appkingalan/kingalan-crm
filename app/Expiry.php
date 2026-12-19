<?php
declare(strict_types=1);

/**
 * Hạn sử dụng theo lô: phiếu Nhập có "Hạn sử dụng" (và "Số lô"). Tồn hiện tại của mỗi sản phẩm được coi là
 * các lô nhập GẦN NHẤT còn lại (xuất trước nhập trước - FIFO), nên lô cũ đã bán hết không bị báo nhầm.
 */
final class Expiry
{
    /**
     * Lô còn tồn có hạn trong $days ngày tới hoặc đã hết hạn. Hạn gần nhất lên đầu.
     * @return list<array{product_id:int,sku:string,name:string,lot:string,expiry:string,qty:float,days:int,value:?float,move_id:int}>
     */
    public static function lots(int $days = 90, ?int $now = null): array
    {
        $now ??= time();
        $t0 = strtotime(date('Y-m-d', $now));
        $limit = date('Y-m-d', strtotime('+' . $days . ' day', $t0));
        $prods = Records::query("SELECT p.id, p.sku, p.name, p.cost, (SELECT COALESCE(SUM(m.qty), 0) FROM ka_stock_moves m WHERE m.product_id = p.id) stock
            FROM ka_products p WHERE EXISTS (SELECT 1 FROM ka_stock_moves x WHERE x.product_id = p.id AND x.expiry IS NOT NULL AND x.expiry <= ? AND x.qty > 0)", [$limit]);
        $out = [];
        foreach ($prods as $p) {
            $left = (float) $p['stock'];
            if ($left <= 0) {
                continue;
            }
            foreach (Records::query("SELECT id, qty, lot, expiry FROM ka_stock_moves WHERE product_id = ? AND qty > 0 AND kind = 'Nhập' ORDER BY move_date DESC, id DESC", [(int) $p['id']]) as $m) {
                if ($left <= 0) {
                    break;
                }
                $take = min($left, (float) $m['qty']);
                $left -= $take;
                if ($m['expiry'] && $m['expiry'] <= $limit) {
                    $cost = $p['cost'] !== null && (float) $p['cost'] > 0 ? (float) $p['cost'] : null;
                    $out[] = ['product_id' => (int) $p['id'], 'sku' => (string) $p['sku'], 'name' => (string) $p['name'], 'lot' => (string) ($m['lot'] ?? ''),
                        'expiry' => (string) $m['expiry'], 'qty' => $take, 'days' => (int) round((strtotime((string) $m['expiry']) - $t0) / 86400),
                        'value' => $cost !== null ? $cost * $take : null, 'move_id' => (int) $m['id']];
                }
            }
        }
        usort($out, static fn ($a, $b) => [$a['expiry'], $a['sku']] <=> [$b['expiry'], $b['sku']]);
        return $out;
    }

    /** Việc nên làm theo số ngày còn lại. */
    public static function advice(int $days): array
    {
        return match (true) {
            $days < 0 => ['red', 'Đã hết hạn', 'Ngừng bán, tách khỏi kho bán, lập phiếu huỷ'],
            $days <= 30 => ['red', 'Còn ' . $days . ' ngày', 'Đẩy bán gấp: giỏ live, combo, quà tặng đơn lớn'],
            default => ['gold', 'Còn ' . $days . ' ngày', 'Ưu tiên xuất lô này trước'],
        };
    }
}

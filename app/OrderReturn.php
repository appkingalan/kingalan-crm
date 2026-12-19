<?php
declare(strict_types=1);

/**
 * Khách trả hàng cho đơn đã giao: giảm số lượng trên đơn (tổng tiền, công nợ, lãi tự đúng theo),
 * tạo phiếu nhập kho "TH-<mã đơn>" để hàng về lại kho, ghi lịch sử; đã thu thừa thì hoàn tiền bằng phiếu chi.
 */
final class OrderReturn
{
    /** Có trả hàng được không (đơn đã giao, đã xuất kho). */
    public static function allowed(array $o): bool
    {
        return ($o['status'] ?? '') === 'Đã giao' && (int) ($o['stock_done'] ?? 0) === 1;
    }

    /** Các lần trả hàng của đơn (phiếu nhập TH-). */
    public static function history(string $code): array
    {
        return Records::query("SELECT m.move_date, m.qty, m.unit_cost, m.note, p.name FROM ka_stock_moves m LEFT JOIN ka_products p ON p.id = m.product_id
            WHERE m.ref_doc = ? AND m.kind = 'Nhập' AND m.code LIKE 'TH-%' ORDER BY m.id", [$code]);
    }

    /**
     * @param array<int|string, mixed> $qty số lượng trả theo vị trí dòng
     * @return array{0: ?string, 1: float, 2: float} [lỗi, giá trị trả, tiền hoàn]
     */
    public static function apply(int $id, array $qty, string $reason, bool $refund = false, string $account = 'Ngân hàng'): array
    {
        $o = Records::find('orders', $id);
        if (!$o || !self::allowed($o)) {
            return ['Chỉ đơn "Đã giao" (đã xuất kho) mới ghi trả hàng được.', 0, 0];
        }
        $reason = trim(mb_substr($reason, 0, 200));
        if ($reason === '') {
            return ['Ghi lý do trả hàng (VD: hàng lỗi, cận date, khách đổi ý).', 0, 0];
        }
        $items = json_decode((string) $o['items'], true) ?: [];
        $back = [];
        $value = 0.0;
        foreach ($items as $k => &$i) {
            $q = (float) str_replace(',', '.', (string) ($qty[$k] ?? 0));
            if ($q <= 0) {
                continue;
            }
            if ($q > (float) $i['qty']) {
                return ['Số lượng trả của "' . ($i['name'] ?? '') . '" vượt số trên đơn (' . num((float) $i['qty']) . ').', 0, 0];
            }
            $i['qty'] = (float) $i['qty'] - $q;
            $back[] = ['product_id' => $i['product_id'], 'qty' => $q, 'price' => (float) $i['price'], 'name' => $i['name'] ?? ''];
            $value += $q * (float) $i['price'];
        }
        unset($i);
        if (!$back) {
            return ['Nhập số lượng khách trả cho ít nhất 1 sản phẩm.', 0, 0];
        }
        $left = array_values(array_filter($items, static fn ($i) => (float) $i['qty'] > 0));
        if (!$left) {
            return ['Khách trả toàn bộ đơn: hãy chuyển đơn sang "Đã huỷ" (hàng tự về kho).', 0, 0];
        }
        $sum = array_sum(array_map(static fn ($i) => $i['qty'] * $i['price'], $left));
        $total = (int) round($sum - (int) $o['discount'] + (int) $o['shipping']);
        $over = max(0, (int) $o['paid'] - $total);
        $refundAmt = $refund ? $over : 0;
        $me = Perm::me()['username'];
        $pdo = Records::pdo();
        $pdo->beginTransaction();
        try {
            $wh = $o['warehouse_id'] ?: ($pdo->query('SELECT MIN(id) FROM ka_warehouses')->fetchColumn() ?: null);
            $st = $pdo->prepare("INSERT INTO ka_stock_moves (code, move_date, kind, product_id, warehouse_id, qty, unit_cost, ref_doc, note, created_by) VALUES (?, CURDATE(), 'Nhập', ?, ?, ?, ?, ?, ?, ?)");
            foreach ($back as $b) {
                $st->execute(['TH-' . $o['code'], $b['product_id'], $wh, $b['qty'], $b['price'], $o['code'], 'Khách trả hàng: ' . $reason, $me]);
            }
            $pdo->prepare('UPDATE ka_orders SET items = ?, total = ?, returned = returned + ?, paid = paid - ? WHERE id = ?')
                ->execute([json_encode($left, JSON_UNESCAPED_UNICODE), $total, (int) round($value), $refundAmt, $id]);
            if ($refundAmt > 0) {
                $pdo->prepare("INSERT INTO ka_transactions (tx_date, kind, category, amount, account, partner, customer_id, status, note, created_by) VALUES (CURDATE(), 'Chi', 'Bán hàng', ?, ?, ?, ?, 'Đã ghi sổ', ?, ?)")
                    ->execute([$refundAmt, in_array($account, CashBook::ACCOUNTS, true) ? $account : 'Ngân hàng', Records::options('customers')[(int) $o['customer_id']] ?? null, $o['customer_id'], 'Hoàn tiền khách trả hàng đơn ' . $o['code'], $me]);
                $tid = (int) $pdo->lastInsertId();
                $pdo->prepare('UPDATE ka_transactions SET code = ? WHERE id = ?')->execute(['PC' . date('ym') . '-' . str_pad((string) $tid, 4, '0', STR_PAD_LEFT), $tid]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['Lỗi ghi trả hàng: ' . $e->getMessage(), 0, 0];
        }
        $what = implode(', ', array_map(static fn ($b) => num($b['qty']) . ' × ' . $b['name'], $back));
        Records::log('sua', 'orders', $id, 'Khách trả hàng đơn "' . $o['code'] . '": ' . $what . ' (' . vnd($value) . ', lý do: ' . $reason . ')' . ($refundAmt ? ', hoàn tiền ' . vnd($refundAmt) : ''));
        if ($o['owner'] && $o['owner'] !== $me) {
            Notify::send($o['owner'], 'cart', 'Đơn ' . $o['code'] . ' có khách trả hàng: ' . $what . ' (' . $reason . ')', url('ql', ['e' => 'orders', 'id' => $id]));
        }
        return [null, $value, (float) $refundAmt];
    }
}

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
        [$err, $left, $back, $value] = self::split(json_decode((string) $o['items'], true) ?: [], $qty, 'Khách trả toàn bộ đơn: hãy chuyển đơn sang "Đã huỷ" (hàng tự về kho).');
        if ($err) {
            return [$err, 0, 0];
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

    // ------------------------------------------------------------------ Trả hàng cho nhà cung cấp

    public static function poAllowed(array $po): bool
    {
        return ($po['status'] ?? '') === 'Đã nhận' && (int) ($po['stock_done'] ?? 0) === 1;
    }

    /** Các lần trả hàng NCC của đơn mua (phiếu xuất TN-). */
    public static function poHistory(string $code): array
    {
        return Records::query("SELECT m.move_date, -m.qty qty, m.unit_cost, m.note, p.name FROM ka_stock_moves m LEFT JOIN ka_products p ON p.id = m.product_id
            WHERE m.ref_doc = ? AND m.kind = 'Xuất' AND m.code LIKE 'TN-%' ORDER BY m.id", [$code]);
    }

    /**
     * Trả hàng lỗi / thừa cho NCC: giảm đơn mua (tổng tiền, phải trả NCC), xuất kho "TN-<mã đơn mua>";
     * đã trả NCC nhiều hơn đơn mới thì ghi phiếu thu NCC hoàn tiền (nếu chọn).
     * @return array{0: ?string, 1: float, 2: float} [lỗi, giá trị trả, tiền NCC hoàn]
     */
    public static function toSupplier(int $id, array $qty, string $reason, bool $refund = false, string $account = 'Ngân hàng'): array
    {
        $po = Records::find('purchase_orders', $id);
        if (!$po || !self::poAllowed($po)) {
            return ['Chỉ đơn mua "Đã nhận" (đã nhập kho) mới ghi trả hàng NCC được.', 0, 0];
        }
        $reason = trim(mb_substr($reason, 0, 200));
        if ($reason === '') {
            return ['Ghi lý do trả hàng (VD: hàng lỗi, sai quy cách).', 0, 0];
        }
        [$err, $left, $back, $value] = self::split(json_decode((string) $po['items'], true) ?: [], $qty, 'Trả toàn bộ: hãy chuyển đơn mua sang "Đã huỷ" (phiếu nhập tự gỡ).');
        if ($err) {
            return [$err, 0, 0];
        }
        foreach ($back as $b) { // không trả quá tồn kho hiện có
            $have = (float) Records::scalar('SELECT COALESCE(SUM(qty),0) FROM ka_stock_moves WHERE product_id = ?', [(int) $b['product_id']]);
            if ($b['qty'] > $have) {
                return ['Tồn kho "' . $b['name'] . '" chỉ còn ' . num($have) . ', không trả NCC ' . num($b['qty']) . ' được.', 0, 0];
            }
        }
        $total = (int) round(array_sum(array_map(static fn ($i) => $i['qty'] * $i['price'], $left)) + (int) $po['shipping']);
        $over = max(0, (int) $po['paid'] - $total);
        $refundAmt = $refund ? $over : 0;
        $me = Perm::me()['username'];
        $pdo = Records::pdo();
        $pdo->beginTransaction();
        try {
            $wh = $po['warehouse_id'] ?: ($pdo->query('SELECT MIN(id) FROM ka_warehouses')->fetchColumn() ?: null);
            $st = $pdo->prepare("INSERT INTO ka_stock_moves (code, move_date, kind, product_id, warehouse_id, qty, unit_cost, supplier_id, ref_doc, note, created_by) VALUES (?, CURDATE(), 'Xuất', ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($back as $b) {
                $st->execute(['TN-' . $po['code'], $b['product_id'], $wh, -$b['qty'], $b['price'], $po['supplier_id'], $po['code'], 'Trả hàng NCC: ' . $reason, $me]);
            }
            $pdo->prepare('UPDATE ka_purchase_orders SET items = ?, total = ?, returned = returned + ?, paid = paid - ? WHERE id = ?')
                ->execute([json_encode($left, JSON_UNESCAPED_UNICODE), $total, (int) round($value), $refundAmt, $id]);
            if ($refundAmt > 0) {
                $pdo->prepare("INSERT INTO ka_transactions (tx_date, kind, category, amount, account, partner, status, note, created_by) VALUES (CURDATE(), 'Thu', 'Nhập hàng / nguyên liệu', ?, ?, ?, 'Đã ghi sổ', ?, ?)")
                    ->execute([$refundAmt, in_array($account, CashBook::ACCOUNTS, true) ? $account : 'Ngân hàng', Records::options('suppliers')[(int) $po['supplier_id']] ?? null, 'NCC hoàn tiền trả hàng đơn mua ' . $po['code'], $me]);
                $tid = (int) $pdo->lastInsertId();
                $pdo->prepare('UPDATE ka_transactions SET code = ? WHERE id = ?')->execute(['PT' . date('ym') . '-' . str_pad((string) $tid, 4, '0', STR_PAD_LEFT), $tid]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['Lỗi ghi trả hàng NCC: ' . $e->getMessage(), 0, 0];
        }
        $what = implode(', ', array_map(static fn ($b) => num($b['qty']) . ' × ' . $b['name'], $back));
        Records::log('sua', 'purchase_orders', $id, 'Trả hàng NCC đơn mua "' . $po['code'] . '": ' . $what . ' (' . vnd($value) . ', lý do: ' . $reason . ')' . ($refundAmt ? ', NCC hoàn ' . vnd($refundAmt) : ''));
        return [null, $value, (float) $refundAmt];
    }

    /**
     * Tách dòng hàng theo số lượng trả.
     * @return array{0: ?string, 1: list<array>, 2: list<array>, 3: float} [lỗi, dòng còn lại, dòng trả, giá trị trả]
     */
    private static function split(array $items, array $qty, string $allMsg): array
    {
        $back = [];
        $value = 0.0;
        foreach ($items as $k => &$i) {
            $q = vn_number(is_scalar($qty[$k] ?? null) ? (string) $qty[$k] : '') ?? 0.0;
            if ($q <= 0) {
                continue;
            }
            if ($q > (float) $i['qty']) {
                return ['Số lượng trả của "' . ($i['name'] ?? '') . '" vượt số trên đơn (' . num((float) $i['qty']) . ').', [], [], 0];
            }
            $i['qty'] = (float) $i['qty'] - $q;
            $back[] = ['product_id' => $i['product_id'], 'qty' => $q, 'price' => (float) $i['price'], 'name' => $i['name'] ?? ''];
            $value += $q * (float) $i['price'];
        }
        unset($i);
        if (!$back) {
            return ['Nhập số lượng trả cho ít nhất 1 sản phẩm.', [], [], 0];
        }
        $left = array_values(array_filter($items, static fn ($i) => (float) $i['qty'] > 0));
        return $left ? [null, $left, $back, $value] : [$allMsg, [], [], 0];
    }
}

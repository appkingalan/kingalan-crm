<?php
declare(strict_types=1);

/**
 * Khuyến mãi cho đơn hàng sỉ / offline: giảm % (có trần), giảm tiền, tặng sản phẩm (dòng giá 0đ).
 * Khi lưu đơn có chọn "Khuyến mãi": kiểm điều kiện (đang chạy, trong ngày áp dụng theo ngày đặt, loại khách,
 * đơn tối thiểu, số đơn tối đa) rồi tự tính. Phần giảm cộng vào "Chiết khấu" (ghi riêng promo_amount để lần sửa sau
 * tính lại đúng, không cộng dồn); bỏ chọn khuyến mãi thì gỡ phần giảm và quà tặng đã thêm.
 */
final class Promotions
{
    /** Tiền hàng của các dòng (không tính dòng quà 0đ). */
    public static function subtotal(array $items): float
    {
        return (float) array_sum(array_map(static fn ($i) => (float) $i['qty'] * (float) $i['price'], $items));
    }

    /** Lý do không áp dụng được, hoặc null nếu hợp lệ. */
    public static function eligible(array $p, array $order, float $subtotal, ?int $orderId = null): ?string
    {
        $day = (string) ($order['order_date'] ?? date('Y-m-d'));
        if (($p['status'] ?? '') !== 'Đang chạy') {
            return 'Khuyến mãi "' . $p['name'] . '" đang tạm dừng.';
        }
        if ($day < (string) $p['start_date'] || ($p['end_date'] && $day > (string) $p['end_date'])) {
            return 'Khuyến mãi "' . $p['name'] . '" chỉ áp dụng từ ' . date('d/m/Y', strtotime((string) $p['start_date'])) . ($p['end_date'] ? ' đến ' . date('d/m/Y', strtotime((string) $p['end_date'])) : '') . ' (theo ngày đặt).';
        }
        if (!empty($p['customer_kind'])) {
            $kind = (string) (Records::query('SELECT kind FROM ka_customers WHERE id = ?', [(int) ($order['customer_id'] ?? 0)])[0]['kind'] ?? '');
            if ($kind !== $p['customer_kind']) {
                return 'Khuyến mãi "' . $p['name'] . '" chỉ dành cho ' . mb_strtolower((string) $p['customer_kind']) . ($kind !== '' ? ', khách này là ' . mb_strtolower($kind) : '') . '.';
            }
        }
        if ((float) $p['min_order'] > 0 && $subtotal < (float) $p['min_order']) {
            return 'Đơn cần tiền hàng từ ' . vnd((float) $p['min_order']) . ' để được "' . $p['name'] . '" (hiện ' . vnd($subtotal) . ', thiếu ' . vnd((float) $p['min_order'] - $subtotal) . ').';
        }
        if ((int) $p['max_uses'] > 0) {
            $used = (int) Records::scalar("SELECT COUNT(*) FROM ka_orders WHERE promo_id = ? AND status <> 'Đã huỷ' AND id <> ?", [(int) $p['id'], (int) $orderId]);
            if ($used >= (int) $p['max_uses']) {
                return 'Khuyến mãi "' . $p['name'] . '" đã dùng hết ' . num((int) $p['max_uses']) . ' đơn.';
            }
        }
        return null;
    }

    /** Số tiền giảm theo chương trình. */
    public static function amount(array $p, float $subtotal): float
    {
        return match ($p['kind']) {
            'Giảm % trên đơn' => (float) min((float) $p['max_off'] > 0 ? (float) $p['max_off'] : PHP_FLOAT_MAX, round($subtotal * min(100, max(0, (float) $p['value'])) / 100, -2)),
            'Giảm tiền trên đơn' => min($subtotal, max(0, (float) $p['value'])),
            default => 0.0,
        };
    }

    /** Áp dụng trong Hooks::before orders. Trả về lỗi (chặn lưu) hoặc null. */
    public static function apply(array &$data, ?array $old): ?string
    {
        $items = json_decode((string) ($data['items'] ?? ''), true) ?: [];
        $oldAmt = (float) ($old['promo_amount'] ?? 0);
        $oldPromo = (int) ($old['promo_id'] ?? 0);
        $pid = (int) ($data['promo_id'] ?? 0);
        // Gỡ quà của khuyến mãi cũ (dòng 0đ đánh dấu promo) + phần giảm cũ
        // (form sửa đơn gửi lại dòng quà dưới dạng dòng 0đ thường => cũng gỡ dòng 0đ của sản phẩm quà cũ / mới)
        $giftIds = [];
        foreach (array_unique(array_filter([$oldPromo, $pid])) as $x) {
            if ($g = (int) (Records::query('SELECT gift_product_id FROM ka_promotions WHERE id = ?', [$x])[0]['gift_product_id'] ?? 0)) {
                $giftIds[] = $g;
            }
        }
        $items = array_values(array_filter($items, static fn ($i) => empty($i['promo']) && !((float) $i['price'] == 0 && in_array((int) $i['product_id'], $giftIds, true))));
        $disc = max(0, (float) ($data['discount'] ?? 0) - ($oldPromo || $oldAmt ? $oldAmt : 0));
        $amt = 0.0;
        if ($pid) {
            $p = Records::find('promotions', $pid);
            if (!$p) {
                return 'Không tìm thấy chương trình khuyến mãi.';
            }
            // Đơn cũ giữ nguyên khuyến mãi đã áp (kể cả khi chương trình đã hết hạn) nếu không đổi chương trình
            $sub = self::subtotal($items);
            if (!($old && $oldPromo === $pid && ($old['status'] ?? '') !== 'Đã huỷ' && ($data['order_date'] ?? '') === ($old['order_date'] ?? '')) && ($why = self::eligible($p, $data, $sub, (int) ($old['id'] ?? 0)))) {
                return $why;
            }
            if ($p['kind'] === 'Tặng sản phẩm') {
                $gp = (int) $p['gift_product_id'];
                if ($gp) {
                    $items[] = ['product_id' => $gp, 'name' => (Records::options('products')[$gp] ?? '#' . $gp) . ' (quà tặng)', 'qty' => max(1, (float) ($p['gift_qty'] ?: 1)), 'price' => 0, 'promo' => 1];
                }
            } else {
                $amt = self::amount($p, $sub);
            }
        }
        $data['items'] = $items ? json_encode($items, JSON_UNESCAPED_UNICODE) : null;
        $data['discount'] = (string) (int) round($disc + $amt);
        $data['promo_amount'] = (string) (int) round($amt);
        return null;
    }

    /** Chương trình đang chạy hôm nay + hiệu quả. @return list<array> */
    public static function running(?string $day = null): array
    {
        $day ??= date('Y-m-d');
        return Records::query("SELECT p.id, p.code, p.name, p.kind, p.value, p.end_date, p.max_uses,
                (SELECT COUNT(*) FROM ka_orders o WHERE o.promo_id = p.id AND o.status <> 'Đã huỷ') used,
                (SELECT COALESCE(SUM(o.total), 0) FROM ka_orders o WHERE o.promo_id = p.id AND o.status <> 'Đã huỷ') rev,
                (SELECT COALESCE(SUM(o.promo_amount), 0) FROM ka_orders o WHERE o.promo_id = p.id AND o.status <> 'Đã huỷ') off
            FROM ka_promotions p WHERE p.status = 'Đang chạy' AND p.start_date <= ? AND (p.end_date IS NULL OR p.end_date >= ?) ORDER BY p.end_date", [$day, $day]);
    }
}

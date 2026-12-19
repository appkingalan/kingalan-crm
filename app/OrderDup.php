<?php
declare(strict_types=1);

/** Chống nhập trùng đơn: đơn mới cùng khách, cùng ngày đặt, cùng tổng tiền với 1 đơn (không huỷ) tạo trong 24 giờ => nhắc trước, Lưu lần nữa để vẫn tạo. */
final class OrderDup
{
    public static function find(array $data): ?array
    {
        $cid = (int) ($data['customer_id'] ?? 0);
        if ($cid <= 0 || empty($data['order_date'])) {
            return null;
        }
        return Records::query("SELECT id, code, total, created_at, created_by FROM ka_orders WHERE customer_id = ? AND order_date = ? AND status <> 'Đã huỷ'
            AND ABS(total - ?) < 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) ORDER BY id DESC LIMIT 1", [$cid, (string) $data['order_date'], (float) ($data['total'] ?? 0)])[0] ?? null;
    }

    public static function check(array $data, ?array $old): ?string
    {
        if ($old || ($_SESSION['ka_dup_order_ok'] ?? null) === true) {
            return null;
        }
        $d = self::find($data);
        if (!$d) {
            return null;
        }
        $key = $d['id'] . '|' . (int) ($data['customer_id'] ?? 0) . '|' . (float) ($data['total'] ?? 0);
        if (($_SESSION['ka_dup_order_ok'] ?? '') === $key) {
            unset($_SESSION['ka_dup_order_ok']);
            return null;
        }
        $_SESSION['ka_dup_order_ok'] = $key;
        $by = Users::names()[$d['created_by']] ?? ($d['created_by'] ?: '');
        return 'Khách này đã có đơn ' . $d['code'] . ' cùng ngày, cùng tổng ' . vnd((float) $d['total']) . ' (tạo lúc ' . date('H:i d/m', strtotime((string) $d['created_at'])) . ($by !== '' ? ' bởi ' . $by : '') . '). Có thể đang nhập trùng. Nếu đúng là đơn mới, bấm Lưu thêm lần nữa.';
    }
}

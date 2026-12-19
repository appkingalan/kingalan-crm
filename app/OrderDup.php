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
            unset($_SESSION['ka_dup_order_ok']); Hooks::skip('nghi trùng đơn vừa tạo');
            return null;
        }
        $_SESSION['ka_dup_order_ok'] = $key;
        $by = Users::names()[$d['created_by']] ?? ($d['created_by'] ?: '');
        return 'Khách này đã có đơn ' . $d['code'] . ' cùng ngày, cùng tổng ' . vnd((float) $d['total']) . ' (tạo lúc ' . date('H:i d/m', strtotime((string) $d['created_at'])) . ($by !== '' ? ' bởi ' . $by : '') . '). Có thể đang nhập trùng. Nếu đúng là đơn mới, bấm Lưu thêm lần nữa.';
    }

    /** Phiếu thu / chi nhập tay ở biểu mẫu: cùng loại, ngày, số tiền, đối tượng (hoặc khoản mục khi trống) với phiếu (không huỷ) tạo trong 24h. */
    public static function findTx(array $data): ?array
    {
        if (empty($data['tx_date']) || (float) ($data['amount'] ?? 0) <= 0 || empty($data['kind'])) {
            return null;
        }
        $partner = trim((string) ($data['partner'] ?? ''));
        return Records::query("SELECT id, code, amount, created_at, created_by FROM ka_transactions WHERE kind = ? AND tx_date = ? AND ABS(amount - ?) < 1
            AND (status IS NULL OR status <> 'Đã huỷ') AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) AND " . ($partner !== '' ? 'partner = ?' : "(partner IS NULL OR partner = '') AND category <=> ?") . ' ORDER BY id DESC LIMIT 1',
            [(string) $data['kind'], (string) $data['tx_date'], (float) $data['amount'], $partner !== '' ? $partner : ($data['category'] ?? null)])[0] ?? null;
    }

    public static function checkTx(array $data, ?array $old): ?string
    {
        if ($old || ($_POST['e'] ?? '') !== 'transactions' || ($_SESSION['ka_dup_tx_ok'] ?? null) === true) {
            return null; // chỉ phiếu nhập tay ở biểu mẫu; phiếu tự động (lương, lặp hằng tháng, thu tiền đơn) không chặn
        }
        $d = self::findTx($data);
        if (!$d) {
            return null;
        }
        $key = $d['id'] . '|' . (float) $data['amount'];
        if (($_SESSION['ka_dup_tx_ok'] ?? '') === $key) {
            unset($_SESSION['ka_dup_tx_ok']); Hooks::skip('nghi trùng phiếu thu chi');
            return null;
        }
        $_SESSION['ka_dup_tx_ok'] = $key;
        $by = Users::names()[$d['created_by']] ?? ($d['created_by'] ?: '');
        return 'Đã có phiếu ' . ($d['code'] ?: '#' . $d['id']) . ' cùng loại, cùng ngày, cùng số tiền ' . vnd((float) $d['amount']) . ' (ghi lúc ' . date('H:i d/m', strtotime((string) $d['created_at'])) . ($by !== '' ? ' bởi ' . $by : '') . '). Có thể đang ghi trùng. Nếu đúng là phiếu mới, bấm Lưu thêm lần nữa.';
    }

    /** Đơn mua NCC mới cùng NCC, ngày đặt, tổng tiền với đơn (không huỷ) lên trong 24h => nhắc 1 lần. */
    public static function checkPo(array $data, ?array $old): ?string
    {
        if ($old || empty($data['supplier_id']) || empty($data['order_date']) || ($_SESSION['ka_dup_po_ok'] ?? null) === true) {
            return null;
        }
        $d = Records::query("SELECT id, code, total, created_at, created_by FROM ka_purchase_orders WHERE supplier_id = ? AND order_date = ? AND status <> 'Đã huỷ'
            AND ABS(total - ?) < 1 AND created_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) ORDER BY id DESC LIMIT 1", [(int) $data['supplier_id'], (string) $data['order_date'], (float) ($data['total'] ?? 0)])[0] ?? null;
        if (!$d) {
            return null;
        }
        $key = $d['id'] . '|' . (float) ($data['total'] ?? 0);
        if (($_SESSION['ka_dup_po_ok'] ?? '') === $key) {
            unset($_SESSION['ka_dup_po_ok']); Hooks::skip('nghi trùng đơn mua');
            return null;
        }
        $_SESSION['ka_dup_po_ok'] = $key;
        $by = Users::names()[$d['created_by']] ?? ($d['created_by'] ?: '');
        return 'Nhà cung cấp này đã có đơn mua ' . $d['code'] . ' cùng ngày, cùng tổng ' . vnd((float) $d['total']) . ' (lên lúc ' . date('H:i d/m', strtotime((string) $d['created_at'])) . ($by !== '' ? ' bởi ' . $by : '') . '). Có thể đang lên trùng. Nếu đúng là đơn mới, bấm Lưu thêm lần nữa.';
    }
}

<?php
declare(strict_types=1);

/**
 * Hoá đơn VAT của đơn hàng tay: khách có MST => đơn mới tự "Cần xuất"; nhập số hoá đơn => "Đã xuất".
 * Danh sách đơn chờ xuất trên Tài chính (#hoa-don) + Việc cần xử lý hôm nay; nút chép thông tin gửi kế toán.
 */
final class Invoices
{
    /** Gọi trong Hooks::before orders. */
    public static function before(array &$data, ?array $old): void
    {
        $no = trim((string) ($data['invoice_no'] ?? ''));
        $data['invoice_no'] = $no !== '' ? $no : null;
        if ($no !== '') {
            $data['vat_invoice'] = 'Đã xuất';
            if (empty($data['invoice_date'])) {
                $data['invoice_date'] = date('Y-m-d');
            }
            return;
        }
        if (!$old && ($data['vat_invoice'] ?? 'Không cần') === 'Không cần' && !empty($data['customer_id'])
            && trim((string) (Records::query('SELECT tax_code FROM ka_customers WHERE id = ?', [(int) $data['customer_id']])[0]['tax_code'] ?? '')) !== '') {
            $data['vat_invoice'] = 'Cần xuất';
        }
    }

    /** Đơn chờ xuất hoá đơn (không tính đơn huỷ), cũ nhất trước. @return list<array> */
    public static function pending(int $limit = 50): array
    {
        $rows = Records::query("SELECT o.id, o.code, o.order_date, o.total, o.status, o.owner, c.id cid, c.name, c.tax_code, c.invoice_name
            FROM ka_orders o LEFT JOIN ka_customers c ON c.id = o.customer_id
            WHERE o.vat_invoice = 'Cần xuất' AND o.status <> 'Đã huỷ' ORDER BY o.order_date, o.id LIMIT " . max(1, $limit));
        foreach ($rows as &$r) {
            $r['days'] = (int) floor((strtotime(date('Y-m-d')) - strtotime((string) $r['order_date'])) / 86400);
        }
        return $rows;
    }

    public static function count(): int
    {
        return (int) Records::scalar("SELECT COUNT(*) FROM ka_orders WHERE vat_invoice = 'Cần xuất' AND status <> 'Đã huỷ'");
    }

    /** Thông tin xuất hoá đơn để chép gửi kế toán / nhập phần mềm hoá đơn điện tử. */
    public static function text(array $o): string
    {
        $c = !empty($o['customer_id']) ? (Records::find('customers', (int) $o['customer_id']) ?? []) : [];
        $name = trim((string) ($c['invoice_name'] ?? '')) ?: (string) ($c['name'] ?? '');
        $L = ['Xuất hoá đơn VAT cho đơn ' . $o['code'] . ' ngày ' . date('d/m/Y', strtotime((string) $o['order_date'])), 'Đơn vị mua: ' . $name];
        foreach (['tax_code' => 'Mã số thuế', 'address' => 'Địa chỉ', 'invoice_email' => 'Email nhận hoá đơn'] as $k => $lb) {
            $v = trim((string) ($c[$k] ?? ''));
            if ($k === 'invoice_email' && $v === '') {
                $v = trim((string) ($c['email'] ?? ''));
            }
            $L[] = $lb . ': ' . ($v !== '' ? $v : '(chưa có)');
        }
        $L[] = 'Hàng hoá:';
        foreach (json_decode((string) ($o['items'] ?? ''), true) ?: [] as $i) {
            $q = (float) ($i['qty'] ?? 0);
            $p = (float) ($i['price'] ?? 0);
            $L[] = '- ' . trim((string) ($i['name'] ?? '')) . ' × ' . num($q, fmod($q, 1) ? 2 : 0) . ' × ' . vnd($p) . ' = ' . vnd($q * $p);
        }
        if ((float) ($o['discount'] ?? 0) > 0) {
            $L[] = 'Chiết khấu: -' . vnd((float) $o['discount']);
        }
        if ((float) ($o['shipping'] ?? 0) > 0) {
            $L[] = 'Phí vận chuyển: ' . vnd((float) $o['shipping']);
        }
        $L[] = 'Tổng tiền đơn: ' . vnd((float) ($o['total'] ?? 0));
        return implode("\n", $L);
    }
}

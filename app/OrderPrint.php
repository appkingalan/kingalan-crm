<?php
declare(strict_types=1);

/**
 * In đơn hàng (?p=in-don&id=&mau=hoa-don|giao-hang): hoá đơn bán hàng / phiếu giao hàng khổ A5, đọc số liệu thật của đơn.
 * Thông tin công ty ở đầu phiếu lưu trong ka_settings company_info (quản trị sửa ngay trên trang in).
 */
final class OrderPrint
{
    public const FIELDS = ['name' => 'Tên công ty', 'address' => 'Địa chỉ', 'phone' => 'Điện thoại', 'tax' => 'Mã số thuế', 'bank' => 'Tài khoản ngân hàng'];

    /** @return array<string,string> */
    public static function company(): array
    {
        $c = json_decode((string) Settings::get('company_info'), true);
        $c = is_array($c) ? $c : [];
        $out = [];
        foreach (array_keys(self::FIELDS) as $k) {
            $out[$k] = trim((string) ($c[$k] ?? ''));
        }
        if ($out['name'] === '') {
            $out['name'] = 'KING ALAN GROUP';
        }
        return $out;
    }

    public static function saveCompany(array $in): void
    {
        $c = [];
        foreach (array_keys(self::FIELDS) as $k) {
            $c[$k] = mb_substr(trim((string) ($in[$k] ?? '')), 0, 200);
        }
        Settings::set('company_info', json_encode($c, JSON_UNESCAPED_UNICODE));
    }

    /** Đọc số tiền bằng chữ tiếng Việt: 1.250.000 => "Một triệu hai trăm năm mươi nghìn đồng". */
    public static function words(float|int $n): string
    {
        $n = (int) round(abs((float) $n));
        if ($n === 0) {
            return 'Không đồng';
        }
        $units = ['', ' nghìn', ' triệu', ' tỷ', ' nghìn tỷ', ' triệu tỷ'];
        $groups = [];
        while ($n > 0) {
            $groups[] = $n % 1000;
            $n = intdiv($n, 1000);
        }
        $parts = [];
        $top = count($groups) - 1;
        for ($i = $top; $i >= 0; $i--) {
            $g = $groups[$i];
            if ($g === 0) {
                continue;
            }
            $parts[] = self::three($g, $i < $top) . $units[$i];
        }
        $s = implode(' ', $parts) . ' đồng';
        return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    /** Đọc 1 nhóm 3 chữ số; $full = có nhóm lớn hơn đứng trước (đọc đủ "không trăm", "lẻ"). */
    private static function three(int $g, bool $full): string
    {
        $d = ['không', 'một', 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín'];
        $h = intdiv($g, 100);
        $t = intdiv($g % 100, 10);
        $u = $g % 10;
        $w = [];
        if ($h > 0 || $full) {
            $w[] = $d[$h] . ' trăm';
        }
        if ($t > 1) {
            $w[] = $d[$t] . ' mươi';
        } elseif ($t === 1) {
            $w[] = 'mười';
        } elseif ($u > 0 && ($h > 0 || $full)) {
            $w[] = 'lẻ';
        }
        if ($u > 0) {
            $w[] = match (true) {
                $u === 1 && $t > 1 => 'mốt',
                $u === 4 && $t > 1 => 'tư',
                $u === 5 && $t > 0 => 'lăm',
                default => $d[$u],
            };
        }
        return implode(' ', $w);
    }

    /**
     * Dòng sản phẩm để tạo lại đơn: giữ sản phẩm + số lượng, giá lấy theo giá sỉ (không có thì giá lẻ) hiện tại như form đơn (bỏ sản phẩm đã Ngừng).
     * @return list<array{product_id:int,name:string,qty:float,price:float}>
     */
    /**
     * Giá lần gần nhất theo sản phẩm: $kind 'kh' = đơn bán cho khách $id, 'ncc' = đơn mua của NCC $id (trừ đơn huỷ, 50 đơn gần nhất).
     * @return array<int, array{price:float,code:string,date:string}>
     */
    public static function lastPrices(string $kind, int $id): array
    {
        $rows = $kind === 'ncc'
            ? Records::query("SELECT code, order_date, items FROM ka_purchase_orders WHERE supplier_id = ? AND status <> 'Đã huỷ' ORDER BY order_date DESC, id DESC LIMIT 50", [$id])
            : Records::query("SELECT code, order_date, items FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ' ORDER BY order_date DESC, id DESC LIMIT 50", [$id]);
        $out = [];
        foreach ($rows as $r) {
            foreach (json_decode((string) $r['items'], true) ?: [] as $i) {
                $pid = (int) ($i['product_id'] ?? 0);
                if ($pid > 0 && !isset($out[$pid]) && (float) ($i['price'] ?? 0) > 0) {
                    $out[$pid] = ['price' => (float) $i['price'], 'code' => (string) $r['code'], 'date' => date('d/m/Y', strtotime((string) $r['order_date']))];
                }
            }
        }
        return $out;
    }

    /**
     * Giá nhập gần nhất của từng NCC (đơn mua 365 ngày, bỏ huỷ).
     * @return array<int, array<int, array{sid:int,name:string,price:float,date:string,code:string,n:int,min:float}>> product_id => supplier_id => ...
     */
    public static function supplierPrices(?int $pid = null): array
    {
        $rows = Records::query("SELECT po.code, po.order_date, po.items, po.supplier_id, s.name FROM ka_purchase_orders po JOIN ka_suppliers s ON s.id = po.supplier_id
            WHERE po.status <> 'Đã huỷ' AND po.order_date >= ? ORDER BY po.order_date DESC, po.id DESC", [date('Y-m-d', strtotime('-365 day'))]);
        $out = [];
        foreach ($rows as $r) {
            $sid = (int) $r['supplier_id'];
            foreach (json_decode((string) $r['items'], true) ?: [] as $i) {
                $p = (int) ($i['product_id'] ?? 0);
                $pr = (float) ($i['price'] ?? 0);
                if ($p <= 0 || $pr <= 0 || ($pid !== null && $p !== $pid)) {
                    continue;
                }
                if (!isset($out[$p][$sid])) {
                    $out[$p][$sid] = ['sid' => $sid, 'name' => (string) $r['name'], 'price' => $pr, 'date' => date('d/m/Y', strtotime((string) $r['order_date'])), 'code' => (string) $r['code'], 'n' => 0, 'min' => $pr];
                }
                $out[$p][$sid]['n']++;
                $out[$p][$sid]['min'] = min($out[$p][$sid]['min'], $pr);
            }
        }
        foreach ($out as &$list) {
            uasort($list, static fn ($a, $b) => $a['price'] <=> $b['price']);
        }
        return $out;
    }

    /** Với 1 NCC đang chọn: sản phẩm mà NCC khác có giá nhập gần nhất rẻ hơn. @return array<int, array{price:float,name:string,date:string}> */
    public static function cheaperElsewhere(int $sid): array
    {
        $out = [];
        foreach (self::supplierPrices() as $p => $list) {
            $mine = $list[$sid]['price'] ?? null;
            foreach ($list as $osid => $x) {
                if ($osid !== $sid && ($mine === null || $x['price'] < $mine)) {
                    $out[$p] = ['price' => $x['price'], 'name' => $x['name'], 'date' => $x['date']];
                }
                break; // danh sách đã xếp rẻ nhất trước
            }
        }
        return $out;
    }

    public static function reorderItems(string $json): array
    {
        $items = json_decode($json, true) ?: [];
        $ids = array_values(array_filter(array_map(static fn ($i) => (int) ($i['product_id'] ?? 0), $items)));
        $cur = $ids ? array_column(Records::query('SELECT id, name, price, wholesale_price, status FROM ka_products WHERE id IN (' . implode(',', $ids) . ')'), null, 'id') : [];
        $out = [];
        foreach ($items as $i) {
            $pid = (int) ($i['product_id'] ?? 0);
            $p = $cur[$pid] ?? null;
            if (!$p || ($p['status'] ?? '') === 'Ngừng' || (float) ($i['qty'] ?? 0) <= 0) {
                continue;
            }
            $out[] = ['product_id' => $pid, 'name' => (string) $p['name'], 'qty' => (float) $i['qty'], 'price' => (float) ($p['wholesale_price'] ?: $p['price']) > 0 ? (float) ($p['wholesale_price'] ?: $p['price']) : (float) ($i['price'] ?? 0)];
        }
        return $out;
    }

    /** Tin nhắn xác nhận đơn gửi khách (Zalo / Messenger): sản phẩm, tiền, đã thu, còn lại, vận đơn, tài khoản. */
    public static function messageText(array $o, string $customer = ''): string
    {
        $co = self::company();
        $hi = 'Chào ' . ($customer !== '' ? 'anh/chị ' . $customer : 'anh/chị') . ',';
        $L = [$hi, $co['name'] . ' xác nhận đơn ' . $o['code'] . ' ngày ' . date('d/m/Y', strtotime((string) $o['order_date'])) . ':'];
        foreach (json_decode((string) ($o['items'] ?? ''), true) ?: [] as $i) {
            $q = (float) ($i['qty'] ?? 0);
            $p = (float) ($i['price'] ?? 0);
            $L[] = '- ' . trim((string) ($i['name'] ?? '')) . ' × ' . num($q, fmod($q, 1) ? 2 : 0) . ($p > 0 ? ' = ' . vnd($q * $p) : ' (quà tặng)');
        }
        if ((float) ($o['discount'] ?? 0) > 0) {
            $L[] = 'Chiết khấu / khuyến mãi: -' . vnd((float) $o['discount']);
        }
        if ((float) ($o['shipping'] ?? 0) > 0) {
            $L[] = 'Phí vận chuyển: ' . vnd((float) $o['shipping']);
        }
        $total = (float) ($o['total'] ?? 0);
        $paid = (float) ($o['paid'] ?? 0);
        $L[] = 'Tổng cộng: ' . vnd($total);
        if ($paid > 0) {
            $L[] = 'Đã thanh toán: ' . vnd($paid);
        }
        if ($o['status'] !== 'Đã huỷ' && $total - $paid > 0.5) {
            $L[] = 'Còn lại: ' . vnd($total - $paid);
            if ($co['bank'] !== '') {
                $L[] = 'Chuyển khoản: ' . $co['bank'] . ' (nội dung: ' . $o['code'] . ')';
            }
        }
        if (!empty($o['delivery_date']) && !in_array($o['status'] ?? '', ['Đã giao', 'Đã huỷ'], true)) {
            $L[] = 'Hẹn giao: ' . date('d/m/Y', strtotime((string) $o['delivery_date']));
        }
        if (trim((string) ($o['tracking_no'] ?? '')) !== '') {
            $L[] = 'Vận chuyển: ' . trim(($o['carrier'] ?? '') . ' mã ' . $o['tracking_no']);
        }
        $L[] = 'Trạng thái: ' . $o['status'] . '. Cảm ơn anh/chị đã tin dùng sản phẩm!';
        return implode("\n", $L);
    }

    /** Tin gửi NCC: đặt hàng (sản phẩm, số lượng, giá, ngày hẹn giao, kho nhận). */
    public static function poText(array $o, string $supplier = '', string $contact = '', string $warehouse = ''): string
    {
        $co = self::company();
        $L = ['Chào ' . ($contact !== '' ? 'anh/chị ' . $contact : ($supplier !== '' ? $supplier : 'anh/chị')) . ',',
            $co['name'] . ' gửi đơn đặt hàng ' . $o['code'] . ' ngày ' . date('d/m/Y', strtotime((string) $o['order_date'])) . ':'];
        foreach (json_decode((string) ($o['items'] ?? ''), true) ?: [] as $i) {
            $q = (float) ($i['qty'] ?? 0);
            if ($q <= 0) {
                continue;
            }
            $p = (float) ($i['price'] ?? 0);
            $L[] = '- ' . trim((string) ($i['name'] ?? '')) . ': ' . num($q, fmod($q, 1) ? 2 : 0) . ($p > 0 ? ' × ' . vnd($p) . ' = ' . vnd($q * $p) : '');
        }
        if ((float) ($o['total'] ?? 0) > 0) {
            $L[] = 'Tổng: ' . vnd((float) $o['total']);
        }
        if (!empty($o['expected_date'])) {
            $L[] = 'Mong giao trước ngày ' . date('d/m/Y', strtotime((string) $o['expected_date'])) . ($warehouse !== '' ? ' về ' . $warehouse : '') . '.';
        } elseif ($warehouse !== '') {
            $L[] = 'Giao về ' . $warehouse . '.';
        }
        $L[] = 'Anh/chị xác nhận giúp đơn và ngày giao. Cảm ơn anh/chị!';
        return implode("\n", $L);
    }
}

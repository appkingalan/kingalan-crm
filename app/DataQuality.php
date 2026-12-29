<?php
declare(strict_types=1);

/** Dữ liệu còn thiếu: đếm hồ sơ thiếu thông tin quan trọng, lọc danh sách theo ?thieu=<cột>. */
final class DataQuality
{
    /** Số điện thoại không thành 9–11 chữ số (84xxxxxxxxx 12 số = +84 vẫn đúng): nút Gọi / Zalo không chạy. */
    /** Người phụ trách là tài khoản đã khoá (nghỉ việc) => việc / khách bị bỏ rơi. */
    private const LOCKED = " IN (SELECT username FROM users WHERE active = 0)";

    private const BAD_PHONE = "t.phone IS NOT NULL AND t.phone <> '' AND NOT (CHAR_LENGTH(REGEXP_REPLACE(t.phone, '[^0-9]', '')) BETWEEN 9 AND 11 OR (REGEXP_REPLACE(t.phone, '[^0-9]', '') LIKE '84%' AND CHAR_LENGTH(REGEXP_REPLACE(t.phone, '[^0-9]', '')) = 12))";

    /** Dòng hàng có số lượng lẻ trong JSON items: "qty":1.5 (2.0 vẫn là số chẵn). */
    private const ODD_QTY = "t.items REGEXP '\"qty\": ?-?[0-9]+[.][0-9]*[1-9]'";

    /** entity => cột (hoặc mã kiểm tra) => [nhãn, điều kiện thêm, điều kiện lỗi riêng (tuỳ chọn, mặc định = ô trống)] */
    public const CHECKS = [
        'customers' => [
            'phone' => ['Khách hàng chưa có số điện thoại', "(t.status IS NULL OR t.status <> 'Ngừng')"],
            'owner' => ['Khách hàng chưa có người phụ trách', "(t.status IS NULL OR t.status <> 'Ngừng')"],
            'province' => ['Khách hàng chưa ghi tỉnh / thành', "(t.status IS NULL OR t.status <> 'Ngừng')"],
            'source' => ['Khách hàng chưa ghi nguồn', "(t.status IS NULL OR t.status <> 'Ngừng')"],
            'pay_days' => ['Khách đang nợ nhưng chưa ghi hạn thanh toán (đang tính là phải trả ngay)', "EXISTS (SELECT 1 FROM ka_orders o WHERE o.customer_id = t.id AND o.status <> 'Đã huỷ' AND o.total > COALESCE(o.paid, 0))", 't.pay_days IS NULL'],
            'sdt_sai' => ['Khách hàng có số điện thoại sai (thiếu / thừa số)', "(t.status IS NULL OR t.status <> 'Ngừng')", self::BAD_PHONE],
            'tk_khoa' => ['Khách hàng do người đã khoá tài khoản phụ trách (không ai chăm)', "(t.status IS NULL OR t.status <> 'Ngừng')", 't.owner' . self::LOCKED],
            'mst_sai' => ['Khách hàng có mã số thuế sai dạng (hoá đơn VAT bị trả lại)', "(t.status IS NULL OR t.status <> 'Ngừng')", "t.tax_code IS NOT NULL AND TRIM(t.tax_code) <> '' AND REGEXP_REPLACE(t.tax_code, '[ .]', '') NOT REGEXP '^[0-9]{10}(-[0-9]{3})?$|^[0-9]{12}$'"],
        ],
        'products' => [
            'price' => ['Sản phẩm đang bán chưa có giá bán', "t.status = 'Đang bán'"],
            'cost' => ['Sản phẩm đang bán chưa có giá vốn', "t.status = 'Đang bán'"],
            'image' => ['Sản phẩm đang bán chưa có ảnh', "t.status = 'Đang bán'"],
            'gia_lo' => ['Sản phẩm đang bán có giá bán lẻ thấp hơn giá vốn (mỗi đơn đều lỗ, kiểm tra lại giá)', "t.status = 'Đang bán'", 't.price > 0 AND t.cost > t.price'],
            'si_cao' => ['Sản phẩm có giá sỉ / đại lý cao hơn giá bán lẻ (thường do nhập nhầm)', "t.status = 'Đang bán'", 't.price > 0 AND t.wholesale_price > t.price'],
            'ton_am' => ['Sản phẩm đang tồn âm (xuất nhiều hơn nhập: thiếu phiếu nhập hoặc nhập sai, nên kiểm kê lại)', '1 = 1', '(SELECT COALESCE(SUM(m.qty), 0) FROM ka_stock_moves m WHERE m.product_id = t.id) < 0'],
            'min_le' => ['Sản phẩm có tồn tối thiểu lẻ, vd 1,5 (có thể 1.500 bị đọc nhầm khi lưu lại: kiểm tra lại)', '1 = 1', 't.min_stock <> ROUND(t.min_stock)'],
            'category' => ['Sản phẩm đang bán chưa có danh mục (báo cáo theo danh mục bị thiếu)', "t.status = 'Đang bán'"],
            'sku_trung' => ['Sản phẩm có mã SKU / SKU TikTok / SKU Shopee trùng mã của sản phẩm khác (đơn sàn, tồn kho khớp nhầm hàng)', '1 = 1', "EXISTS (SELECT 1 FROM ka_products o WHERE o.id <> t.id AND (LOWER(TRIM(t.sku)) IN (LOWER(TRIM(o.sku)), LOWER(TRIM(COALESCE(o.tiktok_sku, ''))), LOWER(TRIM(COALESCE(o.shopee_sku, '')))) OR (t.tiktok_sku IS NOT NULL AND TRIM(t.tiktok_sku) <> '' AND LOWER(TRIM(t.tiktok_sku)) IN (LOWER(TRIM(o.sku)), LOWER(TRIM(COALESCE(o.tiktok_sku, ''))), LOWER(TRIM(COALESCE(o.shopee_sku, ''))))) OR (t.shopee_sku IS NOT NULL AND TRIM(t.shopee_sku) <> '' AND LOWER(TRIM(t.shopee_sku)) IN (LOWER(TRIM(o.sku)), LOWER(TRIM(COALESCE(o.tiktok_sku, ''))), LOWER(TRIM(COALESCE(o.shopee_sku, '')))))))"],
        ],
        'approvals' => [
            'tu_duyet' => ['Đề xuất do chính người gửi tự duyệt (từ 27/12/2026 CRM đã chặn, xem lại các mục cũ)', '1 = 1', "t.status = 'Đã duyệt' AND t.approver = t.created_by AND t.created_by IN (SELECT username FROM users WHERE level <> 'admin')"],
        ],
        'stock_moves' => [
            'sl_le' => ['Phiếu kho có số lượng lẻ, vd 1,5 (trước 27/12/2026 CRM có lúc đọc nhầm 1.500 thành 1,5: kiểm tra lại tồn)', '1 = 1', 't.qty <> ROUND(t.qty)'],
        ],
        'orders' => [
            'sl_le' => ['Đơn hàng có dòng số lượng lẻ, vd 1,5 (có thể 1.500 bị đọc nhầm khi lưu lại đơn: kiểm tra lại)', "t.status <> 'Đã huỷ'", self::ODD_QTY],
            'owner' => ['Đơn hàng chưa có nhân viên bán', "t.status <> 'Đã huỷ'"],
            'tra_thua' => ['Đơn hàng ghi đã thu nhiều hơn tổng tiền (nhập sai hoặc phải trả lại tiền thừa cho khách)', "t.status <> 'Đã huỷ'", 't.paid > t.total AND t.total > 0'],
            'tong_0' => ['Đơn hàng chưa huỷ nhưng tổng tiền bằng 0 (thiếu dòng hàng / giá)', "t.status <> 'Đã huỷ'", 'COALESCE(t.total, 0) = 0'],
        ],
        'deals' => [
            'lost_reason' => ['Cơ hội thất bại chưa ghi lý do', "t.stage = 'Thất bại'"],
            'value' => ['Cơ hội đang mở chưa có giá trị dự kiến (phễu / dự báo doanh số bị thiếu)', "t.stage NOT IN ('Chốt hợp đồng', 'Thất bại')"],
            'expected_date' => ['Cơ hội đang mở chưa có ngày dự kiến chốt (CRM không nhắc quá hạn được)', "t.stage NOT IN ('Chốt hợp đồng', 'Thất bại')"],
            'tk_khoa' => ['Cơ hội đang mở do người đã khoá tài khoản phụ trách', "t.stage NOT IN ('Chốt hợp đồng', 'Thất bại')", 't.owner' . self::LOCKED],
        ],
        'cskh_cases' => [
            'due_date' => ['Phiếu CSKH đang mở chưa có hạn xử lý (CRM không nhắc quá hạn được)', "t.status NOT IN ('Đã giải quyết', 'Đóng')"],
            'result' => ['Phiếu CSKH đã giải quyết nhưng chưa ghi cách xử lý (lần sau không tra lại được)', "t.status IN ('Đã giải quyết', 'Đóng')"],
        ],
        'tasks' => [
            'tk_khoa' => ['Việc chưa xong giao cho người đã khoá tài khoản (không ai làm)', "t.status <> 'Hoàn thành'", 't.assignee' . self::LOCKED],
        ],
        'employees' => [
            'username' => ['Nhân viên chưa gắn tài khoản CRM', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
            'start_date' => ['Nhân viên chưa có ngày vào làm', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
            'phone' => ['Nhân viên chưa có số điện thoại', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
            'sdt_sai' => ['Nhân viên có số điện thoại sai (thiếu / thừa số)', "(t.status IS NULL OR t.status <> 'Nghỉ việc')", self::BAD_PHONE],
            'salary' => ['Nhân viên chưa có lương cơ bản (Bảng lương tính 0đ)', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
            'department_id' => ['Nhân viên chưa xếp phòng ban', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
            'contract_end' => ['Hợp đồng có thời hạn nhưng chưa ghi ngày hết hạn (CRM không nhắc gia hạn được)', "(t.status IS NULL OR t.status <> 'Nghỉ việc') AND t.contract_type = 'Xác định thời hạn'", 't.contract_end IS NULL'],
            'contract_type' => ['Nhân viên chưa ghi loại hợp đồng', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
            'birthday' => ['Nhân viên chưa có ngày sinh (CRM không nhắc sinh nhật được)', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
            'code' => ['Nhân viên chưa có mã nhân viên', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
            'qly_nghi' => ['Nhân viên báo cáo cho quản lý đã nghỉ việc (đổi "Quản lý trực tiếp")', "(t.status IS NULL OR t.status <> 'Nghỉ việc')", "t.manager_id IN (SELECT id FROM ka_employees WHERE status = 'Nghỉ việc')"],
        ],
        'purchase_orders' => [
            'sl_le' => ['Đơn mua có dòng số lượng lẻ, vd 1,5 (có thể 1.500 bị đọc nhầm khi lưu lại đơn: kiểm tra lại)', "t.status <> 'Đã huỷ'", self::ODD_QTY],
            'tra_thua' => ['Đơn mua đã trả NCC nhiều hơn tổng tiền (nhập sai hoặc NCC còn nợ lại mình)', "t.status <> 'Đã huỷ'", 't.paid > t.total AND t.total > 0'],
            'huy_da_tra' => ['Đơn mua đã huỷ nhưng vẫn ghi đã trả NCC (cần đòi lại tiền hoặc sửa số)', "t.status = 'Đã huỷ'", 't.paid > 0'],
        ],
        'suppliers' => [
            'phone' => ['Nhà cung cấp chưa có số điện thoại', '1 = 1'],
            'sdt_sai' => ['Nhà cung cấp có số điện thoại sai (thiếu / thừa số)', '1 = 1', self::BAD_PHONE],
            'pay_days' => ['Nhà cung cấp đã mua hàng nhưng chưa ghi hạn thanh toán (đang tính là trả ngay)', 'EXISTS (SELECT 1 FROM ka_purchase_orders p WHERE p.supplier_id = t.id)', 't.pay_days IS NULL'],
        ],
    ];

    /** ?thieu=<cột> hợp lệ cho entity => điều kiện SQL. */
    public static function where(array $d, array $get): array
    {
        $col = (string) ($get['thieu'] ?? '');
        $c = self::CHECKS[$d['key'] ?? ''][$col] ?? null;
        if ($c && isset($c[2])) {
            return ['where' => '(' . $c[2] . ') AND ' . $c[1]];
        }
        if (!$c || !isset($d['fields'][$col])) {
            return [];
        }
        $type = $d['fields'][$col]['type'] ?? 'text';
        $empty = in_array($type, ['money', 'number', 'percent'], true) ? "(t.`$col` IS NULL OR t.`$col` = 0)" : (in_array($type, ['ref', 'date', 'datetime'], true) ? "t.`$col` IS NULL" : "(t.`$col` IS NULL OR t.`$col` = '')");
        return ['where' => $empty . ' AND ' . $c[1]];
    }

    public static function label(string $e, string $col): ?string
    {
        return self::CHECKS[$e][$col][0] ?? null;
    }

    /** Tin tổng hợp ngắn: tổng số mục + 3 mục nhiều nhất. */
    public static function text(array $rep): string
    {
        usort($rep, static fn ($a, $b) => $b['n'] <=> $a['n']);
        $top = array_map(static fn ($i) => preg_replace('/ \(.*\)$/u', '', $i['label']) . ': ' . num($i['n']), array_slice($rep, 0, 3));
        return 'Dữ liệu cần sửa tuần này: ' . count($rep) . ' mục. Nhiều nhất: ' . implode('; ', $top) . '.';
    }

    /** Sáng thứ Hai (8–12h) gửi quản lý / quản trị 1 tin tổng hợp dữ liệu còn thiếu / nhập sai. @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $mon = date('Y-m-d', $now);
        if ((int) date('N', $now) !== 1 || (int) date('G', $now) < 8 || (int) date('G', $now) >= 12 || Settings::get('dq_week_sent') === $mon) {
            return [];
        }
        Settings::set('dq_week_sent', $mon);
        $rep = self::report();
        if (!$rep) {
            return [];
        }
        $msg = self::text($rep);
        $out = [];
        foreach (Records::query("SELECT username FROM users WHERE active = 1 AND level IN ('admin', 'manager')") as $u) {
            Notify::send((string) $u['username'], 'flag', $msg, url('du-lieu') . '#du-lieu-thieu');
            $out[] = $u['username'] . ': ' . $msg;
        }
        return $out;
    }

    /** Các mục còn thiếu (> 0) theo quyền xem phân hệ. @return list<array{e:string,col:string,label:string,n:int,total:int}> */
    public static function report(): array
    {
        $out = [];
        foreach (self::CHECKS as $e => $cols) {
            $d = Records::def($e);
            if (!$d || !Perm::can(Perm::of($d))) {
                continue;
            }
            foreach ($cols as $col => $c) {
                [$label, $extra] = $c;
                $w = self::where($d, ['thieu' => $col]);
                if (!$w) {
                    continue;
                }
                try {
                    $n = (int) Records::scalar("SELECT COUNT(*) FROM {$d['table']} t WHERE " . $w['where']);
                    $all = (int) Records::scalar("SELECT COUNT(*) FROM {$d['table']} t WHERE " . $extra);
                } catch (Throwable) {
                    continue;
                }
                if ($n > 0) {
                    $out[] = ['e' => $e, 'col' => $col, 'label' => $label, 'n' => $n, 'total' => $all];
                }
            }
        }
        return $out;
    }
}

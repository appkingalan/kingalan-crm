<?php
declare(strict_types=1);

/** Dữ liệu còn thiếu: đếm hồ sơ thiếu thông tin quan trọng, lọc danh sách theo ?thieu=<cột>. */
final class DataQuality
{
    /** entity => cột => [nhãn, điều kiện thêm] */
    public const CHECKS = [
        'customers' => [
            'phone' => ['Khách hàng chưa có số điện thoại', "(t.status IS NULL OR t.status <> 'Ngừng')"],
            'owner' => ['Khách hàng chưa có người phụ trách', "(t.status IS NULL OR t.status <> 'Ngừng')"],
            'province' => ['Khách hàng chưa ghi tỉnh / thành', "(t.status IS NULL OR t.status <> 'Ngừng')"],
            'source' => ['Khách hàng chưa ghi nguồn', "(t.status IS NULL OR t.status <> 'Ngừng')"],
        ],
        'products' => [
            'price' => ['Sản phẩm đang bán chưa có giá bán', "t.status = 'Đang bán'"],
            'cost' => ['Sản phẩm đang bán chưa có giá vốn', "t.status = 'Đang bán'"],
            'image' => ['Sản phẩm đang bán chưa có ảnh', "t.status = 'Đang bán'"],
        ],
        'orders' => [
            'owner' => ['Đơn hàng chưa có nhân viên bán', "t.status <> 'Đã huỷ'"],
        ],
        'deals' => [
            'lost_reason' => ['Cơ hội thất bại chưa ghi lý do', "t.stage = 'Thất bại'"],
        ],
        'employees' => [
            'username' => ['Nhân viên chưa gắn tài khoản CRM', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
            'start_date' => ['Nhân viên chưa có ngày vào làm', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
            'phone' => ['Nhân viên chưa có số điện thoại', "(t.status IS NULL OR t.status <> 'Nghỉ việc')"],
        ],
        'suppliers' => [
            'phone' => ['Nhà cung cấp chưa có số điện thoại', '1 = 1'],
        ],
    ];

    /** ?thieu=<cột> hợp lệ cho entity => điều kiện SQL. */
    public static function where(array $d, array $get): array
    {
        $col = (string) ($get['thieu'] ?? '');
        $c = self::CHECKS[$d['key'] ?? ''][$col] ?? null;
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

    /** Các mục còn thiếu (> 0) theo quyền xem phân hệ. @return list<array{e:string,col:string,label:string,n:int,total:int}> */
    public static function report(): array
    {
        $out = [];
        foreach (self::CHECKS as $e => $cols) {
            $d = Records::def($e);
            if (!$d || !Perm::can($d['module'])) {
                continue;
            }
            foreach ($cols as $col => [$label, $extra]) {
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

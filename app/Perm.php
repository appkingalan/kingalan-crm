<?php
declare(strict_types=1);

/**
 * Phân quyền. Ba cấp:
 *  - admin   (Quản trị): toàn quyền, quản lý tài khoản.
 *  - manager (Quản lý): xem / sửa / xoá mọi dữ liệu ở mọi phân hệ.
 *  - staff   (Nhân viên): chỉ vào các phân hệ được cấp; sửa / xoá dữ liệu do mình tạo hoặc được giao.
 */
final class Perm
{
    public const LEVELS = [
        'admin' => 'Quản trị (toàn quyền)',
        'manager' => 'Quản lý (mọi phân hệ)',
        'staff' => 'Nhân viên (theo phân quyền)',
    ];

    /** Nhóm quyền theo phân hệ. */
    public const MODULES = [
        'cong-viec' => 'Công việc, dự án, lịch, phê duyệt, danh bạ',
        'chat' => 'Chat nội bộ',
        'tri-thuc' => 'Kho tri thức',
        'kinh-doanh' => 'Kinh doanh Offline (NPP, chuỗi, đại lý, đơn hàng) & Chăm sóc khách hàng',
        'kho' => 'Sản phẩm & Kho',
        'tmdt' => 'Thương mại điện tử (TikTok Shop, Shopee)',
        'marketing' => 'Marketing, Nội dung, KOL/KOC',
        'tai-chinh' => 'Tài chính & Kế toán',
        'nhan-su' => 'Nhân sự & KPI',
        'chien-luoc' => 'Quản trị chiến lược',
        'bao-cao' => 'Tổng quan, báo cáo doanh thu, Thư ký CEO',
    ];

    /** Nhân viên nào cũng có. */
    public const BASE = ['cong-viec', 'chat', 'tri-thuc'];

    /** Trang => phân hệ cần quyền (mảng = 1 trong các phân hệ). Trang không có ở đây thì ai đăng nhập cũng vào được. */
    public const PAGES = [
        'tong-quan' => 'bao-cao', 'bao-cao' => 'bao-cao', 'thu-ky-ceo' => 'bao-cao',
        'kinh-doanh' => 'kinh-doanh', 'khach-trung' => 'kinh-doanh', 'sp-trung' => 'kho', 'ncc-trung' => 'kho', 'cskh' => 'kinh-doanh', 'tin-nhan-kh' => ['kinh-doanh', 'tmdt'], 'studio-live' => ['tmdt', 'kinh-doanh'], 'phong-live' => ['tmdt', 'kinh-doanh'],
        'thuong-hieu' => 'kho', 'san-pham-san' => ['kho', 'tmdt'], 'in-don-san' => ['kho', 'tmdt'], 'kho' => 'kho', 'kiem-ke' => 'kho', 'chuyen-kho' => 'kho',
        'marketing' => 'marketing', 'kol-koc' => 'marketing', 'noi-dung' => 'marketing',
        'tmdt' => 'tmdt', 'shopee' => 'tmdt', 'tiktok' => 'tmdt', 'tiktok-ads' => 'tmdt', 'tiktok-ads-check' => 'tmdt', 'tiktok-check' => 'tmdt', 'tiktok-doi-chieu' => 'tmdt', 'shopee-ads' => 'tmdt', 'flash-sale' => 'tmdt', 'tinh-trang-shop' => 'tmdt', 'phan-tich-san' => ['tmdt', 'bao-cao'], 'shopee-check' => 'tmdt', 'sp-shopee' => 'kho', 'sp-tiktok' => 'kho', 'gia-von-quy-cach' => 'kho', 'ka-ket-noi' => 'tmdt',
        'tai-chinh' => 'tai-chinh',
        'nhan-su' => 'nhan-su', 'bang-diem' => 'cong-viec', 'cham-cong' => 'cong-viec', 'bang-luong' => 'cong-viec',
        'quan-tri-chien-luoc' => 'chien-luoc', 'y-tuong' => 'chien-luoc',
        'cong-viec' => 'cong-viec', 'du-an' => 'cong-viec', 'giao-viec' => 'cong-viec', 'giao-viec-api' => 'cong-viec', 'lich-lam-viec' => 'cong-viec', 'phe-duyet' => 'cong-viec', 'danh-ba' => 'cong-viec',
        'chat' => 'chat', 'tri-thuc' => 'tri-thuc',
        'bao-cao-quang-cao' => 'marketing', 'hoa-hong' => 'marketing', 'hieu-qua-video' => 'marketing', 'dung-video' => ['marketing', 'tmdt', 'kho'], 'may-noi-dung' => 'marketing',
    ];

    private static ?array $me = null;

    /** Người đang đăng nhập, đọc lại từ DB mỗi lượt để quyền mới có hiệu lực ngay. */
    public static function me(): array
    {
        if (self::$me !== null) {
            return self::$me;
        }
        $s = Auth::user() ?? ['username' => '', 'name' => '', 'role' => '', 'initials' => '?'];
        $me = $s + ['level' => 'admin', 'modules' => array_keys(self::MODULES), 'department_id' => null, 'active' => 1, 'id' => 0];
        $row = $s['username'] !== '' && Users::pdo() ? Users::find($s['username']) : null;
        if ($row) {
            $level = isset(self::LEVELS[$row['level'] ?? '']) ? $row['level'] : 'staff';
            $mods = array_values(array_filter(array_map('trim', explode(',', (string) ($row['modules'] ?? '')))));
            $me = array_merge($me, [
                'id' => (int) $row['id'], 'name' => $row['name'], 'role' => $row['role'], 'level' => $level,
                'modules' => $level === 'staff' ? array_values(array_unique(array_merge(self::BASE, $mods))) : array_keys(self::MODULES),
                'department_id' => $row['department_id'] !== null ? (int) $row['department_id'] : null,
                'active' => (int) $row['active'],
            ]);
        }
        return self::$me = $me;
    }

    public static function isAdmin(): bool
    {
        return self::me()['level'] === 'admin';
    }

    public static function isManager(): bool
    {
        return in_array(self::me()['level'], ['admin', 'manager'], true);
    }

    public static function can(?string $module): bool
    {
        return $module === null || in_array($module, self::me()['modules'], true);
    }

    /** Link tới trang này (kèm tham số) có mở được với người đang đăng nhập không. Dùng để ẩn/khoá nút dẫn tới trang chưa được cấp quyền. */
    public static function canLink(string $page, array $q = []): bool
    {
        if ($page === 'ql') {
            $d = Records::def((string) ($q['e'] ?? ''));
            return $d === null || self::can($d['module']);
        }
        if (in_array($page, ['tai-khoan', 'tiktok-check', 'shopee-check', 'tiktok-ads-check'], true)) {
            return self::isAdmin();
        }
        if ($page === 'van-hoa' && ($q['tab'] ?? '') === 'ho-so') {
            return self::isManager() && self::can('nhan-su');
        }
        if ($page === 'nhat-ky') {
            return self::isManager();
        }
        return self::canPage($page);
    }

    /** Khoá các link trong HTML dẫn tới trang chưa được cấp quyền (bỏ href, làm mờ, ghi chú). */
    public static function lockLinks(string $html): string
    {
        if (self::isAdmin()) {
            return $html;
        }
        return (string) preg_replace_callback('/<a\b([^>]*?)\shref="(?:\/)?\?([^"#]*)"([^>]*)>/', static function (array $m): string {
            parse_str(html_entity_decode($m[2], ENT_QUOTES), $q);
            $page = (string) ($q['p'] ?? '');
            if ($page === '' || self::canLink($page, $q)) {
                return $m[0];
            }
            return '<a' . $m[1] . ' aria-disabled="true" data-noperm title="Bạn chưa được cấp quyền mở mục này"' . $m[3] . '>';
        }, $html);
    }

    public static function canPage(string $page): bool
    {
        $need = self::PAGES[$page] ?? null;
        if (is_array($need)) { // trang dùng chung nhiều phân hệ: có 1 trong các quyền là vào được
            return (bool) array_filter($need, static fn ($m) => self::can($m));
        }
        return self::can($need);
    }

    /** Dòng dữ liệu này có thuộc về mình không (mình tạo, hoặc mình là người được giao / phụ trách). */
    public static function owns(array $def, array $row): bool
    {
        $me = self::me()['username'];
        if (($row['created_by'] ?? null) === $me) {
            return true;
        }
        foreach ($def['own'] ?? [] as $col) {
            if (($row[$col] ?? null) === $me) {
                return true;
            }
        }
        return false;
    }

    /** Phân hệ chỉ cho nhân viên thấy bản ghi liên quan tới mình ('scope' ở entities.php): điều kiện SQL + tham số, null = thấy hết. @return ?array{string, list<string>} */
    public static function rowScope(array $def): ?array
    {
        if (empty($def['scope']) || self::isManager() || array_filter($def['scope']['all'] ?? [], static fn ($m) => self::can($m))) {
            return null;
        }
        $cols = $def['scope']['cols'];
        return ['(' . implode(' OR ', array_map(static fn ($c) => "t.`$c` = ?", $cols)) . ')', array_fill(0, count($cols), self::me()['username'])];
    }

    public static function canEdit(array $def, array $row): bool
    {
        return self::can($def['module']) && (self::isManager() || self::owns($def, $row));
    }

    public static function canDelete(array $def, array $row): bool
    {
        return self::can($def['module']) && (self::isManager() || ($row['created_by'] ?? null) === self::me()['username']);
    }
}

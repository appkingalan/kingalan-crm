<?php
declare(strict_types=1);

/**
 * Phân quyền. Ba cấp:
 *  - admin   (Quản trị): toàn quyền, quản lý tài khoản.
 *  - manager (Quản lý): xem / sửa / xoá mọi dữ liệu ở mọi phân hệ.
 *  - staff   (Nhân viên): XEM được mọi phân hệ như anh Hoàng (tiền hiện ***); thêm / sửa / xoá / xuất tệp chỉ ở phân hệ được cấp.
 *
 * can() = được xem (chỉ mở rộng khi đang mở trang bằng GET). grants() = được cấp thật, dùng cho mọi thao tác và việc cần làm của từng người.
 */
final class Perm
{
    public const LEVELS = [
        'admin' => 'Quản trị (toàn quyền)',
        'manager' => 'Quản lý (mọi phân hệ)',
        'staff' => 'Nhân viên (xem mọi mục, làm theo phân quyền)',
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
        'marketing' => 'marketing', 'kol-koc' => 'marketing', 'kenh-aff' => 'marketing', 'noi-dung' => 'marketing',
        'tmdt' => 'tmdt', 'shopee' => 'tmdt', 'tiktok' => 'tmdt', 'tiktok-ads' => 'tmdt', 'tiktok-ads-check' => 'tmdt', 'tiktok-check' => 'tmdt', 'tiktok-doi-chieu' => 'tmdt', 'shopee-ads' => 'tmdt', 'flash-sale' => 'tmdt', 'tinh-trang-shop' => 'tmdt', 'phan-tich-san' => ['tmdt', 'bao-cao'], 'shopee-check' => 'tmdt', 'sp-shopee' => 'kho', 'sp-tiktok' => 'kho', 'gia-von-quy-cach' => 'kho', 'ka-ket-noi' => 'tmdt',
        'tai-chinh' => 'tai-chinh',
        'nhan-su' => 'nhan-su', 'bang-diem' => 'cong-viec', 'cham-cong' => 'cong-viec', 'bang-luong' => 'cong-viec',
        'quan-tri-chien-luoc' => 'chien-luoc', 'y-tuong' => 'chien-luoc',
        'cong-viec' => 'cong-viec', 'du-an' => 'cong-viec', 'giao-viec' => 'cong-viec', 'giao-viec-api' => 'cong-viec', 'lich-lam-viec' => 'cong-viec', 'phe-duyet' => 'cong-viec', 'danh-ba' => 'cong-viec',
        'chat' => 'chat', 'tri-thuc' => 'tri-thuc',
        'bao-cao-quang-cao' => 'marketing', 'hoa-hong' => 'marketing', 'hieu-qua-video' => 'marketing', 'dung-video' => ['marketing', 'tmdt', 'kho'], 'may-noi-dung' => 'marketing',
    ];

    /** Công cụ dò lỗi, bản in, sao kê: chỉ người được cấp phân hệ mới mở. */
    private const HELD_PAGES = ['tiktok-check', 'shopee-check', 'tiktok-ads-check', 'tiktok-doi-chieu', 'cong-no-kh', 'cong-no-ncc', 'gia-cu', 'in-don', 'in-don-mua', 'in-phieu', 'in-phieu-kho', 'kiem-ke-in', 'so-quy', 'sp-tiktok', 'sp-shopee', 'gia-von-quy-cach'];
    /** Trang có tiền công ty, giá nhập, lương: người chỉ được xem luôn thấy ***, kể cả khi đã nhập mã PIN doanh thu. */
    private const COST_PAGES = ['tai-chinh', 'kho', 'kiem-ke', 'chuyen-kho', 'sp-trung', 'ncc-trung', 'khach-trung', 'nhat-ky', 'tai-khoan'];
    private const COST_ENTITIES = ['transactions', 'ecom_settlements', 'purchase_orders', 'suppliers', 'stock_moves', 'assets', 'employees', 'candidates', 'recruitments'];
    /** Cột người chỉ được xem không thấy ngoài các cột tiền (lương, giấy tờ, ghi chú riêng của nhân sự). */
    private const HIDE = ['candidates' => ['expected_salary', 'cv', 'note'], 'recruitments' => ['salary_range'], 'employees' => ['note', 'contract_type', 'contract_end'], 'assets' => ['photo']];
    private const SALES = ['orders', 'deals', 'customers'];
    /** Ảnh ai cũng xem được; tệp khác chỉ người được cấp phân hệ. */
    private const OPEN_FILES = ['products', 'kols', 'contents', 'design_requests', 'campaigns', 'live_sessions'];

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

    /** Phân hệ có tiền, lương, giá nhập: chỉ quản trị cấp, người được uỷ quyền cấp tài khoản không cấp được. */
    public const ADMIN_ONLY_MODULES = ['tai-chinh', 'nhan-su', 'kho'];

    /** Những người anh Hoàng cho cấp tài khoản, phân quyền nhân viên. @return list<string> */
    public static function granters(): array
    {
        return array_values(array_filter(explode(',', (string) Settings::get('account_granters', ''))));
    }

    public static function setGranter(string $username, bool $on): void
    {
        $l = array_diff(self::granters(), [$username]);
        Settings::set('account_granters', implode(',', $on ? [...$l, $username] : $l));
    }

    /** Hồ sơ CEO, CFO: gắn vào tài khoản nào là tài khoản đó có quyền duyệt chi, nên chỉ quản trị gắn. */
    public const ADMIN_ONLY_CODES = ['KA000', 'KA014'];

    public static function managesAccounts(): bool
    {
        return self::isAdmin() || in_array(self::me()['username'], self::granters(), true);
    }

    /** Sửa, đặt lại mật khẩu được tài khoản này không. Người được uỷ quyền chỉ đụng tới nhân viên thường, không có phân hệ tiền / lương (kẻo đăng nhập hộ là xem được số). */
    public static function canManageUser(array $u): bool
    {
        return self::isAdmin() || (self::managesAccounts() && ($u['level'] ?? '') === 'staff' && $u['username'] !== self::me()['username'] && !in_array($u['username'], self::granters(), true)
            && $u['username'] !== Finance::cfo() && !array_intersect(explode(',', (string) ($u['modules'] ?? '')), ['tai-chinh', 'nhan-su']));
    }

    public static function isManager(): bool
    {
        return in_array(self::me()['level'], ['admin', 'manager'], true);
    }

    /** Được XEM phân hệ này không. */
    public static function can(?string $module): bool
    {
        return self::grants($module) || (isset(self::MODULES[$module]) && self::browsing());
    }

    /** Được cấp phân hệ này (thêm, sửa, xoá, xuất tệp, nhận việc nhắc). */
    public static function grants(?string $module): bool
    {
        return $module === null || in_array($module, self::me()['modules'], true);
    }

    /** Đang mở trang để xem: không phải gửi biểu mẫu, không phải tải tệp xuất. */
    private static function browsing(): bool
    {
        $p = is_string($_GET['p'] ?? null) ? $_GET['p'] : '';
        return in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true) && PHP_SAPI !== 'cli' && self::me()['username'] !== ''
            && !str_ends_with($p, '-csv') && !isset($_GET['csv']) && !in_array($p, self::HELD_PAGES, true);
    }

    public static function canFile(array $def): bool
    {
        return self::grants($def['module']) || (in_array($def['key'], self::OPEN_FILES, true) && self::can($def['module']));
    }

    /** Ẩn cột này với người chỉ được xem. */
    public static function hides(array $def, string $col): bool
    {
        return !self::grants($def['module']) && (in_array($col, self::HIDE[$def['key']] ?? [], true)
            || (in_array($def['key'], [...self::SALES, ...self::COST_ENTITIES], true) && ($def['fields'][$col]['type'] ?? $def['virtual'][$col]['type'] ?? '') === 'money'));
    }

    /** Người này chỉ xem (không thao tác) ở trang đang mở. */
    public static function viewOnly(string $page): bool
    {
        if ($page === 'ql') {
            $d = Records::def((string) ($_GET['e'] ?? ''));
            return $d !== null && !self::grants($d['module']);
        }
        return match ($page) {
            'tai-khoan' => !self::managesAccounts(),
            'nhat-ky' => !self::isManager(),
            default => !self::grantsPage($page),
        };
    }

    public static function grantsPage(string $page): bool
    {
        return (bool) array_filter((array) (self::PAGES[$page] ?? 'cong-viec'), self::grants(...));
    }

    /** Người chỉ được xem mở trang có giá nhập: che tiền kể cả khi đã nhập mã PIN doanh thu. */
    public static function hidesCost(string $page): bool
    {
        return (in_array($page, self::COST_PAGES, true) || ($page === 'ql' && in_array($_GET['e'] ?? '', self::COST_ENTITIES, true))) && self::viewOnly($page);
    }

    /** Bảng bán hàng với người chỉ được xem: che tiền như trang số liệu. */
    public static function hidesSales(string $page): bool
    {
        return $page === 'ql' && in_array($_GET['e'] ?? '', self::SALES, true) && self::viewOnly($page);
    }

    /** Link tới trang này (kèm tham số) có mở được với người đang đăng nhập không. Dùng để ẩn/khoá nút dẫn tới trang chưa được cấp quyền. */
    public static function canLink(string $page, array $q = []): bool
    {
        if ($page === 'ql') {
            $d = Records::def((string) ($q['e'] ?? ''));
            return $d === null || (isset($q['new']) ? self::grants($d['module']) : self::can($d['module']));
        }
        if ($page === 'tai-khoan') { // danh sách thì ai cũng xem, thêm / sửa thì quản trị và người được uỷ quyền
            return self::managesAccounts() || !array_diff_key($q, ['p' => 1]);
        }
        if (in_array($page, ['tiktok-check', 'shopee-check', 'tiktok-ads-check'], true)) {
            return self::isAdmin();
        }
        if ($page === 'van-hoa' && ($q['tab'] ?? '') === 'ho-so') {
            return self::isManager() && self::grants('nhan-su');
        }
        if (in_array($page, self::HELD_PAGES, true) && !isset(self::PAGES[$page]) && self::viewOnly((string) ($_GET['p'] ?? 'office'))) {
            return false; // nút in, sao kê trên trang chỉ được xem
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
        if (in_array($page, self::HELD_PAGES, true)) {
            return $need === null || (bool) array_filter((array) $need, self::grants(...));
        }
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
        if (empty($def['scope']) || self::isManager() || array_filter($def['scope']['all'] ?? [], static fn ($m) => self::grants($m))) {
            return null;
        }
        $cols = $def['scope']['cols'];
        return ['(' . implode(' OR ', array_map(static fn ($c) => "t.`$c` = ?", $cols)) . ')', array_fill(0, count($cols), self::me()['username'])];
    }

    public static function canEdit(array $def, array $row): bool
    {
        return self::grants($def['module']) && (self::isManager() || self::owns($def, $row));
    }

    public static function canDelete(array $def, array $row): bool
    {
        return self::grants($def['module']) && (self::isManager() || ($row['created_by'] ?? null) === self::me()['username']);
    }
}

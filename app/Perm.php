<?php
declare(strict_types=1);

/**
 * Phân quyền. Ba cấp:
 *  - admin   (Quản trị): toàn quyền, quản lý tài khoản.
 *  - manager (Quản lý): xem / sửa / xoá mọi dữ liệu ở mọi phân hệ.
 *  - staff   (Nhân viên): XEM được mọi phân hệ như anh Hoàng (tiền hiện ***); thêm / sửa / xoá / xuất tệp chỉ ở phân hệ được cấp.
 *
 * Mỗi phân hệ có các mục nhỏ (SUBS): can('orders'), grants('orders') hỏi một mục nhỏ; can('kinh-doanh') hỏi cả phân hệ (phải có đủ mục nhỏ).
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

    /**
     * Mục nhỏ mà mọi nhân viên dùng được dù không được tích (anh Hoàng 31/12/2026: ai cũng viết và gửi kịch bản, ý tưởng).
     * Tích mục này ở trang cấp quyền = thuộc đội phụ trách: xem inTeam().
     */
    public const EVERYONE = ['contents'];

    /** Trang => phân hệ cần quyền (mảng = 1 trong các phân hệ). Trang không có ở đây thì ai đăng nhập cũng vào được. */
    public const PAGES = [
        'tong-quan' => 'bao-cao', 'bao-cao' => 'bao-cao', 'thu-ky-ceo' => 'bao-cao',
        'kinh-doanh' => 'kinh-doanh', 'khach-trung' => 'kinh-doanh', 'sp-trung' => 'kho', 'ncc-trung' => 'kho', 'cskh' => 'kinh-doanh', 'tin-nhan-kh' => ['kinh-doanh', 'tmdt'], 'studio-live' => ['tmdt', 'kinh-doanh'], 'phong-live' => ['tmdt', 'kinh-doanh'],
        'thuong-hieu' => 'kho', 'san-pham-san' => ['kho', 'tmdt'], 'in-don-san' => ['kho', 'tmdt'], 'kho' => 'kho', 'kiem-ke' => 'kho', 'chuyen-kho' => 'kho',
        'marketing' => 'marketing', 'kol-koc' => 'marketing', 'kenh-aff' => 'marketing', 'noi-dung' => 'marketing',
        'loi-nhuan' => 'tmdt', 'tmdt' => 'tmdt', 'shopee' => 'tmdt', 'tiktok' => 'tmdt', 'tiktok-ads' => 'tmdt', 'ke-hoach-gmv' => 'tmdt', 'tiktok-ads-check' => 'tmdt', 'tiktok-check' => 'tmdt', 'tiktok-doi-chieu' => 'tmdt', 'shopee-ads' => 'tmdt', 'flash-sale' => 'tmdt', 'tinh-trang-shop' => 'tmdt', 'phan-tich-san' => ['tmdt', 'bao-cao'], 'phan-tich-video' => 'tmdt', 'shopee-check' => 'tmdt', 'sp-shopee' => 'kho', 'sp-tiktok' => 'kho', 'gia-von-quy-cach' => 'kho', 'ka-ket-noi' => 'tmdt',
        'tai-chinh' => 'tai-chinh',
        'nhan-su' => 'nhan-su', 'bang-diem' => 'cong-viec', 'cham-cong' => 'cong-viec', 'bang-luong' => 'cong-viec',
        'quan-tri-chien-luoc' => 'chien-luoc', 'y-tuong' => 'chien-luoc',
        'cong-viec' => 'cong-viec', 'du-an' => 'cong-viec', 'giao-viec' => 'cong-viec', 'giao-viec-api' => 'cong-viec', 'lich-lam-viec' => 'cong-viec', 'phe-duyet' => 'cong-viec', 'danh-ba' => 'cong-viec',
        'chat' => 'chat', 'tri-thuc' => 'tri-thuc',
        'bao-cao-quang-cao' => 'marketing', 'hoa-hong' => 'marketing', 'hieu-qua-video' => 'marketing', 'dung-video' => ['marketing', 'tmdt', 'kho'], 'may-noi-dung' => 'marketing',
    ];

    /**
     * Mục nhỏ của từng mục lớn, xếp theo menu trái. khoá => [mục lớn, tên, phân hệ chứa nó (đầu tiên = phân hệ chính), trang].
     * Khoá trùng tên thực thể trong entities.php thì quyền áp cho thực thể đó. Được cấp cả phân hệ = có đủ mục nhỏ của phân hệ đó.
     */
    public const SUBS = [
        'dashboard' => ['Tổng quan & Báo cáo', 'Dashboard CEO', ['bao-cao'], ['tong-quan']],
        'bao-cao-nhanh' => ['Tổng quan & Báo cáo', 'Báo cáo nhanh, doanh thu', ['bao-cao'], ['bao-cao']],
        'loi-nhuan' => ['Tổng quan & Báo cáo', 'Lợi nhuận & mục tiêu', ['tmdt'], ['loi-nhuan']],
        'thu-ky-ceo' => ['Tổng quan & Báo cáo', 'Thư ký CEO', ['bao-cao'], ['thu-ky-ceo']],

        'ban-do-cl' => ['Quản trị chiến lược', 'Bản đồ chiến lược', ['chien-luoc'], ['quan-tri-chien-luoc']],
        'ideas' => ['Quản trị chiến lược', 'Ý tưởng CEO → KA AI', ['chien-luoc'], ['y-tuong']],
        'goals' => ['Quản trị chiến lược', 'Mục tiêu & KPI chiến lược', ['chien-luoc'], []],

        'projects' => ['Dự án & Công việc', 'Dự án', ['cong-viec'], ['du-an']],
        'tasks' => ['Dự án & Công việc', 'Công việc', ['cong-viec'], ['cong-viec', 'giao-viec-api']],
        'giao-viec' => ['Dự án & Công việc', 'Giao việc', ['cong-viec'], ['giao-viec', 'giao-viec-api']],
        'events' => ['Dự án & Công việc', 'Lịch làm việc', ['cong-viec'], ['lich-lam-viec']],
        'approvals' => ['Dự án & Công việc', 'Đề xuất & phê duyệt', ['cong-viec'], ['phe-duyet']],
        'work_reports' => ['Dự án & Công việc', 'Báo cáo công việc', ['cong-viec'], []],
        'contacts' => ['Dự án & Công việc', 'Danh bạ', ['cong-viec'], ['danh-ba']],
        'tickets' => ['Dự án & Công việc', 'Yêu cầu hỗ trợ nội bộ', ['cong-viec'], []],

        'tq-kinh-doanh' => ['Kinh doanh Offline', 'Tổng quan kinh doanh', ['kinh-doanh'], ['kinh-doanh']],
        'customers' => ['Kinh doanh Offline', 'Khách hàng, NPP, đại lý, siêu thị', ['kinh-doanh'], []],
        'khach-trung' => ['Kinh doanh Offline', 'Khách hàng trùng', ['kinh-doanh'], ['khach-trung']],
        'deals' => ['Kinh doanh Offline', 'Cơ hội bán hàng', ['kinh-doanh'], []],
        'orders' => ['Kinh doanh Offline', 'Đơn hàng sỉ', ['kinh-doanh'], []],
        'promotions' => ['Kinh doanh Offline', 'Khuyến mãi', ['kinh-doanh'], []],

        'tq-tmdt' => ['Thương mại điện tử', 'Tổng quan TMĐT', ['tmdt'], ['tmdt']],
        'in-don-san' => ['Thương mại điện tử', 'In đơn sàn', ['tmdt', 'kho'], ['in-don-san']],
        'phan-tich-san' => ['Thương mại điện tử', 'Phân tích từng sàn', ['tmdt', 'bao-cao'], ['phan-tich-san']],
        'phan-tich-video' => ['Thương mại điện tử', 'Phân tích video TikTok', ['tmdt'], ['phan-tich-video']],
        'tiktok' => ['Thương mại điện tử', 'TikTok Shop', ['tmdt'], ['tiktok', 'tiktok-check', 'tiktok-doi-chieu']],
        'tiktok-ads' => ['Thương mại điện tử', 'Quảng cáo TikTok (GMV Max)', ['tmdt'], ['tiktok-ads', 'tiktok-ads-check', 'ke-hoach-gmv']],
        'shopee' => ['Thương mại điện tử', 'Shopee', ['tmdt'], ['shopee', 'shopee-check']],
        'shopee-ads' => ['Thương mại điện tử', 'Quảng cáo Shopee', ['tmdt'], ['shopee-ads']],
        'tinh-trang-shop' => ['Thương mại điện tử', 'Tình trạng tài khoản Shopee', ['tmdt'], ['tinh-trang-shop']],
        'flash-sale' => ['Thương mại điện tử', 'Flash sale & chương trình sàn', ['tmdt'], ['flash-sale']],
        'campaigns' => ['Thương mại điện tử', 'Chiến dịch quảng cáo', ['marketing'], ['marketing']],
        'bao-cao-quang-cao' => ['Thương mại điện tử', 'Hiệu quả quảng cáo (ROAS, CPA, CTR)', ['marketing'], ['bao-cao-quang-cao']],
        'ka-ket-noi' => ['Thương mại điện tử', 'Kết nối dữ liệu các sàn', ['tmdt'], ['ka-ket-noi']],

        'phong-live' => ['Studio Live KA', 'Phòng Live (đang live)', ['tmdt', 'kinh-doanh'], ['phong-live']],
        'live-ket-qua' => ['Studio Live KA', 'Kết quả live từng bạn', ['tmdt', 'kinh-doanh'], []],
        'live-lich' => ['Studio Live KA', 'Đăng ký lịch live', ['tmdt', 'kinh-doanh'], []],
        'live-bao-cao' => ['Studio Live KA', 'Báo cáo phiên live', ['tmdt', 'kinh-doanh'], []],
        'live-vi-pham' => ['Studio Live KA', 'Quy định & vi phạm', ['tmdt', 'kinh-doanh'], []],
        'live-nguoi' => ['Studio Live KA', 'Người live', ['tmdt', 'kinh-doanh'], []],
        'studio-live' => ['Studio Live KA', 'Tổng quan studio', ['tmdt', 'kinh-doanh'], ['studio-live']],
        'live_sessions' => ['Studio Live KA', 'Nhật ký phiên live', ['tmdt'], []],
        'live-phuong-an' => ['Studio Live KA', 'Phương án team live (AI)', ['tmdt', 'kinh-doanh'], []],

        'thuong-hieu' => ['Thương hiệu & Sản phẩm', 'Tổng quan thương hiệu', ['kho'], ['thuong-hieu']],
        'cac-thuong-hieu' => ['Thương hiệu & Sản phẩm', 'Thương hiệu', ['kho'], []],
        'phat-trien-sp' => ['Thương hiệu & Sản phẩm', 'Phát triển sản phẩm', ['kho'], []],
        'products' => ['Thương hiệu & Sản phẩm', 'Danh mục sản phẩm (SKU), tồn kho theo SKU', ['kho'], ['sp-shopee', 'sp-tiktok']],
        'gia-von-quy-cach' => ['Thương hiệu & Sản phẩm', 'Giá vốn theo quy cách', ['kho'], ['gia-von-quy-cach']],
        'san-pham-san' => ['Thương hiệu & Sản phẩm', 'Quản lý sản phẩm trên sàn', ['tmdt', 'kho'], ['san-pham-san']],
        'design_requests' => ['Thương hiệu & Sản phẩm', 'Yêu cầu thiết kế', ['marketing'], []],

        'cskh' => ['Chăm sóc khách hàng', 'Tổng quan CSKH', ['kinh-doanh'], ['cskh']],
        'tin-nhan-kh' => ['Chăm sóc khách hàng', 'Tin nhắn khách hàng các sàn', ['kinh-doanh', 'tmdt'], ['tin-nhan-kh']],
        'cskh_cases' => ['Chăm sóc khách hàng', 'Phiếu CSKH (khiếu nại, đổi trả, đánh giá xấu)', ['kinh-doanh'], []],

        'kol-koc' => ['MCN/KOL/KOC & Affiliate', 'Tổng quan KOL/KOC', ['marketing'], ['kol-koc']],
        'kols' => ['MCN/KOL/KOC & Affiliate', 'Danh sách KOL/KOC', ['marketing'], []],
        'kol_bookings' => ['MCN/KOL/KOC & Affiliate', 'Booking & Livestream', ['marketing'], []],
        'kenh-aff' => ['MCN/KOL/KOC & Affiliate', 'Kênh aff của công ty', ['marketing'], ['kenh-aff']],
        'hoa-hong' => ['MCN/KOL/KOC & Affiliate', 'Hoa hồng affiliate', ['marketing'], ['hoa-hong']],

        'noi-dung' => ['Nội dung & Truyền thông', 'Tổng quan nội dung', ['marketing'], ['noi-dung']],
        'contents' => ['Nội dung & Truyền thông', 'Lịch đăng, ý tưởng & kịch bản', ['marketing'], []],
        'may-noi-dung' => ['Nội dung & Truyền thông', 'Bộ não nội dung (tự động)', ['marketing'], ['may-noi-dung']],
        'dung-video' => ['Nội dung & Truyền thông', 'Dựng video (Editor)', ['marketing', 'tmdt', 'kho'], ['dung-video']],
        'hieu-qua-video' => ['Nội dung & Truyền thông', 'Hiệu quả video', ['marketing'], ['hieu-qua-video']],

        'tq-tai-chinh' => ['Tài chính & Kế toán', 'Tổng quan, ví sàn, sổ quỹ, công nợ', ['tai-chinh'], ['tai-chinh']],
        'transactions' => ['Tài chính & Kế toán', 'Thu chi & chứng từ', ['tai-chinh'], []],
        'ecom_settlements' => ['Tài chính & Kế toán', 'Đối soát TMĐT', ['tai-chinh'], []],

        'tq-kho' => ['Kho & Cung ứng', 'Tổng quan kho', ['kho'], ['kho']],
        'purchase_orders' => ['Kho & Cung ứng', 'Đơn mua hàng (NCC)', ['kho'], []],
        'stock_moves' => ['Kho & Cung ứng', 'Nhập / xuất kho', ['kho'], []],
        'kiem-ke' => ['Kho & Cung ứng', 'Kiểm kê kho', ['kho'], ['kiem-ke']],
        'chuyen-kho' => ['Kho & Cung ứng', 'Chuyển kho', ['kho'], ['chuyen-kho']],
        'warehouses' => ['Kho & Cung ứng', 'Danh sách kho', ['kho'], []],
        'suppliers' => ['Kho & Cung ứng', 'Nhà cung cấp', ['kho'], []],
        'sp-trung' => ['Kho & Cung ứng', 'Sản phẩm trùng mã', ['kho'], ['sp-trung']],
        'ncc-trung' => ['Kho & Cung ứng', 'Nhà cung cấp trùng', ['kho'], ['ncc-trung']],

        'tq-nhan-su' => ['Nhân sự & KPI', 'Tổng quan nhân sự', ['nhan-su'], ['nhan-su']],
        'departments' => ['Nhân sự & KPI', 'Phòng ban', ['nhan-su'], []],
        'employees' => ['Nhân sự & KPI', 'Hồ sơ nhân sự', ['nhan-su'], []],
        'kpis' => ['Nhân sự & KPI', 'KPI', ['nhan-su'], []],
        'recruitments' => ['Nhân sự & KPI', 'Tuyển dụng', ['nhan-su'], []],
        'candidates' => ['Nhân sự & KPI', 'Ứng viên', ['nhan-su'], []],
        'assets' => ['Nhân sự & KPI', 'Tài sản công ty', ['nhan-su'], []],

        'docs' => ['Tri thức & Đào tạo', 'Tài liệu, quy trình (SOP), đào tạo', ['tri-thuc'], ['tri-thuc']],
        'prompts' => ['Tri thức & Đào tạo', 'Thư viện Prompt', ['tri-thuc'], []],

        'tournaments' => ['Khu thư giãn', 'Giải đấu KINGALAN', ['cong-viec'], []],
        'game_rewards' => ['Khu thư giãn', 'Quà đổi KA COIN', ['nhan-su'], []],
        'game_redemptions' => ['Khu thư giãn', 'Phiếu đổi quà', ['nhan-su'], []],
    ];

    /** Trang có nhiều tab, mỗi tab là một mục nhỏ. '' = tab mặc định và tab không có tên ở đây. */
    private const TABS = [
        'phong-live' => ['' => 'phong-live', 'ket-qua' => 'live-ket-qua', 'lich' => 'live-lich', 'bao-cao' => 'live-bao-cao', 'vi-pham' => 'live-vi-pham', 'nguoi-live' => 'live-nguoi'],
        'thuong-hieu' => ['' => 'thuong-hieu', 'thuong-hieu' => 'cac-thuong-hieu', 'sku' => 'products', 'phat-trien' => 'phat-trien-sp'],
    ];

    /** Mục nhỏ đã tách ra từ mục gộp cũ: ai đang có mục cũ thì được thêm các mục mới (chạy 1 lần, giữ nguyên quyền đã cấp). */
    private const SPLIT = [
        'phong-live' => ['live-ket-qua', 'live-lich', 'live-bao-cao', 'live-vi-pham', 'live-nguoi', 'studio-live', 'live-phuong-an'],
        'thuong-hieu' => ['cac-thuong-hieu', 'phat-trien-sp'], 'products' => ['sp-trung'], 'suppliers' => ['ncc-trung'], 'customers' => ['khach-trung'], 'tasks' => ['giao-viec'],
    ];

    /** Ghi chú cạnh mục: tích rồi vẫn chỉ xem (phần sửa là của quản lý), hoặc không tích vẫn dùng được. */
    private const NOTES = ['contents' => 'ai cũng viết và gửi được; tích = đội nội dung, nhận nhắc việc', 'live-vi-pham' => 'xem, quản lý ghi phạt', 'live-nguoi' => 'xem, quản lý sửa lương', 'live-phuong-an' => 'xem, quản lý chạy',
        'khach-trung' => 'xem, quản lý gộp', 'sp-trung' => 'xem, quản lý gộp', 'ncc-trung' => 'xem, quản lý gộp'];

    /** Mục nhỏ của một tab. */
    public static function tabSub(string $page, string $tab): string
    {
        return self::TABS[$page][$tab] ?? self::TABS[$page][''];
    }

    /** Thêm mục mới tách ra vào cột subs của một tài khoản. */
    public static function splitSubs(string $subs): string
    {
        $on = array_values(array_filter(explode(',', $subs)));
        foreach (self::SPLIT as $old => $new) {
            if (in_array($old, $on, true)) { $on = [...$on, ...$new]; }
        }
        return implode(',', array_unique($on));
    }

    /** Mục nhỏ đứng sau một dòng menu; null = ai cũng dùng được, 'quan-tri' = chỉ quản trị / quản lý. */
    private static function menuSub(string $page, array $q): ?string
    {
        if ($page === 'tai-khoan' || ($page === 'van-hoa' && ($q['tab'] ?? '') === 'ho-so')) {
            return 'quan-tri';
        }
        $k = match (true) {
            $page === 'ql' => (string) ($q['e'] ?? ''),
            $page === 'ka-ai' && ($q['agent'] ?? '') === 'team-live' => 'live-phuong-an',
            isset(self::TABS[$page]) => self::tabSub($page, (string) ($q['tab'] ?? '')),
            default => self::pageNeed($page)[0] ?? '',
        };
        return isset(self::SUBS[$k]) ? $k : null;
    }

    /**
     * Danh sách để cấp quyền, đúng như menu trái: mục lớn => các dòng [mục nhỏ (null = không cần cấp), tên, ghi chú, là dòng chính].
     * Hai dòng menu mở cùng một loại dữ liệu (VD Khiếu nại và Phiếu CSKH) thì chung một quyền. Mục nhỏ không có trên menu xếp vào cuối.
     * @return array<string, list<array{0:?string, 1:string, 2:string, 3:bool}>>
     */
    public static function menuTree(): array
    {
        $tree = [];
        $home = array_fill_keys(array_keys(self::SUBS), null);
        foreach ((require APP_PATH . '/navigation.php')['sidebar'] as $it) {
            if (!isset($it['sub']) || in_array($it['page'], ['cai-dat', 'bao-mat'], true)) { continue; }
            foreach ($it['sub'] as $s) { $tree[$it['label']][] = [self::menuSub($s['page'], $s['q'] ?? []), $s['label'], '', count($s['q'] ?? []) < 2]; }
        }
        // Dòng chính của mỗi mục nhỏ: trong mục lớn của nó trước (dòng không lọc sẵn, VD Tất cả khách hàng), không có thì dòng đầu tiên trên menu
        foreach ([[true, true], [true, false], [false, false]] as [$own, $all]) {
            foreach ($tree as $g => $rows) {
                foreach ($rows as $i => $r) {
                    if (isset(self::SUBS[$r[0] ?? '']) && $home[$r[0]] === null && (!$own || self::SUBS[$r[0]][0] === $g) && (!$all || $r[3])) { $home[$r[0]] = [$g, $i]; }
                }
            }
        }
        foreach ($tree as $g => &$rows) {
            foreach ($rows as $i => &$r) {
                if ($r[0] === null || $r[0] === 'quan-tri') {
                    $r = [null, $r[1], $r[0] === null ? 'ai cũng dùng được' : 'chỉ quản lý, quản trị', false];
                    continue;
                }
                [$hg, $hi] = $home[$r[0]];
                $r[3] = $hg === $g && $hi === $i;
                $r[2] = $r[3] ? (self::NOTES[$r[0]] ?? '') : 'chung quyền với ' . $tree[$hg][$hi][1] . ($hg === $g ? '' : ' (' . $hg . ')');
            }
            unset($r);
        }
        unset($rows);
        foreach (self::SUBS as $k => $s) {
            if ($home[$k] === null) { $tree[$s[0]][] = [$k, $s[1], self::NOTES[$k] ?? '', true]; }
        }
        return $tree;
    }

    /** Mục nhỏ của một phân hệ. @return list<string> */
    public static function subsOf(string $module): array
    {
        static $m = null;
        if ($m === null) {
            $m = [];
            foreach (self::SUBS as $k => $s) {
                foreach ($s[2] as $mod) { $m[$mod][] = $k; }
            }
        }
        return $m[$module] ?? [];
    }

    /** Các mục nhỏ một tài khoản đang có (dòng của bảng users). `subs` NULL = tài khoản cấp theo phân hệ lớn. @return list<string> */
    public static function subsFor(array $u): array
    {
        if (($u['level'] ?? '') !== 'staff') {
            return array_keys(self::SUBS);
        }
        $mods = array_filter(explode(',', (string) ($u['modules'] ?? '')));
        $extra = $u['subs'] ?? null;
        if ($extra === null) {
            $mods = array_merge(self::BASE, $mods);
        }
        $on = array_flip(explode(',', (string) $extra));
        foreach ($mods as $m) {
            $on += array_flip(self::subsOf($m));
        }
        return array_values(array_filter(array_keys(self::SUBS), static fn ($k) => isset($on[$k])));
    }

    /**
     * Mục nhỏ tự có, không cần tích: người phòng Livestream và người live (Phòng Live › Người live) dùng đủ mục Studio Live.
     * Rời phòng / ngừng live thì tự hết. @return list<string>
     */
    public static function autoSubs(array $u): array
    {
        if (($u['level'] ?? '') !== 'staff' || !self::inLiveTeam($u)) {
            return [];
        }
        return array_keys(array_filter(self::SUBS, static fn ($s) => $s[0] === 'Studio Live KA'));
    }

    /** Tài khoản thuộc đội live: ở phòng Livestream hoặc đang có tên trong Người live. */
    private static function inLiveTeam(array $u): bool
    {
        static $names = null;
        if (!Records::ready()) {
            return false;
        }
        $names ??= array_column(Records::query('SELECT id, name FROM ka_departments'), 'name', 'id');
        $un = (string) ($u['username'] ?? '');
        return Records::isLiveDept($names[(int) ($u['department_id'] ?? 0)] ?? '') || LiveRoom::isHost($un) || self::isLiveLead($un) || in_array($un, self::liveManagers(), true);
    }

    /** Trưởng phòng Livestream (Phòng ban › Trưởng phòng / Tài khoản trưởng phòng). */
    public static function isLiveLead(string $username): bool
    {
        if ($username === '' || !Records::ready()) {
            return false;
        }
        foreach (Records::query('SELECT d.name FROM ka_departments d LEFT JOIN ka_employees e ON e.id = d.head_employee_id WHERE d.head = ? OR e.username = ?', [$username, $username]) as $d) {
            if (Records::isLiveDept((string) $d['name'])) {
                return true;
            }
        }
        return false;
    }

    /** Điền được target doanh số live: trưởng phòng Livestream và quản lý (anh Hoàng 29/12/2026: "để lead điền"). */
    public static function setsLiveTarget(): bool
    {
        return self::managesLive() || self::isLiveLead(self::me()['username']);
    }

    /** Những người anh Hoàng cho toàn quyền Studio Live (Tài khoản & phân quyền › Toàn quyền Studio Live). @return list<string> */
    public static function liveManagers(): array
    {
        return array_values(array_filter(explode(',', (string) Settings::get('live_managers', ''))));
    }

    public static function setLiveManager(string $username, bool $on): void
    {
        $l = array_diff(self::liveManagers(), [$username]);
        Settings::set('live_managers', implode(',', $on ? [...$l, $username] : $l));
    }

    /** Toàn quyền Studio Live như quản lý (ca, phiên, người live, lương, target, quy định, vi phạm). Không mở thêm gì ngoài Studio Live. */
    public static function managesLive(): bool
    {
        return self::isManager() || in_array(self::me()['username'], self::liveManagers(), true);
    }

    /** Người đang đăng nhập thuộc đội live: xem hết số trong Studio Live, của cả đội, không cần mã PIN (chỉ xem, sửa vẫn là quản lý). */
    public static function liveTeam(): bool
    {
        static $r = [];
        $me = self::me();
        return $me['username'] !== '' && ($r[$me['username']] ??= self::inLiveTeam($me));
    }

    /** Xem được mọi số trong Studio Live. */
    public static function seesLive(): bool
    {
        return self::isManager() || self::liveTeam();
    }

    /** Xem được cột chỉ dành cho quản lý; riêng nhật ký phiên live thì cả đội live xem được. */
    public static function seesPrivate(array $def): bool
    {
        return self::isManager() || ($def['key'] === 'live_sessions' && self::liveTeam());
    }

    /** Mục nhỏ thuộc phần việc của tài khoản: được cấp + tự có theo đội. @return list<string> */
    private static function teamSubs(array $u): array
    {
        return array_values(array_unique([...self::subsFor($u), ...self::autoSubs($u)]));
    }

    /** Mọi mục nhỏ tài khoản dùng được: phần việc của mình + mục ai cũng dùng được. @return list<string> */
    public static function allSubs(array $u): array
    {
        return array_values(array_unique([...self::teamSubs($u), ...self::EVERYONE]));
    }

    /** Người đang đăng nhập thuộc đội phụ trách mục này (được cấp thật, không tính mục ai cũng dùng được). */
    public static function inTeam(string $sub): bool
    {
        return self::grants($sub) && (!in_array($sub, self::EVERYONE, true) || isset(self::me()['team'][$sub]) || !isset(self::me()['team']));
    }

    /** Đổi danh sách mục nhỏ được tích thành 2 cột để lưu: phân hệ đủ hết mục nhỏ + các mục nhỏ lẻ. @return array{modules:string, subs:string} */
    public static function pack(array $subs): array
    {
        $subs = array_values(array_intersect(array_keys(self::SUBS), $subs));
        $mods = array_values(array_filter(array_keys(self::MODULES), static fn ($m) => ($all = self::subsOf($m)) && !array_diff($all, $subs)));
        $in = array_merge([], ...array_map(self::subsOf(...), $mods));
        return ['modules' => implode(',', $mods), 'subs' => implode(',', array_diff($subs, $in))];
    }

    /** Mục nhỏ có tiền, lương, giá nhập: người được uỷ quyền cấp tài khoản không cấp được. */
    public static function adminOnlySub(string $sub): bool
    {
        return in_array(self::SUBS[$sub][2][0] ?? '', self::ADMIN_ONLY_MODULES, true);
    }

    /** Tài khoản này (dòng bảng users) có phụ trách mục nhỏ đó không, dùng khi chọn người nhận thông báo. */
    public static function userHas(array $u, string $sub): bool
    {
        return in_array($sub, self::teamSubs($u), true);
    }

    /** Quyền cần có để dùng một loại dữ liệu: mục nhỏ của nó, chưa khai báo mục nhỏ thì cả phân hệ. */
    public static function of(array $def): string
    {
        return isset(self::SUBS[$def['key'] ?? '']) ? $def['key'] : $def['module'];
    }

    /** Quyền cần có để vào một trang (có 1 trong danh sách là được), null = ai cũng vào. @return ?list<string> */
    public static function pageNeed(string $page): ?array
    {
        static $m = null;
        if ($m === null) {
            $m = [];
            foreach (self::SUBS as $k => $s) {
                foreach ($s[3] as $p) { $m[$p][] = $k; }
            }
            foreach (self::TABS as $p => $t) { $m[$p] = array_values($t); } // không nói rõ tab nào: có một tab là vào được trang
        }
        return $m[$page] ?? (isset(self::PAGES[$page]) ? (array) self::PAGES[$page] : null);
    }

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
                'subs' => array_flip(self::allSubs(['level' => $level] + $row)),
                'team' => array_flip(self::teamSubs(['level' => $level] + $row)),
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
            && $u['username'] !== Finance::cfo() && !array_filter(self::subsFor($u), static fn ($k) => in_array(self::SUBS[$k][2][0], ['tai-chinh', 'nhan-su'], true)));
    }

    public static function isManager(): bool
    {
        return in_array(self::me()['level'], ['admin', 'manager'], true);
    }

    /** Được XEM phân hệ / mục nhỏ này không. */
    public static function can(?string $module): bool
    {
        return self::grants($module) || ((isset(self::MODULES[$module]) || isset(self::SUBS[$module])) && self::browsing());
    }

    /** Được cấp phân hệ / mục nhỏ này (thêm, sửa, xoá, xuất tệp, nhận việc nhắc). */
    public static function grants(?string $module): bool
    {
        if ($module === null) {
            return true;
        }
        $me = self::me();
        if (isset(self::SUBS[$module])) {
            if (!isset($me['subs'])) { // tài khoản không nằm trong bảng users
                self::$me['subs'] = $me['subs'] = array_flip(array_merge([], ...array_map(self::subsOf(...), array_values($me['modules']))));
            }
            return isset($me['subs'][$module]);
        }
        return in_array($module, $me['modules'], true);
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
        return self::grants(self::of($def)) || (in_array($def['key'], self::OPEN_FILES, true) && self::can(self::of($def)));
    }

    /** Ẩn cột này với người chỉ được xem. */
    public static function hides(array $def, string $col): bool
    {
        return !self::grants(self::of($def)) && (in_array($col, self::HIDE[$def['key']] ?? [], true)
            || (in_array($def['key'], [...self::SALES, ...self::COST_ENTITIES], true) && ($def['fields'][$col]['type'] ?? $def['virtual'][$col]['type'] ?? '') === 'money'));
    }

    /** Người này chỉ xem (không thao tác) ở trang đang mở. */
    public static function viewOnly(string $page): bool
    {
        if ($page === 'ql') {
            $d = Records::def((string) ($_GET['e'] ?? ''));
            return $d !== null && !self::grants(self::of($d));
        }
        return match ($page) {
            'tai-khoan' => !self::managesAccounts(),
            'nhat-ky' => !self::isManager(),
            default => !self::grantsPage($page),
        };
    }

    public static function grantsPage(string $page): bool
    {
        if (isset(self::TABS[$page]) && ($_GET['p'] ?? '') === $page) { // trang đang mở: hỏi đúng tab
            return self::grants(self::tabSub($page, is_string($_GET['tab'] ?? null) ? $_GET['tab'] : ''));
        }
        return (bool) array_filter((array) (self::pageNeed($page) ?? 'cong-viec'), self::grants(...));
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
            return $d === null || (isset($q['new']) ? self::grants(self::of($d)) : self::can(self::of($d)));
        }
        if ($page === 'tai-khoan') { // danh sách thì ai cũng xem, thêm / sửa thì quản trị và người được uỷ quyền
            return self::managesAccounts() || !array_diff_key($q, ['p' => 1]);
        }
        if (in_array($page, ['tiktok-check', 'shopee-check', 'tiktok-ads-check'], true)) {
            return self::isAdmin();
        }
        if ($page === 'van-hoa' && ($q['tab'] ?? '') === 'ho-so') {
            return self::isManager() && self::grants('employees');
        }
        if (in_array($page, self::HELD_PAGES, true) && self::pageNeed($page) === null && self::viewOnly((string) ($_GET['p'] ?? 'office'))) {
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
        $need = self::pageNeed($page);
        if (in_array($page, self::HELD_PAGES, true)) {
            return $need === null || (bool) array_filter($need, self::grants(...));
        }
        return $need === null || (bool) array_filter($need, self::can(...)); // trang dùng chung: có 1 trong các quyền là vào được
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

    /** Sửa / xoá được bản ghi của mọi người: quản lý; riêng nhật ký phiên live thì cả người có toàn quyền Studio Live. */
    private static function managesAll(array $def): bool
    {
        return self::isManager() || ($def['key'] === 'live_sessions' && self::managesLive());
    }

    public static function canEdit(array $def, array $row): bool
    {
        return self::grants(self::of($def)) && (self::managesAll($def) || self::owns($def, $row));
    }

    public static function canDelete(array $def, array $row): bool
    {
        return self::grants(self::of($def)) && (self::managesAll($def) || ($row['created_by'] ?? null) === self::me()['username']);
    }
}

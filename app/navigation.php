<?php
declare(strict_types=1);

// Menu của toàn hệ thống. 'page' là slug trong app/pages.php ('office' = Văn phòng ảo 3D).
return [
    'top' => [
        ['page' => 'office',    'label' => 'Văn phòng ảo 3D', 'icon' => 'home'],
        ['page' => 'cong-viec', 'label' => 'Công việc',       'icon' => 'tasks'],
        ['page' => 'du-an',     'label' => 'Dự án',           'icon' => 'layers'],
        ['page' => 'chat',      'label' => 'Trò chuyện',      'icon' => 'chat'],
        ['page' => 'ka-ai',     'label' => 'AI AGENT KA',     'icon' => 'bot'],
        ['page' => 'bao-cao',   'label' => 'Báo cáo',         'icon' => 'chart'],
        ['page' => 'ung-dung',  'label' => 'Ứng dụng',        'icon' => 'apps'],
    ],
    // Menu trái theo spec V2.0, chia 6 khu vực (section). 'sub' = menu con; mục có 'soon' => true là phân hệ chưa làm xong.
    // 'q' = tham số thêm vào link. 'feature' = mục được làm nổi bật (Quản trị chiến lược).
    // Mỗi trang chỉ đặt ở một nhóm chính; trang dùng chung (Danh bạ, Lịch, Phê duyệt...) vẫn có thể xuất hiện ở nhóm khác.
    'sidebar' => (static function (array $sections): array {
        $out = [];
        foreach ($sections as $name => $items) {
            foreach ($items as $it) { $out[] = $it + ['section' => $name]; }
        }
        return $out;
    })([
        'Điều hành' => [
            ['page' => 'tong-quan', 'label' => 'Tổng quan', 'icon' => 'home', 'sub' => [
                ['label' => 'Dashboard CEO', 'page' => 'tong-quan'],
                ['label' => 'Lợi nhuận & mục tiêu', 'page' => 'loi-nhuan'],
                ['label' => 'Báo cáo nhanh', 'page' => 'bao-cao'],
            ]],
            ['page' => 'in-don-san', 'label' => 'In đơn sàn', 'icon' => 'package'],
            ['page' => 'ka-ai', 'label' => 'AI AGENT KA', 'icon' => 'brain', 'sub' => [
                ['label' => 'Các AI Agent', 'page' => 'ka-ai'],
                ['label' => 'Thư viện Prompt', 'page' => 'ql', 'q' => ['e' => 'prompts']],
                ['label' => 'Tự động hoá', 'page' => 'tu-dong-hoa'],
            ]],
            ['page' => 'quan-tri-chien-luoc', 'label' => 'Quản trị chiến lược', 'icon' => 'crown', 'feature' => true, 'sub' => [
                ['label' => 'Bản đồ chiến lược', 'page' => 'quan-tri-chien-luoc'],
                ['label' => 'Ý tưởng CEO → KA AI', 'page' => 'ql', 'q' => ['e' => 'ideas']],
                ['label' => 'Mục tiêu & KPI chiến lược', 'page' => 'ql', 'q' => ['e' => 'goals']],
                ['label' => 'Phê duyệt', 'page' => 'phe-duyet'],
            ]],
            ['page' => 'thu-ky-ceo', 'label' => 'Thư ký CEO', 'icon' => 'contacts', 'sub' => [
                ['label' => 'Lịch & nhắc việc', 'page' => 'thu-ky-ceo'],
                ['label' => 'Việc chờ phê duyệt', 'page' => 'phe-duyet'],
                ['label' => 'Lịch làm việc', 'page' => 'lich-lam-viec'],
            ]],
        ],
        'Cộng tác' => [
            ['page' => 'du-an', 'label' => 'Dự án & Công việc', 'icon' => 'calendar', 'sub' => [
                ['label' => 'Dự án', 'page' => 'du-an'],
                ['label' => 'Công việc', 'page' => 'cong-viec'],
                ['label' => 'Giao việc', 'page' => 'giao-viec'],
                ['label' => 'Lịch làm việc', 'page' => 'lich-lam-viec'],
                ['label' => 'Bộ não nội dung (AI tự tạo dự án)', 'page' => 'may-noi-dung'],
            ]],
            ['page' => 'van-hoa', 'label' => 'Văn hóa công ty', 'icon' => 'gift', 'sub' => [
                ['label' => 'Sinh nhật & lời chúc', 'page' => 'van-hoa'],
                ['label' => 'Điền hồ sơ nhân viên', 'page' => 'van-hoa', 'q' => ['tab' => 'ho-so']],
            ]],
            ['page' => 'chat', 'label' => 'Chat & Giao tiếp', 'icon' => 'chat', 'sub' => [
                ['label' => 'Trò chuyện nội bộ', 'page' => 'chat'],
                ['label' => 'Danh bạ', 'page' => 'danh-ba'],
                ['label' => 'Thông báo', 'page' => 'thong-bao'],
                ['label' => 'Yêu cầu hỗ trợ nội bộ', 'page' => 'ql', 'q' => ['e' => 'tickets']],
            ]],
        ],
        'Kinh doanh' => [
            ['page' => 'kinh-doanh', 'label' => 'Kinh doanh Offline', 'icon' => 'trending', 'sub' => [
                ['label' => 'Tổng quan', 'page' => 'kinh-doanh'],
                ['label' => 'Nhà phân phối (NPP)', 'page' => 'ql', 'q' => ['e' => 'customers', 'kind' => 'Nhà phân phối']],
                ['label' => 'Chuỗi siêu thị / bán lẻ', 'page' => 'ql', 'q' => ['e' => 'customers', 'kind' => 'Siêu thị / Chuỗi']],
                ['label' => 'Tất cả khách hàng & đại lý', 'page' => 'ql', 'q' => ['e' => 'customers']],
                ['label' => 'Khách hàng trùng', 'page' => 'khach-trung'],
                ['label' => 'Cơ hội bán hàng', 'page' => 'ql', 'q' => ['e' => 'deals']],
                ['label' => 'Đơn hàng sỉ', 'page' => 'ql', 'q' => ['e' => 'orders']],
                ['label' => 'Khuyến mãi', 'page' => 'ql', 'q' => ['e' => 'promotions']],
            ]],
            ['page' => 'tmdt', 'label' => 'Thương mại điện tử', 'icon' => 'cart', 'sub' => [
                ['label' => 'Tổng quan', 'page' => 'tmdt'],
                ['label' => 'Phân tích từng sàn', 'page' => 'phan-tich-san'],
                ['label' => 'Phân tích video TikTok', 'page' => 'phan-tich-video'],
                ['label' => 'TikTok Shop', 'page' => 'tiktok'],
                ['label' => 'Quảng cáo TikTok (GMV Max)', 'page' => 'tiktok-ads'],
                ['label' => 'Kế hoạch GMV Max', 'page' => 'ke-hoach-gmv'],
                ['label' => 'Shopee', 'page' => 'shopee'],
                ['label' => 'Quảng cáo Shopee', 'page' => 'shopee-ads'],
                ['label' => 'Tình trạng tài khoản Shopee', 'page' => 'tinh-trang-shop'],
                ['label' => 'Flash sale & chương trình sàn', 'page' => 'flash-sale'],
                ['label' => 'Chiến dịch quảng cáo', 'page' => 'ql', 'q' => ['e' => 'campaigns']],
                ['label' => 'Hiệu quả quảng cáo (ROAS, CPA, CTR)', 'page' => 'bao-cao-quang-cao'],
                ['label' => 'Đối soát sàn', 'page' => 'ql', 'q' => ['e' => 'ecom_settlements']],
            ]],
            ['page' => 'studio-live', 'label' => 'Studio Live KA', 'icon' => 'video', 'sub' => [
                ['label' => 'Phòng Live (đang live)', 'page' => 'phong-live'],
                ['label' => 'Kết quả live từng bạn', 'page' => 'phong-live', 'q' => ['tab' => 'ket-qua']],
                ['label' => 'Đăng ký lịch live', 'page' => 'phong-live', 'q' => ['tab' => 'lich']],
                ['label' => 'Báo cáo phiên live', 'page' => 'phong-live', 'q' => ['tab' => 'bao-cao']],
                ['label' => 'Quy định & vi phạm', 'page' => 'phong-live', 'q' => ['tab' => 'vi-pham']],
                ['label' => 'Người live', 'page' => 'phong-live', 'q' => ['tab' => 'nguoi-live']],
                ['label' => 'Tổng quan studio', 'page' => 'studio-live'],
                ['label' => 'Nhật ký phiên live', 'page' => 'ql', 'q' => ['e' => 'live_sessions']],
                ['label' => 'Phương án team live (AI)', 'page' => 'ka-ai', 'q' => ['agent' => 'team-live']],
            ]],
            ['page' => 'thuong-hieu', 'label' => 'Thương hiệu & Sản phẩm', 'icon' => 'package', 'sub' => [
                ['label' => 'Tổng quan', 'page' => 'thuong-hieu'],
                ['label' => 'Thương hiệu', 'page' => 'thuong-hieu', 'q' => ['tab' => 'thuong-hieu']],
                ['label' => 'Danh mục sản phẩm (SKU)', 'page' => 'thuong-hieu', 'q' => ['tab' => 'sku']],
                ['label' => 'Quản lý sản phẩm trên sàn', 'page' => 'san-pham-san'],
                ['label' => 'Phát triển sản phẩm', 'page' => 'thuong-hieu', 'q' => ['tab' => 'phat-trien']],
                ['label' => 'Yêu cầu thiết kế', 'page' => 'ql', 'q' => ['e' => 'design_requests']],
            ]],
            ['page' => 'cskh', 'label' => 'Chăm sóc khách hàng', 'icon' => 'headset', 'sub' => [
                ['label' => 'Tổng quan', 'page' => 'cskh'],
                ['label' => 'Tin nhắn khách hàng', 'page' => 'tin-nhan-kh'],
                ['label' => 'Phiếu CSKH', 'page' => 'ql', 'q' => ['e' => 'cskh_cases']],
                ['label' => 'Khiếu nại', 'page' => 'ql', 'q' => ['e' => 'cskh_cases', 'kind' => 'Khiếu nại']],
                ['label' => 'Đổi trả / hoàn tiền', 'page' => 'ql', 'q' => ['e' => 'cskh_cases', 'kind' => 'Đổi trả / hoàn tiền']],
                ['label' => 'Đánh giá xấu', 'page' => 'ql', 'q' => ['e' => 'cskh_cases', 'kind' => 'Đánh giá xấu']],
            ]],
        ],
        'Marketing & Nội dung' => [
            ['page' => 'kol-koc', 'label' => 'MCN/KOL/KOC & Affiliate', 'icon' => 'users', 'sub' => [
                ['label' => 'Tổng quan', 'page' => 'kol-koc'],
                ['label' => 'Danh sách KOL/KOC', 'page' => 'ql', 'q' => ['e' => 'kols']],
                ['label' => 'Booking & Livestream', 'page' => 'ql', 'q' => ['e' => 'kol_bookings']],
                ['label' => 'Kênh aff của công ty', 'page' => 'kenh-aff'],
                ['label' => 'Hoa hồng affiliate', 'page' => 'hoa-hong'],
            ]],
            ['page' => 'noi-dung', 'label' => 'Nội dung & Truyền thông', 'icon' => 'video', 'sub' => [
                ['label' => 'Tổng quan', 'page' => 'noi-dung'],
                ['label' => 'Lịch đăng nội dung', 'page' => 'ql', 'q' => ['e' => 'contents']],
                ['label' => 'Ý tưởng & kịch bản', 'page' => 'ql', 'q' => ['e' => 'contents', 'stage' => 'Ý tưởng']],
                ['label' => 'Bộ não nội dung (tự động)', 'page' => 'may-noi-dung'],
                ['label' => 'Dựng video (Editor)', 'page' => 'dung-video'],
                ['label' => 'Hiệu quả video', 'page' => 'hieu-qua-video'],
            ]],
        ],
        'Vận hành nội bộ' => [
            ['page' => 'tai-chinh', 'label' => 'Tài chính & Kế toán', 'icon' => 'wallet', 'sub' => [
                ['label' => 'Tổng quan', 'page' => 'tai-chinh'],
                ['label' => 'Thu chi & chứng từ', 'page' => 'ql', 'q' => ['e' => 'transactions']],
                ['label' => 'Công nợ khách hàng', 'page' => 'ql', 'q' => ['e' => 'customers']],
                ['label' => 'Đối soát TMĐT', 'page' => 'ql', 'q' => ['e' => 'ecom_settlements']],
            ]],
            ['page' => 'kho', 'label' => 'Kho & Cung ứng', 'icon' => 'store', 'sub' => [
                ['label' => 'Tổng quan', 'page' => 'kho'],
                ['label' => 'Tồn kho theo SKU', 'page' => 'ql', 'q' => ['e' => 'products']],
                ['label' => 'Sản phẩm trùng mã', 'page' => 'sp-trung'],
                ['label' => 'Nhà cung cấp trùng', 'page' => 'ncc-trung'],
                ['label' => 'Đơn mua hàng (NCC)', 'page' => 'ql', 'q' => ['e' => 'purchase_orders']],
                ['label' => 'Nhập / xuất kho', 'page' => 'ql', 'q' => ['e' => 'stock_moves']],
                ['label' => 'Kiểm kê kho', 'page' => 'kiem-ke'],
                ['label' => 'Chuyển kho', 'page' => 'chuyen-kho'],
                ['label' => 'Danh sách kho', 'page' => 'ql', 'q' => ['e' => 'warehouses']],
                ['label' => 'Nhà cung cấp', 'page' => 'ql', 'q' => ['e' => 'suppliers']],
            ]],
            ['page' => 'nhan-su', 'label' => 'Nhân sự & KPI', 'icon' => 'idcard', 'sub' => [
                ['label' => 'Tổng quan', 'page' => 'nhan-su'],
                ['label' => 'Phòng ban', 'page' => 'ql', 'q' => ['e' => 'departments']],
                ['label' => 'Hồ sơ nhân sự', 'page' => 'ql', 'q' => ['e' => 'employees']],
                ['label' => 'Tài khoản đăng nhập', 'page' => 'tai-khoan'],
                ['label' => 'Danh bạ nhân sự', 'page' => 'danh-ba'],
                ['label' => 'KPI', 'page' => 'ql', 'q' => ['e' => 'kpis']],
                ['label' => 'Chấm công', 'page' => 'cham-cong'],
                ['label' => 'Bảng lương', 'page' => 'bang-luong'],
                ['label' => 'Bảng điểm tuần', 'page' => 'bang-diem'],
                ['label' => 'Tuyển dụng', 'page' => 'ql', 'q' => ['e' => 'recruitments']],
                ['label' => 'Ứng viên', 'page' => 'ql', 'q' => ['e' => 'candidates']],
                ['label' => 'Tài sản công ty', 'page' => 'ql', 'q' => ['e' => 'assets']],
            ]],
            ['page' => 'tri-thuc', 'label' => 'Tri thức & Đào tạo', 'icon' => 'book', 'sub' => [
                ['label' => 'Tài liệu', 'page' => 'tri-thuc'],
                ['label' => 'Quy trình (SOP)', 'page' => 'ql', 'q' => ['e' => 'docs', 'category' => 'Quy trình (SOP)']],
                ['label' => 'Đào tạo', 'page' => 'ql', 'q' => ['e' => 'docs', 'category' => 'Đào tạo']],
            ]],
        ],
        'Hệ thống' => [
            ['page' => 'cai-dat', 'label' => 'Cài đặt hệ thống', 'icon' => 'settings', 'sub' => [
                ['label' => 'Tổng quan', 'page' => 'cai-dat'],
                ['label' => 'Tài khoản & phân quyền', 'page' => 'tai-khoan'],
                ['label' => 'Kết nối dữ liệu', 'page' => 'ka-ket-noi'],
                ['label' => 'Dữ liệu các phân hệ', 'page' => 'du-lieu'],
                ['label' => 'Nhật ký hoạt động', 'page' => 'nhat-ky'],
                ['label' => 'Thùng rác', 'page' => 'thung-rac'],
                ['label' => 'Mã PIN doanh thu', 'page' => 'ma-pin'],
                ['label' => 'Đổi mật khẩu', 'page' => 'doi-mat-khau'],
                ['label' => 'Mở bằng khuôn mặt', 'page' => 'mo-khoa'],
                ['label' => 'Hướng dẫn sử dụng', 'page' => 'huong-dan'],
            ]],
            ['page' => 'bao-mat', 'label' => 'Trung tâm bảo mật', 'icon' => 'shield', 'sub' => [
                ['label' => 'Tổng quan bảo mật', 'page' => 'bao-mat'],
                ['label' => 'Thiết bị đăng nhập', 'page' => 'bao-mat', 'q' => ['tab' => 'thiet-bi']],
                ['label' => 'Kho tài khoản sàn & live', 'page' => 'bao-mat', 'q' => ['tab' => 'kho']],
                ['label' => 'Cảnh báo', 'page' => 'bao-mat', 'q' => ['tab' => 'canh-bao']],
            ]],
            ['page' => 'khu-thu-gian', 'label' => 'Khu thư giãn', 'icon' => 'gamepad', 'sub' => [
                ['label' => 'KA Game Center', 'page' => 'khu-thu-gian'],
                ['label' => 'Bảng xếp hạng phòng ban', 'page' => 'khu-thu-gian', 'q' => ['bxh' => 'phong-ban']],
            ]],
        ],
    ]),
    'dock' => [
        ['page' => 'chat',          'label' => 'Chat nội bộ',   'icon' => 'chat'],
        ['page' => 'danh-ba',       'label' => 'Danh bạ',       'icon' => 'users'],
        ['page' => 'lich-lam-viec', 'label' => 'Lịch làm việc', 'icon' => 'calendar'],
        ['page' => 'giao-viec',     'label' => 'Giao việc',     'icon' => 'assign'],
        ['page' => 'ka-ai',         'label' => 'KA AI',         'icon' => 'sparkles', 'center' => true], // nút tròn giữa: mở trợ lý KA AI (Kết nối dữ liệu vẫn ở menu Hệ thống)
        ['page' => 'phe-duyet',     'label' => 'Phê duyệt',     'icon' => 'shield'],
        ['page' => 'bao-cao',       'label' => 'Báo cáo nhanh', 'icon' => 'chart'],
        ['page' => 'thong-bao',     'label' => 'Thông báo',     'icon' => 'bell', 'dot' => true],
        ['page' => 'ho-tro',        'label' => 'Hỗ trợ',        'icon' => 'headset'],
    ],
    // Các phòng trong văn phòng ảo. Vị trí/hình khối vẽ trong public/assets/js/office.js (khớp theo id).
    // Các phòng/khu vực của văn phòng 3D (spec V2.0 §5.1). Nhân sự trong phòng lấy từ dữ liệu nhân sự thật (Live::staff), không ghi cứng ở đây.
    'rooms' => [
        // Khuôn viên "Trung tâm điều hành KINGALAN": toà KINGALAN GROUP (giữa), cánh Q.P Cosmétique (trái), cánh ALAN Farm (phải), sân chào cờ ở giữa.
        // 'sub' = dòng phụ trên nhãn phòng, 'q' = tham số thêm vào link "Vào phòng".
        ['id' => 'ceo',       'name' => 'Phòng CEO',                'sub' => '',                       'icon' => 'crown',     'page' => 'tong-quan',           'desc' => 'Điều hành tập đoàn, xem tổng quan và phê duyệt.'],
        ['id' => 'cfo',       'name' => 'Phòng CFO',                'sub' => 'Tài chính - Kế toán',    'icon' => 'coins',     'page' => 'tai-chinh',           'desc' => 'Giám đốc tài chính, kế toán: dòng tiền, ngân sách, thu chi, chứng từ và đối soát.'],
        ['id' => 'chienluoc', 'name' => 'Phòng Chiến lược',         'sub' => '& Dự án',                'icon' => 'target',    'page' => 'quan-tri-chien-luoc', 'desc' => 'Ý tưởng của CEO, chiến lược, kế hoạch và dự án toàn tập đoàn.'],
        ['id' => 'nhansu',    'name' => 'Phòng Nhân sự',            'sub' => '& Phát triển đội ngũ',   'icon' => 'users',     'page' => 'nhan-su',             'desc' => 'Hồ sơ nhân sự, KPI, tuyển dụng, đào tạo và hành chính.'],
        ['id' => 'marketing', 'name' => 'Phòng Marketing',          'sub' => '& Ads',                  'icon' => 'megaphone', 'page' => 'marketing',           'desc' => 'Digital Marketing: quảng cáo, chiến dịch và hiệu quả ROAS, CPA, CTR.'],
        ['id' => 'kol',       'name' => 'Phòng MCN',                'sub' => 'KOL / KOC',              'icon' => 'video',     'page' => 'kol-koc',             'desc' => 'KOL, KOC, booking, mẫu thử và affiliate TikTok.'],
        ['id' => 'cskh',      'name' => 'Phòng CSKH',               'sub' => '',                       'icon' => 'headset',   'page' => 'cskh',                'desc' => 'Chăm sóc khách hàng, tin nhắn, khiếu nại và đánh giá trên các sàn.'],
        ['id' => 'tmdt',      'name' => 'Phòng Kinh doanh TMĐT',    'sub' => '(TikTok / Shopee)',      'icon' => 'cart',      'page' => 'tmdt',                'desc' => 'Ecommerce: vận hành TikTok Shop, Shopee, đơn hàng và đối soát sàn.'],
        ['id' => 'media',     'name' => 'Phòng Thương hiệu',        'sub' => '& Truyền thông',         'icon' => 'star',      'page' => 'noi-dung',            'desc' => 'Media: ý tưởng, kịch bản, quay dựng video, hình ảnh và lịch đăng.'],
        ['id' => 'rd',        'name' => 'Phòng Sản phẩm',           'sub' => '& R&D',                  'icon' => 'bulb',      'page' => 'thuong-hieu',         'desc' => 'Danh mục sản phẩm các thương hiệu, sản phẩm đang phát triển và chuẩn bị ra mắt.'],
        ['id' => 'live',      'name' => 'Studio Livestream',        'sub' => '',                       'icon' => 'video',     'page' => 'phong-live', 'q' => [], 'desc' => 'Phòng livestream bán hàng TikTok, Shopee: ai đang live, đơn và doanh thu phiên, lịch ca.'],
        ['id' => 'data',      'name' => 'Phòng Data & AI',          'sub' => 'Phân tích - Báo cáo',    'icon' => 'chart',     'page' => 'bao-cao',             'desc' => 'Báo cáo số liệu thật từ các sàn và CRM, trợ lý KA AI.'],
        ['id' => 'design',    'name' => 'Phòng Design',             'sub' => '& Sáng tạo',             'icon' => 'sparkles',  'page' => 'ql', 'q' => ['e' => 'design_requests'], 'desc' => 'Thiết kế bao bì, nhận diện thương hiệu, ấn phẩm và yêu cầu thiết kế.'],
        ['id' => 'khovan',    'name' => 'Khu quản lý kho vận',      'sub' => '',                       'icon' => 'package',   'page' => 'kho',                 'desc' => 'Tồn kho, nhập xuất, đóng gói và giao vận.'],
        ['id' => 'chung',     'name' => 'Khu làm việc chung',       'sub' => '',                       'icon' => 'layers',    'page' => 'cong-viec',           'desc' => 'Chỗ ngồi cho nhân sự chưa gán phòng ban và các nhóm dự án.'],
        ['id' => 'thugian',   'name' => 'Khu thư giãn',             'sub' => 'KA Game Center',         'icon' => 'coffee',    'page' => 'khu-thu-gian',        'desc' => 'Cà phê, trò chơi và gặp gỡ không chính thức.'],
        ['id' => 'sanco',     'name' => 'Sân chào cờ',              'sub' => '',                       'icon' => 'flag',      'page' => 'lich-lam-viec',       'desc' => 'Lễ chào cờ đầu tuần, điểm danh và các sự kiện toàn công ty.'],
    ],
];

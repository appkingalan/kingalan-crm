<?php
declare(strict_types=1);

// Menu của toàn hệ thống. 'page' là slug trong app/pages.php ('office' = Văn phòng ảo 3D).
return [
    'top' => [
        ['page' => 'office',    'label' => 'Văn phòng ảo 3D', 'icon' => 'home'],
        ['page' => 'cong-viec', 'label' => 'Công việc',       'icon' => 'tasks'],
        ['page' => 'du-an',     'label' => 'Dự án',           'icon' => 'layers'],
        ['page' => 'chat',      'label' => 'Trò chuyện',      'icon' => 'chat'],
        ['page' => 'ka-ai',     'label' => 'KA AI',           'icon' => 'bot'],
        ['page' => 'bao-cao',   'label' => 'Báo cáo',         'icon' => 'chart'],
        ['page' => 'ung-dung',  'label' => 'Ứng dụng',        'icon' => 'apps'],
    ],
    'sidebar' => [
        ['page' => 'tong-quan',           'label' => 'Tổng quan',              'icon' => 'home'],
        ['page' => 'ka-ai',               'label' => 'Trung tâm KA AI',        'icon' => 'brain'],
        ['page' => 'chat',                'label' => 'Chat & Giao tiếp',       'icon' => 'chat'],
        ['page' => 'quan-tri-chien-luoc', 'label' => 'Quản trị chiến lược',    'icon' => 'target'],
        ['page' => 'du-an',               'label' => 'Quản lý dự án',          'icon' => 'calendar'],
        ['page' => 'kinh-doanh',          'label' => 'Kinh doanh',             'icon' => 'trending'],
        ['page' => 'thuong-hieu',         'label' => 'Thương hiệu & Sản phẩm', 'icon' => 'package'],
        ['page' => 'marketing',           'label' => 'Marketing & Quảng cáo',  'icon' => 'megaphone'],
        ['page' => 'kol-koc',             'label' => 'KOL/KOC & Affiliate',    'icon' => 'users'],
        ['page' => 'tmdt',                'label' => 'Thương mại điện tử',     'icon' => 'cart'],
        ['page' => 'tai-chinh',           'label' => 'Tài chính & Kế toán',    'icon' => 'wallet'],
        ['page' => 'nhan-su',             'label' => 'Nhân sự & KPI',          'icon' => 'idcard'],
        ['page' => 'kho',                 'label' => 'Kho & Cung ứng',         'icon' => 'store'],
        ['page' => 'thu-ky-ceo',          'label' => 'Thư ký CEO',             'icon' => 'contacts'],
        ['page' => 'tri-thuc',            'label' => 'Kho tri thức',           'icon' => 'book'],
        ['page' => 'khu-thu-gian',        'label' => 'Khu thư giãn',           'icon' => 'gamepad'],
        ['page' => 'cai-dat',             'label' => 'Cài đặt hệ thống',       'icon' => 'settings'],
    ],
    'dock' => [
        ['page' => 'chat',          'label' => 'Chat nội bộ',   'icon' => 'chat'],
        ['page' => 'danh-ba',       'label' => 'Danh bạ',       'icon' => 'users'],
        ['page' => 'lich-lam-viec', 'label' => 'Lịch làm việc', 'icon' => 'calendar'],
        ['page' => 'giao-viec',     'label' => 'Giao việc',     'icon' => 'assign'],
        ['page' => 'ka-ket-noi',    'label' => 'KA Kết nối',    'icon' => 'link', 'center' => true],
        ['page' => 'phe-duyet',     'label' => 'Phê duyệt',     'icon' => 'shield'],
        ['page' => 'bao-cao',       'label' => 'Báo cáo nhanh', 'icon' => 'chart'],
        ['page' => 'thong-bao',     'label' => 'Thông báo',     'icon' => 'bell', 'dot' => true],
        ['page' => 'ho-tro',        'label' => 'Hỗ trợ',        'icon' => 'headset'],
    ],
    // Các phòng trong văn phòng ảo. Vị trí/hình khối vẽ trong public/assets/js/office.js (khớp theo id).
    'rooms' => [
        ['id' => 'ceo',       'name' => 'Phòng CEO',              'icon' => 'crown',     'page' => 'tong-quan',     'people' => 1,  'desc' => 'Điều hành tập đoàn, xem tổng quan và phê duyệt.'],
        ['id' => 'hop',       'name' => 'Phòng họp',              'icon' => 'users',     'page' => 'lich-lam-viec', 'people' => 6,  'desc' => 'Họp Ban Giám đốc 09:00 đang chuẩn bị.'],
        ['id' => 'marketing', 'name' => 'Phòng Marketing',        'icon' => 'megaphone', 'page' => 'marketing',     'people' => 5,  'desc' => '3 chiến dịch quảng cáo đang chạy.'],
        ['id' => 'kol',       'name' => 'Phòng KOL/KOC',          'icon' => 'users',     'page' => 'kol-koc',       'people' => 3,  'desc' => '12 KOC đang lên lịch livestream tuần này.'],
        ['id' => 'tmdt',      'name' => 'Phòng TMĐT',             'icon' => 'cart',      'page' => 'tmdt',          'people' => 3,  'desc' => 'Shopee, TikTok Shop, Lazada và website.'],
        ['id' => 'kinhdoanh', 'name' => 'Phòng Kinh doanh',       'icon' => 'trending',  'page' => 'kinh-doanh',    'people' => 4,  'desc' => 'Đại lý, nhà phân phối và đơn sỉ.'],
        ['id' => 'taichinh',  'name' => 'Phòng Tài chính - Kế toán', 'icon' => 'coins',  'page' => 'tai-chinh',     'people' => 3,  'desc' => 'Thu chi, công nợ và báo cáo tài chính.'],
        ['id' => 'chung',     'name' => 'Khu làm việc chung',     'icon' => 'coffee',    'page' => 'cong-viec',     'people' => 8,  'desc' => 'Không gian làm việc mở cho các nhóm dự án.'],
        ['id' => 'thugian',   'name' => 'Khu thư giãn',           'icon' => 'coffee',    'page' => 'khu-thu-gian',          'people' => 4,  'desc' => 'Cà phê, trò chuyện và gặp gỡ không chính thức.'],
        ['id' => 'sanh',      'name' => 'Sảnh lễ tân',            'icon' => 'home',      'page' => 'danh-ba',       'people' => 1,  'desc' => 'Đón khách, đối tác và nhà cung cấp.'],
    ],
];

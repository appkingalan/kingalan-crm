<?php
declare(strict_types=1);

/*
 * Nội dung các trang module. Bản đầu tiên dùng DỮ LIỆU MẪU để duyệt giao diện;
 * khi nối cơ sở dữ liệu, mỗi mục ở đây sẽ được thay bằng truy vấn thật.
 * Ô bảng bắt đầu bằng "ok|", "warn|", "bad|", "info|", "gold|" sẽ hiện thành nhãn màu.
 */
return [
    'tong-quan' => [
        'title' => 'Tổng quan', 'icon' => 'home',
        'desc'  => 'Bức tranh toàn tập đoàn hôm nay: doanh thu, đơn hàng, công việc và nhân sự.',
        'actions' => ['Xuất báo cáo', 'Tạo mục tiêu'],
        'stats' => [
            ['Doanh thu tháng 12', '4,82 tỷ', '+12,4% so với tháng 11', 'up'],
            ['Đơn hàng hôm nay', '1.286', '+8,1% so với hôm qua', 'up'],
            ['Công việc quá hạn', '7', '-3 so với tuần trước', 'down-good'],
            ['Nhân sự đang trực tuyến', '36/42', '86% đi làm', 'flat'],
        ],
        'chart' => ['title' => 'Doanh thu 7 ngày (triệu đồng)', 'labels' => ['T4', 'T5', 'T6', 'T7', 'CN', 'T2', 'T3'], 'values' => [142, 168, 155, 210, 236, 174, 198]],
        'table' => [
            'title' => 'Doanh thu theo thương hiệu',
            'cols'  => ['Thương hiệu', 'Kênh chính', 'Doanh thu tháng', 'Tăng trưởng', 'Trạng thái'],
            'rows'  => [
                ['Q.P Cosmétique', 'TikTok Shop, Shopee', '2,96 tỷ', '+18%', 'ok|Vượt kế hoạch'],
                ['ALAN Farm', 'Đại lý, Website', '1,54 tỷ', '+6%', 'info|Đúng tiến độ'],
                ['KING ALAN Group (dịch vụ)', 'B2B', '0,32 tỷ', '-4%', 'warn|Cần theo dõi'],
            ],
        ],
        'side' => ['title' => 'Việc cần CEO xử lý', 'items' => [
            ['Duyệt ngân sách quảng cáo Tết', 'Marketing · hạn hôm nay'],
            ['Ký hợp đồng nhà phân phối miền Trung', 'Kinh doanh · hạn 12/12'],
            ['Phê duyệt tuyển 3 nhân sự livestream', 'Nhân sự · hạn 13/12'],
            ['Xem báo cáo tồn kho tháng 11', 'Kho · đã gửi'],
        ]],
    ],
    'ka-ai' => [
        'title' => 'Trung tâm KA AI', 'icon' => 'brain', 'type' => 'ai',
        'desc'  => 'Trợ lý AI điều hành của KINGALAN: hỏi số liệu, soạn nội dung, tóm tắt cuộc họp.',
    ],
    'chat' => [
        'title' => 'Chat & Giao tiếp', 'icon' => 'chat', 'type' => 'chat',
        'desc'  => 'Trò chuyện nội bộ theo phòng ban, dự án và tin nhắn riêng.',
    ],
    'du-an' => [
        'title' => 'Quản lý dự án', 'icon' => 'layers',
        'desc'  => 'Theo dõi tiến độ các dự án của tập đoàn và từng thương hiệu.',
        'actions' => ['Tạo dự án'],
        'stats' => [
            ['Dự án đang chạy', '14', '3 dự án mới trong tháng', 'up'],
            ['Đúng tiến độ', '10', '71%', 'flat'],
            ['Chậm tiến độ', '3', 'cần họp xử lý', 'down'],
            ['Hoàn thành năm 2026', '38', '+9 so với 2025', 'up'],
        ],
        'table' => [
            'title' => 'Dự án trọng điểm',
            'cols'  => ['Dự án', 'Phụ trách', 'Hạn', 'Tiến độ', 'Trạng thái'],
            'rows'  => [
                ['Ra mắt serum Q.P mùa Tết', 'Phòng Marketing', '20/12/2026', '%78', 'ok|Đúng tiến độ'],
                ['Review dự án Q.P (bao bì mới)', 'Ban Giám đốc', '10/12/2026', '%92', 'info|Họp 13:30 hôm nay'],
                ['Mở 20 đại lý ALAN Farm miền Tây', 'Phòng Kinh doanh', '31/01/2027', '%45', 'warn|Chậm 1 tuần'],
                ['Hệ thống KING ALAN AI OS', 'Ban Công nghệ', '28/02/2027', '%20', 'ok|Đúng tiến độ'],
                ['Chuẩn hoá kho Bình Dương', 'Kho & Cung ứng', '15/01/2027', '%60', 'ok|Đúng tiến độ'],
            ],
        ],
        'side' => ['title' => 'Mốc sắp tới', 'items' => [
            ['Chốt thiết kế bao bì Q.P', '12/12 · Marketing'],
            ['Chụp ảnh sản phẩm ALAN Farm', '14/12 · Studio'],
            ['Livestream mega sale 12.12', '12/12 · KOL/KOC'],
        ]],
    ],
    'cong-viec' => [
        'title' => 'Công việc', 'icon' => 'tasks',
        'desc'  => 'Việc của tôi và của các phòng ban, sắp theo hạn chót.',
        'actions' => ['Giao việc mới'],
        'stats' => [
            ['Việc của tôi', '9', '3 việc hạn hôm nay', 'flat'],
            ['Đang xử lý (toàn công ty)', '126', '+14 trong tuần', 'up'],
            ['Chờ duyệt', '11', 'phê duyệt trong 24h', 'flat'],
            ['Quá hạn', '7', '-3 so với tuần trước', 'down-good'],
        ],
        'table' => [
            'title' => 'Việc ưu tiên',
            'cols'  => ['Công việc', 'Người thực hiện', 'Phòng', 'Hạn', 'Trạng thái'],
            'rows'  => [
                ['Chuẩn bị nội dung Lễ chào cờ đầu tuần', 'Trần Minh Anh', 'Hành chính', 'Hôm nay 08:00', 'ok|Xong'],
                ['Kịch bản livestream 12.12', 'Lê Thu Hà', 'KOL/KOC', 'Hôm nay 17:00', 'info|Đang làm'],
                ['Đối soát công nợ đại lý tháng 11', 'Phạm Quốc Bảo', 'Kế toán', '11/12', 'info|Đang làm'],
                ['Tối ưu quảng cáo TikTok Q.P', 'Nguyễn Gia Huy', 'Marketing', '11/12', 'warn|Chờ duyệt ngân sách'],
                ['Báo giá cho chuỗi siêu thị', 'Đỗ Thanh Tùng', 'Kinh doanh', '09/12', 'bad|Quá hạn'],
            ],
        ],
        'side' => ['title' => 'Nhóm đang hoạt động', 'items' => [
            ['Nhóm ra mắt serum', '8 thành viên · 23 việc'],
            ['Nhóm đại lý miền Tây', '5 thành viên · 14 việc'],
            ['Nhóm AI OS', '4 thành viên · 31 việc'],
        ]],
    ],
    'giao-viec' => [
        'title' => 'Giao việc', 'icon' => 'assign', 'type' => 'assign',
        'desc'  => 'Giao việc nhanh cho nhân sự hoặc phòng ban, kèm hạn và mức ưu tiên.',
    ],
    'kinh-doanh' => [
        'title' => 'Kinh doanh Offline', 'icon' => 'trending',
        'desc'  => 'Nhà phân phối, chuỗi siêu thị / bán lẻ, đại lý và đơn hàng sỉ.',
        'actions' => ['Thêm khách hàng', 'Tạo báo giá'],
        'stats' => [
            ['Doanh số tháng', '3,12 tỷ', '78% kế hoạch', 'up'],
            ['Đại lý đang hoạt động', '186', '+12 đại lý mới', 'up'],
            ['Cơ hội đang theo', '64', 'giá trị 5,4 tỷ', 'flat'],
            ['Tỷ lệ chốt', '27%', '+2,1 điểm', 'up'],
        ],
        'chart' => ['title' => 'Doanh số theo tháng (triệu đồng)', 'labels' => ['T7', 'T8', 'T9', 'T10', 'T11', 'T12'], 'values' => [2310, 2480, 2620, 2790, 2960, 3120]],
        'table' => [
            'title' => 'Cơ hội bán hàng lớn',
            'cols'  => ['Khách hàng', 'Thương hiệu', 'Giá trị', 'Giai đoạn', 'Phụ trách'],
            'rows'  => [
                ['Chuỗi siêu thị Xanh Mart', 'ALAN Farm', '1,2 tỷ', 'warn|Đàm phán', 'Đỗ Thanh Tùng'],
                ['NPP Miền Trung - Đà Nẵng', 'Q.P Cosmétique', '860 triệu', 'info|Gửi báo giá', 'Vũ Hải Yến'],
                ['Spa & Clinic Hoàng Gia', 'Q.P Cosmétique', '420 triệu', 'ok|Chốt hợp đồng', 'Ngô Bảo Ngọc'],
                ['Bếp ăn công nghiệp Sao Việt', 'ALAN Farm', '380 triệu', 'info|Khảo sát', 'Đỗ Thanh Tùng'],
            ],
        ],
        'side' => ['title' => 'Top nhân viên kinh doanh', 'items' => [
            ['Ngô Bảo Ngọc', '612 triệu · 128% KPI'],
            ['Đỗ Thanh Tùng', '540 triệu · 112% KPI'],
            ['Vũ Hải Yến', '498 triệu · 104% KPI'],
        ]],
    ],
    'marketing' => [
        'title' => 'Marketing & Quảng cáo', 'icon' => 'megaphone',
        'desc'  => 'Chiến dịch, ngân sách quảng cáo và hiệu quả theo kênh.',
        'actions' => ['Tạo chiến dịch'],
        'stats' => [
            ['Ngân sách tháng', '620 triệu', 'đã chi 71%', 'flat'],
            ['ROAS trung bình', '4,6', '+0,4 so với tháng trước', 'up'],
            ['Khách tiềm năng mới', '8.940', '+22%', 'up'],
            ['Chi phí / đơn', '48.200đ', '-6%', 'down-good'],
        ],
        'table' => [
            'title' => 'Chiến dịch đang chạy',
            'cols'  => ['Chiến dịch', 'Kênh', 'Ngân sách', 'ROAS', 'Trạng thái'],
            'rows'  => [
                ['Serum Q.P - Tết rạng rỡ', 'TikTok Ads', '180 triệu', '5,2', 'ok|Đang chạy'],
                ['ALAN Farm - Rau sạch mỗi ngày', 'Facebook Ads', '95 triệu', '3,8', 'ok|Đang chạy'],
                ['Mega sale 12.12', 'Shopee Ads', '120 triệu', '6,1', 'info|Bắt đầu 12/12'],
                ['Thương hiệu KING ALAN', 'Google, YouTube', '60 triệu', '-', 'warn|Chờ duyệt'],
            ],
        ],
        'side' => ['title' => 'Lịch nội dung tuần này', 'items' => [
            ['Video review serum (3 clip)', 'Thứ Ba · TikTok'],
            ['Bài viết công thức món rau', 'Thứ Tư · Facebook'],
            ['Livestream mega sale', 'Thứ Bảy · TikTok Shop'],
        ]],
    ],
    'kol-koc' => [
        'title' => 'MCN/KOL/KOC & Affiliate', 'icon' => 'users',
        'desc'  => 'Quản lý đội ngũ KOL/KOC, lịch livestream và hoa hồng affiliate.',
        'actions' => ['Thêm KOC', 'Lên lịch live'],
        'stats' => [
            ['KOL/KOC hợp tác', '148', '+16 trong tháng', 'up'],
            ['Phiên live tuần này', '12', '4 phiên cuối tuần', 'flat'],
            ['Doanh thu affiliate', '1,08 tỷ', '+31%', 'up'],
            ['Hoa hồng phải trả', '162 triệu', 'đối soát ngày 15', 'flat'],
        ],
        'table' => [
            'title' => 'Top KOC tháng này',
            'cols'  => ['KOC', 'Nền tảng', 'Đơn hàng', 'Doanh thu', 'Hạng'],
            'rows'  => [
                ['@thuha.review', 'TikTok', '2.410', '312 triệu', 'gold|Kim cương'],
                ['@baongoc.skincare', 'TikTok', '1.860', '241 triệu', 'gold|Vàng'],
                ['@anfarm.kitchen', 'Facebook', '1.120', '98 triệu', 'info|Bạc'],
                ['@minhkhoa.daily', 'YouTube Shorts', '640', '71 triệu', 'info|Bạc'],
            ],
        ],
        'side' => ['title' => 'Lịch livestream', 'items' => [
            ['@thuha.review · Serum Q.P', 'Hôm nay 20:00'],
            ['@anfarm.kitchen · Combo rau Tết', 'Thứ Sáu 19:30'],
            ['Kênh chính hãng Q.P · Mega sale', 'Thứ Bảy 12:00'],
        ]],
    ],
    'tmdt' => [
        'title' => 'Thương mại điện tử', 'icon' => 'cart',
        'desc'  => 'Đơn hàng và vận hành trên Shopee, TikTok Shop, Lazada và website.',
        'links' => ['Shopee (dữ liệu thật)' => 'shopee', 'TikTok Shop (dữ liệu thật)' => 'tiktok'],
        'stats' => [
            ['Đơn hôm nay', '1.286', '+8,1%', 'up'],
            ['Chờ đóng gói', '214', 'trước 16:00', 'flat'],
            ['Tỷ lệ hoàn', '2,3%', '-0,4 điểm', 'down-good'],
            ['Đánh giá trung bình', '4,9★', '12.480 đánh giá', 'up'],
        ],
        'table' => [
            'title' => 'Hiệu quả theo sàn',
            'cols'  => ['Sàn', 'Đơn hôm nay', 'Doanh thu tháng', 'Điểm shop', 'Trạng thái'],
            'rows'  => [
                ['TikTok Shop', '612', '1,46 tỷ', '4,9', 'ok|Tốt'],
                ['Shopee', '448', '1,02 tỷ', '4,9', 'ok|Shop Mall'],
                ['Lazada', '126', '0,28 tỷ', '4,8', 'info|Ổn định'],
                ['Website qpcosmetique', '100', '0,21 tỷ', '-', 'warn|Cần tối ưu'],
            ],
        ],
        'side' => ['title' => 'Cảnh báo vận hành', 'items' => [
            ['38 đơn trễ bàn giao vận chuyển', 'Shopee · cần xử lý trước 14:00'],
            ['Sắp hết mã giảm giá 12.12', 'TikTok Shop · còn 120 mã'],
            ['5 đánh giá 2★ chưa phản hồi', 'Lazada'],
        ]],
    ],
    'tai-chinh' => [
        'title' => 'Tài chính & Kế toán', 'icon' => 'wallet',
        'desc'  => 'Dòng tiền, thu chi, công nợ và báo cáo tài chính.',
        'actions' => ['Lập phiếu chi', 'Lập phiếu thu'],
        'stats' => [
            ['Số dư tiền', '6,74 tỷ', 'tất cả tài khoản', 'flat'],
            ['Thu trong tháng', '4,38 tỷ', '+9%', 'up'],
            ['Chi trong tháng', '3,02 tỷ', '+4%', 'up'],
            ['Công nợ phải thu', '1,26 tỷ', '23 đại lý', 'flat'],
        ],
        'chart' => ['title' => 'Dòng tiền ròng 6 tháng (triệu đồng)', 'labels' => ['T7', 'T8', 'T9', 'T10', 'T11', 'T12'], 'values' => [820, 940, 760, 1120, 1240, 1360]],
        'table' => [
            'title' => 'Chứng từ chờ duyệt',
            'cols'  => ['Chứng từ', 'Nội dung', 'Số tiền', 'Người lập', 'Trạng thái'],
            'rows'  => [
                ['PC-1212', 'Thanh toán quảng cáo TikTok', '180.000.000đ', 'Kế toán Lan', 'warn|Chờ CEO'],
                ['PC-1209', 'Nhập nguyên liệu serum', '412.500.000đ', 'Kế toán Lan', 'warn|Chờ CEO'],
                ['PT-0871', 'Đại lý Cần Thơ thanh toán', '96.000.000đ', 'Kế toán Bảo', 'ok|Đã thu'],
                ['PC-1203', 'Hoa hồng affiliate tháng 11', '154.300.000đ', 'Kế toán Bảo', 'info|Đang đối soát'],
            ],
        ],
        'side' => ['title' => 'Hạn thanh toán', 'items' => [
            ['Thuế GTGT tháng 11', '20/12'],
            ['Lương tháng 12', '05/01'],
            ['Nhà cung cấp bao bì', '15/12'],
        ]],
    ],
    'nhan-su' => [
        'title' => 'Nhân sự & KPI', 'icon' => 'idcard',
        'desc'  => 'Hồ sơ nhân sự, chấm công, tuyển dụng và KPI từng phòng ban.',
        'actions' => ['Thêm nhân sự'],
        'stats' => [
            ['Tổng nhân sự', '42', '+3 trong quý', 'up'],
            ['Đi làm hôm nay', '36', '2 nghỉ phép', 'flat'],
            ['KPI trung bình', '94%', '+5 điểm', 'up'],
            ['Đang tuyển', '5 vị trí', '68 hồ sơ', 'flat'],
        ],
        'table' => [
            'title' => 'KPI theo phòng ban (tháng 12)',
            'cols'  => ['Phòng ban', 'Trưởng phòng', 'Nhân sự', 'KPI', 'Đánh giá'],
            'rows'  => [
                ['Kinh doanh', 'Đỗ Thanh Tùng', '8', '%108', 'ok|Xuất sắc'],
                ['Marketing', 'Nguyễn Gia Huy', '6', '%96', 'ok|Tốt'],
                ['KOL/KOC', 'Lê Thu Hà', '5', '%121', 'gold|Xuất sắc'],
                ['TMĐT', 'Hoàng Mai Linh', '6', '%92', 'ok|Tốt'],
                ['Tài chính - Kế toán', 'Phạm Quốc Bảo', '4', '%88', 'info|Đạt'],
            ],
        ],
        'side' => ['title' => 'Sinh nhật tháng 12', 'items' => [
            ['Lê Thu Hà', '14/12 · KOL/KOC'],
            ['Phạm Quốc Bảo', '22/12 · Kế toán'],
        ]],
    ],
    'kho' => [
        'title' => 'Kho & Cung ứng', 'icon' => 'package',
        'desc'  => 'Tồn kho, nhập xuất và nhà cung cấp.',
        'actions' => ['Nhập kho', 'Xuất kho'],
        'stats' => [
            ['Giá trị tồn kho', '3,9 tỷ', '2 kho', 'flat'],
            ['Mã hàng (SKU)', '214', '18 sắp hết', 'down'],
            ['Phiếu nhập tuần', '23', '+5', 'up'],
            ['Vòng quay tồn kho', '38 ngày', '-4 ngày', 'down-good'],
        ],
        'table' => [
            'title' => 'Hàng sắp hết',
            'cols'  => ['Sản phẩm', 'Thương hiệu', 'Tồn', 'Bán TB/ngày', 'Trạng thái'],
            'rows'  => [
                ['Serum dưỡng trắng 30ml', 'Q.P Cosmétique', '420', '96', 'bad|Còn 4 ngày'],
                ['Kem chống nắng SPF50', 'Q.P Cosmétique', '860', '72', 'warn|Còn 12 ngày'],
                ['Combo rau hữu cơ 2kg', 'ALAN Farm', '150', '60', 'bad|Còn 2 ngày'],
                ['Gạo ST25 túi 5kg', 'ALAN Farm', '1.240', '45', 'ok|Đủ hàng'],
            ],
        ],
        'side' => ['title' => 'Nhà cung cấp', 'items' => [
            ['Bao bì Minh Phát', 'giao 15/12'],
            ['HTX rau Đà Lạt', 'giao hằng ngày'],
            ['Nguyên liệu mỹ phẩm Hàn Việt', 'giao 18/12'],
        ]],
    ],
    'tri-thuc' => [
        'title' => 'Kho tri thức', 'icon' => 'book',
        'desc'  => 'Quy trình, tài liệu đào tạo, chính sách và kiến thức sản phẩm.',
        'actions' => ['Thêm tài liệu'],
        'stats' => [
            ['Tài liệu', '326', '+14 tháng này', 'up'],
            ['Quy trình chuẩn (SOP)', '48', '6 đang cập nhật', 'flat'],
            ['Khoá đào tạo', '12', '87% hoàn thành', 'up'],
            ['Lượt xem tuần', '1.940', '+12%', 'up'],
        ],
        'table' => [
            'title' => 'Tài liệu mới',
            'cols'  => ['Tài liệu', 'Danh mục', 'Tác giả', 'Cập nhật', 'Loại'],
            'rows'  => [
                ['Văn hoá KING ALAN: Change or be replaced', 'Văn hoá', 'Ban Giám đốc', '01/12', 'gold|Bắt buộc'],
                ['Quy trình chốt đơn đại lý', 'Kinh doanh', 'Đỗ Thanh Tùng', '05/12', 'info|SOP'],
                ['Kiến thức sản phẩm serum Q.P', 'Sản phẩm', 'R&D', '06/12', 'info|Đào tạo'],
                ['Kịch bản livestream chuẩn', 'KOL/KOC', 'Lê Thu Hà', '08/12', 'info|Mẫu'],
            ],
        ],
        'side' => ['title' => 'Danh mục', 'items' => [
            ['Văn hoá & nội quy', '24 tài liệu'],
            ['Sản phẩm', '86 tài liệu'],
            ['Quy trình (SOP)', '48 tài liệu'],
            ['Đào tạo', '12 khoá'],
        ]],
    ],
    'cai-dat' => [
        'title' => 'Cài đặt hệ thống', 'icon' => 'settings',
        'desc'  => 'Tài khoản, phân quyền, phòng ban, thương hiệu và kết nối.',
        'stats' => [
            ['Tài khoản', '42', '6 quản trị', 'flat'],
            ['Phòng ban', '9', '', 'flat'],
            ['Thương hiệu', '3', 'KING ALAN, Q.P, ALAN Farm', 'flat'],
            ['Kết nối', '0/6', 'chưa cấu hình', 'flat'],
        ],
        'table' => [
            'title' => 'Thiết lập',
            'cols'  => ['Mục', 'Mô tả', 'Trạng thái'],
            'rows'  => [
                ['Tài khoản & phân quyền', 'Thêm nhân sự, vai trò, quyền theo phòng ban', 'warn|Sắp có'],
                ['Cơ sở dữ liệu', 'Kết nối MySQL trên VPS để lưu dữ liệu thật', 'warn|Sắp có'],
                ['Kết nối sàn TMĐT', 'Shopee, TikTok Shop, Lazada', 'warn|Sắp có'],
                ['KA AI', 'Kết nối mô hình AI cho trợ lý điều hành', 'warn|Sắp có'],
                ['Thương hiệu & logo', 'KING ALAN Group, Q.P Cosmétique, ALAN Farm', 'ok|Đã cài'],
            ],
        ],
    ],
    'bao-cao' => [
        'title' => 'Báo cáo', 'icon' => 'chart',
        'desc'  => 'Báo cáo nhanh doanh thu, chi phí, KPI và vận hành.',
        'actions' => ['Xuất Excel', 'Gửi báo cáo'],
        'stats' => [
            ['Doanh thu năm 2026', '48,6 tỷ', '+34% so với 2025', 'up'],
            ['Lợi nhuận gộp', '41%', '+3 điểm', 'up'],
            ['Chi phí marketing / doanh thu', '13%', 'mục tiêu 15%', 'down-good'],
            ['Khách hàng mới', '21.480', '+28%', 'up'],
        ],
        'chart' => ['title' => 'Doanh thu theo quý 2026 (tỷ đồng)', 'labels' => ['Q1', 'Q2', 'Q3', 'Q4'], 'values' => [9.8, 11.4, 12.9, 14.5]],
        'table' => [
            'title' => 'Báo cáo định kỳ',
            'cols'  => ['Báo cáo', 'Tần suất', 'Người nhận', 'Lần gửi gần nhất', 'Trạng thái'],
            'rows'  => [
                ['Doanh thu ngày', 'Hằng ngày 21:00', 'CEO, Kinh doanh', 'Hôm qua', 'ok|Đã gửi'],
                ['KPI tuần', 'Thứ Hai 08:30', 'Ban Giám đốc', '08/12', 'ok|Đã gửi'],
                ['Tài chính tháng', 'Ngày 05', 'CEO, Kế toán', '05/12', 'ok|Đã gửi'],
                ['Tồn kho', 'Thứ Sáu', 'Kho, CEO', '05/12', 'info|Lên lịch'],
            ],
        ],
    ],
    'ung-dung' => [
        'title' => 'Ứng dụng', 'icon' => 'apps', 'type' => 'apps',
        'desc'  => 'Tất cả phân hệ của KING ALAN AI OS.',
    ],
    'danh-ba' => [
        'title' => 'Danh bạ', 'icon' => 'contacts',
        'desc'  => 'Danh bạ nhân sự, đối tác và nhà cung cấp.',
        'actions' => ['Thêm liên hệ'],
        'stats' => [
            ['Nhân sự', '42', '', 'flat'], ['Đối tác', '186', 'đại lý & NPP', 'flat'],
            ['Nhà cung cấp', '24', '', 'flat'], ['KOL/KOC', '148', '', 'flat'],
        ],
        'table' => [
            'title' => 'Ban điều hành & trưởng phòng',
            'cols'  => ['Họ tên', 'Chức vụ', 'Phòng ban', 'Điện thoại', 'Trạng thái'],
            'rows'  => [
                ['Nguyễn Bảo Hoàng', 'Tổng Giám đốc', 'Ban Giám đốc', '09xx xxx xxx', 'ok|Trực tuyến'],
                ['Đỗ Thanh Tùng', 'Trưởng phòng', 'Kinh doanh', '09xx xxx xxx', 'ok|Trực tuyến'],
                ['Nguyễn Gia Huy', 'Trưởng phòng', 'Marketing', '09xx xxx xxx', 'info|Đang họp'],
                ['Lê Thu Hà', 'Trưởng nhóm', 'KOL/KOC', '09xx xxx xxx', 'ok|Trực tuyến'],
                ['Hoàng Mai Linh', 'Trưởng phòng', 'TMĐT', '09xx xxx xxx', 'warn|Vắng mặt'],
                ['Phạm Quốc Bảo', 'Kế toán trưởng', 'Tài chính - Kế toán', '09xx xxx xxx', 'ok|Trực tuyến'],
            ],
        ],
    ],
    'lich-lam-viec' => [
        'title' => 'Lịch làm việc', 'icon' => 'calendar', 'type' => 'calendar',
        'desc'  => 'Lịch họp, sự kiện và lịch cá nhân.',
        'actions' => ['Tạo lịch'],
    ],
    'ka-ket-noi' => [
        'title' => 'KA Kết nối', 'icon' => 'link',
        'desc'  => 'Trung tâm kết nối: đối tác, sàn TMĐT, ngân hàng, mạng xã hội và AI.',
        'links' => ['Kết nối Shopee' => 'shopee', 'Kết nối TikTok Shop' => 'tiktok'],
        'stats' => [
            ['Đã kết nối', '0', 'bản đầu tiên', 'flat'], ['Sẵn sàng kết nối', '8', '', 'flat'],
            ['Đối tác trên KA Kết nối', '186', '', 'flat'], ['Yêu cầu hợp tác mới', '4', '', 'up'],
        ],
        'table' => [
            'title' => 'Kết nối dữ liệu',
            'cols'  => ['Dịch vụ', 'Dùng cho', 'Trạng thái'],
            'rows'  => [
                ['TikTok Shop', 'Đồng bộ đơn hàng, KOC, livestream', 'warn|Chưa kết nối'],
                ['Shopee / Lazada', 'Đồng bộ đơn hàng và tồn kho', 'warn|Chưa kết nối'],
                ['Facebook / Zalo OA', 'Tin nhắn khách hàng, quảng cáo', 'warn|Chưa kết nối'],
                ['Ngân hàng', 'Đối soát thu chi tự động', 'warn|Chưa kết nối'],
                ['Google Workspace', 'Lịch, email, tài liệu', 'warn|Chưa kết nối'],
                ['KA AI (mô hình AI)', 'Trợ lý điều hành', 'warn|Chưa kết nối'],
            ],
        ],
    ],
    'phe-duyet' => [
        'title' => 'Phê duyệt', 'icon' => 'shield',
        'desc'  => 'Các đề xuất đang chờ bạn duyệt.',
        'stats' => [
            ['Chờ tôi duyệt', '6', '2 khẩn', 'flat'], ['Đã duyệt tuần này', '23', '', 'up'],
            ['Từ chối', '2', '', 'flat'], ['Thời gian duyệt TB', '3,2 giờ', '-1 giờ', 'down-good'],
        ],
        'table' => [
            'title' => 'Đề xuất chờ duyệt',
            'cols'  => ['Đề xuất', 'Người gửi', 'Giá trị', 'Gửi lúc', 'Mức độ'],
            'rows'  => [
                ['Ngân sách quảng cáo Tết Q.P', 'Nguyễn Gia Huy', '350.000.000đ', '08:12 hôm nay', 'bad|Khẩn'],
                ['Thanh toán nguyên liệu serum', 'Phạm Quốc Bảo', '412.500.000đ', 'Hôm qua', 'bad|Khẩn'],
                ['Tuyển 3 nhân sự livestream', 'Lê Thu Hà', '-', 'Hôm qua', 'info|Thường'],
                ['Chính sách chiết khấu đại lý 2027', 'Đỗ Thanh Tùng', '-', '07/12', 'info|Thường'],
                ['Nghỉ phép 3 ngày', 'Hoàng Mai Linh', '-', '07/12', 'info|Thường'],
            ],
        ],
    ],
    'thong-bao' => [
        'title' => 'Thông báo', 'icon' => 'bell', 'type' => 'notifications',
        'desc'  => 'Tất cả thông báo của bạn.',
    ],
    'ho-tro' => [
        'title' => 'Hỗ trợ', 'icon' => 'headset',
        'desc'  => 'Hướng dẫn sử dụng và liên hệ bộ phận hỗ trợ.',
        'table' => [
            'title' => 'Câu hỏi thường gặp',
            'cols'  => ['Câu hỏi', 'Trả lời'],
            'rows'  => [
                ['Di chuyển trong văn phòng ảo thế nào?', 'Nhấp vào sàn để nhân vật của bạn đi tới. Kéo chuột để xoay góc nhìn, cuộn chuột để phóng to/thu nhỏ.'],
                ['Vào một phòng ban?', 'Nhấp vào phòng hoặc nhãn tên phòng, sau đó bấm "Vào phòng".'],
                ['Trò chuyện với đồng nghiệp?', 'Nhấp vào nhân vật trong văn phòng hoặc mở Chat nội bộ ở thanh dưới.'],
                ['Đổi mật khẩu?', 'Bấm tên của bạn ở góc phải trên cùng, chọn "Đổi mật khẩu" (hoặc Cài đặt hệ thống → Đổi mật khẩu).'],
            ],
        ],
    ],
    'thuong-hieu' => [
        'title' => 'Thương hiệu & Sản phẩm', 'icon' => 'package',
        'desc'  => 'Danh mục thương hiệu, sản phẩm (SKU), phát triển và vòng đời sản phẩm.',
    ],
    'quan-tri-chien-luoc' => [
        'title' => 'Quản trị chiến lược', 'icon' => 'target',
        'desc'  => 'Bản đồ chiến lược, mục tiêu năm và tiến độ kế hoạch của tập đoàn.',
        'stats' => [
            ['Mục tiêu doanh thu 2026', '128 tỷ', 'đã đạt 78%', 'up'],
            ['Mục tiêu chiến lược', '12', '9 đúng tiến độ', 'flat'],
            ['Sáng kiến đang chạy', '24', '+4 trong quý', 'up'],
            ['KPI cần chú ý', '3', 'dưới 60% kế hoạch', 'down'],
        ],
        'table' => [
            'title' => 'Mục tiêu chiến lược',
            'cols'  => ['Mục tiêu', 'Phụ trách', 'Tiến độ', 'Trạng thái'],
            'rows'  => [
                ['Doanh thu 128 tỷ', 'CEO', '78%', 'ok|Đúng tiến độ'],
                ['Mở rộng NPP 63 tỉnh', 'Kinh doanh', '75%', 'ok|Đúng tiến độ'],
                ['Ra mắt 4 sản phẩm mới', 'R&D', '60%', 'warn|Cần chú ý'],
            ],
        ],
    ],
    'thu-ky-ceo' => [
        'title' => 'Thư ký CEO', 'icon' => 'idcard',
        'desc'  => 'Lịch làm việc, việc cần duyệt, ghi chú và nhắc việc của CEO.',
        'table' => [
            'title' => 'Lịch hôm nay',
            'cols'  => ['Giờ', 'Nội dung', 'Địa điểm', 'Loại'],
            'rows'  => [
                ['08:00', 'Lễ chào cờ đầu tuần', 'Sảnh chính', 'gold|Sự kiện'],
                ['09:00', 'Họp Ban Giám đốc', 'Phòng họp', 'info|Cuộc họp'],
                ['13:30', 'Review dự án Q.P', 'Phòng CEO', 'info|Công việc'],
                ['15:00', 'Đào tạo: Ứng dụng KA AI', 'Online', 'ok|Đào tạo'],
            ],
        ],
    ],
    'khu-thu-gian' => [
        'title' => 'Khu thư giãn', 'icon' => 'gamepad',
        'desc'  => 'KA Game Center: trò chơi, thử thách và bảng xếp hạng KA COIN của nhân viên.',
        'table' => [
            'title' => 'Bảng xếp hạng KA COIN',
            'cols'  => ['Hạng', 'Nhân viên', 'Phòng ban', 'KA COIN'],
            'rows'  => [
                ['1', 'Nguyễn Gia Huy', 'Marketing', 'gold|12.450'],
                ['2', 'Trần Thu Hà', 'TMĐT', '10.980'],
                ['3', 'Lê Minh Khang', 'Kinh doanh', '9.760'],
            ],
        ],
    ],
    'noi-dung' => [
        'title' => 'Nội dung & Truyền thông', 'icon' => 'video',
        'desc'  => 'Ý tưởng, kịch bản, sản xuất video, lịch đăng và hiệu quả nội dung (phòng Media).',
        'actions' => ['Thêm ý tưởng'],
        'stats' => [
            ['Nội dung trong tháng', '86', '+12 so với tháng trước', 'up'],
            ['Đang sản xuất', '14', 'quay / dựng', 'flat'],
            ['Chờ duyệt', '6', 'trước khi đăng', 'flat'],
            ['Lượt xem 30 ngày', '2,4 triệu', '+18%', 'up'],
        ],
        'table' => [
            'title' => 'Lịch đăng tuần này',
            'cols'  => ['Nội dung', 'Thương hiệu', 'Kênh', 'Ngày đăng', 'Trạng thái'],
            'rows'  => [
                ['Review serum Q.P mùa Tết', 'Q.P Cosmétique', 'TikTok', 'Thứ Ba', 'ok|Đã dựng xong'],
                ['Công thức granola buổi sáng', 'ALAN Farm', 'Facebook, Reels', 'Thứ Tư', 'info|Đang dựng'],
                ['Hậu trường livestream 12.12', 'KINGALAN', 'TikTok', 'Thứ Năm', 'warn|Chờ duyệt'],
                ['Unbox combo quà Tết', 'Q.P Cosmétique', 'Shopee Video', 'Thứ Bảy', 'info|Lên kịch bản'],
            ],
        ],
        'side' => ['title' => 'Ý tưởng mới', 'items' => [
            ['Series "1 phút skincare" 10 tập', 'Media · chờ CEO duyệt'],
            ['Video chibi văn hoá KINGALAN', 'Media + Design'],
            ['Trend âm thanh Tết 2027', 'Digital Marketing gợi ý'],
        ]],
    ],

    // Báo cáo và phân hệ giai đoạn 2: chỉ có số liệu thật (Live.php); chưa nối được CSDL thì trang báo rõ, không có số mẫu.
    'bao-cao-quang-cao' => ['title' => 'Báo cáo ROAS, CPA, CTR', 'icon' => 'chart', 'desc' => 'Hiệu quả chi tiêu quảng cáo theo kênh và từng chiến dịch.', 'stats' => [], 'table' => null, 'side' => null],
    'hoa-hong' => ['title' => 'Hoa hồng affiliate', 'icon' => 'coins', 'desc' => 'Hoa hồng phải trả, đã trả và còn nợ cho từng KOL/KOC.', 'stats' => [], 'table' => null, 'side' => null],
    'hieu-qua-video' => ['title' => 'Hiệu quả video', 'icon' => 'video', 'desc' => 'Lượt xem, tương tác, đơn hàng và doanh thu của nội dung đã đăng.', 'stats' => [], 'table' => null, 'side' => null],
    'tin-nhan-kh' => ['title' => 'Tin nhắn khách hàng', 'icon' => 'chat', 'desc' => 'Tin nhắn khách từ TikTok Shop, Shopee, Facebook: xem và trả lời ngay trong CRM.', 'stats' => [], 'table' => null, 'side' => null],
    'cskh' => ['title' => 'Chăm sóc khách hàng', 'icon' => 'headset', 'desc' => 'Tiếp nhận và xử lý hỏi đáp, khiếu nại, đổi trả, đánh giá xấu từ mọi kênh bán.', 'stats' => [], 'table' => null, 'side' => null],
    'tu-dong-hoa' => ['title' => 'Tự động hoá', 'icon' => 'zap', 'desc' => 'Các quy tắc hệ thống tự làm khi dữ liệu thay đổi, và số lần đã chạy.', 'stats' => [], 'table' => null, 'side' => null],
    'huong-dan' => ['title' => 'Hướng dẫn sử dụng', 'icon' => 'help', 'desc' => 'Cách dùng từng phân hệ.', 'stats' => [], 'table' => null, 'side' => null],
];

<?php
declare(strict_types=1);

/*
 * Thông tin các trang module: tiêu đề, biểu tượng, mô tả, kiểu trang.
 * Không còn dữ liệu mẫu: số liệu, bảng, danh sách do Live.php lấy từ CSDL thật.
 * Khi CSDL chưa kết nối, trang hiện trạng thái trống (không hiện số minh hoạ).
 */
return [
    'tong-quan' => [
        'title' => 'Tổng quan', 'icon' => 'home',
        'desc'  => 'Bức tranh toàn tập đoàn hôm nay: doanh thu, đơn hàng, công việc và nhân sự.',
    ],
    'ka-ai' => [
        'title' => 'AI AGENT KA', 'icon' => 'brain', 'type' => 'ai',
        'desc'  => '14 AI Agent tự chạy theo chuỗi mỗi sáng (có Agent Tăng trưởng Q.P giao việc CEO hằng ngày), tự lấy dữ liệu CRM + sàn + Google, chốt kết luận cho CEO: báo cáo CEO, đối thủ, giá & khuyến mãi, quảng cáo, trả lời khách, khách cũ, đánh giá, nội dung SEO, livestream & KOC, tồn kho.',
    ],
    'chat' => [
        'title' => 'Chat & Giao tiếp', 'icon' => 'chat', 'type' => 'chat',
        'desc'  => 'Trò chuyện nội bộ theo phòng ban, dự án và tin nhắn riêng.',
    ],
    'du-an' => [
        'title' => 'Quản lý dự án', 'icon' => 'layers',
        'desc'  => 'Theo dõi tiến độ các dự án của tập đoàn và từng thương hiệu.',
    ],
    'cong-viec' => [
        'title' => 'Công việc', 'icon' => 'tasks',
        'desc'  => 'Việc của tôi và của các phòng ban, sắp theo hạn chót.',
    ],
    'giao-viec' => [
        'title' => 'Giao việc', 'icon' => 'assign', 'type' => 'assign',
        'desc'  => 'Giao việc nhanh cho nhân sự hoặc phòng ban, kèm hạn và mức ưu tiên.',
    ],
    'kinh-doanh' => [
        'title' => 'Kinh doanh Offline', 'icon' => 'trending',
        'desc'  => 'Nhà phân phối, chuỗi siêu thị / bán lẻ, đại lý và đơn hàng sỉ.',
    ],
    'ncc-trung' => [
        'title' => 'Nhà cung cấp trùng', 'icon' => 'store',
        'desc'  => 'Tìm nhà cung cấp trùng số điện thoại / trùng tên và gộp làm một, giữ đủ đơn mua, phiếu kho, công nợ.',
    ],
    'sp-trung' => [
        'title' => 'Sản phẩm trùng mã', 'icon' => 'package',
        'desc'  => 'Tìm sản phẩm trùng Mã SKU / SKU TikTok / SKU Shopee và gộp làm một, giữ đủ phiếu kho, đơn bán, đơn mua.',
    ],
    'khach-trung' => [
        'title' => 'Khách hàng trùng', 'icon' => 'users',
        'desc'  => 'Tìm khách trùng số điện thoại / trùng tên và gộp làm một, giữ đủ đơn hàng, cơ hội, công nợ.',
    ],
    'chuyen-kho' => [
        'title' => 'Chuyển kho', 'icon' => 'package',
        'desc'  => 'Chuyển hàng giữa các kho: tự tạo phiếu xuất ở kho đi và phiếu nhập ở kho nhận.',
    ],
    'kiem-ke' => [
        'title' => 'Kiểm kê kho', 'icon' => 'package',
        'desc'  => 'Nhập số đếm thực tế, CRM tự so với tồn hệ thống và tạo phiếu điều chỉnh chênh lệch.',
    ],
    'cham-cong' => [
        'title' => 'Chấm công', 'icon' => 'clock',
        'desc'  => 'Bấm vào ca / ra ca trên CRM, tự tính đi trễ, về sớm, ngày công, giờ làm theo tháng; quản lý sửa giờ có lý do.',
    ],
    'bang-luong' => [
        'title' => 'Bảng lương', 'icon' => 'wallet',
        'desc'  => 'Lương tháng tự tính từ lương cơ bản, ngày công chấm công, hoa hồng bán hàng, phụ cấp, thưởng, phạt trễ; chốt lương tạo phiếu chi.',
    ],
    'bang-diem' => [
        'title' => 'Bảng điểm tuần', 'icon' => 'trophy',
        'desc'  => 'Điểm nhân viên theo tuần tự tính từ công việc, điểm danh, giờ live và thao tác CRM.',
    ],
    'phong-live' => [
        'title' => 'Phòng Live', 'icon' => 'video',
        'desc'  => 'Bắt đầu / kết thúc phiên live, lịch đăng ký ca, đơn và doanh thu sàn tự tính theo giờ live, thu nhập người live, quy định và vi phạm.',
    ],
    'studio-live' => [
        'title' => 'Studio Live KA', 'icon' => 'video',
        'desc'  => 'Team live: khung giờ vàng từ đơn thật, lịch ca, nhân sự, KPI và nhật ký từng phiên live.',
    ],
    'marketing' => [
        'title' => 'Marketing & Quảng cáo', 'icon' => 'megaphone',
        'desc'  => 'Chiến dịch, ngân sách quảng cáo và hiệu quả theo kênh.',
    ],
    'kol-koc' => [
        'title' => 'MCN/KOL/KOC & Affiliate', 'icon' => 'users',
        'desc'  => 'Quản lý đội ngũ KOL/KOC, lịch livestream và hoa hồng affiliate.',
    ],
    'tmdt' => [
        'title' => 'Thương mại điện tử', 'icon' => 'cart',
        'desc'  => 'Đơn hàng và vận hành trên Shopee, TikTok Shop, Lazada và website.',
        'links' => ['Shopee (dữ liệu thật)' => 'shopee', 'TikTok Shop (dữ liệu thật)' => 'tiktok'],
    ],
    'tai-chinh' => [
        'title' => 'Tài chính & Kế toán', 'icon' => 'wallet',
        'desc'  => 'Dòng tiền, thu chi, công nợ và báo cáo tài chính.',
    ],
    'nhan-su' => [
        'title' => 'Nhân sự & KPI', 'icon' => 'idcard',
        'desc'  => 'Hồ sơ nhân sự, chấm công, tuyển dụng và KPI từng phòng ban.',
    ],
    'kho' => [
        'title' => 'Kho & Cung ứng', 'icon' => 'package',
        'desc'  => 'Tồn kho, nhập xuất và nhà cung cấp.',
    ],
    'tri-thuc' => [
        'title' => 'Kho tri thức', 'icon' => 'book',
        'desc'  => 'Quy trình, tài liệu đào tạo, chính sách và kiến thức sản phẩm.',
    ],
    'cai-dat' => [
        'title' => 'Cài đặt hệ thống', 'icon' => 'settings',
        'desc'  => 'Tài khoản, phân quyền, phòng ban, thương hiệu và kết nối.',
    ],
    'bao-mat' => [
        'title' => 'Trung tâm bảo mật', 'icon' => 'shield',
        'desc'  => 'Xác nhận máy lạ đăng nhập, kho mật khẩu tài khoản sàn và kênh live (mã hoá), cảnh báo bảo mật.',
    ],
    'bao-cao' => [
        'title' => 'Báo cáo', 'icon' => 'chart',
        'desc'  => 'Báo cáo nhanh doanh thu, chi phí, KPI và vận hành.',
    ],
    'ung-dung' => [
        'title' => 'Ứng dụng', 'icon' => 'apps', 'type' => 'apps',
        'desc'  => 'Tất cả phân hệ của KING ALAN AI OS.',
    ],
    'danh-ba' => [
        'title' => 'Danh bạ', 'icon' => 'contacts',
        'desc'  => 'Danh bạ nhân sự, đối tác và nhà cung cấp.',
    ],
    'lich-lam-viec' => [
        'title' => 'Lịch làm việc', 'icon' => 'calendar', 'type' => 'calendar',
        'desc'  => 'Lịch họp, sự kiện và lịch cá nhân.',
    ],
    'ka-ket-noi' => [
        'title' => 'KA Kết nối', 'icon' => 'link',
        'desc'  => 'Trung tâm kết nối: đối tác, sàn TMĐT, ngân hàng, mạng xã hội và AI.',
        'links' => ['Kết nối Shopee' => 'shopee', 'Kết nối TikTok Shop' => 'tiktok'],
    ],
    'phe-duyet' => [
        'title' => 'Phê duyệt', 'icon' => 'shield',
        'desc'  => 'Các đề xuất đang chờ bạn duyệt.',
    ],
    'thong-bao' => [
        'title' => 'Thông báo', 'icon' => 'bell', 'type' => 'notifications',
        'desc'  => 'Tất cả thông báo của bạn.',
    ],
    'ho-tro' => [
        'title' => 'Hỗ trợ', 'icon' => 'headset',
        'desc'  => 'Hướng dẫn sử dụng và liên hệ bộ phận hỗ trợ.',
    ],
    'thuong-hieu' => [
        'title' => 'Thương hiệu & Sản phẩm', 'icon' => 'package',
        'desc'  => 'Danh mục thương hiệu, sản phẩm (SKU), phát triển và vòng đời sản phẩm.',
    ],
    'quan-tri-chien-luoc' => [
        'title' => 'Quản trị chiến lược', 'icon' => 'target',
        'desc'  => 'Bản đồ chiến lược, mục tiêu năm và tiến độ kế hoạch của tập đoàn.',
    ],
    'thu-ky-ceo' => [
        'title' => 'Thư ký CEO', 'icon' => 'idcard',
        'desc'  => 'Lịch làm việc, việc cần duyệt, ghi chú và nhắc việc của CEO.',
    ],
    'khu-thu-gian' => [
        'title' => 'Khu thư giãn', 'icon' => 'gamepad',
        'desc'  => 'KA Game Center: trò chơi, thử thách và bảng xếp hạng KA COIN của nhân viên.',
    ],
    'noi-dung' => [
        'title' => 'Nội dung & Truyền thông', 'icon' => 'video',
        'desc'  => 'Ý tưởng, kịch bản, sản xuất video, lịch đăng và hiệu quả nội dung (phòng Media).',
    ],
    'bao-cao-quang-cao' => [
        'title' => 'Báo cáo ROAS, CPA, CTR', 'icon' => 'chart',
        'desc'  => 'Hiệu quả chi tiêu quảng cáo theo kênh và từng chiến dịch.',
    ],
    'hoa-hong' => [
        'title' => 'Hoa hồng affiliate', 'icon' => 'coins',
        'desc'  => 'Hoa hồng phải trả, đã trả và còn nợ cho từng KOL/KOC.',
    ],
    'may-noi-dung' => [
        'title' => 'Bộ não nội dung (tự động)', 'icon' => 'bulb',
        'desc'  => 'Một câu lệnh: AI viết kịch bản video AI, tự tạo dự án + giao việc, lên lịch và tự đăng Fanpage, soạn trả lời bình luận, bài cho hội nhóm.',
    ],
    'dung-video' => [
        'title' => 'Dựng video (KA Video Editor)', 'icon' => 'video',
        'desc'  => 'Trình dựng video ngay trên CRM: cắt ghép, chữ, phụ đề, sticker, bộ lọc, nhạc, lồng tiếng, chuyển cảnh, xuất MP4.',
    ],
    'hieu-qua-video' => [
        'title' => 'Hiệu quả video', 'icon' => 'video',
        'desc'  => 'Lượt xem, tương tác, đơn hàng và doanh thu của nội dung đã đăng.',
    ],
    'tin-nhan-kh' => [
        'title' => 'Tin nhắn khách hàng', 'icon' => 'chat',
        'desc'  => 'Tin nhắn khách từ TikTok Shop, Shopee, Facebook: xem và trả lời ngay trong CRM.',
    ],
    'cskh' => [
        'title' => 'Chăm sóc khách hàng', 'icon' => 'headset',
        'desc'  => 'Tiếp nhận và xử lý hỏi đáp, khiếu nại, đổi trả, đánh giá xấu từ mọi kênh bán.',
    ],
    'tu-dong-hoa' => [
        'title' => 'Tự động hoá', 'icon' => 'zap',
        'desc'  => 'Các quy tắc hệ thống tự làm khi dữ liệu thay đổi, và số lần đã chạy.',
    ],
    'huong-dan' => [
        'title' => 'Hướng dẫn sử dụng', 'icon' => 'help',
        'desc'  => 'Cách dùng từng phân hệ.',
    ],
];

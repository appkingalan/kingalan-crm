<?php
declare(strict_types=1);

/**
 * Công cụ để KA AI tự tra số liệu thật trong CRM (tool use của Claude).
 * Mọi công cụ kiểm tra quyền của NGƯỜI ĐANG HỎI (Perm) trước khi đọc dữ liệu, giống hệt khi họ mở trang đó.
 * Kết quả trả về dạng JSON gọn; lỗi / không có quyền trả thông báo rõ để KA AI nói lại cho người hỏi.
 */
final class AiTools
{
    /** Dữ liệu tối đa trả về cho mỗi lần gọi (ký tự) để không làm phình hội thoại. */
    private const MAX_OUT = 14000;

    /** Định nghĩa công cụ gửi cho Claude (thứ tự cố định để tận dụng prompt cache). */
    public static function defs(): array
    {
        $date = ['type' => 'string', 'description' => 'Ngày dạng YYYY-MM-DD (giờ Việt Nam).'];
        $entities = array_keys(Records::defs());
        $entityDesc = implode('; ', array_map(static fn ($k) => $k . ' = ' . Records::def($k)['title'], $entities));
        return [
            [
                'name' => 'doanh_thu_san',
                'description' => 'Kết quả kinh doanh TMĐT (TikTok Shop, Shopee) và đơn tay (đại lý/sỉ) trong một khoảng ngày: số đơn, doanh thu tổng (khách trả), tiền về ví, phí sàn, chi phí quảng cáo, giá vốn, VAT, lãi. Đúng số của trang Tổng quan / Báo cáo doanh thu. Dùng cho mọi câu hỏi doanh thu, đơn hàng, lãi, chi phí quảng cáo theo kỳ (hôm nay, tuần, tháng, khoảng ngày).',
                'inputSchema' => ['type' => 'object', 'properties' => ['tu_ngay' => $date, 'den_ngay' => $date], 'required' => ['tu_ngay', 'den_ngay']],
            ],
            [
                'name' => 'doanh_thu_live',
                'description' => 'Doanh thu bán qua LIVE trên TikTok Shop trong khoảng ngày: (1) từng phiên LIVE của tài khoản chính thức/marketing của shop (GMV, đơn, người xem, theo tài khoản; kênh chính = GMV lớn nhất), (2) GMV Max LIVE (chi QC, doanh thu TikTok báo, ROI), (3) Phòng Live CRM: ai đang live, theo từng người live (giờ, đơn, doanh thu/giờ, thu nhập), vi phạm + tiền phạt, số ca đã đăng ký, khung giờ ca, (4) KOL/KOC bán qua LIVE vs video vs thẻ sản phẩm (affiliate), cùng tổng doanh thu và tiền về ví của cả shop để so tỷ trọng. Dùng cho mọi câu hỏi về doanh thu live, phiên live, kênh live.',
                'inputSchema' => ['type' => 'object', 'properties' => ['tu_ngay' => $date, 'den_ngay' => $date], 'required' => ['tu_ngay', 'den_ngay']],
            ],
            [
                'name' => 'ban_hang_trong_ngay',
                'description' => 'Bảng bán hàng trực tiếp của một ngày: doanh thu và số đơn so với hôm trước cùng giờ, theo từng giờ, xếp hạng shop và top SKU bán chạy trong ngày, 7 ngày gần nhất.',
                'inputSchema' => ['type' => 'object', 'properties' => ['ngay' => $date], 'required' => ['ngay']],
            ],
            [
                'name' => 'san_pham_ban_chay',
                'description' => 'Xếp hạng SKU bán chạy trên các sàn trong khoảng ngày: số lượng, doanh thu, giá vốn, kênh bán.',
                'inputSchema' => ['type' => 'object', 'properties' => ['tu_ngay' => $date, 'den_ngay' => $date,
                    'so_luong' => ['type' => 'integer', 'description' => 'Số SKU muốn xem (mặc định 15, tối đa 50).']], 'required' => ['tu_ngay', 'den_ngay']],
            ],
            [
                'name' => 'tra_cuu_du_lieu',
                'description' => 'Tìm và liệt kê bản ghi trong một phân hệ dữ liệu của CRM (sản phẩm + giá + tồn kho, khách hàng/NPP, đơn hàng tay, công việc, dự án, lịch, phê duyệt, nhân sự, KPI, thu chi, chiến dịch, KOL, nội dung, tài liệu, mục tiêu, ý tưởng, ca CSKH...). Các loại: ' . $entityDesc . '.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'loai' => ['type' => 'string', 'enum' => $entities, 'description' => 'Phân hệ dữ liệu.'],
                    'tu_khoa' => ['type' => 'string', 'description' => 'Từ khoá tìm (tên, mã, nội dung). Để trống = mới nhất / theo thứ tự mặc định.'],
                    'loc' => ['type' => 'object', 'description' => 'Lọc chính xác theo cột, ví dụ {"status":"Đang bán","brand":"Q.P Cosmétique"}.', 'additionalProperties' => ['type' => 'string']],
                    'so_dong' => ['type' => 'integer', 'description' => 'Số dòng (mặc định 20, tối đa 100).'],
                    'qua_han' => ['type' => 'boolean', 'description' => 'Chỉ mục đã quá hạn chưa xong (công việc, dự án, mục tiêu, yêu cầu thiết kế, nội dung quá lịch đăng, phiếu CSKH, cơ hội quá ngày chốt, đơn hàng / đơn mua quá ngày hẹn giao).'],
                    'cua_toi' => ['type' => 'boolean', 'description' => 'Chỉ mục của người đang hỏi (người được giao / phụ trách).'],
                ], 'required' => ['loai']],
            ],
            [
                'name' => 'thong_ke_du_lieu',
                'description' => 'Đếm / cộng tổng bản ghi của một phân hệ theo nhóm, ví dụ đếm công việc theo trạng thái, tổng tiền đơn hàng tay theo kênh, tổng chi theo hạng mục. Có thể lọc theo ngày tạo bản ghi.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'loai' => ['type' => 'string', 'enum' => $entities],
                    'nhom_theo' => ['type' => 'string', 'description' => 'Tên cột để nhóm (vd status, brand, kind, channel, assignee). Để trống = đếm tổng.'],
                    'cot_tong' => ['type' => 'string', 'description' => 'Cột số/tiền để cộng tổng (vd total, amount, budget). Không bắt buộc.'],
                    'tu_ngay' => $date, 'den_ngay' => $date,
                ], 'required' => ['loai']],
            ],
            [
                'name' => 'kol_affiliate',
                'description' => 'Kết quả TikTok Shop Affiliate (KOL/KOC) trong khoảng ngày: số creator, đơn, GMV, hoa hồng, video, live và bảng xếp hạng creator.',
                'inputSchema' => ['type' => 'object', 'properties' => ['tu_ngay' => $date, 'den_ngay' => $date,
                    'so_luong' => ['type' => 'integer', 'description' => 'Số creator trong bảng xếp hạng (mặc định 10).']], 'required' => ['tu_ngay', 'den_ngay']],
            ],
            [
                'name' => 'hop_thu_khach_hang',
                'description' => 'Tình trạng hộp thư tin nhắn khách hàng TikTok Shop, Shopee, Facebook: số hội thoại, chưa đọc, chưa trả lời, hôm nay; các tài khoản đã kết nối và lỗi đồng bộ.',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'name' => 'tim_tai_lieu',
                'description' => 'Đọc tài liệu trong Kho tri thức (bộ tri thức công ty, quy trình SOP, chính sách, giá/chiết khấu nội bộ, sản phẩm, nhân sự, kịch bản bán hàng, thương hiệu...). Dùng cho mọi câu hỏi về thông tin nội bộ King Alan / Q.P / ALAN Farm. Không khớp từ khoá thì trả mục lục để chọn id.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'tu_khoa' => ['type' => 'string', 'description' => 'Từ khoá ngắn (VD: "chiết khấu đại lý", "Q.P", "quy trình chốt đơn")'],
                    'id' => ['type' => 'integer', 'description' => 'Đọc trọn một tài liệu theo id (lấy từ kết quả tìm hoặc mục lục)'],
                ]],
            ],
            // ---------------- AI Agent: hành động trong CRM (đúng quyền người yêu cầu, ghi nhật ký, xoá được qua Thùng rác)
            [
                'name' => 'tao_cong_viec',
                'description' => 'HÀNH ĐỘNG: tạo / giao một công việc trong CRM (người được giao nhận thông báo). Dùng khi người dùng yêu cầu giao việc, nhắc việc, tạo task.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'tieu_de' => ['type' => 'string'],
                    'giao_cho' => ['type' => 'string', 'description' => 'Tên đăng nhập hoặc họ tên người nhận; bỏ trống = chính người yêu cầu'],
                    'han' => ['type' => 'string', 'description' => 'Hạn hoàn thành YYYY-MM-DD HH:MM (giờ Việt Nam)'],
                    'uu_tien' => ['type' => 'string', 'enum' => ['Thấp', 'Bình thường', 'Cao', 'Khẩn cấp']],
                    'mo_ta' => ['type' => 'string', 'description' => 'Mô tả, kết quả cần đạt'],
                ], 'required' => ['tieu_de']],
            ],
            [
                'name' => 'cap_nhat_cong_viec',
                'description' => 'HÀNH ĐỘNG: cập nhật trạng thái / tiến độ / hạn của một công việc theo id (lấy id bằng tra_cuu_du_lieu loai=tasks).',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'id' => ['type' => 'integer'],
                    'trang_thai' => ['type' => 'string', 'enum' => ['Cần làm', 'Đang làm', 'Chờ duyệt', 'Hoàn thành', 'Tạm dừng']],
                    'tien_do' => ['type' => 'integer', 'description' => '0-100'],
                    'han' => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM'],
                ], 'required' => ['id']],
            ],
            [
                'name' => 'hen_lien_he_khach',
                'description' => 'HÀNH ĐỘNG: đặt / đổi / xoá ngày "Hẹn liên hệ lại" của một khách (tới ngày CRM nhắc nhân viên phụ trách). VD "hẹn gọi lại anh Nam thứ 6", "xoá hẹn khách 0905...". Tìm khách theo tên hoặc SĐT; phải khớp đúng 1 khách.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'khach' => ['type' => 'string', 'description' => 'Tên hoặc số điện thoại khách'],
                    'ngay' => ['type' => 'string', 'description' => 'YYYY-MM-DD (từ hôm nay trở đi); để trống để xoá hẹn'],
                ], 'required' => ['khach']],
            ],
            [
                'name' => 'tao_lich',
                'description' => 'HÀNH ĐỘNG: đặt lịch họp / sự kiện / livestream / đào tạo trong Lịch làm việc.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'noi_dung' => ['type' => 'string'],
                    'bat_dau' => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM'],
                    'ket_thuc' => ['type' => 'string', 'description' => 'YYYY-MM-DD HH:MM'],
                    'dia_diem' => ['type' => 'string'],
                    'loai' => ['type' => 'string', 'enum' => ['Họp', 'Gặp đối tác', 'Sự kiện', 'Livestream', 'Đào tạo', 'Cá nhân', 'Khác']],
                    'nguoi_tham_du' => ['type' => 'string'],
                    'ghi_chu' => ['type' => 'string'],
                ], 'required' => ['noi_dung', 'bat_dau']],
            ],
            [
                'name' => 'tao_tai_lieu',
                'description' => 'HÀNH ĐỘNG: lưu một tài liệu / quy trình / biên bản / nội dung đã soạn vào Kho tri thức.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'tieu_de' => ['type' => 'string'],
                    'noi_dung' => ['type' => 'string'],
                    'danh_muc' => ['type' => 'string', 'enum' => ['Quy trình (SOP)', 'Chính sách', 'Sản phẩm', 'Đào tạo', 'Mẫu biểu', 'Kịch bản bán hàng', 'Thương hiệu', 'Kế hoạch dự án', 'Khác']],
                ], 'required' => ['tieu_de', 'noi_dung']],
            ],
            [
                'name' => 'tinh_hinh_van_hanh',
                'description' => 'Việc cần xử lý hôm nay do CRM tự phát hiện (chỉ quản lý): đề xuất chờ duyệt, khách nhắn chưa trả lời, CSKH/hỗ trợ quá hạn, đơn treo, công nợ quá hạn, phải trả NCC, đơn mua trễ, hàng sắp hết hạn, nghỉ phép, thử việc, KPI chậm, sinh nhật..., kèm dự báo dòng tiền 14 ngày (tồn quỹ + khách đến hạn trả - phải trả NCC) và ngân sách chi sắp/đã vượt. Dùng cho câu hỏi "hôm nay có gì cần xử lý", "tình hình vận hành", "có gì gấp", "điểm nghẽn".',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'name' => 'cong_no',
                'description' => 'Công nợ (quản lý / tài chính): khách còn nợ nhiều nhất theo tuổi nợ (0-30, 31-60, 61-90, >90 ngày), khách nợ quá hạn thanh toán hoặc vượt hạn mức, tiền phải trả nhà cung cấp (quá hạn, 7 ngày tới) và dự báo dòng tiền 14 ngày. đơn chờ xuất hoá đơn VAT. Dùng cho câu hỏi "khách nào nợ nhiều", "nợ quá hạn", "phải thu / phải trả bao nhiêu", "sắp phải trả NCC", "còn đơn nào chưa xuất hoá đơn".',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'name' => 'khuyen_mai',
                'description' => 'Chương trình khuyến mãi đang chạy hôm nay (đơn sỉ / offline): ưu đãi, điều kiện (đơn tối thiểu, loại khách), hạn, số đơn đã dùng, doanh số. Dùng cho câu hỏi "đang có khuyến mãi gì", "ưu đãi cho đại lý".',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'name' => 'gia_ban',
                'description' => 'Giá bán sản phẩm theo chính sách giá từng loại khách (Khách lẻ, Đại lý, Nhà phân phối, Spa...): giá lẻ, giá sỉ, giá sau chiết khấu theo loại khách. Không có giá vốn. Dùng cho câu hỏi "giá đại lý sản phẩm X", "báo giá cho NPP".',
                'inputSchema' => ['type' => 'object', 'properties' => ['san_pham' => ['type' => 'string', 'description' => 'Tên hoặc mã SKU sản phẩm']]],
            ],
            [
                'name' => 'tra_don_hang',
                'description' => 'Tra 1 đơn bán theo mã (VD DH2612-0273) hoặc các đơn gần nhất của 1 khách (tên / SĐT): trạng thái, ngày, sản phẩm, tổng tiền, đã thu, còn nợ, khuyến mãi, đơn vị vận chuyển + mã vận đơn, người bán, đơn bị treo bao lâu. Nhân viên chỉ xem đơn của mình / khách mình phụ trách. Dùng cho "đơn DH... tới đâu rồi", "khách X có đơn nào chưa giao".',
                'inputSchema' => ['type' => 'object', 'properties' => ['tim' => ['type' => 'string', 'description' => 'Mã đơn, hoặc tên / SĐT khách']], 'required' => ['tim']],
            ],
            [
                'name' => 'khach_lau_chua_lien_he',
                'description' => 'Khách hàng / đại lý lâu chưa ai liên hệ (không đơn, phiếu CSKH, bình luận hay tin Zalo soạn sẵn trong N ngày, mặc định 60; tính cả khách chưa từng liên hệ, bỏ khách Ngừng), khách lâu nhất lên đầu: tên, SĐT, người phụ trách, lần liên hệ cuối. Nhân viên chỉ thấy khách mình. Dùng cho "khách nào lâu chưa liên hệ", "khách nào bị bỏ quên".',
                'inputSchema' => ['type' => 'object', 'properties' => ['so_ngay' => ['type' => 'integer', 'description' => '30, 60 hoặc 90']]],
            ],
            [
                'name' => 'thanh_tich_ban_hang',
                'description' => 'Thành tích bán hàng tháng này theo từng nhân viên (đơn bán tay / sỉ, trừ đơn huỷ): doanh số, số đơn, đã thu, khách mới, cơ hội đang mở, so với cùng kỳ tháng trước, hoa hồng tạm tính (nếu đã bật). Quản lý xem cả đội; nhân viên chỉ xem của mình. Dùng cho câu hỏi "ai bán nhiều nhất tháng này", "thành tích bán hàng", "doanh số của tôi tháng này", "hoa hồng tháng này".',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'name' => 'doanh_so_theo_tinh',
                'description' => 'Doanh số đơn bán (trừ huỷ) theo tỉnh / thành của khách trong N ngày (mặc định 90), gộp về 34 tỉnh mới (tỉnh cũ như Bình Dương tính vào TP. Hồ Chí Minh): doanh số, số đơn, số khách, % tổng, phần khách chưa ghi tỉnh. Quản lý xem cả công ty, nhân viên xem đơn của mình. Dùng cho "tỉnh nào mua nhiều nhất", "doanh số theo tỉnh", "khách Hà Nội mua bao nhiêu".',
                'inputSchema' => ['type' => 'object', 'properties' => ['so_ngay' => ['type' => 'integer', 'description' => 'Số ngày gần nhất, 7-365']]],
            ],
            [
                'name' => 'danh_gia_nha_cung_cap',
                'description' => 'Đánh giá nhà cung cấp 12 tháng từ đơn mua NCC: số đơn, tiền mua, tỷ lệ giao đúng hẹn (đơn quá hẹn chưa nhận tính trễ), số ngày giao trung bình, tỷ lệ trả lại, đơn đang trễ, xếp loại Tốt / Khá / Cần chú ý. Dùng cho "NCC nào hay giao trễ", "nhà cung cấp nào uy tín", "đánh giá nhà cung cấp".',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'name' => 'nguon_khach',
                'description' => 'Khách mới tạo trong N ngày (mặc định 90) theo "Nguồn khách" (TikTok, Shopee, Fanpage, Zalo, live, giới thiệu...): số khách mới, số đã mua, tỷ lệ chuyển đổi, doanh số mang về. Quản lý xem cả công ty, nhân viên khách của mình. Dùng cho "khách mới từ đâu", "kênh nào mang khách nhiều nhất", "nguồn khách nào hiệu quả".',
                'inputSchema' => ['type' => 'object', 'properties' => ['so_ngay' => ['type' => 'integer', 'description' => 'Số ngày gần nhất, 7-365']]],
            ],
            [
                'name' => 'ket_qua_co_hoi',
                'description' => 'Kết quả cơ hội bán hàng đã đóng trong N ngày (mặc định 90): số chốt / thất bại, giá trị, tỷ lệ chốt chung và theo từng người phụ trách, lý do thất bại phổ biến. Quản lý xem cả công ty, nhân viên của mình. Dùng cho "tỷ lệ chốt", "vì sao mất khách", "lý do thất bại", "ai chốt cơ hội giỏi nhất".',
                'inputSchema' => ['type' => 'object', 'properties' => ['so_ngay' => ['type' => 'integer', 'description' => 'Số ngày gần nhất, 7-365']]],
            ],
            [
                'name' => 'ton_kho',
                'description' => 'Tồn kho của sản phẩm cụ thể (theo tên hoặc mã SKU): tồn hiện tại, mức tối thiểu, bán 30 ngày (TikTok, Shopee + đơn tay), tồn đủ bán bao nhiêu ngày, hàng đang về từ đơn mua NCC, lô sắp hết hạn (≤ 90 ngày), số lượng nên nhập, giá nhập gần nhất của từng nhà cung cấp (rẻ nhất trước), sản phẩm khách hay mua kèm. Dùng cho câu hỏi "serum còn bao nhiêu", "tồn kho QPBSM120", "bông xơ tre đủ bán mấy ngày", "NCC nào bán bông rẻ nhất", "giá nhập serum".',
                'inputSchema' => ['type' => 'object', 'properties' => ['san_pham' => ['type' => 'string', 'description' => 'Tên hoặc mã SKU sản phẩm']], 'required' => ['san_pham']],
            ],
            [
                'name' => 'khach_hang',
                'description' => 'Hồ sơ nhanh 1 khách hàng / đại lý (tìm theo tên hoặc số điện thoại): loại khách, hạng (VIP / Thân thiết / Mua 1 lần / Ngủ đông), nhịp mua và ngày dự kiến mua lại, số đơn, tổng mua, đơn gần nhất, công nợ và nợ quá hạn, hạn mức, cơ hội đang mở, ca CSKH đang mở, sinh nhật, người phụ trách và việc nên làm. Nhân viên chỉ xem khách mình phụ trách. Dùng cho câu hỏi "thông tin khách X", "khách 09xx mua gì gần đây", "khách X còn nợ không".',
                'inputSchema' => ['type' => 'object', 'properties' => ['tim' => ['type' => 'string', 'description' => 'Tên hoặc số điện thoại khách']], 'required' => ['tim']],
            ],
            [
                'name' => 'cham_cong',
                'description' => 'Chấm công (chỉ quản lý): hôm nay ai chưa vào ca, ai đi trễ bao nhiêu phút, ai nghỉ phép, ai đã vào / ra ca; và tổng hợp tháng này mỗi người (ngày công, số lần trễ, phút trễ, về sớm, quên ra ca, vắng không phép, giờ làm). Dùng cho câu hỏi "hôm nay ai đi trễ", "ai chưa chấm công", "ai hay đi muộn tháng này".',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'name' => 'viec_cua_toi',
                'description' => 'Việc của riêng người đang hỏi hôm nay (mọi nhân viên, cùng nguồn khung "Việc của tôi hôm nay" + tin nhắc 8h): chưa vào ca, việc quá hạn / đến hạn, đề xuất / thiết kế chờ mình duyệt, phiếu CSKH quá hạn, yêu cầu thiết kế quá hạn, nội dung quá lịch đăng, dự án / mục tiêu quá hạn, chiến dịch hết hạn chưa tắt, đơn mua NCC trễ, cơ hội quá ngày chốt, khách nợ / đến hạn mua lại / sắp sinh nhật / lâu chưa liên hệ, đơn hẹn giao hôm nay. Dùng cho "hôm nay tôi cần làm gì", "tôi có việc gì gấp", "việc của tôi".',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'name' => 'tre_han_theo_nguoi',
                'description' => 'Quản lý: ai đang trễ hạn nhiều nhất, gom mọi loại có hạn (công việc, cơ hội, phiếu CSKH, dự án, mục tiêu, nội dung, yêu cầu thiết kế, chiến dịch, đơn mua NCC, đơn hẹn giao, tuyển dụng, báo cáo vướng mắc). Trả về từng người: tổng mục trễ, số theo từng loại, link mở danh sách. Dùng cho "ai đang trễ việc nhiều nhất", "nhân viên nào chậm", "tình hình trễ hạn của đội".',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'name' => 'du_lieu_can_sua',
                'description' => 'Quản lý: hồ sơ còn thiếu hoặc nhập sai (cùng nguồn khung "Dữ liệu còn thiếu"): khách thiếu SĐT / người phụ trách / tỉnh / nguồn / hạn thanh toán, SĐT / MST sai; sản phẩm thiếu giá / giá vốn / ảnh, bán dưới giá vốn, giá sỉ cao hơn lẻ, tồn âm, trùng SKU; đơn thu thừa tiền, tổng 0đ; đơn mua NCC trả thừa / huỷ vẫn ghi đã trả; nhân viên thiếu tài khoản / lương / hợp đồng... Trả về từng mục: số hồ sơ, tổng, link mở đúng danh sách cần sửa. Dùng cho "dữ liệu nào còn thiếu", "có gì nhập sai không", "kiểm tra dữ liệu".',
                'inputSchema' => ['type' => 'object', 'properties' => new stdClass()],
            ],
            [
                'name' => 'tong_hop_nhanh',
                'description' => 'Bản tổng hợp có sẵn của CRM cho một câu hỏi (đã lọc theo quyền người hỏi, số liệu thật). Chủ đề có sẵn: phép năm còn lại / ai nghỉ phép tuần này; hợp đồng lao động sắp hết, hết thử việc, thâm niên; KPI của tôi / KPI tháng này (dự báo cuối tháng, cần thêm mỗi ngày); tài sản tôi đang giữ / tài sản hỏng, chưa thu hồi; đang tuyển vị trí nào, lịch phỏng vấn; lịch đăng nội dung, nội dung chờ duyệt; yêu cầu thiết kế; chiến dịch marketing; tiến độ dự án; mục tiêu chiến lược; sinh nhật đồng nghiệp / khách; đơn nào chưa giao / trễ hẹn; hàng nào sắp về (đơn mua NCC chưa nhận); thu chi tháng này, tồn quỹ, chi nhiều nhất vào đâu; việc quá hạn theo công ty / phòng / người; số điện thoại trong danh bạ; phiếu CSKH, yêu cầu hỗ trợ đang mở. Truyền nguyên câu hỏi tiếng Việt của người dùng. Nếu trả về null thì dùng công cụ khác.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'cau_hoi' => ['type' => 'string', 'description' => 'Câu hỏi tiếng Việt, VD "tôi còn mấy ngày phép", "việc của phòng Media", "thu chi tháng này"'],
                ], 'required' => ['cau_hoi']],
            ],
            [
                'name' => 'gui_thong_bao',
                'description' => 'HÀNH ĐỘNG: gửi thông báo nội bộ (chuông thông báo trong CRM) cho một đồng nghiệp.',
                'inputSchema' => ['type' => 'object', 'properties' => [
                    'nguoi_nhan' => ['type' => 'string', 'description' => 'Tên đăng nhập hoặc họ tên'],
                    'noi_dung' => ['type' => 'string'],
                ], 'required' => ['nguoi_nhan', 'noi_dung']],
            ],
        ];
    }

    /** Công cụ làm thay đổi dữ liệu (để giao diện hiện "Đã thực hiện"). */
    public const ACTIONS = ['tao_cong_viec', 'cap_nhat_cong_viec', 'tao_lich', 'tao_tai_lieu', 'gui_thong_bao'];

    /** Chạy một công cụ. @return array{0: string, 1: bool} [nội dung, có lỗi] */
    public static function run(string $name, array $in): array
    {
        try {
            $out = self::data($name, $in);
            $json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
            if (mb_strlen($json) > self::MAX_OUT) {
                $json = mb_substr($json, 0, self::MAX_OUT) . ' …(cắt bớt, hãy thu hẹp điều kiện)';
            }
            return [$json, false];
        } catch (AiToolError $e) {
            return [$e->getMessage(), true];
        } catch (Throwable $e) {
            error_log('KA AI tool ' . $name . ': ' . $e->getMessage());
            return ['Lỗi khi đọc dữ liệu: ' . mb_substr($e->getMessage(), 0, 200), true];
        }
    }

    /** Kết quả thô của một công cụ (dùng cho chế độ chưa có khoá AI). Lỗi quyền / đầu vào => AiToolError. */
    public static function data(string $name, array $in): array
    {
        if (RevLock::aiBlocks($name, $in)) {
            throw new AiToolError('Doanh thu đang khoá bằng mã PIN. Hãy nói người hỏi bấm "Mở doanh thu" ở đầu trang, nhập mã PIN của anh Hoàng rồi hỏi lại. Không đoán số, không suy ra từ dữ liệu khác.');
        }
        return RevLock::aiResult($name, $in, self::fetch($name, $in));
    }

    private static function fetch(string $name, array $in): array
    {
        return match ($name) {
            'doanh_thu_san' => self::revenue($in),
            'doanh_thu_live' => self::liveRevenue($in),
            'ban_hang_trong_ngay' => self::liveDay($in),
            'san_pham_ban_chay' => self::topSkus($in),
            'tra_cuu_du_lieu' => self::lookup($in),
            'thong_ke_du_lieu' => self::stats($in),
            'kol_affiliate' => self::affiliate($in),
            'hop_thu_khach_hang' => self::inbox(),
            'tinh_hinh_van_hanh' => self::ops(),
            'cong_no' => self::debts(),
            'cham_cong' => self::attendance(),
            'khuyen_mai' => self::promos(),
            'gia_ban' => self::prices((string) ($in['san_pham'] ?? '')),
            'tra_don_hang' => self::orderLookup((string) ($in['tim'] ?? '')),
            'thanh_tich_ban_hang' => self::salesBoard(),
            'ket_qua_co_hoi' => self::dealOutcome((int) ($in['so_ngay'] ?? 90)),
            'nguon_khach' => self::sources((int) ($in['so_ngay'] ?? 90)),
            'danh_gia_nha_cung_cap' => self::suppliers(),
            'doanh_so_theo_tinh' => self::regions((int) ($in['so_ngay'] ?? 90)),
            'khach_lau_chua_lien_he' => self::staleCustomers((int) ($in['so_ngay'] ?? 60)),
            'ton_kho' => self::stockOf((string) ($in['san_pham'] ?? '')),
            'khach_hang' => self::customer((string) ($in['tim'] ?? '')),
            'viec_cua_toi' => self::myToday(),
            'tre_han_theo_nguoi' => self::lateByPerson(),
            'du_lieu_can_sua' => self::dataFix(),
            'tong_hop_nhanh' => ['tra_loi' => AiOffline::answer(mb_substr((string) ($in['cau_hoi'] ?? ''), 0, 300), true)],
            'tim_tai_lieu' => self::docs($in),
            'tao_cong_viec' => self::newTask($in),
            'cap_nhat_cong_viec' => self::updateTask($in),
            'hen_lien_he_khach' => self::setFollowUp((string) ($in['khach'] ?? ''), trim((string) ($in['ngay'] ?? ''))),
            'tao_lich' => self::newEvent($in),
            'tao_tai_lieu' => self::newDoc($in),
            'gui_thong_bao' => self::notify($in),
            default => throw new AiToolError('Không có công cụ ' . $name),
        };
    }

    // ------------------------------------------------------------------ Kiểm tra đầu vào

    private static function need(bool $ok, string $what): void
    {
        if (!$ok) {
            throw new AiToolError('Người hỏi không có quyền xem ' . $what . '. Hãy nói rõ là tài khoản này chưa được cấp quyền, không đoán số.');
        }
    }

    private static function day(array $in, string $k, ?string $default = null): string
    {
        $v = trim((string) ($in[$k] ?? ''));
        if ($v === '' && $default !== null) {
            return $default;
        }
        $t = strtotime($v);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) || $t === false) {
            throw new AiToolError("Ngày '$v' không hợp lệ, cần dạng YYYY-MM-DD.");
        }
        return date('Y-m-d', $t);
    }

    /** @return array{0:string,1:string} */
    private static function range(array $in): array
    {
        $from = self::day($in, 'tu_ngay', date('Y-m-d'));
        $to = self::day($in, 'den_ngay', $from);
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        if ((strtotime($to) - strtotime($from)) / 86400 > 400) {
            throw new AiToolError('Khoảng ngày quá dài (tối đa 400 ngày).');
        }
        return [$from, $to];
    }

    private static function money(float $v): float
    {
        return round($v);
    }

    // ------------------------------------------------------------------ Công cụ

    private static function revenue(array $in): array
    {
        self::need(Perm::isManager() && (Perm::can('dashboard') || Perm::can('tq-tmdt')), 'doanh thu TMĐT (chỉ CEO / quản lý)');
        [$from, $to] = self::range($in);
        $m = Metrics::marketplace($from, $to);
        $ch = [];
        foreach ($m['channels'] as $c) {
            if ($c['state'] !== 'live') {
                $ch[] = ['kenh' => $c['name'], 'trang_thai' => $c['note'] ?: $c['state']];
                continue;
            }
            $ch[] = [
                'kenh' => $c['name'], 'don_hop_le' => (int) $c['orders'], 'don_huy' => (int) $c['cancelled'], 'don_chua_thanh_toan' => (int) ($c['unpaid'] ?? 0),
                'doanh_thu_khach_tra' => self::money((float) $c['rev']), 'tien_ve_vi' => self::money((float) $c['payout']), 'phi_san' => self::money((float) $c['fee']), 'phi_san_pct' => (float) $c['rev'] > 0 ? round((float) $c['fee'] / (float) $c['rev'] * 100, 1) : null,
                'chi_phi_quang_cao' => self::money((float) $c['cost']), 'gia_von' => self::money((float) $c['cogs']), 'vat' => self::money((float) $c['vat']),
                'lai' => self::money((float) $c['profit']), 'don_chua_co_so_ve_vi' => (int) $c['fin_none'], 'sku_thieu_gia_von' => (int) $c['missing_cost'],
            ];
        }
        $cancel = Metrics::cancelled($from, $to);
        $cv = 0.0;
        foreach ($ch as &$c) {
            if (isset($c['don_hop_le'], $cancel[$c['kenh']])) {
                $c['gia_tri_don_huy'] = $cancel[$c['kenh']]['gia_tri'];
                $cv += $c['gia_tri_don_huy'];
            }
        }
        unset($c);
        $off = Metrics::offline($from, $to);
        $out = ['ky' => "$from → $to", 'cac_san' => $ch,
            'don_tay_dai_ly_si' => ['don' => $off['orders'], 'doanh_thu' => self::money($off['rev']), 'da_thu' => self::money($off['paid']), 'don_huy' => $off['cancelled']],
            'ghi_chu' => 'Doanh thu khách trả = giá bán × số lượng, không tính đơn huỷ/chưa thanh toán. Tiền về ví = số TikTok/Shopee thực trả cho shop sau phí sàn, affiliate, vận chuyển và hoàn tiền trả hàng (đơn chưa quyết toán dùng số sàn ước tính). Lãi = tiền về ví − VAT − giá vốn − quảng cáo. Đơn tay không có giá vốn/lãi.'];
        if ($m['total']) {
            $t = $m['total'];
            $out['tong_cac_san'] = ['don' => (int) $t['orders'], 'doanh_thu_khach_tra' => self::money($t['rev']), 'tien_ve_vi' => self::money($t['payout']),
                'chi_phi_quang_cao' => self::money($t['cost']), 'gia_von' => self::money($t['cogs']), 'lai' => self::money($t['profit']),
                'don_huy' => (int) $t['cancelled'], 'gia_tri_don_huy' => self::money($cv)];
        }
        [$pf, $pt] = Metrics::prevPeriod($from, $to);
        $prev = Metrics::marketplace($pf, $pt)['total'];
        if ($prev) {
            $out['ky_truoc_de_so_sanh'] = ['ky' => "$pf → $pt", 'don' => (int) $prev['orders'], 'doanh_thu_khach_tra' => self::money($prev['rev']), 'lai' => self::money($prev['profit'])];
        }
        return $out;
    }

    private static function liveRevenue(array $in): array
    {
        self::need(Perm::isManager() && (Perm::can('dashboard') || Perm::can('phong-live')), 'doanh thu LIVE (chỉ CEO / quản lý)');
        [$from, $to] = self::range($in);
        $out = ['ky' => "$from → $to"];
        // 1) Phiên LIVE của tài khoản shop (TikTok Shop Analytics)
        $s = TikTokLive::summary($from, $to);
        $state = $s['state'];
        unset($s['state']);
        $s['gmv'] = self::money($s['gmv']);
        $s['gmv_24h'] = self::money($s['gmv_24h']);
        if ($state['error'] !== '') {
            $s['loi_dong_bo'] = $state['error'];
        }
        $s['dong_bo_luc'] = $state['at'] ? date('d/m H:i', $state['at']) : 'chưa';
        $s['so_lieu_moi_nhat_den'] = $state['latest'];
        $out['phien_live_shop'] = $s;
        // 2) GMV Max LIVE + toàn shop (đúng số trang Quảng cáo / Tổng quan)
        if (TikTokShop::configured() && TikTokShop::shops()) {
            try {
                AutoSync::ensureAds($from);
                $d = TikTokAds::dashboard($from, $to);
                $lv = $d['byType']['live'];
                $pr = $d['byType']['product'];
                $out['gmv_max_live'] = $d['liveKnown'] ? ['chien_dich_chay' => $lv['running'], 'chi_qc' => self::money($lv['cost']), 'doanh_thu_tiktok_bao' => self::money($lv['rev']),
                    'don' => (int) $lv['orders'], 'roi' => $lv['roi'] !== null ? round($lv['roi'], 2) : null] : 'Chưa phân loại được chiến dịch LIVE (chưa đồng bộ QC).';
                $out['gmv_max_san_pham'] = ['chi_qc' => self::money($pr['cost']), 'doanh_thu_tiktok_bao' => self::money($pr['rev']), 'don' => (int) $pr['orders']];
                $sh = $d['shop'];
                $out['toan_shop_tiktok'] = ['don_hop_le' => (int) $sh['orders'], 'doanh_thu_khach_tra' => self::money($sh['rev']), 'tien_ve_vi' => self::money($sh['payout']), 'don_huy' => (int) $sh['cancelled'],
                    'gia_tri_don_huy' => (Metrics::cancelled($from, $to)['TikTok Shop'] ?? ['gia_tri' => 0])['gia_tri']];
            } catch (Throwable $e) {
                $out['gmv_max_live'] = 'Lỗi đọc số quảng cáo: ' . mb_substr($e->getMessage(), 0, 160);
            }
        } else {
            $out['toan_shop_tiktok'] = 'Chưa kết nối shop TikTok';
        }
        // 3) KOL/KOC (affiliate) theo loại nội dung
        try {
            $st = TikTokShop::db()->prepare('SELECT content_type t, COUNT(DISTINCT order_id) o, SUM(gmv) g, SUM(returned) r, SUM(comm_est) c, COUNT(DISTINCT creator) n
                FROM tiktok_aff_orders WHERE create_time >= ? AND create_time < ? GROUP BY content_type');
            $st->execute([strtotime($from . ' 00:00:00'), strtotime($to . ' 00:00:00 +1 day')]);
            $names = ['LIVE' => 'live', 'VIDEO' => 'video', 'SHOWCASE' => 'the_san_pham_showcase'];
            $aff = [];
            foreach ($st->fetchAll() as $r) {
                $aff[$names[strtoupper((string) $r['t'])] ?? (strtolower((string) $r['t']) ?: 'khac')] = ['don' => (int) $r['o'], 'gmv' => self::money((float) $r['g']),
                    'dong_bi_tra_hang' => (int) $r['r'], 'hoa_hong_uoc_tinh' => self::money((float) $r['c']), 'creator' => (int) $r['n']];
            }
            $out['kol_koc_affiliate'] = $aff ?: 'Không có đơn affiliate trong kỳ';
        } catch (Throwable) {
            $out['kol_koc_affiliate'] = 'Chưa có dữ liệu affiliate';
        }
        // 4) Phòng Live của CRM: người live bấm Bắt đầu / Kết thúc, đơn của kênh trong giờ live, thu nhập
        try {
            $hosts = LiveRoom::hosts();
            $runs = LiveRoom::runs($from, $to);
            $out['phong_live_crm'] = [
                'dang_live' => array_map(static fn ($r) => ['nguoi_live' => $hosts[(int) $r['host_id']]['name'] ?? '?', 'tu' => date('H:i d/m', (int) $r['started_at']), 'kenh' => LiveRoom::channelName((string) $r['channel'])], LiveRoom::active()),
                'theo_nguoi_live' => array_map(static fn ($x) => ['nguoi_live' => $hosts[$x['host_id']]['name'] ?? '?', 'so_phien' => $x['n'], 'gio_live' => round($x['sec'] / 3600, 1),
                    'don' => $x['orders'], 'doanh_thu' => self::money($x['rev']), 'doanh_thu_moi_gio' => self::money($x['per_hour']), 'thu_nhap' => self::money($x['income'])], LiveRoom::byHost($runs)),
                'vi_pham' => array_map(static fn ($v) => ['nguoi_live' => $hosts[(int) $v['host_id']]['name'] ?? '?', 'so_lan' => $v['n'], 'tien_phat' => self::money($v['sum'])],
                    array_map(static fn ($k, $v) => $v + ['host_id' => $k], array_keys($f = LiveRoom::fines($from, $to)), $f)),
                'ca_da_dang_ky' => (int) (Records::query('SELECT COUNT(*) c FROM ka_live_shifts WHERE live_date BETWEEN ? AND ?', [$from, $to])[0]['c'] ?? 0),
                'khung_gio_ca' => array_map(static fn ($x) => LiveRoom::slotLabel($x[0], $x[1]), LiveRoom::slots()),
                'ghi_chu' => 'Đơn phiên = mọi đơn của shop đặt trong giờ live (sàn không đánh dấu đơn đến từ live).',
            ];
        } catch (Throwable) {
        }
        $out['ghi_chu'] = 'Phiên LIVE shop: TikTok chỉ trả số liệu SAU khi phiên kết thúc (cập nhật theo ngày, có độ trễ), chỉ cho tài khoản chính thức/marketing đã liên kết shop; GMV phiên = số TikTok báo (chưa trừ huỷ/hoàn). '
            . 'GMV Max LIVE = doanh thu TikTok gán cho QC LIVE. Tiền về ví/huỷ chỉ có ở mức toàn shop (TikTok không gắn nguồn LIVE/video vào từng đơn của shop). '
            . 'Nếu phien_live_shop có loi_dong_bo thì shop chưa cấp quyền xem số liệu LIVE: nói rõ, không tự suy ra số.';
        return $out;
    }

    private static function liveDay(array $in): array
    {
        self::need(Perm::isManager() && (Perm::can('dashboard') || Perm::can('tq-tmdt')), 'doanh số bán hàng trên sàn (chỉ CEO / quản lý)');
        $d = self::day($in, 'ngay', date('Y-m-d'));
        $l = Metrics::live($d);
        $hours = [];
        foreach ($l['hourT'] as $h => $v) {
            if ($v > 0 || $l['hourTo'][$h] > 0) {
                $hours[sprintf('%02dh', $h)] = ['doanh_thu' => self::money($v), 'don' => $l['hourTo'][$h]];
            }
        }
        return [
            'ngay' => $d, 'la_hom_nay' => $l['isToday'],
            'tong' => ['doanh_thu' => self::money($l['today']['rev']), 'don' => $l['today']['orders'], 'san_pham_ban' => $l['today']['units']],
            'hom_truoc_cung_gio' => ['doanh_thu' => self::money($l['ysame']['rev']), 'don' => $l['ysame']['orders']],
            'hom_truoc_ca_ngay' => ['doanh_thu' => self::money($l['yfull']['rev']), 'don' => $l['yfull']['orders']],
            'theo_gio' => $hours,
            'xep_hang_shop' => array_values(array_map(static fn ($s) => ['shop' => $s['name'], 'doanh_thu' => self::money($s['rev']), 'don' => $s['orders'], 'hom_truoc' => self::money($s['rev_p'])], $l['shopRank'])),
            'top_sku' => array_map(static fn ($s) => array_intersect_key($s, array_flip(['sku', 'name', 'shop', 'qty', 'rev', 'orders'])), array_slice($l['skuRank'], 0, 10)),
            'bay_ngay' => array_map(static fn ($x) => ['doanh_thu' => self::money($x['rev']), 'don' => $x['orders']], $l['days']),
        ];
    }

    private static function topSkus(array $in): array
    {
        self::need(Perm::isManager() && (Perm::can('dashboard') || Perm::can('tq-tmdt') || Perm::can('products')), 'doanh số sản phẩm bán chạy (chỉ CEO / quản lý)');
        [$from, $to] = self::range($in);
        $n = max(1, min(50, (int) ($in['so_luong'] ?? 15)));
        $r = Metrics::topSkus($from, $to, $n);
        return ['ky' => "$from → $to", 'so_sku_co_ban' => $r['count'] ?? 0, 'tong_doanh_thu' => self::money((float) ($r['rev'] ?? 0)),
            'sku' => array_map(static fn ($s) => ['sku' => $s['sku'], 'ten' => $s['name'], 'phan_loai' => $s['model'], 'kenh' => implode(', ', array_keys($s['channels'])),
                'so_luong' => $s['qty'], 'doanh_thu' => self::money($s['rev']), 'gia_von' => $s['cogs'] !== null ? self::money($s['cogs']) : null], $r['rows'] ?? [])];
    }

    /** Định nghĩa phân hệ + kiểm tra quyền. */
    private static function entity(array $in): array
    {
        $key = (string) ($in['loai'] ?? '');
        $d = Records::def($key);
        if (!$d) {
            throw new AiToolError("Không có phân hệ '$key'.");
        }
        self::need(Perm::can(Perm::of($d)), $d['title']);
        return $d;
    }

    /**
     * Số liệu chỉ CEO / quản lý xem (quy định 12/12: doanh số, doanh thu, quảng cáo, giá vốn).
     * '*' = mọi cột tiền / % / số liệu tính sẵn của phân hệ đó.
     */
    private const SENSITIVE = [
        'orders' => '*', 'deals' => '*', 'campaigns' => '*', 'kol_bookings' => '*', 'ecom_settlements' => '*',
        'products' => ['cost', 'sold30', 'rev30'], 'customers' => ['revenue'], 'kols' => ['orders', 'revenue', 'gmv'],
        'contents' => ['revenue', 'orders'], 'warehouses' => ['value'],
    ];

    private static function sensitive(array $d, string $c): bool
    {
        if (Perm::isManager() || !isset(self::SENSITIVE[$d['key']])) {
            return false;
        }
        $s = self::SENSITIVE[$d['key']];
        if ($s === '*') {
            return isset($d['virtual'][$c]) || in_array(Records::colType($d, $c), ['money', 'percent', 'number1'], true)
                || (bool) preg_match('/revenue|spend|budget|orders|clicks|impressions|gmv|roas|cpa|ctr|cost|total|amount|commission/', $c);
        }
        return in_array($c, $s, true);
    }

    /** Cột được phép đọc (bỏ cột riêng tư như lương, số liệu doanh thu / quảng cáo / giá vốn với người không phải quản lý, bỏ tệp). */
    private static function cols(array $d): array
    {
        $cols = [];
        foreach ($d['fields'] as $c => $f) {
            if ((!empty($f['private']) && !Perm::isManager()) || ($f['type'] ?? '') === 'file' || self::sensitive($d, $c)) {
                continue;
            }
            $cols[] = $c;
        }
        foreach (array_keys($d['virtual'] ?? []) as $c) {
            if (!self::sensitive($d, $c)) {
                $cols[] = $c;
            }
        }
        return $cols;
    }

    private static function lookup(array $in): array
    {
        $d = self::entity($in);
        if (!Records::ready()) {
            throw new AiToolError('Chưa kết nối được cơ sở dữ liệu.');
        }
        $n = max(1, min(100, (int) ($in['so_dong'] ?? 20)));
        $filters = [];
        foreach ((array) ($in['loc'] ?? []) as $c => $v) {
            if (isset($d['fields'][$c]) && (empty($d['fields'][$c]['private']) || Perm::isManager()) && !self::sensitive($d, (string) $c)) {
                $filters[$c] = (string) $v;
            }
        }
        if (!empty($in['cua_toi'])) {
            $filters[$d['own'][0] ?? $d['overdue']['who'] ?? 'created_by'] = (string) (Perm::me()['username'] ?? '');
        }
        $extra = !empty($in['qua_han']) ? Records::overdueWhere($d, ['qua_han' => '1']) : [];
        if (!empty($in['qua_han']) && !$extra) {
            throw new AiToolError($d['title'] . ' không có khái niệm quá hạn; bỏ qua_han.');
        }
        $res = Records::list($d['key'], ['q' => (string) ($in['tu_khoa'] ?? ''), 'filters' => $filters, 'limit' => $n] + $extra);
        $cols = self::cols($d);
        $rows = [];
        foreach ($res['rows'] as $r) {
            $o = ['id' => (int) $r['id']];
            foreach ($cols as $c) {
                $v = Records::plain($d, $c, $r);
                if ($v !== '') {
                    $o[Records::colLabel($d, $c)] = mb_strlen($v) > 600 ? mb_substr($v, 0, 600) . '…' : $v;
                }
            }
            $o['Ngày tạo'] = (string) ($r['created_at'] ?? '');
            $rows[] = $o;
        }
        return ['phan_he' => $d['title'], 'tong_so_ban_ghi_khop' => $res['total'], 'so_dong_tra_ve' => count($rows), 'dong' => $rows,
            'link' => url('ql', array_filter(['e' => $d['key'], 'qua_han' => !empty($in['qua_han']) ? 1 : null, 'mine' => !empty($in['cua_toi']) ? 1 : null]))];
    }

    private static function stats(array $in): array
    {
        $d = self::entity($in);
        $pdo = Records::pdo();
        if (!$pdo) {
            throw new AiToolError('Chưa kết nối được cơ sở dữ liệu.');
        }
        $allowed = self::cols($d);
        $group = trim((string) ($in['nhom_theo'] ?? ''));
        $sum = trim((string) ($in['cot_tong'] ?? ''));
        $ok = static fn (string $c): bool => in_array($c, $allowed, true) || in_array($c, ['created_by'], true);
        if ($group !== '' && !$ok($group)) {
            throw new AiToolError("Cột '$group' không có trong {$d['title']}. Các cột: " . implode(', ', $allowed));
        }
        if ($sum !== '' && (!$ok($sum) || !in_array(Records::colType($d, $sum), ['money', 'number', 'percent'], true))) {
            throw new AiToolError("Cột '$sum' không phải cột số trong {$d['title']}.");
        }
        $expr = static fn (string $c): string => isset($d['virtual'][$c]) ? $d['virtual'][$c]['sql'] : "t.`$c`";
        $where = [];
        $params = [];
        if (!empty($in['tu_ngay']) || !empty($in['den_ngay'])) {
            [$from, $to] = self::range($in);
            $where[] = 't.created_at >= ? AND t.created_at < ?';
            array_push($params, $from . ' 00:00:00', date('Y-m-d', strtotime($to . ' +1 day')) . ' 00:00:00');
        }
        if (!empty($d['restrict']) && !Perm::isManager()) {
            $where[] = $d['restrict'];
        }
        if (!empty($d['personal'])) {
            $where[] = $d['personal']['sql'];
            $params[] = Perm::me()['username'];
        }
        if ($sc = Perm::rowScope($d)) {
            $where[] = $sc[0];
            array_push($params, ...$sc[1]);
        }
        $sql = 'SELECT ' . ($group !== '' ? $expr($group) . ' g, ' : '') . 'COUNT(*) n' . ($sum !== '' ? ', COALESCE(SUM(' . $expr($sum) . '),0) s' : '')
            . ' FROM ' . $d['table'] . ' t' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ($group !== '' ? ' GROUP BY g' : '');
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();
        usort($rows, static fn ($a, $b) => ($b['s'] ?? $b['n']) <=> ($a['s'] ?? $a['n']));
        $out = [];
        foreach (array_slice($rows, 0, 60) as $r) {
            $label = $group !== '' ? Records::plain($d, $group, [$group => $r['g']]) : 'Tất cả';
            $out[] = ['nhom' => $label !== '' ? $label : '(trống)', 'so_ban_ghi' => (int) $r['n']] + ($sum !== '' ? ['tong_' . $sum => (float) $r['s']] : []);
        }
        return ['phan_he' => $d['title'], 'nhom_theo' => $group !== '' ? Records::colLabel($d, $group) : null, 'ket_qua' => $out];
    }

    private static function affiliate(array $in): array
    {
        self::need(Perm::isManager() && (Perm::can('kol-koc') || Perm::can('tq-tmdt')), 'doanh số KOL/KOC & Affiliate (chỉ CEO / quản lý)');
        [$from, $to] = self::range($in);
        $f = ['from' => strtotime($from), 'to' => strtotime($to . ' +1 day'), 'type' => '', 'q' => '', 'creator' => ''];
        $n = max(1, min(30, (int) ($in['so_luong'] ?? 10)));
        $s = TikTokAffiliate::summary($f);
        $c = TikTokAffiliate::creators($f, 'gmv', 1, $n);
        return ['ky' => "$from → $to",
            'tong' => ['creator' => (int) ($s['creators'] ?? 0), 'don' => (int) ($s['orders'] ?? 0), 'so_luong' => (int) ($s['qty'] ?? 0), 'gmv' => self::money((float) ($s['gmv'] ?? 0)),
                'hoa_hong_uoc_tinh' => self::money((float) ($s['comm'] ?? 0)), 'hoa_hong_da_tra' => self::money((float) ($s['paid'] ?? 0)), 'video' => (int) ($s['videos'] ?? 0), 'live' => (int) ($s['lives'] ?? 0), 'don_hoan' => (int) ($s['returned'] ?? 0)],
            'tong_so_creator' => $c['total'] ?? 0,
            'top_creator' => array_map(static fn ($r) => ['creator' => $r['creator'], 'follower' => $r['followers'] !== null ? (int) $r['followers'] : null, 'don' => (int) $r['orders'],
                'gmv' => self::money((float) $r['gmv']), 'hoa_hong' => self::money((float) $r['comm']), 'video' => (int) $r['videos'], 'live' => (int) $r['lives']], $c['rows'] ?? []),
            'link' => url('kol-koc')];
    }

    /** Việc cần xử lý + dòng tiền 14 ngày + ngân sách (cùng nguồn với "Việc cần xử lý hôm nay" trên Tổng quan). */
    public static function ops(?int $now = null): array
    {
        self::need(Perm::isManager(), 'tình hình vận hành (chỉ quản lý)');
        $now ??= time();
        $items = array_map(static fn ($t) => ['viec' => $t['label'], 'chi_tiet' => $t['detail'], 'muc_do' => ($t['tone'] ?? '') === 'red' ? 'gấp' : 'cần xem', 'link' => $t['link'] ?? null], Today::items($now));
        $out = ['viec_can_xu_ly' => $items, 'so_viec' => count($items)];
        try {
            $f = Payables::forecast(14, $now);
            $out['dong_tien_14_ngay'] = ['ton_quy' => self::money($f['cash']), 'khach_den_han_tra' => self::money($f['in']), 'phai_tra_ncc' => self::money($f['out']), 'du_kien_cuoi_ky' => self::money($f['end']), 'thieu_tien' => $f['end'] < 0];
            $out['ngan_sach_chi'] = array_values(array_map(static fn ($b) => ['danh_muc' => $b['cat'], 'da_chi' => self::money($b['spent']), 'ngan_sach' => self::money($b['budget']), 'phan_tram' => round((float) $b['pct']), 'trang_thai' => $b['state'] === 'over' ? 'vượt' : 'sắp vượt'],
                array_filter(Budget::status($now)['rows'], static fn ($b) => $b['state'] === 'over' || $b['state'] === 'warn')));
        } catch (Throwable) {
        }
        $out['link'] = url('tong-quan');
        return $out;
    }

    /** Việc của riêng người đang hỏi hôm nay (Reminders::mine). */
    public static function myToday(?int $now = null): array
    {
        $me = Perm::me()['username'] ?? '';
        self::need($me !== '', 'việc của tôi (cần đăng nhập)');
        $items = array_map(static fn ($t) => ['viec' => $t['label'], 'chi_tiet' => $t['detail'], 'muc_do' => $t['tone'] === 'red' ? 'gấp' : 'cần xem', 'link' => $t['link']], Reminders::mine((string) $me, $now));
        return ['viec' => $items, 'so_muc' => count($items), 'ghi_chu' => $items ? null : 'Hôm nay không có việc tồn đọng nào.', 'link' => url('tong-quan') . '#viec-cua-toi'];
    }

    /** Trễ hạn theo người (quản lý), gom mọi loại có hạn. */
    public static function lateByPerson(): array
    {
        self::need(Perm::isManager(), 'trễ hạn theo người (chỉ quản lý / quản trị)');
        $nm = Users::names();
        $out = [];
        foreach (array_slice(LateBoard::byPerson(), 0, 20, true) as $u => $ks) {
            arsort($ks);
            $out[] = ['nguoi' => $nm[$u] ?? $u, 'tong_tre' => array_sum($ks),
                'theo_loai' => array_map(static fn ($k, $n) => ['loai' => Records::def($k)['title'], 'so' => $n, 'link' => LateBoard::link($k, (string) $u)], array_keys($ks), $ks)];
        }
        return ['nguoi' => $out, 'ghi_chu' => $out ? null : 'Không ai đang trễ hạn.', 'link' => url('giao-viec') . '#tre-han-theo-nguoi'];
    }

    /** Hồ sơ còn thiếu / nhập sai (DataQuality), chỉ quản lý. */
    public static function dataFix(): array
    {
        self::need(Perm::isManager(), 'dữ liệu còn thiếu (chỉ quản lý / quản trị)');
        $r = DataQuality::report();
        usort($r, static fn ($a, $b) => $b['n'] <=> $a['n']);
        $out = array_map(static fn ($i) => ['muc' => $i['label'], 'so' => $i['n'], 'tren_tong' => $i['total'], 'link' => url('ql', ['e' => $i['e'], 'thieu' => $i['col']])], array_slice($r, 0, 25));
        return ['muc' => $out, 'ghi_chu' => $out ? null : 'Dữ liệu chính đã đủ và không thấy mục nhập sai.'];
    }

    /** Khuyến mãi đang chạy. */
    public static function promos(): array
    {
        self::need(Perm::can('promotions'), 'khuyến mãi (cần quyền Kinh doanh)');
        $out = [];
        foreach (Promotions::running() as $p) {
            $f = Records::find('promotions', (int) $p['id']);
            $out[] = ['ten' => $p['name'], 'ma' => $p['code'], 'uu_dai' => match ($p['kind']) {
                    'Giảm % trên đơn' => 'giảm ' . rtrim(rtrim(num((float) $p['value'], 1), '0'), ',') . '%' . ((float) $f['max_off'] > 0 ? ' (tối đa ' . vnd((float) $f['max_off']) . ')' : ''),
                    'Giảm tiền trên đơn' => 'giảm ' . vnd((float) $p['value']),
                    default => 'tặng ' . num((float) ($f['gift_qty'] ?: 1)) . ' ' . (Records::options('products')[(int) $f['gift_product_id']] ?? 'sản phẩm'),
                },
                'dieu_kien' => trim(((float) $f['min_order'] > 0 ? 'đơn từ ' . vnd((float) $f['min_order']) : '') . ($f['customer_kind'] ? ' · chỉ ' . mb_strtolower((string) $f['customer_kind']) : ''), ' ·'),
                'den_ngay' => $p['end_date'] ? date('d/m/Y', strtotime((string) $p['end_date'])) : null, 'da_dung' => (int) $p['used'], 'doanh_so' => self::money((float) $p['rev'])];
        }
        return ['dang_chay' => $out];
    }

    /**
     * Sản phẩm được nhắc trong câu (mã SKU, tên đầy đủ, hoặc ≥ 2 từ khoá trong tên), không tính SKU ngừng bán.
     * @return list<array<string,mixed>>
     */
    public static function matchProducts(string $q, bool $priced = false): array
    {
        $n = AiOffline::plain($q);
        $found = [];
        if ($n !== '') {
            $stop = ['gia', 'si', 'le', 'dai', 'ly', 'npp', 'nha', 'phan', 'phoi', 'ban', 'cho', 'spa', 'bao', 'chinh', 'sach', 'san', 'pham', 'cua', 'bao', 'nhieu', 'la', 'the', 'nao', 'khach', 'hang', 'loai', 'mot', 'hop', 'goi', 'ton', 'kho', 'con', 'het', 'sap', 'nhap', 'xuat', 'du', 'bay', 'gio', 'hien', 'tai', 'trong'];
            $words = array_values(array_diff(preg_split('/[^\p{L}\p{N}]+/u', $n, -1, PREG_SPLIT_NO_EMPTY) ?: [], $stop));
            $best = 0;
            $scored = [];
            foreach (Records::query("SELECT id, name, sku, price, wholesale_price FROM ka_products WHERE (status IS NULL OR status <> 'Ngừng') " . ($priced ? ' AND (COALESCE(price,0) > 0 OR COALESCE(wholesale_price,0) > 0)' : '')) as $p) {
                $sku = AiOffline::plain((string) $p['sku']);
                $nm = AiOffline::plain((string) $p['name']);
                if (($sku !== '' && str_contains($n, $sku)) || ($nm !== '' && str_contains($n, $nm))) {
                    $found[] = $p;
                    continue;
                }
                $hit = $words ? count(array_filter($words, static fn ($w) => preg_match('/(^|[^\p{L}\p{N}])' . preg_quote($w, '/') . '($|[^\p{L}\p{N}])/u', $nm))) : 0;
                if ($hit >= 2 || ($hit === 1 && count($words) === 1 && mb_strlen($words[0]) >= 4)) {
                    $scored[] = [$hit, $p];
                    $best = max($best, $hit);
                }
            }
            if (!$found) {
                foreach ($scored as [$h, $p]) {
                    if ($h === $best) {
                        $found[] = $p;
                    }
                }
            }
        }
        return $found;
    }

    /** Tra đơn bán theo mã hoặc theo khách (5 đơn gần nhất). Nhân viên: chỉ đơn mình bán / khách mình phụ trách. */
    public static function orderLookup(string $q): array
    {
        self::need(Perm::can('orders'), 'đơn hàng (cần quyền Kinh doanh)');
        $mgr = Perm::isManager();
        $me = (string) (Perm::me()['username'] ?? '');
        $scope = $mgr ? '' : ' AND (o.owner = ? OR c.owner = ?)';
        $sargs = $mgr ? [] : [$me, $me];
        $base = 'SELECT o.*, c.name customer, c.phone FROM ka_orders o LEFT JOIN ka_customers c ON c.id = o.customer_id WHERE ';
        $rows = [];
        if (preg_match('/\b([a-z]{2}\d{4}-\d{2,})\b/i', $q, $m)) {
            $rows = Records::query($base . 'o.code = ?' . $scope, [strtoupper($m[1]), ...$sargs]);
        } else {
            $c = self::customer($q)['khach'] ?? [];
            if ($c) {
                $ids = array_map(static fn ($x) => (int) preg_replace('/\D/', '', (string) strrchr((string) $x['link'], '=')), $c);
                $ids = array_values(array_filter($ids));
                if ($ids) {
                    $rows = Records::query($base . 'o.customer_id IN (' . implode(',', $ids) . ')' . $scope . ' ORDER BY o.order_date DESC, o.id DESC LIMIT 5', $sargs);
                }
            }
        }
        $names = Users::names();
        $stuck = [];
        try {
            foreach (OrderFlow::stuck() as $s) {
                $stuck[(int) $s['id']] = $s['days'];
            }
        } catch (Throwable) {
        }
        return ['tim_thay' => count($rows), 'don' => array_map(static function ($o) use ($names, $stuck) {
            $items = array_map(static fn ($i) => trim((string) ($i['name'] ?? '')) . ' × ' . num((float) ($i['qty'] ?? 0)) . ((float) ($i['price'] ?? 0) > 0 ? '' : ' (quà)'), json_decode((string) $o['items'], true) ?: []);
            $owe = (float) $o['total'] - (float) $o['paid'];
            return array_filter([
                'ma' => $o['code'], 'khach' => $o['customer'], 'ngay' => date('d/m/Y', strtotime((string) $o['order_date'])), 'trang_thai' => $o['status'],
                'san_pham' => implode(', ', $items), 'tong' => vnd((float) $o['total']), 'da_thu' => vnd((float) $o['paid']),
                'con_no' => $o['status'] !== 'Đã huỷ' && $owe > 0 ? vnd($owe) : null,
                'khuyen_mai' => (float) ($o['promo_amount'] ?? 0) > 0 ? 'giảm ' . vnd((float) $o['promo_amount']) : null,
                'van_chuyen' => trim((string) ($o['carrier'] ?? '') . ' ' . (string) ($o['tracking_no'] ?? '')) ?: null,
                'nguoi_ban' => $names[$o['owner'] ?? ''] ?? null,
                'treo' => isset($stuck[(int) $o['id']]) ? 'đứng ở "' . $o['status'] . '" ' . $stuck[(int) $o['id']] . ' ngày' : null,
                'link' => url('ql', ['e' => 'orders', 'id' => (int) $o['id']]),
            ], static fn ($v) => $v !== null && $v !== '');
        }, $rows)];
    }

    /** Thành tích bán tháng này: quản lý xem cả đội, nhân viên chỉ dòng của mình. */
    /** Khách lâu chưa liên hệ (Records::staleWhere), lâu nhất trước. */
    public static function staleCustomers(int $days = 60): array
    {
        if (!Perm::can('customers')) {
            return ['loi' => 'Bạn không có quyền xem khách hàng.'];
        }
        $days = in_array($days, [30, 60, 90], true) ? $days : 60;
        $d = Records::def('customers');
        $sw = Records::staleWhere($d, ['lau' => $days]);
        $args = [];
        $w = $sw['where'];
        if (!Perm::isManager()) {
            $w .= ' AND t.owner = ?';
            $args[] = (string) Perm::me()['username'];
        }
        $lt = $d['virtual']['last_touch']['sql'];
        $total = (int) Records::scalar("SELECT COUNT(*) FROM ka_customers t WHERE $w", $args);
        $rows = Records::query("SELECT t.id, t.name, t.phone, t.owner, $lt lt FROM ka_customers t WHERE $w ORDER BY lt IS NOT NULL, lt, t.name LIMIT 15", $args);
        $nm = Users::names();
        return ['so_ngay' => $days, 'tong' => $total, 'link' => url('ql', ['e' => 'customers', 'lau' => $days, 'sx' => 'last_touch', 'chieu' => 'tang'] + (Perm::isManager() ? [] : ['mine' => 1])),
            'khach' => array_map(static fn ($r) => ['ten' => $r['name'], 'sdt' => (string) $r['phone'], 'phu_trach' => $nm[$r['owner']] ?? ($r['owner'] ?: 'chưa giao'),
                'lien_he_cuoi' => $r['lt'] ? date('d/m/Y', strtotime((string) $r['lt'])) : 'chưa từng'], $rows)];
    }

    /** Doanh số theo tỉnh (Regions::sales), quản lý cả công ty, nhân viên đơn của mình. */
    public static function regions(int $days = 90): array
    {
        self::need(Perm::can('orders'), 'doanh số theo tỉnh (cần quyền Kinh doanh)');
        $days = max(7, min(365, $days ?: 90));
        $r = Regions::sales($days, Perm::isManager() ? null : (string) (Perm::me()['username'] ?? ''));
        return ['so_ngay' => $days, 'tong' => vnd($r['total']), 'chua_ghi_tinh' => vnd($r['none']), 'link' => url('kinh-doanh') . '#theo-tinh',
            'tinh' => array_map(static fn ($x) => array_filter(['tinh' => $x['name'], 'doanh_so' => vnd($x['rev']), 'so_don' => $x['orders'], 'so_khach' => $x['customers'],
                'ty_le' => ($r['total'] > 0 ? round($x['rev'] * 100 / $r['total'], 1) : 0) . '%', 'gom_tinh_cu' => $x['old'] ? implode(', ', $x['old']) : null], static fn ($v) => $v !== null), array_slice($r['rows'], 0, 15))];
    }

    /** Đánh giá NCC 12 tháng (SupplierScore), người có quyền Kho. */
    public static function suppliers(): array
    {
        self::need(Perm::can('suppliers'), 'Kho');
        return ['link' => url('kho') . '#danh-gia-ncc', 'nha_cung_cap' => array_map(static fn ($x) => array_filter([
            'ten' => $x['name'], 'xep_loai' => $x['grade'], 'tom_tat' => SupplierScore::line($x), 'dang_tre' => $x['late_open'] ?: null,
        ], static fn ($v) => $v !== null), array_values(array_slice(SupplierScore::all(), 0, 15)))];
    }

    /** Khách mới theo nguồn (Sources::report). */
    public static function sources(int $days = 90): array
    {
        self::need(Perm::can('customers'), 'nguồn khách (cần quyền Kinh doanh)');
        $days = max(7, min(365, $days ?: 90));
        $r = Sources::report($days, Perm::isManager() ? null : (string) (Perm::me()['username'] ?? ''));
        return ['so_ngay' => $days, 'khach_moi' => $r['total'], 'chua_ghi_nguon' => $r['blank'], 'link' => url('kinh-doanh') . '#nguon-khach',
            'nguon' => array_map(static fn ($x) => ['nguon' => $x['source'], 'khach_moi' => $x['new'], 'da_mua' => $x['buyers'], 'ty_le_mua' => $x['conv'] . '%', 'doanh_so' => vnd($x['rev'])], $r['rows'])];
    }

    /** Kết quả cơ hội (Deals::outcome). */
    public static function dealOutcome(int $days = 90): array
    {
        self::need(Perm::can('deals'), 'cơ hội bán hàng (cần quyền Kinh doanh)');
        $days = max(7, min(365, $days ?: 90));
        $o = Deals::outcome($days, Perm::isManager() ? null : (string) (Perm::me()['username'] ?? ''));
        $nm = Users::names();
        return ['so_ngay' => $days, 'chot' => $o['won'], 'gia_tri_chot' => vnd($o['won_value']), 'that_bai' => $o['lost'], 'gia_tri_that_bai' => vnd($o['lost_value']),
            'ty_le_chot' => $o['rate'] === null ? null : $o['rate'] . '%', 'link' => url('kinh-doanh') . '#ket-qua-co-hoi',
            'theo_nguoi' => array_map(static fn ($p) => ['nguoi' => $nm[$p['owner']] ?? ($p['owner'] ?: 'Chưa giao'), 'chot' => $p['won'], 'that_bai' => $p['lost'], 'ty_le' => $p['rate'] === null ? '–' : $p['rate'] . '%', 'gia_tri_chot' => vnd($p['won_value'])], $o['people']),
            'ly_do_that_bai' => array_map(static fn ($r) => $r['reason'] . ': ' . $r['n'] . ' cơ hội (' . vnd($r['value']) . ')', $o['reasons'])];
    }

    public static function salesBoard(): array
    {
        self::need(Perm::can('orders'), 'thành tích bán hàng (cần quyền Kinh doanh)');
        $me = (string) (Perm::me()['username'] ?? '');
        $all = SalesBoard::month();
        $rows = Perm::isManager() ? $all : array_values(array_filter($all, static fn ($r) => $r['user'] === $me));
        $comm = Commission::active();
        $rank = array_flip(array_column($all, 'user'));
        return [
            'thang' => date('m/Y'), 'den_ngay' => date('d/m'),
            'tong_doanh_so' => Perm::isManager() ? vnd(array_sum(array_column($all, 'rev'))) : null,
            'nhan_vien' => array_map(static fn ($r) => array_filter([
                'hang' => $rank[$r['user']] + 1, 'nhan_vien' => $r['name'], 'doanh_so' => vnd($r['rev']), 'so_don' => $r['orders'], 'da_thu' => vnd($r['paid']),
                'khach_moi' => $r['newc'], 'co_hoi_dang_mo' => $r['open'],
                'so_cung_ky_thang_truoc' => $r['trend'] !== null ? ($r['trend'] >= 0 ? '+' : '') . $r['trend'] . '%' : null,
                'hoa_hong_tam_tinh' => $comm && ($c = Commission::of($r)) !== null ? vnd($c) : null,
            ], static fn ($v) => $v !== null), $rows),
        ];
    }

    /** Tồn kho từng sản phẩm khớp tên / SKU: tồn, bán 30 ngày (TikTok, Shopee + đơn tay), đủ bán bao nhiêu ngày, hàng đang về, lô sắp hết hạn, nên nhập. */
    public static function stockOf(string $q): array
    {
        self::need(Perm::can('products'), 'Kho');
        $inc = Live::incoming();
        $lots = [];
        try {
            foreach (Expiry::lots(90) as $l) {
                $lots[$l['product_id']][] = ($l['lot'] !== '' ? 'lô ' . $l['lot'] . ' ' : '') . num($l['qty']) . ($l['days'] < 0 ? ' đã hết hạn từ ' : ' hết hạn ') . date('d/m/Y', strtotime($l['expiry'])) . ($l['days'] >= 0 ? ' (còn ' . $l['days'] . ' ngày)' : '');
            }
        } catch (Throwable) {
        }
        $out = [];
        foreach (array_slice(self::matchProducts($q), 0, 5) as $m) {
            $p = Records::find('products', (int) $m['id']);
            if (!$p) {
                continue;
            }
            $id = (int) $p['id'];
            $stock = (float) $p['stock'];
            $tt = (float) ($p['sold30'] ?? 0);
            $manual = 0.0;
            foreach (Records::query("SELECT items FROM ka_orders WHERE status <> 'Đã huỷ' AND order_date >= ? AND items LIKE ?", [date('Y-m-d', strtotime('-30 days')), '%"product_id":' . $id . '%']) as $o) {
                foreach (json_decode((string) $o['items'], true) ?: [] as $it) {
                    $manual += (int) ($it['product_id'] ?? 0) === $id ? (float) ($it['qty'] ?? 0) : 0;
                }
            }
            $sold = $tt + $manual;
            $perDay = $sold / 30;
            $days = $perDay > 0 ? (int) floor(max(0, $stock) / $perDay) : null;
            $min = (float) ($p['min_stock'] ?? 0);
            $need = $perDay > 0 ? (int) max(0, ceil($perDay * 45 - $stock - ($inc[$id] ?? 0))) : (int) max(0, ceil($min * 2 - $stock - ($inc[$id] ?? 0)));
            $unit = (string) ($p['unit'] ?? '');
            $out[] = array_filter([
                'san_pham' => $p['name'] . ($p['sku'] ? ' (' . $p['sku'] . ')' : ''), 'ton' => num($stock) . ($unit !== '' ? ' ' . $unit : ''), 'toi_thieu' => $min > 0 ? num($min) : null,
                'ban_30_ngay' => num($sold) . ($tt > 0 && $manual > 0 ? ' (các sàn ' . num($tt) . ', đơn tay ' . num($manual) . ')' : ''),
                'du_ban' => $stock <= 0 ? 'đã hết hàng' : ($days === null ? 'chưa có bán 30 ngày qua' : ($days > 365 ? 'đủ bán hơn 1 năm' : 'đủ bán ' . $days . ' ngày')),
                'dang_ve' => ($inc[$id] ?? 0) > 0 ? num($inc[$id]) . ' (đơn mua NCC đã đặt)' : null,
                'sap_het_han' => $lots[$id] ?? null,
                'nen_nhap' => $need > 0 && ($days === null ? $stock < $min : $days < 21) ? 'khoảng ' . num($need) . ($unit !== '' ? ' ' . $unit : '') . ' để đủ bán ~45 ngày' : null,
                'gia_nhap_ncc' => array_map(static fn ($x) => $x['name'] . ': ' . vnd($x['price']) . ' (' . $x['date'] . ')', array_values(array_slice(OrderPrint::supplierPrices($id)[$id] ?? [], 0, 3))) ?: null,
                'hay_mua_kem' => array_map(static fn ($x) => $x[1] . ' (' . $x[2] . ' đơn)', CrossSell::forProduct($id)) ?: null,
                'link' => url('ql', ['e' => 'products', 'id' => $id]),
            ], static fn ($v) => $v !== null && $v !== '');
        }
        return ['san_pham' => $out];
    }

    /** Giá theo loại khách cho sản phẩm khớp tên / SKU (tối đa 5). */
    public static function prices(string $q): array
    {
        self::need(Perm::can('orders'), 'giá bán (cần quyền Kinh doanh)');
        $conf = PriceTier::conf();
        $found = self::matchProducts($q, true);
        return [
            'chinh_sach' => array_map(static fn ($t) => PriceTier::label($t), $conf),
            'san_pham' => array_map(static fn ($p) => ['san_pham' => $p['name'] . ($p['sku'] ? ' (' . $p['sku'] . ')' : ''), 'gia_le' => vnd((float) $p['price']), 'gia_si' => vnd((float) ($p['wholesale_price'] ?: $p['price'])),
                'theo_loai' => array_filter(array_map(static fn ($t) => ($v = PriceTier::price((float) $p['price'], (float) $p['wholesale_price'], $t)) > 0 ? vnd($v) : null, $conf))], array_slice($found, 0, 5)),
        ];
    }

    /** Hồ sơ nhanh khách hàng theo tên / SĐT (nhân viên: chỉ khách mình phụ trách). */
    /** Tìm khách theo tên / SĐT (nhân viên chỉ trong khách mình phụ trách). @return list<array>|array{tim_thay:int,ghi_chu:string} */
    private static function findCustomers(string $q): array
    {
        $q = trim($q);
        $digits = preg_replace('/\D/', '', $q) ?? '';
        $args = [];
        if (preg_match('/(?:\+?84|0)\d{8,10}/', $digits, $m)) {
            $ph = CustomerView::phone($m[0]);
            $where = "REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '.', ''), '-', ''), '+', '') IN (?, ?)";
            $args = [$ph, '84' . substr($ph, 1)];
        } else {
            $n = AiOffline::plain($q);
            if (mb_strlen($n) < 2) {
                return ['tim_thay' => 0, 'ghi_chu' => 'Cần tên hoặc số điện thoại khách.'];
            }
            $where = 'name LIKE ?';
            $args = ['%' . $q . '%'];
        }
        if (!Perm::isManager()) {
            $where = "($where) AND owner = ?";
            $args[] = (string) (Perm::me()['username'] ?? '');
        }
        $rows = Records::query("SELECT * FROM ka_customers WHERE ($where) ORDER BY name LIMIT 4", $args);
        if (!$rows && !isset($ph)) {
            // tên không dấu / gõ thiếu dấu: so khớp sau khi bỏ dấu
            $n = AiOffline::plain($q);
            $all = Records::query('SELECT * FROM ka_customers' . (Perm::isManager() ? '' : ' WHERE owner = ?'), Perm::isManager() ? [] : [(string) (Perm::me()['username'] ?? '')]);
            $rows = array_slice(array_values(array_filter($all, static fn ($c) => str_contains(AiOffline::plain((string) $c['name']), $n))), 0, 4);
        }
        return $rows;
    }

    public static function customer(string $q): array
    {
        self::need(Perm::can('customers'), 'khách hàng (cần quyền Kinh doanh)');
        $rows = self::findCustomers($q);
        if (isset($rows['tim_thay'])) {
            return $rows;
        }
        $names = Users::names();
        $map = $rows ? CustomerView::tiers()['map'] : [];
        $out = [];
        foreach (array_slice($rows, 0, 3) as $c) {
            $d = CustomerView::data($c);
            $r = $d['rhythm'];
            $cr = Credit::status((int) $c['id']);
            $last = Records::query("SELECT code, order_date, total, status FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ' ORDER BY order_date DESC, id DESC LIMIT 1", [(int) $c['id']])[0] ?? null;
            $tier = $map[(int) $c['id']] ?? null;
            $buy = [];
            foreach (Records::query("SELECT items FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ' AND order_date >= ?", [(int) $c['id'], date('Y-m-d', strtotime('-365 day'))]) as $o) {
                foreach (json_decode((string) $o['items'], true) ?: [] as $it) {
                    if ((float) ($it['price'] ?? 0) > 0 && ($nm = trim((string) ($it['name'] ?? ''))) !== '') {
                        $buy[$nm] = ($buy[$nm] ?? 0) + (float) ($it['qty'] ?? 0);
                    }
                }
            }
            arsort($buy);
            $out[] = array_filter([
                'khach' => $c['name'], 'loai' => $c['kind'] ?? null, 'sdt' => $c['phone'] ?? null, 'phu_trach' => $names[$c['owner'] ?? ''] ?? ($c['owner'] ?? null),
                'hang' => $tier ? CustomerView::TIERS[$tier][0] : null,
                'so_don' => $r['orders'], 'tong_mua' => vnd((float) $r['total']), 'gia_tri_tb' => $r['orders'] ? vnd((float) $r['avg']) : null,
                'don_gan_nhat' => $last ? $last['code'] . ' ngày ' . date('d/m/Y', strtotime((string) $last['order_date'])) . ' · ' . vnd((float) $last['total']) . ' · ' . $last['status'] : null,
                'hay_mua' => $buy ? array_map(static fn ($k, $v) => $k . ' × ' . num($v), array_keys(array_slice($buy, 0, 3, true)), array_slice($buy, 0, 3, true)) : null,
                'nhip_mua' => $r['note'], 'du_kien_mua_lai' => $r['next'] ? date('d/m/Y', strtotime((string) $r['next'])) : null,
                'con_no' => $cr['debt'] > 0 ? vnd($cr['debt']) : null, 'no_qua_han' => $cr['overdue'] > 0 ? vnd($cr['overdue']) . ' (trễ ' . $cr['late_days'] . ' ngày)' : null,
                'han_muc' => $cr['limit'] > 0 ? vnd($cr['limit']) : null,
                'co_hoi_dang_mo' => $d['deals'] ? array_map(static fn ($x) => $x['name'] . ' (' . $x['stage'] . ', ' . vnd((float) $x['value']) . ')', $d['deals']) : null,
                'cskh_dang_mo' => $d['openCases'] ?: null,
                'sinh_nhat' => !empty($c['birthday']) ? date('d/m', strtotime((string) $c['birthday'])) : null,
                'hen_lien_he_lai' => !empty($c['next_contact']) ? date('d/m/Y', strtotime((string) $c['next_contact'])) . ((string) $c['next_contact'] <= date('Y-m-d') ? ' (đã tới hẹn)' : '') : null,
                'link' => url('ql', ['e' => 'customers', 'id' => (int) $c['id']]),
            ], static fn ($v) => $v !== null && $v !== '' && $v !== []);
        }
        return ['tim_thay' => count($rows), 'khach' => $out] + (count($rows) > 3 ? ['ghi_chu' => 'Có hơn 3 khách khớp, hãy nói rõ hơn (tên đầy đủ hoặc số điện thoại).'] : []);
    }

    /** Chấm công hôm nay + tổng hợp tháng (quản lý). */
    public static function attendance(): array
    {
        self::need(Attendance::canManage(), 'chấm công (chỉ quản lý)');
        $st = ['ok' => 'đúng giờ', 'late' => 'đi trễ', 'absent' => 'chưa vào ca', 'wait' => 'chưa tới giờ', 'leave' => 'nghỉ phép'];
        $hm = static fn ($v) => $v ? date('H:i', strtotime((string) $v)) : null;
        $c = Attendance::conf();
        $month = Attendance::month(date('Y-m'));
        usort($month, static fn ($a, $b) => [$b['late'], $b['absent']] <=> [$a['late'], $a['absent']]);
        return [
            'gio_lam' => $c['start'] . ' - ' . $c['end'] . ', cho trễ ' . $c['grace'] . ' phút' . ($c['sat'] ? ', làm thứ 7' : ', nghỉ thứ 7'),
            'da_dung_cham_cong' => Attendance::since() !== null,
            'hom_nay' => array_map(static fn ($r) => ['nhan_vien' => $r['name'], 'trang_thai' => $st[$r['status']], 'tre_phut' => $r['late'], 'vao_ca' => $hm($r['row']['in_at'] ?? null), 'ra_ca' => $hm($r['row']['out_at'] ?? null)], Attendance::today()),
            'thang_nay' => array_map(static fn ($r) => ['nhan_vien' => $r['name'], 'ngay_cong' => $r['present'] . '/' . $r['work'], 'lan_tre' => $r['late'], 'phut_tre' => $r['late_min'], 've_som' => $r['early'],
                'quen_ra_ca' => $r['no_out'], 'vang_khong_phep' => $r['absent'], 'nghi_phep' => $r['leave'], 'gio_lam' => $r['hours']], $month),
        ];
    }

    /** Phải thu khách (tuổi nợ, quá hạn) + phải trả NCC + dòng tiền 14 ngày. */
    public static function debts(): array
    {
        self::need(Perm::isManager() || Perm::can('tq-tai-chinh'), 'công nợ (chỉ quản lý / tài chính)');
        $ag = Live::debtAging(10);
        $out = [
            'phai_thu_top' => array_map(static fn ($r) => ['khach' => $r['name'], 'con_no' => self::money((float) $r['debt']), 'den_30_ngay' => self::money((float) $r['b30']), '31_60' => self::money((float) $r['b60']),
                '61_90' => self::money((float) $r['b90']), 'tren_90' => self::money((float) $r['b90p']), 'so_don' => (int) $r['orders'], 'don_cu_nhat' => $r['oldest'] ? date('d/m/Y', strtotime((string) $r['oldest'])) : null], $ag),
            'tong_phai_thu' => self::money((float) Records::scalar("SELECT COALESCE(SUM(total - COALESCE(paid,0)),0) FROM ka_orders WHERE status <> 'Đã huỷ' AND total - COALESCE(paid,0) > 0")),
            'khach_qua_han' => array_map(static fn ($r) => ['khach' => $r['name'], 'qua_han' => self::money((float) $r['overdue']), 'vuot_han_muc' => self::money((float) $r['over']), 'sdt' => $r['phone']], array_slice(Credit::risky(), 0, 10)),
            'phai_tra_ncc' => array_map(static fn ($s) => ['ncc' => $s['name'], 'con_phai_tra' => self::money((float) $s['total']), 'qua_han' => self::money((float) $s['overdue']), '7_ngay_toi' => self::money((float) $s['week']),
                'han_gan_nhat' => $s['next'] ? date('d/m/Y', strtotime((string) $s['next'])) : null], array_slice(Payables::bySupplier(), 0, 10)),
        ];
        $inv = Invoices::pending(10);
        $out['hoa_don_vat_cho_xuat'] = ['so_don' => Invoices::count(), 'cu_nhat' => array_map(static fn ($r) => ['don' => $r['code'], 'khach' => trim((string) $r['invoice_name']) ?: $r['name'], 'mst' => $r['tax_code'] ?: null, 'tong' => self::money((float) $r['total']), 'cho_ngay' => $r['days']], $inv)];
        $f = Payables::forecast(14);
        $out['dong_tien_14_ngay'] = ['ton_quy' => self::money($f['cash']), 'khach_den_han_tra' => self::money($f['in']), 'phai_tra_ncc' => self::money($f['out']), 'du_kien' => self::money($f['end'])];
        $out['link'] = url('tai-chinh');
        return $out;
    }

    private static function inbox(): array
    {
        self::need(Perm::can('tin-nhan-kh') || Perm::can('tin-nhan-kh'), 'hộp thư khách hàng');
        $counts = CsInbox::counts();
        $status = CsInbox::status();
        $out = [];
        foreach ($counts as $pf => $c) {
            $st = $status[$pf] ?? ['configured' => false, 'accounts' => []];
            $out[$pf] = ['hoi_thoai' => $c['total'], 'chua_doc' => $c['unread_convs'], 'tin_chua_doc' => $c['unread_msgs'], 'chua_tra_loi' => $c['unreplied'], 'co_tin_hom_nay' => $c['today'],
                'da_cau_hinh' => $st['configured'], 'tai_khoan' => array_map(static fn ($a) => ['ten' => $a['name'], 'dong_bo_luc' => $a['synced_at'] ? date('H:i d/m', $a['synced_at']) : null, 'loi' => $a['error']], $st['accounts'])];
        }
        return ['hop_thu' => $out, 'link' => url('tin-nhan-kh')];
    }

    private static function docs(array $in): array
    {
        self::need(Perm::can('docs'), 'Kho tri thức');
        $fmt = static fn (array $r, int $len): array => ['id' => (int) $r['id'], 'ten' => $r['title'], 'danh_muc' => $r['category'],
            'quyen_xem' => $r['access'] ?: 'Nội bộ', 'trang_thai' => $r['review'] ?: 'Đã duyệt', 'nguon' => (string) ($r['source'] ?? ''),
            'link' => (string) ($r['link'] ?? ''), 'noi_dung' => mb_substr((string) ($r['content'] ?? ''), 0, $len)
                . (mb_strlen((string) ($r['content'] ?? '')) > $len ? ' …(còn nữa, gọi lại với id để đọc đủ)' : '')];
        $id = (int) ($in['id'] ?? 0);
        if ($id > 0) { // đọc trọn 1 tài liệu
            $r = Records::find('docs', $id);
            if (!$r) {
                throw new AiToolError('Không có tài liệu #' . $id . ' (hoặc bạn không có quyền xem).');
            }
            return ['tai_lieu' => $fmt($r, 12000), 'link' => url('ql', ['e' => 'docs', 'id' => $id])];
        }
        $q = trim((string) ($in['tu_khoa'] ?? ''));
        $res = Records::list('docs', ['q' => $q, 'limit' => 6]);
        if (!$res['rows'] && $q !== '') { // không khớp cả cụm => tìm theo từng từ (từ dài trước)
            $words = array_values(array_filter(preg_split('/\s+/u', $q), static fn ($w) => mb_strlen($w) >= 3));
            usort($words, static fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
            foreach (array_slice($words, 0, 4) as $w) {
                $res = Records::list('docs', ['q' => $w, 'limit' => 6]);
                if ($res['rows']) {
                    break;
                }
            }
        }
        if (!$res['rows']) { // vẫn không có => đưa mục lục để chọn id
            $all = Records::list('docs', ['limit' => 60]);
            return ['tim' => $q, 'so_tai_lieu' => 0, 'ghi_chu' => 'Không tài liệu nào chứa từ khoá. Mục lục Kho tri thức bên dưới: chọn id phù hợp rồi gọi lại với id.',
                'muc_luc' => array_map(static fn ($r) => ['id' => (int) $r['id'], 'ten' => $r['title'], 'danh_muc' => $r['category'], 'trang_thai' => $r['review'] ?: 'Đã duyệt'], $all['rows'])];
        }
        return ['tim' => $q, 'so_tai_lieu' => $res['total'], 'tai_lieu' => array_map(static fn ($r) => $fmt($r, 3000), $res['rows'])];
    }

    // ------------------------------------------------------------------ AI Agent: hành động

    /** Tìm tài khoản theo tên đăng nhập / họ tên (không phân biệt dấu). */
    private static function who(string $q): string
    {
        $names = Users::names();
        $q = trim($q);
        if ($q === '' || in_array(mb_strtolower($q), ['tôi', 'toi', 'em', 'mình', 'minh', 'tao'], true)) {
            return Perm::me()['username'];
        }
        if (isset($names[$q]) || isset($names[strtolower($q)])) {
            return isset($names[$q]) ? $q : strtolower($q);
        }
        $p = AiOffline::plain($q);
        $hit = array_keys(array_filter($names, static fn ($n) => AiOffline::plain((string) $n) === $p));
        if (!$hit) {
            $hit = array_keys(array_filter($names, static fn ($n) => str_contains(AiOffline::plain((string) $n), $p)));
        }
        if (count($hit) === 1) {
            return (string) $hit[0];
        }
        if (!$hit) {
            throw new AiToolError("Không tìm thấy tài khoản '$q'. Hỏi lại người dùng tên đăng nhập hoặc họ tên đầy đủ.");
        }
        throw new AiToolError("Có nhiều người khớp '$q': " . implode(', ', array_map(static fn ($u) => $names[$u] . " ($u)", array_slice($hit, 0, 8))) . '. Hỏi lại người dùng là ai.');
    }

    private static function when(?string $v, string $what): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $t = strtotime(str_replace('T', ' ', $v));
        if ($t === false || !preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) {
            throw new AiToolError("$what '$v' không hợp lệ, cần dạng YYYY-MM-DD HH:MM.");
        }
        return date('Y-m-d H:i', $t);
    }

    /** @return array kết quả + link bản ghi */
    private static function saved(string $key, array $row, ?int $id = null): array
    {
        $d = Records::def($key);
        self::need(Perm::can(Perm::of($d)), $d['title']);
        [$newId, $err] = Records::save($key, $row, $id);
        if ($err) {
            throw new AiToolError('CRM từ chối: ' . $err);
        }
        return ['da_thuc_hien' => true, 'id' => (int) $newId, 'link' => url('ql', ['e' => $key, 'id' => (int) $newId])];
    }

    private static function newTask(array $in): array
    {
        $to = self::who((string) ($in['giao_cho'] ?? ''));
        $r = self::saved('tasks', ['title' => trim((string) $in['tieu_de']), 'assignee' => $to, 'deadline' => self::when($in['han'] ?? null, 'Hạn'),
            'priority' => $in['uu_tien'] ?? 'Bình thường', 'status' => 'Cần làm', 'description' => (string) ($in['mo_ta'] ?? '')]);
        return $r + ['viec' => trim((string) $in['tieu_de']), 'giao_cho' => Users::names()[$to] ?? $to];
    }

    private static function updateTask(array $in): array
    {
        $d = Records::def('tasks');
        $row = Records::find('tasks', (int) ($in['id'] ?? 0));
        if (!$row) {
            throw new AiToolError('Không có công việc #' . (int) ($in['id'] ?? 0) . '.');
        }
        self::need(Perm::canEdit($d, $row), 'quyền sửa công việc này (chỉ người được giao hoặc quản lý)');
        $new = [];
        foreach ($d['fields'] as $c => $f) {
            $new[$c] = $row[$c] ?? null;
        }
        if (!empty($in['trang_thai'])) {
            $new['status'] = $in['trang_thai'];
        }
        if (isset($in['tien_do'])) {
            $new['progress'] = max(0, min(100, (int) $in['tien_do']));
        }
        if (!empty($in['han'])) {
            $new['deadline'] = self::when($in['han'], 'Hạn');
        }
        if (($new['status'] ?? '') === 'Hoàn thành') {
            $new['progress'] = 100;
        }
        return self::saved('tasks', $new, (int) $row['id']) + ['viec' => $row['title'], 'trang_thai' => $new['status'], 'tien_do' => $new['progress']];
    }

    private static function setFollowUp(string $q, string $day): array
    {
        self::need(Perm::can('customers'), 'khách hàng (cần quyền Kinh doanh)');
        if ($day !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $day < date('Y-m-d') || strtotime($day) === false)) {
            throw new AiToolError('Ngày hẹn phải dạng YYYY-MM-DD, từ hôm nay trở đi.');
        }
        $rows = self::findCustomers($q);
        if (isset($rows['tim_thay']) || !$rows) {
            throw new AiToolError('Không tìm thấy khách "' . $q . '"' . (Perm::isManager() ? '' : ' trong khách bạn phụ trách') . '.');
        }
        if (count($rows) > 1) {
            throw new AiToolError('Có ' . count($rows) . ' khách khớp: ' . implode(', ', array_column($rows, 'name')) . '. Hỏi lại tên đầy đủ hoặc số điện thoại.');
        }
        $c = $rows[0];
        self::need(Perm::canEdit(Records::def('customers'), $c), 'quyền sửa khách này');
        $err = Records::setField('customers', (int) $c['id'], 'next_contact', $day, 'KA AI');
        if ($err !== null) {
            throw new AiToolError($err);
        }
        return ['da_luu' => true, 'khach' => $c['name'], 'hen_lien_he_lai' => $day !== '' ? date('d/m/Y', strtotime($day)) : 'đã xoá', 'link' => url('ql', ['e' => 'customers', 'id' => (int) $c['id']])];
    }

    private static function newEvent(array $in): array
    {
        $start = self::when($in['bat_dau'] ?? null, 'Giờ bắt đầu') ?? throw new AiToolError('Cần giờ bắt đầu.');
        $r = self::saved('events', ['title' => trim((string) $in['noi_dung']), 'start_at' => $start, 'end_at' => self::when($in['ket_thuc'] ?? null, 'Giờ kết thúc'),
            'location' => (string) ($in['dia_diem'] ?? ''), 'kind' => $in['loai'] ?? 'Họp', 'attendees' => (string) ($in['nguoi_tham_du'] ?? ''), 'note' => (string) ($in['ghi_chu'] ?? '')]);
        return $r + ['lich' => trim((string) $in['noi_dung']), 'luc' => $start];
    }

    private static function newDoc(array $in): array
    {
        $r = self::saved('docs', ['title' => trim((string) $in['tieu_de']), 'content' => (string) $in['noi_dung'], 'category' => $in['danh_muc'] ?? 'Khác',
            'access' => 'Nội bộ', 'review' => 'Chờ duyệt', 'source' => 'Soạn bởi AI AGENT KA theo yêu cầu của ' . Perm::me()['name']]);
        return $r + ['tai_lieu' => trim((string) $in['tieu_de'])];
    }

    private static function notify(array $in): array
    {
        $to = self::who((string) ($in['nguoi_nhan'] ?? ''));
        $body = trim((string) ($in['noi_dung'] ?? ''));
        if ($body === '') {
            throw new AiToolError('Thiếu nội dung thông báo.');
        }
        Notify::send($to, 'bell', Perm::me()['name'] . ' (qua AI AGENT KA): ' . mb_substr($body, 0, 500), url('ka-ai'));
        Records::log('tao', 'notifications', 0, 'AI AGENT KA gửi thông báo cho ' . (Users::names()[$to] ?? $to) . ': ' . mb_substr($body, 0, 150));
        return ['da_thuc_hien' => true, 'nguoi_nhan' => Users::names()[$to] ?? $to];
    }
}

final class AiToolError extends RuntimeException
{
}

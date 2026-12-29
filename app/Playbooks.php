<?php
declare(strict_types=1);

/**
 * "Bộ nhớ dự án" của Quản trị chiến lược.
 * - Mẫu kế hoạch (playbook) = cách KING ALAN đã triển khai các dự án thật (phương pháp chung, KHÔNG có tên khách hàng / số tiền / doanh số).
 * - Dự án cũ chi tiết (khách hàng, phí, chỉ tiêu doanh số...) nằm trong Kho tri thức (ka_docs danh mục "Bộ nhớ dự án") trên server, không nằm trong repo.
 * - CEO nói sơ qua một ý tưởng => chọn mẫu phù hợp + dự án cũ liên quan => bảng kế hoạch (giai đoạn, việc, hạn, KPI) + tự phân công đúng người.
 *   Có KA AI (ANTHROPIC_API_KEY) thì AI lập kế hoạch và dùng bộ nhớ này làm ngữ cảnh; chưa có thì lập ngay theo mẫu.
 */
final class Playbooks
{
    public const CATEGORY = 'Bộ nhớ dự án';

    /** Nhận diện phòng ban theo tên (chữ đã bỏ dấu). */
    private const DEPT_RX = [
        'bdh' => '/dieu hanh|ban giam doc|ceo/',
        'ecom' => '/ecom|tmdt|thuong mai dien tu/',
        'design' => '/design|thiet ke/',
        'mkt' => '/digital|marketing/',
        'mcn' => '/mcn|kol|koc|affiliate/',
        'media' => '/media|quay dung|san xuat noi dung/',
        'live' => '/\blive(stream)?\b/',
        'cskh' => '/cham soc|cskh/',
        'kho' => '/kho van|tai chinh/',
        'ketoan' => '/ke toan|tai chinh/',
    ];

    /**
     * Mẫu kế hoạch. Mỗi việc: [giai đoạn, đầu việc, phòng (khóa DEPT_RX), % bắt đầu, % hạn, ưu tiên, kết quả cần đạt, 'lead' = giao trưởng phòng].
     * @return array<string,array>
     */
    public static function all(): array
    {
        return [
            'brand-doi-tac' => [
                'name' => 'Tăng trưởng brand đối tác (agency 3 tháng)',
                'desc' => 'Nhận vận hành một brand: mở gian hàng qua link AM, kênh chính làm chuẩn, hệ sinh thái affiliate nhân bản, tối ưu theo dữ liệu, mở livestream khi đạt điều kiện.',
                'days' => 90,
                'keys' => ['doi tac', 'agency', 'brand moi', 'nhan brand', 'nhan van hanh', 'mo gian hang', 'link am', 'hop tac', 'khach hang moi', 'onboard', 'lens', '3 thang', 'thuong hieu doi tac', 'phan phoi'],
                'strategy' => "Lộ trình 3 tháng: **Tháng 1 – đặt nền** (gian hàng duyệt, đủ SKU, kho ảnh, kịch bản gốc), **Tháng 2 – phủ thị trường** (nhân bản format lên hệ sinh thái, đo từng format), **Tháng 3 – bứt tốc** (nhân rộng format win, mở livestream nếu đạt Go).\n"
                    . "- Kênh chính tạo \"chuẩn\" (20–30 video), affiliate biến chuẩn đó thành hàng trăm điểm chạm (50–100 kênh → 400–500 clip).\n"
                    . "- Kênh chia nhóm A (format ưu tiên) / B (duy trì) / C (thử nghiệm), rà lại hằng tuần theo dữ liệu.\n"
                    . "- Livestream chỉ mở khi đạt Go: ≥3 format đạt ngưỡng, tồn kho đủ, biên lợi nhuận đủ cho hoa hồng/voucher, tỷ lệ huỷ/hoàn an toàn.",
                'kpis' => [['Video kênh chính', '20–30 video / 8 tuần'], ['Kênh affiliate kích hoạt', '50–100 kênh'], ['Clip affiliate', '400–500 clip'], ['Gian hàng', 'duyệt & đủ SKU trong tháng 1'], ['Format win', '≥ 3 format trước khi mở live']],
                'risks' => ['Hồ sơ ngành hàng đặc thù (mỹ phẩm, thiết bị y tế...) duyệt chậm → xin đủ giấy tờ từ brand ngay tuần đầu.', 'Hết hàng khi format chạy → chốt tồn kho và tốc độ giao với brand trước tháng 2.', 'Nội dung vi phạm quy định quảng cáo ngành → duyệt kịch bản trước khi giao cho hệ sinh thái.', 'Giá chưa cạnh tranh → làm lại combo/voucher trước khi nhân rộng.'],
                'tasks' => [
                    ['Chuẩn bị', 'Chốt phạm vi, nhận hồ sơ pháp lý, chính sách giá – combo – hoa hồng từ brand', 'ecom', 0, 7, 'Cao', 'Có đủ giấy tờ theo yêu cầu sàn, bảng giá/combo, mức hoa hồng affiliate, ngân sách voucher.', 'lead'],
                    ['Chuẩn bị', 'Mở gian hàng qua link AM, mở ngành hàng, lên đủ SKU', 'ecom', 3, 15, 'Cao', 'Gian hàng được duyệt, đủ SKU theo màu/quy cách, điểm shop tốt.'],
                    ['Chuẩn bị', 'Chụp ảnh sàn từ mẫu thật: ảnh bìa, chi tiết, thuộc tính; mô tả chuẩn SEO', 'design', 3, 15, 'Cao', 'Bộ ảnh đủ cho từng SKU, đúng màu nhận diện brand.', 'lead'],
                    ['Chuẩn bị', 'Viết kịch bản kênh chính và chia format cho hệ sinh thái affiliate', 'mkt', 5, 15, 'Cao', 'Bộ kịch bản gốc + danh sách format (UGC, thuần sản phẩm, khuyến mãi, one-shot, unboxing, so sánh, trend).'],
                    ['Triển khai', 'Quay dựng 20–30 video chủ lực cho kênh chính', 'media', 10, 45, 'Cao', 'Video bán hàng, vlog, CTA rõ; đăng đều theo lịch.'],
                    ['Triển khai', 'Seeding kênh chính và lịch đăng hằng tuần', 'mkt', 15, 45, 'Bình thường', 'Kênh chính đăng đều, có số liệu view/tương tác từng video.'],
                    ['Triển khai', 'Gửi mẫu, phân phối format cho 50–100 kênh affiliate', 'mcn', 15, 45, 'Cao', 'Danh sách kênh đã kích hoạt, mỗi kênh nhận brief + mẫu.'],
                    ['Triển khai', 'Cài giá, combo, voucher; đăng ký chương trình sàn và flash sale', 'ecom', 15, 40, 'Bình thường', 'Giá/combo đúng chính sách đã chốt, có slot chương trình sàn.'],
                    ['Tối ưu', 'Đo view, click, đơn theo format – kênh – SKU; chia nhóm A/B/C', 'mkt', 40, 65, 'Cao', 'Bảng hiệu quả từng format, danh sách format tiềm năng.'],
                    ['Tối ưu', 'Loại format kém, chọn format win cho hệ sinh thái', 'mcn', 45, 65, 'Bình thường', 'Danh sách format win + kênh win.'],
                    ['Tối ưu', 'Giữ điểm shop: tồn kho, xác nhận đơn, tỷ lệ huỷ/hoàn, phản hồi khách', 'cskh', 30, 100, 'Bình thường', 'Điểm shop cao, tỷ lệ huỷ trong ngưỡng an toàn.'],
                    ['Nhân rộng', 'Nhân bản format win lên toàn hệ sinh thái (400–500 clip)', 'mcn', 65, 90, 'Cao', 'Đủ số clip theo KPI, tần suất cao trên kênh win.'],
                    ['Nhân rộng', 'Thử hook và góc tiếp cận mới (nhóm C)', 'media', 65, 90, 'Bình thường', 'Mỗi tuần ít nhất 1 format mới được thử.'],
                    ['Phát triển', 'Đánh giá Go/No-Go livestream', 'bdh', 75, 85, 'Cao', 'Quyết định có/không mở live dựa trên 4 điều kiện Go.', 'lead'],
                    ['Phát triển', 'Chuẩn bị livestream: kịch bản, host, bối cảnh, cơ cấu deal, lịch live', 'live', 80, 100, 'Bình thường', 'Mô hình livestream chạy được (nếu Go).'],
                    ['Phát triển', 'Báo cáo tháng cho brand: hiệu quả format/kênh, đề xuất giá – combo – nội dung', 'ecom', 90, 100, 'Cao', 'Báo cáo tổng kết + đề xuất giai đoạn tiếp theo.', 'lead'],
                ],
            ],
            'van-hanh-thang' => [
                'name' => 'Vận hành trọn gói 1 tháng cho brand (Ecom – Design – Marketing – Affiliate)',
                'desc' => 'Bốn phòng cùng build cho một brand trong một tháng: chương trình sàn, hình ảnh chuẩn brand, 2 kênh TikTok, livestream dài giờ, video affiliate in-house + creator, KOL/KOC.',
                'days' => 30,
                'keys' => ['tron goi', 'van hanh', 'thang', 'livestream', 'live', 'kenh tiktok', 'build kenh', 'xay kenh', 'kenh chinh', 'kenh phu', 'creator', 'video affiliate', 'koc', 'kol'],
                'strategy' => "Bốn phòng chạy song song cả tháng, dồn lực vào ngày sale đôi và dịp lễ:\n"
                    . "- **Ecom**: đăng ký và đẩy mạnh tất cả chương trình sàn, chạy quảng cáo cho phiên live.\n"
                    . "- **Design**: hình ảnh chuẩn màu sắc, đúng format brand.\n"
                    . "- **Marketing/Media**: 2 kênh TikTok (kênh chính: live + video chỉn chu; kênh phụ: review đời thường), livestream sàn dài giờ, 6 nhóm nội dung (POV, review, gợi ý quà, unbox/haul, mẹo trước–sau, trend/ASMR).\n"
                    . "- **Affiliate/MCN**: mạng lưới creator + đội in-house sản xuất clip, phiên live KOL/KOC từ quan hệ của King Alan.",
                'kpis' => [['Video TikTok 2 kênh', '~30 video / tháng'], ['Video affiliate', 'theo cam kết (in-house + creator)'], ['Giờ livestream', 'theo khung giờ cam kết mỗi ngày'], ['Phiên live KOL/KOC', '≥ 2 phiên / tháng'], ['Báo cáo tổng kết', 'ngày cuối tháng']],
                'risks' => ['Thiếu mẫu quay/mẫu live → gửi mẫu cho affiliate, KOL ngay tuần đầu.', 'Live dài giờ thiếu host → xếp ca trước, có người dự phòng.', 'Chi phí ads live vượt kế hoạch → báo cáo chi tiêu hằng ngày.'],
                'tasks' => [
                    ['Chuẩn bị', 'Chốt sản phẩm chủ lực, lịch chương trình sàn cả tháng', 'ecom', 0, 10, 'Cao', 'Danh sách SKU chủ lực, lịch ngày sale/dịp lễ.', 'lead'],
                    ['Chuẩn bị', 'Bộ hình ảnh chuẩn màu brand cho gian hàng và kênh', 'design', 0, 15, 'Cao', 'Banner, ảnh sản phẩm, khung live đúng nhận diện.', 'lead'],
                    ['Chuẩn bị', 'Tạo và setup 2 kênh TikTok (chính: live + video; phụ: review)', 'mkt', 0, 10, 'Cao', 'Hai kênh hoạt động, đúng định vị.'],
                    ['Chuẩn bị', 'Kế hoạch nội dung theo 6 nhóm (POV, review, gợi ý quà, unbox, mẹo, trend)', 'mkt', 0, 10, 'Bình thường', 'Lịch đăng video cả tháng cho 2 kênh.'],
                    ['Chuẩn bị', 'Gửi mẫu cho affiliate in-house, creator và KOL/KOC', 'mcn', 0, 15, 'Cao', 'Mẫu đến đủ người, có lịch đăng clip.'],
                    ['Chạy cả tháng', 'Đăng ký và đẩy mạnh chương trình sàn, giá deal cho ngày cao điểm', 'ecom', 5, 100, 'Cao', 'Có slot chương trình mỗi đợt sale.'],
                    ['Chạy cả tháng', 'Livestream sàn theo khung giờ cam kết', 'live', 5, 100, 'Cao', 'Đủ giờ live mỗi ngày, có báo cáo phiên.'],
                    ['Chạy cả tháng', 'Livestream TikTok 3–6 tiếng/ngày', 'live', 5, 100, 'Bình thường', 'Đủ giờ live, kịch bản theo ngày.'],
                    ['Chạy cả tháng', 'Chạy quảng cáo cho các phiên livestream', 'mkt', 5, 100, 'Bình thường', 'Chi tiêu đúng ngân sách, theo dõi hiệu quả theo phiên.'],
                    ['Chạy cả tháng', 'Sản xuất và đăng video cho 2 kênh TikTok', 'media', 5, 100, 'Bình thường', 'Đủ số video theo kế hoạch nội dung.'],
                    ['Chạy cả tháng', 'Sản xuất clip affiliate in-house và nghiệm thu clip creator', 'mcn', 10, 100, 'Cao', 'Đủ số clip theo cam kết, tập trung sản phẩm chủ lực.'],
                    ['Cao điểm', 'Phiên live KOL/KOC (kết nối từ quan hệ King Alan)', 'mcn', 30, 90, 'Bình thường', '≥ 2 phiên trong tháng, có số liệu phiên.'],
                    ['Chạy cả tháng', 'Chăm sóc khách: tin nhắn, đơn hàng, đánh giá', 'cskh', 5, 100, 'Bình thường', 'Phản hồi trong ngày, xử lý huỷ/hoàn.'],
                    ['Tổng kết', 'Báo cáo tổng kết tháng cho brand', 'ecom', 92, 100, 'Cao', 'Số liệu từng hạng mục + đề xuất tháng sau.', 'lead'],
                    ['Tổng kết', 'Đối soát phí dịch vụ, hoa hồng và xuất hoá đơn', 'ketoan', 95, 100, 'Bình thường', 'Bảng đối soát được hai bên xác nhận.'],
                ],
            ],
            'san-quy' => [
                'name' => 'Tăng trưởng gian hàng sàn theo quý',
                'desc' => 'Mục tiêu doanh số quý chia theo tháng/giai đoạn; nâng giá trị đơn, giữ tỷ lệ chuyển đổi khi lượt truy cập tăng, mở live có kế hoạch, giảm huỷ đơn, xin hỗ trợ từ sàn.',
                'days' => 90,
                'keys' => ['shopee', 'tiktok shop', 'lazada', 'gian hang', 'san', 'doanh so', 'quy', 'q1', 'q2', 'q3', 'q4', 'gia tri don', 'chuyen doi', 'luot truy cap', 'tang truong', 'mega sale', 'flash sale'],
                'strategy' => "Ba ưu tiên: **nâng giá trị đơn** (combo, voucher theo mốc), **giữ tỷ lệ đơn/lượt truy cập** khi traffic tăng (tối ưu trang sản phẩm chủ lực, quảng cáo theo ngưỡng hoà vốn), **mở live có kế hoạch** (live thử → 3 ca/ngày, kịch bản riêng ngày sale; đơn live/video/quảng cáo theo dõi riêng, không cộng trùng).\n"
                    . "- Mục tiêu từng tháng chia nhỏ theo giai đoạn (đầu tháng, ngày đôi, giữa tháng, cuối tháng); điều chỉnh sau mỗi đợt sale lớn.\n"
                    . "- Giảm huỷ đơn: cập nhật tồn kho hằng ngày, xác nhận đơn trong ngày, theo dõi lý do huỷ hằng tuần.",
                'kpis' => [['Doanh số', 'theo mục tiêu từng tháng CEO chốt'], ['Giá trị đơn trung bình', 'tăng so với quý trước'], ['Tỷ lệ đơn / lượt truy cập', 'giữ mức tháng tốt nhất'], ['Tỷ lệ huỷ đơn', 'giảm so với tháng trước'], ['Phiên live', '3 ca/ngày khi đủ nhân sự']],
                'risks' => ['Traffic tăng nhưng chuyển đổi giảm → tối ưu trang sản phẩm trước ngày sale.', 'Giá trị đơn giảm sau sale → combo theo mốc, gợi ý mua kèm.', 'Thiếu nhân sự live → bắt đầu 1 ca, tăng dần.'],
                'tasks' => [
                    ['Mục tiêu', 'Chốt mục tiêu doanh số từng tháng và phân bổ theo giai đoạn', 'bdh', 0, 5, 'Cao', 'Bảng mục tiêu tháng/giai đoạn + kịch bản thận trọng/tăng trưởng.', 'lead'],
                    ['Giá trị đơn', 'Dựng combo và voucher theo mốc giá trị đơn, gợi ý mua kèm', 'ecom', 3, 15, 'Cao', 'Combo/voucher lên trang chủ shop.', 'lead'],
                    ['Chuyển đổi', 'Tối ưu trang sản phẩm chủ lực: ảnh chính, video, tiêu đề, mô tả', 'design', 3, 25, 'Cao', 'Sản phẩm chủ lực cập nhật đủ trước đợt sale đầu tiên.'],
                    ['Chuyển đổi', 'Quảng cáo sàn tập trung sản phẩm chủ lực theo ngưỡng hoà vốn', 'mkt', 5, 100, 'Bình thường', 'Tăng ngân sách khi đạt hoà vốn, giảm khi thấp hơn; báo cáo tuần.'],
                    ['Live', 'Lên lịch live sàn (thử → 3 ca/ngày), kịch bản riêng ngày sale', 'live', 10, 100, 'Bình thường', 'Lịch ca live + kịch bản ngày đôi.'],
                    ['Chương trình sàn', 'Đăng ký slot chương trình, flash sale cho các ngày sale lớn', 'ecom', 5, 90, 'Cao', 'Có slot cho sản phẩm chủ lực mỗi đợt.'],
                    ['Vận hành', 'Cập nhật tồn kho hằng ngày, xác nhận đơn trong ngày', 'kho', 0, 100, 'Bình thường', 'Không hết hàng sản phẩm chủ lực, đơn xác nhận trong ngày.'],
                    ['Vận hành', 'Theo dõi lý do huỷ đơn và phản hồi khách hằng tuần', 'cskh', 0, 100, 'Bình thường', 'Báo cáo lý do huỷ mỗi tuần + đề xuất xử lý.'],
                    ['Hỗ trợ sàn', 'Làm việc với quản lý ngành hàng của sàn xin slot, voucher, hiển thị live', 'ecom', 5, 30, 'Bình thường', 'Danh sách hạng mục được sàn hỗ trợ.', 'lead'],
                    ['Báo cáo', 'Báo cáo tuần theo nguồn đơn (live / video / quảng cáo) và điều chỉnh', 'ecom', 10, 100, 'Bình thường', 'Báo cáo mỗi thứ Hai.', 'lead'],
                    ['Báo cáo', 'Tổng kết quý và kế hoạch quý sau', 'bdh', 95, 100, 'Cao', 'Báo cáo quý + mục tiêu quý mới.', 'lead'],
                ],
            ],
            'chien-dich-sale' => [
                'name' => 'Chiến dịch ngày sale / mùa lễ',
                'desc' => 'Một đợt sale ngắn (ngày đôi, Black Friday, Noel, Tết): deal, chương trình sàn, nội dung, live, KOC, tồn kho, CSKH giờ cao điểm.',
                'days' => 21,
                'keys' => ['sale', 'ngay doi', '11.11', '12.12', '1.1', 'tet', 'noel', 'giang sinh', 'black friday', 'chien dich', 'qua tang', 'mega', 'le', 'nam moi', '8/3', '20/10', 'valentine'],
                'strategy' => "Ba nhịp: **chuẩn bị** (deal, slot sàn, hình ảnh, mẫu cho KOC) → **khởi động** (teaser, countdown, quảng cáo) → **cao điểm** (live đêm sale, CSKH tăng ca) → **tổng kết** trong 3 ngày sau sale.",
                'kpis' => [['Doanh số đợt sale', 'theo mục tiêu CEO chốt'], ['Đơn ngày cao điểm', 'so với đợt sale trước'], ['Tỷ lệ huỷ', 'không tăng'], ['Video/KOC', 'đủ số lượng trước ngày sale']],
                'risks' => ['Hết hàng giữa sale → chốt tồn kho trước 7 ngày.', 'Quá tải tin nhắn → kịch bản trả lời nhanh, tăng ca CSKH.'],
                'tasks' => [
                    ['Chuẩn bị', 'Chọn sản phẩm/combo chủ lực và giá deal', 'ecom', 0, 15, 'Cao', 'Bảng deal đã CEO duyệt.', 'lead'],
                    ['Chuẩn bị', 'Đăng ký chương trình sàn, voucher, flash sale', 'ecom', 5, 30, 'Cao', 'Có slot chương trình.'],
                    ['Chuẩn bị', 'Thiết kế banner, khung live, ảnh chiến dịch', 'design', 5, 40, 'Cao', 'Bộ hình ảnh chiến dịch.', 'lead'],
                    ['Chuẩn bị', 'Gửi mẫu và brief cho KOC/affiliate', 'mcn', 5, 40, 'Bình thường', 'Danh sách KOC nhận mẫu, lịch đăng.'],
                    ['Chuẩn bị', 'Chốt tồn kho và năng lực đóng gói cho ngày cao điểm', 'kho', 10, 60, 'Cao', 'Đủ hàng, đủ người đóng gói.'],
                    ['Khởi động', 'Video teaser, countdown trên các kênh', 'media', 40, 85, 'Bình thường', 'Đăng đủ video trước ngày sale.'],
                    ['Khởi động', 'Lịch đăng và quảng cáo đẩy chiến dịch', 'mkt', 50, 95, 'Bình thường', 'Ngân sách và lịch chạy rõ ràng.'],
                    ['Cao điểm', 'Livestream đêm sale', 'live', 90, 95, 'Cao', 'Phiên live đúng kịch bản.'],
                    ['Cao điểm', 'Kịch bản và tăng ca CSKH giờ cao điểm', 'cskh', 80, 100, 'Bình thường', 'Phản hồi nhanh, ghi nhận lý do huỷ.'],
                    ['Tổng kết', 'Báo cáo sau chiến dịch và bài học cho đợt sau', 'ecom', 95, 100, 'Cao', 'Báo cáo trong 3 ngày sau sale.', 'lead'],
                ],
            ],
            'ra-mat-san-pham' => [
                'name' => 'Phát triển & ra mắt sản phẩm mới',
                'desc' => 'Quy trình 6 bước của King Alan: Market insight → Sourcing → OEM/ODM → Hoàn thiện sản phẩm → Branding → Go-to-market.',
                'days' => 120,
                'keys' => ['san pham moi', 'ra mat', 'launch', 'oem', 'odm', 'sourcing', 'phat trien san pham', 'sku moi', 'dong san pham', 'bao bi', 'cong thuc', 'nha may'],
                'strategy' => "Đi đủ 6 bước, mỗi bước có mốc nghiệm thu: **Market insight** (khoảng trống thị trường) → **Sourcing** (nguồn cung) → **OEM/ODM** (mẫu thử) → **Hoàn thiện** (công thức, bao bì, hồ sơ công bố) → **Branding** (tên, câu chuyện, hình ảnh) → **Go-to-market** (gian hàng, KOC, nội dung ra mắt).",
                'kpis' => [['Mẫu thử đạt', 'trước mốc OEM'], ['Hồ sơ công bố', 'xong trước ngày ra mắt'], ['KOC review ra mắt', '≥ 30 kênh'], ['Đánh giá đầu tiên', '≥ 4.8 sao']],
                'risks' => ['Hồ sơ công bố chậm → nộp song song khi chốt công thức.', 'Giá vốn vượt dự kiến → CFO duyệt giá vốn trước khi đặt hàng.'],
                'tasks' => [
                    ['Market insight', 'Nghiên cứu khoảng trống thị trường, đối thủ, giá bán', 'mkt', 0, 10, 'Cao', 'Báo cáo insight + đề xuất định vị.', 'lead'],
                    ['Sourcing', 'Tìm nhà cung cấp/nhà máy, xin báo giá và mẫu', 'kho', 5, 25, 'Cao', '≥ 3 báo giá so sánh.', 'lead'],
                    ['OEM/ODM', 'Thử mẫu, chốt công thức/quy cách với nhà máy', 'bdh', 20, 45, 'Cao', 'Mẫu đạt được CEO duyệt.', 'lead'],
                    ['Hoàn thiện', 'Tính giá vốn, giá bán, combo; CFO duyệt', 'ketoan', 35, 50, 'Cao', 'Bảng giá đã duyệt.', 'lead'],
                    ['Hoàn thiện', 'Thiết kế bao bì và hồ sơ công bố sản phẩm', 'design', 40, 70, 'Cao', 'File in bao bì + hồ sơ nộp.', 'lead'],
                    ['Branding', 'Tên, câu chuyện, bộ ảnh và video giới thiệu', 'media', 60, 85, 'Bình thường', 'Bộ nội dung ra mắt.'],
                    ['Go-to-market', 'Lên gian hàng, SKU, giá, voucher ra mắt', 'ecom', 80, 95, 'Cao', 'Gian hàng sẵn sàng ngày ra mắt.', 'lead'],
                    ['Go-to-market', 'Gửi mẫu KOC/affiliate review ra mắt', 'mcn', 80, 100, 'Bình thường', '≥ 30 kênh review.'],
                    ['Go-to-market', 'Kịch bản tư vấn sản phẩm mới cho CSKH', 'cskh', 85, 95, 'Bình thường', 'Bộ câu hỏi thường gặp.'],
                ],
            ],
            'xay-kenh' => [
                'name' => 'Xây kênh nội dung / thương hiệu',
                'desc' => 'Định vị kênh, kịch bản, quay dựng, lịch đăng đều, đo lường theo format, mở live khi kênh ổn định.',
                'days' => 60,
                'keys' => ['kenh', 'youtube', 'fanpage', 'noi dung', 'content', 'follow', 'thuong hieu ca nhan', 'video', 'tiktok', 'facebook', 'reels'],
                'strategy' => "Kênh chạy theo vòng **Sản xuất → Phân phối → Đo lường → Nhân rộng**: thử nhiều format trong 2–3 tuần đầu, giữ format win, bỏ format kém, mở live khi kênh đã có nhịp.",
                'kpis' => [['Video đăng', 'theo lịch mỗi tuần'], ['Follower', 'theo mục tiêu CEO'], ['Format win', '≥ 3 format']],
                'risks' => ['Đăng không đều → lịch quay theo lô, có video dự phòng.'],
                'tasks' => [
                    ['Định vị', 'Định vị kênh, chân dung người xem, nhóm nội dung', 'mkt', 0, 10, 'Cao', 'Tài liệu định vị kênh.', 'lead'],
                    ['Định vị', 'Bộ nhận diện kênh: ảnh đại diện, ảnh bìa, khung video', 'design', 0, 15, 'Bình thường', 'Bộ nhận diện kênh.'],
                    ['Sản xuất', 'Kịch bản lô video đầu tiên', 'mkt', 5, 20, 'Cao', 'Kịch bản 2 tuần đầu.'],
                    ['Sản xuất', 'Quay dựng và đăng theo lịch', 'media', 10, 100, 'Cao', 'Đăng đúng lịch.'],
                    ['Đo lường', 'Đo hiệu quả từng format mỗi tuần, chọn format win', 'mkt', 30, 100, 'Bình thường', 'Báo cáo tuần.'],
                    ['Nhân rộng', 'Hợp tác KOC/affiliate nhân bản format win', 'mcn', 50, 100, 'Bình thường', 'Danh sách kênh hợp tác.'],
                    ['Nhân rộng', 'Mở livestream khi kênh ổn định', 'live', 70, 100, 'Bình thường', 'Lịch live định kỳ.'],
                ],
            ],
            'chung' => [
                'name' => 'Kế hoạch chung',
                'desc' => 'Khung chung cho ý tưởng chưa khớp mẫu nào: mục tiêu → kế hoạch → nguồn lực → triển khai → đo lường → báo cáo.',
                'days' => 30,
                'keys' => [],
                'strategy' => "Đi theo 5 bước có mốc nghiệm thu: **Mục tiêu** → **Kế hoạch chi tiết** → **Chuẩn bị nguồn lực** → **Triển khai & đo lường hằng tuần** → **Báo cáo, tối ưu**.",
                'kpis' => [['Mục tiêu chính', 'CEO chốt khi duyệt'], ['Tiến độ việc', '100% đúng hạn']],
                'risks' => ['Mục tiêu chưa rõ → chốt chỉ tiêu đo được ngay tuần đầu.'],
                'tasks' => [
                    ['Mục tiêu', 'Làm rõ mục tiêu, chỉ tiêu đo được và ngân sách', 'bdh', 0, 10, 'Cao', 'Mục tiêu và ngân sách được CEO chốt.', 'lead'],
                    ['Kế hoạch', 'Lập kế hoạch chi tiết và phân việc từng phòng', 'ecom', 5, 20, 'Cao', 'Kế hoạch chi tiết có người, có hạn.', 'lead'],
                    ['Chuẩn bị', 'Chuẩn bị hình ảnh và nội dung cần thiết', 'design', 15, 40, 'Bình thường', 'Bộ hình ảnh/nội dung.'],
                    ['Triển khai', 'Triển khai truyền thông và nội dung', 'mkt', 30, 90, 'Bình thường', 'Nội dung chạy đúng lịch.'],
                    ['Triển khai', 'Triển khai bán hàng trên kênh', 'ecom', 30, 90, 'Bình thường', 'Kênh bán sẵn sàng.'],
                    ['Báo cáo', 'Báo cáo kết quả và đề xuất tối ưu', 'bdh', 90, 100, 'Cao', 'Báo cáo cuối kỳ.', 'lead'],
                ],
            ],
        ];
    }

    // ------------------------------------------------------------------ Nhận diện từ câu nói của CEO

    private static function plain(string $s): string
    {
        return AiOffline::plain($s);
    }

    /** Chọn mẫu khớp nhất. @return array{0:string,1:int} [khóa, điểm] */
    public static function match(string $text): array
    {
        $t = ' ' . self::plain($text) . ' ';
        $best = ['chung', 0];
        foreach (self::all() as $k => $p) {
            $score = 0;
            foreach ($p['keys'] as $kw) {
                if (str_contains($t, ' ' . $kw) || str_contains($t, $kw . ' ')) {
                    $score += str_contains($kw, ' ') ? 3 : 2;
                }
            }
            if ($score > $best[1]) {
                $best = [$k, $score];
            }
        }
        return $best;
    }

    /** Thương hiệu nhắc tới trong câu (nếu có). */
    public static function brand(string $text): ?string
    {
        $t = self::plain($text);
        return match (true) {
            (bool) preg_match('/\bqp\b|cosmetique|bong tay trang|nuoc tay trang/', $t) => 'Q.P Cosmétique',
            (bool) preg_match('/alan farm|rong bien|granola|chuoi/', $t) => 'ALAN Farm',
            (bool) preg_match('/kingalan home|king alan home|gia dung|smart home/', $t) => 'KINGALAN Home',
            (bool) preg_match('/vua muc|muc phu quoc|hai dao/', $t) => 'Vua Mực',
            default => null,
        };
    }

    /** Thời hạn trong câu: "trong 3 tháng", "45 ngày", "2 tuần", "trước 31/12", "đến 15/1/2027". @return array{days:?int,deadline:?string} */
    public static function timing(string $text, ?int $now = null): array
    {
        $now ??= time();
        $t = self::plain($text);
        $out = ['days' => null, 'deadline' => null];
        if (preg_match('/(truoc|den|han|het|xong truoc|hoan thanh truoc)\s*(ngay\s*)?(\d{1,2})[\/.-](\d{1,2})(?:[\/.-](\d{2,4}))?/', $t, $m)) {
            $y = isset($m[5]) && $m[5] !== '' ? (int) $m[5] : (int) date('Y', $now);
            $y = $y < 100 ? 2000 + $y : $y;
            if (checkdate((int) $m[4], (int) $m[3], $y)) {
                $ts = mktime(0, 0, 0, (int) $m[4], (int) $m[3], $y);
                if ($ts < $now && (!isset($m[5]) || $m[5] === '')) {
                    $ts = mktime(0, 0, 0, (int) $m[4], (int) $m[3], $y + 1);
                }
                $out['deadline'] = date('Y-m-d', $ts);
                $out['days'] = max(3, (int) ceil(($ts - strtotime('today', $now)) / 86400));
                return $out;
            }
        }
        if (preg_match('/(\d{1,3})\s*(ngay|tuan|thang)\b/', $t, $m)) {
            $n = (int) $m[1];
            $out['days'] = max(3, min(365, $m[2] === 'ngay' ? $n : ($m[2] === 'tuan' ? $n * 7 : $n * 30)));
        } elseif (preg_match('/\b(mot|hai|ba|bon|sau)\s*(tuan|thang)\b/', $t, $m)) {
            $n = ['mot' => 1, 'hai' => 2, 'ba' => 3, 'bon' => 4, 'sau' => 6][$m[1]];
            $out['days'] = $m[2] === 'tuan' ? $n * 7 : $n * 30;
        } elseif (preg_match('/\bthang (\d{1,2})(?:[\/ ](\d{4}))?\b/', $t, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            // "tháng 1/2027" => cả tháng đó
            $y = isset($m[2]) ? (int) $m[2] : (int) date('Y', $now);
            $end = mktime(0, 0, 0, (int) $m[1] + 1, 0, $y);
            if ($end < $now && !isset($m[2])) {
                $end = mktime(0, 0, 0, (int) $m[1] + 1, 0, $y + 1);
            }
            $out['deadline'] = date('Y-m-d', $end);
            $out['days'] = max(3, (int) ceil(($end - strtotime('today', $now)) / 86400));
        }
        return $out;
    }

    /** Tiêu đề ngắn từ câu nói (câu đầu, tối đa 120 ký tự). */
    public static function title(string $text): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $text));
        $first = preg_split('/(?<=[.!?\n])\s|\n/u', $t)[0] ?? $t;
        $first = rtrim($first, '.!? ');
        return mb_strlen($first) > 120 ? rtrim(mb_substr($first, 0, 117)) . '…' : ($first !== '' ? mb_strtoupper(mb_substr($first, 0, 1)) . mb_substr($first, 1) : 'Ý tưởng mới');
    }

    // ------------------------------------------------------------------ Phòng ban & nhân sự

    /** @return array<string,int> khóa phòng => id phòng ban trong CSDL */
    public static function deptMap(): array
    {
        $map = [];
        foreach (Records::options('departments') as $id => $name) {
            $n = self::plain($name);
            foreach (self::DEPT_RX as $k => $rx) {
                if (!isset($map[$k]) && preg_match($rx, $n)) {
                    // "Tài chính, Kế toán và Kho vận" khớp cả kho lẫn kế toán; phòng "Kế toán" riêng (nếu có) ưu tiên cho khóa ketoan
                    $map[$k] = (int) $id;
                }
            }
            if (preg_match('/^ke toan$/', $n)) {
                $map['ketoan'] = (int) $id;
            }
        }
        return $map;
    }

    /** Nhân sự đang làm (có mã) theo phòng, kèm số việc đang mở để chia đều. @return array<int,list<array>> */
    public static function staffByDept(): array
    {
        $rows = Records::query("SELECT e.id, e.code, e.name, e.position, e.username, e.department_id,
                (SELECT COUNT(*) FROM ka_tasks k WHERE k.assignee = e.username AND k.status NOT IN ('Hoàn thành','Tạm dừng')) open_tasks
            FROM ka_employees e WHERE e.code IS NOT NULL AND e.code <> '' AND (e.status IS NULL OR e.status <> 'Nghỉ việc') ORDER BY e.code");
        $names = Users::names();
        $out = [];
        foreach ($rows as $r) {
            $r['has_account'] = $r['username'] && isset($names[$r['username']]);
            $out[(int) $r['department_id']][] = $r;
        }
        return $out;
    }

    /**
     * Chọn người cho một việc: 'lead' => trưởng phòng; còn lại => người trong phòng (có tài khoản) đang ít việc nhất.
     * $load đếm thêm số việc đã chia trong kế hoạch này để không dồn hết cho một người.
     * @return array{0:?string,1:string} [username, "KA004 Tên"]
     */
    public static function pick(?int $deptId, bool $lead, array $staff, array &$load): array
    {
        if (!$deptId) {
            return [null, ''];
        }
        if ($lead && ($u = Ideas::deptHead($deptId))) {
            $load[$u] = ($load[$u] ?? 0) + 1;
            $e = Records::query('SELECT code, name FROM ka_employees WHERE username = ? LIMIT 1', [$u])[0] ?? null;
            return [$u, $e ? $e['code'] . ' ' . $e['name'] : ''];
        }
        $cands = array_values(array_filter($staff[$deptId] ?? [], static fn ($s) => $s['has_account']));
        if (!$cands) {
            $any = $staff[$deptId][0] ?? null;
            return [Ideas::deptHead($deptId), $any ? $any['code'] . ' ' . $any['name'] : ''];
        }
        usort($cands, static fn ($a, $b) => [($load[$a['username']] ?? 0) + (int) $a['open_tasks'], $a['code']] <=> [($load[$b['username']] ?? 0) + (int) $b['open_tasks'], $b['code']]);
        $s = $cands[0];
        $load[$s['username']] = ($load[$s['username']] ?? 0) + 1;
        return [$s['username'], $s['code'] . ' ' . $s['name']];
    }

    // ------------------------------------------------------------------ Bộ nhớ dự án cũ (Kho tri thức)

    /** Dự án cũ trong Kho tri thức liên quan tới câu nói (khớp từ khoá), mới nhất trước. @return list<array{id:int,title:string,content:string,score:int}> */
    public static function memories(string $text, int $limit = 3): array
    {
        if (!Records::ready()) {
            return [];
        }
        $rows = Records::query("SELECT id, title, content FROM ka_docs WHERE category = ? AND (access IS NULL OR access <> 'Riêng tôi') ORDER BY updated_at DESC LIMIT 60", [self::CATEGORY]);
        $words = array_filter(array_unique(explode(' ', preg_replace('/[^a-z0-9 ]/', ' ', self::plain($text)))), static fn ($w) => strlen($w) >= 3);
        $stop = ['cho', 'cua', 'voi', 'nhung', 'trong', 'mot', 'cac', 'lam', 'thang', 'nam', 'ngay', 'can', 'khong', 'duoc', 'nay', 'the', 'hay', 'anh', 'em', 'chi'];
        $words = array_diff($words, $stop);
        foreach ($rows as &$r) {
            $hay = self::plain($r['title'] . ' ' . mb_substr((string) $r['content'], 0, 6000));
            $r['score'] = 0;
            foreach ($words as $w) {
                $r['score'] += substr_count($hay, $w) > 0 ? (str_contains(self::plain($r['title']), $w) ? 3 : 1) : 0;
            }
        }
        unset($r);
        $rows = array_values(array_filter($rows, static fn ($r) => $r['score'] > 0));
        usort($rows, static fn ($a, $b) => $b['score'] <=> $a['score']);
        return array_slice($rows, 0, $limit);
    }

    /** Ngữ cảnh "bộ nhớ" gửi cho KA AI khi lập kế hoạch. */
    public static function prompt(string $text): string
    {
        [$key] = self::match($text);
        $p = self::all()[$key];
        $out = "BỘ NHỚ DỰ ÁN CỦA KING ALAN (dùng làm khuôn, điều chỉnh theo ý tưởng mới):\n"
            . 'Mẫu kế hoạch gần nhất: ' . $p['name'] . ' – ' . $p['desc'] . "\nChiến lược mẫu:\n" . $p['strategy'] . "\nCác đầu việc mẫu (giai đoạn · việc · phòng):\n"
            . implode("\n", array_map(static fn ($t) => '- ' . $t[0] . ' · ' . $t[1] . ' · ' . $t[2], $p['tasks'])) . "\n";
        foreach (self::memories($text) as $m) {
            $out .= "\nDỰ ÁN THẬT ĐÃ LÀM: " . $m['title'] . "\n" . mb_substr(trim((string) $m['content']), 0, 2500) . "\n";
        }
        return $out;
    }

    // ------------------------------------------------------------------ Lập kế hoạch theo mẫu (không cần KA AI)

    /** Mục tiêu theo mốc: mỗi giai đoạn xong trước ngày nào (theo hạn việc cuối của giai đoạn). @return list<string> */
    public static function milestones(array $tasks): array
    {
        $end = [];
        foreach ($tasks as $t) {
            $ph = (string) ($t['phase'] ?? '');
            if ($ph !== '' && $t['due']) {
                $end[$ph] = max($end[$ph] ?? '', $t['due']);
            }
        }
        $out = [];
        foreach ($end as $ph => $d) {
            $n = count(array_filter($tasks, static fn ($t) => ($t['phase'] ?? '') === $ph));
            $out[] = 'Xong giai đoạn "' . $ph . '" (' . $n . ' việc) trước ' . date('d/m/Y', strtotime($d));
        }
        return $out;
    }

    /**
     * @param array $idea dòng ka_ideas (title, description, deadline, brand, department_id)
     * @return array{analysis:string,plan:array,playbook:string}
     */
    public static function draft(array $idea, ?string $key = null): array
    {
        $text = trim(($idea['title'] ?? '') . "\n" . ($idea['description'] ?? ''));
        $key ??= self::match($text)[0];
        $pb = self::all()[$key] ?? self::all()['chung'];
        $timing = self::timing($text);
        $start = strtotime('today');
        $deadline = !empty($idea['deadline']) ? strtotime((string) $idea['deadline']) : ($timing['deadline'] ? strtotime($timing['deadline']) : null);
        $days = $deadline ? max(3, (int) ceil(($deadline - $start) / 86400)) : ($timing['days'] ?? $pb['days']);
        $depts = self::deptMap();
        $staff = self::staffByDept();
        $load = [];
        $tasks = [];
        foreach ($pb['tasks'] as $t) {
            [$phase, $title, $dk, , $endPct, $pri, $desc] = $t;
            $lead = ($t[7] ?? '') === 'lead';
            if ($dk === 'live' && empty($staff[$depts['live'] ?? 0])) {
                $dk = 'media'; // phòng Livestream chưa có người => Media làm như trước
            }
            $deptId = $depts[$dk] ?? ($depts['bdh'] ?? null);
            [$user, $suggest] = self::pick($deptId, $lead, $staff, $load);
            $due = $start + (int) max(1, round($days * $endPct / 100)) * 86400;
            if ($deadline && $due > $deadline) {
                $due = $deadline;
            }
            $tasks[] = ['phase' => $phase, 'title' => $title, 'department_id' => $deptId, 'assignee' => $user, 'due' => date('Y-m-d', $due),
                'priority' => $pri, 'description' => $desc, 'suggest' => $suggest];
        }
        $mem = self::memories($text);
        $strategy = $pb['strategy'];
        if ($mem) {
            $strategy .= "\n\n**Dự án cũ tham khảo trong Bộ nhớ dự án:**\n" . implode("\n", array_map(static fn ($m) => '- ' . $m['title'], $mem));
        }
        $analysis = "### Lập theo mẫu \"" . $pb['name'] . "\"\n"
            . '- ' . $pb['desc'] . "\n"
            . '- Thời gian: ' . $days . ' ngày (' . date('d/m/Y', $start) . ' → ' . date('d/m/Y', $start + $days * 86400) . ')' . ($deadline ? ', theo hạn anh/chị nêu.' : ', theo độ dài chuẩn của mẫu.') . "\n"
            . '- Phân công: việc điều phối giao trưởng phòng; việc thực hiện chia đều cho người ít việc đang mở nhất trong phòng.' . "\n"
            . '- Đây là bản nháp theo mẫu (KA AI ' . (Ai::ready() ? 'có thể lập lại chi tiết hơn' : 'chưa kết nối') . '). Sửa thoải mái trước khi gửi CEO duyệt.';
        return [
            'analysis' => $analysis,
            'playbook' => $key,
            'plan' => ['strategy' => $strategy, 'objectives' => self::milestones($tasks),
                'kpis' => array_map(static fn ($k) => ['name' => $k[0], 'target' => $k[1]], $pb['kpis']), 'risks' => $pb['risks'], 'tasks' => $tasks,
                'template' => ['key' => $key, 'name' => $pb['name'], 'at' => date('Y-m-d H:i:s')]],
        ];
    }
}

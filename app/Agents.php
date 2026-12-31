<?php
declare(strict_types=1);

/**
 * AI AGENT KA: 5 agent chuyên việc, chạy bằng dữ liệu thật trong CRM + Claude (khi có khoá).
 * Mỗi lượt chạy lưu ở ka_agent_runs (ai chạy, đầu vào, kết quả, trạng thái) và ghi nhật ký.
 */
final class Agents
{
    /**
     * key => [tên, biểu tượng, mô tả, nhóm]. Thứ tự = thứ tự trên trang AI AGENT KA.
     * Trường nhập (form) xem fields().
     */
    public const LIST = [
        'tong-hop' => ['Tổng hợp cho CEO (kết luận cuối)', 'brain', 'Chạy sau cùng mỗi sáng: đọc kết quả của tất cả agent (doanh số, đối thủ, giá, quảng cáo, tồn kho, khách hàng, nội dung) cùng điểm nghẽn vận hành, dòng tiền 14 ngày, ngân sách chi trong CRM rồi chốt một kết luận: tình hình, 5 việc ưu tiên hôm nay, ai làm, đo bằng gì.', 'Điều hành'],
        'tang-truong' => ['Tăng trưởng Q.P (số 1 bông tẩy trang)', 'trending', 'Trực 24/7: phân tích từng SKU (bán, lãi, giá vốn, tồn), sản phẩm mới, thị trường và đối thủ; mỗi ngày giao CEO 5–7 việc cụ thể để tăng doanh số và lợi nhuận không dựa vào KOL / quảng cáo, rồi đo hiệu quả việc đã làm.', 'Điều hành'],
        'bao-cao' => ['Báo cáo sáng cho CEO', 'chart', 'Mỗi sáng 8:00 tự gửi CEO: doanh số hôm qua, kênh / shop nào tăng giảm, sản phẩm bán chạy, tồn kho, phiên live và 3 việc nên làm hôm nay.', 'Điều hành'],
        'chien-luoc' => ['Chiến lược & phân tích đối thủ', 'crown', 'Tìm thông tin đối thủ trên web, đặt cạnh số liệu thật của mình, tư vấn CEO chiến lược cụ thể có bước làm và KPI.', 'Điều hành'],
        'doi-thu' => ['Theo dõi đối thủ', 'eye', 'Quét Shopee, TikTok Shop, Lazada và Google: giá, khuyến mãi, sản phẩm mới của các shop bông tẩy trang đối thủ (tự tìm đối thủ nếu chưa có danh sách); tự chạy mỗi sáng, báo khi có biến động.', 'Điều hành'],
        'gia-km' => ['Tối ưu giá & khuyến mãi', 'coins', 'Gợi ý mức giá, combo, voucher, flash sale từ doanh số thật và giá đối thủ.', 'Bán hàng'],
        'quang-cao' => ['Phân tích quảng cáo', 'megaphone', 'Đọc hiệu quả từng chiến dịch quảng cáo (lãi / lỗ thật), chỉ ra chiến dịch cần tắt và chiến dịch nên tăng ngân sách.', 'Bán hàng'],
        'cskh' => ['Trả lời khách', 'headset', 'Tư vấn sản phẩm, báo giá, chốt đơn, xin SĐT / địa chỉ cho tin nhắn Fanpage, TikTok Shop, Shopee: bấm "AI soạn trả lời" trong hộp thư CSKH.', 'Khách hàng'],
        'khach-cu' => ['Chăm sóc khách cũ', 'users', 'Lọc khách đã mua 1–2 tháng trước (sắp dùng hết bông) và khách thân thiết, soạn tin nhắc mua lại kèm ưu đãi.', 'Khách hàng'],
        'danh-gia' => ['Đánh giá & phản hồi', 'star', 'Đọc đánh giá trên sàn, tổng hợp khách khen / chê gì, soạn câu trả lời cho từng đánh giá.', 'Khách hàng'],
        'noi-dung' => ['Nội dung & SEO', 'file', 'Viết bài Facebook, mô tả sản phẩm, tiêu đề chuẩn SEO cho Shopee / TikTok Shop / Lazada từ thông tin sản phẩm thật.', 'Marketing'],
        'team-live' => ['Setup team Live', 'users', 'Chọn khung giờ vàng từ đơn thật theo giờ, xếp ca live (3 ca × 4 tiếng, ca đêm ngày sale), số host / tương tác (2 tương tác giờ hot), chia quỹ lương và KPI từng vị trí. Chỉnh thông số rồi chạy lại.', 'Marketing'],
        'live-koc' => ['Livestream & KOC', 'video', 'Viết kịch bản livestream bán hàng, soạn tin nhắn mời KOC / affiliate review sản phẩm.', 'Marketing'],
        'nghien-cuu' => ['Nghiên cứu vấn đề khách quan tâm', 'search', 'Trực 24/7: quét TikTok, Facebook, Google, diễn đàn, đánh giá trên sàn và tin nhắn khách để tìm vấn đề / nỗi lo / câu hỏi thật của khách, kèm nguồn, mức độ và hook gợi ý cho video.', 'Đội Media'],
        'kieu-video' => ['Phân tích kiểu video bán hàng', 'target', 'Từng sản phẩm nên làm kiểu video nào (demo, before/after, review, POV, trả lời bình luận...) dựa trên video affiliate ra đơn thật, video kênh mình và video bán chạy cùng ngành.', 'Đội Media'],
        'kich-ban' => ['Viết kịch bản video', 'video', 'Biến insight thành kịch bản quay ngay: hook 3 giây, từng cảnh, lời thoại, chữ trên màn hình, CTA, caption, hashtag; tự đưa vào Nội dung & lịch đăng (Chờ duyệt) cho đội media.', 'Đội Media'],
        'tang-kenh' => ['Xây kênh & affiliate', 'calendar', 'Kế hoạch tuần: định vị kênh, khung giờ đăng, lịch đăng 7 ngày, cách tăng follow, brief gửi creator affiliate và KPI đội media.', 'Đội Media'],
        'ton-kho' => ['Dự báo tồn kho', 'package', 'Tính tốc độ bán từng SKU, cảnh báo sắp hết hàng trước các mùa sale lớn (ngày đôi, 11.11, 12.12, Tết).', 'Vận hành'],
    ];

    public const CONTENT_TYPES = [
        'facebook' => 'Bài đăng Facebook (Fanpage)',
        'mo-ta' => 'Mô tả sản phẩm (dùng chung các sàn)',
        'seo' => 'Tiêu đề chuẩn SEO cho Shopee, TikTok Shop, Lazada',
        'tat-ca' => 'Cả 3 loại trên',
        'tuan' => 'Gói nội dung tuần: 3 bài Facebook + mô tả + tiêu đề SEO 3 sàn',
    ];

    /**
     * Lịch tự chạy, theo đúng thứ tự chuỗi (agent sau đọc kết quả agent trước). [chu kỳ ngay|tuan, giờ bắt đầu, nhãn]
     * Cron 10 phút chạy MỘT agent đến hạn mỗi lượt => cả chuỗi xong trong khoảng 1–2 giờ từ 8:00.
     */
    public const AUTO = [
        'bao-cao' => ['ngay', 8, 'Tự chạy mỗi sáng 8:00'],
        'ton-kho' => ['ngay', 8, 'Tự chạy mỗi sáng'],
        'doi-thu' => ['ngay', 8, 'Tự quét mỗi sáng'],
        'quang-cao' => ['ngay', 8, 'Tự chạy mỗi sáng (7 ngày qua)'],
        'gia-km' => ['ngay', 8, 'Tự chạy mỗi sáng, dùng giá đối thủ vừa quét'],
        'tang-truong' => ['ngay', 8, 'Phân tích mỗi sáng + theo dõi doanh số Q.P mỗi 2 giờ'],
        'khach-cu' => ['tuan', 8, 'Tự chạy sáng thứ Hai hằng tuần'],
        'danh-gia' => ['tuan', 8, 'Tự gom đánh giá + tin nhắn khách, thứ Hai hằng tuần'],
        'nghien-cuu' => ['6h', 0, 'Trực 24/7: tự quét 4 lượt mỗi ngày (0h, 6h, 12h, 18h)'],
        'kieu-video' => ['tuan', 8, 'Tự phân tích sáng thứ Hai hằng tuần'],
        'tang-kenh' => ['tuan', 8, 'Tự lập kế hoạch kênh + lịch đăng, thứ Hai'],
        'kich-ban' => ['ngay', 8, 'Mỗi sáng tự viết 5 kịch bản mới, đưa vào lịch đăng'],
        'noi-dung' => ['tuan', 8, 'Tự soạn gói nội dung tuần, thứ Hai'],
        'live-koc' => ['tuan', 8, 'Tự soạn kịch bản live + mời KOC, thứ Hai'],
        'chien-luoc' => ['tuan', 8, 'Tự chạy thứ Hai, dùng kết quả các agent khác'],
        'tong-hop' => ['ngay', 8, 'Chạy sau cùng mỗi sáng: kết luận cuối cho CEO'],
    ];

    /** Agent nào đọc kết quả của agent nào (chuỗi liên kết). */
    public const UPSTREAM = [
        'quang-cao' => ['bao-cao'],
        'gia-km' => ['doi-thu', 'ton-kho', 'bao-cao'],
        'khach-cu' => ['gia-km'],
        'noi-dung' => ['nghien-cuu', 'danh-gia', 'doi-thu', 'gia-km'],
        'live-koc' => ['nghien-cuu', 'kieu-video', 'noi-dung', 'gia-km', 'ton-kho'],
        'nghien-cuu' => ['danh-gia', 'doi-thu'],
        'kieu-video' => ['nghien-cuu'],
        'tang-kenh' => ['nghien-cuu', 'kieu-video', 'live-koc'],
        'kich-ban' => ['nghien-cuu', 'kieu-video', 'tang-kenh', 'gia-km'],
        'tang-truong' => ['bao-cao', 'ton-kho', 'doi-thu', 'quang-cao', 'gia-km', 'danh-gia', 'khach-cu'],
        'chien-luoc' => ['tang-truong', 'bao-cao', 'doi-thu', 'gia-km', 'quang-cao', 'danh-gia', 'khach-cu', 'ton-kho'],
        'tong-hop' => ['tang-truong', 'bao-cao', 'ton-kho', 'doi-thu', 'quang-cao', 'gia-km', 'khach-cu', 'danh-gia', 'nghien-cuu', 'kieu-video', 'kich-ban', 'tang-kenh', 'noi-dung', 'live-koc', 'chien-luoc'],
    ];

    /** Kết quả tự chạy của các agent này nhân viên có quyền cũng xem được (không chứa doanh thu / quảng cáo / giá vốn). */
    public const SHARED = ['noi-dung', 'live-koc', 'danh-gia', 'khach-cu', 'nghien-cuu', 'kieu-video', 'kich-ban', 'tang-kenh'];

    /** Đội Media (tắt cả đội bằng KA_AGENT_MEDIA=0). */
    public const MEDIA = ['nghien-cuu', 'kieu-video', 'kich-ban', 'tang-kenh'];

    /** Tên người chạy của lượt tự động. */
    public const AUTO_USER = 'tu-dong';

    /** Trường nhập của từng agent: [tên, kiểu (product|select|text|textarea), nhãn, gợi ý / lựa chọn] */
    public static function fields(string $key): array
    {
        return match ($key) {
            'bao-cao' => [['ngay', 'date', 'Ngày báo cáo', date('Y-m-d', strtotime('-1 day'))]],
            'chien-luoc' => [['doi_thu', 'text', 'Đối thủ / chủ đề (để trống: agent tự xác định)', 'VD: Bông tẩy trang Ipek, Jomi, Silcot trên TikTok Shop'], ['cau_hoi', 'textarea', 'Câu hỏi / bối cảnh của CEO (để trống: tự đánh giá tuần qua và đề xuất 30 ngày tới)', 'VD: Làm sao tăng 30% doanh thu Q.P trong quý 1?']],
            'doi-thu' => [['danh_sach', 'textarea', 'Shop / thương hiệu đối thủ cần theo dõi (mỗi dòng một tên hoặc link). Để trống: agent tự tìm đối thủ trên Shopee, TikTok Shop, Lazada và Google', Settings::get('agent_doi_thu_ds') ?? '']],
            'gia-km' => [['product_id', 'product', 'Sản phẩm (bỏ trống = cả danh mục bán chạy)', ''], ['ghi_chu', 'textarea', 'Mục tiêu / giá đối thủ biết được', 'VD: chuẩn bị 1.1, muốn tăng đơn nhưng giữ lãi ≥ 15%']],
            'quang-cao' => [['so_ngay', 'select', 'Khoảng thời gian', ['7' => '7 ngày qua', '14' => '14 ngày qua', '30' => '30 ngày qua']], ['ghi_chu', 'textarea', 'Ghi chú (số liệu Facebook Ads nếu có)', 'Dán số liệu Facebook Ads nếu muốn phân tích cùng']],
            'khach-cu' => [['ghi_chu', 'textarea', 'Ưu đãi muốn gửi (nếu có)', 'VD: giảm 10% cho đơn mua lại trong 7 ngày']],
            'danh-gia' => [['product_id', 'product', 'Sản phẩm (để trống: tất cả)', ''], ['danh_gia', 'textarea', 'Đánh giá của khách (để trống: agent tự gom từ tin nhắn khách trong CRM + tìm đánh giá trên sàn, Google)', '']],
            'noi-dung' => [['product_id', 'product', 'Sản phẩm (để trống: agent tự chọn SP bán chạy / sắp ra mắt)', ''], ['loai', 'select', 'Loại nội dung', self::CONTENT_TYPES], ['ghi_chu', 'textarea', 'Yêu cầu thêm', 'VD: dịp Tết, nhấn mạnh combo 2 hộp']],
            'live-koc' => [['product_id', 'product', 'Sản phẩm (để trống: agent tự chọn)', ''], ['loai', 'select', 'Cần soạn', ['live' => 'Kịch bản livestream 60 phút', 'koc' => 'Tin nhắn mời KOC / affiliate', 'ca-hai' => 'Cả hai']], ['ghi_chu', 'textarea', 'Yêu cầu thêm', 'VD: live tối thứ 6, có flash sale 20h']],
            'nghien-cuu' => [['product_id', 'product', 'Sản phẩm (để trống: tất cả sản phẩm, ưu tiên Q.P)', ''], ['chu_de', 'text', 'Chủ đề muốn đào sâu (để trống: agent tự quét)', 'VD: da dầu mụn, mẹ bỉm, bông tẩy trang bị xơ']],
            'kieu-video' => [['product_id', 'product', 'Sản phẩm (để trống: 5 sản phẩm chủ lực)', '']],
            'kich-ban' => [['product_id', 'product', 'Sản phẩm (để trống: agent tự chọn theo vấn đề khách đang quan tâm)', ''], ['so_kich_ban', 'select', 'Số kịch bản', ['5' => '5 kịch bản', '3' => '3 kịch bản', '7' => '7 kịch bản', '10' => '10 kịch bản']],
                ['kenh', 'select', 'Kênh', ['tat-ca' => 'Trộn các kênh + KOC', 'tiktok' => 'TikTok kênh shop', 'reels' => 'Facebook Reels', 'shorts' => 'YouTube Shorts', 'koc' => 'Giao creator affiliate / KOC']],
                ['ghi_chu', 'textarea', 'Yêu cầu thêm', 'VD: quay bằng điện thoại, 1 người đóng, dịp Tết']],
            'tang-kenh' => [['kenh', 'textarea', 'Link các kênh của công ty (mỗi dòng một link: TikTok, Fanpage, YouTube...). Lưu cho lần tự chạy', Settings::get('media_kenh_ds') ?? ''], ['ghi_chu', 'textarea', 'Ghi chú (mục tiêu, nhân sự quay dựng hiện có)', 'VD: 2 bạn quay dựng, mục tiêu 10k follow TikTok trong 1 tháng']],
            'tang-truong' => [['ghi_chu', 'textarea', 'Bối cảnh / mục tiêu thêm (để trống: agent tự phân tích)', 'VD: tháng 1 muốn ra mắt bông tẩy trang 200 miếng, giữ lãi ≥ 25%']],
            'team-live' => self::liveFields(),
            'ton-kho', 'tong-hop' => [],
            default => [],
        };
    }

    /** Thông số Setup team Live (giá trị lưu lần trước). */
    private static function liveFields(): array
    {
        $c = LiveTeam::cfg();
        return [['so_ca', 'number', 'Số ca live / ngày', $c['so_ca']], ['gio_moi_ca', 'number', 'Số tiếng mỗi ca', $c['gio_moi_ca']],
            ['quy_luong', 'number', 'Quỹ lương team / tháng (đ)', $c['quy_luong']], ['luong_lead', 'number', 'Lương leader (đ)', $c['luong_lead']],
            ['tuong_tac_gio_hot', 'number', 'Số bạn tương tác giờ hot', $c['tuong_tac_gio_hot']], ['dem_sale_thang', 'number', 'Số đêm sale / tháng (ca 23h–2h)', $c['dem_sale_thang']],
            ['phu_cap_dem_sale', 'number', 'Phụ cấp ca đêm sale / người (đ)', $c['phu_cap_dem_sale']], ['luong_toi_thieu', 'number', 'Lương tối thiểu vùng (đ)', $c['luong_toi_thieu']],
            ['ca_som_nhat', 'number', 'Ca sớm nhất bắt đầu lúc (giờ)', $c['ca_som_nhat']], ['ty_le_kpi', 'number', 'Phần lương theo KPI (%)', $c['ty_le_kpi']],
            ['ghi_chu', 'textarea', 'Ghi chú thêm cho AI (tuỳ chọn)', 'VD: phòng live chỉ có 1 bộ máy, ưu tiên host nữ biết makeup']];
    }

    public static function name(string $key): string
    {
        return self::LIST[$key][0] ?? 'Agent';
    }

    /** Người đang đăng nhập dùng được agent này không (theo quy định: số liệu doanh thu chỉ CEO / quản lý). */
    public static function can(string $key): bool
    {
        // Quy định CEO: số liệu doanh số / quảng cáo / giá vốn chỉ CEO & quản lý => agent dùng các số đó chỉ cho quản lý
        return match ($key) {
            'cskh' => Perm::canPage('tin-nhan-kh'),
            'noi-dung', 'live-koc', 'nghien-cuu', 'kieu-video', 'kich-ban', 'tang-kenh' => Perm::grants('contents') || Perm::grants('tq-tmdt') || Perm::grants('thuong-hieu') || Perm::isManager(),
            'danh-gia' => Perm::grants('tq-tmdt') || Perm::grants('cskh_cases') || Perm::isManager(),
            'khach-cu' => Perm::grants('customers') || Perm::isManager(),
            'bao-cao', 'chien-luoc', 'doi-thu', 'gia-km', 'quang-cao', 'ton-kho', 'tong-hop', 'tang-truong' => Perm::isManager(),
            'team-live' => Perm::managesLive(),
            default => false,
        };
    }

    public static function needsKey(string $key): bool
    {
        return !in_array($key, ['bao-cao', 'ton-kho', 'tong-hop', 'team-live'], true);
    }

    private static function db(): PDO
    {
        $pdo = Records::pdo() ?? throw new RuntimeException('Chưa kết nối được CSDL.');
        static $made = false;
        if (!$made) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_agent_runs (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, agent VARCHAR(20) NOT NULL, username VARCHAR(64) NOT NULL,
                title VARCHAR(255) NULL, input MEDIUMTEXT NULL, output MEDIUMTEXT NULL, status VARCHAR(20) NOT NULL DEFAULT \'running\',
                error VARCHAR(500) NULL, ms INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, done_at DATETIME NULL,
                KEY agent_at (agent, created_at)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            // PR 150: ref = khoá hội thoại CSKH (nền|tài khoản|hội thoại) để AI soạn sẵn trả lời
            if (!$pdo->query("SHOW COLUMNS FROM ka_agent_runs LIKE 'ref'")->fetch()) {
                $pdo->exec("ALTER TABLE ka_agent_runs ADD COLUMN ref VARCHAR(200) NOT NULL DEFAULT '', ADD KEY agent_ref (agent, ref)");
            }
            $made = true;
        }
        return $pdo;
    }

    public static function start(string $agent, string $title, array $input, string $ref = ''): int
    {
        $pdo = self::db();
        $pdo->prepare('INSERT INTO ka_agent_runs (agent, username, title, input, ref) VALUES (?, ?, ?, ?, ?)')
            ->execute([$agent, Perm::me()['username'] ?: 'he-thong', mb_substr($title, 0, 250), json_encode($input, JSON_UNESCAPED_UNICODE), mb_substr($ref, 0, 200)]);
        return (int) $pdo->lastInsertId();
    }

    public static function finish(int $id, ?string $output, ?string $error, int $ms = 0): void
    {
        self::db()->prepare('UPDATE ka_agent_runs SET output = ?, error = ?, status = ?, ms = ?, done_at = NOW() WHERE id = ?')
            ->execute([$output, $error ? mb_substr($error, 0, 490) : null, $error ? 'error' : 'done', $ms, $id]);
    }

    public static function run(int $id): ?array
    {
        $r = self::db()->prepare('SELECT * FROM ka_agent_runs WHERE id = ?');
        $r->execute([$id]);
        $row = $r->fetch() ?: null;
        if (!$row || (!Perm::isManager() && $row['username'] !== Perm::me()['username'] && !self::sharedAuto($row))) {
            return null;
        }
        return $row;
    }

    /** Lượt tự chạy của agent dùng chung, người xem có quyền dùng agent đó. */
    private static function sharedAuto(array $row): bool
    {
        return $row['username'] === self::AUTO_USER && in_array($row['agent'], self::SHARED, true) && self::can((string) $row['agent']);
    }

    /** Lượt chạy gần đây (quản lý thấy của mọi người, nhân viên thấy của mình). */
    public static function recent(string $agent = '', int $limit = 8): array
    {
        $w = [];
        $p = [];
        if ($agent !== '') {
            $w[] = 'agent = ?';
            $p[] = $agent;
        }
        if (!Perm::isManager()) {
            $mine = array_values(array_filter(self::SHARED, [self::class, 'can']));
            $w[] = '(username = ?' . ($mine ? " OR (username = '" . self::AUTO_USER . "' AND agent IN ('" . implode("','", $mine) . "'))" : '') . ')';
            $p[] = Perm::me()['username'];
        }
        $st = self::db()->prepare('SELECT id, agent, username, title, status, error, created_at, done_at, ms FROM ka_agent_runs'
            . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY id DESC LIMIT ' . max(1, min(50, $limit)));
        $st->execute($p);
        return $st->fetchAll();
    }

    /** Chạy một agent (gọi sau khi trang đã trả về cho người dùng). */
    public static function execute(int $id): void
    {
        $row = self::db()->query('SELECT * FROM ka_agent_runs WHERE id = ' . $id)->fetch();
        if (!$row) {
            return;
        }
        $in = (json_decode((string) $row['input'], true) ?: []) + ['_id' => $id];
        $t0 = microtime(true);
        try {
            // Không chọn sản phẩm => agent tự chọn (bán chạy / sắp ra mắt, xoay vòng để không lặp)
            if (in_array($row['agent'], ['noi-dung', 'live-koc'], true) && (int) ($in['product_id'] ?? 0) <= 0 && ($pid = self::autoProduct((string) $row['agent'], $id))) {
                $in['product_id'] = (string) $pid;
                $keep = $in;
                unset($keep['_id']);
                self::db()->prepare('UPDATE ka_agent_runs SET input = ? WHERE id = ?')->execute([json_encode($keep, JSON_UNESCAPED_UNICODE), $id]);
            }
            $up = self::upstream((string) $row['agent'], $id);
            $text = match ($row['agent']) {
                'tong-hop' => self::finalText($id),
                'tang-truong' => self::growthRun($id, $in, $up),
                'team-live' => self::liveTeamRun($in),
                'bao-cao' => self::dailyText((string) ($in['ngay'] ?? date('Y-m-d', strtotime('-1 day'))), true),
                'noi-dung' => self::ask(self::contentPrompt($in) . $up, 8, ['web_uses' => 5]),
                'danh-gia' => self::ask(self::reviewPrompt($in), 10, ['web_uses' => trim((string) ($in['danh_gia'] ?? '')) === '' ? 12 : 4, 'fetch' => true, 'timeout' => 240, 'max_tokens' => 12000]),
                'chien-luoc' => self::ask(self::strategyPrompt($in) . $up, 10, ['web_uses' => 10, 'fetch' => true, 'timeout' => 240, 'max_tokens' => 12000]),
                'doi-thu' => self::ask(self::competitorPrompt($in), 14, ['web_uses' => 20, 'fetch' => true, 'timeout' => 240, 'max_tokens' => 14000]),
                'gia-km' => self::ask(self::pricePrompt($in) . $up, 8, ['web_uses' => 6]),
                'quang-cao' => self::ask(self::adsPrompt($in) . $up),
                'khach-cu' => self::ask(self::returningPrompt($in) . $up),
                'live-koc' => self::ask(self::livePrompt($in) . $up),
                'ton-kho' => self::stockText(true),
                'nghien-cuu' => self::ask(MediaTeam::researchPrompt($in, (string) (self::lastOutput('nghien-cuu', $id, 3)['output'] ?? ''), $up), 16, ['web_uses' => 18, 'fetch' => true, 'timeout' => 300, 'max_tokens' => 14000]),
                'kieu-video' => self::ask(MediaTeam::formatPrompt($in, $up), 12, ['web_uses' => 10, 'fetch' => true, 'timeout' => 240, 'max_tokens' => 12000]),
                'tang-kenh' => self::ask(MediaTeam::channelPrompt($in, $up), 12, ['web_uses' => 8, 'fetch' => true, 'timeout' => 240, 'max_tokens' => 12000]),
                'kich-ban' => self::scriptRun($id, $in, $up),
                default => throw new RuntimeException('Agent không chạy được ở đây.'),
            };
            self::finish($id, $text, null, (int) ((microtime(true) - $t0) * 1000));
            Records::log('ai', 'ai', $id, self::name($row['agent']) . ': ' . mb_substr((string) $row['title'], 0, 150));
        } catch (Throwable $e) {
            self::finish($id, null, $e->getMessage(), (int) ((microtime(true) - $t0) * 1000));
        }
    }

    /** Hỏi Claude có công cụ CRM + web (đúng quyền người chạy). */
    private static function ask(string $prompt, int $steps = 8, array $opt = []): string
    {
        if (!Ai::ready()) {
            throw new RuntimeException('Agent này cần mô hình AI: ' . Ai::problem());
        }
        $r = Ai::converse([['role' => 'user', 'content' => $prompt]], $steps, $opt);
        if ($r['error']) {
            throw new RuntimeException($r['error']);
        }
        return trim((string) $r['text']);
    }

    // ------------------------------------------------------------------ Agent nội dung

    public static function brief(int $id): string
    {
        return self::productBrief($id);
    }

    private static function productBrief(int $id): string
    {
        $p = $id > 0 ? Records::find('products', $id) : null;
        if (!$p) {
            return '';
        }
        return "SẢN PHẨM (dữ liệu CRM): {$p['name']}; SKU {$p['sku']}; thương hiệu " . ($p['brand'] ?? '') . '; danh mục ' . ($p['category'] ?? '') . '; quy cách / đơn vị ' . ($p['unit'] ?? '')
            . '; giá bán lẻ ' . ($p['price'] ? vnd((float) $p['price']) : 'chưa có') . '; mô tả hiện có: ' . mb_substr((string) ($p['description'] ?? ''), 0, 1500);
    }

    public static function contentPrompt(array $in): string
    {
        $type = self::CONTENT_TYPES[$in['loai'] ?? ''] ?? self::CONTENT_TYPES['facebook'];
        return "Bạn đang làm AGENT NỘI DUNG của King Alan. Nhiệm vụ: viết {$type}.\n" . self::productBrief((int) ($in['product_id'] ?? 0))
            . "\nYêu cầu thêm của người dùng: " . trim((string) ($in['ghi_chu'] ?? '(không có)'))
            . "\nQuy tắc: chỉ dùng thông tin thật (CRM, Kho tri thức, website chính thức); không bịa công dụng, chứng nhận, giá khuyến mãi; mỹ phẩm không nói chữa bệnh.\n"
            . "- Bài Facebook: mở đầu gây chú ý, 3–5 ý lợi ích, kêu gọi nhắn tin / đặt hàng, 5–8 hashtag, có emoji vừa phải.\n"
            . "- Mô tả sản phẩm: đoạn giới thiệu, đặc điểm nổi bật dạng gạch đầu dòng, thông số / quy cách, hướng dẫn dùng, cam kết & đổi trả theo chính sách thật.\n"
            . "- Tiêu đề SEO: mỗi sàn 3 phương án, theo cấu trúc [Thương hiệu] + [Tên SP] + [Đặc điểm chính] + [Quy cách], Shopee ≤ 120 ký tự, TikTok Shop ≤ 255 ký tự (nên 60–100), Lazada ≤ 255 ký tự; có từ khoá khách hay tìm; không viết hoa toàn bộ, không ký tự đặc biệt.\n"
            . "- Gói nội dung tuần: 3 bài Facebook (3 góc khác nhau: lợi ích, câu chuyện khách / đánh giá thật, ưu đãi), 1 mô tả sản phẩm, tiêu đề SEO 3 sàn, gợi ý lịch đăng.\n"
            . "Có thể dùng web_search xem khách đang tìm từ khoá gì / đối thủ đang viết gì cho loại sản phẩm này (không chép nội dung của họ).\n"
            . 'Trả về nội dung sẵn để copy, chia rõ từng phần.';
    }

    // ------------------------------------------------------------------ Agent đánh giá

    public static function reviewPrompt(array $in): string
    {
        $pasted = trim((string) ($in['danh_gia'] ?? ''));
        $brief = self::productBrief((int) ($in['product_id'] ?? 0));
        $src = $pasted !== '' ? "Danh sách đánh giá khách (mỗi dòng một đánh giá, có thể kèm số sao):\n" . mb_substr($pasted, 0, 20000)
            : "Chưa ai dán đánh giá: TỰ GOM.\n(a) Tin nhắn khách gửi shop 14 ngày qua (TikTok Shop / Shopee / Facebook, dữ liệu thật CRM), dùng làm \"tiếng nói khách hàng\":\n"
                . (self::buyerVoices() ?: '(chưa có tin nhắn)')
                . "\n(b) Dùng web_search tìm đánh giá công khai về sản phẩm " . ($brief !== '' ? 'trên' : 'Q.P Cosmétique / ALAN Farm / King Alan trên')
                . " Shopee, TikTok Shop, Lazada, Google, Facebook, bài review (đọc bằng web_fetch khi được; trang sàn chặn thì dùng đoạn trích kết quả tìm kiếm và ghi rõ). Nêu nguồn.\n"
                . "Phần trả lời mẫu: soạn cho các đánh giá / phàn nàn tiêu biểu tìm được.";
        return "Bạn đang làm AGENT ĐÁNH GIÁ & PHẢN HỒI của King Alan.\n" . $brief . "\n" . $src
            . "\n\nHãy: 1) tổng hợp khách KHEN gì và CHÊ gì (nhóm theo chủ đề, đếm số lượt), 2) 3 việc cần cải thiện ưu tiên, "
            . "3) soạn câu trả lời ngắn, lịch sự, xưng shop – bạn/chị cho từng đánh giá (đánh giá xấu: xin lỗi, đưa hướng xử lý theo chính sách đổi trả thật, mời nhắn shop).";
    }

    // ------------------------------------------------------------------ Agent chiến lược

    public static function strategyPrompt(array $in): string
    {
        $rival = trim((string) ($in['doi_thu'] ?? '')) ?: (trim((string) Settings::get('agent_doi_thu_ds')) ?: 'TỰ XÁC ĐỊNH 3–5 đối thủ chính của Q.P Cosmétique, ALAN Farm, King Alan Home (dựa vào kết quả agent Theo dõi đối thủ nếu có, hoặc web_search)');
        $q = trim((string) ($in['cau_hoi'] ?? '')) ?: 'Đánh giá tình hình kinh doanh tuần / tháng qua và đề xuất chiến lược tăng doanh thu, giữ lãi trong 30 ngày tới.';
        return "Bạn đang làm AGENT CHIẾN LƯỢC & ĐỐI THỦ, cố vấn trực tiếp cho CEO King Alan.\nĐối thủ / chủ đề cần phân tích: " . $rival
            . "\nBối cảnh / câu hỏi của CEO: " . $q
            . "\nCách làm: (1) dùng web_search tìm thông tin công khai mới về đối thủ (sản phẩm, giá, kênh bán, khuyến mãi, nội dung, KOL, đánh giá), nêu nguồn; "
            . "(2) gọi công cụ CRM lấy số liệu thật của mình (doanh thu sàn 30 ngày, sản phẩm bán chạy, KOL) để so sánh; "
            . "(3) phân tích điểm mạnh / yếu / cơ hội / rủi ro so với mình; (4) đề xuất 3–5 chiến lược CỤ THỂ, mỗi chiến lược có: mục tiêu, các bước làm trong 30 ngày, người/phòng phụ trách gợi ý, ngân sách ước tính, chỉ số đo (KPI). "
            . 'Phân biệt rõ thông tin đã xác minh và giả định. Không bịa số liệu đối thủ.';
    }

    // ------------------------------------------------------------------ Theo dõi đối thủ

    /** Nơi agent quét: từng sàn + Google / web. */
    public const SCAN_PLATFORMS = [
        'Shopee' => 'site:shopee.vn',
        'TikTok Shop' => 'TikTok Shop / tiktok.com',
        'Lazada' => 'site:lazada.vn',
        'Google & web' => 'Google, website thương hiệu, báo, review, Facebook fanpage',
    ];

    public static function competitorPrompt(array $in): string
    {
        $list = trim((string) ($in['danh_sach'] ?? ''));
        $prev = self::db()->prepare("SELECT output, created_at FROM ka_agent_runs WHERE agent = 'doi-thu' AND status = 'done' AND id < ? ORDER BY id DESC LIMIT 1");
        $prev->execute([(int) ($in['_id'] ?? PHP_INT_MAX)]);
        $old = $prev->fetch();
        $mine = Records::query("SELECT name, unit, price FROM ka_products WHERE brand LIKE 'Q.P%' AND (status IS NULL OR status = 'Đang bán') AND price > 0 ORDER BY name LIMIT 30");
        return "Bạn đang làm AGENT THEO DÕI ĐỐI THỦ cho Q.P Cosmétique (bông tẩy trang, nước tẩy trang, sữa rửa mặt) của King Alan.\n"
            . ($list !== '' ? "Đối thủ anh CEO chỉ định (quét kỹ các shop này):\n$list\nNgoài ra tự tìm thêm tối đa 3 đối thủ mới nổi.\n"
                : "Chưa có danh sách: TỰ TÌM 6–8 shop / thương hiệu bông tẩy trang bán chạy nhất trên TikTok Shop, Shopee, Lazada tại Việt Nam (VD tìm \"bông tẩy trang bán chạy\", \"bông tẩy trang chính hãng mall\").\n")
            . "QUY TRÌNH QUÉT (dùng web_search nhiều lần, mỗi nền tảng ít nhất 2 truy vấn; dùng web_fetch đọc trang sản phẩm / trang shop khi đọc được):\n"
            . "1) Shopee: tìm \"bông tẩy trang\" + tên đối thủ kèm site:shopee.vn, xem giá, quy cách, số đã bán, voucher, Shopee Mall.\n"
            . "2) TikTok Shop: tìm \"tiktok shop bông tẩy trang\" + tên đối thủ, video / live đang đẩy, giá, combo.\n"
            . "3) Lazada: site:lazada.vn \"bông tẩy trang\" + tên đối thủ.\n"
            . "4) Google & web: website chính thức, bài báo / PR, review, Facebook fanpage, tin sản phẩm mới, chương trình khuyến mãi (11.11, 12.12, Tết).\n"
            . "Trang sàn thường cần đăng nhập hoặc chặn máy đọc: khi đó dùng thông tin trong kết quả tìm kiếm (tiêu đề, đoạn trích, giá hiện trong kết quả) và ghi rõ \"từ kết quả tìm kiếm, chưa mở được trang\".\n"
            . "Giá Q.P hiện tại (CRM) để so sánh theo giá / miếng: " . self::json($mine) . "\n"
            . ($old ? "\nKẾT QUẢ LẦN QUÉT TRƯỚC (" . $old['created_at'] . "):\n" . mb_substr((string) $old['output'], 0, 6000) . "\n\nMở đầu bằng mục \"BIẾN ĐỘNG SO VỚI LẦN TRƯỚC\" (giá tăng / giảm, khuyến mãi mới, sản phẩm mới, đối thủ mới); không có gì đổi thì ghi rõ \"Không có biến động\".\n" : '')
            . "\nTRẢ VỀ (văn bản thường, không markdown):\n• BIẾN ĐỘNG (nếu có lần trước)\n• Bảng từng đối thủ: nền tảng · sản phẩm / quy cách · giá · giá / miếng · khuyến mãi đang chạy · điểm nổi bật · nguồn (link) · ngày thấy\n"
            . "• So với Q.P: mình rẻ hơn / đắt hơn ở đâu, đối thủ đang làm gì tốt hơn\n• 3 việc nên làm ngay\n• Nền tảng nào không quét được và lý do\nKhông bịa giá; không xác minh được thì ghi \"chưa xác minh\".";
    }

    // ------------------------------------------------------------------ Giá & khuyến mãi

    private static function json(array $a): string
    {
        return json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function pricePrompt(array $in): string
    {
        $top = AiTools::data('san_pham_ban_chay', ['tu_ngay' => date('Y-m-d', strtotime('-29 day')), 'den_ngay' => date('Y-m-d'), 'so_luong' => 15]);
        $prices = Records::query("SELECT sku, name, price, wholesale_price, cost FROM ka_products WHERE (status IS NULL OR status = 'Đang bán') ORDER BY brand, name LIMIT 60");
        return "Bạn đang làm AGENT TỐI ƯU GIÁ & KHUYẾN MÃI cho CEO King Alan.\n" . self::productBrief((int) ($in['product_id'] ?? 0))
            . "\nSKU bán chạy 30 ngày (số lượng, doanh thu, giá vốn – số liệu thật): " . self::json($top['sku'])
            . "\nBảng giá hiện tại (giá lẻ, giá sỉ, giá vốn): " . self::json($prices)
            . "\nGhi chú / mục tiêu: " . (trim((string) ($in['ghi_chu'] ?? '')) ?: '(tự đặt: tăng đơn nhưng giữ lãi)')
            . "\nMùa sale sắp tới: " . implode(', ', array_map(static fn ($d) => $d[1] . ' (' . $d[0] . ')', self::saleDays()))
            . "\nNếu cần, dùng web_search xem giá đối thủ cùng quy cách (nêu nguồn). Đề xuất cụ thể: giá bán từng SKU chính, 2–3 combo (giá, lãi gộp ước tính / combo), voucher (mức, điều kiện), flash sale (khung giờ, giá, số lượng). "
            . 'Mỗi đề xuất ghi lãi gộp ước tính = giá − giá vốn − ' . Metrics::platformFeeText() . '; nêu rõ % phí sàn đã dùng. Không đề xuất bán lỗ trừ khi nói rõ mục đích kéo traffic.';
    }

    // ------------------------------------------------------------------ Quảng cáo

    public static function adsPrompt(array $in): string
    {
        $days = max(1, min(30, (int) ($in['so_ngay'] ?? 7)));
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' day'));
        $to = date('Y-m-d');
        $rows = [];
        try {
            $d = TikTokAds::dashboard($from, $to);
            $vat = ($d['settings']['vat_pct'] ?? 0) / 100;
            $list = array_map(static fn ($c) => ['san' => 'TikTok Shop'] + $c, $d['campaigns']);
            if (Shopee::configured() && Shopee::shops()) {
                $list = array_merge($list, array_map(static fn ($c) => ['san' => 'Shopee'] + $c, ShopeeAds::dashboard($from, $to)['campaigns']));
            }
            foreach ($list as $c) {
                if ($c['cost'] <= 0 && $c['real_rev'] <= 0) {
                    continue;
                }
                $j = TikTokAds::judge($c, $vat);
                $rows[] = ['san' => $c['san'], 'chien_dich' => $c['name'], 'trang_thai' => $c['status'], 'ngan_sach_ngay' => $c['budget'] !== null ? round($c['budget']) : null, 'roas_muc_tieu' => $c['roas_bid'],
                    'chi_phi' => round($c['cost']), 'doanh_thu_san_bao' => round($c['tt_rev']), 'doanh_thu_that' => round($c['real_rev']), 'tien_ve_vi' => round((float) ($c['payout'] ?? 0)),
                    'gia_von' => round($c['cogs']), 'don_that' => $c['real_orders'], 'lai' => isset($j['profit']) ? round((float) $j['profit']) : null, 'roas_that' => $j['roas_real'] ?? null, 'roas_hoa_von' => $j['breakeven'] ?? null];
            }
        } catch (Throwable $e) {
            $rows = ['loi' => 'Chưa đọc được dữ liệu quảng cáo sàn: ' . $e->getMessage()];
        }
        $camp = Records::query("SELECT name, channel, budget, spend, revenue, orders, status FROM ka_campaigns WHERE status IN ('Đang chạy','Tạm dừng') ORDER BY spend DESC LIMIT 30");
        return "Bạn đang làm AGENT PHÂN TÍCH QUẢNG CÁO cho CEO King Alan. Kỳ: $from → $to.\nQuảng cáo TikTok GMV Max và Shopee (số liệu thật, lãi = tiền về ví − VAT − giá vốn − chi phí QC): " . self::json($rows)
            . "\nChiến dịch nhập tay khác (Facebook...): " . self::json($camp) . "\nGhi chú / số liệu Facebook Ads người dùng dán: " . trim((string) ($in['ghi_chu'] ?? '(không có)'))
            . "\nHãy: 1) bảng xếp hạng chiến dịch theo lãi thật; 2) danh sách NÊN TẮT / GIẢM (lỗ hoặc ROAS thật dưới hoà vốn) kèm lý do và số tiền lỗ; "
            . '3) NÊN TĂNG NGÂN SÁCH (lãi tốt, còn dư địa) kèm mức tăng đề xuất (VD +20%/ngày) và điều kiện dừng; 4) 3 việc cần làm ngay. Không bịa số; thiếu dữ liệu thì nói rõ cần kết nối gì.';
    }

    // ------------------------------------------------------------------ Khách cũ

    /** Khách mua 30–60 ngày trước, chưa mua lại + khách mua ≥ 3 lần (TikTok Shop, Shopee + đơn tay). */
    public static function returningData(): array
    {
        $now = time();
        $tt = [];
        try {
            $tt = Records::query("SELECT buyer_name, MAX(create_time) last_t, COUNT(*) n, SUM(total_amount) spent FROM tiktok_orders
                WHERE buyer_name <> '' AND order_status NOT IN ('CANCELLED','UNPAID') GROUP BY buyer_name HAVING last_t > ? ORDER BY n DESC LIMIT 400", [$now - 180 * 86400]);
        } catch (Throwable) {
        }
        $sp = [];
        try {
            $sp = Records::query("SELECT buyer_username buyer_name, MAX(create_time) last_t, COUNT(*) n, SUM(total_amount) spent FROM shopee_orders
                WHERE buyer_username <> '' AND order_status NOT IN ('CANCELLED','UNPAID','IN_CANCEL') GROUP BY buyer_username HAVING last_t > ? ORDER BY n DESC LIMIT 400", [$now - 180 * 86400]);
        } catch (Throwable) {
        }
        $off = Records::query("SELECT c.name buyer_name, c.phone, UNIX_TIMESTAMP(MAX(o.order_date)) last_t, COUNT(*) n, SUM(o.total) spent FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id
            WHERE o.status <> 'Đã huỷ' GROUP BY c.id, c.name, c.phone ORDER BY n DESC LIMIT 400");
        $due = [];
        $loyal = [];
        foreach ([['TikTok Shop', $tt], ['Shopee', $sp], ['Đơn tay', $off]] as [$src, $rows]) {
            foreach ($rows as $r) {
                $days = (int) floor(($now - (int) $r['last_t']) / 86400);
                $row = ['khach' => $r['buyer_name'], 'kenh' => $src, 'so_don' => (int) $r['n'], 'ngay_tu_lan_cuoi' => $days] + (!empty($r['phone']) ? ['sdt' => $r['phone']] : []);
                if ($days >= 30 && $days <= 60) {
                    $due[] = $row;
                }
                if ((int) $r['n'] >= 3) {
                    $loyal[] = $row;
                }
            }
        }
        return ['sap_het_bong' => array_slice($due, 0, 60), 'so_sap_het_bong' => count($due), 'than_thiet' => array_slice($loyal, 0, 40), 'so_than_thiet' => count($loyal)];
    }

    public static function returningPrompt(array $in): string
    {
        $d = self::returningData();
        return "Bạn đang làm AGENT CHĂM SÓC KHÁCH CŨ của Q.P Cosmétique (bông tẩy trang thường dùng hết sau 1–2 tháng).\nDữ liệu thật: " . self::json($d)
            . "\nƯu đãi người dùng muốn gửi: " . trim((string) ($in['ghi_chu'] ?? '(chưa có, tự đề xuất mức hợp lý)'))
            . "\nHãy: 1) tóm tắt số khách cần nhắc mua lại và khách thân thiết; 2) soạn 2 mẫu tin nhắn nhắc mua lại (ngắn, thân thiện, có ưu đãi, có cách đặt hàng) và 1 mẫu tri ân khách thân thiết; "
            . '3) danh sách 15 khách ưu tiên liên hệ trước kèm lý do; 4) lưu ý kênh: TikTok Shop / Shopee chỉ nhắn được khi khách đã có hội thoại với shop, Zalo / SMS cần SĐT và sự đồng ý của khách.';
    }

    // ------------------------------------------------------------------ Livestream & KOC

    public static function livePrompt(array $in): string
    {
        $what = ['live' => 'kịch bản livestream bán hàng 60 phút', 'koc' => 'tin nhắn mời KOC / affiliate review sản phẩm', 'ca-hai' => 'kịch bản livestream 60 phút VÀ tin nhắn mời KOC / affiliate'][$in['loai'] ?? 'live'] ?? 'kịch bản livestream';
        return "Bạn đang làm AGENT LIVESTREAM & KOC của King Alan. Soạn $what.\n" . self::productBrief((int) ($in['product_id'] ?? 0))
            . "\nYêu cầu thêm: " . (trim((string) ($in['ghi_chu'] ?? '')) ?: '(không có; tự chọn khung giờ live và ưu đãi hợp lý theo kết quả agent giá & KM nếu có)')
            . "\n- Kịch bản live: chia theo phút (mở màn giữ chân, giới thiệu, demo thật, chốt đơn, flash sale, xử lý câu hỏi thường gặp, kêu gọi), câu thoại mẫu cho host, gợi ý ghim sản phẩm / voucher.\n"
            . '- Mời KOC: 2 mẫu tin nhắn (KOC nhỏ và KOC lớn), nêu quyền lợi (hoa hồng, gửi mẫu), gợi ý tiêu chí chọn KOC; nếu người hỏi có quyền thì gọi kol_affiliate để gợi ý các creator đang ra đơn tốt. Không hứa mức hoa hồng không có trong dữ liệu.';
    }

    // ------------------------------------------------------------------ Dự báo tồn kho (tính bằng số liệu thật, không cần khoá AI)

    /** Các mùa sale lớn sắp tới: ngày đôi hằng tháng, 11.11, 12.12, Tết âm lịch. @return list<array{0:string,1:string}> */
    public static function saleDays(int $n = 4): array
    {
        $out = [];
        $tet = ['2027' => '2027-02-06', '2028' => '2028-01-26', '2029' => '2029-02-13'];
        for ($i = 0; $i < 14 && count($out) < $n; $i++) {
            $t = strtotime(date('Y-m-01') . " +$i month");
            $m = (int) date('n', $t);
            $d = date('Y', $t) . sprintf('-%02d-%02d', $m, $m);
            if ($d > date('Y-m-d')) {
                $out[] = [$d, $m . '.' . $m . ($m >= 11 ? ' (siêu sale)' : '')];
            }
            if (isset($tet[date('Y', $t)]) && date('n', strtotime($tet[date('Y', $t)])) === (string) $m && $tet[date('Y', $t)] > date('Y-m-d')) {
                $out[] = [date('Y-m-d', strtotime($tet[date('Y', $t)] . ' -14 day')), 'Cao điểm mua sắm Tết (2 tuần trước Tết ' . date('d/m/Y', strtotime($tet[date('Y', $t)])) . ')'];
            }
        }
        usort($out, static fn ($a, $b) => strcmp($a[0], $b[0]));
        return array_slice($out, 0, $n);
    }

    public static function stockForecast(): array
    {
        $top = AiTools::data('san_pham_ban_chay', ['tu_ngay' => date('Y-m-d', strtotime('-29 day')), 'den_ngay' => date('Y-m-d'), 'so_luong' => 50]);
        $stock = [];
        foreach (Records::query("SELECT p.id, p.name, p.sku, p.tiktok_sku, p.shopee_sku, p.min_stock, (SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = p.id) stock FROM ka_products p") as $p) {
            foreach ([$p['sku'], $p['tiktok_sku'], $p['shopee_sku']] as $k) {
                if ((string) $k !== '') {
                    $stock[(string) $k] = $p;
                }
            }
        }
        $sales = self::saleDays();
        $next = $sales[0] ?? null;
        $rows = [];
        foreach ($top['sku'] as $s) {
            $p = $stock[(string) $s['sku']] ?? null;
            $perDay = $s['so_luong'] / 30;
            $left = $p ? (float) $p['stock'] : null;
            $days = $left !== null && $perDay > 0 ? $left / $perDay : null;
            $untilSale = $next ? (strtotime($next[0]) - strtotime(date('Y-m-d'))) / 86400 : null;
            $need = $untilSale !== null ? (int) ceil($perDay * ($untilSale + 14) * 1.5 - (float) ($left ?? 0)) : null; // đủ bán tới sale + 2 tuần, mùa sale bán gấp rưỡi
            $rows[] = ['ten' => $s['ten'] . ($s['phan_loai'] ? ' (' . $s['phan_loai'] . ')' : ''), 'sku' => (string) $s['sku'], 'kenh' => (string) ($s['kenh'] ?? ''),
                'san_pham_crm' => $p['name'] ?? null, 'product_id' => $p ? (int) $p['id'] : null, 'ban_30_ngay' => $s['so_luong'], 'ban_moi_ngay' => round($perDay, 1),
                'ton_crm' => $left, 'con_du_ngay' => $days !== null ? (int) floor($days) : null,
                'muc' => $left === null ? 'Chưa khớp SKU trong kho CRM' : ($days < 7 ? 'Nguy cơ hết hàng' : ($untilSale !== null && $days < $untilSale + 14 ? 'Cần nhập trước ' . $next[1] : 'Đủ hàng')),
                'nen_nhap_them' => $need !== null && $need > 0 && $left !== null ? $need : 0];
        }
        usort($rows, static fn ($a, $b) => ($a['con_du_ngay'] ?? 99999) <=> ($b['con_du_ngay'] ?? 99999));
        return ['mua_sale' => $sales, 'sku' => $rows];
    }

    public static function stockText(bool $withAi = false): string
    {
        $f = self::stockForecast();
        $lines = ['DỰ BÁO TỒN KHO ' . date('d/m/Y') . ' · AI AGENT KA', 'Mùa sale sắp tới: ' . implode(', ', array_map(static fn ($s) => $s[1] . ' (' . date('d/m', strtotime($s[0])) . ')', $f['mua_sale'])), ''];
        foreach ($f['sku'] as $r) {
            $lines[] = '• ' . $r['ten'] . ': bán ~' . num($r['ban_moi_ngay'], 1) . '/ngày · tồn ' . ($r['ton_crm'] === null ? '?' : num($r['ton_crm'])) . ($r['con_du_ngay'] !== null ? ' · đủ ~' . num($r['con_du_ngay']) . ' ngày' : '')
                . ' → ' . $r['muc'] . ($r['nen_nhap_them'] ? ', nên nhập thêm ~' . num($r['nen_nhap_them']) : '');
        }
        if (!$f['sku']) {
            $lines[] = 'Chưa có đơn bán 30 ngày qua để tính tốc độ bán.';
        }
        $lines[] = '';
        $lines[] = 'Cách tính: tốc độ bán = số bán 30 ngày (các sàn) / 30; tồn = phiếu nhập / xuất trong Kho CRM; mùa sale tính bán gấp 1,5 lần, dự phòng 2 tuần sau sale.';
        $text = implode("\n", $lines);
        if ($withAi && Ai::ready()) {
            $r = Ai::converse([['role' => 'user', 'content' => "Dự báo tồn kho (số liệu thật) bên dưới. Viết thêm mục \"Việc cần làm\" 3–5 gạch đầu dòng: SKU nào đặt hàng ngay, số lượng, trước ngày nào. Không bịa số:\n\n" . $text]], 2);
            if (!$r['error'] && $r['text']) {
                $text .= "\n\n" . trim((string) $r['text']);
            }
        }
        return $text;
    }

    // ------------------------------------------------------------------ Agent báo cáo (chạy được không cần khoá AI)

    public static function dailyText(string $day, bool $withAi = false): string
    {
        $live = AiTools::data('ban_hang_trong_ngay', ['ngay' => $day]);
        $mtd = AiTools::data('doanh_thu_san', ['tu_ngay' => date('Y-m-01', strtotime($day)), 'den_ngay' => $day]);
        $top = AiTools::data('san_pham_ban_chay', ['tu_ngay' => $day, 'den_ngay' => $day, 'so_luong' => 5]);
        $t = $live['tong'];
        $lines = ['BÁO CÁO NGÀY ' . date('d/m/Y', strtotime($day)) . ' · AI AGENT KA', ''];
        $lines[] = '1. Bán hàng trên sàn: ' . vnd($t['doanh_thu']) . ' · ' . num($t['don']) . ' đơn · ' . num($t['san_pham_ban']) . ' sản phẩm'
            . ' (hôm trước: ' . vnd($live['hom_truoc_ca_ngay']['doanh_thu']) . ', ' . num($live['hom_truoc_ca_ngay']['don']) . ' đơn' . self::pct($t['doanh_thu'], $live['hom_truoc_ca_ngay']['doanh_thu']) . ')';
        foreach (array_slice($live['xep_hang_shop'], 0, 8) as $s) {
            $lines[] = '   • ' . $s['shop'] . ': ' . vnd($s['doanh_thu']) . ' · ' . num($s['don']) . ' đơn' . ($s['hom_truoc'] > 0 ? ' (hôm trước ' . vnd($s['hom_truoc']) . self::pct($s['doanh_thu'], $s['hom_truoc']) . ')' : '');
        }
        $lines[] = '2. Sản phẩm bán chạy trong ngày:';
        foreach ($top['sku'] ?: [] as $i => $s) {
            $lines[] = '   ' . ($i + 1) . '. ' . $s['ten'] . ': ' . num($s['so_luong']) . ' sp · ' . vnd($s['doanh_thu']);
        }
        if (!$top['sku']) {
            $lines[] = '   (chưa có đơn)';
        }
        $lines[] = '3. Lũy kế tháng (' . $mtd['ky'] . '):';
        if (!empty($mtd['tong_cac_san'])) {
            $m = $mtd['tong_cac_san'];
            $lines[] = '   • Các sàn: ' . vnd($m['doanh_thu_khach_tra']) . ' · ' . num($m['don']) . ' đơn · quảng cáo ' . vnd($m['chi_phi_quang_cao']) . ' · lãi ' . vnd($m['lai']);
        }
        foreach ($mtd['cac_san'] as $c) {
            if (!isset($c['doanh_thu_khach_tra'])) {
                $lines[] = '   • ' . $c['kenh'] . ': ' . $c['trang_thai'];
            }
        }
        $o = $mtd['don_tay_dai_ly_si'];
        $lines[] = '   • Đơn đại lý / sỉ: ' . vnd($o['doanh_thu']) . ' · ' . num($o['don']) . ' đơn';
        $low = Records::query("SELECT p.name, (SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = p.id) stock, p.min_stock FROM ka_products p
            WHERE (p.status IS NULL OR p.status = 'Đang bán') HAVING stock <= COALESCE(p.min_stock,0) ORDER BY stock LIMIT 10");
        $lines[] = '4. Tồn kho: ' . ($low ? count($low) . ' sản phẩm dưới mức tối thiểu' : 'không có sản phẩm dưới mức tối thiểu');
        foreach ($low as $r) {
            $lines[] = '   • ' . $r['name'] . ': còn ' . num((float) $r['stock']) . ' (tối thiểu ' . num((float) $r['min_stock']) . ')';
        }
        try {
            $runs = LiveRoom::runs($day, $day);
        } catch (Throwable) {
            $runs = [];
        }
        if ($runs) {
            $hosts = LiveRoom::hosts();
            $g = LiveRoom::byHost($runs);
            $lines[] = '5. Phòng Live: ' . count($runs) . ' phiên · ' . LiveRoom::dur((int) array_sum(array_column($g, 'sec'))) . ' · ' . num(array_sum(array_column($g, 'orders'))) . ' đơn · ' . vnd(array_sum(array_column($g, 'rev')));
            foreach (array_slice($g, 0, 5) as $x) {
                $lines[] = '   • ' . ($hosts[$x['host_id']]['name'] ?? '?') . ': ' . LiveRoom::dur($x['sec']) . ' · ' . num($x['orders']) . ' đơn · ' . vnd($x['rev']) . ' (' . vnd($x['per_hour']) . '/giờ)';
            }
        }
        try {
            if ($day === date('Y-m-d', strtotime('-1 day')) || $day === date('Y-m-d')) {
                if (($pr = ProfitRadar::text()) !== '') {
                    $lines[] = ($runs ? '6. ' : '5. ') . $pr;
                }
                if (TikTokAds::configured() && ($gp = GmvPlan::text()) !== '') {
                    $lines[] = '   • ' . $gp;
                }
            }
        } catch (Throwable $e) {
            error_log('Lợi nhuận trong báo cáo ngày: ' . $e->getMessage());
        }
        $text = implode("\n", $lines);
        $todo = null;
        if ($withAi && Ai::ready()) {
            $r = Ai::converse([['role' => 'user', 'content' => "Đây là báo cáo ngày (số liệu thật). Viết mục \"3 việc nên làm hôm nay\" đúng 3 gạch đầu dòng ngắn, cụ thể cho CEO (ai làm, làm gì), không lặp lại số, không bịa:\n\n" . $text]], 3);
            if (!$r['error'] && $r['text']) {
                $todo = trim((string) $r['text']);
            }
        }
        return $text . "\n\n" . ($todo ?? self::ruleTodo($live, $low));
    }

    /** 3 việc nên làm khi chưa có mô hình AI: dựa trên quy tắc từ số liệu thật. */
    private static function ruleTodo(array $live, array $low): string
    {
        $todo = [];
        $drop = array_filter($live['xep_hang_shop'], static fn ($s) => $s['hom_truoc'] > 0 && $s['doanh_thu'] < $s['hom_truoc'] * 0.8);
        if ($drop) {
            $s = array_values($drop)[0];
            $todo[] = 'Kiểm tra shop ' . $s['shop'] . ' (giảm ' . number_format((1 - $s['doanh_thu'] / $s['hom_truoc']) * 100, 0) . '% so với hôm trước): quảng cáo, tồn kho, giá đối thủ.';
        }
        if ($low) {
            $todo[] = 'Đặt hàng / nhập kho cho ' . count($low) . ' sản phẩm dưới mức tồn tối thiểu (ưu tiên ' . $low[0]['name'] . ').';
        }
        try {
            $un = array_sum(array_column(CsInbox::counts(), 'unreplied'));
            if ($un > 0) {
                $todo[] = 'Nhắc CSKH trả lời ' . num($un) . ' hội thoại khách chưa được trả lời.';
            }
        } catch (Throwable) {
        }
        $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_approvals WHERE status = 'Chờ duyệt'");
        if ($n) {
            $todo[] = 'Duyệt ' . $n . ' đề xuất đang chờ.';
        }
        $todo[] = 'Xem lại chiến dịch quảng cáo lỗ trong trang Quảng cáo TikTok.';
        return "► 3 việc nên làm hôm nay:\n" . implode("\n", array_map(static fn ($t) => '   • ' . $t, array_slice($todo, 0, 3)));
    }

    private static function pct(float $cur, float $prev): string
    {
        return $prev > 0 ? ' · ' . (($cur - $prev) >= 0 ? '+' : '') . number_format(($cur - $prev) / $prev * 100, 1, ',', '.') . '%' : '';
    }

    // ------------------------------------------------------------------ Chuỗi agent: đọc kết quả của nhau

    /** Kết quả gần nhất (đã xong) của một agent, trong $days ngày. */
    public static function lastOutput(string $agent, int $beforeId = PHP_INT_MAX, int $days = 8): ?array
    {
        $st = self::db()->prepare("SELECT id, title, output, created_at FROM ka_agent_runs WHERE agent = ? AND status = 'done' AND ref = '' AND id < ? AND output IS NOT NULL AND created_at >= ? ORDER BY id DESC LIMIT 1");
        $st->execute([$agent, $beforeId, date('Y-m-d H:i:s', strtotime("-$days day"))]);
        return $st->fetch() ?: null;
    }

    /** Phần "kết quả của các agent khác" gắn vào cuối đề bài (chuỗi liên kết). */
    public static function upstream(string $agent, int $beforeId = PHP_INT_MAX, int $each = 3500): string
    {
        $parts = [];
        foreach (self::UPSTREAM[$agent] ?? [] as $a) {
            if (!self::canUse($a) || !($r = self::lastOutput($a, $beforeId))) {
                continue;
            }
            $parts[] = '=== ' . self::name($a) . ' (' . date('H:i d/m', strtotime($r['created_at'])) . ") ===\n" . mb_substr(trim((string) $r['output']), 0, $each);
        }
        return $parts ? "\n\nKẾT QUẢ MỚI NHẤT CỦA CÁC AGENT KHÁC (dùng làm đầu vào, không cần làm lại; nếu mâu thuẫn với số liệu CRM thì tin CRM):\n" . implode("\n\n", $parts) : '';
    }

    /** Người đang chạy có được xem kết quả agent đó không (để không lộ doanh thu cho nhân viên qua chuỗi). */
    private static function canUse(string $agent): bool
    {
        return Perm::isManager() || in_array($agent, self::SHARED, true);
    }

    /** Agent tự chọn sản phẩm: sắp ra mắt trước, rồi bán chạy 30 ngày; bỏ các SP vừa làm ở 3 lượt trước. */
    public static function autoProduct(string $agent, int $beforeId = PHP_INT_MAX): int
    {
        $used = [];
        $st = self::db()->prepare('SELECT input FROM ka_agent_runs WHERE agent = ? AND id < ? ORDER BY id DESC LIMIT 3');
        $st->execute([$agent, $beforeId]);
        foreach ($st->fetchAll() as $r) {
            $used[(int) ((json_decode((string) $r['input'], true) ?: [])['product_id'] ?? 0)] = true;
        }
        $cands = [];
        try {
            foreach (Records::query("SELECT id FROM ka_products WHERE status IN ('Chuẩn bị ra mắt','Đang phát triển') AND launch_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 60 DAY ORDER BY launch_date") as $p) {
                $cands[] = (int) $p['id'];
            }
        } catch (Throwable) {
        }
        foreach (array_slice(Metrics::productRanking(date('Y-m-d', strtotime('-29 day')), date('Y-m-d'), '', false)['rows'], 0, 10) as $r) {
            if (!empty($r['pid'])) {
                $cands[] = (int) $r['pid'];
            }
        }
        foreach (Records::query("SELECT id FROM ka_products WHERE (status IS NULL OR status = 'Đang bán') AND price > 0 ORDER BY id LIMIT 50") as $p) {
            $cands[] = (int) $p['id'];
        }
        foreach ($cands as $id) {
            if (!isset($used[$id])) {
                return $id;
            }
        }
        return $cands[0] ?? 0;
    }

    /** Tin nhắn khách gửi shop 14 ngày qua (văn bản), làm "tiếng nói khách hàng". */
    public static function buyerVoices(int $limit = 150): string
    {
        try {
            $rows = Records::query("SELECT platform, content, create_time FROM cs_msgs WHERE from_buyer = 1 AND type = 'TEXT' AND create_time > ? AND CHAR_LENGTH(content) >= 8 ORDER BY create_time DESC LIMIT " . max(1, min(400, $limit)), [time() - 14 * 86400]);
        } catch (Throwable) {
            return '';
        }
        return implode("\n", array_map(static fn ($m) => '• [' . (CsInbox::PLATFORMS[$m['platform']] ?? $m['platform']) . ' ' . date('d/m', (int) $m['create_time']) . '] ' . mb_substr(preg_replace('/\s+/u', ' ', (string) $m['content']), 0, 220), $rows));
    }

    /** Setup team Live: phương án tính bằng số liệu thật (lưu thông số), có khoá AI thì nhận xét thêm. */
    private static function liveTeamRun(array $in): string
    {
        $c = LiveTeam::cfg($in);
        LiveTeam::save($c);
        $plan = LiveTeam::plan($c);
        $text = LiveTeam::text($plan);
        if (Ai::ready()) {
            try {
                $j = json_encode(['ca' => $plan['ca'], 'gio_hot' => $plan['gio_hot'], 'nhan_su' => $plan['nhan_su'], 'canh_bao' => $plan['canh_bao']], JSON_UNESCAPED_UNICODE);
                $text .= "\n\n6) NHẬN XÉT CỦA AI\n" . self::ask("Bạn là AGENT LIVESTREAM của King Alan (Q.P Cosmétique bông tẩy trang, mục tiêu số 1). Dưới đây là phương án team live hệ thống đã tính từ đơn thật theo giờ:\n$text\nDữ liệu: $j\n"
                    . 'Ghi chú của CEO: ' . (trim((string) ($in['ghi_chu'] ?? '')) ?: '(không có)')
                    . "\nHãy nhận xét ngắn (văn bản thường): phương án hợp lý chưa, rủi ro (kiệt sức host, đứt ca, chi phí), so lương với mặt bằng thị trường host / trợ live TP.HCM (dùng web_search, nêu nguồn), đề xuất chỉnh cụ thể nếu cần, và kịch bản khung giờ cho từng ca. Không lặp lại bảng.", 6, ['web_uses' => 4]);
            } catch (Throwable $e) {
                $text .= "\n\n(AI chưa nhận xét được: " . $e->getMessage() . ')';
            }
        }
        return $text;
    }

    /** Agent tăng trưởng Q.P: phân tích + tách các dòng VIỆC|... thành danh sách việc hôm nay. */
    private static function growthRun(int $id, array $in, string $up): string
    {
        $text = self::ask(Growth::prompt($in, $up), 14, ['web_uses' => 10, 'fetch' => true, 'timeout' => 300, 'max_tokens' => 16000]);
        $n = Growth::parseActions($text, $id);
        return Growth::stripActions($text) . "\n\n→ Đã thêm $n việc vào danh sách \"Việc anh cần làm hôm nay\" trên trang AI AGENT KA.";
    }

    /** Agent viết kịch bản: viết rồi đưa từng kịch bản vào "Nội dung & lịch đăng" (Chờ duyệt). */
    private static function scriptRun(int $id, array $in, string $up): string
    {
        $text = self::ask(MediaTeam::scriptPrompt($in, $up), 8, ['web_uses' => 4, 'timeout' => 300, 'max_tokens' => 16000]);
        $n = MediaTeam::saveScripts($text, $id, (int) ($in['product_id'] ?? 0));
        return $text . "\n\n→ " . ($n > 0 ? "Đã đưa $n kịch bản vào Nội dung & lịch đăng (giai đoạn Chờ duyệt) cho đội media." : 'Chưa tách được kịch bản nào vào lịch đăng (sai mẫu dòng tiêu đề hoặc trùng tên).');
    }

    /**
     * Số liệu vận hành CRM tự phát hiện (không cần AI): điểm nghẽn hôm nay, quỹ + dòng tiền 14 ngày, khoản mục vượt ngân sách.
     * Đưa vào kết luận cho CEO để 5 việc ưu tiên dựa trên số thật trong CRM chứ không chỉ số sàn.
     */
    public static function opsText(?int $now = null): string
    {
        $now ??= time();
        $l = [];
        try {
            foreach (Today::items($now) as $t) {
                $l[] = '- ' . $t['label'] . ($t['detail'] !== '' ? ' (' . $t['detail'] . ')' : '');
            }
        } catch (Throwable) {
        }
        try {
            $f = Payables::forecast(14, $now);
            if ($f['cash'] != 0 || $f['in'] > 0 || $f['out'] > 0) {
                $l[] = '- Tồn quỹ ' . money_short($f['cash']) . ', khách đến hạn trả 14 ngày ' . money_short($f['in']) . ', phải trả NCC ' . money_short($f['out']) . ' => dự kiến ' . money_short($f['end']) . ($f['end'] < 0 ? ' (THIẾU TIỀN)' : '');
            }
            foreach (Budget::status($now)['rows'] as $b) {
                if ($b['state'] === 'over' || $b['state'] === 'warn') {
                    $l[] = '- Ngân sách chi "' . $b['cat'] . '": ' . money_short($b['spent']) . ' / ' . money_short($b['budget']) . ' (' . num((float) $b['pct'], 0) . '%)';
                }
            }
        } catch (Throwable) {
        }
        return $l ? "VẬN HÀNH TRONG CRM HÔM NAY (CRM tự phát hiện, số thật):\n" . implode("\n", $l) : '';
    }

    /** Agent tổng hợp: kết luận cuối cho CEO từ kết quả các agent (không có khoá AI thì ghép phần chính). */
    public static function finalText(int $id): string
    {
        $up = self::upstream('tong-hop', $id, 5000);
        $ops = self::opsText();
        if (!Ai::ready()) {
            $base = self::dailyText(date('Y-m-d', strtotime('-1 day'))) . "\n\n" . self::stockText() . ($ops !== '' ? "\n\n" . $ops : '');
            return "KẾT LUẬN HÔM NAY (chưa có khoá AI nên chỉ ghép số liệu; có khoá AI sẽ phân tích và chốt việc ưu tiên)\n\n" . $base;
        }
        if ($up === '' && $ops === '') {
            throw new RuntimeException('Chưa có agent nào chạy xong trong 8 ngày qua để tổng hợp.');
        }
        $up .= $ops !== '' ? "\n\n=== " . $ops : '';
        return self::ask("Bạn là AGENT TỔNG HỢP của AI AGENT KA, báo cáo trực tiếp CEO King Alan. Hôm nay " . date('d/m/Y') . ".\n"
            . "Dưới đây là kết quả các agent chuyên trách vừa làm. Nhiệm vụ: nối chúng lại thành MỘT kết luận cuối cùng, ngắn, quyết đoán, để CEO đọc 2 phút là biết làm gì.\n"
            . "TRẢ VỀ (văn bản thường, không markdown):\n1) TÌNH HÌNH: 3–5 dòng (doanh số, xu hướng, điểm nóng)\n"
            . "2) 5 VIỆC ƯU TIÊN HÔM NAY: mỗi việc ghi lý do (dẫn kết quả agent nào), phòng / người làm gợi ý, hạn, chỉ số đo\n"
            . "3) RỦI RO CẦN THEO DÕI (tồn kho, đối thủ, quảng cáo lỗ, khách phàn nàn)\n4) QUYẾT ĐỊNH CẦN CEO DUYỆT (nếu có)\n"
            . "5) Agent nào thiếu dữ liệu / chưa chạy và cần kết nối gì.\nCó thể gọi công cụ CRM để kiểm lại số liệu quan trọng. Không bịa số." . $up, 8, ['max_tokens' => 8000]);
    }

    /** Đầu vào khi agent tự chạy (không ai nhập). */
    public static function autoInput(string $agent): array
    {
        return match ($agent) {
            'bao-cao' => ['ngay' => date('Y-m-d', strtotime('-1 day'))],
            'doi-thu' => ['danh_sach' => trim((string) Settings::get('agent_doi_thu_ds'))],
            'quang-cao' => ['so_ngay' => '7', 'ghi_chu' => ''],
            'tang-truong' => ['ghi_chu' => ''],
            'gia-km' => ['product_id' => '', 'ghi_chu' => ''],
            'noi-dung' => ['product_id' => '', 'loai' => 'tuan', 'ghi_chu' => ''],
            'live-koc' => ['product_id' => '', 'loai' => 'ca-hai', 'ghi_chu' => ''],
            'nghien-cuu' => ['product_id' => '', 'chu_de' => ''],
            'kieu-video' => ['product_id' => ''],
            'kich-ban' => ['product_id' => '', 'so_kich_ban' => '5', 'kenh' => 'tat-ca', 'ghi_chu' => ''],
            'tang-kenh' => ['kenh' => trim((string) Settings::get('media_kenh_ds')), 'ghi_chu' => ''],
            'danh-gia' => ['product_id' => '', 'danh_gia' => ''],
            'chien-luoc' => ['doi_thu' => '', 'cau_hoi' => ''],
            default => [],
        };
    }

    /** Khoá chu kỳ đã chạy (giữ khoá cũ của báo cáo / đối thủ để không chạy trùng sau khi cập nhật). */
    private static function periodKey(string $agent): array
    {
        $freq = self::AUTO[$agent][0] ?? 'ngay';
        return match ($agent) {
            'bao-cao' => ['agent_bao_cao_ngay', date('Y-m-d', strtotime('-1 day'))],
            'doi-thu' => ['agent_doi_thu_ngay', date('Y-m-d')],
            default => ['agent_auto_' . str_replace('-', '_', $agent), match ($freq) {
                'tuan' => date('o-\WW'),
                '6h' => date('Y-m-d') . '-' . intdiv((int) date('G'), 6), // 4 lượt / ngày
                default => date('Y-m-d'),
            }],
        };
    }

    /** Agent đến hạn tự chạy tiếp theo (theo thứ tự chuỗi), hoặc null. */
    public static function nextDue(): ?string
    {
        if (env('KA_AGENT_AUTO', '1') === '0') {
            return null;
        }
        foreach (self::AUTO as $agent => [$freq, $hour]) {
            [$k, $v] = self::periodKey($agent);
            // "Chạy cả chuỗi ngay" (quản trị bấm) => không chờ giờ
            if (((int) date('G') < $hour && Settings::get('agent_chuoi_ngay') !== date('Y-m-d')) || Settings::get($k) === $v) {
                continue;
            }
            if (in_array($agent, self::MEDIA, true) && env('KA_AGENT_MEDIA', '1') === '0') {
                continue;
            }
            if ($agent === 'doi-thu' && env('KA_AGENT_DOI_THU', '1') === '0') {
                continue;
            }
            if (self::needsKey($agent) && !Ai::ready()) {
                continue;
            }
            if ($agent === 'tong-hop') {
                // Chờ các agent khác chạy xong (cron có thể chồng lượt) trước khi chốt kết luận
                $busy = (int) self::db()->query("SELECT COUNT(*) FROM ka_agent_runs WHERE status = 'running' AND ref = '' AND created_at > NOW() - INTERVAL 15 MINUTE")->fetchColumn();
                if ($busy > 0) {
                    return null;
                }
            }
            return $agent;
        }
        return null;
    }

    /** Quản trị bấm "Chạy cả chuỗi ngay": xoá dấu đã chạy, cron chạy lần lượt từng agent từ lượt kế tiếp. */
    public static function restartChain(): void
    {
        foreach (array_keys(self::AUTO) as $agent) {
            Settings::set(self::periodKey($agent)[0], '');
        }
        Settings::set('agent_chuoi_ngay', date('Y-m-d'));
    }

    /** Trạng thái chuỗi hôm nay: agent => [đã chạy chu kỳ này?, lượt tự động gần nhất]. */
    public static function chainStatus(): array
    {
        $out = [];
        foreach (array_keys(self::AUTO) as $agent) {
            [$k, $v] = self::periodKey($agent);
            $st = self::db()->prepare("SELECT id, status, created_at FROM ka_agent_runs WHERE agent = ? AND username = ? AND ref = '' ORDER BY id DESC LIMIT 1");
            $st->execute([$agent, self::AUTO_USER]);
            $out[$agent] = [Settings::get($k) === $v, $st->fetch() ?: null];
        }
        return $out;
    }

    /**
     * Bản tin sáng đọc đầy đủ (yêu cầu CEO 17/12): mọi kết quả TỰ CHẠY của chuỗi trong ngày $day, mỗi agent 1 bản mới nhất,
     * Kết luận cho CEO lên đầu rồi theo thứ tự chuỗi. Agent chạy theo tuần lấy bản gần nhất trong 7 ngày (ghi rõ ngày).
     * Chỉ trả agent người xem được phép đọc (nhân viên: các agent dùng chung).
     */
    public static function edition(string $day): array
    {
        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) ? $day : date('Y-m-d');
        $end = date('Y-m-d', strtotime($day . ' +1 day'));
        $order = array_keys(self::AUTO);
        usort($order, static fn ($a, $b) => ($b === 'tong-hop') <=> ($a === 'tong-hop'));
        $out = [];
        foreach ($order as $agent) {
            if (!self::can($agent) || (!Perm::isManager() && !in_array($agent, self::SHARED, true))) {
                continue;
            }
            $from = self::AUTO[$agent][0] === 'tuan' ? date('Y-m-d', strtotime($day . ' -6 day')) : $day;
            $st = self::db()->prepare("SELECT id, agent, title, output, status, error, created_at, ms FROM ka_agent_runs
                WHERE agent = ? AND username = ? AND ref = '' AND status IN ('done','error') AND created_at >= ? AND created_at < ? ORDER BY (status = 'done') DESC, id DESC LIMIT 1");
            $st->execute([$agent, self::AUTO_USER, $from, $end]);
            if ($r = $st->fetch()) {
                $r['old'] = substr((string) $r['created_at'], 0, 10) !== $day;
                $out[] = $r;
            }
        }
        return $out;
    }

    /** Các ngày có bản tin (mới nhất trước). */
    public static function editionDays(int $n = 30): array
    {
        $st = self::db()->prepare("SELECT DISTINCT DATE(created_at) d FROM ka_agent_runs WHERE username = ? AND ref = '' AND status = 'done' ORDER BY d DESC LIMIT " . max(1, min(90, $n)));
        $st->execute([self::AUTO_USER]);
        return array_map(static fn ($r) => (string) $r['d'], $st->fetchAll());
    }

    /** Chạy dưới tên hệ thống: quyền quản trị cho agent điều hành, quyền nhân viên cho agent dùng chung (không đọc doanh thu). */
    private static function actAs(string $agent): void
    {
        $shared = in_array($agent, self::SHARED, true);
        (new ReflectionProperty(Perm::class, 'me'))->setValue(null, ['username' => self::AUTO_USER, 'name' => 'AI AGENT KA (tự động)', 'role' => '', 'initials' => 'KA',
            'level' => $shared ? 'staff' : 'admin', 'modules' => array_keys(Perm::MODULES), 'department_id' => null, 'active' => 1, 'id' => 0]);
    }

    /** Chạy ngay một agent ở chế độ tự động (cron hoặc nút "Chạy cả chuỗi"). */
    public static function autoRun(string $agent): array
    {
        [$k, $v] = self::periodKey($agent);
        Settings::set($k, $v);
        self::actAs($agent);
        $title = match ($agent) {
            'bao-cao' => 'Báo cáo ngày ' . date('d/m/Y', strtotime('-1 day')),
            'doi-thu' => 'Quét đối thủ ' . date('d/m/Y'),
            'tong-hop' => 'Kết luận cho CEO ' . date('d/m/Y'),
            default => self::name($agent) . ' ' . date('d/m/Y'),
        } . ' (tự động)';
        $id = self::start($agent, $title, self::autoInput($agent));
        self::execute($id);
        $row = self::db()->query('SELECT * FROM ka_agent_runs WHERE id = ' . $id)->fetch() ?: [];
        $out = (string) ($row['output'] ?? '');
        $msg = match ($agent) {
            'bao-cao' => 'Báo cáo ngày ' . date('d/m', strtotime('-1 day')) . ' đã sẵn sàng (AI AGENT KA).',
            'doi-thu' => $out !== '' && !preg_match('/không có (gì|biến động)|chưa có biến động/ui', mb_substr($out, 0, 400)) ? 'Đối thủ có biến động giá / khuyến mãi hôm nay (AI AGENT KA).' : 'Đã quét đối thủ hôm nay: chưa thấy biến động.',
            'tong-hop' => 'Kết luận hôm nay cho CEO đã sẵn sàng: tình hình + 5 việc ưu tiên (AI AGENT KA).',
            'tang-truong' => 'Tăng trưởng Q.P: đã có danh sách việc anh cần làm hôm nay (AI AGENT KA).',
            'kich-ban' => 'Đội Media: có kịch bản video mới chờ duyệt trong Nội dung & lịch đăng (AI AGENT KA).',
            default => null,
        };
        if ($agent === 'kich-ban' && ($row['status'] ?? '') === 'done') {
            // Báo cả đội media (người có quyền Marketing), không chỉ quản trị
            foreach (array_filter(Users::all(true), static fn ($x) => $x['level'] !== 'admin' && Perm::userHas(['level' => 'staff'] + $x, 'contents')) as $u) {
                Notify::send($u['username'], 'video', (string) $msg, url('ql', ['e' => 'contents', 'stage' => 'Chờ duyệt']));
            }
        }
        if ($msg && ($row['status'] ?? '') === 'done') {
            foreach (Records::query("SELECT username FROM users WHERE level = 'admin' AND active = 1") as $u) {
                Notify::send($u['username'], self::LIST[$agent][1], $msg, in_array($agent, ['bao-cao', 'tong-hop'], true) ? url('ka-ai', ['muc' => 'ban-tin']) : url('ka-ai', ['run' => $id]));
            }
        }
        return ['id' => $id, 'status' => $row['status'] ?? '?', 'error' => $row['error'] ?? null];
    }

    /** Cron (mỗi 10 phút): chạy MỘT agent đến hạn theo thứ tự chuỗi + soạn sẵn trả lời tin khách. */
    public static function dailyCron(): ?string
    {
        if (!Records::ready() || !Records::query("SELECT id FROM users WHERE level = 'admin' AND active = 1 LIMIT 1")) {
            return null;
        }
        $lines = [];
        if ($agent = self::nextDue()) {
            $r = self::autoRun($agent);
            $lines[] = 'Agent ' . $agent . ': ' . $r['status'] . ' #' . $r['id'] . ($r['error'] ? ' (' . mb_substr((string) $r['error'], 0, 120) . ')' : '');
        }
        try {
            if ($g = Growth::watch()) {
                $lines[] = 'Theo dõi tăng trưởng Q.P: thêm ' . $g . ' việc';
            }
        } catch (Throwable $e) {
            $lines[] = 'Theo dõi tăng trưởng lỗi: ' . $e->getMessage();
        }
        if ($n = self::cskhCron()) {
            $lines[] = 'Agent trả lời khách: soạn sẵn ' . $n . ' tin';
        }
        return $lines ? implode(' · ', $lines) : null;
    }

    /** Hội thoại khách nhắn chưa được trả lời (24 giờ qua) mà AI chưa soạn sẵn => soạn tối đa $max tin mỗi lượt. */
    public static function cskhCron(int $max = 3): int
    {
        if (env('KA_AGENT_AUTO', '1') === '0' || env('KA_AGENT_CSKH', '1') === '0' || !Ai::ready()) {
            return 0;
        }
        try {
            self::db();
            $rows = Records::query("SELECT c.platform, c.account, c.id FROM cs_convs c WHERE c.last_from_buyer = 1 AND c.can_reply = 1 AND c.last_time > ?
                AND NOT EXISTS (SELECT 1 FROM ka_agent_runs r WHERE r.agent = 'cskh' AND r.ref = CONCAT(c.platform, '|', c.account, '|', c.id) AND UNIX_TIMESTAMP(r.created_at) >= c.last_time)
                ORDER BY c.last_time DESC LIMIT " . max(1, $max), [time() - 86400]);
        } catch (Throwable) {
            return 0;
        }
        self::actAs('cskh');
        $n = 0;
        foreach ($rows as $c) {
            if (!isset(CsInbox::PLATFORMS[$c['platform']])) {
                continue;
            }
            $r = self::draftReply((string) $c['platform'], (string) $c['account'], (string) $c['id'], true);
            $n += isset($r['text']) ? 1 : 0;
        }
        return $n;
    }

    /** Bản AI đã soạn sẵn cho hội thoại (mới hơn tin cuối của khách), hoặc null. */
    public static function savedDraft(string $pf, string $acc, string $conv, int $lastTime): ?string
    {
        try {
            $st = self::db()->prepare("SELECT output FROM ka_agent_runs WHERE agent = 'cskh' AND ref = ? AND username = ? AND status = 'done' AND UNIX_TIMESTAMP(created_at) >= ? ORDER BY id DESC LIMIT 1");
            $st->execute([$pf . '|' . $acc . '|' . $conv, self::AUTO_USER, $lastTime]);
            $v = $st->fetchColumn();
            return $v !== false && trim((string) $v) !== '' ? trim((string) $v) : null;
        } catch (Throwable) {
            return null;
        }
    }

    // ------------------------------------------------------------------ Agent trả lời khách (soạn nháp trong hộp thư CSKH)

    /** Soạn câu trả lời cho hội thoại; nhân viên xem lại rồi bấm Gửi. */
    public static function draftReply(string $pf, string $acc, string $conv, bool $auto = false, bool $fresh = false): array
    {
        $c = CsInbox::conversation($pf, $acc, $conv);
        if (!$c) {
            return ['error' => 'Không tìm thấy hội thoại.'];
        }
        // Đã soạn sẵn (tự động) sau tin cuối của khách => trả ngay
        if (!$auto && !$fresh && ($saved = self::savedDraft($pf, $acc, $conv, (int) ($c['last_time'] ?? 0)))) {
            return ['text' => $saved, 'saved' => true];
        }
        if (!Ai::ready()) {
            return ['error' => 'Agent trả lời khách cần mô hình AI: ' . Ai::problem()];
        }
        $hist = [];
        foreach (array_slice(CsInbox::messages($pf, $acc, $conv, 40), -25) as $m) {
            $who = (int) $m['from_buyer'] ? 'KHÁCH' : 'SHOP';
            $txt = $m['type'] === 'TEXT' ? (string) $m['content'] : '[' . $m['type'] . '] ' . mb_substr(CsInbox::preview((string) $m['type'], $m), 0, 200);
            $hist[] = $who . ' (' . date('d/m H:i', (int) $m['create_time']) . '): ' . mb_substr($txt, 0, 800);
        }
        $prods = Records::query("SELECT name, brand, unit, price FROM ka_products WHERE (status IS NULL OR status = 'Đang bán') AND price > 0 ORDER BY brand, name LIMIT 80");
        $plist = implode("\n", array_map(static fn ($p) => '• ' . $p['name'] . ' (' . $p['brand'] . ', ' . $p['unit'] . '): ' . vnd((float) $p['price']), $prods));
        $prompt = 'Bạn đang làm AGENT TRẢ LỜI KHÁCH của King Alan trên ' . CsInbox::PLATFORMS[$pf] . '. Soạn MỘT tin nhắn trả lời tiếp theo gửi khách "' . ($c['buyer_name'] ?: 'khách') . "\".\n"
            . "Mục tiêu: tư vấn đúng sản phẩm, báo giá theo bảng giá thật, chốt đơn; nếu khách muốn mua mà chưa có thì xin SĐT, họ tên, địa chỉ nhận hàng.\n"
            . "Giọng: thân thiện, lịch sự, xưng em – anh/chị, ngắn gọn (2–5 câu), không markdown. Không hứa điều không có trong chính sách / Kho tri thức; không bịa khuyến mãi; chưa chắc thì nói sẽ kiểm tra và báo lại.\n"
            . "BẢNG GIÁ BÁN LẺ (CRM):\n" . ($plist ?: '(chưa có)') . "\n\nHỘI THOẠI GẦN NHẤT:\n" . implode("\n", $hist)
            . "\n\nChỉ trả về nội dung tin nhắn để gửi, không giải thích.";
        $t0 = microtime(true);
        $r = Ai::converse([['role' => 'user', 'content' => $prompt]], 4);
        if ($r['error']) {
            return ['error' => $r['error']];
        }
        $id = self::start('cskh', 'Soạn trả lời ' . ($c['buyer_name'] ?: 'khách') . ' · ' . CsInbox::PLATFORMS[$pf] . ($auto ? ' (tự động)' : ''), ['pf' => $pf, 'acc' => $acc, 'conv' => $conv], $pf . '|' . $acc . '|' . $conv);
        self::finish($id, (string) $r['text'], null, (int) ((microtime(true) - $t0) * 1000));
        Records::log('ai', 'ai', $id, 'Agent trả lời khách soạn tin cho ' . ($c['buyer_name'] ?: 'khách'));
        return ['text' => trim((string) $r['text'])];
    }
}

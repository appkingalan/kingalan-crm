<?php
declare(strict_types=1);

/**
 * Đội Media trong AI AGENT KA (yêu cầu CEO 15/12/2026):
 *   Nghiên cứu (vấn đề khách quan tâm, trực 24/7) → Phân tích kiểu video bán hàng hiệu quả từng sản phẩm
 *   → Viết kịch bản video (tự đưa vào "Nội dung & lịch đăng" cho đội media quay) → Xây kênh & affiliate (lịch đăng tuần, brief KOC).
 * Quy định CEO: nhân viên không xem doanh số => dữ liệu đưa cho AI ở đây chỉ là tỉ trọng / thứ hạng, không có số tiền, số đơn tuyệt đối.
 */
final class MediaTeam
{
    /** Các kiểu video bán hàng agent cân nhắc cho từng sản phẩm. */
    public const FORMATS = [
        'Demo / thử nghiệm trực quan (đổ nước, kéo, chà, so độ thấm, độ xơ)',
        'Before / After (trước – sau khi dùng)',
        'Review trải nghiệm thật (nói trước camera)',
        'So sánh với loại thường / hàng trôi nổi (không nêu tên, không hạ bệ đối thủ)',
        'Unboxing / đập hộp combo, quà tặng',
        'POV / tình huống đời thường (hài, đồng cảm)',
        'Mẹo chăm da / kiến thức (giáo dục, chuyên gia)',
        'Trả lời bình luận khách (green screen / reply video)',
        'Câu chuyện thương hiệu / hậu trường xưởng, kho, đóng gói',
        'Bắt trend âm thanh / định dạng đang hot',
        'Cắt clip từ livestream / flash sale, săn deal',
        'ASMR / cận cảnh chất liệu',
    ];

    /** Khung giờ đăng mặc định khi chưa có kế hoạch kênh. */
    public const SLOTS = ['11:30', '19:00', '21:00'];

    public static function json(array $a): string
    {
        return json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Danh mục sản phẩm đang bán (chỉ tên / quy cách / thương hiệu, không giá vốn). */
    public static function catalog(int $limit = 40): string
    {
        $rows = Records::query("SELECT name, brand, unit FROM ka_products WHERE (status IS NULL OR status IN ('Đang bán','Chuẩn bị ra mắt')) ORDER BY brand = 'Q.P Cosmétique' DESC, brand, name LIMIT " . max(1, min(80, $limit)));
        return implode("\n", array_map(static fn ($p) => '• ' . $p['name'] . ($p['brand'] ? ' (' . $p['brand'] . ')' : '') . ($p['unit'] ? ' · ' . $p['unit'] : ''), $rows));
    }

    /** Tiêu đề nội dung đã có 30 ngày qua (tránh trùng ý tưởng). */
    public static function recentTitles(int $limit = 40): array
    {
        try {
            return array_column(Records::query('SELECT title FROM ka_contents WHERE created_at >= NOW() - INTERVAL 30 DAY ORDER BY id DESC LIMIT ' . max(1, min(100, $limit))), 'title');
        } catch (Throwable) {
            return [];
        }
    }

    // ------------------------------------------------------------------ 1) Nghiên cứu vấn đề khách quan tâm

    public static function researchPrompt(array $in, string $prev, string $up): string
    {
        $brief = Agents::brief((int) ($in['product_id'] ?? 0));
        $topic = trim((string) ($in['chu_de'] ?? ''));
        return "Bạn là NHÂN VIÊN NGHIÊN CỨU THỊ TRƯỜNG của Đội Media King Alan (AI AGENT KA). Hôm nay " . date('H:i d/m/Y') . ".\n"
            . "Mục tiêu: tìm những VẤN ĐỀ, NỖI LO, CÂU HỎI THẬT mà khách đang quan tâm / nhức nhối trên mạng, để đội Content biến thành kịch bản video bán hàng, giúp kênh tăng view, tăng follow và affiliate ra đơn.\n"
            . ($brief !== '' ? $brief . "\nTập trung vào nhóm khách và vấn đề liên quan sản phẩm này.\n" : "Sản phẩm của công ty (ưu tiên Q.P Cosmétique: bông tẩy trang, nước tẩy trang, sữa rửa mặt; sau đó ALAN Farm, KINGALAN Home):\n" . self::catalog() . "\n")
            . ($topic !== '' ? "Chủ đề CEO / đội media muốn đào sâu: $topic\n" : '')
            . "\nNGUỒN PHẢI QUÉT (dùng web_search ít nhất 15 lần, chia đều; dùng web_fetch đọc bài / trang khi đọc được):\n"
            . "1) TikTok: video và bình luận về bông tẩy trang, tẩy trang, rửa mặt, da mụn, da nhạy cảm (tìm \"tiktok bông tẩy trang\", hashtag #bongtaytrang #skincare #taytrang, câu hỏi trong bình luận).\n"
            . "2) Facebook: nhóm skincare / làm đẹp, fanpage thương hiệu, bài hỏi đáp (\"group skincare bông tẩy trang bị xơ\", \"review bông tẩy trang facebook\").\n"
            . "3) Google: câu hỏi mọi người hay hỏi (\"tại sao\", \"có nên\", \"cách\", \"loại nào tốt\"), diễn đàn (webtretho, tinhte, voz, reddit), báo làm đẹp, YouTube.\n"
            . "4) Shopee / Lazada / TikTok Shop: đánh giá 1–3 sao của sản phẩm cùng loại (khách chê gì), câu hỏi trong phần hỏi đáp.\n"
            . "Trang cần đăng nhập / chặn máy đọc: dùng đoạn trích kết quả tìm kiếm và ghi \"(từ kết quả tìm kiếm)\". Không bịa lời khách; mỗi vấn đề phải có ít nhất 1 nguồn (link).\n"
            . "\nTIẾNG NÓI KHÁCH CỦA CHÍNH MÌNH (tin nhắn khách gửi shop 14 ngày qua, dữ liệu thật CRM):\n" . (Agents::buyerVoices(200) ?: '(chưa có tin nhắn)') . "\n"
            . ($prev !== '' ? "\nKẾT QUẢ LƯỢT NGHIÊN CỨU TRƯỚC (đừng lặp lại y nguyên; đánh dấu [MỚI] cho vấn đề mới xuất hiện, [NÓNG LÊN] nếu nhắc nhiều hơn):\n" . mb_substr($prev, 0, 5000) . "\n" : '')
            . "\nTRẢ VỀ (văn bản thường, không markdown, không bảng ký tự |):\n"
            . "A) TOP 10 VẤN ĐỀ KHÁCH QUAN TÂM, xếp theo mức độ (Cao / Trung bình), mỗi vấn đề gồm:\n"
            . "   • Vấn đề (viết bằng lời khách thật, có trích 1–2 câu khách nói)\n   • Nhóm khách (da gì, tuổi, hoàn cảnh)\n   • Mức độ + dấu hiệu (gặp ở bao nhiêu nguồn, bình luận nhiều không)\n"
            . "   • Nguồn (link)\n   • Sản phẩm nào của mình giải quyết được và giải quyết thế nào (CHỈ dùng đặc điểm thật trong CRM / website chính thức; không có thì ghi \"chưa có SP phù hợp\" = cơ hội sản phẩm mới)\n"
            . "   • Góc nội dung gợi ý + 3 câu hook mở đầu 3 giây\n"
            . "B) XU HƯỚNG ĐANG LÊN trên TikTok / Facebook (âm thanh, định dạng, từ khoá) có thể bắt cho sản phẩm mình.\n"
            . "C) TỪ KHOÁ khách hay tìm (dùng cho tiêu đề, caption, hashtag).\n"
            . "D) 3 Ý TƯỞNG VIDEO ĐÁNG LÀM NGAY HÔM NAY (đưa sang nhân viên Content viết kịch bản).\n"
            . 'Quy định: mỹ phẩm không nói chữa bệnh / điều trị; không hạ bệ thương hiệu khác.' . $up;
    }

    // ------------------------------------------------------------------ 2) Phân tích kiểu video bán hàng

    /** Hiệu quả nội dung thật (không có số tiền): affiliate TikTok theo kiểu nội dung, video ra đơn tốt nhất, video của kênh mình. */
    public static function videoData(int $productId = 0, int $days = 60): array
    {
        $out = ['ky' => date('d/m/Y', strtotime("-$days day")) . ' – ' . date('d/m/Y'), 'ghi_chu' => 'Chỉ có tỉ trọng % và thứ hạng (quy định: nhân viên không xem doanh số).'];
        $from = strtotime("-$days day");
        $sku = '';
        if ($productId > 0 && ($p = Records::find('products', $productId))) {
            $sku = (string) ($p['tiktok_sku'] ?? '') ?: (string) ($p['sku'] ?? '');
            $out['san_pham'] = $p['name'];
        }
        try {
            $pdo = TikTokAffiliate::db();
            $w = 'create_time >= ? AND returned = 0' . ($sku !== '' ? ' AND (seller_sku = ? OR sku_name LIKE ?)' : '');
            $p = $sku !== '' ? [$from, $sku, '%' . ($out['san_pham'] ?? $sku) . '%'] : [$from];
            $st = $pdo->prepare("SELECT content_type t, COUNT(DISTINCT order_id) n, COUNT(DISTINCT NULLIF(content_id,'')) c FROM tiktok_aff_orders WHERE $w GROUP BY content_type");
            $st->execute($p);
            $rows = $st->fetchAll();
            $tot = array_sum(array_column($rows, 'n')) ?: 1;
            $out['affiliate_theo_kieu'] = array_map(static fn ($r) => ['kieu' => TikTokAffiliate::typeLabel((string) $r['t']), 'ti_trong_don_pct' => round($r['n'] / $tot * 100, 1), 'so_noi_dung_ra_don' => (int) $r['c']], $rows);
            // Sản phẩm nào bán nhờ video / live nhiều nhất (tỉ trọng)
            if ($sku === '') {
                $st = $pdo->prepare("SELECT sku_name, content_type t, COUNT(DISTINCT order_id) n FROM tiktok_aff_orders WHERE $w AND sku_name <> '' GROUP BY sku_name, content_type ORDER BY n DESC LIMIT 40");
                $st->execute($p);
                $bySku = [];
                foreach ($st->fetchAll() as $r) {
                    $bySku[(string) $r['sku_name']][TikTokAffiliate::typeLabel((string) $r['t'])] = (int) $r['n'];
                }
                $out['san_pham_theo_kieu_pct'] = [];
                foreach (array_slice($bySku, 0, 8, true) as $name => $m) {
                    $s = array_sum($m) ?: 1;
                    $out['san_pham_theo_kieu_pct'][] = ['san_pham' => mb_substr($name, 0, 90)] + array_map(static fn ($n) => round($n / $s * 100) . '%', $m);
                }
            }
            $st = $pdo->prepare("SELECT creator, content_id, COUNT(DISTINCT order_id) n, MAX(sku_name) sp FROM tiktok_aff_orders WHERE $w AND content_type = 'VIDEO' AND content_id <> '' AND creator <> '' GROUP BY creator, content_id ORDER BY n DESC LIMIT 10");
            $st->execute($p);
            $vids = [];
            foreach ($st->fetchAll() as $i => $r) {
                $link = 'https://www.tiktok.com/@' . rawurlencode((string) $r['creator']) . '/video/' . $r['content_id'];
                $vids[] = ['hang' => $i + 1, 'creator' => '@' . $r['creator'], 'san_pham' => mb_substr((string) $r['sp'], 0, 80), 'link' => $link] + (($cap = self::caption($link, $i < 6)) !== '' ? ['caption' => $cap] : []);
            }
            $out['video_affiliate_ra_don_tot_nhat'] = $vids;
        } catch (Throwable $e) {
            $out['affiliate'] = 'Chưa đọc được dữ liệu affiliate TikTok: ' . mb_substr($e->getMessage(), 0, 120);
        }
        try {
            $own = Records::query("SELECT format, channel, COUNT(*) n, ROUND(AVG(views)) v, ROUND(AVG((COALESCE(likes,0) + COALESCE(comments,0) + COALESCE(shares,0)) / NULLIF(views,0) * 100), 2) er,
                    ROUND(SUM(COALESCE(orders,0)) / NULLIF(SUM(views),0) * 1000, 2) don_1000
                FROM ka_contents WHERE stage = 'Đã đăng' AND views > 0 AND COALESCE(publish_at, created_at) >= ? GROUP BY format, channel ORDER BY v DESC LIMIT 20", [date('Y-m-d', $from)]);
            $out['kenh_minh_theo_dinh_dang'] = array_map(static fn ($r) => ['dinh_dang' => $r['format'], 'kenh' => $r['channel'], 'so_bai' => (int) $r['n'], 'view_tb' => (int) $r['v'], 'tuong_tac_pct' => $r['er'], 'don_tren_1000_view' => $r['don_1000']], $own);
            $out['video_kenh_minh_nhieu_view'] = array_map(static fn ($r) => ['tieu_de' => $r['title'], 'kenh' => $r['channel'], 'view' => (int) $r['views'], 'kich_ban' => mb_substr((string) $r['script'], 0, 300)],
                Records::query("SELECT title, channel, views, script FROM ka_contents WHERE stage = 'Đã đăng' AND views > 0 AND COALESCE(publish_at, created_at) >= ? ORDER BY views DESC LIMIT 6", [date('Y-m-d', $from)]));
        } catch (Throwable) {
        }
        return $out;
    }

    /** Caption video TikTok qua oEmbed công khai (lưu đệm). $fetch = false: chỉ đọc đệm. */
    public static function caption(string $link, bool $fetch = true): string
    {
        $cache = json_decode((string) Settings::get('media_video_caps', '{}'), true) ?: [];
        if (isset($cache[$link])) {
            return (string) $cache[$link];
        }
        if (!$fetch || env('APP_ENV', 'production') === 'local' || env('KA_MEDIA_OEMBED', '1') === '0') {
            return '';
        }
        $r = LinkReader::read('https://www.tiktok.com/oembed?url=' . rawurlencode($link));
        $j = $r['ok'] ? json_decode($r['text'], true) : null;
        if (!is_array($j) && $r['ok'] && preg_match('/"title"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/u', $r['text'], $m)) {
            $j = ['title' => json_decode('"' . $m[1] . '"') ?? ''];
        }
        $cap = is_array($j) ? mb_substr(trim((string) ($j['title'] ?? '')), 0, 300) : '';
        $cache[$link] = $cap;
        Settings::set('media_video_caps', self::json(array_slice($cache, -300, null, true)));
        return $cap;
    }

    public static function formatPrompt(array $in, string $up): string
    {
        $pid = (int) ($in['product_id'] ?? 0);
        $brief = Agents::brief($pid);
        return "Bạn là CHUYÊN GIA VIDEO BÁN HÀNG của Đội Media King Alan (AI AGENT KA).\nNhiệm vụ: phân tích " . ($brief !== '' ? 'sản phẩm dưới đây' : 'các sản phẩm chủ lực (Q.P Cosmétique trước, tối đa 5 sản phẩm)')
            . " NÊN LÀM KIỂU VIDEO BÁN HÀNG NÀO để ra đơn và tăng kênh hiệu quả nhất, cho cả kênh của shop và creator affiliate.\n"
            . ($brief !== '' ? $brief . "\n" : "Danh mục:\n" . self::catalog(25) . "\n")
            . "\nDỮ LIỆU THẬT (TikTok affiliate + video kênh mình, 60 ngày):\n" . self::json(self::videoData($pid)) . "\n"
            . "(Video affiliate ra đơn tốt nhất có link: dùng web_fetch / web_search xem nội dung, hook, độ dài, cách quay nếu đọc được; không đọc được thì suy từ caption và ghi rõ.)\n"
            . "\nCÁC KIỂU VIDEO CẦN CÂN NHẮC:\n• " . implode("\n• ", self::FORMATS) . "\n"
            . "\nCÁCH LÀM: (1) đọc dữ liệu thật để biết kiểu nào đang ra đơn; (2) web_search xem video bán chạy của sản phẩm cùng loại trên TikTok / Reels / Shopee Video đang làm kiểu gì (nêu link); "
            . "(3) đặt cạnh vấn đề khách quan tâm (kết quả agent Nghiên cứu bên dưới nếu có).\n"
            . "\nTRẢ VỀ (văn bản thường, không markdown) cho TỪNG sản phẩm:\n"
            . "• TOP 3 KIỂU VIDEO NÊN LÀM, xếp hạng, mỗi kiểu: vì sao (dẫn số liệu / link / insight), độ dài khuyên dùng, công thức hook 3 giây, cấu trúc cảnh (mở – thân – chốt), CTA, nên đăng ở kênh shop hay giao creator affiliate, chi phí / độ khó quay (Thấp / TB / Cao)\n"
            . "• 1 kiểu NÊN TRÁNH và lý do\n• Điểm \"bằng chứng\" phải quay rõ trên hình (điều làm khách tin: thấm, không xơ, mềm, quy cách...)\n"
            . "Cuối cùng: BẢNG CHỐT ngắn \"sản phẩm → kiểu video số 1 → kênh\" để nhân viên Content dùng ngay.\n"
            . 'Không bịa số liệu, không nêu số tiền doanh thu. Mỹ phẩm không nói chữa bệnh.' . $up;
    }

    // ------------------------------------------------------------------ 3) Viết kịch bản video

    public static function scriptPrompt(array $in, string $up): string
    {
        $n = max(1, min(10, (int) ($in['so_kich_ban'] ?? 5) ?: 5));
        $kenh = [
            'tat-ca' => 'trộn: TikTok kênh shop, Facebook Reels, YouTube Shorts và 1–2 kịch bản giao creator affiliate (KOC)',
            'tiktok' => 'TikTok kênh shop', 'reels' => 'Facebook Reels (Fanpage)', 'shorts' => 'YouTube Shorts', 'koc' => 'creator affiliate / KOC quay (brief để gửi creator)',
        ][$in['kenh'] ?? 'tat-ca'] ?? 'TikTok kênh shop';
        $slots = self::slots();
        return "Bạn là NHÂN VIÊN CONTENT của Đội Media King Alan (AI AGENT KA). Nhiệm vụ: chuyển INSIGHT khách hàng thành $n KỊCH BẢN VIDEO NGẮN BÁN HÀNG sẵn để đội media quay ngay. Kênh: $kenh.\n"
            . (Agents::brief((int) ($in['product_id'] ?? 0)) ?: "Sản phẩm: chọn từ danh mục, ưu tiên Q.P Cosmétique và sản phẩm khớp với vấn đề khách đang quan tâm nhất:\n" . self::catalog(25)) . "\n"
            . 'Yêu cầu thêm: ' . (trim((string) ($in['ghi_chu'] ?? '')) ?: '(không có)') . "\n"
            . "Ý tưởng đã làm 30 ngày qua (KHÔNG lặp lại): " . (implode(' · ', self::recentTitles()) ?: '(chưa có)') . "\n"
            . "Khung giờ đăng nên dùng: " . implode(', ', $slots) . ". Lên lịch các video trong 3 ngày tới, bắt đầu từ " . date('d/m/Y', strtotime('+1 day')) . ", không 2 video cùng kênh cùng giờ.\n"
            . "\nMỖI KỊCH BẢN BẮT ĐẦU BẰNG ĐÚNG MỘT DÒNG TIÊU ĐỀ THEO MẪU (để hệ thống tự đưa vào lịch đăng):\n"
            . "=== KỊCH BẢN 1 | <tên video ngắn gọn> | <TikTok | Facebook Reels | YouTube Shorts | KOC> | <dd/mm/yyyy HH:MM> ===\n"
            . "rồi các mục (văn bản thường, không markdown):\n"
            . "Sản phẩm: ...\nInsight dùng: (vấn đề khách, trích lời khách + nguồn từ kết quả Nghiên cứu)\nKiểu video: (theo kết quả Phân tích kiểu video)\nThời lượng: ...\n"
            . "HOOK 0–3 giây: lời thoại + chữ to trên màn hình + hình mở đầu\n"
            . "CẢNH QUAY: Cảnh 1 (0–3s) / Cảnh 2 ... mỗi cảnh ghi: hình quay (góc máy, đạo cụ, người đóng) · lời thoại / giọng đọc · chữ trên màn hình\n"
            . "CHỐT & CTA: (bấm giỏ hàng / ghim sản phẩm / comment...)\nCaption: ...\nHashtag: 5–8 cái\nNhạc / âm thanh gợi ý: ...\nGhi chú quay: ánh sáng, đạo cụ cần chuẩn bị\n"
            . "Brief cho creator (chỉ khi kênh là KOC): điểm bắt buộc nói, điều không được nói\n"
            . "\nQuy tắc: chỉ nói công dụng / đặc điểm thật (CRM, website chính thức); mỹ phẩm không nói chữa / điều trị; không hứa giá khuyến mãi không có trong dữ liệu; không chê tên thương hiệu khác; câu thoại nói tự nhiên kiểu người Việt trên TikTok."
            . $up;
    }

    /** Khung giờ đăng: từ kế hoạch kênh gần nhất (dòng "KHUNG GIỜ: ..."), không có thì mặc định. */
    public static function slots(): array
    {
        $r = Agents::lastOutput('tang-kenh', PHP_INT_MAX, 15);
        if ($r && preg_match('/KHUNG GI[ỜO][^:\n]*:\s*([^\n]+)/iu', (string) $r['output'], $m) && preg_match_all('/\b([01]?\d|2[0-3])[:hH]([0-5]\d)\b/u', $m[1], $t) && $t[0]) {
            return array_values(array_unique(array_map(static fn ($h, $mi) => sprintf('%02d:%02d', (int) $h, (int) $mi), $t[1], $t[2])));
        }
        return self::SLOTS;
    }

    /**
     * Tách các kịch bản (dòng "=== KỊCH BẢN n | tên | kênh | ngày giờ ===") thành bản ghi "Nội dung & lịch đăng" (giai đoạn Chờ duyệt).
     * @return int số kịch bản đã thêm
     */
    public static function saveScripts(string $text, int $runId, int $productId = 0): int
    {
        $parts = preg_split('/^\s*={2,}\s*K[ỊI]CH\s*B[ẢA]N\b/imu', $text);
        if (!$parts || count($parts) < 2) {
            return 0;
        }
        array_shift($parts);
        $brand = null;
        if ($productId > 0 && ($p = Records::find('products', $productId))) {
            $brand = $p['brand'] ?? null;
        }
        $have = array_flip(array_map('mb_strtolower', self::recentTitles(100)));
        $n = 0;
        foreach (array_slice($parts, 0, 10) as $block) {
            $lines = preg_split('/\R/u', trim($block), 2);
            $head = array_map('trim', explode('|', trim((string) $lines[0], " =\t")));
            $title = mb_substr(trim((string) ($head[1] ?? ''), " \"'"), 0, 200);
            if ($title === '' || isset($have[mb_strtolower($title)])) {
                continue;
            }
            $ch = mb_strtolower((string) ($head[2] ?? ''));
            $channel = match (true) {
                str_contains($ch, 'facebook') || str_contains($ch, 'reels') => 'Facebook',
                str_contains($ch, 'youtube') || str_contains($ch, 'shorts') => 'YouTube',
                str_contains($ch, 'instagram') => 'Instagram',
                default => 'TikTok',
            };
            $at = null;
            if (preg_match('#(\d{1,2})/(\d{1,2})(?:/(\d{4}))?\D+(\d{1,2})[:hH](\d{2})#u', (string) ($head[3] ?? ''), $m)) {
                $at = sprintf('%04d-%02d-%02d %02d:%02d', (int) ($m[3] ?: date('Y')), (int) $m[2], (int) $m[1], (int) $m[4], (int) $m[5]);
                if (!strtotime($at)) {
                    $at = null;
                }
            }
            $isKoc = str_contains($ch, 'koc') || str_contains($ch, 'creator') || str_contains($ch, 'affiliate');
            $body = trim((string) ($lines[1] ?? ''));
            if (!$brand && preg_match('/^S[ảa]n ph[ẩa]m:\s*(.+)$/imu', $body, $sm)) {
                foreach (['Q.P', 'ALAN Farm', 'KINGALAN Home', 'Vua Mực'] as $b) {
                    if (stripos($sm[1], $b) !== false) {
                        $brand = $b === 'Q.P' ? 'Q.P Cosmétique' : $b;
                    }
                }
            }
            [$id, $err] = Records::save('contents', [
                'title' => $title, 'brand' => $brand ?? '', 'format' => 'Video ngắn', 'channel' => $channel, 'owner' => '',
                'stage' => 'Chờ duyệt', 'publish_at' => $at ?? '',
                'script' => ($isKoc ? "[Kịch bản giao creator affiliate / KOC]\n" : '') . mb_substr($body, 0, 15000) . "\n\n— AI AGENT KA · Đội Media (lượt #$runId). Duyệt xong chuyển giai đoạn \"Quay / thiết kế\" và giao người phụ trách.",
            ]);
            if (!$err && $id) {
                $n++;
                $have[mb_strtolower($title)] = true;
            }
        }
        return $n;
    }

    // ------------------------------------------------------------------ 4) Xây kênh & affiliate

    public static function channelPrompt(array $in, string $up): string
    {
        $links = trim((string) ($in['kenh'] ?? '')) ?: trim((string) Settings::get('media_kenh_ds'));
        $plan = [];
        try {
            $plan = Records::query("SELECT title, channel, stage, publish_at FROM ka_contents WHERE stage <> 'Đã đăng' AND (publish_at IS NULL OR publish_at >= CURDATE()) ORDER BY publish_at IS NULL, publish_at LIMIT 30");
        } catch (Throwable) {
        }
        return "Bạn là TRƯỞNG NHÓM SOCIAL MEDIA của Đội Media King Alan (AI AGENT KA). Nhiệm vụ: kế hoạch TĂNG KÊNH và TĂNG AFFILIATE cho tuần " . date('d/m', strtotime('monday this week')) . ' – ' . date('d/m/Y', strtotime('sunday this week')) . ".\n"
            . ($links !== '' ? "Kênh của công ty (xem bằng web_fetch / web_search: số follow, video gần đây, video nào nhiều view):\n$links\n" : "Chưa có link kênh: dùng web_search tìm kênh TikTok / Fanpage / YouTube chính thức của Q.P Cosmétique, ALAN Farm, King Alan (ghi rõ nếu không chắc là kênh chính thức).\n")
            . "Video / kịch bản đang trong lịch (Nội dung & lịch đăng): " . self::json($plan) . "\n"
            . "Hiệu quả nội dung thật (tỉ trọng, không có doanh số): " . self::json(self::videoData()) . "\n"
            . 'Ghi chú thêm: ' . (trim((string) ($in['ghi_chu'] ?? '')) ?: '(không có)') . "\n"
            . "\nTRẢ VỀ (văn bản thường, không markdown):\n"
            . "1) ĐỊNH VỊ KÊNH: mỗi kênh (TikTok shop, Fanpage / Reels, YouTube Shorts) nói về gì, cho ai, giọng điệu, 3–4 trụ cột nội dung (lấy từ vấn đề khách quan tâm)\n"
            . "2) Một dòng đúng mẫu \"KHUNG GIỜ: HH:MM, HH:MM, HH:MM\" (giờ đăng tốt nhất cho khách của mình; hệ thống dùng dòng này để lên lịch kịch bản)\n"
            . "3) LỊCH ĐĂNG 7 NGÀY: mỗi ngày · giờ · kênh · video (dùng kịch bản đã có trong lịch, thiếu thì đề xuất ý tưởng) · mục tiêu (view / follow / ra đơn)\n"
            . "4) CÁCH TĂNG KÊNH tuần này: series, trả lời bình luận bằng video, ghim, cắt clip live, bắt trend, tương tác 30 phút đầu, tối ưu tiêu đề / hashtag\n"
            . "5) AFFILIATE: brief gửi creator tuần này (3 hook + kiểu video đang ra đơn + điều bắt buộc nói / không được nói), tiêu chí chọn creator gửi mẫu, mẫu tin nhắn mời ngắn\n"
            . "6) KPI TUẦN cho đội media: số video đăng, view, follow mới, số video affiliate mới (không đặt KPI doanh thu ở đây)\n"
            . "7) ĐỀ XUẤT CÔNG CỤ / NGƯỜI cần thêm (nếu có).\n"
            . 'Không bịa số liệu kênh; không xem được thì ghi rõ.' . $up;
    }
}

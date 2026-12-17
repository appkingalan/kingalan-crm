<?php
declare(strict_types=1);

/**
 * Dự án ra mắt sản phẩm trên sàn TMĐT.
 * - economics(): bài toán giá (giá vốn, phí sàn ước tính, VAT, lãi trước quảng cáo, ROAS hoà vốn) cho trang dự án.
 * - gallery(): bộ ảnh sản phẩm có sẵn trong public/assets/img/sp/{mã SKU viết thường}.
 * - seed(): tạo một lần các dự án ra mắt CEO đã giao (sản phẩm, dự án, tài liệu kế hoạch / kịch bản, công việc theo giai đoạn, KOL live).
 *   Mỗi kế hoạch có cờ riêng trong ka_settings (launch_{sku}), không tạo trùng, không ghi đè dữ liệu đã có.
 */
final class Launches
{
    /** Phí sàn TikTok Shop thực tế 30 ngày (% giá khách trả, ghi nhận 16/12/2026): hoa hồng 15,3 + giao dịch 4,4 + Voucher Xtra 4,1 + hạ tầng 3,0 + affiliate TB 3,8 + bảo đảm ship 0,7 + vận chuyển 1,4. */
    public const FEE_PCT = 32.7;
    /** Hoàn / trả hàng trung bình (% giá khách trả). */
    public const RETURN_PCT = 3.8;
    /** Phần affiliate trung bình đã nằm trong FEE_PCT (dùng khi tính đơn qua KOC với hoa hồng riêng). */
    public const AFF_AVG_PCT = 3.8;
    /** Các kế hoạch ra mắt có trong plans(). */
    public const SKUS = ['QPBSM120', 'QPBXT100'];

    public static function vatPct(): float
    {
        $v = Settings::get('tiktok_vat_pct');
        return is_numeric($v) ? (float) $v : 8.0;
    }

    /**
     * Một dòng bài toán giá. $qty = số hộp trong gói bán.
     * @return array{label:string, price:float, cost:float, fee:float, vat:float, profit:float, roas:?float, margin:float, aff15:float}
     */
    public static function line(string $label, float $price, float $unitCost, int $qty = 1): array
    {
        $cost = $unitCost * $qty;
        $fee = $price * (self::FEE_PCT + self::RETURN_PCT) / 100;
        $vat = $price * self::vatPct() / 100;
        $profit = $price - $cost - $fee - $vat;
        // Đơn qua KOC hoa hồng 15%: thay phần affiliate trung bình bằng 15%, không tốn quảng cáo
        $aff15 = $profit - $price * (15 - self::AFF_AVG_PCT) / 100;
        return ['label' => $label, 'price' => $price, 'cost' => $cost, 'fee' => $fee, 'vat' => $vat, 'profit' => $profit,
            'roas' => $profit > 0 ? $price / $profit : null, 'margin' => $price > 0 ? 100 * $profit / $price : 0, 'aff15' => $aff15];
    }

    /** Bài toán giá của dự án (cần dự án có sản phẩm và giá vốn). */
    public static function economics(array $project, ?array $product): array
    {
        if (!$product || (float) ($product['cost'] ?? 0) <= 0) {
            return [];
        }
        $cost = (float) $product['cost'];
        $out = [];
        if ((float) ($product['price'] ?? 0) > 0) {
            $out[] = self::line('1 ' . mb_strtolower((string) ($product['unit'] ?: 'hộp')), (float) $product['price'], $cost);
        }
        if ((float) ($project['combo_price'] ?? 0) > 0) {
            $q = max(1, (int) ($project['combo_qty'] ?? 2));
            $out[] = self::line('Combo ' . $q . ' ' . mb_strtolower((string) ($product['unit'] ?: 'hộp')), (float) $project['combo_price'], $cost, $q);
        }
        return $out;
    }

    /** Ảnh sản phẩm có sẵn trên web (public/assets/img/sp/{sku}/), sắp theo số đầu tên tệp. */
    public static function gallery(?string $sku): array
    {
        $sku = strtolower(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $sku));
        if ($sku === '' || !is_dir($dir = BASE_PATH . '/public/assets/img/sp/' . $sku)) {
            return [];
        }
        $files = glob($dir . '/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
        natsort($files);
        return array_values(array_map(static fn ($f) => [
            'url' => asset('img/sp/' . $sku . '/' . basename($f)),
            'name' => ucfirst(str_replace('-', ' ', preg_replace('/^\d+-/', '', pathinfo($f, PATHINFO_FILENAME)))),
        ], $files));
    }

    // ------------------------------------------------------------------ Tạo dự án ra mắt (một lần)

    public static function seed(PDO $pdo): void
    {
        try {
            // Chờ có quản trị viên + tài khoản nhân sự để giao việc đúng người
            if (!$pdo->query("SELECT v FROM ka_settings WHERE k = 'staff_accounts'")->fetchColumn()) {
                return;
            }
            $done = array_column($pdo->query("SELECT k FROM ka_settings WHERE k LIKE 'launch\\_%'")->fetchAll(), 'k');
            if (!array_diff(array_map(static fn ($s) => 'launch_' . strtolower($s), self::SKUS), $done)) {
                return;
            }
            foreach (self::plans($pdo) as $sku => $plan) {
                if (!in_array('launch_' . strtolower($sku), $done, true)) {
                    self::create($pdo, $sku, $plan);
                }
            }
        } catch (Throwable $ex) {
            error_log('Launches::seed ' . $ex->getMessage());
        }
    }

    private static function create(PDO $pdo, string $sku, array $plan): void
    {
        $users = array_column($pdo->query("SELECT code, username FROM ka_employees WHERE code IS NOT NULL AND username IS NOT NULL AND username <> ''")->fetchAll(), 'username', 'code');
        $ceo = $users['KA000'] ?? null;
        $by = 'he-thong';
        $pdo->beginTransaction();
        try {
            // 1. Sản phẩm / SKU (có rồi thì chỉ điền ô trống)
            $p = $plan['product'];
            $st = $pdo->prepare('SELECT * FROM ka_products WHERE sku = ? OR (barcode IS NOT NULL AND barcode <> \'\' AND barcode = ?) LIMIT 1');
            $st->execute([$sku, $p['barcode'] ?? '']);
            $prod = $st->fetch();
            if (!$prod) {
                $img = self::copyImage($sku);
                $pdo->prepare('INSERT INTO ka_products (sku, name, image, brand, category, unit, price, cost, min_stock, barcode, status, launch_date, description, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$sku, $p['name'], $img, 'Q.P Cosmétique', 'Bông tẩy trang', 'Hộp', $p['price'] ?: null, $p['cost'], 50, $p['barcode'] ?? null,
                        'Chuẩn bị ra mắt', $p['launch'], $p['description'], $by]);
                $productId = (int) $pdo->lastInsertId();
            } else {
                $productId = (int) $prod['id'];
                $fill = [];
                foreach (['cost' => $p['cost'], 'price' => $p['price'] ?: null, 'launch_date' => $p['launch'], 'description' => $p['description']] as $c => $v) {
                    if ($v !== null && ($prod[$c] === null || $prod[$c] === '' || (float) $prod[$c] === 0.0 && in_array($c, ['cost', 'price'], true))) {
                        $fill[$c] = $v;
                    }
                }
                if ($fill) {
                    $pdo->prepare('UPDATE ka_products SET ' . implode(', ', array_map(static fn ($c) => "`$c` = ?", array_keys($fill))) . ' WHERE id = ?')
                        ->execute([...array_values($fill), $productId]);
                }
            }

            // 2. Dự án
            $pr = $plan['project'];
            $st = $pdo->prepare('SELECT id FROM ka_projects WHERE name = ? LIMIT 1');
            $st->execute([$pr['name']]);
            $projectId = (int) $st->fetchColumn();
            if (!$projectId) {
                $dept = $pdo->prepare('SELECT id FROM ka_departments WHERE name = ? LIMIT 1');
                $dept->execute(['Ecommerce']);
                $pdo->prepare('INSERT INTO ka_projects (name, brand, department_id, owner, start_date, deadline, progress, status, product_id, combo_price, combo_qty, partners, description, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$pr['name'], 'Q.P Cosmétique', $dept->fetchColumn() ?: null, $users[$pr['owner']] ?? $ceo, $pr['start'], $pr['deadline'], 'Đúng tiến độ',
                        $productId, $pr['combo_price'], $pr['combo_qty'], $pr['partners'] ?: null, $pr['description'], $ceo ?? $by]);
                $projectId = (int) $pdo->lastInsertId();

                // 3. Tài liệu (kế hoạch, kịch bản) gắn vào dự án
                $ins = $pdo->prepare("INSERT INTO ka_docs (title, category, project_id, content, access, review, source, code, created_by) VALUES (?, ?, ?, ?, 'Nội bộ', 'Đã duyệt', ?, ?, ?)");
                foreach ($plan['docs'] as $i => [$title, $cat, $content]) {
                    $ins->execute([$title, $cat, $projectId, $content, 'Kế hoạch ra mắt do KA lập 17/12/2026 theo yêu cầu CEO', 'launch-' . strtolower($sku) . '-' . ($i + 1), $ceo ?? $by]);
                }

                // 4. Công việc theo giai đoạn
                $ins = $pdo->prepare("INSERT INTO ka_tasks (title, assignee, department_id, project_id, phase, deadline, priority, status, progress, description, created_by)
                    VALUES (?, ?, (SELECT d.id FROM ka_employees x JOIN ka_departments d ON d.id = x.department_id WHERE x.code = ? LIMIT 1), ?, ?, ?, ?, 'Cần làm', 0, ?, ?)");
                $count = [];
                foreach ($plan['tasks'] as [$phase, $code, $title, $due, $prio, $desc]) {
                    $who = $users[$code] ?? null;
                    $ins->execute([$title, $who, $code, $projectId, $phase, $due . ' 17:00:00', $prio, $desc, $ceo ?? $by]);
                    if ($who) {
                        $count[$who] = ($count[$who] ?? 0) + 1;
                    }
                }

                // 5. KOL / KOC live đã hợp tác + lịch booking (ngày lên sóng để trống tới khi chốt)
                foreach ($plan['kols'] as [$name, $note]) {
                    $k = $pdo->prepare('SELECT id FROM ka_kols WHERE LOWER(name) = LOWER(?) LIMIT 1');
                    $k->execute([$name]);
                    $kid = (int) $k->fetchColumn();
                    if (!$kid) {
                        $pdo->prepare("INSERT INTO ka_kols (name, platform, niche, status, note, created_by) VALUES (?, 'TikTok', 'Làm đẹp', 'Đang hợp tác', ?, ?)")
                            ->execute([$name, 'CEO đã kết nối hợp tác live (17/12/2026). Bổ sung link kênh, liên hệ, hoa hồng.', $by]);
                        $kid = (int) $pdo->lastInsertId();
                    }
                    $pdo->prepare("INSERT INTO ka_kol_bookings (kol_id, title, air_at, product_id, status, note, created_by) VALUES (?, ?, NULL, ?, 'Lên kế hoạch', ?, ?)")
                        ->execute([$kid, $plan['live_title'] . ' · ' . $name, $productId, $note, $by]);
                }
                $link = url('du-an', ['id' => $projectId]);
                foreach ($count as $u => $n) {
                    if ($u !== $ceo) {
                        $pdo->prepare('INSERT INTO ka_notifications (username, icon, body, link) VALUES (?, ?, ?, ?)')
                            ->execute([$u, 'assign', 'CEO giao ' . $n . ' việc trong dự án "' . $pr['name'] . '". Mở dự án để xem kế hoạch và hạn từng việc.', $link]);
                    }
                }
                $pdo->prepare("INSERT INTO ka_activity (username, action, entity, record_id, summary) VALUES ('he-thong', 'tao', 'projects', ?, ?)")
                    ->execute([$projectId, 'Tạo dự án "' . $pr['name'] . '" kèm ' . count($plan['tasks']) . ' việc, ' . count($plan['docs']) . ' tài liệu (theo yêu cầu CEO 17/12/2026)']);
            }
            $pdo->prepare("REPLACE INTO ka_settings (k, v, updated_by) VALUES (?, ?, 'he-thong')")->execute(['launch_' . strtolower($sku), date('Y-m-d H:i:s') . ' · dự án #' . $projectId]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
    }

    /** Ảnh chính của sản phẩm: chép ảnh đầu tiên trong bộ ảnh vào storage/uploads (ô Ảnh sản phẩm dùng tệp trong đó). */
    private static function copyImage(string $sku): ?string
    {
        $g = glob(BASE_PATH . '/public/assets/img/sp/' . strtolower($sku) . '/1-*.jpg') ?: [];
        if (!$g) {
            return null;
        }
        $dir = Records::uploadDir() . '/products/' . date('Y-m');
        if (!Records::ensureDir($dir)) {
            return null;
        }
        $rel = 'products/' . date('Y-m') . '/' . bin2hex(random_bytes(5)) . '_' . strtolower($sku) . '.jpg';
        return @copy($g[0], Records::uploadDir() . '/' . $rel) ? $rel : null;
    }

    /** Giá bán lẻ hộp bông Q.P đang bán (CEO: "giá bán lẻ bằng với hộp Q.P"): hộp bông hạt massage 220 miếng. */
    private static function qpBoxPrice(PDO $pdo): array
    {
        $r = $pdo->query("SELECT sku, name, price FROM ka_products WHERE price > 0 AND name LIKE '%220%' AND name LIKE '%bông%' AND name NOT LIKE '%combo%'
            ORDER BY status = 'Đang bán' DESC, price ASC LIMIT 1")->fetch();
        if ($r) {
            return [(float) $r['price'], $r['sku'] . ' · ' . $r['name']];
        }
        try {
            $r = $pdo->query("SELECT seller_sku, title, variant, price FROM tiktok_products WHERE price > 0 AND title LIKE '%bông%'
                AND (title LIKE '%220%' OR variant LIKE '%220%') AND variant NOT LIKE '%combo%' AND title NOT LIKE '%combo%' ORDER BY price ASC LIMIT 1")->fetch();
            if ($r) {
                return [(float) $r['price'], 'TikTok ' . $r['seller_sku'] . ' · ' . $r['title'] . ($r['variant'] ? ' (' . $r['variant'] . ')' : '')];
            }
        } catch (Throwable) {
        }
        return [0.0, ''];
    }

    private static function money(float $v): string
    {
        return number_format(round($v / 100) * 100, 0, ',', '.') . 'đ';
    }

    /** Đoạn "bài toán giá" trong tài liệu kế hoạch. */
    private static function priceBlock(float $cost, float $price, float $combo, int $qty): string
    {
        $rows = [];
        if ($price > 0) {
            $rows[] = self::line('1 hộp', $price, $cost);
        }
        $rows[] = self::line('Combo ' . $qty . ' hộp', $combo, $cost, $qty);
        $t = "Ước tính theo phí TikTok Shop thực tế 30 ngày (phí sàn " . str_replace('.', ',', (string) self::FEE_PCT) . "% + hoàn trả " . str_replace('.', ',', (string) self::RETURN_PCT) . "%) và VAT " . (int) self::vatPct() . "% giá khách trả:\n";
        foreach ($rows as $r) {
            $t .= '- ' . $r['label'] . ' ' . self::money($r['price']) . ': giá vốn ' . self::money($r['cost']) . ', phí sàn + hoàn ~' . self::money($r['fee']) . ', VAT ~' . self::money($r['vat'])
                . ' => lãi trước quảng cáo ~' . self::money($r['profit']) . '/đơn (' . number_format($r['margin'], 0) . '%), ROAS hoà vốn ~' . number_format((float) $r['roas'], 1, ',', '.')
                . '. Đơn qua KOC hoa hồng 15% (không chạy QC) còn ~' . self::money($r['aff15']) . "/đơn.\n";
        }
        return $t;
    }

    /** Hai dự án CEO giao ngày 17/12/2026. */
    private static function plans(PDO $pdo): array
    {
        [$boxPrice, $boxSrc] = self::qpBoxPrice($pdo);
        $priceNote = $boxPrice > 0 ? 'Giá lẻ 1 hộp = giá hộp bông Q.P đang bán (' . self::money($boxPrice) . ', lấy theo ' . $boxSrc . '). CEO chỉnh lại nếu khác.'
            : 'Giá lẻ 1 hộp = giá hộp bông Q.P đang bán: CRM chưa tìm thấy giá hộp 220 miếng, CEO nhập ở Sản phẩm/SKU.';

        $smPrice = self::priceBlock(17000, $boxPrice, 99000, 2);
        $xtPrice = self::priceBlock(14000, 45000, 89000, 2);

        $sm = <<<TXT
        KẾ HOẠCH RA MẮT & BÁN TMĐT · BÔNG TẨY TRANG SỢI MỊN Q.P (120 MIẾNG)

        1. SẢN PHẨM
        - Bông Tẩy Trang Sợi Mịn Q.P Cosmétique (Ultra Soft Cotton Pads), 120 miếng/hộp, miếng 65 x 65 mm, vân sóng, dập viền 4 góc.
        - 100% sợi thực vật, ít lõi xơ, thấm đều không bủn, kéo không tách lớp.
        - Hợp: da nhạy cảm, da mỏng, da đang treatment. Dùng tẩy trang, thấm toner, đắp lotion mask.
        - Hồ sơ: TCCS 03:2026/KINGALAN, mã vạch 8938532916723, NSX 15/10/2026, HSD 15/10/2031. KING ALAN GROUP chịu trách nhiệm.

        2. ĐỊNH VỊ
        - Thông điệp: "Mịn như lụa, lau không rát, dịu cả da nhạy cảm."
        - Khác bông hạt massage (bán chạy hiện tại): hạt massage = làm sạch sâu, makeup đậm; sợi mịn = lau nhẹ hằng ngày, da nhạy cảm. Bán song song, không thay thế; khách mua hạt massage là tệp đầu tiên để giới thiệu.
        - Khách mục tiêu: nữ 18–35, da nhạy cảm / mụn / đang dùng treatment, mua mỹ phẩm trên TikTok Shop, Shopee.

        3. GIÁ & BÀI TOÁN LÃI
        - Giá sản xuất 17.000đ/hộp. {$priceNote}
        - Combo 2 hộp: 99.000đ (sản phẩm chủ lực khi chạy quảng cáo và live).
        {$smPrice}
        - Quy tắc: chỉ tăng ngân sách quảng cáo khi ROAS thực tế cao hơn ROAS hoà vốn của combo; voucher live không giảm quá 10.000đ/combo.

        4. LỘ TRÌNH (công việc chi tiết nằm trong dự án, mỗi việc có người phụ trách và hạn)
        - GĐ 1 · Chuẩn bị (17–24/12): chốt giá, nhập kho, đăng TikTok Shop + Shopee (1 hộp / combo 2 hộp), bộ ảnh sàn, FAQ CSKH, affiliate, gửi mẫu 3 KOL.
        - GĐ 2 · Khởi động (25–31/12): 10 video ngắn, 30 KOC nhận mẫu, 50 đánh giá thật có ảnh, GMV Max chạy thử.
        - GĐ 3 · Ra mắt 1.1 (01–10/01/2027): live ra mắt kênh Q.P tối 01/01, 3 phiên live KOL Ngọc Matcha, Huangan, Vic.
        - GĐ 4 · Tăng tốc Tết (11/01–01/02): combo Tết với nước tẩy trang 3in1, flash sale 15.1 và 25.1, lặp lại live KOL hiệu quả.
        - GĐ 5 · Tổng kết (02–15/02): báo cáo 30 ngày, quyết định mở rộng.

        5. LIVE CÙNG KOL (Ngọc Matcha, Huangan, Vic)
        - Mỗi KOL: gửi mẫu + brief trước 22/12, chốt ngày live, giá độc quyền trong phiên (combo 2 hộp 99.000đ + quà nhỏ), hoa hồng affiliate riêng (target collab), mã theo dõi.
        - Đề xuất lịch: Ngọc Matcha 03–05/01, Huangan 06–07/01, Vic 08–10/01 (rải đều để đo riêng từng phiên). Lịch thật ghi vào KOL/KOC > Lịch livestream.
        - Sau mỗi phiên: ghi số đơn, doanh thu, chi phí vào booking để CRM tính hoa hồng và chọn người lặp lại ở GĐ 4.

        6. KÊNH
        - TikTok Shop: kênh chính (live + video + GMV Max + affiliate).
        - Shopee: đăng cùng giá, tham gia flash sale shop, Shopee Ads từ khoá "bông tẩy trang da nhạy cảm".

        7. MỤC TIÊU ĐỀ XUẤT 30 NGÀY ĐẦU (CEO chỉnh)
        - 1.500 hộp bán ra, 60% đơn là combo 2 hộp.
        - 100+ đánh giá, điểm từ 4,8; tỉ lệ hoàn dưới 3%.
        - ROAS GMV Max cao hơn ROAS hoà vốn combo; 20+ video affiliate ra đơn.
        TXT;

        $smLive = <<<TXT
        KỊCH BẢN LIVE RA MẮT · BÔNG SỢI MỊN (dùng cho kênh Q.P và KOL Ngọc Matcha, Huangan, Vic) · 60–90 phút

        Chuẩn bị: 1 hộp mở sẵn, 1 bông hạt massage để so sánh, nước tẩy trang 3in1, son lì + mascara, cốc nước, khăn đen (thấy rõ xơ bông).

        0–5 phút · Mở màn: "Ai da nhạy cảm, lau bông xong rát mặt thì ở lại 5 phút." Ghim combo 2 hộp 99k, nhắc quà cho 50 đơn đầu.
        5–15 phút · Vấn đề: bông thường xơ, bủn khi ướt, phải chà mạnh nên rát. Hỏi khán giả: "Da mọi người có hay đỏ sau tẩy trang không?"
        15–30 phút · Chứng minh (quay cận):
        - Kéo căng miếng bông ướt: không tách lớp, viền 4 góc giữ form.
        - Lau trên khăn đen: không để lại xơ.
        - Thấm nước tẩy trang, áp 5–10 giây, lau son lì + mascara: sạch, không chà.
        - Đặt cạnh bông hạt massage: hạt massage cho makeup đậm, sợi mịn cho lau hằng ngày và da nhạy cảm.
        30–40 phút · Chốt đơn 1: đếm ngược 5 phút giá combo 99k, đọc tên người vừa đặt, nhắc 120 miếng dùng được khoảng 2 tháng.
        40–55 phút · Dùng thêm: thấm toner lau da, đắp lotion mask 3 phút. Trả lời câu hỏi (kích thước 65 mm, 120 miếng, HSD 2031, da mụn dùng được).
        55–70 phút · Chốt đơn 2: combo bông sợi mịn + nước tẩy trang 3in1 (nếu đã mở combo), flash voucher 10 phút.
        70–90 phút · Kết: tóm 3 điểm "mịn như lụa, ít xơ, thấm không bủn", hẹn phiên sau, cảm ơn người mua.

        Câu chốt mẫu:
        - "120 miếng, mỗi tối một miếng là hơn 2 tháng, combo 2 hộp chưa tới 50k một hộp."
        - "Da đang treatment, da mỏng, chọn sợi mịn. Makeup đậm, chọn hạt massage."
        Lưu ý: không nói chữa mụn, không nói "kháng khuẩn" hay "100% cotton" (bao bì ghi 100% sợi thực vật).
        TXT;

        $xt = <<<TXT
        CHIẾN LƯỢC RA MẮT · BÔNG TẨY TRANG XƠ TRE Q.P (PREMIUM BAMBOO COTTON)

        1. SẢN PHẨM
        - 100 miếng/gói, hộp có quai xách, cửa sổ nhìn thấy bông.
        - 100% xơ tre tự nhiên, bề mặt vân đan nổi, viền ép chắc 2 cạnh.
        - Lau không xơ, kéo không rách, thấm đều dung dịch, tách được nhiều lớp để đắp lotion mask.
        - Hợp mọi loại da, kể cả da nhạy cảm.

        2. ĐỊNH VỊ: "1 miếng bông, 2 việc: tẩy trang sạch và đắp mask tiện"
        - Lợi thế riêng so với 2 dòng bông còn lại của Q.P: tách lớp đắp lotion mask, chất liệu tre thiên nhiên, độ dai (kéo mạnh không rách).
        - Bậc giá: Xơ Tre là dòng giá dễ mua (45k/hộp), Sợi Mịn cho da nhạy cảm, hạt massage cho makeup đậm. Mỗi dòng một câu chuyện, không cạnh tranh nhau trong cùng phiên live.
        - Khách mục tiêu: nữ 18–30 thích skincare kiểu Hàn/Nhật (lotion mask, 7-skin), thích sản phẩm thiên nhiên, mua theo video review.

        3. GIÁ & BÀI TOÁN LÃI
        - Giá sản xuất 14.000đ. Giá lẻ 45.000đ/hộp. Combo 2 hộp 89.000đ.
        {$xtPrice}
        - Hệ quả: lãi/đơn mỏng nên kênh chính là AFFILIATE VIDEO (trả theo đơn, không tốn quảng cáo trước) + live. GMV Max chỉ chạy combo 2 hộp, tắt nhóm có ROAS dưới hoà vốn sau 3 ngày.
        - Hoa hồng: open collab 10%, target collab 15% cho KOC đã ra đơn, KOL lớn tối đa 18% và không trả phí cứng (hoặc phí cứng trừ vào hoa hồng).

        4. LỘ TRÌNH (đi sau Sợi Mịn 2 tuần để đội live, media không quá tải)
        - GĐ 1 · Chuẩn bị (17–31/12): chốt giá, nhập kho, đăng 2 sàn, bộ ảnh, FAQ, cài affiliate, kịch bản.
        - GĐ 2 · Khởi động affiliate (02–14/01/2027): gửi mẫu 50 KOC, 8 kịch bản video có sẵn, mục tiêu 30 video trước 15/01; 10 video kênh Q.P.
        - GĐ 3 · Ra mắt 15.1 (15–20/01): live ra mắt kênh Q.P, ghép vào live KOL (Ngọc Matcha, Huangan, Vic) như sản phẩm thứ hai, flash sale 15.1.
        - GĐ 4 · Mùa Tết (21/01–01/02): "Set skincare Tết" (Xơ Tre + Sợi Mịn hoặc + nước tẩy trang 3in1), flash sale 25.1, đẩy video KOC thắng.
        - GĐ 5 · Tổng kết (02–28/02): báo cáo, giữ KOC hiệu quả làm đối tác dài hạn.

        5. MỤC TIÊU ĐỀ XUẤT 30 NGÀY (CEO chỉnh)
        - 2.000 hộp, 50% doanh số từ affiliate.
        - 50 video affiliate ra đơn, 10 video trên 100.000 view.
        - Đánh giá từ 4,8; tỉ lệ hoàn dưới 3%.

        6. RỦI RO & CÁCH XỬ LÝ
        - Lãi mỏng: ưu tiên combo, không giảm giá sâu; voucher tối đa 5.000đ/combo.
        - Nói quá công dụng: không dùng "kháng khuẩn", "chữa mụn", "100% hữu cơ"; chỉ nói đúng bao bì (100% xơ tre tự nhiên).
        - Hết hàng mùa Tết: kế toán kho chốt tồn đủ bán đến 01/02 trước 15/01.
        TXT;

        $xtLive = <<<TXT
        KỊCH BẢN LIVE CHÍNH · BÔNG XƠ TRE Q.P

        Đạo cụ chung: 2–3 gói xơ tre, dầu tẩy trang + nước tẩy trang, son lì, mascara chống nước, phấn mắt nhũ, toner/nước hoa hồng, bát nước, 1 miếng bông thường để so sánh.

        KỊCH BẢN 1 · LIVE RA MẮT "1 MIẾNG 2 VIỆC" (60 phút, kênh Q.P 15/01)
        0–5' Mở: "Hôm nay Q.P ra bông làm từ tre, 1 miếng vừa tẩy trang vừa đắp mask." Ghim combo 2 hộp 89k.
        5–15' Câu chuyện chất liệu: vì sao là xơ tre (tự nhiên, mềm, thấm tốt). Cầm hộp có quai xách, mở cửa sổ cho xem bông.
        15–25' Thử độ dai: nhúng nước, kéo mạnh 2 đầu, không rách; lau tay lên áo đen không xơ. So với bông thường (bủn, xơ).
        25–35' Tẩy trang 2 cách: (1) dầu tẩy trang massage rồi lau, (2) nước tẩy trang thấm bông lau son lì + mascara. Quay cận vân đan cuốn sạch.
        35–40' Chốt đơn 1: đếm ngược, giá ra mắt, quà cho 30 đơn đầu.
        40–50' Màn "ăn tiền": tách 1 miếng thành 3–4 lớp mỏng, thấm toner, đắp 2 má 3 phút như lotion mask.
        50–60' Chốt đơn 2 + hỏi đáp: 100 miếng/gói, da nhạy cảm dùng được, cách bảo quản. Hẹn phiên sau.

        KỊCH BẢN 2 · LIVE "SKINCARE TỐI 10 PHÚT" (45 phút, dùng lặp lại hằng tuần, có thể ghép Sợi Mịn)
        - Dẫn routine tối: tẩy trang (xơ tre) → toner lau (xơ tre) → lotion mask 3 phút (xơ tre tách lớp) → dưỡng.
        - Mỗi bước 1 điểm bán: sạch không chà, không xơ, tách lớp tiết kiệm.
        - Chốt combo mỗi 10–12 phút, mỗi lần một lý do mới (quà, voucher giờ vàng, combo với nước tẩy trang).

        KỊCH BẢN 3 · LIVE FLASH SALE 15.1 / 25.1 (30–40 phút, nhịp nhanh)
        - Mở bằng giá: "Combo 2 hộp 89k, 15 phút đầu tặng thêm quà."
        - 3 màn chứng minh nhanh (kéo không rách, lau mascara, tách lớp), mỗi màn 2 phút, xen chốt đơn.
        - Đếm ngược tồn kho thật trên màn hình, đọc tên người mua, tạo khan hiếm bằng số thật (không bịa số).

        KỊCH BẢN 4 · LIVE KOL (Ngọc Matcha, Huangan, Vic) · Xơ Tre là sản phẩm thứ hai trong phiên Sợi Mịn
        - Sau khi chốt Sợi Mịn, KOL chuyển: "Ai thích đắp lotion mask thì có bé này."
        - KOL tự tách lớp, đắp lên mặt mình, nói cảm nhận thật. Giá riêng trong phiên: combo 2 hộp 89k + quà.
        - Gợi ý mua đôi: 1 Sợi Mịn tẩy trang + 1 Xơ Tre đắp mask.

        Quy tắc chung: chỉ nói đúng thông tin bao bì, không hứa trị mụn, không nói "hữu cơ", "kháng khuẩn". Ghi số đơn, doanh thu từng phiên vào KOL/KOC > Lịch livestream.
        TXT;

        $xtAff = <<<TXT
        KỊCH BẢN VIDEO AFFILIATE · BÔNG XƠ TRE Q.P (gửi kèm mẫu cho KOC, 15–35 giây, gắn giỏ hàng)

        Cách dùng: KOC chọn 1–2 kịch bản, quay bằng điện thoại, ánh sáng tự nhiên, giọng nói thật. 3 giây đầu phải có hành động hoặc câu hỏi. Kết bằng lời mời bấm giỏ hàng, nhắc combo 2 hộp 89k.

        1. "KÉO KHÔNG RÁCH" (thử thách)
        Hook: nhúng nước, kéo mạnh 2 đầu miếng bông: "Bông tẩy trang mà kéo thế này không rách?"
        Thân: so với bông thường bị rách, xơ. Lau lên áo đen: không dính xơ.
        Chốt: "Bông xơ tre Q.P, 100 miếng, combo 2 hộp 89k ở giỏ hàng."

        2. "1 MIẾNG THÀNH 4 MIẾNG" (tiết kiệm)
        Hook: tách miếng bông thành từng lớp trước camera.
        Thân: thấm toner, đắp lên má như lotion mask, 3 phút sau da mát.
        Chốt: "Vừa tẩy trang vừa đắp mask, 1 gói dùng cả tháng."

        3. "TẨY MASCARA CHỐNG NƯỚC" (chứng minh)
        Hook: cận mắt đang đánh mascara đậm: "Thử tẩy cái này bằng bông tre."
        Thân: thấm nước tẩy trang, áp 10 giây, lau 1 lần: vân đan cuốn sạch, không chà.
        Chốt: hiện miếng bông dính màu, không xơ trên mi.

        4. "ROUTINE TỐI LƯỜI" (đời thường)
        Hook: "Lười skincare thì làm 3 bước này với 1 miếng bông."
        Thân: tẩy trang → lau toner → đắp lotion mask, cắt nhanh từng bước.
        Chốt: "Bông xơ tre Q.P, giỏ hàng bên dưới."

        5. "UNBOX HỘP QUAI XÁCH" (ASMR)
        Hook: tiếng mở hộp, nhìn bông qua cửa sổ hộp.
        Thân: cầm hộp xách, rút 1 miếng, sờ bề mặt vân đan, nhúng nước.
        Chốt: chữ trên màn hình "100% xơ tre tự nhiên · 100 miếng · combo 89k".

        6. "DA NHẠY CẢM NÓI GÌ" (review thật)
        Hook: "Da mình hay đỏ khi tẩy trang, dùng thử bông tre 1 tuần."
        Thân: ngày 1, ngày 3, ngày 7: lau không rát, không cần chà.
        Chốt: cảm nhận thật, không hứa trị mụn.

        7. "SO SÁNH 3 LOẠI BÔNG" (giáo dục)
        Hook: "3 loại bông, chọn sai là rát mặt."
        Thân: bông thường (xơ, bủn) · bông hạt massage Q.P (makeup đậm) · bông xơ tre (đắp mask, dai).
        Chốt: "Thích đắp lotion mask thì chọn xơ tre."

        8. "MUA ĐÔI CHO MÙA TẾT" (dịp lễ, dùng từ 20/01)
        Hook: "Tết đi chơi makeup cả ngày, tối về cần cái này."
        Thân: set Xơ Tre + Sợi Mịn hoặc + nước tẩy trang 3in1.
        Chốt: "Combo Tết ở giỏ hàng, đặt trước ngày nghỉ ship."

        Hoa hồng: open collab 10%, KOC ra từ 20 đơn/tuần được mời target collab 15%. Video tốt nhất được Q.P xin quyền chạy quảng cáo (Spark Ads) và trả thêm thưởng.
        Không được nói: chữa mụn, kháng khuẩn, hữu cơ, giảm giá ảo. Không quay so sánh chê thương hiệu khác bằng tên.
        TXT;

        $smTasks = [
            ['1. Chuẩn bị', 'KA000', 'Chốt giá lẻ 1 hộp và combo 2 hộp 99.000đ, duyệt ngân sách ra mắt', '2026-12-18', 'Khẩn cấp', $priceNote . ' Duyệt ngân sách quảng cáo, quà, phí KOL cho tháng đầu.'],
            ['1. Chuẩn bị', 'KA014', 'Nhập kho lô đầu, ghi giá vốn 17.000đ và mã vạch vào Sản phẩm/SKU', '2026-12-19', 'Cao', 'Mã vạch 8938532916723. Lập phiếu nhập kho để CRM theo dõi tồn và cảnh báo hết hàng.'],
            ['1. Chuẩn bị', 'KA001', 'Bộ ảnh sàn: ảnh bìa 1:1 có giá combo, khung ra mắt, banner live, ảnh so sánh hạt massage', '2026-12-20', 'Cao', 'Dùng bộ ảnh có sẵn trong dự án. Thêm ảnh bìa combo 2 hộp 99k và banner cho 3 phiên live KOL.'],
            ['1. Chuẩn bị', 'KA002', 'Đăng sản phẩm TikTok Shop: tên chuẩn SEO, 9 ảnh, video, 2 phân loại (1 hộp / combo 2 hộp)', '2026-12-21', 'Khẩn cấp', 'Tên gợi ý: Bông Tẩy Trang Sợi Mịn Q.P Cosmétique 120 Miếng Vân Sóng Mềm Mịn Cho Da Nhạy Cảm. Điền Mã SKU TikTok vào Sản phẩm/SKU để CRM đếm đơn.'],
            ['1. Chuẩn bị', 'KA004', 'Đăng sản phẩm Shopee cùng giá, cùng phân loại', '2026-12-22', 'Cao', 'Điền Mã SKU Shopee vào Sản phẩm/SKU.'],
            ['1. Chuẩn bị', 'KA002', 'Cài affiliate: open collab 12%, target collab 15–18% cho 3 KOL và KOC tốt', '2026-12-22', 'Cao', 'Xem bài toán lãi trong dự án: đơn KOC 15% vẫn còn lãi, không chạy QC cho đơn đó.'],
            ['1. Chuẩn bị', 'KA003', 'Gửi mẫu + brief cho Ngọc Matcha, Huangan, Vic; chốt ngày live, hoa hồng, giá trong phiên', '2026-12-22', 'Khẩn cấp', 'Ghi ngày giờ chốt vào KOL/KOC > Lịch livestream (3 booking đã tạo sẵn). Gửi kèm kịch bản live trong tài liệu dự án.'],
            ['1. Chuẩn bị', 'KA006', 'Soạn FAQ + mẫu trả lời CSKH cho sản phẩm mới', '2026-12-23', 'Bình thường', 'Khác gì hạt massage, da nhạy cảm/treatment dùng được không, 65 mm, 120 miếng, HSD 15/10/2031, bảo quản.'],
            ['2. Khởi động', 'KA009', 'Quay 10 video ngắn kênh Q.P (kéo không tách lớp, lau không xơ, so sánh, routine da nhạy cảm, unbox)', '2026-12-28', 'Cao', 'Lên lịch đăng ở Nội dung & lịch đăng, mỗi ngày 1–2 video từ 25/12.'],
            ['2. Khởi động', 'KA010', 'Chuẩn hoá kịch bản live kênh Q.P và bản gửi KOL', '2026-12-26', 'Cao', 'Dựa trên tài liệu "Kịch bản live ra mắt" của dự án.'],
            ['2. Khởi động', 'KA003', 'Gửi mẫu 30 KOC làm đẹp, mục tiêu 15 video affiliate trước 01/01', '2026-12-27', 'Cao', 'Lọc ở KOL/KOC > Tìm KOC (ngành mỹ phẩm, làm đẹp). Theo dõi mẫu thử trong CRM.'],
            ['2. Khởi động', 'KA007', 'Chạy GMV Max thử cho combo 2 hộp, 300–500 nghìn/ngày', '2026-12-26', 'Bình thường', 'Giữ nhóm có ROAS cao hơn ROAS hoà vốn combo (xem bài toán giá). Báo kết quả sau 3 ngày.'],
            ['2. Khởi động', 'KA005', 'Lấy 50 đánh giá thật có ảnh: tặng kèm 1 hộp cho khách cũ mua bông hạt massage', '2026-12-31', 'Cao', 'Nhắn khách sau khi nhận hàng xin đánh giá thật, không mua đánh giá.'],
            ['3. Ra mắt 1.1', 'KA002', 'Live ra mắt kênh Q.P tối 01/01 (20h–23h), flash sale combo, voucher', '2027-01-01', 'Khẩn cấp', 'Theo kịch bản live ra mắt. Ghi phiên vào Studio Live.'],
            ['3. Ra mắt 1.1', 'KA003', 'Phiên live KOL Ngọc Matcha (đề xuất 03–05/01)', '2027-01-05', 'Cao', 'Sau live: nhập số đơn, doanh thu, chi phí vào booking.'],
            ['3. Ra mắt 1.1', 'KA003', 'Phiên live KOL Huangan (đề xuất 06–07/01)', '2027-01-07', 'Cao', 'Sau live: nhập số đơn, doanh thu, chi phí vào booking.'],
            ['3. Ra mắt 1.1', 'KA003', 'Phiên live KOL Vic (đề xuất 08–10/01)', '2027-01-10', 'Cao', 'Sau live: nhập số đơn, doanh thu, chi phí vào booking.'],
            ['3. Ra mắt 1.1', 'KA008', 'Theo dõi ROAS hằng ngày, tăng ngân sách 20%/ngày khi vượt hoà vốn', '2027-01-10', 'Bình thường', 'Báo cáo ngắn mỗi tối trong Báo cáo công việc.'],
            ['3. Ra mắt 1.1', 'KA006', 'Trả lời tin nhắn, đánh giá trong 2 giờ; gom phản hồi về độ mềm, da nhạy cảm', '2027-01-10', 'Bình thường', 'Dùng hộp thư CSKH trong CRM.'],
            ['4. Tăng tốc Tết', 'KA002', 'Mở combo Tết (Sợi Mịn + nước tẩy trang 3in1), đăng ký flash sale 15.1 và 25.1', '2027-01-12', 'Cao', 'Giá combo Tết CEO duyệt trước khi đăng.'],
            ['4. Tăng tốc Tết', 'KA014', 'Chốt tồn kho đủ bán đến 01/02 và ngày dừng giao hàng Tết', '2027-01-15', 'Cao', 'Báo CEO nếu cần sản xuất thêm.'],
            ['4. Tăng tốc Tết', 'KA003', 'Lặp lại live với KOL hiệu quả nhất, mở thêm 10 KOC', '2027-01-20', 'Bình thường', 'Chọn theo doanh thu và hoa hồng thực tế trong booking.'],
            ['5. Tổng kết', 'KA002', 'Báo cáo 30 ngày: doanh số, lãi/đơn, ROAS, đánh giá, KOL hiệu quả, đề xuất bước tiếp', '2027-02-10', 'Cao', 'Gửi qua Báo cáo công việc cho CEO.'],
            ['5. Tổng kết', 'KA000', 'Duyệt báo cáo, quyết định mở rộng (sản xuất thêm, kênh mới)', '2027-02-15', 'Bình thường', ''],
        ];

        $xtTasks = [
            ['1. Chuẩn bị', 'KA000', 'Duyệt giá 45.000đ/hộp, combo 2 hộp 89.000đ và mức hoa hồng affiliate', '2026-12-19', 'Cao', 'Lãi/đơn mỏng: xem bài toán giá trong dự án trước khi duyệt voucher, hoa hồng.'],
            ['1. Chuẩn bị', 'KA014', 'Nhập kho lô đầu, ghi giá vốn 14.000đ vào Sản phẩm/SKU', '2026-12-22', 'Cao', 'Bổ sung mã vạch khi có.'],
            ['1. Chuẩn bị', 'KA001', 'Bộ ảnh sàn Xơ Tre: ảnh bìa combo 89k, ảnh tách lớp đắp mask, ảnh so sánh 3 dòng bông Q.P', '2026-12-26', 'Cao', 'Dùng bộ ảnh có sẵn trong dự án, thêm ảnh so sánh 3 dòng bông.'],
            ['1. Chuẩn bị', 'KA004', 'Đăng TikTok Shop + Shopee: 2 phân loại (1 hộp 45k / combo 2 hộp 89k)', '2026-12-29', 'Cao', 'Tên gợi ý: Bông Tẩy Trang Xơ Tre Q.P Cosmétique 100 Miếng Tách Lớp Đắp Lotion Mask. Điền mã SKU sàn vào Sản phẩm/SKU.'],
            ['1. Chuẩn bị', 'KA002', 'Cài affiliate Xơ Tre: open collab 10%, target collab 15% cho KOC ra đơn', '2026-12-30', 'Cao', 'Không trả phí cứng cho KOC nhỏ.'],
            ['1. Chuẩn bị', 'KA006', 'FAQ CSKH Xơ Tre (tách lớp, da nhạy cảm, khác Sợi Mịn và hạt massage)', '2026-12-31', 'Bình thường', ''],
            ['2. Khởi động affiliate', 'KA003', 'Gửi mẫu + 8 kịch bản video cho 50 KOC, mục tiêu 30 video trước 15/01', '2027-01-08', 'Khẩn cấp', 'Kịch bản trong tài liệu "Kịch bản video affiliate" của dự án.'],
            ['2. Khởi động affiliate', 'KA011', 'Quay 10 video kênh Q.P theo 8 kịch bản affiliate', '2027-01-10', 'Cao', 'Ưu tiên kịch bản 1 (kéo không rách) và 2 (1 miếng thành 4 miếng).'],
            ['2. Khởi động affiliate', 'KA005', 'Lấy 30 đánh giá thật có ảnh (tặng kèm đơn Sợi Mịn / hạt massage)', '2027-01-12', 'Bình thường', ''],
            ['2. Khởi động affiliate', 'KA012', 'Chuẩn hoá 4 kịch bản live Xơ Tre, tập trước với host', '2027-01-12', 'Cao', 'Theo tài liệu "Kịch bản live chính".'],
            ['3. Ra mắt 15.1', 'KA002', 'Live ra mắt "1 miếng 2 việc" kênh Q.P ngày 15/01 + flash sale 15.1', '2027-01-15', 'Khẩn cấp', 'Kịch bản live 1 + 3.'],
            ['3. Ra mắt 15.1', 'KA003', 'Ghép Xơ Tre vào phiên live KOL (Ngọc Matcha, Huangan, Vic) như sản phẩm thứ hai', '2027-01-18', 'Cao', 'Kịch bản live 4. Nhập kết quả vào booking.'],
            ['3. Ra mắt 15.1', 'KA007', 'Spark Ads 3 video KOC tốt nhất + GMV Max combo 2 hộp', '2027-01-18', 'Bình thường', 'Tắt nhóm ROAS dưới hoà vốn sau 3 ngày.'],
            ['4. Mùa Tết', 'KA002', 'Mở "Set skincare Tết" (Xơ Tre + Sợi Mịn / nước tẩy trang 3in1), flash sale 25.1', '2027-01-22', 'Cao', 'Giá set CEO duyệt.'],
            ['4. Mùa Tết', 'KA003', 'Nâng KOC ra từ 20 đơn/tuần lên target collab 15%, thưởng video tốt', '2027-01-25', 'Bình thường', ''],
            ['5. Tổng kết', 'KA002', 'Báo cáo 30 ngày Xơ Tre: doanh số, % từ affiliate, KOC hiệu quả, lãi/đơn', '2027-02-20', 'Cao', ''],
            ['5. Tổng kết', 'KA000', 'Duyệt báo cáo, chọn KOC đối tác dài hạn', '2027-02-28', 'Bình thường', ''],
        ];

        $kols = ['Ngọc Matcha', 'Huangan', 'Vic'];
        return [
            'QPBSM120' => [
                'product' => ['name' => 'Bông Tẩy Trang Sợi Mịn Q.P Cosmétique 120 miếng', 'cost' => 17000, 'price' => $boxPrice ?: null, 'barcode' => '8938532916723', 'launch' => '2027-01-01',
                    'description' => "Ultra Soft Cotton Pads. 120 miếng/hộp, 65x65 mm, vân sóng, dập viền 4 góc. 100% sợi thực vật, ít lõi xơ, thấm đều không bủn. Hợp da nhạy cảm, da mỏng, da đang treatment; dùng tẩy trang, toner, lotion mask. TCCS 03:2026/KINGALAN. NSX 15/10/2026, HSD 15/10/2031."],
                'project' => ['name' => 'Ra mắt Bông Tẩy Trang Sợi Mịn 120 miếng trên TMĐT', 'owner' => 'KA002', 'start' => '2026-12-17', 'deadline' => '2027-02-15',
                    'combo_price' => 99000, 'combo_qty' => 2, 'partners' => "Ngọc Matcha (live TikTok)\nHuangan (live TikTok)\nVic (live TikTok)",
                    'description' => 'Ra mắt dòng bông Sợi Mịn cho da nhạy cảm trên TikTok Shop và Shopee: ra mắt chính thức 1.1, live cùng Ngọc Matcha, Huangan, Vic, tăng tốc mùa Tết. ' . $priceNote],
                'docs' => [['Kế hoạch ra mắt & bán TMĐT · Bông Sợi Mịn', 'Kế hoạch dự án', $sm], ['Kịch bản live ra mắt · Bông Sợi Mịn', 'Kịch bản bán hàng', $smLive]],
                'tasks' => $smTasks,
                'live_title' => 'Live ra mắt Bông Sợi Mịn',
                'kols' => array_map(static fn ($k) => [$k, 'Combo 2 hộp 99.000đ giá trong phiên. Chốt ngày giờ, hoa hồng, quà rồi cập nhật booking này.'], $kols),
            ],
            'QPBXT100' => [
                'product' => ['name' => 'Bông Tẩy Trang Xơ Tre Q.P Cosmétique 100 miếng', 'cost' => 14000, 'price' => 45000, 'barcode' => null, 'launch' => '2027-01-15',
                    'description' => 'Premium Bamboo Cotton. 100 miếng/gói, hộp có quai xách. 100% xơ tre tự nhiên, vân đan nổi, viền ép chắc 2 cạnh. Lau không xơ, kéo không rách, thấm đều, tách lớp đắp lotion mask. Hợp mọi loại da kể cả da nhạy cảm.'],
                'project' => ['name' => 'Ra mắt Bông Tẩy Trang Xơ Tre trên TMĐT', 'owner' => 'KA002', 'start' => '2026-12-17', 'deadline' => '2027-02-28',
                    'combo_price' => 89000, 'combo_qty' => 2, 'partners' => "Ngọc Matcha (ghép live Sợi Mịn)\nHuangan (ghép live Sợi Mịn)\nVic (ghép live Sợi Mịn)\n50 KOC affiliate",
                    'description' => 'Ra mắt bông Xơ Tre (1 miếng 2 việc: tẩy trang + đắp lotion mask) với affiliate video làm kênh chính, ra mắt 15.1, đẩy mạnh mùa Tết. Giá 45.000đ/hộp, combo 2 hộp 89.000đ.'],
                'docs' => [['Chiến lược ra mắt · Bông Xơ Tre', 'Kế hoạch dự án', $xt], ['Kịch bản live chính · Bông Xơ Tre', 'Kịch bản bán hàng', $xtLive], ['Kịch bản video affiliate · Bông Xơ Tre', 'Kịch bản bán hàng', $xtAff]],
                'tasks' => $xtTasks,
                'live_title' => 'Live Bông Xơ Tre',
                'kols' => array_map(static fn ($k) => [$k, 'Xơ Tre là sản phẩm thứ hai trong phiên live Sợi Mịn (kịch bản live 4). Combo 2 hộp 89.000đ.'], $kols),
            ],
        ];
    }
}

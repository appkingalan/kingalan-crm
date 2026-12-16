<?php
declare(strict_types=1);

/**
 * Bộ não tăng trưởng Q.P Cosmétique (mục tiêu: số 1 bông tẩy trang).
 * Tăng trưởng KHÔNG dựa vào book KOL/KOC hay tăng ngân sách quảng cáo: phân tích từng SKU (bán, lãi, giá vốn, tồn),
 * sản phẩm mới, thị trường / đối thủ => danh sách việc cụ thể CEO làm mỗi ngày, có đánh dấu đã làm và đo kết quả.
 * - Agent 'tang-truong' (AI) phân tích mỗi sáng trong chuỗi AI AGENT KA, đọc kết quả các agent khác + việc đã làm hôm trước.
 * - Theo dõi doanh số Q.P mỗi 2 giờ (không cần khoá AI): giảm mạnh so với cùng giờ hôm qua, SKU tụt, sắp hết hàng => thêm việc.
 */
final class Growth
{
    public const BRAND = 'Q.P Cosmétique';
    public const STATUSES = ['Chưa làm', 'Đã làm', 'Bỏ qua'];

    private static function db(): PDO
    {
        $pdo = Records::pdo() ?? throw new RuntimeException('Chưa kết nối được CSDL.');
        static $made = false;
        if (!$made) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_growth_actions (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, day DATE NOT NULL, ukey VARCHAR(64) NOT NULL,
                title VARCHAR(300) NOT NULL, detail TEXT NULL, metric VARCHAR(300) NULL, priority TINYINT NOT NULL DEFAULT 2,
                source VARCHAR(20) NOT NULL DEFAULT \'ai\', run_id INT UNSIGNED NULL, status VARCHAR(20) NOT NULL DEFAULT \'Chưa làm\',
                note VARCHAR(500) NULL, done_by VARCHAR(64) NULL, done_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY day_key (day, ukey), KEY st (status, day)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $made = true;
        }
        return $pdo;
    }

    /** Thêm một việc (trùng trong ngày thì bỏ qua). Trả về true nếu thêm mới. */
    public static function add(string $title, string $detail = '', string $metric = '', int $prio = 2, string $source = 'ai', ?int $runId = null, ?string $key = null, ?string $day = null): bool
    {
        $title = trim(mb_substr($title, 0, 300));
        if ($title === '') {
            return false;
        }
        $st = self::db()->prepare('INSERT IGNORE INTO ka_growth_actions (day, ukey, title, detail, metric, priority, source, run_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute([$day ?? date('Y-m-d'), $key ?? md5(mb_strtolower($title)), $title, mb_substr(trim($detail), 0, 4000), mb_substr(trim($metric), 0, 300), max(1, min(3, $prio)), $source, $runId]);
        return $st->rowCount() > 0;
    }

    /** Cập nhật lại nội dung việc theo dõi tự động còn "Chưa làm" (cùng khoá) để luôn hiện số mới nhất. */
    private static function refresh(string $key, string $title, string $detail): void
    {
        self::db()->prepare("UPDATE ka_growth_actions SET title = ?, detail = ? WHERE ukey = ? AND status = 'Chưa làm' AND day >= CURDATE() - INTERVAL 3 DAY")
            ->execute([mb_substr($title, 0, 300), mb_substr($detail, 0, 4000), $key]);
    }

    /** Tồn kho chi tiết của một SKU: từng kho CRM + tồn trên sàn (TikTok Shop, Shopee). */
    public static function stockDetail(?int $productId, string $sku): array
    {
        $out = ['kho' => [], 'tong_kho' => null, 'san' => []];
        if ($productId) {
            $out['kho'] = Records::query('SELECT COALESCE(w.name, \'(chưa ghi kho)\') kho, SUM(m.qty) sl FROM ka_stock_moves m LEFT JOIN ka_warehouses w ON w.id = m.warehouse_id
                WHERE m.product_id = ? GROUP BY m.warehouse_id, w.name ORDER BY sl DESC', [$productId]);
            $out['tong_kho'] = array_sum(array_map(static fn ($r) => (float) $r['sl'], $out['kho']));
        }
        if ($sku !== '') {
            foreach (['TikTok Shop' => 'tiktok_products', 'Shopee' => 'shopee_products'] as $name => $table) {
                try {
                    $r = Records::query("SELECT COUNT(*) n, SUM(stock) sl FROM $table WHERE seller_sku = ? AND stock IS NOT NULL", [$sku])[0] ?? null;
                    if ($r && (int) $r['n'] > 0) {
                        $out['san'][$name] = (int) $r['sl'];
                    }
                } catch (Throwable) {
                }
            }
        }
        return $out;
    }

    /** Việc "nhập hàng gấp" viết dễ đọc: hết hàng gì, SKU gì, ở kho nào, trên sàn còn bao nhiêu. @return array{0:string,1:string} */
    public static function stockTask(array $s): array
    {
        $name = trim((string) ($s['san_pham_crm'] ?? '')) ?: trim((string) $s['ten']);
        $variant = trim((string) $s['ten']) !== $name ? trim((string) $s['ten']) : '';
        $d = self::stockDetail($s['product_id'] ?? null, (string) ($s['sku'] ?? ''));
        $left = $d['tong_kho'] ?? (float) ($s['ton_crm'] ?? 0);
        $days = (int) ($s['con_du_ngay'] ?? 0);
        $title = ($left <= 0 ? 'Hết hàng trong kho' : 'Sắp hết hàng (đủ ~' . $days . ' ngày)') . ': ' . $name . (($s['sku'] ?? '') !== '' ? ' · SKU ' . $s['sku'] : '');
        $l = ['• Sản phẩm: ' . $name . ($variant !== '' ? ' (bán trên sàn với tên: ' . $variant . ')' : '')];
        $l[] = '• Mã SKU: ' . (($s['sku'] ?? '') !== '' ? $s['sku'] : '(chưa có)');
        if (!$d['kho']) {
            $l[] = '• Tồn kho CRM: 0 (chưa có phiếu nhập / xuất nào của sản phẩm này trong Kho CRM' . (($s['product_id'] ?? null) ? '' : '; SKU này chưa khớp với sản phẩm nào trong danh mục CRM') . ')';
        } else {
            $l[] = '• Tồn kho CRM theo kho: ' . implode('; ', array_map(static fn ($r) => $r['kho'] . ': ' . num((float) $r['sl']), $d['kho'])) . ' → tổng ' . num((float) $left);
        }
        if ($d['san']) {
            $l[] = '• Tồn đang khai trên sàn: ' . implode('; ', array_map(static fn ($k, $v) => $k . ': ' . num((float) $v), array_keys($d['san']), $d['san']));
            if ($left <= 0 && array_sum($d['san']) > 0) {
                $l[] = '  (Trên sàn vẫn còn hàng nhưng Kho CRM = 0: kiểm tra lại tồn thật, có thể kho chưa nhập phiếu vào CRM.)';
            }
        }
        $l[] = '• Tốc độ bán: ~' . num((float) $s['ban_moi_ngay'], 1) . ' cái/ngày (' . num((float) ($s['ban_30_ngay'] ?? 0)) . ' cái trong 30 ngày' . (($s['kenh'] ?? '') !== '' ? ', kênh: ' . $s['kenh'] : '') . ')';
        $l[] = '• Đề xuất: nhập thêm ' . num((float) ($s['nen_nhap_them'] ?? 0)) . ' cái (đủ bán tới mùa sale tới + 2 tuần). Hết hàng làm sản phẩm tụt vị trí tìm kiếm trên sàn.';
        return [$title, implode("\n", $l)];
    }

    /** Đọc các dòng "VIỆC|ưu tiên|tiêu đề|cách làm|chỉ số đo" trong kết quả agent => việc hôm nay. */
    public static function parseActions(string $text, ?int $runId = null): int
    {
        $n = 0;
        foreach (preg_split('/\R/u', $text) as $line) {
            $line = trim($line, " \t-•*");
            if (!preg_match('/^VI[ỆE]C\s*\|/iu', $line)) {
                continue;
            }
            $p = array_map('trim', explode('|', $line));
            $prio = (int) preg_replace('/\D/', '', $p[1] ?? '2') ?: 2;
            $n += self::add($p[2] ?? '', $p[3] ?? '', $p[4] ?? '', $prio, 'ai', $runId) ? 1 : 0;
        }
        return $n;
    }

    /** Bỏ các dòng VIỆC|... khỏi phần hiển thị (đã thành danh sách việc). */
    public static function stripActions(string $text): string
    {
        return trim((string) preg_replace('/^\s*[-•*]?\s*VI[ỆE]C\s*\|.*$\R?/imu', '', $text));
    }

    /** Việc hiển thị trên trang: hôm nay + việc chưa làm của 3 ngày trước. */
    public static function board(): array
    {
        return self::db()->query("SELECT * FROM ka_growth_actions WHERE day = CURDATE() OR (status = 'Chưa làm' AND day >= CURDATE() - INTERVAL 3 DAY)
            ORDER BY status = 'Chưa làm' DESC, priority, day DESC, id LIMIT 40")->fetchAll();
    }

    public static function setStatus(int $id, string $status, string $note, string $by): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        $st = self::db()->prepare('UPDATE ka_growth_actions SET status = ?, note = ?, done_by = ?, done_at = ' . ($status === 'Chưa làm' ? 'NULL' : 'NOW()') . ' WHERE id = ?');
        $st->execute([$status, mb_substr(trim($note), 0, 500) ?: null, $by, $id]);
        return $st->rowCount() > 0;
    }

    /** Việc 14 ngày qua (để agent đánh giá việc nào đã làm và hiệu quả ra sao). */
    public static function history(int $days = 14): array
    {
        $st = self::db()->prepare("SELECT day, title, metric, status, note, DATE(done_at) done FROM ka_growth_actions WHERE day >= CURDATE() - INTERVAL ? DAY ORDER BY day DESC, priority LIMIT 80");
        $st->execute([$days]);
        return $st->fetchAll();
    }

    /** Chỉ số đầu trang: Q.P hôm nay vs cùng giờ hôm qua, 7 ngày vs 7 ngày trước, tỉ lệ hoàn thành việc. */
    public static function kpi(): array
    {
        $live = Metrics::live(date('Y-m-d'), '', '', self::BRAND);
        $sum = static function (string $from, string $to): array {
            $r = Metrics::productRanking($from, $to, self::BRAND, false);
            return ['rev' => (float) $r['rev'], 'qty' => (int) $r['qty']];
        };
        $w = $sum(date('Y-m-d', strtotime('-6 day')), date('Y-m-d'));
        $wp = $sum(date('Y-m-d', strtotime('-13 day')), date('Y-m-d', strtotime('-7 day')));
        $done = self::db()->query("SELECT SUM(status = 'Đã làm') d, COUNT(*) n FROM ka_growth_actions WHERE day >= CURDATE() - INTERVAL 6 DAY")->fetch();
        return ['today' => $live['today'], 'ysame' => $live['ysame'], 'week' => $w, 'prevWeek' => $wp, 'done' => (int) ($done['d'] ?? 0), 'total' => (int) ($done['n'] ?? 0)];
    }

    /** Số liệu thật cho agent: từng SKU Q.P 30 ngày vs 30 ngày trước, giá, giá vốn, lãi gộp, SP mới, tỉ trọng tự nhiên vs quảng cáo, xu hướng ngày. */
    public static function data(): array
    {
        $cur = Metrics::productRanking(date('Y-m-d', strtotime('-29 day')), date('Y-m-d'), self::BRAND, true);
        $prev = Metrics::productRanking(date('Y-m-d', strtotime('-59 day')), date('Y-m-d', strtotime('-30 day')), self::BRAND, false);
        $prevBy = [];
        foreach ($prev['rows'] as $r) {
            $prevBy[$r['pid'] ?? $r['sku']] = $r;
        }
        $prod = [];
        foreach (Records::query("SELECT id, name, sku, unit, price, cost, status, launch_date FROM ka_products WHERE brand = ?", [self::BRAND]) as $p) {
            $prod[(int) $p['id']] = $p;
        }
        $sku = [];
        foreach (array_slice($cur['rows'], 0, 40) as $r) {
            $p = $r['pid'] !== null ? ($prod[(int) $r['pid']] ?? null) : null;
            $pv = $prevBy[$r['pid'] ?? $r['sku']] ?? null;
            $asp = $r['qty'] > 0 ? $r['rev'] / $r['qty'] : (float) ($p['price'] ?? 0);
            $cost = (float) ($p['cost'] ?? 0);
            $sku[] = ['sp' => $r['name'], 'sku' => $r['sku'], 'trang_thai' => $r['status'] ?: null, 'quy_cach' => $p['unit'] ?? null,
                'ban_30n' => $r['qty'], 'doanh_thu_30n' => round($r['rev']), 'ban_30n_truoc' => (int) ($pv['qty'] ?? 0), 'doanh_thu_30n_truoc' => round((float) ($pv['rev'] ?? 0)),
                'kenh' => array_map('round', $r['channels'] ?? []), 'gia_ban_tb' => round($asp), 'gia_niem_yet' => isset($p['price']) ? round((float) $p['price']) : null,
                'gia_von' => $cost > 0 ? round($cost) : null, 'lai_gop_truoc_phi_san' => $cost > 0 && $asp > 0 ? round($asp - $cost) : null,
                'bien_truoc_phi_san_pct' => $cost > 0 && $asp > 0 ? round(($asp - $cost) / $asp * 100, 1) : null];
        }
        $new = [];
        foreach ($prod as $p) {
            $recent = $p['launch_date'] && strtotime((string) $p['launch_date']) >= strtotime('-60 day');
            if (in_array($p['status'], ['Đang phát triển', 'Chuẩn bị ra mắt'], true) || $recent) {
                $new[] = ['sp' => $p['name'], 'trang_thai' => $p['status'], 'ngay_ra_mat' => $p['launch_date'], 'gia' => $p['price'] ? round((float) $p['price']) : null, 'gia_von' => $p['cost'] ? round((float) $p['cost']) : null];
            }
        }
        $organic = null;
        try {
            $d = TikTokAds::dashboard(date('Y-m-d', strtotime('-29 day')), date('Y-m-d'));
            $shop = (float) ($d['shop']['real_rev'] ?? $d['shop']['rev'] ?? 0);
            $ads = array_sum(array_map(static fn ($c) => (float) $c['real_rev'], $d['campaigns'] ?? []));
            if ($shop > 0) {
                $organic = ['tiktok_doanh_thu_ca_shop_30n' => round($shop), 'tu_chien_dich_qc' => round($ads), 'ti_trong_tu_nhien_pct' => round(max(0, $shop - $ads) / $shop * 100, 1)];
            }
        } catch (Throwable) {
        }
        $trend = [];
        foreach (Metrics::live(date('Y-m-d'), '', '', self::BRAND)['days'] as $day => $v) {
            $trend[$day] = round($v['rev']);
        }
        $stock = array_values(array_filter(Agents::stockForecast()['sku'], static fn ($s) => ($s['con_du_ngay'] ?? 999) < 45));
        return ['muc_tieu' => 'Q.P số 1 bông tẩy trang tại Việt Nam', 'sku_qp' => $sku, 'tong_30n' => round($cur['rev']), 'tong_30n_truoc' => round($prev['rev']),
            'san_pham_moi' => $new, 'tiktok_tu_nhien_vs_qc' => $organic, 'doanh_thu_qp_theo_ngay' => $trend, 'sku_can_nhap_hang' => array_slice($stock, 0, 15)];
    }

    public static function prompt(array $in, string $upstream = ''): string
    {
        $j = static fn ($a) => json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return "Bạn là AGENT TĂNG TRƯỞNG Q.P của AI AGENT KA, trực 24/7 cho CEO King Alan. MỤC TIÊU: đưa Q.P Cosmétique thành thương hiệu bông tẩy trang SỐ 1 Việt Nam.\n"
            . "NGUYÊN TẮC: tăng trưởng KHÔNG dựa vào book KOL/KOC hay tăng ngân sách quảng cáo. Tìm đòn bẩy từ phân tích bài bản: sản phẩm (quy cách, chất lượng, bao bì), giá & lãi (giá vốn, biên, combo, gói lớn tăng giá trị đơn), listing sàn (tiêu đề SEO, ảnh, video, mô tả, thuộc tính, điểm đánh giá), đánh giá & phản hồi khách, chuyển đổi CSKH, khách cũ mua lại, kênh tự nhiên (nội dung tự làm, SEO sàn, live tự host), phân phối mới, sản phẩm mới.\n"
            . "Bối cảnh / yêu cầu thêm của CEO: " . (trim((string) ($in['ghi_chu'] ?? '')) ?: '(không có)') . "\n"
            . "SỐ LIỆU THẬT CRM (Q.P, 30 ngày vs 30 ngày trước; lãi gộp chưa trừ phí sàn; " . Metrics::platformFeeText() . "): " . $j(self::data()) . "\n"
            . "VIỆC ĐÃ GIAO 14 NGÀY QUA (trạng thái, ghi chú kết quả của CEO): " . $j(self::history()) . "\n"
            . "Dùng web_search (và web_fetch khi đọc được) để hiểu thị trường bông tẩy trang: từ khoá khách tìm trên Shopee / TikTok Shop / Lazada / Google, top sản phẩm bán chạy và giá / miếng, xu hướng (bông cotton hữu cơ, bông dày, gói lớn...), điểm khách hay chê. Nêu nguồn; không bịa số; ước tính thì ghi \"ước tính\".\n"
            . "TRẢ VỀ (văn bản thường, không markdown):\n"
            . "1) CHẨN ĐOÁN: Q.P đang ở đâu (doanh số, xu hướng, vị trí so với đối thủ, thị phần ước tính), khoảng cách tới số 1.\n"
            . "2) ĐÁNH GIÁ VIỆC ĐÃ LÀM: việc nào đã làm và số liệu sau đó thay đổi thế nào (so trước / sau theo doanh thu ngày, SKU); việc nào nên làm tiếp, bỏ, hay đổi cách.\n"
            . "3) SẢN PHẨM ĐANG BÁN TỐT: từng SKU chủ lực, cách bán tốt hơn VÀ lãi hơn (giá, combo, quy cách, listing, đánh giá), có con số mục tiêu.\n"
            . "4) SẢN PHẨM YẾU / TỒN: giữ, sửa hay dừng.\n5) SẢN PHẨM MỚI: kế hoạch ra mắt 30 ngày (định vị, giá, kênh, mục tiêu tuần).\n"
            . "6) CÁC VIỆC HÔM NAY: 5–7 việc cụ thể CEO / đội làm được ngay trong ngày, mỗi việc MỘT dòng đúng định dạng:\n"
            . "VIỆC|ưu tiên 1-3|tiêu đề ngắn bắt đầu bằng động từ|cách làm cụ thể từng bước, ai làm|chỉ số đo kết quả và mức mục tiêu\n"
            . "Không giao việc book KOL/KOC hay tăng ngân sách quảng cáo. Không lặp lại việc đã làm trừ khi cần làm tiếp (ghi rõ \"làm tiếp\")." . $upstream;
    }

    /** Theo dõi mỗi 2 giờ (8:00–22:00, không cần khoá AI): doanh số Q.P tụt, SKU chủ lực tụt, sắp hết hàng => thêm việc + báo CEO khi gấp. */
    public static function watch(bool $force = false): int
    {
        $h = (int) date('G');
        $slot = date('Y-m-d') . '-' . intdiv($h, 2);
        if (!$force && ($h < 8 || $h > 22 || Settings::get('growth_watch_slot') === $slot)) {
            return 0;
        }
        Settings::set('growth_watch_slot', $slot);
        $n = 0;
        $urgent = [];
        $live = Metrics::live(date('Y-m-d'), '', '', self::BRAND);
        $t = (float) $live['today']['rev'];
        $y = (float) $live['ysame']['rev'];
        if ($h >= 10 && $y >= 500000 && $t < $y * 0.7) {
            $pct = round((1 - $t / $y) * 100);
            if (self::add("Kiểm tra vì sao doanh số Q.P hôm nay giảm $pct% so với cùng giờ hôm qua",
                'Hôm nay đến ' . date('H:i') . ': ' . vnd($t) . ' so với ' . vnd($y) . ' cùng giờ hôm qua. Kiểm tra theo thứ tự: SKU chủ lực còn hàng / còn hiển thị trên sàn, giá có bị đổi, voucher / flash sale hết hạn, đánh giá xấu mới, đối thủ đang giảm giá.',
                'Doanh số cuối ngày ≥ 90% hôm qua', 1, 'theo-doi', null, 'drop')) {
                $n++;
                $urgent[] = "Doanh số Q.P giảm $pct% so với cùng giờ hôm qua";
            }
        }
        foreach ($live['skuRank'] as $s) {
            if ($h >= 12 && $s['rev_p'] >= 300000 && $s['rev'] < $s['rev_p'] * 0.5) {
                $n += self::add('Xem lại SKU ' . $s['name'] . ' (' . $s['label'] . '): bán chậm hơn hẳn hôm qua',
                    'Hôm nay ' . vnd((float) $s['rev']) . ' so với ' . vnd((float) $s['rev_p']) . ' cùng giờ hôm qua. Kiểm tra tồn kho trên sàn, giá, vị trí tìm kiếm, đánh giá mới.',
                    'Doanh số SKU về lại ≥ 80% hôm qua', 2, 'theo-doi', null, 'sku-' . md5($s['sku'] . $s['label'])) ? 1 : 0;
            }
        }
        foreach (Agents::stockForecast()['sku'] as $s) {
            if (($s['con_du_ngay'] ?? 999) < 7 && $s['ban_moi_ngay'] > 0 && trim((string) $s['ten']) !== '') {
                [$title, $detail] = self::stockTask($s);
                $key = 'stock-' . md5($s['ten']);
                if (self::add($title, $detail, 'Không đứt hàng SKU này', 1, 'theo-doi', null, $key)) {
                    $n++;
                    $urgent[] = $title;
                } else {
                    self::refresh($key, $title, $detail);
                }
            }
        }
        if ($urgent) {
            foreach (Records::query("SELECT username FROM users WHERE level = 'admin' AND active = 1") as $u) {
                Notify::send($u['username'], 'trending', 'Tăng trưởng Q.P: ' . implode('; ', $urgent) . '. Xem việc cần làm.', url('ka-ai', ['muc' => 'viec']) . '#tang-truong');
            }
        }
        return $n;
    }
}

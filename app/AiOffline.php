<?php
declare(strict_types=1);

/**
 * KA AI khi CHƯA có khoá Claude: hiểu câu hỏi bằng từ khoá, lấy số liệu thật từ CRM (cùng công cụ & phân quyền như AiTools)
 * và tìm đoạn phù hợp trong Kho tri thức + kiến thức công ty. Không bịa: không hiểu thì nói rõ và gợi ý câu hỏi.
 */
final class AiOffline
{
    /** @var string[] dữ liệu đã dùng cho câu trả lời gần nhất (hiện dòng "Số liệu tra trực tiếp từ CRM") */
    public static array $used = [];

    private const STOP = ['hoi', 'cho', 'toi', 'minh', 'anh', 'chi', 'em', 'la', 'gi', 'cua', 've', 'nhu', 'the', 'nao', 'co', 'khong', 'bao', 'nhieu',
        'va', 'voi', 'duoc', 'trong', 'nhung', 'mot', 'cac', 'hay', 'oi', 'nhe', 'nha', 'a', 'o', 'u', 'ha', 'vay', 'thi', 'ma', 'de', 'den', 'tu', 'tai', 'sao',
        'can', 'biet', 'xem', 'giup', 'ka', 'ai', 'ban', 'cai', 'nay', 'kia', 'do', 'dang', 'da', 'se', 'roi', 'luc', 'khi', 'neu', 'theo', 'ra', 'vao', 'len',
        'tim', 'tra', 'cuu', 'thong', 'tin', 'noi', 'ke', 'liet', 'danh', 'sach', 'tat', 'ca', 'top'];

    /** Chỉ các câu hỏi số liệu (doanh thu, live, đơn, tồn kho, việc...) — dùng cho ô tìm có trả lời nhanh như Thư viện Prompt. */
    public const DATA_INTENTS = ['help', 'order', 'stale', 'rebuy', 'payroll', 'topCustomers', 'headcount', 'profitProducts', 'board', 'region', 'source', 'dealOutcome', 'dataGaps', 'skipped', 'dupes', 'handover', 'missingReports', 'reports', 'projects', 'campaigns', 'design', 'contents', 'assets', 'hiring', 'phone', 'birthdays', 'leave', 'staffDates', 'kpi', 'pendingOrders', 'cashflow', 'teamTasks', 'incoming', 'goals', 'cskh', 'tickets', 'supplier', 'customer', 'promo', 'price', 'attendance', 'ops', 'debts', 'approvals', 'calendar', 'myTasks', 'topProducts', 'live', 'kol', 'inbox', 'sales', 'stock'];

    public static function answer(string $q, bool $dataOnly = false): ?string
    {
        self::$used = [];
        $n = self::plain($q);
        try {
            foreach ($dataOnly ? self::DATA_INTENTS : [...self::DATA_INTENTS, 'docs', 'entity', 'knowledge'] as $fn) {
                $r = self::$fn($n, $q);
                self::$used = array_values(array_unique(self::$used));
                if ($r !== null) {
                    return $r;
                }
            }
        } catch (AiToolError $e) {
            return preg_replace('/\s*Hãy nói rõ.*$/u', '', $e->getMessage()) . '. Tài khoản này chưa được cấp quyền xem phần đó, nhờ quản trị viên cấp quyền nếu cần.';
        } catch (Throwable $e) {
            error_log('KA AI offline: ' . $e->getMessage());
            return 'Em chưa đọc được dữ liệu cho câu này (' . mb_substr($e->getMessage(), 0, 120) . ').';
        }
        return null;
    }

    // ------------------------------------------------------------------ Hiểu câu hỏi

    /** Chữ thường, bỏ dấu tiếng Việt, gọn khoảng trắng. */
    public static function plain(string $s): string
    {
        $s = mb_strtolower($s);
        if (class_exists(Transliterator::class) && ($t = Transliterator::create('NFD; [:Nonspacing Mark:] Remove; NFC'))) {
            $s = (string) $t->transliterate($s);
        } else {
            $s = (string) preg_replace('/\p{Mn}/u', '', (string) Normalizer::normalize($s, Normalizer::FORM_D));
        }
        return trim((string) preg_replace('/\s+/u', ' ', str_replace(['đ', 'q.p', 'q. p'], ['d', 'qp', 'qp'], $s)));
    }

    /** Kỳ số liệu trong câu hỏi. @return array{0:string,1:string,2:string}|null [từ, đến, nhãn] */
    public static function period(string $n): ?array
    {
        $today = date('Y-m-d');
        $d = static fn (string $s): string => date('Y-m-d', strtotime($s));
        $y = (int) date('Y');
        if (preg_match('/(\d{1,2})\/(\d{1,2})(?:\/(\d{4}))?\s*(?:-|den|toi|→)\s*(\d{1,2})\/(\d{1,2})(?:\/(\d{4}))?/', $n, $m)) {
            $a = sprintf('%04d-%02d-%02d', $m[3] ?: $y, $m[2], $m[1]);
            $b = sprintf('%04d-%02d-%02d', ($m[6] ?? '') ?: ($m[3] ?: $y), $m[5], $m[4]);
            if (strtotime($a) && strtotime($b)) {
                return [$a, $b, date('d/m', strtotime($a)) . ' – ' . date('d/m/Y', strtotime($b))];
            }
        }
        if (preg_match('/hom nay/', $n)) {
            return [$today, $today, 'hôm nay'];
        }
        if (preg_match('/hom qua/', $n)) {
            return [$d('-1 day'), $d('-1 day'), 'hôm qua'];
        }
        if (preg_match('/hom kia/', $n)) {
            return [$d('-2 day'), $d('-2 day'), 'hôm kia'];
        }
        if (preg_match('/(\d{1,3})\s*ngay/', $n, $m) && (int) $m[1] > 0) {
            $k = min(400, (int) $m[1]);
            return [$d('-' . ($k - 1) . ' day'), $today, $k . ' ngày qua'];
        }
        if (preg_match('/(\d{1,2})\s*tuan/', $n, $m) && (int) $m[1] > 0) {
            $k = min(52, (int) $m[1]);
            return [$d('-' . ($k * 7 - 1) . ' day'), $today, $k . ' tuần qua'];
        }
        if (preg_match('/tuan (truoc|qua|roi)/', $n)) {
            $mon = $d('monday this week');
            return [date('Y-m-d', strtotime($mon . ' -7 day')), date('Y-m-d', strtotime($mon . ' -1 day')), 'tuần trước'];
        }
        if (preg_match('/tuan nay/', $n)) {
            return [$d('monday this week'), $today, 'tuần này'];
        }
        if (preg_match('/thang (truoc|qua|roi)/', $n)) {
            return [$d('first day of last month'), $d('last day of last month'), 'tháng trước'];
        }
        if (preg_match('/thang nay/', $n)) {
            return [date('Y-m-01'), $today, 'tháng này'];
        }
        if (preg_match('/(\d{1,3})\s*thang/', $n, $m) && (int) $m[1] > 0 && (int) $m[1] <= 13) {
            return [$d('-' . (int) $m[1] . ' month +1 day'), $today, (int) $m[1] . ' tháng qua'];
        }
        if (preg_match('/thang (\d{1,2})(?:\s*(?:\/|nam)\s*(\d{4}))?/', $n, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            $yy = !empty($m[2]) ? (int) $m[2] : ((int) $m[1] > (int) date('n') ? $y - 1 : $y);
            $a = sprintf('%04d-%02d-01', $yy, $m[1]);
            $b = min(date('Y-m-t', strtotime($a)), $today);
            return [$a, $b, 'tháng ' . (int) $m[1] . '/' . $yy];
        }
        if (preg_match('/quy (\d)(?:\s*(?:\/|nam)\s*(\d{4}))?/', $n, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 4) {
            $yy = !empty($m[2]) ? (int) $m[2] : $y;
            $a = sprintf('%04d-%02d-01', $yy, ((int) $m[1] - 1) * 3 + 1);
            return [$a, min(date('Y-m-t', strtotime($a . ' +2 month')), $today), 'quý ' . $m[1] . '/' . $yy];
        }
        if (preg_match('/nam (truoc|ngoai|qua|roi)/', $n)) {
            return [($y - 1) . '-01-01', ($y - 1) . '-12-31', 'năm ' . ($y - 1)];
        }
        if (preg_match('/nam nay|tu dau nam/', $n)) {
            return [$y . '-01-01', $today, 'năm nay'];
        }
        if (preg_match('/(?:ngay )?(\d{1,2})\/(\d{1,2})(?:\/(\d{4}))?/', $n, $m) && checkdate((int) $m[2], (int) $m[1], (int) ($m[3] ?: $y))) {
            $a = sprintf('%04d-%02d-%02d', $m[3] ?: $y, $m[2], $m[1]);
            return [$a, $a, 'ngày ' . date('d/m/Y', strtotime($a))];
        }
        return null;
    }

    /**
     * Các kỳ trong một câu hỏi, theo thứ tự nhắc tới, VD "tháng trước tổng bao nhiêu và hôm nay bao nhiêu" => [tháng trước, hôm nay].
     * @return array<int, array{0:string,1:string,2:string}>
     */
    public static function periods(string $n): array
    {
        $out = [];
        foreach (preg_split('/\s*(?:,|;|\bva\b|\bcon\b|\bvoi\b|\bso voi\b|\bso\b)\s*/', $n) ?: [] as $part) {
            $p = $part !== '' ? self::period($part) : null;
            if ($p !== null && !in_array($p, $out, true)) {
                $out[] = $p;
            }
        }
        if (!$out && ($p = self::period($n)) !== null) {
            $out[] = $p;
        }
        return array_slice($out, 0, 4);
    }

    private static function words(string $n): array
    {
        $w = preg_split('/[^a-z0-9]+/', $n, -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique(array_filter($w, static fn ($x) => !in_array($x, self::STOP, true) && (mb_strlen($x) >= 2 || ctype_digit($x)))));
    }

    private static function dm(string $ymd): string
    {
        return date('d/m', strtotime($ymd));
    }

    private static function pct(float $cur, float $prev): string
    {
        if ($prev <= 0) {
            return '';
        }
        $p = ($cur - $prev) / $prev * 100;
        return ' (' . ($p >= 0 ? '+' : '') . number_format($p, 1, ',', '.') . '%)';
    }

    private static function ky(string $from, string $to, string $label): string
    {
        return $label . ($from === $to ? ' ' . date('d/m/Y', strtotime($from)) : ' ' . self::dm($from) . ' – ' . date('d/m/Y', strtotime($to)));
    }

    // ------------------------------------------------------------------ Từng loại câu hỏi

    private static function ops(string $n): ?string
    {
        if (!preg_match('/can xu ly|tinh hinh van hanh|van hanh hom nay|co gi gap|viec gi gap|diem nghen|co van de gi|co gi can lam|can lam gi hom nay|hom nay co gi (can|gap|moi)|hom nay co gi$/', $n) || !Perm::isManager()) {
            return null;
        }
        $r = AiTools::ops();
        self::$used[] = 'ops';
        $out = $r['viec_can_xu_ly'] ? 'Hôm nay cần xử lý (' . $r['so_viec'] . "):\n" . implode("\n", array_map(static fn ($t) => '• ' . ($t['muc_do'] === 'gấp' ? '[Gấp] ' : '') . $t['viec'] . ($t['chi_tiet'] !== '' ? ' · ' . $t['chi_tiet'] : ''), $r['viec_can_xu_ly']))
            : 'Hôm nay CRM không thấy việc nào tồn đọng.';
        if ($d = $r['dong_tien_14_ngay'] ?? null) {
            if ($d['ton_quy'] != 0 || $d['khach_den_han_tra'] > 0 || $d['phai_tra_ncc'] > 0) {
                $out .= "\nDòng tiền 14 ngày: quỹ " . money_short($d['ton_quy']) . ' + khách trả ' . money_short($d['khach_den_han_tra']) . ' - trả NCC ' . money_short($d['phai_tra_ncc']) . ' = ' . money_short($d['du_kien_cuoi_ky']) . ($d['thieu_tien'] ? ' (THIẾU TIỀN)' : '');
            }
        }
        foreach ($r['ngan_sach_chi'] ?? [] as $b) {
            $out .= "\nNgân sách " . $b['danh_muc'] . ': ' . $b['trang_thai'] . ' (' . $b['phan_tram'] . '%)';
        }
        return $out;
    }

    private static function promo(string $n): ?string
    {
        if (!preg_match('/khuyen mai|uu dai|chuong trinh giam|dang giam gia|ma giam/', $n) || !Perm::can('promotions')) {
            return null;
        }
        $r = AiTools::promos();
        self::$used[] = 'promo';
        if (!$r['dang_chay']) {
            return 'Hôm nay chưa có chương trình khuyến mãi nào đang chạy. Tạo ở Kinh doanh › Khuyến mãi.';
        }
        return "Khuyến mãi đang chạy:\n" . implode("\n", array_map(static fn ($k) => '• ' . $k['ten'] . ': ' . $k['uu_dai'] . ($k['dieu_kien'] ? ' · ' . $k['dieu_kien'] : '') . ($k['den_ngay'] ? ' · đến ' . $k['den_ngay'] : '') . ' · đã dùng ' . $k['da_dung'] . ' đơn', $r['dang_chay']))
            . "\nKhi lên đơn chọn ở ô \"Khuyến mãi\", CRM tự kiểm điều kiện.";
    }

    private static function price(string $n): ?string
    {
        if (!preg_match('/\bgia (si|dai ly|npp|nha phan phoi|le|ban|cho|spa)|chinh sach gia|bao gia/', $n) || !Perm::can('orders')) {
            return null;
        }
        $r = AiTools::prices($n);
        self::$used[] = 'price';
        $l = ['Chính sách giá: ' . implode('; ', array_map(static fn ($k, $v) => $k . ' ' . $v, array_keys($r['chinh_sach']), $r['chinh_sach'])) . '.'];
        foreach ($r['san_pham'] as $p) {
            $l[] = '• ' . $p['san_pham'] . ': lẻ ' . $p['gia_le'] . ', sỉ ' . $p['gia_si'] . ($p['theo_loai'] ? ' · ' . implode(', ', array_map(static fn ($k, $v) => $k . ' ' . $v, array_keys($p['theo_loai']), $p['theo_loai'])) : '');
        }
        if (!$r['san_pham']) {
            $l[] = 'Nói kèm tên hoặc mã sản phẩm (VD: "giá đại lý bông tẩy trang QPBSM120") để em tính giá từng loại khách.';
        }
        return implode("\n", $l);
    }

    private static function order(string $n): ?string
    {
        $q = null;
        if (preg_match('/\b(dh\d{4}-\d{2,})\b/', $n, $m)) {
            $q = $m[1];
        } elseif (preg_match('/^(?:cac |nhung )?don (?:hang )?(?:cua |gan day cua )?(?:khach (?:hang )?|dai ly |npp )(.{2,60}?)\s*(?:the nao|ra sao|toi dau|sao roi|chua giao|\?)*$/', $n, $m)) {
            $q = trim($m[1]);
        }
        if ($q === null || $q === '' || !Perm::can('orders')) {
            return null;
        }
        $r = AiTools::orderLookup($q);
        self::$used[] = 'order';
        if (!$r['don']) {
            return 'Không tìm thấy đơn "' . strtoupper($q) . '"' . (Perm::isManager() ? '' : ' trong các đơn anh/chị phụ trách') . '.';
        }
        $l = [];
        foreach ($r['don'] as $o) {
            $l[] = '• ' . $o['ma'] . ' · ' . ($o['khach'] ?? '') . ' · ' . $o['ngay'] . ' · ' . $o['trang_thai'] . (isset($o['treo']) ? ' (⚠ ' . $o['treo'] . ')' : '');
            $l[] = '  ' . ($o['san_pham'] ?? '') . '. Tổng ' . $o['tong'] . ', đã thu ' . $o['da_thu'] . (isset($o['con_no']) ? ', còn nợ ' . $o['con_no'] : '') . (isset($o['khuyen_mai']) ? ', khuyến mãi ' . $o['khuyen_mai'] : '') . '.';
            if (isset($o['van_chuyen']) || isset($o['nguoi_ban'])) {
                $l[] = '  ' . implode(' · ', array_filter([isset($o['van_chuyen']) ? 'Vận chuyển: ' . $o['van_chuyen'] : null, isset($o['nguoi_ban']) ? 'Người bán: ' . $o['nguoi_ban'] : null])) . '.';
            }
        }
        return implode("\n", $l);
    }

    /** "khách nào lâu chưa mua / đến hạn mua lại" => khách sỉ / đại lý trễ chu kỳ mua (của người hỏi, quản lý xem cả công ty). */
    private static function rebuy(string $n): ?string
    {
        if (!preg_match('/(lau|chua) (chua |khong )?(quay lai )?mua|den han mua lai|tre (hen )?mua lai|chua mua lai|can mua lai|lau khong dat (hang|don)|ngu dong/', $n) || !preg_match('/khach|dai ly|npp|ai/', $n) || !Perm::can('customers')) {
            return null;
        }
        self::$used[] = 'rebuy';
        if (str_contains($n, 'ngu dong')) {
            $t = CustomerView::tiers();
            $k = (int) $t['tiers']['ngu-dong']['n'];
            return $k ? 'Có ' . num($k) . ' khách ngủ đông (đã từng mua, hơn 180 ngày chưa mua lại). Danh sách và nút lọc: ' . url('kinh-doanh') . '#hang-khach'
                : 'Không có khách ngủ đông (từng mua nhưng hơn 180 ngày chưa mua lại).';
        }
        $r = CustomerView::dueList(Perm::isManager() ? null : (string) Perm::me()['username'], 10);
        if (!$r) {
            return 'Không có khách sỉ / đại lý nào đến hạn hoặc trễ hạn mua lại (tính theo chu kỳ mua riêng của từng khách, từ 2 đơn trở lên). Khách lẻ lâu không mua: xem nhóm Ngủ đông ở ' . url('kinh-doanh') . '#hang-khach';
        }
        $nm = Users::names();
        $l = ['Khách đến hạn / trễ hạn mua lại:'];
        foreach ($r as $c) {
            $l[] = '• ' . $c['name'] . ($c['phone'] !== '' ? ' (' . $c['phone'] . ')' : '') . ': ' . (string) ($c['rhythm']['note'] ?? '') . ($c['owner'] !== '' ? ' · ' . ($nm[$c['owner']] ?? $c['owner']) : '') . ' — ' . url('ql', ['e' => 'customers', 'id' => $c['id']]);
        }
        $l[] = 'Xem tất cả: ' . url('kinh-doanh') . '#khach-mua-lai';
        return implode("\n", $l);
    }

    /** "lương tháng này bao nhiêu / bảng lương": người xem bảng lương => tổng cả công ty; nhân viên => phiếu tạm tính của chính mình. */
    private static function payroll(string $n): ?string
    {
        if (!preg_match('/(\bluong\b (thang|cua|bao nhieu|toi|em|minh|ca cong ty|nhan vien)|bang luong|phieu luong|tong (quy )?luong|quy luong|luong (duoc )?(nhan|linh))/', $n) || preg_match('/tam ung|ung luong/', $n)) {
            return null;
        }
        self::$used[] = 'payroll';
        $ym = date('Y-m');
        $rows = Payroll::month($ym);
        $link = url('bang-luong');
        if (Payroll::canSee() && !preg_match('/luong (cua )?(toi|em|minh)/', $n)) {
            $tot = array_sum(array_column($rows, 'net'));
            $lock = count(array_filter($rows, static fn ($r) => !empty($r['locked'])));
            return 'Bảng lương tháng ' . date('m/Y') . ': ' . count($rows) . ' người, tổng thực lĩnh ' . ($lock ? '' : 'tạm tính ') . vnd($tot) . ($lock ? ' (đã chốt ' . $lock . ' người)' : ' (chưa chốt, số đổi theo chấm công đến cuối tháng)') . '. Xem chi tiết: ' . $link;
        }
        $me = (string) Perm::me()['username'];
        $mine = array_values(array_filter($rows, static fn ($r) => (string) ($r['user'] ?? '') === $me))[0] ?? null;
        if (!$mine) {
            return 'Chưa có dữ liệu lương tháng ' . date('m/Y') . ' của anh/chị (hồ sơ nhân sự chưa gắn tài khoản hoặc chưa có lương cơ bản). Phiếu lương đã chốt xem ở: ' . $link;
        }
        return 'Lương tháng ' . date('m/Y') . ' của anh/chị ' . (!empty($mine['locked']) ? '(đã chốt)' : '(tạm tính đến hôm nay)') . ': thực lĩnh ' . vnd((float) $mine['net'])
            . ' = lương theo công ' . vnd((float) $mine['base']) . ' (' . $mine['paid_days'] . '/' . $mine['std'] . ' công)'
            . ((float) $mine['commission'] ? ' + hoa hồng ' . vnd((float) $mine['commission']) : '') . ((float) $mine['allowance'] + (float) $mine['bonus'] ? ' + phụ cấp / thưởng ' . vnd((float) $mine['allowance'] + (float) $mine['bonus']) : '')
            . ((float) $mine['late_fine'] ? ' − phạt đi trễ ' . vnd((float) $mine['late_fine']) : '') . ((float) $mine['deduction'] ? ' − khấu trừ ' . vnd((float) $mine['deduction']) : '') . ((float) $mine['advance'] ? ' − tạm ứng ' . vnd((float) $mine['advance']) : '') . '. Xem tại: ' . $link;
    }

    /** "khách nào mua nhiều nhất / top khách" => top khách theo doanh số đơn 30 ngày (hoặc 90 / 365 nếu hỏi). */
    private static function topCustomers(string $n): ?string
    {
        if (!preg_match('/khach( hang)? (nao )?(mua|dat|chi tieu) nhieu nhat|top khach|khach (lon|vip|to) nhat|khach hang lon|dai ly (nao )?(lay|mua|dat) nhieu nhat/', $n) || !Perm::can('customers')) {
            return null;
        }
        self::$used[] = 'topCustomers';
        $days = preg_match('/\bnam\b|12 thang/', $n) ? 365 : (preg_match('/quy|90 ngay|3 thang/', $n) ? 90 : 30);
        $r = Records::query("SELECT c.id, c.name, SUM(o.total) v, COUNT(*) k FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id WHERE o.order_date >= ? AND o.status <> 'Đã huỷ' GROUP BY c.id, c.name ORDER BY v DESC LIMIT 10", [date('Y-m-d', strtotime('-' . $days . ' days'))]);
        if (!$r) {
            return 'Chưa có đơn hàng (bán tay / sỉ) nào trong ' . $days . ' ngày qua. Đơn sàn TikTok / Shopee không gắn khách hàng CRM nên không xếp hạng ở đây.';
        }
        $l = ['Top khách theo doanh số đơn ' . $days . ' ngày (bán tay / sỉ, không tính đơn huỷ):'];
        foreach ($r as $i => $c) {
            $l[] = ($i + 1) . '. ' . $c['name'] . ': ' . vnd((float) $c['v']) . ' · ' . (int) $c['k'] . ' đơn — ' . url('ql', ['e' => 'customers', 'id' => $c['id']]);
        }
        return implode("\n", $l);
    }

    /** "có bao nhiêu nhân viên / quân số" => số nhân sự đang làm theo phòng ban. */
    private static function headcount(string $n): ?string
    {
        if (!preg_match('/bao nhieu (nhan vien|nhan su|nguoi lam)|so (luong )?(nhan vien|nhan su)|tong (so )?nhan (vien|su)|quan so|nhan su hien (co|tai)/', $n) || (!Perm::isManager() && !Perm::can('employees'))) {
            return null;
        }
        self::$used[] = 'headcount';
        $r = Records::query("SELECT COALESCE(d.name, 'Chưa xếp phòng') dep, COUNT(*) c FROM ka_employees e LEFT JOIN ka_departments d ON d.id = e.department_id WHERE COALESCE(e.status, '') <> 'Nghỉ việc' GROUP BY dep ORDER BY c DESC");
        $tot = array_sum(array_map('intval', array_column($r, 'c')));
        if (!$tot) {
            return 'Chưa có hồ sơ nhân sự nào đang làm. Thêm tại: ' . url('ql', ['e' => 'employees', 'new' => 1]);
        }
        return 'Nhân sự đang làm: ' . $tot . ' người' . "\n" . implode("\n", array_map(static fn ($x) => '• ' . $x['dep'] . ': ' . (int) $x['c'], $r)) . "\nXem tại: " . url('nhan-su');
    }

    /** (quản lý) "sản phẩm nào lãi nhất / lãi theo sản phẩm" => lãi gộp 30 ngày theo SKU (doanh thu khách trả − giá vốn, chưa trừ phí sàn / quảng cáo). */
    private static function profitProducts(string $n): ?string
    {
        if (!preg_match('/(san pham|sp|sku|mat hang|hang) (nao )?(lai|loi) (nhat|nhieu nhat|cao nhat|it nhat|thap nhat)|lai (gop )?theo (san pham|sku|mat hang)|(san pham|sku) nao (dang )?lo/', $n) || !Perm::isManager()) {
            return null;
        }
        self::$used[] = 'profitProducts';
        $r = Metrics::productRanking(date('Y-m-d', strtotime('-29 day')), date('Y-m-d'), '', false);
        $cost = [];
        foreach (Records::query('SELECT id, cost FROM ka_products WHERE cost > 0') as $p) {
            $cost[(int) $p['id']] = (float) $p['cost'];
        }
        $rows = $miss = [];
        foreach ($r['rows'] as $x) {
            $c = $x['pid'] !== null ? ($cost[(int) $x['pid']] ?? null) : null;
            if ($c === null) {
                $miss[] = $x['name'];
                continue;
            }
            $rows[] = ['name' => $x['name'], 'rev' => (float) $x['rev'], 'qty' => (int) $x['qty'], 'gp' => (float) $x['rev'] - $c * (int) $x['qty']];
        }
        if (!$rows) {
            return 'Chưa tính được lãi theo sản phẩm: 30 ngày qua chưa có sản phẩm nào vừa có đơn vừa có giá vốn. Điền giá vốn tại: ' . url('ql', ['e' => 'products', 'thieu' => 'cost']);
        }
        $low = (bool) preg_match('/it nhat|thap nhat|\blo\b/', $n);
        usort($rows, static fn ($a, $b) => $low ? $a['gp'] <=> $b['gp'] : $b['gp'] <=> $a['gp']);
        $l = ['Lãi gộp 30 ngày theo sản phẩm (' . ($low ? 'thấp' : 'cao') . ' nhất trước; doanh thu khách trả − giá vốn, chưa trừ phí sàn và quảng cáo):'];
        foreach (array_slice($rows, 0, 8) as $i => $x) {
            $l[] = ($i + 1) . '. ' . $x['name'] . ': lãi ' . vnd($x['gp']) . ' · ' . $x['qty'] . ' sp · doanh thu ' . vnd($x['rev']) . ($x['rev'] > 0 ? ' · ' . num($x['gp'] / $x['rev'] * 100) . '%' : '');
        }
        if ($miss) {
            $l[] = count($miss) . ' sản phẩm có bán nhưng chưa có giá vốn nên chưa tính (VD: ' . implode(', ', array_slice($miss, 0, 3)) . ').';
        }
        return implode("\n", $l);
    }

    private static function stale(string $n): ?string
    {
        if (!preg_match('/(lau|chua) (chua |khong )?(ai )?(lien he|cham soc|goi|nhan tin|hoi tham)|bo quen|bi quen|lau khong (lien he|goi)/', $n) || !preg_match('/khach|dai ly|npp/', $n) || !Perm::can('customers')) {
            return null;
        }
        $days = preg_match('/\b(30|60|90)\b/', $n, $m) ? (int) $m[1] : 60;
        $r = AiTools::staleCustomers($days);
        self::$used[] = 'stale';
        if (!$r['tong']) {
            return 'Không có khách nào ' . (Perm::isManager() ? '' : 'của anh/chị ') . 'bị bỏ quên quá ' . $r['so_ngay'] . ' ngày. Tốt lắm!';
        }
        $l = [$r['tong'] . ' khách ' . (Perm::isManager() ? '' : 'của anh/chị ') . 'chưa ai liên hệ ≥ ' . $r['so_ngay'] . ' ngày (lâu nhất trước):'];
        foreach ($r['khach'] as $x) {
            $l[] = '• ' . $x['ten'] . ($x['sdt'] ? ' · ' . $x['sdt'] : '') . ' · ' . $x['phu_trach'] . ' · liên hệ cuối: ' . $x['lien_he_cuoi'];
        }
        $l[] = 'Xem đủ danh sách: ' . $r['link'];
        return implode("\n", $l);
    }

    private static function source(string $n): ?string
    {
        if (!preg_match('/nguon khach|khach (moi )?(den |toi )?tu (dau|kenh nao|nguon nao)|kenh nao (mang|ra|co) (nhieu )?khach|nguon nao (hieu qua|nhieu khach|tot)/', $n) || !Perm::can('customers')) {
            return null;
        }
        $days = preg_match('/(\d{1,3}) ngay/', $n, $m) ? (int) $m[1] : (str_contains($n, 'thang nay') ? 30 : 90);
        $r = AiTools::sources($days);
        self::$used[] = 'source';
        if (!$r['khach_moi']) {
            return $r['so_ngay'] . ' ngày qua chưa có khách mới' . (Perm::isManager() ? '' : ' của anh/chị') . '.';
        }
        $l = ['Khách mới ' . $r['so_ngay'] . ' ngày qua theo nguồn (' . $r['khach_moi'] . ' khách):'];
        foreach ($r['nguon'] as $x) {
            $l[] = '• ' . $x['nguon'] . ': ' . $x['khach_moi'] . ' khách, ' . $x['da_mua'] . ' đã mua (' . $x['ty_le_mua'] . '), doanh số ' . $x['doanh_so'];
        }
        if ($r['chua_ghi_nguon']) {
            $l[] = $r['chua_ghi_nguon'] . ' khách chưa ghi nguồn: điền "Nguồn khách" trên hồ sơ để số đủ.';
        }
        $l[] = 'Xem: ' . $r['link'];
        return implode("\n", $l);
    }

    private static function dealOutcome(string $n): ?string
    {
        if (!preg_match('/ty le chot|vi sao (mat|that bai|truot)|ly do (that bai|mat khach|truot)|mat khach vi|ai chot (co hoi|don|hop dong) (gioi|nhieu)|ket qua co hoi/', $n) || !Perm::can('deals')) {
            return null;
        }
        $days = preg_match('/(\d{1,3}) ngay/', $n, $m) ? (int) $m[1] : (str_contains($n, 'thang nay') ? 30 : 90);
        $r = AiTools::dealOutcome($days);
        self::$used[] = 'dealOutcome';
        if (!$r['chot'] && !$r['that_bai']) {
            return $r['so_ngay'] . ' ngày qua chưa có cơ hội nào chuyển "Chốt hợp đồng" hay "Thất bại".';
        }
        $l = ['Kết quả cơ hội ' . $r['so_ngay'] . ' ngày qua: chốt ' . $r['chot'] . ' (' . $r['gia_tri_chot'] . '), thất bại ' . $r['that_bai'] . ' (' . $r['gia_tri_that_bai'] . '), tỷ lệ chốt ' . $r['ty_le_chot'] . '.'];
        if (count($r['theo_nguoi']) > 1) {
            foreach ($r['theo_nguoi'] as $p) {
                $l[] = '• ' . $p['nguoi'] . ': chốt ' . $p['chot'] . ', thất bại ' . $p['that_bai'] . ', tỷ lệ ' . $p['ty_le'] . ', ' . $p['gia_tri_chot'];
            }
        }
        if ($r['ly_do_that_bai']) {
            $l[] = 'Lý do thất bại: ' . implode('; ', array_slice($r['ly_do_that_bai'], 0, 5)) . '.';
        }
        $l[] = 'Xem: ' . $r['link'];
        return implode("\n", $l);
    }

    private static function dataGaps(string $n): ?string
    {
        // Hỏi đúng 1 loại lỗi số liệu => chỉ trả mục đó
        $only = null;
        foreach (['/ton am|am kho/' => 'ton_am', '/thu thua|khach tra thua|tra thua ncc|tra ncc thua/' => 'tra_thua', '/(gia ban|ban) (thap hon|duoi) gia von|san pham (nao )?ban lo/' => 'gia_lo', '/gia si cao hon/' => 'si_cao', '/huy (ma )?(van )?(ghi )?da tra/' => 'huy_da_tra'] as $re => $col) {
            if (preg_match($re, $n)) {
                $only = $col;
                break;
            }
        }
        if ((!$only && !preg_match('/du lieu (nao )?(con )?thieu|thieu (du lieu|thong tin)|ho so (nao )?(con )?thieu|chua dien (du|day du)|nhap sai|du lieu (can )?sua/', $n)) || !Perm::isManager()) {
            return null;
        }
        self::$used[] = 'dataGaps';
        $r = DataQuality::report();
        if ($only) {
            $r = array_values(array_filter($r, static fn ($x) => $x['col'] === $only));
            if (!$r) {
                return 'Không thấy hồ sơ nào bị lỗi này.';
            }
        }
        if (!$r) {
            return 'Dữ liệu chính đã đủ: khách có số điện thoại / tỉnh / nguồn / người phụ trách, sản phẩm đang bán có giá và ảnh, nhân viên có tài khoản.';
        }
        $l = [$only ? 'Cần kiểm tra:' : 'Dữ liệu còn thiếu:'];
        foreach ($r as $x) {
            $l[] = '• ' . $x['label'] . ': ' . $x['n'] . ' / ' . $x['total'] . ' — ' . url('ql', ['e' => $x['e'], 'thieu' => $x['col']]);
        }
        $l[] = 'Xem tất cả: ' . url('du-lieu') . '#du-lieu-thieu';
        return implode("\n", $l);
    }

    /** "ai vượt cảnh báo" / "ai bán dưới giá vốn" (quản lý): các lần bấm Lưu thêm lần nữa trong 7 ngày. */
    private static function skipped(string $n): ?string
    {
        if (!preg_match('/vuot (qua )?canh bao|bo qua canh bao|luu (them|lai) lan nua|ai ban duoi gia von/', $n) || !Perm::isManager()) {
            return null;
        }
        self::$used[] = 'skipped';
        $r = Records::query("SELECT username, entity, record_id, summary, created_at FROM ka_activity WHERE action = 'bo-qua' AND created_at >= ? ORDER BY id DESC LIMIT 15", [date('Y-m-d H:i:s', time() - 7 * 86400)]);
        if (!$r) {
            return '7 ngày qua không ai bấm "Lưu thêm lần nữa" để vượt cảnh báo.';
        }
        $names = Users::names();
        $l = ['Vượt cảnh báo 7 ngày qua (' . count($r) . (count($r) === 15 ? '+' : '') . ' lần):'];
        foreach ($r as $x) {
            $l[] = '• ' . date('H:i d/m', strtotime((string) $x['created_at'])) . ' ' . ($names[$x['username']] ?? $x['username']) . ': ' . preg_replace('/^Vẫn lưu /u', '', (string) $x['summary']);
        }
        $l[] = 'Xem đủ: ' . url('nhat-ky', ['hd' => 'bo-qua']);
        return implode("\n", $l);
    }

    private static function dupes(string $n): ?string
    {
        if (preg_match('/(san pham|sku|ma hang)\b.{0,25}\btrung\b(?! (binh|tam|quoc|thu|thanh))|trung (ma )?sku|(?<!lai )gop (cac )?san pham/', $n) && Perm::isManager() && Perm::can('products')) {
            self::$used[] = 'dupes';
            $g = ProductDedupe::groups(10);
            if (!$g) {
                return 'Không có sản phẩm trùng Mã SKU / SKU TikTok / SKU Shopee.';
            }
            $l = ['Sản phẩm trùng mã (' . count($g) . (count($g) === 10 ? '+' : '') . ' nhóm):'];
            foreach ($g as $x) {
                $l[] = '• ' . implode(' / ', array_slice($x['codes'], 0, 3)) . ': ' . implode(', ', array_map(static fn ($r) => $r['sku'] . ' "' . $r['name'] . '" (' . $r['status'] . ')', $x['rows']));
            }
            $l[] = 'Gộp tại: ' . url('sp-trung');
            return implode("\n", $l);
        }
        if (preg_match('/(nha cung cap|ncc)\b.{0,25}\btrung\b(?! (binh|tam|quoc|thu|thanh))|gop (nha cung cap|ncc)/', $n) && Perm::isManager() && Perm::can('suppliers')) {
            self::$used[] = 'dupes';
            $g = SupplierDedupe::groups(10);
            if (!$g) {
                return 'Không có nhà cung cấp trùng (cùng số điện thoại hoặc cùng tên).';
            }
            $l = ['Nhà cung cấp nghi trùng (' . count($g) . (count($g) === 10 ? '+' : '') . ' nhóm):'];
            foreach ($g as $x) {
                $l[] = '• ' . $x['why'] . ': ' . implode(', ', array_map(static fn ($r) => $r['name'] . ' (' . num((int) $r['pos']) . ' đơn mua)', $x['rows']));
            }
            $l[] = 'Gộp tại: ' . url('ncc-trung');
            return implode("\n", $l);
        }
        if (!preg_match('/khach\b.{0,25}\btrung\b(?! thanh| tam| binh| bay)|trung khach|gop khach|ho so trung/', $n) || !Perm::isManager() || !Perm::can('customers')) {
            return null;
        }
        self::$used[] = 'dupes';
        $g = Dedupe::groups(10);
        if (!$g) {
            return 'Không có khách hàng trùng (cùng số điện thoại hoặc cùng tên).';
        }
        $l = ['Khách hàng nghi trùng (' . count($g) . (count($g) === 10 ? '+' : '') . ' nhóm):'];
        foreach ($g as $x) {
            $l[] = '• ' . $x['why'] . ': ' . implode(', ', array_map(static fn ($r) => $r['name'] . ' (' . num((int) $r['orders']) . ' đơn)', $x['rows']));
        }
        $l[] = 'Gộp tại: ' . url('khach-trung');
        return implode("\n", $l);
    }

    /** (quản lý) "ai chưa nộp báo cáo (hôm nay / hôm qua)" => nhân viên đang làm chưa gửi báo cáo nào trong ngày (trừ người nghỉ phép đã duyệt). */
    private static function missingReports(string $n): ?string
    {
        if (!preg_match('/(ai|nhung ai|ai con) chua (nop|gui|lam|viet) bao cao|chua (nop|gui) bao cao (cuoi ngay|hom nay|hom qua)|thieu bao cao/', $n) || !Perm::isManager()) {
            return null;
        }
        self::$used[] = 'work_reports';
        $day = str_contains($n, 'hom qua') ? date('Y-m-d', strtotime('-1 day')) : date('Y-m-d');
        $sent = array_flip(array_column(Records::query('SELECT DISTINCT created_by FROM ka_work_reports WHERE report_date = ?', [$day]), 'created_by'));
        $off = array_flip(array_column(Leave::between($day, $day, true), 'user'));
        $me = (string) (Perm::me()['username'] ?? '');
        $miss = $done = [];
        foreach (Users::all(true) as $u) {
            if ($u['username'] === $me || ($u['level'] ?? '') === 'admin' || isset($off[$u['username']])) {
                continue;
            }
            if (isset($sent[$u['username']])) {
                $done[] = $u['name'];
            } else {
                $miss[] = $u['name'];
            }
        }
        $lbl = $day === date('Y-m-d') ? 'hôm nay' : 'ngày ' . date('d/m', strtotime($day));
        $link = url('ql', ['e' => 'work_reports']);
        if (!$miss) {
            return ($done ? 'Tất cả ' . count($done) . ' nhân viên đã gửi báo cáo ' . $lbl . '.' : 'Chưa có nhân viên nào để kiểm tra.') . ' Xem tại: ' . $link;
        }
        return 'Chưa gửi báo cáo ' . $lbl . ' (' . count($miss) . '/' . (count($miss) + count($done)) . ' người' . ($off ? ', đã trừ ' . count($off) . ' người nghỉ phép' : '') . "):\n• " . implode("\n• ", $miss)
            . "\nĐã gửi: " . ($done ? implode(', ', $done) : 'chưa ai') . '.'
            . ($day === date('Y-m-d') && (int) date('G') < 17 ? ' (Báo cáo cuối ngày thường gửi sau 17h.)' : '') . "\nXem tại: " . $link;
    }

    /** "vướng mắc nào chưa xử lý" / "đề xuất của nhân viên" (quản lý: tất cả; nhân viên: báo cáo gửi cho mình). */
    private static function reports(string $n): ?string
    {
        if (!preg_match('/vuong mac|de xuat (cua )?(nhan vien|nhan su|anh em)|bao cao (cong viec )?(chua|can) (xu ly|xem|phan hoi)|bao cao (gui|cho) (toi|em|minh)/', $n)) {
            return null;
        }
        self::$used[] = 'work_reports';
        $me = (string) (Perm::me()['username'] ?? '');
        $all = Perm::isManager();
        $r = Records::query("SELECT id, title, kind, created_by, due_date, status, created_at FROM ka_work_reports WHERE status <> 'Đã xử lý'"
            . ($all ? " AND (kind IN ('Vướng mắc cần hỗ trợ', 'Đề xuất') OR receiver = ? OR due_date IS NOT NULL)" : ' AND receiver = ?')
            . ' ORDER BY due_date IS NULL, due_date, created_at LIMIT 15', [$me]);
        if (!$r) {
            return $all ? 'Không có vướng mắc / đề xuất nào đang chờ xử lý.' : 'Không có báo cáo nào gửi anh/chị đang chờ xử lý.';
        }
        $nm = Users::names();
        $l = [($all ? 'Vướng mắc / đề xuất / báo cáo chờ xử lý' : 'Báo cáo gửi anh/chị chờ xử lý') . ' (' . count($r) . (count($r) === 15 ? '+' : '') . '):'];
        foreach ($r as $x) {
            $l[] = '• ' . ($nm[$x['created_by']] ?? $x['created_by']) . ' · ' . $x['kind'] . ': ' . $x['title'] . ' (' . $x['status']
                . ($x['due_date'] ? ', hạn ' . date('d/m', strtotime((string) $x['due_date'])) . ($x['due_date'] < date('Y-m-d') ? ' — QUÁ HẠN' : '') : ', gửi ' . date('d/m', strtotime((string) $x['created_at']))) . ')';
        }
        $l[] = 'Xử lý tại: ' . url('ql', ['e' => 'work_reports']);
        return implode("\n", $l);
    }

    /** "dự án nào trễ / tiến độ dự án / dự án của tôi" => dự án đang mở: tiến độ, hạn, việc trễ. */
    private static function projects(string $n): ?string
    {
        if (!preg_match('/du an (nao |gi )?(dang )?(tre|cham|qua han|sap (toi |den )?han|dang chay|cua (toi|em|minh))|tien do (cac |nhung )?du an|(cac|nhung) du an (dang|chua)|tinh hinh (cac )?du an/', $n)) {
            return null;
        }
        self::$used[] = 'projects';
        $me = (string) (Perm::me()['username'] ?? '');
        $mine = (bool) preg_match('/cua (toi|em|minh)/', $n);
        $d = date('Y-m-d');
        $r = Records::query("SELECT p.id, p.name, p.owner, p.deadline, p.progress, p.status,
                (SELECT COUNT(*) FROM ka_tasks t WHERE t.project_id = p.id AND t.status <> 'Hoàn thành' AND t.deadline < ?) late_tasks
            FROM ka_projects p WHERE p.status NOT IN ('Hoàn thành', 'Tạm dừng')" . ($mine ? ' AND p.owner = ?' : '')
            . ' ORDER BY p.deadline IS NULL, p.deadline LIMIT 15', $mine ? [$d, $me] : [$d]);
        if (!$r) {
            return $mine ? 'Anh/chị không phụ trách dự án nào đang mở.' : 'Không có dự án nào đang mở.';
        }
        $nm = Users::names();
        $l = [($mine ? 'Dự án anh/chị phụ trách' : 'Dự án đang mở') . ' (' . count($r) . (count($r) === 15 ? '+' : '') . '):'];
        foreach ($r as $x) {
            $late = $x['deadline'] && $x['deadline'] < $d;
            $l[] = '• ' . $x['name'] . ' · ' . (int) $x['progress'] . '% · ' . $x['status']
                . ($x['owner'] && !$mine ? ' · ' . ($nm[$x['owner']] ?? $x['owner']) : '')
                . ($x['deadline'] ? ' · hạn ' . date('d/m', strtotime((string) $x['deadline'])) . ($late ? ' — QUÁ HẠN' : '') : '')
                . ((int) $x['late_tasks'] ? ' · ' . (int) $x['late_tasks'] . ' việc trễ' : '');
        }
        $l[] = 'Xem tại: ' . url('du-an');
        return implode("\n", $l);
    }

    /** "chiến dịch nào vượt ngân sách / hiệu quả các chiến dịch" (quyền Marketing) => chiến dịch đang chạy / lên kế hoạch: chi, ngân sách, ROAS, CPA. */
    private static function campaigns(string $n): ?string
    {
        if (!preg_match('/chien dich (marketing |quang cao )?(nao|dang chay|hieu qua|vuot|lo|lai)|(hieu qua|ket qua|tinh hinh|roas) (cac |nhung )?chien dich|(cac|nhung) chien dich (dang|nao)/', $n) || !Perm::can('campaigns')) {
            return null;
        }
        self::$used[] = 'campaigns';
        $r = Records::query("SELECT name, channel, owner, end_date, budget, spend, revenue, orders, status FROM ka_campaigns
            WHERE status IN ('Đang chạy', 'Lên kế hoạch') ORDER BY status = 'Đang chạy' DESC, (budget > 0 AND spend > budget) DESC, end_date IS NULL, end_date LIMIT 15");
        if (!$r) {
            return 'Không có chiến dịch nào đang chạy hoặc lên kế hoạch. Tạo tại: ' . url('ql', ['e' => 'campaigns']);
        }
        $d = date('Y-m-d');
        $nm = Users::names();
        $l = ['Chiến dịch đang chạy / lên kế hoạch (' . count($r) . (count($r) === 15 ? '+' : '') . '):'];
        foreach ($r as $x) {
            $spend = (float) $x['spend'];
            $bud = (float) $x['budget'];
            $l[] = '• ' . $x['name'] . ($x['channel'] ? ' (' . $x['channel'] . ')' : '') . ' · ' . $x['status']
                . ($x['owner'] ? ' · ' . ($nm[$x['owner']] ?? $x['owner']) : '')
                . ' · chi ' . money_short($spend) . ($bud > 0 ? '/' . money_short($bud) . ($spend > $bud ? ' — VƯỢT NGÂN SÁCH' : '') : '')
                . ($spend > 0 && (float) $x['revenue'] > 0 ? ' · ROAS ' . number_format((float) $x['revenue'] / $spend, 1, ',', '.') : '')
                . ($spend > 0 && (int) $x['orders'] > 0 ? ' · CPA ' . money_short($spend / (int) $x['orders']) : '')
                . ($x['end_date'] ? ' · kết thúc ' . date('d/m', strtotime((string) $x['end_date'])) . ($x['status'] === 'Đang chạy' && $x['end_date'] < $d ? ' — ĐÃ QUA NGÀY KẾT THÚC' : '') : '');
        }
        $l[] = 'Xem tại: ' . url('ql', ['e' => 'campaigns']);
        return implode("\n", $l);
    }

    /** "thiết kế nào trễ / yêu cầu thiết kế của tôi" => yêu cầu thiết kế chưa xong (Marketing thấy hết, người khác thấy việc mình làm). */
    private static function design(string $n): ?string
    {
        if (!preg_match('/(yeu cau |viec |ban )?thiet ke (nao|cua (toi|em|minh)|dang|chua|tre|qua han|cho duyet)|(cac|nhung) (yeu cau |ban )?thiet ke/', $n)) {
            return null;
        }
        self::$used[] = 'design_requests';
        $me = (string) (Perm::me()['username'] ?? '');
        $mine = (bool) preg_match('/cua (toi|em|minh)/', $n) || !Perm::can('design_requests');
        $r = Records::query("SELECT id, code, title, assignee, deadline, status, priority FROM ka_design_requests WHERE status NOT IN ('Hoàn thành', 'Huỷ')"
            . ($mine ? ' AND assignee = ?' : '') . " ORDER BY FIELD(status,'Cần chỉnh sửa','Đang làm','Mới','Chờ duyệt'), deadline IS NULL, deadline LIMIT 15", $mine ? [$me] : []);
        if (!$r) {
            return $mine ? 'Anh/chị không có yêu cầu thiết kế nào đang làm.' : 'Không có yêu cầu thiết kế nào đang mở.';
        }
        $d = date('Y-m-d');
        $nm = Users::names();
        $l = [($mine ? 'Yêu cầu thiết kế của anh/chị' : 'Yêu cầu thiết kế đang mở') . ' (' . count($r) . (count($r) === 15 ? '+' : '') . '):'];
        foreach ($r as $x) {
            $l[] = '• ' . ($x['code'] ? $x['code'] . ' ' : '') . $x['title'] . ' · ' . $x['status']
                . (!$mine ? ' · ' . ($x['assignee'] ? ($nm[$x['assignee']] ?? $x['assignee']) : 'chưa giao ai') : '')
                . ($x['deadline'] ? ' · hạn ' . date('d/m', strtotime((string) $x['deadline'])) . ($x['deadline'] < $d ? ' — QUÁ HẠN' : '') : '')
                . ($x['priority'] && $x['priority'] !== 'Bình thường' ? ' · ' . $x['priority'] : '');
        }
        $l[] = 'Xem tại: ' . url('ql', ['e' => 'design_requests']);
        return implode("\n", $l);
    }

    /** "lịch đăng tuần này / nội dung nào chờ duyệt / bài nào chưa đăng" => nội dung chưa đăng: trễ lịch, chờ duyệt, sắp đăng 7 ngày (Marketing thấy hết, người khác thấy bài mình phụ trách). */
    private static function contents(string $n): ?string
    {
        if (!preg_match('/lich dang|(noi dung|bai|video|clip) (nao )?(cho duyet|chua dang|sap dang|tre lich|qua gio dang)|noi dung (nao|cua (toi|em|minh)|dang lam)|(cac|nhung) (noi dung|bai|video) (cho duyet|chua dang|sap dang)/', $n)
            || !Perm::canPage('noi-dung') || preg_match('/\\bla gi\\b|the nao cho|nhu the nao|\\bcach (nao|de|lam)|toi uu|tai sao|vi sao|meo |kinh nghiem|nen (lam|dang) (gi|luc nao)|gio nao/', $n)) {
            return null;
        }
        self::$used[] = 'contents';
        $me = (string) (Perm::me()['username'] ?? '');
        $mine = (bool) preg_match('/cua (toi|em|minh)/', $n) || !Perm::can('contents');
        $now = date('Y-m-d H:i:s');
        $r = Records::query("SELECT id, title, channel, owner, stage, publish_at FROM ka_contents WHERE stage <> 'Đã đăng' AND (stage = 'Chờ duyệt' OR publish_at < ?"
            . ($mine ? ' OR publish_at IS NULL' : '') . ')' . ($mine ? ' AND owner = ?' : '')
            . " ORDER BY publish_at IS NULL, publish_at LIMIT 20", $mine ? [date('Y-m-d H:i:s', time() + 7 * 86400), $me] : [date('Y-m-d H:i:s', time() + 7 * 86400)]);
        if (!$r) {
            return ($mine ? 'Anh/chị không có nội dung nào' : 'Không có nội dung nào') . ' chờ duyệt, trễ lịch hay sắp đăng trong 7 ngày. Xem tại: ' . url('ql', ['e' => 'contents']);
        }
        $nm = Users::names();
        $late = count(array_filter($r, static fn ($x) => $x['publish_at'] && $x['publish_at'] < $now));
        $wait = count(array_filter($r, static fn ($x) => $x['stage'] === 'Chờ duyệt'));
        $l = [($mine ? 'Nội dung của anh/chị chưa đăng' : 'Nội dung chưa đăng cần chú ý') . ' (' . count($r) . (count($r) === 20 ? '+' : '') . '): ' . $late . ' trễ lịch, ' . $wait . ' chờ duyệt.'];
        foreach ($r as $x) {
            $l[] = '• ' . $x['title'] . ' (' . $x['channel'] . ') · ' . $x['stage']
                . (!$mine ? ' · ' . ($x['owner'] ? ($nm[$x['owner']] ?? $x['owner']) : 'chưa giao ai') : '')
                . ($x['publish_at'] ? ' · đăng ' . date('H:i d/m', strtotime((string) $x['publish_at'])) . ($x['publish_at'] < $now ? ' — TRỄ LỊCH' : '') : ' · chưa có lịch');
        }
        $l[] = 'Xem tại: ' . url('ql', ['e' => 'contents']);
        return implode("\n", $l);
    }

    /** "tài sản của tôi / tôi đang giữ tài sản gì" => tài sản mình đang giữ; quản lý Nhân sự: "tài sản nào hỏng / đang sửa / hết bảo hành / chưa thu hồi". */
    private static function assets(string $n): ?string
    {
        if (!preg_match('/tai san (cua (toi|em|minh)|nao|dang|hong|sap het|chua thu hoi|cong ty)|(toi|em|minh) (dang )?giu (nhung )?(tai san|thiet bi|may)|(cac|nhung) tai san/', $n)) {
            return null;
        }
        self::$used[] = 'assets';
        $me = (string) (Perm::me()['username'] ?? '');
        $mine = (bool) preg_match('/cua (toi|em|minh)|(toi|em|minh) (dang )?giu/', $n) || !Perm::can('assets');
        if ($mine) {
            $r = Records::query("SELECT a.code, a.name, a.serial, a.status, a.warranty_until FROM ka_assets a JOIN ka_employees e ON e.id = a.employee_id WHERE e.username = ? AND a.status NOT IN ('Trong kho', 'Thanh lý') ORDER BY a.name", [$me]);
            if (!$r) {
                return 'Anh/chị không đang giữ tài sản công ty nào trong CRM. Nếu đang giữ mà chưa ghi, báo quản lý cập nhật.';
            }
            $l = ['Tài sản anh/chị đang giữ (' . count($r) . '):'];
            foreach ($r as $x) {
                $l[] = '• ' . ($x['code'] ? $x['code'] . ' ' : '') . $x['name'] . ($x['serial'] ? ' · serial ' . $x['serial'] : '') . ' · ' . $x['status'];
            }
            $l[] = 'Hỏng / mất báo quản lý ngay. Nghỉ việc cần bàn giao lại đủ.';
            return implode("\n", $l);
        }
        $d = date('Y-m-d');
        $r = Records::query("SELECT a.code, a.name, a.status, a.warranty_until, e.name emp, e.status est FROM ka_assets a LEFT JOIN ka_employees e ON e.id = a.employee_id
            WHERE a.status IN ('Hỏng', 'Đang sửa') OR (a.status = 'Đang dùng' AND e.status = 'Nghỉ việc') OR (a.status <> 'Thanh lý' AND a.warranty_until BETWEEN ? AND ?)
            ORDER BY FIELD(a.status,'Hỏng','Đang sửa','Đang dùng','Trong kho'), a.name LIMIT 20", [$d, date('Y-m-d', strtotime('+30 days'))]);
        $c = Records::query("SELECT SUM(status = 'Đang dùng') u, SUM(status = 'Trong kho') k, COUNT(*) t FROM ka_assets WHERE status <> 'Thanh lý'")[0] ?? [];
        $l = ['Tài sản công ty: ' . (int) ($c['t'] ?? 0) . ' món (đang dùng ' . (int) ($c['u'] ?? 0) . ', trong kho ' . (int) ($c['k'] ?? 0) . ').'];
        if (!$r) {
            $l[] = 'Không có tài sản hỏng, đang sửa, chưa thu hồi hay sắp hết bảo hành.';
        } else {
            $l[] = 'Cần chú ý (' . count($r) . (count($r) === 20 ? '+' : '') . '):';
            foreach ($r as $x) {
                $l[] = '• ' . ($x['code'] ? $x['code'] . ' ' : '') . $x['name'] . ' · ' . $x['status'] . ($x['emp'] ? ' · ' . $x['emp'] : '')
                    . ($x['est'] === 'Nghỉ việc' && $x['status'] === 'Đang dùng' ? ' — NGƯỜI GIỮ ĐÃ NGHỈ, CHƯA THU HỒI' : '')
                    . ($x['warranty_until'] && $x['warranty_until'] >= $d && $x['warranty_until'] <= date('Y-m-d', strtotime('+30 days')) ? ' · hết bảo hành ' . date('d/m', strtotime((string) $x['warranty_until'])) : '');
            }
        }
        $l[] = 'Xem tại: ' . url('ql', ['e' => 'assets']);
        return implode("\n", $l);
    }

    /** (quyền Nhân sự) "đang tuyển vị trí nào / lịch phỏng vấn / ứng viên nào chưa liên hệ" => vị trí đang tuyển (đã tuyển / cần, hạn) + phỏng vấn 7 ngày tới + ứng viên mới quá 3 ngày. */
    private static function hiring(string $n): ?string
    {
        if (!preg_match('/tuyen dung|dang tuyen|tuyen (vi tri|nguoi|them)|vi tri (nao )?(dang )?tuyen|lich phong van|phong van (hom nay|ngay mai|tuan nay|ai|nao)|ung vien (nao|moi|dang|chua)|(cac|nhung) ung vien/', $n) || preg_match('/\\bla gi\\b|the nao cho|nhu the nao|\\bcach (nao|de|lam)|toi uu|tai sao|vi sao|meo |kinh nghiem|nen (lam|dang) (gi|luc nao)|gio nao/', $n) || !Perm::can('recruitments')) {
            return null;
        }
        self::$used[] = 'recruitments';
        $d = date('Y-m-d');
        $nm = Users::names();
        $r = Records::query("SELECT r.id, r.position, r.quantity, r.hired, r.status, r.deadline, r.owner, (SELECT COUNT(*) FROM ka_candidates c WHERE c.recruitment_id = r.id AND c.stage NOT IN ('Loại', 'Nhận việc')) pipe
            FROM ka_recruitments r WHERE r.status NOT IN ('Đã tuyển đủ', 'Tạm dừng') ORDER BY FIELD(r.status,'Phỏng vấn','Đang nhận hồ sơ','Chờ CEO duyệt'), r.deadline IS NULL, r.deadline LIMIT 15");
        $l = [$r ? 'Vị trí đang tuyển (' . count($r) . '):' : 'Không có vị trí nào đang tuyển.'];
        foreach ($r as $x) {
            $l[] = '• ' . $x['position'] . ' · ' . $x['status'] . ' · đã tuyển ' . (int) $x['hired'] . '/' . max(1, (int) $x['quantity']) . ' · ' . (int) $x['pipe'] . ' ứng viên đang xét'
                . ($x['deadline'] ? ' · hạn ' . date('d/m', strtotime((string) $x['deadline'])) . ($x['deadline'] < $d ? ' — QUÁ HẠN' : '') : '')
                . ($x['owner'] ? ' · ' . ($nm[$x['owner']] ?? $x['owner']) : '');
        }
        $iv = Records::query("SELECT c.name, c.interview_at, c.owner, r.position FROM ka_candidates c LEFT JOIN ka_recruitments r ON r.id = c.recruitment_id
            WHERE c.stage IN ('Mới', 'Đã liên hệ', 'Hẹn phỏng vấn') AND c.interview_at >= ? AND c.interview_at < ? ORDER BY c.interview_at LIMIT 15", [$d, date('Y-m-d', strtotime('+7 days'))]);
        if ($iv) {
            $l[] = 'Lịch phỏng vấn 7 ngày tới (' . count($iv) . '):';
            foreach ($iv as $x) {
                $l[] = '• ' . date('H:i d/m', strtotime((string) $x['interview_at'])) . ' ' . $x['name'] . ($x['position'] ? ' (' . $x['position'] . ')' : '') . ($x['owner'] ? ' · ' . ($nm[$x['owner']] ?? $x['owner']) : '');
            }
        }
        $fresh = (int) Records::scalar("SELECT COUNT(*) FROM ka_candidates WHERE stage = 'Mới' AND created_at < ?", [date('Y-m-d H:i:s', time() - 3 * 86400)]);
        if ($fresh) {
            $l[] = num($fresh) . ' ứng viên mới hơn 3 ngày chưa liên hệ: gọi sớm kẻo mất người.';
        }
        $l[] = 'Xem tại: ' . url('nhan-su');
        return implode("\n", $l);
    }

    /** "sđt / số điện thoại / email / zalo của <tên>" => tìm trong Danh bạ đối tác, đồng nghiệp đang làm, nhà cung cấp (nếu có quyền Kho). */
    private static function phone(string $n, string $q = ''): ?string
    {
        if (!preg_match('/(?:^|\b)(?:(?:sdt|so dien thoai|so dt|thong tin lien he|cach lien he)(?: cua| la| voi)?|(?:dien thoai|email|zalo|mail) cua) (.+)$/', $n, $m)) {
            return null;
        }
        $name = trim((string) preg_replace('/ (la gi|la bao nhieu|bao nhieu|la so nao|so nao|nhi|nhe|vay|a|the nao|o dau)$/', '', $m[1]));
        $name = trim((string) preg_replace('/^(cua |la |voi )?(anh|chi|em|co|chu|ban|ong|ba|bac|a|c|e|sep|nha cung cap|ncc|cong ty|doi tac|khach) /', '', $name . ' '));
        if (mb_strlen($name) < 2 || preg_match('/^(toi|minh|em|cong ty|shop|ho tro|cskh)$/', $name)) {
            return null;
        }
        // lấy lại đúng chữ có dấu từ câu gốc (giữ "đ") để tìm trong CSDL
        $want = explode(' ', $name);
        $orig = array_values(array_filter(preg_split('/\s+/u', $q !== '' ? $q : $name) ?: [], static fn ($w) => in_array(preg_replace('/[^a-z0-9]/', '', self::plain($w)), $want, true)));
        $kw = $orig ? implode(' ', array_map(static fn ($w) => trim($w, " ,.?!:;"), $orig)) : $name;
        $like = '%' . $kw . '%';
        $rows = [];
        if (Perm::can('contacts')) {
            foreach (Records::query("SELECT name, company, position, phone, email FROM ka_contacts WHERE name LIKE ? OR company LIKE ? ORDER BY name LIMIT 8", [$like, $like]) as $x) {
                $rows[] = '• ' . $x['name'] . ($x['position'] ? ' (' . $x['position'] . ')' : '') . ($x['company'] ? ' · ' . $x['company'] : '') . ' · Danh bạ đối tác';
                $rows[count($rows) - 1] .= ($x['phone'] ? ' · ' . $x['phone'] : '') . ($x['email'] ? ' · ' . $x['email'] : '');
            }
        }
        foreach (Records::query("SELECT name, position, phone, email FROM ka_employees WHERE name LIKE ? AND COALESCE(status, '') <> 'Nghỉ việc' ORDER BY name LIMIT 8", [$like]) as $x) {
            $rows[] = '• ' . $x['name'] . ($x['position'] ? ' (' . $x['position'] . ')' : '') . ' · đồng nghiệp' . ($x['phone'] ? ' · ' . $x['phone'] : ' · chưa có số') . ($x['email'] ? ' · ' . $x['email'] : '');
        }
        if (Perm::can('suppliers')) {
            foreach (Records::query('SELECT name, contact, phone FROM ka_suppliers WHERE name LIKE ? OR contact LIKE ? ORDER BY name LIMIT 5', [$like, $like]) as $x) {
                $rows[] = '• ' . $x['name'] . ($x['contact'] ? ' (liên hệ: ' . $x['contact'] . ')' : '') . ' · nhà cung cấp' . ($x['phone'] ? ' · ' . $x['phone'] : '');
            }
        }
        self::$used[] = 'contacts';
        if (!$rows) {
            return 'Không tìm thấy "' . $kw . '" trong Danh bạ đối tác, hồ sơ nhân sự' . (Perm::can('suppliers') ? ', nhà cung cấp' : '') . '. Thêm liên hệ tại: ' . url('danh-ba');
        }
        return 'Liên hệ khớp "' . $kw . '":' . "\n" . implode("\n", array_slice($rows, 0, 12));
    }

    /** "sinh nhật tuần này / sắp tới / ai sinh nhật" => đồng nghiệp sinh nhật 30 ngày tới + khách hàng sinh nhật 7 ngày tới (quyền Kinh doanh; nhân viên thấy khách mình phụ trách). */
    private static function birthdays(string $n): ?string
    {
        if (!preg_match('/sinh nhat (ai|nao|tuan|thang|sap|hom nay|ngay mai|cua (nhan vien|khach|dong nghiep))|ai (co )?sinh nhat|(khach|nhan vien|dong nghiep) (nao )?(sap )?sinh nhat/', $n)) {
            return null;
        }
        self::$used[] = 'employees';
        $t0 = strtotime('today');
        $staff = [];
        foreach (Records::query("SELECT name, position, birthday FROM ka_employees WHERE birthday IS NOT NULL AND (status IS NULL OR status <> 'Nghỉ việc')") as $e) {
            $b = strtotime((string) $e['birthday']);
            if (!$b) {
                continue;
            }
            foreach ([(int) date('Y', $t0), (int) date('Y', $t0) + 1] as $y) {
                $dd = ((int) date('n', $b) === 2 && (int) date('j', $b) === 29 && !checkdate(2, 29, $y)) ? 28 : (int) date('j', $b);
                $in = (int) round((mktime(0, 0, 0, (int) date('n', $b), $dd, $y) - $t0) / 86400);
                if ($in >= 0) {
                    if ($in <= 30) {
                        $staff[] = ['in' => $in, 'name' => $e['name'], 'position' => $e['position']];
                    }
                    break;
                }
            }
        }
        usort($staff, static fn ($a, $b) => [$a['in'], $a['name']] <=> [$b['in'], $b['name']]);
        $l = [$staff ? 'Đồng nghiệp sinh nhật 30 ngày tới (' . count($staff) . '):' : 'Không có đồng nghiệp nào sinh nhật trong 30 ngày tới (hoặc hồ sơ chưa nhập ngày sinh).'];
        foreach (array_slice($staff, 0, 15) as $x) {
            $l[] = '• ' . Birthdays::when($x) . ': ' . $x['name'] . ($x['position'] ? ' (' . $x['position'] . ')' : '');
        }
        if (Perm::can('customers')) {
            self::$used[] = 'customers';
            $mine = !Perm::isManager();
            $cs = Birthdays::customers($mine ? (string) (Perm::me()['username'] ?? '') : null, 7);
            $nm = Users::names();
            $l[] = $cs ? ($mine ? 'Khách của anh/chị' : 'Khách hàng') . ' sinh nhật 7 ngày tới (' . count($cs) . '): gửi lời chúc / mã quà để giữ khách.' : 'Không có khách ' . ($mine ? 'của anh/chị ' : '') . 'sinh nhật trong 7 ngày tới.';
            foreach (array_slice($cs, 0, 15) as $c) {
                $l[] = '• ' . Birthdays::when($c) . ': ' . $c['name'] . ($c['phone'] ? ' · ' . $c['phone'] : '') . ($c['kind'] ? ' · ' . $c['kind'] : '')
                    . (!$mine && $c['owner'] ? ' · ' . ($nm[$c['owner']] ?? $c['owner']) : '');
            }
        }
        return implode("\n", $l);
    }

    /** "tôi còn mấy ngày phép" => phép năm của mình; quản lý / Nhân sự: "ai nghỉ phép tuần này / lịch nghỉ phép" => đơn nghỉ 7 ngày tới. */
    private static function leave(string $n): ?string
    {
        $own = (bool) preg_match('/(con|het) (bao nhieu|may|bn) (ngay )?phep|phep (nam )?(cua (toi|em|minh) )?con (bao nhieu|may|lai)|so ngay phep|ngay phep con/', $n);
        $list = !$own && preg_match('/(ai|nhung ai|ai dang) nghi phep|lich nghi phep|nghi phep (hom nay|ngay mai|tuan nay|tuan sau|sap toi)|don nghi phep (nao|dang)|(hom nay|ngay mai|tuan nay) ai nghi(?! viec)|ai (dang |se )?nghi (hom nay|ngay mai|tuan nay)/', $n);
        if (!$own && !$list) {
            return null;
        }
        self::$used[] = 'approvals';
        if ($own) {
            $b = Leave::balance((string) (Perm::me()['username'] ?? ''));
            $f = static fn (float $x): string => rtrim(rtrim(number_format($x, 1, ',', '.'), '0'), ',');
            return 'Phép năm ' . date('Y') . ' của anh/chị: còn ' . $f($b['left']) . '/' . $f($b['quota']) . ' ngày (đã nghỉ ' . $f($b['used']) . ' ngày'
                . ($b['pending'] > 0 ? ', đang chờ duyệt ' . $f($b['pending']) . ' ngày' : '') . '). Xin nghỉ tại: ' . url('phe-duyet');
        }
        if (!Perm::isManager() && !Perm::can('employees')) {
            return null;
        }
        $d = date('Y-m-d');
        $r = Leave::between($d, date('Y-m-d', strtotime('+7 days')));
        if (!$r) {
            return 'Không có ai nghỉ phép trong 7 ngày tới.';
        }
        $l = ['Nghỉ phép 7 ngày tới (' . count($r) . ' đơn):'];
        foreach ($r as $x) {
            $l[] = '• ' . $x['name'] . ': ' . date('d/m', strtotime($x['from'])) . ($x['to'] !== $x['from'] ? '–' . date('d/m', strtotime($x['to'])) : '')
                . ' (' . rtrim(rtrim(number_format($x['days'], 1, ',', '.'), '0'), ',') . ' ngày)' . ($x['from'] <= $d && $x['to'] >= $d ? ' — ĐANG NGHỈ' : '')
                . ($x['status'] !== 'Đã duyệt' ? ' · ' . $x['status'] : '');
        }
        return implode("\n", $l);
    }

    /** (quyền Nhân sự) "hợp đồng nào sắp hết hạn / ai sắp hết thử việc / thâm niên" => mốc nhân sự 30 ngày tới. */
    private static function staffDates(string $n): ?string
    {
        if (!preg_match('/hop dong (lao dong )?(nao )?(sap |da )?het|het han hop dong|(sap|da) het (han )?hop dong|(het|xong|qua) thu viec|thu viec (nao|den|sap|xong)|dang thu viec|tham nien|ky niem (ngay )?vao lam/', $n) || !Perm::can('employees')) {
            return null;
        }
        self::$used[] = 'employees';
        $when = static fn (int $in, string $ymd): string => $in < 0 ? 'đã quá ' . -$in . ' ngày (' . date('d/m', strtotime($ymd)) . ')' : ($in === 0 ? 'hôm nay' : 'còn ' . $in . ' ngày (' . date('d/m', strtotime($ymd)) . ')');
        $l = [];
        $c = StaffDates::contracts(30);
        $l[] = $c ? 'Hợp đồng lao động sắp / đã hết hạn (' . count($c) . '):' : 'Không có hợp đồng lao động nào hết hạn trong 30 ngày tới.';
        foreach ($c as $x) {
            $l[] = '• ' . $x['name'] . ($x['position'] ? ' (' . $x['position'] . ')' : '') . ' · ' . $x['type'] . ' · ' . $when($x['in'], $x['end']);
        }
        $p = StaffDates::probation(14);
        $l[] = $p ? 'Sắp / đã hết thử việc (' . count($p) . '): đánh giá để ký hợp đồng chính thức.' : 'Không có ai hết thử việc trong 14 ngày tới.';
        foreach ($p as $x) {
            $l[] = '• ' . $x['name'] . ($x['position'] ? ' (' . $x['position'] . ')' : '') . ' · ' . $when($x['in'], $x['end']);
        }
        $a = StaffDates::anniversaries(30);
        if ($a) {
            $l[] = 'Tròn năm làm việc 30 ngày tới:';
            foreach ($a as $x) {
                $l[] = '• ' . $x['name'] . ' · ' . $x['years'] . ' năm · ' . date('d/m', strtotime($x['date']));
            }
        }
        $l[] = 'Xem tại: ' . url('nhan-su');
        return implode("\n", $l);
    }

    /** "KPI của tôi" => KPI tháng này của mình (cá nhân + phòng); quyền Nhân sự: "KPI tháng này / KPI nào chậm" => cả công ty, chậm nhất lên đầu. */
    private static function kpi(string $n): ?string
    {
        if (!preg_match('/\bkpi\b/', $n) || preg_match('/\\bla gi\\b|the nao cho|nhu the nao|\\bcach (nao|de|lam)|toi uu|tai sao|vi sao|meo |kinh nghiem|nen (lam|dang) (gi|luc nao)|gio nao/', $n)) {
            return null;
        }
        self::$used[] = 'kpis';
        $me = (string) (Perm::me()['username'] ?? '');
        $mine = (bool) preg_match('/cua (toi|em|minh)|toi dat|em dat/', $n) || !Perm::can('kpis');
        $sql = 'SELECT k.*, e.name emp, e.username, d.name dept FROM ka_kpis k LEFT JOIN ka_employees e ON e.id = k.employee_id LEFT JOIN ka_departments d ON d.id = k.department_id WHERE k.period = ?';
        $args = [date('Y-m')];
        if ($mine) {
            $sql .= ' AND (e.username = ? OR (k.employee_id IS NULL AND k.department_id = (SELECT department_id FROM users WHERE username = ?)))';
            array_push($args, $me, $me);
        }
        $rows = [];
        foreach (Records::query($sql, $args) as $k) {
            $rows[] = $k + ['pace' => KpiAuto::pace($k)];
        }
        if (!$rows) {
            return ($mine ? 'Anh/chị chưa được giao KPI' : 'Chưa có KPI nào') . ' cho tháng ' . date('m/Y') . '.' . ($mine ? '' : ' Giao KPI tại: ' . url('ql', ['e' => 'kpis']));
        }
        usort($rows, static fn ($a, $b) => ($a['pace']['forecast'] ?? 999) <=> ($b['pace']['forecast'] ?? 999));
        $st = ['done' => 'ĐÃ ĐẠT', 'ok' => 'kịp', 'warn' => 'hơi chậm', 'bad' => 'CHẬM', 'early' => 'mới đầu tháng'];
        $f = [KpiAuto::class, 'fmt'];
        $l = [($mine ? 'KPI tháng ' . date('m/Y') . ' của anh/chị' : 'KPI tháng ' . date('m/Y')) . ' (' . count($rows) . '):'];
        foreach (array_slice($rows, 0, 20) as $k) {
            $p = $k['pace'];
            $u = trim((string) ($k['unit'] ?? ''));
            $l[] = '• ' . (!$mine || !$k['employee_id'] ? ($k['emp'] ?: ($k['dept'] ?: 'Công ty')) . ' – ' : '') . $k['metric'] . ': ' . RevLock::goal($k, $f((float) $k['actual']) . '/' . $f((float) $k['target'])) . ($u ? ' ' . $u : '')
                . ($p ? ' = ' . $f($p['rate']) . '% · dự báo ' . $f($p['forecast']) . '% · ' . $st[$p['state']] . ($p['state'] !== 'done' && $p['left'] > 0 && in_array($p['state'], ['warn', 'bad'], true) ? ' · cần ~' . RevLock::goal($k, $f($p['per_day'])) . ($u ? ' ' . $u : '') . '/ngày' : '') : '');
        }
        $l[] = 'Xem tại: ' . ($mine ? url('ho-so', ['u' => $me]) : url('ql', ['e' => 'kpis']));
        return implode("\n", $l);
    }

    /** "KA AI hỏi được gì / em làm được gì" => câu hỏi mẫu theo đúng quyền của người hỏi. */
    private static function help(string $n): ?string
    {
        if (!preg_match('/(hoi duoc|tra loi duoc) (nhung )?(gi|cau gi|cau hoi gi)|(ban|em|ka ai) (co the )?(lam|giup|hoi) (duoc )?(nhung )?(gi|viec gi)|huong dan (hoi|dung) ka ai|cach hoi ka ai/', $n)) {
            return null;
        }
        $mgr = Perm::isManager();
        $g = [];
        $g['Việc của tôi'] = ['Việc của tôi hôm nay?', 'Có gì cần tôi phê duyệt?', 'Lịch của tôi hôm nay', 'Tôi còn mấy ngày phép?', 'KPI của tôi', 'Tài sản của tôi', 'Sđt của chị Thu'];
        if ($mgr) {
            $g['Quản lý'] = ['Hôm nay có gì cần xử lý?', 'Việc nào quá hạn?', 'Doanh thu hôm nay thế nào?', 'Ai nghỉ phép tuần này?', 'Sinh nhật tuần này'];
        }
        if (Perm::can('orders')) {
            $g['Kinh doanh'] = ['Doanh số của tôi tháng này?', 'Khách nào đang nợ quá hạn?', 'Khách nào lâu chưa liên hệ?', 'Đang có khuyến mãi gì?', 'Đơn nào chưa giao?'];
        }
        if (Perm::can('products')) {
            $g['Kho'] = ['Sản phẩm nào sắp hết hàng?', 'Nhà cung cấp nào hay giao trễ?', 'Hàng nào sắp về?'];
        }
        if (Perm::can('contents')) {
            $g['Marketing'] = ['Lịch đăng tuần này', 'Nội dung nào chờ duyệt?', 'Chiến dịch nào vượt ngân sách?', 'Thiết kế nào trễ?', 'Hiệu quả KOL tháng này'];
        }
        if (Perm::can('employees')) {
            $g['Nhân sự'] = ['Đang tuyển vị trí nào?', 'Hợp đồng nào sắp hết hạn?', 'KPI tháng này', 'Tài sản nào đang hỏng?', 'Hôm nay ai đi trễ?'];
        }
        if (Perm::can('tq-tai-chinh') && Perm::isManager()) {
            $g['Tài chính'] = ['Thu chi tháng này', 'Chi nhiều nhất vào đâu tháng này?'];
        }
        if (Perm::canPage('cskh')) {
            $g['CSKH'] = ['Khiếu nại nào chưa xử lý?', 'Yêu cầu hỗ trợ nào chưa xử lý?'];
        }
        if (Perm::can('goals')) {
            $g['Chiến lược'] = ['Tiến độ các dự án', 'Mục tiêu chiến lược đạt bao nhiêu?'];
        }
        $l = ['KA AI tra số liệu thật trong CRM theo đúng quyền của anh/chị. Một số câu hỏi mẫu:'];
        foreach ($g as $k => $qs) {
            $l[] = $k . ': ' . implode(' · ', array_map(static fn ($x) => '"' . $x . '"', $qs));
        }
        $l[] = 'Ngoài ra có thể nhờ đặt lịch họp, giao việc, soạn nội dung, hoặc hỏi quy trình trong Kho tri thức.';
        return implode("\n", $l);
    }

    /** (quyền Kinh doanh) "đơn nào chưa giao / đơn trễ hẹn giao / đơn đang giao" => đơn nội bộ chưa giao xong (quản lý thấy hết, nhân viên thấy đơn mình bán), trễ hẹn lên đầu. */
    private static function pendingOrders(string $n): ?string
    {
        if (!preg_match('/don (hang )?(nao )?(chua giao|dang giao|chua xac nhan|tre hen|qua hen|cham giao|giao tre|chua xu ly)|(cac|nhung) don (hang )?(chua giao|dang giao|tre)/', $n) || !Perm::can('orders')) {
            return null;
        }
        self::$used[] = 'orders';
        $me = (string) (Perm::me()['username'] ?? '');
        $mine = (bool) preg_match('/cua (toi|em|minh)/', $n) || !Perm::isManager();
        $d = date('Y-m-d');
        $r = Records::query("SELECT o.code, o.status, o.order_date, o.delivery_date, o.total, o.owner, o.carrier, c.name cust FROM ka_orders o LEFT JOIN ka_customers c ON c.id = o.customer_id
            WHERE o.status IN ('Mới', 'Đã xác nhận', 'Đang giao')" . ($mine ? ' AND o.owner = ?' : '') . "
            ORDER BY (o.delivery_date IS NOT NULL AND o.delivery_date < ?) DESC, o.delivery_date IS NULL, o.delivery_date, o.order_date LIMIT 20", $mine ? [$me, $d] : [$d]);
        if (!$r) {
            return ($mine ? 'Anh/chị không có đơn nào' : 'Không có đơn nào') . ' đang chờ giao. Xem tại: ' . url('ql', ['e' => 'orders']);
        }
        $nm = Users::names();
        $late = count(array_filter($r, static fn ($x) => $x['delivery_date'] && $x['delivery_date'] < $d));
        $l = [($mine ? 'Đơn của anh/chị chưa giao xong' : 'Đơn chưa giao xong') . ' (' . count($r) . (count($r) === 20 ? '+' : '') . ')' . ($late ? ', ' . $late . ' đơn TRỄ HẸN' : '') . ':'];
        foreach ($r as $x) {
            $l[] = '• ' . $x['code'] . ($x['cust'] ? ' · ' . $x['cust'] : '') . ' · ' . $x['status'] . ' · ' . money_short((float) $x['total'])
                . ($x['carrier'] ? ' · ' . $x['carrier'] : '')
                . ($x['delivery_date'] ? ' · hẹn ' . date('d/m', strtotime((string) $x['delivery_date'])) . ($x['delivery_date'] < $d ? ' — TRỄ HẸN' : ($x['delivery_date'] === $d ? ' — HÔM NAY' : '')) : ' · đặt ' . date('d/m', strtotime((string) $x['order_date'])))
                . (!$mine && $x['owner'] ? ' · ' . ($nm[$x['owner']] ?? $x['owner']) : '');
        }
        $l[] = 'Xem tại: ' . url('ql', ['e' => 'orders']);
        return implode("\n", $l);
    }

    /** (Tài chính, quản lý / CFO) "thu chi tháng này / tồn quỹ / số dư ngân hàng / chi nhiều nhất vào đâu" => số dư từng tài khoản + thu chi kỳ + khoản chi lớn nhất + khoản tăng bất thường (tháng này). */
    private static function cashflow(string $n): ?string
    {
        if (!preg_match('/thu chi|so quy|ton quy|quy tien|so du (tai khoan|ngan hang|tien mat|quy|vi)|tien mat con|(con|co) bao nhieu tien|chi (phi )?(nhieu nhat|vao dau|cho gi|lon nhat)|khoan chi|chi tieu (thang|tuan|nam|hom)|tong chi (thang|tuan|nam|hom)/', $n)
            || preg_match('/quang cao|\bads\b|\broas\b/', $n) || !Perm::can('tq-tai-chinh') || (!Perm::isManager() && !CashBook::canSet())) {
            return null;
        }
        self::$used[] = 'transactions';
        [$from, $to, $label] = self::period($n) ?? [date('Y-m-01'), date('Y-m-d'), 'tháng này'];
        $l = ['Số dư hiện tại:'];
        $ops = CashBook::openings();
        foreach (CashBook::balances() as $b) {
            $l[] = '• ' . $b['acc'] . ': ' . ($b['set'] ? vnd($b['balance']) : 'chưa khai số dư đầu (tạm tính ' . vnd($b['balance']) . ')');
        }
        $t = Records::query("SELECT COALESCE(SUM(CASE WHEN kind = 'Thu' THEN amount END), 0) thu, COALESCE(SUM(CASE WHEN kind = 'Chi' THEN amount END), 0) chi
            FROM ka_transactions WHERE status = 'Đã ghi sổ' AND tx_date BETWEEN ? AND ?", [$from, $to])[0] ?? [];
        $thu = (float) ($t['thu'] ?? 0);
        $chi = (float) ($t['chi'] ?? 0);
        $l[] = 'Thu chi ' . $label . ': thu ' . vnd($thu) . ', chi ' . vnd($chi) . ', ' . ($thu >= $chi ? 'dư ' . vnd($thu - $chi) : 'ÂM ' . vnd($chi - $thu)) . '.';
        $top = Records::query("SELECT category, SUM(amount) s, COUNT(*) c FROM ka_transactions WHERE status = 'Đã ghi sổ' AND kind = 'Chi' AND tx_date BETWEEN ? AND ? GROUP BY category ORDER BY s DESC LIMIT 5", [$from, $to]);
        if ($top) {
            $l[] = 'Chi nhiều nhất:';
            foreach ($top as $x) {
                $l[] = '• ' . ($x['category'] ?: 'Khác') . ': ' . vnd((float) $x['s']) . ' (' . (int) $x['c'] . ' phiếu' . ($chi > 0 ? ', ' . round(100 * (float) $x['s'] / $chi) . '%' : '') . ')';
            }
        }
        if ($from === date('Y-m-01')) {
            $sp = array_values(array_filter(Budget::status()['rows'], static fn ($r) => $r['spike'] !== null));
            if ($sp) {
                $l[] = 'Tăng bất thường so với trung bình 3 tháng trước:';
                foreach (array_slice($sp, 0, 5) as $r) {
                    $l[] = '• ' . $r['cat'] . ': ' . vnd($r['spent']) . ' (TB ' . vnd($r['avg3']) . '/tháng, +' . num($r['spike']) . '%)';
                }
            }
        }
        $p = Records::query("SELECT COUNT(*) c, COALESCE(SUM(amount), 0) s FROM ka_transactions WHERE status = 'Chờ duyệt' AND kind = 'Chi'")[0] ?? [];
        if ((int) ($p['c'] ?? 0)) {
            $l[] = (int) $p['c'] . ' phiếu chi đang chờ duyệt, tổng ' . vnd((float) $p['s']) . '.';
        }
        if (count($ops) < count(CashBook::ACCOUNTS)) {
            $l[] = 'Khai số dư đầu cho tài khoản còn thiếu ở Tài chính › Sổ quỹ để số dư chính xác.';
        }
        return implode("\n", $l);
    }

    /** (quản lý) "việc nào quá hạn / ai trễ việc nhiều nhất / việc của phòng X / việc của <tên>" => việc đang mở theo phòng / người, quá hạn lên đầu + xếp hạng người trễ. */
    private static function teamTasks(string $n): ?string
    {
        if (!Perm::isManager() || !preg_match('/viec (nao )?(qua han|tre han|bi tre)|(ai|nguoi nao|nhan vien nao) (tre|cham|nhieu) viec|tre viec|(cong )?viec cua (phong|bo phan|team|nhom|ca cong ty|moi nguoi|nhan vien)|tien do cong viec|(cong )?viec cua [a-z]{2,}/', $n)
            || preg_match('/viec cua (toi|em|minh|anh|chi)\b(?! [a-z])/', $n)) {
            return null;
        }
        $where = "t.status NOT IN ('Hoàn thành', 'Tạm dừng')";
        $args = [];
        $scope = 'cả công ty';
        foreach (Records::query('SELECT id, name FROM ka_departments ORDER BY CHAR_LENGTH(name) DESC') as $d) {
            if (($p = self::plain((string) $d['name'])) !== '' && str_contains($n, $p)) {
                $where .= ' AND t.department_id = ?';
                $args[] = (int) $d['id'];
                $scope = 'phòng ' . $d['name'];
                break;
            }
        }
        $nm = Users::names();
        if ($scope === 'cả công ty' && preg_match('/viec cua (.+)$/', $n, $m)) {
            $who = trim((string) preg_replace('/^(anh|chi|em|ban|co|chu|a|c|e) /', '', trim((string) preg_replace('/ (hom nay|ngay mai|tuan nay|thang nay|dang lam|con lai|the nao|ra sao|nhu nao)$/', '', trim($m[1]))) . ' '));
            $hit = null;
            foreach ($nm as $u => $name) {
                $pn = self::plain((string) $name);
                if ($who !== '' && ($pn === $who || str_ends_with($pn, ' ' . $who) || str_starts_with($who, $pn))) {
                    $hit = $u;
                    break;
                }
            }
            if ($hit === null) {
                return preg_match('/^(phong|bo phan|team|nhom) /', $who . ' ') ? 'Không tìm thấy phòng "' . preg_replace('/^(phong|bo phan|team|nhom) /', '', $who) . '". Các phòng hiện có: ' . implode(', ', array_column(Records::query('SELECT name FROM ka_departments ORDER BY name'), 'name')) . '.' : null;
            }
            $where .= ' AND t.assignee = ?';
            $args[] = $hit;
            $scope = $nm[$hit];
        }
        self::$used[] = 'tasks';
        $now = date('Y-m-d H:i:s');
        $r = Records::query("SELECT t.title, t.assignee, t.deadline, t.status, t.priority FROM ka_tasks t WHERE $where ORDER BY (t.deadline IS NOT NULL AND t.deadline < ?) DESC, t.deadline IS NULL, t.deadline LIMIT 15", [...$args, $now]);
        $c = Records::query("SELECT COUNT(*) n, SUM(t.deadline IS NOT NULL AND t.deadline < ?) late FROM ka_tasks t WHERE $where", [$now, ...$args])[0] ?? [];
        if (!$r) {
            return 'Không có việc nào đang mở (' . $scope . ').';
        }
        $l = ['Việc đang mở (' . $scope . '): ' . (int) $c['n'] . ' việc, ' . (int) $c['late'] . ' QUÁ HẠN.'];
        foreach ($r as $x) {
            $l[] = '• ' . $x['title'] . ' · ' . ($x['assignee'] ? ($nm[$x['assignee']] ?? $x['assignee']) : 'chưa giao ai') . ' · ' . $x['status']
                . ($x['deadline'] ? ' · hạn ' . date('H:i d/m', strtotime((string) $x['deadline'])) . ($x['deadline'] < $now ? ' — QUÁ HẠN' : '') : '')
                . (in_array($x['priority'], ['Cao', 'Khẩn cấp'], true) ? ' · ' . $x['priority'] : '');
        }
        $rank = Records::query("SELECT t.assignee, COUNT(*) late FROM ka_tasks t WHERE $where AND t.deadline < ? AND t.assignee IS NOT NULL AND t.assignee <> '' GROUP BY t.assignee ORDER BY late DESC LIMIT 5", [...$args, $now]);
        if (count($rank) > 1) {
            $l[] = 'Trễ nhiều nhất: ' . implode(', ', array_map(static fn ($x) => ($nm[$x['assignee']] ?? $x['assignee']) . ' ' . (int) $x['late'], $rank)) . '.';
        }
        $l[] = 'Xem tại: ' . url('ql', ['e' => 'tasks']);
        return implode("\n", $l);
    }

    /** (quyền Kho) "đơn mua nào chưa nhận / hàng nào sắp về / đơn NCC trễ hẹn" => đơn mua Đã đặt chưa nhận, trễ hẹn lên đầu. */
    private static function incoming(string $n): ?string
    {
        if (!preg_match('/don mua (hang |ncc )?(nao )?(chua (nhan|ve|giao)|tre|dang cho|sap ve)|hang (nao )?(sap ve|chua ve|dang ve)|bao gio hang ve|ncc (nao )?(giao tre|tre hen|chua giao)|nhap hang (nao )?(chua ve|dang cho)/', $n) || !Perm::can('purchase_orders')) {
            return null;
        }
        self::$used[] = 'purchase_orders';
        $d = date('Y-m-d');
        $r = Records::query("SELECT p.code, p.order_date, p.expected_date, p.total, p.owner, p.items, s.name sup
            FROM ka_purchase_orders p LEFT JOIN ka_suppliers s ON s.id = p.supplier_id WHERE p.status = 'Đã đặt'
            ORDER BY (p.expected_date IS NOT NULL AND p.expected_date < ?) DESC, p.expected_date IS NULL, p.expected_date LIMIT 15", [$d]);
        if (!$r) {
            return 'Không có đơn mua hàng nào đang chờ nhận. Xem tại: ' . url('ql', ['e' => 'purchase_orders']);
        }
        $late = count(array_filter($r, static fn ($x) => $x['expected_date'] && $x['expected_date'] < $d));
        $l = ['Đơn mua đang chờ nhận hàng (' . count($r) . (count($r) === 15 ? '+' : '') . ')' . ($late ? ', ' . $late . ' đơn TRỄ HẸN — gọi NCC hỏi ngày giao' : '') . ':'];
        foreach ($r as $x) {
            $l[] = '• ' . $x['code'] . ($x['sup'] ? ' · ' . $x['sup'] : '') . ' · ' . money_short((float) $x['total'])
                . (($it = array_filter(array_map(static fn ($i) => is_array($i) && !empty($i['name']) ? (string) $i['name'] . (!empty($i['qty']) ? ' ×' . num((float) $i['qty']) : '') : null, (array) json_decode((string) $x['items'], true)))) ? ' · ' . mb_strimwidth(implode(', ', $it), 0, 70, '…') : '')
                . ($x['expected_date'] ? ' · hẹn ' . date('d/m', strtotime((string) $x['expected_date'])) . ($x['expected_date'] < $d ? ' — TRỄ HẸN' : ($x['expected_date'] === $d ? ' — HÔM NAY' : '')) : ' · đặt ' . date('d/m', strtotime((string) $x['order_date'])) . ', chưa có ngày hẹn');
        }
        $l[] = 'Nhận hàng xong chuyển "Đã nhận" để tự nhập kho. Xem tại: ' . url('ql', ['e' => 'purchase_orders']);
        return implode("\n", $l);
    }

    /** "mục tiêu chiến lược / mục tiêu năm đạt bao nhiêu" (quyền Chiến lược) => mục tiêu đang theo dõi: hiện đạt / chỉ tiêu, hạn. */
    private static function goals(string $n): ?string
    {
        if (!preg_match('/muc tieu (chien luoc|nam|quy|cong ty|nao|dang|dat|cham)|(cac|nhung|tien do|tinh hinh) muc tieu|\bokr\b/', $n) || !Perm::can('goals')) {
            return null;
        }
        self::$used[] = 'goals';
        $r = Records::query("SELECT name, period, owner, metric, target, current, deadline, status FROM ka_goals WHERE status NOT IN ('Hoàn thành', 'Tạm dừng') ORDER BY deadline IS NULL, deadline LIMIT 15");
        if (!$r) {
            return 'Chưa có mục tiêu chiến lược nào đang theo dõi. Thêm tại: ' . url('ql', ['e' => 'goals']);
        }
        $d = date('Y-m-d');
        $nm = Users::names();
        $l = ['Mục tiêu chiến lược đang theo dõi (' . count($r) . (count($r) === 15 ? '+' : '') . '):'];
        foreach ($r as $x) {
            $t = (float) $x['target'];
            $c = (float) $x['current'];
            $l[] = '• ' . $x['name'] . ($x['period'] ? ' (' . $x['period'] . ')' : '') . ' · ' . $x['status']
                . ($t > 0 ? ' · đạt ' . RevLock::goal($x, num($c) . '/' . num($t)) . ($x['metric'] ? ' ' . $x['metric'] : '') . ' = ' . min(100, (int) round(100 * $c / $t)) . '%' : '')
                . ($x['owner'] ? ' · ' . ($nm[$x['owner']] ?? $x['owner']) : '')
                . ($x['deadline'] ? ' · hạn ' . date('d/m/Y', strtotime((string) $x['deadline'])) . ($x['deadline'] < $d ? ' — QUÁ HẠN' : '') : '');
        }
        $l[] = 'Xem tại: ' . url('ql', ['e' => 'goals']);
        return implode("\n", $l);
    }

    /** "phiếu CSKH nào quá hạn / khiếu nại chưa xử lý / đổi trả đang mở" => phiếu CSKH đang mở (quản lý thấy hết, nhân viên thấy phiếu của mình). */
    private static function cskh(string $n): ?string
    {
        if (!preg_match('/(phieu |ca )?cskh (nao|dang|chua|qua han|cua (toi|em|minh))|khieu nai (nao|dang|chua)|(cac|nhung) (phieu cskh|khieu nai|ca doi tra)|doi tra (nao|dang|chua)|danh gia xau (nao|chua)/', $n) || !Perm::canPage('cskh')) {
            return null;
        }
        self::$used[] = 'cskh_cases';
        $me = (string) (Perm::me()['username'] ?? '');
        $mine = (bool) preg_match('/cua (toi|em|minh)/', $n) || !Perm::isManager();
        $r = Records::query("SELECT code, title, kind, channel, customer_name, assignee, due_date, status, priority FROM ka_cskh_cases WHERE status NOT IN ('Đã giải quyết', 'Đóng')"
            . ($mine ? ' AND assignee = ?' : '') . " ORDER BY due_date IS NULL, due_date, FIELD(priority,'Khẩn cấp','Cao','Bình thường','Thấp'), created_at LIMIT 15", $mine ? [$me] : []);
        if (!$r) {
            return $mine ? 'Anh/chị không có phiếu CSKH nào đang mở.' : 'Không có phiếu CSKH nào đang mở.';
        }
        $d = date('Y-m-d');
        $nm = Users::names();
        $l = [($mine ? 'Phiếu CSKH anh/chị đang xử lý' : 'Phiếu CSKH đang mở') . ' (' . count($r) . (count($r) === 15 ? '+' : '') . '):'];
        foreach ($r as $x) {
            $l[] = '• ' . $x['code'] . ' ' . $x['kind'] . ': ' . $x['title'] . ($x['customer_name'] ? ' (' . $x['customer_name'] . ', ' . $x['channel'] . ')' : '')
                . ' · ' . $x['status'] . (!$mine && $x['assignee'] ? ' · ' . ($nm[$x['assignee']] ?? $x['assignee']) : '')
                . ($x['due_date'] ? ' · hạn ' . date('d/m', strtotime((string) $x['due_date'])) . ($x['due_date'] < $d ? ' — QUÁ HẠN' : '') : '');
        }
        $l[] = 'Xử lý tại: ' . url('ql', ['e' => 'cskh_cases']);
        return implode("\n", $l);
    }

    /** "yêu cầu hỗ trợ nào chưa xử lý / yêu cầu hỗ trợ của tôi" => phiếu hỗ trợ nội bộ đang mở, kèm hạn theo mức ưu tiên. */
    private static function tickets(string $n): ?string
    {
        if (!preg_match('/yeu cau ho tro|phieu ho tro|ticket/', $n) || !preg_match('/nao|dang|chua|cua (toi|em|minh)|qua han|bao nhieu|danh sach/', $n)) {
            return null;
        }
        self::$used[] = 'tickets';
        $me = (string) (Perm::me()['username'] ?? '');
        $mine = !Perm::isManager() || (bool) preg_match('/cua (toi|em|minh)/', $n);
        $r = Records::query("SELECT title, category, priority, assignee, created_by, status, DATE_ADD(created_at, INTERVAL CASE priority WHEN 'Khẩn cấp' THEN 4 WHEN 'Cao' THEN 8 WHEN 'Thấp' THEN 72 ELSE 24 END HOUR) due
            FROM ka_tickets WHERE status <> 'Đã xử lý'" . ($mine ? ' AND (assignee = ? OR created_by = ?)' : '') . ' ORDER BY due LIMIT 15', $mine ? [$me, $me] : []);
        if (!$r) {
            return 'Không có yêu cầu hỗ trợ nào đang mở' . ($mine ? ' liên quan tới anh/chị.' : '.');
        }
        $nm = Users::names();
        $l = ['Yêu cầu hỗ trợ đang mở (' . count($r) . (count($r) === 15 ? '+' : '') . '):'];
        foreach ($r as $x) {
            $late = strtotime((string) $x['due']) < time();
            $l[] = '• ' . $x['title'] . ($x['category'] ? ' (' . $x['category'] . ')' : '') . ' · ' . $x['status'] . ' · ' . $x['priority']
                . ' · ' . ($nm[$x['created_by']] ?? $x['created_by']) . ' gửi' . ($x['assignee'] ? ', ' . ($nm[$x['assignee']] ?? $x['assignee']) . ' xử lý' : ', chưa giao ai')
                . ' · hạn ' . date('H:i d/m', strtotime((string) $x['due'])) . ($late ? ' — QUÁ HẠN' : '');
        }
        $l[] = 'Xem tại: ' . url('ho-tro');
        return implode("\n", $l);
    }

    /** "ai cần bàn giao" / "người nghỉ việc còn giữ việc gì" (quản lý). */
    private static function handover(string $n): ?string
    {
        if (!preg_match('/(ai|nguoi nao|nhung ai|con ai) (can|chua|phai) ban giao|can ban giao (gi|nhung gi)|nghi viec (con |ma )?(giu|om|phu trach)|(ai|nguoi) nghi viec.{0,20}(con|giu).{0,15}(viec|khach)/', $n) || !Handover::can()) {
            return null;
        }
        self::$used[] = 'handover';
        $p = Handover::pending();
        if (!$p) {
            return 'Không ai đã nghỉ việc / bị khoá tài khoản mà còn giữ việc, khách, đơn... Không cần bàn giao gì.';
        }
        $l = ['Cần bàn giao (' . count($p) . ' người):'];
        foreach (array_slice($p, 0, 10) as $x) {
            $l[] = '• ' . $x['name'] . ': ' . implode(', ', array_map(static fn ($k, $c) => num($c) . ' ' . mb_strtolower(Handover::KINDS[$k][0]), array_keys($x['counts']), $x['counts']));
        }
        $l[] = 'Bàn giao tại: ' . url('nhan-su') . '#ban-giao';
        return implode("\n", $l);
    }

    private static function supplier(string $n): ?string
    {
        if (!preg_match('/(ncc|nha cung cap)( nao)? (hay |thuong |bi )?(giao tre|tre hen|tot|uy tin|dung hen|kem|giao cham|giao nhanh)|danh gia (ncc|nha cung cap)/', $n)) {
            return null;
        }
        $r = AiTools::suppliers();
        self::$used[] = 'supplier';
        if (!$r['nha_cung_cap']) {
            return 'Chưa có đơn mua NCC (Đã đặt / Đã nhận) trong 12 tháng để đánh giá. Lên đơn mua ở Kho › Đơn mua NCC và ghi "Ngày hẹn giao".';
        }
        $rank = ['Cần chú ý' => 0, 'Khá' => 1, 'Chưa đủ dữ liệu' => 2, 'Tốt' => 3];
        $list = $r['nha_cung_cap'];
        if (preg_match('/tot|uy tin|dung hen|giao nhanh/', $n)) {
            $rank = array_map(static fn ($v) => -$v, $rank);
        }
        usort($list, static fn ($a, $b) => ($rank[$a['xep_loai']] ?? 9) <=> ($rank[$b['xep_loai']] ?? 9));
        $l = ['Đánh giá nhà cung cấp 12 tháng:'];
        foreach (array_slice($list, 0, 8) as $x) {
            $l[] = '• ' . $x['ten'] . ' [' . $x['xep_loai'] . ']: ' . $x['tom_tat'];
        }
        $l[] = 'Xem bảng: ' . $r['link'];
        return implode("\n", $l);
    }

    private static function region(string $n): ?string
    {
        if (!preg_match('/(theo|tung|moi|cac) (tinh|tinh thanh|khu vuc|vung)|tinh (nao|thanh nao) (mua|ban|doanh)|khu vuc nao (mua|ban)/', $n) || !Perm::can('orders')) {
            return null;
        }
        $days = preg_match('/(\d{1,3}) ngay/', $n, $m) ? (int) $m[1] : (str_contains($n, 'thang nay') || str_contains($n, '30 ngay') ? 30 : 90);
        $r = AiTools::regions($days);
        self::$used[] = 'region';
        if (!$r['tinh']) {
            return $r['so_ngay'] . ' ngày qua chưa có đơn bán nào của khách đã ghi tỉnh' . ($r['chua_ghi_tinh'] !== vnd(0) ? ' (' . $r['chua_ghi_tinh'] . ' từ khách chưa ghi tỉnh)' : '') . '.';
        }
        $l = ['Doanh số theo tỉnh ' . $r['so_ngay'] . ' ngày qua (tổng ' . $r['tong'] . (Perm::isManager() ? '' : ', đơn của anh/chị') . '):'];
        foreach (array_slice($r['tinh'], 0, 10) as $i => $x) {
            $l[] = ($i + 1) . '. ' . $x['tinh'] . ': ' . $x['doanh_so'] . ' (' . $x['ty_le'] . ') · ' . $x['so_don'] . ' đơn · ' . $x['so_khach'] . ' khách' . (isset($x['gom_tinh_cu']) ? ' · gồm ' . $x['gom_tinh_cu'] : '');
        }
        if ($r['chua_ghi_tinh'] !== vnd(0)) {
            $l[] = $r['chua_ghi_tinh'] . ' từ khách chưa ghi tỉnh: bổ sung "Tỉnh / Thành" trên hồ sơ khách để số đủ.';
        }
        $l[] = 'Xem biểu đồ: ' . $r['link'];
        return implode("\n", $l);
    }

    private static function board(string $n): ?string
    {
        if (!preg_match('/ai ban (nhieu|tot|gioi|duoc nhieu|it)|thanh tich ban|thanh tich (thang|cua)|xep hang (ban|doanh so|nhan vien)|top (nhan vien|sale|ban hang)|doanh so (cua )?(toi|em|minh|nhan vien|tung nguoi|tung nhan vien|ca doi|doi sale)|hoa hong (thang|cua|toi|em)/', $n) || !Perm::can('orders')) {
            return null;
        }
        $r = AiTools::salesBoard();
        self::$used[] = 'board';
        if (!$r['nhan_vien']) {
            return 'Tháng ' . $r['thang'] . ' chưa có đơn bán nào gắn người phụ trách' . (Perm::isManager() ? '' : ' của anh/chị') . '.';
        }
        $l = ['Thành tích bán hàng tháng ' . $r['thang'] . ' (tới ' . $r['den_ngay'] . ')' . ($r['tong_doanh_so'] ? ', cả đội ' . $r['tong_doanh_so'] : '') . ':'];
        foreach (array_slice($r['nhan_vien'], 0, 10) as $x) {
            $l[] = $x['hang'] . '. ' . $x['nhan_vien'] . ': ' . $x['doanh_so'] . ' · ' . $x['so_don'] . ' đơn · đã thu ' . $x['da_thu']
                . (isset($x['so_cung_ky_thang_truoc']) ? ' · ' . $x['so_cung_ky_thang_truoc'] . ' so cùng kỳ' : '')
                . ($x['khach_moi'] ? ' · ' . $x['khach_moi'] . ' khách mới' : '') . ($x['co_hoi_dang_mo'] ? ' · ' . $x['co_hoi_dang_mo'] . ' cơ hội mở' : '')
                . (isset($x['hoa_hong_tam_tinh']) ? ' · hoa hồng ~' . $x['hoa_hong_tam_tinh'] : '');
        }
        $l[] = 'Tính đơn bán tay / sỉ theo người phụ trách đơn (trừ đơn huỷ); doanh thu sàn TMĐT hỏi "doanh thu tháng này".';
        return implode("\n", $l);
    }

    private static function customer(string $n): ?string
    {
        $q = null;
        if (preg_match('/(?:\+?84|0)[\d .-]{8,13}\d/', $n, $m) && preg_match('/khach|so (dien thoai|dt)|sdt|\bso\b/', $n)) {
            $q = $m[0];
        } elseif (preg_match('/(?:thong tin|ho so|tra cuu|tinh hinh|lich su mua( hang)?|xem)( cua| ve)? (?:khach hang|khach|dai ly|npp) (.{2,60})$/', $n, $m)) {
            $q = trim((string) preg_replace('/\s*(the nao|ra sao|nhu the nao|gi|nao|di|nhe|a|voi)\s*\??$/', '', rtrim($m[3], ' ?.!')));
        }
        if ($q === null || $q === '' || !Perm::can('customers')) {
            return null;
        }
        $r = AiTools::customer($q);
        self::$used[] = 'customer';
        if (!$r['khach']) {
            return 'Không tìm thấy khách "' . $q . '"' . (Perm::isManager() ? '' : ' trong danh sách khách anh/chị phụ trách') . '.';
        }
        $l = [];
        foreach ($r['khach'] as $k) {
            $l[] = '• ' . $k['khach'] . (isset($k['hang']) ? ' [' . $k['hang'] . ']' : '') . (isset($k['loai']) ? ' · ' . $k['loai'] : '') . (isset($k['sdt']) ? ' · ' . $k['sdt'] : '') . (isset($k['phu_trach']) ? ' · phụ trách ' . $k['phu_trach'] : '');
            $l[] = '  ' . $k['so_don'] . ' đơn, tổng ' . $k['tong_mua'] . (isset($k['don_gan_nhat']) ? '. Gần nhất: ' . $k['don_gan_nhat'] : '') . '.';
            if (isset($k['hay_mua'])) {
                $l[] = '  Hay mua (12 tháng): ' . implode(', ', $k['hay_mua']) . '.';
            }
            $l[] = '  ' . $k['nhip_mua'];
            if (isset($k['con_no'])) {
                $l[] = '  Còn nợ ' . $k['con_no'] . (isset($k['no_qua_han']) ? ', quá hạn ' . $k['no_qua_han'] : '') . (isset($k['han_muc']) ? ', hạn mức ' . $k['han_muc'] : '') . '.';
            }
            if (isset($k['co_hoi_dang_mo'])) {
                $l[] = '  Cơ hội đang mở: ' . implode('; ', $k['co_hoi_dang_mo']) . '.';
            }
            if (isset($k['cskh_dang_mo'])) {
                $l[] = '  ' . $k['cskh_dang_mo'] . ' ca CSKH đang mở.';
            }
            if (isset($k['sinh_nhat'])) {
                $l[] = '  Sinh nhật ' . $k['sinh_nhat'] . '.';
            }
        }
        if (isset($r['ghi_chu'])) {
            $l[] = $r['ghi_chu'];
        }
        return implode("\n", $l);
    }

    private static function attendance(string $n): ?string
    {
        if (!preg_match('/cham cong|di tre|di muon|vao ca|chua (den|toi) (cong ty|lam)|ai (nghi|vang) hom nay|ve som|ngay cong/', $n) || !Attendance::canManage()) {
            return null;
        }
        $r = AiTools::attendance();
        self::$used[] = 'attendance';
        if (!$r['da_dung_cham_cong']) {
            return 'Công ty chưa bắt đầu chấm công trên CRM. Mỗi người bấm nút "Vào ca" trên thanh trên cùng khi bắt đầu làm (giờ làm ' . $r['gio_lam'] . ').';
        }
        $g = [];
        foreach ($r['hom_nay'] as $x) {
            $g[$x['trang_thai']][] = $x['nhan_vien'] . ($x['tre_phut'] ? ' (' . $x['tre_phut'] . "')" : '') . ($x['vao_ca'] ? ' ' . $x['vao_ca'] : '');
        }
        $l = ['Chấm công hôm nay (' . $r['gio_lam'] . '):'];
        foreach (['chưa vào ca', 'đi trễ', 'nghỉ phép', 'đúng giờ'] as $k) {
            if (!empty($g[$k])) {
                $l[] = '• ' . mb_strtoupper(mb_substr($k, 0, 1)) . mb_substr($k, 1) . ' (' . count($g[$k]) . '): ' . implode(', ', array_slice($g[$k], 0, 12)) . (count($g[$k]) > 12 ? '…' : '');
            }
        }
        $late = array_filter($r['thang_nay'], static fn ($x) => $x['lan_tre'] > 0 || $x['vang_khong_phep'] > 0);
        if ($late) {
            $l[] = 'Tháng này hay đi trễ / vắng:';
            foreach (array_slice($late, 0, 5) as $x) {
                $l[] = '• ' . $x['nhan_vien'] . ': trễ ' . $x['lan_tre'] . ' lần (' . $x['phut_tre'] . " phút), vắng " . $x['vang_khong_phep'] . ', công ' . $x['ngay_cong'];
            }
        }
        return implode("\n", $l);
    }

    private static function debts(string $n): ?string
    {
        if (!preg_match('/cong no|no qua han|phai thu|phai tra|khach (nao )?(dang )?no|no nhieu|tra ncc|tra nha cung cap|no (nha cung cap|ncc)|ai dang no|hoa don|xuat hd|con no/', $n)) {
            return null;
        }
        // "khách / đại lý X còn nợ bao nhiêu" => nợ của đúng khách đó
        if (preg_match('/(?:khach( hang)?|dai ly|npp) (.{2,40}?) (?:con |dang )?no\b/', $n, $m) && Perm::can('customers') && !preg_match('/^(nao|dang|nhieu)/', $m[2])) {
            $hits = [];
            foreach (Records::query("SELECT c.id, c.name, COALESCE(SUM(CASE WHEN o.status <> 'Đã huỷ' THEN o.total - COALESCE(o.paid, 0) END), 0) owe, COUNT(CASE WHEN o.status <> 'Đã huỷ' AND o.total > COALESCE(o.paid, 0) THEN 1 END) k FROM ka_customers c LEFT JOIN ka_orders o ON o.customer_id = c.id GROUP BY c.id, c.name") as $c) {
                if (str_contains(self::plain((string) $c['name']), trim($m[2]))) {
                    $hits[] = $c;
                }
            }
            if ($hits && count($hits) <= 5) {
                self::$used[] = 'debts';
                return implode("\n", array_map(static fn ($c) => $c['name'] . ': ' . ((float) $c['owe'] > 0 ? 'còn nợ ' . vnd((float) $c['owe']) . ' (' . (int) $c['k'] . ' đơn)' : 'không còn nợ') . ' — ' . url('ql', ['e' => 'customers', 'id' => $c['id']]), $hits));
            }
        }
        // "nợ NCC X bao nhiêu" / "nhà cung cấp X còn phải trả" => đúng NCC đó
        if ((Perm::isManager() || Perm::can('tq-tai-chinh')) && (preg_match('/(?:no|tra) (?:ncc|nha cung cap) (.{2,40}?)(?: con| bao nhieu| bn| het| chua|$)/', $n, $m) || preg_match('/(?:ncc|nha cung cap) (.{2,40}?) (?:con |dang )?(?:no|phai tra)\b/', $n, $m)) && !preg_match('/^(nao|dang|nhieu|bao nhieu|con)\b/', trim($m[1]))) {
            $q = trim($m[1]);
            $open = [];
            foreach (Payables::bySupplier() as $s) {
                $open[(int) $s['id']] = $s;
            }
            $hits = array_values(array_filter(Records::query('SELECT id, name FROM ka_suppliers'), static fn ($s) => str_contains(self::plain((string) $s['name']), $q)));
            if ($hits && count($hits) <= 5) {
                self::$used[] = 'debts';
                return implode("\n", array_map(static function ($s) use ($open) {
                    $o = $open[(int) $s['id']] ?? null;
                    return $s['name'] . ': ' . ($o ? 'còn phải trả ' . vnd((float) $o['total']) . ' (' . (int) $o['orders'] . ' đơn mua' . ((float) $o['overdue'] > 0 ? ', quá hạn ' . vnd((float) $o['overdue']) : '') . ($o['next'] ? ', hạn gần nhất ' . date('d/m', strtotime((string) $o['next'])) : '') . ')' : 'không còn nợ')
                        . ' — ' . url('ql', ['e' => 'suppliers', 'id' => $s['id']]);
                }, $hits));
            }
        }
        $r = AiTools::debts();
        self::$used[] = 'debts';
        $l = ['Tổng phải thu khách: ' . vnd($r['tong_phai_thu']) . '.'];
        if ($r['phai_thu_top']) {
            $l[] = 'Khách nợ nhiều nhất:';
            foreach (array_slice($r['phai_thu_top'], 0, 5) as $k) {
                $old = (float) $k['61_90'] + (float) $k['tren_90'];
                $l[] = '• ' . $k['khach'] . ': ' . money_short($k['con_no']) . ' (' . $k['so_don'] . ' đơn' . ($old > 0 ? ', ' . money_short($old) . ' quá 60 ngày' : '') . ')';
            }
        }
        foreach (array_slice($r['khach_qua_han'], 0, 5) as $k) {
            $l[] = '• [Quá hạn] ' . $k['khach'] . ': ' . money_short($k['qua_han']) . ($k['vuot_han_muc'] > 0 ? ', vượt hạn mức ' . money_short($k['vuot_han_muc']) : '');
        }
        if ($r['phai_tra_ncc']) {
            $l[] = 'Phải trả nhà cung cấp:';
            foreach (array_slice($r['phai_tra_ncc'], 0, 5) as $s) {
                $l[] = '• ' . $s['ncc'] . ': ' . money_short($s['con_phai_tra']) . ($s['qua_han'] > 0 ? ' (quá hạn ' . money_short($s['qua_han']) . ')' : ($s['han_gan_nhat'] ? ' · hạn ' . $s['han_gan_nhat'] : ''));
            }
        } else {
            $l[] = 'Không còn khoản phải trả nhà cung cấp.';
        }
        $d = $r['dong_tien_14_ngay'];
        if ($r['hoa_don_vat_cho_xuat']['so_don'] > 0) {
            $h = $r['hoa_don_vat_cho_xuat'];
            $l[] = 'Hoá đơn VAT chờ xuất: ' . $h['so_don'] . ' đơn (' . implode(', ', array_map(static fn ($x) => $x['don'] . ' ' . $x['khach'] . ' chờ ' . $x['cho_ngay'] . ' ngày', array_slice($h['cu_nhat'], 0, 3))) . ').';
        }
        $l[] = 'Dòng tiền 14 ngày: quỹ ' . money_short($d['ton_quy']) . ' + khách trả ' . money_short($d['khach_den_han_tra']) . ' - trả NCC ' . money_short($d['phai_tra_ncc']) . ' = ' . money_short($d['du_kien']) . ($d['du_kien'] < 0 ? ' (THIẾU TIỀN)' : '') . '.';
        return implode("\n", $l);
    }

    private static function approvals(string $n): ?string
    {
        if (!preg_match('/duyet/', $n) || preg_match('/tai lieu|cho duyet trong kho/', $n)) {
            return null;
        }
        $me = Perm::me();
        $ap = Perm::isAdmin()
            ? Records::query("SELECT title, amount FROM ka_approvals WHERE status = 'Chờ duyệt' ORDER BY id DESC LIMIT 10")
            : Records::query("SELECT title, amount FROM ka_approvals WHERE status = 'Chờ duyệt' AND approver = ? ORDER BY id DESC LIMIT 10", [$me['username']]);
        self::$used[] = 'approvals';
        $out = $ap ? 'Đề xuất đang chờ duyệt (' . count($ap) . "):\n" . implode("\n", array_map(static fn ($a) => '• ' . $a['title'] . ($a['amount'] ? ' · ' . vnd((float) $a['amount']) : ''), $ap))
            : 'Không có đề xuất nào đang chờ anh/chị duyệt.';
        // Việc nhân viên báo xong, chờ người giao duyệt
        $tk = Records::query("SELECT title, assignee, updated_at FROM ka_tasks WHERE status = 'Chờ duyệt' AND created_by = ? ORDER BY updated_at LIMIT 10", [$me['username']]);
        if ($tk) {
            $nm = Users::names();
            self::$used[] = 'tasks';
            $out .= "\n\nViệc báo xong chờ anh/chị duyệt (" . count($tk) . "):\n" . implode("\n", array_map(static fn ($t) => '• ' . $t['title'] . ' · ' . ($nm[$t['assignee']] ?? $t['assignee']) . ' báo xong ' . date('d/m', strtotime((string) $t['updated_at'])), $tk))
                . "\nDuyệt tại: " . url('ql', ['e' => 'tasks', 'status' => 'Chờ duyệt']);
        }
        return $out;
    }

    private static function calendar(string $n): ?string
    {
        if (!preg_match('/\blich\b/', $n) || preg_match('/lich su|lich dang|lich (live|phat song|quay)|lich nghi phep|lich phong van|lich su dung|lich trinh giao/', $n)) {
            return null;
        }
        $p = self::period($n) ?? [date('Y-m-d'), date('Y-m-d'), 'hôm nay'];
        $ev = Records::query('SELECT title, start_at, location, attendees, created_by FROM ka_events WHERE DATE(start_at) BETWEEN ? AND ? ORDER BY start_at LIMIT 60', [$p[0], $p[1]]);
        self::$used[] = 'events';
        $mine = (bool) preg_match('/lich (cua )?(toi|em|minh|anh|chi)\b|lich ca nhan|toi co lich|toi (phai )?hop/', $n);
        if ($mine) {
            $u = (string) (Perm::me()['username'] ?? '');
            $ev = array_values(array_filter($ev, static fn ($x) => $x['created_by'] === $u || in_array($u, Upcoming::attendees((string) $x['attendees']), true)));
        }
        $ev = array_slice($ev, 0, 30);
        return $ev ? 'Lịch ' . ($mine ? 'của anh/chị ' : '') . $p[2] . ":\n" . implode("\n", array_map(static fn ($x) => '• ' . date($p[0] === $p[1] ? 'H:i' : 'H:i d/m', strtotime($x['start_at'])) . ' ' . $x['title'] . ($x['location'] ? ' (' . $x['location'] . ')' : '') . (!$mine && $x['attendees'] ? ' · ' . $x['attendees'] : ''), $ev))
            : 'Không có lịch nào ' . ($mine ? 'của anh/chị ' : '') . $p[2] . ' trong hệ thống.';
    }

    private static function myTasks(string $n): ?string
    {
        if (!preg_match('/viec cua (toi|em|minh)\b|viec cua (anh|chi)\s*(hom nay|tuan nay|thang nay|dang mo|con lai|\?|$)|viec can lam|task cua (toi|em|minh)|viec dang mo|viec qua han/', $n)) {
            return null;
        }
        $me = Perm::me();
        $t = Records::query("SELECT title, deadline FROM ka_tasks WHERE assignee = ? AND status NOT IN ('Hoàn thành','Tạm dừng') ORDER BY deadline IS NULL, deadline LIMIT 15", [$me['username']]);
        self::$used[] = 'tasks';
        return $t ? 'Việc của anh/chị đang mở (' . count($t) . "):\n" . implode("\n", array_map(static fn ($x) => '• ' . $x['title'] . ($x['deadline'] ? ' · hạn ' . date('H:i d/m', strtotime($x['deadline'])) . ($x['deadline'] < date('Y-m-d H:i:s') ? ' — QUÁ HẠN' : '') : ''), $t))
            : 'Anh/chị không có việc nào đang mở.';
    }

    private static function topProducts(string $n): ?string
    {
        if (!preg_match('/ban chay|ban nhieu nhat|ban tot|top \d*\s*(san pham|sp|sku|mat hang)|(san pham|sp|sku|mat hang) (nao )?(ban|doanh thu) (chay|nhieu|cao)|xep hang (san pham|sku)/', $n)) {
            return null;
        }
        $k = preg_match('/top\s*(\d{1,2})|(\d{1,2})\s*(san pham|sp|sku|mat hang)/', $n, $m) ? (int) ($m[1] ?: $m[2]) : 10;
        $p = self::period($n) ?? [date('Y-m-d', strtotime('-6 day')), date('Y-m-d'), '7 ngày qua'];
        $r = AiTools::data('san_pham_ban_chay', ['tu_ngay' => $p[0], 'den_ngay' => $p[1], 'so_luong' => max(1, min(50, $k))]);
        self::$used[] = 'san_pham_ban_chay';
        if (!$r['sku']) {
            return 'Chưa có đơn bán nào trên sàn trong ' . self::ky($p[0], $p[1], $p[2]) . '.';
        }
        $lines = [];
        foreach ($r['sku'] as $i => $s) {
            $lines[] = ($i + 1) . '. ' . $s['ten'] . ($s['phan_loai'] ? ' (' . $s['phan_loai'] . ')' : '') . ': ' . num($s['so_luong']) . ' sp · ' . vnd($s['doanh_thu']) . ($s['kenh'] ? ' · ' . $s['kenh'] : '');
        }
        return 'Top ' . count($r['sku']) . ' sản phẩm bán chạy ' . self::ky($p[0], $p[1], $p[2]) . " (theo doanh thu khách trả, không tính đơn huỷ):\n" . implode("\n", $lines)
            . "\nTổng " . num($r['so_sku_co_ban']) . ' SKU có bán, doanh thu ' . vnd($r['tong_doanh_thu']) . '.';
    }

    private static function live(string $n): ?string
    {
        if (!preg_match('/\blive\b|livestream|phat truc tiep/', $n) || preg_match('/kich ban|lich live|tuyen|luong|team live|setup|nhan su|ca live nao|khung gio/', $n)
            || !preg_match('/doanh thu|doanh so|\bgmv\b|ban duoc|bao nhieu|\bdon\b|tien|nguoi xem|ket qua|phien|kenh|thuc nhan|ve vi/', $n)) {
            return null;
        }
        $ps = self::periods($n) ?: [[date('Y-m-01'), date('Y-m-d'), 'tháng này']];
        $parts = [];
        foreach ($ps as $p) {
            $r = AiTools::data('doanh_thu_live', ['tu_ngay' => $p[0], 'den_ngay' => $p[1]]);
            $parts[] = self::liveText($r, $p);
        }
        self::$used[] = 'doanh_thu_live';
        return implode("\n\n", $parts);
    }

    private static function liveText(array $r, array $p): string
    {
        $out = 'Doanh thu LIVE TikTok ' . self::ky($p[0], $p[1], $p[2]) . ':';
        $s = $r['phien_live_shop'];
        if ($s['kenh']) {
            foreach ($s['kenh'] as $i => $k) {
                $out .= "\n• " . ($i === 0 ? 'Kênh chính ' : 'Kênh ') . $k['tai_khoan'] . ': ' . num($k['phien']) . ' phiên, GMV ' . vnd($k['gmv']) . ', ' . num($k['don']) . ' đơn, '
                    . num($k['san_pham']) . ' sp, ' . num($k['nguoi_xem']) . ' người xem, ' . num($k['gio_live'], 1) . ' giờ live';
            }
            if (count($s['kenh']) > 1) {
                $out .= "\n• Tổng LIVE của shop: " . num($s['phien']) . ' phiên, GMV ' . vnd($s['gmv']) . ', ' . num($s['don']) . ' đơn';
            }
        } elseif (!empty($s['loi_dong_bo'])) {
            $out .= "\n• Phiên LIVE của shop: CHƯA có số vì " . (preg_match('/quyền|scope/u', $s['loi_dong_bo'])
                ? 'shop chưa cấp cho CRM quyền xem số liệu LIVE (TikTok Shop Analytics). Cần huỷ ủy quyền app CRM trong Seller Center rồi bấm "Kết nối thêm shop" để cấp lại.'
                : mb_substr($s['loi_dong_bo'], 0, 200));
        } else {
            $out .= "\n• Phiên LIVE của shop: không có phiên nào trong kỳ"
                . ($s['so_lieu_moi_nhat_den'] !== '' && $s['so_lieu_moi_nhat_den'] < $p[1] ? ' (TikTok mới có số liệu LIVE đến ' . date('d/m', strtotime($s['so_lieu_moi_nhat_den'])) . ', phiên đang/vừa live có số sau khi kết thúc)' : '') . '.';
        }
        $g = $r['gmv_max_live'] ?? null;
        if (is_array($g)) {
            $out .= "\n• QC GMV Max LIVE: chi " . vnd($g['chi_qc']) . ', TikTok báo doanh thu ' . vnd($g['doanh_thu_tiktok_bao']) . ', ' . num($g['don']) . ' đơn'
                . ($g['roi'] !== null ? ', ROI ' . num($g['roi'], 2) : '');
        } elseif (is_string($g)) {
            $out .= "\n• QC GMV Max LIVE: " . $g;
        }
        $a = $r['kol_koc_affiliate'] ?? null;
        if (is_array($a)) {
            $lab = ['live' => 'qua LIVE', 'video' => 'qua video', 'the_san_pham_showcase' => 'qua thẻ sản phẩm'];
            $bits = [];
            foreach ($a as $k => $v) {
                $bits[] = ($lab[$k] ?? $k) . ' ' . vnd($v['gmv']) . ' (' . num($v['don']) . ' đơn)';
            }
            $out .= "\n• KOL/KOC affiliate: " . implode(', ', $bits);
        }
        $t = $r['toan_shop_tiktok'] ?? null;
        if (is_array($t)) {
            $out .= "\n• Toàn shop TikTok cùng kỳ: khách trả " . vnd($t['doanh_thu_khach_tra']) . ' (' . num($t['don_hop_le']) . ' đơn), thực nhận về ví ' . vnd($t['tien_ve_vi'])
                . ', huỷ ' . num($t['don_huy']) . ' đơn' . (isset($t['gia_tri_don_huy']) ? ' (' . vnd($t['gia_tri_don_huy']) . ')' : '');
            if ($s['gmv'] > 0 && $t['doanh_thu_khach_tra'] > 0) {
                $out .= "\n• LIVE của shop ≈ " . num($s['gmv'] / $t['doanh_thu_khach_tra'] * 100, 1) . '% doanh thu TikTok (GMV LIVE là số TikTok báo, chưa trừ huỷ/hoàn)';
            }
        }
        return $out;
    }

    private static function kol(string $n): ?string
    {
        if (!preg_match('/\bkol\b|\bkoc\b|affiliate|creator|nha sang tao|tiep thi lien ket|hoa hong/', $n)) {
            return null;
        }
        $p = self::period($n) ?? [date('Y-m-d', strtotime('-29 day')), date('Y-m-d'), '30 ngày qua'];
        $r = AiTools::data('kol_affiliate', ['tu_ngay' => $p[0], 'den_ngay' => $p[1], 'so_luong' => 10]);
        self::$used[] = 'kol_affiliate';
        $t = $r['tong'];
        $out = 'KOL/KOC Affiliate TikTok ' . self::ky($p[0], $p[1], $p[2]) . ":\n• " . num($t['creator']) . ' creator ra đơn, ' . num($t['don']) . ' đơn, GMV ' . vnd($t['gmv'])
            . "\n• Hoa hồng ước tính " . vnd($t['hoa_hong_uoc_tinh']) . ', đã trả ' . vnd($t['hoa_hong_da_tra']) . "\n• " . num($t['video']) . ' video, ' . num($t['live']) . ' live, ' . num($t['don_hoan']) . ' đơn hoàn';
        if ($r['top_creator']) {
            $out .= "\nTop creator theo GMV:\n" . implode("\n", array_map(static fn ($c, $i) => ($i + 1) . '. ' . $c['creator'] . ': ' . vnd($c['gmv']) . ' · ' . num($c['don']) . ' đơn', $r['top_creator'], array_keys($r['top_creator'])));
        }
        return $out;
    }

    private static function inbox(string $n): ?string
    {
        if (!preg_match('/tin nhan|hop thu|inbox|chua tra loi|khach nhan|chat khach/', $n)) {
            return null;
        }
        $r = AiTools::data('hop_thu_khach_hang', []);
        self::$used[] = 'hop_thu_khach_hang';
        $lines = [];
        foreach ($r['hop_thu'] as $pf => $c) {
            $lines[] = '• ' . $pf . ': ' . ($c['da_cau_hinh'] ? num($c['hoi_thoai']) . ' hội thoại, ' . num($c['chua_doc']) . ' chưa đọc, ' . num($c['chua_tra_loi']) . ' chưa trả lời, ' . num($c['co_tin_hom_nay']) . ' có tin hôm nay' : 'chưa kết nối');
        }
        return "Hộp thư khách hàng:\n" . implode("\n", $lines);
    }

    private static function sales(string $n): ?string
    {
        $isProfit = (bool) preg_match('/loi nhuan|\blai (thang|tuan|hom|nam|quy|bao|gop|rong|lo|\d)|\blai$|tien lai|lai lo|\blo lai/', $n);
        if (!$isProfit && !preg_match('/doanh thu|doanh so|ban duoc|\bgmv\b|don hang|bao nhieu don|so don|tien ve|ve vi|chi phi quang cao|tien quang cao|\bads\b|\broas\b|ket qua ban|ban hang|thuc nhan|thuc te nhan|hoan huy|don (tiktok|shopee|san|tmdt)/', $n)) {
            return null;
        }
        $ps = self::periods($n);
        $wantsNet = (bool) preg_match('/thuc nhan|thuc te nhan|ve vi|hoan|huy|tra hang|\bphi\b/', $n);
        if (count($ps) > 1) {
            return implode("\n\n", array_map(static fn ($p) => self::salesPeriod($p, $isProfit), $ps));
        }
        $p = $ps[0] ?? null;
        if (($p === null && !$isProfit && !$wantsNet) || ($p !== null && $p[0] === $p[1] && $p[0] === date('Y-m-d') && !$isProfit && !$wantsNet)) {
            $l = AiTools::data('ban_hang_trong_ngay', ['ngay' => date('Y-m-d')]);
            self::$used[] = 'ban_hang_trong_ngay';
            $out = 'Bán hàng trên sàn hôm nay ' . date('d/m') . ' (đến ' . date('H:i') . '): ' . vnd($l['tong']['doanh_thu']) . ', ' . num($l['tong']['don']) . ' đơn, ' . num($l['tong']['san_pham_ban']) . ' sản phẩm'
                . "\n• Hôm qua cùng giờ: " . vnd($l['hom_truoc_cung_gio']['doanh_thu']) . ', ' . num($l['hom_truoc_cung_gio']['don']) . ' đơn' . self::pct($l['tong']['doanh_thu'], $l['hom_truoc_cung_gio']['doanh_thu'])
                . "\n• Cả ngày hôm qua: " . vnd($l['hom_truoc_ca_ngay']['doanh_thu']) . ', ' . num($l['hom_truoc_ca_ngay']['don']) . ' đơn';
            if ($l['xep_hang_shop']) {
                $out .= "\nTheo shop:\n" . implode("\n", array_map(static fn ($s) => '• ' . $s['shop'] . ': ' . vnd($s['doanh_thu']) . ' · ' . num($s['don']) . ' đơn', array_slice($l['xep_hang_shop'], 0, 6)));
            }
            if ($l['top_sku']) {
                $out .= "\nBán chạy nhất hôm nay:\n" . implode("\n", array_map(static fn ($s, $i) => ($i + 1) . '. ' . $s['name'] . ': ' . num($s['qty']) . ' sp · ' . vnd($s['rev']), array_slice($l['top_sku'], 0, 5), array_keys(array_slice($l['top_sku'], 0, 5))));
            }
            return $out . "\n(Hỏi \"doanh thu tháng này\", \"lãi tháng trước\", \"doanh thu 7 ngày qua\"... để xem kỳ khác.)";
        }
        return self::salesPeriod($p ?? [date('Y-m-01'), date('Y-m-d'), 'tháng này'], $isProfit);
    }

    private static function salesPeriod(array $p, bool $isProfit): string
    {
        $r = AiTools::data('doanh_thu_san', ['tu_ngay' => $p[0], 'den_ngay' => $p[1]]);
        self::$used[] = 'doanh_thu_san';
        $out = ($isProfit ? 'Lãi & doanh thu ' : 'Doanh thu ') . self::ky($p[0], $p[1], $p[2]) . ':';
        if (!empty($r['tong_cac_san'])) {
            $t = $r['tong_cac_san'];
            $prev = $r['ky_truoc_de_so_sanh'] ?? null;
            $out .= "\n• Tổng doanh thu các sàn: " . vnd($t['doanh_thu_khach_tra']) . ' khách trả, ' . num($t['don']) . ' đơn' . ($prev ? self::pct($t['doanh_thu_khach_tra'], $prev['doanh_thu_khach_tra']) : '')
                . "\n• Đơn huỷ: " . num($t['don_huy'] ?? 0) . ' đơn, trị giá ' . vnd($t['gia_tri_don_huy'] ?? 0) . ' (đã loại khỏi doanh thu)'
                . "\n• Thực nhận (tiền về ví sau phí sàn, hoàn/trả hàng): " . vnd($t['tien_ve_vi']) . "\n• Quảng cáo " . vnd($t['chi_phi_quang_cao']) . ', giá vốn ' . vnd($t['gia_von']) . "\n• Lãi: " . vnd($t['lai'])
                . ($prev ? ' (kỳ trước ' . self::dm(explode(' → ', $prev['ky'])[0]) . ' – ' . self::dm(explode(' → ', $prev['ky'])[1]) . ': ' . vnd($prev['doanh_thu_khach_tra']) . ', lãi ' . vnd($prev['lai']) . ')' : '');
        }
        foreach ($r['cac_san'] as $c) {
            $out .= "\n• " . $c['kenh'] . ': ' . (isset($c['doanh_thu_khach_tra'])
                ? vnd($c['doanh_thu_khach_tra']) . ', ' . num($c['don_hop_le']) . ' đơn (huỷ ' . num($c['don_huy']) . (isset($c['gia_tri_don_huy']) ? ' = ' . vnd($c['gia_tri_don_huy']) : '') . '), thực nhận về ví ' . vnd($c['tien_ve_vi']) . ', QC ' . vnd($c['chi_phi_quang_cao']) . ', lãi ' . vnd($c['lai'])
                    . ($c['sku_thieu_gia_von'] ? ' (' . num($c['sku_thieu_gia_von']) . ' SKU chưa có giá vốn)' : '')
                : $c['trang_thai']);
        }
        $o = $r['don_tay_dai_ly_si'];
        $out .= "\n• Đơn tay đại lý/sỉ: " . vnd($o['doanh_thu']) . ', ' . num($o['don']) . ' đơn, đã thu ' . vnd($o['da_thu']);
        return $out . "\nLãi = tiền về ví − VAT − giá vốn − quảng cáo.";
    }

    private static function stock(string $n): ?string
    {
        if (!preg_match('/ton kho|het hang|sap het|\bton\b|nhap kho|xuat kho|con bao nhieu|du ban|gia nhap|ncc nao|nha cung cap nao|mua kem/', $n)) {
            return null;
        }
        if (!Perm::can('products')) {
            throw new AiToolError('Người hỏi không có quyền xem Kho');
        }
        $one = AiTools::stockOf($n)['san_pham'];
        if ($one) {
            self::$used[] = 'stock';
            $l = [];
            foreach ($one as $p) {
                $l[] = '• ' . $p['san_pham'] . ': còn ' . $p['ton'] . (isset($p['toi_thieu']) ? ' (tối thiểu ' . $p['toi_thieu'] . ')' : '') . ', bán 30 ngày ' . $p['ban_30_ngay'] . ', ' . $p['du_ban'] . '.';
                if (isset($p['dang_ve'])) {
                    $l[] = '  Đang về: ' . $p['dang_ve'] . '.';
                }
                foreach ($p['sap_het_han'] ?? [] as $x) {
                    $l[] = '  Sắp hết hạn: ' . $x . '.';
                }
                if (isset($p['nen_nhap'])) {
                    $l[] = '  Nên nhập ' . $p['nen_nhap'] . '.';
                }
                if (isset($p['gia_nhap_ncc'])) {
                    $l[] = '  Giá nhập gần nhất: ' . implode('; ', $p['gia_nhap_ncc']) . '.';
                }
                if (isset($p['hay_mua_kem'])) {
                    $l[] = '  Khách hay mua kèm: ' . implode(', ', $p['hay_mua_kem']) . '.';
                }
            }
            return implode("\n", $l);
        }
        if (preg_match('/theo (tung )?kho|tung kho|moi kho|cac kho|kho nao (con|nhieu|it)/', $n)) {
            self::$used[] = 'stock';
            $w = Records::query("SELECT w.name, COUNT(DISTINCT CASE WHEN q > 0 THEN pid END) sp, SUM(CASE WHEN q > 0 THEN q ELSE 0 END) qty, SUM(CASE WHEN q > 0 THEN q * COALESCE(cost, 0) ELSE 0 END) val, SUM(q < 0) neg
                FROM (SELECT m.warehouse_id wid, m.product_id pid, SUM(m.qty) q, p.cost FROM ka_stock_moves m JOIN ka_products p ON p.id = m.product_id GROUP BY m.warehouse_id, m.product_id, p.cost) t
                JOIN ka_warehouses w ON w.id = t.wid GROUP BY w.id, w.name ORDER BY val DESC, qty DESC LIMIT 10");
            if (!$w) {
                return 'Chưa có phiếu kho nào gắn kho. Xem tại: ' . url('kho');
            }
            $mgr = Perm::isManager();
            return "Tồn theo kho:\n" . implode("\n", array_map(static fn ($x) => '• ' . $x['name'] . ': ' . (int) $x['sp'] . ' mã hàng, ' . num((float) $x['qty']) . ' sp' . ($mgr && (float) $x['val'] > 0 ? ', giá trị vốn ' . vnd((float) $x['val']) : '') . ((int) $x['neg'] ? ' · ' . (int) $x['neg'] . ' mã tồn âm' : ''), $w)) . "\nXem tại: " . url('kho');
        }
        if (preg_match('/het han\b|\bhsd\b|han (su )?dung|\bdate\b|can date/', $n)) {
            self::$used[] = 'stock';
            $ex = Expiry::lots(90);
            if (!$ex) {
                return 'Không có lô hàng còn tồn nào hết hạn trong 90 ngày tới (chỉ tính phiếu nhập có ghi hạn sử dụng).';
            }
            $l = ['Lô hàng sắp / đã hết hạn sử dụng (90 ngày):'];
            foreach (array_slice($ex, 0, 12) as $x) {
                $l[] = '• ' . $x['name'] . ($x['lot'] !== '' ? ' · lô ' . $x['lot'] : '') . ': còn ' . num($x['qty']) . ', ' . ($x['days'] < 0 ? 'ĐÃ HẾT HẠN ' . (-$x['days']) . ' ngày' : 'còn ' . $x['days'] . ' ngày') . ' (HSD ' . date('d/m/Y', strtotime($x['expiry'])) . ')';
            }
            $l[] = 'Xem tại: ' . url('kho') . '#sap-het-han';
            return implode("\n", $l);
        }
        $low = Records::query("SELECT p.name, (SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = p.id) stock, p.min_stock FROM ka_products p
            WHERE (p.status IS NULL OR p.status = 'Đang bán') HAVING stock <= COALESCE(p.min_stock,0) ORDER BY stock LIMIT 15");
        self::$used[] = 'stock';
        return $low ? "Sản phẩm dưới mức tồn tối thiểu:\n" . implode("\n", array_map(static fn ($r) => '• ' . $r['name'] . ((float) $r['stock'] <= 0 ? ': hết hàng' : ': còn ' . num((float) $r['stock'])) . ((float) $r['min_stock'] > 0 ? ' (tối thiểu ' . num((float) $r['min_stock']) . ')' : ''), $low))
            : 'Không có sản phẩm nào dưới mức tồn tối thiểu.';
    }

    /** Câu hỏi về quy trình, chính sách, tài liệu nội bộ => Kho tri thức (đúng quyền người hỏi). */
    private static function docs(string $n): ?string
    {
        if (!preg_match('/tai lieu|quy trinh|\bsop\b|chinh sach|huong dan|quy dinh|quy tac|chiet khau|bang gia|gia si|gia dai ly|kich ban|mau ho so/', $n) || !Perm::can('docs')) {
            return null;
        }
        return self::searchKnowledge($n, true);
    }

    /** "bao nhiêu khách hàng / nhân sự / dự án..." hoặc "danh sách ..." => thống kê / liệt kê phân hệ tương ứng. */
    private static function entity(string $n, string $q): ?string
    {
        $best = null;
        $len = 0;
        foreach (Records::defs() as $key => $d) {
            foreach ([$d['title'], $d['one']] as $name) {
                $p = self::plain($name);
                if (mb_strlen($p) > $len && preg_match('/\b' . preg_quote($p, '/') . '\b/', $n) && Perm::can(Perm::of($d))) {
                    [$best, $len] = [$key, mb_strlen($p)];
                }
            }
        }
        if ($best === null || !preg_match('/bao nhieu|so luong|tong so|may |danh sach|liet ke|nhung |gan day|moi nhat|cac /', $n)) {
            return null;
        }
        $d = Records::def($best);
        // từ khoá còn lại (VD "ALAN Farm" trong "ALAN Farm có những sản phẩm gì") => lọc theo từ khoá nếu có kết quả
        $skip = array_merge(self::words(self::plain($d['title'] . ' ' . $d['one'])), ['san', 'pham', 'nhung', 'so', 'luong', 'tong', 'may', 'gan', 'day', 'moi', 'nhat', 'hien', 'he', 'thong', 'crm']);
        $rest = array_values(array_diff(self::words($n), $skip));
        $r = null;
        $kw = '';
        if ($rest) {
            $orig = preg_split('/\s+/u', $q);
            $plainOrig = array_map([self::class, 'plain'], $orig);
            $tokens = array_values(array_filter($orig, static fn ($w, $i) => in_array(preg_replace('/[^a-z0-9]/', '', $plainOrig[$i]), $rest, true), ARRAY_FILTER_USE_BOTH));
            foreach ([implode(' ', $tokens), ...$tokens] as $try) {
                if (mb_strlen($try) < 2) {
                    continue;
                }
                $t = AiTools::data('tra_cuu_du_lieu', ['loai' => $best, 'tu_khoa' => $try, 'so_dong' => 15]);
                if ($t['tong_so_ban_ghi_khop'] > 0) {
                    [$r, $kw] = [$t, $try];
                    break;
                }
            }
        }
        $r ??= AiTools::data('tra_cuu_du_lieu', ['loai' => $best, 'tu_khoa' => '', 'so_dong' => 10]);
        self::$used[] = 'tra_cuu_du_lieu';
        $out = $d['title'] . ($kw !== '' ? ' khớp "' . $kw . '"' : '') . ': ' . num($r['tong_so_ban_ghi_khop']) . ' bản ghi.';
        if ($kw === '' && isset($d['fields']['status'])) {
            $s = AiTools::data('thong_ke_du_lieu', ['loai' => $best, 'nhom_theo' => 'status']);
            $out .= "\nTheo trạng thái: " . implode(', ', array_map(static fn ($x) => $x['nhom'] . ' ' . num($x['so_ban_ghi']), $s['ket_qua']));
        }
        if ($r['dong']) {
            $out .= "\n" . ($kw !== "" ? "Danh sách" : "Mới nhất") . ":\n" . implode("\n", array_map(static function ($row) use ($d) {
                $label = $row[Records::colLabel($d, $d['label'])] ?? ('#' . $row['id']);
                return '• ' . $label;
            }, $r['dong']));
        }
        return $out;
    }

    /** Câu hỏi về công ty / thương hiệu / sản phẩm / liên hệ => kiến thức công ty + Kho tri thức. */
    private static function knowledge(string $n): ?string
    {
        return self::searchKnowledge($n, false);
    }

    /**
     * Tìm đoạn văn liên quan nhất trong Kho tri thức (theo quyền) và kiến thức công ty công khai.
     * @param bool $force true = câu hỏi rõ là về tài liệu: không thấy cũng trả lời "không thấy"
     */
    private static function searchKnowledge(string $n, bool $force): ?string
    {
        $words = self::words($n);
        if (!$words) {
            return null;
        }
        $chunks = [];
        if (Perm::can('docs') && Records::ready()) {
            foreach (Records::list('docs', ['limit' => 400])['rows'] as $doc) {
                foreach (self::split((string) ($doc['content'] ?? '')) as $c) {
                    $chunks[] = ['src' => $doc['title'] . (($doc['review'] ?? '') === 'Chờ duyệt' ? ' (chưa duyệt)' : ''), 'text' => $c['text'], 'head' => $c['head'], 'title' => self::plain((string) $doc['title'])];
                }
            }
        }
        foreach (self::split(Ai::knowledge()) as $c) {
            $chunks[] = ['src' => 'Thông tin công ty', 'text' => $c['text'], 'head' => $c['head'], 'title' => ''];
        }
        $scored = [];
        foreach ($chunks as $c) {
            $body = self::plain($c['text']);
            $p = $body . ' ' . self::plain($c['head']) . ' ' . $c['title'];
            $hit = 0;
            $score = 0.0;
            foreach ($words as $w) {
                $re = '/\b' . preg_quote($w, '/') . '\b/';
                if (preg_match($re, $p)) {
                    $hit++;
                    $score += min(3, mb_strlen($w)) * (preg_match($re, $body) ? 1 : 0.5);
                }
            }
            if (count($words) >= 2 && preg_match('/' . preg_quote(implode(' ', array_slice($words, 0, 2)), '/') . '/', $p)) {
                $score += 4; // cụm từ liền nhau
            }
            $need = count($words) >= 3 ? 2 : 1;
            if ($hit >= $need) {
                $scored[] = $c + ['score' => $score * ($hit / count($words)) / (1 + log(1 + mb_strlen($c['text']) / 400))];
            }
        }
        if (!$scored) {
            return $force ? 'Em chưa thấy tài liệu nào trong Kho tri thức khớp câu hỏi này. Anh/chị thử từ khoá khác hoặc xem mục Kho tri thức.' : null;
        }
        usort($scored, static fn ($a, $b) => $b['score'] <=> $a['score']);
        self::$used[] = 'tim_tai_lieu';
        $top = $scored[0]['score'];
        $groups = [];
        $seen = [];
        $k = 0;
        foreach ($scored as $c) {
            if ($k >= 5 || $c['score'] < $top * 0.45 || isset($seen[$c['text']])) {
                continue;
            }
            $seen[$c['text']] = true;
            $t = trim((string) preg_replace('/\*\*|__|`/', '', $c['text']));
            $groups[$c['src']][] = '• ' . (mb_strlen($t) > 600 ? mb_substr($t, 0, 600) . '…' : $t);
            $k++;
        }
        $out = [];
        foreach ($groups as $src => $lines) {
            $out[] = implode("\n", $lines) . "\n(Nguồn: " . $src . ')';
        }
        return "Theo thông tin trong hệ thống:\n\n" . implode("\n\n", $out);
    }

    /**
     * Cắt văn bản thành mẩu nhỏ: mỗi gạch đầu dòng / đoạn văn là một mẩu, kèm tiêu đề mục làm ngữ cảnh.
     * @return list<array{head:string,text:string}>
     */
    private static function split(string $text): array
    {
        $out = [];
        $head = '';
        foreach (preg_split('/\R{2,}|\R(?=#{1,4}\s)/u', $text) as $para) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', trim($para))), static fn ($l) => $l !== ''));
            if (!$lines) {
                continue;
            }
            if (preg_match('/^#{1,4}\s+(.+)$/u', $lines[0], $m)) {
                $head = trim($m[1]);
                array_shift($lines);
            }
            $ctx = $head;
            $buf = '';
            foreach ($lines as $l) {
                if (preg_match('/^(?:[-*•]|\d+[.)])\s+(.+)$/u', $l, $m)) { // gạch đầu dòng => mẩu riêng
                    if ($buf !== '') {
                        $out[] = ['head' => $head, 'text' => $buf];
                        $ctx = mb_strlen($buf) <= 80 ? $buf : $head;
                        $buf = '';
                    }
                    $out[] = ['head' => $ctx, 'text' => trim($m[1])];
                } else {
                    $buf .= ($buf !== '' ? ' ' : '') . $l;
                }
            }
            if ($buf !== '') {
                $out[] = ['head' => $head, 'text' => $buf];
            }
        }
        // bỏ dòng phiên bản / quá ngắn
        return array_values(array_filter($out, static fn ($c) => mb_strlen($c['text']) >= 25 && !preg_match('/^Phiên bản\s/u', $c['text'])
            && substr_count($c['text'], '|') < 3 && !str_ends_with($c['text'], ':')));
    }
}

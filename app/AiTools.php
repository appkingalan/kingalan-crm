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
        return match ($name) {
            'doanh_thu_san' => self::revenue($in),
            'ban_hang_trong_ngay' => self::liveDay($in),
            'san_pham_ban_chay' => self::topSkus($in),
            'tra_cuu_du_lieu' => self::lookup($in),
            'thong_ke_du_lieu' => self::stats($in),
            'kol_affiliate' => self::affiliate($in),
            'hop_thu_khach_hang' => self::inbox(),
            'tim_tai_lieu' => self::docs($in),
            'tao_cong_viec' => self::newTask($in),
            'cap_nhat_cong_viec' => self::updateTask($in),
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
        self::need(Perm::isManager() && (Perm::can('bao-cao') || Perm::can('tmdt')), 'doanh thu TMĐT (chỉ CEO / quản lý)');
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
                'doanh_thu_khach_tra' => self::money((float) $c['rev']), 'tien_ve_vi' => self::money((float) $c['payout']), 'phi_san' => self::money((float) $c['fee']),
                'chi_phi_quang_cao' => self::money((float) $c['cost']), 'gia_von' => self::money((float) $c['cogs']), 'vat' => self::money((float) $c['vat']),
                'lai' => self::money((float) $c['profit']), 'don_chua_co_so_ve_vi' => (int) $c['fin_none'], 'sku_thieu_gia_von' => (int) $c['missing_cost'],
            ];
        }
        $off = Metrics::offline($from, $to);
        $out = ['ky' => "$from → $to", 'cac_san' => $ch,
            'don_tay_dai_ly_si' => ['don' => $off['orders'], 'doanh_thu' => self::money($off['rev']), 'da_thu' => self::money($off['paid']), 'don_huy' => $off['cancelled']],
            'ghi_chu' => 'Doanh thu khách trả = giá bán × số lượng, không tính đơn huỷ/chưa thanh toán. Lãi = tiền về ví − VAT − giá vốn − quảng cáo. Đơn tay không có giá vốn/lãi.'];
        if ($m['total']) {
            $t = $m['total'];
            $out['tong_cac_san'] = ['don' => (int) $t['orders'], 'doanh_thu_khach_tra' => self::money($t['rev']), 'tien_ve_vi' => self::money($t['payout']),
                'chi_phi_quang_cao' => self::money($t['cost']), 'gia_von' => self::money($t['cogs']), 'lai' => self::money($t['profit'])];
        }
        [$pf, $pt] = Metrics::prevPeriod($from, $to);
        $prev = Metrics::marketplace($pf, $pt)['total'];
        if ($prev) {
            $out['ky_truoc_de_so_sanh'] = ['ky' => "$pf → $pt", 'don' => (int) $prev['orders'], 'doanh_thu_khach_tra' => self::money($prev['rev']), 'lai' => self::money($prev['profit'])];
        }
        return $out;
    }

    private static function liveDay(array $in): array
    {
        self::need(Perm::isManager() && (Perm::can('bao-cao') || Perm::can('tmdt')), 'doanh số bán hàng trên sàn (chỉ CEO / quản lý)');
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
        self::need(Perm::isManager() && (Perm::can('bao-cao') || Perm::can('tmdt') || Perm::can('kho')), 'doanh số sản phẩm bán chạy (chỉ CEO / quản lý)');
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
        self::need(Perm::can($d['module']), $d['title']);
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
        $res = Records::list($d['key'], ['q' => (string) ($in['tu_khoa'] ?? ''), 'filters' => $filters, 'limit' => $n]);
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
            'link' => url('ql', ['e' => $d['key']])];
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
        self::need(Perm::isManager() && (Perm::can('marketing') || Perm::can('tmdt')), 'doanh số KOL/KOC & Affiliate (chỉ CEO / quản lý)');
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

    private static function inbox(): array
    {
        self::need(Perm::can('kinh-doanh') || Perm::can('tmdt'), 'hộp thư khách hàng');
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
        self::need(Perm::can('tri-thuc'), 'Kho tri thức');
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
        self::need(Perm::can($d['module']), $d['title']);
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

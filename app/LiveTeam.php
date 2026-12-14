<?php
declare(strict_types=1);

/**
 * Setup team Live (AI AGENT KA): khung giờ vàng từ đơn thật theo giờ, chọn ca, cơ cấu nhân sự, lịch ca, chia quỹ lương, KPI.
 * Tính bằng số liệu thật, không cần khoá AI; có khoá AI thì agent nhận xét thêm. Thông số lưu ở ka_settings team_live_cfg.
 */
final class LiveTeam
{
    /** Thông số mặc định theo yêu cầu CEO (14/12/2026). */
    public const DEFAULTS = [
        'so_ca' => 3, 'gio_moi_ca' => 4, 'quy_luong' => 60000000, 'luong_lead' => 18000000, 'tuong_tac_gio_hot' => 2,
        'dem_sale_thang' => 2, 'phu_cap_dem_sale' => 400000, 'luong_toi_thieu' => 5310000, 'ngay_cong' => 26,
        'he_so_host' => 1.5, 'ty_le_kpi' => 25, 'ca_som_nhat' => 7,
    ];

    public static function cfg(array $in = []): array
    {
        $saved = json_decode((string) Settings::get('team_live_cfg'), true) ?: [];
        $c = self::DEFAULTS;
        foreach ($c as $k => $v) {
            $raw = $in[$k] ?? $saved[$k] ?? null;
            if ($raw === null || $raw === '') {
                continue;
            }
            $num = (float) str_replace([',', '.', ' '], ['', '', ''], (string) $raw);
            if (in_array($k, ['he_so_host'], true)) {
                $num = (float) str_replace(',', '.', (string) $raw);
            }
            $c[$k] = is_int($v) ? (int) $num : $num;
        }
        $c['so_ca'] = max(1, min(4, $c['so_ca']));
        $c['gio_moi_ca'] = max(2, min(6, $c['gio_moi_ca']));
        $c['tuong_tac_gio_hot'] = max(1, min(4, $c['tuong_tac_gio_hot']));
        $c['ngay_cong'] = max(20, min(30, $c['ngay_cong']));
        $c['ca_som_nhat'] = max(0, min(12, $c['ca_som_nhat']));
        return $c;
    }

    public static function save(array $c): void
    {
        Settings::set('team_live_cfg', json_encode(array_intersect_key($c, self::DEFAULTS), JSON_UNESCAPED_UNICODE));
    }

    /** Đơn và doanh thu (khách trả) theo giờ, 60 ngày qua, TikTok Shop + Shopee. */
    public static function hourly(int $days = 60): array
    {
        $h = array_fill(0, 24, ['orders' => 0, 'rev' => 0.0]);
        $pdo = Users::pdo();
        $n = 0;
        if ($pdo) {
            foreach (Metrics::SOURCES as [$table, $excluded]) {
                try {
                    $st = $pdo->prepare("SELECT create_time, items_json FROM {$table} WHERE create_time >= ? AND order_status NOT IN {$excluded}");
                    $st->execute([time() - $days * 86400]);
                    foreach ($st as $r) {
                        $g = (int) date('G', (int) $r['create_time']);
                        $h[$g]['orders']++;
                        $h[$g]['rev'] += Metrics::orderValue($r['items_json']);
                        $n++;
                    }
                } catch (Throwable) {
                }
            }
        }
        return ['hours' => $h, 'orders' => $n, 'days' => $days];
    }

    /** Chọn các ca không chồng nhau có doanh thu cao nhất (bắt đầu từ ca_som_nhat, kết thúc ≤ 24h). */
    public static function pickShifts(array $hours, int $count, int $len, int $earliest): array
    {
        $tot = array_sum(array_column($hours, 'rev'));
        $score = static fn (int $s) => array_sum(array_map(static fn ($i) => $tot > 0 ? $hours[$i]['rev'] : (in_array($i, [9, 10, 11, 12, 19, 20, 21, 22], true) ? 2 : 1), range($s, $s + $len - 1)));
        $starts = range($earliest, 24 - $len);
        $best = [];
        $bestV = -1;
        $walk = static function (array $chosen, int $from) use (&$walk, &$best, &$bestV, $starts, $count, $len, $score): void {
            if (count($chosen) === $count) {
                $v = array_sum(array_map($score, $chosen));
                if ($v > $bestV) {
                    $bestV = $v;
                    $best = $chosen;
                }
                return;
            }
            foreach ($starts as $s) {
                if ($s >= $from) {
                    $walk([...$chosen, $s], $s + $len);
                }
            }
        };
        $walk([], $earliest);
        return $best ?: [9, 14, 19];
    }

    /** Toàn bộ phương án. */
    public static function plan(array $in = []): array
    {
        $c = self::cfg($in);
        $hd = self::hourly();
        $hours = $hd['hours'];
        $tot = array_sum(array_column($hours, 'rev'));
        $starts = $tot <= 0 && $c['so_ca'] === 3 && $c['gio_moi_ca'] === 4 ? [9, 14, 19] : self::pickShifts($hours, $c['so_ca'], $c['gio_moi_ca'], $c['ca_som_nhat']);
        $live = [];
        foreach ($starts as $s) {
            foreach (range($s, $s + $c['gio_moi_ca'] - 1) as $i) {
                $live[$i] = $hours[$i]['rev'];
            }
        }
        // Giờ hot: các giờ trong ca có doanh thu ≥ 1,25 lần trung bình các giờ live (ít nhất 3 giờ cao nhất)
        arsort($live);
        $avg = $live ? array_sum($live) / count($live) : 0;
        $hot = array_keys(array_filter($live, static fn ($v) => $avg > 0 && $v >= $avg * 1.25));
        if ($tot <= 0) {
            // Chưa có dữ liệu: giờ cao điểm phổ biến của live TMĐT (trưa và tối)
            $hot = array_values(array_intersect([11, 12, 20, 21, 22], array_keys($live)));
        }
        if (count($hot) < 3) {
            $hot = array_slice(array_keys($live), 0, 3);
        }
        sort($hot);
        $shifts = [];
        $slotsI = 0;
        foreach ($starts as $k => $s) {
            $e = $s + $c['gio_moi_ca'];
            $hh = array_values(array_filter($hot, static fn ($x) => $x >= $s && $x < $e));
            $rev = array_sum(array_map(static fn ($i) => $hours[$i]['rev'], range($s, $e - 1)));
            $ord = array_sum(array_map(static fn ($i) => $hours[$i]['orders'], range($s, $e - 1)));
            $ti = $hh ? $c['tuong_tac_gio_hot'] : 1;
            $slotsI += $ti;
            $shifts[] = ['ten' => 'Ca ' . ($k + 1), 'tu' => $s, 'den' => $e, 'gio_hot' => $hh, 'host' => 1, 'tuong_tac' => $ti,
                'ti_trong_dt' => $tot > 0 ? round($rev / $tot * 100, 1) : null, 'dt_moi_gio_hien_tai' => $hd['days'] > 0 ? round($rev / $hd['days'] / $c['gio_moi_ca']) : 0,
                'don_moi_ngay' => $hd['days'] > 0 ? round($ord / $hd['days'], 1) : 0];
        }
        $off = 30 / $c['ngay_cong'];
        $nHost = $c['so_ca']; // lead live thay host vào ngày nghỉ
        $nInter = (int) ceil($slotsI / 2 * $off - 0.15); // tương tác làm 2 ca / ngày (8 tiếng)
        // Lương: quỹ − lead − dự phòng đêm sale, chia theo hệ số host / tương tác, không thấp hơn lương tối thiểu vùng
        $reserve = $c['dem_sale_thang'] * 2 * $c['phu_cap_dem_sale'];
        $rest = $c['quy_luong'] - $c['luong_lead'] - $reserve;
        $unit = $rest / ($nHost * $c['he_so_host'] + $nInter);
        $sInter = (int) (floor($unit / 100000) * 100000);
        $sHost = (int) (floor($unit * $c['he_so_host'] / 100000) * 100000);
        $warn = [];
        if ($sInter < $c['luong_toi_thieu']) {
            // Không trả thấp hơn lương tối thiểu vùng I: nâng tương tác, phần còn lại chia cho host
            $sInter = (int) (ceil($c['luong_toi_thieu'] / 100000) * 100000);
            $sHost = (int) (floor(($rest - $nInter * $sInter) / $nHost / 100000) * 100000);
            $warn[] = 'Lương tương tác để bằng mức tối thiểu vùng I (' . vnd($c['luong_toi_thieu']) . ', làm tròn ' . vnd($sInter) . ').';
        }
        if ($sHost < 7000000) {
            $warn[] = 'Lương host ' . vnd($sHost) . ' thấp so với mặt bằng host livestream; nên tăng quỹ, giảm số tương tác (cho làm bán thời gian giờ hot) hoặc trả thêm hoa hồng theo doanh thu live ngoài quỹ.';
        }
        $used = $c['luong_lead'] + $nHost * $sHost + $nInter * $sInter + $reserve;
        $kpi = $c['ty_le_kpi'] / 100;
        // Phần cố định không thấp hơn lương tối thiểu vùng (luật lao động), phần còn lại là thưởng KPI
        $fix = static fn (int|float $l): int => (int) min($l, max(round($l * (1 - $kpi), -5), ceil($c['luong_toi_thieu'] / 100000) * 100000));
        $roles = [
            ['vi_tri' => 'Leader live (kiêm host dự phòng)', 'so_nguoi' => 1, 'luong' => $c['luong_lead'], 'co_dinh' => $fix($c['luong_lead']), 'thuong_kpi' => $c['luong_lead'] - $fix($c['luong_lead'])],
            ['vi_tri' => 'Host live (mỗi ca 1 host)', 'so_nguoi' => $nHost, 'luong' => $sHost, 'co_dinh' => $fix($sHost), 'thuong_kpi' => $sHost - $fix($sHost)],
            ['vi_tri' => 'Tương tác / trợ live (2 ca / ngày)', 'so_nguoi' => $nInter, 'luong' => $sInter, 'co_dinh' => $fix($sInter), 'thuong_kpi' => $sInter - $fix($sInter)],
        ];
        $base = array_sum(array_map(static fn ($s) => $s['dt_moi_gio_hien_tai'] * $c['gio_moi_ca'], $shifts));
        return ['cfg' => $c, 'du_lieu' => ['so_don' => $hd['orders'], 'so_ngay' => $hd['days'], 'theo_gio' => $hours], 'ca' => $shifts, 'gio_hot' => $hot,
            'nhan_su' => $roles, 'tong_nguoi' => 1 + $nHost + $nInter, 'du_phong_dem_sale' => $reserve, 'tong_chi' => $used, 'con_du' => $c['quy_luong'] - $used,
            'canh_bao' => $warn, 'dt_ngay_khung_live_hien_tai' => $base, 'sale_days' => Agents::saleDays(3)];
    }

    /** Bản phân tích dạng văn bản (lưu trong lượt chạy agent). */
    public static function text(array $p): string
    {
        $c = $p['cfg'];
        $hh = static fn (int $h) => sprintf('%02d:00', $h % 24);
        $L = [];
        $L[] = 'SETUP TEAM LIVE · ' . date('d/m/Y');
        $L[] = 'Đầu vào: ' . $c['so_ca'] . ' ca/ngày × ' . $c['gio_moi_ca'] . ' tiếng; ngày sale thêm ca 23:00–02:00; giờ hot ' . $c['tuong_tac_gio_hot'] . ' bạn tương tác; quỹ lương ' . vnd($c['quy_luong']) . '/tháng, lead ' . vnd($c['luong_lead']) . '.';
        $L[] = $p['du_lieu']['so_don'] > 0 ? 'Khung giờ chọn từ ' . number_format($p['du_lieu']['so_don'], 0, ',', '.') . ' đơn thật TikTok Shop + Shopee ' . $p['du_lieu']['so_ngay'] . ' ngày qua (doanh thu khách trả theo giờ đặt đơn).'
            : 'Chưa có dữ liệu đơn theo giờ: dùng khung giờ phổ biến (sáng 9–13, tối 19–23).';
        $L[] = '';
        $L[] = '1) LỊCH CA MỖI NGÀY';
        foreach ($p['ca'] as $s) {
            $L[] = '• ' . $s['ten'] . ': ' . $hh($s['tu']) . '–' . $hh($s['den']) . ' · 1 host + ' . $s['tuong_tac'] . ' tương tác'
                . ($s['gio_hot'] ? ' · giờ hot ' . implode(', ', array_map($hh, $s['gio_hot'])) : '')
                . ($s['ti_trong_dt'] !== null ? ' · chiếm ' . number_format($s['ti_trong_dt'], 1, ',', '.') . '% doanh thu ngày, hiện ~' . vnd($s['dt_moi_gio_hien_tai']) . '/giờ' : '');
        }
        $L[] = '• Ngày sale (' . implode(', ', array_map(static fn ($d) => $d[1], $p['sale_days'])) . '): thêm ca đêm 23:00–02:00, 1 host + 1 tương tác (luân phiên, nghỉ bù sáng hôm sau), phụ cấp ' . vnd($c['phu_cap_dem_sale']) . '/người/đêm.';
        $L[] = '• Giờ hot (doanh thu ≥ 1,25 lần trung bình các giờ live): ' . implode(', ', array_map($hh, $p['gio_hot'])) . ' → ' . $c['tuong_tac_gio_hot'] . ' bạn tương tác: 1 bạn trả lời bình luận / chốt đơn, 1 bạn ghim sản phẩm, tung voucher, flash sale, theo dõi tồn.';
        $L[] = '';
        $L[] = '2) CƠ CẤU NHÂN SỰ (' . $p['tong_nguoi'] . ' người)';
        foreach ($p['nhan_su'] as $r) {
            $L[] = '• ' . $r['vi_tri'] . ': ' . $r['so_nguoi'] . ' người × ' . vnd($r['luong']) . ($r['thuong_kpi'] > 0 ? ' (cố định ' . vnd($r['co_dinh']) . ' + thưởng KPI tối đa ' . vnd($r['thuong_kpi']) . ')' : ' (lương cố định bằng mức tối thiểu; thưởng KPI lấy từ quỹ dư)');
        }
        $L[] = '• Host live 1 ca (4 tiếng) / ngày, 4 tiếng còn lại chuẩn bị kịch bản, quay clip ngắn kéo người xem vào live. Tương tác làm 2 ca / ngày (8 tiếng). Mỗi người nghỉ ' . (30 - $c['ngay_cong']) . ' ngày / tháng, xếp lệch nhau; ngày host nghỉ thì lead lên live.';
        $L[] = '';
        $L[] = '3) QUỸ LƯƠNG';
        $L[] = '• Lead ' . vnd($c['luong_lead']) . ' + host ' . vnd($p['nhan_su'][1]['so_nguoi'] * $p['nhan_su'][1]['luong']) . ' + tương tác ' . vnd($p['nhan_su'][2]['so_nguoi'] * $p['nhan_su'][2]['luong']) . ' + dự phòng ca đêm sale ' . vnd($p['du_phong_dem_sale'])
            . ' = ' . vnd($p['tong_chi']) . ' / ' . vnd($c['quy_luong']) . ($p['con_du'] > 0 ? ' (dư ' . vnd($p['con_du']) . ' làm quỹ thưởng tháng vượt KPI)' : '');
        foreach ($p['canh_bao'] as $w) {
            $L[] = '• Lưu ý: ' . $w;
        }
        $L[] = '';
        $L[] = '4) KPI';
        $tgt = $p['dt_ngay_khung_live_hien_tai'];
        $L[] = '• Leader: doanh thu live cả tháng' . ($tgt > 0 ? ' (mốc hiện tại các khung giờ live ~' . vnd($tgt * 30) . '/tháng; mục tiêu +30% sau 3 tháng)' : '') . '; đúng lịch 100% ca; tỉ lệ chuyển đổi người xem → đơn; đào tạo host; báo cáo sau mỗi ca.';
        $L[] = '• Host: doanh thu / giờ live của ca mình (mốc từng ca ở mục 1, mục tiêu +20%), thời gian xem trung bình ≥ 1 phút, tỉ lệ bấm sản phẩm, 2 clip ngắn / ngày.';
        $L[] = '• Tương tác: trả lời 100% bình luận hỏi giá / hỏi hàng trong 1 phút, ghim sản phẩm và tung voucher đúng kịch bản, 0 lỗi sai giá / hết hàng trên live, ghi số liệu ca (người xem, đơn, doanh thu).';
        $L[] = '• Thưởng KPI (' . $c['ty_le_kpi'] . '% lương): đạt 100% KPI nhận đủ; dưới 70% không nhận; giữa thì tính theo tỉ lệ.';
        $L[] = '';
        $L[] = '5) VIỆC CẦN LÀM ĐỂ DỰNG TEAM';
        $L[] = '• Tuyển ' . $p['nhan_su'][1]['so_nguoi'] . ' host + ' . $p['nhan_su'][2]['so_nguoi'] . ' tương tác (tạo tin ở Nhân sự › Tuyển dụng); lead chọn trước và tham gia phỏng vấn.';
        $L[] = '• Chuẩn bị phòng live: 2 bộ đèn, 2 điện thoại / máy quay, mạng dự phòng, kệ trưng bày Q.P theo SKU chủ lực.';
        $L[] = '• Kịch bản live theo khung giờ: ca hot chạy flash sale và combo, ca thấp điểm kể chuyện sản phẩm, demo, trả lời đánh giá (dùng Agent Livestream & KOC để soạn).';
        $L[] = '• 2 tuần đầu: chạy đủ ca, ghi số liệu từng ca, cuối tuần 2 xem lại giờ nào hiệu quả thấp để dời ca.';
        return implode("\n", $L);
    }
}

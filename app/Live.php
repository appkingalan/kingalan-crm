<?php
declare(strict_types=1);

/**
 * Thay dữ liệu mẫu của từng trang (app/pages.php) bằng số liệu thật từ MySQL.
 * Giữ nguyên cấu trúc 'stats' / 'table' / 'side' / 'chart' nên các giao diện hiện có tự hiện số thật.
 * Chưa nối được DB => khung trống + lời nhắn 'offline' (không còn dữ liệu mẫu).
 */
final class Live
{
    public static function apply(string $page, array $info): array
    {
        // Không có dữ liệu mẫu: chưa nối CSDL / lỗi truy vấn => khung trống kèm lời nhắn thật.
        $info += ['stats' => [], 'table' => null, 'side' => null, 'buttons' => []];
        if (!Records::ready()) {
            return $info + ['offline' => 'Chưa kết nối được cơ sở dữ liệu nên chưa có số liệu. Kiểm tra DB_* trong file .env trên máy chủ.'];
        }
        $fn = 'p_' . str_replace('-', '_', $page);
        if (!method_exists(self::class, $fn)) {
            return $info;
        }
        try {
            $real = self::$fn($info);
            return array_merge($info, $real, ['real' => true]);
        } catch (Throwable $e) {
            error_log('Live ' . $page . ': ' . $e->getMessage());
            return $info + ['offline' => 'Không tải được số liệu (lỗi đã ghi vào nhật ký máy chủ). Thử tải lại trang.'];
        }
    }

    // ------------------------------------------------------------------ Tiện ích

    private static function n(string $sql, array $p = []): float
    {
        return Records::scalar($sql, $p);
    }

    private static function add(string $e, array $prefill = []): string
    {
        return url('ql', ['e' => $e, 'new' => 1] + $prefill + ['back' => $_SERVER['REQUEST_URI'] ?? '']);
    }

    private static function open(string $e, int $id): string
    {
        return url('ql', ['e' => $e, 'id' => $id, 'back' => $_SERVER['REQUEST_URI'] ?? '']);
    }

    /** Ô bảng theo quy ước cell_html. */
    public static function cell(array $d, string $col, array $row): string
    {
        $v = $row[$col] ?? null;
        if ($v === null || $v === '') {
            return '—';
        }
        $f = $d['fields'][$col] ?? [];
        if (!empty($f['image'])) {
            if (!Records::fileOk((string) $v)) {
                return '—';
            }
            return 'img|' . url('tep', ['e' => $d['key'], 'id' => $row['id'], 'f' => $col, 'xem' => 1, 'nho' => 1, 'v' => substr(md5((string) $v), 0, 6)]);
        }
        return match (Records::colType($d, $col)) {
            'money' => vnd((float) $v),
            'number' => num((float) $v, fmod((float) $v, 1) ? 2 : 0),
            'number1' => num((float) $v, 1),
            'percent' => '%' . (int) round(min(100, (float) $v)),
            'date' => date('d/m/Y', strtotime((string) $v)),
            'datetime' => date('d/m H:i', strtotime((string) $v)),
            'user' => Users::names()[$v] ?? (string) $v,
            'ref' => Records::options($f['ref'])[(int) $v] ?? '#' . $v,
            'select' => ($t = Records::tone((string) $v)) ? $t . '|' . $v : (string) $v,
            default => mb_strimwidth((string) $v, 0, 70, '…'),
        };
    }

    /** Bảng dữ liệu thật theo một thực thể. */
    private static function table(string $e, string $title, array $cols, array $o = [], array $prefill = []): array
    {
        $d = Records::def($e);
        $rows = Records::rows($e, $o + ['limit' => 8]);
        return [
            'title' => $title, 'real' => true,
            'cols' => array_map(static fn ($c) => Records::colLabel($d, $c), $cols),
            'rows' => array_map(static fn ($r) => array_map(static fn ($c) => self::cell($d, $c, $r), $cols), $rows),
            'links' => array_map(static fn ($r) => self::open($e, (int) $r['id']), $rows),
            'add' => self::add($e, $prefill), 'more' => url('ql', ['e' => $e]),
            'empty' => 'Chưa có ' . $d['one'] . ' nào.',
        ];
    }

    private static function side(string $title, array $items, array $links = [], string $more = '', string $empty = 'Chưa có dữ liệu.'): array
    {
        return ['title' => $title, 'items' => $items, 'links' => $links, 'more' => $more, 'real' => true, 'empty' => $empty];
    }

    private static function month(): string
    {
        return date('Y-m-01');
    }

    /** 6 tháng gần nhất: ['labels' => ['T7',...], 'keys' => ['2026-07',...]] */
    public static function months(int $n = 6): array
    {
        $labels = $keys = [];
        for ($i = $n - 1; $i >= 0; $i--) {
            $t = strtotime(date('Y-m-01') . " -$i month");
            $keys[] = date('Y-m', $t);
            $labels[] = 'T' . date('n', $t);
        }
        return ['labels' => $labels, 'keys' => $keys];
    }

    /** Doanh thu theo tháng: đơn tay (ka_orders) + TikTok Shop + Shopee. */
    public static function revenueByMonth(int $n = 6): array
    {
        $m = self::months($n);
        $vals = array_fill_keys($m['keys'], 0.0);
        $from = $m['keys'][0] . '-01';
        foreach (Records::query("SELECT DATE_FORMAT(order_date,'%Y-%m') k, SUM(total) v FROM ka_orders WHERE order_date >= ? AND status <> 'Đã huỷ' GROUP BY k", [$from]) as $r) {
            if (isset($vals[$r['k']])) { $vals[$r['k']] += (float) $r['v']; }
        }
        // Sàn TMĐT: doanh thu tổng (khách trả) cùng định nghĩa với trang Quảng cáo (Metrics::orderValue).
        foreach (Metrics::byMonth(strtotime($from)) as $byMonth) {
            foreach ($byMonth as $k => $v) {
                if (isset($vals[$k])) { $vals[$k] += $v; }
            }
        }
        return ['labels' => $m['labels'], 'values' => array_values($vals), 'keys' => $m['keys']];
    }

    private static function stat(string $label, string $value, string $note = '', string $trend = 'flat'): array
    {
        return [$label, $value, $note, $trend];
    }

    // ------------------------------------------------------------------ Công việc

    private static function p_cong_viec(array $info): array
    {
        $me = Perm::me()['username'];
        $open = "status NOT IN ('Hoàn thành','Tạm dừng')";
        $mine = self::n("SELECT COUNT(*) FROM ka_tasks WHERE assignee = ? AND $open", [$me]);
        $mineToday = self::n("SELECT COUNT(*) FROM ka_tasks WHERE assignee = ? AND $open AND DATE(deadline) = CURDATE()", [$me]);
        $all = self::n("SELECT COUNT(*) FROM ka_tasks WHERE $open");
        $week = self::n('SELECT COUNT(*) FROM ka_tasks WHERE created_at >= NOW() - INTERVAL 7 DAY');
        $wait = self::n("SELECT COUNT(*) FROM ka_tasks WHERE status = 'Chờ duyệt'");
        $late = self::n("SELECT COUNT(*) FROM ka_tasks WHERE $open AND deadline < NOW()");
        $projects = Records::query("SELECT p.id, p.name, p.progress, (SELECT COUNT(*) FROM ka_tasks t WHERE t.project_id = p.id AND t.status <> 'Hoàn thành') open_tasks
            FROM ka_projects p WHERE p.status NOT IN ('Hoàn thành','Tạm dừng') ORDER BY p.deadline IS NULL, p.deadline LIMIT 5");
        return [
            'stats' => [
                self::stat('Việc của tôi', num($mine), num($mineToday) . ' việc hạn hôm nay'),
                self::stat('Đang xử lý (toàn công ty)', num($all), '+' . num($week) . ' việc mới trong 7 ngày', 'up'),
                self::stat('Chờ duyệt', num($wait), 'việc chờ xác nhận hoàn thành'),
                self::stat('Quá hạn', num($late), $late ? 'cần xử lý ngay' : 'không có việc trễ hạn', $late ? 'down' : 'flat'),
            ],
            'table' => self::table('tasks', 'Việc ưu tiên', ['title', 'assignee', 'department_id', 'deadline', 'status'], ['where' => "t.status <> 'Hoàn thành'"]),
            'side' => self::side('Dự án đang chạy', array_map(static fn ($p) => [$p['name'], num((float) $p['progress']) . '% · ' . $p['open_tasks'] . ' việc đang mở'], $projects),
                array_map(static fn ($p) => self::open('projects', (int) $p['id']), $projects), url('ql', ['e' => 'projects']), 'Chưa có dự án.'),
            'buttons' => [['Giao việc mới', self::add('tasks'), 'plus'], ['Việc của tôi', url('ql', ['e' => 'tasks', 'mine' => 1]), 'user'], ['Tất cả công việc', url('ql', ['e' => 'tasks']), 'tasks']],
        ];
    }

    private static function p_du_an(array $info): array
    {
        $running = self::n("SELECT COUNT(*) FROM ka_projects WHERE status NOT IN ('Hoàn thành','Tạm dừng')");
        $ok = self::n("SELECT COUNT(*) FROM ka_projects WHERE status IN ('Đúng tiến độ','Lên kế hoạch')");
        $late = self::n("SELECT COUNT(*) FROM ka_projects WHERE status = 'Chậm tiến độ' OR (status NOT IN ('Hoàn thành','Tạm dừng') AND deadline < CURDATE())");
        $done = self::n("SELECT COUNT(*) FROM ka_projects WHERE status = 'Hoàn thành' AND YEAR(updated_at) = YEAR(CURDATE())");
        $paused = self::n("SELECT COUNT(*) FROM ka_projects WHERE status = 'Tạm dừng'");
        $soon = Records::query("SELECT 'tasks' e, id, title n, deadline d FROM ka_tasks WHERE status <> 'Hoàn thành' AND deadline >= NOW()
            UNION ALL SELECT 'projects', id, name, deadline FROM ka_projects WHERE status <> 'Hoàn thành' AND deadline >= CURDATE() ORDER BY d LIMIT 5");
        return [
            'stats' => [
                self::stat('Dự án đang chạy', num($running), num(self::n("SELECT COUNT(*) FROM ka_projects WHERE created_at >= ?", [self::month()])) . ' dự án mới trong tháng'),
                self::stat('Đúng tiến độ', num($ok), $running ? num(100 * $ok / max(1, $running)) . '%' : ''),
                self::stat('Chậm tiến độ', num($late), $late ? 'cần họp xử lý' : '', $late ? 'down' : 'flat'),
                self::stat('Hoàn thành năm ' . date('Y'), num($done)),
            ],
            'table' => self::table('projects', 'Dự án trọng điểm', ['name', 'owner', 'deadline', 'progress', 'status'], ['where' => "t.status <> 'Hoàn thành'"]),
            'side' => self::side('Mốc sắp tới', array_map(static fn ($r) => [$r['n'], date('d/m', strtotime($r['d'])) . ' · ' . ($r['e'] === 'tasks' ? 'Công việc' : 'Dự án')], $soon),
                array_map(static fn ($r) => self::open($r['e'], (int) $r['id']), $soon), '', 'Không có mốc nào sắp tới.'),
            'cards' => Records::rows('projects', ['where' => "t.status <> 'Hoàn thành'", 'limit' => 3]),
            'donut' => [['Đúng tiến độ', $ok, '#46d35a'], ['Chậm tiến độ', $late, '#f2c351'], ['Tạm dừng', $paused, '#b9c2d6']],
            'buttons' => [['Tạo dự án', self::add('projects'), 'plus'], ['Tất cả dự án', url('ql', ['e' => 'projects']), 'layers']],
        ];
    }

    private static function p_phe_duyet(array $info): array
    {
        $me = Perm::me()['username'];
        $mineWhere = Perm::isAdmin() ? "(approver = ? OR approver IS NULL)" : 'approver = ?';
        $wait = self::n("SELECT COUNT(*) FROM ka_approvals WHERE status = 'Chờ duyệt' AND $mineWhere", [$me]);
        $urgent = self::n("SELECT COUNT(*) FROM ka_approvals WHERE status = 'Chờ duyệt' AND level = 'Khẩn cấp' AND $mineWhere", [$me]);
        $recent = Records::rows('approvals', ['where' => "t.status <> 'Chờ duyệt'", 'order' => 'updated_at DESC', 'limit' => 5]);
        $sc = Perm::rowScope(Records::def('approvals')) ?? ['1 = 1', []]; // nhân viên: chỉ đếm đề xuất của mình
        return [
            'stats' => [
                self::stat('Chờ tôi duyệt', num($wait), $urgent ? num($urgent) . ' khẩn' : ''),
                self::stat('Đã duyệt 7 ngày', num(self::n("SELECT COUNT(*) FROM ka_approvals t WHERE status = 'Đã duyệt' AND updated_at >= NOW() - INTERVAL 7 DAY AND {$sc[0]}", $sc[1]))),
                self::stat('Từ chối 7 ngày', num(self::n("SELECT COUNT(*) FROM ka_approvals t WHERE status = 'Từ chối' AND updated_at >= NOW() - INTERVAL 7 DAY AND {$sc[0]}", $sc[1]))),
                self::stat('Giá trị đang chờ', money_short(self::n("SELECT COALESCE(SUM(amount),0) FROM ka_approvals t WHERE status = 'Chờ duyệt' AND {$sc[0]}", $sc[1]))),
            ],
            'table' => self::table('approvals', 'Đề xuất chờ duyệt', ['title', 'created_by', 'amount', 'created_at', 'level'], ['where' => "t.status = 'Chờ duyệt'", 'limit' => 20]),
            'side' => self::side('Vừa xử lý', array_map(static fn ($r) => [$r['title'], $r['status'] . ' · ' . (Users::names()[$r['approver']] ?? '—')], $recent),
                array_map(static fn ($r) => self::open('approvals', (int) $r['id']), $recent), url('ql', ['e' => 'approvals'])),
            'buttons' => [['Gửi đề xuất', self::add('approvals'), 'plus'], ['Tất cả đề xuất', url('ql', ['e' => 'approvals']), 'shield']],
        ];
    }

    private static function p_danh_ba(array $info): array
    {
        $users = Users::all(true);
        $depts = Records::options('departments');
        $online = array_filter($users, static fn ($u) => $u['last_seen'] && strtotime($u['last_seen']) > time() - 600);
        return [
            'stats' => [
                self::stat('Nhân sự có tài khoản', num(count($users)), num(count($online)) . ' đang trực tuyến'),
                self::stat('Đại lý & NPP', num(self::n("SELECT COUNT(*) FROM ka_customers WHERE kind IN ('Đại lý','Nhà phân phối')"))),
                self::stat('Nhà cung cấp', num(self::n('SELECT COUNT(*) FROM ka_suppliers'))),
                self::stat('Đối tác khác', num(self::n('SELECT COUNT(*) FROM ka_contacts'))),
            ],
            'table' => ['title' => 'Nhân sự công ty', 'real' => true, 'cols' => ['Họ tên', 'Chức vụ', 'Phòng ban', 'Điện thoại', 'Trạng thái'],
                'rows' => array_map(static fn ($u) => [$u['name'], $u['role'], $depts[(int) $u['department_id']] ?? '—', $u['phone'] ?: '—',
                    $u['last_seen'] && strtotime($u['last_seen']) > time() - 600 ? 'ok|Trực tuyến' : 'info|' . ($u['last_seen'] ? Notify::ago($u['last_seen']) : 'Chưa đăng nhập')], $users),
                'links' => Perm::can('chat') ? array_map(static fn ($u) => url('chat', ['dm' => $u['username']]), $users) : [],
                'add' => Perm::isAdmin() ? url('tai-khoan', ['new' => 1]) : '', 'more' => Perm::isAdmin() ? url('tai-khoan') : ''],
            'side' => (static function () {
                $rows = Records::rows('contacts', ['limit' => 6, 'order' => 'created_at DESC']);
                return self::side('Đối tác mới thêm', array_map(static fn ($r) => [$r['name'], trim(($r['company'] ?? '') . ' · ' . ($r['phone'] ?? ''), ' ·')], $rows),
                    array_map(static fn ($r) => self::open('contacts', (int) $r['id']), $rows), url('ql', ['e' => 'contacts']));
            })(),
            'buttons' => [['Thêm liên hệ', self::add('contacts'), 'plus'], ['Danh bạ đối tác', url('ql', ['e' => 'contacts']), 'contacts']],
        ];
    }

    private static function p_ho_tro(array $info): array
    {
        $faq = [
            ['Thêm nhân viên và cấp quyền?', 'Quản trị vào menu tài khoản (góc phải) › Tài khoản & phân quyền › Thêm tài khoản.'],
            ['Giao việc cho nhân viên?', 'Mở Công việc › Giao việc mới, chọn người nhận và hạn. Người nhận có thông báo ngay.'],
            ['Xuất dữ liệu ra Excel?', 'Mở danh sách bất kỳ (VD: Khách hàng) › nút Xuất Excel. Bộ lọc đang chọn sẽ được áp dụng.'],
            ['Đổi mật khẩu?', 'Menu tài khoản › Đổi mật khẩu. Quên mật khẩu: nhờ Quản trị đặt lại trong Tài khoản & phân quyền.'],
        ];
        return [
            'stats' => [
                self::stat('Yêu cầu mới', num(self::n("SELECT COUNT(*) FROM ka_tickets WHERE status = 'Mới'"))),
                self::stat('Đang xử lý', num(self::n("SELECT COUNT(*) FROM ka_tickets WHERE status = 'Đang xử lý'"))),
                self::stat('Đã xử lý 30 ngày', num(self::n("SELECT COUNT(*) FROM ka_tickets WHERE status = 'Đã xử lý' AND updated_at >= NOW() - INTERVAL 30 DAY"))),
            ],
            'table' => self::table('tickets', 'Yêu cầu hỗ trợ', ['title', 'created_by', 'priority', 'status']),
            'side' => self::side('Câu hỏi thường gặp', $faq),
            'buttons' => [['Gửi yêu cầu hỗ trợ', self::add('tickets'), 'plus']],
        ];
    }

    // ------------------------------------------------------------------ Kinh doanh

    public static function salesNumbers(): array
    {
        $m = self::month();
        $prev = date('Y-m-01', strtotime($m . ' -1 month'));
        return [
            'month' => self::n("SELECT COALESCE(SUM(total),0) FROM ka_orders WHERE order_date >= ? AND status <> 'Đã huỷ'", [$m]),
            'prev' => self::n("SELECT COALESCE(SUM(total),0) FROM ka_orders WHERE order_date >= ? AND order_date < ? AND status <> 'Đã huỷ'", [$prev, $m]),
            'orders' => self::n("SELECT COUNT(*) FROM ka_orders WHERE order_date >= ? AND status <> 'Đã huỷ'", [$m]),
            'agents' => self::n("SELECT COUNT(*) FROM ka_customers WHERE kind IN ('Đại lý','Nhà phân phối') AND status = 'Đang hoạt động'"),
            'agentsNew' => self::n("SELECT COUNT(*) FROM ka_customers WHERE kind IN ('Đại lý','Nhà phân phối') AND created_at >= ?", [$m]),
            'deals' => self::n("SELECT COUNT(*) FROM ka_deals WHERE stage NOT IN ('Chốt hợp đồng','Thất bại')"),
            'dealsValue' => self::n("SELECT COALESCE(SUM(value),0) FROM ka_deals WHERE stage NOT IN ('Chốt hợp đồng','Thất bại')"),
            'won' => self::n("SELECT COUNT(*) FROM ka_deals WHERE stage = 'Chốt hợp đồng'"),
            'lost' => self::n("SELECT COUNT(*) FROM ka_deals WHERE stage = 'Thất bại'"),
            'debt' => self::n("SELECT COALESCE(SUM(total - COALESCE(paid,0)),0) FROM ka_orders WHERE status <> 'Đã huỷ'"),
            'customers' => self::n('SELECT COUNT(*) FROM ka_customers'),
        ];
    }

    private static function p_kinh_doanh(array $info): array
    {
        $s = self::salesNumbers();
        $rate = $s['won'] + $s['lost'] > 0 ? 100 * $s['won'] / ($s['won'] + $s['lost']) : 0;
        $top = Records::query("SELECT owner, SUM(total) v, COUNT(*) c FROM ka_orders WHERE order_date >= ? AND status <> 'Đã huỷ' AND owner IS NOT NULL GROUP BY owner ORDER BY v DESC LIMIT 5", [self::month()]);
        return [
            'stats' => [
                self::stat('Doanh số tháng (đơn đại lý/sỉ)', money_short($s['month']), num($s['orders']) . ' đơn'),
                self::stat('Đại lý & NPP đang hoạt động', num($s['agents']), '+' . num($s['agentsNew']) . ' mới tháng này', 'up'),
                self::stat('Cơ hội đang theo', num($s['deals']), 'giá trị ' . money_short($s['dealsValue'])),
                self::stat('Công nợ phải thu', money_short($s['debt']), 'tỷ lệ chốt ' . num($rate) . '%'),
            ],
            'table' => self::table('deals', 'Cơ hội bán hàng lớn', ['name', 'customer_id', 'value', 'stage', 'owner'], ['where' => "t.stage NOT IN ('Thất bại')"]),
            'side' => self::side('Top nhân viên kinh doanh tháng', array_map(static fn ($r) => [Users::names()[$r['owner']] ?? $r['owner'], money_short((float) $r['v']) . ' · ' . $r['c'] . ' đơn'], $top), [], url('ql', ['e' => 'orders']), 'Chưa có đơn trong tháng.'),
            'orders' => self::table('orders', 'Đơn hàng mới', ['code', 'customer_id', 'order_date', 'total', 'status']),
            'customers' => self::table('customers', 'Khách hàng & đại lý', ['name', 'kind', 'province', 'revenue', 'debt'], ['order' => 'revenue DESC']),
            'chart' => (static function () {
                $m = self::months(6);
                $v = array_fill_keys($m['keys'], 0.0);
                foreach (Records::query("SELECT DATE_FORMAT(order_date,'%Y-%m') k, SUM(total) v FROM ka_orders WHERE order_date >= ? AND status <> 'Đã huỷ' GROUP BY k", [$m['keys'][0] . '-01']) as $r) {
                    if (isset($v[$r['k']])) { $v[$r['k']] = round((float) $r['v'] / 1e6, 1); }
                }
                return ['title' => 'Doanh số theo tháng (triệu đồng)', 'labels' => $m['labels'], 'values' => array_values($v)];
            })(),
            'buttons' => [['Tạo đơn hàng', self::add('orders'), 'plus'], ['Thêm khách hàng / đại lý', self::add('customers'), 'user-plus'], ['Thêm cơ hội', self::add('deals'), 'target'],
                ['Danh sách đơn', url('ql', ['e' => 'orders']), 'cart']],
        ];
    }

    // ------------------------------------------------------------------ Chăm sóc khách hàng

    private static function p_cskh(array $info): array
    {
        $open = "status NOT IN ('Đã giải quyết','Đóng')";
        $m = self::month();
        $today = date('Y-m-d');
        $byKind = Records::query("SELECT kind, COUNT(*) c FROM ka_cskh_cases WHERE $open GROUP BY kind");
        usort($byKind, static fn ($a, $b) => $b['c'] <=> $a['c']);
        $done = self::n("SELECT COUNT(*) FROM ka_cskh_cases WHERE status IN ('Đã giải quyết','Đóng') AND updated_at >= ?", [$m]);
        $newM = self::n('SELECT COUNT(*) FROM ka_cskh_cases WHERE created_at >= ?', [$m]);
        return [
            'stats' => [
                self::stat('Phiếu đang mở', num(self::n("SELECT COUNT(*) FROM ka_cskh_cases WHERE $open")), num(self::n("SELECT COUNT(*) FROM ka_cskh_cases WHERE status = 'Mới'")) . ' phiếu mới chưa nhận'),
                self::stat('Quá hạn xử lý', num(self::n("SELECT COUNT(*) FROM ka_cskh_cases WHERE $open AND due_date IS NOT NULL AND due_date < ?", [$today])), 'cần xử lý ngay', 'down-good'),
                self::stat('Khiếu nại & đổi trả đang mở', num(self::n("SELECT COUNT(*) FROM ka_cskh_cases WHERE $open AND kind IN ('Khiếu nại','Đổi trả / hoàn tiền','Đánh giá xấu')")), 'gồm cả đánh giá xấu'),
                self::stat('Đã giải quyết tháng này', num($done), num($newM) . ' phiếu mới trong tháng', 'up'),
            ],
            'table' => self::table('cskh_cases', 'Phiếu cần xử lý', ['code', 'title', 'kind', 'channel', 'assignee', 'due_date', 'status'], ['where' => "t.$open"]),
            'side' => self::side('Phiếu đang mở theo loại', array_map(static fn ($r) => [$r['kind'] ?: 'Khác', num((int) $r['c']) . ' phiếu'], $byKind),
                array_map(static fn ($r) => url('ql', ['e' => 'cskh_cases', 'kind' => (string) $r['kind']]), $byKind),
                url('ql', ['e' => 'cskh_cases']), 'Không có phiếu nào đang mở.'),
            'buttons' => [['Tạo phiếu CSKH', self::add('cskh_cases'), 'plus'], ['Khiếu nại', url('ql', ['e' => 'cskh_cases', 'kind' => 'Khiếu nại']), 'headset'],
                ['Đổi trả / hoàn tiền', url('ql', ['e' => 'cskh_cases', 'kind' => 'Đổi trả / hoàn tiền']), 'package'], ['Tất cả phiếu', url('ql', ['e' => 'cskh_cases']), 'tasks']],
        ];
    }

    // ------------------------------------------------------------------ Kho

    public static function stockNumbers(): array
    {
        return [
            'value' => self::n('SELECT COALESCE(SUM(m.qty * COALESCE(p.cost,0)),0) FROM ka_stock_moves m JOIN ka_products p ON p.id = m.product_id'),
            'skus' => self::n("SELECT COUNT(*) FROM ka_products WHERE status = 'Đang bán' OR status IS NULL"),
            'in' => self::n("SELECT COALESCE(SUM(qty),0) FROM ka_stock_moves WHERE qty > 0 AND move_date >= ?", [self::month()]),
            'out' => self::n("SELECT COALESCE(-SUM(qty),0) FROM ka_stock_moves WHERE qty < 0 AND move_date >= ?", [self::month()]),
            'low' => self::n('SELECT COUNT(*) FROM ka_products p WHERE (SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = p.id) <= COALESCE(p.min_stock,0) AND (p.status IS NULL OR p.status = \'Đang bán\')'),
        ];
    }

    /**
     * Tuổi nợ phải thu theo khách: đơn tay chưa thu đủ (trừ đơn huỷ), chia theo số ngày từ ngày đặt.
     * @return list<array{id:int,name:string,owner:?string,phone:?string,debt:float,b30:float,b60:float,b90:float,b90p:float,orders:int,oldest:string}>
     */
    public static function debtAging(int $limit = 30): array
    {
        $rows = Records::query("SELECT c.id, c.name, c.owner, c.phone, COUNT(*) orders, MIN(o.order_date) oldest,
                SUM(o.total - COALESCE(o.paid,0)) debt,
                SUM(IF(DATEDIFF(CURDATE(), o.order_date) <= 30, o.total - COALESCE(o.paid,0), 0)) b30,
                SUM(IF(DATEDIFF(CURDATE(), o.order_date) BETWEEN 31 AND 60, o.total - COALESCE(o.paid,0), 0)) b60,
                SUM(IF(DATEDIFF(CURDATE(), o.order_date) BETWEEN 61 AND 90, o.total - COALESCE(o.paid,0), 0)) b90,
                SUM(IF(DATEDIFF(CURDATE(), o.order_date) > 90, o.total - COALESCE(o.paid,0), 0)) b90p
            FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id
            WHERE o.status <> 'Đã huỷ' AND o.total - COALESCE(o.paid,0) > 0
            GROUP BY c.id, c.name, c.owner, c.phone
            ORDER BY b90p DESC, b90 DESC, b60 DESC, debt DESC LIMIT " . max(1, $limit));
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'owner' => $r['owner'], 'phone' => $r['phone'],
            'debt' => (float) $r['debt'], 'b30' => (float) $r['b30'], 'b60' => (float) $r['b60'], 'b90' => (float) $r['b90'], 'b90p' => (float) $r['b90p'],
            'orders' => (int) $r['orders'], 'oldest' => (string) $r['oldest']], $rows);
    }

    /**
     * Hàng tồn chậm bán: SKU đang bán còn tồn nhưng 60 ngày không có phiếu xuất và 30 ngày không bán trên TikTok Shop / Shopee.
     * Vốn nằm kho = tồn × giá vốn. Gợi ý xả: live, combo, quà tặng kèm.
     * @return list<array{id:int,sku:string,name:string,stock:float,cost:?float,value:?float,last_out:?string}>
     */
    public static function slowStock(int $limit = 20): array
    {
        try {
            $hasStats = (bool) Records::query("SHOW TABLES LIKE 'shopee_sku_stats'");
            $rows = Records::query("SELECT p.id, p.sku, p.name, p.cost,
                (SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = p.id) stock,
                (SELECT MAX(m.move_date) FROM ka_stock_moves m WHERE m.product_id = p.id AND m.qty < 0 AND m.kind = 'Xuất') last_out"
                . ($hasStats ? ", ((SELECT COALESCE(SUM(s.qty30),0) FROM tiktok_sku_stats s WHERE s.sku IN (p.sku, p.tiktok_sku)) + (SELECT COALESCE(SUM(s.qty30),0) FROM shopee_sku_stats s WHERE s.sku IN (p.sku, p.shopee_sku))) sold30" : ', 0 sold30')
                . " FROM ka_products p WHERE (p.status IS NULL OR p.status = 'Đang bán')
                HAVING stock > 0 AND sold30 = 0 AND (last_out IS NULL OR last_out < ?)
                ORDER BY stock * COALESCE(p.cost, 0) DESC, stock DESC LIMIT " . max(1, $limit), [date('Y-m-d', strtotime('-60 day'))]);
        } catch (Throwable) {
            return [];
        }
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'sku' => (string) $r['sku'], 'name' => (string) $r['name'], 'stock' => (float) $r['stock'],
            'cost' => $r['cost'] !== null && (float) $r['cost'] > 0 ? (float) $r['cost'] : null,
            'value' => $r['cost'] !== null && (float) $r['cost'] > 0 ? (float) $r['stock'] * (float) $r['cost'] : null, 'last_out' => $r['last_out']], $rows);
    }

    /**
     * Đề xuất nhập hàng: SKU đang bán có tồn ≤ mức tối thiểu. Số nên nhập = đủ bán 30 ngày (theo số bán 30 ngày trên sàn)
     * nhưng không dưới 2 × mức tối thiểu, trừ tồn hiện có. Tiền = số nhập × giá vốn.
     */
    /** Hàng đã đặt nhà cung cấp chưa về (đơn mua "Đã đặt"): product_id => số lượng. */
    public static function incoming(): array
    {
        $out = [];
        try {
            foreach (Records::query("SELECT items FROM ka_purchase_orders WHERE status = 'Đã đặt'") as $po) {
                foreach (json_decode((string) $po['items'], true) ?: [] as $i) {
                    $out[(int) $i['product_id']] = ($out[(int) $i['product_id']] ?? 0) + (float) $i['qty'];
                }
            }
        } catch (Throwable) {
        }
        return $out;
    }

    /** Đơn mua đang chờ hàng về, trễ hẹn lên đầu. */
    public static function openPurchases(int $limit = 10): array
    {
        try {
            return Records::query("SELECT po.id, po.code, po.order_date, po.expected_date, po.total, po.paid, s.name supplier
                FROM ka_purchase_orders po LEFT JOIN ka_suppliers s ON s.id = po.supplier_id WHERE po.status = 'Đã đặt'
                ORDER BY po.expected_date IS NULL, po.expected_date, po.id LIMIT " . max(1, $limit));
        } catch (Throwable) {
            return [];
        }
    }

    public static function reorder(): array
    {
        try {
            $hasStats = (bool) Records::query("SHOW TABLES LIKE 'shopee_sku_stats'");
            $rows = Records::query("SELECT p.id, p.sku, p.name, p.cost, COALESCE(p.min_stock,0) min_stock,
                (SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = p.id) stock"
                . ($hasStats ? ", ((SELECT COALESCE(SUM(s.qty30),0) FROM tiktok_sku_stats s WHERE s.sku IN (p.sku, p.tiktok_sku)) + (SELECT COALESCE(SUM(s.qty30),0) FROM shopee_sku_stats s WHERE s.sku IN (p.sku, p.shopee_sku))) sold30" : ', 0 sold30')
                . " FROM ka_products p WHERE (p.status IS NULL OR p.status = 'Đang bán') AND COALESCE(p.min_stock,0) > 0
                HAVING stock <= min_stock ORDER BY stock - min_stock, name LIMIT 30");
        } catch (Throwable) {
            return [];
        }
        $inc = self::incoming();
        $out = [];
        foreach ($rows as $r) {
            $need = (int) ceil(max(2 * (float) $r['min_stock'], (float) $r['sold30']) - (float) $r['stock'] - ($inc[(int) $r['id']] ?? 0)); // trừ hàng đã đặt NCC đang về
            if ($need <= 0) {
                continue;
            }
            $out[] = ['id' => (int) $r['id'], 'sku' => (string) $r['sku'], 'name' => (string) $r['name'], 'stock' => (float) $r['stock'], 'min' => (float) $r['min_stock'],
                'sold30' => (int) $r['sold30'], 'incoming' => (float) ($inc[(int) $r['id']] ?? 0), 'qty' => $need, 'cost' => $r['cost'] !== null ? (float) $r['cost'] : null, 'amount' => $r['cost'] !== null ? $need * (float) $r['cost'] : null];
        }
        return $out;
    }

    private static function p_kho(array $info): array
    {
        $s = self::stockNumbers();
        $sup = Records::rows('suppliers', ['limit' => 5]);
        $low = self::table('products', 'Hàng sắp hết (tồn ≤ mức tối thiểu)', ['sku', 'name', 'stock', 'min_stock', 'brand'],
            ['where' => "(SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = t.id) <= COALESCE(t.min_stock,0) AND (t.status IS NULL OR t.status = 'Đang bán')", 'order' => 'stock ASC']);
        $low['add'] = self::add('stock_moves');
        $low['empty'] = 'Không có sản phẩm nào dưới mức tồn tối thiểu.';
        // 8 tuần nhập / xuất
        $labels = $in = $out = [];
        for ($i = 7; $i >= 0; $i--) {
            $start = date('Y-m-d', strtotime("monday this week -$i week"));
            $end = date('Y-m-d', strtotime($start . ' +7 day'));
            $labels[] = date('d/m', strtotime($start));
            $in[] = self::n('SELECT COALESCE(SUM(qty),0) FROM ka_stock_moves WHERE qty > 0 AND move_date >= ? AND move_date < ?', [$start, $end]);
            $out[] = self::n('SELECT COALESCE(-SUM(qty),0) FROM ka_stock_moves WHERE qty < 0 AND move_date >= ? AND move_date < ?', [$start, $end]);
        }
        $wh = Records::rows('warehouses', ['limit' => 6]);
        $reorder = self::reorder();
        return [
            'reorder' => $reorder,
            'stats' => [
                self::stat('Giá trị tồn kho (giá vốn)', money_short($s['value'])),
                self::stat('SKU đang bán', num($s['skus'])),
                self::stat('Nhập / xuất tháng', num($s['in']) . ' / ' . num($s['out']), 'sản phẩm'),
                self::stat('Sắp hết hàng', num($s['low']), $s['low'] ? 'cần đặt thêm' : 'đủ hàng', $s['low'] ? 'down' : 'flat'),
            ],
            'table' => $low,
            'side' => self::side('Nhà cung cấp', array_map(static fn ($r) => [$r['name'], trim(($r['supplies'] ?? '') . ' · ' . ($r['phone'] ?? ''), ' ·')], $sup),
                array_map(static fn ($r) => self::open('suppliers', (int) $r['id']), $sup), url('ql', ['e' => 'suppliers']), 'Chưa có nhà cung cấp.'),
            'weeks' => ['labels' => $labels, 'in' => $in, 'out' => $out],
            'warehouses' => array_map(static fn ($w) => [$w['name'], (float) $w['value']], $wh),
            'moves' => self::table('stock_moves', 'Phiếu nhập / xuất gần đây', ['code', 'move_date', 'kind', 'product_id', 'qty']),
            'buttons' => [['Nhập / xuất kho', self::add('stock_moves'), 'plus'], ['Sản phẩm / SKU', url('ql', ['e' => 'products']), 'package'],
                ['Kho hàng', url('ql', ['e' => 'warehouses']), 'store'], ['Nhà cung cấp', url('ql', ['e' => 'suppliers']), 'store']],
        ];
    }

    // ------------------------------------------------------------------ Tài chính

    private static function p_tai_chinh(array $info): array
    {
        $m = self::month();
        $thu = self::n("SELECT COALESCE(SUM(amount),0) FROM ka_transactions WHERE kind = 'Thu' AND status = 'Đã ghi sổ' AND tx_date >= ?", [$m]);
        $chi = self::n("SELECT COALESCE(SUM(amount),0) FROM ka_transactions WHERE kind = 'Chi' AND status = 'Đã ghi sổ' AND tx_date >= ?", [$m]);
        $wait = self::n("SELECT COUNT(*) FROM ka_transactions WHERE status = 'Chờ duyệt'")
            + self::n("SELECT COUNT(*) FROM ka_approvals WHERE status = 'Chờ duyệt' AND kind IN ('" . implode("','", Finance::PAY_KINDS) . "')");
        $debt = self::salesNumbers()['debt'];
        $mm = self::months(6);
        $net = array_fill_keys($mm['keys'], 0.0);
        foreach (Records::query("SELECT DATE_FORMAT(tx_date,'%Y-%m') k, SUM(IF(kind='Thu',amount,-amount)) v FROM ka_transactions WHERE status = 'Đã ghi sổ' AND tx_date >= ? GROUP BY k", [$mm['keys'][0] . '-01']) as $r) {
            if (isset($net[$r['k']])) { $net[$r['k']] = round((float) $r['v'] / 1e6, 1); }
        }
        $cats = Records::query("SELECT COALESCE(category,'Khác') c, SUM(amount) v FROM ka_transactions WHERE kind = 'Chi' AND status = 'Đã ghi sổ' AND tx_date >= ? GROUP BY c ORDER BY v DESC LIMIT 5", [$m]);
        $debtors = Records::rows('customers', ['where' => "(SELECT COALESCE(SUM(o.total - COALESCE(o.paid,0)),0) FROM ka_orders o WHERE o.customer_id = t.id AND o.status <> 'Đã huỷ') > 0", 'order' => 'debt DESC', 'limit' => 5]);
        return [
            'stats' => [
                self::stat('Tổng thu tháng', money_short($thu)),
                self::stat('Tổng chi tháng', money_short($chi)),
                self::stat('Chênh lệch thu – chi', money_short($thu - $chi), $thu - $chi >= 0 ? 'dương' : 'âm', $thu - $chi >= 0 ? 'flat' : 'down'),
                self::stat('Phiếu / đề xuất chi chờ duyệt', num($wait), 'công nợ phải thu ' . money_short($debt)),
            ],
            'chart' => ['title' => 'Thu – chi ròng 6 tháng (triệu đồng)', 'labels' => $mm['labels'], 'values' => array_map(static fn ($v) => max(0, $v), array_values($net))],
            'table' => self::table('transactions', 'Thu – chi gần đây', ['code', 'tx_date', 'kind', 'category', 'amount', 'status']),
            'side' => self::side('Công nợ đại lý / khách hàng', array_map(static fn ($r) => [$r['name'], 'Còn nợ ' . vnd((float) $r['debt'])], $debtors),
                array_map(static fn ($r) => self::open('customers', (int) $r['id']), $debtors), url('ql', ['e' => 'customers']), 'Không có công nợ.'),
            'costs' => array_map(static fn ($r) => [$r['c'], (float) $r['v']], $cats),
            'totals' => ['thu' => $thu, 'chi' => $chi],
            'ratios' => self::ratios($m, $thu, $chi),
            'payments' => Records::query("SELECT id, title, kind, amount, approver, created_by, level FROM ka_approvals WHERE status = 'Chờ duyệt' AND kind IN ('Thanh toán','Mua hàng','Ngân sách') ORDER BY FIELD(level,'Khẩn cấp','Cao','Bình thường'), id DESC LIMIT 8"),
            'buttons' => [['Lập phiếu thu / chi', self::add('transactions'), 'plus'], ['Sổ thu chi', url('ql', ['e' => 'transactions']), 'wallet'], ['Đối soát TMĐT', url('ql', ['e' => 'ecom_settlements']), 'coins']],
        ];
    }

    /** Chỉ số tài chính tính từ dữ liệu thật tháng này (null = chưa đủ dữ liệu). */
    private static function ratios(string $m, float $thu, float $chi): array
    {
        $rev = $cost = 0.0;
        $costs = array_column(Records::query('SELECT id, cost FROM ka_products'), 'cost', 'id');
        foreach (Records::query("SELECT items FROM ka_orders WHERE order_date >= ? AND status <> 'Đã huỷ'", [$m]) as $o) {
            foreach (json_decode((string) $o['items'], true) ?: [] as $i) {
                $rev += $i['qty'] * $i['price'];
                $cost += $i['qty'] * (float) ($costs[$i['product_id']] ?? 0);
            }
        }
        $tot = self::n("SELECT COALESCE(SUM(total),0) FROM ka_orders WHERE status <> 'Đã huỷ'");
        $paid = self::n("SELECT COALESCE(SUM(LEAST(COALESCE(paid,0), total)),0) FROM ka_orders WHERE status <> 'Đã huỷ'");
        $bud = self::n("SELECT COALESCE(SUM(budget),0) FROM ka_campaigns WHERE status = 'Đang chạy'");
        $spend = self::n("SELECT COALESCE(SUM(spend),0) FROM ka_campaigns WHERE status = 'Đang chạy'");
        return [
            ['Biên lợi nhuận gộp (đơn tháng này)', $rev > 0 ? 100 * ($rev - $cost) / $rev : null, 'theo giá vốn sản phẩm'],
            ['Tỷ lệ thu hồi công nợ', $tot > 0 ? 100 * $paid / $tot : null, 'đã thu / tổng giá trị đơn'],
            ['Chi / thu tháng này', $thu > 0 ? 100 * $chi / $thu : null, 'theo sổ thu chi'],
            ['Ngân sách quảng cáo đã dùng', $bud > 0 ? 100 * $spend / $bud : null, 'chiến dịch đang chạy'],
        ];
    }

    // ------------------------------------------------------------------ Nhân sự

    private static function p_nhan_su(array $info): array
    {
        $period = date('Y-m');
        $total = self::n("SELECT COUNT(*) FROM ka_employees WHERE status <> 'Nghỉ việc' OR status IS NULL");
        $probation = self::n("SELECT COUNT(*) FROM ka_employees WHERE status = 'Thử việc'");
        $new = self::n('SELECT COUNT(*) FROM ka_employees WHERE start_date >= ?', [self::month()]);
        $kpi = self::n('SELECT AVG(LEAST(150, 100 * actual / NULLIF(target,0))) FROM ka_kpis WHERE period = ?', [$period]);
        $bd = Records::query("SELECT id, name, birthday FROM ka_employees WHERE MONTH(birthday) = MONTH(CURDATE()) AND (status <> 'Nghỉ việc' OR status IS NULL) ORDER BY DAY(birthday)");
        return [
            'stats' => [
                self::stat('Tổng nhân sự', num($total), num(count(Users::all(true))) . ' có tài khoản'),
                self::stat('Đang thử việc', num($probation)),
                self::stat('Vào làm tháng này', num($new)),
                self::stat('KPI trung bình tháng', $kpi ? num($kpi) . '%' : '—', 'kỳ ' . $period),
            ],
            'table' => self::table('kpis', 'KPI tháng ' . date('m/Y'), ['employee_id', 'department_id', 'metric', 'target', 'actual', 'rate'], ['filters' => ['period' => $period], 'limit' => 12], ['period' => $period]),
            'side' => self::side('Sinh nhật tháng ' . date('n'), array_map(static fn ($r) => [$r['name'], date('d/m', strtotime($r['birthday']))], $bd),
                array_map(static fn ($r) => self::open('employees', (int) $r['id']), $bd), '', 'Không có sinh nhật trong tháng.'),
            'employees' => self::table('employees', 'Hồ sơ nhân sự', ['name', 'position', 'department_id', 'phone', 'status']),
            'kpi_dept' => Records::query("SELECT COALESCE(d.name, 'Chưa gán phòng') n, AVG(LEAST(150, 100 * k.actual / NULLIF(k.target,0))) v, COUNT(*) c
                FROM ka_kpis k LEFT JOIN ka_employees e ON e.id = k.employee_id LEFT JOIN ka_departments d ON d.id = COALESCE(k.department_id, e.department_id)
                WHERE k.period = ? AND k.target > 0 GROUP BY d.name", [$period]),
            'structure' => Records::query("SELECT COALESCE(d.name, 'Chưa gán phòng') n, COUNT(*) c FROM ka_employees e LEFT JOIN ka_departments d ON d.id = e.department_id
                WHERE e.status IS NULL OR e.status <> 'Nghỉ việc' GROUP BY d.name"),
            'recruit' => Records::rows('recruitments', ['where' => "t.status NOT IN ('Đã tuyển đủ','Tạm dừng')", 'limit' => 6]),
            'buttons' => [['Thêm nhân sự', self::add('employees'), 'user-plus'], ['Giao KPI', self::add('kpis'), 'target'], ['Hồ sơ nhân sự', url('ql', ['e' => 'employees']), 'idcard'],
                ['Phòng ban', url('ql', ['e' => 'departments']), 'users'], ['Tuyển dụng', url('ql', ['e' => 'recruitments']), 'user-plus']],
        ];
    }

    // ------------------------------------------------------------------ Marketing & KOL

    private static function p_marketing(array $info): array
    {
        $run = "status = 'Đang chạy'";
        $budget = self::n("SELECT COALESCE(SUM(budget),0) FROM ka_campaigns WHERE $run");
        $spend = self::n("SELECT COALESCE(SUM(spend),0) FROM ka_campaigns WHERE $run");
        $rev = self::n("SELECT COALESCE(SUM(revenue),0) FROM ka_campaigns WHERE $run");
        $ev = Records::query("SELECT 'events' e, id, title n, start_at d FROM ka_events WHERE start_at >= NOW() AND kind IN ('Livestream','Sự kiện')
            UNION ALL SELECT 'kol_bookings', id, title, air_at FROM ka_kol_bookings WHERE air_at >= NOW() AND status <> 'Đã huỷ' ORDER BY d LIMIT 5");
        return [
            'stats' => [
                self::stat('Ngân sách đang chạy', money_short($budget), 'đã chi ' . ($budget ? num(100 * $spend / $budget) : 0) . '%'),
                self::stat('Doanh thu từ quảng cáo', money_short($rev)),
                self::stat('Chiến dịch đang chạy', num(self::n("SELECT COUNT(*) FROM ka_campaigns WHERE $run"))),
                self::stat('ROAS trung bình', $spend > 0 ? num($rev / $spend, 1) : '—'),
            ],
            'table' => self::table('campaigns', 'Chiến dịch đang chạy', ['name', 'channel', 'budget', 'spend', 'roas', 'status'], ['where' => "t.status <> 'Hoàn thành'"]),
            'side' => self::side('Lịch nội dung & livestream', array_map(static fn ($r) => [$r['n'], date('d/m H:i', strtotime($r['d']))], $ev),
                array_map(static fn ($r) => self::open($r['e'], (int) $r['id']), $ev), '', 'Chưa có lịch sắp tới.'),
            'buttons' => [['Tạo chiến dịch', self::add('campaigns'), 'plus'], ['Tất cả chiến dịch', url('ql', ['e' => 'campaigns']), 'megaphone'], ['Báo cáo ROAS, CPA, CTR', url('bao-cao-quang-cao'), 'chart'], ['Yêu cầu thiết kế', url('ql', ['e' => 'design_requests']), 'star']],
            'by_channel' => Records::query("SELECT COALESCE(channel, 'Khác') ch, COALESCE(SUM(CASE WHEN status = 'Đang chạy' THEN budget END),0) bud,
                COALESCE(SUM(spend),0) sp, COALESCE(SUM(revenue),0) rv FROM ka_campaigns WHERE COALESCE(end_date, CURDATE()) >= ? GROUP BY channel", [date('Y-m-d', strtotime('-90 day'))]),
        ];
    }

    private static function p_kol_koc(array $info): array
    {
        $m = self::month();
        $up = Records::rows('kol_bookings', ['where' => "t.air_at >= NOW() AND t.status <> 'Đã huỷ'", 'order' => 'air_at ASC', 'limit' => 5]);
        $kols = Records::options('kols');
        return [
            'stats' => [
                self::stat('KOL/KOC đang hợp tác', num(self::n("SELECT COUNT(*) FROM ka_kols WHERE status = 'Đang hợp tác'")), num(self::n('SELECT COUNT(*) FROM ka_kols')) . ' trong danh sách'),
                self::stat('Livestream / booking tháng', num(self::n("SELECT COUNT(*) FROM ka_kol_bookings WHERE air_at >= ? AND status <> 'Đã huỷ'", [$m]))),
                self::stat('Đơn từ KOC tháng', num(self::n("SELECT COALESCE(SUM(orders),0) FROM ka_kol_bookings WHERE air_at >= ?", [$m]))),
                self::stat('Doanh thu KOC tháng', money_short(self::n("SELECT COALESCE(SUM(revenue),0) FROM ka_kol_bookings WHERE air_at >= ?", [$m]))),
            ],
            'table' => self::table('kols', 'Bảng xếp hạng KOL/KOC', ['name', 'platform', 'followers', 'orders', 'revenue', 'status'], ['order' => 'revenue DESC']),
            'side' => self::side('Lịch livestream', array_map(static fn ($r) => [$r['title'], date('d/m H:i', strtotime($r['air_at'])) . ' · ' . ($kols[(int) $r['kol_id']] ?? '')], $up),
                array_map(static fn ($r) => self::open('kol_bookings', (int) $r['id']), $up), url('ql', ['e' => 'kol_bookings']), 'Chưa có lịch sắp tới.'),
            'buttons' => [['Thêm KOL/KOC', self::add('kols'), 'user-plus'], ['Đặt lịch live / booking', self::add('kol_bookings'), 'video'], ['Danh sách KOL', url('ql', ['e' => 'kols']), 'users'], ['Hoa hồng affiliate', url('hoa-hong'), 'coins']],
        ];
    }

    private static function p_noi_dung(array $info): array
    {
        $stages = ['Ý tưởng' => 'bulb', 'Viết kịch bản' => 'file', 'Quay / thiết kế' => 'video', 'Dựng / hoàn thiện' => 'layers', 'Chờ duyệt' => 'shield', 'Đã đăng' => 'send'];
        $cnt = array_column(Records::query('SELECT stage, COUNT(*) n FROM ka_contents GROUP BY stage'), 'n', 'stage');
        $ch = Records::query("SELECT channel c, COUNT(*) n FROM ka_contents WHERE channel IS NOT NULL GROUP BY channel ORDER BY n DESC");
        $ideas = Records::rows('contents', ['filters' => ['stage' => 'Ý tưởng'], 'limit' => 6, 'order' => 'created_at DESC']);
        $weeks = []; $views = [];
        for ($i = 7; $i >= 0; $i--) {
            $start = date('Y-m-d', strtotime("monday this week -$i week"));
            $weeks[] = date('d/m', strtotime($start));
            $views[] = self::n("SELECT COALESCE(SUM(views),0) FROM ka_contents WHERE stage = 'Đã đăng' AND publish_at >= ? AND publish_at < ?", [$start, date('Y-m-d', strtotime($start . ' +7 day'))]);
        }
        return [
            'stats' => [
                self::stat('Đã đăng tháng này', num(self::n("SELECT COUNT(*) FROM ka_contents WHERE stage = 'Đã đăng' AND publish_at >= ?", [self::month()]))),
                self::stat('Đang sản xuất', num(self::n("SELECT COUNT(*) FROM ka_contents WHERE stage NOT IN ('Đã đăng','Ý tưởng')"))),
                self::stat('Chờ duyệt', num((float) ($cnt['Chờ duyệt'] ?? 0))),
                self::stat('Lượt xem tháng', num(self::n("SELECT COALESCE(SUM(views),0) FROM ka_contents WHERE publish_at >= ?", [self::month()]))),
            ],
            'pipeline' => array_map(static fn ($st, $ic) => [$ic, $st, (int) ($cnt[$st] ?? 0)], array_keys($stages), $stages),
            'weeks' => ['labels' => $weeks, 'values' => $views],
            'channels' => array_map(static fn ($r) => [$r['c'], (float) $r['n']], $ch),
            'table' => self::table('contents', 'Lịch đăng sắp tới', ['title', 'channel', 'owner', 'publish_at', 'stage'], ['where' => "t.stage <> 'Đã đăng'"]),
            'side' => self::side('Kho ý tưởng', array_map(static fn ($r) => [$r['title'], ($r['channel'] ?? '') . ' · ' . (Users::names()[$r['owner']] ?? '')], $ideas),
                array_map(static fn ($r) => self::open('contents', (int) $r['id']), $ideas), url('ql', ['e' => 'contents', 'stage' => 'Ý tưởng']), 'Chưa có ý tưởng.'),
            'buttons' => [['Thêm nội dung / ý tưởng', self::add('contents'), 'plus'], ['Lịch đăng', url('ql', ['e' => 'contents']), 'calendar'], ['Bộ não nội dung', url('may-noi-dung'), 'bulb'], ['Dựng video', url('dung-video'), 'video'], ['Hiệu quả video', url('hieu-qua-video'), 'chart']],
        ];
    }

    // ------------------------------------------------------------------ Tri thức, chiến lược, báo cáo, cài đặt

    private static function p_tri_thuc(array $info): array
    {
        $cats = Records::query("SELECT COALESCE(category,'Khác') c, COUNT(*) n FROM ka_docs GROUP BY c ORDER BY n DESC");
        return [
            'stats' => [
                self::stat('Tài liệu', num(self::n('SELECT COUNT(*) FROM ka_docs')), '+' . num(self::n('SELECT COUNT(*) FROM ka_docs WHERE created_at >= ?', [self::month()])) . ' tháng này', 'up'),
                self::stat('Quy trình chuẩn (SOP)', num(self::n("SELECT COUNT(*) FROM ka_docs WHERE category = 'Quy trình (SOP)'"))),
                self::stat('Tài liệu đào tạo', num(self::n("SELECT COUNT(*) FROM ka_docs WHERE category = 'Đào tạo'"))),
                self::stat('Người đóng góp', num(self::n('SELECT COUNT(DISTINCT created_by) FROM ka_docs'))),
            ],
            'table' => self::table('docs', 'Tài liệu mới', ['title', 'category', 'created_by', 'updated_at']),
            'side' => self::side('Danh mục', array_map(static fn ($r) => [$r['c'], $r['n'] . ' tài liệu'], $cats),
                array_map(static fn ($r) => url('ql', ['e' => 'docs', 'category' => $r['c']]), $cats), '', 'Chưa có tài liệu.'),
            'buttons' => [['Thêm tài liệu', self::add('docs'), 'plus'], ['Tất cả tài liệu', url('ql', ['e' => 'docs']), 'book']],
            'cats' => array_column($cats, 'n', 'c'),
            'training' => self::table('docs', 'Tài liệu đào tạo', ['title', 'created_by', 'updated_at'], ['where' => "t.category = 'Đào tạo'"], ['category' => 'Đào tạo']),
        ];
    }

    private static function p_quan_tri_chien_luoc(array $info): array
    {
        $all = self::n('SELECT COUNT(*) FROM ka_goals');
        return [
            'stats' => [
                self::stat('Mục tiêu chiến lược', num($all), num(self::n("SELECT COUNT(*) FROM ka_goals WHERE status = 'Đúng tiến độ'")) . ' đúng tiến độ'),
                self::stat('Tiến độ trung bình', num(self::n('SELECT AVG(LEAST(100, 100 * current / NULLIF(target,0))) FROM ka_goals')) . '%'),
                self::stat('Chậm tiến độ', num(self::n("SELECT COUNT(*) FROM ka_goals WHERE status = 'Chậm tiến độ'")), '', 'down'),
                self::stat('Hoàn thành', num(self::n("SELECT COUNT(*) FROM ka_goals WHERE status = 'Hoàn thành'"))),
            ],
            'table' => self::table('goals', 'Mục tiêu chiến lược', ['name', 'owner', 'progress', 'status'], ['limit' => 10]),
            'goals' => Records::rows('goals', ['limit' => 50]),
            'buttons' => [['Thêm mục tiêu', self::add('goals'), 'plus'], ['Tất cả mục tiêu', url('ql', ['e' => 'goals']), 'target']],
        ];
    }

    private static function p_bao_cao(array $info): array
    {
        $rev = self::revenueByMonth(6);
        $m = self::month();
        $thisMonth = end($rev['values']);
        $chi = self::n("SELECT COALESCE(SUM(amount),0) FROM ka_transactions WHERE kind = 'Chi' AND status = 'Đã ghi sổ' AND tx_date >= ?", [$m]);
        $mkt = self::n("SELECT COALESCE(SUM(amount),0) FROM ka_transactions WHERE kind = 'Chi' AND status = 'Đã ghi sổ' AND tx_date >= ? AND category IN ('Quảng cáo','KOL / KOC')", [$m]);
        $rows = []; $links = [];
        foreach (Records::defs() as $k => $d) {
            if (Perm::can(Perm::of($d))) {
                $rows[] = [$d['title'], num(self::n('SELECT COUNT(*) FROM ka_' . $k)) . ' ' . $d['one'], 'ok|Xuất Excel'];
                $links[] = url('ql-csv', ['e' => $k]);
            }
        }
        return [
            'stats' => [
                self::stat('Doanh thu tháng (mọi kênh)', money_short($thisMonth)),
                self::stat('Chi phí tháng', money_short($chi)),
                self::stat('Chi marketing / doanh thu', $thisMonth > 0 ? num(100 * $mkt / $thisMonth) . '%' : '—'),
                self::stat('Khách hàng mới tháng', num(self::n('SELECT COUNT(*) FROM ka_customers WHERE created_at >= ?', [$m]))),
            ],
            'chart' => ['title' => 'Doanh thu 6 tháng (triệu đồng) · đơn tay + TikTok + Shopee', 'labels' => $rev['labels'], 'values' => array_map(static fn ($v) => round($v / 1e6, 1), $rev['values'])],
            'table' => ['title' => 'Xuất dữ liệu ra Excel', 'real' => true, 'cols' => ['Dữ liệu', 'Số lượng', 'Tải về'], 'rows' => $rows, 'links' => $links],
            'side' => self::side('Báo cáo nhanh', [['Doanh số đại lý', 'Trang Kinh doanh'], ['Thu chi, công nợ', 'Trang Tài chính'], ['Tồn kho', 'Trang Kho'], ['KPI nhân sự', 'Trang Nhân sự']],
                [url('kinh-doanh'), url('tai-chinh'), url('kho'), url('nhan-su')]),
            'buttons' => [['Dữ liệu các phân hệ', url('du-lieu'), 'database']],
        ];
    }

    private static function p_cai_dat(array $info): array
    {
        $users = Users::all();
        $ai = env('ANTHROPIC_API_KEY') !== null || env('OPENAI_API_KEY') !== null;
        return [
            'stats' => [
                self::stat('Tài khoản', num(count($users)), num(count(array_filter($users, static fn ($u) => $u['level'] === 'admin'))) . ' quản trị'),
                self::stat('Phòng ban', num(self::n('SELECT COUNT(*) FROM ka_departments'))),
                self::stat('Thương hiệu', '3', 'KING ALAN, Q.P, ALAN Farm'),
                self::stat('Kết nối sàn', num(self::n('SELECT COUNT(*) FROM tiktok_shops') + self::n('SELECT COUNT(*) FROM shopee_shops')), 'shop đã uỷ quyền'),
            ],
            'table' => ['title' => 'Thiết lập', 'real' => true, 'cols' => ['Mục', 'Mô tả', 'Trạng thái'],
                'rows' => [
                    ['Tài khoản & phân quyền', 'Thêm nhân sự, cấp quyền theo phân hệ, khoá tài khoản', 'ok|Đang dùng'],
                    ['Phòng ban', 'Danh sách phòng ban, trưởng phòng', 'ok|Đang dùng'],
                    ['Cơ sở dữ liệu', 'MySQL trên VPS, tự tạo bảng khi cập nhật', 'ok|Đã kết nối'],
                    ['Kết nối sàn TMĐT', 'TikTok Shop, Shopee', 'info|Xem trang kết nối'],
                    ['KA AI', 'Mô hình AI trả lời bằng dữ liệu thật', $ai ? 'ok|Đã cấu hình' : 'warn|Cần API key'],
                ],
                'links' => [Perm::isAdmin() ? url('tai-khoan') : '', url('ql', ['e' => 'departments']), url('du-lieu'), url('ka-ket-noi'), url('ka-ai')]],
            'buttons' => Perm::isAdmin() ? [['Tài khoản & phân quyền', url('tai-khoan'), 'users'], ['Phòng ban', url('ql', ['e' => 'departments']), 'users']] : [],
        ];
    }

    /**
     * Danh sách nhân sự đang làm (cho văn phòng 3D, danh bạ...).
     * @return list<array{id:int,code:?string,name:string,position:?string,department:?string,department_id:?int,username:?string,online:bool,status:?string}>
     */
    public static function staff(): array
    {
        if (!Records::ready()) {
            return [];
        }
        $rows = Records::query("SELECT e.id, e.code, e.name, e.position, e.gender, e.department_id, d.name department, e.username, e.status, u.last_seen
            FROM ka_employees e LEFT JOIN ka_departments d ON d.id = e.department_id LEFT JOIN users u ON u.username = e.username
            WHERE e.status IS NULL OR e.status <> 'Nghỉ việc' ORDER BY e.code IS NULL, e.code, e.name");
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'code' => $r['code'], 'name' => $r['name'], 'position' => $r['position'],
            'department' => $r['department'], 'department_id' => $r['department_id'] !== null ? (int) $r['department_id'] : null, 'username' => $r['username'],
            'online' => $r['last_seen'] !== null && strtotime($r['last_seen']) > time() - 600, 'status' => $r['status'], 'gender' => $r['gender']], $rows);
    }

    /** Thương hiệu & Sản phẩm: đếm từ ka_products, doanh thu theo sản phẩm từ dòng hàng của đơn tay (ka_orders.items). */
    private static function p_thuong_hieu(array $info): array
    {
        $brands = Records::def('products')['fields']['brand']['options'];
        $statuses = Records::def('products')['fields']['status']['options'];
        $byBrand = array_fill_keys($brands, ['total' => 0, 'selling' => 0, 'dev' => 0, 'revenue' => 0.0, 'stock' => 0.0]);
        $byStatus = array_fill_keys($statuses, 0);
        $products = Records::query('SELECT p.id, p.sku, p.name, p.brand, p.status, p.price, p.min_stock, p.launch_date,
            (SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = p.id) stock FROM ka_products p ORDER BY p.brand, p.name');
        $prod = [];
        foreach ($products as $p) {
            $st = $p['status'] ?: 'Đang bán';
            $byStatus[$st] = ($byStatus[$st] ?? 0) + 1;
            $b = $p['brand'] ?: 'Chưa gán thương hiệu';
            $byBrand[$b] ??= ['total' => 0, 'selling' => 0, 'dev' => 0, 'revenue' => 0.0, 'stock' => 0.0];
            $byBrand[$b]['total']++;
            $byBrand[$b]['selling'] += $st === 'Đang bán' ? 1 : 0;
            $byBrand[$b]['dev'] += in_array($st, ['Đang phát triển', 'Chuẩn bị ra mắt'], true) ? 1 : 0;
            $byBrand[$b]['stock'] += (float) $p['stock'];
            $prod[(int) $p['id']] = $p + ['revenue' => 0.0, 'qty' => 0.0];
        }
        // Doanh thu 12 tháng theo sản phẩm (đơn tay, không tính đơn huỷ)
        $m = self::months(12);
        $monthly = array_fill_keys($m['keys'], 0.0);
        $from = $m['keys'][0] . '-01';
        foreach (Records::query("SELECT order_date, items FROM ka_orders WHERE order_date >= ? AND status <> 'Đã huỷ' AND items IS NOT NULL", [$from]) as $o) {
            foreach (json_decode((string) $o['items'], true) ?: [] as $it) {
                $v = (float) ($it['qty'] ?? 0) * (float) ($it['price'] ?? 0);
                $k = substr((string) $o['order_date'], 0, 7);
                if (isset($monthly[$k])) { $monthly[$k] += $v; }
                $id = (int) ($it['product_id'] ?? 0);
                if (isset($prod[$id])) {
                    $prod[$id]['revenue'] += $v;
                    $prod[$id]['qty'] += (float) ($it['qty'] ?? 0);
                    $b = $prod[$id]['brand'] ?: 'Chưa gán thương hiệu';
                    $byBrand[$b]['revenue'] += $v;
                }
            }
        }
        $top = array_values(array_filter($prod, static fn ($p) => $p['revenue'] > 0));
        usort($top, static fn ($a, $b) => $b['revenue'] <=> $a['revenue']);
        $dev = array_values(array_filter($prod, static fn ($p) => in_array($p['status'], ['Đang phát triển', 'Chuẩn bị ra mắt'], true)));
        usort($dev, static fn ($a, $b) => strcmp((string) ($a['launch_date'] ?: '9999'), (string) ($b['launch_date'] ?: '9999')));
        // Ảnh thật của sản phẩm cho banner thương hiệu: ưu tiên đang bán, bán chạy 30 ngày (các sàn); mỗi ảnh chỉ lấy 1 lần
        $show = [];
        try {
            $hasStats = (bool) Records::query("SHOW TABLES LIKE 'shopee_sku_stats'");
            $rows = Records::query('SELECT p.id, p.name, p.brand, p.image' . ($hasStats ? ', ((SELECT COALESCE(MAX(s.qty30),0) FROM tiktok_sku_stats s WHERE s.sku = COALESCE(NULLIF(p.tiktok_sku,\'\'), p.sku)) + (SELECT COALESCE(MAX(s.qty30),0) FROM shopee_sku_stats s WHERE s.sku = COALESCE(NULLIF(p.shopee_sku,\'\'), p.sku))) q' : ', 0 q')
                . " FROM ka_products p WHERE p.image IS NOT NULL AND p.image <> '' ORDER BY p.status = 'Đang bán' DESC, q DESC, p.id");
            $seen = [];
            foreach ($rows as $r) {
                $b = (string) $r['brand'];
                if ($b === '' || isset($seen[$r['image']]) || count($show[$b] ?? []) >= 6 || !Records::fileOk((string) $r['image'])) {
                    continue;
                }
                $seen[$r['image']] = true;
                $show[$b][] = ['id' => (int) $r['id'], 'name' => (string) $r['name'],
                    'src' => url('tep', ['e' => 'products', 'id' => $r['id'], 'f' => 'image', 'xem' => 1, 'v' => substr(md5((string) $r['image']), 0, 6)])];
            }
        } catch (Throwable) {
            $show = [];
        }
        return [
            'brand' => [
                'show' => $show,
                'count' => count($products), 'by_brand' => $byBrand, 'by_status' => $byStatus,
                'top' => array_slice($top, 0, 5), 'dev' => $dev, 'stopped' => array_values(array_filter($prod, static fn ($p) => $p['status'] === 'Ngừng')),
                'chart' => ['labels' => $m['labels'], 'values' => array_map(static fn ($v) => round($v / 1e6, 1), array_values($monthly))],
                'launch_soon' => count(array_filter($dev, static fn ($p) => $p['status'] === 'Chuẩn bị ra mắt')),
                'next_launch' => $dev[0]['launch_date'] ?? null,
            ],
            'sku_table' => (static function () use ($statuses) {
                // Mặc định chỉ hiện sản phẩm Đang bán; chọn thẻ trạng thái khác hoặc "Tất cả"
                $tt = (string) ($_GET['tt'] ?? 'Đang bán');
                $o = ['order' => 'brand, name', 'limit' => 100];
                if (in_array($tt, $statuses, true)) {
                    $o['filters'] = ['status' => $tt];
                }
                $t = self::table('products', 'Danh mục sản phẩm (SKU)' . ($tt !== 'all' && in_array($tt, $statuses, true) ? ' · ' . $tt : ''), ['image', 'sku', 'name', 'brand', 'price', 'cost', 'sold30', 'status'], $o);
                $t['more'] = url('ql', ['e' => 'products'] + (in_array($tt, $statuses, true) ? ['status' => $tt] : []));
                return $t;
            })(),
        ];
    }

    /** TMĐT: trạng thái từng sàn và số đơn / doanh thu 30 ngày đã đồng bộ (không có số mẫu). */
    private static function p_tmdt(array $info): array
    {
        $safe = static function (callable $fn, $def) {
            try {
                return $fn();
            } catch (Throwable) {
                return $def;
            }
        };
        $from = strtotime('today') - 29 * 86400;
        $rows = $links = $side = [];
        $shopsTotal = $orders = 0; $rev = 0.0;
        foreach (['TikTok Shop' => [TikTokShop::class, 'tiktok_orders', 'tiktok'], 'Shopee' => [Shopee::class, 'shopee_orders', 'shopee']] as $name => [$cls, $table, $page]) {
            $configured = $safe(static fn () => $cls::configured(), false);
            $shops = $safe(static fn () => count($cls::shops()), 0);
            $o = Metrics::since($name, $from);
            $shopsTotal += $shops; $orders += (int) $o['c']; $rev += (float) $o['v'];
            $status = $shops > 0 ? 'ok|Đã kết nối' : ($configured ? 'warn|Chưa kết nối shop' : 'info|Chưa cấu hình');
            $rows[] = [$name, num($shops), num((int) $o['c']), money_short((float) $o['v']), $status];
            $links[] = url($page);
            if ($shops === 0) {
                $side[] = [$name . ': ' . ($configured ? 'chưa kết nối shop' : 'chưa cấu hình khoá app'), $configured ? 'Mở trang ' . $name . ' để bấm kết nối' : 'Cần thêm khoá app vào .env trên máy chủ'];
            }
        }
        $rows[] = ['Lazada', '—', '—', '—', 'info|Chưa làm'];
        $rows[] = ['Website', '—', '—', '—', 'info|Chưa làm'];
        $links[] = ''; $links[] = '';
        $sku = Metrics::skuCount();
        return [
            'stats' => [
                self::stat('Shop đã kết nối', num($shopsTotal), 'TikTok Shop + Shopee'),
                self::stat('Đơn 30 ngày', num($orders), 'đã trừ đơn huỷ'),
                self::stat('Doanh thu 30 ngày', money_short($rev)),
                self::stat('SKU trên sàn', $sku !== null ? num($sku) : '0', $sku !== null ? '' : 'chưa đồng bộ sản phẩm'),
            ],
            'table' => ['title' => 'Hiệu quả theo sàn (30 ngày)', 'real' => true, 'cols' => ['Sàn', 'Shop', 'Đơn 30 ngày', 'Doanh thu 30 ngày', 'Trạng thái'], 'rows' => $rows, 'links' => $links],
            'side' => self::side('Việc cần làm để có dữ liệu sàn', $side, [], '', 'Các sàn đã kết nối. Đơn hàng tự đồng bộ.'),
        ];
    }

    /** Kỳ báo cáo từ ?ky= (30, 90, 365 ngày hoặc tất cả). */
    public static function period(): array
    {
        $k = (string) ($_GET['ky'] ?? '90');
        $opts = ['30' => '30 ngày', '90' => '90 ngày', '365' => '12 tháng', 'all' => 'Tất cả'];
        if (!isset($opts[$k])) { $k = '90'; }
        return ['key' => $k, 'label' => $opts[$k], 'opts' => $opts, 'from' => $k === 'all' ? '1970-01-01' : date('Y-m-d', strtotime("-$k day"))];
    }

    private static function pct(float $a, float $b, int $dec = 1): string
    {
        return $b > 0 ? num(100 * $a / $b, $dec) . '%' : '—';
    }

    /** Báo cáo quảng cáo: ROAS = doanh thu / chi, CPA = chi / đơn, CTR = nhấp / hiển thị. */
    private static function p_bao_cao_quang_cao(array $info): array
    {
        $P = self::period();
        $w = 'COALESCE(end_date, CURDATE()) >= ?';
        $by = Records::query("SELECT COALESCE(channel,'Khác') ch, COUNT(*) n, SUM(COALESCE(spend,0)) sp, SUM(COALESCE(revenue,0)) rv, SUM(COALESCE(orders,0)) od,
            SUM(COALESCE(clicks,0)) ck, SUM(COALESCE(impressions,0)) im FROM ka_campaigns WHERE $w GROUP BY ch ORDER BY sp DESC", [$P['from']]);
        $t = ['sp' => 0, 'rv' => 0, 'od' => 0, 'ck' => 0, 'im' => 0];
        $rows = [];
        foreach ($by as $r) {
            foreach ($t as $k => $_) { $t[$k] += (float) $r[$k]; }
            $rows[] = [$r['ch'], num((int) $r['n']), vnd((float) $r['sp']), vnd((float) $r['rv']), (float) $r['sp'] > 0 ? num($r['rv'] / $r['sp'], 1) : '—',
                num((float) $r['od']), (float) $r['od'] > 0 ? vnd(round($r['sp'] / $r['od'])) : '—', self::pct((float) $r['ck'], (float) $r['im'], 2)];
        }
        $loss = Records::query("SELECT id, name, spend, revenue FROM ka_campaigns WHERE $w AND spend > 0 AND COALESCE(revenue,0) < spend ORDER BY spend - COALESCE(revenue,0) DESC LIMIT 6", [$P['from']]);
        $missing = (int) self::n("SELECT COUNT(*) FROM ka_campaigns WHERE $w AND spend > 0 AND (impressions IS NULL OR clicks IS NULL OR orders IS NULL)", [$P['from']]);
        $side = array_map(static fn ($r) => [$r['name'], 'Chi ' . money_short((float) $r['spend']) . ' · thu ' . money_short((float) $r['revenue']) . ' (ROAS < 1)'], $loss);
        $links = array_map(static fn ($r) => self::open('campaigns', (int) $r['id']), $loss);
        if ($missing) {
            $side[] = [$missing . ' chiến dịch thiếu số hiển thị / nhấp / đơn', 'Nhập thêm để tính đủ CTR và CPA'];
            $links[] = url('ql', ['e' => 'campaigns']);
        }
        return [
            'period' => $P,
            'stats' => [
                self::stat('Đã chi quảng cáo', money_short($t['sp']), $P['label']),
                self::stat('ROAS', $t['sp'] > 0 ? num($t['rv'] / $t['sp'], 2) : '—', 'doanh thu ' . money_short($t['rv'])),
                self::stat('CPA (chi / đơn)', $t['od'] > 0 ? money_short(round($t['sp'] / $t['od'])) : '—', num($t['od']) . ' đơn'),
                self::stat('CTR (nhấp / hiển thị)', self::pct($t['ck'], $t['im'], 2), num($t['ck']) . ' nhấp'),
            ],
            'tables' => [
                ['title' => 'Theo kênh quảng cáo (' . $P['label'] . ')', 'real' => true, 'cols' => ['Kênh', 'Chiến dịch', 'Đã chi', 'Doanh thu', 'ROAS', 'Đơn', 'CPA', 'CTR'], 'rows' => $rows,
                    'links' => array_map(static fn ($r) => url('ql', ['e' => 'campaigns', 'channel' => $r['ch']]), $by), 'empty' => 'Chưa có chiến dịch nào trong kỳ.', 'add' => self::add('campaigns')],
                self::table('campaigns', 'Từng chiến dịch', ['name', 'channel', 'spend', 'roas', 'cpa', 'ctr', 'status'], ['where' => 'COALESCE(t.end_date, CURDATE()) >= ' . Records::pdo()->quote($P['from']), 'order' => 'spend DESC', 'limit' => 20]),
            ],
            'side' => self::side('Cần chú ý', $side, $links, '', 'Không có chiến dịch lỗ trong kỳ.'),
            'note' => 'ROAS = Doanh thu ÷ Đã chi. CPA = Đã chi ÷ Số đơn. CTR = Lượt nhấp ÷ Lượt hiển thị. Số liệu lấy từ các chiến dịch nhân viên nhập (ô Đã chi, Doanh thu, Hiển thị, Nhấp, Đơn).',
            'buttons' => [['Thêm chiến dịch', self::add('campaigns'), 'plus'], ['Danh sách chiến dịch', url('ql', ['e' => 'campaigns']), 'megaphone']],
        ];
    }

    /** Hoa hồng affiliate: doanh thu booking × % hoa hồng của KOL, trừ phần đã trả. */
    private static function p_hoa_hong(array $info): array
    {
        $P = self::period();
        $kols = Records::query("SELECT k.id, k.name, k.platform, k.commission pct, COUNT(b.id) n, COALESCE(SUM(b.revenue),0) rv,
                COALESCE(SUM(ROUND(COALESCE(b.revenue,0) * COALESCE(k.commission,0) / 100)),0) due, COALESCE(SUM(b.commission_paid),0) paid
            FROM ka_kols k JOIN ka_kol_bookings b ON b.kol_id = k.id AND b.status <> 'Đã huỷ' AND b.air_at >= ?
            GROUP BY k.id, k.name, k.platform, k.commission", [$P['from']]);
        usort($kols, static fn ($a, $b) => [$b['due'] - $b['paid'], $b['rv']] <=> [$a['due'] - $a['paid'], $a['rv']]);
        $t = ['rv' => 0, 'due' => 0, 'paid' => 0];
        foreach ($kols as $r) { foreach ($t as $k => $_) { $t[$k] += (float) $r[$k]; } }
        $rows = array_map(static fn ($r) => [$r['name'], $r['platform'] ?? '—', $r['pct'] !== null ? num((float) $r['pct'], 1) . '%' : 'warn|Chưa đặt %', num((int) $r['n']),
            vnd((float) $r['rv']), vnd((float) $r['due']), vnd((float) $r['paid']), ($r['due'] - $r['paid']) > 0 ? 'warn|' . vnd($r['due'] - $r['paid']) : 'ok|Đã trả đủ'], $kols);
        $noPct = array_values(array_filter($kols, static fn ($r) => $r['pct'] === null && (float) $r['rv'] > 0));
        return [
            'period' => $P,
            'stats' => [
                self::stat('Doanh thu qua KOL/KOC', money_short($t['rv']), $P['label']),
                self::stat('Hoa hồng phải trả', money_short($t['due'])),
                self::stat('Đã trả', money_short($t['paid'])),
                self::stat('Còn phải trả', money_short(max(0, $t['due'] - $t['paid'])), count($kols) . ' KOL/KOC', $t['due'] > $t['paid'] ? 'down' : 'flat'),
            ],
            'tables' => [
                ['title' => 'Hoa hồng theo KOL/KOC (' . $P['label'] . ')', 'real' => true, 'cols' => ['KOL/KOC', 'Nền tảng', '% hoa hồng', 'Booking', 'Doanh thu', 'Phải trả', 'Đã trả', 'Còn lại'],
                    'rows' => $rows, 'links' => array_map(static fn ($r) => self::open('kols', (int) $r['id']), $kols), 'empty' => 'Chưa có booking nào trong kỳ.', 'add' => self::add('kol_bookings')],
                self::table('kol_bookings', 'Booking gần đây', ['air_at', 'kol_id', 'title', 'revenue', 'commission', 'commission_paid'], ['where' => "t.status <> 'Đã huỷ'", 'limit' => 10]),
            ],
            'side' => self::side('KOL có doanh thu nhưng chưa đặt % hoa hồng', array_map(static fn ($r) => [$r['name'], 'Doanh thu ' . money_short((float) $r['rv'])], $noPct),
                array_map(static fn ($r) => self::open('kols', (int) $r['id']), $noPct), '', 'Tất cả KOL có doanh thu đều đã đặt % hoa hồng.'),
            'note' => 'Hoa hồng phải trả = Doanh thu của từng booking × % hoa hồng ghi trên hồ sơ KOL. Khi trả tiền, nhập số đã trả vào ô "Hoa hồng đã trả" của booking.',
            'buttons' => [['Thêm booking', self::add('kol_bookings'), 'plus'], ['Danh sách KOL/KOC', url('ql', ['e' => 'kols']), 'users']],
        ];
    }

    /** Hiệu quả video / nội dung đã đăng. */
    private static function p_hieu_qua_video(array $info): array
    {
        $P = self::period();
        $rows = Records::query("SELECT id, title, channel, format, views, likes, comments, shares, orders, revenue FROM ka_contents
            WHERE stage = 'Đã đăng' AND COALESCE(publish_at, updated_at) >= ? ORDER BY COALESCE(views,0) DESC", [$P['from']]);
        $t = ['views' => 0, 'eng' => 0, 'orders' => 0, 'revenue' => 0];
        $ch = [];
        foreach ($rows as $r) {
            $eng = (float) $r['likes'] + (float) $r['comments'] + (float) $r['shares'];
            $t['views'] += (float) $r['views']; $t['eng'] += $eng; $t['orders'] += (float) $r['orders']; $t['revenue'] += (float) $r['revenue'];
            $c = $r['channel'] ?: 'Khác';
            $ch[$c] ??= ['n' => 0, 'views' => 0, 'eng' => 0, 'orders' => 0, 'revenue' => 0];
            $ch[$c]['n']++; $ch[$c]['views'] += (float) $r['views']; $ch[$c]['eng'] += $eng; $ch[$c]['orders'] += (float) $r['orders']; $ch[$c]['revenue'] += (float) $r['revenue'];
        }
        $top = array_slice($rows, 0, 15);
        $noStats = array_values(array_filter($rows, static fn ($r) => $r['views'] === null));
        return [
            'period' => $P,
            'stats' => [
                self::stat('Video / bài đã đăng', num(count($rows)), $P['label']),
                self::stat('Tổng lượt xem', num($t['views'])),
                self::stat('Tỷ lệ tương tác', self::pct($t['eng'], $t['views'], 2), '(thích + bình luận + chia sẻ) ÷ xem'),
                self::stat('Đơn / doanh thu mang về', num($t['orders']) . ' đơn', money_short($t['revenue'])),
            ],
            'tables' => [
                ['title' => 'Xếp hạng theo lượt xem', 'real' => true, 'cols' => ['Nội dung', 'Kênh', 'Lượt xem', 'Tương tác', 'Đơn', 'Doanh thu'],
                    'rows' => array_map(static fn ($r) => [$r['title'], $r['channel'] ?? '—', $r['views'] !== null ? num((float) $r['views']) : 'warn|Chưa nhập',
                        self::pct((float) $r['likes'] + (float) $r['comments'] + (float) $r['shares'], (float) $r['views'], 2), num((float) $r['orders']), vnd((float) $r['revenue'])], $top),
                    'links' => array_map(static fn ($r) => self::open('contents', (int) $r['id']), $top), 'empty' => 'Chưa có nội dung nào ở giai đoạn "Đã đăng" trong kỳ.', 'more' => url('ql', ['e' => 'contents', 'stage' => 'Đã đăng'])],
                ['title' => 'Theo kênh đăng', 'real' => true, 'cols' => ['Kênh', 'Số bài', 'Lượt xem', 'Xem trung bình', 'Tương tác', 'Đơn', 'Doanh thu'],
                    'rows' => array_map(static fn ($c, $v) => [$c, num($v['n']), num($v['views']), num($v['n'] ? $v['views'] / $v['n'] : 0), self::pct($v['eng'], $v['views'], 2), num($v['orders']), vnd($v['revenue'])], array_keys($ch), $ch),
                    'empty' => 'Chưa có dữ liệu.'],
            ],
            'side' => self::side('Đã đăng nhưng chưa nhập lượt xem', array_map(static fn ($r) => [$r['title'], $r['channel'] ?? ''], array_slice($noStats, 0, 8)),
                array_map(static fn ($r) => self::open('contents', (int) $r['id']), array_slice($noStats, 0, 8)), '', 'Mọi nội dung đã đăng đều có số liệu.'),
            'note' => 'Số liệu lấy từ các nội dung ở giai đoạn "Đã đăng". Nhân viên nhập lượt xem, thích, bình luận, chia sẻ, đơn và doanh thu vào từng nội dung (hệ thống chưa tự lấy số từ TikTok/Facebook).',
            'buttons' => [['Thêm nội dung', self::add('contents'), 'plus'], ['Lịch đăng & nội dung', url('ql', ['e' => 'contents']), 'video']],
        ];
    }

    /** Tự động hoá: các quy tắc đang chạy trong hệ thống và số lần đã chạy (đếm từ dữ liệu thật). */
    private static function p_tu_dong_hoa(array $info): array
    {
        $c = static function (string $sql): string {
            try {
                return num(Records::scalar($sql));
            } catch (Throwable) {
                return '0';
            }
        };
        $notif = static fn (string $icon) => "SELECT COUNT(*) FROM ka_notifications WHERE icon = '$icon'";
        $rules = [
            ['Đơn hàng chuyển "Đã giao"', 'Tự tạo phiếu xuất kho, trừ tồn', $c("SELECT COUNT(DISTINCT ref_doc) FROM ka_stock_moves WHERE note = 'Tự động từ đơn hàng'"), 'Kinh doanh → Kho'],
            ['Đơn hàng được thu tiền', 'Tự ghi phiếu thu vào sổ Tài chính', $c("SELECT COUNT(*) FROM ka_transactions WHERE note LIKE '%(tự động)%'"), 'Kinh doanh → Tài chính'],
            ['Giao việc cho nhân viên', 'Gửi thông báo cho người nhận việc', $c($notif('assign')), 'Công việc'],
            ['Việc đổi trạng thái', 'Báo người giao việc, tự tính % tiến độ dự án', $c($notif('tasks')), 'Công việc → Dự án'],
            ['Gửi đề xuất chi', 'Tự chuyển CFO (trong hạn mức) hoặc CEO duyệt, báo người duyệt', $c($notif('shield')), 'Tài chính'],
            ['CEO duyệt kế hoạch từ ý tưởng', 'Tự tạo dự án, công việc, hồ sơ kế hoạch', $c('SELECT COUNT(*) FROM ka_ideas WHERE project_id IS NOT NULL'), 'Chiến lược → Dự án'],
            ['Yêu cầu thiết kế mới / đổi trạng thái', 'Báo người thiết kế và người yêu cầu', $c($notif('star')), 'Marketing → Design'],
            ['Yêu cầu hỗ trợ được giao', 'Báo nhân viên chăm sóc khách hàng', $c($notif('headset')), 'CSKH'],
            ['Tạo kỳ đối soát TMĐT', 'Tự cộng doanh thu đơn sàn trong kỳ, tự xếp Khớp / Lệch', $c('SELECT COUNT(*) FROM ka_ecom_settlements'), 'TMĐT → Tài chính'],
            ['Tin nhắn chat mới', 'Báo thành viên phòng chat', $c($notif('chat')), 'Chat'],
            ['Mỗi 10 phút', 'Kéo đơn, sản phẩm, tồn kho, tiền về ví từ TikTok Shop / Shopee; báo cáo, Phòng Live tự cập nhật theo đơn mới / huỷ', $c("SELECT COUNT(*) FROM ka_settings WHERE k = 'tt_auto_at'") === '0' ? '—' : 'liên tục', 'Sàn → CRM'],
            ['Ca live sắp tới / bắt đầu trễ / quên bấm Kết thúc', 'Nhắc người live trước 40 phút, báo quản lý khi ca trễ 10 phút, nhắc kết thúc phiên', $c("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE 'Sắp tới ca live%' OR body LIKE 'Chưa bắt đầu live%' OR body LIKE 'Phiên live của%'"), 'Phòng Live'],
            ['8h sáng mỗi ngày', 'Báo cáo sáng cho CEO + tổng kết live hôm qua cho quản lý', $c("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE 'Tổng kết live%'") . ' tổng kết live', 'AI AGENT KA → CEO'],
            ['Sáng thứ Hai', 'Gửi CEO bảng điểm tuần trước (top 3, ai đang trễ việc)', $c("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE 'Bảng điểm tuần%'"), 'Nhân sự'],
            ['Sáng thứ Hai', 'Nhắc người phụ trách cơ hội bán hàng quá hạn chốt / 14 ngày chưa cập nhật', $c("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE '%cơ hội bán hàng cần chăm%'"), 'Kinh doanh'],
            ['Nhắc việc buổi sáng', 'Mỗi người 1 thông báo gộp: việc đến hạn hôm nay, việc quá hạn, phiếu CSKH quá hạn, đề xuất chờ duyệt quá 1 ngày, khách đến hạn mua lại; quản trị nhận số phiếu CSKH quá hạn toàn công ty', $c("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE 'Chào buổi sáng! Bạn có%'"), 'Công việc'],
            ['Khách nhắn chờ quá 20 phút', '8h–22h, tối đa 1 lần / giờ: báo người trực CSKH và quản lý tên khách đang chờ, bấm vào mở thẳng hộp thư chưa trả lời', $c("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE '%khách nhắn chờ trả lời%'"), 'CSKH'],
            ['Lịch & KOL sắp tới', 'Nhắc người tạo trước 30 phút lịch làm việc, trước 2 giờ KOL lên sóng; sau 1 ngày nhắc nhập số đơn / doanh thu buổi KOL', $c("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE 'Sắp tới lúc%' OR body LIKE 'KOL % lên sóng lúc%' OR body LIKE 'Nhập kết quả buổi KOL%'"), 'Lịch / KOL'],
            ['Việc lặp lại', 'Bấm Hoàn thành việc có chọn Lặp lại => tự tạo việc kỳ sau cho cùng người', $c("SELECT COUNT(*) FROM ka_tasks WHERE `repeat` IS NOT NULL AND `repeat` <> 'Không lặp' AND status <> 'Hoàn thành'") . ' việc lặp đang chạy', 'Công việc'],
            ['Sinh nhật nhân sự', 'Sáng ngày sinh nhật báo cả công ty + gửi lời chúc; nhắc quản trị trước 1 ngày', $c("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE '%sinh nhật%'"), 'Nhân sự'],
            ['Ghi vi phạm cho người live', 'Báo người live, trừ tiền phạt vào thu nhập kỳ báo cáo', $c('SELECT COUNT(*) FROM ka_live_violations WHERE deleted_at IS NULL'), 'Phòng Live'],
        ];
        return [
            'stats' => [
                self::stat('Quy tắc đang bật', num(count($rules))),
                self::stat('Phiếu kho tự tạo', $rules[0][2]),
                self::stat('Phiếu thu tự ghi', $rules[1][2]),
                self::stat('Thông báo tự gửi', $c('SELECT COUNT(*) FROM ka_notifications')),
            ],
            'tables' => [['title' => 'Quy tắc tự động đang chạy', 'real' => true, 'cols' => ['Khi', 'Hệ thống tự làm', 'Đã chạy (lần)', 'Phân hệ', 'Trạng thái'],
                'rows' => array_map(static fn ($r) => [$r[0], $r[1], $r[2], $r[3], 'ok|Đang bật'], $rules)]],
            'note' => 'Đây là các quy tắc đã cài sẵn và đang chạy thật. Số lần chạy đếm từ dữ liệu trong hệ thống. Chưa có chức năng tự tạo quy tắc mới trên giao diện; muốn thêm quy tắc, anh mô tả cho đội kỹ thuật.',
            'buttons' => [['Nhật ký hoạt động', url('nhat-ky'), 'activity']],
        ];
    }

    /** KA Kết nối: trạng thái thật của từng kết nối. */
    private static function p_ka_ket_noi(array $info): array
    {
        $try = static function (callable $fn, mixed $def = []) {
            try {
                return $fn();
            } catch (Throwable) {
                return $def;
            }
        };
        $ago = static fn (int $t) => $t > 0 ? Notify::ago(date('Y-m-d H:i:s', $t)) : 'chưa chạy';
        $ttShops = $try(static fn () => TikTokShop::shops());
        $spShops = $try(static fn () => Shopee::shops());
        $ttAds = $try(static fn () => TikTokAds::configured() ? TikTokAds::accounts() : []);
        $spAds = $try(static fn () => ShopeeAds::configured() ? ShopeeAds::accounts() : []);
        $fbPages = $try(static fn () => Facebook::configured() ? Facebook::pages() : []);
        $ttErr = array_values(array_filter(array_map(static fn ($s) => (string) ($s['last_error'] ?? ''), $ttShops)));
        $live = $try(static fn () => TikTokLive::state(), ['at' => 0, 'error' => '', 'latest' => '', 'count' => 0]);
        $autoAt = (int) Settings::get('tt_auto_at', '0');
        $rows = [];
        $links = [];
        $add = static function (string $name, string $use, string $status, ?string $link) use (&$rows, &$links): void {
            $rows[] = [$name, $use, $status];
            $links[] = $link;
        };
        $add('TikTok Shop', 'Đơn hàng, SKU, tồn kho, tiền về ví, affiliate, tin nhắn khách', $ttShops
            ? ($ttErr ? 'bad|' . count($ttShops) . ' shop · ' . count($ttErr) . ' shop đang lỗi, bấm để xem' : 'ok|' . count($ttShops) . ' shop đã kết nối')
            : (TikTokShop::configured() ? 'warn|Đã cấu hình app, chưa kết nối shop' : 'warn|Chưa cấu hình (thiếu khoá app trong .env)'), Perm::canPage('tiktok') ? url('tiktok') : null);
        $add('Quảng cáo TikTok (GMV Max)', 'Chi phí QC, ROI, video, chiến dịch', $ttAds ? 'ok|' . count($ttAds) . ' tài khoản QC' : (TikTokAds::configured() ? 'warn|Chưa kết nối tài khoản QC' : 'warn|Chưa cấu hình'), Perm::canPage('tiktok-ads') ? url('tiktok-ads') : null);
        $add('Số liệu phiên LIVE TikTok', 'Người xem, GMV từng phiên live (Studio Live, Phòng Live)', $live['error'] !== '' ? 'warn|Chưa lấy được (bấm để xem hướng dẫn)' : ($live['count'] ? 'ok|' . num($live['count']) . ' phiên · cập nhật ' . $ago((int) $live['at']) : 'info|Chưa có dữ liệu'), Perm::canPage('studio-live') ? url('studio-live') : null);
        $add('Shopee', 'Đơn hàng, SKU, tiền về ví, tin nhắn khách', $spShops ? 'ok|' . count($spShops) . ' shop đã kết nối' : (Shopee::configured() ? 'warn|Đã cấu hình app, chưa kết nối shop' : 'warn|Chưa cấu hình (chờ Shopee duyệt tài khoản nhà phát triển)'), Perm::canPage('shopee') ? url('shopee') : null);
        $add('Quảng cáo Shopee', 'Chi phí QC, ROAS', $spAds ? 'ok|' . count($spAds) . ' shop chạy QC' : 'info|Chưa có (cần kết nối shop Shopee)', Perm::canPage('shopee-ads') ? url('shopee-ads') : null);
        $add('Facebook Fanpage', 'Tin nhắn khách hàng Messenger', $fbPages ? 'ok|' . count($fbPages) . ' trang đã kết nối' : (Facebook::configured() ? 'warn|Đã cấu hình app, chưa kết nối trang' : 'warn|Chưa cấu hình (thiếu khoá app Facebook trong .env)'), Perm::canPage('tin-nhan-kh') ? url('tin-nhan-kh') : null);
        $add('KA AI (Claude)', 'Trợ lý điều hành, AI AGENT KA, lập kế hoạch', Ai::ready() ? 'ok|Đã kết nối' : 'warn|' . (string) Ai::problem(), url('ka-ai'));
        $add('Tự đồng bộ sàn', 'Kéo đơn / QC / tiền về ví mỗi 10 phút (cron)', $autoAt > time() - 1800 ? 'ok|Lần gần nhất ' . $ago($autoAt) : ($autoAt ? 'bad|Lần gần nhất ' . $ago($autoAt) . ' (cron có thể đã dừng)' : 'info|Chưa chạy'), null);
        $add('Cơ sở dữ liệu MySQL', 'Lưu toàn bộ dữ liệu', 'ok|Đang hoạt động', null);
        $add('Zalo OA / Ngân hàng', 'Tin nhắn Zalo, đối soát thu chi tự động', 'info|Chưa kết nối', null);
        $connected = (int) (bool) $ttShops + (int) (bool) $ttAds + (int) (bool) $spShops + (int) (bool) $fbPages + (int) Ai::ready();
        return [
            'stats' => [self::stat('Đã kết nối', num($connected) . '/5', 'TikTok Shop, QC TikTok, Shopee, Facebook, KA AI'), self::stat('Shop TikTok', num(count($ttShops)), count($ttAds) . ' tài khoản QC'),
                self::stat('Shop Shopee', num(count($spShops)), count($fbPages) . ' fanpage Facebook'),
                self::stat('Tự đồng bộ', $autoAt ? $ago($autoAt) : 'Chưa chạy', 'mỗi 10 phút')],
            'table' => ['title' => 'Kết nối dữ liệu', 'real' => true, 'cols' => ['Dịch vụ', 'Dùng cho', 'Trạng thái'], 'rows' => $rows, 'links' => $links],
        ];
    }

    /** Số liệu cho trang Tổng quan (tính khi trang mở). */
    public static function overview(): ?array
    {
        if (!Records::ready()) {
            return null;
        }
        try {
            $rev = self::revenueByMonth(6);
            $m = self::month();
            $prevStart = date('Y-m-01', strtotime($m . ' -1 month'));
            $vals = $rev['values'];
            $cur = end($vals);
            $prev = $vals[count($vals) - 2] ?? 0;
            // So cùng kỳ: tháng này tới hôm nay với cùng các ngày đó của tháng trước (không so với cả tháng trước).
            [$pf, $pt] = Metrics::prevPeriod($m, date('Y-m-d'));
            $prevSame = array_sum(Metrics::dailyAll($pf, $pt));
            $thu = self::n("SELECT COALESCE(SUM(amount),0) FROM ka_transactions WHERE kind = 'Thu' AND status = 'Đã ghi sổ' AND tx_date >= ?", [$m]);
            $chi = self::n("SELECT COALESCE(SUM(amount),0) FROM ka_transactions WHERE kind = 'Chi' AND status = 'Đã ghi sổ' AND tx_date >= ?", [$m]);
            $chiPrev = self::n("SELECT COALESCE(SUM(amount),0) FROM ka_transactions WHERE kind = 'Chi' AND status = 'Đã ghi sổ' AND tx_date >= ? AND tx_date < ?", [$prevStart, $m]);
            $channels = ['Đại lý / sỉ (đơn tay)' => self::n("SELECT COALESCE(SUM(total),0) FROM ka_orders WHERE order_date >= ? AND status <> 'Đã huỷ'", [$m])];
            foreach (Metrics::byMonth(strtotime($m)) as $n => $byMonth) {
                $channels[$n] = (float) ($byMonth[substr($m, 0, 7)] ?? 0);
            }
            $feed = Records::query("(SELECT 'tasks' e, id, CONCAT('Việc mới: ', title) t, created_at c FROM ka_tasks ORDER BY id DESC LIMIT 5)
                UNION ALL (SELECT 'orders', id, CONCAT('Đơn hàng ', code, ': ', FORMAT(total, 0, 'de_DE'), ' đ'), created_at FROM ka_orders ORDER BY id DESC LIMIT 5)
                UNION ALL (SELECT 'approvals', id, CONCAT('Đề xuất: ', title, ' (', COALESCE(status,''), ')'), created_at FROM ka_approvals ORDER BY id DESC LIMIT 5)
                UNION ALL (SELECT 'customers', id, CONCAT('Khách hàng mới: ', name), created_at FROM ka_customers ORDER BY id DESC LIMIT 3)
                ORDER BY c DESC LIMIT 5");
            $goal = Records::query('SELECT name, target, current FROM ka_goals WHERE target > 0 ORDER BY deadline IS NULL, deadline LIMIT 1')[0] ?? null;
            return [
                'revenue' => $cur, 'revenue_prev' => $prevSame, 'revenue_prev_month' => $prev, 'prev_label' => date('j', strtotime($pf)) . '–' . date('j/n', strtotime($pt)), 'months' => $rev['labels'], 'series' => $vals,
                'profit' => $thu - $chi, 'chi' => $chi, 'chi_prev' => $chiPrev,
                'projects' => self::n("SELECT COUNT(*) FROM ka_projects WHERE status NOT IN ('Hoàn thành','Tạm dừng')"),
                'projects_late' => self::n("SELECT COUNT(*) FROM ka_projects WHERE status = 'Chậm tiến độ' OR (status NOT IN ('Hoàn thành','Tạm dừng') AND deadline < CURDATE())"),
                'staff' => self::n("SELECT COUNT(*) FROM ka_employees WHERE status <> 'Nghỉ việc' OR status IS NULL") ?: count(Users::all(true)),
                'channels' => $channels,
                'feed' => $feed,
                'top' => Records::rows('projects', ['where' => "t.status <> 'Hoàn thành'", 'limit' => 3]),
                'events' => Records::rows('events', ['where' => 't.start_at >= CURDATE()', 'order' => 'start_at ASC', 'limit' => 4]),
                'goal' => $goal,
                'late_tasks' => self::n("SELECT COUNT(*) FROM ka_tasks WHERE status NOT IN ('Hoàn thành','Tạm dừng') AND deadline < NOW()"),
                'pending' => self::n("SELECT COUNT(*) FROM ka_approvals WHERE status = 'Chờ duyệt'"),
            ];
        } catch (Throwable $e) {
            error_log('overview: ' . $e->getMessage());
            return null;
        }
    }
}

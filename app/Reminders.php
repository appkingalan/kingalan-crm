<?php
declare(strict_types=1);

/**
 * Nhắc việc buổi sáng (8–12h, mỗi ngày 1 lần, ka_settings remind_sent): mỗi người nhận 1 thông báo gộp
 * việc đến hạn hôm nay, việc quá hạn, phiếu CSKH quá hạn, khách mình phụ trách đến hạn mua lại hoặc sắp sinh nhật hoặc nợ quá hạn / vượt hạn mức, đề xuất chờ mình duyệt quá 1 ngày. Quản trị nhận thêm số phiếu CSKH quá hạn toàn công ty.
 */
final class Reminders
{
    /** @return array<string, array{today:int,late:int,cs:int,first:?string}> username => số liệu */
    public static function digest(?int $now = null): array
    {
        $now ??= time();
        $d0 = date('Y-m-d 00:00:00', $now);
        $d1 = date('Y-m-d 00:00:00', strtotime('+1 day', $now));
        $out = [];
        $put = static function (string $u, string $k, int $n, ?string $first) use (&$out): void {
            $out[$u] ??= ['today' => 0, 'late' => 0, 'cs' => 0, 'buy' => 0, 'appr' => 0, 'bday' => 0, 'debt' => 0, 'treo' => 0, 'deal' => 0, 'po' => 0, 'tk' => 0, 'tkd' => 0, 'nd' => 0, 'da' => 0, 'cd' => 0, 'mt' => 0, 'bc' => 0, 'ht' => 0, 'hen' => 0, 'td' => 0, 'first' => null];
            $out[$u][$k] += $n;
            $out[$u]['first'] ??= $first;
        };
        foreach (Records::query("SELECT assignee u, COUNT(*) n, MIN(title) t FROM ka_tasks WHERE status NOT IN ('Hoàn thành', 'Tạm dừng') AND assignee IS NOT NULL AND assignee <> ''
            AND deadline < ? GROUP BY assignee", [$d0]) as $r) {
            $put((string) $r['u'], 'late', (int) $r['n'], (string) $r['t']);
        }
        foreach (Records::query("SELECT assignee u, COUNT(*) n, MIN(title) t FROM ka_tasks WHERE status NOT IN ('Hoàn thành', 'Tạm dừng') AND assignee IS NOT NULL AND assignee <> ''
            AND deadline >= ? AND deadline < ? GROUP BY assignee", [$d0, $d1]) as $r) {
            $put((string) $r['u'], 'today', (int) $r['n'], (string) $r['t']);
        }
        foreach (Records::query("SELECT assignee u, COUNT(*) n FROM ka_cskh_cases WHERE status NOT IN ('Đã giải quyết', 'Đóng') AND assignee IS NOT NULL AND assignee <> ''
            AND due_date IS NOT NULL AND due_date < ? GROUP BY assignee", [date('Y-m-d', $now)]) as $r) {
            $put((string) $r['u'], 'cs', (int) $r['n'], null);
        }
        // Cơ hội bán hàng quá ngày dự kiến chốt mà chưa chốt / chưa báo thất bại => người phụ trách
        foreach (Records::query("SELECT owner u, COUNT(*) n FROM ka_deals WHERE stage NOT IN ('Chốt hợp đồng', 'Thất bại') AND owner IS NOT NULL AND owner <> ''
            AND expected_date IS NOT NULL AND expected_date < ? GROUP BY owner", [date('Y-m-d', $now)]) as $r) {
            $put((string) $r['u'], 'deal', (int) $r['n'], null);
        }
        // Đơn mua NCC đã đặt, quá ngày hẹn giao mà chưa nhận hàng => người phụ trách (gọi NCC / cập nhật)
        foreach (Records::query("SELECT owner u, COUNT(*) n FROM ka_purchase_orders WHERE status = 'Đã đặt' AND owner IS NOT NULL AND owner <> ''
            AND expected_date IS NOT NULL AND expected_date < ? GROUP BY owner", [date('Y-m-d', $now)]) as $r) {
            $put((string) $r['u'], 'po', (int) $r['n'], null);
        }
        // Thiết kế: người thiết kế có yêu cầu quá hạn giao / bị trả về cần sửa; người đặt có bản thiết kế chờ mình duyệt
        foreach (Records::query("SELECT assignee u, COUNT(*) n FROM ka_design_requests WHERE assignee IS NOT NULL AND assignee <> ''
            AND (status = 'Cần chỉnh sửa' OR (status IN ('Mới', 'Đang làm') AND deadline IS NOT NULL AND deadline < ?)) GROUP BY assignee", [date('Y-m-d', $now)]) as $r) {
            $put((string) $r['u'], 'tk', (int) $r['n'], null);
        }
        foreach (Records::query("SELECT created_by u, COUNT(*) n FROM ka_design_requests WHERE status = 'Chờ duyệt' AND created_by IS NOT NULL AND created_by <> '' AND created_by <> COALESCE(assignee, '') GROUP BY created_by") as $r) {
            $put((string) $r['u'], 'tkd', (int) $r['n'], null);
        }
        // Nội dung mình phụ trách đã qua lịch đăng mà chưa "Đã đăng"; dự án mình phụ trách quá hạn chưa xong
        foreach (Records::query("SELECT owner u, COUNT(*) n FROM ka_contents WHERE stage <> 'Đã đăng' AND owner IS NOT NULL AND owner <> ''
            AND publish_at IS NOT NULL AND publish_at < ? GROUP BY owner", [$d0]) as $r) {
            $put((string) $r['u'], 'nd', (int) $r['n'], null);
        }
        foreach (Records::query("SELECT owner u, COUNT(*) n FROM ka_projects WHERE status NOT IN ('Hoàn thành', 'Tạm dừng') AND owner IS NOT NULL AND owner <> ''
            AND deadline IS NOT NULL AND deadline < ? GROUP BY owner", [date('Y-m-d', $now)]) as $r) {
            $put((string) $r['u'], 'da', (int) $r['n'], null);
        }
        // Chiến dịch mình phụ trách đã qua ngày kết thúc mà vẫn "Đang chạy"; mục tiêu mình phụ trách quá hạn chưa xong
        foreach (Records::query("SELECT owner u, COUNT(*) n FROM ka_campaigns WHERE status = 'Đang chạy' AND owner IS NOT NULL AND owner <> ''
            AND end_date IS NOT NULL AND end_date < ? GROUP BY owner", [date('Y-m-d', $now)]) as $r) {
            $put((string) $r['u'], 'cd', (int) $r['n'], null);
        }
        foreach (Records::query("SELECT owner u, COUNT(*) n FROM ka_goals WHERE status NOT IN ('Hoàn thành', 'Tạm dừng') AND owner IS NOT NULL AND owner <> ''
            AND deadline IS NOT NULL AND deadline < ? GROUP BY owner", [date('Y-m-d', $now)]) as $r) {
            $put((string) $r['u'], 'mt', (int) $r['n'], null);
        }
        // Vị trí tuyển dụng mình phụ trách đã quá hạn tuyển mà chưa tuyển đủ
        foreach (Records::query("SELECT owner u, COUNT(*) n FROM ka_recruitments WHERE status NOT IN ('Đã tuyển đủ', 'Tạm dừng') AND owner IS NOT NULL AND owner <> ''
            AND deadline IS NOT NULL AND deadline < ? GROUP BY owner", [date('Y-m-d', $now)]) as $r) {
            $put((string) $r['u'], 'td', (int) $r['n'], null);
        }
        // Vướng mắc / đề xuất nhân viên gửi đích danh mình, chưa xử lý > 1 ngày hoặc đã quá "cần xử lý trước ngày" (gửi trống = quản trị, đã có khung Việc cần xử lý)
        foreach (Records::query("SELECT receiver u, COUNT(*) n FROM ka_work_reports WHERE status IN ('Mới', 'Đã xem', 'Đang xử lý') AND receiver IS NOT NULL AND receiver <> ''
            AND receiver <> COALESCE(created_by, '') AND (kind IN ('Vướng mắc cần hỗ trợ', 'Đề xuất') OR due_date IS NOT NULL)
            AND (created_at < ? OR (due_date IS NOT NULL AND due_date < ?)) GROUP BY receiver", [date('Y-m-d H:i:s', $now - 86400), date('Y-m-d', $now)]) as $r) {
            $put((string) $r['u'], 'bc', (int) $r['n'], null);
        }
        // Yêu cầu hỗ trợ giao cho mình, quá hạn xử lý theo mức ưu tiên (như Upcoming) mà chưa "Đã xử lý"
        foreach (Records::query("SELECT assignee u, COUNT(*) n FROM ka_tickets WHERE status <> 'Đã xử lý' AND assignee IS NOT NULL AND assignee <> ''
            AND DATE_ADD(created_at, INTERVAL CASE priority WHEN 'Khẩn cấp' THEN 4 WHEN 'Cao' THEN 8 WHEN 'Thấp' THEN 72 ELSE 24 END HOUR) < ? GROUP BY assignee", [date('Y-m-d H:i:s', $now)]) as $r) {
            $put((string) $r['u'], 'ht', (int) $r['n'], null);
        }
        // Khách mình phụ trách đã tới ngày "Hẹn liên hệ lại"
        foreach (Records::query("SELECT owner u, COUNT(*) n FROM ka_customers WHERE next_contact IS NOT NULL AND next_contact <= ? AND owner IS NOT NULL AND owner <> ''
            AND (status IS NULL OR status <> 'Ngừng') GROUP BY owner", [date('Y-m-d', $now)]) as $r) {
            $put((string) $r['u'], 'hen', (int) $r['n'], null);
        }
        // Đề xuất chờ duyệt quá 1 ngày => người duyệt (để trống người duyệt = mọi quản trị)
        $admins = array_column(Records::query("SELECT username FROM users WHERE active = 1 AND level = 'admin'"), 'username');
        foreach (Records::query("SELECT approver FROM ka_approvals WHERE status = 'Chờ duyệt' AND created_at < ?", [date('Y-m-d H:i:s', $now - 86400)]) as $r) {
            foreach ($r['approver'] ? [(string) $r['approver']] : $admins as $u) {
                $put((string) $u, 'appr', 1, null);
            }
        }
        try {
            foreach (Birthdays::customers(null, 3, $now) as $c) { // khách sinh nhật hôm nay / 3 ngày tới => người phụ trách
                if ($c['owner'] !== '') {
                    $put($c['owner'], 'bday', 1, null);
                }
            }
        } catch (Throwable) {
        }
        try {
            foreach (Credit::risky(null, $now) as $c) { // khách nợ quá hạn / vượt hạn mức => người phụ trách
                if ($c['owner'] !== '') {
                    $put($c['owner'], 'debt', 1, null);
                }
            }
        } catch (Throwable) {
        }
        try {
            foreach (OrderFlow::stuck(null, $now) as $o) { // đơn hàng bị treo => nhân viên bán
                if ($o['owner'] !== '') {
                    $put($o['owner'], 'treo', 1, null);
                }
            }
        } catch (Throwable) {
        }
        try {
            foreach (CustomerView::dueList(null, 500, $now) as $c) { // khách đến hạn / trễ mua lại => người phụ trách
                if ($c['owner'] !== '') {
                    $put($c['owner'], 'buy', 1, null);
                }
            }
        } catch (Throwable) {
        }
        return $out;
    }

    /**
     * Việc của riêng 1 người hôm nay (khung "Việc của tôi hôm nay" trên Tổng quan), cùng nguồn với tin nhắc buổi sáng.
     * @return list<array{icon:string,tone:string,label:string,detail:string,link:string}>
     */
    public static function mine(string $u, ?int $now = null): array
    {
        $now ??= time();
        $x = self::digest($now)[$u] ?? null;
        $kd = url('kinh-doanh');
        $out = [];
        try {
            $day = date('Y-m-d', $now);
            if (Attendance::since() !== null && Attendance::workday($day) && !Attendance::row($u, $day) && (int) date('G', $now) >= 7) {
                $out[] = ['icon' => 'clock', 'tone' => 'gold', 'label' => 'Chưa vào ca hôm nay', 'detail' => 'Bấm "Vào ca" trên thanh trên cùng để chấm công', 'link' => url('cham-cong')];
            }
        } catch (Throwable) {
        }
        $stale = 0;
        try { // khách mình phụ trách lâu chưa ai liên hệ (≥ 60 ngày)
            $sw = Records::staleWhere(Records::def('customers'), ['lau' => 60]);
            $stale = (int) Records::scalar('SELECT COUNT(*) FROM ka_customers t WHERE t.owner = ? AND ' . $sw['where'], [$u]);
        } catch (Throwable) {
        }
        try { // đề xuất dời hạn chờ mình (người giao việc) trả lời
            $w = Extend::waiting($u);
            if ($w) {
                $out[] = ['icon' => 'clock', 'tone' => 'gold', 'label' => num(count($w)) . ' đề xuất dời hạn chờ bạn trả lời', 'detail' => 'VD: ' . mb_strimwidth($w[0]['title'], 0, 60, '…'), 'link' => url('ql', ['e' => 'tasks', 'id' => $w[0]['id']]) . '#doi-han'];
            }
        } catch (Throwable) {
        }
        try { // đơn mình bán hẹn giao hôm nay / đã trễ hẹn
            $dv = array_values(array_filter(Deliveries::upcoming($u, 0, $now), static fn ($d) => $d['days'] <= 0));
            if ($dv) {
                $lt = count(array_filter($dv, static fn ($d) => $d['days'] < 0));
                $out[] = ['icon' => 'send', 'tone' => $lt ? 'red' : 'gold', 'label' => num(count($dv)) . ' đơn hẹn giao hôm nay' . ($lt ? ' (' . num($lt) . ' trễ hẹn)' : ''), 'detail' => implode(', ', array_map(static fn ($d) => $d['code'] . ' ' . $d['customer'], array_slice($dv, 0, 3))), 'link' => $kd . '#lich-giao'];
            }
        } catch (Throwable) {
        }
        $staleItem = $stale > 0 ? ['icon' => 'users', 'tone' => 'gold', 'label' => num($stale) . ' khách của bạn chưa liên hệ ≥ 60 ngày', 'detail' => 'Gọi / nhắn hỏi thăm để giữ khách', 'link' => url('ql', ['e' => 'customers', 'lau' => 60, 'mine' => 1])] : null;
        if (!$x) {
            return $staleItem ? [...$out, $staleItem] : $out;
        }
        $add = static function (int $n, string $icon, string $tone, string $label, string $detail, string $link) use (&$out): void {
            if ($n > 0) {
                $out[] = ['icon' => $icon, 'tone' => $tone, 'label' => num($n) . ' ' . $label, 'detail' => $detail, 'link' => $link];
            }
        };
        $add($x['late'], 'tasks', 'red', 'việc quá hạn', $x['first'] ? 'VD: ' . mb_substr($x['first'], 0, 60) : 'Làm xong hoặc báo người giao dời hạn', url('ql', ['e' => 'tasks', 'mine' => 1, 'qua_han' => 1]));
        $add($x['today'], 'tasks', 'gold', 'việc đến hạn hôm nay', 'Trong danh sách việc của bạn', url('ql', ['e' => 'tasks', 'mine' => 1]));
        $add($x['appr'], 'shield', 'red', 'đề xuất chờ bạn duyệt quá 1 ngày', 'Người đề xuất đang chờ', url('phe-duyet'));
        $add($x['cs'], 'headset', 'red', 'phiếu CSKH quá hạn', 'Khách đang chờ phản hồi', url('ql', ['e' => 'cskh_cases', 'mine' => 1, 'qua_han' => 1]));
        $add($x['treo'], 'cart', 'gold', 'đơn hàng bị treo', 'Chuyển bước hoặc huỷ để khách không chờ', $kd . '#don-treo');
        $add($x['deal'], 'target', 'gold', 'cơ hội quá ngày dự kiến chốt', 'Gọi chốt, dời ngày hoặc báo thất bại để dự báo doanh thu đúng', url('ql', ['e' => 'deals', 'mine' => 1, 'qua_han' => 1]));
        $add($x['tk'], 'star', 'red', 'yêu cầu thiết kế quá hạn / cần chỉnh sửa', 'Làm xong thì đính tệp và chuyển "Chờ duyệt"', url('ql', ['e' => 'design_requests', 'mine' => 1]));
        $add($x['tkd'], 'star', 'gold', 'bản thiết kế chờ bạn duyệt', 'Xem tệp rồi chuyển "Hoàn thành" hoặc "Cần chỉnh sửa"', url('ql', ['e' => 'design_requests', 'status' => 'Chờ duyệt']));
        $add($x['nd'], 'video', 'red', 'nội dung quá lịch đăng chưa đăng', 'Đăng rồi chuyển "Đã đăng" + dán link, hoặc dời lịch', url('ql', ['e' => 'contents', 'mine' => 1, 'qua_han' => 1]));
        $add($x['da'], 'layers', 'red', 'dự án quá hạn chưa xong', 'Cập nhật tiến độ hoặc xin gia hạn', url('ql', ['e' => 'projects', 'mine' => 1, 'qua_han' => 1]));
        $add($x['cd'], 'megaphone', 'red', 'chiến dịch đã hết hạn vẫn "Đang chạy"', 'Tắt quảng cáo, nhập Đã chi + Doanh thu rồi chuyển "Hoàn thành"', url('ql', ['e' => 'campaigns', 'mine' => 1, 'qua_han' => 1]));
        $add($x['mt'], 'target', 'red', 'mục tiêu quá hạn chưa xong', 'Cập nhật kết quả, chốt Hoàn thành hoặc đặt hạn mới', url('ql', ['e' => 'goals', 'mine' => 1, 'qua_han' => 1]));
        $add($x['td'], 'user-plus', 'red', 'vị trí tuyển dụng quá hạn chưa tuyển đủ', 'Đẩy thêm nguồn hồ sơ, dời hạn hoặc chuyển "Tạm dừng"', url('ql', ['e' => 'recruitments', 'mine' => 1, 'qua_han' => 1]));
        $add($x['bc'], 'file', 'red', 'vướng mắc / đề xuất gửi bạn chưa xử lý', 'Phản hồi rồi chuyển "Đã xử lý"', url('ql', ['e' => 'work_reports', 'mine' => 1]));
        $add($x['ht'], 'headset', 'red', 'yêu cầu hỗ trợ giao bạn đã quá hạn xử lý', 'Xử lý rồi chuyển "Đã xử lý"', url('ql', ['e' => 'tickets', 'mine' => 1]));
        $add($x['hen'], 'phone', 'red', 'khách đến hẹn liên hệ lại', 'Gọi / nhắn khách, xong thì đổi hoặc xoá ngày hẹn', url('ql', ['e' => 'customers', 'mine' => 1, 'hen' => 1]));
        $add($x['po'], 'package', 'red', 'đơn mua NCC trễ hẹn giao', 'Gọi nhà cung cấp hỏi ngày giao; nhận rồi thì bấm Nhận hàng', url('ql', ['e' => 'purchase_orders', 'mine' => 1, 'qua_han' => 1]));
        $add($x['debt'], 'coins', 'red', 'khách nợ quá hạn / vượt hạn mức', 'Gọi nhắc thu tiền', $kd . '#no-qua-han');
        $add($x['buy'], 'users', 'gold', 'khách đến hạn mua lại', 'Gọi trước khi khách mua chỗ khác', $kd . '#khach-mua-lai');
        $add($x['bday'], 'gift', 'gold', 'khách sắp sinh nhật (3 ngày tới)', 'Chúc mừng / tặng ưu đãi', $kd . '#sinh-nhat-khach');
        $out = $staleItem ? [...$out, $staleItem] : $out;
        usort($out, static fn ($a, $b) => ($b['tone'] === 'red') <=> ($a['tone'] === 'red')); // mục gấp (đỏ) lên đầu, giữ thứ tự còn lại
        return $out;
    }

    /** Link của tin nhắc buổi sáng: nhiều loại việc => khung "Việc của tôi hôm nay" ở Tổng quan; 1 loại => mở thẳng đúng danh sách. */
    public static function digestLink(array $x, int $kinds, string $u = ''): string
    {
        if ($kinds > 1) {
            return url('tong-quan') . '#viec-cua-toi';
        }
        $kd = url('kinh-doanh');
        return match (true) {
            ($x['today'] ?? 0) + ($x['late'] ?? 0) > 0 => url('ql', ['e' => 'tasks', 'mine' => 1]),
            ($x['appr'] ?? 0) > 0 => url('phe-duyet'),
            ($x['cs'] ?? 0) > 0 => url('ql', ['e' => 'cskh_cases', 'mine' => 1, 'qua_han' => 1]),
            ($x['tk'] ?? 0) > 0 => url('ql', ['e' => 'design_requests', 'mine' => 1]),
            ($x['tkd'] ?? 0) > 0 => url('ql', ['e' => 'design_requests', 'status' => 'Chờ duyệt']),
            ($x['nd'] ?? 0) > 0 => url('ql', ['e' => 'contents', 'mine' => 1, 'qua_han' => 1]),
            ($x['da'] ?? 0) > 0 => url('ql', ['e' => 'projects', 'mine' => 1, 'qua_han' => 1]),
            ($x['cd'] ?? 0) > 0 => url('ql', ['e' => 'campaigns', 'mine' => 1, 'qua_han' => 1]),
            ($x['mt'] ?? 0) > 0 => url('ql', ['e' => 'goals', 'mine' => 1, 'qua_han' => 1]),
            ($x['td'] ?? 0) > 0 => url('ql', ['e' => 'recruitments', 'mine' => 1, 'qua_han' => 1]),
            ($x['bc'] ?? 0) > 0 => url('ql', ['e' => 'work_reports', 'mine' => 1]),
            ($x['ht'] ?? 0) > 0 => url('ql', ['e' => 'tickets', 'mine' => 1]),
            ($x['hen'] ?? 0) > 0 => url('ql', ['e' => 'customers', 'mine' => 1, 'hen' => 1]),
            ($x['po'] ?? 0) > 0 => url('ql', ['e' => 'purchase_orders', 'mine' => 1, 'qua_han' => 1]),
            ($x['deal'] ?? 0) > 0 => url('ql', ['e' => 'deals', 'mine' => 1, 'qua_han' => 1]),
            ($x['debt'] ?? 0) > 0 => $kd . '#no-qua-han',
            ($x['treo'] ?? 0) > 0 => $kd . '#don-treo',
            ($x['buy'] ?? 0) > 0 => $kd . '#khach-mua-lai',
            default => $kd . '#sinh-nhat-khach',
        };
    }

    /** @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $today = date('Y-m-d', $now);
        if ((int) date('G', $now) < 8 || (int) date('G', $now) >= 12 || Settings::get('remind_sent') === $today) {
            return [];
        }
        Settings::set('remind_sent', $today);
        $active = array_column(Records::query('SELECT username, level FROM users WHERE active = 1'), 'level', 'username');
        $out = [];
        foreach (self::digest($now) as $u => $x) {
            if (!isset($active[$u])) {
                continue;
            }
            $parts = [];
            if ($x['today']) { $parts[] = $x['today'] . ' việc đến hạn hôm nay'; }
            if ($x['late']) { $parts[] = $x['late'] . ' việc quá hạn'; }
            if ($x['cs']) { $parts[] = $x['cs'] . ' phiếu CSKH quá hạn'; }
            if ($x['appr']) { $parts[] = $x['appr'] . ' đề xuất chờ bạn duyệt quá 1 ngày'; }
            if ($x['buy']) { $parts[] = $x['buy'] . ' khách đến hạn mua lại'; }
            if ($x['bday']) { $parts[] = $x['bday'] . ' khách sắp sinh nhật (3 ngày tới)'; }
            if ($x['debt']) { $parts[] = $x['debt'] . ' khách nợ quá hạn / vượt hạn mức cần thu'; }
            if ($x['treo']) { $parts[] = $x['treo'] . ' đơn hàng bị treo cần chuyển bước'; }
            if ($x['tk']) { $parts[] = $x['tk'] . ' yêu cầu thiết kế quá hạn / cần chỉnh sửa'; }
            if ($x['tkd']) { $parts[] = $x['tkd'] . ' bản thiết kế chờ bạn duyệt'; }
            if ($x['nd']) { $parts[] = $x['nd'] . ' nội dung quá lịch đăng chưa đăng'; }
            if ($x['da']) { $parts[] = $x['da'] . ' dự án quá hạn chưa xong'; }
            if ($x['cd']) { $parts[] = $x['cd'] . ' chiến dịch hết hạn vẫn "Đang chạy"'; }
            if ($x['mt']) { $parts[] = $x['mt'] . ' mục tiêu quá hạn chưa xong'; }
            if ($x['td']) { $parts[] = $x['td'] . ' vị trí tuyển dụng quá hạn'; }
            if ($x['bc']) { $parts[] = $x['bc'] . ' vướng mắc / đề xuất gửi bạn chưa xử lý'; }
            if ($x['ht']) { $parts[] = $x['ht'] . ' yêu cầu hỗ trợ quá hạn xử lý'; }
            if ($x['hen']) { $parts[] = $x['hen'] . ' khách đến hẹn liên hệ lại'; }
            if ($x['po']) { $parts[] = $x['po'] . ' đơn mua NCC trễ hẹn giao'; }
            if ($x['deal']) { $parts[] = $x['deal'] . ' cơ hội quá ngày dự kiến chốt'; }
            $msg = 'Chào buổi sáng! Bạn có ' . implode(', ', $parts) . ($x['first'] ? ' (VD: ' . mb_substr($x['first'], 0, 60) . ')' : '') . '.';
            Notify::send($u, 'clock', $msg, self::digestLink($x, count($parts), (string) $u));
            $out[] = $u . ': ' . $msg;
        }
        $cs = (int) Records::scalar("SELECT COUNT(*) FROM ka_cskh_cases WHERE status NOT IN ('Đã giải quyết', 'Đóng') AND due_date IS NOT NULL AND due_date < ?", [$today]);
        if ($cs > 0) {
            $msg = 'CSKH: ' . $cs . ' phiếu khách hàng đang quá hạn xử lý trên toàn công ty.';
            foreach ($active as $u => $lv) {
                if ($lv === 'admin') {
                    Notify::send((string) $u, 'headset', $msg, url('cskh'));
                }
            }
            $out[] = $msg;
        }
        return $out;
    }
}

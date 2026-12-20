<?php
declare(strict_types=1);

/**
 * Nhắc lịch sắp tới (cron 10 phút): lịch làm việc trước 30 phút, livestream / booking KOL trước 2 giờ (báo người tạo),
 * và sau khi KOL lên sóng 1 ngày mà chưa nhập kết quả (số đơn / doanh thu) thì nhắc nhập để tính đúng hiệu quả KOL.
 * Đã nhắc lưu ở ka_settings up_sent (khoá => thời điểm), tự dọn sau 7 ngày.
 */
final class Upcoming
{
    /** @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $sent = json_decode((string) Settings::get('up_sent'), true);
        $sent = is_array($sent) ? array_filter($sent, static fn ($t) => (int) $t > $now - 7 * 86400) : [];
        $out = [];
        $fmt = static fn (string $dt) => date('H:i d/m', strtotime($dt));
        $send = static function (string $key, ?string $user, string $icon, string $msg, string $link) use (&$sent, &$out, $now): void {
            if (isset($sent[$key]) || !$user) {
                return;
            }
            $sent[$key] = $now;
            Notify::send($user, $icon, $msg, $link);
            $out[] = $user . ': ' . $msg;
        };
        $win = [date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + 30 * 60)];
        foreach (Records::query('SELECT id, title, start_at, location, attendees, created_by FROM ka_events WHERE start_at > ? AND start_at <= ?', $win) as $e) {
            $msg = 'Sắp tới lúc ' . $fmt($e['start_at']) . ': ' . $e['title'] . ($e['location'] ? ' tại ' . $e['location'] : '');
            foreach (array_unique([(string) $e['created_by'], ...self::attendees((string) $e['attendees'])]) as $u) {
                $send('ev:' . $e['id'] . ':' . $e['start_at'] . ($u === (string) $e['created_by'] ? '' : ':' . $u), $u, 'calendar', $msg, url('ql', ['e' => 'events', 'id' => $e['id']]));
            }
        }
        $win2 = [date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + 2 * 3600)];
        foreach (Records::query("SELECT b.id, b.title, b.air_at, b.created_by, k.name kol FROM ka_kol_bookings b LEFT JOIN ka_kols k ON k.id = b.kol_id
            WHERE b.air_at > ? AND b.air_at <= ? AND b.status <> 'Đã huỷ'", $win2) as $b) {
            $send('kb:' . $b['id'] . ':' . $b['air_at'], $b['created_by'], 'video', 'KOL ' . ($b['kol'] ?: '') . ' lên sóng lúc ' . $fmt($b['air_at']) . ': ' . $b['title'] . '. Kiểm tra mẫu, link sản phẩm, mã giảm giá.', url('ql', ['e' => 'kol_bookings', 'id' => $b['id']]));
        }
        // Việc sắp tới hạn trong 2 giờ, chưa xong => nhắc người làm 1 lần (bỏ hạn 00:00 / 23:59 = chỉ ghi ngày, đã có tin buổi sáng)
        foreach (Records::query("SELECT id, title, assignee, deadline, status FROM ka_tasks WHERE deadline > ? AND deadline <= ? AND status NOT IN ('Hoàn thành', 'Tạm dừng', 'Chờ duyệt')
            AND assignee IS NOT NULL AND assignee <> '' AND TIME(deadline) NOT IN ('00:00:00', '23:59:00', '23:59:59') LIMIT 200", [date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + 2 * 3600)]) as $t) {
            $send('tk:' . $t['id'] . ':' . $t['deadline'], (string) $t['assignee'], 'tasks', 'Còn dưới 2 giờ tới hạn ' . $fmt((string) $t['deadline']) . ': "' . $t['title'] . '" (' . $t['status'] . '). Xong thì chuyển Chờ duyệt / Hoàn thành; không kịp thì báo người giao.', url('ql', ['e' => 'tasks', 'id' => $t['id']]));
        }
        // Nội dung đã lên lịch, sắp tới giờ đăng (1 giờ) => nhắc người phụ trách đăng đúng giờ, đăng xong dán link
        foreach (Records::query("SELECT id, title, channel, publish_at, owner, created_by FROM ka_contents WHERE publish_at > ? AND publish_at <= ? AND stage = 'Đã lên lịch'",
            [date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + 3600)]) as $c) {
            $send('ct:' . $c['id'] . ':' . $c['publish_at'], $c['owner'] ?: $c['created_by'], 'video', 'Đến giờ đăng lúc ' . $fmt($c['publish_at']) . ' (' . $c['channel'] . '): "' . $c['title'] . '". Đăng xong chuyển "Đã đăng" và dán link bài.', url('ql', ['e' => 'contents', 'id' => $c['id']]));
        }
        foreach (Records::query("SELECT c.id, c.name, c.phone, c.interview_at, c.owner, c.created_by, r.owner r_owner, r.position FROM ka_candidates c LEFT JOIN ka_recruitments r ON r.id = c.recruitment_id
            WHERE c.interview_at > ? AND c.interview_at <= ? AND c.stage IN ('Mới', 'Đã liên hệ', 'Hẹn phỏng vấn')", [date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + 3600)]) as $c) {
            $send('pv:' . $c['id'] . ':' . $c['interview_at'], $c['owner'] ?: ($c['r_owner'] ?: $c['created_by']), 'user-plus', 'Phỏng vấn ' . $c['name'] . ($c['position'] ? ' (' . $c['position'] . ')' : '') . ' lúc ' . $fmt($c['interview_at']) . ($c['phone'] ? ' · ' . $c['phone'] : '') . '. Xem CV và ghi đánh giá sau buổi.', url('ql', ['e' => 'candidates', 'id' => $c['id']]));
        }
        // Lên sóng 1–7 ngày trước, chưa có kết quả => nhắc nhập số đơn / doanh thu
        foreach (Records::query("SELECT b.id, b.title, b.air_at, b.created_by, k.name kol FROM ka_kol_bookings b LEFT JOIN ka_kols k ON k.id = b.kol_id
            WHERE b.air_at <= ? AND b.air_at > ? AND b.status NOT IN ('Đã huỷ', 'Hoàn thành') AND COALESCE(b.orders, 0) = 0 AND COALESCE(b.revenue, 0) = 0",
            [date('Y-m-d H:i:s', $now - 86400), date('Y-m-d H:i:s', $now - 7 * 86400)]) as $b) {
            if ((int) date('G', $now) < 8) {
                break; // nhắc trong giờ làm
            }
            $send('kr:' . $b['id'], $b['created_by'], 'chart', 'Nhập kết quả buổi KOL ' . ($b['kol'] ?: '') . ' "' . $b['title'] . '" (' . date('d/m', strtotime($b['air_at'])) . '): số đơn, doanh thu, chuyển Hoàn thành để tính đúng hiệu quả KOL.', url('ql', ['e' => 'kol_bookings', 'id' => $b['id']]));
        }
        // Việc nhân viên báo xong (Chờ duyệt) mà người giao chưa duyệt sau 1 ngày => nhắc người giao 1 lần
        if ((int) date('G', $now) >= 8) {
            foreach (Records::query("SELECT id, title, assignee, created_by, updated_at FROM ka_tasks WHERE status = 'Chờ duyệt' AND updated_at < ? AND created_by IS NOT NULL AND created_by <> '' AND created_by <> assignee LIMIT 100", [date('Y-m-d H:i:s', $now - 86400)]) as $t) {
                $send('td:' . $t['id'] . ':' . $t['updated_at'], (string) $t['created_by'], 'tasks', (Users::names()[$t['assignee']] ?? ($t['assignee'] ?: 'Nhân viên')) . ' báo xong "' . $t['title'] . '" từ ' . $fmt((string) $t['updated_at']) . ', đang chờ bạn duyệt. Kiểm tra rồi chuyển Hoàn thành hoặc trả lại.', url('ql', ['e' => 'tasks', 'id' => $t['id']]));
            }
        }
        // Báo cáo / vướng mắc có "Cần xử lý trước ngày" = hôm nay mà chưa xử lý => nhắc người nhận (trống = quản trị) 1 lần trong giờ làm
        if ((int) date('G', $now) >= 8) {
            $admins = null;
            foreach (Records::query("SELECT id, title, kind, receiver, created_by FROM ka_work_reports WHERE due_date = ? AND status <> 'Đã xử lý'", [date('Y-m-d', $now)]) as $r) {
                $to = $r['receiver'] ? [(string) $r['receiver']] : ($admins ??= array_column(array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin'), 'username'));
                foreach ($to as $u) {
                    $send('wr:' . $r['id'] . ':' . $u, $u, 'file', 'Hạn hôm nay: ' . mb_strtolower((string) $r['kind']) . ' "' . $r['title'] . '" của ' . (Users::names()[$r['created_by']] ?? $r['created_by']) . ' chưa xử lý. Phản hồi rồi chuyển "Đã xử lý".', url('ql', ['e' => 'work_reports', 'id' => $r['id']]));
                }
            }
        }
        // Từ 8h: yêu cầu thiết kế hạn giao hôm nay => người thiết kế; dự án hạn trong 2 ngày chưa xong => người phụ trách;
        // chiến dịch "Đang chạy" kết thúc hôm nay => người phụ trách (nhắc chốt số + chuyển Hoàn thành)
        if ((int) date('G', $now) >= 8) {
            $d = date('Y-m-d', $now);
            foreach (Records::query("SELECT id, title, assignee FROM ka_design_requests WHERE deadline = ? AND assignee IS NOT NULL AND assignee <> '' AND status NOT IN ('Hoàn thành', 'Huỷ', 'Chờ duyệt')", [$d]) as $r) {
                $send('tk:' . $r['id'] . ':' . $d, (string) $r['assignee'], 'star', 'Hạn giao thiết kế hôm nay: "' . $r['title'] . '". Xong thì đính tệp và chuyển "Chờ duyệt".', url('ql', ['e' => 'design_requests', 'id' => $r['id']]));
            }
            foreach (Records::query("SELECT id, name, owner, deadline, progress FROM ka_projects WHERE deadline >= ? AND deadline <= ? AND owner IS NOT NULL AND owner <> '' AND status NOT IN ('Hoàn thành', 'Tạm dừng')", [$d, date('Y-m-d', $now + 2 * 86400)]) as $r) {
                $left = (int) round((strtotime((string) $r['deadline']) - strtotime($d)) / 86400);
                $send('da:' . $r['id'] . ':' . $r['deadline'], (string) $r['owner'], 'layers', 'Dự án "' . $r['name'] . '" ' . ($left ? 'còn ' . $left . ' ngày tới hạn' : 'tới hạn hôm nay') . ', tiến độ ' . (int) $r['progress'] . '%. Cập nhật tiến độ hoặc xin gia hạn.', url('du-an', ['id' => $r['id']]));
            }
            foreach (Records::query("SELECT id, name, owner FROM ka_campaigns WHERE end_date = ? AND status = 'Đang chạy' AND owner IS NOT NULL AND owner <> ''", [$d]) as $r) {
                $send('cd:' . $r['id'] . ':' . $d, (string) $r['owner'], 'megaphone', 'Chiến dịch "' . $r['name'] . '" kết thúc hôm nay. Tắt quảng cáo, nhập Đã chi + Doanh thu mang về rồi chuyển "Hoàn thành".', url('ql', ['e' => 'campaigns', 'id' => $r['id']]));
            }
        }
        // Yêu cầu hỗ trợ quá hạn xử lý (theo mức ưu tiên) => nhắc người xử lý (chưa giao => quản trị), 1 lần
        $admins2 = null;
        foreach (Records::query("SELECT id, title, assignee, priority FROM ka_tickets WHERE status <> 'Đã xử lý'
            AND DATE_ADD(created_at, INTERVAL CASE priority WHEN 'Khẩn cấp' THEN 4 WHEN 'Cao' THEN 8 WHEN 'Thấp' THEN 72 ELSE 24 END HOUR) < ?", [date('Y-m-d H:i:s', $now)]) as $t) {
            $to = $t['assignee'] ? [(string) $t['assignee']] : ($admins2 ??= array_column(array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin'), 'username'));
            foreach ($to as $u) {
                $send('tkq:' . $t['id'] . ':' . $u, $u, 'headset', 'Yêu cầu hỗ trợ "' . $t['title'] . '" (' . ($t['priority'] ?: 'Bình thường') . ') đã quá hạn xử lý' . ($t['assignee'] ? '' : ', chưa giao người') . '. Xử lý hoặc cập nhật trạng thái.', url('ql', ['e' => 'tickets', 'id' => $t['id']]));
            }
        }
        // Phiếu CSKH hạn xử lý hôm nay chưa giải quyết => nhắc người xử lý từ 8h
        if ((int) date('G', $now) >= 8) {
            foreach (Records::query("SELECT id, code, title, kind, assignee FROM ka_cskh_cases WHERE due_date = ? AND assignee IS NOT NULL AND assignee <> '' AND status NOT IN ('Đã giải quyết', 'Đóng')", [date('Y-m-d', $now)]) as $c) {
                $send('cs:' . $c['id'] . ':' . date('Y-m-d', $now), (string) $c['assignee'], 'headset', 'Hạn hôm nay: phiếu CSKH ' . $c['code'] . ' (' . $c['kind'] . ') "' . $c['title'] . '" chưa giải quyết. Liên hệ khách và ghi kết quả.', url('ql', ['e' => 'cskh_cases', 'id' => $c['id']]));
            }
        }
        Settings::set('up_sent', json_encode($sent));
        return $out;
    }

    /**
     * Người tham dự (ô chữ tự do) => tài khoản đang hoạt động: khớp họ tên đầy đủ / tên đăng nhập, hoặc tên phòng ban (cả phòng).
     * @return list<string>
     */
    public static function attendees(string $text): array
    {
        $t = ' ' . preg_replace('/[^a-z0-9]+/', ' ', Search::fold($text)) . ' ';
        if (trim($t) === '') {
            return [];
        }
        $w = static fn (string $s): string => ' ' . trim((string) preg_replace('/[^a-z0-9]+/', ' ', Search::fold($s))) . ' ';
        $users = Users::all(true);
        if (preg_match('/ (ca|toan) cong ty /', $t)) {
            return array_values(array_filter(array_column($users, 'username')));
        }
        // Tên dài khớp trước rồi "ăn" phần chữ đó, để "Kế toán" không khớp nhầm trong "Tài chính, Kế toán và Kho vận"
        $keys = [];
        foreach ($users as $u) {
            if (mb_strlen(trim((string) $u['name'])) >= 3) {
                $keys[] = [$w((string) $u['name']), [(string) $u['username']]];
            }
            if ($u['username'] !== '') {
                $keys[] = [$w((string) $u['username']), [(string) $u['username']]];
            }
        }
        foreach (Records::query('SELECT id, name FROM ka_departments') as $d) {
            $members = array_values(array_map('strval', array_column(array_filter($users, static fn ($u) => (int) $u['department_id'] === (int) $d['id']), 'username')));
            $full = $w((string) $d['name']);
            $keys[] = [$full, $members];
            $dn = trim((string) preg_replace('/^(phong|bo phan|ban|team)\s+/', '', trim($full)));
            if ($dn !== trim($full)) {
                $keys[] = [' ' . $dn . ' ', $members];
            }
        }
        usort($keys, static fn ($x, $y) => strlen($y[0]) <=> strlen($x[0]));
        $out = [];
        foreach ($keys as [$k, $who]) {
            if (strlen(trim($k)) >= 3 && str_contains($t, $k)) {
                array_push($out, ...$who);
                $t = str_replace($k, ' | ', $t);
            }
        }
        return array_values(array_unique(array_filter($out)));
    }
}

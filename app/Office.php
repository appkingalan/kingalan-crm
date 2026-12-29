<?php
/**
 * Trung tâm điều hành (văn phòng 3D): lễ chào cờ + điểm danh thật.
 * Điểm danh lưu vào nhật ký hoạt động (ka_activity, action = 'diem-danh', entity = 'chao-co'),
 * mỗi tài khoản tối đa 1 lần mỗi ngày, nên xem lại được ở trang Nhật ký thao tác.
 */
final class Office
{
    /** Tài khoản đã điểm danh hôm nay: username => 'H:i'. */
    public static function checkins(): array
    {
        if (!Records::ready()) {
            return [];
        }
        try {
            $rows = Records::query("SELECT username, MIN(created_at) t FROM ka_activity WHERE action = 'diem-danh' AND entity = 'chao-co'
                AND created_at >= CURDATE() GROUP BY username");
        } catch (Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['username']] = date('H:i', strtotime((string) $r['t']));
        }
        return $out;
    }

    /** Điểm danh cho tài khoản đang đăng nhập (bỏ qua nếu hôm nay đã điểm danh). */
    public static function checkin(array $user): array
    {
        if (!Records::ready()) {
            return ['ok' => false, 'msg' => 'Chưa kết nối cơ sở dữ liệu, chưa lưu được điểm danh.'];
        }
        $un = (string) ($user['username'] ?? '');
        $have = self::checkins();
        if (isset($have[$un])) {
            return ['ok' => true, 'already' => true, 'time' => $have[$un], 'checkins' => $have];
        }
        if ($msg = OfficeNet::block($un, 'điểm danh')) {
            return ['ok' => false, 'msg' => $msg, 'checkins' => $have];
        }
        $emp = Records::query('SELECT id, code, name FROM ka_employees WHERE username = ? LIMIT 1', [$un])[0] ?? null;
        $who = $emp ? $emp['name'] . ($emp['code'] ? ' (' . $emp['code'] . ')' : '') : (string) ($user['name'] ?? $un);
        Records::log('diem-danh', 'chao-co', $emp ? (int) $emp['id'] : 0, $who . ' điểm danh chào cờ');
        $have = self::checkins();
        return ['ok' => isset($have[$un]), 'already' => false, 'time' => $have[$un] ?? date('H:i'), 'checkins' => $have];
    }

    /** Lịch chào cờ sắp tới (từ Lịch làm việc, tiêu đề có "chào cờ"); null nếu chưa đặt lịch. */
    public static function nextCeremony(): ?array
    {
        if (!Records::ready()) {
            return null;
        }
        try {
            $r = Records::query("SELECT id, title, start_at, location FROM ka_events WHERE title LIKE '%chào cờ%'
                AND start_at >= CURDATE() ORDER BY start_at ASC LIMIT 1")[0] ?? null;
        } catch (Throwable) {
            return null;
        }
        if (!$r) {
            return null;
        }
        $t = strtotime((string) $r['start_at']);
        $days = ['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'];
        $when = date('Y-m-d', $t) === date('Y-m-d') ? 'Hôm nay' : $days[(int) date('w', $t)] . ', ' . date('d/m', $t);
        return ['id' => (int) $r['id'], 'title' => (string) $r['title'], 'time' => date('H:i', $t), 'when' => $when, 'url' => url('ql', ['e' => 'events', 'id' => $r['id']])];
    }

    /**
     * Bảng thông báo chữ vàng trên bầu trời văn phòng: đếm ngược Tết / siêu sale / ngày lễ
     * + công việc, dự án, lịch sắp đến hạn (theo quyền người xem: nhân viên chỉ thấy việc của mình).
     * @return list<array{kind:string,icon:string,text:string,url?:string}>
     */
    public static function ticker(?array $user, ?int $now = null): array
    {
        $now ??= time();
        $today = strtotime(date('Y-m-d', $now));
        $daysTo = static fn (int $t): int => (int) round(($t - $today) / 86400);
        $out = [];
        $imp = [];
        $work = [];
        // --- Tết Nguyên Đán (mùng 1, âm lịch) ---
        foreach (['2027-02-06', '2028-01-26', '2029-02-13', '2030-02-02', '2031-01-23', '2032-02-11', '2033-01-31', '2034-02-19', '2035-02-08', '2036-01-28'] as $d) {
            $n = $daysTo(strtotime($d));
            if ($n >= -3) {
                $y = (int) substr($d, 0, 4);
                $out[] = ['kind' => 'tet', 'icon' => '🧧', 'text' => $n > 0 ? "Còn {$n} ngày nữa là Tết Nguyên Đán {$y}" : ($n === 0 ? "Mùng 1 Tết {$y} · Chúc mừng năm mới!" : 'Mùng ' . (1 - $n) . " Tết {$y} · An khang thịnh vượng")];
                break;
            }
        }
        // --- Siêu sale ngày đôi của sàn ---
        for ($i = 0; $i <= 40; $i++) {
            $t = $today + $i * 86400;
            if ((int) date('n', $t) === (int) date('j', $t)) {
                $tag = date('j.n', $t);
                $out[] = ['kind' => 'sale', 'icon' => '🛍️', 'text' => $i === 0 ? "Hôm nay {$tag} · Siêu sale sàn TikTok Shop, Shopee" : "Còn {$i} ngày nữa đến siêu sale {$tag}"];
                break;
            }
        }
        // --- Ngày lễ (dương lịch + vài ngày âm lịch đã quy đổi) ---
        $holidays = [];
        $y0 = (int) date('Y', $now);
        foreach ([$y0, $y0 + 1] as $y) {
            foreach (['01-01' => 'Tết Dương lịch', '02-14' => 'Lễ Tình nhân', '03-08' => 'Quốc tế Phụ nữ 8/3', '04-30' => 'Giải phóng miền Nam 30/4', '05-01' => 'Quốc tế Lao động 1/5', '09-02' => 'Quốc khánh 2/9', '10-20' => 'Phụ nữ Việt Nam 20/10', '11-20' => 'Nhà giáo Việt Nam 20/11', '12-24' => 'Giáng sinh (Noel)'] as $md => $name) {
                $holidays["$y-$md"] = $name;
            }
        }
        foreach (['2027-04-16', '2028-04-04', '2029-04-23', '2030-04-12'] as $d) { $holidays[$d] = 'Giỗ Tổ Hùng Vương'; }
        foreach (['2027-09-15', '2028-10-03', '2029-09-22', '2030-09-12'] as $d) { $holidays[$d] = 'Tết Trung thu'; }
        ksort($holidays);
        foreach ($holidays as $d => $name) {
            $n = $daysTo(strtotime($d));
            if ($n >= 0) {
                $out[] = ['kind' => 'holiday', 'icon' => '🎉', 'text' => $n === 0 ? "Hôm nay là {$name}" : "Còn {$n} ngày nữa đến {$name}"];
                break;
            }
        }
        // --- Việc sắp đến hạn (dữ liệu thật) ---
        if ($user && class_exists('Records') && Records::ready() && (!class_exists('Perm') || Perm::can('cong-viec'))) {
            $mgr = !class_exists('Perm') || Perm::isManager();
            $un = (string) ($user['username'] ?? '');
            $fmt = static function (int $n): string {
                return $n < 0 ? 'đã quá hạn ' . (-$n) . ' ngày' : ($n === 0 ? 'hạn hôm nay' : ($n === 1 ? 'hạn ngày mai' : "còn {$n} ngày"));
            };
            try {
                $w = "t.status NOT IN ('Hoàn thành','Tạm dừng') AND t.deadline IS NOT NULL AND t.deadline >= CURDATE() - INTERVAL 7 DAY AND t.deadline < CURDATE() + INTERVAL 15 DAY";
                $prm = [];
                if (!$mgr) { $w .= ' AND t.assignee = ?'; $prm[] = $un; }
                // thông báo quan trọng: đề xuất chờ duyệt + thông báo chưa đọc
                $wa = "t.status = 'Chờ duyệt'";
                $pa = [];
                if (!$mgr) { $wa .= ' AND t.approver = ?'; $pa[] = $un; }
                $nApp = count(Records::rows('approvals', ['where' => $wa, 'params' => $pa, 'limit' => 50]));
                if ($nApp > 0) {
                    $imp[] = ['kind' => 'urgent', 'icon' => '🔔', 'text' => "Có {$nApp} đề xuất đang chờ phê duyệt", 'url' => url('ql', ['e' => 'approvals', 'status' => 'Chờ duyệt'])];
                }
                if ($un !== '') {
                    foreach (Records::query('SELECT body, link FROM ka_notifications WHERE username = ? AND read_at IS NULL AND COALESCE(link, \'\') NOT LIKE \'%p=chat&%\' ORDER BY id DESC LIMIT 2', [$un]) as $r) {
                        $imp[] = ['kind' => 'urgent', 'icon' => '📣', 'text' => (string) $r['body']] + (!empty($r['link']) ? ['url' => (string) $r['link']] : []);
                    }
                }
                foreach (Records::rows('tasks', ['where' => $w, 'params' => $prm, 'order' => 'deadline ASC', 'limit' => 6]) as $r) {
                    $n = $daysTo(strtotime(date('Y-m-d', strtotime((string) $r['deadline']))));
                    $work[] = ['kind' => $n < 0 ? 'late' : 'task', 'icon' => $n < 0 ? '⚠️' : '⏰', 'text' => 'Công việc "' . $r['title'] . '" · ' . $fmt($n), 'url' => url('ql', ['e' => 'tasks', 'id' => $r['id']])];
                }
                $w = "t.status NOT IN ('Hoàn thành','Tạm dừng') AND t.deadline IS NOT NULL AND t.deadline >= CURDATE() - INTERVAL 7 DAY AND t.deadline < CURDATE() + INTERVAL 31 DAY";
                $prm = [];
                if (!$mgr) { $w .= ' AND t.owner = ?'; $prm[] = $un; }
                foreach (Records::rows('projects', ['where' => $w, 'params' => $prm, 'order' => 'deadline ASC', 'limit' => 4]) as $r) {
                    $n = $daysTo(strtotime((string) $r['deadline']));
                    $work[] = ['kind' => $n < 0 ? 'late' : 'project', 'icon' => $n < 0 ? '⚠️' : '📌', 'text' => 'Dự án "' . $r['name'] . '" · ' . $fmt($n), 'url' => url('ql', ['e' => 'projects', 'id' => $r['id']])];
                }
                foreach (Records::rows('events', ['where' => 't.start_at >= NOW() AND t.start_at < CURDATE() + INTERVAL 3 DAY', 'order' => 'start_at ASC', 'limit' => 3]) as $r) {
                    $t = strtotime((string) $r['start_at']);
                    $n = $daysTo(strtotime(date('Y-m-d', $t)));
                    $work[] = ['kind' => 'event', 'icon' => '📅', 'text' => ($n === 0 ? 'Hôm nay ' : ($n === 1 ? 'Ngày mai ' : date('d/m ', $t))) . date('H:i', $t) . ' · ' . $r['title'], 'url' => url('ql', ['e' => 'events', 'id' => $r['id']])];
                }
            } catch (Throwable) {
                // CSDL lỗi: chỉ hiện phần đếm ngược
            }
        }
        return array_merge($imp, $work, $out);
    }
}

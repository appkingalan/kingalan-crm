<?php
declare(strict_types=1);

/**
 * Mốc nhân sự: hợp đồng lao động sắp hết hạn (nhắc trước 30 và 7 ngày), hết thử việc (ngày vào làm + ka_settings probation_days, mặc định 60) và kỷ niệm ngày vào làm.
 * Cron sáng 8–12h: báo quản lý trực tiếp (không có thì CEO / quản lý) khi còn ≤ 7 ngày hết thử việc (1 lần mỗi người),
 * báo cả công ty kỷ niệm năm làm việc trong ngày (1 lần mỗi ngày). Cờ ka_settings staff_dates_sent.
 */
final class StaffDates
{
    public static function probationDays(): int
    {
        $d = (int) (Settings::get('probation_days') ?? 60);
        return $d > 0 ? $d : 60;
    }

    /**
     * Nhân sự Thử việc có ngày hết thử việc trong $days ngày tới hoặc đã quá. Quá lâu nhất lên đầu.
     * @return list<array{id:int,name:string,position:string,username:string,manager:string,start:string,end:string,in:int}>
     */
    public static function probation(int $days = 7, ?int $now = null): array
    {
        $now ??= time();
        $t0 = strtotime(date('Y-m-d', $now));
        $pd = self::probationDays();
        $out = [];
        foreach (Records::query("SELECT e.id, e.name, e.position, e.username, e.start_date, m.username mgr FROM ka_employees e LEFT JOIN ka_employees m ON m.id = e.manager_id
                WHERE e.status = 'Thử việc' AND e.start_date IS NOT NULL ORDER BY e.start_date") as $e) {
            $end = date('Y-m-d', strtotime((string) $e['start_date'] . ' +' . $pd . ' day'));
            $in = (int) round((strtotime($end) - $t0) / 86400);
            if ($in <= $days) {
                $out[] = ['id' => (int) $e['id'], 'name' => (string) $e['name'], 'position' => (string) ($e['position'] ?? ''), 'username' => (string) ($e['username'] ?? ''),
                    'manager' => (string) ($e['mgr'] ?? ''), 'start' => (string) $e['start_date'], 'end' => $end, 'in' => $in];
            }
        }
        usort($out, static fn ($a, $b) => $a['in'] <=> $b['in']);
        return $out;
    }

    /**
     * Kỷ niệm ngày vào làm (đủ năm) trong $days ngày tới.
     * @return list<array{id:int,name:string,username:string,years:int,date:string,in:int}>
     */
    public static function anniversaries(int $days = 7, ?int $now = null): array
    {
        $now ??= time();
        $t0 = strtotime(date('Y-m-d', $now));
        $out = [];
        foreach (Records::query("SELECT id, name, username, start_date FROM ka_employees WHERE start_date IS NOT NULL AND COALESCE(status, '') <> 'Nghỉ việc'") as $e) {
            $s = strtotime((string) $e['start_date']);
            [$m, $d] = [(int) date('n', $s), (int) date('j', $s)];
            foreach ([(int) date('Y', $t0), (int) date('Y', $t0) + 1] as $y) {
                $dd = ($m === 2 && $d === 29 && !checkdate(2, 29, $y)) ? 28 : $d;
                $at = mktime(0, 0, 0, $m, $dd, $y);
                $in = (int) round(($at - $t0) / 86400);
                if ($in >= 0) {
                    $years = $y - (int) date('Y', $s);
                    if ($in <= $days && $years >= 1) {
                        $out[] = ['id' => (int) $e['id'], 'name' => (string) $e['name'], 'username' => (string) ($e['username'] ?? ''), 'years' => $years, 'date' => date('Y-m-d', $at), 'in' => $in];
                    }
                    break;
                }
            }
        }
        usort($out, static fn ($a, $b) => [$a['in'], $a['name']] <=> [$b['in'], $b['name']]);
        return $out;
    }

    /**
     * Hợp đồng lao động hết hạn trong $days ngày tới hoặc đã quá (nhân sự chưa nghỉ việc).
     * @return list<array{id:int,name:string,position:string,manager:string,type:string,end:string,in:int}>
     */
    public static function contracts(int $days = 30, ?int $now = null): array
    {
        $t0 = strtotime(date('Y-m-d', $now ?? time()));
        $out = [];
        foreach (Records::query("SELECT e.id, e.name, e.position, e.contract_type, e.contract_end, m.username mgr FROM ka_employees e LEFT JOIN ka_employees m ON m.id = e.manager_id
                WHERE e.contract_end IS NOT NULL AND COALESCE(e.status, '') <> 'Nghỉ việc' AND COALESCE(e.contract_type, '') <> 'Không xác định thời hạn' ORDER BY e.contract_end") as $e) {
            $in = (int) round((strtotime((string) $e['contract_end']) - $t0) / 86400);
            if ($in <= $days) {
                $out[] = ['id' => (int) $e['id'], 'name' => (string) $e['name'], 'position' => (string) ($e['position'] ?? ''), 'manager' => (string) ($e['mgr'] ?? ''),
                    'type' => (string) ($e['contract_type'] ?? ''), 'end' => (string) $e['contract_end'], 'in' => $in];
            }
        }
        return $out;
    }

    /** @return list<string> tin đã gửi */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $h = (int) date('G', $now);
        if ($h < 8 || $h >= 12) {
            return [];
        }
        $today = date('Y-m-d', $now);
        $sent = json_decode((string) Settings::get('staff_dates_sent', ''), true);
        $sent = is_array($sent) ? $sent : [];
        $bosses = array_column(Records::query("SELECT username FROM users WHERE active = 1 AND level IN ('admin', 'manager')"), 'username');
        $out = [];
        foreach (self::probation(7, $now) as $p) {
            $k = 'tv' . $p['id'] . '|' . $p['start'];
            if (!empty($sent[$k])) {
                continue;
            }
            $sent[$k] = $today;
            $msg = 'Thử việc của ' . $p['name'] . ($p['position'] ? ' (' . $p['position'] . ')' : '') . ($p['in'] >= 0 ? ' hết hạn ' . date('d/m', strtotime($p['end'])) . ' (còn ' . $p['in'] . ' ngày)' : ' đã hết từ ' . date('d/m', strtotime($p['end']))) . ': đánh giá và chuyển chính thức hoặc dừng.';
            foreach ($p['manager'] !== '' ? [$p['manager']] : $bosses as $u) {
                Notify::send((string) $u, 'idcard', $msg, url('nhan-su') . '#moc-nhan-su');
                $out[] = $u . ': ' . $msg;
            }
        }
        foreach (self::contracts(30, $now) as $c) { // nhắc 1 lần lúc còn ≤ 30 ngày, 1 lần lúc còn ≤ 7 ngày
            $stage = $c['in'] <= 7 ? '7' : '30';
            $k = 'hd' . $c['id'] . '|' . $c['end'] . '|' . $stage;
            if (!empty($sent[$k])) {
                continue;
            }
            $sent[$k] = $today;
            $msg = 'Hợp đồng ' . ($c['type'] !== '' ? mb_strtolower($c['type']) . ' ' : '') . 'của ' . $c['name'] . ($c['in'] >= 0 ? ' hết hạn ' . date('d/m/Y', strtotime($c['end'])) . ' (còn ' . $c['in'] . ' ngày)' : ' đã hết hạn từ ' . date('d/m/Y', strtotime($c['end']))) . ': gia hạn, ký hợp đồng mới hoặc thông báo chấm dứt.';
            foreach (array_unique(array_merge($c['manager'] !== '' ? [$c['manager']] : [], $bosses)) as $u) {
                Notify::send((string) $u, 'idcard', $msg, url('ql', ['e' => 'employees', 'id' => $c['id']]));
                $out[] = $u . ': ' . $msg;
            }
        }
        if (($sent['kn'] ?? '') !== $today) {
            $sent['kn'] = $today;
            foreach (array_filter(self::anniversaries(0, $now), static fn ($a) => $a['in'] === 0) as $a) {
                $msg = 'Hôm nay ' . $a['name'] . ' tròn ' . $a['years'] . ' năm làm việc tại công ty. Gửi lời cảm ơn nhé!';
                foreach (array_column(Records::query('SELECT username FROM users WHERE active = 1'), 'username') as $u) { // cả công ty cùng chúc trên trang Văn hóa công ty
                    if ($u === $a['username']) {
                        continue;
                    }
                    Notify::send((string) $u, 'gift', $msg, url('van-hoa') . '#dip');
                    $out[] = $u . ': ' . $msg;
                }
                if ($a['username'] !== '') {
                    Notify::send($a['username'], 'gift', 'Chúc mừng ' . $a['years'] . ' năm đồng hành cùng KING ALAN! Cảm ơn bạn rất nhiều.', url('van-hoa') . '#dip');
                }
            }
        }
        // Giữ cờ gọn: bỏ cờ thử việc cũ hơn 1 năm.
        $sent = array_filter($sent, static fn ($v, $k) => $k === 'kn' || (string) $v >= date('Y-m-d', strtotime('-1 year', $now)), ARRAY_FILTER_USE_BOTH);
        Settings::set('staff_dates_sent', json_encode($sent));
        return $out;
    }
}

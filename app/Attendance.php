<?php
declare(strict_types=1);

/**
 * Chấm công: mỗi người bấm "Vào ca" / "Ra ca" trên CRM (Tổng quan hoặc trang Chấm công), CRM ghi giờ thật + IP.
 * Đã lưu wifi công ty thì chỉ bấm được khi đang dùng wifi đó (OfficeNet).
 * Giờ làm cài ở ka_settings att_conf (mặc định 08:00 – 17:30, cho trễ 10 phút, làm thứ 2 – thứ 7).
 * Đi trễ / về sớm tính theo giờ đó; ngày nghỉ phép đã duyệt không tính vắng. Quản lý sửa được giờ (ghi lý do, có nhật ký).
 */
final class Attendance
{
    public const DEFAULT = ['start' => '08:00', 'end' => '17:30', 'grace' => 10, 'sat' => 1];
    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!$pdo) {
            throw new RuntimeException('Chưa kết nối CSDL.');
        }
        if (!self::$ready) {
            self::$ready = true;
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_attendance (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(60) NOT NULL,
                att_date DATE NOT NULL,
                in_at DATETIME NULL,
                out_at DATETIME NULL,
                in_ip VARCHAR(64) NOT NULL DEFAULT '',
                out_ip VARCHAR(64) NOT NULL DEFAULT '',
                note VARCHAR(255) NOT NULL DEFAULT '',
                edited_by VARCHAR(60) NOT NULL DEFAULT '',
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_day (username, att_date),
                KEY idx_date (att_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        return $pdo;
    }

    /** @return array{start:string,end:string,grace:int,sat:int} */
    public static function conf(): array
    {
        $c = json_decode((string) Settings::get('att_conf', ''), true);
        $c = is_array($c) ? $c + self::DEFAULT : self::DEFAULT;
        $hm = static fn ($v, $d) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v) ? (string) $v : $d;
        return ['start' => $hm($c['start'], self::DEFAULT['start']), 'end' => $hm($c['end'], self::DEFAULT['end']),
            'grace' => max(0, min(120, (int) $c['grace'])), 'sat' => (int) !empty($c['sat'])];
    }

    public static function setConf(array $in): array
    {
        $c = ['start' => (string) ($in['start'] ?? ''), 'end' => (string) ($in['end'] ?? ''), 'grace' => (int) ($in['grace'] ?? 10), 'sat' => (int) !empty($in['sat'])];
        Settings::set('att_conf', json_encode($c));
        return self::conf();
    }

    public static function canManage(): bool
    {
        return Perm::isManager();
    }

    /** Ngày cả công ty nghỉ theo thông báo: không nhắc vào ca, không tính vắng, không trừ lương. */
    private const OFF = ['2027-01-01'];

    /** Ngày làm việc (bỏ Chủ nhật; bỏ thứ 7 nếu cài không làm thứ 7; bỏ ngày cả công ty nghỉ). */
    public static function workday(string $day): bool
    {
        if (in_array($day, self::OFF, true)) {
            return false;
        }
        $n = (int) date('N', strtotime($day));
        return $n < 6 || ($n === 6 && self::conf()['sat']);
    }

    public static function row(string $username, string $day): ?array
    {
        $st = self::db()->prepare('SELECT * FROM ka_attendance WHERE username = ? AND att_date = ?');
        $st->execute([$username, $day]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Bấm chấm công: chưa vào => vào ca; đã vào => ra ca (bấm lại thì cập nhật giờ ra). */
    public static function punch(string $username, ?int $now = null): array
    {
        $now ??= time();
        $day = date('Y-m-d', $now);
        $ip = mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
        $r = self::row($username, $day);
        $at = date('Y-m-d H:i:s', $now);
        if ($msg = OfficeNet::block($username, !$r || !$r['in_at'] ? 'vào ca' : 'ra ca')) {
            return ['kind' => 'blocked', 'msg' => $msg];
        }
        if (!$r || !$r['in_at']) {
            self::db()->prepare('INSERT INTO ka_attendance (username, att_date, in_at, in_ip) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE in_at = VALUES(in_at), in_ip = VALUES(in_ip)')
                ->execute([$username, $day, $at, $ip]);
            $late = self::late($day, $at);
            Records::log('vao-ca', 'cham-cong', 0, 'Vào ca ' . date('H:i', $now) . ($late ? ' (trễ ' . $late . ' phút)' : ''));
            return ['kind' => 'in', 'time' => date('H:i', $now), 'late' => $late];
        }
        if (strtotime((string) $r['in_at']) > $now - 60) {
            return ['kind' => 'none', 'time' => date('H:i', strtotime((string) $r['in_at'])), 'late' => 0];
        }
        self::db()->prepare('UPDATE ka_attendance SET out_at = ?, out_ip = ? WHERE id = ?')->execute([$at, $ip, $r['id']]);
        $early = self::early($day, $at);
        Records::log('ra-ca', 'cham-cong', 0, 'Ra ca ' . date('H:i', $now) . ($early ? ' (về sớm ' . $early . ' phút)' : ''));
        return ['kind' => 'out', 'time' => date('H:i', $now), 'early' => $early, 'hours' => self::hours((string) $r['in_at'], $at)];
    }

    /** Phút đi trễ (đã trừ thời gian cho phép; 0 nếu đúng giờ). */
    public static function late(string $day, ?string $in): int
    {
        if (!$in) {
            return 0;
        }
        $c = self::conf();
        $m = (int) floor((strtotime($in) - strtotime($day . ' ' . $c['start'])) / 60);
        return $m > $c['grace'] ? $m : 0;
    }

    public static function early(string $day, ?string $out): int
    {
        if (!$out) {
            return 0;
        }
        $m = (int) floor((strtotime($day . ' ' . self::conf()['end']) - strtotime($out)) / 60);
        return $m > 0 ? $m : 0;
    }

    public static function hours(?string $in, ?string $out): float
    {
        return $in && $out ? max(0, round((strtotime($out) - strtotime($in)) / 3600, 2)) : 0.0;
    }

    /** Danh sách người cần chấm công: nhân sự gắn tài khoản đang làm; chưa gắn ai thì lấy mọi tài khoản đang hoạt động. */
    public static function roster(): array
    {
        $out = [];
        foreach (Records::query("SELECT e.username, e.name, e.department_id FROM ka_employees e JOIN users u ON u.username = e.username AND u.active = 1
                WHERE e.username IS NOT NULL AND e.username <> '' AND COALESCE(e.status, '') <> 'Nghỉ việc' ORDER BY e.name") as $e) {
            $out[(string) $e['username']] = ['user' => (string) $e['username'], 'name' => (string) $e['name'], 'dept' => (int) $e['department_id']];
        }
        if (!$out) {
            foreach (Users::all(true) as $u) {
                $out[(string) $u['username']] = ['user' => (string) $u['username'], 'name' => (string) $u['name'], 'dept' => (int) $u['department_id']];
            }
        }
        return $out;
    }

    /** Bảng hôm nay: mỗi người 1 dòng với trạng thái đúng giờ / trễ / chưa vào / nghỉ phép. */
    public static function today(?int $now = null): array
    {
        $now ??= time();
        $day = date('Y-m-d', $now);
        $rows = [];
        foreach (self::db()->query("SELECT * FROM ka_attendance WHERE att_date = " . self::db()->quote($day))->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rows[(string) $r['username']] = $r;
        }
        $leave = [];
        foreach (Leave::between($day, $day, true) as $l) {
            $leave[$l['user']] = $l;
        }
        $c = self::conf();
        $due = strtotime($day . ' ' . $c['start']) + 60 * $c['grace'];
        $out = [];
        foreach (self::roster() as $u => $p) {
            $r = $rows[$u] ?? null;
            $st = $r && $r['in_at'] ? (self::late($day, $r['in_at']) ? 'late' : 'ok') : (isset($leave[$u]) ? 'leave' : ($now > $due && self::workday($day) ? 'absent' : 'wait'));
            $out[] = $p + ['row' => $r, 'status' => $st, 'late' => $r ? self::late($day, $r['in_at']) : 0, 'early' => $r ? self::early($day, $r['out_at']) : 0];
        }
        $ord = ['absent' => 0, 'late' => 1, 'wait' => 2, 'ok' => 3, 'leave' => 4];
        usort($out, static fn ($a, $b) => [$ord[$a['status']], $a['name']] <=> [$ord[$b['status']], $b['name']]);
        return $out;
    }

    /**
     * Tổng hợp tháng 'Y-m' mỗi người: ngày công, trễ, về sớm, quên ra ca, vắng không phép, nghỉ phép, giờ làm.
     * @return list<array>
     */
    public static function month(string $ym, ?string $only = null, ?int $now = null): array
    {
        $now ??= time();
        $from = $ym . '-01';
        $to = date('Y-m-t', strtotime($from));
        $last = min($to, date('Y-m-d', $now));
        $st = self::db()->prepare('SELECT * FROM ka_attendance WHERE att_date BETWEEN ? AND ?' . ($only !== null ? ' AND username = ?' : '') . ' ORDER BY att_date');
        $st->execute($only !== null ? [$from, $to, $only] : [$from, $to]);
        $by = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $by[(string) $r['username']][(string) $r['att_date']] = $r;
        }
        $leaveDays = [];
        foreach (Leave::between($from, $to, true) as $l) {
            for ($t = strtotime(max($l['from'], $from)); $t <= strtotime(min($l['to'], $to)); $t = strtotime('+1 day', $t)) {
                $leaveDays[$l['user']][date('Y-m-d', $t)] = true;
            }
        }
        $roster = self::roster();
        if ($only !== null) {
            $roster = array_intersect_key($roster, [$only => 1]) ?: [$only => ['user' => $only, 'name' => Users::names()[$only] ?? $only, 'dept' => 0]];
        }
        $since = self::since();
        $work = 0;
        for ($t = strtotime($from); $t <= strtotime($last); $t = strtotime('+1 day', $t)) {
            $work += (int) (self::workday(date('Y-m-d', $t)) && $since !== null && date('Y-m-d', $t) >= $since);
        }
        $today = date('Y-m-d', $now);
        $out = [];
        foreach ($roster as $u => $p) {
            $s = $p + ['work' => $work, 'present' => 0, 'late' => 0, 'late_min' => 0, 'early' => 0, 'no_out' => 0, 'absent' => 0, 'leave' => 0, 'hours' => 0.0, 'days' => []];
            for ($t = strtotime($from); $t <= strtotime($last); $t = strtotime('+1 day', $t)) {
                $d = date('Y-m-d', $t);
                $r = $by[$u][$d] ?? null;
                $lv = isset($leaveDays[$u][$d]);
                $code = '';
                if ($r && $r['in_at']) {
                    $s['present']++;
                    $l = self::late($d, $r['in_at']);
                    $e = self::early($d, $r['out_at']);
                    $s['late'] += $l ? 1 : 0;
                    $s['late_min'] += $l;
                    $s['early'] += $e ? 1 : 0;
                    $s['hours'] += self::hours($r['in_at'], $r['out_at']);
                    if (!$r['out_at'] && $d < $today) {
                        $s['no_out']++;
                    }
                    $code = $l ? 'T' : ($e ? 'S' : 'X');
                } elseif ($lv && self::workday($d)) {
                    $s['leave']++;
                    $code = 'P';
                } elseif ($since !== null && $d >= $since && self::workday($d) && ($d < $today || ($d === $today && $now > strtotime($d . ' ' . self::conf()['end'])))) {
                    $s['absent']++;
                    $code = 'V';
                }
                $s['days'][$d] = $code;
            }
            $s['hours'] = round($s['hours'], 1);
            $out[] = $s;
        }
        return $out;
    }

    /** Ngày công ty bắt đầu dùng chấm công (lần bấm đầu tiên): trước ngày này không tính vắng. */
    public static function since(): ?string
    {
        $d = self::db()->query('SELECT MIN(att_date) FROM ka_attendance')->fetchColumn();
        return $d ? (string) $d : null;
    }

    /** Quản lý sửa / thêm giờ vào – ra của 1 ngày (bắt buộc ghi lý do). */
    public static function fix(string $username, string $day, string $in, string $out, string $why): ?string
    {
        $known = isset(self::roster()[$username]) || isset(Users::names()[$username]) || (bool) Records::query('SELECT 1 FROM ka_attendance WHERE username = ? LIMIT 1', [$username]);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $day > date('Y-m-d') || !$known) {
            return 'Thiếu người hoặc ngày.';
        }
        $why = trim(mb_substr($why, 0, 200));
        if ($why === '') {
            return 'Ghi lý do sửa giờ (VD: quên bấm, đi công tác).';
        }
        $tm = static fn (string $v) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $day . ' ' . $v . ':00' : null;
        $i = $tm($in);
        $o = $tm($out);
        if (!$i && !$o) {
            return 'Nhập giờ vào hoặc giờ ra dạng HH:MM.';
        }
        if ($i && $o && $o <= $i) {
            return 'Giờ ra phải sau giờ vào.';
        }
        $old = self::row($username, $day);
        self::db()->prepare('INSERT INTO ka_attendance (username, att_date, in_at, out_at, note, edited_by) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE in_at = VALUES(in_at), out_at = VALUES(out_at), note = VALUES(note), edited_by = VALUES(edited_by)')
            ->execute([$username, $day, $i, $o, $why, Perm::me()['username'] ?: 'he-thong']);
        $f = static fn ($v) => $v ? date('H:i', strtotime((string) $v)) : '—';
        Records::log('sua', 'cham-cong', 0, 'Sửa chấm công ' . $username . ' ngày ' . date('d/m/Y', strtotime($day)) . ': ' . $f($old['in_at'] ?? null) . '–' . $f($old['out_at'] ?? null)
            . ' → ' . $f($i) . '–' . $f($o) . ' (' . $why . ')');
        return null;
    }

    /** Mục "Việc cần xử lý hôm nay": người chưa vào ca sau giờ bắt đầu (không tính nghỉ phép). */
    public static function absentToday(?int $now = null): array
    {
        return array_values(array_filter(self::today($now), static fn ($r) => $r['status'] === 'absent'));
    }
}

<?php
declare(strict_types=1);

/**
 * Bảng lương tháng: lương cơ bản (hồ sơ nhân sự) theo ngày công từ Chấm công + hoa hồng bán hàng + phụ cấp / thưởng
 * − phạt đi trễ − khấu trừ. Ngày công chuẩn = số ngày làm việc cả tháng (theo giờ làm của Chấm công).
 * Ngày được trả = ngày công chuẩn − ngày vắng không phép (nghỉ phép đã duyệt vẫn được trả; ngày trước khi công ty
 * dùng chấm công không bị trừ). "Chốt lương" lưu bản chụp + tạo phiếu chi "Lương & thưởng" Chờ duyệt cho từng người.
 */
final class Payroll
{
    public const ADVANCE = 'Tạm ứng lương';
    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Attendance::db();
        if (!self::$ready) {
            self::$ready = true;
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_payroll (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                ym CHAR(7) NOT NULL,
                username VARCHAR(60) NOT NULL,
                allowance DECIMAL(15,0) NOT NULL DEFAULT 0,
                bonus DECIMAL(15,0) NOT NULL DEFAULT 0,
                deduction DECIMAL(15,0) NOT NULL DEFAULT 0,
                note VARCHAR(255) NOT NULL DEFAULT '',
                snapshot TEXT NULL,
                tx_id INT UNSIGNED NULL,
                locked_at DATETIME NULL,
                locked_by VARCHAR(60) NOT NULL DEFAULT '',
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_m (ym, username)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        return $pdo;
    }

    /** CEO, CFO, quản lý tài chính (cùng nhóm cài hoa hồng). */
    public static function canSee(): bool
    {
        return Commission::canSet();
    }

    public static function lateFine(): int
    {
        return max(0, (int) (Settings::get('payroll_late_fine') ?? 0));
    }

    public static function stdDays(string $ym): int
    {
        $n = 0;
        for ($t = strtotime($ym . '-01'), $e = strtotime(date('Y-m-t', $t)); $t <= $e; $t = strtotime('+1 day', $t)) {
            $n += (int) Attendance::workday(date('Y-m-d', $t));
        }
        return max(1, $n);
    }

    /** Tạm ứng lương đã duyệt trong tháng (theo ngày gửi đề xuất). @return array<string, float> username => tổng */
    public static function advances(string $ym): array
    {
        $out = [];
        foreach (Records::query("SELECT created_by u, COALESCE(SUM(amount), 0) s FROM ka_approvals WHERE kind = ? AND status = 'Đã duyệt' AND created_at >= ? AND created_at < ? GROUP BY created_by",
            [self::ADVANCE, $ym . '-01', date('Y-m-d', strtotime($ym . '-01 +1 month'))]) as $r) {
            $out[(string) $r['u']] = (float) $r['s'];
        }
        return $out;
    }

    /** Kiểm tra đề xuất tạm ứng: có số tiền, tổng tạm ứng tháng không vượt lương cơ bản. */
    public static function checkAdvance(array &$data, ?array $old): ?string
    {
        if (($data['kind'] ?? '') !== self::ADVANCE) {
            return null;
        }
        if ((float) ($data['amount'] ?? 0) <= 0) {
            return 'Đề xuất tạm ứng lương cần số tiền.';
        }
        $who = (string) ($old['created_by'] ?? Perm::me()['username']);
        $sal = (float) Records::scalar("SELECT COALESCE(MAX(salary), 0) FROM ka_employees WHERE username = ?", [$who]);
        if ($sal > 0) {
            $ym = substr((string) ($old['created_at'] ?? date('Y-m-d')), 0, 7);
            $used = (float) Records::scalar("SELECT COALESCE(SUM(amount), 0) FROM ka_approvals WHERE kind = ? AND created_by = ? AND status IN ('Chờ duyệt', 'Đã duyệt') AND created_at >= ? AND created_at < ? AND id <> ?",
                [self::ADVANCE, $who, $ym . '-01', date('Y-m-d', strtotime($ym . '-01 +1 month')), (int) ($old['id'] ?? 0)]);
            if ($used + (float) $data['amount'] > $sal) {
                return 'Tổng tạm ứng trong tháng (' . vnd($used + (float) $data['amount']) . ') vượt lương cơ bản (' . vnd($sal) . ').';
            }
        }
        if (empty($data['title'])) {
            $data['title'] = 'Tạm ứng lương';
        }
        return null;
    }

    /** Duyệt tạm ứng => ghi phiếu chi "Lương & thưởng" (1 lần cho mỗi đề xuất) + báo người xin. */
    public static function advancePaid(array $a): void
    {
        $mark = 'Tạm ứng lương (đề xuất #' . (int) $a['id'] . ')';
        if ((int) Records::scalar('SELECT COUNT(*) FROM ka_transactions WHERE note LIKE ?', [$mark . '%'])) {
            return;
        }
        $name = Users::names()[(string) $a['created_by']] ?? (string) $a['created_by'];
        Records::save('transactions', ['tx_date' => date('Y-m-d'), 'kind' => 'Chi', 'category' => 'Lương & thưởng', 'amount' => (string) (float) $a['amount'],
            'account' => 'Ngân hàng', 'partner' => $name, 'status' => 'Đã ghi sổ', 'note' => $mark . ', trừ vào lương tháng ' . date('m/Y', strtotime((string) $a['created_at']))]);
    }

    /** @return array<string, array> username => dòng ka_payroll */
    public static function saved(string $ym): array
    {
        $st = self::db()->prepare('SELECT * FROM ka_payroll WHERE ym = ?');
        $st->execute([$ym]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(string) $r['username']] = $r;
        }
        return $out;
    }

    /**
     * Bảng lương tháng (tháng đang chạy là tạm tính). Dòng đã chốt trả về bản chụp lúc chốt.
     * @return list<array>
     */
    public static function month(string $ym, ?int $now = null): array
    {
        $now ??= time();
        $std = self::stdDays($ym);
        $fine = self::lateFine();
        $saved = self::saved($ym);
        $adv = self::advances($ym);
        $att = [];
        foreach (Attendance::month($ym, null, $now) as $a) {
            $att[$a['user']] = $a;
        }
        $end = min($now, strtotime(date('Y-m-t', strtotime($ym . '-01')) . ' 23:59:59'));
        $comm = [];
        if (Commission::active() && $end >= strtotime($ym . '-01')) {
            foreach (SalesBoard::month($end) as $r) {
                $comm[$r['user']] = (float) (Commission::of($r) ?? 0);
            }
        }
        $out = [];
        foreach (Records::query("SELECT e.id, e.name, e.username, e.salary, e.department_id, e.position FROM ka_employees e
                WHERE e.username IS NOT NULL AND e.username <> '' AND (COALESCE(e.status, '') <> 'Nghỉ việc' OR e.username IN (SELECT username FROM ka_payroll WHERE ym = ?)) ORDER BY e.name", [$ym]) as $e) {
            $u = (string) $e['username'];
            $s = $saved[$u] ?? null;
            if ($s && $s['locked_at'] && ($snap = json_decode((string) $s['snapshot'], true))) {
                $out[] = $snap + ['locked' => true, 'tx_id' => (int) $s['tx_id'], 'locked_at' => (string) $s['locked_at']];
                continue;
            }
            $a = $att[$u] ?? (Attendance::month($ym, $u, $now)[0] ?? ['absent' => 0, 'late' => 0, 'present' => 0, 'leave' => 0, 'hours' => 0.0]);
            $salary = (float) $e['salary'];
            $paid = max(0, $std - (int) $a['absent']);
            $base = round($salary * $paid / $std);
            $lateFine = (int) $a['late'] * $fine;
            $allow = (float) ($s['allowance'] ?? 0);
            $bonus = (float) ($s['bonus'] ?? 0);
            $ded = (float) ($s['deduction'] ?? 0);
            $cm = round($comm[$u] ?? 0);
            $ad = $adv[$u] ?? 0.0;
            $out[] = ['user' => $u, 'emp_id' => (int) $e['id'], 'name' => (string) $e['name'], 'position' => (string) $e['position'], 'salary' => $salary,
                'std' => $std, 'present' => (int) $a['present'], 'leave' => (int) $a['leave'], 'absent' => (int) $a['absent'], 'late' => (int) $a['late'],
                'paid_days' => $paid, 'base' => $base, 'commission' => $cm, 'allowance' => $allow, 'bonus' => $bonus, 'late_fine' => $lateFine,
                'deduction' => $ded, 'advance' => $ad, 'note' => (string) ($s['note'] ?? ''), 'net' => max(0, $base + $cm + $allow + $bonus - $lateFine - $ded - $ad),
                'locked' => false, 'tx_id' => 0, 'locked_at' => ''];
        }
        return $out;
    }

    /** Lưu phụ cấp / thưởng / khấu trừ / ghi chú (dòng chưa chốt). @param array<string, array> $in username => [allowance,bonus,deduction,note] */
    public static function save(string $ym, array $in): int
    {
        $num = static fn ($v): float => (float) max(0, (int) Records::parse(['type' => 'money'], is_scalar($v) ? (string) $v : ''));
        $saved = self::saved($ym);
        $known = array_flip(self::db()->query("SELECT username FROM users UNION SELECT username FROM ka_employees WHERE username IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN));
        $n = 0;
        $st = self::db()->prepare('INSERT INTO ka_payroll (ym, username, allowance, bonus, deduction, note) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE allowance = VALUES(allowance), bonus = VALUES(bonus), deduction = VALUES(deduction), note = VALUES(note)');
        foreach ($in as $u => $r) {
            if (!preg_match('/^[\w.@-]{1,60}$/u', (string) $u) || !isset($known[$u]) || !is_array($r) || !empty($saved[$u]['locked_at'])) {
                continue;
            }
            $st->execute([$ym, (string) $u, $num($r['allowance'] ?? 0), $num($r['bonus'] ?? 0), $num($r['deduction'] ?? 0), mb_substr(trim((string) ($r['note'] ?? '')), 0, 255)]);
            $n++;
        }
        return $n;
    }

    /** Chốt lương: chụp số liệu + tạo phiếu chi Chờ duyệt cho từng người chưa chốt có thực nhận > 0. */
    public static function lock(string $ym, ?int $now = null): array
    {
        $done = 0;
        $total = 0.0;
        foreach (self::month($ym, $now) as $r) {
            if ($r['locked'] || $r['net'] <= 0) {
                continue;
            }
            [$tx, $err] = Records::save('transactions', ['tx_date' => date('Y-m-d'), 'kind' => 'Chi', 'category' => 'Lương & thưởng', 'amount' => (string) $r['net'],
                'account' => 'Ngân hàng', 'partner' => $r['name'], 'status' => 'Chờ duyệt',
                'note' => 'Lương tháng ' . date('m/Y', strtotime($ym . '-01')) . ': lương ngày công ' . number_format($r['base'], 0, ',', '.') . ' (' . $r['paid_days'] . '/' . $r['std'] . ' ngày)'
                    . ($r['commission'] ? ' + hoa hồng ' . number_format($r['commission'], 0, ',', '.') : '') . ($r['allowance'] ? ' + phụ cấp ' . number_format($r['allowance'], 0, ',', '.') : '')
                    . ($r['bonus'] ? ' + thưởng ' . number_format($r['bonus'], 0, ',', '.') : '') . ($r['late_fine'] ? ' − phạt trễ ' . number_format($r['late_fine'], 0, ',', '.') : '')
                    . ($r['deduction'] ? ' − khấu trừ ' . number_format($r['deduction'], 0, ',', '.') : '') . ($r['advance'] ? ' − đã tạm ứng ' . number_format($r['advance'], 0, ',', '.') : '')]);
            if ($err || !$tx) {
                continue;
            }
            $snap = $r;
            unset($snap['locked'], $snap['tx_id'], $snap['locked_at']);
            self::db()->prepare('INSERT INTO ka_payroll (ym, username, snapshot, tx_id, locked_at, locked_by, allowance, bonus, deduction, note) VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE snapshot = VALUES(snapshot), tx_id = VALUES(tx_id), locked_at = VALUES(locked_at), locked_by = VALUES(locked_by)')
                ->execute([$ym, $r['user'], json_encode($snap, JSON_UNESCAPED_UNICODE), $tx, Perm::me()['username'] ?: 'he-thong', $r['allowance'], $r['bonus'], $r['deduction'], $r['note']]);
            Notify::send($r['user'], 'wallet', 'Phiếu lương tháng ' . date('m/Y', strtotime($ym . '-01')) . ' đã chốt: thực nhận ' . number_format($r['net'], 0, ',', '.') . 'đ.', url('bang-luong', ['thang' => $ym]));
            $done++;
            $total += $r['net'];
        }
        if ($done) {
            Records::log('chot', 'bang-luong', 0, 'Chốt lương tháng ' . $ym . ': ' . $done . ' người, tổng ' . number_format($total, 0, ',', '.') . 'đ (phiếu chi Chờ duyệt)');
        }
        return ['n' => $done, 'total' => $total];
    }

    /** Mở lại 1 dòng đã chốt: huỷ phiếu chi (nếu chưa ghi sổ) và bỏ bản chụp. */
    public static function unlock(string $ym, string $username): ?string
    {
        $s = self::saved($ym)[$username] ?? null;
        if (!$s || !$s['locked_at']) {
            return 'Dòng này chưa chốt.';
        }
        $tx = $s['tx_id'] ? Records::find('transactions', (int) $s['tx_id']) : null;
        if ($tx && $tx['status'] === 'Đã ghi sổ') {
            return 'Phiếu chi lương đã ghi sổ (đã trả), không mở lại được. Hãy tạo phiếu điều chỉnh ở Thu – Chi.';
        }
        if ($tx && $tx['status'] !== 'Đã huỷ') {
            if ($e = Records::setField('transactions', (int) $tx['id'], 'status', 'Đã huỷ', 'mở lại bảng lương')) {
                return $e;
            }
        }
        self::db()->prepare('UPDATE ka_payroll SET snapshot = NULL, tx_id = NULL, locked_at = NULL, locked_by = \'\' WHERE id = ?')->execute([$s['id']]);
        Records::log('sua', 'bang-luong', 0, 'Mở lại lương tháng ' . $ym . ' của ' . $username);
        return null;
    }

    /** Phiếu lương đã chốt của 1 người trong 1 tháng (để in), hoặc null. */
    public static function slip(string $username, string $ym): ?array
    {
        foreach (self::slips($username, 36) as $s) {
            if ($s['ym'] === $ym) {
                return $s;
            }
        }
        return null;
    }

    /** Phiếu lương đã chốt của 1 người. @return list<array> */
    public static function slips(string $username, int $limit = 12): array
    {
        $st = self::db()->prepare('SELECT ym, snapshot, locked_at, tx_id FROM ka_payroll WHERE username = ? AND locked_at IS NOT NULL ORDER BY ym DESC LIMIT ' . max(1, $limit));
        $st->execute([$username]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ($snap = json_decode((string) $r['snapshot'], true)) {
                $out[] = $snap + ['ym' => (string) $r['ym'], 'locked_at' => (string) $r['locked_at'], 'tx_id' => (int) $r['tx_id']];
            }
        }
        return $out;
    }
}

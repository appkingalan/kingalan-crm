<?php

declare(strict_types=1);

/**
 * Bảng điểm nhân viên theo tuần, tính hoàn toàn từ dữ liệu thật trong CRM:
 * - Công việc: hoàn thành trong tuần (ka_tasks.status = Hoàn thành, updated_at trong tuần), đúng hạn / trễ, việc đang trễ hạn.
 * - Điểm danh chào cờ (ka_activity action = diem-danh).
 * - Giờ live (Phòng Live, người live gắn tài khoản).
 * - Hoạt động trên CRM (số thao tác ghi trong nhật ký).
 * Điểm = 10 × việc xong đúng hạn + 6 × việc xong trễ − 5 × việc đang trễ hạn + 3 × lần điểm danh + 4 × giờ live (tối đa 40)
 *        + 1 × mỗi 10 thao tác (tối đa 10). Công thức hiện ngay trên trang để ai cũng biết cách tính.
 */
final class Scorecard
{
    public const FORMULA = 'Điểm = 10 × việc xong đúng hạn + 6 × việc xong trễ − 5 × việc đang trễ hạn + 3 × lần điểm danh + 4 × giờ live (tối đa 40) + 1 điểm mỗi 10 thao tác trên CRM (tối đa 10).';

    /** Thứ Hai của tuần chứa $day. */
    public static function monday(string $day): string
    {
        $t = strtotime($day);
        return date('Y-m-d', strtotime('-' . ((int) date('N', $t) - 1) . ' day', $t));
    }

    /** @return list<array<string,mixed>> mỗi nhân viên một dòng, xếp theo điểm giảm dần */
    public static function week(string $monday, ?string $only = null): array
    {
        $a = $monday . ' 00:00:00';
        $b = date('Y-m-d', strtotime($monday . ' +7 day')) . ' 00:00:00';
        $end = min(time(), strtotime($b));
        $users = array_filter(Users::all(true), static fn ($u) => $only === null || $u['username'] === $only);
        $rows = [];
        foreach ($users as $u) {
            $rows[$u['username']] = ['username' => $u['username'], 'name' => $u['name'], 'role' => (string) $u['role'], 'department_id' => $u['department_id'],
                'done' => 0, 'on_time' => 0, 'late_done' => 0, 'overdue' => 0, 'open' => 0, 'checkin' => 0, 'live_sec' => 0, 'actions' => 0];
        }
        if (!$rows) {
            return [];
        }
        $in = implode(',', array_fill(0, count($rows), '?'));
        $names = array_keys($rows);
        foreach (Records::query("SELECT assignee u, COUNT(*) n, SUM(deadline IS NULL OR updated_at <= deadline) ok FROM ka_tasks
            WHERE status = 'Hoàn thành' AND updated_at >= ? AND updated_at < ? AND assignee IN ($in) GROUP BY assignee", array_merge([$a, $b], $names)) as $r) {
            $rows[$r['u']]['done'] = (int) $r['n'];
            $rows[$r['u']]['on_time'] = (int) $r['ok'];
            $rows[$r['u']]['late_done'] = (int) $r['n'] - (int) $r['ok'];
        }
        foreach (Records::query("SELECT assignee u, COUNT(*) n, SUM(deadline IS NOT NULL AND deadline < ?) late FROM ka_tasks
            WHERE status NOT IN ('Hoàn thành', 'Tạm dừng') AND assignee IN ($in) GROUP BY assignee", array_merge([date('Y-m-d H:i:s', $end)], $names)) as $r) {
            $rows[$r['u']]['open'] = (int) $r['n'];
            $rows[$r['u']]['overdue'] = (int) $r['late'];
        }
        foreach (Records::query("SELECT username u, SUM(action = 'diem-danh') c, COUNT(*) n FROM ka_activity WHERE created_at >= ? AND created_at < ? AND username IN ($in) GROUP BY username",
            array_merge([$a, $b], $names)) as $r) {
            $rows[$r['u']]['checkin'] = (int) $r['c'];
            $rows[$r['u']]['actions'] = (int) $r['n'];
        }
        try {
            $hosts = LiveRoom::hosts();
            foreach (LiveRoom::byHost(LiveRoom::runs($monday, date('Y-m-d', strtotime($monday . ' +6 day')))) as $g) {
                $un = (string) ($hosts[$g['host_id']]['username'] ?? '');
                if ($un !== '' && isset($rows[$un])) {
                    $rows[$un]['live_sec'] += (int) $g['sec'];
                }
            }
        } catch (Throwable) {
        }
        foreach ($rows as &$r) {
            $r['score'] = self::score($r);
        }
        unset($r);
        $rows = array_values($rows);
        usort($rows, static fn ($x, $y) => [$y['score'], $y['done']] <=> [$x['score'], $x['done']]);
        return $rows;
    }

    public static function score(array $r): int
    {
        return (int) round(10 * $r['on_time'] + 6 * $r['late_done'] - 5 * $r['overdue'] + 3 * $r['checkin']
            + min(40, 4 * $r['live_sec'] / 3600) + min(10, intdiv((int) $r['actions'], 10)));
    }

    /** Sáng thứ Hai 8h–12h: gửi quản trị bảng điểm tuần trước (top 3 + người có việc trễ hạn). Một lần / tuần. */
    public static function cron(?int $now = null): ?string
    {
        $now ??= time();
        if ((int) date('N', $now) !== 1 || (int) date('G', $now) < 8 || (int) date('G', $now) >= 12) {
            return null;
        }
        $mon = date('Y-m-d', strtotime('-7 day', strtotime(self::monday(date('Y-m-d', $now)))));
        if (Settings::get('scorecard_sent') === $mon) {
            return null;
        }
        Settings::set('scorecard_sent', $mon);
        $rows = array_values(array_filter(self::week($mon), static fn ($r) => $r['done'] + $r['overdue'] + $r['checkin'] + $r['live_sec'] + $r['actions'] > 0));
        if (!$rows) {
            return null;
        }
        $top = array_map(static fn ($r) => $r['name'] . ' ' . $r['score'] . 'đ', array_slice($rows, 0, 3));
        $late = array_map(static fn ($r) => $r['name'] . ' (' . $r['overdue'] . ')', array_filter($rows, static fn ($r) => $r['overdue'] > 0));
        $msg = 'Bảng điểm tuần ' . date('d/m', strtotime($mon)) . '–' . date('d/m', strtotime($mon . ' +6 day')) . ': dẫn đầu ' . implode(', ', $top) . '.'
            . ($late ? ' Đang có việc trễ hạn: ' . implode(', ', array_slice($late, 0, 5)) . '.' : ' Không ai có việc trễ hạn.');
        foreach (Records::query("SELECT username FROM users WHERE level = 'admin' AND active = 1") as $u) {
            try {
                Notify::send((string) $u['username'], 'trophy', $msg, url('bang-diem', ['tuan' => $mon]));
            } catch (Throwable) {
            }
        }
        return $msg;
    }
}

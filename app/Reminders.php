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
            $out[$u] ??= ['today' => 0, 'late' => 0, 'cs' => 0, 'buy' => 0, 'appr' => 0, 'bday' => 0, 'debt' => 0, 'treo' => 0, 'first' => null];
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
            $msg = 'Chào buổi sáng! Bạn có ' . implode(', ', $parts) . ($x['first'] ? ' (VD: ' . mb_substr($x['first'], 0, 60) . ')' : '') . '.';
            Notify::send($u, 'clock', $msg, $x['today'] + $x['late'] > 0 ? url('ql', ['e' => 'tasks', 'mine' => 1]) : ($x['appr'] ? url('phe-duyet') : ($x['cs'] ? url('ql', ['e' => 'cskh_cases', 'mine' => 1]) : url('kinh-doanh') . ($x['debt'] ? '#no-qua-han' : ($x['buy'] ? '#khach-mua-lai' : '#sinh-nhat-khach')))));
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

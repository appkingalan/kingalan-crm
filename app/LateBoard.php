<?php
declare(strict_types=1);

/** Trễ hạn theo người: gom mọi loại có hạn (entities 'overdue') => mỗi người đang trễ bao nhiêu mục, loại nào (cho quản lý). */
final class LateBoard
{
    /** @return array<string, array<string, int>> username => [entity => số mục trễ], người trễ nhiều nhất trước */
    public static function byPerson(?string $only = null): array
    {
        $out = [];
        foreach (array_keys(Records::defs()) as $k) {
            $d = Records::def($k);
            if (empty($d['overdue']) || empty($d['fields'][$d['overdue']['who']])) {
                continue;
            }
            $w = Records::overdueWhere($d, ['qua_han' => '1'])['where'] ?? '';
            $who = $d['overdue']['who'];
            try {
                $rows = $only !== null
                    ? Records::query("SELECT t.`$who` u, COUNT(*) n FROM `{$d['table']}` t WHERE $w AND t.`$who` = ? GROUP BY t.`$who`", [$only])
                    : Records::query("SELECT t.`$who` u, COUNT(*) n FROM `{$d['table']}` t WHERE $w AND t.`$who` IS NOT NULL AND t.`$who` <> '' GROUP BY t.`$who`");
            } catch (Throwable) {
                continue;
            }
            foreach ($rows as $r) {
                $out[(string) $r['u']][$k] = (int) $r['n'];
            }
        }
        uasort($out, static fn ($a, $b) => array_sum($b) <=> array_sum($a));
        return $out;
    }

    /** Link danh sách mục trễ của 1 người trong 1 loại (lọc theo người nếu danh sách có bộ lọc đó). */
    public static function link(string $k, string $u): string
    {
        $d = Records::def($k);
        $who = $d['overdue']['who'];
        return url('ql', ['e' => $k, 'qua_han' => 1] + (in_array($who, $d['filters'] ?? [], true) ? [$who => $u] : []));
    }

    /** Tin tóm tắt trễ hạn cho quản lý: tổng + 3 người trễ nhiều nhất. */
    public static function text(array $rows): string
    {
        $nm = Users::names();
        $top = [];
        foreach (array_slice($rows, 0, 3, true) as $u => $ks) {
            arsort($ks);
            $top[] = ($nm[$u] ?? $u) . ' ' . array_sum($ks) . ' (' . implode(', ', array_map(static fn ($k, $n) => mb_strtolower(Records::def($k)['title']) . ' ' . $n, array_slice(array_keys($ks), 0, 2), array_slice($ks, 0, 2))) . ')';
        }
        return 'Đầu tuần: đội đang có ' . array_sum(array_map('array_sum', $rows)) . ' mục trễ hạn của ' . count($rows) . ' người. Trễ nhiều nhất: ' . implode('; ', $top) . '.';
    }

    /** Sáng thứ Hai 8–12h: báo quản lý / quản trị 1 lần (ka_settings late_week_sent). @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $mon = date('Y-m-d', $now);
        if ((int) date('N', $now) !== 1 || (int) date('G', $now) < 8 || (int) date('G', $now) >= 12 || Settings::get('late_week_sent') === $mon) {
            return [];
        }
        Settings::set('late_week_sent', $mon);
        $rows = self::byPerson();
        if (!$rows) {
            return [];
        }
        $msg = self::text($rows);
        $out = [];
        foreach (Records::query("SELECT username FROM users WHERE active = 1 AND level IN ('admin', 'manager')") as $u) {
            Notify::send((string) $u['username'], 'clock', $msg, url('giao-viec') . '#tre-han-theo-nguoi');
            $out[] = $u['username'] . ': ' . $msg;
        }
        return $out;
    }

    /** Quản lý nhắc 1 lần mọi người đang trễ: mỗi người 1 tin gom mọi loại. Tối đa 1 lần / 2 giờ. @return int|string số người được nhắc hoặc lỗi */
    public static function nudgeAll(string $byName, string $me, ?int $now = null): int|string
    {
        $now ??= time();
        $last = (int) Settings::get('late_nudge_at');
        if ($last && $now - $last < 7200) {
            return 'Vừa nhắc lúc ' . date('H:i', $last) . ', chờ 2 giờ rồi nhắc lại.';
        }
        $n = 0;
        foreach (self::byPerson() as $u => $ks) {
            if ((string) $u === $me) {
                continue;
            }
            arsort($ks);
            Notify::send((string) $u, 'bell', $byName . ' nhắc: bạn đang trễ hạn ' . array_sum($ks) . ' mục (' . implode(', ', array_map(static fn ($k, $c) => mb_strtolower(Records::def($k)['title']) . ' ' . $c, array_keys($ks), $ks)) . '). Làm xong hoặc dời hạn hôm nay nhé.', url('tong-quan') . '#viec-cua-toi');
            $n++;
        }
        Settings::set('late_nudge_at', (string) $now);
        return $n;
    }
}

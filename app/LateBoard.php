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
}

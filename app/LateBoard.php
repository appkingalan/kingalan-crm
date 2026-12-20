<?php
declare(strict_types=1);

/** Trễ hạn theo người: gom mọi loại có hạn (entities 'overdue') => mỗi người đang trễ bao nhiêu mục, loại nào (cho quản lý). */
final class LateBoard
{
    /** @return array<string, array<string, int>> username => [entity => số mục trễ], người trễ nhiều nhất trước */
    public static function byPerson(): array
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
                $rows = Records::query("SELECT t.`$who` u, COUNT(*) n FROM `{$d['table']}` t WHERE $w AND t.`$who` IS NOT NULL AND t.`$who` <> '' GROUP BY t.`$who`");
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
}

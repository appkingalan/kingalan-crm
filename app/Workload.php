<?php
declare(strict_types=1);

/**
 * Khối lượng việc từng người: việc đang mở, trễ hạn, hạn trong 7 ngày, đang nghỉ phép.
 * Dùng khi giao việc để chọn người còn sức và tránh giao cho người đang nghỉ.
 */
final class Workload
{
    /** @return array<string, array{open:int,late:int,week:int,high:int,leave:?array}> username => số liệu */
    public static function all(?int $now = null): array
    {
        $now ??= time();
        $nowS = date('Y-m-d H:i:s', $now);
        $week = date('Y-m-d 23:59:59', strtotime('+7 day', $now));
        $out = [];
        foreach (Records::query("SELECT assignee u, COUNT(*) open_n, SUM(deadline IS NOT NULL AND deadline < ?) late_n, SUM(deadline >= ? AND deadline <= ?) week_n,
                SUM(priority IN ('Cao', 'Khẩn cấp')) high_n FROM ka_tasks WHERE assignee IS NOT NULL AND assignee <> '' AND status NOT IN ('Hoàn thành', 'Tạm dừng') GROUP BY assignee", [$nowS, $nowS, $week]) as $r) {
            $out[(string) $r['u']] = ['open' => (int) $r['open_n'], 'late' => (int) $r['late_n'], 'week' => (int) $r['week_n'], 'high' => (int) $r['high_n'], 'leave' => null];
        }
        $today = date('Y-m-d', $now);
        foreach (Leave::between($today, date('Y-m-d', strtotime('+7 day', $now)), true) as $l) {
            $out[$l['user']] ??= ['open' => 0, 'late' => 0, 'week' => 0, 'high' => 0, 'leave' => null];
            $out[$l['user']]['leave'] ??= $l;
        }
        return $out;
    }

    /** Nhãn ngắn cho ô chọn người: "3 việc mở · 1 trễ · nghỉ 20/12–23/12". */
    public static function label(?array $w, ?int $now = null): string
    {
        if (!$w) {
            return 'chưa có việc';
        }
        $p = [$w['open'] ? $w['open'] . ' việc mở' : 'chưa có việc'];
        if ($w['late']) {
            $p[] = $w['late'] . ' trễ';
        }
        if ($w['leave']) {
            $p[] = self::leaveText($w['leave'], $now);
        }
        return implode(' · ', $p);
    }

    /** "đang nghỉ đến 23/12" hoặc "nghỉ 20/12–23/12". */
    public static function leaveText(array $l, ?int $now = null): string
    {
        $to = date('d/m', strtotime($l['to']));
        return $l['from'] <= date('Y-m-d', $now ?? time()) ? 'đang nghỉ đến ' . $to : 'nghỉ ' . date('d/m', strtotime($l['from'])) . '–' . $to;
    }
}

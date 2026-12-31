<?php
declare(strict_types=1);

/**
 * Kết quả live từng bạn: từng phiên + tổng hợp. Ba nguồn phiên, không cộng trùng:
 *  - Phòng Live (bấm Bắt đầu / Kết thúc, hoặc báo cáo thủ công) ;
 *  - phiên LIVE TikTok của kênh công ty mà quản lý gán cho người live (bảng ka_live_assign, không tạo lương) ;
 *  - nhật ký phiên live (entity live_sessions), chỉ lấy ngày người đó chưa có phiên ở hai nguồn trên.
 * Đơn / doanh thu của phiên tự động = số TikTok trả riêng cho phiên LIVE, KHÔNG phải mọi đơn của shop trong giờ đó
 * (số cả shop vẫn đi kèm để tham khảo). Nhiều bạn chung một phiên TikTok => chia theo số giờ, đánh dấu "chia".
 */
final class LiveResults
{
    private const NUMS = ['orders', 'rev', 'viewers', 'clicks'];

    private static function db(): PDO
    {
        $pdo = LiveRoom::db();
        static $made = false;
        if (!$made) {
            TikTokLive::ready();
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_live_assign (
                shop_id VARCHAR(40) NOT NULL, live_id VARCHAR(40) NOT NULL, host_id INT UNSIGNED NOT NULL,
                created_by VARCHAR(60) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, live_id), KEY idx_host (host_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            // Target riêng từng bạn từng tháng; không có dòng = target chung (goal())
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_live_targets (
                who VARCHAR(80) NOT NULL, ym CHAR(7) NOT NULL, target BIGINT UNSIGNED NOT NULL,
                updated_by VARCHAR(60) NOT NULL DEFAULT '', updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (who, ym)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $made = true;
        }
        return $pdo;
    }

    private static function q(string $sql, array $p = []): array
    {
        $st = self::db()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Phiên LIVE TikTok của kênh công ty có chạm khoảng [$a, $b), kèm người được gán. */
    private static function lives(int $a, int $b): array
    {
        $own = LiveRoom::ownAccounts();
        if (!$own) {
            return [];
        }
        $in = implode(',', array_fill(0, count($own), '?'));
        return self::q("SELECT l.shop_id, l.id, l.title, l.username, l.start_time, l.end_time, l.gmv, l.sku_orders, l.viewers, l.pcu, l.avg_view_sec, l.product_clicks, s.host_id
            FROM tiktok_lives l LEFT JOIN ka_live_assign s ON s.shop_id = l.shop_id AND s.live_id = l.id
            WHERE l.start_time < ? AND l.end_time > ? AND LOWER(l.username) IN ($in) ORDER BY l.start_time DESC", [$b, $a, ...$own]);
    }

    private static function overlap(array $l, int $a, int $b): int
    {
        return max(0, min($b, (int) $l['end_time']) - max($a, (int) $l['start_time']));
    }

    /**
     * @param string|null $who 'h<id người live>' hoặc 'u<tài khoản>' ; null = tất cả
     * @return array{people: list<array>, total: array, open: list<array>, latest: string}
     */
    public static function report(string $from, string $to, ?string $who = null): array
    {
        [$t0, $t1] = [strtotime($from . ' 00:00:00'), strtotime($to . ' 00:00:00 +1 day')];
        $latest = (string) Settings::get('tt_live_latest', '');
        $hosts = LiveRoom::hosts();
        $lives = self::lives($t0 - 86400, $t1 + 86400);
        // Lấy dư 1 ngày hai đầu để chia đúng phiên TikTok vắt qua mép khoảng ngày
        $runs = LiveRoom::runs(date('Y-m-d', $t0 - 86400), date('Y-m-d', $t1), null, true);
        $used = array_fill(0, count($lives), 0);   // tổng giây các phiên Phòng Live phủ lên phiên TikTok
        $match = [];
        foreach ($runs as $i => $r) {
            foreach ($lives as $k => $l) {
                $ov = self::overlap($l, $r['m']['from'], $r['m']['to']);
                if ($ov <= 0 || ($r['kind'] === 'auto' && $r['channel'] !== 'tiktok:' . $l['shop_id']) || ($l['host_id'] !== null && (int) $l['host_id'] !== (int) $r['host_id'])) {
                    continue;
                }
                $match[$i][$k] = $ov;
            }
            // Vài kênh công ty live cùng lúc: phiên chỉ thuộc kênh trùng giờ nhiều nhất (trừ phiên quản lý đã gán cho bạn này)
            $byAcc = [];
            foreach ($match[$i] ?? [] as $k => $ov) {
                $acc = strtolower((string) $lives[$k]['username']);
                $byAcc[$acc] = ($byAcc[$acc] ?? 0) + $ov;
            }
            arsort($byAcc);
            $best = array_key_first($byAcc);
            foreach ($match[$i] ?? [] as $k => $ov) {
                if ($lives[$k]['host_id'] === null && strtolower((string) $lives[$k]['username']) !== $best) {
                    unset($match[$i][$k]);
                    continue;
                }
                $used[$k] += $ov;
            }
        }
        $rows = [];
        $folded = [];
        foreach ($runs as $i => $r) {
            $row = ['who' => 'h' . $r['host_id'], 'src' => $r['kind'] === 'manual' ? 'tay' : 'phong', 'id' => (int) $r['id'], 'start' => (int) $r['started_at'], 'end' => $r['ended_at'] === null ? null : (int) $r['ended_at'],
                'sec' => $r['m']['sec'], 'title' => (string) $r['note'], 'acc' => [], 'split' => false, 'state' => 'ok', 'orders' => 0, 'rev' => 0.0, 'viewers' => 0, 'clicks' => 0, 'pcu' => 0, 'avg' => 0,
                'shop_orders' => null, 'shop_rev' => null, 'live_id' => '', 'pct' => (float) $r['commission_pct'], 'sp_rev' => $r['m']['sp_rev']];
            if ($r['kind'] === 'manual') {
                $row['orders'] = $r['m']['orders'];
                $row['rev'] = $r['m']['rev'];
                foreach ($match[$i] ?? [] as $k => $_) {
                    $folded[$k] = true;
                }
            } else {
                $row['shop_orders'] = $r['m']['orders'];
                $row['shop_rev'] = $r['m']['rev'];
                $avgW = 0;
                foreach ($match[$i] ?? [] as $k => $ov) {
                    $l = $lives[$k];
                    $folded[$k] = true;
                    $dur = max(1, (int) $l['end_time'] - (int) $l['start_time']);
                    $mine = $l['host_id'] !== null;
                    // Gần như cả phiên TikTok đã có người live nhận => chia hết; còn phần chưa ai nhận thì để ngoài
                    $share = $mine ? $ov / max(1, $used[$k]) : $ov / ($used[$k] >= 0.8 * $dur ? $used[$k] : $dur);
                    $row['split'] = $row['split'] || $share < 0.999;
                    $row['orders'] += (int) $l['sku_orders'] * $share;
                    $row['rev'] += (float) $l['gmv'] * $share;
                    $row['viewers'] += (int) $l['viewers'] * $share;
                    $row['clicks'] += (int) $l['product_clicks'] * $share;
                    $row['pcu'] = max($row['pcu'], (int) $l['pcu']);
                    $avgW += (int) $l['avg_view_sec'] * $ov;
                    $row['acc'][strtolower((string) $l['username'])] = true;
                }
                $row['avg'] = !empty($match[$i]) ? (int) round($avgW / array_sum($match[$i])) : 0;
                $row['state'] = $row['end'] === null ? 'dang' : (!str_starts_with((string) $r['channel'], 'tiktok:') ? 'san'
                    : (self::pending($row['start'], $latest) ? 'cho' : (empty($match[$i]) ? 'khong' : 'ok')));
            }
            $rows[] = $row;
        }
        $open = [];
        foreach ($lives as $k => $l) {
            $start = (int) $l['start_time'];
            $dur = max(0, (int) $l['end_time'] - $start);
            if ($start < $t0 || $start >= $t1 || isset($folded[$k])) {
                continue;
            }
            if ($l['host_id'] === null) {
                $l['cho'] = self::pending($start, $latest);
                $open[] = $l;
                continue;
            }
            $rows[] = ['who' => 'h' . $l['host_id'], 'src' => 'tiktok', 'id' => 0, 'start' => $start, 'end' => (int) $l['end_time'], 'sec' => $dur, 'title' => (string) $l['title'],
                'acc' => [strtolower((string) $l['username']) => true], 'split' => false, 'state' => self::pending($start, $latest) ? 'cho' : 'ok', 'orders' => (int) $l['sku_orders'], 'rev' => (float) $l['gmv'],
                'viewers' => (int) $l['viewers'], 'clicks' => (int) $l['product_clicks'], 'pcu' => (int) $l['pcu'], 'avg' => (int) $l['avg_view_sec'], 'shop_orders' => null, 'shop_rev' => null,
                'live_id' => $l['shop_id'] . ':' . $l['id']];
        }
        $rows = array_values(array_filter($rows, static fn ($r) => $r['start'] >= $t0 && $r['start'] < $t1));
        // Nhật ký: chỉ khi ngày đó bạn ấy chưa có phiên nào ở trên
        $has = [];
        foreach ($rows as $r) {
            $has[$r['who'] . date('Y-m-d', $r['start'])] = true;
        }
        $hostOf = [];
        foreach ($hosts as $h) {
            if ((string) $h['username'] !== '') {
                $hostOf[(string) $h['username']] ??= 'h' . $h['id'];
            }
        }
        foreach (self::diary($from, $to) as $d) {
            $u = (string) $d['host'];
            $w = $hostOf[$u] ?? 'u' . $u;
            if ($u === '' || isset($has[$w . $d['live_date']])) {
                continue;
            }
            $rows[] = ['who' => $w, 'src' => 'nhat-ky', 'id' => (int) $d['id'], 'start' => strtotime($d['live_date'] . ' 00:00:00'), 'end' => null, 'sec' => (int) $d['duration_min'] * 60, 'title' => $d['shift'] . ' · ' . $d['title'],
                'acc' => [], 'split' => false, 'state' => 'ok', 'orders' => (int) $d['orders'], 'rev' => (float) $d['revenue'], 'viewers' => (int) $d['viewers'], 'clicks' => 0, 'pcu' => (int) $d['peak_viewers'],
                'avg' => (int) $d['avg_watch_sec'], 'shop_orders' => null, 'shop_rev' => null, 'live_id' => '', 'sp_rev' => (string) $d['platform'] === 'TikTok Shop' ? 0.0 : (float) $d['revenue']];
        }
        if ($who !== null) {
            $rows = array_values(array_filter($rows, static fn ($r) => $r['who'] === $who));
        }
        usort($rows, static fn ($a, $b) => $b['start'] <=> $a['start']);
        $names = Users::names();
        $people = [];
        foreach ($rows as $r) {
            $w = $r['who'];
            $h = $w[0] === 'h' ? ($hosts[(int) substr($w, 1)] ?? null) : ['id' => 0, 'name' => $names[substr($w, 1)] ?? substr($w, 1), 'username' => substr($w, 1), 'photo' => ''];
            $people[$w] ??= ['who' => $w, 'host' => $h, 'name' => (string) ($h['name'] ?? '(đã xoá)'), 'rows' => []];
            $people[$w]['rows'][] = $r;
        }
        foreach ($people as &$p) {
            $p['sum'] = self::sum($p['rows']);
        }
        unset($p);
        usort($people, static fn ($a, $b) => [$b['sum']['rev'], $b['sum']['sec']] <=> [$a['sum']['rev'], $a['sum']['sec']]);
        return ['people' => $people, 'total' => self::sum($rows), 'open' => $open, 'latest' => $latest];
    }

    /** Doanh thu LIVE của từng phiên Phòng Live: id phiên => ['rev', 'state'] (để tính hoa hồng). */
    public static function byRun(string $from, string $to): array
    {
        $out = [];
        foreach (self::report($from, $to)['people'] as $p) {
            foreach ($p['rows'] as $r) {
                if ($r['src'] === 'phong') {
                    $out[$r['id']] = ['rev' => (float) $r['rev'], 'state' => $r['state']];
                }
            }
        }
        return $out;
    }

    /** TikTok chốt số theo ngày: phiên sau ngày mới nhất TikTok đã có số thì chưa đọc là 0 được. */
    private static function pending(int $start, string $latest): bool
    {
        return $latest === '' || date('Y-m-d', $start) > substr($latest, 0, 10);
    }

    /** Tổng: đơn, doanh thu, người xem chỉ cộng phiên đã có số; doanh thu / giờ chỉ chia cho giờ của các phiên đó. */
    public static function sum(array $rows): array
    {
        $s = ['n' => count($rows), 'sec' => 0, 'sec_ok' => 0, 'n_ok' => 0, 'orders' => 0, 'rev' => 0.0, 'viewers' => 0, 'clicks' => 0, 'o_view' => 0, 'split' => false, 'best' => null];
        foreach ($rows as $r) {
            $s['sec'] += $r['sec'];
            if ($r['state'] !== 'ok') {
                continue;
            }
            $s['n_ok']++;
            $s['sec_ok'] += $r['sec'];
            foreach (self::NUMS as $f) {
                $s[$f] += $r[$f];
            }
            $s['o_view'] += $r['viewers'] > 0 ? $r['orders'] : 0;
            $s['split'] = $s['split'] || $r['split'];
            if ($r['rev'] > 0 && ($s['best'] === null || $r['rev'] > $s['best']['rev'])) {
                $s['best'] = $r;
            }
        }
        $s['per_hour'] = $s['sec_ok'] > 0 ? $s['rev'] / ($s['sec_ok'] / 3600) : 0.0;
        $s['cvr'] = $s['viewers'] > 0 ? $s['o_view'] / $s['viewers'] * 100 : null;
        return $s;
    }

    /** Target doanh thu live mỗi bạn / tháng và % thưởng trên phần vượt (anh Hoàng chốt 29/12/2026: 200 triệu, 6%). */
    public static function goal(): array
    {
        return ['target' => (int) Settings::get('live_target_month', '200000000'), 'pct' => (float) Settings::get('live_bonus_pct', '6')];
    }

    public static function saveGoal(string $target, string $pct): void
    {
        if (!Perm::managesLive()) {
            throw new InvalidArgumentException('Chỉ quản lý đổi được target.');
        }
        $t = (int) preg_replace('/\D/', '', $target);
        $p = (float) str_replace(',', '.', $pct);
        if ($t <= 0 || $p < 0 || $p > 100) {
            throw new InvalidArgumentException('Nhập target lớn hơn 0 và % thưởng từ 0 đến 100.');
        }
        Settings::set('live_target_month', (string) $t);
        Settings::set('live_bonus_pct', (string) $p);
        Records::log('update', 'live_runs', 0, 'Target live: ' . $t . 'đ / bạn / tháng, thưởng ' . $p . '% phần vượt');
    }

    /** Target riêng đã điền của tháng $ym: người => ['target', 'by', 'at']. */
    public static function targets(string $ym): array
    {
        $out = [];
        foreach (self::q('SELECT who, target, updated_by, updated_at FROM ka_live_targets WHERE ym = ?', [$ym]) as $r) {
            $out[$r['who']] = ['target' => (int) $r['target'], 'by' => (string) $r['updated_by'], 'at' => (string) $r['updated_at']];
        }
        return $out;
    }

    /** Trưởng phòng Livestream / quản lý điền target tháng cho từng bạn (người => số tiền). Để trống = target chung. Trả về số bạn đổi. */
    public static function saveTargets(string $ym, array $in): int
    {
        if (!Perm::setsLiveTarget()) {
            throw new InvalidArgumentException('Chỉ trưởng phòng Livestream và quản lý điền được target.');
        }
        if (!preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $ym)) {
            throw new InvalidArgumentException('Chọn tháng cần đặt target.');
        }
        $common = self::goal()['target'];
        $old = self::targets($ym);
        $set = [];
        foreach (self::month($ym) as $m) {
            $v = $in[$m['who']] ?? null;
            if (!is_string($v)) {
                continue;
            }
            $v = preg_replace('/[\s.,đ₫]/u', '', $v);
            if ($v !== '' && (!preg_match('/^\d{1,12}$/', $v) || (int) $v <= 0)) {
                throw new InvalidArgumentException('Target của ' . $m['name'] . ' phải là số tiền lớn hơn 0 (để trống = target chung).');
            }
            $new = $v === '' ? $common : (int) $v;
            if ($new !== $m['target']) {
                $set[$m['who']] = [$v === '' ? null : $new, $m['name'] . ' ' . num($m['target']) . ' → ' . num($new)];
            } elseif ($v === '' && isset($old[$m['who']])) {
                $set[$m['who']] = [null, $m['name'] . ' về target chung'];
            }
        }
        foreach ($set as $who => [$t, $_]) {
            if ($t === null) {
                self::db()->prepare('DELETE FROM ka_live_targets WHERE who = ? AND ym = ?')->execute([$who, $ym]);
            } else {
                self::db()->prepare('REPLACE INTO ka_live_targets (who, ym, target, updated_by, updated_at) VALUES (?, ?, ?, ?, ?)')->execute([$who, $ym, $t, Perm::me()['username'], date('Y-m-d H:i:s')]);
            }
        }
        if ($set) {
            Records::log('update', 'live_runs', 0, mb_substr('Target live tháng ' . date('m/Y', strtotime($ym . '-01')) . ': ' . implode('; ', array_column($set, 1)), 0, 240));
        }
        return count($set);
    }

    /** Thưởng = % của phần doanh thu live vượt target (210 triệu, target 200 triệu => 6% của 10 triệu). */
    public static function bonus(float $rev, ?int $target = null): float
    {
        $g = self::goal();
        return round(max(0, $rev - ($target ?? $g['target'])) * $g['pct'] / 100);
    }

    /** Doanh thu TikTok của một phiên: căn cứ của target, thưởng và hoa hồng (không tính Shopee / kênh khác). */
    private static function tiktokRev(array $r): float
    {
        return $r['state'] === 'ok' ? max(0.0, $r['rev'] - ($r['sp_rev'] ?? 0)) : 0.0;
    }

    /** Hoa hồng của một phiên: doanh thu TikTok × %. Phiên không bấm Bắt đầu (được gán, nhật ký) lấy % hiện tại của người live. */
    private static function commission(array $r, ?array $host): float
    {
        $rev = $r['shop_rev'] !== null && $r['state'] !== 'san' && LiveRoom::commBase() === 'shop' ? $r['shop_rev'] : self::tiktokRev($r);
        return $rev * (float) ($r['pct'] ?? $host['commission_pct'] ?? 0) / 100;
    }

    /** Doanh thu, hoa hồng, target và thưởng cả tháng $ym (YYYY-MM) của từng người live, kể cả bạn chưa có doanh thu. @return list<array> */
    public static function month(string $ym, ?string $who = null): array
    {
        $a = $ym . '-01';
        $out = [];
        foreach (LiveRoom::hosts(true) as $h) {
            $out['h' . $h['id']] = ['who' => 'h' . $h['id'], 'host' => $h, 'name' => (string) $h['name'], 'rev' => 0.0, 'commission' => 0.0, 'wait' => 0];
        }
        foreach (self::report($a, date('Y-m-t', strtotime($a)), $who)['people'] as $p) {
            $out[$p['who']] = ['who' => $p['who'], 'host' => $p['host'], 'name' => $p['name'], 'rev' => array_sum(array_map(self::tiktokRev(...), $p['rows'])),
                'commission' => round(array_sum(array_map(static fn ($r) => self::commission($r, $p['host']), $p['rows']))),
                'wait' => count(array_filter($p['rows'], static fn ($r) => in_array($r['state'], ['cho', 'dang'], true)))];
        }
        if ($who !== null) {
            $out = array_intersect_key($out, [$who => 1]);
        }
        $common = self::goal()['target'];
        $own = self::targets($ym);
        foreach ($out as &$m) {
            $m['target'] = $own[$m['who']]['target'] ?? $common;
            $m['set_by'] = $own[$m['who']]['by'] ?? null;
            $m['bonus'] = self::bonus($m['rev'], $m['target']);
        }
        unset($m);
        usort($out, static fn ($x, $y) => $y['rev'] <=> $x['rev']);
        return $out;
    }

    private static function diary(string $from, string $to): array
    {
        try {
            return Records::query('SELECT id, live_date, shift, title, host, platform, duration_min, viewers, peak_viewers, avg_watch_sec, orders, revenue FROM ka_live_sessions WHERE live_date BETWEEN ? AND ? AND host IS NOT NULL', [$from, $to]);
        } catch (Throwable) {
            return [];
        }
    }

    /** Quản lý gán các phiên TikTok ("shop:id") cho một người live; $hostId = 0 là bỏ gán. */
    public static function assign(array $keys, int $hostId): int
    {
        if (!Perm::managesLive()) {
            throw new InvalidArgumentException('Chỉ quản lý gán được phiên live.');
        }
        $h = $hostId ? LiveRoom::host($hostId) : null;
        if ($hostId && !$h) {
            throw new InvalidArgumentException('Chọn người live.');
        }
        $own = LiveRoom::ownAccounts();
        $n = 0;
        foreach (array_slice($keys, 0, 200) as $key) {
            if (!is_string($key) || !preg_match('/^([\w-]{1,40}):([\w-]{1,40})$/', $key, $m)) {
                continue;
            }
            $l = self::q('SELECT username FROM tiktok_lives WHERE shop_id = ? AND id = ?', [$m[1], $m[2]])[0] ?? null;
            if (!$l || !in_array(strtolower((string) $l['username']), $own, true)) {
                continue;
            }
            if ($h) {
                self::db()->prepare('REPLACE INTO ka_live_assign (shop_id, live_id, host_id, created_by) VALUES (?, ?, ?, ?)')->execute([$m[1], $m[2], $hostId, Perm::me()['username'] ?? '']);
            } else {
                self::db()->prepare('DELETE FROM ka_live_assign WHERE shop_id = ? AND live_id = ?')->execute([$m[1], $m[2]]);
            }
            $n++;
        }
        if (!$n) {
            throw new InvalidArgumentException('Chọn ít nhất một phiên live.');
        }
        Records::log('update', 'live_runs', 0, $h ? 'Gán ' . $n . ' phiên LIVE TikTok cho ' . $h['name'] : 'Bỏ gán ' . $n . ' phiên LIVE TikTok');
        return $n;
    }
}

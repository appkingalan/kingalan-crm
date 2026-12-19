<?php
declare(strict_types=1);

/**
 * Hồ sơ khách 360° (khung bên phải khi mở 1 khách hàng / đại lý): nhịp mua hàng + ngày dự kiến mua lại,
 * cơ hội đang mở, phiếu CSKH và hội thoại có số điện thoại của khách. Chỉ đọc số liệu thật.
 */
final class CustomerView
{
    /** Chuẩn hoá SĐT về 0xxxxxxxxx (bỏ dấu cách, chấm, +84). */
    public static function phone(?string $p): string
    {
        $d = (string) preg_replace('/\D/', '', (string) $p);
        if (str_starts_with($d, '84') && strlen($d) >= 11) {
            $d = '0' . substr($d, 2);
        }
        return strlen($d) >= 9 ? $d : '';
    }

    /**
     * Nhịp mua: số đơn, tổng, đơn gần nhất, chu kỳ trung bình, ngày dự kiến mua lại và nhận định.
     * @param list<string> $dates ngày đặt (Y-m-d) của các đơn không huỷ
     */
    public static function rhythm(array $dates, float $total, int $now): array
    {
        sort($dates);
        $n = count($dates);
        $out = ['orders' => $n, 'total' => $total, 'avg' => $n ? $total / $n : 0.0, 'last' => $n ? $dates[$n - 1] : null,
            'since' => null, 'cycle' => null, 'next' => null, 'state' => 'none', 'note' => 'Khách chưa có đơn nào.'];
        if (!$n) {
            return $out;
        }
        $today = strtotime(date('Y-m-d', $now));
        $last = strtotime((string) $out['last']);
        $out['since'] = (int) round(($today - $last) / 86400);
        if ($n < 2) {
            $out['state'] = 'one';
            $out['note'] = 'Mới mua 1 lần, ' . self::ago($out['since']) . '. Nên hỏi thăm trải nghiệm để có đơn thứ 2.';
            return $out;
        }
        $first = strtotime($dates[0]);
        $cycle = max(1, (int) round(($last - $first) / 86400 / ($n - 1)));
        $out['cycle'] = $cycle;
        $out['next'] = date('Y-m-d', $last + $cycle * 86400);
        $late = $out['since'] - $cycle;
        if ($late > max(7, (int) round($cycle * 0.5))) {
            $out['state'] = 'late';
            $out['note'] = 'Thường mua ' . $cycle . ' ngày/lần nhưng đã ' . $out['since'] . ' ngày chưa mua (trễ ' . $late . ' ngày). Nên gọi chăm sóc ngay.';
        } elseif ($late >= -3) {
            $out['state'] = 'due';
            $out['note'] = 'Đến hạn mua lại (thường ' . $cycle . ' ngày/lần). Nên chủ động nhắn khách tuần này.';
        } else {
            $out['state'] = 'ok';
            $out['note'] = 'Nhịp mua đều, dự kiến mua lại khoảng ' . date('d/m', strtotime($out['next'])) . '.';
        }
        return $out;
    }

    private static function ago(int $days): string
    {
        return $days <= 0 ? 'hôm nay' : $days . ' ngày trước';
    }

    /** Toàn bộ dữ liệu cho khung 360° của 1 khách. */
    public static function data(array $c, ?int $now = null): array
    {
        $now ??= time();
        $id = (int) $c['id'];
        $o = Records::query("SELECT order_date, total FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ'", [$id]);
        $rhythm = self::rhythm(array_map(static fn ($r) => (string) $r['order_date'], $o), array_sum(array_map(static fn ($r) => (float) $r['total'], $o)), $now);
        $ph = self::phone($c['phone'] ?? '');
        $deals = Records::query("SELECT id, name, value, stage FROM ka_deals WHERE customer_id = ? AND stage NOT IN ('Chốt hợp đồng', 'Thất bại') ORDER BY value DESC LIMIT 5", [$id]);
        $where = 'customer_id = ?';
        $args = [$id];
        if ($ph !== '') {
            $where .= " OR REPLACE(REPLACE(REPLACE(phone, ' ', ''), '.', ''), '-', '') IN (?, ?)";
            array_push($args, $ph, '84' . substr($ph, 1));
        }
        $cases = Records::query("SELECT id, code, title, status, created_at FROM ka_cskh_cases WHERE ($where) ORDER BY created_at DESC LIMIT 6", $args);
        $openCases = count(array_filter($cases, static fn ($r) => !in_array($r['status'], ['Đã giải quyết', 'Đóng'], true)));
        $convs = [];
        if ($ph !== '' && Perm::canPage('tin-nhan-kh')) {
            try {
                $convs = Records::query("SELECT DISTINCT c.platform, c.account, c.id, c.buyer_name, c.last_time FROM cs_msgs m JOIN cs_convs c ON c.platform = m.platform AND c.account = m.account AND c.id = m.conv_id
                    WHERE m.from_buyer = 1 AND (m.content LIKE ? OR m.content LIKE ?) ORDER BY c.last_time DESC LIMIT 5", ['%' . $ph . '%', '%' . substr($ph, 1) . '%']);
            } catch (Throwable) {
                $convs = []; // chưa bật Tin nhắn khách hàng
            }
        }
        return ['rhythm' => $rhythm, 'phone' => $ph, 'deals' => $deals, 'cases' => $cases, 'openCases' => $openCases, 'convs' => $convs];
    }

    /**
     * Khách sỉ / đại lý đến hạn hoặc trễ hạn mua lại (từ 2 đơn trở lên, tính theo chu kỳ mua của chính khách).
     * $owner = null: cả công ty. Trễ nhiều nhất lên đầu.
     * @return list<array{id:int,name:string,phone:string,owner:string,rhythm:array}>
     */
    public static function dueList(?string $owner = null, int $limit = 20, ?int $now = null): array
    {
        $now ??= time();
        $args = [];
        $w = '';
        if ($owner !== null) {
            $w = ' AND c.owner = ?';
            $args[] = $owner;
        }
        $rows = Records::query("SELECT c.id, c.name, c.phone, c.owner, GROUP_CONCAT(o.order_date) d, SUM(o.total) s FROM ka_customers c
            JOIN ka_orders o ON o.customer_id = c.id AND o.status <> 'Đã huỷ'
            WHERE (c.status IS NULL OR c.status NOT IN ('Ngừng', 'Tạm dừng'))$w GROUP BY c.id, c.name, c.phone, c.owner HAVING COUNT(o.id) >= 2", $args);
        $out = [];
        foreach ($rows as $r) {
            $rh = self::rhythm(explode(',', (string) $r['d']), (float) $r['s'], $now);
            if (in_array($rh['state'], ['late', 'due'], true)) {
                $out[] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'phone' => (string) ($r['phone'] ?? ''), 'owner' => (string) ($r['owner'] ?? ''), 'rhythm' => $rh];
            }
        }
        usort($out, static fn ($a, $b) => ($b['rhythm']['since'] - $b['rhythm']['cycle']) <=> ($a['rhythm']['since'] - $a['rhythm']['cycle']));
        return array_slice($out, 0, $limit);
    }

    public const TIERS = [
        'vip' => ['VIP', 'gold', 'Nhóm khách ít người nhưng mang về ~50% doanh số 12 tháng. Ưu tiên chăm riêng, ưu đãi riêng.'],
        'than-thiet' => ['Thân thiết', 'green', 'Mua từ 2 đơn trong 12 tháng. Giữ nhịp, mời lên VIP.'],
        'moi' => ['Mua 1 lần', '', 'Mới mua 1 đơn trong 12 tháng. Gọi hỏi trải nghiệm để có đơn thứ 2.'],
        'ngu-dong' => ['Ngủ đông', 'red', 'Từng mua nhưng hơn 180 ngày chưa quay lại. Gọi kích hoạt lại.'],
    ];

    /**
     * Phân hạng khách theo đơn thật (trừ đơn huỷ). VIP = nhóm doanh số 12 tháng cao nhất cộng dồn tới 50% tổng
     * (tối đa 20% số khách có mua); Thân thiết = ≥ 2 đơn / 12 tháng; Mua 1 lần; Ngủ đông = đơn cuối > 180 ngày.
     * $owner = null: cả công ty.
     * @return array{tiers:array<string,array{n:int,rev:float}>,map:array<int,string>,vip:list<array>,sleep:list<array>,total:float}
     */
    public static function tiers(?string $owner = null, ?int $now = null): array
    {
        $now ??= time();
        $from = date('Y-m-d', strtotime('-365 day', $now));
        $sleep = date('Y-m-d', strtotime('-180 day', $now));
        $args = [$from, $from];
        $w = '';
        if ($owner !== null) {
            $w = ' AND c.owner = ?';
            $args[] = $owner;
        }
        $rows = Records::query("SELECT c.id, c.name, c.phone, c.owner, MAX(o.order_date) last,
                SUM(CASE WHEN o.order_date >= ? THEN o.total ELSE 0 END) rev, SUM(o.order_date >= ?) n12, SUM(o.total) tot, COUNT(o.id) n
            FROM ka_customers c JOIN ka_orders o ON o.customer_id = c.id AND o.status <> 'Đã huỷ'
            WHERE (c.status IS NULL OR c.status <> 'Ngừng')$w GROUP BY c.id, c.name, c.phone, c.owner", $args);
        $tiers = array_fill_keys(array_keys(self::TIERS), ['n' => 0, 'rev' => 0.0]);
        $map = [];
        $active = [];
        $sleepers = [];
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            if ((string) $r['last'] < $sleep || (int) $r['n12'] === 0) {
                $map[$id] = 'ngu-dong';
                $sleepers[] = ['id' => $id, 'name' => (string) $r['name'], 'phone' => (string) ($r['phone'] ?? ''), 'owner' => (string) ($r['owner'] ?? ''),
                    'tot' => (float) $r['tot'], 'n' => (int) $r['n'], 'last' => (string) $r['last'], 'days' => (int) floor(($now - strtotime((string) $r['last'])) / 86400)];
            } else {
                $active[] = $r;
            }
        }
        usort($active, static fn ($a, $b) => (float) $b['rev'] <=> (float) $a['rev']);
        $total = array_sum(array_map(static fn ($r) => (float) $r['rev'], $active));
        $cap = max(1, (int) floor(count($active) * 0.2));
        $cum = 0.0;
        $vip = [];
        foreach ($active as $k => $r) {
            $id = (int) $r['id'];
            if ($total > 0 && $k < $cap && $cum < $total * 0.5 && (float) $r['rev'] > 0) {
                $map[$id] = 'vip';
                $vip[] = ['id' => $id, 'name' => (string) $r['name'], 'phone' => (string) ($r['phone'] ?? ''), 'owner' => (string) ($r['owner'] ?? ''),
                    'rev' => (float) $r['rev'], 'n12' => (int) $r['n12'], 'last' => (string) $r['last']];
                $cum += (float) $r['rev'];
            } else {
                $map[$id] = (int) $r['n12'] >= 2 ? 'than-thiet' : 'moi';
            }
        }
        foreach ($rows as $r) {
            $t = $map[(int) $r['id']];
            $tiers[$t]['n']++;
            $tiers[$t]['rev'] += $t === 'ngu-dong' ? 0.0 : (float) $r['rev'];
        }
        usort($sleepers, static fn ($a, $b) => $b['tot'] <=> $a['tot']); // từng mua nhiều nhất lên đầu: đáng gọi lại nhất
        return ['tiers' => $tiers, 'map' => $map, 'vip' => $vip, 'sleep' => $sleepers, 'total' => $total];
    }

    /** Tin hỏi khách đã cần nhập thêm chưa (theo đơn gần nhất + khuyến mãi đang chạy). */
    public static function rebuyText(int $cid): string
    {
        $c = Records::query('SELECT name FROM ka_customers WHERE id = ?', [$cid])[0] ?? null;
        if (!$c) {
            return '';
        }
        $last = Records::query("SELECT order_date, items FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ' ORDER BY order_date DESC, id DESC LIMIT 1", [$cid])[0] ?? null;
        $co = OrderPrint::company();
        $L = ['Chào anh/chị ' . $c['name'] . ', em bên ' . $co['name'] . ' ạ.'];
        if ($last) {
            $its = [];
            foreach (json_decode((string) $last['items'], true) ?: [] as $it) {
                if ((float) ($it['price'] ?? 0) > 0 && count($its) < 3) {
                    $q = (float) ($it['qty'] ?? 0);
                    $its[] = preg_replace('/^[A-Z0-9-]+ · /', '', trim((string) ($it['name'] ?? ''))) . ' × ' . num($q, fmod($q, 1) ? 2 : 0);
                }
            }
            $L[] = 'Lần trước (' . date('d/m', strtotime((string) $last['order_date'])) . ') anh/chị lấy ' . ($its ? implode(', ', $its) : 'hàng bên em') . '.';
        }
        $L[] = 'Em xin phép hỏi anh/chị đã cần lấy thêm hàng chưa ạ? Anh/chị nhắn số lượng, em lên đơn và giao ngay.';
        try {
            $pr = Promotions::running();
        } catch (Throwable) {
            $pr = [];
        }
        if ($pr) {
            $L[] = 'Hiện bên em đang có: ' . implode('; ', array_map(static fn ($p) => $p['name'] . ($p['end_date'] ? ' (đến ' . date('d/m', strtotime((string) $p['end_date'])) . ')' : ''), array_slice($pr, 0, 3))) . '.';
        }
        $L[] = 'Cảm ơn anh/chị!';
        return implode("\n", $L);
    }

    /** Tin chúc mừng sinh nhật khách. */
    public static function birthdayText(string $name): string
    {
        $co = OrderPrint::company();
        return 'Chúc mừng sinh nhật anh/chị ' . $name . '! ' . $co['name'] . " chúc anh/chị tuổi mới thật nhiều sức khoẻ, niềm vui và kinh doanh thuận lợi.\nCảm ơn anh/chị đã luôn tin tưởng và đồng hành cùng bên em!";
    }
}

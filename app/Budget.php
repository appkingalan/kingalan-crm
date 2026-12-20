<?php
declare(strict_types=1);

/**
 * Ngân sách chi theo khoản mục mỗi tháng (ka_settings chi_budget: {khoản mục: số tiền/tháng}).
 * Đã chi = phiếu Chi "Đã ghi sổ" trong tháng; Chờ duyệt = phiếu Chi "Chờ duyệt".
 * Khi một khoản mục chạm 80% / 100% trong tháng: báo CEO, quản lý, CFO một lần mỗi mức (ka_settings budget_alert).
 */
final class Budget
{
    /** Khoản mục chi (bỏ các khoản thường là thu). */
    public static function categories(): array
    {
        $opts = Records::def('transactions')['fields']['category']['options'] ?? [];
        return array_values(array_diff($opts, ['Bán hàng', 'Công nợ đại lý']));
    }

    /** @return array<string, float> */
    public static function plan(): array
    {
        $raw = json_decode((string) Settings::get('chi_budget', ''), true);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $c => $v) {
            if (in_array($c, self::categories(), true) && (float) $v > 0) {
                $out[$c] = (float) $v;
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $in khoản mục => số tiền (chuỗi kiểu 20tr / 20.000.000 hoặc số) */
    public static function setPlan(array $in): array
    {
        $out = [];
        foreach (self::categories() as $c) {
            $v = $in[$c] ?? '';
            $n = is_numeric($v) ? (float) $v : (float) Records::parse(['type' => 'money'], (string) $v);
            if ($n > 0) {
                $out[$c] = $n;
            }
        }
        Settings::set('chi_budget', $out ? json_encode($out, JSON_UNESCAPED_UNICODE) : '');
        return $out;
    }

    /**
     * Tình hình tháng chứa $now: mọi khoản mục có ngân sách hoặc đã phát sinh chi.
     * @return array{rows: list<array{cat:string,budget:float,spent:float,pending:float,pct:?float,state:string}>, day_pct: float, budget: float, spent: float}
     */
    public static function status(?int $now = null): array
    {
        $now ??= time();
        $m1 = date('Y-m-01', $now);
        $end = date('Y-m-t', $now);
        $plan = self::plan();
        $spent = $pend = [];
        foreach (Records::query("SELECT COALESCE(category, 'Khác') c, status, SUM(amount) v FROM ka_transactions WHERE kind = 'Chi' AND status IN ('Đã ghi sổ', 'Chờ duyệt') AND tx_date BETWEEN ? AND ? GROUP BY c, status", [$m1, $end]) as $r) {
            if ($r['status'] === 'Đã ghi sổ') {
                $spent[$r['c']] = (float) $r['v'];
            } else {
                $pend[$r['c']] = (float) $r['v'];
            }
        }
        // Trung bình chi 3 tháng trước (đủ tháng) để thấy khoản tăng bất thường kể cả khi chưa đặt ngân sách
        $avg = [];
        foreach (Records::query("SELECT COALESCE(category, 'Khác') c, SUM(amount) v FROM ka_transactions WHERE kind = 'Chi' AND status = 'Đã ghi sổ' AND tx_date >= ? AND tx_date < ? GROUP BY c", [date('Y-m-01', strtotime('-3 months', strtotime($m1))), $m1]) as $r) {
            $avg[$r['c']] = round((float) $r['v'] / 3);
        }
        $dayPct = round((int) date('j', $now) / (int) date('t', $now) * 100, 1);
        $rows = [];
        foreach (array_unique([...array_keys($plan), ...array_keys($spent)]) as $c) {
            $b = $plan[$c] ?? 0.0;
            $s = $spent[$c] ?? 0.0;
            $pct = $b > 0 ? round($s / $b * 100, 1) : null;
            $state = $b <= 0 ? 'none' : ($pct >= 100 ? 'over' : ($pct >= 80 || $pct > $dayPct + 15 ? 'warn' : 'ok'));
            $a3 = (float) ($avg[$c] ?? 0);
            $spike = $a3 > 0 && $s > $a3 * 1.3 && $s - $a3 >= 1000000 ? (int) round(($s / $a3 - 1) * 100) : null;
            $rows[] = ['cat' => (string) $c, 'budget' => $b, 'spent' => $s, 'pending' => $pend[$c] ?? 0.0, 'pct' => $pct, 'state' => $state, 'avg3' => $a3, 'spike' => $spike];
        }
        $rank = ['over' => 0, 'warn' => 1, 'ok' => 2, 'none' => 3];
        usort($rows, static fn ($a, $b) => [$rank[$a['state']], -($a['pct'] ?? 0), -$a['spent']] <=> [$rank[$b['state']], -($b['pct'] ?? 0), -$b['spent']]);
        return ['rows' => $rows, 'day_pct' => $dayPct, 'budget' => array_sum($plan), 'spent' => array_sum(array_map(static fn ($r) => $r['budget'] > 0 ? $r['spent'] : 0.0, $rows))];
    }

    /** Gọi sau khi lưu phiếu Chi: báo khi khoản mục vừa chạm 80% hoặc 100%. Trả về các mức vừa báo. */
    public static function alert(string $cat, ?int $now = null): array
    {
        $now ??= time();
        $b = self::plan()[$cat] ?? 0.0;
        $row = array_values(array_filter(self::status($now)['rows'], static fn ($r) => $r['cat'] === $cat))[0] ?? null;
        if (!$row) {
            return [];
        }
        $month = date('Y-m', $now);
        $sent = json_decode((string) Settings::get('budget_alert', ''), true);
        $sent = is_array($sent) && ($sent['m'] ?? '') === $month ? $sent : ['m' => $month];
        $out = [];
        if ($b <= 0) {
            // Chưa đặt ngân sách: báo 1 lần / tháng khi khoản chi vượt trung bình 3 tháng trước > 30%
            if ($row['spike'] === null || !empty($sent[$cat . '|tb'])) {
                return [];
            }
            $sent[$cat . '|tb'] = 1;
            Settings::set('budget_alert', json_encode($sent, JSON_UNESCAPED_UNICODE));
            $msg = 'Chi "' . $cat . '" tháng ' . date('m/Y', $now) . ' đã ' . vnd($row['spent']) . ', hơn trung bình 3 tháng trước (' . vnd($row['avg3']) . ') ' . num($row['spike']) . '%.';
            foreach (self::alertTo() as $u) {
                Notify::send((string) $u, 'wallet', $msg, url('tai-chinh') . '#ngan-sach');
            }
            return ['tb'];
        }
        foreach ([100, 80] as $lv) {
            if ($row['pct'] >= $lv && empty($sent[$cat . '|' . $lv])) {
                $sent[$cat . '|' . $lv] = 1;
                $sent[$cat . '|80'] = 1;
                $msg = ($lv >= 100 ? 'Vượt ngân sách chi ' : 'Đã dùng ' . num($row['pct'], 0) . '% ngân sách chi ') . '"' . $cat . '" tháng ' . date('m/Y', $now) . ': ' . vnd($row['spent']) . ' / ' . vnd($b) . '.';
                foreach (self::alertTo() as $u) {
                    Notify::send((string) $u, 'wallet', $msg, url('tai-chinh') . '#ngan-sach');
                }
                $out[] = $lv;
                break;
            }
        }
        if ($out) {
            Settings::set('budget_alert', json_encode($sent, JSON_UNESCAPED_UNICODE));
        }
        return $out;
    }

    /** Quản lý / quản trị + CFO. @return list<string> */
    private static function alertTo(): array
    {
        $to = array_column(Records::query("SELECT username FROM users WHERE active = 1 AND level IN ('admin', 'manager')"), 'username');
        if ($cfo = Finance::cfo()) {
            $to[] = $cfo;
        }
        return array_values(array_unique($to));
    }
}

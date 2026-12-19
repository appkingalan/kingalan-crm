<?php
declare(strict_types=1);

/**
 * Hạn mức công nợ khách hàng / đại lý: nợ hiện tại (đơn chưa huỷ, tổng - đã trả), nợ quá hạn theo
 * "Hạn thanh toán (ngày)" tính từ ngày đặt. Đơn làm nợ vượt hạn mức hoặc khách đang có nợ quá hạn
 * => báo trước khi lưu (bấm Lưu lần nữa để vẫn tạo), quản lý được báo khi nhân viên vẫn lưu.
 */
final class Credit
{
    /** @return array{limit:float,days:int,debt:float,overdue:float,late_days:int,late_orders:int} */
    public static function status(int $cid, int $exceptOrder = 0, ?int $now = null): array
    {
        $now ??= time();
        $c = Records::query('SELECT credit_limit, pay_days FROM ka_customers WHERE id = ?', [$cid])[0] ?? [];
        $days = max(0, (int) ($c['pay_days'] ?? 0));
        $out = ['limit' => (float) ($c['credit_limit'] ?? 0), 'days' => $days, 'debt' => 0.0, 'overdue' => 0.0, 'late_days' => 0, 'late_orders' => 0];
        $today = strtotime(date('Y-m-d', $now));
        foreach (Records::query("SELECT order_date, total - COALESCE(paid, 0) owe FROM ka_orders WHERE customer_id = ? AND id <> ? AND status <> 'Đã huỷ' AND total - COALESCE(paid, 0) > 0", [$cid, $exceptOrder]) as $o) {
            $out['debt'] += (float) $o['owe'];
            $due = strtotime((string) $o['order_date'] . ' +' . $days . ' day');
            if ($days > 0 && $due < $today) {
                $out['overdue'] += (float) $o['owe'];
                $out['late_orders']++;
                $out['late_days'] = max($out['late_days'], (int) round(($today - $due) / 86400));
            }
        }
        return $out;
    }

    /** Tin nhắc nợ lịch sự gửi khách: các đơn còn nợ (quá hạn đánh dấu), tổng, tài khoản. '' nếu hết nợ. */
    public static function reminderText(int $cid, ?int $now = null): string
    {
        $now ??= time();
        $c = Records::query('SELECT name, pay_days FROM ka_customers WHERE id = ?', [$cid])[0] ?? null;
        if (!$c) {
            return '';
        }
        $days = max(0, (int) $c['pay_days']);
        $today = strtotime(date('Y-m-d', $now));
        $rows = Records::query("SELECT code, order_date, total - COALESCE(paid, 0) owe FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ' AND total - COALESCE(paid, 0) > 0 ORDER BY order_date, id", [$cid]);
        if (!$rows) {
            return '';
        }
        $co = OrderPrint::company();
        $L = ['Chào anh/chị ' . $c['name'] . ',', $co['name'] . ' xin gửi thông tin công nợ đến ngày ' . date('d/m/Y', $now) . ':'];
        $sum = 0.0;
        foreach ($rows as $o) {
            $sum += (float) $o['owe'];
            $late = $days > 0 ? (int) round(($today - strtotime($o['order_date'] . ' +' . $days . ' day')) / 86400) : 0;
            $L[] = '- Đơn' . ($o['code'] ? ' ' . $o['code'] : '') . ' ngày ' . date('d/m/Y', strtotime((string) $o['order_date'])) . ': còn ' . vnd((float) $o['owe']) . ($late > 0 ? ' (quá hạn ' . $late . ' ngày)' : '');
        }
        $L[] = 'Tổng còn nợ: ' . vnd($sum);
        if ($co['bank'] !== '') {
            $L[] = 'Chuyển khoản: ' . $co['bank'] . ' (nội dung: tên + mã đơn)';
        }
        $L[] = 'Anh/chị kiểm tra giúp và sắp xếp thanh toán. Nếu đã chuyển rồi, anh/chị gửi giúp ảnh chuyển khoản để bên em đối chiếu. Cảm ơn anh/chị!';
        return implode("\n", $L);
    }

    /**
     * Khách có nợ quá hạn thanh toán hoặc đang vượt hạn mức (chỉ khách đã đặt hạn mức / hạn thanh toán).
     * Quá hạn nhiều nhất lên đầu.
     * @return list<array{id:int,name:string,phone:string,owner:string,limit:float,days:int,debt:float,overdue:float,late_days:int,late_orders:int,over:float}>
     */
    public static function risky(?string $owner = null, ?int $now = null): array
    {
        $now ??= time();
        $sql = "SELECT id, name, phone, owner FROM ka_customers WHERE (COALESCE(credit_limit, 0) > 0 OR COALESCE(pay_days, 0) > 0)
            AND EXISTS (SELECT 1 FROM ka_orders o WHERE o.customer_id = ka_customers.id AND o.status <> 'Đã huỷ' AND o.total - COALESCE(o.paid, 0) > 0)";
        $args = [];
        if ($owner !== null) {
            $sql .= ' AND owner = ?';
            $args[] = $owner;
        }
        $out = [];
        foreach (Records::query($sql, $args) as $c) {
            $s = self::status((int) $c['id'], 0, $now);
            $over = $s['limit'] > 0 ? max(0.0, $s['debt'] - $s['limit']) : 0.0;
            if ($s['overdue'] > 0 || $over > 0) {
                $out[] = ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'phone' => (string) $c['phone'], 'owner' => (string) $c['owner'], 'over' => $over] + $s;
            }
        }
        usort($out, static fn ($a, $b) => [$b['overdue'], $b['over']] <=> [$a['overdue'], $a['over']]);
        return $out;
    }

    /** Kiểm tra đơn sắp lưu (đã tính total). Trả về lời nhắc hoặc null. */
    public static function check(array $data, ?array $old): ?string
    {
        $cid = (int) ($data['customer_id'] ?? 0);
        if ($cid <= 0 || ($data['status'] ?? '') === 'Đã huỷ') {
            return null;
        }
        $owe = (float) ($data['total'] ?? 0) - (float) ($data['paid'] ?? 0);
        $was = $old && ($old['status'] ?? '') !== 'Đã huỷ' && (int) ($old['customer_id'] ?? 0) === $cid ? (float) $old['total'] - (float) ($old['paid'] ?? 0) : 0.0;
        if ($owe <= $was) { // không làm nợ tăng (thu tiền, đổi trạng thái...) => không chặn
            return null;
        }
        $s = self::status($cid, (int) ($old['id'] ?? 0));
        $why = [];
        if ($s['limit'] > 0 && $s['debt'] + $owe > $s['limit']) {
            $why[] = 'nợ sau đơn này ' . vnd($s['debt'] + $owe) . ' vượt hạn mức ' . vnd($s['limit']);
        }
        if (!$old && $s['overdue'] > 0) {
            $why[] = 'đang nợ quá hạn ' . vnd($s['overdue']) . ' (' . $s['late_orders'] . ' đơn, trễ nhất ' . $s['late_days'] . ' ngày)';
        }
        if (!$why) {
            return null;
        }
        $key = $cid . '|' . $owe . '|' . ($old['id'] ?? 'new');
        if (($_SESSION['ka_credit_ok'] ?? '') !== $key) {
            $_SESSION['ka_credit_ok'] = $key;
            return 'Khách này ' . implode('; ', $why) . '. Nên thu bớt nợ trước. Nếu vẫn bán, bấm Lưu thêm lần nữa (quản lý sẽ được báo).';
        }
        unset($_SESSION['ka_credit_ok']);
        Hooks::skip('khách vượt hạn mức / nợ quá hạn');
        $me = Perm::me()['username'] ?? '';
        if (!Perm::isManager()) {
            $name = (string) (Records::query('SELECT name FROM ka_customers WHERE id = ?', [$cid])[0]['name'] ?? '');
            foreach (Records::query("SELECT username FROM users WHERE level IN ('admin', 'manager') AND active = 1") as $u) {
                if ($u['username'] !== $me) {
                    Notify::send($u['username'], 'wallet', (Users::names()[$me] ?? $me) . ' vẫn lên đơn ' . vnd($owe) . ' cho "' . $name . '": ' . implode('; ', $why) . '.', url('ql', ['e' => 'customers', 'id' => $cid]));
                }
            }
        }
        return null;
    }
}

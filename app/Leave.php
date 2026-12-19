<?php
declare(strict_types=1);

/**
 * Nghỉ phép: đề xuất loại "Nghỉ phép" ở Phê duyệt có Từ ngày / Đến ngày, CRM tự đếm số ngày (bỏ Chủ nhật).
 * Phép năm mỗi người = ka_settings leave_quota (mặc định 12). Đã dùng = đề xuất đã duyệt có ngày bắt đầu trong năm.
 */
final class Leave
{
    public const KIND = 'Nghỉ phép';

    public static function quota(): float
    {
        $q = (float) (Settings::get('leave_quota') ?? 12);
        return $q > 0 ? $q : 12.0;
    }

    /** Số ngày nghỉ trong [from, to], không tính Chủ nhật. */
    public static function days(string $from, string $to): float
    {
        $n = 0;
        for ($t = strtotime($from), $end = strtotime($to); $t <= $end && $n < 400; $t = strtotime('+1 day', $t)) {
            $n += (int) date('N', $t) === 7 ? 0 : 1;
        }
        return (float) $n;
    }

    /** Kiểm tra + điền số ngày cho đề xuất nghỉ phép. Trả về lỗi hoặc null. */
    public static function prepare(array &$data): ?string
    {
        if (($data['kind'] ?? '') !== self::KIND) {
            return null;
        }
        if (empty($data['leave_from'])) {
            return 'Đề xuất nghỉ phép cần "Nghỉ từ ngày".';
        }
        $data['leave_to'] = $data['leave_to'] ?: $data['leave_from'];
        if ($data['leave_to'] < $data['leave_from']) {
            return '"Nghỉ đến ngày" phải từ "Nghỉ từ ngày" trở đi.';
        }
        $data['leave_days'] = self::days((string) $data['leave_from'], (string) $data['leave_to']);
        if ($data['leave_days'] <= 0) {
            return 'Khoảng ngày nghỉ chỉ có Chủ nhật.';
        }
        return null;
    }

    /** @return array{quota:float,used:float,pending:float,left:float} */
    public static function balance(string $username, ?int $year = null): array
    {
        $year ??= (int) date('Y');
        $r = Records::query("SELECT COALESCE(SUM(CASE WHEN status = 'Đã duyệt' THEN leave_days END), 0) used, COALESCE(SUM(CASE WHEN status = 'Chờ duyệt' THEN leave_days END), 0) pend
            FROM ka_approvals WHERE kind = ? AND created_by = ? AND YEAR(leave_from) = ?", [self::KIND, $username, $year])[0] ?? [];
        $q = self::quota();
        return ['quota' => $q, 'used' => (float) ($r['used'] ?? 0), 'pending' => (float) ($r['pend'] ?? 0), 'left' => $q - (float) ($r['used'] ?? 0)];
    }

    /**
     * Đơn nghỉ (đã duyệt + chờ duyệt) chạm khoảng [from, to].
     * @return list<array{id:int,user:string,name:string,from:string,to:string,days:float,status:string,title:string}>
     */
    public static function between(string $from, string $to, bool $approvedOnly = false): array
    {
        $nm = Users::names();
        $out = [];
        foreach (Records::query("SELECT id, created_by, leave_from, leave_to, leave_days, status, title FROM ka_approvals WHERE kind = ? AND status IN ('Đã duyệt'" . ($approvedOnly ? '' : ", 'Chờ duyệt'") . ")
                AND leave_from <= ? AND COALESCE(leave_to, leave_from) >= ? ORDER BY leave_from, id", [self::KIND, $to, $from]) as $r) {
            $out[] = ['id' => (int) $r['id'], 'user' => (string) $r['created_by'], 'name' => $nm[$r['created_by']] ?? (string) $r['created_by'], 'from' => (string) $r['leave_from'],
                'to' => (string) ($r['leave_to'] ?: $r['leave_from']), 'days' => (float) $r['leave_days'], 'status' => (string) $r['status'], 'title' => (string) $r['title']];
        }
        return $out;
    }

    /** Đơn nghỉ đã duyệt của 1 người chạm ngày $day, hoặc null. */
    public static function on(string $username, string $day): ?array
    {
        foreach (self::between($day, $day, true) as $l) {
            if ($l['user'] === $username) {
                return $l;
            }
        }
        return null;
    }

    /** Phép năm của mọi tài khoản đang hoạt động có gắn hồ sơ nhân sự. @return list<array> */
    public static function balances(?int $year = null): array
    {
        $out = [];
        foreach (Records::query("SELECT e.username, e.name FROM ka_employees e JOIN users u ON u.username = e.username AND u.active = 1 WHERE e.username IS NOT NULL AND e.username <> '' AND COALESCE(e.status, '') <> 'Nghỉ việc' ORDER BY e.name") as $e) {
            $out[] = ['user' => (string) $e['username'], 'name' => (string) $e['name']] + self::balance((string) $e['username'], $year);
        }
        return $out;
    }
}

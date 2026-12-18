<?php
declare(strict_types=1);

/**
 * KPI tự tính "Thực đạt" từ dữ liệu thật (đơn hàng, khách, việc, CSKH) thay vì nhập tay.
 * Phạm vi: nhân sự (tài khoản đăng nhập) / cả phòng ban / cả công ty (để trống cả hai).
 * Chạy khi lưu KPI và trong cron (tối đa 30 phút/lần, ka_settings kpi_auto_at), chỉ cho kỳ tháng này và tháng trước.
 */
final class KpiAuto
{
    public const MANUAL = 'Nhập tay';
    public const SOURCES = [
        'Tự động: Doanh số đơn hàng' => ['ka_orders', 'owner', 'order_date', 'SUM(total)', "status <> 'Đã huỷ'", true],
        'Tự động: Tiền đã thu' => ['ka_orders', 'owner', 'order_date', 'SUM(paid)', "status <> 'Đã huỷ'", true],
        'Tự động: Số đơn hàng' => ['ka_orders', 'owner', 'order_date', 'COUNT(*)', "status <> 'Đã huỷ'", false],
        'Tự động: Khách hàng mới' => ['ka_customers', 'owner', 'created_at', 'COUNT(*)', '1=1', false],
        'Tự động: Việc hoàn thành' => ['ka_tasks', 'assignee', 'updated_at', 'COUNT(*)', "status = 'Hoàn thành'", false],
        'Tự động: Phiếu CSKH đã giải quyết' => ['ka_cskh_cases', 'assignee', 'updated_at', 'COUNT(*)', "status IN ('Đã giải quyết', 'Đóng')", false],
    ];

    /** Tài khoản thuộc phạm vi KPI; null = cả công ty; [] = không xác định được (không tính). */
    public static function users(array $k): ?array
    {
        if (!empty($k['employee_id'])) {
            $u = (string) (Records::query('SELECT username FROM ka_employees WHERE id = ?', [(int) $k['employee_id']])[0]['username'] ?? '');
            return $u !== '' ? [$u] : [];
        }
        if (!empty($k['department_id'])) {
            return array_values(array_filter(array_column(Records::query("SELECT username FROM ka_employees WHERE department_id = ? AND username IS NOT NULL AND username <> ''", [(int) $k['department_id']]), 'username')));
        }
        return null;
    }

    /** Giá trị thực đạt theo nguồn; null nếu KPI nhập tay hoặc kỳ / phạm vi không hợp lệ. */
    public static function compute(array $k): ?float
    {
        $src = self::SOURCES[(string) ($k['source'] ?? '')] ?? null;
        if (!$src || !preg_match('/^(\d{4})-(\d{2})$/', trim((string) ($k['period'] ?? '')), $m)) {
            return null;
        }
        [$table, $who, $date, $agg, $cond, $money] = $src;
        $from = sprintf('%04d-%02d-01', $m[1], $m[2]);
        $to = date('Y-m-d', strtotime($from . ' +1 month'));
        $users = self::users($k);
        if ($users === []) {
            return null;
        }
        $sql = "SELECT COALESCE($agg, 0) FROM $table WHERE $cond AND $date >= ? AND $date < ?";
        $args = [$from, $to];
        if ($users !== null) {
            $sql .= " AND $who IN (" . implode(',', array_fill(0, count($users), '?')) . ')';
            $args = array_merge($args, $users);
        }
        $v = (float) Records::scalar($sql, $args);
        if ($money && preg_match('/triệu|tr\b/iu', (string) ($k['unit'] ?? ''))) {
            $v = round($v / 1e6, 2);
        }
        return $v;
    }

    /** Cập nhật cột actual nếu khác; trả về số KPI đã đổi. */
    public static function refresh(?int $id = null, ?int $now = null): int
    {
        $now ??= time();
        $periods = [date('Y-m', $now), date('Y-m', strtotime(date('Y-m-01', $now) . ' -1 month'))];
        $rows = $id !== null ? Records::query('SELECT * FROM ka_kpis WHERE id = ?', [$id])
            : Records::query('SELECT * FROM ka_kpis WHERE source LIKE ? AND period IN (?, ?)', ['Tự động:%', $periods[0], $periods[1]]);
        $n = 0;
        foreach ($rows as $k) {
            $v = self::compute($k);
            if ($v !== null && ($k['actual'] === null || abs((float) $k['actual'] - $v) > 0.001)) {
                Records::pdo()->prepare('UPDATE ka_kpis SET actual = ? WHERE id = ?')->execute([$v, (int) $k['id']]);
                $n++;
            }
        }
        return $n;
    }

    public static function cron(?int $now = null): int
    {
        $now ??= time();
        if ((int) Settings::get('kpi_auto_at') > $now - 1800) {
            return 0;
        }
        Settings::set('kpi_auto_at', (string) $now);
        return self::refresh(null, $now);
    }

    /**
     * Tiến độ KPI kỳ tháng hiện tại: % thời gian đã qua, dự báo cuối tháng (giữ nhịp hiện tại), cần thêm mỗi ngày.
     * Kỳ đã qua: dự báo = thực đạt. Kỳ chưa tới / sai định dạng: null.
     * @return ?array{rate:float,time:float,forecast:float,per_day:float,left:int,state:string}
     */
    public static function pace(array $k, ?int $now = null): ?array
    {
        $now ??= time();
        if (!preg_match('/^(\d{4})-(\d{2})$/', trim((string) ($k['period'] ?? '')), $m) || (float) ($k['target'] ?? 0) <= 0) {
            return null;
        }
        $t0 = mktime(0, 0, 0, (int) $m[2], 1, (int) $m[1]);
        $t1 = strtotime('+1 month', $t0);
        if ($now < $t0) {
            return null;
        }
        $target = (float) $k['target'];
        $actual = (float) ($k['actual'] ?? 0);
        $time = min(1.0, ($now - $t0) / ($t1 - $t0));
        $forecast = $time >= 1.0 ? $actual : ($time > 0.03 ? $actual / $time : $actual);
        $left = max(0, (int) ceil(($t1 - $now) / 86400));
        $fr = 100 * $forecast / $target;
        return [
            'rate' => round(100 * $actual / $target, 1), 'time' => round(100 * $time, 1), 'forecast' => round($fr, 1),
            'per_day' => $left > 0 ? max(0.0, ($target - $actual) / $left) : 0.0, 'left' => $left,
            'state' => $actual >= $target ? 'done' : ($time < 0.15 ? 'early' : ($fr >= 100 ? 'ok' : ($fr >= 80 ? 'warn' : 'bad'))),
        ];
    }

    /** KPI tháng này đang chậm (dự báo < 100%), chậm nhất lên đầu. */
    public static function behind(?int $now = null): array
    {
        $now ??= time();
        $out = [];
        foreach (Records::query('SELECT k.*, e.name emp, e.username, d.name dept FROM ka_kpis k LEFT JOIN ka_employees e ON e.id = k.employee_id LEFT JOIN ka_departments d ON d.id = k.department_id WHERE k.period = ?', [date('Y-m', $now)]) as $k) {
            $p = self::pace($k, $now);
            if ($p && in_array($p['state'], ['warn', 'bad'], true)) {
                $out[] = $k + ['pace' => $p];
            }
        }
        usort($out, static fn ($a, $b) => $a['pace']['forecast'] <=> $b['pace']['forecast']);
        return $out;
    }

    /** Ngày 10 và 20 hằng tháng (8–12h): nhắc người được giao KPI dự báo < 80% và báo quản trị danh sách. */
    public static function paceCron(?int $now = null): array
    {
        $now ??= time();
        $day = (int) date('j', $now);
        $key = date('Y-m-d', $now);
        if (!in_array($day, [10, 20], true) || (int) date('G', $now) < 8 || (int) date('G', $now) >= 12 || Settings::get('kpi_pace_sent') === $key) {
            return [];
        }
        Settings::set('kpi_pace_sent', $key);
        $bad = array_values(array_filter(self::behind($now), static fn ($k) => $k['pace']['state'] === 'bad'));
        $out = [];
        foreach ($bad as $k) {
            if (!empty($k['username'])) {
                $msg = 'KPI "' . $k['metric'] . '" mới đạt ' . self::fmt($k['pace']['rate']) . '% (đã qua ' . self::fmt($k['pace']['time']) . '% tháng), dự báo cuối tháng ' . self::fmt($k['pace']['forecast'])
                    . '%. Cần thêm khoảng ' . self::fmt($k['pace']['per_day']) . ' ' . trim((string) ($k['unit'] ?? '')) . '/ngày để kịp.';
                Notify::send((string) $k['username'], 'target', $msg, url('ho-so', ['u' => $k['username']]));
                $out[] = $k['username'] . ': ' . $msg;
            }
        }
        if ($bad) {
            $msg = count($bad) . ' KPI tháng ' . date('m/Y', $now) . ' đang chậm (dự báo < 80%): ' . implode(', ', array_map(static fn ($k) => ($k['emp'] ?: ($k['dept'] ?: 'Công ty')) . ' – ' . $k['metric'], array_slice($bad, 0, 4))) . (count($bad) > 4 ? '…' : '') . '.';
            foreach (Records::query("SELECT username FROM users WHERE active = 1 AND level = 'admin'") as $u) {
                Notify::send((string) $u['username'], 'target', $msg, url('nhan-su') . '#kpi-cham');
            }
            $out[] = $msg;
        }
        return $out;
    }

    public static function fmt(float $v): string
    {
        return $v >= 100 ? number_format($v, 0, ',', '.') : rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',');
    }
}

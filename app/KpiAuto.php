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
}

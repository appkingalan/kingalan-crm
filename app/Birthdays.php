<?php
declare(strict_types=1);

/**
 * Sinh nhật nhân sự: sáng 8–12h báo cả công ty người có sinh nhật hôm nay (người đó nhận lời chúc riêng),
 * quản trị viên được nhắc trước 1 ngày để chuẩn bị quà. Mỗi ngày gửi 1 lần (ka_settings birthday_sent).
 */
final class Birthdays
{
    /** Nhân sự đang làm có sinh nhật vào ngày $ymd (bỏ qua năm). */
    public static function on(string $ymd): array
    {
        [$m, $d] = [(int) date('n', strtotime($ymd)), (int) date('j', strtotime($ymd))];
        return Records::query("SELECT e.id, e.name, e.position, e.username, e.birthday, d.name department FROM ka_employees e LEFT JOIN ka_departments d ON d.id = e.department_id
            WHERE e.birthday IS NOT NULL AND MONTH(e.birthday) = ? AND DAY(e.birthday) = ? AND (e.status IS NULL OR e.status <> 'Nghỉ việc') ORDER BY e.name", [$m, $d]);
    }

    /**
     * Khách hàng (không Ngừng) có sinh nhật trong $days ngày tới tính từ $now (0 = hôm nay). Gần nhất lên đầu.
     * $owner = null: cả công ty.
     * @return list<array{id:int,name:string,phone:string,owner:string,kind:string,birthday:string,in:int,age:?int}>
     */
    public static function customers(?string $owner = null, int $days = 7, ?int $now = null): array
    {
        $now ??= time();
        $t0 = strtotime(date('Y-m-d', $now));
        $sql = "SELECT id, name, phone, owner, kind, birthday FROM ka_customers WHERE birthday IS NOT NULL AND (status IS NULL OR status <> 'Ngừng')";
        $args = [];
        if ($owner !== null) {
            $sql .= ' AND owner = ?';
            $args[] = $owner;
        }
        $out = [];
        foreach (Records::query($sql, $args) as $c) {
            $b = strtotime((string) $c['birthday']);
            if (!$b || (int) date('Y', $b) < 1900) {
                continue;
            }
            [$m, $d] = [(int) date('n', $b), (int) date('j', $b)];
            $in = null;
            foreach ([(int) date('Y', $t0), (int) date('Y', $t0) + 1] as $y) {
                $dd = ($m === 2 && $d === 29 && !checkdate(2, 29, $y)) ? 28 : $d; // 29/2 năm thường => 28/2
                $diff = (int) round((mktime(0, 0, 0, $m, $dd, $y) - $t0) / 86400);
                if ($diff >= 0) {
                    $in = $diff;
                    $age = $y - (int) date('Y', $b);
                    break;
                }
            }
            if ($in === null || $in > $days) {
                continue;
            }
            $out[] = ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'phone' => (string) ($c['phone'] ?? ''), 'owner' => (string) ($c['owner'] ?? ''),
                'kind' => (string) ($c['kind'] ?? ''), 'birthday' => (string) $c['birthday'], 'in' => $in, 'age' => $age > 0 && $age < 120 ? $age : null];
        }
        usort($out, static fn ($a, $b) => [$a['in'], $a['name']] <=> [$b['in'], $b['name']]);
        return $out;
    }

    /** "Hôm nay" / "Ngày mai" / "Còn N ngày (dd/mm)". */
    public static function when(array $c, ?int $now = null): string
    {
        $now ??= time();
        $day = date('d/m', strtotime(date('Y-m-d', $now) . ' +' . $c['in'] . ' day'));
        return $c['in'] === 0 ? 'Hôm nay' : ($c['in'] === 1 ? 'Ngày mai (' . $day . ')' : 'Còn ' . $c['in'] . ' ngày (' . $day . ')');
    }

    /** @return list<string> các thông báo đã gửi */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $today = date('Y-m-d', $now);
        if ((int) date('G', $now) < 8 || (int) date('G', $now) >= 12 || Settings::get('birthday_sent') === $today) {
            return [];
        }
        Settings::set('birthday_sent', $today);
        $users = Records::query('SELECT username, level FROM users WHERE active = 1');
        $out = [];
        foreach (self::on($today) as $p) {
            $who = $p['name'] . ($p['position'] ? ' (' . $p['position'] . ($p['department'] ? ', ' . $p['department'] : '') . ')' : '');
            $link = $p['username'] ? url('ho-so', ['u' => $p['username']]) : url('danh-ba');
            $msg = 'Hôm nay là sinh nhật ' . $who . '. Gửi lời chúc mừng nhé!';
            foreach ($users as $u) {
                if ($u['username'] === $p['username']) {
                    Notify::send((string) $u['username'], 'gift', 'Chúc mừng sinh nhật ' . $p['name'] . '! Cả nhà KING ALAN chúc bạn một tuổi mới thật nhiều niềm vui và thành công.', $link);
                } else {
                    Notify::send((string) $u['username'], 'gift', $msg, $link);
                }
            }
            $out[] = $msg;
        }
        $tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));
        foreach (self::on($tomorrow) as $p) {
            $msg = 'Ngày mai (' . date('d/m', strtotime($tomorrow)) . ') là sinh nhật ' . $p['name'] . '. Chuẩn bị quà / lời chúc nhé.';
            foreach ($users as $u) {
                if ($u['level'] === 'admin' && $u['username'] !== $p['username']) {
                    Notify::send((string) $u['username'], 'gift', $msg, url('nhan-su'));
                }
            }
            $out[] = $msg;
        }
        return $out;
    }
}

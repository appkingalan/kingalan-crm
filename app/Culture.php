<?php
declare(strict_types=1);

/**
 * Văn hóa công ty (?p=van-hoa): sinh nhật, kỷ niệm ngày vào làm, thành viên mới (đồng nghiệp gửi lời chúc),
 * bảng ghi nhận khen đồng nghiệp theo giá trị cốt lõi, lịch ngày lễ / ngày của công ty, và chỗ điền nhanh hồ sơ nhân viên.
 * Ngày sinh của nhân viên chỉ hiện ngày/tháng với đồng nghiệp, không hiện năm sinh hay tuổi.
 * Bảng ka_culture_posts (lời chúc, lời khen), ka_culture_likes (thả tim). Cài đặt ở ka_settings culture_conf.
 */
final class CultureError extends RuntimeException
{
}

final class Culture
{
    /** 5 giá trị cốt lõi công bố trên kingalan.vn (sửa được trên trang). */
    public const VALUES = ['Chính trực', 'Phát triển', 'Hiệu quả', 'Đổi mới', 'Chủ động'];
    public const MISSION = 'Đưa sản phẩm có giá trị đến gần người tiêu dùng hơn, tạo nền tảng kinh doanh hiệu quả cho khách hàng, đối tác và đội ngũ.';
    /** Quá ngày vẫn gửi lời chúc được (cuối tuần, nghỉ lễ). */
    public const BACK = 3;
    public const PER_PAGE = 15;
    public const MAX_PRAISE_DAY = 10;
    /** Trường điền nhanh trong trang này. */
    public const FIELDS = ['birthday', 'gender', 'start_date', 'phone', 'email', 'hometown', 'hobby', 'shirt_size'];

    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!$pdo) {
            throw new CultureError('Chưa kết nối CSDL.');
        }
        if (!self::$ready) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_culture_posts (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                kind VARCHAR(8) NOT NULL,
                emp_id INT UNSIGNED NOT NULL,
                event VARCHAR(24) NOT NULL DEFAULT '',
                value VARCHAR(60) NOT NULL DEFAULT '',
                body VARCHAR(600) NOT NULL,
                author VARCHAR(64) NOT NULL,
                created_at DATETIME NOT NULL,
                removed_at DATETIME NULL,
                removed_by VARCHAR(64) NOT NULL DEFAULT '',
                KEY ix_kind (kind, created_at),
                KEY ix_emp (emp_id, event)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_culture_likes (
                post_id INT UNSIGNED NOT NULL,
                username VARCHAR(64) NOT NULL,
                PRIMARY KEY (post_id, username)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::$ready = true;
        }
        return $pdo;
    }

    // ------------------------------------------------------------------ Cài đặt

    /** @return array{values:list<string>,mission:string,days:list<array{name:string,md:string,year:int}>,holidays:bool} */
    public static function conf(): array
    {
        $c = json_decode((string) Settings::get('culture_conf', ''), true);
        $c = is_array($c) ? $c : [];
        return ['values' => !empty($c['values']) ? array_values($c['values']) : self::VALUES, 'mission' => (string) ($c['mission'] ?? self::MISSION),
            'days' => array_values($c['days'] ?? []), 'holidays' => (bool) ($c['holidays'] ?? true)];
    }

    /** Lưu cài đặt từ form: values (mỗi dòng 1 giá trị), mission, days (mỗi dòng "Tên - dd/mm" hoặc "Tên - dd/mm/yyyy"), holidays. */
    public static function saveConf(array $in): void
    {
        $str = static fn (string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        $lines = static fn (string $s): array => array_values(array_filter(array_map('trim', preg_split('/\R/u', $s) ?: []), static fn ($l) => $l !== ''));
        $values = array_slice(array_values(array_unique(array_map(static fn ($v) => mb_substr($v, 0, 60), $lines($str('values'))))), 0, 10);
        $days = [];
        foreach (array_slice($lines($str('days')), 0, 40) as $l) {
            if (!preg_match('#^(.+?)\s*[-–:|]\s*(\d{1,2})[/.](\d{1,2})(?:[/.](\d{4}))?$#u', $l, $m) || !checkdate((int) $m[3], (int) $m[2], (int) ($m[4] ?? 2028))) {
                throw new CultureError('Dòng "' . mb_substr($l, 0, 60) . '" chưa đúng. Ghi theo mẫu: Tên ngày - 07/02 hoặc Tên ngày - 07/02/2020.');
            }
            $days[] = ['name' => mb_substr($m[1], 0, 80), 'md' => sprintf('%02d-%02d', $m[3], $m[2]), 'year' => (int) ($m[4] ?? 0)];
        }
        Settings::set('culture_conf', json_encode(['values' => $values, 'mission' => mb_substr($str('mission'), 0, 400), 'days' => $days, 'holidays' => !empty($in['holidays'])], JSON_UNESCAPED_UNICODE));
        Records::log('sua', 'settings', 0, 'Sửa cài đặt Văn hóa công ty (' . count($values) . ' giá trị cốt lõi, ' . count($days) . ' ngày của công ty)');
    }

    // ------------------------------------------------------------------ Nhân viên và các dịp

    /** Nhân viên đang làm, khoá = id. */
    public static function staff(): array
    {
        return array_column(Records::query("SELECT e.id, e.code, e.name, e.position, e.gender, e.username, e.birthday, e.start_date, e.phone, e.email, e.hometown, e.hobby, e.shirt_size, d.name department
            FROM ka_employees e LEFT JOIN ka_departments d ON d.id = e.department_id WHERE COALESCE(e.status, '') <> 'Nghỉ việc' ORDER BY e.code IS NULL, e.code, e.name"), null, 'id');
    }

    public static function mine(string $username): ?array
    {
        foreach ($username !== '' ? self::staff() : [] as $e) {
            if ((string) $e['username'] === $username) {
                return $e;
            }
        }
        return null;
    }

    /** Lần tới của ngày m-d tính từ $t0 - $back ngày: [timestamp, số ngày còn lại (âm = đã qua)]. 29/2 năm thường tính 28/2. */
    private static function next(int $m, int $d, int $t0, int $back): array
    {
        $y = (int) date('Y', $t0);
        foreach ([$y - 1, $y, $y + 1] as $yy) {
            $at = mktime(0, 0, 0, $m, $m === 2 && $d === 29 && !checkdate(2, 29, $yy) ? 28 : $d, $yy);
            $in = (int) round(($at - $t0) / 86400);
            if ($in >= -$back) {
                return [$at, $in];
            }
        }
        return [$at, $in];
    }

    /**
     * Sinh nhật (sn), kỷ niệm ngày vào làm (kn), thành viên mới (moi) trong khoảng -$back … +$days ngày. Gần nhất lên đầu.
     * @return list<array{type:string,emp:array,date:string,in:int,years:int,event:string}>
     */
    public static function moments(int $days = 30, int $back = 0, ?int $now = null): array
    {
        $t0 = strtotime(date('Y-m-d', $now ?? time()));
        $out = [];
        foreach (self::staff() as $e) {
            if ($b = $e['birthday'] ? strtotime((string) $e['birthday']) : false) {
                [$at, $in] = self::next((int) date('n', $b), (int) date('j', $b), $t0, $back);
                if ($in <= $days) {
                    $out[] = ['type' => 'sn', 'emp' => $e, 'date' => date('Y-m-d', $at), 'in' => $in, 'years' => 0, 'event' => 'sn-' . date('Y', $at)];
                }
            }
            if ($s = $e['start_date'] ? strtotime((string) $e['start_date']) : false) {
                $in = (int) round(($s - $t0) / 86400);
                if ($in >= -max($back, $back > 0 ? 7 : 0) && $in <= $days) { // người mới: chào mừng được trong tuần đầu
                    $out[] = ['type' => 'moi', 'emp' => $e, 'date' => date('Y-m-d', $s), 'in' => $in, 'years' => 0, 'event' => 'moi'];
                    continue;
                }
                [$at, $in] = self::next((int) date('n', $s), (int) date('j', $s), $t0, $back);
                $years = (int) date('Y', $at) - (int) date('Y', $s);
                if ($in <= $days && $years >= 1) {
                    $out[] = ['type' => 'kn', 'emp' => $e, 'date' => date('Y-m-d', $at), 'in' => $in, 'years' => $years, 'event' => 'kn-' . date('Y', $at)];
                }
            }
        }
        usort($out, static fn ($a, $b) => [$a['in'], $a['type'], $a['emp']['name']] <=> [$b['in'], $b['type'], $b['emp']['name']]);
        return $out;
    }

    public static function title(array $m): string
    {
        return match ($m['type']) {
            'sn' => 'Sinh nhật ' . $m['emp']['name'],
            'kn' => $m['emp']['name'] . ' tròn ' . $m['years'] . ' năm đồng hành',
            default => 'Chào mừng thành viên mới ' . $m['emp']['name'],
        };
    }

    /**
     * Ngày lễ + ngày riêng của công ty trong $days ngày tới.
     * greet = lời chúc gửi mọi người đúng ngày; only = chỉ gửi riêng cho nhân viên Nữ / Nam.
     * @return list<array{key:string,name:string,date:string,in:int,own:bool,greet:string,only:string}>
     */
    public static function holidays(int $days = 60, ?int $now = null): array
    {
        $t0 = strtotime(date('Y-m-d', $now ?? time()));
        $list = [];
        $y0 = (int) date('Y', $t0);
        foreach ([$y0, $y0 + 1] as $y) {
            foreach ([
                ['Tết Dương lịch', "$y-01-01", 'Chúc mừng năm mới ' . $y . '! Chúc cả nhà KING ALAN một năm nhiều sức khoẻ, niềm vui và thành công.', ''],
                ['Tết Nguyên đán (mùng 1)', LunarVn::toSolar(1, 1, $y), 'Chúc mừng năm mới! KING ALAN chúc bạn và gia đình một cái Tết ấm áp, an khang thịnh vượng.', ''],
                ['Quốc tế Phụ nữ', "$y-03-08", 'Chúc mừng ngày Quốc tế Phụ nữ 8/3! Cảm ơn chị em KING ALAN, chúc chị em luôn vui khoẻ, rạng rỡ và hạnh phúc.', 'Nữ'],
                ['Giỗ Tổ Hùng Vương (10/3 âm lịch)', LunarVn::toSolar(10, 3, $y), '', ''],
                ['Ngày Giải phóng miền Nam', "$y-04-30", '', ''],
                ['Quốc tế Lao động', "$y-05-01", 'Chúc mừng ngày Quốc tế Lao động 1/5! Cảm ơn mỗi thành viên KING ALAN vì những đóng góp mỗi ngày.', ''],
                ['Quốc khánh', "$y-09-02", 'Chúc mừng Quốc khánh 2/9! Chúc cả nhà KING ALAN kỳ nghỉ lễ vui vẻ và an toàn.', ''],
                ['Tết Trung thu (15/8 âm lịch)', LunarVn::toSolar(15, 8, $y), 'Chúc cả nhà KING ALAN một mùa Trung thu đoàn viên và ấm áp bên gia đình.', ''],
                ['Ngày Doanh nhân Việt Nam', "$y-10-13", '', ''],
                ['Ngày Phụ nữ Việt Nam', "$y-10-20", 'Chúc mừng ngày Phụ nữ Việt Nam 20/10! Chúc chị em KING ALAN luôn xinh đẹp, tự tin và được yêu thương.', 'Nữ'],
                ['Quốc tế Nam giới', "$y-11-19", 'Chúc mừng ngày Quốc tế Nam giới 19/11! Cảm ơn anh em KING ALAN, chúc anh em luôn mạnh khoẻ và vững vàng.', 'Nam'],
            ] as [$name, $date, $greet, $only]) {
                $list[] = ['name' => $name, 'date' => $date, 'own' => false, 'greet' => $greet, 'only' => $only];
            }
        }
        foreach (self::conf()['days'] as $d) {
            [$m, $dd] = array_map('intval', explode('-', $d['md']));
            [$at] = self::next($m, $dd, $t0, 0);
            $n = $d['year'] > 0 ? (int) date('Y', $at) - $d['year'] : 0;
            $name = $d['name'] . ($n > 0 ? ' (' . $n . ' năm)' : '');
            $list[] = ['name' => $name, 'date' => date('Y-m-d', $at), 'own' => true, 'greet' => 'Hôm nay là ' . $name . '. Chúc mừng cả nhà KING ALAN!', 'only' => ''];
        }
        $out = [];
        foreach ($list as $h) {
            $in = (int) round((strtotime($h['date']) - $t0) / 86400);
            if ($in >= 0 && $in <= $days) {
                $out[] = $h + ['key' => $h['date'] . '|' . $h['name'], 'in' => $in];
            }
        }
        usort($out, static fn ($a, $b) => $a['in'] <=> $b['in']);
        return $out;
    }

    public static function when(int $in, string $date): string
    {
        $d = date('d/m', strtotime($date));
        return match (true) {
            $in === 0 => 'Hôm nay',
            $in === 1 => 'Ngày mai (' . $d . ')',
            $in < 0 => $in === -1 ? 'Hôm qua (' . $d . ')' : num(-$in) . ' ngày trước (' . $d . ')',
            default => 'Còn ' . num($in) . ' ngày (' . $d . ')',
        };
    }

    /** Sinh nhật theo 12 tháng: [tháng => [[ngày, tên, id], ...]]. */
    public static function calendar(): array
    {
        $out = array_fill(1, 12, []);
        foreach (self::staff() as $e) {
            if ($e['birthday'] && ($b = strtotime((string) $e['birthday']))) {
                $out[(int) date('n', $b)][] = [(int) date('j', $b), (string) $e['name'], (int) $e['id']];
            }
        }
        foreach ($out as &$m) {
            sort($m);
        }
        return $out;
    }

    // ------------------------------------------------------------------ Lời chúc, lời khen

    private static function body(string $s): string
    {
        $s = trim((string) preg_replace('/[ \t]+/u', ' ', $s));
        if (mb_strlen($s) < 3) {
            throw new CultureError('Viết ít nhất vài chữ nhé.');
        }
        if (mb_strlen($s) > 500) {
            throw new CultureError('Nội dung dài quá 500 ký tự.');
        }
        return $s;
    }

    private static function target(int $empId, string $author, string $self): array
    {
        $e = self::staff()[$empId] ?? null;
        if (!$e) {
            throw new CultureError('Không tìm thấy nhân viên này (hoặc đã nghỉ việc).');
        }
        if ((string) $e['username'] !== '' && $e['username'] === $author) {
            throw new CultureError($self);
        }
        return $e;
    }

    /** Gửi lời chúc cho một dịp đang diễn ra. Mỗi người 1 lời chúc mỗi dịp, gửi lại là sửa lời cũ. */
    public static function wish(int $empId, string $event, string $text, string $author, ?int $now = null): void
    {
        $e = self::target($empId, $author, 'Đây là dịp của bạn, để đồng nghiệp chúc bạn nhé.');
        $m = array_values(array_filter(self::moments(0, self::BACK, $now), static fn ($m) => (int) $m['emp']['id'] === $empId && $m['event'] === $event))[0] ?? null;
        if (!$m) {
            throw new CultureError('Dịp này đã qua hoặc chưa tới ngày, chưa gửi lời chúc được.');
        }
        $text = self::body($text);
        $pdo = self::db();
        $at = date('Y-m-d H:i:s', $now ?? time());
        $old = Records::query("SELECT id FROM ka_culture_posts WHERE kind = 'chuc' AND emp_id = ? AND event = ? AND author = ? AND removed_at IS NULL", [$empId, $event, $author])[0]['id'] ?? null;
        if ($old) {
            $pdo->prepare('UPDATE ka_culture_posts SET body = ? WHERE id = ?')->execute([$text, $old]);
            return;
        }
        $pdo->prepare("INSERT INTO ka_culture_posts (kind, emp_id, event, body, author, created_at) VALUES ('chuc', ?, ?, ?, ?, ?)")->execute([$empId, $event, $text, $author, $at]);
        if ((string) $e['username'] !== '') {
            Notify::send((string) $e['username'], 'gift', (Users::names()[$author] ?? $author) . ' gửi lời chúc tới bạn: ' . $text, url('van-hoa') . '#dip');
        }
    }

    /** Ghi nhận / khen đồng nghiệp. */
    public static function praise(int $empId, string $value, string $text, string $author, ?int $now = null): void
    {
        $e = self::target($empId, $author, 'Không tự khen mình được, chọn một đồng nghiệp nhé.');
        if (!in_array($value, self::conf()['values'], true)) {
            throw new CultureError('Chọn một giá trị cốt lõi mà đồng nghiệp đã thể hiện.');
        }
        $text = self::body($text);
        $pdo = self::db();
        $now ??= time();
        if ((int) Records::scalar("SELECT COUNT(*) FROM ka_culture_posts WHERE kind = 'khen' AND author = ? AND created_at >= ?", [$author, date('Y-m-d 00:00:00', $now)]) >= self::MAX_PRAISE_DAY) {
            throw new CultureError('Mỗi người gửi tối đa ' . self::MAX_PRAISE_DAY . ' lời khen một ngày, mai gửi tiếp nhé.');
        }
        $pdo->prepare("INSERT INTO ka_culture_posts (kind, emp_id, value, body, author, created_at) VALUES ('khen', ?, ?, ?, ?, ?)")->execute([$empId, $value, $text, $author, date('Y-m-d H:i:s', $now)]);
        Records::log('them', 'culture', (int) $pdo->lastInsertId(), 'Khen ' . $e['name'] . ' (' . $value . ')');
        if ((string) $e['username'] !== '') {
            Notify::send((string) $e['username'], 'star', (Users::names()[$author] ?? $author) . ' khen bạn vì "' . $value . '": ' . $text, url('van-hoa') . '#ghi-nhan');
        }
    }

    /** Thả tim / bỏ tim. */
    public static function like(int $postId, string $username): void
    {
        $pdo = self::db();
        if (!Records::query('SELECT id FROM ka_culture_posts WHERE id = ? AND removed_at IS NULL', [$postId])) {
            throw new CultureError('Lời này không còn nữa.');
        }
        $del = $pdo->prepare('DELETE FROM ka_culture_likes WHERE post_id = ? AND username = ?');
        $del->execute([$postId, $username]);
        if ($del->rowCount() === 0) {
            $pdo->prepare('INSERT IGNORE INTO ka_culture_likes (post_id, username) VALUES (?, ?)')->execute([$postId, $username]);
        }
    }

    /** Gỡ lời chúc / lời khen: người viết hoặc quản lý. Dữ liệu giữ lại, chỉ ẩn. */
    public static function remove(int $postId, string $username, bool $manager): void
    {
        $pdo = self::db();
        $p = Records::query('SELECT id, author, body FROM ka_culture_posts WHERE id = ? AND removed_at IS NULL', [$postId])[0] ?? null;
        if (!$p) {
            throw new CultureError('Lời này không còn nữa.');
        }
        if (!$manager && $p['author'] !== $username) {
            throw new CultureError('Chỉ người viết hoặc quản lý gỡ được.');
        }
        $pdo->prepare('UPDATE ka_culture_posts SET removed_at = NOW(), removed_by = ? WHERE id = ?')->execute([$username, $postId]);
        Records::log('xoa', 'culture', $postId, 'Gỡ lời nhắn trên trang Văn hóa công ty: ' . mb_substr((string) $p['body'], 0, 80));
    }

    /** Lời chúc của các dịp: "empId|event" => danh sách. */
    public static function wishes(array $moments): array
    {
        self::db();
        $out = [];
        foreach ($moments as $m) {
            $out[$m['emp']['id'] . '|' . $m['event']] = Records::query("SELECT * FROM ka_culture_posts WHERE kind = 'chuc' AND emp_id = ? AND event = ? AND removed_at IS NULL ORDER BY id DESC LIMIT 100", [(int) $m['emp']['id'], $m['event']]);
        }
        return $out;
    }

    /** Bảng ghi nhận, có lọc giá trị / nhân viên / từ khoá và chia trang. @return array{rows:list<array>,total:int,pages:int,page:int} */
    public static function feed(string $me, string $value = '', int $empId = 0, string $q = '', int $page = 1): array
    {
        self::db();
        $w = "p.kind = 'khen' AND p.removed_at IS NULL";
        $a = [];
        if ($value !== '') {
            $w .= ' AND p.value = ?';
            $a[] = $value;
        }
        if ($empId > 0) {
            $w .= ' AND p.emp_id = ?';
            $a[] = $empId;
        }
        if ($q !== '') {
            $w .= ' AND (p.body LIKE ? OR e.name LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($a, $like, $like);
        }
        $from = 'FROM ka_culture_posts p JOIN ka_employees e ON e.id = p.emp_id WHERE ' . $w;
        $total = (int) Records::scalar('SELECT COUNT(*) ' . $from, $a);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = max(1, min($pages, $page));
        $rows = Records::query("SELECT p.*, e.name emp_name, e.username emp_user, e.code emp_code, e.gender emp_gender, e.position emp_pos,
            (SELECT COUNT(*) FROM ka_culture_likes l WHERE l.post_id = p.id) likes, EXISTS(SELECT 1 FROM ka_culture_likes l WHERE l.post_id = p.id AND l.username = ?) liked
            $from ORDER BY p.id DESC LIMIT " . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE), [$me, ...$a]);
        return ['rows' => $rows, 'total' => $total, 'pages' => $pages, 'page' => $page];
    }

    /** Người được ghi nhận nhiều nhất tháng: tính theo số đồng nghiệp khác nhau đã khen, rồi tới số lời khen. */
    public static function stars(?int $now = null, int $limit = 5): array
    {
        self::db();
        $from = date('Y-m-01', $now ?? time());
        return Records::query("SELECT e.id, e.name, e.code, e.gender, e.position, e.username, COUNT(DISTINCT p.author) givers, COUNT(*) n FROM ka_culture_posts p JOIN ka_employees e ON e.id = p.emp_id
            WHERE p.kind = 'khen' AND p.removed_at IS NULL AND p.created_at >= ? AND p.created_at < ? AND COALESCE(e.status, '') <> 'Nghỉ việc'
            GROUP BY e.id, e.name, e.code, e.gender, e.position, e.username ORDER BY givers DESC, n DESC, e.name LIMIT " . $limit, [$from, date('Y-m-01', strtotime($from . ' +1 month'))]);
    }

    /** Số lời khen theo giá trị trong tháng. */
    public static function valueCounts(?int $now = null): array
    {
        self::db();
        $n = array_column(Records::query("SELECT value, COUNT(*) n FROM ka_culture_posts WHERE kind = 'khen' AND removed_at IS NULL AND created_at >= ? GROUP BY value", [date('Y-m-01', $now ?? time())]), 'n', 'value');
        return array_combine($v = self::conf()['values'], array_map(static fn ($x) => (int) ($n[$x] ?? 0), $v));
    }

    // ------------------------------------------------------------------ Hồ sơ nhân viên

    public static function canFill(): bool
    {
        return Perm::isManager() && Perm::can('employees');
    }

    /** "12/5/98", "12-05-1998", "1998-05-12" => "1998-05-12". null = không đọc được. */
    public static function date(string $s, ?int $now = null): ?string
    {
        $s = trim($s);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})\s*[/.\-]\s*(\d{1,2})\s*[/.\-]\s*(\d{4}|\d{2})$#', $s, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if ($y < 100) {
                $y += $y > (int) date('y', $now ?? time()) ? 1900 : 2000;
            }
        } else {
            return null;
        }
        return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /** Chuẩn hoá 1 ô. @return array{0:string,1:?string} [giá trị, lỗi] */
    public static function clean(string $field, string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return ['', null];
        }
        $f = Records::def('employees')['fields'][$field];
        if ($f['type'] === 'date') {
            $d = self::date($raw);
            if ($d === null) {
                return ['', $f['label'] . ' "' . mb_substr($raw, 0, 20) . '" chưa đọc được, cần đủ ngày/tháng/năm'];
            }
            $t = strtotime($d);
            if ($field === 'birthday' && ($t > strtotime('-15 years') || $t < strtotime('-80 years'))) {
                return ['', 'Ngày sinh ' . date('d/m/Y', $t) . ' chưa hợp lý, kiểm tra lại năm'];
            }
            if ($field === 'start_date' && ($t > strtotime('+6 months') || $t < strtotime('2015-01-01'))) {
                return ['', 'Ngày vào làm ' . date('d/m/Y', $t) . ' chưa hợp lý, kiểm tra lại năm'];
            }
            return [$d, null];
        }
        if ($f['type'] === 'phone') {
            $raw = (string) preg_replace('/[\s.\-]+/', '', $raw); // "0901 234 567" => "0901234567"
        }
        $v = Import::cell($f, $raw);
        if ($f['type'] === 'select' && !in_array($v, $f['options'], true)) {
            return ['', $f['label'] . ' "' . mb_substr($raw, 0, 20) . '" không có trong lựa chọn (' . implode(', ', $f['options']) . ')'];
        }
        if ($f['type'] === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
            return ['', 'Email "' . mb_substr($raw, 0, 40) . '" không hợp lệ'];
        }
        return Records::parse($f, $v) === null ? ['', $f['label'] . ' "' . mb_substr($raw, 0, 30) . '" không hợp lệ'] : [$v, null];
    }

    /**
     * Lưu thay đổi hồ sơ: [id nhân viên => [trường => giá trị thô]]. Ô trống = giữ nguyên.
     * @return array{saved:int,people:int,errors:list<string>}
     */
    public static function fill(array $rows, string $why): array
    {
        $staff = self::staff();
        $res = ['saved' => 0, 'people' => 0, 'errors' => []];
        foreach ($rows as $id => $cells) {
            $e = $staff[(int) $id] ?? null;
            if (!$e || !is_array($cells)) {
                continue;
            }
            $n = 0;
            foreach (self::FIELDS as $k) {
                [$v, $err] = self::clean($k, is_string($cells[$k] ?? null) ? $cells[$k] : '');
                if ($err === null && $v !== '' && $v !== (string) ($e[$k] ?? '')) {
                    $err = Records::setField('employees', (int) $id, $k, $v, $why);
                    $n += $err === null ? 1 : 0;
                }
                if ($err !== null) {
                    $res['errors'][] = $e['name'] . ': ' . $err;
                }
            }
            $res['saved'] += $n;
            $res['people'] += $n ? 1 : 0;
        }
        return $res;
    }

    /** Nhân viên tự điền: ngày sinh / giới tính chỉ khi còn trống, sau đó quản lý mới sửa. */
    public static function fillMine(string $username, array $in): array
    {
        $e = self::mine($username) ?? throw new CultureError('Tài khoản của bạn chưa gắn với hồ sơ nhân viên. Nhờ quản lý gắn giúp.');
        $can = ['phone', 'hometown', 'hobby', 'shirt_size'];
        foreach (['birthday', 'gender'] as $k) {
            if ((string) $e[$k] === '') {
                $can[] = $k;
            }
        }
        return self::fill([(int) $e['id'] => array_intersect_key($in, array_flip($can))], 'tự điền');
    }

    /**
     * Đọc danh sách dán vào. Có dòng tiêu đề (Mã / Họ tên / Ngày sinh...) thì khớp cột; không có thì mỗi dòng "Tên - ngày sinh - SĐT".
     * Khớp nhân viên theo mã, rồi theo họ tên (không phân biệt dấu, hoa thường).
     * @return array{rows:array<int,array<string,string>>,changes:list<array{id:int,name:string,label:string,old:string,new:string}>,errors:list<string>}
     */
    public static function read(string $text): array
    {
        $staff = self::staff();
        $norm = static fn (string $s): string => trim((string) preg_replace('/\s+/', ' ', Search::fold($s)));
        $byCode = $byName = [];
        foreach ($staff as $id => $e) {
            if ((string) $e['code'] !== '') {
                $byCode[mb_strtoupper((string) $e['code'])] = $id;
            }
            $byName[$norm((string) $e['name'])][] = $id;
        }
        $def = Records::def('employees');
        $res = ['rows' => [], 'changes' => [], 'errors' => []];
        $in = []; // [số dòng, mã, tên, ô]
        $table = Import::parse($text);
        $map = Import::map($def, $table[0] ?? []);
        if (array_intersect(['code', 'name'], $map) && count($map) > 1) {
            foreach (array_slice($table, 1) as $i => $r) {
                $c = [];
                foreach ($map as $x => $k) {
                    $c[$k] = trim((string) ($r[$x] ?? ''));
                }
                $in[] = [$i + 2, $c['code'] ?? '', $c['name'] ?? '', $c];
            }
        } else {
            foreach (preg_split('/\R/u', trim($text)) ?: [] as $i => $l) {
                if (trim($l) === '') {
                    continue;
                }
                $c = [];
                $code = '';
                $rest = (string) preg_replace_callback('/\bKA\d{3}\b/iu', static function ($m) use (&$code) { $code = $m[0]; return ' '; }, $l, 1);
                $rest = (string) preg_replace_callback('#(?<!\d)(\d{1,2}[/.\-]\d{1,2}[/.\-]\d{2,4}|\d{4}-\d{1,2}-\d{1,2})(?!\d)#', static function ($m) use (&$c) { $c['birthday'] = $m[0]; return ' | '; }, $rest, 1);
                $rest = (string) preg_replace_callback('/(?<!\d)(?:\+84|0)\d(?:[ .]?\d){7,9}(?!\d)/', static function ($m) use (&$c) { $c['phone'] = $m[0]; return ' | '; }, $rest, 1);
                $rest = (string) preg_replace('/^\s*(?:\d{1,3}[.)\/:-]|[-•*+])\s*/u', '', $rest);
                $clip = static fn (string $s): string => (string) preg_replace('/^[\s\-–]+|[\s\-–]+$/u', '', $s);
                $name = $clip(preg_split('/[|:;,\t(–]|\s-\s|\s-$/u', $clip($rest), 2)[0] ?? '');
                if (!isset($byName[$norm($name)])) { // "Nguyễn Văn A sinh ngày 12/05/1998"
                    $name = $clip((string) preg_replace('/\s+(?:ngày sinh|sinh ngày|sinh nhật|sinh|sn)\s*$/iu', '', $name));
                }
                $in[] = [$i + 1, $code, $name, $c];
            }
        }
        foreach ($in as [$line, $code, $name, $c]) {
            $ids = $code !== '' && isset($byCode[mb_strtoupper($code)]) ? [$byCode[mb_strtoupper($code)]] : ($byName[$norm($name)] ?? []);
            if (count($ids) !== 1) {
                $res['errors'][] = 'Dòng ' . $line . ': ' . ($ids ? 'có ' . count($ids) . ' người tên "' . $name . '", thêm mã nhân viên để phân biệt' : 'không tìm thấy nhân viên "' . mb_substr($name !== '' ? $name : $code, 0, 60) . '" trong CRM');
                continue;
            }
            $id = $ids[0];
            $got = false;
            foreach (self::FIELDS as $k) {
                if (($c[$k] ?? '') === '') {
                    continue;
                }
                $got = true;
                [$v, $err] = self::clean($k, $c[$k]);
                if ($err !== null) {
                    $res['errors'][] = 'Dòng ' . $line . ' (' . $staff[$id]['name'] . '): ' . $err;
                } elseif ($v !== (string) ($staff[$id][$k] ?? '')) {
                    $res['rows'][$id][$k] = $v;
                    $res['changes'][] = ['id' => $id, 'name' => (string) $staff[$id]['name'], 'label' => (string) $def['fields'][$k]['label'], 'old' => self::show($k, (string) ($staff[$id][$k] ?? '')), 'new' => self::show($k, $v)];
                }
            }
            if (!$got) {
                $res['errors'][] = 'Dòng ' . $line . ' (' . $staff[$id]['name'] . '): không thấy thông tin nào để cập nhật (ngày sinh cần đủ ngày/tháng/năm)';
            }
        }
        return $res;
    }

    private static function show(string $field, string $v): string
    {
        return $v !== '' && in_array($field, ['birthday', 'start_date'], true) ? date('d/m/Y', strtotime($v)) : $v;
    }

    // ------------------------------------------------------------------ Tự động

    /**
     * Sáng 8–12h: chào thành viên mới đúng ngày vào làm, chúc ngày lễ / ngày của công ty, nhắc quản trị trước 7 ngày để chuẩn bị.
     * Mỗi tin 1 lần (ka_settings culture_sent). Sinh nhật do Birthdays, kỷ niệm do StaffDates gửi.
     * @return list<string>
     */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        if ((int) date('G', $now) < 8 || (int) date('G', $now) >= 12) {
            return [];
        }
        $sent = json_decode((string) Settings::get('culture_sent', ''), true);
        $sent = is_array($sent) ? $sent : [];
        $before = $sent;
        $today = date('Y-m-d', $now);
        $users = Records::query('SELECT username, level FROM users WHERE active = 1');
        $link = url('van-hoa');
        $out = [];
        foreach (self::moments(0, 0, $now) as $m) {
            $k = 'moi' . $m['emp']['id'];
            if ($m['type'] !== 'moi' || $m['in'] !== 0 || isset($sent[$k])) {
                continue;
            }
            $sent[$k] = $today;
            $e = $m['emp'];
            $msg = 'Hôm nay ' . $e['name'] . ($e['position'] ? ' (' . $e['position'] . ($e['department'] ? ', ' . $e['department'] : '') . ')' : '') . ' gia nhập KING ALAN. Gửi lời chào mừng nhé!';
            foreach ($users as $u) {
                Notify::send((string) $u['username'], 'users', $u['username'] === $e['username'] ? 'Chào mừng ' . $e['name'] . ' gia nhập KING ALAN! Chúc bạn có những ngày đầu thật vui.' : $msg, $link);
            }
            $out[] = $msg;
        }
        if (self::conf()['holidays']) {
            $gender = array_column(array_filter(self::staff(), static fn ($e) => (string) $e['username'] !== ''), 'gender', 'username');
            foreach (self::holidays(7, $now) as $h) {
                $k = ($h['in'] === 0 ? 'le|' : 'truoc|') . $h['key'];
                if (isset($sent[$k]) || ($h['in'] === 0 && $h['greet'] === '')) {
                    continue;
                }
                $sent[$k] = $today;
                foreach ($users as $u) {
                    if ($h['in'] === 0 && ($h['only'] === '' || ($gender[$u['username']] ?? '') === $h['only'])) {
                        Notify::send((string) $u['username'], 'gift', $h['greet'], $link);
                    } elseif ($h['in'] > 0 && $u['level'] === 'admin') {
                        Notify::send((string) $u['username'], 'calendar', 'Còn ' . $h['in'] . ' ngày tới ' . $h['name'] . ' (' . date('d/m', strtotime($h['date'])) . '). Chuẩn bị quà, lời chúc hoặc lịch nghỉ nếu cần.', $link . '#lich');
                    }
                }
                $out[] = $h['in'] === 0 ? 'Chúc ngày ' . $h['name'] : 'Nhắc trước ngày ' . $h['name'];
            }
        }
        if ($sent !== $before) {
            Settings::set('culture_sent', json_encode(array_filter($sent, static fn ($d) => (string) $d >= date('Y-m-d', strtotime('-400 day', $now))), JSON_UNESCAPED_UNICODE));
        }
        return $out;
    }
}

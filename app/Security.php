<?php
declare(strict_types=1);

/**
 * Trung tâm bảo mật (?p=bao-mat):
 *  1) Thiết bị đăng nhập: đúng tài khoản + mật khẩu là vào được từ mọi máy (chủ quyết 29/12/2026); máy bị quản trị Chặn thì không vào được, Gỡ thì bị đăng xuất.
 *     Tuỳ chọn (mặc định TẮT): máy lạ phải chờ quản trị bấm "Cho phép".
 *  2) Kho tài khoản sàn / kênh live: mật khẩu mã hoá AES-256-GCM, khoá chỉ nằm trên server (VAULT_KEY trong .env
 *     hoặc storage/vault.key, không có trong git). Xem mật khẩu phải nhập lại mật khẩu CRM; nhân viên phải xin quyền và được duyệt.
 *     Mỗi lần xem đều ghi nhật ký và báo cho quản trị.
 *  3) Cảnh báo: thiết bị lạ, sai mật khẩu nhiều lần, xem mật khẩu, live TikTok ngoài lịch Phòng Live, cảnh báo sàn ghi tay.
 * CRM KHÔNG chặn được đăng nhập trực tiếp trên TikTok / Shopee: phần đó phải bật trên sàn (2FA, xoá thiết bị lạ), xem checklist trên trang.
 */
final class Security
{
    public const COOKIE = 'ka_dev';
    public const PLATFORMS = ['TikTok Shop', 'Kênh TikTok (live)', 'Shopee', 'Facebook', 'Email', 'Ngân hàng / ví', 'Khác'];
    public const KINDS = [
        'thiet-bi-moi' => 'Thiết bị lạ đăng nhập CRM', 'thiet-bi-chan' => 'Thiết bị bị chặn thử vào', 'sai-mat-khau' => 'Sai mật khẩu nhiều lần', 'dat-lai-mk' => 'Đặt lại mật khẩu trên máy chủ',
        'xem-mat-khau' => 'Xem mật khẩu tài khoản', 'live-ngoai-lich' => 'Live ngoài lịch', 'canh-bao-san' => 'Cảnh báo từ sàn', 'cau-hinh' => 'Đổi cài đặt bảo mật', 'khuon-mat' => 'Mở CRM bằng khuôn mặt',
    ];
    private const PENDING_TTL = 1800;

    private static bool $made = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!$pdo) {
            throw new RuntimeException('Chưa kết nối được cơ sở dữ liệu.');
        }
        if (!self::$made) {
            $o = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_devices (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, token_hash CHAR(64) NOT NULL,
                status VARCHAR(10) NOT NULL DEFAULT 'pending', label VARCHAR(120) NOT NULL DEFAULT '', ua VARCHAR(400) NOT NULL DEFAULT '', ip VARCHAR(64) NOT NULL DEFAULT '',
                first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                decided_by VARCHAR(64) NULL, decided_at DATETIME NULL, note VARCHAR(300) NOT NULL DEFAULT '',
                UNIQUE KEY ut (username, token_hash), KEY st (status)) $o");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_security_events (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(30) NOT NULL, level VARCHAR(10) NOT NULL DEFAULT 'vua',
                username VARCHAR(64) NOT NULL DEFAULT '', title VARCHAR(300) NOT NULL, detail TEXT NULL, ref VARCHAR(100) NULL, ip VARCHAR(64) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, resolved_by VARCHAR(64) NULL, resolved_at DATETIME NULL, resolved_note VARCHAR(300) NOT NULL DEFAULT '',
                UNIQUE KEY rf (ref), KEY kc (kind, created_at), KEY rs (resolved_at)) $o");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_vault (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, platform VARCHAR(40) NOT NULL, label VARCHAR(160) NOT NULL, login VARCHAR(200) NOT NULL DEFAULT '',
                secret TEXT NULL, extra TEXT NULL, twofa VARCHAR(200) NOT NULL DEFAULT '', link VARCHAR(300) NOT NULL DEFAULT '', assignee VARCHAR(64) NOT NULL DEFAULT '',
                note TEXT NULL, pw_changed_at DATE NULL, checked_at DATE NULL, created_by VARCHAR(64) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL) $o");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_vault_access (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, vault_id INT UNSIGNED NOT NULL, username VARCHAR(64) NOT NULL, reason VARCHAR(300) NOT NULL DEFAULT '',
                status VARCHAR(10) NOT NULL DEFAULT 'cho', decided_by VARCHAR(64) NULL, decided_at DATETIME NULL, expires_at INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY vu (vault_id, username)) $o");
            self::$made = true;
        }
        return $pdo;
    }

    public static function q(string $sql, array $p = []): array
    {
        $st = self::db()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function x(string $sql, array $p = []): int
    {
        $st = self::db()->prepare($sql);
        $st->execute($p);
        return $st->rowCount();
    }

    public static function ip(): string
    {
        return mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
    }

    // ================= Thiết bị =================

    /** Máy lạ phải chờ quản trị duyệt? Mặc định TẮT; quản trị bật trên trang Bảo mật (khoá cũ 'device_guard' không còn dùng). */
    public static function guardOn(): bool
    {
        return Records::ready() && Settings::get('device_confirm') === '1';
    }

    /** Mã thiết bị (cookie ngẫu nhiên 400 ngày, chỉ lưu dạng băm trong DB). */
    private static function token(): string
    {
        $t = (string) ($_COOKIE[self::COOKIE] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $t)) {
            $t = bin2hex(random_bytes(32));
            $_COOKIE[self::COOKIE] = $t;
            if (!headers_sent()) {
                $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
                setcookie(self::COOKIE, $t, ['expires' => time() + 400 * 86400, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
            }
        }
        return $t;
    }

    private static function hash(): string
    {
        return hash('sha256', self::token());
    }

    /** Mã băm của máy đang dùng (gắn thông báo đẩy với đúng thiết bị). */
    public static function deviceHash(): string
    {
        return self::hash();
    }

    /** "iPhone · Safari", "Windows · Chrome"... từ User-Agent. */
    public static function label(string $ua): string
    {
        $os = match (true) {
            (bool) preg_match('/iPhone/i', $ua) => 'iPhone', (bool) preg_match('/iPad/i', $ua) => 'iPad', (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/Windows/i', $ua) => 'Windows', (bool) preg_match('/Macintosh|Mac OS/i', $ua) => 'Mac', (bool) preg_match('/Linux/i', $ua) => 'Linux', default => 'Thiết bị khác',
        };
        $br = match (true) {
            (bool) preg_match('/Zalo/i', $ua) => 'Zalo', (bool) preg_match('/FBAN|FBAV/i', $ua) => 'Facebook', (bool) preg_match('/coc_coc|CocCoc/i', $ua) => 'Cốc Cốc',
            (bool) preg_match('/Edg\//i', $ua) => 'Edge', (bool) preg_match('/OPR\//i', $ua) => 'Opera', (bool) preg_match('/Firefox/i', $ua) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/i', $ua) => 'Chrome', (bool) preg_match('/Safari/i', $ua) => 'Safari', default => 'trình duyệt khác',
        };
        return $os . ' · ' . $br;
    }

    private static function ua(): string
    {
        return mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400);
    }

    public static function device(int $id): ?array
    {
        return self::q('SELECT * FROM ka_devices WHERE id = ?', [$id])[0] ?? null;
    }

    private static function myDevice(string $username): ?array
    {
        return self::q('SELECT * FROM ka_devices WHERE username = ? AND token_hash = ?', [$username, self::hash()])[0] ?? null;
    }

    /** Tin cậy thiết bị đang dùng (tạo tài khoản lần đầu, kích hoạt qua link mời, phiên có sẵn, quản trị tự xác nhận bằng khoá). */
    public static function trustCurrent(string $username, string $note): void
    {
        try {
            $h = self::hash();
            self::x("INSERT INTO ka_devices (username, token_hash, status, label, ua, ip, decided_by, decided_at, note) VALUES (?, ?, 'trusted', ?, ?, ?, 'he-thong', NOW(), ?)
                ON DUPLICATE KEY UPDATE status = 'trusted', decided_by = IF(status = 'trusted', decided_by, 'he-thong'), decided_at = IF(status = 'trusted', decided_at, NOW()), last_seen = NOW(), ip = VALUES(ip)",
                [$username, $h, self::label(self::ua()), self::ua(), self::ip(), mb_substr($note, 0, 300)]);
        } catch (Throwable) {
        }
    }

    /**
     * Gọi khi đúng mật khẩu, trước khi cho vào. Trả về ['ok'] / ['pending', id] / ['blocked', id].
     * DB lỗi => cho vào (không khoá mọi người ngoài vì sự cố CSDL), nhưng không tạo phiên bỏ qua kiểm soát về sau.
     */
    public static function checkLogin(string $username, string $name): array
    {
        try {
            $d = self::myDevice($username);
            if ($d && $d['status'] === 'trusted') {
                self::x('UPDATE ka_devices SET last_seen = NOW(), ip = ? WHERE id = ?', [self::ip(), $d['id']]);
                return ['ok', (int) $d['id']];
            }
            if ($d && $d['status'] === 'blocked') {
                self::event('thiet-bi-chan', 'cao', $username, 'Thiết bị đã bị chặn thử đăng nhập lại: ' . $name . ' (' . $d['label'] . ', IP ' . self::ip() . ')', '', 'chan-' . $d['id'] . '-' . date('YmdH'));
                return ['blocked', (int) $d['id']];
            }
            if (!self::guardOn()) { // đúng tài khoản + mật khẩu là vào; chỉ ghi lại máy mới để tra cứu
                self::trustCurrent($username, '');
                self::event('thiet-bi-moi', 'thap', $username, 'Đăng nhập CRM từ máy mới: ' . $name . ' (' . $username . ') từ ' . self::label(self::ua()) . ', IP ' . self::ip(), self::ua());
                return ['ok', 0];
            }
            if ($d) {
                self::x('UPDATE ka_devices SET last_seen = NOW(), ip = ? WHERE id = ?', [self::ip(), $d['id']]);
                return ['pending', (int) $d['id']];
            }
            // Lần đầu bật tính năng: chưa quản trị nào có máy đã tin cậy => máy quản trị đăng nhập đầu tiên được tin cậy (tránh tự khoá mình ngoài)
            $admins = self::admins();
            $isAdmin = in_array($username, $admins, true) || (!$admins && Auth::configured());
            if ($isAdmin && !(int) (self::q("SELECT COUNT(*) c FROM ka_devices WHERE status = 'trusted'" . ($admins ? ' AND username IN (' . implode(',', array_fill(0, count($admins), '?')) . ')' : ''), $admins)[0]['c'] ?? 0)) {
                self::trustCurrent($username, 'Máy quản trị đầu tiên khi bật xác nhận thiết bị');
                self::event('thiet-bi-moi', 'vua', $username, 'Máy quản trị đầu tiên được tự tin cậy: ' . self::label(self::ua()) . ', IP ' . self::ip());
                return ['ok', 0];
            }
            $label = self::label(self::ua());
            self::x('INSERT INTO ka_devices (username, token_hash, status, label, ua, ip) VALUES (?, ?, \'pending\', ?, ?, ?)', [$username, self::hash(), $label, self::ua(), self::ip()]);
            $id = (int) self::db()->lastInsertId();
            $msg = 'Máy lạ đăng nhập CRM: ' . $name . ' (' . $username . ') từ ' . $label . ', IP ' . self::ip() . ' lúc ' . date('H:i d/m') . '. Cần xác nhận mới vào được.';
            self::event('thiet-bi-moi', 'cao', $username, $msg, self::ua(), 'dev-' . $id);
            self::notifyAdmins('shield', $msg, url('bao-mat', ['tab' => 'thiet-bi']), $username);
            return ['pending', $id];
        } catch (Throwable) {
            return ['ok', 0];
        }
    }

    /** Mỗi lượt sau khi đã đăng nhập: thiết bị bị chặn / bị xoá => đăng xuất ngay. Phiên cũ (trước khi có tính năng) => tin cậy thiết bị đó. */
    public static function enforce(array $user): bool
    {
        if (PHP_SAPI === 'cli') { // bin/page-check.php, không phải trình duyệt
            return true;
        }
        try {
            if (!Records::ready()) {
                return true;
            }
            $u = (string) $user['username'];
            if (empty($_SESSION['_dev'])) {
                self::trustCurrent($u, 'Phiên đăng nhập có sẵn lúc bật xác nhận thiết bị');
                $_SESSION['_dev'] = 1;
                return true;
            }
            $d = self::myDevice($u);
            if (!$d || $d['status'] !== 'trusted') {
                return false;
            }
            if (time() - (int) ($_SESSION['_dev_seen'] ?? 0) > 300) {
                self::x('UPDATE ka_devices SET last_seen = NOW(), ip = ? WHERE id = ?', [self::ip(), $d['id']]);
                $_SESSION['_dev_seen'] = time();
            }
            return true;
        } catch (Throwable) {
            return true;
        }
    }

    /** Lưu người đang chờ xác nhận thiết bị vào phiên (chưa đăng nhập). */
    public static function setPending(string $username, string $name, string $role, int $devId): void
    {
        session_regenerate_id(true);
        $_SESSION['_pending'] = ['u' => $username, 'name' => $name, 'role' => $role, 'dev' => $devId, 'at' => time()];
    }

    public static function pending(): ?array
    {
        $p = $_SESSION['_pending'] ?? null;
        if (!$p || time() - (int) $p['at'] > self::PENDING_TTL) {
            unset($_SESSION['_pending']);
            return null;
        }
        return $p;
    }

    /** Trạng thái thiết bị của người đang chờ: trusted => đăng nhập luôn. */
    public static function pollPending(): string
    {
        $p = self::pending();
        if (!$p) {
            return 'het-han';
        }
        $d = self::device((int) $p['dev']);
        if (!$d || $d['username'] !== $p['u'] || $d['token_hash'] !== self::hash()) {
            unset($_SESSION['_pending']);
            return 'het-han';
        }
        if ($d['status'] === 'pending' && !self::guardOn()) { // vừa tắt duyệt máy lạ => người đang chờ vào luôn
            self::trustCurrent($p['u'], '');
            $d['status'] = 'trusted';
        }
        if ($d['status'] === 'trusted') {
            unset($_SESSION['_pending']);
            Auth::loginAs($p['u'], $p['name'], $p['role']);
            return 'ok';
        }
        if ($d['status'] === 'blocked') {
            unset($_SESSION['_pending']);
            return 'chan';
        }
        return 'cho';
    }

    /** Quản trị tự xác nhận máy mới bằng khoá dự phòng (DB_PASSWORD hoặc SECURITY_RECOVERY_KEY trong .env) khi không còn máy nào đã tin cậy. */
    public static function selfApprove(string $key): bool
    {
        $p = self::pending();
        $row = $p ? Users::find($p['u']) : null;
        $isAdmin = $row ? ($row['level'] ?? '') === 'admin' : ($p && Auth::configured() && mb_strtolower((string) env('KA_ADMIN_USER')) === mb_strtolower($p['u']));
        $expect = (string) (env('SECURITY_RECOVERY_KEY') ?? env('DB_PASSWORD', ''));
        if (!$p || !$isAdmin || $expect === '' || !hash_equals($expect, $key)) {
            if ($p) {
                self::event('thiet-bi-moi', 'cao', $p['u'], 'Nhập sai khoá dự phòng khi tự xác nhận thiết bị (IP ' . self::ip() . ')', '', null);
            }
            return false;
        }
        self::x("UPDATE ka_devices SET status = 'trusted', decided_by = ?, decided_at = NOW(), note = 'Tự xác nhận bằng khoá dự phòng' WHERE id = ?", [$p['u'], $p['dev']]);
        self::event('thiet-bi-moi', 'cao', $p['u'], 'Quản trị ' . $p['u'] . ' tự xác nhận thiết bị mới bằng khoá dự phòng (IP ' . self::ip() . ')', '', null);
        self::notifyAdmins('shield', 'Tài khoản ' . $p['u'] . ' vừa tự xác nhận một thiết bị mới bằng khoá dự phòng. Nếu không phải bạn, chặn ngay.', url('bao-mat', ['tab' => 'thiet-bi']), $p['u']);
        return true;
    }

    public static function devices(?string $username = null): array
    {
        return self::q('SELECT * FROM ka_devices' . ($username !== null ? ' WHERE username = ?' : '') . " ORDER BY FIELD(status, 'pending', 'trusted', 'blocked'), last_seen DESC LIMIT 500", $username !== null ? [$username] : []);
    }

    /** Quản trị duyệt / chặn / xoá thiết bị. */
    public static function decide(int $id, string $op): string
    {
        $d = self::device($id);
        if (!$d) {
            throw new RuntimeException('Không tìm thấy thiết bị.');
        }
        $me = Perm::me()['username'];
        if ($op === 'xoa') {
            WebPush::forget((string) $d['username'], (string) $d['token_hash']);
            Passkey::forget((string) $d['username'], (string) $d['token_hash']);
            self::x('DELETE FROM ka_devices WHERE id = ?', [$id]);
            Records::log('delete', 'devices', $id, 'Xoá thiết bị ' . $d['label'] . ' của ' . $d['username']);
            return 'Đã gỡ thiết bị. Máy đó (nếu đang đăng nhập) bị đăng xuất' . (self::guardOn() ? ', lần sau phải được xác nhận lại.' : ', muốn vào lại phải nhập đúng mật khẩu.');
        }
        $st = $op === 'cho-phep' ? 'trusted' : 'blocked';
        if ($st === 'blocked' && $d['username'] === $me && $d['token_hash'] === self::hash()) {
            throw new RuntimeException('Không thể chặn chính máy bạn đang dùng.');
        }
        if ($st === 'blocked') { // máy bị chặn => ngừng gửi thông báo tới máy đó
            WebPush::forget((string) $d['username'], (string) $d['token_hash']);
            Passkey::forget((string) $d['username'], (string) $d['token_hash']);
        }
        self::x('UPDATE ka_devices SET status = ?, decided_by = ?, decided_at = NOW() WHERE id = ?', [$st, $me, $id]);
        self::x('UPDATE ka_security_events SET resolved_by = ?, resolved_at = NOW(), resolved_note = ? WHERE ref = ? AND resolved_at IS NULL', [$me, $st === 'trusted' ? 'Đã cho phép' : 'Đã chặn', 'dev-' . $id]);
        Records::log('update', 'devices', $id, ($st === 'trusted' ? 'Cho phép' : 'Chặn') . ' thiết bị ' . $d['label'] . ' của ' . $d['username']);
        if ($st === 'trusted') {
            Notify::send($d['username'], 'shield', 'Thiết bị ' . $d['label'] . ' của bạn đã được cho phép đăng nhập.', url());
        }
        return $st === 'trusted' ? 'Đã cho phép thiết bị, người dùng vào được ngay.' : 'Đã chặn thiết bị. Máy đó bị đăng xuất và không vào lại được.';
    }

    // ================= Cảnh báo =================

    /** Ghi cảnh báo (ref trùng => bỏ qua, chống báo lặp). */
    public static function event(string $kind, string $level, string $username, string $title, string $detail = '', ?string $ref = null): bool
    {
        try {
            return self::x('INSERT IGNORE INTO ka_security_events (kind, level, username, title, detail, ref, ip) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$kind, $level, $username, mb_substr($title, 0, 300), $detail, $ref, PHP_SAPI === 'cli' ? '' : self::ip()]) > 0;
        } catch (Throwable) {
            return false;
        }
    }

    public static function admins(): array
    {
        return array_values(array_map(static fn ($u) => $u['username'], array_filter(Users::all(true), static fn ($u) => ($u['level'] ?? '') === 'admin')));
    }

    public static function notifyAdmins(string $icon, string $body, string $link, string $except = ''): void
    {
        foreach (self::admins() as $a) {
            if ($a !== $except || count(self::admins()) === 1) {
                Notify::send($a, $icon, $body, $link);
            }
        }
    }

    /** Sai mật khẩu: ghi lại theo tên đăng nhập (không phụ thuộc cookie), 5 lần / 15 phút => cảnh báo cao + báo quản trị. */
    public static function loginFailed(string $username): void
    {
        $username = mb_strtolower(mb_substr(trim($username), 0, 64));
        if ($username === '' || !Records::ready()) {
            return;
        }
        try {
            $known = Users::find($username) !== null;
            self::event('sai-mat-khau', 'thap', $username, 'Sai mật khẩu' . ($known ? '' : ' (tên đăng nhập không tồn tại)') . ' từ ' . self::label(self::ua()) . ', IP ' . self::ip());
            $n = (int) (self::q("SELECT COUNT(*) c FROM ka_security_events WHERE kind = 'sai-mat-khau' AND username = ? AND level = 'thap' AND created_at >= NOW() - INTERVAL 15 MINUTE", [$username])[0]['c'] ?? 0);
            if ($known && $n >= 5) {
                $msg = 'Tài khoản ' . $username . ' bị nhập sai mật khẩu ' . $n . ' lần trong 15 phút (IP gần nhất ' . self::ip() . '). Có thể ai đó đang dò mật khẩu.';
                if (self::event('sai-mat-khau', 'cao', $username, $msg, '', 'sai5-' . $username . '-' . floor(time() / 900))) {
                    self::notifyAdmins('shield', $msg, url('bao-mat', ['tab' => 'canh-bao']));
                }
            }
        } catch (Throwable) {
        }
    }

    public static function events(array $f, int $page = 1, int $per = 30): array
    {
        $w = ['1=1'];
        $p = [];
        if (!empty($f['kind']) && isset(self::KINDS[$f['kind']])) {
            $w[] = 'kind = ?';
            $p[] = $f['kind'];
        }
        if (($f['st'] ?? '') === 'mo') {
            $w[] = 'resolved_at IS NULL';
        } elseif (($f['st'] ?? '') === 'xong') {
            $w[] = 'resolved_at IS NOT NULL';
        }
        if (($f['level'] ?? '') !== '' && in_array($f['level'], ['cao', 'vua', 'thap'], true)) {
            $w[] = 'level = ?';
            $p[] = $f['level'];
        }
        if (($f['q'] ?? '') !== '') {
            $w[] = '(title LIKE ? OR username LIKE ?)';
            $p[] = '%' . $f['q'] . '%';
            $p[] = '%' . $f['q'] . '%';
        }
        $where = implode(' AND ', $w);
        $total = (int) (self::q("SELECT COUNT(*) c FROM ka_security_events WHERE $where", $p)[0]['c'] ?? 0);
        $rows = self::q("SELECT * FROM ka_security_events WHERE $where ORDER BY (resolved_at IS NULL AND level = 'cao') DESC, id DESC LIMIT " . (int) $per . ' OFFSET ' . (int) (($page - 1) * $per), $p);
        return [$rows, $total];
    }

    public static function resolve(int $id, string $note): void
    {
        self::x('UPDATE ka_security_events SET resolved_by = ?, resolved_at = NOW(), resolved_note = ? WHERE id = ? AND resolved_at IS NULL', [Perm::me()['username'], mb_substr($note, 0, 300), $id]);
        Records::log('update', 'security_events', $id, 'Đánh dấu đã xử lý cảnh báo bảo mật' . ($note !== '' ? ': ' . $note : ''));
    }

    /** Quản trị ghi tay cảnh báo nhận từ sàn (email / thông báo "đăng nhập mới" của TikTok, Shopee...). */
    public static function report(string $platform, string $title, string $detail): int
    {
        $t = '[' . $platform . '] ' . $title;
        self::event('canh-bao-san', 'cao', Perm::me()['username'], $t, $detail);
        $id = (int) self::db()->lastInsertId();
        Records::log('create', 'security_events', $id, 'Ghi cảnh báo từ sàn: ' . $t);
        self::notifyAdmins('shield', 'Cảnh báo bảo mật từ sàn: ' . $t, url('bao-mat', ['tab' => 'canh-bao']), Perm::me()['username']);
        return $id;
    }

    /** Số việc cần quản trị xử lý ngay (thanh đỏ trên mọi trang). */
    public static function urgent(): array
    {
        try {
            if (!Records::ready() || !Perm::isAdmin()) {
                return [0, 0, 0];
            }
            $r = self::q("SELECT (SELECT COUNT(*) FROM ka_devices WHERE status = 'pending' AND last_seen >= NOW() - INTERVAL 1 DAY) d,
                (SELECT COUNT(*) FROM ka_security_events WHERE level = 'cao' AND resolved_at IS NULL AND kind <> 'thiet-bi-moi') e,
                (SELECT COUNT(*) FROM ka_vault_access WHERE status = 'cho') a")[0];
            return [self::guardOn() ? (int) $r['d'] : 0, (int) $r['e'], (int) $r['a']];
        } catch (Throwable) {
            return [0, 0, 0];
        }
    }

    public static function banner(): string
    {
        [$d, $e, $a] = self::urgent();
        if (!$d && !$e && !$a) {
            return '';
        }
        $parts = [];
        if ($d) {
            $parts[] = '<a href="' . e(url('bao-mat', ['tab' => 'thiet-bi'])) . '"><b>' . $d . '</b> máy lạ đang chờ xác nhận đăng nhập</a>';
        }
        if ($e) {
            $parts[] = '<a href="' . e(url('bao-mat', ['tab' => 'canh-bao', 'st' => 'mo', 'level' => 'cao'])) . '"><b>' . $e . '</b> cảnh báo bảo mật chưa xử lý</a>';
        }
        if ($a) {
            $parts[] = '<a href="' . e(url('bao-mat', ['tab' => 'kho'])) . '"><b>' . $a . '</b> yêu cầu xem mật khẩu chờ duyệt</a>';
        }
        return '<div class="sec-banner" role="alert">' . icon('shield', 'ico sm') . ' ' . implode(' · ', $parts) . '</div>';
    }

    // ================= Kho tài khoản (mã hoá) =================

    /** Khoá 32 byte: VAULT_KEY (base64) trong .env, nếu không có thì storage/vault.key (tạo lần đầu, quyền 0600, không có trong git). */
    public static function key(): string
    {
        $env = (string) env('VAULT_KEY', '');
        if ($env !== '') {
            $k = base64_decode($env, true);
            if ($k === false || strlen($k) !== 32) {
                throw new RuntimeException('VAULT_KEY trong .env không hợp lệ (cần 32 byte dạng base64).');
            }
            return $k;
        }
        $file = BASE_PATH . '/storage/vault.key';
        if (!is_file($file)) {
            @mkdir(dirname($file), 0775, true);
            $k = random_bytes(32);
            if (@file_put_contents($file, base64_encode($k) . "\n", LOCK_EX) === false) {
                throw new RuntimeException('Không tạo được khoá mã hoá (thư mục storage/ không cho ghi).');
            }
            @chmod($file, 0600);
            return $k;
        }
        if (!is_readable($file)) {
            throw new RuntimeException('Tài khoản đang chạy không được đọc tệp khoá storage/vault.key.');
        }
        $k = base64_decode(trim((string) file_get_contents($file)), true);
        if ($k === false || strlen($k) !== 32) {
            throw new RuntimeException('Tệp khoá storage/vault.key bị hỏng.');
        }
        return $k;
    }

    /** Dấu nhận diện khoá (không lộ khoá) để biết server đang dùng đúng khoá cũ. */
    public static function keyId(): string
    {
        try {
            return strtoupper(substr(hash('sha256', 'ka-vault|' . self::key()), 0, 12));
        } catch (Throwable) {
            return '';
        }
    }

    public static function enc(string $plain): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, 'ka-vault-v1');
        if ($ct === false) {
            throw new RuntimeException('Mã hoá thất bại.');
        }
        return 'v1:' . base64_encode($iv . $tag . $ct);
    }

    public static function dec(?string $blob): string
    {
        if ($blob === null || $blob === '') {
            return '';
        }
        $raw = str_starts_with($blob, 'v1:') ? base64_decode(substr($blob, 3), true) : false;
        $pt = $raw !== false && strlen($raw) > 28 ? openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'ka-vault-v1') : false;
        if ($pt === false) {
            throw new RuntimeException('Không giải mã được (khoá mã hoá trên server đã đổi hoặc dữ liệu hỏng).');
        }
        return $pt;
    }

    public static function vault(?int $id = null): array
    {
        $rows = self::q('SELECT id, platform, label, login, twofa, link, assignee, note, pw_changed_at, checked_at, created_by, created_at, updated_at, secret IS NOT NULL AND secret <> \'\' has_secret, extra IS NOT NULL AND extra <> \'\' has_extra
            FROM ka_vault WHERE deleted_at IS NULL' . ($id ? ' AND id = ' . (int) $id : '') . ' ORDER BY platform, label');
        if (!Perm::isAdmin()) {
            $me = Perm::me()['username'];
            $rows = array_values(array_filter($rows, static fn ($r) => $r['assignee'] === $me));
        }
        return $rows;
    }

    /** Cảnh báo cho từng tài khoản: chưa bật 2FA, mật khẩu cũ, lâu chưa kiểm tra thiết bị đăng nhập trên sàn. */
    public static function risks(array $r): array
    {
        $x = [];
        if (trim((string) $r['twofa']) === '' || preg_match('/^(không|chưa|khong|chua|no)/iu', trim((string) $r['twofa']))) {
            $x[] = 'Chưa bật xác minh 2 bước';
        }
        if (!$r['pw_changed_at'] || strtotime((string) $r['pw_changed_at']) < strtotime('-90 days')) {
            $x[] = $r['pw_changed_at'] ? 'Mật khẩu đã dùng hơn 90 ngày' : 'Chưa rõ lần đổi mật khẩu gần nhất';
        }
        if (!$r['checked_at'] || strtotime((string) $r['checked_at']) < strtotime('-30 days')) {
            $x[] = 'Hơn 30 ngày chưa kiểm tra thiết bị đăng nhập trên sàn';
        }
        return $x;
    }

    public static function saveVault(array $in, int $id = 0): int
    {
        $platform = in_array($in['platform'] ?? '', self::PLATFORMS, true) ? (string) $in['platform'] : 'Khác';
        $label = trim((string) ($in['label'] ?? ''));
        if ($label === '') {
            throw new RuntimeException('Nhập tên tài khoản / kênh (VD: TikTok @qpcosmetiquevn).');
        }
        $assignee = (string) ($in['assignee'] ?? '');
        if ($assignee !== '' && !isset(Users::names()[$assignee])) {
            $assignee = '';
        }
        $date = static fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : null;
        $f = [
            'platform' => $platform, 'label' => mb_substr($label, 0, 160), 'login' => mb_substr(trim((string) ($in['login'] ?? '')), 0, 200),
            'twofa' => mb_substr(trim((string) ($in['twofa'] ?? '')), 0, 200), 'link' => mb_substr(trim((string) ($in['link'] ?? '')), 0, 300),
            'assignee' => $assignee, 'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 2000), 'checked_at' => $date($in['checked_at'] ?? ''),
        ];
        $pw = (string) ($in['password'] ?? '');
        if ($pw !== '') {
            $f['secret'] = self::enc($pw);
            $f['pw_changed_at'] = $date($in['pw_changed_at'] ?? '') ?? date('Y-m-d');
        } elseif ($date($in['pw_changed_at'] ?? '')) {
            $f['pw_changed_at'] = $date($in['pw_changed_at']);
        }
        if (($in['extra'] ?? '') !== '') {
            $f['extra'] = self::enc((string) $in['extra']);
        }
        if ($id) {
            $old = self::q('SELECT label FROM ka_vault WHERE id = ? AND deleted_at IS NULL', [$id])[0] ?? null;
            if (!$old) {
                throw new RuntimeException('Không tìm thấy tài khoản.');
            }
            self::x('UPDATE ka_vault SET ' . implode(', ', array_map(static fn ($k) => "$k = ?", array_keys($f))) . ' WHERE id = ?', [...array_values($f), $id]);
            Records::log('update', 'vault', $id, 'Sửa tài khoản ' . $platform . ': ' . $label . ($pw !== '' ? ' (đổi mật khẩu)' : ''));
            return $id;
        }
        $f['created_by'] = Perm::me()['username'];
        self::x('INSERT INTO ka_vault (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', array_fill(0, count($f), '?')) . ')', array_values($f));
        $id = (int) self::db()->lastInsertId();
        Records::log('create', 'vault', $id, 'Thêm tài khoản ' . $platform . ': ' . $label . ' vào kho bảo mật');
        return $id;
    }

    public static function deleteVault(int $id): void
    {
        $r = self::q('SELECT label FROM ka_vault WHERE id = ?', [$id])[0] ?? null;
        self::x('UPDATE ka_vault SET deleted_at = NOW() WHERE id = ?', [$id]);
        Records::log('delete', 'vault', $id, 'Gỡ tài khoản khỏi kho bảo mật: ' . ($r['label'] ?? '#' . $id) . ' (dữ liệu mã hoá vẫn giữ trong CSDL)');
    }

    public static function markChecked(int $id): void
    {
        self::x('UPDATE ka_vault SET checked_at = CURDATE() WHERE id = ?', [$id]);
        Records::log('update', 'vault', $id, 'Đã kiểm tra thiết bị / phiên đăng nhập trên sàn');
    }

    /** Quyền xem mật khẩu còn hiệu lực (nhân viên). */
    public static function grant(int $vaultId, string $username): ?array
    {
        return self::q("SELECT * FROM ka_vault_access WHERE vault_id = ? AND username = ? AND status = 'duyet' AND expires_at > ? ORDER BY id DESC LIMIT 1", [$vaultId, $username, time()])[0] ?? null;
    }

    public static function requestAccess(int $vaultId, string $reason): void
    {
        $v = self::vault($vaultId)[0] ?? null;
        if (!$v) {
            throw new RuntimeException('Bạn không được giao tài khoản này.');
        }
        $me = Perm::me();
        if (self::q("SELECT id FROM ka_vault_access WHERE vault_id = ? AND username = ? AND status = 'cho'", [$vaultId, $me['username']])) {
            throw new RuntimeException('Đã gửi yêu cầu, đang chờ quản trị duyệt.');
        }
        self::x('INSERT INTO ka_vault_access (vault_id, username, reason) VALUES (?, ?, ?)', [$vaultId, $me['username'], mb_substr(trim($reason), 0, 300)]);
        Records::log('create', 'vault_access', (int) self::db()->lastInsertId(), 'Xin quyền xem mật khẩu ' . $v['label']);
        self::notifyAdmins('lock', $me['name'] . ' xin xem mật khẩu ' . $v['platform'] . ' "' . $v['label'] . '"' . ($reason !== '' ? ': ' . $reason : ''), url('bao-mat', ['tab' => 'kho']));
    }

    public static function decideAccess(int $id, bool $ok, int $minutes = 60): void
    {
        $r = self::q("SELECT a.*, v.label FROM ka_vault_access a JOIN ka_vault v ON v.id = a.vault_id WHERE a.id = ? AND a.status = 'cho'", [$id])[0] ?? null;
        if (!$r) {
            throw new RuntimeException('Yêu cầu không còn chờ duyệt.');
        }
        $minutes = max(5, min(480, $minutes));
        self::x('UPDATE ka_vault_access SET status = ?, decided_by = ?, decided_at = NOW(), expires_at = ? WHERE id = ?', [$ok ? 'duyet' : 'tu-choi', Perm::me()['username'], $ok ? time() + $minutes * 60 : 0, $id]);
        Records::log('update', 'vault_access', $id, ($ok ? 'Duyệt ' . $minutes . ' phút' : 'Từ chối') . ' quyền xem mật khẩu ' . $r['label'] . ' cho ' . $r['username']);
        Notify::send($r['username'], 'lock', $ok ? 'Đã được duyệt xem mật khẩu "' . $r['label'] . '" trong ' . $minutes . ' phút.' : 'Yêu cầu xem mật khẩu "' . $r['label'] . '" bị từ chối.', url('bao-mat', ['tab' => 'kho']));
    }

    public static function accessRequests(): array
    {
        return self::q('SELECT a.*, v.label, v.platform FROM ka_vault_access a JOIN ka_vault v ON v.id = a.vault_id ORDER BY a.status = \'cho\' DESC, a.id DESC LIMIT 50');
    }

    /** Kiểm tra lại mật khẩu CRM của người đang đăng nhập (dùng trước khi mở mật khẩu trong kho). */
    public static function verifyMe(string $password): bool
    {
        $u = Perm::me()['username'];
        $row = Users::find($u);
        if ($row) {
            return password_verify($password, (string) $row['password_hash']);
        }
        if (Auth::configured() && mb_strtolower((string) env('KA_ADMIN_USER')) === mb_strtolower($u)) {
            $hash = env('KA_ADMIN_PASSWORD_HASH');
            return $hash !== null ? password_verify($password, $hash) : hash_equals((string) env('KA_ADMIN_PASSWORD'), $password);
        }
        return false;
    }

    /** Mở mật khẩu: nhập lại mật khẩu CRM + (nhân viên) phải có quyền được duyệt. Ghi nhật ký, báo quản trị. */
    public static function reveal(int $id, string $myPassword): array
    {
        $me = Perm::me();
        $v = self::vault($id)[0] ?? null;
        if (!$v) {
            throw new RuntimeException('Không tìm thấy tài khoản hoặc bạn không được giao tài khoản này.');
        }
        $fails = (int) ($_SESSION['_vault_fail'] ?? 0);
        if ($fails >= 3 && time() - (int) ($_SESSION['_vault_fail_at'] ?? 0) < 600) {
            throw new RuntimeException('Nhập sai mật khẩu CRM 3 lần, kho tạm khoá 10 phút.');
        }
        if (!self::verifyMe($myPassword)) {
            $_SESSION['_vault_fail'] = $fails + 1;
            $_SESSION['_vault_fail_at'] = time();
            if ($fails + 1 >= 3) {
                $msg = $me['name'] . ' nhập sai mật khẩu CRM 3 lần khi mở kho mật khẩu (IP ' . self::ip() . ').';
                self::event('xem-mat-khau', 'cao', $me['username'], $msg);
                self::notifyAdmins('shield', $msg, url('bao-mat', ['tab' => 'canh-bao']));
            }
            throw new RuntimeException('Mật khẩu CRM không đúng.');
        }
        unset($_SESSION['_vault_fail'], $_SESSION['_vault_fail_at']);
        if (!Perm::isAdmin() && !self::grant($id, $me['username'])) {
            throw new RuntimeException('Bạn cần xin quyền và được quản trị duyệt trước khi xem mật khẩu này.');
        }
        $row = self::q('SELECT secret, extra FROM ka_vault WHERE id = ?', [$id])[0];
        $out = ['id' => $id, 'label' => $v['label'], 'login' => $v['login'], 'password' => self::dec($row['secret']), 'extra' => self::dec($row['extra'])];
        $msg = $me['name'] . ' vừa xem mật khẩu ' . $v['platform'] . ' "' . $v['label'] . '" lúc ' . date('H:i d/m') . ' (IP ' . self::ip() . ')';
        self::event('xem-mat-khau', Perm::isAdmin() ? 'thap' : 'vua', $me['username'], $msg);
        Records::log('xem', 'vault', $id, 'Xem mật khẩu ' . $v['label']);
        self::notifyAdmins('lock', $msg, url('bao-mat', ['tab' => 'canh-bao', 'kind' => 'xem-mat-khau']), $me['username']);
        return $out;
    }

    // ================= Live ngoài lịch (cron) =================

    /**
     * Phiên live TikTok (số liệu TikTok trả SAU khi phiên kết thúc, chỉ tài khoản đã liên kết shop) không trùng phiên nào bấm
     * Bắt đầu trong Phòng Live và không nằm trong ca đã đăng ký => cảnh báo cao, báo quản trị (mỗi phiên 1 lần).
     */
    public static function cronLives(): ?string
    {
        if (!Records::ready() || !TikTokShop::configured()) {
            return null;
        }
        $pdo = self::db();
        try {
            LiveRoom::db();
            $lives = $pdo->query('SELECT id, shop_id, title, username, start_time, end_time, gmv FROM tiktok_lives WHERE start_time >= ' . (time() - 3 * 86400))->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return null;
        }
        $new = [];
        foreach ($lives as $l) {
            $s = (int) $l['start_time'];
            $e = max($s, (int) $l['end_time']);
            $run = (int) $pdo->query("SELECT COUNT(*) FROM ka_live_runs WHERE deleted_at IS NULL AND started_at <= " . ($e + 1800) . " AND COALESCE(ended_at, " . time() . ") >= " . ($s - 1800))->fetchColumn();
            if ($run) {
                continue;
            }
            $m = (int) date('G', $s) * 60 + (int) date('i', $s);
            $st = $pdo->prepare('SELECT COUNT(*) FROM ka_live_shifts WHERE (live_date = ? AND start_min - 30 <= ? AND end_min + 30 >= ?) OR (live_date = ? AND end_min > 1440 AND end_min - 1440 + 30 >= ?)');
            $st->execute([date('Y-m-d', $s), $m, $m, date('Y-m-d', $s - 86400), $m]);
            if ((int) $st->fetchColumn()) {
                continue;
            }
            $t = 'Live TikTok ngoài lịch: @' . ($l['username'] ?: '?') . ' "' . mb_substr((string) $l['title'], 0, 80) . '" ' . date('H:i d/m', $s) . ($e > $s ? '–' . date('H:i', $e) : '') . ', không có ai bấm Bắt đầu trong Phòng Live và không có ca đăng ký.';
            if (self::event('live-ngoai-lich', 'cao', '', $t, 'shop ' . $l['shop_id'] . ', GMV ' . $l['gmv'], 'ttlive-' . $l['shop_id'] . '-' . $l['id'])) {
                $new[] = $t;
            }
        }
        if ($new) {
            self::notifyAdmins('shield', count($new) === 1 ? $new[0] : count($new) . ' phiên live TikTok ngoài lịch Phòng Live. Kiểm tra ngay xem có bị chiếm kênh không.', url('bao-mat', ['tab' => 'canh-bao', 'kind' => 'live-ngoai-lich']));
        }
        return $new ? 'Bảo mật: ' . count($new) . ' live ngoài lịch' : null;
    }
}

<?php
declare(strict_types=1);

/**
 * Tài khoản người dùng lưu trong MySQL (thông tin kết nối DB_* trong .env).
 * Bảng `users` được tự tạo ở lần dùng đầu tiên.
 */
final class Users
{
    private static ?PDO $pdo = null;
    private static ?string $error = null;

    public static function dbConfigured(): bool
    {
        return env('DB_DATABASE') !== null && env('DB_USERNAME') !== null;
    }

    /** Kết nối DB; trả về null nếu chưa cấu hình hoặc lỗi (xem lastError()). */
    public static function pdo(): ?PDO
    {
        if (self::$pdo !== null || self::$error !== null) {
            return self::$pdo;
        }
        if (!self::dbConfigured()) {
            self::$error = 'Chưa khai báo DB_DATABASE / DB_USERNAME trong .env.';
            return null;
        }
        try {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306'), env('DB_DATABASE'));
            $cls = defined('PAGE_CHECK_PDO') ? PAGE_CHECK_PDO : PDO::class; // bin/page-check.php đo thời gian từng câu lệnh
            $pdo = new $cls($dsn, (string) env('DB_USERNAME'), (string) env('DB_PASSWORD', ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            // Giờ MySQL theo giờ của ứng dụng (Asia/Ho_Chi_Minh) để NOW() và giờ hiển thị khớp nhau.
            $pdo->exec("SET time_zone = '" . date('P') . "'");
            $pdo->exec('CREATE TABLE IF NOT EXISTS users (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(64) NOT NULL UNIQUE,
                name VARCHAR(120) NOT NULL,
                role VARCHAR(80) NOT NULL DEFAULT \'Quản trị\',
                password_hash VARCHAR(255) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            self::$pdo = $pdo;
            self::upgrade($pdo);
        } catch (Throwable $e) {
            // Chỉ giữ phần lỗi dễ hiểu, không lộ mật khẩu.
            $msg = $e->getMessage();
            self::$error = match (true) {
                str_contains($msg, 'Access denied') => 'Sai DB_USERNAME hoặc DB_PASSWORD trong .env.',
                str_contains($msg, 'Unknown database') => 'Không có database tên DB_DATABASE trong .env.',
                str_contains($msg, 'could not find driver') => 'PHP chưa bật pdo_mysql (aaPanel > PHP > Extensions).',
                str_contains($msg, 'Connection refused'), str_contains($msg, 'No such file') => 'Không kết nối được MySQL tại DB_HOST/DB_PORT.',
                default => 'Lỗi kết nối cơ sở dữ liệu.',
            };
        }
        return self::$pdo;
    }

    /** Thêm các cột phân quyền cho bảng users cũ (chạy một lần). Tài khoản có sẵn trước đó là Quản trị. */
    private static function upgrade(PDO $pdo): void
    {
        $cols = array_column($pdo->query('SHOW COLUMNS FROM users')->fetchAll(), 'Field');
        $add = [
            'level' => "VARCHAR(20) NOT NULL DEFAULT 'admin'",
            'department_id' => 'INT UNSIGNED NULL',
            'email' => 'VARCHAR(120) NULL',
            'phone' => 'VARCHAR(40) NULL',
            'modules' => 'TEXT NULL',
            'subs' => 'TEXT NULL', // mục nhỏ được cấp lẻ (Perm::SUBS); NULL = cấp theo phân hệ lớn
            'active' => 'TINYINT(1) NOT NULL DEFAULT 1',
            'last_seen' => 'DATETIME NULL',
            'invite_token' => 'VARCHAR(64) NULL',
            'invite_expires' => 'DATETIME NULL',
            'avatar' => 'VARCHAR(120) NULL',
            'must_change' => 'TINYINT(1) NOT NULL DEFAULT 0', // đang dùng mật khẩu ban đầu, vào là phải đổi
        ];
        if (array_diff(array_keys($add), $cols) && (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS bak_users_' . date('Ymd_His') . ' AS SELECT * FROM users'); // sao lưu trước khi đổi bảng
        }
        foreach ($add as $col => $type) {
            if (!in_array($col, $cols, true)) {
                $pdo->exec("ALTER TABLE users ADD COLUMN `$col` $type");
            }
        }
    }

    /** Tất cả tài khoản, sắp theo tên. */
    public static function all(bool $activeOnly = false): array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return [];
        }
        return $pdo->query('SELECT id, username, name, role, level, department_id, email, phone, modules, subs, active, last_seen, invite_expires, must_change, created_at FROM users'
            . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY active DESC, name')->fetchAll();
    }

    /** username => họ tên (dùng hiển thị). */
    public static function names(): array
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (self::all() as $u) {
                $map[$u['username']] = $u['name'];
            }
        }
        return $map;
    }

    public static function update(int $id, array $data): void
    {
        $allowed = ['name', 'role', 'level', 'department_id', 'email', 'phone', 'modules', 'subs', 'active'];
        $sets = []; $vals = [];
        foreach ($data as $k => $v) {
            if (in_array($k, $allowed, true)) { $sets[] = "`$k` = ?"; $vals[] = $v; }
        }
        if ($sets) {
            $vals[] = $id;
            self::pdo()?->prepare('UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
        }
    }

    /** Tạo mã mời kích hoạt (7 ngày). Nhân viên mở link để tự đặt mật khẩu. */
    public static function invite(int $id, int $days = 7): string
    {
        $token = bin2hex(random_bytes(24));
        self::pdo()?->prepare('UPDATE users SET invite_token = ?, invite_expires = NOW() + INTERVAL ' . max(1, min(30, $days)) . ' DAY WHERE id = ?')->execute([hash('sha256', $token), $id]);
        return $token;
    }

    public static function byInvite(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{48}$/', $token) || !self::pdo()) {
            return null;
        }
        $st = self::pdo()->prepare('SELECT * FROM users WHERE invite_token = ? AND invite_expires > NOW() AND active = 1');
        $st->execute([hash('sha256', $token)]);
        return $st->fetch() ?: null;
    }

    public static function acceptInvite(int $id, string $password): void
    {
        self::pdo()?->prepare('UPDATE users SET password_hash = ?, must_change = 0, invite_token = NULL, invite_expires = NULL WHERE id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
        foreach (self::all() as $u) {
            if ((int) $u['id'] === $id) { Passkey::forget((string) $u['username']); }
        }
    }

    public static function touch(string $username): void
    {
        try {
            self::pdo()?->prepare('UPDATE users SET last_seen = NOW() WHERE username = ? AND (last_seen IS NULL OR last_seen < NOW() - INTERVAL 1 MINUTE)')->execute([$username]);
        } catch (Throwable) {
        }
    }

    public static function lastError(): ?string
    {
        return self::$error;
    }

    public static function count(): int
    {
        $pdo = self::pdo();
        return $pdo ? (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() : 0;
    }

    public static function find(string $username): ?array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return null;
        }
        $st = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
        $st->execute([mb_strtolower(trim($username))]);
        return $st->fetch() ?: null;
    }

    /** Tìm theo ô đăng nhập: tên đăng nhập, hoặc số điện thoại (chỉ khi đúng một tài khoản đang mở có số đó). */
    public static function findLogin(string $login): ?array
    {
        if ($row = self::find($login)) {
            return $row;
        }
        $phone = Search::phone(trim($login));
        if ($phone === null || strlen($phone) < 9 || !self::pdo()) {
            return null;
        }
        $hit = [];
        foreach (self::pdo()->query("SELECT * FROM users WHERE active = 1 AND phone IS NOT NULL AND phone <> ''")->fetchAll() as $u) {
            if (Search::phone((string) $u['phone']) === $phone) {
                $hit[] = $u;
            }
        }
        return count($hit) === 1 ? $hit[0] : null;
    }

    public static function create(string $username, string $name, string $password, string $role = 'Tổng Giám đốc', string $level = 'admin'): void
    {
        $st = self::pdo()?->prepare('INSERT INTO users (username, name, role, password_hash, level) VALUES (?, ?, ?, ?, ?)');
        $st?->execute([mb_strtolower(trim($username)), trim($name), $role, password_hash($password, PASSWORD_DEFAULT), $level]);
    }

    public static function setPassword(string $username, string $password, bool $mustChange = false): void
    {
        $st = self::pdo()?->prepare('UPDATE users SET password_hash = ?, must_change = ? WHERE username = ?');
        $st?->execute([password_hash($password, PASSWORD_DEFAULT), $mustChange ? 1 : 0, mb_strtolower($username)]);
        Passkey::forget(mb_strtolower($username)); // đổi mật khẩu => mọi máy phải bật lại mở bằng khuôn mặt
    }

    /** Kiểm tra dữ liệu nhập khi tạo tài khoản / đổi mật khẩu. Trả về lỗi đầu tiên hoặc null. */
    public static function validate(?string $username, string $password, string $confirm): ?string
    {
        if ($username !== null && !preg_match('/^[a-z0-9._-]{3,32}$/i', trim($username))) {
            return 'Tên đăng nhập 3-32 ký tự, chỉ gồm chữ không dấu, số, dấu chấm, gạch.';
        }
        if (mb_strlen($password) < 8) {
            return 'Mật khẩu cần ít nhất 8 ký tự.';
        }
        if (!hash_equals($password, $confirm)) {
            return 'Hai lần nhập mật khẩu không khớp.';
        }
        return null;
    }
}

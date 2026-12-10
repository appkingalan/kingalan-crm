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
            $pdo = new PDO($dsn, (string) env('DB_USERNAME'), (string) env('DB_PASSWORD', ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 5,
            ]);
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

    public static function create(string $username, string $name, string $password, string $role = 'Tổng Giám đốc'): void
    {
        $st = self::pdo()?->prepare('INSERT INTO users (username, name, role, password_hash) VALUES (?, ?, ?, ?)');
        $st?->execute([mb_strtolower(trim($username)), trim($name), $role, password_hash($password, PASSWORD_DEFAULT)]);
    }

    public static function setPassword(string $username, string $password): void
    {
        $st = self::pdo()?->prepare('UPDATE users SET password_hash = ? WHERE username = ?');
        $st?->execute([password_hash($password, PASSWORD_DEFAULT), mb_strtolower($username)]);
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

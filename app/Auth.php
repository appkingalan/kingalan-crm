<?php
declare(strict_types=1);

/**
 * Đăng nhập bản đầu tiên: một tài khoản quản trị khai báo trong file .env trên server.
 * Khi có cơ sở dữ liệu sẽ chuyển sang bảng users (nhiều nhân sự, phân quyền).
 */
final class Auth
{
    private const MAX_ATTEMPTS = 5;
    private const LOCK_SECONDS = 300;

    public static function configured(): bool
    {
        return env('KA_ADMIN_USER') !== null
            && (env('KA_ADMIN_PASSWORD_HASH') !== null || env('KA_ADMIN_PASSWORD') !== null);
    }

    public static function check(): bool
    {
        return isset($_SESSION['user']);
    }

    /** @return array{username:string,name:string,role:string,initials:string}|null */
    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function lockedFor(): int
    {
        $until = (int) ($_SESSION['_login_locked_until'] ?? 0);
        return max(0, $until - time());
    }

    public static function attempt(string $username, string $password): bool
    {
        if (!self::configured() || self::lockedFor() > 0) {
            return false;
        }

        $expectedUser = (string) env('KA_ADMIN_USER');
        $hash = env('KA_ADMIN_PASSWORD_HASH');
        $plain = env('KA_ADMIN_PASSWORD');

        $userOk = hash_equals(mb_strtolower($expectedUser), mb_strtolower(trim($username)));
        $passOk = $hash !== null
            ? password_verify($password, $hash)
            : hash_equals((string) $plain, $password);

        if (!($userOk && $passOk)) {
            $_SESSION['_login_fails'] = (int) ($_SESSION['_login_fails'] ?? 0) + 1;
            if ($_SESSION['_login_fails'] >= self::MAX_ATTEMPTS) {
                $_SESSION['_login_locked_until'] = time() + self::LOCK_SECONDS;
                $_SESSION['_login_fails'] = 0;
            }
            usleep(400_000);
            return false;
        }

        session_regenerate_id(true);
        unset($_SESSION['_login_fails'], $_SESSION['_login_locked_until']);
        $name = env('KA_ADMIN_NAME', 'CEO Hoàng');
        $_SESSION['user'] = [
            'username' => $expectedUser,
            'name'     => $name,
            'role'     => env('KA_ADMIN_ROLE', 'Tổng Giám đốc'),
            'initials' => self::initials($name),
        ];
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    private static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $last = end($parts) ?: 'K';
        return mb_strtoupper(mb_substr($last, 0, 1));
    }
}

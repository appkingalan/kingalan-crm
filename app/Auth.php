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

    /** Kết quả lần đăng nhập gần nhất khi đúng mật khẩu nhưng máy chưa được xác nhận: 'pending' | 'blocked' | ''. */
    public static string $device = '';

    /** Có tài khoản quản trị khai báo trong .env (cách cũ, vẫn dùng được). */
    public static function configured(): bool
    {
        return env('KA_ADMIN_USER') !== null
            && (env('KA_ADMIN_PASSWORD_HASH') !== null || env('KA_ADMIN_PASSWORD') !== null);
    }

    /** Trang tạo tài khoản lần đầu chỉ mở khi đã nối được DB và chưa có tài khoản nào. */
    public static function needsSetup(): bool
    {
        return Users::pdo() !== null && Users::count() === 0;
    }

    public static function registerFail(): void
    {
        $_SESSION['_login_fails'] = (int) ($_SESSION['_login_fails'] ?? 0) + 1;
        if ($_SESSION['_login_fails'] >= self::MAX_ATTEMPTS) {
            $_SESSION['_login_locked_until'] = time() + self::LOCK_SECONDS;
            $_SESSION['_login_fails'] = 0;
        }
        usleep(400_000);
    }

    public static function loginAs(string $username, string $name, string $role): void
    {
        session_regenerate_id(true);
        unset($_SESSION['_login_fails'], $_SESSION['_login_locked_until']);
        $_SESSION['user'] = ['username' => $username, 'name' => $name, 'role' => $role, 'initials' => self::initials($name)];
        $_SESSION['_dev'] = 1; // đã qua kiểm tra thiết bị (Security::enforce)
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
        if (self::lockedFor() > 0) {
            return false;
        }
        // 1) Tài khoản trong cơ sở dữ liệu
        $row = Users::pdo() ? Users::findLogin($username) : null;
        if ($row && (int) ($row['active'] ?? 1) === 0) {
            self::registerFail();
            return false;
        }
        if ($row && password_verify($password, $row['password_hash'])) {
            $_SESSION['_pw_at'] = time(); // vừa gõ đúng mật khẩu (Passkey::fresh)
            return self::passDevice($row['username'], $row['name'], $row['role']);
        }
        // 2) Tài khoản dự phòng trong .env
        if (!$row && self::configured()) {
            $expectedUser = (string) env('KA_ADMIN_USER');
            $hash = env('KA_ADMIN_PASSWORD_HASH');
            $userOk = hash_equals(mb_strtolower($expectedUser), mb_strtolower(trim($username)));
            $passOk = $hash !== null ? password_verify($password, $hash) : hash_equals((string) env('KA_ADMIN_PASSWORD'), $password);
            if ($userOk && $passOk) {
                return self::passDevice($expectedUser, (string) env('KA_ADMIN_NAME', 'CEO Hoàng'), (string) env('KA_ADMIN_ROLE', 'Tổng Giám đốc'));
            }
        }
        self::registerFail();
        Security::loginFailed($row['username'] ?? $username);
        return false;
    }

    /** Đã quét khuôn mặt / vân tay đúng (Passkey::verify): vào như đăng nhập bằng mật khẩu, vẫn kiểm tra khoá tài khoản và thiết bị. */
    public static function byPasskey(array $row): bool
    {
        return (int) ($row['active'] ?? 1) === 1 && self::passDevice($row['username'], $row['name'], $row['role']);
    }

    /** Đúng mật khẩu là vào; trừ máy bị quản trị chặn, hoặc máy lạ khi quản trị bật duyệt máy lạ (Security). */
    private static function passDevice(string $username, string $name, string $role): bool
    {
        [$st, $dev] = Security::checkLogin($username, $name);
        if ($st === 'ok') {
            self::loginAs($username, $name, $role);
            return true;
        }
        self::$device = $st;
        unset($_SESSION['_login_fails'], $_SESSION['_login_locked_until']);
        if ($st === 'pending') {
            Security::setPending($username, $name, $role, $dev);
        }
        return false;
    }

    public static function logout(): void
    {
        if ($u = self::user()) { // máy đã đăng xuất thì không nhận thông báo của tài khoản này nữa
            WebPush::forget((string) $u['username'], Security::deviceHash());
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $last = end($parts) ?: 'K';
        return mb_strtoupper(mb_substr($last, 0, 1));
    }
}

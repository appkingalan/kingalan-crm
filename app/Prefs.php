<?php
declare(strict_types=1);

/**
 * Tuỳ chọn giao diện theo từng tài khoản (ví dụ: nhóm menu đang mở).
 * Lưu trong bảng user_prefs; không có cơ sở dữ liệu thì trả về mặc định.
 */
final class Prefs
{
    private static bool $ready = false;

    private static function pdo(): ?PDO
    {
        $pdo = Users::pdo();
        if ($pdo && !self::$ready) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS user_prefs (
                username VARCHAR(60) NOT NULL,
                pref_key VARCHAR(60) NOT NULL,
                pref_value TEXT NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (username, pref_key)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            self::$ready = true;
        }
        return $pdo;
    }

    public static function get(string $user, string $key, mixed $default = null): mixed
    {
        try {
            $pdo = self::pdo();
            if (!$pdo) {
                return $_SESSION['prefs'][$key] ?? $default;
            }
            $st = $pdo->prepare('SELECT pref_value FROM user_prefs WHERE username = ? AND pref_key = ?');
            $st->execute([$user, $key]);
            $v = $st->fetchColumn();
            return $v === false ? $default : json_decode((string) $v, true);
        } catch (Throwable) {
            return $default;
        }
    }

    public static function set(string $user, string $key, mixed $value): bool
    {
        try {
            $pdo = self::pdo();
            if (!$pdo) {
                $_SESSION['prefs'][$key] = $value;
                return true;
            }
            $st = $pdo->prepare('INSERT INTO user_prefs (username, pref_key, pref_value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE pref_value = VALUES(pref_value)');
            return $st->execute([$user, $key, json_encode($value, JSON_UNESCAPED_UNICODE)]);
        } catch (Throwable) {
            return false;
        }
    }
}

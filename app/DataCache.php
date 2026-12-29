<?php
declare(strict_types=1);

/**
 * Nhớ kết quả của phép tính nặng cho tới khi dữ liệu nguồn đổi, để trang mở lại không phải cộng lại hàng chục nghìn đơn.
 * Không theo thời gian chờ: khoá nhớ chứa giờ ghi gần nhất của từng bảng nguồn, có đơn mới / sửa đơn là tự tính lại.
 * Chỉ dùng trên MariaDB (đọc được giờ ghi thật của bảng InnoDB); không chắc chắn thì luôn tính lại.
 * Hàm tính chỉ được phụ thuộc $key và các bảng khai báo.
 */
final class DataCache
{
    private const KEEP = 86400;
    private static ?bool $on = null;
    /** Phép tính gặp lỗi đọc dữ liệu nhưng vẫn trả kết quả tạm => đặt true để không nhớ kết quả đó. */
    public static bool $skip = false;

    /**
     * @param string $key mọi thứ ảnh hưởng tới kết quả ngoài dữ liệu trong bảng
     * @param list<string> $tables bảng mà $calc đọc
     */
    public static function get(string $key, array $tables, callable $calc): mixed
    {
        $sig = self::signature($tables);
        if ($sig === null) {
            return $calc();
        }
        $k = sha1($key . "\n" . $sig);
        $pdo = Users::pdo();
        try {
            $st = $pdo->prepare('SELECT v FROM ka_calc WHERE k = ?');
            $st->execute([$k]);
            $v = $st->fetchColumn();
            if (is_string($v) && is_array($r = @unserialize($v, ['allowed_classes' => false]))) {
                return $r[0];
            }
        } catch (Throwable) {
        }
        self::$skip = false;
        $r = $calc();
        if (self::$skip) {
            return $r;
        }
        try {
            $v = serialize([$r]);
            if (strlen($v) < 2_000_000) {
                $pdo->prepare('REPLACE INTO ka_calc (k, v, at) VALUES (?, ?, ?)')->execute([$k, $v, time()]);
            }
        } catch (Throwable $e) {
            error_log('DataCache: ' . $e->getMessage());
        }
        return $r;
    }

    /** Giờ ghi gần nhất của các bảng; null = chưa biết chắc, hoặc vừa ghi trong 2 giây qua (giờ ghi chỉ chính xác tới giây). */
    private static function signature(array $tables): ?string
    {
        $pdo = Users::pdo();
        if (!$pdo || !self::on($pdo)) {
            return null;
        }
        try {
            $st = $pdo->prepare('SELECT TABLE_NAME n, UPDATE_TIME u, UPDATE_TIME < NOW() - INTERVAL 2 SECOND ok FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (' . implode(',', array_fill(0, count($tables), '?')) . ') ORDER BY TABLE_NAME');
            $st->execute($tables);
            $rows = $st->fetchAll();
        } catch (Throwable) {
            return null;
        }
        $sig = '';
        foreach ($rows as $r) {
            if ($r['u'] === null || !(int) $r['ok']) {
                return null;
            }
            $sig .= $r['n'] . '=' . $r['u'] . ';';
        }
        return count($rows) === count(array_unique($tables)) ? $sig : null;
    }

    private static function on(PDO $pdo): bool
    {
        if (self::$on === null) {
            self::$on = false;
            try {
                if (str_contains((string) $pdo->query('SELECT VERSION()')->fetchColumn(), 'MariaDB')) {
                    $pdo->exec('CREATE TABLE IF NOT EXISTS ka_calc (k CHAR(40) CHARACTER SET ascii NOT NULL PRIMARY KEY, v MEDIUMBLOB NOT NULL, at INT UNSIGNED NOT NULL, KEY at (at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
                    self::$on = true;
                }
            } catch (Throwable) {
            }
        }
        return self::$on;
    }

    /** Bỏ kết quả cũ (cron gọi). */
    public static function prune(): int
    {
        $pdo = Users::pdo();
        if (!$pdo || !self::on($pdo)) {
            return 0;
        }
        $st = $pdo->prepare('DELETE FROM ka_calc WHERE at < ?');
        $st->execute([time() - self::KEEP]);
        return $st->rowCount();
    }
}

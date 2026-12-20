<?php
declare(strict_types=1);

/** Thông báo trong hệ thống (chuông trên thanh trên cùng + trang Thông báo). */
final class Notify
{
    /** Đổi hàng loạt: tắt thông báo từng dòng (route gửi 1 tin tổng hợp thay vì N tin). */
    public static bool $mute = false;

    public static function send(string $username, string $icon, string $body, string $link = ''): void
    {
        if (self::$mute) {
            return;
        }
        $body = mb_substr($body, 0, 500);
        try {
            $pdo = Records::pdo();
            if (!$pdo) {
                return;
            }
            // Cùng nội dung, người này chưa đọc, gửi trong 12 giờ qua => đưa tin cũ lên đầu thay vì thêm 1 dòng trùng
            $old = $pdo->prepare('SELECT id FROM ka_notifications WHERE username = ? AND read_at IS NULL AND body = ? AND created_at >= ? ORDER BY id DESC LIMIT 1');
            $old->execute([$username, $body, date('Y-m-d H:i:s', time() - 12 * 3600)]);
            if ($oid = (int) $old->fetchColumn()) {
                $pdo->prepare('UPDATE ka_notifications SET created_at = NOW(), link = ? WHERE id = ?')->execute([$link, $oid]);
                return;
            }
            $pdo->prepare('INSERT INTO ka_notifications (username, icon, body, link) VALUES (?, ?, ?, ?)')->execute([$username, $icon, $body, $link]);
        } catch (Throwable) {
        }
    }

    public static function unread(): int
    {
        return (int) Records::scalar('SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND read_at IS NULL', [Perm::me()['username']]);
    }

    public static function latest(int $limit = 8): array
    {
        return Records::query('SELECT * FROM ka_notifications WHERE username = ? ORDER BY id DESC LIMIT ' . max(1, $limit), [Perm::me()['username']]);
    }

    public static function markRead(?int $id = null): void
    {
        $sql = 'UPDATE ka_notifications SET read_at = NOW() WHERE username = ? AND read_at IS NULL' . ($id ? ' AND id = ?' : '');
        Records::pdo()?->prepare($sql)->execute($id ? [Perm::me()['username'], $id] : [Perm::me()['username']]);
    }

    /** "5 phút trước", "Hôm qua 14:20"... */
    public static function ago(string $datetime): string
    {
        $t = strtotime($datetime);
        $s = time() - $t;
        return match (true) {
            $s < 60 => 'Vừa xong',
            $s < 3600 => floor($s / 60) . ' phút trước',
            date('Y-m-d', $t) === date('Y-m-d') => floor($s / 3600) . ' giờ trước',
            date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day')) => 'Hôm qua ' . date('H:i', $t),
            default => date('d/m H:i', $t),
        };
    }
}

<?php
declare(strict_types=1);

/**
 * Giao diện gọn trên điện thoại cho nhân viên (mọi tài khoản không phải quản trị): 5 mục Chấm công, Lịch làm việc, KA AI, Chat nội bộ, Thông báo.
 * Trang chủ trên điện thoại hiện 5 ô vừa một màn hình thay cho văn phòng 3D; thanh dưới mọi trang cũng là 5 mục này.
 * Các phần khác vẫn vào được qua "Xem thêm" (menu); văn phòng 3D mở bằng ?p=office&ban=3d. Máy tính và tài khoản quản trị giữ nguyên.
 */
final class PhoneHome
{
    /** Thanh dưới của nhân viên; 'n' = tên ô đếm số chưa đọc. */
    public const ITEMS = [
        ['page' => 'cham-cong', 'label' => 'Chấm công', 'icon' => 'clock'],
        ['page' => 'lich-lam-viec', 'label' => 'Lịch làm việc', 'icon' => 'calendar'],
        ['page' => 'ka-ai', 'label' => 'KA AI', 'icon' => 'bot', 'ai' => true],
        ['page' => 'chat', 'label' => 'Chat nội bộ', 'icon' => 'chat', 'n' => 'chat'],
        ['page' => 'thong-bao', 'label' => 'Thông báo', 'icon' => 'bell', 'n' => 'ntf'],
    ];

    public static function staff(): bool
    {
        return Records::ready() && !Perm::isAdmin();
    }

    /** Điện thoại (không tính máy tính bảng, máy tính). */
    public static function phone(?string $ua = null): bool
    {
        return (bool) preg_match('/iPhone|iPod|Android.*Mobile/i', $ua ?? (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    }

    public static function show(): bool
    {
        return self::staff() && self::phone() && ($_GET['ban'] ?? '') !== '3d';
    }

    /** @return list<array<string,mixed>> */
    public static function items(): array
    {
        return array_values(array_filter(self::ITEMS, static fn ($i) => Perm::canPage($i['page'])));
    }

    /** Lịch còn lại hôm nay của người này (mình tạo hoặc được mời). @return list<array<string,mixed>> */
    public static function today(string $me): array
    {
        $rows = Records::rows('events', ['where' => 't.start_at >= ? AND t.start_at < CURDATE() + INTERVAL 1 DAY', 'params' => [date('Y-m-d H:i:s', time() - 1800)], 'order' => 'start_at ASC', 'limit' => 50]);
        return array_values(array_filter($rows, static fn ($r) => ($r['created_by'] ?? '') === $me || in_array($me, Upcoming::attendees((string) ($r['attendees'] ?? '')), true)));
    }
}

<?php
declare(strict_types=1);

/**
 * Đơn hàng bị treo: nằm lâu ở một bước mà không ai cập nhật (theo "Cập nhật" lần cuối của đơn).
 * Mới quá 1 ngày chưa xác nhận, Đã xác nhận quá 2 ngày chưa giao, Đang giao quá 5 ngày chưa xác nhận đã giao.
 */
final class OrderFlow
{
    /** trạng thái => [số ngày tối đa, bước tiếp theo, lời nhắc] */
    public const RULES = [
        'Mới' => [1, 'Đã xác nhận', 'Gọi khách xác nhận đơn'],
        'Đã xác nhận' => [2, 'Đang giao', 'Đóng gói, giao cho vận chuyển'],
        'Đang giao' => [5, 'Đã giao', 'Kiểm tra vận đơn, xác nhận khách đã nhận'],
    ];

    /** @return list<array{id:int,code:string,customer:string,owner:string,status:string,total:float,days:int,next:string,todo:string}> */
    public static function stuck(?string $owner = null, ?int $now = null): array
    {
        $now ??= time();
        $sql = "SELECT o.id, o.code, o.owner, o.status, o.total, o.updated_at, c.name customer FROM ka_orders o LEFT JOIN ka_customers c ON c.id = o.customer_id
            WHERE o.status IN ('Mới', 'Đã xác nhận', 'Đang giao')";
        $args = [];
        if ($owner !== null) {
            $sql .= ' AND o.owner = ?';
            $args[] = $owner;
        }
        $out = [];
        foreach (Records::query($sql, $args) as $o) {
            [$max, $next, $todo] = self::RULES[$o['status']];
            $days = (int) floor(($now - strtotime((string) $o['updated_at'])) / 86400);
            if ($days >= $max) {
                $out[] = ['id' => (int) $o['id'], 'code' => (string) $o['code'], 'customer' => (string) ($o['customer'] ?? ''), 'owner' => (string) ($o['owner'] ?? ''),
                    'status' => (string) $o['status'], 'total' => (float) $o['total'], 'days' => $days, 'next' => $next, 'todo' => $todo];
            }
        }
        usort($out, static fn ($a, $b) => [$b['days'] - self::RULES[$b['status']][0], $b['total']] <=> [$a['days'] - self::RULES[$a['status']][0], $a['total']]);
        return $out;
    }

    /** Chuyển đơn sang bước kế tiếp (chỉ đúng thứ tự). Trả về lỗi hoặc null. */
    public static function advance(int $id, string $to): ?string
    {
        $o = Records::find('orders', $id);
        if (!$o) {
            return 'Không tìm thấy đơn.';
        }
        if ((self::RULES[$o['status']][1] ?? null) !== $to) {
            return 'Đơn đang "' . $o['status'] . '", không chuyển thẳng sang "' . $to . '" được.';
        }
        return Records::setField('orders', $id, 'status', $to, 'chuyển bước đơn hàng');
    }
}

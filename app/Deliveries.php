<?php
declare(strict_types=1);

/** Lịch giao hàng: đơn có "Ngày hẹn giao" chưa giao xong (trễ hẹn, hôm nay, ngày mai, 7 ngày tới). */
final class Deliveries
{
    /** @return list<array{id:int,code:string,customer:string,phone:string,status:string,date:string,days:int,total:float,owner:string,carrier:string}> days < 0 = trễ hẹn */
    public static function upcoming(?string $owner = null, int $ahead = 7, ?int $now = null): array
    {
        $today = date('Y-m-d', $now ?? time());
        $sql = "SELECT o.id, o.code, o.status, o.delivery_date, o.total, o.owner, o.carrier, c.name, c.phone FROM ka_orders o LEFT JOIN ka_customers c ON c.id = o.customer_id
            WHERE o.delivery_date IS NOT NULL AND o.delivery_date <= ? AND o.status NOT IN ('Đã giao', 'Đã huỷ')";
        $args = [date('Y-m-d', strtotime($today . ' +' . $ahead . ' day'))];
        if ($owner !== null) {
            $sql .= ' AND o.owner = ?';
            $args[] = $owner;
        }
        $out = [];
        foreach (Records::query($sql . ' ORDER BY o.delivery_date, o.id LIMIT 200', $args) as $r) {
            $out[] = ['id' => (int) $r['id'], 'code' => (string) $r['code'], 'customer' => (string) ($r['name'] ?? ''), 'phone' => (string) ($r['phone'] ?? ''), 'status' => (string) $r['status'],
                'date' => (string) $r['delivery_date'], 'days' => (int) round((strtotime((string) $r['delivery_date']) - strtotime($today)) / 86400), 'total' => (float) $r['total'],
                'owner' => (string) ($r['owner'] ?? ''), 'carrier' => (string) ($r['carrier'] ?? '')];
        }
        return $out;
    }

    public static function when(int $days): string
    {
        return match (true) {
            $days < 0 => 'Trễ hẹn ' . (-$days) . ' ngày',
            $days === 0 => 'Hôm nay',
            $days === 1 => 'Ngày mai',
            default => 'Còn ' . $days . ' ngày',
        };
    }
}

<?php
declare(strict_types=1);

/**
 * Hỏi thăm sau mua: khách mua lần đầu, đơn đã giao 3–7 ngày trước => tạo việc "Hỏi thăm sau mua" cho người bán
 * (người phụ trách đơn, không có thì người phụ trách khách). Mỗi đơn tạo 1 lần (kiểm theo mã đơn trong tên việc).
 * Chạy mỗi sáng 8–12h (ka_settings aftersale_sent). Tắt bằng ka_settings aftersale_off = 1.
 */
final class AfterSale
{
    public const PREFIX = 'Hỏi thăm sau mua: ';

    /** Đơn cần hỏi thăm. @return list<array{id:int,code:string,customer:string,phone:string,owner:string,items:string,total:float}> */
    public static function due(?int $now = null): array
    {
        $now ??= time();
        $from = date('Y-m-d H:i:s', strtotime('-7 day', $now));
        $to = date('Y-m-d H:i:s', strtotime('-3 day', $now));
        $rows = Records::query("SELECT o.id, o.code, o.items, o.total, COALESCE(NULLIF(o.owner, ''), c.owner) owner, c.name customer, c.phone,
                (SELECT COUNT(*) FROM ka_orders x WHERE x.customer_id = o.customer_id AND x.status <> 'Đã huỷ' AND x.order_date <= o.order_date AND x.id <> o.id) prev
            FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id
            WHERE o.status = 'Đã giao' AND o.updated_at >= ? AND o.updated_at < ? AND o.order_date >= ?", [$from, $to, date('Y-m-d', strtotime('-30 day', $now))]);
        $users = array_flip(array_column(Records::query('SELECT username FROM users WHERE active = 1'), 'username'));
        $out = [];
        foreach ($rows as $r) {
            $owner = (string) ($r['owner'] ?? '');
            if ((int) $r['prev'] > 0 || !isset($users[$owner])) {
                continue;
            }
            if ((int) Records::scalar('SELECT COUNT(*) FROM ka_tasks WHERE title LIKE ?', ['%(' . $r['code'] . ')%']) > 0) {
                continue;
            }
            $names = array_map(static fn ($i) => trim((string) ($i['name'] ?? '')) . ' × ' . num((float) ($i['qty'] ?? 0)), array_filter(json_decode((string) $r['items'], true) ?: [], static fn ($i) => (float) ($i['price'] ?? 0) > 0));
            $out[] = ['id' => (int) $r['id'], 'code' => (string) $r['code'], 'customer' => (string) $r['customer'], 'phone' => (string) ($r['phone'] ?? ''),
                'owner' => $owner, 'items' => implode(', ', array_slice($names, 0, 4)), 'total' => (float) $r['total']];
        }
        return $out;
    }

    /** @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $today = date('Y-m-d', $now);
        if (Settings::get('aftersale_off') === '1' || (int) date('G', $now) < 8 || (int) date('G', $now) >= 12 || Settings::get('aftersale_sent') === $today) {
            return [];
        }
        Settings::set('aftersale_sent', $today);
        $out = [];
        foreach (self::due($now) as $o) {
            [$id, $err] = Records::save('tasks', [
                'title' => self::PREFIX . $o['customer'] . ' (' . $o['code'] . ')',
                'assignee' => $o['owner'],
                'deadline' => $today . ' 17:00',
                'priority' => 'Bình thường',
                'status' => 'Cần làm',
                'description' => 'Khách mua lần đầu, đơn ' . $o['code'] . ' đã giao được vài ngày' . ($o['phone'] !== '' ? '. SĐT: ' . $o['phone'] : '') . ($o['items'] !== '' ? '. Đã mua: ' . $o['items'] : '') . ".\n"
                    . "Gọi / nhắn hỏi: khách đã dùng chưa, thấy thế nào, có cần hướng dẫn cách dùng không. Nếu hài lòng: xin đánh giá, giới thiệu sản phẩm dùng kèm và hẹn lần mua sau. Nếu chưa hài lòng: ghi lại và tạo phiếu CSKH.\n"
                    . 'Đơn: ' . url('ql', ['e' => 'orders', 'id' => $o['id']]),
            ]);
            if (!$err && $id) {
                Notify::send($o['owner'], 'phone', 'Hỏi thăm khách mua lần đầu: ' . $o['customer'] . ' (' . $o['code'] . '), hạn 17:00 hôm nay.', url('ql', ['e' => 'tasks', 'id' => $id]));
                $out[] = $o['owner'] . ': ' . $o['customer'] . ' ' . $o['code'];
            }
        }
        return $out;
    }
}

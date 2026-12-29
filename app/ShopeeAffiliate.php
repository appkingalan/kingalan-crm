<?php
declare(strict_types=1);

/**
 * Đơn tiếp thị liên kết của Shopee (KOL/KOC, Shopee Video, Live): Shopee Open API nhóm AMS, get_conversion_report.
 * Chỉ lưu đơn nào do creator nào mang về + tỉ lệ hoa hồng; doanh số lấy từ đơn hàng thật trong shopee_orders.
 * App Shopee phải có quyền Affiliate Marketing Solution; thiếu quyền thì ghi lại để trang báo, không làm hỏng phần khác.
 */
final class ShopeeAffiliate
{
    private const STEP = 5 * 86400;       // mỗi lần hỏi 5 ngày
    private const HISTORY = 85 * 86400;   // Shopee chỉ cho xem tối đa 3 tháng
    private const PER = 500;
    private const MAX_ROWS = 10000;       // Shopee: page_no × page_size tối đa 10.000

    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Shopee::db();
        if (!self::$ready) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_aff_orders (
                shop_id BIGINT UNSIGNED NOT NULL,
                order_sn VARCHAR(40) NOT NULL,
                sku_id VARCHAR(40) NOT NULL,
                creator VARCHAR(120) NOT NULL DEFAULT \'\',
                creator_name VARCHAR(190) NOT NULL DEFAULT \'\',
                channel VARCHAR(20) NOT NULL DEFAULT \'\',
                comm_rate DECIMAL(9,6) NOT NULL DEFAULT 0,
                synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (shop_id, order_sn, sku_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            self::$ready = true;
        }
        return $pdo;
    }

    /** @return array{at:int, back:int, full:int, error:string, scope:bool} */
    public static function state(int|string $shopId): array
    {
        return (json_decode((string) Settings::get('sp_aff_' . $shopId, ''), true) ?: []) + ['at' => 0, 'back' => 0, 'full' => 0, 'error' => '', 'scope' => false];
    }

    private static function save(int $shopId, array $s): void
    {
        Settings::set('sp_aff_' . $shopId, json_encode($s, JSON_UNESCAPED_UNICODE));
    }

    /** Mỗi giờ: đơn 5 ngày gần nhất; mỗi ngày: 35 ngày; lần đầu lấy dần tới 85 ngày. Trả về số dòng, null nếu chưa tới lượt. */
    public static function sync(array $shop, int $deadline, bool $force = false): ?int
    {
        $shopId = (int) $shop['shop_id'];
        $s = self::state($shopId);
        // Đang thiếu quyền: 6 giờ thử lại một lần (tự chạy khi app được bật quyền)
        if (!$force && $s['at'] > time() - ($s['scope'] ? 6 : 1) * 3600) {
            return null;
        }
        $now = time();
        $n = 0;
        try {
            $daily = $s['full'] < strtotime('today');
            $from = $now - ($daily ? 7 : 1) * self::STEP;
            for ($b = $now; $b > $from; $b -= self::STEP) {
                if (time() > $deadline) {
                    return $n; // chưa ghi mốc: lượt sau làm lại
                }
                $n += self::pull($shop, $b - self::STEP, $b);
            }
            $s = ['at' => $now, 'full' => $daily ? $now : $s['full'], 'error' => '', 'scope' => false] + $s;
            $s['back'] = $s['back'] ?: $from;
            self::save($shopId, $s);
            while ($s['back'] > $now - self::HISTORY && time() < $deadline) {
                $a = max($s['back'] - self::STEP, $now - self::HISTORY);
                $n += self::pull($shop, $a, $s['back']);
                $s['back'] = $a;
                self::save($shopId, $s);
            }
        } catch (ShopeeError $e) {
            $m = $e->getMessage();
            self::save($shopId, ['at' => $now, 'error' => mb_substr($m, 0, 300), 'scope' => (bool) preg_match('/permission|no_permission|not_allow|unauthori[sz]ed/i', $m)] + $s);
            throw $e;
        }
        return $n;
    }

    private static function pull(array $shop, int $a, int $b): int
    {
        $st = self::db()->prepare('INSERT INTO shopee_aff_orders (shop_id, order_sn, sku_id, creator, creator_name, channel, comm_rate) VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE creator = VALUES(creator), creator_name = VALUES(creator_name), channel = VALUES(channel), comm_rate = VALUES(comm_rate)');
        $n = 0;
        $page = 1;
        do {
            $r = Shopee::call('/api/v2/ams/get_conversion_report', ['page_no' => $page, 'page_size' => self::PER, 'place_order_time_start' => $a, 'place_order_time_end' => $b - 1], $shop)['response'] ?? [];
            foreach ($r['list'] ?? [] as $o) {
                foreach ($o['items'] ?? [] as $i) {
                    // Hoa hồng và giá trị cùng đơn vị nên chỉ lấy tỉ lệ, khỏi phụ thuộc cách Shopee ghi tiền
                    $value = (float) ($i['purchase_value'] ?? 0);
                    $rate = $value > 0 ? min(1.0, max(0.0, (float) ($i['item_brand_commission'] ?? 0) / $value)) : 0.0;
                    $st->execute([(int) $shop['shop_id'], (string) ($o['order_sn'] ?? ''), (string) (($i['model_id'] ?? 0) ?: ($i['item_id'] ?? '')),
                        mb_substr((string) (($o['affiliate_username'] ?? '') ?: ($o['affiliate_id'] ?? '')), 0, 120), mb_substr((string) ($o['affiliate_name'] ?? ''), 0, 190),
                        self::channel((string) ($o['channel'] ?? '')), $rate]);
                    $n++;
                }
            }
            $more = !empty($r['has_more']);
            $page++;
        } while ($more && $page * self::PER <= self::MAX_ROWS);
        if ($more && $b - $a > 3600) { // quá 10.000 đơn: chia đôi khoảng để không sót
            $mid = intdiv($a + $b, 2);
            return self::pull($shop, $a, $mid) + self::pull($shop, $mid, $b);
        }
        return $n;
    }

    private static function channel(string $c): string
    {
        $c = strtolower($c);
        return str_contains($c, 'live') ? 'LIVE' : (str_contains($c, 'video') ? 'VIDEO' : 'SOCIAL');
    }

    /** Đơn liên kết của các đơn đặt trong [a, b): khoá "mã đơn|sku" => dòng. @return array<string,array> */
    public static function map(int|string $shopId, int $a, int $b): array
    {
        $st = self::db()->prepare('SELECT a.order_sn, a.sku_id, a.creator, a.creator_name, a.channel, a.comm_rate FROM shopee_aff_orders a
            JOIN shopee_orders o ON o.shop_id = a.shop_id AND o.order_sn = a.order_sn WHERE o.shop_id = ? AND o.create_time >= ? AND o.create_time < ?');
        $st->execute([$shopId, $a, $b]);
        $out = [];
        while ($r = $st->fetch()) {
            $out[$r['order_sn'] . '|' . $r['sku_id']] = $r;
        }
        return $out;
    }
}

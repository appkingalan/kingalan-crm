<?php
declare(strict_types=1);

/**
 * "Khách hay mua kèm": cặp sản phẩm hay nằm chung 1 đơn (đơn bán tay 365 ngày + đơn TikTok / Shopee 90 ngày, bỏ huỷ / chưa trả).
 * Tính lại mỗi ngày (cron) vào ka_settings cross_sell: {at, map: {product_id: [[id, số đơn chung], ...]}}.
 */
final class CrossSell
{
    public const MIN = 2;   // ít nhất 2 đơn chung mới gợi ý
    public const TOP = 3;

    /** @return array<int, list<array{0:int,1:int}>> */
    public static function map(): array
    {
        $s = json_decode((string) Settings::get('cross_sell', ''), true);
        if (!is_array($s) || !isset($s['map']) || (int) ($s['at'] ?? 0) < time() - 2 * 86400) {
            return self::rebuild();
        }
        $out = [];
        foreach ($s['map'] as $k => $v) {
            $out[(int) $k] = $v;
        }
        return $out;
    }

    /** Gợi ý cho 1 sản phẩm: [[id, tên, số đơn chung]]. */
    public static function forProduct(int $pid): array
    {
        $m = self::map()[$pid] ?? [];
        if (!$m) {
            return [];
        }
        $names = [];
        foreach (Records::query('SELECT id, name FROM ka_products WHERE id IN (' . implode(',', array_map(static fn ($x) => (int) $x[0], $m)) . ')') as $r) {
            $names[(int) $r['id']] = (string) $r['name'];
        }
        return array_values(array_filter(array_map(static fn ($x) => isset($names[(int) $x[0]]) ? [(int) $x[0], $names[(int) $x[0]], (int) $x[1]] : null, $m)));
    }

    /** Đếm cặp từ danh sách giỏ hàng (mỗi giỏ = list product_id). @param iterable<list<int>> $baskets */
    public static function pairs(iterable $baskets): array
    {
        $c = [];
        foreach ($baskets as $b) {
            $b = array_values(array_unique(array_filter(array_map('intval', $b))));
            $n = count($b);
            if ($n < 2 || $n > 30) {
                continue;
            }
            for ($i = 0; $i < $n; $i++) {
                for ($j = 0; $j < $n; $j++) {
                    if ($i !== $j) {
                        $c[$b[$i]][$b[$j]] = ($c[$b[$i]][$b[$j]] ?? 0) + 1;
                    }
                }
            }
        }
        $map = [];
        foreach ($c as $p => $others) {
            arsort($others);
            $top = [];
            foreach ($others as $q => $n) {
                if ($n < self::MIN || count($top) >= self::TOP) {
                    break;
                }
                $top[] = [(int) $q, (int) $n];
            }
            if ($top) {
                $map[(int) $p] = $top;
            }
        }
        return $map;
    }

    public static function rebuild(): array
    {
        $baskets = [];
        foreach (Records::query("SELECT items FROM ka_orders WHERE status <> 'Đã huỷ' AND order_date >= ?", [date('Y-m-d', strtotime('-365 day'))]) as $o) {
            $baskets[] = array_map(static fn ($i) => (int) ($i['product_id'] ?? 0), json_decode((string) $o['items'], true) ?: []);
        }
        foreach (['tiktok' => "('UNPAID','CANCELLED')", 'shopee' => "('UNPAID','CANCELLED','IN_CANCEL')"] as $san => $skip) {
            try {
                $bySku = [];
                foreach (Records::query("SELECT id, sku, {$san}_sku code FROM ka_products") as $p) {
                    foreach ([$p['sku'] ?? '', $p['code'] ?? ''] as $k) {
                        if (trim((string) $k) !== '') {
                            $bySku[trim((string) $k)] = (int) $p['id'];
                        }
                    }
                }
                if (!$bySku) {
                    continue;
                }
                $st = Records::pdo()->prepare("SELECT items_json FROM {$san}_orders WHERE create_time >= ? AND item_count > 1 AND order_status NOT IN $skip LIMIT 50000");
                $st->execute([time() - 90 * 86400]);
                while (($j = $st->fetchColumn()) !== false) {
                    $b = [];
                    foreach (json_decode((string) $j, true) ?: [] as $it) {
                        $b[] = $bySku[trim((string) ($it['sku'] ?? ''))] ?? 0;
                    }
                    $baskets[] = $b;
                }
            } catch (Throwable) {
                // sàn này chưa có bảng đơn: bỏ qua
            }
        }
        $map = self::pairs($baskets);
        Settings::set('cross_sell', json_encode(['at' => time(), 'map' => (object) $map]));
        return $map;
    }

    /** Cron: dựng lại mỗi ngày. */
    public static function cron(): void
    {
        $s = json_decode((string) Settings::get('cross_sell', ''), true);
        if ((int) ($s['at'] ?? 0) < time() - 86400) {
            self::rebuild();
        }
    }
}

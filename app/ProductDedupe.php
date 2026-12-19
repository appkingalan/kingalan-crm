<?php
declare(strict_types=1);

/**
 * Sản phẩm trùng mã: nhóm các sản phẩm có Mã SKU / SKU TikTok / SKU Shopee trùng nhau (không phân biệt hoa thường).
 * Gộp = chuyển phiếu kho, dòng hàng trên đơn bán / đơn mua, quà khuyến mãi, dự án, booking KOL, chiến dịch nội dung,
 * bình luận sang sản phẩm giữ lại; điền ô còn trống từ sản phẩm bị gộp; sản phẩm bị gộp vào Thùng rác.
 */
final class ProductDedupe
{
    /** Bảng => cột trỏ về ka_products.id (chỉ id của CRM, không phải id sản phẩm TikTok). */
    public const REFS = ['ka_stock_moves' => 'product_id', 'ka_promotions' => 'gift_product_id', 'ka_projects' => 'product_id', 'ka_kol_bookings' => 'product_id', 'ce_campaigns' => 'product_id'];

    /** Bảng có cột items (JSON dòng hàng có product_id). */
    public const LINES = ['ka_orders', 'ka_purchase_orders'];

    /** @return list<array{codes:list<string>,rows:list<array>}> */
    public static function groups(int $limit = 50): array
    {
        $all = Records::query("SELECT p.id, p.sku, p.name, p.tiktok_sku, p.shopee_sku, p.status, p.price, p.created_at,
            (SELECT COALESCE(SUM(m.qty), 0) FROM ka_stock_moves m WHERE m.product_id = p.id) moves
            FROM ka_products p ORDER BY p.id");
        $parent = [];
        $find = static function (int $x) use (&$parent, &$find): int { return $parent[$x] === $x ? $x : ($parent[$x] = $find($parent[$x])); };
        $byCode = [];
        foreach ($all as $p) {
            $parent[(int) $p['id']] = (int) $p['id'];
        }
        foreach ($all as $p) {
            foreach (array_unique(array_filter(array_map(static fn ($c) => mb_strtolower(trim((string) $c)), [$p['sku'], $p['tiktok_sku'], $p['shopee_sku']]))) as $c) {
                if (isset($byCode[$c])) {
                    $parent[$find((int) $p['id'])] = $find($byCode[$c]);
                } else {
                    $byCode[$c] = (int) $p['id'];
                }
            }
        }
        $rows = $codes = [];
        foreach ($all as $p) {
            $r = $find((int) $p['id']);
            $rows[$r][] = $p;
        }
        $out = [];
        foreach ($rows as $g) {
            if (count($g) < 2) {
                continue;
            }
            $lines = self::lineCounts(array_map(static fn ($p) => (int) $p['id'], $g));
            foreach ($g as &$p) {
                $p['lines'] = $lines[(int) $p['id']] ?? 0;
            }
            unset($p);
            usort($g, static fn ($a, $b) => [($b['status'] === 'Đang bán') ? 1 : 0, (int) $b['lines'], -(int) $b['id']] <=> [($a['status'] === 'Đang bán') ? 1 : 0, (int) $a['lines'], -(int) $a['id']]);
            $c = [];
            foreach ($g as $p) {
                foreach ([$p['sku'], $p['tiktok_sku'], $p['shopee_sku']] as $x) {
                    $x = trim((string) $x);
                    if ($x !== '') {
                        $c[mb_strtolower($x)] ??= $x;
                    }
                }
            }
            $out[] = ['codes' => array_values($c), 'rows' => $g];
        }
        return array_slice($out, 0, $limit);
    }

    /** Số đơn bán + đơn mua có dòng hàng của từng sản phẩm. @param list<int> $ids @return array<int,int> */
    private static function lineCounts(array $ids): array
    {
        $n = [];
        foreach (self::LINES as $t) {
            foreach ($ids as $id) {
                $n[$id] = ($n[$id] ?? 0) + (int) Records::scalar("SELECT COUNT(*) FROM $t WHERE items LIKE ?", ['%"product_id":' . $id . ',%']);
            }
        }
        return $n;
    }

    /** Gộp $dup vào $keep. Trả về lỗi hoặc null. */
    public static function merge(int $keep, int $dup): ?string
    {
        if ($keep === $dup) {
            return 'Chọn 2 sản phẩm khác nhau.';
        }
        $d = Records::def('products');
        $k = Records::find('products', $keep);
        $x = Records::find('products', $dup);
        if (!$k || !$x) {
            return 'Không tìm thấy sản phẩm.';
        }
        $pdo = Records::pdo();
        $pdo->beginTransaction();
        try {
            $moved = 0;
            foreach (self::REFS as $t => $col) {
                try {
                    $st = $pdo->prepare("UPDATE $t SET $col = ? WHERE $col = ?");
                    $st->execute([$keep, $dup]);
                    $moved += $st->rowCount();
                } catch (PDOException $e) {
                    if (!str_contains($e->getMessage(), "doesn't exist")) {
                        throw $e;
                    }
                }
            }
            foreach (self::LINES as $t) {
                $st = $pdo->prepare("SELECT id, items FROM $t WHERE items LIKE ?");
                $st->execute(['%"product_id":' . $dup . ',%']);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $items = json_decode((string) $r['items'], true);
                    if (!is_array($items)) {
                        continue;
                    }
                    $hit = false;
                    foreach ($items as &$it) {
                        if ((int) ($it['product_id'] ?? 0) === $dup) {
                            $it['product_id'] = $keep;
                            $hit = true;
                        }
                    }
                    unset($it);
                    if ($hit) {
                        $pdo->prepare("UPDATE $t SET items = ? WHERE id = ?")->execute([json_encode($items, JSON_UNESCAPED_UNICODE), (int) $r['id']]);
                        $moved++;
                    }
                }
            }
            $pdo->prepare("UPDATE ka_comments SET record_id = ? WHERE entity = 'products' AND record_id = ?")->execute([$keep, $dup]);
            $sets = $args = [];
            foreach ($d['fields'] as $f => $def) {
                if ($f === 'sku' || !empty($def['readonly']) || !array_key_exists($f, $x)) {
                    continue;
                }
                if ($f === 'description' && trim((string) $x[$f]) !== '' && trim((string) $x[$f]) !== trim((string) $k[$f])) {
                    $sets[] = '`description` = ?';
                    $args[] = trim(trim((string) $k[$f]) . "\n[Gộp từ " . $x['sku'] . '] ' . trim((string) $x[$f]));
                } elseif ((($k[$f] ?? null) === null || $k[$f] === '') && ($x[$f] ?? null) !== null && $x[$f] !== '') {
                    $sets[] = "`$f` = ?";
                    $args[] = $x[$f];
                }
            }
            if ($sets) {
                $args[] = $keep;
                $pdo->prepare('UPDATE ka_products SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return 'Gộp lỗi: ' . $e->getMessage();
        }
        Records::delete('products', $dup);
        Records::log('sua', 'products', $keep, 'Gộp sản phẩm trùng mã ' . $x['sku'] . ' "' . $x['name'] . '" (#' . $dup . ') vào ' . $k['sku'] . ': chuyển ' . $moved . ' phiếu kho / đơn / liên kết, sản phẩm bị gộp vào Thùng rác');
        return null;
    }
}

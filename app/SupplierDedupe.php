<?php
declare(strict_types=1);

/**
 * Nhà cung cấp trùng: cùng số điện thoại (chuẩn hoá) hoặc cùng tên (bỏ dấu, bỏ khoảng trắng thừa).
 * Gộp = chuyển đơn mua, phiếu kho, bình luận sang NCC giữ lại; điền ô còn trống; NCC bị gộp vào Thùng rác.
 */
final class SupplierDedupe
{
    public const REFS = ['ka_purchase_orders', 'ka_stock_moves'];

    /** @return list<array{why:string,rows:list<array>}> */
    public static function groups(int $limit = 50): array
    {
        $all = Records::query("SELECT s.id, s.name, s.phone, s.contact, s.supplies, s.created_at,
            (SELECT COUNT(*) FROM ka_purchase_orders p WHERE p.supplier_id = s.id) pos,
            (SELECT COALESCE(SUM(p.total), 0) FROM ka_purchase_orders p WHERE p.supplier_id = s.id) spent
            FROM ka_suppliers s ORDER BY s.id");
        $by = [];
        foreach ($all as $s) {
            $p = CustomerView::phone($s['phone'] ?? '');
            $n = preg_replace('/\s+/', ' ', trim(Search::fold((string) $s['name'])));
            if ($p !== '') {
                $by['p:' . $p][] = $s;
            }
            if (mb_strlen((string) $n) >= 3) {
                $by['n:' . $n][] = $s;
            }
        }
        $out = $seen = [];
        foreach ($by as $k => $rows) {
            $rows = array_values(array_filter($rows, static fn ($r) => !isset($seen[(int) $r['id']])));
            if (count($rows) < 2) {
                continue;
            }
            foreach ($rows as $r) {
                $seen[(int) $r['id']] = true;
            }
            usort($rows, static fn ($a, $b) => [(int) $b['pos'], -(int) $b['id']] <=> [(int) $a['pos'], -(int) $a['id']]);
            $out[] = ['why' => str_starts_with($k, 'p:') ? 'Cùng số điện thoại ' . substr($k, 2) : 'Cùng tên "' . $rows[0]['name'] . '"', 'rows' => $rows];
        }
        return array_slice($out, 0, $limit);
    }

    /** Gộp $dup vào $keep. Trả về lỗi hoặc null. */
    public static function merge(int $keep, int $dup): ?string
    {
        if ($keep === $dup) {
            return 'Chọn 2 nhà cung cấp khác nhau.';
        }
        $d = Records::def('suppliers');
        $k = Records::find('suppliers', $keep);
        $x = Records::find('suppliers', $dup);
        if (!$k || !$x) {
            return 'Không tìm thấy nhà cung cấp.';
        }
        $pdo = Records::pdo();
        $pdo->beginTransaction();
        try {
            $moved = 0;
            foreach (self::REFS as $t) {
                $st = $pdo->prepare("UPDATE $t SET supplier_id = ? WHERE supplier_id = ?");
                $st->execute([$keep, $dup]);
                $moved += $st->rowCount();
            }
            $pdo->prepare("UPDATE ka_comments SET record_id = ? WHERE entity = 'suppliers' AND record_id = ?")->execute([$keep, $dup]);
            $sets = $args = [];
            foreach ($d['fields'] as $f => $def) {
                if (!empty($def['readonly']) || !array_key_exists($f, $x)) {
                    continue;
                }
                if ($f === 'note' && trim((string) $x[$f]) !== '' && trim((string) $x[$f]) !== trim((string) $k[$f])) {
                    $sets[] = '`note` = ?';
                    $args[] = trim(trim((string) $k[$f]) . "\n[Gộp từ " . $x['name'] . '] ' . trim((string) $x[$f]));
                } elseif ((($k[$f] ?? null) === null || $k[$f] === '') && ($x[$f] ?? null) !== null && $x[$f] !== '') {
                    $sets[] = "`$f` = ?";
                    $args[] = $x[$f];
                }
            }
            if ($sets) {
                $args[] = $keep;
                $pdo->prepare('UPDATE ka_suppliers SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return 'Gộp lỗi: ' . $e->getMessage();
        }
        Records::delete('suppliers', $dup);
        Records::log('sua', 'suppliers', $keep, 'Gộp nhà cung cấp trùng "' . $x['name'] . '" (#' . $dup . ') vào "' . $k['name'] . '": chuyển ' . $moved . ' đơn mua / phiếu kho, NCC bị gộp vào Thùng rác');
        return null;
    }
}

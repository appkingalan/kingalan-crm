<?php
declare(strict_types=1);

/**
 * Khách hàng trùng: nhóm theo số điện thoại (chuẩn hoá) hoặc cùng tên (bỏ dấu, bỏ khoảng trắng thừa).
 * Gộp = chuyển đơn hàng, cơ hội, phiếu thu/chi, phiếu CSKH, bình luận sang khách giữ lại; điền ô còn trống
 * từ khách bị gộp; khách bị gộp vào Thùng rác (khôi phục được).
 */
final class Dedupe
{
    /** Bảng có cột customer_id trỏ về khách hàng. */
    public const REFS = ['ka_orders', 'ka_deals', 'ka_transactions', 'ka_cskh_cases'];

    /** @return list<array{why:string,rows:list<array>}> */
    public static function groups(int $limit = 50): array
    {
        $all = Records::query("SELECT c.id, c.name, c.phone, c.email, c.province, c.owner, c.status, c.created_at,
            (SELECT COUNT(*) FROM ka_orders o WHERE o.customer_id = c.id) orders,
            (SELECT COALESCE(SUM(o.total),0) FROM ka_orders o WHERE o.customer_id = c.id AND o.status <> 'Đã huỷ') revenue
            FROM ka_customers c ORDER BY c.id");
        $byPhone = $byName = [];
        foreach ($all as $c) {
            $p = CustomerView::phone($c['phone'] ?? '');
            if ($p !== '') {
                $byPhone[$p][] = $c;
            }
            $n = preg_replace('/\s+/', ' ', trim(Search::fold((string) $c['name'])));
            if (mb_strlen((string) $n) >= 4) {
                $byName[$n][] = $c;
            }
        }
        $out = [];
        $seen = [];
        foreach ($byPhone as $p => $rows) {
            if (count($rows) > 1) {
                $out[] = ['why' => 'Cùng số điện thoại ' . $p, 'rows' => $rows];
                foreach ($rows as $r) {
                    $seen[(int) $r['id']] = true;
                }
            }
        }
        foreach ($byName as $rows) {
            $rows = array_values(array_filter($rows, static fn ($r) => !isset($seen[(int) $r['id']])));
            $phones = array_unique(array_filter(array_map(static fn ($r) => CustomerView::phone($r['phone'] ?? ''), $rows)));
            if (count($rows) > 1 && count($phones) <= 1) { // khác số điện thoại rõ ràng => có thể là 2 người cùng tên
                $out[] = ['why' => 'Cùng tên "' . $rows[0]['name'] . '"', 'rows' => $rows];
            }
        }
        foreach ($out as &$g) { // khách nhiều đơn / doanh số nhất lên đầu = gợi ý giữ lại
            usort($g['rows'], static fn ($a, $b) => [(int) $b['orders'], (float) $b['revenue'], -(int) $b['id']] <=> [(int) $a['orders'], (float) $a['revenue'], -(int) $a['id']]);
        }
        unset($g);
        return array_slice($out, 0, $limit);
    }

    /** Gộp $dup vào $keep. Trả về lỗi hoặc null. */
    public static function merge(int $keep, int $dup): ?string
    {
        if ($keep === $dup) {
            return 'Chọn 2 khách khác nhau.';
        }
        $d = Records::def('customers');
        $k = Records::find('customers', $keep);
        $x = Records::find('customers', $dup);
        if (!$k || !$x) {
            return 'Không tìm thấy khách hàng.';
        }
        $pdo = Records::pdo();
        $pdo->beginTransaction();
        try {
            $moved = 0;
            foreach (self::REFS as $t) {
                $st = $pdo->prepare("UPDATE $t SET customer_id = ? WHERE customer_id = ?");
                $st->execute([$keep, $dup]);
                $moved += $st->rowCount();
            }
            $pdo->prepare("UPDATE ka_comments SET record_id = ? WHERE entity = 'customers' AND record_id = ?")->execute([$keep, $dup]);
            $sets = [];
            $args = [];
            foreach ($d['fields'] as $f => $def) {
                if (!empty($def['readonly']) || $def['type'] === 'file' || !array_key_exists($f, $x)) {
                    continue;
                }
                if ($f === 'note' && trim((string) $x['note']) !== '' && trim((string) $x['note']) !== trim((string) $k['note'])) {
                    $sets[] = '`note` = ?';
                    $args[] = trim(trim((string) $k['note']) . "\n[Gộp từ " . $x['name'] . '] ' . trim((string) $x['note']));
                } elseif (($k[$f] ?? null) === null || $k[$f] === '') {
                    if (($x[$f] ?? null) !== null && $x[$f] !== '') {
                        $sets[] = "`$f` = ?";
                        $args[] = $x[$f];
                    }
                }
            }
            if ($sets) {
                $args[] = $keep;
                $pdo->prepare('UPDATE ka_customers SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return 'Gộp lỗi: ' . $e->getMessage();
        }
        Records::delete('customers', $dup);
        Records::log('sua', 'customers', $keep, 'Gộp khách trùng "' . $x['name'] . '" (#' . $dup . ') vào "' . $k['name'] . '": chuyển ' . $moved . ' đơn / cơ hội / phiếu, khách bị gộp vào Thùng rác');
        return null;
    }
}

<?php
declare(strict_types=1);

/**
 * Lãi gộp đơn hàng sỉ / offline: doanh thu hàng (tổng - phí ship) trừ giá vốn hiện tại của từng SKU.
 * Giá vốn là dữ liệu riêng tư: chỉ quản lý xem. SKU chưa có giá vốn được đếm riêng để biết số liệu thiếu.
 */
final class Profit
{
    /** @var array<int, ?float> */
    private static array $costs = [];

    private static function cost(int $pid): ?float
    {
        if (!array_key_exists($pid, self::$costs)) {
            $c = Records::query('SELECT cost FROM ka_products WHERE id = ?', [$pid])[0]['cost'] ?? null;
            self::$costs[$pid] = $c !== null && (float) $c > 0 ? (float) $c : null;
        }
        return self::$costs[$pid];
    }

    public static function reset(): void
    {
        self::$costs = [];
    }

    /** @return array{rev:float,cost:float,gp:float,pct:?float,missing:int,lines:list<array>} */
    public static function order(array $o): array
    {
        $items = json_decode((string) ($o['items'] ?? ''), true) ?: [];
        $rev = (float) ($o['total'] ?? 0) - (float) ($o['shipping'] ?? 0);
        $cost = 0.0;
        $missing = 0;
        $lines = [];
        foreach ($items as $i) {
            $c = self::cost((int) ($i['product_id'] ?? 0));
            $q = (float) ($i['qty'] ?? 0);
            if ($c === null) {
                $missing++;
            } else {
                $cost += $c * $q;
            }
            $lines[] = ['product_id' => (int) ($i['product_id'] ?? 0), 'name' => (string) ($i['name'] ?? ''), 'qty' => $q, 'price' => (float) ($i['price'] ?? 0), 'cost' => $c,
                'gp' => $c === null ? null : ((float) ($i['price'] ?? 0) - $c) * $q];
        }
        $gp = $rev - $cost;
        return ['rev' => $rev, 'cost' => $cost, 'gp' => $gp, 'pct' => $rev > 0 && !$missing ? round($gp * 100 / $rev, 1) : null, 'missing' => $missing, 'lines' => $lines];
    }

    /** Dòng bán dưới giá vốn: list "SKU: giá x < vốn y". */
    public static function belowCost(array $data): array
    {
        $out = [];
        foreach (json_decode((string) ($data['items'] ?? ''), true) ?: [] as $i) {
            $c = self::cost((int) ($i['product_id'] ?? 0));
            if ($c !== null && (float) ($i['price'] ?? 0) < $c) {
                $out[] = ($i['name'] ?? '#' . $i['product_id']) . ' giá ' . vnd((float) $i['price']) . ' < vốn ' . vnd($c);
            }
        }
        return $out;
    }

    /** Kiểm tra đơn sắp lưu: có dòng bán dưới giá vốn => nhắc (Lưu lần nữa để vẫn bán). Trả về lời nhắc hoặc null. */
    public static function check(array $data, ?array $old): ?string
    {
        if (($data['status'] ?? '') === 'Đã huỷ' || ($old && (string) ($old['items'] ?? '') === (string) ($data['items'] ?? ''))) {
            return null;
        }
        $bad = self::belowCost($data);
        if (!$bad) {
            return null;
        }
        $key = md5((string) $data['items']);
        if (($_SESSION['ka_cost_ok'] ?? '') !== $key) {
            $_SESSION['ka_cost_ok'] = $key;
            $mgr = Perm::isManager();
            return 'Có ' . count($bad) . ' dòng bán dưới giá vốn' . ($mgr ? ': ' . implode('; ', $bad) : ' (' . implode(', ', array_map(static fn ($b) => explode(' giá ', $b)[0], $bad)) . ')')
                . '. Kiểm tra lại đơn giá; nếu đúng là bán xả / khuyến mãi, bấm Lưu thêm lần nữa' . ($mgr ? '.' : ' (quản lý sẽ được báo).');
        }
        unset($_SESSION['ka_cost_ok']);
        Hooks::skip('bán dưới giá vốn');
        if (!Perm::isManager()) {
            $me = Perm::me()['username'] ?? '';
            foreach (Records::query("SELECT username FROM users WHERE level IN ('admin', 'manager') AND active = 1") as $u) {
                Notify::send($u['username'], 'wallet', (Users::names()[$me] ?? $me) . ' lên đơn có ' . count($bad) . ' dòng dưới giá vốn: ' . implode('; ', $bad) . '.', url('ql', ['e' => 'orders']));
            }
        }
        return null;
    }

    /** Lãi gộp các đơn (trừ huỷ) trong tháng $ym (Y-m). */
    public static function month(?string $ym = null, ?string $owner = null): array
    {
        $ym ??= date('Y-m');
        $sql = "SELECT id, code, customer_id, order_date, items, total, shipping, owner FROM ka_orders WHERE status <> 'Đã huỷ' AND order_date >= ? AND order_date < ?";
        $args = [$ym . '-01', date('Y-m-01', strtotime($ym . '-01 +1 month'))];
        if ($owner !== null) {
            $sql .= ' AND owner = ?';
            $args[] = $owner;
        }
        $sum = ['rev' => 0.0, 'cost' => 0.0, 'gp' => 0.0, 'orders' => 0, 'missing' => 0];
        $prod = $low = [];
        $names = Records::options('products');
        foreach (Records::query($sql, $args) as $o) {
            $p = self::order($o);
            $sum['orders']++;
            $sum['rev'] += $p['rev'];
            $sum['cost'] += $p['cost'];
            $sum['gp'] += $p['gp'];
            $sum['missing'] += $p['missing'] ? 1 : 0;
            foreach ($p['lines'] as $l) {
                if ($l['gp'] === null) {
                    continue;
                }
                $prod[$l['product_id']] ??= ['name' => $names[$l['product_id']] ?? $l['name'], 'qty' => 0.0, 'rev' => 0.0, 'gp' => 0.0];
                $prod[$l['product_id']]['qty'] += $l['qty'];
                $prod[$l['product_id']]['rev'] += $l['qty'] * $l['price'];
                $prod[$l['product_id']]['gp'] += $l['gp'];
            }
            if ($p['pct'] !== null && $p['pct'] < 15) {
                $low[] = ['id' => (int) $o['id'], 'code' => (string) $o['code'], 'customer_id' => (int) $o['customer_id'], 'pct' => $p['pct'], 'gp' => $p['gp'], 'rev' => $p['rev']];
            }
        }
        uasort($prod, static fn ($a, $b) => $b['gp'] <=> $a['gp']);
        usort($low, static fn ($a, $b) => $a['pct'] <=> $b['pct']);
        $sum['pct'] = $sum['rev'] > 0 ? round($sum['gp'] * 100 / $sum['rev'], 1) : null;
        return $sum + ['products' => $prod, 'low' => $low, 'ym' => $ym];
    }

    /** Biểu mẫu sản phẩm: giá bán lẻ / giá sỉ thấp hơn giá vốn => nhắc 1 lần (Lưu thêm lần nữa để vẫn lưu, vd. xả hàng). */
    public static function checkProduct(array $data, ?array $old): ?string
    {
        if (($_POST['e'] ?? '') !== 'products' || ($_SESSION['ka_price_low_ok'] ?? null) === true) {
            return null; // chỉ khi người sửa ở biểu mẫu; đồng bộ sàn không chặn
        }
        $cost = (float) (array_key_exists('cost', $data) ? $data['cost'] : ($old['cost'] ?? 0));
        if ($cost <= 0) {
            return null;
        }
        $changed = !$old;
        foreach (['price', 'wholesale_price', 'cost'] as $k) {
            if ($old && array_key_exists($k, $data) && (float) $data[$k] !== (float) ($old[$k] ?? 0)) {
                $changed = true;
            }
        }
        if (!$changed) {
            return null;
        }
        $unit = trim((string) ($data['unit'] ?? $old['unit'] ?? '')) ?: 'đơn vị';
        $bad = [];
        foreach (['price' => 'Giá bán lẻ', 'wholesale_price' => 'Giá sỉ / đại lý'] as $k => $lbl) {
            $v = (float) (array_key_exists($k, $data) ? $data[$k] : ($old[$k] ?? 0));
            if ($v > 0 && $v < $cost) {
                $bad[] = $lbl . ' ' . vnd($v) . ' (lỗ ' . vnd($cost - $v) . ' mỗi ' . $unit . ')';
            }
        }
        if (!$bad) {
            return null;
        }
        $key = md5(json_encode([$data['sku'] ?? '', $data['price'] ?? '', $data['wholesale_price'] ?? '', $cost]));
        if (($_SESSION['ka_price_low_ok'] ?? '') === $key) {
            unset($_SESSION['ka_price_low_ok']); Hooks::skip('giá bán thấp hơn giá vốn');
            return null;
        }
        $_SESSION['ka_price_low_ok'] = $key;
        return implode(', ', $bad) . ' thấp hơn giá vốn ' . vnd($cost) . '. Nếu đúng ý (xả hàng, quà tặng), bấm Lưu thêm lần nữa.';
    }
}

<?php
declare(strict_types=1);

/**
 * Hoa hồng nhân viên bán (đơn sỉ / offline theo "Nhân viên bán"): % theo doanh số, tiền đã thu hoặc lãi gộp,
 * mức chung + mức riêng từng người. Cài trong ka_settings sales_comm; tính trên bảng Thành tích bán hàng.
 */
final class Commission
{
    public const BASES = ['doanh_so' => 'Doanh số', 'da_thu' => 'Tiền đã thu', 'lai_gop' => 'Lãi gộp'];

    /** @return array{base: string, pct: float, users: array<string, float>} */
    public static function conf(): array
    {
        $c = json_decode((string) Settings::get('sales_comm', ''), true);
        $c = is_array($c) ? $c : [];
        $users = [];
        foreach ((array) ($c['users'] ?? []) as $u => $p) {
            if (is_numeric($p) && (float) $p >= 0) {
                $users[(string) $u] = (float) $p;
            }
        }
        return ['base' => isset(self::BASES[$c['base'] ?? '']) ? $c['base'] : 'doanh_so', 'pct' => max(0, (float) ($c['pct'] ?? 0)), 'users' => $users];
    }

    public static function active(): bool
    {
        $c = self::conf();
        return $c['pct'] > 0 || array_filter($c['users']) !== [];
    }

    public static function canSet(): bool
    {
        return Perm::isAdmin() || CashBook::canSet();
    }

    public static function rate(string $user): float
    {
        $c = self::conf();
        return $c['users'][$user] ?? $c['pct'];
    }

    /** Hoa hồng của 1 dòng SalesBoard::month(); null = chưa tính được (lãi gộp khi chưa có giá vốn). */
    public static function of(array $r): ?float
    {
        $c = self::conf();
        $base = match ($c['base']) { 'da_thu' => (float) $r['paid'], 'lai_gop' => (float) $r['cost'] > 0 ? (float) $r['gp'] : null, default => (float) $r['rev'] };
        return $base === null ? null : round(max(0, $base) * self::rate((string) $r['user']) / 100);
    }

    /** @param array<string, mixed> $in base, pct, u[username] => % (trống = theo mức chung) */
    public static function set(array $in): array
    {
        $num = static fn ($v): ?float => trim((string) $v) === '' ? null : (float) str_replace(',', '.', (string) $v);
        $pct = min(100, max(0, (float) $num($in['pct'] ?? 0)));
        $users = [];
        foreach ((array) ($in['u'] ?? []) as $u => $v) {
            $p = $num($v);
            if ($p !== null && preg_match('/^[\w.@-]{1,64}$/u', (string) $u)) {
                $users[(string) $u] = min(100, max(0, $p));
            }
        }
        $c = ['base' => isset(self::BASES[$in['base'] ?? '']) ? (string) $in['base'] : 'doanh_so', 'pct' => $pct, 'users' => $users];
        Settings::set('sales_comm', json_encode($c, JSON_UNESCAPED_UNICODE));
        return $c;
    }
}

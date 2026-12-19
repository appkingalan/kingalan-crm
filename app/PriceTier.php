<?php
declare(strict_types=1);

/**
 * Chính sách giá theo loại khách: mỗi loại (Khách lẻ, Đại lý, Nhà phân phối, Spa...) lấy giá lẻ hoặc giá sỉ
 * của sản phẩm rồi trừ thêm % chiết khấu. Dùng để tự điền đơn giá khi lên đơn (sau giá lần trước của chính khách đó).
 * Cài trong ka_settings price_tiers.
 */
final class PriceTier
{
    /** Loại khách mặc định lấy giá lẻ; còn lại lấy giá sỉ. */
    private const RETAIL = ['Khách lẻ', 'Doanh nghiệp'];

    /** @return list<string> */
    public static function kinds(): array
    {
        return Records::def('customers')['fields']['kind']['options'] ?? [];
    }

    /** @return array<string, array{base:string,pct:float}> */
    public static function conf(): array
    {
        $c = json_decode((string) Settings::get('price_tiers', ''), true);
        $c = is_array($c) ? $c : [];
        $out = [];
        foreach (self::kinds() as $k) {
            $r = is_array($c[$k] ?? null) ? $c[$k] : [];
            $out[$k] = ['base' => in_array($r['base'] ?? '', ['le', 'si'], true) ? (string) $r['base'] : (in_array($k, self::RETAIL, true) ? 'le' : 'si'),
                'pct' => min(90.0, max(0.0, (float) ($r['pct'] ?? 0)))];
        }
        return $out;
    }

    public static function set(array $in): array
    {
        $c = [];
        foreach (self::kinds() as $i => $k) {
            $c[$k] = ['base' => ($in['base'][$i] ?? '') === 'le' ? 'le' : 'si', 'pct' => min(90.0, max(0.0, (float) str_replace(',', '.', (string) ($in['pct'][$i] ?? 0))))];
        }
        Settings::set('price_tiers', json_encode($c, JSON_UNESCAPED_UNICODE));
        return self::conf();
    }

    /** @return array{kind:string,base:string,pct:float} */
    public static function forCustomer(int $customerId): array
    {
        $kind = $customerId ? (string) (Records::query('SELECT kind FROM ka_customers WHERE id = ?', [$customerId])[0]['kind'] ?? '') : '';
        $c = self::conf();
        return ['kind' => $kind] + ($c[$kind] ?? ['base' => 'si', 'pct' => 0.0]);
    }

    /** Giá theo chính sách: giá lẻ hoặc sỉ (sỉ trống thì lấy lẻ) − % chiết khấu, làm tròn trăm đồng. */
    public static function price(float $retail, float $wholesale, array $tier): float
    {
        $base = $tier['base'] === 'le' ? $retail : ($wholesale > 0 ? $wholesale : $retail);
        return $base > 0 ? round($base * (100 - (float) $tier['pct']) / 100, -2) : 0.0;
    }

    public static function label(array $t): string
    {
        return ($t['base'] === 'le' ? 'Giá lẻ' : 'Giá sỉ') . ($t['pct'] > 0 ? ' − ' . rtrim(rtrim(number_format($t['pct'], 1, ',', ''), '0'), ',') . '%' : '');
    }
}

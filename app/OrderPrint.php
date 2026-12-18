<?php
declare(strict_types=1);

/**
 * In đơn hàng (?p=in-don&id=&mau=hoa-don|giao-hang): hoá đơn bán hàng / phiếu giao hàng khổ A5, đọc số liệu thật của đơn.
 * Thông tin công ty ở đầu phiếu lưu trong ka_settings company_info (quản trị sửa ngay trên trang in).
 */
final class OrderPrint
{
    public const FIELDS = ['name' => 'Tên công ty', 'address' => 'Địa chỉ', 'phone' => 'Điện thoại', 'tax' => 'Mã số thuế', 'bank' => 'Tài khoản ngân hàng'];

    /** @return array<string,string> */
    public static function company(): array
    {
        $c = json_decode((string) Settings::get('company_info'), true);
        $c = is_array($c) ? $c : [];
        $out = [];
        foreach (array_keys(self::FIELDS) as $k) {
            $out[$k] = trim((string) ($c[$k] ?? ''));
        }
        if ($out['name'] === '') {
            $out['name'] = 'KING ALAN GROUP';
        }
        return $out;
    }

    public static function saveCompany(array $in): void
    {
        $c = [];
        foreach (array_keys(self::FIELDS) as $k) {
            $c[$k] = mb_substr(trim((string) ($in[$k] ?? '')), 0, 200);
        }
        Settings::set('company_info', json_encode($c, JSON_UNESCAPED_UNICODE));
    }

    /** Đọc số tiền bằng chữ tiếng Việt: 1.250.000 => "Một triệu hai trăm năm mươi nghìn đồng". */
    public static function words(float|int $n): string
    {
        $n = (int) round(abs((float) $n));
        if ($n === 0) {
            return 'Không đồng';
        }
        $units = ['', ' nghìn', ' triệu', ' tỷ', ' nghìn tỷ', ' triệu tỷ'];
        $groups = [];
        while ($n > 0) {
            $groups[] = $n % 1000;
            $n = intdiv($n, 1000);
        }
        $parts = [];
        $top = count($groups) - 1;
        for ($i = $top; $i >= 0; $i--) {
            $g = $groups[$i];
            if ($g === 0) {
                continue;
            }
            $parts[] = self::three($g, $i < $top) . $units[$i];
        }
        $s = implode(' ', $parts) . ' đồng';
        return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
    }

    /** Đọc 1 nhóm 3 chữ số; $full = có nhóm lớn hơn đứng trước (đọc đủ "không trăm", "lẻ"). */
    private static function three(int $g, bool $full): string
    {
        $d = ['không', 'một', 'hai', 'ba', 'bốn', 'năm', 'sáu', 'bảy', 'tám', 'chín'];
        $h = intdiv($g, 100);
        $t = intdiv($g % 100, 10);
        $u = $g % 10;
        $w = [];
        if ($h > 0 || $full) {
            $w[] = $d[$h] . ' trăm';
        }
        if ($t > 1) {
            $w[] = $d[$t] . ' mươi';
        } elseif ($t === 1) {
            $w[] = 'mười';
        } elseif ($u > 0 && ($h > 0 || $full)) {
            $w[] = 'lẻ';
        }
        if ($u > 0) {
            $w[] = match (true) {
                $u === 1 && $t > 1 => 'mốt',
                $u === 4 && $t > 1 => 'tư',
                $u === 5 && $t > 0 => 'lăm',
                default => $d[$u],
            };
        }
        return implode(' ', $w);
    }
}

<?php
declare(strict_types=1);

/** Âm lịch Việt Nam (múi giờ +7), thuật toán Hồ Ngọc Đức. Dùng để tính Tết, Giỗ Tổ, Trung thu cho mọi năm. */
final class LunarVn
{
    private const TZ = 7.0;

    private static function newMoon(int $k): int
    {
        $t = $k / 1236.85;
        $t2 = $t * $t;
        $t3 = $t2 * $t;
        $dr = M_PI / 180;
        $jd = 2415020.75933 + 29.53058868 * $k + 0.0001178 * $t2 - 0.000000155 * $t3 + 0.00033 * sin((166.56 + 132.87 * $t - 0.009173 * $t2) * $dr);
        $m = 359.2242 + 29.10535608 * $k - 0.0000333 * $t2 - 0.00000347 * $t3;
        $mp = 306.0253 + 385.81691806 * $k + 0.0107306 * $t2 + 0.00001236 * $t3;
        $f = 21.2964 + 390.67050646 * $k - 0.0016528 * $t2 - 0.00000239 * $t3;
        $c = (0.1734 - 0.000393 * $t) * sin($m * $dr) + 0.0021 * sin(2 * $dr * $m) - 0.4068 * sin($mp * $dr) + 0.0161 * sin($dr * 2 * $mp)
            - 0.0004 * sin($dr * 3 * $mp) + 0.0104 * sin($dr * 2 * $f) - 0.0051 * sin($dr * ($m + $mp)) - 0.0074 * sin($dr * ($m - $mp))
            + 0.0004 * sin($dr * (2 * $f + $m)) - 0.0004 * sin($dr * (2 * $f - $m)) - 0.0006 * sin($dr * (2 * $f + $mp)) + 0.0010 * sin($dr * (2 * $f - $mp)) + 0.0005 * sin($dr * (2 * $mp + $m));
        $delta = $t < -11 ? 0.001 + 0.000839 * $t + 0.0002261 * $t2 - 0.00000845 * $t3 - 0.000000081 * $t * $t3 : -0.000278 + 0.000265 * $t + 0.000262 * $t2;
        return (int) floor($jd + $c - $delta + 0.5 + self::TZ / 24);
    }

    /** Cung hoàng đạo mặt trời (0–11) lúc 0h ngày Julius $jdn. */
    private static function sun(int $jdn): int
    {
        $t = ($jdn - 2451545.5 - self::TZ / 24) / 36525;
        $t2 = $t * $t;
        $dr = M_PI / 180;
        $m = 357.52910 + 35999.05030 * $t - 0.0001559 * $t2 - 0.00000048 * $t * $t2;
        $l = 280.46645 + 36000.76983 * $t + 0.0003032 * $t2 + (1.914600 - 0.004817 * $t - 0.000014 * $t2) * sin($dr * $m)
            + (0.019993 - 0.000101 * $t) * sin($dr * 2 * $m) + 0.000290 * sin($dr * 3 * $m);
        $l *= $dr;
        $l -= M_PI * 2 * floor($l / (M_PI * 2));
        return (int) floor($l / M_PI * 6);
    }

    /** Ngày đầu tháng 11 âm của năm dương $y. */
    private static function month11(int $y): int
    {
        $k = (int) floor((self::jd(31, 12, $y) - 2415021) / 29.530588853);
        $nm = self::newMoon($k);
        return self::sun($nm) >= 9 ? self::newMoon($k - 1) : $nm;
    }

    /** Ngày dương (Y-m-d) của ngày $d tháng $m âm lịch (tháng thường) năm âm $y. */
    public static function toSolar(int $d, int $m, int $y): string
    {
        [$a, $b] = $m < 11 ? [self::month11($y - 1), self::month11($y)] : [self::month11($y), self::month11($y + 1)];
        $k = (int) floor(0.5 + ($a - 2415021.076998695) / 29.530588853);
        $off = $m - 11 < 0 ? $m + 1 : $m - 11;
        if ($b - $a > 365) { // năm có tháng nhuận
            $i = 1;
            $arc = self::sun(self::newMoon($k + 1));
            do {
                $last = $arc;
                $i++;
                $arc = self::sun(self::newMoon($k + $i));
            } while ($arc !== $last && $i < 14);
            if ($off >= $i - 1) {
                $off++;
            }
        }
        return gmdate('Y-m-d', (self::newMoon($k + $off) + $d - 1 - 2440588) * 86400);
    }

    /** Số ngày Julius của một ngày dương lịch. */
    private static function jd(int $d, int $m, int $y): int
    {
        return intdiv(gmmktime(0, 0, 0, $m, $d, $y), 86400) + 2440588;
    }
}

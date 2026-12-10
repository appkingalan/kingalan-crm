<?php
/**
 * Nhân vật chibi + vị trí phòng trong văn phòng 3D – dùng chung cho văn phòng 3D (office.js) và trang hồ sơ.
 * Cách xếp phòng ở đây là nguồn duy nhất: office.php gửi sẵn 'room' của từng nhân sự cho office.js.
 */

/** Các phòng/khu vực của văn phòng 3D (id => tên), lấy từ navigation.php. */
function office_rooms(): array
{
    static $rooms = null;
    if ($rooms === null) {
        $nav = require APP_PATH . '/navigation.php';
        $rooms = [];
        foreach ($nav['rooms'] ?? [] as $r) {
            $rooms[$r['id']] = $r;
        }
    }
    return $rooms;
}

/**
 * Phòng làm việc trong văn phòng 3D của một nhân sự, theo phòng ban (và chức vụ / mã NV nếu có).
 * @return array{id:string,label:string,page:string}
 */
function office_room_of(?string $department, ?string $position = null, ?string $code = null): array
{
    $d = mb_strtolower((string) $department);
    $p = mb_strtolower((string) $position);
    $has = static fn (string $s, array $words): bool => (bool) array_filter($words, static fn ($w) => str_contains($s, $w));
    $id = match (true) {
        $code === 'KA000' || preg_match('/(^|\W)ceo(\W|$)/u', $p) || str_contains($p, 'tổng giám đốc') || str_contains($d, 'ban điều hành') => 'ceo',
        (bool) preg_match('/(^|\W)cfo(\W|$)/u', $p) || str_contains($p, 'giám đốc tài chính') || str_contains($d, 'tài chính') => 'cfo',
        str_contains($d, 'kế toán') => 'ketoan',
        str_contains($d, 'kho') => 'khovan',
        $has($d, ['design', 'thiết kế']) => 'design',
        $has($d, ['mcn', 'kol', 'koc', 'affiliate']) => 'kol',
        $has($d, ['ecommerce', 'thương mại điện tử', 'tmđt']) => 'tmdt',
        str_contains($d, 'media') => 'media',
        str_contains($d, 'marketing') => 'marketing',
        $has($d, ['chăm sóc', 'cskh']) => 'cskh',
        $has($d, ['lễ tân', 'hành chính']) => 'sanh',
        default => 'chung',
    };
    $room = office_rooms()[$id] ?? ['name' => $id, 'page' => 'office'];
    return ['id' => $id, 'label' => $room['name'], 'page' => $room['page']];
}

/** Trộn màu giống shade() trong office.js. */
function chibi_shade(string $hex, float $f): string
{
    $n = hexdec(ltrim($hex, '#'));
    $ch = array_map(static function ($v) use ($f) {
        $v = $f >= 1 ? $v + (255 - $v) * ($f - 1) : $v * $f;
        return (int) round(max(0, min(255, $v)));
    }, [$n >> 16, ($n >> 8) & 255, $n & 255]);
    return sprintf('rgb(%d,%d,%d)', ...$ch);
}

/**
 * SVG nhân vật chibi đứng, cùng kiểu với văn phòng 3D.
 * $person: name, code, department, position, gender (tuỳ chọn), online (tuỳ chọn).
 * $size: chiều cao hiển thị (px).
 */
function chibi_svg(array $person, int $size = 96): string
{
    $suits = ['#1e2d52', '#f4f6fa', '#2b2f3a', '#25365f', '#4b515e', '#1f4f4a'];
    $key = (string) ($person['code'] ?? '') !== '' ? (string) $person['code'] : (string) ($person['name'] ?? '');
    $h = 0;
    foreach (mb_str_split($key) as $c) {
        $h = ($h * 31 + mb_ord($c)) & 0xFFFFFFFF;
    }
    $suit = $suits[$h % count($suits)];
    if (($person['room'] ?? null) === 'ceo' || ($person['code'] ?? '') === 'KA000') {
        $suit = '#18233f';
    }
    $female = isset($person['gender']) && preg_match('/nữ|female|^f$/iu', (string) $person['gender']);
    $skin = '#f7d6bd';
    $hair = '#2a211d';
    $pants = '#1a2440';
    $shirt = '#f4f6fa';
    $arm = chibi_shade($suit, 0.85);
    $top = -13;
    $hy = $top - 29;
    $o = [];
    $o[] = '<ellipse cx="0" cy="0" rx="10" ry="4" fill="rgba(10,15,30,.28)"/>';
    $o[] = "<rect x=\"-5.5\" y=\"-15\" width=\"4.6\" height=\"14\" rx=\"2\" fill=\"$pants\"/><rect x=\"0.9\" y=\"-15\" width=\"4.6\" height=\"14\" rx=\"2\" fill=\"$pants\"/>";
    $o[] = '<ellipse cx="-3.2" cy="-1" rx="3.4" ry="1.8" fill="#111"/><ellipse cx="3.2" cy="-1" rx="3.4" ry="1.8" fill="#111"/>';
    $o[] = sprintf('<rect x="-11" y="%s" width="5" height="14" rx="2.5" fill="%s"/><rect x="6" y="%s" width="5" height="14" rx="2.5" fill="%s"/>', $top - 17, $arm, $top - 17, $arm);
    $o[] = sprintf('<rect x="-8.5" y="%s" width="17" height="19" rx="6" fill="%s"/>', $top - 19, $suit);
    if ($suit !== $shirt) {
        $o[] = sprintf('<polygon points="-3.6,%1$s 3.6,%1$s 0,%2$s" fill="%3$s"/>', $top - 19, $top - 11, $shirt);
        $o[] = sprintf('<polygon points="-1,%1$s 1,%1$s 1.4,%2$s 0,%3$s -1.4,%2$s" fill="#b0263a"/>', $top - 17, $top - 11, $top - 9.5);
    } else {
        $o[] = sprintf('<rect x="-1" y="%s" width="2" height="9" fill="#1e2d52"/>', $top - 18);
    }
    if ($female) {
        $o[] = sprintf('<rect x="-11.5" y="%s" width="23" height="17" rx="8" fill="%s"/>', $hy - 4, $hair);
    }
    $o[] = "<circle cx=\"0\" cy=\"$hy\" r=\"10.5\" fill=\"$skin\"/>";
    $o[] = sprintf('<path d="M-11,%1$s C-12,%2$s 12,%3$s 11,%1$s C8,%4$s 2,%5$s -3,%6$s C-6,%4$s -9,%7$s -11,%1$sZ" fill="%8$s"/>',
        $hy + 1, $hy - 12, $hy - 14, $hy - 5, $hy - 7, $hy - 6, $hy - 3, $hair);
    $o[] = sprintf('<circle cx="-3.6" cy="%1$s" r="1.35" fill="#2b2b33"/><circle cx="3.6" cy="%1$s" r="1.35" fill="#2b2b33"/>', $hy + 1.5);
    $o[] = sprintf('<ellipse cx="-6" cy="%1$s" rx="1.8" ry="1" fill="#f3a3a3" opacity=".6"/><ellipse cx="6" cy="%1$s" rx="1.8" ry="1" fill="#f3a3a3" opacity=".6"/>', $hy + 4.6);
    $o[] = sprintf('<path d="M-1.8,%s Q0,%s 1.8,%s" stroke="#9a5a4a" stroke-width=".9" fill="none" stroke-linecap="round"/>', $hy + 5.2, $hy + 6.6, $hy + 5.2);
    if (!empty($person['online'])) {
        $o[] = sprintf('<circle cx="9.5" cy="%s" r="3.4" fill="#35d07f" stroke="#fff" stroke-width="1.2"/>', $hy - 9.5);
    }
    $w = (int) round($size * 30 / 62);
    $label = e((string) ($person['name'] ?? 'Nhân sự'));
    return "<svg class=\"chibi\" xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"-15 -56 30 62\" width=\"$w\" height=\"$size\" role=\"img\" aria-label=\"$label\">" . implode('', $o) . '</svg>';
}

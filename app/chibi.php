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
        (bool) preg_match('/(^|\W)cfo(\W|$)/u', $p) || str_contains($p, 'giám đốc tài chính') || $has($d, ['tài chính', 'kế toán']) => 'cfo',
        $has($d, ['kho', 'logistics', 'vận chuyển']) => 'khovan',
        $has($d, ['design', 'thiết kế', 'sáng tạo']) => 'design',
        $has($d, ['mcn', 'kol', 'koc', 'affiliate']) => 'kol',
        $has($d, ['ecommerce', 'thương mại điện tử', 'tmđt']) => 'tmdt',
        $has($d, ['studio']) || Records::isLiveDept($d) => 'live',
        $has($d, ['media', 'thương hiệu', 'truyền thông', 'nội dung']) => 'media',
        str_contains($d, 'marketing') => 'marketing',
        $has($d, ['chăm sóc', 'cskh']) => 'cskh',
        $has($d, ['data', 'dữ liệu', 'phân tích', 'công nghệ']) || (bool) preg_match('/(^|\W)(ai|it)(\W|$)/u', $d) => 'data',
        $has($d, ['r&d', 'sản phẩm', 'nghiên cứu']) => 'rd',
        $has($d, ['chiến lược', 'dự án']) => 'chienluoc',
        $has($d, ['nhân sự', 'hành chính', 'lễ tân', 'hr']) => 'nhansu',
        default => 'chung',
    };
    $room = office_rooms()[$id] ?? ['name' => $id, 'page' => 'office'];
    return ['id' => $id, 'label' => $room['name'], 'page' => $room['page'], 'q' => $room['q'] ?? []];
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
 * SVG nhân vật chibi đứng, cùng kiểu với Trung tâm điều hành (office.js, drawPose 'stand'):
 * nhân viên áo sơ mi trắng + thẻ tên vàng, trưởng phòng / CEO / CFO mặc vest.
 * $person: name, code, department, position, gender (tuỳ chọn), online (tuỳ chọn).
 * $size: chiều cao hiển thị (px).
 */
function chibi_svg(array $person, int $size = 96): string
{
    $key = (string) ($person['code'] ?? '') !== '' ? (string) $person['code'] : (string) ($person['name'] ?? '');
    $h = 0;
    foreach (mb_str_split($key) as $c) {
        $h = ($h * 31 + mb_ord($c)) & 0xFFFFFFFF;
    }
    $name = (string) ($person['name'] ?? '');
    $rest = implode(' ', array_slice(preg_split('/\s+/u', trim($name)) ?: [], 1));
    $female = isset($person['gender']) && $person['gender'] !== null && $person['gender'] !== ''
        ? (bool) preg_match('/nữ|female|^f$/iu', (string) $person['gender'])
        : (bool) preg_match('/thị|thuý|thủy|thùy|linh|nhi|duyên|my|yến|vy|thảo|hương|lan|trang|ngọc/iu', $rest);
    $ceo = ($person['room'] ?? null) === 'ceo' || ($person['code'] ?? '') === 'KA000';
    $lead = $ceo || preg_match('/trưởng|giám đốc|ceo|cfo|quản lý|leader|director/iu', (string) ($person['position'] ?? ''));
    $hairs = ['#231b17', '#2f221b', '#3a2a20', '#1b1716', '#4a3326'];
    $shirts = ['#f7f8fb', '#f7f8fb', '#eef3ff', '#fff6ea'];
    $hair = $hairs[$h % 5];
    $shirt = $shirts[$h % 4];
    $pants = $female && $h % 2 ? '#1f2a44' : '#1b1e27';
    $suit = $ceo ? '#14161d' : ($lead ? ['#1e2d52', '#2b2f3a', '#1f3b37'][$h % 3] : null);
    $tie = $ceo ? '#e7b64a' : '#b0263a';
    $skin = '#f9dcc4';
    $arm = $suit ? chibi_shade($suit, 0.85) : chibi_shade($shirt, 0.88);
    $top = -14;
    $hy = $top - 30;
    $o = [];
    $o[] = '<ellipse cx="0" cy="0" rx="9" ry="3.6" fill="rgba(0,0,0,.28)"/>';
    $o[] = "<rect x=\"-5.2\" y=\"-15\" width=\"4.4\" height=\"14\" rx=\"2\" fill=\"$pants\"/><rect x=\"0.8\" y=\"-15\" width=\"4.4\" height=\"14\" rx=\"2\" fill=\"$pants\"/>";
    $o[] = '<ellipse cx="-3" cy="-1" rx="3.2" ry="1.7" fill="#0c0c0e"/><ellipse cx="3" cy="-1" rx="3.2" ry="1.7" fill="#0c0c0e"/>';
    $o[] = sprintf('<rect x="-10.6" y="%1$s" width="4.8" height="14" rx="2.4" fill="%2$s"/><rect x="5.8" y="%1$s" width="4.8" height="14" rx="2.4" fill="%2$s"/>', $top - 17, $arm);
    $o[] = sprintf('<circle cx="-8.2" cy="%1$s" r="2.2" fill="%2$s"/><circle cx="8.2" cy="%1$s" r="2.2" fill="%2$s"/>', $top - 3.5, $skin);
    $o[] = sprintf('<rect x="-8.2" y="%s" width="16.4" height="18.5" rx="6" fill="%s"/>', $top - 19, $suit ?? $shirt);
    if ($suit) {
        $o[] = sprintf('<polygon points="-3.4,%1$s 3.4,%1$s 0,%2$s" fill="#f7f8fb"/>', $top - 19, $top - 11);
        $o[] = sprintf('<polygon points="-1,%1$s 1,%1$s 1.4,%2$s 0,%3$s -1.4,%2$s" fill="%4$s"/>', $top - 17.5, $top - 11.5, $top - 10, $tie);
    } else {
        $o[] = sprintf('<path d="M-3.6,%1$s L0,%2$s L3.6,%1$s" stroke="#c9ccd4" stroke-width="1" fill="none"/>', $top - 19, $top - 15);
        $o[] = sprintf('<rect x="2.2" y="%s" width="3.6" height="4.4" rx="0.8" fill="#e7b64a"/>', $top - 14);
    }
    if ($female) {
        $o[] = sprintf('<path d="M-11.5,%1$s Q-13,%2$s -8,%3$s L8,%3$s Q13,%2$s 11.5,%1$s Z" fill="%4$s"/>', $hy - 2, $hy + 14, $hy + 15, $hair);
    }
    $o[] = "<circle cx=\"0\" cy=\"$hy\" r=\"11\" fill=\"$skin\"/>";
    $o[] = sprintf('<path d="M-11.4,%1$s C-12.4,%2$s 12.4,%3$s 11.4,%1$s C8.6,%4$s 2.4,%5$s -3,%6$s C-6.4,%7$s -9.4,%8$s -11.4,%1$sZ" fill="%9$s"/>',
        $hy + 1, $hy - 13, $hy - 15, $hy - 5, $hy - 7.4, $hy - 6.2, $hy - 5.2, $hy - 3, $hair);
    $o[] = sprintf('<ellipse cx="-3.8" cy="%1$s" rx="1.4" ry="1.7" fill="#24242c"/><ellipse cx="3.8" cy="%1$s" rx="1.4" ry="1.7" fill="#24242c"/>', $hy + 1.6);
    $o[] = sprintf('<ellipse cx="-6.4" cy="%1$s" rx="1.9" ry="1" fill="#f3a3a3" opacity=".6"/><ellipse cx="6.4" cy="%1$s" rx="1.9" ry="1" fill="#f3a3a3" opacity=".6"/>', $hy + 4.8);
    $o[] = sprintf('<path d="M-1.8,%s Q0,%s 1.8,%s" stroke="#9a5a4a" stroke-width=".9" fill="none" stroke-linecap="round"/>', $hy + 5.4, $hy + 6.9, $hy + 5.4);
    if (!empty($person['online'])) {
        $o[] = sprintf('<circle cx="10" cy="%s" r="3.4" fill="#35d07f" stroke="#fff" stroke-width="1.2"/>', $hy - 10);
    }
    $w = (int) round($size * 30 / 64);
    $label = e($name !== '' ? $name : 'Nhân sự');
    return "<svg class=\"chibi\" xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"-15 -60 30 64\" width=\"$w\" height=\"$size\" role=\"img\" aria-label=\"$label\">" . implode('', $o) . '</svg>';
}

<?php
declare(strict_types=1);

/*
 * Thành phần giao diện dùng chung cho các trang bảng điều hành (dashboard):
 * định dạng tiền, biểu đồ SVG vẽ phía server (không cần thư viện JS), banner, thẻ KPI.
 */

/** 1234567 => "1.234.567 đ" */
function vnd(float|int $n): string
{
    return number_format((float) $n, 0, ',', '.') . ' đ';
}

/** Số tiền rút gọn: 4.2e9 => "4,2 tỷ", 820e6 => "820 tr". */
function money_short(float|int $n): string
{
    $n = (float) $n;
    if (abs($n) >= 1e9) {
        return rtrim(rtrim(number_format($n / 1e9, 1, ',', '.'), '0'), ',') . ' tỷ';
    }
    if (abs($n) >= 1e6) {
        return number_format($n / 1e6, 0, ',', '.') . ' tr';
    }
    return number_format($n, 0, ',', '.') . ' đ';
}

function num(float|int $n, int $dec = 0): string
{
    return number_format((float) $n, $dec, ',', '.');
}

/** Nhãn nguồn dữ liệu: thật (xanh) hay mẫu (vàng). */
function data_tag(bool $real, string $realText = 'Dữ liệu thật'): string
{
    return $real
        ? '<span class="data-tag real" title="Lấy từ TikTok Shop / Shopee đã kết nối">' . e($realText) . '</span>'
        : '<span class="data-tag" title="Số liệu minh hoạ, chưa nối dữ liệu thật">Dữ liệu mẫu</span>';
}

/** Làm tròn giá trị lớn nhất của trục lên số đẹp (chia hết cho 4 vạch). */
function nice_max(float $v): float
{
    $mag = 10 ** floor(log10($v / 4));
    foreach ([1, 2, 2.5, 5, 10] as $m) {
        if ($m * $mag * 4 >= $v) { return $m * $mag * 4; }
    }
    return $v;
}

/** Biểu đồ đường/vùng. $opt: fmt (callable nhãn trục Y), highlight (bool), plan (mảng kế hoạch, vẽ nét đứt), height. */
function chart_line(array $labels, array $values, array $opt = []): string
{
    $w = 640; $h = $opt['height'] ?? 230; $pl = 52; $pr = 34; $pt = 20; $pb = 30;
    $fmt = $opt['fmt'] ?? static fn ($v) => num($v);
    $max = nice_max(max(1, ...array_merge($values, $opt['plan'] ?? [])) * 1.1);
    $n = max(2, count($values));
    $x = static fn (int $i) => $pl + ($w - $pl - $pr) * $i / ($n - 1);
    $y = static fn (float $v) => $pt + ($h - $pt - $pb) * (1 - $v / $max);
    $id = 'g' . substr(md5(json_encode($values) . random_int(0, 999999)), 0, 6);
    $out = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="xMidYMid meet" role="img">';
    $out .= '<defs><linearGradient id="' . $id . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f2c351" stop-opacity=".45"/><stop offset="1" stop-color="#f2c351" stop-opacity="0"/></linearGradient></defs>';
    for ($k = 0; $k <= 4; $k++) {
        $v = $max * $k / 4; $yy = $y($v);
        $out .= '<line x1="' . $pl . '" x2="' . ($w - $pr) . '" y1="' . $yy . '" y2="' . $yy . '" class="grid"/>';
        $out .= '<text x="' . ($pl - 8) . '" y="' . ($yy + 4) . '" class="axis" text-anchor="end">' . e($fmt($v)) . '</text>';
    }
    $step = max(1, (int) ceil(count($labels) / 8));
    foreach ($labels as $i => $l) {
        $last = count($labels) - 1;
        if (($i % $step === 0 && $last - $i >= $step / 2) || $i === $last) {
            $out .= '<text x="' . $x($i) . '" y="' . ($h - 8) . '" class="axis" text-anchor="middle">' . e($l) . '</text>';
        }
    }
    $pts = [];
    foreach ($values as $i => $v) { $pts[] = round($x($i), 1) . ',' . round($y((float) $v), 1); }
    if (!empty($opt['plan'])) {
        $pp = [];
        foreach ($opt['plan'] as $i => $v) { $pp[] = round($x($i), 1) . ',' . round($y((float) $v), 1); }
        $out .= '<polyline points="' . implode(' ', $pp) . '" class="plan"/>';
    }
    $out .= '<polygon points="' . $pl . ',' . ($h - $pb) . ' ' . implode(' ', $pts) . ' ' . $x(count($values) - 1) . ',' . ($h - $pb) . '" fill="url(#' . $id . ')"/>';
    $out .= '<polyline points="' . implode(' ', $pts) . '" class="line"/>';
    foreach ($values as $i => $v) {
        if (count($values) <= 12 || $i === count($values) - 1) {
            $out .= '<circle cx="' . $x($i) . '" cy="' . $y((float) $v) . '" r="' . ($i === count($values) - 1 ? 6 : 4) . '" class="dot"/>';
            if (!empty($opt['labels']) ) {
                $out .= '<text x="' . $x($i) . '" y="' . ($y((float) $v) - 12) . '" class="val" text-anchor="middle">' . e($fmt((float) $v)) . '</text>';
            }
        }
    }
    return $out . '</svg>';
}

/** Biểu đồ cột (vàng), tuỳ chọn đường kế hoạch. */
function chart_bars(array $labels, array $values, array $opt = []): string
{
    $w = 640; $h = $opt['height'] ?? 220; $pl = 44; $pr = 12; $pt = 18; $pb = 30;
    $fmt = $opt['fmt'] ?? static fn ($v) => num($v);
    $max = nice_max(max(1, ...array_merge($values, $opt['plan'] ?? [])) * 1.1);
    $n = count($values); $slot = ($w - $pl - $pr) / max(1, $n); $bw = $slot * 0.56;
    $y = static fn (float $v) => $pt + ($h - $pt - $pb) * (1 - $v / $max);
    $out = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img"><defs><linearGradient id="gbar" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffe9a3"/><stop offset="1" stop-color="#b8862b"/></linearGradient><linearGradient id="gbarb" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#7fd0ff"/><stop offset="1" stop-color="#1f6fd1"/></linearGradient></defs>';
    for ($k = 0; $k <= 4; $k++) {
        $v = $max * $k / 4; $yy = $y($v);
        $out .= '<line x1="' . $pl . '" x2="' . ($w - $pr) . '" y1="' . $yy . '" y2="' . $yy . '" class="grid"/><text x="' . ($pl - 6) . '" y="' . ($yy + 4) . '" class="axis" text-anchor="end">' . e($fmt($v)) . '</text>';
    }
    $pp = [];
    foreach ($values as $i => $v) {
        $cx = $pl + $slot * ($i + 0.5); $yy = $y((float) $v);
        $out .= '<rect x="' . ($cx - $bw / 2) . '" y="' . $yy . '" width="' . $bw . '" height="' . max(1, $h - $pb - $yy) . '" rx="4" fill="url(#' . (!empty($opt['blue']) ? 'gbarb' : 'gbar') . ')"/>';
        if (!empty($opt['labels'])) {
            $out .= '<text x="' . $cx . '" y="' . ($yy - 6) . '" class="val" text-anchor="middle">' . e($fmt((float) $v)) . '</text>';
        }
        $out .= '<text x="' . $cx . '" y="' . ($h - 9) . '" class="axis" text-anchor="middle">' . e($labels[$i] ?? '') . '</text>';
        if (isset($opt['plan'][$i])) { $pp[] = $cx . ',' . $y((float) $opt['plan'][$i]); }
    }
    if ($pp) {
        $out .= '<polyline points="' . implode(' ', $pp) . '" class="plan-line"/>';
        foreach ($pp as $p) { [$a, $b] = explode(',', $p); $out .= '<circle cx="' . $a . '" cy="' . $b . '" r="4" class="plan-dot"/>'; }
    }
    return $out . '</svg>';
}

/** Biểu đồ vành khuyên. $segments: [[nhãn, giá trị, màu], ...] */
function chart_donut(array $segments, string $big, string $small = '', int $size = 170): string
{
    $total = array_sum(array_column($segments, 1)) ?: 1;
    $r = 42; $c = 2 * M_PI * $r; $off = 0;
    $out = '<svg class="donut" viewBox="0 0 100 100" width="' . $size . '" height="' . $size . '" role="img"><circle cx="50" cy="50" r="' . $r . '" class="donut-bg"/>';
    foreach ($segments as [$label, $v, $color]) {
        $len = $c * $v / $total;
        $out .= '<circle cx="50" cy="50" r="' . $r . '" fill="none" stroke="' . e($color) . '" stroke-width="11" stroke-dasharray="' . max(0, $len - 0.8) . ' ' . ($c - $len + 0.8) . '" stroke-dashoffset="' . (-$off) . '" transform="rotate(-90 50 50)" style="filter:drop-shadow(0 0 3px ' . e($color) . ')"/>';
        $off += $len;
    }
    $fs = mb_strlen($big) > 8 ? ' style="font-size:' . max(8, 13 - (mb_strlen($big) - 8) * 1.2) . 'px"' : '';
    $out .= '<text x="50" y="' . ($small !== '' ? 47 : 54) . '" text-anchor="middle" class="donut-big"' . $fs . '>' . e($big) . '</text>';
    if ($small !== '') { $out .= '<text x="50" y="61" text-anchor="middle" class="donut-small">' . e($small) . '</text>'; }
    return $out . '</svg>';
}

/** Vòng tròn phần trăm. */
function ring(float $pct, string $color = '#3ecf8e', int $size = 64, string $label = ''): string
{
    $r = 40; $c = 2 * M_PI * $r; $len = $c * max(0, min(100, $pct)) / 100;
    return '<svg class="ring" viewBox="0 0 100 100" width="' . $size . '" height="' . $size . '"><circle cx="50" cy="50" r="' . $r . '" class="donut-bg" stroke-width="10"/>'
        . '<circle cx="50" cy="50" r="' . $r . '" fill="none" stroke="' . e($color) . '" stroke-width="10" stroke-linecap="round" stroke-dasharray="' . $len . ' ' . $c . '" transform="rotate(-90 50 50)" style="filter:drop-shadow(0 0 4px ' . e($color) . ')"/>'
        . '<text x="50" y="' . ($label !== '' ? 52 : 58) . '" text-anchor="middle" class="ring-txt">' . e(num($pct)) . '%</text>'
        . ($label !== '' ? '<text x="50" y="68" text-anchor="middle" class="ring-sub">' . e($label) . '</text>' : '') . '</svg>';
}

/** Thanh tiến độ: màu theo mức (xanh/vàng). */
function bar(float $pct, ?string $tone = null): string
{
    $tone ??= $pct >= 70 ? 'green' : ($pct >= 50 ? 'yellow' : 'red');
    return '<span class="pbar ' . e($tone) . '"><i style="width:' . max(0, min(100, $pct)) . '%"></i></span>';
}

/** Thẻ KPI lớn. */
function kpi(string $icon, string $label, string $value, string $delta = '', string $note = '', bool $up = true, string $href = ''): string
{
    $tag = $href !== '' ? 'a href="' . e($href) . '"' : 'div';
    $end = $href !== '' ? 'a' : 'div';
    return '<' . $tag . ' class="kpi">'
        . '<span class="kpi-ico">' . icon($icon) . '</span>'
        . '<span class="kpi-body"><small>' . e($label) . '</small><strong>' . e($value) . '</strong>'
        . ($delta !== '' || $note !== '' ? '<em>' . ($delta !== '' ? '<b class="' . ($up ? 'up' : 'down') . '">' . ($up ? '▲' : '▼') . ' ' . e($delta) . '</b> ' : '') . e($note) . '</em>' : '')
        . '</span>' . ($href !== '' ? icon('chevron-right', 'ico sm kpi-go') : '') . '</' . $end . '>';
}

/** Banner đầu trang: tiêu đề vàng + ảnh minh hoạ bên phải. */
function hero(string $icon, string $title, string $sub, array $images = [], string $extra = ''): string
{
    $imgs = '';
    foreach ($images as $src) {
        $imgs .= '<img src="' . e(asset('img/art/' . $src)) . '" alt="" loading="eager">';
    }
    return '<section class="hero"><div class="hero-text"><span class="hero-ico">' . icon($icon) . '</span><div><h1>' . e($title) . '</h1><p>' . e($sub) . '</p>' . $extra . '</div></div><div class="hero-art">' . $imgs . '</div></section>';
}

/** Khung KA AI bên phải các trang (robot + gợi ý + nút hỏi). */
function ai_side(string $title, string $hello, array $asks, string $cta = 'Hỏi KA AI ngay'): string
{
    $out = '<aside class="panel ai-side"><header class="ai-side-head"><img src="' . e(asset('img/art/robot2.jpg')) . '" alt="" class="ai-robot"><div><strong>KA AI</strong><small>' . e($title) . '</small></div></header>';
    $out .= '<div class="ai-bubble">' . e($hello) . '</div><div class="ai-actions">';
    foreach ($asks as [$ic, $q]) {
        $out .= '<button type="button" data-ai-ask="' . e($q) . '">' . icon($ic, 'ico sm') . '<span>' . e($q) . '</span></button>';
    }
    return $out . '</div><button type="button" class="btn-gold block" data-open-ai>' . icon('send', 'ico sm') . e($cta) . '</button></aside>';
}

/** Tiêu đề khung: icon + tiêu đề + phần phụ bên phải (nhãn dữ liệu, "Xem tất cả"...). */
function ph(string $icon, string $title, string $right = '', string $small = ''): string
{
    return '<header class="panel-head"><h2>' . icon($icon) . e($title) . ($small !== '' ? ' <small>' . e($small) . '</small>' : '') . '</h2>' . $right . '</header>';
}

function more_link(string $page, string $label = 'Xem tất cả'): string
{
    return '<a class="more" href="' . e(url($page)) . '">' . e($label) . ' ' . icon('arrow-right', 'ico xs') . '</a>';
}

/** Hàng ô truy cập nhanh cuối trang. $items: [[page, nhãn, icon], ...] */
function tiles(array $items, string $active = ''): string
{
    $out = '<nav class="tiles" aria-label="Truy cập nhanh">';
    foreach ($items as [$p, $label, $ic]) {
        $out .= '<a class="tile' . ($p === $active ? ' on' : '') . '" href="' . e(url($p)) . '">' . icon($ic) . '<span>' . e($label) . '</span></a>';
    }
    return $out . '</nav>';
}

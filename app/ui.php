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
        // Dưới 100 triệu giữ 1 số lẻ (1,5 tr) để không làm tròn sai lệch
        return (abs($n) < 1e8 ? rtrim(rtrim(number_format($n / 1e6, 1, ',', '.'), '0'), ',') : number_format($n / 1e6, 0, ',', '.')) . ' tr';
    }
    return number_format($n, 0, ',', '.') . ' đ';
}

function num(float|int $n, int $dec = 0): string
{
    return number_format((float) $n, $dec, ',', '.');
}

/** Nhãn nguồn dữ liệu: thật (xanh) hay chưa có dữ liệu (vàng). Hệ thống không còn dữ liệu mẫu. */
function data_tag(bool $real, string $realText = 'Dữ liệu thật'): string
{
    return $real
        ? '<span class="data-tag real" title="Lấy từ dữ liệu thật của công ty (CSDL, TikTok Shop, Shopee)">' . e($realText) . '</span>'
        : '<span class="data-tag" title="Chưa có dữ liệu thật để hiển thị (chưa đồng bộ hoặc chưa nhập)">Chưa có dữ liệu</span>';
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
    if (RevLock::hidesChart($fmt)) { return RevLock::chartStub($h); }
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
    if (!$values) {
        return '<p class="muted empty">Chưa có dữ liệu để vẽ biểu đồ.</p>';
    }
    $w = 640; $h = $opt['height'] ?? 220; $pl = 44; $pr = 12; $pt = 18; $pb = 30;
    $fmt = $opt['fmt'] ?? static fn ($v) => num($v);
    if (RevLock::hidesChart($fmt)) { return RevLock::chartStub($h); }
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

/** Ô bảng theo quy ước pages.php: "ok|Chữ" => nhãn màu, "%78" => thanh tiến độ. */
/** SĐT -> nút Gọi + Zalo (để trống nếu không phải số). */
function phone_links(?string $phone, bool $withNumber = true): string
{
    $raw = trim((string) $phone);
    $d = preg_replace('/\D/', '', $raw);
    if (str_starts_with($d, '84') && strlen($d) >= 11) {
        $d = '0' . substr($d, 2);
    }
    if (strlen($d) < 9 || strlen($d) > 11) {
        return $withNumber ? e($raw) : '';
    }
    return '<span class="ph-links">' . ($withNumber ? '<span class="ph-num">' . e($raw) . '</span>' : '')
        . '<a class="ph-a" href="tel:' . e($d) . '" title="Gọi ' . e($raw) . '">' . icon('phone', 'ico xs') . '</a>'
        . '<a class="ph-a zl" href="https://zalo.me/' . e($d) . '" target="_blank" rel="noopener" title="Nhắn Zalo ' . e($raw) . '">Zalo</a></span>';
}

/** Nút chép tin nhắn soạn sẵn rồi mở Zalo của SĐT (không có SĐT => chỉ chép). $log = "entity:id:kind" để ghi nhật ký liên hệ (Contact). */
function zalo_msg_btn(string $text, ?string $phone, string $label, string $class = 'btn-ghost sm', string $log = ''): string
{
    preg_match('~https://zalo\.me/\d+~', phone_links($phone, false), $m);
    return '<button class="' . e($class) . '" type="button" data-copy="' . e($text) . '"' . ($m ? ' data-open="' . e($m[0]) . '"' : '') . ($log !== '' ? ' data-log="' . e($log) . '"' : '')
        . ' title="' . e($m ? 'Chép tin soạn sẵn rồi mở Zalo của khách, chỉ cần dán và gửi' : 'Chép tin soạn sẵn để dán vào Zalo / Messenger') . '">'
        . icon('chat', 'ico xs') . ' ' . e($m ? $label : str_replace(' qua Zalo', ' (chép tin)', $label)) . '</button>';
}

function cell_html(string $cell): string
{
    $map = ['ok' => 'green', 'warn' => 'gold', 'bad' => 'red', 'info' => 'blue', 'gold' => 'gold'];
    if (preg_match('/^(ok|warn|bad|info|gold)\|(.*)$/u', $cell, $m)) {
        return '<span class="pill ' . $map[$m[1]] . '">' . e($m[2]) . '</span>';
    }
    if (preg_match('#^img\|(/\?[^\s"<>]+)$#', $cell, $m)) { // ảnh sản phẩm (link nội bộ ?p=tep...)
        return '<img class="rec-thumb" loading="lazy" alt="" src="' . e($m[1]) . '">';
    }
    if (preg_match('/^%(\d{1,3})$/', $cell, $m)) {
        $v = min(100, (int) $m[1]);
        return '<span class="pcell">' . bar($v) . '<b>' . $v . '%</b></span>';
    }
    return e($cell);
}

/** Hàng KPI từ 'stats' của pages.php: [nhãn, giá trị, ghi chú, xu hướng up|down|down-good|flat]. */
function kpi_row(array $stats, array $icons = []): string
{
    $def = ['chart', 'trending', 'target', 'users', 'coins', 'package'];
    $out = '<div class="row c' . min(4, max(2, count($stats))) . '">';
    foreach ($stats as $i => [$label, $value, $note, $trend]) {
        $delta = ''; $up = true;
        if (in_array($trend, ['up', 'down', 'down-good'], true) && preg_match('/^([+\-−]?[\d.,]+\s?(%|điểm|ngày)?)\s*(.*)$/u', $note, $m) && preg_match('/[+\-−]/u', $m[1])) {
            $delta = ltrim($m[1], '+-−'); $note = $m[3]; $up = $trend !== 'down';
        }
        $out .= kpi($icons[$i] ?? $def[$i % count($def)], $label, $value, $delta, $note, $up);
    }
    return $out . '</div>';
}

/** Khung bảng từ 'table' của pages.php. Bảng dữ liệu thật (Live.php) có thêm: real, add, more, links, empty. */
function table_panel(?array $t, string $icon = 'file', string $right = ''): string
{
    if (!$t) {
        return '';
    }
    if ($right === '') {
        $right = !empty($t['real'])
            ? (!empty($t['add']) ? '<a class="live-add" href="' . e($t['add']) . '">' . icon('plus', 'ico xs') . ' Thêm</a>' : '')
              . (!empty($t['more']) ? '<a class="more" href="' . e($t['more']) . '">Xem tất cả ' . icon('arrow-right', 'ico xs') . '</a>' : '') . data_tag(true)
            : data_tag(false);
    }
    $out = '<section class="panel">' . ph($icon, $t['title'], $right) . '<div class="tbl-wrap"><table class="tbl' . (!empty($t['links']) ? ' rec-tbl' : '') . '"><thead><tr>';
    foreach ($t['cols'] as $c) { $out .= '<th>' . e($c) . '</th>'; }
    $out .= '</tr></thead><tbody>';
    foreach ($t['rows'] as $i => $row) {
        $link = $t['links'][$i] ?? null;
        $out .= $link ? '<tr data-href="' . e($link) . '">' : '<tr>';
        foreach (array_values($row) as $j => $c) {
            $html = cell_html((string) $c);
            $out .= '<td>' . ($link && $j === 0 ? '<a href="' . e($link) . '">' . $html . '</a>' : $html) . '</td>';
        }
        $out .= '</tr>';
    }
    if (!$t['rows'] && !empty($t['real'])) {
        $out .= '<tr><td colspan="' . count($t['cols']) . '" class="muted" style="text-align:center;padding:18px">' . e($t['empty'] ?? 'Chưa có dữ liệu.')
            . (!empty($t['add']) ? ' <a class="gold" href="' . e($t['add']) . '">Thêm ngay</a>' : '') . '</td></tr>';
    }
    return $out . '</tbody></table></div></section>';
}

/** Khung danh sách từ 'side' của pages.php (Live.php thêm: real, links, more, empty). */
function list_panel(?array $side, string $icon = 'bell', string $itemIcon = 'dot'): string
{
    if (!$side) {
        return '';
    }
    $right = !empty($side['real']) ? (!empty($side['more']) ? more_link_url($side['more']) : '') . data_tag(true) : '';
    $out = '<section class="panel">' . ph($icon, $side['title'], $right) . '<ul class="list">';
    foreach ($side['items'] as $i => [$a, $b]) {
        $text = '<span class="t" style="white-space:normal">' . e($a) . '<br><small class="muted">' . e($b) . '</small></span>';
        $link = $side['links'][$i] ?? null;
        $out .= '<li>' . icon($itemIcon) . ($link ? '<a class="t" style="white-space:normal" href="' . e($link) . '">' . e($a) . '<br><small class="muted">' . e($b) . '</small></a>' : $text) . '</li>';
    }
    if (!$side['items'] && !empty($side['real'])) {
        $out .= '<li class="muted">' . e($side['empty'] ?? 'Chưa có dữ liệu.') . '</li>';
    }
    return $out . '</ul></section>';
}

function more_link_url(string $href, string $label = 'Xem tất cả'): string
{
    return '<a class="more" href="' . e($href) . '">' . e($label) . ' ' . icon('arrow-right', 'ico xs') . '</a>';
}

/** Banner không cần ảnh: tiêu đề + nút + biểu tượng phát sáng bên phải. */
function hero_deco(string $icon, string $title, string $sub, string $extra = '', string $art = ''): string
{
    $right = $art !== ''
        ? '<div class="hero-art"><img src="' . e(asset('img/art/' . $art)) . '" alt=""></div>'
        : '<div class="hero-deco" aria-hidden="true"><span class="orb">' . icon($icon) . '</span><img src="' . e(asset('img/ka-mark-light.png')) . '" alt=""><i></i><i></i><i></i></div>';
    return '<section class="hero">' . '<div class="hero-text"><span class="hero-ico">' . icon($icon) . '</span><div><h1>' . e($title) . '</h1><p>' . e($sub) . '</p>' . $extra . '</div></div>' . $right . '</section>';
}

/** Nút hành động trong banner: buttons (dữ liệu thật: [nhãn, url, icon]), links (trang thật), actions (bản mẫu). */
function hero_buttons(array $info, bool $sample = true): string
{
    $out = '';
    foreach ($info['buttons'] ?? [] as $i => [$label, $href, $ic]) {
        $out .= '<a class="' . ($i === 0 ? 'btn-gold' : 'btn-ghost') . '" href="' . e($href) . '">' . icon($ic, 'ico sm') . e($label) . '</a>';
    }
    foreach ($info['links'] ?? [] as $label => $target) {
        $out .= '<a class="btn-gold" href="' . e(url($target)) . '">' . icon('link', 'ico sm') . e($label) . '</a>';
    }
    // 'actions' (nút minh hoạ chưa có chức năng) không còn hiển thị: mọi nút trên trang phải chạy thật.
    if ($sample) { $out .= data_tag(!empty($info['real'])); }
    if (!empty($info['offline'])) { $out .= '<p class="muted offline-note" style="flex-basis:100%;margin:6px 0 0">' . icon('database', 'ico sm') . ' ' . e($info['offline']) . '</p>'; }
    return $out !== '' ? '<div class="hero-btns">' . $out . '</div>' : '';
}

/** Khung biểu đồ vành khuyên từ dữ liệu thật. $items: [[nhãn, giá trị], ...] */
function donut_panel(string $icon, string $title, array $items, string $big, string $small, bool $real = true, int $size = 140): string
{
    $colors = ['#f2c351', '#2f80ff', '#46d35a', '#b06bff', '#ff7a59', '#b9c2d6', '#35d0c8'];
    $total = array_sum(array_column($items, 1));
    $seg = []; $legend = '';
    foreach (array_values($items) as $i => [$label, $v]) {
        $c = $colors[$i % count($colors)];
        $seg[] = [$label, $v, $c];
        $legend .= '<li><i style="background:' . $c . ';color:' . $c . '"></i><span>' . e($label) . '</span><b>' . ($total > 0 ? num(100 * $v / $total) : 0) . '%</b></li>';
    }
    if (!$total) {
        $seg = [['Chưa có', 1, '#3a4a6b']];
        $legend = '<li class="muted">Chưa có dữ liệu</li>';
    }
    return '<section class="panel">' . ph('pie', $title, data_tag($real)) . '<div class="donut-wrap">' . chart_donut($seg, $big, $small, $size)
        . '<ul class="legend" style="min-width:140px;gap:8px">' . $legend . '</ul></div></section>';
}

/**
 * Biểu đồ cột + đường, 2 trục: cột theo trục trái, đường theo trục phải.
 * $bars = [[values, 'class'], ...] (cột cạnh nhau), $line = values|null (null-giá trị = không vẽ điểm đó).
 */
function chart_combo(array $labels, array $bars, ?array $line, array $opt = []): string
{
    $w = 660; $h = $opt['height'] ?? 230; $pl = 50; $pr = $line !== null ? 54 : 14; $pt = 14; $pb = 28;
    $fl = $opt['fmtL'] ?? static fn ($v) => num($v);
    $fr = $opt['fmtR'] ?? $fl;
    if (RevLock::hidesChart($fl) || ($line !== null && RevLock::hidesChart($fr))) { return RevLock::chartStub($h); }
    $all = [];
    foreach ($bars as [$vals]) { $all = array_merge($all, $vals); }
    $maxL = nice_max(max(1, ...($all ?: [0])) * 1.08);
    $lv = $line !== null ? array_filter($line, static fn ($v) => $v !== null) : [];
    $maxR = nice_max(max(1, ...($lv ?: [0])) * 1.08);
    $n = max(1, count($labels));
    $slot = ($w - $pl - $pr) / $n;
    $nb = max(1, count($bars));
    $bw = min(16, $slot * 0.7 / $nb);
    $yL = static fn (float $v) => $pt + ($h - $pt - $pb) * (1 - $v / $maxL);
    $yR = static fn (float $v) => $pt + ($h - $pt - $pb) * (1 - $v / $maxR);
    $out = '<svg class="chart combo" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="xMidYMid meet" role="img">';
    for ($k = 0; $k <= 4; $k++) {
        $yy = $yL($maxL * $k / 4);
        $out .= '<line x1="' . $pl . '" x2="' . ($w - $pr) . '" y1="' . $yy . '" y2="' . $yy . '" class="grid"/>';
        $out .= '<text x="' . ($pl - 6) . '" y="' . ($yy + 4) . '" class="axis" text-anchor="end">' . e($fl($maxL * $k / 4)) . '</text>';
        if ($line !== null) {
            $out .= '<text x="' . ($w - $pr + 6) . '" y="' . ($yy + 4) . '" class="axis">' . e($fr($maxR * $k / 4)) . '</text>';
        }
    }
    $step = max(1, (int) ceil($n / ($opt['ticks'] ?? 8)));
    foreach ($labels as $i => $l) {
        if ($i % $step === 0 || $i === $n - 1) {
            $out .= '<text x="' . round($pl + $slot * ($i + 0.5), 1) . '" y="' . ($h - 8) . '" class="axis" text-anchor="middle">' . e($l) . '</text>';
        }
    }
    foreach ($bars as $b => [$vals, $cls]) {
        foreach ($vals as $i => $v) {
            if ((float) $v <= 0) { continue; }
            $x = $pl + $slot * ($i + 0.5) - $nb * $bw / 2 + $b * $bw;
            $y = $yL((float) $v);
            $out .= '<rect class="' . e($cls) . '" x="' . round($x, 1) . '" y="' . round($y, 1) . '" width="' . round($bw - 1, 1) . '" height="' . round(max(1, $h - $pb - $y), 1) . '" rx="2"><title>' . e(($labels[$i] ?? '') . ': ' . $fl((float) $v)) . '</title></rect>';
        }
    }
    if ($line !== null) {
        $pts = [];
        foreach ($line as $i => $v) {
            if ($v !== null) { $pts[] = round($pl + $slot * ($i + 0.5), 1) . ',' . round($yR((float) $v), 1); }
        }
        if ($pts) {
            $out .= '<polyline points="' . implode(' ', $pts) . '" class="cline"/>';
        }
    }
    return $out . '</svg>';
}

/**
 * Biểu đồ tương tác (Chart.js, public/assets/js/ka-charts.js): rê chuột xem số, bấm chú thích để bật/tắt đường.
 * $cfg = cấu hình Chart.js dạng mảng (thêm khoá fmt / views / center, xem ka-charts.js). Thư viện chỉ nạp 1 lần mỗi trang.
 */
function ka_chart(string $id, array $cfg, int $height = 300): string
{
    static $loaded = false;
    if (RevLock::locked() && str_contains((string) json_encode($cfg), '"fmt":"vnd"')) {
        return RevLock::chartStub($height);
    }
    $out = '';
    if (!$loaded) {
        $loaded = true;
        $out .= '<script src="' . e(asset('js/vendor/chart.umd.min.js')) . '" defer></script><script src="' . e(asset('js/ka-charts.js')) . '" defer></script>';
    }
    $json = json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PRESERVE_ZERO_FRACTION);
    return $out . '<div class="kc" style="height:' . $height . 'px"><canvas id="' . e($id) . '" role="img"></canvas></div>'
        . '<script type="application/json" data-kc="' . e($id) . '">' . $json . '</script>';
}

/** Màu thương hiệu cho biểu đồ (thứ tự dùng chung mọi trang). */
const KA_COLORS = ['#f2c351', '#4c8dff', '#3ecf8e', '#b06bff', '#ff7a59', '#35d0c8', '#9aa6c2'];

/** Dải 7 ô theo ngày của 1 video quảng cáo (đỏ = kém, xanh = đạt mục tiêu, xám = không chi tiền), rê chuột xem số ngày đó. */
function tta_days(array $x, callable $money): string
{
    if (empty($x['days']['line'])) {
        return '';
    }
    $h = '<span class="tta-days" aria-label="7 ngày gần nhất">';
    foreach ($x['days']['line'] as $d) {
        $tip = date('d/m', strtotime($d['d'])) . ': ' . ($d['k'] === 'none' ? 'không chi tiền'
            : 'chi ' . $money($d['cost']) . ', doanh thu ' . $money($d['rev']) . ', ' . num($d['o']) . ' đơn' . ($d['cost'] > 0 ? ', ROI ' . num($d['rev'] / $d['cost'], 2) : ''));
        $h .= '<i class="' . $d['k'] . '" title="' . e($tip) . '">' . (int) date('j', strtotime($d['d'])) . '</i>';
    }
    return $h . '</span>';
}

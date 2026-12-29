<?php
declare(strict_types=1);

/**
 * Phân tích video TikTok (?p=phan-tich-video). Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var array $shared
 */
if (in_array($page, ['phan-tich-video', 'phan-tich-video-csv'], true)) {
    if (!Perm::canPage('phan-tich-video')) {
        deny($shared);
    }
    $get = static fn (string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    $win = $get('ky') === '7' ? 7 : 30;
    $f = ['loc' => isset(VideoReport::ACTIONS[$get('loc')]) ? $get('loc') : '', 'q' => mb_substr($get('q'), 0, 80), 'xep' => $get('xep'), 'chieu' => $get('chieu') === 'tang' ? 'tang' : 'giam', 'tr' => max(1, (int) $get('tr'))];
    if (!in_array($f['xep'], ['gmv', 'units', 'views', 'cost', 'roas', 'loss'], true)) {
        $f['xep'] = ['dot' => 'cost', 'roas' => 'cost', 'xem' => 'views', 'hoan' => 'loss'][$f['loc']] ?? 'gmv';
    }
    $data = ['win' => $win, 'f' => $f, 'shops' => [], 'shop' => null, 'vr' => null, 'state' => null, 'rows' => [], 'error' => null];
    try {
        $data['shops'] = TikTokShop::configured() ? TikTokShop::shops() : [];
        if ($data['shop'] = VideoReport::shop($get('shop'))) {
            $data['state'] = VideoReport::state((string) $data['shop']['shop_id']);
            $data['vr'] = VideoReport::report((string) $data['shop']['shop_id'], $win);
        }
        $needle = mb_strtolower(ltrim($f['q'], '@'));
        $rows = array_filter($data['vr']['videos'] ?? [], static fn (array $x): bool => ($f['loc'] === '' || in_array($f['loc'], $x['tags'], true))
            && ($needle === '' || str_contains(mb_strtolower($x['title'] . ' ' . $x['username'] . ' ' . $x['product'] . ' ' . $x['id']), $needle)));
        $up = $f['chieu'] === 'tang';
        usort($rows, static function (array $a, array $b) use ($f, $up): int {
            [$x, $y] = [$a[$f['xep']], $b[$f['xep']]];
            if ($x === null || $y === null) {
                return ($x === null) <=> ($y === null); // chưa có số luôn nằm cuối
            }
            return ($up ? $x <=> $y : $y <=> $x) ?: $b['gmv'] <=> $a['gmv'];
        });
        $data['rows'] = $rows;
    } catch (Throwable $e) {
        error_log('phan-tich-video: ' . $e->getMessage());
        $data['error'] = 'Chưa đọc được số liệu: ' . $e->getMessage();
    }
    if ($page === 'phan-tich-video-csv') {
        if (!$data['vr']) {
            redirect(url('phan-tich-video'));
        }
        Records::log('Xuất CSV', 'phan_tich_video', 0, 'Phân tích video từ ' . $data['vr']['from'] . ' đến ' . $data['vr']['to']);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="phan-tich-video-' . $data['vr']['from'] . '-' . $data['vr']['to'] . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Video', 'Kênh', 'Sản phẩm', 'Ngày đăng', 'GMV', 'Đơn SKU', 'Món bán', 'Lượt xem', 'CTR %', 'Chi quảng cáo', 'Doanh thu quảng cáo', 'ROAS', 'Món bán qua KOC', 'Món huỷ / hoàn', 'Đánh giá', 'Link']);
        $safe = static fn (string $s): string => preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s; // Excel không chạy tên video như công thức
        foreach ($data['rows'] as $x) {
            fputcsv($out, [$safe($x['title']), $safe($x['username']), $safe($x['product']), $x['posted'] ? date('Y-m-d', $x['posted']) : '', round($x['gmv']), $x['orders'], $x['units'], $x['views'] ?? '', $x['ctr'] ?? '',
                round($x['cost']), round($x['ad_rev']), $x['roas'] !== null ? round($x['roas'], 2) : '', $x['aff_units'], $x['lost_units'], implode(', ', array_map(static fn ($k) => VideoReport::ACTIONS[$k][1], $x['tags'])), VideoReport::link($x)]);
        }
        exit;
    }
    echo view('layout', $shared + ['title' => 'Phân tích video TikTok', 'active' => 'phan-tich-video', 'content' => view('video-report', $shared + $data), 'bodyClass' => 'is-module is-dash']);
    exit;
}

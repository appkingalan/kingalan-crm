<?php
declare(strict_types=1);

/**
 * Phân tích video TikTok (?p=phan-tich-video). Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var array $shared
 */
if ($page === 'phan-tich-video-sua') {
    $p = static fn (string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    $back = array_filter(['shop' => $p('shop'), 'ky' => $p('ky'), 'loc' => $p('loc'), 'q' => $p('q'), 'xep' => $p('xep'), 'chieu' => $p('chieu'), 'tr' => $p('tr'), 'v' => $p('v')], static fn ($x) => $x !== '');
    $to = url('phan-tich-video', $back) . ($p('v') !== '' ? '#sua-video' : '#bang-video');
    if ($method !== 'POST' || !csrf_valid()) {
        flash('phan-tich-video', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect($to);
    }
    if (!Perm::isManager() || !Perm::grants('tiktok-ads')) {
        flash('phan-tich-video', 'bad|Chỉ quản lý trở lên được loại, thêm lại hoặc chỉnh video.');
        redirect($to);
    }
    set_time_limit(300); // nhiều chiến dịch: gửi TikTok từng cái một
    try {
        $sid = (string) (VideoReport::shop($p('shop'))['shop_id'] ?? '');
        $act = $p('action');
        $vr = VideoReport::report($sid, $p('ky') === '7' ? 7 : 30) ?? throw new RuntimeException('Chưa có số video của shop này.');
        if ($act === 'REMOVE_ALL') { // cả nhóm: số video phải đúng như lúc bấm, tránh loại nhầm khi số vừa đổi
            if (!in_array($p('loc'), VideoReport::BULK, true)) {
                throw new RuntimeException('Nhóm này không loại cả nhóm được, hãy chọn từng video.');
            }
            $ids = array_map('strval', array_keys(array_filter($vr['videos'], static fn ($x) => $x['can'] > 0 && VideoReport::inGroup($x, $p('loc')))));
            if (count($ids) !== (int) $p('n')) {
                throw new RuntimeException('Danh sách vừa đổi (còn ' . count($ids) . ' video). Xem lại bảng rồi bấm lại.');
            }
            $act = 'REMOVE';
        } else {
            $ids = array_values(array_filter(array_unique(array_map('strval', (array) ($_POST['item'] ?? []))), static fn ($id) => isset($vr['videos'][$id])));
        }
        if (!$ids) {
            throw new RuntimeException('Chọn ít nhất 1 video.');
        }
        if ($act === 'REMOVE' || $act === 'ADD') {
            $r = VideoReport::toggle($ids, $act, preg_replace('/\D/', '', $p('cid')));
            $say = $r['done'] ? ($act === 'ADD' ? 'Đã thêm lại ' : 'Đã loại ') . $r['done'] . ' video (' . implode(', ', $r['ok']) . '). TikTok áp dụng sau khoảng 20 phút.' : ($act === 'ADD' ? 'Chưa thêm lại được video nào.' : 'Chưa loại được video nào.');
            $say .= ($r['skip'] ? ' Bỏ qua: ' . implode('; ', $r['skip']) . '.' : '') . ($r['bad'] ? ' TikTok từ chối: ' . implode(' · ', $r['bad']) : '');
            flash('phan-tich-video', ($r['bad'] ? ($r['done'] ? 'warn|' : 'bad|') : ($r['done'] ? 'ok|' : 'warn|')) . $say);
        } elseif ($act === 'HIDE' || $act === 'SHOW') {
            VideoReport::mark($sid, $ids, $act === 'HIDE');
            flash('phan-tich-video', 'ok|' . ($act === 'HIDE' ? 'Đã ẩn ' . count($ids) . ' video khỏi đề xuất. Quảng cáo của video không đổi.' : 'Đã cho ' . count($ids) . ' video hiện lại trong đề xuất.'));
        } elseif ($act === 'NOTE') {
            VideoReport::mark($sid, $ids, null, $p('note'));
            flash('phan-tich-video', 'ok|Đã lưu ghi chú.');
        } else {
            throw new RuntimeException('Thao tác không hợp lệ.');
        }
    } catch (Throwable $e) {
        ErrorLog::add('may-chu', 'phan-tich-video-sua', $e::class . ': ' . preg_replace('/\d{6,}/', '#', $e->getMessage()));
        flash('phan-tich-video', 'bad|' . $e->getMessage());
    }
    redirect($to);
}

if (in_array($page, ['phan-tich-video', 'phan-tich-video-csv'], true)) {
    if (!Perm::canPage('phan-tich-video')) {
        deny($shared);
    }
    $get = static fn (string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    $win = $get('ky') === '7' ? 7 : 30;
    $f = ['loc' => isset((VideoReport::ACTIONS + VideoReport::DONE)[$get('loc')]) ? $get('loc') : '', 'q' => mb_substr($get('q'), 0, 80), 'xep' => $get('xep'), 'chieu' => $get('chieu') === 'tang' ? 'tang' : 'giam', 'tr' => max(1, (int) $get('tr'))];
    if (!in_array($f['xep'], ['gmv', 'units', 'views', 'cost', 'roas', 'loss'], true)) {
        $f['xep'] = ['dot' => 'cost', 'roas' => 'cost', 'xem' => 'views', 'hoan' => 'loss'][$f['loc']] ?? 'gmv';
    }
    $data = ['win' => $win, 'f' => $f, 'shops' => [], 'shop' => null, 'vr' => null, 'state' => null, 'rows' => [], 'error' => null, 'canEdit' => Perm::isManager() && Perm::grants('tiktok-ads'), 'sua' => null, 'camps' => [], 'flash' => $page === 'phan-tich-video' ? flash('phan-tich-video') : null];
    try {
        $data['shops'] = TikTokShop::configured() ? TikTokShop::shops() : [];
        if ($data['shop'] = VideoReport::shop($get('shop'))) {
            $data['state'] = VideoReport::state((string) $data['shop']['shop_id']);
            $data['vr'] = VideoReport::report((string) $data['shop']['shop_id'], $win);
        }
        $needle = mb_strtolower(ltrim($f['q'], '@'));
        $rows = array_filter($data['vr']['videos'] ?? [], static fn (array $x): bool => VideoReport::inGroup($x, $f['loc'])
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
        if ($data['sua'] = $data['vr']['videos'][$get('v')] ?? null) {
            $data['camps'] = VideoReport::camps([(string) $data['sua']['id']])[$data['sua']['id']];
        }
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

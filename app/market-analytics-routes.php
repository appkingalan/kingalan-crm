<?php
declare(strict_types=1);

/**
 * Phân tích từng sàn (?p=phan-tich-san). Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var array $shared
 */
if (in_array($page, ['phan-tich-san', 'phan-tich-san-csv'], true)) {
    if (!Perm::canPage('phan-tich-san')) {
        deny($shared);
    }
    $valid = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
    $get = static fn (string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
    $today = date('Y-m-d');
    $to = $valid($get('to')) && $get('to') <= $today ? $get('to') : $today;
    $from = $valid($get('from')) && $get('from') <= $to ? $get('from') : $to;
    if (strtotime($to) - strtotime($from) > (MarketAnalytics::MAX_DAYS - 1) * 86400) {
        $from = date('Y-m-d', strtotime($to . ' -' . (MarketAnalytics::MAX_DAYS - 1) . ' day'));
    }
    $san = $get('san') === 'shopee' ? 'shopee' : 'tiktok';
    // Tiền về ví, lãi lỗ: chỉ người có quyền phân hệ TMĐT (giống Tổng quan)
    $data = ['san' => $san, 'from' => $from, 'to' => $to, 'shops' => [], 'shop' => null, 'r' => null, 'error' => null, 'money' => Perm::canPage('tiktok-ads'), 'mk' => null, 'state' => null, 'history' => null, 'img' => []];
    try {
        $data['shops'] = array_values(array_filter(FlashSale::shops(), static fn (array $s) => $s['platform'] === $san));
        $data['shop'] = array_column($data['shops'], null, 'id')[$get('shop')] ?? ($data['shops'][0] ?? null);
        if ($shop = $data['shop']) {
            set_time_limit(120);
            $mk = null;
            if ($data['money']) {
                $mk = Metrics::marketplace($from, $to)['channels'][$san] ?? null;
            }
            $data['r'] = MarketAnalytics::report($shop, $from, $to, $mk['avg_ratio'] ?? null);
            $data['mk'] = count($data['shops']) === 1 && ($mk['state'] ?? '') === 'live' ? $mk : null; // lãi lỗ tính cho cả sàn: chỉ hiện khi sàn có 1 shop
            $data['state'] = MarketAnalytics::state($shop);
            foreach ($san === 'shopee' ? Shopee::shops() : [] as $sp) {
                if ((string) $sp['shop_id'] === (string) $shop['id']) {
                    $data['history'] = Shopee::history($sp);
                }
            }
            $data['img'] = MarketAnalytics::images($shop);
        }
    } catch (Throwable $e) {
        error_log('phan-tich-san: ' . $e->getMessage());
        $data['error'] = 'Chưa đọc được số liệu: ' . $e->getMessage();
    }
    if ($page === 'phan-tich-san-csv') {
        if (!$data['r']) {
            redirect(url('phan-tich-san', ['san' => $san]));
        }
        Records::log('Xuất CSV', 'phan_tich_san', 0, 'Phân tích ' . $data['shop']['name'] . ' từ ' . $from . ' đến ' . $to);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="phan-tich-' . $san . '-' . $from . '-' . $to . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $m = $data['money'];
        fputcsv($out, array_merge([$data['r']['hourly'] ? 'Giờ' : 'Ngày', 'GMV (gồm đơn huỷ)', 'Món bán ra', 'Đơn hàng SKU', 'Đơn hàng', 'Đơn huỷ', 'GMV đơn huỷ', 'Khách trả (trừ huỷ)'], $m ? ['Tiền hoàn đã quyết toán', 'Tiền về ví'] : []));
        foreach ($data['r']['cur']['s'] as $k => $v) {
            fputcsv($out, array_merge([$data['r']['hourly'] ? sprintf('%02d:00', $k) : $k], array_map(static fn ($c) => $c === 'refund' && $data['san'] === 'tiktok' && !$v['refund_known'] ? '' : (int) round($v[$c]), array_merge(['gmv', 'units', 'sku_orders', 'orders', 'cancel', 'cancel_gmv', 'rev'], $m ? ['refund', 'payout'] : []))));
        }
        exit;
    }
    echo view('layout', $shared + ['title' => 'Phân tích từng sàn', 'active' => 'phan-tich-san', 'content' => view('market-analytics', $shared + $data), 'bodyClass' => 'is-module is-dash']);
    exit;
}

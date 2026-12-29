<?php
declare(strict_types=1);

/**
 * Lợi nhuận & mục tiêu (?p=loi-nhuan). Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var array $shared
 */
if ($page === 'loi-nhuan') {
    if (!Perm::canPage('loi-nhuan')) {
        deny($shared);
    }
    $get = static fn (string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
    $n = in_array($get('ky'), ['7', '14', '30'], true) ? (int) $get('ky') : 30;
    $ym = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $get('thang')) ? $get('thang') : ProfitRadar::month();
    $data = ['n' => $n, 'ym' => $ym, 'r' => null, 'g' => null, 'cr' => null, 'error' => null];
    try {
        set_time_limit(120);
        $from = date('Y-m-d', strtotime("-$n day"));
        $to = date('Y-m-d', strtotime('-1 day'));
        $data['r'] = ProfitRadar::report($from, $to);
        $data['g'] = ProfitRadar::goal($ym);
        $data['cr'] = ProfitRadar::cancelReasons($from, $to);
    } catch (Throwable $e) {
        error_log('loi-nhuan: ' . $e->getMessage());
        $data['error'] = 'Chưa đọc được số liệu: ' . $e->getMessage();
    }
    echo view('layout', $shared + ['title' => 'Lợi nhuận & mục tiêu', 'active' => 'loi-nhuan', 'content' => view('profit', $shared + $data), 'bodyClass' => 'is-module is-dash']);
    exit;
}

<?php
declare(strict_types=1);

/**
 * Kế hoạch GMV Max (?p=ke-hoach-gmv) và nút Áp dụng (?p=ke-hoach-gmv-ap-dung). Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var string $method @var array $shared
 */
if ($page === 'ke-hoach-gmv-ap-dung') {
    $to = url('ke-hoach-gmv');
    if ($method !== 'POST' || !csrf_valid()) {
        flash('ke-hoach-gmv', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect($to);
    }
    if (!Perm::canPage('ke-hoach-gmv') || !Perm::isManager()) {
        flash('ke-hoach-gmv', 'bad|Chỉ quản lý / quản trị mới được sửa quảng cáo.');
        redirect($to);
    }
    $s = static fn (string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    try {
        set_time_limit(120);
        flash('ke-hoach-gmv', 'ok|' . GmvPlan::apply(preg_replace('/\D/', '', $s('campaign_id')), $s('roi'), $s('budget')));
    } catch (Throwable $e) {
        flash('ke-hoach-gmv', 'bad|' . $e->getMessage());
    }
    redirect($to);
}

if ($page === 'ke-hoach-gmv') {
    if (!Perm::canPage('ke-hoach-gmv')) {
        deny($shared);
    }
    $data = ['p' => null, 'g' => null, 'error' => null, 'flash' => flash('ke-hoach-gmv')];
    try {
        set_time_limit(120);
        if (TikTokAds::configured()) {
            $data['p'] = GmvPlan::build();
            $data['g'] = ProfitRadar::goal(ProfitRadar::month());
        }
    } catch (Throwable $e) {
        error_log('ke-hoach-gmv: ' . $e->getMessage());
        $data['error'] = 'Chưa lập được kế hoạch: ' . $e->getMessage();
    }
    echo view('layout', $shared + ['title' => 'Kế hoạch GMV Max', 'active' => 'ke-hoach-gmv', 'content' => view('gmv-plan', $shared + $data), 'bodyClass' => 'is-module is-dash']);
    exit;
}

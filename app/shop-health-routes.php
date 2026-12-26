<?php
declare(strict_types=1);

/**
 * Tình trạng tài khoản shop Shopee (?p=tinh-trang-shop). Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var string $method @var array $shared
 */
if ($page === 'tinh-trang-shop-tai') {
    if ($method !== 'POST' || !csrf_valid()) {
        flash('tinh-trang-shop', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect(url('tinh-trang-shop'));
    }
    if (!Perm::canPage('tinh-trang-shop')) {
        flash('tinh-trang-shop', 'bad|Tài khoản chưa được cấp quyền phân hệ Thương mại điện tử.');
        redirect(url());
    }
    set_time_limit(180);
    $done = 0;
    $bad = [];
    try {
        foreach (ShopHealth::all() as $s) {
            try {
                ShopHealth::sync((int) $s['id']);
                $done++;
            } catch (Throwable $e) {
                $bad[] = $s['name'] . ': ' . $e->getMessage();
            }
        }
    } catch (Throwable $e) {
        $bad[] = $e->getMessage();
    }
    flash('tinh-trang-shop', (!$bad ? 'ok|' : ($done ? 'warn|' : 'bad|')) . ($done ? 'Đã cập nhật ' . $done . ' shop Shopee. ' : '') . ($bad ? 'Chưa tải được: ' . implode(' · ', $bad) : ''));
    $shop = (string) ($_POST['shop'] ?? '');
    redirect(url('tinh-trang-shop', $shop !== '' ? ['shop' => $shop] : []));
}

if ($page === 'tinh-trang-shop') {
    $data = ['flash' => flash('tinh-trang-shop'), 'error' => null, 'shops' => [], 'shop' => null, 'titles' => []];
    try {
        $data['shops'] = ShopHealth::all();
        $data['shop'] = array_column($data['shops'], null, 'id')[(string) ($_GET['shop'] ?? '')] ?? ($data['shops'][0] ?? null);
        if ($data['shop']) {
            $data['titles'] = ShopHealth::titles((int) $data['shop']['id']);
        }
    } catch (Throwable $e) {
        $data['error'] = $e->getMessage();
    }
    echo view('layout', $shared + ['title' => 'Tình trạng tài khoản shop Shopee', 'active' => 'tinh-trang-shop', 'content' => view('shop-health', $shared + $data), 'bodyClass' => 'is-module is-dash']);
    exit;
}

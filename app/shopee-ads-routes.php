<?php
declare(strict_types=1);

/**
 * Trang Quảng cáo Shopee (?p=shopee-ads) và các thao tác shopee-ads-*: bản sao của Quảng cáo TikTok.
 * Được public/index.php nạp sau khi đã đăng nhập; có sẵn $page, $method, $shared.
 * @var string $page @var string $method @var array $shared
 */
if (str_starts_with($page, 'shopee-ads-')) {
    $back = static function (): string {
        $q = [];
        foreach (['from', 'to'] as $k) {
            $v = (string) ($_POST[$k] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                $q[$k] = $v;
            }
        }
        return url('shopee-ads', $q);
    };
    if ($method !== 'POST' || !csrf_valid()) {
        flash('shopee-ads', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect(url('shopee-ads'));
    }
    if (!Perm::canPage('shopee-ads')) {
        flash('shopee-ads', 'bad|Tài khoản chưa được cấp quyền phân hệ Thương mại điện tử.');
        redirect(url());
    }
    if (in_array($page, ['shopee-ads-edit', 'shopee-ads-settings', 'shopee-ads-group-add'], true) && !Perm::isManager()) {
        flash('shopee-ads', 'bad|Chỉ quản lý / quản trị mới được sửa quảng cáo và cài đặt.');
        redirect($back());
    }
    try {
        switch ($page) {
            case 'shopee-ads-sync':
                set_time_limit(300);
                session_write_close();
                $msgs = $bad = [];
                foreach (ShopeeAds::accounts() as $a) {
                    try {
                        $r = ShopeeAds::sync((int) $a['shop_id'], max(1, min(31, (int) ($_POST['days'] ?? 3))));
                        $msgs[] = $a['shop_name'] . ': ' . $r['campaigns'] . ' chiến dịch, ' . $r['hours'] . ' dòng theo giờ';
                    } catch (Throwable $e) {
                        $bad[] = $a['shop_name'] . ': ' . $e->getMessage();
                    }
                }
                session_start();
                flash('shopee-ads', ($msgs ? 'ok|Đồng bộ xong. ' . implode(' · ', $msgs) : 'bad|Chưa đồng bộ được shop nào.') . ($bad ? ' · Lỗi: ' . implode(' · ', $bad) : ''));
                break;
            case 'shopee-ads-edit':
                $cid = preg_replace('/\D/', '', (string) ($_POST['campaign_id'] ?? ''));
                $field = (string) ($_POST['field'] ?? '');
                $value = (string) ($_POST['value'] ?? '');
                if ($field === 'budget') {
                    $value = preg_replace('/\D/', '', $value);
                }
                flash('shopee-ads', 'ok|' . ShopeeAds::update($cid, $field, $value));
                break;
            case 'shopee-ads-group':
                if (!Perm::isManager() && !Perm::can('shopee-ads')) {
                    throw new ShopeeAdsError('Không có quyền.');
                }
                ShopeeAds::setGroup(preg_replace('/\D/', '', (string) ($_POST['product_id'] ?? '')), (int) ($_POST['group_id'] ?? 0));
                flash('shopee-ads', 'ok|Đã ghép nhóm sản phẩm.');
                break;
            case 'shopee-ads-group-add':
                ShopeeAds::db();
                TikTokAds::addGroup((string) ($_POST['name'] ?? ''));
                flash('shopee-ads', 'ok|Đã thêm nhóm sản phẩm.');
                break;
            case 'shopee-ads-settings':
                $pct = static fn (string $k): string => (string) max(0, min(100, (float) str_replace(',', '.', (string) ($_POST[$k] ?? '0'))));
                Settings::set('tiktok_vat_pct', $pct('vat_pct'));
                Records::log('Cài đặt QC Shopee', 'shopee_ads', 0, 'VAT ' . $pct('vat_pct') . '%');
                flash('shopee-ads', 'ok|Đã lưu cài đặt.');
                break;
            default:
                throw new ShopeeAdsError('Thao tác không hợp lệ.');
        }
    } catch (Throwable $e) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $known = $e instanceof ShopeeAdsError || $e instanceof ShopeeError || $e instanceof TikTokAdsError;
        flash('shopee-ads', 'bad|' . ($known ? $e->getMessage() : 'Lỗi: ' . $e->getMessage()));
    }
    redirect($back());
}

if ($page === 'shopee-ads') {
    $valid = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
    $to = (string) ($_GET['to'] ?? '');
    $from = (string) ($_GET['from'] ?? '');
    $to = $valid($to) ? $to : date('Y-m-d');
    $from = $valid($from) && $from <= $to ? $from : $to;
    if (strtotime($to) - strtotime($from) > 92 * 86400) {
        $from = date('Y-m-d', strtotime($to . ' -92 day'));
    }
    $data = ['configured' => ShopeeAds::configured(), 'flash' => flash('shopee-ads'), 'error' => null, 'accounts' => [], 'shops' => [],
        'from' => $from, 'to' => $to, 'd' => null, 'canEdit' => Perm::isManager()];
    try {
        $data['shops'] = Shopee::shops();
        $data['accounts'] = ShopeeAds::accounts();
        AutoSync::ensureShopeeAds($from); // ngày chưa có số liệu => tải từ Shopee, lưu DB
        $data['d'] = ShopeeAds::dashboard($from, $to);
    } catch (Throwable $e) {
        $data['error'] = $e->getMessage();
    }
    $content = view('shopee-ads', $shared + $data);
    echo view('layout', $shared + ['title' => 'Quảng cáo Shopee', 'active' => 'shopee-ads', 'content' => $content, 'bodyClass' => 'is-module is-dash']);
    exit;
}

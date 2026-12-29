<?php
declare(strict_types=1);

/**
 * Trang Flash sale & chương trình sàn (?p=flash-sale) và các thao tác flash-sale-*. Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var string $method @var array $shared
 */
if (in_array($page, ['flash-sale-sync', 'flash-sale-tao', 'flash-sale-dung', 'flash-sale-ct', 'flash-sale-ct-xoa'], true)) {
    $key = (string) ($_POST['shop'] ?? '');
    $to = url('flash-sale', $key !== '' ? ['shop' => $key] : []);
    if ($method !== 'POST' || !csrf_valid()) {
        flash('flash-sale', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect(url('flash-sale'));
    }
    if (!Perm::canPage('flash-sale')) {
        flash('flash-sale', 'bad|Tài khoản chưa được cấp quyền phân hệ Thương mại điện tử.');
        redirect(url());
    }
    if (in_array($page, ['flash-sale-tao', 'flash-sale-dung'], true) && !Perm::isManager()) {
        flash('flash-sale', 'bad|Chỉ quản lý / quản trị mới được tạo hoặc dừng flash sale trên sàn.');
        redirect($to);
    }
    try {
        if ($page === 'flash-sale-ct') {
            $n = FlashSale::savePrograms((string) ($_POST['text'] ?? ''));
            Records::log('Cập nhật chương trình sàn', 'flash_sale', 0, $n . ' chiến dịch TikTok Shop');
            flash('flash-sale', 'ok|Đã cập nhật ' . $n . ' chiến dịch của TikTok Shop.');
            redirect($to . '#chuong-trinh');
        }
        if ($page === 'flash-sale-ct-xoa') {
            FlashSale::removeProgram((string) ($_POST['id'] ?? ''));
            flash('flash-sale', 'ok|Đã bỏ chiến dịch khỏi danh sách trong CRM.');
            redirect($to . '#chuong-trinh');
        }
        $shop = FlashSale::shop($key) ?? throw new FlashSaleError('Không tìm thấy shop này.');
        set_time_limit(120);
        if ($page === 'flash-sale-sync') {
            flash('flash-sale', 'ok|Đã tải ' . FlashSale::sync($shop) . ' flash sale của ' . $shop['name'] . '.');
        } elseif ($page === 'flash-sale-dung') {
            $t = FlashSale::stop($shop, (string) ($_POST['id'] ?? ''));
            Records::log('Dừng flash sale', 'flash_sale', 0, $shop['name'] . ': ' . $t);
            flash('flash-sale', 'ok|Đã dừng flash sale "' . $t . '" trên sàn.');
        } else {
            try {
                $arr = static fn (string $k): array => is_array($_POST[$k] ?? null) ? $_POST[$k] : [];
                $items = FlashSale::clean($shop, $arr('sku'), $arr('price'), $arr('qty'), $arr('per'));
                $bad = [];
                if ($shop['platform'] === 'tiktok') {
                    $title = trim((string) ($_POST['title'] ?? ''));
                    FlashSale::createTikTok($shop, $title, (int) strtotime((string) ($_POST['begin'] ?? '')), (int) strtotime((string) ($_POST['end'] ?? '')), $items);
                } else {
                    ['ok' => $done, 'bad' => $bad] = FlashSale::createShopeeMany($shop, array_map(static fn ($s) => is_scalar($s) ? (int) $s : 0, $arr('slot')), $items);
                    $title = 'khung ' . implode(', ', $done);
                }
            } catch (Throwable $e) { // giữ lại những gì đã nhập
                $_SESSION['flash_sale_old'] = array_intersect_key($_POST, array_flip(['title', 'begin', 'end', 'slot', 'sku', 'price', 'qty', 'per']));
                $to = url('flash-sale', ['shop' => $key, 'tao' => 1]);
                throw $e;
            }
            Records::log('Tạo flash sale', 'flash_sale', 0, $shop['name'] . ': ' . $title . ' (' . count($items) . ' SKU)');
            flash('flash-sale', ($bad ? 'warn|Đã tạo flash sale "' . $title . '", nhưng có ' . count($bad) . ' chỗ sàn không nhận: ' . implode(' · ', $bad) : 'ok|Đã tạo flash sale "' . $title . '" với ' . count($items) . ' SKU trên ' . $shop['name'] . '.'));
            try {
                FlashSale::sync($shop);
            } catch (Throwable) { // đã tạo xong; danh sách sẽ tự tải lại sau
            }
        }
    } catch (Throwable $e) {
        flash('flash-sale', 'bad|' . $e->getMessage());
    }
    redirect($to);
}

if ($page === 'flash-sale') {
    $data = ['flash' => flash('flash-sale'), 'error' => null, 'shops' => [], 'shop' => null, 'state' => ['at' => 0, 'error' => '', 'scope' => false],
        'list' => [], 'programs' => [], 'canEdit' => Perm::isManager(), 'new' => null];
    try {
        $data['shops'] = FlashSale::shops();
        $data['shop'] = FlashSale::shop((string) ($_GET['shop'] ?? '')) ?? ($data['shops'][0] ?? null);
        $data['programs'] = FlashSale::programs();
        if ($shop = $data['shop']) {
            if (!FlashSale::state($shop)['at']) { // lần đầu mở: tải ngay; các lần sau lịch chạy nền tự tải
                try {
                    FlashSale::sync($shop);
                } catch (Throwable) {
                }
            }
            $data['state'] = FlashSale::state($shop);
            $data['list'] = FlashSale::all($shop);
            if (isset($_GET['tao']) && $data['canEdit']) {
                $old = $_SESSION['flash_sale_old'] ?? [];
                unset($_SESSION['flash_sale_old']);
                if (!$old && ($cp = (string) ($_GET['chep'] ?? '')) !== '') { // tạo lại từ flash sale cũ
                    foreach ($data['list'] as $f) {
                        if ((string) $f['id'] === $cp) {
                            foreach ($f['items'] as $i) {
                                $k = $i['product'] . ':' . $i['sku'];
                                $old['sku'][] = $k;
                                $old['price'][$k] = (string) (int) $i['price'];
                                $old['qty'][$k] = $i['qty'] > 0 ? (string) $i['qty'] : '';
                                $old['per'][$k] = $i['per'] > 0 ? (string) $i['per'] : '';
                            }
                        }
                    }
                }
                $data['new'] = ['products' => FlashSale::products($shop), 'ratio' => FlashSale::payoutRatio($shop), 'old' => $old, 'slots' => [], 'slotError' => null, 'criteria' => []];
                if ($shop['platform'] === 'shopee') {
                    try {
                        $data['new']['slots'] = FlashSale::slots($shop);
                    } catch (Throwable $e) {
                        $data['new']['slotError'] = $e->getMessage();
                    }
                    try {
                        $data['new']['criteria'] = FlashSale::criteria($shop);
                    } catch (Throwable) { // chỉ là gợi ý; Shopee vẫn tự kiểm tra khi tạo
                    }
                }
            }
        }
    } catch (Throwable $e) {
        $data['error'] = $e->getMessage();
    }
    $content = view($data['new'] ? 'flash-sale-new' : 'flash-sale', $shared + $data);
    echo view('layout', $shared + ['title' => 'Flash sale & chương trình sàn', 'active' => 'flash-sale', 'content' => $content, 'bodyClass' => 'is-module is-dash']);
    exit;
}

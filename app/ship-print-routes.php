<?php
declare(strict_types=1);

/**
 * In đơn sàn (?p=in-don-san). Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var string $method @var array $shared
 */
if (in_array($page, ['in-don-san-nhan', 'in-don-san-giao', 'in-don-san-da-in'], true)) { // gọi từ js/ship-print.js
    if ($method !== 'POST' || !csrf_valid()) {
        json_out(['error' => 'Phiên làm việc đã hết hạn, tải lại trang.'], 419);
    }
    if (!Perm::canPage('in-don-san')) {
        json_out(['error' => 'Tài khoản chưa được cấp quyền in đơn sàn.'], 403);
    }
    session_write_close(); // nhiều nhãn tải song song, không khoá phiên
    set_time_limit(180);
    try {
        $keys = ShipPrint::keys($_POST['keys'] ?? '');
        if ($page === 'in-don-san-nhan') {
            $u = ShipPrint::units([$keys[0]])[$keys[0]] ?? throw new ShipPrintError('Đơn không còn chờ giao (đã giao cho ĐVVC hoặc đã huỷ).');
            $type = ($_POST['loai'] ?? '') === 'SHIPPING_LABEL_AND_PACKING_SLIP' ? 'SHIPPING_LABEL_AND_PACKING_SLIP' : 'SHIPPING_LABEL';
            $pdf = ShipPrint::label($u, $type, ($_POST['kho_giay'] ?? '') === 'A5' ? 'A5' : 'A6');
            header('Content-Type: application/pdf');
            header('Cache-Control: no-store');
            header('Content-Length: ' . strlen($pdf));
            echo $pdf;
            exit;
        }
        if ($page === 'in-don-san-giao') {
            $r = ShipPrint::ship($keys, ($_POST['cach'] ?? '') === 'DROP_OFF' ? 'DROP_OFF' : 'PICKUP');
            if ($r['ok']) {
                Records::log('Chuẩn bị hàng trên sàn', 'in_don_san', 0, count($r['ok']) . ' kiện: ' . implode(', ', array_map(static fn ($k) => explode('|', $k)[1], $r['ok'])));
            }
            json_out($r + ['error' => null]);
        }
        $on = ($_POST['on'] ?? '') === '1';
        $n = ShipPrint::mark($keys, $on);
        Records::log($on ? 'In nhãn đơn sàn' : 'Bỏ đánh dấu đã in', 'in_don_san', 0, $n . ' kiện');
        json_out(['n' => $n, 'error' => null]);
    } catch (Throwable $e) {
        if (!$e instanceof ShipPrintError) {
            error_log('in-don-san: ' . $e->getMessage());
        }
        json_out(['error' => $e instanceof ShipPrintError ? $e->getMessage() : 'Có lỗi: ' . mb_substr($e->getMessage(), 0, 200), 'scope' => str_contains($e->getMessage(), 'chưa có quyền Fulfillment')], 422);
    }
}

if (in_array($page, ['in-don-san-tai', 'in-don-san-kho'], true)) {
    $q = [];
    parse_str((string) ($_POST['back'] ?? ''), $q); // giữ nguyên bộ lọc đang xem
    $to = url('in-don-san', array_filter(array_intersect_key($q, array_flip(['tt', 'shop', 'kho', 'in', 'loai', 'dvvc', 'q'])), 'is_string'));
    if ($method !== 'POST' || !csrf_valid()) {
        flash('in-don-san', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect($to);
    }
    if (!Perm::canPage('in-don-san')) {
        deny($shared);
    }
    if ($page === 'in-don-san-kho') {
        if (!Perm::isManager()) {
            flash('in-don-san', 'bad|Chỉ quản lý / quản trị mới được đặt tên kho.');
            redirect($to);
        }
        ShipPrint::rename(is_array($_POST['ten'] ?? null) ? $_POST['ten'] : []);
        Records::log('Đặt tên kho sàn', 'in_don_san', 0, 'Tên kho trên trang In đơn sàn');
        flash('in-don-san', 'ok|Đã lưu tên kho.');
        redirect($to);
    }
    set_time_limit(300);
    $n = 0;
    $err = [];
    foreach (FlashSale::shops() as $s) {
        try {
            $n += ShipPrint::refresh($s, 80);
        } catch (Throwable $e) {
            $err[] = $s['name'] . ': ' . $e->getMessage();
        }
    }
    flash('in-don-san', $err ? 'bad|Chưa tải được đơn. ' . implode(' · ', $err) : 'ok|Đã tải ' . num($n) . ' đơn đang chờ giao từ sàn.');
    redirect($to);
}

if ($page === 'in-don-san-nhat') { // phiếu nhặt hàng, mở tab mới
    if (!Perm::canPage('in-don-san')) {
        deny($shared);
    }
    try {
        if ($method !== 'POST' || !csrf_valid()) {
            throw new ShipPrintError('Phiên làm việc đã hết hạn, tải lại trang In đơn sàn.');
        }
        $units = ShipPrint::units(ShipPrint::keys($_POST['keys'] ?? ''));
        if (!$units) {
            throw new ShipPrintError('Các đơn này không còn chờ giao.');
        }
        echo view('ship-pick', ['groups' => ShipPrint::groups($units), 'n' => count($units), 'user' => $shared['user']]);
        exit;
    } catch (ShipPrintError $e) {
        flash('in-don-san', 'bad|' . $e->getMessage());
        redirect(url('in-don-san'));
    }
}

if ($page === 'in-don-san') {
    if (!Perm::canPage('in-don-san')) {
        deny($shared);
    }
    $data = ['flash' => flash('in-don-san'), 'error' => null, 'shops' => [], 'units' => [], 'img' => []];
    try {
        $data['shops'] = array_column(FlashSale::shops(), null, 'key');
        $data['units'] = ShipPrint::units();
        foreach ($data['shops'] as $k => $s) {
            $data['img'][$k] = MarketAnalytics::images($s);
        }
    } catch (Throwable $e) {
        error_log('in-don-san: ' . $e->getMessage());
        $data['error'] = 'Chưa đọc được đơn: ' . $e->getMessage();
    }
    echo view('layout', $shared + ['title' => 'In đơn sàn', 'active' => 'in-don-san', 'content' => view('ship-print', $shared + $data), 'bodyClass' => 'is-module is-dash']);
    exit;
}

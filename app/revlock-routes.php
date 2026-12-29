<?php
declare(strict_types=1);

/**
 * Mã PIN xem doanh thu (app/RevLock.php). Nạp sau khi đã đăng nhập; có sẵn $page, $method, $shared.
 * ma-pin: trang nhập mã (nhân viên) / đặt mã (anh Hoàng). ma-pin-luu: POST + CSRF, op = mo | khoa | dat | khoa-het.
 * @var string $page @var string $method @var array $shared
 */
if ($page === 'ma-pin-luu') {
    $back = safe_back($_POST['back'] ?? null, url('ma-pin'));
    if ($method !== 'POST' || !csrf_valid() || !Records::ready()) {
        flash('pin', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect(url('ma-pin'));
    }
    $err = null;
    switch ((string) ($_POST['op'] ?? '')) {
        case 'mo':
            $err = RevLock::open((string) ($_POST['pin'] ?? ''));
            if ($err === null) {
                flash('pin', 'ok|Đã mở doanh thu trong ' . intdiv(RevLock::OPEN_SECONDS, 60) . ' phút.');
                redirect($back);
            }
            break;
        case 'khoa':
            RevLock::close();
            flash('pin', 'ok|Đã khoá lại doanh thu trên máy này.');
            redirect($back);
        case 'dat':
            $err = RevLock::setPin((string) ($_POST['pin'] ?? ''), (string) ($_POST['pin2'] ?? ''));
            if ($err === null) {
                flash('pin', 'ok|Đã lưu mã PIN mới. Ai đang mở bằng mã cũ đã bị khoá lại.');
            }
            break;
        case 'khoa-het':
            if (!RevLock::isOwner()) {
                $err = 'Chỉ tài khoản của anh Hoàng làm được thao tác này.';
                break;
            }
            RevLock::closeAll();
            flash('pin', 'ok|Đã khoá doanh thu với mọi người đang mở.');
            break;
        default:
            $err = 'Thao tác không hợp lệ.';
    }
    if ($err !== null) {
        flash('pin', 'bad|' . $err);
    }
    redirect(url('ma-pin', $back !== url('ma-pin') ? ['ve' => $back] : []));
}

if ($page === 'ma-pin') {
    $content = view('pages/ma-pin', $shared + ['back' => safe_back($_GET['ve'] ?? null, url())]);
    echo view('layout', $shared + ['title' => 'Mã PIN doanh thu', 'active' => 'ma-pin', 'content' => $content, 'bodyClass' => 'is-module is-dash']);
    exit;
}

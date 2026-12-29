<?php
declare(strict_types=1);

/**
 * Trung tâm bảo mật (app/Security.php). Nạp sau khi đã đăng nhập; có sẵn $page, $method, $shared.
 * bao-mat: trang (tab tong-quan / thiet-bi / kho / canh-bao); POST op=xem trên chính trang này để mở mật khẩu (không chuyển hướng, không lưu lại).
 * bao-mat-luu: mọi thao tác ghi (POST + CSRF, op=...).
 * @var string $page @var string $method @var array $shared
 */
if ($page === 'bao-mat-luu') {
    $tab = preg_replace('/[^a-z-]/', '', (string) ($_POST['tab'] ?? 'tong-quan'));
    $back = url('bao-mat', ['tab' => $tab]);
    if ($method !== 'POST' || !csrf_valid()) {
        flash('sec', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect($back);
    }
    $op = (string) ($_POST['op'] ?? '');
    $admin = Perm::isAdmin();
    $adminOps = ['thiet-bi', 'bat-tat', 'luu-tk', 'xoa-tk', 'da-kiem-tra', 'duyet-xem', 'xu-ly', 'ghi-canh-bao'];
    try {
        if (in_array($op, $adminOps, true) && !$admin) {
            throw new RuntimeException('Chỉ quản trị được làm thao tác này.');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $msg = match ($op) {
            'thiet-bi' => Security::decide($id, (string) ($_POST['do'] ?? '')),
            'bat-tat' => (function (): string {
                $on = ($_POST['on'] ?? '') === '1';
                if ($on) {
                    Security::trustCurrent(Perm::me()['username'], 'Máy bật xác nhận thiết bị');
                }
                Settings::set('device_confirm', $on ? '1' : '0');
                Security::event('cau-hinh', 'thap', Perm::me()['username'], ($on ? 'Bật' : 'Tắt') . ' xác nhận thiết bị mới khi đăng nhập CRM');
                Records::log('update', 'settings', 0, ($on ? 'Bật' : 'Tắt') . ' xác nhận thiết bị mới');
                if (!$on) {
                    Security::notifyAdmins('shield', Perm::me()['name'] . ' vừa tắt duyệt máy lạ. Đúng tài khoản và mật khẩu là vào được CRM từ mọi máy.', url('bao-mat'), Perm::me()['username']);
                }
                return $on ? 'Đã bật: máy lạ đăng nhập phải chờ quản trị cho phép.' : 'Đã tắt: đúng tài khoản và mật khẩu là vào được từ mọi máy.';
            })(),
            'xoa-thiet-bi-cua-toi' => (function () use ($id): string {
                $d = Security::device($id);
                if (!$d || $d['username'] !== Perm::me()['username']) {
                    throw new RuntimeException('Không tìm thấy thiết bị.');
                }
                return Security::decide($id, 'xoa');
            })(),
            'luu-tk' => (Security::saveVault($_POST, $id) ? 'Đã lưu tài khoản. Mật khẩu được mã hoá trên server.' : ''),
            'xoa-tk' => (Security::deleteVault($id) ?? 'Đã gỡ tài khoản khỏi kho.'),
            'da-kiem-tra' => (Security::markChecked($id) ?? 'Đã ghi nhận hôm nay đã kiểm tra thiết bị trên sàn.'),
            'xin-xem' => (Security::requestAccess($id, (string) ($_POST['reason'] ?? '')) ?? 'Đã gửi yêu cầu, quản trị sẽ được báo ngay.'),
            'duyet-xem' => (Security::decideAccess($id, ($_POST['do'] ?? '') === 'duyet', (int) ($_POST['minutes'] ?? 60)) ?? 'Đã xử lý yêu cầu.'),
            'xu-ly' => (Security::resolve($id, trim((string) ($_POST['note'] ?? ''))) ?? 'Đã đánh dấu đã xử lý.'),
            'ghi-canh-bao' => (function (): string {
                $t = trim((string) ($_POST['title'] ?? ''));
                if ($t === '') {
                    throw new RuntimeException('Nhập nội dung cảnh báo.');
                }
                $p = in_array($_POST['platform'] ?? '', Security::PLATFORMS, true) ? (string) $_POST['platform'] : 'Khác';
                Security::report($p, $t, trim((string) ($_POST['detail'] ?? '')));
                return 'Đã ghi cảnh báo và báo cho quản trị.';
            })(),
            default => throw new RuntimeException('Thao tác không hợp lệ.'),
        };
        flash('sec', 'ok|' . $msg);
    } catch (Throwable $e) {
        flash('sec', 'bad|' . $e->getMessage());
    }
    redirect($back . (isset($_POST['ret']) && preg_match('/^[a-z0-9=&_-]{0,80}$/', (string) $_POST['ret']) ? '&' . $_POST['ret'] : ''));
}

if ($page === 'bao-mat') {
    $reveal = null;
    $revealErr = null;
    if ($method === 'POST' && ($_POST['op'] ?? '') === 'xem') {
        if (!csrf_valid()) {
            $revealErr = 'Phiên làm việc đã hết hạn, vui lòng thử lại.';
        } else {
            try {
                $reveal = Security::reveal((int) ($_POST['id'] ?? 0), (string) ($_POST['me_password'] ?? ''));
            } catch (Throwable $e) {
                $revealErr = $e->getMessage();
            }
        }
        $_GET['tab'] = 'kho';
        header('Cache-Control: no-store');
    }
    $content = view('pages/bao-mat', $shared + ['reveal' => $reveal, 'revealErr' => $revealErr]);
    echo view('layout', $shared + ['title' => 'Trung tâm bảo mật', 'active' => 'bao-mat', 'content' => $content, 'bodyClass' => 'is-module is-dash']);
    exit;
}

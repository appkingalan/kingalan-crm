<?php
declare(strict_types=1);

/**
 * Thao tác của trang Tin nhắn khách hàng (?p=tin-nhan-kh): ảnh đại diện khách, gửi tin, đánh dấu đã đọc,
 * tải lại hội thoại, cập nhật ngay, kết nối / gỡ Fanpage Facebook. Nạp sau khi đã đăng nhập; có sẵn $page, $method.
 * @var string $page @var string $method
 */
if (in_array($page, ['cs-anh', 'cs-gui', 'cs-doc', 'cs-tai', 'cs-dong-bo', 'fb-ket-noi', 'fb-ngat', 'zalo-ket-noi', 'zalo-ngat', 'zalo-zns', 'cs-mau'], true)) {
    if (!Perm::canPage('tin-nhan-kh')) {
        http_response_code(403);
        flash('cs', 'bad|Tài khoản chưa được cấp quyền Chăm sóc khách hàng / Thương mại điện tử.');
        redirect(url());
    }
    if ($page === 'cs-anh') { // ảnh đại diện khách đã tải về máy chủ
        $path = CsInbox::avatarPath((string) ($_GET['f'] ?? ''));
        if (!$path) {
            http_response_code(404);
            exit;
        }
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=604800');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
    $pf = array_key_exists($_POST['pf'] ?? '', CsInbox::PLATFORMS) ? (string) $_POST['pf'] : 'tiktok';
    $acc = preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($_POST['acc'] ?? ''));
    $conv = mb_substr((string) ($_POST['conv'] ?? ''), 0, 80);
    $back = url('tin-nhan-kh', array_filter(['tab' => $pf, 'a' => $conv !== '' ? $acc : '', 'c' => $conv]));
    if ($method !== 'POST' || !csrf_valid()) {
        flash('cs', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect($back);
    }
    try {
        switch ($page) {
            case 'cs-gui':
                $c = CsInbox::conversation($pf, $acc, $conv) ?? throw new RuntimeException('Không tìm thấy hội thoại.');
                CsInbox::send($pf, $acc, $conv, (string) ($_POST['text'] ?? ''));
                Records::log('create', 'cs_tin_nhan', 0, 'Trả lời khách ' . CsInbox::PLATFORMS[$pf] . ' "' . $c['buyer_name'] . '": ' . mb_substr(trim((string) $_POST['text']), 0, 200));
                CsNotify::clear($pf, $acc, $conv);
                flash('cs', 'ok|Đã gửi tin cho ' . ($c['buyer_name'] ?: 'khách') . ' qua ' . CsInbox::PLATFORMS[$pf] . '.');
                break;
            case 'cs-mau':
                if (!Perm::isManager()) {
                    throw new RuntimeException('Chỉ quản lý sửa được câu trả lời nhanh.');
                }
                $n = CsInbox::saveQuick((string) ($_POST['mau'] ?? ''));
                Records::log('sua', 'cs_tin_nhan', 0, 'Sửa câu trả lời nhanh (' . $n . ' câu)');
                flash('cs', 'ok|Đã lưu ' . $n . ' câu trả lời nhanh.');
                break;
            case 'cs-doc':
                CsInbox::markRead($pf, $acc, $conv);
                flash('cs', 'ok|Đã đánh dấu đã đọc.');
                break;
            case 'cs-tai':
                $n = CsInbox::reload($pf, $acc, $conv);
                flash('cs', 'ok|Đã tải ' . num($n) . ' tin nhắn mới nhất từ ' . CsInbox::PLATFORMS[$pf] . '.');
                break;
            case 'cs-dong-bo':
                @set_time_limit(90);
                $lines = CsInbox::syncAll(time() + 45, true); // máy chủ web cắt yêu cầu dài (503); phần còn lại chạy nền mỗi 10 phút
                flash('cs', 'ok|' . ($lines ? implode(' · ', $lines) : 'Chưa có tài khoản nào được kết nối.'));
                $back = url('tin-nhan-kh', ['tab' => $pf]);
                break;
            case 'fb-ket-noi':
                if (!Perm::isManager()) {
                    throw new RuntimeException('Chỉ quản lý mới kết nối được Fanpage.');
                }
                if (!Facebook::configured()) {
                    throw new RuntimeException('Chưa khai báo FB_APP_ID / FB_APP_SECRET trong file .env trên server.');
                }
                $_SESSION['fb_state'] = bin2hex(random_bytes(16));
                $_SESSION['fb_auth_started'] = time();
                redirect(Facebook::authUrl($_SESSION['fb_state']));
            case 'fb-ngat':
                if (!Perm::isManager()) {
                    throw new RuntimeException('Chỉ quản lý mới gỡ được Fanpage.');
                }
                $p = Facebook::page($acc) ?? throw new RuntimeException('Không tìm thấy trang.');
                Facebook::disconnect($acc);
                Records::log('delete', 'fb_pages', 0, 'Gỡ kết nối Fanpage ' . $p['name']);
                flash('cs', 'ok|Đã gỡ trang ' . $p['name'] . ' khỏi CRM (tin nhắn cũ vẫn giữ).');
                $back = url('tin-nhan-kh', ['tab' => 'facebook']);
                break;
            case 'zalo-ket-noi':
                if (!Perm::isManager()) {
                    throw new RuntimeException('Chỉ quản lý mới kết nối được Zalo OA.');
                }
                if (!Zalo::configured()) {
                    throw new RuntimeException('Chưa khai báo ZALO_APP_ID / ZALO_APP_SECRET trong file .env trên server.');
                }
                $_SESSION['zalo_state'] = bin2hex(random_bytes(16));
                $_SESSION['zalo_verifier'] = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
                $_SESSION['zalo_auth_started'] = time();
                redirect(Zalo::authUrl($_SESSION['zalo_state'], $_SESSION['zalo_verifier']));
            case 'zalo-ngat':
                if (!Perm::isManager()) {
                    throw new RuntimeException('Chỉ quản lý mới gỡ được Zalo OA.');
                }
                $o = Zalo::oa($acc) ?? throw new RuntimeException('Không tìm thấy Zalo OA.');
                Zalo::disconnect($acc);
                Records::log('delete', 'zalo_oas', 0, 'Gỡ kết nối Zalo OA ' . $o['name']);
                flash('cs', 'ok|Đã gỡ Zalo OA ' . $o['name'] . ' khỏi CRM (tin nhắn cũ vẫn giữ).');
                $back = url('tin-nhan-kh', ['tab' => 'zalo']);
                break;
            case 'zalo-zns':
                if (!Perm::isManager()) {
                    throw new RuntimeException('Chỉ quản lý mới gửi được ZNS.');
                }
                $o = Zalo::oa($acc) ?? throw new RuntimeException('Không tìm thấy Zalo OA.');
                $tpl = preg_replace('/\D/', '', (string) ($_POST['template_id'] ?? '')) ?? '';
                if ($tpl === '') {
                    throw new RuntimeException('Chọn mẫu ZNS.');
                }
                $params = [];
                foreach (preg_split('/\r?\n/', (string) ($_POST['params'] ?? '')) ?: [] as $line) {
                    if (str_contains($line, '=')) {
                        [$k, $v] = array_map('trim', explode('=', $line, 2));
                        if ($k !== '') {
                            $params[mb_substr($k, 0, 60)] = mb_substr($v, 0, 400);
                        }
                    }
                }
                $mid = Zalo::znsSend($o, (string) ($_POST['phone'] ?? ''), $tpl, $params);
                Records::log('create', 'zalo_zns', 0, 'Gửi ZNS mẫu ' . $tpl . ' tới ' . Zalo::phone84((string) $_POST['phone']) . ' qua OA ' . $o['name'] . ($mid !== '' ? ' (msg ' . $mid . ')' : ''));
                flash('cs', 'ok|Đã gửi ZNS tới ' . (string) $_POST['phone'] . '.');
                $back = url('tin-nhan-kh', ['tab' => 'zalo']);
                break;
        }
    } catch (Throwable $e) {
        flash('cs', 'bad|' . CsInbox::friendly($pf, $e->getMessage()));
    }
    redirect($back);
}

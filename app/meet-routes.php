<?php
declare(strict_types=1);

/**
 * Gọi điện / họp nhóm (app/Meet.php). Nạp TRƯỚC bước bắt buộc đăng nhập vì đối tác vào bằng link mời, không có tài khoản.
 * hop: trang cuộc họp · hop-api: thao tác trong cuộc họp (JSON) · hop-goi: cuộc gọi đến (JSON) · hop-tao: bấm gọi / tạo link (POST).
 * Mọi thứ khác của CRM vẫn nằm sau bước đăng nhập; khách chỉ chạm được vào đúng cuộc họp có mã trong link.
 * @var string $page @var string $method
 */
if (in_array($page, ['hop', 'hop-api', 'hop-goi', 'hop-tao'], true)) {
    header('Cache-Control: no-store');
    header('Referrer-Policy: no-referrer'); // link họp có mã bí mật
    $meetJson = static function (array $d, int $code = 200): never {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };
    $staff = null;
    try {
        $staff = Meet::staff();
        $csrfOk = $method === 'POST' && csrf_valid();
        $csrf = csrf_token();
        session_write_close(); // hỏi liên tục: không khoá các tab CRM khác của cùng người

        if ($page === 'hop-goi') { // mọi trang CRM hỏi định kỳ: có ai đang gọi mình không
            if (!$staff) {
                $meetJson(['error' => 'Chưa đăng nhập'], 401);
            }
            if ($method === 'POST') {
                if (!$csrfOk) {
                    $meetJson(['error' => 'Phiên làm việc đã hết hạn, tải lại trang.'], 419);
                }
                Meet::decline((int) ($_POST['id'] ?? 0), $staff['username']);
                $meetJson(['ok' => true]);
            }
            if (Records::ready()) {
                Chat::received($staff['username']);
            }
            if (isset($_GET['nhan'])) { // điện thoại vừa nhận thông báo đẩy khi CRM đang đóng: tính là đã nhận, không tính là đang online
                $meetJson(['ok' => true]);
            }
            Users::touch($staff['username']); // đang mở CRM ở bất kỳ trang nào = đang online
            $meetJson(['call' => Meet::incoming($staff['username'])]);
        }

        if ($page === 'hop-tao') {
            if (!$staff) {
                redirect(url('login'));
            }
            if (!$csrfOk) {
                redirect(url('chat'));
            }
            if (($_POST['kind'] ?? '') === 'link') {
                $at = strtotime((string) ($_POST['start_at'] ?? '')) ?: 0;
                $m = Meet::schedule((string) ($_POST['title'] ?? ''), $at > time() - 3600 && $at < time() + 366 * 86400 ? $at : 0, $staff);
                redirect(url('chat', ['link' => $m['token']]));
            }
            $room = Chat::room((int) ($_POST['room'] ?? 0));
            if (!$room) {
                redirect(url('chat'));
            }
            $m = Meet::call($room, ($_POST['mode'] ?? '') === 'audio' ? 'audio' : 'video', $staff);
            redirect(url('hop', ['t' => $m['token'], 'vao' => 1, 'thoai' => ($_POST['mode'] ?? '') === 'audio' ? 1 : null]));
        }

        $m = Meet::byToken((string) ($_GET['t'] ?? $_POST['t'] ?? ''));

        if ($page === 'hop') {
            if (!$m) {
                http_response_code(404);
            }
            echo view('meet', ['m' => $m, 'staff' => $staff, 'csrf' => $csrf]);
            exit;
        }

        // ---- hop-api ----
        if ($method !== 'POST') {
            $meetJson(['error' => 'Sai phương thức'], 405);
        }
        if (!$m) {
            $meetJson(['error' => 'Link họp không đúng.'], 404);
        }
        $a = (string) ($_POST['a'] ?? '');
        if ($a === 'vao') {
            if (!$csrfOk) {
                $meetJson(['error' => 'Trang mở đã lâu, tải lại trang rồi vào lại.'], 419);
            }
            $j = Meet::join($m, $staff, (string) ($_POST['name'] ?? ''), (int) ($_POST['pid'] ?? 0), (string) ($_POST['key'] ?? ''));
            $meetJson($j + ['ice' => $j['state'] === 'vao' ? Meet::ice($j['pid']) : []]);
        }
        // Các thao tác sau xác nhận bằng mã riêng cấp lúc vào (không dựa vào cookie nên không cần mã chống giả mạo).
        $me = Meet::person($m, (int) ($_POST['pid'] ?? 0), (string) ($_POST['key'] ?? ''));
        if (!$me) {
            $meetJson(['error' => 'Không nhận ra người dùng trong cuộc họp.'], 403);
        }
        if ($a === 'nhip') {
            $out = json_decode((string) ($_POST['out'] ?? '[]'), true);
            $r = Meet::poll($m, $me, explode(',', (string) ($_POST['ack'] ?? '')), $_POST, is_array($out) ? $out : []);
            if (($_POST['need_ice'] ?? '') === '1' && isset($r['people'])) { // khách vừa được cho vào
                $r['ice'] = Meet::ice((int) $me['id']);
            }
            $meetJson($r);
        }
        if ($a === 'roi') {
            Meet::leave($m, $me, ($_POST['han'] ?? '') === '1');
            $meetJson(['ok' => true]);
        }
        // Từ đây: chỉ người trong công ty, đang ở trong cuộc họp, còn phiên đăng nhập.
        if (!$staff || $me['username'] !== $staff['username'] || $me['state'] !== 'vao' || !Meet::open($m)) {
            $meetJson(['error' => 'Bạn không có quyền làm việc này.'], 403);
        }
        switch ($a) {
            case 'duyet':
                Meet::admit($m, (int) ($_POST['id'] ?? 0), ($_POST['ok'] ?? '') === '1');
                break;
            case 'moi-ra':
                Meet::kick($m, (int) ($_POST['id'] ?? 0));
                break;
            case 'khach':
                Meet::setGuest($m, ($_POST['on'] ?? '') === '1');
                break;
            case 'goi-them':
                $meetJson(['ok' => true, 'n' => Meet::ring($m, array_map('strval', (array) ($_POST['users'] ?? [])), $staff)]);
            case 'ket-thuc':
                if (!Meet::canEnd($m, $staff)) {
                    $meetJson(['error' => 'Chỉ người tạo cuộc họp hoặc quản lý mới kết thúc được cho mọi người.'], 403);
                }
                Meet::end($m);
                break;
            default:
                $meetJson(['error' => 'Không rõ thao tác'], 400);
        }
        $meetJson(['ok' => true]);
    } catch (Throwable $e) {
        if (!$e instanceof MeetError) {
            error_log('Meet: ' . $e->getMessage());
        }
        $msg = $e instanceof MeetError ? $e->getMessage() : 'Máy chủ đang lỗi, thử lại sau ít phút.';
        $code = $e instanceof MeetError && $e->getCode() >= 400 ? $e->getCode() : 500;
        if (in_array($page, ['hop-api', 'hop-goi'], true)) {
            $meetJson(['error' => $msg], $code);
        }
        http_response_code($code);
        echo view('meet', ['m' => null, 'staff' => $staff, 'csrf' => '', 'err' => $msg]);
        exit;
    }
}

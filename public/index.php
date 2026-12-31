<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

set_exception_handler(static fn (Throwable $ex) => show_crash($ex, is_string($_GET['p'] ?? null) ? $_GET['p'] : ''));
register_shutdown_function('fatal_guard'); // hết bộ nhớ / quá giờ: vẫn hiện trang báo lỗi và ghi sổ lỗi, không để trang trắng
$_GET = clean_query($_GET);
Backup::webShareKey(); // gói khoá Kho mật khẩu cho phần sao lưu (chỉ khi có khoá mới)

$nav   = require APP_PATH . '/navigation.php';
$pages = require APP_PATH . '/pages.php';

$page = (string) ($_GET['p'] ?? 'office');
if (!preg_match('/^[a-z0-9-]{1,40}$/', $page)) {
    $page = '404';
}
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ---- Đăng nhập / đăng xuất ----
if ($page === 'login') {
    if (Auth::check()) {
        redirect(url());
    }
    $error = flash('login');
    if ($method === 'POST') {
        if (!csrf_valid()) {
            $error = 'Phiên đăng nhập đã hết hạn, vui lòng thử lại.';
        } elseif (Auth::lockedFor() > 0) {
            $error = 'Bạn nhập sai quá nhiều lần. Thử lại sau ' . ceil(Auth::lockedFor() / 60) . ' phút.';
        } elseif (Auth::attempt((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''))) {
            $next = (string) ($_SESSION['_next'] ?? ''); // bấm thông báo khi đã hết phiên => đăng nhập xong mở đúng việc đó
            unset($_SESSION['_next']);
            redirect($next !== '' ? $next : url());
        } elseif (Auth::$device === 'pending') {
            redirect(url('cho-xac-nhan'));
        } elseif (Auth::$device === 'blocked') {
            $error = 'Thiết bị này đã bị quản trị chặn đăng nhập. Liên hệ quản trị nếu đây là máy của bạn.';
        } else {
            $error = Auth::lockedFor() > 0
                ? 'Bạn nhập sai quá nhiều lần. Thử lại sau 5 phút.'
                : 'Số điện thoại / tên đăng nhập hoặc mật khẩu không đúng.';
        }
    }
    $needsSetup = Auth::needsSetup();
    echo view('login', [
        'error' => $error, 'old' => (string) ($_POST['username'] ?? ''),
        'needsSetup' => $needsSetup,
        'noAccount' => !$needsSetup && !Auth::configured() && Users::count() === 0,
        'dbError' => Users::dbConfigured() ? Users::lastError() : null,
        'faces' => $needsSetup ? [] : Passkey::here(), 'auto' => $error === null && !isset($_GET['ra']),
    ]);
    exit;
}

// ---- Vào bằng khuôn mặt / vân tay của điện thoại đã bật trước đó (app/Passkey.php) ----
if ($page === 'khuon-mat-vao') {
    $res = ['error' => 'Trang đã mở quá lâu, tải lại trang rồi quét lại.'];
    if ($method === 'POST' && csrf_valid()) {
        try {
            $next = (string) ($_SESSION['_next'] ?? '');
            if (Auth::byPasskey(Passkey::verify($_POST))) {
                unset($_SESSION['_next']);
                $res = ['ok' => true, 'to' => $next !== '' ? $next : url()];
            } else {
                $res = Auth::$device === 'pending' ? ['ok' => true, 'to' => url('cho-xac-nhan')] : ['error' => 'Máy hoặc tài khoản này đang bị khoá. Liên hệ quản trị.'];
            }
        } catch (Throwable $e) {
            $res = ['error' => $e instanceof PDOException ? 'Máy chủ đang bận, thử lại sau.' : $e->getMessage()];
        }
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---- Hướng dẫn cài CRM lên điện thoại (mở được khi chưa đăng nhập để gửi link cho nhân viên; không có số liệu nào) ----
if ($page === 'cai-app') {
    echo view('install-app', ['in' => Auth::check()]);
    exit;
}

// ---- Trình duyệt tự đổi địa chỉ nhận thông báo khi app đang đóng (sw.js), kể cả đã hết phiên: phải biết địa chỉ cũ ----
if ($page === 'doi-dia-chi-nhan') {
    session_write_close();
    $f = static fn (string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    http_response_code($method === 'POST' && Records::ready() && WebPush::renew($f('cu'), $f('endpoint'), $f('p256dh'), $f('auth')) ? 204 : 404);
    exit;
}

// ---- Tạo tài khoản quản trị lần đầu (chỉ mở khi DB chưa có tài khoản nào) ----
if ($page === 'setup') {
    if (!Auth::needsSetup()) {
        redirect(url('login'));
    }
    $error = null;
    $old = ['name' => (string) ($_POST['name'] ?? 'CEO Hoàng'), 'username' => (string) ($_POST['username'] ?? '')];
    if ($method === 'POST') {
        $key = (string) ($_POST['setup_key'] ?? '');
        if (!csrf_valid()) {
            $error = 'Phiên làm việc đã hết hạn, vui lòng thử lại.';
        } elseif (Auth::lockedFor() > 0) {
            $error = 'Nhập sai quá nhiều lần. Thử lại sau ' . ceil(Auth::lockedFor() / 60) . ' phút.';
        } elseif (!hash_equals((string) env('DB_PASSWORD', ''), $key) || $key === '') {
            Auth::registerFail();
            $error = 'Mã xác nhận không đúng (là giá trị DB_PASSWORD trong file .env).';
        } elseif (trim($old['name']) === '') {
            $error = 'Vui lòng nhập họ tên.';
        } elseif ($msg = Users::validate($old['username'], (string) ($_POST['password'] ?? ''), (string) ($_POST['password_confirm'] ?? ''))) {
            $error = $msg;
        } else {
            Users::create($old['username'], $old['name'], (string) $_POST['password']);
            $row = Users::find($old['username']);
            Security::trustCurrent($row['username'], 'Máy tạo tài khoản quản trị đầu tiên');
            Auth::loginAs($row['username'], $row['name'], $row['role']);
            redirect(url());
        }
    }
    echo view('setup', ['error' => $error, 'old' => $old]);
    exit;
}

// ---- Nhân viên kích hoạt tài khoản qua link mời (tự đặt mật khẩu) ----
if ($page === 'kich-hoat') {
    $token = (string) ($_GET['t'] ?? $_POST['t'] ?? '');
    $invited = Users::byInvite($token);
    $error = null;
    if ($invited && $method === 'POST') {
        if (!csrf_valid()) {
            $error = 'Phiên làm việc đã hết hạn, vui lòng thử lại.';
        } elseif ($msg = Users::validate(null, (string) ($_POST['password'] ?? ''), (string) ($_POST['password_confirm'] ?? ''))) {
            $error = $msg;
        } else {
            Users::acceptInvite((int) $invited['id'], (string) $_POST['password']);
            $_SESSION['_pw_at'] = time();
            Security::trustCurrent($invited['username'], 'Máy kích hoạt tài khoản qua link mời của quản trị');
            Auth::loginAs($invited['username'], $invited['name'], $invited['role']);
            redirect(url());
        }
    }
    echo view('activate', ['invited' => $invited, 'token' => $token, 'error' => $error]);
    exit;
}

// ---- Đúng mật khẩu nhưng máy lạ: chờ quản trị cho phép (Trung tâm bảo mật) ----
if ($page === 'cho-xac-nhan') {
    if (Auth::check()) {
        redirect(url());
    }
    if (isset($_GET['poll'])) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['st' => Security::pollPending()]);
        exit;
    }
    $pend = Security::pending();
    $error = null;
    if ($pend && $method === 'POST' && ($_POST['op'] ?? '') === 'khoa') {
        if (!csrf_valid()) {
            $error = 'Phiên làm việc đã hết hạn, vui lòng thử lại.';
        } elseif (Auth::lockedFor() > 0) {
            $error = 'Nhập sai quá nhiều lần. Thử lại sau ' . ceil(Auth::lockedFor() / 60) . ' phút.';
        } elseif (Security::selfApprove((string) ($_POST['key'] ?? ''))) {
            Security::pollPending();
            redirect(url());
        } else {
            Auth::registerFail();
            $error = 'Khoá dự phòng không đúng, hoặc tài khoản này không phải quản trị.';
        }
    }
    if (!$pend) {
        flash('login', 'Yêu cầu xác nhận thiết bị đã hết hạn hoặc đã bị từ chối. Đăng nhập lại.');
        redirect(url('login'));
    }
    $st = Security::pollPending();
    if ($st === 'ok') {
        redirect(url());
    }
    echo view('device-wait', ['pend' => $pend, 'error' => $error, 'blocked' => $st === 'chan']);
    exit;
}

// ---- Gọi điện / họp nhóm: đối tác vào bằng link mời nên nạp trước bước bắt buộc đăng nhập ----
require APP_PATH . '/meet-routes.php';

if ($page === 'logout') {
    if ($method === 'POST' && csrf_valid()) {
        Auth::logout();
    }
    redirect(url('login', ['ra' => 1])); // vừa tự đăng xuất: không tự bật quét khuôn mặt
}

if (!Auth::check()) {
    if ($method === 'GET' && in_array($page, ['thong-bao-mo', 'ql', 'du-an', 'giao-viec', 'thong-bao'], true) && preg_match('#^/\?[^\s]*$#', (string) ($_SERVER['REQUEST_URI'] ?? ''))) {
        $_SESSION['_next'] = (string) $_SERVER['REQUEST_URI'];
    }
    redirect(url('login'));
}

// ---- Trang trong hệ thống ----
$user = Auth::user();
if (!Security::enforce($user)) { // thiết bị đã bị quản trị chặn / xoá => đăng xuất ngay
    Auth::logout();
    session_start();
    session_regenerate_id(true);
    flash('login', 'Thiết bị này đã bị quản trị chặn hoặc đã được đăng xuất từ xa. Hãy đăng nhập lại.');
    redirect(url('login'));
}
if (Users::pdo() && Perm::me()['active'] === 0) { // tài khoản bị khoá giữa phiên => đăng xuất trước mọi trang (kể cả API nhỏ)
    Auth::logout();
    redirect(url('login'));
}
// Đang dùng mật khẩu ban đầu do quản trị cấp => phải tự đặt mật khẩu mới rồi mới vào được trang khác
if (($first = Users::pdo() ? Users::find((string) $user['username']) : null) && (int) $first['must_change'] === 1) {
    if ($page !== 'doi-mat-khau') {
        redirect(url('doi-mat-khau'));
    }
    $error = null;
    if ($method === 'POST') {
        $error = !csrf_valid() ? 'Phiên làm việc đã hết hạn, vui lòng thử lại.'
            : Users::validate(null, (string) ($_POST['password'] ?? ''), (string) ($_POST['password_confirm'] ?? ''));
        if ($error === null && password_verify((string) $_POST['password'], $first['password_hash'])) {
            $error = 'Mật khẩu mới phải khác mật khẩu ban đầu.';
        }
        if ($error === null) {
            Users::setPassword($first['username'], (string) $_POST['password']);
            $_SESSION['_pw_at'] = time();
            redirect(url());
        }
    }
    echo view('first-password', ['user' => $user, 'error' => $error]);
    exit;
}
require APP_PATH . '/passkey-routes.php';
RevLock::guard($page); // che doanh thu với người chưa nhập mã PIN
$shared = ['nav' => $nav, 'user' => $user, 'pages' => $pages];

// ---- Hỏi thông báo mới (trang đang mở hỏi 20 giây / lần): trả nhanh, không giữ khoá phiên ----
if ($page === 'thong-bao-moi') {
    if (Users::pdo()) {
        Users::touch(Auth::user()['username'] ?? ''); // trang đang mở tự hỏi định kỳ = đang online
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $dev = Security::deviceHash();
    session_write_close();
    $ready = Records::ready();
    echo json_encode($ready ? [
        'unread' => Notify::unread(),
        'last' => (int) Records::scalar('SELECT COALESCE(MAX(id), 0) FROM ka_notifications WHERE username = ?', [$user['username']]),
        'items' => Notify::fresh((int) ($_GET['sau'] ?? -1)),
        'chat' => Notify::chats(),
        'push' => WebPush::has((string) $user['username'], $dev),
    ] : ['unread' => 0, 'last' => 0, 'items' => [], 'chat' => [], 'push' => false], JSON_UNESCAPED_UNICODE);
    exit;
}

// ---- Trình duyệt báo lỗi trang / trang tải lâu ----
if ($page === 'loi-trinh-duyet') {
    if ($method === 'POST' && csrf_valid()) {
        ErrorLog::fromBrowser($_POST);
    }
    http_response_code(204);
    exit;
}

AutoSync::afterResponse(); // TikTok Shop + QC tự cập nhật nền mỗi 10 phút khi có người dùng CRM

// ---- Lưu trạng thái mở/đóng nhóm menu trái theo tài khoản ----
if ($page === 'pref-nav') {
    header('Content-Type: application/json; charset=utf-8');
    if ($method !== 'POST' || !csrf_valid()) {
        http_response_code(400);
        echo json_encode(['ok' => false]);
        exit;
    }
    $open = array_values(array_filter((array) ($_POST['open'] ?? []), static fn ($v) => is_string($v) && preg_match('/^[a-z0-9-]{1,40}$/', $v)));
    echo json_encode(['ok' => Prefs::set($user['username'], 'nav_open', array_slice($open, 0, 30))]);
    exit;
}

// KA Game Center: nhận KA COIN hằng ngày, lưu kết quả ván chơi (POST + CSRF, theo tài khoản đang đăng nhập).
if ($page === 'game-api') {
    header('Content-Type: application/json; charset=utf-8');
    if ($method !== 'POST' || !csrf_valid()) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'msg' => 'Phiên làm việc đã hết hạn, tải lại trang.']);
        exit;
    }
    $act = (string) ($_POST['action'] ?? '');
    $res = match ($act) {
        'daily' => Game::claimDaily($user['username']),
        'result' => Game::saveResult($user['username'], (string) ($_POST['game'] ?? ''), (string) ($_POST['result'] ?? ''),
            isset($_POST['moves']) ? max(0, min(10000, (int) $_POST['moves'])) : null, isset($_POST['seconds']) ? max(0, min(86400, (int) $_POST['seconds'])) : null),
        'redeem' => Game::redeem($user['username'], (int) ($_POST['id'] ?? 0)),
        'join' => Game::join($user['username'], (int) ($_POST['id'] ?? 0)),
        'award' => Game::award((int) ($_POST['id'] ?? 0)),
        default => ['ok' => false, 'msg' => 'Thao tác không hợp lệ.'],
    };
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// Khu thư giãn chibi: đi giữa các khu, cử chỉ, ăn vặt, cà phê, trà đạo, trồng cây, nuôi cá, giá sách (POST + CSRF, theo tài khoản đang đăng nhập).
if ($page === 'lounge-api') {
    header('Content-Type: application/json; charset=utf-8');
    if ($method !== 'POST' || !csrf_valid()) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'msg' => 'Phiên làm việc đã hết hạn, tải lại trang.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    echo json_encode(Lounge::act($user['username'], (string) ($_POST['action'] ?? ''), $_POST), JSON_UNESCAPED_UNICODE);
    exit;
}

// Trung tâm điều hành: điểm danh chào cờ (POST + CSRF, theo tài khoản đang đăng nhập; mỗi ngày 1 lần) và danh sách đã điểm danh hôm nay.
if ($page === 'chao-co-api') {
    header('Content-Type: application/json; charset=utf-8');
    if ($method !== 'POST' || !csrf_valid()) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'msg' => 'Phiên làm việc đã hết hạn, tải lại trang.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $res = ($_POST['action'] ?? '') === 'checkin' ? Office::checkin($user) : ['ok' => true, 'checkins' => Office::checkins()];
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// Ảnh đại diện: xem (người đã đăng nhập) và tự đổi / bỏ ảnh của chính mình (POST + CSRF).
if ($page === 'anh-dai-dien') {
    Avatar::serve((string) ($_GET['u'] ?? ''));
}
if ($page === 'anh-dai-dien-luu') {
    header('Content-Type: application/json; charset=utf-8');
    if ($method !== 'POST' || !csrf_valid()) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'msg' => 'Phiên làm việc đã hết hạn, tải lại trang.'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $res = ($_POST['action'] ?? '') === 'remove' ? Avatar::remove($user['username']) : Avatar::save($user['username'], $_FILES['file'] ?? []);
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// Dữ liệu thật: danh sách / thêm / sửa / xoá, tài khoản, chat, thông báo + kiểm tra quyền.
require APP_PATH . '/routes.php';

if ($page === 'mo-khoa') {
    echo view('layout', $shared + ['title' => 'Mở bằng khuôn mặt', 'active' => 'mo-khoa', 'content' => view('passkey', $shared), 'bodyClass' => 'is-module']);
    exit;
}

if ($page === 'doi-mat-khau') {
    $error = $ok = null;
    $inDb = Users::pdo() !== null && Users::find($user['username']) !== null;
    if ($method === 'POST' && $inDb) {
        $row = Users::find($user['username']);
        if (!csrf_valid()) {
            $error = 'Phiên làm việc đã hết hạn, vui lòng thử lại.';
        } elseif (!password_verify((string) ($_POST['current'] ?? ''), $row['password_hash'])) {
            $error = 'Mật khẩu hiện tại không đúng.';
        } elseif ($msg = Users::validate(null, (string) ($_POST['password'] ?? ''), (string) ($_POST['password_confirm'] ?? ''))) {
            $error = $msg;
        } else {
            Users::setPassword($row['username'], (string) $_POST['password']);
            Records::log('sua', 'users', (int) $row['id'], 'Đổi mật khẩu tài khoản ' . $row['username']);
            $_SESSION['_pw_at'] = time();
            $ok = 'Đã đổi mật khẩu. Máy nào đang mở bằng khuôn mặt thì cần bật lại.';
        }
    }
    $content = view('password', $shared + ['error' => $error, 'ok' => $ok, 'inDb' => $inDb]);
    echo view('layout', $shared + ['title' => 'Đổi mật khẩu', 'active' => '', 'content' => $content, 'bodyClass' => 'is-module']);
    exit;
}

// ---- Kết nối Shopee (giống TikTok Shop) ----
if (in_array($page, ['shopee-connect', 'shopee-sync', 'shopee-disconnect'], true)) {
    if ($method !== 'POST' || !csrf_valid()) {
        flash('shopee', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect(url('shopee'));
    }
    if (!Shopee::configured()) {
        flash('shopee', 'bad|Chưa khai báo SHOPEE_PARTNER_ID / SHOPEE_PARTNER_KEY trong file .env trên server.');
        redirect(url('shopee'));
    }
    if ($page === 'shopee-connect') {
        $_SESSION['shopee_auth_started'] = time();
        redirect(Shopee::authUrl());
    }
    $shopId = (int) ($_POST['shop_id'] ?? 0);
    try {
        if ($page === 'shopee-disconnect') {
            Shopee::disconnect($shopId);
            flash('shopee', 'ok|Đã gỡ kết nối shop trong CRM (dữ liệu đơn cũ vẫn giữ). Muốn huỷ hẳn quyền: Shopee Seller Centre > Cài đặt > Ứng dụng.');
        } else {
            set_time_limit(180);
            session_write_close(); // không khoá các tab khác trong lúc đồng bộ
            // Mỗi lượt tối đa ~40 giây (máy chủ web thường cắt sau 60 giây); chưa xong thì trang tự chạy lượt tiếp.
            $r = Shopee::sync($shopId, 40);
            session_start();
            $_SESSION['shopee_total'] = ($_POST['continue'] ?? '') === '1'
                ? (int) ($_SESSION['shopee_total'] ?? 0) + $r['orders'] : $r['orders'];
            if (!$r['done']) {
                flash('shopee', 'ok|Đang đồng bộ: đã lấy ' . $_SESSION['shopee_total'] . ' đơn, đang chạy tiếp, anh để nguyên trang này…');
                redirect(url('shopee', ['tiep' => $shopId]));
            }
            $finErr = Shopee::finance($shopId)['last_error'];
            flash('shopee', 'ok|Đồng bộ xong: ' . $_SESSION['shopee_total'] . ' đơn hàng, ' . $r['products'] . ' SKU sản phẩm'
                . ($finErr ? '. Chưa lấy được tiền về ví: ' . $finErr : ', tiền về ví ' . $r['finance'] . ' đơn.'));
        }
    } catch (Throwable $e) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        flash('shopee', 'bad|' . ($e instanceof ShopeeError ? $e->getMessage() : 'Lỗi: ' . $e->getMessage()));
    }
    redirect(url('shopee'));
}

if ($page === 'shopee') {
    $data = ['configured' => Shopee::configured(), 'flash' => flash('shopee'), 'dbError' => null,
        'continue' => preg_replace('/\D/', '', (string) ($_GET['tiep'] ?? '')),
        'shops' => [], 'stats' => null, 'orders' => [], 'lowStock' => []];
    try {
        $data['shops'] = Shopee::shops();
        if ($data['shops']) {
            $data['stats'] = Shopee::stats();
            $data['orders'] = Shopee::recentOrders(30);
            $data['lowStock'] = Shopee::lowStock(12);
        }
    } catch (Throwable $e) {
        $data['dbError'] = $e->getMessage();
    }
    $content = view('shopee', $shared + $data);
    echo view('layout', $shared + ['title' => 'Kết nối Shopee', 'active' => 'tmdt', 'content' => $content, 'bodyClass' => 'is-module']);
    exit;
}

// ---- Kết nối TikTok Shop ----
if (in_array($page, ['tiktok-connect', 'tiktok-sync', 'tiktok-disconnect', 'tiktok-app-cu'], true)) {
    if ($method !== 'POST' || !csrf_valid()) {
        flash('tiktok', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect(url('tiktok'));
    }
    if (!TikTokShop::configured()) {
        flash('tiktok', 'bad|Chưa khai báo TIKTOK_APP_KEY / TIKTOK_APP_SECRET trong file .env trên server.');
        redirect(url('tiktok'));
    }
    if ($page === 'tiktok-connect') {
        $_SESSION['tiktok_state'] = bin2hex(random_bytes(16));
        $_SESSION['tiktok_auth_started'] = time();
        $mode = in_array($_POST['app'] ?? '', ['moi', 'moi-ep'], true) ? (string) $_POST['app'] : (TikTokShop::onNewApp() ? 'moi' : '');
        $_SESSION['tiktok_app_mode'] = $mode;
        if ($mode !== '' && (!Perm::isManager() || TikTokShop::newAppKey() === '')) {
            flash('tiktok', Perm::isManager() ? 'bad|Chưa khai báo TIKTOK_NEW_APP_KEY / TIKTOK_NEW_APP_SECRET trong file .env trên server.' : 'bad|Chỉ quản lý / quản trị mới được đổi app TikTok.');
            redirect(url('tiktok'));
        }
        redirect(TikTokShop::authUrl($_SESSION['tiktok_state'], $mode !== ''));
    }
    $shopId = preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($_POST['shop_id'] ?? ''));
    try {
        if ($page === 'tiktok-app-cu') {
            if (!Perm::isManager()) {
                throw new TikTokShopError('Chỉ quản lý / quản trị mới được đổi app TikTok.');
            }
            TikTokShop::revertApp($shopId);
            Records::log('Quay lại app TikTok cũ', 'tiktok_shops', 0, 'Shop ' . $shopId);
            flash('tiktok', 'ok|Shop đã chạy lại bằng app TikTok cũ.');
        } elseif ($page === 'tiktok-disconnect') {
            TikTokShop::disconnect($shopId);
            flash('tiktok', 'ok|Đã gỡ kết nối shop trong CRM (dữ liệu đơn cũ vẫn giữ). Muốn huỷ hẳn quyền: TikTok Shop Seller Center > App & Service > Quản lý ứng dụng.');
        } else {
            set_time_limit(180);
            session_write_close(); // không khoá các tab khác trong lúc đồng bộ
            // Mỗi lượt tối đa ~40 giây (máy chủ web thường cắt sau 60 giây); chưa xong thì trang tự chạy lượt tiếp.
            $r = TikTokShop::sync($shopId, 40);
            session_start();
            $_SESSION['tiktok_total'] = ($_POST['continue'] ?? '') === '1'
                ? (int) ($_SESSION['tiktok_total'] ?? 0) + $r['orders'] : $r['orders'];
            if (!$r['done']) {
                flash('tiktok', 'ok|Đang đồng bộ: đã lấy ' . $_SESSION['tiktok_total'] . ' đơn, đang chạy tiếp, anh để nguyên trang này…');
                redirect(url('tiktok', ['tiep' => $shopId]));
            }
            $finErr = TikTokShop::finance($shopId)['last_error'];
            flash('tiktok', 'ok|Đồng bộ xong: ' . $_SESSION['tiktok_total'] . ' đơn hàng, ' . $r['products'] . ' SKU sản phẩm'
                . ($finErr ? '. Chưa lấy được tiền về ví: ' . $finErr : ', tiền về ví ' . $r['finance'] . ' đơn.'));
        }
    } catch (Throwable $e) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        flash('tiktok', 'bad|' . ($e instanceof TikTokShopError ? $e->getMessage() : 'Lỗi: ' . $e->getMessage()));
    }
    redirect(url('tiktok'));
}

if ($page === 'tiktok') {
    $data = ['configured' => TikTokShop::configured(), 'flash' => flash('tiktok'), 'dbError' => null,
        'continue' => preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($_GET['tiep'] ?? '')),
        'shops' => [], 'stats' => null, 'orders' => [], 'lowStock' => []];
    try {
        $data['shops'] = TikTokShop::shops();
        if ($data['shops']) {
            $data['stats'] = TikTokShop::stats();
            $data['orders'] = TikTokShop::recentOrders(30);
            $data['lowStock'] = TikTokShop::lowStock(12);
        }
    } catch (Throwable $e) {
        $data['dbError'] = $e->getMessage();
    }
    $content = view('tiktok', $shared + $data);
    echo view('layout', $shared + ['title' => 'Kết nối TikTok Shop', 'active' => 'tmdt', 'content' => $content, 'bodyClass' => 'is-module']);
    exit;
}

// ---- Quảng cáo TikTok Shop (GMV Max) ----
if ($page === 'tiktok-ads-goi-y') { // ROI + ngân sách TikTok gợi ý khi tạo chiến dịch (JSON)
    header('Content-Type: application/json; charset=utf-8');
    if (!Perm::canPage('tiktok-ads') || !Perm::isManager()) {
        echo json_encode(['error' => 'Không có quyền.']);
        exit;
    }
    session_write_close();
    try {
        $spus = array_map(static fn ($x) => preg_replace('/\D/', '', (string) $x), (array) ($_GET['spu'] ?? []));
        echo json_encode(TikTokAds::bidRecommend(preg_replace('/\D/', '', (string) ($_GET['adv'] ?? '')), (string) ($_GET['type'] ?? 'PRODUCT'),
            array_values(array_filter($spus)), preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($_GET['identity'] ?? ''))));
    } catch (Throwable $e) {
        echo json_encode(['error' => $e instanceof TikTokAdsError ? $e->getMessage() : 'Lỗi: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (str_starts_with($page, 'tiktok-ads-') && $page !== 'tiktok-ads-check') {
    $back = static function (): string {
        $q = [];
        foreach (['from', 'to'] as $k) {
            $v = (string) ($_POST[$k] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                $q[$k] = $v;
            }
        }
        $c = preg_replace('/\D/', '', (string) ($_POST['c'] ?? ''));
        if ($c !== '') {
            $q['c'] = $c; // đang ở trang chi tiết chiến dịch: quay lại đúng trang đó
        }
        return url('tiktok-ads', $q);
    };
    if ($method !== 'POST' || !csrf_valid()) {
        flash('tiktok-ads', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect(url('tiktok-ads'));
    }
    if (!Perm::canPage('tiktok-ads')) {
        flash('tiktok-ads', 'bad|Tài khoản chưa được cấp quyền phân hệ Thương mại điện tử.');
        redirect(url());
    }
    // Đổi cấu hình / sửa chiến dịch: chỉ quản lý trở lên.
    if (in_array($page, ['tiktok-ads-connect', 'tiktok-ads-disconnect', 'tiktok-ads-edit', 'tiktok-ads-settings', 'tiktok-ads-group-add', 'tiktok-ads-video', 'tiktok-ads-create', 'tiktok-ads-products'], true) && !Perm::isManager()) {
        flash('tiktok-ads', 'bad|Chỉ quản lý / quản trị mới được sửa quảng cáo và cài đặt.');
        redirect($back());
    }
    try {
        switch ($page) {
            case 'tiktok-ads-connect':
                if (!TikTokAds::configured()) {
                    throw new TikTokAdsError('Chưa khai báo TIKTOK_ADS_APP_ID / TIKTOK_ADS_SECRET trong file .env trên server.');
                }
                $_SESSION['tiktok_ads_state'] = bin2hex(random_bytes(16));
                $_SESSION['tiktok_ads_started'] = time();
                redirect(TikTokAds::authUrl($_SESSION['tiktok_ads_state']));
            case 'tiktok-ads-disconnect':
                $id = preg_replace('/\D/', '', (string) ($_POST['advertiser_id'] ?? ''));
                TikTokAds::disconnect($id);
                Records::log('Gỡ kết nối QC TikTok', 'tiktok_ads', 0, 'Tài khoản QC ' . $id);
                flash('tiktok-ads', 'ok|Đã gỡ tài khoản quảng cáo khỏi CRM (số liệu cũ vẫn giữ).');
                break;
            case 'tiktok-ads-sync':
                set_time_limit(300);
                session_write_close();
                $msgs = [];
                $bad = [];
                foreach (TikTokAds::accounts() as $a) {
                    try {
                        $r = TikTokAds::sync((string) $a['advertiser_id'], max(1, min(31, (int) ($_POST['days'] ?? 3))));
                        $msgs[] = $a['advertiser_name'] . ': ' . $r['campaigns'] . ' chiến dịch, ' . $r['hours'] . ' dòng theo giờ' . ($r['warn'] ? ' (' . $r['warn'] . ')' : '');
                    } catch (TikTokAdsError $e) {
                        $bad[] = $a['advertiser_name'] . ': ' . $e->getMessage(); // tài khoản không chạy GMV Max: bỏ qua, chạy tiếp tài khoản khác
                    }
                }
                session_start();
                flash('tiktok-ads', ($msgs ? 'ok|Đồng bộ xong. ' . implode(' · ', $msgs) : 'bad|Chưa đồng bộ được tài khoản nào.') . ($bad ? ' · Bỏ qua: ' . implode(' · ', $bad) : ''));
                break;
            case 'tiktok-ads-edit':
                $cid = preg_replace('/\D/', '', (string) ($_POST['campaign_id'] ?? ''));
                $field = (string) ($_POST['field'] ?? '');
                $value = (string) ($_POST['value'] ?? '');
                if ($field === 'budget') {
                    $value = preg_replace('/\D/', '', $value);
                }
                flash('tiktok-ads', 'ok|' . TikTokAds::update($cid, $field, $value));
                break;
            case 'tiktok-ads-create':
                $newId = TikTokAds::createCampaign(['adv' => (string) ($_POST['adv'] ?? ''), 'type' => (string) ($_POST['type'] ?? 'PRODUCT'),
                    'name' => (string) ($_POST['name'] ?? ''), 'budget' => (float) preg_replace('/\D/', '', (string) ($_POST['budget'] ?? '')),
                    'roi' => (float) str_replace(',', '.', (string) ($_POST['roi'] ?? '')), 'spus' => (array) ($_POST['spu'] ?? []),
                    'identities' => (array) ($_POST['identity'] ?? []), 'affiliate' => !empty($_POST['affiliate']), 'fast' => !empty($_POST['fast'])]);
                flash('tiktok-ads', 'ok|Đã tạo chiến dịch mới trên TikTok (#' . $newId . '). Số liệu hiện sau khi chiến dịch bắt đầu chi tiền (TikTok chậm 1–3 giờ).');
                redirect(url('tiktok-ads', ['c' => $newId]));
            case 'tiktok-ads-products':
                $cid = preg_replace('/\D/', '', (string) ($_POST['campaign_id'] ?? ''));
                flash('tiktok-ads', 'ok|' . TikTokAds::updateProducts($cid, (array) ($_POST['spu'] ?? [])));
                redirect(url('tiktok-ads', ['c' => $cid]));
            case 'tiktok-ads-video':
                set_time_limit(300); // chọn nhiều video: gửi TikTok từng đợt 400
                $cid = preg_replace('/\D/', '', (string) ($_POST['campaign_id'] ?? ''));
                $items = [];
                foreach ((array) ($_POST['item'] ?? []) as $it) {
                    [$id, $spu] = explode('|', (string) $it, 2) + [1 => ''];
                    $id = preg_replace('/\D/', '', $id);
                    if ($id !== '') {
                        $items[$id] = array_values(array_filter(array_map(static fn ($x) => preg_replace('/[^0-9A-Za-z_-]/', '', $x), explode(',', $spu))));
                    }
                }
                flash('tiktok-ads', 'ok|' . TikTokAds::updateVideos($cid, (string) ($_POST['action'] ?? ''), array_slice($items, 0, 2000, true)));
                break;
            case 'tiktok-ads-refresh':
                $cid = preg_replace('/\D/', '', (string) ($_POST['c'] ?? ''));
                $f = (string) ($_POST['from'] ?? date('Y-m-d'));
                $t = (string) ($_POST['to'] ?? date('Y-m-d'));
                if (function_exists('fastcgi_finish_request')) {
                    TikTokAds::expire($cid, $f, $t); // trang mở lại ngay, số mới lấy nền rồi tự hiện
                    flash('tiktok-ads', 'ok|Đang lấy số mới nhất từ TikTok, trang tự cập nhật sau vài giây.');
                } else {
                    set_time_limit(90);
                    $dd = TikTokAds::campaignDetail($cid, $f, $t, true);
                    $e2 = $dd['videosError'] ?? $dd['productsError'];
                    flash('tiktok-ads', $e2 ? 'bad|' . $e2 : 'ok|Đã lấy số mới nhất từ TikTok.');
                }
                break;
            case 'tiktok-ads-group':
                if (!Perm::isManager() && !Perm::can('tiktok-ads')) {
                    throw new TikTokAdsError('Không có quyền.');
                }
                TikTokAds::setGroup(preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($_POST['product_id'] ?? '')), (int) ($_POST['group_id'] ?? 0));
                flash('tiktok-ads', 'ok|Đã ghép nhóm sản phẩm.');
                break;
            case 'tiktok-ads-group-add':
                TikTokAds::addGroup((string) ($_POST['name'] ?? ''));
                flash('tiktok-ads', 'ok|Đã thêm nhóm sản phẩm.');
                break;
            case 'tiktok-ads-settings':
                $numIn = static fn (string $k): string => (string) max(0, (float) str_replace(',', '.', str_replace('.', '', (string) ($_POST[$k] ?? '0'))));
                $pct = static fn (string $k): string => (string) max(0, min(100, (float) str_replace(',', '.', (string) ($_POST[$k] ?? '0'))));
                Settings::set('tiktok_usd_rate', $numIn('usd_rate'));
                Settings::set('tiktok_vat_pct', $pct('vat_pct'));
                Records::log('Cài đặt QC TikTok', 'tiktok_ads', 0, 'Tỉ giá ' . $numIn('usd_rate') . ', VAT ' . $pct('vat_pct') . '%');
                flash('tiktok-ads', 'ok|Đã lưu cài đặt.');
                break;
            default:
                throw new TikTokAdsError('Thao tác không hợp lệ.');
        }
    } catch (Throwable $e) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        flash('tiktok-ads', 'bad|' . ($e instanceof TikTokAdsError ? $e->getMessage() : 'Lỗi: ' . $e->getMessage()));
        if ($page === 'tiktok-ads-create') {
            redirect(url('tiktok-ads', ['tao' => 1, 'adv' => preg_replace('/\D/', '', (string) ($_POST['adv'] ?? ''))]));
        }
        if ($page === 'tiktok-ads-products') {
            redirect(url('tiktok-ads', ['tao' => 1, 'sua' => preg_replace('/\D/', '', (string) ($_POST['campaign_id'] ?? ''))]));
        }
    }
    redirect($back());
}

if ($page === 'tiktok-check') {
    if (!Perm::isAdmin()) {
        deny($shared);
    }
    header('Content-Type: text/plain; charset=utf-8');
    try {
        foreach (TikTokShop::shops() as $sh) {
            echo '=== ' . $sh['shop_name'] . ' (' . $sh['shop_id'] . ")\n";
            echo json_encode(TikTokShop::diagnose((string) $sh['shop_id']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
        }
    } catch (Throwable $e) {
        echo 'Lỗi: ' . $e->getMessage();
    }
    exit;
}

if ($page === 'tiktok-doi-chieu') {
    if (!Perm::isAdmin()) {
        deny($shared);
    }
    header('Content-Type: text/plain; charset=utf-8');
    try {
        foreach (TikTokShop::shops() as $sh) {
            echo '=== ' . $sh['shop_name'] . "\n" . json_encode(TikTokShop::reconcile((string) $sh['shop_id']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
        }
    } catch (Throwable $e) {
        echo 'Lỗi: ' . $e->getMessage();
    }
    exit;
}

if ($page === 'tiktok-ads-check') {
    if (!Perm::isAdmin()) {
        deny($shared);
    }
    header('Content-Type: text/plain; charset=utf-8');
    try {
        foreach (TikTokAds::accounts() as $a) {
            echo '=== ' . $a['advertiser_name'] . ' (' . $a['advertiser_id'] . ")\n";
            echo json_encode(TikTokAds::diagnose((string) $a['advertiser_id']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n";
        }
    } catch (Throwable $e) {
        echo 'Lỗi: ' . $e->getMessage();
    }
    exit;
}

if ($page === 'tiktok-ads') {
    $valid = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
    $to = (string) ($_GET['to'] ?? '');
    $from = (string) ($_GET['from'] ?? '');
    $to = $valid($to) ? $to : date('Y-m-d');
    $from = $valid($from) && $from <= $to ? $from : $to;
    if (strtotime($to) - strtotime($from) > 92 * 86400) {
        $from = date('Y-m-d', strtotime($to . ' -92 day'));
    }
    $data = ['configured' => TikTokAds::configured(), 'flash' => flash('tiktok-ads'), 'error' => null, 'accounts' => [], 'shops' => [],
        'from' => $from, 'to' => $to, 'd' => null, 'canEdit' => Perm::isManager()];
    try {
        $data['accounts'] = TikTokAds::accounts();
        $data['shops'] = TikTokShop::shops();
        if (!empty($_GET['tao']) && Perm::isManager()) {
            // Tạo chiến dịch / sửa sản phẩm: đọc thẳng TikTok (shop, sản phẩm, tài khoản TikTok)
            session_write_close();
            @set_time_limit(90);
            $nw = ['adv' => '', 'accounts' => TikTokAds::gmvAccounts(), 'store' => null, 'products' => [], 'identities' => [], 'edit' => null, 'error' => null];
            try {
                $sua = preg_replace('/\D/', '', (string) ($_GET['sua'] ?? ''));
                if ($sua !== '') {
                    $ec = TikTokAds::campaign($sua) ?? throw new TikTokAdsError('Không tìm thấy chiến dịch.');
                    $nw['edit'] = ['id' => $sua, 'name' => (string) $ec['campaign_name'], 'spus' => json_decode((string) ($ec['item_group_ids'] ?? '[]'), true) ?: []];
                    $nw['adv'] = (string) $ec['advertiser_id'];
                } else {
                    $want = preg_replace('/\D/', '', (string) ($_GET['adv'] ?? ''));
                    $advs = array_map('strval', array_column($nw['accounts'], 'advertiser_id'));
                    $nw['adv'] = in_array($want, $advs, true) ? $want : ($advs[0] ?? '');
                }
                if ($nw['adv'] === '') {
                    throw new TikTokAdsError('Chưa có tài khoản quảng cáo nào gắn shop chạy GMV Max.');
                }
                $nw['store'] = TikTokAds::storeInfo($nw['adv']);
                $nw['products'] = TikTokAds::storeProducts($nw['adv'], $nw['store'], $nw['edit']['spus'] ?? []);
                $nw['hidden'] = TikTokAds::$hiddenProducts;
                if (!$nw['edit']) {
                    $nw['identities'] = TikTokAds::identities($nw['adv'], $nw['store']);
                }
            } catch (TikTokAdsError $e) {
                $nw['error'] = $e->getMessage();
            }
            $content = view('tiktok-ads-new', $shared + $data + ['nw' => $nw]);
            echo view('layout', $shared + ['title' => ($nw['edit'] ? 'Sửa sản phẩm' : 'Tạo chiến dịch') . ' · Quảng cáo TikTok', 'active' => 'tiktok-ads', 'content' => $content, 'bodyClass' => 'is-module is-dash']);
            exit;
        }
        AutoSync::ensureAds($from); // ngày chưa có số liệu => tải từ TikTok, lưu DB
        $cid = preg_replace('/\D/', '', (string) ($_GET['c'] ?? ''));
        if ($cid !== '') {
            // Trang chi tiết 1 chiến dịch (giống TikTok Ads Manager): biểu đồ, sản phẩm, video, sửa quảng cáo
            // Đọc TikTok có thể mất vài giây: nhả khoá phiên để các trang CRM khác của người dùng không bị treo theo,
            // và mỗi lần gọi TikTok tối đa 15 giây.
            session_write_close();
            // Trang chỉ đọc số đã lưu trong DB (rất nhanh); thiếu / cũ thì lấy TikTok chạy nền sau khi trả trang.
            TikTokAds::$background = function_exists('fastcgi_finish_request');
            TikTokAds::$timeout = 15;
            @set_time_limit(90);
            try {
                $data['cd'] = TikTokAds::campaignDetail($cid, $from, $to);
            } catch (Throwable $e) {
                $data['error'] = $e->getMessage();
                $data['cd'] = null;
            }
            if (($_GET['frag'] ?? '') === 'vid' && $data['cd']) { // lọc / tìm / sắp xếp / sang trang video: chỉ trả bảng
                echo view('_tta-videos', $shared + $data);
            } else {
                $content = view('tiktok-ads-camp', $shared + $data);
                echo view('layout', $shared + ['title' => ($data['cd']['c']['name'] ?? 'Chiến dịch') . ' · Quảng cáo TikTok', 'active' => 'tiktok-ads', 'content' => $content, 'bodyClass' => 'is-module is-dash']);
            }
            TikTokAds::$background = false;
            if (TikTokAds::queued()) {
                @fastcgi_finish_request();
                ignore_user_abort(true);
                @set_time_limit(200);
                TikTokAds::$timeout = 40;
                TikTokAds::runQueue(150);
            }
            exit;
        }
        $data['d'] = TikTokAds::dashboard($from, $to);
    } catch (Throwable $e) {
        $data['error'] = $e->getMessage();
    }
    $content = view('tiktok-ads', $shared + $data);
    echo view('layout', $shared + ['title' => 'Quảng cáo TikTok Shop (GMV Max)', 'active' => 'tiktok-ads', 'content' => $content, 'bodyClass' => 'is-module is-dash']);
    exit;
}

// ---- Quảng cáo Shopee (giống Quảng cáo TikTok) ----
require APP_PATH . '/shopee-ads-routes.php';

// ---- Flash sale của shop + chương trình của sàn ----
require APP_PATH . '/flash-routes.php';

// ---- Quản lý sản phẩm trên sàn (tồn, giá, hiệu suất) ----
require APP_PATH . '/market-products-routes.php';

// ---- Phân tích từng sàn (số như Seller Center + số thực CRM) ----
require APP_PATH . '/market-analytics-routes.php';
require APP_PATH . '/profit-routes.php';
require APP_PATH . '/gmv-plan-routes.php';

// ---- Phân tích video TikTok (GMV, ROAS, hoàn huỷ, đề xuất hành động) ----
require APP_PATH . '/video-report-routes.php';

// ---- In đơn sàn (nhãn vận chuyển theo kho, theo nhóm sản phẩm giống nhau) ----
require APP_PATH . '/ship-print-routes.php';
// ---- Tình trạng tài khoản các shop Shopee ----
require APP_PATH . '/shop-health-routes.php';

// ---- Tiền trên các sàn: ví, sẽ quyết toán, đã quyết toán (khung trên trang Tài chính) ----
require APP_PATH . '/market-wallet-routes.php';

// ---- KOL/KOC: ảnh creator, tin nhắn, mẫu thử (TikTok Shop Affiliate) ----
require APP_PATH . '/kol-routes.php';

// ---- Kênh aff của công ty: số liệu, video, người quản lý ----
require APP_PATH . '/aff-channels-routes.php';

// ---- Phòng Live: bắt đầu / kết thúc phiên, lịch, báo cáo, vi phạm ----
require APP_PATH . '/live-routes.php';

// ---- Văn hóa công ty: sinh nhật, lời chúc, ghi nhận, hồ sơ nhân viên ----
require APP_PATH . '/culture-routes.php';

// Trung tâm bảo mật: thiết bị đăng nhập, kho tài khoản sàn (mã hoá), cảnh báo
require APP_PATH . '/security-routes.php';

// Mã PIN xem doanh thu
require APP_PATH . '/revlock-routes.php';

// ---- Tin nhắn khách hàng (TikTok Shop, Shopee, Facebook) ----
require APP_PATH . '/cs-routes.php';

// ---- Bộ não nội dung: lệnh AI, lịch đăng Fanpage, bình luận, hội nhóm ----
require APP_PATH . '/content-routes.php';

// ---- KA Video Editor: lưu dự án + tệp video lên máy chủ ----
require APP_PATH . '/video-routes.php';

if ($page === 'office' && PhoneHome::show()) { // nhân viên mở bằng điện thoại: 5 ô gọn thay cho văn phòng 3D
    echo view('layout', $shared + ['title' => 'Trang chủ', 'active' => 'trang-chu', 'content' => view('phone-home', $shared), 'bodyClass' => 'is-module']);
    exit;
}

if ($page === 'office') {
    $content = view('office', $shared);
    echo view('layout', $shared + ['title' => 'Văn phòng ảo 3D', 'active' => 'office', 'content' => $content, 'bodyClass' => 'is-office']);
    exit;
}

if (isset($pages[$page])) {
    $info = Live::apply($page, $pages[$page]);
    // Trang có giao diện riêng (app/views/pages/{slug}.php) thì dùng bản đó, còn lại dùng khung module chung.
    $custom = is_file(APP_PATH . '/views/pages/' . $page . '.php');
    $content = view($custom ? 'pages/' . $page : 'module', $shared + ['slug' => $page, 'info' => $info]);
    if ($page === 'chat' && isset($_GET['khung'])) { // cửa sổ chat nhỏ ở góc màn hình: chỉ khung chat, không menu
        echo view('chat-frame', $shared + ['content' => $content]);
        exit;
    }
    echo view('layout', $shared + ['title' => $info['title'], 'active' => $page, 'content' => $content, 'bodyClass' => 'is-module is-dash']);
    exit;
}

http_response_code(404);
$content = view('notfound', $shared);
echo view('layout', $shared + ['title' => 'Không tìm thấy trang', 'active' => '', 'content' => $content, 'bodyClass' => 'is-module']);

<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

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
    $error = null;
    if ($method === 'POST') {
        if (!csrf_valid()) {
            $error = 'Phiên đăng nhập đã hết hạn, vui lòng thử lại.';
        } elseif (Auth::lockedFor() > 0) {
            $error = 'Bạn nhập sai quá nhiều lần. Thử lại sau ' . ceil(Auth::lockedFor() / 60) . ' phút.';
        } elseif (Auth::attempt((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''))) {
            redirect(url());
        } else {
            $error = Auth::lockedFor() > 0
                ? 'Bạn nhập sai quá nhiều lần. Thử lại sau 5 phút.'
                : 'Tên đăng nhập hoặc mật khẩu không đúng.';
        }
    }
    $needsSetup = Auth::needsSetup();
    echo view('login', [
        'error' => $error, 'old' => (string) ($_POST['username'] ?? ''),
        'needsSetup' => $needsSetup,
        'noAccount' => !$needsSetup && !Auth::configured() && Users::count() === 0,
        'dbError' => Users::dbConfigured() ? Users::lastError() : null,
    ]);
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
            Auth::loginAs($invited['username'], $invited['name'], $invited['role']);
            redirect(url());
        }
    }
    echo view('activate', ['invited' => $invited, 'token' => $token, 'error' => $error]);
    exit;
}

if ($page === 'logout') {
    if ($method === 'POST' && csrf_valid()) {
        Auth::logout();
    }
    redirect(url('login'));
}

if (!Auth::check()) {
    redirect(url('login'));
}

// ---- Trang trong hệ thống ----
$user = Auth::user();
$shared = ['nav' => $nav, 'user' => $user, 'pages' => $pages];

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
        default => ['ok' => false, 'msg' => 'Thao tác không hợp lệ.'],
    };
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
    exit;
}

// Dữ liệu thật: danh sách / thêm / sửa / xoá, tài khoản, chat, thông báo + kiểm tra quyền.
require APP_PATH . '/routes.php';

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
            $ok = 'Đã đổi mật khẩu.';
        }
    }
    $content = view('password', $shared + ['error' => $error, 'ok' => $ok, 'inDb' => $inDb]);
    echo view('layout', $shared + ['title' => 'Đổi mật khẩu', 'active' => '', 'content' => $content, 'bodyClass' => 'is-module']);
    exit;
}

// ---- Kết nối Shopee ----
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
            $r = Shopee::sync($shopId, 100);
            session_start();
            flash('shopee', 'ok|Đồng bộ xong: ' . $r['orders'] . ' đơn hàng, ' . $r['products'] . ' sản phẩm.'
                . ($r['done'] ? '' : ' Còn dữ liệu cũ chưa lấy hết, bấm "Đồng bộ ngay" thêm lần nữa.'));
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
if (in_array($page, ['tiktok-connect', 'tiktok-sync', 'tiktok-disconnect'], true)) {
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
        redirect(TikTokShop::authUrl($_SESSION['tiktok_state']));
    }
    $shopId = preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($_POST['shop_id'] ?? ''));
    try {
        if ($page === 'tiktok-disconnect') {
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
            flash('tiktok', 'ok|Đồng bộ xong: ' . $_SESSION['tiktok_total'] . ' đơn hàng, ' . $r['products'] . ' SKU sản phẩm.');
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
    echo view('layout', $shared + ['title' => $info['title'], 'active' => $page, 'content' => $content, 'bodyClass' => 'is-module is-dash']);
    exit;
}

http_response_code(404);
$content = view('notfound', $shared);
echo view('layout', $shared + ['title' => 'Không tìm thấy trang', 'active' => '', 'content' => $content, 'bodyClass' => 'is-module']);

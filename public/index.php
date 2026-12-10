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
    echo view('login', ['error' => $error, 'configured' => Auth::configured(), 'old' => (string) ($_POST['username'] ?? '')]);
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

if ($page === 'office') {
    $content = view('office', $shared);
    echo view('layout', $shared + ['title' => 'Văn phòng ảo 3D', 'active' => 'office', 'content' => $content, 'bodyClass' => 'is-office']);
    exit;
}

if (isset($pages[$page])) {
    $info = $pages[$page];
    $content = view('module', $shared + ['slug' => $page, 'info' => $info]);
    echo view('layout', $shared + ['title' => $info['title'], 'active' => $page, 'content' => $content, 'bodyClass' => 'is-module']);
    exit;
}

http_response_code(404);
$content = view('notfound', $shared);
echo view('layout', $shared + ['title' => 'Không tìm thấy trang', 'active' => '', 'content' => $content, 'bodyClass' => 'is-module']);

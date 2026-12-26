<?php /** Trang báo lỗi độc lập: không dùng CSDL, menu hay phiên đăng nhập, vì chính các phần đó có thể đang lỗi. */ ?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Trang đang gặp lỗi · KING ALAN</title>
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:radial-gradient(900px 500px at 50% -10%,#1b2747 0,#060b18 65%);color:#e8ecf7;font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
main{max-width:460px;margin:24px;padding:36px 28px;text-align:center;border:1px solid rgba(212,175,85,.35);border-radius:20px;background:rgba(12,19,38,.85)}
img{width:72px;height:auto}h1{margin:18px 0 8px;font-size:22px;line-height:1.4;color:#f3d58a}p{margin:0 0 22px;color:#a9b4cf}
a{display:inline-block;margin:4px;padding:11px 20px;border-radius:12px;text-decoration:none;font-weight:600;border:1px solid rgba(212,175,85,.5);color:#f3d58a}
a.main{background:linear-gradient(180deg,#f5d98f,#c9962f);color:#1a1204;border:0}
</style>
</head>
<body><main>
<img src="/assets/img/ka-mark-light.png" alt="KING ALAN" onerror="this.remove()">
<h1>Trang này đang gặp lỗi</h1>
<p>Dữ liệu đã lưu vẫn an toàn. Lỗi đã được ghi lại lúc <?= date('H:i d/m/Y') ?>. Thử tải lại, nếu vẫn lỗi thì gửi giờ này cho quản trị.</p>
<a class="main" href="<?= htmlspecialchars((string) (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? ($_SERVER['REQUEST_URI'] ?? '/') : '/'), ENT_QUOTES) ?>">Tải lại</a><a href="/">Về trang chủ</a>
</main></body></html>

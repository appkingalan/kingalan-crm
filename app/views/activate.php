<?php /** @var ?array $invited @var string $token @var ?string $error */ ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Kích hoạt tài khoản · KING ALAN AI OS</title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/ka-mark.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <?= view('partials/app-head') ?>
</head>
<body class="login-page">
    <div class="login-glow" aria-hidden="true"></div>
    <main class="login-wrap single">
        <section class="login-card">
            <img src="<?= e(asset('img/ka-mark-light.png')) ?>" alt="" width="54" height="57">
            <?php if (!$invited): ?>
                <h2>Link kích hoạt không còn hiệu lực</h2>
                <p class="muted">Link đã được dùng hoặc quá 7 ngày. Nhờ quản trị tạo link mới trong mục Tài khoản &amp; phân quyền.</p>
                <a class="btn-gold block" href="<?= e(url('login')) ?>">Về trang đăng nhập</a>
            <?php else: ?>
                <h2>Chào <?= e($invited['name']) ?>!</h2>
                <p class="muted">Đặt mật khẩu cho tài khoản <b><?= e($invited['username']) ?></b> để vào KING ALAN AI OS. Lần sau đăng nhập bằng tên đăng nhập này.</p>
                <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>
                <form method="post" action="<?= e(url('kich-hoat')) ?>" class="form">
                    <?= csrf_field() ?><input type="hidden" name="t" value="<?= e($token) ?>">
                    <label>
                        <span>Mật khẩu (ít nhất 8 ký tự)</span>
                        <span class="input-ico"><?= icon('lock', 'ico sm') ?><input type="password" name="password" required minlength="8" autocomplete="new-password"></span>
                    </label>
                    <label>
                        <span>Nhập lại mật khẩu</span>
                        <span class="input-ico"><?= icon('lock', 'ico sm') ?><input type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></span>
                    </label>
                    <button type="submit" class="btn-gold block">Kích hoạt và vào văn phòng <?= icon('arrow-right', 'ico sm') ?></button>
                </form>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>

<?php /** Lần đăng nhập đầu bằng mật khẩu ban đầu: phải tự đặt mật khẩu mới. @var array $user @var ?string $error */ ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Đặt mật khẩu mới · KING ALAN AI OS</title>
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
            <h2>Chào <?= e($user['name']) ?>!</h2>
            <p class="muted">Bạn đang dùng mật khẩu ban đầu. Đặt mật khẩu riêng của bạn để vào CRM, lần sau đăng nhập bằng mật khẩu mới này.</p>
            <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="<?= e(url('doi-mat-khau')) ?>" class="form">
                <?= csrf_field() ?>
                <label>
                    <span>Mật khẩu mới (ít nhất 8 ký tự)</span>
                    <span class="input-ico"><?= icon('lock', 'ico sm') ?><input type="password" name="password" required minlength="8" autocomplete="new-password" autofocus></span>
                </label>
                <label>
                    <span>Nhập lại mật khẩu mới</span>
                    <span class="input-ico"><?= icon('lock', 'ico sm') ?><input type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></span>
                </label>
                <button type="submit" class="btn-gold block">Lưu và vào CRM <?= icon('arrow-right', 'ico sm') ?></button>
            </form>
            <form method="post" action="<?= e(url('logout')) ?>" style="margin-top:10px"><?= csrf_field() ?><button type="submit" class="btn-ghost block">Đăng xuất</button></form>
        </section>
    </main>
</body>
</html>

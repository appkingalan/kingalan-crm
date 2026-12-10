<?php /** @var ?string $error @var array $old */ ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Tạo tài khoản quản trị · KING ALAN AI OS</title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/ka-mark.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="login-page">
    <div class="login-glow" aria-hidden="true"></div>
    <main class="login-wrap single">
        <section class="login-card">
            <img src="<?= e(asset('img/ka-mark-light.png')) ?>" alt="" width="54" height="57">
            <h2>Tạo tài khoản quản trị</h2>
            <p class="muted">Chỉ làm một lần. Sau khi tạo, trang này tự khoá.</p>
            <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="<?= e(url('setup')) ?>" class="form">
                <?= csrf_field() ?>
                <label>
                    <span>Mã xác nhận</span>
                    <span class="input-ico"><?= icon('shield', 'ico sm') ?><input type="password" name="setup_key" required autocomplete="off"></span>
                    <small class="hint-text">Là giá trị <code>DB_PASSWORD</code> trong file .env trên VPS, để chắc chắn chỉ chủ server tạo được tài khoản.</small>
                </label>
                <label>
                    <span>Họ tên hiển thị</span>
                    <span class="input-ico"><?= icon('idcard', 'ico sm') ?><input type="text" name="name" value="<?= e($old['name']) ?>" required maxlength="120"></span>
                </label>
                <label>
                    <span>Tên đăng nhập</span>
                    <span class="input-ico"><?= icon('user', 'ico sm') ?><input type="text" name="username" value="<?= e($old['username']) ?>" required autocomplete="username" placeholder="vd: hoang"></span>
                </label>
                <label>
                    <span>Mật khẩu (ít nhất 8 ký tự)</span>
                    <span class="input-ico"><?= icon('lock', 'ico sm') ?><input type="password" name="password" required minlength="8" autocomplete="new-password"></span>
                </label>
                <label>
                    <span>Nhập lại mật khẩu</span>
                    <span class="input-ico"><?= icon('lock', 'ico sm') ?><input type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></span>
                </label>
                <button type="submit" class="btn-gold block">Tạo tài khoản và vào văn phòng <?= icon('arrow-right', 'ico sm') ?></button>
            </form>
        </section>
    </main>
</body>
</html>

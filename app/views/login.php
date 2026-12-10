<?php /** @var ?string $error @var bool $configured @var string $old */ ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đăng nhập · KING ALAN AI OS</title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/ka-mark.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="login-page">
    <div class="login-glow" aria-hidden="true"></div>
    <main class="login-wrap">
        <section class="login-hero">
            <img class="login-logo" src="<?= e(asset('img/kingalan-group-light.png')) ?>" alt="KING ALAN GROUP" width="300" height="294">
            <h1>KING ALAN AI OS<sup>®</sup></h1>
            <p>Văn phòng ảo 3D, nơi toàn bộ tập đoàn làm việc, giao tiếp và ra quyết định cùng trợ lý KA AI.</p>
            <div class="login-brands">
                <span class="brand-tile"><img src="<?= e(asset('img/qp-cosmetique.png')) ?>" alt="Q.P Cosmétique"></span>
                <span class="brand-tile wide"><img src="<?= e(asset('img/alan-farm.png')) ?>" alt="ALAN Farm"></span>
            </div>
        </section>

        <section class="login-card">
            <h2>Đăng nhập</h2>
            <p class="muted">Chào mừng trở lại văn phòng.</p>

            <?php if (!$configured): ?>
                <div class="alert warn">
                    Chưa có tài khoản quản trị. Tạo file <code>.env</code> trong thư mục website trên VPS
                    (cùng cấp thư mục <code>public</code>) với các dòng <code>KA_ADMIN_USER</code> và
                    <code>KA_ADMIN_PASSWORD</code>, xem mẫu trong <code>.env.example</code>.
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert bad"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login')) ?>" class="form">
                <?= csrf_field() ?>
                <label>
                    <span>Tên đăng nhập</span>
                    <span class="input-ico"><?= icon('user', 'ico sm') ?>
                        <input type="text" name="username" value="<?= e($old) ?>" autocomplete="username" required autofocus>
                    </span>
                </label>
                <label>
                    <span>Mật khẩu</span>
                    <span class="input-ico"><?= icon('lock', 'ico sm') ?>
                        <input type="password" name="password" autocomplete="current-password" required>
                    </span>
                </label>
                <button type="submit" class="btn-gold block">Vào văn phòng <?= icon('arrow-right', 'ico sm') ?></button>
            </form>
            <p class="login-foot">CHANGE OR BE REPLACED.</p>
        </section>
    </main>
</body>
</html>

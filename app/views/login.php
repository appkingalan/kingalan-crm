<?php /** @var ?string $error @var bool $needsSetup @var bool $noAccount @var ?string $dbError @var string $old @var list<array> $faces @var bool $auto */ ?>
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
    <?= view('partials/app-head') ?>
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

            <?php if ($needsSetup): ?>
                <div class="alert ok">
                    Hệ thống chưa có tài khoản nào.
                    <a class="btn-gold sm" href="<?= e(url('setup')) ?>">Tạo tài khoản quản trị</a>
                </div>
            <?php elseif ($dbError): ?>
                <div class="alert warn">Chưa kết nối được cơ sở dữ liệu: <?= e($dbError) ?></div>
            <?php elseif ($noAccount): ?>
                <div class="alert warn">
                    Chưa có tài khoản. Khai báo <code>DB_DATABASE</code>, <code>DB_USERNAME</code>, <code>DB_PASSWORD</code>
                    trong file <code>.env</code> (cùng cấp thư mục <code>public</code>) rồi tải lại trang này.
                </div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="alert bad"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($faces): ?>
            <div class="pk-in" data-pk-login="<?= e(json_encode(Passkey::loginOptions($faces))) ?>"<?= $auto ? ' data-auto' : '' ?>>
                <p>Chào <b><?= e(count($faces) === 1 ? $faces[0]['name'] : implode(', ', array_column($faces, 'name'))) ?></b></p>
                <button type="button" class="btn-gold block" data-pk-go><?= icon('user', 'ico sm') ?> Quét khuôn mặt / vân tay để vào</button>
                <p class="pk-err" data-pk-err role="alert" hidden></p>
            </div>
            <details class="pk-other" data-pk-other<?= $error ? ' open' : '' ?>><summary>Dùng mật khẩu</summary>
            <?php endif; ?>
            <form method="post" action="<?= e(url('login')) ?>" class="form">
                <?= csrf_field() ?>
                <label>
                    <span>Số điện thoại hoặc tên đăng nhập</span>
                    <span class="input-ico"><?= icon('user', 'ico sm') ?>
                        <input type="text" name="username" value="<?= e($old !== '' ? $old : ($faces[0]['username'] ?? '')) ?>" autocomplete="username" required<?= $faces ? '' : ' autofocus' ?>>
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
            <?php if ($faces): ?></details><?php endif; ?>
            <a class="install-link not-in-app" href="<?= e(url('cai-app')) ?>" data-install><?= icon('phone', 'ico sm') ?> Cài app KING ALAN lên điện thoại</a>
            <p class="login-foot">CHANGE OR BE REPLACED.</p>
        </section>
    </main>
<script src="<?= e(asset('js/install.js')) ?>" defer></script>
<?php if ($faces): ?><script src="<?= e(asset('js/passkey.js')) ?>" defer></script><?php endif; ?>
</body>
</html>

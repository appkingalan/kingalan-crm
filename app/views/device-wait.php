<?php /** @var array $pend @var ?string $error @var bool $blocked */ ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chờ xác nhận thiết bị · KING ALAN AI OS</title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/ka-mark.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <?= view('partials/app-head') ?>
    <link rel="stylesheet" href="<?= e(asset('css/security.css')) ?>">
</head>
<body class="login-page">
    <div class="login-glow" aria-hidden="true"></div>
    <main class="login-wrap">
        <section class="login-hero">
            <img class="login-logo" src="<?= e(asset('img/kingalan-group-light.png')) ?>" alt="KING ALAN GROUP" width="300" height="294">
            <h1>KING ALAN AI OS<sup>®</sup></h1>
            <p>Bảo vệ tài khoản: mỗi máy mới đăng nhập phải được quản trị xác nhận.</p>
        </section>
        <section class="login-card">
            <h2><?= icon('shield', 'ico') ?> Máy này chưa được xác nhận</h2>
            <?php if ($blocked): ?>
                <div class="alert bad">Quản trị đã chặn thiết bị này. Liên hệ quản trị nếu đây là máy của bạn.</div>
            <?php else: ?>
                <p>Xin chào <b><?= e($pend['name']) ?></b>. Mật khẩu đúng, nhưng đây là thiết bị lạ với tài khoản <b><?= e($pend['u']) ?></b>.
                    Hệ thống đã báo ngay cho quản trị. Khi quản trị bấm <b>Cho phép</b> ở Trung tâm bảo mật, trang này tự vào văn phòng.</p>
                <div class="alert ok" id="dw-st"><span class="dw-dot"></span> Đang chờ xác nhận… (tự hết hạn sau 30 phút)</div>
                <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>
                <details class="dw-key">
                    <summary>Tôi là quản trị và không còn máy nào đã xác nhận</summary>
                    <form method="post" action="<?= e(url('cho-xac-nhan')) ?>" class="form">
                        <?= csrf_field() ?><input type="hidden" name="op" value="khoa">
                        <label><span>Khoá dự phòng (SECURITY_RECOVERY_KEY, hoặc DB_PASSWORD trong file .env trên server)</span>
                            <span class="input-ico"><?= icon('lock', 'ico sm') ?><input type="password" name="key" autocomplete="off" required></span></label>
                        <button class="btn-gold block" type="submit">Tự xác nhận máy này</button>
                    </form>
                </details>
            <?php endif; ?>
            <p><a href="<?= e(url('login')) ?>">← Về trang đăng nhập</a></p>
        </section>
    </main>
    <?php if (!$blocked): ?>
    <script>
    (function () {
        var st = document.getElementById('dw-st');
        function poll() {
            fetch('<?= e(url('cho-xac-nhan', ['poll' => 1])) ?>', {credentials: 'same-origin', cache: 'no-store'}).then(function (r) { return r.json(); }).then(function (d) {
                if (d.st === 'ok') { st.textContent = 'Đã được cho phép. Đang vào văn phòng…'; location.href = '/'; return; }
                if (d.st === 'chan') { st.className = 'alert bad'; st.textContent = 'Quản trị đã chặn thiết bị này.'; return; }
                if (d.st === 'het-han') { st.className = 'alert warn'; st.textContent = 'Yêu cầu đã hết hạn, đăng nhập lại.'; return; }
                setTimeout(poll, 4000);
            }).catch(function () { setTimeout(poll, 8000); });
        }
        setTimeout(poll, 3000);
    })();
    </script>
    <?php endif; ?>
</body>
</html>

<?php /** @var ?string $error @var ?string $ok @var bool $inDb */ ?>
<section class="page">
    <header class="page-head">
        <span class="page-ico"><?= icon('lock') ?></span>
        <div><h1>Đổi mật khẩu</h1><p>Mật khẩu được lưu dạng mã băm trong cơ sở dữ liệu.</p></div>
    </header>
    <?php if (!$inDb): ?>
        <div class="alert warn" style="max-width:560px">Tài khoản này đang khai báo trong file .env nên không đổi ở đây được. Hãy đăng xuất và dùng tài khoản tạo trên trang "Tạo tài khoản quản trị".</div>
    <?php else: ?>
        <form method="post" action="<?= e(url('doi-mat-khau')) ?>" class="card form" style="max-width:560px;display:flex;flex-direction:column;gap:16px">
            <?= csrf_field() ?>
            <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>
            <?php if ($ok): ?><div class="alert ok"><?= e($ok) ?></div><?php endif; ?>
            <label><span>Mật khẩu hiện tại</span><input type="password" name="current" required autocomplete="current-password"></label>
            <label><span>Mật khẩu mới (ít nhất 8 ký tự)</span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
            <label><span>Nhập lại mật khẩu mới</span><input type="password" name="password_confirm" required minlength="8" autocomplete="new-password"></label>
            <div><button type="submit" class="btn-gold">Lưu mật khẩu mới</button></div>
        </form>
    <?php endif; ?>
</section>

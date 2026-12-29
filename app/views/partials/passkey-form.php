<?php /** Biểu mẫu bật mở CRM bằng khuôn mặt; dùng ở trang ?p=mo-khoa và khung mời trên điện thoại. @var array $user */ ?>
<form class="form pk-form" data-pk-create="<?= e(json_encode(Passkey::createOptions($user))) ?>">
    <?php if (!Passkey::fresh()): ?>
        <label><span>Nhập mật khẩu CRM để xác nhận</span><input type="password" name="password" required autocomplete="current-password"></label>
    <?php endif; ?>
    <p class="pk-err" data-pk-err role="alert" hidden></p>
    <button type="submit" class="btn-gold"><?= icon('user', 'ico sm') ?> Bật trên máy này</button>
</form>

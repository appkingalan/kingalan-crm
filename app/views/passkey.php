<?php
/** @var array $user */
$me = (string) $user['username'];
$inDb = Users::pdo() && Users::find($me);
$list = $inDb ? Passkey::mine($me) : [];
$here = Security::deviceHash();
$on = $inDb && Passkey::on($me);
?>
<section class="page">
    <header class="page-head">
        <span class="page-ico"><?= icon('user') ?></span>
        <div><h1>Mở CRM bằng khuôn mặt</h1><p>Điện thoại nhớ bạn. Lần sau mở app chỉ cần quét khuôn mặt hoặc vân tay, không phải gõ mật khẩu.</p></div>
    </header>
    <div class="card pk-card">
        <?php if (!$inDb): ?>
            <p>Tài khoản này không bật được mở khoá bằng khuôn mặt.</p>
        <?php elseif ($on): ?>
            <p><b>Máy này đã bật.</b> Khi hết phiên, app hiện nút quét khuôn mặt / vân tay để vào lại.</p>
        <?php else: ?>
            <p data-pk-no hidden>Trình duyệt này chưa dùng được. Hãy mở bằng Safari (iPhone) hoặc Chrome (Android) trên điện thoại đã cài mã khoá màn hình.</p>
            <div data-pk-yes><?= view('partials/passkey-form', ['user' => $user]) ?></div>
        <?php endif; ?>
        <?php if ($list): ?>
            <ul class="pk-list">
                <?php foreach ($list as $r): ?>
                    <li><span><b><?= e($r['label']) ?><?= $r['device_hash'] === $here ? ' (máy này)' : '' ?></b><small>Bật <?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?><?= $r['last_used'] ? ' · dùng gần nhất ' . e(date('d/m H:i', strtotime($r['last_used']))) : '' ?></small></span>
                        <button type="button" class="btn-ghost sm" data-pk-off="<?= (int) $r['id'] ?>">Tắt</button></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p class="muted">CRM không nhận và không lưu ảnh khuôn mặt, vân tay: điện thoại tự kiểm tra rồi báo kết quả. Đổi mật khẩu hoặc bị gỡ thiết bị thì phải bật lại.</p>
    </div>
</section>
<script src="<?= e(asset('js/passkey.js')) ?>" defer></script>

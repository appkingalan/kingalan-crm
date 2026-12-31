<?php
// Khung "Xem live" (Phòng Live + Studio Live KA): mở live ở cửa sổ riêng, không nhúng hình vào CRM.
$lwList = LiveRoom::watchAccounts();
$lwBack = url(($_GET['p'] ?? '') === 'studio-live' ? 'studio-live' : 'phong-live');
?>
<section class="panel live-watch">
    <div class="live-watch-t"><b><?= icon('video', 'ico sm') ?> Xem live</b><small class="muted">Mở cửa sổ riêng cạnh CRM. Tài khoản chưa live thì TikTok tự báo.</small></div>
    <div class="live-watch-b">
        <?php foreach ($lwList as $lwU): ?>
            <a class="btn-gold sm" data-live-pop="<?= e($lwU) ?>" data-w="1000" href="<?= e(LiveRoom::watchUrl($lwU)) ?>" target="_blank" rel="noopener">@<?= e($lwU) ?></a>
        <?php endforeach; ?>
        <?php if (!$lwList): ?><span class="muted">Chưa có tài khoản TikTok nào<?= Perm::managesLive() ? ', bấm "Cài tài khoản" để thêm.' : ', nhờ quản lý thêm.' ?></span><?php endif; ?>
        <a class="btn-ghost sm" data-live-pop="dashboard" data-w="1200" href="<?= e(LiveRoom::LIVE_MANAGER_URL) ?>" target="_blank" rel="noopener" title="Mở Seller Center, bấm Trình quản lý LIVE rồi chọn phiên đang chạy (cần đăng nhập kênh TikTok đang live)"><?= icon('chart', 'ico sm') ?> LIVE Dashboard</a>
    </div>
    <?php if (Perm::managesLive()): ?>
        <details class="live-watch-set"><summary class="muted">Cài tài khoản</summary>
            <form method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="watch"><input type="hidden" name="back" value="<?= e($lwBack) ?>">
                <textarea name="accounts" rows="3" placeholder="@tentaikhoan, mỗi dòng một tài khoản"><?= e(implode("\n", array_map(static fn ($u) => '@' . $u, $lwList))) ?></textarea>
                <button class="btn-gold sm">Lưu</button> <small class="muted">Để trống = tự lấy tài khoản shop đã live 90 ngày qua.</small></form>
        </details>
    <?php endif; ?>
</section>
<script>
document.querySelectorAll('[data-live-pop]').forEach(function (a) {
    a.addEventListener('click', function (ev) {
        if (ev.ctrlKey || ev.metaKey || ev.shiftKey || window.innerWidth < 900) return; // điện thoại: mở tab / app TikTok
        var w = Math.min(+a.dataset.w, screen.availWidth), h = Math.min(860, screen.availHeight);
        var win = window.open('', 'ka-live-' + a.dataset.livePop.replace(/\W/g, '_'), 'popup,width=' + w + ',height=' + h + ',left=' + Math.max(0, screen.availWidth - w) + ',top=0');
        if (!win) return; // trình duyệt chặn cửa sổ: để link mở tab mới như thường
        ev.preventDefault();
        try { win.opener = null; } catch (e) {}
        win.location.href = a.href;
        win.focus();
    });
});
</script>

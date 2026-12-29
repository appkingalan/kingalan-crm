<?php /** Thanh báo doanh thu đang khoá ở đầu trang số liệu + kết quả vừa nhập mã. @var string $page */
if ($f = flash('pin')): [$ft, $fm] = explode('|', $f, 2); ?><div class="alert <?= $ft === 'ok' ? 'ok' : 'bad' ?>"><?= e($fm) ?></div><?php endif;
if ($page !== 'ma-pin' && RevLock::locked() && RevLock::fullPage($page)): ?>
<div class="rev-bar">
    <?= icon('lock', 'ico sm') ?><span>Doanh thu đang khoá<?= RevLock::hasPin() ? '' : '. Anh Hoàng chưa đặt mã PIN' ?></span>
    <?php if (RevLock::hasPin()): ?>
    <form method="post" action="<?= e(url('ma-pin-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="mo"><input type="hidden" name="back" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '/')) ?>">
        <input class="rev-pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" name="pin" required autocomplete="off" placeholder="Mã PIN" aria-label="Mã PIN doanh thu"><button class="btn-gold sm" type="submit">Mở doanh thu</button></form>
    <?php endif; ?>
</div>
<?php endif; ?>

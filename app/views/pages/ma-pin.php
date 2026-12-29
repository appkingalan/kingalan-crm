<?php
/** @var array $user @var string $back */
// Mã PIN xem doanh thu (app/RevLock.php, app/revlock-routes.php)
$owner = RevLock::isOwner();
$has = RevLock::hasPin();
$left = RevLock::openLeft();
$mins = intdiv(RevLock::OPEN_SECONDS, 60);
$pinInput = static fn (string $name, string $label, string $ac): string => '<label><span>' . e($label) . '</span><input class="rev-pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" name="' . $name . '" required autocomplete="' . $ac . '" placeholder="6 chữ số"></label>';
?>
<div class="dash">
    <?= hero_deco('lock', 'Mã PIN doanh thu', $owner ? 'Chỉ anh thấy doanh thu, doanh số. Người khác thấy *** cho tới khi nhập đúng mã PIN của anh.' : 'Doanh thu, doanh số được che bằng ***. Muốn xem thì nhập mã PIN của anh Hoàng.') ?>
    <div class="dash-grid">
        <div class="dash-col">
            <?php if ($owner): ?>
                <section class="panel">
                    <?= ph('lock', $has ? 'Đổi mã PIN' : 'Đặt mã PIN', cell_html($has ? 'ok|Đã đặt mã' : 'warn|Chưa đặt mã')) ?>
                    <p class="muted"><?= $has ? 'Đổi mã xong, ai đang mở bằng mã cũ sẽ bị khoá lại ngay.' : 'Doanh thu đã được che với mọi người. Anh đặt mã thì người anh cho phép mới mở được.' ?></p>
                    <form class="form rev-form" method="post" action="<?= e(url('ma-pin-luu')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="op" value="dat">
                        <?= $pinInput('pin', 'Mã PIN mới', 'new-password') ?>
                        <?= $pinInput('pin2', 'Nhập lại mã PIN', 'new-password') ?>
                        <button class="btn-gold" type="submit"><?= icon('check', 'ico sm') ?> Lưu mã PIN</button>
                    </form>
                </section>
                <section class="panel">
                    <?= ph('users', 'Ai đã mở xem gần đây') ?>
                    <?php $names = Users::names(); $log = RevLock::recent(); ?>
                    <ul class="list">
                        <?php foreach ($log as $r): ?><li><?= icon('user') ?><span class="t"><?= e($names[$r['username']] ?? $r['username']) ?></span><small class="muted"><?= e(date('H:i d/m/Y', strtotime((string) $r['created_at']))) ?></small></li><?php endforeach; ?>
                        <?php if (!$log): ?><li class="muted">Chưa có ai mở.</li><?php endif; ?>
                    </ul>
                    <form method="post" action="<?= e(url('ma-pin-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="khoa-het"><button class="btn-ghost sm" type="submit"><?= icon('lock', 'ico sm') ?> Khoá lại với mọi người ngay</button></form>
                </section>
            <?php elseif ($left > 0): ?>
                <section class="panel">
                    <?= ph('lock', 'Doanh thu đang mở', cell_html('ok|Còn ' . (int) ceil($left / 60) . ' phút')) ?>
                    <p class="muted">Hết giờ sẽ tự khoá lại. Rời máy thì bấm khoá ngay.</p>
                    <form method="post" action="<?= e(url('ma-pin-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="khoa"><button class="btn-gold" type="submit"><?= icon('lock', 'ico sm') ?> Khoá lại ngay</button></form>
                </section>
            <?php elseif (!$has): ?>
                <section class="panel"><?= ph('lock', 'Chưa có mã PIN') ?><p class="muted">Anh Hoàng chưa đặt mã PIN nên chưa ai mở được doanh thu.</p></section>
            <?php else: ?>
                <section class="panel">
                    <?= ph('lock', 'Nhập mã PIN') ?>
                    <form class="form rev-form" method="post" action="<?= e(url('ma-pin-luu')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="op" value="mo"><input type="hidden" name="back" value="<?= e($back) ?>">
                        <?= $pinInput('pin', 'Mã PIN của anh Hoàng', 'off') ?>
                        <button class="btn-gold" type="submit"><?= icon('check', 'ico sm') ?> Mở doanh thu</button>
                    </form>
                    <p class="muted">Mở được <?= $mins ?> phút rồi tự khoá lại. Sai 5 lần phải đợi 15 phút.</p>
                </section>
            <?php endif; ?>
        </div>
        <div class="dash-side">
            <section class="panel">
                <?= ph('shield', 'Những gì được che') ?>
                <ul class="list">
                    <li><?= icon('chart') ?><span class="t" style="white-space:normal">Doanh thu, doanh số, lãi, tiền ví, biểu đồ ở Tổng quan, Báo cáo, TMĐT, Quảng cáo, Tài chính, Live, KOL</span></li>
                    <li><?= icon('download') ?><span class="t" style="white-space:normal">Tệp xuất có doanh thu, câu trả lời của KA AI, thông báo trên điện thoại</span></li>
                    <li><?= icon('cart') ?><span class="t" style="white-space:normal">Vẫn thấy bình thường: giá sản phẩm, tiền của từng đơn, phiếu chi, bảng lương của mình</span></li>
                </ul>
            </section>
        </div>
    </div>
</div>

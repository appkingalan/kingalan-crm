<?php
/** Trang kết quả Tìm nhanh (?p=tim&q=). @var string $q @var array $groups */
$total = array_sum(array_map(static fn ($g) => count($g['items']), $groups));
?>
<div class="dash">
    <?= hero_deco('search', 'Tìm nhanh toàn CRM', 'Gõ tên khách, số điện thoại, mã đơn, SKU, tên việc, dự án, nhân sự hoặc tên mục menu. Mẹo: ở bất kỳ trang nào bấm Ctrl + K (hoặc phím /) để tìm ngay.') ?>
    <form class="panel ks-page-form" method="get" action="/">
        <input type="hidden" name="p" value="tim">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm khách hàng, số điện thoại, mã đơn, SKU, công việc…" autofocus aria-label="Từ khoá tìm">
        <button class="btn-gold" type="submit"><?= icon('search', 'ico sm') ?>Tìm</button>
    </form>
    <?php if (mb_strlen($q) >= 2 && !$groups): ?>
        <div class="panel ks-empty">Không thấy kết quả cho “<?= e($q) ?>”. Thử gõ ngắn hơn, bỏ bớt chữ, hoặc tìm theo số điện thoại / mã đơn.</div>
    <?php elseif (mb_strlen($q) < 2): ?>
        <div class="panel ks-empty">Gõ ít nhất 2 ký tự để tìm.</div>
    <?php else: ?>
        <p class="ks-count">Có <?= num($total) ?> kết quả cho “<?= e($q) ?>” (mỗi nhóm hiện tối đa 10, bấm “Xem tất cả” để lọc đầy đủ).</p>
        <div class="ks-grid">
        <?php foreach ($groups as $g): ?>
            <section class="panel ks-group">
                <h3><?= icon($g['icon'], 'ico sm') ?><?= e($g['title']) ?><?php if ($g['more']): ?><a href="<?= e($g['more']) ?>">Xem tất cả ›</a><?php endif; ?></h3>
                <?php foreach ($g['items'] as $it): ?>
                    <?php if ($it['url'] !== ''): ?>
                        <a class="ks-item" href="<?= e($it['url']) ?>"><b><?= e($it['label']) ?></b><?php if ($it['sub'] !== ''): ?><small><?= e($it['sub']) ?></small><?php endif; ?></a>
                    <?php else: ?>
                        <div class="ks-item"><b><?= e($it['label']) ?></b><?php if ($it['sub'] !== ''): ?><small><?= e($it['sub']) ?></small><?php endif; ?></div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

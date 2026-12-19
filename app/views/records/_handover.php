<?php
/** Form bàn giao của 1 người. @var string $hvFrom @var array $hvCounts @var string $hvBack */
$hvUsers = array_filter(Users::all(true), static fn ($u) => $u['username'] !== $hvFrom);
?>
<form class="hv-form" method="post" action="<?= e(url('ban-giao')) ?>"><?= csrf_field() ?>
    <input type="hidden" name="tu" value="<?= e($hvFrom) ?>"><input type="hidden" name="back" value="<?= e($hvBack) ?>">
    <div class="hv-kinds">
        <?php foreach ($hvCounts as $k => $n): ?>
            <label><input type="checkbox" name="loai[]" value="<?= e($k) ?>" checked> <?= e(Handover::KINDS[$k][0]) ?> <b><?= num($n) ?></b></label>
        <?php endforeach; ?>
    </div>
    <div class="hv-to">
        <select name="den" required><option value="">Giao cho…</option><?php foreach ($hvUsers as $u): ?><option value="<?= e($u['username']) ?>"><?= e($u['name']) ?></option><?php endforeach; ?></select>
        <button class="btn-gold sm" type="submit"><?= icon('users', 'ico sm') ?> Bàn giao</button>
    </div>
</form>

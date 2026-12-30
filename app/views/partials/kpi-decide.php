<?php /** Ô duyệt của lead. @var string $kind kpi | task @var int $id */ ?>
<div class="kp-decide" data-kp-decide data-kind="<?= e($kind) ?>" data-id="<?= (int) $id ?>">
    <input type="text" maxlength="500" data-kp-note placeholder="Nhận xét (bắt buộc khi yêu cầu làm lại)" aria-label="Nhận xét">
    <button type="button" class="btn-gold sm" data-kp-op="duyet"><?= icon('check', 'ico sm') ?> Duyệt</button>
    <button type="button" class="btn-ghost sm" data-kp-op="lai">Yêu cầu làm lại</button>
</div>

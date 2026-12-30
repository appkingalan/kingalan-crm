<?php /** Ô duyệt của lead. @var string $kind kpi | task @var int $id */ ?>
<div class="kp-decide" data-kp-decide data-kind="<?= e($kind) ?>" data-id="<?= (int) $id ?>">
    <input type="text" maxlength="500" data-kp-note placeholder="Nhắn thêm cho người làm (không bắt buộc)" aria-label="Nhận xét">
    <button type="button" class="btn-gold sm" data-kp-op="duyet"><?= icon('check', 'ico sm') ?> OK</button>
    <button type="button" class="btn-ghost sm" data-kp-op="lai">Cần làm lại</button>
</div>

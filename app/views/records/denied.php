<?php /** @var string $msg */ ?>
<div class="dash">
    <section class="panel rec-empty">
        <?= icon('lock') ?>
        <h2>Không truy cập được</h2>
        <p class="muted"><?= e($msg) ?></p>
        <a class="btn-ghost" href="<?= e(url()) ?>"><?= icon('home', 'ico sm') ?> Về văn phòng</a>
    </section>
</div>

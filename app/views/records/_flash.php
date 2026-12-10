<?php /** @var ?string $flash */
if (!empty($flash)): [$tone, $text] = array_pad(explode('|', $flash, 2), 2, ''); ?>
    <div class="rec-flash <?= $tone === 'ok' ? 'ok' : 'bad' ?>" role="status"><?= icon($tone === 'ok' ? 'check' : 'shield', 'ico sm') ?><?= e($text) ?></div>
<?php endif;

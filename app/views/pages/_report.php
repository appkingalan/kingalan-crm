<?php
/**
 * Khung chung cho các trang báo cáo giai đoạn 2 (Live.php trả: stats, tables, side, note, period, buttons).
 * @var array $info @var string $slug
 */
$real = !empty($info['real']);
?>
<div class="dash">
    <?= hero_deco($info['icon'], $info['title'], $info['desc'], hero_buttons($info)) ?>
    <?php if (!$real): ?>
        <section class="panel" style="text-align:center;padding:40px">
            <?= icon('database', 'ico gold') ?>
            <h2 style="margin:10px 0 6px">Chưa nối được cơ sở dữ liệu</h2>
            <p class="muted">Trang này chỉ hiện số liệu thật. Khi MySQL hoạt động, số liệu sẽ tự hiện.</p>
        </section>
    <?php else: ?>
        <?php if (!empty($info['period'])): $P = $info['period']; ?>
            <nav class="tabs" style="align-self:flex-start;flex-wrap:wrap">
                <?php foreach ($P['opts'] as $k => $label): ?>
                    <a class="<?= (string) $k === $P['key'] ? 'on' : '' ?>" href="<?= e(url($slug, ['ky' => $k])) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <?= kpi_row($info['stats']) ?>
        <div class="dash-grid">
            <div class="dash-col">
                <?php foreach ($info['tables'] as $t): ?><?= table_panel($t, $info['icon']) ?><?php endforeach; ?>
                <?php if (!empty($info['note'])): ?><p class="muted" style="margin:0;font-size:13px"><?= icon('help', 'ico xs') ?> <?= e($info['note']) ?></p><?php endif; ?>
            </div>
            <?php if (!empty($info['side'])): ?>
                <div class="dash-side"><?= list_panel($info['side'], 'bell') ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

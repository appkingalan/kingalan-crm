<?php
/** Hướng dẫn sử dụng từng phân hệ (nội dung ở app/guide.php). @var array $info */
$guide = require APP_PATH . '/guide.php';
$alias = ['cong-viec' => 'du-an', 'giao-viec' => 'du-an', 'lich-lam-viec' => 'du-an', 'phe-duyet' => 'du-an', 'danh-ba' => 'chat', 'thong-bao' => 'chat',
    'bao-cao' => 'tong-quan', 'ho-tro' => 'tmdt', 'tiktok' => 'tmdt', 'tiktok-ads' => 'tmdt', 'shopee' => 'tmdt', 'tu-dong-hoa' => 'ka-ai', 'bao-cao-quang-cao' => 'marketing',
    'hoa-hong' => 'kol-koc', 'hieu-qua-video' => 'noi-dung', 'dung-video' => 'dung-video', 'tai-khoan' => 'cai-dat', 'nhat-ky' => 'cai-dat', 'ka-ket-noi' => 'cai-dat', 'y-tuong' => 'quan-tri-chien-luoc'];
$m = (string) ($_GET['m'] ?? '');
$m = $alias[$m] ?? $m;
$show = isset($guide[$m]) ? [$m => $guide[$m]] : $guide;
?>
<div class="dash">
    <?= hero_deco('help', 'Hướng dẫn sử dụng', isset($guide[$m]) ? $guide[$m]['title'] : 'Cách dùng từng phân hệ của KING ALAN AI OS', isset($guide[$m]) ? '<div class="hero-btns"><a class="btn-ghost" href="' . e(url('huong-dan')) . '">' . icon('book', 'ico sm') . 'Tất cả hướng dẫn</a></div>' : '') ?>
    <?php if (!isset($guide[$m])): ?>
        <section class="panel">
            <?= ph('book', 'Mục lục') ?>
            <div class="row c3" style="gap:8px">
                <?php foreach ($guide as $k => $g): ?><a class="brand-row" style="grid-template-columns:1fr auto" href="#<?= e($k) ?>"><span><b><?= e($g['title']) ?></b></span><?= icon('chevron-right', 'ico sm') ?></a><?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
    <?php foreach ($show as $k => $g): ?>
        <section class="panel guide" id="<?= e($k) ?>">
            <?= ph('book', $g['title'], '<a class="more" href="' . e(url('huong-dan', ['m' => $k])) . '">Mở riêng ' . icon('arrow-right', 'ico xs') . '</a>') ?>
            <p><b>Ai dùng:</b> <?= e($g['for']) ?></p>
            <p><b>Dùng để:</b> <?= e($g['what']) ?></p>
            <h4>Các bước</h4>
            <ol><?php foreach ($g['steps'] as $s): ?><li><?= e($s) ?></li><?php endforeach; ?></ol>
            <?php if ($g['auto']): ?><h4>Hệ thống tự làm</h4><ul><?php foreach ($g['auto'] as $s): ?><li><?= e($s) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($g['note']): ?><h4>Lưu ý</h4><ul><?php foreach ($g['note'] as $s): ?><li><?= e($s) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($g['links']): ?>
                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:8px">
                    <?php foreach ($g['links'] as [$label, $page, $q]): ?><a class="btn-ghost" href="<?= e(url($page, $q)) ?>"><?= icon('arrow-right', 'ico sm') ?><?= e($label) ?></a><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endforeach; ?>
</div>

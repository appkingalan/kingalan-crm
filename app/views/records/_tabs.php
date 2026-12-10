<?php
/** Thanh chuyển nhanh giữa các loại dữ liệu cùng phân hệ. @var array $def */
$sib = array_filter(Records::defs(), static fn ($d) => $d['module'] === $def['module'] && ($d['page'] ?? '') !== '');
$samePage = array_filter($sib, static fn ($d) => ($d['page'] ?? '') === ($def['page'] ?? ''));
$show = count($samePage) > 1 ? $samePage : $sib;
if (count($show) > 1): ?>
    <nav class="tabs rec-tabs" aria-label="Loại dữ liệu">
        <?php foreach ($show as $k => $d): ?>
            <a class="<?= $k === $def['key'] ? 'on' : '' ?>" href="<?= e(url('ql', ['e' => $k])) ?>"><?= e($d['title']) ?></a>
        <?php endforeach; ?>
    </nav>
<?php endif;

<?php
/** Thùng rác. @var array $items @var int $total @var int $pg @var int $per @var string $ent @var string $q @var array $mods @var ?string $flash */
$names = Users::names();
$qs = array_filter(['e' => $ent, 'q' => $q]);
?>
<div class="dash">
    <?= hero_deco('trash', 'Thùng rác', 'Dữ liệu đã xoá vẫn được giữ lại ở đây cùng bình luận và tệp đính kèm. Bấm "Khôi phục" để đưa về chỗ cũ.'
        . (Perm::isManager() ? '' : ' Bạn thấy các mục do mình xoá.'), '<div class="hero-btns">' . data_tag(true) . '</div>') ?>
    <?php require __DIR__ . '/_flash.php'; ?>
    <form class="panel rec-filter" method="get" action="/" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;padding:10px 14px">
        <input type="hidden" name="p" value="thung-rac">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm theo tên..." style="flex:1;min-width:160px">
        <select name="e"><option value="">Tất cả loại dữ liệu</option>
            <?php foreach ($mods as $k): ?><option value="<?= e($k) ?>" <?= $k === $ent ? 'selected' : '' ?>><?= e(Records::def($k)['title']) ?></option><?php endforeach; ?>
        </select>
        <button class="btn-gold" type="submit"><?= icon('filter', 'ico sm') ?>Lọc</button>
    </form>
    <section class="panel">
        <?= ph('trash', 'Đã xoá (' . num($total) . ' mục)', data_tag(true)) ?>
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>Tên</th><th>Loại dữ liệu</th><th>Người xoá</th><th>Lúc xoá</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($items as $t): $d = Records::def($t['entity']); ?>
                <tr>
                    <td><b><?= e($t['label'] ?: '#' . $t['record_id']) ?></b></td>
                    <td><?= e($d['title'] ?? $t['entity']) ?></td>
                    <td><?= e($names[$t['deleted_by']] ?? (string) $t['deleted_by']) ?></td>
                    <td><?= e(date('d/m/Y H:i', strtotime($t['deleted_at']))) ?></td>
                    <td>
                        <form method="post" action="<?= e(url('thung-rac-khoi-phuc')) ?>" data-confirm="Khôi phục &quot;<?= e($t['label']) ?>&quot;?">
                            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                            <button class="btn-ghost" type="submit"><?= icon('upload', 'ico sm') ?>Khôi phục</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$items): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:18px">Thùng rác trống.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
    <?php if ($total > $per): ?>
        <div style="display:flex;gap:10px;justify-content:center">
            <?php if ($pg > 1): ?><a class="btn-ghost" href="<?= e(url('thung-rac', $qs + ['pg' => $pg - 1])) ?>">‹ Trang trước</a><?php endif; ?>
            <?php if ($pg * $per < $total): ?><a class="btn-ghost" href="<?= e(url('thung-rac', $qs + ['pg' => $pg + 1])) ?>">Trang sau ›</a><?php endif; ?>
        </div>
    <?php endif; ?>
</div>

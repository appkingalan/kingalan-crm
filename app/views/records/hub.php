<?php
/** Trang tổng hợp mọi loại dữ liệu, nhóm theo phân hệ (chỉ hiện phân hệ được cấp quyền). */
$groups = [];
foreach (Records::defs() as $k => $d) {
    if (Perm::can($d['module'])) {
        $groups[$d['module']][$k] = $d + ['key' => $k];
    }
}
?>
<div class="dash">
    <?= hero_deco('database', 'Dữ liệu các phân hệ', 'Nhập, tra cứu, sửa và xuất Excel mọi dữ liệu của tập đoàn. Tất cả lưu trong cơ sở dữ liệu của công ty.',
        '<div class="hero-btns">' . (Perm::isAdmin() ? '<a class="btn-gold" href="' . e(url('tai-khoan')) . '">' . icon('users', 'ico sm') . 'Tài khoản & phân quyền</a>' : '') . data_tag(true) . '</div>') ?>
    <?php foreach ($groups as $mod => $items): ?>
        <section class="panel">
            <?= ph('folder', Perm::MODULES[$mod] ?? $mod) ?>
            <div class="apps-grid rec-hub">
                <?php foreach ($items as $k => $d): $n = (int) Records::scalar('SELECT COUNT(*) FROM ka_' . $k); ?>
                    <a class="app-tile" href="<?= e(url('ql', ['e' => $k])) ?>">
                        <span class="app-ico"><?= icon($d['icon']) ?></span>
                        <strong><?= e($d['title']) ?></strong>
                        <small><?= num($n) ?> <?= e($d['one']) ?></small>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>

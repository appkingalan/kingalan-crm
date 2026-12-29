<?php
/** Trang tổng hợp mọi loại dữ liệu, nhóm theo phân hệ (chỉ hiện phân hệ được cấp quyền). */
$groups = [];
foreach (Records::defs() as $k => $d) {
    if (Perm::can(Perm::of($d))) {
        $groups[$d['module']][$k] = $d + ['key' => $k];
    }
}
?>
<div class="dash">
    <?= hero_deco('database', 'Dữ liệu các phân hệ', 'Nhập, tra cứu, sửa và xuất Excel mọi dữ liệu của tập đoàn. Tất cả lưu trong cơ sở dữ liệu của công ty.',
        '<div class="hero-btns">' . (Perm::isAdmin() ? '<a class="btn-gold" href="' . e(url('tai-khoan')) . '">' . icon('users', 'ico sm') . 'Tài khoản & phân quyền</a>' : '') . data_tag(true) . '</div>') ?>
    <?php if (Perm::isManager()): try { $dq = DataQuality::report(); } catch (Throwable) { $dq = []; } if ($dq): ?>
        <section class="panel" id="du-lieu-thieu">
            <?= ph('flag', 'Dữ liệu còn thiếu', '<span class="pill gold">' . count($dq) . ' mục</span>', 'Bổ sung để báo cáo đúng: thiếu giá vốn thì lãi sai, thiếu tỉnh / nguồn thì không biết khách ở đâu, đến từ đâu. Bấm từng dòng để mở đúng danh sách cần điền.') ?>
            <div class="rg-list">
                <?php foreach ($dq as $x): ?>
                    <a class="rg-row" href="<?= e(url('ql', ['e' => $x['e'], 'thieu' => $x['col']])) ?>"><span class="rg-n"><?= e($x['label']) ?></span><span class="rg-bar"><i style="width:<?= max(2, (int) round($x['n'] * 100 / max(1, $x['total']))) ?>%"></i></span><b><?= num($x['n']) ?></b><small class="muted">/ <?= num($x['total']) ?></small></a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; endif; ?>
    <?php if (Perm::isManager()):
        $dups = [];
        try {
            if (Perm::grants('customers')) { $dups[] = ['Khách hàng trùng số điện thoại', Dedupe::phoneGroupCount(), 'khach-trung', 'users']; }
            if (Perm::grants('products')) { $dups[] = ['Sản phẩm trùng Mã SKU / SKU sàn', count(ProductDedupe::groups(200)), 'sp-trung', 'package']; }
            if (Perm::grants('suppliers')) { $dups[] = ['Nhà cung cấp trùng (số điện thoại / tên)', count(SupplierDedupe::groups(200)), 'ncc-trung', 'store']; }
        } catch (Throwable) {}
        $dups = array_values(array_filter($dups, static fn ($x) => $x[1] > 0));
        if ($dups): ?>
        <section class="panel" id="ho-so-trung">
            <?= ph('layers', 'Hồ sơ trùng cần gộp', '<span class="pill gold">' . count($dups) . ' loại</span>', 'Cùng một khách / sản phẩm / nhà cung cấp nhưng nhập thành nhiều hồ sơ: doanh số, tồn kho, công nợ bị chia nhỏ. Bấm để mở trang gộp.') ?>
            <div class="rg-list">
                <?php foreach ($dups as [$lb, $n, $pg, $ic]): ?>
                    <a class="rg-row" href="<?= e(url($pg)) ?>"><span class="rg-n"><?= icon($ic, 'ico xs') ?> <?= e($lb) ?></span><span class="rg-bar"><i style="width:<?= min(100, 8 * $n) ?>%"></i></span><b><?= num($n) ?></b><small class="muted">nhóm</small></a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; endif; ?>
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

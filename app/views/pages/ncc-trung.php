<?php
/** Nhà cung cấp trùng. @var array $user */
$mgr = Perm::isManager();
try { $groups = SupplierDedupe::groups(60); } catch (Throwable $e) { $groups = []; }
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="dash lr">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('store') ?></span>
            <div><h1>Nhà cung cấp trùng</h1><p class="muted">CRM tìm nhà cung cấp nhập trùng (cùng số điện thoại hoặc cùng tên). Chọn NCC giữ lại, tick NCC cần gộp rồi bấm Gộp: đơn mua, phiếu kho, bình luận chuyển sang NCC giữ lại (công nợ, đánh giá NCC tính chung), ô còn trống được điền thêm, NCC bị gộp vào Thùng rác (khôi phục được).</p></div></div>
    </section>
    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>
    <?php if (!$groups): ?>
        <section class="panel"><p class="muted" style="margin:0"><?= icon('check', 'ico sm') ?> Không có nhà cung cấp trùng.</p></section>
    <?php endif; ?>
    <?php foreach ($groups as $g): ?>
        <section class="panel">
            <?= ph('store', $g['why'], '<span class="pill gold">' . count($g['rows']) . ' NCC</span>') ?>
            <form method="post" action="<?= e(url('ncc-trung-gop')) ?>" onsubmit="return confirm('Gộp các nhà cung cấp đã tick vào NCC giữ lại?')">
                <?= csrf_field() ?>
                <div class="tbl-wrap"><table class="tbl rec-tbl">
                    <thead><tr><?php if ($mgr): ?><th>Giữ lại</th><th>Gộp</th><?php endif; ?><th>Nhà cung cấp</th><th>Điện thoại</th><th>Người liên hệ</th><th>Mặt hàng</th><th class="num">Đơn mua</th><th class="num">Tiền mua</th><th>Tạo ngày</th></tr></thead>
                    <tbody><?php foreach ($g['rows'] as $i => $s): ?>
                        <tr><?php if ($mgr): ?><td><input type="radio" name="keep" value="<?= (int) $s['id'] ?>" <?= $i === 0 ? 'checked' : '' ?> aria-label="Giữ lại"></td>
                            <td><input type="checkbox" name="gop[]" value="<?= (int) $s['id'] ?>" <?= $i > 0 ? 'checked' : '' ?> aria-label="Gộp"></td><?php endif; ?>
                            <td><a class="gold" href="<?= e(url('ql', ['e' => 'suppliers', 'id' => $s['id']])) ?>"><?= e((string) $s['name']) ?></a></td>
                            <td><?= e((string) $s['phone']) ?></td><td><?= e((string) $s['contact']) ?></td><td><?= e((string) $s['supplies']) ?></td>
                            <td class="num"><?= num((int) $s['pos']) ?></td><td class="num"><?= e(vnd((float) $s['spent'])) ?></td><td><?= e(date('d/m/Y', strtotime((string) $s['created_at']))) ?></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
                <?php if ($mgr): ?><div class="c360-btns" style="margin-top:10px"><button class="btn-gold sm" type="submit"><?= icon('check', 'ico xs') ?> Gộp vào NCC giữ lại</button><span class="muted" style="font-size:12px">Gợi ý giữ NCC có nhiều đơn mua nhất (dòng đầu).</span></div><?php endif; ?>
            </form>
        </section>
    <?php endforeach; ?>
    <?php if ($groups && !$mgr): ?><p class="muted">Chỉ quản lý / quản trị gộp được nhà cung cấp trùng.</p><?php endif; ?>
</div>
<script>
document.querySelectorAll('form input[name=keep]').forEach(function (r) {
    r.addEventListener('change', function () {
        r.form.querySelectorAll('input[name="gop[]"]').forEach(function (c) { c.checked = c.value !== r.value; });
    });
});
</script>

<?php
/** Khách hàng trùng. @var array $user */
$mgr = Perm::isManager();
try { $groups = Dedupe::groups(60); } catch (Throwable $e) { $groups = []; }
$nm = Users::names();
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="dash lr">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('users') ?></span>
            <div><h1>Khách hàng trùng</h1><p class="muted">CRM tìm khách nhập trùng (cùng số điện thoại, hoặc cùng tên mà không khác số). Chọn khách giữ lại, tick khách cần gộp rồi bấm Gộp: đơn hàng, cơ hội, phiếu thu, phiếu CSKH và bình luận chuyển sang khách giữ lại, ô còn trống được điền thêm, khách bị gộp vào Thùng rác (khôi phục được).</p></div></div>
    </section>
    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>
    <?php if (!$groups): ?>
        <section class="panel"><p class="muted" style="margin:0"><?= icon('check', 'ico sm') ?> Không có khách hàng trùng. Dữ liệu khách đang sạch.</p></section>
    <?php endif; ?>
    <?php foreach ($groups as $gi => $g): ?>
        <section class="panel">
            <?= ph('users', $g['why'], '<span class="pill gold">' . count($g['rows']) . ' khách</span>') ?>
            <form method="post" action="<?= e(url('khach-trung-gop')) ?>" onsubmit="return confirm('Gộp các khách đã tick vào khách giữ lại?')">
                <?= csrf_field() ?>
                <div class="tbl-wrap"><table class="tbl rec-tbl">
                    <thead><tr><?php if ($mgr): ?><th>Giữ lại</th><th>Gộp</th><?php endif; ?><th>Khách hàng</th><th>Điện thoại</th><th>Tỉnh</th><th>Phụ trách</th><th class="num">Đơn</th><th class="num">Doanh số</th><th>Tạo ngày</th></tr></thead>
                    <tbody><?php foreach ($g['rows'] as $i => $c): ?>
                        <tr><?php if ($mgr): ?><td><input type="radio" name="keep" value="<?= (int) $c['id'] ?>" <?= $i === 0 ? 'checked' : '' ?> aria-label="Giữ lại"></td>
                            <td><input type="checkbox" name="gop[]" value="<?= (int) $c['id'] ?>" <?= $i > 0 ? 'checked' : '' ?> aria-label="Gộp"></td><?php endif; ?>
                            <td><a class="gold" href="<?= e(url('ql', ['e' => 'customers', 'id' => $c['id']])) ?>"><?= e($c['name']) ?></a><?= $c['status'] && $c['status'] !== 'Đang hoạt động' ? ' <small class="muted">(' . e($c['status']) . ')</small>' : '' ?></td>
                            <td><?= e((string) $c['phone']) ?></td><td><?= e((string) $c['province']) ?></td><td><?= e($nm[$c['owner']] ?? '') ?></td>
                            <td class="num"><?= num((int) $c['orders']) ?></td><td class="num"><?= e(RevLock::money(vnd((float) $c['revenue']))) ?></td><td><?= e(date('d/m/Y', strtotime((string) $c['created_at']))) ?></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
                <?php if ($mgr): ?><div class="c360-btns" style="margin-top:10px"><button class="btn-gold sm" type="submit"><?= icon('check', 'ico xs') ?> Gộp vào khách giữ lại</button><span class="muted" style="font-size:12px">Gợi ý giữ khách có nhiều đơn nhất (dòng đầu).</span></div><?php endif; ?>
            </form>
        </section>
    <?php endforeach; ?>
    <?php if ($groups && !$mgr): ?><p class="muted">Chỉ quản lý / quản trị gộp được khách trùng.</p><?php endif; ?>
</div>
<script>
document.querySelectorAll('form input[name=keep]').forEach(function (r) {
    r.addEventListener('change', function () { // khách giữ lại không tự gộp vào chính nó; các khách còn lại được tick
        r.form.querySelectorAll('input[name="gop[]"]').forEach(function (c) { c.checked = c.value !== r.value; });
    });
});
</script>

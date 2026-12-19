<?php
/** Sản phẩm trùng mã. @var array $user */
$mgr = Perm::isManager();
try { $groups = ProductDedupe::groups(60); } catch (Throwable $e) { $groups = []; }
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="dash lr">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('package') ?></span>
            <div><h1>Sản phẩm trùng mã</h1><p class="muted">CRM tìm các sản phẩm có Mã SKU, SKU TikTok hoặc SKU Shopee trùng nhau (đơn sàn, tồn kho, giá vốn sẽ khớp nhầm). Chọn sản phẩm giữ lại, tick sản phẩm cần gộp rồi bấm Gộp: phiếu nhập / xuất kho, dòng hàng trên đơn bán và đơn mua, quà khuyến mãi, dự án, booking KOL, bình luận chuyển sang sản phẩm giữ lại, ô còn trống (giá, ảnh, SKU sàn...) được điền thêm, sản phẩm bị gộp vào Thùng rác (khôi phục được).</p></div></div>
    </section>
    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>
    <?php if (!$groups): ?>
        <section class="panel"><p class="muted" style="margin:0"><?= icon('check', 'ico sm') ?> Không có sản phẩm trùng mã. Danh mục SKU đang sạch.</p></section>
    <?php endif; ?>
    <?php foreach ($groups as $g): ?>
        <section class="panel">
            <?= ph('package', 'Trùng mã ' . implode(' / ', array_slice($g['codes'], 0, 4)), '<span class="pill gold">' . count($g['rows']) . ' sản phẩm</span>') ?>
            <form method="post" action="<?= e(url('sp-trung-gop')) ?>" onsubmit="return confirm('Gộp các sản phẩm đã tick vào sản phẩm giữ lại?')">
                <?= csrf_field() ?>
                <div class="tbl-wrap"><table class="tbl rec-tbl">
                    <thead><tr><?php if ($mgr): ?><th>Giữ lại</th><th>Gộp</th><?php endif; ?><th>Mã SKU</th><th>Tên</th><th>SKU TikTok</th><th>SKU Shopee</th><th>Trạng thái</th><th class="num">Giá bán</th><th class="num">Tồn</th><th class="num">Đơn có hàng này</th></tr></thead>
                    <tbody><?php foreach ($g['rows'] as $i => $p): ?>
                        <tr><?php if ($mgr): ?><td><input type="radio" name="keep" value="<?= (int) $p['id'] ?>" <?= $i === 0 ? 'checked' : '' ?> aria-label="Giữ lại"></td>
                            <td><input type="checkbox" name="gop[]" value="<?= (int) $p['id'] ?>" <?= $i > 0 ? 'checked' : '' ?> aria-label="Gộp"></td><?php endif; ?>
                            <td><a class="gold" href="<?= e(url('ql', ['e' => 'products', 'id' => $p['id']])) ?>"><?= e((string) $p['sku']) ?></a></td>
                            <td><?= e((string) $p['name']) ?></td><td><?= e((string) $p['tiktok_sku']) ?></td><td><?= e((string) $p['shopee_sku']) ?></td>
                            <td><?= e((string) $p['status']) ?></td><td class="num"><?= $p['price'] !== null ? e(vnd((float) $p['price'])) : '' ?></td>
                            <td class="num"><?= num((float) $p['moves']) ?></td><td class="num"><?= num((int) $p['lines']) ?></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
                <?php if ($mgr): ?><div class="c360-btns" style="margin-top:10px"><button class="btn-gold sm" type="submit"><?= icon('check', 'ico xs') ?> Gộp vào sản phẩm giữ lại</button><span class="muted" style="font-size:12px">Gợi ý giữ sản phẩm Đang bán có nhiều đơn nhất (dòng đầu). SKU sàn của sản phẩm bị gộp chỉ được giữ nếu sản phẩm giữ lại đang trống ô đó.</span></div><?php endif; ?>
            </form>
        </section>
    <?php endforeach; ?>
    <?php if ($groups && !$mgr): ?><p class="muted">Chỉ quản lý / quản trị gộp được sản phẩm trùng.</p><?php endif; ?>
</div>
<script>
document.querySelectorAll('form input[name=keep]').forEach(function (r) {
    r.addEventListener('change', function () {
        r.form.querySelectorAll('input[name="gop[]"]').forEach(function (c) { c.checked = c.value !== r.value; });
    });
});
</script>

<?php
/** Chuyển kho. @var array $user */
$whs = Records::ready() ? Records::options('warehouses') : [];
$from = (int) ($_GET['tu'] ?? 0);
$from = isset($whs[$from]) ? $from : (int) (array_key_first($whs) ?? 0);
$to = (int) ($_GET['den'] ?? 0);
$to = isset($whs[$to]) && $to !== $from ? $to : (int) (array_values(array_diff(array_keys($whs), [$from]))[0] ?? 0);
$mine = Records::ready() ? array_map('intval', array_column(Records::query('SELECT id FROM ka_warehouses WHERE manager = ?', [(string) $user['username']]), 'id')) : [];
$canWrite = $from && $to && (Perm::isManager() || in_array($from, $mine, true) || in_array($to, $mine, true));
try { $rows = $from ? StockTransfer::stock($from) : []; $hist = StockTransfer::history(); } catch (Throwable) { $rows = []; $hist = []; }
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="dash lr">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('package') ?></span>
            <div><h1>Chuyển kho</h1><p class="muted">Chọn kho đi, kho nhận rồi nhập số lượng cần chuyển. CRM tạo phiếu xuất ở kho đi và phiếu nhập ở kho nhận (cùng chứng từ CK-…), tồn từng kho cập nhật ngay.</p></div></div>
        <form class="lr-filter" method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <input type="hidden" name="p" value="chuyen-kho">
            <label>Từ <select name="tu" onchange="this.form.submit()"><?php foreach ($whs as $id => $n): ?><option value="<?= (int) $id ?>" <?= $id === $from ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
            <span>→</span>
            <label>Sang <select name="den" onchange="this.form.submit()"><?php foreach ($whs as $id => $n): if ($id === $from) { continue; } ?><option value="<?= (int) $id ?>" <?= $id === $to ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
        </form>
    </section>
    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>
    <?php if (count($whs) < 2): ?>
        <section class="panel"><p class="muted">Cần ít nhất 2 kho để chuyển hàng. <a class="gold" href="<?= e(url('ql', ['e' => 'warehouses', 'new' => 1])) ?>">Thêm kho</a></p></section>
    <?php else: ?>
    <section class="panel">
        <?= ph('package', 'Hàng đang có ở ' . ($whs[$from] ?? ''), '<span class="pill">' . count($rows) . ' SKU</span>') ?>
        <?php if (!$rows): ?><p class="muted">Kho này chưa có hàng (theo phiếu nhập / xuất kho).</p><?php else: ?>
        <form method="post" action="<?= e(url('chuyen-kho-luu')) ?>" id="ckForm">
            <?= csrf_field() ?><input type="hidden" name="tu" value="<?= $from ?>"><input type="hidden" name="den" value="<?= $to ?>">
            <div class="tbl-wrap"><table class="tbl rec-tbl kk-tbl">
                <thead><tr><th>SKU</th><th>Sản phẩm</th><th class="num">Tồn ở kho đi</th><th class="num">Số lượng chuyển</th></tr></thead>
                <tbody><?php foreach ($rows as $r): ?>
                    <tr><td><?= e($r['sku']) ?></td><td><?= e($r['name']) ?></td><td class="num"><?= e(StockCount::n($r['stock'])) ?> <small class="muted"><?= e($r['unit']) ?></small></td>
                        <td class="num"><input class="kk-in" name="sl[<?= $r['id'] ?>]" inputmode="decimal" data-max="<?= e((string) $r['stock']) ?>" aria-label="Số lượng chuyển <?= e($r['sku']) ?>" <?= $canWrite ? '' : 'disabled' ?>></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
            <?php if ($canWrite): ?>
                <div class="kk-foot"><input name="ghi_chu" placeholder="Ghi chú (người giao, xe, lý do…)"><span class="muted" id="ckSum">Chưa nhập số lượng</span>
                    <button class="btn-gold" type="submit" onclick="return confirm(<?= e(json_encode('Chuyển các SKU đã nhập số lượng sang ' . ($whs[$to] ?? '') . '?', JSON_UNESCAPED_UNICODE)) ?>)"><?= icon('check', 'ico xs') ?> Chuyển sang <?= e($whs[$to] ?? '') ?></button></div>
            <?php else: ?>
                <p class="muted">Chỉ quản lý hoặc thủ kho của kho đi / kho nhận mới chuyển kho được.</p>
            <?php endif; ?>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if ($hist): $nm = Users::names(); ?>
        <section class="panel">
            <?= ph('clock', 'Các lần chuyển kho gần đây', '<a class="more" href="' . e(url('ql', ['e' => 'stock_moves', 'q' => 'CK-'])) . '">Xem phiếu</a>') ?>
            <ul class="list">
                <?php foreach ($hist as $h): ?>
                    <li><?= icon('package') ?><a class="t" href="<?= e(url('ql', ['e' => 'stock_moves', 'q' => $h['ref_doc']])) ?>"><?= e($h['ref_doc'] . ' · ' . ($h['src'] ?? '?') . ' → ' . ($h['dst'] ?? '?')) ?><br><small class="muted"><?= e($h['n'] . ' SKU · ' . StockCount::n((float) $h['q']) . ' sp · ' . ($nm[$h['who']] ?? $h['who']) . ' · ' . date('d/m H:i', strtotime((string) $h['at']))) ?></small></a></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
<script>
(() => {
    const f = document.getElementById('ckForm'); if (!f) return;
    f.addEventListener('input', () => {
        let n = 0, q = 0, over = 0;
        f.querySelectorAll('.kk-in').forEach(i => {
            const v = +i.value.trim().replace(/\./g, '').replace(',', '.');
            i.classList.toggle('over-stock', v > parseFloat(i.dataset.max));
            if (i.value.trim() !== '' && v > 0) { n++; q += v; if (v > parseFloat(i.dataset.max)) over++; }
        });
        const s = document.getElementById('ckSum');
        if (s) s.textContent = n ? n + ' SKU · ' + q.toLocaleString('vi-VN') + ' sản phẩm' + (over ? ' · ' + over + ' dòng vượt tồn' : '') : 'Chưa nhập số lượng';
    });
})();
</script>

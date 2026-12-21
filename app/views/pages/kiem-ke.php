<?php
/** Kiểm kê kho. @var array $user */
$whs = Records::ready() ? Records::options('warehouses') : [];
$wh = (int) ($_GET['kho'] ?? 0);
$wh = isset($whs[$wh]) ? $wh : 0;
$mgr = Perm::isManager();
$canWrite = $mgr || ($wh && Records::query('SELECT 1 FROM ka_warehouses WHERE id = ? AND manager = ?', [$wh, (string) $user['username']]));
try { $rows = StockCount::rows($wh ?: null); $hist = StockCount::history(); } catch (Throwable $e) { $rows = []; $hist = []; }
$q = trim((string) ($_GET['q'] ?? ''));
if ($q !== '') {
    $rows = array_values(array_filter($rows, static fn ($r) => mb_stripos($r['sku'] . ' ' . $r['name'], $q) !== false));
}
$wn = $wh ? $whs[$wh] : 'Tất cả kho';
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="dash lr">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('package') ?></span>
            <div><h1>Kiểm kê kho</h1><p class="muted">Đếm hàng thực tế rồi nhập vào cột "Đếm thực tế". CRM so với tồn trên hệ thống và tự tạo phiếu "Điều chỉnh" cho phần chênh lệch (ghi chứng từ "Kiểm kê ngày…"). Ô bỏ trống = không đếm SKU đó.</p></div></div>
        <form class="lr-filter" method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <input type="hidden" name="p" value="kiem-ke">
            <select name="kho" onchange="this.form.submit()"><option value="0"><?= $whs ? 'Tất cả kho (tổng)' : 'Chưa tạo kho nào' ?></option><?php foreach ($whs as $id => $n): ?><option value="<?= (int) $id ?>" <?= $wh === (int) $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
            <input name="q" value="<?= e($q) ?>" placeholder="Tìm SKU / tên">
            <button class="btn-ghost sm" type="submit"><?= icon('search', 'ico xs') ?> Lọc</button>
        </form>
    </section>
    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>
    <?php if ($whs && !$wh): ?><p class="muted" style="margin:0">Đang xem tổng mọi kho. Nên chọn từng kho để kiểm kê đúng nơi đếm.</p><?php endif; ?>
    <section class="panel">
        <?= ph('package', 'Phiếu kiểm kê · ' . $wn . ' · ' . date('d/m/Y'), '<span class="pill">' . count($rows) . ' SKU</span> <a class="more" href="' . e(url('kiem-ke-in', array_filter(['kho' => $wh ?: null]))) . '" target="_blank" rel="noopener" title="In phiếu đếm ra giấy (đếm mù: ẩn tồn hệ thống)">' . icon('file', 'ico xs') . ' In phiếu đếm</a>') ?>
        <?php if (!$rows): ?><p class="muted">Chưa có sản phẩm nào.</p><?php else: ?>
        <form method="post" action="<?= e(url('kiem-ke-luu')) ?>" id="kkForm">
            <?= csrf_field() ?><input type="hidden" name="kho" value="<?= $wh ?>">
            <div class="tbl-wrap"><table class="tbl rec-tbl kk-tbl">
                <thead><tr><th>SKU</th><th>Sản phẩm</th><th class="num">Tồn hệ thống</th><th class="num">Đếm thực tế</th><th class="num">Chênh lệch</th></tr></thead>
                <tbody><?php foreach ($rows as $r): ?>
                    <tr data-sys="<?= e((string) $r['system']) ?>"><td><?= e($r['sku']) ?></td><td><?= e($r['name']) ?></td><td class="num"><?= e(StockCount::n($r['system'])) ?> <small class="muted"><?= e($r['unit']) ?></small></td>
                        <td class="num"><input class="kk-in" name="dem[<?= $r['id'] ?>]" inputmode="decimal" aria-label="Đếm thực tế <?= e($r['sku']) ?>" <?= $canWrite ? '' : 'disabled' ?>></td><td class="num kk-diff">—</td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
            <?php if ($canWrite): ?>
                <div class="kk-foot"><input name="ghi_chu" placeholder="Ghi chú (người đếm, lý do lệch…)"><span class="muted" id="kkSum">Chưa nhập số đếm</span>
                    <button class="btn-gold" type="submit" onclick="return confirm('Tạo phiếu điều chỉnh cho các SKU bị lệch?')"><?= icon('check', 'ico xs') ?> Ghi kết quả kiểm kê</button></div>
            <?php else: ?>
                <p class="muted">Chỉ quản lý hoặc thủ kho của kho được chọn mới ghi kết quả kiểm kê.</p>
            <?php endif; ?>
        </form>
        <?php endif; ?>
    </section>
    <?php if ($hist): $nm = Users::names(); ?>
        <section class="panel">
            <?= ph('clock', 'Các lần kiểm kê gần đây', '<a class="more" href="' . e(url('ql', ['e' => 'stock_moves', 'kind' => 'Điều chỉnh'])) . '">Phiếu điều chỉnh</a>') ?>
            <ul class="list">
                <?php foreach ($hist as $h): ?>
                    <li><?= icon('package') ?><span class="t"><?= e($h['ref_doc'] . ' · ' . ($h['wh'] ?: 'Tất cả kho')) ?><br><small class="muted"><?= e($h['n'] . ' SKU lệch · thực tế ' . ((float) $h['net'] >= 0 ? 'dư ' : 'thiếu ') . StockCount::n(abs((float) $h['net'])) . ($mgr && (float) $h['val'] != 0 ? ' · ' . vnd((float) $h['val']) : '') . ' · ' . ($nm[$h['who']] ?? $h['who'])) ?></small></span></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>
</div>
<script>
(() => {
    const f = document.getElementById('kkForm'); if (!f) return;
    const fmt = n => (Math.round(n * 1000) / 1000).toLocaleString('vi-VN');
    const upd = () => {
        let n = 0, up = 0, down = 0;
        f.querySelectorAll('tbody tr').forEach(tr => {
            const inp = tr.querySelector('.kk-in'), cell = tr.querySelector('.kk-diff');
            const v = inp.value.trim().replace(/\./g, '').replace(',', '.');
            if (v === '' || isNaN(+v)) { cell.textContent = '—'; cell.className = 'num kk-diff'; return; }
            const d = +v - parseFloat(tr.dataset.sys); n++;
            cell.textContent = d === 0 ? 'Khớp' : (d > 0 ? '+' : '') + fmt(d);
            cell.className = 'num kk-diff ' + (d === 0 ? 'ok' : d > 0 ? 'up' : 'down');
            if (d > 0) up += d; else down -= d;
        });
        const s = document.getElementById('kkSum');
        if (s) s.textContent = n ? 'Đã đếm ' + n + ' SKU · dư ' + fmt(up) + ' · thiếu ' + fmt(down) : 'Chưa nhập số đếm';
    };
    f.addEventListener('input', upd);
})();
</script>

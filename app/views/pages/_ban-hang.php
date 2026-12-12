<?php
/**
 * Tổng quan: bảng bán hàng trực tiếp (kiểu màn hình bán hàng). Số thật từ đơn sàn (Metrics::live), Shopee chưa nối => "Chờ kết nối".
 * Lọc: ?bh_pf=tiktok|shopee, ?bh_shop=tiktok:ID, ?bh_brand=..., ?bh_date=Y-m-d.
 */
$valid = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$bhDate = (string) ($_GET['bh_date'] ?? '');
$bhDate = $valid($bhDate) && $bhDate <= date('Y-m-d') ? $bhDate : date('Y-m-d');
$bhPf = in_array($_GET['bh_pf'] ?? '', ['tiktok', 'shopee'], true) ? (string) $_GET['bh_pf'] : '';
$bhShop = preg_match('/^(tiktok|shopee):[\w-]+$/', (string) ($_GET['bh_shop'] ?? '')) ? (string) $_GET['bh_shop'] : '';
$bhBrand = mb_substr(trim((string) ($_GET['bh_brand'] ?? '')), 0, 80);
$lv = Metrics::live($bhDate, $bhPf, $bhShop, $bhBrand);
$brands = [];
try {
    $brands = array_column(Records::query("SELECT DISTINCT brand FROM ka_products WHERE brand IS NOT NULL AND brand <> '' ORDER BY brand"), 'brand');
} catch (Throwable) {
}
$vnd = static fn (float $v): string => num(round($v));
$chg = static function (float $a, float $b): string {
    if ($b <= 0) {
        return $a > 0 ? '<span class="bh-chg up">mới</span>' : '<span class="bh-chg">—</span>';
    }
    $p = ($a - $b) / $b * 100;
    return '<span class="bh-chg ' . ($p >= 0 ? 'up' : 'down') . '">' . ($p >= 0 ? '▲ ' : '▼ ') . num(abs($p), abs($p) < 10 ? 1 : 0) . '%</span>';
};
$isToday = $lv['isToday'];
$prevWord = $isToday ? 'Hôm qua cùng giờ' : 'Ngày trước';
$T = $lv['today']; $Y = $lv['ysame'];
$nowH = $isToday ? (int) date('G') : 23;
$cum = []; $run = 0.0;
foreach ($lv['hourT'] as $h => $v) { $run += $v; $cum[] = $h <= $nowH ? $run : null; }
$hours = array_map(static fn ($h) => sprintf('%02d:00', $h), range(0, 23));
$dLabels = array_map(static fn ($d) => date('d/m', strtotime($d)), array_keys($lv['days']));
$keep = static fn (array $over): string => url('tong-quan', array_filter(['bh_date' => $bhDate !== date('Y-m-d') ? $bhDate : '', 'bh_pf' => $bhPf, 'bh_shop' => $bhShop, 'bh_brand' => $bhBrand] + $over, static fn ($v) => $v !== ''));
$colors = ['#f2c351', '#2f80ff', '#46d35a', '#b06bff', '#ff7a59', '#35d0c8'];
$rank = array_values($lv['shopRank']);
?>
<section class="bh" id="ban-hang">
    <form class="bh-top" method="get" action="/">
        <input type="hidden" name="p" value="tong-quan">
        <select name="bh_pf" onchange="this.form.submit()" aria-label="Sàn">
            <option value="">Tất cả sàn</option>
            <?php foreach ($lv['channels'] as $ck => $c): ?>
                <option value="<?= e($ck) ?>" <?= $bhPf === $ck ? 'selected' : '' ?>><?= e($c['name']) ?><?= $c['connected'] ? '' : ' (chờ kết nối)' ?></option>
            <?php endforeach; ?>
        </select>
        <select name="bh_shop" onchange="this.form.submit()" aria-label="Gian hàng">
            <option value="">Tất cả gian hàng</option>
            <?php foreach ($lv['shops'] as $k => $sh): if ($bhPf !== '' && $sh['channel'] !== $bhPf) { continue; } ?>
                <option value="<?= e($k) ?>" <?= $bhShop === $k ? 'selected' : '' ?>><?= e($sh['label'] . ' · ' . $sh['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="bh_brand" onchange="this.form.submit()" aria-label="Thương hiệu">
            <option value="">Tất cả thương hiệu</option>
            <?php foreach ($brands as $b): ?><option value="<?= e($b) ?>" <?= $bhBrand === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?>
        </select>
        <input type="date" name="bh_date" value="<?= e($bhDate) ?>" max="<?= e(date('Y-m-d')) ?>" onchange="this.form.submit()" aria-label="Ngày">
        <span class="bh-upd">Cập nhật <?= $lv['updated'] ? e(date('H:i:s d/m/Y', $lv['updated'])) : '—' ?> · tự lấy đơn mỗi 10 phút</span>
        <a class="btn-ghost sm" href="<?= e($keep([])) ?>#ban-hang"><?= icon('refresh', 'ico sm') ?> Tải lại</a>
    </form>

    <div class="bh-grid">
        <!-- Trái: xếp hạng cửa hàng -->
        <div class="panel bh-col bh-shops" data-tabs>
            <header class="bh-head"><h3><?= icon('store', 'ico sm') ?> Xếp hạng cửa hàng</h3>
                <nav class="bh-tabs"><button type="button" class="on" data-tab="rev">Doanh thu</button><button type="button" data-tab="ord">Số đơn</button></nav></header>
            <?php foreach (['rev' => ['rev', 'rev_p', 'VND'], 'ord' => ['orders', 'orders_p', 'ĐƠN']] as $tab => [$k, $kp, $unit]):
                $tot = array_sum(array_column($rank, $k));
                $seg = [];
                foreach ($rank as $i => $r) { if ($r[$k] > 0) { $seg[] = [$r['label'] . ' ' . $r['name'], $r[$k], $colors[$i % count($colors)]]; } }
                $topName = $rank && $rank[0][$k] > 0 ? $rank[0]['label'] . ' ' . $rank[0]['name'] : ''; ?>
                <div class="bh-pane" data-pane="<?= $tab ?>"<?= $tab === 'ord' ? ' hidden' : '' ?>>
                    <div class="bh-donut"><?= chart_donut($seg ?: [['—', 1, '#2a3550']], $tab === 'rev' ? $vnd($tot) : num($tot), $unit, 190) ?></div>
                    <ol class="bh-rank">
                        <?php foreach ($rank as $i => $r): $share = $tot > 0 ? 100 * $r[$k] / $tot : 0; ?>
                            <li><span class="no">No.<?= $i + 1 ?></span><span class="nm"><i class="pf <?= e($r['channel']) ?>"></i><?= e($r['label'] . ' ' . $r['name']) ?></span>
                                <b><?= $tab === 'rev' ? $vnd($r[$k]) : num($r[$k]) ?></b><?= $chg((float) $r[$k], (float) $r[$kp]) ?>
                                <span class="bar"><i style="width:<?= round($share, 1) ?>%;background:<?= $colors[$i % count($colors)] ?>"></i></span></li>
                        <?php endforeach; ?>
                        <?php foreach ($lv['channels'] as $ck => $c): if ($c['connected']) { continue; } ?>
                            <li class="wait"><span class="no">—</span><span class="nm"><i class="pf <?= e($ck) ?>"></i><?= e($c['name']) ?></span><span class="muted">Chờ kết nối</span></li>
                        <?php endforeach; ?>
                        <?php if (!$rank): ?><li class="muted">Chưa có đơn trong ngày.</li><?php endif; ?>
                    </ol>
                </div>
            <?php endforeach; ?>
            <small class="muted">% so với <?= e(mb_strtolower($prevWord)) ?>.</small>
        </div>

        <!-- Giữa: số lớn + xu hướng -->
        <div class="bh-col bh-mid">
            <div class="panel bh-kpis">
                <div class="bh-big">
                    <small>Doanh thu <?= $isToday ? 'hôm nay' : date('d/m/Y', strtotime($bhDate)) ?> · VND</small>
                    <strong><?= $vnd($T['rev']) ?></strong>
                    <span><?= e($prevWord) ?> <?= $vnd($Y['rev']) ?> <?= $chg($T['rev'], $Y['rev']) ?></span>
                    <?php if ($isToday): ?><em class="muted">Cả ngày hôm qua <?= $vnd($lv['yfull']['rev']) ?></em><?php endif; ?>
                </div>
                <div class="bh-small">
                    <small>Tổng số đơn hàng</small><strong><?= num($T['orders']) ?></strong>
                    <span><?= e($prevWord) ?> <?= num($Y['orders']) ?> <?= $chg((float) $T['orders'], (float) $Y['orders']) ?></span>
                </div>
                <div class="bh-small">
                    <small>Doanh số sản phẩm</small><strong><?= num($T['units']) ?></strong>
                    <span><?= e($prevWord) ?> <?= num($Y['units']) ?> <?= $chg((float) $T['units'], (float) $Y['units']) ?></span>
                </div>
            </div>
            <div class="panel bh-chart" data-tabs>
                <nav class="bh-tabs wide"><button type="button" class="on" data-tab="hrev">Xu hướng bán hàng</button><button type="button" data-tab="hord">Xu hướng đơn hàng</button></nav>
                <div data-pane="hrev">
                    <div class="bh-legend"><i class="t"></i>Mỗi giờ <?= $isToday ? 'hôm nay' : 'ngày chọn' ?> <i class="y"></i>Mỗi giờ hôm trước <i class="l"></i>Luỹ kế <?= $isToday ? 'hôm nay' : 'ngày chọn' ?> (trục phải)</div>
                    <?= chart_combo($hours, [[$lv['hourT'], 'bt'], [$lv['hourY'], 'by']], $cum, ['fmtL' => static fn ($v) => money_short($v), 'ticks' => 7]) ?>
                </div>
                <div data-pane="hord" hidden>
                    <div class="bh-legend"><i class="t"></i>Đơn mỗi giờ <?= $isToday ? 'hôm nay' : 'ngày chọn' ?> <i class="y"></i>Đơn mỗi giờ hôm trước</div>
                    <?= chart_combo($hours, [[$lv['hourTo'], 'bt'], [$lv['hourYo'], 'by']], null, ['ticks' => 7]) ?>
                </div>
            </div>
            <div class="panel bh-chart">
                <h3 class="bh-sub">Xu hướng bán hàng 7 ngày qua</h3>
                <div class="bh-legend"><i class="t"></i>Tổng số đơn (trục trái) <i class="l"></i>Doanh thu (trục phải)</div>
                <?= chart_combo($dLabels, [[array_column($lv['days'], 'orders'), 'bt']], array_column($lv['days'], 'rev'), ['fmtR' => static fn ($v) => money_short($v), 'ticks' => 7]) ?>
            </div>
        </div>

        <!-- Phải: xếp hạng SKU -->
        <div class="panel bh-col bh-skus">
            <header class="bh-head"><h3><?= icon('package', 'ico sm') ?> Xếp hạng SKU theo doanh thu</h3><span class="muted"><?= num($lv['skuCount'] ?? 0) ?> SKU có bán</span></header>
            <ol class="bh-sku">
                <?php foreach ($lv['skuRank'] as $i => $r): ?>
                    <li<?= $i >= 10 ? ' class="more" hidden' : '' ?>>
                        <span class="no"><?= $i + 1 ?></span>
                        <?php if ($r['img'] !== ''): ?><img src="<?= e($r['img']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="noimg"><?= icon('package', 'ico sm') ?></span><?php endif; ?>
                        <span class="nm"><b><?= e($r['sku']) ?></b><small><?= e($r['label'] . ' ' . $r['shop']) ?></small><small class="pn"><?= e(mb_strimwidth($r['name'], 0, 48, '…')) ?></small></span>
                        <span class="v"><small>Đơn</small><b><?= num($r['orders']) ?></b><?= $chg((float) $r['orders'], (float) $r['orders_p']) ?></span>
                        <span class="v"><small>Doanh thu</small><b><?= e(money_short($r['rev'])) ?></b><?= $chg($r['rev'], $r['rev_p']) ?></span>
                        <span class="v"><small>SL</small><b><?= num($r['qty']) ?></b></span>
                    </li>
                <?php endforeach; ?>
                <?php if (!$lv['skuRank']): ?><li class="muted">Chưa có SKU bán trong ngày.</li><?php endif; ?>
            </ol>
            <?php if (count($lv['skuRank']) > 10): ?><button type="button" class="btn-ghost sm bh-more" onclick="this.previousElementSibling.querySelectorAll('li.more').forEach(function(l){l.hidden=false});this.remove()">Xem thêm 10 SKU</button><?php endif; ?>
        </div>
    </div>
</section>
<script>
document.querySelectorAll('#ban-hang [data-tabs]').forEach(function (box) {
    box.querySelectorAll('.bh-tabs button').forEach(function (b) {
        b.addEventListener('click', function () {
            box.querySelectorAll('.bh-tabs button').forEach(function (x) { x.classList.toggle('on', x === b); });
            box.querySelectorAll('[data-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== b.getAttribute('data-tab'); });
        });
    });
});
</script>

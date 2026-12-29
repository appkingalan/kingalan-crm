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
$vnd = static fn (float $v): string => RevLock::money(num(round($v)));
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
$keep = static fn (array $over): string => url('tong-quan', array_filter(['bh_date' => $bhDate !== date('Y-m-d') ? $bhDate : '', 'bh_pf' => $bhPf, 'bh_shop' => $bhShop, 'bh_brand' => $bhBrand] + $over, static fn ($v) => $v !== ''));
$pts = static fn (string $san, string $shop = ''): string => url('phan-tich-san', array_filter(['san' => $san, 'shop' => $shop, 'from' => $bhDate, 'to' => $bhDate])); // bấm vào sàn => trang phân tích cùng ngày
$colors = KA_COLORS;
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
                    <?= ka_chart('bh-donut-' . $tab, ['type' => 'doughnut',
                        'data' => ['labels' => $seg ? array_column($seg, 0) : ['Chưa có đơn'], 'datasets' => [['label' => $tab === 'rev' ? 'Doanh thu' : 'Số đơn', 'fmt' => $tab === 'rev' ? 'vnd' : 'num',
                            'data' => $seg ? array_column($seg, 1) : [1], 'backgroundColor' => $seg ? array_column($seg, 2) : ['#22304d'], 'borderColor' => '#0b1428', 'borderWidth' => 3, 'hoverOffset' => 6]]],
                        'center' => ['big' => $tab === 'rev' ? money_short($tot) : num($tot), 'small' => $tab === 'rev' ? 'Doanh thu' : 'Đơn hàng'],
                        'options' => ['plugins' => ['legend' => ['display' => false]]]], 210) ?>
                    <ol class="bh-rank">
                        <?php foreach ($rank as $i => $r): $share = $tot > 0 ? 100 * $r[$k] / $tot : 0; ?>
                            <li><span class="no">No.<?= $i + 1 ?></span><a class="nm" href="<?= e($pts($r['channel'], $r['id'])) ?>" title="Xem số liệu phân tích"><i class="pf <?= e($r['channel']) ?>"></i><?= e($r['label'] . ' ' . $r['name']) ?> <?= icon('chevron-right', 'ico xs') ?></a>
                                <b><?= $tab === 'rev' ? $vnd($r[$k]) : num($r[$k]) ?></b><?= $chg((float) $r[$k], (float) $r[$kp]) ?>
                                <span class="bar"><i style="width:<?= round($share, 1) ?>%;background:<?= $colors[$i % count($colors)] ?>"></i></span></li>
                        <?php endforeach; ?>
                        <?php foreach ($lv['channels'] as $ck => $c): if ($c['connected']) { continue; } ?>
                            <li class="wait"><span class="no">—</span><a class="nm" href="<?= e($pts($ck)) ?>"><i class="pf <?= e($ck) ?>"></i><?= e($c['name']) ?> <?= icon('chevron-right', 'ico xs') ?></a><span class="muted">Chờ kết nối</span></li>
                        <?php endforeach; ?>
                        <?php if (!$rank): ?><li class="muted">Chưa có đơn trong ngày.</li><?php endif; ?>
                    </ol>
                </div>
            <?php endforeach; ?>
            <small class="muted">Bấm vào sàn để xem số liệu phân tích. % so với <?= e(mb_strtolower($prevWord)) ?>.</small>
            <?php
            $aov = $T['orders'] > 0 ? $T['rev'] / $T['orders'] : 0.0; $aovY = $Y['orders'] > 0 ? $Y['rev'] / $Y['orders'] : 0.0;
            $upo = $T['orders'] > 0 ? $T['units'] / $T['orders'] : 0.0; $upoY = $Y['orders'] > 0 ? $Y['units'] / $Y['orders'] : 0.0;
            $hrs = $nowH + 1; $oph = $T['orders'] / $hrs; $ophY = $Y['orders'] / $hrs;
            $peak = $T['rev'] > 0 ? array_search(max($lv['hourT']), $lv['hourT'], true) : null;
            ?>
            <div class="bh-stats">
                <h4><?= icon('chart', 'ico sm') ?> Chỉ số đơn hàng</h4>
                <div><small>Giá trị TB / đơn</small><b><?= $vnd($aov) ?></b><?= $chg($aov, $aovY) ?></div>
                <div><small>Sản phẩm / đơn</small><b><?= number_format($upo, 1, ',', '.') ?></b><?= $chg($upo, $upoY) ?></div>
                <div><small>Đơn / giờ</small><b><?= number_format($oph, 1, ',', '.') ?></b><?= $chg($oph, $ophY) ?></div>
                <div><small>Giờ bán chạy nhất</small><b><?= $peak === null ? '—' : sprintf('%02dh', $peak) ?></b><?php if ($peak !== null): ?><span class="muted"><?= e(money_short($lv['hourT'][$peak])) ?></span><?php endif; ?></div>
            </div>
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
            <?php
            $dayKeys = array_keys($lv['days']);
            $dayView = static function (int $n) use ($lv, $dayKeys): array {
                $keys = array_slice($dayKeys, -$n);
                $rows = array_map(static fn ($k) => $lv['days'][$k], $keys);
                return ['labels' => array_map(static fn ($d) => date('d/m', strtotime($d)), $keys), 'note' => $n . ' ngày đến ' . date('d/m', strtotime(end($keys))) . ': ' . money_short(array_sum(array_column($rows, 'rev'))) . ' · ' . num(array_sum(array_column($rows, 'orders'))) . ' đơn',
                    'datasets' => [
                        ['type' => 'bar', 'label' => 'Doanh thu', 'fmt' => 'vnd', 'yAxisID' => 'y', 'data' => array_map(static fn ($r) => round($r['rev']), $rows), 'backgroundColor' => 'rgba(242,195,81,.85)', 'hoverBackgroundColor' => '#ffd76a', 'maxBarThickness' => 26, 'order' => 2],
                        ['type' => 'line', 'label' => 'Số đơn', 'fmt' => 'num', 'yAxisID' => 'y1', 'data' => array_column($rows, 'orders'), 'borderColor' => '#3ecf8e', 'backgroundColor' => '#3ecf8e', 'borderWidth' => 2.5, 'pointRadius' => $n <= 7 ? 3 : 0, 'order' => 1],
                        ['type' => 'line', 'label' => 'Sản phẩm bán ra', 'fmt' => 'num', 'yAxisID' => 'y1', 'data' => array_column($rows, 'units'), 'borderColor' => '#b06bff', 'backgroundColor' => '#b06bff', 'borderWidth' => 2, 'borderDash' => [5, 4], 'hidden' => true, 'order' => 1],
                    ]];
            };
            $tToday = static fn (array $a): array => array_map(static fn ($h, $v) => $h <= $nowH ? $v : null, array_keys($a), $a);
            $hourView = ['labels' => array_map(static fn ($h) => sprintf('%02dh', $h), range(0, 23)),
                'note' => ($isToday ? 'Hôm nay đến ' . date('H:i') : date('d/m/Y', strtotime($bhDate))) . ': ' . money_short($T['rev']) . ' · ' . num($T['orders']) . ' đơn',
                'datasets' => [
                    ['type' => 'bar', 'label' => $isToday ? 'Doanh thu hôm nay' : 'Doanh thu ngày chọn', 'fmt' => 'vnd', 'yAxisID' => 'y', 'data' => $tToday(array_map('round', $lv['hourT'])), 'backgroundColor' => 'rgba(242,195,81,.9)', 'hoverBackgroundColor' => '#ffd76a', 'maxBarThickness' => 14, 'order' => 3],
                    ['type' => 'bar', 'label' => 'Doanh thu hôm trước', 'fmt' => 'vnd', 'yAxisID' => 'y', 'data' => array_map('round', $lv['hourY']), 'backgroundColor' => 'rgba(76,141,255,.55)', 'hoverBackgroundColor' => 'rgba(76,141,255,.85)', 'maxBarThickness' => 14, 'order' => 4],
                    ['type' => 'line', 'label' => $isToday ? 'Đơn hôm nay' : 'Đơn ngày chọn', 'fmt' => 'num', 'yAxisID' => 'y1', 'data' => $tToday($lv['hourTo']), 'borderColor' => '#3ecf8e', 'backgroundColor' => '#3ecf8e', 'borderWidth' => 2.5, 'order' => 1],
                    ['type' => 'line', 'label' => 'Đơn hôm trước', 'fmt' => 'num', 'yAxisID' => 'y1', 'data' => $lv['hourYo'], 'borderColor' => 'rgba(62,207,142,.45)', 'backgroundColor' => 'rgba(62,207,142,.45)', 'borderWidth' => 2, 'borderDash' => [5, 4], 'order' => 2],
                    ['type' => 'line', 'label' => 'Luỹ kế doanh thu', 'fmt' => 'vnd', 'yAxisID' => 'y2', 'data' => array_map(static fn ($v) => $v === null ? null : round($v), $cum), 'borderColor' => '#ffffff', 'backgroundColor' => '#ffffff', 'borderWidth' => 2, 'hidden' => true, 'order' => 0],
                ]];
            ?>
            <div class="panel bh-chart">
                <header class="bh-head">
                    <h3><?= icon('chart', 'ico sm') ?> Xu hướng bán hàng &amp; đơn hàng</h3>
                    <nav class="bh-tabs">
                        <button type="button" class="on" data-kc-view="bh-trend:hour">Theo giờ</button>
                        <button type="button" data-kc-view="bh-trend:d7">7 ngày</button>
                        <button type="button" data-kc-view="bh-trend:d30">30 ngày</button>
                    </nav>
                </header>
                <p class="bh-note"><span data-kc-note="bh-trend"><?= e($hourView['note']) ?></span> · <span class="muted">Bấm vào chú thích để bật / tắt từng đường, rê chuột để xem số.</span></p>
                <?= ka_chart('bh-trend', ['type' => 'bar', 'views' => ['hour' => $hourView, 'd7' => $dayView(7), 'd30' => $dayView(30)],
                    'options' => ['scales' => [
                        'x' => ['ticks' => ['autoSkip' => true]],
                        'y' => ['position' => 'left', 'beginAtZero' => true, 'fmt' => 'vnd', 'title' => ['text' => 'Doanh thu (đ)']],
                        'y1' => ['position' => 'right', 'beginAtZero' => true, 'fmt' => 'num', 'grid' => ['display' => false], 'title' => ['text' => 'Số đơn'], 'ticks' => ['precision' => 0]],
                        'y2' => ['position' => 'right', 'beginAtZero' => true, 'fmt' => 'vnd', 'display' => 'auto', 'grid' => ['display' => false], 'title' => ['text' => 'Luỹ kế']],
                    ]]], 340) ?>
            </div>
        </div>

        <!-- Phải: xếp hạng SKU -->
        <div class="panel bh-col bh-skus">
            <header class="bh-head"><h3><?= icon('package', 'ico sm') ?> Xếp hạng SKU theo doanh thu</h3><span class="muted"><?= num($lv['skuCount'] ?? 0) ?> SKU có bán</span></header>
            <ol class="bh-sku">
                <?php foreach ($lv['skuRank'] as $i => $r): ?>
                    <li>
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

<?php
/**
 * Khung phân tích video TikTok, dùng chung cho trang Phân tích video và Dashboard CEO.
 * @var array $vr VideoReport::report() @var callable $vLink @var bool $vHome đang ở Dashboard CEO
 */
$vMoney = static fn (float $v): string => num(round($v)) . 'đ';
$vDay = static fn (string $x): string => date('d/m', strtotime($x));
$vChg = static function (float $a, ?float $b): string {
    if ($b === null || $b <= 0) {
        return '';
    }
    $p = 100 * ($a - $b) / $b;
    return '<span class="bh-chg ' . ($p >= 0 ? 'up' : 'down') . '">' . ($p >= 0 ? '▲ ' : '▼ ') . num(abs($p), 1) . '% so với kỳ trước</span>';
};
$vC = $vr['cur']; $vP = $vr['prev']; $vS = $vr['sum'];
$vActs = VideoReport::actions($vr);
$vIns = VideoReport::insights($vr);
$vAdNote = $vr['ads'] ? '' : ($vr['adsError'] !== '' ? 'chưa lấy được số quảng cáo' : 'chưa kết nối quảng cáo');
?>
<section class="panel tta-panel vrp" id="phan-tich-video">
    <header class="pts-h">
        <div><h2><?= icon('video', 'ico gold') ?> Phân tích video TikTok</h2>
            <small class="muted">Từ <?= e(date('d/m/Y', strtotime($vr['from']))) ?> đến <?= e(date('d/m/Y', strtotime($vr['to']))) ?> (ngày cuối TikTok đã chốt số) <?= data_tag(true) ?></small></div>
        <?php if ($vHome): ?><a class="btn-ghost sm" href="<?= e($vLink([])) ?>">Mở bảng video <?= icon('chevron-right', 'ico sm') ?></a><?php endif; ?>
    </header>
    <div class="pts-cards">
        <div class="pts-card off"><span>GMV từ video</span><strong><?= $vMoney($vC['gmv']) ?></strong><?= $vChg($vC['gmv'], $vP['gmv'] ?? null) ?></div>
        <div class="pts-card off"><span>Đơn SKU qua video</span><strong><?= num($vC['orders']) ?></strong><?= $vChg((float) $vC['orders'], isset($vP['orders']) ? (float) $vP['orders'] : null) ?></div>
        <div class="pts-card off"><span>Video có đơn</span><strong><?= num($vS['selling']) ?></strong><small class="muted"><?= num($vS['units']) ?> món bán ra</small></div>
        <div class="pts-card off"><span>Chi quảng cáo cho video</span><strong><?= $vr['ads'] ? $vMoney($vS['cost']) : '—' ?></strong><small class="muted"><?= e($vAdNote ?: num($vS['ad_orders']) . ' đơn từ quảng cáo') ?></small></div>
        <div class="pts-card off"><span>ROAS chung</span><strong><?= $vr['roas'] !== null ? num($vr['roas'], 2) : '—' ?></strong><small class="muted">doanh thu quảng cáo / tiền chi</small></div>
        <div class="pts-card off"><span>Tỷ lệ hoàn huỷ</span><strong><?= $vr['loss'] !== null ? num($vr['loss'], 1) . '%' : '—' ?></strong><small class="muted"><?= $vr['loss'] !== null ? num($vS['lost_units']) . ' / ' . num($vS['aff_units']) . ' món bán qua KOC' : 'chưa có đơn KOC' ?></small></div>
    </div>
    <h3 class="vrp-h">GMV từ video theo ngày</h3>
    <?php $vN = count($vr['days']); ?>
    <?= ka_chart('vrp-days', ['type' => 'bar', 'data' => ['labels' => array_map($vDay, array_keys($vr['days'])), 'datasets' => [
        ['label' => 'GMV từ video', 'fmt' => 'vnd', 'data' => array_map('round', array_values($vr['days'])), 'backgroundColor' => '#f2c351', 'maxBarThickness' => $vN > 10 ? 18 : 40],
    ]], 'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['grid' => ['display' => false], 'ticks' => ['autoSkip' => true, 'maxRotation' => 0]],
        'y' => ['beginAtZero' => true, 'fmt' => 'vnd', 'ticks' => ['maxTicksLimit' => 6]]]]], 260) ?>
    <div class="vrp-two">
        <div>
            <h3 class="vrp-h"><?= icon('flag', 'ico sm gold') ?> Đề xuất hành động</h3>
            <p class="bh-note">Bấm vào đề xuất để <?= $vHome ? 'mở bảng video đã lọc' : 'lọc bảng video bên dưới' ?>.</p>
            <div class="vrp-acts">
                <?php foreach ($vActs as [$k, $tone, $title, $why]): ?>
                    <a class="vrp-act <?= $tone ?>" href="<?= e($vLink(['ky' => $vr['win'], 'loc' => $k])) ?>#bang-video">
                        <?= icon(['bad' => 'x', 'warn' => 'flag', 'ok' => 'check', 'info' => 'bulb'][$tone], 'ico') ?>
                        <span><b><?= e($title) ?></b><small><?= e($why) ?></small><em>Xem trong bảng</em></span>
                    </a>
                <?php endforeach; ?>
                <?php if (!$vActs): ?><p class="muted">Kỳ này chưa có video nào cần xử lý.</p><?php endif; ?>
            </div>
        </div>
        <div>
            <h3 class="vrp-h"><?= icon('bulb', 'ico sm gold') ?> Nhận xét</h3>
            <ul class="vrp-ins"><?php foreach ($vIns as $i): ?><li><?= e($i) ?></li><?php endforeach; ?><?php if (!$vIns): ?><li class="muted">Chưa có doanh số video trong kỳ này.</li><?php endif; ?></ul>
            <?php if ($vr['creators']): ?>
            <h3 class="vrp-h"><?= icon('star', 'ico sm gold') ?> Kênh bán tốt nhất qua video</h3>
            <ol class="vrp-top">
                <?php foreach (array_slice($vr['creators'], 0, 6) as $c): ?>
                    <li><a href="<?= e($vLink(['ky' => $vr['win'], 'q' => $c['name']])) ?>#bang-video">@<?= e($c['name']) ?></a><b><?= $vMoney($c['gmv']) ?></b>
                        <small><?= num($c['n']) ?> video · <?= num($c['units']) ?> món<?= $c['cost'] > 0 ? ' · ROAS ' . num($c['ad_rev'] / $c['cost'], 2) : '' ?><?= $c['aff_units'] >= VideoReport::MIN_UNITS ? ' · hoàn huỷ ' . num(100 * $c['lost_units'] / $c['aff_units'], 1) . '%' : '' ?></small></li>
                <?php endforeach; ?>
            </ol>
            <?php endif; ?>
        </div>
    </div>
</section>

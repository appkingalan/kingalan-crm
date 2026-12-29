<?php
/**
 * Lợi nhuận & mục tiêu: khoảng cách tới mục tiêu tháng, lãi từng sàn, chỗ rò tiền, lãi từng SKU, cỡ đơn, lý do huỷ.
 * @var int $n @var string $ym @var ?array $r @var ?array $g @var ?array $cr @var ?string $error
 */
$vnd = static fn (float $v): string => ($v < 0 ? '−' : '') . num(round(abs($v))) . 'đ';
$pct = static fn (float $a, float $b, int $d = 1): string => $b > 0 ? num(100 * $a / $b, $d) . '%' : '—';
$d = static fn (string $x): string => date('d/m/Y', strtotime($x));
$mLabel = date('m/Y', strtotime($ym . '-01'));
$link = static fn (array $o = []): string => url('loi-nhuan', $o + ['ky' => $n, 'thang' => $ym]);
$months = array_unique([date('Y-m'), date('Y-m', strtotime('first day of next month')), $ym]);
$by = ['BUYER' => 'Khách huỷ', 'SELLER' => 'Shop huỷ', 'SYSTEM' => 'Sàn tự huỷ', 'OPS' => 'Sàn huỷ', 'OPERATOR' => 'Sàn huỷ'];
?>
<div class="dash tta pfr">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('target') ?></span>
            <div><h1>Lợi nhuận <span>&amp; mục tiêu</span></h1><p>Còn cách mục tiêu bao xa, tiền đang rò ở đâu, nên làm gì trước. Tính lại mỗi lần đồng bộ sàn.</p></div>
        </div>
    </header>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

    <?php if ($g): $has = $g['target'] > 0; $mg = $r['margin'] ?? null; ?>
    <section class="panel tta-panel" id="muc-tieu">
        <?= ph('target', 'Mục tiêu tháng ' . $mLabel, data_tag(true)) ?>
        <nav class="tta-presets"><?php foreach ($months as $m): ?><a class="<?= $m === $ym ? 'on' : '' ?>" href="<?= e($link(['thang' => $m])) ?>">Tháng <?= date('m/Y', strtotime($m . '-01')) ?></a><?php endforeach; ?></nav>
        <div class="tta-kpis pfr-k">
            <div class="tta-kpi"><small>Mục tiêu khách trả, mọi kênh</small><strong><?= $has ? $vnd($g['target']) : 'Chưa đặt' ?></strong><em><?= $g['future'] ? 'tháng chưa bắt đầu' : 'đã đạt ' . $vnd($g['done']) . ($has ? ' (' . $pct($g['done'], $g['target']) . ')' : '') ?></em></div>
            <div class="tta-kpi"><small>Cần bán mỗi ngày</small><strong><?= $g['need'] === null ? '—' : $vnd($g['need']) ?></strong><em><?= num($g['left']) ?> ngày<?= $g['future'] ? '' : ' còn lại, cả hôm nay' ?></em></div>
            <div class="tta-kpi <?= $has ? ($g['rate'] < $g['need'] ? 'neg' : 'pos') : '' ?>"><small>Đang bán mỗi ngày</small><strong><?= $vnd($g['rate']) ?></strong><em>trung bình 7 ngày qua · 30 ngày: <?= $vnd($g['rate30']) ?></em></div>
            <div class="tta-kpi"><small>Cả tháng nếu giữ tốc độ này</small><strong><?= $vnd($g['project']) ?></strong><em><?= $has ? $pct($g['project'], $g['target'], 0) . ' mục tiêu' : 'chưa có mục tiêu để so' ?></em></div>
        </div>
        <?php if ($has && $g['rate'] > 0 && $g['need'] > 0): ?>
        <p class="pfr-say">
            <?php if ($g['need'] > $g['rate']): ?>Phải bán gấp <b><?= num($g['need'] / $g['rate'], 1) ?> lần</b> hiện nay.<?php else: ?>Tốc độ hiện nay đủ đạt mục tiêu.<?php endif; ?>
            Ngày bán cao nhất 30 ngày qua là <?= $d($g['best'][0]) ?>: <?= $vnd($g['best'][1]) ?><?= $g['best'][1] > 0 ? ', mục tiêu mỗi ngày bằng ' . $pct($g['need'], $g['best'][1], 0) . ' ngày đó' : '' ?>.
            <?php if ($mg !== null && $mg > 0): ?>Mỗi 100đ khách trả còn <?= num($mg * 100, 1) ?>đ trước quảng cáo, nên quảng cáo chỉ được tối đa <?= $vnd($g['target'] * $mg) ?> cho cả mục tiêu trước khi lỗ (ROI tính trên khách trả phải trên <?= num(1 / $mg, 1) ?>).<?php endif; ?>
        </p>
        <?php endif; ?>
        <?php if (array_sum($g['channels']) > 0): ?>
        <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Kênh</th><th class="num">Đang bán mỗi ngày</th><th class="num">Tỉ trọng</th><?php if ($has): ?><th class="num">Cần mỗi ngày nếu giữ tỉ trọng</th><?php endif; ?></tr></thead><tbody>
            <?php foreach ($g['channels'] as $c => $v): ?><tr><td><b><?= e($c) ?></b></td><td class="num"><?= $vnd($v) ?></td><td class="num"><?= $pct($v, array_sum($g['channels'])) ?></td><?php if ($has): ?><td class="num"><?= $vnd((float) $g['need'] * $v / array_sum($g['channels'])) ?></td><?php endif; ?></tr><?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
        <?php if (Perm::isAdmin()): ?>
        <form method="post" action="<?= e(url('bc-muc-tieu')) ?>" class="qr-target">
            <?= csrf_field() ?><input type="hidden" name="ym" value="<?= e($ym) ?>"><input type="hidden" name="back" value="loi-nhuan">
            <label for="pfr-t">Mục tiêu tháng <?= $mLabel ?></label>
            <input id="pfr-t" name="target" value="<?= $has ? e(number_format($g['target'], 0, ',', '.')) : '' ?>" placeholder="VD: 3.000.000.000" data-num inputmode="numeric">
            <button class="btn-gold sm">Lưu mục tiêu</button>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($r): $t = $r['t']; ?>
    <div class="pfr-ky">
        <nav class="tta-presets" aria-label="Kỳ tính"><?php foreach ([7, 14, 30] as $k): ?><a class="<?= $k === $n ? 'on' : '' ?>" href="<?= e($link(['ky' => $k])) ?>"><?= $k ?> ngày</a><?php endforeach; ?></nav>
        <span class="muted">Từ <?= $d($r['from']) ?> đến <?= $d($r['to']) ?></span>
    </div>
    <?php if ($r['notes']): ?><div class="alert warn"><?= implode('<br>', array_map('e', $r['notes'])) ?></div><?php endif; ?>
    <?php if (!$t): ?>
        <section class="panel"><p class="muted">Chưa có sàn nào kết nối nên chưa tính được lãi.</p></section>
    <?php else: ?>

    <section class="panel tta-panel" id="ro-tien">
        <?= ph('flag', 'Tiền đang rò ở đâu', data_tag(true), '(nhiều tiền xếp trước)') ?>
        <?php if (!$r['leaks']): ?><p class="muted">Chưa thấy khoản nào đáng kể trong kỳ này.</p><?php endif; ?>
        <ol class="pfr-leaks">
            <?php foreach ($r['leaks'] as $x): ?>
            <li><div><b><?= e($x['title']) ?></b><p><?= e($x['how']) ?></p><p class="do"><?= e($x['do']) ?> <a class="gold" href="<?= e($x['link']) ?>">Mở số liệu</a></p></div><strong><?= $vnd($x['money']) ?></strong></li>
            <?php endforeach; ?>
        </ol>
        <small class="muted">Các khoản có thể chồng lên nhau (ví dụ dừng chiến dịch cũng làm doanh số giảm), không cộng lại thành một tổng.</small>
    </section>

    <section class="panel tta-panel" id="lai-san">
        <?= ph('wallet', 'Lãi từng sàn', data_tag(true)) ?>
        <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Sàn</th><th class="num">Khách trả</th><th class="num">Phí sàn, KOC, ship</th><th class="num">Giá vốn</th><th class="num">VAT</th><th class="num">Quảng cáo</th><th class="num">Lãi</th></tr></thead><tbody>
            <?php $row = static function (string $nm, array $c) use ($vnd, $pct): void { ?>
                <tr><td><b><?= e($nm) ?></b></td><td class="num"><?= $vnd($c['rev']) ?></td>
                <?php foreach (['fee', 'cogs', 'vat', 'cost'] as $k): ?><td class="num"><?= $vnd($c[$k]) ?><br><small class="muted"><?= $pct($c[$k], $c['rev']) ?></small></td><?php endforeach; ?>
                <td class="num"><b class="<?= $c['profit'] >= 0 ? 'up' : 'down' ?>"><?= $vnd($c['profit']) ?></b><br><small class="muted"><?= $pct($c['profit'], $c['rev']) ?></small></td></tr>
            <?php };
            foreach ($r['mk']['channels'] as $c) { if ($c['state'] === 'live') { $row($c['name'], $c); } }
            $row('Tổng', $t); ?>
        </tbody></table></div>
        <small class="muted">% tính trên khách trả. Lãi này chưa trừ lương, mặt bằng, điện nước và chi phí vận hành: nhập các khoản đó ở <a class="gold" href="<?= e(url('tai-chinh')) ?>">Tài chính</a> mới biết lãi ròng thật.<?= $t['missing_cost'] > 0 ? ' Có ' . num($t['missing_cost']) . ' SKU chưa có giá vốn nên lãi đang cao hơn thật.' : '' ?></small>
    </section>

    <section class="panel tta-panel" id="co-don">
        <?= ph('cart', 'Đơn lớn hay đơn nhỏ lãi hơn', data_tag(true)) ?>
        <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Giá trị đơn</th><th class="num">Số đơn</th><th class="num">Khách trả</th><th class="num">Phí sàn, KOC, ship</th><th class="num">Còn lại mỗi đơn, trước quảng cáo</th></tr></thead><tbody>
            <?php foreach ($r['bands'] as $lb => $b): ?><tr><td><b><?= e($lb) ?></b><?= $b['no_cost'] ? '<br><small class="muted">' . num($b['no_cost']) . ' đơn có SKU chưa nhập giá vốn</small>' : '' ?></td><td class="num"><?= num($b['orders']) ?></td><td class="num"><?= $vnd($b['rev']) ?></td><td class="num"><?= $b['fee_pct'] === null ? '—' : num($b['fee_pct'], 1) . '%' ?></td><td class="num"><b class="<?= $b['per'] >= 0 ? 'up' : 'down' ?>"><?= $vnd($b['per']) ?></b></td></tr><?php endforeach; ?>
        </tbody></table></div>
    </section>

    <section class="panel tta-panel" id="lai-sku">
        <?= ph('package', 'Lãi từng SKU', data_tag(true), '(TikTok Shop + Shopee)') ?>
        <div class="tbl-wrap"><table class="tbl"><thead><tr><th>SKU</th><th class="num">Bán ra</th><th class="num">Khách trả</th><th class="num">Phí sàn, KOC, ship</th><th class="num">Quảng cáo</th><th class="num">Lãi mỗi cái</th><th class="num">Tổng lãi</th></tr></thead><tbody>
            <?php foreach (array_filter($r['skus'], static fn ($x) => $x['rev'] > 0) as $x): ?>
            <tr><td><b><?= e($x['sku'] ?: 'Chưa có mã') ?></b><br><small class="muted"><?= e(mb_strimwidth($x['name'] . ($x['model'] !== '' ? ' (' . $x['model'] . ')' : ''), 0, 80, '…')) ?></small></td>
                <td class="num"><?= num($x['qty']) ?><?= $x['gift'] ? '<br><small class="muted">' . num($x['gift']) . ' giá 0đ</small>' : '' ?></td><td class="num"><?= $vnd($x['rev']) ?></td><td class="num"><?= $pct($x['rev'] - $x['payout'], $x['rev']) ?></td>
                <td class="num"><?= $vnd($x['ads']) ?><br><small class="muted"><?= $pct($x['ads'], $x['rev']) ?></small></td>
                <?php if ($x['has_cost']): ?><td class="num"><?= $x['per'] === null ? '—' : $vnd($x['per']) ?></td><td class="num"><b class="<?= $x['profit'] >= 0 ? 'up' : 'down' ?>"><?= $vnd($x['profit']) ?></b><br><small class="muted"><?= num((float) $x['pct'], 1) ?>%</small></td>
                <?php else: ?><td class="num muted" colspan="2">Chưa có giá vốn</td><?php endif; ?></tr>
            <?php endforeach; ?>
        </tbody></table></div>
        <small class="muted">Quảng cáo của mỗi sản phẩm chia cho SKU theo doanh thu; phần sàn không ghi rõ sản phẩm (một phần quảng cáo LIVE) chia theo doanh thu cả sàn.</small>
    </section>

    <section class="panel tta-panel" id="don-huy">
        <?= ph('x', 'Vì sao đơn bị huỷ', data_tag(true)) ?>
        <?php if (!$cr || !$cr['rows']): ?><p class="muted">Đang hỏi lý do từng đơn huỷ từ sàn, số tự hiện sau vài lượt đồng bộ (10 phút một lượt).</p>
        <?php else: ?>
        <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Lý do sàn ghi</th><th>Ai huỷ</th><th>Sàn</th><th class="num">Số đơn</th><th class="num">Giá trị</th></tr></thead><tbody>
            <?php foreach (array_slice($cr['rows'], 0, 15) as $x): ?><tr><td><?= e($x['reason']) ?></td><td><?= e($by[strtoupper($x['by'])] ?? $x['by']) ?></td><td><?= $x['ch'] === 'tiktok' ? 'TikTok Shop' : 'Shopee' ?></td><td class="num"><?= num($x['n']) ?></td><td class="num"><?= $vnd($x['rev']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <small class="muted">Đã có lý do của <?= num($cr['known']) ?> trong <?= num($cr['all']) ?> đơn huỷ.</small>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php endif; ?>
</div>

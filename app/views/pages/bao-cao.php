<?php
/**
 * Báo cáo doanh thu tổng thể (bấm từ ô "Doanh thu tháng" ở Tổng quan). Toàn bộ số thật:
 * sàn TMĐT tính bằng hàm của trang Quảng cáo (Metrics::marketplace), đơn tay từ ka_orders.
 * So sánh với kỳ trước cùng độ dài (Metrics::prevPeriod). Không có số mẫu.
 * @var array $user @var array $info
 */
$today = date('Y-m-d');
$presets = [
    'Hôm nay' => [$today, $today],
    '7 ngày' => [date('Y-m-d', strtotime('-6 day')), $today],
    '30 ngày' => [date('Y-m-d', strtotime('-29 day')), $today],
    'Tháng này' => [date('Y-m-01'), $today],
    'Tháng trước' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))],
    'Quý này' => [date('Y-') . sprintf('%02d', 3 * intdiv((int) date('n') - 1, 3) + 1) . '-01', $today],
];
$valid = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$to = (string) ($_GET['to'] ?? '');
$from = (string) ($_GET['from'] ?? '');
$to = $valid($to) && $to <= $today ? $to : $today;
$from = $valid($from) && $from <= $to ? $from : date('Y-m-01', strtotime($to));
if (strtotime($to) - strtotime($from) > 366 * 86400) {
    $from = date('Y-m-d', strtotime($to . ' -366 day'));
}
[$pFrom, $pTo] = Metrics::prevPeriod($from, $to);

$mk = Metrics::marketplace($from, $to);
$mkp = Metrics::marketplace($pFrom, $pTo);
$off = Metrics::offline($from, $to);
$offp = Metrics::offline($pFrom, $pTo);
$z = array_fill_keys(['orders', 'cancelled', 'tt_rev', 'tt_orders', 'rev', 'payout', 'fee', 'cost', 'cogs', 'vat', 'profit', 'fin_none', 'missing_cost'], 0.0);
$mt = $mk['total'] ?? $z;
$mtp = $mkp['total'] ?? $z;
$all = $mt['rev'] + $off['rev'];
$allp = $mtp['rev'] + $offp['rev'];
$daily = Metrics::dailyAll($from, $to);
$dailyP = array_values(Metrics::dailyAll($pFrom, $pTo));
$top = Metrics::topSkus($from, $to);

$money = static fn (?float $v): string => $v === null ? '—' : num(round($v)) . 'đ';
$ratio = static fn (?float $a, ?float $b): string => ($b ?? 0) > 0 && $a !== null ? num($a / $b * 100, abs($a / $b * 100) < 10 ? 1 : 0) . '%' : '—';
$dmy = static fn (string $ymd): string => date('d/m/Y', strtotime($ymd));
$period = static fn (string $f, string $t): string => $f === $t ? date('d/m/Y', strtotime($f)) : date('d/m', strtotime($f)) . ' – ' . date('d/m/Y', strtotime($t));
/** ▲/▼ % so với kỳ trước; $goodUp = false cho chi phí (tăng là xấu). */
$delta = static function (float $a, float $b, bool $goodUp = true): string {
    if ($b == 0.0) {
        return '<span class="rv-d">—</span>';
    }
    $p = ($a - $b) / abs($b) * 100;
    $good = ($p >= 0) === $goodUp;
    return '<span class="rv-d ' . ($good ? 'up' : 'down') . '">' . ($p >= 0 ? '▲ ' : '▼ ') . num(abs($p), abs($p) < 10 ? 1 : 0) . '%</span>';
};
$chs = $mk['channels'];
$prevNote = 'so với ' . $period($pFrom, $pTo);

// Cảnh báo dữ liệu chưa đủ (để người xem biết số nào còn tạm tính).
$warns = [];
foreach ($chs as $c) {
    if ($c['state'] === 'error') { $warns[] = '<b>' . e($c['name']) . '</b>: ' . e($c['note']); }
    if ($c['state'] !== 'live') { continue; }
    if ($c['fin_none'] > 0) { $warns[] = '<b>' . e($c['name']) . '</b>: ' . num($c['fin_none']) . ' đơn chưa có số tiền về ví, đang tính bằng giá trị đơn.'; }
    if ($c['missing_cost'] > 0) { $warns[] = '<b>' . e($c['name']) . '</b>: ' . num($c['missing_cost']) . ' SKU chưa có giá vốn nên lãi đang cao hơn thực tế. Nhập ở <a class="gold" href="' . e(url('ql', ['e' => 'products', 'thieu_gia_von' => 1])) . '">Sản phẩm / SKU</a>.'; }
}
$adsFrom = (string) Settings::get('tt_ads_cover', '');
if ($adsFrom !== '' && $pFrom < $adsFrom) {
    $warns[] = 'Chi QC kỳ so sánh chỉ có từ ngày ' . e($dmy($adsFrom)) . ' (ngày bắt đầu lấy số quảng cáo), nên lãi kỳ trước có thể cao hơn thực tế.';
}
$labels = array_map(static fn ($d) => date('d/m', strtotime($d)), array_keys($daily));
$plan = array_slice(array_pad($dailyP, count($daily), 0.0), 0, count($daily));
?>
<div class="dash tta rv">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('chart') ?></span>
            <div>
                <h1>Báo cáo nhanh</h1>
                <p>Bên trái: doanh số tháng và % mục tiêu. Bên phải: việc cần xử lý hôm nay. Bên dưới: báo cáo doanh thu chi tiết theo kỳ.</p>
            </div>
        </div>
        <?= data_tag(true, 'Dữ liệu thật') ?>
    </header>
    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>
    <?php require __DIR__ . '/_bao-cao-nhanh.php'; ?>

    <h2 class="qr-section"><?= icon('chart') ?> Báo cáo doanh thu chi tiết</h2>

    <section class="panel tta-bar">
        <div class="tta-bar-row">
            <h2><?= icon('calendar') ?> Kỳ báo cáo <?= e($period($from, $to)) ?> <small class="muted">· <?= e($prevNote) ?></small></h2>
            <form method="get" action="<?= e(url()) ?>" class="tta-range">
                <input type="hidden" name="p" value="bao-cao">
                <input type="date" name="from" value="<?= e($from) ?>" max="<?= e($today) ?>" aria-label="Từ ngày">
                <span class="muted">→</span>
                <input type="date" name="to" value="<?= e($to) ?>" max="<?= e($today) ?>" aria-label="Đến ngày">
                <button class="btn-gold sm" type="submit">Xem</button>
            </form>
        </div>
        <nav class="tta-presets">
            <?php foreach ($presets as $label => [$pf, $pt]): ?>
                <a class="<?= $pf === $from && $pt === $to ? 'on' : '' ?>" href="<?= e(url('bao-cao', ['from' => $pf, 'to' => $pt])) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
    </section>

    <?php if ($warns): ?><div class="alert warn tta-warn"><?= icon('zap', 'ico sm') ?><div><?= implode('<br>', $warns) ?></div></div><?php endif; ?>

    <div class="tta-kpis rv-kpis">
        <?php foreach ([
            ['coins', 'Tổng doanh thu mọi kênh', $money($all), $delta($all, $allp), 'sàn (khách trả) + đơn tay · kỳ trước ' . $money($allp), 'gold'],
            ['cart', 'Doanh thu sàn (khách trả)', $money($mt['rev']), $delta($mt['rev'], $mtp['rev']), num($mt['orders']) . ' đơn · huỷ ' . num($mt['cancelled']), ''],
            ['trending', 'Doanh thu thực (tiền về ví)', $money($mt['payout']), $delta($mt['payout'], $mtp['payout']), $ratio($mt['payout'], $mt['rev']) . ' doanh thu sàn', ''],
            ['store', 'Đơn tay (đại lý / sỉ)', $money($off['rev']), $delta($off['rev'], $offp['rev']), num($off['orders']) . ' đơn · đã thu ' . $money($off['paid']), ''],
            ['megaphone', 'Chi phí quảng cáo', $money($mt['cost']), $delta($mt['cost'], $mtp['cost'], false), $ratio($mt['cost'], $mt['payout']) . ' tiền về ví · ROI sàn ' . ($mt['cost'] > 0 ? num($mt['tt_rev'] / $mt['cost'], 2) : '—'), ''],
            ['package', 'Giá vốn hàng bán (sàn)', $money($mt['cogs']), $delta($mt['cogs'], $mtp['cogs'], false), $ratio($mt['cogs'], $mt['rev']) . ' doanh thu sàn', ''],
            ['file', 'Phí sàn + VAT', $money($mt['fee'] + $mt['vat']), $delta($mt['fee'] + $mt['vat'], $mtp['fee'] + $mtp['vat'], false), 'phí sàn ' . $money($mt['fee']) . ' · VAT ' . $money($mt['vat']), ''],
            ['wallet', 'Lãi sàn (sau phí, vốn, QC, VAT)', $money($mt['profit']), $delta($mt['profit'], $mtp['profit']), $ratio($mt['profit'], $mt['rev']) . ' doanh thu sàn · kỳ trước ' . $money($mtp['profit']), $mt['profit'] >= 0 ? 'pos' : 'neg'],
        ] as [$ic, $lb, $val, $dl, $note, $tone]): ?>
            <div class="tta-kpi <?= $tone ?>">
                <span class="tta-kpi-ico"><?= icon($ic, 'ico sm') ?></span>
                <small><?= e($lb) ?></small>
                <strong><?= e($val) ?></strong>
                <em><?= $dl ?> <?= e($note) ?></em>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="rv-two">
        <section class="panel tta-panel">
            <header class="tta-head"><h2><?= icon('chart') ?> Doanh thu theo ngày (mọi kênh)</h2>
                <span class="rv-legend"><i class="cur"></i>Kỳ này <i class="prev"></i>Kỳ trước (<?= e($period($pFrom, $pTo)) ?>)</span></header>
            <?php if (count($daily) >= 2): ?>
                <?= chart_line($labels, array_values($daily), ['fmt' => static fn ($v) => money_short($v), 'plan' => $plan, 'height' => 250]) ?>
            <?php else: ?>
                <p class="rv-one"><b><?= e($money($all)) ?></b> trong ngày <?= e($dmy($from)) ?> · ngày so sánh <?= e($money($allp)) ?> <?= $delta($all, $allp) ?></p>
            <?php endif; ?>
        </section>
        <?php
        $seg = [];
        foreach ($chs as $c) { if ($c['state'] === 'live' && $c['rev'] > 0) { $seg[] = [$c['name'], $c['rev']]; } }
        if ($off['rev'] > 0) { $seg[] = ['Đơn tay (đại lý / sỉ)', $off['rev']]; }
        ?>
        <?= $seg ? donut_panel('target', 'Cơ cấu doanh thu theo kênh', $seg, money_short($all), 'Tổng', true, 170) : '<section class="panel tta-panel"><header class="tta-head"><h2>' . icon('target') . ' Cơ cấu doanh thu theo kênh</h2></header><p class="muted">Chưa có doanh thu trong kỳ này.</p></section>' ?>
    </div>

    <section class="panel tta-panel">
        <header class="tta-head"><h2><?= icon('store') ?> Doanh thu theo kênh</h2></header>
        <div class="tbl-wrap">
            <table class="tbl mkt-tbl">
                <thead><tr>
                    <th>Kênh</th><th class="num">Đơn<small>huỷ</small></th><th class="num">Doanh thu<small>khách trả</small></th><th class="num">Tỉ trọng</th>
                    <th class="num">Kỳ trước<small><?= e($period($pFrom, $pTo)) ?></small></th><th class="num">Tiền về ví</th><th class="num">Chi QC</th><th class="num">Giá vốn</th><th class="num">Lãi</th>
                </tr></thead>
                <tbody>
                <?php foreach ($chs as $key => $c): $cp = $mkp['channels'][$key]; ?>
                    <tr>
                        <td><a class="gold" href="<?= e(url($c['page'])) ?>"><b><?= e($c['name']) ?></b></a> <span class="pill <?= $c['state'] === 'live' ? 'green' : ($c['state'] === 'error' ? 'red' : 'gold') ?>"><?= $c['state'] === 'live' ? 'Đã kết nối' : ($c['state'] === 'error' ? 'Lỗi' : 'Chờ kết nối') ?></span></td>
                        <?php if ($c['state'] === 'live'): ?>
                            <td class="num"><?= num($c['orders']) ?><small> · <?= num($c['cancelled']) ?></small></td>
                            <td class="num"><b><?= e($money($c['rev'])) ?></b></td>
                            <td class="num"><?= e($ratio($c['rev'], $all)) ?></td>
                            <td class="num"><?= e($money($cp['rev'] ?? 0)) ?><small><?= $delta($c['rev'], (float) ($cp['rev'] ?? 0)) ?></small></td>
                            <td class="num"><?= e($money($c['payout'])) ?></td>
                            <td class="num"><?= e($money($c['cost'])) ?></td>
                            <td class="num"><?= e($money($c['cogs'])) ?></td>
                            <td class="num"><b class="<?= $c['profit'] >= 0 ? 'up' : 'down' ?>"><?= e($money($c['profit'])) ?></b></td>
                        <?php else: ?>
                            <td colspan="8" class="muted"><?= e($c['note']) ?> — chưa có số.</td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <td><a class="gold" href="<?= e(url('ql', ['e' => 'orders'])) ?>"><b>Đơn tay (đại lý / sỉ / bán lẻ)</b></a> <span class="pill green">CRM</span></td>
                    <?php if ($off['ok']): ?>
                        <td class="num"><?= num($off['orders']) ?><small> · <?= num($off['cancelled']) ?></small></td>
                        <td class="num"><b><?= e($money($off['rev'])) ?></b></td>
                        <td class="num"><?= e($ratio($off['rev'], $all)) ?></td>
                        <td class="num"><?= e($money($offp['rev'])) ?><small><?= $delta($off['rev'], $offp['rev']) ?></small></td>
                        <td class="num" title="Đã thu tiền"><?= e($money($off['paid'])) ?></td>
                        <td class="num muted">—</td><td class="num muted">—</td><td class="num muted">—</td>
                    <?php else: ?>
                        <td colspan="8" class="muted">Chưa đọc được đơn hàng.</td>
                    <?php endif; ?>
                </tr>
                <tr class="sum">
                    <td><b>Tổng</b></td>
                    <td class="num"><b><?= num($mt['orders'] + $off['orders']) ?></b></td>
                    <td class="num"><b><?= e($money($all)) ?></b></td>
                    <td class="num">100%</td>
                    <td class="num"><b><?= e($money($allp)) ?></b><small><?= $delta($all, $allp) ?></small></td>
                    <td class="num"><b><?= e($money($mt['payout'] + $off['paid'])) ?></b></td>
                    <td class="num"><b><?= e($money($mt['cost'])) ?></b></td>
                    <td class="num"><b><?= e($money($mt['cogs'])) ?></b></td>
                    <td class="num"><b class="<?= $mt['profit'] >= 0 ? 'up' : 'down' ?>"><?= e($money($mt['profit'])) ?></b></td>
                </tr>
                </tbody>
            </table>
        </div>
        <small class="muted">Đơn tay: cột tiền về ví = số đã thu; chưa có giá vốn / chi phí riêng nên không tính lãi. Lazada, Website: chưa kết nối.</small>
    </section>

    <div class="rv-two">
        <section class="panel tta-panel">
            <header class="tta-head"><h2><?= icon('wallet') ?> Kết quả kinh doanh sàn TMĐT</h2></header>
            <div class="tbl-wrap">
                <table class="tbl rv-pl">
                    <thead><tr><th>Khoản mục</th><th class="num">Kỳ này</th><th class="num">% DT</th><th class="num">Kỳ trước</th><th class="num">Thay đổi</th></tr></thead>
                    <tbody>
                    <?php foreach ([
                        ['Doanh thu tổng (khách trả)', 'rev', 1, true, 'b'],
                        ['− Phí sàn, affiliate, vận chuyển', 'fee', -1, false, ''],
                        ['= Doanh thu thực (tiền về ví)', 'payout', 1, true, 'b'],
                        ['− Thuế VAT', 'vat', -1, false, ''],
                        ['− Giá vốn hàng bán', 'cogs', -1, false, ''],
                        ['− Chi phí quảng cáo', 'cost', -1, false, ''],
                        ['= Lãi sàn', 'profit', 1, true, 'b total'],
                    ] as [$lb, $k, $sign, $goodUp, $cls]): ?>
                        <tr class="<?= $cls ?>">
                            <td><?= e($lb) ?></td>
                            <td class="num<?= $k === 'profit' ? ($mt[$k] >= 0 ? ' up' : ' down') : '' ?>"><?= e($money($mt[$k])) ?></td>
                            <td class="num"><?= e($ratio($mt[$k], $mt['rev'])) ?></td>
                            <td class="num"><?= e($money($mtp[$k])) ?></td>
                            <td class="num"><?= $delta($mt[$k], $mtp[$k], $goodUp) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <small class="muted">Tiền về ví theo từng đơn: đơn đã quyết toán = số thật, chưa quyết toán = sàn ước tính. Doanh thu sàn báo cho quảng cáo: <?= e($money($mt['tt_rev'])) ?> (<?= num($mt['tt_orders']) ?> đơn).
                Chi tiết: <a class="gold" href="<?= e(url('tiktok-ads', ['from' => $from, 'to' => $to])) ?>">Quảng cáo TikTok</a> · <a class="gold" href="<?= e(url('shopee-ads', ['from' => $from, 'to' => $to])) ?>">Quảng cáo Shopee</a></small>
        </section>

        <section class="panel tta-panel">
            <header class="tta-head"><h2><?= icon('package') ?> SKU bán chạy trên sàn</h2><span class="muted"><?= num($top['count'] ?? 0) ?> SKU có bán</span></header>
            <?php if (!empty($top['rows'])): ?>
                <div class="tbl-wrap">
                    <table class="tbl rv-sku">
                        <thead><tr><th>#</th><th>SKU / sản phẩm</th><th class="num">SL</th><th class="num">Doanh thu</th><th class="num">Lãi gộp<small>sau giá vốn</small></th></tr></thead>
                        <tbody>
                        <?php foreach ($top['rows'] as $i => $r): ?>
                            <tr>
                                <td class="muted"><?= $i + 1 ?></td>
                                <td><b><?= e($r['sku'] !== '' ? $r['sku'] : '(chưa có mã)') ?></b><small class="rv-name"><?= e(mb_strimwidth($r['name'] . ($r['model'] !== '' ? ' · ' . $r['model'] : ''), 0, 70, '…')) ?></small></td>
                                <td class="num"><?= num($r['qty']) ?></td>
                                <td class="num"><b><?= e($money($r['rev'])) ?></b><small><?= e($ratio($r['rev'], $top['rev'])) ?></small></td>
                                <td class="num"><?= $r['cogs'] === null ? '<span class="muted" title="Chưa có giá vốn">chưa có giá vốn</span>' : e($money($r['rev'] - $r['cogs'])) . '<small>' . e($ratio($r['rev'] - $r['cogs'], $r['rev'])) . '</small>' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <small class="muted">Doanh thu = giá bán × số lượng (chưa trừ phí sàn). Lãi gộp = doanh thu − giá vốn.</small>
            <?php else: ?>
                <p class="muted">Chưa có đơn sàn trong kỳ này.</p>
            <?php endif; ?>
        </section>
    </div>

    <?php $t = $info['table'] ?? null; if ($t && !empty($t['rows'])): ?>
        <section class="panel tta-panel">
            <header class="tta-head"><h2><?= icon('file') ?> <?= e($t['title']) ?></h2><a class="gold" href="<?= e(url('du-lieu')) ?>">Dữ liệu các phân hệ</a></header>
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead><tr><?php foreach ($t['cols'] as $col): ?><th><?= e($col) ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php foreach ($t['rows'] as $i => $row): ?>
                        <tr><td><?= e($row[0]) ?></td><td><?= e($row[1]) ?></td><td><a class="gold" href="<?= e($t['links'][$i] ?? '#') ?>">Xuất Excel (CSV)</a></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
    <small class="muted">Cách tính: doanh thu sàn = giá bán × số lượng, không tính đơn huỷ / chưa thanh toán (giống trang Quảng cáo và Tổng quan). Kỳ so sánh: tháng này so với cùng các ngày tháng trước; khoảng khác so với ngay trước, cùng số ngày. Số sàn tự cập nhật mỗi 10 phút.</small>
</div>

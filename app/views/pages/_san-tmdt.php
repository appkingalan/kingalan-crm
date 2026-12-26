<?php
/**
 * Dashboard CEO: kết quả kinh doanh các sàn TMĐT (số thật), nhúng trong tong-quan.php.
 * Số tính bằng đúng hàm của trang Quảng cáo TikTok / Shopee (Metrics::marketplace), không có số mẫu.
 * @var array $mk @var ?array $mt @var string $mFrom @var string $mTo @var array $presets
 * @var callable $money @var callable $ratio @var callable $dmy
 */
$chs = $mk['channels'];
$range = ['from' => $mFrom, 'to' => $mTo];
$stateTag = [
    'live' => ['ok', 'Đã kết nối'], 'not_connected' => ['warn', 'Chờ kết nối'], 'waiting_app' => ['warn', 'Chờ kết nối'], 'error' => ['bad', 'Lỗi'],
];
$warns = [];
foreach ($chs as $c) {
    if ($c['state'] === 'error') {
        $warns[] = '<b>' . e($c['name']) . '</b>: ' . e($c['note']);
        continue;
    }
    if ($c['state'] !== 'live') {
        continue;
    }
    if (!empty($c['rate_error'])) { $warns[] = '<b>' . e($c['name']) . '</b>: ' . e($c['rate_error']); }
    if (!empty($c['fin_error'])) { $warns[] = '<b>' . e($c['name']) . '</b>: chưa lấy được tiền về ví (' . e($c['fin_error']) . ').'; }
    if ($c['fin_none'] > 0) {
        $warns[] = '<b>' . e($c['name']) . '</b>: ' . num($c['fin_none']) . ' đơn chưa có số tiền về ví nên đang tính bằng giá trị đơn (chưa trừ phí sàn). Hệ thống tự lấy dần mỗi 10 phút.';
    }
    if ($c['missing_cost'] > 0) {
        $warns[] = '<b>' . e($c['name']) . '</b>: ' . num($c['missing_cost']) . ' SKU bán ra chưa có giá vốn nên lãi đang cao hơn thực tế. Nhập ở <a class="gold" href="' . e(url('ql', ['e' => 'products', 'thieu_gia_von' => 1])) . '">Sản phẩm / SKU</a>.';
    }
}
?>
<section class="panel tta-bar mkt" id="san-tmdt">
    <div class="tta-bar-row">
        <h2><?= icon('cart') ?> Kết quả sàn TMĐT <?= $mFrom === $mTo ? 'ngày ' . e($dmy($mTo)) : 'từ ' . e($dmy($mFrom)) . ' đến ' . e($dmy($mTo)) ?></h2>
        <?= $mt ? data_tag(true, 'Dữ liệu thật từ sàn') : '' ?>
    </div>
    <div class="tta-bar-row">
        <nav class="tta-presets">
            <?php foreach ($presets as $label => [$pf, $pt]): ?>
                <a class="<?= $pf === $mFrom && $pt === $mTo ? 'on' : '' ?>" href="<?= e(url('tong-quan', ['from' => $pf, 'to' => $pt])) ?>#san-tmdt"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <form method="get" action="<?= e(url()) ?>" class="tta-range">
            <input type="hidden" name="p" value="tong-quan">
            <input type="date" name="from" value="<?= e($mFrom) ?>" max="<?= e(date('Y-m-d')) ?>" aria-label="Từ ngày">
            <span class="muted">→</span>
            <input type="date" name="to" value="<?= e($mTo) ?>" max="<?= e(date('Y-m-d')) ?>" aria-label="Đến ngày">
            <button class="btn-gold sm" type="submit">Xem</button>
        </form>
    </div>

    <?php if ($warns): ?><div class="alert warn tta-warn"><?= icon('zap', 'ico sm') ?><div><?= implode('<br>', $warns) ?></div></div><?php endif; ?>

    <?php if ($mt): $vatPct = (float) ($chs['tiktok']['vat_pct'] ?? $chs['shopee']['vat_pct'] ?? 10); ?>
        <div class="tta-kpis">
            <?php foreach ([
                ['chart', 'Doanh thu tổng (khách trả)', $money($mt['rev']), num($mt['orders']) . ' đơn · huỷ ' . num($mt['cancelled']) . ' (' . $ratio($mt['cancelled'], $mt['orders'] + $mt['cancelled']) . ')', ''],
                ['trending', 'Doanh thu thực (tiền về ví)', $money($mt['payout']), $ratio($mt['payout'], $mt['rev']) . ' doanh thu tổng', ''],
                ['target', 'Doanh thu sàn báo (quảng cáo)', $money($mt['tt_rev']), num($mt['tt_orders']) . ' đơn sàn ghi nhận cho QC · ROI ' . ($mt['cost'] > 0 ? num($mt['tt_rev'] / $mt['cost'], 2) : '—'), ''],
                ['coins', 'Chi phí quảng cáo', $money($mt['cost']), $ratio($mt['cost'], $mt['payout']) . ' tiền về ví', ''],
                ['package', 'Giá vốn sản phẩm', $money($mt['cogs']), $ratio($mt['cogs'], $mt['payout']) . ' tiền về ví', ''],
                ['store', 'Phí sàn thực ' . $ratio($mt['fee'], $mt['rev']), $money($mt['fee']), 'khách trả − tiền về ví (phí sàn, affiliate, vận chuyển)', ''],
                ['file', 'Thuế VAT ' . num($vatPct, 0) . '%', $money($mt['vat']), num($vatPct, 0) . '% doanh thu tổng', ''],
                ['wallet', 'Lãi sau phí, vốn, QC, VAT', $money($mt['profit']), $ratio($mt['profit'], $mt['payout']) . ' tiền về ví', $mt['profit'] >= 0 ? 'pos' : 'neg'],
            ] as [$ic, $lb, $val, $note, $tone]): ?>
                <div class="tta-kpi <?= $tone ?>">
                    <span class="tta-kpi-ico"><?= icon($ic, 'ico sm') ?></span>
                    <small><?= e($lb) ?></small>
                    <strong><?= e($val) ?></strong>
                    <em><?= e($note) ?></em>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="tbl-wrap">
        <table class="tbl mkt-tbl">
            <thead><tr>
                <th>Sàn</th><th class="num">Đơn<small>huỷ</small></th><th class="num">Khách trả</th><th class="num">Tiền về ví</th>
                <th class="num">Sàn báo (QC)</th><th class="num">Chi QC</th><th class="num">Giá vốn</th><th class="num">Lãi</th>
            </tr></thead>
            <tbody>
            <?php foreach ($chs as $ck => $c): [$tone, $tag] = $stateTag[$c['state']]; ?>
                <tr>
                    <td><a class="gold" href="<?= e(url('phan-tich-san', ['san' => $ck] + $range)) ?>" title="Xem số liệu phân tích"><b><?= e($c['name']) ?></b> <?= icon('chevron-right', 'ico xs') ?></a> <span class="pill <?= $tone === 'ok' ? 'green' : ($tone === 'bad' ? 'red' : 'gold') ?>"><?= e($tag) ?></span></td>
                    <?php if ($c['state'] === 'live'): ?>
                        <td class="num"><?= num($c['orders']) ?><small> · <?= num($c['cancelled']) ?></small></td>
                        <td class="num"><?= e($money($c['rev'])) ?></td>
                        <td class="num"><?= e($money($c['payout'])) ?></td>
                        <td class="num"><?= e($money($c['tt_rev'])) ?></td>
                        <td class="num"><?= e($money($c['cost'])) ?></td>
                        <td class="num"><?= e($money($c['cogs'])) ?></td>
                        <td class="num"><b class="<?= $c['profit'] >= 0 ? 'up' : 'down' ?>"><?= e($money($c['profit'])) ?></b></td>
                    <?php else: ?>
                        <td colspan="7" class="muted"><?= e($c['note']) ?> — chưa có số, không hiển thị số ước đoán.</td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php foreach (['Lazada', 'Website'] as $n): ?>
                <tr><td><b><?= e($n) ?></b> <span class="pill">Chưa làm</span></td><td colspan="7" class="muted">Chưa kết nối</td></tr>
            <?php endforeach; ?>
            <?php if ($mt): ?>
                <tr class="sum">
                    <td><b>Tổng các sàn</b></td>
                    <td class="num"><b><?= num($mt['orders']) ?></b><small> · <?= num($mt['cancelled']) ?></small></td>
                    <td class="num"><b><?= e($money($mt['rev'])) ?></b></td>
                    <td class="num"><b><?= e($money($mt['payout'])) ?></b></td>
                    <td class="num"><b><?= e($money($mt['tt_rev'])) ?></b></td>
                    <td class="num"><b><?= e($money($mt['cost'])) ?></b></td>
                    <td class="num"><b><?= e($money($mt['cogs'])) ?></b></td>
                    <td class="num"><b class="<?= $mt['profit'] >= 0 ? 'up' : 'down' ?>"><?= e($money($mt['profit'])) ?></b></td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php foreach ($chs as $c): if ($c['state'] !== 'live') { continue; } $a = $c['ads_page']; ?>
        <p class="mkt-recon">
            <?= icon('check', 'ico xs') ?>
            <b><?= e($c['name']) ?> – đối chiếu trang Quảng cáo</b> (cùng khoảng ngày, chỉ sản phẩm có chạy QC):
            chi QC <?= e($money($a['cost'])) ?> · khách trả <?= e($money($a['real_rev'])) ?> · tiền về ví <?= e($money($a['payout'])) ?> · lãi <?= e($money($a['profit'])) ?>.
            <?php if (abs($c['rev'] - $a['real_rev']) >= 1): ?>
                Sản phẩm không chạy QC: khách trả <?= e($money($c['rev'] - $a['real_rev'])) ?> · tiền về ví <?= e($money($c['payout'] - $a['payout'])) ?>.
            <?php endif; ?>
            <a class="gold" href="<?= e(url($c['ads'], $range)) ?>">Mở trang Quảng cáo <?= e($c['name']) ?> →</a>
        </p>
    <?php endforeach; ?>
    <small class="muted">Doanh thu tổng = giá bán × số lượng, không tính đơn huỷ / chưa thanh toán. Tiền về ví lấy theo từng đơn: đơn đã quyết toán = số thật, chưa quyết toán = sàn ước tính.
        Lãi toàn sàn = tiền về ví − VAT − giá vốn − toàn bộ chi QC. Số tự cập nhật mỗi 10 phút.</small>
</section>

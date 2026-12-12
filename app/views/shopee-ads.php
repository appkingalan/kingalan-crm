<?php
/**
 * Quảng cáo Shopee (Shopee Ads): chi QC so với đơn Shopee thực trong CRM. Bản sao giao diện trang Quảng cáo Shopee.
 * @var bool $configured @var ?string $flash @var ?string $error @var array $accounts (shop Shopee + trạng thái QC) @var array $shops
 * @var string $from @var string $to @var ?array $d @var bool $canEdit
 */
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$dmy = static fn (string $ymd): string => date('d/m/Y', strtotime($ymd));
$pct = static fn (?float $a, ?float $b): string => ($b ?? 0) > 0 && $a !== null ? num($a / $b * 100, abs($a / $b * 100) < 10 ? 1 : 0) . '%' : '—';
$r2 = static fn (?float $v): string => $v === null ? '—' : num($v, 2);
$money = static fn (?float $v): string => $v === null ? '—' : num(round($v)) . 'đ';
$today = date('Y-m-d');
$presets = [
    'Hôm nay' => [$today, $today],
    'Hôm qua' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    '7 ngày' => [date('Y-m-d', strtotime('-6 day')), $today],
    '30 ngày' => [date('Y-m-d', strtotime('-29 day')), $today],
    'Tháng này' => [date('Y-m-01'), $today],
];
$verdicts = [
    'loss' => ['Đang lỗ', 'bad'], 'thin' => ['Lãi mỏng', 'warn'], 'good' => ['Lãi tốt', 'ok'], 'up' => ['Lãi cao — nên tăng', 'ok'], 'idle' => ['Không chạy QC', 'info'],
];
$hidden = static function () use ($from, $to): string {
    return csrf_field() . '<input type="hidden" name="from" value="' . e($from) . '"><input type="hidden" name="to" value="' . e($to) . '">';
};
$s = $d['sum'] ?? null;
$set = $d['settings'] ?? TikTokAds::settings();
$edit = static function (array $c, string $field, string $label, string $val, string $mode, int $left) use ($hidden): string {
    return '<details class="tta-edit"><summary title="Sửa ' . e(mb_strtolower($label)) . '">' . icon('settings', 'ico xs') . '</summary>'
        . '<form method="post" action="' . e(url('shopee-ads-edit')) . '">' . $hidden()
        . '<input type="hidden" name="campaign_id" value="' . e($c['id']) . '"><input type="hidden" name="field" value="' . $field . '">'
        . '<label>' . e($label) . '<input name="value" inputmode="' . $mode . '" required value="' . e($val) . '"></label>'
        . '<button class="btn-gold sm" type="submit"' . ($left <= 0 ? ' disabled' : '') . '>Lưu lên Shopee</button>'
        . '<small class="muted">Còn ' . max(0, $left) . '/' . ShopeeAds::MAX_EDITS_PER_DAY . ' lần sửa hôm nay</small></form></details>';
};
?>
<div class="dash tta">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('megaphone') ?></span>
            <div>
                <h1>Quảng cáo Shopee <span>Shopee Ads</span></h1>
                <p>Chi QC so với đơn thực trong CRM: lãi lỗ từng chiến dịch, sản phẩm, theo giờ. Sửa ngân sách, ROI ngay tại đây.</p>
            </div>
        </div>
        <div class="tta-top-r">
            <?= $accounts ? data_tag(true, 'Dữ liệu thật từ Shopee') : '<span class="data-tag">Chưa kết nối shop</span>' ?>
            <a class="btn-ghost sm" href="<?= e(url('shopee')) ?>"><?= icon('cart', 'ico sm') ?> Đơn Shopee</a>
        </div>
    </header>

    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

    <?php if (!$configured): ?>
        <section class="panel">
            <?= ph('link', 'Chưa cấu hình app Shopee', '<span class="data-tag">Chưa cấu hình</span>') ?>
            <ol class="tta-steps">
                <li>Đăng ký Developer ở <b>open.shopee.com</b> (loại Shopee Seller), tạo app loại <b>Seller In House System</b>.</li>
                <li>Bật quyền <b>Order</b>, <b>Product</b>, <b>Payment</b> và <b>Ads</b> cho app, ô Redirect URL Domain điền <code><?= e(rtrim((string) env('APP_URL', 'https://app.kingalan.com.vn'), '/')) ?>/</code>.</li>
                <li>Thêm vào file <b>.env</b> trên server:<pre>SHOPEE_PARTNER_ID=
SHOPEE_PARTNER_KEY=
SHOPEE_ENV=live</pre></li>
                <li>Vào trang <a class="gold" href="<?= e(url('shopee')) ?>">Shopee</a> bấm <b>Kết nối shop Shopee</b>. Quảng cáo dùng chung kết nối shop, không cần kết nối riêng.</li>
            </ol>
        </section>
    <?php elseif (!$shops && !$error): ?>
        <div class="alert warn">Chưa có shop Shopee nào kết nối. Vào <a class="gold" href="<?= e(url('shopee')) ?>">Shopee</a> bấm <b>Kết nối shop Shopee</b>: đơn hàng, tiền về ví và quảng cáo đều lấy theo kết nối đó.</div>
    <?php endif; ?>

    <?php if ($d): ?>
        <section class="panel tta-bar">
            <div class="tta-bar-row">
                <h2><?= icon('chart') ?> Số liệu <?= $from === $to ? 'ngày ' . e($dmy($to)) : 'từ ' . e($dmy($from)) . ' đến ' . e($dmy($to)) ?></h2>
                <form method="get" action="<?= e(url()) ?>" class="tta-range">
                    <input type="hidden" name="p" value="shopee-ads">
                    <input type="date" name="from" value="<?= e($from) ?>" max="<?= e($today) ?>" aria-label="Từ ngày">
                    <span class="muted">→</span>
                    <input type="date" name="to" value="<?= e($to) ?>" max="<?= e($today) ?>" aria-label="Đến ngày">
                    <button class="btn-gold sm" type="submit">Xem</button>
                </form>
            </div>
            <div class="tta-bar-row">
                <nav class="tta-presets">
                    <?php foreach ($presets as $label => [$pf, $pt]): ?>
                        <a class="<?= $pf === $from && $pt === $to ? 'on' : '' ?>" href="<?= e(url('shopee-ads', ['from' => $pf, 'to' => $pt])) ?>"><?= e($label) ?></a>
                    <?php endforeach; ?>
                </nav>
                <?php if ($accounts): ?>
                    <form method="post" action="<?= e(url('shopee-ads-sync')) ?>" class="tta-sync" data-busy="Đang đồng bộ…">
                        <?= $hidden() ?>
                        <input type="hidden" name="days" value="3">
                        <button class="btn-ghost sm" type="submit"><?= icon('refresh', 'ico sm') ?> Cập nhật ngay</button>
                    </form>
                <?php endif; ?>
            </div>
            <div class="tta-accs">
                <?php foreach ($accounts as $a): ?>
                    <div class="tta-acc">
                        <span class="dot <?= empty($a['last_error']) ? 'ok' : 'bad' ?>"></span>
                        <b><?= e($a['shop_name']) ?></b>
                        <span class="muted">VND · <?= $a['synced_at'] ? 'đồng bộ ' . e(date('H:i d/m', $a['synced_at'])) : 'chưa đồng bộ' ?></span>
                        <?php if (!empty($a['last_error'])): ?><small class="bad-t"><?= e($a['last_error']) ?></small><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <small class="muted">Tự cập nhật mỗi 10 phút, chọn ngày nào tự tải ngày đó. Shopee cập nhật số quảng cáo chậm khoảng 1–3 giờ.</small>
            </div>
        </section>

        <?php
        $warns = [];
        if ($d['rateError']) { $warns[] = e($d['rateError']); }
        $fc = $d['fin'];
        if ($d['finError']) {
            $warns[] = '<b>Chưa lấy được tiền về ví từ Shopee</b>: ' . e($d['finError']);
        }
        if ($fc['none'] > 0) {
            $warns[] = num($fc['none']) . ' đơn chưa có số tiền về ví nên đang tính bằng giá trị đơn (chưa trừ phí sàn, affiliate). Hệ thống đang tự lấy dần từ Shopee (mỗi 10 phút).';
        }
        if ($d['missingCostCount'] > 0) {
            $miss = array_slice($d['missingCost'], 0, 5, true);
            $warns[] = num($d['missingCostCount']) . ' SKU bán ra chưa có <b>giá vốn</b> nên lãi chưa trừ giá vốn của chúng ('
                . e(implode(', ', array_map(static fn ($k, $v) => $k . ($v !== '' ? ' – ' . mb_strimwidth($v, 0, 40, '…') : ''), array_keys($miss), $miss)))
                . ($d['missingCostCount'] > 5 ? '…' : '') . '). Nhập ở <a class="gold" href="' . e(url('ql', ['e' => 'products', 'thieu_gia_von' => 1])) . '">Sản phẩm / SKU</a>.';
        }
        ?>
        <?php if ($warns): ?><div class="alert warn tta-warn"><?= icon('zap', 'ico sm') ?><div><?= implode('<br>', $warns) ?></div></div><?php endif; ?>

        <?php
        $roiTt = $s['cost'] > 0 ? $s['tt_rev'] / $s['cost'] : null;
        $roasReal = $s['cost'] > 0 ? $s['payout'] / $s['cost'] : null;
        $feeParts = array_filter([
            $fc['settled'] ? num($fc['settled']) . ' đơn đã quyết toán' : null,
            $fc['est'] ? num($fc['est']) . ' đơn Shopee ước tính' : null,
            $fc['avg'] ? num($fc['avg']) . ' đơn tạm tính theo TB 30 ngày (' . num((1 - (float) $d['avgRatio']) * 100, 1) . '%)' : null,
            $fc['none'] ? num($fc['none']) . ' đơn chưa có số' : null,
        ]);
        $feeNote = 'phí sàn + affiliate + vận chuyển từng đơn' . ($feeParts ? ': ' . implode(' · ', $feeParts) : '');
        $cards = [
            ['coins', 'Chi phí quảng cáo', $money($s['cost']), $pct($s['cost'], $s['payout']) . ' tiền về ví', ''],
            ['target', 'Doanh thu Shopee báo', $money($s['tt_rev']), num($s['tt_orders']) . ' đơn · ROI Shopee ' . $r2($roiTt) . ' (số Shopee tự ghi nhận cho quảng cáo)', ''],
            ['chart', 'Doanh thu tổng (khách trả)', $money($s['real_rev']), num(round($s['real_orders'])) . ' đơn · huỷ ' . num(round($s['cancelled'])) . ' (' . $pct($s['cancelled'], $s['real_orders'] + $s['cancelled']) . ')', ''],
            ['trending', 'Doanh thu thực (tiền về ví)', $money($s['payout']), $pct($s['payout'], $s['real_rev']) . ' doanh thu tổng', ''],
            ['target', 'ROAS thực / ROI Shopee', $r2($roasReal) . ' / ' . $r2($roiTt), 'ROAS thực = tiền về ví ÷ chi QC', ''],
            ['package', 'Giá vốn sản phẩm', $money($s['cogs']), $pct($s['cogs'], $s['payout']) . ' tiền về ví' . ($s['real_orders'] >= 1 ? ' · ' . $money($s['cogs'] / $s['real_orders']) . '/đơn' : ''), ''],
            ['store', 'Phí sàn thực ' . $pct($s['fee'], $s['real_rev']), $money($s['fee']), $feeNote, ''],
            ['file', 'Thuế VAT ' . num($set['vat_pct'], 0) . '%', $money($s['vat']), num($set['vat_pct'], 0) . '% giá trị đơn khách trả', ''],
            ['wallet', 'Lãi sau phí, vốn, QC, VAT', $money($s['profit']), $pct($s['profit'], $s['payout']) . ' tiền về ví', $s['profit'] >= 0 ? 'pos' : 'neg'],
        ];
        ?>
        <div class="tta-kpis">
            <?php foreach ($cards as [$ic, $lb, $val, $note, $tone]): ?>
                <div class="tta-kpi <?= $tone ?>">
                    <span class="tta-kpi-ico"><?= icon($ic, 'ico sm') ?></span>
                    <small><?= e($lb) ?></small>
                    <strong><?= e($val) ?></strong>
                    <em><?= e($note) ?></em>
                </div>
            <?php endforeach; ?>
        </div>

        <?php $idleN = $d['counts']['idle']; ?>
        <section class="panel tta-panel" data-tta-table="camp">
            <header class="tta-head">
                <h2><?= icon('megaphone') ?> Chiến dịch đang chạy</h2>
                <div class="tta-tools">
                    <div class="tta-chips" data-tta-chips>
                        <button type="button" class="on" data-f="all">Đang chạy <?= $d['counts']['all'] ?></button>
                        <button type="button" data-f="loss">Đang lỗ <?= $d['counts']['loss'] ?></button>
                        <button type="button" data-f="thin">Lãi mỏng <?= $d['counts']['thin'] ?></button>
                        <button type="button" data-f="good">Lãi tốt <?= $d['counts']['good'] ?></button>
                        <button type="button" data-f="up">Nên tăng <?= $d['counts']['up'] ?></button>
                        <?php if ($idleN): ?><button type="button" class="dim" data-f="idle" title="Chiến dịch không tiêu tiền trong khoảng ngày này">Không chạy <?= $idleN ?></button><?php endif; ?>
                    </div>
                    <input type="search" class="tta-q" data-tta-q placeholder="Tìm chiến dịch…">
                </div>
            </header>
            <div class="tta-wrap">
                <table class="tbl tta-tbl tta-camp">
                    <thead><tr>
                        <th data-sort="s">Chiến dịch</th>
                        <th class="num" data-sort="n">Ngân sách<small>ROAS mục tiêu</small></th>
                        <th class="num" data-sort="n">Chi QC<small>% doanh thu</small></th>
                        <th class="num" data-sort="n">Doanh thu Shopee báo<small>đơn · ROI Shopee</small></th>
                        <th class="num" data-sort="n">Doanh thu tổng<small>khách trả · đơn</small></th>
                        <th class="num" data-sort="n">Doanh thu thực<small>tiền về ví · phí</small></th>
                        <th class="num" data-sort="n">ROAS thực<small>hoà vốn · ROI cần</small></th>
                        <th class="num" data-sort="n">Lãi ước tính</th>
                        <th>Nhận định</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($d['campaigns'] as $c):
                        [$vl, $vt] = $verdicts[$c['verdict']]; $on = $c['status'] === 'ENABLE'; $left = ShopeeAds::MAX_EDITS_PER_DAY - $c['edits'];
                        $idle = $c['verdict'] === 'idle';
                        $name = trim((string) $c['name']) !== '' && $c['name'] !== $c['id'] ? $c['name'] : 'Chiến dịch #' . substr((string) $c['id'], -6); ?>
                        <tr data-f="<?= e($c['verdict']) ?>" data-q="<?= e(mb_strtolower($name . ' ' . $c['id'] . ' ' . implode(' ', array_keys($c['groups'])))) ?>"<?= $idle ? ' hidden' : '' ?>>
                            <td class="tta-name" data-v="<?= e($name) ?>">
                                <div class="tta-n1">
                                    <b title="#<?= e($c['id']) ?>"><?= e($name) ?></b>
                                    <span class="pill <?= $on ? 'ok' : 'info' ?>"><?= $on ? 'Đang chạy' : ($c['status'] === 'DISABLE' ? 'Tạm dừng' : e(['ENDED' => 'Đã kết thúc', 'DELETED' => 'Đã xoá', 'CLOSED' => 'Đã đóng'][$c['status']] ?? ($c['status'] ?: '—'))) ?></span>
                                    <?php if ($c['type'] !== ''): ?><span class="pill gold"><?= $c['type'] === 'AUTO' ? 'Tự động' : 'Thủ công' ?></span><?php endif; ?>
                                    <?php if ($canEdit && in_array($c['status'], ['ENABLE', 'DISABLE'], true)): ?>
                                        <form method="post" action="<?= e(url('shopee-ads-edit')) ?>" class="inline"><?= $hidden() ?>
                                            <input type="hidden" name="campaign_id" value="<?= e($c['id']) ?>"><input type="hidden" name="field" value="status"><input type="hidden" name="value" value="<?= $on ? 'DISABLE' : 'ENABLE' ?>">
                                            <button class="linkbtn" type="submit" <?= $left <= 0 ? 'disabled title="Đã sửa 6 lần hôm nay"' : '' ?>><?= $on ? 'Tạm dừng' : 'Bật lại' ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <?php if ($c['groups']): ?>
                                    <div class="tta-groups">
                                        <?php arsort($c['groups']); foreach ($c['groups'] as $g => $share): ?>
                                            <span class="tta-g"><?= e($g) ?><?= $share < 0.995 ? ' <i>' . num($share * 100) . '%</i>' : '' ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="num" data-l="Ngân sách · ROAS mục tiêu" data-v="<?= (float) ($c['budget'] ?? 0) ?>">
                                <span class="tta-ed"><?= $money($c['budget']) ?><?= $canEdit ? $edit($c, 'budget', 'Ngân sách ngày (đ)', $c['budget'] !== null ? num(round($c['budget'])) : '', 'numeric', $left) : '' ?></span>
                                <span class="tta-ed sub">ROI <?= $r2($c['roas_bid']) ?><?= $canEdit ? $edit($c, 'roas_bid', 'ROAS mục tiêu', $c['roas_bid'] !== null ? num($c['roas_bid'], 2) : '', 'decimal', $left) : '' ?></span>
                            </td>
                            <td class="num" data-l="Chi QC" data-v="<?= $c['cost'] ?>"><b><?= $money($c['cost']) ?></b><small><?= $pct($c['cost'], $c['payout']) ?></small></td>
                            <td class="num" data-l="Shopee báo" data-v="<?= $c['tt_rev'] ?>"><?= $money($c['tt_rev']) ?><small><?= num($c['tt_orders']) ?> đơn · ROI <b class="gold-t"><?= $r2($c['roi_tt']) ?></b></small></td>
                            <td class="num" data-l="Doanh thu tổng" data-v="<?= $c['real_rev'] ?>"><?= $money($c['real_rev']) ?><small><?= num(round($c['real_orders'])) ?> đơn<?= round($c['cancelled']) > 0 ? ' · huỷ ' . num(round($c['cancelled'])) : '' ?></small></td>
                            <td class="num" data-l="Tiền về ví" data-v="<?= $c['payout'] ?>"><b><?= $money($c['payout']) ?></b><small>phí <?= $pct($c['real_rev'] - $c['payout'], $c['real_rev']) ?></small></td>
                            <td class="num" data-l="ROAS thực" data-v="<?= (float) ($c['roas_real'] ?? 0) ?>"><b class="<?= $c['roas_real'] !== null && $c['breakeven'] !== null ? ($c['roas_real'] >= $c['breakeven'] ? 'up' : 'down') : '' ?>"><?= $r2($c['roas_real']) ?></b><small>hoà vốn <?= $r2($c['breakeven']) ?> · cần <?= $r2($c['roi_need']) ?></small></td>
                            <td class="num" data-l="Lãi ước tính" data-v="<?= $c['profit'] ?>"><b class="<?= $c['profit'] >= 0 ? 'up' : 'down' ?>"><?= $money($c['profit']) ?></b><?php if ($c['profit_pct'] !== null): ?><small><?= num($c['profit_pct']) ?>%</small><?php endif; ?></td>
                            <td class="tta-verdict" data-l="Nhận định">
                                <span class="pill <?= $vt ?>"><?= e($vl) ?></span>
                                <?php if ($c['tip']): ?><div class="tta-tip"><?= e($c['tip']) ?></div><?php endif; ?>
                                <?php if ($canEdit && $c['suggest'] !== null): ?>
                                    <form method="post" action="<?= e(url('shopee-ads-edit')) ?>" class="inline"><?= $hidden() ?>
                                        <input type="hidden" name="campaign_id" value="<?= e($c['id']) ?>"><input type="hidden" name="field" value="roas_bid"><input type="hidden" name="value" value="<?= e((string) $c['suggest']) ?>">
                                        <button class="btn-ghost xs" type="submit" <?= $left <= 0 ? 'disabled title="Đã sửa 6 lần hôm nay"' : '' ?>>Áp dụng ROAS <?= num($c['suggest'], 1) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$d['campaigns']): ?>
                        <tr><td colspan="9" class="tta-empty"><?= $accounts ? 'Chưa có chiến dịch quảng cáo Shopee nào. Hệ thống tự lấy từ Shopee mỗi 10 phút.' : 'Kết nối shop Shopee để xem chiến dịch.' ?></td></tr>
                    <?php endif; ?>
                    <tr class="tta-none" hidden><td colspan="9" class="tta-empty"><?= $d['campaigns'] && !$d['counts']['all'] ? 'Không có chiến dịch nào tiêu tiền trong khoảng ngày này.' : 'Không có chiến dịch nào khớp bộ lọc.' ?></td></tr>
                    </tbody>
                    <?php if ($d['counts']['all']): ?>
                    <tfoot><tr>
                        <td class="tta-name"><b>Tổng <?= $d['counts']['all'] ?> chiến dịch đang chạy</b></td>
                        <td class="num" data-l="Ngân sách"><?= $money($s['budget']) ?></td>
                        <td class="num" data-l="Chi QC"><b><?= $money($s['cost']) ?></b></td>
                        <td class="num" data-l="Shopee báo"><?= $money($s['tt_rev']) ?><small><?= num($s['tt_orders']) ?> đơn · ROI <b class="gold-t"><?= $r2($roiTt) ?></b></small></td>
                        <td class="num" data-l="Doanh thu tổng"><b><?= $money($s['real_rev']) ?></b><small><?= num(round($s['real_orders'])) ?> đơn</small></td>
                        <td class="num" data-l="Tiền về ví"><b><?= $money($s['payout']) ?></b><small>phí <?= $pct($s['fee'], $s['real_rev']) ?></small></td>
                        <td class="num" data-l="ROAS thực"><b><?= $r2($roasReal) ?></b></td>
                        <td class="num" data-l="Lãi ước tính"><b class="<?= $s['profit'] >= 0 ? 'up' : 'down' ?>"><?= $money($s['profit']) ?></b></td>
                        <td class="tta-verdict"></td>
                    </tr></tfoot>
                    <?php endif; ?>
                </table>
            </div>
            <details class="tta-note">
                <summary>Cách tính</summary>
                <p>Doanh thu thực = tiền về ví của từng đơn Shopee (trừ đơn huỷ và chưa thanh toán), đã trừ phí sàn, phí thanh toán, affiliate, vận chuyển theo đúng từng đơn: đơn đã quyết toán lấy số thật, đơn chưa quyết toán lấy số Shopee ước tính, đơn chưa có số thì tạm tính theo tỉ lệ tiền về ví thực trung bình 30 ngày gần nhất.
                    Tiền về ví / đơn / giá vốn của mỗi nhóm sản phẩm được chia cho các chiến dịch theo tỉ lệ doanh thu Shopee báo của nhóm đó.
                    Hoà vốn = tiền về ví ÷ (tiền về ví − giá vốn − VAT <?= num($set['vat_pct'], 0) ?>% giá trị đơn). "ROI cần" = ROI Shopee phải báo để chiến dịch hoà vốn.
                    Gợi ý ROAS mục tiêu = ROI cần × 1,2 (chừa ~20% lãi). Mỗi chiến dịch sửa tối đa <?= ShopeeAds::MAX_EDITS_PER_DAY ?> lần/ngày vì sửa liên tục làm Shopee phải học lại.
                    Chiến dịch không tiêu tiền trong khoảng ngày được ẩn, bấm "Không chạy" để xem.
                    <?php if (!$d['hasSpu'] && $d['counts']['all']): ?><br><b>Chưa có số liệu theo sản phẩm từ Shopee:</b> đang chia doanh thu thực theo danh sách sản phẩm của từng chiến dịch.<?php endif; ?></p>
            </details>
        </section>

        <?php $hourly = $d['hourly']; $dayCost = array_sum(array_column($hourly, 'cost')); $nowH = $to === $today ? (int) date('G') : 23; ?>
        <div class="tta-two">
            <section class="panel tta-panel" data-tta-table="spu" data-page-size="12">
                <header class="tta-head">
                    <h2><?= icon('package') ?> Theo sản phẩm</h2>
                    <div class="tta-tools">
                        <input type="search" class="tta-q" data-tta-q placeholder="Tìm sản phẩm, nhóm…">
                    </div>
                </header>
                <div class="tta-wrap">
                    <table class="tbl tta-tbl tta-spu">
                        <thead><tr>
                            <th data-sort="s">Sản phẩm</th><th data-sort="s">Nhóm</th>
                            <th class="num" data-sort="n">Chi QC</th><th class="num" data-sort="n">Doanh thu Shopee</th><th class="num" data-sort="n">Đơn</th><th class="num" data-sort="n">ROI</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($d['spu'] as $p): $gname = $d['groups'][$p['group_id']] ?? ''; ?>
                            <tr data-q="<?= e(mb_strtolower($p['title'] . ' ' . $p['product_id'] . ' ' . $gname . ' ' . $p['campaigns'])) ?>">
                                <td class="tta-name" data-v="<?= e($p['title']) ?>" title="<?= e($p['title'] . ' · ' . $p['campaigns']) ?>"><b class="tta-clip"><?= e($p['title']) ?></b><small class="muted">#<?= e($p['product_id']) ?></small></td>
                                <td data-l="Nhóm" data-v="<?= e($gname) ?>">
                                    <form method="post" action="<?= e(url('shopee-ads-group')) ?>" data-autosubmit><?= $hidden() ?>
                                        <input type="hidden" name="product_id" value="<?= e($p['product_id']) ?>">
                                        <select name="group_id" aria-label="Nhóm sản phẩm" <?= $canEdit ? '' : 'disabled' ?>>
                                            <option value="0">— chưa ghép —</option>
                                            <?php foreach ($d['groups'] as $gid => $gn): ?><option value="<?= (int) $gid ?>" <?= (int) $gid === $p['group_id'] ? 'selected' : '' ?>><?= e($gn) ?></option><?php endforeach; ?>
                                        </select>
                                    </form>
                                </td>
                                <td class="num" data-l="Chi QC" data-v="<?= $p['cost'] ?>"><?= $money($p['cost']) ?></td>
                                <td class="num" data-l="Doanh thu Shopee" data-v="<?= $p['tt_rev'] ?>"><?= $money($p['tt_rev']) ?></td>
                                <td class="num" data-l="Đơn" data-v="<?= $p['orders'] ?>"><?= num($p['orders']) ?></td>
                                <td class="num" data-l="ROI" data-v="<?= (float) ($p['roi'] ?? 0) ?>"><b class="gold-t"><?= $r2($p['roi']) ?></b></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$d['spu']): ?><tr><td colspan="6" class="tta-empty">Chưa có số liệu theo sản phẩm trong khoảng ngày này.</td></tr><?php endif; ?>
                        <tr class="tta-none" hidden><td colspan="6" class="tta-empty">Không có sản phẩm nào khớp.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="tta-foot">
                    <?php if ($canEdit): ?>
                        <form method="post" action="<?= e(url('shopee-ads-group-add')) ?>" class="tta-add"><?= $hidden() ?>
                            <input name="name" maxlength="120" required placeholder="Tên nhóm mới, VD: Data Mụn"><button class="btn-ghost sm" type="submit"><?= icon('plus', 'ico sm') ?> Thêm nhóm</button>
                        </form>
                    <?php endif; ?>
                    <nav class="tta-pager" data-tta-pager hidden></nav>
                </div>
            </section>

            <section class="panel tta-panel" data-tta-table="hour">
                <header class="tta-head"><h2><?= icon('clock') ?> Theo giờ <small>ngày <?= e($dmy($to)) ?></small></h2></header>
                <div class="tta-wrap">
                    <table class="tbl tta-tbl tta-hour">
                        <thead><tr><th data-sort="n">Giờ</th><th class="num" data-sort="n">Chi QC</th><th class="num" data-sort="n">Lũy kế</th><th class="num" data-sort="n">Doanh thu</th><th class="num" data-sort="n">Đơn</th><th class="num" data-sort="n">ROI</th></tr></thead>
                        <tbody>
                        <?php $first = null; foreach ($hourly as $h => $row) { if ($row['has']) { $first = $h; break; } } ?>
                        <?php if ($first === null || $dayCost <= 0): ?>
                            <tr><td colspan="6" class="tta-empty">Chưa có chi tiêu quảng cáo trong ngày <?= e($dmy($to)) ?>.</td></tr>
                        <?php else: $cum = 0.0; foreach ($hourly as $h => $row): if ($h > $nowH) { break; } $cum += $row['cost']; if ($h < $first) { continue; } ?>
                            <tr<?= $row['cost'] > 0 || $row['rev'] > 0 ? '' : ' class="tta-z"' ?>>
                                <td class="tta-h" data-v="<?= $h ?>"><b><?= $h ?>h</b></td>
                                <td class="num" data-l="Chi QC" data-v="<?= $row['cost'] ?>"><?= $row['cost'] > 0 ? $money($row['cost']) : '<span class="muted">—</span>' ?></td>
                                <td class="num" data-l="Lũy kế" data-v="<?= $cum ?>"><?= $money($cum) ?><span class="tta-bar-mini"><i style="width:<?= round($cum / $dayCost * 100) ?>%"></i></span></td>
                                <td class="num" data-l="Doanh thu" data-v="<?= $row['rev'] ?>"><?= $row['rev'] > 0 ? $money($row['rev']) : '<span class="muted">—</span>' ?></td>
                                <td class="num" data-l="Đơn" data-v="<?= $row['orders'] ?>"><?= $row['orders'] ?: '<span class="muted">—</span>' ?></td>
                                <td class="num" data-l="ROI" data-v="<?= $row['cost'] > 0 ? $row['rev'] / $row['cost'] : 0 ?>"><?= $row['cost'] > 0 ? '<b class="gold-t">' . num($row['rev'] / $row['cost'], 2) . '</b>' : '<span class="muted">—</span>' ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <section class="panel tta-panel">
            <header class="tta-head"><h2><?= icon('settings') ?> Cài đặt tính lãi</h2></header>
            <?php if ($canEdit): ?>
                <form method="post" action="<?= e(url('shopee-ads-settings')) ?>" class="tta-set"><?= $hidden() ?>
                    <label>Thuế VAT (% doanh thu)<input name="vat_pct" inputmode="decimal" value="<?= e(num($set['vat_pct'], 0)) ?>"></label>
                    <button class="btn-gold sm" type="submit">Lưu</button>
                </form>
            <?php else: ?>
                <p class="muted">VAT <?= num($set['vat_pct'], 0) ?>%. Chỉ quản lý được sửa.</p>
            <?php endif; ?>
            <p class="tta-hint">VAT dùng chung với trang Quảng cáo Shopee. Phí sàn không cần nhập: lấy theo từng đơn từ Shopee (tiền về ví)<?= $d['finAt'] ? ', cập nhật lúc ' . e(date('H:i d/m', $d['finAt'])) : '' ?>.</p>
        </section>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/tiktok-ads.js')) ?>" defer></script>

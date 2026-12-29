<?php
/**
 * Phân tích từng sàn: khung Số liệu chính + Phân tích GMV như Seller Center, kèm số thực CRM tính (huỷ, hoàn, tiền về ví).
 * @var string $san @var string $from @var string $to @var array $shops @var ?array $shop @var ?array $r @var ?string $error
 * @var bool $money được xem tiền về ví, lãi @var ?array $mk @var ?array $state @var array $img
 */
$tt = $san === 'tiktok';
$pf = $tt ? 'TikTok Shop' : 'Shopee';
$today = date('Y-m-d');
$ago = static fn (int $n): string => date('Y-m-d', strtotime("-$n day"));
$presets = ['Hôm nay' => [$today, $today], 'Hôm qua' => [$ago(1), $ago(1)], '7 ngày' => [$ago(6), $today], '28 ngày' => [$ago(27), $today], 'Tháng này' => [date('Y-m-01'), $today],
    'Tháng trước' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))]];
$q = ['san' => $san, 'from' => $from, 'to' => $to] + (count($shops) > 1 && $shop ? ['shop' => $shop['id']] : []);
$link = static fn (array $o): string => url('phan-tich-san', array_filter($o + $q, static fn ($v) => $v !== null && $v !== ''));
$d = static fn (string $x): string => date('d/m/Y', strtotime($x));
$span = static fn (string $a, string $b): string => $a === $b ? $d($a) : $d($a) . ' - ' . $d($b);
$vnd = static fn (float $v): string => num(round($v)) . 'đ';
$pct = static fn (float $a, float $b): string => $b > 0 ? num(100 * $a / $b, 1) . '%' : '—';
// $bad = true: tăng là xấu (đơn huỷ)
$chg = static function (float $a, float $b, bool $bad = false): string {
    if ($b <= 0) {
        return $a > 0 ? '<span class="bh-chg">kỳ trước chưa có</span>' : '<span class="bh-chg">—</span>';
    }
    $p = ($a - $b) / $b * 100;
    return '<span class="bh-chg ' . (($p >= 0) !== $bad ? 'up' : 'down') . '">' . ($p >= 0 ? '▲ ' : '▼ ') . num(abs($p), 1) . '%</span>';
};
?>
<div class="dash tta pts">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('chart') ?></span>
            <div>
                <h1>Phân tích <span><?= e($pf) ?></span></h1>
                <p>Số liệu như Seller Center, kèm số thực CRM tính sau đơn huỷ, hoàn tiền và phí sàn.</p>
            </div>
        </div>
        <div class="tta-top-r">
            <a class="btn-ghost sm" href="<?= e(url('tong-quan')) ?>"><?= icon('arrow-left', 'ico sm') ?> Tổng quan</a>
            <?php if ($r): ?><a class="btn-ghost sm" href="<?= e(url('phan-tich-san-csv', $q)) ?>"><?= icon('download', 'ico sm') ?> Xuất CSV</a><?php endif; ?>
        </div>
    </header>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

    <nav class="spm-san" aria-label="Chọn sàn">
        <?php foreach (['tiktok' => ['tt', 'video', 'TikTok Shop'], 'shopee' => ['sp', 'cart', 'Shopee']] as $k => [$cls, $ic, $lb]): ?>
            <a class="<?= $cls . ($san === $k ? ' on' : '') ?>" href="<?= e($link(['san' => $k, 'shop' => null])) ?>"<?= $san === $k ? ' aria-current="page"' : '' ?>><?= icon($ic, 'ico sm') ?> <?= $lb ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if (!$shop && !$error): ?>
        <section class="panel" style="text-align:center;padding:36px 20px">
            <?= icon('link', 'ico gold') ?>
            <h2 style="margin:10px 0 6px">Chưa kết nối shop <?= e($pf) ?></h2>
            <p class="muted"><?= $tt ? 'Kết nối shop để số liệu tự hiện ở đây.' : 'Shopee cần duyệt tài khoản nhà phát triển trước. Kết nối shop xong, số liệu Shopee tự hiện ở đây.' ?></p>
            <a class="btn-gold" href="<?= e(url($san)) ?>">Mở trang <?= e($pf) ?></a>
        </section>
    <?php endif; ?>

    <?php if ($r):
        $C = $r['cur']; $P = $r['prev']; $t = $C['t']; $p = $P['t'];
        $aov = static fn (array $x): float => $x['orders'] > 0 ? $x['gmv'] / $x['orders'] : 0.0;
        $cmpText = $span($r['pFrom'], $r['pTo']) . ($r['live'] ? ' tới cùng giờ này' : '');
        // Ô số: khoá => [nhãn, giá trị, kỳ trước, tiền?, tăng là xấu?]; bấm để bật / tắt đường trên biểu đồ
        $cards = [
            'gmv' => ['GMV', $t['gmv'], $p['gmv'], true, false], 'units' => ['Số món bán ra', $t['units'], $p['units'], false, false],
            'sku_orders' => ['Đơn hàng SKU', $t['sku_orders'], $p['sku_orders'], false, false], 'orders' => ['Số đơn hàng', $t['orders'], $p['orders'], false, false],
            'cancel' => ['Đơn huỷ', $t['cancel'], $p['cancel'], false, true], 'rev' => ['Khách trả (trừ huỷ)', $t['rev'], $p['rev'], true, false],
        ] + ($money ? ['payout' => ['Tiền về ví', $t['payout'], $p['payout'], true, false]] : []);
        $color = ['gmv' => '#f2c351', 'units' => '#4c8dff', 'sku_orders' => '#b06bff', 'orders' => '#3ecf8e', 'cancel' => '#ff5c6c', 'rev' => '#ff7a59', 'payout' => '#35d0c8'];
        $on = ['gmv', 'units'];
        $nowH = $r['hourly'] && $r['live'] ? (int) date('G') : 99;
        $sets = [];
        foreach ($cards as $k => [$lb, , , $isVnd]) {
            foreach ([[$C['s'], ''], [$P['s'], '55']] as [$ser, $alpha]) {
                $vals = array_map(static fn ($v) => round($v[$k]), array_values($ser));
                if ($alpha === '') { foreach ($vals as $i => $_) { if ($i > $nowH) { $vals[$i] = null; } } }
                $sets[] = ['type' => 'line', 'kaKey' => $k, 'label' => $lb . ($alpha === '' ? '' : ' (kỳ trước)'), 'fmt' => $isVnd ? 'vnd' : 'num', 'yAxisID' => $isVnd ? 'y' : 'y1', 'data' => $vals,
                    'borderColor' => $color[$k] . $alpha, 'backgroundColor' => $color[$k] . $alpha, 'borderWidth' => $alpha === '' ? 2.5 : 2, 'borderDash' => $alpha === '' ? [] : [5, 4], 'hidden' => !in_array($k, $on, true)];
            }
        }
        $labels = array_map(static fn ($k) => $r['hourly'] ? sprintf('%02d:00', $k) : date('d/m', strtotime((string) $k)), array_keys($C['s']));
    ?>
    <section class="panel tta-bar">
        <div class="tta-bar-row">
            <nav class="tta-presets">
                <?php foreach ($presets as $lb => [$a, $b]): ?><a class="<?= $a === $from && $b === $to ? 'on' : '' ?>" href="<?= e($link(['from' => $a, 'to' => $b])) ?>"><?= e($lb) ?></a><?php endforeach; ?>
            </nav>
            <form method="get" action="/" class="tta-range">
                <input type="hidden" name="p" value="phan-tich-san"><input type="hidden" name="san" value="<?= e($san) ?>">
                <?php if (count($shops) > 1): ?><select name="shop" aria-label="Gian hàng" onchange="this.form.submit()"><?php foreach ($shops as $s): ?><option value="<?= e($s['id']) ?>" <?= $s['id'] === $shop['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select><?php endif; ?>
                <input type="date" name="from" value="<?= e($from) ?>" max="<?= e($today) ?>" aria-label="Từ ngày"><span class="muted">→</span>
                <input type="date" name="to" value="<?= e($to) ?>" max="<?= e($today) ?>" aria-label="Đến ngày">
                <button class="btn-gold sm" type="submit">Xem</button>
            </form>
        </div>
    </section>

    <section class="panel tta-panel" data-pts>
        <header class="pts-h"><div><h2>Số liệu chính</h2><small class="muted"><?= e($shop['name']) ?> · <?= e($span($from, $to)) ?> · so sánh với <?= e($cmpText) ?></small></div>
            <small class="muted">Bấm vào ô để bật / tắt đường trên biểu đồ</small></header>
        <?php if (!empty($history) && $r['pFrom'] < ($hf = date('Y-m-d', $history['from']))): ?>
            <p class="bh-note gold">Đơn Shopee mới có từ <?= e(date('d/m/Y', $history['from'])) ?><?= $history['done'] ? '' : ', đơn cũ hơn đang tải dần' ?>. <?= $from < $hf ? 'Kỳ này còn thiếu đơn nên doanh thu và lãi thấp hơn thật, chưa dùng để so sánh.' : 'Kỳ trước còn thiếu đơn nên phần trăm tăng giảm chưa đúng.' ?></p>
        <?php endif; ?>
        <div class="pts-cards">
            <?php foreach ($cards as $k => [$lb, $v, $pv, $isVnd, $bad]): $is = in_array($k, $on, true); ?>
                <button type="button" class="pts-card" data-pts-card="<?= e($k) ?>" aria-pressed="<?= $is ? 'true' : 'false' ?>" style="--c:<?= $color[$k] ?>">
                    <span><?= e($lb) ?><i><?= icon('check', 'ico xs') ?></i></span>
                    <strong><?= $isVnd ? $vnd($v) : num($v) ?></strong>
                    <?= $chg((float) $v, (float) $pv, $bad) ?>
                </button>
            <?php endforeach; ?>
            <div class="pts-card off"><span>GMV trung bình / đơn</span><strong><?= $vnd($aov($t)) ?></strong><?= $chg($aov($t), $aov($p)) ?></div>
        </div>
        <?php if ($r['hourly'] && $r['live']): ?><p class="bh-note">Cả ngày hôm qua: GMV <?= $vnd($P['full']['gmv']) ?>, <?= num($P['full']['units']) ?> món, <?= num($P['full']['orders']) ?> đơn.</p><?php endif; ?>
        <?= ka_chart('pts-main', ['type' => 'line', 'data' => ['labels' => $labels, 'datasets' => $sets], 'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => [
            'x' => ['ticks' => ['autoSkip' => true]],
            'y' => ['position' => 'left', 'beginAtZero' => true, 'fmt' => 'vnd', 'display' => 'auto', 'ticks' => ['maxTicksLimit' => 6]],
            'y1' => ['position' => 'right', 'beginAtZero' => true, 'fmt' => 'num', 'display' => 'auto', 'grid' => ['display' => false], 'ticks' => ['precision' => 0, 'maxTicksLimit' => 6]],
        ]]], 300) ?>
        <p class="pts-legend" data-pts-legend><?php foreach ($cards as $k => [$lb]): ?><span data-k="<?= e($k) ?>"<?= in_array($k, $on, true) ? '' : ' hidden' ?>><i style="background:<?= $color[$k] ?>"></i><?= e($lb) ?><i style="background:<?= $color[$k] ?>55"></i>kỳ trước</span><?php endforeach; ?></p>
        <small class="muted">GMV tính như Seller Center: giá bán sau giảm giá, gồm cả đơn đặt rồi huỷ và đơn chờ thanh toán.<?= $C['free'] ? ' Không đếm ' . num($C['free']) . ' đơn 0đ (hàng mẫu).' : '' ?> Đơn <?= $pf ?> về CRM mỗi 10 phút.</small>
    </section>

    <?php if ($money):
        $gap = $t['rev'] - $t['payout'];
        $F = $C['fin']; $R = $C['refund']; $sold = $t['orders'] - $t['cancel'] - $C['unpaid'];
        $noFin = $F['none'];
    ?>
    <section class="panel tta-panel" id="so-thuc">
        <?= ph('wallet', 'Số thực CRM tính', data_tag(true)) ?>
        <div class="pts-real">
            <dl class="pts-flow">
                <div><dt>GMV sàn báo <small><?= num($t['orders']) ?> đơn</small></dt><dd><?= $vnd($t['gmv']) ?></dd></div>
                <div class="minus"><dt>Đơn huỷ <small><?= num($t['cancel']) ?> đơn, <?= $pct($t['cancel'], $t['orders']) ?> số đơn</small></dt><dd><?= $t['cancel_gmv'] > 0 ? '−' : '' ?><?= $vnd($t['cancel_gmv']) ?></dd></div>
                <?php if ($C['unpaid']): ?><div class="minus"><dt>Đơn chờ thanh toán <small><?= num($C['unpaid']) ?> đơn</small></dt><dd>−<?= $vnd($t['unpaid_gmv']) ?></dd></div><?php endif; ?>
                <div class="sum"><dt>Khách trả <small><?= num($sold) ?> đơn</small></dt><dd><?= $vnd($t['rev']) ?></dd></div>
                <div class="minus"><dt>Phí sàn, affiliate, vận chuyển, hàng hoàn <small><?= $pct($gap, $t['rev']) ?> khách trả</small></dt><dd><?= $gap > 0 ? '−' : '' ?><?= $vnd($gap) ?></dd></div>
                <div class="sum gold"><dt>Tiền về ví <small><?= $pct($t['payout'], $t['rev']) ?> khách trả</small></dt><dd><?= $vnd($t['payout']) ?></dd></div>
                <?php if ($mk): ?>
                    <div class="minus"><dt>Chi quảng cáo</dt><dd>−<?= $vnd($mk['cost']) ?></dd></div>
                    <div class="minus"><dt>Giá vốn<?= $mk['missing_cost'] > 0 ? ' <small>' . num($mk['missing_cost']) . ' SKU chưa nhập giá vốn</small>' : '' ?></dt><dd>−<?= $vnd($mk['cogs']) ?></dd></div>
                    <div class="minus"><dt>Thuế VAT <?= num($mk['vat_pct']) ?>%</dt><dd>−<?= $vnd($mk['vat']) ?></dd></div>
                    <div class="sum <?= $mk['profit'] >= 0 ? 'pos' : 'neg' ?>"><dt>Lãi còn lại</dt><dd><?= $vnd($mk['profit']) ?></dd></div>
                <?php endif; ?>
            </dl>
            <div class="pts-side">
                <h3>Tiền về ví gồm</h3>
                <ul>
                    <li><span>Đã quyết toán (số thật) <small><?= num($F['settled']) ?> đơn</small></span><b><?= $vnd($F['settled_amt']) ?></b></li>
                    <li><span>Sàn ước tính, chưa quyết toán <small><?= num($F['est']) ?> đơn</small></span><b><?= $vnd($F['est_amt']) ?></b></li>
                    <?php if ($F['avg']): ?><li><span>Sàn chưa có số, tạm tính theo tỉ lệ 30 ngày <small><?= num($F['avg']) ?> đơn</small></span><b><?= $vnd($F['avg_amt']) ?></b></li><?php endif; ?>
                    <?php if ($noFin): ?><li class="bad-t"><span><?= num($noFin) ?> đơn chưa có số tiền về ví, đang tính bằng tiền khách trả</span></li><?php endif; ?>
                </ul>
                <h3>Hoàn tiền và phí sàn đã trừ</h3>
                <ul>
                    <li><span>Hàng hoàn, hoàn tiền <small><?= $R['known'] ? ($tt ? num($R['orders']) . ' đơn hoàn trong ' . num($R['known']) . ' đơn đã quyết toán' : num($R['orders']) . ' đơn đang trả hàng') : ($F['settled'] ? 'đang tải số hoàn của ' . num($F['settled']) . ' đơn đã quyết toán từ TikTok' : 'chưa có đơn nào quyết toán xong nên chưa biết số hoàn') ?></small></span><b><?= $R['known'] ? $vnd($R['amount']) : '—' ?></b></li>
                    <li><span>Phí sàn và thuế sàn thu</span><b><?= $vnd($C['fee']['fee']) ?></b></li>
                    <li><span>Hoa hồng affiliate</span><b><?= $vnd($C['fee']['affiliate']) ?></b></li>
                    <li><span>Vận chuyển</span><b><?= $vnd($C['fee']['shipping']) ?></b></li>
                </ul>
                <small class="muted">Phần phí lấy từ <?= num($F['settled'] + $F['est']) ?> đơn sàn đã báo số. Tổng khớp trang <a class="gold" href="<?= e(url($tt ? 'tiktok-ads' : 'shopee-ads', ['from' => $from, 'to' => $to])) ?>">Quảng cáo</a>.</small>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($tt):
        $affT = array_sum($C['aff']); $affP = array_sum($P['aff']);
        $types = ['LIVE' => ['LIVE', '#35d0c8'], 'VIDEO' => ['Video', '#f2c351'], 'SHOWCASE' => ['Giỏ hàng / Showcase', '#b06bff'], 'SHOP' => ['Thẻ sản phẩm', '#4c8dff']];
        $other = array_diff_key($C['aff'] + $P['aff'], $types);
        $src = [];
        foreach ($types as $k => [$lb, $cl]) { $src[] = ['Liên kết · ' . $lb, $C['aff'][$k] ?? 0.0, $P['aff'][$k] ?? 0.0, $cl]; }
        if ($other) { $src[] = ['Liên kết · khác', array_sum(array_intersect_key($C['aff'], $other)), array_sum(array_intersect_key($P['aff'], $other)), '#9aa6c2']; }
        $src[] = ['Không qua liên kết', max(0.0, $t['gmv'] - $affT), max(0.0, $p['gmv'] - $affP), '#ff7a59'];
        $pc = $r['perf']; $pp = $r['perfPrev'];
        $donut = static fn (string $id, array $rows, float $tot): string => ka_chart($id, ['type' => 'doughnut', 'data' => ['labels' => $tot > 0 ? array_column($rows, 0) : ['Chưa có đơn'],
            'datasets' => [['label' => 'GMV', 'fmt' => 'vnd', 'data' => $tot > 0 ? array_map(static fn ($x) => round($x[1]), $rows) : [1], 'backgroundColor' => $tot > 0 ? array_column($rows, 3) : ['#22304d'], 'borderColor' => '#0b1428', 'borderWidth' => 3]]],
            'center' => ['big' => money_short($tot), 'small' => 'GMV'], 'options' => ['plugins' => ['legend' => ['display' => false]]]], 210);
        $list = static function (array $rows, float $tot) use ($vnd, $pct, $chg): void { ?>
            <ul class="pts-src"><?php foreach ($rows as [$lb, $v, $pv, $cl]): if ($v <= 0 && $pv <= 0) { continue; } ?>
                <li><span><i style="background:<?= $cl ?>"></i><?= e($lb) ?> <small>đóng góp <?= $pct($v, $tot) ?></small></span><b><?= $vnd($v) ?></b><?= $chg($v, $pv) ?></li>
            <?php endforeach; ?></ul>
        <?php };
    ?>
    <section class="panel tta-panel" data-pts-tabs>
        <header class="bh-head pts-h"><h2>Phân tích GMV</h2><nav class="bh-tabs"><button type="button" class="on" data-tab="nguon">Theo nguồn đơn hàng</button><button type="button" data-tab="noi-dung">Theo loại nội dung</button></nav></header>
        <div data-pane="nguon">
            <p class="bh-note">Khớp từng đơn với đơn liên kết (KOC) TikTok trả về. Đơn liên kết: <?= $vnd($affT) ?> (<?= $pct($affT, $t['gmv']) ?> GMV) <?= $chg($affT, $affP) ?></p>
            <div class="pts-split"><?= $donut('pts-nguon', $src, $t['gmv']) ?><?php $list($src, $t['gmv']); ?></div>
        </div>
        <div data-pane="noi-dung" hidden>
            <?php if ($pc):
                $ct = [];
                foreach (MarketAnalytics::CONTENT as $k => $lb) { $ct[] = [$lb, $pc['types'][$k] ?? 0.0, $pp['types'][$k] ?? 0.0, ['LIVE' => '#35d0c8', 'VIDEO' => '#f2c351', 'PRODUCT_CARD' => '#4c8dff'][$k]]; }
                foreach (array_diff_key($pc['types'], MarketAnalytics::CONTENT) as $k => $v) { $ct[] = [ucfirst(strtolower((string) $k)), $v, $pp['types'][$k] ?? 0.0, '#9aa6c2']; } ?>
                <p class="bh-note">Số TikTok Analytics trả về: GMV <?= $vnd($pc['gmv']) ?>, <?= num($pc['views']) ?> lượt hiển thị sản phẩm, <?= num($pc['page_views']) ?> lượt xem trang sản phẩm<?= $pc['buyers'] !== null ? ', ' . num($pc['buyers']) . ' khách mua' : '' ?>.<?= $pp ? '' : ' Kỳ trước chưa đủ số để so sánh.' ?></p>
                <div class="pts-split"><?= $donut('pts-noi-dung', $ct, array_sum(array_column($ct, 1))) ?><?php $list($ct, array_sum(array_column($ct, 1))); ?></div>
            <?php elseif ($state['scope'] || !$state['at']): ?>
                <div class="alert warn"><?= icon('shield', 'ico sm') ?><div><b>Chưa có quyền xem GMV theo LIVE / Video / Thẻ sản phẩm của toàn shop.</b> Cần bật <b>TikTok Shop Analytics</b> (data.shop_analytics.public.read) cho app CRM trên <a class="gold" href="https://partner.tiktokshop.com" target="_blank" rel="noopener">partner.tiktokshop.com</a> rồi bấm <b>Kết nối thêm shop</b> ở trang <a class="gold" href="<?= e(url('tiktok')) ?>">TikTok Shop</a>. Bật xong số tự hiện ở đây. Phần liên kết đã có ở thẻ Theo nguồn đơn hàng.</div></div>
            <?php elseif ($state['error'] !== ''): ?>
                <div class="alert warn">TikTok chưa trả số: <?= e($state['error']) ?></div>
            <?php else: ?>
                <p class="muted">TikTok chưa chốt đủ số cho khoảng ngày này. Số thường có sau 1 ngày, thử chọn Hôm qua hoặc khoảng ngày trước đó.</p>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!$tt):
        $as = ShopeeAffiliate::state($shop['id']);
        $affT = array_sum($C['aff']); $affP = array_sum($P['aff']);
        $src = [];
        foreach (['LIVE' => ['Liên kết · LIVE', '#35d0c8'], 'VIDEO' => ['Liên kết · Shopee Video', '#f2c351'], 'SOCIAL' => ['Liên kết · mạng xã hội', '#b06bff']] as $k => [$lb, $cl]) { $src[] = [$lb, $C['aff'][$k] ?? 0.0, $P['aff'][$k] ?? 0.0, $cl]; }
        $src[] = ['Không qua liên kết', max(0.0, $t['gmv'] - $affT), max(0.0, $p['gmv'] - $affP), '#ff7a59'];
    ?>
    <section class="panel tta-panel">
        <header class="bh-head pts-h"><h2>Tiếp thị liên kết (KOL/KOC) Shopee</h2></header>
        <?php if ($as['scope']): ?>
            <div class="alert warn"><?= icon('shield', 'ico sm') ?><div><b>App Shopee chưa có quyền xem đơn tiếp thị liên kết.</b> Vào <a class="gold" href="https://open.shopee.com" target="_blank" rel="noopener">open.shopee.com</a> &gt; app CRM, bật nhóm quyền <b>AMS (Affiliate Marketing Solution)</b>, rồi vào trang <a class="gold" href="<?= e(url('shopee')) ?>">Shopee</a> kết nối lại shop. Số tự hiện ở đây trong vòng 6 giờ.</div></div>
        <?php elseif (!$as['full']): ?>
            <p class="muted"><?= $as['error'] !== '' ? 'Shopee chưa trả số: ' . e($as['error']) : 'Đang tải đơn tiếp thị liên kết từ Shopee.' ?></p>
        <?php else: ?>
            <?php if ($as['error'] !== ''): ?><div class="alert warn">Lần tải gần nhất lỗi: <?= e($as['error']) ?></div><?php endif; ?>
            <p class="bh-note">Khớp từng đơn với báo cáo liên kết Shopee trả về. Đơn liên kết: <?= $vnd($affT) ?> (<?= $pct($affT, $t['gmv']) ?> GMV) <?= $chg($affT, $affP) ?></p>
            <ul class="pts-src"><?php foreach ($src as [$lb, $v, $pv, $cl]): if ($v <= 0 && $pv <= 0) { continue; } ?>
                <li><span><i style="background:<?= $cl ?>"></i><?= e($lb) ?> <small>đóng góp <?= $pct($v, $t['gmv']) ?></small></span><b><?= $vnd($v) ?></b><?= $chg($v, $pv) ?></li>
            <?php endforeach; ?></ul>
            <?php if ($C['creators']): ?>
            <div class="table-wrap"><table>
                <thead><tr><th>Creator (<?= num(count($C['creators'])) ?>)</th><th class="num">GMV</th><th class="num">Đơn</th><th class="num">Món</th><th class="num">Hoa hồng (trừ đơn huỷ)</th></tr></thead>
                <tbody><?php foreach (array_slice($C['creators'], 0, 30, true) as $u => $c): ?>
                    <tr><td><b><?= e((string) ($c['name'] ?: $u)) ?></b><?= $c['name'] !== '' && $c['name'] !== (string) $u ? '<br><small class="muted">' . e((string) $u) . '</small>' : '' ?></td><td class="num"><?= $vnd($c['gmv']) ?></td><td class="num"><?= num(count($c['oids'])) ?></td><td class="num"><?= num($c['units']) ?></td><td class="num"><?= $vnd($c['comm']) ?></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php $all = ($_GET['sp'] ?? '') === 'all'; $prods = $all ? $C['products'] : array_slice($C['products'], 0, 20, true); ?>
    <section class="panel tta-panel" id="san-pham">
        <?= ph('package', 'Sản phẩm bán trong kỳ', '<span class="muted">' . num(count($C['products'])) . ' sản phẩm</span>') ?>
        <?php if (!$prods): ?><p class="muted">Chưa có đơn trong khoảng ngày này.</p><?php else: ?>
        <div class="tbl-wrap"><table class="tbl tta-tbl pts-tbl">
            <thead><tr><th>Sản phẩm</th><th class="num">GMV</th><th class="num">So kỳ trước</th><th class="num">Món bán ra</th><th class="num">Đơn</th><th class="num">Đơn huỷ</th><th class="num">Khách trả</th></tr></thead>
            <tbody><?php foreach ($prods as $id => $x): ?>
                <tr>
                    <td class="tta-name"><div class="spm-prod"><span class="spm-img"><?php if (isset($img[$id])): ?><img src="<?= e($img[$id]) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><?= icon('package', 'ico sm') ?><?php endif; ?></span><b><?= e($x['name'] !== '' ? $x['name'] : 'Sản phẩm #' . $id) ?></b></div></td>
                    <td class="num" data-l="GMV"><b><?= $vnd($x['gmv']) ?></b><small><?= $pct($x['gmv'], $t['gmv']) ?> GMV</small></td>
                    <td class="num" data-l="So kỳ trước"><?= $chg($x['gmv'], $x['gmv_p']) ?></td>
                    <td class="num" data-l="Món bán ra"><?= num($x['units']) ?></td>
                    <td class="num" data-l="Đơn"><?= num($x['orders']) ?></td>
                    <td class="num" data-l="Đơn huỷ"><?= num($x['cancel']) ?><small><?= $pct($x['cancel'], $x['orders']) ?></small></td>
                    <td class="num" data-l="Khách trả"><?= $vnd($x['rev']) ?></td>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <?php if (count($C['products']) > 20): ?><a class="btn-ghost sm" href="<?= e($link(['sp' => $all ? null : 'all'])) ?>#san-pham"><?= $all ? 'Thu gọn 20 sản phẩm' : 'Xem tất cả ' . num(count($C['products'])) . ' sản phẩm' ?></a><?php endif; ?>
        <?php endif; ?>
    </section>

    <section class="panel tta-panel">
        <?= ph('activity', 'Tình trạng đơn trong kỳ', '<span class="muted">' . num($t['orders']) . ' đơn</span>') ?>
        <div class="pts-status"><?php foreach ($C['status'] as $s => $n): [$lb, $tone] = $tt ? TikTokShop::statusLabel((string) $s) : Shopee::statusLabel((string) $s); ?>
            <div class="<?= e($tone) ?>"><small><?= e($lb) ?></small><strong><?= num($n) ?></strong><em><?= $pct($n, $t['orders']) ?></em></div>
        <?php endforeach; ?><?php if (!$C['status']): ?><p class="muted">Chưa có đơn.</p><?php endif; ?></div>
    </section>

    <?php if (!$r['hourly']): ?>
    <section class="panel tta-panel">
        <?= ph('calendar', 'Từng ngày') ?>
        <div class="tbl-wrap"><table class="tbl tta-tbl pts-tbl">
            <thead><tr><th>Ngày</th><th class="num">GMV</th><th class="num">Đơn</th><th class="num">Món</th><th class="num">Đơn huỷ</th><th class="num">Khách trả</th><?php if ($money): ?><?php if ($tt): ?><th class="num">Hoàn đã quyết toán</th><?php endif; ?><th class="num">Tiền về ví</th><?php endif; ?></tr></thead>
            <tbody><?php foreach (array_reverse($C['s'], true) as $day => $x): ?>
                <tr>
                    <td class="tta-name"><a class="gold" href="<?= e($link(['from' => $day, 'to' => $day])) ?>"><?= e($d((string) $day)) ?></a></td>
                    <td class="num" data-l="GMV"><b><?= $vnd($x['gmv']) ?></b></td>
                    <td class="num" data-l="Đơn"><?= num($x['orders']) ?></td>
                    <td class="num" data-l="Món"><?= num($x['units']) ?></td>
                    <td class="num" data-l="Đơn huỷ"><?= num($x['cancel']) ?><small><?= $vnd($x['cancel_gmv']) ?></small></td>
                    <td class="num" data-l="Khách trả"><?= $vnd($x['rev']) ?></td>
                    <?php if ($money): ?><?php if ($tt): ?><td class="num" data-l="Hoàn đã quyết toán"><?= $x['refund_known'] ? $vnd($x['refund']) : '—' ?></td><?php endif; ?><td class="num" data-l="Tiền về ví"><b><?= $vnd($x['payout']) ?></b></td><?php endif; ?>
                </tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>
    <?php endif; ?>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/market-analytics.js')) ?>" defer></script>

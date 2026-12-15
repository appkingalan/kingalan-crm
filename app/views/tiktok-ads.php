<?php
/**
 * Quảng cáo TikTok Shop (GMV Max): chi QC so với đơn thực trong CRM.
 * @var bool $configured @var ?string $flash @var ?string $error @var array $accounts @var array $shops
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
// Tài khoản chạy GMV Max của shop hiện riêng; tài khoản QC khác (không chạy GMV Max) gom lại 1 dòng.
$gmvAcc = $otherAcc = [];
foreach ($accounts as $a) {
    $stores = json_decode((string) ($a['stores_json'] ?? ''), true) ?: [];
    if ($stores || !(int) $a['synced_at']) { $a['stores'] = $stores; $gmvAcc[] = $a; } else { $otherAcc[] = $a; }
}
$edit = static function (array $c, string $field, string $label, string $val, string $mode, int $left) use ($hidden): string {
    return '<details class="tta-edit"><summary title="Sửa ' . e(mb_strtolower($label)) . '">' . icon('settings', 'ico xs') . '</summary>'
        . '<form method="post" action="' . e(url('tiktok-ads-edit')) . '" data-confirm="Đổi ' . e(mb_strtolower($label)) . ' của &quot;' . e($c['name']) . '&quot; từ ' . e($val !== '' ? $val : '—') . ' thành {v} trên TikTok?">' . $hidden()
        . '<input type="hidden" name="campaign_id" value="' . e($c['id']) . '"><input type="hidden" name="field" value="' . $field . '">'
        . '<label>' . e($label) . '<input name="value" inputmode="' . $mode . '" required value="' . e($val) . '"></label>'
        . '<button class="btn-gold sm" type="submit"' . ($left <= 0 ? ' disabled' : '') . '>Lưu lên TikTok</button>'
        . '<small class="muted">Còn ' . max(0, $left) . '/' . TikTokAds::MAX_EDITS_PER_DAY . ' lần sửa hôm nay</small></form></details>';
};
?>
<div class="dash tta">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('megaphone') ?></span>
            <div>
                <h1>Quảng cáo TikTok Shop <span>GMV Max</span></h1>
                <p>Chi QC so với đơn thực trong CRM: lãi lỗ từng chiến dịch, sản phẩm, theo giờ. Bấm tên chiến dịch để xem phân tích, sản phẩm, video và chỉnh quảng cáo.</p>
            </div>
        </div>
        <div class="tta-top-r">
            <?= $accounts ? data_tag(true, 'Dữ liệu thật từ TikTok') : '<span class="data-tag">Chưa kết nối tài khoản QC</span>' ?>
            <?php if ($canEdit && $accounts): ?><a class="btn-gold sm" href="<?= e(url('tiktok-ads', ['tao' => 1])) ?>"><?= icon('plus', 'ico sm') ?> Tạo chiến dịch</a><?php endif; ?>
            <a class="btn-ghost sm" href="<?= e(url('tiktok')) ?>"><?= icon('cart', 'ico sm') ?> Đơn TikTok Shop</a>
        </div>
    </header>

    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

    <?php if (!$configured): ?>
        <section class="panel">
            <?= ph('link', 'Bước 1: tạo app TikTok Marketing API', '<span class="data-tag">Chưa cấu hình</span>') ?>
            <ol class="tta-steps">
                <li>Vào <b>business-api.tiktok.com</b>, đăng ký Developer, vào <b>My Apps</b> &gt; tạo app mới (app này khác app TikTok Shop Partner đang dùng cho đơn hàng).</li>
                <li>Ô <b>Advertiser redirect URL</b> điền: <code><?= e(TikTokAds::redirectUrl()) ?></code></li>
                <li>Xin quyền: <b>Ad Account Management</b>, <b>Ads Management</b>, <b>Reporting</b>, <b>GMV Max</b>. Chờ TikTok duyệt (thường 1–3 ngày).</li>
                <li>Thêm vào file <b>.env</b> trên server (aaPanel &gt; Files &gt; /www/wwwroot/app.kingalan.com.vn/.env):
                    <pre>TIKTOK_ADS_APP_ID=
TIKTOK_ADS_SECRET=</pre></li>
                <li>Quay lại trang này, bấm <b>Kết nối tài khoản quảng cáo</b> và chọn tài khoản QC đang chạy GMV Max của shop.</li>
            </ol>
        </section>
    <?php elseif (!$accounts && !$error): ?>
        <section class="panel">
            <?= ph('link', 'Bước 2: kết nối tài khoản quảng cáo') ?>
            <p class="muted">Bấm nút dưới, đăng nhập TikTok for Business bằng tài khoản quản lý tài khoản QC, tích chọn tài khoản QC đang chạy GMV Max của shop rồi bấm <b>Xác nhận</b>.</p>
            <?php if ($canEdit): ?>
                <form method="post" action="<?= e(url('tiktok-ads-connect')) ?>"><?= $hidden() ?><button class="btn-gold" type="submit"><?= icon('link', 'ico sm') ?> Kết nối tài khoản quảng cáo</button></form>
            <?php else: ?><p class="muted">Chỉ quản lý / quản trị mới kết nối được.</p><?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if (!$shops && !$error): ?>
        <div class="alert warn">Chưa có shop TikTok Shop nào kết nối nên chưa có <b>doanh thu thực</b> để so. Vào <a class="gold" href="<?= e(url('tiktok')) ?>">TikTok Shop</a> để kết nối và đồng bộ đơn.</div>
    <?php endif; ?>

    <?php if ($d): ?>
        <section class="panel tta-bar">
            <div class="tta-bar-row">
                <h2><?= icon('chart') ?> Số liệu <?= $from === $to ? 'ngày ' . e($dmy($to)) : 'từ ' . e($dmy($from)) . ' đến ' . e($dmy($to)) ?></h2>
                <form method="get" action="<?= e(url()) ?>" class="tta-range">
                    <input type="hidden" name="p" value="tiktok-ads">
                    <input type="date" name="from" value="<?= e($from) ?>" max="<?= e($today) ?>" aria-label="Từ ngày">
                    <span class="muted">→</span>
                    <input type="date" name="to" value="<?= e($to) ?>" max="<?= e($today) ?>" aria-label="Đến ngày">
                    <button class="btn-gold sm" type="submit">Xem</button>
                </form>
            </div>
            <div class="tta-bar-row">
                <nav class="tta-presets">
                    <?php foreach ($presets as $label => [$pf, $pt]): ?>
                        <a class="<?= $pf === $from && $pt === $to ? 'on' : '' ?>" href="<?= e(url('tiktok-ads', ['from' => $pf, 'to' => $pt])) ?>"><?= e($label) ?></a>
                    <?php endforeach; ?>
                </nav>
                <?php if ($accounts): ?>
                    <form method="post" action="<?= e(url('tiktok-ads-sync')) ?>" class="tta-sync" data-busy="Đang đồng bộ…">
                        <?= $hidden() ?>
                        <input type="hidden" name="days" value="3">
                        <button class="btn-ghost sm" type="submit"><?= icon('refresh', 'ico sm') ?> Cập nhật ngay</button>
                    </form>
                <?php endif; ?>
            </div>
            <div class="tta-accs">
                <?php foreach ($gmvAcc as $a): ?>
                    <div class="tta-acc">
                        <span class="dot <?= empty($a['last_error']) ? 'ok' : 'bad' ?>"></span>
                        <b><?= e($a['advertiser_name']) ?></b>
                        <span class="muted"><?= e($a['currency']) ?><?= $a['stores'] ? ' · Shop ' . e(implode(', ', $a['stores'])) : '' ?> · <?= (int) $a['synced_at'] ? 'đồng bộ ' . e(date('H:i d/m', (int) $a['synced_at'])) : 'chưa đồng bộ' ?><?php if (strtoupper((string) $a['currency']) !== 'VND' && $set['usd_rate'] > 0): ?> · 1 <?= e($a['currency']) ?> = <?= num($set['usd_rate']) ?>đ<?php endif; ?></span>
                        <?php if ($canEdit): ?>
                            <form method="post" action="<?= e(url('tiktok-ads-disconnect')) ?>" class="inline" onsubmit="return confirm('Gỡ tài khoản quảng cáo này khỏi CRM? Số liệu cũ vẫn giữ.')"><?= $hidden() ?><input type="hidden" name="advertiser_id" value="<?= e($a['advertiser_id']) ?>"><button class="linkbtn" type="submit">gỡ</button></form>
                        <?php endif; ?>
                        <?php if (!empty($a['last_error'])): ?><small class="bad-t"><?= e($a['last_error']) ?></small><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if ($otherAcc): ?>
                    <details class="tta-acc other">
                        <summary><span class="dot"></span><?= count($otherAcc) ?> tài khoản QC khác không chạy GMV Max của shop (bỏ qua)</summary>
                        <ul>
                            <?php foreach ($otherAcc as $a): ?>
                                <li><?= e($a['advertiser_name']) ?> <span class="muted">#<?= e($a['advertiser_id']) ?></span>
                                    <?php if ($canEdit): ?><form method="post" action="<?= e(url('tiktok-ads-disconnect')) ?>" class="inline" onsubmit="return confirm('Gỡ tài khoản quảng cáo này khỏi CRM?')"><?= $hidden() ?><input type="hidden" name="advertiser_id" value="<?= e($a['advertiser_id']) ?>"><button class="linkbtn" type="submit">gỡ</button></form><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </details>
                <?php endif; ?>
                <small class="muted">Tự cập nhật mỗi 10 phút, chọn ngày nào tự tải ngày đó. TikTok cập nhật số quảng cáo chậm khoảng 1–3 giờ.</small>
            </div>
        </section>

        <?php
        $warns = [];
        if ($d['rateError']) { $warns[] = e($d['rateError']); }
        $fc = $d['fin'];
        if ($d['finError']) {
            $warns[] = '<b>Chưa lấy được tiền về ví từ TikTok Shop</b>: ' . e($d['finError']);
        }
        if ($fc['none'] > 0) {
            $warns[] = num($fc['none']) . ' đơn chưa có số tiền về ví nên đang tính bằng giá trị đơn (chưa trừ phí sàn, affiliate). Hệ thống đang tự lấy dần từ TikTok Shop (mỗi 10 phút).';
        }
        if ($d['missingCostCount'] > 0) {
            $miss = array_slice($d['missingCost'], 0, 5, true);
            $warns[] = num($d['missingCostCount']) . ' SKU bán ra chưa có <b>giá vốn</b> nên lãi chưa trừ giá vốn của chúng ('
                . e(implode(', ', array_map(static fn ($k, $v) => $k . ($v !== '' ? ' – ' . mb_strimwidth($v, 0, 40, '…') : ''), array_keys($miss), $miss)))
                . ($d['missingCostCount'] > 5 ? '…' : '') . '). Nhập ở <a class="gold" href="' . e(url('ql', ['e' => 'products', 'thieu_gia_von' => 1])) . '">Sản phẩm / SKU</a>.';
        }
        ?>
        <?php if (in_array(false, $d['writeOk'] ?? [], true)): ?>
            <div class="alert warn tta-warn"><?= icon('lock', 'ico sm') ?><div>
                <b>Chưa sửa được quảng cáo từ CRM:</b> app "King Alan Ads Reporting" đã được TikTok duyệt quyền GMV Max, nhưng lần kết nối cũ chưa có quyền này.
                Bấm <b>Kết nối lại</b>, tích <b>tất cả quyền</b>, chọn tài khoản QC "Q.P Cosmétique ( KINGALAN 1 )" rồi Xác nhận.
                <?php if ($canEdit): ?><form method="post" action="<?= e(url('tiktok-ads-connect')) ?>" class="inline"><?= $hidden() ?><button class="btn-gold xs" type="submit"><?= icon('link', 'ico sm') ?> Kết nối lại</button></form><?php endif; ?>
            </div></div>
        <?php endif; ?>
        <?php if ($warns): ?><div class="alert warn tta-warn"><?= icon('zap', 'ico sm') ?><div><?= implode('<br>', $warns) ?></div></div><?php endif; ?>

        <?php
        $roiTt = $s['cost'] > 0 ? $s['tt_rev'] / $s['cost'] : null;
        $roasReal = $s['cost'] > 0 ? $s['payout'] / $s['cost'] : null;
        $feeParts = array_filter([
            $fc['settled'] ? num($fc['settled']) . ' đơn đã quyết toán' : null,
            $fc['est'] ? num($fc['est']) . ' đơn TikTok ước tính' : null,
            $fc['avg'] ? num($fc['avg']) . ' đơn tạm tính theo TB 30 ngày (' . num((1 - (float) $d['avgRatio']) * 100, 1) . '%)' : null,
            $fc['none'] ? num($fc['none']) . ' đơn chưa có số' : null,
        ]);
        $feeNote = 'phí sàn + affiliate + vận chuyển từng đơn' . ($feeParts ? ': ' . implode(' · ', $feeParts) : '');
        $cards = [
            ['coins', 'Chi phí quảng cáo', $money($s['cost']), $pct($s['cost'], $s['payout']) . ' tiền về ví', ''],
            ['target', 'Doanh thu TikTok báo', $money($s['tt_rev']), num($s['tt_orders']) . ' đơn · ROI TikTok ' . $r2($roiTt) . ' (số TikTok tự ghi nhận cho quảng cáo)', ''],
            ['chart', 'Doanh thu tổng (khách trả)', $money($s['real_rev']), num(round($s['real_orders'])) . ' đơn · huỷ ' . num(round($s['cancelled'])) . ' (' . $pct($s['cancelled'], $s['real_orders'] + $s['cancelled']) . ')', ''],
            ['trending', 'Doanh thu thực (tiền về ví)', $money($s['payout']), $pct($s['payout'], $s['real_rev']) . ' doanh thu tổng', ''],
            ['target', 'ROAS thực / ROI TikTok', $r2($roasReal) . ' / ' . $r2($roiTt), 'ROAS thực = tiền về ví ÷ chi QC', ''],
            ['package', 'Giá vốn sản phẩm', $money($s['cogs']), $pct($s['cogs'], $s['payout']) . ' tiền về ví' . ($s['real_orders'] >= 1 ? ' · ' . $money($s['cogs'] / $s['real_orders']) . '/đơn' : ''), ''],
            ['store', 'Phí sàn thực ' . $pct($s['fee'], $s['real_rev']), $money($s['fee']), $feeNote, ''],
            ['file', 'Thuế VAT ' . num($set['vat_pct'], 0) . '%', $money($s['vat']), num($set['vat_pct'], 0) . '% giá trị đơn khách trả', ''],
            ['wallet', 'Lãi sau phí, vốn, QC, VAT', $money($s['profit']), $pct($s['profit'], $s['payout']) . ' tiền về ví', $s['profit'] >= 0 ? 'pos' : 'neg'],
        ];
        ?>
        <?php $bt = $d['byType']; ?>
        <div class="tta-types">
            <?php foreach (['product' => ['package', 'GMV Max sản phẩm', 'Quảng cáo sản phẩm qua video / thẻ sản phẩm'], 'live' => ['video', 'GMV Max LIVE', 'Quảng cáo phiên livestream']] as $tk => [$tic, $tlb, $tsub]): $b = $bt[$tk]; ?>
                <button type="button" class="tta-type" data-type-pick="<?= $tk ?>" title="Bấm để chỉ xem chiến dịch <?= e($tlb) ?> trong bảng">
                    <span class="tta-type-h"><?= icon($tic, 'ico sm') ?> <b><?= e($tlb) ?></b> <small><?= num($b['running']) ?> chiến dịch đang chạy / <?= num($b['all']) ?></small></span>
                    <span class="tta-type-g">
                        <span><small>Chi QC</small><strong><?= $money($b['cost']) ?></strong></span>
                        <span><small>Doanh thu TikTok báo</small><strong><?= $money($b['rev']) ?></strong></span>
                        <span><small>Đơn</small><strong><?= num($b['orders']) ?></strong></span>
                        <span><small>ROI</small><strong class="gold-t"><?= $r2($b['roi']) ?></strong></span>
                        <span><small>Chi phí / đơn</small><strong><?= $money($b['cpo']) ?></strong></span>
                    </span>
                    <?php if ($tk === 'live' && !$b['all']): ?><em class="muted"><?= $d['liveKnown'] ? 'Chưa có chiến dịch LIVE nào trong 30 ngày qua.' : 'Đang phân loại chiến dịch LIVE ở lượt đồng bộ tới (10 phút).' ?></em><?php else: ?><em class="muted"><?= e($tsub) ?></em><?php endif; ?>
                </button>
            <?php endforeach; ?>
        </div>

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
                    <div class="tta-chips" data-tta-types>
                        <button type="button" class="on" data-t="all">Tất cả</button>
                        <button type="button" data-t="product">Sản phẩm <?= num($bt['product']['running']) ?></button>
                        <button type="button" data-t="live">LIVE <?= num($bt['live']['running']) ?></button>
                    </div>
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
                        <th class="num" data-sort="n">Ngân sách<small>ROI mục tiêu</small></th>
                        <th class="num" data-sort="n">Chi QC<small>% doanh thu</small></th>
                        <th class="num" data-sort="n">Doanh thu TikTok báo<small>đơn · ROI TikTok</small></th>
                        <th class="num" data-sort="n">Doanh thu tổng<small>khách trả · đơn</small></th>
                        <th class="num" data-sort="n">Doanh thu thực<small>tiền về ví · phí</small></th>
                        <th class="num" data-sort="n">ROAS thực<small>hoà vốn · ROI cần</small></th>
                        <th class="num" data-sort="n">Lãi ước tính</th>
                        <th>Nhận định</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($d['campaigns'] as $c):
                        [$vl, $vt] = $verdicts[$c['verdict']]; $on = $c['status'] === 'ENABLE'; $left = TikTokAds::MAX_EDITS_PER_DAY - $c['edits'];
                        $idle = $c['verdict'] === 'idle';
                        $name = trim((string) $c['name']) !== '' && $c['name'] !== $c['id'] ? $c['name'] : 'Chiến dịch #' . substr((string) $c['id'], -6); ?>
                        <tr data-t="<?= $c['type'] === 'LIVE_GMV_MAX' ? 'live' : 'product' ?>" data-f="<?= e($c['verdict']) ?>" data-q="<?= e(mb_strtolower($name . ' ' . $c['id'] . ' ' . implode(' ', array_keys($c['groups'])))) ?>"<?= $idle ? ' hidden' : '' ?>>
                            <td class="tta-name" data-v="<?= e($name) ?>">
                                <div class="tta-n1">
                                    <a class="tta-link" href="<?= e(url('tiktok-ads', ['c' => $c['id'], 'from' => $from, 'to' => $to])) ?>" title="Xem chi tiết: biểu đồ, sản phẩm, video · #<?= e($c['id']) ?>"><b><?= e($name) ?></b></a>
                                    <span class="pill <?= $on ? 'ok' : 'info' ?>"><?= $on ? 'Đang chạy' : ($c['status'] === 'DISABLE' ? 'Tạm dừng' : e($c['status'] ?: '—')) ?></span>
                                    <?php if ($c['type'] === 'LIVE_GMV_MAX'): ?><span class="pill gold">LIVE</span><?php endif; ?>
                                    <?php if ($canEdit && in_array($c['status'], ['ENABLE', 'DISABLE'], true)): ?>
                                        <form method="post" action="<?= e(url('tiktok-ads-edit')) ?>" class="inline" data-confirm="<?= $on ? 'TẠM DỪNG' : 'BẬT LẠI' ?> chiến dịch &quot;<?= e($name) ?>&quot; trên TikTok?"><?= $hidden() ?>
                                            <input type="hidden" name="campaign_id" value="<?= e($c['id']) ?>"><input type="hidden" name="field" value="status"><input type="hidden" name="value" value="<?= $on ? 'DISABLE' : 'ENABLE' ?>">
                                            <button class="linkbtn" type="submit" <?= $left <= 0 ? 'disabled title="Đã sửa 6 lần hôm nay"' : '' ?>><?= $on ? 'Tạm dừng' : 'Bật lại' ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                                <div class="tta-sub">
                                    <?php if ($c['videos']): ?><span title="Video trong chiến dịch (7 ngày qua): đang chạy / tổng"><?= icon('video', 'ico xs') ?> <?= num($c['videos']['active']) ?>/<?= num($c['videos']['total']) ?> video</span><?php endif; ?>
                                    <?php if ($c['tt_orders'] > 0): ?><span><?= $money($c['cost'] / $c['tt_orders']) ?>/đơn</span><?php endif; ?>
                                    <a class="gold" href="<?= e(url('tiktok-ads', ['c' => $c['id'], 'from' => $from, 'to' => $to])) ?>">Phân tích &amp; chỉnh ›</a>
                                </div>
                                <?php if ($c['groups']): ?>
                                    <div class="tta-groups">
                                        <?php arsort($c['groups']); foreach ($c['groups'] as $g => $share): ?>
                                            <span class="tta-g"><?= e($g) ?><?= $share < 0.995 ? ' <i>' . num($share * 100) . '%</i>' : '' ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="num" data-l="Ngân sách · ROI mục tiêu" data-v="<?= (float) ($c['budget'] ?? 0) ?>">
                                <span class="tta-ed"><?= $money($c['budget']) ?><?= $canEdit && !$idle ? $edit($c, 'budget', 'Ngân sách ngày (đ)', $c['budget'] !== null ? num(round($c['budget'])) : '', 'numeric', $left) : '' ?></span>
                                <span class="tta-ed sub">ROI <?= $r2($c['roas_bid']) ?><?= $canEdit && !$idle ? $edit($c, 'roas_bid', 'ROI mục tiêu', $c['roas_bid'] !== null ? num($c['roas_bid'], 2) : '', 'decimal', $left) : '' ?></span>
                            </td>
                            <td class="num" data-l="Chi QC" data-v="<?= $c['cost'] ?>"><b><?= $money($c['cost']) ?></b><small><?= $pct($c['cost'], $c['payout']) ?></small></td>
                            <td class="num" data-l="TikTok báo" data-v="<?= $c['tt_rev'] ?>"><?= $money($c['tt_rev']) ?><small><?= num($c['tt_orders']) ?> đơn · ROI <b class="gold-t"><?= $r2($c['roi_tt']) ?></b></small></td>
                            <td class="num" data-l="Doanh thu tổng" data-v="<?= $c['real_rev'] ?>"><?= $money($c['real_rev']) ?><small><?= num(round($c['real_orders'])) ?> đơn<?= round($c['cancelled']) > 0 ? ' · huỷ ' . num(round($c['cancelled'])) : '' ?></small></td>
                            <td class="num" data-l="Tiền về ví" data-v="<?= $c['payout'] ?>"><b><?= $money($c['payout']) ?></b><small>phí <?= $pct($c['real_rev'] - $c['payout'], $c['real_rev']) ?></small></td>
                            <td class="num" data-l="ROAS thực" data-v="<?= (float) ($c['roas_real'] ?? 0) ?>"><b class="<?= $c['roas_real'] !== null && $c['breakeven'] !== null ? ($c['roas_real'] >= $c['breakeven'] ? 'up' : 'down') : '' ?>"><?= $r2($c['roas_real']) ?></b><small>hoà vốn <?= $r2($c['breakeven']) ?> · cần <?= $r2($c['roi_need']) ?></small></td>
                            <td class="num" data-l="Lãi ước tính" data-v="<?= $c['profit'] ?>"><b class="<?= $c['profit'] >= 0 ? 'up' : 'down' ?>"><?= $money($c['profit']) ?></b><?php if ($c['profit_pct'] !== null): ?><small><?= num($c['profit_pct']) ?>%</small><?php endif; ?></td>
                            <td class="tta-verdict" data-l="Nhận định">
                                <span class="pill <?= $vt ?>"><?= e($vl) ?></span>
                                <?php if ($c['tip']): ?><div class="tta-tip"><?= e($c['tip']) ?></div><?php endif; ?>
                                <?php if ($canEdit && $c['suggest'] !== null): ?>
                                    <form method="post" action="<?= e(url('tiktok-ads-edit')) ?>" class="inline" data-confirm="Đổi ROI mục tiêu &quot;<?= e($name) ?>&quot; từ <?= e($r2($c['roas_bid'])) ?> thành <?= e(num($c['suggest'], 1)) ?> trên TikTok?"><?= $hidden() ?>
                                        <input type="hidden" name="campaign_id" value="<?= e($c['id']) ?>"><input type="hidden" name="field" value="roas_bid"><input type="hidden" name="value" value="<?= e((string) $c['suggest']) ?>">
                                        <button class="btn-ghost xs" type="submit" <?= $left <= 0 ? 'disabled title="Đã sửa 6 lần hôm nay"' : '' ?>>Áp dụng ROI <?= num($c['suggest'], 1) ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$d['campaigns']): ?>
                        <tr><td colspan="9" class="tta-empty"><?= $accounts ? 'Chưa có chiến dịch GMV Max nào. Hệ thống tự lấy từ TikTok mỗi 10 phút.' : 'Kết nối tài khoản quảng cáo để xem chiến dịch.' ?></td></tr>
                    <?php endif; ?>
                    <tr class="tta-none" hidden><td colspan="9" class="tta-empty"><?= $d['campaigns'] && !$d['counts']['all'] ? 'Không có chiến dịch nào tiêu tiền trong khoảng ngày này.' : 'Không có chiến dịch nào khớp bộ lọc.' ?></td></tr>
                    </tbody>
                    <?php if ($d['counts']['all']): ?>
                    <tfoot><tr>
                        <td class="tta-name"><b>Tổng <?= $d['counts']['all'] ?> chiến dịch đang chạy</b></td>
                        <td class="num" data-l="Ngân sách"><?= $money($s['budget']) ?></td>
                        <td class="num" data-l="Chi QC"><b><?= $money($s['cost']) ?></b></td>
                        <td class="num" data-l="TikTok báo"><?= $money($s['tt_rev']) ?><small><?= num($s['tt_orders']) ?> đơn · ROI <b class="gold-t"><?= $r2($roiTt) ?></b></small></td>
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
                <p>Doanh thu thực = tiền về ví của từng đơn TikTok Shop (trừ đơn huỷ và chưa thanh toán), đã trừ phí sàn, phí thanh toán, affiliate, vận chuyển theo đúng từng đơn: đơn đã quyết toán lấy số thật, đơn chưa quyết toán lấy số TikTok ước tính, đơn chưa có số thì tạm tính theo tỉ lệ tiền về ví thực trung bình 30 ngày gần nhất.
                    Tiền về ví / đơn / giá vốn của mỗi nhóm sản phẩm được chia cho các chiến dịch theo tỉ lệ doanh thu TikTok báo của nhóm đó.
                    Hoà vốn = tiền về ví ÷ (tiền về ví − giá vốn − VAT <?= num($set['vat_pct'], 0) ?>% giá trị đơn). "ROI cần" = ROI TikTok phải báo để chiến dịch hoà vốn.
                    Gợi ý ROI mục tiêu = ROI cần × 1,2 (chừa ~20% lãi). Mỗi chiến dịch sửa tối đa <?= TikTokAds::MAX_EDITS_PER_DAY ?> lần/ngày vì sửa liên tục làm TikTok phải học lại.
                    Chiến dịch không tiêu tiền trong khoảng ngày được ẩn, bấm "Không chạy" để xem.
                    <?php if (!$d['hasSpu'] && $d['counts']['all']): ?><br><b>Chưa có số liệu theo sản phẩm từ TikTok:</b> đang chia doanh thu thực theo danh sách sản phẩm của từng chiến dịch.<?php endif; ?></p>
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
                            <th class="num" data-sort="n">Chi QC</th><th class="num" data-sort="n">Doanh thu TikTok</th><th class="num" data-sort="n">Đơn</th><th class="num" data-sort="n">ROI</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($d['spu'] as $p): $gname = $d['groups'][$p['group_id']] ?? ''; ?>
                            <tr data-q="<?= e(mb_strtolower($p['title'] . ' ' . $p['product_id'] . ' ' . $gname . ' ' . $p['campaigns'])) ?>">
                                <td class="tta-name" data-v="<?= e($p['title']) ?>" title="<?= e($p['title'] . ' · ' . $p['campaigns']) ?>"><b class="tta-clip"><?= e($p['title']) ?></b><small class="muted">#<?= e($p['product_id']) ?></small></td>
                                <td data-l="Nhóm" data-v="<?= e($gname) ?>">
                                    <form method="post" action="<?= e(url('tiktok-ads-group')) ?>" data-autosubmit><?= $hidden() ?>
                                        <input type="hidden" name="product_id" value="<?= e($p['product_id']) ?>">
                                        <select name="group_id" aria-label="Nhóm sản phẩm" <?= $canEdit ? '' : 'disabled' ?>>
                                            <option value="0">— chưa ghép —</option>
                                            <?php foreach ($d['groups'] as $gid => $gn): ?><option value="<?= (int) $gid ?>" <?= (int) $gid === $p['group_id'] ? 'selected' : '' ?>><?= e($gn) ?></option><?php endforeach; ?>
                                        </select>
                                    </form>
                                </td>
                                <td class="num" data-l="Chi QC" data-v="<?= $p['cost'] ?>"><?= $money($p['cost']) ?></td>
                                <td class="num" data-l="Doanh thu TikTok" data-v="<?= $p['tt_rev'] ?>"><?= $money($p['tt_rev']) ?></td>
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
                        <form method="post" action="<?= e(url('tiktok-ads-group-add')) ?>" class="tta-add"><?= $hidden() ?>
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
                <form method="post" action="<?= e(url('tiktok-ads-settings')) ?>" class="tta-set"><?= $hidden() ?>
                    <label>Tỉ giá 1 USD = (đ)<input name="usd_rate" inputmode="numeric" value="<?= $set['usd_rate'] > 0 ? e(num($set['usd_rate'])) : '' ?>" placeholder="VD: 27.000"></label>
                    <label>Thuế VAT (% doanh thu)<input name="vat_pct" inputmode="decimal" value="<?= e(num($set['vat_pct'], 0)) ?>"></label>
                    <button class="btn-gold sm" type="submit">Lưu</button>
                </form>
            <?php else: ?>
                <p class="muted">Tỉ giá 1 USD = <?= $set['usd_rate'] > 0 ? num($set['usd_rate']) . 'đ' : 'chưa nhập' ?> · VAT <?= num($set['vat_pct'], 0) ?>%. Chỉ quản lý được sửa.</p>
            <?php endif; ?>
            <p class="tta-hint">Tỉ giá chỉ dùng khi tài khoản quảng cáo tính bằng USD. Phí sàn không cần nhập: lấy theo từng đơn từ TikTok Shop (tiền về ví)<?= $d['finAt'] ? ', cập nhật lúc ' . e(date('H:i d/m', $d['finAt'])) : '' ?>.</p>
        </section>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/tiktok-ads.js')) ?>" defer></script>

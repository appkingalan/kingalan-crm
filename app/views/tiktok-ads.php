<?php
/**
 * Quảng cáo TikTok Shop (GMV Max): chi QC so với đơn thực trong CRM.
 * @var bool $configured @var ?string $flash @var ?string $error @var array $accounts @var array $shops
 * @var string $from @var string $to @var ?array $d @var bool $canEdit
 */
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$dmy = static fn (string $ymd): string => date('d/m/Y', strtotime($ymd));
$pct = static fn (?float $a, ?float $b): string => ($b ?? 0) > 0 && $a !== null ? num($a / $b * 100, ($a / $b * 100) < 10 ? 1 : 0) . '%' : '—';
$r2 = static fn (?float $v): string => $v === null ? '—' : num($v, 2);
$money = static fn (?float $v): string => $v === null ? '—' : num(round($v)) . 'đ';
$keep = ['from' => $from, 'to' => $to];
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
?>
<div class="dash tta">
    <?= hero_deco('megaphone', 'Quảng cáo TikTok Shop (GMV Max)', 'Chi phí quảng cáo GMV Max so với đơn thực trong CRM: lãi lỗ từng chiến dịch, từng sản phẩm, theo giờ. Chỉnh ngân sách, ROI mục tiêu ngay tại đây.',
        '<div class="hero-btns"><a class="btn-ghost sm" href="' . e(url('tiktok')) . '">' . icon('cart', 'ico sm') . ' Đơn & sản phẩm TikTok Shop</a> ' . ($accounts ? data_tag(true, 'Dữ liệu thật từ TikTok') : '<span class="data-tag">Chưa kết nối tài khoản QC</span>') . '</div>') ?>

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
            <div class="tta-bar-l">
                <h2><?= icon('chart') ?> Số liệu <?= $from === $to ? 'ngày ' . e($dmy($to)) : 'từ ' . e($dmy($from)) . ' đến ' . e($dmy($to)) ?></h2>
                <small class="muted">
                    <?php foreach ($accounts as $a): $stores = json_decode((string) ($a['stores_json'] ?? ''), true) ?: []; ?>
                        Tài khoản QC <b><?= e($a['advertiser_name']) ?></b> (<?= e($a['currency']) ?>)<?= $stores ? ' · Shop ' . e(implode(', ', $stores)) : '' ?> ·
                        <?= (int) $a['synced_at'] ? 'đồng bộ lúc ' . e(date('H:i d/m/Y', (int) $a['synced_at'])) : 'chưa đồng bộ' ?>
                        <?php if (strtoupper((string) $a['currency']) !== 'VND' && $set['usd_rate'] > 0): ?> · quy đổi 1 <?= e($a['currency']) ?> = <?= num($set['usd_rate']) ?>đ<?php endif; ?>
                        <?php if ($canEdit): ?>
                            <form method="post" action="<?= e(url('tiktok-ads-disconnect')) ?>" class="inline" onsubmit="return confirm('Gỡ tài khoản quảng cáo này khỏi CRM? Số liệu cũ vẫn giữ.')"><?= $hidden() ?><input type="hidden" name="advertiser_id" value="<?= e($a['advertiser_id']) ?>"><button class="linkbtn" type="submit">gỡ</button></form>
                        <?php endif; ?>
                        <?php if (!empty($a['last_error'])): ?><br><span class="bad-t"><?= e($a['last_error']) ?></span><?php endif; ?><br>
                    <?php endforeach; ?>
                    TikTok cập nhật số quảng cáo chậm khoảng 1–3 giờ.
                </small>
            </div>
            <div class="tta-bar-r">
                <form method="get" action="<?= e(url()) ?>" class="tta-range">
                    <input type="hidden" name="p" value="tiktok-ads">
                    <label>Từ <input type="date" name="from" value="<?= e($from) ?>" max="<?= e($today) ?>"></label>
                    <label>Đến <input type="date" name="to" value="<?= e($to) ?>" max="<?= e($today) ?>"></label>
                    <button class="btn-gold sm" type="submit">XEM</button>
                </form>
                <div class="tabs">
                    <?php foreach ($presets as $label => [$pf, $pt]): ?>
                        <a class="<?= $pf === $from && $pt === $to ? 'on' : '' ?>" href="<?= e(url('tiktok-ads', ['from' => $pf, 'to' => $pt])) ?>"><?= e($label) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php if ($accounts): ?>
                    <form method="post" action="<?= e(url('tiktok-ads-sync')) ?>" class="tta-sync" data-busy="Đang đồng bộ…">
                        <?= $hidden() ?>
                        <select name="days" title="Lấy lại số liệu bao nhiêu ngày gần nhất">
                            <?php foreach ([1 => '1 ngày', 3 => '3 ngày', 7 => '7 ngày', 31 => '31 ngày'] as $v => $l): ?><option value="<?= $v ?>" <?= $v === 3 ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                        </select>
                        <button class="btn-ghost sm" type="submit"><?= icon('refresh', 'ico sm') ?> Đồng bộ ngay</button>
                    </form>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($d['rateError']): ?><div class="alert warn"><?= e($d['rateError']) ?></div><?php endif; ?>
        <?php if ($set['fee_pct'] <= 0): ?><div class="alert warn">Chưa nhập <b>% phí sàn TikTok</b> ở ô Cài đặt cuối trang, nên lãi đang chưa trừ phí sàn.</div><?php endif; ?>
        <?php if ($d['missingCostCount'] > 0): ?>
            <div class="alert warn"><?= num($d['missingCostCount']) ?> SKU bán ra chưa có <b>giá vốn</b> nên lãi đang chưa trừ giá vốn của chúng
                (<?= e(implode(', ', array_map(static fn ($k, $v) => $k . ($v !== '' ? ' – ' . mb_strimwidth($v, 0, 40, '…') : ''), array_keys(array_slice($d['missingCost'], 0, 5, true)), array_slice($d['missingCost'], 0, 5, true)))) ?><?= $d['missingCostCount'] > 5 ? '…' : '' ?>).
                Nhập ở <a class="gold" href="<?= e(url('ql', ['e' => 'products'])) ?>">Sản phẩm / SKU</a>: ô Giá vốn và Mã SKU trên TikTok Shop.</div>
        <?php endif; ?>

        <div class="row c4 tta-kpis">
            <?= kpi('coins', 'Chi phí quảng cáo', $money($s['cost']), '', $pct($s['cost'], $s['real_rev']) . ' doanh thu thực') ?>
            <?= kpi('trending', 'Doanh thu · TikTok báo / thực tế', money_short($s['tt_rev']) . ' / ' . money_short($s['real_rev']), '', $s['tt_rev'] > 0 ? 'thực ≈ ' . num($s['real_rev'] / $s['tt_rev'], 2) . '× số TikTok báo' : 'chưa có doanh thu QC') ?>
            <?= kpi('package', 'Đơn · TikTok báo / thực tế', num($s['tt_orders']) . ' / ' . num(round($s['real_orders'])), '', 'huỷ ' . num(round($s['cancelled'])) . ' · tổng ' . num(round($s['real_orders'] + $s['cancelled'])) . ' đơn · tỉ lệ huỷ ' . $pct($s['cancelled'], $s['real_orders'] + $s['cancelled'])) ?>
            <?= kpi('target', 'ROI TikTok / ROAS thực', $r2($s['cost'] > 0 ? $s['tt_rev'] / $s['cost'] : null) . ' / ' . $r2($s['cost'] > 0 ? $s['real_rev'] / $s['cost'] : null), '', 'ROAS thực = doanh thu thực ÷ chi QC') ?>
            <?= kpi('package', 'Tiền giá vốn sản phẩm', $money($s['cogs']), '', $pct($s['cogs'], $s['real_rev']) . ' doanh thu thực' . ($s['real_orders'] >= 1 ? ' · ' . $money($s['cogs'] / $s['real_orders']) . ' / đơn' : '')) ?>
            <?= kpi('store', 'Phí sàn tạm tính ' . num($set['fee_pct'], 2) . '%', $money($s['fee']), '', 'theo % phí sàn nhập ở Cài đặt') ?>
            <?= kpi('file', 'Thuế VAT ' . num($set['vat_pct'], 0) . '%', $money($s['vat']), '', num($set['vat_pct'], 0) . '% doanh thu thực · đã trừ vào lãi') ?>
            <?= kpi('wallet', 'Lãi sau phí sàn, giá vốn, QC & VAT', $money($s['profit']), '', $pct($s['profit'], $s['real_rev']) . ' doanh thu thực', $s['profit'] >= 0) ?>
        </div>

        <section class="panel" data-tta-table="camp">
            <header class="panel-head tta-head">
                <h2><?= icon('megaphone') ?>Chiến dịch × nhóm sản phẩm <small>quảng cáo so với đơn thực trong CRM</small></h2>
                <div class="tta-tools">
                    <div class="tabs" data-tta-chips>
                        <button type="button" class="on" data-f="all">Tất cả <?= $d['counts']['all'] ?></button>
                        <button type="button" data-f="loss">Đang lỗ <?= $d['counts']['loss'] ?></button>
                        <button type="button" data-f="thin">Lãi mỏng <?= $d['counts']['thin'] ?></button>
                        <button type="button" data-f="good">Lãi tốt <?= $d['counts']['good'] ?></button>
                        <button type="button" data-f="up">Nên tăng <?= $d['counts']['up'] ?></button>
                    </div>
                    <input type="search" class="tta-q" data-tta-q placeholder="Tìm chiến dịch…">
                </div>
            </header>
            <div class="tbl-wrap">
                <table class="tbl tta-tbl">
                    <thead><tr>
                        <th data-sort="s">Chiến dịch · nhóm sản phẩm</th>
                        <th class="num" data-sort="n">Ngân sách ngày</th>
                        <th class="num" data-sort="n">ROI mục tiêu<small>TikTok báo</small></th>
                        <th class="num" data-sort="n">Chi QC</th>
                        <th class="num" data-sort="n">TikTok báo</th>
                        <th class="num" data-sort="n">Doanh thu thực</th>
                        <th class="num" data-sort="n">ROAS thực<small>hoà vốn</small></th>
                        <th class="num" data-sort="n">ROI TikTok cần</th>
                        <th class="num" data-sort="n">Lãi ước tính</th>
                        <th>Nhận định · gợi ý</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($d['campaigns'] as $c): [$vl, $vt] = $verdicts[$c['verdict']]; $on = $c['status'] === 'ENABLE'; $left = TikTokAds::MAX_EDITS_PER_DAY - $c['edits']; ?>
                        <tr data-f="<?= e($c['verdict']) ?>" data-q="<?= e(mb_strtolower($c['name'] . ' ' . $c['id'] . ' ' . implode(' ', array_keys($c['groups'])))) ?>">
                            <td data-v="<?= e($c['name']) ?>">
                                <b><?= e($c['name']) ?></b>
                                <span class="pill <?= $on ? 'ok' : 'info' ?>"><?= $on ? 'Đang chạy' : ($c['status'] === 'DISABLE' ? 'Tạm dừng' : e($c['status'] ?: '—')) ?></span>
                                <?php if ($canEdit && in_array($c['status'], ['ENABLE', 'DISABLE'], true)): ?>
                                    <form method="post" action="<?= e(url('tiktok-ads-edit')) ?>" class="inline"><?= $hidden() ?>
                                        <input type="hidden" name="campaign_id" value="<?= e($c['id']) ?>"><input type="hidden" name="field" value="status"><input type="hidden" name="value" value="<?= $on ? 'DISABLE' : 'ENABLE' ?>">
                                        <button class="linkbtn" type="submit" <?= $left <= 0 ? 'disabled title="Đã sửa 6 lần hôm nay"' : '' ?>><?= $on ? 'Tạm dừng' : 'Bật lại' ?></button>
                                    </form>
                                <?php endif; ?>
                                <br><small class="muted">#<?= e($c['id']) ?><?= $c['type'] === 'LIVE_GMV_MAX' ? ' · LIVE' : '' ?></small>
                                <div class="tta-groups">
                                    <?php if (!$c['groups']): ?><small class="muted">chưa có sản phẩm</small><?php endif; ?>
                                    <?php arsort($c['groups']); foreach ($c['groups'] as $g => $share): ?>
                                        <span class="tta-g"><?= e($g) ?><?= $share < 0.995 ? ' <i>' . num($share * 100) . '%</i>' : '' ?></span>
                                    <?php endforeach; ?>
                                </div>
                            </td>
                            <td class="num" data-v="<?= (float) ($c['budget'] ?? 0) ?>">
                                <?= $money($c['budget']) ?>
                                <?php if ($canEdit): ?>
                                    <details class="tta-edit"><summary title="Sửa ngân sách ngày"><?= icon('settings', 'ico xs') ?></summary>
                                        <form method="post" action="<?= e(url('tiktok-ads-edit')) ?>"><?= $hidden() ?>
                                            <input type="hidden" name="campaign_id" value="<?= e($c['id']) ?>"><input type="hidden" name="field" value="budget">
                                            <label>Ngân sách ngày (đ)<input name="value" inputmode="numeric" required value="<?= $c['budget'] !== null ? e(num(round($c['budget']))) : '' ?>"></label>
                                            <button class="btn-gold sm" type="submit" <?= $left <= 0 ? 'disabled' : '' ?>>Lưu lên TikTok</button>
                                            <small class="muted">Còn <?= max(0, $left) ?>/<?= TikTokAds::MAX_EDITS_PER_DAY ?> lần sửa hôm nay</small>
                                        </form>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td class="num" data-v="<?= (float) ($c['roas_bid'] ?? 0) ?>">
                                <?= $r2($c['roas_bid']) ?>
                                <?php if ($canEdit): ?>
                                    <details class="tta-edit"><summary title="Sửa ROI mục tiêu"><?= icon('settings', 'ico xs') ?></summary>
                                        <form method="post" action="<?= e(url('tiktok-ads-edit')) ?>"><?= $hidden() ?>
                                            <input type="hidden" name="campaign_id" value="<?= e($c['id']) ?>"><input type="hidden" name="field" value="roas_bid">
                                            <label>ROI mục tiêu<input name="value" inputmode="decimal" required value="<?= $c['roas_bid'] !== null ? e(num($c['roas_bid'], 2)) : '' ?>"></label>
                                            <button class="btn-gold sm" type="submit" <?= $left <= 0 ? 'disabled' : '' ?>>Lưu lên TikTok</button>
                                            <small class="muted">Còn <?= max(0, $left) ?>/<?= TikTokAds::MAX_EDITS_PER_DAY ?> lần sửa hôm nay</small>
                                        </form>
                                    </details>
                                <?php endif; ?>
                                <br><b class="gold-t"><?= $r2($c['roi_tt']) ?></b>
                            </td>
                            <td class="num" data-v="<?= $c['cost'] ?>"><?= $money($c['cost']) ?><br><small class="muted"><?= $pct($c['cost'], $c['real_rev']) ?></small></td>
                            <td class="num" data-v="<?= $c['tt_rev'] ?>"><?= $money($c['tt_rev']) ?><br><small class="muted"><?= num($c['tt_orders']) ?> đơn</small></td>
                            <td class="num" data-v="<?= $c['real_rev'] ?>"><b><?= $money($c['real_rev']) ?></b><br><small class="muted"><?= num(round($c['real_orders'])) ?> đơn<?= round($c['cancelled']) > 0 ? ' · huỷ ' . num(round($c['cancelled'])) : '' ?></small></td>
                            <td class="num" data-v="<?= (float) ($c['roas_real'] ?? 0) ?>"><b class="<?= $c['roas_real'] !== null && $c['breakeven'] !== null ? ($c['roas_real'] >= $c['breakeven'] ? 'up' : 'down') : '' ?>"><?= $r2($c['roas_real']) ?></b><br><small class="muted"><?= $r2($c['breakeven']) ?></small></td>
                            <td class="num" data-v="<?= (float) ($c['roi_need'] ?? 0) ?>"><?= $r2($c['roi_need']) ?></td>
                            <td class="num" data-v="<?= $c['profit'] ?>"><b class="<?= $c['profit'] >= 0 ? 'up' : 'down' ?>"><?= $money($c['profit']) ?></b><?php if ($c['profit_pct'] !== null): ?><br><small class="muted"><?= num($c['profit_pct']) ?>%</small><?php endif; ?></td>
                            <td>
                                <span class="pill <?= $vt ?>"><?= e($vl) ?></span>
                                <?php if ($c['tip']): ?><div class="tta-tip"><?= e($c['tip']) ?>
                                    <?php if ($canEdit && $c['suggest'] !== null): ?>
                                        <form method="post" action="<?= e(url('tiktok-ads-edit')) ?>" class="inline"><?= $hidden() ?>
                                            <input type="hidden" name="campaign_id" value="<?= e($c['id']) ?>"><input type="hidden" name="field" value="roas_bid"><input type="hidden" name="value" value="<?= e((string) $c['suggest']) ?>">
                                            <button class="btn-ghost xs" type="submit" <?= $left <= 0 ? 'disabled title="Đã sửa 6 lần hôm nay"' : '' ?>>Áp dụng ROI <?= num($c['suggest'], 1) ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$d['campaigns']): ?>
                        <tr><td colspan="10" class="muted tta-empty"><?= $accounts ? 'Chưa có chiến dịch GMV Max nào. Bấm "Đồng bộ ngay" để lấy từ TikTok.' : 'Kết nối tài khoản quảng cáo để xem chiến dịch.' ?></td></tr>
                    <?php endif; ?>
                    <tr class="tta-none" hidden><td colspan="10" class="muted tta-empty">Không có chiến dịch nào khớp bộ lọc.</td></tr>
                    </tbody>
                    <?php if ($d['campaigns']): ?>
                    <tfoot><tr>
                        <td><b>Tổng <?= count($d['campaigns']) ?> chiến dịch</b></td>
                        <td class="num"><?= $money($s['budget']) ?><br><small class="muted">đang chạy</small></td>
                        <td class="num"><b class="gold-t"><?= $r2($s['cost'] > 0 ? $s['tt_rev'] / $s['cost'] : null) ?></b></td>
                        <td class="num"><?= $money($s['cost']) ?></td>
                        <td class="num"><?= $money($s['tt_rev']) ?><br><small class="muted"><?= num($s['tt_orders']) ?> đơn</small></td>
                        <td class="num"><b><?= $money($s['real_rev']) ?></b><br><small class="muted"><?= num(round($s['real_orders'])) ?> đơn</small></td>
                        <td class="num"><?= $r2($s['cost'] > 0 ? $s['real_rev'] / $s['cost'] : null) ?></td>
                        <td></td>
                        <td class="num"><b class="<?= $s['profit'] >= 0 ? 'up' : 'down' ?>"><?= $money($s['profit']) ?></b></td>
                        <td></td>
                    </tr></tfoot>
                    <?php endif; ?>
                </table>
            </div>
            <p class="tta-note">Doanh thu / đơn / giá vốn thực của mỗi nhóm sản phẩm (đơn TikTok Shop trong CRM, trừ đơn huỷ và chưa thanh toán) được chia cho các chiến dịch theo tỉ lệ doanh thu TikTok báo của nhóm đó.
                Hoà vốn = doanh thu thực ÷ (doanh thu thực − phí sàn <?= num($set['fee_pct'], 2) ?>% − giá vốn − VAT <?= num($set['vat_pct'], 0) ?>%). "ROI TikTok cần" = ROI TikTok phải báo để chiến dịch hoà vốn.
                Gợi ý ROI mục tiêu = ROI cần × 1,2 (chừa ~20% lãi). Mỗi chiến dịch sửa tối đa <?= TikTokAds::MAX_EDITS_PER_DAY ?> lần/ngày vì sửa liên tục làm TikTok phải học lại.
                <?php if (!$d['hasSpu'] && $d['campaigns']): ?><br><b>Chưa có số liệu theo sản phẩm từ TikTok:</b> đang chia doanh thu thực theo danh sách sản phẩm của từng chiến dịch.<?php endif; ?></p>
        </section>

        <section class="panel" data-tta-table="spu" data-page-size="15">
            <header class="panel-head tta-head">
                <h2><?= icon('package') ?>Theo sản phẩm (SPU)</h2>
                <div class="tta-tools">
                    <input type="search" class="tta-q" data-tta-q placeholder="Tìm sản phẩm, nhóm, chiến dịch…">
                    <?php if ($canEdit): ?>
                        <form method="post" action="<?= e(url('tiktok-ads-group-add')) ?>" class="tta-add"><?= $hidden() ?>
                            <input name="name" maxlength="120" required placeholder="Tên nhóm mới, VD: Data Mụn"><button class="btn-ghost sm" type="submit"><?= icon('plus', 'ico sm') ?> Thêm nhóm</button>
                        </form>
                    <?php endif; ?>
                </div>
            </header>
            <div class="tbl-wrap">
                <table class="tbl tta-tbl">
                    <thead><tr>
                        <th data-sort="s">Sản phẩm</th><th data-sort="s">Nhóm</th><th data-sort="s">Chiến dịch</th>
                        <th class="num" data-sort="n">Chi QC</th><th class="num" data-sort="n">Doanh thu TikTok</th><th class="num" data-sort="n">Đơn</th><th class="num" data-sort="n">ROI</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($d['spu'] as $p): $gname = $d['groups'][$p['group_id']] ?? ''; ?>
                        <tr data-q="<?= e(mb_strtolower($p['title'] . ' ' . $p['product_id'] . ' ' . $gname . ' ' . $p['campaigns'])) ?>">
                            <td data-v="<?= e($p['title']) ?>" title="<?= e($p['title']) ?>"><?= e(mb_strimwidth($p['title'], 0, 70, '…')) ?><br><small class="muted">#<?= e($p['product_id']) ?></small></td>
                            <td data-v="<?= e($gname) ?>">
                                <form method="post" action="<?= e(url('tiktok-ads-group')) ?>" data-autosubmit><?= $hidden() ?>
                                    <input type="hidden" name="product_id" value="<?= e($p['product_id']) ?>">
                                    <select name="group_id" aria-label="Nhóm sản phẩm">
                                        <option value="0">— chưa ghép —</option>
                                        <?php foreach ($d['groups'] as $gid => $gn): ?><option value="<?= (int) $gid ?>" <?= (int) $gid === $p['group_id'] ? 'selected' : '' ?>><?= e($gn) ?></option><?php endforeach; ?>
                                    </select>
                                </form>
                            </td>
                            <td data-v="<?= e($p['campaigns']) ?>"><small><?= e($p['campaigns']) ?></small></td>
                            <td class="num" data-v="<?= $p['cost'] ?>"><?= $money($p['cost']) ?></td>
                            <td class="num" data-v="<?= $p['tt_rev'] ?>"><?= $money($p['tt_rev']) ?></td>
                            <td class="num" data-v="<?= $p['orders'] ?>"><?= num($p['orders']) ?></td>
                            <td class="num" data-v="<?= (float) ($p['roi'] ?? 0) ?>"><b class="gold-t"><?= $r2($p['roi']) ?></b></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$d['spu']): ?><tr><td colspan="7" class="muted tta-empty">Chưa có số liệu theo sản phẩm trong khoảng ngày này.</td></tr><?php endif; ?>
                    <tr class="tta-none" hidden><td colspan="7" class="muted tta-empty">Không có sản phẩm nào khớp.</td></tr>
                    </tbody>
                </table>
            </div>
            <nav class="tta-pager" data-tta-pager hidden></nav>
        </section>

        <?php $hourly = $d['hourly']; $dayCost = array_sum(array_column($hourly, 'cost')); $nowH = $to === $today ? (int) date('G') : 23; ?>
        <section class="panel" data-tta-table="hour">
            <?= ph('clock', 'Theo giờ', '', 'ngày ' . $dmy($to)) ?>
            <div class="tbl-wrap">
                <table class="tbl tta-tbl">
                    <thead><tr><th data-sort="n">Giờ</th><th class="num" data-sort="n">Chi QC</th><th class="num" data-sort="n">Lũy kế</th><th class="num" data-sort="n">Doanh thu TikTok</th><th class="num" data-sort="n">Đơn</th><th class="num" data-sort="n">ROI</th></tr></thead>
                    <tbody>
                    <?php $first = 0; foreach ($hourly as $h => $row) { if ($row['has']) { $first = $h; break; } } ?>
                    <?php $cum = 0.0; foreach ($hourly as $h => $row): if ($h > $nowH) { break; } $cum += $row['cost']; if ($h < $first) { continue; } ?>
                        <tr>
                            <td data-v="<?= $h ?>"><?= $h ?>h</td>
                            <td class="num" data-v="<?= $row['cost'] ?>"><?= $row['cost'] > 0 ? $money($row['cost']) : '' ?></td>
                            <td class="num" data-v="<?= $cum ?>"><?= $money($cum) ?> <small class="muted"><?= $dayCost > 0 ? num($cum / $dayCost * 100) . '%' : '' ?></small></td>
                            <td class="num" data-v="<?= $row['rev'] ?>"><?= $row['rev'] > 0 ? $money($row['rev']) : '' ?></td>
                            <td class="num" data-v="<?= $row['orders'] ?>"><?= $row['orders'] ?: '' ?></td>
                            <td class="num" data-v="<?= $row['cost'] > 0 ? $row['rev'] / $row['cost'] : 0 ?>"><?= $row['cost'] > 0 ? '<b class="gold-t">' . num($row['rev'] / $row['cost'], 2) . '</b>' : '' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <?= ph('settings', 'Cài đặt') ?>
            <?php if ($canEdit): ?>
                <form method="post" action="<?= e(url('tiktok-ads-settings')) ?>" class="tta-set"><?= $hidden() ?>
                    <label>Tỉ giá 1 USD = (đ)<input name="usd_rate" inputmode="numeric" value="<?= $set['usd_rate'] > 0 ? e(num($set['usd_rate'])) : '' ?>" placeholder="VD: 27.000"></label>
                    <label>Phí sàn TikTok ước tính (% doanh thu)<input name="fee_pct" inputmode="decimal" value="<?= e(num($set['fee_pct'], 2)) ?>"></label>
                    <label>Thuế VAT (% doanh thu)<input name="vat_pct" inputmode="decimal" value="<?= e(num($set['vat_pct'], 0)) ?>"></label>
                    <button class="btn-gold sm" type="submit">Lưu</button>
                </form>
            <?php else: ?>
                <p class="muted">Tỉ giá 1 USD = <?= $set['usd_rate'] > 0 ? num($set['usd_rate']) . 'đ' : 'chưa nhập' ?> · Phí sàn <?= num($set['fee_pct'], 2) ?>% · VAT <?= num($set['vat_pct'], 0) ?>%. Chỉ quản lý được sửa.</p>
            <?php endif; ?>
            <p class="muted tta-note">Tỉ giá chỉ dùng khi tài khoản quảng cáo tính bằng USD. Phí sàn lấy theo % trung bình trên bảng đối soát TikTok Shop gần nhất (phí cố định + phí thanh toán + phí dịch vụ + phí affiliate).</p>
        </section>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/tiktok-ads.js')) ?>" defer></script>

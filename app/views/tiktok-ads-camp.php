<?php
/**
 * Chi tiết 1 chiến dịch GMV Max (giống TikTok Ads Manager): số liệu, biểu đồ, sản phẩm, video, sửa quảng cáo, lịch sử sửa.
 * @var ?array $cd @var ?string $flash @var ?string $error @var string $from @var string $to @var bool $canEdit
 */
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$dmy = static fn (string $ymd): string => date('d/m/Y', strtotime($ymd));
$r2 = static fn (?float $v): string => $v === null ? '—' : num($v, 2);
$money = static fn (?float $v): string => $v === null ? '—' : num(round($v)) . 'đ';
$pc = static fn (?float $v): string => $v === null ? '—' : num($v, abs($v) < 10 ? 2 : 1) . '%';
$today = date('Y-m-d');
$presets = [
    'Hôm nay' => [$today, $today],
    'Hôm qua' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    '7 ngày' => [date('Y-m-d', strtotime('-6 day')), $today],
    '30 ngày' => [date('Y-m-d', strtotime('-29 day')), $today],
    'Tháng này' => [date('Y-m-01'), $today],
];
$back = url('tiktok-ads', ['from' => $from, 'to' => $to]);
$c = $cd['c'] ?? null;
$hidden = static function (string $extra = '') use ($from, $to, $c): string {
    return csrf_field() . '<input type="hidden" name="from" value="' . e($from) . '"><input type="hidden" name="to" value="' . e($to) . '">'
        . ($c ? '<input type="hidden" name="c" value="' . e($c['id']) . '"><input type="hidden" name="campaign_id" value="' . e($c['id']) . '">' : '') . $extra;
};
$ago = static fn (int $t): string => $t <= 0 ? 'chưa lấy' : (time() - $t < 90 ? 'vừa xong' : (time() - $t < 3600 ? floor((time() - $t) / 60) . ' phút trước' : date('H:i d/m', $t)));
$fieldLabel = ['budget' => 'Ngân sách ngày', 'roas_bid' => 'ROI mục tiêu', 'status' => 'Trạng thái', 'name' => 'Tên chiến dịch', 'video' => 'Video'];
$fmtVal = static function (string $field, ?string $v) use ($money): string {
    if ($v === null || $v === '') { return '—'; }
    return match ($field) {
        'budget' => $money((float) $v), 'roas_bid' => num((float) $v, 2),
        'status' => ['ENABLE' => 'Đang chạy', 'DISABLE' => 'Tạm dừng'][$v] ?? $v, default => $v,
    };
};
?>
<div class="dash tta">
    <header class="tta-top">
        <div class="tta-title">
            <a class="tta-ico" href="<?= e($back) ?>" title="Về danh sách chiến dịch"><?= icon('arrow-left') ?></a>
            <div>
                <p class="tta-crumb"><a class="gold" href="<?= e($back) ?>">Quảng cáo TikTok (GMV Max)</a> › Chiến dịch</p>
                <h1><?= e($c['name'] ?? 'Chiến dịch') ?></h1>
                <?php if ($c): $on = $c['status'] === 'ENABLE'; ?>
                    <p class="tta-meta">
                        <span class="pill <?= $on ? 'ok' : 'info' ?>"><?= $on ? 'Đang chạy' : ($c['status'] === 'DISABLE' ? 'Tạm dừng' : e($c['status'] ?: '—')) ?></span>
                        <span class="pill gold"><?= $c['type'] === 'LIVE_GMV_MAX' ? 'LIVE GMV Max' : 'GMV Max sản phẩm' ?></span>
                        <span class="muted">#<?= e($c['id']) ?> · Ngân sách ngày <b><?= e($money($c['budget'])) ?></b> · ROI mục tiêu <b><?= e($r2($c['roas_bid'])) ?></b></span>
                    </p>
                <?php endif; ?>
            </div>
        </div>
        <div class="tta-top-r">
            <?= data_tag(true, 'Dữ liệu thật từ TikTok') ?>
            <a class="btn-ghost sm" href="<?= e($back) ?>"><?= icon('megaphone', 'ico sm') ?> Tất cả chiến dịch</a>
        </div>
    </header>

    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

    <?php if ($cd): $t = $cd['tot']; $vc = $cd['vcount']; $left = TikTokAds::MAX_EDITS_PER_DAY - $c['edits']; ?>
        <?php if ($cd['canWrite'] === false): ?>
            <div class="alert warn tta-warn"><?= icon('lock', 'ico sm') ?><div>
                <b>Chưa sửa được quảng cáo từ CRM:</b> app "King Alan Ads Reporting" đã được TikTok duyệt quyền GMV Max, nhưng lần kết nối cũ chưa có quyền này.
                Bấm <b>Kết nối lại</b>, đăng nhập TikTok for Business, tích <b>tất cả quyền</b> và chọn tài khoản QC "Q.P Cosmétique ( KINGALAN 1 )" rồi Xác nhận. Xem số liệu vẫn bình thường.
                <?php if ($canEdit): ?>
                    <form method="post" action="<?= e(url('tiktok-ads-connect')) ?>" class="inline"><?= csrf_field() ?><button class="btn-gold xs" type="submit"><?= icon('link', 'ico sm') ?> Kết nối lại</button></form>
                <?php endif; ?>
            </div></div>
        <?php endif; ?>

        <section class="panel tta-bar">
            <div class="tta-bar-row">
                <h2><?= icon('chart') ?> Số liệu <?= $from === $to ? 'ngày ' . e($dmy($to)) : 'từ ' . e($dmy($from)) . ' đến ' . e($dmy($to)) ?></h2>
                <form method="get" action="<?= e(url()) ?>" class="tta-range">
                    <input type="hidden" name="p" value="tiktok-ads"><input type="hidden" name="c" value="<?= e($c['id']) ?>">
                    <input type="date" name="from" value="<?= e($from) ?>" max="<?= e($today) ?>" aria-label="Từ ngày">
                    <span class="muted">→</span>
                    <input type="date" name="to" value="<?= e($to) ?>" max="<?= e($today) ?>" aria-label="Đến ngày">
                    <button class="btn-gold sm" type="submit">Xem</button>
                </form>
            </div>
            <div class="tta-bar-row">
                <nav class="tta-presets">
                    <?php foreach ($presets as $label => [$pf, $pt]): ?>
                        <a class="<?= $pf === $from && $pt === $to ? 'on' : '' ?>" href="<?= e(url('tiktok-ads', ['c' => $c['id'], 'from' => $pf, 'to' => $pt])) ?>"><?= e($label) ?></a>
                    <?php endforeach; ?>
                </nav>
                <form method="post" action="<?= e(url('tiktok-ads-refresh')) ?>" class="tta-sync" data-busy="Đang lấy…"><?= $hidden() ?>
                    <button class="btn-ghost sm" type="submit"><?= icon('refresh', 'ico sm') ?> Lấy số mới nhất</button>
                </form>
            </div>
            <small class="muted">Chi phí, doanh thu theo <?= $cd['hourly'] ? 'giờ' : 'ngày' ?>: tự cập nhật mỗi 10 phút. Sản phẩm, video: lấy từ TikTok <?= e($ago(max($cd['productsAt'], $cd['videosAt']))) ?> (tự lấy lại sau 20 phút). TikTok cập nhật số chậm khoảng 1–3 giờ.</small>
        </section>

        <?php
        $cards = [
            ['coins', 'Chi phí', $money($t['cost']), $t['cpo'] !== null ? $money($t['cpo']) . '/đơn' : 'chưa có đơn', ''],
            ['target', 'Doanh thu gộp (TikTok báo)', $money($t['rev']), num($t['orders']) . ' đơn', ''],
            ['trending', 'ROI', $r2($t['roi']), 'mục tiêu ' . $r2($c['roas_bid']), $t['roi'] !== null && $c['roas_bid'] !== null ? ($t['roi'] >= $c['roas_bid'] ? 'pos' : 'neg') : ''],
            ['video', 'Video', num($vc['active']) . ' / ' . num($vc['total']), 'đang chạy / tổng video trong chiến dịch', ''],
            ['eye', 'Hiển thị sản phẩm', num($t['impr']), 'lượt xem sản phẩm từ video quảng cáo', ''],
            ['mouse', 'Click sản phẩm', num($t['clicks']), 'CTR ' . $pc($t['ctr']) . ' · chuyển đổi ' . $pc($t['cvr']), ''],
        ];
        ?>
        <div class="tta-kpis six">
            <?php foreach ($cards as [$ic, $lb, $val, $note, $tone]): ?>
                <div class="tta-kpi <?= $tone ?>">
                    <span class="tta-kpi-ico"><?= icon($ic, 'ico sm') ?></span>
                    <small><?= e($lb) ?></small>
                    <strong><?= e($val) ?></strong>
                    <em><?= e($note) ?></em>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="tta-two camp">
            <section class="panel tta-panel">
                <header class="tta-head"><h2><?= icon('trending') ?> Xu hướng <small>theo <?= $cd['hourly'] ? 'giờ' : 'ngày' ?></small></h2></header>
                <?php $s = $cd['series']; $pt = count($s['labels']) <= 8 ? 3 : 0; ?>
                <?= ka_chart('tta-trend', ['type' => 'bar', 'data' => ['labels' => $s['labels'], 'datasets' => [
                    ['type' => 'bar', 'label' => 'Chi phí', 'fmt' => 'vnd', 'yAxisID' => 'y', 'data' => $s['cost'], 'backgroundColor' => 'rgba(242,195,81,.85)', 'hoverBackgroundColor' => '#ffd76a', 'maxBarThickness' => 26, 'order' => 3],
                    ['type' => 'line', 'label' => 'Doanh thu gộp', 'fmt' => 'vnd', 'yAxisID' => 'y', 'data' => $s['rev'], 'borderColor' => '#4c8dff', 'backgroundColor' => '#4c8dff', 'borderWidth' => 2.5, 'pointRadius' => $pt, 'order' => 1],
                    ['type' => 'line', 'label' => 'ROI', 'fmt' => 'dec', 'yAxisID' => 'y1', 'data' => $s['roi'], 'borderColor' => '#3ecf8e', 'backgroundColor' => '#3ecf8e', 'borderWidth' => 2, 'pointRadius' => $pt, 'spanGaps' => true, 'order' => 2],
                    ['type' => 'line', 'label' => 'Đơn', 'fmt' => 'num', 'yAxisID' => 'y2', 'data' => $s['orders'], 'borderColor' => '#b06bff', 'backgroundColor' => '#b06bff', 'borderWidth' => 2, 'borderDash' => [5, 4], 'pointRadius' => $pt, 'hidden' => true, 'order' => 2],
                ]], 'options' => ['scales' => [
                    'x' => ['ticks' => ['autoSkip' => true]],
                    'y' => ['position' => 'left', 'beginAtZero' => true, 'fmt' => 'vnd'],
                    'y1' => ['position' => 'right', 'beginAtZero' => true, 'fmt' => 'dec', 'grid' => ['display' => false], 'title' => ['text' => 'ROI']],
                    'y2' => ['display' => false, 'beginAtZero' => true],
                ]]], 280) ?>
                <small class="muted">Rê chuột (hoặc chạm) để xem số · bấm chú thích để bật / tắt từng đường (Đơn đang ẩn).</small>
            </section>

            <section class="panel tta-panel">
                <header class="tta-head"><h2><?= icon('settings') ?> Chỉnh quảng cáo</h2>
                    <?php if ($canEdit): ?><small class="muted">Còn <?= max(0, $left) ?>/<?= TikTokAds::MAX_EDITS_PER_DAY ?> lần sửa ngân sách / ROI / trạng thái hôm nay</small><?php endif; ?></header>
                <?php if (!$canEdit): ?>
                    <p class="muted">Chỉ quản lý / quản trị mới được sửa quảng cáo. Bạn đang xem số liệu.</p>
                <?php else: ?>
                    <div class="tta-forms">
                        <form method="post" action="<?= e(url('tiktok-ads-edit')) ?>" data-confirm="Đổi NGÂN SÁCH NGÀY của chiến dịch trên TikTok từ <?= e($money($c['budget'])) ?> thành {v}đ? Việc này thay đổi số tiền TikTok được tiêu mỗi ngày." data-money><?= $hidden('<input type="hidden" name="field" value="budget">') ?>
                            <label>Ngân sách ngày (đ)<input name="value" inputmode="numeric" required value="<?= $c['budget'] !== null ? e(num(round($c['budget']))) : '' ?>"></label>
                            <button class="btn-gold sm" type="submit" <?= $left <= 0 ? 'disabled' : '' ?>>Lưu lên TikTok</button>
                        </form>
                        <form method="post" action="<?= e(url('tiktok-ads-edit')) ?>" data-confirm="Đổi ROI MỤC TIÊU từ <?= e($r2($c['roas_bid'])) ?> thành {v}? ROI thấp hơn = TikTok tiêu tiền rộng tay hơn."><?= $hidden('<input type="hidden" name="field" value="roas_bid">') ?>
                            <label>ROI mục tiêu<input name="value" inputmode="decimal" required value="<?= $c['roas_bid'] !== null ? e(num($c['roas_bid'], 2)) : '' ?>"></label>
                            <button class="btn-gold sm" type="submit" <?= $left <= 0 ? 'disabled' : '' ?>>Lưu lên TikTok</button>
                        </form>
                        <form method="post" action="<?= e(url('tiktok-ads-edit')) ?>" data-confirm="Đổi tên chiến dịch thành &quot;{v}&quot;?"><?= $hidden('<input type="hidden" name="field" value="name">') ?>
                            <label>Tên chiến dịch<input name="value" maxlength="512" required value="<?= e($c['name']) ?>"></label>
                            <button class="btn-ghost sm" type="submit">Đổi tên</button>
                        </form>
                        <?php if (in_array($c['status'], ['ENABLE', 'DISABLE'], true)): $on = $c['status'] === 'ENABLE'; ?>
                            <form method="post" action="<?= e(url('tiktok-ads-edit')) ?>" data-confirm="<?= $on ? 'TẠM DỪNG chiến dịch này trên TikTok? Quảng cáo ngừng tiêu tiền và ngừng ra đơn.' : 'BẬT LẠI chiến dịch này trên TikTok? Quảng cáo sẽ bắt đầu tiêu tiền theo ngân sách ' . $money($c['budget']) . '/ngày.' ?>">
                                <?= $hidden('<input type="hidden" name="field" value="status"><input type="hidden" name="value" value="' . ($on ? 'DISABLE' : 'ENABLE') . '">') ?>
                                <label>Trạng thái<span class="tta-state"><span class="pill <?= $on ? 'ok' : 'info' ?>"><?= $on ? 'Đang chạy' : 'Tạm dừng' ?></span></span></label>
                                <button class="<?= $on ? 'btn-ghost' : 'btn-gold' ?> sm" type="submit" <?= $left <= 0 ? 'disabled' : '' ?>><?= $on ? 'Tạm dừng chiến dịch' : 'Bật lại chiến dịch' ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <p class="tta-hint">Mỗi thay đổi gửi thẳng lên TikTok, hỏi xác nhận trước khi lưu và ghi vào lịch sử bên dưới cùng mục Nhật ký thao tác. Sửa ngân sách / ROI quá dày làm TikTok phải học lại nên giới hạn <?= TikTokAds::MAX_EDITS_PER_DAY ?> lần/ngày.</p>
                <?php endif; ?>
            </section>
        </div>

        <?php $vids = $cd['videos']; $byS = $vc['by']; $exN = $byS['EXCLUDED'] ?? 0; ?>
        <section class="panel tta-panel">
            <nav class="tta-tabs" data-tta-tabs>
                <button type="button" class="on" data-tab="vid"><?= icon('video', 'ico sm') ?> Video <b><?= num($vc['total']) ?></b></button>
                <button type="button" data-tab="prod"><?= icon('package', 'ico sm') ?> Sản phẩm <b><?= num(count($cd['products'])) ?></b></button>
                <button type="button" data-tab="hist"><?= icon('clock', 'ico sm') ?> Lịch sử sửa <b><?= num(count($cd['history'])) ?></b></button>
            </nav>

            <div data-tab-pane="vid" data-tta-table="vid" data-page-size="20" data-unit="video">
                <?php if ($cd['videosError']): ?><div class="alert warn"><?= e($cd['videosError']) ?></div><?php endif; ?>
                <?php if ($c['type'] === 'LIVE_GMV_MAX'): ?>
                    <p class="muted">Chiến dịch LIVE không có danh sách video sản phẩm. Xem số theo phiên live trong TikTok Ads Manager.</p>
                <?php else: ?>
                <?= $canEdit ? '<form method="post" action="' . e(url('tiktok-ads-video')) . '" data-video-form>' . $hidden('<input type="hidden" name="action" value="REMOVE">') : '<div>' ?>
                    <header class="tta-head">
                        <div class="tta-chips" data-tta-chips>
                            <button type="button" class="on" data-f="all">Tất cả <?= num($vc['total']) ?></button>
                            <button type="button" data-f="on">Đang chạy <?= num($vc['active']) ?></button>
                            <button type="button" data-f="off">Không chạy <?= num($vc['total'] - $vc['active'] - $exN) ?></button>
                            <?php if ($exN): ?><button type="button" data-f="ex">Đã loại <?= num($exN) ?></button><?php endif; ?>
                        </div>
                        <div class="tta-tools">
                            <input type="search" class="tta-q" data-tta-q placeholder="Tìm tiêu đề, tài khoản, mã video…">
                            <?php if ($canEdit): ?>
                                <button class="btn-ghost sm" type="submit" name="action" value="REMOVE" data-bulk data-confirm="Loại {n} video đã chọn khỏi chiến dịch? TikTok sẽ không dùng các video này để chạy quảng cáo nữa (thêm lại được)."><?= icon('minus', 'ico sm') ?> Loại video đã chọn</button>
                                <button class="btn-ghost sm" type="submit" name="action" value="ADD" data-bulk data-confirm="Thêm lại {n} video đã chọn vào chiến dịch?"><?= icon('plus', 'ico sm') ?> Thêm lại</button>
                            <?php endif; ?>
                        </div>
                    </header>
                    <?php if (($vc['shown'] ?? $vc['total']) < $vc['total']): ?>
                        <p class="muted tta-note">Chiến dịch có <?= num($vc['total']) ?> video. Bảng đang hiện <?= num($vc['shown']) ?> video chi tiêu nhiều nhất trong khoảng ngày đã chọn (để trang mở nhanh); số đếm ở trên là tổng thật từ TikTok.</p>
                    <?php endif; ?>
                    <div class="tta-wrap">
                        <table class="tbl tta-tbl tta-vid">
                            <thead><tr>
                                <?php if ($canEdit): ?><th class="tta-ck"><input type="checkbox" data-check-all aria-label="Chọn tất cả"></th><?php endif; ?>
                                <th data-sort="s">Video</th>
                                <th data-sort="s">Trạng thái</th>
                                <th class="num" data-sort="n">Chi phí<small>/đơn</small></th>
                                <th class="num" data-sort="n">Doanh thu gộp<small>đơn</small></th>
                                <th class="num" data-sort="n">ROI</th>
                                <th class="num" data-sort="n">Hiển thị SP<small>click · CTR</small></th>
                                <th class="num" data-sort="n">Chuyển đổi<small>đơn ÷ click</small></th>
                                <th class="num" data-sort="n">Xem 2s / 6s<small>tỉ lệ</small></th>
                                <th class="num" data-sort="n">Xem hết<small>25% · 50%</small></th>
                                <?php if ($canEdit): ?><th></th><?php endif; ?>
                            </tr></thead>
                            <tbody>
                            <?php foreach ($vids as $x):
                                [$sl, $st, $act] = TikTokAds::VIDEO_STATUS[$x['status']] ?? [$x['status'] ?: '—', 'info', false];
                                $grp = $x['status'] === 'EXCLUDED' ? 'ex' : ($act ? 'on' : 'off');
                                $title = $x['title'] !== '' ? $x['title'] : 'Video #' . substr($x['id'], -6);
                                $val = $x['id'] . '|' . implode(',', $x['spu']); ?>
                                <tr data-f="<?= $grp ?>" data-q="<?= e(mb_strtolower($title . ' ' . $x['account'] . ' ' . $x['id'] . ' ' . $sl)) ?>">
                                    <?php if ($canEdit): ?><td class="tta-ck"><input type="checkbox" name="item[]" value="<?= e($val) ?>" aria-label="Chọn video"></td><?php endif; ?>
                                    <td class="tta-name" data-v="<?= e($title) ?>">
                                        <div class="tta-vt">
                                            <?php if ($x['avatar'] !== ''): ?><img src="<?= e($x['avatar']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="tta-av"><?= icon('video', 'ico sm') ?></span><?php endif; ?>
                                            <div>
                                                <a class="tta-clip" href="https://www.tiktok.com/@/video/<?= e($x['id']) ?>" target="_blank" rel="noopener" title="Mở video trên TikTok"><?= e($title) ?></a>
                                                <small class="muted"><?= $x['account'] !== '' ? '@' . e($x['account']) . ' · ' : '' ?>#<?= e($x['id']) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td data-l="Trạng thái" data-v="<?= e($sl) ?>"><span class="pill <?= $st ?>"><?= e($sl) ?></span></td>
                                    <td class="num" data-l="Chi phí" data-v="<?= $x['cost'] ?>"><b><?= $money($x['cost']) ?></b><small><?= $x['cpo'] !== null ? $money($x['cpo']) . '/đơn' : '—' ?></small></td>
                                    <td class="num" data-l="Doanh thu gộp" data-v="<?= $x['rev'] ?>"><?= $money($x['rev']) ?><small><?= num($x['orders']) ?> đơn</small></td>
                                    <td class="num" data-l="ROI" data-v="<?= (float) ($x['roi'] ?? 0) ?>"><b class="gold-t"><?= $r2($x['roi']) ?></b></td>
                                    <td class="num" data-l="Hiển thị SP" data-v="<?= $x['impr'] ?>"><?= num($x['impr']) ?><small><?= num($x['clicks']) ?> click · <?= $pc($x['ctr']) ?></small></td>
                                    <td class="num" data-l="Chuyển đổi" data-v="<?= $x['ad_conversion_rate'] ?>"><?= $pc($x['ad_conversion_rate']) ?></td>
                                    <td class="num" data-l="Xem 2s / 6s" data-v="<?= $x['ad_video_view_rate_2s'] ?>"><?= $pc($x['ad_video_view_rate_2s']) ?><small><?= $pc($x['ad_video_view_rate_6s']) ?></small></td>
                                    <td class="num" data-l="Xem hết" data-v="<?= $x['ad_video_view_rate_p100'] ?>"><?= $pc($x['ad_video_view_rate_p100']) ?><small><?= $pc($x['ad_video_view_rate_p25']) ?> · <?= $pc($x['ad_video_view_rate_p50']) ?></small></td>
                                    <?php if ($canEdit): ?>
                                        <td class="tta-act">
                                            <?php if ($x['status'] === 'EXCLUDED'): ?>
                                                <button class="linkbtn" type="button" data-one="<?= e($val) ?>" data-act="ADD" data-confirm="Thêm lại video này vào chiến dịch?">Thêm lại</button>
                                            <?php elseif (!in_array($x['status'], ['UNAVAILABLE', 'REJECTED'], true)): ?>
                                                <button class="linkbtn" type="button" data-one="<?= e($val) ?>" data-act="REMOVE" data-confirm="Loại video &quot;<?= e(mb_strimwidth($title, 0, 60, '…')) ?>&quot; khỏi chiến dịch? TikTok sẽ ngừng dùng video này để chạy quảng cáo (thêm lại được).">Loại khỏi QC</button>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$vids): ?><tr><td colspan="11" class="tta-empty"><?= $cd['videosError'] ? 'Chưa lấy được danh sách video.' : 'Chưa có video nào trong khoảng ngày này.' ?></td></tr><?php endif; ?>
                            <tr class="tta-none" hidden><td colspan="11" class="tta-empty">Không có video nào khớp bộ lọc.</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="tta-foot"><small class="muted">Số theo video gồm cả đơn tự nhiên từ video đang chạy QC (cách TikTok tính GMV Max). Loại / thêm lại video: TikTok cập nhật trạng thái sau ~20 phút.</small><nav class="tta-pager" data-tta-pager hidden></nav></div>
                <?= $canEdit ? '</form>' : '</div>' ?>
                <?php endif; ?>
            </div>

            <div data-tab-pane="prod" data-tta-table="prod" data-page-size="20" data-unit="sản phẩm" hidden>
                <?php if ($cd['productsError']): ?><div class="alert warn"><?= e($cd['productsError']) ?></div><?php endif; ?>
                <header class="tta-head"><span></span><div class="tta-tools"><input type="search" class="tta-q" data-tta-q placeholder="Tìm sản phẩm…"></div></header>
                <div class="tta-wrap">
                    <table class="tbl tta-tbl tta-prod">
                        <thead><tr>
                            <th data-sort="s">Sản phẩm</th><th data-sort="s">Trạng thái</th>
                            <th class="num" data-sort="n">Chi phí<small>/đơn</small></th><th class="num" data-sort="n">Doanh thu gộp</th><th class="num" data-sort="n">Đơn</th><th class="num" data-sort="n">ROI</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($cd['products'] as $p): ?>
                            <tr data-q="<?= e(mb_strtolower($p['name'] . ' ' . $p['id'])) ?>">
                                <td class="tta-name" data-v="<?= e($p['name']) ?>">
                                    <div class="tta-vt">
                                        <?php if ($p['image'] !== ''): ?><img src="<?= e($p['image']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="tta-av"><?= icon('package', 'ico sm') ?></span><?php endif; ?>
                                        <div><b class="tta-clip"><?= e($p['name']) ?></b><small class="muted">#<?= e($p['id']) ?></small></div>
                                    </div>
                                </td>
                                <td data-l="Trạng thái" data-v="<?= e($p['status']) ?>"><?php $ps = strtoupper($p['status']); ?><?= $ps !== '' ? '<span class="pill ' . (in_array($ps, ['AVAILABLE', 'ACTIVE', 'DELIVERING', 'LEARNING'], true) ? 'ok' : (in_array($ps, ['EXCLUDED', 'UNAVAILABLE', 'REJECTED'], true) ? 'bad' : 'info')) . '">' . e(['AVAILABLE' => 'Đang bán', 'ACTIVE' => 'Đang chạy', 'UNAVAILABLE' => 'Không bán', 'DELIVERING' => 'Đang chạy', 'LEARNING' => 'Đang học', 'NOT_DELIVERING' => 'Không chạy', 'EXCLUDED' => 'Đã loại khỏi QC', 'IN_QUEUE' => 'Chờ chạy', 'REJECTED' => 'Bị từ chối'][$ps] ?? $p['status']) . '</span>' : '<span class="muted">—</span>' ?></td>
                                <td class="num" data-l="Chi phí" data-v="<?= $p['cost'] ?>"><b><?= $money($p['cost']) ?></b><small><?= $p['cpo'] !== null ? $money($p['cpo']) . '/đơn' : '—' ?></small></td>
                                <td class="num" data-l="Doanh thu gộp" data-v="<?= $p['rev'] ?>"><?= $money($p['rev']) ?></td>
                                <td class="num" data-l="Đơn" data-v="<?= $p['orders'] ?>"><?= num($p['orders']) ?></td>
                                <td class="num" data-l="ROI" data-v="<?= (float) ($p['roi'] ?? 0) ?>"><b class="gold-t"><?= $r2($p['roi']) ?></b></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$cd['products']): ?><tr><td colspan="6" class="tta-empty">Chưa có số liệu theo sản phẩm trong khoảng ngày này.</td></tr><?php endif; ?>
                        <tr class="tta-none" hidden><td colspan="6" class="tta-empty">Không có sản phẩm nào khớp.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="tta-foot"><span></span><nav class="tta-pager" data-tta-pager hidden></nav></div>
            </div>

            <div data-tab-pane="hist" hidden>
                <div class="tta-wrap">
                    <table class="tbl tta-tbl tta-hist">
                        <thead><tr><th>Thời gian</th><th>Mục</th><th>Trước</th><th>Sau</th><th>Người sửa</th></tr></thead>
                        <tbody>
                        <?php foreach ($cd['history'] as $h): $f = (string) $h['field']; ?>
                            <tr>
                                <td data-l="Thời gian"><?= e(date('H:i d/m/Y', strtotime((string) $h['created_at']))) ?></td>
                                <td data-l="Mục"><b><?= e($fieldLabel[$f] ?? $f) ?></b></td>
                                <td data-l="Trước" class="muted"><?= e($fmtVal($f, $h['old_value'])) ?></td>
                                <td data-l="Sau"><b><?= e($fmtVal($f, $h['new_value'])) ?></b></td>
                                <td data-l="Người sửa"><?= e((string) $h['username'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$cd['history']): ?><tr><td colspan="5" class="tta-empty">Chưa sửa gì từ CRM.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <p class="tta-hint">Chỉ ghi các thay đổi làm từ CRM. Toàn bộ thao tác cũng có trong <a class="gold" href="<?= e(url('nhat-ky', ['e' => 'tiktok_ads'])) ?>">Nhật ký thao tác</a>.</p>
            </div>
        </section>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/tiktok-ads.js')) ?>" defer></script>

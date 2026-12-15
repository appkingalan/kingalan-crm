<?php
/**
 * Bảng video của 1 chiến dịch GMV Max: lọc / tìm / sắp xếp / phân trang làm ở máy chủ, mỗi lần chỉ vẽ 20 dòng
 * (chiến dịch có hàng nghìn video thì trang vẫn nhẹ). JS đổi bảng tại chỗ qua ?frag=vid, không tải lại cả trang.
 * @var array $cd @var bool $canEdit @var string $from @var string $to
 */
$c = $cd['c'];
$vc = $cd['vcount'];
$money = static fn (?float $v): string => $v === null ? '—' : num(round($v)) . 'đ';
$r2 = static fn (?float $v): string => $v === null ? '—' : num($v, 2);
$pc = static fn (?float $v): string => $v === null ? '—' : num($v, abs($v) < 10 ? 2 : 1) . '%';
$exN = $vc['by']['EXCLUDED'] ?? 0;
$perPage = 20;

// Trạng thái bảng từ địa chỉ trang
$sorts = ['title' => 's', 'status' => 's', 'cost' => 'n', 'rev' => 'n', 'roi' => 'n', 'impr' => 'n', 'cvr' => 'n', 'v2s' => 'n', 'p100' => 'n'];
$g = static fn (string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
$ins = $cd['insights'] ?? null;
$stKeys = array_map('strtolower', array_keys(TikTokAds::STATUS_INFO));
$vf = in_array($g('vf'), array_merge(['on', 'off', 'ex', 'star', 'good', 'bad'], $stKeys), true) ? $g('vf') : 'all';
$vq = mb_substr(trim($g('vq')), 0, 80);
$vr = isset(TikTokAds::EVIDENCE_LABEL[$g('vr')]) ? $g('vr') : '';
$vs = isset($sorts[$g('vs')]) ? $g('vs') : 'cost';
$vd = $g('vd') === 'asc' ? 'asc' : 'desc';
$vp = max(1, (int) $g('vp'));
$vurl = static function (array $over = []) use ($c, $from, $to, $vf, $vq, $vs, $vd, $vp, &$vr): string {
    if (isset($over['vf'])) {
        $over += ['vr' => ''];
    }
    $q = array_merge(['c' => $c['id'], 'from' => $from, 'to' => $to, 'vf' => $vf, 'vr' => $vr, 'vq' => $vq, 'vs' => $vs, 'vd' => $vd, 'vp' => $vp], $over);
    $q = array_filter($q, static fn ($v, $k) => !(($k === 'vr' && $v === '') || ($k === 'vf' && $v === 'all') || ($k === 'vq' && $v === '') || ($k === 'vs' && $v === 'cost') || ($k === 'vd' && $v === 'desc') || ($k === 'vp' && (int) $v === 1)), ARRAY_FILTER_USE_BOTH);
    return url('tiktok-ads', $q);
};

// Đánh giá 7 ngày của từng video (nổi bật / hiệu quả / không hiệu quả) kèm lý do
$tag = [];
foreach ([['bad', $ins['badAll'] ?? []], ['good', $ins['goodAll'] ?? []], ['star', $ins['stars'] ?? []]] as [$t, $list]) {
    foreach ($list as $x) {
        $why = $t === 'star' ? ['Tạo ' . num($x['share'] ?? 0, 1) . '% doanh thu video 7 ngày (' . num(round($x['rev'])) . 'đ, ' . num($x['orders']) . ' đơn)'] : ($x['why'] ?? []);
        $tag[$x['id']] = ['t' => $t, 'why' => $why, 'x' => $x]; // nổi bật ghi đè hiệu quả / không hiệu quả
    }
}
$TAGS = ['star' => ['Nổi bật', 'gold'], 'good' => ['Hiệu quả', 'ok'], 'bad' => ['Không hiệu quả', 'bad']];
$stF = in_array($vf, $stKeys, true) ? strtoupper($vf) : null;
$src = $cd['videos'];
$srcNote = '';
$waitStatus = false;
if (isset($TAGS[$vf])) {
    // Đánh giá dựa trên số 7 ngày gần nhất: lấy đúng các video đó (số 7 ngày)
    $src = match ($vf) { 'star' => $ins['stars'] ?? [], 'good' => $ins['goodAll'] ?? [], default => $ins['badAll'] ?? [] };
    $srcNote = 'Đánh giá theo số 7 ngày gần nhất (số trong bảng là 7 ngày).';
} elseif ($stF !== null) {
    $inList = count(array_filter($cd['videos'], static fn ($x) => $x['status'] === $stF));
    $exactN = (int) ($vc['by'][$stF] ?? 0);
    if ($exactN > $inList) {
        // Danh sách chính chỉ có video tốn tiền nhiều nhất: lấy riêng đủ video của trạng thái này
        $bs = TikTokAds::videosByStatus((string) $c['id'], $from, $to, $stF);
        if ($bs['data'] || !$bs['pending']) {
            $seen = array_flip(array_column($bs['data'], 'id'));
            $src = array_merge($bs['data'], array_filter($cd['videos'], static fn ($x) => !isset($seen[$x['id']])));
        }
        $waitStatus = $bs['pending'];
    }
}
// Video không dùng được / cần ủy quyền: đối chiếu đơn affiliate thật để ra lý do cụ thể từng video
$evi = [];
$eviN = [];
if (in_array($stF, ['UNAVAILABLE', 'AUTHORIZATION_NEEDED'], true)) {
    $evi = TikTokAds::evidence(array_column(array_filter($src, static fn ($x) => $x['status'] === $stF), 'id'), $cd['products'] ?? []);
    foreach ($evi as $ev) {
        $eviN[$ev['k']] = ($eviN[$ev['k']] ?? 0) + 1;
    }
}
$rows = [];
$needle = mb_strtolower($vq);
foreach ($src as $x) {
    if ($vr !== '' && ($evi[$x['id']]['k'] ?? '') !== $vr) {
        continue;
    }
    [$sl, $st, $act] = TikTokAds::VIDEO_STATUS[$x['status']] ?? [$x['status'] ?: '—', 'info', false];
    $grp = $x['status'] === 'EXCLUDED' ? 'ex' : ($act ? 'on' : 'off');
    if (in_array($vf, ['on', 'off', 'ex'], true) && $grp !== $vf) {
        continue;
    }
    if ($stF !== null && $x['status'] !== $stF && !($stF === 'NOT_DELIVERING' && $x['status'] === 'NOT_DELIVERYING')) {
        continue;
    }
    $title = $x['title'] !== '' ? $x['title'] : 'Video #' . substr($x['id'], -6);
    if ($needle !== '' && !str_contains(mb_strtolower($title . ' ' . $x['account'] . ' ' . $x['id'] . ' ' . $sl), $needle)) {
        continue;
    }
    $x += ['_sl' => $sl, '_st' => $st, '_title' => $title];
    $rows[] = $x;
}
$key = static fn (array $x): float|string => match ($vs) {
    'title' => mb_strtolower($x['_title']), 'status' => $x['_sl'], 'rev' => (float) $x['rev'], 'roi' => (float) ($x['roi'] ?? -1),
    'impr' => (float) $x['impr'], 'cvr' => (float) ($x['ad_conversion_rate'] ?? 0), 'v2s' => (float) ($x['ad_video_view_rate_2s'] ?? 0),
    'p100' => (float) ($x['ad_video_view_rate_p100'] ?? 0), default => (float) $x['cost'],
};
usort($rows, static fn ($a, $b) => $vd === 'asc' ? $key($a) <=> $key($b) : $key($b) <=> $key($a));
$found = count($rows);
$pages = max(1, (int) ceil($found / $perPage));
$vp = min($vp, $pages);
$pageRows = array_slice($rows, ($vp - 1) * $perPage, $perPage);
$hidden = static function (string $extra = '') use ($from, $to, $c): string {
    return csrf_field() . '<input type="hidden" name="from" value="' . e($from) . '"><input type="hidden" name="to" value="' . e($to) . '">'
        . '<input type="hidden" name="c" value="' . e($c['id']) . '"><input type="hidden" name="campaign_id" value="' . e($c['id']) . '">' . $extra;
};
$th = static function (string $k, string $label, string $small = '', bool $num = true) use ($vs, $vd, $vurl): string {
    $on = $vs === $k;
    $dir = $on ? ($vd === 'desc' ? 'asc' : 'desc') : ($num ? 'desc' : 'asc');
    return '<th' . ($num ? ' class="num"' : '') . ($on ? ' aria-sort="' . ($vd === 'asc' ? 'ascending' : 'descending') . '"' : '') . '>'
        . '<a href="' . e($vurl(['vs' => $k, 'vd' => $dir, 'vp' => 1])) . '" data-vnav title="Bấm để sắp xếp">' . e($label) . ($on ? ($vd === 'asc' ? ' ▲' : ' ▼') : '') . '</a>'
        . ($small !== '' ? '<small>' . e($small) . '</small>' : '') . '</th>';
};
$chip = static fn (string $f, string $label, int $n) => '<a class="' . ($vf === $f ? 'on' : '') . '" href="' . e($vurl(['vf' => $f, 'vp' => 1])) . '" data-vnav>' . e($label) . ' ' . num($n) . '</a>';
$cols = $canEdit ? 11 : 9;
?>
<div data-vid-pane>
    <?php if ($cd['videosError']): ?><div class="alert warn"><?= e($cd['videosError']) ?></div><?php endif; ?>
    <?php if ($c['type'] === 'LIVE_GMV_MAX'): ?>
        <p class="muted">Chiến dịch LIVE không có danh sách video sản phẩm. Xem số theo phiên live trong TikTok Ads Manager.</p>
    <?php else: ?>
    <header class="tta-head">
        <div class="tta-chips tta-chips-a">
            <?= $chip('all', 'Tất cả', $vc['total']) ?>
            <?= $chip('on', 'Đang chạy', $vc['active']) ?>
            <?= $chip('off', 'Không chạy', max(0, $vc['total'] - $vc['active'] - $exN)) ?>
            <?= $exN ? $chip('ex', 'Đã loại', $exN) : '' ?>
        </div>
        <form method="get" action="<?= e(url()) ?>" class="tta-tools" data-vsearch>
            <input type="hidden" name="p" value="tiktok-ads"><input type="hidden" name="c" value="<?= e($c['id']) ?>">
            <input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="to" value="<?= e($to) ?>">
            <?php if ($vf !== 'all'): ?><input type="hidden" name="vf" value="<?= e($vf) ?>"><?php endif; ?>
            <?php if ($vr !== ''): ?><input type="hidden" name="vr" value="<?= e($vr) ?>"><?php endif; ?>
            <?php if ($vs !== 'cost'): ?><input type="hidden" name="vs" value="<?= e($vs) ?>"><input type="hidden" name="vd" value="<?= e($vd) ?>"><?php endif; ?>
            <input type="search" name="vq" class="tta-q" value="<?= e($vq) ?>" placeholder="Tìm tiêu đề, tài khoản, mã video…" aria-label="Tìm video">
        </form>
    </header>
    <?php
    $by = $vc['by'] ?? [];
    $order = ['DELIVERING', 'LEARNING', 'IN_QUEUE', 'NOT_DELIVERING', 'AUTHORIZATION_NEEDED', 'UNAVAILABLE', 'REJECTED', 'NOT_ACTIVE', 'EXCLUDED'];
    ?>
    <div class="tta-fgroups">
        <?php if ($ins): ?>
            <div class="tta-chips tta-chips-a tta-chips-s"><span class="muted">Đánh giá 7 ngày:</span>
                <?= $chip('star', '★ Nổi bật', count($ins['stars'] ?? [])) ?>
                <?= $chip('good', 'Hiệu quả', (int) ($ins['goodN'] ?? 0)) ?>
                <?= $chip('bad', 'Không hiệu quả', (int) ($ins['badN'] ?? 0)) ?>
            </div>
        <?php endif; ?>
        <div class="tta-chips tta-chips-a tta-chips-s"><span class="muted">Trạng thái TikTok:</span>
            <?php foreach ($order as $s0): $n0 = (int) ($by[$s0] ?? 0); if ($n0 <= 0 && $vf !== strtolower($s0)) { continue; } ?>
                <a class="<?= $vf === strtolower($s0) ? 'on' : '' ?> st-<?= e(TikTokAds::VIDEO_STATUS[$s0][1]) ?>" href="<?= e($vurl(['vf' => strtolower($s0), 'vp' => 1])) ?>" data-vnav title="<?= e(TikTokAds::STATUS_INFO[$s0][0]) ?>"><?= e(TikTokAds::VIDEO_STATUS[$s0][0]) ?> <?= num($n0) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if (isset($TAGS[$vf]) || $stF !== null): ?>
        <div class="tta-why-box">
            <?php if ($stF !== null): $inf = TikTokAds::STATUS_INFO[$stF]; ?>
                <b><?= e(TikTokAds::VIDEO_STATUS[$stF][0]) ?> · <?= num((int) ($by[$stF] ?? $found)) ?> video</b>
                <p><span class="muted">Vì sao:</span> <?= e($inf[0]) ?></p>
                <p><span class="muted">Nên làm:</span> <?= e($inf[1]) ?></p>
                <?php if ($eviN): ?>
                    <p><span class="muted">Đối chiếu đơn affiliate thật (<?= num(array_sum($eviN)) ?> video):</span></p>
                    <div class="tta-chips tta-chips-a tta-chips-s">
                        <a class="<?= $vr === '' ? 'on' : '' ?>" href="<?= e($vurl(['vr' => '', 'vp' => 1])) ?>" data-vnav>Tất cả <?= num(array_sum($eviN)) ?></a>
                        <?php foreach (TikTokAds::EVIDENCE_LABEL as $ek => $el): if (empty($eviN[$ek])) { continue; } ?>
                            <a class="<?= $vr === $ek ? 'on' : '' ?>" href="<?= e($vurl(['vr' => $ek, 'vp' => 1])) ?>" data-vnav><?= e($el) ?> <?= num($eviN[$ek]) ?></a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($waitStatus): ?><p class="muted" data-vid-wait>Đang lấy đủ danh sách video trạng thái này từ TikTok… bảng tự cập nhật sau vài giây.</p>
                <?php elseif ($found < (int) ($by[$stF] ?? 0)): ?><p class="muted">Bảng liệt kê <?= num($found) ?> / <?= num((int) $by[$stF]) ?> video (TikTok trả tối đa 6.000 video mỗi trạng thái).</p><?php endif; ?>
            <?php else: ?>
                <b><?= e($TAGS[$vf][0]) ?> · <?= num($found) ?> video</b>
                <p><span class="muted">Vì sao:</span> <?= e(match ($vf) {
                    'star' => 'Số ít video tạo ra phần lớn doanh thu video 7 ngày (cộng dồn tới 60%, tối đa 20 video).',
                    'good' => 'Có đơn đều, ROI ≥ mục tiêu, chi tiêu và lượt hiển thị đủ lớn so với các video khác của chiến dịch (ngưỡng lấy từ số thật, xem tab Video hiệu quả).',
                    default => 'Tiêu tiền nhiều mà ROI thấp kéo dài / chưa ra đơn, hoặc đang chạy mà hiển thị và tỉ lệ xem 2s thuộc nhóm thấp nhất.',
                }) ?> Lý do riêng ghi dưới từng video.</p>
                <p><span class="muted">Nên làm:</span> <?= e(match ($vf) {
                    'star' => 'Làm thêm video cùng kiểu mở đầu / cùng creator; không loại, không đổi ROI liên tục.',
                    'good' => 'Giữ chạy; video đang bị loại hoặc không phân phối thì thêm lại / đặt thêm video tương tự.',
                    default => 'Cân nhắc loại video ROI thấp kéo dài để dồn tiền cho video tốt (TikTok khuyên không loại chỉ vì ROI thấp vài ngày đầu).',
                }) ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($vf === 'all' && ($vc['shown'] ?? $vc['total']) < $vc['total']): ?>
        <p class="muted tta-note">Chiến dịch có <?= num($vc['total']) ?> video (tổng thật từ TikTok). Bảng liệt kê <?= num($vc['shown']) ?> video chi tiêu nhiều nhất trong khoảng ngày đã chọn; các video còn lại không tiêu tiền.</p>
    <?php endif; ?>
    <?= $canEdit ? '<form method="post" action="' . e(url('tiktok-ads-video')) . '" data-video-form>' . $hidden('<input type="hidden" name="action" value="REMOVE">') : '<div>' ?>
        <?php if ($canEdit): ?>
            <div class="tta-bulk">
                <button class="btn-ghost sm" type="submit" name="action" value="REMOVE" data-bulk data-confirm="Loại {n} video đã chọn khỏi chiến dịch? TikTok sẽ không dùng các video này để chạy quảng cáo nữa (thêm lại được)."><?= icon('minus', 'ico sm') ?> Loại video đã chọn</button>
                <button class="btn-ghost sm" type="submit" name="action" value="ADD" data-bulk data-confirm="Thêm lại {n} video đã chọn vào chiến dịch?"><?= icon('plus', 'ico sm') ?> Thêm lại</button>
            </div>
        <?php endif; ?>
        <div class="tta-wrap">
            <table class="tbl tta-tbl tta-vid">
                <thead><tr>
                    <?php if ($canEdit): ?><th class="tta-ck"><input type="checkbox" data-check-all aria-label="Chọn tất cả"></th><?php endif; ?>
                    <?= $th('title', 'Video', '', false) ?>
                    <?= $th('status', 'Trạng thái', '', false) ?>
                    <?= $th('cost', 'Chi phí', '/đơn') ?>
                    <?= $th('rev', 'Doanh thu gộp', 'đơn') ?>
                    <?= $th('roi', 'ROI') ?>
                    <?= $th('impr', 'Hiển thị SP', 'click · CTR') ?>
                    <?= $th('cvr', 'Chuyển đổi', 'đơn ÷ click') ?>
                    <?= $th('v2s', 'Xem 2s / 6s', 'tỉ lệ') ?>
                    <?= $th('p100', 'Xem hết', '25% · 50%') ?>
                    <?php if ($canEdit): ?><th></th><?php endif; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($pageRows as $x):
                    $sl = $x['_sl']; $title = $x['_title'];
                    $val = $x['id'] . '|' . implode(',', $x['spu']); ?>
                    <tr>
                        <?php if ($canEdit): ?><td class="tta-ck"><input type="checkbox" name="item[]" value="<?= e($val) ?>" aria-label="Chọn video"></td><?php endif; ?>
                        <td class="tta-name">
                            <div class="tta-vt">
                                <?php if ($x['avatar'] !== ''): ?><img src="<?= e($x['avatar']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="tta-av"><?= icon('video', 'ico sm') ?></span><?php endif; ?>
                                <div>
                                    <a class="tta-clip" href="https://www.tiktok.com/@/video/<?= e($x['id']) ?>" target="_blank" rel="noopener" title="Mở video trên TikTok"><?= e($title) ?></a>
                                    <small class="muted"><?= $x['account'] !== '' ? '@' . e($x['account']) . ' · ' : '' ?>#<?= e($x['id']) ?></small>
                                </div>
                            </div>
                        </td>
                        <td data-l="Trạng thái" class="tta-st">
                            <span class="pill <?= $x['_st'] ?>"><?= e($sl) ?></span>
                            <?php if (isset($evi[$x['id']])): ?>
                                <small class="tta-rs"><b><?= e(TikTokAds::EVIDENCE_LABEL[$evi[$x['id']]['k']]) ?>:</b> <?= e($evi[$x['id']]['why']) ?></small>
                            <?php elseif (in_array($x['status'], ['UNAVAILABLE', 'AUTHORIZATION_NEEDED', 'NOT_ACTIVE'], true) && ($x['auth'] ?? '') !== ''): ?>
                                <small class="tta-rs"><b><?= e(TikTokAds::AUTH_SOURCE[$x['auth']] ?? ('Nguồn video: ' . $x['auth'])) ?></b></small>
                            <?php endif; ?>
                            <?php if ($stF === null && isset(TikTokAds::STATUS_INFO[$x['status']])): ?><small class="tta-rs" title="<?= e(TikTokAds::STATUS_INFO[$x['status']][1]) ?>"><?= e(TikTokAds::STATUS_INFO[$x['status']][0]) ?></small><?php endif; ?>
                            <?php if (isset($tag[$x['id']])): $tg = $tag[$x['id']]; ?>
                                <span class="pill <?= $TAGS[$tg['t']][1] ?> tta-tg"><?= e($TAGS[$tg['t']][0]) ?></span>
                                <small class="tta-rs"><?= e(implode(' · ', $tg['why'])) ?></small><?= $tg['t'] === 'bad' ? tta_days($tg['x'], $money) : '' ?>
                            <?php endif; ?>
                        </td>
                        <td class="num" data-l="Chi phí"><b><?= $money($x['cost']) ?></b><small><?= $x['cpo'] !== null ? $money($x['cpo']) . '/đơn' : '—' ?></small></td>
                        <td class="num" data-l="Doanh thu gộp"><?= $money($x['rev']) ?><small><?= num($x['orders']) ?> đơn</small></td>
                        <td class="num" data-l="ROI"><b class="gold-t"><?= $r2($x['roi']) ?></b></td>
                        <td class="num" data-l="Hiển thị SP"><?= num($x['impr']) ?><small><?= num($x['clicks']) ?> click · <?= $pc($x['ctr']) ?></small></td>
                        <td class="num" data-l="Chuyển đổi"><?= $pc($x['ad_conversion_rate']) ?></td>
                        <td class="num" data-l="Xem 2s / 6s"><?= $pc($x['ad_video_view_rate_2s']) ?><small><?= $pc($x['ad_video_view_rate_6s']) ?></small></td>
                        <td class="num" data-l="Xem hết"><?= $pc($x['ad_video_view_rate_p100']) ?><small><?= $pc($x['ad_video_view_rate_p25']) ?> · <?= $pc($x['ad_video_view_rate_p50']) ?></small></td>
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
                <?php if (!$pageRows): ?>
                    <tr><td colspan="<?= $cols ?>" class="tta-empty"><?= ($cd['pending'] ?? false) ? 'Đang tải video từ TikTok… trang tự hiện sau vài giây.' : ($cd['videosError'] ? 'Chưa lấy được danh sách video.' : ($cd['videos'] ? 'Không có video nào khớp bộ lọc.' : 'Chưa có video nào trong khoảng ngày này.')) ?></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?= $canEdit ? '</form>' : '</div>' ?>
    <div class="tta-foot">
        <small class="muted">Số theo video gồm cả đơn tự nhiên từ video đang chạy QC (cách TikTok tính GMV Max). Loại / thêm lại video: TikTok cập nhật trạng thái sau ~20 phút.</small>
        <?php if ($found): ?>
            <nav class="tta-pager">
                <?php if ($vp > 1): ?><a href="<?= e($vurl(['vp' => $vp - 1])) ?>" data-vnav aria-label="Trang trước">‹</a><?php endif; ?>
                <?php
                $win = array_unique(array_filter([1, $vp - 2, $vp - 1, $vp, $vp + 1, $vp + 2, $pages], static fn ($n) => $n >= 1 && $n <= $pages));
                sort($win);
                $prev = 0;
                foreach ($win as $n):
                    if ($n - $prev > 1): ?><span class="muted">…</span><?php endif; $prev = $n; ?>
                    <a class="<?= $n === $vp ? 'on' : '' ?>" href="<?= e($vurl(['vp' => $n])) ?>" data-vnav><?= $n ?></a>
                <?php endforeach; ?>
                <?php if ($vp < $pages): ?><a href="<?= e($vurl(['vp' => $vp + 1])) ?>" data-vnav aria-label="Trang sau">›</a><?php endif; ?>
                <small class="muted"><?= num(($vp - 1) * $perPage + 1) ?>–<?= num(min($found, $vp * $perPage)) ?> / <?= num($found) ?> video</small>
            </nav>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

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
$vf = in_array($g('vf'), ['on', 'off', 'ex'], true) ? $g('vf') : 'all';
$vq = mb_substr(trim($g('vq')), 0, 80);
$vs = isset($sorts[$g('vs')]) ? $g('vs') : 'cost';
$vd = $g('vd') === 'asc' ? 'asc' : 'desc';
$vp = max(1, (int) $g('vp'));
$vurl = static function (array $over = []) use ($c, $from, $to, $vf, $vq, $vs, $vd, $vp): string {
    $q = array_merge(['c' => $c['id'], 'from' => $from, 'to' => $to, 'vf' => $vf, 'vq' => $vq, 'vs' => $vs, 'vd' => $vd, 'vp' => $vp], $over);
    $q = array_filter($q, static fn ($v, $k) => !(($k === 'vf' && $v === 'all') || ($k === 'vq' && $v === '') || ($k === 'vs' && $v === 'cost') || ($k === 'vd' && $v === 'desc') || ($k === 'vp' && (int) $v === 1)), ARRAY_FILTER_USE_BOTH);
    return url('tiktok-ads', $q);
};

$rows = [];
$needle = mb_strtolower($vq);
foreach ($cd['videos'] as $x) {
    [$sl, $st, $act] = TikTokAds::VIDEO_STATUS[$x['status']] ?? [$x['status'] ?: '—', 'info', false];
    $grp = $x['status'] === 'EXCLUDED' ? 'ex' : ($act ? 'on' : 'off');
    if ($vf !== 'all' && $grp !== $vf) {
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
            <?php if ($vs !== 'cost'): ?><input type="hidden" name="vs" value="<?= e($vs) ?>"><input type="hidden" name="vd" value="<?= e($vd) ?>"><?php endif; ?>
            <input type="search" name="vq" class="tta-q" value="<?= e($vq) ?>" placeholder="Tìm tiêu đề, tài khoản, mã video…" aria-label="Tìm video">
        </form>
    </header>
    <?php if (($vc['shown'] ?? $vc['total']) < $vc['total']): ?>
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
                        <td data-l="Trạng thái"><span class="pill <?= $x['_st'] ?>"><?= e($sl) ?></span></td>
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

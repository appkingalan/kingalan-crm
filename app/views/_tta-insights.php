<?php
/**
 * Thẻ "Gợi ý tối ưu" của chiến dịch GMV Max: video nên tăng cường, video kém hiệu quả, phân phối kho video.
 * Số thật 7 ngày gần nhất (TikTokAds::videoInsights).
 * @var array $cd @var bool $canEdit @var string $from @var string $to
 */
$c = $cd['c'];
$in = $cd['insights'];
$part = in_array($part ?? '', ['bad', 'star'], true) ? $part : 'good';
$th = $in['th'] ?? [];
$money = static fn (?float $v): string => $v === null ? '—' : num(round($v)) . 'đ';
$r2 = static fn (?float $v): string => $v === null ? '—' : num($v, 2);
$pc = static fn (?float $v): string => $v === null ? '—' : num($v, abs($v) < 10 ? 2 : 1) . '%';
$hidden = static function () use ($from, $to, $c): string {
    return csrf_field() . '<input type="hidden" name="from" value="' . e($from) . '"><input type="hidden" name="to" value="' . e($to) . '">'
        . '<input type="hidden" name="c" value="' . e($c['id']) . '"><input type="hidden" name="campaign_id" value="' . e($c['id']) . '"><input type="hidden" name="action" value="REMOVE">';
};
$vt = static function (array $x): string {
    $title = $x['title'] !== '' ? $x['title'] : 'Video #' . substr($x['id'], -6);
    [$sl, $st] = TikTokAds::VIDEO_STATUS[$x['status']] ?? [$x['status'] ?: '—', 'info'];
    return '<div class="tta-vt">' . ($x['avatar'] !== '' ? '<img src="' . e($x['avatar']) . '" alt="" loading="lazy" referrerpolicy="no-referrer">' : '<span class="tta-av">' . icon('video', 'ico sm') . '</span>')
        . '<div><a class="tta-clip" href="https://www.tiktok.com/@/video/' . e($x['id']) . '" target="_blank" rel="noopener">' . e($title) . '</a>'
        . '<small class="muted">' . ($x['account'] !== '' ? '@' . e($x['account']) . ' · ' : '') . '#' . e($x['id']) . ' · <span class="pill ' . $st . ' xs">' . e($sl) . '</span></small></div></div>';
};
$statusRows = [
    'DELIVERING' => 'Đang phân phối', 'LEARNING' => 'Đang học', 'IN_QUEUE' => 'Chờ thử', 'NOT_DELIVERING' => 'Không phân phối',
    'NOT_ACTIVE' => 'Ngừng (30 ngày không bán)', 'AUTHORIZATION_NEEDED' => 'Cần ủy quyền', 'EXCLUDED' => 'Đã loại', 'UNAVAILABLE' => 'Không dùng được', 'REJECTED' => 'Bị từ chối',
];
?>
<?php if (!$in): ?>
    <p class="muted">Chiến dịch LIVE không có gợi ý theo video.</p>
<?php elseif (!$in['listed'] && ($cd['pending'] ?? false)): ?>
    <p class="muted">Đang tải số 7 ngày từ TikTok… trang tự hiện sau vài giây.</p>
<?php else: ?>
<div class="tta-ins">
    <p class="muted tta-ins-lead">Tính từ số thật 7 ngày gần nhất của TikTok; ngưỡng tốt / kém lấy theo phân bố số liệu của <?= num($th['n'] ?? 0) ?> video đã chi từ 1 lần chi phí/đơn trở lên trong chính chiến dịch này, tự đổi theo số mới. ROI 7 ngày <b><?= $r2($in['roi7']) ?></b> · mục tiêu <b><?= $r2($in['target']) ?></b><?= $in['cpo7'] ? ' · chi phí/đơn <b>' . $money($in['cpo7']) . '</b>' : '' ?>.</p>

    <?php if ($part === 'star'): ?>
    <section class="tta-ins-box">
        <header class="tta-head"><h3><?= icon('star', 'ico sm') ?> Video nổi bật <small><?= num(count($in['stars'])) ?> video kéo phần lớn doanh thu 7 ngày</small></h3></header>
        <div class="tta-wrap">
            <table class="tbl tta-tbl tta-vid">
                <thead><tr><th>Video</th><th class="num">Doanh thu<small>% doanh thu video</small></th><th class="num">Chi phí<small>/đơn</small></th><th class="num">ROI</th><th class="num">Xem 2s / 6s</th><th class="num">CTR<small>chuyển đổi</small></th></tr></thead>
                <tbody>
                <?php foreach ($in['stars'] as $x): ?>
                    <tr>
                        <td class="tta-name"><?= $vt($x) ?></td>
                        <td class="num" data-l="Doanh thu"><b><?= $money($x['rev']) ?></b><small><?= num($x['share'], 1) ?>% · <?= num($x['orders']) ?> đơn</small></td>
                        <td class="num" data-l="Chi phí"><?= $money($x['cost']) ?><small><?= $x['cpo'] !== null ? $money($x['cpo']) . '/đơn' : '—' ?></small></td>
                        <td class="num" data-l="ROI"><b class="gold-t"><?= $r2($x['roi']) ?></b></td>
                        <td class="num" data-l="Xem 2s / 6s"><?= $pc($x['ad_video_view_rate_2s']) ?><small><?= $pc($x['ad_video_view_rate_6s']) ?></small></td>
                        <td class="num" data-l="CTR"><?= $pc($x['ctr']) ?><small><?= $pc($x['ad_conversion_rate']) ?></small></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$in['stars']): ?><tr><td colspan="6" class="tta-empty">Chưa có video nào ra doanh thu trong 7 ngày.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php if ($in['stars']): ?>
    <section class="tta-ins-box">
        <header class="tta-head"><h3><?= icon('bulb', 'ico sm') ?> Video nổi bật khác video thường ở đâu</h3></header>
        <div class="tta-dist">
            <?php foreach ($in['starCmp'] as [$lb, $a, $b]): if ($a === null) { continue; } ?>
                <div class="tta-dist-i"><b><?= $pc($a) ?></b><span><?= e($lb) ?> · video thường <?= $pc($b) ?></span></div>
            <?php endforeach; ?>
        </div>
        <?php if ($in['starCreators']): ?>
            <p class="muted tta-note">Creator có video nổi bật:
                <?php foreach ($in['starCreators'] as $acc => $cr): ?><span class="tta-g">@<?= e((string) $acc) ?> <i><?= num($cr['n']) ?> video · <?= $money($cr['rev']) ?></i></span> <?php endforeach; ?>
            </p>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <section class="tta-ins-box">
        <header class="tta-head"><h3><?= icon('target', 'ico sm') ?> Làm sao để chiến dịch có nhiều video nổi bật</h3></header>
        <ol class="tta-tips"><?php foreach ($in['starTips'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?></ol>
    </section>
    <?php elseif ($part === 'good'): ?>
    <section class="tta-ins-box">
        <header class="tta-head"><h3><?= icon('trending', 'ico sm') ?> Video hiệu quả nên tăng cường <small><?= num($in['goodN']) ?> video</small></h3></header>
        <p class="muted tta-note">Từ <?= num($th['goodOrders']) ?> đơn trở lên, ROI ≥ mục tiêu <?= $r2($in['target']) ?>, chi ≥ <?= $money($th['goodCost']) ?> và ≥ <?= num($th['goodImpr']) ?> lượt hiển thị (mức trung vị / 25% của các video đã chi từ 1 lần chi phí/đơn trở lên; bỏ video gần như không tốn tiền vì ROI ảo); ưu tiên video đang được chi ít hoặc bị loại. Cách tăng cường: giữ trong chiến dịch (thêm lại nếu đã loại), làm thêm video cùng kiểu mở đầu / góc quay, gửi cho KOC làm theo.</p>
        <?= $canEdit ? '<form method="post" action="' . e(url('tiktok-ads-video')) . '" data-video-form>' . $hidden() : '<div>' ?>
        <div class="tta-wrap">
            <table class="tbl tta-tbl tta-vid">
                <thead><tr><th>Video</th><th class="num">Chi phí<small>/đơn</small></th><th class="num">Doanh thu<small>đơn</small></th><th class="num">ROI</th><th class="num">CTR<small>chuyển đổi</small></th><th>Vì sao</th><?php if ($canEdit): ?><th></th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($in['good'] as $x): $val = $x['id'] . '|' . implode(',', $x['spu']); ?>
                    <tr>
                        <td class="tta-name"><?= $vt($x) ?></td>
                        <td class="num" data-l="Chi phí"><b><?= $money($x['cost']) ?></b><small><?= $x['cpo'] !== null ? $money($x['cpo']) . '/đơn' : '—' ?></small></td>
                        <td class="num" data-l="Doanh thu"><?= $money($x['rev']) ?><small><?= num($x['orders']) ?> đơn</small></td>
                        <td class="num" data-l="ROI"><b class="gold-t"><?= $r2($x['roi']) ?></b></td>
                        <td class="num" data-l="CTR"><?= $pc($x['ctr']) ?><small><?= $pc($x['ad_conversion_rate']) ?></small></td>
                        <td data-l="Vì sao"><span class="tta-why ok"><?= e(implode(' · ', $x['why'])) ?></span></td>
                        <?php if ($canEdit): ?><td class="tta-act"><?php if ($x['status'] === 'EXCLUDED'): ?><button class="linkbtn" type="button" data-one="<?= e($val) ?>" data-act="ADD" data-confirm="Thêm lại video này vào chiến dịch?">Thêm lại</button><?php endif; ?></td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$in['good']): ?><tr><td colspan="7" class="tta-empty">Chưa có video nào đủ 2 đơn và đạt ROI mục tiêu trong 7 ngày.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= $canEdit ? '</form>' : '</div>' ?>
    </section>
    <?php else: ?>
    <section class="tta-ins-box">
        <header class="tta-head"><h3><?= icon('flag', 'ico sm') ?> Video không hiệu quả <small><?= num($in['badN']) ?> video<?= $in['badCost'] > 0 ? ' · ROI thấp đã chi ' . $money($in['badCost']) : '' ?></small></h3></header>
        <p class="muted tta-note">ROI thấp kéo dài: chi ≥ <?= $money($th['badCost']) ?> trong 7 ngày (nhiều hơn 75% video của chiến dịch) mà không ra đơn hoặc ROI ≤ <?= $r2($th['badRoi']) ?> (nhóm 25% thấp nhất). Hiển thị yếu: đang chạy, dưới <?= num($th['weakImpr']) ?> lượt và xem 2s dưới <?= $pc($th['weak2s']) ?> (cùng nhóm 25% thấp nhất), chưa ra đơn. Chọn rồi bấm loại để dồn tiền cho video tốt. Lưu ý TikTok khuyên không loại video chỉ vì ROI thấp vài ngày đầu (video còn kéo đơn tự nhiên): xem cột doanh thu trước khi loại.</p>
        <?= $canEdit ? '<form method="post" action="' . e(url('tiktok-ads-video')) . '" data-video-form>' . $hidden() : '<div>' ?>
        <?php if ($canEdit && $in['bad']): ?>
            <div class="tta-bulk">
                <button class="btn-ghost sm" type="submit" name="action" value="REMOVE" data-bulk data-confirm="Loại {n} video kém hiệu quả khỏi chiến dịch? TikTok sẽ ngừng dùng các video này (thêm lại được)."><?= icon('minus', 'ico sm') ?> Loại video đã chọn</button>
            </div>
        <?php endif; ?>
        <div class="tta-wrap">
            <table class="tbl tta-tbl tta-vid">
                <thead><tr><?php if ($canEdit): ?><th class="tta-ck"><input type="checkbox" data-check-all aria-label="Chọn tất cả"></th><?php endif; ?><th>Video</th><th class="num">Chi phí<small>/đơn</small></th><th class="num">Doanh thu<small>đơn</small></th><th class="num">ROI</th><th class="num">Hiển thị<small>xem 2s</small></th><th>Vì sao <small>7 ngày: đỏ = kém, xanh = đạt, xám = không chi</small></th></tr></thead>
                <tbody>
                <?php foreach ($in['bad'] as $x): $val = $x['id'] . '|' . implode(',', $x['spu']); ?>
                    <tr>
                        <?php if ($canEdit): ?><td class="tta-ck"><input type="checkbox" name="item[]" value="<?= e($val) ?>" aria-label="Chọn video"></td><?php endif; ?>
                        <td class="tta-name"><?= $vt($x) ?></td>
                        <td class="num" data-l="Chi phí"><b><?= $money($x['cost']) ?></b><small><?= $x['cpo'] !== null ? $money($x['cpo']) . '/đơn' : '—' ?></small></td>
                        <td class="num" data-l="Doanh thu"><?= $money($x['rev']) ?><small><?= num($x['orders']) ?> đơn</small></td>
                        <td class="num" data-l="ROI"><b class="down"><?= $r2($x['roi']) ?></b></td>
                        <td class="num" data-l="Hiển thị"><?= num($x['impr']) ?><small><?= $pc($x['ad_video_view_rate_2s']) ?></small></td>
                        <td data-l="Vì sao"><span class="tta-why bad"><?= e(implode(' · ', $x['why'])) ?></span><?= tta_days($x, $money) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$in['bad']): ?><tr><td colspan="7" class="tta-empty">Không có video nào kém hiệu quả kéo dài trong 7 ngày.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?= $canEdit ? '</form>' : '</div>' ?>
        <?php if ($in['badN'] > count($in['bad'])): ?><p class="muted tta-note">Đang hiện <?= num(count($in['bad'])) ?> video tốn tiền nhất trên <?= num($in['badN']) ?>.</p><?php endif; ?>
    </section>
    <section class="tta-ins-box">
        <header class="tta-head"><h3><?= icon('zap', 'ico sm') ?> Phân phối kho video <small><?= num($in['active']) ?> / <?= num($in['total']) ?> video đang chạy</small></h3></header>
        <div class="tta-dist">
            <?php foreach ($statusRows as $k => $lb): $n = (int) ($in['by'][$k] ?? 0); if (!$n) { continue; } ?>
                <div class="tta-dist-i"><b><?= num($n) ?></b><span><?= e($lb) ?></span><i style="width:<?= max(2, min(100, round($n / max(1, $in['total']) * 100))) ?>%"></i></div>
            <?php endforeach; ?>
        </div>
        <?php if (!$in['exactBy'] && $in['listed'] < $in['total']): ?><p class="muted tta-note">Số theo từng trạng thái đang được TikTok đếm lại (chạy nền), lần mở sau sẽ đủ.</p><?php endif; ?>
        <ol class="tta-tips">
            <?php foreach ($in['tips'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?>
        </ol>
    </section>
    <?php endif; ?>
</div>
<?php endif; ?>

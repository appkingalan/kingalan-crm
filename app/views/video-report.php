<?php
/**
 * Trang Phân tích video TikTok: khung tổng hợp + bảng từng video (lọc, tìm, sắp xếp, phân trang ở máy chủ).
 * @var int $win @var array $f @var array $shops @var ?array $shop @var ?array $vr @var ?array $state @var array $rows @var ?string $error
 */
$per = 20;
$found = count($rows);
$pages = max(1, (int) ceil($found / $per));
$tr = min($f['tr'], $pages);
$base = ['ky' => $win] + (count($shops) > 1 && $shop ? ['shop' => $shop['shop_id']] : []);
$link = static fn (array $o = []): string => url('phan-tich-video', array_filter($o + $base, static fn ($v) => $v !== ''));
$keep = ['loc' => $f['loc'], 'q' => $f['q'], 'xep' => $f['xep'], 'chieu' => $f['chieu']];
$money = static fn (float $v): string => num(round($v)) . 'đ';
$th = static function (string $k, string $lb, string $sm = '') use ($f, $link, $keep): string {
    $on = $f['xep'] === $k;
    $dir = $on && $f['chieu'] === 'giam' ? 'tang' : 'giam';
    return '<th class="num"' . ($on ? ' aria-sort="' . ($f['chieu'] === 'tang' ? 'ascending' : 'descending') . '"' : '') . '><a href="' . e($link(['xep' => $k, 'chieu' => $dir] + $keep)) . '#bang-video" title="Bấm để sắp xếp">' . e($lb) . '</a>'
        . ($sm !== '' ? '<small>' . e($sm) . '</small>' : '') . '</th>';
};
?>
<div class="dash tta">
    <header class="tta-top">
        <div class="tta-title"><span class="tta-ico"><?= icon('video') ?></span>
            <div><h1>Phân tích video <span>TikTok</span></h1><p>Video nào bán được, video nào tốn tiền, nên làm gì tiếp.</p></div></div>
        <div class="tta-top-r">
            <a class="btn-ghost sm" href="<?= e(url('tong-quan')) ?>"><?= icon('arrow-left', 'ico sm') ?> Dashboard CEO</a>
            <?php if ($vr): ?><a class="btn-ghost sm" href="<?= e(url('phan-tich-video-csv', array_filter($keep + $base))) ?>"><?= icon('download', 'ico sm') ?> Xuất CSV</a><?php endif; ?>
        </div>
    </header>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>
    <?php if ($state && $state['error'] !== ''): ?><div class="alert warn"><?= $vr ? 'Lần lấy số gần nhất bị lỗi, đang hiện số cũ' : 'Chưa lấy được số video' ?>. CRM tự thử lại mỗi giờ. Chi tiết: <?= e(TikTokLive::explain($state['error'])) ?></div><?php endif; ?>
    <?php if (!$vr && !$error): ?>
        <section class="panel" style="text-align:center;padding:36px 20px"><?= icon('video', 'ico gold') ?>
            <h2 style="margin:10px 0 6px"><?= $shop ? 'Đang lấy số từng video từ TikTok' : 'Chưa kết nối shop TikTok' ?></h2>
            <p class="muted"><?= $shop ? 'CRM tự lấy trong nền, thường xong sau 10 đến 20 phút. Mở lại trang này để xem.' : 'Kết nối shop để số liệu tự hiện ở đây.' ?></p>
            <?php if (!$shop): ?><a class="btn-gold" href="<?= e(url('tiktok')) ?>">Mở trang TikTok Shop</a><?php endif; ?></section>
    <?php endif; ?>
    <?php if ($vr): ?>
    <section class="panel tta-bar"><div class="tta-bar-row">
        <nav class="tta-presets"><?php foreach (VideoReport::WINDOWS as $w): ?><a class="<?= $w === $win ? 'on' : '' ?>" href="<?= e($link(['ky' => $w])) ?>"><?= $w ?> ngày gần nhất</a><?php endforeach; ?></nav>
        <?php if (count($shops) > 1): ?><nav class="tta-presets" aria-label="Gian hàng"><?php foreach ($shops as $s): ?><a class="<?= $s['shop_id'] === $shop['shop_id'] ? 'on' : '' ?>" href="<?= e($link(['shop' => $s['shop_id']])) ?>"><?= e($s['shop_name']) ?></a><?php endforeach; ?></nav><?php endif; ?>
        <small class="muted">CRM lấy số lúc <?= e(date('H:i d/m', $vr['at'])) ?></small>
    </div></section>
    <?php $vLink = $link; $vHome = false; require __DIR__ . '/_video-report.php'; ?>

    <section class="panel tta-panel" id="bang-video">
        <header class="tta-head"><h2><?= icon('video', 'ico') ?> Từng video <small><?= num($found) ?> video</small></h2>
            <form method="get" action="<?= e(url()) ?>#bang-video" class="tta-tools">
                <input type="hidden" name="p" value="phan-tich-video"><?php foreach ($base + ['loc' => $f['loc']] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endif; endforeach; ?>
                <input type="search" name="q" class="tta-q" value="<?= e($f['q']) ?>" placeholder="Tìm tên video, kênh, sản phẩm…" aria-label="Tìm video">
                <button class="btn-gold sm" type="submit">Tìm</button>
            </form></header>
        <div class="tta-chips tta-chips-a" style="margin-bottom:10px">
            <a class="<?= $f['loc'] === '' ? 'on' : '' ?>" href="<?= e($link(['q' => $f['q']])) ?>#bang-video">Tất cả <?= num(count($vr['videos'])) ?></a>
            <?php foreach (VideoReport::ACTIONS as $k => [, $lb]): if ($vr['act'][$k]['n'] || $f['loc'] === $k): ?>
                <a class="<?= $f['loc'] === $k ? 'on' : '' ?>" href="<?= e($link(['loc' => $k, 'q' => $f['q']])) ?>#bang-video"><?= e($lb) ?> <?= num($vr['act'][$k]['n']) ?></a>
            <?php endif; endforeach; ?>
        </div>
        <div class="tta-wrap"><table class="table tta-tbl">
            <thead><tr><th>Video</th><?= $th('gmv', 'GMV', 'TikTok Shop báo') ?><?= $th('units', 'Món bán', 'đơn SKU') ?><?= $th('views', 'Lượt xem', 'CTR') ?><?= $th('cost', 'Chi QC', 'doanh thu QC') ?><?= $th('roas', 'ROAS', 'chung ' . ($vr['roas'] !== null ? num($vr['roas'], 2) : '—')) ?><?= $th('loss', 'Hoàn huỷ', 'đơn KOC') ?><th>Đánh giá</th></tr></thead>
            <tbody>
            <?php foreach (array_slice($rows, ($tr - 1) * $per, $per) as $x): ?>
                <tr>
                    <td class="tta-name"><a class="tta-clip" href="<?= e(VideoReport::link($x)) ?>" target="_blank" rel="noopener"><?= e($x['title'] !== '' ? $x['title'] : 'Video #' . substr($x['id'], -6)) ?></a>
                        <small><?= $x['username'] !== '' ? '@' . e($x['username']) : 'chưa rõ kênh' ?><?= $x['posted'] ? ' · đăng ' . e(date('d/m/Y', $x['posted'])) : '' ?></small>
                        <?php if ($x['product'] !== ''): ?><small class="vrp-sp"><?= e($x['product']) ?></small><?php endif; ?></td>
                    <td class="num" data-l="GMV"><b><?= $money($x['gmv']) ?></b><?php if ($x['before'] && in_array('giam', $x['tags'], true)): ?><small>tuần trước <?= $money($x['before'][0]) ?><br>tuần này <?= $money($x['before'][1]) ?></small><?php endif; ?></td>
                    <td class="num" data-l="Món bán"><?= num($x['units']) ?><small><?= num($x['orders']) ?> đơn</small></td>
                    <td class="num" data-l="Lượt xem"><?= $x['views'] === null ? 'dưới ' . num(VideoReport::MIN_VIEWS) : num($x['views']) ?><small><?= $x['ctr'] !== null ? 'CTR ' . num($x['ctr'], 2) . '%' : '' ?></small></td>
                    <td class="num" data-l="Chi quảng cáo"><?php if ($x['cost'] > 0): ?><a class="gold" href="<?= e(url('tiktok-ads', ['c' => $x['campaign_id'], 'from' => $vr['from'], 'to' => $vr['to'], 'vq' => $x['id']])) ?>" title="Mở video này trong chiến dịch"><?= $money($x['cost']) ?></a><small><?= $money($x['ad_rev']) ?></small><?php else: ?>—<?php endif; ?></td>
                    <td class="num" data-l="ROAS"><?= $x['roas'] !== null ? num($x['roas'], 2) : '—' ?></td>
                    <td class="num" data-l="Hoàn huỷ"><?php if ($x['loss'] !== null): ?><?= num($x['loss'], 1) ?>%<small><?= num($x['lost_units']) ?> / <?= num($x['aff_units']) ?> món</small><?php else: ?>—<?php endif; ?></td>
                    <td class="tta-verdict"><?php foreach ($x['tags'] as $k): ?><span class="pill <?= VideoReport::ACTIONS[$k][0] ?>"><?= e(VideoReport::ACTIONS[$k][1]) ?></span> <?php endforeach; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="8" class="tta-empty">Không có video nào khớp. <a class="gold" href="<?= e($link()) ?>#bang-video">Xem tất cả</a></td></tr><?php endif; ?>
            </tbody></table></div>
        <?php if ($pages > 1): ?><div class="tta-foot"><small class="muted">Trang <?= num($tr) ?> / <?= num($pages) ?></small><div class="tta-pager">
            <?php if ($tr > 1): ?><a class="btn-ghost sm" href="<?= e($link(['tr' => $tr - 1] + $keep)) ?>#bang-video">Trang trước</a><?php endif; ?>
            <?php if ($tr < $pages): ?><a class="btn-ghost sm" href="<?= e($link(['tr' => $tr + 1] + $keep)) ?>#bang-video">Trang sau</a><?php endif; ?></div></div><?php endif; ?>
        <details class="tta-note"><summary>Cách tính</summary>
            <p>GMV, món bán, lượt xem: số TikTok Shop Analytics báo cho từng video, gồm video của KOC và kênh của shop, chậm 1 đến 2 ngày. Bảng gồm video có đơn, video từ <?= num(VideoReport::MIN_VIEWS) ?> lượt xem và video có tiêu tiền quảng cáo.</p>
            <p>ROAS = doanh thu / chi phí của video trong các chiến dịch GMV Max sản phẩm, không tính LIVE và thẻ sản phẩm. Video chi chưa bằng 1 đơn trung bình thì chưa xếp vào nhóm ROAS thấp.</p>
            <p>Hoàn huỷ = số món bị huỷ hoặc hoàn hết tiền / số món đã đặt qua link của KOC. TikTok không cho biết đơn thuộc video nào của kênh shop, nên các video đó để trống. Đơn mới có thể còn bị hoàn thêm sau này.</p>
            <?php if ($vr['cut']): ?><p>Kỳ này có nhiều video hơn giới hạn tải, bảng giữ các video có GMV và lượt xem cao nhất.</p><?php endif; ?>
            <?php if ($vr['adsError'] !== ''): ?><p>Số quảng cáo lỗi: <?= e($vr['adsError']) ?></p><?php endif; ?></details>
    </section>
    <?php endif; ?>
</div>

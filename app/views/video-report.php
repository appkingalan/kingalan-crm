<?php
/**
 * Trang Phân tích video TikTok: khung tổng hợp + bảng từng video (lọc, tìm, sắp xếp, phân trang ở máy chủ).
 * @var bool $canEdit @var ?array $sua video đang chỉnh @var array $camps chiến dịch của video đó @var ?string $flash
 * @var int $win @var array $f @var array $shops @var ?array $shop @var ?array $vr @var ?array $state @var array $rows @var ?string $error
 */
$per = 20;
$found = count($rows);
$pages = max(1, (int) ceil($found / $per));
$tr = min($f['tr'], $pages);
$base = ['ky' => $win] + (count($shops) > 1 && $shop ? ['shop' => $shop['shop_id']] : []);
$link = static fn (array $o = []): string => url('phan-tich-video', array_filter($o + $base, static fn ($v) => $v !== ''));
$keep = ['loc' => $f['loc'], 'q' => $f['q'], 'xep' => $f['xep'], 'chieu' => $f['chieu']];
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$hid = csrf_field();
foreach (['tr' => $tr] + $base + $keep as $k => $v) {
    $hid .= $v !== '' ? '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">' : '';
}
$sTitle = static fn (array $x): string => $x['title'] !== '' ? $x['title'] : 'Video #' . substr((string) $x['id'], -6);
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
    <?php // Kết quả vừa bấm: hiện ngay chỗ trang cuộn tới (bảng video hoặc ô Chỉnh), không để tận đầu trang
    $say = $flashMsg ? '<div class="alert vrp-say ' . e($flashTone) . '" role="status">' . e($flashMsg) . '</div>' : '';
    if (!$vr) { echo $say; } ?>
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

    <?php if ($sua): $x = $sua; ?>
    <section class="panel tta-panel" id="sua-video">
        <header class="tta-head"><h2><?= icon('settings', 'ico') ?> Chỉnh video</h2><a class="btn-ghost sm" href="<?= e($link(['tr' => $tr] + $keep)) ?>#bang-video">Đóng</a></header>
        <?= $say ?>
        <p><a class="gold" href="<?= e(VideoReport::link($x)) ?>" target="_blank" rel="noopener"><?= e($sTitle($x)) ?></a>
            <small class="muted"><?= $x['username'] !== '' ? '@' . e($x['username']) . ' · ' : '' ?>GMV <?= $money($x['gmv']) ?> · chi quảng cáo <?= $money($x['cost']) ?><?= $x['roas'] !== null ? ' · ROAS ' . num($x['roas'], 2) : '' ?></small></p>
        <h3 class="vrp-h">Trong các chiến dịch quảng cáo</h3>
        <?php if (!$camps): ?><p class="muted">Video này chưa nằm trong chiến dịch GMV Max sản phẩm nào mà CRM đọc được. TikTok tự đưa video vào chiến dịch khi video gắn đúng sản phẩm và shop được quyền dùng; CRM chỉ loại hoặc thêm lại được video đã từng có trong chiến dịch.</p><?php endif; ?>
        <ul class="vrp-camps">
        <?php foreach ($camps as $c): $vs = TikTokAds::VIDEO_STATUS[$c['status']] ?? ['Đã từng chạy', 'info', false]; ?>
            <li><div><a href="<?= e(url('tiktok-ads', ['c' => $c['campaign_id'], 'from' => $vr['from'], 'to' => $vr['to'], 'vq' => $x['id']])) ?>" title="Mở chiến dịch để chỉnh ngân sách, ROI"><?= e($c['campaign_name']) ?></a>
                    <small><span class="pill <?= $vs[1] ?>"><?= e($vs[0]) ?></span><?= $c['on'] ? '' : ' chiến dịch đang tắt, không tốn tiền; TikTok chỉ cho sửa video khi chiến dịch bật' ?></small></div>
                <?php $ad = $c['status'] === 'EXCLUDED'; if ($canEdit && VideoReport::blocked($c, $ad ? 'ADD' : 'REMOVE') === null): ?>
                <form method="post" action="<?= e(url('phan-tich-video-sua')) ?>" data-confirm="<?= $ad ? 'Thêm lại video vào chiến dịch này?' : 'Loại video khỏi chiến dịch này? Video vẫn còn trên TikTok và thêm lại được.' ?>"><?= $hid ?>
                    <input type="hidden" name="v" value="<?= e($x['id']) ?>"><input type="hidden" name="item[]" value="<?= e($x['id']) ?>"><input type="hidden" name="cid" value="<?= e($c['campaign_id']) ?>">
                    <button class="btn-ghost sm" type="submit" name="action" value="<?= $ad ? 'ADD' : 'REMOVE' ?>"><?= $ad ? 'Thêm lại' : 'Loại' ?></button></form>
                <?php endif; ?></li>
        <?php endforeach; ?>
        </ul>
        <?php if ($canEdit): ?>
        <form method="post" action="<?= e(url('phan-tich-video-sua')) ?>" class="vrp-note"><?= $hid ?><input type="hidden" name="v" value="<?= e($x['id']) ?>"><input type="hidden" name="item[]" value="<?= e($x['id']) ?>">
            <label>Ghi chú cho video<input type="text" name="note" maxlength="300" value="<?= e($x['note']) ?>" placeholder="Ví dụ: chờ KOC quay lại bản mới"></label>
            <button class="btn-gold sm" type="submit" name="action" value="NOTE">Lưu ghi chú</button>
            <button class="btn-ghost sm" type="submit" name="action" value="<?= $x['hide'] ? 'SHOW' : 'HIDE' ?>"><?= $x['hide'] ? 'Hiện lại trong đề xuất' : 'Ẩn khỏi đề xuất' ?></button>
        </form>
        <?php elseif ($x['note'] !== ''): ?><p>Ghi chú: <?= e($x['note']) ?></p><?php endif; ?>
        <p class="muted tta-note">CRM không xóa được bài đăng trên TikTok vì TikTok không mở quyền này cho ứng dụng. Muốn xóa hẳn: loại video khỏi mọi chiến dịch, rồi chủ kênh xóa trong app TikTok.</p>
    </section>
    <?php endif; ?>

    <section class="panel tta-panel" id="bang-video">
        <header class="tta-head"><h2><?= icon('video', 'ico') ?> Từng video <small><?= num($found) ?> video</small></h2>
            <form method="get" action="<?= e(url()) ?>#bang-video" class="tta-tools">
                <input type="hidden" name="p" value="phan-tich-video"><?php foreach ($base + ['loc' => $f['loc']] as $k => $v): if ($v !== ''): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endif; endforeach; ?>
                <input type="search" name="q" class="tta-q" value="<?= e($f['q']) ?>" placeholder="Tìm tên video, kênh, sản phẩm…" aria-label="Tìm video">
                <button class="btn-gold sm" type="submit">Tìm</button>
            </form></header>
        <?= $sua ? '' : $say ?>
        <div class="tta-chips tta-chips-a" style="margin-bottom:10px">
            <a class="<?= $f['loc'] === '' ? 'on' : '' ?>" href="<?= e($link(['q' => $f['q']])) ?>#bang-video">Tất cả <?= num(count($vr['videos'])) ?></a>
            <?php foreach (VideoReport::ACTIONS as $k => [, $lb]): if ($vr['act'][$k]['n'] || $f['loc'] === $k): ?>
                <a class="<?= $f['loc'] === $k ? 'on' : '' ?>" href="<?= e($link(['loc' => $k, 'q' => $f['q']])) ?>#bang-video"><?= e($lb) ?> <?= num($vr['act'][$k]['n']) ?></a>
            <?php endif; endforeach; ?>
            <?php foreach (VideoReport::DONE as $k => $lb): if ($vr['done'][$k] || $f['loc'] === $k): ?>
                <a class="<?= $f['loc'] === $k ? 'on' : '' ?>" href="<?= e($link(['loc' => $k, 'q' => $f['q']])) ?>#bang-video"><?= e($lb) ?> <?= num($vr['done'][$k]) ?></a>
            <?php endif; endforeach; ?>
        </div>
        <?php if ($canEdit && $rows): $all = in_array($f['loc'], VideoReport::BULK, true) && $f['q'] === '' ? count(array_filter($rows, static fn ($x) => $x['can'] > 0)) : 0; ?>
        <form method="post" action="<?= e(url('phan-tich-video-sua')) ?>" data-video-form><?= $hid ?><input type="hidden" name="action" value="REMOVE">
        <div class="tta-bulk">
            <label class="vrp-all"><input type="checkbox" data-check-all> Chọn cả trang</label>
            <button class="btn-ghost sm" type="submit" name="action" value="REMOVE" data-bulk data-confirm="Loại {n} video đã chọn khỏi mọi chiến dịch quảng cáo? Video vẫn còn trên TikTok và thêm lại được."><?= icon('minus', 'ico sm') ?> Loại khỏi quảng cáo</button>
            <button class="btn-ghost sm" type="submit" name="action" value="ADD" data-bulk data-confirm="Thêm lại {n} video đã chọn vào các chiến dịch đã loại?"><?= icon('plus', 'ico sm') ?> Thêm lại</button>
            <?php if ($f['loc'] === 'an'): ?><button class="btn-ghost sm" type="submit" name="action" value="SHOW" data-bulk data-confirm="Hiện lại {n} video trong đề xuất?">Hiện lại</button>
            <?php else: ?><button class="btn-ghost sm" type="submit" name="action" value="HIDE" data-bulk data-confirm="Ẩn {n} video khỏi đề xuất? Quảng cáo của video không đổi.">Ẩn khỏi đề xuất</button><?php endif; ?>
            <?php if ($all > 1): ?><button class="btn-ghost sm" type="button" data-group data-confirm="Loại cả <?= num($all) ?> video đang nằm trong quảng cáo của nhóm này khỏi mọi chiến dịch quảng cáo? TikTok khuyên không loại quá 10% số video của một chiến dịch trong một lần.">Loại cả nhóm (<?= num($all) ?>)</button><input type="hidden" name="n" value="<?= $all ?>"><?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="tta-wrap"><table class="table tta-tbl vrp-tbl">
            <thead><tr><?php if ($canEdit): ?><th class="tta-ck"></th><?php endif; ?><th>Video</th><?= $th('gmv', 'GMV', 'TikTok Shop báo') ?><?= $th('units', 'Món bán', 'đơn SKU') ?><?= $th('views', 'Lượt xem', 'CTR') ?><?= $th('cost', 'Chi QC', 'doanh thu QC') ?><?= $th('roas', 'ROAS', 'chung ' . ($vr['roas'] !== null ? num($vr['roas'], 2) : '—')) ?><?= $th('loss', 'Hoàn huỷ', 'đơn KOC') ?><th>Đánh giá</th><th></th></tr></thead>
            <tbody>
            <?php foreach (array_slice($rows, ($tr - 1) * $per, $per) as $x): ?>
                <tr>
                    <?php if ($canEdit): ?><td class="tta-ck"><input type="checkbox" name="item[]" value="<?= e($x['id']) ?>" aria-label="Chọn video"></td><?php endif; ?>
                    <td class="tta-name"><a class="tta-clip" href="<?= e(VideoReport::link($x)) ?>" target="_blank" rel="noopener"><?= e($sTitle($x)) ?></a>
                        <small><?= $x['username'] !== '' ? '@' . e($x['username']) : 'chưa rõ kênh' ?><?= $x['posted'] ? ' · đăng ' . e(date('d/m/Y', $x['posted'])) : '' ?></small>
                        <?php if ($x['product'] !== ''): ?><small class="vrp-sp"><?= e($x['product']) ?></small><?php endif; ?>
                        <?php if ($x['note'] !== ''): ?><small class="gold-t">Ghi chú: <?= e($x['note']) ?></small><?php endif; ?></td>
                    <td class="num" data-l="GMV"><b><?= $money($x['gmv']) ?></b><?php if ($x['before'] && in_array('giam', $x['tags'], true)): ?><small>tuần trước <?= $money($x['before'][0]) ?><br>tuần này <?= $money($x['before'][1]) ?></small><?php endif; ?></td>
                    <td class="num" data-l="Món bán"><?= num($x['units']) ?><small><?= num($x['orders']) ?> đơn</small></td>
                    <td class="num" data-l="Lượt xem"><?= $x['views'] === null ? 'dưới ' . num(VideoReport::MIN_VIEWS) : num($x['views']) ?><small><?= $x['ctr'] !== null ? 'CTR ' . num($x['ctr'], 2) . '%' : '' ?></small></td>
                    <td class="num" data-l="Chi quảng cáo"><?php if ($x['cost'] > 0): ?><a class="gold" href="<?= e(url('tiktok-ads', ['c' => $x['campaign_id'], 'from' => $vr['from'], 'to' => $vr['to'], 'vq' => $x['id']])) ?>" title="Mở video này trong chiến dịch"><?= $money($x['cost']) ?></a><small><?= $money($x['ad_rev']) ?></small><?php else: ?>—<?php endif; ?></td>
                    <td class="num" data-l="ROAS"><?= $x['roas'] !== null ? num($x['roas'], 2) : '—' ?></td>
                    <td class="num" data-l="Hoàn huỷ"><?php if ($x['loss'] !== null): ?><?= num($x['loss'], 1) ?>%<small><?= num($x['lost_units']) ?> / <?= num($x['aff_units']) ?> món</small><?php else: ?>—<?php endif; ?></td>
                    <td class="tta-verdict"><?php foreach ($x['tags'] as $k): ?><span class="pill <?= VideoReport::ACTIONS[$k][0] ?>"><?= e(VideoReport::ACTIONS[$k][1]) ?></span> <?php endforeach; ?><?php if ($x['ex']): ?><span class="pill"><?= $x['out'] ? 'Đã loại khỏi QC' : 'Đã loại ở ' . $x['ex'] . ' chiến dịch' ?></span><?php endif; ?><?php if ($x['off'] !== ''): ?> <span class="pill" title="Quảng cáo của video đã ngừng sẵn nên không cần loại"><?= e($x['off']) ?></span><?php endif; ?><?php if ($x['hide']): ?> <span class="pill">Đã ẩn</span><?php endif; ?></td>
                    <td class="tta-act"><?php if ($canEdit && $x['out']): ?><button class="linkbtn" type="button" data-one="<?= e($x['id']) ?>" data-act="ADD" data-confirm="Thêm lại video này vào các chiến dịch đã loại?">Thêm lại</button>
                        <?php elseif ($canEdit && $x['can'] > 0): ?><button class="linkbtn" type="button" data-one="<?= e($x['id']) ?>" data-act="REMOVE" data-confirm="Loại video này khỏi mọi chiến dịch quảng cáo? Video vẫn còn trên TikTok và thêm lại được.">Loại</button><?php endif; ?>
                        <a class="linkbtn" href="<?= e($link(['v' => $x['id'], 'tr' => $tr] + $keep)) ?>#sua-video"><?= $canEdit ? 'Chỉnh' : 'Chi tiết' ?></a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="10" class="tta-empty"><?= $f['q'] === '' && in_array($f['loc'], VideoReport::BULK, true) ? 'Nhóm này đã xử lý hết, không còn video nào đang chạy quảng cáo.' : 'Không có video nào khớp.' ?> <a class="gold" href="<?= e($link()) ?>#bang-video">Xem tất cả</a></td></tr><?php endif; ?>
            </tbody></table></div>
        <?php if ($canEdit && $rows): ?></form><?php endif; ?>
        <?php if ($pages > 1): ?><div class="tta-foot"><small class="muted">Trang <?= num($tr) ?> / <?= num($pages) ?></small><div class="tta-pager">
            <?php if ($tr > 1): ?><a class="btn-ghost sm" href="<?= e($link(['tr' => $tr - 1] + $keep)) ?>#bang-video">Trang trước</a><?php endif; ?>
            <?php if ($tr < $pages): ?><a class="btn-ghost sm" href="<?= e($link(['tr' => $tr + 1] + $keep)) ?>#bang-video">Trang sau</a><?php endif; ?></div></div><?php endif; ?>
        <details class="tta-note"><summary>Cách tính</summary>
            <p>GMV, món bán, lượt xem: số TikTok Shop Analytics báo cho từng video, gồm video của KOC và kênh của shop, chậm 1 đến 2 ngày. Bảng gồm video có đơn, video từ <?= num(VideoReport::MIN_VIEWS) ?> lượt xem và video có tiêu tiền quảng cáo.</p>
            <p>ROAS = doanh thu / chi phí của video trong các chiến dịch GMV Max sản phẩm, không tính LIVE và thẻ sản phẩm. Video chi chưa bằng 1 đơn trung bình thì chưa xếp vào nhóm ROAS thấp.</p>
            <p>Hoàn huỷ = số món bị huỷ hoặc hoàn hết tiền / số món đã đặt qua link của KOC. TikTok không cho biết đơn thuộc video nào của kênh shop, nên các video đó để trống. Đơn mới có thể còn bị hoàn thêm sau này.</p>
            <p>Loại khỏi quảng cáo: CRM gửi lệnh tới mọi chiến dịch GMV Max sản phẩm đang bật có video đó, TikTok áp dụng sau khoảng 20 phút. Bài đăng trên TikTok không bị xóa, đơn tự nhiên vẫn tính. Video đã loại không còn bị nhắc trong đề xuất. Video trong chiến dịch LIVE chưa xử lý ở trang này.</p>
            <?php if ($vr['cut']): ?><p>Kỳ này có nhiều video hơn giới hạn tải, bảng giữ các video có GMV và lượt xem cao nhất.</p><?php endif; ?>
            <?php if ($vr['adsError'] !== ''): ?><p>Số quảng cáo lỗi: <?= e($vr['adsError']) ?></p><?php endif; ?></details>
    </section>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/tiktok-ads.js')) ?>" defer></script>

<?php
/**
 * Kế hoạch GMV Max: từng chiến dịch nên tăng, giữ, cắt; chiến dịch nên bật lại; tiêu nhiều hơn có lãi hơn không; video nên làm thêm / loại.
 * @var ?array $p @var ?array $g @var ?string $error @var ?string $flash
 */
$vnd = static fn (float $v): string => ($v < 0 ? '−' : '') . num(round(abs($v))) . 'đ';
$dm = static fn (string $x): string => date('d/m', strtotime($x));
$r1 = static fn (?float $v): string => $v === null ? '—' : num($v, 1);
$ACT = ['cat' => ['Siết / dừng', 'bad'], 'lui' => ['Trả ROI về cũ', 'warn'], 'tang' => ['Tăng', 'ok'], 'cho' => ['Chờ đủ 3 ngày', 'info'], 'giu' => ['Giữ nguyên', 'mute'], 'thieu' => ['Thiếu giá vốn', 'warn']];
[$tone, $msg] = $flash ? explode('|', $flash, 2) : ['', ''];
$edit = Perm::isManager();
$camp = static fn (string $id): string => url('tiktok-ads', ['c' => $id]);
$vlink = static fn (array $v): string => 'https://www.tiktok.com/@' . rawurlencode($v['account'] !== '' ? $v['account'] : 'tiktok') . '/video/' . rawurlencode($v['id']);
?>
<div class="dash tta pfr gmp">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('target') ?></span>
            <div><h1>Kế hoạch <span>GMV Max</span></h1><p>Chiến dịch nào nên tăng, giữ hay cắt, tính từ lãi thật của từng sản phẩm. CRM không tự đổi quảng cáo, bấm Áp dụng mới gửi lên TikTok.</p></div>
        </div>
    </header>
    <?php if ($msg): ?><div class="alert <?= e($tone) ?>"><?= e($msg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>
    <?php if (!$p): ?>
        <?php if (!$error): ?><section class="panel"><p class="muted">Chưa kết nối quảng cáo TikTok. Vào <a class="gold" href="<?= e(url('tiktok-ads')) ?>">Quảng cáo TikTok</a> để kết nối.</p></section><?php endif; ?>
    <?php else:
        $cost = array_sum(array_column($p['on'], 'cost')) / 7;
        $rev = array_sum(array_column($p['on'], 'rev')) / 7;
        $need = $p['keep'] ? 1 / $p['keep'] : null;
        $n = array_count_values(array_column($p['on'], 'act')); ?>
    <section class="panel tta-panel">
        <?= ph('chart', 'Tình hình 7 ngày qua', data_tag(true), '(' . $dm($p['from']) . ' đến ' . $dm($p['to']) . ')') ?>
        <div class="tta-kpis pfr-k">
            <div class="tta-kpi"><small>Chi quảng cáo mỗi ngày</small><strong><?= $vnd($cost) ?></strong><em><?= num(count($p['on'])) ?> chiến dịch đang tiêu tiền</em></div>
            <div class="tta-kpi"><small>ROI TikTok báo</small><strong><?= $cost > 0 ? $r1($rev / $cost) : '—' ?></strong><em>doanh thu <?= $vnd($rev) ?>/ngày</em></div>
            <div class="tta-kpi"><small>ROI hoà vốn cả shop</small><strong><?= $r1($need) ?></strong><em>đã trừ giá vốn, phí sàn, đơn huỷ, VAT <?= num($p['vat'] * 100) ?>%</em></div>
            <div class="tta-kpi"><small>Nên làm hôm nay</small><strong><?= num(($n['tang'] ?? 0) + ($n['cat'] ?? 0) + ($n['lui'] ?? 0)) ?> chiến dịch</strong><em><?= num($n['tang'] ?? 0) ?> tăng · <?= num(($n['cat'] ?? 0) + ($n['lui'] ?? 0)) ?> siết · <?= num(($n['cho'] ?? 0) + ($n['giu'] ?? 0) + ($n['thieu'] ?? 0)) ?> để nguyên</em></div>
        </div>
        <?php if ($p['vat'] > $p['vatSet']): ?><p class="pfr-say">VAT tính <?= num($p['vat'] * 100) ?>% vì mức 8% chỉ áp dụng tới hết 31/12/2026. Ô VAT trong Cài đặt quảng cáo vẫn đang là <?= num($p['vatSet'] * 100) ?>%.</p><?php endif; ?>
        <?php $tk = $g ? ($g['channels']['TikTok Shop'] ?? 0) : 0; if ($g && $g['target'] > 0 && $g['need'] > 0 && $tk > 0 && $cost > 0): $x = $g['need'] / max(1, array_sum($g['channels'])); ?>
        <p class="pfr-say">Mục tiêu tháng <?= date('m/Y', strtotime($g['ym'] . '-01')) ?> cần TikTok Shop bán <b><?= $vnd($tk * $x) ?>/ngày</b>, gấp <?= num($x, 1) ?> lần hiện nay.<?php
            $top = $p['weeks'] ? array_reduce($p['weeks'], static fn ($m, $w) => !$m || $w['cost'] > $m['cost'] ? $w : $m) : null;
            if ($top && $top['rev'] < $tk * $x): ?> Tuần tiêu quảng cáo nhiều nhất gần đây (<?= $dm($top['from']) ?> đến <?= $dm($top['to']) ?>) chi <?= $vnd($top['cost']) ?>/ngày cũng chỉ bán <?= $vnd($top['rev']) ?>/ngày, nên riêng tăng tiền quảng cáo không đủ, cần thêm LIVE, KOC, video và sản phẩm.<?php endif; ?></p>
        <?php endif; ?>
    </section>

    <section class="panel tta-panel" id="chien-dich">
        <?= ph('flag', 'Từng chiến dịch đang chạy', data_tag(true)) ?>
        <?php if (!$p['on']): ?><p class="muted">Không có chiến dịch nào tiêu tiền trong 7 ngày qua.</p><?php endif; ?>
        <?php foreach ($p['on'] as $c): [$lb, $tn] = $ACT[$c['act']]; ?>
        <article class="gmp-c <?= $tn ?>">
            <div class="gmp-h"><span class="gmp-tag"><?= $lb ?></span><a href="<?= e($camp($c['id'])) ?>"><b><?= e($c['name']) ?></b></a><?php if ($c['live']): ?><small class="muted">LIVE</small><?php endif; ?></div>
            <dl>
                <div><dt>Chi mỗi ngày</dt><dd><?= $vnd($c['cost'] / min(7, max(1, $c['ran']))) ?></dd></div>
                <div><dt>Đơn 7 ngày</dt><dd><?= num($c['orders']) ?></dd></div>
                <div><dt>ROI đang đạt</dt><dd><?= $r1($c['roi']) ?></dd></div>
                <div><dt>ROI hoà vốn</dt><dd><?= $r1($c['need']) ?></dd></div>
                <div><dt>ROI mục tiêu</dt><dd><?= $r1($c['target']) ?><?php if ($c['roi_new'] !== null): ?> → <b class="gold"><?= $r1($c['roi_new']) ?></b><?php endif; ?></dd></div>
                <div><dt>Ngân sách ngày</dt><dd><?= $c['budget'] === null ? '—' : $vnd($c['budget']) ?><?php if ($c['budget_new'] !== null): ?> → <b class="gold"><?= $vnd($c['budget_new']) ?></b><?php endif; ?></dd></div>
            </dl>
            <p><?= e($c['why']) ?></p>
            <?php if ($c['act'] === 'tang'): ?>
            <p class="do"><?php if ($c['budget_new'] !== null && $c['budget'] !== null && $c['budget_new'] < $c['budget']): ?>Đặt trần ngân sách trước để tiền không vọt khi ROI hạ; dùng quá 80% trần mà lãi vẫn tốt thì CRM đề xuất nâng. <?php endif; ?>Sau 3 ngày: <?= $c['grow'] >= 0.005 ? 'doanh thu quảng cáo phải tăng ít nhất ' . num($c['grow'] * 100, 1) . '% thì mới lãi hơn hiện nay, không đạt thì trả về ROI ' . $r1($c['target']) . '.' : 'bán thêm được bao nhiêu là lãi thêm, vì ROI vẫn như mức đang đạt.' ?> Không hạ dưới <?= $r1($c['floor']) ?>.</p>
            <?php endif; ?>
            <?php if ($c['gift_cost'] > 0 && $c['gift_cost'] > $c['cost'] / 7 * 30 * 0.2): ?><p class="do">Hàng mẫu 0đ của các sản phẩm này trong 30 ngày: <?= num($c['gift']) ?> cái, vốn <?= $vnd($c['gift_cost']) ?>. Trang Quảng cáo tính khoản này vào lãi chiến dịch nên có thể báo lỗ dù từng đơn vẫn lãi.</p><?php endif; ?>
            <?php if ($edit && $c['roi_new'] !== null): $left = TikTokAds::MAX_EDITS_PER_DAY - $c['edits'] - ($c['budget_new'] !== null ? 1 : 0); ?>
            <form method="post" action="<?= e(url('ke-hoach-gmv-ap-dung')) ?>" data-confirm="Gửi lên TikTok cho &quot;<?= e($c['name']) ?>&quot;: ROI mục tiêu <?= e($r1($c['target'])) ?> thành <?= e($r1($c['roi_new'])) ?><?= $c['budget_new'] !== null ? ', ngân sách ngày thành ' . e($vnd($c['budget_new'])) : '' ?>?">
                <?= csrf_field() ?><input type="hidden" name="campaign_id" value="<?= e($c['id']) ?>"><input type="hidden" name="roi" value="<?= e((string) $c['roi_new']) ?>"><input type="hidden" name="budget" value="<?= e((string) ($c['budget_new'] ?? '')) ?>">
                <button class="btn-gold sm" <?= $left <= 0 ? 'disabled title="Hết lượt sửa hôm nay"' : '' ?>>Áp dụng</button>
            </form>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
        <?php if ($p['idle']): ?><small class="muted">Đang bật nhưng 7 ngày qua không tiêu đồng nào: <?= e(implode(', ', array_map(static fn ($x) => $x['name'] . ' (ROI mục tiêu ' . $r1($x['target']) . ')', array_slice($p['idle'], 0, 8)))) ?>.</small><?php endif; ?>
    </section>

    <?php if ($p['off']): ?>
    <section class="panel tta-panel" id="da-dung">
        <?= ph('refresh', 'Chiến dịch đã dừng, có nên chạy lại', data_tag(true), '(tiêu từ 1 triệu trong 30 ngày)') ?>
        <?php foreach ($p['off'] as $c): $tn = $c['good'] ? ($c['by'] ? 'info' : 'ok') : 'mute'; ?>
        <article class="gmp-c <?= $tn ?>">
            <div class="gmp-h"><span class="gmp-tag"><?= $c['good'] ? ($c['by'] ? 'Đã có thay thế' : 'Nên chạy lại') : 'Để dừng' ?></span><a href="<?= e($camp($c['id'])) ?>"><b><?= e($c['name']) ?></b></a><?php if ($c['live']): ?><small class="muted">LIVE</small><?php endif; ?></div>
            <dl>
                <div><dt>Tiêu lần cuối</dt><dd><?= $dm($c['last']) ?></dd></div>
                <div><dt>Đã chi 30 ngày</dt><dd><?= $vnd($c['cost']) ?></dd></div>
                <div><dt>ROI đã đạt</dt><dd><?= $r1($c['roi']) ?></dd></div>
                <div><dt>ROI hoà vốn</dt><dd><?= $r1($c['need']) ?></dd></div>
                <div><dt>Còn lại mỗi ngày chạy</dt><dd><?= $c['left'] === null ? '—' : $vnd($c['left']) ?></dd></div>
                <?php if ($c['good'] && !$c['by']): ?><div><dt>Chạy lại với</dt><dd><b class="gold">ROI <?= $r1($c['roi_new']) ?>, trần <?= $vnd($c['budget_new']) ?></b></dd></div><?php endif; ?>
            </dl>
            <?php if ($c['good'] && $c['by']): ?><p>Sản phẩm của chiến dịch này đang chạy trong <?= e(implode(', ', array_slice($c['by'], 0, 3))) ?>. Dồn sức cho chiến dịch đó, bật thêm sẽ trùng sản phẩm.</p>
            <?php elseif ($c['good']): ?><p><?= $c['live'] ? 'Bật lại cho đúng khung giờ có host live. TikTok khuyên mỗi phiên từ 3 giờ trở lên và chạy ít nhất 3 ngày.' : 'Lúc dừng vẫn có lãi. Hỏi người chạy quảng cáo vì sao dừng, không có lý do rõ ràng thì chạy lại.' ?></p>
            <?php elseif ($c['need'] === null): ?><p>Chưa đủ giá vốn để biết có nên chạy lại.</p><?php endif; ?>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <?php if (count($p['weeks']) > 1): ?>
    <section class="panel tta-panel" id="tuan">
        <?= ph('chart', 'Tiêu quảng cáo nhiều hơn có lãi hơn không', data_tag(true), '(cả TikTok Shop, trung bình mỗi ngày)') ?>
        <div class="tbl-wrap"><table class="tbl"><thead><tr><th>Tuần</th><th class="num">Chi quảng cáo</th><th class="num">ROI TikTok báo</th><th class="num">Khách trả</th><th class="num">Còn lại sau quảng cáo</th></tr></thead><tbody>
            <?php foreach ($p['weeks'] as $w): ?><tr><td><b><?= $dm($w['from']) ?> đến <?= $dm($w['to']) ?></b></td><td class="num"><?= $vnd($w['cost']) ?></td><td class="num"><?= $r1($w['roi']) ?></td><td class="num"><?= $vnd($w['rev']) ?></td><td class="num"><b class="<?= $w['left'] >= 0 ? 'up' : 'down' ?>"><?= $vnd($w['left']) ?></b></td></tr><?php endforeach; ?>
        </tbody></table></div>
        <small class="muted">Còn lại = khách trả × tỉ lệ lãi gộp trung bình 30 ngày − chi quảng cáo. Tuần có ngày sale lớn (11.11, 12.12) luôn cao hơn, đừng so thẳng với tuần thường.</small>
    </section>
    <?php endif; ?>

    <?php $vs = array_filter($p['on'], static fn ($c) => $c['video'] && ($c['video']['good'] || $c['video']['nBad'] || $c['video']['auth'])); ?>
    <section class="panel tta-panel" id="video">
        <?= ph('video', 'Video nên làm thêm, video nên loại', data_tag(true), '(7 ngày)') ?>
        <?php if (!$vs): ?><p class="muted">Danh sách tự hiện sau vài lượt đồng bộ (10 phút một lượt).</p><?php endif; ?>
        <?php foreach ($vs as $c): $v = $c['video']; ?>
        <div class="gmp-v"><h3><a href="<?= e($camp($c['id'])) ?>"><?= e($c['name']) ?></a></h3>
            <?php if ($v['good']): ?><p class="do"><b>Đặt thêm video kiểu này</b> (cùng người làm, cùng cách mở đầu, gắn đúng sản phẩm):</p><ul><?php foreach ($v['good'] as $x): ?><li><a class="gold" href="<?= e($vlink($x)) ?>" target="_blank" rel="noopener">@<?= e($x['account'] ?: '—') ?></a> <?= e($x['title']) ?> <small class="muted">ROI <?= $r1($x['roi']) ?> · <?= num($x['orders']) ?> đơn · chi <?= $vnd($x['cost']) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($v['nBad']): ?><p class="do"><b><?= num($v['nBad']) ?> video nên loại</b>, đã chi <?= $vnd($v['badCost']) ?> mà ROI thấp hoặc không ra đơn. <a class="gold" href="<?= e($camp($c['id'])) ?>">Mở để loại</a></p><ul><?php foreach ($v['bad'] as $x): ?><li><a class="gold" href="<?= e($vlink($x)) ?>" target="_blank" rel="noopener">@<?= e($x['account'] ?: '—') ?></a> <?= e($x['title']) ?> <small class="muted">ROI <?= $r1($x['roi']) ?> · <?= num($x['orders']) ?> đơn · chi <?= $vnd($x['cost']) ?></small></li><?php endforeach; ?></ul><?php endif; ?>
            <?php if ($v['auth']): ?><p class="do"><?= num($v['auth']) ?> video cần KOC uỷ quyền quảng cáo thì TikTok mới được dùng.</p><?php endif; ?>
        </div>
        <?php endforeach; ?>
    </section>

    <section class="panel tta-panel">
        <?= ph('target', 'Cách tăng nhanh mà ROI vẫn ổn định') ?>
        <ul class="gmp-r">
            <li>Mỗi chiến dịch mỗi lần chỉ hạ ROI mục tiêu một nấc 10%, rồi để yên đủ 3 ngày trọn. TikTok khuyên giữ mỗi mức ROI ít nhất 3 ngày vì đổi liên tục làm hệ thống phải học lại.</li>
            <li>Không hạ dưới 1,5 lần ROI hoà vốn: vẫn chừa ít nhất 1/3 phần lãi gộp.</li>
            <li>Nhìn tiền còn lại sau quảng cáo, đừng chỉ nhìn ROI. ROI cao mà chi quá ít là đang bỏ lỡ đơn.</li>
            <li>Ngân sách để mức dùng dưới 80%. Chạm 80% mà vẫn lãi thì nâng trần.</li>
            <li>Video mới là nguồn tăng chính: thêm đều mỗi ngày, cho mỗi video 2 đến 3 ngày rồi mới đánh giá.</li>
        </ul>
        <small class="muted">Nguồn: <a class="gold" href="https://ads.tiktok.com/help/article/best-practices-for-product-gmv-max" target="_blank" rel="noopener">hướng dẫn GMV Max sản phẩm của TikTok</a>, <a class="gold" href="https://ads.tiktok.com/help/article/best-practices-for-live-gmv-max" target="_blank" rel="noopener">GMV Max LIVE</a>. Nấc 10% và mức 1,5 lần là quy tắc an toàn của CRM.</small>
    </section>
    <?php endif; ?>
</div>

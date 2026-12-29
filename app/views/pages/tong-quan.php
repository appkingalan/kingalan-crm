<?php
/** @var array $user @var array $info */
$o = Live::overview();
$pct = static fn ($a, $b) => $b > 0 ? num(abs(100 * ($a - $b) / $b), 1) . '%' : '';
$evTone = ['Họp' => 'blue', 'Gặp đối tác' => 'green', 'Sự kiện' => 'red', 'Livestream' => 'gold', 'Đào tạo' => 'purple'];
// Số liệu sàn TMĐT: cùng hàm với trang Quảng cáo TikTok / Shopee nên số khớp từng đồng.
$today = date('Y-m-d');
$presets = [
    'Hôm nay' => [$today, $today],
    'Hôm qua' => [date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day'))],
    '7 ngày' => [date('Y-m-d', strtotime('-6 day')), $today],
    '30 ngày' => [date('Y-m-d', strtotime('-29 day')), $today],
    'Tháng này' => [date('Y-m-01'), $today],
];
$valid = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$mTo = (string) ($_GET['to'] ?? '');
$mFrom = (string) ($_GET['from'] ?? '');
$mTo = $valid($mTo) && $mTo <= $today ? $mTo : $today;
$mFrom = $valid($mFrom) && $mFrom <= $mTo ? $mFrom : ($valid((string) ($_GET['to'] ?? '')) ? $mTo : date('Y-m-01'));
if (strtotime($mTo) - strtotime($mFrom) > 92 * 86400) {
    $mFrom = date('Y-m-d', strtotime($mTo . ' -92 day'));
}
$canMk = Perm::canPage('tiktok-ads'); // số lãi lỗ sàn: chỉ người có quyền phân hệ TMĐT
$mk = $canMk ? Metrics::marketplace($mFrom, $mTo) : null;
$mt = $mk['total'] ?? null;
$money = static fn (?float $v): string => $v === null ? '—' : num(round($v)) . 'đ';
$ratio = static fn (?float $a, ?float $b): string => ($b ?? 0) > 0 && $a !== null ? num($a / $b * 100, abs($a / $b * 100) < 10 ? 1 : 0) . '%' : '—';
$dmy = static fn (string $ymd): string => date('d/m/Y', strtotime($ymd));
?>
<div class="dash">
    <div class="row top-goal">
        <section class="hero welcome">
            <div class="hero-text">
                <img class="ceo" src="<?= e(asset('img/art/tq-ceo.jpg')) ?>" alt="">
                <div style="padding:18px 10px">
                    <div class="hello">Chào mừng</div>
                    <h1><?= e($user['name']) ?>!</h1>
                    <p>Đến với KINGALAN AI OS<sup>®</sup></p>
                    <span class="hero-chip"><?= icon('calendar', 'ico sm') ?><?= e(vn_weekday()) ?>, <?= date('d/m/Y') ?> &nbsp;|&nbsp; Tuần <?= (int) date('W') ?></span>
                </div>
            </div>
            <div class="hero-art"><img src="<?= e(asset('img/art/tq-hq.jpg')) ?>" alt="Trụ sở KINGALAN Group"></div>
        </section>
        <a class="panel goal" href="<?= e(url('quan-tri-chien-luoc')) ?>">
            <?= ph('target', 'Mục tiêu tháng ' . date('n'), icon('chevron-right', 'ico sm')) ?>
            <?php if ($o && $o['goal']): $gp = min(100, 100 * $o['goal']['current'] / $o['goal']['target']); ?>
                <div class="line"><span class="big"><?= num($gp) ?>%</span><?= bar($gp, 'gold') ?></div>
                <small><?= e($o['goal']['name']) ?>: <?= RevLock::goal($o['goal'], num((float) $o['goal']['current'])) ?> / <?= RevLock::goal($o['goal'], num((float) $o['goal']['target'])) ?> · <?= data_tag(true) ?></small>
            <?php elseif ($o): ?>
                <div class="line"><span class="big">—</span><?= bar(0, 'gold') ?></div>
                <small>Chưa đặt mục tiêu. Bấm để thêm ở Quản trị chiến lược · <?= data_tag(true) ?></small>
            <?php else: ?>
                <div class="line"><span class="big">—</span><?= bar(0, 'gold') ?></div>
                <small>Chưa đọc được dữ liệu mục tiêu (cơ sở dữ liệu chưa sẵn sàng).</small>
            <?php endif; ?>
        </a>
    </div>

    <?php if (Perm::isAdmin()): $setup = Setup::items(); $todo = array_values(array_filter($setup, static fn ($i) => !$i['done'])); if ($todo): ?>
    <section class="panel setup-list">
        <?= ph('settings', 'Thiết lập để CRM chạy đủ', '<span class="pill gold">' . num(count($setup) - count($todo)) . '/' . num(count($setup)) . ' xong</span>', '(chỉ quản trị viên thấy, tự ẩn khi xong hết)') ?>
        <?= bar(100 * (count($setup) - count($todo)) / count($setup), 'gold') ?>
        <ul class="su-items">
            <?php foreach ($todo as $i): ?>
                <li><span class="su-ic"><?= icon($i['icon']) ?></span><div><b><?= e($i['label']) ?></b><small><?= e($i['detail']) ?></small></div><a class="btn-ghost sm" href="<?= e($i['link']) ?>">Làm ngay <?= icon('chevron-right', 'ico sm') ?></a></li>
            <?php endforeach; ?>
        </ul>
        <?php $ok = array_filter($setup, static fn ($i) => $i['done']); if ($ok): ?>
            <details class="su-done"><summary><?= num(count($ok)) ?> mục đã xong</summary><ul><?php foreach ($ok as $i): ?><li><?= icon('check', 'ico sm') ?> <?= e($i['label']) ?> <small class="muted"><?= e($i['detail']) ?></small></li><?php endforeach; ?></ul></details>
        <?php endif; ?>
    </section>
    <?php endif; endif; ?>

    <?php try { $mine = Reminders::mine((string) $user['username']); } catch (Throwable) { $mine = []; } if ($mine): ?>
    <section class="panel today-list" id="viec-cua-toi">
        <?= ph('user', 'Việc của tôi hôm nay', (($urg = count(array_filter($mine, static fn ($i) => $i['tone'] === 'red'))) ? '<span class="pill red">' . num($urg) . ' gấp</span> ' : '') . '<span class="pill gold">' . num(count($mine)) . ' mục</span>', '(của riêng bạn, mục nào xong tự ẩn)') ?>
        <ul class="su-items">
            <?php foreach ($mine as $i): ?>
                <li><span class="su-ic td-<?= e($i['tone']) ?>"><?= icon($i['icon']) ?></span><div><b><?= e($i['label']) ?></b><small><?= e($i['detail']) ?></small></div><a class="btn-ghost sm" href="<?= e($i['link']) ?>">Mở <?= icon('chevron-right', 'ico sm') ?></a></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>

    <?php if (Perm::isManager()): $today = Today::items(); if ($today):
        $urgent = count(array_filter($today, static fn ($i) => ($i['tone'] ?? '') === 'red'));
        $showN = max(8, $urgent); // luôn hiện đủ mục gấp, phần còn lại gập lại cho gọn
        $todayLi = static function (array $i): string {
            return '<li><span class="su-ic td-' . e($i['tone']) . '">' . icon($i['icon']) . '</span><div><b>' . e($i['label']) . '</b><small>' . e($i['detail']) . '</small></div><a class="btn-ghost sm" href="' . e($i['link']) . '" aria-label="Xử lý"><span class="td-go">Xử lý </span>' . icon('chevron-right', 'ico sm') . '</a></li>';
        }; ?>
    <section class="panel today-list" id="viec-hom-nay">
        <?= ph('flag', 'Việc cần xử lý hôm nay', '<span class="pill red">' . num(count($today)) . ' điểm nghẽn' . ($urgent ? ' · ' . num($urgent) . ' gấp' : '') . '</span>', '(cả công ty, tự cập nhật, mục nào xong tự ẩn; mục gấp lên đầu)') ?>
        <ul class="su-items">
            <?php foreach (array_slice($today, 0, $showN) as $i) { echo $todayLi($i); } ?>
        </ul>
        <?php if (count($today) > $showN): ?>
        <details class="today-more"><summary>Xem thêm <?= num(count($today) - $showN) ?> mục cần xem</summary>
            <ul class="su-items"><?php foreach (array_slice($today, $showN) as $i) { echo $todayLi($i); } ?></ul>
        </details>
        <?php endif; ?>
    </section>
    <?php endif; endif; ?>

    <?php if (Perm::canPage('in-don-san')) {
        try { $sp = ShipPrint::counts(); } catch (Throwable $e) { error_log('in-don-san: ' . $e->getMessage()); $sp = null; }
        if ($sp): ?>
    <section class="panel shp-strip">
        <h2><?= icon('package', 'ico sm gold') ?> In đơn sàn</h2>
        <a class="shp-s" href="<?= e(url('in-don-san', ['tt' => 'cho'])) ?>"><b><?= num($sp['cho']) ?></b> cần chuẩn bị hàng</a>
        <a class="shp-s" href="<?= e(url('in-don-san', ['tt' => 'in'])) ?>"><b><?= num($sp['in']) ?></b> chưa in nhãn</a>
        <?php if ($sp['late']): ?><a class="shp-s bad-t" href="<?= e(url('in-don-san', ['tt' => 'cho'])) ?>"><b><?= num($sp['late']) ?></b> quá hạn</a><?php endif; ?>
        <a class="btn-gold sm" href="<?= e(url('in-don-san')) ?>">Mở trang in đơn</a>
    </section>
    <?php endif; } ?>

    <?php if ($canMk) { require __DIR__ . '/_ban-hang.php'; } ?>

    <?php if (Perm::canPage('phan-tich-video')) {
        // Phân tích video TikTok: KPI, biểu đồ, đề xuất hành động (bấm vào là mở bảng video đã lọc)
        try { $vShop = VideoReport::shop(''); $vr = $vShop ? VideoReport::report((string) $vShop['shop_id'], 30) : null; } catch (Throwable $e) { error_log('phan-tich-video: ' . $e->getMessage()); $vr = null; }
        if ($vr) { $vLink = static fn (array $o): string => url('phan-tich-video', $o); $vHome = true; require __DIR__ . '/../_video-report.php'; }
    } ?>

    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c4">
                <?php if ($o): ?>
                <?= kpi('coins', 'Doanh thu tháng (mọi kênh)', money_short($o['revenue']), $pct($o['revenue'], $o['revenue_prev']), $o['revenue_prev'] > 0 ? 'so với cùng kỳ ' . $o['prev_label'] : 'đơn tay + TikTok + Shopee', $o['revenue'] >= $o['revenue_prev'], url('bao-cao', ['from' => date('Y-m-01'), 'to' => date('Y-m-d')])) ?>
                <?= kpi('trending', 'Thu – chi tháng', money_short($o['profit']), '', 'chi ' . money_short($o['chi']) . ' (sổ thu chi)', $o['profit'] >= 0, url('tai-chinh')) ?>
                <?= kpi('folder', 'Dự án đang triển khai', num($o['projects']) . ' dự án', '', num($o['projects'] - $o['projects_late']) . ' đúng tiến độ · ' . num($o['projects_late']) . ' cần chú ý', true, url('du-an')) ?>
                <?= kpi('users', 'Nhân sự', num($o['staff']) . ' nhân viên', '', num($o['late_tasks']) . ' việc quá hạn · ' . num($o['pending']) . ' chờ duyệt', true, url('nhan-su')) ?>
                <?php endif; ?>
            </div>
            <?php if ($canMk) { require __DIR__ . '/_san-tmdt.php'; } ?>
            <div class="row c2">
                <section class="panel">
                    <?php if ($o): ?>
                        <?= ph('chart', 'Tăng trưởng doanh thu', data_tag(true), '(6 tháng, mọi kênh)') ?>
                        <?php $ser = array_map('floatval', array_values($o['series'])); $gr = [];
                        foreach ($ser as $i => $v) { $gr[] = $i > 0 && $ser[$i - 1] > 0 ? round(100 * ($v - $ser[$i - 1]) / $ser[$i - 1], 1) : null; }
                        $last = count($ser) - 1; ?>
                        <?= ka_chart('tq-growth', ['type' => 'bar', 'data' => ['labels' => array_values($o['months']), 'datasets' => [
                            ['type' => 'bar', 'label' => 'Doanh thu', 'fmt' => 'vnd', 'data' => $ser, 'yAxisID' => 'y', 'order' => 2, 'maxBarThickness' => 46, 'kaLegend' => '#f2c351',
                                'backgroundColor' => array_map(static fn ($i) => $i === $last ? '#f2c351' : 'rgba(242,195,81,.45)', array_keys($ser))],
                            ['type' => 'line', 'label' => '% so tháng trước', 'fmt' => 'pct', 'data' => $gr, 'yAxisID' => 'y1', 'order' => 1, 'borderColor' => '#4c8dff', 'backgroundColor' => '#4c8dff', 'borderWidth' => 2, 'pointRadius' => 3, 'spanGaps' => true],
                        ]], 'options' => ['scales' => [
                            'x' => ['ticks' => ['autoSkip' => false]],
                            'y' => ['position' => 'left', 'beginAtZero' => true, 'fmt' => 'vnd'],
                            'y1' => ['position' => 'right', 'fmt' => 'pct', 'grid' => ['display' => false]],
                        ]]], 260) ?>
                        <p class="bh-note muted">Tháng hiện tại tính đến hôm nay (chưa trọn tháng). Bấm chú thích để bật / tắt, rê chuột để xem số.</p>
                    <?php else: ?>
                        <?= ph('chart', 'Tăng trưởng doanh thu') ?>
                        <p class="muted">Chưa đọc được dữ liệu (cơ sở dữ liệu chưa sẵn sàng).</p>
                    <?php endif; ?>
                </section>
                <?php if ($o): $chL = array_keys($o['channels']); $chV = array_map('floatval', array_values($o['channels'])); $chT = array_sum($chV); ?>
                    <section class="panel">
                        <?= ph('pie', 'Cơ cấu doanh thu tháng theo kênh', data_tag(true)) ?>
                        <?= ka_chart('tq-channels', ['type' => 'doughnut',
                            'data' => ['labels' => $chT > 0 ? $chL : ['Chưa có dữ liệu'], 'datasets' => [['label' => 'Doanh thu', 'fmt' => 'vnd', 'data' => $chT > 0 ? $chV : [1],
                                'backgroundColor' => $chT > 0 ? array_slice(array_merge(KA_COLORS, KA_COLORS), 0, count($chV)) : ['#22304d'], 'borderColor' => '#0b1428', 'borderWidth' => 3, 'hoverOffset' => 6]]],
                            'center' => ['big' => money_short($chT), 'small' => 'Tổng tháng'],
                            'options' => ['plugins' => ['legend' => ['position' => 'right']]]], 260) ?>
                    </section>
                <?php endif; ?>
            </div>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý điều hành của KINGALAN', 'Xin chào ' . $user['name'] . '! Em đã tổng hợp nhanh tình hình hôm nay. Anh muốn xem chi tiết về doanh thu, dự án hay nhân sự?', [
                ['chart', 'Báo cáo nhanh hôm nay'],
                ['target', 'Gợi ý ưu tiên công việc'],
                ['trending', 'Phân tích doanh thu'],
                ['bulb', 'Đề xuất chiến lược'],
            ]) ?>
        </div>
    </div>

    <?php if ($o): ?>
    <div class="row c3">
        <section class="panel">
            <?= ph('bell', 'Hoạt động gần đây', more_link('thong-bao')) ?>
            <ul class="list">
                <?php foreach ($o['feed'] as $f): ?>
                    <li><?= icon(['tasks' => 'tasks', 'orders' => 'cart', 'approvals' => 'shield', 'customers' => 'user-plus'][$f['e']] ?? 'dot') ?><a class="t" href="<?= e(url('ql', ['e' => $f['e'], 'id' => $f['id']])) ?>"><?= e($f['t']) ?></a><time><?= e(date('d/m', strtotime($f['c'])) === date('d/m') ? date('H:i', strtotime($f['c'])) : date('d/m', strtotime($f['c']))) ?></time></li>
                <?php endforeach; ?>
                <?php if (!$o['feed']): ?><li class="muted">Chưa có hoạt động. Bắt đầu bằng giao việc, tạo đơn hàng hoặc gửi đề xuất.</li><?php endif; ?>
            </ul>
        </section>
        <section class="panel">
            <?= ph('flag', 'Tiến độ các dự án trọng điểm', more_link('du-an')) ?>
            <?php foreach ($o['top'] as $p): $logo = ['Q.P Cosmétique' => 'qp-cosmetique.png', 'ALAN Farm' => 'alan-farm.png'][$p['brand'] ?? ''] ?? 'ka-mark.png'; ?>
                <a class="proj" href="<?= e(url('ql', ['e' => 'projects', 'id' => $p['id']])) ?>"><img src="<?= e(asset('img/' . $logo)) ?>" alt=""><span><?= e($p['name']) ?></span><b><?= num((float) $p['progress']) ?>%</b><?= bar((float) $p['progress']) ?></a>
            <?php endforeach; ?>
            <?php if (!$o['top']): ?><p class="muted">Chưa có dự án. <a class="gold" href="<?= e(url('ql', ['e' => 'projects', 'new' => 1])) ?>">Tạo dự án</a></p><?php endif; ?>
        </section>
        <section class="panel">
            <?= ph('megaphone', 'Lịch & sự kiện sắp tới', more_link('lich-lam-viec')) ?>
            <ul class="list">
                <?php foreach ($o['events'] as $ev): ?>
                    <li><?= icon('calendar') ?><time><?= e(date('d/m', strtotime($ev['start_at'])) === date('d/m') ? date('H:i', strtotime($ev['start_at'])) : date('d/m', strtotime($ev['start_at']))) ?></time><a class="t" href="<?= e(url('ql', ['e' => 'events', 'id' => $ev['id']])) ?>"><?= e($ev['title']) ?></a><span class="pill <?= $evTone[$ev['kind']] ?? 'blue' ?>"><?= e($ev['kind']) ?></span></li>
                <?php endforeach; ?>
                <?php if (!$o['events']): ?><li class="muted">Chưa có lịch sắp tới. <a class="gold" href="<?= e(url('ql', ['e' => 'events', 'new' => 1])) ?>">Tạo lịch</a></li><?php endif; ?>
            </ul>
        </section>
    </div>
    <?php endif; ?>

    <?= tiles([
        ['tong-quan', 'Tổng quan', 'chart'], ['kinh-doanh', 'Doanh thu', 'coins'], ['du-an', 'Dự án', 'folder'],
        ['nhan-su', 'Nhân sự', 'users'], ['marketing', 'Marketing', 'megaphone'], ['tmdt', 'TMĐT', 'cart'],
        ['tai-chinh', 'Tài chính', 'wallet'], ['bao-cao', 'Báo cáo', 'trending'], ['khu-thu-gian', 'Khu thư giãn', 'gamepad'],
    ], 'tong-quan') ?>
</div>

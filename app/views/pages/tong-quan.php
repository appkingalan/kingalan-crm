<?php
/** @var array $user @var array $info */
$m = Metrics::ecom();
$d = Metrics::deltaToday();
$months = [];
for ($i = 5; $i >= 0; $i--) { $months[] = 'T' . date('n/Y', strtotime("first day of -$i month")); }
$o = Live::overview();
$pct = static fn ($a, $b) => $b > 0 ? num(abs(100 * ($a - $b) / $b), 1) . '%' : '';
$evTone = ['Họp' => 'blue', 'Gặp đối tác' => 'green', 'Sự kiện' => 'red', 'Livestream' => 'gold', 'Đào tạo' => 'purple'];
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
                <small><?= e($o['goal']['name']) ?>: <?= num((float) $o['goal']['current']) ?> / <?= num((float) $o['goal']['target']) ?> · <?= data_tag(true) ?></small>
            <?php elseif ($o): ?>
                <div class="line"><span class="big">—</span><?= bar(0, 'gold') ?></div>
                <small>Chưa đặt mục tiêu. Bấm để thêm ở Quản trị chiến lược · <?= data_tag(true) ?></small>
            <?php else: ?>
            <div class="line"><span class="big">78%</span><?= bar(78, 'gold') ?></div>
            <small>Doanh thu: 100 / 128 tỷ đồng · <?= data_tag(false) ?></small>
            <?php endif; ?>
        </a>
    </div>

    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c4">
                <?php if ($o): ?>
                <?= kpi('coins', 'Doanh thu tháng (mọi kênh)', money_short($o['revenue']), $pct($o['revenue'], $o['revenue_prev']), $o['revenue_prev'] > 0 ? 'so với tháng trước' : 'đơn tay + TikTok + Shopee', $o['revenue'] >= $o['revenue_prev'], url('bao-cao')) ?>
                <?= kpi('trending', 'Thu – chi tháng', money_short($o['profit']), '', 'chi ' . money_short($o['chi']) . ' (sổ thu chi)', $o['profit'] >= 0, url('tai-chinh')) ?>
                <?= kpi('folder', 'Dự án đang triển khai', num($o['projects']) . ' dự án', '', num($o['projects'] - $o['projects_late']) . ' đúng tiến độ · ' . num($o['projects_late']) . ' cần chú ý', true, url('du-an')) ?>
                <?= kpi('users', 'Nhân sự', num($o['staff']) . ' nhân viên', '', num($o['late_tasks']) . ' việc quá hạn · ' . num($o['pending']) . ' chờ duyệt', true, url('nhan-su')) ?>
                <?php else: ?>
                <?= kpi('coins', 'Doanh thu', '100 tỷ đồng', '12,5%', 'so với tháng trước') ?>
                <?= kpi('trending', 'Lợi nhuận', '28,5 tỷ đồng', '18,7%', 'so với tháng trước') ?>
                <?= kpi('folder', 'Dự án đang triển khai', '24 dự án', '', '18 đúng tiến độ · 6 cần chú ý', true, url('du-an')) ?>
                <?= kpi('users', 'Nhân sự', '320 nhân viên', '5,6%', 'so với tháng trước', true, url('nhan-su')) ?>
                <?php endif; ?>
            </div>
            <?php if ($m['has']): ?>
            <a class="panel" href="<?= e(url('tmdt')) ?>" style="display:flex;gap:18px;align-items:center;flex-wrap:wrap;padding:12px 18px">
                <?= icon('cart') ?><b>Thương mại điện tử hôm nay</b>
                <span><?= e(vnd($m['revenue_today'])) ?> · <?= num($m['orders_today']) ?> đơn<?= $d !== null ? ' · ' . ($d >= 0 ? '▲ ' : '▼ ') . num(abs($d), 1) . '% so với hôm qua' : '' ?></span>
                <span class="muted">30 ngày: <?= e(money_short($m['revenue_30d'])) ?> · <?= num($m['orders_30d']) ?> đơn</span>
                <?= data_tag(true, 'Dữ liệu thật TikTok/Shopee') ?>
            </a>
            <?php endif; ?>
            <div class="row c2">
                <section class="panel">
                    <?php if ($o): ?>
                        <?= ph('chart', 'Tăng trưởng doanh thu', data_tag(true), '(6 tháng, mọi kênh)') ?>
                        <?= chart_line($o['months'], $o['series'], ['fmt' => static fn ($v) => money_short($v), 'labels' => true]) ?>
                    <?php else: ?>
                    <?= ph('chart', 'Tăng trưởng doanh thu', data_tag(false), '(6 tháng gần nhất)') ?>
                    <?= chart_line($months, [62, 70, 76, 84, 89, 100], ['fmt' => static fn ($v) => num($v) . ' tỷ', 'labels' => true]) ?>
                    <?php endif; ?>
                </section>
                <?php if ($o): $chs = []; foreach ($o['channels'] as $k => $v) { $chs[] = [$k, $v]; } ?>
                    <?= donut_panel('target', 'Cơ cấu doanh thu tháng theo kênh', $chs, money_short(array_sum($o['channels'])), 'Tổng', true, 180) ?>
                <?php else: ?>
                <section class="panel">
                    <?= ph('target', 'Cơ cấu doanh thu theo thương hiệu', data_tag(false)) ?>
                    <div class="donut-wrap">
                        <?= chart_donut([['Q.P Cosmétique', 62, '#2f80ff'], ['ALAN Farm', 28, '#46d35a'], ['Khác', 10, '#b9c2d6']], '100 tỷ đồng', 'Tổng', 180) ?>
                        <ul class="legend">
                            <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Q.P Cosmétique</span><b>62 tỷ (62%)</b></li>
                            <li><i style="background:#46d35a;color:#46d35a"></i><span>ALAN Farm</span><b>28 tỷ (28%)</b></li>
                            <li><i style="background:#b9c2d6;color:#b9c2d6"></i><span>Khác</span><b>10 tỷ (10%)</b></li>
                        </ul>
                    </div>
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
    <?php else: ?>
    <div class="row c3">
        <section class="panel">
            <?= ph('bell', 'Hoạt động gần đây', more_link('thong-bao')) ?>
            <ul class="list">
                <li><?= icon('check', 'ico ok') ?><span class="t">Dự án Q.P – Chiến dịch 12.12 đã hoàn thành 80%</span><time>15:30</time></li>
                <li><?= icon('cart') ?><span class="t"><?= $m['has'] ? 'Đơn TMĐT hôm nay: ' . num($m['orders_today']) . ' đơn (' . money_short($m['revenue_today']) . ')' : 'Đơn hàng TMĐT mới: +1.260 đơn (Doanh thu ~ 4,2 tỷ)' ?></span><time><?= $m['has'] ? date('H:i') : '14:45' ?></time></li>
                <li><?= icon('users') ?><span class="t">Phòng Marketing đã cập nhật kế hoạch quảng cáo tuần</span><time>13:20</time></li>
                <li><?= icon('file') ?><span class="t">Báo cáo tài chính tháng 11 đã sẵn sàng</span><time>11:05</time></li>
                <li><?= icon('target') ?><span class="t">KA AI đề xuất 3 cơ hội tăng trưởng doanh thu tháng 12</span><time>09:30</time></li>
            </ul>
        </section>
        <section class="panel">
            <?= ph('flag', 'Tiến độ các dự án trọng điểm', more_link('du-an')) ?>
            <div class="proj"><img src="<?= e(asset('img/qp-cosmetique.png')) ?>" alt=""><span>Chiến dịch 12.12 – Q.P Cosmétique</span><b>80%</b><?= bar(80) ?></div>
            <div class="proj"><img src="<?= e(asset('img/alan-farm.png')) ?>" alt=""><span>Ra mắt sản phẩm mới – ALAN Farm</span><b>60%</b><?= bar(60, 'yellow') ?></div>
            <div class="proj"><img src="<?= e(asset('img/ka-mark.png')) ?>" alt=""><span>Mở rộng hệ thống NPP toàn quốc</span><b>75%</b><?= bar(75) ?></div>
        </section>
        <section class="panel">
            <?= ph('megaphone', 'Thông báo & Sự kiện', more_link('lich-lam-viec')) ?>
            <ul class="list">
                <li><?= icon('calendar') ?><time>08:00</time><span class="t">Lễ chào cờ đầu tuần</span><span class="pill red">Sự kiện</span></li>
                <li><?= icon('calendar') ?><time>09:00</time><span class="t">Họp Ban Giám đốc</span><span class="pill blue">Cuộc họp</span></li>
                <li><?= icon('calendar') ?><time>13:30</time><span class="t">Review dự án Q.P</span><span class="pill blue">Công việc</span></li>
                <li><?= icon('calendar') ?><time>15:00</time><span class="t">Đào tạo: Ứng dụng KA AI trong công việc</span><span class="pill purple">Đào tạo</span></li>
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

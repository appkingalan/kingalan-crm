<?php
/** @var array $user @var array $info */
$m = Metrics::ecom();
$d = Metrics::deltaToday();
$months = [];
for ($i = 5; $i >= 0; $i--) { $months[] = 'T' . date('n/Y', strtotime("first day of -$i month")); }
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
            <div class="line"><span class="big">78%</span><?= bar(78, 'gold') ?></div>
            <small>Doanh thu: 100 / 128 tỷ đồng · <?= data_tag(false) ?></small>
        </a>
    </div>

    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c4">
                <?= kpi('coins', 'Doanh thu', '100 tỷ đồng', '12,5%', 'so với tháng trước') ?>
                <?= kpi('trending', 'Lợi nhuận', '28,5 tỷ đồng', '18,7%', 'so với tháng trước') ?>
                <?= kpi('folder', 'Dự án đang triển khai', '24 dự án', '', '18 đúng tiến độ · 6 cần chú ý', true, url('du-an')) ?>
                <?= kpi('users', 'Nhân sự', '320 nhân viên', '5,6%', 'so với tháng trước', true, url('nhan-su')) ?>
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
                    <?= ph('chart', 'Tăng trưởng doanh thu', data_tag(false), '(6 tháng gần nhất)') ?>
                    <?= chart_line($months, [62, 70, 76, 84, 89, 100], ['fmt' => static fn ($v) => num($v) . ' tỷ', 'labels' => true]) ?>
                </section>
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

    <?= tiles([
        ['tong-quan', 'Tổng quan', 'chart'], ['kinh-doanh', 'Doanh thu', 'coins'], ['du-an', 'Dự án', 'folder'],
        ['nhan-su', 'Nhân sự', 'users'], ['marketing', 'Marketing', 'megaphone'], ['tmdt', 'TMĐT', 'cart'],
        ['tai-chinh', 'Tài chính', 'wallet'], ['bao-cao', 'Báo cáo', 'trending'], ['khu-thu-gian', 'Khu thư giãn', 'gamepad'],
    ], 'tong-quan') ?>
</div>

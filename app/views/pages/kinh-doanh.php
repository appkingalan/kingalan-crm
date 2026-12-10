<?php
/** @var array $user @var array $info */
$m = Metrics::ecom();
$d = Metrics::deltaToday();
if ($m['has']) {
    $labels = array_map(static fn ($k) => date('d/m', strtotime($k)), array_keys($m['daily']));
    $values = array_values($m['daily']);
} else {
    $labels = [];
    $values = [];
    for ($i = 29; $i >= 0; $i--) { $labels[] = date('d/m', strtotime("-$i day")); }
    $seed = [0.42, 0.5, 0.46, 0.6, 0.55, 0.68, 0.62, 0.7, 0.66, 0.8, 0.74, 0.9, 0.86, 0.98, 0.92, 1.05, 1.0, 1.12, 1.08, 1.2, 1.25, 1.3, 1.38, 1.45, 1.52, 1.6, 1.72, 1.85, 1.95, 2.19];
    $values = array_map(static fn ($v) => $v * 1e9, $seed);
}
$fmtMoney = static fn ($v) => $v >= 1e9 ? num($v / 1e9, 1) . ' Tỷ' : ($v >= 1e6 ? num($v / 1e6) . ' Tr' : num($v));
?>
<div class="dash">
    <?= hero('trending', 'Kinh doanh', 'Phát triển doanh số • Mở rộng thị trường • Tăng trưởng bền vững', ['kd-team.jpg', 'kd-logo.jpg']) ?>

    <div class="row c4">
        <?php if ($m['has']): ?>
            <?= kpi('coins', 'Doanh thu hôm nay (TMĐT)', vnd($m['revenue_today']), $d !== null ? num(abs($d), 1) . '%' : '', $d !== null ? 'so với hôm qua' : 'TikTok Shop + Shopee', $d === null || $d >= 0, url('tmdt')) ?>
            <?= kpi('package', 'Đơn hàng hôm nay', num($m['orders_today']) . ' đơn', '', '30 ngày: ' . num($m['orders_30d']) . ' đơn', true, url('tmdt')) ?>
        <?php else: ?>
            <?= kpi('coins', 'Doanh thu hôm nay', '109.860.000 đ', '12,8%', 'so với hôm qua') ?>
            <?= kpi('package', 'Đơn hàng', '1.742 đơn', '15,3%') ?>
        <?php endif; ?>
        <?= kpi('users', 'Khách hàng mới', '856 khách', '18,6%') ?>
        <?= kpi('store', 'Nhà phân phối / Đại lý', '128 đối tác', '+6', 'mới trong tháng') ?>
    </div>

    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c21">
                <section class="panel">
                    <?= ph('chart', 'Doanh số theo thời gian', data_tag($m['has'], 'Dữ liệu thật TMĐT'), '(30 ngày)') ?>
                    <?= chart_line($labels, $values, ['fmt' => $fmtMoney, 'height' => 250]) ?>
                    <p class="muted" style="margin:6px 0 0;font-size:12.5px">Ngày gần nhất: <b class="gold"><?= e(vnd(end($values))) ?></b></p>
                </section>
                <section class="panel">
                    <?= ph('filter', 'Phễu bán hàng', data_tag(false), '(30 ngày)') ?>
                    <div class="funnel">
                        <div class="f1"><span><b>45.000</b>Lượt truy cập</span><em>100%</em></div>
                        <div class="f2"><span><b>12.600</b>Thêm vào giỏ</span><em>28,0%</em></div>
                        <div class="f3"><span><b>5.820</b>Thanh toán</span><em>12,9%</em></div>
                        <div class="f4"><span><b>1.742</b>Đơn hàng</span><em>3,9%</em></div>
                    </div>
                </section>
            </div>
            <div class="row c2">
                <section class="panel">
                    <?= ph('chart', 'Hiệu suất theo thương hiệu', data_tag(false)) ?>
                    <div class="brand-card"><img src="<?= e(asset('img/qp-cosmetique.png')) ?>" alt="Q.P Cosmétique" style="background:#fff;border-radius:8px"><div><small>Doanh thu</small><strong>1.420.000.000 đ</strong><br><em>▲ +24,3%</em></div><?= ring(65, '#f2c351', 68, 'Tỷ trọng') ?></div>
                    <div class="brand-card"><img src="<?= e(asset('img/alan-farm.png')) ?>" alt="ALAN Farm" style="background:#fff;border-radius:8px"><div><small>Doanh thu</small><strong>766.000.000 đ</strong><br><em>▲ +16,7%</em></div><?= ring(35, '#f2c351', 68, 'Tỷ trọng') ?></div>
                </section>
                <section class="panel">
                    <?= ph('users', 'Top khách hàng doanh số', data_tag(false)) ?>
                    <table class="tbl">
                        <thead><tr><th>#</th><th>Khách hàng / Đối tác</th><th class="num">Doanh số (30 ngày)</th><th class="num">Tăng trưởng</th></tr></thead>
                        <tbody>
                        <?php foreach ([['NPP Miền Nam Thành Phát', 286e6, 32.1], ['Đại lý Hà Nội Thịnh An', 198e6, 27.8], ['Siêu thị Sỉ Việt', 172e6, 18.6], ['NPP Miền Trung An Khang', 156e6, 15.4], ['Đại lý Hải Phòng Phúc Lợi', 118e6, 12.9]] as $i => [$n, $v, $g]): ?>
                            <tr><td><span class="rank r<?= $i + 1 ?>"><?= $i + 1 ?></span></td><td><?= e($n) ?></td><td class="num"><?= e(vnd($v)) ?></td><td class="num up">▲ +<?= num($g, 1) ?>%</td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </section>
            </div>
            <div class="row c2">
                <section class="panel">
                    <?= ph('pin', 'Bản đồ phân phối', data_tag(false)) ?>
                    <div class="map-card">
                        <img src="<?= e(asset('img/art/kd-map.jpg')) ?>" alt="Bản đồ Việt Nam">
                        <div class="map-stats">
                            <div><?= icon('store') ?><span><b>128</b><small>Nhà phân phối / Đại lý</small></span></div>
                            <div><?= icon('pin') ?><span><b>63/63</b><small>Tỉnh thành đã phủ</small></span></div>
                            <div><?= icon('target') ?><span><b>+6</b><small>Đối tác mới (tháng)</small></span></div>
                        </div>
                    </div>
                </section>
                <section class="panel">
                    <?= ph('zap', 'Thao tác nhanh') ?>
                    <div class="actions">
                        <button type="button" data-demo="Thêm khách hàng"><?= icon('user-plus', 'ico sm') ?>Thêm khách hàng</button>
                        <button type="button" data-demo="Thêm nhà phân phối"><?= icon('store', 'ico sm') ?>Thêm nhà phân phối</button>
                        <button type="button" data-demo="Tạo báo giá"><?= icon('file', 'ico sm') ?>Tạo báo giá</button>
                        <button type="button" data-demo="Tạo đơn hàng"><?= icon('package', 'ico sm') ?>Tạo đơn hàng</button>
                        <button type="button" data-demo="Quản lý hợp đồng"><?= icon('handshake', 'ico sm') ?>Quản lý hợp đồng</button>
                        <a href="<?= e(url('bao-cao')) ?>"><?= icon('chart', 'ico sm') ?>Báo cáo kinh doanh</a>
                    </div>
                </section>
            </div>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Kinh doanh', 'Xin chào ' . $user['name'] . '! Em có thể hỗ trợ anh:', [
                ['check', 'Phân tích doanh số & xu hướng'],
                ['check', 'Đề xuất cơ hội tăng trưởng'],
                ['check', 'Gợi ý khách hàng tiềm năng'],
                ['check', 'Tìm NPP/Đại lý theo khu vực'],
                ['check', 'Tối ưu quy trình bán hàng'],
            ]) ?>
        </div>
    </div>
</div>

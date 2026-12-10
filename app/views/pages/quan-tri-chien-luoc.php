<?php
/** @var array $user @var array $info */
$m = Metrics::ecom();
$map = [
    ['coins', 'Tài chính', [['Tăng trưởng doanh thu & Lợi nhuận bền vững', 'wide']]],
    ['users', 'Khách hàng', [['Nâng cao trải nghiệm khách hàng'], ['Mở rộng thị phần thương hiệu'], ['Tăng mức độ trung thành & tái mua']]],
    ['settings', 'Quy trình nội bộ', [['Tối ưu vận hành & chuỗi cung ứng'], ['Đẩy mạnh Marketing & TMĐT'], ['Quản trị tài chính hiệu quả']]],
    ['book', 'Học hỏi & Phát triển', [['Phát triển đội ngũ nhân sự'], ['Ứng dụng KA AI & công nghệ'], ['Xây dựng văn hoá KINGALAN']]],
];
?>
<div class="dash">
    <?= hero('target', 'Quản trị chiến lược', 'Hoạch định – Triển khai – Kiểm soát – Tăng trưởng bền vững', ['cl-hero.jpg']) ?>

    <div class="row c5">
        <?= kpi('calendar', 'Mục tiêu năm ' . date('Y'), '1.200 tỷ đ', '35,0%', 'so với ' . (date('Y') - 1)) ?>
        <?= kpi('calendar', 'Mục tiêu quý IV', '320 tỷ đ', '28,5%', 'so với quý III') ?>
        <div class="kpi"><span class="kpi-ico"><?= icon('coins') ?></span><span class="kpi-body"><small>Doanh thu lũy kế</small><strong>870 tỷ đ</strong></span><?= ring(72, '#3ecf8e', 62) ?></div>
        <?= kpi('target', 'Lợi nhuận lũy kế', '238 tỷ đ', '31,2%') ?>
        <?= kpi('trending', 'Tỷ suất lợi nhuận', '27,4%', '+2,8 điểm %') ?>
    </div>

    <div class="row c3">
        <section class="panel">
            <?= ph('target', 'Bản đồ chiến lược', data_tag(false), '(Strategy Map)') ?>
            <div class="smap">
                <?php foreach ($map as [$ic, $label, $boxes]): ?>
                    <div class="smap-row">
                        <span class="smap-lbl"><?= icon($ic, 'ico sm') ?><?= e($label) ?></span>
                        <div class="smap-boxes">
                            <?php foreach ($boxes as $b): ?><span class="smap-box<?= isset($b[1]) ? ' wide' : '' ?>"><?= e($b[0]) ?></span><?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="panel">
            <?= ph('chart', 'Chỉ số KPI chiến lược', more_link('nhan-su', 'Xem chi tiết')) ?>
            <div class="hbars">
                <?php foreach ([['trending', 'Tăng trưởng doanh thu', 72], ['coins', 'Lợi nhuận ròng', 68], ['pie', 'Thị phần thương hiệu', 75], ['megaphone', 'Hiệu quả Marketing (ROI)', 82], ['package', 'Phát triển sản phẩm mới', 70], ['bot', 'Chuyển đổi số & KA AI', 88], ['users', 'Phát triển nguồn nhân lực', 76]] as [$ic, $n, $v]): ?>
                    <div style="grid-template-columns:22px minmax(0,1fr) 110px 40px"><?= icon($ic, 'ico sm gold') ?><span><?= e($n) ?></span><?= bar($v, 'green') ?><b><?= $v ?>%</b></div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="panel">
            <?= ph('flag', 'Tiến độ kế hoạch kinh doanh ' . date('Y'), more_link('du-an', 'Xem chi tiết')) ?>
            <div class="hbars">
                <?php foreach ([['coins', 'Kế hoạch doanh thu', 72], ['package', 'Ra mắt sản phẩm mới (Q.P)', 85], ['leaf', 'Mở rộng ALAN Farm', 60], ['cart', 'Tăng trưởng TMĐT (TikTok, Shopee)', 78], ['store', 'Phát triển hệ thống phân phối', 55]] as [$ic, $n, $v]): ?>
                    <div style="grid-template-columns:22px minmax(0,1fr) 110px 40px"><?= icon($ic, 'ico sm gold') ?><span><?= e($n) ?></span><?= bar($v, $v >= 70 ? 'green' : 'yellow') ?><b><?= $v ?>%</b></div>
                <?php endforeach; ?>
            </div>
            <?php if ($m['has']): ?>
                <p style="margin:12px 0 0;font-size:12.5px" class="muted">TMĐT 30 ngày gần nhất: <b class="gold"><?= e(money_short($m['revenue_30d'])) ?></b> · <?= num($m['orders_30d']) ?> đơn <?= data_tag(true) ?></p>
            <?php endif; ?>
        </section>
    </div>

    <div class="row c3 cl-bottom">
        <section class="panel">
            <?= ph('chart', 'Doanh thu theo tháng', data_tag(false), '(tỷ đồng)') ?>
            <?= chart_bars(['T01', 'T02', 'T03', 'T04', 'T05', 'T06', 'T07', 'T08', 'T09', 'T10', 'T11', 'T12'], [28, 35, 42, 48, 52, 58, 62, 70, 76, 84, 89, 100], ['plan' => [38, 42, 46, 50, 54, 60, 66, 72, 78, 85, 92, 110], 'height' => 300, 'labels' => true]) ?>
            <p class="muted" style="margin:4px 0 0;font-size:12px">Cột vàng: thực tế · nét đứt xanh: kế hoạch</p>
        </section>
        <section class="panel">
            <?= ph('pie', 'Cơ cấu doanh thu theo thương hiệu', data_tag(false)) ?>
            <div class="donut-wrap">
                <?= chart_donut([['Q.P Cosmétique', 56, '#2f80ff'], ['ALAN Farm', 34, '#46d35a'], ['Khác', 10, '#b9c2d6']], '870 tỷ đ', 'Tổng doanh thu', 150) ?>
                <ul class="legend" style="min-width:150px">
                    <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Q.P Cosmétique</span><b>56%</b></li>
                    <li><i style="background:#46d35a;color:#46d35a"></i><span>ALAN Farm</span><b>34%</b></li>
                    <li><i style="background:#b9c2d6;color:#b9c2d6"></i><span>Khác</span><b>10%</b></li>
                </ul>
            </div>
        </section>
        <section class="panel">
            <?= ph('users', 'Phân công trách nhiệm chiến lược', more_link('du-an')) ?>
            <table class="tbl">
                <thead><tr><th>STT</th><th>Sáng kiến / Dự án</th><th>Phụ trách</th><th>Deadline</th><th>Trạng thái</th></tr></thead>
                <tbody>
                <?php foreach ([['Chiến dịch 12.12 – Q.P', 'TP. Marketing', '15/12', 'Đang triển khai', 'green'], ['Ra mắt dòng sản phẩm mới', 'TP. R&D', '30/11', 'Đúng tiến độ', 'green'], ['Mở rộng vùng trồng ALAN Farm', 'TP. Kinh doanh', '31/12', 'Đang triển khai', 'green'], ['Tăng trưởng TMĐT ≥ 40%', 'TP. TMĐT', '31/12', 'Cần thúc đẩy', 'gold'], ['Ứng dụng KA AI toàn công ty', 'TP. Công nghệ', '20/12', 'Đúng tiến độ', 'green']] as $i => [$n, $o, $d, $st, $t]): ?>
                    <tr><td><?= sprintf('%02d', $i + 1) ?></td><td><?= e($n) ?></td><td><?= e($o) ?></td><td><?= e($d) ?>/<?= date('Y') ?></td><td><span class="pill <?= $t ?>"><?= e($st) ?></span></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    </div>
</div>

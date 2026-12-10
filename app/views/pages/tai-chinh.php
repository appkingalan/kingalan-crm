<?php /** @var array $info @var array $user */ $c = $info['chart']; ?>
<div class="dash">
    <?= hero_deco('wallet', 'Tài chính & Kế toán', 'Dòng tiền · Thu chi · Công nợ · Báo cáo tài chính', hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['wallet', 'trending', 'coins', 'shield']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c21">
                <section class="panel">
                    <?= ph('chart', $c['title'], data_tag(!empty($info['real']))) ?>
                    <?= chart_bars($c['labels'], $c['values'], ['labels' => true, 'height' => 230]) ?>
                </section>
                <?php if (isset($info['costs'])): ?>
                    <?= donut_panel('pie', 'Cơ cấu chi phí tháng', $info['costs'], money_short($info['totals']['chi']), 'tổng chi') ?>
                <?php else: ?>
                <section class="panel">
                    <?= ph('pie', 'Cơ cấu chi phí tháng', data_tag(false)) ?>
                    <div class="donut-wrap">
                        <?= chart_donut([['Giá vốn', 52, '#2f80ff'], ['Marketing', 21, '#f2c351'], ['Nhân sự', 17, '#46d35a'], ['Vận hành', 10, '#b9c2d6']], '3,1 tỷ', 'tổng chi', 140) ?>
                        <ul class="legend" style="min-width:140px;gap:8px">
                            <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Giá vốn</span><b>52%</b></li>
                            <li><i style="background:#f2c351;color:#f2c351"></i><span>Marketing</span><b>21%</b></li>
                            <li><i style="background:#46d35a;color:#46d35a"></i><span>Nhân sự</span><b>17%</b></li>
                            <li><i style="background:#b9c2d6;color:#b9c2d6"></i><span>Vận hành</span><b>10%</b></li>
                        </ul>
                    </div>
                </section>
                <?php endif; ?>
            </div>
            <?= table_panel($info['table'], 'file') ?>
            <div class="row c2">
                <?= list_panel($info['side'], 'clock', 'clock') ?>
                <section class="panel">
                    <?= ph('target', 'Chỉ số tài chính', data_tag(false)) ?>
                    <div class="hbars">
                        <?php foreach ([['Biên lợi nhuận gộp', 48], ['Biên lợi nhuận ròng', 27], ['Tỷ lệ thu hồi công nợ', 86], ['Ngân sách đã dùng', 71]] as [$n, $v]): ?>
                            <div style="grid-template-columns:minmax(0,1fr) 120px 44px"><span><?= e($n) ?></span><?= bar($v, 'gold') ?><b><?= $v ?>%</b></div>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Tài chính', 'Em tổng hợp dòng tiền, nhắc hạn thanh toán và cảnh báo công nợ quá hạn.', [
                ['wallet', 'Dòng tiền tháng này thế nào?'], ['clock', 'Khoản nào sắp đến hạn trả?'], ['shield', 'Chứng từ chờ tôi duyệt'], ['file', 'Soạn báo cáo tài chính tuần'],
            ]) ?>
        </div>
    </div>
</div>

<?php /** @var array $info @var array $user */ ?>
<div class="dash">
    <?= hero('megaphone', 'Marketing & Quảng cáo', 'Chiến dịch · Ngân sách quảng cáo · Hiệu quả theo kênh', ['chat-mkt.jpg'], hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['wallet', 'trending', 'users', 'coins']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c21">
                <section class="panel">
                    <?= ph('chart', 'Chi phí & doanh thu quảng cáo', data_tag(false), '(triệu đồng, 8 tuần)') ?>
                    <?= chart_bars(['T1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8'], [62, 70, 74, 81, 88, 96, 104, 118], ['plan' => [55, 58, 66, 70, 79, 85, 90, 100], 'height' => 230]) ?>
                    <p class="muted" style="margin:4px 0 0;font-size:12px">Cột vàng: chi phí · nét đứt xanh: ngân sách kế hoạch</p>
                </section>
                <section class="panel">
                    <?= ph('pie', 'Ngân sách theo kênh', data_tag(false)) ?>
                    <div class="donut-wrap">
                        <?= chart_donut([['TikTok Ads', 42, '#f2c351'], ['Facebook Ads', 24, '#2f80ff'], ['Shopee Ads', 22, '#ff7a45'], ['Google/YouTube', 12, '#46d35a']], '620 tr', 'Ngân sách tháng', 140) ?>
                        <ul class="legend" style="min-width:150px;gap:8px">
                            <li><i style="background:#f2c351;color:#f2c351"></i><span>TikTok Ads</span><b>42%</b></li>
                            <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Facebook Ads</span><b>24%</b></li>
                            <li><i style="background:#ff7a45;color:#ff7a45"></i><span>Shopee Ads</span><b>22%</b></li>
                            <li><i style="background:#46d35a;color:#46d35a"></i><span>Google/YouTube</span><b>12%</b></li>
                        </ul>
                    </div>
                </section>
            </div>
            <?= table_panel($info['table'], 'megaphone') ?>
            <div class="row c2">
                <?= list_panel($info['side'], 'calendar', 'calendar') ?>
                <section class="panel">
                    <?= ph('target', 'Hiệu quả theo kênh (ROAS)', data_tag(false)) ?>
                    <div class="hbars">
                        <?php foreach ([['Shopee Ads', 6.1], ['TikTok Ads', 5.2], ['Facebook Ads', 3.8], ['Google/YouTube', 2.4]] as $i => [$n, $v]): ?>
                            <div><span class="muted"><?= $i + 1 ?>.</span><span><p><?= e($n) ?></p><?= bar($v / 7 * 100, $v >= 4 ? 'green' : 'yellow') ?></span><b><?= num($v, 1) ?></b></div>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Marketing', 'Em gợi ý nội dung, tối ưu ngân sách và theo dõi ROAS từng chiến dịch cho anh.', [
                ['sparkles', 'Soạn caption Tết cho Q.P'], ['target', 'Kênh nào ROAS cao nhất?'], ['wallet', 'Đề xuất phân bổ ngân sách'], ['calendar', 'Lịch nội dung tuần này'],
            ]) ?>
        </div>
    </div>
</div>

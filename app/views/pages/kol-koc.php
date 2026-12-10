<?php /** @var array $info @var array $user */ ?>
<div class="dash">
    <?= hero_deco('users', 'MCN/KOL/KOC & Affiliate', 'Mạng lưới nhà sáng tạo · Booking · Lịch livestream · Hoa hồng affiliate', hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['users', 'video', 'cart', 'coins']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c21">
                <section class="panel">
                    <?= ph('chart', 'Doanh thu từ KOC', data_tag(false), '(triệu đồng, 6 tháng)') ?>
                    <?= chart_line(['T7', 'T8', 'T9', 'T10', 'T11', 'T12'], [420, 510, 580, 690, 820, 960], ['labels' => true, 'height' => 220]) ?>
                </section>
                <section class="panel">
                    <?= ph('pie', 'Đơn theo nền tảng', data_tag(false)) ?>
                    <div class="donut-wrap">
                        <?= chart_donut([['TikTok Shop', 68, '#f2c351'], ['Shopee Live', 22, '#ff7a45'], ['Facebook', 10, '#2f80ff']], '8.420', 'đơn tháng', 140) ?>
                        <ul class="legend" style="min-width:140px;gap:8px">
                            <li><i style="background:#f2c351;color:#f2c351"></i><span>TikTok Shop</span><b>68%</b></li>
                            <li><i style="background:#ff7a45;color:#ff7a45"></i><span>Shopee Live</span><b>22%</b></li>
                            <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Facebook</span><b>10%</b></li>
                        </ul>
                    </div>
                </section>
            </div>
            <?= table_panel($info['table'], 'trophy') ?>
            <div class="row c2">
                <?= list_panel($info['side'], 'video', 'video') ?>
                <section class="panel">
                    <?= ph('coins', 'Hoa hồng affiliate', data_tag(false)) ?>
                    <ul class="list">
                        <li><?= icon('check', 'ico ok') ?><span class="t">Đã chi trả tháng 11</span><span class="r gold"><b>186 triệu</b></span></li>
                        <li><?= icon('clock') ?><span class="t">Chờ đối soát tháng 12</span><span class="r"><b>142 triệu</b></span></li>
                        <li><?= icon('users') ?><span class="t">KOC đang có hoa hồng</span><span class="r"><b>64 người</b></span></li>
                        <li><?= icon('target') ?><span class="t">Tỷ lệ hoa hồng trung bình</span><span class="r"><b>12%</b></span></li>
                    </ul>
                </section>
            </div>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý KOL/KOC', 'Em theo dõi hiệu quả từng KOC, nhắc lịch live và gợi ý KOC phù hợp từng sản phẩm.', [
                ['trophy', 'Top KOC tháng này?'], ['video', 'Lịch livestream tối nay'], ['bulb', 'Gợi ý KOC cho ALAN Farm'], ['coins', 'Tổng hoa hồng cần trả'],
            ]) ?>
        </div>
    </div>
</div>

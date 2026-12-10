<?php
/** @var array $info @var array $user */
$m = Metrics::ecom();
$d = Metrics::deltaToday();
$labels = array_map(static fn ($k) => date('d/m', strtotime($k)), array_keys($m['daily']));
$fmt = static fn ($v) => $v >= 1e9 ? num($v / 1e9, 1) . ' Tỷ' : ($v >= 1e6 ? num($v / 1e6) . ' Tr' : num($v));
$colors = ['TikTok Shop' => '#f2c351', 'Shopee' => '#ff7a45'];
?>
<div class="dash">
    <?= hero_deco('cart', 'Thương mại điện tử', 'TikTok Shop · Shopee · Lazada · Website', hero_buttons($info, false) . ' ' . data_tag($m['has'], 'Có dữ liệu thật')) ?>
    <?php if ($m['has']): ?>
        <div class="row c4">
            <?= kpi('coins', 'Doanh thu hôm nay', vnd($m['revenue_today']), $d !== null ? num(abs($d), 1) . '%' : '', $d !== null ? 'so với hôm qua' : 'TikTok + Shopee', $d === null || $d >= 0) ?>
            <?= kpi('package', 'Đơn hôm nay', num($m['orders_today']) . ' đơn') ?>
            <?= kpi('trending', 'Doanh thu 30 ngày', money_short($m['revenue_30d'])) ?>
            <?= kpi('cart', 'Đơn 30 ngày', num($m['orders_30d']) . ' đơn', '', 'đã trừ đơn huỷ / chưa thanh toán') ?>
        </div>
    <?php else: ?>
        <?= kpi_row($info['stats'], ['package', 'clock', 'shield', 'star']) ?>
    <?php endif; ?>
    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c21">
                <section class="panel">
                    <?= ph('chart', 'Doanh thu TMĐT 30 ngày', data_tag($m['has'], 'Dữ liệu thật')) ?>
                    <?php if ($m['has']): ?>
                        <?= chart_line($labels, array_values($m['daily']), ['fmt' => $fmt, 'height' => 230]) ?>
                    <?php else: ?>
                        <p class="muted">Chưa có đơn nào được đồng bộ. Bấm <b>Shopee</b> hoặc <b>TikTok Shop</b> ở trên để kết nối và đồng bộ đơn hàng.</p>
                    <?php endif; ?>
                </section>
                <section class="panel">
                    <?= ph('pie', 'Doanh thu theo sàn', data_tag($m['has'], 'Dữ liệu thật')) ?>
                    <?php if ($m['has']): $total = array_sum($m['channels']) ?: 1; ?>
                        <div class="donut-wrap">
                            <?= chart_donut(array_map(static fn ($k, $v) => [$k, $v, $colors[$k] ?? '#2f80ff'], array_keys($m['channels']), $m['channels']), money_short($m['revenue_30d']), '30 ngày', 140) ?>
                            <ul class="legend" style="min-width:140px">
                                <?php foreach ($m['channels'] as $k => $v): ?>
                                    <li><i style="background:<?= $colors[$k] ?? '#2f80ff' ?>;color:<?= $colors[$k] ?? '#2f80ff' ?>"></i><span><?= e($k) ?></span><b><?= num($v / $total * 100) ?>%</b></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php else: ?>
                        <div class="donut-wrap">
                            <?= chart_donut([['TikTok Shop', 49, '#f2c351'], ['Shopee', 34, '#ff7a45'], ['Lazada', 10, '#2f80ff'], ['Website', 7, '#46d35a']], '2,97 tỷ', 'mẫu', 140) ?>
                            <ul class="legend" style="min-width:140px;gap:8px">
                                <li><i style="background:#f2c351;color:#f2c351"></i><span>TikTok Shop</span><b>49%</b></li>
                                <li><i style="background:#ff7a45;color:#ff7a45"></i><span>Shopee</span><b>34%</b></li>
                                <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Lazada</span><b>10%</b></li>
                                <li><i style="background:#46d35a;color:#46d35a"></i><span>Website</span><b>7%</b></li>
                            </ul>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
            <div class="row c2">
                <a class="panel shop-card" href="<?= e(url('tiktok')) ?>"><span class="room-ico lg"><?= icon('video') ?></span><span><b>TikTok Shop</b><small class="muted">Kết nối, đồng bộ đơn hàng và sản phẩm</small></span><?= icon('chevron-right', 'ico sm') ?></a>
                <a class="panel shop-card" href="<?= e(url('shopee')) ?>"><span class="room-ico lg"><?= icon('cart') ?></span><span><b>Shopee</b><small class="muted">Kết nối, đồng bộ đơn hàng và sản phẩm</small></span><?= icon('chevron-right', 'ico sm') ?></a>
            </div>
            <?= table_panel($info['table'], 'store') ?>
        </div>
        <div class="dash-side">
            <?= list_panel($info['side'], 'shield', 'shield') ?>
            <?= ai_side('Trợ lý TMĐT', 'Em theo dõi đơn, tồn kho trên sàn và nhắc các đơn trễ bàn giao.', [
                ['coins', 'Doanh thu hôm nay thế nào?'], ['package', 'Sản phẩm nào sắp hết hàng?'], ['clock', 'Đơn nào sắp trễ bàn giao?'],
            ]) ?>
        </div>
    </div>
</div>

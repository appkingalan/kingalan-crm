<?php /** @var array $info @var array $user */ $sku = Metrics::skuCount(); ?>
<div class="dash">
    <?= hero_deco('package', 'Kho & Cung ứng', 'Tồn kho · Nhập xuất · Nhà cung cấp', hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['coins', 'package', 'download', 'clock']) ?>
    <?php if ($sku !== null): ?>
        <a class="panel" href="<?= e(url('tmdt')) ?>" style="display:flex;gap:14px;align-items:center;padding:12px 18px"><?= icon('cart') ?><b>SKU đang bán trên sàn: <?= num($sku) ?></b><span class="muted">Tồn kho theo từng sàn xem ở trang TikTok Shop / Shopee</span><?= data_tag(true) ?></a>
    <?php endif; ?>
    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c21">
                <?php if (isset($info['weeks'])): $w = $info['weeks']; ?>
                    <section class="panel">
                        <?= ph('chart', 'Nhập – xuất kho 8 tuần', data_tag(true), '(sản phẩm)') ?>
                        <?= chart_bars($w['labels'], $w['out'], ['plan' => $w['in'], 'height' => 230]) ?>
                        <p class="muted" style="margin:4px 0 0;font-size:12px">Cột vàng: xuất kho · nét đứt xanh: nhập kho</p>
                    </section>
                    <?= donut_panel('pie', 'Giá trị tồn theo kho', $info['warehouses'], money_short(array_sum(array_column($info['warehouses'], 1))), 'tồn kho') ?>
                <?php else: ?>
                <section class="panel">
                    <?= ph('chart', 'Nhập – xuất kho 8 tuần', data_tag(false), '(nghìn sản phẩm)') ?>
                    <?= chart_bars(['T1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8'], [18, 22, 19, 26, 24, 31, 28, 35], ['plan' => [16, 20, 21, 23, 25, 27, 30, 32], 'height' => 230]) ?>
                    <p class="muted" style="margin:4px 0 0;font-size:12px">Cột vàng: xuất kho · nét đứt xanh: nhập kho</p>
                </section>
                <section class="panel">
                    <?= ph('pie', 'Giá trị tồn theo kho', data_tag(false)) ?>
                    <div class="donut-wrap">
                        <?= chart_donut([['Kho Bình Dương', 64, '#f2c351'], ['Kho Hà Nội', 36, '#2f80ff']], '3,9 tỷ', 'tồn kho', 140) ?>
                        <ul class="legend" style="min-width:140px">
                            <li><i style="background:#f2c351;color:#f2c351"></i><span>Kho Bình Dương</span><b>64%</b></li>
                            <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Kho Hà Nội</span><b>36%</b></li>
                        </ul>
                        <?php endif; ?>
            </div>
                </section>
            </div>
            <?= table_panel($info['table'], 'shield') ?>
            <?php if (isset($info['moves'])): ?><?= table_panel($info['moves'], 'download') ?><?php endif; ?>
            <?= list_panel($info['side'], 'store', 'store') ?>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Kho', 'Em dự báo hàng sắp hết, đề xuất đặt hàng và theo dõi nhà cung cấp.', [
                ['package', 'Sản phẩm nào sắp hết hàng?'], ['download', 'Đề xuất phiếu đặt hàng'], ['store', 'Nhà cung cấp giao trễ'],
            ]) ?>
        </div>
    </div>
</div>

<?php
/** @var array $user @var array $info */
$sku = Metrics::skuCount();
$tab = (string) ($_GET['tab'] ?? 'tong-quan');
$tabs = ['tong-quan' => ['Tổng quan', 'apps'], 'thuong-hieu' => ['Thương hiệu', 'crown'], 'sku' => ['Danh mục sản phẩm (SKU)', 'package'],
    'phat-trien' => ['Phát triển sản phẩm', 'flag'], 'vong-doi' => ['Vòng đời sản phẩm', 'activity'], 'xu-huong' => ['Nghiên cứu & Xu hướng', 'search']];
if (!isset($tabs[$tab])) { $tab = 'tong-quan'; }
$products = [
    ['p-qp-bong.jpg', 'Q.P', 'Bông tẩy trang (150 miếng)', 'Tồn: 28.500', 'Bán chạy', 'red', 'Đang kinh doanh', 'green'],
    ['p-qp-nuoc.jpg', 'Q.P', 'Nước tẩy trang 400ml', 'Tồn: 12.600', 'Mới', 'green', 'Đang kinh doanh', 'green'],
    ['p-farm-granola.jpg', 'ALAN Farm', 'Granola nhiệt đới (150g)', 'Tồn: 9.800', 'Bán chạy', 'red', 'Đang kinh doanh', 'green'],
    ['p-farm-chuoi.jpg', 'ALAN Farm', 'Thanh năng lượng Chuối & Gạo lứt', 'Tồn: 3.200', 'Đang phát triển', 'gold', 'Phát triển', 'gold'],
];
?>
<div class="dash">
    <div class="row top-th">
        <section class="hero" style="flex-direction:column;min-height:0">
            <div class="hero-text" style="max-width:none;padding:16px 22px 10px">
                <span class="hero-ico"><?= icon('package') ?></span>
                <div><h1>Thương hiệu &amp; Sản phẩm</h1><p>Quản lý danh mục thương hiệu · Phát triển sản phẩm · Hiệu quả kinh doanh</p></div>
            </div>
            <img src="<?= e(asset('img/art/th-hero.jpg')) ?>" alt="Q.P Cosmétique, KINGALAN Group, ALAN Farm" style="width:100%;flex:1;min-height:0;object-fit:cover;display:block">
        </section>
        <div class="dash-col">
            <div class="row c4">
                <div class="kpi" style="flex-direction:column;align-items:flex-start;gap:4px"><small class="muted"><?= icon('package', 'ico sm gold') ?> Tổng SKU</small><strong style="font-size:28px"><?= $sku !== null ? num($sku) : '42' ?></strong><?= $sku !== null ? data_tag(true, 'SKU trên sàn') : '<em class="muted" style="font-style:normal;color:var(--ok)">▲ +8 SKU</em>' ?></div>
                <div class="kpi" style="flex-direction:column;align-items:flex-start;gap:4px"><small class="muted"><?= icon('cube', 'ico sm gold') ?> Đang kinh doanh</small><strong style="font-size:28px">32</strong><em style="font-style:normal;color:var(--ok);font-size:12.5px">▲ +14%</em></div>
                <div class="kpi" style="flex-direction:column;align-items:flex-start;gap:4px"><small class="muted"><?= icon('flag', 'ico sm gold') ?> Đang phát triển</small><strong style="font-size:28px">6</strong></div>
                <div class="kpi" style="flex-direction:column;align-items:flex-start;gap:4px"><small class="muted"><?= icon('sparkles', 'ico sm gold') ?> Dự kiến ra mắt</small><strong style="font-size:28px">4</strong><em style="font-style:normal;color:var(--gold-2);font-size:12.5px">Q1/<?= (int) date('Y') + 1 ?></em></div>
            </div>
            <section class="panel" style="flex:1">
                <?= ph('trending', 'Hiệu quả sản phẩm', data_tag(false), '(toàn hệ thống, 12 tháng)') ?>
                <?= chart_bars(['T1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8', 'T9', 'T10', 'T11', 'T12'], [18, 22, 30, 26, 36, 40, 44, 48, 55, 62, 70, 82], ['fmt' => static fn ($v) => num($v) . ' tỷ', 'height' => 200, 'plan' => [20, 24, 28, 30, 34, 38, 42, 47, 52, 58, 66, 76]]) ?>
            </section>
        </div>
    </div>

    <nav class="tabs" style="align-self:flex-start;flex-wrap:wrap">
        <?php foreach ($tabs as $k => [$label, $ic]): ?>
            <a class="<?= $k === $tab ? 'on' : '' ?>" href="<?= e(url('thuong-hieu', ['tab' => $k])) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>

    <div class="dash-grid">
        <div class="dash-col">
            <?php if ($tab === 'thuong-hieu'): ?>
                <div class="row c2">
                    <section class="panel"><?= ph('crown', 'Q.P Cosmétique', '<span class="pill green">Đang kinh doanh</span>') ?><img class="brand-banner" src="<?= e(asset('img/art/th-qp.jpg')) ?>" alt="Q.P Cosmétique"><p class="muted">Mỹ phẩm &amp; chăm sóc da. Kênh chính: TikTok Shop, Shopee, đại lý.</p></section>
                    <section class="panel"><?= ph('leaf', 'ALAN Farm', '<span class="pill green">Đang kinh doanh</span>') ?><img class="brand-banner" src="<?= e(asset('img/art/th-farm.jpg')) ?>" alt="ALAN Farm"><p class="muted">Thực phẩm dinh dưỡng. Kênh chính: đại lý, website, sàn TMĐT.</p></section>
                </div>
            <?php elseif ($tab !== 'tong-quan'): ?>
                <section class="panel" style="text-align:center;padding:40px">
                    <?= icon($tabs[$tab][1], 'ico gold') ?>
                    <h2 style="margin:10px 0 6px"><?= e($tabs[$tab][0]) ?></h2>
                    <p class="muted">Mục này sẽ có dữ liệu khi nối danh mục sản phẩm vào cơ sở dữ liệu (bản tiếp theo).<?= $tab === 'sku' ? ' Danh sách SKU trên sàn xem ở trang Thương mại điện tử.' : '' ?></p>
                    <?php if ($tab === 'sku'): ?><a class="btn-gold" href="<?= e(url('tmdt')) ?>"><?= icon('cart', 'ico sm') ?>Mở Thương mại điện tử</a><?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if ($tab === 'tong-quan' || $tab === 'thuong-hieu'): ?>
            <div class="row c12">
                <section class="panel">
                    <?= ph('crown', 'Danh mục thương hiệu') ?>
                    <a class="brand-row" href="<?= e(url('thuong-hieu', ['tab' => 'thuong-hieu'])) ?>"><img src="<?= e(asset('img/qp-cosmetique.png')) ?>" alt=""><span><b>Q.P Cosmétique</b><small>Mỹ phẩm &amp; chăm sóc da</small></span><?= icon('chevron-right', 'ico sm') ?></a>
                    <a class="brand-row" href="<?= e(url('thuong-hieu', ['tab' => 'thuong-hieu'])) ?>"><img src="<?= e(asset('img/alan-farm.png')) ?>" alt=""><span><b>ALAN Farm</b><small>Thực phẩm dinh dưỡng</small></span><?= icon('chevron-right', 'ico sm') ?></a>
                    <div class="brand-row"><span class="logo"><?= icon('home') ?></span><span><b>KINGALAN Home</b><small>Điện gia dụng thông minh</small></span><span class="pill gold">Đang phát triển</span></div>
                    <div class="brand-row"><span class="logo"><?= icon('gift') ?></span><span><b>Vua Mực</b><small>Hải sản &amp; đặc sản Phú Quốc</small></span><span class="pill blue">Chuẩn bị ra mắt</span></div>
                </section>
                <section class="panel">
                    <?= ph('star', 'Sản phẩm nổi bật', data_tag(false)) ?>
                    <div class="prod-grid">
                        <?php foreach ($products as [$img, $brand, $name, $stock, $badge, $bt, $status, $st]): ?>
                            <div class="prod">
                                <span class="pill <?= $bt ?>" style="align-self:flex-end"><?= e($badge) ?></span>
                                <img src="<?= e(asset('img/art/' . $img)) ?>" alt="">
                                <strong><?= e($brand) ?></strong><small><?= e($name) ?></small>
                                <small><?= icon('package', 'ico xs gold') ?> <?= e($stock) ?></small>
                                <span class="pill <?= $st ?>" style="text-align:center"><?= e($status) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            </div>
            <div class="row c3">
                <section class="panel">
                    <?= ph('pie', 'Hiệu suất theo thương hiệu', data_tag(false)) ?>
                    <div class="donut-wrap">
                        <?= chart_donut([['Q.P Cosmétique', 56, '#2f80ff'], ['ALAN Farm', 38, '#46d35a'], ['Khác', 6, '#b9c2d6']], '82,4 tỷ', 'Doanh thu (+32%)', 130) ?>
                        <ul class="legend" style="min-width:140px">
                            <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Q.P Cosmétique</span><b>56%</b></li>
                            <li><i style="background:#46d35a;color:#46d35a"></i><span>ALAN Farm</span><b>38%</b></li>
                            <li><i style="background:#b9c2d6;color:#b9c2d6"></i><span>Khác</span><b>6%</b></li>
                        </ul>
                    </div>
                </section>
                <section class="panel">
                    <?= ph('trophy', 'Top 5 sản phẩm bán chạy', data_tag(false)) ?>
                    <div class="hbars">
                        <?php foreach ([['Q.P Bông tẩy trang', 34.2], ['ALAN Farm Granola nhiệt đới', 12.8], ['Q.P Nước tẩy trang', 8.6], ['ALAN Farm Thanh chuối & gạo lứt', 6.1], ['Q.P Toner cấp ẩm', 4.7]] as $i => [$n, $v]): ?>
                            <div><span class="muted"><?= $i + 1 ?>.</span><span><p><?= e($n) ?></p><?= bar($v / 34.2 * 100, 'gold') ?></span><b><?= num($v, 1) ?> tỷ</b></div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <section class="panel">
                    <?= ph('flag', 'Trạng thái phát triển sản phẩm', data_tag(false)) ?>
                    <div class="donut-wrap">
                        <?= chart_donut([['Đang kinh doanh', 32, '#46d35a'], ['Đang phát triển', 6, '#2f80ff'], ['Chuẩn bị ra mắt', 4, '#f2c351'], ['Đã ngưng', 2, '#b9c2d6']], '44', 'sản phẩm', 120) ?>
                        <ul class="legend" style="min-width:140px;gap:8px">
                            <li><i style="background:#46d35a;color:#46d35a"></i><span>Đang kinh doanh</span><b>32</b></li>
                            <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Đang phát triển</span><b>6</b></li>
                            <li><i style="background:#f2c351;color:#f2c351"></i><span>Chuẩn bị ra mắt</span><b>4</b></li>
                            <li><i style="background:#b9c2d6;color:#b9c2d6"></i><span>Đã ngưng</span><b>2</b></li>
                        </ul>
                    </div>
                </section>
            </div>
            <?php endif; ?>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Thương hiệu', 'Em có thể hỗ trợ anh phân tích hiệu quả từng sản phẩm, đề xuất SKU mới theo xu hướng, dự báo nhu cầu & tồn kho, lên kế hoạch ra mắt sản phẩm.', [
                ['chart', 'Phân tích sản phẩm'],
                ['bulb', 'Đề xuất sản phẩm mới'],
                ['package', 'Kiểm tra tồn kho'],
                ['flag', 'Kế hoạch ra mắt'],
            ]) ?>
        </div>
    </div>
</div>

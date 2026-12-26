<?php
/** @var array $user @var array $info */
$sku = Metrics::skuCount();
$tab = (string) ($_GET['tab'] ?? 'tong-quan');
$tabs = ['tong-quan' => ['Tổng quan', 'apps'], 'thuong-hieu' => ['Thương hiệu', 'crown'], 'sku' => ['Danh mục sản phẩm (SKU)', 'package'],
    'phat-trien' => ['Phát triển sản phẩm', 'flag'], 'vong-doi' => ['Vòng đời sản phẩm', 'activity'], 'xu-huong' => ['Nghiên cứu & Xu hướng', 'search']];
if (!isset($tabs[$tab])) { $tab = 'tong-quan'; }
$B = $info['brand'] ?? null;   // null = chưa nối được cơ sở dữ liệu
$add = url('ql', ['e' => 'products', 'new' => 1, 'back' => $_SERVER['REQUEST_URI'] ?? '']);
$list = static fn (array $q = []) => url('ql', ['e' => 'products'] + $q);
$brandInfo = [
    'Q.P Cosmétique' => ['Mỹ phẩm & chăm sóc da', 'img/qp-cosmetique.png', 'img/art/th-qp.jpg'],
    'ALAN Farm' => ['Thực phẩm dinh dưỡng', 'img/alan-farm.png', 'img/art/th-farm.jpg'],
    'KING ALAN Group' => ['Sản phẩm mang thương hiệu tập đoàn', 'img/ka-mark-light.png', null],
    'KINGALAN Home' => ['Điện gia dụng thông minh', null, null],
    'Vua Mực' => ['Hải sản & đặc sản Phú Quốc', null, null],
];
$brandPill = static function (array $b): string {
    if ($b['selling'] > 0) { return '<span class="pill green">' . num($b['selling']) . ' SP đang bán</span>'; }
    if ($b['dev'] > 0) { return '<span class="pill gold">' . num($b['dev']) . ' SP đang phát triển</span>'; }
    return '<span class="pill">Chưa có sản phẩm</span>';
};
$prodRow = static fn (array $p, string $right) => '<a class="brand-row" href="' . e(url('ql', ['e' => 'products', 'id' => $p['id']])) . '"><span class="logo">' . icon('package') . '</span><span><b>'
    . e($p['name']) . '</b><small>' . e(trim(($p['sku'] ?? '') . ' · ' . ($p['brand'] ?: 'Chưa gán thương hiệu'), ' ·')) . '</small></span>' . $right . '</a>';
// Banner thương hiệu dựng bằng ảnh sản phẩm thật (không dùng ảnh minh hoạ AI). $n = số ảnh tối đa.
$showcase = static function (string $name, int $n, string $cls = '') use ($B, $brandInfo): string {
    $bi = $brandInfo[$name] ?? ['', null, null];
    $items = array_slice($B['show'][$name] ?? [], 0, $n);
    $h = '<div class="bshow ' . e($cls) . '">';
    $h .= '<div class="bshow-id">' . ($bi[1] ? '<img class="bshow-logo" src="' . e(asset($bi[1])) . '" alt="' . e($name) . '">' : '') . '<b>' . e($name) . '</b><small>' . e($bi[0]) . '</small></div>';
    $h .= '<div class="bshow-items">';
    foreach ($items as $it) {
        $h .= '<a class="bshow-item" href="' . e(url('ql', ['e' => 'products', 'id' => $it['id']])) . '" title="' . e($it['name']) . '"><img loading="lazy" decoding="async" src="' . e($it['src']) . '" alt="' . e($it['name']) . '"></a>';
    }
    if (!$items) {
        $h .= '<span class="bshow-empty">Chưa có ảnh sản phẩm thật. Vào Sản phẩm / SKU tải ảnh lên.</span>';
    }
    return $h . '</div></div>';
};
$statusColors = ['Đang bán' => '#46d35a', 'Đang phát triển' => '#2f80ff', 'Chuẩn bị ra mắt' => '#f2c351', 'Ngừng' => '#b9c2d6'];
?>
<div class="dash">
    <div class="row top-th">
        <section class="hero" style="flex-direction:column;min-height:0">
            <div class="hero-text" style="max-width:none;padding:16px 22px 10px">
                <span class="hero-ico"><?= icon('package') ?></span>
                <div><h1>Thương hiệu &amp; Sản phẩm</h1><p>Quản lý danh mục thương hiệu · Phát triển sản phẩm · Hiệu quả kinh doanh</p></div>
            </div>
            <?php if ($B === null): ?>
                <img src="<?= e(asset('img/art/th-hero.jpg')) ?>" alt="Q.P Cosmétique, KINGALAN Group, ALAN Farm" style="width:100%;flex:1;min-height:0;object-fit:cover;display:block">
            <?php else: ?>
                <div class="th-stage">
                    <?= $showcase('Q.P Cosmétique', 4, 'qp') ?>
                    <div class="th-core"><img src="<?= e(asset('img/kingalan-group-light.png')) ?>" alt="KINGALAN Group"><span>CHANGE OR BE REPLACED.</span></div>
                    <?= $showcase('ALAN Farm', 4, 'farm') ?>
                </div>
            <?php endif; ?>
        </section>
        <div class="dash-col">
            <?php if ($B === null): ?>
                <section class="panel" style="flex:1;text-align:center;padding:40px">
                    <?= icon('database', 'ico gold') ?>
                    <h2 style="margin:10px 0 6px">Chưa nối được cơ sở dữ liệu</h2>
                    <p class="muted">Trang này chỉ hiện số liệu thật từ danh mục sản phẩm. Khi MySQL hoạt động, số liệu sẽ tự hiện.</p>
                </section>
            <?php else: $s = $B['by_status']; ?>
            <div class="row c4">
                <a class="kpi" href="<?= e($list()) ?>" style="flex-direction:column;align-items:flex-start;gap:4px"><small class="muted"><?= icon('package', 'ico sm gold') ?> Tổng sản phẩm</small><strong style="font-size:28px"><?= num($B['count']) ?></strong><?= $sku !== null ? '<em style="font-style:normal;color:var(--gold-2);font-size:12.5px">' . num($sku) . ' SKU trên sàn</em>' : '' ?></a>
                <a class="kpi" href="<?= e($list(['status' => 'Đang bán'])) ?>" style="flex-direction:column;align-items:flex-start;gap:4px"><small class="muted"><?= icon('cube', 'ico sm gold') ?> Đang kinh doanh</small><strong style="font-size:28px"><?= num($s['Đang bán'] ?? 0) ?></strong></a>
                <a class="kpi" href="<?= e(url('thuong-hieu', ['tab' => 'phat-trien'])) ?>" style="flex-direction:column;align-items:flex-start;gap:4px"><small class="muted"><?= icon('flag', 'ico sm gold') ?> Đang phát triển</small><strong style="font-size:28px"><?= num($s['Đang phát triển'] ?? 0) ?></strong></a>
                <a class="kpi" href="<?= e(url('thuong-hieu', ['tab' => 'phat-trien'])) ?>" style="flex-direction:column;align-items:flex-start;gap:4px"><small class="muted"><?= icon('sparkles', 'ico sm gold') ?> Chuẩn bị ra mắt</small><strong style="font-size:28px"><?= num($B['launch_soon']) ?></strong><?= $B['next_launch'] ? '<em style="font-style:normal;color:var(--gold-2);font-size:12.5px">gần nhất ' . e(date('d/m/Y', strtotime($B['next_launch']))) . '</em>' : '' ?></a>
            </div>
            <?php
            // Xếp hạng toàn bộ SKU theo doanh số thật: TikTok Shop + Shopee + đơn tay, lọc kỳ / thương hiệu / kênh
            $today = date('Y-m-d');
            $kps = ['7d' => ['7 ngày', date('Y-m-d', strtotime('-6 day'))], '30d' => ['30 ngày', date('Y-m-d', strtotime('-29 day'))],
                'thang' => ['Tháng này', date('Y-m-01')], 'thangtruoc' => ['Tháng trước', date('Y-m-01', strtotime('first day of last month'))],
                '90d' => ['90 ngày', date('Y-m-d', strtotime('-89 day'))], '12m' => ['12 tháng', date('Y-m-d', strtotime('-364 day'))]];
            $kp = (string) ($_GET['kp'] ?? '30d');
            if (!isset($kps[$kp])) { $kp = '30d'; }
            $kFrom = $kps[$kp][1];
            $kTo = $kp === 'thangtruoc' ? date('Y-m-t', strtotime('first day of last month')) : $today;
            $kb = (string) ($_GET['kb'] ?? '');
            $ks = ($_GET['ks'] ?? '') === 'sl' ? 'sl' : 'dt';
            $rk = Metrics::productRanking($kFrom, $kTo, $kb);
            $rows = $rk['rows'];
            $kqs = trim((string) ($_GET['kq'] ?? ''));
            if ($ks === 'sl') { usort($rows, static fn ($a, $b) => [$b['qty'], $b['rev']] <=> [$a['qty'], $a['rev']]); }
            foreach ($rows as $i => $r) { $rows[$i]['rank'] = $r['qty'] > 0 ? $i + 1 : null; }
            if ($kqs !== '') {
                $needle = mb_strtolower($kqs);
                $rows = array_values(array_filter($rows, static fn ($r) => str_contains(mb_strtolower($r['sku'] . ' ' . $r['name'] . ' ' . $r['model']), $needle)));
            }
            $kq = static fn (array $o) => url('thuong-hieu', array_filter($o + ['tab' => $tab !== 'tong-quan' ? $tab : null, 'kp' => $kp, 'kb' => $kb, 'ks' => $ks !== 'dt' ? $ks : null, 'kq' => $kqs], static fn ($v) => $v !== null && $v !== '')) . '#xep-hang-sku';
            $maxV = max(1, $ks === 'sl' ? (int) max(array_column($rows, 'qty') ?: [0]) : (float) max(array_column($rows, 'rev') ?: [0]));
            $chShort = ['TikTok Shop' => ['TikTok', 'tt'], 'Shopee' => ['Shopee', 'sp'], 'Đơn tay' => ['Đơn tay', 'of']];
            ?>
            <section class="panel sku-rank" id="xep-hang-sku" style="flex:1">
                <?= ph('trending', 'Xếp hạng SKU bán chạy', data_tag(true), date('d/m', strtotime($kFrom)) . '–' . date('d/m/Y', strtotime($kTo))) ?>
                <div class="skr-filters">
                    <?php foreach ($kps as $k => [$label]): ?><a class="pchip<?= $k === $kp ? ' on' : '' ?>" href="<?= e($kq(['kp' => $k])) ?>"><?= e($label) ?></a><?php endforeach; ?>
                </div>
                <form class="skr-form" method="get" action="/#xep-hang-sku">
                    <input type="hidden" name="p" value="thuong-hieu"><input type="hidden" name="kp" value="<?= e($kp) ?>"><?php if ($tab !== 'tong-quan'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
                    <label class="skr-search"><?= icon('search', 'ico sm') ?><input type="search" name="kq" value="<?= e($kqs) ?>" placeholder="Tìm SKU, tên sản phẩm..."></label>
                    <select name="kb" onchange="this.form.submit()" aria-label="Thương hiệu"><option value="">Tất cả thương hiệu</option>
                        <?php foreach (array_keys($B['by_brand']) as $bn): if (($B['by_brand'][$bn]['total'] ?? 0) === 0) { continue; } ?><option value="<?= e($bn) ?>" <?= $kb === $bn ? 'selected' : '' ?>><?= e($bn) ?></option><?php endforeach; ?></select>
                    <select name="ks" onchange="this.form.submit()" aria-label="Xếp theo"><option value="dt">Xếp theo doanh thu</option><option value="sl" <?= $ks === 'sl' ? 'selected' : '' ?>>Xếp theo số lượng</option></select>
                </form>
                <div class="skr-sum">
                    <span title="TikTok Shop + Shopee + đơn tay, không tính đơn huỷ / chưa thanh toán"><small>Doanh thu (TikTok + Shopee + đơn tay)</small><b><?= e(money_short($rk['rev'])) ?></b></span>
                    <span><small>Số lượng bán</small><b><?= num($rk['qty']) ?></b></span>
                    <span><small>SKU có bán</small><b><?= num($rk['sold']) ?><em> / <?= num(count($rows)) ?></em></b></span>
                </div>
                <?php if ($rows): ?>
                <div class="skr-list">
                    <div class="skr-row skr-h"><span>#</span><span></span><span>SKU / sản phẩm</span><span class="num">SL</span><span class="num">Doanh thu</span></div>
                    <?php foreach ($rows as $i => $r): $v = $ks === 'sl' ? $r['qty'] : $r['rev']; $idle = $r['qty'] <= 0; ?>
                        <?php $href = $r['pid'] !== null ? url('ql', ['e' => 'products', 'id' => $r['pid']]) : url('ql', ['e' => 'products', 'q' => $r['sku']]); ?>
                        <a class="skr-row<?= $idle ? ' idle' : '' ?><?= ($r['rank'] ?? 99) <= 3 ? ' top' : '' ?>" href="<?= e($href) ?>" title="<?= e($r['name']) ?>">
                            <span class="skr-rank"><?= $r['rank'] ?? '–' ?></span>
                            <span class="skr-img"><?= $r['img'] !== '' ? '<img loading="lazy" decoding="async" src="' . e($r['img']) . '" alt="">' : icon('package') ?></span>
                            <span class="skr-name"><b><?= e($r['name'] !== '' ? $r['name'] : '(không tên)') ?><?= $r['model'] !== '' ? ' · ' . e($r['model']) : '' ?></b>
                                <small><?= e($r['sku'] !== '' ? $r['sku'] : 'chưa có mã SKU') ?><?php foreach ($r['channels'] as $ch => $cv): [$cl, $cc] = $chShort[$ch] ?? [$ch, 'of']; ?><i class="skr-ch <?= $cc ?>"><?= e($cl) ?></i><?php endforeach; ?><?= $r['brand'] !== '' ? ' · ' . e($r['brand']) : ($r['pid'] === null ? ' · chưa có trong danh mục' : '') ?></small>
                                <i class="skr-bar"><i style="width:<?= round($v / $maxV * 100, 1) ?>%"></i></i></span>
                            <span class="num"><?= num($r['qty']) ?></span>
                            <span class="num"><b><?= $idle ? '<span class="muted">0</span>' : e(money_short($r['rev'])) ?></b><?php if (!$idle && $rk['rev'] > 0): ?><small><?= num($r['rev'] / $rk['rev'] * 100, 1) ?>%</small><?php endif; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                    <p class="muted" style="padding:30px 0;text-align:center">Chưa có SKU nào<?= $kb !== '' ? ' của ' . e($kb) : '' ?><?= $kqs !== '' ? ' khớp “' . e($kqs) . '”' : '' ?> trong kỳ này. <a class="gold" href="<?= e(url('ql', ['e' => 'products', 'new' => 1])) ?>">Thêm sản phẩm</a></p>
                <?php endif; ?>
            </section>
            <?php endif; ?>
        </div>
    </div>

    <nav class="tabs" style="align-self:flex-start;flex-wrap:wrap">
        <?php foreach ($tabs as $k => [$label, $ic]): ?>
            <a class="<?= $k === $tab ? 'on' : '' ?>" href="<?= e(url('thuong-hieu', ['tab' => $k])) ?>"><?= e($label) ?></a>
            <?php if ($k === 'sku'): ?><a href="<?= e(url('san-pham-san')) ?>">Quản lý sản phẩm trên sàn</a><?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <div class="dash-grid">
        <div class="dash-col">
            <div style="display:flex;gap:10px;flex-wrap:wrap">
                <a class="btn-gold" href="<?= e($add) ?>"><?= icon('plus', 'ico sm') ?>Thêm sản phẩm</a>
                <a class="btn-gold" href="<?= e(url('san-pham-san')) ?>"><?= icon('store', 'ico sm') ?>Quản lý sản phẩm trên sàn</a>
                <a class="btn-ghost" href="<?= e($list()) ?>"><?= icon('package', 'ico sm') ?>Danh sách sản phẩm (tìm, lọc)</a>
                <a class="btn-ghost" href="<?= e(url('ql', ['e' => 'stock_moves', 'new' => 1])) ?>"><?= icon('download', 'ico sm') ?>Nhập / xuất kho</a>
            </div>
            <?php if ($B !== null): ?>

            <?php if ($tab === 'thuong-hieu'): ?>
                <div class="row c2">
                    <?php foreach ($B['by_brand'] as $name => $b): $bi = $brandInfo[$name] ?? ['', null, null]; ?>
                        <section class="panel">
                            <?= ph('crown', $name, $brandPill($b)) ?>
                            <?php if ($bi[1] || !empty($B['show'][$name])): ?><?= $showcase($name, 6, 'wide ' . ($name === 'ALAN Farm' ? 'farm' : ($name === 'Q.P Cosmétique' ? 'qp' : 'ka'))) ?><?php endif; ?>
                            <p class="muted"><?= e($bi[0]) ?></p>
                            <div class="row c3" style="gap:8px">
                                <div><small class="muted">Sản phẩm</small><br><b><?= num($b['total']) ?></b></div>
                                <div><small class="muted">Tồn kho</small><br><b><?= num($b['stock']) ?></b></div>
                                <div><small class="muted">Doanh thu 12 tháng</small><br><b><?= money_short($b['revenue']) ?></b></div>
                            </div>
                            <p style="margin:10px 0 0"><a class="gold" href="<?= e($list(['brand' => $name])) ?>">Xem sản phẩm <?= icon('arrow-right', 'ico xs') ?></a></p>
                        </section>
                    <?php endforeach; ?>
                </div>

            <?php elseif ($tab === 'sku'): ?>
                <?php $tt = (string) ($_GET['tt'] ?? 'Đang bán'); $bs = $B['by_status'] ?? []; ?>
                <div style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 12px">
                    <?php foreach ($bs + ['all' => array_sum($bs)] as $st => $n): $on = $tt === $st || ($st === 'all' && !isset($bs[$tt])); ?>
                        <a class="pchip<?= $on ? ' on' : '' ?>" href="<?= e(url('thuong-hieu', ['tab' => 'sku', 'tt' => $st])) ?>" style="<?= $on ? 'border-color:var(--gold-2);color:var(--gold-2)' : '' ?>"><i></i><?= e($st === 'all' ? 'Tất cả' : $st) ?> <b><?= num($n) ?></b></a>
                    <?php endforeach; ?>
                </div>
                <?= table_panel($info['sku_table'], 'package') ?>
                <?php if ($sku !== null): ?><p class="muted">SKU đang bán trên TikTok Shop / Shopee: <?= num($sku) ?> · <a class="gold" href="<?= e(url('tmdt')) ?>">Mở Thương mại điện tử</a></p><?php endif; ?>

            <?php elseif ($tab === 'phat-trien'): ?>
                <section class="panel">
                    <?= ph('flag', 'Sản phẩm đang phát triển & chuẩn bị ra mắt', data_tag(true)) ?>
                    <?php foreach ($B['dev'] as $p): ?>
                        <?= $prodRow($p, '<span class="pill ' . ($p['status'] === 'Chuẩn bị ra mắt' ? 'gold' : 'blue') . '">' . e($p['status']) . ($p['launch_date'] ? ' · ' . e(date('d/m/Y', strtotime($p['launch_date']))) : '') . '</span>') ?>
                    <?php endforeach; ?>
                    <?php if (!$B['dev']): ?><p class="muted">Chưa có sản phẩm nào ở trạng thái "Đang phát triển" hoặc "Chuẩn bị ra mắt". Khi thêm sản phẩm mới, chọn trạng thái này và ngày ra mắt dự kiến.</p><?php endif; ?>
                    <p style="margin:10px 0 0"><a class="gold" href="<?= e(url('ql', ['e' => 'products', 'new' => 1, 'status' => 'Đang phát triển'])) ?>"><?= icon('plus', 'ico xs') ?> Thêm sản phẩm đang phát triển</a></p>
                </section>

            <?php elseif ($tab === 'vong-doi'): ?>
                <div class="row c2">
                    <?= donut_panel('pie', 'Sản phẩm theo giai đoạn', array_map(null, array_keys($s), array_values($s)), num($B['count']), 'sản phẩm') ?>
                    <section class="panel">
                        <?= ph('activity', 'Sản phẩm đã ngừng', data_tag(true)) ?>
                        <?php foreach ($B['stopped'] as $p): ?><?= $prodRow($p, '<span class="pill">Ngừng</span>') ?><?php endforeach; ?>
                        <?php if (!$B['stopped']): ?><p class="muted">Chưa có sản phẩm nào ngừng kinh doanh.</p><?php endif; ?>
                    </section>
                </div>

            <?php elseif ($tab === 'xu-huong'): ?>
                <section class="panel" style="text-align:center;padding:34px">
                    <?= icon('search', 'ico gold') ?>
                    <h2 style="margin:10px 0 6px">Nghiên cứu &amp; Xu hướng</h2>
                    <p class="muted">Hệ thống chưa nối nguồn dữ liệu xu hướng thị trường bên ngoài. Anh ghi ý tưởng sản phẩm mới vào Ý tưởng CEO để KA AI phân tích và lập kế hoạch, hoặc lưu tài liệu nghiên cứu vào Kho tri thức.</p>
                    <div class="row" style="gap:10px;justify-content:center;flex-wrap:wrap">
                        <a class="btn-gold" href="<?= e(url('y-tuong')) ?>"><?= icon('bulb', 'ico sm') ?>Ý tưởng CEO</a>
                        <a class="btn-ghost" href="<?= e(url('ql', ['e' => 'docs'])) ?>"><?= icon('book', 'ico sm') ?>Kho tri thức</a>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($tab === 'tong-quan'): ?>
            <div class="row c2">
                <section class="panel">
                    <?= ph('crown', 'Danh mục thương hiệu', data_tag(true)) ?>
                    <?php foreach ($B['by_brand'] as $name => $b): $bi = $brandInfo[$name] ?? ['', null, null]; ?>
                        <a class="brand-row" href="<?= e($list(['brand' => $name])) ?>">
                            <?php if ($bi[1]): ?><img src="<?= e(asset($bi[1])) ?>" alt=""><?php else: ?><span class="logo"><?= icon('crown') ?></span><?php endif; ?>
                            <span><b><?= e($name) ?></b><small><?= e($bi[0]) ?></small></span><?= $brandPill($b) ?>
                        </a>
                    <?php endforeach; ?>
                </section>
                <section class="panel">
                    <?= ph('trophy', 'Top 5 sản phẩm theo doanh thu', data_tag(true), '(12 tháng, đơn đại lý/sỉ)') ?>
                    <?php if ($B['top']): $max = $B['top'][0]['revenue']; ?>
                        <div class="hbars">
                            <?php foreach ($B['top'] as $i => $p): ?>
                                <div><span class="muted"><?= $i + 1 ?>.</span><span><p><?= e($p['name']) ?> <small class="muted">· <?= num($p['qty']) ?> sp</small></p><?= bar($p['revenue'] / $max * 100, 'gold') ?></span><b><?= money_short($p['revenue']) ?></b></div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="muted">Chưa có đơn hàng nào có dòng sản phẩm. Khi tạo đơn ở Kinh doanh, chọn sản phẩm trong đơn thì bảng xếp hạng tự hiện.</p>
                    <?php endif; ?>
                </section>
            </div>
            <div class="row c2">
                <?= donut_panel('pie', 'Doanh thu theo thương hiệu (12 tháng)', array_map(static fn ($n, $b) => [$n, $b['revenue']], array_keys($B['by_brand']), array_values($B['by_brand'])),
                    money_short(array_sum(array_column($B['by_brand'], 'revenue'))), 'doanh thu') ?>
                <section class="panel">
                    <?= ph('flag', 'Trạng thái sản phẩm', data_tag(true)) ?>
                    <div class="donut-wrap">
                        <?php $seg = []; foreach ($s as $k => $v) { if ($v) { $seg[] = [$k, $v, $statusColors[$k] ?? '#b9c2d6']; } } ?>
                        <?= chart_donut($seg ?: [['Chưa có', 1, '#3a4a6b']], num($B['count']), 'sản phẩm', 120) ?>
                        <ul class="legend" style="min-width:140px;gap:8px">
                            <?php foreach ($s as $k => $v): ?>
                                <li><i style="background:<?= $statusColors[$k] ?? '#b9c2d6' ?>;color:<?= $statusColors[$k] ?? '#b9c2d6' ?>"></i><span><?= e($k) ?></span><b><?= num($v) ?></b></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </section>
            </div>
            <?php endif; ?>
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

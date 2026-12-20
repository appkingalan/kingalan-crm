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
$real = !empty($info['real']);
if ($real) {
    // Kinh doanh Offline: số liệu từ đơn sỉ nhập tay (NPP, chuỗi, đại lý). Đơn TikTok Shop / Shopee nằm ở Thương mại điện tử.
    $since = date('Y-m-d', strtotime('-29 day'));
    $off = array_fill_keys(array_map(static fn ($i) => date('Y-m-d', strtotime("-$i day")), range(29, 0)), 0.0);
    $offN = 0;
    foreach (Records::query("SELECT order_date d, SUM(total) v, COUNT(*) n FROM ka_orders WHERE order_date >= ? AND status <> 'Đã huỷ' GROUP BY order_date", [$since]) as $r) {
        if (isset($off[$r['d']])) { $off[$r['d']] = (float) $r['v']; }
        $offN += (int) $r['n'];
    }
    $labels = array_map(static fn ($k) => date('d/m', strtotime($k)), array_keys($off));
    $values = array_values($off);
    $off30 = array_sum($values);
    $offToday = (float) end($values);
    $chains = (int) Records::scalar("SELECT COUNT(*) FROM ka_customers WHERE kind = 'Siêu thị / Chuỗi' AND status = 'Đang hoạt động'");
    $npp = (int) Records::scalar("SELECT COUNT(*) FROM ka_customers WHERE kind = 'Nhà phân phối' AND status = 'Đang hoạt động'");
    $kd = Live::salesNumbers();
    $newCust = (int) Records::scalar('SELECT COUNT(*) FROM ka_customers WHERE created_at >= ?', [date('Y-m-01')]);
    $stages = [];
    foreach (['Tiếp cận', 'Gửi báo giá', 'Đàm phán', 'Chốt hợp đồng'] as $st) {
        $stages[$st] = (int) Records::scalar('SELECT COUNT(*) FROM ka_deals WHERE stage = ? AND updated_at >= ?', [$st, $since]);
    }
    $topCust = Records::query("SELECT c.id, c.name, SUM(o.total) v FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id WHERE o.order_date >= ? AND o.status <> 'Đã huỷ' GROUP BY c.id, c.name ORDER BY v DESC LIMIT 5", [$since]);
    $brandOf = array_column(Records::query('SELECT id, brand FROM ka_products'), 'brand', 'id');
    $byBrand = ['Q.P Cosmétique' => 0.0, 'ALAN Farm' => 0.0];
    foreach (Records::query("SELECT items FROM ka_orders WHERE order_date >= ? AND status <> 'Đã huỷ'", [$since]) as $o) {
        foreach (json_decode((string) $o['items'], true) ?: [] as $it) {
            $b = $brandOf[$it['product_id']] ?? 'Khác';
            $byBrand[$b] = ($byBrand[$b] ?? 0) + $it['qty'] * $it['price'];
        }
    }
    $brandTotal = array_sum($byBrand) ?: 1;
    $provinces = (int) Records::scalar("SELECT COUNT(DISTINCT province) FROM ka_customers WHERE kind IN ('Đại lý','Nhà phân phối') AND province IS NOT NULL");
}
$fmtMoney = static fn ($v) => $v >= 1e9 ? num($v / 1e9, 1) . ' Tỷ' : ($v >= 1e6 ? num($v / 1e6, fmod($v / 1e6, 1) ? 1 : 0) . ' Tr' : num($v));
?>
<div class="dash">
    <?= hero('trending', 'Kinh doanh Offline', 'Nhà phân phối • Chuỗi siêu thị / bán lẻ • Đại lý', ['kd-team.jpg', 'kd-logo.jpg']) ?>

    <div class="row c4">
        <?php if ($real): ?>
            <?= kpi('coins', 'Doanh số offline 30 ngày', vnd($off30), '', 'hôm nay: ' . vnd($offToday), true, url('ql', ['e' => 'orders'])) ?>
            <?= kpi('package', 'Đơn sỉ 30 ngày', num($offN) . ' đơn', '', 'tháng này: ' . num($kd['orders']) . ' đơn', true, url('ql', ['e' => 'orders'])) ?>
        <?php elseif ($m['has']): ?>
            <?= kpi('coins', 'Doanh thu hôm nay (TMĐT)', vnd($m['revenue_today']), $d !== null ? num(abs($d), 1) . '%' : '', $d !== null ? 'so với hôm qua' : 'TikTok Shop + Shopee', $d === null || $d >= 0, url('tmdt')) ?>
            <?= kpi('package', 'Đơn hàng hôm nay', num($m['orders_today']) . ' đơn', '', '30 ngày: ' . num($m['orders_30d']) . ' đơn', true, url('tmdt')) ?>
        <?php else: ?>
            <?= kpi('coins', 'Doanh thu hôm nay', '109.860.000 đ', '12,8%', 'so với hôm qua') ?>
            <?= kpi('package', 'Đơn hàng', '1.742 đơn', '15,3%') ?>
        <?php endif; ?>
        <?php if ($real): ?>
            <?= kpi('store', 'Nhà phân phối đang hoạt động', num($npp) . ' NPP', '', 'đại lý: ' . num($kd['agents'] - $npp), true, url('ql', ['e' => 'customers', 'kind' => 'Nhà phân phối'])) ?>
            <?= kpi('users', 'Chuỗi siêu thị / bán lẻ', num($chains) . ' chuỗi', '', 'khách mới tháng này: ' . num($newCust), true, url('ql', ['e' => 'customers', 'kind' => 'Siêu thị / Chuỗi'])) ?>
        <?php else: ?>
            <?= kpi('users', 'Khách hàng mới', '856 khách', '18,6%') ?>
            <?= kpi('store', 'Nhà phân phối / Đại lý', '128 đối tác', '+6', 'mới trong tháng') ?>
        <?php endif; ?>
    </div>

    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c21">
                <section class="panel">
                    <?= ph('chart', $real ? 'Doanh số đơn sỉ theo ngày' : 'Doanh số theo thời gian', data_tag($real || $m['has'], $real ? 'Dữ liệu thật' : 'Dữ liệu thật TMĐT'), '(30 ngày)') ?>
                    <?= chart_line($labels, $values, ['fmt' => $fmtMoney, 'height' => 250]) ?>
                    <p class="muted" style="margin:6px 0 0;font-size:12.5px">Ngày gần nhất: <b class="gold"><?= e(vnd(end($values))) ?></b></p>
                </section>
                <section class="panel">
                    <?php if ($real): $top = max(1, max($stages)); ?>
                        <?= ph('filter', 'Phễu cơ hội bán hàng', data_tag(true), '(30 ngày)') ?>
                        <div class="funnel">
                            <?php $i = 0; foreach ($stages as $st => $n): $i++; ?>
                                <div class="f<?= $i ?>"><span><b><?= num($n) ?></b><?= e($st) ?></span><em><?= num(100 * $n / $top) ?>%</em></div>
                            <?php endforeach; ?>
                    <?php else: ?>
                    <?= ph('filter', 'Phễu bán hàng', data_tag(false), '(30 ngày)') ?>
                    <div class="funnel">
                        <div class="f1"><span><b>45.000</b>Lượt truy cập</span><em>100%</em></div>
                        <div class="f2"><span><b>12.600</b>Thêm vào giỏ</span><em>28,0%</em></div>
                        <div class="f3"><span><b>5.820</b>Thanh toán</span><em>12,9%</em></div>
                        <div class="f4"><span><b>1.742</b>Đơn hàng</span><em>3,9%</em></div>
                    <?php endif; ?>
                    </div>
                </section>
            </div>
            <div class="row c2">
                <section class="panel">
                    <?php if ($real): ?>
                        <?= ph('chart', 'Hiệu suất theo thương hiệu', data_tag(true), '(đơn đại lý/sỉ 30 ngày)') ?>
                        <?php foreach (['Q.P Cosmétique' => 'qp-cosmetique.png', 'ALAN Farm' => 'alan-farm.png'] as $bn => $logo): ?>
                            <div class="brand-card"><img src="<?= e(asset('img/' . $logo)) ?>" alt="<?= e($bn) ?>" style="background:#fff;border-radius:8px"><div><small>Doanh thu</small><strong><?= e(vnd($byBrand[$bn])) ?></strong></div><?= ring(100 * $byBrand[$bn] / $brandTotal, '#f2c351', 68, 'Tỷ trọng') ?></div>
                        <?php endforeach; ?>
                    <?php else: ?>
                    <?= ph('chart', 'Hiệu suất theo thương hiệu', data_tag(false)) ?>
                    <div class="brand-card"><img src="<?= e(asset('img/qp-cosmetique.png')) ?>" alt="Q.P Cosmétique" style="background:#fff;border-radius:8px"><div><small>Doanh thu</small><strong>1.420.000.000 đ</strong><br><em>▲ +24,3%</em></div><?= ring(65, '#f2c351', 68, 'Tỷ trọng') ?></div>
                    <div class="brand-card"><img src="<?= e(asset('img/alan-farm.png')) ?>" alt="ALAN Farm" style="background:#fff;border-radius:8px"><div><small>Doanh thu</small><strong>766.000.000 đ</strong><br><em>▲ +16,7%</em></div><?= ring(35, '#f2c351', 68, 'Tỷ trọng') ?></div>
                    <?php endif; ?>
                </section>
                <section class="panel">
                    <?php if ($real): ?>
                        <?= ph('users', 'Top khách hàng doanh số', data_tag(true)) ?>
                        <div class="tbl-wrap"><table class="tbl rec-tbl">
                            <thead><tr><th>#</th><th>Khách hàng / Đối tác</th><th class="num">Doanh số (30 ngày)</th></tr></thead>
                            <tbody>
                            <?php foreach ($topCust as $i => $c): ?>
                                <tr data-href="<?= e(url('ql', ['e' => 'customers', 'id' => $c['id']])) ?>"><td><span class="rank r<?= $i + 1 ?>"><?= $i + 1 ?></span></td><td><?= e($c['name']) ?></td><td class="num"><?= e(vnd((float) $c['v'])) ?></td></tr>
                            <?php endforeach; ?>
                            <?php if (!$topCust): ?><tr><td colspan="3" class="muted" style="text-align:center">Chưa có đơn hàng 30 ngày qua. <a class="gold" href="<?= e(url('ql', ['e' => 'orders', 'new' => 1])) ?>">Tạo đơn</a></td></tr><?php endif; ?>
                            </tbody>
                        </table></div>
                    <?php else: ?>
                    <?= ph('users', 'Top khách hàng doanh số', data_tag(false)) ?>
                    <table class="tbl">
                        <thead><tr><th>#</th><th>Khách hàng / Đối tác</th><th class="num">Doanh số (30 ngày)</th><th class="num">Tăng trưởng</th></tr></thead>
                        <tbody>
                        <?php foreach ([['NPP Miền Nam Thành Phát', 286e6, 32.1], ['Đại lý Hà Nội Thịnh An', 198e6, 27.8], ['Siêu thị Sỉ Việt', 172e6, 18.6], ['NPP Miền Trung An Khang', 156e6, 15.4], ['Đại lý Hải Phòng Phúc Lợi', 118e6, 12.9]] as $i => [$n, $v, $g]): ?>
                            <tr><td><span class="rank r<?= $i + 1 ?>"><?= $i + 1 ?></span></td><td><?= e($n) ?></td><td class="num"><?= e(vnd($v)) ?></td><td class="num up">▲ +<?= num($g, 1) ?>%</td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </section>
            </div>
            <div class="row c2">
                <section class="panel">
                    <?= ph('pin', 'Bản đồ phân phối', data_tag($real)) ?>
                    <div class="map-card">
                        <img src="<?= e(asset('img/art/kd-map.jpg')) ?>" alt="Bản đồ Việt Nam">
                        <div class="map-stats">
                            <div><?= icon('store') ?><span><b><?= $real ? num($kd['agents']) : '128' ?></b><small>Nhà phân phối / Đại lý</small></span></div>
                            <div><?= icon('pin') ?><span><b><?= $real ? num($provinces) : '63' ?>/63</b><small>Tỉnh thành đã phủ</small></span></div>
                            <div><?= icon('target') ?><span><b>+<?= $real ? num($kd['agentsNew']) : '6' ?></b><small>Đối tác mới (tháng)</small></span></div>
                        </div>
                    </div>
                </section>
                <section class="panel">
                    <?= ph('zap', 'Thao tác nhanh') ?>
                    <div class="actions">
                        <a href="<?= e(url('ql', ['e' => 'customers', 'new' => 1, 'kind' => 'Siêu thị / Chuỗi'])) ?>"><?= icon('user-plus', 'ico sm') ?>Thêm chuỗi bán lẻ</a>
                        <a href="<?= e(url('ql', ['e' => 'customers', 'new' => 1, 'kind' => 'Nhà phân phối'])) ?>"><?= icon('store', 'ico sm') ?>Thêm nhà phân phối</a>
                        <a href="<?= e(url('ql', ['e' => 'deals', 'new' => 1])) ?>"><?= icon('file', 'ico sm') ?>Thêm cơ hội / báo giá</a>
                        <a href="<?= e(url('ql', ['e' => 'orders', 'new' => 1])) ?>"><?= icon('package', 'ico sm') ?>Tạo đơn hàng</a>
                        <a href="<?= e(url('ql', ['e' => 'customers'])) ?>"><?= icon('handshake', 'ico sm') ?>Danh sách khách hàng</a>
                        <a href="<?= e(url('bang-gia')) ?>" target="_blank" rel="noopener"><?= icon('file', 'ico sm') ?>In bảng giá gửi đại lý</a>
                        <a href="<?= e(url('bao-cao')) ?>"><?= icon('chart', 'ico sm') ?>Báo cáo kinh doanh</a>
                    </div>
                </section>
            </div>
            <?php if ($real): $dl = Deals::attention(Perm::isManager() ? null : (string) $user['username'], 15); $nm = Users::names(); if ($dl): ?>
                <section class="panel" id="co-hoi-cham">
                    <?= ph('target', 'Cơ hội cần chăm', '<span class="pill red">' . count($dl) . ' cơ hội · ' . e(money_short(array_sum(array_column($dl, 'value')))) . '</span>', 'Đang mở mà quá ngày dự kiến chốt hoặc ' . Deals::STALE_DAYS . ' ngày chưa cập nhật. Sáng thứ Hai người phụ trách được nhắc.') ?>
                    <ul class="list">
                        <?php foreach ($dl as $d): ?>
                            <li><?= icon('target') ?><a class="t" href="<?= e(url('ql', ['e' => 'deals', 'id' => $d['id']])) ?>"><?= e($d['name']) ?><br><small class="muted"><?= e(trim(($d['customer'] ?? '') . ' · ' . $d['stage'] . ' · ' . ($nm[$d['owner']] ?? 'chưa giao'), ' ·')) ?></small></a>
                                <span><b><?= e(money_short($d['value'])) ?></b> <span class="pill <?= str_starts_with($d['why'], 'Quá') ? 'red' : 'gold' ?>"><?= e($d['why']) ?></span></span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): try { $oc = Deals::outcome(90, Perm::isManager() ? null : (string) $user['username']); } catch (Throwable) { $oc = ['won' => 0, 'lost' => 0]; } $nm ??= Users::names(); if ($oc['won'] + $oc['lost'] > 0): ?>
                <section class="panel" id="ket-qua-co-hoi">
                    <?= ph('target', 'Kết quả cơ hội 90 ngày', '<span class="pill ' . ($oc['rate'] >= 50 ? 'green' : 'gold') . '">Tỷ lệ chốt ' . $oc['rate'] . '%</span>', 'Cơ hội đã chuyển "Chốt hợp đồng" hoặc "Thất bại" trong 90 ngày. Ghi "Lý do thất bại" để biết vì sao mất khách và sửa đúng chỗ.') ?>
                    <p class="muted" style="margin:0 0 8px">Chốt <b class="gold"><?= num($oc['won']) ?></b> cơ hội · <?= e(money_short($oc['won_value'])) ?> · Thất bại <b><?= num($oc['lost']) ?></b> · <?= e(money_short($oc['lost_value'])) ?></p>
                    <?php if (count($oc['people']) > 1 || !Perm::isManager()): ?><div class="tbl-wrap"><table class="tbl rec-tbl">
                        <thead><tr><th>Phụ trách</th><th class="num">Chốt</th><th class="num">Thất bại</th><th class="num">Tỷ lệ chốt</th><th class="num">Giá trị chốt</th></tr></thead>
                        <tbody><?php foreach ($oc['people'] as $p): ?><tr><td><?= e($nm[$p['owner']] ?? ($p['owner'] ?: 'Chưa giao')) ?></td><td class="num"><?= num($p['won']) ?></td><td class="num"><?= num($p['lost']) ?></td><td class="num"><?= $p['rate'] === null ? '–' : cell_html(($p['rate'] >= 50 ? 'ok' : 'warn') . '|' . $p['rate'] . '%') ?></td><td class="num"><?= e(money_short($p['won_value'])) ?></td></tr><?php endforeach; ?></tbody>
                    </table></div><?php endif; ?>
                    <?php if ($oc['reasons']): $rsMax = max(array_column($oc['reasons'], 'n')) ?: 1; ?>
                        <h4 class="c360-h">Vì sao thất bại</h4>
                        <div class="rg-list"><?php foreach ($oc['reasons'] as $r): ?>
                            <a class="rg-row" href="<?= e(url('ql', ['e' => 'deals', 'stage' => 'Thất bại'] + ($r['reason'] !== 'Chưa ghi lý do' ? ['lost_reason' => $r['reason']] : []))) ?>"><span class="rg-n"><?= e($r['reason']) ?></span><span class="rg-bar"><i style="width:<?= max(2, (int) round($r['n'] * 100 / $rsMax)) ?>%"></i></span><b><?= num($r['n']) ?> cơ hội</b><small class="muted"><?= e(money_short($r['value'])) ?></small></a>
                        <?php endforeach; ?></div>
                    <?php endif; ?>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): try { $due = CustomerView::dueList(Perm::isManager() ? null : (string) $user['username'], 12); } catch (Throwable) { $due = []; } $nm ??= Users::names(); if ($due): ?>
                <section class="panel" id="khach-mua-lai">
                    <?= ph('users', 'Khách đến hạn mua lại', '<span class="pill gold">' . count($due) . ' khách</span>', 'Tính theo chu kỳ mua của từng khách (từ 2 đơn). Gọi / nhắn trước khi khách mua chỗ khác.') ?>
                    <ul class="list">
                        <?php foreach ($due as $c): $rh = $c['rhythm']; $late = $rh['since'] - $rh['cycle']; ?>
                            <li><?= icon('user') ?><a class="t" href="<?= e(url('ql', ['e' => 'customers', 'id' => $c['id']])) ?>"><?= e($c['name']) ?><br><small class="muted"><?= e(trim(($c['phone'] ? $c['phone'] . ' · ' : '') . 'mua ' . $rh['cycle'] . ' ngày/lần · lần cuối ' . date('d/m', strtotime($rh['last'])) . ' · ' . ($nm[$c['owner']] ?? 'chưa giao') . (($cn = Contact::note('customers', (int) $c['id'], 'mua-lai', 'đã hỏi')) ? ' · ' . $cn : ''))) ?></small></a>
                                <span class="pill <?= $rh['state'] === 'late' ? 'red' : 'gold' ?>"><?= $late > 0 ? 'Trễ ' . $late . ' ngày' : 'Đến hạn' ?></span>
                                <?= zalo_msg_btn(CustomerView::rebuyText((int) $c['id']), (string) $c['phone'], 'Hỏi qua Zalo', 'pill', 'customers:' . (int) $c['id'] . ':mua-lai') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): try { $hen = Records::query("SELECT id, name, phone, owner, next_contact FROM ka_customers WHERE next_contact IS NOT NULL AND next_contact <= ? AND (status IS NULL OR status <> 'Ngừng')" . (Perm::isManager() ? '' : ' AND owner = ?') . ' ORDER BY next_contact, id LIMIT 12', Perm::isManager() ? [date('Y-m-d', strtotime('+3 day'))] : [date('Y-m-d', strtotime('+3 day')), (string) $user['username']]); } catch (Throwable) { $hen = []; } $nm ??= Users::names(); if ($hen): ?>
                <section class="panel" id="hen-lien-he">
                    <?= ph('phone', 'Khách hẹn liên hệ lại', '<a class="pill gold" href="' . e(url('ql', ['e' => 'customers', 'hen' => 1] + (Perm::isManager() ? [] : ['mine' => 1]))) . '">Xem tất cả đến hẹn</a>', 'Theo ô "Hẹn liên hệ lại" trên hồ sơ khách (hôm nay, quá hẹn và 3 ngày tới). Ghi cuộc gọi thì ngày hẹn tự cập nhật.') ?>
                    <ul class="list">
                        <?php foreach ($hen as $c): $hd = (int) floor((strtotime((string) $c['next_contact']) - strtotime('today')) / 86400); ?>
                            <li><?= icon('phone') ?><a class="t" href="<?= e(url('ql', ['e' => 'customers', 'id' => $c['id']])) ?>#goi"><?= e($c['name']) ?><br><small class="muted"><?= e(trim(($c['phone'] ? $c['phone'] . ' · ' : '') . 'hẹn ' . date('d/m', strtotime((string) $c['next_contact'])) . ' · ' . ($nm[$c['owner']] ?? 'chưa giao'))) ?></small></a>
                                <span class="pill <?= $hd < 0 ? 'red' : ($hd === 0 ? 'gold' : '') ?>"><?= $hd < 0 ? 'Quá ' . -$hd . ' ngày' : ($hd === 0 ? 'Hôm nay' : 'Còn ' . $hd . ' ngày') ?></span>
                                <?php if ($c['phone']): ?><a class="pill" href="tel:<?= e((string) $c['phone']) ?>">Gọi</a><?php endif; ?></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): try { $tr = CustomerView::tiers(Perm::isManager() ? null : (string) $user['username']); } catch (Throwable) { $tr = null; } $nm ??= Users::names(); if ($tr && array_sum(array_column($tr['tiers'], 'n')) > 0): ?>
                <section class="panel" id="hang-khach">
                    <?= ph('star', 'Phân hạng khách hàng', '<span class="pill">' . num(array_sum(array_column($tr['tiers'], 'n'))) . ' khách có mua</span>', 'Tự tính từ đơn thật 12 tháng (trừ đơn huỷ). Hạng hiện trên hồ sơ từng khách.') ?>
                    <div class="tier-grid">
                        <?php foreach (CustomerView::TIERS as $k => [$lb, $tone, $hint]): $t = $tr['tiers'][$k]; ?>
                            <div class="<?= e($k) ?>" title="<?= e($hint) ?>"><small><?= e($lb) ?></small><b><?= num($t['n']) ?></b>
                                <em><?= $k === 'ngu-dong' ? 'cần kích hoạt lại' : ($tr['total'] > 0 ? round($t['rev'] / $tr['total'] * 100) . '% doanh số' : '—') ?></em></div>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($tr['vip']): ?>
                        <ul class="list">
                            <?php foreach (array_slice($tr['vip'], 0, 8) as $c): ?>
                                <li><?= icon('star') ?><a class="t" href="<?= e(url('ql', ['e' => 'customers', 'id' => $c['id']])) ?>"><?= e($c['name']) ?><br><small class="muted"><?= e($c['n12'] . ' đơn / 12 tháng · lần cuối ' . date('d/m/Y', strtotime($c['last'])) . ' · ' . ($nm[$c['owner']] ?? 'chưa giao')) ?></small></a>
                                    <span class="pill gold"><?= e(vnd($c['rev'])) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($tr['sleep']): ?>
                        <h4 class="c360-h">Khách ngủ đông nên gọi lại (từng mua nhiều nhất)</h4>
                        <ul class="list">
                            <?php foreach (array_slice($tr['sleep'], 0, 6) as $c): ?>
                                <li><?= icon('phone') ?><a class="t" href="<?= e(url('ql', ['e' => 'customers', 'id' => $c['id']])) ?>"><?= e($c['name']) ?><br><small class="muted"><?= e(($c['phone'] ? $c['phone'] . ' · ' : '') . $c['n'] . ' đơn, tổng ' . money_short($c['tot']) . ' · ' . ($nm[$c['owner']] ?? 'chưa giao')) ?></small></a>
                                    <?php if (Perm::can('cong-viec')): ?><a class="pill red" title="Giao việc gọi kích hoạt lại" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1, 'title' => 'Gọi kích hoạt lại ' . $c['name'] . ($c['phone'] ? ' (' . $c['phone'] . ')' : '') . ' - ' . $c['days'] . ' ngày chưa mua', 'assignee' => $c['owner'] ?: null, 'deadline' => date('Y-m-d 17:00'), 'back' => url('kinh-doanh') . '#hang-khach'])) ?>"><?= $c['days'] ?> ngày · Giao gọi</a><?php else: ?><span class="pill red"><?= $c['days'] ?> ngày</span><?php endif; ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            <?php endif; endif; ?>
            <?php if ($real) { $flash = flash('rec'); if ($flash) { require APP_PATH . '/views/records/_flash.php'; } } ?>
            <?php if ($real): try { $kmRun = Promotions::running(); } catch (Throwable) { $kmRun = []; } ?>
                <section class="panel" id="khuyen-mai">
                    <?= ph('star', 'Khuyến mãi đang chạy', '<a class="more" href="' . e(url('ql', ['e' => 'promotions', 'new' => 1, 'back' => url('kinh-doanh') . '#khuyen-mai'])) . '">' . icon('plus', 'ico xs') . ' Tạo khuyến mãi</a>', 'Chọn ở ô "Khuyến mãi" khi lên đơn: CRM tự kiểm điều kiện và tự trừ / tặng') ?>
                    <?php if (!$kmRun): ?><p class="muted" style="margin:0">Chưa có chương trình nào đang chạy hôm nay.</p><?php else: ?>
                    <ul class="list">
                        <?php foreach ($kmRun as $km): ?>
                            <li><?= icon('star') ?><a class="t" href="<?= e(url('ql', ['e' => 'promotions', 'id' => $km['id']])) ?>"><?= e($km['name']) ?><br><small class="muted"><?= e($km['kind'] . ($km['end_date'] ? ' · đến ' . date('d/m', strtotime((string) $km['end_date'])) : '') . ' · ' . num((int) $km['used']) . ((int) $km['max_uses'] > 0 ? '/' . num((int) $km['max_uses']) : '') . ' đơn · doanh số ' . money_short((float) $km['rev']) . ((float) $km['off'] > 0 ? ' · đã giảm ' . money_short((float) $km['off']) : '')) ?></small></a>
                                <?php $kmLeft = $km['end_date'] ? (int) floor((strtotime((string) $km['end_date']) - strtotime(date('Y-m-d'))) / 86400) : null; ?><span class="pill <?= $kmLeft !== null && $kmLeft <= 3 ? 'red' : 'green' ?>"><?= $kmLeft === null ? 'Đang chạy' : ($kmLeft === 0 ? 'Hết hôm nay' : 'Còn ' . $kmLeft . ' ngày') ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if ($real): $ptc = PriceTier::conf(); $ptMgr = Perm::isManager(); ?>
                <section class="panel" id="chinh-sach-gia">
                    <?= ph('coins', 'Chính sách giá theo loại khách', '<a class="more" href="' . e(url('bang-gia')) . '" target="_blank" rel="noopener">Bảng giá</a>', 'Lên đơn: tự điền giá lần trước của khách, chưa mua thì theo loại khách') ?>
                    <div class="c360-kpi"><?php foreach ($ptc as $k => $t): ?><div><small><?= e($k) ?></small><b><?= e(PriceTier::label($t)) ?></b></div><?php endforeach; ?></div>
                    <?php if ($ptMgr): ?>
                    <details class="hh-set"><summary class="muted"><?= icon('settings', 'ico xs') ?> Sửa chính sách giá</summary>
                        <form method="post" action="<?= e(url('gia-cap-luu')) ?>" class="hh-form"><?= csrf_field() ?>
                            <?php $i = 0; foreach ($ptc as $k => $t): ?>
                                <label><?= e($k) ?><span style="display:flex;gap:6px"><select name="base[<?= $i ?>]"><option value="si"<?= $t['base'] === 'si' ? ' selected' : '' ?>>Giá sỉ</option><option value="le"<?= $t['base'] === 'le' ? ' selected' : '' ?>>Giá lẻ</option></select><input name="pct[<?= $i ?>]" value="<?= e($t['pct'] > 0 ? (string) $t['pct'] : '') ?>" placeholder="CK %" inputmode="decimal" style="max-width:70px"></span></label>
                            <?php $i++; endforeach; ?>
                            <button class="btn-gold sm" type="submit">Lưu chính sách giá</button>
                        </form>
                    </details>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if ($real): try { $src = Sources::report(90, Perm::isManager() ? null : (string) $user['username']); } catch (Throwable) { $src = ['rows' => []]; } if ($src['rows']): $srcMax = max(array_column($src['rows'], 'new')) ?: 1; ?>
                <section class="panel" id="nguon-khach">
                    <?= ph('users', 'Khách mới theo nguồn 90 ngày', '<span class="pill gold">' . num($src['total']) . ' khách mới</span>', 'Khách tạo trong 90 ngày theo ô "Nguồn khách": bao nhiêu người đã mua (đơn không huỷ) và doanh số họ mang về. Kênh nhiều khách nhưng ít người mua: xem lại cách chăm sóc.') ?>
                    <div class="rg-list">
                        <?php foreach ($src['rows'] as $r): ?>
                            <a class="rg-row" href="<?= e(url('ql', $r['source'] === 'Chưa ghi nguồn' ? ['e' => 'customers'] : ['e' => 'customers', 'source' => $r['source']])) ?>"><span class="rg-n"><?= e($r['source']) ?></span><span class="rg-bar"><i style="width:<?= max(2, (int) round($r['new'] * 100 / $srcMax)) ?>%"></i></span><b><?= num($r['new']) ?> khách</b><small class="muted"><?= num($r['buyers']) ?> đã mua (<?= $r['conv'] ?>%) · <?= e(money_short($r['rev'])) ?></small></a>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($src['blank'] > 0): ?><p class="muted" style="margin:8px 0 0;font-size:12px"><?= num($src['blank']) ?> khách mới chưa ghi nguồn: điền "Nguồn khách" khi tạo khách để biết kênh nào hiệu quả.</p><?php endif; ?>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): try { $rg = Regions::sales(90, Perm::isManager() ? null : (string) $user['username']); } catch (Throwable) { $rg = ['rows' => []]; } if ($rg['rows']): $rgMax = max(array_column($rg['rows'], 'rev')) ?: 1; ?>
                <section class="panel" id="theo-tinh">
                    <?= ph('pie', 'Doanh số theo tỉnh 90 ngày', '<span class="pill gold">' . count($rg['rows']) . ' tỉnh / thành</span>', 'Đơn bán (trừ huỷ) theo "Tỉnh / Thành" ghi trên hồ sơ khách, gộp về 34 tỉnh mới (VD Bình Dương vào TP. Hồ Chí Minh). Tỉnh mạnh: giữ khách, tìm thêm đại lý; tỉnh yếu: cơ hội mở rộng.') ?>
                    <div class="rg-list">
                        <?php foreach (array_slice($rg['rows'], 0, 12) as $r): ?>
                            <a class="rg-row" href="<?= e(url('ql', ['e' => 'customers', 'tinh' => $r['name']])) ?>"><span class="rg-n"><?= e($r['name']) ?></span><span class="rg-bar"><i style="width:<?= max(2, (int) round($r['rev'] * 100 / $rgMax)) ?>%"></i></span><b><?= e(money_short($r['rev'])) ?></b><small class="muted"><?= num($r['customers']) ?> khách · <?= num($r['orders']) ?> đơn · <?= num($rg['total'] > 0 ? $r['rev'] * 100 / $rg['total'] : 0) ?>%<?= $r['old'] ? ' · gồm ' . e(implode(', ', $r['old'])) : '' ?></small></a>
                        <?php endforeach; ?>
                    </div>
                    <?php if ($rg['none'] > 0): ?><p class="muted" style="margin:8px 0 0;font-size:12px"><?= e(money_short($rg['none'])) ?> doanh số từ khách chưa ghi tỉnh: bổ sung "Tỉnh / Thành" trên hồ sơ khách để báo cáo đủ.</p><?php endif; ?>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): try { $sb = SalesBoard::month(); } catch (Throwable) { $sb = []; } if ($sb): $mgrSb = Perm::isManager(); $hh = Commission::active(); $hc = Commission::conf(); ?>
                <section class="panel" id="thanh-tich">
                    <?= ph('star', 'Thành tích bán hàng tháng ' . date('m/Y'), '<span class="pill gold">' . count($sb) . ' người</span>', 'Theo "Nhân viên bán" trên đơn (trừ đơn huỷ) · so cùng kỳ tháng trước') ?>
                    <div class="tbl-wrap"><table class="tbl rec-tbl">
                        <thead><tr><th>#</th><th>Nhân viên</th><th class="num">Doanh số</th><th class="num">So tháng trước</th><th class="num">Đơn</th><th class="num">Đã thu</th><th class="num">Khách mới</th><th class="num" title="Ghi cuộc gọi + tin Zalo soạn sẵn đã gửi trong tháng">Liên hệ KH</th><th class="num">Cơ hội mở</th><?php if ($mgrSb): ?><th class="num">Lãi gộp</th><?php endif; ?><?php if ($hh): ?><th class="num" title="<?= e(Commission::BASES[$hc['base']]) ?> × % hoa hồng">Hoa hồng</th><?php endif; ?></tr></thead>
                        <tbody><?php foreach ($sb as $i => $r): ?>
                            <tr class="<?= $r['user'] === $user['username'] ? 'me' : '' ?>"><td><?= $i < 3 && $r['rev'] > 0 ? ['🥇', '🥈', '🥉'][$i] : $i + 1 ?></td>
                                <td><a class="gold" href="<?= e(url('ql', ['e' => 'orders', 'owner' => $r['user']])) ?>"><?= e($r['name']) ?></a></td>
                                <td class="num"><b><?= e(money_short($r['rev'])) ?></b></td>
                                <td class="num"><?= $r['trend'] === null ? '<span class="muted">–</span>' : cell_html(($r['trend'] >= 0 ? 'ok' : 'bad') . '|' . ($r['trend'] >= 0 ? '+' : '') . $r['trend'] . '%') ?></td>
                                <td class="num"><?= num($r['orders']) ?></td><td class="num"><?= e(money_short($r['paid'])) ?></td>
                                <td class="num"><?= num($r['newc']) ?></td><td class="num"><?= num($r['calls'] ?? 0) ?></td><td class="num"><?= num($r['open']) ?></td>
                                <?php if ($mgrSb): ?><td class="num"><?= $r['cost'] > 0 ? e(money_short((float) $r['gp'])) : '<span class="muted" title="Đơn chưa có SKU nhập giá vốn">–</span>' ?></td><?php endif; ?>
                                <?php if ($hh): $cm = ($mgrSb || $r['user'] === $user['username']) ? Commission::of($r) : null; ?><td class="num"><?php if ($cm === null): ?><span class="muted">–</span><?php else: ?><b class="gold"><?= e(money_short($cm)) ?></b> <small class="muted"><?= e(num(Commission::rate($r['user']), 1)) ?>%</small>
                                    <?php if ($mgrSb && $cm > 0 && Perm::can('tai-chinh')): ?><a class="pill gold" title="Tạo phiếu chi hoa hồng" href="<?= e(url('ql', ['e' => 'transactions', 'new' => 1, 'kind' => 'Chi', 'category' => 'Lương & thưởng', 'amount' => (string) $cm, 'partner' => $r['name'], 'status' => 'Chờ duyệt', 'note' => 'Hoa hồng bán hàng tháng ' . date('m/Y') . ' (' . Commission::BASES[$hc['base']] . ' ' . money_short(match ($hc['base']) { 'da_thu' => (float) $r['paid'], 'lai_gop' => (float) $r['gp'], default => (float) $r['rev'] }) . ' × ' . num(Commission::rate($r['user']), 1) . '%)', 'back' => url('kinh-doanh') . '#thanh-tich'])) ?>">Chi</a><?php endif; ?><?php endif; ?></td><?php endif; ?></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                    <?php if (Commission::canSet()): ?>
                        <details class="hh-set"<?= $hh ? '' : ' open' ?>>
                            <summary class="muted"><?= icon('settings', 'ico xs') ?> <?= $hh ? 'Cách tính hoa hồng: ' . e(num($hc['pct'], 1)) . '% ' . e(mb_strtolower(Commission::BASES[$hc['base']])) . ($hc['users'] ? ' · ' . count($hc['users']) . ' người có mức riêng' : '') : 'Cài % hoa hồng nhân viên bán (chưa cài)' ?></summary>
                            <form method="post" action="<?= e(url('hh-ban-luu')) ?>" class="hh-form">
                                <?= csrf_field() ?>
                                <label>Tính trên <select name="base"><?php foreach (Commission::BASES as $k => $l): ?><option value="<?= e($k) ?>"<?= $hc['base'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                                <label>Mức chung (%) <input name="pct" type="number" min="0" max="100" step="0.1" value="<?= e($hc['pct'] > 0 ? (string) $hc['pct'] : '') ?>" placeholder="VD: 2"></label>
                                <?php foreach ($sb as $r): ?><label><?= e($r['name']) ?> (%) <input name="u[<?= e($r['user']) ?>]" type="number" min="0" max="100" step="0.1" value="<?= e(isset($hc['users'][$r['user']]) ? (string) $hc['users'][$r['user']] : '') ?>" placeholder="theo mức chung"></label><?php endforeach; ?>
                                <button class="btn-gold sm" type="submit"><?= icon('check', 'ico xs') ?> Lưu</button>
                            </form>
                            <p class="muted" style="margin:6px 0 0;font-size:12px">Tính theo đơn trong tháng có "Nhân viên bán" (trừ đơn huỷ). Nhân viên chỉ thấy hoa hồng của mình. Bấm "Chi" để tạo phiếu chi chờ duyệt.</p>
                        </details>
                    <?php endif; ?>
                </section>
            <?php endif; endif; ?>
            <?php if ($real && Perm::isManager()): try { $pm = Profit::month(); $pp = Profit::month(date('Y-m', strtotime('first day of last month'))); } catch (Throwable) { $pm = null; } if ($pm && $pm['orders']): ?>
                <section class="panel" id="lai-gop">
                    <?= ph('chart', 'Lãi gộp đơn hàng tháng ' . date('m/Y'), $pm['pct'] !== null ? '<span class="pill ' . ($pm['pct'] < 15 ? 'gold' : 'green') . '">' . num($pm['pct'], 1) . '%</span>' : '', 'Đơn sỉ / offline (trừ đơn huỷ), giá vốn hiện tại · chỉ quản lý xem') ?>
                    <div class="c360-kpi">
                        <div><small>Doanh thu hàng</small><b><?= e(money_short($pm['rev'])) ?></b></div>
                        <div><small>Lãi gộp</small><b class="gold"><?= e(money_short($pm['gp'])) ?></b></div>
                        <div><small>Tháng trước</small><b><?= $pp['orders'] ? e(money_short($pp['gp'])) . ($pp['pct'] !== null ? ' · ' . num($pp['pct'], 1) . '%' : '') : '—' ?></b></div>
                        <div><small>Số đơn</small><b><?= num($pm['orders']) ?></b></div>
                    </div>
                    <?php if ($pm['missing']): ?><p class="muted" style="margin:6px 0 0;font-size:12.5px"><?= num($pm['missing']) ?> đơn có SKU chưa nhập giá vốn: lãi gộp đang cao hơn thực tế. <a class="gold" href="<?= e(url('ql', ['e' => 'products', 'thieu_gia_von' => 1])) ?>">Nhập giá vốn</a></p><?php endif; ?>
                    <?php if ($pm['products']): ?>
                        <h4 class="c360-h">Sản phẩm lãi nhiều nhất</h4>
                        <ul class="list">
                            <?php foreach (array_slice($pm['products'], 0, 5, true) as $pid => $x): ?>
                                <li><?= icon('package') ?><a class="t" href="<?= e(url('ql', ['e' => 'products', 'id' => $pid])) ?>"><?= e($x['name']) ?><br><small class="muted"><?= e(num($x['qty']) . ' sp · doanh thu ' . money_short($x['rev'])) ?></small></a><span class="pill <?= $x['gp'] < 0 ? 'red' : 'gold' ?>"><?= e(money_short($x['gp'])) ?><?= $x['rev'] > 0 ? ' · ' . num($x['gp'] * 100 / $x['rev'], 0) . '%' : '' ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <?php if ($pm['low']): $cn = Records::options('customers'); ?>
                        <h4 class="c360-h">Đơn lãi thấp (&lt; 15%)</h4>
                        <ul class="list">
                            <?php foreach (array_slice($pm['low'], 0, 6) as $o): ?>
                                <li><?= icon('cart') ?><a class="t" href="<?= e(url('ql', ['e' => 'orders', 'id' => $o['id']])) ?>"><?= e($o['code'] . ' · ' . ($cn[$o['customer_id']] ?? '')) ?><br><small class="muted"><?= e('Doanh thu ' . money_short($o['rev']) . ' · lãi ' . money_short($o['gp'])) ?></small></a><span class="pill <?= $o['pct'] < 0 ? 'red' : 'gold' ?>"><?= num($o['pct'], 1) ?>%</span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): try { $dl = Deliveries::upcoming(Perm::isManager() ? null : (string) $user['username']); } catch (Throwable) { $dl = []; } $nm ??= Users::names(); if ($dl): $dLate = count(array_filter($dl, static fn ($d) => $d['days'] < 0)); ?>
                <section class="panel" id="lich-giao">
                    <?= ph('send', 'Lịch giao hàng 7 ngày', '<span class="pill ' . ($dLate ? 'red' : 'gold') . '">' . ($dLate ? $dLate . ' trễ hẹn · ' : '') . count($dl) . ' đơn</span>', 'Đơn có "Ngày hẹn giao" chưa giao xong. Trễ hẹn lên đầu; người bán được nhắc sáng ngày giao.') ?>
                    <ul class="list">
                        <?php foreach (array_slice($dl, 0, 15) as $d): ?>
                            <li><?= icon('send') ?><a class="t" href="<?= e(url('ql', ['e' => 'orders', 'id' => $d['id']])) ?>"><?= e($d['code'] . ' · ' . ($d['customer'] ?: 'Khách')) ?><br><small class="muted"><?= e(date('d/m', strtotime($d['date'])) . ' · ' . $d['status'] . ' · ' . money_short($d['total']) . ($d['carrier'] ? ' · ' . $d['carrier'] : '') . ' · ' . ($nm[$d['owner']] ?? '—')) ?></small></a>
                                <span class="pill <?= $d['days'] < 0 ? 'red' : ($d['days'] === 0 ? 'gold' : 'gray') ?>"><?= e(Deliveries::when($d['days'])) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): try { $st = OrderFlow::stuck(Perm::isManager() ? null : (string) $user['username']); } catch (Throwable) { $st = []; } $nm ??= Users::names(); if ($st): ?>
                <section class="panel" id="don-treo">
                    <?= ph('cart', 'Đơn hàng bị treo', '<span class="pill red">' . count($st) . ' đơn · ' . e(money_short(array_sum(array_column($st, 'total')))) . '</span>', 'Mới quá 1 ngày chưa xác nhận, Đã xác nhận quá 2 ngày chưa giao, Đang giao quá 5 ngày. Bấm nút để chuyển bước ngay.') ?>
                    <ul class="list">
                        <?php foreach (array_slice($st, 0, 12) as $o): ?>
                            <li><?= icon('cart') ?><a class="t" href="<?= e(url('ql', ['e' => 'orders', 'id' => $o['id']])) ?>"><?= e($o['code'] . ' · ' . $o['customer']) ?><br><small class="muted"><?= e($o['status'] . ' ' . $o['days'] . ' ngày · ' . money_short($o['total']) . ' · ' . ($nm[$o['owner']] ?? '—') . ' · ' . $o['todo']) ?></small></a>
                                <form method="post" action="<?= e(url('don-buoc', ['id' => $o['id']])) ?>" class="inline-form" data-confirm="Chuyển đơn <?= e($o['code']) ?> sang &quot;<?= e($o['next']) ?>&quot;?"><?= csrf_field() ?><input type="hidden" name="to" value="<?= e($o['next']) ?>"><input type="hidden" name="back" value="<?= e(url('kinh-doanh') . '#don-treo') ?>"><button class="btn-ghost sm"><?= e($o['next']) ?></button></form></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): try { $rk = Credit::risky(Perm::isManager() ? null : (string) $user['username']); } catch (Throwable) { $rk = []; } $nm ??= Users::names(); if ($rk): ?>
                <section class="panel" id="no-qua-han">
                    <?= ph('wallet', 'Khách nợ quá hạn / vượt hạn mức', '<span class="pill red">' . count($rk) . ' khách</span>', 'Tính theo "Hạn mức công nợ" và "Hạn thanh toán (ngày)" đặt ở từng khách. Người phụ trách được nhắc trong tin buổi sáng.') ?>
                    <ul class="list">
                        <?php foreach (array_slice($rk, 0, 12) as $c): ?>
                            <li><?= icon('wallet') ?><a class="t" href="<?= e(url('ql', ['e' => 'customers', 'id' => $c['id']])) ?>"><?= e($c['name']) ?><br><small class="muted"><?= e(trim('Nợ ' . money_short($c['debt']) . ($c['limit'] > 0 ? ' / hạn mức ' . money_short($c['limit']) : '') . ($c['overdue'] > 0 ? ' · quá hạn ' . money_short($c['overdue']) . ', trễ ' . $c['late_days'] . ' ngày' : '') . ' · ' . ($nm[$c['owner']] ?? 'chưa giao') . (($cn = Contact::note('customers', (int) $c['id'], 'nhac-no')) ? ' · ' . $cn : ''))) ?></small></a>
                                <?php $lb = $c['overdue'] > 0 ? 'Quá hạn ' . $c['late_days'] . ' ngày' : 'Vượt ' . money_short($c['over']); ?>
                                <?php if (Perm::can('cong-viec')): ?><a class="pill red" title="Giao việc thu nợ" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1, 'title' => 'Thu nợ ' . $c['name'] . ($c['phone'] ? ' (' . $c['phone'] . ')' : '') . ': ' . ($c['overdue'] > 0 ? 'quá hạn ' . vnd($c['overdue']) : 'vượt hạn mức ' . vnd($c['over'])), 'assignee' => $c['owner'] ?: null, 'deadline' => date('Y-m-d 17:00'), 'priority' => 'Cao', 'back' => url('kinh-doanh') . '#no-qua-han'])) ?>"><?= e($lb) ?> · Giao thu</a><?php else: ?><span class="pill red"><?= e($lb) ?></span><?php endif; ?>
                                <?= zalo_msg_btn(Credit::reminderText($c['id']), $c['phone'], 'Nhắc nợ qua Zalo', 'pill', 'customers:' . (int) $c['id'] . ':nhac-no') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): try { $bd = Birthdays::customers(Perm::isManager() ? null : (string) $user['username'], 7); } catch (Throwable) { $bd = []; } $nm ??= Users::names(); if ($bd): ?>
                <section class="panel" id="sinh-nhat-khach">
                    <?= ph('gift', 'Sinh nhật khách 7 ngày tới', '<span class="pill gold">' . count($bd) . ' khách</span>', 'Gọi / nhắn chúc mừng và tặng ưu đãi sinh nhật để giữ khách. Người phụ trách được nhắc trong tin buổi sáng.') ?>
                    <ul class="list">
                        <?php foreach (array_slice($bd, 0, 12) as $c): ?>
                            <li><?= icon('gift') ?><a class="t" href="<?= e(url('ql', ['e' => 'customers', 'id' => $c['id']])) ?>"><?= e($c['name']) ?><br><small class="muted"><?= e(trim(($c['phone'] ? $c['phone'] . ' · ' : '') . ($c['age'] ? 'tròn ' . $c['age'] . ' tuổi · ' : '') . ($nm[$c['owner']] ?? 'chưa giao'))) ?></small></a>
                                <span class="pill <?= $c['in'] === 0 ? 'red' : ($c['in'] <= 2 ? 'gold' : '') ?>"><?= e(Birthdays::when($c)) ?></span>
                                <?= zalo_msg_btn(CustomerView::birthdayText((string) $c['name']), (string) $c['phone'], 'Chúc qua Zalo', 'pill', 'customers:' . (int) $c['id'] . ':sinh-nhat') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; endif; ?>
            <?php if ($real): ?>
                <?= table_panel($info['orders'], 'cart') ?>
                <?= table_panel($info['customers'], 'users') ?>
                <?= table_panel($info['table'], 'target') ?>
            <?php endif; ?>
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

<?php /** @var array $info @var array $user */ $sku = Metrics::skuCount(); ?>
<div class="dash">
    <?= hero_deco('package', 'Kho & Cung ứng', 'Tồn kho · Nhập xuất · Nhà cung cấp', hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['coins', 'package', 'download', 'clock']) ?>
    <?php if ($sku !== null): ?>
        <a class="panel" href="<?= e(url('tmdt')) ?>" style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;padding:12px 18px"><?= icon('cart') ?><b>SKU đang bán trên sàn: <?= num($sku) ?></b><span class="muted">Tồn kho theo từng sàn xem ở trang TikTok Shop / Shopee</span><?= data_tag(true) ?></a>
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
                    </div>
                </section>
                <?php endif; ?>
            </div>
            <?php if (!empty($info['reorder'])):
                $ro = $info['reorder'];
                $tot = array_sum(array_map(static fn ($r) => (float) ($r['amount'] ?? 0), $ro));
                $noCost = count(array_filter($ro, static fn ($r) => $r['cost'] === null));
                $desc = "Đề xuất nhập hàng tự tính từ tồn kho CRM (" . date('d/m/Y') . "):\n" . implode("\n", array_map(static fn ($r) => '- ' . $r['sku'] . ' ' . $r['name'] . ': nhập ' . num($r['qty'])
                    . ' (tồn ' . num($r['stock']) . ', tối thiểu ' . num($r['min']) . ', bán 30 ngày ' . num($r['sold30']) . ')' . ($r['amount'] !== null ? ' ≈ ' . vnd($r['amount']) : ' – chưa có giá vốn'), $ro));
                $prop = url('ql', ['e' => 'approvals', 'new' => 1, 'kind' => 'Mua hàng', 'title' => 'Nhập hàng ' . count($ro) . ' SKU sắp hết (' . date('d/m') . ')',
                    'amount' => (string) (int) round($tot), 'level' => 'Cao', 'description' => $desc]); ?>
                <section class="panel">
                    <?php $poUrl = url('ql', ['e' => 'purchase_orders', 'new' => 1, 'items' => json_encode(array_map(static fn ($r) => ['product_id' => $r['id'], 'qty' => $r['qty'], 'price' => (int) ($r['cost'] ?? 0)], $ro), JSON_UNESCAPED_UNICODE), 'expected_date' => date('Y-m-d', strtotime('+7 day')), 'note' => 'Nhập theo đề xuất tồn kho ' . date('d/m/Y')]); ?>
                    <?= ph('download', 'Đề xuất nhập hàng', (Perm::can('cong-viec') ? '<a class="btn-gold sm" href="' . e($prop) . '">' . icon('send', 'ico sm') . ' Tạo đề xuất mua hàng</a>' : '') . (Perm::canPage('ql') && Perm::isManager() ? ' <a class="btn-ghost sm" href="' . e($poUrl) . '">' . icon('plus', 'ico sm') . ' Lên đơn mua NCC</a>' : ''), '(' . count($ro) . ' SKU · ≈ ' . money_short($tot) . ')') ?>
                    <div class="tbl-wrap"><table class="tbl rec-tbl">
                        <thead><tr><th>SKU</th><th>Sản phẩm</th><th style="text-align:right">Tồn</th><th style="text-align:right">Tối thiểu</th><th style="text-align:right">Bán 30 ngày</th><th style="text-align:right">Đang về</th><th style="text-align:right">Nên nhập</th><th style="text-align:right">Thành tiền (giá vốn)</th></tr></thead>
                        <tbody><?php foreach ($ro as $r): ?>
                            <tr data-href="<?= e(url('ql', ['e' => 'products', 'id' => $r['id']])) ?>"><td style="white-space:nowrap"><a href="<?= e(url('ql', ['e' => 'products', 'id' => $r['id']])) ?>"><b><?= e($r['sku']) ?></b></a></td><td><?= e($r['name']) ?></td>
                                <td style="text-align:right" class="<?= $r['stock'] <= 0 ? 'bad' : '' ?>"><?= num($r['stock']) ?></td><td style="text-align:right"><?= num($r['min']) ?></td><td style="text-align:right"><?= num($r['sold30']) ?></td><td style="text-align:right"><?= $r['incoming'] > 0 ? num($r['incoming']) : '<span class="muted">–</span>' ?></td>
                                <td style="text-align:right"><b class="gold"><?= num($r['qty']) ?></b></td><td style="text-align:right"><?= $r['amount'] !== null ? vnd($r['amount']) : '<span class="muted">chưa có giá vốn</span>' ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                    <p class="muted" style="font-size:12.5px;margin:8px 0 0">Nên nhập = đủ bán 30 ngày (theo số bán trên TikTok Shop + Shopee) nhưng không dưới 2 × mức tối thiểu, trừ tồn hiện có và hàng đã đặt NCC đang về. Bấm "Tạo đề xuất mua hàng" để mở phiếu đề xuất đã điền sẵn; khoản trong hạn mức tự chuyển CFO duyệt, vượt hạn mức chuyển CEO.<?= $noCost ? ' ' . $noCost . ' SKU chưa có giá vốn nên chưa tính tiền: nhập giá vốn ở Sản phẩm / SKU.' : '' ?></p>
                </section>
            <?php endif; ?>
            <?php $pos = Live::openPurchases(); if ($pos): $today = date('Y-m-d'); ?>
                <section class="panel" id="hang-dang-ve">
                    <?= ph('download', 'Hàng đang về (đơn mua NCC)', '<a class="more" href="' . e(url('ql', ['e' => 'purchase_orders', 'status' => 'Đã đặt'])) . '">Tất cả</a>', 'Khi hàng về, mở đơn và chuyển "Đã nhận": CRM tự tạo phiếu nhập kho') ?>
                    <ul class="list">
                        <?php foreach ($pos as $po): $late = $po['expected_date'] && $po['expected_date'] < $today; ?>
                            <li><?= icon('download') ?><a class="t" href="<?= e(url('ql', ['e' => 'purchase_orders', 'id' => $po['id']])) ?>"><?= e($po['code'] . ' · ' . ($po['supplier'] ?? '')) ?><br><small class="muted"><?= e('Đặt ' . date('d/m', strtotime($po['order_date'])) . ' · ' . vnd((float) $po['total']) . ((float) $po['paid'] < (float) $po['total'] ? ' · còn nợ ' . money_short((float) $po['total'] - (float) $po['paid']) : '')) ?></small></a>
                                <span class="pill <?= $late ? 'red' : '' ?>"><?= $po['expected_date'] ? e(($late ? 'Trễ hẹn ' : 'Hẹn ') . date('d/m', strtotime($po['expected_date']))) : 'Chưa hẹn ngày' ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?php try { $ssc = SupplierScore::all(); } catch (Throwable) { $ssc = []; } if ($ssc): $sBad = count(array_filter($ssc, static fn ($x) => $x['grade'] === 'Cần chú ý')); ?>
                <section class="panel" id="danh-gia-ncc">
                    <?= ph('star', 'Đánh giá nhà cung cấp 12 tháng', '<span class="pill ' . ($sBad ? 'red' : 'gold') . '">' . count($ssc) . ' NCC' . ($sBad ? ' · ' . $sBad . ' cần chú ý' : '') . '</span>', 'Từ đơn mua NCC: đúng hẹn = ngày nhận hàng (phiếu nhập) không quá "Ngày hẹn giao", đơn quá hẹn chưa nhận tính là trễ. Tốt: đúng hẹn ≥ 90% và trả lại < 2%; Cần chú ý: đúng hẹn < 70% hoặc trả lại ≥ 5%.') ?>
                    <div class="tbl-wrap"><table class="tbl rec-tbl">
                        <thead><tr><th>Nhà cung cấp</th><th class="num">Đơn</th><th class="num">Tiền mua</th><th class="num">Đúng hẹn</th><th class="num">Giao TB</th><th class="num">Trả lại</th><th>Đánh giá</th></tr></thead>
                        <tbody><?php foreach (array_slice($ssc, 0, 12) as $x): $u = url('ql', ['e' => 'suppliers', 'id' => $x['sid']]); ?>
                            <tr data-href="<?= e($u) ?>"><td><a href="<?= e($u) ?>"><b><?= e($x['name']) ?></b></a><?= $x['late_open'] ? ' <span class="pill red">' . $x['late_open'] . ' đơn trễ</span>' : '' ?></td>
                                <td class="num"><?= num($x['orders']) ?></td><td class="num"><?= e(money_short($x['spend'])) ?></td>
                                <td class="num"><?= $x['pct'] !== null ? $x['ontime'] . '/' . $x['timed'] . ' <small class="muted">' . $x['pct'] . '%</small>' : '<span class="muted">–</span>' ?></td>
                                <td class="num"><?= $x['lead'] !== null ? e(num($x['lead'], fmod($x['lead'], 1) ? 1 : 0)) . ' ngày' : '<span class="muted">–</span>' ?></td>
                                <td class="num"><?= $x['ret_pct'] !== null ? e(num($x['ret_pct'], fmod($x['ret_pct'], 1) ? 1 : 0)) . '%' : '<span class="muted">–</span>' ?></td>
                                <td><?= cell_html(SupplierScore::tone($x['grade']) . '|' . $x['grade']) ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                </section>
            <?php endif; ?>
            <?php try { $exp = Expiry::lots(90); } catch (Throwable) { $exp = []; } if ($exp): $ex30 = count(array_filter($exp, static fn ($l) => $l['days'] <= 30)); ?>
                <section class="panel" id="sap-het-han">
                    <?= ph('clock', 'Hàng sắp hết hạn sử dụng', '<span class="pill ' . ($ex30 ? 'red' : 'gold') . '">' . count($exp) . ' lô' . ($ex30 ? ' · ' . $ex30 . ' lô ≤ 30 ngày' : '') . '</span>', 'Lô còn tồn (tính xuất trước nhập trước) có hạn trong 90 ngày. Ghi "Hạn sử dụng" và "Số lô" khi lập phiếu nhập để CRM theo dõi.') ?>
                    <div class="tbl-wrap"><table class="tbl rec-tbl">
                        <thead><tr><th>SKU</th><th>Sản phẩm · lô</th><th style="text-align:right">Còn</th><th>Hạn dùng</th><th>Nên làm</th><th></th></tr></thead>
                        <tbody><?php foreach ($exp as $l): [$tone, $tag, $todo] = Expiry::advice($l['days']); ?>
                            <tr><td style="white-space:nowrap"><a href="<?= e(url('ql', ['e' => 'products', 'id' => $l['product_id']])) ?>"><b><?= e($l['sku']) ?></b></a></td>
                                <td><?= e($l['name']) ?><?= $l['lot'] !== '' ? '<br><small class="muted">Lô ' . e($l['lot']) . '</small>' : '' ?></td>
                                <td style="text-align:right"><?= num($l['qty']) ?><?= $l['value'] !== null ? '<br><small class="muted">' . e(money_short($l['value'])) . '</small>' : '' ?></td>
                                <td style="white-space:nowrap"><?= e(date('d/m/Y', strtotime($l['expiry']))) ?><br><span class="pill <?= $tone ?>"><?= e($tag) ?></span></td>
                                <td><small><?= e($todo) ?></small></td>
                                <td><?php if ($l['days'] < 0): ?><a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'stock_moves', 'new' => 1, 'kind' => 'Điều chỉnh', 'product_id' => $l['product_id'], 'qty' => -$l['qty'], 'lot' => $l['lot'], 'note' => 'Huỷ hàng hết hạn ' . date('d/m/Y', strtotime($l['expiry'])) . ($l['lot'] !== '' ? ', lô ' . $l['lot'] : ''), 'back' => url('kho') . '#sap-het-han'])) ?>">Ghi huỷ</a>
                                <?php else: ?><a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1, 'title' => 'Đẩy bán ' . $l['sku'] . ' (' . num($l['qty']) . ' sp hết hạn ' . date('d/m/Y', strtotime($l['expiry'])) . ')', 'priority' => $l['days'] <= 30 ? 'Cao' : 'Bình thường', 'deadline' => date('Y-m-d\T17:00', strtotime('+' . max(1, min(7, intdiv(max(0, $l['days']), 4))) . ' day')), 'description' => 'Lô ' . ($l['lot'] ?: 'không ghi số') . ' của ' . $l['name'] . ' còn ' . num($l['qty']) . ' sp, hạn dùng ' . date('d/m/Y', strtotime($l['expiry'])) . '. Đưa vào giỏ live, làm combo / quà tặng, chạy mã giảm giá để bán hết trước hạn.', 'back' => url('kho') . '#sap-het-han'])) ?>">Giao đẩy bán</a><?php endif; ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                </section>
            <?php endif; ?>
            <?php $slow = Live::slowStock(); if ($slow): $sv = array_sum(array_map(static fn ($r) => (float) ($r['value'] ?? 0), $slow)); ?>
                <section class="panel" id="cham-ban">
                    <?= ph('clock', 'Hàng tồn chậm bán', '<span class="pill gold">' . count($slow) . ' SKU · vốn ≈ ' . e(money_short($sv)) . '</span>', 'Còn tồn nhưng 60 ngày không xuất kho và 30 ngày không bán trên TikTok Shop / Shopee') ?>
                    <div class="tbl-wrap"><table class="tbl rec-tbl">
                        <thead><tr><th>SKU</th><th>Sản phẩm</th><th style="text-align:right">Tồn</th><th style="text-align:right">Vốn nằm kho</th><th>Xuất kho gần nhất</th></tr></thead>
                        <tbody><?php foreach ($slow as $r): ?>
                            <tr data-href="<?= e(url('ql', ['e' => 'products', 'id' => $r['id']])) ?>"><td style="white-space:nowrap"><a href="<?= e(url('ql', ['e' => 'products', 'id' => $r['id']])) ?>"><b><?= e($r['sku']) ?></b></a></td><td><?= e($r['name']) ?></td>
                                <td style="text-align:right"><?= num($r['stock']) ?></td><td style="text-align:right"><?= $r['value'] !== null ? vnd($r['value']) : '<span class="muted">chưa có giá vốn</span>' ?></td>
                                <td><?= $r['last_out'] ? e(date('d/m/Y', strtotime($r['last_out']))) : '<span class="muted">chưa từng</span>' ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                    <p class="muted" style="font-size:12.5px;margin:8px 0 0">Gợi ý giải phóng vốn: đưa vào giỏ live, làm combo với SKU bán chạy, tặng kèm đơn lớn hoặc chạy mã giảm giá. Bán trên Shopee / đơn tay chưa tạo phiếu xuất thì nhớ lập phiếu xuất để số tồn đúng.</p>
                </section>
            <?php endif; ?>
            <?php $rp = Returns::byProduct(); $rs = Returns::bySupplier(); if ($rp || $rs): ?>
                <section class="panel" id="tra-hang">
                    <?= ph('refresh', 'Hàng trả lại 90 ngày', '<span class="pill gold">' . e(money_short(array_sum(array_column($rp, 'value')) + array_sum(array_column($rs, 'value')))) . '</span>', 'Khách trả (so với đã giao theo đơn) và trả nhà cung cấp (so với đã nhận) · tỷ lệ cao nên kiểm tra chất lượng') ?>
                    <?php if ($rp): ?>
                        <h4 class="c360-h">Khách trả theo sản phẩm</h4>
                        <div class="tbl-wrap"><table class="tbl rec-tbl">
                            <thead><tr><th>SKU</th><th>Sản phẩm</th><th class="num">Đã giao</th><th class="num">Khách trả</th><th class="num">Tỷ lệ</th><th class="num">Giá trị</th></tr></thead>
                            <tbody><?php foreach (array_slice($rp, 0, 10) as $r): ?>
                                <tr data-href="<?= e(url('ql', ['e' => 'products', 'id' => $r['id']])) ?>"><td><a href="<?= e(url('ql', ['e' => 'products', 'id' => $r['id']])) ?>"><b><?= e($r['sku']) ?></b></a></td><td><?= e($r['name']) ?></td>
                                    <td class="num"><?= num($r['sold']) ?></td><td class="num"><?= num($r['back']) ?></td><td class="num"><?= cell_html(($r['pct'] >= 5 ? 'bad' : 'warn') . '|' . num($r['pct'], 1) . '%') ?></td><td class="num"><?= e(vnd($r['value'])) ?></td></tr>
                            <?php endforeach; ?></tbody>
                        </table></div>
                    <?php endif; ?>
                    <?php if ($rs): ?>
                        <h4 class="c360-h">Trả nhà cung cấp</h4>
                        <div class="tbl-wrap"><table class="tbl rec-tbl">
                            <thead><tr><th>Nhà cung cấp</th><th class="num">Đã nhận</th><th class="num">Trả lại</th><th class="num">Tỷ lệ</th><th class="num">Giá trị</th></tr></thead>
                            <tbody><?php foreach (array_slice($rs, 0, 10) as $r): ?>
                                <tr data-href="<?= e(url('ql', ['e' => 'suppliers', 'id' => $r['id']])) ?>"><td><a href="<?= e(url('ql', ['e' => 'suppliers', 'id' => $r['id']])) ?>"><?= e($r['name']) ?></a></td>
                                    <td class="num"><?= num($r['sold']) ?></td><td class="num"><?= num($r['back']) ?></td><td class="num"><?= cell_html(($r['pct'] >= 5 ? 'bad' : 'warn') . '|' . num($r['pct'], 1) . '%') ?></td><td class="num"><?= e(vnd($r['value'])) ?></td></tr>
                            <?php endforeach; ?></tbody>
                        </table></div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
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

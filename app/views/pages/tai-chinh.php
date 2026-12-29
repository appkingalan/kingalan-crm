<?php /** @var array $info @var array $user */ $c = $info['chart'] ?? ['title' => 'Thu chi theo tháng', 'labels' => [], 'values' => []]; ?>
<div class="dash">
    <?= hero_deco('wallet', 'Tài chính & Kế toán', 'Dòng tiền · Thu chi · Công nợ · Báo cáo tài chính', hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['wallet', 'trending', 'coins', 'shield']) ?>
    <?= Perm::can('tq-tai-chinh') ? view('pages/_tien-san', ['ts' => MarketWallet::page($_GET)]) : '' ?>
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
            <?php if (isset($info['payments'])): $lim = Finance::limit(); $nm = Users::names(); ?>
                <section class="panel" id="duyet-chi">
                    <?= ph('shield', 'Dashboard CFO · Duyệt chi', '<a class="more" href="' . e(url('ql', ['e' => 'approvals', 'new' => 1, 'kind' => 'Thanh toán'])) . '">' . icon('plus', 'ico xs') . ' Đề xuất chi</a>') ?>
                    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>
                    <div class="cfo-limit">
                        <div><small class="muted">Hạn mức CFO <?= e(Finance::cfo() ? '(' . ($nm[Finance::cfo()] ?? '') . ')' : '(chưa gắn tài khoản CFO)') ?> tự duyệt mỗi khoản</small>
                            <strong><?= $lim > 0 ? e(vnd($lim)) : 'Chưa đặt' ?></strong>
                            <small class="muted"><?= $lim > 0 ? 'Khoản lớn hơn tự chuyển CEO duyệt.' : 'Mọi khoản chi đang chuyển CEO duyệt.' ?></small></div>
                        <?php if (Perm::isAdmin()): ?>
                            <form method="post" action="<?= e(url('tc-han-muc')) ?>" class="form cfo-limit-form">
                                <?= csrf_field() ?>
                                <label><span>CEO đặt hạn mức (VD: 20tr)</span><input name="limit" value="<?= $lim > 0 ? e(number_format($lim, 0, ',', '.')) : '' ?>" placeholder="20.000.000" data-num></label>
                                <button class="btn-gold"><?= icon('check', 'ico sm') ?> Lưu</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <ul class="list">
                        <?php foreach ($info['payments'] as $p): $over = (int) $p['amount'] > $lim; ?>
                            <li><?= icon('wallet') ?><a class="t" href="<?= e(url('ql', ['e' => 'approvals', 'id' => $p['id']])) ?>"><?= e($p['title']) ?><br><small class="muted"><?= e($p['kind']) ?> · <?= e($nm[$p['created_by']] ?? '') ?> · người duyệt: <?= e($nm[$p['approver']] ?? 'Quản trị') ?></small></a>
                                <span><b><?= e(money_short((float) $p['amount'])) ?></b> <?= cell_html(($over ? 'warn|Cần CEO' : 'ok|CFO duyệt')) ?></span></li>
                        <?php endforeach; ?>
                        <?php if (!$info['payments']): ?><li class="muted">Không có khoản chi nào đang chờ duyệt.</li><?php endif; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?php $cash = isset($info['payments']) ? CashBook::balances() : []; if ($cash): $cOps = CashBook::openings(); ?>
                <section class="panel" id="so-du-quy">
                    <?= ph('wallet', 'Số dư quỹ', '<a class="more" href="' . e(url('so-quy')) . '">' . icon('file', 'ico xs') . ' Sổ quỹ / in</a>', 'Tồn từng tài khoản = số dư đầu khai báo + phiếu thu − phiếu chi đã ghi sổ. Đối chiếu với tiền mặt thực tế và sao kê ngân hàng.') ?>
                    <?php if (!isset($info['payments'])) { $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; } ?>
                    <div class="cash-accs">
                        <?php foreach ($cash as $c): ?>
                            <a class="cash-acc<?= $c['balance'] < 0 ? ' neg' : '' ?>" href="<?= e(url('so-quy', ['tk' => $c['acc']])) ?>">
                                <small class="muted"><?= e($c['acc']) ?></small>
                                <strong><?= e(vnd($c['balance'])) ?></strong>
                                <small>Tháng này: <span class="ok">+<?= e(money_short($c['thu'])) ?></span> · <span class="bad">−<?= e(money_short($c['chi'])) ?></span></small>
                                <small class="muted"><?= $c['set'] ? 'Số dư đầu ' . e(money_short($cOps[$c['acc']]['amount'])) . ' ngày ' . e(date('d/m/Y', strtotime($cOps[$c['acc']]['date']))) : 'Chưa khai số dư đầu' ?></small>
                                <?php if ($c['balance'] < 0): ?><small class="bad">Âm quỹ: thiếu phiếu thu hoặc chưa khai số dư đầu</small><?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                    <?php if (CashBook::canSet()): ?>
                        <details class="cash-open"<?= count($cOps) < count(CashBook::ACCOUNTS) ? ' open' : '' ?>>
                            <summary>Khai số dư đầu tài khoản</summary>
                            <form method="post" action="<?= e(url('so-quy-dau')) ?>" class="form cfo-limit-form">
                                <?= csrf_field() ?>
                                <label><span>Tài khoản</span><select name="tk"><?php foreach (CashBook::ACCOUNTS as $a): ?><option><?= e($a) ?></option><?php endforeach; ?></select></label>
                                <label><span>Ngày chốt</span><input type="date" name="ngay" value="<?= e(date('Y-m-01')) ?>" required></label>
                                <label><span>Số dư đầu ngày đó</span><input name="so_du" placeholder="VD: 15.000.000" data-num required></label>
                                <button class="btn-gold"><?= icon('check', 'ico sm') ?> Lưu</button>
                            </form>
                            <small class="muted">Đếm tiền mặt / xem số dư ngân hàng đầu ngày chốt rồi nhập. Phiếu trước ngày chốt không cộng thêm vào tồn quỹ.</small>
                        </details>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php $bud = isset($info['payments']) ? Budget::status() : null; if ($bud && ($bud['rows'] || CashBook::canSet())): $bPlan = Budget::plan(); ?>
                <section class="panel" id="ngan-sach">
                    <?= ph('target', 'Ngân sách chi tháng ' . date('m/Y'), $bud['budget'] > 0 ? '<span class="pill ' . ($bud['spent'] > $bud['budget'] ? 'red' : 'green') . '">' . e(money_short($bud['spent'])) . ' / ' . e(money_short($bud['budget'])) . '</span>' : '', 'Đã chi = phiếu Chi đã ghi sổ trong tháng. Vạch mờ = phần tháng đã qua (' . num($bud['day_pct'], 0) . '%): thanh vượt vạch là đang chi nhanh hơn kế hoạch. Chạm 80% và 100% CRM báo CEO, quản lý, CFO.') ?>
                    <?php if (!$bPlan): ?><p class="muted">Chưa đặt ngân sách. <?= CashBook::canSet() ? 'Mở "Đặt ngân sách" bên dưới, nhập mức chi tối đa mỗi tháng cho từng khoản mục.' : 'CEO / quản lý tài chính đặt ở đây.' ?></p><?php endif; ?>
                    <div class="budget-rows">
                        <?php foreach ($bud['rows'] as $b): $w = $b['pct'] === null ? 0 : min(100, $b['pct']); ?>
                            <div class="budget-row <?= e($b['state']) ?>">
                                <span><b><?= e($b['cat']) ?></b><?php if ($b['pending'] > 0): ?><br><small class="muted">+<?= e(money_short($b['pending'])) ?> chờ duyệt</small><?php endif; ?><?php if ($b['spike'] !== null): ?><br><a class="budget-spike" href="<?= e(url('ql', ['e' => 'transactions', 'kind' => 'Chi', 'category' => $b['cat'], 'tu' => date('Y-m-01'), 'den' => date('Y-m-t')])) ?>" title="Trung bình 3 tháng trước: <?= e(money_short($b['avg3'])) ?>/tháng">▲ hơn TB 3 tháng <?= num($b['spike']) ?>%</a><?php elseif ($b['avg3'] > 0): ?><br><small class="muted">TB 3 tháng <?= e(money_short($b['avg3'])) ?></small><?php endif; ?></span>
                                <?php if ($b['budget'] > 0): ?>
                                    <div class="budget-bar"><i style="width:<?= sprintf('%.1F', $w) ?>%"></i><em style="left:<?= sprintf('%.1F', $bud['day_pct']) ?>%"></em></div>
                                    <small><?= e(money_short($b['spent'])) ?> / <?= e(money_short($b['budget'])) ?> · <b><?= num((float) $b['pct'], 0) ?>%</b></small>
                                <?php else: ?>
                                    <div class="budget-bar none"></div><small><?= e(money_short($b['spent'])) ?> · chưa đặt ngân sách</small>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php if (CashBook::canSet()): ?>
                        <details class="cash-open"<?= $bPlan ? '' : ' open' ?>>
                            <summary>Đặt ngân sách chi mỗi tháng</summary>
                            <form method="post" action="<?= e(url('ngan-sach-luu')) ?>" class="form budget-form">
                                <?= csrf_field() ?>
                                <?php foreach (Budget::categories() as $bc): ?>
                                    <label><span><?= e($bc) ?></span><input name="ns[<?= e($bc) ?>]" value="<?= isset($bPlan[$bc]) ? e(number_format($bPlan[$bc], 0, ',', '.')) : '' ?>" placeholder="VD: 20tr" data-num></label>
                                <?php endforeach; ?>
                                <button class="btn-gold"><?= icon('check', 'ico sm') ?> Lưu ngân sách</button>
                            </form>
                            <small class="muted">Để trống = không giới hạn. Ngân sách lặp lại mỗi tháng.</small>
                        </details>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php $pays = isset($info['payments']) ? Payables::bySupplier() : []; $fc = isset($info['payments']) ? Payables::forecast(14) : null;
            if ($fc && ($pays || $fc['in'] > 0 || $fc['cash'] != 0)): $pSum = ['total' => 0, 'overdue' => 0, 'week' => 0, 'later' => 0]; foreach ($pays as $pp) { foreach ($pSum as $k => $_) { $pSum[$k] += $pp[$k]; } } ?>
                <section class="panel" id="phai-tra">
                    <?= ph('trending', 'Dòng tiền 14 ngày & phải trả NCC', $pSum['overdue'] > 0 ? '<span class="pill red">' . e(money_short($pSum['overdue'])) . ' NCC quá hạn</span>' : '', 'Hạn trả NCC = ngày hẹn giao (hoặc ngày đặt) + "Hạn thanh toán (ngày)" ghi trên nhà cung cấp. Tiền khách theo "Hạn thanh toán" từng khách.') ?>
                    <div class="cash-accs">
                        <div class="cash-acc"><small class="muted">Tồn quỹ hôm nay</small><strong><?= e(money_short($fc['cash'])) ?></strong><small class="muted">Tiền mặt + ngân hàng + ví sàn</small></div>
                        <div class="cash-acc"><small class="muted">Khách đến hạn trả</small><strong class="<?= $fc['in'] > 0 ? 'ok' : '' ?>"><?= $fc['in'] > 0 ? '+' : '' ?><?= e(money_short($fc['in'])) ?></strong><small class="muted"><?= $fc['in_late'] > 0 ? 'trong đó ' . e(money_short($fc['in_late'])) . ' đã quá hạn' : 'chưa có khoản quá hạn' ?></small></div>
                        <div class="cash-acc"><small class="muted">Phải trả NCC</small><strong class="<?= $fc['out'] > 0 ? 'bad' : '' ?>"><?= $fc['out'] > 0 ? '−' : '' ?><?= e(money_short($fc['out'])) ?></strong><small class="muted"><?= $fc['out_late'] > 0 ? 'trong đó ' . e(money_short($fc['out_late'])) . ' đã quá hạn' : 'chưa có khoản quá hạn' ?></small></div>
                        <div class="cash-acc<?= $fc['end'] < 0 ? ' neg' : '' ?>"><small class="muted">Dự kiến sau 14 ngày</small><strong><?= e(money_short($fc['end'])) ?></strong><small class="<?= $fc['end'] < 0 ? 'bad' : 'muted' ?>"><?= $fc['end'] < 0 ? 'Thiếu tiền: đẩy thu nợ hoặc giãn lịch trả NCC' : 'Nếu khách trả đúng hạn' ?></small></div>
                    </div>
                    <?php if ($pays): ?>
                    <div class="table-wrap"><table class="table"><thead><tr><th>Nhà cung cấp</th><th class="num">Quá hạn</th><th class="num">Trong 7 ngày</th><th class="num">Sau 7 ngày</th><th class="num">Còn phải trả</th><th>Hạn gần nhất</th></tr></thead><tbody>
                    <?php foreach ($pays as $pp): ?>
                        <tr><td><a class="t" href="<?= e(url('ql', ['e' => 'suppliers', 'id' => $pp['id']])) ?>"><b><?= e($pp['name']) ?></b></a><br><small class="muted"><?= num($pp['orders']) ?> đơn mua chưa trả đủ</small></td>
                            <td class="num <?= $pp['overdue'] > 0 ? 'bad' : 'muted' ?>"><?= $pp['overdue'] > 0 ? e(money_short($pp['overdue'])) . '<br><small>trễ ' . num($pp['late']) . ' ngày</small>' : '—' ?></td>
                            <td class="num <?= $pp['week'] > 0 ? 'warn' : 'muted' ?>"><?= $pp['week'] > 0 ? e(money_short($pp['week'])) : '—' ?></td>
                            <td class="num <?= $pp['later'] > 0 ? '' : 'muted' ?>"><?= $pp['later'] > 0 ? e(money_short($pp['later'])) : '—' ?></td>
                            <td class="num"><b><?= e(money_short($pp['total'])) ?></b></td>
                            <td><?= e(date('d/m/Y', strtotime($pp['next']))) ?></td></tr>
                    <?php endforeach; ?>
                    <tr class="sum"><td><b>Tổng</b></td><?php foreach (['overdue', 'week', 'later', 'total'] as $k): ?><td class="num"><b><?= e(money_short($pSum[$k])) ?></b></td><?php endforeach; ?><td></td></tr>
                    </tbody></table></div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php $invs = Perm::can('tq-tai-chinh') ? Invoices::pending() : []; if ($invs): $nInv = Invoices::count(); $nm ??= Users::names(); ?>
                <section class="panel" id="hoa-don">
                    <?= ph('file', 'Hoá đơn VAT chờ xuất', '<span class="pill ' . (max(array_column($invs, 'days')) > 7 ? 'red' : 'gold') . '">' . num($nInv) . ' đơn</span>', 'Đơn bán tay khách cần hoá đơn VAT (khách có mã số thuế tự đánh dấu). Mở đơn, bấm "Chép thông tin xuất hoá đơn" để nhập phần mềm hoá đơn điện tử, rồi lưu số hoá đơn.') ?>
                    <div class="table-wrap"><table class="table"><thead><tr><th>Đơn</th><th>Khách / đơn vị mua</th><th>Mã số thuế</th><th class="num">Tổng tiền</th><th>Chờ</th><th></th></tr></thead><tbody>
                    <?php foreach ($invs as $iv): ?>
                        <tr><td><a class="t" href="<?= e(url('ql', ['e' => 'orders', 'id' => $iv['id']])) ?>#hoa-don"><b><?= e($iv['code'] ?: 'Đơn #' . $iv['id']) ?></b></a><br><small class="muted"><?= e(date('d/m/Y', strtotime((string) $iv['order_date']))) ?> · <?= e($iv['status']) ?></small></td>
                            <td><?= e(trim((string) $iv['invoice_name']) ?: (string) $iv['name']) ?><br><small class="muted"><?= e($nm[$iv['owner']] ?? '') ?></small></td>
                            <td class="<?= trim((string) $iv['tax_code']) === '' ? 'bad' : 'mono' ?>"><?= trim((string) $iv['tax_code']) !== '' ? e($iv['tax_code']) : 'Chưa có MST' ?></td>
                            <td class="num"><b><?= e(money_short((float) $iv['total'])) ?></b></td>
                            <td class="<?= $iv['days'] > 7 ? 'bad' : ($iv['days'] > 2 ? 'warn' : 'muted') ?>"><?= $iv['days'] > 0 ? num($iv['days']) . ' ngày' : 'hôm nay' ?></td>
                            <td><a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'orders', 'id' => $iv['id']])) ?>#hoa-don">Xuất</a></td></tr>
                    <?php endforeach; ?>
                    </tbody></table></div>
                    <?php if ($nInv > count($invs)): ?><p class="muted" style="margin:8px 0 0;font-size:12px">Còn <?= num($nInv - count($invs)) ?> đơn nữa: <a class="gold" href="<?= e(url('ql', ['e' => 'orders', 'vat_invoice' => 'Cần xuất'])) ?>">xem hết</a>.</p><?php endif; ?>
                </section>
            <?php endif; ?>
            <?php $aging = Perm::can('customers') || Perm::isManager() ? Live::debtAging() : []; if ($aging): $nm ??= Users::names();
                $sum = ['debt' => 0, 'b30' => 0, 'b60' => 0, 'b90' => 0, 'b90p' => 0]; foreach ($aging as $a) { foreach ($sum as $k => $_) { $sum[$k] += $a[$k]; } } ?>
                <section class="panel aging" id="tuoi-no">
                    <?= ph('clock', 'Tuổi nợ phải thu', '<span class="pill ' . ($sum['b60'] + $sum['b90'] + $sum['b90p'] > 0 ? 'red' : 'green') . '">' . e(money_short($sum['b60'] + $sum['b90'] + $sum['b90p'])) . ' nợ quá 30 ngày</span>', 'Đơn tay chưa thu đủ, tính từ ngày đặt. Nợ lâu nhất lên đầu, bấm Nhắc thu để giao việc cho người phụ trách.') ?>
                    <div class="table-wrap"><table class="table"><thead><tr><th>Khách hàng / đại lý</th><th>Phụ trách</th><th class="num">≤ 30 ngày</th><th class="num">31–60</th><th class="num">61–90</th><th class="num">&gt; 90 ngày</th><th class="num">Tổng nợ</th><th></th></tr></thead><tbody>
                    <?php foreach ($aging as $a): $days = (int) floor((time() - strtotime($a['oldest'])) / 86400); ?>
                        <tr><td><a class="t" href="<?= e(url('ql', ['e' => 'customers', 'id' => $a['id']])) ?>"><b><?= e($a['name']) ?></b></a><br><small class="muted"><?= num($a['orders']) ?> đơn · đơn cũ nhất <?= num($days) ?> ngày<?= $a['phone'] ? ' · ' . e($a['phone']) : '' ?></small></td>
                            <td><?= e($nm[$a['owner']] ?? '—') ?></td>
                            <?php foreach (['b30' => '', 'b60' => 'warn', 'b90' => 'bad', 'b90p' => 'bad'] as $k => $tone): ?><td class="num <?= $a[$k] > 0 ? $tone : 'muted' ?>"><?= $a[$k] > 0 ? e(money_short($a[$k])) : '—' ?></td><?php endforeach; ?>
                            <td class="num"><b><?= e(money_short($a['debt'])) ?></b></td>
                            <td><a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1, 'title' => 'Thu công nợ ' . $a['name'] . ': ' . vnd($a['debt']), 'priority' => $a['b60'] + $a['b90'] + $a['b90p'] > 0 ? 'Cao' : 'Bình thường', 'deadline' => date('Y-m-d\TH:i', strtotime('+2 day 17:00')), 'description' => 'Khách còn nợ ' . vnd($a['debt']) . ' trên ' . $a['orders'] . ' đơn, đơn cũ nhất từ ' . date('d/m/Y', strtotime($a['oldest'])) . '. Liên hệ thu tiền, cập nhật "Đã thanh toán" trên đơn khi khách trả.', 'back' => url('tai-chinh') . '#tuoi-no'] + ($a['owner'] ? ['assignee' => (string) $a['owner']] : []))) ?>">Nhắc thu</a></td></tr>
                    <?php endforeach; ?>
                    <tr class="sum"><td><b>Tổng</b></td><td></td><?php foreach (['b30', 'b60', 'b90', 'b90p'] as $k): ?><td class="num"><b><?= e(money_short($sum[$k])) ?></b></td><?php endforeach; ?><td class="num"><b><?= e(money_short($sum['debt'])) ?></b></td><td></td></tr>
                    </tbody></table></div>
                </section>
            <?php endif; ?>
            <?= table_panel($info['table'], 'file') ?>
            <div class="row c2">
                <?= list_panel($info['side'], 'clock', 'clock') ?>
                <section class="panel">
                    <?= ph('target', 'Chỉ số tài chính', data_tag(isset($info['ratios']))) ?>
                    <div class="hbars">
                        <?php foreach ($info['ratios'] ?? [] as [$n, $v, $note]): ?>
                            <div style="grid-template-columns:minmax(0,1fr) 120px 52px"><span><?= e($n) ?><br><small class="muted"><?= e($note) ?></small></span><?= $v === null ? '<span class="muted" style="font-size:12px">chưa có dữ liệu</span>' : bar(min(100, max(0, $v)), 'gold') ?><b><?= $v === null ? '—' : num($v, 1) . '%' ?></b></div>
                        <?php endforeach; ?>
                        <?php if (!isset($info['ratios'])): ?><p class="muted">Chưa kết nối cơ sở dữ liệu.</p><?php endif; ?>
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

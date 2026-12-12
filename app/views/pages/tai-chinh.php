<?php /** @var array $info @var array $user */ $c = $info['chart'] ?? ['title' => 'Thu chi theo tháng', 'labels' => [], 'values' => []]; ?>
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

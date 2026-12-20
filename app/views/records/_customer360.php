<?php
/** Hồ sơ khách 360° (khung bên phải khi mở 1 khách hàng). @var array $row */
try { $cv = CustomerView::data($row); } catch (Throwable) { return; }
$r = $cv['rhythm'];
$tone = ['late' => 'bad', 'due' => 'warn', 'one' => 'info', 'ok' => 'ok', 'none' => 'info'][$r['state']];
$back = $_SERVER['REQUEST_URI'] ?? '';
$pf = ['customer_name' => $row['name'], 'phone' => $row['phone'] ?? '', 'customer_id' => $row['id']];
$platforms = ['tiktok' => 'TikTok Shop', 'shopee' => 'Shopee', 'facebook' => 'Facebook', 'zalo' => 'Zalo OA'];
?>
<section class="panel c360">
    <?= ph('target', 'Chăm sóc khách 360°') ?>
    <?php if (trim((string) ($row['alert_note'] ?? '')) !== ''): ?><p class="cust-alert"><?= icon('pin', 'ico xs') ?> <?= e((string) $row['alert_note']) ?></p><?php endif; ?>
    <div class="c360-kpi">
        <div><small>Số đơn</small><b><?= num($r['orders']) ?></b></div>
        <div><small>TB / đơn</small><b><?= $r['orders'] ? e(vnd($r['avg'])) : '—' ?></b></div>
        <div><small>Mua gần nhất</small><b><?= $r['last'] ? e(date('d/m/Y', strtotime($r['last']))) : '—' ?></b></div>
        <div><small>Chu kỳ mua</small><b><?= $r['cycle'] ? $r['cycle'] . ' ngày' : '—' ?></b></div>
    </div>
    <p class="c360-note"><?= cell_html($tone . '|' . ['late' => 'Trễ mua lại', 'due' => 'Đến hạn mua lại', 'one' => 'Mới mua 1 lần', 'ok' => 'Đều đặn', 'none' => 'Chưa mua'][$r['state']]) ?> <?= e($r['note']) ?></p>
    <?php try { $tier = CustomerView::tiers()['map'][(int) $row['id']] ?? null; } catch (Throwable) { $tier = null; } ?>
    <?php if ($tier): [$tlb, , $thint] = CustomerView::TIERS[$tier]; ?>
        <p class="c360-note"><?= cell_html(['vip' => 'warn', 'than-thiet' => 'ok', 'moi' => 'info', 'ngu-dong' => 'bad'][$tier] . '|Hạng ' . $tlb) ?> <?= e($thint) ?></p>
    <?php endif; ?>
    <?php try { $cr = Credit::status((int) $row['id']); } catch (Throwable) { $cr = null; } ?>
    <?php if ($cr && ($cr['debt'] > 0 || $cr['limit'] > 0)): $over = $cr['limit'] > 0 && $cr['debt'] > $cr['limit']; ?>
        <p class="c360-note"><?= cell_html(($cr['overdue'] > 0 || $over ? 'bad' : ($cr['limit'] > 0 && $cr['debt'] >= 0.8 * $cr['limit'] ? 'warn' : 'info')) . '|Công nợ ' . money_short($cr['debt'])) ?>
            <?= $cr['limit'] > 0 ? e('Hạn mức ' . vnd($cr['limit']) . ' (đã dùng ' . num((int) round($cr['debt'] * 100 / $cr['limit'])) . '%' . ($over ? ', VƯỢT ' . vnd($cr['debt'] - $cr['limit']) : ', còn được nợ ' . vnd($cr['limit'] - $cr['debt'])) . ').') : e('Chưa đặt hạn mức.') ?>
            <?= $cr['overdue'] > 0 ? e(' Quá hạn ' . vnd($cr['overdue']) . ' ở ' . $cr['late_orders'] . ' đơn, trễ nhất ' . $cr['late_days'] . ' ngày (hạn ' . $cr['days'] . ' ngày).') : ($cr['days'] ? e(' Hạn thanh toán ' . $cr['days'] . ' ngày, chưa có nợ quá hạn.') : '') ?></p>
        <?php if ($cr['debt'] > 0): ?><div class="c360-btns"><?= zalo_msg_btn(Credit::reminderText((int) $row['id']), (string) ($row['phone'] ?? ''), 'Nhắc nợ qua Zalo', 'btn-ghost sm', 'customers:' . (int) $row['id'] . ':nhac-no') ?><?php $cn = Contact::note('customers', (int) $row['id'], 'nhac-no'); if ($cn): ?><small class="muted"><?= e('Đã nhắc nợ qua Zalo: ' . mb_substr($cn, 8)) ?></small><?php endif; ?></div><?php endif; ?>
        <?php if ($cr['overdue'] > 0 && Perm::can('cong-viec')): ?>
            <div class="c360-btns"><a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1, 'title' => 'Nhắc thu nợ quá hạn ' . vnd($cr['overdue']) . ' - ' . $row['name'], 'assignee' => $row['owner'] ?: null, 'deadline' => date('Y-m-d 17:00'), 'priority' => 'Cao', 'back' => $back])) ?>"><?= icon('wallet', 'ico xs') ?> Giao việc thu nợ</a></div>
        <?php endif; ?>
    <?php endif; ?>
    <?php if (!empty($row['next_contact'])): $hd = (int) floor((strtotime((string) $row['next_contact']) - strtotime('today')) / 86400); ?>
        <p class="c360-note"><?= cell_html(($hd <= 0 ? 'warn' : 'info') . '|Hẹn liên hệ ' . date('d/m', strtotime((string) $row['next_contact']))) ?> <?= e($hd < 0 ? 'Đã quá hẹn ' . -$hd . ' ngày, gọi / nhắn khách ngay.' : ($hd === 0 ? 'Hẹn hôm nay.' : 'Còn ' . $hd . ' ngày.')) ?> <small class="muted">Ghi cuộc gọi (có / không hẹn mới) thì ngày hẹn tự cập nhật.</small></p>
    <?php endif; ?>
    <?php $bdc = null; if (!empty($row['birthday'])) { foreach (Birthdays::customers(null, 366) as $x) { if ($x['id'] === (int) $row['id']) { $bdc = $x; break; } } } ?>
    <?php if ($bdc): ?>
        <p class="c360-note"><?= cell_html(($bdc['in'] <= 3 ? 'warn' : 'info') . '|Sinh nhật ' . date('d/m', strtotime($bdc['birthday']))) ?> <?= e(Birthdays::when($bdc) . ($bdc['age'] ? ', tròn ' . $bdc['age'] . ' tuổi' : '')) ?>.</p>
    <?php endif; ?>
    <div class="c360-btns">
        <?php if ($cv['phone'] !== ''): ?>
            <a class="btn-ghost sm" href="tel:<?= e($cv['phone']) ?>"><?= icon('phone', 'ico xs') ?> Gọi</a>
            <a class="btn-ghost sm" href="https://zalo.me/<?= e($cv['phone']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('chat', 'ico xs') ?> Zalo</a>
        <?php endif; ?>
        <?php if (in_array($r['state'], ['late', 'due', 'one'], true) && Perm::can('cong-viec')): ?>
            <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1, 'title' => 'Gọi chăm sóc ' . $row['name'] . ($cv['phone'] ? ' (' . $cv['phone'] . ')' : '') . ' - mời mua lại', 'assignee' => $row['owner'] ?: null, 'deadline' => date('Y-m-d 17:00'), 'priority' => $r['state'] === 'late' ? 'Cao' : 'Bình thường', 'back' => $back])) ?>"><?= icon('tasks', 'ico xs') ?> Giao việc gọi khách</a>
        <?php endif; ?>
        <?php if ($bdc && $bdc['in'] <= 7): ?><?= zalo_msg_btn(CustomerView::birthdayText((string) $row['name']), (string) ($row['phone'] ?? ''), 'Chúc sinh nhật qua Zalo', 'btn-ghost sm', 'customers:' . (int) $row['id'] . ':sinh-nhat') ?><?php endif; ?>
        <?php if (in_array($cv['rhythm']['state'] ?? '', ['due', 'late'], true)): ?><?= zalo_msg_btn(CustomerView::rebuyText((int) $row['id']), (string) ($row['phone'] ?? ''), 'Hỏi nhập thêm qua Zalo', 'btn-ghost sm', 'customers:' . (int) $row['id'] . ':mua-lai') ?><?php endif; ?>
        <?php if ($bdc && $bdc['in'] <= 7 && Perm::can('cong-viec')): ?>
            <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1, 'title' => 'Chúc mừng sinh nhật ' . $row['name'] . ($cv['phone'] ? ' (' . $cv['phone'] . ')' : '') . ' + tặng ưu đãi', 'assignee' => $row['owner'] ?: null, 'deadline' => date('Y-m-d 10:00', strtotime('+' . $bdc['in'] . ' day')), 'back' => $back])) ?>"><?= icon('gift', 'ico xs') ?> Giao việc chúc sinh nhật</a>
        <?php endif; ?>
        <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'cskh_cases', 'new' => 1, 'back' => $back] + array_filter($pf))) ?>"><?= icon('plus', 'ico xs') ?> Phiếu CSKH</a>
        <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'deals', 'new' => 1, 'customer_id' => $row['id'], 'back' => $back])) ?>"><?= icon('plus', 'ico xs') ?> Cơ hội</a>
    </div>
    <form class="c360-call" id="goi" method="post" action="<?= e(url('kh-goi', ['id' => $row['id']])) ?>"><?= csrf_field() ?>
        <h4 class="c360-h">Ghi lại cuộc gọi</h4>
        <div class="c360-call-row">
            <select name="kq" required aria-label="Kết quả"><option value="">Kết quả…</option><?php foreach (CallLog::OUTCOMES as $o): ?><option><?= e($o) ?></option><?php endforeach; ?></select>
            <input type="date" name="hen" min="<?= date('Y-m-d') ?>" title="Hẹn gọi lại (tạo việc cho bạn)" aria-label="Hẹn gọi lại">
        </div>
        <div class="c360-call-row"><input name="ghi_chu" maxlength="300" placeholder="Khách nói gì? (tuỳ chọn)"><button class="btn-ghost sm" type="submit"><?= icon('phone', 'ico xs') ?> Lưu</button></div>
        <small class="muted">Chọn ngày ở ô bên phải nếu hẹn gọi lại: CRM tạo việc nhắc bạn đúng ngày đó.</small>
        <?php $calls = CallLog::recent((int) $row['id']); if ($calls): $cn2 = Users::names(); ?>
            <ul class="list">
                <?php foreach ($calls as $cl): ?><li><?= icon('phone') ?><span class="t"><?= e(mb_substr((string) $cl['body'], 2)) ?><br><small class="muted"><?= e(($cn2[$cl['username']] ?? $cl['username']) . ' · ' . date('d/m H:i', strtotime((string) $cl['created_at']))) ?></small></span></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </form>
    <?php if ($cv['deals']): ?>
        <h4 class="c360-h">Cơ hội đang mở</h4>
        <ul class="list">
            <?php foreach ($cv['deals'] as $d): ?>
                <li><?= icon('target') ?><a class="t" href="<?= e(url('ql', ['e' => 'deals', 'id' => $d['id']])) ?>"><?= e($d['name']) ?><br><small class="muted"><?= e(vnd((float) $d['value'])) ?></small></a><?= cell_html((Records::tone((string) $d['stage']) ?? 'info') . '|' . $d['stage']) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <h4 class="c360-h">Phiếu CSKH<?= $cv['openCases'] ? ' · <span class="gold">' . $cv['openCases'] . ' đang mở</span>' : '' ?></h4>
    <ul class="list">
        <?php foreach ($cv['cases'] as $cs): ?>
            <li><?= icon('headset') ?><a class="t" href="<?= e(url('ql', ['e' => 'cskh_cases', 'id' => $cs['id']])) ?>"><?= e($cs['title']) ?><br><small class="muted"><?= e($cs['code']) ?> · <?= e(date('d/m/Y', strtotime($cs['created_at']))) ?></small></a><?= cell_html((Records::tone((string) $cs['status']) ?? 'info') . '|' . $cs['status']) ?></li>
        <?php endforeach; ?>
        <?php if (!$cv['cases']): ?><li class="muted">Chưa có phiếu CSKH nào.</li><?php endif; ?>
    </ul>
    <?php if ($cv['convs']): ?>
        <h4 class="c360-h">Hội thoại có số của khách</h4>
        <ul class="list">
            <?php foreach ($cv['convs'] as $c): ?>
                <li><?= icon('chat') ?><a class="t" href="<?= e(url('tin-nhan-kh', ['tab' => $c['platform'], 'a' => $c['account'], 'c' => $c['id']])) ?>"><?= e($c['buyer_name'] ?: 'Khách') ?><br><small class="muted"><?= e($platforms[$c['platform']] ?? $c['platform']) ?><?= $c['last_time'] ? ' · ' . e(date('d/m H:i', (int) $c['last_time'])) : '' ?></small></a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

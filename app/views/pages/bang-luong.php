<?php
/** @var array $user @var array $info */
$can = Payroll::canSee();
$ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($_GET['thang'] ?? '')) ? (string) $_GET['thang'] : date('Y-m');
$err = null;
try {
    $rows = $can ? Payroll::month($ym) : [];
    $slips = Payroll::slips((string) $user['username']);
} catch (Throwable $e) {
    $rows = $slips = [];
    $err = $e->getMessage();
}
$flash = flash('rec');
$prev = date('Y-m', strtotime($ym . '-01 -1 month'));
$next = date('Y-m', strtotime($ym . '-01 +1 month'));
$isNow = $ym === date('Y-m');
$past = $ym < date('Y-m');
$open = array_filter($rows, static fn ($r) => !$r['locked']);
$sum = static fn (string $k) => array_sum(array_column($rows, $k));
$noSalary = array_filter($rows, static fn ($r) => $r['salary'] <= 0 && !$r['locked']);
$mv = static fn ($v) => (float) $v ? number_format((float) $v, 0, ',', '.') : '';
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="dash lr att">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('wallet') ?></span>
            <div><h1>Bảng lương</h1><p class="muted"><?= $can ? 'Lương tự tính: lương cơ bản × ngày được trả / ngày công chuẩn (vắng không phép bị trừ, nghỉ phép đã duyệt vẫn được trả) + hoa hồng bán hàng + phụ cấp + thưởng − phạt đi trễ − khấu trừ. Chốt lương tạo phiếu chi Chờ duyệt cho từng người.' : 'Phiếu lương các tháng đã chốt của bạn.' ?></p></div></div>
        <?php if ($can): ?>
        <div class="lr-filter" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <a class="btn-ghost sm" href="<?= e(url('bang-luong', ['thang' => $prev])) ?>"><?= icon('arrow-left', 'ico sm') ?> Tháng trước</a>
            <b>Tháng <?= e(date('m/Y', strtotime($ym . '-01'))) ?><?= $isNow ? ' (tạm tính)' : '' ?></b>
            <?php if (!$isNow): ?><a class="btn-ghost sm" href="<?= e(url('bang-luong', ['thang' => $next])) ?>">Tháng sau <?= icon('arrow-right', 'ico sm') ?></a><?php endif; ?>
        </div>
        <?php endif; ?>
    </section>
    <?php require APP_PATH . '/views/records/_flash.php'; ?>
    <?php if ($err !== null): ?><section class="panel"><p class="bad">Chưa đọc được bảng lương: <?= e($err) ?></p></section></div><?php return; endif; ?>

    <?php if ($can): ?>
    <div class="row c4">
        <?= kpi('wallet', 'Tổng thực nhận', money_short($sum('net')), '', num(count($rows)) . ' người') ?>
        <?= kpi('coins', 'Lương ngày công', money_short($sum('base')), '', 'chuẩn ' . num(Payroll::stdDays($ym)) . ' ngày công') ?>
        <?= kpi('trending', 'Hoa hồng + thưởng + phụ cấp', money_short($sum('commission') + $sum('bonus') + $sum('allowance')), '', 'hoa hồng ' . money_short($sum('commission'))) ?>
        <?= kpi('check', 'Đã chốt', num(count($rows) - count($open)) . '/' . num(count($rows)), '', $open ? num(count($open)) . ' người chưa chốt' : 'đã chốt hết') ?>
    </div>
    <?php if ($noSalary): ?>
        <section class="panel"><p class="muted" style="margin:0"><?= icon('bell', 'ico sm gold') ?> <?= num(count($noSalary)) ?> người chưa có "Lương cơ bản" trong hồ sơ nhân sự: <?php $i = 0; foreach ($noSalary as $r): ?><?= $i++ ? ', ' : '' ?><a href="<?= e(url('ql', ['e' => 'employees', 'id' => $r['emp_id'], 'sua' => 1])) ?>"><?= e($r['name']) ?></a><?php endforeach; ?>.</p></section>
    <?php endif; ?>

    <section class="panel" id="bang">
        <?= ph('wallet', 'Lương tháng ' . date('m/Y', strtotime($ym . '-01')), data_tag(true), $isNow ? '(tạm tính đến hôm nay, ngày chưa tới chưa bị trừ)' : '') ?>
        <form method="post" action="<?= e(url('bang-luong-luu')) ?>" id="bl-form"><?= csrf_field() ?><input type="hidden" name="thang" value="<?= e($ym) ?>"></form>
        <div class="tbl-wrap"><table class="tbl bl-tbl">
            <thead><tr><th>Nhân viên</th><th class="num">Lương cơ bản</th><th class="num">Ngày trả</th><th class="num">Lương ngày công</th><th class="num">Hoa hồng</th><th class="num">Phụ cấp</th><th class="num">Thưởng</th><th class="num">Phạt trễ</th><th class="num">Khấu trừ</th><th class="num">Đã tạm ứng</th><th class="num">Thực nhận</th><th>Ghi chú</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($rows as $r): $u = e($r['user']); $lk = $r['locked']; ?>
                <tr>
                    <td><a href="<?= e(url('cham-cong', ['thang' => $ym, 'nguoi' => $r['user']])) ?>#chi-tiet"><b><?= e($r['name']) ?></b></a><br><small class="muted"><?= e($r['position']) ?></small></td>
                    <td class="num"><?= $r['salary'] > 0 ? e(vnd($r['salary'])) : '<span class="muted">chưa có</span>' ?></td>
                    <td class="num" title="Có mặt <?= (int) $r['present'] ?> · nghỉ phép <?= (int) $r['leave'] ?> · vắng <?= (int) $r['absent'] ?> · trễ <?= (int) $r['late'] ?> lần"><?= num($r['paid_days']) ?>/<?= num($r['std']) ?><?= $r['absent'] ? '<br><small class="bad">vắng ' . num($r['absent']) . '</small>' : '' ?></td>
                    <td class="num"><?= e(vnd($r['base'])) ?></td>
                    <td class="num"><?= $r['commission'] ? e(vnd($r['commission'])) : '—' ?></td>
                    <?php foreach (['allowance', 'bonus'] as $k): ?>
                        <td class="num"><?php if ($lk): ?><?= $r[$k] ? e(vnd($r[$k])) : '—' ?><?php else: ?><input form="bl-form" class="bl-in" name="r[<?= $u ?>][<?= $k ?>]" value="<?= e($mv($r[$k])) ?>" inputmode="numeric" placeholder="0"><?php endif; ?></td>
                    <?php endforeach; ?>
                    <td class="num"><?= $r['late_fine'] ? '<span class="bad">−' . e(vnd($r['late_fine'])) . '</span><br><small class="muted">' . num($r['late']) . ' lần</small>' : '—' ?></td>
                    <td class="num"><?php if ($lk): ?><?= $r['deduction'] ? '−' . e(vnd($r['deduction'])) : '—' ?><?php else: ?><input form="bl-form" class="bl-in" name="r[<?= $u ?>][deduction]" value="<?= e($mv($r['deduction'])) ?>" inputmode="numeric" placeholder="0"><?php endif; ?></td>
                    <td class="num"><?= ($r['advance'] ?? 0) ? '<span class="bad">−' . e(vnd($r['advance'])) . '</span>' : '—' ?></td>
                    <td class="num"><b class="gold"><?= e(vnd($r['net'])) ?></b></td>
                    <td><?php if ($lk): ?><small><?= e($r['note']) ?></small><?php else: ?><input form="bl-form" class="bl-note" name="r[<?= $u ?>][note]" value="<?= e($r['note']) ?>" maxlength="255" placeholder="VD: phụ cấp xăng xe"><?php endif; ?></td>
                    <td><?php if ($lk): ?>
                        <span class="pill green" title="Chốt lúc <?= e(date('d/m H:i', strtotime($r['locked_at']))) ?>">Đã chốt</span>
                        <?php if ($r['tx_id']): ?><a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'transactions', 'id' => $r['tx_id']])) ?>">Phiếu chi</a><?php endif; ?>
                        <a class="btn-ghost sm" href="<?= e(url('in-phieu-luong', ['thang' => $ym, 'u' => $r['user']])) ?>" target="_blank" rel="noopener" title="In phiếu lương gửi nhân viên">In phiếu</a>
                        <form method="post" action="<?= e(url('bang-luong-mo')) ?>" style="display:inline"><?= csrf_field() ?><input type="hidden" name="thang" value="<?= e($ym) ?>"><input type="hidden" name="nguoi" value="<?= $u ?>"><button class="btn-ghost sm" type="submit" title="Huỷ phiếu chi chưa trả và sửa lại">Mở lại</button></form>
                    <?php else: ?><span class="muted">Chưa chốt</span><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="13" class="muted" style="text-align:center;padding:18px">Chưa có nhân sự gắn tài khoản đăng nhập. Mở Hồ sơ nhân sự, chọn "Tài khoản đăng nhập" và điền "Lương cơ bản".</td></tr><?php endif; ?>
            </tbody>
            <?php if ($rows): ?><tfoot><tr><th>Tổng</th><th></th><th></th><th class="num"><?= e(vnd($sum('base'))) ?></th><th class="num"><?= e(vnd($sum('commission'))) ?></th><th class="num"><?= e(vnd($sum('allowance'))) ?></th><th class="num"><?= e(vnd($sum('bonus'))) ?></th><th class="num"><?= e(vnd($sum('late_fine'))) ?></th><th class="num"><?= e(vnd($sum('deduction'))) ?></th><th class="num"><?= e(vnd($sum('advance'))) ?></th><th class="num"><b class="gold"><?= e(vnd($sum('net'))) ?></b></th><th colspan="2"></th></tr></tfoot><?php endif; ?>
        </table></div>
        <?php if ($open): ?>
        <div class="bl-actions">
            <label>Phạt đi trễ (đ/lần) <input form="bl-form" class="bl-in" name="late_fine" value="<?= e($mv(Payroll::lateFine())) ?>" inputmode="numeric" placeholder="0 = không phạt"></label>
            <button form="bl-form" class="btn-ghost sm" type="submit"><?= icon('check', 'ico sm') ?> Lưu &amp; tính lại</button>
            <form method="post" action="<?= e(url('bang-luong-chot')) ?>"><?= csrf_field() ?><input type="hidden" name="thang" value="<?= e($ym) ?>">
                <button class="btn-gold" type="submit" <?= $isNow ? 'title="Tháng chưa hết: nên chốt sau ngày cuối tháng"' : '' ?>><?= icon('wallet', 'ico sm') ?> Chốt lương <?= num(count($open)) ?> người</button>
            </form>
        </div>
        <p class="muted" style="font-size:12.5px;margin:10px 0 0">Ngày công chuẩn theo giờ làm ở trang Chấm công (Chủ nhật nghỉ<?= Attendance::conf()['sat'] ? '' : ', thứ 7 nghỉ' ?>). Hoa hồng lấy từ Kinh doanh › Thành tích bán hàng. Chốt lương: mỗi người 1 phiếu chi "Lương & thưởng" Chờ duyệt (CFO duyệt khi chuyển khoản), số liệu dòng đó được giữ nguyên, người nhận được thông báo phiếu lương.<?= $isNow ? ' Tháng đang chạy nên chốt sau ngày cuối tháng.' : '' ?></p>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="panel" id="phieu-luong">
        <?= ph('idcard', 'Phiếu lương của tôi', '<a class="more" href="' . e(url('ql', ['e' => 'approvals', 'new' => 1, 'kind' => Payroll::ADVANCE, 'title' => 'Tạm ứng lương tháng ' . date('m/Y'), 'back' => url('bang-luong') . '#phieu-luong'])) . '">' . icon('plus', 'ico xs') . ' Xin tạm ứng lương</a>', '(các tháng đã chốt)') ?>
        <?php try { $myAdv = Records::query("SELECT title, amount, status, created_at FROM ka_approvals WHERE kind = ? AND created_by = ? AND created_at >= ? ORDER BY id DESC", [Payroll::ADVANCE, (string) $user['username'], date('Y-m-01')]); } catch (Throwable) { $myAdv = []; } if ($myAdv): ?>
            <p class="muted" style="margin:0 0 10px;font-size:13px">Tạm ứng tháng này: <?php foreach ($myAdv as $i => $a): ?><?= $i ? ' · ' : '' ?><?= e(vnd((float) $a['amount'])) ?> (<?= e($a['status']) ?>, <?= e(date('d/m', strtotime((string) $a['created_at']))) ?>)<?php endforeach; ?>. Khoản đã duyệt được trừ vào lương tháng.</p>
        <?php endif; ?>
        <?php if (!$slips): ?><p class="muted" style="margin:0">Chưa có phiếu lương nào được chốt.</p><?php endif; ?>
        <div class="bl-slips">
        <?php foreach ($slips as $s): ?>
            <details class="bl-slip"<?= $s === $slips[0] ? ' open' : '' ?>>
                <summary><b>Tháng <?= e(date('m/Y', strtotime($s['ym'] . '-01'))) ?></b><span class="gold"><?= e(vnd($s['net'])) ?></span></summary>
                <dl>
                    <dt>Lương cơ bản</dt><dd><?= e(vnd($s['salary'])) ?></dd>
                    <dt>Ngày được trả</dt><dd><?= num($s['paid_days']) ?>/<?= num($s['std']) ?> (có mặt <?= num($s['present']) ?>, nghỉ phép <?= num($s['leave']) ?>, vắng <?= num($s['absent']) ?>)</dd>
                    <dt>Lương ngày công</dt><dd><?= e(vnd($s['base'])) ?></dd>
                    <?php if ($s['commission']): ?><dt>Hoa hồng bán hàng</dt><dd>+<?= e(vnd($s['commission'])) ?></dd><?php endif; ?>
                    <?php if ($s['allowance']): ?><dt>Phụ cấp</dt><dd>+<?= e(vnd($s['allowance'])) ?></dd><?php endif; ?>
                    <?php if ($s['bonus']): ?><dt>Thưởng</dt><dd>+<?= e(vnd($s['bonus'])) ?></dd><?php endif; ?>
                    <?php if ($s['late_fine']): ?><dt>Phạt đi trễ (<?= num($s['late']) ?> lần)</dt><dd>−<?= e(vnd($s['late_fine'])) ?></dd><?php endif; ?>
                    <?php if ($s['deduction']): ?><dt>Khấu trừ</dt><dd>−<?= e(vnd($s['deduction'])) ?></dd><?php endif; ?>
                    <?php if (!empty($s['advance'])): ?><dt>Đã tạm ứng</dt><dd>−<?= e(vnd($s['advance'])) ?></dd><?php endif; ?>
                    <?php if ($s['note']): ?><dt>Ghi chú</dt><dd><?= e($s['note']) ?></dd><?php endif; ?>
                    <dt><b>Thực nhận</b></dt><dd><b class="gold"><?= e(vnd($s['net'])) ?></b></dd>
                </dl>
                <a class="btn-ghost sm" href="<?= e(url('in-phieu-luong', ['thang' => $s['ym']])) ?>" target="_blank" rel="noopener"><?= icon('file', 'ico xs') ?> In / lưu PDF</a>
            </details>
        <?php endforeach; ?>
        </div>
    </section>
</div>

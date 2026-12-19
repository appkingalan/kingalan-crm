<?php
/** @var array $user @var array $info */
$mgr = Attendance::canManage();
$me = (string) $user['username'];
$ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($_GET['thang'] ?? '')) ? (string) $_GET['thang'] : date('Y-m');
$who = $mgr && isset($_GET['nguoi']) ? (string) $_GET['nguoi'] : null;
$err = null;
try {
    $c = Attendance::conf();
    $mine = Attendance::row($me, date('Y-m-d'));
    $board = $mgr ? Attendance::today() : [];
    $month = Attendance::month($ym, $mgr ? null : $me);
    $detail = null;
    if ($mgr && $who !== null) {
        $detail = Attendance::month($ym, $who)[0] ?? null;
    } elseif (!$mgr) {
        $detail = $month[0] ?? null;
        $who = $me;
    }
    $rowsOf = [];
    if ($detail) {
        $st = Attendance::db()->prepare('SELECT * FROM ka_attendance WHERE username = ? AND att_date BETWEEN ? AND ?');
        $st->execute([$who, $ym . '-01', date('Y-m-t', strtotime($ym . '-01'))]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $rowsOf[$r['att_date']] = $r;
        }
    }
} catch (Throwable $e) {
    $err = $e->getMessage();
}
$flash = flash('rec');
$hm = static fn ($v) => $v ? date('H:i', strtotime((string) $v)) : '—';
$prev = date('Y-m', strtotime($ym . '-01 -1 month'));
$next = date('Y-m', strtotime($ym . '-01 +1 month'));
$isNow = $ym === date('Y-m');
$stLabel = ['ok' => ['ok', 'Đúng giờ'], 'late' => ['warn', 'Đi trễ'], 'absent' => ['bad', 'Chưa vào ca'], 'wait' => ['', 'Chưa đến giờ'], 'leave' => ['info', 'Nghỉ phép']];
$codeInfo = ['X' => ['ok', 'Đủ công'], 'T' => ['warn', 'Đi trễ'], 'S' => ['warn', 'Về sớm'], 'P' => ['info', 'Nghỉ phép'], 'V' => ['bad', 'Vắng không phép'], '' => ['', '']];
$dow = ['', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="dash lr att">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('clock') ?></span>
            <div><h1>Chấm công</h1><p class="muted">Bấm "Vào ca" khi bắt đầu làm và "Ra ca" khi về. Giờ làm <?= e($c['start'] ?? '') ?> – <?= e($c['end'] ?? '') ?>, cho trễ <?= num($c['grace'] ?? 0) ?> phút, <?= !empty($c['sat']) ? 'làm cả thứ 7' : 'nghỉ thứ 7' ?>, nghỉ Chủ nhật. Ngày nghỉ phép đã duyệt không tính vắng.</p></div></div>
        <form class="lr-filter" method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <a class="btn-ghost sm" href="<?= e(url('cham-cong', array_filter(['thang' => $prev, 'nguoi' => $mgr ? $who : null]))) ?>"><?= icon('arrow-left', 'ico sm') ?> Tháng trước</a>
            <b>Tháng <?= e(date('m/Y', strtotime($ym . '-01'))) ?></b>
            <?php if (!$isNow): ?><a class="btn-ghost sm" href="<?= e(url('cham-cong', array_filter(['thang' => $next, 'nguoi' => $mgr ? $who : null]))) ?>">Tháng sau <?= icon('arrow-right', 'ico sm') ?></a><?php endif; ?>
            <?php if ($mgr): ?><a class="btn-ghost sm" href="<?= e(url('cham-cong-csv', ['thang' => $ym])) ?>"><?= icon('download', 'ico sm') ?> Xuất bảng công</a><?php endif; ?>
            <a class="btn-ghost sm" href="<?= e(url('bang-luong', ['thang' => $ym]) . (Payroll::canSee() ? '' : '#phieu-luong')) ?>"><?= icon('wallet', 'ico sm') ?> <?= Payroll::canSee() ? 'Bảng lương' : 'Phiếu lương' ?></a>
        </form>
    </section>
    <?php require APP_PATH . '/views/records/_flash.php'; ?>
    <?php if ($err !== null): ?><section class="panel"><p class="bad">Chưa đọc được chấm công: <?= e($err) ?></p></section></div><?php return; endif; ?>

    <section class="panel att-me">
        <?= ph('clock', 'Hôm nay của tôi', '<span class="muted">' . e($dow[(int) date('N')] . ', ' . date('d/m/Y')) . '</span>') ?>
        <div class="att-me-row">
            <div class="att-t"><small>Vào ca</small><b><?= e($hm($mine['in_at'] ?? null)) ?></b><?php if ($mine && ($l = Attendance::late(date('Y-m-d'), $mine['in_at']))): ?><span class="pill red">trễ <?= num($l) ?> phút</span><?php endif; ?></div>
            <div class="att-t"><small>Ra ca</small><b><?= e($hm($mine['out_at'] ?? null)) ?></b><?php if ($mine && ($s = Attendance::early(date('Y-m-d'), $mine['out_at']))): ?><span class="pill red">sớm <?= num($s) ?> phút</span><?php endif; ?></div>
            <div class="att-t"><small>Giờ làm</small><b><?= $mine && $mine['in_at'] ? num(Attendance::hours($mine['in_at'], $mine['out_at'] ?: date('Y-m-d H:i:s')), 1) : '0' ?></b></div>
            <form method="post" action="<?= e(url('cham-cong-bam')) ?>"><?= csrf_field() ?>
                <button class="btn-gold" type="submit"><?= icon('clock', 'ico sm') ?> <?= !$mine || !$mine['in_at'] ? 'Vào ca' : ($mine['out_at'] ? 'Cập nhật giờ ra ca' : 'Ra ca') ?></button>
            </form>
        </div>
        <?php if ($mine && $mine['note']): ?><p class="muted" style="margin:8px 0 0;font-size:12.5px">Quản lý đã chỉnh: <?= e($mine['note']) ?></p><?php endif; ?>
    </section>

    <?php if ($mgr): $cnt = array_count_values(array_column($board, 'status')); ?>
    <div class="row c4">
        <?= kpi('check', 'Đã vào ca hôm nay', num(($cnt['ok'] ?? 0) + ($cnt['late'] ?? 0)) . '/' . num(count($board)), '', num($cnt['late'] ?? 0) . ' người đi trễ') ?>
        <?= kpi('clock', 'Chưa vào ca', num($cnt['absent'] ?? 0), '', Attendance::workday(date('Y-m-d')) ? 'sau ' . date('H:i', strtotime($c['start']) + 60 * $c['grace']) : 'hôm nay là ngày nghỉ') ?>
        <?= kpi('calendar', 'Nghỉ phép hôm nay', num($cnt['leave'] ?? 0), '', 'đơn đã duyệt') ?>
        <?= kpi('chart', 'Lượt trễ tháng này', num(array_sum(array_column($month, 'late'))), '', num(array_sum(array_column($month, 'late_min'))) . ' phút') ?>
    </div>
    <section class="panel" id="hom-nay">
        <?= ph('users', 'Hôm nay cả công ty', data_tag(true), '(' . count($board) . ' người)') ?>
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>Nhân viên</th><th>Trạng thái</th><th>Vào ca</th><th>Ra ca</th><th style="text-align:right">Giờ làm</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($board as $r): [$tone, $lb] = $stLabel[$r['status']]; $rw = $r['row']; ?>
                <tr>
                    <td><a href="<?= e(url('cham-cong', ['thang' => date('Y-m'), 'nguoi' => $r['user']])) ?>"><b><?= e($r['name']) ?></b></a></td>
                    <td><?= $tone ? cell_html($tone . '|' . $lb . ($r['late'] ? ' ' . $r['late'] . ' phút' : '')) : '<span class="muted">' . e($lb) . '</span>' ?></td>
                    <td><?= e($hm($rw['in_at'] ?? null)) ?></td>
                    <td><?= e($hm($rw['out_at'] ?? null)) ?><?= $r['early'] ? ' <small class="bad">sớm ' . num($r['early']) . "'</small>" : '' ?></td>
                    <td style="text-align:right"><?= $rw && $rw['in_at'] ? num(Attendance::hours($rw['in_at'], $rw['out_at'] ?: date('Y-m-d H:i:s')), 1) : '—' ?></td>
                    <td style="text-align:right"><a class="btn-ghost sm" href="<?= e(url('cham-cong', ['thang' => date('Y-m'), 'nguoi' => $r['user']])) ?>#chi-tiet">Chi tiết</a></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$board): ?><tr><td colspan="6" class="muted" style="text-align:center;padding:18px">Chưa có nhân sự gắn tài khoản đăng nhập.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>

    <section class="panel" id="thang">
        <?= ph('calendar', 'Bảng công tháng ' . date('m/Y', strtotime($ym . '-01')), data_tag(true), '(tính đến hôm nay)') ?>
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>Nhân viên</th><th style="text-align:right">Ngày công</th><th style="text-align:right">Đi trễ</th><th style="text-align:right">Về sớm</th><th style="text-align:right">Quên ra ca</th><th style="text-align:right">Vắng không phép</th><th style="text-align:right">Nghỉ phép</th><th style="text-align:right">Giờ làm</th></tr></thead>
            <tbody>
            <?php foreach ($month as $r): ?>
                <tr>
                    <td><a href="<?= e(url('cham-cong', ['thang' => $ym, 'nguoi' => $r['user']])) ?>#chi-tiet"><b><?= e($r['name']) ?></b></a></td>
                    <td style="text-align:right"><b><?= num($r['present']) ?></b>/<?= num($r['work']) ?></td>
                    <td style="text-align:right"><?= $r['late'] ? '<span class="bad">' . num($r['late']) . '</span> <small class="muted">(' . num($r['late_min']) . "')</small>" : '0' ?></td>
                    <td style="text-align:right"><?= num($r['early']) ?></td>
                    <td style="text-align:right"><?= $r['no_out'] ? '<span class="bad">' . num($r['no_out']) . '</span>' : '0' ?></td>
                    <td style="text-align:right"><?= $r['absent'] ? '<span class="bad">' . num($r['absent']) . '</span>' : '0' ?></td>
                    <td style="text-align:right"><?= num($r['leave']) ?></td>
                    <td style="text-align:right"><?= num($r['hours'], 1) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php endif; ?>

    <?php if ($detail): ?>
    <section class="panel" id="chi-tiet">
        <?= ph('idcard', ($mgr ? $detail['name'] . ' · ' : 'Công của tôi · ') . 'tháng ' . date('m/Y', strtotime($ym . '-01')), '<span class="pill gold">' . num($detail['present']) . '/' . num($detail['work']) . ' ngày công</span>') ?>
        <div class="att-cal">
            <?php for ($k = 1; $k < (int) date('N', strtotime($ym . '-01')); $k++): ?><div class="att-blank"></div><?php endfor; ?>
            <?php foreach ($detail['days'] as $d => $code): [$tone, $lb] = $codeInfo[$code]; $rw = $rowsOf[$d] ?? null; ?>
                <div class="att-day <?= e($tone) ?><?= Attendance::workday($d) ? '' : ' off' ?>" title="<?= e($lb . ($rw && $rw['note'] ? ' · ' . $rw['note'] : '')) ?>">
                    <small><?= e($dow[(int) date('N', strtotime($d))]) ?> <?= e(date('d', strtotime($d))) ?></small>
                    <b class="full"><?= $rw && $rw['in_at'] ? e($hm($rw['in_at']) . ($rw['out_at'] ? '–' . $hm($rw['out_at']) : ' → chưa ra')) : e($lb ?: '·') ?></b>
                    <b class="short"><?= e($code !== '' ? $code : ($rw && $rw['in_at'] ? '✓' : '·')) ?></b>
                    <?php if ($rw && $rw['edited_by']): ?><i title="<?= e('Sửa bởi ' . $rw['edited_by'] . ': ' . $rw['note']) ?>">✎</i><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <p class="muted" style="font-size:12.5px;margin:10px 0 0">X đủ công · T đi trễ · S về sớm · P nghỉ phép · V vắng không phép.<br>Đi trễ <?= num($detail['late']) ?> lần (<?= num($detail['late_min']) ?> phút) · về sớm <?= num($detail['early']) ?> · quên ra ca <?= num($detail['no_out']) ?> · vắng không phép <?= num($detail['absent']) ?> · nghỉ phép <?= num($detail['leave']) ?> · <?= num($detail['hours'], 1) ?> giờ làm.</p>
        <?php if ($mgr): ?>
        <form class="att-fix" method="post" action="<?= e(url('cham-cong-sua')) ?>"><?= csrf_field() ?>
            <input type="hidden" name="nguoi" value="<?= e($who) ?>">
            <b>Sửa / bù giờ</b>
            <label>Ngày <input type="date" name="ngay" required value="<?= e(min(date('Y-m-d'), date('Y-m-t', strtotime($ym . '-01')))) ?>" min="<?= e($ym) ?>-01" max="<?= e(date('Y-m-d')) ?>"></label>
            <label>Vào <input type="time" name="vao" value="<?= e($c['start']) ?>"></label>
            <label>Ra <input type="time" name="ra" value="<?= e($c['end']) ?>"></label>
            <label class="grow">Lý do <input type="text" name="ly_do" required maxlength="200" placeholder="VD: quên bấm, đi gặp khách"></label>
            <button class="btn-ghost sm" type="submit">Lưu</button>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($mgr): ?>
    <section class="panel" id="cai-dat">
        <?= ph('settings', 'Giờ làm việc', '', '(áp dụng cả công ty)') ?>
        <form class="att-fix" method="post" action="<?= e(url('cham-cong-cai')) ?>"><?= csrf_field() ?>
            <label>Bắt đầu <input type="time" name="start" value="<?= e($c['start']) ?>" required></label>
            <label>Kết thúc <input type="time" name="end" value="<?= e($c['end']) ?>" required></label>
            <label>Cho trễ (phút) <input type="number" name="grace" min="0" max="120" value="<?= (int) $c['grace'] ?>"></label>
            <label class="chk"><input type="checkbox" name="sat" value="1" <?= $c['sat'] ? 'checked' : '' ?>> Làm thứ 7</label>
            <button class="btn-ghost sm" type="submit">Lưu giờ làm</button>
        </form>
    </section>
    <?php endif; ?>
</div>

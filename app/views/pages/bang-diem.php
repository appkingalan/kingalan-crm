<?php
/** @var array $user @var array $info */
$mgr = Perm::isManager();
$mon = Scorecard::monday(preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['tuan'] ?? '')) ? (string) $_GET['tuan'] : date('Y-m-d'));
$err = null;
try {
    $rows = Scorecard::week($mon, $mgr ? null : (string) $user['username']);
} catch (Throwable $e) {
    $rows = [];
    $err = $e->getMessage();
}
$depts = Records::ready() ? Records::options('departments') : [];
$fd = (int) ($_GET['pb'] ?? 0);
if ($fd) {
    $rows = array_values(array_filter($rows, static fn ($r) => (int) $r['department_id'] === $fd));
}
$active = array_filter($rows, static fn ($r) => $r['done'] + $r['overdue'] + $r['checkin'] + $r['live_sec'] + $r['actions'] > 0);
$sum = static fn (string $k) => array_sum(array_column($rows, $k));
$prev = date('Y-m-d', strtotime($mon . ' -7 day'));
$next = date('Y-m-d', strtotime($mon . ' +7 day'));
$isNow = $mon === Scorecard::monday(date('Y-m-d'));
$medal = ['🥇', '🥈', '🥉'];
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="dash lr">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('trophy') ?></span>
            <div><h1>Bảng điểm tuần</h1><p class="muted">Tự tính từ dữ liệu thật trong CRM: công việc xong đúng hạn / trễ, việc đang trễ hạn, điểm danh chào cờ, giờ live và mức độ dùng CRM. Sáng thứ Hai CEO nhận bảng điểm tuần trước.</p></div></div>
        <form class="lr-filter" method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <input type="hidden" name="p" value="bang-diem">
            <a class="btn-ghost sm" href="<?= e(url('bang-diem', ['tuan' => $prev, 'pb' => $fd ?: null])) ?>"><?= icon('arrow-left', 'ico sm') ?> Tuần trước</a>
            <b>Tuần <?= e(date('d/m', strtotime($mon))) ?> – <?= e(date('d/m/Y', strtotime($mon . ' +6 day'))) ?></b>
            <?php if (!$isNow): ?><a class="btn-ghost sm" href="<?= e(url('bang-diem', ['tuan' => $next, 'pb' => $fd ?: null])) ?>">Tuần sau <?= icon('arrow-right', 'ico sm') ?></a><a class="btn-ghost sm" href="<?= e(url('bang-diem')) ?>">Tuần này</a><?php endif; ?>
            <input type="hidden" name="tuan" value="<?= e($mon) ?>">
            <?php if ($mgr && $depts): ?>
                <select name="pb" onchange="this.form.submit()"><option value="">Tất cả phòng ban</option><?php foreach ($depts as $id => $n): ?><option value="<?= (int) $id ?>" <?= $fd === (int) $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
            <?php endif; ?>
        </form>
    </section>
    <?php if ($err !== null): ?><section class="panel"><p class="bad">Chưa tính được bảng điểm: <?= e($err) ?></p></section></div><?php return; endif; ?>

    <div class="row c4">
        <?= kpi('check', 'Việc hoàn thành', num($sum('done')), '', num($sum('on_time')) . ' đúng hạn') ?>
        <?= kpi('clock', 'Việc đang trễ hạn', num($sum('overdue')), '', num($sum('open')) . ' việc đang mở') ?>
        <?= kpi('flag', 'Lượt điểm danh', num($sum('checkin')), '', 'chào cờ trong tuần') ?>
        <?= kpi('video', 'Giờ live', num($sum('live_sec') / 3600, 1), '', 'từ Phòng Live') ?>
    </div>

    <section class="panel">
        <?= ph('trophy', $mgr ? 'Xếp hạng nhân viên' : 'Điểm của tôi', data_tag(true), '(' . count($active) . ' người có hoạt động)') ?>
        <div class="tbl-wrap"><table class="tbl">
            <thead><tr><th>#</th><th>Nhân viên</th><th style="text-align:right">Điểm</th><th style="text-align:right">Xong đúng hạn</th><th style="text-align:right">Xong trễ</th><th style="text-align:right">Đang trễ hạn</th><th style="text-align:right">Điểm danh</th><th style="text-align:right">Giờ live</th><th style="text-align:right">Thao tác CRM</th></tr></thead>
            <tbody>
            <?php $i = 0; foreach ($rows as $r): $on = $r['done'] + $r['overdue'] + $r['checkin'] + $r['live_sec'] + $r['actions'] > 0; $i++; ?>
                <tr class="<?= $on ? '' : 'muted' ?>">
                    <td><?= $on && $i <= 3 && $mgr ? $medal[$i - 1] : $i ?></td>
                    <td><a href="<?= e(url('ho-so', ['u' => $r['username']])) ?>"><b><?= e($r['name']) ?></b></a><br><small class="muted"><?= e($r['role']) ?></small></td>
                    <td style="text-align:right"><b class="gold" style="font-size:16px"><?= num($r['score']) ?></b></td>
                    <td style="text-align:right"><?= num($r['on_time']) ?></td>
                    <td style="text-align:right"><?= num($r['late_done']) ?></td>
                    <td style="text-align:right"><?= $r['overdue'] ? '<a class="bad" href="' . e(url('ql', ['e' => 'tasks', 'assignee' => $r['username']])) . '">' . num($r['overdue']) . '</a>' : '0' ?></td>
                    <td style="text-align:right"><?= num($r['checkin']) ?></td>
                    <td style="text-align:right"><?= $r['live_sec'] ? num($r['live_sec'] / 3600, 1) : '—' ?></td>
                    <td style="text-align:right"><?= num($r['actions']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="9" class="muted" style="text-align:center;padding:18px">Chưa có nhân viên có tài khoản đăng nhập.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
        <p class="muted" style="font-size:12.5px;margin:10px 0 0"><?= e(Scorecard::FORMULA) ?> Việc xong tính theo lúc chuyển sang "Hoàn thành"; giờ live chỉ tính người live đã gắn tài khoản trong Phòng Live.</p>
    </section>
    <section class="panel lr-ai">
        <span class="lr-ai-t"><?= icon('bot', 'ico sm gold') ?> Hỏi KA AI</span>
        <button type="button" class="btn-ghost sm" data-ai-ask="Ai đang có nhiều việc trễ hạn nhất và nên xử lý thế nào?">Ai đang có nhiều việc trễ hạn nhất?</button>
        <button type="button" class="btn-ghost sm" data-ai-ask="Gợi ý cách khen thưởng và nhắc nhở nhân viên dựa trên bảng điểm tuần này">Gợi ý khen thưởng / nhắc nhở</button>
    </section>
</div>

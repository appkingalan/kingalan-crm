<?php
/**
 * Báo cáo nhanh (đầu trang ?p=bao-cao), chia đôi:
 *  - Trái: tổng doanh số tháng (mọi kênh, số thật) và % mục tiêu CEO đặt (ka_settings rev_target_YYYY-MM).
 *  - Phải: việc cần xử lý hôm nay: nhân viên báo (work_reports), báo việc (cập nhật công việc hôm nay), nhắc nhở (hạn hôm nay / quá hạn, lịch, chờ duyệt, CSKH).
 * CEO / quản trị thấy toàn công ty; người khác chỉ thấy việc gửi cho mình, mình giao hoặc mình tạo.
 * @var array $user
 */
$qToday = date('Y-m-d');
$qM0 = date('Y-m-01');
$qYm = date('Y-m');
$qDays = Metrics::dailyAll($qM0, $qToday);
$qRev = array_sum($qDays);
$qRevT = (float) ($qDays[$qToday] ?? 0);
$qRevY = date('j') > 1 ? (float) ($qDays[date('Y-m-d', strtotime('-1 day'))] ?? 0) : (float) (Metrics::dailyAll(date('Y-m-d', strtotime('-1 day')), date('Y-m-d', strtotime('-1 day')))[date('Y-m-d', strtotime('-1 day'))] ?? 0);
$qTarget = (float) Settings::get('rev_target_' . $qYm, '0');
$qDim = (int) date('t');
$qElapsed = ((int) date('j') - 1) + ((int) date('G') * 60 + (int) date('i')) / 1440; // số ngày đã trôi qua (tính cả phần hôm nay)
$qPct = $qTarget > 0 ? 100 * $qRev / $qTarget : null;
$qPace = 100 * $qElapsed / $qDim; // % tháng đã qua
$qProj = $qElapsed > 0.25 ? $qRev / $qElapsed * $qDim : null;
$qLeftDays = $qDim - (int) date('j') + 1;
$qNeed = $qTarget > 0 ? max(0.0, ($qTarget - $qRev) / max(1, $qLeftDays)) : null;
$qCh = ['Đơn tay (đại lý / sỉ)' => Metrics::offline($qM0, $qToday)['rev']];
foreach (Metrics::byMonth(strtotime($qM0)) as $n => $byM) { $qCh[$n] = (float) ($byM[$qYm] ?? 0); }
arsort($qCh);
$qGoals = Records::ready() ? Records::query("SELECT id, name, target, current, deadline, status FROM ka_goals WHERE target > 0 AND status <> 'Hoàn thành' ORDER BY pillar = 'Tài chính' DESC, deadline IS NULL, deadline LIMIT 3") : [];
// Luỹ kế thực tế và đường mục tiêu theo ngày (cho biểu đồ)
$qCum = []; $qRun = 0.0; $qLine = [];
for ($i = 1; $i <= $qDim; $i++) {
    $d = date('Y-m-') . sprintf('%02d', $i);
    if ($d <= $qToday) { $qRun += (float) ($qDays[$d] ?? 0); $qCum[] = round($qRun); } else { $qCum[] = null; }
    $qLine[] = $qTarget > 0 ? round($qTarget * $i / $qDim) : null;
}
$qMoney = static fn (float $v): string => num(round($v)) . 'đ';

// ---- Việc cần xử lý hôm nay
$qMe = Perm::me()['username'];
$qAdmin = Perm::isAdmin();
$qNames = [];
foreach (Users::all() as $u) { $qNames[$u['username']] = $u['name']; }
$qWho = static fn (?string $un): string => $un ? ($qNames[$un] ?? $un) : '';
$qRows = static fn (string $sql, array $p = []): array => Records::ready() ? Records::query($sql, $p) : [];

$qRepWhere = $qAdmin ? '1=1' : '(t.receiver = ? OR t.created_by = ?)';
$qRepP = $qAdmin ? [] : [$qMe, $qMe];
$qReports = $qRows("SELECT t.* FROM ka_work_reports t WHERE t.status <> 'Đã xử lý' AND $qRepWhere
    ORDER BY FIELD(t.priority,'Khẩn cấp','Cao','Bình thường','Thấp'), t.created_at DESC LIMIT 8", $qRepP);
$qRepCount = (int) ($qRows("SELECT COUNT(*) n FROM ka_work_reports t WHERE t.status <> 'Đã xử lý' AND $qRepWhere", $qRepP)[0]['n'] ?? 0);
$qRepToday = (int) ($qRows("SELECT COUNT(*) n FROM ka_work_reports t WHERE t.report_date = CURDATE() AND $qRepWhere", $qRepP)[0]['n'] ?? 0);

$qTaskScope = $qAdmin ? '1=1' : '(t.assignee = ? OR t.created_by = ?)';
$qTaskP = $qAdmin ? [] : [$qMe, $qMe];
// Báo việc: bình luận cập nhật trên công việc hôm nay + việc xong / chờ duyệt hôm nay
$qUpd = $qRows("SELECT * FROM (
        (SELECT 'cmt' k, t.id, t.title, c.username who, c.body, c.created_at at, t.status FROM ka_comments c JOIN ka_tasks t ON t.id = c.record_id
            WHERE c.entity = 'tasks' AND c.created_at >= CURDATE() AND $qTaskScope)
        UNION ALL
        (SELECT 'st', t.id, t.title, t.assignee, '', t.updated_at, t.status FROM ka_tasks t
            WHERE t.status IN ('Hoàn thành','Chờ duyệt') AND t.updated_at >= CURDATE() AND $qTaskScope)
    ) x ORDER BY at DESC LIMIT 8", array_merge($qTaskP, $qTaskP));

// Nhắc nhở: việc đến hạn hôm nay / quá hạn, lịch hôm nay, đề xuất chờ duyệt, phiếu CSKH đến hạn
$qRem = [];
// Lấy riêng việc quá hạn và việc đến hạn hôm nay, để nhiều việc quá hạn không đẩy mất việc hôm nay khỏi danh sách.
$qDue = "SELECT t.id, t.title, t.deadline, t.assignee, t.priority FROM ka_tasks t WHERE t.status NOT IN ('Hoàn thành','Tạm dừng') AND $qTaskScope";
foreach (array_merge(
    $qRows("$qDue AND t.deadline < CURDATE() ORDER BY t.deadline LIMIT 8", $qTaskP),
    $qRows("$qDue AND t.deadline >= CURDATE() AND t.deadline < CURDATE() + INTERVAL 1 DAY ORDER BY t.deadline LIMIT 8", $qTaskP)
) as $r) {
    $late = strtotime((string) $r['deadline']) < time();
    $qRem[] = ['tag' => $late ? 'Quá hạn' : 'Hạn hôm nay', 'cls' => $late ? 'bad' : 'warn', 'title' => $r['title'], 'sub' => $qWho($r['assignee']) . ' · hạn ' . date('H:i d/m', strtotime((string) $r['deadline'])), 'url' => url('ql', ['e' => 'tasks', 'id' => $r['id']]), 'sort' => $late ? 0 : 1];
}
foreach ($qRows("SELECT id, title, start_at, location FROM ka_events WHERE start_at >= CURDATE() AND start_at < CURDATE() + INTERVAL 1 DAY ORDER BY start_at LIMIT 6") as $r) {
    $qRem[] = ['tag' => 'Lịch ' . date('H:i', strtotime((string) $r['start_at'])), 'cls' => 'info', 'title' => $r['title'], 'sub' => (string) $r['location'], 'url' => url('ql', ['e' => 'events', 'id' => $r['id']]), 'sort' => 2];
}
foreach ($qRows('SELECT t.id, t.title, t.amount, t.created_by, t.level FROM ka_approvals t WHERE t.status = \'Chờ duyệt\'' . ($qAdmin ? '' : ' AND t.approver = ?') . ' ORDER BY FIELD(t.level,\'Khẩn cấp\',\'Cao\',\'Bình thường\'), t.created_at LIMIT 6', $qAdmin ? [] : [$qMe]) as $r) {
    $qRem[] = ['tag' => 'Chờ duyệt', 'cls' => 'gold', 'title' => $r['title'], 'sub' => $qWho($r['created_by']) . ($r['amount'] ? ' · ' . vnd((float) $r['amount']) : ''), 'url' => url('ql', ['e' => 'approvals', 'id' => $r['id']]), 'sort' => 1];
}
foreach ($qRows("SELECT t.id, t.code, t.title, t.assignee, t.due_date FROM ka_cskh_cases t WHERE t.status NOT IN ('Đã giải quyết','Đóng') AND t.due_date IS NOT NULL AND t.due_date <= CURDATE()"
        . ($qAdmin ? '' : ' AND (t.assignee = ? OR t.created_by = ?)') . ' ORDER BY t.due_date LIMIT 5', $qAdmin ? [] : [$qMe, $qMe]) as $r) {
    $qRem[] = ['tag' => 'CSKH', 'cls' => 'warn', 'title' => $r['code'] . ' · ' . $r['title'], 'sub' => $qWho($r['assignee']) . ' · hạn ' . date('d/m', strtotime((string) $r['due_date'])), 'url' => url('ql', ['e' => 'cskh_cases', 'id' => $r['id']]), 'sort' => 1];
}
usort($qRem, static fn ($a, $b) => $a['sort'] <=> $b['sort']);
$qTot = $qRepCount + count($qUpd) + count($qRem);
$qAgo = static function (string $at): string {
    $s = time() - strtotime($at);
    return $s < 60 ? 'vừa xong' : ($s < 3600 ? intdiv($s, 60) . ' phút trước' : ($s < 86400 ? intdiv($s, 3600) . ' giờ trước' : date('d/m', strtotime($at))));
};
?>
<div class="qr-split">
    <!-- Trái: doanh số và mục tiêu -->
    <section class="panel qr-sales">
        <header class="qr-head">
            <h2><?= icon('coins') ?> Doanh số tháng <?= date('m/Y') ?></h2>
            <?= data_tag(true, 'Số thật mọi kênh') ?>
        </header>
        <div class="qr-sales-top">
            <div class="qr-gauge">
                <?= ka_chart('qr-gauge', ['type' => 'doughnut',
                    'data' => ['labels' => ['Đã đạt', 'Còn thiếu'], 'datasets' => [['label' => 'Mục tiêu', 'fmt' => 'vnd',
                        'data' => $qTarget > 0 ? [min($qRev, $qTarget), max(0, $qTarget - $qRev)] : [1],
                        'backgroundColor' => $qTarget > 0 ? ['#f2c351', 'rgba(255,255,255,.07)'] : ['rgba(255,255,255,.07)'], 'borderWidth' => 0, 'hoverOffset' => 4]]],
                    'center' => ['big' => $qPct === null ? '—' : num($qPct, $qPct < 10 ? 1 : 0) . '%', 'small' => $qPct === null ? 'Chưa đặt mục tiêu' : 'mục tiêu đã đạt'],
                    'options' => ['cutout' => '78%', 'rotation' => -120, 'circumference' => 240, 'plugins' => ['legend' => ['display' => false], 'tooltip' => ['enabled' => $qTarget > 0]]]], 190) ?>
            </div>
            <div class="qr-nums">
                <small>Tổng doanh số tháng (khách trả, mọi kênh)</small>
                <strong><?= e($qMoney($qRev)) ?></strong>
                <span>Mục tiêu: <b><?= $qTarget > 0 ? e($qMoney($qTarget)) : 'chưa đặt' ?></b></span>
                <?php if ($qTarget > 0): ?>
                    <div class="qr-bar"><i style="width:<?= round(min(100, $qPct), 1) ?>%"></i><em style="left:<?= round(min(100, $qPace), 1) ?>%" title="Tiến độ thời gian"></em></div>
                    <span class="<?= $qPct >= $qPace ? 'up' : 'down' ?> qr-pace"><?= $qPct >= $qPace ? '▲ Vượt tiến độ ' : '▼ Chậm tiến độ ' ?><?= num(abs($qPct - $qPace), 1) ?>% (đã qua <?= num($qPace, 0) ?>% thời gian tháng)</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="qr-mini">
            <div><small>Hôm nay</small><b><?= e(money_short($qRevT)) ?></b><span class="muted">hôm qua <?= e(money_short($qRevY)) ?></span></div>
            <div><small>Dự kiến cả tháng</small><b><?= $qProj === null ? '—' : e(money_short($qProj)) ?></b><span class="muted"><?= $qProj !== null && $qTarget > 0 ? num(100 * $qProj / $qTarget, 0) . '% mục tiêu' : 'theo tốc độ hiện tại' ?></span></div>
            <div><small>Cần bán / ngày</small><b><?= $qNeed === null ? '—' : e(money_short($qNeed)) ?></b><span class="muted"><?= $qLeftDays ?> ngày còn lại (cả hôm nay)</span></div>
            <div><small>Còn thiếu</small><b><?= $qTarget > 0 ? e(money_short(max(0, $qTarget - $qRev))) : '—' ?></b><span class="muted"><?= $qTarget > 0 && $qRev >= $qTarget ? 'đã đạt mục tiêu' : 'để đạt mục tiêu' ?></span></div>
        </div>
        <?= ka_chart('qr-cum', ['type' => 'line', 'data' => ['labels' => array_map(static fn ($i) => sprintf('%02d', $i), range(1, $qDim)), 'datasets' => array_values(array_filter([
            ['label' => 'Doanh số luỹ kế', 'fmt' => 'vnd', 'data' => $qCum, 'borderColor' => '#f2c351', 'backgroundColor' => 'rgba(242,195,81,.14)', 'fill' => true, 'borderWidth' => 2.5],
            $qTarget > 0 ? ['label' => 'Đường mục tiêu', 'fmt' => 'vnd', 'data' => $qLine, 'borderColor' => 'rgba(154,166,194,.7)', 'backgroundColor' => 'rgba(154,166,194,.7)', 'borderDash' => [6, 5], 'borderWidth' => 1.5] : null,
        ]))], 'options' => ['scales' => ['x' => ['ticks' => ['maxTicksLimit' => 10]], 'y' => ['beginAtZero' => true, 'fmt' => 'vnd']]]], 170) ?>
        <ul class="qr-ch">
            <?php $qChT = array_sum($qCh); $ci = 0; foreach ($qCh as $n => $v): ?>
                <li><i style="background:<?= KA_COLORS[$ci++ % count(KA_COLORS)] ?>"></i><span><?= e($n) ?></span><b><?= e(money_short($v)) ?></b><em><?= $qChT > 0 ? num(100 * $v / $qChT, 0) : 0 ?>%</em></li>
            <?php endforeach; ?>
        </ul>
        <?php if ($qGoals): ?>
            <div class="qr-goals">
                <h4><?= icon('target', 'ico sm') ?> Mục tiêu chiến lược</h4>
                <?php foreach ($qGoals as $g): $gp = min(100, 100 * (float) $g['current'] / (float) $g['target']); ?>
                    <a href="<?= e(url('ql', ['e' => 'goals', 'id' => $g['id']])) ?>"><span><?= e($g['name']) ?></span><b><?= num($gp, 0) ?>%</b><?= bar($gp, 'gold') ?></a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if (Perm::isAdmin()): ?>
            <form method="post" action="<?= e(url('bc-muc-tieu')) ?>" class="qr-target">
                <?= csrf_field() ?><input type="hidden" name="ym" value="<?= e($qYm) ?>">
                <label><?= icon('target', 'ico sm') ?> Mục tiêu doanh số tháng <?= date('m/Y') ?></label>
                <input name="target" value="<?= $qTarget > 0 ? e(number_format($qTarget, 0, ',', '.')) : '' ?>" placeholder="VD: 3.000.000.000" data-num inputmode="numeric">
                <button class="btn-gold sm"><?= icon('check', 'ico sm') ?> Lưu</button>
            </form>
        <?php endif; ?>
    </section>

    <!-- Phải: việc cần xử lý hôm nay -->
    <section class="panel qr-todo" data-tabs>
        <header class="qr-head">
            <h2><?= icon('tasks') ?> Việc cần xử lý hôm nay</h2>
            <span class="qr-count"><?= num($qTot) ?> việc</span>
        </header>
        <nav class="bh-tabs wide qr-tabs">
            <button type="button" class="on" data-tab="rep">Nhân viên báo <b><?= num($qRepCount) ?></b></button>
            <button type="button" data-tab="upd">Báo việc <b><?= num(count($qUpd)) ?></b></button>
            <button type="button" data-tab="rem">Nhắc nhở <b><?= num(count($qRem)) ?></b></button>
        </nav>
        <div class="qr-pane" data-pane="rep">
            <p class="qr-hint muted"><?= num($qRepToday) ?> báo cáo gửi hôm nay · <?= num($qRepCount) ?> chưa xử lý xong</p>
            <ul class="qr-list">
                <?php foreach ($qReports as $r): ?>
                    <li><a href="<?= e(url('ql', ['e' => 'work_reports', 'id' => $r['id']])) ?>">
                        <span class="qr-tag <?= $r['status'] === 'Mới' ? 'gold' : 'info' ?>"><?= e($r['status']) ?></span>
                        <span class="qr-t"><b><?= e($r['title']) ?></b><small><?= e($qWho($r['created_by'])) ?> · <?= e($r['kind']) ?><?= $r['receiver'] ? ' → ' . e($qWho($r['receiver'])) : '' ?><?= $r['due_date'] ? ' · trước ' . e(date('d/m', strtotime((string) $r['due_date']))) : '' ?></small></span>
                        <span class="qr-when"><?= in_array($r['priority'], ['Cao', 'Khẩn cấp'], true) ? '<em class="bad">' . e($r['priority']) . '</em>' : '' ?><?= e($qAgo((string) $r['created_at'])) ?></span>
                    </a></li>
                <?php endforeach; ?>
                <?php if (!$qReports): ?><li class="qr-empty">Chưa có báo cáo nào cần xử lý.</li><?php endif; ?>
            </ul>
            <div class="qr-actions">
                <a class="btn-gold sm" href="<?= e(url('ql', ['e' => 'work_reports', 'new' => 1])) ?>"><?= icon('plus', 'ico sm') ?> Gửi báo cáo / báo việc</a>
                <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'work_reports'])) ?>">Tất cả báo cáo</a>
            </div>
        </div>
        <div class="qr-pane" data-pane="upd" hidden>
            <p class="qr-hint muted">Cập nhật trên công việc hôm nay: bình luận tiến độ, việc chuyển Chờ duyệt / Hoàn thành.</p>
            <ul class="qr-list">
                <?php foreach ($qUpd as $r): ?>
                    <li><a href="<?= e(url('ql', ['e' => 'tasks', 'id' => $r['id']])) ?>">
                        <span class="qr-tag <?= $r['k'] === 'cmt' ? 'info' : ($r['status'] === 'Hoàn thành' ? 'ok' : 'gold') ?>"><?= $r['k'] === 'cmt' ? 'Cập nhật' : e($r['status']) ?></span>
                        <span class="qr-t"><b><?= e($r['title']) ?></b><small><?= e($qWho($r['who'])) ?><?= $r['body'] !== '' ? ': ' . e(mb_strimwidth(strip_tags((string) $r['body']), 0, 90, '…')) : '' ?></small></span>
                        <span class="qr-when"><?= e($qAgo((string) $r['at'])) ?></span>
                    </a></li>
                <?php endforeach; ?>
                <?php if (!$qUpd): ?><li class="qr-empty">Hôm nay chưa có cập nhật công việc.</li><?php endif; ?>
            </ul>
            <div class="qr-actions">
                <a class="btn-gold sm" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1])) ?>"><?= icon('plus', 'ico sm') ?> Giao việc mới</a>
                <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'tasks'])) ?>">Danh sách công việc</a>
            </div>
        </div>
        <div class="qr-pane" data-pane="rem" hidden>
            <p class="qr-hint muted">Việc quá hạn / đến hạn hôm nay, lịch hôm nay, đề xuất chờ duyệt, phiếu CSKH đến hạn.</p>
            <ul class="qr-list">
                <?php foreach ($qRem as $r): ?>
                    <li><a href="<?= e($r['url']) ?>">
                        <span class="qr-tag <?= e($r['cls']) ?>"><?= e($r['tag']) ?></span>
                        <span class="qr-t"><b><?= e($r['title']) ?></b><?php if ($r['sub'] !== ''): ?><small><?= e($r['sub']) ?></small><?php endif; ?></span>
                    </a></li>
                <?php endforeach; ?>
                <?php if (!$qRem): ?><li class="qr-empty">Không có việc đến hạn hay chờ duyệt hôm nay.</li><?php endif; ?>
            </ul>
            <div class="qr-actions">
                <a class="btn-ghost sm" href="<?= e(url('phe-duyet')) ?>">Phê duyệt</a>
                <a class="btn-ghost sm" href="<?= e(url('lich-lam-viec')) ?>">Lịch làm việc</a>
            </div>
        </div>
    </section>
</div>
<script>
document.querySelectorAll('.qr-todo[data-tabs]').forEach(function (box) {
    box.querySelectorAll('.qr-tabs button').forEach(function (b) {
        b.addEventListener('click', function () {
            box.querySelectorAll('.qr-tabs button').forEach(function (x) { x.classList.toggle('on', x === b); });
            box.querySelectorAll('[data-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== b.getAttribute('data-tab'); });
        });
    });
});
</script>

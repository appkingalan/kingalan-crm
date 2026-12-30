<?php
/** KPI & khối lượng việc: nhân viên tự điền theo ngày / tuần / tháng, báo cáo kết quả; lead duyệt, xem cả đội. */
[$ky, $start] = WorkKpi::period($_GET['ky'] ?? null, $_GET['ngay'] ?? null);
$meU = (string) Perm::me()['username'];
$team = WorkKpi::team();
$queue = WorkKpi::queue();
$tab = (string) (is_string($_GET['kt'] ?? null) ? $_GET['kt'] : '');
if (!in_array($tab, ['toi', 'duyet', 'doi'], true) || ($tab === 'doi' && !$team)) {
    $tab = $queue ? 'duyet' : (Perm::isManager() ? 'doi' : 'toi');
}
$link = static fn (array $q): string => url('du-an', $q + ['kt' => $tab, 'ky' => $ky, 'ngay' => $start]) . '#kpi';
$cur = WorkKpi::start($ky, date('Y-m-d'));
$names = Users::names();
$depts = Records::options('departments');
$ava = static fn (string $u): string => Avatar::html($u, Auth::initials($names[$u] ?? $u), 'avatar sm');
$pill = static fn (string $s): string => '<em class="pill ' . WorkKpi::STATES[$s][0] . '">' . e(WorkKpi::STATES[$s][1]) . '</em>';
$prog = static function (array $p): string {
    $c = WorkKpi::pct($p);
    return (float) $p['target'] > 0 ? '<div class="kp-prog">' . bar($c, $c >= 100 ? 'green' : 'yellow') . '<b>' . num($c) . '%</b></div>' : '';
};
?>
<section class="panel kp" id="kpi" data-kpi data-ky="<?= e($ky) ?>" data-ngay="<?= e($start) ?>">
    <div class="gv-head">
        <div><h2><?= icon('target') ?> KPI & khối lượng việc</h2>
            <p class="muted">Mỗi người tự điền việc và chỉ tiêu của mình, làm xong thì báo cáo kết quả, lead duyệt.</p></div>
    </div>
    <div class="kp-bar">
        <nav class="pj-tabs" aria-label="Xem">
            <a class="<?= $tab === 'toi' ? 'on' : '' ?>" href="<?= e($link(['kt' => 'toi'])) ?>">Của tôi</a>
            <?php if ($team || $queue): ?><a class="<?= $tab === 'duyet' ? 'on' : '' ?>" href="<?= e($link(['kt' => 'duyet'])) ?>">Chờ tôi duyệt<?= $queue ? ' (' . count($queue) . ')' : '' ?></a><?php endif; ?>
            <?php if ($team): ?><a class="<?= $tab === 'doi' ? 'on' : '' ?>" href="<?= e($link(['kt' => 'doi'])) ?>">Cả đội</a><?php endif; ?>
        </nav>
        <?php if ($tab !== 'duyet'): ?>
            <div class="kp-when">
                <nav class="pj-tabs" aria-label="Kỳ"><?php foreach (WorkKpi::PERIODS as $k => $l): ?><a class="<?= $k === $ky ? 'on' : '' ?>" href="<?= e($link(['ky' => $k, 'ngay' => $start <= date('Y-m-d') && $cur === $start ? date('Y-m-d') : $start])) ?>"><?= e($l) ?></a><?php endforeach; ?></nav>
                <div class="kp-nav"><a class="icon-btn" href="<?= e($link(['ngay' => WorkKpi::shift($ky, $start, -1)])) ?>" aria-label="Kỳ trước"><?= icon('arrow-left', 'ico sm') ?></a>
                    <b><?= e(WorkKpi::label($ky, $start)) ?></b>
                    <a class="icon-btn" href="<?= e($link(['ngay' => WorkKpi::shift($ky, $start, 1)])) ?>" aria-label="Kỳ sau"><?= icon('arrow-right', 'ico sm') ?></a>
                    <?php if ($start !== $cur): ?><a class="btn-ghost sm" href="<?= e($link(['ngay' => date('Y-m-d')])) ?>">Về hiện tại</a><?php endif; ?></div>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($tab === 'toi'):
        $mine = WorkKpi::plans([$meU], $ky, $start)[$meU] ?? [];
        $res = WorkKpi::results('kpi', array_column($mine, 'id'));
        $tasks = WorkKpi::myTasks();
        $tres = WorkKpi::results('task', array_column($tasks, 'id'));
        $leads = array_map(static fn ($u) => $names[$u] ?? $u, WorkKpi::leadsOf($meU));
        $last = WorkKpi::lastFilled($ky, $start);
    ?>
        <form class="kp-add" data-kp-add>
            <input type="text" name="title" maxlength="190" required placeholder="Việc / chỉ tiêu, VD: Quay video sản phẩm" aria-label="Việc hoặc chỉ tiêu" autocomplete="off">
            <input type="text" name="target" inputmode="decimal" maxlength="30" placeholder="Số lượng" aria-label="Số lượng cần đạt" autocomplete="off">
            <input type="text" name="unit" maxlength="40" list="kp-units" placeholder="Đơn vị" aria-label="Đơn vị" autocomplete="off">
            <datalist id="kp-units"><?php foreach (['video', 'đơn', 'khách', 'cuộc gọi', 'bài đăng', 'giờ live', 'thiết kế', 'triệu đồng', '%'] as $u): ?><option value="<?= e($u) ?>"><?php endforeach; ?></datalist>
            <button type="submit" class="btn-gold"><?= icon('plus', 'ico sm') ?> Thêm</button>
        </form>
        <?php if (!$mine): ?>
            <p class="kp-empty muted">Bạn chưa điền gì cho <?= e(mb_strtolower(WorkKpi::label($ky, $start))) ?>.</p>
        <?php endif; ?>
        <div class="kp-list">
            <?php foreach ($mine as $p): $r = $res[(int) $p['id']][0] ?? null; $open = in_array($p['status'], ['dang', 'lai'], true); ?>
                <article class="kp-line" data-id="<?= (int) $p['id'] ?>">
                    <header><b><?= e($p['title']) ?></b><?= $pill($p['status']) ?></header>
                    <?php if ($p['note'] !== ''): ?><small class="muted"><?= e($p['note']) ?></small><?php endif; ?>
                    <?php if ((float) $p['target'] > 0): ?><div class="kp-num">
                        <?php if ($open): ?><label>Đã làm <input type="text" inputmode="decimal" value="<?= e(str_replace('.', ',', (string) (float) $p['actual'])) ?>" data-kp-so aria-label="Số đã làm"></label><span>/ <?= e(WorkKpi::n((float) $p['target']) . ' ' . $p['unit']) ?></span>
                        <?php else: ?><span><?= e(WorkKpi::amount($p)) ?></span><?php endif; ?>
                        <?= $prog($p) ?></div><?php endif; ?>
                    <?php if ($r): ?><?= view('partials/kpi-report', ['r' => $r]) ?><?php endif; ?>
                    <div class="kp-act">
                        <?php if ($open): ?>
                            <input type="hidden" data-v="title" value="<?= e($p['title']) ?>"><input type="hidden" data-v="target" value="<?= e($p['target'] !== null ? str_replace('.', ',', (string) (float) $p['target']) : '') ?>"><input type="hidden" data-v="unit" value="<?= e($p['unit']) ?>"><input type="hidden" data-v="note" value="<?= e($p['note']) ?>">
                            <button type="button" class="btn-gold sm" data-kp-send="kpi"><?= icon('check', 'ico sm') ?> Báo cáo & hoàn thành</button>
                            <button type="button" class="btn-ghost sm" data-kp-edit>Sửa</button>
                            <?php if (!$r): ?><button type="button" class="btn-ghost sm" data-kp-del>Xoá</button><?php endif; ?>
                        <?php elseif ($p['status'] === 'cho'): ?><button type="button" class="btn-ghost sm" data-kp-back="kpi">Rút lại để sửa</button><?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if ($last !== null): ?><p class="kp-foot"><button type="button" class="btn-ghost sm" data-kp-copy><?= icon('layers', 'ico xs') ?> Chép từ <?= e(mb_strtolower(mb_substr(WorkKpi::label($ky, $last), 0, 1)) . mb_substr(WorkKpi::label($ky, $last), 1)) ?></button></p><?php endif; ?>
        <?php if (!Perm::isAdmin()): ?><p class="muted kp-foot">Người duyệt: <?= e($leads ? implode(', ', $leads) : 'quản trị (phòng của bạn chưa bổ nhiệm trưởng phòng)') ?>.</p><?php endif; ?>

        <?php if ($tasks): ?>
            <h3 class="kp-h"><?= icon('tasks', 'ico sm') ?> Việc được giao cho tôi <small class="muted"><?= num(count($tasks)) ?></small></h3>
            <div class="kp-list<?= count($tasks) > 6 ? ' cut' : '' ?>">
                <?php foreach ($tasks as $t): $wait = $t['status'] === 'Chờ duyệt'; $r = $tres[(int) $t['id']][0] ?? null; $late = !$wait && $t['deadline'] && strtotime((string) $t['deadline']) < time(); ?>
                    <article class="kp-line" data-id="<?= (int) $t['id'] ?>">
                        <header><a href="<?= e(url('ql', ['e' => 'tasks', 'id' => $t['id'], 'back' => url('du-an')])) ?>"><?= e($t['title']) ?></a><?= $r && $r['status'] === 'lai' && !$wait ? $pill('lai') : '<em class="pill ' . ($wait ? 'gold' : 'info') . '">' . e($t['status']) . '</em>' ?></header>
                        <?php if ($t['deadline']): ?><small class="<?= $late ? 'bad' : 'muted' ?>"><?= $late ? 'Trễ hạn ' : 'Hạn ' ?><?= e(date('H:i d/m', strtotime((string) $t['deadline']))) ?></small><?php endif; ?>
                        <?php if ($r): ?><?= view('partials/kpi-report', ['r' => $r]) ?><?php endif; ?>
                        <div class="kp-act"><input type="hidden" data-v="title" value="<?= e($t['title']) ?>">
                            <?php if (!$r || $r['status'] !== 'cho'): ?><button type="button" class="btn-gold sm" data-kp-send="task"><?= icon('check', 'ico sm') ?> Báo cáo & hoàn thành</button>
                            <?php else: ?><button type="button" class="btn-ghost sm" data-kp-back="task">Rút lại để sửa</button><?php endif; ?></div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if (count($tasks) > 6): ?><button type="button" class="gv-more" data-kp-all>Xem thêm <?= num(count($tasks) - 6) ?> việc</button><?php endif; ?>
        <?php endif; ?>

    <?php elseif ($tab === 'duyet'): ?>
        <?php if (!$queue): ?><p class="kp-empty muted">Không có báo cáo nào đang chờ bạn duyệt.</p><?php endif; ?>
        <div class="kp-list">
            <?php foreach (array_slice($queue, 0, 60) as $q): ?>
                <article class="kp-line">
                    <div class="kp-who"><?= $ava($q['user']) ?><span><b><?= e($names[$q['user']] ?? $q['user']) ?></b><small class="muted"><?= e($q['sub']) ?></small></span></div>
                    <header><?php if ($q['kind'] === 'task'): ?><a href="<?= e(url('ql', ['e' => 'tasks', 'id' => $q['id'], 'back' => url('du-an')])) ?>"><?= e($q['title']) ?></a><?php else: ?><b><?= e($q['title']) ?></b><?php endif; ?></header>
                    <?php if ($q['target']): ?><div class="kp-num"><span><?= e($q['target']) ?></span><div class="kp-prog"><?= bar((float) $q['pct'], $q['pct'] >= 100 ? 'green' : 'yellow') ?><b><?= num((float) $q['pct']) ?>%</b></div></div><?php endif; ?>
                    <?php if ($q['report']): ?><?= view('partials/kpi-report', ['r' => $q['report']]) ?><?php else: ?><p class="muted" style="margin:0">Chuyển sang Chờ duyệt mà chưa kèm báo cáo.</p><?php endif; ?>
                    <?= view('partials/kpi-decide', ['kind' => $q['kind'], 'id' => $q['id']]) ?>
                </article>
            <?php endforeach; ?>
        </div>
        <?php if (count($queue) > 60): ?><p class="muted kp-foot">Còn <?= num(count($queue) - 60) ?> báo cáo nữa, duyệt bớt sẽ hiện tiếp.</p><?php endif; ?>

    <?php else:
        $all = WorkKpi::plans(array_keys($team), $ky, $start);
        $res = WorkKpi::results('kpi', array_merge([], ...array_map(static fn ($l) => array_column($l, 'id'), array_values($all))));
        uasort($team, static fn ($a, $b) => [isset($all[$b['username']]), $depts[(int) $a['department_id']] ?? 'zz', $a['name']] <=> [isset($all[$a['username']]), $depts[(int) $b['department_id']] ?? 'zz', $b['name']]);
    ?>
        <div class="kp-tools"><label class="pj-search"><?= icon('search', 'ico sm') ?><input type="search" data-kp-q placeholder="Tìm nhân viên..." aria-label="Tìm nhân viên"></label>
            <span class="muted"><?= num(count($all)) ?>/<?= num(count($team)) ?> người đã điền</span></div>
        <div class="kp-team">
            <?php foreach ($team as $un => $u): $l = $all[$un] ?? []; $n = count($l); $cnt = array_count_values(array_column($l, 'status'));
                $avg = $n ? array_sum(array_map(static fn ($p) => min(100, WorkKpi::pct($p)), $l)) / $n : 0; ?>
                <details class="kp-man<?= $n ? '' : ' none' ?>" data-name="<?= e($u['name']) ?>">
                    <summary><?= $ava((string) $un) ?><span class="kp-man-n"><b><?= e($u['name']) ?></b><small class="muted"><?= e($depts[(int) $u['department_id']] ?? (string) $u['role']) ?></small></span>
                        <?php if ($n): ?><span class="kp-man-c"><?= num($n) ?> dòng<?= !empty($cnt['duyet']) ? ' · ' . num($cnt['duyet']) . ' đã duyệt' : '' ?><?= !empty($cnt['cho']) ? ' · <b class="warn">' . num($cnt['cho']) . ' chờ duyệt</b>' : '' ?></span>
                            <span class="kp-prog"><?= bar($avg, $avg >= 100 ? 'green' : 'yellow') ?><b><?= num($avg) ?>%</b></span>
                        <?php else: ?><span class="kp-man-c muted">Chưa điền</span><?php endif; ?></summary>
                    <?php if ($n): ?><div class="kp-list"><?php foreach ($l as $p): $r = $res[(int) $p['id']][0] ?? null; ?>
                        <article class="kp-line"><header><b><?= e($p['title']) ?></b><?= $pill($p['status']) ?></header>
                            <?php if ((float) $p['target'] > 0): ?><div class="kp-num"><span><?= e(WorkKpi::amount($p)) ?></span><?= $prog($p) ?></div><?php endif; ?>
                            <?php if ($r): ?><?= view('partials/kpi-report', ['r' => $r]) ?><?php endif; ?>
                            <?php if ($p['status'] === 'cho'): ?><?= view('partials/kpi-decide', ['kind' => 'kpi', 'id' => (int) $p['id']]) ?><?php endif; ?></article>
                    <?php endforeach; ?></div><?php else: ?><p class="muted">Chưa điền KPI cho kỳ này.</p><?php endif; ?>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?= view('partials/kpi-dialog') ?>

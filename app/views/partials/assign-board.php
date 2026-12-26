<?php
/** Bảng giao việc theo người. @var int $projectId (0 = mọi dự án) @var list<string> $phases gợi ý giai đoạn của dự án */
$b = AssignBoard::data($projectId);
$meU = (string) Perm::me()['username'];
$max = max(1, ...array_map(static fn ($p) => (int) ($p['work']['open'] ?? 0), $b['people'] ?: [['work' => null]]));
$back = $projectId ? url('du-an', ['id' => $projectId]) : url('du-an');
$task = static function (array $t) use ($projectId, $back): string {
    $late = $t['deadline'] && strtotime((string) $t['deadline']) < time();
    ob_start(); ?>
    <div class="gv-task<?= $late ? ' late' : '' ?><?= in_array($t['priority'], ['Cao', 'Khẩn cấp'], true) ? ' hot' : '' ?>" data-id="<?= (int) $t['id'] ?>" data-user="<?= e($t['assignee']) ?>" data-title="<?= e($t['title']) ?>"<?= $t['_can'] ? ' draggable="true"' : '' ?>>
        <a href="<?= e(url('ql', ['e' => 'tasks', 'id' => $t['id'], 'back' => $back])) ?>" draggable="false"><?= e($t['title']) ?></a>
        <?php if (!$projectId && $t['_project']): ?><small class="gv-pj"><?= e($t['_project']) ?></small><?php endif; ?>
        <div class="gv-meta">
            <?php if ($t['deadline']): ?><span class="<?= $late ? 'bad' : '' ?>"><?= icon('clock', 'ico xs') ?> <?= $late ? 'Trễ ' : '' ?><?= e(date('d/m', strtotime((string) $t['deadline']))) ?></span><?php endif; ?>
            <?php if (in_array($t['priority'], ['Cao', 'Khẩn cấp'], true)): ?><span class="gv-hot"><?= e($t['priority']) ?></span><?php endif; ?>
            <em class="pill <?= e($t['_tone']) ?>" data-gv-state><?= e($t['_state']) ?></em>
            <?php if ($t['_can']): ?><button type="button" class="gv-swap" data-gv-move title="Đổi người làm" aria-label="Đổi người làm"><?= icon('users', 'ico xs') ?></button><?php endif; ?>
        </div>
    </div>
    <?php return (string) ob_get_clean();
};
$due = [
    ['Hôm nay', strtotime('today 17:30')], ['Ngày mai', strtotime('tomorrow 17:30')], ['3 ngày', strtotime('today 17:30 +3 days')],
    ['1 tuần', strtotime('today 17:30 +7 days')], ['Cuối tháng', strtotime('last day of this month 17:30')],
];
$due = array_filter($due, static fn ($d) => $d[1] > time());
?>
<section class="panel gv" id="giao-viec" data-assign-board data-me="<?= e($meU) ?>">
    <div class="gv-head">
        <div><h2><?= icon('assign') ?> Giao việc cho nhân viên</h2>
            <p class="muted">Bấm "Giao việc" ở từng người, hoặc kéo việc từ người này thả sang người khác. Người nhận được báo ngay.</p></div>
        <button type="button" class="btn-gold" data-gv-new=""><?= icon('plus', 'ico sm') ?> Giao việc mới</button>
    </div>
    <div class="gv-tools">
        <label class="pj-search"><?= icon('search', 'ico sm') ?><input type="search" data-gv-q placeholder="Tìm nhân viên..." aria-label="Tìm nhân viên"></label>
        <select data-gv-dept aria-label="Lọc phòng ban"><option value="">Tất cả phòng ban</option><?php foreach ($b['depts'] as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></select>
    </div>

    <?php if ($b['none']): ?>
        <div class="gv-none"><h3><?= icon('flag', 'ico sm') ?> Chưa có người làm <b><?= num(count($b['none'])) ?></b></h3>
            <div class="gv-tasks all"><?php foreach ($b['none'] as $t) { echo $task($t); } ?></div></div>
    <?php endif; ?>

    <div class="gv-people">
        <?php foreach ($b['people'] as $p): $w = $p['work']; $n = count($p['tasks']); $away = $w['leave'] ?? null; ?>
            <article class="gv-person" data-user="<?= e($p['username']) ?>" data-name="<?= e($p['name']) ?>" data-dept="<?= (int) $p['dept'] ?>">
                <header>
                    <span class="gv-ava<?= $p['online'] ? ' on' : '' ?>"><?= Avatar::html($p['username'], Auth::initials($p['name'])) ?></span>
                    <a href="<?= e(url('ql', ['e' => 'tasks', 'assignee' => $p['username']])) ?>"><b><?= e($p['name']) ?><?= $p['username'] === $meU ? ' (tôi)' : '' ?></b><small><?= e($p['dept_name'] ?: $p['role']) ?></small></a>
                    <span class="gv-count"><b data-gv-n><?= num($n) ?></b><small>việc</small></span>
                </header>
                <div class="gv-load" title="<?= e(Workload::label($w)) ?>"><i style="width:<?= sprintf('%.1F', 100 * ($w['open'] ?? 0) / $max) ?>%"></i><?php if (!empty($w['late'])): ?><i class="late" style="width:<?= sprintf('%.1F', 100 * $w['late'] / $max) ?>%"></i><?php endif; ?></div>
                <?php if (!empty($w['late']) || $away || $p['never'] || !$p['push']): ?>
                    <div class="gv-flags">
                        <?php if (!empty($w['late'])): ?><span class="bad"><?= num($w['late']) ?> việc trễ</span><?php endif; ?>
                        <?php if ($away): ?><span class="warn"><?= e(Workload::leaveText($away)) ?></span><?php endif; ?>
                        <?php if ($p['never']): ?><span class="warn">Chưa đăng nhập CRM lần nào</span>
                        <?php elseif (!$p['push']): ?><span title="Vẫn thấy thông báo khi mở CRM. Để báo cả khi đóng CRM, nhân viên bấm Bật thông báo trên máy của mình.">Chưa bật báo trên điện thoại</span><?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="gv-tasks">
                    <?php foreach ($p['tasks'] as $t) { echo $task($t); } ?>
                    <?php if ($n > 3): ?><button type="button" class="gv-more" data-gv-more>Xem thêm <?= num($n - 3) ?> việc</button><?php endif; ?>
                </div>
                <button type="button" class="gv-add" data-gv-new="<?= e($p['username']) ?>"><?= icon('plus', 'ico xs') ?> Giao việc</button>
            </article>
        <?php endforeach; ?>
    </div>
    <p class="muted" data-gv-empty<?= $b['people'] ? ' hidden' : '' ?>>Không có nhân viên nào khớp.</p>
</section>

<dialog class="gv-dlg" id="gv-dlg" aria-label="Giao việc">
    <form method="post">
        <div class="gv-dlg-head"><strong data-gv-title>Giao việc</strong><button type="button" class="icon-btn" data-gv-close aria-label="Đóng"><?= icon('x') ?></button></div>
        <div class="gv-dlg-body">
            <p class="gv-moving" data-gv-task></p>
            <label class="gv-f gv-new"><span>Việc cần làm</span><input type="text" name="title" maxlength="190" required placeholder="VD: Chuẩn bị kịch bản livestream 12.12" autocomplete="off"></label>
            <div class="gv-f"><span>Giao cho <small class="gv-new">chọn nhiều người thì mỗi người nhận một việc riêng</small></span>
                <div class="gv-picks">
                    <?php foreach ($b['people'] as $p): $w = $p['work']; ?>
                        <label class="gv-pick" data-name="<?= e($p['name']) ?>"><input type="checkbox" name="nguoi[]" value="<?= e($p['username']) ?>"><?= Avatar::html($p['username'], Auth::initials($p['name']), 'avatar sm') ?><span><b><?= e($p['name']) ?></b><small class="<?= !empty($w['leave']) ? 'warn' : '' ?>"><?= e(Workload::label($w)) ?></small></span></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="gv-f gv-new"><span>Hạn hoàn thành</span>
                <div class="gv-chips"><?php foreach ($due as [$l, $ts]): ?><button type="button" data-gv-due="<?= e(date('Y-m-d\TH:i', $ts)) ?>"><?= e($l) ?></button><?php endforeach; ?><button type="button" data-gv-due="">Không hạn</button>
                    <input type="datetime-local" name="deadline" value="<?= e(date('Y-m-d\TH:i', strtotime('tomorrow 17:30'))) ?>" aria-label="Chọn ngày giờ"></div>
            </div>
            <div class="gv-f gv-new"><span>Mức ưu tiên</span>
                <div class="gv-seg"><?php foreach (Records::def('tasks')['fields']['priority']['options'] as $o): ?><label><input type="radio" name="priority" value="<?= e($o) ?>"<?= $o === 'Bình thường' ? ' checked' : '' ?>><span><?= e($o) ?></span></label><?php endforeach; ?></div>
            </div>
            <?php if ($projectId): ?>
                <input type="hidden" name="project_id" value="<?= $projectId ?>">
                <label class="gv-f gv-new"><span>Giai đoạn trong dự án</span><input type="text" name="phase" list="gv-phases" maxlength="190" placeholder="VD: 1. Chuẩn bị" autocomplete="off"><datalist id="gv-phases"><?php foreach ($phases ?? [] as $ph): ?><option value="<?= e($ph) ?>"><?php endforeach; ?></datalist></label>
            <?php else: ?>
                <label class="gv-f gv-new"><span>Thuộc dự án</span><select name="project_id"><option value="">Việc lẻ, không thuộc dự án</option><?php foreach ($b['projects'] as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
            <?php endif; ?>
            <label class="gv-f gv-new"><span>Kết quả cần đạt</span><textarea name="description" rows="3" placeholder="Làm xong thì có gì, link tài liệu liên quan..."></textarea></label>
        </div>
        <div class="gv-dlg-foot"><p class="bad" data-gv-msg role="alert"></p><button type="submit" class="btn-gold" data-gv-send>Giao việc</button></div>
    </form>
</dialog>
<script src="<?= e(asset('js/assign.js')) ?>" defer></script>

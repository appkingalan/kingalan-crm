<?php
/** @var array $idea @var ?string $flash @var array $user */
$def = Ideas::def();
$plan = Ideas::plan($idea);
$step = Ideas::step($idea);
$edit = Ideas::editable($idea);
$canEdit = Perm::canEdit($def, $idea);
$running = Ideas::running($idea);
$names = Users::names();
$users = Users::all(true);
$depts = Records::options('departments');
$prog = Ideas::progress($idea);
$here = url('y-tuong', ['id' => $idea['id']]);
$approval = $idea['approval_id'] ? Records::find('approvals', (int) $idea['approval_id']) : null;
$canApprove = $approval && $approval['status'] === 'Chờ duyệt'
    && (Perm::isAdmin() || $approval['approver'] === $user['username'] || (!$approval['approver'] && Perm::isManager()));
$tasks = $plan['tasks'] ?: [['phase' => '', 'title' => '', 'department_id' => $idea['department_id'], 'assignee' => null, 'due' => null, 'priority' => 'Bình thường', 'description' => '', 'suggest' => '']];
$idea['status'] = $idea['status'] ?: 'Mới';
$tone = Records::tone((string) $idea['status']) ?? 'info';
?>
<div class="dash idea-page"<?= $running ? ' data-reload="6"' : '' ?>>
    <?= hero_deco('bulb', $idea['title'], 'Ý tưởng CEO · ' . ($names[$idea['created_by']] ?? $idea['created_by'] ?? '—') . ' · ' . date('d/m/Y H:i', strtotime($idea['created_at'])),
        '<div class="hero-btns"><a class="btn-ghost" href="' . e(url('quan-tri-chien-luoc')) . '">' . icon('arrow-left', 'ico sm') . 'Quản trị chiến lược</a>'
        . '<a class="btn-ghost" href="' . e(url('ql', ['e' => 'ideas', 'id' => $idea['id'], 'back' => $here])) . '">' . icon('settings', 'ico sm') . 'Sửa thông tin</a>'
        . '<a class="btn-ghost" href="' . e(url('ql', ['e' => 'ideas', 'new' => 1])) . '">' . icon('plus', 'ico sm') . 'Ý tưởng mới</a></div>') ?>
    <?php require __DIR__ . '/_flash.php'; ?>

    <ol class="idea-steps" aria-label="Tiến trình">
        <?php foreach (Ideas::STEPS as $i => $s): ?>
            <li class="<?= $i < $step ? 'done' : ($i === $step ? 'cur' : '') ?>"><i><?= $i < $step ? icon('check', 'ico xs') : $i + 1 ?></i><span><?= e($s) ?></span></li>
        <?php endforeach; ?>
    </ol>

    <?php if ($running): ?>
        <div class="rec-flash ok idea-wait" role="status"><span class="spin" aria-hidden="true"></span>
            KA AI đang <?= $idea['ai_state'] === 'report' ? 'tổng hợp báo cáo' : 'phân tích ý tưởng và lập kế hoạch (thường 1–3 phút)' ?>. Trang tự cập nhật, anh/chị có thể làm việc khác.</div>
    <?php elseif ($idea['ai_state'] === 'loi' && $idea['ai_note']): ?>
        <div class="rec-flash bad" role="status"><?= icon('shield', 'ico sm') ?><?= e($idea['ai_note']) ?></div>
    <?php endif; ?>

    <div class="idea-grid">
        <div class="idea-main">
            <section class="panel">
                <?= ph('bulb', 'Ý tưởng', cell_html($tone . '|' . $idea['status'])) ?>
                <dl class="idea-facts">
                    <div><dt>Thương hiệu</dt><dd><?= e($idea['brand'] ?: '—') ?></dd></div>
                    <div><dt>Phòng chủ trì</dt><dd><?= e($depts[(int) $idea['department_id']] ?? '—') ?></dd></div>
                    <div><dt>Ngân sách dự kiến</dt><dd><?= $idea['budget'] ? e(vnd((float) $idea['budget'])) : '—' ?></dd></div>
                    <div><dt>Mong muốn xong</dt><dd><?= $idea['deadline'] ? date('d/m/Y', strtotime($idea['deadline'])) : '—' ?></dd></div>
                    <div><dt>Ưu tiên</dt><dd><?= e($idea['priority'] ?: '—') ?></dd></div>
                </dl>
                <div class="md"><?= $idea['description'] ? Ideas::md($idea['description']) : '<p class="muted">Chưa có mô tả. Bấm "Sửa thông tin" để ghi rõ mục tiêu mong muốn, KA AI sẽ phân tích sát hơn.</p>' ?></div>
            </section>

            <section class="panel">
                <?= ph('sparkles', 'Phân tích & chiến lược', $plan['ai'] ?? null ? '<span class="muted" style="font-size:12px">KA AI · ' . e(date('H:i d/m', strtotime($plan['ai']['at']))) . '</span>'
                    : (($plan['template'] ?? null) ? '<span class="muted" style="font-size:12px">Bộ nhớ dự án · ' . e($plan['template']['name']) . '</span>' : '')) ?>
                <?php if ($idea['analysis']): ?>
                    <div class="md"><?= Ideas::md($idea['analysis']) ?></div>
                <?php else: ?>
                    <p class="muted">Chưa phân tích. <?= Ai::ready() ? 'Bấm nút bên dưới để KA AI phân tích, đề xuất chiến lược, KPI, rủi ro và phân công.' : 'KA AI chưa được kết nối (' . e(Ai::problem()) . '). Anh/chị vẫn có thể lập kế hoạch thủ công ở bảng bên dưới.' ?></p>
                <?php endif; ?>
                <?php if ($edit): ?>
                    <form method="post" action="<?= e(url('y-tuong-ai', ['id' => $idea['id']])) ?>" class="idea-ai-btn">
                        <?= csrf_field() ?>
                        <button class="btn-gold" <?= $running || !Ai::ready() ? 'disabled' : '' ?>><?= icon('sparkles', 'ico sm') ?> <?= $idea['analysis'] ? 'KA AI phân tích & lập kế hoạch lại' : 'KA AI phân tích & lập kế hoạch' ?></button>
                        <?php if ($plan['tasks'] && $idea['analysis']): ?><small class="muted">Lập lại sẽ thay bảng phân công hiện tại.</small><?php endif; ?>
                    </form>
                    <form method="post" action="<?= e(url('y-tuong-mau', ['id' => $idea['id']])) ?>" class="idea-ai-btn">
                        <?= csrf_field() ?>
                        <select name="playbook" aria-label="Mẫu kế hoạch"><option value="">Mẫu tự nhận diện</option><?php foreach (Playbooks::all() as $k => $pb): ?><option value="<?= e($k) ?>" <?= ($plan['template']['key'] ?? '') === $k ? 'selected' : '' ?>><?= e($pb['name']) ?></option><?php endforeach; ?></select>
                        <button class="btn-ghost" <?= $running ? 'disabled' : '' ?>><?= icon('book', 'ico sm') ?> Lập theo Bộ nhớ dự án</button>
                    </form>
                <?php endif; ?>
            </section>

            <?php if ($edit): ?>
                <form class="panel form idea-plan" method="post" action="<?= e(url('y-tuong-luu', ['id' => $idea['id']])) ?>">
                    <?= csrf_field() ?>
                    <?= ph('flag', 'Kế hoạch & phân công', '<span class="muted" style="font-size:12px">Sửa thoải mái trước khi gửi CEO duyệt</span>') ?>
                    <label><span>Chiến lược & lộ trình</span><textarea name="strategy" rows="6"><?= e($plan['strategy']) ?></textarea></label>
                    <div class="form-grid">
                        <label><span>Mục tiêu (mỗi dòng một mục tiêu)</span><textarea name="objectives" rows="4"><?= e(implode("\n", $plan['objectives'])) ?></textarea></label>
                        <label><span>KPI (mỗi dòng: tên chỉ số: chỉ tiêu)</span><textarea name="kpis" rows="4"><?= e(implode("\n", array_map(static fn ($k) => ($k['name'] ?? '') . (($k['target'] ?? '') !== '' ? ': ' . $k['target'] : ''), $plan['kpis']))) ?></textarea></label>
                        <label class="span-2"><span>Rủi ro & cách phòng ngừa (mỗi dòng một ý)</span><textarea name="risks" rows="3"><?= e(implode("\n", $plan['risks'])) ?></textarea></label>
                    </div>
                    <h4 class="idea-sub"><?= icon('users', 'ico sm') ?> Đầu việc & người phụ trách</h4>
                    <div class="plan-rows" data-plan>
                        <?php foreach ($tasks as $i => $t): ?>
                            <div class="plan-row" data-plan-row>
                                <span class="plan-no"><?= $i + 1 ?></span>
                                <label class="pr-phase"><span>Giai đoạn</span><input name="t_phase[]" value="<?= e($t['phase'] ?? '') ?>" placeholder="VD: Chuẩn bị"></label>
                                <label class="pr-title"><span>Đầu việc</span><input name="t_title[]" value="<?= e($t['title']) ?>" placeholder="Việc cần làm, kết quả cụ thể"></label>
                                <label><span>Phòng ban</span><select name="t_dept[]"><option value="">—</option><?php foreach ($depts as $did => $dn): ?><option value="<?= (int) $did ?>" <?= (int) ($t['department_id'] ?? 0) === (int) $did ? 'selected' : '' ?>><?= e($dn) ?></option><?php endforeach; ?></select></label>
                                <label><span>Giao cho<?= !empty($t['suggest']) && !$t['assignee'] ? ' <small class="muted">(KA AI gợi ý: ' . e($t['suggest']) . ' – chưa có tài khoản)</small>' : '' ?></span>
                                    <select name="t_user[]"><option value="">— Trưởng phòng / chọn sau —</option><?php foreach ($users as $u): ?><option value="<?= e($u['username']) ?>" <?= ($t['assignee'] ?? '') === $u['username'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?></select></label>
                                <label><span>Hạn</span><input type="date" name="t_due[]" value="<?= e($t['due'] ?? '') ?>"></label>
                                <label><span>Ưu tiên</span><select name="t_pri[]"><?php foreach (['Thấp', 'Bình thường', 'Cao', 'Khẩn cấp'] as $p): ?><option <?= ($t['priority'] ?? 'Bình thường') === $p ? 'selected' : '' ?>><?= $p ?></option><?php endforeach; ?></select></label>
                                <label class="pr-desc"><span>Kết quả cần đạt</span><textarea name="t_desc[]" rows="2"><?= e($t['description'] ?? '') ?></textarea></label>
                                <input type="hidden" name="t_suggest[]" value="<?= e($t['suggest'] ?? '') ?>">
                                <button type="button" class="icon-btn plan-del" data-plan-del aria-label="Bỏ việc này"><?= icon('trash', 'ico sm') ?></button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="btn-ghost" data-plan-add><?= icon('plus', 'ico sm') ?> Thêm đầu việc</button>
                    <div class="form-foot">
                        <button class="btn-ghost" name="then" value="luu"><?= icon('check', 'ico sm') ?> Lưu kế hoạch</button>
                        <button class="btn-gold" name="then" value="gui"><?= icon('send', 'ico sm') ?> Lưu & gửi CEO phê duyệt</button>
                    </div>
                </form>
            <?php elseif ($plan['tasks'] || $plan['strategy']): ?>
                <section class="panel">
                    <?= ph('flag', 'Kế hoạch đã ' . ($idea['status'] === 'Chờ CEO duyệt' ? 'gửi duyệt' : 'duyệt')) ?>
                    <?php if ($plan['strategy']): ?><h4 class="idea-sub">Chiến lược</h4><div class="md"><?= Ideas::md($plan['strategy']) ?></div><?php endif; ?>
                    <div class="idea-cols">
                        <?php if ($plan['objectives']): ?><div><h4 class="idea-sub">Mục tiêu</h4><ul class="md-list"><?php foreach ($plan['objectives'] as $o): ?><li><?= e($o) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
                        <?php if ($plan['kpis']): ?><div><h4 class="idea-sub">KPI</h4><ul class="md-list"><?php foreach ($plan['kpis'] as $k): ?><li><?= e($k['name'] ?? '') ?><?= ($k['target'] ?? '') !== '' ? ': <b>' . e($k['target']) . '</b>' : '' ?></li><?php endforeach; ?></ul></div><?php endif; ?>
                        <?php if ($plan['risks']): ?><div><h4 class="idea-sub">Rủi ro</h4><ul class="md-list"><?php foreach ($plan['risks'] as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
                    </div>
                    <div class="table-wrap"><table class="tbl">
                        <thead><tr><th>#</th><th>Giai đoạn</th><th>Đầu việc</th><th>Phòng ban</th><th>Giao cho</th><th>Hạn</th><th>Ưu tiên</th></tr></thead>
                        <tbody><?php foreach ($plan['tasks'] as $i => $t): ?>
                            <tr><td><?= $i + 1 ?></td><td><?= e($t['phase'] ?? '') ?></td><td><?= e($t['title']) ?><?= $t['description'] ? '<br><small class="muted">' . e($t['description']) . '</small>' : '' ?></td><td><?= e($depts[(int) $t['department_id']] ?? '—') ?></td>
                                <td><?= e($names[$t['assignee']] ?? 'Trưởng phòng') ?></td><td><?= $t['due'] ? date('d/m/Y', strtotime($t['due'])) : '—' ?></td><td><?= e($t['priority']) ?></td></tr>
                        <?php endforeach; ?></tbody>
                    </table></div>
                </section>
            <?php endif; ?>

            <?php if ($prog['has']): ?>
                <section class="panel">
                    <?= ph('chart', 'Theo dõi triển khai', '<a class="more" href="' . e(url('ql', ['e' => 'projects', 'id' => $prog['project']['id']])) . '">Mở dự án</a>') ?>
                    <div class="idea-track">
                        <?= ring($prog['pct'], $prog['late'] ? '#f5b041' : '#3ecf8e', 92, 'Tiến độ') ?>
                        <ul>
                            <li>Hoàn thành <b><?= $prog['done'] ?>/<?= $prog['total'] ?></b> công việc</li>
                            <li>Quá hạn <b class="<?= $prog['late'] ? 'warn' : '' ?>"><?= count($prog['late']) ?></b></li>
                            <li>Dự án: <?= cell_html((Records::tone((string) $prog['project']['status']) ?? 'info') . '|' . $prog['project']['status']) ?></li>
                        </ul>
                    </div>
                    <ul class="list">
                        <?php foreach ($prog['tasks'] as $t): ?>
                            <li><?= icon($t['status'] === 'Hoàn thành' ? 'check' : 'dot') ?><a class="t" href="<?= e(url('ql', ['e' => 'tasks', 'id' => $t['id']])) ?>"><?= e($t['title']) ?><br><small class="muted"><?= e($names[$t['assignee']] ?? 'chưa giao') ?><?= $t['deadline'] ? ' · hạn ' . date('d/m', strtotime($t['deadline'])) : '' ?></small></a><?= cell_html((Records::tone((string) $t['status']) ?? 'info') . '|' . $t['status']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
                <section class="panel">
                    <?= ph('file', 'Báo cáo & đề xuất tối ưu') ?>
                    <?= $idea['report'] ? '<div class="md">' . Ideas::md($idea['report']) . '</div>' : '<p class="muted">Chưa có báo cáo. Bấm nút để tổng hợp tiến độ thật' . (Ai::ready() ? ' và nhận đề xuất tối ưu từ KA AI.' : '.') . '</p>' ?>
                    <form method="post" action="<?= e(url('y-tuong-bao-cao', ['id' => $idea['id']])) ?>" class="idea-ai-btn">
                        <?= csrf_field() ?>
                        <button class="btn-gold" <?= $running ? 'disabled' : '' ?>><?= icon('sparkles', 'ico sm') ?> <?= Ai::ready() ? 'Báo cáo & đề xuất tối ưu' : 'Cập nhật báo cáo tiến độ' ?></button>
                    </form>
                </section>
            <?php endif; ?>
        </div>

        <aside class="rec-side">
            <?php if ($approval): ?>
                <section class="panel">
                    <?= ph('shield', 'Phê duyệt của CEO') ?>
                    <p><?= cell_html((Records::tone((string) $approval['status']) ?? 'info') . '|' . $approval['status']) ?>
                        <span class="muted"> · người duyệt: <?= e($names[$approval['approver']] ?? 'Quản trị') ?></span></p>
                    <?php if ($approval['decision_note']): ?><p class="muted">Ý kiến: <?= e($approval['decision_note']) ?></p><?php endif; ?>
                    <?php if ($canApprove): ?>
                        <form class="form" method="post" action="<?= e(url('ql-duyet')) ?>">
                            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $approval['id'] ?>"><input type="hidden" name="back" value="<?= e($here) ?>">
                            <label><span>Ý kiến (không bắt buộc)</span><textarea name="note" rows="2"></textarea></label>
                            <div class="form-foot">
                                <button class="btn-ghost" name="decision" value="Từ chối"><?= icon('x', 'ico sm') ?> Yêu cầu sửa</button>
                                <button class="btn-gold" name="decision" value="Đã duyệt"><?= icon('check', 'ico sm') ?> Duyệt & triển khai</button>
                            </div>
                            <small class="muted">Duyệt xong hệ thống tự tạo dự án, hồ sơ kế hoạch và giao việc cho từng người.</small>
                        </form>
                    <?php endif; ?>
                    <a class="more" href="<?= e(url('ql', ['e' => 'approvals', 'id' => $approval['id']])) ?>">Xem phiếu phê duyệt</a>
                </section>
            <?php endif; ?>
            <?php if ($canEdit): ?>
                <section class="panel">
                    <?= ph('settings', 'Chuyển giai đoạn') ?>
                    <form method="post" action="<?= e(url('y-tuong-trang-thai', ['id' => $idea['id']])) ?>" class="idea-status">
                        <?= csrf_field() ?>
                        <?php if ($idea['status'] === 'Chờ CEO duyệt'): ?><button class="btn-ghost" name="status" value="Cần chỉnh sửa">Rút lại để chỉnh sửa</button><?php endif; ?>
                        <?php if ($idea['status'] === 'Đang triển khai'): ?><button class="btn-ghost" name="status" value="Hoàn thành"><?= icon('check', 'ico sm') ?> Đánh dấu hoàn thành</button><?php endif; ?>
                        <?php if ($idea['status'] === 'Hoàn thành' && $idea['project_id']): ?><button class="btn-ghost" name="status" value="Đang triển khai">Mở lại triển khai</button><?php endif; ?>
                        <?php if (!in_array($idea['status'], ['Hoàn thành', 'Huỷ'], true)): ?><button class="btn-ghost danger" name="status" value="Huỷ"><?= icon('x', 'ico sm') ?> Huỷ ý tưởng</button><?php endif; ?>
                    </form>
                </section>
            <?php endif; ?>
            <section class="panel">
                <?= ph('bot', 'KA AI') ?>
                <?php if (Ai::ready()): ?>
                    <p class="muted" style="margin:0">Đã kết nối mô hình <?= e(Ai::MODEL) ?>. KA AI chỉ dùng số liệu thật của hệ thống, không bịa số.</p>
                <?php else: ?>
                    <p class="muted" style="margin:0"><?= icon('lock', 'ico xs') ?> Chưa kết nối: <?= e(Ai::problem()) ?> Các bước khác (lập kế hoạch tay, duyệt, triển khai, theo dõi) vẫn dùng bình thường.</p>
                <?php endif; ?>
            </section>
            <?= view('records/_comments', ['e' => 'ideas', 'id' => (int) $idea['id']]) ?>
        </aside>
    </div>
</div>

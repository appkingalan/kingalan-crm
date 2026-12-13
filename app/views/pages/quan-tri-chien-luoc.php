<?php
/** @var array $user @var array $info */
// Quy định CEO 12/12: trang Quản trị chiến lược KHÔNG hiển thị doanh thu. Mọi khối đều thao tác được và lưu CSDL.
$ok = Records::ready();
$goals = $ok ? Records::rows('goals', ['limit' => 60]) : [];
$ideas = $ok ? Records::query("SELECT id, title, status, created_by, created_at, ai_state, ai_at FROM ka_ideas WHERE status IS NULL OR status <> 'Huỷ'
    ORDER BY FIELD(status,'Chờ CEO duyệt','Cần chỉnh sửa','Mới','Đã lập kế hoạch','Đang triển khai','Hoàn thành'), id DESC LIMIT 8") : [];
$projects = $ok ? Records::query("SELECT id, name, owner, deadline, progress, status FROM ka_projects WHERE status <> 'Hoàn thành' ORDER BY deadline IS NULL, deadline LIMIT 7") : [];
$ideaCount = static fn (array $st) => count(array_filter($ideas, static fn ($i) => in_array($i['status'] ?: 'Mới', $st, true)));
$late = $ok ? (int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE status NOT IN ('Hoàn thành','Tạm dừng') AND deadline < NOW()") : 0;
$projAvg = $projects ? array_sum(array_map(static fn ($p) => (float) $p['progress'], $projects)) / count($projects) : 0;
$goalAvg = $goals ? array_sum(array_map(static fn ($g) => (float) ($g['progress'] ?? 0), $goals)) / count($goals) : 0;
$pending = $ok ? Records::query("SELECT id, title, kind, approver, created_by FROM ka_approvals WHERE status = 'Chờ duyệt' ORDER BY FIELD(level,'Khẩn cấp','Cao','Bình thường'), id DESC LIMIT 6") : [];
$memDocs = $ok ? Records::rows('docs', ['filters' => ['category' => Playbooks::CATEGORY], 'limit' => 8]) : [];
$memCount = $ok ? (int) Records::scalar('SELECT COUNT(*) FROM ka_docs WHERE category = ?', [Playbooks::CATEGORY]) : 0;
$playbooks = Playbooks::all();
$names = Users::names();
$here = url('quan-tri-chien-luoc');
$canCreate = Perm::can('chien-luoc');
$old = $_SESSION['_old_input'] ?? [];
unset($_SESSION['_old_input']);
$pickPb = isset($playbooks[$_GET['mau'] ?? '']) ? (string) $_GET['mau'] : (string) ($old['playbook'] ?? '');
$brands = Records::def('ideas')['fields']['brand']['options'];
$pillars = [['coins', 'Tài chính'], ['users', 'Khách hàng'], ['settings', 'Quy trình nội bộ'], ['book', 'Học hỏi & phát triển']];
$byPillar = [];
foreach ($goals as $g) {
    $byPillar[$g['pillar'] ?: 'Chưa phân loại'][] = $g;
}
if (!empty($byPillar['Chưa phân loại'])) {
    $pillars[] = ['target', 'Chưa phân loại'];
}
$toneOf = static fn (float $v) => $v >= 70 ? 'green' : ($v >= 40 ? 'yellow' : 'red');
$canDecide = static fn (array $a) => Perm::isAdmin() || $a['approver'] === $user['username'] || (!$a['approver'] && Perm::isManager());
$examples = [
    'Nhận brand son môi mới, vận hành TikTok Shop 3 tháng, mở live khi có format win',
    'Chiến dịch Tết cho ALAN Farm, set quà doanh nghiệp, xong trước 20/1',
    'Tăng trưởng Shopee Q.P quý 1/2027, nâng giá trị đơn và mở live 3 ca',
    'Ra mắt nước tẩy trang mới cho Q.P trong 4 tháng',
];
?>
<div class="dash">
    <?= hero('target', 'Quản trị chiến lược', 'Ý tưởng CEO → Bộ nhớ dự án + KA AI → Kế hoạch → Phân công → CEO duyệt → Triển khai → Theo dõi → Báo cáo → Tối ưu', ['cl-hero.jpg'],
        '<div class="hero-btns" style="margin-top:12px"><a class="btn-gold" href="#y-tuong-nhanh">' . icon('bulb', 'ico sm') . 'Nói ý tưởng</a>'
        . '<a class="btn-ghost" href="' . e(url('ql', ['e' => 'goals', 'new' => 1, 'back' => $here])) . '">' . icon('target', 'ico sm') . 'Thêm mục tiêu</a>'
        . '<a class="btn-ghost" href="' . e(url('ql', ['e' => 'projects', 'new' => 1, 'back' => $here])) . '">' . icon('layers', 'ico sm') . 'Thêm dự án</a></div>') ?>
    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>

    <?php if ($canCreate): ?>
    <form class="panel form cl-quick" id="y-tuong-nhanh" method="post" action="<?= e(url('y-tuong-nhanh')) ?>">
        <?= csrf_field() ?>
        <?= ph('sparkles', 'Anh nói sơ qua, KA lập bảng kế hoạch & phân công', '<span class="muted" style="font-size:12px">' . (Ai::ready() ? 'KA AI + Bộ nhớ dự án' : 'Lập theo Bộ nhớ dự án (KA AI chưa kết nối)') . '</span>') ?>
        <textarea name="text" rows="3" required placeholder="VD: Nhận brand mỹ phẩm mới, mở gian hàng TikTok, 3 tháng, cần 30 video kênh chính và mở live tháng 3" data-cl-text><?= e((string) ($old['text'] ?? '')) ?></textarea>
        <div class="cl-chips">
            <?php foreach ($examples as $ex): ?><button type="button" class="chip" data-cl-fill="<?= e($ex) ?>"><?= e($ex) ?></button><?php endforeach; ?>
        </div>
        <div class="form-grid cl-opts">
            <label><span>Mẫu kế hoạch</span><select name="playbook"><option value="">Tự nhận diện theo câu nói</option><?php foreach ($playbooks as $k => $p): ?><option value="<?= e($k) ?>" <?= $pickPb === $k ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></label>
            <label><span>Thương hiệu</span><select name="brand"><option value="">Tự nhận diện</option><?php foreach ($brands as $b): ?><option <?= ($old['brand'] ?? '') === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select></label>
            <label><span>Hạn hoàn thành</span><input type="date" name="deadline" value="<?= e((string) ($old['deadline'] ?? '')) ?>"></label>
            <label><span>Ưu tiên</span><select name="priority"><?php foreach (['Cao', 'Khẩn cấp', 'Bình thường', 'Thấp'] as $p): ?><option <?= ($old['priority'] ?? 'Cao') === $p ? 'selected' : '' ?>><?= $p ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="form-foot">
            <small class="muted">KA chọn mẫu gần nhất từ các dự án đã làm, chia giai đoạn – việc – hạn – KPI, giao trưởng phòng việc điều phối và chia đều việc thực hiện cho người ít việc nhất. Sửa được trước khi gửi CEO duyệt; CEO duyệt xong mới tạo dự án và giao việc.</small>
            <button class="btn-gold"><?= icon('sparkles', 'ico sm') ?> Lập kế hoạch & phân công</button>
        </div>
    </form>
    <?php endif; ?>

    <div class="row c5">
        <div class="kpi"><span class="kpi-ico"><?= icon('target') ?></span><span class="kpi-body"><small>Mục tiêu chiến lược</small><strong><?= num(count($goals)) ?></strong><em><?= $goals ? 'tiến độ trung bình' : 'chưa nhập mục tiêu' ?></em></span><?= $goals ? ring($goalAvg, '#3ecf8e', 62) : '' ?></div>
        <?= kpi('bulb', 'Ý tưởng đang triển khai', num($ideaCount(['Đang triển khai'])), '', $ideaCount(['Chờ CEO duyệt']) . ' chờ duyệt · ' . $ideaCount(['Mới', 'Đã lập kế hoạch', 'Cần chỉnh sửa']) . ' đang lập kế hoạch', true, url('ql', ['e' => 'ideas'])) ?>
        <?= kpi('flag', 'Dự án đang chạy', num(count($projects)), '', $projects ? 'tiến độ TB ' . num($projAvg) . '%' : 'chưa có dự án', true, url('du-an')) ?>
        <?= kpi('clock', 'Việc quá hạn', num($late), '', $late ? 'cần xử lý ngay' : 'không có việc trễ', $late === 0, url('ql', ['e' => 'tasks', 'status' => 'Cần làm'])) ?>
        <?= kpi('book', 'Bộ nhớ dự án', num(count($playbooks)) . ' mẫu', '', $memCount . ' dự án thật đã lưu', true, url('ql', ['e' => 'docs', 'category' => Playbooks::CATEGORY])) ?>
    </div>

    <div class="row c3">
        <section class="panel">
            <?= ph('target', 'Bản đồ chiến lược', data_tag(true), '(bấm để sửa)') ?>
            <div class="smap">
                <?php foreach ($pillars as [$ic, $label]): $list = $byPillar[$label] ?? []; ?>
                    <div class="smap-row">
                        <span class="smap-lbl"><?= icon($ic, 'ico sm') ?><?= e($label) ?></span>
                        <div class="smap-boxes">
                            <?php foreach (array_slice($list, 0, 3) as $g): ?>
                                <a class="smap-box<?= count($list) === 1 ? ' wide' : '' ?>" href="<?= e(url('ql', ['e' => 'goals', 'id' => $g['id'], 'back' => $here])) ?>" title="<?= e($g['metric'] ?? '') ?>"><?= e($g['name']) ?> · <b><?= num((float) ($g['progress'] ?? 0)) ?>%</b></a>
                            <?php endforeach; ?>
                            <?php if ($label !== 'Chưa phân loại' && count($list) < 3): ?><a class="smap-box<?= !$list ? ' wide' : '' ?> muted" href="<?= e(url('ql', ['e' => 'goals', 'new' => 1, 'pillar' => $label, 'back' => $here])) ?>">+ Thêm<?= !$list ? ' mục tiêu ' . e(mb_strtolower($label)) : '' ?></a><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="panel">
            <?= ph('bulb', 'Ý tưởng CEO → kế hoạch', '<a class="more" href="' . e(url('ql', ['e' => 'ideas'])) . '">Tất cả ' . icon('arrow-right', 'ico xs') . '</a>') ?>
            <ul class="list">
                <?php foreach ($ideas as $i): ?>
                    <li><?= icon(Ideas::running($i) ? 'sparkles' : 'bulb') ?><a class="t" href="<?= e(url('y-tuong', ['id' => $i['id']])) ?>"><?= e($i['title']) ?><br><small class="muted"><?= e($names[$i['created_by']] ?? $i['created_by'] ?? '') ?> · <?= date('d/m', strtotime($i['created_at'])) ?></small></a><?= cell_html((Records::tone((string) ($i['status'] ?: 'Mới')) ?? 'info') . '|' . ($i['status'] ?: 'Mới')) ?></li>
                <?php endforeach; ?>
                <?php if (!$ideas): ?><li class="muted">Chưa có ý tưởng nào. Gõ vài chữ ở ô phía trên: KA lập bảng kế hoạch, KPI và phân công; CEO duyệt là hệ thống tự tạo dự án và giao việc.</li><?php endif; ?>
            </ul>
        </section>
        <section class="panel">
            <?= ph('chart', 'Mục tiêu & KPI – cập nhật nhanh', '<a class="more" href="' . e(url('ql', ['e' => 'goals'])) . '">Chi tiết ' . icon('arrow-right', 'ico xs') . '</a>') ?>
            <div class="cl-goals">
                <?php foreach (array_slice($goals, 0, 8) as $g): $v = (float) ($g['progress'] ?? 0); ?>
                    <form class="cl-goal" method="post" action="<?= e(url('cl-muc-tieu', ['id' => $g['id']])) ?>">
                        <?= csrf_field() ?>
                        <span class="cl-goal-name"><?= e($g['name']) ?><small class="muted"><?= $g['target'] ? ' · chỉ tiêu ' . num((float) $g['target']) : '' ?><?= $g['metric'] ? ' ' . e($g['metric']) : '' ?></small></span>
                        <?= bar($v, $toneOf($v)) ?><b><?= num($v) ?>%</b>
                        <input name="current" inputmode="decimal" value="<?= e($g['current'] !== null ? (string) (float) $g['current'] : '') ?>" aria-label="Hiện đạt" placeholder="Hiện đạt">
                        <select name="status" aria-label="Trạng thái"><?php foreach (['Đúng tiến độ', 'Chậm tiến độ', 'Hoàn thành', 'Tạm dừng'] as $s): ?><option <?= $g['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
                        <button class="btn-ghost sm" title="Lưu"><?= icon('check', 'ico sm') ?></button>
                    </form>
                <?php endforeach; ?>
                <?php if (!$goals): ?><p class="muted">Chưa có mục tiêu. <a href="<?= e(url('ql', ['e' => 'goals', 'new' => 1, 'back' => $here])) ?>">Thêm mục tiêu</a> (chỉ tiêu + hiện đạt) để theo dõi tiến độ thật.</p><?php endif; ?>
            </div>
        </section>
    </div>

    <div class="row c3 cl-bottom">
        <section class="panel">
            <?= ph('book', 'Bộ nhớ dự án', '<a class="more" href="' . e(url('ql', ['e' => 'docs', 'category' => Playbooks::CATEGORY])) . '">Kho tri thức ' . icon('arrow-right', 'ico xs') . '</a>', '(KA học từ dự án đã làm)') ?>
            <ul class="list cl-pb">
                <?php foreach ($playbooks as $k => $p): if ($k === 'chung') { continue; } ?>
                    <li><?= icon('layers') ?><span class="t"><?= e($p['name']) ?><br><small class="muted"><?= count($p['tasks']) ?> việc · <?= (int) $p['days'] ?> ngày chuẩn</small></span>
                        <?php if ($canCreate): ?><a class="btn-ghost sm" href="<?= e(url('quan-tri-chien-luoc', ['mau' => $k]) . '#y-tuong-nhanh') ?>">Dùng mẫu</a><?php endif; ?></li>
                <?php endforeach; ?>
                <?php foreach ($memDocs as $d): ?>
                    <li><?= icon('file') ?><a class="t" href="<?= e(url('ql', ['e' => 'docs', 'id' => $d['id']])) ?>"><?= e($d['title']) ?><br><small class="muted">Dự án thật<?= ($d['access'] ?? '') === 'Hạn chế (CEO/quản lý)' ? ' · hạn chế' : '' ?></small></a></li>
                <?php endforeach; ?>
                <?php if (!$memDocs): ?><li class="muted">Chưa nạp dự án thật nào. Quản lý nạp gói .zip (tài liệu .md + kế hoạch .plan.json) ở ô bên dưới.</li><?php endif; ?>
            </ul>
            <?php if (Perm::isManager() && Perm::can('tri-thuc')): ?>
                <form class="cl-upload" method="post" action="<?= e(url('tri-thuc-nhap')) ?>" enctype="multipart/form-data">
                    <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($here) ?>">
                    <input type="file" name="goi[]" accept=".zip,.md,.txt,.json" multiple required aria-label="Gói bộ nhớ dự án">
                    <button class="btn-ghost sm"><?= icon('upload', 'ico sm') ?> Nạp vào bộ nhớ</button>
                </form>
            <?php endif; ?>
        </section>
        <section class="panel">
            <?= ph('users', 'Dự án & người phụ trách', more_link('du-an')) ?>
            <?php if ($projects): ?>
                <div class="table-wrap"><table class="tbl">
                    <thead><tr><th>Dự án</th><th>Phụ trách</th><th>Tiến độ</th></tr></thead>
                    <tbody>
                    <?php foreach ($projects as $p): ?>
                        <tr data-href="<?= e(url('ql', ['e' => 'projects', 'id' => $p['id']])) ?>"><td><a href="<?= e(url('ql', ['e' => 'projects', 'id' => $p['id']])) ?>"><?= e($p['name']) ?></a><?= $p['deadline'] ? '<br><small class="muted">hạn ' . date('d/m', strtotime($p['deadline'])) . '</small>' : '' ?></td><td><?= e($names[$p['owner']] ?? '—') ?></td>
                            <td><?= cell_html((Records::tone((string) $p['status']) ?? 'info') . '|' . num((float) $p['progress']) . '%') ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php else: ?>
                <p class="muted">Chưa có dự án đang chạy. Kế hoạch được CEO duyệt sẽ tự thành dự án ở đây.</p>
            <?php endif; ?>
        </section>
        <section class="panel">
            <?= ph('shield', 'Đang chờ phê duyệt', more_link('phe-duyet')) ?>
            <ul class="list">
                <?php foreach ($pending as $a): ?>
                    <li><?= icon('shield') ?><a class="t" href="<?= e(url('ql', ['e' => 'approvals', 'id' => $a['id']])) ?>"><?= e($a['title']) ?><br><small class="muted"><?= e($a['kind'] ?? '') ?> · <?= e($names[$a['created_by']] ?? '') ?></small></a>
                        <?php if ($canDecide($a) && $a['kind'] !== 'Thanh toán' && $a['kind'] !== 'Mua hàng' && $a['kind'] !== 'Ngân sách'): ?>
                            <form class="cl-decide" method="post" action="<?= e(url('ql-duyet', ['id' => $a['id']])) ?>">
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="back" value="<?= e($here) ?>">
                                <button class="btn-ghost sm" name="decision" value="Từ chối" title="Yêu cầu sửa"><?= icon('x', 'ico sm') ?></button>
                                <button class="btn-gold sm" name="decision" value="Đã duyệt" title="Duyệt"><?= icon('check', 'ico sm') ?></button>
                            </form>
                        <?php endif; ?></li>
                <?php endforeach; ?>
                <?php if (!$pending): ?><li class="muted">Không có đề xuất nào đang chờ.</li><?php endif; ?>
            </ul>
        </section>
    </div>
</div>
<script>
document.querySelectorAll('[data-cl-fill]').forEach(function (b) {
    b.addEventListener('click', function () {
        var t = document.querySelector('[data-cl-text]');
        if (t) { t.value = b.getAttribute('data-cl-fill'); t.focus(); }
    });
});
</script>

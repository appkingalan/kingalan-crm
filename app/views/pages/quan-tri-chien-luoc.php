<?php
/** @var array $user @var array $info */
$ok = Records::ready();
$goals = $ok ? Records::rows('goals', ['limit' => 60]) : [];
$ideas = $ok ? Records::query("SELECT id, title, status, created_by, created_at, ai_state, ai_at FROM ka_ideas WHERE status IS NULL OR status <> 'Huỷ'
    ORDER BY FIELD(status,'Chờ CEO duyệt','Cần chỉnh sửa','Mới','Đã lập kế hoạch','Đang triển khai','Hoàn thành'), id DESC LIMIT 8") : [];
$projects = $ok ? Records::query("SELECT id, name, owner, deadline, progress, status FROM ka_projects WHERE status <> 'Hoàn thành' ORDER BY deadline IS NULL, deadline LIMIT 7") : [];
$rev = $ok ? Live::revenueByMonth(12) : ['labels' => [], 'values' => []];
$vals = $rev['values'];
$cur = $vals ? end($vals) : 0;
$prev = count($vals) > 1 ? $vals[count($vals) - 2] : 0;
$sum12 = array_sum($vals);
$goalAvg = $goals ? array_sum(array_map(static fn ($g) => (float) ($g['progress'] ?? 0), $goals)) / count($goals) : 0;
$ideaCount = static fn (array $st) => count(array_filter($ideas, static fn ($i) => in_array($i['status'], $st, true)));
$late = $ok ? (int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE status NOT IN ('Hoàn thành','Tạm dừng') AND deadline < NOW()") : 0;
$projAvg = $projects ? array_sum(array_map(static fn ($p) => (float) $p['progress'], $projects)) / count($projects) : 0;
$pending = $ok ? Records::query("SELECT id, title, amount, created_by FROM ka_approvals WHERE status = 'Chờ duyệt' ORDER BY FIELD(level,'Khẩn cấp','Cao','Bình thường'), id DESC LIMIT 6") : [];
$names = Users::names();
$pillars = [['coins', 'Tài chính'], ['users', 'Khách hàng'], ['settings', 'Quy trình nội bộ'], ['book', 'Học hỏi & phát triển']];
$byPillar = [];
foreach ($goals as $g) {
    $byPillar[$g['pillar'] ?: 'Chưa phân loại'][] = $g;
}
if (!empty($byPillar['Chưa phân loại'])) {
    $pillars[] = ['target', 'Chưa phân loại'];
}
$tone = static fn (float $v) => $v >= 70 ? 'green' : ($v >= 40 ? 'yellow' : 'red');
?>
<div class="dash">
    <?= hero('target', 'Quản trị chiến lược', 'Ý tưởng CEO → KA AI phân tích → Chiến lược → Kế hoạch → Phân công → CEO duyệt → Triển khai → Theo dõi → Báo cáo → Tối ưu', ['cl-hero.jpg'],
        '<div class="hero-btns" style="margin-top:12px"><a class="btn-gold" href="' . e(url('ql', ['e' => 'ideas', 'new' => 1])) . '">' . icon('bulb', 'ico sm') . 'Đưa ý tưởng mới</a>'
        . '<a class="btn-ghost" href="' . e(url('ql', ['e' => 'goals', 'new' => 1])) . '">' . icon('target', 'ico sm') . 'Thêm mục tiêu</a></div>') ?>

    <div class="row c5">
        <?= kpi('coins', 'Doanh thu tháng này', money_short($cur), $prev > 0 ? num(abs(($cur - $prev) / $prev * 100), 1) . '%' : '', $prev > 0 ? 'so với tháng trước' : 'đơn tay + TikTok + Shopee', $cur >= $prev) ?>
        <?= kpi('chart', 'Doanh thu 12 tháng', money_short($sum12), '', 'tổng các kênh đã nối') ?>
        <div class="kpi"><span class="kpi-ico"><?= icon('target') ?></span><span class="kpi-body"><small>Mục tiêu chiến lược</small><strong><?= num(count($goals)) ?></strong><em><?= $goals ? 'tiến độ trung bình' : 'chưa nhập mục tiêu' ?></em></span><?= $goals ? ring($goalAvg, '#3ecf8e', 62) : '' ?></div>
        <?= kpi('bulb', 'Ý tưởng đang triển khai', num($ideaCount(['Đang triển khai'])), '', $ideaCount(['Chờ CEO duyệt']) . ' chờ duyệt · ' . $ideaCount(['Mới', 'Đã lập kế hoạch', 'Cần chỉnh sửa']) . ' đang lập kế hoạch', true, url('ql', ['e' => 'ideas'])) ?>
        <?= kpi('flag', 'Dự án đang chạy', num(count($projects)), '', ($projects ? 'tiến độ TB ' . num($projAvg) . '% · ' : '') . $late . ' việc quá hạn', true, url('du-an')) ?>
    </div>

    <div class="row c3">
        <section class="panel">
            <?= ph('target', 'Bản đồ chiến lược', data_tag(true), '(theo mục tiêu đã nhập)') ?>
            <div class="smap">
                <?php foreach ($pillars as [$ic, $label]): $list = $byPillar[$label] ?? []; ?>
                    <div class="smap-row">
                        <span class="smap-lbl"><?= icon($ic, 'ico sm') ?><?= e($label) ?></span>
                        <div class="smap-boxes">
                            <?php foreach (array_slice($list, 0, 3) as $g): ?>
                                <a class="smap-box<?= count($list) === 1 ? ' wide' : '' ?>" href="<?= e(url('ql', ['e' => 'goals', 'id' => $g['id']])) ?>" title="<?= e($g['metric'] ?? '') ?>"><?= e($g['name']) ?> · <b><?= num((float) ($g['progress'] ?? 0)) ?>%</b></a>
                            <?php endforeach; ?>
                            <?php if (!$list && $label !== 'Chưa phân loại'): ?><a class="smap-box wide muted" href="<?= e(url('ql', ['e' => 'goals', 'new' => 1, 'pillar' => $label])) ?>">+ Thêm mục tiêu <?= e(mb_strtolower($label)) ?></a><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="panel">
            <?= ph('bulb', 'Ý tưởng CEO → KA AI', '<a class="more" href="' . e(url('ql', ['e' => 'ideas'])) . '">Tất cả ' . icon('arrow-right', 'ico xs') . '</a>') ?>
            <ul class="list">
                <?php foreach ($ideas as $i): ?>
                    <li><?= icon(Ideas::running($i) ? 'sparkles' : 'bulb') ?><a class="t" href="<?= e(url('y-tuong', ['id' => $i['id']])) ?>"><?= e($i['title']) ?><br><small class="muted"><?= e($names[$i['created_by']] ?? $i['created_by'] ?? '') ?> · <?= date('d/m', strtotime($i['created_at'])) ?></small></a><?= cell_html((Records::tone((string) $i['status']) ?? 'info') . '|' . $i['status']) ?></li>
                <?php endforeach; ?>
                <?php if (!$ideas): ?><li class="muted">Chưa có ý tưởng nào. Bấm "Đưa ý tưởng mới": KA AI phân tích, đề xuất chiến lược, KPI và phân công; CEO duyệt là hệ thống tự tạo dự án và giao việc.</li><?php endif; ?>
            </ul>
        </section>
        <section class="panel">
            <?= ph('chart', 'Mục tiêu & KPI chiến lược', '<a class="more" href="' . e(url('ql', ['e' => 'goals'])) . '">Chi tiết ' . icon('arrow-right', 'ico xs') . '</a>') ?>
            <div class="hbars">
                <?php foreach (array_slice($goals, 0, 8) as $g): $v = (float) ($g['progress'] ?? 0); ?>
                    <div style="grid-template-columns:minmax(0,1fr) 110px 44px"><span><?= e($g['name']) ?></span><?= bar($v, $tone($v)) ?><b><?= num($v) ?>%</b></div>
                <?php endforeach; ?>
                <?php if (!$goals): ?><p class="muted">Chưa có mục tiêu. Nhập mục tiêu (chỉ tiêu + hiện đạt) để theo dõi tiến độ thật.</p><?php endif; ?>
            </div>
        </section>
    </div>

    <div class="row c3 cl-bottom">
        <section class="panel">
            <?= ph('chart', 'Doanh thu theo tháng', data_tag(true), '(triệu đồng)') ?>
            <?php if ($sum12 > 0): ?>
                <?= chart_bars($rev['labels'], array_map(static fn ($v) => round($v / 1e6, 1), $vals), ['height' => 280, 'labels' => true]) ?>
            <?php else: ?>
                <p class="muted">Chưa có doanh thu trong 12 tháng (đơn hàng nhập tay hoặc đơn TikTok/Shopee đã đồng bộ).</p>
            <?php endif; ?>
        </section>
        <section class="panel">
            <?= ph('users', 'Dự án & người phụ trách', more_link('du-an')) ?>
            <?php if ($projects): ?>
                <div class="table-wrap"><table class="tbl">
                    <thead><tr><th>Dự án</th><th>Phụ trách</th><th>Tiến độ</th></tr></thead>
                    <tbody>
                    <?php foreach ($projects as $p): ?>
                        <tr data-href="<?= e(url('ql', ['e' => 'projects', 'id' => $p['id']])) ?>"><td><?= e($p['name']) ?><?= $p['deadline'] ? '<br><small class="muted">hạn ' . date('d/m', strtotime($p['deadline'])) . '</small>' : '' ?></td><td><?= e($names[$p['owner']] ?? '—') ?></td>
                            <td><?= cell_html((Records::tone((string) $p['status']) ?? 'info') . '|' . num((float) $p['progress']) . '%') ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php else: ?>
                <p class="muted">Chưa có dự án đang chạy.</p>
            <?php endif; ?>
        </section>
        <section class="panel">
            <?= ph('shield', 'Đang chờ phê duyệt', more_link('phe-duyet')) ?>
            <ul class="list">
                <?php foreach ($pending as $a): ?>
                    <li><?= icon('shield') ?><a class="t" href="<?= e(url('ql', ['e' => 'approvals', 'id' => $a['id']])) ?>"><?= e($a['title']) ?><br><small class="muted"><?= e($names[$a['created_by']] ?? '') ?><?= $a['amount'] ? ' · ' . e(vnd((float) $a['amount'])) : '' ?></small></a></li>
                <?php endforeach; ?>
                <?php if (!$pending): ?><li class="muted">Không có đề xuất nào đang chờ.</li><?php endif; ?>
            </ul>
        </section>
    </div>
</div>

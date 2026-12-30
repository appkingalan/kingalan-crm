<?php /** @var array $info @var array $user */
// Mở một dự án => không gian dự án (giai đoạn, việc, bài toán giá, đối tác, tài liệu, ảnh)
if (($pid = (int) ($_GET['id'] ?? 0)) > 0) {
    require __DIR__ . '/_du-an-chi-tiet.php';
    return;
}
$loc = in_array($_GET['loc'] ?? '', ['tat-ca', 'xong', 'cham'], true) ? $_GET['loc'] : 'chay';
$q = trim((string) ($_GET['q'] ?? ''));
$where = match ($loc) {
    'xong' => "t.status = 'Hoàn thành'",
    'cham' => "t.status <> 'Hoàn thành' AND (t.status = 'Chậm tiến độ' OR t.deadline < CURDATE())",
    'tat-ca' => '',
    default => "t.status <> 'Hoàn thành'",
};
$projects = Records::rows('projects', ['q' => $q, 'where' => $where, 'limit' => 60,
    'order' => "FIELD(t.status,'Chậm tiến độ','Đúng tiến độ','Lên kế hoạch','Tạm dừng','Hoàn thành'), t.deadline IS NULL, t.deadline ASC"]);
$ids = array_map(static fn ($p) => (int) $p['id'], $projects);
$stat = [];
$next = [];
$prods = [];
if ($ids) {
    $in = implode(',', $ids);
    foreach (Records::query("SELECT project_id, COUNT(*) n, SUM(status = 'Hoàn thành') d,
            SUM(status <> 'Hoàn thành' AND deadline < NOW()) late FROM ka_tasks WHERE project_id IN ($in) GROUP BY project_id") as $r) {
        $stat[(int) $r['project_id']] = $r;
    }
    foreach (Records::query("SELECT project_id, title, deadline, assignee FROM ka_tasks WHERE project_id IN ($in) AND status <> 'Hoàn thành'
            ORDER BY deadline IS NULL, deadline ASC, id ASC") as $r) {
        $next[(int) $r['project_id']] ??= $r;
    }
    $pids = array_filter(array_map(static fn ($p) => (int) ($p['product_id'] ?? 0), $projects));
    if ($pids) {
        foreach (Records::query('SELECT id, sku, image FROM ka_products WHERE id IN (' . implode(',', $pids) . ')') as $r) {
            $prods[(int) $r['id']] = $r;
        }
    }
}
$names = Users::names();
$logos = ['Q.P Cosmétique' => 'qp-cosmetique.png', 'ALAN Farm' => 'alan-farm.png'];
$cover = static function (array $p) use ($prods, $logos): array {
    $pr = $prods[(int) ($p['product_id'] ?? 0)] ?? null;
    if ($pr && ($g = Launches::gallery($pr['sku']))) {
        return [$g[0]['url'], true];
    }
    if ($pr && Records::fileOk($pr['image'])) {
        return [url('tep', ['e' => 'products', 'id' => $pr['id'], 'f' => 'image', 'xem' => 1, 'nho' => 1]), true];
    }
    return [asset('img/' . ($logos[$p['brand'] ?? ''] ?? 'ka-mark.png')), false];
};
$days = static function (?string $d): array {
    if (!$d) {
        return ['Chưa đặt hạn', ''];
    }
    $n = (int) floor((strtotime($d) - strtotime('today')) / 86400);
    return [$n < 0 ? 'Trễ ' . -$n . ' ngày' : ($n === 0 ? 'Hạn hôm nay' : 'Còn ' . $n . ' ngày'), $n < 0 ? 'bad' : ($n <= 7 ? 'warn' : '')];
};
$tabs = ['chay' => 'Đang chạy', 'cham' => 'Chậm / trễ hạn', 'xong' => 'Hoàn thành', 'tat-ca' => 'Tất cả'];
?>
<div class="dash">
    <?php if (($f = flash('rec'))): ?><?= view('records/_flash', ['flash' => $f]) ?><?php endif; ?>
    <?= hero_deco('layers', 'Quản lý dự án', 'Mỗi dự án là một thẻ: bấm vào để xem kế hoạch theo giai đoạn, tick việc xong, tài liệu và đối tác.', hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['folder', 'check', 'clock', 'trophy']) ?>

    <?= view('partials/kpi-board') ?>

    <?= view('partials/assign-board', ['projectId' => 0]) ?>

    <form class="pj-bar" method="get">
        <input type="hidden" name="p" value="du-an"><input type="hidden" name="loc" value="<?= e($loc) ?>">
        <nav class="pj-tabs">
            <?php foreach ($tabs as $k => $l): ?><a class="<?= $loc === $k ? 'on' : '' ?>" href="<?= e(url('du-an', ['loc' => $k] + ($q !== '' ? ['q' => $q] : []))) ?>"><?= e($l) ?></a><?php endforeach; ?>
        </nav>
        <label class="pj-search"><?= icon('search', 'ico sm') ?><input name="q" value="<?= e($q) ?>" placeholder="Tìm dự án..."></label>
    </form>

    <div class="pj-grid">
        <?php foreach ($projects as $p):
            $s = $stat[(int) $p['id']] ?? ['n' => 0, 'd' => 0, 'late' => 0];
            [$img, $photo] = $cover($p);
            [$dl, $dtone] = $days($p['deadline'] ?? null);
            $nx = $next[(int) $p['id']] ?? null;
            $pg = (float) $p['progress'];
        ?>
            <a class="pj-card panel" href="<?= e(url('du-an', ['id' => $p['id']])) ?>">
                <div class="pj-cover<?= $photo ? ' photo' : '' ?>"><img src="<?= e($img) ?>" alt="" loading="lazy"><?= cell_html((Records::tone((string) $p['status']) ?? 'info') . '|' . $p['status']) ?></div>
                <div class="pj-body">
                    <b class="pj-name"><?= e($p['name']) ?></b>
                    <small class="muted"><?= e(trim(($p['brand'] ?? '') . ' · ' . ($names[$p['owner']] ?? 'Chưa có người phụ trách'), ' ·')) ?></small>
                    <div class="pj-prog"><?= bar($pg, $pg >= 70 ? 'green' : 'yellow') ?><b><?= num($pg) ?>%</b></div>
                    <div class="pj-meta">
                        <span><?= icon('check', 'ico xs') ?> <?= num((float) $s['d']) ?>/<?= num((float) $s['n']) ?> việc</span>
                        <?php if ((int) $s['late'] > 0): ?><span class="bad"><?= icon('clock', 'ico xs') ?> <?= num((float) $s['late']) ?> việc trễ</span><?php endif; ?>
                        <span class="<?= $dtone ?>"><?= icon('calendar', 'ico xs') ?> <?= e($dl) ?></span>
                    </div>
                    <?php if ($nx): ?><p class="pj-next"><?= icon('flag', 'ico xs') ?> Việc tiếp theo: <?= e($nx['title']) ?><?= $nx['deadline'] ? ' · ' . date('d/m', strtotime($nx['deadline'])) : '' ?></p><?php endif; ?>
                </div>
            </a>
        <?php endforeach; ?>
        <?php if (!$projects): ?>
            <section class="panel pj-empty"><?= icon('layers') ?><p><?= $q !== '' ? 'Không có dự án khớp "' . e($q) . '".' : 'Chưa có dự án ở mục này.' ?></p>
                <a class="btn-gold" href="<?= e(url('ql', ['e' => 'projects', 'new' => 1, 'back' => url('du-an')])) ?>"><?= icon('plus', 'ico sm') ?> Tạo dự án</a></section>
        <?php endif; ?>
    </div>

    <div class="row c2">
        <section class="panel">
            <?php $dn = $info['donut'] ?? []; $dt = array_sum(array_column($dn, 1)); ?>
            <?= ph('pie', 'Trạng thái dự án', data_tag(true)) ?>
            <div class="donut-wrap">
                <?= chart_donut($dt ? $dn : [['Chưa có', 1, '#3a4a6b']], num($dt), 'dự án', 130) ?>
                <ul class="legend" style="min-width:140px;gap:8px">
                    <?php foreach ($dn as [$l, $v, $c]): ?><li><i style="background:<?= $c ?>;color:<?= $c ?>"></i><span><?= e($l) ?></span><b><?= num($v) ?></b></li><?php endforeach; ?>
                </ul>
            </div>
        </section>
        <?= list_panel($info['side'], 'flag', 'flag') ?>
    </div>
</div>

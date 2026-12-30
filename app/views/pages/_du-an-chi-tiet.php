<?php
/** Không gian một dự án: tổng quan, giai đoạn, việc (tick nhanh), tài liệu, bài toán giá, đối tác, bộ ảnh, bình luận. @var int $pid */
$def = Records::def('projects');
$p = Records::find('projects', $pid);
if (!$p) {
    echo '<div class="dash"><section class="panel pj-empty">' . icon('layers') . '<p>Không tìm thấy dự án (có thể đã bị xoá).</p><a class="btn-gold" href="' . e(url('du-an')) . '">Về danh sách dự án</a></section></div>';
    return;
}
$names = Users::names();
$me = Perm::me()['username'];
$tdef = Records::def('tasks');
$canEdit = Perm::canEdit($def, $p);
$product = !empty($p['product_id']) ? Records::find('products', (int) $p['product_id']) : null;
$gallery = $product ? Launches::gallery($product['sku']) : [];
$back = url('du-an', ['id' => $pid]);

$all = Records::rows('tasks', ['filters' => ['project_id' => $pid], 'limit' => 500, 'order' => "t.phase IS NULL, t.phase, t.deadline IS NULL, t.deadline ASC, t.id ASC"]);
$now = time();
$isLate = static fn ($t) => $t['status'] !== 'Hoàn thành' && $t['deadline'] && strtotime($t['deadline']) < $now;
$view = in_array($_GET['viec'] ?? '', ['chua', 'cua-toi', 'tre', 'xong'], true) ? $_GET['viec'] : 'tat-ca';
$tasks = array_values(array_filter($all, static fn ($t) => match ($view) {
    'chua' => $t['status'] !== 'Hoàn thành',
    'xong' => $t['status'] === 'Hoàn thành',
    'cua-toi' => $t['assignee'] === $me,
    'tre' => $isLate($t),
    default => true,
}));
$phases = [];
foreach ($all as $t) {
    $k = trim((string) ($t['phase'] ?? '')) ?: 'Việc khác';
    $phases[$k] ??= ['n' => 0, 'd' => 0, 'late' => 0, 'from' => null, 'to' => null];
    $phases[$k]['n']++;
    $phases[$k]['d'] += $t['status'] === 'Hoàn thành' ? 1 : 0;
    $phases[$k]['late'] += $isLate($t) ? 1 : 0;
    if ($t['deadline']) {
        $d = substr((string) $t['deadline'], 0, 10);
        $phases[$k]['from'] = min($phases[$k]['from'] ?? $d, $d);
        $phases[$k]['to'] = max($phases[$k]['to'] ?? $d, $d);
    }
}
$groups = [];
foreach ($tasks as $t) {
    $groups[trim((string) ($t['phase'] ?? '')) ?: 'Việc khác'][] = $t;
}
$nDone = count(array_filter($all, static fn ($t) => $t['status'] === 'Hoàn thành'));
$nLate = count(array_filter($all, $isLate));
$nMine = count(array_filter($all, static fn ($t) => $t['assignee'] === $me && $t['status'] !== 'Hoàn thành'));
$week = count(array_filter($all, static fn ($t) => $t['status'] !== 'Hoàn thành' && $t['deadline'] && strtotime($t['deadline']) >= $now && strtotime($t['deadline']) < $now + 7 * 86400));
$pg = (float) $p['progress'];
$dl = $p['deadline'] ? (int) floor((strtotime($p['deadline']) - strtotime('today')) / 86400) : null;
$docs = Records::rows('docs', ['filters' => ['project_id' => $pid], 'limit' => 20, 'order' => 't.id ASC']);
$bookings = $product && Perm::can('kol_bookings') ? Records::rows('kol_bookings', ['filters' => ['product_id' => $product['id']], 'limit' => 20, 'order' => 't.air_at IS NULL, t.air_at ASC, t.id ASC']) : [];
$kolNames = $bookings ? Records::options('kols') : [];
$econ = $product && Perm::isManager() ? Launches::economics($p, $product) : [];
$partners = array_filter(array_map('trim', preg_split('/\R/', (string) ($p['partners'] ?? ''))));
$tabs = ['tat-ca' => 'Tất cả', 'chua' => 'Chưa xong', 'cua-toi' => 'Việc của tôi' . ($nMine ? ' (' . $nMine . ')' : ''), 'tre' => 'Trễ hạn' . ($nLate ? ' (' . $nLate . ')' : ''), 'xong' => 'Đã xong'];
$cover = $gallery[0]['url'] ?? ($product && Records::fileOk($product['image']) ? url('tep', ['e' => 'products', 'id' => $product['id'], 'f' => 'image', 'xem' => 1]) : asset('img/' . (['Q.P Cosmétique' => 'qp-cosmetique.png', 'ALAN Farm' => 'alan-farm.png'][$p['brand'] ?? ''] ?? 'ka-mark.png')));
$money = static fn (float $v) => number_format(round($v / 100) * 100, 0, ',', '.') . 'đ';
?>
<div class="dash pj-ws">
    <?php if (($f = flash('rec'))): ?><?= view('records/_flash', ['flash' => $f]) ?><?php endif; ?>

    <section class="panel pj-hero">
        <div class="pj-hero-img<?= $gallery || ($product['image'] ?? null) ? ' photo' : '' ?>"><img src="<?= e($cover) ?>" alt=""></div>
        <div class="pj-hero-main">
            <a class="pj-back" href="<?= e(url('du-an')) ?>"><?= icon('arrow-left', 'ico xs') ?> Tất cả dự án</a>
            <h1><?= e($p['name']) ?></h1>
            <div class="pj-chips">
                <?= cell_html((Records::tone((string) $p['status']) ?? 'info') . '|' . $p['status']) ?>
                <?php if ($p['brand']): ?><span class="pj-chip"><?= icon('star', 'ico xs') ?> <?= e($p['brand']) ?></span><?php endif; ?>
                <span class="pj-chip"><?= icon('user', 'ico xs') ?> <?= e($names[$p['owner']] ?? 'Chưa có người phụ trách') ?></span>
                <?php if ($p['start_date'] || $p['deadline']): ?><span class="pj-chip"><?= icon('calendar', 'ico xs') ?> <?= $p['start_date'] ? date('d/m/Y', strtotime($p['start_date'])) : '…' ?> → <?= $p['deadline'] ? date('d/m/Y', strtotime($p['deadline'])) : '…' ?></span><?php endif; ?>
                <?php if ($dl !== null && $p['status'] !== 'Hoàn thành'): ?><span class="pj-chip <?= $dl < 0 ? 'bad' : ($dl <= 7 ? 'warn' : '') ?>"><?= icon('clock', 'ico xs') ?> <?= $dl < 0 ? 'Trễ ' . -$dl . ' ngày' : 'Còn ' . $dl . ' ngày' ?></span><?php endif; ?>
                <?php if ((float) $p['budget'] > 0 && Perm::isManager()): ?><span class="pj-chip"><?= icon('wallet', 'ico xs') ?> Ngân sách <?= e(money_short((float) $p['budget'])) ?></span><?php endif; ?>
            </div>
            <?php if ($p['description']): ?><p class="pj-desc"><?= nl2br(e($p['description'])) ?></p><?php endif; ?>
            <div class="hero-btns">
                <button type="button" class="btn-gold" data-gv-new=""><?= icon('plus', 'ico sm') ?> Giao việc</button>
                <a class="btn-ghost" href="#giao-viec"><?= icon('users', 'ico sm') ?> Xem theo người</a>
                <?php if ($canEdit): ?><a class="btn-ghost" href="<?= e(url('ql', ['e' => 'projects', 'id' => $pid, 'sua' => 1, 'back' => $back])) ?>"><?= icon('settings', 'ico sm') ?> Sửa thông tin dự án</a><?php endif; ?>
                <a class="btn-ghost" href="<?= e(url('ql', ['e' => 'docs', 'new' => 1, 'project_id' => $pid, 'category' => 'Kế hoạch dự án', 'back' => $back])) ?>"><?= icon('book', 'ico sm') ?> Thêm tài liệu</a>
                <?php if ($product): ?><a class="btn-ghost" href="<?= e(url('ql', ['e' => 'products', 'id' => $product['id'], 'back' => $back])) ?>"><?= icon('package', 'ico sm') ?> Sản phẩm / SKU</a><?php endif; ?>
            </div>
        </div>
        <div class="pj-hero-ring"><?= ring($pg, $pg >= 70 ? '#3ecf8e' : '#f2c351', 112) ?><small class="muted">Tiến độ tự tính theo việc</small></div>
    </section>

    <div class="pj-kpis">
        <div class="pj-kpi"><b><?= num($nDone) ?>/<?= num(count($all)) ?></b><span>việc đã xong</span></div>
        <div class="pj-kpi <?= $nLate ? 'bad' : '' ?>"><b><?= num($nLate) ?></b><span>việc trễ hạn</span></div>
        <div class="pj-kpi"><b><?= num($week) ?></b><span>việc đến hạn 7 ngày tới</span></div>
        <div class="pj-kpi"><b><?= num(count($docs)) ?></b><span>tài liệu, kịch bản</span></div>
    </div>

    <?php if (count($phases) > 1): ?>
        <nav class="pj-steps" aria-label="Giai đoạn">
            <?php foreach ($phases as $name => $ph): $pct = $ph['n'] ? 100 * $ph['d'] / $ph['n'] : 0; ?>
                <a class="pj-step <?= $pct >= 100 ? 'done' : ($ph['d'] > 0 || ($ph['from'] && $ph['from'] <= date('Y-m-d')) ? 'now' : '') ?>" href="#gd-<?= e(md5($name)) ?>">
                    <span class="pj-step-dot"><?= $pct >= 100 ? icon('check', 'ico xs') : '' ?></span>
                    <b><?= e($name) ?></b>
                    <small><?= $ph['from'] ? date('d/m', strtotime($ph['from'])) . ($ph['to'] !== $ph['from'] ? ' – ' . date('d/m', strtotime($ph['to'])) : '') : '' ?> · <?= $ph['d'] ?>/<?= $ph['n'] ?> việc</small>
                    <i style="--w:<?= round($pct) ?>%"></i>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <?= view('partials/kpi-dialog') ?>
    <?= view('partials/assign-board', ['projectId' => $pid, 'phases' => array_values(array_diff(array_keys($phases), ['Việc khác']))]) ?>

    <div class="dash-grid">
        <div class="dash-col">
            <section class="panel">
                <?= ph('tasks', 'Việc theo giai đoạn', '<a class="more" href="' . e(url('ql', ['e' => 'tasks', 'project_id' => $pid])) . '">Dạng bảng ' . icon('arrow-right', 'ico xs') . '</a>') ?>
                <nav class="pj-tabs sm">
                    <?php foreach ($tabs as $k => $l): ?><a class="<?= $view === $k ? 'on' : '' ?>" href="<?= e(url('du-an', ['id' => $pid] + ($k !== 'tat-ca' ? ['viec' => $k] : []))) ?>"><?= e($l) ?></a><?php endforeach; ?>
                </nav>
                <?php foreach ($groups as $name => $list): $ph = $phases[$name]; ?>
                    <div class="pj-phase" id="gd-<?= e(md5($name)) ?>">
                        <h3><?= e($name) ?> <small class="muted"><?= $ph['d'] ?>/<?= $ph['n'] ?> xong<?= $ph['late'] ? ' · <span class="bad">' . $ph['late'] . ' trễ</span>' : '' ?></small></h3>
                        <ul class="pj-tasks">
                            <?php foreach ($list as $t):
                                $done = $t['status'] === 'Hoàn thành';
                                $late = $isLate($t);
                                $can = Perm::canEdit($tdef, $t);
                            ?>
                                <li class="<?= $done ? 'done' : '' ?><?= $late ? ' late' : '' ?>">
                                    <?php if (!$done && $can && WorkKpi::finishBlock($t) !== null): ?>
                                        <span data-id="<?= (int) $t['id'] ?>"><input type="hidden" data-v="title" value="<?= e($t['title']) ?>"><?php if ($t['status'] !== 'Chờ duyệt'): ?><button type="button" class="pj-check" data-kp-send="task" title="Báo cáo kết quả và hoàn thành" aria-label="Báo cáo kết quả và hoàn thành"></button><?php else: ?><span class="pj-check off" title="Đang chờ lead duyệt"></span><?php endif; ?></span>
                                    <?php elseif ($can): ?>
                                        <form method="post" action="<?= e(url('du-an-viec')) ?>">
                                            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $t['id'] ?>"><input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? $back) ?>">
                                            <button class="pj-check" name="status" value="<?= $done ? 'Cần làm' : 'Hoàn thành' ?>" title="<?= $done ? 'Mở lại việc' : 'Đánh dấu đã xong' ?>" aria-label="<?= $done ? 'Mở lại việc' : 'Đánh dấu đã xong' ?>"><?= $done ? icon('check', 'ico xs') : '' ?></button>
                                        </form>
                                    <?php else: ?>
                                        <span class="pj-check off" title="Chỉ người được giao, người tạo hoặc quản lý tick được"><?= $done ? icon('check', 'ico xs') : '' ?></span>
                                    <?php endif; ?>
                                    <a class="pj-task" href="<?= e(url('ql', ['e' => 'tasks', 'id' => $t['id'], 'back' => $back])) ?>">
                                        <b><?= e($t['title']) ?><?= Checklist::chip($t) ?></b>
                                        <?php if ($t['description']): ?><small class="muted"><?= e(mb_strimwidth((string) $t['description'], 0, 160, '…')) ?></small><?php endif; ?>
                                    </a>
                                    <span class="pj-who"><?= icon('user', 'ico xs') ?> <?= e($names[$t['assignee']] ?? 'Chưa giao') ?></span>
                                    <span class="pj-due <?= $late ? 'bad' : '' ?>"><?= $t['deadline'] ? date('d/m', strtotime($t['deadline'])) : '—' ?></span>
                                    <?php if (!$done && in_array($t['priority'], ['Cao', 'Khẩn cấp'], true)): ?><?= cell_html((Records::tone((string) $t['priority']) ?? 'warn') . '|' . $t['priority']) ?><?php endif; ?>
                                    <?php if (!$done && $t['status'] !== 'Cần làm'): ?><?= cell_html((Records::tone((string) $t['status']) ?? 'info') . '|' . $t['status']) ?><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
                <?php if (!$tasks): ?><p class="muted"><?= $all ? 'Không có việc nào ở mục này.' : 'Dự án chưa có việc. Bấm "Giao việc" để giao việc đầu tiên.' ?></p><?php endif; ?>
            </section>

            <?php if ($docs): ?>
                <section class="panel">
                    <?= ph('book', 'Kế hoạch, kịch bản, tài liệu') ?>
                    <?php foreach ($docs as $i => $d): ?>
                        <details class="pj-doc" <?= $i === 0 ? 'open' : '' ?>>
                            <summary><?= icon('file', 'ico sm') ?> <b><?= e($d['title']) ?></b> <small class="muted"><?= e((string) $d['category']) ?></small></summary>
                            <?php if ($d['content']): ?><div class="pj-doc-body"><?= nl2br(e((string) $d['content'])) ?></div><?php endif; ?>
                            <?php if ($d['link']): ?><p><a class="gold" href="<?= e($d['link']) ?>" target="_blank" rel="noopener"><?= icon('link', 'ico xs') ?> Mở link tài liệu</a></p><?php endif; ?>
                            <p><a class="more" href="<?= e(url('ql', ['e' => 'docs', 'id' => $d['id'], 'back' => $back])) ?>"><?= icon('settings', 'ico xs') ?> Sửa / tải tệp</a></p>
                        </details>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </div>

        <div class="dash-side">
            <?php if ($product):
                // Bán thật của SKU dự án: TikTok Shop + Shopee + đơn tay (Metrics::productRanking), từ ngày ra mắt / bắt đầu dự án
                $lFrom = (string) ($product['launch_date'] ?: ($p['start_date'] ?? '') ?: date('Y-m-d', strtotime('-29 day')));
                $lFrom = substr($lFrom, 0, 10);
                $sale = static function (string $a, string $b) use ($product): array {
                    if ($a > $b) { return ['qty' => 0, 'rev' => 0.0, 'ch' => []]; }
                    foreach (Metrics::productRanking($a, $b, '', false)['rows'] ?? [] as $r) {
                        if ((int) $r['pid'] === (int) $product['id']) { return ['qty' => (int) $r['qty'], 'rev' => (float) $r['rev'], 'ch' => $r['channels'] ?? []]; }
                    }
                    return ['qty' => 0, 'rev' => 0.0, 'ch' => []];
                };
                $today = date('Y-m-d');
                $sAll = $sale($lFrom, $today);
                $s7 = $sale(max($lFrom, date('Y-m-d', strtotime('-6 day'))), $today);
                $sT = $sale(max($lFrom, $today), $today);
                $started = $lFrom <= $today;
                $daysOn = $started ? (int) ((strtotime($today) - strtotime($lFrom)) / 86400) + 1 : 0; ?>
                <section class="panel">
                    <?= ph('trending', 'Bán thật sau ra mắt', data_tag(true), e($product['sku'])) ?>
                    <?php if (!$started): ?>
                        <p class="muted">Ra mắt ngày <?= e(date('d/m/Y', strtotime($lFrom))) ?> (còn <?= num((strtotime($lFrom) - strtotime($today)) / 86400) ?> ngày). Từ ngày đó CRM tự cộng đơn TikTok Shop, Shopee và đơn tay của SKU này.</p>
                    <?php else: ?>
                        <div class="pj-econ"><dl>
                            <dt>Hôm nay</dt><dd><?= num($sT['qty']) ?> sp · <?= e(RevLock::money(vnd($sT['rev']))) ?></dd>
                            <dt>7 ngày</dt><dd><?= num($s7['qty']) ?> sp · <?= e(RevLock::money(vnd($s7['rev']))) ?></dd>
                            <dt>Từ <?= e(date('d/m', strtotime($lFrom))) ?> (<?= $daysOn ?> ngày)</dt><dd class="gold"><b><?= num($sAll['qty']) ?> sp · <?= e(RevLock::money(vnd($sAll['rev']))) ?></b></dd>
                            <dt>Trung bình / ngày</dt><dd><?= num($sAll['qty'] / max(1, $daysOn), 1) ?> sp</dd>
                            <?php foreach ($sAll['ch'] as $chn => $v): ?><dt>· <?= e($chn) ?></dt><dd><?= e(vnd((float) $v)) ?></dd><?php endforeach; ?>
                        </dl></div>
                        <small class="muted">Đơn sàn tự đồng bộ 10 phút / lần, đơn huỷ / chưa thanh toán không tính. Ghép SKU theo mã SKU, mã TikTok, mã Shopee của sản phẩm.</small>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if ($econ): ?>
                <section class="panel">
                    <?= ph('coins', 'Bài toán giá') ?>
                    <?php foreach ($econ as $r): ?>
                        <div class="pj-econ">
                            <div class="pj-econ-h"><b><?= e($r['label']) ?></b><b class="gold"><?= e($money($r['price'])) ?></b></div>
                            <dl>
                                <dt>Giá vốn</dt><dd><?= e($money($r['cost'])) ?></dd>
                                <dt>Phí sàn + hoàn (~<?= str_replace('.', ',', (string) (Launches::FEE_PCT + Launches::RETURN_PCT)) ?>%)</dt><dd><?= e($money($r['fee'])) ?></dd>
                                <dt>VAT <?= num(Launches::vatPct()) ?>%</dt><dd><?= e($money($r['vat'])) ?></dd>
                                <dt>Lãi trước quảng cáo</dt><dd class="<?= $r['profit'] > 0 ? 'ok' : 'bad' ?>"><?= e($money($r['profit'])) ?> · <?= num($r['margin']) ?>%</dd>
                                <dt>ROAS hoà vốn</dt><dd><?= $r['roas'] ? e(number_format($r['roas'], 1, ',', '.')) : 'lỗ' ?></dd>
                                <dt>Đơn KOC hoa hồng 15%</dt><dd class="<?= $r['aff15'] > 0 ? '' : 'bad' ?>"><?= e($money($r['aff15'])) ?></dd>
                            </dl>
                        </div>
                    <?php endforeach; ?>
                    <small class="muted">Phí theo số liệu TikTok Shop 30 ngày gần nhất, chỉ để ước tính. Quảng cáo phải đạt ROAS cao hơn ROAS hoà vốn mới có lãi.</small>
                </section>
            <?php elseif ($product && Perm::isManager()): ?>
                <section class="panel"><?= ph('coins', 'Bài toán giá') ?><p class="muted">Nhập giá vốn và giá bán ở <a class="gold" href="<?= e(url('ql', ['e' => 'products', 'id' => $product['id'], 'back' => $back])) ?>">Sản phẩm / SKU</a> để CRM tính lãi mỗi đơn.</p></section>
            <?php endif; ?>

            <?php if ($partners || $bookings): ?>
                <section class="panel">
                    <?= ph('handshake', 'Đối tác & live', Perm::can('kol_bookings') ? '<a class="more" href="' . e(url('ql', ['e' => 'kol_bookings', 'new' => 1, 'product_id' => $product['id'] ?? '', 'back' => $back])) . '">' . icon('plus', 'ico xs') . ' Thêm lịch</a>' : '') ?>
                    <ul class="list">
                        <?php foreach ($bookings as $b): ?>
                            <li><?= icon('video') ?><a class="t" href="<?= e(url('ql', ['e' => 'kol_bookings', 'id' => $b['id'], 'back' => $back])) ?>"><?= e($kolNames[(int) $b['kol_id']] ?? '—') ?><br><small class="muted"><?= e($b['title']) ?> · <?= $b['air_at'] ? date('d/m H:i', strtotime($b['air_at'])) : 'chưa chốt ngày' ?></small></a><?= cell_html((Records::tone((string) $b['status']) ?? 'info') . '|' . $b['status']) ?></li>
                        <?php endforeach; ?>
                        <?php if (!$bookings): foreach ($partners as $pt): ?><li><?= icon('user') ?><span class="t"><?= e($pt) ?></span></li><?php endforeach; endif; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <?php if ($gallery): ?>
                <section class="panel">
                    <?= ph('image', 'Bộ ảnh sản phẩm', '<small>' . count($gallery) . ' ảnh</small>') ?>
                    <div class="pj-gallery">
                        <?php foreach ($gallery as $g): ?><a href="<?= e($g['url']) ?>" target="_blank" rel="noopener" title="<?= e($g['name']) ?>" download><img src="<?= e($g['url']) ?>" alt="<?= e($g['name']) ?>" loading="lazy"></a><?php endforeach; ?>
                    </div>
                    <small class="muted">Bấm ảnh để mở / tải về dùng cho sàn, live, video.</small>
                </section>
            <?php endif; ?>

            <?= view('records/_comments', ['e' => 'projects', 'id' => $pid]) ?>
        </div>
    </div>
</div>

<?php
/** @var array $user @var array $info */
// Studio Live KA: phương án team live (LiveTeam) + nhật ký phiên live thật (entity live_sessions)
$plan = null;
$sess = ['n' => 0, 'min' => 0, 'rev' => 0.0, 'orders' => 0, 'viewers' => 0];
$byShift = [];
$byHost = [];
$recent = [];
if (Records::ready()) {
    try {
        $plan = LiveTeam::plan();
        Records::query('SELECT 1 FROM ka_live_sessions LIMIT 1');
        $rows = Records::query("SELECT shift, host, duration_min, revenue, orders, viewers FROM ka_live_sessions WHERE live_date >= CURDATE() - INTERVAL 29 DAY");
        foreach ($rows as $r) {
            $sess['n']++;
            $sess['min'] += (int) $r['duration_min'];
            $sess['rev'] += (float) $r['revenue'];
            $sess['orders'] += (int) $r['orders'];
            $sess['viewers'] += (int) $r['viewers'];
            $ks = (string) $r['shift'];
            $kh = (string) ($r['host'] ?: '(chưa ghi)');
            $byShift[$ks] ??= ['n' => 0, 'min' => 0, 'rev' => 0.0, 'orders' => 0];
            $byHost[$kh] ??= ['n' => 0, 'min' => 0, 'rev' => 0.0, 'orders' => 0];
            foreach (['n' => 1, 'min' => (int) $r['duration_min'], 'rev' => (float) $r['revenue'], 'orders' => (int) $r['orders']] as $f => $v) {
                $byShift[$ks][$f] += $v;
                $byHost[$kh][$f] += $v;
            }
        }
        uasort($byHost, static fn ($a, $b) => $b['rev'] <=> $a['rev']);
        $recent = Records::query('SELECT id, live_date, shift, title, host, duration_min, orders, revenue FROM ka_live_sessions ORDER BY live_date DESC, id DESC LIMIT 8');
    } catch (Throwable) {
    }
}
$tt = [];
$ttState = null;
$ttShift = [];
try {
    if (TikTokShop::configured()) {
        $ttState = TikTokLive::state();
        $tt = TikTokLive::recent(30);
        foreach ($tt as $r) {
            $k = TikTokLive::shiftOf((int) $r['start_time'], $plan['ca'] ?? []);
            $ttShift[$k] ??= ['n' => 0, 'min' => 0, 'rev' => 0.0, 'orders' => 0, 'viewers' => 0];
            $ttShift[$k]['n']++;
            $ttShift[$k]['min'] += max(0, (int) $r['end_time'] - (int) $r['start_time']) / 60;
            $ttShift[$k]['rev'] += (float) $r['gmv'];
            $ttShift[$k]['orders'] += (int) $r['sku_orders'];
            $ttShift[$k]['viewers'] += (int) $r['viewers'];
        }
        if ($tt) {
            // Có số liệu TikTok thật => dùng cho các chỉ số đầu trang (đè số nhập tay)
            $sess = ['n' => count($tt), 'min' => array_sum(array_column($ttShift, 'min')), 'rev' => array_sum(array_column($ttShift, 'rev')),
                'orders' => array_sum(array_column($ttShift, 'orders')), 'viewers' => array_sum(array_column($ttShift, 'viewers'))];
            $byShift = $ttShift;
        }
    }
} catch (Throwable) {
}
// Phòng Live (bấm Bắt đầu / Kết thúc): cộng vào xếp hạng host + hiệu quả theo ca
try {
    $lrHosts = LiveRoom::hosts();
    foreach (LiveRoom::runs(date('Y-m-d', strtotime('-29 day')), date('Y-m-d')) as $r) {
        $kh = $lrHosts[(int) $r['host_id']]['name'] ?? '?';
        $byHost[$kh] ??= ['n' => 0, 'min' => 0, 'rev' => 0.0, 'orders' => 0];
        $byHost[$kh]['n']++;
        $byHost[$kh]['min'] += $r['m']['sec'] / 60;
        $byHost[$kh]['rev'] += $r['m']['rev'];
        $byHost[$kh]['orders'] += $r['m']['orders'];
        if (!$tt) {
            $sess['n']++;
            $sess['min'] += $r['m']['sec'] / 60;
            $sess['rev'] += $r['m']['rev'];
            $sess['orders'] += $r['m']['orders'];
            $ks = 'Phòng Live · ' . date('H', (int) $r['started_at']) . 'h';
            $sh = LiveRoom::shiftAt((int) $r['host_id'], (int) $r['started_at']);
            if ($sh) { $ks = 'Ca ' . LiveRoom::slotLabel((int) $sh['start_min'], (int) $sh['end_min']); }
            $byShift[$ks] ??= ['n' => 0, 'min' => 0, 'rev' => 0.0, 'orders' => 0];
            foreach (['n' => 1, 'min' => $r['m']['sec'] / 60, 'rev' => $r['m']['rev'], 'orders' => $r['m']['orders']] as $f => $v) { $byShift[$ks][$f] += $v; }
        }
    }
    uasort($byHost, static fn ($a, $b) => $b['rev'] <=> $a['rev']);
} catch (Throwable) {
}
$names = Records::ready() ? Users::names() : [];
$perHour = static fn (array $x) => $x['min'] > 0 ? $x['rev'] / ($x['min'] / 60) : 0;
$hh = static fn (int $h) => sprintf('%02d:00', $h % 24);
$mgr = Perm::isManager();
?>
<div class="dash">
    <section class="panel agents-head">
        <div><h1 style="margin:0;font-size:22px"><?= icon('video') ?> Studio Live KA</h1>
            <p class="muted" style="margin:4px 0 0">Team live của King Alan: khung giờ vàng tính từ đơn thật theo giờ, lịch ca, nhân sự, KPI và nhật ký từng phiên live để đo hiệu quả host / ca.</p></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn-gold" href="<?= e(url('phong-live')) ?>"><?= icon('video', 'ico sm') ?> Phòng Live</a>
            <a class="btn-ghost" href="<?= e(url('ql', ['e' => 'live_sessions', 'new' => 1])) ?>"><?= icon('plus', 'ico sm') ?> Ghi phiên live</a>
            <?php if ($mgr): ?><a class="btn-ghost" href="<?= e(url('ka-ai', ['agent' => 'team-live']) . '#agent-form') ?>"><?= icon('settings', 'ico sm') ?> Chỉnh phương án (AI)</a><?php endif; ?>
        </div>
    </section>

    <?php $slFl = flash('live'); if ($slFl): [$slT, $slM] = explode('|', $slFl, 2) + [1 => '']; ?><p class="<?= $slT === 'ok' ? '' : 'bad' ?>" style="margin:0<?= $slT === 'ok' ? ';color:var(--ok)' : '' ?>"><?= e($slM) ?></p><?php endif; ?>
    <?php require __DIR__ . '/../partials/live-watch.php'; ?>

    <?= kpi_row([
        ['Phiên live 30 ngày', num($sess['n']), num($sess['min'] / 60, 1) . ' giờ live', ''],
        ['Doanh thu live 30 ngày', $mgr ? vnd($sess['rev']) : '—', $mgr ? num($sess['orders']) . ' đơn' : 'Chỉ CEO / quản lý xem doanh thu', ''],
        ['Doanh thu / giờ live', $mgr ? vnd($perHour($sess)) : '—', 'Từ nhật ký phiên live', ''],
        ['Lượt xem 30 ngày', num($sess['viewers']), $sess['viewers'] > 0 ? num($sess['orders'] / $sess['viewers'] * 100, 2) . '% xem → đơn' : 'Chưa có số liệu', ''],
    ], ['video', 'coins', 'trending', 'users']) ?>

    <?php if ($ttState !== null): ?>
        <section class="panel">
            <?= ph('video', 'Phiên LIVE TikTok (tự động)', '<span class="muted">' . ($ttState['at'] ? 'cập nhật ' . e(date('H:i d/m', $ttState['at'])) : 'chưa đồng bộ') . ($ttState['latest'] ? ' · TikTok có số liệu đến ' . e(date('d/m', strtotime($ttState['latest']))) : '') . '</span>') ?>
            <?php if ($ttState['error'] !== '' && !$tt): ?>
                <p class="bad" style="margin-top:0"><?= icon('lock', 'ico sm') ?> <?= e($ttState['error']) ?></p>
            <?php elseif (!$tt): ?>
                <p class="muted" style="margin-top:0">Hệ thống tự lấy số liệu từng phiên LIVE của shop TikTok mỗi 2 giờ (sau khi phiên kết thúc). Chưa có phiên nào trong 30 ngày, hoặc app CRM chưa được TikTok cấp quyền Analytics.</p>
            <?php else: ?>
                <div class="table-wrap"><table class="table">
                    <thead><tr><th>Bắt đầu</th><th>Ca</th><th>Phiên</th><th>Thời lượng</th><th>Người xem</th><th>Đỉnh</th><th>Xem TB</th><th>Click SP</th><th>Đơn</th><?php if ($mgr): ?><th>GMV</th><?php endif; ?></tr></thead>
                    <tbody><?php foreach (array_slice($tt, 0, 20) as $r): $dur = max(0, (int) $r['end_time'] - (int) $r['start_time']); ?>
                        <tr><td><?= e(date('H:i d/m', (int) $r['start_time'])) ?></td><td><?= e(TikTokLive::shiftOf((int) $r['start_time'], $plan['ca'] ?? [])) ?></td>
                            <td><?= e(mb_substr((string) $r['title'], 0, 60)) ?><br><small class="muted">@<?= e((string) $r['username']) ?></small></td>
                            <td><?= intdiv($dur, 3600) ?>h<?= sprintf('%02d', intdiv($dur % 3600, 60)) ?></td><td><?= num((int) $r['viewers']) ?></td><td><?= num((int) $r['pcu']) ?></td>
                            <td><?= (int) $r['avg_view_sec'] ?>s</td><td><?= num((int) $r['product_clicks']) ?></td><td><?= num((int) $r['sku_orders']) ?></td><?php if ($mgr): ?><td><?= vnd((float) $r['gmv']) ?></td><?php endif; ?></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($plan): ?>
        <div class="grid-2">
            <section class="panel">
                <?= ph('clock', 'Lịch ca mỗi ngày', '<span class="muted">' . ($plan['du_lieu']['so_don'] > 0 ? 'từ ' . num($plan['du_lieu']['so_don']) . ' đơn ' . $plan['du_lieu']['so_ngay'] . ' ngày qua' : 'chưa có dữ liệu đơn: khung giờ phổ biến') . '</span>') ?>
                <ul class="list">
                    <?php foreach ($plan['ca'] as $s): ?>
                        <li><?= icon('video') ?><span class="t"><b><?= e($s['ten']) ?> · <?= $hh($s['tu']) ?>–<?= $hh($s['den']) ?></b><br><small class="muted">1 host + <?= (int) $s['tuong_tac'] ?> tương tác<?= $s['gio_hot'] ? ' · giờ hot ' . e(implode(', ', array_map($hh, $s['gio_hot']))) : '' ?></small></span>
                            <?php if ($mgr && $s['ti_trong_dt'] !== null): ?><span class="muted"><?= num($s['ti_trong_dt'], 1) ?>% DT ngày</span><?php endif; ?></li>
                    <?php endforeach; ?>
                    <li><?= icon('sparkles') ?><span class="t"><b>Ngày sale · 23:00–02:00</b><br><small class="muted">Ca đêm thêm: 1 host + 1 tương tác, phụ cấp <?= vnd($plan['cfg']['phu_cap_dem_sale']) ?>/người. Sắp tới: <?= e(implode(', ', array_map(static fn ($d) => $d[1] . ' (' . date('d/m', strtotime($d[0])) . ')', $plan['sale_days']))) ?></small></span></li>
                </ul>
            </section>
            <section class="panel">
                <?= ph('chart', 'Khung giờ vàng (đơn theo giờ)', '<span class="muted">vàng = giờ đang live, đỏ = giờ hot</span>') ?>
                <?php
                $liveH = [];
                foreach ($plan['ca'] as $s) { foreach (range($s['tu'], $s['den'] - 1) as $i) { $liveH[$i] = true; } }
                $colors = [];
                foreach (range(0, 23) as $i) { $colors[] = in_array($i, $plan['gio_hot'], true) ? '#ff7a85' : (isset($liveH[$i]) ? '#f2c351' : 'rgba(154,166,194,.45)'); }
                $series = array_map(static fn ($x) => $mgr ? round($x['rev']) : $x['orders'], $plan['du_lieu']['theo_gio']);
                ?>
                <?= ka_chart('sl-hours', ['type' => 'bar', 'data' => ['labels' => array_map(static fn ($i) => sprintf('%02dh', $i), range(0, 23)),
                    'datasets' => [['label' => $mgr ? 'Doanh thu' : 'Số đơn', 'fmt' => $mgr ? 'vnd' : 'num', 'data' => $series, 'backgroundColor' => $colors, 'borderRadius' => 4]]],
                    'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true, 'fmt' => $mgr ? 'vnd' : 'num']]]], 230) ?>
            </section>
        </div>

        <div class="grid-2">
            <section class="panel">
                <?= ph('users', 'Nhân sự team live (' . (int) $plan['tong_nguoi'] . ' người)') ?>
                <ul class="list">
                    <?php foreach ($plan['nhan_su'] as $r): ?>
                        <li><?= icon('users') ?><span class="t"><b><?= e($r['vi_tri']) ?></b><br><small class="muted"><?= (int) $r['so_nguoi'] ?> người<?= $mgr ? ' × ' . vnd($r['luong']) . ($r['thuong_kpi'] > 0 ? ' (cố định ' . vnd($r['co_dinh']) . ' + KPI ' . vnd($r['thuong_kpi']) . ')' : ' (cố định)') : '' ?></small></span></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($mgr): ?>
                    <p class="muted" style="margin:8px 0 0">Tổng chi <?= vnd($plan['tong_chi']) ?> / quỹ <?= vnd($plan['cfg']['quy_luong']) ?> (gồm dự phòng ca đêm sale <?= vnd($plan['du_phong_dem_sale']) ?>)<?= $plan['con_du'] > 0 ? ', dư ' . vnd($plan['con_du']) . ' làm thưởng vượt KPI' : '' ?>.</p>
                    <?php foreach ($plan['canh_bao'] as $w): ?><p class="muted" style="margin:4px 0 0"><?= icon('shield', 'ico sm') ?> <?= e($w) ?></p><?php endforeach; ?>
                <?php endif; ?>
            </section>
            <section class="panel">
                <?= ph('target', 'KPI từng vị trí') ?>
                <ul class="list">
                    <li><?= icon('crown') ?><span class="t"><b>Leader</b><br><small class="muted">Doanh thu live cả tháng, đúng lịch 100% ca, tỉ lệ xem → đơn, đào tạo host, báo cáo sau mỗi ca; lên live thay host ngày nghỉ.</small></span></li>
                    <li><?= icon('video') ?><span class="t"><b>Host</b><br><small class="muted">Doanh thu / giờ của ca (+20% so với mốc hiện tại), thời gian xem TB ≥ 60 giây, 2 clip ngắn / ngày kéo người xem vào live.</small></span></li>
                    <li><?= icon('headset') ?><span class="t"><b>Tương tác</b><br><small class="muted">Trả lời 100% câu hỏi giá / hàng trong 1 phút, ghim sản phẩm và voucher đúng kịch bản, 0 lỗi sai giá / hết hàng, ghi số liệu ca vào nhật ký.</small></span></li>
                    <li><?= icon('coins') ?><span class="t"><b>Thưởng KPI <?= (int) $plan['cfg']['ty_le_kpi'] ?>% lương</b><br><small class="muted">Đạt 100% nhận đủ, dưới 70% không nhận, ở giữa tính theo tỉ lệ.</small></span></li>
                </ul>
            </section>
        </div>
    <?php endif; ?>

    <div class="grid-2">
        <section class="panel">
            <?= ph('chart', 'Hiệu quả theo ca (30 ngày' . ($tt ? ', số liệu TikTok' : ', nhật ký') . ')', '<a class="more" href="' . e(url('ql', ['e' => 'live_sessions'])) . '">Nhật ký</a>') ?>
            <?php if (!$byShift): ?><p class="muted">Chưa có phiên live nào. Sau mỗi ca, host / tương tác bấm "Ghi phiên live" để nhập thời lượng, lượt xem, đơn, doanh thu.</p><?php else: ?>
                <ul class="list"><?php ksort($byShift); foreach ($byShift as $k => $x): ?>
                    <li><?= icon('clock') ?><span class="t"><b><?= e($k) ?></b><br><small class="muted"><?= (int) $x['n'] ?> phiên · <?= num($x['min'] / 60, 1) ?> giờ · <?= num($x['orders']) ?> đơn</small></span><?php if ($mgr): ?><b class="gold"><?= vnd($perHour($x)) ?>/giờ</b><?php endif; ?></li>
                <?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
        <section class="panel">
            <?= ph('crown', 'Xếp hạng host (30 ngày)') ?>
            <?php if (!$byHost): ?><p class="muted">Chưa có dữ liệu.</p><?php else: ?>
                <ul class="list"><?php foreach (array_slice($byHost, 0, 8, true) as $k => $x): ?>
                    <li><?= icon('users') ?><span class="t"><b><?= e($names[$k] ?? $k) ?></b><br><small class="muted"><?= (int) $x['n'] ?> phiên · <?= num($x['min'] / 60, 1) ?> giờ · <?= num($x['orders']) ?> đơn</small></span><?php if ($mgr): ?><b class="gold"><?= vnd($perHour($x)) ?>/giờ</b><?php endif; ?></li>
                <?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
    </div>

    <?php if ($recent): ?>
        <section class="panel">
            <?= ph('file', 'Phiên live gần đây') ?>
            <ul class="list"><?php foreach ($recent as $r): ?>
                <li><?= icon('video') ?><a class="t" href="<?= e(url('ql', ['e' => 'live_sessions', 'id' => $r['id']])) ?>"><?= e($r['title']) ?></a>
                    <span class="muted"><?= e(date('d/m', strtotime($r['live_date']))) ?> · <?= e($r['shift']) ?> · <?= e($names[$r['host']] ?? (string) $r['host']) ?> · <?= num((int) $r['orders']) ?> đơn<?= $mgr ? ' · ' . vnd((float) $r['revenue']) : '' ?></span></li>
            <?php endforeach; ?></ul>
        </section>
    <?php endif; ?>
</div>

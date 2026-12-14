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
            <a class="btn-gold" href="<?= e(url('ql', ['e' => 'live_sessions', 'new' => 1])) ?>"><?= icon('plus', 'ico sm') ?> Ghi phiên live</a>
            <?php if ($mgr): ?><a class="btn-ghost" href="<?= e(url('ka-ai', ['agent' => 'team-live']) . '#agent-form') ?>"><?= icon('settings', 'ico sm') ?> Chỉnh phương án (AI)</a><?php endif; ?>
        </div>
    </section>

    <?= kpi_row([
        ['Phiên live 30 ngày', num($sess['n']), num($sess['min'] / 60, 1) . ' giờ live', ''],
        ['Doanh thu live 30 ngày', $mgr ? vnd($sess['rev']) : '—', $mgr ? num($sess['orders']) . ' đơn' : 'Chỉ CEO / quản lý xem doanh thu', ''],
        ['Doanh thu / giờ live', $mgr ? vnd($perHour($sess)) : '—', 'Từ nhật ký phiên live', ''],
        ['Lượt xem 30 ngày', num($sess['viewers']), $sess['viewers'] > 0 ? num($sess['orders'] / $sess['viewers'] * 100, 2) . '% xem → đơn' : 'Chưa có số liệu', ''],
    ], ['video', 'coins', 'trending', 'users']) ?>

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
            <?= ph('chart', 'Hiệu quả theo ca (30 ngày)', '<a class="more" href="' . e(url('ql', ['e' => 'live_sessions'])) . '">Nhật ký</a>') ?>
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

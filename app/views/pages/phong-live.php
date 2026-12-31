<?php
/** @var array $user @var array $info */
// Phòng Live (app/LiveRoom.php): đang live / lịch đăng ký / báo cáo / quy định & vi phạm / người live
$tabs = ['hoat-dong' => ['Đang live', 'video'], 'ket-qua' => ['Kết quả từng bạn', 'trophy'], 'lich' => ['Lịch live', 'calendar'], 'bao-cao' => ['Báo cáo phiên', 'chart'], 'vi-pham' => ['Quy định & vi phạm', 'shield'], 'nguoi-live' => ['Người live', 'users']];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? (string) $_GET['tab'] : 'hoat-dong';
$mgr = Perm::managesLive();
$seeAll = Perm::seesLive(); // quản lý và cả đội live xem hết số của nhau
$err = null;
try {
    LiveRoom::db();
    $hosts = LiveRoom::hosts();
    $active = array_filter($hosts, static fn ($h) => (int) $h['active'] === 1);
    $me = LiveRoom::myHost();
    $channels = LiveRoom::channels();
    $defCh = LiveRoom::defaultChannel();
} catch (Throwable $e) {
    $err = $e->getMessage();
}
$fl = flash('live');
[$flTone, $flMsg] = $fl ? (explode('|', $fl, 2) + [1 => '']) : ['', ''];
$self = static fn (array $q = []) => url('phong-live', $q + ['tab' => $tab]);
$money = static fn ($v) => RevLock::money(number_format((float) $v, 0, ',', '.'));
$canSee = static fn (int $hid) => $seeAll || ($me && (int) $me['id'] === $hid);
$hostOpts = static function (?int $sel, bool $onlyMine = false) use ($active, $me, $mgr): string {
    $o = '';
    foreach ($active as $h) {
        if ($onlyMine && !$mgr && (!$me || (int) $me['id'] !== (int) $h['id'])) {
            continue;
        }
        $o .= '<option value="' . (int) $h['id'] . '"' . ($sel === (int) $h['id'] ? ' selected' : '') . '>' . e($h['name']) . '</option>';
    }
    return $o;
};
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="dash lr">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('video') ?></span>
            <div><h1>Phòng Live</h1><p class="muted">Bấm Bắt đầu khi lên live, Kết thúc khi xuống live. Giờ live, đơn và doanh thu sàn được tính tự động theo kênh; lần đồng bộ sàn sau (đơn mới, đơn huỷ) báo cáo tự cập nhật.</p></div></div>
        <nav class="tabs lr-tabs"><?php foreach ($tabs as $k => [$l, $ic]): ?><a class="<?= $k === $tab ? 'on' : '' ?>" href="<?= e(url('phong-live', ['tab' => $k])) ?>"><?= icon($ic, 'ico sm') ?> <?= e($l) ?></a><?php endforeach; ?></nav>
    </section>
    <?php if ($flMsg !== ''): ?><div class="lr-flash <?= $flTone === 'ok' ? 'ok' : 'bad' ?>"><?= e($flMsg) ?></div><?php endif; ?>
    <?php if ($err !== null): ?><section class="panel"><p class="bad">Chưa mở được Phòng Live: <?= e($err) ?></p></section></div><?php return; endif; ?>

    <?php if (!$active && !in_array($tab, ['nguoi-live', 'ket-qua'], true)): ?>
        <section class="panel lr-empty"><?= icon('users') ?><div><b>Chưa có người live nào.</b><br><span class="muted"><?= $mgr ? 'Thêm người live (tên, ảnh, lương / giờ, % hoa hồng, tài khoản đăng nhập) để bắt đầu.' : 'Nhờ quản lý thêm bạn vào danh sách người live.' ?></span></div>
            <?php if ($mgr): ?><a class="btn-gold" href="<?= e(url('phong-live', ['tab' => 'nguoi-live'])) ?>"><?= icon('plus', 'ico sm') ?> Thêm người live</a><?php endif; ?></section>
    <?php endif; ?>

<?php if ($tab === 'hoat-dong'):
    $runs = LiveRoom::active();
    $liveHosts = array_map(static fn ($r) => (int) $r['host_id'], $runs);
    // Người được chọn để bắt đầu: người đăng nhập, hoặc người có ca đăng ký lúc này
    $suggest = $me ? (int) $me['id'] : null;
    if ($mgr && !$suggest) {
        foreach ($active as $h) { if (LiveRoom::shiftAt((int) $h['id'], time())) { $suggest = (int) $h['id']; break; } }
    }
    $vio = LiveRoom::violations(30, $seeAll ? null : ($me ? (int) $me['id'] : -1));
    $rules = LiveRoom::rules();
?>
    <?php require __DIR__ . '/../partials/live-watch.php'; ?>
    <div class="lr-live-grid">
    <?php foreach ($runs as $r): $h = $hosts[(int) $r['host_id']] ?? null; $m = LiveRoom::metrics($r); $see = $canSee((int) $r['host_id']); ?>
        <section class="panel lr-now" data-run="<?= (int) $r['id'] ?>" data-start="<?= (int) $r['started_at'] ?>">
            <div class="lr-now-top">
                <div class="lr-host-big"><?= LiveRoom::avatar($h, 'lr-av xl') ?><span class="lr-badge">LIVE</span></div>
                <h2><?= e($h['name'] ?? '?') ?></h2>
                <span class="lr-onair"><?= icon('video', 'ico sm') ?> Đang phát trực tiếp</span>
                <div class="lr-clock"><span><b data-h>00</b><small>GIỜ</small></span><i>:</i><span><b data-m>00</b><small>PHÚT</small></span><i>:</i><span><b data-s>00</b><small>GIÂY</small></span></div>
                <p class="muted lr-since"><?= icon('clock', 'ico sm') ?> THỜI GIAN LIVESTREAM · BẮT ĐẦU <?= e(date('H:i', (int) $r['started_at'])) ?><?php $sh = LiveRoom::shiftAt((int) $r['host_id'], (int) $r['started_at']); if ($sh): ?> · CA <?= e(LiveRoom::slotLabel((int) $sh['start_min'], (int) $sh['end_min'])) ?><?php endif; ?></p>
                <?php if (LiveRoom::canAct((int) $r['host_id'])): ?>
                    <form method="post" action="<?= e(url('phong-live-luu')) ?>" onsubmit="return confirm('Kết thúc phiên live của <?= e(addslashes($h['name'] ?? '')) ?>?')">
                        <?= csrf_field() ?><input type="hidden" name="op" value="stop"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <button class="lr-btn-stop"><?= icon('x', 'ico sm') ?> Kết thúc live</button></form>
                <?php endif; ?>
            </div>
            <div class="lr-ch"><span class="lr-ch-ico"><?= icon('cart') ?></span><div><b>Kênh tính doanh thu</b><br><small class="muted">Đơn sàn của kênh đặt trong giờ live (đang live: tự kéo đơn mới 2 phút / lần)</small></div><span class="lr-chip"><i class="dot"></i><?= e(LiveRoom::channelName((string) $r['channel'])) ?></span></div>
            <div class="lr-cards">
                <div class="lr-card dark"><small>DỮ LIỆU LIVESTREAM</small><div class="lr-card-row"><span>Tổng đơn<b data-orders><?= $m['orders'] ?></b></span><span class="r">Doanh thu<b data-rev><?= $see ? $money($m['rev']) : '—' ?></b></span></div></div>
                <div class="lr-card red"><small>ĐÃ HUỶ / HOÀN</small><div class="lr-card-row"><span>Tổng huỷ<b data-cancel><?= $m['cancel_orders'] ?></b></span><span class="r">Doanh thu huỷ<b data-cancel-rev><?= $see ? $money($m['cancel_rev']) : '—' ?></b></span></div></div>
            </div>
            <?php $kpiH = (int) Settings::get('live_kpi_hour', '0'); if ($kpiH > 0 && $see): $goal = $kpiH * max(1, $m['sec']) / 3600; $pc = $goal > 0 ? $m['rev'] / $goal * 100 : 0; ?>
                <div class="lr-kpi" data-kpi="<?= $kpiH ?>"><div class="lr-kpi-t"><span>Mục tiêu <?= $money($kpiH) ?>đ / giờ</span><b data-kpi-pc><?= num($pc) ?>%</b></div><div class="lr-kpi-bar"><i data-kpi-bar style="width:<?= min(100, round($pc)) ?>%" class="<?= $pc >= 100 ? 'ok' : ($pc >= 70 ? 'mid' : 'low') ?>"></i></div></div>
            <?php endif; ?>
            <?php if ($see): ?><p class="muted lr-inc">Thu nhập tạm tính phiên này: <b class="gold" data-income><?= $money($m['income']) ?>đ</b> (<?= $money($r['wage_hour']) ?>đ/giờ + <?= rtrim(rtrim(number_format((float) $r['commission_pct'], 2, ',', ''), '0'), ',') ?>% doanh thu<?= ['ok' => '', 'shopee' => ', Shopee không tính hoa hồng'][$m['comm_state']] ?? ' live, cộng sau khi TikTok trả số' ?>)</p><?php endif; ?>
        </section>
    <?php endforeach; ?>

    <?php $canStart = array_filter($active, static fn ($h) => !in_array((int) $h['id'], $liveHosts, true) && LiveRoom::canAct((int) $h['id'])); ?>
    <?php if ($canStart): ?>
        <section class="panel lr-now lr-idle">
            <div class="lr-now-top">
                <?php $sh = $suggest ? ($hosts[$suggest] ?? null) : null; ?>
                <div class="lr-host-big"><?= LiveRoom::avatar($sh ?: reset($canStart), 'lr-av xl off') ?></div>
                <h2><?= $runs ? 'Bắt đầu thêm phiên live' : 'Chưa có ai đang live' ?></h2>
                <?php if (!$channels): ?>
                    <p class="bad">Chưa kết nối shop TikTok / Shopee nên chưa tính được đơn. Vào <a href="<?= e(url('tiktok')) ?>">TikTok Shop</a> để kết nối, hoặc dùng "Báo cáo thủ công" ở tab Báo cáo phiên.</p>
                <?php else: ?>
                    <form class="lr-start" method="post" action="<?= e(url('phong-live-luu')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="op" value="start">
                        <label>Người live<select name="host_id" required><?php foreach ($canStart as $h): ?><option value="<?= (int) $h['id'] ?>" <?= $suggest === (int) $h['id'] ? 'selected' : '' ?>><?= e($h['name']) ?></option><?php endforeach; ?></select></label>
                        <label>Kênh tính doanh thu<select name="channel"><?php foreach ($channels as $k => $l): ?><option value="<?= e($k) ?>" <?= $k === $defCh ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                        <button class="lr-btn-start"><?= icon('video', 'ico sm') ?> Bắt đầu live</button>
                    </form>
                    <?php if ($mgr): ?>
                        <form class="lr-defch" method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="channel">
                            <small class="muted">Kênh mặc định:</small> <select name="channel" onchange="this.form.submit()"><?php foreach ($channels as $k => $l): ?><option value="<?= e($k) ?>" <?= $k === $defCh ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></form>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>
    <?php elseif (!$runs && $active): ?>
        <section class="panel lr-now lr-idle"><div class="lr-now-top"><h2>Chưa có ai đang live</h2><p class="muted"><?= $me ? 'Bạn đang có phiên live.' : 'Tài khoản của bạn chưa gắn với người live nào. Nhờ quản lý gắn tài khoản ở tab Người live.' ?></p></div></section>
    <?php endif; ?>
    </div>

    <?php
    $todayShifts = LiveRoom::q2('SELECT * FROM ka_live_shifts WHERE live_date = ? ORDER BY start_min', [date('Y-m-d')]);
    $todayRuns = LiveRoom::runs(date('Y-m-d'), date('Y-m-d'));
    $rank = LiveRoom::byHost($todayRuns);
    ?>
    <div class="grid-2 lr-two">
        <section class="panel">
            <?= ph('calendar', 'Ca live hôm nay', '<a class="more" href="' . e(url('phong-live', ['tab' => 'lich'])) . '">Lịch tuần</a>') ?>
            <?php if (!$todayShifts): ?><p class="muted">Hôm nay chưa có ca nào được đăng ký. <a class="gold" href="<?= e(url('phong-live', ['tab' => 'lich'])) ?>">Đăng ký ca</a></p><?php else: ?>
                <ul class="lr-today"><?php foreach ($todayShifts as $sh): [$sa, $sb] = LiveRoom::shiftTs($sh); $hh = $hosts[(int) $sh['host_id']] ?? null;
                    $ran = array_values(array_filter($todayRuns, static fn ($r) => (int) $r['host_id'] === (int) $sh['host_id'] && (int) $r['started_at'] >= $sa - 1800 && (int) $r['started_at'] < $sb));
                    $st = $ran ? ($ran[0]['ended_at'] === null ? ['red', 'Đang live'] : ['green', 'Đã live ' . LiveRoom::dur($ran[0]['m']['sec'])]) : (time() < $sa ? ['blue', 'Sắp tới'] : (time() < $sb ? ['gold', 'Chưa bấm bắt đầu'] : ['gray', 'Không có phiên']));
                    $late = $ran ? LiveRoom::lateMin($ran[0]) : 0; ?>
                    <li><b class="t"><?= e(LiveRoom::slotLabel((int) $sh['start_min'], (int) $sh['end_min'])) ?></b><span class="lr-who"><?= LiveRoom::avatar($hh, 'lr-av sm') ?><?= e($hh['name'] ?? '?') ?></span>
                        <span class="pill <?= $st[0] ?>"><?= e($st[1]) ?></span><?= $late ? ' <span class="pill red">Trễ ' . $late . ' phút</span>' : '' ?></li>
                <?php endforeach; ?></ul>
            <?php endif; ?>
        </section>
        <section class="panel">
            <?= ph('crown', 'Xếp hạng hôm nay', '<span class="muted">theo doanh thu / giờ</span>') ?>
            <?php if (!$rank): ?><p class="muted">Chưa có phiên live nào hôm nay.</p><?php else: ?>
                <ol class="lr-rank"><?php foreach (array_slice($rank, 0, 8) as $i => $x): $hh = $hosts[$x['host_id']] ?? null; ?>
                    <li><span class="no"><?= $i + 1 ?></span><span class="lr-who"><?= LiveRoom::avatar($hh, 'lr-av sm') ?><b><?= e($hh['name'] ?? '?') ?></b></span>
                        <small class="muted"><?= e(LiveRoom::dur((int) $x['sec'])) ?> · <?= num($x['orders']) ?> đơn</small>
                        <?php if ($canSee((int) $x['host_id'])): ?><b class="gold"><?= $money($x['per_hour']) ?>đ/giờ</b><?php else: ?><b class="gold">—</b><?php endif; ?></li>
                <?php endforeach; ?></ol>
            <?php endif; ?>
        </section>
    </div>

    <div class="grid-2 lr-two">
        <section class="panel">
            <?= ph('shield', 'Danh sách vi phạm', '<span class="muted">' . count($vio) . ' lần phạt gần nhất</span>') ?>
            <?php if (!$vio): ?><p class="muted">Chưa có vi phạm nào.</p><?php else: ?>
                <div class="table-wrap"><table class="table lr-table"><thead><tr><th>Người vi phạm</th><th>Quy định vi phạm</th><th class="num">Tiền phạt</th></tr></thead><tbody>
                <?php foreach ($vio as $v): $vh = $hosts[(int) $v['host_id']] ?? null; ?>
                    <tr><td><b><?= e($vh['name'] ?? '?') ?></b><br><small class="muted"><?= e(date('d/m/Y', strtotime($v['vdate']))) ?></small></td><td><?= e($v['rule_title'] ?? '(quy định đã xoá)') ?><?php if ($v['note'] !== ''): ?><br><small class="muted"><?= e($v['note']) ?></small><?php endif; ?></td><td class="num mono"><?= $money($v['fine']) ?>đ</td></tr>
                <?php endforeach; ?></tbody></table></div>
            <?php endif; ?>
            <a class="more" href="<?= e(url('phong-live', ['tab' => 'vi-pham'])) ?>">Xem tất cả & ghi vi phạm</a>
        </section>
        <section class="panel">
            <?= ph('file', 'Quy định chi tiết đội Livestream', $mgr ? '<a class="btn-ghost sm" href="' . e(url('phong-live', ['tab' => 'vi-pham'])) . '#quy-dinh">' . icon('settings', 'ico sm') . ' Quản lý quy định</a>' : '') ?>
            <?php if (!$rules): ?><p class="muted">Chưa có quy định nào<?= $mgr ? '. Bấm "Quản lý quy định" để thêm (VD: Trễ giờ live, phạt 50.000đ / lần).' : '.' ?></p><?php else: ?>
                <ol class="lr-rules"><?php foreach ($rules as $i => $ru): ?>
                    <li><span class="n"><?= $i + 1 ?></span><div><b><?= e($ru['title']) ?>:</b> <?= nl2br(e((string) $ru['body'])) ?><br><small class="muted">Cập nhật: <?= e(date('d/m/Y H:i', strtotime($ru['updated_at']))) ?></small><?php if ((int) $ru['fine'] > 0): ?> <span class="pill red">Phạt <?= $money($ru['fine']) ?>đ / lần vi phạm</span><?php endif; ?></div></li>
                <?php endforeach; ?></ol>
            <?php endif; ?>
        </section>
    </div>
    <script>
    (function () {
        var boxes = document.querySelectorAll('.lr-now[data-run]');
        if (!boxes.length) return;
        var skew = 0;
        var pad = function (n) { return (n < 10 ? '0' : '') + n; };
        var fmt = function (v) { return v === null ? '***' : Math.round(v).toLocaleString('vi-VN'); };
        function tick() {
            var now = Date.now() / 1000 + skew;
            boxes.forEach(function (b) {
                var s = Math.max(0, Math.floor(now - (+b.dataset.start)));
                b.querySelector('[data-h]').textContent = pad(Math.floor(s / 3600));
                b.querySelector('[data-m]').textContent = pad(Math.floor(s % 3600 / 60));
                b.querySelector('[data-s]').textContent = pad(s % 60);
            });
        }
        function poll() {
            fetch(<?= json_encode(url('phong-live-api')) ?>, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
                skew = d.now - Date.now() / 1000;
                var ids = {};
                d.runs.forEach(function (r) {
                    ids[r.id] = 1;
                    var b = document.querySelector('.lr-now[data-run="' + r.id + '"]');
                    if (!b) return;
                    b.querySelector('[data-orders]').textContent = r.orders;
                    b.querySelector('[data-cancel]').textContent = r.cancel_orders;
                    b.querySelector('[data-rev]').textContent = fmt(r.rev);
                    b.querySelector('[data-cancel-rev]').textContent = fmt(r.cancel_rev);
                    var k = b.querySelector('[data-kpi]');
                    if (k && r.rev !== null) { var g = (+k.dataset.kpi) * Math.max(1, d.now - (+b.dataset.start)) / 3600, pc = g > 0 ? r.rev / g * 100 : 0, bar = k.querySelector('[data-kpi-bar]');
                        k.querySelector('[data-kpi-pc]').textContent = Math.round(pc) + '%'; bar.style.width = Math.min(100, Math.round(pc)) + '%'; bar.className = pc >= 100 ? 'ok' : (pc >= 70 ? 'mid' : 'low'); }
                    var inc = b.querySelector('[data-income]');
                    if (inc && r.income !== null) inc.textContent = fmt(r.income) + 'đ';
                });
                boxes.forEach(function (b) { if (!ids[b.dataset.run]) location.reload(); });
            }).catch(function () {});
        }
        tick(); setInterval(tick, 1000); setInterval(poll, 30000);
    })();
    </script>

<?php elseif ($tab === 'ket-qua'): require __DIR__ . '/../partials/live-results.php'; ?>

<?php elseif ($tab === 'lich'):
    $w = (int) ($_GET['w'] ?? 0);
    $w = max(-52, min(8, $w));
    $monday = date('Y-m-d', strtotime('monday this week', strtotime(($w >= 0 ? '+' : '') . $w . ' week')));
    $wk = LiveRoom::week($monday);
    $next = LiveRoom::week(date('Y-m-d', strtotime($monday . ' +7 day')));
    $today = date('Y-m-d');
    $wd = ['Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7', 'Chủ nhật'];
    $selDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['d'] ?? '')) ? (string) $_GET['d'] : max($today, $monday);
    $selSlot = (string) ($_GET['s'] ?? '');
    $empty = [];
    foreach ($wk['slots'] as [$a, $b]) { foreach ($wk['days'] as $i => $d) { if ($d >= $today && !isset($wk['grid'][$a . '-' . $b][$d])) { $empty[] = $wd[$i] . ' ' . date('d/m', strtotime($d)) . ' ' . LiveRoom::slotLabel($a, $b); } } }
?>
    <section class="panel">
        <?= ph('video', 'Đăng ký lịch Livestream', $mgr ? '<a class="btn-ghost sm" href="#khung-gio" onclick="document.getElementById(\'khung-gio\').open=true">' . icon('settings', 'ico sm') . ' Cài đặt khung giờ</a>' : '', 'Chọn người, ngày và khung giờ để đăng ký ca livestream') ?>
        <?php if (!$active): ?><p class="muted">Chưa có người live.</p><?php else: ?>
        <form class="lr-reg" method="post" action="<?= e(url('phong-live-luu')) ?>">
            <?= csrf_field() ?><input type="hidden" name="op" value="register"><input type="hidden" name="back" value="<?= e($self(['w' => $w])) ?>">
            <label>Người live<select name="host_id" required><?= $hostOpts($me ? (int) $me['id'] : null, true) ?></select></label>
            <label>Ngày live<input type="date" name="date" value="<?= e($selDate) ?>" <?= $mgr ? '' : 'min="' . e($today) . '"' ?> required></label>
            <div class="lr-slotpick"><span class="lr-lbl">Khung giờ live <label class="lr-radio"><input type="radio" name="mode" value="co-dinh" checked> Cố định</label><label class="lr-radio"><input type="radio" name="mode" value="tuy-chon"> Tuỳ chọn</label></span>
                <select name="slot" data-fixed><?php foreach ($wk['slots'] as [$a, $b]): ?><option value="<?= $a . '-' . $b ?>" <?= $selSlot === $a . '-' . $b ? 'selected' : '' ?>>Khung <?= e(LiveRoom::slotLabel($a, $b)) ?> (<?= rtrim(rtrim(number_format(($b - $a) / 60, 1, ',', ''), '0'), ',') ?> giờ)</option><?php endforeach; ?></select>
                <span class="lr-custom" data-custom hidden><input type="time" name="from" value="08:00"> – <input type="time" name="to" value="11:00"></span></div>
            <button class="btn-gold"><?= icon('plus', 'ico sm') ?> Đăng ký</button>
        </form>
        <?php endif; ?>
        <?php if ($mgr): ?>
            <details id="khung-gio" class="lr-det"><summary>Cài đặt khung giờ cố định</summary>
                <form method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="slots"><input type="hidden" name="back" value="<?= e($self(['w' => $w])) ?>">
                    <p class="muted">Mỗi khung một dòng hoặc cách nhau dấu phẩy, dạng 08:00-11:00. Giờ kết thúc nhỏ hơn giờ bắt đầu = qua đêm (VD 23:00-02:00). Ca đã đăng ký giữ nguyên.</p>
                    <textarea name="slots" rows="4"><?= e(implode("\n", array_map(static fn ($s) => LiveRoom::hm($s[0]) . '-' . LiveRoom::hm($s[1]), $wk['slots']))) ?></textarea>
                    <button class="btn-gold sm">Lưu khung giờ</button></form></details>
        <?php endif; ?>
    </section>

    <section class="panel">
        <?= ph('calendar', 'Danh sách đăng ký lịch live', '<div class="lr-weekbtn">'
            . ($empty ? '<button type="button" class="btn-ghost sm lr-copy" data-text="' . e("Ca live còn trống tuần " . date('d/m', strtotime($monday)) . ' - ' . date('d/m', strtotime($monday . ' +6 day')) . ":\n- " . implode("\n- ", $empty)) . '">' . icon('file', 'ico sm') . ' Copy ca trống (' . count($empty) . ')</button>' : '')
            . '<a class="btn-ghost sm" href="' . e($self(['w' => $w - 1])) . '">‹</a>'
            . '<a class="' . ($w === 0 ? 'btn-gold' : 'btn-ghost') . ' sm" href="' . e($self(['w' => 0])) . '">Tuần này' . ($w === 0 ? ' · ' . rtrim(rtrim(number_format($wk['total_min'] / 60, 1, ',', ''), '0'), ',') . 'h' : '') . '</a>'
            . '<a class="' . ($w === 1 ? 'btn-gold' : 'btn-ghost') . ' sm" href="' . e($self(['w' => 1])) . '">Tuần sau · ' . rtrim(rtrim(number_format(($w === 1 ? $wk : $next)['total_min'] / 60, 1, ',', ''), '0'), ',') . 'h</a>'
            . '<a class="btn-ghost sm" href="' . e($self(['w' => $w + 1])) . '">›</a></div>',
            date('d/m/Y', strtotime($monday)) . ' - ' . date('d/m/Y', strtotime($monday . ' +6 day')) . ' · Tổng ' . rtrim(rtrim(number_format($wk['total_min'] / 60, 1, ',', ''), '0'), ',') . ' giờ live · Bấm ô "Ca trống" để đăng ký nhanh') ?>
        <div class="lr-cal-wrap"><table class="lr-cal">
            <thead><tr><th class="slot"><?= icon('clock', 'ico sm') ?> Khung giờ</th><?php foreach ($wk['days'] as $i => $d): ?><th class="<?= $d === $today ? 'today' : '' ?>"><?= e($wd[$i]) ?><?= $d === $today ? ' <span class="pill gold">Hôm nay</span>' : '' ?><br><small><?= e(date('d/m', strtotime($d))) ?></small></th><?php endforeach; ?></tr></thead>
            <tbody>
            <?php foreach ($wk['slots'] as [$a, $b]): $k = $a . '-' . $b; $hh = intdiv($a, 60) % 24; ?>
                <tr><th class="slot"><span class="lr-sun <?= $hh >= 18 || $hh < 5 ? 'night' : ($hh >= 14 ? 'eve' : 'day') ?>"><?= icon($hh >= 18 || $hh < 5 ? 'moon' : 'sun', 'ico sm') ?></span><b><?= e(LiveRoom::slotLabel($a, $b)) ?></b><small><?= rtrim(rtrim(number_format(($b - $a) / 60, 1, ',', ''), '0'), ',') ?> giờ</small></th>
                <?php foreach ($wk['days'] as $d): $s = $wk['grid'][$k][$d] ?? null; $sh = $s ? ($hosts[(int) $s['host_id']] ?? null) : null; ?>
                    <td class="<?= $d === $today ? 'today' : '' ?>">
                    <?php if ($s): ?>
                        <div class="lr-slot taken"><?= LiveRoom::avatar($sh, 'lr-av sm') ?><span><?= e($sh['name'] ?? '?') ?></span>
                            <?php if (LiveRoom::canAct((int) $s['host_id']) && ($mgr || $d >= $today)): ?><form method="post" action="<?= e(url('phong-live-luu')) ?>" onsubmit="return confirm('Huỷ ca này?')"><?= csrf_field() ?><input type="hidden" name="op" value="unregister"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="back" value="<?= e($self(['w' => $w])) ?>"><button class="lr-x" title="Huỷ ca"><?= icon('x', 'ico sm') ?></button></form><?php endif; ?></div>
                    <?php elseif ($d >= $today || $mgr): ?>
                        <a class="lr-slot free" href="<?= e($self(['w' => $w, 'd' => $d, 's' => $k])) ?>#top"><?= icon('calendar', 'ico sm') ?> Ca trống</a>
                    <?php else: ?><span class="lr-slot past">—</span><?php endif; ?>
                    </td>
                <?php endforeach; ?></tr>
            <?php endforeach; ?>
            <?php if ($wk['extra']): ?>
                <tr><th class="slot"><b>Khung tuỳ chọn</b></th><?php foreach ($wk['days'] as $d): ?><td><?php foreach ($wk['extra'][$d] ?? [] as $s): $sh = $hosts[(int) $s['host_id']] ?? null; ?>
                    <div class="lr-slot taken"><?= LiveRoom::avatar($sh, 'lr-av sm') ?><span><?= e($sh['name'] ?? '?') ?><br><small><?= e(LiveRoom::slotLabel((int) $s['start_min'], (int) $s['end_min'])) ?></small></span>
                    <?php if (LiveRoom::canAct((int) $s['host_id'])): ?><form method="post" action="<?= e(url('phong-live-luu')) ?>" onsubmit="return confirm('Huỷ ca này?')"><?= csrf_field() ?><input type="hidden" name="op" value="unregister"><input type="hidden" name="id" value="<?= (int) $s['id'] ?>"><input type="hidden" name="back" value="<?= e($self(['w' => $w])) ?>"><button class="lr-x" title="Huỷ ca"><?= icon('x', 'ico sm') ?></button></form><?php endif; ?></div>
                <?php endforeach; ?></td><?php endforeach; ?></tr>
            <?php endif; ?>
            <tr class="sum"><th class="slot"><?= icon('clock', 'ico sm') ?> Tổng giờ live / ngày</th><?php foreach ($wk['days'] as $d): ?><td class="<?= $d === $today ? 'today' : '' ?>"><b><?= rtrim(rtrim(number_format($wk['per_day'][$d] / 60, 1, ',', ''), '0'), ',') ?></b> giờ</td><?php endforeach; ?></tr>
            </tbody></table></div>
        <?php
        $perHost = [];
        foreach ($wk['rows'] as $s) { $perHost[(int) $s['host_id']] = ($perHost[(int) $s['host_id']] ?? 0) + (int) $s['end_min'] - (int) $s['start_min']; }
        arsort($perHost);
        ?>
        <?php if ($perHost): ?><div class="lr-chips"><?php foreach ($perHost as $hid => $min): ?><span class="lr-chip2"><?= LiveRoom::avatar($hosts[$hid] ?? null, 'lr-av xs') ?><?= e($hosts[$hid]['name'] ?? '?') ?> · <b><?= rtrim(rtrim(number_format($min / 60, 1, ',', ''), '0'), ',') ?>h</b></span><?php endforeach; ?></div><?php endif; ?>
    </section>
    <script>
    (function () {
        var f = document.querySelector('.lr-reg'); if (!f) return;
        f.querySelectorAll('input[name=mode]').forEach(function (r) { r.addEventListener('change', function () {
            var c = f.querySelector('input[name=mode]:checked').value === 'tuy-chon';
            f.querySelector('[data-fixed]').hidden = c; f.querySelector('[data-custom]').hidden = !c; }); });
        document.querySelectorAll('.lr-copy').forEach(function (b) { b.addEventListener('click', function () {
            var t = b.dataset.text;
            (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { b.textContent = 'Đã copy ✓'; }, function () { window.prompt('Copy danh sách ca trống:', t); }); }); });
    })();
    </script>

<?php elseif ($tab === 'bao-cao'):
    $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? (string) $_GET['from'] : date('Y-m-d');
    $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? (string) $_GET['to'] : $from;
    if ($to < $from) { [$from, $to] = [$to, $from]; }
    if ((strtotime($to) - strtotime($from)) > 92 * 86400) { $from = date('Y-m-d', strtotime($to . ' -92 day')); }
    $fh = $seeAll ? ((int) ($_GET['host'] ?? 0) ?: null) : null;
    $runs = LiveRoom::runs($from, $to, $seeAll ? $fh : ($me ? (int) $me['id'] : -1));
    $agg = LiveRoom::byHost($runs);
    $fines = LiveRoom::fines($from, $to);
    // Thưởng vượt target tính theo tháng: chỉ cộng khi đang xem từ ngày 1 đến hôm nay / hết tháng
    $bonus = [];
    $monthComm = [];
    $fullM = substr($from, 8) === '01' && substr($from, 0, 7) === substr($to, 0, 7) && ($to === date('Y-m-t', strtotime($from)) || $to === date('Y-m-d'));
    if ($fullM) { foreach (LiveResults::month(substr($from, 0, 7)) as $mm) { $bonus[$mm['who']] = $mm['bonus']; $monthComm[$mm['who']] = $mm['commission']; } }
    $tot = ['tt_orders' => 0, 'sp_orders' => 0, 'tt_rev' => 0.0, 'sp_rev' => 0.0, 'sec' => 0, 'income' => 0.0, 'orders' => 0, 'rev' => 0.0];
    // Trọn tháng: hoa hồng lấy tổng tháng (gồm cả phiên quản lý gán cho bạn), khớp trang Kết quả từng bạn
    foreach ($agg as &$x) {
        $mine = array_filter($runs, static fn ($r) => (int) $r['host_id'] === $x['host_id']);
        $x['income'] += ($monthComm['h' . $x['host_id']] ?? array_sum(array_map(static fn ($r) => $r['m']['commission'], $mine))) - array_sum(array_map(static fn ($r) => $r['m']['commission'], $mine));
    }
    unset($x);
    foreach ($agg as $x) { foreach ($tot as $f => $_) { $tot[$f] += $x[$f]; } }
    $myInc = 0.0;
    foreach ($runs as $r) { if ($me && (int) $r['host_id'] === (int) $me['id']) { $myInc += $r['m']['income']; } }
    $sub = (string) ($_GET['loai'] ?? 'auto') === 'manual' ? 'manual' : 'auto';
    $list = array_values(array_filter($runs, static fn ($r) => $r['kind'] === $sub));
    $edit = isset($_GET['sua']) ? LiveRoom::run((int) $_GET['sua']) : null;
    $pct = static fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
    $hrs = static fn (int $s) => intdiv($s, 3600) . ' tiếng ' . intdiv($s % 3600, 60) . ' phút';
    $kpiH = (int) Settings::get('live_kpi_hour', '0');
?>
    <section class="panel lr-rep-head">
        <?= ph('file', 'Báo cáo phiên Livestream', '<form class="lr-range" method="get"><input type="hidden" name="p" value="phong-live"><input type="hidden" name="tab" value="bao-cao"><input type="date" name="from" value="' . e($from) . '"> – <input type="date" name="to" value="' . e($to) . '">' . ($seeAll ? '<select name="host" onchange="this.form.submit()"><option value="">Tất cả người live</option>' . $hostOpts($fh) . '</select>' : '') . '<button class="btn-ghost sm">Xem</button>'
            . '<a class="btn-ghost sm" href="' . e($self(['from' => date('Y-m-d', strtotime('-6 day')), 'to' => date('Y-m-d')] + ($fh ? ['host' => $fh] : []))) . '">7 ngày</a><a class="btn-ghost sm" href="' . e($self(['from' => date('Y-m-01'), 'to' => date('Y-m-d')] + ($fh ? ['host' => $fh] : []))) . '">Tháng này</a><a class="btn-ghost sm" href="' . e(url('phong-live-csv', ['from' => $from, 'to' => $to] + ($fh ? ['host' => $fh] : []))) . '">' . icon('download', 'ico sm') . ' Xuất Excel</a></form>',
            'Kết quả từng phiên live, đơn và doanh thu TikTok, Shopee, thu nhập của từng người live') ?>
    </section>
    <?= kpi_row([
        ['Thu nhập phiên Live của bạn', $me ? $money($myInc) . 'đ' : '—', LiveRoom::commBase() === 'live' ? '(Số giờ live × Lương) + (Doanh thu phiên live × Hoa hồng)' : '(Số giờ live × Lương) + (Doanh số TikTok × Hoa hồng)', ''],
        ['Tổng số đơn', num($tot['orders']), 'TikTok ' . num($tot['tt_orders']) . ' · Shopee ' . num($tot['sp_orders']), ''],
        ['Tổng doanh thu', $money($tot['rev']) . 'đ', 'TikTok ' . $money($tot['tt_rev']) . ' · Shopee ' . $money($tot['sp_rev']), ''],
        ['Phiên Live', num(count($runs)), 'Tổng giờ live: ' . $hrs($tot['sec']), ''],
    ], ['wallet', 'cart', 'coins', 'video']) ?>

    <section class="panel">
        <?= ph('chart', 'Báo cáo tổng các phiên Live', '<span class="pill">' . count($agg) . ' người</span>', 'Phiên tự động tính theo đơn sàn của kênh trong giờ live; báo cáo thủ công tính theo số đã nhập. Xếp theo doanh thu mỗi giờ.') ?>
        <?php if (!$agg): ?><p class="muted">Chưa có phiên live nào trong khoảng này.</p><?php else: ?>
        <div class="table-wrap"><table class="table lr-table"><thead><tr><th>#</th><th>Người live</th><th class="num">Giờ live</th><th class="num">Đơn TikTok</th><th class="num">DT TikTok (đ)</th><th class="num">Đơn Shopee</th><th class="num">DT Shopee (đ)</th><th class="num">DT / giờ (đ)</th><?php if ($kpiH): ?><th class="num">Đạt mục tiêu</th><?php endif; ?><?php if ($fullM): ?><th class="num">Thưởng (đ)</th><?php endif; ?><th class="num">Phạt (đ)</th><th class="num">Thu nhập (đ)</th></tr></thead><tbody>
            <?php foreach ($agg as $i => $x): $h = $hosts[$x['host_id']] ?? null; $fn = $fines[$x['host_id']]['sum'] ?? 0; $bn = $bonus['h' . $x['host_id']] ?? 0; ?>
                <tr><td><?= $i + 1 ?></td><td><span class="lr-who"><?= LiveRoom::avatar($h, 'lr-av sm') ?><?= e($h['name'] ?? '?') ?></span></td><td class="num"><?= e($hrs((int) $x['sec'])) ?></td><td class="num"><?= num($x['tt_orders']) ?></td><td class="num"><?= $money($x['tt_rev']) ?></td><td class="num"><?= num($x['sp_orders']) ?></td><td class="num"><?= $money($x['sp_rev']) ?></td><td class="num"><?= $money($x['per_hour']) ?></td><?php if ($kpiH): $kp = $x['per_hour'] / $kpiH * 100; ?><td class="num <?= $kp >= 100 ? 'ok' : ($kp < 70 ? 'bad' : '') ?>"><?= num($kp) ?>%</td><?php endif; ?><?php if ($fullM): ?><td class="num ok"><?= $money($bn) ?></td><?php endif; ?><td class="num <?= $fn ? 'bad' : 'muted' ?>"><?= $fn ? '-' . $money($fn) : '0' ?></td><td class="num ok"><b><?= $money($x['income'] + $bn - $fn) ?></b></td></tr>
            <?php endforeach; ?>
            <?php $fnAll = array_sum(array_map(static fn ($x) => $fines[$x['host_id']]['sum'] ?? 0, $agg)); $bnAll = array_sum(array_map(static fn ($x) => $bonus['h' . $x['host_id']] ?? 0, $agg)); ?>
            <tr class="sum"><td></td><td><b>Tổng cộng</b></td><td class="num"><b><?= e($hrs((int) $tot['sec'])) ?></b></td><td class="num"><b><?= num($tot['tt_orders']) ?></b></td><td class="num"><b><?= $money($tot['tt_rev']) ?></b></td><td class="num"><b><?= num($tot['sp_orders']) ?></b></td><td class="num"><b><?= $money($tot['sp_rev']) ?></b></td><td class="num"><b><?= $money($tot['sec'] ? $tot['rev'] / ($tot['sec'] / 3600) : 0) ?></b></td><?php if ($kpiH): ?><td class="num"><b><?= num($tot['sec'] ? $tot['rev'] / ($tot['sec'] / 3600) / $kpiH * 100 : 0) ?>%</b></td><?php endif; ?><?php if ($fullM): ?><td class="num ok"><b><?= $money($bnAll) ?></b></td><?php endif; ?><td class="num bad"><b><?= $fnAll ? '-' . $money($fnAll) : '0' ?></b></td><td class="num ok"><b><?= $money($tot['income'] + $bnAll - $fnAll) ?></b></td></tr>
        </tbody></table></div>
        <p class="muted lr-note">Thu nhập = giờ live × lương / giờ + <?= LiveRoom::commBase() === 'live' ? 'doanh thu TikTok trả riêng cho phiên live (về chậm khoảng 1 ngày)' : 'doanh thu TikTok' ?> × % hoa hồng (lương, hoa hồng lấy theo lúc bắt đầu phiên), trừ tiền phạt vi phạm trong khoảng ngày. Doanh thu Shopee không tính hoa hồng, target và thưởng. Xem trọn tháng (nút Tháng này) thì hoa hồng tính theo tổng doanh thu live cả tháng và cộng thêm thưởng vượt target. Đơn huỷ / chưa thanh toán không tính doanh thu; khi sàn cập nhật đơn huỷ, số ở đây tự giảm theo.</p>
        <?php if ($mgr): ?><form class="lr-kpiform" method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="comm-base"><input type="hidden" name="back" value="<?= e($self(['from' => $from, 'to' => $to] + ($fh ? ['host' => $fh] : []))) ?>">
            <label>Hoa hồng tính trên <select name="base"><option value="live">Doanh thu riêng của phiên live</option><option value="shop" <?= LiveRoom::commBase() === 'shop' ? 'selected' : '' ?>>Mọi đơn của shop trong giờ live</option></select></label> <button class="btn-ghost sm">Lưu</button></form><?php endif; ?>
        <?php endif; ?>
    </section>

    <?php $bs = LiveRoom::bySlot(array_filter($runs, static fn ($r) => $r['m']['sec'] >= 600)); if (count($bs) > 1): $avgH = $tot['sec'] ? $tot['rev'] / ($tot['sec'] / 3600) : 0; ?>
    <section class="panel">
        <?= ph('clock', 'Hiệu quả theo khung giờ', '<span class="pill">' . count($bs) . ' khung</span>', 'Gom phiên theo khung giờ bắt đầu, xếp theo doanh thu mỗi giờ (bỏ phiên dưới 10 phút). Dồn người live giỏi vào khung đứng đầu, khung cuối nên đổi giờ hoặc đổi người.') ?>
        <div class="table-wrap"><table class="table lr-table"><thead><tr><th>Khung giờ</th><th class="num">Phiên</th><th class="num">Người live</th><th class="num">Giờ live</th><th class="num">Đơn / giờ</th><th class="num">DT / giờ (đ)</th><th class="num">So trung bình</th></tr></thead><tbody>
        <?php foreach ($bs as $i => $x): $vs = $avgH > 0 ? ($x['per_hour'] / $avgH - 1) * 100 : 0; ?>
            <tr><td><b><?= e($x['label']) ?></b><?php if ($i === 0 && $x['rev'] > 0): ?> <span class="pill gold">Tốt nhất</span><?php elseif ($i === count($bs) - 1): ?> <span class="pill red">Yếu nhất</span><?php endif; ?></td><td class="num"><?= num($x['n']) ?></td><td class="num"><?= num($x['hosts']) ?></td><td class="num"><?= e($hrs((int) $x['sec'])) ?></td><td class="num"><?= num($x['orders_hour'], 1) ?></td><td class="num"><b><?= $money($x['per_hour']) ?></b></td><td class="num <?= $vs >= 0 ? 'ok' : 'bad' ?>"><?= ($vs >= 0 ? '+' : '') . num($vs) ?>%</td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </section>
    <?php endif; ?>

    <div class="lr-subtabs">
        <a class="<?= $sub === 'auto' ? 'on' : '' ?>" href="<?= e($self(['from' => $from, 'to' => $to, 'loai' => 'auto'])) ?>"><?= icon('bot', 'ico sm') ?> Báo cáo tự động</a>
        <a class="<?= $sub === 'manual' ? 'on' : '' ?>" href="<?= e($self(['from' => $from, 'to' => $to, 'loai' => 'manual'])) ?>"><?= icon('edit', 'ico sm') ?> Báo cáo thủ công</a>
        <?php if ($active): ?><a class="lr-new" href="<?= e($self(['from' => $from, 'to' => $to, 'loai' => 'manual', 'moi' => 1])) ?>#form-bc"><?= icon('plus', 'ico sm') ?> Tạo báo cáo phiên Live</a><?php endif; ?>
    </div>

    <?php if (isset($_GET['moi']) || ($edit && ($edit['kind'] === 'manual' || $mgr))): $ed = $edit; $isAuto = $ed && $ed['kind'] === 'auto'; ?>
        <section class="panel" id="form-bc">
            <?= ph('edit', $ed ? ($isAuto ? 'Sửa phiên live tự động' : 'Sửa báo cáo thủ công') : 'Tạo báo cáo phiên Live (thủ công)', '', $isAuto ? 'Sửa giờ (VD quên bấm Kết thúc), kênh, lương / hoa hồng áp cho phiên. Đơn vẫn tính tự động.' : 'Dùng cho live Shopee / Facebook / kênh chưa kết nối: nhập số đơn, doanh thu từ trang quản lý live của sàn.') ?>
            <form class="lr-form" method="post" action="<?= e(url('phong-live-luu')) ?>">
                <?= csrf_field() ?><input type="hidden" name="op" value="<?= $isAuto ? 'edit-run' : 'manual' ?>"><input type="hidden" name="id" value="<?= (int) ($ed['id'] ?? 0) ?>">
                <input type="hidden" name="back" value="<?= e($self(['from' => $from, 'to' => $to, 'loai' => $isAuto ? 'auto' : 'manual'])) ?>">
                <?php if (!$isAuto): ?><label>Người live<select name="host_id" required><?= $hostOpts($ed ? (int) $ed['host_id'] : ($me ? (int) $me['id'] : null), true) ?></select></label><?php endif; ?>
                <label>Ngày<input type="date" name="date" value="<?= e($ed ? date('Y-m-d', (int) $ed['started_at']) : date('Y-m-d')) ?>" required></label>
                <label>Từ giờ<input type="time" name="from" value="<?= e($ed ? date('H:i', (int) $ed['started_at']) : '') ?>" required></label>
                <label>Đến giờ<input type="time" name="to" value="<?= e($ed && $ed['ended_at'] ? date('H:i', (int) $ed['ended_at']) : '') ?>" <?= $isAuto ? '' : 'required' ?>></label>
                <?php if ($isAuto): ?>
                    <label>Kênh<select name="channel"><?php foreach ($channels as $k => $l): ?><option value="<?= e($k) ?>" <?= $k === $ed['channel'] ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                    <label>Lương / giờ (đ)<input name="wage_hour" inputmode="numeric" value="<?= (int) $ed['wage_hour'] ?>"></label>
                    <label>Hoa hồng (%)<input name="commission_pct" inputmode="decimal" value="<?= e($pct($ed['commission_pct'])) ?>"></label>
                <?php else: ?>
                    <label>Đơn TikTok<input name="tt_orders" inputmode="numeric" value="<?= (int) ($ed['m_tiktok_orders'] ?? 0) ?>"></label>
                    <label>Doanh thu TikTok (đ)<input name="tt_revenue" inputmode="numeric" value="<?= (int) ($ed['m_tiktok_revenue'] ?? 0) ?>"></label>
                    <label>Đơn Shopee<input name="sp_orders" inputmode="numeric" value="<?= (int) ($ed['m_shopee_orders'] ?? 0) ?>"></label>
                    <label>Doanh thu Shopee (đ)<input name="sp_revenue" inputmode="numeric" value="<?= (int) ($ed['m_shopee_revenue'] ?? 0) ?>"></label>
                <?php endif; ?>
                <label class="wide">Ghi chú<input name="note" value="<?= e($ed['note'] ?? '') ?>" placeholder="VD: live Shopee flash sale, bài học..."></label>
                <div class="wide"><button class="btn-gold"><?= icon('check', 'ico sm') ?> Lưu</button> <a class="btn-ghost" href="<?= e($self(['from' => $from, 'to' => $to, 'loai' => $sub])) ?>">Huỷ</a></div>
            </form>
        </section>
    <?php endif; ?>

    <section class="panel">
        <?= ph($sub === 'auto' ? 'bot' : 'edit', $sub === 'auto' ? 'Báo cáo tự động' : 'Báo cáo thủ công', '<span class="pill">' . count($list) . ' phiên</span>', $sub === 'auto' ? 'Doanh thu có thể cập nhật chậm hơn thực tế (sàn đồng bộ 10 phút / lần), nhưng sau khi cập nhật là dữ liệu chuẩn từ sàn.' : 'Số đơn, doanh thu do người live / quản lý nhập.') ?>
        <?php if (!$list): ?><p class="muted">Chưa có phiên nào.</p><?php else: ?>
        <div class="table-wrap"><table class="table lr-table"><thead><tr><th>Người live</th><th>Phiên live</th><th class="num">Đơn</th><th class="num">Doanh thu (đ)</th><?php if ($sub === 'auto'): ?><th class="num">Huỷ</th><?php endif; ?><th class="num">Lương / giờ</th><th class="num">Thu nhập (đ)</th><th></th></tr></thead><tbody>
            <?php foreach ($list as $r): $h = $hosts[(int) $r['host_id']] ?? null; $m = $r['m']; ?>
                <tr><td><span class="lr-who"><?= LiveRoom::avatar($h, 'lr-av sm') ?><?= e($h['name'] ?? '?') ?></span></td>
                    <td><b><?= e(date('H:i', (int) $r['started_at'])) ?> – <?= $r['ended_at'] ? e(date('H:i', (int) $r['ended_at'])) : '<span class="pill red">đang live</span>' ?></b> <small class="muted"><?= e(date('d/m', (int) $r['started_at'])) ?></small><?php $late = $r['kind'] === 'auto' ? LiveRoom::lateMin($r) : 0; if ($late): ?> <span class="pill red">Trễ <?= $late ?> phút</span><?php if ($mgr): ?> <a class="lr-mini" href="<?= e(url('phong-live', ['tab' => 'vi-pham', 'h' => $r['host_id'], 'n' => 'Bắt đầu live trễ ' . $late . ' phút (' . date('H:i d/m', (int) $r['started_at']) . ')', 'd' => date('Y-m-d', (int) $r['started_at'])])) ?>#ghi-vp">Ghi vi phạm</a><?php endif; endif; ?><br><small class="muted"><?= e($hrs($m['sec'])) ?><?= $r['kind'] === 'auto' ? ' · ' . e(LiveRoom::channelName((string) $r['channel'])) : '' ?><?= $r['note'] !== '' ? ' · ' . e($r['note']) : '' ?></small><?php $tl = $r['kind'] === 'auto' ? LiveRoom::tiktokLive($r) : null; if ($tl): ?><br><small class="lr-tl"><?= icon('video', 'ico sm') ?> TikTok LIVE @<?= e($tl['username']) ?>: <?= num((int) $tl['viewers']) ?> người xem · đỉnh <?= num((int) $tl['pcu']) ?> · <?= num((int) $tl['sku_orders']) ?> đơn live · GMV <?= $money($tl['gmv']) ?>đ</small><?php endif; ?></td>
                    <td class="num"><?= num($m['orders']) ?></td><td class="num"><?= $money($m['rev']) ?></td><?php if ($sub === 'auto'): ?><td class="num muted"><?= $m['cancel_orders'] ?: '' ?></td><?php endif; ?>
                    <td class="num"><?= $money($r['wage_hour']) ?><br><small class="muted">Hoa hồng <?= e($pct($r['commission_pct'])) ?>%</small></td>
                    <td class="num ok"><b><?= $money($m['income']) ?></b><?php if ((float) $r['commission_pct'] > 0): ?><br><small class="muted"><?= ['ok' => 'Hoa hồng ' . $money($m['commission']) . ' / ' . $money($m['comm_rev']), 'khong' => 'Không khớp phiên TikTok, chưa có hoa hồng', 'dang' => 'Hoa hồng cộng sau khi live', 'shopee' => 'Shopee không tính hoa hồng'][$m['comm_state']] ?? 'Hoa hồng chờ TikTok' ?></small><?php endif; ?></td>
                    <td class="lr-acts">
                        <?php $sum = ($h['name'] ?? '?') . ' live ' . date('d/m H:i', (int) $r['started_at']) . ($r['ended_at'] ? '–' . date('H:i', (int) $r['ended_at']) : ' (đang live)') . ' (' . $hrs($m['sec']) . '): ' . $m['orders'] . ' đơn, doanh thu ' . $money($m['rev']) . 'đ' . ($m['cancel_orders'] ? ', huỷ ' . $m['cancel_orders'] . ' đơn ' . $money($m['cancel_rev']) . 'đ' : '') . ', ' . $money($m['per_hour']) . 'đ/giờ'; ?>
                        <button type="button" class="lr-ib lr-copy" title="Copy tóm tắt phiên để gửi nhóm" data-text="<?= e($sum) ?>"><?= icon('file', 'ico sm') ?></button>
                        <?php if ($mgr || ($r['kind'] === 'manual' && LiveRoom::canAct((int) $r['host_id']))): ?><a class="lr-ib" title="Sửa" href="<?= e($self(['from' => $from, 'to' => $to, 'loai' => $sub, 'sua' => $r['id']])) ?>#form-bc"><?= icon('edit', 'ico sm') ?></a><?php endif; ?>
                        <?php if ($mgr || ($r['kind'] === 'manual' && $r['created_by'] === ($user['username'] ?? ''))): ?><form method="post" action="<?= e(url('phong-live-luu')) ?>" onsubmit="return confirm('Xoá phiên live này khỏi báo cáo?')"><?= csrf_field() ?><input type="hidden" name="op" value="delete-run"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= e($self(['from' => $from, 'to' => $to, 'loai' => $sub])) ?>"><button class="lr-ib" title="Xoá"><?= icon('trash', 'ico sm') ?></button></form><?php endif; ?>
                    </td></tr>
            <?php endforeach; ?></tbody></table></div>
        <?php endif; ?>
    </section>

    <script>
    document.querySelectorAll('.lr-copy').forEach(function (b) { b.addEventListener('click', function () {
        var t = b.dataset.text;
        (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () { b.title = 'Đã copy'; b.classList.add('done'); setTimeout(function () { b.classList.remove('done'); }, 1500); }, function () { window.prompt('Copy tóm tắt:', t); }); }); });
    </script>

<?php elseif ($tab === 'vi-pham'):
    $rules = LiveRoom::rules();
    $vio = LiveRoom::violations(200, $seeAll ? null : ($me ? (int) $me['id'] : -1));
    $er = isset($_GET['qd']) ? (array_values(array_filter($rules, static fn ($r) => (int) $r['id'] === (int) $_GET['qd']))[0] ?? null) : null;
?>
    <div class="grid-2 lr-two">
        <section class="panel">
            <?= ph('shield', 'Danh sách vi phạm', '<span class="muted">' . count($vio) . ' lần</span>') ?>
            <?php if ($mgr && $rules && $active): ?>
                <?php $preH = (int) ($_GET['h'] ?? 0) ?: null; $preN = mb_substr((string) ($_GET['n'] ?? ''), 0, 200); $preD = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['d'] ?? '')) ? (string) $_GET['d'] : date('Y-m-d');
                $preR = 0; if ($preN !== '') { foreach ($rules as $ru) { if (mb_stripos($ru['title'], 'trễ') !== false) { $preR = (int) $ru['id']; break; } } } ?>
                <form class="lr-form" id="ghi-vp" method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="violation">
                    <label>Người vi phạm<select name="host_id" required><option value="">— chọn —</option><?= $hostOpts($preH) ?></select></label>
                    <label>Quy định<select name="rule_id" required><option value="">— chọn —</option><?php foreach ($rules as $ru): ?><option value="<?= (int) $ru['id'] ?>" <?= $preR === (int) $ru['id'] ? 'selected' : '' ?>><?= e($ru['title']) ?> (<?= $money($ru['fine']) ?>đ)</option><?php endforeach; ?></select></label>
                    <label>Ngày<input type="date" name="vdate" value="<?= e($preD) ?>"></label>
                    <label>Tiền phạt (đ)<input name="fine" inputmode="numeric" placeholder="Để trống = theo quy định"></label>
                    <label class="wide">Ghi chú<input name="note" value="<?= e($preN) ?>" placeholder="VD: vào live trễ 15 phút"></label>
                    <div class="wide"><button class="btn-gold sm"><?= icon('plus', 'ico sm') ?> Ghi vi phạm</button> <small class="muted">Người live có tài khoản sẽ nhận thông báo.</small></div>
                </form>
            <?php elseif ($mgr && !$rules): ?><p class="muted">Thêm quy định ở khung bên cạnh trước khi ghi vi phạm.</p><?php endif; ?>
            <?php if (!$vio): ?><p class="muted">Chưa có vi phạm nào.</p><?php else: ?>
                <div class="table-wrap"><table class="table lr-table"><thead><tr><th>Người vi phạm</th><th>Quy định vi phạm</th><th class="num">Tiền phạt</th><?php if ($mgr): ?><th></th><?php endif; ?></tr></thead><tbody>
                <?php foreach ($vio as $v): $vh = $hosts[(int) $v['host_id']] ?? null; ?>
                    <tr><td><span class="lr-who"><?= LiveRoom::avatar($vh, 'lr-av sm') ?><span><b><?= e($vh['name'] ?? '?') ?></b><br><small class="muted"><?= e(date('d/m/Y', strtotime($v['vdate']))) ?></small></span></span></td>
                        <td><?= e($v['rule_title'] ?? '(quy định đã xoá)') ?><?php if ($v['note'] !== ''): ?><br><small class="muted"><?= e($v['note']) ?></small><?php endif; ?></td><td class="num mono"><?= $money($v['fine']) ?>đ</td>
                        <?php if ($mgr): ?><td><form method="post" action="<?= e(url('phong-live-luu')) ?>" onsubmit="return confirm('Xoá vi phạm này?')"><?= csrf_field() ?><input type="hidden" name="op" value="delete-violation"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>"><button class="lr-ib" title="Xoá"><?= icon('trash', 'ico sm') ?></button></form></td><?php endif; ?></tr>
                <?php endforeach; ?></tbody></table></div>
            <?php endif; ?>
        </section>
        <section class="panel" id="quy-dinh">
            <?= ph('file', 'Quy định chi tiết đội Livestream') ?>
            <?php if (!$rules): ?><p class="muted">Chưa có quy định nào.</p><?php else: ?>
                <ol class="lr-rules"><?php foreach ($rules as $i => $ru): ?>
                    <li><span class="n"><?= $i + 1 ?></span><div><b><?= e($ru['title']) ?>:</b> <?= nl2br(e((string) $ru['body'])) ?><br><small class="muted">Cập nhật: <?= e(date('d/m/Y H:i', strtotime($ru['updated_at']))) ?></small><?php if ((int) $ru['fine'] > 0): ?> <span class="pill red">Phạt <?= $money($ru['fine']) ?>đ / lần vi phạm</span><?php endif; ?>
                        <?php if ($mgr): ?><span class="lr-acts inline"><a class="lr-ib" title="Sửa" href="<?= e($self(['qd' => $ru['id']])) ?>#form-qd"><?= icon('edit', 'ico sm') ?></a><form method="post" action="<?= e(url('phong-live-luu')) ?>" onsubmit="return confirm('Xoá quy định này?')"><?= csrf_field() ?><input type="hidden" name="op" value="delete-rule"><input type="hidden" name="id" value="<?= (int) $ru['id'] ?>"><button class="lr-ib" title="Xoá"><?= icon('trash', 'ico sm') ?></button></form></span><?php endif; ?></div></li>
                <?php endforeach; ?></ol>
            <?php endif; ?>
            <?php if ($mgr): ?>
                <form class="lr-form" id="form-qd" method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="rule"><input type="hidden" name="id" value="<?= (int) ($er['id'] ?? 0) ?>">
                    <label class="wide">Tên quy định<input name="title" value="<?= e($er['title'] ?? '') ?>" placeholder="VD: Trễ giờ Live" required></label>
                    <label class="wide">Nội dung<textarea name="body" rows="3" placeholder="Host có trách nhiệm có mặt trước giờ live..."><?= e($er['body'] ?? '') ?></textarea></label>
                    <label>Tiền phạt / lần (đ)<input name="fine" inputmode="numeric" value="<?= (int) ($er['fine'] ?? 0) ?>"></label>
                    <label>Thứ tự<input name="sort" type="number" value="<?= (int) ($er['sort'] ?? count($rules) + 1) ?>"></label>
                    <div class="wide"><button class="btn-gold sm"><?= icon('check', 'ico sm') ?> <?= $er ? 'Lưu quy định' : 'Thêm quy định' ?></button><?php if ($er): ?> <a class="btn-ghost sm" href="<?= e($self()) ?>">Huỷ</a><?php endif; ?></div>
                </form>
            <?php endif; ?>
        </section>
    </div>

<?php else: /* nguoi-live */
    $eh = isset($_GET['sua']) ? ($hosts[(int) $_GET['sua']] ?? null) : null;
    $users = Users::names();
?>
    <section class="panel">
        <?= ph('users', 'Người live', '<span class="pill">' . count($active) . ' đang hoạt động</span>', 'Lương / giờ và % hoa hồng dùng để tính thu nhập từng phiên. Gắn tài khoản đăng nhập để người live tự bấm Bắt đầu / Kết thúc, tự đăng ký ca.') ?>
        <?php if (!$hosts): ?><p class="muted">Chưa có người live nào.</p><?php else: ?>
        <div class="lr-hosts">
            <?php foreach ($hosts as $h): ?>
                <div class="lr-hostcard <?= $h['active'] ? '' : 'off' ?>"><?= LiveRoom::avatar($h, 'lr-av lg') ?>
                    <div><b><?= e($h['name']) ?></b><?= $h['active'] ? '' : ' <span class="pill">nghỉ</span>' ?><br>
                        <small class="muted"><?= $h['username'] ? '@' . e($h['username']) : 'chưa gắn tài khoản' ?><?= $h['phone'] !== '' ? ' · ' . e($h['phone']) : '' ?></small><br>
                        <?php if ($canSee((int) $h['id'])): ?><small><?= $money($h['wage_hour']) ?>đ/giờ · hoa hồng <?= rtrim(rtrim(number_format((float) $h['commission_pct'], 2, ',', ''), '0'), ',') ?>%</small><?php endif; ?></div>
                    <?php if ($mgr): ?><a class="lr-ib" title="Sửa" href="<?= e($self(['sua' => $h['id']])) ?>#form-host"><?= icon('edit', 'ico sm') ?></a>
                    <?php elseif (LiveRoom::canAct((int) $h['id'])): ?>
                        <form method="post" action="<?= e(url('phong-live-luu')) ?>" enctype="multipart/form-data" class="lr-photo"><?= csrf_field() ?><input type="hidden" name="op" value="photo"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><label class="btn-ghost sm">Đổi ảnh<input type="file" name="photo" accept="image/*" hidden onchange="this.form.submit()"></label></form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    <?php if ($mgr): ?>
        <section class="panel">
            <?= ph('target', 'Mục tiêu doanh thu / giờ live', '', 'Hiện thanh tiến độ trên phiên đang live và cột "Đạt mục tiêu" ở báo cáo. Để 0 = tắt.') ?>
            <form class="lr-kpiform" method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="kpi">
                <input name="kpi" inputmode="numeric" value="<?= (int) Settings::get('live_kpi_hour', '0') ?>"> <span class="muted">đ / giờ</span> <button class="btn-gold sm">Lưu mục tiêu</button></form>
        </section>
        <section class="panel" id="form-host">
            <?= ph($eh ? 'edit' : 'plus', $eh ? 'Sửa người live: ' . $eh['name'] : 'Thêm người live') ?>
            <form class="lr-form" method="post" action="<?= e(url('phong-live-luu')) ?>" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="op" value="host"><input type="hidden" name="id" value="<?= (int) ($eh['id'] ?? 0) ?>">
                <label>Tên hiển thị<input name="name" value="<?= e($eh['name'] ?? '') ?>" required placeholder="VD: Kiều Vy"></label>
                <label>Tài khoản đăng nhập<select name="username"><option value="">— không gắn —</option><?php foreach ($users as $u => $n): ?><option value="<?= e($u) ?>" <?= ($eh['username'] ?? '') === $u ? 'selected' : '' ?>><?= e($n) ?> (@<?= e($u) ?>)</option><?php endforeach; ?></select></label>
                <label>Số điện thoại<input name="phone" value="<?= e($eh['phone'] ?? '') ?>"></label>
                <label>Lương / giờ live (đ)<input name="wage_hour" inputmode="numeric" value="<?= (int) ($eh['wage_hour'] ?? 0) ?>"></label>
                <label>Hoa hồng doanh thu (%)<input name="commission_pct" inputmode="decimal" value="<?= e(rtrim(rtrim(number_format((float) ($eh['commission_pct'] ?? 0), 2, '.', ''), '0'), '.')) ?>"></label>
                <label>Ảnh (JPG/PNG/WEBP)<input type="file" name="photo" accept="image/jpeg,image/png,image/webp"></label>
                <?php if ($eh): ?><label class="lr-check"><input type="checkbox" name="inactive" value="1" <?= $eh['active'] ? '' : 'checked' ?>> Tạm nghỉ (ẩn khỏi đăng ký / bắt đầu live, giữ lịch sử)</label><?php endif; ?>
                <div class="wide"><button class="btn-gold"><?= icon('check', 'ico sm') ?> Lưu</button><?php if ($eh): ?> <a class="btn-ghost" href="<?= e($self()) ?>">Huỷ</a><?php endif; ?></div>
            </form>
        </section>
    <?php endif; ?>
<?php endif; ?>
<?php
$aiAsks = ['ket-qua' => ['Ai đang live hiệu quả nhất tuần này (doanh thu / giờ)?', 'Tóm tắt báo cáo live 7 ngày qua và 3 việc cần cải thiện'],
    'hoat-dong' => ['Phiên live hôm nay đang thế nào so với hôm qua?', 'Ai đang live hiệu quả nhất tuần này (doanh thu / giờ)?'],
    'lich' => ['Khung giờ nào bán chạy nhất 30 ngày qua để xếp thêm ca live?', 'Tuần sau còn ca live trống nào cần người?'],
    'bao-cao' => ['Tóm tắt báo cáo live 7 ngày qua và 3 việc cần cải thiện', 'So sánh doanh thu / giờ giữa các người live tháng này'],
    'vi-pham' => ['Người live nào vi phạm nhiều nhất tháng này?', 'Gợi ý thêm quy định cho phòng live']][$tab] ?? ['Phiên live hôm nay thế nào?'];
?>
<section class="panel lr-ai">
    <span class="lr-ai-t"><?= icon('bot', 'ico sm gold') ?> Hỏi KA AI về phòng live</span>
    <?php foreach ($aiAsks as $q): ?><button type="button" class="btn-ghost sm" data-ai-ask="<?= e($q) ?>"><?= e($q) ?></button><?php endforeach; ?>
</section>
</div>

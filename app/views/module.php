<?php
/** @var string $slug @var array $info @var array $nav @var array $pages @var array $user */
$type = $info['type'] ?? 'module';
// Các trang lịch / giao việc / thông báo đọc thẳng CSDL: nút thật thay cho nút minh hoạ.
if (Records::ready() && in_array($type, ['calendar', 'assign', 'notifications'], true)) {
    $info['real'] = true;
    $info['buttons'] = match ($type) {
        'calendar' => [['Tạo lịch', url('ql', ['e' => 'events', 'new' => 1, 'back' => url('lich-lam-viec')]), 'plus'], ['Danh sách lịch', url('ql', ['e' => 'events']), 'calendar']],
        'assign' => [['Danh sách công việc', url('ql', ['e' => 'tasks']), 'tasks']],
        default => [],
    };
}
$cell = static function (string $cell): string {
    ob_start();
    require APP_PATH . '/views/partials/cell.php';
    return (string) ob_get_clean();
};
?>
<div class="dash">
    <?= hero_deco($info['icon'], $info['title'], $info['desc'], hero_buttons($info, !in_array($type, ['apps'], true))) ?>
    <?php if (Records::ready()) { $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; } ?>

    <?php if ($type === 'apps'): ?>
        <div class="apps-grid">
            <?php
            $seen = [];
            foreach (array_merge($nav['sidebar'], $nav['top'], $nav['dock']) as $item):
                if ($item['page'] === 'ung-dung' || isset($seen[$item['page']])) { continue; }
                $seen[$item['page']] = true;
                $p = $pages[$item['page']] ?? null;
            ?>
                <a class="app-tile" href="<?= e(url($item['page'])) ?>">
                    <span class="app-ico"><?= icon($item['icon']) ?></span>
                    <strong><?= e($item['label']) ?></strong>
                    <small><?= e($p['desc'] ?? 'Không gian làm việc 3D của tập đoàn.') ?></small>
                </a>
            <?php endforeach; ?>
        </div>

    <?php elseif ($type === 'calendar' && Records::ready()):
        $mon = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['thang'] ?? '')) ? $_GET['thang'] : date('Y-m');
        $first = strtotime($mon . '-01');
        $gridStart = strtotime('-' . ((int) date('N', $first) - 1) . ' day', $first);
        $gridEnd = strtotime('+41 day', $gridStart);
        $mineOnly = ($_GET['cua'] ?? '') === 'toi';
        $meCal = (string) (Perm::me()['username'] ?? '');
        $calQ = static fn (array $q): array => $q + ($mineOnly ? ['cua' => 'toi'] : []);
        $evs = Records::rows('events', ['where' => 't.start_at >= ? AND t.start_at < ?', 'params' => [date('Y-m-d', $gridStart), date('Y-m-d', $gridEnd + 86400)], 'order' => 'start_at ASC', 'limit' => 500]);
        $dl = Records::rows('tasks', ['where' => "t.deadline >= ? AND t.deadline < ? AND t.status <> 'Hoàn thành'", 'params' => [date('Y-m-d', $gridStart), date('Y-m-d', $gridEnd + 86400)], 'limit' => 500]);
        if ($mineOnly) {
            $evs = array_values(array_filter($evs, static fn ($ev) => ($ev['created_by'] ?? '') === $meCal || in_array($meCal, Upcoming::attendees((string) ($ev['attendees'] ?? '')), true)));
            $dl = array_values(array_filter($dl, static fn ($t) => ($t['assignee'] ?? '') === $meCal));
        }
        $byDay = [];
        foreach ($evs as $ev) { $byDay[date('Y-m-d', strtotime($ev['start_at']))][] = ['ev', url('ql', ['e' => 'events', 'id' => $ev['id']]), date('H:i', strtotime($ev['start_at'])), $ev['title'], trim(($ev['location'] ?? '') . ' · ' . ($ev['attendees'] ?? ''), ' ·')]; }
        foreach ($dl as $t) { $byDay[date('Y-m-d', strtotime($t['deadline']))][] = ['dl', url('ql', ['e' => 'tasks', 'id' => $t['id']]), date('H:i', strtotime($t['deadline'])), $t['title'], 'Hạn chót công việc' . (!empty($t['assignee']) ? ' · ' . (Users::names()[$t['assignee']] ?? $t['assignee']) : '')]; }
        // Ca livestream đã đăng ký (Phòng Live)
        try {
            if (!$mineOnly && Perm::canPage('phong-live')) {
                $lh = LiveRoom::hosts();
                foreach (Records::query('SELECT * FROM ka_live_shifts WHERE live_date BETWEEN ? AND ?', [date('Y-m-d', $gridStart), date('Y-m-d', $gridEnd)]) as $sh) {
                    $byDay[$sh['live_date']][] = ['live', url('phong-live', ['tab' => 'lich']), LiveRoom::hm((int) $sh['start_min']), 'Live ' . LiveRoom::slotLabel((int) $sh['start_min'], (int) $sh['end_min']) . ' · ' . ($lh[(int) $sh['host_id']]['name'] ?? '?'), 'Ca livestream đã đăng ký'];
                }
            }
        } catch (Throwable) {
        }
        // Đơn hẹn giao (chưa giao) + ngày nghỉ phép
        try {
            if (Perm::can('kinh-doanh')) {
                $dlr = Records::query("SELECT o.id, o.code, o.delivery_date, o.status, c.name FROM ka_orders o LEFT JOIN ka_customers c ON c.id = o.customer_id
                    WHERE o.delivery_date BETWEEN ? AND ? AND o.status NOT IN ('Đã giao', 'Đã huỷ')" . (Perm::isManager() && !$mineOnly ? '' : ' AND o.owner = ?') . ' LIMIT 300', array_merge([date('Y-m-d', $gridStart), date('Y-m-d', $gridEnd)], Perm::isManager() && !$mineOnly ? [] : [$meCal]));
                foreach ($dlr as $o) {
                    $byDay[$o['delivery_date']][] = ['gh', url('ql', ['e' => 'orders', 'id' => $o['id']]), '', 'Giao ' . $o['code'] . ($o['name'] ? ' · ' . $o['name'] : ''), 'Hẹn giao hàng · ' . $o['status']];
                }
            }
            foreach (Leave::between(date('Y-m-d', $gridStart), date('Y-m-d', $gridEnd)) as $lv) {
                if ((!Perm::isManager() || $mineOnly) && $lv['user'] !== $meCal) {
                    continue;
                }
                for ($d = max(strtotime($lv['from']), $gridStart); $d <= min(strtotime($lv['to']), $gridEnd); $d += 86400) {
                    if (date('N', $d) !== '7') {
                        $byDay[date('Y-m-d', $d)][] = ['np', url('ql', ['e' => 'approvals', 'id' => $lv['id']]), '', 'Nghỉ: ' . $lv['name'], 'Nghỉ phép · ' . $lv['status']];
                    }
                }
            }
        } catch (Throwable) {
        }
        foreach ($byDay as &$its) { usort($its, static fn ($a, $b) => strcmp($a[2], $b[2])); }
        unset($its);
        $sel = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['ngay'] ?? '')) ? (string) $_GET['ngay'] : date('Y-m-d');
        $selItems = $byDay[$sel] ?? [];
        if ($sel < date('Y-m-d', $gridStart) || $sel > date('Y-m-d', $gridEnd)) {
            $selItems = [];
            foreach (Records::rows('events', ['where' => 'DATE(t.start_at) = ?', 'params' => [$sel], 'order' => 'start_at ASC', 'limit' => 50]) as $ev) { $selItems[] = ['ev', url('ql', ['e' => 'events', 'id' => $ev['id']]), date('H:i', strtotime($ev['start_at'])), $ev['title'], (string) ($ev['location'] ?? '')]; }
        }
        $back = url('lich-lam-viec', $calQ(['thang' => $mon, 'ngay' => $sel]));
        $kindLabel = ['ev' => 'Lịch', 'dl' => 'Hạn chót', 'live' => 'Livestream', 'gh' => 'Giao hàng', 'np' => 'Nghỉ phép'];
    ?>
        <div class="cal-wrap">
            <div class="card">
                <h3 class="card-title"><?= icon('calendar', 'ico sm') ?> <?= $sel === date('Y-m-d') ? 'Hôm nay, ' : '' ?><?= e(vn_weekday(strtotime($sel))) ?> <?= e(date('d/m/Y', strtotime($sel))) ?></h3>
                <ul class="timeline cal-agenda">
                    <?php foreach ($selItems as [$k, $href, $tm, $title, $sub]): ?>
                        <li class="k-<?= e($k) ?>"><time><?= e($tm !== '' ? $tm : 'Cả ngày') ?></time><div><a href="<?= e($href) ?>"><strong><?= e($title) ?></strong></a><small><span class="cal-kind k-<?= e($k) ?>"><?= e($kindLabel[$k]) ?></span><?= $sub !== '' ? ' ' . e($sub) : '' ?></small></div></li>
                    <?php endforeach; ?>
                    <?php if (!$selItems): ?><li><div><small class="muted">Ngày này chưa có lịch, hạn chót, ca live hay đơn hẹn giao.</small></div></li><?php endif; ?>
                </ul>
                <a class="btn-gold sm" style="margin-top:10px" href="<?= e(url('ql', ['e' => 'events', 'new' => 1, 'start_at' => $sel . 'T09:00', 'back' => $back])) ?>"><?= icon('plus', 'ico sm') ?> Thêm lịch ngày <?= e(date('d/m', strtotime($sel))) ?></a>
            </div>
            <div class="card">
                <h3 class="card-title" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
                    <a class="icon-btn" href="<?= e(url('lich-lam-viec', $calQ(['thang' => date('Y-m', strtotime('-1 month', $first))]))) ?>" aria-label="Tháng trước"><?= icon('arrow-left', 'ico sm') ?></a>
                    Tháng <?= e(date('m/Y', $first)) ?>
                    <a class="icon-btn" href="<?= e(url('lich-lam-viec', $calQ(['thang' => date('Y-m', strtotime('+1 month', $first))]))) ?>" aria-label="Tháng sau"><?= icon('arrow-right', 'ico sm') ?></a>
                    <?php if ($mon !== date('Y-m')): ?><a class="btn-ghost sm" href="<?= e(url('lich-lam-viec', $calQ([]))) ?>">Hôm nay</a><?php endif; ?>
                    <span class="seg-mini" role="group" aria-label="Phạm vi lịch"><a class="btn-ghost sm<?= $mineOnly ? '' : ' on' ?>" href="<?= e(url('lich-lam-viec', ['thang' => $mon, 'ngay' => $sel])) ?>"<?= $mineOnly ? '' : ' aria-current="true"' ?>>Tất cả</a><a class="btn-ghost sm<?= $mineOnly ? ' on' : '' ?>" href="<?= e(url('lich-lam-viec', ['thang' => $mon, 'ngay' => $sel, 'cua' => 'toi'])) ?>"<?= $mineOnly ? ' aria-current="true"' : '' ?>>Của tôi</a></span>
                    <span class="cal-legend"><i class="k-ev"></i>Lịch <i class="k-dl"></i>Hạn chót <i class="k-live"></i>Livestream <i class="k-gh"></i>Giao hàng <i class="k-np"></i>Nghỉ phép</span>
                </h3>
                <div class="cal-grid">
                    <?php foreach (['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'] as $d): ?><b><?= $d ?></b><?php endforeach; ?>
                    <?php for ($i = 0; $i < 42; $i++): $ts = strtotime("+$i day", $gridStart); $k = date('Y-m-d', $ts); $items = $byDay[$k] ?? []; ?>
                        <a class="<?= $k === date('Y-m-d') ? 'today ' : '' ?><?= $k === $sel ? 'sel ' : '' ?><?= date('m', $ts) !== date('m', $first) ? 'out ' : '' ?><?= $items ? 'has' : '' ?>" href="<?= e(url('lich-lam-viec', $calQ(['thang' => $mon, 'ngay' => $k]))) ?>" title="<?= e(date('d/m', $ts) . ($items ? ': ' . implode(' | ', array_map(static fn ($x) => $x[2] . ' ' . $x[3], $items)) : '')) ?>">
                            <span class="d"><?= (int) date('j', $ts) ?></span>
                            <?php foreach (array_slice($items, 0, 3) as [$kk, , $tm, $txt]): ?><i class="k-<?= e($kk) ?>"><?= e($tm === '' || $kk === 'dl' ? $txt : $tm . ' ' . $txt) ?></i><?php endforeach; ?>
                            <?php if (count($items) > 3): ?><i class="more">+<?= count($items) - 3 ?></i><?php endif; ?>
                            <?php if ($items): ?><em class="cal-dots"><?php foreach (array_slice($items, 0, 5) as $it): ?><u class="k-<?= e($it[0]) ?>"></u><?php endforeach; ?></em><?php endif; ?>
                        </a>
                    <?php endfor; ?>
                </div>
                <p class="muted" style="font-size:12px;margin:8px 0 0">Bấm một ngày để xem chi tiết bên trái. Lịch gồm lịch họp / sự kiện, hạn chót công việc, ca livestream, đơn hẹn giao và ngày nghỉ phép.</p>
            </div>
        </div>

    <?php elseif ($type === 'assign' && Records::ready()): $depts = Records::options('departments'); $projs = Records::options('projects');
        $meU = (string) (Auth::user()['username'] ?? '');
        $given = Records::query("SELECT id, title, assignee, deadline, status, progress FROM ka_tasks WHERE created_by = ? ORDER BY (status IN ('Hoàn thành','Tạm dừng')), deadline IS NULL, deadline ASC, id DESC LIMIT 12", [$meU]);
        $gStat = Records::query("SELECT SUM(status NOT IN ('Hoàn thành','Tạm dừng')) open_n, SUM(status NOT IN ('Hoàn thành','Tạm dừng') AND deadline < NOW()) late_n, SUM(status = 'Chờ duyệt') wait_n FROM ka_tasks WHERE created_by = ?", [$meU])[0] ?? [];
        $nm = Users::names(); try { $work = Workload::all(); } catch (Throwable) { $work = []; } ?>
        <div class="assign-wrap">
        <form class="card form assign-form" method="post" action="<?= e(url('ql-save')) ?>">
            <?= csrf_field() ?><input type="hidden" name="e" value="tasks"><input type="hidden" name="status" value="Cần làm"><input type="hidden" name="progress" value="0">
            <div class="form-grid">
                <label class="span-2"><span>Tên công việc <b class="req">*</b></span><input type="text" name="title" required placeholder="VD: Chuẩn bị kịch bản livestream 12.12"></label>
                <label><span>Giao cho</span>
                    <select name="assignee" required><option value="">— Chọn người —</option><?php foreach (Users::all(true) as $u): $wl = $work[$u['username']] ?? null; ?><option value="<?= e($u['username']) ?>"<?= $wl && $wl['leave'] && $wl['leave']['from'] <= date('Y-m-d') ? ' data-away="1"' : '' ?>><?= e($u['name'] . ' · ' . $u['role'] . ' (' . Workload::label($wl) . ')') ?></option><?php endforeach; ?></select>
                </label>
                <label><span>Phòng ban</span>
                    <select name="department_id"><option value="">—</option><?php foreach ($depts as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></select>
                </label>
                <label><span>Hạn hoàn thành</span><input type="datetime-local" name="deadline" value="<?= e(date('Y-m-d\T17:00', strtotime('+2 days'))) ?>"></label>
                <label><span>Mức ưu tiên</span>
                    <select name="priority"><option>Thấp</option><option selected>Bình thường</option><option>Cao</option><option>Khẩn cấp</option></select>
                </label>
                <label class="span-2"><span>Thuộc dự án</span><select name="project_id"><option value="">—</option><?php foreach ($projs as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
                <label class="span-2"><span>Mô tả</span><textarea name="description" rows="4" placeholder="Kết quả cần đạt, tài liệu liên quan..."></textarea></label>
            </div>
            <div class="form-foot">
                <button type="button" class="btn-ghost" data-ai-ask="Gợi ý giúp tôi cách giao việc này rõ ràng hơn"><?= icon('sparkles', 'ico sm') ?> KA AI gợi ý</button>
                <a class="btn-ghost" href="<?= e(url('ql', ['e' => 'tasks'])) ?>">Danh sách công việc</a>
                <button type="submit" class="btn-gold"><?= icon('send', 'ico sm') ?> Giao việc</button>
            </div>
            <p class="muted" style="margin:10px 0 0;font-size:12.5px">Người nhận có thông báo ngay; theo dõi và trao đổi trong trang chi tiết công việc.</p>
        </form>
        <aside class="card ag-side">
            <h3><?= icon('assign', 'ico sm gold') ?> Việc tôi đã giao</h3>
            <div class="ag-stats">
                <a href="<?= e(url('ql', ['e' => 'tasks'])) ?>"><b><?= num((int) ($gStat['open_n'] ?? 0)) ?></b><small>đang mở</small></a>
                <a class="<?= (int) ($gStat['late_n'] ?? 0) ? 'bad' : '' ?>" href="<?= e(url('ql', ['e' => 'tasks'])) ?>"><b><?= num((int) ($gStat['late_n'] ?? 0)) ?></b><small>trễ hạn</small></a>
                <a href="<?= e(url('ql', ['e' => 'tasks', 'status' => 'Chờ duyệt'])) ?>"><b><?= num((int) ($gStat['wait_n'] ?? 0)) ?></b><small>chờ tôi duyệt</small></a>
            </div>
            <?php if (!$given): ?><p class="muted">Chưa giao việc nào. Việc anh/chị giao sẽ hiện ở đây để theo dõi.</p><?php endif; ?>
            <?php foreach ($given as $t): $done = in_array($t['status'], ['Hoàn thành', 'Tạm dừng'], true); $late = !$done && $t['deadline'] && strtotime((string) $t['deadline']) < time(); ?>
                <a class="ag-row<?= $done ? ' done' : '' ?>" href="<?= e(url('ql', ['e' => 'tasks', 'id' => $t['id']])) ?>">
                    <span><b><?= e($t['title']) ?></b><small><?= e($nm[$t['assignee']] ?? ($t['assignee'] ?: 'Chưa giao')) ?><?= $t['deadline'] ? ' · hạn ' . e(date('H:i d/m', strtotime((string) $t['deadline']))) : '' ?></small></span>
                    <em class="pill <?= $late ? 'red' : ($done ? 'green' : ($t['status'] === 'Chờ duyệt' ? 'gold' : '')) ?>"><?= $late ? 'Trễ hạn' : e($t['status']) ?></em>
                </a>
            <?php endforeach; ?>
        </aside>
        </div>
        <?php $wlRows = array_values(array_filter(Users::all(true), static fn ($u) => isset($work[$u['username']]))); if ($wlRows && Perm::isManager()):
            usort($wlRows, static fn ($a, $b) => [$work[$b['username']]['late'], $work[$b['username']]['open']] <=> [$work[$a['username']]['late'], $work[$a['username']]['open']]);
            $wlMax = max(1, ...array_map(static fn ($u) => $work[$u['username']]['open'], $wlRows)); ?>
        <section class="card wl-card" id="khoi-luong">
            <h3 class="card-title"><?= icon('users', 'ico sm gold') ?> Khối lượng việc của đội <small class="muted">việc đang mở · trễ hạn · hạn trong 7 ngày · nghỉ phép</small></h3>
            <div class="wl-rows">
                <?php foreach ($wlRows as $u): $w = $work[$u['username']]; ?>
                    <a class="wl-row" href="<?= e(url('ql', ['e' => 'tasks', 'assignee' => $u['username']])) ?>">
                        <span><b><?= e($u['name']) ?></b><small class="muted"><?= e($u['role']) ?></small></span>
                        <span class="wl-bar"><i style="width:<?= sprintf('%.1F', $w['open'] / $wlMax * 100) ?>%"></i><?php if ($w['late']): ?><i class="late" style="width:<?= sprintf('%.1F', $w['late'] / $wlMax * 100) ?>%"></i><?php endif; ?></span>
                        <span class="wl-num"><b><?= num($w['open']) ?></b> mở<?= $w['late'] ? ' · <em class="bad">' . num($w['late']) . ' trễ</em>' : '' ?><?= $w['week'] ? ' · ' . num($w['week']) . ' trong tuần' : '' ?><?= $w['leave'] ? '<br><em class="warn">' . e(Workload::label(['open' => 0, 'late' => 0, 'week' => 0, 'high' => 0, 'leave' => $w['leave']])) . '</em>' : '' ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
            <p class="muted" style="font-size:12px;margin:8px 0 0">Người nhiều việc trễ lên đầu. Bấm một người để xem danh sách việc của họ. Ô "Giao cho" phía trên cũng ghi số việc đang mở của từng người.</p>
        </section>
        <?php endif; ?>
        <?php if (Perm::isManager() && ($lbRows = LateBoard::byPerson())): $lbNm = Users::names(); ?>
        <section class="card wl-card" id="tre-han-theo-nguoi">
            <h3 class="card-title"><?= icon('clock', 'ico sm gold') ?> Trễ hạn theo người <small class="muted">gom mọi loại có hạn: việc, cơ hội, phiếu CSKH, dự án, nội dung, thiết kế, chiến dịch, đơn mua...</small></h3>
            <div class="wl-rows">
                <?php foreach (array_slice($lbRows, 0, 15, true) as $u => $ks): ?>
                    <div class="wl-row lb-row">
                        <span><b><?= e($lbNm[$u] ?? $u) ?></b><small class="muted"><?= num(array_sum($ks)) ?> mục trễ</small></span>
                        <span class="lb-chips"><?php arsort($ks); foreach ($ks as $k => $n): ?><a class="pill red" href="<?= e(LateBoard::link($k, (string) $u)) ?>"><?= e(Records::def($k)['title']) ?> · <?= num($n) ?></a> <?php endforeach; ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <form method="post" action="<?= e(url('tre-han-nhac')) ?>" style="margin-top:10px"><?= csrf_field() ?><button class="btn-gold sm" type="submit"><?= icon('bell', 'ico xs') ?> Nhắc mọi người đang trễ</button> <small class="muted">mỗi người 1 tin gom mọi loại, tối đa 1 lần / 2 giờ<?= ($lnAt = (int) Settings::get('late_nudge_at')) ? ' · lần gần nhất ' . e(date('H:i d/m', $lnAt)) : '' ?></small></form>
            <p class="muted" style="font-size:12px;margin:8px 0 0">Bấm một nhãn để mở đúng danh sách mục trễ của người đó, rồi dùng "Nhắc tất cả" hoặc dời hạn hàng loạt.</p>
        </section>
        <?php endif; ?>

    <?php elseif ($type === 'notifications' && Records::ready()):
        $nu = (string) (Perm::me()['username'] ?? '');
        $onlyNew = ($_GET['loc'] ?? '') === 'chua-doc';
        $nq = trim((string) ($_GET['q'] ?? ''));
        $nw = ['username = ?'];
        $na = [$nu];
        if ($onlyNew) { $nw[] = 'read_at IS NULL'; }
        if ($nq !== '') { $nw[] = 'body LIKE ?'; $na[] = '%' . $nq . '%'; }
        $nper = 50;
        $ntotal = (int) Records::scalar('SELECT COUNT(*) FROM ka_notifications WHERE ' . implode(' AND ', $nw), $na);
        $nunread = (int) Records::scalar('SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND read_at IS NULL', [$nu]);
        $npg = max(1, min((int) ($_GET['pg'] ?? 1), max(1, (int) ceil($ntotal / $nper))));
        $list = Records::query('SELECT * FROM ka_notifications WHERE ' . implode(' AND ', $nw) . ' ORDER BY id DESC LIMIT ' . $nper . ' OFFSET ' . (($npg - 1) * $nper), $na);
        $nq2 = static fn (array $x): array => array_filter($x + ['loc' => $onlyNew ? 'chua-doc' : null, 'q' => $nq !== '' ? $nq : null], static fn ($v) => $v !== null && $v !== '');
        $dayLabel = static function (string $dt): string {
            $d = date('Y-m-d', strtotime($dt));
            return $d === date('Y-m-d') ? 'Hôm nay' : ($d === date('Y-m-d', strtotime('-1 day')) ? 'Hôm qua' : vn_weekday(strtotime($d)) . ' ' . date('d/m/Y', strtotime($d)));
        };
        $lastDay = null; ?>
        <div class="card push-panel" data-push-panel hidden></div>
        <div class="hero-btns" style="margin-top:-4px;flex-wrap:wrap;gap:8px">
            <span class="seg-mini" role="group" aria-label="Lọc thông báo"><a class="btn-ghost sm<?= $onlyNew ? '' : ' on' ?>" href="<?= e(url('thong-bao', array_filter(['q' => $nq]))) ?>">Tất cả</a><a class="btn-ghost sm<?= $onlyNew ? ' on' : '' ?>" href="<?= e(url('thong-bao', array_filter(['loc' => 'chua-doc', 'q' => $nq]))) ?>">Chưa đọc<?= $nunread ? ' (' . num($nunread) . ')' : '' ?></a></span>
            <form method="get" action="<?= e(url('thong-bao')) ?>" class="notif-search"><input type="hidden" name="p" value="thong-bao"><?php if ($onlyNew): ?><input type="hidden" name="loc" value="chua-doc"><?php endif; ?><input type="search" name="q" value="<?= e($nq) ?>" placeholder="Tìm trong thông báo…" aria-label="Tìm trong thông báo"></form>
            <?php if ($nunread): ?><form method="post" action="<?= e(url('thong-bao-doc')) ?>"><?= csrf_field() ?><button class="btn-ghost" type="submit"><?= icon('check', 'ico sm') ?> Đánh dấu đã đọc tất cả</button></form><?php endif; ?>
        </div>
        <div class="card list-card">
            <?php foreach ($list as $n): $dl = $dayLabel((string) $n['created_at']); ?>
                <?php if ($dl !== $lastDay): $lastDay = $dl; ?><div class="notif-day"><?= e($dl) ?></div><?php endif; ?>
                <a class="notif-row <?= $n['read_at'] ? '' : 'unread' ?>" href="<?= e(url('thong-bao-mo', ['id' => $n['id']])) ?>"><span class="list-ico"><?= icon($n['icon'] ?: 'bell', 'ico sm') ?></span><span><strong><?= e($n['body']) ?></strong><small><?= e(Notify::ago($n['created_at'])) ?></small></span></a>
            <?php endforeach; ?>
            <?php if (!$list): ?><p class="muted" style="padding:16px"><?= $onlyNew || $nq !== '' ? 'Không có thông báo nào khớp.' : 'Chưa có thông báo. Khi được giao việc, có đề xuất cần duyệt hoặc bình luận mới, thông báo sẽ hiện ở đây.' ?></p><?php endif; ?>
            <?php if ($ntotal > $nper): ?>
                <div class="pager" style="display:flex;gap:8px;align-items:center;justify-content:flex-end;padding:10px 14px">
                    <small class="muted"><?= num(($npg - 1) * $nper + 1) ?>–<?= num(min($ntotal, $npg * $nper)) ?> / <?= num($ntotal) ?></small>
                    <?php if ($npg > 1): ?><a class="btn-ghost sm" href="<?= e(url('thong-bao', $nq2(['pg' => $npg - 1]))) ?>">‹ Mới hơn</a><?php endif; ?>
                    <?php if ($npg * $nper < $ntotal): ?><a class="btn-ghost sm" href="<?= e(url('thong-bao', $nq2(['pg' => $npg + 1]))) ?>">Cũ hơn ›</a><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

    <?php else: ?>
        <?php if (!empty($info['stats'])): ?><?= kpi_row($info['stats']) ?><?php endif; ?>
        <div class="dash-grid">
            <div class="dash-col">
                <?php if (!empty($info['chart'])): $c = $info['chart']; ?>
                    <section class="panel"><?= ph('chart', $c['title'], data_tag(!empty($info['real']))) ?><?= chart_bars($c['labels'], $c['values'], ['labels' => true, 'height' => 240]) ?></section>
                <?php endif; ?>
                <?php if ($slug === 'phe-duyet' && Records::ready()):
                    // Hàng chờ duyệt: duyệt / từ chối ngay tại đây (cùng quyền với trang chi tiết)
                    $pend = Records::rows('approvals', ['where' => "t.status = 'Chờ duyệt'", 'order' => "FIELD(t.level,'Khẩn cấp','Cao','Bình thường'), t.created_at ASC", 'limit' => 50]);
                    $meU = $user['username'];
                    $unames = Users::names();
                ?>
                    <section class="panel">
                        <?= ph('shield', 'Đề xuất chờ duyệt', '<span class="pill">' . count($pend) . '</span> ' . more_link_url(url('ql', ['e' => 'approvals']), 'Xem tất cả')) ?>
                        <?php if (!$pend): ?><p class="muted">Không còn đề xuất nào chờ duyệt.</p><?php endif; ?>
                        <?php $bulkN = count(array_filter($pend, static fn ($ap) => approval_can($ap, $user) && !Finance::blocks($ap, $meU))); if ($bulkN > 1): ?>
                            <form id="apBulk" class="ap-bulk" method="post" action="<?= e(url('ql-duyet-nhieu')) ?>" data-confirm="Duyệt tất cả đề xuất đã chọn?"><?= csrf_field() ?>
                                <label class="rec-check"><input type="checkbox" data-ap-all> Chọn tất cả (<?= $bulkN ?> mục bạn duyệt được)</label>
                                <button class="btn-gold sm" type="submit" disabled data-ap-go><?= icon('check', 'ico xs') ?> Duyệt <b data-ap-n>0</b> mục đã chọn</button>
                            </form>
                        <?php endif; ?>
                        <div class="ap-list">
                        <?php foreach ($pend as $ap): $can = Perm::isAdmin() || $ap['approver'] === $meU || (!$ap['approver'] && Perm::isManager()); $back = url('phe-duyet'); ?>
                            <div class="ap-item lv-<?= e(mb_strtolower(str_replace(' ', '-', (string) $ap['level']))) ?>">
                                <div class="ap-main">
                                    <div class="ap-title"><?php if ($bulkN > 1 && $can && !Finance::blocks($ap, $meU)): ?><input class="ap-pick" type="checkbox" name="ids[]" value="<?= (int) $ap['id'] ?>" form="apBulk" aria-label="Chọn đề xuất này"><?php endif; ?><a href="<?= e(url('ql', ['e' => 'approvals', 'id' => $ap['id']])) ?>"><strong><?= e($ap['title']) ?></strong></a></div>
                                    <small class="muted"><?= e($ap['kind'] ?: 'Đề xuất') ?> · <?= e($unames[$ap['created_by']] ?? (string) $ap['created_by']) ?> · <?= e(date('H:i d/m', strtotime($ap['created_at']))) ?><?= $ap['approver'] ? ' · người duyệt: ' . e($unames[$ap['approver']] ?? $ap['approver']) : '' ?></small>
                                    <?php if (!empty($ap['description'])): ?><p class="ap-desc"><?= e(mb_strimwidth((string) $ap['description'], 0, 220, '…')) ?></p><?php endif; ?>
                                </div>
                                <div class="ap-side">
                                    <?php if ((float) $ap['amount'] > 0): ?><b class="gold"><?= vnd((float) $ap['amount']) ?></b><?php endif; ?>
                                    <?php if ($ap['level'] !== 'Bình thường'): ?><span class="pill <?= $ap['level'] === 'Khẩn cấp' ? 'red' : 'gold' ?>"><?= e($ap['level']) ?></span><?php endif; ?>
                                    <?php if ($can): ?>
                                        <form method="post" action="<?= e(url('ql-duyet')) ?>" class="ap-act"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $ap['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                                            <input type="text" name="note" placeholder="Ý kiến (không bắt buộc)" aria-label="Ý kiến">
                                            <button class="ap-ok" name="decision" value="Đã duyệt"><?= icon('check', 'ico sm') ?> Duyệt</button>
                                            <button class="ap-no" name="decision" value="Từ chối" onclick="return confirm('Từ chối đề xuất này?')"><?= icon('x', 'ico sm') ?> Từ chối</button>
                                        </form>
                                    <?php else: ?><small class="muted">Chờ <?= e($unames[$ap['approver']] ?? 'quản lý') ?> duyệt</small><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    </section>
                    <?php if ($bulkN > 1): ?><script>
                    (function () {
                        var all = document.querySelector('[data-ap-all]'), go = document.querySelector('[data-ap-go]'), n = document.querySelector('[data-ap-n]'), picks = document.querySelectorAll('.ap-pick');
                        function sync() { var c = document.querySelectorAll('.ap-pick:checked').length; n.textContent = c; go.disabled = c === 0; all.checked = c === picks.length; }
                        all.addEventListener('change', function () { picks.forEach(function (p) { p.checked = all.checked; }); sync(); });
                        picks.forEach(function (p) { p.addEventListener('change', sync); });
                    })();
                    </script><?php endif; ?>
                <?php elseif ($slug === 'danh-ba' && Records::ready()):
                    $ppl = Users::all(true);
                    $dps = Records::options('departments');
                    usort($ppl, static fn ($a, $b) => [(int) !($a['last_seen'] && strtotime($a['last_seen']) > time() - 600), $dps[(int) $a['department_id']] ?? 'zz', $a['name']] <=> [(int) !($b['last_seen'] && strtotime($b['last_seen']) > time() - 600), $dps[(int) $b['department_id']] ?? 'zz', $b['name']]);
                    $usedDeps = array_unique(array_filter(array_map(static fn ($u) => $dps[(int) $u['department_id']] ?? null, $ppl)));
                    sort($usedDeps);
                ?>
                    <section class="panel">
                        <?= ph('users', 'Nhân sự công ty', '<span class="pill">' . count($ppl) . ' người</span>' . (Perm::isAdmin() ? ' ' . more_link_url(url('tai-khoan'), 'Quản lý tài khoản') : '')) ?>
                        <div class="db-tools"><input type="search" placeholder="Tìm tên, chức vụ, số điện thoại..." data-db-q aria-label="Tìm nhân sự">
                            <div class="db-deps"><button type="button" class="on" data-db-dep="">Tất cả</button><?php foreach ($usedDeps as $dn): ?><button type="button" data-db-dep="<?= e($dn) ?>"><?= e($dn) ?></button><?php endforeach; ?></div></div>
                        <div class="db-grid">
                        <?php foreach ($ppl as $u): $on = $u['last_seen'] && strtotime($u['last_seen']) > time() - 600; $dn = $dps[(int) $u['department_id']] ?? ''; $parts = preg_split('/\s+/u', trim((string) $u['name'])) ?: ['?']; ?>
                            <div class="db-card" data-db="<?= e(mb_strtolower($u['name'] . ' ' . $u['role'] . ' ' . $dn . ' ' . $u['phone'] . ' ' . $u['username'])) ?>" data-dep="<?= e($dn) ?>">
                                <a class="db-av-wrap" href="<?= e(url('ho-so', ['u' => $u['username']])) ?>"><?= Avatar::html($u['username'], mb_strtoupper(mb_substr((string) end($parts), 0, 1)), 'avatar db-av') ?><i class="db-dot <?= $on ? 'on' : '' ?>"></i></a>
                                <div class="db-info"><a href="<?= e(url('ho-so', ['u' => $u['username']])) ?>"><strong><?= e($u['name']) ?></strong></a>
                                    <small><?= e($u['role'] ?: '—') ?><?= $dn !== '' ? ' · ' . e($dn) : '' ?></small>
                                    <small class="muted"><?= $on ? '<span class="ok">Đang trực tuyến</span>' : ($u['last_seen'] ? 'Hoạt động ' . e(Notify::ago($u['last_seen'])) : 'Chưa đăng nhập') ?></small></div>
                                <div class="db-acts">
                                    <?php if (Perm::can('chat') && $u['username'] !== $user['username']): ?><a class="db-ib" title="Nhắn tin" href="<?= e(url('chat', ['dm' => $u['username']])) ?>"><?= icon('chat', 'ico sm') ?></a><?php endif; ?>
                                    <?php if (!empty($u['phone'])): ?><a class="db-ib" title="Gọi <?= e($u['phone']) ?>" href="tel:<?= e(preg_replace('/[^\d+]/', '', (string) $u['phone'])) ?>"><?= icon('phone', 'ico sm') ?></a><?php endif; ?>
                                    <?php if (!empty($u['email'])): ?><a class="db-ib" title="<?= e($u['email']) ?>" href="mailto:<?= e($u['email']) ?>"><?= icon('mail', 'ico sm') ?></a><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        </div>
                        <p class="muted db-none" hidden>Không tìm thấy nhân sự phù hợp.</p>
                    </section>
                    <script>
                    (function () {
                        var q = document.querySelector('[data-db-q]'), dep = '', cards = document.querySelectorAll('.db-card'), none = document.querySelector('.db-none');
                        function run() { var t = (q.value || '').toLowerCase().trim(), n = 0;
                            cards.forEach(function (c) { var show = (!t || c.dataset.db.indexOf(t) > -1) && (!dep || c.dataset.dep === dep); c.hidden = !show; n += show ? 1 : 0; });
                            none.hidden = n > 0; }
                        q.addEventListener('input', run);
                        document.querySelectorAll('[data-db-dep]').forEach(function (b) { b.addEventListener('click', function () {
                            document.querySelectorAll('[data-db-dep]').forEach(function (x) { x.classList.remove('on'); }); b.classList.add('on'); dep = b.dataset.dbDep; run(); }); });
                    })();
                    </script>
                <?php elseif (!empty($info['table'])): ?><?= table_panel($info['table']) ?><?php endif; ?>
                <?php if (!empty($info['side'])): ?><?= list_panel($info['side']) ?><?php endif; ?>
            </div>
            <div class="dash-side">
                <?= ai_side('Trợ lý ' . $info['title'], 'Em có thể tóm tắt số liệu, nhắc việc và soạn báo cáo cho mục ' . $info['title'] . '.', [
                    ['chart', 'Tóm tắt ' . mb_strtolower($info['title']) . ' hôm nay'],
                    ['bulb', 'Đề xuất việc cần ưu tiên'],
                    ['file', 'Soạn báo cáo nhanh'],
                ]) ?>
            </div>
        </div>
    <?php endif; ?>
</div>

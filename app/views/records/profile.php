<?php
/** @var ?array $acc @var ?array $emp @var string $un @var array $user @var ?string $flash */
$me = Perm::me();
$self = $un === $user['username'];
$full = $self || Perm::isManager(); // KPI, lịch sử hoạt động, quyền: chỉ chính mình và quản lý xem
$name = $emp['name'] ?? $acc['name'];
$depts = Records::options('departments');
$deptId = (int) ($emp['department_id'] ?? $acc['department_id'] ?? 0);
$dept = $depts[$deptId] ?? null;
$title = $emp['position'] ?? $acc['role'] ?? '';
$online = $acc && $acc['last_seen'] && strtotime($acc['last_seen']) > time() - 600;
$room = function_exists('office_room_of') ? office_room_of($dept, $title, $emp['code'] ?? null) : null;
$person = ['name' => $name, 'code' => $emp['code'] ?? null, 'department' => $dept, 'username' => $un, 'position' => $title, 'gender' => $emp['gender'] ?? null, 'online' => $online, 'room' => $room['id'] ?? null];
$manager = !empty($emp['manager_id']) ? (Records::query('SELECT name FROM ka_employees WHERE id = ?', [(int) $emp['manager_id']])[0]['name'] ?? null) : null;
$tasks = Records::query("SELECT id, title, deadline, status, priority, progress FROM ka_tasks WHERE assignee = ? ORDER BY status = 'Hoàn thành', deadline IS NULL, deadline LIMIT 12", [$un]);
$open = count(array_filter($tasks, static fn ($t) => !in_array($t['status'], ['Hoàn thành', 'Tạm dừng'], true)));
$late = count(array_filter($tasks, static fn ($t) => !in_array($t['status'], ['Hoàn thành', 'Tạm dừng'], true) && $t['deadline'] && strtotime($t['deadline']) < time()));
$kpis = $full && $emp ? Records::query('SELECT id, period, metric, target, actual, unit FROM ka_kpis WHERE employee_id = ? ORDER BY period DESC, id DESC LIMIT 8', [(int) $emp['id']]) : [];
$events = Records::query("SELECT id, title, start_at, location, kind FROM ka_events WHERE start_at >= CURDATE() AND start_at < CURDATE() + INTERVAL 15 DAY
    AND (created_by = ? OR attendees LIKE ? " . ($dept ? 'OR attendees LIKE ?' : '') . ') ORDER BY start_at LIMIT 10',
    array_merge([$un, '%' . $name . '%'], $dept ? ['%' . $dept . '%'] : []));
$acts = $full ? Records::query('SELECT action, entity, record_id, summary, created_at FROM ka_activity WHERE username = ? ORDER BY id DESC LIMIT 15', [$un]) : [];
$level = $acc['level'] ?? null;
$mods = [];
foreach ($level !== null ? Perm::allSubs(['level' => $level] + $acc) : [] as $k) { $mods[Perm::SUBS[$k][0]][] = Perm::SUBS[$k][1]; }
$initials = mb_strtoupper(implode('', array_map(static fn ($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/u', trim($name)), -2))));
?>
<div class="dash profile-page">
    <section class="panel profile-head">
        <?php $photo = Avatar::url($un); ?>
        <div class="profile-avatar<?= $photo ? ' has-photo' : '' ?>"<?= $acc ? Avatar::talk($un) : '' ?>><?php if ($photo): ?><img class="profile-photo" src="<?= e($photo) ?>" alt="Ảnh đại diện <?= e($name) ?>"><span class="profile-chibi"><?= function_exists('chibi_svg') ? chibi_svg($person, 52) : '' ?></span><?php else: ?><?= function_exists('chibi_svg') ? chibi_svg($person, 112) : '<span class="profile-initials">' . e($initials) . '</span>' ?><?php endif; ?></div>
        <div class="profile-main">
            <h1><?= e($name) ?> <?php if (!empty($emp['code'])): ?><small class="muted"><?= e($emp['code']) ?></small><?php endif; ?></h1>
            <p><?= e($title ?: '—') ?><?= $dept ? ' · ' . e($dept) : '' ?></p>
            <div class="profile-chips">
                <span class="pchip <?= $online ? 'on' : '' ?>"><i></i><?= $acc ? ($online ? 'Đang trực tuyến' : ($acc['last_seen'] ? 'Truy cập ' . e(Notify::ago($acc['last_seen'])) : 'Chưa đăng nhập lần nào')) : 'Chưa có tài khoản' ?></span>
                <span class="pchip"><?= icon('home', 'ico xs') ?> <?= e($room['label'] ?? ($dept ? 'Khu ' . $dept : 'Khu làm việc chung')) ?></span>
                <?php if ($level): ?><span class="pchip"><?= icon('shield', 'ico xs') ?> <?= e(explode(' (', Perm::LEVELS[$level] ?? $level)[0]) ?></span><?php endif; ?>
            </div>
        </div>
        <div class="hero-btns profile-btns">
            <?php if ($acc && Avatar::talk($un) !== ''): ?><a class="btn-gold" href="<?= e(url('chat', ['dm' => $un])) ?>"><?= icon('chat', 'ico sm') ?> Nhắn tin</a><?php endif; ?>
            <a class="btn-gold" href="<?= e(url('office', ['u' => $un])) ?>"><?= icon('home', 'ico sm') ?> Xem chỗ ngồi 3D</a>
            <?php if (Perm::isAdmin() && $acc): ?><a class="btn-ghost" href="<?= e(url('tai-khoan', ['id' => $acc['id']])) ?>"><?= icon('settings', 'ico sm') ?> Tài khoản & quyền</a><?php endif; ?>
            <?php if ($emp && Perm::grants('employees')): ?><a class="btn-ghost" href="<?= e(url('ql', ['e' => 'employees', 'id' => $emp['id']])) ?>"><?= icon('user', 'ico sm') ?> Sửa hồ sơ</a><?php endif; ?>
            <?php if ($self): ?><button type="button" class="btn-ghost" data-avatar-open><?= icon('image', 'ico sm') ?> Đổi ảnh đại diện</button><?php endif; ?>
            <?php if ($self): ?><a class="btn-ghost" href="<?= e(url('doi-mat-khau')) ?>"><?= icon('lock', 'ico sm') ?> Đổi mật khẩu</a><?php endif; ?>
        </div>
    </section>

    <div class="row c3">
        <section class="panel">
            <?= ph('user', 'Hồ sơ cá nhân') ?>
            <dl class="idea-facts">
                <div><dt>Mã nhân sự</dt><dd><?= e($emp['code'] ?? '—') ?></dd></div>
                <div><dt>Tài khoản</dt><dd><?= e($acc['username'] ?? 'chưa có') ?></dd></div>
                <div><dt>Phòng ban</dt><dd><?= e($dept ?? '—') ?></dd></div>
                <div><dt>Chức danh</dt><dd><?= e($title ?: '—') ?></dd></div>
                <div><dt>Quản lý trực tiếp</dt><dd><?= e($manager ?? '—') ?></dd></div>
                <div><dt>Tình trạng</dt><dd><?= e($emp['status'] ?? '—') ?></dd></div>
                <div><dt>Điện thoại</dt><dd><?= e($emp['phone'] ?? $acc['phone'] ?? '') ?: '<span class="muted">chưa cập nhật</span>' ?></dd></div>
                <div><dt>Email</dt><dd><?= e($emp['email'] ?? $acc['email'] ?? '') ?: '<span class="muted">chưa cập nhật</span>' ?></dd></div>
                <div><dt>Ngày vào làm</dt><dd><?= !empty($emp['start_date']) ? date('d/m/Y', strtotime($emp['start_date'])) : '—' ?></dd></div>
            </dl>
        </section>
        <section class="panel">
            <?= ph('tasks', 'Công việc được giao', '<a class="more" href="' . e(url('ql', ['e' => 'tasks', 'assignee' => $un])) . '">Tất cả</a>', '(' . $open . ' đang mở' . ($late ? ', ' . $late . ' quá hạn' : '') . ')') ?>
            <ul class="list">
                <?php foreach ($tasks as $t): ?>
                    <li><?= icon($t['status'] === 'Hoàn thành' ? 'check' : 'dot') ?><a class="t" href="<?= e(url('ql', ['e' => 'tasks', 'id' => $t['id']])) ?>"><?= e($t['title']) ?><br><small class="muted"><?= $t['deadline'] ? 'hạn ' . date('H:i d/m', strtotime($t['deadline'])) : 'không hạn' ?> · <?= e($t['priority']) ?></small></a><?= cell_html((Records::tone((string) $t['status']) ?? 'info') . '|' . $t['status']) ?></li>
                <?php endforeach; ?>
                <?php if (!$tasks): ?><li class="muted">Chưa được giao việc nào.</li><?php endif; ?>
            </ul>
        </section>
        <section class="panel">
            <?= ph('calendar', 'Lịch làm việc 15 ngày tới', '<a class="more" href="' . e(url('lich-lam-viec')) . '">Lịch chung</a>') ?>
            <ul class="list">
                <?php foreach ($events as $ev): ?>
                    <li><?= icon('calendar') ?><a class="t" href="<?= e(url('ql', ['e' => 'events', 'id' => $ev['id']])) ?>"><?= e($ev['title']) ?><br><small class="muted"><?= date('H:i d/m', strtotime($ev['start_at'])) ?><?= $ev['location'] ? ' · ' . e($ev['location']) : '' ?></small></a><span class="pill"><?= e($ev['kind']) ?></span></li>
                <?php endforeach; ?>
                <?php if (!$events): ?><li class="muted">Không có lịch nào (lịch do người này tạo hoặc có tên / phòng ban trong "Người tham dự").</li><?php endif; ?>
            </ul>
        </section>
    </div>

    <?php if ($full): try { $sbMe = array_values(array_filter(SalesBoard::month(), static fn ($r) => $r['user'] === $un))[0] ?? null; } catch (Throwable) { $sbMe = null; } if ($sbMe && ($sbMe['rev'] > 0 || $sbMe['prev'] > 0)): $cmMe = Commission::active() ? Commission::of($sbMe) : null; ?>
    <section class="panel">
        <?= ph('cart', 'Bán hàng tháng ' . date('m/Y'), '<a class="more" href="' . e(url('kinh-doanh') . '#thanh-tich') . '">Bảng thành tích</a>', 'Đơn có "Nhân viên bán" là ' . $name . ' (trừ đơn huỷ)') ?>
        <div class="c360-kpi">
            <div><small>Doanh số</small><b><?= e(RevLock::money(money_short($sbMe['rev']))) ?></b></div>
            <div><small>So cùng kỳ tháng trước</small><b><?= $sbMe['trend'] === null ? '—' : cell_html(($sbMe['trend'] >= 0 ? 'ok' : 'bad') . '|' . ($sbMe['trend'] >= 0 ? '+' : '') . $sbMe['trend'] . '%') ?></b></div>
            <div><small>Đơn · đã thu</small><b><?= num($sbMe['orders']) ?> · <?= e(RevLock::money(money_short($sbMe['paid']))) ?></b></div>
            <?php if ($cmMe !== null): ?><div><small>Hoa hồng tạm tính (<?= e(num(Commission::rate($un), 1)) ?>%)</small><b class="gold"><?= e(RevLock::money(vnd($cmMe))) ?></b></div><?php endif; ?>
        </div>
    </section>
    <?php endif; endif; ?>
    <?php if ($full): try { $attM = Attendance::since() !== null ? (Attendance::month(date('Y-m'), $un)[0] ?? null) : null; $attT = Attendance::row($un, date('Y-m-d')); } catch (Throwable) { $attM = $attT = null; } if ($attM): ?>
    <section class="panel">
        <?= ph('clock', 'Chấm công tháng ' . date('m/Y'), '<a class="more" href="' . e(url('cham-cong', ['nguoi' => $un, 'thang' => date('Y-m')])) . '#chi-tiet">Xem lịch công</a>') ?>
        <div class="c360-kpi">
            <div><small>Hôm nay</small><b><?= $attT && $attT['in_at'] ? e(date('H:i', strtotime((string) $attT['in_at']))) . ($attT['out_at'] ? '–' . e(date('H:i', strtotime((string) $attT['out_at']))) : '') : '<span class="muted">chưa vào ca</span>' ?></b></div>
            <div><small>Ngày công · giờ làm</small><b><?= num($attM['present']) ?>/<?= num($attM['work']) ?> · <?= num($attM['hours'], 1) ?> giờ</b></div>
            <div><small>Đi trễ</small><b class="<?= $attM['late'] ? 'bad' : '' ?>"><?= num($attM['late']) ?> lần<?= $attM['late_min'] ? ' · ' . num($attM['late_min']) . "'" : '' ?></b></div>
            <div><small>Vắng · nghỉ phép</small><b><?= num($attM['absent']) ?> · <?= num($attM['leave']) ?></b></div>
        </div>
    </section>
    <?php endif; endif; ?>
    <?php if ($full): ?>
    <div class="row c3">
        <section class="panel">
            <?= ph('target', 'KPI cá nhân', $emp && Perm::grants('kpis') ? '<a class="more" href="' . e(url('ql', ['e' => 'kpis', 'new' => 1, 'employee_id' => $emp['id'], 'period' => date('Y-m')])) . '">' . icon('plus', 'ico xs') . ' Giao KPI</a>' : '') ?>
            <div class="hbars">
                <?php foreach ($kpis as $k): $v = (float) $k['target'] > 0 ? 100 * (float) $k['actual'] / (float) $k['target'] : 0; ?>
                    <div style="grid-template-columns:minmax(0,1fr) 100px 50px"><span><?= e($k['metric']) ?><br><small class="muted"><?= e($k['period']) ?> · <?= RevLock::goal($k, num((float) $k['actual'])) ?>/<?= RevLock::goal($k, num((float) $k['target'])) ?> <?= e($k['unit'] ?? '') ?></small></span><?= bar(min(100, $v), $v >= 100 ? 'green' : ($v >= 70 ? 'gold' : 'yellow')) ?><b><?= num($v) ?>%</b></div>
                    <?php $pc = $k['period'] === date('Y-m') ? KpiAuto::pace($k) : null; if ($pc && in_array($pc['state'], ['ok', 'warn', 'bad'], true)): ?>
                        <small class="kpi-pace <?= e($pc['state']) ?>">Dự báo cuối tháng <?= num($pc['forecast']) ?>%<?= $pc['state'] !== 'ok' ? ' · cần khoảng ' . e(RevLock::goal($k, KpiAuto::fmt($pc['per_day']))) . ' ' . e(trim((string) ($k['unit'] ?? ''))) . '/ngày để kịp' : ' · đúng nhịp' ?></small>
                    <?php endif; ?>
                <?php endforeach; ?>
                <?php if (!$kpis): ?><p class="muted">Chưa được giao KPI.</p><?php endif; ?>
            </div>
            <?php if ($acc): try { $sc = Scorecard::week(Scorecard::monday(date('Y-m-d')), $un)[0] ?? null; } catch (Throwable) { $sc = null; } if ($sc): ?>
                <a class="pf-score" href="<?= e(url('bang-diem')) ?>"><?= icon('trophy', 'ico sm gold') ?><span>Bảng điểm tuần này: <b class="gold"><?= num($sc['score']) ?> điểm</b><br><small class="muted"><?= num($sc['on_time']) ?> việc xong đúng hạn · <?= num($sc['late_done']) ?> xong trễ · <?= num($sc['overdue']) ?> đang trễ hạn · <?= num($sc['checkin']) ?> điểm danh<?= $sc['live_sec'] ? ' · ' . num($sc['live_sec'] / 3600, 1) . ' giờ live' : '' ?></small></span></a>
            <?php endif; endif; ?>
        </section>
        <section class="panel">
            <?= ph('clock', 'Lịch sử hoạt động', Perm::isManager() ? '<a class="more" href="' . e(url('nhat-ky', ['u' => $un])) . '">Tất cả</a>' : '') ?>
            <ul class="list">
                <?php foreach ($acts as $a): ?>
                    <li><?= icon('dot') ?><span class="t"><?= e($a['summary']) ?></span><time><?= e(Notify::ago($a['created_at'])) ?></time></li>
                <?php endforeach; ?>
                <?php if (!$acts): ?><li class="muted">Chưa có thao tác nào được ghi nhận.</li><?php endif; ?>
            </ul>
        </section>
        <section class="panel">
            <?= ph('shield', 'Quyền truy cập theo vai trò') ?>
            <?php if ($level): ?>
                <p style="margin-top:0"><b><?= e(Perm::LEVELS[$level] ?? $level) ?></b></p>
                <ul class="md-list">
                    <?php foreach ($mods as $g => $l): ?><li><b><?= e($g) ?></b>: <?= e(implode(', ', $l)) ?></li><?php endforeach; ?>
                </ul>
                <?php if ($level === 'staff'): ?><p class="muted">Sửa / xoá được dữ liệu do mình tạo hoặc được giao. Quyền do quản trị cấp ở mục Tài khoản.</p><?php endif; ?>
            <?php else: ?>
                <p class="muted">Chưa có tài khoản đăng nhập.</p>
            <?php endif; ?>
        </section>
    </div>
    <?php endif; ?>
</div>

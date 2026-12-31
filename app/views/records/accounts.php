<?php
/** @var array $users @var ?array $edit @var bool $isNew @var ?string $flash */
$depts = Records::options('departments');
$form = $edit ?? ($isNew ? ['id' => 0, 'username' => '', 'name' => '', 'role' => '', 'level' => 'staff', 'department_id' => null, 'email' => '', 'phone' => '', 'modules' => '', 'active' => 1] : null);
$mods = $form ? array_flip(Perm::subsFor(['level' => 'staff'] + $form)) : [];
$auto = $form ? array_flip(Perm::autoSubs(['level' => 'staff'] + $form)) : [];
$tree = Perm::menuTree(); // đúng các mục trên menu trái
$inviteLink = $_SESSION['invite_link'] ?? null;
$inviteLinks = $_SESSION['invite_links'] ?? null;
unset($_SESSION['invite_link'], $_SESSION['invite_links']);
$waiting = count(array_filter($users, static fn ($u) => $u['active'] && $u['last_seen'] === null && $u['username'] !== Perm::me()['username'] && Perm::canManageUser($u)));
// Hồ sơ nhân sự để gắn tài khoản (đặc tả V2.0: tài khoản gắn với nhân sự có thật)
$emps = Records::query('SELECT id, code, name, position, department_id, phone, email, username FROM ka_employees WHERE status IS NULL OR status <> \'Nghỉ việc\' ORDER BY code, name');
$linked = $form && !empty($form['username']) ? (array_values(array_filter($emps, static fn ($x) => $x['username'] === $form['username']))[0]['id'] ?? 0) : 0;
if ($isNew && !$edit && ($emp = (int) ($_GET['emp'] ?? 0))) {
    foreach ($emps as $x) {
        if ((int) $x['id'] === $emp) {
            $form = array_merge($form, ['name' => $x['name'], 'role' => $x['position'], 'department_id' => $x['department_id'], 'phone' => $x['phone'], 'email' => $x['email']]);
            $linked = $emp;
        }
    }
}
?>
<div class="dash">
    <?= hero_deco('users', 'Tài khoản & phân quyền', 'Tạo tài khoản cho nhân viên, gán phòng ban, cấp quyền theo từng mục nhỏ, khoá tài khoản khi nghỉ việc.',
        '<div class="hero-btns"><a class="btn-gold" href="' . e(url('tai-khoan', ['new' => 1])) . '">' . icon('user-plus', 'ico sm') . 'Thêm tài khoản</a>'
        . '<a class="btn-ghost" href="' . e(url('tai-khoan', ['ds' => 1])) . '">' . icon('users', 'ico sm') . 'Cấp theo danh sách</a>'
        . '<a class="btn-ghost" href="' . e(url('ql', ['e' => 'departments'])) . '">' . icon('users', 'ico sm') . 'Phòng ban</a>' . data_tag(true) . '</div>') ?>
    <?php require __DIR__ . '/_flash.php'; ?>
    <?php if (isset($_GET['ds'])): $plan = !empty($_SESSION['staff_list']) ? StaffAccounts::plan($_SESSION['staff_list']) : []; $can = count(array_filter($plan, static fn ($r) => $r['do'] !== 'loi')); ?>
        <section class="panel" id="danh-sach">
            <?= ph('user-plus', 'Cấp tài khoản theo danh sách', '', $plan ? '(' . count($plan) . ' người)' : '') ?>
            <?php if (!$plan): ?>
                <form class="form" method="post" action="<?= e(url('tai-khoan-danh-sach')) ?>">
                    <?= csrf_field() ?><input type="hidden" name="op" value="xem">
                    <label><span>Mở file Excel, bôi đen cả bảng (có dòng tiêu đề), chép rồi dán vào đây. CRM chỉ lấy họ tên, số điện thoại, phòng ban, chức danh, giới tính.</span>
                        <textarea name="text" rows="8" required></textarea></label>
                    <div class="form-foot"><a class="btn-ghost" href="<?= e(url('tai-khoan')) ?>">Đóng</a><button class="btn-gold" type="submit">Xem trước</button></div>
                </form>
            <?php else: ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Họ tên</th><th>Đăng nhập (SĐT)</th><th>Phòng ban</th><th>Sẽ làm</th></tr></thead>
                    <tbody><?php foreach ($plan as $r): ?>
                        <tr><td><b><?= e($r['name']) ?></b></td><td><?= e($r['phone'] ?: '—') ?></td><td><?= e($r['dept'] ?: '—') ?></td>
                            <td><?= cell_html(match ($r['do']) { 'cap' => 'ok|Cấp mật khẩu ban đầu', 'tao' => 'info|Tạo tài khoản mới', 'giu' => 'gold|Đã dùng CRM, giữ mật khẩu cũ', default => 'bad|' . $r['msg'] }) ?></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
                <form class="form" method="post" action="<?= e(url('tai-khoan-danh-sach')) ?>" autocomplete="off" style="margin-top:14px">
                    <?= csrf_field() ?>
                    <label><span>Mật khẩu ban đầu (ít nhất 6 ký tự)</span><input name="password" minlength="6" autocomplete="off" placeholder="Nhập mật khẩu ban đầu"></label>
                    <label class="rec-check"><input type="checkbox" name="force" value="1" checked> Lần đầu đăng nhập phải tự đổi mật khẩu</label>
                    <div class="form-foot"><button class="btn-ghost" name="op" value="huy">Dán lại</button><button class="btn-gold" name="op" value="luu" <?= $can ? '' : 'disabled' ?>><?= icon('check', 'ico sm') ?> Cấp <?= $can ?> tài khoản</button></div>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <?php if ($inviteLinks): ?>
        <section class="panel">
            <?= ph('link', 'Link kích hoạt từng người (hiệu lực 14 ngày)', '', '(' . count($inviteLinks) . ')') ?>
            <p class="muted" style="margin-top:0">Link chỉ hiện một lần. Gửi riêng cho đúng người (Zalo, tin nhắn). Mỗi người mở link, tự đặt mật khẩu; không ai khác biết mật khẩu. Mất link thì tạo lại.</p>
            <div class="tbl-wrap"><table class="tbl">
                <thead><tr><th>Họ tên</th><th>Đăng nhập</th><th>Link kích hoạt</th></tr></thead>
                <tbody><?php foreach ($inviteLinks as $l): ?>
                    <tr><td><b><?= e($l['name']) ?></b><br><small class="muted"><?= e($l['role']) ?></small></td><td><?= e($l['username']) ?></td>
                        <td><div class="rec-ref"><input class="rec-search" readonly value="<?= e($l['link']) ?>" onclick="this.select()" style="flex:1;max-width:none;min-width:180px"><button class="btn-ghost" type="button" onclick="navigator.clipboard.writeText(this.previousElementSibling.value);KA.toast('Đã chép link')">Chép</button></div></td></tr>
                <?php endforeach; ?></tbody>
            </table></div>
        </section>
    <?php endif; ?>
    <?php if ($waiting && !$inviteLinks): ?>
        <form class="panel rec-invite-all" method="post" action="<?= e(url('tai-khoan-moi-all')) ?>" data-confirm="Tạo link kích hoạt mới cho <?= $waiting ?> tài khoản chưa đăng nhập? Link cũ (nếu có) sẽ hết hiệu lực.">
            <?= csrf_field() ?>
            <span><?= icon('user-plus') ?> <b><?= $waiting ?> tài khoản</b> chưa đăng nhập lần nào. Tạo link kích hoạt để gửi cho từng người tự đặt mật khẩu.</span>
            <button class="btn-gold"><?= icon('link', 'ico sm') ?> Tạo link kích hoạt cho tất cả</button>
        </form>
    <?php endif; ?>
    <?php if ($inviteLink): ?>
        <section class="panel">
            <?= ph('link', 'Link kích hoạt (gửi riêng cho nhân viên, hiệu lực 7 ngày)') ?>
            <div class="rec-ref"><input class="rec-search" readonly value="<?= e($inviteLink) ?>" onclick="this.select()" style="flex:1;max-width:none"><button class="btn-gold" type="button" onclick="navigator.clipboard.writeText(this.previousElementSibling.value);KA.toast('Đã chép link')">Chép link</button></div>
            <p class="muted" style="margin:8px 0 0">Link chỉ hiện một lần. Nhân viên mở link, tự đặt mật khẩu rồi vào hệ thống. Không ai khác biết mật khẩu.</p>
        </section>
    <?php endif; ?>
    <div class="rec-detail<?= $form ? '' : ' single' ?>">
        <section class="panel">
            <?= ph('users', 'Danh sách tài khoản', '', '(' . count($users) . ')') ?>
            <div class="tbl-wrap">
                <table class="tbl rec-tbl">
                    <thead><tr><th>Họ tên</th><th>Đăng nhập</th><th>Chức danh</th><th>Phòng ban</th><th>Cấp quyền</th><th>Truy cập gần nhất</th><th>Trạng thái</th></tr></thead>
                    <tbody>
                        <?php foreach ($users as $u): $link = url('tai-khoan', ['id' => $u['id']]); ?>
                            <tr data-href="<?= e($link) ?>" class="<?= $edit && (int) $edit['id'] === (int) $u['id'] ? 'on' : '' ?>">
                                <td><a href="<?= e($link) ?>"><b><?= e($u['name']) ?></b></a> <a class="muted" href="<?= e(url('ho-so', ['u' => $u['username']])) ?>" title="Hồ sơ cá nhân"><?= icon('user', 'ico xs') ?></a></td>
                                <td><?= e($u['username']) ?><?= $u['phone'] ? '<br><small class="muted">' . e($u['phone']) . '</small>' : '' ?></td>
                                <td><?= e($u['role']) ?></td>
                                <td><?= e($depts[(int) $u['department_id']] ?? '—') ?></td>
                                <td><?= cell_html(($u['level'] === 'admin' ? 'gold' : ($u['level'] === 'manager' ? 'info' : 'ok')) . '|' . explode(' (', Perm::LEVELS[$u['level']] ?? $u['level'])[0]) ?></td>
                                <td><?= $u['last_seen'] ? e(Notify::ago($u['last_seen'])) : '<span class="muted">Chưa đăng nhập</span>' ?></td>
                                <td><?= cell_html(!$u['active'] ? 'bad|Đã khoá' : ($u['last_seen'] ? 'ok|Đang dùng' : ($u['invite_expires'] && strtotime($u['invite_expires']) > time() ? 'warn|Đã tạo link, chờ kích hoạt' : ($u['phone'] && $u['must_change'] ? 'warn|Đã cấp mật khẩu, chờ đăng nhập' : 'info|Chưa kích hoạt')))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php if ($form): ?>
            <form class="panel form" method="post" action="<?= e(url('tai-khoan-luu')) ?>" autocomplete="off">
                <?= ph($form['id'] ? 'user' : 'user-plus', $form['id'] ? 'Sửa: ' . $form['name'] : 'Tài khoản mới') ?>
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
                <div class="form-grid">
                    <label class="span-2"><span>Hồ sơ nhân sự</span><select name="employee_id"><option value="">— Không gắn —</option>
                        <?php foreach ($emps as $x): if ($x['username'] && (int) $x['id'] !== (int) $linked) { continue; } ?><option value="<?= (int) $x['id'] ?>" <?= (int) $x['id'] === (int) $linked ? 'selected' : '' ?>><?= e(trim(($x['code'] ?? '') . ' · ' . $x['name'] . ' · ' . ($x['position'] ?? ''), ' ·')) ?></option><?php endforeach; ?>
                    </select></label>
                    <label><span>Họ tên <b class="req">*</b></span><input name="name" value="<?= e($form['name']) ?>" required></label>
                    <label><span>Tên đăng nhập <b class="req">*</b></span><input name="username" value="<?= e($form['username']) ?>" <?= $form['id'] ? 'disabled' : 'required pattern="[A-Za-z0-9._-]{3,32}"' ?> placeholder="VD: thuha"></label>
                    <label><span>Chức danh</span><input name="role" value="<?= e($form['role']) ?>" placeholder="VD: Trưởng phòng Marketing"></label>
                    <label><span>Phòng ban</span><select name="department_id"><option value="">—</option><?php foreach ($depts as $id => $n): ?><option value="<?= (int) $id ?>" <?= (int) $form['department_id'] === $id ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
                    <label><span>Điện thoại (dùng để đăng nhập)</span><input name="phone" value="<?= e($form['phone']) ?>" type="tel"></label>
                    <label><span>Email</span><input name="email" value="<?= e($form['email']) ?>" type="email"></label>
                    <label class="span-2"><span>Cấp quyền</span><select name="level" data-level><?php foreach (Perm::isAdmin() ? Perm::LEVELS : ['staff' => Perm::LEVELS['staff']] as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['level'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                    <fieldset class="span-2 rec-mods" data-mods>
                        <legend>Mục được làm (áp dụng cho cấp Nhân viên)</legend>
                        <input type="hidden" name="subs_form" value="1">
                        <div class="mods-bar"><button type="button" class="btn-ghost sm" data-mods-set="1">Chọn tất cả</button><button type="button" class="btn-ghost sm" data-mods-set="0">Bỏ hết</button><button type="button" class="btn-ghost sm" data-mods-open>Mở hết mục nhỏ</button></div>
                        <?php foreach ($tree as $g => $list): $own = $mods + $auto; $cnt = array_filter($list, static fn ($r) => $r[0] !== null || $r[2] === 'ai cũng dùng được'); $on = count(array_filter($cnt, static fn ($r) => $r[0] === null || isset($own[$r[0]]))); ?>
                            <details class="mods-g" data-mods-g>
                                <summary><input type="checkbox" data-mods-all aria-label="Chọn cả mục <?= e($g) ?>" <?= $on === count($cnt) ? 'checked' : '' ?>><b><?= e($g) ?></b><small data-mods-n><?= $on ?>/<?= count($cnt) ?></small></summary>
                                <div>
                                    <?php foreach ($list as [$k, $l, $note, $main]):
                                        if ($k === null): ?><label class="rec-check"><input type="checkbox" <?= $note === 'ai cũng dùng được' ? 'data-mods-fix checked' : '' ?> disabled> <span><?= e($l) ?> <small class="muted">(<?= e($note) ?>)</small></span></label><?php continue; endif;
                                        $lock = !Perm::isAdmin() && Perm::adminOnlySub($k); $note = isset($auto[$k]) ? 'nhân viên live tự có' : $note; ?>
                                        <label class="rec-check"<?= $lock ? ' title="Chỉ quản trị cấp được mục này"' : '' ?>><input type="checkbox" name="subs[]" value="<?= e($k) ?>" <?= $main ? '' : 'data-mods-link ' ?><?= isset($own[$k]) ? 'checked' : '' ?> <?= $lock || isset($auto[$k]) ? 'disabled' : '' ?>> <span><?= e($l) ?><?= $note !== '' ? ' <small class="muted">(' . e($note) . ')</small>' : '' ?></span></label><?php if ($main && isset($auto[$k], $mods[$k])): ?><input type="hidden" name="subs[]" value="<?= e($k) ?>"><?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </details>
                        <?php endforeach; ?>
                        <p class="muted">Các mục giống hệt menu bên trái. Dòng ghi "chung quyền" mở cùng một loại dữ liệu nên tích một dòng là tích cả hai. Mục không tích thì nhân viên chỉ xem, số tiền hiện ***, không thêm / sửa / xoá được. Ai cũng dùng được: Văn phòng 3D, Chat, AI AGENT KA, Văn hóa công ty, Chấm công, phiếu lương của mình, Khu thư giãn. Cài đặt hệ thống và Trung tâm bảo mật chỉ dành cho quản trị.</p>
                    </fieldset>
                    <label><span><?= $form['id'] ? 'Đặt mật khẩu mới (bỏ trống nếu giữ nguyên)' : 'Mật khẩu (bỏ trống = gửi link để nhân viên tự đặt)' ?></span><input name="password" type="password" minlength="8" autocomplete="new-password"></label>
                    <label><span>Nhập lại mật khẩu</span><input name="password_confirm" type="password" minlength="8" autocomplete="new-password"></label>
                    <?php if ($form['id'] && $form['level'] !== 'admin' && RevLock::isOwner()): ?><label class="rec-check span-2"><input type="hidden" name="granter_form" value="1"><input type="checkbox" name="granter" value="1" <?= in_array($form['username'], Perm::granters(), true) ? 'checked' : '' ?>> Được cấp tài khoản, phân quyền cho nhân viên khác (không cấp được Tài chính, Nhân sự, Kho; không đụng được tài khoản quản trị)</label><?php endif; ?>
                    <?php if ($form['id'] && $form['level'] === 'staff' && RevLock::isOwner()): ?><label class="rec-check span-2"><input type="hidden" name="live_form" value="1"><input type="checkbox" name="live_full" value="1" <?= in_array($form['username'], Perm::liveManagers(), true) ? 'checked' : '' ?>> Toàn quyền Studio Live (đăng ký ca cho mọi người, sửa phiên, người live, lương giờ, hoa hồng, target, quy định, vi phạm; không mở thêm gì ngoài Studio Live)</label><?php endif; ?>
                    <label class="rec-check span-2"><input type="checkbox" name="active" value="1" <?= $form['active'] ? 'checked' : '' ?>> Đang hoạt động (bỏ chọn để khoá tài khoản)</label>
                </div>
                <div class="form-foot"><?php if ($form['id']): ?><button class="btn-ghost" type="submit" form="invite-form"><?= icon('link', 'ico sm') ?> Tạo link kích hoạt</button><?php endif; ?><a class="btn-ghost" href="<?= e(url('tai-khoan')) ?>">Đóng</a><button class="btn-gold" type="submit"><?= icon('check', 'ico sm') ?> Lưu tài khoản</button></div>
            </form>
            <?php if ($form['id']): ?><form id="invite-form" method="post" action="<?= e(url('tai-khoan-moi')) ?>" data-confirm="Tạo link kích hoạt mới? Nhân viên dùng link để đặt lại mật khẩu."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $form['id'] ?>"></form><?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php
/** @var array $users @var ?array $edit @var bool $isNew @var ?string $flash */
$depts = Records::options('departments');
$form = $edit ?? ($isNew ? ['id' => 0, 'username' => '', 'name' => '', 'role' => '', 'level' => 'staff', 'department_id' => null, 'email' => '', 'phone' => '', 'modules' => '', 'active' => 1] : null);
$mods = $form ? array_filter(explode(',', (string) $form['modules'])) : [];
$inviteLink = $_SESSION['invite_link'] ?? null;
$inviteLinks = $_SESSION['invite_links'] ?? null;
unset($_SESSION['invite_link'], $_SESSION['invite_links']);
$waiting = count(array_filter($users, static fn ($u) => $u['active'] && $u['last_seen'] === null && $u['username'] !== Perm::me()['username']));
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
    <?= hero_deco('users', 'Tài khoản & phân quyền', 'Tạo tài khoản cho nhân viên, gán phòng ban, cấp quyền theo phân hệ, khoá tài khoản khi nghỉ việc.',
        '<div class="hero-btns"><a class="btn-gold" href="' . e(url('tai-khoan', ['new' => 1])) . '">' . icon('user-plus', 'ico sm') . 'Thêm tài khoản</a>'
        . '<a class="btn-ghost" href="' . e(url('ql', ['e' => 'departments'])) . '">' . icon('users', 'ico sm') . 'Phòng ban</a>' . data_tag(true) . '</div>') ?>
    <?php require __DIR__ . '/_flash.php'; ?>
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
                                <td><?= e($u['username']) ?></td>
                                <td><?= e($u['role']) ?></td>
                                <td><?= e($depts[(int) $u['department_id']] ?? '—') ?></td>
                                <td><?= cell_html(($u['level'] === 'admin' ? 'gold' : ($u['level'] === 'manager' ? 'info' : 'ok')) . '|' . explode(' (', Perm::LEVELS[$u['level']] ?? $u['level'])[0]) ?></td>
                                <td><?= $u['last_seen'] ? e(Notify::ago($u['last_seen'])) : '<span class="muted">Chưa đăng nhập</span>' ?></td>
                                <td><?= cell_html(!$u['active'] ? 'bad|Đã khoá' : ($u['last_seen'] ? 'ok|Đang dùng' : ($u['invite_expires'] && strtotime($u['invite_expires']) > time() ? 'warn|Đã tạo link, chờ kích hoạt' : 'info|Chưa kích hoạt'))) ?></td>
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
                    <label><span>Điện thoại</span><input name="phone" value="<?= e($form['phone']) ?>" type="tel"></label>
                    <label><span>Email</span><input name="email" value="<?= e($form['email']) ?>" type="email"></label>
                    <label class="span-2"><span>Cấp quyền</span><select name="level" data-level><?php foreach (Perm::LEVELS as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['level'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
                    <fieldset class="span-2 rec-mods" data-mods>
                        <legend>Phân hệ được vào (áp dụng cho cấp Nhân viên)</legend>
                        <?php foreach (Perm::MODULES as $k => $l): $base = in_array($k, Perm::BASE, true); ?>
                            <label class="rec-check"><input type="checkbox" name="modules[]" value="<?= e($k) ?>" <?= $base || in_array($k, $mods, true) ? 'checked' : '' ?> <?= $base ? 'disabled' : '' ?>> <?= e($l) ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <label><span><?= $form['id'] ? 'Đặt mật khẩu mới (bỏ trống nếu giữ nguyên)' : 'Mật khẩu (bỏ trống = gửi link để nhân viên tự đặt)' ?></span><input name="password" type="password" minlength="8" autocomplete="new-password"></label>
                    <label><span>Nhập lại mật khẩu</span><input name="password_confirm" type="password" minlength="8" autocomplete="new-password"></label>
                    <label class="rec-check span-2"><input type="checkbox" name="active" value="1" <?= $form['active'] ? 'checked' : '' ?>> Đang hoạt động (bỏ chọn để khoá tài khoản)</label>
                </div>
                <div class="form-foot"><?php if ($form['id']): ?><button class="btn-ghost" type="submit" form="invite-form"><?= icon('link', 'ico sm') ?> Tạo link kích hoạt</button><?php endif; ?><a class="btn-ghost" href="<?= e(url('tai-khoan')) ?>">Đóng</a><button class="btn-gold" type="submit"><?= icon('check', 'ico sm') ?> Lưu tài khoản</button></div>
            </form>
            <?php if ($form['id']): ?><form id="invite-form" method="post" action="<?= e(url('tai-khoan-moi')) ?>" data-confirm="Tạo link kích hoạt mới? Nhân viên dùng link để đặt lại mật khẩu."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $form['id'] ?>"></form><?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php
/** @var array $user @var ?array $reveal @var ?string $revealErr */
// Trung tâm bảo mật (app/Security.php, app/security-routes.php)
$tabs = ['tong-quan' => ['Tổng quan', 'shield'], 'thiet-bi' => ['Thiết bị đăng nhập', 'users'], 'kho' => ['Kho tài khoản sàn & live', 'lock'], 'canh-bao' => ['Cảnh báo', 'bell']];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? (string) $_GET['tab'] : 'tong-quan';
$admin = Perm::isAdmin();
$me = Perm::me();
$names = Users::names();
$who = static fn (?string $u) => $u ? ($names[$u] ?? $u) : '';
$err = null;
try {
    Security::db();
    $guard = Security::guardOn();
    $devices = Security::devices($admin ? null : $me['username']);
    $vault = Security::vault();
    $keyId = Security::keyId();
} catch (Throwable $e) {
    $err = $e->getMessage();
    $guard = false;
    $devices = $vault = [];
    $keyId = '';
}
$fl = flash('sec');
[$flTone, $flMsg] = $fl ? (explode('|', $fl, 2) + [1 => '']) : ['', ''];
$pendingDev = !$guard ? [] : array_values(array_filter($devices, static fn ($d) => $d['status'] === 'pending'));
$st = ['pending' => ['Chờ xác nhận', 'red'], 'trusted' => ['Đã cho phép', 'gold'], 'blocked' => ['Đã chặn', '']];
$risky = array_filter($vault, static fn ($v) => Security::risks($v) !== []);
$ago = static fn (?string $d) => $d ? Notify::ago($d) : '';
$form = static fn (string $op, string $tab, array $hidden = []) => '<form method="post" action="' . e(url('bao-mat-luu')) . '" class="inl">' . csrf_field()
    . '<input type="hidden" name="op" value="' . e($op) . '"><input type="hidden" name="tab" value="' . e($tab) . '">'
    . implode('', array_map(static fn ($k, $v) => '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">', array_keys($hidden), $hidden));
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="dash lr sec">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('shield') ?></span>
            <div><h1>Trung tâm bảo mật</h1><p class="muted"><?= $guard ? 'Máy lạ đăng nhập CRM phải được quản trị cho phép mới vào được.' : 'Đăng nhập CRM: đúng tài khoản và mật khẩu là vào được.' ?> Mật khẩu tài khoản sàn và kênh live được mã hoá, xem phải nhập lại mật khẩu và mọi lần xem đều báo cho quản trị.</p></div></div>
        <nav class="tabs lr-tabs"><?php foreach ($tabs as $k => [$l, $ic]): ?><a class="<?= $k === $tab ? 'on' : '' ?>" href="<?= e(url('bao-mat', ['tab' => $k])) ?>"><?= icon($ic, 'ico sm') ?> <?= e($l) ?></a><?php endforeach; ?></nav>
    </section>
    <?php if ($err): ?><div class="lr-flash bad"><?= e($err) ?></div><?php endif; ?>
    <?php if ($flMsg !== ''): ?><div class="lr-flash <?= $flTone === 'ok' ? 'ok' : 'bad' ?>"><?= e($flMsg) ?></div><?php endif; ?>

<?php if ($tab === 'tong-quan'):
    [$pd, $ev, $ac] = $admin ? Security::urgent() : [0, 0, 0];
    $views7 = $admin ? (int) (Security::q("SELECT COUNT(*) c FROM ka_security_events WHERE kind = 'xem-mat-khau' AND created_at >= NOW() - INTERVAL 7 DAY")[0]['c'] ?? 0) : 0;
?>
    <section class="sec-kpis">
        <a class="panel sec-kpi <?= $guard ? 'ok' : '' ?>" href="<?= e(url('bao-mat', ['tab' => 'thiet-bi'])) ?>"><small>Duyệt máy lạ khi đăng nhập</small><b><?= $guard ? 'ĐANG BẬT' : 'ĐANG TẮT' ?></b><span class="muted"><?= count(array_filter($devices, static fn ($d) => $d['status'] === 'trusted')) ?> máy đang dùng</span></a>
        <?php if ($guard): ?>
        <a class="panel sec-kpi <?= count($pendingDev) ? 'bad' : '' ?>" href="<?= e(url('bao-mat', ['tab' => 'thiet-bi'])) ?>"><small>Máy lạ chờ xác nhận</small><b><?= count($pendingDev) ?></b><span class="muted">bấm để cho phép / chặn</span></a>
        <?php endif; ?>
        <?php if ($admin): ?>
        <a class="panel sec-kpi <?= $ev ? 'bad' : '' ?>" href="<?= e(url('bao-mat', ['tab' => 'canh-bao', 'st' => 'mo', 'level' => 'cao'])) ?>"><small>Cảnh báo nghiêm trọng chưa xử lý</small><b><?= $ev ?></b><span class="muted">sai mật khẩu, live ngoài lịch, cảnh báo sàn</span></a>
        <a class="panel sec-kpi <?= $risky ? 'warn' : '' ?>" href="<?= e(url('bao-mat', ['tab' => 'kho'])) ?>"><small>Tài khoản sàn cần xử lý</small><b><?= count($risky) ?>/<?= count($vault) ?></b><span class="muted">chưa 2FA, mật khẩu cũ, lâu chưa kiểm tra</span></a>
        <a class="panel sec-kpi" href="<?= e(url('bao-mat', ['tab' => 'canh-bao', 'kind' => 'xem-mat-khau'])) ?>"><small>Lượt xem mật khẩu 7 ngày</small><b><?= $views7 ?></b><span class="muted"><?= $ac ?> yêu cầu chờ duyệt</span></a>
        <?php endif; ?>
    </section>
    <div class="grid-2 lr-two">
        <section class="panel">
            <h3><?= icon('shield', 'ico sm') ?> CRM tự làm được</h3>
            <ul class="sec-list">
                <li><?php if ($guard): ?><b>Máy lạ đăng nhập CRM</b>: dù đúng mật khẩu vẫn phải chờ quản trị bấm <i>Cho phép</i>. Quản trị nhận thông báo ngay (chuông + thanh đỏ trên mọi trang).<?php else: ?><b>Đăng nhập CRM</b>: đúng tài khoản và mật khẩu là vào được từ mọi máy, không cần duyệt. Máy nào đã đăng nhập đều có trong tab Thiết bị đăng nhập.<?php endif; ?> Bấm <i>Chặn</i> là máy đó bị đăng xuất ngay.</li>
                <li><b>Sai mật khẩu 5 lần / 15 phút</b> với cùng một tài khoản: báo quản trị (có thể ai đó đang dò mật khẩu).</li>
                <li><b>Kho tài khoản sàn & live</b>: mật khẩu mã hoá AES-256, khoá chỉ nằm trên server. Xem phải nhập lại mật khẩu CRM; nhân viên phải xin quyền và được duyệt có thời hạn. Mỗi lần xem đều báo quản trị.</li>
                <li><b>Live TikTok ngoài lịch</b>: phiên live của tài khoản đã liên kết shop mà không ai bấm Bắt đầu trong Phòng Live và không có ca đăng ký thì báo động. TikTok chỉ trả số liệu sau khi phiên kết thúc (thường trễ vài giờ đến 1 ngày) nên đây là phát hiện sau, không chặn được giữa chừng.</li>
            </ul>
        </section>
        <section class="panel">
            <h3><?= icon('lock', 'ico sm') ?> Phải bật trên sàn (CRM không chặn hộ được)</h3>
            <p class="muted">Kẻ gian đăng nhập thẳng vào TikTok / Shopee thì không đi qua CRM. Chỉ chính sàn mới bắt "máy lạ phải xác nhận". Làm cho <b>mọi</b> tài khoản trong kho:</p>
            <ol class="sec-list">
                <li>Bật <b>xác minh 2 bước</b> (ưu tiên ứng dụng xác thực hoặc email riêng, không dùng SMS số chung). TikTok: Cài đặt › Bảo mật › Xác minh 2 bước. Shopee: Tài khoản › Bảo mật.</li>
                <li><b>Xoá thiết bị lạ</b> và đăng xuất mọi phiên: TikTok: Bảo mật › Thiết bị của bạn / Quản lý thiết bị. Seller Center: Tài khoản › Bảo mật › Thiết bị tin cậy.</li>
                <li><b>Đổi mật khẩu</b> mạnh, khác nhau cho từng tài khoản, lưu vào kho này (không gửi qua Zalo / Messenger).</li>
                <li>Seller Center: rà <b>tài khoản phụ</b> và <b>ứng dụng được uỷ quyền</b>, gỡ cái không dùng; rà <b>tài khoản TikTok liên kết</b>.</li>
                <li>Có email / thông báo "đăng nhập mới" từ sàn: ghi ngay ở tab Cảnh báo để cả đội thấy và xử lý.</li>
            </ol>
            <p><a class="btn-gold sm" href="<?= e(url('bao-mat', ['tab' => 'kho'])) ?>">Mở kho tài khoản</a> <a class="btn-ghost sm" href="<?= e(url('huong-dan', ['m' => 'bao-mat'])) ?>">Hướng dẫn</a></p>
        </section>
    </div>
    <?php if ($admin): ?>
    <section class="panel">
        <h3><?= icon('settings', 'ico sm') ?> Cài đặt</h3>
        <div class="sec-row">
            <div><b>Duyệt máy lạ khi đăng nhập CRM</b><p class="muted"><?= $guard ? 'Đang bật: máy mới phải chờ quản trị cho phép.' : 'Đang tắt: đúng tài khoản và mật khẩu là vào được. Nếu bật, máy mới phải chờ quản trị cho phép; các máy đang dùng giữ nguyên quyền.' ?></p></div>
            <?= $form('bat-tat', 'tong-quan', ['on' => $guard ? '0' : '1']) ?><button class="btn-ghost sm" type="submit"><?= $guard ? 'Tắt' : 'Bật' ?></button></form>
        </div>
        <div class="sec-row">
            <div><b>Khoá mã hoá kho mật khẩu</b><p class="muted"><?= $keyId !== '' ? 'Mã nhận diện khoá: <code>' . e($keyId) . '</code>. ' : '' ?><?= env('VAULT_KEY') ? 'Khoá đặt ở VAULT_KEY trong .env.' : 'Khoá tự tạo ở <code>storage/vault.key</code> trên server.' ?> Sao lưu tệp khoá này cùng CSDL; mất khoá thì không mở lại được mật khẩu đã lưu (lưu lại mật khẩu mới là xong).</p></div>
        </div>
    </section>
    <?php endif; ?>

<?php elseif ($tab === 'thiet-bi'): ?>
    <?php if ($pendingDev): ?>
    <section class="panel sec-alert">
        <h3><?= icon('shield', 'ico sm') ?> Máy lạ đang chờ xác nhận</h3>
        <p class="muted">Chỉ bấm Cho phép khi chắc chắn đó là nhân viên của mình (hỏi lại họ đang dùng máy gì, ở đâu).</p>
        <div class="table-wrap"><table class="table lr-table"><thead><tr><th>Tài khoản</th><th>Thiết bị</th><th>IP</th><th>Lúc</th><th></th></tr></thead><tbody>
        <?php foreach ($pendingDev as $d): ?>
            <tr><td><b><?= e($who($d['username'])) ?></b><br><small class="muted"><?= e($d['username']) ?></small></td><td><?= e($d['label']) ?><br><small class="muted" title="<?= e($d['ua']) ?>"><?= e(mb_substr($d['ua'], 0, 70)) ?></small></td>
                <td class="mono"><?= e($d['ip']) ?></td><td><?= e($ago($d['last_seen'])) ?></td>
                <td class="sec-act"><?php if ($admin): ?>
                    <?= $form('thiet-bi', 'thiet-bi', ['id' => $d['id'], 'do' => 'cho-phep']) ?><button class="btn-gold sm" type="submit">Cho phép</button></form>
                    <?= $form('thiet-bi', 'thiet-bi', ['id' => $d['id'], 'do' => 'chan']) ?><button class="btn-ghost sm bad" type="submit">Chặn</button></form>
                <?php else: ?><span class="pill red">Chờ quản trị</span><?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </section>
    <?php endif; ?>
    <section class="panel">
        <h3><?= icon('users', 'ico sm') ?> <?= $admin ? 'Tất cả thiết bị đăng nhập CRM' : 'Thiết bị của bạn' ?></h3>
        <?php if (!$devices): ?><p class="muted">Chưa có thiết bị nào được ghi nhận.</p><?php else: ?>
        <div class="table-wrap"><table class="table lr-table"><thead><tr><?php if ($admin): ?><th>Tài khoản</th><?php endif; ?><th>Thiết bị</th><th>Trạng thái</th><th>IP gần nhất</th><th>Lần cuối</th><th>Lần đầu</th><th></th></tr></thead><tbody>
        <?php foreach ($devices as $d): if ($d['status'] === 'pending') { continue; } $mine = $d['token_hash'] === hash('sha256', (string) ($_COOKIE[Security::COOKIE] ?? '')) && $d['username'] === $me['username']; ?>
            <tr><?php if ($admin): ?><td><b><?= e($who($d['username'])) ?></b></td><?php endif; ?>
                <td><?= e($d['label']) ?><?= $mine ? ' <span class="pill gold">máy này</span>' : '' ?><?= $d['note'] ? '<br><small class="muted">' . e($d['note']) . '</small>' : '' ?></td>
                <td><span class="pill <?= ($st[$d['status']] ?? ['', ''])[1] ?>"><?= e(($st[$d['status']] ?? [(string) $d['status']])[0]) ?></span><?= $d['decided_by'] && $d['decided_by'] !== 'he-thong' ? '<br><small class="muted">bởi ' . e($who($d['decided_by'])) . '</small>' : '' ?></td>
                <td class="mono"><?= e($d['ip']) ?></td><td><?= e($ago($d['last_seen'])) ?></td><td><?= e(date('d/m/Y', strtotime($d['first_seen']))) ?></td>
                <td class="sec-act">
                <?php if ($admin && !$mine): ?>
                    <?php if ($d['status'] === 'trusted'): ?><?= $form('thiet-bi', 'thiet-bi', ['id' => $d['id'], 'do' => 'chan']) ?><button class="btn-ghost sm bad" type="submit">Chặn</button></form>
                    <?php else: ?><?= $form('thiet-bi', 'thiet-bi', ['id' => $d['id'], 'do' => 'cho-phep']) ?><button class="btn-ghost sm" type="submit">Bỏ chặn</button></form><?php endif; ?>
                    <?= $form('thiet-bi', 'thiet-bi', ['id' => $d['id'], 'do' => 'xoa']) ?><button class="btn-ghost sm" type="submit" title="Đăng xuất máy này">Gỡ</button></form>
                <?php elseif (!$admin && !$mine && $d['status'] === 'trusted'): ?>
                    <?= $form('xoa-thiet-bi-cua-toi', 'thiet-bi', ['id' => $d['id']]) ?><button class="btn-ghost sm" type="submit">Đăng xuất máy này</button></form>
                <?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
        <p class="muted">Mất điện thoại hoặc nghỉ việc: bấm <b>Gỡ</b> / <b>Chặn</b> máy đó, nó bị đăng xuất ngay. <?= $guard ? 'Máy mới đăng nhập phải chờ xác nhận.' : 'Người đó còn mật khẩu thì vẫn vào được từ máy khác, nên khi nghỉ việc hãy khoá tài khoản ở <a href="' . e(url('tai-khoan')) . '">Tài khoản & phân quyền</a>.' ?></p>
    </section>

<?php elseif ($tab === 'kho'):
    $edit = $admin && isset($_GET['sua']) ? (Security::vault((int) $_GET['sua'])[0] ?? null) : null;
    $adding = $admin && (isset($_GET['them']) || $edit);
    $reqs = $admin ? Security::accessRequests() : [];
?>
    <?php if ($revealErr): ?><div class="lr-flash bad"><?= e($revealErr) ?></div><?php endif; ?>
    <?php if ($reveal): ?>
    <section class="panel sec-reveal" id="sec-reveal">
        <h3><?= icon('lock', 'ico sm') ?> <?= e($reveal['label']) ?></h3>
        <div class="sec-fields">
            <label><span>Tên đăng nhập</span><span class="sec-copy"><input readonly value="<?= e($reveal['login']) ?>"><button type="button" class="btn-ghost sm" data-copy>Chép</button></span></label>
            <label><span>Mật khẩu</span><span class="sec-copy"><input readonly value="<?= e($reveal['password']) ?>"><button type="button" class="btn-ghost sm" data-copy>Chép</button></span></label>
            <?php if ($reveal['extra'] !== ''): ?><label class="wide"><span>Mã dự phòng / thông tin khôi phục</span><textarea readonly rows="3"><?= e($reveal['extra']) ?></textarea></label><?php endif; ?>
        </div>
        <p class="muted">Tự ẩn sau <b id="sec-left">30</b> giây. Lần xem này đã ghi nhật ký và báo quản trị.</p>
    </section>
    <script>(function () {
        var box = document.getElementById('sec-reveal'), left = document.getElementById('sec-left'), n = 30;
        box.querySelectorAll('[data-copy]').forEach(function (b) { b.addEventListener('click', function () { var i = b.previousElementSibling; i.select(); navigator.clipboard ? navigator.clipboard.writeText(i.value) : document.execCommand('copy'); b.textContent = 'Đã chép'; }); });
        var t = setInterval(function () { n--; left.textContent = n; if (n <= 0) { clearInterval(t); box.innerHTML = '<p class="muted">Đã ẩn mật khẩu.</p>'; } }, 1000);
        if (history.replaceState) { history.replaceState(null, '', location.pathname + '?p=bao-mat&tab=kho'); }
    })();</script>
    <?php endif; ?>

    <?php if ($admin && $reqs && array_filter($reqs, static fn ($r) => $r['status'] === 'cho')): ?>
    <section class="panel sec-alert">
        <h3><?= icon('lock', 'ico sm') ?> Yêu cầu xem mật khẩu chờ duyệt</h3>
        <div class="table-wrap"><table class="table lr-table"><thead><tr><th>Người xin</th><th>Tài khoản</th><th>Lý do</th><th>Lúc</th><th></th></tr></thead><tbody>
        <?php foreach ($reqs as $r): if ($r['status'] !== 'cho') { continue; } ?>
            <tr><td><b><?= e($who($r['username'])) ?></b></td><td><?= e($r['platform']) ?> · <?= e($r['label']) ?></td><td><?= e($r['reason']) ?></td><td><?= e($ago($r['created_at'])) ?></td>
                <td class="sec-act"><?= $form('duyet-xem', 'kho', ['id' => $r['id'], 'do' => 'duyet']) ?><select name="minutes"><option value="15">15 phút</option><option value="60" selected>1 giờ</option><option value="240">4 giờ</option></select> <button class="btn-gold sm" type="submit">Duyệt</button></form>
                    <?= $form('duyet-xem', 'kho', ['id' => $r['id'], 'do' => 'tu-choi']) ?><button class="btn-ghost sm" type="submit">Từ chối</button></form></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
    </section>
    <?php endif; ?>

    <?php if ($adding): $v = $edit ?? []; ?>
    <section class="panel">
        <h3><?= $edit ? 'Sửa tài khoản' : 'Thêm tài khoản vào kho' ?></h3>
        <form method="post" action="<?= e(url('bao-mat-luu')) ?>" class="lr-form sec-form" autocomplete="off">
            <?= csrf_field() ?><input type="hidden" name="op" value="luu-tk"><input type="hidden" name="tab" value="kho"><input type="hidden" name="id" value="<?= (int) ($v['id'] ?? 0) ?>">
            <label><span>Nền tảng *</span><select name="platform"><?php foreach (Security::PLATFORMS as $p): ?><option<?= ($v['platform'] ?? '') === $p ? ' selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?></select></label>
            <label><span>Tên tài khoản / kênh *</span><input name="label" required maxlength="160" value="<?= e($v['label'] ?? '') ?>" placeholder="VD: TikTok @qpcosmetiquevn"></label>
            <label><span>Tên đăng nhập (email / SĐT)</span><input name="login" maxlength="200" value="<?= e($v['login'] ?? '') ?>" autocomplete="off"></label>
            <label><span>Mật khẩu <?= $edit ? '(để trống = giữ nguyên)' : '' ?></span><input type="password" name="password" autocomplete="new-password"></label>
            <label><span>Xác minh 2 bước</span><input name="twofa" maxlength="200" value="<?= e($v['twofa'] ?? '') ?>" placeholder="VD: Ứng dụng xác thực trên máy CEO / Chưa bật"></label>
            <label><span>Người phụ trách (được xin xem)</span><select name="assignee"><option value="">Chỉ quản trị</option><?php foreach ($names as $u => $n): ?><option value="<?= e($u) ?>"<?= ($v['assignee'] ?? '') === $u ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
            <label><span>Ngày đổi mật khẩu gần nhất</span><input type="date" name="pw_changed_at" value="<?= e($v['pw_changed_at'] ?? '') ?>"></label>
            <label><span>Ngày kiểm tra thiết bị trên sàn</span><input type="date" name="checked_at" value="<?= e($v['checked_at'] ?? '') ?>"></label>
            <label><span>Link đăng nhập</span><input name="link" maxlength="300" value="<?= e($v['link'] ?? '') ?>" placeholder="https://seller-vn.tiktok.com"></label>
            <label class="wide"><span>Mã dự phòng / thông tin khôi phục (mã hoá) <?= $edit && !empty($v['has_extra']) ? '(để trống = giữ nguyên)' : '' ?></span><textarea name="extra" rows="2" autocomplete="off"></textarea></label>
            <label class="wide"><span>Ghi chú (không mã hoá, đừng ghi mật khẩu ở đây)</span><textarea name="note" rows="2"><?= e($v['note'] ?? '') ?></textarea></label>
            <div class="wide"><button class="btn-gold" type="submit">Lưu</button> <a class="btn-ghost" href="<?= e(url('bao-mat', ['tab' => 'kho'])) ?>">Huỷ</a></div>
        </form>
    </section>
    <?php endif; ?>

    <section class="panel">
        <div class="sec-row"><h3><?= icon('lock', 'ico sm') ?> <?= $admin ? 'Kho tài khoản sàn & kênh live' : 'Tài khoản được giao cho bạn' ?> <small class="muted">(<?= count($vault) ?>)</small></h3>
            <?php if ($admin && !$adding): ?><a class="btn-gold sm" href="<?= e(url('bao-mat', ['tab' => 'kho', 'them' => 1])) ?>">+ Thêm tài khoản</a><?php endif; ?></div>
        <?php if (!$vault): ?><p class="muted"><?= $admin ? 'Chưa có tài khoản nào. Thêm các tài khoản TikTok Shop, kênh TikTok live, Shopee, Facebook, email quản trị... để quản lý tập trung, đổi mật khẩu định kỳ và biết ai đã xem.' : 'Chưa có tài khoản nào được giao cho bạn.' ?></p><?php else: ?>
        <div class="sec-cards">
        <?php foreach ($vault as $v): $risk = Security::risks($v); $g = $admin ? null : Security::grant((int) $v['id'], $me['username']); ?>
            <article class="sec-card <?= $risk ? 'risky' : '' ?>">
                <header><span class="pill"><?= e($v['platform']) ?></span> <b><?= e($v['label']) ?></b></header>
                <dl>
                    <dt>Đăng nhập</dt><dd><?= e($v['login'] ?: '—') ?></dd>
                    <dt>Mật khẩu</dt><dd><?= $v['has_secret'] ? '••••••••' : '<span class="muted">chưa lưu</span>' ?></dd>
                    <dt>2 bước</dt><dd><?= e($v['twofa'] ?: 'Chưa ghi') ?></dd>
                    <dt>Phụ trách</dt><dd><?= e($who($v['assignee']) ?: 'Chỉ quản trị') ?></dd>
                    <dt>Đổi MK</dt><dd><?= $v['pw_changed_at'] ? e(date('d/m/Y', strtotime($v['pw_changed_at']))) : '—' ?></dd>
                    <dt>Kiểm tra</dt><dd><?= $v['checked_at'] ? e(date('d/m/Y', strtotime($v['checked_at']))) : '—' ?></dd>
                </dl>
                <?php if ($risk): ?><ul class="sec-risk"><?php foreach ($risk as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul><?php endif; ?>
                <?php if ($v['note']): ?><p class="muted"><?= nl2br(e($v['note'])) ?></p><?php endif; ?>
                <footer>
                <?php if ($v['has_secret'] && ($admin || $g)): ?>
                    <form method="post" action="<?= e(url('bao-mat')) ?>" class="sec-open"><?= csrf_field() ?><input type="hidden" name="op" value="xem"><input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                        <input type="password" name="me_password" placeholder="Mật khẩu CRM của bạn" required autocomplete="current-password"><button class="btn-gold sm" type="submit">Xem</button></form>
                    <?php if ($g): ?><small class="muted">Được duyệt đến <?= e(date('H:i', (int) $g['expires_at'])) ?></small><?php endif; ?>
                <?php elseif ($v['has_secret']): ?>
                    <?= $form('xin-xem', 'kho', ['id' => $v['id']]) ?><input name="reason" placeholder="Lý do (VD: lên live ca tối)" maxlength="300"><button class="btn-gold sm" type="submit">Xin quyền xem</button></form>
                <?php endif; ?>
                <?php if ($admin): ?>
                    <a class="btn-ghost sm" href="<?= e(url('bao-mat', ['tab' => 'kho', 'sua' => $v['id']])) ?>">Sửa / đổi MK</a>
                    <?= $form('da-kiem-tra', 'kho', ['id' => $v['id']]) ?><button class="btn-ghost sm" type="submit" title="Đã vào sàn xoá thiết bị lạ hôm nay">Đã kiểm tra hôm nay</button></form>
                    <?= $form('xoa-tk', 'kho', ['id' => $v['id']]) ?><button class="btn-ghost sm bad" type="submit" onclick="return confirm('Gỡ tài khoản này khỏi kho?')">Gỡ</button></form>
                <?php endif; ?>
                <?php if ($v['link']): ?><a class="btn-ghost sm" href="<?= e($v['link']) ?>" target="_blank" rel="noopener noreferrer">Mở trang đăng nhập</a><?php endif; ?>
                </footer>
            </article>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>
    <?php if ($admin && $reqs): ?>
    <section class="panel"><h3>Lịch sử xin quyền xem</h3>
        <div class="table-wrap"><table class="table lr-table"><thead><tr><th>Người xin</th><th>Tài khoản</th><th>Kết quả</th><th>Người duyệt</th><th>Lúc</th></tr></thead><tbody>
        <?php foreach ($reqs as $r): if ($r['status'] === 'cho') { continue; } ?>
            <tr><td><?= e($who($r['username'])) ?></td><td><?= e($r['label']) ?></td><td><?= $r['status'] === 'duyet' ? 'Duyệt đến ' . e(date('H:i d/m', (int) $r['expires_at'])) : 'Từ chối' ?></td><td><?= e($who($r['decided_by'])) ?></td><td><?= e($ago($r['created_at'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div></section>
    <?php endif; ?>

<?php else: // canh-bao
    $f = ['kind' => (string) ($_GET['kind'] ?? ''), 'st' => (string) ($_GET['st'] ?? ''), 'level' => (string) ($_GET['level'] ?? ''), 'q' => trim((string) ($_GET['q'] ?? ''))];
    $pg = max(1, (int) ($_GET['trang'] ?? 1));
    [$rows, $total] = $admin ? Security::events($f, $pg) : [[], 0];
    $pages = (int) ceil($total / 30);
    $lv = ['cao' => ['Nghiêm trọng', 'red'], 'vua' => ['Chú ý', 'gold'], 'thap' => ['Thông tin', '']];
?>
    <?php if (!$admin): ?><section class="panel"><p class="muted">Chỉ quản trị xem được danh sách cảnh báo. Thấy dấu hiệu lạ (tài khoản sàn bị đăng xuất, có thông báo đăng nhập mới, kênh tự live...) hãy báo quản trị ngay.</p></section><?php else: ?>
    <section class="panel">
        <h3><?= icon('bell', 'ico sm') ?> Ghi cảnh báo nhận từ sàn</h3>
        <p class="muted">Có email / thông báo "đăng nhập mới", "đổi mật khẩu", kênh tự live... từ TikTok, Shopee: ghi lại ở đây để cả ban quản trị nhận cảnh báo và theo dõi đến khi xử lý xong.</p>
        <form method="post" action="<?= e(url('bao-mat-luu')) ?>" class="lr-form sec-form"><?= csrf_field() ?><input type="hidden" name="op" value="ghi-canh-bao"><input type="hidden" name="tab" value="canh-bao">
            <label><span>Nền tảng</span><select name="platform"><?php foreach (Security::PLATFORMS as $p): ?><option><?= e($p) ?></option><?php endforeach; ?></select></label>
            <label><span>Nội dung *</span><input name="title" required maxlength="250" placeholder="VD: @qpcosmetiquevn: đăng nhập mới từ iPhone 15 Pro Max, TP.HCM"></label>
            <label class="wide"><span>Chi tiết</span><textarea name="detail" rows="2"></textarea></label>
            <div class="wide"><button class="btn-gold sm" type="submit">Ghi và báo quản trị</button></div>
        </form>
    </section>
    <section class="panel">
        <form class="sec-filter" method="get" action="/"><input type="hidden" name="p" value="bao-mat"><input type="hidden" name="tab" value="canh-bao">
            <input name="q" value="<?= e($f['q']) ?>" placeholder="Tìm nội dung, tài khoản">
            <select name="kind"><option value="">Mọi loại</option><?php foreach (Security::KINDS as $k => $l): ?><option value="<?= e($k) ?>"<?= $f['kind'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
            <select name="level"><option value="">Mọi mức</option><?php foreach ($lv as $k => [$l]): ?><option value="<?= e($k) ?>"<?= $f['level'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
            <select name="st"><option value="">Tất cả</option><option value="mo"<?= $f['st'] === 'mo' ? ' selected' : '' ?>>Chưa xử lý</option><option value="xong"<?= $f['st'] === 'xong' ? ' selected' : '' ?>>Đã xử lý</option></select>
            <button class="btn-ghost sm" type="submit">Lọc</button> <a class="btn-ghost sm" href="<?= e(url('nhat-ky', ['e' => 'vault'])) ?>">Nhật ký thao tác</a></form>
        <?php if (!$rows): ?><p class="muted">Không có cảnh báo nào khớp bộ lọc.</p><?php else: ?>
        <div class="table-wrap"><table class="table lr-table"><thead><tr><th>Lúc</th><th>Mức</th><th>Loại</th><th>Nội dung</th><th>Tài khoản</th><th>Xử lý</th></tr></thead><tbody>
        <?php foreach ($rows as $r): ?>
            <tr class="<?= !$r['resolved_at'] && $r['level'] === 'cao' ? 'sec-hot' : '' ?>"><td><?= e(date('H:i d/m', strtotime($r['created_at']))) ?></td><td><span class="pill <?= $lv[$r['level']][1] ?? '' ?>"><?= e($lv[$r['level']][0] ?? $r['level']) ?></span></td>
                <td><?= e(Security::KINDS[$r['kind']] ?? $r['kind']) ?></td><td><?= e($r['title']) ?><?= $r['ip'] ? '<br><small class="muted">IP ' . e($r['ip']) . '</small>' : '' ?></td><td><?= e($who($r['username'])) ?></td>
                <td><?php if ($r['resolved_at']): ?><span class="ok">✓ <?= e($who($r['resolved_by'])) ?></span><?= $r['resolved_note'] ? '<br><small class="muted">' . e($r['resolved_note']) . '</small>' : '' ?>
                <?php elseif ($r['level'] !== 'thap'): ?><?= $form('xu-ly', 'canh-bao', ['id' => $r['id']]) ?><input name="note" placeholder="Đã làm gì" maxlength="300"><button class="btn-ghost sm" type="submit">Đã xử lý</button></form><?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php if ($pages > 1): ?><nav class="rec-pager"><?php for ($i = 1; $i <= $pages; $i++): if ($i === 1 || $i === $pages || abs($i - $pg) <= 2): ?><a class="<?= $i === $pg ? 'on' : '' ?>" href="<?= e(url('bao-mat', ['tab' => 'canh-bao', 'trang' => $i] + array_filter($f))) ?>"><?= $i ?></a><?php elseif (abs($i - $pg) === 3): ?><span>…</span><?php endif; endfor; ?></nav><?php endif; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>
<?php endif; ?>
</div>

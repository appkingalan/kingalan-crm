<?php
/** @var array $user @var array $info */
// Chat nội bộ thật: phòng toàn công ty, phòng ban, nhóm, nhắn riêng. Tin nhắn lưu MySQL, tự cập nhật vài giây một lần.
if (!Records::ready()) {
    echo view('records/denied', ['msg' => 'Chat cần kết nối cơ sở dữ liệu (DB_* trong .env).']);
    return;
}
if (!empty($_GET['dm']) && is_string($_GET['dm']) && isset(Users::names()[$_GET['dm']]) && $_GET['dm'] !== $user['username']) {
    redirect(url('chat', ['room' => Chat::dm($_GET['dm'])]));
}
$rooms = Chat::rooms();
$cur = null;
foreach ($rooms as $r) {
    if ((int) $r['id'] === (int) ($_GET['room'] ?? 0)) { $cur = $r; }
}
$cur ??= $rooms[0] ?? null;
$members = $cur ? Chat::members($cur) : [];
$online = static fn ($u) => $u['last_seen'] && strtotime($u['last_seen']) > time() - 600;
$kindIco = ['all' => 'megaphone', 'dept' => 'users', 'group' => 'chat', 'dm' => 'user'];
$kindTab = ['all' => 'dept', 'dept' => 'dept', 'group' => 'group', 'dm' => 'dm'];
$notifs = Notify::latest(5);
$depts = Records::options('departments');
$myMeets = Meet::mine($user['username']);
?>
<div class="dash chat3" data-live-chat="<?= (int) ($cur['id'] ?? 0) ?>" data-api="<?= e(url('chat-api')) ?>">
    <aside class="panel chat-col">
        <?= ph('chat', 'Trò chuyện nội bộ', '<button class="icon-btn" type="button" data-toggle-new title="Tạo nhóm mới">' . icon('plus', 'ico sm') . '</button>') ?>
        <form class="chat-new" data-new-group hidden>
            <input type="text" name="name" placeholder="Tên nhóm (VD: Dự án Tết 2027)" required class="rec-search" style="max-width:none">
            <div class="members-pick">
                <?php foreach (Users::all(true) as $u): if ($u['username'] === $user['username']) { continue; } ?>
                    <label class="rec-check"><input type="checkbox" name="members[]" value="<?= e($u['username']) ?>"> <?= e($u['name']) ?> <small class="muted"><?= e($u['role']) ?></small></label>
                <?php endforeach; ?>
            </div>
            <button class="btn-gold sm" type="submit"><?= icon('check', 'ico sm') ?> Tạo nhóm</button>
        </form>
        <div class="chat-search"><?= icon('search', 'ico sm') ?><input type="search" placeholder="Tìm kiếm cuộc trò chuyện..." data-live-filter></div>
        <nav class="tabs chat-tabs" data-live-tabs><button class="on" type="button" data-k="">Tất cả</button><button type="button" data-k="dept">Phòng ban</button><button type="button" data-k="dm">Cá nhân</button><button type="button" data-k="group">Nhóm</button></nav>
        <div class="room-list" data-room-list>
            <?php foreach ($rooms as $r): ?>
                <a class="room<?= $cur && (int) $r['id'] === (int) $cur['id'] ? ' on' : '' ?>" href="<?= e(url('chat', ['room' => $r['id']])) ?>" data-room-id="<?= (int) $r['id'] ?>" data-k="<?= e($kindTab[$r['kind']] ?? 'group') ?>" data-name="<?= e(mb_strtolower($r['title'])) ?>">
                    <span class="room-ico"><?= icon($kindIco[$r['kind']] ?? 'chat') ?></span>
                    <span class="room-meta"><strong><?= e($r['title']) ?></strong><small data-last><?= e($r['last_body'] ? $r['last_name'] . ': ' . mb_strimwidth($r['last_body'], 0, 60, '…') : ($r['topic'] ?? '')) ?></small></span>
                    <span class="room-time"><small><?= $r['last_at'] ? e(Notify::ago($r['last_at'])) : '' ?></small><b data-unread<?= (int) $r['unread'] ? '' : ' hidden' ?>><?= (int) $r['unread'] ?></b></span>
                </a>
            <?php endforeach; ?>
        </div>
    </aside>

    <section class="panel chat-center">
        <?php if ($cur): ?>
            <header class="chat-head">
                <span class="room-ico lg"><?= icon($kindIco[$cur['kind']] ?? 'chat') ?></span>
                <div><strong><?= e($cur['title']) ?></strong><small><?= count($members) ?> thành viên<?= $cur['topic'] ? ' | ' . e($cur['topic']) : '' ?></small></div>
                <span class="spacer"></span>
                <form class="call-btns" method="post" action="<?= e(url('hop-tao')) ?>" target="_blank">
                    <?= csrf_field() ?><input type="hidden" name="room" value="<?= (int) $cur['id'] ?>">
                    <button class="icon-btn" type="submit" name="mode" value="audio" title="Gọi thoại" aria-label="Gọi thoại"><?= icon('phone') ?></button>
                    <button class="icon-btn" type="submit" name="mode" value="video" title="Gọi video / họp nhóm" aria-label="Gọi video / họp nhóm"><?= icon('video') ?></button>
                </form>
                <a class="icon-btn" href="<?= e(url('ql', ['e' => 'events', 'new' => 1, 'title' => 'Họp: ' . $cur['title'], 'back' => url('chat', ['room' => $cur['id']])])) ?>" title="Tạo lịch họp"><?= icon('calendar') ?></a>
                <a class="icon-btn" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1, 'back' => url('chat', ['room' => $cur['id']])])) ?>" title="Giao việc"><?= icon('assign') ?></a>
            </header>
            <a class="meet-bar" data-meet-bar target="_blank" href="#" hidden><i></i><span data-meet-text></span><b>Vào họp</b></a>
            <img class="chat-banner" src="<?= e(asset('img/art/chat-mkt.jpg')) ?>" alt="">
            <div class="chat-messages" data-msgs aria-live="polite"><div class="chat-empty" data-loading>Đang tải tin nhắn…</div></div>
            <form class="chat-input" data-send>
                <label class="icon-btn" title="Đính kèm tệp" style="cursor:pointer"><?= icon('paperclip') ?><input type="file" name="file" hidden data-file></label>
                <input type="text" name="body" placeholder="Nhập tin nhắn đến <?= e($cur['title']) ?>..." autocomplete="off" maxlength="4000">
                <button class="btn-gold icon-only" type="submit" aria-label="Gửi"><?= icon('send') ?></button>
            </form>
            <div class="chat-tools">
                <small class="muted" data-file-name></small>
                <button class="pill gold" type="button" data-ai-ask="Tóm tắt cuộc trò chuyện <?= e($cur['title']) ?> hôm nay"><?= icon('sparkles', 'ico xs') ?> KA AI</button>
            </div>
        <?php else: ?>
            <div class="chat-empty">Chưa có cuộc trò chuyện nào.</div>
        <?php endif; ?>
    </section>

    <div class="chat-col">
        <section class="panel meet-panel">
            <?= ph('video', 'Họp với đối tác') ?>
            <form class="meet-new" method="post" action="<?= e(url('hop-tao')) ?>">
                <?= csrf_field() ?><input type="hidden" name="kind" value="link">
                <input type="text" name="title" maxlength="150" placeholder="Tên cuộc họp (VD: Họp nhà máy bao bì)" required class="rec-search">
                <label><small>Giờ hẹn (bỏ trống nếu họp ngay)</small><input type="datetime-local" name="start_at" class="rec-search"></label>
                <button class="btn-gold sm" type="submit"><?= icon('link', 'ico sm') ?> Tạo link mời</button>
            </form>
            <ul class="list meet-list">
                <?php foreach ($myMeets as $mm): $isNew = ($_GET['link'] ?? '') === $mm['token']; ?>
                    <li class="<?= $isNew ? 'new' : '' ?>">
                        <span class="t"><b><?= e($mm['title']) ?></b><br><small class="muted"><?= (int) $mm['start_at'] ? 'Hẹn ' . e(date('H:i d/m', (int) $mm['start_at'])) : 'Họp ngay' ?> · link dùng tới <?= e(date('d/m', Meet::expires($mm))) ?><?= $mm['n'] ? ' · <b class="gold">' . (int) $mm['n'] . ' người đang họp</b>' : '' ?></small></span>
                        <span class="meet-acts"><button class="btn-ghost sm" type="button" data-copy-link="<?= e(Meet::link($mm)) ?>"><?= icon('link', 'ico xs') ?> Chép link</button>
                        <a class="btn-gold sm" target="_blank" href="<?= e(url('hop', ['t' => $mm['token'], 'vao' => 1])) ?>">Vào họp</a></span>
                    </li>
                <?php endforeach; ?>
                <?php if (!$myMeets): ?><li class="muted">Gửi link cho đối tác qua Zalo. Đối tác bấm link là vào họp, không cần tài khoản và không xem được gì khác trong CRM.</li><?php endif; ?>
            </ul>
        </section>
        <section class="panel">
            <?= ph('bell', 'Thông báo của bạn', more_link('thong-bao')) ?>
            <ul class="list">
                <?php $seenN = []; foreach ($notifs as $n) { $k = md5((string) $n['body']); if (isset($seenN[$k])) { $seenN[$k]['dup']++; continue; } $seenN[$k] = $n + ['dup' => 0]; } ?>
                <?php foreach ($seenN as $n): ?>
                    <li><?= icon($n['icon'] ?: 'bell') ?><a class="t" href="<?= e(url('thong-bao-mo', ['id' => $n['id']])) ?>"><span class="clamp3"><?= e($n['body']) ?></span><?= $n['dup'] ? ' <small class="pill">×' . ($n['dup'] + 1) . '</small>' : '' ?><br><small class="muted"><?= e(Notify::ago($n['created_at'])) ?></small></a><?= $n['read_at'] ? '' : '<span class="pill red">Mới</span>' ?></li>
                <?php endforeach; ?>
                <?php if (!$notifs): ?><li class="muted">Chưa có thông báo.</li><?php endif; ?>
            </ul>
        </section>
        <section class="panel">
            <?= ph('users', 'Thành viên', '', '(' . count($members) . ')') ?>
            <ul class="list members">
                <?php foreach (array_slice($members, 0, 30) as $m): ?>
                    <li><?= Avatar::html($m['username'], mb_strtoupper(mb_substr(preg_replace('/.*\s/u', '', $m['name']), 0, 1)), 'avatar sm') ?>
                        <span class="t"><b><?= e($m['name']) ?></b><br><small class="st <?= $online($m) ? 'ok' : 'warn' ?>"><?= $online($m) ? 'Đang trực tuyến' : ($m['last_seen'] ? 'Truy cập ' . e(Notify::ago($m['last_seen'])) : 'Chưa đăng nhập') ?></small></span>
                        <?php if ($m['username'] !== $user['username']): ?><a class="icon-btn" title="Nhắn riêng" href="<?= e(url('chat', ['dm' => $m['username']])) ?>"><?= icon('chat', 'ico sm') ?></a><?php else: ?><span class="pill gold">Bạn</span><?php endif; ?></li>
                <?php endforeach; ?>
                <?php if (count($members) <= 1): ?><li class="muted">Thêm tài khoản nhân viên để cùng trò chuyện<?= Perm::isAdmin() ? ': <a class="gold" href="' . e(url('tai-khoan', ['new' => 1])) . '">Thêm tài khoản</a>' : '' ?>.</li><?php endif; ?>
            </ul>
            <a class="more" href="<?= e(url('danh-ba')) ?>" style="justify-content:center;display:flex;margin-top:8px">Danh bạ công ty <?= icon('arrow-right', 'ico xs') ?></a>
        </section>
    </div>
</div>
<script src="<?= e(asset('js/chat.js')) ?>" defer></script>

<?php
/** @var array $user @var array $info */
// Chat nội bộ kiểu Zalo. Trang này chỉ dựng khung; danh sách, tin nhắn, bảng thông tin do public/assets/js/chat.js vẽ từ chat-api (app/Chat.php).
if (!Records::ready()) {
    echo view('records/denied', ['msg' => 'Chat cần kết nối cơ sở dữ liệu (DB_* trong .env).']);
    return;
}
$frame = isset($_GET['khung']); // cửa sổ chat nhỏ ở góc màn hình (chat-dock.js), xem views/chat-frame.php
if (!empty($_GET['dm']) && is_string($_GET['dm']) && isset(Users::names()[$_GET['dm']]) && $_GET['dm'] !== $user['username']) {
    redirect(url('chat', ['room' => Chat::dm($_GET['dm'])] + ($frame ? ['khung' => 1] + (isset($_GET['go']) ? ['go' => 1] : []) : [])));
}
$rooms = Chat::rooms();
$ids = array_map(static fn ($r) => (int) $r['id'], $rooms);
$want = (int) ($_GET['room'] ?? 0);
$cur = in_array($want, $ids, true) ? $want : ($frame ? 0 : ($ids[0] ?? 0));
if ($frame && !$cur) {
    return; // không còn trong cuộc trò chuyện này: khung ngoài tự đóng
}
$depts = array_column(Records::query('SELECT id, name FROM ka_departments'), 'name', 'id');
$people = [];
foreach (Users::all() as $u) {
    $people[$u['username']] = ['name' => $u['name'], 'role' => (string) $u['role'], 'dept' => $depts[$u['department_id']] ?? '', 'img' => Avatar::url($u['username']), 'on' => (bool) $u['active']];
}
$boot = ['me' => $user['username'], 'people' => $people, 'emojis' => Chat::EMOJIS, 'max' => Chat::maxUpload(), 'recall' => Chat::RECALL_HOURS, 'asked' => $want === $cur && $want > 0,
    'admin' => Perm::isAdmin(), 'manager' => Perm::isManager(), 'tasks' => Perm::can('tasks'), 'frame' => $frame, 'go' => isset($_GET['go'])];
$myMeets = Meet::mine($user['username']);
$linkNew = is_string($_GET['link'] ?? null) ? $_GET['link'] : '';
$ib = static fn (string $ico, string $label, string $attr, string $cls = '') => '<button class="zl-ib ' . $cls . '" type="button" ' . $attr . ' title="' . e($label) . '" aria-label="' . e($label) . '">' . icon($ico) . '</button>';
?>
<div class="zl" data-live-chat="<?= $cur ?>" data-api="<?= e(url('chat-api')) ?>">
    <aside class="zl-left">
        <div class="zl-top">
            <label class="zl-search"><?= icon('search', 'ico sm') ?><input type="search" placeholder="Tìm người, nhóm, tin nhắn" data-find autocomplete="off"></label>
            <?= $ib('user-plus', 'Tạo nhóm', 'data-new-group') ?>
            <?= $ib('video', 'Họp với đối tác', 'data-open-meet') ?>
        </div>
        <nav class="zl-tabs" data-tabs>
            <button type="button" class="on" data-tab="chat"><?= icon('chat', 'ico sm') ?> Tin nhắn <b data-total hidden></b></button>
            <button type="button" data-tab="people"><?= icon('contacts', 'ico sm') ?> Danh bạ</button>
        </nav>
        <div class="zl-online" data-online hidden></div>
        <nav class="zl-chips" data-chips>
            <button type="button" class="on" data-k="">Tất cả</button><button type="button" data-k="unread">Chưa đọc</button><button type="button" data-k="dm">Cá nhân</button><button type="button" data-k="group">Nhóm</button><button type="button" data-k="dept">Phòng ban</button>
        </nav>
        <div class="zl-list" data-list><p class="zl-none">Đang tải…</p></div>
    </aside>

    <section class="zl-mid" data-mid>
        <header class="zl-head">
            <?= $ib('arrow-left', 'Về danh sách', 'data-back', 'zl-back') ?>
            <button type="button" class="zl-who" data-info-open><span data-h-ava></span><span class="t"><strong data-h-title></strong><small data-h-sub></small></span></button>
            <?= $ib('search', 'Tìm trong cuộc trò chuyện', 'data-find-in', 'zl-wide') ?>
            <form class="zl-calls" method="post" action="<?= e(url('hop-tao')) ?>" target="_blank">
                <?= csrf_field() ?><input type="hidden" name="room" value="<?= $cur ?>" data-call-room>
                <button class="zl-ib" type="submit" name="mode" value="audio" title="Gọi thoại" aria-label="Gọi thoại"><?= icon('phone') ?></button>
                <button class="zl-ib" type="submit" name="mode" value="video" title="Gọi video / họp nhóm" aria-label="Gọi video / họp nhóm"><?= icon('video') ?></button>
            </form>
            <?= $ib('menu', 'Thông tin hội thoại', 'data-info-toggle', 'zl-info-btn') ?>
            <?php if ($frame): ?>
                <a class="zl-ib" href="<?= e(url('chat', ['room' => $cur])) ?>" title="Mở trang chat lớn" aria-label="Mở trang chat lớn"><?= icon('maximize') ?></a>
                <button class="zl-ib" type="button" data-frame="min" title="Thu nhỏ" aria-label="Thu nhỏ"><span aria-hidden="true">–</span></button>
                <button class="zl-ib" type="button" data-frame="close" title="Đóng" aria-label="Đóng"><?= icon('x') ?></button>
            <?php endif; ?>
        </header>
        <a class="meet-bar" data-meet-bar target="_blank" href="#" hidden><i></i><span data-meet-text></span><b>Vào họp</b></a>
        <div class="zl-pin" data-pin hidden><?= icon('pushpin', 'ico sm') ?><button type="button" class="t" data-pin-go><b></b><span></span></button><?= $ib('x', 'Bỏ ghim', 'data-pin-off') ?></div>
        <div class="zl-msgs" data-msgs aria-live="polite"></div>
        <button type="button" class="zl-down" data-down hidden aria-label="Xuống tin mới nhất"><?= icon('chevron-down') ?><b hidden></b></button>
        <div class="zl-typing" data-typing hidden></div>
        <div class="zl-quote" data-quote hidden><span class="t"><b></b><small></small></span><?= $ib('x', 'Bỏ trả lời', 'data-quote-off') ?></div>
        <div class="zl-atts" data-atts hidden></div>
        <div class="zl-mention" data-mention hidden></div>
        <form class="zl-input" data-send>
            <label class="zl-ib" title="Gửi ảnh, video"><?= icon('image') ?><input type="file" accept="image/*,video/*" multiple hidden data-pick></label>
            <label class="zl-ib" title="Gửi tệp"><?= icon('paperclip') ?><input type="file" multiple hidden data-pick></label>
            <textarea name="body" rows="1" maxlength="4000" placeholder="Nhập tin nhắn" autocomplete="off" aria-label="Nhập tin nhắn"></textarea>
            <button class="zl-ib zl-emo-btn" type="button" data-emo title="Biểu tượng cảm xúc" aria-label="Biểu tượng cảm xúc">😊</button>
            <?= $ib('mic', 'Ghi âm', 'data-voice') ?>
            <button class="zl-ib zl-like" type="submit" data-go title="Gửi" aria-label="Gửi"><span class="s"><?= icon('send') ?></span><span class="l">👍</span></button>
        </form>
        <div class="zl-rec" data-rec hidden><?= $ib('trash', 'Huỷ ghi âm', 'data-rec-x') ?><i></i><span data-rec-t>0:00</span><em>Đang ghi âm…</em><button type="button" class="btn-gold sm" data-rec-ok><?= icon('send', 'ico sm') ?> Gửi</button></div>
        <div class="zl-drop" data-drop hidden>Thả ảnh hoặc tệp vào đây để gửi</div>
    </section>

    <aside class="zl-right" data-info hidden></aside>

    <dialog class="zl-dlg" data-dlg></dialog>
    <dialog class="zl-dlg" data-meet-dlg<?= $linkNew !== '' ? ' data-auto' : '' ?>>
        <header><strong>Họp với đối tác</strong><button class="zl-ib" type="button" data-close aria-label="Đóng"><?= icon('x') ?></button></header>
        <form class="meet-new" method="post" action="<?= e(url('hop-tao')) ?>">
            <?= csrf_field() ?><input type="hidden" name="kind" value="link">
            <input type="text" name="title" maxlength="150" placeholder="Tên cuộc họp (VD: Họp nhà máy bao bì)" required class="rec-search">
            <label><small>Giờ hẹn (bỏ trống nếu họp ngay)</small><input type="datetime-local" name="start_at" class="rec-search"></label>
            <button class="btn-gold sm" type="submit"><?= icon('link', 'ico sm') ?> Tạo link mời</button>
        </form>
        <ul class="list meet-list">
            <?php foreach ($myMeets as $mm): $isNew = $linkNew === $mm['token']; ?>
                <li class="<?= $isNew ? 'new' : '' ?>">
                    <span class="t"><b><?= e($mm['title']) ?></b><br><small class="muted"><?= (int) $mm['start_at'] ? 'Hẹn ' . e(date('H:i d/m', (int) $mm['start_at'])) : 'Họp ngay' ?> · link dùng tới <?= e(date('d/m', Meet::expires($mm))) ?><?= $mm['n'] ? ' · <b class="gold">' . (int) $mm['n'] . ' người đang họp</b>' : '' ?></small></span>
                    <span class="meet-acts"><button class="btn-ghost sm" type="button" data-copy-link="<?= e(Meet::link($mm)) ?>"><?= icon('link', 'ico xs') ?> Chép link</button>
                    <a class="btn-gold sm" target="_blank" href="<?= e(url('hop', ['t' => $mm['token'], 'vao' => 1])) ?>">Vào họp</a></span>
                </li>
            <?php endforeach; ?>
            <?php if (!$myMeets): ?><li class="muted">Gửi link cho đối tác qua Zalo. Đối tác bấm link là vào họp, không cần tài khoản và không xem được gì khác trong CRM.</li><?php endif; ?>
        </ul>
    </dialog>
    <template data-icons><?php foreach (['chat', 'more', 'x', 'search', 'users', 'megaphone', 'user-plus', 'edit', 'pushpin', 'bell', 'volume-x', 'logout', 'file', 'download', 'link', 'image', 'calendar', 'assign', 'arrow-left', 'arrow-right', 'send', 'trash', 'check', 'phone', 'crown', 'refresh', 'chevron-right', 'paperclip', 'mic', 'sparkles', 'eye', 'camera', 'contacts'] as $i): ?><span data-i="<?= $i ?>"><?= icon($i) ?></span><?php endforeach; ?></template>
</div>
<script type="application/json" id="chat-boot"><?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= e(asset('js/chat.js')) ?>" defer></script>

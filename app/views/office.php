<?php
/** @var array $nav @var array $user */
// Lịch hôm nay lấy từ CSDL (bảng lịch làm việc); null = chưa có CSDL / không có quyền xem.
$today = null;
if (class_exists('Records') && Records::ready() && (!class_exists('Perm') || Perm::can('cong-viec'))) {
    try {
        $today = Records::rows('events', ['where' => 't.start_at >= CURDATE() AND t.start_at < CURDATE() + INTERVAL 1 DAY', 'order' => 'start_at ASC', 'limit' => 3]);
    } catch (Throwable $ex) {
        $today = null;
    }
}
$rooms = array_map(static fn (array $r): array => $r + ['url' => url($r['page'], $r['q'] ?? []), 'iconSvg' => icon($r['icon'], 'ico sm'), 'allowed' => Perm::canLink($r['page'], $r['q'] ?? [])], $nav['rooms']);
$ceremony = Office::nextCeremony();
// Mặc định: khuôn viên vẽ vector (nét ở mọi độ phân giải, phủ kín khung). ?view=anh: bản dùng ảnh thiết kế gốc.
$artMode = ($_GET['view'] ?? '') === 'anh';
?>
<section class="office" id="office" data-user="<?= e($user['name']) ?>">
    <div class="office-stage" id="office-stage">
        <?php if ($artMode): ?>
        <div class="art-world" id="art-world">
            <picture>
                <source type="image/webp" srcset="<?= e(asset('img/art/trung-tam-2x.webp')) ?>">
                <img src="<?= e(asset('img/art/trung-tam-2x.jpg')) ?>" width="1415" height="871" alt="Trung tâm điều hành KINGALAN" draggable="false">
            </picture>
            <div class="art-hot" id="art-hot"></div>
            <svg id="office-scene" class="art-svg" viewBox="0 0 1415 871" role="img" aria-label="Nhân sự trong Trung tâm điều hành"></svg>
            <div class="art-live" id="art-live"></div>
        </div>
        <?php else: ?>
        <svg id="office-scene" class="office-scene" role="img" aria-label="Trung tâm điều hành KINGALAN – khuôn viên 3D"></svg>
        <?php endif; ?>
        <?php $ticker = Office::ticker(class_exists('Perm') ? Perm::me() : $user); if ($ticker): ?>
        <div class="sky-ticker" id="sky-ticker" aria-live="polite">
            <?php foreach ($ticker as $i => $t): $tag = !empty($t['url']) ? 'a' : 'div'; ?>
            <<?= $tag ?> class="sky-item k-<?= e($t['kind']) ?><?= $i === 0 ? ' on' : '' ?>"<?= $tag === 'a' ? ' href="' . e($t['url']) . '"' : '' ?>>
                <span class="sky-ico" aria-hidden="true"><?= e($t['icon']) ?></span><span class="sky-txt"><?= e($t['text']) ?></span>
            </<?= $tag ?>>
            <?php endforeach; ?>
            <?php if (count($ticker) > 1): ?><div class="sky-dots" aria-hidden="true"><?php foreach ($ticker as $i => $t): ?><i<?= $i === 0 ? ' class="on"' : '' ?>></i><?php endforeach; ?></div><?php endif; ?>
        </div>
        <script>
        (() => { // bảng thông báo chữ vàng: đổi nội dung mỗi 5 giây
            const box = document.getElementById('sky-ticker');
            const items = [...box.querySelectorAll('.sky-item')], dots = [...box.querySelectorAll('.sky-dots i')];
            if (items.length < 2) return;
            let k = 0, hold = false;
            box.addEventListener('mouseenter', () => { hold = true; });
            box.addEventListener('mouseleave', () => { hold = false; });
            setInterval(() => {
                if (hold || document.hidden) return;
                items[k].classList.remove('on'); if (dots[k]) dots[k].classList.remove('on');
                k = (k + 1) % items.length;
                items[k].classList.add('on'); if (dots[k]) dots[k].classList.add('on');
            }, 5000);
        })();
        </script>
        <?php endif; ?>
        <div class="office-labels" id="office-labels"></div>
        <div class="office-loading" id="office-loading">Đang dựng Trung tâm điều hành...</div>
    </div>

    <!-- Lịch làm việc hôm nay -->
    <div class="widget schedule" id="schedule-widget">
        <header>
            <?= icon('calendar', 'ico sm gold') ?>
            <strong>Lịch làm việc hôm nay</strong>
            <button class="icon-btn xs" type="button" data-close="#schedule-widget" aria-label="Ẩn lịch"><?= icon('x', 'ico sm') ?></button>
        </header>
        <?php $onAir = []; try { if (Perm::canPage('phong-live')) { $lh = LiveRoom::hosts(); foreach (LiveRoom::active() as $lr) { $onAir[] = [$lh[(int) $lr['host_id']]['name'] ?? '?', (int) $lr['started_at']]; } } } catch (Throwable) { $onAir = []; } ?>
        <?php foreach ($onAir as [$an, $at]): ?>
            <a class="onair" href="<?= e(url('phong-live')) ?>"><i></i><b>LIVE</b> <?= e($an) ?> · từ <?= e(date('H:i', $at)) ?></a>
        <?php endforeach; ?>
        <?php if ($today === null): ?>
            <p class="empty">Chưa kết nối cơ sở dữ liệu lịch.</p>
        <?php elseif (!$today): ?>
            <p class="empty">Hôm nay chưa có lịch. <a href="<?= e(url('ql', ['e' => 'events', 'new' => 1])) ?>">Thêm lịch</a></p>
        <?php else: ?>
        <ul>
            <?php foreach ($today as $i => $ev): $t = strtotime((string) $ev['start_at']); ?>
            <li<?= $i === 0 ? ' class="now"' : '' ?>><time><?= e(date('H:i', $t)) ?></time><span><?= e($ev['title']) ?></span></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <a class="more" href="<?= e(url('lich-lam-viec')) ?>">Xem chi tiết <?= icon('arrow-right', 'ico sm') ?></a>
    </div>
    <button class="widget-reopen" type="button" id="schedule-reopen" hidden><?= icon('calendar', 'ico sm') ?> Lịch hôm nay</button>

    <!-- Hướng dẫn thao tác -->
    <div class="widget hint" id="office-hint">
        <p><?= icon('mouse', 'ico sm gold') ?><b>Di chuyển:</b> Nhấp vào sân / phòng để nhân vật của bạn đi tới</p>
        <p><?= icon('hand', 'ico sm gold') ?><b>Tương tác:</b> Nhấp vào nhân viên hoặc nhãn phòng ban</p>
    </div>

    <!-- Lễ chào cờ + điểm danh: Quốc ca (Tiến quân ca, bản nhạc không lời) -->
    <button class="flag-btn" type="button" id="flag-btn"><?= icon('flag', 'ico sm') ?><span>Bắt đầu chào cờ</span></button>
    <div class="ceremony" id="ceremony" hidden>
        <header>
            <span class="cer-ico"><?= icon('flag') ?></span>
            <div><strong>Lễ chào cờ · điểm danh</strong><small data-cer-phase>Tập trung tại sân chào cờ</small></div>
            <button type="button" class="icon-btn cer-mute" data-cer-mute aria-label="Tắt / bật tiếng Quốc ca" title="Tắt / bật tiếng Quốc ca"><?= icon('volume', 'ico sm') ?></button>
            <span class="cer-time" data-cer-time>30</span>
        </header>
        <audio data-cer-anthem preload="none" src="<?= e(asset('audio/quoc-ca.mp3')) ?>"></audio>
        <div class="cer-bar"><i data-cer-bar></i></div>
        <p class="cer-me" data-cer-me></p>
        <ul class="cer-list" data-cer-list></ul>
        <footer>
            <span data-cer-sum></span>
            <button type="button" class="btn-ghost sm cer-stop" data-cer-stop>Kết thúc chào cờ</button>
        </footer>
    </div>

    <!-- Điều khiển góc nhìn -->
    <div class="view-controls">
        <button type="button" class="icon-btn" data-zoom="in" aria-label="Phóng to"><?= icon('plus') ?></button>
        <button type="button" class="icon-btn" data-zoom="out" aria-label="Thu nhỏ"><?= icon('minus') ?></button>
        <button type="button" class="icon-btn" data-zoom="reset" aria-label="Về góc nhìn ban đầu"><?= icon('target') ?></button>
    </div>

    <!-- Bảng thông tin phòng (mở khi nhấp vào phòng) -->
    <aside class="room-panel" id="room-panel" aria-hidden="true">
        <button class="icon-btn xs close" type="button" data-close-room aria-label="Đóng"><?= icon('x', 'ico sm') ?></button>
        <div class="room-panel-head">
            <span class="room-ico" data-room-icon></span>
            <div><h3 data-room-name></h3><small data-room-people></small></div>
        </div>
        <p data-room-desc></p>
        <div class="room-avatars" data-room-avatars></div>
        <div class="room-actions">
            <a class="btn-gold" data-room-link href="#">Vào phòng <?= icon('arrow-right', 'ico sm') ?></a>
            <button class="btn-ghost" type="button" data-room-chat><?= icon('chat', 'ico sm') ?> Nhắn phòng</button>
            <button class="btn-ghost" type="button" data-room-meet><?= icon('video', 'ico sm') ?> Gọi họp</button>
            <button class="btn-ghost" type="button" data-room-go><?= icon('mouse', 'ico sm') ?> Đi tới đây</button>
            <button class="btn-gold wide" type="button" data-room-flag hidden><?= icon('flag', 'ico sm') ?> Bắt đầu chào cờ · điểm danh</button>
        </div>
    </aside>

    <!-- Thẻ thông tin khi nhấp vào nhân viên -->
    <div class="npc-pop" id="npc-pop" hidden>
        <button class="icon-btn xs close" type="button" data-npc-close aria-label="Đóng"><?= icon('x', 'ico sm') ?></button>
        <div class="npc-head">
            <span class="npc-ava" data-npc-ava></span>
            <div><strong data-npc-name></strong><small data-npc-role></small></div>
        </div>
        <p class="npc-meta" data-npc-say></p>
        <div class="npc-actions">
            <a class="btn-ghost sm" data-npc-profile href="#"><?= icon('user', 'ico sm') ?> Hồ sơ</a>
            <button type="button" class="btn-ghost sm" data-npc-chat><?= icon('chat', 'ico sm') ?> Nhắn tin</button>
            <a class="btn-ghost sm" data-npc-task href="#"><?= icon('assign', 'ico sm') ?> Giao việc</a>
            <button type="button" class="btn-gold sm" data-npc-call><?= icon('hand', 'ico sm') ?> Gọi lại đây</button>
        </div>
    </div>

    <script type="application/json" id="office-data"><?= json_encode([
        'rooms'  => $rooms,
        'user'   => ['name' => $user['name'], 'initials' => $user['initials'], 'username' => $user['username'] ?? ''],
        'assets' => [
            'kaMark' => asset('img/ka-mark-light.png'),
            'kgLogo' => asset('img/brand/kingalan-group-dark.png'),
            'qpLogo' => asset('img/brand/qp-cosmetique.png'),
            'farmLogo' => asset('img/brand/alan-farm.png'),
        ],
        // Nhân sự thật từ CSDL (rỗng nếu chưa có dữ liệu: bàn làm việc để trống, không hiện tên giả).
        'staff'   => array_map(static fn (array $s): array => $s + ['room' => office_room_of($s['department'] ?? null, $s['position'] ?? null, $s['code'] ?? null)['id'], 'avatar' => Avatar::url($s['username'] ?? null)],
            (class_exists('Live') && method_exists('Live', 'staff')) ? Live::staff() : []),
        'checkins'  => Office::checkins(),
        'ceremony'  => $ceremony,
        'ceremonyNewUrl' => url('ql', ['e' => 'events', 'new' => 1, 'title' => 'Lễ chào cờ đầu tuần', 'kind' => 'Sự kiện', 'location' => 'Sân chào cờ', 'attendees' => 'Toàn công ty']),
        'chatUrl' => url('chat'),
        'chatApi' => url('chat-api'),
        'apiUrl'  => url('chao-co-api'),
        'profileUrl' => url('ho-so'),
        'taskUrl' => url('ql', ['e' => 'tasks', 'new' => 1]),
        'meetUrl' => url('ql', ['e' => 'events', 'new' => 1, 'kind' => 'Họp']),
        'logUrl'  => url('nhat-ky'),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</section>
<script src="<?= e(asset('js/season.js')) ?>" defer></script>
<script src="<?= e(asset($artMode ? 'js/office-art.js' : 'js/office.js')) ?>" defer></script>

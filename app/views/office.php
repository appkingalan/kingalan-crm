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
$rooms = array_map(static fn (array $r): array => $r + ['url' => url($r['page']), 'iconSvg' => icon($r['icon'], 'ico sm')], $nav['rooms']);
?>
<section class="office" id="office" data-user="<?= e($user['name']) ?>">
    <div class="office-stage" id="office-stage">
        <svg id="office-scene" class="office-scene" role="img" aria-label="Văn phòng ảo 3D KING ALAN"></svg>
        <div class="office-labels" id="office-labels"></div>
        <div class="office-loading" id="office-loading">Đang dựng văn phòng...</div>
    </div>

    <!-- Lịch làm việc hôm nay -->
    <div class="widget schedule" id="schedule-widget">
        <header>
            <?= icon('calendar', 'ico sm gold') ?>
            <strong>Lịch làm việc hôm nay</strong>
            <button class="icon-btn xs" type="button" data-close="#schedule-widget" aria-label="Ẩn lịch"><?= icon('x', 'ico sm') ?></button>
        </header>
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
        <p><?= icon('mouse', 'ico sm gold') ?><b>Di chuyển:</b> Nhấp vào vị trí để đến</p>
        <p><?= icon('hand', 'ico sm gold') ?><b>Tương tác:</b> Nhấp vào nhân vật / khu vực để trò chuyện</p>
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
        </div>
    </aside>

    <!-- Bong bóng khi nhấp vào nhân vật -->
    <div class="npc-pop" id="npc-pop" hidden>
        <strong data-npc-name></strong><small data-npc-role></small>
        <p data-npc-say></p>
        <div><button type="button" class="btn-gold sm" data-npc-chat><?= icon('chat', 'ico sm') ?> Trò chuyện</button></div>
    </div>

    <script type="application/json" id="office-data"><?= json_encode([
        'rooms'  => $rooms,
        'user'   => ['name' => $user['name'], 'initials' => $user['initials']],
        'assets' => [
            'kaMark' => asset('img/ka-mark-light.png'),
            'qp'     => asset('img/qp-cosmetique.png'),
            'farm'   => asset('img/alan-farm.png'),
        ],
        // Nhân sự thật từ CSDL (rỗng nếu chưa có dữ liệu: bàn làm việc để trống, không hiện tên giả).
        'staff'   => array_map(static fn (array $s): array => $s + ['room' => office_room_of($s['department'] ?? null, $s['position'] ?? null, $s['code'] ?? null)['id']],
            (class_exists('Live') && method_exists('Live', 'staff')) ? Live::staff() : []),
        'chatUrl' => url('chat'),
        'meetUrl' => url('ql', ['e' => 'events', 'new' => 1, 'kind' => 'Họp']),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</section>

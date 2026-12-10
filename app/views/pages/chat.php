<?php
/** @var array $user @var array $info */
$rooms = [
    ['users', 'Ban Giám đốc', $user['name'] . ': Thống nhất kế hoạch tháng 12…', '09:30', 3, false, true],
    ['megaphone', 'Phòng Marketing', 'Trưởng phòng: Kế hoạch quảng cáo tuần…', '09:25', 5, true, false],
    ['users', 'Phòng KOL/KOC', 'Danh sách KOC tuần này đã cập nhật.', '09:18', 2, false, false],
    ['cart', 'Phòng TMĐT', 'Báo cáo doanh số 12.12 (bản nháp).', '09:10', 0, false, false],
    ['chart', 'Phòng Kinh doanh', 'Cập nhật tình hình nhà phân phối.', '08:57', 0, false, false],
    ['coins', 'Phòng Tài chính – Kế toán', 'Đã gửi bảng đối soát tháng 11.', '08:45', 0, false, false],
    ['user', 'Trưởng phòng Content', 'Em gửi kịch bản video mới ạ!', '08:32', 0, false, false],
    ['bot', 'KA AI – Marketing', 'Gợi ý 5 ý tưởng chiến dịch tuần này.', '08:20', 0, false, false],
    ['idcard', 'Nhân sự – Hành chính', 'Thông báo lịch đào tạo nội bộ.', 'Hôm qua', 0, false, false],
];
$members = [['CEO Hoàng', 'Đang trực tuyến', 'ok', true], ['Trưởng phòng Marketing', 'Đang trực tuyến', 'ok', false], ['Minh Quân – Ads', 'Đang trực tuyến', 'ok', false],
    ['Mai Anh – Content', 'Đang trực tuyến', 'ok', false], ['Tuấn Khoa – Media', 'Đang họp', 'warn', false], ['Thu Hà – Thiết kế', 'Tạm vắng (10 phút)', 'warn', false]];
?>
<div class="dash chat3">
    <aside class="panel chat-col">
        <?= ph('chat', 'Trò chuyện nội bộ', '<button class="icon-btn" type="button" data-demo="Tạo nhóm mới">' . icon('plus', 'ico sm') . '</button>') ?>
        <div class="chat-search"><?= icon('search', 'ico sm') ?><input type="search" placeholder="Tìm kiếm cuộc trò chuyện..." data-chat-filter></div>
        <nav class="tabs chat-tabs"><button class="on" type="button">Tất cả</button><button type="button">Phòng ban</button><button type="button">Cá nhân</button><button type="button">Nhóm</button></nav>
        <div class="room-list">
            <?php foreach ($rooms as [$ic, $name, $last, $time, $unread, $active, $pin]): ?>
                <button type="button" class="room<?= $active ? ' on' : '' ?>" data-room-name="<?= e(mb_strtolower($name)) ?>">
                    <span class="room-ico"><?= icon($ic) ?></span>
                    <span class="room-meta"><strong><?= e($name) ?><?= $pin ? ' ' . icon('star', 'ico xs gold') : '' ?></strong><small><?= e($last) ?></small></span>
                    <span class="room-time"><small><?= e($time) ?></small><?php if ($unread): ?><b><?= (int) $unread ?></b><?php endif; ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    </aside>

    <section class="panel chat-center">
        <header class="chat-head">
            <span class="room-ico lg"><?= icon('megaphone') ?></span>
            <div><strong>Phòng Marketing</strong><small>24 thành viên | Làm việc &amp; Trao đổi triển khai Marketing</small></div>
            <span class="spacer"></span>
            <button class="icon-btn" type="button" data-demo="Gọi video"><?= icon('video') ?></button>
            <button class="icon-btn" type="button" data-demo="Gọi thoại"><?= icon('phone') ?></button>
            <button class="icon-btn" type="button" data-demo="Thêm thành viên"><?= icon('user-plus') ?></button>
            <button class="icon-btn" type="button" data-demo="Tìm trong cuộc trò chuyện"><?= icon('search') ?></button>
        </header>
        <img class="chat-banner" src="<?= e(asset('img/art/chat-mkt.jpg')) ?>" alt="Đội Marketing KINGALAN">
        <div class="chat-messages" data-chat-messages>
            <div class="day-sep"><span>Hôm nay, <?= e(vn_weekday()) ?>, <?= date('d/m/Y') ?></span></div>
            <div class="msg other"><b>Trưởng phòng Marketing</b>Cả team cập nhật tiến độ chiến dịch 12.12 nhé! <span class="gold">@All</span> gửi báo cáo trước 15h hôm nay.<small>09:12</small><span class="reacts"><i>👍 12</i><i>❤️ 5</i></span></div>
            <div class="msg me"><b>@Phòng Marketing</b>Tập trung tối ưu chi phí quảng cáo, tăng ROAS ≥ 4.0. Chi tiết xem file kế hoạch đã đính kèm.
                <span class="file"><?= icon('file') ?><span><strong>Kế hoạch Marketing 12.12.pdf</strong><small>6,8 MB</small></span><?= icon('download', 'ico sm') ?></span>
                <small>09:25</small><span class="reacts"><i>👍 18</i><i>🚀 7</i></span></div>
            <div class="msg other"><b>Nhân viên Marketing – Mai Anh</b>Dạ em đã cập nhật nội dung, dự kiến chiều nay gửi bản hoàn chỉnh ạ!<small>09:28</small><span class="reacts"><i>👍 6</i></span></div>
        </div>
        <form class="chat-input" data-chat-form>
            <input type="text" placeholder="Nhập tin nhắn đến Phòng Marketing..." autocomplete="off">
            <button class="btn-gold icon-only" type="submit" aria-label="Gửi"><?= icon('send') ?></button>
        </form>
        <div class="chat-tools">
            <?php foreach ([['paperclip', 'Đính kèm tệp'], ['eye', 'Gửi ảnh'], ['video', 'Gửi video'], ['chart', 'Gửi báo cáo'], ['calendar', 'Tạo lịch họp'], ['user', 'Nhắc tên']] as [$ic, $t]): ?>
                <button class="icon-btn" type="button" data-demo="<?= e($t) ?>" title="<?= e($t) ?>"><?= icon($ic, 'ico sm') ?></button>
            <?php endforeach; ?>
            <button class="pill gold" type="button" data-ai-ask="Tóm tắt cuộc trò chuyện Phòng Marketing hôm nay"><?= icon('sparkles', 'ico xs') ?> KA AI</button>
        </div>
    </section>

    <div class="chat-col">
        <section class="panel">
            <?= ph('megaphone', 'Thông báo nội bộ', more_link('thong-bao')) ?>
            <ul class="list">
                <li><?= icon('star') ?><span class="t">Thông báo: Lễ chào cờ đầu tuần<br><small class="muted">Hôm nay – 07:30</small></span><span class="pill red">Mới</span></li>
                <li><?= icon('file') ?><span class="t">Kế hoạch kinh doanh tháng 12<br><small class="muted">Hôm nay – 09:00</small></span></li>
                <li><?= icon('calendar') ?><span class="t">Lịch đào tạo sản phẩm Q.P<br><small class="muted">Hôm qua – 16:20</small></span></li>
                <li><?= icon('file') ?><span class="t">Triển khai chiến dịch 12.12 toàn hệ thống<br><small class="muted">Hôm qua – 14:00</small></span></li>
            </ul>
        </section>
        <section class="panel">
            <?= ph('users', 'Thành viên nhóm', '', '(24)') ?>
            <ul class="list members">
                <?php foreach ($members as [$n, $st, $tone, $lead]): ?>
                    <li><span class="avatar sm"><?= e(mb_substr($n, 0, 1)) ?></span><span class="t"><b><?= e($n) ?></b><br><small class="st <?= $tone ?>"><?= e($st) ?></small></span><?= $lead ? '<span class="pill gold">Trưởng nhóm</span>' : '' ?></li>
                <?php endforeach; ?>
            </ul>
            <a class="more" href="<?= e(url('danh-ba')) ?>" style="justify-content:center;display:flex;margin-top:8px">Xem tất cả thành viên <?= icon('arrow-right', 'ico xs') ?></a>
        </section>
    </div>
</div>

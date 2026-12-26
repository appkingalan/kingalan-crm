<?php
/** Trang cuộc họp, dùng chung cho nhân viên và đối tác (không có menu, không có dữ liệu CRM). @var ?array $m @var ?array $staff @var string $csrf @var ?string $err */
$openMeet = $m && Meet::open($m);
$guestOk = $m && ($staff || (int) $m['guest_on']);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title><?= e($openMeet && $guestOk ? $m['title'] : 'Cuộc họp') ?> · KING ALAN</title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/ka-mark.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/meet.css')) ?>">
</head>
<body class="meet-page">
<?php if (!$openMeet || !$guestOk): ?>
    <main class="lobby"><section class="login-card">
        <img src="<?= e(asset('img/ka-mark-light.png')) ?>" alt="" width="54" height="57">
        <h2><?= e(!empty($err) ? 'Chưa mở được cuộc họp' : ($openMeet ? 'Cuộc họp nội bộ' : ($m ? 'Cuộc họp đã kết thúc' : 'Link họp không đúng'))) ?></h2>
        <p class="muted"><?= e(!empty($err) ? $err : ($openMeet ? 'Cuộc họp này chưa bật link mời khách. Nhân viên KING ALAN cần đăng nhập CRM trước.' : 'Nhờ người mời gửi lại link mới.')) ?></p>
        <a class="btn-gold block" href="<?= e($staff ? url('chat') : url('login')) ?>"><?= $staff ? 'Về Trò chuyện nội bộ' : 'Nhân viên đăng nhập' ?></a>
    </section></main>
<?php else:
    $invite = [];
    if ($staff) {
        foreach (Users::all(true) as $u) {
            if ($u['username'] !== $staff['username']) { $invite[] = [$u['username'], $u['name'], $u['role']]; }
        }
    }
    $cfg = ['api' => url('hop-api'), 't' => $m['token'], 'csrf' => $csrf, 'staff' => (bool) $staff, 'name' => $staff['name'] ?? '', 'audio' => $m['mode'] === 'audio' || !empty($_GET['thoai']),
        'auto' => $staff && !empty($_GET['vao']), 'turn' => Meet::hasTurn(), 'max' => Meet::MAX, 'back' => $staff ? url('chat', $m['room_id'] ? ['room' => $m['room_id']] : []) : ''];
?>
    <main class="lobby" data-lobby>
        <section class="login-card lobby-card">
            <div class="lobby-brand"><img src="<?= e(asset('img/ka-mark-light.png')) ?>" alt="" width="40" height="42"><span>KING ALAN<small>Phòng họp trực tuyến</small></span></div>
            <h2><?= e($m['title']) ?></h2>
            <?php if ((int) $m['start_at']): ?><p class="gold">Giờ hẹn: <?= e(date('H:i \n\g\à\y d/m/Y', (int) $m['start_at'])) ?></p><?php endif; ?>
            <div class="preview"><video data-preview autoplay playsinline muted></video><span data-preview-off>Camera đang tắt</span>
                <div class="preview-acts">
                    <button type="button" class="ctl" data-act="mic" aria-label="Bật / tắt micro"><?= icon('mic') ?><?= icon('mic-off', 'ico off') ?></button>
                    <button type="button" class="ctl" data-act="cam" aria-label="Bật / tắt camera"><?= icon('video') ?><?= icon('video-off', 'ico off') ?></button>
                </div>
            </div>
            <form data-join>
                <?php if (!$staff): ?>
                    <input type="text" name="name" maxlength="80" required autocomplete="name" placeholder="Tên và công ty (VD: Chị Lan, Bao bì ABC)">
                <?php endif; ?>
                <button type="submit" class="btn-gold block"><?= $staff ? 'Vào họp' : 'Xin vào họp' ?></button>
            </form>
            <p class="lobby-msg" data-lobby-msg role="status"></p>
        </section>
    </main>

    <div class="room-view" data-room hidden>
        <header class="meet-top">
            <img src="<?= e(asset('img/ka-mark-light.png')) ?>" alt="" width="28" height="30">
            <strong><?= e($m['title']) ?></strong>
            <span class="meet-time" data-time>00:00</span>
            <span class="spacer"></span>
            <span class="meet-count" data-count></span>
        </header>
        <div class="meet-note" data-note hidden></div>
        <div class="knock" data-knock></div>
        <div class="tiles" data-tiles></div>
        <aside class="side" data-side hidden>
            <header><strong data-side-title></strong><button type="button" class="icon-btn" data-side-close aria-label="Đóng"><?= icon('x') ?></button></header>
            <div class="side-chat" data-pane="chat">
                <div class="side-msgs" data-msgs><small class="muted" data-empty>Tin nhắn trong cuộc họp chỉ những người đang họp thấy, không lưu lại.</small></div>
                <form data-chat><input type="text" maxlength="2000" placeholder="Nhập tin nhắn…" autocomplete="off"><button class="btn-gold icon-only" aria-label="Gửi"><?= icon('send') ?></button></form>
            </div>
            <div data-pane="people">
                <ul class="plist" data-people></ul>
                <?php if ($staff): ?>
                    <div class="invite">
                        <b>Mời đối tác</b>
                        <label class="sw"><input type="checkbox" data-guest <?= (int) $m['guest_on'] ? 'checked' : '' ?>> Cho khách xin vào bằng link</label>
                        <button type="button" class="btn-ghost sm" data-copy="<?= e(Meet::link($m)) ?>"><?= icon('link', 'ico sm') ?> Chép link mời</button>
                        <small class="muted">Khách phải được anh/chị bấm "Cho vào" mới tham gia được, và không xem được gì khác trong CRM.</small>
                        <b>Gọi thêm nhân viên</b>
                        <form data-ringform>
                            <div class="ringlist"><?php foreach ($invite as [$iu, $in, $ir]): ?><label><input type="checkbox" name="users[]" value="<?= e($iu) ?>"> <?= e($in) ?> <small class="muted"><?= e($ir) ?></small></label><?php endforeach; ?></div>
                            <button class="btn-gold sm"><?= icon('phone', 'ico sm') ?> Gọi người đã chọn</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        </aside>
        <footer class="ctls">
            <button type="button" class="ctl" data-act="mic" title="Micro" aria-label="Bật / tắt micro"><?= icon('mic') ?><?= icon('mic-off', 'ico off') ?></button>
            <button type="button" class="ctl" data-act="cam" title="Camera" aria-label="Bật / tắt camera"><?= icon('video') ?><?= icon('video-off', 'ico off') ?></button>
            <button type="button" class="ctl" data-act="flip" title="Đổi camera trước / sau" aria-label="Đổi camera trước / sau" hidden><?= icon('refresh') ?></button>
            <button type="button" class="ctl" data-act="screen" title="Chia sẻ màn hình" aria-label="Chia sẻ màn hình" hidden><?= icon('screen') ?></button>
            <button type="button" class="ctl" data-act="chat" title="Nhắn tin" aria-label="Nhắn tin"><?= icon('chat') ?><i class="dot" data-dot hidden></i></button>
            <button type="button" class="ctl" data-act="people" title="Người tham gia, mời thêm" aria-label="Người tham gia, mời thêm"><?= icon('user-plus') ?></button>
            <button type="button" class="ctl leave" data-act="leave" title="Rời cuộc họp" aria-label="Rời cuộc họp"><?= icon('phone-off') ?></button>
            <?php if ($staff && Meet::canEnd($m, $staff)): ?><button type="button" class="ctl endall" data-act="end" title="Kết thúc cho mọi người">Kết thúc</button><?php endif; ?>
        </footer>
    </div>

    <main class="lobby" data-bye hidden><section class="login-card">
        <h2 data-bye-title>Đã rời cuộc họp</h2><p class="muted" data-bye-text></p>
        <button type="button" class="btn-gold block" data-again>Vào lại</button>
        <?php if ($staff): ?><a class="btn-ghost" style="width:100%;margin-top:10px" href="<?= e($cfg['back']) ?>">Về Trò chuyện nội bộ</a><?php endif; ?>
    </section></main>
    <script type="application/json" id="meet-cfg"><?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    <script src="<?= e(asset('js/meet.js')) ?>" defer></script>
<?php endif; ?>
</body>
</html>

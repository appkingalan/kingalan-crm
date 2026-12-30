<?php
/** @var array $nav @var array $user @var string $title @var string $active @var string $content @var string $bodyClass */
$isActive = static fn (string $p): bool => $p === $active;
// Thông báo thật + ẩn mục menu chưa được cấp quyền.
$live = Records::ready();
$notifs = $live ? Notify::latest(6) : [];
$unread = $live ? Notify::unread() : 0;
if (!Perm::isAdmin()) { // thanh dưới: CEO/quản trị thấy "Giao việc", mọi người khác thấy "Chấm công" nổi bật ở đúng chỗ đó
    foreach ($nav['dock'] as $i => $d) {
        if ($d['page'] === 'giao-viec') {
            $nav['dock'][$i] = ['page' => 'cham-cong', 'label' => 'Chấm công', 'icon' => 'clock', 'strong' => true];
        }
    }
}
foreach (['top', 'sidebar', 'dock'] as $k) {
    $nav[$k] = array_values(array_filter($nav[$k], static fn ($i) => Perm::canPage($i['page'])));
}
foreach ($nav['sidebar'] as &$navItem) { // menu con cũng lọc theo quyền
    $navItem['sub'] = array_values(array_filter($navItem['sub'] ?? [], static function ($s) {
        return Perm::canLink($s['page'], $s['q'] ?? []);
    }));
}
unset($navItem);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($title) ?> · KING ALAN AI OS</title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/ka-mark.png')) ?>">
    <?= view('partials/app-head') ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/dash.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/security.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/records.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/search.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/call.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/assign.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/kpi.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/vip.css')) ?>">
    <?php $dock = $live && $active !== 'chat' && Perm::can('chat'); // cửa sổ chat ở góc phải dưới, như Facebook ?>
    <?php if ($dock): ?><link rel="stylesheet" href="<?= e(asset('css/chat-dock.css')) ?>"><?php endif; ?>
    <link rel="stylesheet" href="<?= e(asset('css/screen.css')) ?>">
    <?php if ($active === 'trang-chu'): ?><link rel="stylesheet" href="<?= e(asset('css/phone-home.css')) ?>"><?php endif; ?>
    <?php if ($active === 'chat'): ?><link rel="stylesheet" href="<?= e(asset('css/chat.css')) ?>"><?php endif; ?>
    <?php if ($active !== 'office'): // trang chủ 3D nặng nên không chụp hiệu ứng chuyển trang ?><style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style><?php endif; ?>
    <script>document.documentElement.classList.add('js')</script>
    <script src="<?= e(asset('js/watch.js')) ?>" data-url="<?= e(url('loi-trinh-duyet')) ?>"></script>
</head>
<?php $staffPhone = PhoneHome::staff(); // nhân viên: thanh dưới 5 mục gọn, có cả ở danh sách chat
$mnav = str_contains($bodyClass, 'is-module') && !in_array($active, $staffPhone ? ['dung-video', 'trang-chu'] : ['chat', 'dung-video'], true); // chat và dựng video cần trọn màn hình ?>
<?php $vo = $live && $active !== 'office' && Perm::viewOnly((string) ($_GET['p'] ?? 'office')); // chỉ xem: ẩn biểu mẫu, máy chủ cũng chặn mọi thao tác ?>
<body class="<?= e($bodyClass . ($vo ? ' view-only' : '') . ($mnav ? ' has-mnav' : '')) ?>" data-page="<?= e($active) ?>">
<div class="app">
    <header class="topbar">
        <button class="icon-btn only-mobile" type="button" data-toggle-sidebar aria-label="Mở menu"><?= icon('menu') ?></button>
        <button class="icon-btn app-back" type="button" data-app-back aria-label="Quay lại"><?= icon('arrow-left') ?></button>
        <a class="brand" href="<?= e(url()) ?>">
            <img src="<?= e(asset('img/ka-mark-light.png')) ?>" alt="" width="46" height="48">
            <span class="brand-text">
                <strong>KING ALAN AI OS<sup>®</sup></strong>
                <small>Văn phòng ảo 3D</small>
            </span>
        </a>
        <span class="slogan">CHANGE OR BE REPLACED.</span>

        <?php if ($active === 'office'): ?>
        <div class="cmd-title">
            <strong>Trung Tâm Điều Hành <b>KINGALAN</b></strong>
            <small>KINGALAN GROUP – AI BUSINESS COMMAND CENTER</small>
        </div>
        <div class="top-clock" data-clock data-tz="<?= e(date_default_timezone_get()) ?>">
            <small data-clock-date><?= e(['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'][(int) date('w')] . ', ' . date('d/m/Y')) ?></small>
            <strong data-clock-time><?= e(date('H:i:s')) ?></strong>
        </div>
        <?php else: ?>
        <nav class="topnav" aria-label="Điều hướng chính">
            <?php foreach ($nav['top'] as $item): ?>
                <a href="<?= e(url($item['page'])) ?>" class="<?= $isActive($item['page']) ? 'active' : '' ?>">
                    <?= icon($item['icon']) ?>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <div class="top-actions">
            <?php
            // Chip LIVE: có phiên đang live ở Phòng Live (chỉ hiện với người được vào Phòng Live)
            $onAir = [];
            if (Perm::canPage('phong-live')) {
                try { $onAir = LiveRoom::active(); } catch (Throwable) { $onAir = []; }
            }
            if ($onAir): $h0 = LiveRoom::host((int) $onAir[0]['host_id']); ?>
                <a class="top-live" href="<?= e(url('phong-live')) ?>" title="Đang live: <?= e(implode(', ', array_map(static fn ($r) => (LiveRoom::host((int) $r['host_id'])['name'] ?? '?') . ' · ' . LiveRoom::channelName((string) $r['channel']), $onAir))) ?>"><i></i><b>LIVE</b><span><?= e($h0['name'] ?? '') ?><?= count($onAir) > 1 ? ' +' . (count($onAir) - 1) : '' ?></span></a>
            <?php endif; ?>
            <?php // Hôm nay có sinh nhật / kỷ niệm / thành viên mới => nút mở trang Văn hóa công ty để gửi lời chúc
            try { $joy = Records::ready() ? Culture::moments(0) : []; } catch (Throwable) { $joy = []; }
            if ($joy): ?>
                <a class="top-joy" href="<?= e(url('van-hoa')) ?>#dip" title="<?= e(implode(' · ', array_map(static fn ($m) => Culture::title($m), $joy))) ?>"><?= icon('gift', 'ico sm') ?> <span><?= e(count($joy) > 1 ? count($joy) . ' dịp vui hôm nay' : Culture::title($joy[0])) ?></span></a>
            <?php endif; ?>
            <?php // Chấm công: chưa vào ca => nút "Vào ca" 1 chạm; đã vào => giờ vào, bấm mở trang Chấm công để ra ca
            $att = null;
            if (!empty($user['username']) && Records::ready() && Perm::canPage('cham-cong')) {
                try { $att = Attendance::row((string) $user['username'], date('Y-m-d')) ?: (Attendance::workday(date('Y-m-d')) ? [] : null); } catch (Throwable) { $att = null; }
            }
            if ($att === []): ?>
                <form class="top-att" method="post" action="<?= e(url('cham-cong-bam')) ?>"><?= csrf_field() ?><button type="submit" title="Chấm công vào ca"><?= icon('clock', 'ico sm') ?> <span>Vào ca</span></button></form>
            <?php elseif ($att && $att['in_at']): ?>
                <a class="top-att on" href="<?= e(url('cham-cong')) ?>" title="Đã vào ca <?= e(date('H:i', strtotime((string) $att['in_at']))) ?><?= $att['out_at'] ? ', ra ca ' . e(date('H:i', strtotime((string) $att['out_at']))) : '. Bấm để ra ca' ?>"><?= icon('clock', 'ico sm') ?> <span><?= e(date('H:i', strtotime((string) $att['in_at']))) ?><?= $att['out_at'] ? '–' . e(date('H:i', strtotime((string) $att['out_at']))) : '' ?></span></a>
            <?php endif; ?>
            <?php $revLeft = $live && !RevLock::isOwner() ? RevLock::openLeft() : 0; if ($revLeft > 0): // đang mở doanh thu => nút khoá lại ?>
                <form class="top-att" method="post" action="<?= e(url('ma-pin-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="khoa"><button type="submit" title="Doanh thu đang mở, còn <?= (int) ceil($revLeft / 60) ?> phút. Bấm để khoá lại"><?= icon('lock', 'ico sm') ?> <span>Khoá doanh thu</span></button></form>
            <?php endif; ?>
            <a class="icon-btn" href="<?= e(url('tim')) ?>" data-ks-open aria-label="Tìm nhanh (Ctrl + K)" title="Tìm nhanh (Ctrl + K)"><?= icon('search') ?></a>
            <div class="dropdown">
                <button class="icon-btn" type="button" data-dropdown data-bell aria-label="Thông báo">
                    <?= icon('bell') ?><?php if ($unread): ?><span class="badge"><?= $unread > 99 ? '99+' : $unread ?></span><?php endif; ?>
                </button>
                <div class="dropdown-menu notif-menu">
                    <div class="dropdown-head">Thông báo <a href="<?= e(url('thong-bao')) ?>">Xem tất cả</a></div>
                    <?php foreach ($notifs as $n): ?>
                        <a class="<?= $n['read_at'] ? '' : 'unread' ?>" data-n="<?= (int) $n['id'] ?>" href="<?= e(url('thong-bao-mo', ['id' => $n['id']])) ?>"><?= e(RevLock::aside((string) $n['body'])) ?><small><?= e(Notify::ago($n['created_at'])) ?></small></a>
                    <?php endforeach; ?>
                    <?php if (!$notifs): ?><a href="<?= e(url('thong-bao')) ?>">Chưa có thông báo mới<small>Khi được giao việc, có đề xuất cần duyệt hay bình luận, thông báo sẽ hiện ở đây.</small></a><?php endif; ?>
                </div>
            </div>
            <a class="icon-btn" href="<?= e(url('ho-tro')) ?>" aria-label="Hỗ trợ"><?= icon('help') ?></a>
            <div class="dropdown">
                <button class="user-chip" type="button" data-dropdown>
                    <?= Avatar::html($user['username'] ?? '', $user['initials']) ?>
                    <span class="user-text">
                        <strong><?= e($user['name']) ?></strong>
                        <small><i class="online"></i>Đang trực tuyến</small>
                    </span>
                    <?= icon('chevron-down', 'ico sm') ?>
                </button>
                <div class="dropdown-menu">
                    <div class="dropdown-head"><?= e($user['role']) ?></div>
                    <a href="<?= e(url('du-lieu')) ?>"><?= icon('database', 'ico sm') ?> Dữ liệu các phân hệ</a>
                    <?php if (Perm::isAdmin()): ?><a href="<?= e(url('tai-khoan')) ?>"><?= icon('users', 'ico sm') ?> Tài khoản & phân quyền</a><?php endif; ?>
                    <a href="<?= e(url('cai-dat')) ?>"><?= icon('settings', 'ico sm') ?> Cài đặt</a>
                    <a href="<?= e(url('ho-so')) ?>"><?= icon('user', 'ico sm') ?> Hồ sơ của tôi</a>
                    <button type="button" data-avatar-open><?= icon('image', 'ico sm') ?> Đổi ảnh đại diện</button>
                    <a class="not-in-app" href="<?= e(url('cai-app')) ?>"><?= icon('phone', 'ico sm') ?> Cài app lên điện thoại</a>
                    <a href="<?= e(url('ma-pin')) ?>"><?= icon('lock', 'ico sm') ?> Mã PIN doanh thu</a>
                    <a href="<?= e(url('mo-khoa')) ?>"><?= icon('user', 'ico sm') ?> Mở bằng khuôn mặt</a>
                    <a href="<?= e(url('doi-mat-khau')) ?>"><?= icon('lock', 'ico sm') ?> Đổi mật khẩu</a>
                    <form method="post" action="<?= e(url('logout')) ?>">
                        <?= csrf_field() ?>
                        <button type="submit"><?= icon('logout', 'ico sm') ?> Đăng xuất</button>
                    </form>
                </div>
            </div>
        </div>
    </header>
    <script>
    // Thanh trên vừa một hàng ở mọi bề rộng: rút gọn dần (t1..t5, xem screen.css) cho tới khi hết tràn
    (function () {
        var bar = document.querySelector('.topbar');
        function fit() {
            for (var i = 1; i < 6; i++) bar.classList.remove('t' + i);
            for (i = 1; i < 6 && bar.scrollWidth > bar.clientWidth; i++) bar.classList.add('t' + i);
        }
        fit();
        var af = 0;
        if (window.ResizeObserver) new ResizeObserver(function () { cancelAnimationFrame(af); af = requestAnimationFrame(fit); }).observe(bar); else addEventListener('resize', fit);
        if (document.fonts && document.fonts.ready) document.fonts.ready.then(fit);
    })();
    </script>

    <aside class="sidebar" id="sidebar">
        <a class="group-brand" href="<?= e(url(Perm::canPage('tong-quan') ? 'tong-quan' : 'office')) ?>">
            <img src="<?= e(asset('img/ka-mark-light.png')) ?>" alt="" width="30" height="32">
            <span>KING ALAN GROUP</span>
        </a>
        <?php
        // Nhóm menu đang mở: theo lựa chọn đã lưu của tài khoản, luôn mở nhóm chứa trang hiện tại.
        $navOpen = (array) Prefs::get($user['username'], 'nav_open', []);
        $inGroup = static function (array $item) use ($active): bool {
            if ($item['page'] === $active) { return true; }
            foreach ($item['sub'] ?? [] as $s) { if (($s['page'] ?? '') === $active) { return true; } }
            return false;
        };
        $curQuery = $_GET;
        $curP = (string) ($curQuery['p'] ?? '');
        unset($curQuery['p']);
        // Menu con đang xem: chọn đúng một mục khớp nhất (trang + tham số), để chỉ một nhóm sáng/mở dù trang được dùng ở nhiều nhóm.
        // Trang nằm ở nhiều nhóm (Phê duyệt, Lịch làm việc, Danh bạ...): ưu tiên nhóm người dùng vừa bấm (cookie ka_nav, ghi ở app.js).
        $clickedGroup = is_string($_COOKIE['ka_nav'] ?? null) ? $_COOKIE['ka_nav'] : '';
        $hereKey = null;
        $best = -1;
        foreach ($nav['sidebar'] as $gi => $item) {
            foreach ($item['sub'] ?? [] as $si => $s) {
                if (!empty($s['soon']) || ($s['page'] !== $curP && $s['page'] !== $active)) { continue; }
                $q = $s['q'] ?? [];
                if ($q != array_intersect_key($curQuery, $q)) { continue; }
                if (!$q && array_intersect_key($curQuery, ['tab' => 1, 'bxh' => 1, 'e' => 1])) { continue; }
                // Nhóm vừa bấm (11) thắng nhóm mặc định của trang (10) nhưng thua mục mặc định khớp thêm một tham số (20).
                $score = 10 * count($q) + ($s['page'] === $curP ? 100 : 0) + ($item['page'] === $active ? 10 : 0) + ($item['page'] === $clickedGroup ? 11 : 0);
                if ($score > $best) { $best = $score; $hereKey = $gi . '.' . $si; }
            }
        }
        $activeGroup = $hereKey !== null ? (int) explode('.', $hereKey)[0] : null;
        if ($activeGroup === null) {
            foreach ($nav['sidebar'] as $gi => $item) {
                if ($inGroup($item)) { $activeGroup = $gi; break; }
            }
        }
        $lastSection = null;
        ?>
        <nav class="sidenav" aria-label="Phân hệ" data-nav>
            <?php if ($staffPhone): ?><div class="nav-3d nav-row"><a href="<?= e(url('office', ['ban' => '3d'])) ?>"><?= icon('home') ?><span>Văn phòng ảo 3D</span></a></div><?php endif; ?>
            <?php foreach ($nav['sidebar'] as $gi => $item):
                $open = !empty($item['sub']) && (in_array($item['page'], $navOpen, true) || $gi === $activeGroup);
                $section = $item['section'] ?? null;
            ?>
                <?php if ($section !== null && $section !== $lastSection): $lastSection = $section; ?>
                    <div class="nav-section"><?= e($section) ?></div>
                <?php endif; ?>
                <div class="nav-group<?= $open ? ' open' : '' ?><?= !empty($item['feature']) ? ' feature' : '' ?>" data-group="<?= e($item['page']) ?>"<?= $gi === $activeGroup ? ' data-current' : '' ?>>
                    <div class="nav-row">
                        <a href="<?= e(url($item['page'])) ?>" class="<?= $gi === $activeGroup && $item['page'] === $active ? 'active' : '' ?>">
                            <?= icon($item['icon']) ?><span><?= e($item['label']) ?></span>
                        </a>
                        <?php if (!empty($item['sub'])): ?>
                            <button type="button" class="nav-toggle" data-nav-toggle aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-label="Mở menu con <?= e($item['label']) ?>"><?= icon('chevron-down', 'ico xs') ?></button>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($item['sub'])): ?>
                        <div class="nav-sub">
                            <?php foreach ($item['sub'] as $si => $sub): ?>
                                <?php if (!empty($sub['soon'])): ?>
                                    <span class="soon" title="Phân hệ đang được xây dựng"><?= e($sub['label']) ?><em>Sắp có</em></span>
                                <?php else:
                                    $q = $sub['q'] ?? [];
                                    $here = $hereKey === $gi . '.' . $si;
                                ?>
                                    <a href="<?= e(url($sub['page'], $q)) ?>" class="<?= $here ? 'here' : '' ?>"><?= e($sub['label']) ?></a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </nav>
        <script>
        // Giữ nguyên menu trái khi chuyển trang: đúng các nhóm đang mở và đúng vị trí cuộn (chạy ngay tại đây để không nháy).
        (function () {
            var bar = document.getElementById('sidebar'), st = null;
            try { st = JSON.parse(sessionStorage.getItem('ka_nav_state')); } catch (e) {}
            if (st && Array.isArray(st.open)) {
                bar.querySelectorAll('.nav-group').forEach(function (g) {
                    var b = g.querySelector('[data-nav-toggle]');
                    if (!b) { return; }
                    var on = st.open.indexOf(g.dataset.group) >= 0 || g.hasAttribute('data-current');
                    g.classList.toggle('open', on);
                    b.setAttribute('aria-expanded', on ? 'true' : 'false');
                });
                bar.scrollTop = st.top || 0;
                return;
            }
            var cur = bar.querySelector('.nav-sub a.here, .nav-row > a.active');
            if (cur) {
                var c = cur.getBoundingClientRect(), v = bar.getBoundingClientRect();
                if (c.bottom > v.bottom) { bar.scrollTop += c.top - v.top - bar.clientHeight / 2; }
            }
        })();
        </script>
    </aside>
    <div class="sidebar-backdrop" data-toggle-sidebar></div>

    <main class="main" id="main">
        <?= Security::banner() ?>
        <?php if ($live && $active !== 'office'): ?><?= view('partials/rev-bar', ['page' => (string) ($_GET['p'] ?? 'office')]) ?><?php endif; ?>
        <?php if ($vo): ?><div class="vo-note"><?= icon('eye', 'ico xs') ?> Bạn xem được mục này. Cần thêm, sửa thì nhờ quản trị cấp quyền.</div><?php endif; ?>
        <?= Perm::lockLinks($content) ?>
    </main>

    <nav class="dock" aria-label="Truy cập nhanh">
        <?php foreach ($nav['dock'] as $item): ?>
            <?php if (!empty($item['center'])): ?>
                <a class="dock-center <?= $isActive($item['page']) ? 'active' : '' ?>" href="<?= e(url($item['page'])) ?>" data-open-ai title="Hỏi KA AI về công ty và số liệu CRM">
                    <span class="ai-bot" aria-hidden="true"><span class="ai-face"><i></i><i></i></span></span><b>KA AI</b>
                </a>
            <?php else: ?>
                <a class="dock-item<?= !empty($item['strong']) ? ' dock-strong' : '' ?><?= $isActive($item['page']) ? ' active' : '' ?>" href="<?= e(url($item['page'])) ?>">
                    <span class="dock-ico"><?= icon($item['icon']) ?><?php if (!empty($item['dot'])): ?><i class="dot"></i><?php endif; ?></span>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
</div>

<?php if ($mnav): ?>
<nav class="mnav" aria-label="Thanh nhanh trên điện thoại">
<?php if ($staffPhone): $nb = ['ntf' => $unread, 'chat' => Perm::canPage('chat') ? Chat::unreadTotal() : 0]; foreach (PhoneHome::items() as $i): ?>
    <?php if (!empty($i['ai'])): ?><a class="mnav-ai" href="<?= e(url($i['page'])) ?>" data-open-ai><i><?= icon($i['icon']) ?></i><span>KA AI</span></a>
    <?php else: $n = $nb[$i['n'] ?? ''] ?? 0; ?><a class="<?= $isActive($i['page']) ? 'active' : '' ?>" href="<?= e(url($i['page'])) ?>"><?= icon($i['icon']) ?><span><?= e(['lich-lam-viec' => 'Lịch', 'chat' => 'Chat'][$i['page']] ?? $i['label']) ?></span><?php if (isset($i['n'])): ?><b class="nb" data-nb="<?= e($i['n']) ?>"<?= $n ? '' : ' hidden' ?>><?= $n > 99 ? '99+' : $n ?></b><?php endif; ?></a><?php endif; ?>
<?php endforeach; else: ?>
    <a href="<?= e(url()) ?>"><?= icon('home') ?><span>Trang chủ</span></a>
    <?php if (Perm::canPage('cong-viec')): ?><a class="<?= $isActive('cong-viec') ? 'active' : '' ?>" href="<?= e(url('cong-viec')) ?>"><?= icon('check') ?><span>Công việc</span></a><?php else: ?><a class="<?= $isActive('thong-bao') ? 'active' : '' ?>" href="<?= e(url('thong-bao')) ?>"><?= icon('bell') ?><span>Thông báo</span></a><?php endif; ?>
    <a class="mnav-ai" href="<?= e(url('ka-ai')) ?>" data-open-ai><i><?= icon('bot') ?></i><span>KA AI</span></a>
    <?php if (Perm::canPage('chat')): ?><a href="<?= e(url('chat')) ?>"><?= icon('chat') ?><span>Chat</span></a><?php else: ?><a href="<?= e(url('ung-dung')) ?>"><?= icon('apps') ?><span>Ứng dụng</span></a><?php endif; ?>
    <button type="button" data-toggle-sidebar><?= icon('menu') ?><span>Menu</span></button>
<?php endif; ?>
</nav>
<?php endif; ?>

<!-- Trợ lý KA AI (mở từ thẻ KA AI hoặc mọi nút data-open-ai) -->
<aside class="ai-drawer" id="ai-drawer" aria-hidden="true">
    <header>
        <span class="ai-bot sm" aria-hidden="true"><span class="ai-face"><i></i><i></i></span></span>
        <div><strong>KA AI</strong><small><?= Ai::ready() ? 'Trợ lý AI điều hành · dùng số liệu thật' : 'Chưa kết nối mô hình AI · trả lời bằng số liệu thật' ?></small></div>
        <button class="icon-btn" type="button" data-close-ai aria-label="Đóng"><?= icon('x') ?></button>
    </header>
    <div class="ai-messages" data-ai-messages>
        <div class="msg bot"><?= e(greeting()) ?>, <?= e($user['name']) ?>! Em là KA AI. Anh/chị hỏi em mọi điều về King Alan, Q.P Cosmétique, ALAN Farm, hoặc số liệu trong CRM (doanh thu, đơn hàng, quảng cáo, sản phẩm, KOL, tin nhắn khách, công việc...) theo đúng quyền của tài khoản.</div>
    </div>
    <div class="ai-suggest">
        <?php foreach (ai_suggestions(false) as [$sl, $sq]): ?><button type="button" data-ai-ask="<?= e($sq) ?>"><?= e($sl) ?></button><?php endforeach; ?>
    </div>
    <form class="ai-input" data-ai-form>
        <input type="text" name="q" placeholder="Hỏi KA AI bất cứ điều gì..." autocomplete="off">
        <button type="submit" class="btn-gold icon-only" aria-label="Gửi"><?= icon('send') ?></button>
    </form>
</aside>

<?php if ($live): ?><div class="ntf" id="ntf" data-user="<?= e($user['username'] ?? '') ?>" data-key="<?= e(WebPush::publicKey()) ?>" aria-live="polite"></div><?php endif; ?>
<div class="toast" id="toast" role="status" aria-live="polite"></div>

<dialog class="avatar-dlg" id="avatar-dlg" data-api="<?= e(url('anh-dai-dien-luu')) ?>">
    <form method="dialog" class="avatar-box">
        <div class="avatar-head"><strong data-avatar-title>Ảnh đại diện</strong><button type="submit" class="icon-btn" aria-label="Đóng"><?= icon('x') ?></button></div>
        <div class="avatar-crop" data-avatar-crop>
            <canvas width="320" height="320" data-avatar-canvas></canvas>
            <div class="avatar-empty" data-avatar-empty><span data-avatar-now><?= Avatar::html($user['username'] ?? '', $user['initials'], 'avatar xl') ?></span><small>Chọn ảnh từ máy hoặc điện thoại, kéo để căn giữa, kéo thanh để phóng to.</small></div>
        </div>
        <input type="range" min="1" max="3" step="0.01" value="1" data-avatar-zoom aria-label="Phóng to ảnh" hidden>
        <input type="file" accept="image/jpeg,image/png,image/webp" data-avatar-file hidden>
        <p class="avatar-msg" data-avatar-msg></p>
        <div class="avatar-actions">
            <button type="button" class="btn-ghost sm" data-avatar-pick><?= icon('upload', 'ico sm') ?> Chọn ảnh</button>
            <button type="button" class="btn-ghost sm" data-avatar-remove<?= Avatar::url($user['username'] ?? '') ? '' : ' hidden' ?>>Bỏ ảnh</button>
            <button type="button" class="btn-gold sm" data-avatar-save disabled>Lưu ảnh</button>
        </div>
    </form>
</dialog>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php if (in_array($active, ['trang-chu', 'office', 'cham-cong'], true) && Passkey::offer((string) $user['username'])): // điện thoại chưa bật: mời 1 lần, "Để sau" thì 7 ngày sau hỏi lại ?>
<dialog class="pk-ask" data-pk-ask>
    <h2>Mở app bằng khuôn mặt?</h2>
    <p>Lần sau chỉ cần quét khuôn mặt hoặc vân tay, không phải gõ mật khẩu. Điện thoại tự kiểm tra, CRM không lưu ảnh khuôn mặt.</p>
    <?= view('partials/passkey-form', ['user' => $user]) ?>
    <button type="button" class="btn-ghost" data-pk-later>Để sau</button>
</dialog>
<script src="<?= e(asset('js/passkey.js')) ?>" defer></script>
<?php endif; ?>
<script src="<?= e(asset('js/install.js')) ?>" defer></script>
<?php if ($dock): ?><script src="<?= e(asset('js/chat-dock.js')) ?>" data-url="<?= e(url('chat')) ?>" data-api="<?= e(url('chat-api')) ?>" data-user="<?= e($user['username'] ?? '') ?>" defer></script><?php endif; ?>
<script src="<?= e(asset('js/notify.js')) ?>" defer></script>
<script src="<?= e(asset('js/avatar.js')) ?>" defer></script>
<script src="<?= e(asset('js/records.js')) ?>" defer></script>
<script src="<?= e(asset('js/search.js')) ?>" defer></script>
<?php if ($live && Perm::can('chat')): ?><script src="<?= e(asset('js/call.js')) ?>" data-api="<?= e(url('hop-goi')) ?>" defer></script><?php endif; ?>
</body>
</html>

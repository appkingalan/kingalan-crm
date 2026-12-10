<?php
/** @var string $slug @var array $info @var array $nav @var array $pages @var array $user */
$type = $info['type'] ?? 'module';
// Các trang lịch / giao việc / thông báo đọc thẳng CSDL: nút thật thay cho nút minh hoạ.
if (Records::ready() && in_array($type, ['calendar', 'assign', 'notifications'], true)) {
    $info['real'] = true;
    $info['buttons'] = match ($type) {
        'calendar' => [['Tạo lịch', url('ql', ['e' => 'events', 'new' => 1, 'back' => url('lich-lam-viec')]), 'plus'], ['Danh sách lịch', url('ql', ['e' => 'events']), 'calendar']],
        'assign' => [['Danh sách công việc', url('ql', ['e' => 'tasks']), 'tasks']],
        default => [],
    };
}
$cell = static function (string $cell): string {
    ob_start();
    require APP_PATH . '/views/partials/cell.php';
    return (string) ob_get_clean();
};
?>
<div class="dash">
    <?= hero_deco($info['icon'], $info['title'], $info['desc'], hero_buttons($info, !in_array($type, ['apps'], true))) ?>

    <?php if ($type === 'apps'): ?>
        <div class="apps-grid">
            <?php
            $seen = [];
            foreach (array_merge($nav['sidebar'], $nav['top'], $nav['dock']) as $item):
                if ($item['page'] === 'ung-dung' || isset($seen[$item['page']])) { continue; }
                $seen[$item['page']] = true;
                $p = $pages[$item['page']] ?? null;
            ?>
                <a class="app-tile" href="<?= e(url($item['page'])) ?>">
                    <span class="app-ico"><?= icon($item['icon']) ?></span>
                    <strong><?= e($item['label']) ?></strong>
                    <small><?= e($p['desc'] ?? 'Không gian làm việc 3D của tập đoàn.') ?></small>
                </a>
            <?php endforeach; ?>
        </div>

    <?php elseif ($type === 'ai'): ?>
        <div class="ai-page card">
            <div class="ai-hero">
                <span class="ai-bot lg" aria-hidden="true"><span class="ai-face"><i></i><i></i></span></span>
                <div>
                    <h2><?= e(greeting()) ?>, <?= e($user['name']) ?></h2>
                    <p class="muted">KA AI giúp anh tra cứu số liệu, soạn nội dung và tóm tắt công việc. Bản này đang chạy câu trả lời mẫu; khi kết nối mô hình AI (Cài đặt › KA AI) sẽ trả lời bằng dữ liệu thật.</p>
                </div>
            </div>
            <div class="ai-prompts">
                <?php foreach ([
                    ['trending', 'Doanh thu hôm nay thế nào?'],
                    ['calendar', 'Lịch làm việc hôm nay của tôi?'],
                    ['shield', 'Có gì cần tôi phê duyệt?'],
                    ['megaphone', 'Soạn caption ra mắt serum Q.P mùa Tết'],
                    ['package', 'Sản phẩm nào sắp hết hàng?'],
                    ['users', 'KOC nào bán tốt nhất tháng này?'],
                ] as [$ic, $q]): ?>
                    <button type="button" class="prompt" data-ai-ask="<?= e($q) ?>"><?= icon($ic, 'ico sm') ?><?= e($q) ?></button>
                <?php endforeach; ?>
            </div>
        </div>

    <?php elseif ($type === 'chat'): ?>
        <div class="chat-layout card">
            <aside class="chat-list">
                <div class="chat-search"><?= icon('search', 'ico sm') ?><input type="search" placeholder="Tìm cuộc trò chuyện"></div>
                <?php foreach ([
                    ['# toan-cong-ty', 'Hành chính: Lễ chào cờ 08:00 sáng nay nhé cả nhà', '08:02', 3, true],
                    ['# ban-giam-doc', 'Gia Huy: Em đã gửi đề xuất ngân sách Tết', '08:12', 1, false],
                    ['# ra-mat-serum', 'Thu Hà: Kịch bản live 12.12 xong 80%', '07:55', 0, false],
                    ['# alan-farm', 'Thanh Tùng: Xanh Mart hẹn gặp chiều nay', 'Hôm qua', 0, false],
                    ['Phạm Quốc Bảo', 'Anh duyệt giúp em phiếu PC-1209 ạ', 'Hôm qua', 2, false],
                    ['Lê Thu Hà', 'Dạ em gửi số liệu live tuần trước', 'T2', 0, false],
                ] as [$name, $last, $time, $unread, $act]): ?>
                    <button type="button" class="chat-row <?= $act ? 'active' : '' ?>">
                        <span class="avatar sm"><?= e(mb_substr(ltrim($name, '# '), 0, 1)) ?></span>
                        <span class="chat-meta"><strong><?= e($name) ?></strong><small><?= e($last) ?></small></span>
                        <span class="chat-time"><small><?= e($time) ?></small><?php if ($unread): ?><b><?= (int) $unread ?></b><?php endif; ?></span>
                    </button>
                <?php endforeach; ?>
            </aside>
            <section class="chat-main">
                <header><strong># toan-cong-ty</strong><small>42 thành viên</small>
                    <span class="spacer"></span>
                    <button class="icon-btn" type="button" data-demo="Gọi thoại"><?= icon('phone') ?></button>
                    <button class="icon-btn" type="button" data-demo="Gọi video"><?= icon('video') ?></button>
                </header>
                <div class="chat-messages" data-chat-messages>
                    <div class="msg other"><b>Trần Minh Anh · Hành chính</b>Chào cả nhà, 08:00 sáng nay mình tập trung ở sảnh chính làm Lễ chào cờ đầu tuần nhé.<small>07:30</small></div>
                    <div class="msg other"><b>Lê Thu Hà · KOL/KOC</b>Team live sẽ có mặt đầy đủ ạ 🙌<small>07:41</small></div>
                    <div class="msg me">Cảm ơn mọi người. Tuần này tập trung cho mega sale 12.12 và ra mắt serum Tết. Change or be replaced!<small>07:58</small></div>
                    <div class="msg other"><b>Trần Minh Anh · Hành chính</b>Lễ chào cờ 08:00 sáng nay nhé cả nhà<small>08:02</small></div>
                </div>
                <form class="chat-input" data-chat-form>
                    <button class="icon-btn" type="button" data-demo="Đính kèm tệp"><?= icon('paperclip') ?></button>
                    <input type="text" placeholder="Nhập tin nhắn..." autocomplete="off">
                    <button class="btn-gold icon-only" type="submit" aria-label="Gửi"><?= icon('send') ?></button>
                </form>
            </section>
        </div>

    <?php elseif ($type === 'calendar' && Records::ready()):
        $mon = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['thang'] ?? '')) ? $_GET['thang'] : date('Y-m');
        $first = strtotime($mon . '-01');
        $gridStart = strtotime('-' . ((int) date('N', $first) - 1) . ' day', $first);
        $gridEnd = strtotime('+41 day', $gridStart);
        $evs = Records::rows('events', ['where' => 't.start_at >= ? AND t.start_at < ?', 'params' => [date('Y-m-d', $gridStart), date('Y-m-d', $gridEnd + 86400)], 'order' => 'start_at ASC', 'limit' => 500]);
        $dl = Records::rows('tasks', ['where' => "t.deadline >= ? AND t.deadline < ? AND t.status <> 'Hoàn thành'", 'params' => [date('Y-m-d', $gridStart), date('Y-m-d', $gridEnd + 86400)], 'limit' => 500]);
        $byDay = [];
        foreach ($evs as $ev) { $byDay[date('Y-m-d', strtotime($ev['start_at']))][] = ['events', $ev['id'], date('H:i', strtotime($ev['start_at'])) . ' ' . $ev['title']]; }
        foreach ($dl as $t) { $byDay[date('Y-m-d', strtotime($t['deadline']))][] = ['tasks', $t['id'], 'Hạn: ' . $t['title']]; }
        $today = Records::rows('events', ['where' => 'DATE(t.start_at) = CURDATE()', 'order' => 'start_at ASC', 'limit' => 20]);
        $back = url('lich-lam-viec', ['thang' => $mon]);
    ?>
        <div class="hero-btns" style="margin-top:-4px">
            <a class="btn-gold" href="<?= e(url('ql', ['e' => 'events', 'new' => 1, 'back' => $back])) ?>"><?= icon('plus', 'ico sm') ?> Tạo lịch</a>
            <a class="btn-ghost" href="<?= e(url('ql', ['e' => 'events'])) ?>"><?= icon('calendar', 'ico sm') ?> Danh sách lịch</a><?= data_tag(true) ?>
        </div>
        <div class="grid-2">
            <div class="card">
                <h3 class="card-title"><?= icon('calendar', 'ico sm') ?> Hôm nay, <?= e(vn_weekday()) ?> <?= e(date('d/m/Y')) ?></h3>
                <ul class="timeline">
                    <?php foreach ($today as $ev): ?>
                        <li class="<?= $ev['kind'] === 'Sự kiện' ? 'gold' : 'info' ?>"><time><?= e(date('H:i', strtotime($ev['start_at']))) ?></time><div><a href="<?= e(url('ql', ['e' => 'events', 'id' => $ev['id'], 'back' => $back])) ?>"><strong><?= e($ev['title']) ?></strong></a><small><?= e(trim(($ev['location'] ?? '') . ' · ' . ($ev['attendees'] ?? ''), ' ·')) ?></small></div></li>
                    <?php endforeach; ?>
                    <?php if (!$today): ?><li><div><small class="muted">Hôm nay chưa có lịch.</small></div></li><?php endif; ?>
                </ul>
            </div>
            <div class="card">
                <h3 class="card-title" style="display:flex;align-items:center;gap:10px">
                    <a class="icon-btn" href="<?= e(url('lich-lam-viec', ['thang' => date('Y-m', strtotime('-1 month', $first))])) ?>" aria-label="Tháng trước"><?= icon('arrow-left', 'ico sm') ?></a>
                    Tháng <?= e(date('m/Y', $first)) ?>
                    <a class="icon-btn" href="<?= e(url('lich-lam-viec', ['thang' => date('Y-m', strtotime('+1 month', $first))])) ?>" aria-label="Tháng sau"><?= icon('arrow-right', 'ico sm') ?></a>
                </h3>
                <div class="cal-grid">
                    <?php foreach (['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'] as $d): ?><b><?= $d ?></b><?php endforeach; ?>
                    <?php for ($i = 0; $i < 42; $i++): $ts = strtotime("+$i day", $gridStart); $k = date('Y-m-d', $ts); $items = $byDay[$k] ?? []; ?>
                        <a class="<?= $k === date('Y-m-d') ? 'today ' : '' ?><?= date('m', $ts) !== date('m', $first) ? 'out ' : '' ?><?= $items ? 'has' : '' ?>" href="<?= e(url('ql', ['e' => 'events', 'new' => 1, 'start_at' => $k . 'T09:00', 'back' => $back])) ?>" title="Thêm lịch ngày <?= e(date('d/m', $ts)) ?>">
                            <span class="d"><?= (int) date('j', $ts) ?></span>
                            <?php foreach (array_slice($items, 0, 3) as [$en, $eid, $txt]): ?><i><?= e($txt) ?></i><?php endforeach; ?>
                            <?php if (count($items) > 3): ?><i>+<?= count($items) - 3 ?></i><?php endif; ?>
                        </a>
                    <?php endfor; ?>
                </div>
                <p class="muted" style="font-size:12px;margin:8px 0 0">Bấm vào một ngày để thêm lịch. Lịch hiện cả hạn chót công việc.</p>
            </div>
        </div>

    <?php elseif ($type === 'assign' && Records::ready()): $depts = Records::options('departments'); $projs = Records::options('projects'); ?>
        <form class="card form assign-form" method="post" action="<?= e(url('ql-save')) ?>">
            <?= csrf_field() ?><input type="hidden" name="e" value="tasks"><input type="hidden" name="status" value="Cần làm"><input type="hidden" name="progress" value="0">
            <div class="form-grid">
                <label class="span-2"><span>Tên công việc <b class="req">*</b></span><input type="text" name="title" required placeholder="VD: Chuẩn bị kịch bản livestream 12.12"></label>
                <label><span>Giao cho</span>
                    <select name="assignee" required><option value="">— Chọn người —</option><?php foreach (Users::all(true) as $u): ?><option value="<?= e($u['username']) ?>"><?= e($u['name'] . ' · ' . $u['role']) ?></option><?php endforeach; ?></select>
                </label>
                <label><span>Phòng ban</span>
                    <select name="department_id"><option value="">—</option><?php foreach ($depts as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></select>
                </label>
                <label><span>Hạn hoàn thành</span><input type="datetime-local" name="deadline" value="<?= e(date('Y-m-d\T17:00', strtotime('+2 days'))) ?>"></label>
                <label><span>Mức ưu tiên</span>
                    <select name="priority"><option>Thấp</option><option selected>Bình thường</option><option>Cao</option><option>Khẩn cấp</option></select>
                </label>
                <label class="span-2"><span>Thuộc dự án</span><select name="project_id"><option value="">—</option><?php foreach ($projs as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
                <label class="span-2"><span>Mô tả</span><textarea name="description" rows="4" placeholder="Kết quả cần đạt, tài liệu liên quan..."></textarea></label>
            </div>
            <div class="form-foot">
                <button type="button" class="btn-ghost" data-ai-ask="Gợi ý giúp tôi cách giao việc này rõ ràng hơn"><?= icon('sparkles', 'ico sm') ?> KA AI gợi ý</button>
                <a class="btn-ghost" href="<?= e(url('ql', ['e' => 'tasks'])) ?>">Danh sách công việc</a>
                <button type="submit" class="btn-gold"><?= icon('send', 'ico sm') ?> Giao việc</button>
            </div>
            <p class="muted" style="margin:10px 0 0;font-size:12.5px">Người nhận có thông báo ngay; theo dõi và trao đổi trong trang chi tiết công việc.</p>
        </form>

    <?php elseif ($type === 'notifications' && Records::ready()): $list = Notify::latest(100); ?>
        <div class="hero-btns" style="margin-top:-4px">
            <form method="post" action="<?= e(url('thong-bao-doc')) ?>"><?= csrf_field() ?><button class="btn-ghost" type="submit"><?= icon('check', 'ico sm') ?> Đánh dấu đã đọc tất cả</button></form><?= data_tag(true) ?>
        </div>
        <div class="card list-card">
            <?php foreach ($list as $n): ?>
                <a class="notif-row <?= $n['read_at'] ? '' : 'unread' ?>" href="<?= e(url('thong-bao-mo', ['id' => $n['id']])) ?>"><span class="list-ico"><?= icon($n['icon'] ?: 'bell', 'ico sm') ?></span><span><strong><?= e($n['body']) ?></strong><small><?= e(Notify::ago($n['created_at'])) ?></small></span></a>
            <?php endforeach; ?>
            <?php if (!$list): ?><p class="muted" style="padding:16px">Chưa có thông báo. Khi được giao việc, có đề xuất cần duyệt hoặc bình luận mới, thông báo sẽ hiện ở đây.</p><?php endif; ?>
        </div>

    <?php elseif ($type === 'calendar'): ?>
        <div class="grid-2">
            <div class="card">
                <h3 class="card-title"><?= icon('calendar', 'ico sm') ?> Hôm nay, <?= e(vn_weekday()) ?> <?= e(date('d/m/Y')) ?></h3>
                <ul class="timeline">
                    <?php foreach ([
                        ['08:00', 'Lễ chào cờ đầu tuần', 'Sảnh chính · toàn công ty', 'gold'],
                        ['09:00', 'Họp Ban Giám đốc', 'Phòng họp · 6 người', 'info'],
                        ['11:00', 'Duyệt ngân sách quảng cáo Tết', 'Phòng CEO', ''],
                        ['13:30', 'Review dự án Q.P', 'Phòng họp · Marketing, R&D', 'info'],
                        ['15:00', 'Gặp đối tác Xanh Mart', 'Online · Google Meet', ''],
                        ['20:00', 'Xem livestream serum Q.P', 'TikTok · @thuha.review', ''],
                    ] as [$t, $title, $where, $tone]): ?>
                        <li class="<?= e($tone) ?>"><time><?= e($t) ?></time><div><strong><?= e($title) ?></strong><small><?= e($where) ?></small></div></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="card">
                <h3 class="card-title">Tháng <?= e(date('m/Y')) ?></h3>
                <div class="month">
                    <?php foreach (['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'] as $d): ?><b><?= $d ?></b><?php endforeach; ?>
                    <?php
                    $first = strtotime(date('Y-m-01'));
                    $offset = ((int) date('N', $first)) - 1;
                    $days = (int) date('t');
                    $today = (int) date('j');
                    $events = [3, 8, 12, 15, 20, 24, 31];
                    for ($i = 0; $i < $offset; $i++) { echo '<span></span>'; }
                    for ($d = 1; $d <= $days; $d++) {
                        $cls = ($d === $today ? 'today ' : '') . (in_array($d, $events, true) ? 'has' : '');
                        echo '<span class="' . trim($cls) . '">' . $d . '</span>';
                    }
                    ?>
                </div>
            </div>
        </div>

    <?php elseif ($type === 'assign'): ?>
        <form class="card form assign-form" data-demo-form="Đã giao việc (bản thử nghiệm, chưa lưu vào cơ sở dữ liệu)">
            <div class="form-grid">
                <label class="span-2"><span>Tên công việc</span><input type="text" required placeholder="VD: Chuẩn bị kịch bản livestream 12.12"></label>
                <label><span>Giao cho</span>
                    <select><option>Đỗ Thanh Tùng · Kinh doanh</option><option>Nguyễn Gia Huy · Marketing</option><option>Lê Thu Hà · KOL/KOC</option><option>Hoàng Mai Linh · TMĐT</option><option>Phạm Quốc Bảo · Kế toán</option></select>
                </label>
                <label><span>Phòng ban</span>
                    <select><option>Kinh doanh</option><option>Marketing</option><option>KOL/KOC</option><option>TMĐT</option><option>Tài chính - Kế toán</option><option>Kho & Cung ứng</option></select>
                </label>
                <label><span>Hạn hoàn thành</span><input type="date" value="<?= e(date('Y-m-d', strtotime('+2 days'))) ?>"></label>
                <label><span>Mức ưu tiên</span>
                    <select><option>Bình thường</option><option>Cao</option><option>Khẩn cấp</option></select>
                </label>
                <label class="span-2"><span>Mô tả</span><textarea rows="4" placeholder="Kết quả cần đạt, tài liệu liên quan..."></textarea></label>
            </div>
            <div class="form-foot">
                <button type="button" class="btn-ghost" data-ai-ask="Gợi ý giúp tôi cách giao việc này rõ ràng hơn"><?= icon('sparkles', 'ico sm') ?> KA AI gợi ý</button>
                <button type="submit" class="btn-gold"><?= icon('send', 'ico sm') ?> Giao việc</button>
            </div>
        </form>

    <?php elseif ($type === 'notifications'): ?>
        <div class="card list-card">
            <?php foreach ([
                ['shield', 'Nguyễn Gia Huy gửi đề xuất ngân sách quảng cáo Tết (350 triệu)', '8 phút trước', 'phe-duyet'],
                ['calendar', 'Họp Ban Giám đốc bắt đầu lúc 09:00 tại Phòng họp', '15 phút trước', 'lich-lam-viec'],
                ['cart', '38 đơn Shopee trễ bàn giao vận chuyển', '32 phút trước', 'tmdt'],
                ['users', '@thuha.review đạt 2.410 đơn trong tháng', '1 giờ trước', 'kol-koc'],
                ['wallet', 'Phiếu chi PC-1209 (412,5 triệu) chờ duyệt', 'Hôm qua', 'tai-chinh'],
                ['package', 'Serum dưỡng trắng 30ml chỉ còn 4 ngày bán', 'Hôm qua', 'kho'],
            ] as [$ic, $text, $time, $to]): ?>
                <a class="list-row" href="<?= e(url($to)) ?>"><span class="list-ico"><?= icon($ic, 'ico sm') ?></span><span><?= e($text) ?><small><?= e($time) ?></small></span><?= icon('chevron-right', 'ico sm') ?></a>
            <?php endforeach; ?>
        </div>

    <?php else: ?>
        <?php if (!empty($info['stats'])): ?><?= kpi_row($info['stats']) ?><?php endif; ?>
        <div class="dash-grid">
            <div class="dash-col">
                <?php if (!empty($info['chart'])): $c = $info['chart']; ?>
                    <section class="panel"><?= ph('chart', $c['title'], data_tag(!empty($info['real']))) ?><?= chart_bars($c['labels'], $c['values'], ['labels' => true, 'height' => 240]) ?></section>
                <?php endif; ?>
                <?php if (!empty($info['table'])): ?><?= table_panel($info['table']) ?><?php endif; ?>
                <?php if (!empty($info['side'])): ?><?= list_panel($info['side']) ?><?php endif; ?>
            </div>
            <div class="dash-side">
                <?= ai_side('Trợ lý ' . $info['title'], 'Em có thể tóm tắt số liệu, nhắc việc và soạn báo cáo cho mục ' . $info['title'] . '.', [
                    ['chart', 'Tóm tắt ' . mb_strtolower($info['title']) . ' hôm nay'],
                    ['bulb', 'Đề xuất việc cần ưu tiên'],
                    ['file', 'Soạn báo cáo nhanh'],
                ]) ?>
            </div>
        </div>
    <?php endif; ?>
</div>

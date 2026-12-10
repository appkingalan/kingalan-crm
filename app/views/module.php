<?php
/** @var string $slug @var array $info @var array $nav @var array $pages @var array $user */
$type = $info['type'] ?? 'module';
$cell = static function (string $cell): string {
    ob_start();
    require APP_PATH . '/views/partials/cell.php';
    return (string) ob_get_clean();
};
?>
<section class="page">
    <header class="page-head">
        <span class="page-ico"><?= icon($info['icon']) ?></span>
        <div>
            <nav class="crumbs"><a href="<?= e(url()) ?>">Văn phòng ảo 3D</a> <?= icon('chevron-right', 'ico xs') ?> <span><?= e($info['title']) ?></span></nav>
            <h1><?= e($info['title']) ?></h1>
            <p><?= e($info['desc']) ?></p>
        </div>
        <div class="page-actions">
            <?php if (!in_array($type, ['apps'], true)): ?><span class="sample-tag" title="Số liệu minh hoạ để duyệt giao diện, chưa nối dữ liệu thật">Dữ liệu mẫu</span><?php endif; ?>
            <?php foreach ($info['links'] ?? [] as $label => $target): ?>
                <a class="btn-gold" href="<?= e(url($target)) ?>"><?= icon('link', 'ico sm') ?><?= e($label) ?></a>
            <?php endforeach; ?>
            <?php foreach ($info['actions'] ?? [] as $i => $label): ?>
                <button type="button" class="<?= $i === 0 ? 'btn-gold' : 'btn-ghost' ?>" data-demo="<?= e($label) ?>"><?= $i === 0 ? icon('plus', 'ico sm') : '' ?><?= e($label) ?></button>
            <?php endforeach; ?>
        </div>
    </header>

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
        <?php if (!empty($info['stats'])): ?>
            <div class="stats">
                <?php foreach ($info['stats'] as [$label, $value, $note, $trend]): ?>
                    <div class="stat card">
                        <small><?= e($label) ?></small>
                        <strong><?= e($value) ?></strong>
                        <?php if ($note !== ''): ?><span class="trend <?= e($trend) ?>"><?= e($note) ?></span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="<?= !empty($info['side']) ? 'grid-main' : '' ?>">
            <div class="stack">
                <?php if (!empty($info['chart'])): $c = $info['chart']; $max = max($c['values']) ?: 1; ?>
                    <div class="card">
                        <h3 class="card-title"><?= e($c['title']) ?></h3>
                        <div class="bars">
                            <?php foreach ($c['values'] as $i => $v): ?>
                                <div class="bar"><span class="bar-val"><?= e(rtrim(rtrim(number_format((float) $v, 1, ',', '.'), '0'), ',')) ?></span><i style="height:<?= round($v / $max * 100) ?>%"></i><small><?= e($c['labels'][$i] ?? '') ?></small></div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($info['table'])): $t = $info['table']; ?>
                    <div class="card">
                        <h3 class="card-title"><?= e($t['title']) ?></h3>
                        <div class="table-wrap">
                            <table>
                                <thead><tr><?php foreach ($t['cols'] as $col): ?><th><?= e($col) ?></th><?php endforeach; ?></tr></thead>
                                <tbody>
                                <?php foreach ($t['rows'] as $row): ?>
                                    <tr><?php foreach ($row as $c): ?><td><?= $cell((string) $c) ?></td><?php endforeach; ?></tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($info['side'])): ?>
                <aside class="card side-card">
                    <h3 class="card-title"><?= e($info['side']['title']) ?></h3>
                    <ul class="side-list">
                        <?php foreach ($info['side']['items'] as [$a, $b]): ?>
                            <li><strong><?= e($a) ?></strong><small><?= e($b) ?></small></li>
                        <?php endforeach; ?>
                    </ul>
                </aside>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

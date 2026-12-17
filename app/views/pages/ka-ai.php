<?php
/** @var array $user @var array $info */
$m = Metrics::ecom();
$ready = Ai::ready();
$st = Records::ready() ? Ai::stats(7) : null;
$ideas = Records::ready() && Perm::can('chien-luoc') ? Records::query("SELECT id, title, status, ai_state, ai_at FROM ka_ideas WHERE status IS NULL OR status NOT IN ('Hoàn thành','Huỷ') ORDER BY FIELD(status,'Chờ CEO duyệt','Cần chỉnh sửa','Mới','Đã lập kế hoạch','Đang triển khai'), id DESC LIMIT 6") : [];
$alerts = [];
if (Records::ready()) {
    try {
        $me = $user['username'];
        $n = (int) (Perm::isAdmin() ? Records::scalar("SELECT COUNT(*) FROM ka_approvals WHERE status = 'Chờ duyệt'") : Records::scalar("SELECT COUNT(*) FROM ka_approvals WHERE status = 'Chờ duyệt' AND approver = ?", [$me]));
        if ($n) { $alerts[] = ['shield', $n . ' đề xuất đang chờ anh/chị duyệt.', url('phe-duyet'), 'Duyệt ngay', 'red']; }
        $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE assignee = ? AND status NOT IN ('Hoàn thành','Tạm dừng') AND deadline < NOW()", [$me]);
        if ($n) { $alerts[] = ['tasks', $n . ' việc của anh/chị đã quá hạn.', url('cong-viec'), 'Xem việc', 'red']; }
        if (Perm::can('kho')) {
            $n = (int) Live::stockNumbers()['low'];
            if ($n) {
                $lowRows = Records::query("SELECT p.name, p.sku, (SELECT COALESCE(SUM(m.qty),0) FROM ka_stock_moves m WHERE m.product_id = p.id) stock, COALESCE(p.min_stock,0) min_stock FROM ka_products p
                    WHERE (p.status IS NULL OR p.status = 'Đang bán') HAVING stock <= min_stock ORDER BY stock, p.name LIMIT 8");
                $alerts[] = ['package', $n . ' sản phẩm trong Kho CRM đang dưới mức tồn tối thiểu:', url('ql', ['e' => 'products']), 'Xem kho', 'gold',
                    array_map(static fn ($r) => $r['name'] . ($r['sku'] ? ' · SKU ' . $r['sku'] : '') . ': còn ' . num((float) $r['stock']) . ' (tối thiểu ' . num((float) $r['min_stock']) . ')', $lowRows) + ($n > 8 ? [8 => '… và ' . ($n - 8) . ' sản phẩm khác'] : [])];
            }
        }
        $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE status NOT IN ('Hoàn thành','Tạm dừng') AND deadline < NOW()");
        if ($n && Perm::isManager()) { $alerts[] = ['trending', 'Toàn công ty có ' . $n . ' việc quá hạn.', url('ql', ['e' => 'tasks']), 'Xem', 'gold']; }
    } catch (Throwable) {
    }
}
$agentKey = isset(Agents::LIST[$_GET['agent'] ?? '']) ? (string) $_GET['agent'] : '';
$run = null;
$runs = [];
if (Records::ready()) {
    try {
        $run = isset($_GET['run']) ? Agents::run((int) $_GET['run']) : null;
        $runs = Agents::recent('', 10);
    } catch (Throwable) {
    }
}
$chain = [];
$final = null;
if (Records::ready() && Perm::isManager()) {
    try {
        $chain = Agents::chainStatus();
        $final = Agents::lastOutput('tong-hop', PHP_INT_MAX, 3);
    } catch (Throwable) {
    }
}
$gBoard = [];
$gKpi = null;
if (Records::ready() && Perm::isManager()) {
    try {
        $gBoard = Growth::board();
        $gKpi = Growth::kpi();
    } catch (Throwable) {
    }
}
$prodOpts = Records::ready() ? Records::query("SELECT id, name, brand FROM ka_products WHERE status IS NULL OR status <> 'Ngừng' ORDER BY brand, name LIMIT 300") : [];
// Chia trang thành từng mục riêng (yêu cầu CEO 15/12): Kết luận CEO · Việc cần làm · từng nhóm agent · Chat · Lịch sử
$groups = [];
foreach (Agents::LIST as $k => $a) {
    $groups[$a[3]][$k] = $a;
}
$gSlug = static fn (string $g): string => ['Điều hành' => 'dieu-hanh', 'Bán hàng' => 'ban-hang', 'Khách hàng' => 'khach-hang', 'Marketing' => 'marketing', 'Đội Media' => 'doi-media', 'Vận hành' => 'van-hanh'][$g] ?? 'nhom-' . substr(md5($g), 0, 6);
$gIcon = ['Điều hành' => 'crown', 'Bán hàng' => 'cart', 'Khách hàng' => 'headset', 'Marketing' => 'megaphone', 'Đội Media' => 'video', 'Vận hành' => 'package'];
$tabs = ['ban-tin' => ['file', 'Bản tin sáng (đọc đủ)']];
if ($chain) {
    $tabs['ket-luan'] = ['brain', 'Kết luận cho CEO'];
}
$todoN = count($alerts) + count(array_filter($gBoard, static fn ($g) => $g['status'] === 'Chưa làm'));
$tabs['viec'] = ['check', 'Việc cần làm' . ($todoN ? ' (' . $todoN . ')' : '')];
foreach ($groups as $g => $items) {
    $tabs[$gSlug($g)] = [$gIcon[$g] ?? 'bot', $g];
}
$tabs['chat'] = ['chat', 'Chat điều hành'];
$tabs['lich-su'] = ['clock', 'Lịch sử chạy'];
$focus = $agentKey !== '' ? $agentKey : (string) ($run['agent'] ?? '');
$tab = (string) ($_GET['muc'] ?? '');
if (!isset($tabs[$tab])) {
    $tab = $focus !== '' && isset(Agents::LIST[$focus]) ? $gSlug(Agents::LIST[$focus][3]) : 'ban-tin';
}
?>
<div class="dash">
    <section class="panel agents-head">
        <div><h1 style="margin:0;font-size:22px"><?= icon('brain') ?> AI AGENT KA</h1>
            <p class="muted" style="margin:4px 0 0">Đội <?= count(Agents::LIST) ?> AI Agent TỰ CHẠY mỗi sáng từ 8:00, tự lấy dữ liệu từ CRM, sàn TMĐT, mạng xã hội và Google; agent sau đọc kết quả agent trước, cuối cùng chốt Kết luận cho CEO. <?= $ready ? 'Đã kết nối mô hình AI.' : 'Chưa có khoá AI: Báo cáo sáng, Dự báo tồn kho và Kết luận (bản ghép số liệu) vẫn chạy; các agent khác cần ANTHROPIC_API_KEY trong .env.' ?></p></div>
    </section>
    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>
    <nav class="tabs agent-tabs" aria-label="Các mục AI AGENT KA">
        <?php foreach ($tabs as $tk => [$tic, $tl]): ?><a class="<?= $tk === $tab ? 'on' : '' ?>" href="<?= e(url('ka-ai', ['muc' => $tk])) ?>"><?= icon($tic, 'ico sm') ?> <?= e($tl) ?></a><?php endforeach; ?>
    </nav>

    <?php if ($tab === 'ban-tin'):
        $edDays = [];
        $ed = [];
        $edDay = (string) ($_GET['ngay'] ?? '');
        if (Records::ready()) {
            try {
                $edDays = Agents::editionDays(30);
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $edDay)) {
                    $edDay = $edDays[0] ?? date('Y-m-d');
                }
                $ed = Agents::edition($edDay);
            } catch (Throwable) {
            }
        }
        $edDay = $edDay !== '' ? $edDay : date('Y-m-d');
        $edIdx = array_search($edDay, $edDays, true);
        $edPrev = $edIdx !== false ? ($edDays[$edIdx + 1] ?? null) : ($edDays[0] ?? null);
        $edNext = $edIdx !== false && $edIdx > 0 ? $edDays[$edIdx - 1] : null;
        $wd = ['CN', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'][(int) date('w', strtotime($edDay))];
        // Văn bản agent (thường, không markdown) => dòng tiêu đề in đậm, link bấm được
        $edFmt = static function (string $t): string {
            $html = [];
            foreach (preg_split('/\R/u', trim($t)) as $ln) {
                $x = e($ln);
                $x = preg_replace('~(https?://[^\s<]+)~u', '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', $x);
                $head = trim(explode(':', $ln, 2)[0]);
                $isHead = preg_match('/^\s*(\d+\)|={3}|#+\s)/u', $ln) || (mb_strlen($head) >= 4 && mb_strlen($head) <= 80 && preg_match('/\p{Lu}{3}/u', $head) && mb_strtoupper($head) === $head);
                $html[] = $isHead ? '<b class="ed-h">' . preg_replace('/^#+\s*/', '', $x) . '</b>' : $x;
            }
            return implode("\n", $html);
        }; ?>
        <section class="panel edition" id="ban-tin">
            <div class="ed-top">
                <div><h2 style="margin:0;font-size:20px"><?= icon('file') ?> Bản tin sáng AI AGENT KA</h2>
                    <p class="muted" style="margin:4px 0 0"><?= e($wd) ?>, <?= e(date('d/m/Y', strtotime($edDay))) ?> · <?= count($ed) ?> báo cáo, đọc liền một mạch từ Kết luận cho CEO đến từng agent. Agent chạy theo tuần lấy bản gần nhất trong 7 ngày.</p></div>
                <div class="ed-nav no-print">
                    <?php if ($edPrev): ?><a class="btn-ghost sm" href="<?= e(url('ka-ai', ['muc' => 'ban-tin', 'ngay' => $edPrev])) ?>">‹ Ngày trước</a><?php endif; ?>
                    <form method="get" action="" style="display:inline"><input type="hidden" name="p" value="ka-ai"><input type="hidden" name="muc" value="ban-tin">
                        <select name="ngay" onchange="this.form.submit()" aria-label="Chọn ngày"><?php foreach ($edDays ?: [$edDay] as $d): ?><option value="<?= e($d) ?>"<?= $d === $edDay ? ' selected' : '' ?>><?= e(date('d/m/Y', strtotime($d))) ?></option><?php endforeach; ?></select></form>
                    <?php if ($edNext): ?><a class="btn-ghost sm" href="<?= e(url('ka-ai', ['muc' => 'ban-tin', 'ngay' => $edNext])) ?>">Ngày sau ›</a><?php endif; ?>
                    <button type="button" class="btn-ghost sm" onclick="window.print()"><?= icon('file', 'ico sm') ?> In / lưu PDF</button>
                </div>
            </div>
            <?php if (!$ed): ?>
                <p class="muted">Chưa có báo cáo tự chạy nào ngày này. Chuỗi agent tự chạy mỗi sáng từ 8:00 (mỗi 10 phút một agent), Kết luận cho CEO chạy sau cùng.</p>
            <?php else: ?>
                <nav class="ed-toc no-print" aria-label="Mục lục bản tin"><b>Mục lục:</b>
                    <?php foreach ($ed as $i => $r): ?><a href="#ed-<?= e($r['agent']) ?>"><?= $i + 1 ?>. <?= e(Agents::name($r['agent'])) ?></a><?php endforeach; ?></nav>
                <?php foreach ($ed as $i => $r): ?>
                    <article class="ed-item" id="ed-<?= e($r['agent']) ?>">
                        <h3><?= icon(Agents::LIST[$r['agent']][1] ?? 'bot') ?> <?= $i + 1 ?>. <?= e(Agents::name($r['agent'])) ?>
                            <small class="muted"><?= e(date('H:i d/m', strtotime($r['created_at']))) ?><?= $r['old'] ? ' · bản tuần này' : '' ?></small>
                            <a class="more no-print" href="<?= e(url('ka-ai', ['run' => $r['id']])) ?>">Mở riêng</a></h3>
                        <?php if ($r['status'] === 'error'): ?>
                            <p class="bad"><?= icon('shield', 'ico sm') ?> Lượt chạy lỗi: <?= e((string) $r['error']) ?></p>
                        <?php else: ?>
                            <div class="ed-text"><?= $edFmt((string) $r['output']) ?></div>
                        <?php endif; ?>
                        <a class="ed-up no-print" href="#ban-tin">↑ Lên đầu</a>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($tab === 'viec'): ?>
        <?php // Việc "nhập hàng" kiểu cũ (ghi tắt) => tính lại ngay để ghi rõ sản phẩm, SKU, kho
        if (Perm::isManager() && Settings::get('growth_stock_fix') !== date('Y-m-d') && array_filter($gBoard, static fn ($g) => $g['status'] === 'Chưa làm' && str_starts_with((string) $g['title'], 'Nhập hàng gấp:'))) {
            try { Settings::set('growth_stock_fix', date('Y-m-d')); Growth::watch(true); $gBoard = Growth::board(); } catch (Throwable) {}
        } ?>
        <section class="panel">
            <?= ph('shield', 'Cảnh báo & việc cần chú ý', $alerts ? '<span class="pill red">' . count($alerts) . '</span>' : '') ?>
            <ul class="list alert-list">
                <?php foreach ($alerts as $al): [$ic, $t, $href, $cta, $tone] = $al; ?>
                    <li><?= icon($ic) ?><span class="t" style="white-space:normal"><?= e($t) ?><?php if (!empty($al[5])): ?><ul class="alert-sub"><?php foreach ($al[5] as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul><?php endif; ?></span><a class="pill <?= $tone ?>" href="<?= e($href) ?>"><?= e($cta) ?></a></li>
                <?php endforeach; ?>
                <?php if (!$alerts): ?><li class="muted">Không có cảnh báo nào lúc này.</li><?php endif; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($tab === 'viec' && $gKpi !== null): $gDelta = static fn (float $a, float $b) => $b > 0 ? (($a - $b) >= 0 ? '+' : '') . number_format(($a - $b) / $b * 100, 1, ',', '.') . '%' : '–'; ?>
        <section class="panel growth" id="tang-truong">
            <?= ph('trending', 'Tăng trưởng Q.P: việc anh cần làm hôm nay', '<a class="more" href="' . e(url('ka-ai', ['agent' => 'tang-truong'])) . '#agent-form">Phân tích lại</a>') ?>
            <p class="muted" style="margin-top:0">Mục tiêu: Q.P số 1 bông tẩy trang. Việc do Agent Tăng trưởng giao mỗi sáng (phân tích SKU, lãi, sản phẩm mới, thị trường; không dựa KOL / quảng cáo) và hệ thống theo dõi doanh số mỗi 2 giờ tự thêm khi có biến động. Đánh dấu Đã làm + ghi kết quả để agent đo hiệu quả hôm sau.</p>
            <div class="growth-kpi">
                <div><small>Q.P hôm nay (đến <?= date('H:i') ?>)</small><b><?= vnd((float) $gKpi['today']['rev']) ?></b><em><?= e($gDelta((float) $gKpi['today']['rev'], (float) $gKpi['ysame']['rev'])) ?> so với cùng giờ hôm qua</em></div>
                <div><small>Q.P 7 ngày qua</small><b><?= vnd($gKpi['week']['rev']) ?></b><em><?= e($gDelta($gKpi['week']['rev'], $gKpi['prevWeek']['rev'])) ?> so với 7 ngày trước</em></div>
                <div><small>Việc đã làm 7 ngày</small><b><?= (int) $gKpi['done'] ?>/<?= (int) $gKpi['total'] ?></b><em><?= $gKpi['total'] ? round($gKpi['done'] / $gKpi['total'] * 100) . '% hoàn thành' : 'chưa có việc' ?></em></div>
            </div>
            <?php if (!$gBoard): ?>
                <p class="muted"><?= $ready ? 'Chưa có việc hôm nay. Agent Tăng trưởng chạy mỗi sáng trong chuỗi; bấm "Phân tích lại" để chạy ngay.' : 'Theo dõi doanh số mỗi 2 giờ đang chạy (sẽ thêm việc khi doanh số tụt hoặc sắp hết hàng). Phân tích chiến lược và giao việc hằng ngày cần ANTHROPIC_API_KEY.' ?></p>
            <?php else: ?>
                <ol class="growth-list">
                    <?php foreach ($gBoard as $g): ?>
                        <li class="g-<?= $g['status'] === 'Đã làm' ? 'done' : ($g['status'] === 'Bỏ qua' ? 'skip' : 'todo') ?>">
                            <div class="g-head"><span class="pill <?= (int) $g['priority'] === 1 ? 'red' : ((int) $g['priority'] === 2 ? 'gold' : 'gray') ?>">Ưu tiên <?= (int) $g['priority'] ?></span>
                                <b><?= e($g['title']) ?></b><?= $g['day'] !== date('Y-m-d') ? ' <small class="muted">(từ ' . e(date('d/m', strtotime($g['day']))) . ')</small>' : '' ?><?= $g['source'] === 'theo-doi' ? ' <small class="muted">· theo dõi tự động</small>' : '' ?></div>
                            <?php if ($g['detail']): ?><p><?= nl2br(e((string) $g['detail'])) ?></p><?php endif; ?>
                            <?php if ($g['metric']): ?><p class="muted"><?= icon('target', 'ico sm') ?> Đo bằng: <?= e((string) $g['metric']) ?></p><?php endif; ?>
                            <form method="post" action="<?= e(url('tt-viec')) ?>" class="g-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                                <input type="text" name="note" maxlength="500" placeholder="Kết quả / ghi chú (VD: đã đổi tiêu đề, đơn tăng 20%)" value="<?= e((string) $g['note']) ?>">
                                <?php foreach (Growth::STATUSES as $stt): ?><button class="<?= $g['status'] === $stt ? 'btn-gold' : 'btn-ghost' ?> sm" type="submit" name="status" value="<?= e($stt) ?>"><?= e($stt) ?></button><?php endforeach; ?>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($tab === 'ket-luan' && $chain): ?>
        <section class="panel agent-chain">
            <?= ph('brain', 'Kết luận cho CEO', $final ? '<a class="more" href="' . e(url('ka-ai', ['run' => $final['id']])) . '">' . e(date('H:i d/m', strtotime($final['created_at']))) . '</a>' : '') ?>
            <div class="chain-steps">
                <?php foreach ($chain as $k => [$doneNow, $last]): $stt = $last['status'] ?? ''; $cls = $stt === 'running' ? 'info' : ($doneNow && $stt === 'done' ? 'ok' : ($doneNow && $stt === 'error' ? 'bad' : (Agents::needsKey($k) && !$ready ? 'off' : 'wait'))); ?>
                    <a class="chain-step <?= $cls ?>" href="<?= e($last ? url('ka-ai', ['run' => $last['id']]) : url('ka-ai', ['agent' => $k]) . '#agent-form') ?>" title="<?= e(Agents::AUTO[$k][2]) ?>"><?= icon(Agents::LIST[$k][1], 'ico sm') ?> <?= e(Agents::name($k)) ?>
                        <small><?= ['ok' => 'Xong', 'info' => 'Đang chạy', 'bad' => 'Lỗi', 'off' => 'Cần khoá AI', 'wait' => 'Chờ lượt'][$cls] ?></small></a>
                <?php endforeach; ?>
            </div>
            <?php if ($final): ?>
                <pre class="agent-out" style="max-height:420px"><?= e((string) $final['output']) ?></pre>
                <p style="margin:8px 0 0"><a class="btn-ghost sm" href="<?= e(url('ka-ai', ['muc' => 'ban-tin'])) ?>"><?= icon('file', 'ico sm') ?> Đọc đầy đủ bản tin sáng (tất cả agent)</a></p>
            <?php else: ?>
                <p class="muted">Chưa có kết luận. Chuỗi tự chạy mỗi sáng từ 8:00 (mỗi 10 phút một agent), Kết luận cho CEO chạy sau cùng.</p>
            <?php endif; ?>
            <?php if (Perm::isAdmin()): ?>
                <form method="post" action="<?= e(url('agent-chuoi')) ?>" style="margin-top:10px"><?= csrf_field() ?>
                    <button class="btn-ghost sm" type="submit"><?= icon('refresh', 'ico sm') ?> Chạy lại cả chuỗi ngay</button>
                    <small class="muted"> Mỗi lượt cron (10 phút) một agent, theo thứ tự trên.</small></form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($run): $done = $run['status'] !== 'running'; ?>
        <section class="panel agent-run" id="agent-run">
            <?= ph(Agents::LIST[$run['agent']][1] ?? 'bot', e($run['title'] ?: Agents::name($run['agent'])), '<span class="muted">' . e(date('H:i d/m/Y', strtotime($run['created_at']))) . ($run['ms'] ? ' · ' . num($run['ms'] / 1000, 1) . ' giây' : '') . '</span>') ?>
            <?php if (!$done): ?>
                <p class="muted"><?= icon('sparkles', 'ico sm') ?> Agent đang làm việc (thường 20–90 giây). Trang tự cập nhật khi xong.</p>
                <script>setTimeout(function () { location.reload(); }, 5000);</script>
            <?php elseif ($run['status'] === 'error'): ?>
                <p class="bad"><?= icon('shield', 'ico sm') ?> <?= e((string) $run['error']) ?></p>
            <?php else: ?>
                <pre class="agent-out"><?= e((string) $run['output']) ?></pre>
                <p style="display:flex;gap:8px;flex-wrap:wrap;margin:10px 0 0">
                    <button type="button" class="btn-ghost sm" data-copy-agent><?= icon('file', 'ico sm') ?> Sao chép</button>
                    <a class="btn-ghost sm" href="<?= e(url('ka-ai', ['agent' => $run['agent']])) ?>"><?= icon('refresh', 'ico sm') ?> Chạy lại</a>
                    <?php if ($run['agent'] === 'kich-ban' && Perm::can('marketing')): ?><a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'contents', 'stage' => 'Chờ duyệt'])) ?>"><?= icon('video', 'ico sm') ?> Kịch bản chờ duyệt trong lịch đăng</a><?php endif; ?>
                </p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($agentKey !== ''): [$an, $ai, $ad] = Agents::LIST[$agentKey]; ?>
        <section class="panel agent-form-panel" id="agent-form">
            <?= ph($ai, e($an), '<a class="more" href="' . e(url('ka-ai', ['muc' => $gSlug(Agents::LIST[$agentKey][3])])) . '">Các agent cùng nhóm</a>') ?>
            <p class="muted" style="margin-top:0"><?= e($ad) ?></p>
            <?php if (!Agents::can($agentKey)): ?>
                <p class="muted"><?= icon('lock', 'ico sm') ?> Tài khoản chưa được dùng agent này (số liệu doanh số, quảng cáo, giá vốn chỉ CEO và quản lý).</p>
            <?php elseif ($agentKey === 'cskh'): ?>
                <p>Mở <a href="<?= e(url('tin-nhan-kh')) ?>">Tin nhắn khách hàng</a>, chọn hội thoại rồi bấm <b>AI soạn</b> cạnh nút Gửi: agent đọc hội thoại, bảng giá thật và chính sách để soạn câu trả lời (tư vấn, báo giá, chốt đơn, xin SĐT / địa chỉ). Anh/chị xem lại rồi bấm Gửi.</p>
                <p>Tự động: cứ 10 phút agent đọc các tin khách nhắn chưa được trả lời (24 giờ qua) và <b>soạn sẵn</b> câu trả lời; mở hội thoại là thấy bản nháp trong ô trả lời.</p>
                <p class="muted">Tự GỬI 24/7 không cần người duyệt sẽ bật ở giai đoạn sau, khi Facebook duyệt quyền nhắn tin và TikTok duyệt quyền Customer Service.</p>
            <?php else: ?>
                <form class="form agent-form" method="post" action="<?= e(url('agent-chay')) ?>">
                    <?= csrf_field() ?><input type="hidden" name="agent" value="<?= e($agentKey) ?>">
                    <?php foreach (Agents::fields($agentKey) as [$k, $type, $label, $hint]): ?>
                        <label><span><?= e($label) ?></span>
                            <?php if ($type === 'product'): ?>
                                <select name="<?= e($k) ?>"><option value="">(Không chọn)</option><?php foreach ($prodOpts as $p): ?><option value="<?= (int) $p['id'] ?>"><?= e(($p['brand'] ? $p['brand'] . ' · ' : '') . $p['name']) ?></option><?php endforeach; ?></select>
                            <?php elseif ($type === 'select'): ?>
                                <select name="<?= e($k) ?>"><?php foreach ($hint as $v => $l): ?><option value="<?= e((string) $v) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
                            <?php elseif ($type === 'textarea'): ?>
                                <textarea name="<?= e($k) ?>" rows="<?= $k === 'danh_gia' ? 8 : 3 ?>" placeholder="<?= e($k === 'danh_sach' ? 'VD: Shop bông tẩy trang Ipek, Silcot Official, Jomi...' : (string) $hint) ?>"><?= $k === 'danh_sach' ? e((string) $hint) : '' ?></textarea>
                            <?php elseif ($type === 'number'): ?>
                                <input type="number" step="any" name="<?= e($k) ?>" value="<?= e((string) $hint) ?>">
                            <?php else: ?>
                                <input type="<?= $type === 'date' ? 'date' : 'text' ?>" name="<?= e($k) ?>" <?= $type === 'date' ? 'value="' . e((string) $hint) . '"' : 'placeholder="' . e((string) $hint) . '"' ?>>
                            <?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                    <?php if (Agents::needsKey($agentKey) && !$ready): ?><p class="muted"><?= icon('lock', 'ico sm') ?> Cần khoá AI: <?= e((string) Ai::problem()) ?></p><?php endif; ?>
                    <div><button class="btn-gold" type="submit"<?= Agents::needsKey($agentKey) && !$ready ? ' disabled' : '' ?>><?= icon('sparkles', 'ico sm') ?> Chạy agent</button>
                        <?php if (isset(Agents::AUTO[$agentKey])): ?><small class="muted"> <?= e(Agents::AUTO[$agentKey][2]) ?>, không cần nhập gì. Các ô để trống thì agent tự tìm dữ liệu.</small><?php endif; ?>
                        <?php if ($agentKey === 'doi-thu'): ?><small class="muted"> Danh sách được lưu cho lần quét tự động.</small><?php endif; ?></div>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php foreach ($groups as $g => $items): if ($gSlug($g) !== $tab) { continue; } ?>
        <h3 class="agent-group"><?= e($g) ?> · <?= count($items) ?> agent</h3>
        <div class="agent-grid">
            <?php foreach ($items as $k => [$n, $ic, $d]): $ok = Agents::can($k); ?>
                <a class="panel agent-card<?= $ok ? '' : ' locked' ?><?= $k === $agentKey ? ' on' : '' ?>" href="<?= e($k === 'cskh' && $ok ? url('tin-nhan-kh') : url('ka-ai', ['agent' => $k]) . '#agent-form') ?>">
                    <span class="agent-ic"><?= icon($ic) ?></span>
                    <b><?= e($n) ?></b>
                    <small><?= e($d) ?></small>
                    <?php if (isset(Agents::AUTO[$k]) || $k === 'cskh'): ?><small class="agent-auto"><?= icon('clock', 'ico sm') ?> <?= e($k === 'cskh' ? 'Tự soạn sẵn trả lời mỗi 10 phút' : Agents::AUTO[$k][2]) ?></small><?php endif; ?>
                    <em class="pill <?= !$ok ? 'gray' : (Agents::needsKey($k) && !$ready ? 'gold' : 'green') ?>"><?= !$ok ? 'Chỉ CEO / quản lý' : (Agents::needsKey($k) && !$ready ? 'Cần khoá AI' : 'Sẵn sàng') ?></em>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>

    <?php if ($tab === 'lich-su'): ?>
        <section class="panel">
            <?= ph('clock', 'Việc agent đã làm gần đây') ?>
            <ul class="list">
                <?php foreach ($runs as $r): ?>
                    <li><?= icon(Agents::LIST[$r['agent']][1] ?? 'bot') ?><a class="t" href="<?= e(url('ka-ai', ['run' => $r['id']])) ?>"><?= e($r['title'] ?: Agents::name($r['agent'])) ?></a>
                        <span class="muted"><?= e(date('H:i d/m', strtotime($r['created_at']))) ?></span><?= cell_html(($r['status'] === 'done' ? 'ok' : ($r['status'] === 'error' ? 'bad' : 'info')) . '|' . (['done' => 'Xong', 'error' => 'Lỗi', 'running' => 'Đang chạy'][$r['status']] ?? $r['status'])) ?></li>
                <?php endforeach; ?>
                <?php if (!$runs): ?><li class="muted">Chưa có lượt chạy nào.</li><?php endif; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($tab === 'chat'): ?>
    <div class="row top-ai">
        <section class="hero" style="min-height:0">
            <img src="<?= e(asset('img/art/ai-hero.jpg')) ?>" alt="Trung tâm KA AI: KA Kinh doanh, KA Marketing, KA Tài chính, KA Nhân sự, KA Vận hành" style="width:100%;height:100%;object-fit:cover;display:block">
        </section>
        <section class="panel ai-chat">
            <header class="ai-side-head">
                <img src="<?= e(asset('img/art/robot2.jpg')) ?>" alt="" class="ai-robot" style="width:56px;height:56px">
                <div style="flex:1"><strong>Agent điều hành (chat)</strong>
                    <?php if ($ready): ?><small class="ai-status"><i class="online" style="display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--ok)"></i> Đã kết nối <?= e(Ai::MODEL) ?> · dùng số liệu thật</small>
                    <?php else: ?><small class="ai-status off"><?= icon('lock', 'ico xs') ?> Chưa kết nối mô hình AI: <?= e(Ai::problem()) ?> Em vẫn trả lời các câu hỏi số liệu thường gặp bằng dữ liệu thật.</small><?php endif; ?></div>
                <a class="btn-ghost" href="<?= e(url('ql', ['e' => 'prompts'])) ?>" title="Prompt mẫu đã lưu"><?= icon('sparkles', 'ico sm') ?> Thư viện Prompt</a>
                <button type="button" class="btn-ghost" data-ai-reset title="Bắt đầu cuộc trò chuyện mới"><?= icon('plus', 'ico sm') ?> Mới</button>
            </header>
            <div class="ai-messages" data-ai-inline>
                <div class="msg bot"><?= e(greeting()) ?>, <?= e($user['name']) ?>! Em là AI AGENT KA. Em trả lời bằng số liệu thật và làm việc thay anh/chị: giao việc, đặt lịch họp, lưu tài liệu, gửi thông báo cho đồng nghiệp.
                    <?php if ($m['has']): ?>Hôm nay TMĐT đạt <?= e(vnd($m['revenue_today'])) ?> với <?= num($m['orders_today']) ?> đơn (dữ liệu thật TikTok/Shopee).<?php endif; ?>
                    Anh/chị muốn tổng hợp tình hình kinh doanh, xem lịch, việc cần duyệt hay nhờ em soạn nội dung?</div>
            </div>
            <div class="ai-suggest">
                <button type="button" data-ai-ask="Doanh thu hôm nay thế nào?">Doanh thu hôm nay</button>
                <button type="button" data-ai-ask="Lịch làm việc hôm nay của tôi?">Lịch hôm nay</button>
                <button type="button" data-ai-ask="Có gì cần tôi phê duyệt?">Việc cần duyệt</button>
                <button type="button" data-ai-ask="Sản phẩm nào sắp hết hàng?">Tồn kho</button>
                <button type="button" data-ai-ask="Đặt lịch họp giao ban 9h sáng mai ở phòng họp">Đặt lịch họp</button>
                <button type="button" data-ai-ask="Tạo việc cho tôi: kiểm tra tồn kho bông tẩy trang trước 17h hôm nay">Giao việc</button>
            </div>
            <form class="ai-input" data-ai-form>
                <input type="text" name="q" placeholder="Hỏi hoặc giao việc cho AI AGENT KA, VD: giao chị Vy làm báo cáo công nợ trước 17h mai..." autocomplete="off">
                <button type="submit" class="btn-gold icon-only" aria-label="Gửi"><?= icon('send') ?></button>
            </form>
        </section>
    </div>

    <div class="row c2">
        <section class="panel">
            <?= ph('bot', 'Hoạt động KA AI', data_tag((bool) $st), '(7 ngày qua)') ?>
            <?php if ($st && ($st['questions'] || $st['answers'])): ?>
                <ul class="list">
                    <li><?= icon('chat') ?><span class="t">Câu hỏi đã nhận</span><b><?= num($st['questions']) ?></b></li>
                    <li><?= icon('check') ?><span class="t">Trả lời bằng mô hình AI</span><b><?= num($st['answers']) ?></b></li>
                    <li><?= icon('clock') ?><span class="t">Thời gian trả lời trung bình</span><b><?= $st['ms'] ? num($st['ms'] / 1000, 1) . ' giây' : '—' ?></b></li>
                    <li><?= icon('users') ?><span class="t">Người dùng</span><b><?= num($st['users']) ?></b></li>
                    <li><?= icon('zap') ?><span class="t">Token đã dùng (vào / ra)</span><b><?= num($st['tokens_in']) ?> / <?= num($st['tokens_out']) ?></b></li>
                    <?php if ($st['errors']): ?><li><?= icon('shield') ?><span class="t">Lượt lỗi</span><b><?= num($st['errors']) ?></b></li><?php endif; ?>
                </ul>
            <?php else: ?>
                <p class="muted">Chưa có câu hỏi nào trong 7 ngày qua. Số liệu ở đây được đếm thật từ các lượt hỏi KA AI.</p>
            <?php endif; ?>
        </section>
        <section class="panel">
            <?= ph('bulb', 'Ý tưởng CEO đang xử lý', Perm::can('chien-luoc') ? '<a class="more" href="' . e(url('ql', ['e' => 'ideas', 'new' => 1])) . '">' . icon('plus', 'ico xs') . ' Ý tưởng mới</a>' : '') ?>
            <ul class="list">
                <?php foreach ($ideas as $i): ?>
                    <li><?= icon(Ideas::running($i) ? 'sparkles' : 'bulb') ?><a class="t" href="<?= e(url('y-tuong', ['id' => $i['id']])) ?>"><?= e($i['title']) ?></a><?= cell_html((Records::tone((string) $i['status']) ?? 'info') . '|' . $i['status']) ?></li>
                <?php endforeach; ?>
                <?php if (!$ideas): ?><li class="muted"><?= Perm::can('chien-luoc') ? 'Chưa có ý tưởng nào. Đưa ý tưởng để KA AI phân tích, lập kế hoạch và phân công.' : 'Mục này dành cho tài khoản có quyền Quản trị chiến lược.' ?></li><?php endif; ?>
            </ul>
        </section>
    </div>

    <?= tiles([
        ['ka-ai', 'AI AGENT KA', 'apps'], ['kinh-doanh', 'KA Kinh doanh', 'cart'], ['marketing', 'KA Marketing', 'megaphone'],
        ['tai-chinh', 'KA Tài chính', 'coins'], ['nhan-su', 'KA Nhân sự', 'users'], ['kho', 'KA Vận hành', 'settings'],
        ['tri-thuc', 'Thư viện Prompt', 'book'], ['cong-viec', 'Tự động hóa', 'zap'], ['bao-cao', 'Báo cáo AI', 'chart'], ['cai-dat', 'Cài đặt KA AI', 'settings'],
    ], 'ka-ai') ?>
    <?php endif; ?>
</div>

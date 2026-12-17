<?php
/**
 * MCN/KOL/KOC & Affiliate: số liệu thật lấy thẳng từ TikTok Shop Affiliate (TikTokAffiliate, cron 10 phút).
 * Tab: creator (mặc định) · don (đơn affiliate) · noi-dung (video/live) · mau (mẫu thử) · gui-mau (hàng mẫu đã gửi: ngày giờ, số lượng)
 * · tim (tìm KOC đúng ngành bông tẩy trang trên Creator Marketplace + mời làm affiliate, KocFinder) · cong-viec (công việc mỗi ngày: duyệt mẫu, gửi mẫu, trả lời tin nhắn theo nhân viên, ?ngay=YYYY-MM-DD) · tin-nhan (hộp thư creator) · san-pham.
 * ?creator= mở chi tiết 1 creator, ?c= mở 1 hội thoại. Ảnh / hồ sơ / tin nhắn: TikTokCreators.
 * @var array $info @var array $user
 */
$tab = in_array($_GET['tab'] ?? '', ['don', 'noi-dung', 'mau', 'gui-mau', 'cong-viec', 'tin-nhan', 'san-pham', 'tim'], true) ? $_GET['tab'] : 'creator';
$noPeriod = in_array($tab, ['mau', 'cong-viec', 'tin-nhan', 'san-pham', 'tim'], true);
$ngay = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['ngay'] ?? '')) && strtotime($_GET['ngay']) ? min(strtotime($_GET['ngay'] . ' 00:00'), strtotime('today')) : strtotime('today');
$ky = in_array($_GET['ky'] ?? '', ['0', '7', '30', '90'], true) ? $_GET['ky'] : '30';
$kyOpts = ['0' => 'Hôm nay', '7' => '7 ngày', '30' => '30 ngày', '90' => '90 ngày'];
$q = trim((string) ($_GET['q'] ?? ''));
$type = array_key_exists($_GET['loai'] ?? '', TikTokAffiliate::TYPES) ? $_GET['loai'] : '';
$creator = ltrim(trim((string) ($_GET['creator'] ?? '')), '@');
$pg = max(1, (int) ($_GET['trang'] ?? 1));
$sortKeys = $tab === 'mau' ? TikTokAffiliate::SAMPLE_SORTS : ($tab === 'gui-mau' ? TikTokAffiliate::SHIP_SORTS : TikTokAffiliate::SORTS);
$sort = array_key_exists($_GET['xep'] ?? '', $sortKeys) ? $_GET['xep'] : ($tab === 'mau' ? '' : ($tab === 'gui-mau' ? 'ship' : 'gmv'));
$dir = in_array($_GET['chieu'] ?? '', ['tang', 'giam'], true) ? ($_GET['chieu'] === 'tang' ? 'asc' : 'desc') : '';
$to = time();
$from = $ky === '0' ? strtotime('today') : strtotime('today') - ((int) $ky - 1) * 86400;
$lh = ($_GET['lh'] ?? '') === '1'; // chỉ creator có SĐT / Zalo / email
$f = ['from' => $from, 'to' => $to, 'q' => $q, 'type' => $type, 'creator' => $creator, 'lh' => $lh];
$base = array_filter(['tab' => $tab === 'creator' ? '' : $tab, 'ky' => $ky === '30' ? '' : $ky, 'q' => $q, 'loai' => $type, 'creator' => $creator,
    'xep' => isset($_GET['xep']) ? $sort : '', 'chieu' => $dir === '' ? '' : ($dir === 'asc' ? 'tang' : 'giam'), 'tt' => (string) ($_GET['tt'] ?? ''), 'lh' => $lh ? '1' : ''], static fn ($v) => $v !== '');
$link = static fn (array $set = []) => url('kol-koc', array_filter($set + $base, static fn ($v) => $v !== '' && $v !== null));

$ok = false; $err = '';
try {
    $st = TikTokAffiliate::status();
    $sum = TikTokAffiliate::summary($f);
    $inbox = TikTokCreators::inboxCounts();
    $pendingSamples = TikTokAffiliate::samples('PENDING', '', 1, 1)['total'];
    $affProducts = count(TikTokCreators::products());
    $today = TikTokAffiliate::work(strtotime('today'), strtotime('tomorrow'));
    $ship30 = TikTokAffiliate::shipments(strtotime('today') - 29 * 86400, strtotime('tomorrow'), '', '', 1, 1);
    $ok = true;
} catch (Throwable $e) {
    $err = $e->getMessage();
    $st = ['connected' => false, 'orders_at' => 0, 'errors' => [], 'job' => null];
}
$pager = static function (int $total, int $per) use ($pg, $link): string {
    $pages = (int) ceil($total / $per);
    if ($pages <= 1) { return ''; }
    $out = '<nav class="rec-pager">';
    for ($i = 1; $i <= $pages; $i++) {
        if ($i === 1 || $i === $pages || abs($i - $pg) <= 2) {
            $out .= '<a class="' . ($i === $pg ? 'on' : '') . '" href="' . e($link(['trang' => $i])) . '">' . $i . '</a>';
        } elseif (abs($i - $pg) === 3) {
            $out .= '<span>…</span>';
        }
    }
    return $out . '</nav>';
};
// Tiêu đề cột bấm để xếp: bấm lần 1 giảm dần (chữ: tăng dần), bấm lại đổi chiều
$th = static function (string $label, string $key, string $cls = '') use ($sort, $dir, $link): string {
    $on = $sort === $key && isset($_GET['xep']);
    $text = in_array($key, ['creator', 'product', 'status', 'tracking'], true);
    $cur = $dir !== '' ? $dir : ($text ? 'asc' : 'desc');
    $next = $on ? ($cur === 'asc' ? 'giam' : 'tang') : ($text ? 'tang' : 'giam');
    $arrow = $on ? ($cur === 'asc' ? ' ▲' : ' ▼') : ' <span style="opacity:.35">↕</span>';
    return '<th' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '><a href="' . e($link(['xep' => $key, 'chieu' => $next, 'trang' => null])) . '" style="color:inherit;white-space:nowrap" title="Bấm để xếp tăng / giảm">' . e($label) . $arrow . '</a></th>';
};
$tt = static fn (string $u) => 'https://www.tiktok.com/@' . rawurlencode($u);
$contentUrl = static fn (array $r) => $r['content_type'] === 'VIDEO' && $r['content_id'] !== '' && $r['creator'] !== '' ? 'https://www.tiktok.com/@' . rawurlencode($r['creator']) . '/video/' . rawurlencode($r['content_id']) : '';
// Màu cố định cho từng kiểu nội dung (giống nhau ở mọi biểu đồ)
$typeColor = static fn (string $t): string => ['VIDEO' => '#f2c351', 'LIVE' => '#ff7a59', 'SHOWCASE' => '#4c8dff', 'SHOP' => '#b06bff'][$t] ?? '#9aa6c2';
/** Biểu đồ xu hướng tương tác (Chart.js): nút đổi "Doanh số & đơn" / "Theo kiểu nội dung", tooltip số đầy đủ, bấm chú thích bật/tắt. */
$trend = static function (string $id, array $s, int $height, bool $withCreators) use ($typeColor): string {
    $labels = array_map(static fn ($k) => $s['hourly'] ? sprintf('%02dh', (int) $k) : date('d/m', strtotime($k)), $s['keys']);
    $n = count($labels);
    $pt = $n <= 8 ? 3 : 0;
    $orders = ['type' => 'line', 'label' => 'Số đơn', 'fmt' => 'num', 'yAxisID' => 'y1', 'stack' => 'o', 'data' => $s['orders'], 'borderColor' => '#3ecf8e', 'backgroundColor' => '#3ecf8e', 'borderWidth' => 2.5, 'pointRadius' => $pt, 'order' => 1];
    $main = ['labels' => $labels, 'datasets' => array_values(array_filter([
        ['type' => 'bar', 'label' => 'Doanh số (GMV)', 'fmt' => 'vnd', 'yAxisID' => 'y', 'stack' => 'g', 'data' => $s['gmv'], 'backgroundColor' => 'rgba(242,195,81,.85)', 'hoverBackgroundColor' => '#ffd76a', 'maxBarThickness' => 26, 'order' => 3],
        $orders,
        ['type' => 'line', 'label' => 'Hoa hồng creator', 'fmt' => 'vnd', 'yAxisID' => 'y', 'stack' => 'c', 'data' => $s['comm'], 'borderColor' => '#4c8dff', 'backgroundColor' => '#4c8dff', 'borderWidth' => 2, 'borderDash' => [5, 4], 'pointRadius' => $pt, 'order' => 2],
        $withCreators ? ['type' => 'line', 'label' => 'Creator có đơn', 'fmt' => 'num', 'yAxisID' => 'y1', 'stack' => 'k', 'data' => $s['creators'], 'borderColor' => '#35d0c8', 'backgroundColor' => '#35d0c8', 'borderWidth' => 2, 'pointRadius' => $pt, 'hidden' => true, 'order' => 1] : null,
    ]))];
    $byType = [];
    foreach ($s['types'] as $t => $vals) {
        $byType[] = ['type' => 'bar', 'label' => TikTokAffiliate::typeLabel((string) $t), 'fmt' => 'vnd', 'yAxisID' => 'y', 'stack' => 'types', 'data' => array_values($vals), 'backgroundColor' => $typeColor((string) $t), 'maxBarThickness' => 26, 'order' => 3];
    }
    $byType[] = $orders;
    $sumG = array_sum($s['gmv']); $sumO = array_sum($s['orders']);
    $best = $sumG > 0 ? array_search(max($s['gmv']), $s['gmv'], true) : false;
    $note = money_short($sumG) . ' · ' . num($sumO) . ' đơn · hoa hồng ' . money_short(array_sum($s['comm'])) . ($best !== false ? ' · cao nhất ' . $labels[$best] . ' (' . money_short($s['gmv'][$best]) . ')' : '');
    $main['note'] = $note;
    $types = ['labels' => $labels, 'datasets' => $byType, 'note' => $note];
    return '<header class="bh-head" style="margin-top:-4px"><span class="bh-note" style="margin:0"><span data-kc-note="' . e($id) . '">' . e($note) . '</span></span>'
        . '<nav class="bh-tabs"><button type="button" class="on" data-kc-view="' . e($id) . ':main">Doanh số &amp; đơn</button><button type="button" data-kc-view="' . e($id) . ':types">Theo kiểu nội dung</button></nav></header>'
        . ka_chart($id, ['type' => 'bar', 'views' => ['main' => $main, 'types' => $types], 'options' => ['scales' => [
            'x' => ['stacked' => true, 'ticks' => ['autoSkip' => true]],
            'y' => ['stacked' => true, 'position' => 'left', 'beginAtZero' => true, 'fmt' => 'vnd', 'title' => ['text' => 'Doanh số (đ)']],
            'y1' => ['position' => 'right', 'beginAtZero' => true, 'fmt' => 'num', 'grid' => ['display' => false], 'title' => ['text' => 'Số đơn'], 'ticks' => ['precision' => 0]],
        ]]], $height)
        . '<small class="muted">Rê chuột (hoặc chạm) để xem số từng ' . ($s['hourly'] ? 'giờ' : 'ngày') . ' · bấm chú thích để bật / tắt từng đường.</small>';
};
$btns = '<div class="hero-btns">'
    . '<a class="btn-gold" href="' . e(url('ql', ['e' => 'kols'])) . '">' . icon('users', 'ico sm') . 'Danh sách KOL/KOC</a>'
    . '<a class="btn-ghost" href="' . e(url('ql', ['e' => 'kol_bookings'])) . '">' . icon('video', 'ico sm') . 'Booking & Livestream</a>'
    . '<a class="btn-ghost" href="' . e(url('hoa-hong')) . '">' . icon('coins', 'ico sm') . 'Hoa hồng booking</a>'
    . '<a class="btn-ghost" href="' . e(url('huong-dan', ['m' => 'kol-koc'])) . '">' . icon('help', 'ico sm') . 'Hướng dẫn</a>'
    . data_tag($ok && $st['orders_at'] > 0, 'Dữ liệu thật TikTok Shop') . '</div>';
?>
<div class="dash">
    <?= hero_deco('users', 'MCN/KOL/KOC & Affiliate', 'Creator bán hàng cho shop trên TikTok Shop: đơn, doanh số, hoa hồng, video/live, mẫu thử. Tự cập nhật từ TikTok mỗi 10 phút.', $btns) ?>

    <?php if (!$ok): ?>
        <section class="panel" style="text-align:center;padding:36px"><?= icon('database', 'ico gold') ?><h2>Chưa đọc được dữ liệu</h2><p class="muted"><?= e($err) ?></p></section>
    <?php else: ?>
        <?php if (!$st['connected']): ?>
            <section class="panel"><p style="margin:0"><?= icon('bell', 'ico sm') ?> Chưa kết nối TikTok Shop. Vào <a class="gold" href="<?= e(url('tiktok')) ?>">TikTok Shop</a> bấm "Kết nối TikTok Shop".</p></section>
        <?php endif; ?>
        <?php $flash = flash('kol'); require APP_PATH . '/views/records/_flash.php'; ?>
        <?php foreach ($st['errors'] as $msg): ?>
            <section class="panel" style="border-color:rgba(255,122,89,.5)"><p style="margin:0"><?= icon('bell', 'ico sm') ?> <?= e($msg) ?></p></section>
        <?php endforeach; ?>

        <section class="panel" style="padding:12px 16px">
            <?= ph('bell', 'Các mục cần lưu ý') ?>
            <div class="row c4" style="margin-top:6px">
                <?= kpi('package', 'Yêu cầu hàng mẫu chờ duyệt', num($pendingSamples), '', 'bấm để duyệt / từ chối', true, url('kol-koc', ['tab' => 'mau', 'tt' => 'PENDING'])) ?>
                <?= kpi('chat', 'Tin nhắn từ nhà sáng tạo', num($inbox['unread_convs'] ?? 0), '', num($inbox['unread_msgs'] ?? 0) . ' tin chưa đọc · ' . num($inbox['total'] ?? 0) . ' hội thoại', true, url('kol-koc', ['tab' => 'tin-nhan', 'loc' => 'unread'])) ?>
                <?= kpi('clock', 'Chưa trả lời creator', num($inbox['unreplied'] ?? 0), '', 'tin cuối là của creator', true, url('kol-koc', ['tab' => 'tin-nhan', 'loc' => 'unreplied'])) ?>
                <?= kpi('star', 'Sản phẩm đang mở affiliate', num($affProducts), '', 'hoa hồng công khai cho creator', true, url('kol-koc', ['tab' => 'san-pham'])) ?>
            </div>
            <div class="row c3" style="margin-top:10px">
                <?= kpi('send', 'Hàng mẫu đã gửi hôm nay', $today['ship_units'], '', ($today['ship_pieces'] !== '' ? '= ' . $today['ship_pieces'] . ' · ' : '') . num($today['shipped']) . ' lượt · 30 ngày: ' . num($ship30['sum']['times']) . ' lượt cho ' . num($ship30['sum']['creators']) . ' creator · chờ gửi ' . num($ship30['waiting']), true, url('kol-koc', ['tab' => 'gui-mau'])) ?>
                <?= kpi('check', 'Duyệt KOL/KOC hôm nay', num($today['approved']), '', 'từ chối ' . num($today['rejected']) . ' · xem theo nhân viên', true, url('kol-koc', ['tab' => 'cong-viec'])) ?>
                <?= kpi('chat', 'Tin nhắn đã trả lời hôm nay', num($today['replies']), '', 'cho ' . num($today['reply_convs']) . ' creator · xem theo nhân viên', true, url('kol-koc', ['tab' => 'cong-viec'])) ?>
            </div>
        </section>

        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
            <nav class="tabs">
                <?php foreach (['creator' => 'Creator', 'don' => 'Đơn affiliate', 'noi-dung' => 'Video & Live', 'mau' => 'Mẫu thử', 'gui-mau' => 'Hàng gửi mẫu', 'cong-viec' => 'Công việc mỗi ngày', 'tin-nhan' => 'Tin nhắn' . (($inbox['unread_convs'] ?? 0) ? ' (' . num($inbox['unread_convs']) . ')' : ''), 'san-pham' => 'Sản phẩm affiliate', 'tim' => 'Tìm KOC & mời'] as $k => $l): ?>
                    <a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= e($link(['tab' => $k === 'creator' ? '' : $k, 'trang' => null, 'creator' => in_array($k, ['tin-nhan', 'san-pham', 'mau', 'gui-mau', 'cong-viec', 'tim'], true) ? null : $creator, 'q' => null, 'xep' => null, 'chieu' => null, 'tt' => null])) ?>"><?= e($l) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if (!$noPeriod): ?>
                <nav class="tabs">
                    <?php foreach ($kyOpts as $k => $l): ?>
                        <a class="<?= (string) $k === $ky ? 'on' : '' ?>" href="<?= e($link(['ky' => $k === '30' ? '' : (string) $k, 'trang' => null])) ?>"><?= e($l) ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <small class="muted"><?= $st['orders_at'] ? 'Cập nhật lúc ' . e(date('H:i d/m', $st['orders_at'])) : ($st['job'] ? 'Đang lấy dữ liệu lần đầu từ TikTok…' : 'Chưa lấy được dữ liệu từ TikTok') ?></small>
        </div>

        <?php if ($creator !== '' && !$noPeriod): $pf = TikTokCreators::profiles([$creator])[mb_strtolower($creator)] ?? null;
            $cv = TikTokCreators::conversationOf($creator); ?>
            <section class="panel" style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between">
                <div style="display:flex;gap:14px;align-items:center;min-width:0">
                    <?= TikTokCreators::avatarHtml($pf, $creator, 72) ?>
                    <div style="min-width:0">
                        <b class="gold" style="font-size:18px">@<?= e($creator) ?></b><?= $pf && $pf['nickname'] !== '' ? ' <span class="muted">' . e($pf['nickname']) . '</span>' : '' ?>
                        <a class="more" target="_blank" rel="noopener" href="<?= e($tt($creator)) ?>">Mở kênh TikTok <?= icon('arrow-right', 'ico xs') ?></a>
                        <?= TikTokCreators::contactHtml($pf) ?>
                        <div class="muted" style="font-size:13px;margin-top:4px;display:flex;flex-wrap:wrap;gap:4px 14px">
                            <?php if ($pf): ?>
                                <?php if ($pf['followers'] !== null): ?><span><?= icon('users', 'ico xs') ?> <b><?= num((int) $pf['followers']) ?></b> follower</span><?php endif; ?>
                                <?php if ($pf['gmv30'] !== null): ?><span>GMV 30 ngày (mọi shop) <b><?= money_short((float) $pf['gmv30']) ?></b></span><?php endif; ?>
                                <?php if ($pf['video_gmv'] !== null): ?><span>Video <b><?= money_short((float) $pf['video_gmv']) ?></b></span><?php endif; ?>
                                <?php if ($pf['live_gmv'] !== null): ?><span>Live <b><?= money_short((float) $pf['live_gmv']) ?></b></span><?php endif; ?>
                                <?php if ($pf['avg_video_views'] !== null): ?><span>View TB video <b><?= num((int) $pf['avg_video_views']) ?></b></span><?php endif; ?>
                                <?php if ($pf['avg_live_uv'] !== null): ?><span>Người xem TB live <b><?= num((int) $pf['avg_live_uv']) ?></b></span><?php endif; ?>
                                <?php if ($pf['units_range'] !== ''): ?><span>Đã bán <b><?= e($pf['units_range']) ?></b></span><?php endif; ?>
                                <?php if ($pf['content_count'] !== null): ?><span>Nội dung 30 ngày <b><?= num((int) $pf['content_count']) ?></b></span><?php endif; ?>
                                <?php if ($pf['fulfillment'] !== ''): ?><span>Tỷ lệ hoàn thành mẫu <b><?= e($pf['fulfillment']) ?></b></span><?php endif; ?>
                                <?php if ($pf['mcn'] !== ''): ?><span>MCN <b><?= e($pf['mcn']) ?></b></span><?php endif; ?>
                                <?php if ($pf['level'] !== null): ?><span>Cấp <b><?= (int) $pf['level'] ?></b></span><?php endif; ?>
                                <?php if ($pf['tags'] !== ''): ?><span class="pill gold"><?= e($pf['tags']) ?></span><?php endif; ?>
                            <?php else: ?><span>Hồ sơ TikTok (follower, GMV) sẽ tự cập nhật trong lượt đồng bộ tới.</span><?php endif; ?>
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <?php $km = TikTokAffiliate::kolMap([$creator]); if (isset($km[strtolower($creator)])): ?>
                        <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'kols', 'id' => $km[strtolower($creator)]])) ?>"><?= icon('users', 'ico sm') ?> Hồ sơ KOL nội bộ</a>
                    <?php else: ?>
                        <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'kols', 'new' => 1, 'name' => $pf && $pf['nickname'] !== '' ? $pf['nickname'] . ' (@' . $creator . ')' : $creator, 'platform' => 'TikTok', 'handle' => 'https://www.tiktok.com/@' . $creator, 'followers' => $pf['followers'] ?? '', 'commission' => '', 'status' => ($sum['orders'] ?? 0) ? 'Đang hợp tác' : 'Tiếp cận', 'back' => $_SERVER['REQUEST_URI'] ?? ''])) ?>"><?= icon('user-plus', 'ico sm') ?> Thêm vào danh sách KOL</a>
                    <?php endif; ?>
                    <?php if ($cv): ?><a class="btn-ghost sm" href="<?= e(url('kol-koc', ['tab' => 'tin-nhan', 'c' => $cv['id']])) ?>"><?= icon('chat', 'ico sm') ?> Tin nhắn<?= (int) $cv['unread'] ? ' (' . (int) $cv['unread'] . ')' : '' ?></a><?php endif; ?>
                    <a class="btn-ghost sm" href="<?= e($link(['creator' => null, 'trang' => null])) ?>">Bỏ lọc creator</a>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!$noPeriod): ?>
            <?= kpi_row([
                $creator !== '' ? ['Video / live ra đơn', num(($sum['videos'] ?? 0) + ($sum['lives'] ?? 0)), num($sum['videos'] ?? 0) . ' video · ' . num($sum['lives'] ?? 0) . ' live', 'flat'] : ['Creator có đơn', num($sum['creators'] ?? 0), num($sum['videos'] ?? 0) . ' video · ' . num($sum['lives'] ?? 0) . ' live ra đơn', 'flat'],
                ['Đơn affiliate', num($sum['orders'] ?? 0), num($sum['qty'] ?? 0) . ' sản phẩm' . (($sum['returned'] ?? 0) ? ' · ' . num($sum['returned']) . ' dòng hoàn' : ''), 'flat'],
                ['Doanh số affiliate (GMV)', money_short($sum['gmv'] ?? 0), $kyOpts[$ky] . ', không tính đơn hoàn hết', 'flat'],
                ['Hoa hồng creator', money_short($sum['comm'] ?? 0), 'Đã quyết toán ' . money_short($sum['paid'] ?? 0) . ' · còn lại TikTok ước tính', 'flat'],
            ], ['users', 'cart', 'chart', 'coins']) ?>
        <?php endif; ?>

        <?php if ($tab === 'creator'): ?>
            <?php if ($creator === ''): $series = TikTokAffiliate::series($f); $types = TikTokAffiliate::byType($f);
                $tg = array_sum(array_map(static fn ($r) => (float) $r['gmv'], $types)); ?>
                <div class="row c21">
                    <section class="panel">
                        <?= ph('chart', 'Doanh số affiliate ' . ($series['hourly'] ? 'theo giờ' : 'theo ngày'), data_tag(true), $kyOpts[$ky]) ?>
                        <?= $trend('kol-trend', $series, 280, true) ?>
                    </section>
                    <section class="panel">
                        <?= ph('pie', 'Doanh số theo kiểu nội dung', data_tag(true), $kyOpts[$ky]) ?>
                        <header class="bh-head" style="margin-top:-4px"><span></span><nav class="bh-tabs"><button type="button" class="on" data-kc-view="kol-type:gmv">Doanh số</button><button type="button" data-kc-view="kol-type:orders">Số đơn</button></nav></header>
                        <?php $tl = array_map(static fn ($r) => TikTokAffiliate::typeLabel((string) $r['t']), $types); $tc = array_map(static fn ($r) => $typeColor((string) $r['t']), $types);
                        $ring = static fn (string $label, string $fm, array $vals) => ['labels' => $types ? $tl : ['Chưa có đơn'], 'datasets' => [['label' => $label, 'fmt' => $fm, 'data' => $types ? $vals : [1], 'backgroundColor' => $types ? $tc : ['#22304d'], 'borderColor' => '#0b1428', 'borderWidth' => 3, 'hoverOffset' => 6]]]; ?>
                        <?= ka_chart('kol-type', ['type' => 'doughnut', 'views' => [
                                'gmv' => $ring('Doanh số', 'vnd', array_map(static fn ($r) => round((float) $r['gmv']), $types)) + ['center' => ['big' => money_short($tg), 'small' => 'Doanh số ' . mb_strtolower($kyOpts[$ky])]],
                                'orders' => $ring('Số đơn', 'num', array_map(static fn ($r) => (int) $r['orders'], $types)) + ['center' => ['big' => num((int) ($sum['orders'] ?? 0)), 'small' => 'Đơn ' . mb_strtolower($kyOpts[$ky])]]],
                            'center' => ['big' => money_short($tg), 'small' => 'Doanh số ' . mb_strtolower($kyOpts[$ky])],
                            'options' => ['plugins' => ['legend' => ['position' => 'bottom']]]], 230) ?>
                        <div class="tbl-wrap" style="margin-top:8px"><table class="tbl">
                            <thead><tr><th>Kiểu nội dung</th><th class="num">Doanh số</th><th class="num">Tỷ trọng</th><th class="num">Đơn</th></tr></thead>
                            <tbody>
                            <?php foreach ($types as $i => $r): ?>
                                <tr><td><i style="display:inline-block;width:9px;height:9px;border-radius:50%;background:<?= e($tc[$i]) ?>;margin-right:6px"></i><a href="<?= e($link(['loai' => (string) $r['t'], 'trang' => null])) ?>" style="color:inherit" title="Lọc bảng theo kiểu này"><?= e($tl[$i]) ?></a></td>
                                    <td class="num"><b><?= money_short((float) $r['gmv']) ?></b></td><td class="num"><?= $tg > 0 ? num(100 * (float) $r['gmv'] / $tg, 1) . '%' : '—' ?></td><td class="num"><?= num((int) $r['orders']) ?></td></tr>
                            <?php endforeach; ?>
                            <?php if (!$types): ?><tr><td colspan="4" class="muted" style="text-align:center;padding:12px">Chưa có đơn affiliate trong kỳ.</td></tr><?php endif; ?>
                            </tbody>
                        </table></div>
                    </section>
                </div>
            <?php endif; ?>
            <?php if ($creator !== ''):
                $all = TikTokAffiliate::summary(['from' => 0, 'to' => time() + 86400, 'creator' => $creator]);
                $series = TikTokAffiliate::series($f); $cts = TikTokAffiliate::contents($f, 10);
                $csm = TikTokAffiliate::creatorSamples($creator);
                $cvm = $cv ? array_slice(TikTokCreators::messages((string) $cv['shop_id'], (string) $cv['id'], 6), -6) : []; ?>
                <?php if (!($sum['orders'] ?? 0)): ?>
                    <section class="panel"><p class="muted" style="margin:0">
                        <?= ($all['orders'] ?? 0)
                            ? '@' . e($creator) . ' không có đơn cho shop trong ' . e(mb_strtolower($kyOpts[$ky])) . '. Tổng từ trước tới nay (dữ liệu CRM đã lấy, tối đa 90 ngày): <b>' . num($all['orders']) . ' đơn</b>, doanh số <b>' . money_short($all['gmv']) . '</b>, hoa hồng <b>' . money_short($all['comm']) . '</b>.'
                            : '@' . e($creator) . ' chưa bán đơn nào cho shop (trong 90 ngày CRM đã lấy từ TikTok). Số GMV ở hồ sơ trên là doanh số của creator với mọi shop trên TikTok.' ?>
                    </p></section>
                <?php endif; ?>
                <div class="row c21">
                    <section class="panel">
                        <?= ph('chart', 'Doanh số creator mang về cho shop', data_tag(true), $kyOpts[$ky]) ?>
                        <?= $trend('kol-creator-trend', $series, 240, false) ?>
                        <p style="margin:8px 0 0"><a class="more" href="<?= e($link(['tab' => 'don', 'trang' => null])) ?>">Xem từng đơn của creator <?= icon('arrow-right', 'ico xs') ?></a></p>
                    </section>
                    <section class="panel">
                        <?= ph('chat', 'Tin nhắn với creator', data_tag(true)) ?>
                        <?php if ($cv): ?>
                            <div style="display:flex;flex-direction:column;gap:6px;font-size:13px">
                                <?php foreach ($cvm as $m): ?>
                                    <div style="<?= (int) $m['from_creator'] ? '' : 'text-align:right' ?>"><small class="muted"><?= (int) $m['from_creator'] ? '@' . e($creator) : 'Shop' ?> · <?= e(date('d/m H:i', (int) $m['create_time'])) ?></small><br><?= e(mb_strimwidth(TikTokCreators::preview((string) $m['type'], (string) $m['content']), 0, 160, '…')) ?></div>
                                <?php endforeach; ?>
                                <?php if (!$cvm): ?><span class="muted">Chưa tải nội dung hội thoại, bấm mở để tải.</span><?php endif; ?>
                            </div>
                            <p style="margin:10px 0 0"><a class="btn-gold sm" href="<?= e(url('kol-koc', ['tab' => 'tin-nhan', 'c' => $cv['id']])) ?>"><?= icon('chat', 'ico sm') ?> Mở hội thoại và trả lời<?= (int) $cv['unread'] ? ' (' . (int) $cv['unread'] . ' chưa đọc)' : '' ?></a></p>
                        <?php else: ?>
                            <p class="muted" style="margin:0">Creator này chưa nhắn tin với shop. Khi creator nhắn (hoặc shop nhắn trước trên TikTok), hội thoại sẽ tự hiện ở đây và ở tab Tin nhắn.</p>
                        <?php endif; ?>
                    </section>
                </div>
                <section class="panel">
                    <?= ph('package', 'Yêu cầu mẫu thử của creator', data_tag(true), num(count($csm)) . ' yêu cầu') ?>
                    <div class="tbl-wrap"><table class="tbl">
                        <thead><tr><th>Sản phẩm</th><th class="num">% HH</th><th>Trạng thái</th><th>Hạn</th><th>Vận đơn</th><th>Ngày gửi</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($csm as $r): [$tone, $lab] = TikTokAffiliate::SAMPLE_STATUS[$r['status']] ?? ['gray', $r['status']];
                            $due = $r['status'] === 'PENDING' ? (int) $r['approve_by'] : ($r['status'] === 'AWAITING_SHIPMENT' ? (int) $r['ship_by'] : 0); ?>
                            <tr><td><?= e(mb_strimwidth((string) $r['product_title'], 0, 60, '…')) ?><?= $r['sku_name'] !== '' ? '<br><small class="muted">' . e($r['sku_name']) . '</small>' : '' ?></td>
                                <td class="num"><?= $r['rate'] !== null ? num((float) $r['rate'], 1) . '%' : '—' ?></td>
                                <td><?= cell_html($tone . '|' . $lab) ?></td><td><?= $due ? e(date('d/m H:i', $due)) : '—' ?></td><td><?= e($r['tracking'] ?: '—') ?></td>
                                <td><?= e(date('d/m/Y', strtotime((string) $r['first_seen']))) ?></td>
                                <td style="white-space:nowrap"><?php if ($r['status'] === 'PENDING' && TikTokCreators::canReview($r)): ?>
                                    <form method="post" action="<?= e(url('kol-mau')) ?>" style="display:inline" onsubmit="this.querySelector('button').disabled=true"><?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($r['shop_id']) ?>"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="kq" value="duyet"><input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>"><button class="btn-gold sm" type="submit">Duyệt</button></form>
                                    <a class="btn-ghost sm" href="<?= e(url('kol-koc', ['tab' => 'mau', 'q' => $creator])) ?>">Từ chối…</a>
                                <?php elseif ($r['status'] === 'PENDING'): ?><a class="btn-ghost sm" href="<?= e(TikTokCreators::SAMPLE_CENTER) ?>" target="_blank" rel="noopener">Duyệt trên TikTok</a><br><small class="muted"><?= e(TikTokCreators::reviewNote($r)) ?></small><?php else: ?>—<?php endif; ?></td></tr>
                        <?php endforeach; ?>
                        <?php if (!$csm): ?><tr><td colspan="7" class="muted" style="text-align:center;padding:14px">Creator chưa xin mẫu thử của shop.</td></tr><?php endif; ?>
                        </tbody>
                    </table></div>
                </section>
                <section class="panel">
                    <?= ph('video', 'Video & live ra đơn cho shop', data_tag(true), $kyOpts[$ky]) ?>
                    <div class="tbl-wrap"><table class="tbl">
                        <thead><tr><th>Nội dung</th><th>SKU</th><th class="num">Đơn</th><th class="num">Doanh số</th><th>Đơn đầu – cuối</th></tr></thead>
                        <tbody>
                        <?php foreach ($cts as $r): $cu = $contentUrl($r); ?>
                            <tr><td><?= e(TikTokAffiliate::typeLabel((string) $r['content_type'])) ?><?= $cu !== '' ? ' · <a class="gold" target="_blank" rel="noopener" href="' . e($cu) . '">Xem video</a>' : '' ?></td>
                                <td><?= e(mb_strimwidth((string) $r['skus'], 0, 40, '…')) ?></td><td class="num"><?= num((float) $r['orders']) ?></td><td class="num"><b><?= vnd((float) $r['gmv']) ?></b></td>
                                <td><?= e(date('d/m', (int) $r['first_at'])) ?> – <?= e(date('d/m', (int) $r['last_at'])) ?></td></tr>
                        <?php endforeach; ?>
                        <?php if (!$cts): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:14px">Chưa có video / live nào ra đơn cho shop trong kỳ này.</td></tr><?php endif; ?>
                        </tbody>
                    </table></div>
                </section>
            <?php else: ?>
            <?php $res = TikTokAffiliate::creators($f, $sort, $creator === '' ? $pg : 1, 20, $dir); $km = TikTokAffiliate::kolMap(array_column($res['rows'], 'creator')); $pfs = TikTokCreators::profiles(array_column($res['rows'], 'creator')); ?>
            <form class="panel rec-filter" method="get" action="/">
                <input type="hidden" name="p" value="kol-koc"><?php if ($ky !== '30'): ?><input type="hidden" name="ky" value="<?= e($ky) ?>"><?php endif; ?>
                <label class="rec-search"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm creator, mã đơn, SKU..."></label>
                <select name="loai" onchange="this.form.submit()" aria-label="Kiểu nội dung"><option value="">Kiểu nội dung: tất cả</option>
                    <?php foreach (TikTokAffiliate::TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <select name="xep" onchange="this.form.submit()" aria-label="Xếp theo">
                    <?php foreach (['gmv' => 'Xếp theo doanh số', 'orders' => 'Xếp theo số đơn', 'comm' => 'Xếp theo hoa hồng', 'contents' => 'Xếp theo số video/live', 'last' => 'Đơn mới nhất'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <label style="display:inline-flex;gap:6px;align-items:center;white-space:nowrap"><input type="checkbox" name="lh" value="1" <?= $lh ? 'checked' : '' ?> onchange="this.form.submit()"> Có SĐT / Zalo (<?= num(TikTokCreators::contactCount()) ?>)</label>
                <button class="btn-ghost sm" type="submit">Lọc</button>
                <?php if ($q !== '' || $type !== ''): ?><a class="more" href="<?= e(url('kol-koc', $ky !== '30' ? ['ky' => $ky] : [])) ?>">Xoá lọc</a><?php endif; ?>
            </form>
            <section class="panel">
                <?= ph('trophy', 'Bảng xếp hạng creator', data_tag(true), num($res['total']) . ' creator') ?>
                <div class="tbl-wrap"><table class="tbl rec-tbl">
                    <thead><tr><th>#</th><?= $th('Creator', 'creator') . $th('Follower', 'followers', 'num') . $th('Đơn', 'orders', 'num') . $th('Sản phẩm', 'qty', 'num') . $th('Doanh số', 'gmv', 'num') . $th('Hoa hồng', 'comm', 'num') . $th('% HH', 'rate', 'num') . $th('Video', 'videos', 'num') . $th('Live', 'lives', 'num') . $th('Đơn gần nhất', 'last') ?><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($res['rows'] as $i => $r): $u = (string) $r['creator']; $go = $link(['creator' => $u, 'tab' => '', 'trang' => null, 'q' => null]); ?>
                        <tr data-href="<?= e($go) ?>">
                            <td><?= ($pg - 1) * 20 + $i + 1 ?></td>
                            <?php $pf = $pfs[mb_strtolower($u)] ?? null; ?>
                            <td><a href="<?= e($go) ?>" style="display:inline-flex;gap:9px;align-items:center"><?= TikTokCreators::avatarHtml($pf, $u, 34) ?><span><b>@<?= e($u) ?></b><?= $pf && $pf['nickname'] !== '' ? '<br><small class="muted">' . e(mb_strimwidth((string) $pf['nickname'], 0, 28, '…')) . '</small>' : '' ?></span></a><?= TikTokCreators::contactHtml($pf) ?><?php if (isset($km[strtolower($u)])): ?> <span class="pill green">KOL nội bộ</span><?php endif; ?></td>
                            <td class="num"><?= $pf && $pf['followers'] !== null ? num((int) $pf['followers']) : '—' ?></td>
                            <td class="num"><?= num((float) $r['orders']) ?></td>
                            <td class="num"><?= num((float) $r['qty']) ?></td>
                            <td class="num"><b><?= vnd((float) $r['gmv']) ?></b></td>
                            <td class="num"><?= vnd((float) $r['comm']) ?></td>
                            <td class="num"><?= $r['rate'] !== null ? num((float) $r['rate'], 1) . '%' : '—' ?></td>
                            <td class="num"><?= num((float) $r['videos']) ?></td>
                            <td class="num"><?= num((float) $r['lives']) ?></td>
                            <td><?= e(date('d/m H:i', (int) $r['last_at'])) ?></td>
                            <td><a class="more" target="_blank" rel="noopener" href="<?= e($tt($u)) ?>" onclick="event.stopPropagation()">TikTok</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$res['rows']): ?><tr><td colspan="12" class="muted" style="text-align:center;padding:18px"><?= $st['orders_at'] ? 'Không có đơn affiliate trong kỳ / điều kiện lọc này.' : 'Chưa có dữ liệu affiliate từ TikTok.' ?></td></tr><?php endif; ?>
                    </tbody>
                </table></div>
                <?= $pager($res['total'], 20) ?>
            </section>
            <?php endif; ?>
            <?php if ($creator === ''): $tg = TikTokAffiliate::targets(); ?>
                <section class="panel">
                    <?= ph('target', 'Kế hoạch hợp tác riêng (Target collaboration)', data_tag(true)) ?>
                    <div class="tbl-wrap"><table class="tbl">
                        <thead><tr><th>Tên kế hoạch</th><th>Thời gian</th><th class="num">Creator mời</th><th class="num">Đã lên giỏ</th><th class="num">Đã đăng nội dung</th><th class="num">Sản phẩm</th><th>Mẫu miễn phí</th></tr></thead>
                        <tbody>
                        <?php foreach ($tg as $t): ?>
                            <tr><td><?= e($t['name']) ?></td><td><?= e(date('d/m/Y', (int) $t['start_time'])) ?> – <?= (int) $t['end_time'] > 0 ? e(date('d/m/Y', (int) $t['end_time'])) : 'không hạn' ?></td>
                                <td class="num"><?= num((int) $t['invited']) ?></td><td class="num"><?= num((int) $t['showcase']) ?></td><td class="num"><?= num((int) $t['content_creators']) ?></td>
                                <td class="num"><?= num((int) $t['products']) ?></td><td><?= $t['free_sample'] ? '<span class="pill green">Có</span>' : 'Không' ?></td></tr>
                        <?php endforeach; ?>
                        <?php if (!$tg): ?><tr><td colspan="7" class="muted" style="text-align:center;padding:14px">Chưa có kế hoạch hợp tác riêng đang hiệu lực.</td></tr><?php endif; ?>
                        </tbody>
                    </table></div>
                </section>
            <?php endif; ?>

        <?php elseif ($tab === 'don'): ?>
            <?php $settle = in_array($_GET['qt'] ?? '', ['settled', 'pending', 'returned'], true) ? $_GET['qt'] : ''; $res = TikTokAffiliate::orders($f, $settle, $pg); ?>
            <form class="panel rec-filter" method="get" action="/">
                <input type="hidden" name="p" value="kol-koc"><input type="hidden" name="tab" value="don">
                <?php if ($ky !== '30'): ?><input type="hidden" name="ky" value="<?= e($ky) ?>"><?php endif; ?>
                <?php if ($creator !== ''): ?><input type="hidden" name="creator" value="<?= e($creator) ?>"><?php endif; ?>
                <label class="rec-search"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm creator, mã đơn, SKU..."></label>
                <select name="loai" onchange="this.form.submit()" aria-label="Kiểu nội dung"><option value="">Kiểu nội dung: tất cả</option>
                    <?php foreach (TikTokAffiliate::TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <select name="qt" onchange="this.form.submit()" aria-label="Quyết toán">
                    <?php foreach (['' => 'Quyết toán: tất cả', 'pending' => 'Chưa quyết toán', 'settled' => 'Đã quyết toán', 'returned' => 'Hoàn hàng'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $settle === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <button class="btn-ghost sm" type="submit">Lọc</button>
            </form>
            <section class="panel">
                <?= ph('cart', 'Đơn affiliate', data_tag(true), num($res['total']) . ' dòng SKU') ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Thời gian</th><th>Mã đơn</th><th>Creator</th><th>Nội dung</th><th>SKU</th><th class="num">SL</th><th class="num">Doanh số</th><th class="num">% HH</th><th class="num">Hoa hồng</th><th>Quyết toán</th></tr></thead>
                    <tbody>
                    <?php foreach ($res['rows'] as $r): [$tone, $lab] = $r['returned'] ? ['bad', 'Hoàn hết'] : TikTokAffiliate::settleLabel((string) $r['settlement']); $cu = $contentUrl($r); ?>
                        <tr>
                            <td><?= e(date('d/m H:i', (int) $r['create_time'])) ?></td>
                            <td><?= e($r['order_id']) ?></td>
                            <td><?php if ($r['creator'] !== ''): ?><a class="gold" href="<?= e($link(['creator' => $r['creator'], 'trang' => null])) ?>">@<?= e($r['creator']) ?></a><?php else: ?>—<?php endif; ?></td>
                            <td><?= $cu ? '<a class="more" target="_blank" rel="noopener" href="' . e($cu) . '">' . e(TikTokAffiliate::typeLabel((string) $r['content_type'])) . '</a>' : e(TikTokAffiliate::typeLabel((string) $r['content_type'])) ?></td>
                            <td title="<?= e($r['sku_name']) ?>"><?= e($r['seller_sku'] !== '' ? $r['seller_sku'] : mb_strimwidth((string) $r['sku_name'], 0, 30, '…')) ?></td>
                            <td class="num"><?= num((int) $r['quantity']) ?></td>
                            <td class="num"><?= vnd((float) $r['gmv']) ?></td>
                            <td class="num"><?= $r['rate'] !== null ? num((float) $r['rate'], 1) . '%' : ($r['partner_rate'] !== null ? num((float) $r['partner_rate'], 1) . '% (đối tác)' : '—') ?></td>
                            <td class="num"><?= vnd((float) $r['comm']) ?></td>
                            <td><?= $tone !== '' ? cell_html($tone . '|' . $lab) : e($lab) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$res['rows']): ?><tr><td colspan="10" class="muted" style="text-align:center;padding:18px">Không có đơn affiliate trong kỳ / điều kiện lọc này.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
                <?= $pager($res['total'], 30) ?>
            </section>

        <?php elseif ($tab === 'noi-dung'): ?>
            <?php $rows = TikTokAffiliate::contents($f, 100); ?>
            <form class="panel rec-filter" method="get" action="/">
                <input type="hidden" name="p" value="kol-koc"><input type="hidden" name="tab" value="noi-dung">
                <?php if ($ky !== '30'): ?><input type="hidden" name="ky" value="<?= e($ky) ?>"><?php endif; ?>
                <label class="rec-search"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm creator, SKU..."></label>
                <select name="loai" onchange="this.form.submit()" aria-label="Kiểu nội dung"><option value="">Kiểu nội dung: tất cả</option>
                    <?php foreach (TikTokAffiliate::TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <button class="btn-ghost sm" type="submit">Lọc</button>
            </form>
            <section class="panel">
                <?= ph('video', 'Video & livestream ra đơn', data_tag(true), 'top 100 theo doanh số') ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Creator</th><th>Kiểu</th><th>Nội dung</th><th>SKU bán</th><th class="num">Đơn</th><th class="num">Doanh số</th><th>Đơn đầu – cuối</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): $cu = $contentUrl($r); ?>
                        <tr>
                            <td><a class="gold" href="<?= e($link(['creator' => $r['creator'], 'tab' => '', 'trang' => null])) ?>">@<?= e($r['creator']) ?></a></td>
                            <td><?= e(TikTokAffiliate::typeLabel((string) $r['content_type'])) ?></td>
                            <td><?= $cu ? '<a class="more" target="_blank" rel="noopener" href="' . e($cu) . '">Xem video ' . icon('arrow-right', 'ico xs') . '</a>' : '<span class="muted">' . e($r['content_id']) . '</span>' ?></td>
                            <td><?= e(mb_strimwidth((string) $r['skus'], 0, 50, '…')) ?></td>
                            <td class="num"><?= num((float) $r['orders']) ?></td>
                            <td class="num"><b><?= vnd((float) $r['gmv']) ?></b></td>
                            <td><?= e(date('d/m H:i', (int) $r['first_at'])) ?> – <?= e(date('d/m H:i', (int) $r['last_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?><tr><td colspan="7" class="muted" style="text-align:center;padding:18px">Không có video/live ra đơn trong kỳ này.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
            </section>

        <?php elseif ($tab === 'mau'): ?>
            <?php $sst = array_key_exists($_GET['tt'] ?? '', TikTokAffiliate::SAMPLE_STATUS) ? $_GET['tt'] : ''; $res = TikTokAffiliate::samples($sst, $q, $pg, 20, $sort, $dir, $lh); $cnt = $res['counts']; $pfs = TikTokCreators::profiles(array_column($res['rows'], 'creator')); ?>
            <?= kpi_row([
                ['Chờ duyệt', num($cnt['PENDING'] ?? 0), ($cnt['_agency'] ?? 0) ? num(max(0, ($cnt['PENDING'] ?? 0) - $cnt['_agency'])) . ' duyệt trên CRM · ' . num($cnt['_agency']) . ' qua agency' : 'yêu cầu mẫu mới', 'flat'],
                ['Chờ gửi mẫu', num($cnt['AWAITING_SHIPMENT'] ?? 0), 'đã duyệt, shop cần gửi', 'flat'],
                ['Đang giao / chờ nội dung', num(($cnt['SHIPPED'] ?? 0) + ($cnt['CONTENT_PENDING'] ?? 0)), 'creator sắp đăng video', 'flat'],
                ['Hoàn thành', num($cnt['COMPLETED'] ?? 0), 'đã đăng nội dung', 'flat'],
            ], ['bell', 'package', 'video', 'check']) ?>
            <form class="panel rec-filter" method="get" action="/">
                <input type="hidden" name="p" value="kol-koc"><input type="hidden" name="tab" value="mau">
                <label class="rec-search"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm creator, sản phẩm..."></label>
                <select name="tt" onchange="this.form.submit()" aria-label="Trạng thái"><option value="">Trạng thái: tất cả</option>
                    <?php foreach (TikTokAffiliate::SAMPLE_STATUS as $k => $l): if (!isset($cnt[$k]) && $sst !== $k) { continue; } ?><option value="<?= e($k) ?>" <?= $sst === $k ? 'selected' : '' ?>><?= e($l) ?> (<?= num($cnt[$k] ?? 0) ?>)</option><?php endforeach; ?></select>
                <label style="display:inline-flex;gap:6px;align-items:center;white-space:nowrap"><input type="checkbox" name="lh" value="1" <?= $lh ? 'checked' : '' ?> onchange="this.form.submit()"> Có SĐT / Zalo (<?= num(TikTokCreators::contactCount()) ?>)</label>
                <button class="btn-ghost sm" type="submit">Lọc</button>
            </form>
            <section class="panel">
                <?= ph('package', 'Yêu cầu mẫu thử từ creator', data_tag(true), num($res['total']) . ' yêu cầu') ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><?= $th('Creator', 'creator') . $th('Follower', 'followers', 'num') . $th('GMV 30 ngày', 'gmv', 'num') . $th('Sản phẩm', 'product') . $th('% HH', 'rate', 'num') . $th('Trạng thái', 'status') . $th('Hạn', 'due') . $th('Vận đơn', 'tracking') ?><th>Xử lý</th></tr></thead>
                    <tbody>
                    <?php foreach ($res['rows'] as $r): $lab = TikTokAffiliate::SAMPLE_STATUS[$r['status']] ?? $r['status'];
                        $tone = match (true) { $r['status'] === 'PENDING' || $r['status'] === 'AWAITING_SHIPMENT' => 'warn', $r['status'] === 'COMPLETED' => 'ok', str_contains((string) $r['status'], 'CANCEL') => 'bad', default => 'info' };
                        $due = $r['status'] === 'PENDING' ? (int) $r['approve_by'] : ($r['status'] === 'AWAITING_SHIPMENT' ? (int) $r['ship_by'] : 0); ?>
                        <tr>
                            <td><a href="<?= e(url('kol-koc', ['creator' => $r['creator']])) ?>" style="display:inline-flex;gap:9px;align-items:center"><?= TikTokCreators::avatarHtml($pfs[mb_strtolower((string) $r['creator'])] ?? null, (string) $r['creator'], 34) ?><span><b class="gold">@<?= e($r['creator']) ?></b><?= $r['nickname'] !== '' ? '<br><small class="muted">' . e($r['nickname']) . '</small>' : '' ?></span></a><?= TikTokCreators::contactHtml($pfs[mb_strtolower((string) $r['creator'])] ?? null) ?><?= (int) ($r['thanks_at'] ?? 0) > 1 ? '<small class="muted" style="display:block">✓ Đã tự nhắn cảm ơn ' . e(date('d/m H:i', (int) $r['thanks_at'])) . '</small>' : '' ?></td>
                            <td class="num"><?= $r['followers'] !== null ? num((int) $r['followers']) : '—' ?></td>
                            <td class="num"><?= $r['creator_gmv'] !== null ? money_short((float) $r['creator_gmv']) : '—' ?></td>
                            <td><?= e(mb_strimwidth((string) $r['product_title'], 0, 48, '…')) ?><?= $r['sku_name'] !== '' ? '<br><small class="muted">' . e($r['sku_name']) . '</small>' : '' ?></td>
                            <td class="num"><?= $r['rate'] !== null ? num((float) $r['rate'], 1) . '%' : '—' ?></td>
                            <td><?= cell_html($tone . '|' . $lab) ?></td>
                            <td><?= $due ? e(date('d/m H:i', $due)) : '—' ?></td>
                            <td><?= e($r['tracking'] ?: '—') ?></td>
                            <td style="white-space:nowrap"><?php if ($r['status'] === 'PENDING' && !TikTokCreators::canReview($r)): ?>
                                <a class="btn-ghost sm" href="<?= e(TikTokCreators::SAMPLE_CENTER) ?>" target="_blank" rel="noopener">Duyệt trên TikTok</a>
                                <br><small class="muted"><?= e(TikTokCreators::reviewNote($r)) ?></small>
                            <?php elseif ($r['status'] === 'PENDING'): ?>
                                <form method="post" action="<?= e(url('kol-mau')) ?>" style="display:inline" onsubmit="this.querySelector('button').disabled=true"><?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($r['shop_id']) ?>"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="kq" value="duyet"><button class="btn-gold sm" type="submit">Duyệt</button></form>
                                <details style="display:inline-block"><summary class="btn-ghost sm" style="display:inline-block;cursor:pointer">Từ chối</summary>
                                    <form method="post" action="<?= e(url('kol-mau')) ?>" style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($r['shop_id']) ?>"><input type="hidden" name="id" value="<?= e($r['id']) ?>"><input type="hidden" name="kq" value="tu-choi">
                                        <select name="ly_do" required><option value="">Lý do...</option><?php foreach (TikTokCreators::REJECT_REASONS as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
                                        <button class="btn-ghost sm" type="submit">Gửi từ chối</button></form></details>
                            <?php else: ?>—<?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$res['rows']): ?><tr><td colspan="9" class="muted" style="text-align:center;padding:18px">Chưa có yêu cầu mẫu thử nào<?= $sst !== '' || $q !== '' ? ' khớp điều kiện lọc' : '' ?>.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
                <?= $pager($res['total'], 20) ?>
                <p class="muted" style="margin:8px 0 0;font-size:13px">Bấm Duyệt / Từ chối là gửi thẳng lên TikTok. Yêu cầu do agency (đối tác TAP) gửi thì TikTok chỉ cho duyệt trên <a class="gold" href="<?= e(TikTokCreators::SAMPLE_CENTER) ?>" target="_blank" rel="noopener">Affiliate Center</a>. Gửi hàng mẫu sau khi duyệt làm trên Seller Center; CRM tự cập nhật trạng thái mỗi 30 phút.</p>
            </section>
            <?php $tin = TikTokCreators::thanksText(); ?>
            <section class="panel">
                <?= ph('send', 'Tin nhắn tự gửi khi duyệt mẫu', $tin !== '' ? '<span class="pill green">Đang bật</span>' : '<span class="pill">Đang tắt</span>') ?>
                <p class="muted" style="margin:0 0 8px;font-size:13px">Duyệt mẫu xong (bấm Duyệt trên CRM, hoặc duyệt trên TikTok Seller Center thì trong vòng 10 phút), CRM tự nhắn tin này cho creator trong hộp thư TikTok (mỗi yêu cầu 1 lần; chưa có hội thoại thì tự mở hội thoại mới). Creator nhắn lại SĐT / Zalo / email thì CRM tự ghi vào danh sách dưới tên creator.</p>
                <?php if (Perm::isManager()): ?>
                    <form method="post" action="<?= e(url('kol-mau-tin')) ?>" style="display:flex;flex-direction:column;gap:8px"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
                        <textarea name="text" rows="3" maxlength="2000" placeholder="Để trống = tắt tin nhắn tự động"><?= e($tin) ?></textarea>
                        <div><button class="btn-gold sm" type="submit">Lưu mẫu tin</button></div>
                    </form>
                <?php else: ?><blockquote style="margin:0;white-space:pre-wrap"><?= e($tin !== '' ? $tin : 'Đang tắt') ?></blockquote><?php endif; ?>
            </section>
        <?php elseif ($tab === 'gui-mau'): ?>
            <?php $gst = in_array($_GET['tt'] ?? '', ['dang-giao', 'da-nhan'], true) ? $_GET['tt'] : '';
            $res = TikTokAffiliate::shipments($from, strtotime('tomorrow'), $q, $gst, $pg, 30, $sort, $dir); $sm = $res['sum']; $rt = TikTokAffiliate::realTotals(TikTokAffiliate::shipRows($from, strtotime('tomorrow')));
            $ser = TikTokAffiliate::shipSeries($from, strtotime('tomorrow'));
            $pfs = TikTokCreators::profiles(array_column($res['rows'], 'creator'));
            $lbl = array_map(static fn ($k) => $ser['hourly'] ? $k . 'h' : date('d/m', strtotime($k)), $ser['keys']); ?>
            <?= kpi_row([
                ['Số lượng mẫu đã gửi', $rt['units'], ($rt['pieces'] !== '' ? '= ' . $rt['pieces'] . ' · ' : '') . num($sm['times']) . ' lượt gửi · ' . $kyOpts[$ky], 'flat'],
                ['KOL/KOC nhận mẫu', num($sm['creators']), num($sm['products']) . ' sản phẩm khác nhau', 'flat'],
                ['Đã giao tới creator', num($sm['delivered']), num(max(0, $sm['times'] - $sm['delivered'])) . ' đang trên đường', 'flat'],
                ['Chờ gửi mẫu', num($res['waiting']), 'đã duyệt, shop chưa gửi', 'flat'],
            ], ['send', 'users', 'check', 'clock']) ?>
            <section class="panel">
                <?= ph('chart', 'Số lượng mẫu gửi theo ' . ($ser['hourly'] ? 'giờ' : 'ngày'), data_tag(true), num(array_sum($ser['qty'])) . ' đơn vị hàng') ?>
                <?= ka_chart('kc-ship', ['type' => 'bar', 'data' => ['labels' => $lbl, 'datasets' => [
                    ['type' => 'bar', 'label' => 'Số lượng (đơn vị theo phân loại)', 'fmt' => 'num', 'yAxisID' => 'y', 'data' => $ser['qty'], 'backgroundColor' => 'rgba(242,195,81,.85)', 'hoverBackgroundColor' => '#ffd76a', 'maxBarThickness' => 26, 'order' => 2],
                    ['type' => 'line', 'label' => 'Lượt gửi', 'fmt' => 'num', 'yAxisID' => 'y', 'data' => $ser['times'], 'borderColor' => '#3ecf8e', 'backgroundColor' => '#3ecf8e', 'borderWidth' => 2, 'pointRadius' => count($lbl) <= 8 ? 3 : 0, 'order' => 1],
                ]], 'options' => ['scales' => ['y' => ['beginAtZero' => true, 'fmt' => 'num', 'ticks' => ['precision' => 0]]]]], 220) ?>
            </section>
            <form class="panel rec-filter" method="get" action="/">
                <input type="hidden" name="p" value="kol-koc"><input type="hidden" name="tab" value="gui-mau"><?php if ($ky !== '30'): ?><input type="hidden" name="ky" value="<?= e($ky) ?>"><?php endif; ?>
                <label class="rec-search"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm creator, sản phẩm, mã vận đơn, mã đơn..."></label>
                <select name="tt" onchange="this.form.submit()" aria-label="Giao hàng"><option value="">Giao hàng: tất cả</option><option value="dang-giao" <?= $gst === 'dang-giao' ? 'selected' : '' ?>>Đang trên đường</option><option value="da-nhan" <?= $gst === 'da-nhan' ? 'selected' : '' ?>>Creator đã nhận</option></select>
                <button class="btn-ghost sm" type="submit">Lọc</button>
            </form>
            <section class="panel">
                <?= ph('send', 'Hàng mẫu đã gửi cho KOL/KOC', data_tag(true), num($res['total']) . ' lượt') ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><?= $th('Ngày giờ gửi', 'ship') . $th('Creator', 'creator') . $th('Sản phẩm mẫu', 'product') . $th('Số lượng thực tế', 'qty', 'num') ?><th>Đơn mẫu / vận đơn</th><?= $th('Giao tới', 'deliver') . $th('Trạng thái', 'status') ?></tr></thead>
                    <tbody>
                    <?php foreach ($res['rows'] as $r): $lab = TikTokAffiliate::SAMPLE_STATUS[$r['status']] ?? $r['status'];
                        $tone = match (true) { $r['status'] === 'COMPLETED' => 'ok', str_contains((string) $r['status'], 'CANCEL') => 'bad', default => 'info' };
                        $exact = (int) $r['rts_time'] > 0 || (int) $r['collect_time'] > 0; ?>
                        <tr>
                            <td style="white-space:nowrap"><b><?= e(date('H:i', (int) $r['ship_ts'])) ?></b> <?= e(date('d/m/Y', (int) $r['ship_ts'])) ?><?= !$exact ? '<br><small class="muted" title="Chưa đọc được đơn mẫu; giờ CRM thấy trạng thái chuyển sang Đang giao (sai số ≤ 30 phút)">≈ theo trạng thái</small>' : ((int) $r['collect_time'] > 0 && (int) $r['rts_time'] > 0 ? '<br><small class="muted">ĐVVC lấy ' . e(date('H:i d/m', (int) $r['collect_time'])) . '</small>' : '') ?></td>
                            <td><a href="<?= e(url('kol-koc', ['creator' => $r['creator']])) ?>" style="display:inline-flex;gap:9px;align-items:center"><?= TikTokCreators::avatarHtml($pfs[mb_strtolower((string) $r['creator'])] ?? null, (string) $r['creator'], 30) ?><span><b class="gold">@<?= e($r['creator']) ?></b><?= $r['nickname'] !== '' ? '<br><small class="muted">' . e($r['nickname']) . '</small>' : '' ?></span></a></td>
                            <td><?= e(mb_strimwidth((string) $r['product_title'], 0, 52, '…')) ?><?= $r['sku_name'] !== '' ? '<br><small class="muted">' . e($r['sku_name']) . '</small>' : '' ?></td>
                            <?php $rq = TikTokAffiliate::realQty((int) $r['qty'], (string) $r['sku_name'], (string) $r['product_title']); ?>
                            <td class="num" style="white-space:nowrap"><b><?= e($rq['text']) ?></b><?= $rq['sub'] !== '' ? '<br><small class="muted">' . e($rq['sub']) . '</small>' : '' ?></td>
                            <td><?= $r['order_id'] !== '' ? '<small>' . e($r['order_id']) . '</small>' : '—' ?><?= $r['tracking'] !== '' ? '<br><small class="muted">VĐ ' . e($r['tracking']) . '</small>' : '' ?></td>
                            <td style="white-space:nowrap"><?= (int) $r['deliver_time'] > 0 ? e(date('H:i d/m', (int) $r['deliver_time'])) : '<small class="muted">đang giao</small>' ?></td>
                            <td><?= cell_html($tone . '|' . $lab) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$res['rows']): ?><tr><td colspan="7" class="muted" style="text-align:center;padding:18px">Chưa có hàng mẫu nào gửi đi trong <?= e(mb_strtolower($kyOpts[$ky])) ?><?= $q !== '' || $gst !== '' ? ' khớp điều kiện lọc' : '' ?>.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
                <?= $pager($res['total'], 30) ?>
                <p class="muted" style="margin:8px 0 0;font-size:13px">Lấy từ TikTok Shop: yêu cầu mẫu của creator + đơn mẫu TikTok (giờ shop gửi hàng, số lượng, ngày giao tới), tự cập nhật mỗi 30 phút. Ngày giờ gửi = lúc shop báo sẵn sàng giao trên Seller Center.</p>
            </section>
        <?php elseif ($tab === 'cong-viec'): ?>
            <?php $wk = TikTokAffiliate::work($ngay, $ngay + 86400); $hist = TikTokAffiliate::workDays($ngay, 14); $names = Users::names();
            $isToday = $ngay === strtotime('today'); $dayTxt = $isToday ? 'hôm nay' : 'ngày ' . date('d/m/Y', $ngay); ?>
            <form class="panel rec-filter" method="get" action="/">
                <input type="hidden" name="p" value="kol-koc"><input type="hidden" name="tab" value="cong-viec">
                <a class="btn-ghost sm" href="<?= e(url('kol-koc', ['tab' => 'cong-viec', 'ngay' => date('Y-m-d', $ngay - 86400)])) ?>">‹ Ngày trước</a>
                <label><?= icon('calendar', 'ico sm') ?> <input type="date" name="ngay" value="<?= e(date('Y-m-d', $ngay)) ?>" max="<?= e(date('Y-m-d')) ?>" onchange="this.form.submit()" aria-label="Chọn ngày"></label>
                <?php if (!$isToday): ?><a class="btn-ghost sm" href="<?= e(url('kol-koc', ['tab' => 'cong-viec', 'ngay' => date('Y-m-d', $ngay + 86400)])) ?>">Ngày sau ›</a><a class="btn-gold sm" href="<?= e(url('kol-koc', ['tab' => 'cong-viec'])) ?>">Hôm nay</a><?php endif; ?>
            </form>
            <?= kpi_row([
                ['Duyệt KOL/KOC ' . $dayTxt, num($wk['approved']), 'từ chối ' . num($wk['rejected']) . ' yêu cầu mẫu', 'flat'],
                ['Hàng mẫu đã gửi', $wk['ship_units'], ($wk['ship_pieces'] !== '' ? '= ' . $wk['ship_pieces'] . ' · ' : '') . num($wk['shipped']) . ' lượt · ' . num($wk['ship_creators']) . ' creator', 'flat'],
                ['Tin nhắn đã trả lời', num($wk['replies']), 'cho ' . num($wk['reply_convs']) . ' creator', 'flat'],
                ['Chưa trả lời creator', num($inbox['unreplied'] ?? 0), 'hiện tại, tin cuối là của creator', 'flat'],
            ], ['check', 'send', 'chat', 'clock']) ?>
            <section class="panel">
                <?= ph('users', 'Theo nhân viên · ' . $dayTxt, data_tag(true)) ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Người làm</th><th class="num">Duyệt mẫu</th><th class="num">Từ chối</th><th class="num">Tin nhắn đã gửi</th><th class="num">Creator được trả lời</th></tr></thead>
                    <tbody>
                    <?php foreach ($wk['staff'] as $u => $v): ?>
                        <tr>
                            <td><?= $u === '' ? '<b>Trên TikTok Seller Center</b><br><small class="muted">làm thẳng trên TikTok, TikTok không cho biết tên người làm</small>' : '<b class="gold">' . e($names[$u] ?? $u) . '</b><br><small class="muted">@' . e($u) . ' · làm trên CRM</small>' ?></td>
                            <td class="num"><?= num($v['approved']) ?></td><td class="num"><?= num($v['rejected']) ?></td><td class="num"><?= num($v['replies']) ?></td><td class="num"><?= num($v['convs']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$wk['staff']): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:18px">Chưa có thao tác duyệt mẫu hay trả lời tin nhắn nào <?= e($dayTxt) ?>.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
                <p class="muted" style="margin:8px 0 0;font-size:13px">Gửi hàng mẫu làm trên Seller Center nên không có tên người gửi. Muốn có tên nhân viên ở cột Duyệt / Tin nhắn: duyệt mẫu và trả lời creator ngay trong CRM (tab Mẫu thử, Tin nhắn).</p>
            </section>
            <?php $dShip = TikTokAffiliate::shipments($ngay, $ngay + 86400, '', '', 1, 500, 'ship', 'asc')['rows'];
            $dRep = TikTokAffiliate::replyList($ngay, $ngay + 86400); $dRev = TikTokAffiliate::reviewList($ngay, $ngay + 86400);
            $byCr = [];
            foreach ($dShip as $r) {
                $k = (string) $r['creator'];
                $byCr[$k] ??= ['creator' => $k, 'nickname' => (string) $r['nickname'], 'qty' => 0, 'times' => 0, 'items' => []];
                $byCr[$k]['qty'] += TikTokAffiliate::realQty((int) $r['qty'], (string) $r['sku_name'], (string) $r['product_title'])['units'];
                $byCr[$k]['times']++;
                $byCr[$k]['items'][] = $r;
            }
            uasort($byCr, static fn ($a, $b) => $b['qty'] <=> $a['qty'] ?: strcmp($a['creator'], $b['creator']));
            $pfs = TikTokCreators::profiles(array_merge(array_keys($byCr), array_column($dRep, 'username'), array_column($dRev, 'creator')));
            $who = static fn (string $u) => $u === '' ? 'Trên TikTok' : ($names[$u] ?? $u);
            $crCell = static fn (string $u, string $nick = '') => '<a href="' . e(url('kol-koc', ['creator' => $u])) . '" style="display:inline-flex;gap:9px;align-items:center">' . TikTokCreators::avatarHtml($pfs[mb_strtolower($u)] ?? null, $u, 30)
                . '<span><b class="gold">@' . e($u) . '</b>' . (($nick !== '' ? $nick : (string) ($pfs[mb_strtolower($u)]['nickname'] ?? '')) !== '' ? '<br><small class="muted">' . e($nick !== '' ? $nick : (string) $pfs[mb_strtolower($u)]['nickname']) . '</small>' : '') . '</span></a>'; ?>
            <section class="panel" id="ct-gui">
                <?= ph('send', 'Gửi mẫu ' . $dayTxt . ': gửi cho ai, bao nhiêu', data_tag(true), num(count($byCr)) . ' creator · ' . $wk['ship_units'] . ($wk['ship_pieces'] !== '' ? ' = ' . $wk['ship_pieces'] : '')) ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Creator nhận mẫu</th><th>Sản phẩm mẫu · số lượng · giờ gửi</th><th class="num">Tổng số lượng</th></tr></thead>
                    <tbody>
                    <?php foreach ($byCr as $c): ?>
                        <tr>
                            <td><?= $crCell($c['creator'], $c['nickname']) ?></td>
                            <td><?php foreach ($c['items'] as $i => $r): ?><div<?= $i ? ' style="margin-top:6px"' : '' ?>><?php $rq = TikTokAffiliate::realQty((int) $r['qty'], (string) $r['sku_name'], (string) $r['product_title']); ?><b class="gold"><?= e($rq['text']) ?></b><?= $rq['sub'] !== '' ? ' <small>(' . e($rq['sub']) . ')</small>' : '' ?> · <?= e(mb_strimwidth((string) $r['product_title'], 0, 60, '…')) ?><?= $r['sku_name'] !== '' ? ' <small class="muted">— ' . e($r['sku_name']) . '</small>' : '' ?><br><small class="muted">gửi <?= e(date('H:i', (int) $r['ship_ts'])) ?><?= $r['tracking'] !== '' ? ' · VĐ ' . e($r['tracking']) : '' ?><?= (int) $r['deliver_time'] > 0 ? ' · đã nhận ' . e(date('H:i d/m', (int) $r['deliver_time'])) : '' ?></small></div><?php endforeach; ?></td>
                            <td class="num"><b><?= e(TikTokAffiliate::realTotals($c['items'])['units']) ?></b><?= ($pcs = TikTokAffiliate::realTotals($c['items'])['pieces']) !== '' ? '<br><small class="muted">= ' . e($pcs) . '</small>' : '' ?><?= $c['times'] > 1 ? '<br><small class="muted">' . num($c['times']) . ' lượt</small>' : '' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$byCr): ?><tr><td colspan="3" class="muted" style="text-align:center;padding:18px">Không gửi mẫu nào <?= e($dayTxt) ?>.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
            </section>
            <section class="panel" id="ct-tin">
                <?= ph('chat', 'Tin nhắn đã trả lời ' . $dayTxt, data_tag(true), num(count($dRep)) . ' creator · ' . num($wk['replies']) . ' tin') ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Creator</th><th class="num">Số tin đã gửi</th><th>Người trả lời</th><th>Giờ</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($dRep as $r): $st = array_filter(explode(',', (string) $r['staff'])); ?>
                        <tr>
                            <td><?= $r['username'] !== '' ? $crCell((string) $r['username']) : '<span class="muted">(chưa rõ creator)</span>' ?></td>
                            <td class="num"><b><?= num((int) $r['n']) ?></b></td>
                            <td><?= e(implode(', ', array_merge(array_map($who, $st), (int) $r['on_tiktok'] > 0 ? ['Trên TikTok'] : []))) ?></td>
                            <td style="white-space:nowrap"><?= e(date('H:i', (int) $r['first_at'])) ?><?= (int) $r['last_at'] !== (int) $r['first_at'] ? ' – ' . e(date('H:i', (int) $r['last_at'])) : '' ?></td>
                            <td><a class="btn-ghost sm" href="<?= e(url('kol-koc', ['tab' => 'tin-nhan', 'c' => $r['conv_id']])) ?>">Xem hội thoại</a></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$dRep): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:18px">Không có tin nhắn trả lời creator nào <?= e($dayTxt) ?>.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
            </section>
            <section class="panel" id="ct-duyet">
                <?= ph('check', 'Duyệt / từ chối mẫu ' . $dayTxt, data_tag(true), num(count($dRev)) . ' yêu cầu') ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Giờ</th><th>Creator</th><th>Sản phẩm</th><th>Kết quả</th><th>Người duyệt</th></tr></thead>
                    <tbody>
                    <?php foreach ($dRev as $r): ?>
                        <tr>
                            <td><?= e(date('H:i', (int) $r['review_at'])) ?></td>
                            <td><?= $crCell((string) $r['creator'], (string) $r['nickname']) ?></td>
                            <td><?= e(mb_strimwidth((string) $r['product_title'], 0, 56, '…')) ?><?= $r['sku_name'] !== '' ? '<br><small class="muted">' . e($r['sku_name']) . '</small>' : '' ?></td>
                            <td><?= cell_html((int) $r['is_reject'] ? 'bad|Từ chối' : 'ok|Đã duyệt') ?></td>
                            <td><?= e($who((string) $r['approved_by'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$dRev): ?><tr><td colspan="5" class="muted" style="text-align:center;padding:18px">Không duyệt / từ chối yêu cầu mẫu nào <?= e($dayTxt) ?> (CRM ghi giờ duyệt từ 13/12/2026).</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
            </section>
            <section class="panel">
                <?= ph('calendar', '14 ngày gần nhất', data_tag(true), 'bấm vào số để xem chi tiết ngày đó') ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Ngày</th><th class="num">Duyệt</th><th class="num">Từ chối</th><th class="num">Lượt gửi mẫu</th><th class="num">Số lượng thực tế</th><th class="num">Tin nhắn đã trả lời</th><th class="num">Creator được trả lời</th></tr></thead>
                    <tbody>
                    <?php foreach ($hist as $h): ?>
                        <tr<?= $h['day'] === $ngay ? ' style="background:rgba(242,195,81,.08)"' : '' ?>>
                            <td><a class="gold" href="<?= e(url('kol-koc', ['tab' => 'cong-viec', 'ngay' => date('Y-m-d', $h['day'])])) ?>"><?= e(['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'][(int) date('w', $h['day'])] . ' ' . date('d/m', $h['day'])) ?></a></td>
                            <?php $dl = static fn (string $a, string $v) => '<a class="gold" href="' . e(url('kol-koc', ['tab' => 'cong-viec', 'ngay' => date('Y-m-d', $h['day'])]) . '#' . $a) . '" title="Xem chi tiết">' . $v . '</a>'; ?>
                            <td class="num"><?= $dl('ct-duyet', num($h['approved'])) ?></td><td class="num"><?= $dl('ct-duyet', num($h['rejected'])) ?></td><td class="num"><?= $dl('ct-gui', num($h['shipped'])) ?></td><td class="num"><b><?= $dl('ct-gui', e($h['ship_units'])) ?></b><?= $h['ship_pieces'] !== '' ? '<br><small class="muted">= ' . e($h['ship_pieces']) . '</small>' : '' ?></td><td class="num"><?= $dl('ct-tin', num($h['replies'])) ?></td><td class="num"><?= $dl('ct-tin', num($h['reply_convs'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            </section>
        <?php elseif ($tab === 'tin-nhan'): ?>
            <?php $loc = in_array($_GET['loc'] ?? '', ['unread', 'unreplied'], true) ? $_GET['loc'] : ''; $cid = (string) ($_GET['c'] ?? '');
            $res = TikTokCreators::conversations($loc, $q, $pg); $pfs = TikTokCreators::profiles(array_column($res['rows'], 'username'));
            $cur = $cid !== '' ? TikTokCreators::conversation($cid) : null; $ilink = static fn (array $set) => url('kol-koc', array_filter($set + ['tab' => 'tin-nhan', 'loc' => $loc, 'q' => $q], static fn ($v) => $v !== '' && $v !== null)); ?>
            <style>
                .kol-inbox { display: grid; grid-template-columns: minmax(260px, 360px) 1fr; gap: 14px; align-items: start; }
                @media (max-width: 860px) { .kol-inbox { grid-template-columns: 1fr; } .kol-inbox.has-c .kol-list-pane { display: none; } .kol-inbox:not(.has-c) .kol-chat-pane { display: none; } }
            </style>
            <div class="kol-inbox<?= $cur ? ' has-c' : '' ?>">
                <section class="panel kol-list-pane" style="padding:0;overflow:hidden">
                    <form method="get" action="/" style="display:flex;gap:6px;padding:10px;border-bottom:1px solid var(--line-soft);flex-wrap:wrap">
                        <input type="hidden" name="p" value="kol-koc"><input type="hidden" name="tab" value="tin-nhan">
                        <label class="rec-search" style="flex:1;min-width:150px"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm creator, nội dung..."></label>
                        <select name="loc" onchange="this.form.submit()" aria-label="Lọc hội thoại">
                            <?php foreach (['' => 'Tất cả (' . num($inbox['total'] ?? 0) . ')', 'unread' => 'Chưa đọc (' . num($inbox['unread_convs'] ?? 0) . ')', 'unreplied' => 'Chưa trả lời (' . num($inbox['unreplied'] ?? 0) . ')'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $loc === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                    </form>
                    <ul class="list" style="margin:0;padding:0">
                        <?php foreach ($res['rows'] as $r): $u = (string) $r['username']; ?>
                            <li style="padding:0;<?= $cid === $r['id'] ? 'background:rgba(242,195,81,.08)' : '' ?>">
                                <a href="<?= e($ilink(['c' => $r['id'], 'trang' => $pg > 1 ? $pg : null])) ?>" style="display:flex;gap:10px;align-items:center;padding:10px 12px;width:100%;min-width:0">
                                    <?= TikTokCreators::avatarHtml($pfs[mb_strtolower($u)] ?? null, $u, 40) ?>
                                    <span style="flex:1;min-width:0">
                                        <span style="display:flex;justify-content:space-between;gap:6px"><b style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">@<?= e($u) ?></b><small class="muted" style="flex:none"><?= (int) $r['last_time'] ? e(date((int) $r['last_time'] > strtotime('today') ? 'H:i' : 'd/m', (int) $r['last_time'])) : '' ?></small></span>
                                        <small class="muted" style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= $r['last_from_creator'] ? '' : 'Bạn: ' ?><?= e($r['last_text'] !== '' ? $r['last_text'] : '…') ?></small>
                                    </span>
                                    <?php if ((int) $r['unread'] > 0): ?><span class="pill red" style="flex:none"><?= num((int) $r['unread']) ?></span><?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                        <?php if (!$res['rows']): ?><li class="muted" style="padding:16px">Chưa có hội thoại<?= $loc !== '' || $q !== '' ? ' khớp điều kiện lọc' : ' nào (tự cập nhật từ TikTok mỗi 10 phút)' ?>.</li><?php endif; ?>
                    </ul>
                    <?= $pager($res['total'], 30) ?>
                </section>
                <section class="panel kol-chat-pane" style="padding:0;overflow:hidden">
                    <?php if ($cur): $cpf = TikTokCreators::profiles([$cur['username']])[mb_strtolower((string) $cur['username'])] ?? null; $msgs = TikTokCreators::messages((string) $cur['shop_id'], (string) $cur['id']); ?>
                        <header style="display:flex;gap:12px;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid var(--line-soft);flex-wrap:wrap">
                            <a href="<?= e(url('kol-koc', ['creator' => $cur['username']])) ?>" style="display:flex;gap:10px;align-items:center"><?= TikTokCreators::avatarHtml($cpf, (string) $cur['username'], 42) ?>
                                <span><b class="gold">@<?= e($cur['username']) ?></b><?= $cpf && $cpf['nickname'] !== '' ? '<br><small class="muted">' . e($cpf['nickname']) . ($cpf['followers'] !== null ? ' · ' . num((int) $cpf['followers']) . ' follower' : '') . '</small>' : '' ?><?= TikTokCreators::contactHtml($cpf) ?></span></a>
                            <div style="display:flex;gap:6px;flex-wrap:wrap">
                                <form method="post" action="<?= e(url('kol-tai')) ?>"><?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($cur['shop_id']) ?>"><input type="hidden" name="conv" value="<?= e($cur['id']) ?>"><button class="btn-ghost sm" type="submit"><?= icon('download', 'ico sm') ?> Tải tin mới / cũ hơn</button></form>
                                <?php if ((int) $cur['unread'] > 0): ?><form method="post" action="<?= e(url('kol-doc')) ?>"><?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($cur['shop_id']) ?>"><input type="hidden" name="conv" value="<?= e($cur['id']) ?>"><button class="btn-ghost sm" type="submit"><?= icon('check', 'ico sm') ?> Đánh dấu đã đọc</button></form><?php endif; ?>
                                <a class="btn-ghost sm" href="<?= e($ilink(['c' => null])) ?>">Đóng</a>
                            </div>
                        </header>
                        <div class="kol-chat" style="display:flex;flex-direction:column;gap:8px;padding:14px 16px;max-height:560px;overflow-y:auto" id="kolChat">
                            <?php $day = ''; foreach ($msgs as $m): $c = json_decode((string) $m['content'], true) ?: []; $mine = !(int) $m['from_creator']; $t = (string) $m['type'];
                                if (date('Y-m-d', (int) $m['create_time']) !== $day): $day = date('Y-m-d', (int) $m['create_time']); ?>
                                    <div class="muted" style="text-align:center;font-size:12px;margin:6px 0"><?= e(date('d/m/Y', (int) $m['create_time'])) ?></div>
                                <?php endif; ?>
                                <?php if (in_array($t, ['SYSTEM', 'NOTIFICATION'], true)): ?>
                                    <div class="muted" style="text-align:center;font-size:12px;padding:2px 30px"><?= nl2br(e((string) ($c['content'] ?? ''))) ?></div>
                                <?php else: ?>
                                    <div style="display:flex;<?= $mine ? 'justify-content:flex-end' : '' ?>">
                                        <div style="max-width:78%;padding:9px 12px;border-radius:14px;<?= $mine ? 'background:rgba(242,195,81,.16);border:1px solid rgba(242,195,81,.35)' : 'background:rgba(255,255,255,.05);border:1px solid var(--line-soft)' ?>">
                                            <?php if ($t === 'IMAGE' || $t === 'EMOTICONS'): ?>
                                                <a href="<?= e((string) ($c['url'] ?? '')) ?>" target="_blank" rel="noopener"><img src="<?= e((string) ($c['url'] ?? '')) ?>" alt="Ảnh" loading="lazy" style="max-width:220px;max-height:220px;border-radius:8px;display:block"></a>
                                            <?php elseif ($t === 'TEXT'): ?>
                                                <div style="white-space:pre-wrap;word-break:break-word"><?= e((string) ($c['content'] ?? '')) ?></div>
                                            <?php else: ?>
                                                <div><?= icon($t === 'PRODUCT_CARD' || $t === 'CRM_TEXT_WITH_PRODUCTS_CARD' ? 'package' : ($t === 'FREE_SAMPLE_CARD' ? 'package' : 'star'), 'ico sm') ?> <?= e(TikTokCreators::preview($t, (string) $m['content'])) ?></div>
                                            <?php endif; ?>
                                            <small class="muted" style="display:block;margin-top:3px;font-size:11px;text-align:right"><?= e(date('H:i', (int) $m['create_time'])) ?><?= $mine && $m['sent_by'] !== '' ? ' · gửi từ CRM bởi ' . e($m['sent_by']) : '' ?></small>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                            <?php if (!$msgs): ?><p class="muted" style="text-align:center">Chưa tải tin nhắn của hội thoại này. Bấm "Tải tin mới / cũ hơn".</p><?php endif; ?>
                        </div>
                        <form method="post" action="<?= e(url('kol-gui')) ?>" style="display:flex;gap:8px;padding:12px 16px;border-top:1px solid var(--line-soft)">
                            <?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($cur['shop_id']) ?>"><input type="hidden" name="conv" value="<?= e($cur['id']) ?>">
                            <textarea name="text" rows="2" maxlength="2000" required placeholder="Nhắn cho @<?= e($cur['username']) ?>... (gửi thẳng qua TikTok Shop)" style="flex:1;resize:vertical;min-height:44px"></textarea>
                            <button class="btn-gold" type="submit"><?= icon('send', 'ico sm') ?> Gửi</button>
                        </form>
                        <script>(function(){var b=document.getElementById('kolChat');if(b){b.scrollTop=b.scrollHeight;}})();</script>
                    <?php else: ?>
                        <div style="padding:30px;text-align:center" class="muted"><?= icon('chat', 'ico gold') ?><p>Chọn một hội thoại bên phải để xem và trả lời creator.</p></div>
                    <?php endif; ?>
                </section>
            </div>

        <?php elseif ($tab === 'san-pham'): ?>
            <?php $prods = TikTokCreators::products(); ?>
            <section class="panel">
                <?= ph('star', 'Sản phẩm của shop đang mở affiliate (Open collaboration)', data_tag(true), num(count($prods)) . ' sản phẩm') ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Sản phẩm</th><th class="num">Giá bán</th><th class="num">% hoa hồng</th><th class="num">Hoa hồng / sản phẩm</th><th class="num">Creator thêm vào giỏ</th><th class="num">Creator đăng video/live</th><th>Tồn kho</th></tr></thead>
                    <tbody>
                    <?php foreach ($prods as $r): ?>
                        <tr>
                            <td><span style="display:inline-flex;gap:10px;align-items:center"><?php if ($r['image_url'] !== ''): ?><img src="<?= e($r['image_url']) ?>" alt="" loading="lazy" style="width:40px;height:40px;border-radius:8px;object-fit:cover"><?php endif; ?>
                                <?= $r['detail_link'] !== '' ? '<a class="gold" target="_blank" rel="noopener" href="' . e($r['detail_link']) . '">' . e(mb_strimwidth((string) $r['title'], 0, 70, '…')) . '</a>' : e(mb_strimwidth((string) $r['title'], 0, 70, '…')) ?></span></td>
                            <td class="num"><?= $r['price_min'] !== null ? vnd((float) $r['price_min']) . ((float) $r['price_max'] > (float) $r['price_min'] ? ' – ' . vnd((float) $r['price_max']) : '') : '—' ?></td>
                            <td class="num"><b><?= $r['rate'] !== null ? num((float) $r['rate'], 1) . '%' : '—' ?></b></td>
                            <td class="num"><?= $r['comm_amount'] !== null ? vnd((float) $r['comm_amount']) : '—' ?></td>
                            <td class="num"><?= $r['showcase'] !== null ? num((int) $r['showcase']) : '—' ?></td>
                            <td class="num"><?= $r['content_creators'] !== null ? num((int) $r['content_creators']) : '—' ?></td>
                            <td><?= $r['has_inventory'] ? cell_html('ok|' . ($r['inventory'] !== null ? 'Còn ' . num((int) $r['inventory']) : 'Còn hàng')) : cell_html('bad|Hết hàng') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$prods): ?><tr><td colspan="7" class="muted" style="text-align:center;padding:18px">Chưa có sản phẩm mở affiliate (hoặc chưa đồng bộ, tự cập nhật mỗi giờ).</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
            </section>
        <?php elseif ($tab === 'tim'): ?>
            <?php
            $tf = ['nganh' => ($_GET['nganh'] ?? '') === 'rong' ? 'rong' : 'dung', 'q' => $q,
                'fmin' => array_key_exists($_GET['fmin'] ?? '', KocFinder::FOLLOWER_MIN) ? (string) ($_GET['fmin'] ?? '') : '',
                'fmax' => array_key_exists($_GET['fmax'] ?? '', KocFinder::FOLLOWER_MAX) ? (string) ($_GET['fmax'] ?? '') : '',
                'view' => array_key_exists($_GET['view'] ?? '', KocFinder::VIEWS) ? (string) ($_GET['view'] ?? '') : '',
                'loai' => array_key_exists($_GET['loai'] ?? '', KocFinder::CONTENT) ? (string) ($_GET['loai'] ?? '') : '',
                'moi90' => isset($_GET['loc']) ? !empty($_GET['moi90']) : true, 'nhanh' => !empty($_GET['nhanh'])];
            $shops = TikTokShop::shops();
            $shopRow = null;
            foreach ($shops as $s0) { if ($shopRow === null || (string) $s0['shop_id'] === (string) ($_GET['shop'] ?? '')) { $shopRow = $s0; } }
            $sk = (string) ($_GET['sk'] ?? ''); $tk = (string) ($_GET['tk'] ?? ''); $fpage = max(1, (int) ($_GET['tr'] ?? 1));
            // Chế độ: "goi-y" = nhà sáng tạo TikTok gợi ý cho sản phẩm (mặc định, mời hàng loạt) · "loc" = tự tìm theo bộ lọc
            $che = ($_GET['che'] ?? '') === 'loc' ? 'loc' : 'goi-y';
            $gy = ['sp' => preg_replace('/\D/', '', (string) ($_GET['sp'] ?? '')), 'cach' => array_key_exists($_GET['cach'] ?? '', KocFinder::STRATEGY) ? (string) $_GET['cach'] : 'OVERALL',
                'dep' => isset($_GET['gy']) ? !empty($_GET['dep']) : true, 'an' => isset($_GET['gy']) ? !empty($_GET['an']) : true];
            $fr = null; $ferr = ''; $quota = null;
            if ($shopRow) {
                try {
                    $fshop = TikTokShop::freshShop((string) $shopRow['shop_id']);
                    $fr = $che === 'goi-y' ? KocFinder::recommend($fshop, $gy['sp'], $gy['cach'], $gy['dep'], $sk, $tk) : KocFinder::search($fshop, $tf, $sk, $tk);
                    $quota = KocFinder::quota($fshop);
                    if ($che === 'goi-y' && $gy['an']) { // ẩn creator đã mời / đã bán cho shop
                        $fr['hidden'] = count($fr['rows']);
                        $fr['rows'] = array_values(array_filter($fr['rows'], static fn ($r) => !$r['invited_at'] && !$r['shop_orders']));
                        $fr['hidden'] -= count($fr['rows']);
                    }
                }
                catch (TikTokShopError $e) { $ferr = KocFinder::friendly($e->getMessage()); }
                catch (Throwable $e) { error_log('KOC tim: ' . $e->getMessage()); $ferr = 'Lỗi hệ thống khi tìm creator, thử lại sau.'; }
            }
            $niche = $fr['niche'] ?? (json_decode((string) Settings::get('kol_tim_nganh', ''), true) ?: []);
            $flink = static fn (array $set = []) => url('kol-koc', array_filter($set + ['tab' => 'tim', 'nganh' => $tf['nganh'] === 'rong' ? 'rong' : '', 'q' => $q, 'fmin' => $tf['fmin'], 'fmax' => $tf['fmax'],
                'view' => $tf['view'], 'loai' => $tf['loai'], 'loc' => '1', 'moi90' => $tf['moi90'] ? '1' : '', 'nhanh' => $tf['nhanh'] ? '1' : '', 'che' => 'loc'], static fn ($v) => $v !== '' && $v !== null));
            if ($che === 'goi-y') {
                $flink = static fn (array $set = []) => url('kol-koc', array_filter($set + ['tab' => 'tim', 'gy' => '1', 'sp' => $fr['product_id'] ?? $gy['sp'], 'cach' => $gy['cach'],
                    'dep' => $gy['dep'] ? '1' : '', 'an' => $gy['an'] ? '1' : ''], static fn ($v) => $v !== '' && $v !== null));
            }
            $prods = array_values(array_filter(KocFinder::products(), static fn ($p) => $shopRow && (string) $p['shop_id'] === (string) $shopRow['shop_id']));
            $dv = KocFinder::defaults(); $recent = KocFinder::recent(20);
            ?>
            <nav class="tabs">
                <a class="<?= $che === 'goi-y' ? 'on' : '' ?>" href="<?= e(url('kol-koc', ['tab' => 'tim'])) ?>">Nhà sáng tạo TikTok gợi ý</a>
                <a class="<?= $che === 'loc' ? 'on' : '' ?>" href="<?= e(url('kol-koc', ['tab' => 'tim', 'che' => 'loc'])) ?>">Tự tìm theo bộ lọc</a>
            </nav>
            <?php if ($che === 'goi-y'): ?>
            <form class="panel rec-filter" method="get" action="/" style="flex-wrap:wrap">
                <input type="hidden" name="p" value="kol-koc"><input type="hidden" name="tab" value="tim"><input type="hidden" name="gy" value="1">
                <?php if (count($shops) > 1): ?><select name="shop" aria-label="Shop"><?php foreach ($shops as $s0): ?><option value="<?= e($s0['shop_id']) ?>" <?= $shopRow && $s0['shop_id'] === $shopRow['shop_id'] ? 'selected' : '' ?>><?= e($s0['shop_name']) ?></option><?php endforeach; ?></select><?php endif; ?>
                <select name="sp" aria-label="Sản phẩm" style="max-width:340px"><?php $selSp = $fr['product_id'] ?? $gy['sp']; foreach ($prods as $p0): ?><option value="<?= e($p0['product_id']) ?>" <?= (string) $p0['product_id'] === (string) $selSp ? 'selected' : '' ?>>Gợi ý cho: <?= e(mb_strimwidth((string) $p0['title'], 0, 60, '…')) ?></option><?php endforeach; ?></select>
                <select name="cach" aria-label="Cách gợi ý"><?php foreach (KocFinder::STRATEGY as $k => $l): ?><option value="<?= e($k) ?>" <?= $gy['cach'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <label style="display:inline-flex;gap:6px;align-items:center"><input type="checkbox" name="dep" value="1" <?= $gy['dep'] ? 'checked' : '' ?>> Chỉ ngành mỹ phẩm, làm đẹp</label>
                <label style="display:inline-flex;gap:6px;align-items:center"><input type="checkbox" name="an" value="1" <?= $gy['an'] ? 'checked' : '' ?>> Ẩn creator đã mời / đã bán cho shop</label>
                <button class="btn-gold sm" type="submit">Xem gợi ý</button>
            </form>
            <?php else: ?>
            <form class="panel rec-filter" method="get" action="/" style="flex-wrap:wrap">
                <input type="hidden" name="p" value="kol-koc"><input type="hidden" name="tab" value="tim"><input type="hidden" name="loc" value="1"><input type="hidden" name="che" value="loc">
                <?php if (count($shops) > 1): ?><select name="shop" aria-label="Shop"><?php foreach ($shops as $s0): ?><option value="<?= e($s0['shop_id']) ?>" <?= $shopRow && $s0['shop_id'] === $shopRow['shop_id'] ? 'selected' : '' ?>><?= e($s0['shop_name']) ?></option><?php endforeach; ?></select><?php endif; ?>
                <select name="nganh" aria-label="Ngành hàng">
                    <option value="dung">Đúng ngành: <?= e(($niche['child_name'] ?? '') !== '' ? $niche['child_name'] : 'bông tẩy trang') ?></option>
                    <option value="rong" <?= $tf['nganh'] === 'rong' ? 'selected' : '' ?>>Mở rộng: cả ngành <?= e(($niche['parent_name'] ?? '') !== '' ? $niche['parent_name'] : 'Làm đẹp') ?></option>
                </select>
                <label class="rec-search"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tên / username creator (không bắt buộc)"></label>
                <?php foreach (['fmin' => KocFinder::FOLLOWER_MIN, 'fmax' => KocFinder::FOLLOWER_MAX, 'view' => KocFinder::VIEWS, 'loai' => KocFinder::CONTENT] as $nm => $opts): ?>
                    <select name="<?= $nm ?>"><?php foreach ($opts as $k => $l): ?><option value="<?= e((string) $k) ?>" <?= (string) $tf[$nm] === (string) $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <?php endforeach; ?>
                <label style="display:inline-flex;gap:6px;align-items:center"><input type="checkbox" name="moi90" value="1" <?= $tf['moi90'] ? 'checked' : '' ?>> Chưa mời trong 90 ngày</label>
                <label style="display:inline-flex;gap:6px;align-items:center"><input type="checkbox" name="nhanh" value="1" <?= $tf['nhanh'] ? 'checked' : '' ?>> Đang tăng trưởng nhanh</label>
                <button class="btn-gold sm" type="submit">Tìm creator</button>
            </form>
            <?php endif; ?>
            <?php if (!$shopRow): ?>
                <section class="panel"><p style="margin:0">Chưa kết nối TikTok Shop nên chưa tìm được creator.</p></section>
            <?php elseif ($ferr !== ''): ?>
                <section class="panel" style="border-color:rgba(255,122,89,.5)"><p style="margin:0"><?= icon('bell', 'ico sm') ?> <?= e($ferr) ?></p></section>
            <?php else: $rows = $fr['rows']; ?>
                <form method="post" action="<?= e(url('kol-moi')) ?>" id="koc-moi"><?= csrf_field() ?>
                    <input type="hidden" name="shop" value="<?= e($shopRow['shop_id']) ?>"><input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
                    <section class="panel">
                        <?php if ($che === 'goi-y'): ?>
                        <?= ph('users', 'Nhà sáng tạo TikTok gợi ý cho "' . mb_strimwidth((string) $fr['product'], 0, 50, '…') . '"', data_tag(true), 'trang ' . $fpage . ' · ' . num(count($rows)) . ' creator') ?>
                        <p class="muted" style="margin:0 0 8px;font-size:13px">Danh sách TikTok đề xuất cho sản phẩm này (giống mục nhà sáng tạo gợi ý trên Seller Center), xếp theo mức phù hợp. TikTok trả <?= num($fr['total']) ?> creator ở trang này<?= $gy['dep'] ? ', CRM chỉ giữ creator ngành mỹ phẩm / làm đẹp' : '' ?><?= !empty($fr['hidden']) ? ', ẩn ' . num($fr['hidden']) . ' creator đã mời hoặc đã bán cho shop' : '' ?>.
                            <?php if ($rows): ?><button type="button" class="btn-ghost sm" onclick="document.querySelectorAll('#koc-moi input[name=&quot;u[]&quot;]').forEach(function(c){if(!c.disabled){c.checked=true}});kocCount();document.getElementById('koc-n').scrollIntoView({behavior:'smooth',block:'center'})">Chọn tất cả <?= num(count($rows)) ?> để mời</button><?php endif; ?></p>
                        <?php else: ?>
                        <?= ph('users', 'KOC ' . ($tf['nganh'] === 'rong' ? 'cả ngành ' . ($niche['parent_name'] ?? '') : 'đúng ngành ' . ($niche['child_name'] ?? 'bông tẩy trang')) . ' trên Creator Marketplace', data_tag(true), 'trang ' . $fpage . ' · ' . num(count($rows)) . ' creator') ?>
                        <p class="muted" style="margin:0 0 8px;font-size:13px">Ngành lấy từ sản phẩm "<?= e(mb_strimwidth((string) ($niche['product'] ?? ''), 0, 60, '…')) ?>" của shop<?= ($niche['parent_name'] ?? '') !== '' ? ' (' . e($niche['parent_name'] . (($niche['child_name'] ?? '') !== '' ? ' › ' . $niche['child_name'] : '')) . ')' : '' ?>. Số liệu 30 ngày gần nhất của TikTok, GMV là doanh số creator bán cho mọi shop.</p>
                        <?php endif; ?>
                        <div class="tbl-wrap"><table class="tbl">
                            <thead><tr><th><input type="checkbox" aria-label="Chọn tất cả" onclick="document.querySelectorAll('#koc-moi input[name=&quot;u[]&quot;]').forEach(function(c){if(!c.disabled){c.checked=this.checked}},this);kocCount()"></th><th>Creator</th><?php foreach (['Follower', 'GMV 30 ngày', 'GMV video / live', 'View TB video', 'Đã bán'] as $i => $l): ?><th class="num"><a href="#" class="koc-sort" data-col="<?= $i + 2 ?>" style="color:inherit;white-space:nowrap" title="Bấm để xếp giảm / tăng dần" onclick="return kocSort(this)"><?= e($l) ?> <span style="opacity:.35">↕</span></a></th><?php endforeach; ?><th>Ghi chú</th><th>Với shop</th><th>Thao tác</th></tr></thead>
                            <tbody>
                            <?php foreach ($rows as $r): $u = (string) $r['username']; ?>
                                <tr>
                                    <td><input type="checkbox" name="u[]" value="<?= e($u) ?>" onchange="kocCount()" <?= ($r['open_id'] ?? '') === '' ? 'disabled title="Chưa có mã creator"' : '' ?>></td>
                                    <td><a href="<?= e(url('kol-koc', ['creator' => $u])) ?>" style="display:inline-flex;gap:9px;align-items:center"><?= TikTokCreators::avatarHtml($r, $u, 38) ?><span><b class="gold">@<?= e($u) ?></b><?= ($r['nickname'] ?? '') !== '' ? '<br><small class="muted">' . e($r['nickname']) . '</small>' : '' ?></span></a>
                                        <a class="more" target="_blank" rel="noopener" href="<?= e($tt($u)) ?>" style="font-size:12px">Xem kênh</a></td>
                                    <td class="num" data-v="<?= (float) ($r['followers'] ?? -1) ?>"><?= isset($r['followers']) && $r['followers'] !== null ? num((int) $r['followers']) : '—' ?></td>
                                    <td class="num" data-v="<?= (float) ($r['gmv30'] ?? -1) ?>"><?= isset($r['gmv30']) && $r['gmv30'] !== null ? money_short((float) $r['gmv30']) : '—' ?></td>
                                    <td class="num" data-v="<?= isset($r['video_gmv']) || isset($r['live_gmv']) ? (float) ($r['video_gmv'] ?? 0) + (float) ($r['live_gmv'] ?? 0) : -1 ?>"><?= isset($r['video_gmv']) && $r['video_gmv'] !== null ? money_short((float) $r['video_gmv']) : '—' ?> / <?= isset($r['live_gmv']) && $r['live_gmv'] !== null ? money_short((float) $r['live_gmv']) : '—' ?></td>
                                    <td class="num" data-v="<?= (float) ($r['avg_video_views'] ?? -1) ?>"><?= isset($r['avg_video_views']) && $r['avg_video_views'] !== null ? num((int) $r['avg_video_views']) : '—' ?></td>
                                    <td class="num" data-v="<?= isset($r['units']) && $r['units'] !== null ? (int) $r['units'] : (int) preg_replace('/\D/', '', (string) strtok((string) ($r['units_range'] ?? ''), '–+')) ?>"><?= isset($r['units']) && $r['units'] !== null ? num((int) $r['units']) : e(($r['units_range'] ?? '') !== '' ? $r['units_range'] : '—') ?></td>
                                    <td><?= ($r['reason'] ?? '') !== '' ? '<small style="display:block">' . e($r['reason']) . '</small>' : '' ?><?= !empty($r['cats']) ? '<small class="muted" style="display:block">Ngành: ' . e(implode(', ', array_slice($r['cats'], 0, 3))) . '</small>' : '' ?><?= isset($r['female']) && $r['female'] !== null ? '<small class="muted" style="display:block">Follower nữ ' . (int) $r['female'] . '%' . (($r['ages'] ?? '') !== '' ? ' · tuổi ' . e($r['ages']) : '') . '</small>' : '' ?><?= ($r['video_url'] ?? '') !== '' ? '<a class="more" target="_blank" rel="noopener" style="font-size:12px" href="' . e($r['video_url']) . '">Xem video nổi bật</a> ' : '' ?><?= ($r['tags'] ?? '') !== '' ? '<span class="pill gold">' . e($r['tags']) . '</span> ' : '' ?><?= ($r['mcn'] ?? '') !== '' ? '<small class="muted">MCN ' . e($r['mcn']) . '</small>' : '' ?></td>
                                    <td><?= $r['shop_orders'] ? cell_html('ok|Đã bán ' . num($r['shop_orders']) . ' đơn') : '' ?><?= $r['invited_at'] ? '<small class="muted" style="display:block">Đã mời ' . e(date('d/m', $r['invited_at'])) . ($r['invited_by'] !== '' ? ' (' . e($r['invited_by']) . ')' : '') . '</small>' : '' ?><?= !$r['shop_orders'] && !$r['invited_at'] ? '<small class="muted">Chưa hợp tác</small>' : '' ?></td>
                                    <td style="white-space:nowrap"><?php if (($r['open_id'] ?? '') !== ''): ?><button type="button" class="btn-gold sm" onclick="kocOne('<?= e($u) ?>')"><?= icon('send', 'ico sm') ?> Mời</button>
                                        <button type="submit" class="btn-ghost sm" formaction="<?= e(url('kol-nhan')) ?>" formnovalidate name="nhan" value="<?= e($u) ?>"><?= icon('chat', 'ico sm') ?> Nhắn tin</button><?php else: ?><small class="muted">Chưa có mã creator</small><?php endif; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$rows): ?><tr><td colspan="10" class="muted" style="text-align:center;padding:18px"><?= $che === 'goi-y' ? 'Trang này không còn creator phù hợp. Bấm "Trang sau", đổi cách gợi ý / sản phẩm, hoặc bỏ tích "Chỉ ngành mỹ phẩm, làm đẹp".' : 'Không có creator khớp điều kiện. Thử "Mở rộng: cả ngành", bỏ bớt điều kiện follower / view, hoặc bỏ "Chưa mời trong 90 ngày".' ?></td></tr><?php endif; ?>
                            </tbody>
                        </table></div>
                        <nav class="rec-pager">
                            <?php if ($fpage > 1): ?><a href="<?= e($flink()) ?>">« Trang đầu</a><?php endif; ?>
                            <?php if ($fr['next'] !== '' && ($rows || $che === 'goi-y')): ?><a href="<?= e($flink(['sk' => $fr['key'], 'tk' => $fr['next'], 'tr' => $fpage + 1])) ?>">Trang sau ›</a><?php endif; ?>
                        </nav>
                    </section>
                    <div id="koc-bar" style="display:none;position:sticky;bottom:10px;z-index:20;margin:0 auto;max-width:560px;padding:10px 14px;border-radius:14px;background:rgba(20,24,38,.96);border:1px solid rgba(242,195,81,.6);box-shadow:0 8px 24px rgba(0,0,0,.4);align-items:center;justify-content:space-between;gap:10px">
                        <b id="koc-bar-n">Đã chọn 0 creator</b>
                        <button type="button" class="btn-gold sm" onclick="document.getElementById('koc-form-moi').scrollIntoView({behavior:'smooth',block:'start'})"><?= icon('send', 'ico sm') ?> Mời hợp tác các creator đã chọn</button>
                    </div>
                    <section class="panel" id="koc-form-moi">
                        <?= ph('send', 'Mời làm affiliate (gửi thẳng lên TikTok Shop)', '<span class="pill gold" id="koc-n">Đã chọn 0 creator</span>') ?>
                        <?php if ($quota): ?><p style="margin:0 0 6px;font-size:13px"><?= $quota['unlimited'] ? 'Lượt mời creator: <b>không giới hạn</b>' : 'Lượt mời creator còn <b>' . num($quota['left']) . '</b> / ' . num($quota['sum']) . ($quota['end'] ? ' (đến ' . e(date('d/m', $quota['end'])) . ')' : '') ?><?= $quota['max_followers'] ? ' · mời được creator tới ' . num($quota['max_followers']) . ' follower' : '' ?></p><?php endif; ?>
                        <p class="muted" style="margin:0 0 10px;font-size:13px">Tạo "kế hoạch hợp tác riêng" trên TikTok Shop: creator nhận lời mời trong hộp thư TikTok, đồng ý là được thêm sản phẩm vào giỏ với % hoa hồng này. Tối đa 50 creator mỗi kế hoạch (chọn nhiều hơn CRM tự tách).</p>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:12px">
                            <div>
                                <b>Sản phẩm mời bán</b>
                                <div style="max-height:220px;overflow:auto;border:1px solid var(--line-soft);border-radius:10px;padding:8px;margin-top:6px">
                                    <?php foreach ($prods as $p0): ?>
                                        <label style="display:flex;gap:8px;align-items:flex-start;margin:4px 0;font-size:13px"><input type="checkbox" name="sp[]" value="<?= e($p0['product_id']) ?>" <?= $p0['niche'] || (string) $p0['product_id'] === (string) ($fr['product_id'] ?? '') ? 'checked' : '' ?>>
                                            <span><?= e(mb_strimwidth((string) $p0['title'], 0, 80, '…')) ?><br><small class="muted"><?= $p0['pmin'] !== null ? vnd((float) $p0['pmin']) : '' ?><?= $p0['open_rate'] !== null ? ' · HH công khai ' . num($p0['open_rate'], 1) . '%' : '' ?> · tồn <?= num((int) $p0['stock']) ?></small></span></label>
                                    <?php endforeach; ?>
                                    <?php if (!$prods): ?><p class="muted" style="margin:0">Chưa có sản phẩm TikTok đang bán đã đồng bộ.</p><?php endif; ?>
                                </div>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:8px">
                                <label>% hoa hồng cho creator <input type="number" name="hh" min="1" max="80" step="0.5" value="<?= e($dv['rate']) ?>" required style="width:90px"> %</label>
                                <label>Thời hạn lời mời <input type="number" name="ngay" min="1" max="365" value="<?= e($dv['days']) ?>" required style="width:80px"> ngày</label>
                                <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="mau" value="1" checked> Tặng mẫu miễn phí</label>
                                <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="mau_tu_duyet" value="1"> Tự duyệt yêu cầu mẫu của creator được mời</label>
                                <label>SĐT liên hệ của shop <input type="tel" name="sdt" value="<?= e($dv['phone']) ?>" maxlength="20" placeholder="VD: 09xx xxx xxx"></label>
                                <label>Email liên hệ <input type="email" name="email" value="<?= e($dv['email']) ?>" maxlength="190"></label>
                                <small class="muted">TikTok bắt buộc có SĐT hoặc email, creator thấy trong lời mời.</small>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:8px">
                                <label>Lời nhắn gửi creator<textarea name="tin" rows="5" maxlength="500"><?= e($dv['msg']) ?></textarea></label>
                                <div><button class="btn-gold" type="submit" onclick="return kocCount()>0||(alert('Chọn ít nhất 1 creator ở bảng trên.'),false)"><?= icon('send', 'ico sm') ?> Gửi lời mời cho creator đã chọn</button></div>
                            </div>
                        </div>
                    </section>
                </form>
                <script>
                function kocCount(){var n=document.querySelectorAll('#koc-moi input[name="u[]"]:checked').length;var t='Đã chọn '+n+' creator';var el=document.getElementById('koc-n');if(el){el.textContent=t;}var b=document.getElementById('koc-bar');if(b){b.style.display=n?'flex':'none';document.getElementById('koc-bar-n').textContent=t;}return n;}
                // Bấm tiêu đề cột số: xếp giảm dần, bấm lại tăng dần (xếp ngay trên trang, không tải lại)
                function kocSort(a){var c=+a.dataset.col,tb=a.closest('table').tBodies[0],desc=a.dataset.dir!=='desc';
                    document.querySelectorAll('.koc-sort').forEach(function(x){x.dataset.dir='';x.lastElementChild.textContent='↕';x.lastElementChild.style.opacity='.35';});
                    a.dataset.dir=desc?'desc':'asc';a.lastElementChild.textContent=desc?'▼':'▲';a.lastElementChild.style.opacity='1';
                    var rows=[].slice.call(tb.rows).filter(function(r){return r.cells.length>c;});
                    rows.sort(function(x,y){var p=parseFloat(x.cells[c].dataset.v),q=parseFloat(y.cells[c].dataset.v);return desc?q-p:p-q;});
                    rows.forEach(function(r){tb.appendChild(r);});return false;}
                // Nút "Mời" trên 1 dòng: chỉ mời creator đó, dùng % hoa hồng / sản phẩm / lời nhắn đang điền ở khung mời
                function kocOne(u){var f=document.getElementById('koc-moi');f.querySelectorAll('input[name="u[]"]').forEach(function(c){c.checked=c.value===u;});kocCount();
                    if(!f.querySelector('input[name="sp[]"]:checked')){alert('Chọn ít nhất 1 sản phẩm ở khung "Mời làm affiliate" bên dưới.');document.getElementById('koc-form-moi').scrollIntoView({behavior:'smooth'});return;}
                    var hh=f.querySelector('input[name="hh"]').value;if(!f.querySelector('input[name="sdt"]').value&&!f.querySelector('input[name="email"]').value){alert('Nhập SĐT hoặc email liên hệ của shop ở khung mời bên dưới (TikTok bắt buộc).');document.getElementById('koc-form-moi').scrollIntoView({behavior:'smooth'});return;}
                    if(confirm('Gửi lời mời hợp tác cho @'+u+' với hoa hồng '+hh+'%?')){f.requestSubmit?f.requestSubmit():f.submit();}}
                </script>
            <?php endif; ?>
            <section class="panel">
                <?= ph('check', 'Lời mời đã gửi từ CRM', '', num(count($recent)) . ' gần nhất') ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Ngày giờ</th><th>Creator</th><th class="num">Follower</th><th class="num">% HH</th><th>Người mời</th><th>Mã kế hoạch</th></tr></thead>
                    <tbody>
                    <?php foreach ($recent as $r): ?>
                        <tr><td><?= e(date('d/m H:i', (int) $r['created_at'])) ?></td>
                            <td><a class="gold" href="<?= e(url('kol-koc', ['creator' => $r['username']])) ?>">@<?= e($r['username']) ?></a><?= ($r['nickname'] ?? '') !== '' ? ' <small class="muted">' . e($r['nickname']) . '</small>' : '' ?></td>
                            <td class="num"><?= $r['followers'] !== null ? num((int) $r['followers']) : '—' ?></td>
                            <td class="num"><?= $r['rate'] !== null ? num((float) $r['rate'], 1) . '%' : '—' ?></td>
                            <td><?= e($r['invited_by'] ?: '—') ?></td><td><small class="muted"><?= e($r['collab_id'] ?: '—') ?></small></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$recent): ?><tr><td colspan="6" class="muted" style="text-align:center;padding:14px">Chưa gửi lời mời nào từ CRM.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>

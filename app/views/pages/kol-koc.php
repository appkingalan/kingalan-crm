<?php
/**
 * MCN/KOL/KOC & Affiliate: số liệu thật lấy thẳng từ TikTok Shop Affiliate (TikTokAffiliate, cron 10 phút).
 * Tab: creator (mặc định) · don (đơn affiliate) · noi-dung (video/live) · mau (mẫu thử). ?creator= mở chi tiết 1 creator.
 * @var array $info @var array $user
 */
$tab = in_array($_GET['tab'] ?? '', ['don', 'noi-dung', 'mau'], true) ? $_GET['tab'] : 'creator';
$ky = in_array($_GET['ky'] ?? '', ['0', '7', '30', '90'], true) ? $_GET['ky'] : '30';
$kyOpts = ['0' => 'Hôm nay', '7' => '7 ngày', '30' => '30 ngày', '90' => '90 ngày'];
$q = trim((string) ($_GET['q'] ?? ''));
$type = array_key_exists($_GET['loai'] ?? '', TikTokAffiliate::TYPES) ? $_GET['loai'] : '';
$creator = ltrim(trim((string) ($_GET['creator'] ?? '')), '@');
$pg = max(1, (int) ($_GET['trang'] ?? 1));
$sort = array_key_exists($_GET['xep'] ?? '', TikTokAffiliate::SORTS) ? $_GET['xep'] : 'gmv';
$to = time();
$from = $ky === '0' ? strtotime('today') : strtotime('today') - ((int) $ky - 1) * 86400;
$f = ['from' => $from, 'to' => $to, 'q' => $q, 'type' => $type, 'creator' => $creator];
$base = array_filter(['tab' => $tab === 'creator' ? '' : $tab, 'ky' => $ky === '30' ? '' : $ky, 'q' => $q, 'loai' => $type, 'creator' => $creator], static fn ($v) => $v !== '');
$link = static fn (array $set = []) => url('kol-koc', array_filter($set + $base, static fn ($v) => $v !== '' && $v !== null));

$ok = false; $err = '';
try {
    $st = TikTokAffiliate::status();
    $sum = TikTokAffiliate::summary($f);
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
$tt = static fn (string $u) => 'https://www.tiktok.com/@' . rawurlencode($u);
$contentUrl = static fn (array $r) => $r['content_type'] === 'VIDEO' && $r['content_id'] !== '' && $r['creator'] !== '' ? 'https://www.tiktok.com/@' . rawurlencode($r['creator']) . '/video/' . rawurlencode($r['content_id']) : '';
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
        <?php foreach ($st['errors'] as $msg): ?>
            <section class="panel" style="border-color:rgba(255,122,89,.5)"><p style="margin:0"><?= icon('bell', 'ico sm') ?> <?= e($msg) ?></p></section>
        <?php endforeach; ?>

        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
            <nav class="tabs">
                <?php foreach (['creator' => 'Creator', 'don' => 'Đơn affiliate', 'noi-dung' => 'Video & Live', 'mau' => 'Mẫu thử'] as $k => $l): ?>
                    <a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= e($link(['tab' => $k === 'creator' ? '' : $k, 'trang' => null])) ?>"><?= e($l) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if ($tab !== 'mau'): ?>
                <nav class="tabs">
                    <?php foreach ($kyOpts as $k => $l): ?>
                        <a class="<?= (string) $k === $ky ? 'on' : '' ?>" href="<?= e($link(['ky' => $k === '30' ? '' : (string) $k, 'trang' => null])) ?>"><?= e($l) ?></a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <small class="muted"><?= $st['orders_at'] ? 'Cập nhật lúc ' . e(date('H:i d/m', $st['orders_at'])) : ($st['job'] ? 'Đang lấy dữ liệu lần đầu từ TikTok…' : 'Chưa lấy được dữ liệu từ TikTok') ?></small>
        </div>

        <?php if ($creator !== ''): ?>
            <section class="panel" style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between">
                <div><b class="gold" style="font-size:18px">@<?= e($creator) ?></b> <a class="more" target="_blank" rel="noopener" href="<?= e($tt($creator)) ?>">Mở kênh TikTok <?= icon('arrow-right', 'ico xs') ?></a></div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <?php $km = TikTokAffiliate::kolMap([$creator]); if (isset($km[strtolower($creator)])): ?>
                        <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'kols', 'id' => $km[strtolower($creator)]])) ?>"><?= icon('users', 'ico sm') ?> Hồ sơ KOL nội bộ</a>
                    <?php else: ?>
                        <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'kols', 'new' => 1, 'name' => $creator, 'platform' => 'TikTok', 'handle' => '@' . $creator, 'status' => 'Đang hợp tác', 'back' => $_SERVER['REQUEST_URI'] ?? ''])) ?>"><?= icon('user-plus', 'ico sm') ?> Thêm vào danh sách KOL</a>
                    <?php endif; ?>
                    <a class="btn-ghost sm" href="<?= e($link(['creator' => null, 'trang' => null])) ?>">Bỏ lọc creator</a>
                </div>
            </section>
        <?php endif; ?>

        <?php if ($tab !== 'mau'): ?>
            <?= kpi_row([
                ['Creator có đơn', num($sum['creators'] ?? 0), num($sum['videos'] ?? 0) . ' video · ' . num($sum['lives'] ?? 0) . ' live ra đơn', 'flat'],
                ['Đơn affiliate', num($sum['orders'] ?? 0), num($sum['qty'] ?? 0) . ' sản phẩm' . (($sum['returned'] ?? 0) ? ' · ' . num($sum['returned']) . ' dòng hoàn' : ''), 'flat'],
                ['Doanh số affiliate (GMV)', money_short($sum['gmv'] ?? 0), $kyOpts[$ky] . ', không tính đơn hoàn hết', 'flat'],
                ['Hoa hồng creator', money_short($sum['comm'] ?? 0), 'Đã quyết toán ' . money_short($sum['paid'] ?? 0) . ' · còn lại TikTok ước tính', 'flat'],
            ], ['users', 'cart', 'chart', 'coins']) ?>
        <?php endif; ?>

        <?php if ($tab === 'creator'): ?>
            <?php if ($creator === ''): $daily = TikTokAffiliate::daily($f); $types = TikTokAffiliate::byType($f); ?>
                <div class="row c21">
                    <section class="panel">
                        <?= ph('chart', 'Doanh số affiliate theo ngày', data_tag(true), '(đồng)') ?>
                        <?= chart_line(array_map(static fn ($d) => date('d/m', strtotime($d)), array_keys($daily)), array_values($daily), ['height' => 220, 'fmt' => static fn ($v) => $v >= 1e6 ? money_short($v) : ($v > 0 ? num($v / 1000) . 'k' : '0')]) ?>
                    </section>
                    <?= donut_panel('pie', 'Doanh số theo kiểu nội dung', array_map(static fn ($r) => [TikTokAffiliate::typeLabel((string) $r['t']), (float) $r['gmv']], $types), money_short($sum['gmv'] ?? 0), $kyOpts[$ky]) ?>
                </div>
            <?php endif; ?>
            <?php $res = TikTokAffiliate::creators($f, $sort, $creator === '' ? $pg : 1); $km = TikTokAffiliate::kolMap(array_column($res['rows'], 'creator')); ?>
            <form class="panel rec-filter" method="get" action="/">
                <input type="hidden" name="p" value="kol-koc"><?php if ($ky !== '30'): ?><input type="hidden" name="ky" value="<?= e($ky) ?>"><?php endif; ?>
                <label class="rec-search"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm creator, mã đơn, SKU..."></label>
                <select name="loai" onchange="this.form.submit()" aria-label="Kiểu nội dung"><option value="">Kiểu nội dung: tất cả</option>
                    <?php foreach (TikTokAffiliate::TYPES as $k => $l): ?><option value="<?= e($k) ?>" <?= $type === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <select name="xep" onchange="this.form.submit()" aria-label="Xếp theo">
                    <?php foreach (['gmv' => 'Xếp theo doanh số', 'orders' => 'Xếp theo số đơn', 'comm' => 'Xếp theo hoa hồng', 'contents' => 'Xếp theo số video/live', 'last' => 'Đơn mới nhất'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <button class="btn-ghost sm" type="submit">Lọc</button>
                <?php if ($q !== '' || $type !== ''): ?><a class="more" href="<?= e(url('kol-koc', $ky !== '30' ? ['ky' => $ky] : [])) ?>">Xoá lọc</a><?php endif; ?>
            </form>
            <section class="panel">
                <?= ph('trophy', 'Bảng xếp hạng creator', data_tag(true), num($res['total']) . ' creator') ?>
                <div class="tbl-wrap"><table class="tbl rec-tbl">
                    <thead><tr><th>#</th><th>Creator</th><th class="num">Đơn</th><th class="num">Sản phẩm</th><th class="num">Doanh số</th><th class="num">Hoa hồng</th><th class="num">% HH</th><th class="num">Video</th><th class="num">Live</th><th>Đơn gần nhất</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($res['rows'] as $i => $r): $u = (string) $r['creator']; $go = $link(['creator' => $u, 'tab' => 'don', 'trang' => null]); ?>
                        <tr data-href="<?= e($go) ?>">
                            <td><?= ($pg - 1) * 20 + $i + 1 ?></td>
                            <td><a href="<?= e($go) ?>"><b>@<?= e($u) ?></b></a><?php if (isset($km[strtolower($u)])): ?> <span class="pill green">KOL nội bộ</span><?php endif; ?></td>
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
                    <?php if (!$res['rows']): ?><tr><td colspan="11" class="muted" style="text-align:center;padding:18px"><?= $st['orders_at'] ? 'Không có đơn affiliate trong kỳ / điều kiện lọc này.' : 'Chưa có dữ liệu affiliate từ TikTok.' ?></td></tr><?php endif; ?>
                    </tbody>
                </table></div>
                <?= $creator === '' ? $pager($res['total'], 20) : '' ?>
            </section>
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

        <?php else: ?>
            <?php $sst = array_key_exists($_GET['tt'] ?? '', TikTokAffiliate::SAMPLE_STATUS) ? $_GET['tt'] : ''; $res = TikTokAffiliate::samples($sst, $q, $pg); $cnt = $res['counts']; ?>
            <?= kpi_row([
                ['Chờ duyệt', num($cnt['PENDING'] ?? 0), 'yêu cầu mẫu mới', 'flat'],
                ['Chờ gửi mẫu', num($cnt['AWAITING_SHIPMENT'] ?? 0), 'đã duyệt, shop cần gửi', 'flat'],
                ['Đang giao / chờ nội dung', num(($cnt['SHIPPED'] ?? 0) + ($cnt['CONTENT_PENDING'] ?? 0)), 'creator sắp đăng video', 'flat'],
                ['Hoàn thành', num($cnt['COMPLETED'] ?? 0), 'đã đăng nội dung', 'flat'],
            ], ['bell', 'package', 'video', 'check']) ?>
            <form class="panel rec-filter" method="get" action="/">
                <input type="hidden" name="p" value="kol-koc"><input type="hidden" name="tab" value="mau">
                <label class="rec-search"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm creator, sản phẩm..."></label>
                <select name="tt" onchange="this.form.submit()" aria-label="Trạng thái"><option value="">Trạng thái: tất cả</option>
                    <?php foreach (TikTokAffiliate::SAMPLE_STATUS as $k => $l): if (!isset($cnt[$k]) && $sst !== $k) { continue; } ?><option value="<?= e($k) ?>" <?= $sst === $k ? 'selected' : '' ?>><?= e($l) ?> (<?= num($cnt[$k] ?? 0) ?>)</option><?php endforeach; ?></select>
                <button class="btn-ghost sm" type="submit">Lọc</button>
            </form>
            <section class="panel">
                <?= ph('package', 'Yêu cầu mẫu thử từ creator', data_tag(true), num($res['total']) . ' yêu cầu') ?>
                <div class="tbl-wrap"><table class="tbl">
                    <thead><tr><th>Creator</th><th class="num">Follower</th><th class="num">GMV 30 ngày</th><th>Sản phẩm</th><th class="num">% HH</th><th>Trạng thái</th><th>Hạn</th><th>Vận đơn</th></tr></thead>
                    <tbody>
                    <?php foreach ($res['rows'] as $r): $lab = TikTokAffiliate::SAMPLE_STATUS[$r['status']] ?? $r['status'];
                        $tone = match (true) { $r['status'] === 'PENDING' || $r['status'] === 'AWAITING_SHIPMENT' => 'warn', $r['status'] === 'COMPLETED' => 'ok', str_contains((string) $r['status'], 'CANCEL') => 'bad', default => 'info' };
                        $due = $r['status'] === 'PENDING' ? (int) $r['approve_by'] : ($r['status'] === 'AWAITING_SHIPMENT' ? (int) $r['ship_by'] : 0); ?>
                        <tr>
                            <td><a class="gold" target="_blank" rel="noopener" href="<?= e($tt((string) $r['creator'])) ?>">@<?= e($r['creator']) ?></a><?= $r['nickname'] !== '' ? '<br><small class="muted">' . e($r['nickname']) . '</small>' : '' ?></td>
                            <td class="num"><?= $r['followers'] !== null ? num((int) $r['followers']) : '—' ?></td>
                            <td class="num"><?= $r['creator_gmv'] !== null ? money_short((float) $r['creator_gmv']) : '—' ?></td>
                            <td><?= e(mb_strimwidth((string) $r['product_title'], 0, 48, '…')) ?><?= $r['sku_name'] !== '' ? '<br><small class="muted">' . e($r['sku_name']) . '</small>' : '' ?></td>
                            <td class="num"><?= $r['rate'] !== null ? num((float) $r['rate'], 1) . '%' : '—' ?></td>
                            <td><?= cell_html($tone . '|' . $lab) ?></td>
                            <td><?= $due ? e(date('d/m H:i', $due)) : '—' ?></td>
                            <td><?= e($r['tracking'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$res['rows']): ?><tr><td colspan="8" class="muted" style="text-align:center;padding:18px">Chưa có yêu cầu mẫu thử nào<?= $sst !== '' || $q !== '' ? ' khớp điều kiện lọc' : '' ?>.</td></tr><?php endif; ?>
                    </tbody>
                </table></div>
                <?= $pager($res['total'], 20) ?>
                <p class="muted" style="margin:8px 0 0;font-size:13px">Duyệt / từ chối mẫu vẫn làm trên TikTok Shop Seller Center (Affiliate > Mẫu thử); CRM tự cập nhật trạng thái sau tối đa 30 phút.</p>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>

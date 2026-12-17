<?php
/**
 * Hoa hồng affiliate: danh sách creator ĐANG HỢP TÁC với shop, lấy thật từ TikTok Shop Affiliate (TikTokAffiliate::collabs, cron 10 phút).
 * Mỗi creator: % hoa hồng đang hưởng, hoa hồng (ước tính / đã quyết toán), doanh số, đơn, hợp tác từ ngày nào và bao lâu.
 * Bên dưới: hoa hồng booking KOL nhập tay (Live::p_hoa_hong, $info['tables']).
 * @var array $info @var array $user
 */
$ky = in_array($_GET['ky'] ?? '', ['7', '30', '90', 'all'], true) ? $_GET['ky'] : '30';
$kyOpts = ['7' => '7 ngày', '30' => '30 ngày', '90' => '90 ngày', 'all' => 'Toàn bộ dữ liệu'];
$q = trim((string) ($_GET['q'] ?? ''));
$tt = array_key_exists($_GET['tt'] ?? '', TikTokAffiliate::COLLAB_STATUS) ? $_GET['tt'] : '';
$pg = max(1, (int) ($_GET['trang'] ?? 1));
$sort = in_array($_GET['xep'] ?? '', TikTokAffiliate::COLLAB_SORTS, true) ? $_GET['xep'] : 'gmv';
$dir = ($_GET['chieu'] ?? '') === 'tang' ? 'asc' : (($_GET['chieu'] ?? '') === 'giam' ? 'desc' : ($sort === 'creator' ? 'asc' : 'desc'));
$per = 25;
$from = $ky === 'all' ? 0 : strtotime('today') - ((int) $ky - 1) * 86400;
$base = array_filter(['ky' => $ky === '30' ? '' : $ky, 'q' => $q, 'tt' => $tt, 'xep' => isset($_GET['xep']) ? $sort : '', 'chieu' => isset($_GET['chieu']) ? ($dir === 'asc' ? 'tang' : 'giam') : ''], static fn ($v) => $v !== '');
$link = static fn (array $set = []) => url('hoa-hong', array_filter($set + $base, static fn ($v) => $v !== '' && $v !== null));

$ok = false; $err = '';
try {
    $st = TikTokAffiliate::status();
    $res = TikTokAffiliate::collabs($from, time() + 60, $q, $tt, $sort, $dir, $pg, $per);
    $km = TikTokAffiliate::kolMap(array_column($res['rows'], 'creator'));
    $ok = true;
} catch (Throwable $e) {
    $err = $e->getMessage();
    $st = ['connected' => false, 'orders_at' => 0, 'errors' => [], 'job' => null];
}
$th = static function (string $label, string $key, string $cls = '', string $tip = '') use ($sort, $dir, $link): string {
    $on = $sort === $key && isset($_GET['xep']);
    $next = $on ? ($dir === 'asc' ? 'giam' : 'tang') : ($key === 'creator' ? 'tang' : 'giam');
    $arrow = $on ? ($dir === 'asc' ? ' ▲' : ' ▼') : ' <span style="opacity:.35">↕</span>';
    return '<th' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '><a href="' . e($link(['xep' => $key, 'chieu' => $next, 'trang' => null])) . '" style="color:inherit;white-space:nowrap" title="' . e($tip !== '' ? $tip : 'Bấm để xếp tăng / giảm') . '">' . e($label) . $arrow . '</a></th>';
};
$pager = static function (int $total) use ($pg, $per, $link): string {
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
$stateTag = ['ban' => 'ok|Đang bán', 'cham' => 'warn|Chậm lại', 'mau' => 'info|Đang làm mẫu', 'ngung' => 'bad|Ngừng bán'];
$rateTxt = static function (array $r): string {
    if ($r['rate'] === null) { return '—'; }
    $t = num((float) $r['rate'], 1) . '%';
    if ($r['rmin'] !== null && $r['rmax'] !== null && abs((float) $r['rmax'] - (float) $r['rmin']) >= 0.05) {
        $t .= '<br><small class="muted">' . num((float) $r['rmin'], 1) . '–' . num((float) $r['rmax'], 1) . '%</small>';
    }
    return $t;
};
// Gợi ý việc nên làm với từng creator, suy từ số thật của dòng (tình trạng, doanh số, đơn, mẫu, nội dung, đơn gần nhất)
$todo = static function (array $r): string {
    $idle = (int) $r['last_at'] ? (int) ((time() - (int) $r['last_at']) / 86400) : null;
    return match (true) {
        $r['state'] === 'ban' && (float) $r['orders'] >= 10 => 'gold|Giữ chân: đề xuất hợp tác riêng / tăng % hoa hồng',
        $r['state'] === 'ban' => 'ok|Gửi thêm mẫu SP khác để mở rộng',
        $r['state'] === 'cham' => 'warn|Nhắn hỏi thăm, gửi mẫu mới' . ($idle !== null ? ' (' . $idle . ' ngày chưa có đơn)' : ''),
        $r['state'] === 'mau' && (float) $r['contents'] <= 0 => 'warn|Nhắc đăng video / live với mẫu đã nhận',
        $r['state'] === 'mau' => 'info|Chờ ra đơn từ nội dung đã đăng',
        $r['state'] === 'ngung' && (float) $r['gmv'] > 0 => 'bad|Mời bán lại (từng có doanh số)',
        default => 'info|Theo dõi',
    };
};
$s = $ok ? $res['sum'] : [];
$btns = '<div class="hero-btns">'
    . '<a class="btn-gold" href="' . e(url('kol-koc')) . '">' . icon('users', 'ico sm') . 'MCN/KOL/KOC & Affiliate</a>'
    . '<a class="btn-ghost" href="' . e(url('kol-koc', ['tab' => 'don'])) . '">' . icon('package', 'ico sm') . 'Từng đơn affiliate</a>'
    . '<a class="btn-ghost" href="#booking">' . icon('video', 'ico sm') . 'Hoa hồng booking</a>'
    . '<a class="btn-ghost" href="' . e(url('huong-dan', ['m' => 'hoa-hong'])) . '">' . icon('help', 'ico sm') . 'Hướng dẫn</a>'
    . data_tag($ok && $st['orders_at'] > 0, 'Dữ liệu thật TikTok Shop') . '</div>';
?>
<div class="dash">
    <?= hero_deco('coins', 'Hoa hồng affiliate', 'Creator đang hợp tác bán hàng cho shop trên TikTok Shop: % hoa hồng đang hưởng, hoa hồng, doanh số, số đơn và đã hợp tác bao lâu. Tự cập nhật từ TikTok mỗi 10 phút.', $btns) ?>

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
                <?php foreach ($kyOpts as $k => $l): ?>
                    <a class="<?= (string) $k === $ky ? 'on' : '' ?>" href="<?= e($link(['ky' => $k === '30' ? '' : (string) $k, 'trang' => null])) ?>"><?= e($l) ?></a>
                <?php endforeach; ?>
            </nav>
            <small class="muted"><?= $st['orders_at'] ? 'Cập nhật lúc ' . e(date('H:i d/m', $st['orders_at'])) : ($st['job'] ? 'Đang lấy dữ liệu lần đầu từ TikTok…' : 'Chưa lấy được dữ liệu từ TikTok') ?></small>
        </div>

        <div class="row c4">
            <?= kpi('users', 'Creator đang hợp tác', num($res['all']), '', num($res['counts']['ban']) . ' đang bán · ' . num($res['counts']['mau']) . ' đang làm mẫu', true, $link(['tt' => null, 'trang' => null])) ?>
            <?= kpi('trending', 'Doanh số qua creator', money_short($s['gmv']), '', num($s['orders']) . ' đơn · ' . $kyOpts[$ky]) ?>
            <?= kpi('coins', 'Hoa hồng creator được hưởng', money_short($s['comm']), '', 'đã quyết toán ' . money_short($s['paid']) . ($s['pcomm'] > 0 ? ' · agency ' . money_short($s['pcomm']) : '')) ?>
            <?= kpi('target', '% hoa hồng trung bình', $s['rg'] > 0 ? num($s['rw'] / $s['rg'], 1) . '%' : '—', '', 'tính theo doanh số từng đơn') ?>
        </div>

        <form class="panel rec-filter" method="get" action="/">
            <input type="hidden" name="p" value="hoa-hong"><?php if ($ky !== '30'): ?><input type="hidden" name="ky" value="<?= e($ky) ?>"><?php endif; ?>
            <label class="rec-search"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm creator theo @username hoặc tên..."></label>
            <select name="tt" onchange="this.form.submit()" aria-label="Tình trạng hợp tác"><option value="">Tình trạng: tất cả (<?= num($res['all']) ?>)</option>
                <?php foreach (TikTokAffiliate::COLLAB_STATUS as $k => $l): ?><option value="<?= e($k) ?>" <?= $tt === $k ? 'selected' : '' ?>><?= e($l) ?> (<?= num($res['counts'][$k]) ?>)</option><?php endforeach; ?></select>
            <select name="xep" onchange="this.form.submit()" aria-label="Xếp theo">
                <?php foreach (['gmv' => 'Xếp theo doanh số', 'comm' => 'Xếp theo hoa hồng', 'rate' => 'Xếp theo % hoa hồng', 'orders' => 'Xếp theo số đơn', 'days' => 'Hợp tác lâu nhất', 'last' => 'Đơn mới nhất'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
            <button class="btn-ghost sm" type="submit">Lọc</button>
            <?php if ($q !== '' || $tt !== ''): ?><a class="more" href="<?= e(url('hoa-hong', $ky !== '30' ? ['ky' => $ky] : [])) ?>">Xoá lọc</a><?php endif; ?>
        </form>

        <section class="panel">
            <?= ph('handshake', 'Creator đang hợp tác', data_tag(true), num($res['total']) . ' creator · ' . $kyOpts[$ky]) ?>
            <div class="tbl-wrap"><table class="tbl rec-tbl">
                <thead><tr><th>#</th>
                    <?= $th('Creator', 'creator') . $th('Follower', 'followers', 'num') . $th('% hoa hồng', 'rate', 'num', '% hoa hồng creator được hưởng (trung bình theo doanh số; dòng nhỏ là thấp nhất – cao nhất)')
                        . $th('Hoa hồng hưởng', 'comm', 'num', 'Hoa hồng creator: số TikTok đã quyết toán, chưa quyết toán thì lấy ước tính. Không tính đơn hoàn.')
                        . $th('Đã quyết toán', 'paid', 'num', 'Hoa hồng TikTok đã thực trả cho creator')
                        . $th('Doanh số', 'gmv', 'num', 'Doanh số creator bán được cho shop (không tính đơn hoàn)') . $th('Đơn', 'orders', 'num') . $th('SP bán', 'qty', 'num')
                        . $th('Video/Live', 'contents', 'num') . $th('Hợp tác từ', 'since', '', 'Đơn affiliate hoặc mẫu thử đã duyệt sớm nhất') . $th('Bao lâu', 'days', 'num') . $th('Đơn gần nhất', 'last') ?>
                    <th>Tình trạng</th><th>Nên làm</th></tr></thead>
                <tbody>
                <?php foreach ($res['rows'] as $i => $r): $u = (string) $r['creator']; $pf = $r['profile']; $go = url('kol-koc', ['creator' => $u] + ($ky !== '30' && $ky !== 'all' ? ['ky' => $ky] : [])); ?>
                    <tr data-href="<?= e($go) ?>">
                        <td><?= ($pg - 1) * $per + $i + 1 ?></td>
                        <td><a href="<?= e($go) ?>" style="display:inline-flex;gap:9px;align-items:center"><?= TikTokCreators::avatarHtml($pf, $u, 34) ?><span><b>@<?= e($u) ?></b><?= $pf && $pf['nickname'] !== '' ? '<br><small class="muted">' . e(mb_strimwidth((string) $pf['nickname'], 0, 28, '…')) . '</small>' : '' ?></span></a>
                            <?php if (isset($km[strtolower($u)])): ?> <span class="pill green">KOL nội bộ</span><?php endif; ?>
                            <?php if ((int) $r['target']): ?> <span class="pill gold" title="Có đơn từ kế hoạch hợp tác riêng (target collaboration)">Hợp tác riêng</span><?php endif; ?></td>
                        <td class="num"><?= $r['followers'] !== null ? num((int) $r['followers']) : '—' ?></td>
                        <td class="num"><b><?= $rateTxt($r) ?></b><?= $r['prate'] !== null && (float) $r['prate'] > 0 ? '<br><small class="muted">agency ' . num((float) $r['prate'], 1) . '%</small>' : '' ?></td>
                        <td class="num"><b class="gold"><?= vnd((float) $r['comm']) ?></b><?= (float) $r['pcomm'] > 0 ? '<br><small class="muted">agency ' . vnd((float) $r['pcomm']) . '</small>' : '' ?></td>
                        <td class="num"><?= vnd((float) $r['paid']) ?></td>
                        <td class="num"><b><?= vnd((float) $r['gmv']) ?></b></td>
                        <td class="num"><?= num((float) $r['orders']) ?><?= (int) $r['ret'] ? '<br><small class="muted">' . num((int) $r['ret']) . ' hoàn</small>' : '' ?></td>
                        <td class="num"><?= num((float) $r['qty']) ?></td>
                        <td class="num"><?= num((float) $r['contents']) ?><?= (int) $r['samples'] ? '<br><small class="muted">' . num((int) $r['samples']) . ' mẫu</small>' : '' ?></td>
                        <td style="white-space:nowrap"><?= ($r['since_floor'] ? 'trước ' : '') . e(date('d/m/Y', (int) $r['since'])) ?></td>
                        <td class="num" style="white-space:nowrap"><?= ($r['since_floor'] ? '≥ ' : '') . e(TikTokAffiliate::duration((int) $r['days'])) ?></td>
                        <td style="white-space:nowrap"><?= (int) $r['last_at'] ? e(date('d/m H:i', (int) $r['last_at'])) : '—' ?></td>
                        <td><?= cell_html($stateTag[$r['state']]) ?></td>
                        <td style="min-width:180px;font-size:12.5px"><?= cell_html($todo($r)) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$res['rows']): ?><tr><td colspan="15" class="muted" style="text-align:center;padding:18px"><?= $st['orders_at'] ? 'Không có creator nào khớp điều kiện lọc trong kỳ này.' : 'Chưa có dữ liệu affiliate từ TikTok.' ?></td></tr><?php endif; ?>
                </tbody>
            </table></div>
            <?= $pager($res['total']) ?>
            <p class="muted" style="font-size:12.5px;margin:10px 0 0">
                Đang hợp tác = có đơn affiliate trong kỳ đã chọn, hoặc đang có mẫu thử đã duyệt (chờ gửi, đang giao, chờ đăng nội dung).
                % hoa hồng và tiền hoa hồng lấy đúng từ từng đơn TikTok trả về; đơn đã quyết toán dùng số thực trả, chưa quyết toán dùng số ước tính; đơn hoàn không tính.
                <?php if ($res['floor']): ?>CRM có đơn affiliate từ <?= e(date('d/m/Y', $res['floor'])) ?> (TikTok chỉ cho lấy lùi ~90 ngày), nên creator ghi "trước …" / "≥" là đã hợp tác từ trước mốc đó.<?php endif; ?>
                Bấm vào creator để xem chi tiết đơn, video, mẫu thử và tin nhắn.
            </p>
        </section>
    <?php endif; ?>

    <?php $bt = $info['tables'][0] ?? null; if ($bt): ?>
        <section class="panel" id="booking">
            <?= ph('video', 'Hoa hồng booking KOL nhập tay', data_tag(true), ($info['period']['label'] ?? '') . ' · ngoài TikTok Affiliate') ?>
            <div class="tbl-wrap"><table class="tbl rec-tbl">
                <thead><tr><?php foreach ($bt['cols'] as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr></thead>
                <tbody>
                <?php foreach ($bt['rows'] as $i => $row): $go = $bt['links'][$i] ?? ''; ?>
                    <tr<?= $go !== '' ? ' data-href="' . e($go) . '"' : '' ?>><?php foreach ($row as $cell): ?><td><?= cell_html((string) $cell) ?></td><?php endforeach; ?></tr>
                <?php endforeach; ?>
                <?php if (!$bt['rows']): ?><tr><td colspan="<?= count($bt['cols']) ?>" class="muted" style="text-align:center;padding:14px"><?= e($bt['empty'] ?? 'Chưa có dữ liệu.') ?></td></tr><?php endif; ?>
                </tbody>
            </table></div>
            <p style="margin:10px 0 0;display:flex;gap:8px;flex-wrap:wrap">
                <?php foreach ($info['buttons'] ?? [] as [$l, $h, $ic]): ?><a class="btn-ghost sm" href="<?= e($h) ?>"><?= icon($ic, 'ico sm') ?> <?= e($l) ?></a><?php endforeach; ?>
                <?php if (($info['period']['key'] ?? '') !== 'all'): ?><a class="more" href="<?= e(url('hoa-hong', ['ky' => 'all'])) ?>#booking">Xem booking toàn bộ thời gian</a><?php endif; ?>
            </p>
            <?php if (!empty($info['note'])): ?><p class="muted" style="font-size:12.5px;margin:8px 0 0"><?= e($info['note']) ?></p><?php endif; ?>
        </section>
    <?php endif; ?>
</div>

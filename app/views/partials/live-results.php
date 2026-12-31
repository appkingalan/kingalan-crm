<?php
/** Kết quả live từng bạn (app/LiveResults.php). $lrCompact = true: khung tóm tắt 30 ngày ở Studio Live KA; còn lại: tab đầy đủ trong Phòng Live. */
$lrCompact ??= false;
$lrMgr = Perm::managesLive();
$lrAll = Perm::seesLive(); // quản lý và cả đội live xem hết, gán phiên / đổi target chỉ quản lý
$lrMe = LiveRoom::myHost();
$isD = static fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v);
$rTo = !$lrCompact && $isD($_GET['to'] ?? null) ? $_GET['to'] : date('Y-m-d');
$rFrom = !$lrCompact && $isD($_GET['from'] ?? null) ? $_GET['from'] : date('Y-m-d', strtotime($rTo . ' -29 day'));
if ($rTo < $rFrom) { [$rFrom, $rTo] = [$rTo, $rFrom]; }
if (strtotime($rTo) - strtotime($rFrom) > 92 * 86400) { $rFrom = date('Y-m-d', strtotime($rTo . ' -92 day')); }
$rWho = !$lrCompact && is_string($_GET['ban'] ?? null) && preg_match('/^[hu][\w.@-]+$/', $_GET['ban']) ? $_GET['ban'] : null;
if (!$lrAll) { $rWho = $lrMe ? 'h' . $lrMe['id'] : 'h0'; }
$rep = LiveResults::report($rFrom, $rTo, $rWho);
$ym = !$lrCompact && is_string($_GET['thang'] ?? null) && preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $_GET['thang']) ? $_GET['thang'] : substr($rTo, 0, 7);
$lrLead = !$lrCompact && Perm::setsLiveTarget(); // trưởng phòng Livestream + quản lý điền target từng bạn
$goal = LiveResults::goal();
$months = LiveResults::month($ym, $rWho);
$rMoney = static fn ($v) => RevLock::money(number_format((float) $v, 0, ',', '.'));
$rLock = RevLock::locked();
$rDur = static fn (int $s) => intdiv($s, 3600) . 'h' . sprintf('%02d', intdiv($s % 3600, 60));
$rNum = static fn ($v) => num((float) $v, abs($v - round($v)) > 0.04 ? 1 : 0);
$rUrl = static fn (array $q = []) => url('phong-live', array_filter($q + ['tab' => 'ket-qua', 'from' => $rFrom, 'to' => $rTo, 'ban' => $lrAll ? $rWho : null, 'thang' => isset($_GET['thang']) && !$lrCompact ? $ym : null], static fn ($v) => $v !== null));
$rSrc = ['phong' => 'Phòng Live', 'tay' => 'Nhập tay', 'tiktok' => 'TikTok', 'nhat-ky' => 'Nhật ký'];
$rState = ['dang' => ['red', 'Đang live'], 'cho' => ['gold', 'Chờ TikTok'], 'khong' => ['gray', 'Không khớp phiên TikTok'], 'san' => ['gray', 'Shopee không có số riêng']];
$rT = $rep['total'];
$lrLeadC = $lrCompact && Perm::setsLiveTarget();
$rMonthNav = '';
foreach ([['-1 month', '‹ Tháng trước'], [null, 'Tháng này'], ['+1 month', 'Tháng sau ›']] as [$step, $l]) {
    $mTo = $step === null ? date('Y-m') : date('Y-m', strtotime($ym . '-01 ' . $step));
    $rMonthNav .= '<a class="btn-ghost sm" href="' . e($rUrl(['thang' => $mTo])) . '#target">' . $l . '</a> ';
}
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<div class="lr lr-res" id="ket-qua">
<?php if (!$lrCompact): ?>
    <section class="panel lr-rep-head">
        <?php
        $q1 = date('Y-m-01'); $p1 = date('Y-m-01', strtotime($q1 . ' -1 day'));
        $rBtns = [['7 ngày', date('Y-m-d', strtotime('-6 day')), date('Y-m-d')], ['30 ngày', date('Y-m-d', strtotime('-29 day')), date('Y-m-d')], ['Tháng này', $q1, date('Y-m-d')], ['Tháng trước', $p1, date('Y-m-t', strtotime($p1))]];
        $rOpt = '';
        if ($lrAll) {
            $rOpt = '<select name="ban" onchange="this.form.submit()"><option value="">Tất cả các bạn</option>';
            foreach (LiveRoom::hosts() as $h) { $rOpt .= '<option value="h' . (int) $h['id'] . '"' . ($rWho === 'h' . $h['id'] ? ' selected' : '') . '>' . e($h['name']) . '</option>'; }
            foreach ($rep['people'] as $p) { if ($p['who'][0] === 'u') { $rOpt .= '<option value="' . e($p['who']) . '"' . ($rWho === $p['who'] ? ' selected' : '') . '>' . e($p['name']) . '</option>'; } }
            $rOpt .= '</select>';
        }
        $rNav = '';
        foreach ($rBtns as [$l, $a, $b]) { $rNav .= '<a class="' . ($a === $rFrom && $b === $rTo ? 'btn-gold' : 'btn-ghost') . ' sm" href="' . e($rUrl(['from' => $a, 'to' => $b, 'thang' => null])) . '">' . $l . '</a>'; }
        echo ph('trophy', 'Kết quả live từng bạn', '<form class="lr-range" method="get"><input type="hidden" name="p" value="phong-live"><input type="hidden" name="tab" value="ket-qua"><input type="date" name="from" value="' . e($rFrom) . '"> – <input type="date" name="to" value="' . e($rTo) . '">' . $rOpt . '<button class="btn-ghost sm">Xem</button>' . $rNav
            . '<a class="btn-ghost sm" href="' . e(url('phong-live-csv', ['kieu' => 'ket-qua', 'from' => $rFrom, 'to' => $rTo] + ($rWho && $lrAll ? ['ban' => $rWho] : []))) . '">' . icon('download', 'ico sm') . ' Xuất Excel</a></form>');
        ?>
    </section>
    <?= kpi_row([
        ['Doanh thu live', $rMoney($rT['rev']) . 'đ', $rMoney($rT['per_hour']) . 'đ / giờ live', ''],
        ['Đơn từ live', $rNum($rT['orders']), $rT['cvr'] !== null ? num($rT['cvr'], 2) . '% người xem ra đơn' : 'Chưa có số người xem', ''],
        ['Phiên live', num($rT['n']), $rDur($rT['sec']) . ' giờ live' . ($rT['n'] > $rT['n_ok'] ? ' · ' . ($rT['n'] - $rT['n_ok']) . ' phiên chưa có số' : ''), ''],
        ['Người xem', $rNum($rT['viewers']), count($rep['people']) . ' bạn có phiên live', ''],
    ], ['coins', 'cart', 'video', 'users']) ?>
<?php endif; ?>

    <section class="panel" id="target">
        <?= ph('target', 'Hoa hồng và target tháng ' . date('m/Y', strtotime($ym . '-01')), $lrCompact ? ($lrLeadC ? '<a class="more" href="' . e(url('phong-live', ['tab' => 'ket-qua'])) . '#target">Điền target</a>' : '') : $rMonthNav, 'Vượt target của mình: thưởng ' . num($goal['pct'], fmod($goal['pct'], 1) ? 1 : 0) . '% phần doanh thu live vượt. Chỉ tính TikTok, không tính Shopee') ?>
        <?php if (!$months): ?><p class="muted"><?= $lrMgr ? 'Chưa có người live nào. Thêm ở tab Người live.' : 'Tài khoản của bạn chưa gắn với người live nào. Nhờ quản lý gắn ở tab Người live.' ?></p><?php else: ?>
        <div class="table-wrap"><table class="table lr-table"><thead><tr><th>Người live</th><th class="num">Target tháng</th><th class="num">DT TikTok</th><th class="lr-goal-h">Tiến độ</th><th class="num">Còn thiếu</th><th class="num">Hoa hồng</th><th class="num">Thưởng</th><th class="num" title="Hoa hồng + thưởng">Tổng</th></tr></thead><tbody>
            <?php foreach ($months as $m): $pc = $m['rev'] / max(1, $m['target']) * 100; ?>
                <tr><td><span class="lr-who"><?= LiveRoom::avatar($m['host'], 'lr-av sm') ?><?= e($m['name']) ?></span></td><td class="num"><?php if ($lrLead): ?><input class="lr-tg" form="lr-target" name="target[<?= e($m['who']) ?>]" inputmode="numeric" aria-label="Target tháng của <?= e($m['name']) ?>" value="<?= number_format($m['target'], 0, ',', '.') ?>"><?php else: ?><?= $rMoney($m['target']) ?><?php endif; ?></td><td class="num"><b><?= $rMoney($m['rev']) ?></b></td>
                    <td><div class="lr-goal"><div class="lr-kpi-bar"><i class="<?= $rLock ? '' : ($pc >= 100 ? 'ok' : ($pc >= 70 ? 'mid' : 'low')) ?>" style="width:<?= $rLock ? 0 : min(100, round($pc, 1)) ?>%"></i></div><b><?= $rLock ? RevLock::STARS : num($pc, $pc < 10 ? 1 : 0) . '%' ?></b></div></td>
                    <td class="num"><?= $rMoney(max(0, $m['target'] - $m['rev'])) ?></td><td class="num"><?= $rMoney($m['commission']) ?><br><small class="muted"><?= num((float) ($m['host']['commission_pct'] ?? 0), fmod((float) ($m['host']['commission_pct'] ?? 0), 1) ? 2 : 0) ?>%<?= $m['wait'] ? ' · ' . $m['wait'] . ' phiên chờ số' : '' ?></small></td><td class="num"><?= $rMoney($m['bonus']) ?></td><td class="num ok"><b><?= $rMoney($m['commission'] + $m['bonus']) ?></b></td></tr>
            <?php endforeach; ?></tbody></table></div>
        <?php endif; ?>
        <?php if ($lrLead && $months): ?>
            <form id="lr-target" class="lr-tgform" method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="targets"><input type="hidden" name="ym" value="<?= e($ym) ?>"><input type="hidden" name="back" value="<?= e($rUrl()) ?>#target">
                <span class="muted">Điền target tháng <?= e(date('m/Y', strtotime($ym . '-01'))) ?> ở cột Target tháng rồi bấm Lưu.</span> <button class="btn-gold sm"><?= icon('check', 'ico sm') ?> Lưu target</button></form>
        <?php endif; ?>
        <?php if ($lrMgr && !$lrCompact): ?>
            <details class="lr-det"><summary>Đổi target mặc định và % thưởng</summary><form class="lr-kpiform" method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="goal"><input type="hidden" name="back" value="<?= e($rUrl()) ?>">
                <label>Target mặc định / bạn / tháng (đ) <input name="target" inputmode="numeric" value="<?= $goal['target'] ?>"></label> <label>Thưởng phần vượt (%) <input name="pct" inputmode="decimal" value="<?= e((string) $goal['pct']) ?>"></label> <button class="btn-gold sm">Lưu</button></form></details>
        <?php endif; ?>
    </section>

    <section class="panel">
        <?= ph('chart', $lrCompact ? 'Kết quả live từng bạn (30 ngày)' : 'Tổng hợp từng bạn', $lrCompact ? '<a class="more" href="' . e(url('phong-live', ['tab' => 'ket-qua'])) . '">Xem từng phiên</a>' : '<span class="muted">' . e(date('d/m', strtotime($rFrom)) . ' – ' . date('d/m/Y', strtotime($rTo))) . '</span>') ?>
        <?php if (!$rep['people']): ?><p class="muted">Chưa có phiên live nào trong khoảng này. Bấm Bắt đầu ở Phòng Live khi lên live<?= $lrMgr && $rep['open'] ? ', hoặc gán phiên TikTok đã live cho từng bạn' . ($lrCompact ? ' ở trang Kết quả từng bạn' : ' ở bảng bên dưới') : '' ?>.</p><?php else: ?>
        <div class="table-wrap"><table class="table lr-table"><thead><tr><th>#</th><th>Người live</th><th class="num">Phiên</th><th class="num">Giờ live</th><th class="num">Đơn từ live</th><th class="num">Doanh thu live</th><th class="num">DT / giờ</th><th class="num">Người xem</th><th class="num">Xem ra đơn</th><th class="num">Phiên tốt nhất</th></tr></thead><tbody>
            <?php foreach ([...$rep['people'], ['who' => '', 'host' => null, 'name' => 'Tổng cộng', 'sum' => $rT]] as $i => $p): $s = $p['sum']; $all = $p['who'] === ''; ?>
                <tr<?= $all ? ' class="sum"' : '' ?>><td><?= $all ? '' : $i + 1 ?></td><td><?php if ($all): ?><b>Tổng cộng</b><?php else: ?><a class="lr-who" href="<?= e($rUrl($lrAll ? ['ban' => $p['who']] : [])) ?>"><?= LiveRoom::avatar($p['host'], 'lr-av sm') ?><?= e($p['name']) ?></a><?php endif; ?></td>
                    <td class="num"><?= num($s['n']) ?><?php if ($s['n'] > $s['n_ok']): ?><br><small class="muted"><?= $s['n'] - $s['n_ok'] ?> chưa có số</small><?php endif; ?></td><td class="num"><?= $rDur($s['sec']) ?></td><td class="num"><?= $rNum($s['orders']) ?></td><td class="num"><b><?= $rMoney($s['rev']) ?></b></td><td class="num"><?= $rMoney($s['per_hour']) ?></td>
                    <td class="num"><?= $rNum($s['viewers']) ?></td><td class="num"><?= $s['cvr'] !== null ? num($s['cvr'], 2) . '%' : '—' ?></td><td class="num"><?= $s['best'] ? $rMoney($s['best']['rev']) . '<br><small class="muted">' . e(date('d/m', $s['best']['start'])) . '</small>' : '—' ?></td></tr>
            <?php endforeach; ?></tbody></table></div>
        <?php endif; ?>
        <p class="muted lr-note">Đơn và doanh thu là số TikTok trả riêng cho phiên LIVE<?= $rep['latest'] !== '' ? ', hiện có đến ngày ' . e(date('d/m', strtotime($rep['latest']))) : '' ?>. Phiên mới hơn hiện "Chờ TikTok" và chưa cộng vào tổng.</p>
    </section>

<?php if (!$lrCompact): ?>
    <?php foreach ($rep['people'] as $p): $s = $p['sum']; ?>
        <section class="panel">
            <details class="lr-person" <?= count($rep['people']) <= 6 ? 'open' : '' ?>>
                <summary><span class="lr-who"><?= LiveRoom::avatar($p['host'], 'lr-av sm') ?><b><?= e($p['name']) ?></b></span><span class="muted"><?= num($s['n']) ?> phiên · <?= $rDur($s['sec']) ?> · <?= $rNum($s['orders']) ?> đơn · <?= $rMoney($s['rev']) ?>đ</span></summary>
                <div class="table-wrap"><table class="table lr-table"><thead><tr><th>Phiên live</th><th class="num">Thời lượng</th><th class="num">Đơn từ live</th><th class="num">Doanh thu live</th><th class="num">DT / giờ</th><th class="num">Người xem</th><th class="num">Đỉnh</th><th class="num">Xem TB</th><th class="num">Click SP</th><th class="num" title="Mọi đơn của shop đặt trong giờ live, để tham khảo">Cả shop</th><?php if ($lrMgr): ?><th></th><?php endif; ?></tr></thead><tbody>
                <?php foreach ($p['rows'] as $r): $v = $r['state'] === 'ok'; ?>
                    <tr><td><b><?= $r['src'] === 'nhat-ky' ? e(date('d/m', $r['start'])) : e(date('H:i', $r['start']) . ' – ' . ($r['end'] ? date('H:i', $r['end']) : '…')) . '</b> <small class="muted">' . e(date('d/m', $r['start'])) . '</small><b>' ?></b> <span class="pill gray"><?= $rSrc[$r['src']] ?></span>
                            <?php if (!$v): ?><span class="pill <?= $rState[$r['state']][0] ?>"><?= $rState[$r['state']][1] ?></span><?php endif; ?><?php if ($r['split']): ?> <span class="pill blue" title="Phiên TikTok này có nhiều bạn hoặc còn giờ chưa rõ ai live, số được chia theo số giờ của bạn này">Chia theo giờ</span><?php endif; ?>
                            <?php $sub = trim(($r['acc'] ? '@' . implode(', @', array_keys($r['acc'])) : '') . ($r['title'] !== '' ? ' · ' . mb_substr($r['title'], 0, 70) : ''), ' ·'); if ($sub !== ''): ?><br><small class="muted"><?= e($sub) ?></small><?php endif; ?></td>
                        <td class="num"><?= $rDur($r['sec']) ?></td><td class="num"><?= $v ? $rNum($r['orders']) : '—' ?></td><td class="num"><b><?= $v ? $rMoney($r['rev']) : '—' ?></b></td><td class="num"><?= $v && $r['sec'] >= 60 ? $rMoney($r['rev'] / ($r['sec'] / 3600)) : '—' ?></td>
                        <td class="num"><?= $v ? $rNum($r['viewers']) : '—' ?></td><td class="num"><?= $v && $r['pcu'] ? num($r['pcu']) : '—' ?></td><td class="num"><?= $v && $r['avg'] ? num($r['avg']) . 's' : '—' ?></td><td class="num"><?= $v ? $rNum($r['clicks']) : '—' ?></td>
                        <td class="num muted"><?= $r['shop_orders'] === null ? '—' : num($r['shop_orders']) . ' đơn<br><small>' . $rMoney($r['shop_rev']) . '</small>' ?></td>
                        <?php if ($lrMgr): ?><td class="lr-acts"><?php if ($r['src'] === 'tiktok'): ?><form method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="assign"><input type="hidden" name="host_id" value="0"><input type="hidden" name="live[]" value="<?= e($r['live_id']) ?>"><input type="hidden" name="back" value="<?= e($rUrl()) ?>"><button class="lr-ib" title="Bỏ gán phiên này"><?= icon('x', 'ico sm') ?></button></form>
                            <?php elseif ($r['src'] === 'nhat-ky'): ?><a class="lr-ib" title="Mở nhật ký" href="<?= e(url('ql', ['e' => 'live_sessions', 'id' => $r['id']])) ?>"><?= icon('edit', 'ico sm') ?></a>
                            <?php else: $rd = date('Y-m-d', $r['start']); ?><a class="lr-ib" title="Sửa phiên" href="<?= e(url('phong-live', ['tab' => 'bao-cao', 'from' => $rd, 'to' => $rd, 'loai' => $r['src'] === 'tay' ? 'manual' : 'auto', 'sua' => $r['id']])) ?>#form-bc"><?= icon('edit', 'ico sm') ?></a><?php endif; ?></td><?php endif; ?></tr>
                <?php endforeach; ?></tbody></table></div>
            </details>
        </section>
    <?php endforeach; ?>

    <?php if ($lrMgr && $rWho === null): $rHosts = LiveRoom::hosts(true); ?>
        <section class="panel">
            <?= ph('users', 'Phiên TikTok chưa rõ ai live', '<span class="pill">' . count($rep['open']) . ' phiên</span>', 'Phiên trên tài khoản TikTok của công ty mà chưa ai bấm Bắt đầu. Chọn phiên, chọn bạn live rồi bấm Gán.') ?>
            <?php if (!LiveRoom::ownAccounts()): ?><p class="muted">Chưa cài tài khoản TikTok của công ty. Mở tab Đang live, khung Xem live, bấm "Cài tài khoản".</p>
            <?php elseif (!$rep['open']): ?><p class="muted">Không còn phiên nào chờ gán trong khoảng này.</p>
            <?php elseif (!$rHosts): ?><p class="muted">Thêm các bạn live ở <a class="gold" href="<?= e(url('phong-live', ['tab' => 'nguoi-live'])) ?>">tab Người live</a> trước, rồi quay lại gán.</p>
            <?php else: ?>
            <form method="post" action="<?= e(url('phong-live-luu')) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="assign"><input type="hidden" name="back" value="<?= e($rUrl()) ?>">
                <div class="lr-assign"><select name="host_id" required><option value="">Chọn bạn live</option><?php foreach ($rHosts as $h): ?><option value="<?= (int) $h['id'] ?>"><?= e($h['name']) ?></option><?php endforeach; ?></select><button class="btn-gold sm"><?= icon('check', 'ico sm') ?> Gán phiên đã chọn</button></div>
                <div class="table-wrap"><table class="table lr-table"><thead><tr><th></th><th>Phiên live</th><th class="num">Thời lượng</th><th class="num">Đơn</th><th class="num">Doanh thu</th><th class="num">Người xem</th></tr></thead><tbody>
                <?php foreach (array_slice($rep['open'], 0, 200) as $l): $k = $l['shop_id'] . ':' . $l['id']; ?>
                    <tr><td><input type="checkbox" name="live[]" value="<?= e($k) ?>" id="lv<?= e($l['id']) ?>" aria-label="Chọn phiên"></td><td><label for="lv<?= e($l['id']) ?>"><b><?= e(date('H:i', (int) $l['start_time']) . ' – ' . date('H:i', (int) $l['end_time'])) ?></b> <small class="muted"><?= e(date('d/m', (int) $l['start_time'])) ?></small><br><small class="muted">@<?= e($l['username']) ?><?= $l['title'] !== '' ? ' · ' . e(mb_substr($l['title'], 0, 70)) : '' ?></small></label></td>
                        <td class="num"><?= $rDur(max(0, (int) $l['end_time'] - (int) $l['start_time'])) ?></td><?php if ($l['cho']): ?><td class="num" colspan="3"><span class="pill gold">Chờ TikTok</span></td><?php else: ?><td class="num"><?= num((int) $l['sku_orders']) ?></td><td class="num"><?= $rMoney($l['gmv']) ?></td><td class="num"><?= num((int) $l['viewers']) ?></td><?php endif; ?></tr>
                <?php endforeach; ?></tbody></table></div>
                <?php if (count($rep['open']) > 200): ?><p class="muted">Đang hiện 200 phiên mới nhất. Chọn khoảng ngày ngắn hơn để thấy phiên cũ.</p><?php endif; ?>
            </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
<?php endif; ?>
</div>

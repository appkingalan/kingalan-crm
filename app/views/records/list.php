<?php
/** @var array $def @var array $res @var array $range @var array $filters @var int $pg @var int $per @var ?string $flash @var bool $board */
$board = !empty($board);
$range ??= [];
$sort ??= [];
$cols = array_values(array_filter($def['list'], static fn ($c) => empty($def['fields'][$c]['private']) || Perm::seesPrivate($def)));
$q = (string) ($_GET['q'] ?? '');
$query = array_filter(['e' => $def['key'], 'q' => $q, 'xem' => $board ? 'the' : ''] + $filters + ['mine' => $_GET['mine'] ?? '', 'thieu_gia_von' => $def['key'] === 'products' && ($_GET['thieu_gia_von'] ?? '') === '1' ? '1' : '', 'sap_het' => $def['key'] === 'products' && ($_GET['sap_het'] ?? '') === '1' ? '1' : '', 'qua_han' => !empty($def['overdue']) && ($_GET['qua_han'] ?? '') === '1' ? '1' : '', 'con_no' => !empty($def['unpaid']) && ($_GET['con_no'] ?? '') === '1' ? '1' : '', 'tinh' => $def['key'] === 'customers' ? trim((string) ($_GET['tinh'] ?? '')) : '', 'thieu' => DataQuality::label($def['key'], (string) ($_GET['thieu'] ?? '')) !== null ? (string) $_GET['thieu'] : '', 'hen' => $def['key'] === 'customers' && ($_GET['hen'] ?? '') === '1' ? '1' : '', 'hd' => $def['key'] === 'employees' && ($_GET['hd'] ?? '') === '1' ? '1' : '', 'lau' => $def['key'] === 'customers' && in_array((int) ($_GET['lau'] ?? 0), [30, 60, 90], true) ? (string) (int) $_GET['lau'] : '', 'tu' => $range['tu'] ?? '', 'den' => $range['den'] ?? '', 'sx' => $sort['sx'] ?? '', 'chieu' => $sort['chieu'] ?? ''], static fn ($v) => $v !== '');
$pages = (int) ceil($res['total'] / $per);
$here = url('ql', $query + ($pg > 1 ? ['trang' => $pg] : []));
$bulk = Perm::isManager() ? Records::bulkFields($def) : [];
?>
<div class="dash">
    <?= hero_deco($def['icon'], $def['title'], 'Có ' . num($res['total']) . ' ' . $def['one'] . ($q !== '' || array_filter($filters) ? ' khớp điều kiện lọc' : '') . '. Bấm vào một dòng để xem, sửa, bình luận.',
        '<div class="hero-btns"><a class="btn-gold" href="' . e(url('ql', ['e' => $def['key'], 'new' => 1, 'back' => $here])) . '">' . icon('plus', 'ico sm') . ($def['key'] === 'contents' ? 'Viết kịch bản / nội dung' : 'Thêm ' . e($def['one'])) . '</a>'
        . ($def['key'] === 'products' ? '<form method="post" action="' . e(url('sp-tiktok')) . '" style="display:inline">' . csrf_field()
            . '<button class="btn-ghost" type="submit" title="Thêm mọi SKU đang có trên TikTok Shop vào danh mục, giá vốn để trống, không ghi đè dữ liệu đã nhập">' . icon('download', 'ico sm') . 'Lấy SKU từ TikTok Shop</button></form>'
            . '<form method="post" action="' . e(url('sp-shopee')) . '" style="display:inline">' . csrf_field()
            . '<button class="btn-ghost" type="submit" title="Thêm mọi SKU đang có trên Shopee vào danh mục, giá vốn để trống, không ghi đè dữ liệu đã nhập">' . icon('download', 'ico sm') . 'Lấy SKU từ Shopee</button></form>' : '')
        . (in_array($def['key'], ['products', 'customers'], true) ? '<a class="btn-ghost" href="' . e(url('bang-gia')) . '" target="_blank" rel="noopener" title="Bảng giá sỉ / lẻ in hoặc lưu PDF gửi đại lý (không có giá vốn)">' . icon('file', 'ico sm') . 'Bảng giá</a>' : '')
        . '<a class="btn-ghost" href="' . e(url('ql-csv', $query)) . '">' . icon('download', 'ico sm') . 'Xuất Excel</a>'
        . (Perm::isManager() && !in_array($def['key'], ['orders', 'purchase_orders'], true) ? '<a class="btn-ghost" href="' . e(url('ql-nhap', ['e' => $def['key']])) . '">' . icon('upload', 'ico sm') . 'Nhập từ Excel</a>' : '')
        . (isset($def['page']) ? '<a class="btn-ghost" href="' . e(url($def['page'])) . '">' . icon('chart', 'ico sm') . 'Bảng điều hành</a>' : '')
        . (Perm::isManager() ? '<a class="btn-ghost" href="' . e(url('nhat-ky', ['e' => $def['key']])) . '">' . icon('activity', 'ico sm') . 'Nhật ký thao tác</a>' : '')
        . '<a class="btn-ghost" href="' . e(url('huong-dan', ['m' => $def['page'] ?? $def['module']])) . '">' . icon('help', 'ico sm') . 'Hướng dẫn</a>' . data_tag(true) . '</div>') ?>
    <?php require __DIR__ . '/_flash.php'; ?>
    <?php if (!empty($def['overdue']) && ($_GET['qua_han'] ?? '') === '1' && Perm::isManager() && $res['total'] > 0): ?>
        <form class="nudge-all" method="post" action="<?= e(url('viec-nhac-het', ['e' => $def['key']])) ?>" data-confirm="Gửi 1 thông báo cho mỗi người đang có mục quá hạn?"><?= csrf_field() ?>
            <span><?= icon('bell', 'ico sm') ?> <?= num($res['total']) ?> <?= e($def['overdue']['what']) ?> quá hạn. Gửi mỗi người phụ trách 1 thông báo tóm tắt mục trễ của họ (bỏ qua việc vừa nhắc trong 2 giờ).</span>
            <button class="btn-gold sm" type="submit">Nhắc tất cả</button>
        </form>
    <?php endif; ?>
    <?php require __DIR__ . '/_tabs.php'; ?>
    <?php if ($def['key'] === 'products' && Perm::isManager()):
        $cr = CostRules::get();
        $crRows = [];
        foreach ($cr['components'] as $c) { foreach ($c['units'] as $u => $v) { $crRows[] = [$c['key'], $u, $v]; } }
        $crRows[] = ['', '', '']; $crRows[] = ['', '', ''];
        $crSum = implode(', ', array_map(static fn ($r) => $r[0] . ' ' . num((int) $r[2]) . 'đ/' . $r[1], array_filter($crRows, static fn ($r) => $r[0] !== ''))); ?>
        <details class="panel" style="padding:10px 14px">
            <summary><b>Giá vốn tự tính theo quy cách</b> <span class="muted">(<?= e($crSum) ?> · combo tự cộng theo số lượng từng loại)</span></summary>
            <form method="post" action="<?= e(url('gia-von-quy-cach')) ?>" style="margin-top:10px">
                <?= csrf_field() ?>
                <div style="overflow-x:auto"><table class="table" style="font-size:13px;max-width:640px">
                    <thead><tr><th>Loại sản phẩm (từ khoá trong tên)</th><th>Đơn vị</th><th>Giá vốn / đơn vị</th></tr></thead>
                    <tbody><?php foreach ($crRows as [$k, $u, $c]): ?>
                        <tr><td><input name="ckey[]" value="<?= e((string) $k) ?>" placeholder="vd: sữa rửa mặt" style="width:100%"></td>
                            <td><input name="unit[]" value="<?= e((string) $u) ?>" size="6" placeholder="vd: chai"></td>
                            <td><input aria-label="Giá vốn mỗi đơn vị" name="unit_cost[]" value="<?= $c !== '' ? e(num((int) $c)) : '' ?>" size="9" inputmode="numeric"></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
                <button class="btn-gold" type="submit" style="margin-top:8px">Lưu &amp; áp dụng</button>
            </form>
            <?php $pv = CostRules::preview(); if ($pv): ?>
                <div style="overflow-x:auto;margin-top:10px"><table class="table" style="font-size:13px">
                    <thead><tr><th>Mã SKU</th><th>Sản phẩm</th><th>Phân loại TikTok</th><th>Tự tính</th><th>Giá vốn đang lưu</th></tr></thead>
                    <tbody><?php foreach ($pv as $r): ?>
                        <tr><td><a class="gold" href="<?= e(url('ql', ['e' => 'products', 'id' => $r['id']])) ?>"><?= e($r['sku']) ?></a></td>
                            <td><?= e(mb_strimwidth(preg_replace('/ – \S+$/u', '', $r['name']), 0, 60, '…')) ?></td>
                            <td><?= $r['variant'] !== '' ? e($r['variant']) : '<span class="muted">—</span>' ?></td>
                            <td><?= $r['auto'] !== null ? num($r['auto']) . 'đ' : '<span class="muted">chưa đọc được</span>' ?></td>
                            <td><?= $r['cost'] !== null ? num($r['cost']) . 'đ' : '<span class="muted">trống</span>' ?></td></tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
            <p class="muted" style="margin:8px 0 0">Đọc số lượng từ tên phân loại TikTok (vd "Combo 4 gói" = 4 × giá gói, "1 chai + 2 gói" = 1 chai nước tẩy trang + 2 gói bông), mã SKU hoặc tên. Loại chỉ có 1 đơn vị (chai, hộp 2in1...) không ghi số thì tính 1. Chỉ điền ô giá vốn đang trống hoặc do quy tắc này điền; giá anh sửa tay được giữ. Combo không rõ số lượng từng loại (cột Tự tính "chưa đọc được") thì anh nhập tay.</p>
        </details>
    <?php endif; ?>

    <form class="panel rec-filter" method="get" action="/">
        <input type="hidden" name="p" value="ql"><input type="hidden" name="e" value="<?= e($def['key']) ?>">
        <?php if (($thieuL = DataQuality::label($def['key'], (string) ($_GET['thieu'] ?? ''))) !== null): $tq = $query; unset($tq['thieu']); ?><input type="hidden" name="thieu" value="<?= e((string) $_GET['thieu']) ?>"><a class="pill gold" href="<?= e(url('ql', $tq)) ?>" title="Bỏ lọc"><?= e($thieuL) ?> ×</a><?php endif; ?>
        <label class="rec-search"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="<?= $def['key'] === 'prompts' ? 'Tìm prompt hoặc hỏi số liệu, VD: doanh thu live tháng 11' : 'Tìm ' . e($def['one']) . '...' ?>"></label>
        <?php $fltN = count(array_diff_key($query, ['e' => 1, 'q' => 1, 'xem' => 1])); ?>
        <button type="button" class="btn-ghost sm flt-btn" data-flt aria-expanded="false"><?= icon('filter', 'ico sm') ?> Lọc<?= $fltN ? ' <b>' . $fltN . '</b>' : '' ?></button>
        <?php foreach ($def['filters'] ?? [] as $col): $f = $def['fields'][$col]; ?>
            <select name="<?= e($col) ?>" onchange="this.form.submit()" aria-label="<?= e($f['label']) ?>">
                <option value=""><?= e($f['label']) ?>: tất cả</option>
                <?php
                $opts = match ($f['type']) {
                    'select' => array_combine($f['options'], $f['options']),
                    'user' => Users::names(),
                    'ref' => Records::options($f['ref']),
                    default => array_column(Records::query("SELECT DISTINCT `$col` v FROM {$def['table']} WHERE `$col` IS NOT NULL ORDER BY v DESC LIMIT 50"), 'v', 'v'),
                };
                foreach ($opts as $v => $l): ?>
                    <option value="<?= e($v) ?>" <?= (string) $v === $filters[$col] ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endforeach; ?>
        <?php if ($def['key'] === 'products'): ?><label class="rec-check" title="SKU bán được trong 30 ngày nhưng giá vốn còn trống"><input type="checkbox" name="thieu_gia_von" value="1" <?= ($_GET['thieu_gia_von'] ?? '') === '1' ? 'checked' : '' ?> onchange="this.form.submit()"> Đang bán, thiếu giá vốn</label><label class="rec-check" title="Đang bán, tồn kho ≤ mức tồn tối thiểu"><input type="checkbox" name="sap_het" value="1" <?= ($_GET['sap_het'] ?? '') === '1' ? 'checked' : '' ?> onchange="this.form.submit()"> Sắp hết hàng</label><?php endif; ?>
        <?php if (!empty($def['overdue'])): ?><label class="rec-check" title="<?= e('Đã qua ' . mb_strtolower(Records::colLabel($def, $def['overdue']['col'])) . ' mà chưa ' . implode(' / ', $def['overdue']['done'])) ?>"><input type="checkbox" name="qua_han" value="1" <?= ($_GET['qua_han'] ?? '') === '1' ? 'checked' : '' ?> onchange="this.form.submit()"> Quá hạn<?php if (($res['late_n'] ?? 0) > 0): ?> <b class="late-n"><?= num((int) $res['late_n']) ?></b><?php endif; ?></label><?php endif; ?>
        <?php if (!empty($def['unpaid'])): ?><label class="rec-check" title="Tổng tiền lớn hơn số đã thanh toán"><input type="checkbox" name="con_no" value="1" <?= ($_GET['con_no'] ?? '') === '1' ? 'checked' : '' ?> onchange="this.form.submit()"> <?= e($def['unpaid']['label']) ?></label><?php endif; ?>
        <?php if ($def['key'] === 'employees'): ?><label class="rec-check" title="Hợp đồng có thời hạn đã hết hoặc hết trong 30 ngày tới (nhân sự chưa nghỉ việc)"><input type="checkbox" name="hd" value="1" <?= ($_GET['hd'] ?? '') === '1' ? 'checked' : '' ?> onchange="this.form.submit()"> HĐ sắp / đã hết hạn</label><?php endif; ?>
        <?php if ($def['key'] === 'customers'): $lau = (int) ($_GET['lau'] ?? 0); ?>
            <select name="lau" onchange="this.form.submit()" title="Khách chưa có đơn, phiếu CSKH, bình luận hay tin Zalo trong khoảng này">
                <option value="">Liên hệ: tất cả</option>
                <?php foreach ([30, 60, 90] as $n): ?><option value="<?= $n ?>" <?= $lau === $n ? 'selected' : '' ?>>Chưa liên hệ ≥ <?= $n ?> ngày</option><?php endforeach; ?>
            </select>
            <label class="rec-check" title="Khách đã tới / qua ngày Hẹn liên hệ lại"><input type="checkbox" name="hen" value="1" <?= ($_GET['hen'] ?? '') === '1' ? 'checked' : '' ?> onchange="this.form.submit()"> Đến hẹn liên hệ</label>
            <?php $tinh = trim((string) ($_GET['tinh'] ?? '')); $prov = Regions::inUse(); if ($prov || $tinh !== ''): ?>
                <select name="tinh" onchange="this.form.submit()" title="Theo 34 tỉnh mới, gồm tỉnh cũ đã gộp (VD Bình Dương trong TP. Hồ Chí Minh)">
                    <option value="">Tỉnh: tất cả</option>
                    <?php foreach (array_keys($prov) as $pn): ?><option value="<?= e($pn) ?>" <?= $tinh !== '' && Regions::current($tinh) === $pn ? 'selected' : '' ?>><?= e($pn) ?></option><?php endforeach; ?>
                </select>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!empty($def['date_col'])):
            $dq = $query; unset($dq['tu'], $dq['den']);
            $presets = ['Hôm nay' => [date('Y-m-d'), date('Y-m-d')], '7 ngày' => [date('Y-m-d', strtotime('-6 day')), date('Y-m-d')],
                'Tháng này' => [date('Y-m-01'), date('Y-m-d')], 'Tháng trước' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('first day of last month'))]]; ?>
            <span class="rec-dates" title="Lọc theo <?= e(mb_strtolower(Records::colLabel($def, $def['date_col']))) ?>">
                <input type="date" name="tu" value="<?= e($range['tu'] ?? '') ?>" aria-label="Từ ngày" onchange="this.form.submit()">
                <span>→</span>
                <input type="date" name="den" value="<?= e($range['den'] ?? '') ?>" aria-label="Đến ngày" onchange="this.form.submit()">
                <?php foreach ($presets as $pl => [$pa, $pb]): ?><a class="<?= ($range['tu'] ?? '') === $pa && ($range['den'] ?? '') === $pb ? 'on' : '' ?>" href="<?= e(url('ql', $dq + ['tu' => $pa, 'den' => $pb])) ?>"><?= e($pl) ?></a><?php endforeach; ?>
            </span>
        <?php endif; ?>
        <label class="rec-check"><input type="checkbox" name="mine" value="1" <?= ($_GET['mine'] ?? '') === '1' ? 'checked' : '' ?> onchange="this.form.submit()"> Của tôi</label>
        <?php if ($board): ?><input type="hidden" name="xem" value="the"><?php endif; ?>
        <button class="btn-ghost sm" type="submit">Lọc</button>
        <?php if (Board::conf($def['key'])): $tq = $query; unset($tq['xem']); ?>
            <span class="view-tog"><a class="<?= $board ? '' : 'on' ?>" href="<?= e(url('ql', $tq)) ?>"><?= icon('layers', 'ico xs') ?> Bảng</a><a class="<?= $board ? 'on' : '' ?>" href="<?= e(url('ql', $tq + ['xem' => 'the'])) ?>"><?= icon('apps', 'ico xs') ?> Dạng thẻ</a></span>
        <?php endif; ?>
        <?php if (count($query) > 1): ?><a class="more" href="<?= e(url('ql', ['e' => $def['key']])) ?>">Xoá lọc</a><?php endif; ?>
    </form>
    <?php $sv = SavedViews::get($def['key']); $svQs = http_build_query(array_diff_key($query, ['e' => 1])); $svOn = false;
    if ($sv || count($query) > 1): ?>
        <div class="saved-views">
            <span class="muted"><?= icon('filter', 'ico xs') ?> Bộ lọc của tôi:</span>
            <?php foreach ($sv as $i => $v): $on = SavedViews::same($v['q'], $query); $svOn = $svOn || $on; ?>
                <span class="sv-chip<?= $on ? ' on' : '' ?>"><a href="<?= e(url('ql', $v['q'])) ?>"><?= e($v['n']) ?></a><form method="post" action="<?= e(url('ql-loc', ['e' => $def['key']])) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="xoa"><input type="hidden" name="i" value="<?= $i ?>"><input type="hidden" name="qs" value="<?= e($svQs) ?>"><button type="submit" title="Xoá bộ lọc này" aria-label="Xoá">×</button></form></span>
            <?php endforeach; ?>
            <?php if (count($query) > 1 && !$svOn): ?>
                <form class="sv-new" method="post" action="<?= e(url('ql-loc', ['e' => $def['key']])) ?>"><?= csrf_field() ?><input type="hidden" name="qs" value="<?= e($svQs) ?>"><input name="ten" maxlength="40" required placeholder="Đặt tên bộ lọc đang xem"><button class="btn-ghost sm" type="submit">Lưu bộ lọc</button></form>
            <?php elseif (!$sv): ?><small class="muted">Chọn điều kiện lọc rồi lưu lại để lần sau bấm 1 lần.</small><?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($def['key'] === 'prompts' && mb_strlen(trim($q)) >= 4):
        $aiAns = AiOffline::answer($q, true);
        if ($aiAns !== null && AiOffline::$used) {
            Records::log('ai', 'ai', 0, 'Thư viện Prompt hỏi nhanh: ' . implode(', ', AiOffline::$used));
        } ?>
        <section class="panel prompt-ai">
            <?= ph('sparkles', 'KA AI trả lời: ' . $q, '', $aiAns !== null ? 'Số liệu thật từ CRM và các sàn đã kết nối, tính tại ' . date('H:i d/m') : '') ?>
            <?php if ($aiAns !== null): ?>
                <div class="prompt-ai-ans"><?= nl2br(e($aiAns)) ?></div>
            <?php else: ?>
                <p class="muted" style="margin:0">Câu này không phải câu hỏi số liệu em tự trả lời được ngay ở đây (ví dụ: "doanh thu live tháng 11", "doanh thu tháng trước và hôm nay, thực nhận sau hoàn huỷ", "top 10 sản phẩm bán chạy 7 ngày qua"). Bấm nút dưới để hỏi KA AI.</p>
            <?php endif; ?>
            <div class="form-foot" style="justify-content:flex-start;margin-top:10px">
                <button type="button" class="btn-ghost sm" data-ai-ask="<?= e($q) ?>"><?= icon('send', 'ico sm') ?> Hỏi tiếp KA AI</button>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($board): $bc = Board::conf($def['key']); $cols3 = Board::columns($def, $res['rows']); ?>
        <?php if ($res['total'] > count($res['rows'])): ?><p class="muted" style="margin:0">Đang hiện <?= count($res['rows']) ?>/<?= num($res['total']) ?> <?= e($def['one']) ?> đầu tiên, lọc thêm để xem phần còn lại.</p><?php endif; ?>
        <div class="kb" data-kb="<?= e($def['key']) ?>" data-kb-url="<?= e(url('ql-keo')) ?>" data-csrf="<?= e(csrf_token()) ?>">
            <?php foreach ($cols3 as $name => $col): ?>
                <?php $kbLateN = 0; if (!empty($def['overdue'])) { $col['rows'] = array_map(static fn ($r) => $r + ['_late' => Records::isOverdue($def, $r)], $col['rows']); $kbLateN = count(array_filter(array_column($col['rows'], '_late'))); usort($col['rows'], static fn ($a, $b) => $b['_late'] <=> $a['_late']); } // thẻ trễ hạn lên đầu cột ?>
                <section class="kb-col" data-kb-col="<?= e($name) ?>">
                    <header><b><?= e($name) ?></b> <span class="pill"><?= count($col['rows']) ?></span><?php if ($kbLateN): ?><span class="late-n" title="Thẻ quá hạn trong cột">⚠ <?= $kbLateN ?></span><?php endif; ?><?php if ($bc['sum']): ?><small data-kb-sum><?= $col['sum'] > 0 ? e($def['key'] === 'orders' ? RevLock::money(money_short($col['sum'])) : money_short($col['sum'])) : '' ?></small><?php endif; ?></header>
                    <div class="kb-list">
                        <?php foreach ($col['rows'] as $r): ?>
                            <?php $kbLate = !empty($r['_late']); ?>
                            <a class="kb-card<?= $kbLate ? ' kb-late' : '' ?>" draggable="true" data-kb-id="<?= (int) $r['id'] ?>" data-kb-val="<?= $bc['sum'] ? (float) ($r[$bc['sum']] ?? 0) : 0 ?>" href="<?= e(url('ql', ['e' => $def['key'], 'id' => $r['id'], 'back' => $here])) ?>">
                                <b><?= e(mb_strimwidth((string) ($r[$bc['title']] ?? ''), 0, 90, '…')) ?></b><?= $def['key'] === 'tasks' ? Checklist::chip($r) : '' ?><?= $kbLate ? '<span class="kb-late-tag">⚠ Quá hạn</span>' : '' ?>
                                <?php if ($bc['sum'] && (float) ($r[$bc['sum']] ?? 0) > 0): ?><span class="kb-val"><?= e(vnd((float) $r[$bc['sum']])) ?></span><?php endif; ?>
                                <small><?php $bits = []; foreach ($bc['sub'] as $sf) { if (($r[$sf] ?? '') !== '' && $r[$sf] !== null) { $bits[] = Records::colType($def, $sf) === 'phone' ? (string) $r[$sf] : trim(html_entity_decode(strip_tags(Records::display($def, $sf, $r)), ENT_QUOTES)); } } echo e(implode(' · ', array_unique($bits))); ?></small>
                            </a>
                        <?php endforeach; ?>
                        <?php if (!$col['rows']): ?><p class="kb-empty">Kéo thẻ vào đây</p><?php endif; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
    <section class="panel">
        <?php if (!$res['rows']): ?>
            <div class="rec-empty">
                <?= icon($def['icon']) ?>
                <h2><?= $q !== '' || array_filter($filters) ? 'Không có kết quả' : 'Chưa có ' . e($def['one']) . ' nào' ?></h2>
                <p class="muted">Bấm "Thêm <?= e($def['one']) ?>" để nhập dữ liệu đầu tiên.</p>
                <a class="btn-gold" href="<?= e(url('ql', ['e' => $def['key'], 'new' => 1, 'back' => $here])) ?>"><?= icon('plus', 'ico sm') ?> Thêm <?= e($def['one']) ?></a>
            </div>
        <?php else: ?>
            <?php if ($bulk): $un = array_column(Users::all(true), "name", "username"); ?>
                <form class="rec-bulk" id="recBulk" method="post" action="<?= e(url('ql-hang-loat')) ?>" hidden>
                    <?= csrf_field() ?><input type="hidden" name="e" value="<?= e($def['key']) ?>"><input type="hidden" name="back" value="<?= e($here) ?>">
                    <b data-bulk-count>0</b> dòng đã chọn · Đổi
                    <select name="field" data-bulk-field aria-label="Trường cần đổi">
                        <?php foreach ($bulk as $fn => $f): ?><option value="<?= e($fn) ?>"><?= e($f['label']) ?></option><?php endforeach; ?>
                    </select>
                    thành
                    <?php foreach ($bulk as $fn => $f): if ($f['type'] === 'number'): ?>
                        <input type="number" name="value" min="0" step="1" data-bulk-value="<?= e($fn) ?>" aria-label="Giá trị mới" placeholder="VD 30" style="width:90px" disabled hidden>
                    <?php continue; endif; if ($f['type'] === 'date' || $f['type'] === 'datetime'): ?>
                        <input type="<?= $f['type'] === 'date' ? 'date' : 'datetime-local' ?>" name="value" data-bulk-value="<?= e($fn) ?>" aria-label="Ngày mới (để trống = xoá)" title="Để trống = xoá ngày" disabled hidden>
                    <?php continue; endif; if ($f['type'] === 'text'): ?>
                        <input type="text" name="value" maxlength="190" data-bulk-value="<?= e($fn) ?>" aria-label="Giá trị mới" placeholder="Gõ hoặc chọn" style="width:170px"<?= !empty($f['suggest']) ? ' list="bdl-' . e($fn) . '" autocomplete="off"' : '' ?> disabled hidden>
                        <?php if (!empty($f['suggest'])): ?><datalist id="bdl-<?= e($fn) ?>"><?php foreach ($f['suggest'] === 'db' ? Records::used($def, $fn) : $f['suggest'] as $sg): ?><option value="<?= e((string) $sg) ?>"><?php endforeach; ?></datalist><?php endif; ?>
                    <?php continue; endif; ?>
                        <select name="value" data-bulk-value="<?= e($fn) ?>" aria-label="Giá trị mới" disabled hidden>
                            <?php if ($f['type'] === 'user'): ?><option value="">(bỏ trống)</option><?php foreach ($un as $u => $nm): ?><option value="<?= e($u) ?>"><?= e($nm) ?></option><?php endforeach; ?>
                            <?php elseif ($f['type'] === 'ref'): ?><option value="">(bỏ trống)</option><?php foreach (Records::options($f['ref']) as $oid => $ol): ?><option value="<?= (int) $oid ?>"><?= e($ol) ?></option><?php endforeach; ?>
                            <?php else: foreach ($f['options'] as $op): ?><option value="<?= e($op) ?>"><?= e($op) ?></option><?php endforeach; endif; ?>
                        </select>
                    <?php endforeach; ?>
                    <button class="btn-gold sm" type="submit">Áp dụng</button>
                    <button class="btn-ghost sm" type="button" data-bulk-clear>Bỏ chọn</button>
                </form>
            <?php endif; ?>
            <div class="tbl-wrap">
                <table class="tbl rec-tbl">
                    <thead><tr>
                        <?php if ($bulk): ?><th class="rec-cb"><input type="checkbox" data-bulk-all aria-label="Chọn cả trang"></th><?php endif; ?>
                        <?php foreach ($cols as $c): $t = Records::colType($def, $c); ?>
                            <?php $on = ($sort['sx'] ?? '') === $c; $sq = $query; unset($sq['trang']); $sq['sx'] = $c; $sq['chieu'] = $on && ($sort['chieu'] ?? '') === 'giam' ? 'tang' : 'giam'; ?>
                            <th class="<?= in_array($t, ['money', 'number', 'number1'], true) ? 'num' : '' ?>"><a class="th-sort<?= $on ? ' on' : '' ?>" href="<?= e(url('ql', $sq)) ?>" title="Bấm để sắp xếp"><?= e(Records::colLabel($def, $c)) ?><?= $on ? ($sort['chieu'] === 'tang' ? ' ↑' : ' ↓') : '' ?></a></th>
                        <?php endforeach; ?>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($res['rows'] as $r): $link = url('ql', ['e' => $def['key'], 'id' => $r['id'], 'back' => $here]); ?>
                            <tr data-href="<?= e($link) ?>">
                                <?php if ($bulk): ?><td class="rec-cb"><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" form="recBulk" data-bulk-row aria-label="Chọn dòng"></td><?php endif; ?>
                                <?php foreach ($cols as $i => $c): $t = Records::colType($def, $c); ?>
                                    <td class="<?= in_array($t, ['money', 'number', 'number1'], true) ? 'num' : '' ?>"<?= $i ? ' data-l="' . e(Records::colLabel($def, $c)) . '"' : '' ?>>
                                        <?php if ($i === 0): ?><a href="<?= e($link) ?>"><?= Records::display($def, $c, $r) ?></a><?= $def['key'] === 'tasks' ? Checklist::chip($r) : '' ?><?php elseif (($c === ($def['overdue']['col'] ?? null) && Records::isOverdue($def, $r)) || ($c === 'stock' && $def['key'] === 'products' && (float) ($r['min_stock'] ?? 0) > 0 && (float) $r['stock'] <= (float) $r['min_stock'] && in_array($r['status'] ?? 'Đang bán', [null, 'Đang bán'], true))): ?><?php $lateD = $c !== 'stock' ? (int) floor((strtotime('today') - strtotime(date('Y-m-d', strtotime((string) $r[$c])))) / 86400) : 0; ?><span class="late-cell" title="<?= $c === 'stock' ? e('Tồn ≤ mức tối thiểu ' . num((float) $r['min_stock'])) : 'Quá hạn' . ($lateD > 0 ? ' ' . $lateD . ' ngày' : '') ?>"><?= Records::display($def, $c, $r) ?><?php if ($lateD > 0): ?> <small class="late-d">trễ <?= num($lateD) ?> ngày</small><?php elseif ($c !== 'stock'): ?> <small class="late-d">quá giờ hôm nay</small><?php endif; ?></span><?php else: ?><?= Records::display($def, $c, $r) ?><?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <?php if (!empty($res['sums'])): ?>
                        <tfoot><tr class="rec-sum">
                            <?php if ($bulk): ?><td></td><?php endif; ?>
                            <?php foreach ($cols as $i => $c): ?>
                                <td class="<?= isset($res['sums'][$c]) ? 'num' : '' ?>"><?= $i === 0 ? '<b>Tổng ' . num($res['total']) . ' dòng' . e($res['sums_note'] ?? '') . '</b>' : (isset($res['sums'][$c]) ? '<b>' . e(in_array($def['key'], ['orders', 'transactions'], true) ? RevLock::money(vnd($res['sums'][$c])) : vnd($res['sums'][$c])) . '</b>' : '') ?></td>
                            <?php endforeach; ?>
                        </tr></tfoot>
                    <?php endif; ?>
                </table>
            </div>
            <?php if ($pages > 1): ?>
                <nav class="rec-pager">
                    <?php for ($i = 1; $i <= $pages; $i++): ?>
                        <?php if ($i === 1 || $i === $pages || abs($i - $pg) <= 2): ?>
                            <a class="<?= $i === $pg ? 'on' : '' ?>" href="<?= e(url('ql', $query + ['trang' => $i])) ?>"><?= $i ?></a>
                        <?php elseif (abs($i - $pg) === 3): ?><span>…</span><?php endif; ?>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php endif; ?>
</div>

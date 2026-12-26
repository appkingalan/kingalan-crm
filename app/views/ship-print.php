<?php
/**
 * In đơn sàn: lọc theo kho, gom đơn cùng sản phẩm cùng số lượng, in nhãn hàng loạt.
 * @var ?string $flash @var ?string $error @var array $shops @var array $units @var array $img
 */
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$get = static fn (string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$nState = array_count_values(array_column($units, 'state')) + ['cho' => 0, 'in' => 0];
$tt = isset(ShipPrint::STATES[$get('tt')]) ? $get('tt') : ($nState['cho'] || !$nState['in'] ? 'cho' : 'in');
$shopKey = isset($shops[$get('shop')]) ? $get('shop') : '';
$kho = $get('kho');
$in = in_array($get('in'), ['roi', 'all'], true) ? $get('in') : 'chua';
$loai = in_array($get('loai'), ['mot', 'nhieu'], true) ? $get('loai') : '';
$dvvc = $get('dvvc');
$find = mb_strtolower($get('q'));
$cur = array_filter(['tt' => $tt, 'shop' => $shopKey, 'kho' => $kho, 'in' => $tt === 'in' && $in !== 'chua' ? $in : '', 'loai' => $loai, 'dvvc' => $dvvc, 'q' => $get('q')], static fn ($v) => $v !== '');
$link = static fn (array $o) => url('in-don-san', array_filter($o + $cur, static fn ($v) => $v !== null && $v !== ''));
$whOf = static fn (array $u): string => ShipPrint::warehouseName($u['shop']['key'], $u['wh']);

// Lọc dần: mỗi ô lọc đếm số đơn theo các điều kiện đứng trước nó
$list = array_filter($units, static fn ($u) => $u['state'] === $tt && ($shopKey === '' || $u['shop']['key'] === $shopKey));
$nPrint = ['chua' => count(array_filter($list, static fn ($u) => !$u['printed_at'])), 'all' => count($list)];
$nPrint['roi'] = $nPrint['all'] - $nPrint['chua'];
if ($tt === 'in' && $in !== 'all') {
    $list = array_filter($list, static fn ($u) => ($in === 'roi') === (bool) $u['printed_at']);
}
$whs = array_count_values(array_map($whOf, $list));
arsort($whs);
$nAll = count($list);
$list = array_filter($list, static fn ($u) => $kho === '' || $whOf($u) === $kho);
$carriers = array_count_values(array_filter(array_column($list, 'provider')));
arsort($carriers);
$list = array_filter($list, static fn ($u) => ($dvvc === '' || $u['provider'] === $dvvc) && ($loai === '' || ($loai === 'mot') === (count($u['items']) === 1))
    && ($find === '' || str_contains(mb_strtolower(implode(' ', $u['orders']) . ' ' . $u['tracking'] . ' ' . $u['package'] . ' ' . implode(' ', array_map(static fn ($i) => $i['name'] . ' ' . $i['model'] . ' ' . $i['sku'], $u['items']))), $find)));
$groups = ShipPrint::groups($list);
$same = count(array_filter($groups, static fn ($g) => count($g['units']) > 1));
$late = count(array_filter($units, static fn ($u) => $u['state'] === 'cho' && $u['due'] && $u['due'] < time()));
$blocked = array_filter($shops, static fn ($s) => $s['platform'] === 'tiktok' && ShipPrint::labelBlocked($s));
$states = array_map(static fn ($s) => ShipPrint::state($s), $shops);
$at = $states ? min(array_column($states, 'at')) : 0;
$back = http_build_query($cur);
$names = Users::names();
$whIds = [];
foreach ($units as $u) { if ($u['wh'] !== '') { $whIds[$u['wh']] = $u['shop']['key']; } }
$due = static function (array $u): string {
    if (!$u['due'] || $u['state'] !== 'cho') { return ''; }
    $cls = $u['due'] < time() ? 'bad' : ($u['due'] < strtotime('tomorrow') ? 'warn' : '');
    return '<span class="pill ' . $cls . '">' . ($cls === 'bad' ? 'Quá hạn ' : 'Hạn ') . e(date('H:i d/m', $u['due'])) . '</span>';
};
?>
<div class="dash tta shp" data-shp data-state="<?= e($tt) ?>" data-max="<?= ShipPrint::MAX ?>" data-ship-max="<?= ShipPrint::SHIP_MAX ?>">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('package') ?></span>
            <div>
                <h1>In đơn <span>sàn</span></h1>
                <p>Chọn kho, đơn cùng sản phẩm cùng số lượng tự gom thành nhóm để in một lượt.<?= $at ? ' Rà đơn lúc ' . e(date('H:i d/m', $at)) . '.' : '' ?></p>
            </div>
        </div>
        <?php if ($shops): ?>
        <div class="tta-top-r">
            <form method="post" action="<?= e(url('in-don-san-tai')) ?>" data-shp-wait><?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn-gold sm" type="submit"><?= icon('refresh', 'ico sm') ?> Tải đơn mới</button></form>
        </div>
        <?php endif; ?>
    </header>

    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>
    <?php foreach ($states as $k => $s): if ($s['error'] !== '' && !$flashMsg): ?><div class="alert warn"><?= e($shops[$k]['name'] . ': ' . $s['error']) ?></div><?php endif; endforeach; ?>

    <?php if (!$shops && !$error): ?>
        <section class="panel" style="text-align:center;padding:36px 20px">
            <h2 style="margin:0 0 6px">Chưa kết nối shop nào</h2>
            <p class="muted">Kết nối TikTok Shop hoặc Shopee để đơn chờ giao tự hiện ở đây.</p>
            <a class="btn-gold" href="<?= e(url('tiktok')) ?>">Kết nối TikTok Shop</a>
        </section>
    <?php else: ?>

    <?php if ($blocked): ?>
        <section class="panel">
            <?= ph('shield', 'Cần quyền Fulfillment để in nhãn từ CRM', '<span class="data-tag">Chưa có quyền</span>') ?>
            <p class="muted" style="margin:0 0 8px">Lọc kho, gom nhóm và phiếu nhặt hàng dùng được ngay. Riêng in nhãn và chuẩn bị hàng cần app TikTok có thêm quyền:</p>
            <ol class="tta-steps">
                <li>Vào <a class="gold" href="https://partner.tiktokshop.com" target="_blank" rel="noopener">partner.tiktokshop.com</a> &gt; App &amp; Service &gt; app CRM &gt; <b>Manage API</b>, bật <b>Fulfillment Basic</b> (in nhãn, chuẩn bị hàng) và <b>Logistics</b> (tên kho).</li>
                <li>Vào trang <a class="gold" href="<?= e(url('tiktok')) ?>">TikTok Shop</a> kết nối lại bằng tài khoản chủ shop.</li>
            </ol>
            <p class="muted" style="margin:8px 0 0">Trong lúc chờ: chọn nhóm, bấm <b>Sao chép mã đơn</b> rồi tìm và in trên <a class="gold" href="https://seller-vn.tiktok.com/order" target="_blank" rel="noopener">Seller Center</a>.</p>
        </section>
    <?php endif; ?>

    <section class="panel tta-panel">
        <nav class="spm-tabs" aria-label="Trạng thái đơn">
            <?php foreach (ShipPrint::STATES as $k => $label): ?><a class="<?= $tt === $k ? 'on' : '' ?>" href="<?= e(url('in-don-san', array_filter(['tt' => $k, 'shop' => $shopKey, 'kho' => $kho]))) ?>"><?= e($label) ?> <b><?= num($nState[$k]) ?></b></a><?php endforeach; ?>
        </nav>
        <?php if ($late): ?><div class="alert bad"><?= num($late) ?> đơn đã quá hạn chuẩn bị hàng trên sàn.</div><?php endif; ?>

        <?php if (count($shops) > 1): ?>
        <div class="shp-f"><b>Shop</b><div class="tta-presets">
            <a class="<?= $shopKey === '' ? 'on' : '' ?>" href="<?= e($link(['shop' => null, 'kho' => null, 'dvvc' => null])) ?>">Tất cả</a>
            <?php foreach ($shops as $k => $s): ?><a class="<?= $shopKey === $k ? 'on' : '' ?>" href="<?= e($link(['shop' => $k, 'kho' => null, 'dvvc' => null])) ?>"><?= e(($s['platform'] === 'tiktok' ? 'TikTok · ' : 'Shopee · ') . $s['name']) ?></a><?php endforeach; ?>
        </div></div>
        <?php endif; ?>
        <div class="shp-f"><b>Kho</b><div class="tta-presets">
            <a class="<?= $kho === '' ? 'on' : '' ?>" href="<?= e($link(['kho' => null, 'dvvc' => null])) ?>">Tất cả kho (<?= num($nAll) ?>)</a>
            <?php foreach ($whs as $n => $c): ?><a class="<?= $kho === (string) $n ? 'on' : '' ?>" href="<?= e($link(['kho' => (string) $n, 'dvvc' => null])) ?>"><?= e((string) $n) ?> (<?= num($c) ?>)</a><?php endforeach; ?>
            <?php if ($kho !== '' && !isset($whs[$kho])): ?><a class="on" href="<?= e($link(['kho' => null])) ?>"><?= e($kho) ?> (0)</a><?php endif; ?>
        </div></div>
        <?php if ($tt === 'in'): ?>
        <div class="shp-f"><b>Đã in</b><div class="tta-presets">
            <?php foreach (['chua' => 'Chưa in', 'roi' => 'Đã in', 'all' => 'Tất cả'] as $k => $label): ?><a class="<?= $in === $k ? 'on' : '' ?>" href="<?= e($link(['in' => $k === 'chua' ? null : $k, 'dvvc' => null])) ?>"><?= $label ?> (<?= num($nPrint[$k]) ?>)</a><?php endforeach; ?>
        </div></div>
        <?php endif; ?>
        <form class="tta-tools spm-tools" method="get" action="/">
            <input type="hidden" name="p" value="in-don-san">
            <?php foreach (['tt', 'shop', 'kho', 'in'] as $k): if (isset($cur[$k])): ?><input type="hidden" name="<?= $k ?>" value="<?= e($cur[$k]) ?>"><?php endif; endforeach; ?>
            <input class="spm-q" type="search" name="q" value="<?= e($get('q')) ?>" placeholder="Mã đơn, mã vận đơn, sản phẩm, SKU" aria-label="Tìm đơn">
            <select name="loai" aria-label="Loại đơn" onchange="this.form.submit()"><option value="">Mọi loại đơn</option><option value="mot"<?= $loai === 'mot' ? ' selected' : '' ?>>Đơn 1 loại sản phẩm</option><option value="nhieu"<?= $loai === 'nhieu' ? ' selected' : '' ?>>Đơn nhiều loại sản phẩm</option></select>
            <select name="dvvc" aria-label="Đơn vị vận chuyển" onchange="this.form.submit()"><option value="">Mọi đơn vị vận chuyển</option><?php foreach ($carriers as $n => $c): ?><option value="<?= e((string) $n) ?>"<?= $dvvc === (string) $n ? ' selected' : '' ?>><?= e((string) $n) ?> (<?= num($c) ?>)</option><?php endforeach; ?></select>
        </form>

        <?php if (!$groups): ?>
            <p class="tta-empty"><?= !$units && !$at ? 'Chưa tải đơn. Bấm "Tải đơn mới".' : ($nState[$tt] ? 'Không có đơn nào khớp bộ lọc.' : 'Không có đơn nào ở mục này.') ?></p>
        <?php else: ?>
        <div class="shp-all">
            <label><input type="checkbox" data-shp-all> Chọn tất cả <?= num(count($list)) ?> đơn</label>
            <span class="muted"><?= num(count($groups)) ?> nhóm, <?= num($same) ?> nhóm có từ 2 đơn giống nhau</span>
        </div>
        <div class="shp-groups">
            <?php foreach ($groups as $g): $n = count($g['units']); $first = reset($g['items']); ?>
            <div class="shp-g" data-shp-g data-name="<?= e(implode(' + ', array_map(static fn ($i) => $i['qty'] . ' x ' . mb_strimwidth($i['sku'] !== '' ? $i['sku'] : $i['name'], 0, 60, '…') . ($i['model'] !== '' ? ' (' . mb_strimwidth($i['model'], 0, 40, '…') . ')' : ''), $g['items']))) ?>" data-wh="<?= e($g['wh']) ?>">
                <div class="shp-gh">
                    <label class="shp-ck"><input type="checkbox" data-shp-group aria-label="Chọn cả nhóm"></label>
                    <div class="shp-items">
                        <?php foreach ($g['items'] as $i): $src = '';
                            foreach ([$i['img'] ?? '', $img[$g['units'][0]['shop']['key']][$i['product_id']] ?? ''] as $c) { if ($src === '' && str_starts_with((string) $c, 'https://')) { $src = $c; } } ?>
                        <div class="shp-item">
                            <span class="spm-img"><?= $src !== '' ? '<img loading="lazy" decoding="async" referrerpolicy="no-referrer" src="' . e($src) . '" alt="">' : icon('package') ?></span>
                            <span><b title="<?= e($i['name']) ?>"><?= e($i['name']) ?></b><small><?= e(implode(' · ', array_filter([$i['model'], $i['sku'] !== '' ? 'SKU ' . $i['sku'] : '']))) ?></small></span>
                            <strong>x<?= num($i['qty']) ?></strong>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="shp-n"><strong><?= num($n) ?></strong><small>đơn<?= $n > 1 ? ' giống nhau' : '' ?></small><small><?= e($g['wh']) ?></small></div>
                    <button type="button" class="btn-ghost sm" data-shp-toggle aria-expanded="false">Xem đơn <?= icon('chevron-down', 'ico xs') ?></button>
                </div>
                <div class="shp-rows" hidden>
                    <?php foreach ($g['units'] as $u): ?>
                    <label class="shp-r">
                        <input type="checkbox" data-shp-u value="<?= e($u['key']) ?>" data-orders="<?= e(implode("\n", $u['orders'])) ?>"<?= $u['cancel'] || $u['self_ship'] ? ' data-skip' : '' ?>>
                        <span class="shp-id"><b><?= e(implode(' + ', $u['orders'])) ?></b><small><?= e(implode(' · ', array_filter([count($shops) > 1 ? $u['shop']['name'] : '', $u['provider'], $u['tracking'], $u['create'] ? 'đặt ' . date('H:i d/m', $u['create']) : '']))) ?></small><?php foreach ($u['notes'] as $note): ?><small class="shp-note">Khách nhắn: <?= e($note) ?></small><?php endforeach; ?></span>
                        <span class="shp-tags"><?= $due($u) ?><?php if (count($u['orders']) > 1): ?><span class="pill info">Đơn gộp</span><?php endif; ?><?php if ($u['cancel']): ?><span class="pill bad">Khách xin huỷ</span><?php endif; ?><?php if ($u['self_ship']): ?><span class="pill warn">Shop tự giao</span><?php endif; ?><?php if ($u['printed_at']): ?><span class="pill ok">Đã in <?= e(date('H:i d/m', $u['printed_at'])) ?><?= $u['printed_by'] !== '' ? ' · ' . e($names[$u['printed_by']] ?? $u['printed_by']) : '' ?></span><?php endif; ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </section>

    <?php if ($groups): ?>
    <div class="shp-bar" data-shp-bar hidden>
        <b data-shp-count></b>
        <div class="shp-opts">
            <select data-shp-type aria-label="Loại nhãn"><option value="SHIPPING_LABEL">Nhãn vận chuyển</option><option value="SHIPPING_LABEL_AND_PACKING_SLIP">Nhãn + phiếu đóng gói</option></select>
            <select data-shp-size aria-label="Khổ giấy"><option>A6</option><option>A5</option></select>
            <label title="In thêm 1 tờ ghi tên sản phẩm và số đơn trước mỗi nhóm"><input type="checkbox" data-shp-sep> Tờ phân nhóm</label>
        </div>
        <div class="shp-btns">
            <button type="button" class="btn-ghost sm" data-shp-copy>Sao chép mã đơn</button>
            <form method="post" target="_blank" action="<?= e(url('in-don-san-nhat')) ?>" data-shp-pick><?= csrf_field() ?><input type="hidden" name="keys"><button type="submit" class="btn-ghost sm">Phiếu nhặt hàng</button></form>
            <?php if ($tt === 'in' && $in !== 'chua'): ?><button type="button" class="btn-ghost sm" data-shp-unmark>Bỏ đánh dấu đã in</button><?php endif; ?>
            <button type="button" class="btn-gold sm" data-shp-print><?= $tt === 'cho' ? 'Chuẩn bị hàng và in nhãn' : 'In nhãn' ?></button>
        </div>
    </div>
    <?php endif; ?>

    <?php if (Perm::isManager() && $whIds): ?>
    <details class="panel shp-wh"><summary><?= icon('store', 'ico sm') ?> Đặt tên kho</summary>
        <form method="post" action="<?= e(url('in-don-san-kho')) ?>"><?= csrf_field() ?><input type="hidden" name="back" value="<?= e(http_build_query(array_diff_key($cur, ['kho' => 1]))) ?>">
            <?php $custom = ShipPrint::customNames(); foreach ($whIds as $id => $sk): ?><label><small><?= e($shops[$sk]['name']) ?> · mã <?= e((string) $id) ?></small><input name="ten[<?= e((string) $id) ?>]" maxlength="60" value="<?= e($custom[$id] ?? '') ?>" placeholder="<?= e(ShipPrint::warehouseName($sk, (string) $id)) ?>"></label><?php endforeach; ?>
            <button class="btn-gold sm" type="submit">Lưu tên kho</button>
        </form>
    </details>
    <?php endif; ?>
    <?php endif; ?>

    <dialog class="spm-dlg" data-shp-ship aria-label="Xác nhận chuẩn bị hàng">
        <h2>Xác nhận chuẩn bị hàng</h2>
        <p>Sàn sẽ ghi nhận <b data-shp-n></b> đơn đã sẵn sàng và gọi đơn vị vận chuyển. <b>Không hoàn tác được</b>, chỉ bấm khi hàng có sẵn để đóng gói.</p>
        <p><label>Cách giao cho đơn vị vận chuyển <select data-shp-how><option value="PICKUP">Họ tới kho lấy</option><option value="DROP_OFF">Mang ra bưu cục</option></select></label></p>
        <div class="spm-btns"><button type="button" class="btn-ghost sm" data-shp-no>Đóng</button><button type="button" class="btn-gold sm" data-shp-yes>Xác nhận và in nhãn</button></div>
    </dialog>
    <dialog class="spm-dlg" data-shp-run aria-label="In nhãn">
        <h2 data-shp-title>Đang lấy nhãn</h2>
        <div class="shp-prog"><i data-shp-prog></i></div>
        <p data-shp-msg role="status"></p>
        <ul class="shp-errs" data-shp-errs></ul>
        <div class="spm-btns"><button type="button" class="btn-ghost sm" data-shp-close>Đóng</button><a class="btn-ghost sm" data-shp-file target="_blank" rel="noopener" hidden>Mở file PDF</a><button type="button" class="btn-gold sm" data-shp-again hidden>In</button></div>
    </dialog>
</div>
<script src="<?= e(asset('js/vendor/pdf-lib.min.js')) ?>" defer></script>
<script src="<?= e(asset('js/ship-print.js')) ?>" defer></script>

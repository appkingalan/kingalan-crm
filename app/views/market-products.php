<?php
/**
 * Quản lý sản phẩm trên sàn, bố cục như Seller Center, tách TikTok Shop / Shopee.
 * @var ?string $flash @var ?string $error @var string $san @var array $shops @var ?array $shop @var array $all @var array $state @var int $synced @var bool $blocked @var bool $canEdit
 */
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$tt = $san === 'tiktok';
$pf = $tt ? 'TikTok Shop' : 'Shopee';
$tab = (string) ($_GET['tt'] ?? 'on');
if ($tab !== 'all' && !isset(MarketProducts::TABS[$tab])) { $tab = 'on'; }
$find = trim((string) ($_GET['q'] ?? ''));
$sort = isset(MarketProducts::SORTS[$_GET['sort'] ?? '']) ? (string) $_GET['sort'] : 'ban';
$onlyOut = ($_GET['het'] ?? '') === '1';
$cur = array_filter(['san' => $san, 'shop' => count($shops) > 1 ? ($shop['id'] ?? '') : '', 'tt' => $tab !== 'on' ? $tab : '', 'q' => $find, 'sort' => $sort !== 'ban' ? $sort : '', 'het' => $onlyOut ? '1' : ''], static fn ($v) => $v !== '');
$link = static fn (array $o) => url('san-pham-san', array_filter($o + $cur, static fn ($v) => $v !== null && $v !== ''));

$cnt = array_count_values(array_column($all, 'tab'));
$on = array_values(array_filter($all, static fn ($p) => $p['tab'] === 'on'));
$isOut = static fn (array $p): bool => (bool) array_filter($p['skus'], static fn ($s) => $s['stock'] !== null && $s['stock'] <= 0);
$isLow = static fn (array $p): bool => $p['days'] !== null && $p['days'] < 14;
$rows = array_values(array_filter($all, static function (array $p) use ($tab, $find, $onlyOut, $isOut): bool {
    if (($tab !== 'all' && $p['tab'] !== $tab) || ($onlyOut && !$isOut($p))) { return false; }
    return $find === '' || str_contains(mb_strtolower($p['title'] . ' ' . $p['id'] . ' ' . implode(' ', array_column($p['skus'], 'code')) . ' ' . implode(' ', array_column($p['skus'], 'id')) . ' ' . implode(' ', array_column($p['skus'], 'variant'))), mb_strtolower($find));
}));
$nOut = count(array_filter($all, static fn ($p) => ($tab === 'all' || $p['tab'] === $tab) && $isOut($p)));
$keyOf = static fn (array $p) => match ($sort) {
    'doanh-so' => [$p['rev'], $p['qty']], 'xem' => [(int) ($p['perf']['views'] ?? 0), $p['qty']], 'het' => [-($p['stock'] === 0 ? -1 : ($p['days'] ?? 99999)), $p['qty']],
    'ton' => [(int) $p['stock'], 0], 'gia' => [max(array_map(static fn ($s) => (float) $s['price'], $p['skus'])), 0], 'moi' => [$p['update_time'], 0], default => [$p['qty'], $p['rev']],
};
usort($rows, static fn ($a, $b) => $keyOf($b) <=> $keyOf($a));
$per = 20;
$pages = max(1, (int) ceil(count($rows) / $per));
$pg = max(1, min($pages, (int) ($_GET['trang'] ?? 1)));
$total = count($rows);
$rows = array_slice($rows, ($pg - 1) * $per, $per);
$range = static function (array $v): string {
    $v = array_filter($v, static fn ($x) => $x !== null);
    return !$v ? '—' : (min($v) == max($v) ? vnd(min($v)) : vnd(min($v)) . ' - ' . vnd(max($v)));
};
$hasPerf = (bool) array_filter(array_column($all, 'perf'));
$sum = static fn (string $k) => array_sum(array_column($on, $k));
$views = array_sum(array_map(static fn ($p) => (int) ($p['perf']['views'] ?? 0), $on));
$back = http_build_query($cur + ($pg > 1 ? ['trang' => $pg] : []));
$needWrite = $tt && $canEdit && $blocked;
$needPerf = $tt && $state['scope'];
$tone = ['on' => 'ok', 'review' => 'info', 'warn' => 'bad', 'off' => '', 'draft' => 'warn', 'deleted' => ''];
?>
<div class="dash tta spm">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('package') ?></span>
            <div>
                <h1>Quản lý sản phẩm <span>trên sàn</span></h1>
                <p>Số liệu kéo thật từ <?= e($pf) ?><?= $synced ? ', sản phẩm cập nhật lúc ' . e(date('H:i d/m', $synced)) : '' ?>. Hiệu suất tính <?= MarketProducts::DAYS ?> ngày qua như Seller Center.</p>
            </div>
        </div>
        <div class="tta-top-r">
            <a class="btn-ghost sm" href="<?= e(url('thuong-hieu')) ?>"><?= icon('arrow-left', 'ico sm') ?> Thương hiệu &amp; Sản phẩm</a>
            <?php if ($shop): ?>
                <form method="post" action="<?= e(url('san-pham-san-tai')) ?>" data-spm-wait><?= csrf_field() ?><input type="hidden" name="shop_key" value="<?= e($shop['key']) ?>"><input type="hidden" name="back" value="<?= e($back) ?>"><button class="btn-gold sm" type="submit"><?= icon('refresh', 'ico sm') ?> Tải lại từ sàn</button></form>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

    <nav class="spm-san" aria-label="Chọn sàn">
        <a class="tt<?= $tt ? ' on' : '' ?>" href="<?= e(url('san-pham-san', ['san' => 'tiktok'])) ?>"<?= $tt ? ' aria-current="page"' : '' ?>><?= icon('video', 'ico sm') ?> TikTok Shop</a>
        <a class="sp<?= $tt ? '' : ' on' ?>" href="<?= e(url('san-pham-san', ['san' => 'shopee'])) ?>"<?= $tt ? '' : ' aria-current="page"' ?>><?= icon('cart', 'ico sm') ?> Shopee</a>
    </nav>
    <?php if (count($shops) > 1): ?>
        <div class="tta-presets"><?php foreach ($shops as $s): ?><a class="<?= $s['id'] === $shop['id'] ? 'on' : '' ?>" href="<?= e(url('san-pham-san', ['san' => $san, 'shop' => $s['id']])) ?>"><?= e($s['name']) ?></a><?php endforeach; ?></div>
    <?php endif; ?>

    <?php if (!$shop && !$error): ?>
        <section class="panel" style="text-align:center;padding:36px 20px">
            <?= icon('link', 'ico gold') ?>
            <h2 style="margin:10px 0 6px">Chưa kết nối shop <?= e($pf) ?></h2>
            <p class="muted"><?= $tt ? 'Kết nối shop để sản phẩm, tồn kho, giá và hiệu suất tự hiện ở đây.' : 'Shopee cần duyệt tài khoản nhà phát triển trước. Khi duyệt xong và kết nối shop, sản phẩm Shopee tự hiện ở đây, sửa được tồn kho và giá như TikTok.' ?></p>
            <a class="btn-gold" href="<?= e(url($tt ? 'tiktok' : 'shopee')) ?>">Mở trang kết nối <?= e($pf) ?></a>
        </section>
    <?php endif; ?>

    <?php if ($shop): ?>
    <?php if ($needWrite || $needPerf): ?>
        <section class="panel">
            <?= ph('shield', 'Cần bật thêm quyền cho app TikTok Shop', '<span class="data-tag">Chưa có quyền</span>') ?>
            <p class="muted" style="margin:0 0 8px">Đang thiếu: <?= e(implode(' và ', array_filter([$needWrite ? 'quyền sửa tồn kho / giá' : '', $needPerf ? 'quyền xem lượt hiển thị, lượt bấm' : '']))) ?>. Bật một lần là dùng được.</p>
            <ol class="tta-steps">
                <li>Vào <a class="gold" href="https://partner.tiktokshop.com" target="_blank" rel="noopener">partner.tiktokshop.com</a> &gt; App &amp; Service &gt; app CRM &gt; <b>Manage API</b>, bật <?php if ($needWrite): ?><b>Product Edit</b> (seller.product.write)<?php endif; ?><?= $needWrite && $needPerf ? ', ' : '' ?><?php if ($needPerf): ?><b>TikTok Shop Analytics</b> (data.shop_analytics.public.read)<?php endif; ?>. Bật luôn <b>Promotion</b> nếu muốn tạo flash sale từ CRM.</li>
                <li>Vào trang <a class="gold" href="<?= e(url('tiktok')) ?>">TikTok Shop</a> bấm <b>Kết nối thêm shop</b>, đăng nhập tài khoản chủ shop và bấm Uỷ quyền.</li>
                <li>Chờ khoảng 20 phút rồi bấm <b>Tải lại từ sàn</b> ở đây.</li>
            </ol>
        </section>
    <?php elseif ($state['error'] !== ''): ?>
        <div class="alert warn">Chưa tải được lượt hiển thị: <?= e($state['error']) ?></div>
    <?php endif; ?>

    <div class="tta-kpis spm-kpis">
        <div class="tta-kpi"><span class="tta-kpi-ico"><?= icon('package', 'ico sm') ?></span><small>Đang trên kệ</small><strong><?= num(count($on)) ?></strong><em><?= num(array_sum(array_map(static fn ($p) => count($p['skus']), $on))) ?> SKU</em></div>
        <div class="tta-kpi"><span class="tta-kpi-ico"><?= icon('cart', 'ico sm') ?></span><small>Món bán ra <?= MarketProducts::DAYS ?> ngày</small><strong><?= num($sum('qty')) ?></strong><em>trừ đơn huỷ còn <?= num($sum('qty') - $sum('cancel')) ?></em></div>
        <div class="tta-kpi"><span class="tta-kpi-ico"><?= icon('coins', 'ico sm') ?></span><small>Doanh số <?= MarketProducts::DAYS ?> ngày</small><strong><?= e(RevLock::money(money_short($sum('rev')))) ?></strong><em>trừ đơn huỷ còn <?= e(money_short($sum('rev') - $sum('cancel_rev'))) ?></em></div>
        <div class="tta-kpi"><span class="tta-kpi-ico"><?= icon('eye', 'ico sm') ?></span><small><?= $tt ? 'Lượt hiển thị ' . MarketProducts::DAYS . ' ngày' : 'Lượt xem từ trước tới nay' ?></small><strong><?= $hasPerf ? num($views) : '—' ?></strong><em><?= $hasPerf ? 'sàn trả về' : ($needPerf ? 'cần bật quyền' : 'chưa có số') ?></em></div>
        <?php $low = count(array_filter($on, $isLow)); $out = count(array_filter($on, $isOut)); ?>
        <a class="tta-kpi<?= $low || $out ? ' neg' : '' ?>" href="<?= e($link(['tt' => null, 'sort' => 'het', 'het' => null, 'q' => null])) ?>"><span class="tta-kpi-ico"><?= icon('bell', 'ico sm') ?></span><small>Sắp hết hàng</small><strong><?= num($low) ?></strong><em>còn dưới 14 ngày bán<?= $out ? ' · ' . num($out) . ' có SKU hết hàng' : '' ?></em></a>
    </div>

    <section class="panel tta-panel">
        <nav class="spm-tabs" aria-label="Trạng thái">
            <a class="<?= $tab === 'all' ? 'on' : '' ?>" href="<?= e($link(['tt' => 'all', 'het' => null])) ?>">Tất cả <b><?= num(count($all)) ?></b></a>
            <?php foreach (MarketProducts::TABS as $k => $label): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= e($link(['tt' => $k === 'on' ? null : $k, 'het' => null])) ?>"><?= e($label) ?> <b><?= num($cnt[$k] ?? 0) ?></b></a><?php endforeach; ?>
        </nav>
        <form class="tta-tools spm-tools" method="get" action="/">
            <input type="hidden" name="p" value="san-pham-san"><input type="hidden" name="san" value="<?= e($san) ?>">
            <?php foreach (['shop', 'tt', 'het'] as $k): if (isset($cur[$k])): ?><input type="hidden" name="<?= $k ?>" value="<?= e($cur[$k]) ?>"><?php endif; endforeach; ?>
            <input class="spm-q" type="search" name="q" value="<?= e($find) ?>" placeholder="Tên sản phẩm, ID hoặc SKU" aria-label="Tìm sản phẩm">
            <select name="sort" aria-label="Sắp xếp" onchange="this.form.submit()"><?php foreach (MarketProducts::SORTS as $k => $label): ?><option value="<?= $k ?>"<?= $k === $sort ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
            <a class="btn-ghost sm<?= $onlyOut ? ' on' : '' ?>" href="<?= e($link(['het' => $onlyOut ? null : '1'])) ?>">Có SKU hết hàng <?= num($nOut) ?></a>
        </form>
        <div class="tta-wrap">
            <table class="tbl tta-tbl spm-tbl">
                <thead><tr><th>Sản phẩm</th><th>Hiệu suất <small><?= MarketProducts::DAYS ?> ngày qua</small></th><th>Trạng thái</th><th class="num">Hàng có sẵn</th><th class="num">Giá bán lẻ</th><th></th></tr></thead>
                <?php if (!$rows): ?><tbody><tr><td colspan="6" class="tta-empty"><?= $all ? 'Không có sản phẩm nào khớp.' : 'Chưa có sản phẩm. Bấm "Tải lại từ sàn".' ?></td></tr></tbody><?php endif; ?>
                <?php foreach ($rows as $p): $pf1 = $p['perf']; $many = count($p['skus']) > 1; $dlg = 'spm-' . $p['id'];
                    $edit = $canEdit && $p['tab'] !== 'deleted';
                    $promo = array_filter(array_column($p['skus'], 'promo'), static fn ($v) => $v !== null); ?>
                <tbody>
                    <tr class="spm-main">
                        <td class="tta-name">
                            <div class="spm-prod">
                                <span class="spm-img"><?= $p['img'] !== '' ? '<img loading="lazy" decoding="async" referrerpolicy="no-referrer" src="' . e($p['img']) . '" alt="">' : icon('package') ?></span>
                                <span><b title="<?= e($p['title']) ?>"><?= e($p['title'] !== '' ? $p['title'] : '(không tên)') ?></b><small>ID: <?= e($p['id']) ?></small><?php if (!$many && $p['skus'][0]['code'] !== ''): ?><small>SKU người bán: <?= e($p['skus'][0]['code']) ?></small><?php endif; ?></span>
                            </div>
                        </td>
                        <td data-l="Hiệu suất <?= MarketProducts::DAYS ?> ngày" class="spm-perf">
                            <b><?= num($p['qty']) ?> món bán ra</b>
                            <small>Doanh số: <?= e(RevLock::money(vnd($p['rev']))) ?></small>
                            <?php if ($pf1): ?>
                                <?php if ($tt): ?>
                                    <small>Hiển thị: <?= num((int) $pf1['views']) ?> · Bấm: <?= num((int) $pf1['clicks']) ?><?= $pf1['views'] > 0 ? ' (' . num($pf1['clicks'] / $pf1['views'] * 100, 2) . '%)' : '' ?></small>
                                    <?php if ($pf1['carts'] > 0): ?><small>Thêm giỏ: <?= num((int) $pf1['carts']) ?></small><?php endif; ?>
                                <?php else: ?>
                                    <small>Từ trước tới nay: <?= num((int) $pf1['views']) ?> xem · <?= num((int) $pf1['items']) ?> đã bán</small>
                                    <small><?= num((int) $pf1['likes']) ?> thích · <?= $pf1['comments'] > 0 ? num((float) $pf1['rating'], 1) . '★ (' . num((int) $pf1['comments']) . ' đánh giá)' : 'chưa có đánh giá' ?></small>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($p['cancel'] > 0): ?><small>Trừ đơn huỷ còn: <?= num($p['qty'] - $p['cancel']) ?> món · <?= e(RevLock::money(vnd($p['rev'] - $p['cancel_rev']))) ?></small><?php endif; ?>
                        </td>
                        <td data-l="Trạng thái"><span class="pill <?= $tone[$p['tab']] ?>"><?= e($p['status']) ?></span><?= $p['update_time'] ? '<small class="spm-sub">' . e(date('H:i, d/m/Y', $p['update_time'])) . '</small>' : '' ?></td>
                        <td data-l="Hàng có sẵn" class="num"><b class="<?= $isOut($p) || $isLow($p) ? 'bad-t' : '' ?>"><?= $p['stock'] === null ? '—' : num($p['stock']) ?></b><?php if ($p['stock'] === 0): ?><small class="bad-t">Hết hàng</small><?php elseif ($p['days'] !== null): ?><small>đủ bán <?= $p['days'] > 365 ? 'trên 1 năm' : 'khoảng ' . num($p['days']) . ' ngày' ?></small><?php endif; ?></td>
                        <td data-l="Giá bán lẻ" class="num"><b><?= e($range(array_column($p['skus'], 'price'))) ?></b><?php if ($promo): ?><small title="<?= $tt ? 'Giá khách mua nhiều nhất trong 7 ngày qua, theo đơn thật' : 'Giá đang bán trên Shopee' ?>"><?= $tt ? 'Khách mua' : 'Khuyến mãi' ?>: <?= e($range($promo)) ?></small><?php endif; ?></td>
                        <td class="tta-act spm-act">
                            <?php if ($edit): ?><button type="button" class="btn-gold sm" data-spm-open="<?= e($dlg) ?>"><?= icon('edit', 'ico sm') ?> Sửa tồn / giá</button><?php endif; ?>
                            <a class="btn-ghost sm" target="_blank" rel="noopener" href="<?= e($tt ? 'https://seller-vn.tiktok.com/product/edit/' . $p['id'] . '?shop_region=VN' : 'https://banhang.shopee.vn/portal/product/' . $p['id']) ?>">Mở trên sàn</a>
                        </td>
                    </tr>
                    <?php if ($many): ?>
                        <tr class="spm-more"><td colspan="6"><button type="button" class="spm-toggle" aria-expanded="false"><span><?= count($p['skus']) ?> SKU</span><span class="spm-t">Mở rộng <?= icon('chevron-down', 'ico xs') ?></span></button></td></tr>
                        <?php foreach ($p['skus'] as $s): ?>
                            <tr class="spm-sku" hidden>
                                <td class="tta-name"><b><?= e($s['variant'] !== '' ? $s['variant'] : 'SKU ' . $s['id']) ?></b><small><?= $s['code'] !== '' ? 'SKU người bán: ' . e($s['code']) : 'Chưa có SKU người bán' ?></small></td>
                                <td data-l="Hiệu suất" class="spm-perf"><b><?= num($s['qty']) ?> món</b><small><?= e(RevLock::money(vnd($s['rev']))) ?></small></td>
                                <td class="spm-skip"></td>
                                <td data-l="Hàng có sẵn" class="num"><b class="<?= $s['stock'] === 0 ? 'bad-t' : '' ?>"><?= $s['stock'] === null ? '—' : num($s['stock']) ?></b></td>
                                <td data-l="Giá bán lẻ" class="num"><b><?= $s['price'] === null ? '—' : e(vnd($s['price'])) ?></b><?php if ($s['promo'] !== null): ?><small><?= $tt ? 'Khách mua' : 'Khuyến mãi' ?>: <?= e(vnd($s['promo'])) ?></small><?php endif; ?></td>
                                <td class="spm-skip"></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php endforeach; ?>
            </table>
        </div>
        <?php if ($pages > 1): ?>
            <nav class="tta-presets spm-pages" aria-label="Trang"><?php for ($i = 1; $i <= $pages; $i++): ?><a class="<?= $i === $pg ? 'on' : '' ?>" href="<?= e($link(['trang' => $i > 1 ? $i : null])) ?>"><?= $i ?></a><?php endfor; ?></nav>
        <?php endif; ?>
        <p class="muted" style="margin:10px 0 0;font-size:12.5px">Tổng số: <?= num($total) ?> sản phẩm. Món bán ra và doanh số tính từ đơn thật đến hết hôm qua, cách tính như Seller Center: gồm cả đơn huỷ, bỏ đơn chưa thanh toán. Seller Center cập nhật chậm hơn nên có thể lệch vài món.</p>
    </section>

    <?php if ($canEdit): foreach ($rows as $p): if ($p['tab'] === 'deleted') { continue; } ?>
        <dialog class="spm-dlg" id="spm-<?= e($p['id']) ?>" aria-label="Sửa tồn kho và giá">
            <form method="post" action="<?= e(url('san-pham-san-luu')) ?>" class="tta" data-spm-edit>
                <?= csrf_field() ?><input type="hidden" name="shop_key" value="<?= e($shop['key']) ?>"><input type="hidden" name="product_id" value="<?= e($p['id']) ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                <h2>Sửa tồn kho và giá trên <?= e($pf) ?></h2>
                <p class="muted"><?= e($p['title']) ?></p>
                <div class="spm-form">
                    <div class="spm-fh"><span>SKU</span><span>Tồn kho</span><span>Giá bán lẻ (₫)</span></div>
                    <?php foreach ($p['skus'] as $s): $nm = $s['variant'] !== '' ? $s['variant'] : ($s['code'] !== '' ? $s['code'] : $s['id']); ?>
                        <div class="spm-fr" data-name="<?= e($nm) ?>">
                            <span><b><?= e($nm) ?></b><?php if ($s['code'] !== '' && $nm !== $s['code']): ?><small><?= e($s['code']) ?></small><?php endif; ?></span>
                            <?php foreach (['stock' => 'Tồn', 'price' => 'Giá'] as $f => $label): $v = $s[$f] === null ? '' : (string) (int) $s[$f]; ?>
                                <label><small><?= $label ?></small><input inputmode="numeric" autocomplete="off" name="<?= $f ?>[<?= e($s['id']) ?>]" data-f="<?= $label ?>" data-old="<?= e($v) ?>" value="<?= $v === '' ? '' : e(number_format((float) $v, 0, ',', '.')) ?>" aria-label="<?= e($label . ' ' . $nm) ?>"><input type="hidden" name="old_<?= $f ?>[<?= e($s['id']) ?>]" value="<?= e($v) ?>"></label>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if (array_filter(array_column($p['skus'], 'promo'), static fn ($v) => $v !== null)): ?><p class="spm-note">Sản phẩm đang có giá khuyến mãi. Đổi giá bán lẻ không đổi giá khuyến mãi, và sàn có thể từ chối đổi giá khi khuyến mãi đang chạy.</p><?php endif; ?>
                <div class="spm-review" hidden><b>Sẽ cập nhật thẳng lên <?= e($pf) ?>:</b><ul></ul></div>
                <p class="spm-err bad-t" hidden></p>
                <div class="spm-btns">
                    <button type="button" class="btn-ghost sm" data-spm-close>Đóng</button>
                    <button type="button" class="btn-gold sm" data-spm-review>Xem lại thay đổi</button>
                    <button type="submit" class="btn-gold sm" hidden data-spm-send>Xác nhận, đẩy lên sàn</button>
                </div>
            </form>
        </dialog>
    <?php endforeach; endif; ?>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/market-products.js')) ?>" defer></script>

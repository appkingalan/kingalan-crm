<?php
/**
 * @var bool $configured @var ?string $flash @var ?string $dbError
 * @var array $shops @var string $continue @var ?array $stats @var array $orders @var array $lowStock
 */
$money = static fn(float $v): string => number_format($v, 0, ',', '.') . ' ₫';
$short = static function (float $v): string {
    return match (true) {
        $v >= 1e9 => rtrim(rtrim(number_format($v / 1e9, 2, ',', '.'), '0'), ',') . ' tỷ',
        $v >= 1e6 => rtrim(rtrim(number_format($v / 1e6, 1, ',', '.'), '0'), ',') . ' triệu',
        default => number_format($v, 0, ',', '.') . ' ₫',
    };
};
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
?>
<section class="page">
    <header class="page-head">
        <span class="page-ico"><?= icon('cart') ?></span>
        <div>
            <nav class="crumbs"><a href="<?= e(url()) ?>">Văn phòng ảo 3D</a> <?= icon('chevron-right', 'ico xs') ?> <a href="<?= e(url('tmdt')) ?>">Thương mại điện tử</a> <?= icon('chevron-right', 'ico xs') ?> <span>TikTok Shop</span></nav>
            <h1>Kết nối TikTok Shop</h1>
            <p>Đơn hàng, sản phẩm và tồn kho thật lấy trực tiếp từ TikTok Shop Seller Center qua TikTok Shop Open API (không qua BigSeller).</p>
        </div>
        <div class="page-actions">
            <a class="btn-ghost" href="<?= e(url('tiktok-ads')) ?>"><?= icon('megaphone', 'ico sm') ?>Quảng cáo GMV Max</a>
            <?php if ($configured && !$dbError): ?>
                <form method="post" action="<?= e(url('tiktok-connect')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit" class="<?= $shops ? 'btn-ghost' : 'btn-gold' ?>"><?= icon('plus', 'ico sm') ?><?= $shops ? 'Kết nối thêm shop' : 'Kết nối TikTok Shop' ?></button>
                </form>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>" style="margin-bottom:16px"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($dbError): ?><div class="alert bad" style="margin-bottom:16px"><?= e($dbError) ?></div><?php endif; ?>

    <?php if (!$configured): ?>
        <div class="card" style="max-width:760px">
            <h3 class="card-title"><?= icon('link', 'ico sm') ?> Chưa cấu hình TikTok Shop</h3>
            <p class="muted">Cần thêm các dòng sau vào file <b>.env</b> trên server (aaPanel &gt; Files &gt; /www/wwwroot/app.kingalan.com.vn/.env), lấy ở partner.tiktokshop.com &gt; App &amp; Service &gt; app của mình:</p>
            <pre style="white-space:pre-wrap;background:rgba(0,0,0,.25);padding:12px;border-radius:10px">TIKTOK_APP_KEY=
TIKTOK_APP_SECRET=
TIKTOK_SERVICE_ID=</pre>
            <p class="muted">Ô Redirect URL của app trên TikTok điền: <b><?= e(TikTokShop::redirectUrl()) ?></b></p>
        </div>
    <?php elseif (!$shops && !$dbError): ?>
        <div class="card" style="max-width:760px">
            <h3 class="card-title"><?= icon('link', 'ico sm') ?> Chưa có shop nào được kết nối</h3>
            <p class="muted">Bấm <b>Kết nối TikTok Shop</b> ở góc trên, đăng nhập bằng tài khoản chủ shop trên TikTok Shop Seller Center rồi bấm <b>Uỷ quyền / Authorize</b>. Một tài khoản có nhiều shop thì CRM lấy hết các shop được cấp quyền.</p>
        </div>
    <?php endif; ?>

    <?php
    $newApp = Perm::isManager() ? TikTokShop::newAppKey() : '';
    $waiting = $newApp !== '' ? array_filter($shops, static fn ($s) => (string) $s['app_key'] !== $newApp) : [];
    $missing = $waiting ? (array) ($_SESSION['tiktok_app_missing'] ?? []) : [];
    ?>
    <?php if ($waiting): ?>
        <div class="card" style="margin-bottom:16px">
            <h3 class="card-title"><?= icon('link', 'ico sm') ?> Đổi sang app TikTok mới</h3>
            <p class="muted">Đăng nhập bằng tài khoản <b>chủ shop</b> khi TikTok hỏi. CRM so quyền của app mới với app cũ, đủ quyền mới đổi. Thiếu quyền thì shop vẫn chạy app cũ.</p>
            <?php if ($missing): ?>
                <p><b>App mới còn thiếu quyền:</b> <?= e(implode(', ', $missing)) ?></p>
                <p class="muted">Bật các quyền này trong Partner Center &gt; App &amp; Service &gt; Manage API, chờ TikTok duyệt rồi bấm lại.</p>
            <?php endif; ?>
            <form method="post" action="<?= e(url('tiktok-connect')) ?>" style="display:inline">
                <?= csrf_field() ?><input type="hidden" name="app" value="moi">
                <button type="submit" class="btn-gold">Đổi sang app mới</button>
            </form>
            <?php if ($missing): ?>
                <form method="post" action="<?= e(url('tiktok-connect')) ?>" style="display:inline" onsubmit="return confirm('App mới thiếu quyền, các phần liên quan trong CRM sẽ ngừng cập nhật. Vẫn đổi?')">
                    <?= csrf_field() ?><input type="hidden" name="app" value="moi-ep">
                    <button type="submit" class="btn-ghost">Vẫn đổi dù thiếu quyền</button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($shops): ?>
        <?php if ($stats): ?>
            <div class="stats">
                <div class="stat card"><small>Đơn hôm nay</small><strong><?= number_format($stats['orders_today'], 0, ',', '.') ?></strong><span class="trend flat">GMV <?= e($short($stats['gmv_today'] ?? 0)) ?> · khách trả <?= e($short($stats['revenue_today'])) ?></span></div>
                <div class="stat card"><small>Chờ đóng gói / giao</small><strong><?= number_format($stats['to_ship'], 0, ',', '.') ?></strong><span class="trend flat">đơn cần xử lý</span></div>
                <div class="stat card"><small>Doanh thu 30 ngày</small><strong><?= e($short($stats['revenue_30d'])) ?></strong><span class="trend flat">không tính đơn huỷ</span></div>
                <div class="stat card"><small>Sản phẩm đang bán</small><strong><?= number_format($stats['products'], 0, ',', '.') ?></strong><span class="trend <?= $stats['low_stock'] ? 'down' : 'flat' ?>"><?= (int) $stats['low_stock'] ?> sắp hết hàng</span></div>
            </div>
            <?php foreach (TikTokShop::checkState() as $chk): if (empty($chk['at'])) { continue; } ?>
                <p class="muted" style="margin:-6px 0 14px"><?= $chk['bad'] ? '<b class="bad">Số đơn chưa khớp TikTok: ' . e(implode(', ', $chk['bad'])) . '</b> (app đang tự tải lại)' : 'Đã đối chiếu với TikTok: số đơn ' . count($chk['days']) . ' ngày gần nhất khớp' ?> · lúc <?= e(date('H:i d/m', (int) $chk['at'])) ?></p>
            <?php endforeach; ?>
        <?php endif; ?>

        <div class="card" style="margin-bottom:16px">
            <h3 class="card-title"><?= icon('link', 'ico sm') ?> Shop đã kết nối</h3>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Shop</th><th>Đồng bộ đơn tới</th><th>Sản phẩm cập nhật</th><th>Trạng thái</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($shops as $s): ?>
                        <?php $expired = (int) $s['refresh_expires_at'] > 0 && (int) $s['refresh_expires_at'] < time(); ?>
                        <tr>
                            <td><strong><?= e($s['shop_name'] ?: 'Shop ' . $s['shop_id']) ?></strong><br><small class="muted">ID <?= e($s['shop_id']) ?><?= $s['shop_code'] ? ' · ' . e($s['shop_code']) : '' ?><?= $s['region'] ? ' · ' . e($s['region']) : '' ?></small></td>
                            <td><?= $s['orders_synced_to'] ? e(date('H:i d/m/Y', (int) $s['orders_synced_to'])) : 'Chưa đồng bộ' ?></td>
                            <td><?= $s['products_synced_at'] ? e(date('H:i d/m/Y', (int) $s['products_synced_at'])) : 'Chưa đồng bộ' ?></td>
                            <td>
                                <?php if ($expired): ?><span class="pill bad">Hết hạn, cần kết nối lại</span>
                                <?php elseif ($s['last_error']): ?><span class="pill bad" title="<?= e($s['last_error']) ?>">Lỗi</span><br><small class="muted"><?= e(mb_substr((string) $s['last_error'], 0, 160)) ?></small>
                                <?php else: ?><span class="pill ok">Đang kết nối</span><?php endif; ?>
                            </td>
                            <td style="white-space:nowrap">
                                <form method="post" action="<?= e(url('tiktok-sync')) ?>" style="display:inline" data-sync-form>
                                    <?= csrf_field() ?><input type="hidden" name="shop_id" value="<?= e($s['shop_id']) ?>">
                                    <input type="hidden" name="continue" value="<?= ($continue ?? '') === (string) $s['shop_id'] ? '1' : '0' ?>">
                                    <button type="submit" class="btn-gold"<?= ($continue ?? '') === (string) $s['shop_id'] ? ' data-auto' : '' ?>>Đồng bộ ngay</button>
                                </form>
                                <?php if (!empty($s['prev_json']) && Perm::isManager()): ?>
                                    <form method="post" action="<?= e(url('tiktok-app-cu')) ?>" style="display:inline" onsubmit="return confirm('Cho shop chạy lại bằng app TikTok cũ?')">
                                        <?= csrf_field() ?><input type="hidden" name="shop_id" value="<?= e($s['shop_id']) ?>">
                                        <button type="submit" class="btn-ghost">Về app cũ</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="<?= e(url('tiktok-disconnect')) ?>" style="display:inline" onsubmit="return confirm('Gỡ kết nối shop này khỏi CRM?')">
                                    <?= csrf_field() ?><input type="hidden" name="shop_id" value="<?= e($s['shop_id']) ?>">
                                    <button type="submit" class="btn-ghost">Gỡ</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="grid-main">
            <div class="card">
                <h3 class="card-title"><?= icon('cart', 'ico sm') ?> Đơn hàng mới nhất</h3>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Mã đơn</th><th>Shop</th><th>Khách</th><th>Sản phẩm</th><th>Tổng tiền</th><th>Ngày đặt</th><th>Trạng thái</th></tr></thead>
                        <tbody>
                        <?php if (!$orders): ?><tr><td colspan="7" class="muted">Chưa có đơn. Bấm "Đồng bộ ngay".</td></tr><?php endif; ?>
                        <?php foreach ($orders as $o):
                            [$label, $tone] = TikTokShop::statusLabel((string) $o['order_status']);
                            $items = json_decode((string) $o['items_json'], true) ?: [];
                            $first = $items[0]['name'] ?? '';
                        ?>
                            <tr>
                                <td><?= e($o['order_id']) ?></td>
                                <td><?= e($o['shop_name'] ?: $o['shop_id']) ?></td>
                                <td><?= e($o['buyer_name']) ?></td>
                                <td title="<?= e(implode("\n", array_map(fn($i) => ($i['qty'] ?? 1) . ' x ' . ($i['name'] ?? '') . (!empty($i['model']) ? ' (' . $i['model'] . ')' : ''), $items))) ?>"><?= e(mb_strimwidth($first, 0, 40, '…')) ?><?= count($items) > 1 ? ' <small class="muted">+' . (count($items) - 1) . '</small>' : '' ?></td>
                                <td style="white-space:nowrap"><?= e($money((float) $o['total_amount'])) ?></td>
                                <td style="white-space:nowrap"><?= $o['create_time'] ? e(date('H:i d/m', (int) $o['create_time'])) : '' ?></td>
                                <td><span class="pill <?= e($tone) ?>"><?= e($label) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <aside class="card side-card">
                <h3 class="card-title"><?= icon('package', 'ico sm') ?> Tồn kho thấp nhất</h3>
                <ul class="side-list">
                    <?php if (!$lowStock): ?><li><small>Chưa có dữ liệu sản phẩm.</small></li><?php endif; ?>
                    <?php foreach ($lowStock as $p): ?>
                        <li><strong><?= e(mb_strimwidth((string) $p['title'], 0, 60, '…')) ?></strong><small>Còn <?= (int) $p['stock'] ?><?= $p['seller_sku'] ? ' · SKU ' . e($p['seller_sku']) : '' ?><?= count($shops) > 1 ? ' · ' . e($p['shop_name']) : '' ?></small></li>
                    <?php endforeach; ?>
                </ul>
            </aside>
        </div>
        <script>
            document.querySelectorAll('[data-sync-form]').forEach((f) => f.addEventListener('submit', () => {
                const b = f.querySelector('button'); b.disabled = true; b.textContent = 'Đang đồng bộ…';
            }));
            // Lượt trước chưa xong: tự chạy lượt tiếp.
            const auto = document.querySelector('[data-sync-form] button[data-auto]');
            if (auto) { setTimeout(() => auto.form.requestSubmit(), 800); }
        </script>
    <?php endif; ?>
</section>

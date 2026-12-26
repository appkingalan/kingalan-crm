<?php
/**
 * Flash sale của shop + chương trình của sàn.
 * @var ?string $flash @var ?string $error @var array $shops @var ?array $shop @var array $state @var array $list @var array $programs @var bool $canEdit
 */
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$pf = ['tiktok' => 'TikTok Shop', 'shopee' => 'Shopee'];
$tm = static fn (int $t): string => $t ? date('H:i d/m/Y', $t) : '—';
$pstate = ['open' => ['Đăng ký được', 'ok'], 'review' => ['Chờ mình xét duyệt', 'warn'], 'joined' => ['Đã đăng ký', 'info'], 'no' => ['Không đủ điều kiện', ''], 'closed' => ['Đã đóng đăng ký', '']];
$cnt = array_count_values(array_column($programs, 'state'));
$seen = $programs ? max(array_map('intval', array_column($programs, 'seen_at'))) : 0;
$key = $shop['key'] ?? '';
?>
<div class="dash tta">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('zap') ?></span>
            <div>
                <h1>Flash sale <span>&amp; chương trình sàn</span></h1>
                <p>Tạo flash sale của shop thẳng lên sàn từ CRM và theo dõi hạn đăng ký các chiến dịch của sàn.</p>
            </div>
        </div>
        <div class="tta-top-r">
            <?php if ($shop): ?>
                <form method="post" action="<?= e(url('flash-sale-sync')) ?>"><?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($key) ?>"><button class="btn-ghost sm" type="submit"><?= icon('refresh', 'ico sm') ?> Tải lại</button></form>
                <?php if ($canEdit && !$state['scope']): ?><a class="btn-gold sm" href="<?= e(url('flash-sale', ['shop' => $key, 'tao' => 1])) ?>"><?= icon('plus', 'ico sm') ?> Tạo flash sale</a><?php endif; ?>
            <?php endif; ?>
        </div>
    </header>

    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

    <?php if (count($shops) > 1): ?>
        <div class="tta-presets">
            <?php foreach ($shops as $s): ?><a class="<?= $s['key'] === $key ? 'on' : '' ?>" href="<?= e(url('flash-sale', ['shop' => $s['key']])) ?>"><?= e($pf[$s['platform']] . ' · ' . $s['name']) ?></a><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!$shops && !$error): ?>
        <div class="alert warn">Chưa có shop nào kết nối. Vào <a class="gold" href="<?= e(url('tiktok')) ?>">TikTok Shop</a> hoặc <a class="gold" href="<?= e(url('shopee')) ?>">Shopee</a> để kết nối trước.</div>
    <?php elseif ($shop && $state['scope']): ?>
        <section class="panel">
            <?= ph('shield', 'Cần bật thêm quyền khuyến mãi cho app ' . e($pf[$shop['platform']]), '<span class="data-tag">Chưa có quyền</span>') ?>
            <ol class="tta-steps">
                <?php if ($shop['platform'] === 'tiktok'): ?>
                    <li>Vào <a class="gold" href="https://partner.tiktokshop.com" target="_blank" rel="noopener">partner.tiktokshop.com</a> &gt; App &amp; Service &gt; app CRM &gt; <b>Manage API</b>, bật nhóm quyền <b>Promotion</b> (cả đọc và ghi).</li>
                    <li>Vào trang <a class="gold" href="<?= e(url('tiktok')) ?>">TikTok Shop</a> bấm <b>Kết nối thêm shop</b>, đăng nhập tài khoản chủ shop và bấm Uỷ quyền.</li>
                <?php else: ?>
                    <li>Vào open.shopee.com &gt; app CRM, bật quyền <b>Shop Flash Sale</b> (nhóm Marketing).</li>
                    <li>Vào trang <a class="gold" href="<?= e(url('shopee')) ?>">Shopee</a> kết nối lại shop.</li>
                <?php endif; ?>
                <li>Quay lại đây bấm <b>Tải lại</b>. TikTok có thể cần khoảng 20 phút để quyền mới có hiệu lực.</li>
            </ol>
        </section>
    <?php elseif ($shop && $state['error'] !== ''): ?>
        <div class="alert bad">Lần tải gần nhất bị lỗi: <?= e($state['error']) ?></div>
    <?php endif; ?>

    <?php if ($shop && (!$state['scope'] || $list)): ?>
    <section class="panel tta-panel">
        <div class="tta-head"><h2><?= icon('zap') ?> Flash sale của shop <small><?= e($shop['name']) ?><?= $state['at'] ? ' · tải lúc ' . e(date('H:i d/m', (int) $state['at'])) : '' ?></small></h2></div>
        <div class="tta-wrap">
            <table class="tbl tta-tbl">
                <thead><tr><th>Flash sale</th><th>Bắt đầu</th><th>Kết thúc</th><th>Trạng thái</th><th>Sản phẩm</th><th></th></tr></thead>
                <tbody>
                <?php if (!$list): ?><tr><td colspan="6" class="tta-empty">Chưa có flash sale nào.<?= $canEdit ? ' Bấm "Tạo flash sale" để tạo đợt đầu tiên.' : '' ?></td></tr><?php endif; ?>
                <?php foreach ($list as $f): [$sl, $sc] = FlashSale::STATUS[$f['status']] ?? [$f['status'], '']; $live = in_array($f['status'], ['ONGOING', 'NOT_START', 'DRAFT'], true); ?>
                    <tr>
                        <td class="tta-name"><b><?= e($f['title']) ?></b><small>#<?= e($f['id']) ?></small></td>
                        <td data-l="Bắt đầu"><?= e($tm((int) $f['begin_time'])) ?></td>
                        <td data-l="Kết thúc"><?= e($tm((int) $f['end_time'])) ?></td>
                        <td data-l="Trạng thái"><span class="pill <?= e($sc) ?>"><?= e($sl) ?></span></td>
                        <td class="tta-name">
                            <?php if ($f['items']): ?>
                                <details class="tta-note" style="margin:0"><summary><?= count($f['items']) ?> SKU</summary>
                                    <?php foreach ($f['items'] as $i): ?><p><?= e(mb_strimwidth($i['title'], 0, 60, '…')) ?><?= $i['variant'] !== '' ? ' / ' . e($i['variant']) : '' ?>: <b class="gold"><?= e(vnd($i['price'])) ?></b><?= $i['qty'] > 0 ? ' · ' . num($i['qty']) . ' suất' : '' ?><?= $i['per'] > 0 ? ' · mỗi khách ' . num($i['per']) : '' ?></p><?php endforeach; ?>
                                </details>
                            <?php else: ?><span class="muted"><?= $f['items_json'] === null ? 'Chưa tải' : 'Chưa có sản phẩm' ?></span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($canEdit): ?>
                                <?php if ($f['items']): ?><a class="btn-ghost sm" href="<?= e(url('flash-sale', ['shop' => $key, 'tao' => 1, 'chep' => $f['id']])) ?>">Tạo lại</a><?php endif; ?>
                                <?php if ($live && !$f['locked']): ?>
                                    <form method="post" action="<?= e(url('flash-sale-dung')) ?>" class="inline" data-confirm="Dừng flash sale &quot;<?= e($f['title']) ?>&quot; trên sàn? Dừng rồi không bật lại được, muốn chạy tiếp phải tạo đợt mới.">
                                        <?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($key) ?>"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="btn-ghost sm" type="submit">Dừng</button></form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <section class="panel tta-panel" id="chuong-trinh">
        <div class="tta-head">
            <h2><?= icon('calendar') ?> Chương trình của TikTok Shop <small><?= $seen ? num($cnt['open'] ?? 0) . ' đăng ký được · cập nhật ' . e(date('H:i d/m', $seen)) : 'chưa có dữ liệu' ?></small></h2>
            <div class="tta-tools">
                <a class="btn-ghost sm" href="<?= e(FlashSale::TT_CAMPAIGN_URL) ?>" target="_blank" rel="noopener"><?= icon('link', 'ico sm') ?> Mở Chiến dịch TikTok</a>
                <a class="btn-ghost sm" href="<?= e(FlashSale::SP_CAMPAIGN_URL) ?>" target="_blank" rel="noopener"><?= icon('link', 'ico sm') ?> Mở Kênh Marketing Shopee</a>
            </div>
        </div>
        <details class="tta-ins-box" id="dan" style="margin-bottom:12px" <?= $programs ? '' : 'open' ?>>
            <summary style="cursor:pointer"><b class="gold">Dán danh sách chiến dịch TikTok vào đây</b></summary>
            <ol class="tta-steps">
                <li>Bấm <a class="gold" href="<?= e(FlashSale::TT_CAMPAIGN_URL) ?>" target="_blank" rel="noopener">Mở Chiến dịch TikTok</a>, chờ trang hiện đủ danh sách. Muốn lấy cả chiến dịch con thì bấm <b>Xem tất cả chiến dịch phụ</b> ở từng khung.</li>
                <li>Ở trang đó bấm <b>Ctrl+A</b> rồi <b>Ctrl+C</b> (copy nội dung trang, không phải copy đường link).</li>
                <li>Quay lại đây, bấm vào ô dưới, <b>Ctrl+V</b> rồi bấm <b>Cập nhật danh sách</b>. Danh sách có nhiều trang thì làm lần lượt từng trang, CRM tự gộp.</li>
            </ol>
            <form method="post" action="<?= e(url('flash-sale-ct')) ?>">
                <?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($key) ?>">
                <textarea name="text" rows="5" required style="width:100%;margin-top:8px;padding:10px 12px;border-radius:10px;border:1px solid var(--line);background:rgba(0,0,0,.3);color:#eef1f7" placeholder="Bấm vào đây rồi Ctrl+V"></textarea>
                <button class="btn-gold sm" type="submit" style="margin-top:8px">Cập nhật danh sách</button>
            </form>
            <p class="tta-hint">Cần dán tay vì TikTok Shop và Shopee chưa có API cho chiến dịch do sàn tổ chức.</p>
        </details>
        <?php if ($programs): ?>
        <div class="tta-wrap">
            <table class="tbl tta-tbl">
                <thead><tr><th>Chiến dịch</th><th>Ưu đãi</th><th>Diễn ra</th><th>Hạn đăng ký</th><th>Tình trạng</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($programs as $p): [$sl, $sc] = $pstate[$p['state']] ?? [$p['state'], '']; $left = (int) $p['deadline'] - time(); ?>
                    <tr>
                        <td class="tta-name"><b><?= e($p['name']) ?></b><small><?= e($p['group_name']) ?><?= $p['tags'] !== '' ? ' · ' . e($p['tags']) : '' ?></small></td>
                        <td data-l="Ưu đãi"><?= e($p['benefit'] ?: '—') ?></td>
                        <td data-l="Diễn ra"><?= $p['begin_time'] ? e(date('d/m/Y', (int) $p['begin_time']) . ' - ' . date('d/m/Y', (int) $p['end_time'])) : '—' ?></td>
                        <td data-l="Hạn đăng ký"><?php if ($p['deadline']): ?><span class="<?= $left < 3 * 86400 ? 'pill bad' : '' ?>"><?= e(date('d/m/Y', (int) $p['deadline'])) ?></span><?php else: ?>—<?php endif; ?></td>
                        <td data-l="Tình trạng"><span class="pill <?= e($sc) ?>"><?= e($sl) ?></span><?php if ($p['state'] === 'review'): ?><small class="muted" style="display:block"><?= e($p['note']) ?></small><?php endif; ?></td>
                        <td>
                            <?php if (in_array($p['state'], ['open', 'review'], true)): ?><a class="btn-gold sm" href="<?= e(FlashSale::TT_CAMPAIGN_URL) ?>" target="_blank" rel="noopener"><?= $p['state'] === 'open' ? 'Đăng ký' : 'Xét duyệt' ?></a><?php endif; ?>
                            <form method="post" action="<?= e(url('flash-sale-ct-xoa')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($key) ?>"><input type="hidden" name="id" value="<?= e($p['id']) ?>"><button class="linkbtn" type="submit" title="Bỏ khỏi danh sách trong CRM">Bỏ</button></form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </section>
</div>

<?php
/**
 * Tạo chiến dịch GMV Max (sản phẩm / LIVE) hoặc sửa sản phẩm của 1 chiến dịch, ngay trên CRM.
 * @var array $nw ['adv','accounts','store','products','identities','edit'(?array),'error'] @var ?string $flash
 */
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$edit = $nw['edit'];
$sel = $edit ? array_flip(array_map('strval', $edit['spus'])) : [];
$back = $edit ? url('tiktok-ads', ['c' => $edit['id']]) : url('tiktok-ads');
$money = static fn (float $v): string => num(round($v)) . 'đ';
?>
<div class="dash tta">
    <header class="tta-top">
        <div class="tta-title">
            <a class="tta-ico" href="<?= e($back) ?>" title="Quay lại"><?= icon('arrow-left') ?></a>
            <div>
                <p class="tta-crumb"><a class="gold" href="<?= e(url('tiktok-ads')) ?>">Quảng cáo TikTok (GMV Max)</a> › <?= $edit ? 'Sửa sản phẩm' : 'Tạo chiến dịch' ?></p>
                <h1><?= $edit ? 'Sản phẩm của "' . e($edit['name']) . '"' : 'Tạo chiến dịch GMV Max' ?></h1>
                <p class="tta-meta muted"><?= $edit ? 'Chọn sản phẩm chiến dịch được chạy. Lưu xong TikTok áp dụng ngay.' : 'Tạo thẳng trên TikTok từ CRM: chọn sản phẩm (hoặc tài khoản phát LIVE), ngân sách, ROI mục tiêu. TikTok bắt đầu chi tiền ngay sau khi tạo.' ?></p>
            </div>
        </div>
        <div class="tta-top-r"><?= data_tag(true, 'Dữ liệu thật từ TikTok') ?></div>
    </header>

    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($nw['error']): ?><div class="alert bad"><?= e($nw['error']) ?></div><?php endif; ?>

    <?php foreach ($edit ? [] : NewVideos::WATCH as $spu => $wn): $ws = NewVideos::state((string) $spu); ?>
    <section class="tta-ins-box">
        <h3>Video mới của <?= e($wn) ?> <small class="muted"><?= num(count($ws['videos'])) ?> video<?= $ws['ads_at'] ? ', kiểm tra lúc ' . e(date('H:i d/m', $ws['ads_at'])) : ', chưa kiểm tra lần nào' ?></small></h3>
        <?php if ($ws['ads_err'] !== '' || $ws['shop_err'] !== ''): ?><div class="alert bad"><?= e(trim($ws['ads_err'] . ' ' . $ws['shop_err'])) ?></div><?php endif; ?>
        <?php foreach (array_slice($ws['videos'], 0, 10, true) as $vid => $v): ?>
            <p><a class="gold" target="_blank" rel="noopener" href="https://www.tiktok.com/@<?= e(rawurlencode($v['user'] ?: 'tiktok')) ?>/video/<?= e((string) $vid) ?>"><?= e($v['title'] !== '' ? $v['title'] : 'Video ' . $vid) ?></a> <small class="muted"><?= $v['user'] !== '' ? '@' . e($v['user']) . ', ' : '' ?>đăng <?= e(date('H:i d/m/Y', $v['posted'])) ?></small></p>
        <?php endforeach; ?>
        <?php if (!$ws['videos']): ?><p class="muted">Chưa thấy video nào gắn sản phẩm này. Có video mới CRM sẽ báo chuông.</p><?php endif; ?>
        <p class="muted">Video của tài khoản được phép quảng cáo kiểm tra 30 phút/lần. Video của KOC khác TikTok trả số chậm 1-2 ngày<?= $ws['shop_cut'] ? ', và chỉ xem được nhóm nhiều lượt xem nhất' : '' ?>.</p>
    </section>
    <?php endforeach; ?>

    <?php if ($nw['store']): ?>
    <form method="post" action="<?= e(url($edit ? 'tiktok-ads-products' : 'tiktok-ads-create')) ?>" class="tta-new" data-tta-new
          data-confirm="<?= $edit ? 'Lưu danh sách sản phẩm mới cho chiến dịch? TikTok áp dụng ngay.' : 'Tạo chiến dịch "{name}" với ngân sách {budget}/ngày, ROI mục tiêu {roi}? TikTok sẽ bắt đầu chi tiền ngay.' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="adv" value="<?= e($nw['adv']) ?>">
        <?php if ($edit): ?><input type="hidden" name="campaign_id" value="<?= e($edit['id']) ?>"><?php endif; ?>

        <?php if (!$edit): ?>
        <section class="tta-ins-box">
            <h3>1. Loại chiến dịch</h3>
            <?php if (count($nw['accounts']) > 1): ?>
                <p><label>Tài khoản quảng cáo
                    <select name="adv" onchange="location.href='?p=tiktok-ads&tao=1&adv='+this.value">
                        <?php foreach ($nw['accounts'] as $a): ?><option value="<?= e($a['advertiser_id']) ?>" <?= (string) $a['advertiser_id'] === $nw['adv'] ? 'selected' : '' ?>><?= e($a['advertiser_name']) ?></option><?php endforeach; ?>
                    </select></label></p>
            <?php endif; ?>
            <p class="muted">Shop: <b><?= e($nw['store']['name'] ?: $nw['store']['store_id']) ?></b></p>
            <div class="tta-chips tta-chips-s tta-type-pick">
                <label><input type="radio" name="type" value="PRODUCT" checked data-new-type> GMV Max sản phẩm (chạy bằng video)</label>
                <label><input type="radio" name="type" value="LIVE" data-new-type> LIVE GMV Max (đẩy phiên live)</label>
            </div>
            <p><label>Tên chiến dịch <input name="name" required maxlength="120" placeholder="VD: Gói lẻ 12/2026" class="tta-q"></label></p>
        </section>
        <?php endif; ?>

        <section class="tta-ins-box" data-new-only="PRODUCT">
            <h3><?= $edit ? 'Sản phẩm' : '2. Sản phẩm' ?> <small class="muted" data-new-count>0 đã chọn</small></h3>
            <p class="muted">Sản phẩm "đang ở chiến dịch khác" thì phải tắt chiến dịch kia (hoặc bỏ sản phẩm khỏi chiến dịch kia) trước, TikTok mới cho thêm vào chiến dịch mới. Mỗi sản phẩm chỉ chạy 1 chiến dịch GMV Max tại 1 thời điểm.<?php if (!empty($nw['hidden'])): ?> Hiện sản phẩm đang bán, còn hàng (đã ẩn <?= num($nw['hidden']) ?> sản phẩm ngừng bán / hết hàng). Sản phẩm đang chạy quảng cáo luôn hiện ở đầu, kèm tên chiến dịch (● đang bật, ○ đang tắt).<?php endif; ?></p>
            <input type="search" class="tta-q" placeholder="Tìm sản phẩm…" data-new-q>
            <div class="tta-wrap tta-newp">
                <table class="tbl tta-tbl">
                    <thead><tr><th></th><th>Sản phẩm</th><th class="num">Giá</th><th class="num">Tồn kho</th><th class="num">Đã bán</th><th>Tình trạng</th></tr></thead>
                    <tbody>
                    <?php foreach ($nw['products'] as $p): $in = isset($sel[$p['id']]); $busy = $p['occupied'] && !$in; ?>
                        <tr data-new-row="<?= e(mb_strtolower($p['title'] . ' ' . $p['id'])) ?>">
                            <td class="tta-ck"><input type="checkbox" name="spu[]" value="<?= e($p['id']) ?>" <?= $in ? 'checked' : '' ?> <?= $busy ? 'disabled' : '' ?> data-new-spu></td>
                            <td class="tta-name"><div class="tta-vt"><?php if ($p['image'] !== ''): ?><img src="<?= e($p['image']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?><div><b><?= e($p['title']) ?></b><small class="muted">#<?= e($p['id']) ?></small></div></div></td>
                            <td class="num"><?= $p['price'] > 0 ? $money($p['price']) . ($p['price2'] > $p['price'] ? '–' . $money($p['price2']) : '') : '—' ?></td>
                            <td class="num"><?= $p['stock'] !== null ? num($p['stock']) : '—' ?></td>
                            <td class="num"><?= num($p['sales']) ?></td>
                            <td><?= $in ? '<span class="pill ok">Trong chiến dịch này</span>' : ($p['running'] ? '<span class="pill warn">Đang chạy quảng cáo</span>' : '<span class="pill info">Trống, thêm được</span>') ?>
                                <?php if ($p['stock'] !== null && $p['stock'] <= 0): ?><span class="pill bad">Hết hàng</span><?php endif; ?>
                                <?php foreach ($p['camps'] as $cp): if ($edit && $cp['id'] === $edit['id']) { continue; } ?><small class="tta-new-camp"><a href="<?= e(url('tiktok-ads', ['c' => $cp['id']])) ?>"><?= $cp['on'] ? '● ' : '○ ' ?><?= e($cp['name']) ?></a></small><?php endforeach; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$nw['products']): ?><tr><td colspan="6" class="tta-empty">Không có sản phẩm nào đang bán, còn hàng và dùng được cho GMV Max.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <?php if (!$edit): ?>
        <section class="tta-ins-box">
            <h3>3. Tài khoản TikTok <small class="muted" data-new-only="PRODUCT">nguồn video (không chọn = TikTok tự dùng mọi video được phép)</small><small class="muted" data-new-only="LIVE" hidden>chọn 1 tài khoản phát LIVE</small></h3>
            <div class="tta-ids">
                <?php foreach ($nw['identities'] as $i): ?>
                    <label class="tta-id" data-id-product="<?= $i['product'] ? 1 : 0 ?>" data-id-live="<?= $i['live'] ? 1 : 0 ?>">
                        <input type="checkbox" name="identity[]" value="<?= e($i['id']) ?>" data-new-id>
                        <?php if ($i['image'] !== ''): ?><img src="<?= e($i['image']) ?>" alt="" referrerpolicy="no-referrer"><?php endif; ?>
                        <span><b><?= e($i['name'] ?: $i['user']) ?></b><small class="muted"><?= $i['user'] !== '' ? '@' . e($i['user']) . ' · ' : '' ?><?= $i['product'] ? 'Video SP' : '' ?><?= $i['product'] && $i['live'] ? ' · ' : '' ?><?= $i['live'] ? 'LIVE' : '' ?><?= !$i['product'] && !$i['live'] ? e($i['why'] ?: 'Chưa dùng được') : '' ?></small></span>
                    </label>
                <?php endforeach; ?>
                <?php if (!$nw['identities']): ?><p class="muted">Chưa có tài khoản TikTok nào gắn với shop cho GMV Max.</p><?php endif; ?>
            </div>
            <div data-new-only="PRODUCT">
                <label><input type="checkbox" name="affiliate" value="1" checked> Dùng cả video của KOC affiliate (khuyên bật)</label><br>
                <label><input type="checkbox" name="fast" value="1"> Ưu tiên thử video mới 7 ngày (có thể giảm doanh thu tạm thời)</label>
            </div>
        </section>

        <section class="tta-ins-box">
            <h3>4. Ngân sách &amp; ROI mục tiêu</h3>
            <div class="tta-new-money">
                <label>Ngân sách ngày (đ) <input name="budget" required inputmode="numeric" class="tta-q" data-new-budget placeholder="VD: 2.000.000"></label>
                <label>ROI mục tiêu <input name="roi" required inputmode="decimal" class="tta-q" data-new-roi placeholder="VD: 10"></label>
                <button type="button" class="btn-ghost sm" data-new-suggest data-url="<?= e(url('tiktok-ads-goi-y')) ?>"><?= icon('spark', 'ico sm') ?> ROI &amp; ngân sách TikTok gợi ý</button>
            </div>
            <p class="muted" data-new-hint>Mẹo: ROI mục tiêu đặt gần ROI thật của sản phẩm (xem chiến dịch cũ). Đặt cao quá thì TikTok chi rất ít.</p>
        </section>
        <?php endif; ?>

        <div class="tta-bulk">
            <button class="btn-gold" type="submit"><?= $edit ? 'Lưu sản phẩm lên TikTok' : 'Tạo chiến dịch trên TikTok' ?></button>
            <a class="btn-ghost" href="<?= e($back) ?>">Huỷ</a>
        </div>
    </form>
    <?php endif; ?>
</div>
<script src="<?= e(asset('js/tiktok-ads.js')) ?>" defer></script>

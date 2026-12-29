<?php
/**
 * Tạo flash sale: chọn giờ, chọn SKU, nhập giá, xem lãi ước tính.
 * @var ?string $flash @var array $shop @var array $new ['products','ratio','old','slots','slotError']
 */
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$tt = $shop['platform'] === 'tiktok';
$old = $new['old'];
$sel = array_flip(array_filter((array) ($old['sku'] ?? []), 'is_string'));
$val = static fn (string $f, string $k): string => is_scalar($old[$f][$k] ?? null) ? (string) $old[$f][$k] : '';
$begin = is_string($old['begin'] ?? null) ? $old['begin'] : date('Y-m-d\TH:00', time() + 7200);
$end = is_string($old['end'] ?? null) ? $old['end'] : date('Y-m-d\TH:00', time() + 7200 + 86400);
$back = url('flash-sale', ['shop' => $shop['key']]);
$rows = $new['products'];
usort($rows, static fn ($a, $b) => isset($sel[$b['product'] . ':' . $b['sku']]) <=> isset($sel[$a['product'] . ':' . $a['sku']]));
?>
<div class="dash tta">
    <header class="tta-top">
        <div class="tta-title">
            <a class="tta-ico" href="<?= e($back) ?>" title="Quay lại"><?= icon('arrow-left') ?></a>
            <div>
                <p class="tta-crumb"><a class="gold" href="<?= e($back) ?>">Flash sale</a> › Tạo mới</p>
                <h1>Tạo flash sale trên <?= $tt ? 'TikTok Shop' : 'Shopee' ?></h1>
                <p class="tta-meta muted"><?= e($shop['name']) ?>. Bấm tạo là lên sàn ngay, khách thấy giá flash đúng giờ bắt đầu.</p>
            </div>
        </div>
    </header>
    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($new['slotError']): ?><div class="alert bad">Chưa lấy được khung giờ Shopee: <?= e($new['slotError']) ?></div><?php endif; ?>

    <form method="post" action="<?= e(url('flash-sale-tao')) ?>" class="tta-new" data-fs data-max-slots="<?= FlashSale::MAX_SLOTS ?>" data-ratio="<?= e((string) ($new['ratio'] ?? '')) ?>">
        <?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($shop['key']) ?>">
        <section class="tta-ins-box">
            <h3>1. Thời gian</h3>
            <?php if ($tt): ?>
                <div class="tta-new-money">
                    <label>Tên <input class="tta-q" name="title" required maxlength="50" value="<?= e(is_string($old['title'] ?? null) ? $old['title'] : 'Flash sale ' . date('d/m H:i')) ?>"></label>
                    <label>Bắt đầu <input class="tta-q" type="datetime-local" name="begin" required value="<?= e($begin) ?>"></label>
                    <label>Kết thúc <input class="tta-q" type="datetime-local" name="end" required value="<?= e($end) ?>"></label>
                </div>
                <p class="muted">Dài từ 10 phút đến 3 ngày. Tên không trùng với đợt khác.</p>
            <?php else: ?>
                <?php $byDay = [];
                foreach ($new['slots'] as $s) {
                    $byDay[date('d/m', (int) $s['start_time'])][] = $s;
                }
                $picked = array_map('strval', array_filter((array) ($old['slot'] ?? []), 'is_scalar')); ?>
                <p class="muted">Tích một hoặc nhiều khung giờ (tối đa <?= FlashSale::MAX_SLOTS ?>), cùng sản phẩm và giá áp cho tất cả. Số suất là của từng khung. <b data-fs-slots></b></p>
                <?php foreach ($byDay as $day => $list): ?>
                    <div class="tta-presets fs-slots"><b><?= e($day) ?></b>
                        <?php foreach ($list as $s): ?><label><input type="checkbox" name="slot[]" value="<?= e((string) $s['timeslot_id']) ?>" <?= in_array((string) $s['timeslot_id'], $picked, true) ? 'checked' : '' ?>> <?= e(date('H:i', (int) $s['start_time']) . ' - ' . date('H:i', (int) $s['end_time'])) ?></label><?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
        <section class="tta-ins-box">
            <h3>2. Sản phẩm và giá <small data-fs-count>0 đã chọn</small></h3>
            <?php if ($new['criteria']): ?><div class="alert info"><b>Điều kiện của Shopee:</b><?php foreach ($new['criteria'] as $c): ?><br><?= e($c) ?><?php endforeach; ?></div><?php endif; ?>
            <p class="muted"><?= $new['criteria'] ? 'Nên để giá flash thấp hơn giá thấp nhất 30 ngày' : 'Sàn thường yêu cầu giá flash thấp hơn giá thấp nhất 30 ngày' ?>; sàn sẽ báo nếu sản phẩm không đạt. Số suất và giới hạn mỗi khách để trống = không giới hạn<?= $tt ? '' : ' (Shopee bắt buộc nhập số suất)' ?>. <?= $new['ratio'] !== null
                ? 'Lãi ước tính = giá flash × ' . num($new['ratio'] * 100, 1) . '% (tỉ lệ tiền về ví thực trên giá bán của đơn đã quyết toán 30 ngày) − giá vốn, chưa trừ quảng cáo và phí flash sale nếu có.'
                : 'Chưa đủ đơn đã quyết toán để ước tính lãi.' ?></p>
            <div class="tta-new-money">
                <input type="search" class="tta-q" placeholder="Tìm tên, mã SKU…" data-fs-q>
                <label>Giảm nhanh (%) <input class="tta-q" inputmode="numeric" data-fs-pct placeholder="VD: 15" style="width:90px"></label>
                <button type="button" class="btn-ghost sm" data-fs-apply>Áp cho SKU đã chọn</button>
            </div>
            <div class="tta-wrap tta-newp">
                <table class="tbl tta-tbl">
                    <thead><tr><th></th><th>SKU</th><th class="num">Giá đang bán</th><th class="num">Thấp nhất 30 ngày</th><th class="num">Tồn / bán 30 ngày</th><th>Giá flash (đ)</th><th>Số suất<small><?= $tt ? '1-99' : 'bắt buộc' ?></small></th><th>Mỗi khách</th><th class="num">Lãi ước tính</th></tr></thead>
                    <tbody>
                    <?php if (!$rows): ?><tr><td colspan="9" class="tta-empty">Không có SKU nào đang bán và còn hàng.</td></tr><?php endif; ?>
                    <?php foreach ($rows as $r): $k = $r['product'] . ':' . $r['sku']; ?>
                        <tr data-fs-row="<?= e(mb_strtolower($r['title'] . ' ' . $r['variant'] . ' ' . $r['code'])) ?>" data-price="<?= e((string) $r['price']) ?>" data-cost="<?= e((string) ($r['cost'] ?? '')) ?>">
                            <td class="tta-ck"><input type="checkbox" name="sku[]" value="<?= e($k) ?>" <?= isset($sel[$k]) ? 'checked' : '' ?> aria-label="Chọn"></td>
                            <td class="tta-name"><div class="tta-vt"><?php if ($r['image'] !== ''): ?><img src="<?= e($r['image']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?><div><b class="tta-clip"><?= e($r['title']) ?></b><small><?= e(trim($r['variant'] . ' · ' . $r['code'], ' ·')) ?></small></div></div></td>
                            <td class="num" data-l="Giá đang bán"><?= e(vnd($r['price'])) ?></td>
                            <td class="num" data-l="Thấp nhất 30 ngày"><?= $r['low30'] !== null ? e(vnd($r['low30'])) : '—' ?></td>
                            <td class="num" data-l="Tồn / bán 30 ngày"><?= num($r['stock']) ?> / <?= num($r['sold30']) ?></td>
                            <td data-l="Giá flash"><input name="price[<?= e($k) ?>]" value="<?= e($val('price', $k)) ?>" inputmode="numeric" data-fs-price style="width:110px" disabled></td>
                            <td data-l="Số suất"><input name="qty[<?= e($k) ?>]" value="<?= e($val('qty', $k)) ?>" inputmode="numeric" style="width:70px" disabled></td>
                            <td data-l="Mỗi khách"><input name="per[<?= e($k) ?>]" value="<?= e($val('per', $k)) ?>" inputmode="numeric" style="width:70px" disabled></td>
                            <td class="num" data-l="Lãi ước tính" data-fs-profit><?= $r['cost'] === null ? '<span class="muted">Chưa có giá vốn</span>' : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <div class="tta-bulk"><button class="btn-gold" type="submit">Tạo flash sale lên <?= $tt ? 'TikTok Shop' : 'Shopee' ?></button><a class="btn-ghost" href="<?= e($back) ?>">Huỷ</a></div>
    </form>
</div>
<script src="<?= e(asset('js/flash-sale.js')) ?>" defer></script>

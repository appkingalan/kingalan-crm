<?php
/** Bảng giá in / lưu PDF gửi đại lý, khách sỉ (A4). Không bao giờ hiện giá vốn. @var list<array> $rows @var array $co @var string $brand @var string $loai @var bool $anh @var array $brands @var float $ck */
$groups = [];
foreach ($rows as $r) {
    $groups[$r['brand'] ?: 'Khác'][] = $r;
}
$cap ??= '';
$tier ??= null;
$showSi = !$tier && $loai !== 'le';
$showLe = !$tier && $loai !== 'si';
$price = static fn (float $v) => $ck > 0 ? round($v * (100 - $ck) / 100, -2) : $v;
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Bảng giá <?= e(trim($brand . ' ' . ($cat ?? '')) ?: 'sản phẩm') ?> <?= date('d-m-Y') ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  @page { size: A4; margin: 12mm; }
  * { box-sizing: border-box; }
  body { font: 13px/1.45 "Be Vietnam Pro", Arial, sans-serif; color: #111; margin: 0; background: #e9ecf2; }
  .sheet { background: #fff; width: 210mm; min-height: 280mm; margin: 14px auto; padding: 12mm; box-shadow: 0 4px 24px rgba(0,0,0,.15); }
  .top { display: flex; gap: 12px; align-items: flex-start; border-bottom: 2px solid #b8862b; padding-bottom: 8px; }
  .top img { width: 46px; height: auto; }
  .top b { font-size: 15px; display: block; }
  .top small { display: block; color: #444; }
  h1 { text-align: center; font-size: 20px; margin: 14px 0 2px; letter-spacing: .04em; }
  .sub { text-align: center; color: #555; margin-bottom: 12px; }
  h2 { font-size: 14px; margin: 16px 0 6px; color: #6b4e12; border-left: 4px solid #b8862b; padding-left: 8px; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #aaa; padding: 5px 7px; vertical-align: middle; }
  th { background: #f3efe4; font-weight: 600; }
  td.n, th.n { text-align: right; white-space: nowrap; }
  td.c, th.c { text-align: center; }
  td img { width: 40px; height: 40px; object-fit: cover; border-radius: 4px; display: block; }
  .note { margin-top: 12px; color: #333; }
  .bar { width: 210mm; margin: 14px auto 0; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
  .bar a, .bar button, .bar select, .bar input { font: inherit; padding: 7px 10px; border-radius: 8px; border: 1px solid #b8862b; background: #fff; color: #6b4e12; text-decoration: none; }
  .bar button { cursor: pointer; }
  .bar .go { margin-left: auto; background: #b8862b; color: #fff; }
  .bar input { width: 70px; }
  @media screen and (max-width: 820px) { .bar, .sheet { width: auto; margin: 10px; } .sheet { padding: 14px; min-height: 0; overflow-x: auto; } .bar .go { margin-left: 0; } }
  @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; width: auto; min-height: 0; padding: 0; } .bar { display: none; } tr { break-inside: avoid; } }
</style>
</head>
<body>
<form class="bar" method="get" action="<?= e(url('bang-gia')) ?>">
    <input type="hidden" name="p" value="bang-gia">
    <a href="<?= e(url('ql', ['e' => 'products'])) ?>">‹ Sản phẩm</a>
    <select name="brand" aria-label="Thương hiệu"><option value="">Tất cả thương hiệu</option><?php foreach ($brands as $b): ?><option <?= $b === $brand ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select>
    <?php if (!empty($cats)): ?><select name="dm" aria-label="Danh mục"><option value="">Tất cả danh mục</option><?php foreach ($cats as $c): ?><option <?= $c === ($cat ?? '') ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select><?php endif; ?>
    <select name="loai" aria-label="Loại giá"><option value="ca-hai" <?= $loai === 'ca-hai' ? 'selected' : '' ?>>Giá sỉ + giá lẻ</option><option value="si" <?= $loai === 'si' ? 'selected' : '' ?>>Chỉ giá sỉ / đại lý</option><option value="le" <?= $loai === 'le' ? 'selected' : '' ?>>Chỉ giá bán lẻ</option></select>
    <select name="cap" aria-label="Bảng giá cho loại khách"><option value="">Theo loại giá</option><?php foreach (PriceTier::kinds() as $k): ?><option <?= $k === $cap ? 'selected' : '' ?>><?= e($k) ?></option><?php endforeach; ?></select>
    <label>Chiết khấu thêm % <input name="ck" inputmode="decimal" value="<?= $ck > 0 ? e((string) $ck) : '' ?>" placeholder="0"></label>
    <label><input type="checkbox" name="anh" value="1" <?= $anh ? 'checked' : '' ?> style="width:auto"> Ảnh</label>
    <button type="submit">Áp dụng</button>
    <button class="go" type="button" id="btnPrint">In / Lưu PDF</button>
</form>
<div class="sheet">
    <div class="top">
        <img src="<?= e(asset('img/ka-mark.png')) ?>" alt="">
        <div>
            <b><?= e($co['name']) ?></b>
            <?php if ($co['address'] !== ''): ?><small><?= e($co['address']) ?></small><?php endif; ?>
            <small><?= e(implode(' · ', array_filter([$co['phone'] !== '' ? 'ĐT: ' . $co['phone'] : '', $co['tax'] !== '' ? 'MST: ' . $co['tax'] : '']))) ?></small>
        </div>
    </div>
    <h1>BẢNG GIÁ <?= e(mb_strtoupper(trim($brand . ' ' . ($cat ?? '')) ?: 'SẢN PHẨM')) ?></h1>
    <div class="sub"><?= $tier ? 'Dành cho ' . e(mb_strtolower($cap)) . ' · ' : '' ?>Áp dụng từ ngày <?= date('d/m/Y') ?><?= $ck > 0 ? ' · đã trừ chiết khấu ' . e((string) $ck) . '%' : '' ?></div>
    <?php foreach ($groups as $g => $list): ?>
        <?php if (!$brand): ?><h2><?= e($g) ?></h2><?php endif; ?>
        <table>
            <thead><tr><th class="c">#</th><?php if ($anh): ?><th class="c">Ảnh</th><?php endif; ?><th>Mã</th><th>Sản phẩm</th><th class="c">ĐVT</th><?php if ($showSi): ?><th class="n">Giá sỉ / đại lý</th><?php endif; ?><?php if ($showLe): ?><th class="n">Giá bán lẻ</th><?php endif; ?><?php if ($tier): ?><th class="n">Đơn giá</th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($list as $i => $r): $si = (float) ($r['wholesale_price'] ?: $r['price']); ?>
                <tr><td class="c"><?= $i + 1 ?></td>
                    <?php if ($anh): ?><td class="c"><?php if (Records::fileOk($r['image'])): ?><img loading="lazy" alt="" src="<?= e(url('tep', ['e' => 'products', 'id' => $r['id'], 'f' => 'image', 'xem' => 1, 'nho' => 1, 'v' => substr(md5((string) $r['image']), 0, 6)])) ?>"><?php endif; ?></td><?php endif; ?>
                    <td><?= e((string) $r['sku']) ?></td><td><?= e((string) $r['name']) ?><?= $r['barcode'] ? '<br><small style="color:#666">Mã vạch ' . e((string) $r['barcode']) . '</small>' : '' ?></td><td class="c"><?= e((string) ($r['unit'] ?: '')) ?></td>
                    <?php if ($showSi): ?><td class="n"><b><?= $si > 0 ? num($price($si)) : '—' ?></b></td><?php endif; ?>
                    <?php if ($showLe): ?><td class="n"><?= (float) $r['price'] > 0 ? num((float) $r['price']) : '—' ?></td><?php endif; ?>
                    <?php if ($tier): $tp = PriceTier::price((float) $r['price'], (float) $r['wholesale_price'], $tier); ?><td class="n"><b><?= $tp > 0 ? num($price($tp)) : '—' ?></b></td><?php endif; ?></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>
    <?php if (!$rows): ?><p class="sub">Chưa có sản phẩm đang bán có giá.</p><?php endif; ?>
    <p class="note">Giá tính bằng đồng (VNĐ)<?= $showSi ? ', giá sỉ áp dụng cho đại lý / khách sỉ' : '' ?>. Giá có thể thay đổi, vui lòng liên hệ để xác nhận trước khi đặt hàng<?= $co['phone'] !== '' ? ': ' . e($co['phone']) : '' ?>.</p>
    <?php if ($co['bank'] !== ''): ?><p class="note">Thanh toán chuyển khoản: <?= e($co['bank']) ?></p><?php endif; ?>
</div>
<script>document.getElementById('btnPrint').addEventListener('click', function () { window.print(); });</script>
</body>
</html>

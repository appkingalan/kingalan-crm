<?php
/** Phiếu nhập kho / Phiếu xuất kho (mẫu 01-VT / 02-VT), khổ A5 ngang. @var array $m @var list<array> $lines @var array $co @var string $who @var string $wh @var bool $money @var string $maker */
$in = (float) $m['qty'] >= 0 && $m['kind'] !== 'Xuất';
$d = strtotime((string) $m['move_date']);
$sum = 0.0;
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title><?= $in ? 'Phiếu nhập kho' : 'Phiếu xuất kho' ?> <?= e((string) $m['code']) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  @page { size: A5 landscape; margin: 8mm; }
  * { box-sizing: border-box; }
  body { font: 13px/1.45 "Be Vietnam Pro", Arial, sans-serif; color: #111; margin: 0; background: #e9ecf2; }
  .sheet { background: #fff; width: 210mm; min-height: 140mm; margin: 14px auto; padding: 9mm 11mm; box-shadow: 0 4px 24px rgba(0,0,0,.15); }
  .top { display: flex; justify-content: space-between; gap: 12px; }
  .top b { display: block; font-size: 14px; }
  .top small { display: block; color: #444; }
  .mau { text-align: center; font-size: 12px; }
  .mau i { display: block; color: #555; font-size: 11px; }
  h1 { text-align: center; font-size: 20px; margin: 8px 0 0; letter-spacing: .06em; }
  .sub { text-align: center; color: #333; margin-bottom: 8px; }
  .no { text-align: right; margin-top: -38px; margin-bottom: 14px; font-size: 12px; }
  .row { display: flex; gap: 6px; margin: 2px 0; }
  .row span { white-space: nowrap; }
  .row em { flex: 1; border-bottom: 1px dotted #888; font-style: normal; }
  table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 12px; }
  th, td { border: 1px solid #999; padding: 3px 6px; }
  th { background: #f3efe4; font-weight: 600; }
  td.n, th.n { text-align: right; white-space: nowrap; }
  td.c, th.c { text-align: center; }
  tfoot td { font-weight: 700; }
  .sign { display: grid; grid-template-columns: repeat(4, 1fr); text-align: center; margin-top: 12px; font-size: 12px; }
  .sign small { display: block; color: #666; margin-bottom: 48px; }
  .bar { width: 210mm; margin: 14px auto 0; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
  .bar a, .bar button { font: inherit; padding: 7px 10px; border-radius: 8px; border: 1px solid #b8862b; background: #fff; color: #6b4e12; text-decoration: none; cursor: pointer; }
  .bar .go { margin-left: auto; background: #b8862b; color: #fff; }
  @media screen and (max-width: 820px) { .bar, .sheet { width: auto; margin: 10px; } .sheet { padding: 14px; min-height: 0; overflow-x: auto; } .sign { grid-template-columns: repeat(2, 1fr); } .bar .go { margin-left: 0; } }
  @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; width: auto; min-height: 0; padding: 0; } .bar { display: none; } tr { break-inside: avoid; } }
</style>
</head>
<body>
<div class="bar">
    <a href="<?= e(url('ql', ['e' => 'stock_moves', 'id' => $m['id']])) ?>">‹ Về phiếu</a>
    <button class="go" type="button" id="btnPrint">In / Lưu PDF</button>
</div>
<div class="sheet">
    <div class="top">
        <div>
            <b><?= e($co['name']) ?></b>
            <?php if ($co['address'] !== ''): ?><small>Địa chỉ: <?= e($co['address']) ?></small><?php endif; ?>
        </div>
        <div class="mau"><b>Mẫu số <?= $in ? '01' : '02' ?> - VT</b><i>(Ban hành theo Thông tư số 133/2016/TT-BTC<br>ngày 26/08/2016 của Bộ Tài chính)</i></div>
    </div>
    <h1><?= $in ? 'PHIẾU NHẬP KHO' : 'PHIẾU XUẤT KHO' ?></h1>
    <div class="sub">Ngày <?= date('d', $d) ?> tháng <?= date('m', $d) ?> năm <?= date('Y', $d) ?></div>
    <div class="no">Số: <b><?= e((string) $m['code']) ?></b></div>
    <div class="row"><span><?= $in ? 'Họ và tên người giao / nhà cung cấp' : 'Họ và tên người nhận hàng' ?>:</span><em><?= e($who) ?>&nbsp;</em></div>
    <div class="row"><span>Theo chứng từ:</span><em><?= e((string) ($m['ref_doc'] ?? '')) ?>&nbsp;</em></div>
    <div class="row"><span><?= $in ? 'Nhập tại kho' : 'Xuất tại kho' ?>:</span><em><?= e($wh) ?>&nbsp;</em></div>
    <?php if (trim((string) ($m['note'] ?? '')) !== ''): ?><div class="row"><span>Lý do:</span><em><?= e((string) $m['note']) ?></em></div><?php endif; ?>
    <table>
        <thead><tr><th class="c">STT</th><th>Mã số</th><th>Tên hàng hoá</th><th class="c">ĐVT</th><th>Số lô / HSD</th><th class="n">Số lượng</th><?php if ($money): ?><th class="n">Đơn giá</th><th class="n">Thành tiền</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($lines as $i => $l): $q = abs((float) $l['qty']); $amt = $q * (float) $l['price']; $sum += $amt; ?>
            <tr><td class="c"><?= $i + 1 ?></td><td><?= e((string) $l['sku']) ?></td><td><?= e((string) $l['name']) ?></td><td class="c"><?= e((string) ($l['unit'] ?: '')) ?></td>
                <td><?= e(trim((string) $l['lot'] . ($l['expiry'] ? ' · ' . date('d/m/Y', strtotime((string) $l['expiry'])) : ''), ' ·')) ?></td><td class="n"><?= num($q) ?></td>
                <?php if ($money): ?><td class="n"><?= (float) $l['price'] > 0 ? num((float) $l['price']) : '' ?></td><td class="n"><?= $amt > 0 ? num($amt) : '' ?></td><?php endif; ?></tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td colspan="5" class="n">Cộng</td><td class="n"><?= num(array_sum(array_map(static fn ($l) => abs((float) $l['qty']), $lines))) ?></td><?php if ($money): ?><td></td><td class="n"><?= $sum > 0 ? num($sum) : '' ?></td><?php endif; ?></tr></tfoot>
    </table>
    <?php if ($money && $sum > 0): ?><div class="row" style="margin-top:6px"><span>Tổng số tiền (viết bằng chữ):</span><em><?= e(OrderPrint::words($sum)) ?></em></div><?php endif; ?>
    <div class="sign">
        <div><b>Người lập phiếu</b><small>(Ký, họ tên)</small><?= e($maker) ?></div>
        <div><b><?= $in ? 'Người giao hàng' : 'Người nhận hàng' ?></b><small>(Ký, họ tên)</small></div>
        <div><b>Thủ kho</b><small>(Ký, họ tên)</small></div>
        <div><b>Kế toán trưởng</b><small>(Ký, họ tên)</small></div>
    </div>
</div>
<script>document.getElementById('btnPrint').addEventListener('click', function () { window.print(); });</script>
</body>
</html>

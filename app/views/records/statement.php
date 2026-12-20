<?php
/** Biên bản đối chiếu công nợ khách hàng / đại lý (A4). @var array $c @var array $co @var string $from @var string $to @var float $open @var list<array> $orders @var list<array> $receipts @var float $close */
$sumT = array_sum(array_map(static fn ($o) => (float) $o['total'], $orders));
$sumR = array_sum(array_map(static fn ($r) => (float) $r['amount'], $receipts));
$d = static fn (string $s) => date('d/m/Y', strtotime($s));
$ncc = !empty($ncc); // đối chiếu với nhà cung cấp (đơn mua, tiền đã trả)
$route = $ncc ? 'cong-no-ncc' : 'cong-no-kh';
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Đối chiếu công nợ <?= e($c['name']) ?> <?= e($d($to)) ?></title>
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
  h1 { text-align: center; font-size: 19px; margin: 14px 0 2px; letter-spacing: .03em; }
  .sub { text-align: center; color: #555; margin-bottom: 12px; }
  h2 { font-size: 14px; margin: 14px 0 6px; color: #6b4e12; }
  .info { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 14px; margin-bottom: 8px; }
  .info span { color: #555; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #aaa; padding: 4px 7px; }
  th { background: #f3efe4; font-weight: 600; }
  td.n, th.n { text-align: right; white-space: nowrap; }
  td.c, th.c { text-align: center; }
  tfoot td { font-weight: 700; }
  .sum { margin-top: 12px; width: 60%; margin-left: auto; }
  .sum td { border: 0; padding: 3px 7px; }
  .sum tr.big td { font-size: 15px; font-weight: 700; border-top: 1px solid #999; }
  .note { margin-top: 10px; color: #333; }
  .sign { display: grid; grid-template-columns: 1fr 1fr; text-align: center; margin-top: 22px; }
  .sign small { display: block; color: #666; margin-bottom: 60px; }
  .bar { width: 210mm; margin: 14px auto 0; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
  .bar a, .bar button, .bar input { font: inherit; padding: 7px 10px; border-radius: 8px; border: 1px solid #b8862b; background: #fff; color: #6b4e12; text-decoration: none; }
  .bar button { cursor: pointer; }
  .bar .go { margin-left: auto; background: #b8862b; color: #fff; }
  @media screen and (max-width: 820px) { .bar, .sheet { width: auto; margin: 10px; } .sheet { padding: 14px; min-height: 0; overflow-x: auto; } .bar .go { margin-left: 0; } }
  @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; width: auto; min-height: 0; padding: 0; } .bar { display: none; } tr { break-inside: avoid; } }
</style>
</head>
<body>
<form class="bar" method="get" action="<?= e(url($route)) ?>">
    <input type="hidden" name="p" value="<?= e($route) ?>"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
    <a href="<?= e(url('ql', ['e' => $ncc ? 'suppliers' : 'customers', 'id' => $c['id']])) ?>">‹ Về <?= $ncc ? 'nhà cung cấp' : 'khách hàng' ?></a>
    <label>Từ <input type="date" name="tu" value="<?= e($from) ?>"></label>
    <label>Đến <input type="date" name="den" value="<?= e($to) ?>"></label>
    <button type="submit">Xem</button>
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
    <h1>BIÊN BẢN ĐỐI CHIẾU CÔNG NỢ</h1>
    <div class="sub">Từ ngày <?= e($d($from)) ?> đến ngày <?= e($d($to)) ?></div>
    <div class="info">
        <div><span><?= $ncc ? 'Nhà cung cấp' : 'Khách hàng' ?>:</span> <b><?= e($c['name']) ?></b></div>
        <div><span>Điện thoại:</span> <?= e((string) ($c['phone'] ?? '')) ?></div>
        <div style="grid-column:1/-1"><span>Địa chỉ:</span> <?= e(trim(implode(', ', array_filter([(string) ($c['address'] ?? ''), (string) ($c['province'] ?? '')])))) ?></div>
    </div>
    <h2>1. <?= $ncc ? 'Đơn mua hàng trong kỳ' : 'Đơn hàng trong kỳ' ?></h2>
    <table>
        <thead><tr><th class="c">#</th><th>Ngày</th><th>Số đơn</th><th class="n">Giá trị đơn</th><th class="n"><?= $ncc ? 'Đã trả' : 'Đã thanh toán' ?></th><th class="n">Còn nợ</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $i => $o): ?>
            <tr><td class="c"><?= $i + 1 ?></td><td><?= e($d((string) $o['order_date'])) ?></td><td><?= e((string) $o['code']) ?></td><td class="n"><?= num((float) $o['total']) ?></td><td class="n"><?= num((float) $o['paid']) ?></td><td class="n"><?= num((float) $o['total'] - (float) $o['paid']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$orders): ?><tr><td colspan="6" class="c">Không có <?= $ncc ? 'đơn mua' : 'đơn hàng' ?> trong kỳ.</td></tr><?php endif; ?>
        </tbody>
        <tfoot><tr><td colspan="3">Cộng</td><td class="n"><?= num($sumT) ?></td><td class="n"><?= num(array_sum(array_map(static fn ($o) => (float) $o['paid'], $orders))) ?></td><td class="n"><?= num(array_sum(array_map(static fn ($o) => (float) $o['total'] - (float) $o['paid'], $orders))) ?></td></tr></tfoot>
    </table>
    <h2>2. <?= $ncc ? 'Tiền đã trả nhà cung cấp trong kỳ' : 'Tiền đã nhận trong kỳ' ?></h2>
    <table>
        <thead><tr><th class="c">#</th><th>Ngày</th><th>Số phiếu</th><th>Diễn giải</th><th class="n">Số tiền</th></tr></thead>
        <tbody>
        <?php foreach ($receipts as $i => $r): ?>
            <tr><td class="c"><?= $i + 1 ?></td><td><?= e($d((string) $r['tx_date'])) ?></td><td><?= e((string) $r['code']) ?></td><td><?= e((string) $r['note']) ?></td><td class="n"><?= num((float) $r['amount']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$receipts): ?><tr><td colspan="5" class="c">Không có phiếu <?= $ncc ? 'chi' : 'thu' ?> trong kỳ.</td></tr><?php endif; ?>
        </tbody>
        <tfoot><tr><td colspan="4">Cộng</td><td class="n"><?= num($sumR) ?></td></tr></tfoot>
    </table>
    <table class="sum">
        <tr><td>Còn nợ các đơn trước <?= e($d($from)) ?></td><td class="n"><?= num($open) ?></td></tr>
        <tr><td>Còn nợ các đơn trong kỳ</td><td class="n"><?= num($close - $open) ?></td></tr>
        <tr class="big"><td><?= $ncc ? e($co['name']) . ' còn phải trả cuối kỳ' : 'Công nợ cuối kỳ còn phải thanh toán' ?></td><td class="n"><?= num($close) ?> đ</td></tr>
    </table>
    <p class="note">Bằng chữ: <?= e(OrderPrint::words($close)) ?>.</p>
    <?php if (!$ncc && $co['bank'] !== '' && $close > 0): ?><p class="note">Thanh toán chuyển khoản: <?= e($co['bank']) ?> · Nội dung: <?= e($c['name']) ?> thanh toán công nợ</p><?php endif; ?>
    <p class="note">Đề nghị quý <?= $ncc ? 'nhà cung cấp' : 'khách' ?> kiểm tra, xác nhận số liệu trên. Nếu có chênh lệch, vui lòng phản hồi trong 7 ngày kể từ ngày nhận biên bản.</p>
    <div class="sign">
        <div><b>Đại diện <?= $ncc ? 'nhà cung cấp' : 'khách hàng' ?></b><small>(Ký, ghi rõ họ tên)</small></div>
        <div><b>Đại diện <?= e($co['name']) ?></b><small>(Ký, ghi rõ họ tên)</small></div>
    </div>
</div>
<script>document.getElementById('btnPrint').addEventListener('click', function () { window.print(); });</script>
</body>
</html>

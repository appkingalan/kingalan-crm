<?php
/** Phiếu đếm kiểm kê in ra giấy (A4): đếm mù (ẩn tồn hệ thống) hoặc có tồn hệ thống. @var list<array> $rows @var array $co @var string $wn @var bool $blind @var int $wh */
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Phiếu đếm kiểm kê · <?= e($wn) ?> · <?= date('d/m/Y') ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  @page { size: A4; margin: 10mm; }
  * { box-sizing: border-box; }
  body { font: 12.5px/1.4 "Be Vietnam Pro", Arial, sans-serif; color: #111; margin: 0; background: #e9ecf2; }
  .sheet { background: #fff; width: 210mm; min-height: 280mm; margin: 14px auto; padding: 10mm; box-shadow: 0 4px 24px rgba(0,0,0,.15); }
  .top b { display: block; font-size: 14px; }
  .top small { color: #444; }
  h1 { text-align: center; font-size: 19px; margin: 10px 0 2px; letter-spacing: .04em; }
  .sub { text-align: center; color: #333; margin-bottom: 10px; }
  .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 16px; margin-bottom: 8px; }
  .meta em { display: inline-block; min-width: 60%; border-bottom: 1px dotted #888; font-style: normal; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #999; padding: 5px 6px; }
  th { background: #f3efe4; font-weight: 600; }
  td.n, th.n { text-align: right; white-space: nowrap; }
  td.c, th.c { text-align: center; }
  td.box { width: 24mm; }
  .sign { display: grid; grid-template-columns: repeat(3, 1fr); text-align: center; margin-top: 18px; }
  .sign small { display: block; color: #666; margin-bottom: 50px; }
  .bar { width: 210mm; margin: 14px auto 0; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
  .bar a, .bar button { font: inherit; padding: 7px 10px; border-radius: 8px; border: 1px solid #b8862b; background: #fff; color: #6b4e12; text-decoration: none; cursor: pointer; }
  .bar .go { margin-left: auto; background: #b8862b; color: #fff; }
  @media screen and (max-width: 820px) { .bar, .sheet { width: auto; margin: 10px; } .sheet { padding: 14px; min-height: 0; overflow-x: auto; } .bar .go { margin-left: 0; } }
  @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; width: auto; min-height: 0; padding: 0; } .bar { display: none; } tr { break-inside: avoid; } thead { display: table-header-group; } }
</style>
</head>
<body>
<div class="bar">
    <a href="<?= e(url('kiem-ke', array_filter(['kho' => $wh ?: null]))) ?>">‹ Về kiểm kê</a>
    <a href="<?= e(url('kiem-ke-in', array_filter(['kho' => $wh ?: null, 'ton' => $blind ? 1 : null]))) ?>"><?= $blind ? 'Hiện tồn hệ thống' : 'Đếm mù (ẩn tồn hệ thống)' ?></a>
    <button class="go" type="button" id="btnPrint">In phiếu đếm</button>
</div>
<div class="sheet">
    <div class="top"><b><?= e($co['name']) ?></b><?php if ($co['address'] !== ''): ?><small><?= e($co['address']) ?></small><?php endif; ?></div>
    <h1>PHIẾU ĐẾM KIỂM KÊ</h1>
    <div class="sub"><?= e($wn) ?> · in lúc <?= date('H:i d/m/Y') ?><?= $blind ? ' · đếm mù' : '' ?></div>
    <div class="meta">
        <div>Người đếm: <em>&nbsp;</em></div><div>Ngày đếm: <em>&nbsp;</em></div>
        <div>Người kiểm tra: <em>&nbsp;</em></div><div>Giờ bắt đầu / kết thúc: <em>&nbsp;</em></div>
    </div>
    <table>
        <thead><tr><th class="c">STT</th><th>SKU</th><th>Tên hàng</th><th class="c">ĐVT</th><?php if (!$blind): ?><th class="n">Tồn hệ thống</th><?php endif; ?><th class="c">Đếm thực tế</th><th>Ghi chú (lô, HSD, hàng lỗi…)</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $i => $r): ?>
            <tr><td class="c"><?= $i + 1 ?></td><td><?= e($r['sku']) ?></td><td><?= e($r['name']) ?></td><td class="c"><?= e($r['unit']) ?></td><?php if (!$blind): ?><td class="n"><?= e(StockCount::n((float) $r['system'])) ?></td><?php endif; ?><td class="box"></td><td></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7" class="c">Chưa có sản phẩm nào.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <p style="margin-top:8px;font-size:12px;color:#444">Đếm xong, nhập cột "Đếm thực tế" vào trang Kiểm kê kho trên CRM để tự tạo phiếu điều chỉnh cho phần chênh lệch.</p>
    <div class="sign">
        <div><b>Người đếm</b><small>(Ký, họ tên)</small></div>
        <div><b>Thủ kho</b><small>(Ký, họ tên)</small></div>
        <div><b>Quản lý / Kế toán</b><small>(Ký, họ tên)</small></div>
    </div>
</div>
<script>document.getElementById('btnPrint').addEventListener('click', function () { window.print(); });</script>
</body>
</html>

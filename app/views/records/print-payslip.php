<?php
/** Phiếu lương 1 tháng đã chốt (A5 dọc). @var array $s @var array $co */
$m = date('m/Y', strtotime($s['ym'] . '-01'));
$rows = [['Lương cơ bản', $s['salary'], ''], ['Ngày được trả', null, num($s['paid_days']) . '/' . num($s['std']) . ' ngày (có mặt ' . num($s['present']) . ', nghỉ phép ' . num($s['leave']) . ', vắng ' . num($s['absent']) . ')'],
    ['Lương ngày công', $s['base'], '']];
foreach ([['commission', 'Hoa hồng bán hàng', 1], ['allowance', 'Phụ cấp', 1], ['bonus', 'Thưởng', 1], ['late_fine', 'Phạt đi trễ (' . num($s['late']) . ' lần)', -1], ['deduction', 'Khấu trừ', -1], ['advance', 'Đã tạm ứng', -1]] as [$k, $l, $sg]) {
    if ((float) ($s[$k] ?? 0)) {
        $rows[] = [$l, $sg * (float) $s[$k], ''];
    }
}
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Phiếu lương <?= e($m) ?> <?= e((string) $s['name']) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  @page { size: A5; margin: 10mm; }
  * { box-sizing: border-box; }
  body { font: 13px/1.5 "Be Vietnam Pro", Arial, sans-serif; color: #111; margin: 0; background: #e9ecf2; }
  .sheet { background: #fff; width: 148mm; min-height: 200mm; margin: 14px auto; padding: 10mm; box-shadow: 0 4px 24px rgba(0,0,0,.15); }
  .top { border-bottom: 2px solid #b8862b; padding-bottom: 6px; }
  .top b { display: block; font-size: 14px; }
  .top small { display: block; color: #444; }
  h1 { text-align: center; font-size: 19px; margin: 12px 0 0; letter-spacing: .05em; }
  .sub { text-align: center; color: #333; margin-bottom: 10px; }
  .info div { margin: 2px 0; } .info span { color: #555; }
  table { width: 100%; border-collapse: collapse; margin-top: 8px; }
  td { border-bottom: 1px solid #ddd; padding: 5px 4px; }
  td.n { text-align: right; white-space: nowrap; }
  tr.net td { font-size: 15px; font-weight: 700; border-top: 2px solid #999; border-bottom: 0; }
  .note { margin-top: 8px; color: #333; }
  .sign { display: grid; grid-template-columns: 1fr 1fr; text-align: center; margin-top: 18px; font-size: 12px; }
  .sign small { display: block; color: #666; margin-bottom: 50px; }
  .bar { width: 148mm; margin: 14px auto 0; display: flex; gap: 8px; }
  .bar a, .bar button { font: inherit; padding: 7px 10px; border-radius: 8px; border: 1px solid #b8862b; background: #fff; color: #6b4e12; text-decoration: none; cursor: pointer; }
  .bar .go { margin-left: auto; background: #b8862b; color: #fff; }
  @media screen and (max-width: 600px) { .bar, .sheet { width: auto; margin: 10px; } .sheet { padding: 14px; min-height: 0; } }
  @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; width: auto; min-height: 0; padding: 0; } .bar { display: none; } }
</style>
</head>
<body>
<div class="bar"><a href="<?= e(url('bang-luong', ['thang' => $s['ym']])) ?>">‹ Về bảng lương</a><button class="go" type="button" id="btnPrint">In / Lưu PDF</button></div>
<div class="sheet">
    <div class="top"><b><?= e($co['name']) ?></b><?php if ($co['address'] !== ''): ?><small><?= e($co['address']) ?></small><?php endif; ?></div>
    <h1>PHIẾU LƯƠNG</h1>
    <div class="sub">Tháng <?= e($m) ?></div>
    <div class="info">
        <div><span>Họ và tên:</span> <b><?= e((string) $s['name']) ?></b></div>
        <?php if (($s['position'] ?? '') !== ''): ?><div><span>Chức vụ:</span> <?= e((string) $s['position']) ?></div><?php endif; ?>
        <div><span>Ngày chốt:</span> <?= e(date('d/m/Y', strtotime((string) $s['locked_at']))) ?></div>
    </div>
    <table>
        <?php foreach ($rows as [$l, $v, $t]): ?>
            <tr><td><?= e($l) ?></td><td class="n"><?= $v === null ? e($t) : ($v < 0 ? '−' . e(vnd(-$v)) : ($l === 'Lương cơ bản' || $l === 'Lương ngày công' ? '' : '+') . e(vnd($v))) ?></td></tr>
        <?php endforeach; ?>
        <tr class="net"><td>THỰC NHẬN</td><td class="n"><?= e(vnd((float) $s['net'])) ?></td></tr>
    </table>
    <p class="note">Bằng chữ: <?= e(OrderPrint::words((float) $s['net'])) ?>.</p>
    <?php if (trim((string) ($s['note'] ?? '')) !== ''): ?><p class="note">Ghi chú: <?= e((string) $s['note']) ?></p><?php endif; ?>
    <p class="note" style="font-size:12px;color:#555">Thắc mắc về phiếu lương, phản hồi bộ phận Nhân sự / Kế toán trong 3 ngày kể từ ngày nhận.</p>
    <div class="sign">
        <div><b>Người nhận</b><small>(Ký, họ tên)</small><?= e((string) $s['name']) ?></div>
        <div><b>Người lập</b><small>(Ký, họ tên)</small></div>
    </div>
</div>
<script>document.getElementById('btnPrint').addEventListener('click', function () { window.print(); });</script>
</body>
</html>

<?php
/** Phiếu nhặt hàng cho các đơn sàn đã chọn: tổng theo SKU, rồi từng nhóm đơn giống nhau. @var array $groups @var int $n @var array $user */
$sum = [];
foreach ($groups as $g) {
    foreach ($g['items'] as $k => $i) {
        $sum[$g['wh']][$k] ??= $i + ['total' => 0, 'orders' => 0];
        $sum[$g['wh']][$k]['total'] += $i['qty'] * count($g['units']);
        $sum[$g['wh']][$k]['orders'] += count($g['units']);
    }
}
ksort($sum);
$title = static fn (array $i): string => $i['name'] . ($i['model'] !== '' ? ' (' . $i['model'] . ')' : '');
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Phiếu nhặt hàng <?= date('d-m-Y H-i') ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  @page { size: A4; margin: 10mm; }
  * { box-sizing: border-box; }
  body { font: 13px/1.45 "Be Vietnam Pro", Arial, sans-serif; color: #111; margin: 0; background: #e9ecf2; }
  .sheet { background: #fff; max-width: 210mm; margin: 14px auto; padding: 10mm; }
  h1 { font-size: 20px; margin: 0; } h2 { font-size: 15px; margin: 18px 0 6px; }
  p { margin: 2px 0 0; color: #444; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #999; padding: 5px 7px; text-align: left; vertical-align: top; }
  th { background: #f3efe4; } tr { break-inside: avoid; }
  .n { text-align: right; white-space: nowrap; } td.n { font-weight: 700; font-size: 15px; }
  .ck { width: 34px; } .ids { font-size: 11.5px; color: #333; word-break: break-word; }
  .bar { max-width: 210mm; margin: 14px auto 0; text-align: right; }
  .bar button { font: inherit; padding: 8px 18px; border-radius: 8px; border: 0; background: #b8862b; color: #fff; cursor: pointer; }
  @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; max-width: none; } .bar { display: none; } }
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="print()">In phiếu</button></div>
<div class="sheet">
    <h1>Phiếu nhặt hàng</h1>
    <p><?= num($n) ?> đơn, <?= num(count($groups)) ?> nhóm · lập <?= date('H:i d/m/Y') ?> · <?= e($user['name'] ?? '') ?></p>
    <?php foreach ($sum as $wh => $items): uasort($items, static fn ($a, $b) => $b['total'] <=> $a['total']); ?>
    <h2><?= e((string) $wh) ?>: cần lấy</h2>
    <table><thead><tr><th class="ck">Lấy</th><th>Sản phẩm</th><th>SKU</th><th class="n">Số đơn</th><th class="n">Số lượng</th></tr></thead><tbody>
        <?php foreach ($items as $i): ?><tr><td></td><td><?= e($title($i)) ?></td><td><?= e($i['sku']) ?></td><td class="n"><?= num($i['orders']) ?></td><td class="n"><?= num($i['total']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <?php endforeach; ?>
    <h2>Đóng gói theo nhóm đơn giống nhau</h2>
    <table><thead><tr><th class="ck">Xong</th><th>Mỗi đơn gồm</th><th>Kho</th><th class="n">Số đơn</th><th>Mã đơn</th></tr></thead><tbody>
        <?php foreach ($groups as $g): ?><tr><td></td><td><?php foreach ($g['items'] as $i): ?><div><b><?= num($i['qty']) ?> x</b> <?= e($title($i)) ?></div><?php endforeach; ?></td><td><?= e($g['wh']) ?></td><td class="n"><?= num(count($g['units'])) ?></td><td class="ids"><?= e(implode(', ', array_merge(...array_column($g['units'], 'orders')))) ?></td></tr><?php endforeach; ?>
    </tbody></table>
</div>
</body>
</html>

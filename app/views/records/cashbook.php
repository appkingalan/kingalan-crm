<?php
/** Sổ quỹ (A4): thu chi theo tài khoản, luỹ kế. @var array $co @var string $acc @var string $from @var string $to @var array $book @var array $openings @var bool $canSet */
$d = static fn (string $s) => date('d/m/Y', strtotime($s));
$accLabel = $acc === '' ? 'Tất cả tài khoản' : $acc;
$missing = array_values(array_diff($acc === '' ? CashBook::ACCOUNTS : [$acc], array_keys($openings)));
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title>Sổ quỹ <?= e($accLabel) ?> <?= e($d($from)) ?> – <?= e($d($to)) ?></title>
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
  td.in { color: #16793a; } td.out { color: #b3261e; }
  tr.open td { background: #faf7ef; font-style: italic; }
  .bar select { font: inherit; padding: 7px 10px; border-radius: 8px; border: 1px solid #b8862b; background: #fff; color: #6b4e12; }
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
<form class="bar" method="get" action="<?= e(url('so-quy')) ?>">
    <input type="hidden" name="p" value="so-quy">
    <a href="<?= e(url('tai-chinh')) ?>#so-du-quy">‹ Về Tài chính</a>
    <select name="tk"><option value="">Tất cả tài khoản</option><?php foreach (CashBook::ACCOUNTS as $a): ?><option<?= $a === $acc ? ' selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select>
    <label>Từ <input type="date" name="tu" value="<?= e($from) ?>"></label>
    <label>Đến <input type="date" name="den" value="<?= e($to) ?>"></label>
    <button type="submit">Xem</button>
    <button class="go" type="button" id="btnPrint">In / Lưu PDF</button>
</form>
<?php if ($missing): ?>
<div class="bar" style="color:#8a5a00">Chưa khai số dư đầu cho: <?= e(implode(', ', $missing)) ?>. Số dư đang tính từ 0 cộng mọi phiếu đã ghi sổ.<?= $canSet ? ' Khai ở trang Tài chính, mục "Số dư quỹ".' : '' ?></div>
<?php endif; ?>
<div class="sheet">
    <div class="top">
        <img src="<?= e(asset('img/ka-mark.png')) ?>" alt="">
        <div>
            <b><?= e($co['name']) ?></b>
            <?php if ($co['address'] !== ''): ?><small><?= e($co['address']) ?></small><?php endif; ?>
            <small><?= e(implode(' · ', array_filter([$co['phone'] !== '' ? 'ĐT: ' . $co['phone'] : '', $co['tax'] !== '' ? 'MST: ' . $co['tax'] : '']))) ?></small>
        </div>
    </div>
    <h1>SỔ QUỸ</h1>
    <div class="sub"><?= e($accLabel) ?> · từ ngày <?= e($d($from)) ?> đến ngày <?= e($d($to)) ?></div>
    <table>
        <thead><tr><th>Ngày</th><th>Số phiếu</th><?= $acc === '' ? '<th>Tài khoản</th>' : '' ?><th>Diễn giải</th><th class="n">Thu</th><th class="n">Chi</th><th class="n">Tồn quỹ</th></tr></thead>
        <tbody>
        <tr class="open"><td><?= e($d($from)) ?></td><td></td><?= $acc === '' ? '<td></td>' : '' ?><td>Số dư đầu kỳ</td><td></td><td></td><td class="n"><b><?= num($book['open']) ?></b></td></tr>
        <?php foreach ($book['rows'] as $r): $txt = trim(implode(' · ', array_filter([(string) $r['category'], (string) $r['partner'], (string) $r['note']]))); ?>
            <tr<?= $r['kind'] === 'Đầu' ? ' class="open"' : '' ?>><td><?= e($d((string) $r['tx_date'])) ?></td>
                <td><?= $r['id'] ? '<a href="' . e(url('ql', ['e' => 'transactions', 'id' => $r['id']])) . '">' . e((string) $r['code']) . '</a>' : '' ?></td>
                <?= $acc === '' ? '<td>' . e((string) $r['account']) . '</td>' : '' ?>
                <td><?= e($txt) ?></td>
                <td class="n in"><?= $r['kind'] === 'Thu' ? num((float) $r['amount']) : ($r['kind'] === 'Đầu' ? '+' . num((float) $r['amount']) : '') ?></td>
                <td class="n out"><?= $r['kind'] === 'Chi' ? num((float) $r['amount']) : '' ?></td>
                <td class="n"><?= num((float) $r['balance']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$book['rows']): ?><tr><td colspan="<?= $acc === '' ? 7 : 6 ?>" class="c">Không có phiếu thu chi đã ghi sổ trong kỳ.</td></tr><?php endif; ?>
        </tbody>
        <tfoot><tr><td colspan="<?= $acc === '' ? 4 : 3 ?>">Cộng phát sinh</td><td class="n"><?= num($book['thu']) ?></td><td class="n"><?= num($book['chi']) ?></td><td class="n"><?= num($book['close']) ?></td></tr></tfoot>
    </table>
    <table class="sum">
        <tr><td>Tồn quỹ đầu kỳ</td><td class="n"><?= num($book['open']) ?></td></tr>
        <tr><td>Tổng thu trong kỳ</td><td class="n"><?= num($book['thu']) ?></td></tr>
        <tr><td>Tổng chi trong kỳ</td><td class="n"><?= num($book['chi']) ?></td></tr>
        <tr class="big"><td>Tồn quỹ cuối kỳ</td><td class="n"><?= num($book['close']) ?> đ</td></tr>
    </table>
    <p class="note">Chỉ tính phiếu "Đã ghi sổ"; phiếu chờ duyệt hoặc đã huỷ không vào sổ.</p>
    <div class="sign">
        <div><b>Thủ quỹ / Kế toán</b><small>(Ký, ghi rõ họ tên)</small></div>
        <div><b>Giám đốc</b><small>(Ký, ghi rõ họ tên)</small></div>
    </div>
</div>
<script>document.getElementById('btnPrint').addEventListener('click', function () { window.print(); });</script>
</body>
</html>

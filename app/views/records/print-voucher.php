<?php
/** Phiếu thu / Phiếu chi (theo mẫu 01-TT / 02-TT), khổ A5 ngang. @var array $t @var array $co @var string $who @var string $addr */
$thu = $t['kind'] === 'Thu';
$d = strtotime((string) $t['tx_date']);
$reason = trim((string) ($t['note'] ?? '')) !== '' ? (string) $t['note'] : (string) $t['category'];
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title><?= $thu ? 'Phiếu thu' : 'Phiếu chi' ?> <?= e((string) $t['code']) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  @page { size: A5 landscape; margin: 8mm; }
  * { box-sizing: border-box; }
  body { font: 13px/1.5 "Be Vietnam Pro", Arial, sans-serif; color: #111; margin: 0; background: #e9ecf2; }
  .sheet { background: #fff; width: 210mm; min-height: 140mm; margin: 14px auto; padding: 9mm 11mm; box-shadow: 0 4px 24px rgba(0,0,0,.15); }
  .top { display: flex; justify-content: space-between; gap: 12px; }
  .top b { display: block; font-size: 14px; }
  .top small { display: block; color: #444; }
  .mau { text-align: center; font-size: 12px; }
  .mau i { display: block; color: #555; font-size: 11px; }
  h1 { text-align: center; font-size: 20px; margin: 8px 0 0; letter-spacing: .06em; }
  .sub { text-align: center; color: #333; margin-bottom: 10px; }
  .no { text-align: right; margin-top: -40px; margin-bottom: 18px; font-size: 12px; }
  .row { display: flex; gap: 6px; margin: 3px 0; }
  .row span { white-space: nowrap; }
  .row b, .row em { flex: 1; border-bottom: 1px dotted #888; font-style: normal; }
  .sign { display: grid; grid-template-columns: repeat(5, 1fr); text-align: center; margin-top: 14px; font-size: 12px; }
  .sign small { display: block; color: #666; margin-bottom: 52px; }
  .foot { margin-top: 6px; font-size: 12px; }
  .bar { width: 210mm; margin: 14px auto 0; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
  .bar a, .bar button { font: inherit; padding: 7px 10px; border-radius: 8px; border: 1px solid #b8862b; background: #fff; color: #6b4e12; text-decoration: none; cursor: pointer; }
  .bar .go { margin-left: auto; background: #b8862b; color: #fff; }
  .warn { color: #b42318; font-weight: 600; text-align: center; margin: 4px 0; }
  @media screen and (max-width: 820px) { .bar, .sheet { width: auto; margin: 10px; } .sheet { padding: 14px; min-height: 0; } .sign { grid-template-columns: repeat(2, 1fr); } .bar .go { margin-left: 0; } }
  @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; width: auto; min-height: 0; padding: 0; } .bar { display: none; } }
</style>
</head>
<body>
<div class="bar">
    <a href="<?= e(url('ql', ['e' => 'transactions', 'id' => $t['id']])) ?>">‹ Về phiếu</a>
    <button class="go" type="button" id="btnPrint">In / Lưu PDF</button>
</div>
<div class="sheet">
    <div class="top">
        <div>
            <b><?= e($co['name']) ?></b>
            <?php if ($co['address'] !== ''): ?><small>Địa chỉ: <?= e($co['address']) ?></small><?php endif; ?>
            <?php if ($co['tax'] !== ''): ?><small>MST: <?= e($co['tax']) ?></small><?php endif; ?>
        </div>
        <div class="mau"><b>Mẫu số <?= $thu ? '01' : '02' ?> - TT</b><i>(Ban hành theo Thông tư số 133/2016/TT-BTC<br>ngày 26/08/2016 của Bộ Tài chính)</i></div>
    </div>
    <h1><?= $thu ? 'PHIẾU THU' : 'PHIẾU CHI' ?></h1>
    <div class="sub">Ngày <?= date('d', $d) ?> tháng <?= date('m', $d) ?> năm <?= date('Y', $d) ?></div>
    <div class="no">Số: <b><?= e((string) $t['code']) ?></b><br>Hình thức: <?= e((string) $t['account']) ?></div>
    <?php if ($t['status'] !== 'Đã ghi sổ'): ?><p class="warn">Phiếu đang ở trạng thái "<?= e((string) $t['status']) ?>"</p><?php endif; ?>
    <div class="row"><span>Họ và tên người <?= $thu ? 'nộp' : 'nhận' ?> tiền:</span><b><?= e($who) ?>&nbsp;</b></div>
    <div class="row"><span>Địa chỉ:</span><em><?= e($addr) ?>&nbsp;</em></div>
    <div class="row"><span>Lý do <?= $thu ? 'nộp' : 'chi' ?>:</span><em><?= e($reason) ?>&nbsp;</em></div>
    <div class="row"><span>Số tiền:</span><b><?= e(num((float) $t['amount'])) ?> đồng</b></div>
    <div class="row"><span>Viết bằng chữ:</span><em><?= e(OrderPrint::words((float) $t['amount'])) ?></em></div>
    <div class="row"><span>Kèm theo:</span><em>&nbsp;</em><span>chứng từ gốc.</span></div>
    <div class="sign">
        <div><b>Giám đốc</b><small>(Ký, họ tên, đóng dấu)</small></div>
        <div><b>Kế toán trưởng</b><small>(Ký, họ tên)</small></div>
        <div><b>Người lập phiếu</b><small>(Ký, họ tên)</small><?= e($maker) ?></div>
        <div><b>Người <?= $thu ? 'nộp' : 'nhận' ?> tiền</b><small>(Ký, họ tên)</small><?= e($who) ?></div>
        <div><b>Thủ quỹ</b><small>(Ký, họ tên)</small></div>
    </div>
    <p class="foot">Đã nhận đủ số tiền (viết bằng chữ): ...............................................................................................................</p>
</div>
<script>document.getElementById('btnPrint').addEventListener('click', function () { window.print(); });</script>
</body>
</html>

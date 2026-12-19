<?php
/** Báo giá / hoá đơn bán hàng / phiếu giao hàng (A5) cho 1 đơn; $po = đơn đặt hàng gửi nhà cung cấp ($c = NCC). @var array $o @var ?array $c @var array $co @var string $mau @var bool $admin */
$po = !empty($po);
$items = json_decode((string) ($o['items'] ?? ''), true) ?: [];
$sub = array_sum(array_map(static fn ($i) => (float) ($i['qty'] ?? 0) * (float) ($i['price'] ?? 0), $items));
$total = (float) $o['total'];
$paid = (float) ($o['paid'] ?? 0);
$due = max(0, $total - $paid);
$ship = $mau === 'giao-hang';
$quote = $mau === 'bao-gia';
$title = $po ? 'ĐƠN ĐẶT HÀNG' : ($ship ? 'PHIẾU GIAO HÀNG' : ($quote ? 'BÁO GIÁ' : 'HOÁ ĐƠN BÁN HÀNG'));
$wh = $po && !empty($o['warehouse_id']) ? Records::find('warehouses', (int) $o['warehouse_id']) : null;
$valid = date('d/m/Y', strtotime((string) $o['order_date'] . ' +15 day'));
$sales = Users::names()[$o['owner'] ?? ''] ?? '';
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<title><?= e($title . ' ' . $o['code']) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  @page { size: A5; margin: 10mm; }
  * { box-sizing: border-box; }
  body { font: 13px/1.45 "Be Vietnam Pro", Arial, sans-serif; color: #111; margin: 0; background: #e9ecf2; }
  .sheet { background: #fff; width: 148mm; min-height: 200mm; margin: 14px auto; padding: 10mm; box-shadow: 0 4px 24px rgba(0,0,0,.15); }
  .top { display: flex; gap: 12px; align-items: flex-start; border-bottom: 2px solid #b8862b; padding-bottom: 8px; }
  .top img { width: 46px; height: auto; }
  .top b { font-size: 15px; display: block; }
  .top small { display: block; color: #444; }
  h1 { text-align: center; font-size: 18px; margin: 12px 0 2px; letter-spacing: .04em; }
  .sub { text-align: center; color: #555; margin-bottom: 10px; }
  .info { display: grid; grid-template-columns: 1fr 1fr; gap: 2px 14px; margin-bottom: 10px; }
  .info div span { color: #555; }
  table { width: 100%; border-collapse: collapse; }
  th, td { border: 1px solid #999; padding: 4px 6px; vertical-align: top; }
  th { background: #f3efe4; font-weight: 600; }
  td.n, th.n { text-align: right; white-space: nowrap; }
  td.c, th.c { text-align: center; }
  .tot td { border: 0; padding: 2px 6px; }
  .tot tr.big td { font-weight: 700; font-size: 15px; border-top: 1px solid #999; }
  .words { margin: 6px 0 0; font-style: italic; }
  .sign { display: grid; grid-template-columns: repeat(<?= $ship ? 3 : 2 ?>, 1fr); text-align: center; margin-top: 18px; }
  .sign small { display: block; color: #666; margin-bottom: 52px; }
  .note { margin-top: 8px; color: #333; }
  .bar { width: 148mm; margin: 14px auto 0; display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }
  .bar a, .bar button { font: inherit; padding: 7px 12px; border-radius: 8px; border: 1px solid #b8862b; background: #fff; color: #6b4e12; text-decoration: none; cursor: pointer; }
  .bar .on { background: #b8862b; color: #fff; }
  .bar .go { margin-left: auto; background: #b8862b; color: #fff; }
  details { width: 148mm; margin: 8px auto; background: #fff; border-radius: 8px; padding: 8px 12px; }
  details form { display: grid; gap: 6px; margin-top: 8px; }
  details input { width: 100%; padding: 6px 8px; border: 1px solid #bbb; border-radius: 6px; font: inherit; }
  @media print { body { background: #fff; } .sheet { box-shadow: none; margin: 0; width: auto; min-height: 0; padding: 0; } .bar, details { display: none; } }
</style>
</head>
<body>
<div class="bar">
<?php if ($po): ?>
    <a href="<?= e(url('ql', ['e' => 'purchase_orders', 'id' => $o['id']])) ?>">‹ Về đơn mua</a>
<?php else: ?>
    <a href="<?= e(url('ql', ['e' => 'orders', 'id' => $o['id']])) ?>">‹ Về đơn</a>
    <a class="<?= $quote ? 'on' : '' ?>" href="<?= e(url('in-don', ['id' => $o['id'], 'mau' => 'bao-gia'])) ?>">Báo giá</a>
    <a class="<?= $ship || $quote ? '' : 'on' ?>" href="<?= e(url('in-don', ['id' => $o['id']])) ?>">Hoá đơn bán hàng</a>
    <a class="<?= $ship ? 'on' : '' ?>" href="<?= e(url('in-don', ['id' => $o['id'], 'mau' => 'giao-hang'])) ?>">Phiếu giao hàng</a>
<?php endif; ?>
    <button class="go" type="button" id="btnPrint">In / Lưu PDF</button>
</div>
<?php if ($admin && !$po): ?>
<details<?= ($co['address'] === '' && $co['phone'] === '') ? ' open' : '' ?>>
    <summary>Thông tin công ty in ở đầu phiếu (chỉ quản trị sửa)</summary>
    <form method="post" action="<?= e(url('in-don-luu')) ?>">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $o['id'] ?>"><input type="hidden" name="mau" value="<?= e($mau) ?>">
        <?php foreach (OrderPrint::FIELDS as $k => $label): ?>
            <label><?= e($label) ?><input name="<?= e($k) ?>" value="<?= e($co[$k]) ?>" maxlength="200"></label>
        <?php endforeach; ?>
        <button type="submit">Lưu thông tin công ty</button>
    </form>
</details>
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
    <h1><?= e($title) ?></h1>
    <div class="sub">Số: <b><?= e($o['code']) ?></b> · Ngày <?= e(date('d/m/Y', strtotime((string) $o['order_date']))) ?></div>
    <?php if ($po): ?>
    <div class="info">
        <div><span>Kính gửi:</span> <b><?= e($c['name'] ?? '—') ?></b></div>
        <div><span>Điện thoại:</span> <?= e($c['phone'] ?? '') ?></div>
        <?php if (!empty($c['contact'])): ?><div><span>Người liên hệ:</span> <?= e($c['contact']) ?></div><?php endif; ?>
        <div><span>Ngày cần giao:</span> <b><?= !empty($o['expected_date']) ? e(date('d/m/Y', strtotime((string) $o['expected_date']))) : 'thoả thuận' ?></b></div>
        <div style="grid-column:1/-1"><span>Giao đến:</span> <?= e(trim(($wh['name'] ?? '') . (!empty($wh['address']) ? ' – ' . $wh['address'] : '')) ?: ($co['address'] !== '' ? $co['address'] : '—')) ?></div>
        <div><span>Người đặt:</span> <?= e($sales) ?></div>
    </div>
    <?php else: ?>
    <div class="info">
        <div><span>Khách hàng:</span> <b><?= e($c['name'] ?? '—') ?></b></div>
        <div><span>Điện thoại:</span> <?= e($c['phone'] ?? '') ?></div>
        <div style="grid-column:1/-1"><span>Địa chỉ:</span> <?= e(trim(implode(', ', array_filter([$c['address'] ?? '', $c['province'] ?? ''])))) ?></div>
        <?php if (trim((string) ($c['tax_code'] ?? '')) !== ''): ?><div style="grid-column:1/-1"><span>Đơn vị / MST:</span> <?= e(trim((string) ($c['invoice_name'] ?? '')) ?: (string) $c['name']) ?> · <?= e((string) $c['tax_code']) ?></div><?php endif; ?>
        <div><span>Kênh bán:</span> <?= e($o['channel'] ?? '') ?></div>
        <?php if (!$po && !$quote && (!empty($o['carrier']) || !empty($o['tracking_no']))): ?><div><span>Vận chuyển:</span> <?= e(trim(($o['carrier'] ?? '') . ' ' . ($o['tracking_no'] ?? ''))) ?></div><?php endif; ?>
        <div><span>Nhân viên bán:</span> <?= e($sales) ?></div>
    </div>
    <?php endif; ?>
    <table>
        <thead><tr><th class="c">#</th><th>Sản phẩm</th><th class="n">SL</th><?php if (!$ship): ?><th class="n">Đơn giá</th><th class="n">Thành tiền</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($items as $k => $i): ?>
            <tr><td class="c"><?= $k + 1 ?></td><td><?= e((string) ($i['name'] ?? '')) ?></td><td class="n"><?= num((float) ($i['qty'] ?? 0)) ?></td>
                <?php if (!$ship): ?><td class="n"><?= num((float) ($i['price'] ?? 0)) ?></td><td class="n"><?= num((float) ($i['qty'] ?? 0) * (float) ($i['price'] ?? 0)) ?></td><?php endif; ?></tr>
        <?php endforeach; ?>
        <?php if (!$items): ?><tr><td colspan="<?= $ship ? 3 : 5 ?>" class="c">Đơn chưa có dòng sản phẩm.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <table class="tot" style="margin-top:6px">
        <?php if (!$ship): ?>
            <tr><td class="n" style="width:70%">Cộng tiền hàng</td><td class="n"><?= num($sub) ?></td></tr>
            <?php $kmName = !empty($o['promo_id']) ? (Records::options('promotions')[(int) $o['promo_id']] ?? '') : ''; ?>
            <?php if ((float) ($o['discount'] ?? 0) > 0): ?><tr><td class="n">Chiết khấu<?= $kmName !== '' && (float) ($o['promo_amount'] ?? 0) > 0 ? ' (gồm khuyến mãi "' . e($kmName) . '" ' . num((float) $o['promo_amount']) . ')' : '' ?></td><td class="n">- <?= num((float) $o['discount']) ?></td></tr><?php endif; ?>
            <?php if ($kmName !== '' && (float) ($o['promo_amount'] ?? 0) <= 0): ?><tr><td class="n">Khuyến mãi</td><td class="n"><?= e($kmName) ?></td></tr><?php endif; ?>
            <?php if ((float) $o['shipping'] > 0): ?><tr><td class="n">Phí vận chuyển</td><td class="n"><?= num((float) $o['shipping']) ?></td></tr><?php endif; ?>
            <tr class="big"><td class="n">TỔNG CỘNG</td><td class="n"><?= num($total) ?> đ</td></tr>
            <?php if ($paid > 0 && !$quote && !$po): ?><tr><td class="n">Đã thanh toán</td><td class="n"><?= num($paid) ?></td></tr><?php endif; ?>
        <?php endif; ?>
        <?php if (!$quote && !$po): ?><tr class="big"><td class="n" style="width:70%"><?= $ship ? 'TIỀN THU KHI GIAO (COD)' : 'CÒN PHẢI THU' ?></td><td class="n"><?= num($due) ?> đ</td></tr><?php endif; ?>
    </table>
    <p class="words">Bằng chữ: <?= e(OrderPrint::words($ship ? $due : $total)) ?>.</p>
    <?php if ($po): ?><p class="note">Đề nghị quý nhà cung cấp xác nhận số lượng, đơn giá và ngày giao. Hàng giao kèm hoá đơn / phiếu xuất ghi số đơn <b><?= e($o['code']) ?></b>.</p><?php endif; ?>
    <?php if ($quote): ?><p class="note"><?= (float) $o['discount'] > 0 ? 'Giá đã gồm chiết khấu nêu trên. ' : '' ?>Báo giá có hiệu lực đến hết ngày <b><?= e($valid) ?></b>. Vui lòng xác nhận để chúng tôi giao hàng.</p><?php endif; ?>
    <?php if (!$ship && !$po && $co['bank'] !== '' && $due > 0): ?><p class="note">Chuyển khoản: <?= e($co['bank']) ?> · Nội dung: <?= e($o['code']) ?></p><?php endif; ?>
    <?php if (!empty($o['note'])): ?><p class="note">Ghi chú: <?= e((string) $o['note']) ?></p><?php endif; ?>
    <?php if ($ship && !empty($o['delivery_date'])): ?><p class="note"><b>Ngày hẹn giao:</b> <?= e(date('d/m/Y', strtotime((string) $o['delivery_date']))) ?></p><?php endif; ?>
    <?php if ($ship && trim((string) ($c['alert_note'] ?? '')) !== ''): ?><p class="note"><b>Lưu ý giao hàng:</b> <?= e((string) $c['alert_note']) ?></p><?php endif; ?>
    <?php if ($po): ?>
    <div class="sign">
        <div><b>Nhà cung cấp xác nhận</b><small>(Ký, ghi rõ họ tên)</small></div>
        <div><b>Người đặt hàng</b><small>(Ký, ghi rõ họ tên)</small><?= e($sales) ?></div>
    </div>
    <?php else: ?>
    <div class="sign">
        <div><b><?= $quote ? 'Khách hàng xác nhận' : 'Người mua / nhận hàng' ?></b><small>(Ký, ghi rõ họ tên)</small></div>
        <?php if ($ship): ?><div><b>Người giao hàng</b><small>(Ký, ghi rõ họ tên)</small></div><?php endif; ?>
        <div><b><?= $quote ? 'Người báo giá' : 'Người bán hàng' ?></b><small>(Ký, ghi rõ họ tên)</small><?= e($sales) ?></div>
    </div>
    <?php endif; ?>
</div>
<script>document.getElementById('btnPrint').addEventListener('click', function () { window.print(); });</script>
</body>
</html>

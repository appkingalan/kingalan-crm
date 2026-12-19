<?php
// Hoá đơn VAT: khách có MST => đơn mới "Cần xuất"; nhập số HĐ => "Đã xuất"; danh sách chờ; thông tin chép cho kế toán.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION['user'] = ['username' => $u, 'name' => 'Inv', 'role' => '', 'initials' => 'I'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
Records::list('customers', [], 1);
Records::list('orders', [], 1);
$pdo->exec("DELETE FROM ka_orders WHERE note = 'INVT test'");
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'INVT %'");
[$c1] = Records::save('customers', ['name' => 'INVT Cty A', 'kind' => 'Doanh nghiệp', 'tax_code' => '0312345678', 'invoice_name' => 'Công ty TNHH INVT A', 'address' => '1 Lê Lợi, Q1', 'invoice_email' => 'ketoan@invt.vn', 'status' => 'Đang hoạt động']);
[$c2] = Records::save('customers', ['name' => 'INVT Khách lẻ', 'kind' => 'Khách lẻ', 'status' => 'Đang hoạt động']);
$pid = (int) (Records::query('SELECT id FROM ka_products ORDER BY id LIMIT 1')[0]['id'] ?? 0);
$items = ['product_id' => [$pid], 'qty' => ['2'], 'price' => ['50000']];
$_SESSION['ka_cost_ok'] = $_SESSION['ka_credit_ok'] = true;
[$o1, $e1] = Records::save('orders', ['customer_id' => (string) $c1, 'items' => $items, 'order_date' => date('Y-m-d'), 'status' => 'Mới', 'paid' => '100000', 'note' => 'INVT test']);
[$o2, $e2] = Records::save('orders', ['customer_id' => (string) $c2, 'items' => $items, 'order_date' => date('Y-m-d'), 'status' => 'Mới', 'paid' => '100000', 'note' => 'INVT test']);
$ok($e1 === null && $e2 === null, 'orders saved ' . $e1 . $e2);
$r1 = Records::find('orders', (int) $o1);
$r2 = Records::find('orders', (int) $o2);
$ok($r1['vat_invoice'] === 'Cần xuất' && $r2['vat_invoice'] === 'Không cần', 'MST customer -> Cần xuất, retail -> Không cần');
$p = array_column(Invoices::pending(500), 'code');
$ok(in_array($r1['code'], $p, true) && !in_array($r2['code'], $p, true), 'pending list');
$t = Invoices::text($r1);
$ok(str_contains($t, 'Công ty TNHH INVT A') && str_contains($t, '0312345678') && str_contains($t, 'ketoan@invt.vn') && str_contains($t, ' × 2 × 50.000') && str_contains($t, '100.000'), 'copy text: ' . str_replace("\n", ' | ', $t));
$ok(Records::setField('orders', (int) $o1, 'invoice_no', '0000123', 'hoá đơn') === null && Records::setField('orders', (int) $o1, 'vat_invoice', 'Đã xuất', 'hoá đơn') === null, 'set invoice no');
$ok(!in_array($r1['code'], array_column(Invoices::pending(500), 'code'), true), 'leaves pending after Đã xuất');
// Lưu qua form với số hoá đơn => tự Đã xuất + ngày hôm nay
$in = Records::find('orders', (int) $o2);
[, $e3] = Records::save('orders', ['customer_id' => (string) $c2, 'items' => $items, 'order_date' => date('Y-m-d'), 'status' => 'Mới', 'paid' => '100000', 'note' => 'INVT test', 'vat_invoice' => 'Không cần', 'invoice_no' => ' 88 '], (int) $o2);
$r2 = Records::find('orders', (int) $o2);
$ok($e3 === null && $r2['vat_invoice'] === 'Đã xuất' && $r2['invoice_no'] === '88' && $r2['invoice_date'] === date('Y-m-d'), 'form save with number -> Đã xuất, date today');
$pdo->exec("DELETE FROM ka_orders WHERE note = 'INVT test'");
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'INVT %'");
echo $fails ? "INVOICES FAIL\n" : "INVOICES OK\n";
exit($fails ? 1 : 0);

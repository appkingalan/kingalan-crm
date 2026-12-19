<?php
// Gộp nhà cung cấp trùng: chuyển đơn mua + phiếu kho, điền ô trống, NCC bị gộp vào Thùng rác.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION = ['user' => ['username' => $u, 'name' => 'SD', 'role' => 'admin', 'initials' => 'S']];
$pdo = Records::pdo();
foreach (['suppliers', 'purchase_orders', 'stock_moves'] as $e) { Records::rows($e, ['limit' => 1]); }
$pdo->exec("DELETE FROM ka_suppliers WHERE name LIKE 'SDT %'");
$pdo->exec("INSERT INTO ka_suppliers (name, phone) VALUES ('SDT Bông Việt', '0911 000 111')");
$keep = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO ka_suppliers (name, phone, email, pay_days) VALUES ('SDT bong viet', '+84911000111', 'ncc@example.com', 30)");
$dup = (int) $pdo->lastInsertId();
$g = array_values(array_filter(SupplierDedupe::groups(200), static fn ($g) => in_array($dup, array_map(static fn ($r) => (int) $r['id'], $g['rows']), true)))[0] ?? null;
$ok($g !== null && count($g['rows']) === 2, 'group found: ' . ($g['why'] ?? ''));
$pdo->prepare("INSERT INTO ka_purchase_orders (code, supplier_id, order_date, status, total) VALUES ('SDT-PO1', ?, CURDATE(), 'Nháp', 100000)")->execute([$dup]);
$po = (int) $pdo->lastInsertId();
$td = array_values(array_filter(Today::items(), static fn ($i) => $i['key'] === 'ncc-trung'))[0] ?? null;
$ok($td !== null && str_contains($td['link'], 'ncc-trung'), 'Today item: ' . ($td['label'] ?? 'none'));
$ans = (string) AiOffline::answer('nhà cung cấp nào bị trùng');
$ok(str_contains($ans, 'SDT bong viet') && str_contains($ans, 'ncc-trung'), 'AI supplier dupes: ' . mb_substr($ans, 0, 90));
$ok(SupplierDedupe::merge($keep, $dup) === null, 'merge ok');
$ok((int) Records::query('SELECT supplier_id FROM ka_purchase_orders WHERE id = ?', [$po])[0]['supplier_id'] === $keep, 'PO moved');
$k = Records::find('suppliers', $keep);
$ok($k['email'] === 'ncc@example.com' && (int) $k['pay_days'] === 30, 'empty fields filled');
$ok(!Records::find('suppliers', $dup), 'dup trashed');
$pdo->exec("DELETE FROM ka_purchase_orders WHERE id = $po");
$pdo->exec("DELETE FROM ka_suppliers WHERE name LIKE 'SDT %'");
$pdo->exec("DELETE FROM ka_trash WHERE entity = 'suppliers' AND record_id = $dup");
exit($fails ? 1 : 0);

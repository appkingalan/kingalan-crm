<?php
// Gộp sản phẩm trùng mã: chuyển phiếu kho, dòng đơn bán / mua, điền ô trống, sản phẩm bị gộp vào Thùng rác.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$u = (string) Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'];
$_SESSION = ['user' => ['username' => $u, 'name' => 'PD', 'role' => 'admin', 'initials' => 'P']];
$pdo = Records::pdo();
foreach (['products', 'stock_moves', 'orders', 'purchase_orders', 'warehouses'] as $e) { Records::rows($e, ['limit' => 1]); }
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'PDT%'");
$pdo->exec("INSERT INTO ka_products (sku, name, status, price) VALUES ('PDT1', 'PDT giữ', 'Đang bán', NULL)");
$keep = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO ka_products (sku, name, tiktok_sku, status, price, barcode) VALUES ('PDT1-OLD', 'PDT cũ', 'pdt1', 'Ngừng', 45000, '8939999000017')");
$dup = (int) $pdo->lastInsertId();
$g = array_values(array_filter(ProductDedupe::groups(200), static fn ($g) => in_array($keep, array_map(static fn ($r) => (int) $r['id'], $g['rows']), true)))[0] ?? null;
$ok($g !== null && count($g['rows']) === 2 && (int) $g['rows'][0]['id'] === $keep, 'group found, selling product first');
$pdo->prepare("INSERT INTO ka_stock_moves (product_id, kind, qty, move_date) VALUES (?, 'Nhập', 7, CURDATE())")->execute([$dup]);
$mv = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO ka_orders (code, order_date, status, total, items) VALUES ('PDT-DH1', CURDATE(), 'Mới', 90000, ?)")
    ->execute([json_encode([['product_id' => $dup, 'name' => 'PDT cũ', 'qty' => 2, 'price' => 45000]], JSON_UNESCAPED_UNICODE)]);
$oid = (int) $pdo->lastInsertId();
$ans = (string) AiOffline::answer('có sản phẩm nào trùng mã không');
$ok(str_contains($ans, 'PDT1-OLD') && str_contains($ans, 'sp-trung'), 'AI product dupes: ' . mb_substr($ans, 0, 100));
$ok(ProductDedupe::merge($keep, $dup) === null, 'merge ok');
$ok((int) Records::scalar('SELECT product_id FROM ka_stock_moves WHERE id = ?', [$mv]) === $keep, 'stock move moved');
$it = json_decode((string) (Records::query('SELECT items FROM ka_orders WHERE id = ?', [$oid])[0]['items'] ?? ''), true);
$ok((int) ($it[0]['product_id'] ?? 0) === $keep && ($it[0]['name'] ?? '') === 'PDT cũ', 'order line moved, unicode kept');
$k = Records::find('products', $keep);
$ok((float) $k['price'] === 45000.0 && $k['tiktok_sku'] === 'pdt1' && $k['barcode'] === '8939999000017', 'empty fields filled from dup');
$ok(!Records::find('products', $dup) && (int) Records::scalar("SELECT COUNT(*) FROM ka_trash WHERE entity = 'products' AND record_id = ?", [$dup]) === 1, 'dup moved to trash');
$pdo->exec("DELETE FROM ka_stock_moves WHERE id = $mv");
$pdo->exec("DELETE FROM ka_orders WHERE id = $oid");
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'PDT%'");
$pdo->exec("DELETE FROM ka_trash WHERE entity = 'products' AND record_id = $dup");
exit($fails ? 1 : 0);

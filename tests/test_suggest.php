<?php
// Gợi ý khi nhập: giá trị đã dùng của cột chữ (hay dùng nhất trước), 34 tỉnh cho khách hàng.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$d = Records::def('products');
$ok(($d['fields']['category']['suggest'] ?? null) === 'db' && (Records::def('customers')['fields']['province']['suggest'] ?? []) === Regions::PROVINCES, 'fields configured');
$pdo = Records::pdo();
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'SGT%'");
foreach ([['SGT1', 'Zz Bông'], ['SGT2', 'Zz Bông'], ['SGT3', 'Zz Kem']] as [$c, $cat]) {
    $pdo->prepare("INSERT INTO ka_products (sku, name, category) VALUES (?, ?, ?)")->execute([$c, 'SGT ' . $c, $cat]);
}
$u = Records::used($d, 'category');
$ok(in_array('Zz Bông', $u, true) && in_array('Zz Kem', $u, true) && array_search('Zz Bông', $u, true) < array_search('Zz Kem', $u, true), 'distinct, most used first');
$ok(Records::used($d, 'nope') === [] && Records::used($d, 'category`; DROP') === [], 'unknown / unsafe column');
$pdo->exec("DELETE FROM ka_products WHERE sku LIKE 'SGT%'");
echo $fails ? "SUGGEST FAIL\n" : "SUGGEST OK\n";
exit($fails ? 1 : 0);

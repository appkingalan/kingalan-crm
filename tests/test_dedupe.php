<?php
// Khách hàng trùng: nhóm theo SĐT chuẩn hoá / cùng tên; gộp chuyển đơn, cơ hội, phiếu, CSKH, bình luận; khách bị gộp vào Thùng rác.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $ids = array_column(Records::query("SELECT id FROM ka_customers WHERE name LIKE 'DDT%'"), 'id');
    if ($ids) {
        $in = implode(',', array_map('intval', $ids));
        foreach (Dedupe::REFS as $t) { $pdo->exec("DELETE FROM $t WHERE customer_id IN ($in)"); }
        $pdo->exec("DELETE FROM ka_comments WHERE entity = 'customers' AND record_id IN ($in)");
        $pdo->exec("DELETE FROM ka_customers WHERE id IN ($in)");
    }
};
$clean();
$pdo->exec("INSERT INTO ka_customers (name, phone, email, note) VALUES ('DDT Lan', '0901 234 567', NULL, 'khách sỉ'), ('DDT Lan Anh', '+84901234567', 'lan@x.vn', 'thích bông'), ('DDT Minh Châu', '', NULL, NULL), ('ddt minh chau', '0911222333', NULL, NULL), ('DDT Hùng', '0922000111', NULL, NULL), ('DDT  Hùng', '0933000111', NULL, NULL)");
$id = array_column(Records::query("SELECT id, name FROM ka_customers WHERE name LIKE 'DDT%' ORDER BY id"), 'id');
[$a, $b, $c, $d, $e, $f] = array_map('intval', $id);
$g = array_values(array_filter(Dedupe::groups(500), static fn ($g) => str_contains($g['rows'][0]['name'], 'DDT') || str_contains($g['rows'][0]['name'], 'ddt')));
$why = array_column($g, 'why');
$ok(count($g) === 2, 'two groups (phone + name), different-phone same name skipped: ' . implode(' | ', $why));
$ok(str_contains($why[0], '0901234567') && count($g[0]['rows']) === 2, 'phone group normalises +84 / spaces');
$ok(str_contains($why[1], 'Cùng tên') && count($g[1]['rows']) === 2, 'name group folds accents/case');
$pdo->prepare("INSERT INTO ka_deals (name, value, stage, customer_id) VALUES ('DDT deal', 1000, 'Tiếp cận', ?)")->execute([$b]);
$pdo->prepare("INSERT INTO ka_comments (entity, record_id, username, body) VALUES ('customers', ?, 'hoang', 'DDT ghi chú')")->execute([$b]);
$ok(Dedupe::merge($a, $a) !== null, 'merge into itself refused');
$ok(Dedupe::merge($a, $b) === null, 'merge ok');
$k = Records::find('customers', $a);
$ok($k['email'] === 'lan@x.vn', 'empty email filled from dup');
$ok(str_contains((string) $k['note'], 'khách sỉ') && str_contains((string) $k['note'], '[Gộp từ DDT Lan Anh] thích bông'), 'notes combined');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_deals WHERE customer_id = ?", [$a]) === 1, 'deal moved');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_comments WHERE entity = 'customers' AND record_id = ?", [$a]) === 1, 'comment moved');
$ok(Records::find('customers', $b) === null, 'dup moved to trash');
$log = Records::query("SELECT summary FROM ka_activity WHERE entity = 'customers' AND record_id = ? ORDER BY id DESC LIMIT 1", [$a])[0]['summary'] ?? '';
$ok(str_contains($log, 'Gộp khách trùng'), 'activity logged');
$clean();
echo $fails ? "DEDUPE FAIL\n" : "DEDUPE OK\n";
exit($fails ? 1 : 0);

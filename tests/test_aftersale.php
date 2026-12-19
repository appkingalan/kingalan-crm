<?php
// Hỏi thăm sau mua: khách mua lần đầu, đơn đã giao 3–7 ngày => 1 việc cho người bán; khách cũ / đơn mới giao / đã có việc thì bỏ qua.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::list('tasks', [], 1);
$admin = Records::query("SELECT username FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")[0]['username'];
$keep = Settings::get('aftersale_sent');
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'Hỏi thăm sau mua: AST%'");
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'AST'");
    $pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'AST%'");
};
$clean();
$now = strtotime('today 09:00');
$pdo->prepare("INSERT INTO ka_customers (name, phone, owner) VALUES ('AST mới', '0911222333', ?), ('AST cũ', '', ?)")->execute([$admin, $admin]);
$cNew = (int) $pdo->query("SELECT id FROM ka_customers WHERE name = 'AST mới'")->fetchColumn();
$cOld = (int) $pdo->query("SELECT id FROM ka_customers WHERE name = 'AST cũ'")->fetchColumn();
$ins = $pdo->prepare("INSERT INTO ka_orders (code, customer_id, order_date, items, total, status, owner, note, updated_at) VALUES (?, ?, ?, ?, 100000, ?, ?, 'AST', ?)");
$it = json_encode([['product_id' => 0, 'name' => 'Serum AST', 'qty' => 2, 'price' => 50000]]);
$ago = static fn (int $d) => date('Y-m-d H:i:s', strtotime("-$d day", $now));
$ins->execute(['AST-1', $cNew, date('Y-m-d', strtotime('-6 day', $now)), $it, 'Đã giao', $admin, $ago(4)]);   // cần hỏi thăm
$ins->execute(['AST-2', $cOld, date('Y-m-d', strtotime('-60 day', $now)), $it, 'Đã giao', $admin, $ago(50)]); // đơn cũ của khách cũ
$ins->execute(['AST-3', $cOld, date('Y-m-d', strtotime('-6 day', $now)), $it, 'Đã giao', $admin, $ago(4)]);   // khách cũ => bỏ
$ins->execute(['AST-4', $cNew, date('Y-m-d', strtotime('-1 day', $now)), $it, 'Đang giao', $admin, $ago(1)]);  // chưa giao
$due = array_column(array_filter(AfterSale::due($now), static fn ($o) => str_starts_with($o['code'], 'AST')), 'code');
$ok($due === ['AST-1'], 'only first-time buyer delivered 3–7 days ago: ' . json_encode($due));
Settings::set('aftersale_sent', '');
$r = AfterSale::cron($now);
$t = Records::query("SELECT * FROM ka_tasks WHERE title LIKE 'Hỏi thăm sau mua: AST%'");
$ok(count($t) === 1 && $t[0]['assignee'] === $admin && str_contains((string) $t[0]['description'], '0911222333') && str_contains((string) $t[0]['description'], 'Serum AST'), 'task created with phone + items');
$ok(AfterSale::cron($now + 60) === [], 'once per day');
Settings::set('aftersale_sent', '');
AfterSale::cron($now + 120);
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE title LIKE 'Hỏi thăm sau mua: AST%'") === 1, 'no duplicate task for same order');
Settings::set('aftersale_sent', (string) $keep);
$clean();
echo $fails ? "AFTERSALE FAIL\n" : "AFTERSALE OK\n";
exit($fails ? 1 : 0);

<?php
// @nhắc tên trong bình luận: tìm tài khoản, thông báo riêng, hiển thị @Tên.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$u = Records::query("SELECT username, name FROM users WHERE active = 1 ORDER BY id LIMIT 2");
[$a, $b] = [$u[0], $u[1] ?? $u[0]];
$ok(Records::mentions("Nhờ @{$a['username']} và @" . strtoupper($b['username']) . ". xem, mail x@{$a['username']}.com, @khongcoai") === array_values(array_unique([$a['username'], $b['username']])), 'mentions: case-insensitive, trailing dot, skips emails and unknown');
$html = Records::commentHtml("Gửi @{$a['username']} <script>");
$ok(str_contains($html, '<b class="mention">@' . e($a['name']) . '</b>') && str_contains($html, '&lt;script&gt;'), 'html: escaped + mention bold with name');
$ok(Records::mentionText("ok @{$a['username']}") === 'ok @' . $a['name'], 'notification text uses name');
$pdo->exec("INSERT INTO ka_tasks (title, status) VALUES ('MENT test', 'Cần làm')");
$tid = (int) $pdo->lastInsertId();
$before = (int) Records::scalar('SELECT COUNT(*) FROM ka_notifications WHERE username = ?', [$b['username']]);
Records::addComment('tasks', $tid, "Nhờ @{$b['username']} kiểm tra giúp");
$n = Records::query('SELECT body FROM ka_notifications WHERE username = ? ORDER BY id DESC LIMIT 1', [$b['username']])[0]['body'] ?? '';
$ok((int) Records::scalar('SELECT COUNT(*) FROM ka_notifications WHERE username = ?', [$b['username']]) === $before + 1 && str_contains($n, 'nhắc bạn') && str_contains($n, '@' . $b['name']), 'mentioned user notified once: ' . $n);
$pdo->exec("DELETE FROM ka_comments WHERE entity = 'tasks' AND record_id = $tid");
$pdo->exec("DELETE FROM ka_tasks WHERE id = $tid");
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%MENT test%'");
echo $fails ? "MENTIONS FAIL\n" : "MENTIONS OK\n";
exit($fails ? 1 : 0);

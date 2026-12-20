<?php
// Thông báo trùng nội dung chưa đọc trong 12 giờ: không thêm dòng mới, chỉ đưa tin cũ lên đầu.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$u = 'ntd_user';
$pdo->prepare('DELETE FROM ka_notifications WHERE username = ?')->execute([$u]);
$n = static fn (): int => (int) Records::scalar('SELECT COUNT(*) FROM ka_notifications WHERE username = ?', [$u]);
Notify::send($u, 'bell', 'NTD tin A', '/a');
Notify::send($u, 'bell', 'NTD tin A', '/a2');
$ok($n() === 1 && Records::query('SELECT link FROM ka_notifications WHERE username = ?', [$u])[0]['link'] === '/a2', 'same unread message kept once, link refreshed');
Notify::send($u, 'bell', 'NTD tin B');
$ok($n() === 2, 'different message added');
$pdo->prepare('UPDATE ka_notifications SET read_at = NOW() WHERE username = ?')->execute([$u]);
Notify::send($u, 'bell', 'NTD tin A', '/a');
$ok($n() === 3, 'after reading, same message comes again');
$pdo->prepare("UPDATE ka_notifications SET created_at = ? WHERE username = ? AND read_at IS NULL")->execute([date('Y-m-d H:i:s', time() - 13 * 3600), $u]);
Notify::send($u, 'bell', 'NTD tin A', '/a');
$ok($n() === 4, 'older than 12h: new row');
$pdo->prepare('DELETE FROM ka_notifications WHERE username = ?')->execute([$u]);
echo $fails ? "NOTIFY DEDUPE FAIL\n" : "NOTIFY DEDUPE OK\n";
exit($fails ? 1 : 0);

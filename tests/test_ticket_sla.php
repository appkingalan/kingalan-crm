<?php
// Hạn xử lý yêu cầu hỗ trợ theo ưu tiên; quá hạn => báo người xử lý 1 lần, chưa giao => quản trị; đã xử lý thì thôi.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$keep = Settings::get('ticket_late_sent');
$clean = static function () use ($pdo): void { $pdo->exec("DELETE FROM ka_tickets WHERE title LIKE 'TST %'"); $pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%\"TST %'"); };
$clean();
Settings::set('ticket_late_sent', '');
$now = strtotime('2026-12-19 15:00');
$ins = $pdo->prepare("INSERT INTO ka_tickets (title, priority, status, assignee, created_at) VALUES (?, ?, ?, ?, ?)");
$ins->execute(['TST khẩn quá', 'Khẩn cấp', 'Mới', 'hoang', '2026-12-19 10:00:00']);      // hạn 14:00 => trễ 1h
$ins->execute(['TST thường chưa', 'Bình thường', 'Mới', 'hoang', '2026-12-19 09:00:00']); // hạn mai 09:00
$ins->execute(['TST thấp quá chưa giao', 'Thấp', 'Đang xử lý', null, '2026-12-15 09:00:00']); // hạn 18/12 09:00
$ins->execute(['TST xong', 'Khẩn cấp', 'Đã xử lý', 'hoang', '2026-12-18 09:00:00']);
$late = array_values(array_filter(TicketSla::late($now), static fn ($t) => str_starts_with($t['title'], 'TST')));
$ok(array_column($late, 'title') === ['TST thấp quá chưa giao', 'TST khẩn quá'] && $late[1]['late_h'] === 1, 'late list ordered by due: ' . json_encode(array_column($late, 'title'), JSON_UNESCAPED_UNICODE));
$m = array_filter(TicketSla::cron($now), static fn ($x) => str_contains($x, '"TST'));
$ok(count(array_filter($m, static fn ($x) => str_starts_with($x, 'hoang: ') && str_contains($x, 'TST khẩn quá'))) === 1 && count(array_filter($m, static fn ($x) => str_contains($x, 'chưa giao người xử lý'))) >= 1, 'notify assignee / admins');
$ok(!array_filter(TicketSla::cron($now + 600), static fn ($x) => str_contains($x, '"TST')), 'no repeat');
$row = Records::query("SELECT due FROM (" . "SELECT " . TicketSla::dueSql() . " due, t.title FROM ka_tickets t) x WHERE title = 'TST khẩn quá'")[0] ?? [];
$ok(($row['due'] ?? '') === '2026-12-19 14:00:00', 'due sql 4h for urgent');
$ok(isset(Records::def('tickets')['virtual']['due']), 'list column Hạn xử lý');
$clean();
Settings::set('ticket_late_sent', $keep);
echo $fails ? "TICKETSLA FAIL\n" : "TICKETSLA OK\n";
exit($fails ? 1 : 0);

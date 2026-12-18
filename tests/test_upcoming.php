<?php
// Nhắc lịch sắp tới + booking KOL + nhập kết quả KOL, mỗi mục nhắc 1 lần.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$now = strtotime('today 10:00');
$admin = Records::query("SELECT username FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")[0]['username'];
$pdo->exec("DELETE FROM ka_events WHERE title LIKE 'UP test%'");
$pdo->exec("DELETE FROM ka_kol_bookings WHERE title LIKE 'UP test%'");
$pdo->exec("DELETE FROM ka_kols WHERE name = 'UP KOL'");
$pdo->prepare("INSERT INTO ka_events (title, start_at, kind, created_by) VALUES ('UP test họp', ?, 'Họp', ?), ('UP test xa', ?, 'Họp', ?)")
    ->execute([date('Y-m-d H:i:s', $now + 20 * 60), $admin, date('Y-m-d H:i:s', $now + 5 * 3600), $admin]);
$pdo->prepare("INSERT INTO ka_kols (name) VALUES ('UP KOL')")->execute();
$kid = (int) $pdo->lastInsertId();
$b = $pdo->prepare("INSERT INTO ka_kol_bookings (kol_id, title, air_at, status, created_by) VALUES (?, ?, ?, ?, ?)");
$b->execute([$kid, 'UP test live sắp', date('Y-m-d H:i:s', $now + 90 * 60), 'Đã xác nhận', $admin]);
$b->execute([$kid, 'UP test live qua', date('Y-m-d H:i:s', $now - 2 * 86400), 'Đã xác nhận', $admin]);
Settings::set('up_sent', null);
$m = implode("\n", Upcoming::cron($now));
$ok(str_contains($m, 'UP test họp') && !str_contains($m, 'UP test xa'), 'event 30 min ahead only');
$ok(str_contains($m, 'UP test live sắp') && str_contains($m, 'UP KOL'), 'KOL airing within 2h');
$ok(str_contains($m, 'Nhập kết quả buổi KOL UP KOL "UP test live qua"'), 'asks to fill KOL results after airing');
$ok(Upcoming::cron($now + 300) === [], 'each reminder once');
$pdo->exec("DELETE FROM ka_events WHERE title LIKE 'UP test%'");
$pdo->exec("DELETE FROM ka_kol_bookings WHERE title LIKE 'UP test%'");
$pdo->exec("DELETE FROM ka_kols WHERE name = 'UP KOL'");
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%UP test%'");
Settings::set('up_sent', null);
echo $fails ? "UPCOMING FAIL\n" : "UPCOMING OK\n";
exit($fails ? 1 : 0);

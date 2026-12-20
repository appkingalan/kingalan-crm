<?php
// Booking KOL: hoàn thành chưa có số liệu / trùng lịch cùng KOL => nhắc 1 lần, Lưu lần 2 vẫn lưu.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$_SESSION = ['user' => ['username' => 'tkb_admin', 'name' => 'TKB', 'role' => 'admin', 'initials' => 'T']];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$_POST['e'] = 'kol_bookings';
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_kol_bookings WHERE title LIKE 'TKB %'");
    $pdo->exec("DELETE FROM ka_kols WHERE name = 'TKB KOL'");
};
$clean();
$pdo->exec("INSERT INTO ka_kols (name, commission) VALUES ('TKB KOL', 10)");
$kid = (string) $pdo->lastInsertId();
$at = date('Y-m-d H:i', strtotime('tomorrow 20:00'));
[$b1, $e] = Records::save('kol_bookings', ['kol_id' => $kid, 'title' => 'TKB live 1', 'air_at' => $at, 'status' => 'Đã xác nhận']);
$ok($b1 > 0 && $e === null, 'first booking saved');
[$b2, $e] = Records::save('kol_bookings', ['kol_id' => $kid, 'title' => 'TKB live 2', 'air_at' => date('Y-m-d H:i', strtotime($at) + 3600), 'status' => 'Lên kế hoạch']);
$ok(!$b2 && str_contains((string) $e, 'TKB live 1'), 'clash within 2h warned');
[$b2, $e] = Records::save('kol_bookings', ['kol_id' => $kid, 'title' => 'TKB live 2', 'air_at' => date('Y-m-d H:i', strtotime($at) + 3600), 'status' => 'Lên kế hoạch']);
$ok($b2 > 0 && $e === null, 'second save goes through');
[$b3, $e] = Records::save('kol_bookings', ['kol_id' => $kid, 'title' => 'TKB live 3', 'air_at' => date('Y-m-d H:i', strtotime($at) + 5 * 3600), 'status' => 'Lên kế hoạch']);
$ok($b3 > 0 && $e === null, 'no clash 5h later');
$row = Records::find('kol_bookings', $b1);
$in = ['kol_id' => $kid, 'title' => 'TKB live 1', 'air_at' => $at, 'status' => 'Hoàn thành'];
[, $e] = Records::save('kol_bookings', $in, $b1);
$ok(str_contains((string) $e, 'chưa có Số đơn'), 'done without results warned');
$ok(Records::find('kol_bookings', $b1)['status'] === 'Đã xác nhận', 'not saved yet');
[, $e] = Records::save('kol_bookings', $in + ['orders' => '12', 'revenue' => '3000000'], $b1);
$ok($e === null && Records::find('kol_bookings', $b1)['status'] === 'Hoàn thành', 'done with results saves directly');
$clean();
$_SESSION = [];
echo $fails ? "KOL BOOKING FAIL\n" : "KOL BOOKING OK\n";
exit($fails ? 1 : 0);

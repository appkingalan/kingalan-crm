<?php
// Thông báo nghỉ Tết Dương lịch: mỗi tài khoản đúng 1 tin dù chạy nhiều lần; ngày 1/1/2027 không phải ngày làm việc.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$ok(!Attendance::workday('2027-01-01') && Attendance::workday('2026-12-31') && Attendance::workday('2027-01-04'), '1/1/2027 is a company day off');
if (date('Y-m-d') <= '2027-01-01') {
    $pdo = Records::pdo();
    foreach (['hn_a' => 1, 'hn_b' => 1, 'hn_off' => 0] as $u => $on) {
        $pdo->prepare('DELETE FROM users WHERE username = ?')->execute([$u]);
        Users::create($u, "Người $u", 'matkhau123', 'Nhân viên', 'staff');
        $pdo->prepare('UPDATE users SET active = ? WHERE username = ?')->execute([$on, $u]);
    }
    $run = static function (): array { exec(escapeshellarg(PHP_BINARY) . ' -d date.timezone=Asia/Ho_Chi_Minh ' . escapeshellarg(__DIR__ . '/../bin/thong-bao-nghi.php') . ' 2>&1', $o, $rc); return [$rc, implode("\n", $o)]; };
    $n = static fn (string $u): int => (int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE 'THÔNG BÁO NGHỈ TẾT DƯƠNG LỊCH 2027%'", [$u]);
    [$rc, $o] = $run();
    $ok($rc === 0 && $n('hn_a') === 1 && $n('hn_b') === 1 && $n('hn_off') === 0, 'every active account gets it: ' . $o);
    $ok(!str_contains($o, 'Người hn_'), 'no names in the public log');
    $pdo->exec("UPDATE ka_notifications SET read_at = NOW() WHERE username = 'hn_a'");
    [$rc, $o] = $run();
    $ok($rc === 0 && $n('hn_a') === 1 && $n('hn_b') === 1, 'second run sends nothing: ' . $o);
    $pdo->exec("DELETE FROM users WHERE username IN ('hn_a', 'hn_b', 'hn_off')");
    $pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%NGHỈ TẾT DƯƠNG LỊCH 2027%' OR body LIKE 'Thông báo nghỉ Tết Dương lịch:%'");
}
echo $fails ? "HOLIDAY NOTICE FAIL\n" : "HOLIDAY NOTICE OK\n";
exit($fails ? 1 : 0);

<?php
// Việc hôm nay: phỏng vấn hôm nay + ứng viên đã qua ngày phỏng vấn mà chưa ghi kết quả.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$_SESSION = ['user' => ['username' => 'tdpv_admin', 'name' => 'TDPV', 'role' => 'admin', 'initials' => 'T']];
$pdo = Records::pdo();
$pdo->exec("DELETE FROM ka_candidates WHERE name LIKE 'TDPV %'");
[$rec] = Records::save('recruitments', ['position' => 'TDPV Vị trí', 'title' => 'TDPV Vị trí', 'quantity' => '1']);
$now = strtotime(date('Y-m-d') . ' 08:00:00');
$base = static function () use ($now): array {
    foreach (Today::items($now) as $it) {
        if ($it['key'] === 'phong-van') {
            return $it;
        }
    }
    return ['n' => 0, 'label' => '', 'tone' => ''];
};
$b = $base();
[$c1] = Records::save('candidates', ['name' => 'TDPV Một', 'recruitment_id' => (string) $rec, 'stage' => 'Hẹn phỏng vấn', 'interview_at' => date('Y-m-d', $now) . 'T14:30']);
$it = $base();
$ok($it['n'] === $b['n'] + 1 && str_contains($it['label'], 'phỏng vấn hôm nay'), 'today interview counted');
[$c2] = Records::save('candidates', ['name' => 'TDPV Hai', 'recruitment_id' => (string) $rec, 'stage' => 'Hẹn phỏng vấn', 'interview_at' => date('Y-m-d', $now - 2 * 86400) . 'T09:00']);
$it = $base();
$ok($it['n'] === $b['n'] + 2 && str_contains($it['label'], 'chưa ghi kết quả') && $it['tone'] === 'red', 'past interview without result flagged red');
$pdo->prepare("UPDATE ka_candidates SET stage = 'Loại' WHERE id = ?")->execute([$c2]);
$ok($base()['n'] === $b['n'] + 1, 'result recorded clears it');
$td = static function (string $k) use ($now): int {
    foreach (Today::items($now) as $it) {
        if ($it['key'] === $k) {
            return $it['n'];
        }
    }
    return 0;
};
$t0 = $td('tuyen-dung');
$pdo->prepare("UPDATE ka_recruitments SET status = 'Đang nhận hồ sơ', deadline = ?, hired = 0, quantity = 2 WHERE id = ?")->execute([date('Y-m-d', $now - 86400), (int) $rec]);
$ok($td('tuyen-dung') === $t0 + 1, 'overdue open recruitment counted');
[$c3] = Records::save('candidates', ['name' => 'TDPV Ba', 'recruitment_id' => (string) $rec, 'stage' => 'Mới']);
$pdo->prepare('UPDATE ka_candidates SET created_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', $now - 5 * 86400), $c3]);
$ok($td('tuyen-dung') === $t0 + 2, 'untouched new candidate counted');
$pdo->exec("DELETE FROM ka_candidates WHERE name LIKE 'TDPV %'");
$pdo->prepare('DELETE FROM ka_recruitments WHERE id = ?')->execute([(int) $rec]);
echo $fails ? "TODAY INTERVIEW FAIL\n" : "TODAY INTERVIEW OK\n";
exit($fails ? 1 : 0);

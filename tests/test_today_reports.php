<?php
// Việc hôm nay: vướng mắc / đề xuất nhân sự gửi lên > 1 ngày chưa xử lý, hoặc quá hạn cần xử lý.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$_SESSION = ['user' => ['username' => 'tdbc_admin', 'name' => 'TDBC', 'role' => 'admin', 'initials' => 'T']];
$pdo = Records::pdo();
$pdo->exec("DELETE FROM ka_work_reports WHERE title LIKE 'TDBC %'");
$now = time();
$get = static function () use ($now): array {
    foreach (Today::items($now) as $it) {
        if ($it['key'] === 'bao-cao') {
            return $it;
        }
    }
    return ['n' => 0, 'tone' => ''];
};
$b = $get()['n'];
$ins = $pdo->prepare('INSERT INTO ka_work_reports (report_date, kind, title, status, due_date, created_at, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)');
$ins->execute([date('Y-m-d'), 'Vướng mắc cần hỗ trợ', 'TDBC vướng mới', 'Mới', null, date('Y-m-d H:i:s', $now - 3600), 'x']);
$ok($get()['n'] === $b, 'fresh issue (< 1 day) not flagged yet');
$ins->execute([date('Y-m-d'), 'Vướng mắc cần hỗ trợ', 'TDBC vướng cũ', 'Mới', null, date('Y-m-d H:i:s', $now - 2 * 86400), 'x']);
$ok($get()['n'] === $b + 1, 'old unhandled issue flagged');
$ins->execute([date('Y-m-d'), 'Báo việc / tiến độ', 'TDBC quá hạn', 'Đã xem', date('Y-m-d', $now - 86400), date('Y-m-d H:i:s', $now - 3600), 'x']);
$it = $get();
$ok($it['n'] === $b + 2 && $it['tone'] === 'red', 'past due report flagged red');
$ins->execute([date('Y-m-d'), 'Báo cáo cuối ngày', 'TDBC cuối ngày', 'Mới', null, date('Y-m-d H:i:s', $now - 3 * 86400), 'x']);
$pdo->exec("UPDATE ka_work_reports SET status = 'Đã xử lý' WHERE title = 'TDBC vướng cũ'");
$ok($get()['n'] === $b + 1, 'daily report ignored, handled issue cleared');
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'TDBC %'");
$tb = static function () use ($now): int {
    foreach (Today::items($now) as $it) {
        if ($it['key'] === 'viec-cho-duyet') {
            return $it['n'];
        }
    }
    return 0;
};
$t0 = $tb();
$pdo->prepare("INSERT INTO ka_tasks (title, status, assignee, created_by, updated_at) VALUES ('TDBC chờ duyệt', 'Chờ duyệt', 'tdbc_nv', 'tdbc_sep', ?)")->execute([date('Y-m-d H:i:s', $now - 2 * 86400)]);
$ok($tb() === $t0 + 1, 'task waiting approval > 1 day listed');
Settings::set('up_sent', null);
$m = implode("\n", Upcoming::cron(strtotime('today 09:00')));
$ok(str_contains($m, 'tdbc_sep: ') && str_contains($m, 'TDBC chờ duyệt'), 'creator reminded to approve');
$_SESSION = ['user' => ['username' => 'tdbc_sep', 'name' => 'Sếp', 'role' => 'staff', 'initials' => 'S']];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$ok(str_contains((string) AiOffline::answer('có gì chờ tôi duyệt không', true), 'TDBC chờ duyệt'), 'AI lists tasks waiting my approval');
$_SESSION = ['user' => ['username' => 'tdbc_admin', 'name' => 'TDBC', 'role' => 'admin', 'initials' => 'T']];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%TDBC%'");
Settings::set('up_sent', null);
$pdo->exec("DELETE FROM ka_contents WHERE title LIKE 'TDBC %'");
$nd = static function () use ($now): array {
    foreach (Today::items($now) as $it) {
        if ($it['key'] === 'noi-dung') {
            return $it;
        }
    }
    return ['n' => 0, 'tone' => ''];
};
$c0 = $nd()['n'];
$ci = $pdo->prepare('INSERT INTO ka_contents (title, stage, publish_at, channel) VALUES (?, ?, ?, ?)');
$ci->execute(['TDBC trễ', 'Đã lên lịch', date('Y-m-d H:i:s', $now - 5 * 3600), 'TikTok']);
$ci->execute(['TDBC chờ duyệt gấp', 'Chờ duyệt', date('Y-m-d H:i:s', $now + 3 * 3600), 'TikTok']);
$ci->execute(['TDBC đã đăng', 'Đã đăng', date('Y-m-d H:i:s', $now - 5 * 3600), 'TikTok']);
$ci->execute(['TDBC xa', 'Chờ duyệt', date('Y-m-d H:i:s', $now + 5 * 86400), 'TikTok']);
$it = $nd();
$ok($it['n'] === $c0 + 2 && $it['tone'] === 'red', 'late + soon-approval contents listed, posted / far ones ignored');
$pdo->exec("DELETE FROM ka_contents WHERE title LIKE 'TDBC %'");
$a = (string) AiOffline::answer('có vướng mắc nào chưa xử lý không', true);
$ok(str_contains($a, 'TDBC quá hạn') && str_contains($a, 'QUÁ HẠN') && str_contains($a, 'TDBC vướng mới') && !str_contains($a, 'TDBC vướng cũ'), 'AI lists open issues, overdue marked, handled hidden');
$ok(!in_array('work_reports', (AiOffline::answer('đề xuất chờ duyệt', true) !== null ? AiOffline::$used : []), true), 'approval question not hijacked');
$pdo->exec("DELETE FROM ka_work_reports WHERE title LIKE 'TDBC %'");
echo $fails ? "TODAY REPORTS FAIL\n" : "TODAY REPORTS OK\n";
exit($fails ? 1 : 0);

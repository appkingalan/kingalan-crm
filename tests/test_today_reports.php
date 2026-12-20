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
$ti = static function (string $k) use ($now): array {
    foreach (Today::items($now) as $it) {
        if ($it['key'] === $k) {
            return $it;
        }
    }
    return ['n' => 0, 'tone' => ''];
};
$pdo->exec("DELETE FROM ka_projects WHERE name LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_design_requests WHERE title LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_campaigns WHERE name LIKE 'TDBC %'");
$p0 = $ti('du-an')['n'];
$pi = $pdo->prepare('INSERT INTO ka_projects (name, deadline, progress, status) VALUES (?, ?, ?, ?)');
$pi->execute(['TDBC quá hạn', date('Y-m-d', $now - 2 * 86400), 50, 'Chậm tiến độ']);
$pi->execute(['TDBC sắp hạn', date('Y-m-d', $now + 86400), 30, 'Đúng tiến độ']);
$pi->execute(['TDBC sắp hạn gần xong', date('Y-m-d', $now + 86400), 90, 'Đúng tiến độ']);
$pi->execute(['TDBC xong', date('Y-m-d', $now - 2 * 86400), 100, 'Hoàn thành']);
$it = $ti('du-an');
$ok($it['n'] === $p0 + 2 && $it['tone'] === 'red', 'overdue + at-risk projects listed, done / nearly-done ignored');
$d0 = $ti('thiet-ke')['n'];
$di = $pdo->prepare('INSERT INTO ka_design_requests (title, deadline, status, updated_at) VALUES (?, ?, ?, ?)');
$di->execute(['TDBC tk trễ', date('Y-m-d', $now - 86400), 'Đang làm', date('Y-m-d H:i:s', $now)]);
$di->execute(['TDBC tk chờ', null, 'Chờ duyệt', date('Y-m-d H:i:s', $now - 2 * 86400)]);
$di->execute(['TDBC tk xong', date('Y-m-d', $now - 86400), 'Hoàn thành', date('Y-m-d H:i:s', $now)]);
$ok($ti('thiet-ke')['n'] === $d0 + 2, 'late + waiting design requests listed');
$k0 = $ti('chien-dich')['n'];
$ki = $pdo->prepare('INSERT INTO ka_campaigns (name, end_date, budget, spend, status) VALUES (?, ?, ?, ?, ?)');
$ki->execute(['TDBC cd hết hạn', date('Y-m-d', $now - 86400), 1000000, 500000, 'Đang chạy']);
$ki->execute(['TDBC cd vượt', null, 1000000, 1500000, 'Đang chạy']);
$ki->execute(['TDBC cd xong', date('Y-m-d', $now - 86400), 1000000, 1500000, 'Hoàn thành']);
$it = $ti('chien-dich');
$ok($it['n'] === $k0 + 2 && $it['tone'] === 'red', 'ended / over-budget running campaigns listed');
$pdo->prepare("UPDATE ka_projects SET owner = 'tdbc_sep' WHERE name = 'TDBC sắp hạn'")->execute();
$pdo->prepare("INSERT INTO ka_design_requests (title, deadline, status, assignee) VALUES ('TDBC tk hôm nay', ?, 'Đang làm', 'tdbc_nv')")->execute([date('Y-m-d', $now)]);
$pdo->prepare("INSERT INTO ka_campaigns (name, end_date, status, owner) VALUES ('TDBC cd hôm nay', ?, 'Đang chạy', 'tdbc_sep')")->execute([date('Y-m-d', $now)]);
Settings::set('up_sent', null);
$m = implode("\n", Upcoming::cron(strtotime('today 09:00')));
$ok(str_contains($m, 'tdbc_nv: Hạn giao thiết kế hôm nay: "TDBC tk hôm nay"'), 'designer reminded on due day');
$ok(str_contains($m, 'tdbc_sep: Dự án "TDBC sắp hạn" còn 1 ngày'), 'project owner reminded before deadline');
$ok(str_contains($m, 'tdbc_sep: Chiến dịch "TDBC cd hôm nay" kết thúc hôm nay'), 'campaign owner reminded on end day');
$ok(!str_contains(implode("\n", Upcoming::cron(strtotime('today 09:10'))), 'TDBC'), 'reminders sent once');
$a = (string) AiOffline::answer('chiến dịch nào vượt ngân sách', true);
$ok(str_contains($a, 'TDBC cd vượt') && str_contains($a, 'VƯỢT NGÂN SÁCH') && str_contains($a, 'ĐÃ QUA NGÀY KẾT THÚC') && !str_contains($a, 'TDBC cd xong'), 'AI lists running campaigns with over-budget / ended flags');
$a = (string) AiOffline::answer('thiết kế nào đang trễ', true);
$ok(str_contains($a, 'TDBC tk trễ') && str_contains($a, 'QUÁ HẠN') && !str_contains($a, 'TDBC tk xong'), 'AI lists open design requests');
$pdo->exec("DELETE FROM ka_goals WHERE name LIKE 'TDBC %'");
$g0 = $ti('muc-tieu')['n'];
$gi = $pdo->prepare('INSERT INTO ka_goals (name, target, current, deadline, status) VALUES (?, ?, ?, ?, ?)');
$gi->execute(['TDBC mt trễ', 100, 40, date('Y-m-d', $now - 86400), 'Chậm tiến độ']);
$gi->execute(['TDBC mt sắp', 100, 50, date('Y-m-d', $now + 7 * 86400), 'Đúng tiến độ']);
$gi->execute(['TDBC mt sắp ổn', 100, 90, date('Y-m-d', $now + 7 * 86400), 'Đúng tiến độ']);
$gi->execute(['TDBC mt đạt', 100, 120, date('Y-m-d', $now - 86400), 'Đúng tiến độ']);
$it = $ti('muc-tieu');
$ok($it['n'] === $g0 + 2 && $it['tone'] === 'red', 'late + behind goals listed, on-track / reached ignored');
$a = (string) AiOffline::answer('tiến độ mục tiêu chiến lược', true);
$ok(str_contains($a, 'TDBC mt trễ') && str_contains($a, '40/100') && str_contains($a, 'QUÁ HẠN'), 'AI lists goals with progress');
$pdo->exec("DELETE FROM ka_goals WHERE name LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_kol_bookings WHERE title LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_kols WHERE name = 'TDBC KOL'");
$pdo->prepare("INSERT INTO ka_kols (name, commission) VALUES ('TDBC KOL', 10)")->execute();
$kid = (int) $pdo->lastInsertId();
$bi = $pdo->prepare('INSERT INTO ka_kol_bookings (kol_id, title, air_at, status, revenue, commission_paid) VALUES (?, ?, ?, ?, ?, ?)');
$bi->execute([$kid, 'TDBC sắp live', date('Y-m-d H:i:s', $now + 86400), 'Lên kế hoạch', null, null]);
$bi->execute([$kid, 'TDBC chưa kết quả', date('Y-m-d H:i:s', $now - 3 * 86400), 'Đã xác nhận', null, null]);
$bi->execute([$kid, 'TDBC nợ hoa hồng', date('Y-m-d H:i:s', $now - 5 * 86400), 'Hoàn thành', 10000000, 400000]);
$bi->execute([$kid, 'TDBC huỷ', date('Y-m-d H:i:s', $now - 3 * 86400), 'Đã huỷ', null, null]);
$it = $ti('kol');
$ok($it['tone'] === 'red' && str_contains($it['label'], 'chưa xác nhận') && str_contains($it['label'], 'chưa nhập kết quả') && str_contains($it['label'], 'hoa hồng KOL còn nợ'), 'KOL bookings: unconfirmed, missing results, commission owed');
$pdo->exec("DELETE FROM ka_kol_bookings WHERE title LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_kols WHERE name = 'TDBC KOL'");
$pdo->exec("DELETE FROM ka_docs WHERE title LIKE 'TDBC %'");
$t0 = $ti('tai-lieu')['n'];
$pdo->prepare("INSERT INTO ka_docs (title, review, created_by, created_at) VALUES ('TDBC tài liệu cũ', 'Chờ duyệt', 'tdbc_nv', ?)")->execute([date('Y-m-d H:i:s', $now - 2 * 86400)]);
$did = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO ka_docs (title, review, created_by) VALUES ('TDBC tài liệu mới', 'Chờ duyệt', 'tdbc_nv')")->execute();
$ok($ti('tai-lieu')['n'] === $t0 + 1, 'pending docs older than 1 day listed');
Records::setField('docs', $did, 'review', 'Đã duyệt');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = 'tdbc_nv' AND body LIKE '%đã duyệt tài liệu \"TDBC tài liệu cũ\"%'") === 1, 'doc author told when approved');
$pdo->exec("DELETE FROM ka_docs WHERE title LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%TDBC%'");
$pdo->exec("DELETE FROM ka_cskh_cases WHERE title LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_tickets WHERE title LIKE 'TDBC %'");
$ci2 = $pdo->prepare('INSERT INTO ka_cskh_cases (title, kind, channel, status, due_date, customer_name) VALUES (?, ?, ?, ?, ?, ?)');
$ci2->execute(['TDBC hộp móp', 'Khiếu nại', 'TikTok Shop', 'Đang xử lý', date('Y-m-d', $now - 86400), 'Chị Lan']);
$ci2->execute(['TDBC đã xong', 'Khiếu nại', 'Shopee', 'Đã giải quyết', date('Y-m-d', $now - 86400), 'Anh Nam']);
$a = (string) AiOffline::answer('khiếu nại nào chưa xử lý', true);
$ok(str_contains($a, 'TDBC hộp móp') && str_contains($a, 'QUÁ HẠN') && !str_contains($a, 'TDBC đã xong'), 'AI lists open CSKH cases');
$pdo->prepare("INSERT INTO ka_tickets (title, priority, status, created_by, created_at) VALUES ('TDBC máy in hỏng', 'Cao', 'Mới', 'tdbc_nv', ?)")->execute([date('Y-m-d H:i:s', time() - 86400)]);
$a = (string) AiOffline::answer('yêu cầu hỗ trợ nào chưa xử lý', true);
$ok(str_contains($a, 'TDBC máy in hỏng') && str_contains($a, 'chưa giao ai') && str_contains($a, 'QUÁ HẠN'), 'AI lists open tickets with SLA');
$pdo->exec("DELETE FROM ka_cskh_cases WHERE title LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_tickets WHERE title LIKE 'TDBC %'");
$tones = array_map(static fn ($i) => ($i['tone'] ?? '') === 'red' ? 0 : 1, Today::items($now));
$sorted = $tones; sort($sorted);
$ok($tones === $sorted, 'urgent (red) items listed first');
$a = (string) AiOffline::answer('dự án nào đang trễ', true);
$ok(str_contains($a, 'TDBC quá hạn') && str_contains($a, 'QUÁ HẠN') && !str_contains($a, 'TDBC xong'), 'AI lists open projects, overdue marked, done hidden');
$ok(AiOffline::answer('bao nhiêu dự án', true) === null || !in_array('projects', AiOffline::$used, true), 'count question not hijacked');
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%TDBC%'");
Settings::set('up_sent', null);
$pdo->exec("DELETE FROM ka_projects WHERE name LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_design_requests WHERE title LIKE 'TDBC %'");
$pdo->exec("DELETE FROM ka_campaigns WHERE name LIKE 'TDBC %'");
$a = (string) AiOffline::answer('có vướng mắc nào chưa xử lý không', true);
$ok(str_contains($a, 'TDBC quá hạn') && str_contains($a, 'QUÁ HẠN') && str_contains($a, 'TDBC vướng mới') && !str_contains($a, 'TDBC vướng cũ'), 'AI lists open issues, overdue marked, handled hidden');
$ok(!in_array('work_reports', (AiOffline::answer('đề xuất chờ duyệt', true) !== null ? AiOffline::$used : []), true), 'approval question not hijacked');
$pdo->exec("DELETE FROM ka_work_reports WHERE title LIKE 'TDBC %'");
echo $fails ? "TODAY REPORTS FAIL\n" : "TODAY REPORTS OK\n";
exit($fails ? 1 : 0);

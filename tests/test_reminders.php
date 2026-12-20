<?php
// Nhắc việc buổi sáng: gộp việc đến hạn / quá hạn / phiếu CSKH quá hạn theo người, mỗi ngày 1 lần.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$admin = Records::query("SELECT username FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")[0]['username'];
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'RM test%'");
$pdo->exec("DELETE FROM ka_cskh_cases WHERE title LIKE 'RM test%'");
$now = strtotime('today 09:00');
$base = Reminders::digest($now)[$admin] ?? ['today' => 0, 'late' => 0, 'cs' => 0];
$t = $pdo->prepare('INSERT INTO ka_tasks (title, assignee, deadline, status, progress, created_at, updated_at) VALUES (?, ?, ?, ?, 0, NOW(), NOW())');
$t->execute(['RM test hôm nay', $admin, date('Y-m-d 17:00:00', $now), 'Cần làm']);
$t->execute(['RM test trễ', $admin, date('Y-m-d 17:00:00', strtotime('-2 day', $now)), 'Đang làm']);
$t->execute(['RM test xong', $admin, date('Y-m-d 17:00:00', strtotime('-2 day', $now)), 'Hoàn thành']);
$pdo->prepare("INSERT INTO ka_cskh_cases (code, title, kind, assignee, due_date, status, created_at, updated_at) VALUES ('RMT1', 'RM test phiếu', 'Khiếu nại', ?, ?, 'Đang xử lý', NOW(), NOW())")
    ->execute([$admin, date('Y-m-d', strtotime('-1 day', $now))]);
$pdo->exec("DELETE FROM ka_approvals WHERE title LIKE 'RM test%'");
$ap = $pdo->prepare("INSERT INTO ka_approvals (title, kind, approver, status, created_at, updated_at) VALUES (?, 'Khác', ?, ?, ?, NOW())");
$ap->execute(['RM test đề xuất cũ', $admin, 'Chờ duyệt', date('Y-m-d H:i:s', $now - 2 * 86400)]);
$ap->execute(['RM test đề xuất mới', $admin, 'Chờ duyệt', date('Y-m-d H:i:s', $now - 3600)]);
$ap->execute(['RM test đã duyệt', $admin, 'Đã duyệt', date('Y-m-d H:i:s', $now - 2 * 86400)]);
$pdo->exec("DELETE FROM ka_deals WHERE name LIKE 'RM test%'");
$dl = $pdo->prepare('INSERT INTO ka_deals (name, stage, owner, expected_date, value, created_at, updated_at) VALUES (?, ?, ?, ?, 0, NOW(), NOW())');
$dl->execute(['RM test cơ hội trễ', 'Đàm phán', $admin, date('Y-m-d', strtotime('-3 day', $now))]);
$dl->execute(['RM test cơ hội đã chốt', 'Chốt hợp đồng', $admin, date('Y-m-d', strtotime('-3 day', $now))]);
$dl->execute(['RM test cơ hội hôm nay', 'Tiếp cận', $admin, date('Y-m-d', $now)]);
$d = Reminders::digest($now)[$admin] ?? null;
$ok($d && $d['deal'] === ($base['deal'] ?? 0) + 1, 'digest counts deals past expected close date (skips closed / today)');
$ok($d && $d['appr'] === ($base['appr'] ?? 0) + 1, 'approver reminded of approvals pending > 1 day only');
$ok($d && $d['today'] === $base['today'] + 1 && $d['late'] === $base['late'] + 1 && $d['cs'] === $base['cs'] + 1, 'digest counts due today, overdue, overdue CSKH (skips done)');
Settings::set('remind_sent', null);
$ok(Reminders::cron(strtotime('today 13:00')) === [], 'nothing after 12h');
$out = Reminders::cron($now);
$ok((bool) array_filter($out, static fn ($m) => str_starts_with($m, $admin . ': Chào buổi sáng!')), 'user gets one morning digest');
$ok((bool) array_filter($out, static fn ($m) => str_contains($m, 'phiếu khách hàng đang quá hạn')), 'admins get company CSKH overdue count');
$ok(Reminders::cron($now + 600) === [], 'once per day');
// Khung "Việc của tôi hôm nay" dùng cùng nguồn
$mine = array_column(Reminders::mine($admin, $now), 'label');
$ok((bool) array_filter($mine, static fn ($l) => str_contains($l, 'việc quá hạn')) && (bool) array_filter($mine, static fn ($l) => str_contains($l, 'phiếu CSKH quá hạn')), 'mine panel items: ' . implode('; ', $mine));
$ok((bool) array_filter(Reminders::mine($admin, $now), static fn ($i) => str_contains($i['label'], 'quá ngày dự kiến chốt') && str_contains($i['link'], 'e=deals')), 'mine panel shows late deals');
$pdo->exec("DELETE FROM ka_deals WHERE name LIKE 'RM test%'");
$lateLinks = array_column(array_filter(Reminders::mine($admin, $now), static fn ($i) => str_contains($i['label'], 'quá hạn') && str_contains($i['link'], 'e=')), 'link');
$ok($lateLinks && !array_filter($lateLinks, static fn ($l) => !str_contains($l, 'qua_han=1')), 'overdue items open the overdue-filtered list');
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/views/pages/tong-quan.php'), 'id="viec-cua-toi"'), 'overview panel present');
// Khách lâu chưa liên hệ trong "Việc của tôi"
$pdo->exec("INSERT INTO ka_customers (name, status, owner) VALUES ('RM test khách cũ', 'Đang hoạt động', 'rm_stale_user')");
$sid = (int) $pdo->lastInsertId();
$m = Reminders::mine('rm_stale_user');
$ok((bool) array_filter($m, static fn ($i) => str_contains($i['label'], 'chưa liên hệ ≥ 60 ngày') && str_contains($i['link'], 'lau=60')), 'stale customers item: ' . json_encode($m, JSON_UNESCAPED_UNICODE));
$ans = (string) AiOffline::answer('khách nào lâu chưa liên hệ');
$ok(str_contains($ans, 'RM test khách cũ') && str_contains($ans, 'chưa từng'), 'AI stale customers: ' . $ans);
$pdo->prepare('DELETE FROM ka_customers WHERE id = ?')->execute([$sid]);
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'RM test%'");
$pdo->exec("DELETE FROM ka_cskh_cases WHERE title LIKE 'RM test%'");
$pdo->exec("DELETE FROM ka_approvals WHERE title LIKE 'RM test%'");
echo $fails ? "REMINDERS FAIL\n" : "REMINDERS OK\n";
exit($fails ? 1 : 0);

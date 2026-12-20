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
$pdo->exec("DELETE FROM ka_contents WHERE title LIKE 'UP test%'");
$pdo->prepare("INSERT INTO ka_contents (title, channel, stage, publish_at, owner, created_by) VALUES ('UP test đăng sắp', 'TikTok', 'Đã lên lịch', ?, ?, ?), ('UP test đăng chưa duyệt', 'TikTok', 'Chờ duyệt', ?, ?, ?)")
    ->execute([date('Y-m-d H:i:s', $now + 40 * 60), $admin, $admin, date('Y-m-d H:i:s', $now + 30 * 60), $admin, $admin]);
Settings::set('up_sent', null);
$m = implode("\n", Upcoming::cron($now));
$ok(str_contains($m, 'UP test họp') && !str_contains($m, 'UP test xa'), 'event 30 min ahead only');
$ok(str_contains($m, 'UP test live sắp') && str_contains($m, 'UP KOL'), 'KOL airing within 2h');
$ok(str_contains($m, 'Nhập kết quả buổi KOL UP KOL "UP test live qua"'), 'asks to fill KOL results after airing');
$ok(str_contains($m, 'Đến giờ đăng') && str_contains($m, 'UP test đăng sắp') && !str_contains($m, 'UP test đăng chưa duyệt'), 'scheduled content reminds owner before publish time');
$ok(Upcoming::cron($now + 300) === [], 'each reminder once');
$pdo->prepare("INSERT INTO ka_work_reports (report_date, kind, title, status, due_date, receiver, created_by) VALUES (?, 'Vướng mắc cần hỗ trợ', 'UP test vướng', 'Mới', ?, ?, ?)")->execute([date('Y-m-d', $now), date('Y-m-d', $now), $admin, $admin]);
$m3 = implode("\n", Upcoming::cron($now + 600));
$ok(str_contains($m3, 'Hạn hôm nay') && str_contains($m3, 'UP test vướng'), 'report due today reminds receiver');
$ok(Upcoming::cron($now + 900) === [], 'report reminder once');
$pdo->exec("DELETE FROM ka_work_reports WHERE title = 'UP test vướng'");
$other = Records::query("SELECT username, name, department_id FROM users WHERE active = 1 AND username <> ? AND CHAR_LENGTH(name) >= 3 ORDER BY id LIMIT 1", [$admin])[0] ?? null;
if ($other) {
    $ok(in_array($other['username'], Upcoming::attendees('Họp với ' . mb_strtoupper((string) $other['name']) . ', khách'), true), 'attendee matched by full name (any case / accents)');
    $ok(Upcoming::attendees('khách ngoài') === [] || !in_array($other['username'], Upcoming::attendees('khách ngoài'), true), 'no false match');
    $ok(count(Upcoming::attendees('Toàn công ty')) >= 2, 'whole company = all active users');
    $pdo->prepare("INSERT INTO ka_events (title, start_at, kind, attendees, created_by) VALUES ('UP test tham dự', ?, 'Họp', ?, ?)")
        ->execute([date('Y-m-d H:i:s', $now + 15 * 60), (string) $other['name'], $admin]);
    Settings::set('up_sent', null);
    $m2 = Upcoming::cron($now);
    $ok(count(array_filter($m2, static fn ($l) => str_starts_with($l, $other['username'] . ': ') && str_contains($l, 'UP test tham dự'))) === 1
        && count(array_filter($m2, static fn ($l) => str_starts_with($l, $admin . ': ') && str_contains($l, 'UP test tham dự'))) === 1, 'creator and attendee both reminded once');
    $_SESSION = ['user' => ['username' => $admin, 'name' => 'UP Admin', 'role' => 'admin', 'initials' => 'U']];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
    $inv = static fn (): int => (int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE '%UP test mời%'", [$other['username']]);
    $start = date('Y-m-d', time() + 2 * 86400) . 'T09:00';
    [$evId] = Records::save('events', ['title' => 'UP test mời', 'start_at' => $start, 'kind' => 'Họp', 'attendees' => (string) $other['name']]);
    $ok($evId && $inv() === 1, 'attendee invited on save');
    Records::save('events', ['title' => 'UP test mời', 'start_at' => $start, 'kind' => 'Họp', 'attendees' => (string) $other['name'], 'note' => 'x'], $evId);
    $ok($inv() === 1, 'no repeat invite on unrelated edit');
    Records::save('events', ['title' => 'UP test mời', 'start_at' => date('Y-m-d', time() + 3 * 86400) . 'T10:00', 'kind' => 'Họp', 'attendees' => (string) $other['name']], $evId);
    $ok($inv() === 2, 'time change told to attendee');
    $lv = date('Y-m-d', time() + 5 * 86400);
    $pdo->prepare("INSERT INTO ka_approvals (title, kind, status, leave_from, leave_to, leave_days, created_by) VALUES ('UP test phép', ?, 'Đã duyệt', ?, ?, 1, ?)")->execute([Leave::KIND, $lv, $lv, $other['username']]);
    Records::save('events', ['title' => 'UP test mời phép', 'start_at' => $lv . 'T09:00', 'kind' => 'Họp', 'attendees' => (string) $other['name']]);
    $ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE '%nghỉ phép%UP test mời phép%'", [$admin]) === 1, 'inviter warned attendee is on leave');
    $pdo->exec("DELETE FROM ka_approvals WHERE title = 'UP test phép'");
    $pdo->prepare("INSERT INTO ka_events (title, start_at, kind, attendees, created_by) VALUES ('UP test của tôi', ?, 'Họp', ?, ?), ('UP test người khác', ?, 'Họp', '', ?)")
        ->execute([date('Y-m-d') . ' 23:58:00', (string) $other['name'], $admin, date('Y-m-d') . ' 23:59:00', $admin]);
    $_SESSION = ['user' => ['username' => $other['username'], 'name' => (string) $other['name'], 'role' => 'staff', 'initials' => 'O']];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
    $a = (string) AiOffline::answer('lịch của tôi hôm nay', true);
    $ok(str_contains($a, 'UP test của tôi') && !str_contains($a, 'UP test người khác'), 'AI "lịch của tôi" = events I attend or created');
    $a = (string) AiOffline::answer('lịch hôm nay', true);
    $ok(str_contains($a, 'UP test người khác'), 'AI "lịch hôm nay" still lists all');
    // Nội dung: nhân viên gửi duyệt => quản trị biết; quản trị duyệt / trả về => báo người phụ trách
    $pdo->prepare("INSERT INTO ka_contents (title, channel, stage, publish_at, owner, created_by) VALUES ('UP test duyệt bài', 'TikTok', 'Dựng / hoàn thiện', ?, ?, ?)")
        ->execute([date('Y-m-d H:i:s', time() + 86400), $other['username'], $other['username']]);
    $cid = (int) $pdo->lastInsertId();
    Records::setField('contents', $cid, 'stage', 'Chờ duyệt');
    $ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE '%gửi duyệt nội dung \"UP test duyệt bài\"%'", [$admin]) === 1, 'content sent for review notifies admins');
    $_SESSION = ['user' => ['username' => $admin, 'name' => 'UP Admin', 'role' => 'admin', 'initials' => 'U']];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
    Records::setField('contents', $cid, 'stage', 'Quay / thiết kế');
    $ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE '%trả về \"Quay / thiết kế\" nội dung \"UP test duyệt bài\"%'", [$other['username']]) === 1, 'content sent back tells the owner');
    Records::setField('contents', $cid, 'stage', 'Chờ duyệt');
    Records::setField('contents', $cid, 'stage', 'Đã lên lịch');
    $ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE '%đã duyệt nội dung \"UP test duyệt bài\"%'", [$other['username']]) === 1, 'content approved tells the owner');
    $a = (string) AiOffline::answer('nội dung nào chờ duyệt', true);
    $ok(str_contains($a, 'UP test đăng chưa duyệt') && str_contains($a, 'Chờ duyệt'), 'AI lists content waiting for review');
    // Tuyển dụng: nhân viên đề xuất => quản trị duyệt => người phụ trách được báo
    $_SESSION = ['user' => ['username' => $other['username'], 'name' => (string) $other['name'], 'role' => 'staff', 'initials' => 'O']];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
    [$rid] = Records::save('recruitments', ['position' => 'UP test vị trí', 'quantity' => '2', 'status' => 'Chờ CEO duyệt', 'owner' => $other['username']]);
    $ok($rid && (int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE '%đề xuất tuyển \"UP test vị trí\" (2 người)%'", [$admin]) === 1, 'recruitment request notifies admins');
    $_SESSION = ['user' => ['username' => $admin, 'name' => 'UP Admin', 'role' => 'admin', 'initials' => 'U']];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
    Records::setField('recruitments', (int) $rid, 'status', 'Đang nhận hồ sơ');
    $ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE '%đã duyệt tuyển \"UP test vị trí\"%'", [$other['username']]) === 1, 'approved recruitment tells the owner');
    $pdo->prepare("INSERT INTO ka_candidates (name, recruitment_id, stage, interview_at, owner) VALUES ('UP test ứng viên', ?, 'Hẹn phỏng vấn', ?, ?)")->execute([(int) $rid, date('Y-m-d H:i:s', strtotime('tomorrow 09:30')), $other['username']]);
    $a = (string) AiOffline::answer('đang tuyển vị trí nào', true);
    $ok(str_contains($a, 'UP test vị trí') && str_contains($a, '1 ứng viên đang xét') && str_contains($a, 'UP test ứng viên'), 'AI hiring overview: positions + interviews');
    $pdo->exec("DELETE FROM ka_candidates WHERE name = 'UP test ứng viên'");
    $pdo->exec("INSERT INTO ka_contacts (name, company, phone) VALUES ('Đặng UP test', 'Cty UP test bao bì', '0909000111')");
    $a = (string) AiOffline::answer('sđt của chị Đặng UP test', true);
    $ok(str_contains($a, '0909000111') && str_contains($a, 'Danh bạ đối tác'), 'AI finds a contact phone by name (keeps đ)');
    $ok(str_contains((string) AiOffline::answer('số điện thoại UP test bao bì là gì', true), '0909000111'), 'AI finds a contact by company');
    $pdo->exec("DELETE FROM ka_contacts WHERE name = 'Đặng UP test'");
    $pdo->prepare("INSERT INTO ka_employees (code, name, birthday, status) VALUES ('UPT02', 'UP test sinh nhật', ?, 'Chính thức')")->execute([date('Y', strtotime('-25 years')) . date('-m-d', strtotime('+2 days'))]);
    $pdo->prepare("INSERT INTO ka_customers (name, phone, birthday, owner) VALUES ('UP test khách SN', '0909000222', ?, ?)")->execute([date('Y', strtotime('-30 years')) . date('-m-d', strtotime('+1 day')), $admin]);
    $a = (string) AiOffline::answer('sinh nhật tuần này', true);
    $ok(str_contains($a, 'UP test sinh nhật') && str_contains($a, 'Còn 2 ngày') && str_contains($a, 'UP test khách SN') && str_contains($a, 'Ngày mai'), 'AI birthdays: colleagues + customers');
    $pdo->prepare("UPDATE ka_employees SET contract_type = 'Xác định thời hạn', contract_end = ? WHERE code = 'UPT02'")->execute([date('Y-m-d', strtotime('+10 days'))]);
    $a = (string) AiOffline::answer('hợp đồng nào sắp hết hạn', true);
    $ok(str_contains($a, 'UP test sinh nhật') && str_contains($a, 'còn 10 ngày'), 'AI lists contracts ending soon');
    $lv2 = date('Y-m-d', strtotime('+3 days'));
    $pdo->prepare("INSERT INTO ka_approvals (title, kind, status, leave_from, leave_to, leave_days, created_by) VALUES ('UP test phép 2', ?, 'Đã duyệt', ?, ?, 1, ?)")->execute([Leave::KIND, $lv2, $lv2, $other['username']]);
    $a = (string) AiOffline::answer('ai nghỉ phép tuần này', true);
    $ok(str_contains($a, (string) $other['name']) && str_contains($a, date('d/m', strtotime($lv2))), 'AI lists who is on leave this week');
    $_SESSION = ['user' => ['username' => $other['username'], 'name' => (string) $other['name'], 'role' => 'staff', 'initials' => 'O']];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
    $a = (string) AiOffline::answer('tôi còn mấy ngày phép', true);
    $ok(str_contains($a, 'Phép năm') && str_contains($a, ' ngày (đã nghỉ '), 'AI tells my remaining leave days');
    $_SESSION = ['user' => ['username' => $admin, 'name' => 'UP Admin', 'role' => 'admin', 'initials' => 'U']];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
    $pdo->exec("DELETE FROM ka_approvals WHERE title = 'UP test phép 2'");
    $pdo->exec("DELETE FROM ka_employees WHERE code = 'UPT02'");
    $pdo->exec("DELETE FROM ka_customers WHERE name = 'UP test khách SN'");
    $pdo->exec("DELETE FROM ka_recruitments WHERE position = 'UP test vị trí'");
    // Tài sản: giao cho nhân viên có tài khoản => người nhận được báo; thu hồi => người giữ cũ được báo
    $pdo->prepare("INSERT INTO ka_employees (code, name, username, status) VALUES ('UPT01', 'UP test NV', ?, 'Chính thức')")->execute([$other['username']]);
    $emp = (int) $pdo->lastInsertId();
    [$aid] = Records::save('assets', ['name' => 'UP test laptop', 'category' => 'Máy tính', 'employee_id' => (string) $emp]);
    $nt = static fn (string $like): int => (int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE ?", [$other['username'], $like]);
    $ok($aid && $nt('%bàn giao tài sản \"UP test laptop\"%') === 1, 'asset handed over tells the holder');
    $a = (string) AiOffline::answer('tài sản nào đang hỏng', true);
    $ok(str_contains($a, 'Tài sản công ty:'), 'AI asset overview for HR manager');
    $_SESSION = ['user' => ['username' => $other['username'], 'name' => (string) $other['name'], 'role' => 'staff', 'initials' => 'O']];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
    $a = (string) AiOffline::answer('tài sản của tôi', true);
    $ok(str_contains($a, 'UP test laptop') && str_contains($a, 'đang giữ'), 'AI lists assets I hold');
    $_SESSION = ['user' => ['username' => $admin, 'name' => 'UP Admin', 'role' => 'admin', 'initials' => 'U']];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
    Records::save('assets', ['name' => 'UP test laptop', 'category' => 'Máy tính', 'status' => 'Trong kho', 'employee_id' => ''], (int) $aid);
    $ok($nt('%thu hồi tài sản \"UP test laptop\"%') === 1, 'asset taken back tells the old holder');
    $pdo->exec("DELETE FROM ka_assets WHERE name = 'UP test laptop'");
    $pdo->exec("DELETE FROM ka_employees WHERE code = 'UPT01'");
    $_SESSION = [];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
    if ($d = (int) $other['department_id']) {
        $dn = (string) Records::query('SELECT name FROM ka_departments WHERE id = ?', [$d])[0]['name'];
        $ok(in_array($other['username'], Upcoming::attendees('Cả ' . $dn), true), 'department name brings its members');
        $pdo->prepare('INSERT INTO ka_departments (name) VALUES (?)')->execute(['Khối ' . $dn . ' mở rộng UPT']);
        $ok(!in_array($other['username'], Upcoming::attendees('Khối ' . $dn . ' mở rộng UPT'), true), 'longer department name wins over the shorter one inside it');
        $pdo->exec("DELETE FROM ka_departments WHERE name LIKE '% mở rộng UPT'");
    }
}
$pdo->exec("DELETE FROM ka_events WHERE title LIKE 'UP test%'");
$pdo->exec("DELETE FROM ka_kol_bookings WHERE title LIKE 'UP test%'");
$pdo->exec("DELETE FROM ka_kols WHERE name = 'UP KOL'");
$pdo->exec("DELETE FROM ka_contents WHERE title LIKE 'UP test%'");
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%UP test%'");
Settings::set('up_sent', null);
echo $fails ? "UPCOMING FAIL\n" : "UPCOMING OK\n";
exit($fails ? 1 : 0);

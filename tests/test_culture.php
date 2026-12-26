<?php
// Văn hóa công ty: dịp vui, lời chúc, lời khen, ngày lễ âm lịch, đọc danh sách nhân viên dán vào, thông báo tự động. (Tên trong test là tên giả.)
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$fail = static function (callable $f): string { try { $f(); } catch (CultureError $e) { return $e->getMessage(); } return ''; };
$pdo = Culture::db();
$conf = Settings::get('culture_conf');
$sent = Settings::get('culture_sent');
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE p FROM ka_culture_posts p JOIN ka_employees e ON e.id = p.emp_id WHERE e.name LIKE 'VHT %'");
    $pdo->exec("DELETE FROM ka_employees WHERE name LIKE 'VHT %'");
    $pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%VHT %' OR body LIKE '%vhtest%' OR body LIKE '%2/9%' OR body LIKE '%20/10%' OR body LIKE '%Ngày Phụ nữ%'");
    $pdo->exec("DELETE FROM users WHERE username LIKE 'vht%'");
};
$clean();
Settings::set('culture_conf', null);
Settings::set('culture_sent', null);

// ---- Âm lịch
$ok(LunarVn::toSolar(1, 1, 2027) === '2027-02-06' && LunarVn::toSolar(1, 1, 2030) === '2030-02-02' && LunarVn::toSolar(15, 8, 2028) === '2028-10-03' && LunarVn::toSolar(10, 3, 2023) === '2023-04-29', 'lunar dates (2030: Vietnam differs from China, 2023: leap month)');

// ---- Các dịp
$now = strtotime('2027-03-10 09:00');
$ins = $pdo->prepare('INSERT INTO ka_employees (code, name, status, birthday, start_date, username, gender) VALUES (?, ?, ?, ?, ?, ?, ?)');
$add = static function (array $r) use ($ins, $pdo): int { $ins->execute($r); return (int) $pdo->lastInsertId(); };
$a = $add(['KA901', 'VHT Trần Bình', 'Chính thức', '1998-03-10', '2024-06-01', 'vhta', 'Nam']);
$b = $add(['KA902', 'VHT Lê Ánh', 'Chính thức', '1997-03-08', '2025-03-12', 'vhtb', 'Nữ']);
$c = $add(['KA903', 'VHT Mới', 'Thử việc', null, '2027-03-10', null, 'Nữ']);
$d = $add(['KA904', 'VHT Nghỉ', 'Nghỉ việc', '1998-03-10', '2020-03-10', null, 'Nam']);
$x = $add(['KA905', 'VHT Trùng', 'Chính thức', null, null, null, null]);
$y = $add(['KA906', 'VHT Trùng', 'Chính thức', null, null, null, null]);
foreach (['vhta', 'vhtb'] as $u) { $pdo->prepare("INSERT INTO users (username, name, role, level, password_hash, active) VALUES (?, ?, 'NV', 'staff', 'x', 1)")->execute([$u, 'VHT ' . $u]); }
$mine = static fn (array $l): array => array_values(array_filter($l, static fn ($m) => str_starts_with($m['emp']['name'], 'VHT')));
$m = array_map(static fn ($m) => $m['type'] . $m['in'] . $m['emp']['name'], $mine(Culture::moments(5, 3, $now)));
$ok($m === ['sn-2VHT Lê Ánh', 'moi0VHT Mới', 'sn0VHT Trần Bình', 'kn2VHT Lê Ánh'], 'birthday, late birthday, new member, anniversary; left staff skipped: ' . json_encode($m, JSON_UNESCAPED_UNICODE));
$ok(count($mine(Culture::moments(0, 0, $now))) === 2, 'only today without look-back');
$leap = $mine(Culture::moments(0, 0, strtotime('2027-02-28 08:00')));
$pdo->exec("UPDATE ka_employees SET birthday = '1996-02-29' WHERE id = $x");
$ok(!$leap && count($mine(Culture::moments(0, 0, strtotime('2027-02-28 08:00')))) === 1, '29/2 falls on 28/2');
$ny = $mine(Culture::moments(20, 0, strtotime('2026-12-26 08:00')));
$pdo->exec("UPDATE ka_employees SET birthday = '1996-01-02' WHERE id = $x");
$ny = $mine(Culture::moments(20, 0, strtotime('2026-12-26 08:00')));
$ok(count($ny) === 1 && $ny[0]['date'] === '2027-01-02' && $ny[0]['event'] === 'sn-2027', 'birthday across new year');
$ok($mine(Culture::moments(0, 3, strtotime('2027-01-04 08:00')))[0]['in'] === -2, 'look-back across new year');
$pdo->exec("UPDATE ka_employees SET birthday = NULL WHERE id = $x");

// ---- Lời chúc
$ok(str_contains($fail(static fn () => Culture::wish($a, 'sn-2027', 'Chúc vui', 'vhta', $now)), 'của bạn'), 'cannot wish yourself');
Culture::wish($a, 'sn-2027', 'vhtest chúc mừng', 'vhtb', $now);
Culture::wish($a, 'sn-2027', 'vhtest chúc mừng lần 2', 'vhtb', $now);
$w = Culture::wishes([['emp' => ['id' => $a], 'event' => 'sn-2027']])[$a . '|sn-2027'];
$ok(count($w) === 1 && $w[0]['body'] === 'vhtest chúc mừng lần 2', 'one wish per person per event, resend edits');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = 'vhta' AND body LIKE '%vhtest%'") === 1, 'receiver notified once');
$ok($fail(static fn () => Culture::wish($a, 'sn-2026', 'Chúc vui', 'vhtb', $now)) !== '' && $fail(static fn () => Culture::wish($a, 'sn-2027', 'Chúc vui', 'vhtb', strtotime('2027-04-10'))) !== '', 'wrong or past event refused');

// ---- Lời khen
$ok($fail(static fn () => Culture::praise($a, 'Chính trực', 'Tự khen', 'vhta', $now)) !== '' && $fail(static fn () => Culture::praise($a, 'Bịa', 'Khen', 'vhtb', $now)) !== '' && $fail(static fn () => Culture::praise($a, 'Chính trực', ' ', 'vhtb', $now)) !== '' && $fail(static fn () => Culture::praise($d, 'Chính trực', 'Khen', 'vhtb', $now)) !== '', 'praise rules: not self, known value, text, active staff');
for ($i = 0; $i < Culture::MAX_PRAISE_DAY; $i++) { Culture::praise($a, 'Chủ động', "vhtest khen $i", 'vhtb', $now); }
$ok(str_contains($fail(static fn () => Culture::praise($a, 'Chủ động', 'thêm', 'vhtb', $now)), 'tối đa'), 'daily limit');
$f = Culture::feed('vhta', 'Chủ động', $a, 'khen 3');
$ok($f['total'] === 1 && $f['rows'][0]['body'] === 'vhtest khen 3', 'feed filters');
$pid = (int) $f['rows'][0]['id'];
Culture::like($pid, 'vhta');
$r1 = Culture::feed('vhta', '', $a, 'khen 3')['rows'][0];
Culture::like($pid, 'vhta');
$r2 = Culture::feed('vhta', '', $a, 'khen 3')['rows'][0];
$ok((int) $r1['likes'] === 1 && (int) $r1['liked'] === 1 && (int) $r2['likes'] === 0, 'like toggles');
$ok($fail(static fn () => Culture::remove($pid, 'vhta', false)) !== '', 'only author or manager removes');
Culture::remove($pid, 'vhtb', false);
$ok(Culture::feed('vhta', '', $a, 'khen 3')['total'] === 0 && (int) Records::scalar("SELECT COUNT(*) FROM ka_culture_posts WHERE id = $pid") === 1, 'removed post hidden, data kept');
$s = Culture::stars($now)[0] ?? [];
$ok(($s['name'] ?? '') === 'VHT Trần Bình' && (int) $s['n'] === 9 && (int) $s['givers'] === 1, 'top of the month');

// ---- Đọc danh sách dán vào
$ok(Culture::date('5/3/98') === '1998-03-05' && Culture::date('05-03-2001') === '2001-03-05' && Culture::date('31/02/1998') === null && Culture::date('12/5') === null, 'dates dd/mm/yy(yy), missing year refused');
$r = Culture::read("1. VHT Trần Bình - 12/05/1998 - 0901 234 567\n- vht le anh: 01.02.99\nKA903 VHT Mới sinh ngày 7/8/2001\nVHT Trùng - 1/1/1999\nNgười Lạ - 1/1/1999\nVHT Trần Bình - 12/05");
$ok($r['rows'][$a] === ['birthday' => '1998-05-12', 'phone' => '0901234567'] && $r['rows'][$b] === ['birthday' => '1999-02-01'] && $r['rows'][$c] === ['birthday' => '2001-08-07'], 'free text lines: ' . json_encode($r['rows'], JSON_UNESCAPED_UNICODE));
$ok(count($r['errors']) === 3 && str_contains($r['errors'][0], '2 người') && str_contains($r['errors'][1], 'không tìm thấy') && str_contains($r['errors'][2], 'ngày/tháng/năm'), 'unclear lines reported: ' . json_encode($r['errors'], JSON_UNESCAPED_UNICODE));
$r = Culture::read("Mã nhân viên\tHọ tên\tNgày sinh\tGiới tính\tNgày vào làm\tSize áo\tSở thích\tLương cơ bản\nKA905\tVHT Trùng\t03/04/1995\tnữ\t01/06/2025\txl\tĐọc sách\t99000000\nKA906\tVHT Trùng\t03/04/2025\tNữ\t\tXXXL\t\t");
$ok($r['rows'] === [$x => ['birthday' => '1995-04-03', 'gender' => 'Nữ', 'start_date' => '2025-06-01', 'hobby' => 'Đọc sách', 'shirt_size' => 'XL'], $y => ['gender' => 'Nữ']], 'Excel table by code, salary ignored: ' . json_encode($r['rows'], JSON_UNESCAPED_UNICODE));
$ok(count($r['errors']) === 2, 'bad year and size reported');
$done = Culture::fill($r['rows'], 'test');
$row = Records::query('SELECT birthday, shirt_size, salary FROM ka_employees WHERE id = ?', [$x])[0];
$ok($done['saved'] === 6 && $done['people'] === 2 && $row['birthday'] === '1995-04-03' && $row['shirt_size'] === 'XL' && !$row['salary'], 'saved to profiles');
$again = Culture::fill([$x => ['birthday' => '', 'shirt_size' => 'XL', 'salary' => '5']], 'test');
$ok($again['saved'] === 0 && Records::query('SELECT birthday FROM ka_employees WHERE id = ?', [$x])[0]['birthday'] === '1995-04-03', 'empty cell keeps old value, other fields refused');
Culture::fillMine('vhta', ['birthday' => '2000-01-01', 'hobby' => 'Cầu lông', 'start_date' => '2020-01-01']);
$row = Records::query('SELECT birthday, hobby, start_date FROM ka_employees WHERE id = ?', [$a])[0];
$ok($row['hobby'] === 'Cầu lông' && $row['birthday'] === '1998-03-10' && $row['start_date'] === '2024-06-01', 'staff edits own hobby, not a set birthday or start date');

// ---- Cài đặt, ngày lễ, thông báo
$ok($fail(static fn () => Culture::saveConf(['values' => 'A', 'days' => 'Sai ngày 99/99'])) !== '', 'bad company day refused');
Culture::saveConf(['values' => "Chính trực\nChủ động", 'mission' => 'M', 'days' => "VHT Thành lập - 13/03/2020", 'holidays' => '1']);
$h = array_column(Culture::holidays(5, $now), 'in', 'name');
$ok($h === ['VHT Thành lập (7 năm)' => 3] && Culture::conf()['values'] === ['Chính trực', 'Chủ động'], 'company day with years');
$ok(Culture::cron(strtotime('2027-03-10 13:00')) === [], 'nothing after 12h');
$m1 = implode('|', Culture::cron($now));
$ok(str_contains($m1, 'VHT Mới') && str_contains($m1, 'Nhắc trước ngày VHT Thành lập') && Culture::cron($now + 600) === [], 'welcome + reminder, once: ' . $m1);
Culture::cron(strtotime('2027-10-20 09:00'));
$g = array_column(Records::query("SELECT username FROM ka_notifications WHERE body LIKE '%20/10!%'"), 'username');
$ok(in_array('vhtb', $g, true) && !in_array('vhta', $g, true), '20/10 greeting only to women');
Culture::saveConf(['values' => 'A', 'days' => '']);
$ok(Culture::cron(strtotime('2027-09-02 09:00')) === [], 'holiday greetings can be turned off');

Settings::set('culture_conf', $conf);
Settings::set('culture_sent', $sent);
$clean();
echo $fails ? "CULTURE FAIL\n" : "CULTURE OK\n";
exit($fails ? 1 : 0);

<?php
// Hồ sơ khách 360°: chu kỳ mua, dự kiến mua lại, phiếu CSKH khớp theo SĐT.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$now = strtotime('2026-12-18 10:00');
$ok(CustomerView::phone('+84 905.777 888') === '0905777888' && CustomerView::phone('12') === '', 'phone normalize');
$ok(CustomerView::rhythm([], 0, $now)['state'] === 'none', 'no orders');
$r = CustomerView::rhythm(['2026-12-10'], 500000, $now);
$ok($r['state'] === 'one' && $r['since'] === 8, 'one order: days since');
$r = CustomerView::rhythm(['2026-10-01', '2026-10-31', '2026-11-30'], 3000000, $now);
$ok($r['cycle'] === 30 && $r['next'] === '2026-12-30' && $r['state'] === 'ok' && $r['avg'] == 1000000, 'regular 30-day cycle, next 30/12');
$r = CustomerView::rhythm(['2026-09-01', '2026-09-21', '2026-10-11'], 1, $now);
$ok($r['cycle'] === 20 && $r['state'] === 'late' && str_contains($r['note'], 'trễ'), 'late re-purchase flagged');
$r = CustomerView::rhythm(['2026-10-19', '2026-11-18'], 1, $now);
$ok($r['state'] === 'due', 'due this week');
$ok(OrderPrint::words(9050000) === 'Chín triệu không trăm năm mươi nghìn đồng' && OrderPrint::words(2024) === 'Hai nghìn không trăm hai mươi tư đồng'
    && OrderPrint::words(105) === 'Một trăm lẻ năm đồng' && OrderPrint::words(21) === 'Hai mươi mốt đồng' && OrderPrint::words(15) === 'Mười lăm đồng', 'amount in Vietnamese words');
$old = Settings::get('cs_quick');
$ok(CsInbox::saveQuick("Chào | Dạ chào {ten}\nsai dòng\nHết | Tạm hết hàng") === 2 && CsInbox::quick()[1] === ['Hết', 'Tạm hết hàng'], 'quick replies saved one per line, bad lines skipped');
Settings::set('cs_quick', $old);
$pdo = Records::pdo();
$pdo->exec("DELETE FROM ka_customers WHERE name = 'C360 Test'");
$pdo->exec("DELETE FROM ka_cskh_cases WHERE title LIKE 'C360%'");
$pdo->prepare("INSERT INTO ka_customers (name, kind, phone, status) VALUES ('C360 Test', 'Khách lẻ', '0912 345 678', 'Đang hoạt động')")->execute();
$cid = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO ka_cskh_cases (code, title, kind, phone, status) VALUES ('CS-T1', 'C360 hỏi giao hàng', 'Giao hàng', '84912345678', 'Mới'), ('CS-T2', 'C360 khác', 'Khác', '0999999999', 'Mới')")->execute();
$d = CustomerView::data(['id' => $cid, 'phone' => '0912 345 678', 'name' => 'C360 Test']);
$ok(count($d['cases']) === 1 && $d['openCases'] === 1 && $d['cases'][0]['code'] === 'CS-T1', 'CSKH case matched by phone (84 form), other phone ignored');
// Danh sách khách đến hạn mua lại (Kinh doanh + nhắc sáng)
$pdo->prepare("INSERT INTO ka_orders (code, customer_id, order_date, total, paid, status, owner) VALUES ('C360-1', ?, '2026-09-01', 100, 0, 'Đã giao', 'hoang'), ('C360-2', ?, '2026-09-21', 100, 0, 'Đã giao', 'hoang'), ('C360-3', ?, '2026-10-11', 100, 0, 'Đã giao', 'hoang')")->execute([$cid, $cid, $cid]);
$pdo->prepare("UPDATE ka_customers SET owner = 'c360owner' WHERE id = ?")->execute([$cid]);
$due = CustomerView::dueList('c360owner', 10, $now);
$ok(count($due) === 1 && $due[0]['rhythm']['state'] === 'late', 'late customer listed for its owner');
$ok((Reminders::digest($now)['c360owner']['buy'] ?? 0) === 1, 'morning digest counts customers due to re-buy');
$ti = array_column(Today::items($now), null, 'key');
$ok(isset($ti['mua-lai']) && $ti['mua-lai']['n'] >= 1 && str_contains($ti['mua-lai']['link'], 'khach-mua-lai'), 'Tổng quan "Việc cần xử lý hôm nay" lists re-buy customers');
[$did] = Records::save('deals', ['name' => 'C360 deal', 'value' => '5000000', 'stage' => 'Tiếp cận', 'customer_id' => (string) $cid]);
Records::save('deals', ['stage' => 'Đàm phán', 'value' => '7500000'] + Records::find('deals', $did), $did);
$sum = (string) (Records::query("SELECT summary FROM ka_activity WHERE entity = 'deals' AND record_id = ? ORDER BY id DESC LIMIT 1", [$did])[0]["summary"] ?? "");
$ok(str_contains($sum, 'Giai đoạn: Tiếp cận → Đàm phán') && str_contains($sum, '5.000.000đ → 7.500.000đ'), 'change log keeps old → new values');
$ok(Records::setField('deals', $did, 'stage', 'Gửi báo giá') === null && Records::find('deals', $did)['stage'] === 'Gửi báo giá'
    && (float) Records::find('deals', $did)['value'] == 7500000.0, 'bulk setField changes one field only');
$ok(Records::setField('deals', $did, 'stage', 'Không có') !== null && Records::setField('deals', $did, 'value', '1') !== null, 'bulk rejects bad value / non-select field');
$pdo->prepare('DELETE FROM ka_deals WHERE id = ?')->execute([$did]);
[, $e1] = Records::save('customers', ['name' => 'C360 Dup', 'kind' => 'Khách lẻ', 'phone' => '+84 912.345.678']);
$ok(is_string($e1) && str_contains($e1, 'C360 Test'), 'duplicate phone warns with existing customer name');
[$dupId, $e2] = Records::save('customers', ['name' => 'C360 Dup', 'kind' => 'Khách lẻ', 'phone' => '+84 912.345.678']);
$ok($e2 === null && $dupId > 0, 'saving again confirms it is a different customer');
$pdo->exec("DELETE FROM ka_customers WHERE name = 'C360 Dup'");
$t = CustomerView::rebuyText($cid);
$ok(str_contains($t, 'C360 Test') && str_contains($t, 'Lần trước (11/10)') && str_contains($t, 'lấy thêm hàng'), 'rebuy text: ' . $t);
$ok(str_contains(CustomerView::birthdayText('Lan'), 'sinh nhật anh/chị Lan'), 'birthday text');
// Ghi lại cuộc gọi: bình luận 📞 + việc hẹn gọi lại + tính vào liên hệ gần nhất
$cu = (string) (Records::query('SELECT username FROM users ORDER BY id LIMIT 1')[0]['username'] ?? 'c360_call');
$_SESSION['user'] = ['username' => $cu, 'name' => 'Call', 'role' => '', 'initials' => 'C'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$cc = ['id' => $cid, 'name' => 'C360 Test', 'phone' => '0912 345 678'];
$ok(CallLog::add($cc, 'Linh tinh', '', '')[0] !== null && CallLog::add($cc, 'Hẹn gọi lại', '', '2020-01-01')[0] !== null, 'call outcome + future date validated');
[$cerr, $ctid] = CallLog::add($cc, 'Hẹn gọi lại', 'Đi công tác', date('Y-m-d', strtotime('+2 day')));
$ct = $ctid ? Records::find('tasks', $ctid) : null;
$ok($cerr === null && $ct && ($ct['assignee'] === $cu || !isset(Users::names()[$cu])) && str_starts_with((string) $ct['deadline'], date('Y-m-d', strtotime('+2 day'))) && str_contains((string) $ct['title'], 'Gọi lại C360 Test'), 'follow-up task created: ' . json_encode($ct['title'] ?? null, JSON_UNESCAPED_UNICODE));
$ok((string) (Records::query('SELECT next_contact FROM ka_customers WHERE id = ?', [$cid])[0]['next_contact'] ?? '') === date('Y-m-d', strtotime('+2 day')), 'call follow-up date saved to Hẹn liên hệ lại');
Records::pdo()->prepare('UPDATE ka_customers SET next_contact = CURDATE() WHERE id = ?')->execute([$cid]);
CallLog::add($cc, 'Không nghe máy', '', '');
$ok(Records::query('SELECT next_contact IS NULL z FROM ka_customers WHERE id = ?', [$cid])[0]['z'] == 1, 'call without new date clears a due follow-up');
Records::pdo()->exec("DELETE FROM ka_comments WHERE entity = 'customers' AND record_id = $cid AND body LIKE '%Không nghe máy%'");
$rc = CallLog::recent($cid);
$ok(count($rc) === 1 && str_contains((string) $rc[0]['body'], 'Hẹn gọi lại: Đi công tác'), 'recent calls');
$lt = Records::find('customers', $cid)['last_touch'] ?? null;
$ok($lt !== null && substr((string) $lt, 0, 10) === date('Y-m-d'), 'call counts as last touch: ' . var_export($lt, true));
$pdo->prepare("DELETE FROM ka_comments WHERE entity = 'customers' AND record_id = ?")->execute([$cid]);
$pdo->prepare("DELETE FROM ka_activity WHERE action = 'goi' AND record_id = ?")->execute([$cid]);
if ($ctid) { $pdo->prepare('DELETE FROM ka_tasks WHERE id = ?')->execute([$ctid]); }
$pdo->exec("DELETE FROM ka_orders WHERE code LIKE 'C360-%'");
$pdo->exec("DELETE FROM ka_customers WHERE name = 'C360 Test'");
$pdo->exec("DELETE FROM ka_cskh_cases WHERE title LIKE 'C360%'");
echo $fails ? "C360 FAIL\n" : "C360 OK\n";
exit($fails ? 1 : 0);

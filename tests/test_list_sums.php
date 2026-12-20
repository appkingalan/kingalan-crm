<?php
// Dòng "Tổng" cuối danh sách: cộng cột tiền trên toàn bộ kết quả lọc, có điều kiện riêng (trừ đơn huỷ), không cộng cột ẩn.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::list('orders', [], 1);
$pdo->exec("DELETE FROM ka_orders WHERE note = 'LST'");
$ins = $pdo->prepare("INSERT INTO ka_orders (code, order_date, items, total, paid, status, note) VALUES (?, CURDATE(), '[]', ?, ?, ?, 'LST')");
$ins->execute(['LST-1', 1000000, 400000, 'Mới']);
$ins->execute(['LST-2', 2000000, 2000000, 'Đã giao']);
$ins->execute(['LST-3', 9000000, 0, 'Đã huỷ']);
$codes = array_column(Records::list('orders', Records::andWhere(Records::unpaidWhere(Records::def('orders'), ['con_no' => '1']), ['where' => "t.note = 'LST'"]) + ['limit' => 50])['rows'], 'code');
$ok($codes === ['LST-1'], 'unpaid filter: only owing, not cancelled: ' . implode(',', $codes));
$pdo->exec("INSERT INTO ka_customers (name, status) VALUES ('LST khách nợ', 'Đang hoạt động')");
$lcid = (int) $pdo->lastInsertId();
$pdo->prepare("UPDATE ka_orders SET customer_id = ? WHERE note = 'LST'")->execute([$lcid]);
$cw = Records::andWhere(Records::unpaidWhere(Records::def('customers'), ['con_no' => '1']), ['where' => 't.id = ?', 'params' => [$lcid]]);
$ok(count(Records::list('customers', $cw + ['limit' => 5])['rows']) === 1 && (Records::sums('customers', $cw, ['debt'])['debt'] ?? 0) == 600000, 'customers owing filter + debt sum (virtual)');
$pdo->prepare('DELETE FROM ka_customers WHERE id = ?')->execute([$lcid]);
$ok(Records::unpaidWhere(Records::def('orders'), []) === [] && Records::unpaidWhere(Records::def('tasks'), ['con_no' => '1']) === [], 'unpaid filter off / not configured');
$def = Records::def('orders');
$s = Records::sums('orders', ['q' => 'LST-', 'where' => $def['sums_where']], $def['sums']);
$ok($s === ['total' => 3000000.0, 'paid' => 2400000.0], 'search + skip cancelled: ' . json_encode($s));
$s = Records::sums('orders', ['q' => 'LST-', 'filters' => ['status' => 'Đã huỷ']], $def['sums']);
$ok(($s['total'] ?? 0) === 9000000.0, 'status filter wins');
$ok(Records::sums('products', [], ['name', 'stock']) === [], 'non-money / virtual columns ignored');
$ok(isset(Records::def('transactions')['sums_by']), 'Thu – Chi needs kind filter before summing');
// Lọc khoảng ngày (cột ngày của thực thể)
$pdo->exec("UPDATE ka_orders SET order_date = DATE_SUB(CURDATE(), INTERVAL 40 DAY) WHERE code = 'LST-2'");
$r = Records::dateRange($def, ['tu' => date('Y-m-d', strtotime('-7 day')), 'den' => date('Y-m-d')]);
$s = Records::sums('orders', ['q' => 'LST-'] + Records::andWhere($r, ['where' => $def['sums_where']]), $def['sums']);
$ok(($s['total'] ?? 0) === 1000000.0, 'date range excludes older order: ' . json_encode($s));
$ok(Records::dateRange($def, ['tu' => 'x; DROP', 'den' => '']) === [] && Records::dateRange(Records::def('products'), ['tu' => '2026-01-01']) === [], 'bad date / no date column ignored');
$ok(Records::list('orders', ['q' => 'LST-'] + $r)['total'] === 2, 'list honours range (LST-1 + LST-3)');
// Sắp xếp theo tiêu đề cột: chỉ cột trong danh sách
$ok(Records::sortBy($def, ['sx' => 'total', 'chieu' => 'tang'])['order'] === 't.`total` ASC', 'sort asc');
$ok(Records::sortBy($def, ['sx' => 'total; DROP TABLE x']) === [] && Records::sortBy($def, ['sx' => 'note']) === [], 'sort rejects columns not in list');
$ok(Records::list('orders', ['q' => 'LST-', 'order' => Records::sortBy($def, ['sx' => 'total', 'chieu' => 'giam'])['order']])['rows'][0]['code'] === 'LST-3', 'list sorted by total desc');
$pdo->exec("DELETE FROM ka_orders WHERE note = 'LST'");
// SĐT -> Gọi + Zalo
$h = phone_links('+84 905 123 456');
$ok(str_contains($h, 'tel:0905123456') && str_contains($h, 'zalo.me/0905123456'), 'phone links: ' . $h);
$ok(!str_contains(phone_links('abc'), 'tel:'), 'not a phone');
// Liên hệ gần nhất (khách) + sắp xếp theo cột ảo
$res = Records::list('customers', ['sort' => Records::sortBy(Records::def('customers'), ['sx' => 'last_touch', 'chieu' => 'tang'])]);
$ok(is_array($res['rows'] ?? null) && (!$res['rows'] || array_key_exists('last_touch', $res['rows'][0])), 'customers last_touch column');
$pdo = Records::pdo();
$pdo->exec("INSERT INTO ka_customers (name, status) VALUES ('LT chưa liên hệ', 'Đang hoạt động')");
$ltId = (int) $pdo->lastInsertId();
$lt = Records::def('customers')['virtual']['last_touch']['sql'];
$res = Records::list('customers', ['where' => "($lt IS NULL OR $lt < DATE_SUB(CURDATE(), INTERVAL 30 DAY))", 'limit' => 500]);
$ok(in_array($ltId, array_map('intval', array_column($res['rows'], 'id')), true), 'never-contacted customer in stale filter');
Contact::log('customers', $ltId, 'mua-lai');
$res = Records::list('customers', ['where' => "($lt IS NULL OR $lt < DATE_SUB(CURDATE(), INTERVAL 30 DAY))", 'limit' => 500]);
$ok(!in_array($ltId, array_map('intval', array_column($res['rows'], 'id')), true), 'contacted customer leaves stale filter');
$pdo->prepare("DELETE FROM ka_activity WHERE action = 'zalo' AND entity = 'customers' AND record_id = ?")->execute([$ltId]);
$pdo->prepare('DELETE FROM ka_customers WHERE id = ?')->execute([$ltId]);
// Việc quá hạn (?qua_han=1)
$pdo->exec("INSERT INTO ka_tasks (title, assignee, status, deadline) VALUES ('QH trễ', 'hoang', 'Cần làm', '2020-01-01 10:00:00'), ('QH xong', 'hoang', 'Hoàn thành', '2020-01-01 10:00:00')");
$res = Records::list('tasks', Records::overdueWhere(Records::def('tasks'), ['qua_han' => '1']) + ['limit' => 500]);
$titles = array_column($res['rows'], 'title');
$ok(in_array('QH trễ', $titles, true) && !in_array('QH xong', $titles, true), 'overdue tasks filter');
$ok(Records::overdueWhere(Records::def('customers'), ['qua_han' => '1']) === [], 'no overdue config for customers');
foreach (['cskh_cases', 'deals', 'purchase_orders'] as $k) {
    $r = Records::list($k, Records::overdueWhere(Records::def($k), ['qua_han' => '1']) + ['limit' => 5]);
    $ok(isset($r['rows']), 'overdue filter runs for ' . $k);
}
$pdo->exec("INSERT INTO ka_deals (name, stage, expected_date) VALUES ('QH deal trễ', 'Đàm phán', '2020-01-01'), ('QH deal chốt', 'Chốt hợp đồng', '2020-01-01')");
$names = array_column(Records::list('deals', Records::overdueWhere(Records::def('deals'), ['qua_han' => '1']) + ['limit' => 500])['rows'], 'name');
$ok(in_array('QH deal trễ', $names, true) && !in_array('QH deal chốt', $names, true), 'overdue deals use stage');
$pdo->exec("UPDATE ka_deals SET owner = 'hoang' WHERE name = 'QH deal trễ'");
$lb = LateBoard::byPerson();
$ok(($lb['hoang']['deals'] ?? 0) >= 1 && ($lb['hoang']['tasks'] ?? 0) >= 1 && str_contains(LateBoard::link('deals', 'hoang'), 'owner=hoang') && str_contains(LateBoard::link('deals', 'hoang'), 'qua_han=1'), 'late board groups overdue items per person across entities');
$ok((LateBoard::byPerson('hoang')['hoang'] ?? []) === ($lb['hoang'] ?? []) && count(LateBoard::byPerson('hoang')) === 1, 'late board for one person matches full board');
$keepLw = Settings::get('late_week_sent');
Settings::set('late_week_sent', '');
$mon = strtotime('next monday 09:00');
$lm = LateBoard::cron($mon);
$ok($lm && str_contains($lm[0], 'mục trễ hạn') && LateBoard::cron($mon) === [] && LateBoard::cron(strtotime('next tuesday 09:00')) === [], 'monday late summary sent once to managers: ' . ($lm[0] ?? ''));
Settings::set('late_week_sent', (string) $keepLw);
$keepLn = Settings::get('late_nudge_at');
Settings::set('late_nudge_at', '');
$n1 = LateBoard::nudgeAll('Test QL', 'nobody', 1900000000);
$n2 = LateBoard::nudgeAll('Test QL', 'nobody', 1900000000 + 600);
$ok(is_int($n1) && $n1 >= 1 && is_string($n2) && (int) Records::query("SELECT COUNT(*) n FROM ka_notifications WHERE username = 'hoang' AND body LIKE 'Test QL nhắc: bạn đang trễ hạn%'")[0]['n'] === 1, 'nudge all late people once, 2h limit');
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE 'Test QL nhắc:%'");
Settings::set('late_nudge_at', (string) $keepLn);
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE 'Đầu tuần: đội đang có%'");
$pdo->exec("DELETE FROM ka_deals WHERE name LIKE 'QH deal%'");
$td = Records::def('tasks');
$ok(Records::isOverdue($td, ['deadline' => '2020-01-01 10:00:00', 'status' => 'Cần làm']) && !Records::isOverdue($td, ['deadline' => '2020-01-01 10:00:00', 'status' => 'Hoàn thành'])
    && !Records::isOverdue($td, ['deadline' => '2099-01-01 10:00:00', 'status' => 'Cần làm']), 'isOverdue');
$all = Records::list('tasks', Records::overdueWhere($td, ['qua_han' => '1']) + ['limit' => 1000])['total'];
$one = Records::list('tasks', Records::overdueWhere($td, ['qua_han' => '1']) + ['limit' => 1])['total'];
$ok($all >= 1 && $one === $all && str_contains((string) file_get_contents(__DIR__ . '/../app/views/records/list.php'), "late_n"), 'overdue badge count (limit 1 total) = full count');
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/views/records/form.php'), 'rec-late-banner'), 'detail page shows overdue banner');
$rt = (string) file_get_contents(__DIR__ . '/../app/routes.php');
$ok(str_contains($rt, "case 'ql-doi-han-nhanh'") && str_contains($rt, "'ql-doi-han-nhanh', ") && str_contains($rt, 'Xin dời hạn'), 'quick move route registered, assignee of others task must ask');
$ok(str_contains($rt, "'Số ngày trễ'"), 'csv export adds late days column for overdue entities');
$pdo->exec("DELETE FROM ka_tasks WHERE title IN ('QH trễ', 'QH xong')");
// Bộ lọc đã lưu (riêng từng người)
$_SESSION['user'] = ['username' => 'sv_test', 'name' => 'SV', 'role' => '', 'initials' => 'S'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
$ok(SavedViews::clean('orders', ['p' => 'ql', 'con_no' => '1', 'pg' => '2', 'x' => ['a'], 'Bad-Key' => '1', 'status' => 'Mới']) === ['e' => 'orders', 'con_no' => '1', 'status' => 'Mới'], 'saved view params cleaned');
$ok(SavedViews::add('orders', '', ['con_no' => '1']) !== null && SavedViews::add('orders', 'Nợ', []) !== null, 'name + filter required');
$ok(SavedViews::add('orders', 'Nợ', ['con_no' => '1']) === null && SavedViews::add('orders', 'Nợ', ['con_no' => '1', 'status' => 'Mới']) === null && count(SavedViews::get('orders')) === 1, 'same name overwrites');
$ok(SavedViews::same(SavedViews::get('orders')[0]['q'], ['status' => 'Mới', 'e' => 'orders', 'con_no' => '1']), 'same() ignores order');
SavedViews::remove('orders', 0);
$ok(SavedViews::get('orders') === [], 'removed');
$pdo->exec("DELETE FROM ka_settings WHERE k = 'loc_sv_test'");
echo $fails ? "LISTSUMS FAIL\n" : "LISTSUMS OK\n";
exit($fails ? 1 : 0);

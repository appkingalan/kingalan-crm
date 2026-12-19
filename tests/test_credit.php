<?php
// Hạn mức công nợ: nợ hiện tại / quá hạn, đơn vượt hạn mức hoặc khách nợ quá hạn => nhắc, Lưu lần nữa mới tạo; thu tiền không bị chặn.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::def('customers');
Records::rows('customers', ['limit' => 1]); // đảm bảo cột mới đã có
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'CRT'");
    $pdo->exec("DELETE FROM ka_customers WHERE name = 'CRT đại lý'");
    $pdo->exec("DELETE FROM ka_products WHERE name = 'CRT sản phẩm'");
};
$clean();
$pdo->exec("INSERT INTO ka_customers (name, credit_limit, pay_days) VALUES ('CRT đại lý', 10000000, 30)");
$cid = (int) $pdo->lastInsertId();
$item = static fn (int $v) => json_encode([['product_id' => 0, 'name' => 'Hàng CRT', 'qty' => 1, 'price' => $v]]);
$ins = $pdo->prepare("INSERT INTO ka_orders (customer_id, order_date, items, total, paid, status, note) VALUES (?, ?, ?, ?, ?, ?, 'CRT')");
$ins->execute([$cid, date('Y-m-d', strtotime('-40 day')), $item(3000000), 3000000, 1000000, 'Đã giao']); // nợ 2tr quá hạn 10 ngày
$ins->execute([$cid, date('Y-m-d', strtotime('-5 day')), $item(5000000), 5000000, 0, 'Đã giao']);          // nợ 5tr trong hạn
$ins->execute([$cid, date('Y-m-d', strtotime('-60 day')), $item(9000000), 9000000, 0, 'Đã huỷ']);          // huỷ: không tính
$s = Credit::status($cid);
$ok($s['debt'] === 7000000.0 && $s['overdue'] === 2000000.0 && $s['late_orders'] === 1 && $s['late_days'] === 10, 'status: debt 7tr, overdue 2tr, 10 days late: ' . json_encode($s));
$pdo->prepare("UPDATE ka_customers SET owner = 'hoang' WHERE id = ?")->execute([$cid]);
$r = array_values(array_filter(Credit::risky(), static fn ($x) => $x['id'] === $cid));
$ok(count($r) === 1 && $r[0]['overdue'] === 2000000.0 && $r[0]['over'] === 0.0, 'risky list has overdue customer');
$ok((Reminders::digest()['hoang']['debt'] ?? 0) >= 1, 'morning digest counts debt for owner');
$ok(in_array('no-qua-han', array_column(Today::items(), 'key'), true), 'today item present');
unset($_SESSION['ka_credit_ok']);
$new = ['customer_id' => $cid, 'total' => 1000000, 'paid' => 0, 'status' => 'Mới'];
$w = Credit::check($new, null);
$ok($w !== null && str_contains($w, 'quá hạn') && !str_contains($w, 'vượt hạn mức'), 'new order within limit but overdue debt warns: ' . $w);
$ok(Credit::check($new, null) === null, 'second save goes through');
$big = ['customer_id' => $cid, 'total' => 4000000, 'paid' => 0, 'status' => 'Mới'];
$w = Credit::check($big, null);
$ok($w !== null && str_contains($w, 'vượt hạn mức'), 'over limit warns');
$ok(Credit::check(['status' => 'Đã huỷ'] + $big, null) === null, 'cancelled order never blocked');
unset($_SESSION['ka_credit_ok']);
$oid = (int) Records::query("SELECT id FROM ka_orders WHERE note = 'CRT' AND total = 5000000")[0]['id'];
$old = Records::find('orders', $oid);
$ok(Credit::check(['paid' => 2000000] + $old, $old) === null, 'payment on existing order not blocked');
$ok(Credit::check(['total' => 9000000] + $old, $old) !== null, 'raising existing order over limit warns');
unset($_SESSION['ka_credit_ok']);
// Qua Records::save (Hooks::before)
$pid = (int) (Records::query('SELECT id FROM ka_products ORDER BY id LIMIT 1')[0]['id'] ?? 0);
if (!$pid) { $pdo->exec("INSERT INTO ka_products (name) VALUES ('CRT sản phẩm')"); $pid = (int) $pdo->lastInsertId(); }
$in = ['customer_id' => (string) $cid, 'order_date' => date('Y-m-d'), 'items' => ['product_id' => [$pid], 'qty' => ['1'], 'price' => ['4000000']], 'status' => 'Mới', 'note' => 'CRT'];
[$id1, $err] = Records::save('orders', $in);
$ok(is_string($err) && str_contains($err, 'Lưu thêm lần nữa'), 'save refused first time: ' . var_export($err, true));
[$id2, $err] = Records::save('orders', $in);
$ok($err === null && $id2 > 0, 'save again creates order');
// KA AI: hồ sơ khách theo tên (không dấu cũng được) + công nợ
$pdo->prepare("UPDATE ka_customers SET phone = '0987 000 111' WHERE id = ?")->execute([$cid]);
$r = AiTools::customer('crt dai ly');
$ok($r['tim_thay'] === 1 && isset($r['khach'][0]['con_no']) && isset($r['khach'][0]['han_muc']), 'AI customer by unaccented name ' . json_encode($r, JSON_UNESCAPED_UNICODE));
$ans = (string) AiOffline::answer('khách 0987000111 còn nợ không');
$ok(str_contains($ans, 'CRT đại lý') && str_contains($ans, 'Còn nợ'), 'AI customer by phone: ' . $ans);
$ok(str_contains((string) AiOffline::answer('thông tin khách khongtontai123'), 'Không tìm thấy'), 'AI customer not found');
// KA AI: tra đơn theo mã + theo khách
$code = (string) (Records::query('SELECT code FROM ka_orders WHERE id = ?', [$id2])[0]['code'] ?? '');
$ans = (string) AiOffline::answer('đơn ' . $code . ' tới đâu rồi');
$ok($code !== '' && str_contains($ans, $code) && str_contains($ans, 'Mới'), 'AI order by code: ' . $ans);
$r = AiTools::orderLookup('CRT đại lý');
$ok(($r['tim_thay'] ?? 0) >= 1, 'AI orders by customer ' . json_encode($r, JSON_UNESCAPED_UNICODE));
$ok(str_contains((string) AiOffline::answer('đơn DH9999-999 tới đâu'), 'Không tìm thấy'), 'AI order not found');
$t = Credit::reminderText($cid);
$ok(str_contains($t, 'CRT đại lý') && str_contains($t, 'Tổng còn nợ') && str_contains($t, 'quá hạn'), 'debt reminder text: ' . $t);
$ok(str_contains(zalo_msg_btn('x', '0987 000 111', 'Nhắc nợ qua Zalo'), 'zalo.me/0987000111') && str_contains(zalo_msg_btn('x', '', 'Nhắc nợ qua Zalo'), 'Nhắc nợ (chép tin)'), 'zalo msg button');
$ok(str_contains(zalo_msg_btn('x', '', 'A', 'pill', 'customers:' . $cid . ':nhac-no'), 'data-log="customers:'), 'zalo btn log attr');
Contact::log('customers', $cid, 'nhac-no');
$ok(str_starts_with(Contact::note('customers', $cid, 'nhac-no'), 'đã nhắc ') && Contact::note('customers', $cid, 'sinh-nhat') === '', 'contact note');
Contact::log('tasks', 987654, 'nhac-viec');
$ok(str_starts_with(Contact::note('tasks', 987654, 'nhac-viec'), 'đã nhắc ') && (Records::query("SELECT action FROM ka_activity WHERE entity = 'tasks' AND record_id = 987654")[0]['action'] ?? '') === 'nhac', 'task reminder log');
$pdo->exec("DELETE FROM ka_activity WHERE entity = 'tasks' AND record_id = 987654");
$ok(Contact::nudgeTarget('approvals', ['status' => 'Chờ duyệt', 'approver' => 'ka_x', 'created_by' => 'hoang']) === 'ka_x' && Contact::nudgeTarget('approvals', ['status' => 'Đã duyệt', 'approver' => 'ka_x']) === null
    && Contact::nudgeTarget('tasks', ['status' => 'Hoàn thành', 'assignee' => 'ka_x']) === null, 'nudge targets');
$pdo->prepare("DELETE FROM ka_activity WHERE action = 'zalo' AND entity = 'customers' AND record_id = ?")->execute([$cid]);
// Xin dời hạn việc: người làm xin, người giao đồng ý => hạn đổi + báo
$as = static function (string $u): void { $_SESSION['user'] = ['username' => $u, 'name' => $u, 'role' => '', 'initials' => 'X']; (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null); };
$dl = date('Y-m-d H:i:00', strtotime('-1 day'));
$pdo->prepare("INSERT INTO ka_tasks (title, assignee, created_by, deadline, status, priority) VALUES ('EXT việc', 'ext_lam', 'ext_giao', ?, 'Đang làm', 'Trung bình')")->execute([$dl]);
$tid = (int) $pdo->lastInsertId();
$t = Records::find('tasks', $tid);
$as('ext_giao');
$ok(!Extend::canAsk($t) && Extend::ask($t, date('Y-m-d\TH:i', strtotime('+2 day')), 'x') !== null, 'only assignee can ask');
$as('ext_lam');
$ok(Extend::canAsk($t) && Extend::ask($t, date('Y-m-d\TH:i', strtotime('+2 day')), '') !== null && Extend::ask($t, date('Y-m-d\TH:i', strtotime('-2 day')), 'kẹt') !== null, 'reason + future date required');
$new = date('Y-m-d H:i', strtotime('+2 day 10:00'));
$ok(Extend::ask($t, str_replace(' ', 'T', $new), 'Chờ NCC giao mẫu') === null, 'assignee asks');
$p = Extend::pending($tid);
$ok($p && $p['to'] === $new . ':00' && $p['why'] === 'Chờ NCC giao mẫu', 'pending request: ' . json_encode($p, JSON_UNESCAPED_UNICODE));
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = 'ext_giao' AND body LIKE '%xin dời hạn%'") === 1, 'giver notified once');
$ok(Extend::decide($t, true) !== null, 'assignee cannot approve own request');
$w = Extend::waiting('ext_giao');
$ok(count($w) === 1 && $w[0]['id'] === $tid && Extend::waiting('ext_lam') === [], 'waiting list for giver');
$ok((bool) array_filter(Reminders::mine('ext_giao'), static fn ($i) => str_contains($i['label'], 'đề xuất dời hạn') && str_contains($i['link'], '#doi-han')), 'my-work item for giver');
$as('ext_giao');
$ok(Extend::decide($t, true, 'Ok') === null && substr((string) Records::find('tasks', $tid)['deadline'], 0, 16) === $new && Extend::pending($tid) === null, 'giver approves -> deadline moved');
$ok(Extend::waiting('ext_giao') === [], 'waiting cleared after decision');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = 'ext_lam' AND body LIKE '%đồng ý dời hạn%'") === 1 && (int) Records::scalar("SELECT COUNT(*) FROM ka_comments WHERE entity = 'tasks' AND record_id = ?", [$tid]) === 2, 'assignee notified + comments logged');
$pdo->prepare("DELETE FROM ka_comments WHERE entity = 'tasks' AND record_id = ?")->execute([$tid]);
$pdo->prepare("DELETE FROM ka_activity WHERE entity = 'tasks' AND record_id = ?")->execute([$tid]);
$pdo->prepare('DELETE FROM ka_tasks WHERE id = ?')->execute([$tid]);
$pdo->exec("DELETE FROM ka_notifications WHERE username IN ('ext_lam', 'ext_giao')");
$clean();
echo $fails ? "CREDIT FAIL\n" : "CREDIT OK\n";
exit($fails ? 1 : 0);

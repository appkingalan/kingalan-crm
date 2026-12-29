<?php
// Bảng điểm tuần: việc xong đúng hạn / trễ, việc đang trễ hạn, điểm danh, công thức điểm, gửi CEO sáng thứ Hai một lần.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$admin = Records::query("SELECT username FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")[0]['username'];
$pdo = Records::pdo();
$mon = Scorecard::monday(date('Y-m-d'));
$ok(date('N', strtotime($mon)) === '1' && $mon <= date('Y-m-d'), 'monday of current week');
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'SC test%'");
$ins = $pdo->prepare('INSERT INTO ka_tasks (title, assignee, deadline, status, progress, created_at, updated_at) VALUES (?, ?, ?, ?, 0, NOW(), ?)');
$now = date('Y-m-d H:i:s');
$ins->execute(['SC test đúng hạn', $admin, date('Y-m-d H:i:s', time() + 86400), 'Hoàn thành', $now]);
$ins->execute(['SC test trễ', $admin, date('Y-m-d H:i:s', time() - 3600), 'Hoàn thành', $now]);
$ins->execute(['SC test đang trễ', $admin, date('Y-m-d H:i:s', time() - 3600), 'Đang làm', $now]);
$before = Scorecard::week($mon, $admin)[0];
$ok($before['on_time'] >= 1 && $before['late_done'] >= 1 && $before['overdue'] >= 1, 'counts on-time, late and overdue tasks');
$ok($before['score'] === Scorecard::score($before), 'score follows formula');
$ok(Scorecard::score(['on_time' => 2, 'late_done' => 1, 'overdue' => 1, 'checkin' => 1, 'live_sec' => 36000, 'actions' => 25]) === 20 + 6 - 5 + 3 + 40 + 2, 'formula caps live hours at 40 points');
Settings::set('scorecard_sent', null);
$lastMon = date('Y-m-d', strtotime($mon . ' -7 day'));
$pdo->prepare("UPDATE ka_tasks SET updated_at = ? WHERE title = 'SC test đúng hạn'")->execute([$lastMon . ' 10:00:00']);
$monday9 = strtotime($mon . ' 09:00:00');
$msg = Scorecard::cron($monday9);
$ok(is_string($msg) && str_contains($msg, 'Bảng điểm tuần'), 'Monday report sent to CEO');
$ok(Scorecard::cron($monday9 + 600) === null, 'report sent once per week');
$ok(Scorecard::cron(strtotime($mon . ' 09:00:00 +1 day')) === null, 'no report on other days');
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'SC test%'");
// Đề xuất nhập hàng: SKU dưới mức tối thiểu => số nên nhập + tiền theo giá vốn
$pdo->exec("DELETE FROM ka_products WHERE sku = 'RO-TEST'");
$pdo->exec("INSERT INTO ka_products (sku, name, cost, min_stock, status) VALUES ('RO-TEST', 'Hàng test nhập', 10000, 15, 'Đang bán')");
$ro = array_values(array_filter(Live::reorder(), static fn ($r) => $r['sku'] === 'RO-TEST'));
$ok($ro && $ro[0]['qty'] === 30 && (int) $ro[0]['amount'] === 300000, 'reorder suggests 2 × min stock with cost');
$pdo->exec("DELETE FROM ka_products WHERE sku = 'RO-TEST'");
// Danh sách thiết lập ở Tổng quan: 10 mục, mục giá vốn nhận ra SKU đang bán chưa có giá vốn.
$pdo->exec("INSERT INTO ka_products (sku, name, status, cost) VALUES ('SU-TEST', 'SU test', 'Đang bán', NULL)");
TikTokShop::ensureStatsTable($pdo);
$pdo->exec("REPLACE INTO tiktok_sku_stats (sku, qty30, rev30, orders30) VALUES ('SU-TEST', 5, 500000, 5)");
$su = array_column(Setup::items(), null, 'key');
$ok(count($su) === 19 && !isset($su['guard']) && isset($su['birthday'], $su['comm'], $su['credit'], $su['ncc'], $su['fb'], $su['zalo'], $su['salary'], $su['company'], $su['cash'], $su['budget']) && !$su['cost']['done'] && str_contains($su['cost']['detail'], 'chưa có giá vốn'), 'setup list flags SKU without cost');
$pdo->exec("INSERT INTO ka_customers (name, status) VALUES ('SU nợ test', 'Đang hoạt động')");
$suc = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO ka_orders (code, customer_id, order_date, total, paid, status) VALUES ('SUO1', $suc, CURDATE(), 300000, 0, 'Mới')");
$su2 = array_column(Setup::items(), null, 'key');
$ok(!$su2['credit']['done'] && str_contains($su2['credit']['detail'], 'khách đang nợ'), 'setup flags debtor without pay terms: ' . $su2['credit']['detail']);
$pdo->exec("UPDATE ka_customers SET pay_days = 30 WHERE id = $suc");
$su3 = array_column(Setup::items(), null, 'key');
$ok(!str_contains($su3['credit']['detail'], (string) $su2['credit']['detail']) || $su3['credit']['done'], 'debtor with pay_days no longer counted');
$pdo->exec("DELETE FROM ka_orders WHERE code = 'SUO1'");
$pdo->exec("DELETE FROM ka_customers WHERE id = $suc");
$pdo->exec("DELETE FROM ka_products WHERE sku = 'SU-TEST'");
$pdo->exec("DELETE FROM tiktok_sku_stats WHERE sku = 'SU-TEST'");
// Tuổi nợ phải thu: đơn 70 ngày chưa thu đủ rơi vào nhóm 61–90, đơn huỷ không tính.
$pdo->exec("INSERT INTO ka_customers (name, status) VALUES ('AG test đại lý', 'Đang hoạt động')");
$cid = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO ka_orders (code, customer_id, order_date, total, paid, status) VALUES ('AG1', ?, ?, 1000000, 400000, 'Đã giao'), ('AG2', ?, ?, 500000, 0, 'Đã huỷ'), ('AG3', ?, CURDATE(), 200000, 0, 'Mới')")
    ->execute([$cid, date('Y-m-d', strtotime('-70 day')), $cid, date('Y-m-d', strtotime('-70 day')), $cid]);
$ag = array_values(array_filter(Live::debtAging(500), static fn ($r) => $r['id'] === $cid))[0] ?? null;
$ok($ag && (int) $ag['b90'] === 600000 && (int) $ag['b30'] === 200000 && (int) $ag['debt'] === 800000 && $ag['orders'] === 2, 'debt aging buckets, cancelled orders excluded');
$pdo->exec("DELETE FROM ka_orders WHERE customer_id = $cid");
$pdo->exec("DELETE FROM ka_customers WHERE id = $cid");
// Hàng tồn chậm bán: còn tồn, không xuất 60 ngày => có; vừa xuất tuần trước => không.
$pdo->exec("INSERT INTO ka_products (sku, name, status, cost) VALUES ('SL-SLOW', 'SL chậm', 'Đang bán', 10000), ('SL-FAST', 'SL nhanh', 'Đang bán', 10000)");
$slowId = (int) Records::scalar("SELECT id FROM ka_products WHERE sku = 'SL-SLOW'");
$fastId = (int) Records::scalar("SELECT id FROM ka_products WHERE sku = 'SL-FAST'");
$mv = $pdo->prepare('INSERT INTO ka_stock_moves (code, move_date, kind, product_id, qty) VALUES (?, ?, ?, ?, ?)');
$mv->execute(['SLT1', date('Y-m-d', strtotime('-100 day')), 'Nhập', $slowId, 50]);
$mv->execute(['SLT2', date('Y-m-d', strtotime('-90 day')), 'Xuất', $slowId, -5]);
$mv->execute(['SLT3', date('Y-m-d', strtotime('-100 day')), 'Nhập', $fastId, 50]);
$mv->execute(['SLT4', date('Y-m-d', strtotime('-7 day')), 'Xuất', $fastId, -5]);
$sl = array_column(Live::slowStock(500), null, 'sku');
$ok(isset($sl['SL-SLOW']) && (int) $sl['SL-SLOW']['value'] === 450000 && !isset($sl['SL-FAST']), 'slow stock: no out-move 60 days, value = stock × cost');
$pdo->exec("DELETE FROM ka_stock_moves WHERE code IN ('SLT1','SLT2','SLT3','SLT4')");
$pdo->exec("DELETE FROM ka_products WHERE sku IN ('SL-SLOW','SL-FAST')");
echo $fails ? "SCORECARD FAIL\n" : "SCORECARD OK\n";
exit($fails ? 1 : 0);

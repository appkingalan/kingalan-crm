<?php
// Phòng Live: khung giờ, đăng ký ca (không trùng), bắt đầu / kết thúc phiên, đơn + doanh thu tính lại từ đơn sàn, thu nhập, vi phạm.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$admin = Records::query("SELECT username, name FROM users WHERE level = 'admin' ORDER BY id LIMIT 1")[0];
$asAdmin = static fn () => (new ReflectionProperty(Perm::class, 'me'))->setValue(null, ['username' => $admin['username'], 'name' => $admin['name'], 'role' => '', 'initials' => 'A',
    'level' => 'admin', 'modules' => array_keys(Perm::MODULES), 'department_id' => null, 'active' => 1, 'id' => 0]);
$asAdmin();
$pdo = LiveRoom::db();
foreach (['ka_live_hosts', 'ka_live_shifts', 'ka_live_runs', 'ka_live_rules', 'ka_live_violations'] as $t) { $pdo->exec("DELETE FROM $t"); }
$pdo->exec("DELETE FROM tiktok_orders WHERE shop_id = 'LIVE1'");
Settings::set('live_nhac', null);
Settings::set('live_comm_base', 'shop'); // hoa hồng theo phiên LIVE: xem test_live_results.php

$s = LiveRoom::parseSlots("08:00-11:00, 23h-02h\n14-17");
$ok($s === [[480, 660], [840, 1020], [1380, 1560]], 'parse slots incl. overnight');
try { LiveRoom::parseSlots('abc'); $ok(false, 'bad slot rejected'); } catch (InvalidArgumentException) { $ok(true, 'bad slot rejected'); }
$ok(LiveRoom::slotLabel(1380, 1560) === '23h – 02h', 'slot label overnight');

$ok(LiveRoom::parseWatch("@Shop.A, https://www.tiktok.com/@shop_b/live?x=1\nshop.a") === ['shop.a', 'shop_b'], 'watch accounts parsed + deduped');
foreach (['https://evil.com/@a', 'a"onclick=1', 'javascript:alert(1)'] as $badW) {
    try { LiveRoom::parseWatch($badW); $ok(false, 'bad watch account rejected'); } catch (InvalidArgumentException) { $ok(true, 'bad watch account rejected'); }
}
Settings::set('live_watch', json_encode(['shop.a']));
$ok(LiveRoom::watchAccounts() === ['shop.a'] && LiveRoom::watchUrl('shop.a') === 'https://www.tiktok.com/@shop.a/live', 'watch accounts from settings + url');
Settings::set('live_watch', null);

$pdo->exec("INSERT IGNORE INTO tiktok_shops (shop_id, shop_name, access_token, refresh_token) VALUES ('LIVE1', 'Shop Live Test', 'x', 'y')");
$ok(isset(LiveRoom::channels()['tiktok:LIVE1']), 'channel list from connected shops');

$vy = LiveRoom::saveHost(['name' => 'Kiều Vy Test', 'wage_hour' => '120.000', 'commission_pct' => '1']);
$ngoc = LiveRoom::saveHost(['name' => 'Gia Ngọc Test', 'wage_hour' => '100000', 'commission_pct' => '0']);
$ok((int) LiveRoom::host($vy)['wage_hour'] === 120000, 'host wage parsed');

$d = date('Y-m-d', strtotime('+1 day'));
LiveRoom::register($vy, $d, 480, 660);
try { LiveRoom::register($ngoc, $d, 600, 720); $ok(false, 'overlap rejected'); } catch (InvalidArgumentException $e) { $ok(str_contains($e->getMessage(), 'Kiều Vy Test'), 'overlapping shift rejected with name'); }
LiveRoom::register($ngoc, $d, 660, 840);
$wk = LiveRoom::week(date('Y-m-d', strtotime('monday this week', strtotime($d))));
$ok(isset($wk['grid']['480-660'][$d]) && $wk['per_day'][$d] === 360, 'week grid + hours per day');

// Phiên tự động: đơn của kênh trong giờ live
$run = LiveRoom::start($vy, 'tiktok:LIVE1');
try { LiveRoom::start($ngoc, 'tiktok:LIVE1'); $ok(false, 'same channel twice rejected'); } catch (InvalidArgumentException) { $ok(true, 'one live per channel at a time'); }
$t0 = time() - 7200;
$pdo->prepare('UPDATE ka_live_runs SET started_at = ? WHERE id = ?')->execute([$t0, $run]);
$ins = $pdo->prepare("INSERT INTO tiktok_orders (shop_id, order_id, order_status, items_json, create_time, gmv) VALUES ('LIVE1', ?, ?, ?, ?, ?)");
$ins->execute(['L1', 'AWAITING_SHIPMENT', json_encode([['price' => 100000, 'qty' => 2]]), $t0 + 60, 180000]);
$ins->execute(['L2', 'COMPLETED', json_encode([['price' => 50000, 'qty' => 1]]), $t0 + 600, null]);
$ins->execute(['L3', 'CANCELLED', json_encode([['price' => 70000, 'qty' => 1]]), $t0 + 700, 70000]);
$ins->execute(['L4', 'UNPAID', json_encode([['price' => 90000, 'qty' => 1]]), $t0 + 800, 90000]);
$ins->execute(['L5', 'COMPLETED', json_encode([['price' => 999000, 'qty' => 1]]), $t0 - 60, 999000]);
$m = LiveRoom::metrics(LiveRoom::run($run));
$ok($m['orders'] === 2 && abs($m['rev'] - 230000) < 1, 'orders in window, GMV else items, unpaid/cancel/out-of-window excluded (' . $m['orders'] . '/' . $m['rev'] . ')');
$ok($m['cancel_orders'] === 1 && abs($m['cancel_rev'] - 70000) < 1, 'cancelled counted separately');
$m = LiveRoom::stop($run);
$ok(abs($m['wage'] - 240000) < 200 && abs($m['commission'] - 2300) < 1, 'income = hours × wage + revenue × %');
// Sàn cập nhật đơn huỷ sau => báo cáo tự đổi
$pdo->exec("UPDATE tiktok_orders SET order_status = 'CANCELLED' WHERE order_id = 'L2'");
$m2 = LiveRoom::metrics(LiveRoom::run($run));
$ok($m2['orders'] === 1 && $m2['cancel_orders'] === 2, 'report follows later marketplace sync');

// Báo cáo thủ công + tổng hợp
LiveRoom::saveManual(['host_id' => $ngoc, 'date' => date('Y-m-d', strtotime('-1 day')), 'from' => '20:00', 'to' => '23:00', 'tt_orders' => '5', 'tt_revenue' => '1.000.000', 'sp_orders' => '2', 'sp_revenue' => '300000']);
$runs = LiveRoom::runs(date('Y-m-d', strtotime('-1 day')), date('Y-m-d'));
$agg = LiveRoom::byHost($runs);
$ok(count($runs) === 2 && count($agg) === 2, 'runs + per-host summary');
$g = array_values(array_filter($agg, static fn ($x) => $x['host_id'] === $ngoc))[0];
$ok($g['sp_orders'] === 2 && abs($g['income'] - 300000) < 1, 'manual report income (3h × 100k)');
$bs = LiveRoom::bySlot($runs);
$ok($bs && array_sum(array_column($bs, 'n')) === 2 && $bs[0]['per_hour'] >= end($bs)['per_hour'], 'per-slot summary sorted by revenue/hour');
$sum = LiveRoom::cron(strtotime('today 09:00'));
$ok((bool) array_filter($sum, static fn ($m) => str_contains($m, 'Tổng kết live') && str_contains($m, 'Gia Ngọc Test')), 'morning summary of yesterday to managers');
$ok(!array_filter(LiveRoom::cron(strtotime('today 09:30')), static fn ($m) => str_contains($m, 'Tổng kết live')), 'summary sent once');
try { LiveRoom::saveManual(['host_id' => $ngoc, 'date' => date('Y-m-d', strtotime('+2 day')), 'from' => '20:00', 'to' => '22:00']); $ok(false, 'future manual rejected'); } catch (InvalidArgumentException) { $ok(true, 'future manual report rejected'); }

// Quy định + vi phạm + xoá mềm
$rule = LiveRoom::saveRule(['title' => 'Trễ giờ Live', 'body' => 'Có mặt trước giờ live', 'fine' => '50.000']);
LiveRoom::addViolation(['host_id' => $vy, 'rule_id' => $rule, 'vdate' => date('Y-m-d')]);
$f = LiveRoom::fines(date('Y-m-d'), date('Y-m-d'));
$ok(($f[$vy]['sum'] ?? 0) === 50000, 'violation uses rule fine');
LiveRoom::deleteRun($run);
$ok(LiveRoom::run($run) === null && (int) Records::query('SELECT COUNT(*) c FROM ka_live_runs WHERE id = ?', [$run])[0]['c'] === 1, 'delete keeps data (soft delete)');

// Nhắc ca + phát hiện trễ (cron)
$nowMin = (int) date('G') * 60 + (int) date('i');
if ($nowMin >= 30 && $nowMin < 1300) {
    $sid = LiveRoom::register($vy, date('Y-m-d'), $nowMin - 20, $nowMin + 60);
    $sent = LiveRoom::cron();
    $ok((bool) array_filter($sent, static fn ($m) => str_contains($m, 'Chưa bắt đầu live: Kiều Vy Test')), 'cron warns shift not started');
    $ok(LiveRoom::cron() === [], 'cron warns only once');
    $r2 = LiveRoom::start($vy, 'tiktok:LIVE1');
    $pdo->prepare('UPDATE ka_live_runs SET started_at = ? WHERE id = ?')->execute([strtotime('today') + ($nowMin - 5) * 60, $r2]);
    $ok(LiveRoom::lateMin(LiveRoom::run($r2)) === 15, 'late minutes vs registered shift');
    LiveRoom::stop($r2);
} else {
    echo "SKIP cron test near midnight\n";
}

// Nhân viên: chỉ thao tác cho chính mình
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, ['username' => 'nv-live', 'name' => 'NV', 'role' => '', 'initials' => 'N', 'level' => 'staff', 'modules' => ['tmdt'], 'department_id' => null, 'active' => 1, 'id' => 0]);
try { LiveRoom::start($ngoc, 'tiktok:LIVE1'); $ok(false, 'staff blocked'); } catch (InvalidArgumentException) { $ok(true, 'staff cannot start live for others'); }
try { LiveRoom::saveRule(['title' => 'x']); $ok(false, 'staff rule blocked'); } catch (InvalidArgumentException) { $ok(true, 'staff cannot edit rules'); }
// Toàn quyền Studio Live (không phải quản lý): làm được như quản lý trong Studio Live, không hơn ở nơi khác
$ok(!Perm::managesLive() && !LiveRoom::canAct($ngoc) && !Agents::can('team-live'), 'plain staff has no full live rights');
$lmOld = Settings::get('live_managers');
Perm::setLiveManager('nv-live', true);
$ok(Perm::managesLive() && Perm::seesLive() && Perm::setsLiveTarget() && !Perm::isManager(), 'full live rights without being a manager');
$ok(in_array('live-lich', Perm::allSubs(['username' => 'nv-live', 'level' => 'staff', 'modules' => '', 'subs' => '', 'department_id' => null]), true), 'full live rights include every Studio Live item');
$ld = date('Y-m-d', strtotime('+40 day'));
$ls = LiveRoom::register($ngoc, $ld, 480, 660);
$ok($ls > 0, 'registers a shift for another host');
LiveRoom::unregister($ls);
$lr = LiveRoom::saveRule(['title' => 'LMTEST', 'fine' => '1000']);
LiveRoom::deleteRule($lr);
$ok(true, 'edits rules');
$ls = ['id' => 1, 'created_by' => 'nguoi-khac', 'host' => 'nguoi-khac'];
$ok(Perm::canEdit(Records::def('live_sessions'), $ls) && Perm::canDelete(Records::def('live_sessions'), $ls), 'edits any live log entry');
$ok(!Perm::canEdit(Records::def('tasks'), ['id' => 1, 'created_by' => 'nguoi-khac']) && !Agents::can('bao-cao') && !Perm::managesAccounts(), 'nothing more outside Studio Live');
Perm::setLiveManager('nv-live', false);
$ok(!Perm::managesLive(), 'full live rights removed');
Settings::set('live_managers', $lmOld);
$asAdmin();
$pdo->exec("DELETE FROM tiktok_orders WHERE shop_id = 'LIVE1'");
$pdo->exec("DELETE FROM tiktok_shops WHERE shop_id = 'LIVE1'");
Settings::set('live_comm_base', null);
echo $fails ? "LIVE ROOM FAIL\n" : "LIVE ROOM OK\n";
exit($fails ? 1 : 0);

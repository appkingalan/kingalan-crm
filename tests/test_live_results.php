<?php
// Kết quả live từng bạn: khớp phiên TikTok của kênh công ty, bỏ KOC ngoài, chia phiên chung, gán phiên, chờ số, target + thưởng vượt.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$me = static fn (string $lv) => (new ReflectionProperty(Perm::class, 'me'))->setValue(null, ['username' => 't-' . $lv, 'name' => 'T', 'role' => '', 'initials' => 'A', 'level' => $lv, 'modules' => array_keys(Perm::MODULES), 'department_id' => null, 'active' => 1, 'id' => 0]);
$me('admin');
$pdo = LiveRoom::db();
TikTokLive::ready();
$keep = [];
foreach (['live_watch', 'tt_live_latest', 'live_target_month', 'live_bonus_pct', 'live_comm_base'] as $k) { $keep[$k] = Settings::get($k); }
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM tiktok_lives WHERE shop_id = 'LR1'");
    $pdo->exec("DELETE FROM ka_live_runs WHERE channel = 'tiktok:LR1' OR note = 'LRTEST'");
    $pdo->exec("DELETE FROM ka_live_hosts WHERE name LIKE 'LR %'");
};
$clean();
Settings::set('live_watch', json_encode(['kenh.cty', 'kenh.hai']));
Settings::set('tt_live_latest', '2025-03-20');
Settings::set('live_target_month', null);
Settings::set('live_bonus_pct', null);
$a = LiveRoom::saveHost(['name' => 'LR An']);
$b = LiveRoom::saveHost(['name' => 'LR Bình']);
$t = static fn (string $s) => strtotime($s);
$live = static fn (string $id, string $u, string $s, string $e, float $gmv, int $o, int $v) => $pdo->prepare("INSERT INTO tiktok_lives (shop_id, id, title, username, start_time, end_time, gmv, sku_orders, viewers, avg_view_sec) VALUES ('LR1', ?, 'x', ?, ?, ?, ?, ?, ?, 30)")->execute([$id, $u, $t($s), $t($e), $gmv, $o, $v]);
$run = static fn (int $h, string $s, string $e) => $pdo->prepare("INSERT INTO ka_live_runs (host_id, kind, channel, started_at, ended_at) VALUES (?, 'auto', 'tiktok:LR1', ?, ?)")->execute([$h, $t($s), $t($e)]);
$get = static function (string $f, string $to, int $h): array { foreach (LiveResults::report($f, $to)['people'] as $p) { if ($p['who'] === 'h' . $h) { return $p; } } return ['rows' => [], 'sum' => LiveResults::sum([])]; };

// 1) Phiên khớp kênh công ty, phiên KOC ngoài trùng giờ bị bỏ, kênh công ty thứ hai trùng ít hơn thì không gộp
$live('1', 'Kenh.Cty', '2025-03-10 08:00', '2025-03-10 11:00', 3000000, 30, 1000);
$live('2', 'koc_ngoai', '2025-03-10 08:00', '2025-03-10 11:00', 9000000, 90, 9000);
$live('3', 'kenh.hai', '2025-03-10 10:00', '2025-03-10 12:00', 500000, 5, 100);
$run($a, '2025-03-10 08:02', '2025-03-10 11:00');
$p = $get('2025-03-10', '2025-03-10', $a);
$ok(count($p['rows']) === 1 && (int) round($p['sum']['rev']) === 3000000 && (int) round($p['sum']['orders']) === 30 && !$p['sum']['split'], 'own live matched in full, outside KOC ignored');
$rep = LiveResults::report('2025-03-10', '2025-03-10');
$ok(array_column($rep['open'], 'id') == ['3'], 'only the unclaimed company live is open');

// 2) Hai bạn chung một phiên: chia theo giờ, tổng bằng đúng số TikTok
$live('4', 'kenh.cty', '2025-03-11 08:00', '2025-03-11 12:00', 4000000, 40, 400);
$run($a, '2025-03-11 08:00', '2025-03-11 11:00');
$run($b, '2025-03-11 11:00', '2025-03-11 12:00');
$pa = $get('2025-03-11', '2025-03-11', $a);
$pb = $get('2025-03-11', '2025-03-11', $b);
$ok((int) round($pa['sum']['rev']) === 3000000 && (int) round($pb['sum']['rev']) === 1000000 && $pa['sum']['split'], 'shared live split by hours');
$ok((int) round(LiveResults::report('2025-03-11', '2025-03-11')['total']['rev']) === 4000000, 'split adds up to the TikTok number');

// 3) Gán phiên cho bạn khác, bỏ gán, chặn KOC ngoài + nhân viên
LiveResults::assign(['LR1:3'], $b);
$ok((int) $get('2025-03-10', '2025-03-10', $b)['sum']['rev'] === 500000 && !LiveResults::report('2025-03-10', '2025-03-10')['open'], 'assigned live counts for the host');
$ok((int) round($get('2025-03-10', '2025-03-10', $a)['sum']['rev']) === 3000000, 'assignment does not change the other host');
LiveResults::assign(['LR1:3'], 0);
$ok(count(LiveResults::report('2025-03-10', '2025-03-10')['open']) === 1, 'unassign');
try { LiveResults::assign(['LR1:2'], $b); $ok(false, 'outside KOC refused'); } catch (InvalidArgumentException) { $ok(true, 'outside KOC cannot be assigned'); }
$me('staff');
try { LiveResults::assign(['LR1:3'], $b); $ok(false, 'staff refused'); } catch (InvalidArgumentException) { $ok(true, 'staff cannot assign'); }
$me('admin');

// 4) Phiên sau ngày TikTok có số: chờ, không cộng 0 vào doanh thu / giờ
$live('5', 'kenh.cty', '2025-03-21 08:00', '2025-03-21 10:00', 0, 0, 0);
$run($a, '2025-03-21 08:00', '2025-03-21 10:00');
$p = $get('2025-03-10', '2025-03-21', $a);
$ok($p['rows'][0]['state'] === 'cho' && $p['sum']['n'] === 3 && $p['sum']['n_ok'] === 2 && abs($p['sum']['per_hour'] - 6000000 / ($p['sum']['sec_ok'] / 3600)) < 1, 'pending session not averaged as zero');

// 4b) Hoa hồng theo doanh thu riêng của phiên LIVE; chờ số thì chưa cộng; chuyển lại cách cũ được
Settings::set('live_comm_base', null);
$pdo->exec("UPDATE ka_live_runs SET commission_pct = 2, wage_hour = 100000 WHERE channel = 'tiktok:LR1'");
$byDay = static function (string $d) use ($a): array { return LiveRoom::runs($d, $d, $a)[0]['m']; };
$x = $byDay('2025-03-11');
$ok((int) $x['commission'] === 60000 && (int) $x['income'] === 360000 && $x['comm_state'] === 'ok', 'commission on the host share of the LIVE revenue');
$x = $byDay('2025-03-21');
$ok($x['comm_state'] === 'cho' && (int) $x['income'] === 200000, 'pending LIVE: hourly pay only');
Settings::set('live_comm_base', 'shop');
$ok((int) $byDay('2025-03-11')['commission'] === 0 && $byDay('2025-03-11')['comm_state'] === 'ok', 'switch back to shop orders in the window');
Settings::set('live_comm_base', null);

// 5) Nhập tay
LiveRoom::saveManual(['host_id' => $b, 'date' => '2025-03-12', 'from' => '08:00', 'to' => '10:00', 'sp_orders' => '7', 'sp_revenue' => '700.000', 'note' => 'LRTEST']);
$ok((int) $get('2025-03-12', '2025-03-12', $b)['sum']['rev'] === 700000, 'manual session counted');

// 6) Target: 210 triệu => 6% của 10 triệu ; đúng 200 triệu => 0
$ok(LiveResults::bonus(210000000) === 600000.0 && LiveResults::bonus(200000000) === 0.0 && LiveResults::bonus(5) === 0.0, 'bonus = 6% of the part above 200 million');
$live('6', 'kenh.cty', '2025-03-15 08:00', '2025-03-15 10:00', 206000000, 900, 9000);
LiveResults::assign(['LR1:6'], $a);
$m = array_column(LiveResults::month('2025-03'), null, 'who');
$ok((int) round($m['h' . $a]['rev']) === 212000000 && (int) $m['h' . $a]['bonus'] === 720000 && (int) $m['h' . $b]['bonus'] === 0, 'month total + bonus per host');
$pdo->exec("UPDATE ka_live_hosts SET commission_pct = 1 WHERE id = $a");
$m = array_column(LiveResults::month('2025-03'), null, 'who');
// 2 phiên tự bấm (3tr + 3tr) × 2% lúc bắt đầu + phiên được gán 206tr × 1% hiện tại
$ok((int) $m['h' . $a]['commission'] === 120000 + 2060000 && $m['h' . $a]['wait'] === 1, 'monthly commission incl. assigned lives (' . $m['h' . $a]['commission'] . ')');
// Target riêng từng bạn từng tháng: trưởng phòng Livestream điền, nhân viên khác thì không
LiveResults::saveTargets('2025-03', ['h' . $a => '210.000.000', 'h' . $b => '1.000.000']);
$m = array_column(LiveResults::month('2025-03'), null, 'who');
$ok($m['h' . $a]['target'] === 210000000 && (int) $m['h' . $a]['bonus'] === 120000 && $m['h' . $b]['target'] === 1000000, 'own target per host drives the bonus');
$ok(array_column(LiveResults::month('2025-04'), null, 'who')['h' . $a]['target'] === 200000000, 'other months keep the default target');
foreach (['0', '***', '-5'] as $x) { try { LiveResults::saveTargets('2025-03', ['h' . $a => $x]); $ok(false, "bad target $x"); } catch (InvalidArgumentException) { $ok(true, "target $x refused"); } }
LiveResults::saveTargets('2025-03', ['h' . $a => '', 'h' . $b => '']);
$ok(LiveResults::targets('2025-03') === [], 'blank goes back to the default');
$dep = Records::query("SELECT id, head FROM ka_departments WHERE name = 'Livestream'")[0];
$me('staff');
try { LiveResults::saveTargets('2025-03', ['h' . $a => '5']); $ok(false, 'staff target'); } catch (InvalidArgumentException) { $ok(true, 'plain staff cannot set targets'); }
$pdo->prepare("UPDATE ka_departments SET head = 't-staff' WHERE id = ?")->execute([$dep['id']]);
$ok(LiveResults::saveTargets('2025-03', ['h' . $a => '205000000']) === 1 && !Perm::isManager() && Perm::liveTeam(), 'head of Livestream sets targets');
try { LiveResults::saveGoal('1', '99'); $ok(false, 'lead bonus rate'); } catch (InvalidArgumentException) { $ok(true, 'head cannot change the bonus rate'); }
$pdo->prepare('UPDATE ka_departments SET head = ? WHERE id = ?')->execute([$dep['head'], $dep['id']]);
$pdo->exec("DELETE FROM ka_live_targets WHERE ym = '2025-03'");
$me('admin');
// Shopee: hiện trong kết quả, không vào target / thưởng / hoa hồng, vẫn có lương giờ
$pdo->exec("UPDATE ka_live_hosts SET commission_pct = 5 WHERE id = $b");
LiveRoom::saveManual(['host_id' => $b, 'date' => '2025-03-13', 'from' => '08:00', 'to' => '10:00', 'tt_orders' => '3', 'tt_revenue' => '300.000', 'sp_orders' => '9', 'sp_revenue' => '900.000.000', 'note' => 'LRTEST']);
$x = LiveRoom::runs('2025-03-13', '2025-03-13', $b)[0]['m'];
$ok((int) $x['commission'] === 15000 && (int) $get('2025-03-13', '2025-03-13', $b)['sum']['rev'] === 900300000, 'manual session: commission on the TikTok part only');
$m = array_column(LiveResults::month('2025-03'), null, 'who');
$ok((int) round($m['h' . $b]['rev']) === 1300000 && (int) $m['h' . $b]['bonus'] === 0, 'Shopee revenue does not count toward target or bonus');
$sp = LiveRoom::metrics(['id' => 0, 'host_id' => $b, 'kind' => 'auto', 'channel' => 'shopee:1', 'started_at' => $t('2025-03-14 08:00'), 'ended_at' => $t('2025-03-14 10:00'), 'wage_hour' => 100000, 'commission_pct' => 5]);
$ok($sp['comm_state'] === 'shopee' && (int) $sp['income'] === 200000, 'Shopee session: hourly pay only');
$ok(LiveRoom::tiktokLive(Records::query("SELECT * FROM ka_live_runs WHERE host_id = ? ORDER BY started_at LIMIT 1", [$a])[0])['id'] === '1', 'session report no longer matches outside KOC');
$pdo->exec("DELETE FROM ka_live_assign WHERE shop_id = 'LR1'");
$clean();
foreach ($keep as $k => $v) { Settings::set($k, $v); }
echo $fails ? "LIVE RESULTS FAIL\n" : "LIVE RESULTS OK\n";
exit($fails ? 1 : 0);

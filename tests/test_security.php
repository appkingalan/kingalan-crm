<?php
// Trung tâm bảo mật (phần không qua web): mã hoá kho, live TikTok ngoài lịch Phòng Live => cảnh báo 1 lần, live trong ca / có phiên => không báo.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$admin = Records::query("SELECT username, name FROM users WHERE level = 'admin' ORDER BY id LIMIT 1")[0];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, ['username' => $admin['username'], 'name' => $admin['name'], 'role' => '', 'initials' => 'A',
    'level' => 'admin', 'modules' => array_keys(Perm::MODULES), 'department_id' => null, 'active' => 1, 'id' => 0]);

$c = Security::enc('mật khẩu bí mật');
$ok(str_starts_with($c, 'v1:') && Security::dec($c) === 'mật khẩu bí mật', 'encrypt / decrypt round trip');
$ok(Security::enc('a') !== Security::enc('a'), 'random IV per value');
try { Security::dec('v1:' . base64_encode(str_repeat('x', 40))); $ok(false, 'tampered rejected'); } catch (RuntimeException) { $ok(true, 'tampered ciphertext rejected'); }
$ok(Security::label('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit Version/17.0 Mobile Safari/604.1') === 'iPhone · Safari', 'device label');

if (!TikTokShop::configured()) { $_ENV['TIKTOK_APP_KEY'] = 'test-key'; $_ENV['TIKTOK_APP_SECRET'] = 'test-secret'; }
$ok(TikTokShop::configured(), 'TikTok configured for live check');
TikTokShop::db()->exec("INSERT IGNORE INTO tiktok_shops (shop_id, shop_name, access_token, refresh_token) VALUES ('SEC1', 'Shop Sec', 'x', 'y')");
TikTokLive::state();
$pdo = LiveRoom::db();
$pdo->exec("DELETE FROM tiktok_lives WHERE shop_id = 'SEC1'");
$pdo->exec("DELETE FROM ka_security_events WHERE kind = 'live-ngoai-lich'");
$t = strtotime(date('Y-m-d 03:10:00')) - 86400; // 3h sáng hôm qua, không ai đăng ký
$pdo->exec("INSERT INTO tiktok_lives (shop_id, id, title, username, start_time, end_time) VALUES ('SEC1', 'L1', 'Live lạ', 'qpcosmetiquevn', $t, " . ($t + 3600) . ')');
$host = LiveRoom::saveHost(['name' => 'Host Sec Test', 'wage_hour' => '1', 'commission_pct' => '0']);
$t2 = strtotime(date('Y-m-d 20:00:00')) - 86400;
$pdo->exec("INSERT INTO tiktok_lives (shop_id, id, title, username, start_time, end_time) VALUES ('SEC1', 'L2', 'Live đúng ca', 'taicochinhchu', $t2, " . ($t2 + 3600) . ')');
$pdo->prepare('INSERT IGNORE INTO ka_live_shifts (host_id, live_date, start_min, end_min) VALUES (?, ?, 1200, 1320)')->execute([$host, date('Y-m-d', $t2)]);
$line = Security::cronLives();
$ev = Records::query("SELECT title FROM ka_security_events WHERE kind = 'live-ngoai-lich' AND ref LIKE 'ttlive-SEC1-%'");
$ok(count($ev) === 1 && str_contains($ev[0]['title'], '@qpcosmetiquevn'), 'live outside schedule => one alert (in-shift live ignored)');
$ok(Security::cronLives() === null, 'same live not alerted twice');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE (body LIKE 'Live TikTok ngoài lịch%' OR body LIKE '%phiên live TikTok ngoài lịch%')") >= 1, 'admins notified');
$pdo->exec("DELETE FROM tiktok_lives WHERE shop_id = 'SEC1'");
$pdo->exec("DELETE FROM tiktok_shops WHERE shop_id = 'SEC1'");
echo $fails ? "FAILED $fails\n" : "SECURITY CRON OK\n";
exit($fails ? 1 : 0);

<?php
// Nhắc trả lời khách: chỉ 8h–22h, chờ quá 20 phút, tối đa 1 lần / giờ.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
CsInbox::db();
$pdo = Records::pdo();
$now = strtotime('today 10:00');
$pdo->exec("DELETE FROM cs_convs WHERE account = 'alert-test'");
$ins = $pdo->prepare("INSERT INTO cs_convs (platform, account, id, buyer_name, last_time, last_from_buyer, can_reply) VALUES ('zalo', 'alert-test', ?, ?, ?, ?, 1)");
$ins->execute(['a1', 'Khách chờ lâu', $now - 45 * 60, 1]);
$ins->execute(['a2', 'Khách mới nhắn', $now - 5 * 60, 1]);
$ins->execute(['a3', 'Đã trả lời', $now - 50 * 60, 0]);
$w = CsAlert::waiting($now);
$names = array_column($w, 'name');
$ok(in_array('Khách chờ lâu', $names, true) && !in_array('Khách mới nhắn', $names, true) && !in_array('Đã trả lời', $names, true), 'only buyers waiting > 20 min and not answered');
Settings::set('cs_alert_at', null);
$ok(CsAlert::cron(strtotime('today 23:00')) === [], 'quiet at night');
$m = CsAlert::cron($now);
$ok(count($m) === 1 && str_contains($m[0], 'Khách chờ lâu'), 'alert sent with customer name');
$ok(CsAlert::cron($now + 600) === [], 'at most once per hour');
$pdo->exec("DELETE FROM cs_convs WHERE account = 'alert-test'");
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%Khách chờ lâu%'");
Settings::set('cs_alert_at', null);
echo $fails ? "CSALERT FAIL\n" : "CSALERT OK\n";
exit($fails ? 1 : 0);

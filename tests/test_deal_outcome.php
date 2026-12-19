<?php
// Kết quả cơ hội: chốt / thất bại trong N ngày, tỷ lệ chốt theo người, lý do thất bại (trống = "Chưa ghi lý do").
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::rows('deals', ['limit' => 1]);
$ok((Records::def('deals')['fields']['lost_reason']['options'] ?? []) === Deals::LOST, 'field configured');
$pdo->exec("DELETE FROM ka_deals WHERE name LIKE 'DOT %'");
$ins = $pdo->prepare("INSERT INTO ka_deals (name, stage, value, owner, lost_reason, updated_at) VALUES (?, ?, ?, ?, ?, ?)");
$now = date('Y-m-d H:i:s');
foreach ([['DOT 1', 'Chốt hợp đồng', 10000000, 'dot-a', null, $now], ['DOT 2', 'Chốt hợp đồng', 5000000, 'dot-a', null, $now], ['DOT 3', 'Thất bại', 3000000, 'dot-a', 'Giá cao hơn đối thủ', $now],
    ['DOT 4', 'Thất bại', 2000000, 'dot-a', null, $now], ['DOT 5', 'Đàm phán', 9000000, 'dot-a', null, $now], ['DOT 6', 'Chốt hợp đồng', 9000000, 'dot-a', null, date('Y-m-d H:i:s', strtotime('-200 day'))]] as $r) {
    $ins->execute($r);
}
$pdo->exec("UPDATE ka_deals SET updated_at = DATE_SUB(NOW(), INTERVAL 200 DAY) WHERE name = 'DOT 6'");
$o = Deals::outcome(90, 'dot-a');
$ok($o['won'] === 2 && $o['won_value'] == 15000000 && $o['lost'] === 2 && $o['rate'] === 50, 'won/lost/rate, open + old ignored: ' . json_encode($o, JSON_UNESCAPED_UNICODE));
$ok(count($o['people']) === 1 && $o['people'][0]['rate'] === 50 && $o['people'][0]['won'] === 2, 'per person');
$rs = array_column($o['reasons'], 'n', 'reason');
$ok(($rs['Giá cao hơn đối thủ'] ?? 0) === 1 && ($rs['Chưa ghi lý do'] ?? 0) === 1, 'lost reasons incl. blank');
$ok(Deals::outcome(90, 'nobody')['rate'] === null, 'no closed deals => rate null');
$pdo->exec("UPDATE ka_deals SET owner = (SELECT username FROM users ORDER BY id LIMIT 1) WHERE name LIKE 'DOT %'");
$ans = (string) AiOffline::answer('vì sao mất khách');
$ok(str_contains($ans, 'Kết quả cơ hội 90 ngày qua') && str_contains($ans, 'Giá cao hơn đối thủ: 1 cơ hội'), 'AI deal outcome intent: ' . mb_substr($ans, 0, 200));
$pdo->exec("DELETE FROM ka_deals WHERE name LIKE 'DOT %'");
echo $fails ? "DEAL OUTCOME FAIL\n" : "DEAL OUTCOME OK\n";
exit($fails ? 1 : 0);

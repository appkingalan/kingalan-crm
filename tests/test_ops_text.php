<?php
// Kết luận CEO có phần vận hành CRM (điểm nghẽn hôm nay, dòng tiền, ngân sách) dù không có khoá AI.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$keep = Settings::get('chi_budget');
$pdo->exec("DELETE FROM ka_transactions WHERE note = 'OPT'");
Budget::setPlan(['Vận chuyển' => '1000']);
$pdo->prepare("INSERT INTO ka_transactions (code, tx_date, kind, category, amount, account, status, note) VALUES ('OPT1', ?, 'Chi', 'Vận chuyển', 5000, 'Tiền mặt', 'Đã ghi sổ', 'OPT')")->execute([date('Y-m-d')]);
$t = Agents::opsText();
$ok(str_starts_with($t, 'VẬN HÀNH TRONG CRM HÔM NAY'), 'header');
$ok(str_contains($t, 'Ngân sách chi "Vận chuyển"') && str_contains($t, 'Tồn quỹ'), 'budget + cash lines: ' . $t);
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/Agents.php'), '$ops = self::opsText();'), 'wired into final text');
$pdo->exec("DELETE FROM ka_transactions WHERE note = 'OPT'");
Settings::set('chi_budget', $keep);
echo $fails ? "OPSTEXT FAIL\n" : "OPSTEXT OK\n";
exit($fails ? 1 : 0);

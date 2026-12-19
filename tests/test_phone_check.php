<?php
// Số điện thoại ở biểu mẫu thiếu / thừa số => nhắc 1 lần; số đúng, +84, số cũ không đổi => qua.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$_SESSION = [];
$d = Records::def('customers');
$ok(Hooks::phoneCheck($d, ['phone' => '0901 234 567'], null) === null, 'valid 10-digit');
$ok(Hooks::phoneCheck($d, ['phone' => '+84 901 234 567'], null) === null, '+84 accepted');
$ok(Hooks::phoneCheck($d, ['phone' => '028 3822 1234'], null) === null, 'landline 11 digits');
$w = Hooks::phoneCheck($d, ['phone' => '090123'], null);
$ok(is_string($w) && str_contains($w, '6 chữ số'), 'short number warns: ' . $w);
$ok(Hooks::phoneCheck($d, ['phone' => '090123'], null) === null, 'second save passes');
$ok(is_string(Hooks::phoneCheck($d, ['phone' => '0901234567 / 0912345678'], null)), 'two numbers in one box warns');
$ok(Hooks::phoneCheck($d, ['phone' => '123'], ['phone' => '123']) === null, 'unchanged old value not re-checked');
$ok(Hooks::phoneCheck($d, ['phone' => ''], null) === null, 'empty OK');
// Ngày chứng từ ở tương lai xa
$o = Records::def('orders');
$fw = Hooks::futureDateCheck($o, ['order_date' => date('Y-m-d', time() + 30 * 86400)], null);
$ok(is_string($fw) && str_contains($fw, 'tương lai'), 'future order date warns: ' . $fw);
$ok(Hooks::futureDateCheck($o, ['order_date' => date('Y-m-d', time() + 30 * 86400)], null) === null, 'second save passes');
$ok(Hooks::futureDateCheck($o, ['order_date' => date('Y-m-d', time() + 86400)], null) === null, 'tomorrow OK');
$ok(Hooks::futureDateCheck($o, ['order_date' => '2020-01-01'], null) === null, 'past OK');
$ok(Hooks::futureDateCheck(Records::def('customers'), ['order_date' => '2099-01-01'], null) === null, 'other entities ignored');
$ok(is_string(Hooks::futureDateCheck(Records::def('transactions'), ['tx_date' => '2099-01-01'], null)), 'transactions checked');
// Thu chi gõ thừa số 0
$pdo = Records::pdo();
Records::rows('transactions', ['limit' => 1]);
$pdo->exec("DELETE FROM ka_transactions WHERE note = 'AMTT'");
for ($i = 0; $i < 5; $i++) {
    $pdo->exec("INSERT INTO ka_transactions (code, tx_date, kind, category, amount, status, note) VALUES ('AMTT$i', CURDATE(), 'Chi', 'Mặt bằng', " . (10000000 + $i) . ", 'Đã ghi sổ', 'AMTT')");
}
$_POST['e'] = 'transactions';
$tx = ['kind' => 'Chi', 'category' => 'Mặt bằng', 'amount' => 150000000];
$w = Hooks::amountCheck($tx, null);
$ok(is_string($w) && str_contains($w, 'thừa số 0'), 'amount 15x max warns: ' . $w);
$ok(Hooks::amountCheck($tx, null) === null, 'second save passes');
$ok(Hooks::amountCheck(['amount' => 20000000] + $tx, null) === null, 'normal amount OK');
$ok(Hooks::amountCheck(['category' => 'Quảng cáo'] + $tx, null) === null, 'no history => no warning');
$pdo->exec("DELETE FROM ka_transactions WHERE note = 'AMTT'");
unset($_POST['e']);
echo $fails ? "PHONE CHECK FAIL\n" : "PHONE CHECK OK\n";
exit($fails ? 1 : 0);

<?php
// Thu – chi cố định hằng tháng: phiếu gốc lặp => mỗi tháng 1 phiếu chờ duyệt đúng ngày, không trùng, chỉ phiếu gốc sinh.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::list('transactions', [], 1); // cột mới (repeat)
$pdo->exec("DELETE FROM ka_transactions WHERE partner = 'RTX chủ nhà'");
$ok(RecurringTx::dueDate('2026-01-31', strtotime('2026-02-10')) === '2026-02-28' && RecurringTx::dueDate('2026-01-05', strtotime('2026-03-01')) === '2026-03-05', 'due date keeps day, clamps month end');
$origin = date('Y-m-05', strtotime('first day of -2 month'));
[$oid, $err] = Records::save('transactions', ['tx_date' => $origin, 'kind' => 'Chi', 'category' => 'Khác', 'amount' => '8000000', 'account' => 'Ngân hàng', 'partner' => 'RTX chủ nhà', 'status' => 'Đã ghi sổ', 'repeat' => 'Hằng tháng', 'note' => 'Tiền thuê kho']);
$ok($err === null && $oid, 'origin saved');
$code = (string) Records::find('transactions', (int) $oid)['code'];
$now = strtotime(date('Y-m-04 09:00'));
$ok(RecurringTx::cron($now) === [] || !array_filter(RecurringTx::cron($now), static fn ($m) => str_contains($m, 'RTX chủ nhà')), 'not before due day (4th < 5th)');
$now = strtotime(date('Y-m-06 09:00'));
$out = RecurringTx::cron($now);
$ok((bool) array_filter($out, static fn ($m) => str_contains($m, 'RTX chủ nhà')), 'created on/after due day: ' . implode(' | ', $out));
$rows = Records::query("SELECT * FROM ka_transactions WHERE partner = 'RTX chủ nhà' AND id <> ?", [(int) $oid]);
$ok(count($rows) === 1 && $rows[0]['status'] === 'Chờ duyệt' && $rows[0]['tx_date'] === date('Y-m-05', $now) && (float) $rows[0]['amount'] === 8000000.0
    && $rows[0]['repeat'] === 'Không lặp' && str_contains((string) $rows[0]['note'], 'từ ' . $code) && str_contains((string) $rows[0]['note'], 'Tiền thuê kho'), 'copy pending, same amount, tagged, not repeating');
RecurringTx::cron($now + 3600);
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_transactions WHERE partner = 'RTX chủ nhà'") === 2, 'no duplicate in same month');
$pdo->exec("DELETE FROM ka_transactions WHERE partner = 'RTX chủ nhà'");
$pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%RTX chủ nhà%'");
echo $fails ? "RECURRING FAIL\n" : "RECURRING OK\n";
exit($fails ? 1 : 0);

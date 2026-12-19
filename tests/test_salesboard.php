<?php
// Thành tích bán hàng tháng: doanh số / đơn / đã thu theo người bán (trừ huỷ), so cùng kỳ tháng trước, khách mới, cơ hội mở, xếp theo doanh số.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_orders WHERE note = 'SBT'");
    $pdo->exec("DELETE FROM ka_deals WHERE name LIKE 'SBT%'");
    $pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'SBT%'");
    $pdo->exec("DELETE FROM users WHERE username IN ('sbt1', 'sbt2')");
};
$clean();
Users::create('sbt1', 'SBT Một', 'matkhau123', 'Kinh doanh', 'staff');
Users::create('sbt2', 'SBT Hai', 'matkhau123', 'Kinh doanh', 'staff');
$now = strtotime(date('Y-m-15 10:00:00'));
$cur = date('Y-m-10', $now);
$prevIn = date('Y-m-05', strtotime('first day of last month', $now));   // trong cùng kỳ
$prevOut = date('Y-m-25', strtotime('first day of last month', $now));  // ngoài cùng kỳ (sau ngày 15)
$pdo->exec("INSERT INTO ka_customers (name, owner) VALUES ('SBT khách', 'sbt1')");
$cid = (int) $pdo->lastInsertId();
$ins = $pdo->prepare("INSERT INTO ka_orders (customer_id, order_date, items, total, paid, status, owner, note) VALUES (?, ?, '[]', ?, ?, ?, ?, 'SBT')");
$ins->execute([$cid, $cur, 3000000, 1000000, 'Đã giao', 'sbt1']);
$ins->execute([$cid, $cur, 2000000, 0, 'Mới', 'sbt1']);
$ins->execute([$cid, $cur, 9000000, 0, 'Đã huỷ', 'sbt1']);
$ins->execute([$cid, $cur, 1000000, 1000000, 'Đã giao', 'sbt2']);
$ins->execute([$cid, $prevIn, 4000000, 0, 'Đã giao', 'sbt1']);
$ins->execute([$cid, $prevOut, 8000000, 0, 'Đã giao', 'sbt1']);
$pdo->exec("INSERT INTO ka_deals (name, stage, owner) VALUES ('SBT a', 'Đàm phán', 'sbt2'), ('SBT b', 'Thất bại', 'sbt2')");
$b = array_values(array_filter(SalesBoard::month($now), static fn ($r) => in_array($r['user'], ['sbt1', 'sbt2'], true)));
$ok(count($b) === 2 && $b[0]['user'] === 'sbt1', 'two sellers, sorted by revenue');
$ok($b[0]['rev'] === 5000000.0 && $b[0]['orders'] === 2 && $b[0]['paid'] === 1000000.0, 'cancelled excluded: ' . json_encode($b[0]));
$ok($b[0]['prev'] === 4000000.0 && $b[0]['trend'] === 25.0, 'same-period previous month only (+25%)');
$ok($b[0]['newc'] >= 1 && $b[1]['open'] === 1 && $b[1]['name'] === 'SBT Hai', 'new customers + open deals');
$pdo->exec("INSERT INTO ka_activity (username, action, entity, record_id, summary) VALUES ('sbt2', 'goi', 'customers', 0, 'SBT gọi'), ('sbt2', 'zalo', 'customers', 0, 'SBT zalo'), ('sbt2', 'sua', 'customers', 0, 'SBT sửa')");
$b2 = array_values(array_filter(SalesBoard::month(), static fn ($r) => $r['user'] === 'sbt2'));
$ok(($b2[0]['calls'] ?? null) === 2, 'customer contacts this month = calls + zalo: ' . json_encode($b2[0]['calls'] ?? null));
$pdo->exec("DELETE FROM ka_activity WHERE username = 'sbt2' AND summary LIKE 'SBT %'");
// KA AI (quản lý, CLI = admin): ai bán nhiều nhất tháng này
$ins->execute([$cid, date('Y-m-d'), 900000000, 0, 'Mới', 'sbt2']);
$ans = (string) AiOffline::answer('ai bán nhiều nhất tháng này');
$ok(str_contains($ans, 'Thành tích bán hàng tháng') && str_contains($ans, '1. SBT Hai') && str_contains($ans, 'SBT Một'), 'AI sales board: ' . mb_substr($ans, 0, 160));
// Gợi ý câu hỏi KA AI: tối đa 6, câu nào cũng trả lời được bằng số liệu thật (không cần mô hình AI)
$sg = ai_suggestions();
$ok(count($sg) >= 4 && count($sg) <= 6 && count(ai_suggestions(true)) === 6, 'AI suggestion chips count');
foreach ($sg as [$lbl, $q]) {
    if (in_array($lbl, ['Cần xử lý hôm nay', 'Ai bán nhiều nhất', 'Công nợ', 'Việc cần duyệt'], true)) {
        $ok(AiOffline::answer($q) !== null, 'chip answered offline: ' . $lbl);
    }
}
$clean();
echo $fails ? "SALESBOARD FAIL\n" : "SALESBOARD OK\n";
exit($fails ? 1 : 0);

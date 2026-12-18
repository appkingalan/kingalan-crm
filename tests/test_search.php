<?php
// Tìm nhanh toàn CRM: menu, khách theo tên / số điện thoại (+84, có dấu cách), đơn theo khách, phân quyền.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$ok(Search::fold('Khách hàng Đại lý') === 'khach hang dai ly', 'fold removes Vietnamese accents');
$ok(Search::phone('+84 905.777 888') === '0905777888' && Search::phone('abc') === null, 'phone normalizes +84');
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'TimTest%'");
$pdo->prepare("INSERT INTO ka_customers (name, kind, phone, status, owner) VALUES ('TimTest Spa Hoa Mai', 'Spa / Clinic', '0905 777 888', 'Đang hoạt động', 'hoang')")->execute();
$cid = (int) $pdo->lastInsertId();
$pdo->prepare("INSERT INTO ka_orders (code, customer_id, order_date, total, paid, status, owner) VALUES ('DHTIM-01', ?, CURDATE(), 1250000, 0, 'Mới', 'hoang')")->execute([$cid]);
$find = static function (array $groups, string $key, string $label): bool {
    foreach ($groups as $g) {
        if ($g['key'] === $key && array_filter($g['items'], static fn ($i) => str_contains($i['label'], $label))) {
            return true;
        }
    }
    return false;
};
$g = Search::run('hoa mai');
$ok($find($g, 'customers', 'TimTest Spa Hoa Mai'), 'customer by name');
$ok($find($g, 'orders', 'DHTIM-01'), 'order found by customer name');
$ok($find(Search::run('+84905777888'), 'customers', 'TimTest'), 'customer by +84 phone (stored with spaces)');
$ok($find(Search::run('0905777'), 'orders', 'DHTIM-01'), 'order by partial customer phone');
$ok($find(Search::run('khach hang'), 'menu', 'khách hàng'), 'menu item found without accents');
$ok(Search::run('a') === [], 'needs 2+ characters');
// Nhân viên không có quyền Kinh doanh: không thấy khách / đơn
$rp = new ReflectionProperty(Perm::class, 'me');
$rp->setValue(null, ['username' => 'staff_x', 'name' => 'X', 'role' => '', 'initials' => 'X', 'level' => 'staff', 'modules' => Perm::BASE, 'department_id' => null, 'active' => 1, 'id' => 0]);
$g = Search::run('hoa mai');
$ok(!$find($g, 'customers', 'TimTest') && !$find($g, 'orders', 'DHTIM'), 'staff without Kinh doanh sees no customers/orders');
$rp->setValue(null, null);
$pdo->exec("DELETE FROM ka_orders WHERE code = 'DHTIM-01'");
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'TimTest%'");
echo $fails ? "SEARCH FAIL\n" : "SEARCH OK\n";
exit($fails ? 1 : 0);

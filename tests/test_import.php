<?php
// Nhập hàng loạt: đọc CSV / bảng dán, khớp cột theo tên trường, đổi tên → mã, ngày dd/mm/yyyy, xem trước không lưu.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$_SESSION = [];
$admin = Records::query("SELECT username, name FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")[0];
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'IMPT%'");
$rows = Import::parse("\xEF\xBB\xBFTên khách hàng / đại lý;Loại;Điện thoại;Nhân viên phụ trách;Ngày sinh;Cột lạ\nIMPT Spa Hoa;spa / clinic;912345678;{$admin['name']};05/03/1990;x\nIMPT Đại lý B;Đại lý;0988000111;;;\n;Đại lý;0977;;;\n");
$ok(count($rows) === 4 && $rows[0][0] === 'Tên khách hàng / đại lý', 'parse semicolon CSV with BOM');
$tab = Import::parse("Tên\tĐiện thoại\nA\t1\n");
$ok($tab[1] === ['A', '1'], 'parse tab-separated paste');
$d = Records::def('customers');
$map = Import::map($d, $rows[0]);
$ok($map === [0 => 'name', 1 => 'kind', 2 => 'phone', 3 => 'owner', 4 => 'birthday'], 'header mapping by label, unknown skipped: ' . json_encode($map));
$ok(Import::cell($d['fields']['kind'], 'spa / clinic') === 'Spa / Clinic' && Import::cell($d['fields']['phone'], '912345678') === '0912345678'
    && Import::cell($d['fields']['birthday'], '5/3/1990') === '1990-03-05' && Import::cell($d['fields']['owner'], (string) $admin['name']) === $admin['username'], 'cell conversions');
$pre = Import::run('customers', $rows, true);
$ok($pre['ok'] === 2 && count($pre['errors']) === 1 && $pre['errors'][0]['line'] === 4, 'preview: 2 ok, missing name on line 4');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_customers WHERE name LIKE 'IMPT%'") === 0, 'preview saves nothing');
$res = Import::run('customers', $rows, false);
$ok($res['ok'] === 2, 'import saves valid rows');
$c = Records::query("SELECT * FROM ka_customers WHERE name = 'IMPT Spa Hoa'")[0] ?? [];
$ok(($c['kind'] ?? '') === 'Spa / Clinic' && ($c['phone'] ?? '') === '0912345678' && ($c['birthday'] ?? '') === '1990-03-05' && ($c['status'] ?? '') === 'Đang hoạt động', 'values + defaults stored');
$again = Import::run('customers', array_slice($rows, 0, 2), false);
$ok($again['ok'] === 0 && str_contains($again['errors'][0]['msg'] ?? '', 'trùng') || str_contains(mb_strtolower($again['errors'][0]['msg'] ?? ''), 'đã có'), 'duplicate phone reported, not silently added: ' . ($again['errors'][0]['msg'] ?? ''));
$ok(str_contains(Import::template($d), '"Tên khách hàng / đại lý"'), 'template header');
$pdo->exec("DELETE FROM ka_customers WHERE name LIKE 'IMPT%'");
echo $fails ? "IMPORT FAIL\n" : "IMPORT OK\n";
exit($fails ? 1 : 0);

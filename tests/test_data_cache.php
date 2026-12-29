<?php
declare(strict_types=1);
// Nhớ kết quả nặng: dữ liệu không đổi thì dùng lại, có ghi mới là tính lại ngay, không bao giờ trả số cũ
require dirname(__DIR__) . '/app/bootstrap.php';
$bad = 0;
$ok = static function (bool $c, string $m) use (&$bad): void { $bad += $c ? 0 : 1; fwrite(STDERR, ($c ? 'OK   ' : 'FAIL ') . $m . "\n"); };
$pdo = Users::pdo();
$maria = str_contains((string) $pdo->query('SELECT VERSION()')->fetchColumn(), 'MariaDB');
$pdo->exec('DROP TABLE IF EXISTS zz_nho');
$pdo->exec('CREATE TABLE zz_nho (id INT PRIMARY KEY, v INT NOT NULL) ENGINE=InnoDB');
$n = 0;
$get = static function () use ($pdo, &$n): int {
    return DataCache::get('thu', ['zz_nho'], static function () use ($pdo, &$n): int { $n++; return (int) $pdo->query('SELECT COALESCE(SUM(v), 0) FROM zz_nho')->fetchColumn(); });
};
$pdo->exec('INSERT INTO zz_nho VALUES (1, 5)');
$ok($get() === 5 && $get() === 5 && $n === 2, 'vừa ghi trong 2 giây: luôn tính lại');
sleep(4);
$ok($get() === 5 && $get() === 5 && $n === ($maria ? 3 : 4), $maria ? 'dữ liệu yên: lần sau dùng lại' : 'MySQL: không nhớ, luôn tính');
$pdo->exec('UPDATE zz_nho SET v = 9');
$ok($get() === 9, 'sửa dữ liệu: ra số mới ngay');
$pdo->exec('INSERT INTO zz_nho VALUES (2, 1)');
$ok($get() === 10, 'thêm dữ liệu: ra số mới ngay');
sleep(4);
$ok($get() === 10 && $get() === 10, 'số mới được nhớ đúng');
$pdo->beginTransaction();
$pdo->exec('DELETE FROM zz_nho WHERE id = 2');
$pdo->commit();
$ok($get() === 9, 'xoá trong giao dịch: ra số mới ngay');
sleep(4);
$n = 0;
$tam = static function () use (&$n): int { return DataCache::get('loi', ['zz_nho'], static function () use (&$n): int { $n++; DataCache::$skip = true; return 0; }); };
$tam();
$tam();
$ok($n === 2, 'phép tính gặp lỗi: không nhớ kết quả tạm');
$ok(DataCache::get('x', ['bang_khong_co'], static fn () => 7) === 7, 'bảng không có: vẫn tính');
$pdo->exec('DROP TABLE zz_nho');
fwrite(STDERR, $bad ? "Nhớ kết quả: $bad lỗi\n" : "Nhớ kết quả: đạt hết\n");
exit($bad ? 1 : 0);

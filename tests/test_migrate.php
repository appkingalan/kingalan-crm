<?php
// Kiểm thử nâng cấp CSDL cũ: thiếu cột => sao lưu bảng sang bak_* rồi thêm cột, không mất dữ liệu.
require __DIR__ . '/../app/bootstrap.php';
$pdo = Users::pdo();
$before = (int) $pdo->query('SELECT COUNT(*) FROM ka_docs')->fetchColumn();
$pdo->exec('ALTER TABLE ka_docs DROP COLUMN project_id');
$pdo->exec('DELETE FROM ka_schema');
$fail = 0;
try {
    Records::pdo();
} catch (Throwable $e) {
    echo "FAIL migrate threw: " . $e->getMessage() . "\n";
    exit(1);
}
$cols = array_column($pdo->query('SHOW COLUMNS FROM ka_docs')->fetchAll(), 'Field');
$ok = static function (bool $c, string $m) use (&$fail) { echo ($c ? 'OK   ' : 'FAIL ') . $m . "\n"; $fail += $c ? 0 : 1; };
$ok(in_array('project_id', $cols, true), 'missing column re-added');
$bak = $pdo->query("SHOW TABLES LIKE 'bak_ka_docs_%'")->fetchAll();
$ok(count($bak) > 0, 'table backed up before ALTER');
$ok((int) $pdo->query('SELECT COUNT(*) FROM ka_docs')->fetchColumn() === $before, 'no rows lost');
$ok((string) $pdo->query("SELECT v FROM ka_schema WHERE k='entities'")->fetchColumn() !== '', 'schema hash saved');
$ix = array_column($pdo->query('SHOW INDEX FROM ka_orders WHERE Seq_in_index = 1')->fetchAll(), 'Column_name');
$ok(in_array('customer_id', $ix, true) && in_array('warehouse_id', $ix, true), 'ref columns indexed (ka_orders customer_id, warehouse_id)');
$ok(in_array('project_id', array_column($pdo->query('SHOW INDEX FROM ka_docs WHERE Seq_in_index = 1')->fetchAll(), 'Column_name'), true), 're-added ref column indexed');
exit($fail ? 1 : 0);

<?php
// Dạng thẻ: gom theo giai đoạn, kéo thả đổi giai đoạn qua setField (Hooks + nhật ký), việc Hoàn thành => tiến độ 100.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$pdo->exec("INSERT INTO ka_contents (title, stage, channel) VALUES ('KBT nội dung', 'Ý tưởng', 'TikTok')");
$cid = (int) $pdo->lastInsertId();
$ok(Board::move('contents', $cid, 'Viết kịch bản') === null && Records::find('contents', $cid)['stage'] === 'Viết kịch bản', 'content card moves stage');
$pdo->exec("INSERT INTO ka_design_requests (title, status) VALUES ('KBT thiết kế', 'Mới')");
$did = (int) $pdo->lastInsertId();
$ok(Board::move('design_requests', $did, 'Đang làm') === null && Records::find('design_requests', $did)['status'] === 'Đang làm', 'design card moves status');
foreach (['campaigns' => 'Đang chạy', 'recruitments' => 'Phỏng vấn', 'projects' => 'Đúng tiến độ', 'tickets' => 'Đang xử lý', 'goals' => 'Chậm tiến độ', 'ideas' => 'Đang triển khai'] as $bk => $to) {
    $bd = Records::def($bk);
    $bf = Board::conf($bk);
    $ok($bf !== null && in_array($to, $bd['fields'][$bf['col']]['options'], true) && isset($bd['fields'][$bf['title']]) && !array_diff($bf['sub'], array_keys($bd['fields'])), 'board config valid for ' . $bk);
}
$pdo->exec("DELETE FROM ka_contents WHERE title LIKE 'KBT%'");
$pdo->exec("DELETE FROM ka_design_requests WHERE title LIKE 'KBT%'");
$pdo->exec("DELETE FROM ka_deals WHERE name LIKE 'KBT%'");
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'KBT%'");
$pdo->exec("INSERT INTO ka_deals (name, value, stage) VALUES ('KBT A', 10000000, 'Tiếp cận'), ('KBT B', 5000000, 'Tiếp cận'), ('KBT C', 7000000, 'Đàm phán')");
$def = Records::def('deals');
$rows = Records::query("SELECT * FROM ka_deals WHERE name LIKE 'KBT%'");
$cols = Board::columns($def, $rows);
$ok(array_keys($cols) === $def['fields']['stage']['options'] && count($cols['Tiếp cận']['rows']) === 2 && $cols['Tiếp cận']['sum'] === 15000000.0 && count($cols['Đàm phán']['rows']) === 1, 'columns in option order with sums');
$id = (int) $rows[0]['id'];
$ok(Board::move('deals', $id, 'Gửi báo giá') === null && Records::find('deals', $id)['stage'] === 'Gửi báo giá', 'move deal to next stage');
$log = Records::query("SELECT summary FROM ka_activity WHERE entity = 'deals' AND record_id = ? ORDER BY id DESC LIMIT 1", [$id])[0]['summary'] ?? '';
$ok(str_contains($log, 'kéo thả') && str_contains($log, 'Tiếp cận → Gửi báo giá'), 'activity logged: ' . $log);
$ok(Board::move('deals', $id, 'Không có') !== null, 'unknown stage refused');
$ok(Board::move('products', 1, 'x') !== null, 'entity without board refused');
$pdo->exec("INSERT INTO ka_tasks (title, status, progress) VALUES ('KBT việc', 'Đang làm', 40)");
$tid = (int) $pdo->lastInsertId();
$ok(Board::move('tasks', $tid, 'Hoàn thành') === null && (float) Records::find('tasks', $tid)['progress'] === 100.0, 'task done => progress 100');
$pdo->exec("DELETE FROM ka_deals WHERE name LIKE 'KBT%'");
$pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'KBT%'");
echo $fails ? "BOARD FAIL\n" : "BOARD OK\n";
exit($fails ? 1 : 0);

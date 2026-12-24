<?php
// Tài liệu "Riêng tôi": chỉ người tạo thấy (danh sách, chi tiết, tìm nhanh, KA AI); Nhật ký / Thùng rác không lộ tên.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$rp = new ReflectionProperty(Perm::class, 'me');
$as = static fn (string $u, string $level) => $rp->setValue(null, ['username' => $u, 'name' => $u, 'role' => '', 'initials' => 'X', 'level' => $level, 'modules' => Perm::BASE, 'department_id' => null, 'active' => 1, 'id' => 0]);
$sees = static fn (int $id): bool => Records::find('docs', $id) !== null;
$as('rieng_a', 'admin');
[$id, $err] = Records::save('docs', ['title' => 'RiengTest bài học', 'category' => 'Đào tạo', 'link' => 'https://example.com/bai', 'access' => 'Riêng tôi', 'review' => 'Đã duyệt']);
[$pub] = Records::save('docs', ['title' => 'RiengTest chung', 'category' => 'Đào tạo', 'access' => 'Nội bộ', 'review' => 'Đã duyệt']);
$ok(!$err && $sees($id) && Records::list('docs', ['q' => 'RiengTest'])['total'] === 2, 'creator sees private + shared doc');
$ok(str_contains(json_encode(AiTools::run('thong_ke_du_lieu', ['loai' => 'docs', 'nhom_theo' => 'title']), JSON_UNESCAPED_UNICODE), 'RiengTest bài học'), 'creator: AI stats include private doc');
foreach (['admin', 'staff'] as $level) {
    $as('rieng_b', $level);
    $ok(!$sees($id) && $sees($pub), "other $level: detail hidden, shared doc visible");
    $ok(array_column(Records::list('docs', ['q' => 'RiengTest'])['rows'], 'title') === ['RiengTest chung'], "other $level: list hides private doc");
    $ok(!str_contains(json_encode(Search::run('RiengTest'), JSON_UNESCAPED_UNICODE), 'RiengTest bài học'), "other $level: quick search hides private doc");
    $ok(!str_contains(json_encode(AiTools::run('thong_ke_du_lieu', ['loai' => 'docs', 'nhom_theo' => 'title']), JSON_UNESCAPED_UNICODE), 'RiengTest bài học'), "other $level: AI stats hide private doc");
}
$as('rieng_b', 'admin');
$ok(Records::setField('docs', $pub, 'access', 'Riêng tôi') !== null && $sees($pub), 'only the creator can make a doc private');
$as('rieng_a', 'admin');
Records::delete('docs', $id);
$n = static fn (string $sql): int => (int) Records::scalar($sql, [$id]);
$ok($n("SELECT COUNT(*) FROM ka_activity WHERE entity = 'docs' AND record_id = ? AND summary LIKE '%(riêng tư)%'") === 2, 'activity log masks the title');
$ok($n("SELECT COUNT(*) FROM ka_activity WHERE entity = 'docs' AND record_id = ? AND summary LIKE '%RiengTest%'") === 0, 'activity log never shows the title');
$ok($n("SELECT COUNT(*) FROM ka_trash WHERE entity = 'docs' AND record_id = ? AND label = '(riêng tư)'") === 1, 'trash masks the title');
$pdo->exec("DELETE FROM ka_docs WHERE title LIKE 'RiengTest%'");
$pdo->exec("DELETE FROM ka_trash WHERE entity = 'docs' AND record_id = " . (int) $id);
$rp->setValue(null, null);
echo $fails ? "PRIVATE DOCS FAIL\n" : "PRIVATE DOCS OK\n";
exit($fails ? 1 : 0);

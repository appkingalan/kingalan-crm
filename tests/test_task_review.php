<?php
// Duyệt / trả lại việc: người giao đổi trạng thái => người làm được báo đúng nội dung.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$as = static function (string $u): void {
    $_SESSION = ['user' => ['username' => $u, 'name' => 'TRV ' . $u, 'role' => 'admin', 'initials' => 'T']];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
};
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'TRV %'");
    $pdo->exec("DELETE FROM ka_notifications WHERE body LIKE '%TRV việc%'");
    $pdo->exec("DELETE FROM ka_comments WHERE entity = 'tasks' AND body = 'Sửa lại phần ảnh bìa giúp anh nhé'");
};
$clean();
$as('trv_sep');
$pdo->prepare("INSERT INTO ka_tasks (title, status, assignee, created_by) VALUES ('TRV việc', 'Chờ duyệt', 'trv_nv', 'trv_sep')")->execute();
$id = (int) $pdo->lastInsertId();
$got = static fn (string $like): int => (int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = 'trv_nv' AND body LIKE ?", [$like]);
$row = Records::find('tasks', $id);
Records::setField('tasks', $id, 'status', 'Đang làm');
$ok($got('%trả lại "TRV việc"%') === 1, 'returned task tells assignee');
$as('trv_nv');
Records::setField('tasks', $id, 'status', 'Chờ duyệt');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = 'trv_nv'") >= 0 && $got('%TRV việc%') === 1, 'assignee own change: no self notice');
$as('trv_sep');
Records::setField('tasks', $id, 'status', 'Hoàn thành');
$ok($got('%đã duyệt xong "TRV việc"%') === 1, 'approved task thanks assignee');
Records::addComment('tasks', $id, 'Sửa lại phần ảnh bìa giúp anh nhé');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = 'trv_nv' AND body LIKE '%bình luận ở công việc \"TRV việc\": Sửa lại phần ảnh bìa%'") === 1, 'comment notice shows the comment text');
$clean();
$_SESSION = [];
echo $fails ? "TASK REVIEW FAIL\n" : "TASK REVIEW OK\n";
exit($fails ? 1 : 0);

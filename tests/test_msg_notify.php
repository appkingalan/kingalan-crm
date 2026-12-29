<?php
// Báo ngay khi có tin nhắn: khách nhắn (người trực + quản lý) và chat nội bộ (thành viên phòng).
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
Records::ready();
$pdo = Records::pdo();
CsInbox::db();
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM users WHERE username LIKE 'tnt\\_%'"); $pdo->exec("DELETE FROM ka_notifications WHERE username LIKE 'tnt\\_%'");
    $pdo->exec("DELETE FROM cs_convs WHERE account = 'tnt'"); $pdo->exec("DELETE FROM cs_msgs WHERE account = 'tnt'");
    $pdo->exec("DELETE FROM ka_chat_messages WHERE username LIKE 'tnt\\_%'"); $pdo->exec("DELETE FROM ka_chat_reads WHERE username LIKE 'tnt\\_%'");
    $pdo->exec("DELETE FROM ka_chat_rooms WHERE created_by LIKE 'tnt\\_%'");
};
$clean();
foreach ([['tnt_sale', 'Lan Trực', 'staff', 'kinh-doanh'], ['tnt_kho', 'Nam Kho', 'staff', 'kho'], ['tnt_ql', 'Vy Quản Lý', 'manager', '']] as [$u, $n, $l, $m]) {
    $pdo->prepare('INSERT INTO users (username, name, role, level, modules, password_hash, active) VALUES (?,?,?,?,?,?,1)')->execute([$u, $n, '', $l, $m, 'x']);
}
$as = static function (string $u): void {
    $_SESSION['user'] = ['username' => $u, 'name' => $u, 'role' => '', 'initials' => 'T'];
    (new ReflectionProperty(Perm::class, 'me'))->setValue(null, null);
};
$unread = static fn (string $u): array => Records::query('SELECT id, body, link FROM ka_notifications WHERE username = ? AND read_at IS NULL ORDER BY id DESC', [$u]);

// ---- Khách nhắn
$now = time();
$conv = static fn (string $id, string $name) => CsInbox::saveConv('shopee', 'tnt', $id, ['buyer_name' => $name, 'last_time' => time()]);
$msg = static fn (string $c, string $id, string $text, bool $buyer, int $t, string $by = '', string $sender = '') => CsInbox::saveMessages('shopee', 'tnt', $c, [['id' => $id, 'type' => 'TEXT', 'content' => ['text' => $text], 'from_buyer' => $buyer, 'create_time' => $t, 'sent_by' => $by, 'sender_name' => $sender]]);
CsNotify::run($now); // dọn tin của test khác
$pdo->exec("DELETE FROM ka_notifications WHERE username LIKE 'tnt\\_%'");
$conv('c1', 'Khách Hoa'); $msg('c1', 'm1', 'Còn hàng không shop?', true, $now - 30);
$msg('c1', 'm1b', 'Shop sẽ trả lời ngay ạ', false, $now - 28); // tự động, 2 giây sau
$conv('c2', 'Khách Cũ'); $msg('c2', 'm2', 'Tin hôm qua', true, $now - 86400);
$conv('c3', 'Khách Xong'); $msg('c3', 'm3', 'Hỏi giá', true, $now - 300); $msg('c3', 'm3b', 'Dạ 30k ạ', false, $now - 200);
$conv('c4', 'Khách Xem'); $msg('c4', 'm4', 'Khách đang xem sản phẩm', true, $now - 20);
$ok(CsNotify::run($now) === 1, 'only the new unanswered message is announced (auto reply ignored, old / answered / just browsing skipped)');
$n = $unread('tnt_sale');
$ok(count($n) === 1 && str_contains($n[0]['body'], 'Khách Hoa (Shopee): Còn hàng không shop?') && $n[0]['link'] === CsNotify::link('shopee', 'tnt', 'c1'), 'customer-care staff told, link opens the conversation: ' . json_encode($n, JSON_UNESCAPED_UNICODE));
$ok(count($unread('tnt_ql')) === 1 && !$unread('tnt_kho'), 'manager told, warehouse staff not');
$ok(CsNotify::run($now) === 0, 'announced once');
$msg('c1', 'm5', 'Alo shop', true, $now - 5);
$ok(CsNotify::run($now) === 1 && count($x = $unread('tnt_sale')) === 1 && str_contains($x[0]['body'], 'Alo shop') && $x[0]['id'] > $n[0]['id'], 'next message replaces the unread one and rings again');
CsNotify::clear('shopee', 'tnt', 'c1');
$ok(!$unread('tnt_sale') && !$unread('tnt_ql'), 'answered by one person => cleared for everyone');
foreach (['d1', 'd2', 'd3', 'd4'] as $i) { $conv($i, 'Khách ' . $i); $msg($i, 'x' . $i, 'Chào', true, $now - 3); }
$ok(CsNotify::run($now) === 4 && count($x = $unread('tnt_sale')) === 1 && str_contains($x[0]['body'], '4 khách vừa nhắn'), 'many at once => one notification');

// ---- Chat nội bộ
$pdo->exec("DELETE FROM ka_notifications WHERE username LIKE 'tnt\\_%'");
$as('tnt_sale');
$room = Chat::createGroup('Nhóm thử', ['tnt_kho']);
Chat::send($room, 'ok');
$ok(!$unread('tnt_sale') && !$unread('tnt_ql'), 'sender and outsiders not told');
$a = $unread('tnt_kho');
$ok(count($a) === 1 && $a[0]['body'] === 'Lan Trực (Nhóm thử): ok' && $a[0]['link'] === url('chat', ['room' => $room]), 'member told: ' . json_encode($a, JSON_UNESCAPED_UNICODE));
Chat::send($room, 'ok');
$b = $unread('tnt_kho');
$ok(count($b) === 1 && $b[0]['id'] > $a[0]['id'], 'same text again still rings');
$as('tnt_kho');
$ok(count($k = Notify::chats()) === 1 && $k[0]['room'] === $room && $k[0]['id'] === (int) $b[0]['id'], 'corner card lists the unread room once');
Chat::messages($room);
$ok(Notify::chats() === [], 'corner card gone after reading');
$ok(!$unread('tnt_kho'), 'reading the room clears the notification');
$as('tnt_sale');
Chat::send($room, 'đang xem');
$ok(!$unread('tnt_kho'), 'no notification while the room is open');
$as('tnt_kho'); Chat::leave($room); $as('tnt_sale');
Chat::send($room, 'về chưa');
$ok(count($unread('tnt_kho')) === 1, 'told again after leaving the page');
Chat::send(Chat::dm('tnt_ql'), 'chị ơi');
$ok(($unread('tnt_ql')[0]['body'] ?? '') === 'Lan Trực: chị ơi', 'private message');
$pdo->exec("DELETE FROM ka_chat_rooms WHERE kind = 'dm' AND members LIKE '%tnt\\_%'");
$clean();
echo $fails ? "MSG NOTIFY FAIL\n" : "MSG NOTIFY OK\n";
exit($fails ? 1 : 0);

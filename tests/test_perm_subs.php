<?php
// Mục nhỏ trong phân quyền: phủ hết trang / loại dữ liệu, tài khoản cấp theo phân hệ cũ giữ nguyên quyền, đóng gói để lưu không mất quyền.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$fail = 0;
$ok = static function (bool $c, string $m) use (&$fail): void { echo ($c ? 'OK   ' : 'FAIL ') . $m . "\n"; $fail += $c ? 0 : 1; };
$rp = new ReflectionProperty(Perm::class, 'me');
$as = static fn (array $u) => $rp->setValue(null, $u + ['username' => 'x', 'name' => 'x', 'role' => '', 'initials' => 'X', 'level' => 'staff', 'department_id' => null, 'active' => 1, 'id' => 0]);

$defs = Records::defs();
$ok(!($miss = array_diff(array_keys($defs), array_keys(Perm::SUBS))), 'every kind of data has its own item: ' . implode(', ', $miss));
$always = ['bang-diem', 'cham-cong', 'bang-luong', 'chat'];
$ok(!($miss = array_filter(array_keys(Perm::PAGES), static fn ($p) => !in_array($p, $always, true) && !isset(Perm::SUBS[Perm::pageNeed($p)[0]]))), 'every page has its own item: ' . implode(', ', $miss));
$bad = array_filter(array_keys($defs), static fn ($k) => Perm::SUBS[$k][2] !== [$defs[$k]['module']]);
$ok(!$bad, 'data items sit in their module: ' . implode(', ', $bad));

// Quyền cấp theo phân hệ lớn (đang lưu trên máy chủ) phải y như trước khi có mục nhỏ
$diff = [];
foreach ([[], ...array_map(static fn ($m) => [$m], array_keys(Perm::MODULES)), ['tmdt', 'kinh-doanh', 'kho'], ['tai-chinh', 'kho', 'bao-cao']] as $mods) {
    $all = array_unique(array_merge(Perm::BASE, $mods));
    $as(['modules' => $all, 'subs' => array_flip(Perm::subsFor(['level' => 'staff', 'modules' => implode(',', $mods), 'subs' => null]))]);
    foreach (Perm::PAGES as $p => $need) {
        if (Perm::grantsPage($p) !== (bool) array_intersect((array) $need, $all)) { $diff[] = implode('+', $mods) . ':' . $p; }
    }
    foreach ($defs as $k => $d) {
        if (Perm::grants(Perm::of($d + ['key' => $k])) !== in_array($d['module'], $all, true)) { $diff[] = implode('+', $mods) . ':' . $k; }
    }
}
$ok(!$diff, 'accounts granted by module keep exactly the same rights: ' . implode(', ', array_slice($diff, 0, 8)));

$pick = ['tasks', 'stock_moves', 'kiem-ke', 'in-don-san'];
$row = ['level' => 'staff'] + Perm::pack($pick);
$ok($row['modules'] === '' && Perm::subsFor($row) == array_values(array_intersect(array_keys(Perm::SUBS), $pick)), 'loose items are saved as they are');
$as(['modules' => Perm::BASE, 'subs' => array_flip(Perm::subsFor($row))]);
$ok(Perm::grants('stock_moves') && Perm::grantsPage('kiem-ke') && Perm::grantsPage('in-don-san') && !Perm::grants('purchase_orders') && !Perm::grants('kho') && !Perm::grantsPage('kho') && !Perm::grantsPage('tiktok') && !Perm::grants('projects') && Perm::grants('tasks'), 'only the ticked items work');
$ok(Perm::grantsPage('cham-cong') && Perm::grants('chat') && Perm::grantsPage('van-hoa'), 'attendance, chat and culture stay open to everyone');
$ok(Perm::hidesCost('kho') && !Perm::hidesCost('kiem-ke'), 'cost stays hidden on pages not granted');
$full = Perm::pack([...Perm::subsOf('marketing'), 'orders']);
$ok($full === ['modules' => 'marketing', 'subs' => 'orders'], 'a module with every item ticked is saved as the whole module: ' . json_encode($full));
$ok(Perm::subsFor(['level' => 'staff'] + Perm::pack([])) === [], 'nothing ticked means nothing granted');
$ok(count(Perm::subsFor(['level' => 'manager', 'modules' => '', 'subs' => ''])) === count(Perm::SUBS), 'managers have every item');
// Kịch bản, ý tưởng: ai cũng viết được, nhưng chỉ đội nội dung (được tích) nhận nhắc việc
$plain = ['level' => 'staff', 'username' => 'x', 'modules' => '', 'subs' => 'tasks'];
$ok(in_array('contents', Perm::allSubs($plain), true) && !Perm::userHas($plain, 'contents') && !in_array('kols', Perm::allSubs($plain), true), 'everyone can write content, only the content team gets its reminders');
$ok(Perm::userHas(['subs' => 'contents'] + $plain, 'contents'), 'ticked content item = content team');
$ok(Perm::adminOnlySub('transactions') && Perm::adminOnlySub('products') && !Perm::adminOnlySub('orders'), 'money items are admin only');

// Danh sách cấp quyền đủ mọi mục của menu trái, mỗi mục nhỏ có đúng một dòng chính
$tree = Perm::menuTree();
$miss = [];
foreach ((require APP_PATH . '/navigation.php')['sidebar'] as $it) {
    if (!isset($it['sub']) || in_array($it['page'], ['cai-dat', 'bao-mat'], true)) { continue; }
    foreach ($it['sub'] as $s) { if (!in_array($s['label'], array_column($tree[$it['label']] ?? [], 1), true)) { $miss[] = $it['label'] . ' / ' . $s['label']; } }
}
$ok(!$miss, 'every menu line is in the rights list: ' . implode(', ', $miss));
$main = array_column(array_filter(array_merge(...array_values($tree)), static fn ($r) => $r[3]), 0);
sort($main); $keys = array_keys(Perm::SUBS); sort($keys);
$ok($main === $keys, 'each item has exactly one main line');
$ok(count(array_unique(array_column($tree['Studio Live KA'], 0))) === 9, 'Studio Live has 9 separate items');
$old = Perm::subsFor(['level' => 'staff', 'modules' => '', 'subs' => Perm::splitSubs('phong-live,tasks')]);
$ok(!array_diff(['phong-live', 'live-ket-qua', 'live-nguoi', 'studio-live', 'tasks', 'giao-viec'], $old) && count($old) === 10, 'splitting keeps the rights already granted');
$as(['modules' => Perm::BASE, 'subs' => ['live-lich' => 0]]);
$_GET = ['p' => 'phong-live', 'tab' => 'lich']; $a = Perm::viewOnly('phong-live'); $_GET['tab'] = 'bao-cao'; $b = Perm::viewOnly('phong-live'); $_GET = [];
$ok(!$a && $b && Perm::grantsPage('phong-live'), 'a tab works only when its own item is ticked');
exit($fail ? 1 : 0);

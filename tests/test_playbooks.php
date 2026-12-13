<?php
// Bộ nhớ dự án: nhận diện mẫu, thời hạn, phân công tự động, nhập kế hoạch thật (*.plan.json) => chờ CEO duyệt => dự án + việc.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$admin = Records::query("SELECT username, name FROM users WHERE level = 'admin' ORDER BY id LIMIT 1")[0];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, ['username' => $admin['username'], 'name' => $admin['name'], 'role' => '', 'initials' => 'A',
    'level' => 'admin', 'modules' => array_keys(Perm::MODULES), 'department_id' => null, 'active' => 1, 'id' => 0]);

$ok(Playbooks::match('Nhận brand lens mới qua link AM, 3 tháng')[0] === 'brand-doi-tac', 'match agency playbook');
$ok(Playbooks::match('Tăng doanh số Shopee quý 1, nâng giá trị đơn')[0] === 'san-quy', 'match marketplace quarter');
$ok(Playbooks::match('Chiến dịch Tết set quà')[0] === 'chien-dich-sale', 'match sale campaign');
$ok(Playbooks::match('Ra mắt sản phẩm mới OEM')[0] === 'ra-mat-san-pham', 'match product launch');
$ok(Playbooks::match('abc xyz')[0] === 'chung', 'fallback generic');
$now = mktime(9, 0, 0, 12, 12, 2026);
$ok(Playbooks::timing('làm trong 3 tháng', $now)['days'] === 90, 'timing months');
$ok(Playbooks::timing('2 tuần', $now)['days'] === 14, 'timing weeks');
$ok(Playbooks::timing('xong trước 20/1', $now)['deadline'] === '2027-01-20', 'timing deadline rolls to next year');
$ok(Playbooks::timing('hạn 31/12/2026', $now)['deadline'] === '2026-12-31', 'timing explicit year');
$ok(Playbooks::brand('Tăng trưởng Shopee Q.P') === 'Q.P Cosmétique' && Playbooks::brand('Tết ALAN Farm') === 'ALAN Farm', 'brand detection');
$ok(Playbooks::title("Mở live bán lược. Chi tiết sau") === 'Mở live bán lược', 'short title');

$map = Playbooks::deptMap();
$ok(isset($map['ecom'], $map['design'], $map['mcn'], $map['media'], $map['mkt'], $map['cskh'], $map['bdh'], $map['kho'], $map['ketoan']), 'all dept keys mapped');
$d = Playbooks::draft(['title' => 'Nhận brand mới 90 ngày', 'description' => '', 'deadline' => null]);
$t = $d['plan']['tasks'];
$ok(count($t) >= 12 && $t[0]['phase'] === 'Chuẩn bị', 'draft has phased tasks');
$media = array_values(array_filter($t, static fn ($x) => $x['department_id'] === $map['media']));
$who = array_unique(array_column($media, 'assignee'));
$ok(count($who) >= 2, 'media tasks spread across staff (' . implode(',', $who) . ')');
$lead = array_values(array_filter($t, static fn ($x) => $x['title'] === 'Mở gian hàng qua link AM, mở ngành hàng, lên đủ SKU'))[0];
$ok($lead['assignee'] !== null && $lead['due'] <= date('Y-m-d', strtotime('today +14 day')), 'ecom task assigned with early due');
$last = end($t);
$ok($last['due'] === date('Y-m-d', strtotime('today +90 day')), 'last task due at end');

// Gói bộ nhớ: tài liệu + kế hoạch thật
$plan = ['title' => 'Dự án thử bộ nhớ', 'brand' => 'Q.P Cosmétique', 'dept' => 'ecom', 'deadline' => '2027-01-31', 'description' => 'Thử', 'strategy' => 'Làm A rồi B',
    'kpis' => [['Video', '30']], 'objectives' => ['Mục tiêu 1'], 'risks' => ['Rủi ro 1'],
    'tasks' => [['phase' => 'Chuẩn bị', 'title' => 'Việc ecom', 'dept' => 'ecom', 'lead' => true, 'due' => '2027-01-05', 'priority' => 'Cao'],
        ['phase' => 'Chạy', 'title' => 'Việc media', 'dept' => 'media', 'due' => '2027-01-20'], ['phase' => 'Chạy', 'title' => 'Việc chỉ định', 'staff' => 'KA003', 'dept' => 'mcn', 'due' => '2027-01-21']]];
$files = ['manifest.json' => json_encode([['path' => 'a.md', 'category' => 'Bộ nhớ dự án', 'status' => 'approved'], ['path' => 'b.md', 'category' => 'Bộ nhớ dự án', 'access' => 'secret', 'status' => 'approved']]),
    'a.md' => "# Dự án A\nNội dung lens lược quạt", 'b.md' => "# Phí dự án A\nPhí 99 triệu", 'du-an-a.plan.json' => json_encode($plan, JSON_UNESCAPED_UNICODE)];
$r = Knowledge::import($files, 'bo-nho-test');
$ok($r['tao'] === 2 && count($r['ke_hoach']) === 1, 'pack imported: 2 docs + 1 plan');
$docs = Records::query("SELECT title, access FROM ka_docs WHERE category = 'Bộ nhớ dự án' ORDER BY title");
$ok(count($docs) === 2 && $docs[1]['access'] === 'Hạn chế (CEO/quản lý)', 'memory docs categorised, fee doc restricted');
$ok(count(Playbooks::memories('dự án lens')) >= 1 && str_contains(Playbooks::prompt('lens'), 'DỰ ÁN THẬT ĐÃ LÀM'), 'memories found for AI prompt');
$idea = Records::query("SELECT * FROM ka_ideas WHERE title = 'Dự án thử bộ nhớ'");
$ok(count($idea) === 1 && $idea[0]['status'] === 'Chờ CEO duyệt' && $idea[0]['approval_id'], 'plan -> idea waiting CEO approval');
$p = Ideas::plan($idea[0]);
$ka003 = Records::query("SELECT username FROM ka_employees WHERE code = 'KA003'")[0]['username'];
$ok($p['tasks'][2]['assignee'] === $ka003 && $p['tasks'][0]['assignee'] && $p['tasks'][1]['assignee'], 'plan tasks assigned (named staff kept)');
$r = Knowledge::import($files, 'bo-nho-test');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_ideas WHERE title = 'Dự án thử bộ nhớ'") === 1 && str_contains($r['ke_hoach'][0], 'cập nhật'), 're-import updates, no duplicate');
$idea = Records::query("SELECT * FROM ka_ideas WHERE title = 'Dự án thử bộ nhớ'")[0];
Records::pdo()->prepare("UPDATE ka_approvals SET status = 'Đã duyệt' WHERE id = ?")->execute([(int) $idea['approval_id']]);
Ideas::decided((int) $idea['approval_id'], 'Đã duyệt', null);
$idea = Records::find('ideas', (int) $idea['id']);
$tasks = Records::query('SELECT title, assignee, description FROM ka_tasks WHERE project_id = ?', [(int) $idea['project_id']]);
$ok($idea['status'] === 'Đang triển khai' && count($tasks) === 3 && str_contains($tasks[0]['description'], 'Giai đoạn: '), 'approved -> project + 3 tasks with phase');
$r = Knowledge::import($files, 'bo-nho-test');
$ok(str_contains($r['ke_hoach'][0], 'giữ nguyên') && (int) Records::scalar('SELECT COUNT(*) FROM ka_tasks WHERE project_id = ?', [(int) $idea['project_id']]) === 3, 'approved plan untouched on re-import');

// Ý tưởng nhanh (không có khoá AI)
[$qid, $err, $ai] = Ideas::quick('Chiến dịch Tết ALAN Farm set quà doanh nghiệp, xong trước 20/1');
$q = Records::find('ideas', (int) $qid);
$ok(!$err && !$ai && $q['brand'] === 'ALAN Farm' && $q['deadline'] && $q['status'] === 'Đã lập kế hoạch' && count(Ideas::plan($q)['tasks']) >= 8, 'quick idea creates planned idea');
$ok(max(array_column(Ideas::plan($q)['tasks'], 'due')) <= $q['deadline'], 'quick idea tasks within deadline');

// Dán link: tự đọc nội dung (máy chủ kiểm thử cổng 8096)
$_ENV['APP_ENV'] = 'local';
$_ENV['LINK_ALLOW_PRIVATE'] = '1';
$ok(LinkReader::urls('xem https://a.vn/x, và http://b.vn/y.') === ['https://a.vn/x', 'http://b.vn/y'], 'urls extracted');
$ok(LinkReader::rewrite('https://docs.google.com/document/d/AbC_1/edit?usp=sharing') === 'https://docs.google.com/document/d/AbC_1/export?format=txt'
    && LinkReader::rewrite('https://docs.google.com/spreadsheets/d/X1/edit#gid=42') === 'https://docs.google.com/spreadsheets/d/X1/export?format=csv&gid=42', 'google links rewritten to export');
$r = LinkReader::read('http://127.0.0.1:8096/brand-plan.html');
$ok($r['ok'] && $r['title'] === 'Kế hoạch hợp tác brand kính áp tròng' && str_contains($r['text'], '45 clip kênh chính') && !str_contains($r['text'], 'không được đọc') && !str_contains($r['text'], 'Menu trang chủ'), 'html read: title + main text, no script/nav');
$ok(str_contains($r['text'], 'link AM trong 3 tháng'), 'og description kept');
$r = LinkReader::read('http://127.0.0.1:8096/khong-co.html');
$ok(!$r['ok'] && str_contains((string) $r['error'], '404'), '404 reported');
$_ENV['LINK_ALLOW_PRIVATE'] = '';
$r = LinkReader::read('http://127.0.0.1:8096/brand-plan.html');
$ok(!$r['ok'] && str_contains((string) $r['error'], 'nội bộ'), 'private address blocked in production');
$ok(!LinkReader::read('file:///etc/passwd')['ok'] && !LinkReader::read('ftp://x.vn/a')['ok'], 'only http/https');
$_ENV['LINK_ALLOW_PRIVATE'] = '1';
[$lid, $err] = Ideas::quick('http://127.0.0.1:8096/brand-plan.html');
$li = Records::find('ideas', (int) $lid);
$ok(!$err && $li['title'] === 'Kế hoạch hợp tác brand kính áp tròng' && str_contains($li['description'], 'Nội dung đọc từ link') && Ideas::plan($li)['template']['key'] === 'brand-doi-tac', 'link-only idea: read, titled, agency playbook');
[$lid, $err] = Ideas::quick('Làm theo file này http://127.0.0.1:8096/tet.txt');
$li = Records::find('ideas', (int) $lid);
$ok(!$err && $li['brand'] === 'ALAN Farm' && Ideas::plan($li)['template']['key'] === 'chien-dich-sale' && $li['title'] === 'Làm theo file này', 'text + txt link: brand + playbook from file');
[$lid, $err] = Ideas::quick('http://127.0.0.1:8096/khong-co.html');
$ok($lid === null && str_contains((string) $err, 'Không đọc được link'), 'unreadable link only => clear error');
exit($fails ? 1 : 0);

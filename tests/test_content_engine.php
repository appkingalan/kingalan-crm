<?php
// Bộ não nội dung: lệnh => AI (máy chủ giả) => dự án + việc + nội dung + lịch đăng Fanpage; đăng bài (chữ / ảnh / video), lỗi quyền, bình luận, hội nhóm.
require __DIR__ . '/../app/bootstrap.php';
$_ENV['FB_APP_ID'] = 'fbapp';
$_ENV['FB_APP_SECRET'] = 'fbsecret';
$_ENV['FB_GRAPH_HOST'] = 'http://127.0.0.1:8094';
$_ENV['ANTHROPIC_API_KEY'] = 'test-key';
$_ENV['ANTHROPIC_BASE_URL'] = 'http://127.0.0.1:8095';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$admin = Records::query("SELECT username, name FROM users WHERE level = 'admin' ORDER BY id LIMIT 1")[0];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, ['username' => $admin['username'], 'name' => $admin['name'], 'role' => '', 'initials' => 'A',
    'level' => 'admin', 'modules' => array_keys(Perm::MODULES), 'department_id' => null, 'active' => 1, 'id' => 0]);
$pdo = ContentEngine::db();
foreach (['ce_campaigns', 'ce_posts', 'ce_comments', 'ce_groups', 'ce_group_posts'] as $t) { $pdo->exec("DELETE FROM $t"); }
Facebook::db()->exec("REPLACE INTO fb_pages (page_id, name, access_token) VALUES ('PG1', 'Fanpage Q.P', 'page-tok'), ('PG2', 'Trang thiếu quyền', 'tok2')");
Settings::set('ce_tu_duyet', '0');
Settings::set('ce_tu_tra_loi', '0');

$ok(in_array('pages_manage_posts', Facebook::SCOPES, true) && in_array('pages_manage_engagement', Facebook::SCOPES, true), 'facebook scopes include posting + comment replies');
try { ContentEngine::start(['brief' => 'ngắn']); $ok(false, 'short brief rejected'); } catch (InvalidArgumentException) { $ok(true, 'short brief rejected'); }

$g = ContentEngine::saveGroup(['name' => 'Hội skincare test', 'link' => 'https://www.facebook.com/groups/skincaretest', 'topic' => 'skincare', 'rules' => 'Không bán hàng']);
try { ContentEngine::saveGroup(['name' => 'x', 'link' => 'https://evil.example/groups/x']); $ok(false, 'bad group link rejected'); } catch (InvalidArgumentException) { $ok(true, 'bad group link rejected'); }

$id = ContentEngine::start(['brief' => 'Tăng nhận diện bông tẩy trang trên Facebook', 'page_id' => 'PG1', 'videos' => 2, 'days' => 7, 'new_page' => 1]);
$ok(str_contains(ContentEngine::prompt(ContentEngine::campaign($id)), 'Hội skincare test'), 'prompt lists company groups');
$r = ContentEngine::run($id);
$c = ContentEngine::campaign($id);
$ok($r['ok'] && $c['status'] === 'Xong' && (int) $c['project_id'] > 0, 'AI plan => campaign done with project (' . json_encode($r) . ')');
$proj = Records::find('projects', (int) $c['project_id']);
$ok($proj && $proj['name'] === 'Chiến dịch Bông Mịn test', 'project created with AI name');
$tasks = Records::query('SELECT title, phase FROM ka_tasks WHERE project_id = ?', [(int) $c['project_id']]);
$titles = implode(' | ', array_column($tasks, 'title'));
$ok(count($tasks) === $r['tasks'] && str_contains($titles, 'Video 1: tạo cảnh AI') && str_contains($titles, 'Video 2: dựng') && str_contains($titles, 'Tạo fanpage mới') && str_contains($titles, 'Đăng bài vào nhóm "Hội skincare test"') && str_contains($titles, 'Tạo Dự án Claude'), 'tasks: per video, new page, Claude project, group post (' . count($tasks) . ')');
$contents = Records::query('SELECT * FROM ka_contents WHERE project_id = ? ORDER BY id', [(int) $c['project_id']]);
$ok(count($contents) === 3 && str_contains((string) $contents[0]['script'], 'Prompt AI video: Close-up') && $contents[0]['channel'] === 'Facebook', 'contents: 2 videos with scene prompts + 1 text post');
$docs = Records::query('SELECT title, content FROM ka_docs WHERE project_id = ?', [(int) $c['project_id']]);
$ok(count($docs) === 2 && str_contains(implode(' ', array_column($docs, 'title')), 'Dự án Claude: Q.P Bông Mịn') && str_contains(implode(' ', array_column($docs, 'content')), 'Q.P Skincare Club'), 'docs: Claude project instructions + new page kit');
$posts = ContentEngine::posts(['campaign' => $id]);
$ok(count($posts) === 3 && !array_filter($posts, static fn ($p) => $p['status'] !== 'Chờ duyệt'), '3 fanpage posts waiting for approval');
$byTitle = array_column($posts, null, 'title');
$ok($byTitle['Bài video A']['kind'] === 'video' && $byTitle['Bài chữ']['kind'] === 'text' && str_contains((string) $byTitle['Bài chữ']['image_prompt'], 'natural light'), 'post kinds + image prompt for text post');
$ok(str_ends_with((string) $byTitle['Bài video A']['scheduled_at'], '19:00:00') && date('Y-m-d', strtotime((string) $byTitle['Bài video A']['scheduled_at'])) === date('Y-m-d', strtotime('+1 day')), 'schedule day + time');
$ok(preg_match('/ (\d\d:\d\d):00$/', (string) $byTitle['Bài video B']['scheduled_at'], $m) && in_array($m[1], MediaTeam::slots(), true), 'bad AI time falls back to slot');
$gp = ContentEngine::groupPosts();
$ok(count($gp) === 1 && $gp[0]['group_name'] === 'Hội skincare test' && (int) $gp[0]['task_id'] > 0, 'group post drafted + task assigned');

// Đăng: bài chữ duyệt + tới giờ => đăng
$txt = (int) $byTitle['Bài chữ']['id'];
ContentEngine::setStatus($txt, 'Đã duyệt');
$pdo->exec("UPDATE ce_posts SET scheduled_at = NOW() - INTERVAL 1 MINUTE WHERE id = $txt");
$vidA = (int) $byTitle['Bài video A']['id'];
ContentEngine::setStatus($vidA, 'Đã duyệt');
$pdo->exec("UPDATE ce_posts SET scheduled_at = NOW() - INTERVAL 1 MINUTE WHERE id = $vidA");
$out = ContentEngine::publishDue();
$p = ContentEngine::post($txt);
$ok($p['status'] === 'Đã đăng' && str_starts_with((string) $p['fb_post_id'], 'PG1_post'), 'text post published (' . implode(' | ', $out) . ')');
$ok(Records::find('contents', (int) $p['content_id'])['stage'] === 'Đã đăng', 'content record marked posted with link');
$v = ContentEngine::post($vidA);
$ok($v['status'] === 'Đã duyệt' && str_contains((string) $v['error'], 'chưa có tệp video') && (int) $v['attempts'] === 1, 'video post without video is held with clear error');

// Tải video => đăng video
$tmp = tempnam(sys_get_temp_dir(), 'vid');
file_put_contents($tmp, str_repeat('x', 2048));
$rel = 'contents/' . date('Y-m') . '/test_' . bin2hex(random_bytes(3)) . '.mp4';
Records::ensureDir(dirname(Records::uploadDir() . '/' . $rel));
copy($tmp, Records::uploadDir() . '/' . $rel);
$pdo->prepare('UPDATE ce_posts SET media = ? WHERE id = ?')->execute([$rel, $vidA]);
$res = ContentEngine::publish($vidA);
$ok($res['ok'] && ContentEngine::post($vidA)['fb_post_id'] === 'vid1', 'video uploaded to page /videos');
$ok(str_contains((string) file_get_contents('/tmp/ka_mock_fb.log'), 'FILE=2048'), 'video file sent as multipart source');
try { ContentEngine::attach($vidA, ['name' => 'x.php', 'tmp_name' => $tmp, 'size' => 10]); $ok(false, 'attach after posted rejected'); } catch (InvalidArgumentException) { $ok(true, 'attach after posted rejected'); }

// Trang thiếu quyền => lỗi dễ hiểu
$b = (int) $byTitle['Bài video B']['id'];
ContentEngine::savePost($b, ['page_id' => 'PG2', 'message' => 'Bài B sửa', 'scheduled_at' => date('Y-m-d\TH:i')]);
$pdo->prepare("UPDATE ce_posts SET kind = 'text' WHERE id = ?")->execute([$b]);
$res = ContentEngine::publish($b);
$ok(!$res['ok'] && str_contains($res['error'], 'kết nối lại Fanpage'), 'missing permission explained');
try { ContentEngine::setStatus($b, 'Đã đăng'); $ok(false, 'cannot set posted manually'); } catch (InvalidArgumentException) { $ok(true, 'cannot set posted manually'); }

// Bình luận
$pdo->exec('UPDATE ce_posts SET comments_at = 0');
$out = ContentEngine::syncComments(time() + 60);
$cms = ContentEngine::comments();
$ok(count($cms) === 1 && !array_filter($cms, static fn ($x) => $x['from_name'] === 'Fanpage Q.P'), 'comments pulled, page own comments skipped (' . implode(' | ', $out) . ')');
$ok(!array_filter($cms, static fn ($x) => $x['status'] !== 'AI soạn' || trim((string) $x['reply']) === ''), 'AI drafted replies (not sent: auto-reply off)');
$res = ContentEngine::reply('cm1', 'Dạ chị nhắn tin cho shop nhé');
$st = $pdo->query("SELECT status FROM ce_comments WHERE comment_id = 'cm1'")->fetchColumn();
$ok($res['ok'] && $st === 'Đã trả lời', 'reply sent to facebook');

// Hội nhóm: đánh dấu đã đăng => đóng việc
try { ContentEngine::markGroupPost((int) $gp[0]['id'], 'Đã đăng', 'https://evil.example/x'); $ok(false, 'non-facebook link rejected'); } catch (InvalidArgumentException) { $ok(true, 'non-facebook link rejected'); }
ContentEngine::markGroupPost((int) $gp[0]['id'], 'Đã đăng', 'https://www.facebook.com/groups/skincaretest/posts/1');
$ok(Records::find('tasks', (int) $gp[0]['task_id'])['status'] === 'Hoàn thành', 'group post done closes its task');

// Hằng tuần: tắt => không chạy
Settings::set('ce_hang_tuan', '0');
$ok(ContentEngine::weeklyCron() === null, 'weekly off => nothing');

// Trang hiển thị đủ tab không lỗi
foreach (['lenh', 'lich', 'binh-luan', 'nhom', 'cai-dat'] as $t) {
    $_GET = ['tab' => $t];
    $html = view('pages/may-noi-dung', ['user' => [], 'info' => []]);
    $ok(str_contains($html, 'Bộ não nội dung') && !str_contains($html, 'Warning'), "page tab $t renders");
}
@unlink(Records::uploadDir() . '/' . $rel);
echo $fails ? "$fails FAIL\n" : "ALL OK\n";
exit($fails ? 1 : 0);

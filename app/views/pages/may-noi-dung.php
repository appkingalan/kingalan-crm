<?php
/** @var array $user @var array $info */
// Bộ não nội dung (app/ContentEngine.php, app/content-routes.php): ra lệnh / lịch đăng Fanpage / bình luận / hội nhóm / cài đặt
$tabs = ['lenh' => ['Ra lệnh cho bộ não', 'bulb'], 'lich' => ['Lịch đăng Fanpage', 'calendar'], 'binh-luan' => ['Bình luận', 'chat'], 'nhom' => ['Hội nhóm', 'users'], 'cai-dat' => ['Cài đặt', 'shield']];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? (string) $_GET['tab'] : 'lenh';
$mgr = Perm::isManager();
$err = null;
try {
    ContentEngine::db();
    $pages = Facebook::configured() ? Facebook::pages() : [];
} catch (Throwable $e) {
    $err = $e->getMessage();
    $pages = [];
}
$pageName = [];
foreach ($pages as $p) {
    $pageName[$p['page_id']] = $p['name'];
}
$fl = flash('ce');
[$flTone, $flMsg] = $fl ? (explode('|', $fl, 2) + [1 => '']) : ['', ''];
$pageOpts = static function (string $sel = '', string $empty = '— Chọn fanpage —') use ($pages): string {
    $o = '<option value="">' . e($empty) . '</option>';
    foreach ($pages as $p) {
        $o .= '<option value="' . e($p['page_id']) . '"' . ($sel === (string) $p['page_id'] ? ' selected' : '') . '>' . e($p['name']) . '</option>';
    }
    return $o;
};
$form = static fn (string $op, string $extra = '') => '<form method="post" action="' . e(url('may-noi-dung-luu')) . '"' . $extra . '>' . csrf_field() . '<input type="hidden" name="op" value="' . e($op) . '"><input type="hidden" name="tab" value="' . e($tab) . '">';
$chip = static fn (string $s) => '<span class="ce-st ce-' . e(match ($s) { 'Đã đăng', 'Xong', 'Đã trả lời' => 'ok', 'Lỗi', 'Bỏ' => 'bad', 'Đã duyệt', 'AI soạn' => 'gold', default => 'wait' }) . '">' . e($s) . '</span>';
?>
<link rel="stylesheet" href="<?= e(asset('css/live-room.css')) ?>">
<style>
.ce .ce-st { display: inline-block; padding: 2px 9px; border-radius: 99px; font-size: 12px; font-weight: 700; white-space: nowrap; border: 1px solid var(--line-soft); }
.ce .ce-ok { color: var(--ok); background: rgba(62,207,142,.1); } .ce .ce-bad { color: var(--bad); background: rgba(255,92,108,.1); }
.ce .ce-gold { color: var(--gold-2); background: rgba(231,182,74,.12); } .ce .ce-wait { color: #cfd6e6; background: rgba(255,255,255,.05); }
.ce-flow { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin: 6px 0 0; }
.ce-flow div { padding: 10px 12px; border-radius: 12px; background: rgba(255,255,255,.03); border: 1px solid var(--line-soft); font-size: 13px; }
.ce-flow b { display: block; color: var(--gold-2); margin-bottom: 3px; }
.ce-post { display: grid; grid-template-columns: 170px 1fr; gap: 14px; padding: 14px 0; border-bottom: 1px solid rgba(255,255,255,.06); }
.ce-post:last-child { border-bottom: 0; }
.ce-post .ce-meta { display: grid; gap: 6px; align-content: start; font-size: 13px; }
.ce-post textarea { min-height: 110px; }
.ce-row { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-top: 8px; }
.ce-row form { margin: 0; display: inline-flex; gap: 6px; align-items: center; }
.ce-prompt { font-size: 12.5px; background: rgba(255,255,255,.03); border: 1px dashed var(--line-soft); border-radius: 10px; padding: 8px 10px; margin-top: 8px; white-space: pre-wrap; }
.ce-copy { cursor: pointer; }
.ce-warn { border-left: 3px solid var(--gold-2); padding: 8px 12px; background: rgba(231,182,74,.07); border-radius: 8px; font-size: 13px; margin: 8px 0; }
@media (max-width: 720px) { .ce-post { grid-template-columns: 1fr; } }
</style>
<div class="dash lr ce">
    <section class="panel lr-head">
        <div class="lr-head-t"><span class="lr-ico"><?= icon('bulb') ?></span>
            <div><h1>Bộ não nội dung</h1><p class="muted">Anh ra một câu lệnh: AI viết kịch bản video AI, tự tạo dự án + giao việc, lên lịch và tự đăng Fanpage, soạn trả lời bình luận, soạn bài cho hội nhóm.</p></div></div>
        <nav class="tabs lr-tabs"><?php foreach ($tabs as $k => [$l, $ic]): if ($k === 'cai-dat' && !$mgr) { continue; } ?><a class="<?= $k === $tab ? 'on' : '' ?>" href="<?= e(url('may-noi-dung', ['tab' => $k])) ?>"><?= icon($ic, 'ico sm') ?> <?= e($l) ?></a><?php endforeach; ?></nav>
    </section>
    <?php if ($flMsg !== ''): ?><div class="lr-flash <?= $flTone === 'ok' ? 'ok' : 'bad' ?>"><?= e($flMsg) ?></div><?php endif; ?>
    <?php if ($err !== null): ?><section class="panel"><p class="bad">Chưa mở được Bộ não nội dung: <?= e($err) ?></p></section></div><?php return; endif; ?>
    <?php if (!$pages): ?><div class="ce-warn">Chưa có fanpage nào kết nối nên bộ não chưa tự đăng được. Quản lý vào <a href="<?= e(url('tin-nhan-kh', ['tab' => 'facebook'])) ?>">Tin nhắn khách hàng &gt; Facebook</a> bấm "Thêm / kết nối lại Fanpage".</div><?php endif; ?>

<?php if ($tab === 'lenh'):
    $camps = ContentEngine::campaigns(30);
    $waiting = array_filter($camps, static fn ($c) => $c['status'] === 'Đang tạo');
    $products = Records::options('products');
?>
    <section class="panel">
        <?= ph('bulb', 'Ra lệnh một câu') ?>
        <?php if (!Ai::ready()): ?><p class="bad"><?= e((string) Ai::problem()) ?></p><?php endif; ?>
        <?= $form('lenh', ' class="lr-form"') ?>
            <label class="wide">Mục tiêu / ý tưởng<textarea name="brief" rows="3" required placeholder="VD: Tăng nhận diện bông tẩy trang Q.P Sợi Mịn trên Facebook trong 2 tuần, kéo khách sang Shopee mua combo 2 hộp"></textarea></label>
            <label>Sản phẩm trọng tâm<select name="product_id"><option value="">— Không chọn —</option><?php foreach ($products as $id => $n): ?><option value="<?= (int) $id ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
            <label>Fanpage đăng bài<select name="page_id"><?= $pageOpts((string) Settings::get('ce_page', '')) ?></select></label>
            <label>Số video AI<input type="number" name="videos" value="3" min="1" max="8"></label>
            <label>Số ngày đăng<input type="number" name="days" value="7" min="3" max="30"></label>
            <label class="lr-check"><input type="checkbox" name="new_page" value="1"> Cần fanpage mới (AI soạn sẵn tên, bio, prompt ảnh đại diện + ảnh bìa, 9 bài đầu)</label>
            <div class="wide"><button class="btn-gold"<?= Ai::ready() ? '' : ' disabled' ?>><?= icon('bulb', 'ico sm') ?> Bộ não làm luôn</button></div>
        </form>
        <div class="ce-flow">
            <div><b>1. Kịch bản video AI</b>Từng cảnh: hình, lời đọc, chữ trên màn hình, prompt tiếng Anh dán vào Veo / Kling / Runway.</div>
            <div><b>2. Tự tạo dự án</b>Dự án + việc giao người phòng Marketing ít việc nhất, có hạn từng việc.</div>
            <div><b>3. Dự án Claude</b>Bộ hướng dẫn dán vào claude.ai để đội media làm tiếp đúng giọng.</div>
            <div><b>4. Lịch đăng Fanpage</b>Duyệt 1 lần, hệ thống tự đăng đúng giờ (chữ, ảnh, video).</div>
            <div><b>5. Bình luận</b>Tự kéo bình luận, AI soạn trả lời, bật tự gửi được.</div>
            <div><b>6. Hội nhóm</b>Bài riêng từng nhóm, giao người đăng bằng tài khoản thật.</div>
        </div>
    </section>
    <?php if ($waiting): ?><meta http-equiv="refresh" content="12"><?php endif; ?>
    <section class="panel">
        <?= ph('layers', 'Các lệnh đã giao', '', count($camps) . ' lệnh') ?>
        <?php if (!$camps): ?><p class="muted">Chưa có lệnh nào.</p><?php else: ?>
        <div class="tbl-wrap"><table class="tbl">
            <tr><th>Lúc</th><th>Lệnh</th><th>Kết quả</th><th>Trạng thái</th><th></th></tr>
            <?php foreach ($camps as $c): $plan = $c['plan_json'] ? json_decode((string) $c['plan_json'], true) : null; ?>
            <tr>
                <td class="muted" style="white-space:nowrap"><?= e(date('H:i d/m', strtotime((string) $c['created_at']))) ?><?= (int) $c['auto'] ? '<br><small>tự động</small>' : '' ?></td>
                <td><?= e(mb_substr((string) $c['brief'], 0, 160)) ?><?php if ($c['title']): ?><br><b class="gold"><?= e($c['title']) ?></b><?php endif; ?></td>
                <td style="font-size:13px"><?php if ($plan): ?><?= count($plan['videos'] ?? []) ?> video · <?= count($plan['posts'] ?? []) ?> bài Fanpage · <?= count($plan['group_posts'] ?? []) ?> mẫu bài nhóm<?= !empty($plan['page_kit']['needed']) ? ' · bộ dựng fanpage mới' : '' ?><?php elseif ($c['status'] === 'Đang tạo'): ?><span class="muted">AI đang viết (1–4 phút), trang tự tải lại…</span><?php else: ?><span class="bad"><?= e((string) $c['error']) ?></span><?php endif; ?></td>
                <td><?= $chip((string) $c['status']) ?></td>
                <td class="lr-acts">
                    <?php if ($c['project_id']): ?><a class="btn-ghost sm" href="<?= e(url('du-an', ['id' => (int) $c['project_id']])) ?>">Mở dự án</a> <a class="btn-ghost sm" href="<?= e(url('may-noi-dung', ['tab' => 'lich', 'camp' => (int) $c['id']])) ?>">Lịch đăng</a><?php endif; ?>
                    <?php if ($c['status'] === 'Lỗi' || ($c['status'] === 'Đang tạo' && strtotime((string) $c['created_at']) < time() - 900)): ?><?= $form('chay-lai') ?><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn-gold sm">Chạy lại</button></form><?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'lich'):
    $camp = (int) ($_GET['camp'] ?? 0);
    $st = in_array($_GET['st'] ?? '', ContentEngine::POST_STATUS, true) ? (string) $_GET['st'] : '';
    $posts = ContentEngine::posts(['campaign' => $camp, 'status' => $st]);
    $pending = count(array_filter($posts, static fn ($p) => $p['status'] === 'Chờ duyệt'));
    $noPage = count(array_filter($posts, static fn ($p) => $p['page_id'] === '' && $p['status'] !== 'Đã đăng'));
?>
    <section class="panel">
        <?= ph('calendar', 'Lịch đăng Fanpage', '', count($posts) . ' bài' . ($camp ? ' · lệnh #' . $camp : '')) ?>
        <nav class="tabs" style="margin-bottom:10px"><a class="<?= $st === '' ? 'on' : '' ?>" href="<?= e(url('may-noi-dung', ['tab' => 'lich', 'camp' => $camp ?: null])) ?>">Tất cả</a><?php foreach (ContentEngine::POST_STATUS as $s): ?><a class="<?= $st === $s ? 'on' : '' ?>" href="<?= e(url('may-noi-dung', ['tab' => 'lich', 'st' => $s, 'camp' => $camp ?: null])) ?>"><?= e($s) ?></a><?php endforeach; ?></nav>
        <div class="ce-row">
            <?php if ($pending): ?><?= $form('duyet-het') ?><input type="hidden" name="camp" value="<?= $camp ?>"><button class="btn-gold sm"><?= icon('check', 'ico sm') ?> Duyệt tất cả <?= $pending ?> bài chờ duyệt</button></form><?php endif; ?>
            <?php if ($noPage && $pages): ?><?= $form('bai-trang') ?><input type="hidden" name="camp" value="<?= $camp ?>"><select name="page_id"><?= $pageOpts() ?></select><button class="btn-ghost sm">Gán fanpage cho <?= $noPage ?> bài chưa có</button></form><?php endif; ?>
        </div>
        <p class="muted lr-note">Bài "Đã duyệt" tự đăng đúng giờ (hệ thống kiểm tra 10 phút / lần). Bài video chỉ đăng khi đã tải video lên. Bài chữ có thể tải thêm ảnh (prompt ảnh AI có sẵn bên dưới).</p>
        <?php if (!$posts): ?><p class="muted">Chưa có bài nào. Ra lệnh ở tab "Ra lệnh cho bộ não".</p><?php endif; ?>
        <?php foreach ($posts as $p): $media = ContentEngine::media($p); $done = $p['status'] === 'Đã đăng'; ?>
        <div class="ce-post" id="bai-<?= (int) $p['id'] ?>">
            <div class="ce-meta">
                <b><?= e(date('H:i · d/m/Y', strtotime((string) $p['scheduled_at']))) ?></b>
                <?= $chip((string) $p['status']) ?>
                <span><?= e($p['kind'] === 'video' ? '🎬 Video' : ($media ? '🖼 Ảnh + chữ' : '📝 Bài chữ')) ?></span>
                <span class="muted"><?= e($pageName[$p['page_id']] ?? ($p['page_id'] === '' ? 'Chưa chọn fanpage' : 'Fanpage đã ngắt')) ?></span>
                <?php if ($p['kind'] === 'video' && !$done): ?><span class="<?= $media ? 'ok' : 'bad' ?>"><?= $media ? 'Đã có video' : 'Chưa có video' ?></span><?php endif; ?>
                <?php if ((int) $p['content_id']): ?><a href="<?= e(url('ql', ['e' => 'contents', 'id' => (int) $p['content_id']])) ?>">Kịch bản / nội dung</a><?php endif; ?>
                <?php if ($p['kind'] === 'video' && (int) $p['content_id'] && !$done): ?><a href="<?= e(url('dung-video', ['content' => (int) $p['content_id']])) ?>">Dựng video</a><?php endif; ?>
                <?php if ($done && $p['fb_post_id']): ?><a href="<?= e(ContentEngine::permalink((string) $p['fb_post_id'])) ?>" target="_blank" rel="noopener">Xem trên Facebook</a><?php endif; ?>
            </div>
            <div>
                <b><?= e((string) $p['title']) ?></b>
                <?php if ($done): ?>
                    <div class="ce-prompt"><?= e((string) $p['message']) ?></div>
                <?php else: ?>
                <?= $form('bai-luu') ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <textarea name="message" rows="5"><?= e((string) $p['message']) ?></textarea>
                    <div class="ce-row"><input type="datetime-local" name="scheduled_at" value="<?= e(date('Y-m-d\TH:i', strtotime((string) $p['scheduled_at']))) ?>" style="height:34px">
                        <select name="page_id" style="height:34px"><?= $pageOpts((string) $p['page_id']) ?></select>
                        <button class="btn-ghost sm">Lưu</button></div>
                </form>
                <?php endif; ?>
                <?php if ($p['error']): ?><p class="bad" style="font-size:13px;margin:6px 0 0"><?= e((string) $p['error']) ?></p><?php endif; ?>
                <?php if (!empty($p['image_prompt']) && !$done): ?><div class="ce-prompt"><b>Prompt ảnh AI (giống ảnh chụp thật):</b> <span><?= e((string) $p['image_prompt']) ?></span> <a class="ce-copy" data-copy="<?= e((string) $p['image_prompt']) ?>">Sao chép</a></div><?php endif; ?>
                <?php if (!$done): ?>
                <div class="ce-row">
                    <?= $form('bai-tep', ' enctype="multipart/form-data"') ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="file" name="file" aria-label="Chọn video hoặc ảnh cho bài đăng" accept="video/*,image/*" required style="max-width:220px"><button class="btn-ghost sm"><?= $p['kind'] === 'video' ? 'Tải video' : 'Tải ảnh / video' ?></button></form>
                    <?php if ($p['status'] === 'Chờ duyệt' || $p['status'] === 'Lỗi'): ?><?= $form('bai-duyet') ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn-gold sm">Duyệt</button></form><?php endif; ?>
                    <?php if ($p['status'] === 'Đã duyệt'): ?><?= $form('bai-cho') ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn-ghost sm">Huỷ duyệt</button></form><?php endif; ?>
                    <?php if ($p['status'] !== 'Bỏ'): ?><?= $form('bai-dang-ngay', ' onsubmit="return confirm(\'Đăng bài này lên Fanpage ngay bây giờ?\')"') ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn-ghost sm">Đăng ngay</button></form>
                    <?= $form('bai-bo') ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn-ghost sm">Bỏ bài</button></form><?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </section>

<?php elseif ($tab === 'binh-luan'):
    $cms = ContentEngine::comments('', 150);
    $cerr = Settings::get('ce_comment_error');
?>
    <section class="panel">
        <?= ph('chat', 'Bình luận trên bài Fanpage đã đăng', '', count($cms) . ' bình luận') ?>
        <div class="ce-row"><?= $form('bl-dong-bo') ?><button class="btn-ghost sm"><?= icon('refresh', 'ico sm') ?> Lấy bình luận mới</button></form>
            <span class="muted" style="font-size:13px">Tự lấy 30 phút / lần cho bài đăng 14 ngày gần nhất. AI soạn sẵn câu trả lời<?= ContentEngine::on('tu_tra_loi') ? ' và TỰ GỬI (đang bật)' : ', người trực bấm Gửi' ?>.</span></div>
        <?php if ($cerr): ?><p class="bad" style="font-size:13px"><?= e($cerr) ?></p><?php endif; ?>
        <?php if (!$cms): ?><p class="muted">Chưa có bình luận nào trên các bài bộ não đã đăng.</p><?php endif; ?>
        <?php foreach ($cms as $c): ?>
        <div class="ce-post">
            <div class="ce-meta"><b><?= e((string) $c['from_name']) ?></b><span class="muted"><?= e(date('H:i d/m', strtotime((string) $c['created_time']))) ?></span><?= $chip((string) $c['status']) ?>
                <?php if ($c['fb_post_id']): ?><a href="<?= e(ContentEngine::permalink((string) $c['fb_post_id'])) ?>" target="_blank" rel="noopener">Mở bài</a><?php endif; ?></div>
            <div>
                <div class="ce-prompt" style="border-style:solid"><?= e((string) $c['message']) ?></div>
                <small class="muted">Bài: <?= e(mb_substr((string) $c['post_title'], 0, 80)) ?></small>
                <?php if ($c['status'] === 'Đã trả lời'): ?><p style="margin:6px 0 0">↳ <?= e((string) $c['reply']) ?></p>
                <?php elseif ($c['status'] !== 'Bỏ qua'): ?>
                <?= $form('bl-gui') ?><input type="hidden" name="id" value="<?= e((string) $c['comment_id']) ?>">
                    <textarea name="reply" rows="2" placeholder="Câu trả lời…" style="margin-top:6px"><?= e((string) $c['reply']) ?></textarea>
                    <div class="ce-row"><button class="btn-gold sm">Gửi trả lời</button></div></form>
                <div class="ce-row"><?= $form('bl-bo') ?><input type="hidden" name="id" value="<?= e((string) $c['comment_id']) ?>"><button class="btn-ghost sm">Bỏ qua</button></form></div>
                <?php if ($c['error']): ?><p class="bad" style="font-size:13px"><?= e((string) $c['error']) ?></p><?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </section>

<?php elseif ($tab === 'nhom'):
    $groups = ContentEngine::groups();
    $gps = ContentEngine::groupPosts(150);
    $edit = null;
    foreach ($groups as $g) { if ((int) $g['id'] === (int) ($_GET['sua'] ?? 0)) { $edit = $g; } }
?>
    <div class="ce-warn">Meta đã đóng API đăng bài vào hội nhóm từ 22/04/2024, và tài khoản / fanpage dùng bot tự đăng, tự bình luận trong nhóm bị Facebook khoá rất nhanh. Vì vậy bộ não soạn bài riêng cho từng nhóm (giọng chia sẻ, không spam) và giao việc cho người đăng bằng tài khoản thật; CRM theo dõi nhóm nào đã đăng, link bài.</div>
    <section class="panel">
        <?= ph('users', 'Bài cần đăng vào hội nhóm', '', count(array_filter($gps, static fn ($x) => $x['status'] === 'Chờ đăng')) . ' chờ đăng') ?>
        <?php if (!$gps): ?><p class="muted">Chưa có bài. Thêm nhóm bên dưới, lần ra lệnh sau bộ não sẽ soạn bài cho từng nhóm.</p><?php endif; ?>
        <?php foreach ($gps as $g): ?>
        <div class="ce-post">
            <div class="ce-meta"><b><?= e((string) $g['group_name']) ?></b><?= $chip((string) $g['status']) ?>
                <?php if ($g['due_at']): ?><span class="muted">Hạn <?= e(date('d/m', strtotime((string) $g['due_at']))) ?></span><?php endif; ?>
                <?php if ($g['group_link']): ?><a href="<?= e((string) $g['group_link']) ?>" target="_blank" rel="noopener">Mở nhóm</a><?php endif; ?>
                <?php if ($g['link']): ?><a href="<?= e((string) $g['link']) ?>" target="_blank" rel="noopener">Bài đã đăng</a><?php endif; ?></div>
            <div>
                <div class="ce-prompt" style="border-style:solid"><?= e((string) $g['message']) ?></div>
                <?php if ($g['group_rules']): ?><small class="muted">Luật nhóm: <?= e(mb_substr((string) $g['group_rules'], 0, 200)) ?></small><?php endif; ?>
                <?php if ($g['status'] === 'Chờ đăng'): ?>
                <div class="ce-row"><a class="btn-ghost sm ce-copy" data-copy="<?= e((string) $g['message']) ?>">Sao chép nội dung</a>
                    <?= $form('nhom-bai') ?><input type="hidden" name="id" value="<?= (int) $g['id'] ?>"><input type="hidden" name="status" value="Đã đăng"><input type="text" name="link" placeholder="Dán link bài đã đăng" style="height:32px;width:240px"><button class="btn-gold sm">Đã đăng</button></form>
                    <?= $form('nhom-bai') ?><input type="hidden" name="id" value="<?= (int) $g['id'] ?>"><input type="hidden" name="status" value="Bỏ"><button class="btn-ghost sm">Bỏ</button></form></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </section>
    <section class="panel">
        <?= ph('users', $edit ? 'Sửa nhóm' : 'Hội nhóm công ty tham gia', '', count($groups) . ' nhóm') ?>
        <?= $form('nhom-luu', ' class="lr-form"') ?><?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
            <label>Tên nhóm<input type="text" name="name" required value="<?= e((string) ($edit['name'] ?? '')) ?>"></label>
            <label>Link nhóm<input type="text" name="link" placeholder="https://www.facebook.com/groups/..." value="<?= e((string) ($edit['link'] ?? '')) ?>"></label>
            <label>Chủ đề / khách trong nhóm<input type="text" name="topic" placeholder="VD: mẹ bỉm, skincare, review mỹ phẩm" value="<?= e((string) ($edit['topic'] ?? '')) ?>"></label>
            <label class="wide">Luật nhóm (AI đọc để không bị xoá bài)<textarea name="rules" rows="2"><?= e((string) ($edit['rules'] ?? '')) ?></textarea></label>
            <?php if ($edit): ?><label class="lr-check"><input type="checkbox" name="active" value="1"<?= (int) $edit['active'] ? ' checked' : '' ?>> Đang dùng</label><?php endif; ?>
            <div class="wide"><button class="btn-gold sm"><?= $edit ? 'Lưu nhóm' : 'Thêm nhóm' ?></button></div>
        </form>
        <?php if ($groups): ?><table class="tbl"><tr><th>Nhóm</th><th>Chủ đề</th><th>Trạng thái</th><th></th></tr>
            <?php foreach ($groups as $g): ?><tr><td><?= $g['link'] ? '<a href="' . e((string) $g['link']) . '" target="_blank" rel="noopener">' . e((string) $g['name']) . '</a>' : e((string) $g['name']) ?></td><td><?= e((string) $g['topic']) ?></td><td><?= (int) $g['active'] ? 'Đang dùng' : 'Tạm ngưng' ?></td>
                <td class="lr-acts"><a class="btn-ghost sm" href="<?= e(url('may-noi-dung', ['tab' => 'nhom', 'sua' => (int) $g['id']])) ?>">Sửa</a><?= $form('nhom-xoa', ' onsubmit="return confirm(\'Xoá nhóm này?\')"') ?><input type="hidden" name="id" value="<?= (int) $g['id'] ?>"><button class="btn-ghost sm">Xoá</button></form></td></tr><?php endforeach; ?>
        </table><?php endif; ?>
    </section>

<?php elseif ($tab === 'cai-dat' && $mgr): $products = Records::options('products'); ?>
    <section class="panel">
        <?= ph('shield', 'Cài đặt tự động') ?>
        <?= $form('cai-dat', ' class="lr-form"') ?>
            <label class="lr-check"><input type="checkbox" name="hang_tuan" value="1"<?= ContentEngine::on('hang_tuan') ? ' checked' : '' ?>> Sáng thứ Hai tự ra lệnh chiến dịch tuần mới (3 video, 7 ngày) từ nghiên cứu khách hàng mới nhất của Đội Media</label>
            <label class="lr-check"><input type="checkbox" name="tu_duyet" value="1"<?= ContentEngine::on('tu_duyet') ? ' checked' : '' ?>> Bài AI soạn tự duyệt (không chờ người duyệt, tới giờ là đăng)</label>
            <label class="lr-check"><input type="checkbox" name="tu_tra_loi" value="1"<?= ContentEngine::on('tu_tra_loi') ? ' checked' : '' ?>> AI tự gửi trả lời bình luận (không chờ người bấm Gửi)</label>
            <label>Fanpage mặc định<select name="page_id"><?= $pageOpts((string) Settings::get('ce_page', '')) ?></select></label>
            <label>Sản phẩm mặc định cho lệnh hằng tuần<select name="product_id"><option value="0">— AI tự chọn —</option><?php foreach ($products as $id => $n): ?><option value="<?= (int) $id ?>"<?= (int) Settings::get('ce_product', '0') === (int) $id ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
            <label class="wide">Lệnh hằng tuần (bỏ trống = AI tự chọn trọng tâm)<textarea name="brief_tuan" rows="2"><?= e((string) Settings::get('ce_brief_tuan', '')) ?></textarea></label>
            <div class="wide"><button class="btn-gold sm">Lưu cài đặt</button></div>
        </form>
    </section>
    <section class="panel">
        <?= ph('shield', 'Quyền Facebook cần cấp') ?>
        <p style="font-size:13.5px">Để tự đăng bài và trả lời bình luận, cấu hình Đăng nhập Facebook của app phải có thêm <b>pages_manage_posts</b>, <b>pages_manage_engagement</b>, <b>pages_read_user_content</b>; sau đó bấm "Thêm / kết nối lại Fanpage" ở Tin nhắn khách hàng &gt; Facebook. Fanpage mới tạo cũng cần kết nối lại như vậy.</p>
        <p class="muted" style="font-size:13px">Facebook không cho phần mềm tự tạo fanpage: bộ não soạn sẵn bộ dựng trang (tên, bio, prompt ảnh đại diện / ảnh bìa, 9 bài đầu) và giao việc tạo trang.</p>
    </section>
<?php endif; ?>
</div>
<script>
document.querySelectorAll('.ce-copy').forEach(function (a) {
    a.addEventListener('click', function (ev) {
        ev.preventDefault();
        navigator.clipboard.writeText(a.getAttribute('data-copy') || '').then(function () { var t = a.textContent; a.textContent = 'Đã sao chép ✓'; setTimeout(function () { a.textContent = t; }, 1500); });
    });
});
</script>

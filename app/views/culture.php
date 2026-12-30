<?php
/**
 * Văn hóa công ty: dịp vui hôm nay + lời chúc, ghi nhận đồng nghiệp, lịch sinh nhật và ngày lễ, giá trị cốt lõi.
 * @var ?string $flash @var ?string $error @var string $me @var array $user
 */
$names = Users::names();
$face = static function (array $p, int $size = 56): string {
    $u = Avatar::url($p['username'] ?? null);
    $talk = Avatar::talk($p['username'] ?? null);
    return $u ? '<img class="cul-photo"' . $talk . ' src="' . e($u) . '" alt="" style="width:' . $size . 'px;height:' . $size . 'px">' : '<span class="cul-chibi"' . $talk . '>' . chibi_svg($p, $size) . '</span>';
};
$sub = static fn (array $p): string => trim(($p['position'] ?? '') . (!empty($p['department']) ? ' · ' . $p['department'] : ''), ' ·');
$ico = ['sn' => 'gift', 'kn' => 'trophy', 'moi' => 'users'];
$quick = [
    'sn' => ['Chúc mừng sinh nhật! Chúc bạn tuổi mới thật nhiều sức khoẻ và niềm vui.', 'Sinh nhật vui vẻ nhé! Cảm ơn bạn vì luôn hết mình cùng cả đội.', 'Tuổi mới rực rỡ, công việc thuận lợi, gia đình bình an nhé!'],
    'kn' => ['Chúc mừng cột mốc mới! Cảm ơn bạn đã gắn bó cùng cả nhà.', 'Cảm ơn những đóng góp của bạn, chúc chặng đường tới thật nhiều thành công.'],
    'moi' => ['Chào mừng bạn đến với cả nhà KING ALAN! Cần gì cứ hỏi mình nhé.', 'Rất vui được làm việc cùng bạn, chúc bạn những ngày đầu thật suôn sẻ!'],
];
?>
<link rel="stylesheet" href="<?= e(asset('css/culture.css')) ?>">
<div class="dash cul">
    <?= hero_deco('gift', 'Văn hóa công ty', 'Sinh nhật · Lời chúc · Ghi nhận đồng nghiệp · Ngày của công ty', '<div class="hero-btns"><a class="btn-gold" href="#ghi-nhan">' . icon('star', 'ico sm') . 'Khen đồng nghiệp</a>'
        . (Culture::canFill() ? '<a class="btn-ghost" href="' . e(url('van-hoa', ['tab' => 'ho-so'])) . '">' . icon('idcard', 'ico sm') . 'Điền hồ sơ nhân viên</a>' : '') . '</div>') ?>
    <?php require APP_PATH . '/views/records/_flash.php'; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div></div><?php return; endif; ?>

    <section class="panel cul-now" id="dip">
        <?php $isToday = (bool) array_filter($now, static fn ($m) => $m['in'] === 0); ?>
        <?= ph('gift', $isToday ? 'Hôm nay có gì vui' : 'Dịp vui của cả nhà', $now ? '<span class="pill gold">' . count($now) . ' dịp</span>' : '') ?>
        <?php if (!$now): $nx = $next[0] ?? null; $noBd = count(array_filter($staff, static fn ($s) => !$s['birthday'])); ?>
            <div class="cul-none"><?php if ($nx): ?><?= $face($nx['emp'], 72) ?><div><small>Dịp vui sắp tới</small><b><?= e(Culture::title($nx)) ?></b><span><?= e(Culture::when($nx['in'], $nx['date'])) ?></span></div>
                <?php else: ?><span class="cul-ico"><?= icon('calendar') ?></span><div><b>Chưa có sinh nhật hay kỷ niệm nào trong 60 ngày tới</b><span><?= $noBd ? num($noBd) . '/' . num(count($staff)) . ' người chưa có ngày sinh trong hồ sơ.' : 'Đúng ngày, trang này sẽ mở chỗ gửi lời chúc.' ?></span></div><?php endif; ?></div>
        <?php endif; ?>
        <div class="cul-cards">
        <?php foreach ($now as $m): $p = $m['emp']; $ws = $wishes[$p['id'] . '|' . $m['event']] ?? []; $isMe = $p['username'] !== null && $p['username'] !== '' && $p['username'] === $me;
            $myW = array_values(array_filter($ws, static fn ($w) => $w['author'] === $me))[0] ?? null; ?>
            <article class="cul-card t-<?= e($m['type']) ?><?= $m['in'] === 0 ? ' today' : '' ?>">
                <?php if ($m['in'] === 0): ?><div class="cul-confetti" aria-hidden="true"><?= str_repeat('<i></i>', 14) ?></div><?php endif; ?>
                <header><?= $face($p, 92) ?><div>
                    <span class="pill <?= $m['in'] === 0 ? 'gold' : 'blue' ?>"><?= icon($ico[$m['type']], 'ico xs') ?> <?= e(Culture::when($m['in'], $m['date'])) ?></span>
                    <h3><?= e(Culture::title($m)) ?></h3>
                    <p><?= e($sub($p)) ?></p>
                    <?php if ($m['type'] === 'sn' && $p['hobby']): ?><p class="cul-hobby">Sở thích: <?= e($p['hobby']) ?></p><?php endif; ?>
                </div></header>
                <?php if ($isMe): ?>
                    <p class="cul-you"><?= $m['type'] === 'sn' ? 'Chúc mừng sinh nhật bạn! Cả nhà KING ALAN chúc bạn một tuổi mới thật nhiều niềm vui.' : ($m['type'] === 'kn' ? 'Cảm ơn bạn đã đồng hành cùng KING ALAN ' . num($m['years']) . ' năm qua!' : 'Chào mừng bạn đến với KING ALAN!') ?></p>
                <?php else: ?>
                    <form method="post" action="<?= e(url('van-hoa-chuc')) ?>" class="cul-form"><?= csrf_field() ?><input type="hidden" name="emp" value="<?= (int) $p['id'] ?>"><input type="hidden" name="event" value="<?= e($m['event']) ?>">
                        <div class="cul-quick"><?php foreach ($quick[$m['type']] as $i => $q): ?><button type="button" data-cul-fill="<?= e($q) ?>">Mẫu <?= $i + 1 ?></button><?php endforeach; ?></div>
                        <textarea name="body" rows="2" maxlength="500" required placeholder="Viết lời chúc của bạn..." aria-label="Lời chúc gửi <?= e($p['name']) ?>"><?= e($myW['body'] ?? '') ?></textarea>
                        <button class="btn-gold sm"><?= icon('send', 'ico sm') ?> <?= $myW ? 'Sửa lời chúc' : 'Gửi lời chúc' ?></button>
                    </form>
                <?php endif; ?>
                <?php if ($ws): ?>
                    <details class="cul-wishes"<?= $isMe || count($ws) <= 4 ? ' open' : '' ?>><summary><?= num(count($ws)) ?> lời chúc</summary><ul>
                        <?php foreach ($ws as $w): ?><li id="p<?= (int) $w['id'] ?>"><b><?= e($names[$w['author']] ?? $w['author']) ?></b> <?= nl2br(e($w['body'])) ?>
                            <?php if ($w['author'] === $me || Perm::isManager()): ?><form method="post" action="<?= e(url('van-hoa-go')) ?>" class="cul-del" data-confirm="Gỡ lời chúc này?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $w['id'] ?>"><button title="Gỡ" aria-label="Gỡ lời chúc"><?= icon('x', 'ico xs') ?></button></form><?php endif; ?></li><?php endforeach; ?>
                    </ul></details>
                <?php else: ?><p class="muted cul-first"><?= $isMe ? 'Lời chúc của đồng nghiệp sẽ hiện ở đây.' : 'Chưa có lời chúc nào, bạn mở hàng nhé.' ?></p><?php endif; ?>
            </article>
        <?php endforeach; ?>
        </div>
    </section>

    <div class="cul-grid">
        <div class="dash-col">
            <section class="panel" id="ghi-nhan">
                <?= ph('star', 'Khen đồng nghiệp', '', 'Ai làm tốt điều gì, nói cho cả nhà biết') ?>
                <form method="post" action="<?= e(url('van-hoa-khen')) ?>" class="cul-form cul-praise"><?= csrf_field() ?>
                    <div class="cul-two">
                        <label><span>Khen ai</span><select name="emp" required><option value="">Chọn đồng nghiệp</option><?php foreach ($staff as $s): if ($s['username'] === $me && $me !== '') { continue; } ?><option value="<?= (int) $s['id'] ?>"<?= (int) ($old['emp'] ?? 0) === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name'] . ($s['position'] ? ' · ' . $s['position'] : '')) ?></option><?php endforeach; ?></select></label>
                        <fieldset><legend>Giá trị đã thể hiện</legend><div class="cul-vals"><?php foreach ($conf['values'] as $v): ?><label><input type="radio" name="value" value="<?= e($v) ?>" required<?= ($old['value'] ?? '') === $v ? ' checked' : '' ?>><span><?= e($v) ?></span></label><?php endforeach; ?></div></fieldset>
                    </div>
                    <textarea name="body" rows="2" maxlength="500" required placeholder="Đồng nghiệp đã làm gì đáng khen? Càng cụ thể càng vui." aria-label="Nội dung lời khen"><?= e($old['body'] ?? '') ?></textarea>
                    <button class="btn-gold sm"><?= icon('star', 'ico sm') ?> Gửi lời khen</button>
                </form>
            </section>
            <section class="panel" id="bang-khen">
                <?= ph('trophy', 'Bảng ghi nhận', '<span class="pill gold">' . num($feed['total']) . ' lời khen</span>') ?>
                <form class="cul-filter" method="get" action="/"><input type="hidden" name="p" value="van-hoa">
                    <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Tìm tên, nội dung" aria-label="Tìm">
                    <select name="gt" aria-label="Lọc giá trị"><option value="">Mọi giá trị</option><?php foreach ($conf['values'] as $v): ?><option<?= $f['gt'] === $v ? ' selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
                    <select name="nv" aria-label="Lọc nhân viên"><option value="">Mọi người</option><?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>"<?= $f['nv'] === (int) $s['id'] ? ' selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
                    <button class="btn-ghost sm">Lọc</button><?php if (array_filter($f)): ?><a class="btn-ghost sm" href="<?= e(url('van-hoa')) ?>#bang-khen">Bỏ lọc</a><?php endif; ?>
                </form>
                <?php $cur = array_filter($f); $here = url('van-hoa', $cur + ($feed['page'] > 1 ? ['trang' => $feed['page']] : [])); ?>
                <?php if (!$feed['rows']): ?><p class="muted empty"><?= $cur ? 'Không có lời khen nào khớp bộ lọc.' : 'Chưa có lời khen nào. Bạn mở đầu nhé.' ?></p><?php endif; ?>
                <ul class="cul-feed">
                    <?php foreach ($feed['rows'] as $r): ?>
                        <li id="p<?= (int) $r['id'] ?>"><?= $face(['name' => $r['emp_name'], 'username' => $r['emp_user'], 'code' => $r['emp_code'], 'gender' => $r['emp_gender'], 'position' => $r['emp_pos']], 52) ?>
                            <div><p class="cul-who"><b><?= e($r['emp_name']) ?></b> <span class="pill gold"><?= e($r['value']) ?></span></p>
                                <p><?= nl2br(e($r['body'])) ?></p>
                                <div class="cul-foot"><small class="muted"><?= e($names[$r['author']] ?? $r['author']) ?> · <?= e(Notify::ago((string) $r['created_at'])) ?></small>
                                    <form method="post" action="<?= e(url('van-hoa-tim')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= e($here) ?>"><button class="cul-like<?= $r['liked'] ? ' on' : '' ?>" aria-pressed="<?= $r['liked'] ? 'true' : 'false' ?>" aria-label="Thả tim"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7.5-4.6-9.2-9.2C1.6 7.4 3.8 4.5 7 4.5c2 0 3.8 1.1 5 3 1.2-1.9 3-3 5-3 3.2 0 5.4 2.9 4.2 6.300C19.5 15.4 12 20 12 20z"/></svg><?= num((int) $r['likes']) ?></button></form>
                                    <?php if ($r['author'] === $me || Perm::isManager()): ?><form method="post" action="<?= e(url('van-hoa-go')) ?>" data-confirm="Gỡ lời khen này?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="back" value="<?= e($here) ?>"><button class="cul-link">Gỡ</button></form><?php endif; ?>
                                </div></div></li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($feed['pages'] > 1): ?><nav class="cul-pages" aria-label="Trang"><?php if ($feed['page'] > 1): ?><a class="btn-ghost sm" href="<?= e(url('van-hoa', $cur + ['trang' => $feed['page'] - 1])) ?>#bang-khen">Mới hơn</a><?php endif; ?><span class="muted">Trang <?= num($feed['page']) ?>/<?= num($feed['pages']) ?></span><?php if ($feed['page'] < $feed['pages']): ?><a class="btn-ghost sm" href="<?= e(url('van-hoa', $cur + ['trang' => $feed['page'] + 1])) ?>#bang-khen">Cũ hơn</a><?php endif; ?></nav><?php endif; ?>
            </section>
            <section class="panel" id="sinh-nhat">
                <?= ph('calendar', 'Sinh nhật trong năm', '', 'chỉ hiện ngày và tháng') ?>
                <div class="cul-year"><?php foreach ($calendar as $mo => $list): ?>
                    <div class="<?= $mo === (int) date('n') ? 'on' : '' ?>"><b>Tháng <?= $mo ?></b><?php foreach ($list as [$d, $n]): ?><span><i><?= $d ?></i><?= e($n) ?></span><?php endforeach; ?><?php if (!$list): ?><span class="muted">Không có ai</span><?php endif; ?></div>
                <?php endforeach; ?></div>
            </section>
        </div>
        <div class="dash-col">
            <?php if ($mine): $lack = array_filter(['birthday', 'gender', 'phone', 'hometown', 'hobby', 'shirt_size'], static fn ($k) => (string) $mine[$k] === ''); $fd = Records::def('employees')['fields']; ?>
            <section class="panel">
                <details class="cul-mine"<?= in_array('birthday', $lack, true) ? ' open' : '' ?>><summary><?= icon('user', 'ico sm') ?> Thông tin của tôi <?= $lack ? '<span class="pill gold">Còn thiếu ' . count($lack) . '</span>' : '<span class="pill green">Đã đủ</span>' ?></summary>
                <form method="post" action="<?= e(url('van-hoa-cua-toi')) ?>" class="cul-form"><?= csrf_field() ?>
                    <?php if (!$mine['birthday']): ?><label><span>Ngày sinh</span><input type="date" name="birthday"></label><?php else: ?><p class="muted">Ngày sinh <?= e(date('d/m/Y', strtotime($mine['birthday']))) ?>. Sai thì nhờ quản lý sửa.</p><?php endif; ?>
                    <?php if (!$mine['gender']): ?><label><span>Giới tính</span><select name="gender"><option value=""></option><option>Nam</option><option>Nữ</option></select></label><?php endif; ?>
                    <label><span>Điện thoại</span><input name="phone" inputmode="tel" value="<?= e($mine['phone']) ?>"></label>
                    <label><span>Quê quán</span><input name="hometown" maxlength="100" value="<?= e($mine['hometown']) ?>"></label>
                    <label><span>Sở thích</span><input name="hobby" maxlength="200" value="<?= e($mine['hobby']) ?>" placeholder="Đồng nghiệp thấy vào ngày sinh nhật bạn"></label>
                    <label><span>Size áo</span><select name="shirt_size"><option value=""></option><?php foreach ($fd['shirt_size']['options'] as $o): ?><option<?= $mine['shirt_size'] === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select></label>
                    <button class="btn-gold sm"><?= icon('check', 'ico sm') ?> Lưu</button>
                </form></details>
            </section>
            <?php endif; ?>
            <section class="panel" id="lich">
                <?= ph('calendar', 'Sắp tới') ?>
                <?php $up = array_merge(array_map(static fn ($m) => [$m['in'], $m['date'], Culture::title($m), $ico[$m['type']]], $next), array_map(static fn ($h) => [$h['in'], $h['date'], $h['name'], $h['own'] ? 'crown' : 'flag'], $holidays)); usort($up, static fn ($a, $b) => $a[0] <=> $b[0]); ?>
                <ul class="cul-up"><?php foreach (array_slice($up, 0, 14) as [$in, $date, $t, $ic]): ?><li><span class="cul-day"><b><?= date('d', strtotime($date)) ?></b><small>Th <?= date('n', strtotime($date)) ?></small></span><div><b><?= e($t) ?></b><small class="muted"><?= icon($ic, 'ico xs') ?> <?= e($in === 0 ? 'Hôm nay' : ($in === 1 ? 'Ngày mai' : 'Còn ' . $in . ' ngày')) ?></small></div></li><?php endforeach; ?></ul>
            </section>
            <section class="panel">
                <?= ph('trophy', 'Được khen nhiều nhất tháng ' . date('n')) ?>
                <?php if (!$stars): ?><p class="muted">Tháng này chưa có lời khen nào.</p><?php endif; ?>
                <ol class="cul-stars"><?php foreach ($stars as $s): ?><li><?= $face($s, 44) ?><div><b><?= e($s['name']) ?></b><small class="muted"><?= num((int) $s['givers']) ?> đồng nghiệp khen · <?= num((int) $s['n']) ?> lời khen</small></div></li><?php endforeach; ?></ol>
            </section>
            <section class="panel cul-core">
                <?= ph('crown', 'Giá trị cốt lõi') ?>
                <?php if ($conf['mission'] !== ''): ?><p><?= e($conf['mission']) ?></p><?php endif; ?>
                <ul><?php foreach ($counts as $v => $n): ?><li><b><?= e($v) ?></b><a href="<?= e(url('van-hoa', ['gt' => $v])) ?>#bang-khen"><?= num($n) ?> lời khen tháng này</a></li><?php endforeach; ?></ul>
                <?php if (Perm::isAdmin()): ?>
                <details class="cul-mine"><summary><?= icon('settings', 'ico sm') ?> Sửa giá trị, ngày của công ty</summary>
                    <form method="post" action="<?= e(url('van-hoa-cai-dat')) ?>" class="cul-form"><?= csrf_field() ?>
                        <label><span>Sứ mệnh</span><textarea name="mission" rows="3" maxlength="400"><?= e($conf['mission']) ?></textarea></label>
                        <label><span>Giá trị cốt lõi, mỗi dòng một giá trị</span><textarea name="values" rows="5"><?= e(implode("\n", $conf['values'])) ?></textarea></label>
                        <label><span>Ngày của công ty, mỗi dòng: Tên - dd/mm/yyyy</span><textarea name="days" rows="3" placeholder="Thành lập công ty - 07/02/2020"><?= e(implode("\n", array_map(static fn ($d) => $d['name'] . ' - ' . implode('/', array_reverse(explode('-', $d['md']))) . ($d['year'] ? '/' . $d['year'] : ''), $conf['days']))) ?></textarea></label>
                        <label class="cul-check"><input type="checkbox" name="holidays" value="1"<?= $conf['holidays'] ? ' checked' : '' ?>> Tự gửi lời chúc ngày lễ cho nhân viên</label>
                        <button class="btn-gold sm"><?= icon('check', 'ico sm') ?> Lưu</button>
                    </form></details>
                <?php endif; ?>
            </section>
        </div>
    </div>
</div>
<script src="<?= e(asset('js/culture.js')) ?>" defer></script>

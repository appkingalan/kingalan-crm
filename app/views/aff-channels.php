<?php
/**
 * Kênh aff của công ty: số liệu kênh, video đã đăng, tình trạng, người quản lý.
 * @var ?string $flash @var ?string $error @var string $tab @var list<array> $apps @var list<array> $all @var list<array> $list @var ?array $ch @var list<string> $staff
 * @var array{on:bool,time:string,target:int} $set @var ?array $daily @var ?array $vids @var list<array> $sold @var ?array $chart @var array<string,string> $f @var string $sort @var string $dir @var int $trang @var bool $canEdit
 */
$set ??= ['on' => true, 'time' => '17:00', 'target' => 1];
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$ago = static function (int $t): string {
    $d = (int) floor((strtotime('today') - strtotime(date('Y-m-d', $t))) / 86400);
    return $d <= 0 ? 'hôm nay' : ($d === 1 ? 'hôm qua' : num($d) . ' ngày trước');
};
$n = static fn ($v): string => $v === null ? '—' : num((int) $v);
$money = static fn (float $v): string => RevLock::money(vnd($v));
$title = static fn (array $c): string => $c['name'] !== '' ? $c['name'] : ($c['display_name'] !== '' ? $c['display_name'] : '@' . $c['username']);
$keep = array_filter(['tab' => $tab !== 'kenh' ? $tab : '', 'kenh' => $ch['id'] ?? '', 'q' => $f['q'], 'ql' => $f['ql'], 'tt' => $f['tt'], 'tu' => $f['tu'], 'den' => $f['den'], 'xep' => $sort, 'chieu' => $sort !== '' && $dir === 'asc' ? 'tang' : ''], static fn ($v) => $v !== '');
$back = url('kenh-aff', $keep + ($trang > 1 ? ['trang' => $trang] : []));
$th = static function (string $k, string $label, bool $num = true) use ($keep, $sort, $dir): string {
    $on = $sort === $k;
    $next = $on && $dir === 'desc' ? 'tang' : 'giam';
    return '<th' . ($num ? ' class="num"' : '') . ($on ? ' aria-sort="' . ($dir === 'asc' ? 'ascending' : 'descending') . '"' : '') . '><a href="' . e(url('kenh-aff', ['xep' => $k, 'chieu' => $next] + $keep)) . '">' . e($label) . '</a></th>';
};
$pill = static fn (string $s): string => '<span class="pill ' . AffChannels::STATUS[$s][1] . '">' . e(AffChannels::STATUS[$s][0]) . '</span>';
$face = static fn (array $c): string => '<span class="kaf-av">' . e(mb_strtoupper(mb_substr($title($c), 0, 1))) . ($c['avatar'] !== '' ? '<img src="' . e($c['avatar']) . '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">' : '') . '</span>';
$form = static fn (string $op, int $id = 0): string => '<form method="post" action="' . e(url('kenh-aff-luu')) . '">' . csrf_field() . '<input type="hidden" name="op" value="' . $op . '"><input type="hidden" name="back" value="' . e($back) . '">' . ($id ? '<input type="hidden" name="id" value="' . $id . '">' : '');
$connect = static function (array $c, string $cls = 'btn-ghost sm') use ($apps, $form): string {
    if (!$apps) {
        return '';
    }
    $h = str_replace('<form ', '<form class="kaf-noi" ', $form('noi', (int) $c['id']));
    if (count($apps) > 1) { // mỗi sandbox chỉ chứa 10 kênh nên phải chọn đúng bộ khoá có kênh này
        $h .= '<select name="app" aria-label="Bộ khoá">';
        foreach ($apps as $a) {
            $h .= '<option value="' . (int) $a['id'] . '"' . ((int) $c['app_id'] === (int) $a['id'] ? ' selected' : '') . '>' . e($a['label'] ?: 'Khoá ' . $a['id']) . '</option>';
        }
        $h .= '</select>';
    } else {
        $h .= '<input type="hidden" name="app" value="' . (int) $apps[0]['id'] . '">';
    }
    return $h . '<button class="' . $cls . '" type="submit">' . icon('link', 'ico sm') . ' ' . ($c['connected'] ? 'Kết nối lại' : 'Kết nối') . '</button></form>';
};
// Hôm nay đã đăng mấy video; chưa đủ thì có nút Nhắc người quản lý
$todayCell = static function (array $c) use ($form, $canEdit, $set): string {
    if ($c['today'] === null) {
        return '<span class="muted">' . (!$c['connected'] ? 'Chưa kết nối' : ($c['need_login'] ? 'Lỗi kết nối' : 'Chưa có số')) . '</span>';
    }
    if ($c['today'] >= $set['target']) {
        return '<span class="pill ok">' . num($c['today']) . ' video</span>';
    }
    $h = '<span class="pill bad">' . ($c['today'] ? num($c['today']) . '/' . num($set['target']) . ' video' : 'Chưa đăng') . '</span>';
    if ($c['user'] === '') {
        $h .= '<small class="muted kaf-d">' . ($c['manager'] === '' ? 'Chưa có người quản lý' : 'Người quản lý chưa có tài khoản') . '</small>';
    } elseif ($canEdit) {
        $h .= str_replace('<form ', '<form class="kaf-noi" ', $form('nhac', (int) $c['id'])) . '<button class="btn-gold sm" type="submit">' . icon('bell', 'ico sm') . ' Nhắc</button></form>';
    }
    return $h . ($c['reminded'] ? '<small class="muted kaf-d">Đã nhắc ' . date('H:i', $c['reminded']) . '</small>' : '');
};
$known = array_filter($all, static fn ($c) => $c['today'] !== null);
$on = array_filter($all, static fn ($c) => (int) $c['synced_at'] > 0);
$sum = static fn (string $k): int => (int) array_sum(array_map(static fn ($c) => (int) ($c[$k] ?? 0), $all));
$mgr = array_values(array_unique(array_filter(array_column($all, 'manager'))));
sort($mgr);
?>
<div class="dash tta kaf">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('video') ?></span>
            <div>
                <h1>Kênh aff <span>của công ty</span></h1>
                <p>Số liệu kênh, ngày đăng từng video, tình trạng đăng bài và người quản lý.</p>
            </div>
        </div>
        <div class="tta-top-r">
            <?php if ($ch): ?><a class="btn-ghost sm" href="<?= e(url('kenh-aff')) ?>">Tất cả kênh</a><?php endif; ?>
            <?php if ($canEdit && !$ch): ?><a class="btn-gold sm" href="#them-kenh"><?= icon('plus', 'ico sm') ?> Thêm kênh</a><?php endif; ?>
        </div>
    </header>

    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

    <?php if ($all && !$on && !$apps && !$ch): ?>
        <div class="alert warn">Chưa kết nối kênh nào nên chưa có ngày đăng và lượt xem. Follower và đơn bên dưới lấy từ TikTok Shop. <?php if (Perm::isAdmin()): ?><a class="gold" href="#khoa-app">Xem các bước kết nối</a><?php endif; ?></div>
    <?php endif; ?>

    <?php if (!$ch): ?>
    <div class="tta-kpis kaf-kpis">
        <div class="tta-kpi"><small>Kênh aff</small><strong><?= num(count($all)) ?></strong><em><?= num(count($on)) ?> kênh có số liệu video</em></div>
        <div class="tta-kpi"><small>Người theo dõi</small><strong><?= $all ? num($sum('followers')) : '—' ?></strong><em>cộng các kênh có số</em></div>
        <div class="tta-kpi"><small>Video đăng hôm nay</small><strong><?= $known ? num($sum('today')) : '—' ?></strong><em><?= $known ? num(count(array_filter($known, static fn ($c) => $c['today'] < $set['target']))) . ' kênh chưa đăng đủ' : 'cần kết nối kênh' ?></em></div>
        <div class="tta-kpi"><small>Video đăng 7 ngày</small><strong><?= $on ? num($sum('v7')) : '—' ?></strong><em><?= $on ? num($sum('v30')) . ' video trong 30 ngày' : 'cần kết nối kênh' ?></em></div>
        <div class="tta-kpi"><small>Lượt xem video 30 ngày</small><strong><?= $on ? num($sum('views30')) : '—' ?></strong><em>của video đăng trong 30 ngày</em></div>
        <div class="tta-kpi"><small>Đơn cho shop mình 30 ngày</small><strong><?= num($sum('orders30')) ?></strong><em>Doanh số <?= $money((float) array_sum(array_column($all, 'gmv30'))) ?></em></div>
    </div>
    <?php endif; ?>

    <?php if ($ch): $c = $ch; ?>
    <section class="panel tta-panel">
        <div class="kaf-head">
            <?= $face($c) ?>
            <div>
                <h2><?= e($title($c)) ?> <?= $pill($c['status']) ?></h2>
                <a class="gold" href="https://www.tiktok.com/@<?= e($c['username']) ?>" target="_blank" rel="noopener">@<?= e($c['username']) ?></a>
                <small class="muted"><?= $c['synced_at'] ? 'Cập nhật ' . e(date('H:i d/m', (int) $c['synced_at'])) : 'Chưa có số liệu video' ?><?= $c['synced_at'] && !$c['full_done'] ? ', đang lấy tiếp video cũ' : '' ?></small>
            </div>
            <?php if ($canEdit): ?>
            <div class="kaf-acts">
                <?php if ($c['connected'] && !$c['need_login']): ?><?= $form('tai', (int) $c['id']) ?><button class="btn-gold sm" type="submit"><?= icon('refresh', 'ico sm') ?> Cập nhật ngay</button></form><?php endif; ?>
                <?php if (!$c['connected'] || $c['need_login']): ?><?= $connect($c, 'btn-gold sm') ?><?php endif; ?>
                <?php if ($c['connected']): ?><?= str_replace('<form ', '<form data-confirm="Ngắt kết nối @' . e($c['username']) . '? Số liệu cũ vẫn giữ." ', $form('ngat', (int) $c['id'])) ?><button class="btn-ghost sm" type="submit">Ngắt kết nối</button></form><?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php if ($c['last_error'] !== ''): ?><div class="alert bad"><?= e($c['last_error']) ?></div><?php endif; ?>
        <div class="tta-kpis kaf-kpis">
            <div class="tta-kpi"><small>Người theo dõi</small><strong><?= $n($c['followers']) ?></strong><em><?= $c['follow_up'] !== null ? ($c['follow_up'] >= 0 ? '+' : '') . num($c['follow_up']) . ' trong 7 ngày' : ($c['follow_src'] === 'shop' ? 'theo TikTok Shop' : '&nbsp;') ?></em></div>
            <div class="tta-kpi"><small>Tổng lượt thích</small><strong><?= $n($c['likes']) ?></strong><em>toàn kênh</em></div>
            <div class="tta-kpi"><small>Tổng video</small><strong><?= $n($c['video_count']) ?></strong><em>video công khai</em></div>
            <div class="tta-kpi"><small>Đăng gần nhất</small><strong><?= $c['last_post'] ? e($ago($c['last_post'])) : '—' ?></strong><em><?= $c['last_post'] ? e(date('H:i d/m/Y', $c['last_post'])) : '&nbsp;' ?></em></div>
            <div class="tta-kpi"><small>Video 7 / 30 ngày</small><strong><?= $n($c['v7']) ?> / <?= $n($c['v30']) ?></strong><em><?= $n($c['views30']) ?> lượt xem</em></div>
            <div class="tta-kpi"><small>Đơn cho shop mình 30 ngày</small><strong><?= num($c['orders30']) ?></strong><em>Doanh số <?= $money($c['gmv30']) ?></em></div>
        </div>
        <?php if ($canEdit): ?>
        <?= str_replace('<form ', '<form class="tta-set kaf-edit" ', $form('sua', (int) $c['id'])) ?>
            <label>Tên kênh<input type="text" name="name" value="<?= e($c['name']) ?>" maxlength="190"></label>
            <label>Người quản lý kênh<input type="text" name="manager" value="<?= e($c['manager']) ?>" list="kaf-nv" maxlength="190" placeholder="Chọn nhân viên"></label>
            <label class="grow">Ghi chú<input type="text" name="note" value="<?= e($c['note']) ?>" maxlength="500"></label>
            <button class="btn-gold sm" type="submit">Lưu</button>
        </form>
        <?php if (Perm::isManager()): ?><?= str_replace('<form ', '<form class="kaf-del" data-confirm="Xoá @' . e($c['username']) . ' và số liệu video của kênh khỏi CRM?" ', $form('xoa', (int) $c['id'])) ?><button class="btn-ghost sm" type="submit"><?= icon('trash', 'ico sm') ?> Xoá kênh</button></form><?php endif; ?>
        <?php elseif ($c['manager'] !== ''): ?><p class="tta-hint">Người quản lý: <b><?= e($c['manager']) ?></b></p><?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if (!$ch): ?>
    <section class="panel tta-bar">
        <div class="tta-bar-row">
            <nav class="tta-presets"><a href="<?= e(url('kenh-aff')) ?>"<?= $tab === 'kenh' ? ' class="on"' : '' ?>>Kênh</a><a href="<?= e(url('kenh-aff', ['tab' => 'ngay'])) ?>"<?= $tab === 'ngay' ? ' class="on"' : '' ?>>Báo cáo mỗi ngày</a><a href="<?= e(url('kenh-aff', ['tab' => 'video'])) ?>"<?= $tab === 'video' ? ' class="on"' : '' ?>>Video đã đăng</a></nav>
            <form method="get" action="/" class="tta-tools">
                <input type="hidden" name="p" value="kenh-aff"><?php if ($tab !== 'kenh'): ?><input type="hidden" name="tab" value="<?= e($tab) ?>"><?php endif; ?>
                <input class="tta-q" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="<?= $tab === 'video' ? 'Tìm video, kênh' : 'Tìm kênh, người quản lý' ?>">
                <select name="ql" aria-label="Người quản lý"><option value="">Mọi người quản lý</option><?php foreach ($mgr as $m): ?><option<?= $m === $f['ql'] ? ' selected' : '' ?>><?= e($m) ?></option><?php endforeach; ?></select>
                <?php if ($tab !== 'video'): ?>
                <select name="tt" aria-label="Tình trạng"><option value="">Mọi tình trạng</option><?php foreach (AffChannels::STATUS as $k => [$lb]): ?><option value="<?= $k ?>"<?= $k === $f['tt'] ? ' selected' : '' ?>><?= e($lb) ?></option><?php endforeach; ?></select>
                <?php else: ?>
                <input type="date" name="tu" value="<?= e($f['tu']) ?>" aria-label="Đăng từ ngày"><input type="date" name="den" value="<?= e($f['den']) ?>" aria-label="Đến ngày">
                <?php endif; ?>
                <button class="btn-gold sm" type="submit">Lọc</button>
            </form>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!$ch && $tab === 'kenh'): ?>
    <section class="panel tta-panel">
        <div class="tta-wrap">
            <table class="tbl tta-tbl kaf-tbl">
                <thead><tr><?= $th('ten', 'Kênh', false) ?><th>Người quản lý</th><th>Tình trạng</th><?= $th('nay', 'Hôm nay', false) ?><?= $th('dang', 'Đăng gần nhất', false) ?><?= $th('v7', '7 ngày') ?><?= $th('v30', '30 ngày') ?><?= $th('fl', 'Theo dõi') ?><?= $th('xem', 'Lượt xem') ?><?= $th('don', 'Đơn') ?><?= $th('gmv', 'Doanh số') ?></tr></thead>
                <tbody>
                <?php if (!$list): ?><tr><td colspan="11" class="tta-empty"><?= $all ? 'Không có kênh nào khớp bộ lọc.' : 'Chưa có kênh nào. Thêm kênh ở khung bên dưới.' ?></td></tr><?php endif; ?>
                <?php foreach ($list as $c): ?>
                    <tr>
                        <td class="tta-name"><a class="kaf-ch" href="<?= e(url('kenh-aff', ['kenh' => $c['id']])) ?>"><?= $face($c) ?><span><b><?= e($title($c)) ?></b><small>@<?= e($c['username']) ?></small></span></a></td>
                        <td data-l="Người quản lý"><?php if ($canEdit): ?><?= str_replace('<form ', '<form class="kaf-ql" ', $form('sua', (int) $c['id'])) ?><input type="hidden" name="name" value="<?= e($c['name']) ?>"><input type="hidden" name="note" value="<?= e($c['note']) ?>"><input type="text" name="manager" value="<?= e($c['manager']) ?>" list="kaf-nv" maxlength="190" placeholder="Chọn người" aria-label="Người quản lý <?= e($title($c)) ?>" onchange="this.form.requestSubmit()"></form><?php else: ?><?= $c['manager'] !== '' ? e($c['manager']) : '<span class="muted">Chưa có</span>' ?><?php endif; ?></td>
                        <td data-l="Tình trạng"><?= $pill($c['status']) ?><?= $canEdit && (!$c['connected'] || $c['need_login']) ? $connect($c) : '' ?></td>
                        <td data-l="Hôm nay"><?= $todayCell($c) ?></td>
                        <td data-l="Đăng gần nhất"><?= $c['last_post'] ? '<b>' . e($ago($c['last_post'])) . '</b><small class="muted kaf-d">' . e(date('H:i d/m', $c['last_post'])) . '</small>' : '—' ?></td>
                        <td class="num" data-l="Video 7 ngày"><?= $n($c['v7']) ?></td>
                        <td class="num" data-l="Video 30 ngày"><?= $n($c['v30']) ?></td>
                        <td class="num" data-l="Theo dõi"><?= $n($c['followers']) ?><?php if ($c['follow_up']): ?><small><?= $c['follow_up'] > 0 ? '+' : '' ?><?= num($c['follow_up']) ?></small><?php endif; ?></td>
                        <td class="num" data-l="Lượt xem 30 ngày"><?= $n($c['views30']) ?></td>
                        <td class="num" data-l="Đơn 30 ngày"><?= num($c['orders30']) ?></td>
                        <td class="num" data-l="Doanh số 30 ngày"><?= $money($c['gmv30']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="tta-hint">Đăng đều: có video trong 2 ngày. Chậm: 3 đến 7 ngày. Ngưng: hơn 7 ngày. Lượt xem, đơn và doanh số tính trong 30 ngày. Đơn chỉ gồm đơn aff cho shop mình; đơn bán cho shop khác TikTok không trả về.</p>
    </section>
    <?php endif; ?>

    <?php if ($daily && !$ch): ?>
    <section class="panel tta-panel">
        <div class="tta-head"><h2><?= icon('calendar') ?> Số video đăng mỗi ngày <small>14 ngày gần nhất</small></h2></div>
        <div class="tta-wrap">
            <table class="tbl tta-tbl kaf-day">
                <thead><tr><th>Kênh</th><th>Hôm nay</th><?php foreach (array_slice($daily['days'], 1) as $d): ?><th class="num"><?= e(date('d/m', strtotime($d))) ?></th><?php endforeach; ?><th class="num">Tổng</th></tr></thead>
                <tbody>
                <?php if (!$list): ?><tr><td colspan="16" class="tta-empty">Không có kênh nào khớp bộ lọc.</td></tr><?php endif; ?>
                <?php $tot = []; foreach ($list as $c): $has = (int) $c['synced_at'] > 0; $x = $daily['n'][(int) $c['id']] ?? []; ?>
                    <tr>
                        <td class="tta-name"><a class="kaf-ch" href="<?= e(url('kenh-aff', ['kenh' => $c['id']])) ?>"><span><b><?= e($title($c)) ?></b><small><?= $c['manager'] !== '' ? e($c['manager']) : 'Chưa có người quản lý' ?></small></span></a></td>
                        <td data-l="Hôm nay"><?= $todayCell($c) ?></td>
                        <?php foreach (array_slice($daily['days'], 1) as $d): $v = $x[$d] ?? 0; $tot[$d] = ($tot[$d] ?? 0) + $v; $late = $has && strtotime($d) >= (int) $c['synced_at']; ?><td class="num" data-l="<?= e(date('d/m', strtotime($d))) ?>"><?= !$has || $late ? '<span class="muted">—</span>' : '<b class="' . ($v >= $set['target'] ? 'kaf-ok' : 'kaf-no') . '">' . num($v) . '</b>' ?></td><?php endforeach; ?>
                        <td class="num" data-l="Tổng 14 ngày"><?= $has ? num(array_sum($x)) : '—' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="tta-hint">Đỏ là ngày chưa đủ <?= num($set['target']) ?> video. Dấu gạch là kênh chưa kết nối nên chưa biết số.</p>
    </section>
    <?php if (Perm::isManager()): ?>
    <section class="panel tta-panel">
        <div class="tta-head"><h2><?= icon('bell') ?> Nhắc tự động mỗi ngày</h2></div>
        <?= str_replace('<form ', '<form class="tta-set" ', $form('dat-nhac')) ?>
            <label>Tình trạng<select name="on"><option value="1">Đang bật</option><option value="0"<?= $set['on'] ? '' : ' selected' ?>>Đang tắt</option></select></label>
            <label>Giờ nhắc<input type="time" name="time" min="06:00" max="22:59" required value="<?= e($set['time']) ?>"></label>
            <label>Số video mỗi kênh mỗi ngày<input type="number" name="target" min="1" max="50" required value="<?= (int) $set['target'] ?>"></label>
            <button class="btn-gold sm" type="submit">Lưu</button>
        </form>
        <p class="tta-hint">Tới giờ, CRM lấy số mới từ TikTok rồi nhắc người quản lý của kênh chưa đăng đủ, qua chuông CRM và điện thoại đã bật thông báo. Anh Hoàng nhận báo cáo chung.</p>
    </section>
    <?php endif; ?>
    <?php endif; ?>

    <?php if ($chart && ($ch || $tab === 'kenh') && array_sum($chart['n'])): ?>
    <section class="panel tta-panel">
        <div class="tta-head"><h2><?= icon('calendar') ?> Video đăng mỗi ngày <small>30 ngày gần nhất</small></h2></div>
        <?= ka_chart('kaf-ngay', ['type' => 'bar', 'data' => ['labels' => $chart['labels'], 'datasets' => [['label' => 'Video đăng', 'fmt' => 'num', 'data' => $chart['n'], 'backgroundColor' => KA_COLORS[0], 'borderRadius' => 4]]],
            'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['ticks' => ['autoSkip' => true]], 'y' => ['beginAtZero' => true, 'fmt' => 'num', 'ticks' => ['precision' => 0, 'maxTicksLimit' => 6]]]]], 200) ?>
    </section>
    <?php endif; ?>

    <?php if ($vids !== null && (!$ch || (int) $ch['synced_at'])): $pages = (int) ceil($vids['total'] / 30); ?>
    <section class="panel tta-panel">
        <div class="tta-head"><h2><?= icon('video') ?> Video đã đăng <small><?= num($vids['total']) ?> video</small></h2></div>
        <div class="tta-wrap">
            <table class="tbl tta-tbl">
                <thead><tr><th>Video</th><?php if (!$ch): ?><th>Kênh</th><?php endif; ?><?= $th('ngay', 'Ngày đăng', false) ?><?= $th('xem', 'Lượt xem') ?><?= $th('thich', 'Thích') ?><?= $th('bl', 'Bình luận') ?><?= $th('cs', 'Chia sẻ') ?><th class="num">Đơn</th><th class="num">Doanh số</th></tr></thead>
                <tbody>
                <?php if (!$vids['rows']): ?><tr><td colspan="9" class="tta-empty"><?= $on ? 'Không có video nào khớp bộ lọc.' : 'Kết nối kênh xong, video tự hiện ở đây.' ?></td></tr><?php endif; ?>
                <?php foreach ($vids['rows'] as $v): $u = str_starts_with($v['url'], 'https://') ? $v['url'] : 'https://www.tiktok.com/@' . $v['username'] . '/video/' . $v['id']; ?>
                    <tr>
                        <td class="tta-name"><a class="tta-clip" href="<?= e($u) ?>" target="_blank" rel="noopener"><?= e($v['title'] ?: 'Video không có mô tả') ?></a></td>
                        <?php if (!$ch): ?><td data-l="Kênh"><a class="gold" href="<?= e(url('kenh-aff', ['kenh' => $v['channel_id']])) ?>"><?= e($v['name'] ?: '@' . $v['username']) ?></a></td><?php endif; ?>
                        <td data-l="Ngày đăng"><?= e(date('H:i d/m/Y', (int) $v['created'])) ?></td>
                        <td class="num" data-l="Lượt xem"><b><?= num((int) $v['views']) ?></b></td>
                        <td class="num" data-l="Thích"><?= num((int) $v['likes']) ?></td>
                        <td class="num" data-l="Bình luận"><?= num((int) $v['comments']) ?></td>
                        <td class="num" data-l="Chia sẻ"><?= num((int) $v['shares']) ?></td>
                        <td class="num" data-l="Đơn"><?= num($v['orders']) ?></td>
                        <td class="num" data-l="Doanh số"><?= $money($v['gmv']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($pages > 1): ?><div class="tta-foot"><span class="muted">Trang <?= num($trang) ?> / <?= num($pages) ?></span><nav class="tta-presets"><?php if ($trang > 1): ?><a href="<?= e(url('kenh-aff', $keep + ['trang' => $trang - 1])) ?>">Trang trước</a><?php endif; ?><?php if ($trang < $pages): ?><a href="<?= e(url('kenh-aff', $keep + ['trang' => $trang + 1])) ?>">Trang sau</a><?php endif; ?></nav></div><?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($ch && !(int) $ch['synced_at']): ?>
    <section class="panel tta-panel">
        <div class="tta-head"><h2><?= icon('video') ?> Video đã ra đơn cho shop mình <small>kết nối kênh để thấy mọi video</small></h2></div>
        <div class="tta-wrap">
            <table class="tbl tta-tbl">
                <thead><tr><th>Video</th><th>Ngày đăng</th><th>Đơn gần nhất</th><th class="num">Đơn</th><th class="num">Doanh số</th></tr></thead>
                <tbody>
                <?php if (!$sold): ?><tr><td colspan="5" class="tta-empty">Chưa có video nào của kênh ra đơn cho shop mình.</td></tr><?php endif; ?>
                <?php foreach ($sold as $v): ?>
                    <tr>
                        <td class="tta-name"><a class="gold" href="https://www.tiktok.com/@<?= e($ch['username']) ?>/video/<?= e($v['id']) ?>" target="_blank" rel="noopener">Xem video trên TikTok</a></td>
                        <td data-l="Ngày đăng"><?= $v['created'] ? e(date('d/m/Y', $v['created'])) : '—' ?></td>
                        <td data-l="Đơn gần nhất"><?= e(date('H:i d/m/Y', (int) $v['last_at'])) ?></td>
                        <td class="num" data-l="Đơn"><?= num((int) $v['orders']) ?></td>
                        <td class="num" data-l="Doanh số"><?= $money((float) $v['gmv']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($canEdit && !$ch): ?>
    <section class="panel tta-panel" id="them-kenh">
        <div class="tta-head"><h2><?= icon('plus') ?> Thêm kênh</h2></div>
        <?= str_replace('<form ', '<form class="kaf-add" ', $form('them')) ?>
            <label for="kaf-ds">Mỗi dòng một kênh: tên kênh, link, người quản lý. Dán thẳng các ô từ Google Sheet được.</label>
            <textarea id="kaf-ds" name="ds" rows="4" required placeholder="Tên kênh | https://www.tiktok.com/@tenkenh | Người quản lý"></textarea>
            <button class="btn-gold sm" type="submit">Thêm vào danh sách</button>
        </form>
    </section>
    <?php endif; ?>

    <?php if (Perm::isAdmin() && !$ch): ?>
    <details class="panel tta-panel kaf-app" id="khoa-app"<?= $apps ? '' : ' open' ?>>
        <summary><h2><?= icon('link') ?> Khoá app TikTok để kết nối kênh <small><?= $apps ? num(count($apps)) . ' bộ khoá' : 'chưa có' ?></small></h2></summary>
        <ol class="tta-steps">
            <li>Vào <a class="gold" href="https://developers.tiktok.com/apps" target="_blank" rel="noopener">developers.tiktok.com</a>, đăng nhập, bấm <b>Connect an app</b> và tạo app tên KING ALAN CRM. Đây là app khác với app TikTok Shop đang dùng.</li>
            <li>Trong app, chuyển sang <b>Sandbox</b> và tạo một sandbox. Sandbox không cần chờ TikTok duyệt.</li>
            <li>Thêm sản phẩm <b>Login Kit</b>, chọn Web, dán Redirect URI: <code><?= e(AffChannels::redirectUrl()) ?></code></li>
            <li>Mục <b>Scopes</b>, thêm 4 quyền: <code><?= e(str_replace(',', ', ', AffChannels::SCOPES)) ?></code></li>
            <li>Mục <b>Sandbox settings, Target users</b>: bấm Add account và đăng nhập từng kênh. Mỗi sandbox nhận tối đa 10 kênh; kênh thứ 11 trở đi tạo thêm một sandbox.</li>
            <li>Chép <b>Client key</b> và <b>Client secret</b> của sandbox vào đây, rồi bấm Kết nối ở từng kênh.</li>
        </ol>
        <?php foreach ($apps as $a): ?>
            <div class="kaf-key"><b><?= e($a['label'] ?: 'Khoá ' . $a['id']) ?></b> <code><?= e(substr($a['client_key'], 0, 4)) ?>…</code> <span class="muted"><?= num((int) $a['n']) ?> kênh đang nối</span>
            <?= str_replace('<form ', '<form data-confirm="Xoá bộ khoá này?" ', $form('xoa-khoa', (int) $a['id'])) ?><button class="btn-ghost sm" type="submit">Xoá</button></form></div>
        <?php endforeach; ?>
        <?= str_replace('<form ', '<form class="tta-set kaf-edit" autocomplete="off" ', $form('khoa')) ?>
            <label>Tên gợi nhớ<input type="text" name="label" maxlength="80" value="Sandbox <?= count($apps) + 1 ?>"></label>
            <label>Client key<input type="text" name="client_key" required maxlength="100" autocomplete="off"></label>
            <label>Client secret<input type="password" name="client_secret" required maxlength="150" autocomplete="new-password"></label>
            <button class="btn-gold sm" type="submit">Lưu khoá</button>
        </form>
    </details>
    <?php endif; ?>
    <datalist id="kaf-nv"><?php foreach ($staff as $s): ?><option value="<?= e($s) ?>"></option><?php endforeach; ?></datalist>
</div>

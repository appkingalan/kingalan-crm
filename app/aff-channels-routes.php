<?php
declare(strict_types=1);

/**
 * Kênh aff của công ty (?p=kenh-aff). Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var string $method @var array $shared
 */
if ($page === 'kenh-aff-luu') {
    $back = safe_back($_POST['back'] ?? null, url('kenh-aff'));
    if ($method !== 'POST' || !csrf_valid()) {
        flash('kenh-aff', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect($back);
    }
    if (!Perm::grants('marketing')) {
        flash('kenh-aff', 'bad|Tài khoản chưa được cấp quyền phân hệ Marketing.');
        redirect($back);
    }
    $s = static fn (string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    $id = (int) $s('id');
    $ch = $id ? AffChannels::find($id) : null;
    $op = $s('op');
    try {
        if (in_array($op, ['sua', 'xoa', 'noi', 'ngat', 'tai', 'nhac'], true) && !$ch) {
            throw new AffChannelError('Kênh này không còn trong danh sách.');
        }
        if (in_array($op, ['khoa', 'xoa-khoa'], true) && !Perm::isAdmin()) {
            throw new AffChannelError('Chỉ quản trị mới sửa được khoá app TikTok.');
        }
        switch ($op) {
            case 'them':
                $r = AffChannels::addMany($s('ds'));
                if ($r['new']) {
                    Records::log('create', 'ka_aff_channels', 0, 'Thêm ' . $r['new'] . ' kênh aff');
                    AffChannels::profiles(time() + 30);
                }
                flash('kenh-aff', ($r['bad'] ? ($r['new'] ? 'warn|' : 'bad|') : 'ok|') . 'Đã thêm ' . $r['new'] . ' kênh.' . ($r['old'] ? ' ' . $r['old'] . ' kênh đã có sẵn.' : '')
                    . ($r['bad'] ? ' Không đọc được link ở dòng: ' . implode(' · ', array_slice($r['bad'], 0, 5)) : ''));
                break;
            case 'sua':
                AffChannels::edit($id, $s('name'), $s('manager'), $s('note'));
                Records::log('update', 'ka_aff_channels', $id, '@' . $ch['username'] . ' · người quản lý: ' . (trim($s('manager')) ?: '(trống)'));
                flash('kenh-aff', 'ok|Đã lưu @' . $ch['username'] . '.');
                break;
            case 'xoa':
                if (!Perm::isManager()) {
                    throw new AffChannelError('Chỉ quản lý mới xoá được kênh.');
                }
                AffChannels::delete($id);
                Records::log('delete', 'ka_aff_channels', $id, '@' . $ch['username']);
                flash('kenh-aff', 'ok|Đã xoá @' . $ch['username'] . ' khỏi danh sách.');
                $back = url('kenh-aff');
                break;
            case 'noi':
                $_SESSION['kenh_aff_auth'] = ['state' => bin2hex(random_bytes(16)), 'at' => time(), 'id' => $id, 'app' => (int) $s('app')];
                redirect(AffChannels::authUrl((int) $s('app'), $_SESSION['kenh_aff_auth']['state']));
            case 'ngat':
                AffChannels::disconnect($id);
                Records::log('Ngắt kết nối kênh aff', 'ka_aff_channels', $id, '@' . $ch['username']);
                flash('kenh-aff', 'ok|Đã ngắt kết nối @' . $ch['username'] . '. Số liệu cũ vẫn giữ.');
                break;
            case 'tai':
                set_time_limit(90);
                flash('kenh-aff', 'ok|Đã cập nhật @' . $ch['username'] . ': ' . num(AffChannels::sync($id, time() + 40)) . ' video.');
                break;
            case 'nhac':
                set_time_limit(90);
                $m = AffChannels::remind($id);
                Records::log('Nhắc đăng video', 'ka_aff_channels', $id, $m);
                flash('kenh-aff', 'ok|' . $m);
                break;
            case 'dat-nhac':
                if (!Perm::isManager()) {
                    throw new AffChannelError('Chỉ quản lý mới đổi được giờ nhắc.');
                }
                AffChannels::saveRemindSet($s('on') === '1', $s('time'), (int) $s('target'));
                Records::log('update', 'ka_aff_channels', 0, 'Nhắc đăng video: ' . ($s('on') === '1' ? $s('time') . ', ' . (int) $s('target') . ' video / ngày' : 'tắt'));
                flash('kenh-aff', 'ok|Đã lưu cài đặt nhắc.');
                break;
            case 'khoa':
                AffChannels::saveApp($s('label'), $s('client_key'), $s('client_secret'));
                Records::log('update', 'ka_aff_apps', 0, 'Lưu khoá TikTok for Developers: ' . mb_substr($s('label'), 0, 80));
                flash('kenh-aff', 'ok|Đã lưu khoá. Bấm Kết nối ở từng kênh để đăng nhập cấp quyền.');
                break;
            case 'xoa-khoa':
                AffChannels::deleteApp($id);
                Records::log('delete', 'ka_aff_apps', $id, 'Xoá khoá TikTok for Developers');
                flash('kenh-aff', 'ok|Đã xoá bộ khoá.');
                break;
        }
    } catch (Throwable $e) {
        flash('kenh-aff', 'bad|' . ($e instanceof AffChannelError ? $e->getMessage() : 'Lỗi: ' . $e->getMessage()));
    }
    redirect($back);
}

if ($page === 'kenh-aff') {
    if (!Perm::canPage('kenh-aff')) {
        deny($shared);
    }
    $g = static fn (string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    $tab = in_array($g('tab'), ['video', 'ngay'], true) ? $g('tab') : 'kenh';
    $day = static fn (string $d): int => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? (int) strtotime($d) : 0;
    $data = ['flash' => flash('kenh-aff'), 'error' => null, 'tab' => $tab, 'apps' => [], 'all' => [], 'list' => [], 'ch' => null, 'staff' => [], 'vids' => null, 'sold' => [], 'chart' => null, 'daily' => null, 'set' => null,
        'f' => ['q' => mb_substr($g('q'), 0, 80), 'ql' => $g('ql'), 'tt' => isset(AffChannels::STATUS[$g('tt')]) ? $g('tt') : '', 'tu' => $day($g('tu')) ? $g('tu') : '', 'den' => $day($g('den')) ? $g('den') : ''],
        'sort' => $g('xep'), 'dir' => $g('chieu') === 'tang' ? 'asc' : 'desc', 'trang' => max(1, (int) $g('trang')), 'canEdit' => Perm::grants('marketing')];
    try {
        $data['apps'] = AffChannels::apps();
        $data['all'] = AffChannels::all();
        $data['staff'] = AffChannels::staff();
        $f = $data['f'];
        $data['ch'] = array_column($data['all'], null, 'id')[(int) $g('kenh')] ?? null;
        $list = array_filter($data['all'], static fn (array $c) => ($f['ql'] === '' || $c['manager'] === $f['ql']) && ($f['tt'] === '' || $c['status'] === $f['tt'])
            && ($f['q'] === '' || mb_stripos($c['name'] . ' ' . $c['username'] . ' ' . $c['manager'], $f['q']) !== false));
        $col = AffChannels::SORTS[$data['sort']] ?? null;
        if ($col) {
            usort($list, static fn ($a, $b) => ($data['dir'] === 'asc' ? 1 : -1) * (is_string($a[$col]) ? strcoll(mb_strtolower($a[$col]), mb_strtolower($b[$col])) : $a[$col] <=> $b[$col]));
        }
        $data['list'] = $list;
        if ($data['ch'] || $tab === 'video') {
            $data['vids'] = AffChannels::videos(['kenh' => $data['ch']['id'] ?? 0, 'ql' => $f['ql'], 'q' => $f['q'], 'from' => $day($f['tu']), 'to' => $f['den'] !== '' ? $day($f['den']) + 86400 : 0], $data['sort'], $data['dir'], $data['trang']);
        }
        if ($data['ch'] && !(int) $data['ch']['synced_at']) {
            $data['sold'] = AffChannels::soldVideos($data['ch']['username']);
        }
        $data['set'] = AffChannels::remindSet();
        $data['daily'] = $tab === 'ngay' && !$data['ch'] ? AffChannels::daily(14) : null;
        $data['chart'] = AffChannels::perDay(30, (int) ($data['ch']['id'] ?? 0));
    } catch (Throwable $e) {
        error_log('kenh-aff: ' . $e->getMessage());
        $data['error'] = 'Chưa đọc được số liệu: ' . $e->getMessage();
    }
    echo view('layout', $shared + ['title' => 'Kênh aff của công ty', 'active' => 'kenh-aff', 'content' => view('aff-channels', $shared + $data), 'bodyClass' => 'is-module is-dash']);
    exit;
}

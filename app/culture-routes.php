<?php
declare(strict_types=1);

/**
 * Trang Văn hóa công ty (?p=van-hoa) và các thao tác van-hoa-*. Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var string $method @var array $shared @var array $user
 */
if (in_array($page, ['van-hoa-chuc', 'van-hoa-khen', 'van-hoa-tim', 'van-hoa-go', 'van-hoa-cua-toi', 'van-hoa-dan', 'van-hoa-luu', 'van-hoa-cai-dat'], true)) {
    $str = static fn (string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    $me = (string) $user['username'];
    $to = url('van-hoa');
    if ($method !== 'POST' || !csrf_valid()) {
        flash('van-hoa', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect($to);
    }
    if (in_array($page, ['van-hoa-dan', 'van-hoa-luu'], true)) {
        if (!Culture::canFill()) {
            deny($shared, 'Chỉ quản lý có quyền Nhân sự điền được hồ sơ nhân viên.');
        }
        $to = url('van-hoa', ['tab' => 'ho-so']);
    }
    if ($page === 'van-hoa-cai-dat' && !Perm::isAdmin()) {
        deny($shared, 'Chỉ quản trị sửa được giá trị cốt lõi và ngày của công ty.');
    }
    $done = static function (array $r): string {
        $msg = $r['saved'] ? 'Đã lưu ' . num($r['saved']) . ' thông tin của ' . num($r['people']) . ' người.' : 'Không có thông tin mới để lưu.';
        return ($r['errors'] ? 'bad|' : 'ok|') . $msg . ($r['errors'] ? ' Chưa lưu được: ' . implode('; ', array_slice($r['errors'], 0, 8)) . '.' : '');
    };
    try {
        switch ($page) {
            case 'van-hoa-chuc':
                Culture::wish((int) $str('emp'), $str('event'), $str('body'), $me);
                flash('van-hoa', 'ok|Đã gửi lời chúc.');
                $to .= '#dip';
                break;
            case 'van-hoa-khen':
                try {
                    Culture::praise((int) $str('emp'), $str('value'), $str('body'), $me);
                } catch (CultureError $ex) { // giữ lại nội dung đã viết
                    $_SESSION['culture_old'] = ['emp' => (int) $str('emp'), 'value' => $str('value'), 'body' => mb_substr($str('body'), 0, 600)];
                    $to .= '#ghi-nhan';
                    throw $ex;
                }
                flash('van-hoa', 'ok|Đã gửi lời khen tới đồng nghiệp.');
                $to .= '#ghi-nhan';
                break;
            case 'van-hoa-tim':
                Culture::like((int) $str('id'), $me);
                $to = safe_back($str('back'), $to) . '#p' . (int) $str('id');
                break;
            case 'van-hoa-go':
                Culture::remove((int) $str('id'), $me, Perm::isManager());
                flash('van-hoa', 'ok|Đã gỡ lời nhắn.');
                $to = safe_back($str('back'), $to);
                break;
            case 'van-hoa-cua-toi':
                flash('van-hoa', $done(Culture::fillMine($me, $_POST)));
                break;
            case 'van-hoa-dan':
                $text = $str('text');
                if (strlen($text) > 200000 || trim($text) === '') {
                    throw new CultureError('Dán danh sách nhân viên vào ô trước nhé.');
                }
                $_SESSION['culture_paste'] = $text; // xem trước, chưa lưu
                $to .= '#xem-truoc';
                break;
            case 'van-hoa-luu':
                if ($str('paste') === '1') {
                    $r = Culture::read((string) ($_SESSION['culture_paste'] ?? ''));
                    unset($_SESSION['culture_paste']);
                    flash('van-hoa', $done(Culture::fill($r['rows'], 'dán danh sách')));
                } elseif ($str('paste') === '0') {
                    unset($_SESSION['culture_paste']);
                } else {
                    flash('van-hoa', $done(Culture::fill(is_array($_POST['hs'] ?? null) ? $_POST['hs'] : [], 'điền hồ sơ')));
                }
                break;
            default:
                Culture::saveConf($_POST);
                flash('van-hoa', 'ok|Đã lưu cài đặt.');
        }
    } catch (CultureError $ex) {
        flash('van-hoa', 'bad|' . $ex->getMessage());
    } catch (Throwable $ex) {
        error_log($page . ': ' . $ex->getMessage());
        flash('van-hoa', 'bad|Chưa lưu được do lỗi hệ thống, thử lại sau ít phút.');
    }
    redirect($to);
}

if ($page === 'van-hoa') {
    $get = static fn (string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
    $fill = $get('tab') === 'ho-so';
    if ($fill && !Culture::canFill()) {
        deny($shared, 'Chỉ quản lý có quyền Nhân sự điền được hồ sơ nhân viên.');
    }
    $data = ['flash' => flash('van-hoa'), 'error' => null, 'me' => (string) $user['username']];
    try {
        Culture::db();
        $data['staff'] = Culture::staff();
        if ($fill) {
            $data['paste'] = isset($_SESSION['culture_paste']) ? Culture::read((string) $_SESSION['culture_paste']) : null;
        } else {
            $data['old'] = $_SESSION['culture_old'] ?? [];
            unset($_SESSION['culture_old']);
            $data['now'] = Culture::moments(0, Culture::BACK);
            usort($data['now'], static fn ($x, $y) => $y['in'] <=> $x['in']); // hôm nay trước, rồi hôm qua...
            $data['next'] = array_values(array_filter(Culture::moments(60), static fn ($m) => $m['in'] > 0));
            $data['wishes'] = Culture::wishes($data['now']);
            $data['holidays'] = Culture::holidays(90);
            $data['conf'] = Culture::conf();
            $data['f'] = ['gt' => in_array($get('gt'), $data['conf']['values'], true) ? $get('gt') : '', 'nv' => (int) $get('nv'), 'q' => mb_substr($get('q'), 0, 80)];
            $data['feed'] = Culture::feed($data['me'], $data['f']['gt'], $data['f']['nv'], $data['f']['q'], (int) $get('trang'));
            $data['stars'] = Culture::stars();
            $data['counts'] = Culture::valueCounts();
            $data['calendar'] = Culture::calendar();
            $data['mine'] = Culture::mine($data['me']);
        }
    } catch (Throwable $e) {
        error_log('van-hoa: ' . $e->getMessage());
        $data['error'] = 'Chưa đọc được dữ liệu, thử tải lại trang sau ít phút.';
    }
    echo view('layout', $shared + ['title' => $fill ? 'Điền hồ sơ nhân viên' : 'Văn hóa công ty', 'active' => 'van-hoa', 'content' => view($fill ? 'culture-staff' : 'culture', $shared + $data), 'bodyClass' => 'is-module is-dash']);
    exit;
}

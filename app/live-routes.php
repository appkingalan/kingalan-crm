<?php
declare(strict_types=1);

/**
 * Thao tác Phòng Live (app/LiveRoom.php). Nạp sau khi đã đăng nhập; có sẵn $page, $method.
 * phong-live-anh: ảnh người live · phong-live-api: số liệu phiên đang live (JSON) · phong-live-luu: mọi thao tác ghi (POST, op=...).
 * @var string $page @var string $method
 */
if (in_array($page, ['phong-live-anh', 'phong-live-api', 'phong-live-luu', 'phong-live-csv'], true)) {
    if (!Perm::canPage('phong-live')) {
        http_response_code(403);
        if ($page === 'phong-live-luu') {
            flash('live', 'bad|Tài khoản chưa được cấp quyền Phòng Live (mục Studio Live).');
            redirect(url());
        }
        exit;
    }
    if ($page === 'phong-live-anh') {
        $h = LiveRoom::host((int) ($_GET['id'] ?? 0));
        $f = (string) ($h['photo'] ?? '');
        $path = $f !== '' && preg_match('/^[\w.-]+$/', $f) ? LiveRoom::photoDir() . '/' . $f : '';
        if ($path === '' || !is_file($path)) {
            http_response_code(404);
            exit;
        }
        $info = @getimagesize($path);
        header('Content-Type: ' . (str_starts_with((string) ($info['mime'] ?? ''), 'image/') ? $info['mime'] : 'image/jpeg'));
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=604800');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
    if ($page === 'phong-live-csv') { // bảng tính lương / báo cáo phiên live (Excel mở được)
        if (!Perm::grants(($_GET['kieu'] ?? '') === 'ket-qua' ? 'live-ket-qua' : 'live-bao-cao')) {
            http_response_code(403);
            exit;
        }
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['from'] ?? '')) ? (string) $_GET['from'] : date('Y-m-01');
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['to'] ?? '')) ? (string) $_GET['to'] : date('Y-m-d');
        $me = LiveRoom::myHost();
        if (($_GET['kieu'] ?? '') === 'ket-qua') { // kết quả live từng bạn: từng phiên + tổng
            $who = Perm::seesLive() ? (preg_match('/^[hu][\w.@-]+$/', (string) ($_GET['ban'] ?? '')) ? (string) $_GET['ban'] : null) : ($me ? 'h' . $me['id'] : 'h0');
            $rep = LiveResults::report($from, $to, $who);
            Records::log('xuat', 'live_runs', 0, 'Xuất kết quả live từng bạn ' . $from . ' → ' . $to);
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="ket-qua-live-' . $from . '-' . $to . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Người live', 'Ngày', 'Bắt đầu', 'Kết thúc', 'Số giờ', 'Nguồn', 'Tài khoản TikTok', 'Tình trạng số', 'Đơn từ live', 'Doanh thu live', 'Người xem', 'Click sản phẩm', 'Chia theo giờ', 'Đơn cả shop trong giờ', 'DT cả shop trong giờ', 'Ghi chú']);
            $src = ['phong' => 'Phòng Live', 'tay' => 'Nhập tay', 'tiktok' => 'TikTok (đã gán)', 'nhat-ky' => 'Nhật ký'];
            $stt = ['ok' => 'Có số', 'dang' => 'Đang live', 'cho' => 'Chờ TikTok', 'khong' => 'Không khớp phiên TikTok', 'san' => 'Shopee không có số riêng'];
            foreach ($rep['people'] as $p) {
                foreach ($p['rows'] as $r) {
                    $v = $r['state'] === 'ok';
                    fputcsv($out, [csv_safe($p['name']), date('d/m/Y', $r['start']), $r['src'] === 'nhat-ky' ? '' : date('H:i', $r['start']), $r['end'] ? date('H:i', $r['end']) : '', round($r['sec'] / 3600, 2), $src[$r['src']],
                        csv_safe(implode(' ', array_keys($r['acc']))), $stt[$r['state']], $v ? round($r['orders'], 1) : '', $v ? round($r['rev']) : '', $v ? round($r['viewers']) : '', $v ? round($r['clicks']) : '', $r['split'] ? 'Có' : '',
                        $r['shop_orders'] ?? '', $r['shop_rev'] === null ? '' : round($r['shop_rev']), csv_safe($r['title'])]);
                }
            }
            fputcsv($out, []);
            fputcsv($out, ['TỔNG TỪNG BẠN', 'Số phiên', 'Phiên có số', 'Số giờ', 'Đơn từ live', 'Doanh thu live', 'Doanh thu / giờ', 'Người xem']);
            foreach ([...$rep['people'], ['name' => 'Tổng cộng', 'sum' => $rep['total']]] as $p) {
                $s = $p['sum'];
                fputcsv($out, [csv_safe($p['name']), $s['n'], $s['n_ok'], round($s['sec'] / 3600, 2), round($s['orders'], 1), round($s['rev']), round($s['per_hour']), round($s['viewers'])]);
            }
            fclose($out);
            exit;
        }
        $hid = Perm::seesLive() ? ((int) ($_GET['host'] ?? 0) ?: null) : ($me ? (int) $me['id'] : -1);
        $runs = array_reverse(LiveRoom::runs($from, $to, $hid));
        $hosts = LiveRoom::hosts();
        $fines = LiveRoom::fines($from, $to);
        Records::log('xuat', 'live_runs', 0, 'Xuất báo cáo phiên live ' . $from . ' → ' . $to);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="bao-cao-live-' . $from . '-' . $to . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Người live', 'Ngày', 'Bắt đầu', 'Kết thúc', 'Số giờ', 'Loại', 'Kênh', 'Đơn TikTok', 'DT TikTok', 'Đơn Shopee', 'DT Shopee', 'Đơn huỷ', 'DT huỷ', 'Lương/giờ', '% hoa hồng', 'DT tính hoa hồng', 'Tiền giờ live', 'Hoa hồng', 'Thu nhập phiên', 'Ghi chú']);
        foreach ($runs as $r) {
            $m = $r['m'];
            fputcsv($out, [csv_safe($hosts[(int) $r['host_id']]['name'] ?? '?'), date('d/m/Y', (int) $r['started_at']), date('H:i', (int) $r['started_at']), $r['ended_at'] ? date('H:i', (int) $r['ended_at']) : 'đang live',
                round($m['sec'] / 3600, 2), $r['kind'] === 'auto' ? 'Tự động' : 'Thủ công', $r['kind'] === 'auto' ? LiveRoom::channelName((string) $r['channel']) : '',
                $m['tt_orders'], round($m['tt_rev']), $m['sp_orders'], round($m['sp_rev']), $m['cancel_orders'], round($m['cancel_rev']),
                (int) $r['wage_hour'], (float) $r['commission_pct'], $m['comm_state'] === 'ok' ? round($m['comm_rev']) : ($m['comm_state'] === 'shopee' ? 'Shopee không tính' : ($m['comm_state'] === 'khong' ? 'Không khớp phiên TikTok' : 'Chờ TikTok')), $m['wage'], $m['commission'], $m['income'], csv_safe((string) $r['note'])]);
        }
        fputcsv($out, []);
        fputcsv($out, ['TỔNG THEO NGƯỜI LIVE', 'Số phiên', 'Số giờ', 'Đơn', 'Doanh thu', 'DT/giờ', 'Thu nhập', 'Tiền phạt', 'Thực nhận']);
        foreach (LiveRoom::byHost($runs) as $x) {
            $fn = $fines[$x['host_id']]['sum'] ?? 0;
            fputcsv($out, [csv_safe($hosts[$x['host_id']]['name'] ?? '?'), $x['n'], round($x['sec'] / 3600, 2), $x['orders'], round($x['rev']), round($x['per_hour']), round($x['income']), $fn, round($x['income'] - $fn)]);
        }
        fclose($out);
        exit;
    }
    if ($page === 'phong-live-api') { // phiên đang live + số đơn / doanh thu mới nhất (trang tự gọi 30 giây / lần)
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $all = Perm::seesLive();
        $me = LiveRoom::myHost();
        $out = [];
        foreach (LiveRoom::active() as $r) {
            $m = LiveRoom::metrics($r);
            $mine = $me && (int) $me['id'] === (int) $r['host_id'];
            $out[] = ['id' => (int) $r['id'], 'host_id' => (int) $r['host_id'], 'started_at' => (int) $r['started_at'],
                'orders' => $m['orders'], 'cancel_orders' => $m['cancel_orders'],
                'rev' => $all || $mine ? $m['rev'] : null, 'cancel_rev' => $all || $mine ? $m['cancel_rev'] : null, 'income' => $all || $mine ? $m['income'] : null];
        }
        echo json_encode(['now' => time(), 'runs' => $out, 'synced' => (int) Settings::get('tt_auto_at', '0')], JSON_UNESCAPED_UNICODE);
        try {
            LiveRoom::quickSync(); // đang live: kéo đơn mới của kênh 2 phút / lần
            AutoSync::afterResponse(); // đơn sàn cũ hơn 10 phút thì kéo về luôn để số phiên live mới nhất
        } catch (Throwable) {
        }
        exit;
    }

    $op = (string) ($_POST['op'] ?? '');
    $tab = ['assign' => 'ket-qua', 'targets' => 'ket-qua', 'goal' => 'ket-qua', 'comm-base' => 'bao-cao', 'start' => 'hoat-dong', 'stop' => 'hoat-dong', 'channel' => 'hoat-dong', 'watch' => 'hoat-dong', 'register' => 'lich', 'unregister' => 'lich', 'slots' => 'lich',
        'manual' => 'bao-cao', 'edit-run' => 'bao-cao', 'delete-run' => 'bao-cao', 'host' => 'nguoi-live', 'photo' => 'nguoi-live', 'kpi' => 'nguoi-live',
        'rule' => 'vi-pham', 'delete-rule' => 'vi-pham', 'violation' => 'vi-pham', 'delete-violation' => 'vi-pham'][$op] ?? 'hoat-dong';
    $back = safe_back($_POST['back'] ?? null, url('phong-live', ['tab' => $tab]));
    if ($method !== 'POST' || !csrf_valid()) {
        flash('live', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect($back);
    }
    if (!Perm::grants($need = Perm::tabSub('phong-live', $tab === 'hoat-dong' ? '' : $tab))) { // mỗi tab là một mục nhỏ trong phân quyền
        flash('live', 'bad|Tài khoản chưa được cấp mục "' . Perm::SUBS[$need][1] . '" (Studio Live KA).');
        redirect($back);
    }
    $id = (int) ($_POST['id'] ?? 0);
    try {
        switch ($op) {
            case 'start':
                LiveRoom::start((int) ($_POST['host_id'] ?? 0), (string) ($_POST['channel'] ?? LiveRoom::defaultChannel()));
                flash('live', 'ok|Đã bắt đầu phiên live. Đơn và doanh thu của kênh được tính tự động từ giờ này.');
                break;
            case 'stop':
                $m = LiveRoom::stop($id);
                flash('live', 'ok|Đã kết thúc phiên: ' . LiveRoom::dur($m['sec']) . ', ' . $m['orders'] . ' đơn. Đơn sàn đồng bộ chậm sẽ tự cộng thêm vào báo cáo.');
                break;
            case 'assign':
                $n = LiveResults::assign((array) ($_POST['live'] ?? []), (int) ($_POST['host_id'] ?? 0));
                flash('live', 'ok|' . (empty($_POST['host_id']) ? 'Đã bỏ gán ' : 'Đã gán ') . $n . ' phiên live.');
                break;
            case 'goal':
                LiveResults::saveGoal((string) ($_POST['target'] ?? ''), (string) ($_POST['pct'] ?? ''));
                flash('live', 'ok|Đã lưu target tháng và % thưởng.');
                break;
            case 'targets':
                $n = LiveResults::saveTargets((string) ($_POST['ym'] ?? ''), (array) ($_POST['target'] ?? []));
                flash('live', 'ok|' . ($n ? 'Đã lưu target tháng cho ' . $n . ' bạn.' : 'Target không có gì thay đổi.'));
                break;
            case 'comm-base':
                if (!Perm::managesLive()) {
                    throw new InvalidArgumentException('Chỉ quản lý đổi được cách tính hoa hồng.');
                }
                $cb = ($_POST['base'] ?? '') === 'shop' ? 'shop' : 'live';
                Settings::set('live_comm_base', $cb);
                Records::log('update', 'live_runs', 0, 'Hoa hồng live tính trên: ' . ($cb === 'live' ? 'doanh thu riêng của phiên live' : 'mọi đơn của shop trong giờ live'));
                flash('live', 'ok|Hoa hồng giờ tính trên ' . ($cb === 'live' ? 'doanh thu riêng của phiên live.' : 'mọi đơn của shop trong giờ live.'));
                break;
            case 'kpi':
                if (!Perm::managesLive()) {
                    throw new InvalidArgumentException('Chỉ quản lý đặt được mục tiêu.');
                }
                $v = max(0, (int) preg_replace('/\D/', '', (string) ($_POST['kpi'] ?? '0')));
                Settings::set('live_kpi_hour', (string) $v);
                Records::log('update', 'live_runs', 0, 'Mục tiêu doanh thu live: ' . $v . 'đ / giờ');
                flash('live', 'ok|' . ($v ? 'Đã đặt mục tiêu ' . number_format($v, 0, ',', '.') . 'đ doanh thu / giờ live.' : 'Đã tắt mục tiêu doanh thu / giờ.'));
                break;
            case 'channel':
                if (!Perm::managesLive()) {
                    throw new InvalidArgumentException('Chỉ quản lý đổi được kênh mặc định.');
                }
                $c = (string) ($_POST['channel'] ?? '');
                if (!isset(LiveRoom::channels()[$c])) {
                    throw new InvalidArgumentException('Kênh không hợp lệ.');
                }
                Settings::set('live_channel', $c);
                Records::log('update', 'live_runs', 0, 'Đổi kênh tính doanh thu live: ' . LiveRoom::channelName($c));
                flash('live', 'ok|Đã đổi kênh tính doanh thu: ' . LiveRoom::channelName($c) . '.');
                break;
            case 'watch':
                if (!Perm::managesLive()) {
                    throw new InvalidArgumentException('Chỉ quản lý cài được tài khoản xem live.');
                }
                $w = LiveRoom::parseWatch((string) ($_POST['accounts'] ?? ''));
                Settings::set('live_watch', $w ? json_encode($w) : null);
                Records::log('update', 'live_runs', 0, 'Cài tài khoản xem live: ' . ($w ? '@' . implode(', @', $w) : 'tự động'));
                flash('live', 'ok|' . ($w ? 'Đã lưu ' . count($w) . ' tài khoản xem live.' : 'Đã chuyển về tự động: lấy các tài khoản shop đã live 90 ngày qua.'));
                break;
            case 'register':
                $slot = (string) ($_POST['slot'] ?? '');
                if (($_POST['mode'] ?? '') === 'tuy-chon') {
                    [$a, $b] = LiveRoom::parseSlots(($_POST['from'] ?? '') . '-' . ($_POST['to'] ?? ''))[0];
                } elseif (preg_match('/^(\d+)-(\d+)$/', $slot, $m)) {
                    [$a, $b] = [(int) $m[1], (int) $m[2]];
                } else {
                    throw new InvalidArgumentException('Chọn khung giờ live.');
                }
                LiveRoom::register((int) ($_POST['host_id'] ?? 0), (string) ($_POST['date'] ?? ''), $a, $b);
                flash('live', 'ok|Đã đăng ký ca ' . LiveRoom::slotLabel($a, $b) . ' ngày ' . date('d/m', strtotime((string) $_POST['date'])) . '.');
                break;
            case 'unregister':
                LiveRoom::unregister($id);
                flash('live', 'ok|Đã huỷ ca live.');
                break;
            case 'slots':
                if (!Perm::managesLive()) {
                    throw new InvalidArgumentException('Chỉ quản lý cài được khung giờ.');
                }
                $s = LiveRoom::parseSlots((string) ($_POST['slots'] ?? ''));
                Settings::set('live_slots', json_encode($s));
                Records::log('update', 'live_shifts', 0, 'Cài khung giờ live: ' . implode(', ', array_map(static fn ($x) => LiveRoom::slotLabel($x[0], $x[1]), $s)));
                flash('live', 'ok|Đã lưu ' . count($s) . ' khung giờ live.');
                break;
            case 'manual':
                LiveRoom::saveManual($_POST, $id);
                flash('live', 'ok|Đã lưu báo cáo phiên live thủ công.');
                break;
            case 'edit-run':
                LiveRoom::editAuto($id, $_POST);
                flash('live', 'ok|Đã sửa phiên live.');
                break;
            case 'delete-run':
                LiveRoom::deleteRun($id);
                flash('live', 'ok|Đã xoá phiên live (dữ liệu vẫn được lưu lại trong hệ thống).');
                break;
            case 'host':
                if (!Perm::managesLive()) {
                    throw new InvalidArgumentException('Chỉ quản lý thêm / sửa được người live.');
                }
                $hid = LiveRoom::saveHost($_POST, $id);
                if (!empty($_FILES['photo']['name'])) {
                    LiveRoom::savePhoto($hid, $_FILES['photo']);
                }
                flash('live', 'ok|Đã lưu người live.');
                break;
            case 'photo':
                if (!LiveRoom::canAct($id)) {
                    throw new InvalidArgumentException('Bạn chỉ đổi được ảnh của chính mình.');
                }
                LiveRoom::savePhoto($id, $_FILES['photo'] ?? []);
                flash('live', 'ok|Đã đổi ảnh.');
                break;
            case 'rule':
                LiveRoom::saveRule($_POST, $id);
                flash('live', 'ok|Đã lưu quy định.');
                break;
            case 'delete-rule':
                LiveRoom::deleteRule($id);
                flash('live', 'ok|Đã xoá quy định.');
                break;
            case 'violation':
                LiveRoom::addViolation($_POST);
                flash('live', 'ok|Đã ghi vi phạm và báo cho người live.');
                break;
            case 'delete-violation':
                LiveRoom::deleteViolation($id);
                flash('live', 'ok|Đã xoá vi phạm.');
                break;
            default:
                throw new InvalidArgumentException('Thao tác không hợp lệ.');
        }
    } catch (InvalidArgumentException | RuntimeException $e) {
        flash('live', 'bad|' . $e->getMessage());
    }
    redirect($back);
}

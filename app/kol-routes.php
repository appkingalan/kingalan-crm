<?php
declare(strict_types=1);

/**
 * Thao tác của mục KOL/KOC (TikTok Shop Affiliate): ảnh đại diện creator, gửi tin nhắn, đánh dấu đã đọc,
 * tải lại hội thoại, duyệt / từ chối mẫu thử. Nạp sau khi đã đăng nhập; có sẵn $page, $method.
 * @var string $page @var string $method
 */
if (in_array($page, ['kol-anh', 'kol-gui', 'kol-doc', 'kol-tai', 'kol-mau', 'kol-mau-tin', 'kol-moi', 'kol-nhan'], true)) {
    if (!Perm::canPage('kol-koc')) {
        http_response_code(403);
        flash('kol', 'bad|Tài khoản chưa được cấp quyền phân hệ Marketing / KOL.');
        redirect(url());
    }
    if ($page === 'kol-anh') { // ảnh đại diện creator đã tải về máy chủ
        $p = TikTokCreators::profiles([(string) ($_GET['u'] ?? '')]);
        $p = $p ? reset($p) : null;
        $path = $p && str_starts_with((string) $p['avatar_file'], 'creators/') ? Records::uploadDir() . '/' . $p['avatar_file'] : '';
        if ($path === '' || !is_file($path) || !str_starts_with((string) realpath($path), (string) realpath(Records::uploadDir()))) {
            http_response_code(404);
            exit;
        }
        $info = @getimagesize($path);
        header('Content-Type: ' . (is_array($info) && str_starts_with((string) ($info['mime'] ?? ''), 'image/') ? $info['mime'] : 'image/jpeg'));
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=604800');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
    if ($page === 'kol-mau-tin') { // quản lý sửa mẫu tin tự gửi khi duyệt mẫu (để trống = tắt)
        $back = safe_back($_POST['back'] ?? null, url('kol-koc', ['tab' => 'mau']));
        if ($method !== 'POST' || !csrf_valid() || !Perm::isManager()) {
            flash('kol', 'bad|Chỉ quản lý mới sửa được mẫu tin nhắn.');
            redirect($back);
        }
        $t = trim(str_replace("\r\n", "\n", (string) ($_POST['text'] ?? '')));
        Settings::set('kol_mau_tin', mb_substr($t, 0, 2000));
        Records::log('update', 'tiktok_mau_thu', 0, 'Sửa tin nhắn tự gửi khi duyệt mẫu: ' . ($t === '' ? '(tắt)' : mb_substr($t, 0, 200)));
        flash('kol', 'ok|' . ($t === '' ? 'Đã tắt tin nhắn tự động khi duyệt mẫu.' : 'Đã lưu mẫu tin nhắn tự gửi khi duyệt mẫu.'));
        redirect($back);
    }
    if ($page === 'kol-nhan') { // mở (hoặc tạo) hội thoại TikTok với creator rồi chuyển sang hộp thư để nhắn
        $u = mb_strtolower(ltrim(trim((string) ($_POST['nhan'] ?? '')), '@'));
        $back = safe_back($_POST['back'] ?? null, url('kol-koc', ['tab' => 'tim']));
        if ($method !== 'POST' || !csrf_valid() || $u === '') {
            flash('kol', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
            redirect($back);
        }
        try {
            $shopId = (string) ($_POST['shop'] ?? '');
            if (!TikTokShop::shop($shopId)) {
                throw new TikTokShopError('Không tìm thấy shop TikTok.');
            }
            $cid = TikTokCreators::openConversation($shopId, $u);
            redirect(url('kol-koc', ['tab' => 'tin-nhan', 'c' => $cid]));
        } catch (TikTokShopError $e) {
            flash('kol', 'bad|Chưa mở được hội thoại với @' . $u . ': ' . TikTokAffiliate::friendly($e->getMessage(), 'inbox'));
        }
        redirect($back);
    }
    if ($page === 'kol-moi') { // mời creator làm affiliate (kế hoạch hợp tác riêng trên TikTok Shop)
        $back = safe_back($_POST['back'] ?? null, url('kol-koc', ['tab' => 'tim']));
        if ($method !== 'POST' || !csrf_valid()) {
            flash('kol', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
            redirect($back);
        }
        try {
            $shopId = (string) ($_POST['shop'] ?? '');
            if (!TikTokShop::shop($shopId)) {
                throw new TikTokShopError('Không tìm thấy shop TikTok.');
            }
            $r = KocFinder::invite($shopId, (array) ($_POST['u'] ?? []), (array) ($_POST['sp'] ?? []), (float) str_replace(',', '.', (string) ($_POST['hh'] ?? '')),
                (int) ($_POST['ngay'] ?? 30), (string) ($_POST['tin'] ?? ''), (string) ($_POST['sdt'] ?? ''), (string) ($_POST['email'] ?? ''),
                !empty($_POST['mau']), !empty($_POST['mau_tu_duyet']));
            Records::log('create', 'tiktok_moi_koc', 0, 'Mời ' . count($r['sent']) . ' creator làm affiliate (' . (string) ($_POST['hh'] ?? '') . '% HH): @' . mb_substr(implode(', @', $r['sent']), 0, 400));
            flash('kol', ($r['skipped'] ? 'warn|' : 'ok|') . 'Đã gửi lời mời hợp tác cho ' . num(count($r['sent'])) . ' creator trên TikTok Shop.'
                . ($r['skipped'] ? ' Chưa mời được @' . implode(', @', $r['skipped']) . ' (không tìm thấy mã creator).' : '')
                . ' Creator nhận lời mời trong hộp thư TikTok; ai đồng ý sẽ hiện ở tab Creator khi có đơn.');
        } catch (TikTokShopError $e) {
            flash('kol', 'bad|' . KocFinder::friendly($e->getMessage()));
        }
        redirect($back);
    }
    $conv = (string) ($_POST['conv'] ?? '');
    $back = url('kol-koc', array_filter(['tab' => 'tin-nhan', 'c' => $conv]));
    if ($method !== 'POST' || !csrf_valid()) {
        flash('kol', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
        redirect($back);
    }
    $shopId = (string) ($_POST['shop'] ?? '');
    try {
        if (!TikTokShop::shop($shopId)) {
            throw new TikTokShopError('Không tìm thấy shop TikTok.');
        }
        switch ($page) {
            case 'kol-gui':
                $c = TikTokCreators::conversation($conv) ?? throw new TikTokShopError('Không tìm thấy hội thoại.');
                TikTokCreators::send($shopId, $conv, (string) ($_POST['text'] ?? ''));
                Records::log('create', 'tiktok_tin_nhan', 0, 'Gửi tin nhắn TikTok cho @' . $c['username'] . ': ' . mb_substr(trim((string) $_POST['text']), 0, 200));
                flash('kol', 'ok|Đã gửi tin nhắn cho @' . $c['username'] . '.');
                break;
            case 'kol-doc':
                TikTokCreators::markRead($shopId, $conv);
                flash('kol', 'ok|Đã đánh dấu đã đọc trên TikTok.');
                break;
            case 'kol-tai':
                $n = TikTokCreators::fetchMessages(TikTokShop::freshShop($shopId), $conv, 5);
                flash('kol', 'ok|Đã tải ' . num($n) . ' tin nhắn mới nhất từ TikTok.');
                break;
            case 'kol-mau':
                $id = (string) ($_POST['id'] ?? '');
                $ok = ($_POST['kq'] ?? '') === 'duyet';
                TikTokCreators::review($shopId, $id, $ok, (string) ($_POST['ly_do'] ?? ''));
                Records::log('update', 'tiktok_mau_thu', 0, ($ok ? 'Duyệt' : 'Từ chối') . ' yêu cầu mẫu thử ' . $id . (!$ok ? ' (' . (TikTokCreators::REJECT_REASONS[$_POST['ly_do']] ?? '') . ')' : ''));
                $msg = $ok ? 'Đã duyệt mẫu thử, nhớ gửi hàng mẫu trên Seller Center.' : 'Đã từ chối yêu cầu mẫu thử.';
                if ($ok) { // duyệt xong: tự nhắn cảm ơn + xin Zalo creator
                    try {
                        $who = TikTokCreators::sendThanks($shopId, $id);
                        if ($who !== '') {
                            Records::log('create', 'tiktok_tin_nhan', 0, 'Tự gửi tin cảm ơn (duyệt mẫu) cho @' . $who);
                            $msg .= ' Đã tự nhắn tin cảm ơn cho @' . $who . '.';
                        }
                    } catch (Throwable $e) {
                        error_log('KOL thanks ' . $id . ': ' . $e->getMessage());
                        try { Settings::set('kol_thanks_err', date('d/m H:i') . ' ' . mb_substr($e->getMessage(), 0, 300)); } catch (Throwable) {}
                        $msg .= ' Chưa gửi được tin cảm ơn: ' . ($e instanceof TikTokShopError ? TikTokAffiliate::friendly($e->getMessage(), 'inbox') : 'lỗi hệ thống') . '.';
                    }
                }
                flash('kol', ($ok && str_contains($msg, 'Chưa gửi được') ? 'warn|' : 'ok|') . $msg);
                $back = safe_back($_POST['back'] ?? null, url('kol-koc', ['tab' => 'mau']));
                break;
        }
    } catch (TikTokShopError $e) {
        if ($page === 'kol-mau' && (str_contains($e->getMessage(), '16022020') || stripos($e->getMessage(), 'agency') !== false)) {
            TikTokCreators::markAgency($shopId, (string) ($_POST['id'] ?? '')); // yêu cầu do agency gửi: shop không duyệt qua API được
        }
        if ($page === 'kol-mau' && TikTokAffiliate::stateConflict($e->getMessage())) {
            TikTokAffiliate::markNotPending($shopId, (string) ($_POST['id'] ?? ''));
            Records::log('update', 'tiktok_mau_thu', 0, 'Yêu cầu mẫu thử ' . ($_POST['id'] ?? '') . ' không còn chờ duyệt trên TikTok (98001004)');
        }
        flash('kol', 'bad|' . TikTokAffiliate::friendly($e->getMessage(), $page === 'kol-mau' ? 'samples' : 'inbox'));
        if ($page === 'kol-mau') {
            $back = safe_back($_POST['back'] ?? null, url('kol-koc', ['tab' => 'mau']));
        }
    }
    redirect($back);
}

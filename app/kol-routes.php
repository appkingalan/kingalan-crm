<?php
declare(strict_types=1);

/**
 * Thao tác của mục KOL/KOC (TikTok Shop Affiliate): ảnh đại diện creator, gửi tin nhắn, đánh dấu đã đọc,
 * tải lại hội thoại, duyệt / từ chối mẫu thử. Nạp sau khi đã đăng nhập; có sẵn $page, $method.
 * @var string $page @var string $method
 */
if (in_array($page, ['kol-anh', 'kol-gui', 'kol-doc', 'kol-tai', 'kol-mau'], true)) {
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
                flash('kol', 'ok|' . ($ok ? 'Đã duyệt mẫu thử, nhớ gửi hàng mẫu trên Seller Center.' : 'Đã từ chối yêu cầu mẫu thử.'));
                $back = safe_back($_POST['back'] ?? null, url('kol-koc', ['tab' => 'mau']));
                break;
        }
    } catch (TikTokShopError $e) {
        if ($page === 'kol-mau' && (str_contains($e->getMessage(), '16022020') || stripos($e->getMessage(), 'agency') !== false)) {
            TikTokCreators::markAgency($shopId, (string) ($_POST['id'] ?? '')); // yêu cầu do agency gửi: shop không duyệt qua API được
        }
        flash('kol', 'bad|' . TikTokAffiliate::friendly($e->getMessage(), $page === 'kol-mau' ? 'samples' : 'inbox'));
        if ($page === 'kol-mau') {
            $back = safe_back($_POST['back'] ?? null, url('kol-koc', ['tab' => 'mau']));
        }
    }
    redirect($back);
}

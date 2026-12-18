<?php
declare(strict_types=1);

/**
 * Thao tác Bộ não nội dung (app/ContentEngine.php). Nạp sau khi đã đăng nhập; có sẵn $page, $method.
 * may-noi-dung-luu: mọi thao tác ghi (POST, op=...).
 * @var string $page @var string $method
 */
if ($page === 'may-noi-dung-luu') {
    $tab = preg_replace('/[^a-z-]/', '', (string) ($_POST['tab'] ?? 'lenh')) ?: 'lenh';
    $back = url('may-noi-dung', ['tab' => $tab] + (!empty($_POST['camp']) ? ['camp' => (int) $_POST['camp']] : []));
    if (!Perm::canPage('may-noi-dung')) {
        flash('ce', 'bad|Tài khoản chưa được cấp quyền phân hệ Marketing.');
        redirect(url());
    }
    if ($method !== 'POST' || !csrf_valid()) {
        flash('ce', 'bad|Phiên làm việc hết hạn, thử lại.');
        redirect($back);
    }
    $op = (string) ($_POST['op'] ?? '');
    $mgrOnly = ['cai-dat', 'lenh-xoa'];
    if (in_array($op, $mgrOnly, true) && !Perm::isManager()) {
        flash('ce', 'bad|Chỉ quản lý được đổi cài đặt.');
        redirect($back);
    }
    try {
        switch ($op) {
            case 'lenh':
                if (!Ai::ready()) {
                    throw new InvalidArgumentException('Chưa có khoá AI (ANTHROPIC_API_KEY) nên bộ não chưa chạy được.');
                }
                $id = ContentEngine::start($_POST);
                redirect_then(url('may-noi-dung', ['tab' => 'lenh', 'cho' => $id]), static fn () => ContentEngine::run($id));
                // no break (redirect_then thoát)
            case 'chay-lai':
                $id = (int) ($_POST['id'] ?? 0);
                $c = ContentEngine::campaign($id);
                if (!$c || $c['status'] === 'Xong') {
                    throw new InvalidArgumentException('Lệnh này đã xong hoặc không còn.');
                }
                ContentEngine::db()->prepare("UPDATE ce_campaigns SET status = 'Đang tạo', error = NULL WHERE id = ?")->execute([$id]);
                redirect_then(url('may-noi-dung', ['tab' => 'lenh', 'cho' => $id]), static fn () => ContentEngine::run($id));
                // no break
            case 'bai-luu':
                ContentEngine::savePost((int) $_POST['id'], $_POST);
                flash('ce', 'ok|Đã lưu bài.');
                break;
            case 'bai-duyet':
            case 'bai-bo':
            case 'bai-cho':
                ContentEngine::setStatus((int) $_POST['id'], ['bai-duyet' => 'Đã duyệt', 'bai-bo' => 'Bỏ', 'bai-cho' => 'Chờ duyệt'][$op]);
                flash('ce', 'ok|' . ($op === 'bai-duyet' ? 'Đã duyệt: bài sẽ tự đăng đúng giờ.' : 'Đã cập nhật.'));
                break;
            case 'duyet-het':
                $n = 0;
                $skip = 0;
                foreach (ContentEngine::posts(['status' => 'Chờ duyệt', 'campaign' => (int) ($_POST['camp'] ?? 0)]) as $p) {
                    if ($p['page_id'] === '') {
                        $skip++;
                        continue;
                    }
                    ContentEngine::setStatus((int) $p['id'], 'Đã duyệt');
                    $n++;
                }
                flash('ce', 'ok|Đã duyệt ' . $n . ' bài.' . ($skip ? " $skip bài chưa chọn fanpage nên chưa duyệt." : ''));
                break;
            case 'bai-trang': // chọn fanpage cho mọi bài chưa có
                $pg = (string) ($_POST['page_id'] ?? '');
                if (!Facebook::page($pg)) {
                    throw new InvalidArgumentException('Chọn fanpage đã kết nối.');
                }
                $st = ContentEngine::db()->prepare("UPDATE ce_posts SET page_id = ? WHERE page_id = '' AND status <> 'Đã đăng'" . (!empty($_POST['camp']) ? ' AND campaign_id = ?' : ''));
                $st->execute(!empty($_POST['camp']) ? [$pg, (int) $_POST['camp']] : [$pg]);
                flash('ce', 'ok|Đã gán fanpage cho ' . $st->rowCount() . ' bài.');
                break;
            case 'bai-tep':
                if (empty($_FILES['file']['tmp_name']) || (int) ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
                    throw new InvalidArgumentException('Chưa chọn tệp, hoặc tệp lớn hơn giới hạn tải lên của máy chủ.');
                }
                ContentEngine::attach((int) $_POST['id'], $_FILES['file']);
                flash('ce', 'ok|Đã tải tệp lên bài.');
                break;
            case 'bai-dang-ngay':
                $p = ContentEngine::post((int) $_POST['id']);
                if (!$p || $p['status'] === 'Bỏ') {
                    throw new InvalidArgumentException('Bài không còn.');
                }
                $r = ContentEngine::publish((int) $_POST['id']);
                flash('ce', $r['ok'] ? 'ok|Đã đăng lên Fanpage.' : 'bad|' . $r['error']);
                break;
            case 'bl-gui':
                $r = ContentEngine::reply((string) $_POST['id'], (string) ($_POST['reply'] ?? ''));
                flash('ce', $r['ok'] ? 'ok|Đã trả lời bình luận.' : 'bad|' . $r['error']);
                break;
            case 'bl-bo':
                ContentEngine::skipComment((string) $_POST['id']);
                break;
            case 'bl-dong-bo':
                $out = ContentEngine::syncComments(time() + 40);
                flash('ce', 'ok|' . ($out ? implode(' · ', $out) : 'Chưa có bình luận mới.'));
                break;
            case 'nhom-luu':
                ContentEngine::saveGroup($_POST, (int) ($_POST['id'] ?? 0) ?: null);
                flash('ce', 'ok|Đã lưu nhóm.');
                break;
            case 'nhom-xoa':
                ContentEngine::deleteGroup((int) $_POST['id']);
                flash('ce', 'ok|Đã xoá nhóm.');
                break;
            case 'nhom-bai':
                ContentEngine::markGroupPost((int) $_POST['id'], (string) ($_POST['status'] ?? ''), (string) ($_POST['link'] ?? ''));
                flash('ce', 'ok|Đã cập nhật bài hội nhóm.');
                break;
            case 'cai-dat':
                foreach (['tu_duyet', 'tu_tra_loi', 'hang_tuan'] as $k) {
                    Settings::set('ce_' . $k, !empty($_POST[$k]) ? '1' : '0');
                }
                $pg = (string) ($_POST['page_id'] ?? '');
                Settings::set('ce_page', $pg !== '' && Facebook::page($pg) ? $pg : null);
                Settings::set('ce_product', (string) (int) ($_POST['product_id'] ?? 0));
                Settings::set('ce_brief_tuan', trim((string) ($_POST['brief_tuan'] ?? '')) ?: null);
                Records::log('sua', 'ce_settings', 0, 'Đổi cài đặt Bộ não nội dung');
                flash('ce', 'ok|Đã lưu cài đặt.');
                break;
            default:
                throw new InvalidArgumentException('Thao tác không hợp lệ.');
        }
    } catch (InvalidArgumentException | FacebookError $e) {
        flash('ce', 'bad|' . $e->getMessage());
    }
    redirect($back);
}

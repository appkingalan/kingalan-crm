<?php
declare(strict_types=1);

/**
 * KA Video Editor (app/VideoStore.php). Nạp sau khi đã đăng nhập; có sẵn $page, $method.
 * vx-api: JSON (GET op=list|get|media; POST + CSRF op=save|delete|media-del)
 * vx-up:  POST + CSRF, thân = nội dung thô một phần tệp; tham số qua query (id, offset, size, name, type, mime, duration, w, h, logo, src)
 * vx-file: phát tệp (Range).
 * @var string $page @var string $method
 */
if (in_array($page, ['vx-api', 'vx-up', 'vx-file'], true)) {
    if (!Perm::canPage('dung-video')) {
        http_response_code(403);
        if ($page === 'vx-file') {
            exit;
        }
        json_out(['ok' => false, 'error' => 'Bạn chưa có quyền dùng trình dựng video.'], 403);
    }
    $me = (string) (Perm::me()['username'] ?? '');
    try {
        if ($page === 'vx-file') {
            session_write_close(); // không khoá phiên khi đang phát video
            VideoStore::stream((string) ($_GET['id'] ?? ''));
            exit;
        }
        if ($method === 'POST' && !csrf_valid()) {
            json_out(['ok' => false, 'error' => 'Phiên làm việc đã hết hạn, tải lại trang.'], 419);
        }
        session_write_close();
        if ($page === 'vx-up') {
            if ($method !== 'POST') {
                json_out(['ok' => false, 'error' => 'Sai phương thức.'], 405);
            }
            $bytes = (string) file_get_contents('php://input');
            $r = VideoStore::receive($_GET, (int) ($_GET['offset'] ?? 0), $bytes, $me);
            json_out(['ok' => true] + $r);
        }
        $op = (string) ($_GET['op'] ?? $_POST['op'] ?? '');
        if ($method === 'GET') {
            if ($op === 'list') {
                json_out(['ok' => true, 'projects' => VideoStore::projects(), 'usage' => VideoStore::usage()]);
            }
            if ($op === 'get') {
                $p = VideoStore::project((string) ($_GET['id'] ?? ''));
                $p ? json_out(['ok' => true] + $p) : json_out(['ok' => false, 'error' => 'Không tìm thấy dự án.'], 404);
            }
            if ($op === 'media') {
                json_out(['ok' => true, 'media' => VideoStore::mediaInfo(explode(',', (string) ($_GET['ids'] ?? '')))]);
            }
            json_out(['ok' => false, 'error' => 'Thao tác không hợp lệ.'], 400);
        }
        $body = json_decode((string) file_get_contents('php://input'), true);
        $body = is_array($body) ? $body : $_POST;
        $op = (string) ($body['op'] ?? $op);
        if ($op === 'save') {
            json_out(VideoStore::save((array) ($body['project'] ?? []), (int) ($body['rev'] ?? 0), !empty($body['force']), $me));
        }
        if ($op === 'delete') {
            VideoStore::deleteProject((string) ($body['id'] ?? ''));
            json_out(['ok' => true]);
        }
        if ($op === 'media-del') {
            json_out(['ok' => true, 'deleted' => VideoStore::deleteMedia((string) ($body['id'] ?? ''))]);
        }
        json_out(['ok' => false, 'error' => 'Thao tác không hợp lệ.'], 400);
    } catch (InvalidArgumentException | RuntimeException $e) {
        json_out(['ok' => false, 'error' => $e->getMessage()], 400);
    } catch (Throwable $e) {
        error_log('vx: ' . $e->getMessage());
        json_out(['ok' => false, 'error' => 'Lỗi máy chủ, thử lại sau.'], 500);
    }
}

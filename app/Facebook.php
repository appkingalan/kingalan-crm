<?php
declare(strict_types=1);

final class FacebookError extends RuntimeException
{
}

/**
 * Kết nối Fanpage Facebook (Meta Graph API) để đọc / trả lời tin nhắn Messenger trong CRM.
 * - .env: FB_APP_ID, FB_APP_SECRET (app trên developers.facebook.com), FB_CONFIG_ID (app loại Doanh nghiệp: ID cấu hình
 *   Đăng nhập bằng Facebook cho doanh nghiệp), tuỳ chọn FB_GRAPH_VERSION (mặc định v26.0).
 * - Đăng nhập Facebook (OAuth) => token người dùng dài hạn => /me/accounts lấy token từng trang (không hết hạn).
 * - Redirect: https://app.kingalan.com.vn/facebook-callback.php
 * Quyền xin: pages_show_list, pages_messaging, pages_manage_metadata, pages_read_engagement, business_management,
 * + đăng bài / trả lời bình luận (Bộ não nội dung, app/ContentEngine.php): pages_manage_posts, pages_manage_engagement, pages_read_user_content.
 */
final class Facebook
{
    public const SCOPES = ['pages_show_list', 'pages_messaging', 'pages_manage_metadata', 'pages_read_engagement', 'business_management',
        'pages_manage_posts', 'pages_manage_engagement', 'pages_read_user_content'];

    private static bool $ready = false;

    public static function configured(): bool
    {
        return self::appId() !== '' && self::secret() !== '';
    }

    private static function appId(): string
    {
        return trim((string) env('FB_APP_ID', ''));
    }

    private static function secret(): string
    {
        return trim((string) env('FB_APP_SECRET', ''));
    }

    public static function version(): string
    {
        $v = (string) env('FB_GRAPH_VERSION', 'v26.0');
        return preg_match('/^v\d+\.\d+$/', $v) ? $v : 'v26.0';
    }

    private static function graphHost(): string
    {
        return rtrim((string) env('FB_GRAPH_HOST', 'https://graph.facebook.com'), '/');
    }

    public static function redirectUrl(): string
    {
        return rtrim((string) env('APP_URL', 'https://app.kingalan.com.vn'), '/') . '/facebook-callback.php';
    }

    public static function authUrl(string $state): string
    {
        // App loại Doanh nghiệp dùng "Đăng nhập bằng Facebook cho doanh nghiệp": quyền nằm trong cấu hình (FB_CONFIG_ID)
        $config = trim((string) env('FB_CONFIG_ID', ''));
        $q = ['client_id' => self::appId(), 'redirect_uri' => self::redirectUrl(), 'state' => $state, 'response_type' => 'code']
            + ($config !== '' ? ['config_id' => $config, 'override_default_response_type' => 'true'] : ['scope' => implode(',', self::SCOPES), 'auth_type' => 'rerequest']);
        return rtrim((string) env('FB_DIALOG_HOST', 'https://www.facebook.com'), '/') . '/' . self::version() . '/dialog/oauth?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
    }

    public static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!self::$ready) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS fb_pages (
                page_id VARCHAR(40) PRIMARY KEY,
                name VARCHAR(190) NOT NULL DEFAULT \'\',
                access_token TEXT NOT NULL,
                picture_url VARCHAR(1000) NOT NULL DEFAULT \'\',
                tasks VARCHAR(255) NOT NULL DEFAULT \'\',
                connected_by VARCHAR(60) NOT NULL DEFAULT \'\',
                connected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            self::$ready = true;
        }
        return $pdo;
    }

    public static function pages(): array
    {
        return self::db()->query('SELECT * FROM fb_pages ORDER BY connected_at, name')->fetchAll();
    }

    public static function page(string $id): ?array
    {
        $st = self::db()->prepare('SELECT * FROM fb_pages WHERE page_id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function disconnect(string $id): void
    {
        self::db()->prepare('DELETE FROM fb_pages WHERE page_id = ?')->execute([$id]);
    }

    // ------------------------------------------------------------------ HTTP

    /** Gọi Graph API. $path bắt đầu bằng "/", hoặc là link đầy đủ (paging.next). */
    public static function call(string $method, string $path, array $query = [], ?string $token = null, ?array $body = null): array
    {
        if (str_starts_with($path, 'http')) {
            // paging.next của Facebook đã có sẵn token: chỉ chấp nhận link về đúng máy chủ Graph
            if (!str_starts_with($path, self::graphHost() . '/')) {
                throw new FacebookError('Link phân trang Facebook không hợp lệ.');
            }
            $url = $path;
        } else {
            if ($token !== null) {
                $query['access_token'] = $token;
                $query['appsecret_proof'] = hash_hmac('sha256', $token, self::secret());
            }
            $url = self::graphHost() . '/' . self::version() . $path . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }
        $raw = off_session(static fn () => curl_exec($ch));
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new FacebookError('Không kết nối được tới Facebook: ' . $err);
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            throw new FacebookError('Facebook trả về dữ liệu không đọc được.');
        }
        if (isset($data['error'])) {
            $e = $data['error'];
            $msg = (string) ($e['message'] ?? 'Lỗi Facebook');
            $code = (int) ($e['code'] ?? 0);
            $sub = (int) ($e['error_subcode'] ?? 0);
            if ($code === 10 && $sub === 2018278 || str_contains($msg, 'outside of allowed window')) {
                throw new FacebookError('Đã quá 24 giờ kể từ tin cuối của khách nên Facebook không cho trang nhắn từ CRM. Chờ khách nhắn lại hoặc trả lời trong Meta Business Suite.');
            }
            throw new FacebookError('(#' . $code . ') ' . $msg);
        }
        return $data;
    }

    /**
     * Đăng bài có tệp (ảnh / video) lên trang: gửi multipart "source". Video dùng máy chủ graph-video (FB_VIDEO_HOST để kiểm thử).
     * Không có tệp => gọi như thường (form). Trả về JSON của Facebook (id / post_id).
     */
    public static function upload(string $path, array $fields, string $token, ?string $file = null, bool $video = false): array
    {
        $host = self::graphHost();
        if ($video && trim((string) env('FB_GRAPH_HOST', '')) === '') {
            $host = 'https://graph-video.facebook.com';
        }
        $url = $host . '/' . self::version() . $path . '?' . http_build_query(['access_token' => $token, 'appsecret_proof' => hash_hmac('sha256', $token, self::secret())], '', '&', PHP_QUERY_RFC3986);
        if ($file !== null) {
            if (!is_file($file)) {
                throw new FacebookError('Không thấy tệp để đăng (đã bị xoá khỏi máy chủ?).');
            }
            $fields['source'] = new CURLFile($file);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $video ? 300 : 60, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $fields]);
        $raw = off_session(static fn () => curl_exec($ch));
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new FacebookError('Không kết nối được tới Facebook: ' . $err);
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            throw new FacebookError('Facebook trả về dữ liệu không đọc được.');
        }
        if (isset($data['error'])) {
            $m = (string) ($data['error']['message'] ?? 'Lỗi Facebook');
            throw new FacebookError(str_starts_with($m, '(#') ? $m : '(#' . (int) ($data['error']['code'] ?? 0) . ') ' . $m);
        }
        return $data;
    }

    // ------------------------------------------------------------------ Kết nối

    /** Đổi mã đăng nhập => token dài hạn => lưu token các trang mà người này quản lý. Trả về tên trang. */
    public static function handleCallback(string $code): array
    {
        $tok = self::call('GET', '/oauth/access_token', ['client_id' => self::appId(), 'redirect_uri' => self::redirectUrl(), 'client_secret' => self::secret(), 'code' => $code]);
        $short = (string) ($tok['access_token'] ?? '');
        if ($short === '') {
            throw new FacebookError('Facebook không trả token đăng nhập.');
        }
        $long = self::call('GET', '/oauth/access_token', ['grant_type' => 'fb_exchange_token', 'client_id' => self::appId(), 'client_secret' => self::secret(), 'fb_exchange_token' => $short]);
        $user = (string) ($long['access_token'] ?? $short);
        $names = [];
        $next = null;
        $me = (string) (Perm::me()['username'] ?? '');
        $st = self::db()->prepare('INSERT INTO fb_pages (page_id, name, access_token, picture_url, tasks, connected_by) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE name = VALUES(name), access_token = VALUES(access_token), picture_url = VALUES(picture_url), tasks = VALUES(tasks), connected_by = VALUES(connected_by)');
        for ($i = 0; $i < 10; $i++) {
            $res = $next ? self::call('GET', $next) : self::call('GET', '/me/accounts', ['fields' => 'id,name,access_token,tasks,picture{url}', 'limit' => 100], $user);
            foreach ($res['data'] ?? [] as $p) {
                if (empty($p['id']) || empty($p['access_token'])) {
                    continue;
                }
                $st->execute([(string) $p['id'], mb_substr((string) ($p['name'] ?? ''), 0, 190), (string) $p['access_token'],
                    mb_substr((string) ($p['picture']['data']['url'] ?? ''), 0, 1000), mb_substr(implode(',', (array) ($p['tasks'] ?? [])), 0, 255), $me]);
                $names[] = (string) ($p['name'] ?? $p['id']);
            }
            $next = $res['paging']['next'] ?? null;
            if (!$next) {
                break;
            }
        }
        if (!$names) {
            throw new FacebookError('Tài khoản Facebook này không quản lý trang nào, hoặc chưa tích chọn trang khi cấp quyền. Bấm "Kết nối Facebook" lại và chọn đủ các fanpage.');
        }
        return $names;
    }
}

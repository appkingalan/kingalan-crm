<?php
declare(strict_types=1);

final class ZaloError extends RuntimeException
{
}

/**
 * Kết nối Zalo Official Account (OA) để đọc / trả lời tin nhắn khách và gửi ZNS trong CRM.
 * - .env: ZALO_APP_ID, ZALO_APP_SECRET (app trên developers.zalo.me, mục Khoá bí mật của ứng dụng),
 *   tuỳ chọn ZALO_OA_SECRET (Khoá bí mật OA, mục Webhook: dùng để kiểm chữ ký sự kiện).
 * - Đăng nhập OA (OAuth v4 + PKCE): https://oauth.zaloapp.com/v4/oa/permission => mã => access_token (~25 giờ) + refresh_token (dùng 1 lần, ~3 tháng).
 * - Callback: https://app.kingalan.com.vn/zalo-callback.php ; Webhook: https://app.kingalan.com.vn/zalo-webhook.php
 * - Kiểm thử: ZALO_OAUTH_HOST, ZALO_API_HOST, ZALO_ZNS_HOST trỏ về máy chủ giả.
 */
final class Zalo
{
    private static bool $ready = false;

    public static function configured(): bool
    {
        return self::appId() !== '' && self::secret() !== '';
    }

    public static function appId(): string
    {
        return trim((string) env('ZALO_APP_ID', ''));
    }

    private static function secret(): string
    {
        return trim((string) env('ZALO_APP_SECRET', ''));
    }

    private static function host(string $key, string $default): string
    {
        return rtrim((string) env($key, $default), '/');
    }

    public static function redirectUrl(): string
    {
        return rtrim((string) env('APP_URL', 'https://app.kingalan.com.vn'), '/') . '/zalo-callback.php';
    }

    public static function webhookUrl(): string
    {
        return rtrim((string) env('APP_URL', 'https://app.kingalan.com.vn'), '/') . '/zalo-webhook.php';
    }

    /** Link cấp quyền OA (PKCE S256). $verifier lưu trong phiên để đổi mã ở callback. */
    public static function authUrl(string $state, string $verifier): string
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        return self::host('ZALO_OAUTH_HOST', 'https://oauth.zaloapp.com') . '/v4/oa/permission?' . http_build_query([
            'app_id' => self::appId(), 'redirect_uri' => self::redirectUrl(), 'code_challenge' => $challenge, 'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!self::$ready) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS zalo_oas (
                oa_id VARCHAR(40) PRIMARY KEY,
                name VARCHAR(190) NOT NULL DEFAULT \'\',
                avatar VARCHAR(1000) NOT NULL DEFAULT \'\',
                access_token TEXT NOT NULL,
                refresh_token TEXT NOT NULL,
                expires_at INT UNSIGNED NOT NULL DEFAULT 0,
                connected_by VARCHAR(60) NOT NULL DEFAULT \'\',
                connected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            self::$ready = true;
        }
        return $pdo;
    }

    public static function oas(): array
    {
        return self::db()->query('SELECT * FROM zalo_oas ORDER BY connected_at, name')->fetchAll();
    }

    public static function oa(string $id): ?array
    {
        $st = self::db()->prepare('SELECT * FROM zalo_oas WHERE oa_id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function disconnect(string $id): void
    {
        self::db()->prepare('DELETE FROM zalo_oas WHERE oa_id = ?')->execute([$id]);
    }

    // ------------------------------------------------------------------ HTTP

    /** Gọi API Zalo. GET: $data đi dạng ?data={json} (kiểu của OpenAPI v2/v3) hoặc $query thường. */
    public static function http(string $method, string $url, array $query = [], ?array $body = null, array $headers = [], bool $form = false): array
    {
        $ch = curl_init($url . ($query ? (str_contains($url, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : ''));
        $h = [];
        foreach ($headers as $k => $v) {
            $h[] = $k . ': ' . $v;
        }
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_CUSTOMREQUEST => $method]);
        if ($body !== null) {
            $h[] = 'Content-Type: ' . ($form ? 'application/x-www-form-urlencoded' : 'application/json');
            curl_setopt($ch, CURLOPT_POSTFIELDS, $form ? http_build_query($body) : json_encode($body, JSON_UNESCAPED_UNICODE));
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
        $raw = off_session(static fn () => curl_exec($ch));
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new ZaloError('Không kết nối được tới Zalo: ' . $err);
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data)) {
            throw new ZaloError('Zalo trả về dữ liệu không đọc được.');
        }
        $code = (int) ($data['error'] ?? 0);
        if ($code !== 0) {
            $msg = (string) ($data['message'] ?? $data['error_description'] ?? $data['error_name'] ?? 'Lỗi Zalo');
            throw new ZaloError(self::explain($code, $msg));
        }
        return $data;
    }

    /** Lỗi Zalo hay gặp => câu dễ hiểu. */
    public static function explain(int $code, string $msg): string
    {
        return match (true) {
            in_array($code, [-216, -220, -124, -14014], true) => 'Kết nối Zalo OA đã hết hạn hoặc bị thu hồi (' . $code . '). Quản lý bấm "Kết nối Zalo OA" lại.',
            $code === -213 => 'Khách chưa quan tâm OA hoặc đã quá hạn tương tác nên Zalo không cho gửi tin tư vấn (' . $code . '). Chờ khách nhắn lại.',
            in_array($code, [-230, -232], true) => 'Đã quá thời hạn trả lời của Zalo kể từ tin cuối của khách (' . $code . '). Chờ khách nhắn lại.',
            $code === -201 || $code === -202 => 'Zalo báo tham số không hợp lệ (' . $code . '): ' . $msg,
            $code === -224 || $code === -227 => 'OA chưa đủ điều kiện / hết hạn mức gói dịch vụ Zalo (' . $code . '): ' . $msg,
            default => '(' . $code . ') ' . $msg,
        };
    }

    /** Gọi OpenAPI của 1 OA (tự làm mới token khi sắp hết hạn). */
    public static function api(array $oa, string $method, string $path, array $data = [], ?array $body = null): array
    {
        $oa = self::fresh($oa);
        $base = self::host('ZALO_API_HOST', 'https://openapi.zalo.me');
        return self::http($method, $base . $path, $data ? ['data' => json_encode($data, JSON_UNESCAPED_UNICODE)] : [], $body, ['access_token' => (string) $oa['access_token']]);
    }

    /** Token còn dưới 30 phút => đổi bằng refresh_token (Zalo cấp refresh_token mới, cái cũ hết hiệu lực). */
    public static function fresh(array $oa): array
    {
        if ((int) $oa['expires_at'] > time() + 1800) {
            return $oa;
        }
        $lock = (bool) Records::scalar("SELECT GET_LOCK(?, 20)", ['ka_zalo_' . $oa['oa_id']]);
        try {
            $cur = self::oa((string) $oa['oa_id']) ?? $oa;
            if ((int) $cur['expires_at'] > time() + 1800) {
                return $cur;
            }
            $t = self::http('POST', self::host('ZALO_OAUTH_HOST', 'https://oauth.zaloapp.com') . '/v4/oa/access_token', [],
                ['refresh_token' => (string) $cur['refresh_token'], 'app_id' => self::appId(), 'grant_type' => 'refresh_token'], ['secret_key' => self::secret()], true);
            self::storeToken((string) $cur['oa_id'], $t);
            return self::oa((string) $cur['oa_id']) ?? $cur;
        } finally {
            if ($lock) {
                Records::scalar('SELECT RELEASE_LOCK(?)', ['ka_zalo_' . $oa['oa_id']]);
            }
        }
    }

    private static function storeToken(string $oaId, array $t): void
    {
        $access = (string) ($t['access_token'] ?? '');
        if ($access === '') {
            throw new ZaloError('Zalo không trả access_token.');
        }
        self::db()->prepare('UPDATE zalo_oas SET access_token = ?, refresh_token = ?, expires_at = ? WHERE oa_id = ?')
            ->execute([$access, (string) ($t['refresh_token'] ?? ''), time() + max(600, (int) ($t['expires_in'] ?? 90000)), $oaId]);
    }

    // ------------------------------------------------------------------ Kết nối

    /** Đổi mã cấp quyền => token, lấy thông tin OA, lưu. Trả về tên OA. */
    public static function handleCallback(string $code, string $verifier, string $oaIdHint = ''): string
    {
        $t = self::http('POST', self::host('ZALO_OAUTH_HOST', 'https://oauth.zaloapp.com') . '/v4/oa/access_token', [],
            ['code' => $code, 'app_id' => self::appId(), 'grant_type' => 'authorization_code', 'code_verifier' => $verifier], ['secret_key' => self::secret()], true);
        $access = (string) ($t['access_token'] ?? '');
        if ($access === '') {
            throw new ZaloError('Zalo không trả access_token.');
        }
        $info = self::http('GET', self::host('ZALO_API_HOST', 'https://openapi.zalo.me') . '/v2.0/oa/getoa', [], null, ['access_token' => $access])['data'] ?? [];
        $oaId = (string) ($info['oa_id'] ?? $oaIdHint);
        if ($oaId === '') {
            throw new ZaloError('Không đọc được mã OA từ Zalo.');
        }
        self::db()->prepare('INSERT INTO zalo_oas (oa_id, name, avatar, access_token, refresh_token, expires_at, connected_by) VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE name = VALUES(name), avatar = VALUES(avatar), access_token = VALUES(access_token), refresh_token = VALUES(refresh_token),
            expires_at = VALUES(expires_at), connected_by = VALUES(connected_by)')
            ->execute([$oaId, mb_substr((string) ($info['name'] ?? 'Zalo OA'), 0, 190), mb_substr((string) ($info['avatar'] ?? ''), 0, 1000), $access,
                (string) ($t['refresh_token'] ?? ''), time() + max(600, (int) ($t['expires_in'] ?? 90000)), (string) (Perm::me()['username'] ?? '')]);
        return (string) ($info['name'] ?? $oaId);
    }

    // ------------------------------------------------------------------ Webhook

    /** Chữ ký sự kiện: X-ZEvent-Signature = "mac=" + sha256(app_id + body + timestamp + OA secret). Không khai báo ZALO_OA_SECRET => bỏ qua kiểm. */
    public static function verifyWebhook(string $raw, string $sig): bool
    {
        $oaSecret = trim((string) env('ZALO_OA_SECRET', ''));
        if ($oaSecret === '') {
            return true;
        }
        $d = json_decode($raw, true);
        if (!is_array($d)) {
            return false;
        }
        $mac = hash('sha256', (string) ($d['app_id'] ?? '') . $raw . (string) ($d['timestamp'] ?? '') . $oaSecret);
        return hash_equals('mac=' . $mac, trim($sig)) || hash_equals($mac, trim($sig));
    }

    // ------------------------------------------------------------------ ZNS (tin thông báo theo mẫu đã duyệt, gửi qua số điện thoại)

    /** Mẫu ZNS đã duyệt của OA. @return list<array{id:string,name:string,params:list<string>}> */
    public static function znsTemplates(array $oa): array
    {
        $oa = self::fresh($oa);
        $base = self::host('ZALO_ZNS_HOST', 'https://business.openapi.zalo.me');
        $res = self::http('GET', $base . '/template/all', ['offset' => 0, 'limit' => 100, 'status' => 1], null, ['access_token' => (string) $oa['access_token']]);
        $out = [];
        foreach ($res['data'] ?? [] as $t) {
            $id = (string) ($t['templateId'] ?? $t['template_id'] ?? '');
            if ($id === '') {
                continue;
            }
            $params = [];
            try {
                $d = self::http('GET', $base . '/template/info/v2', ['template_id' => $id], null, ['access_token' => (string) $oa['access_token']])['data'] ?? [];
                $params = array_values(array_filter(array_map(static fn ($p) => (string) ($p['name'] ?? ''), $d['listParams'] ?? [])));
            } catch (ZaloError) {
            }
            $out[] = ['id' => $id, 'name' => (string) ($t['templateName'] ?? $t['template_name'] ?? $id), 'params' => $params];
        }
        return $out;
    }

    /** Số VN về dạng 84xxxxxxxxx (Zalo yêu cầu). */
    public static function phone84(string $phone): string
    {
        $p = preg_replace('/\D/', '', $phone) ?? '';
        if (str_starts_with($p, '0')) {
            $p = '84' . substr($p, 1);
        }
        if (!preg_match('/^84\d{9,10}$/', $p)) {
            throw new ZaloError('Số điện thoại không hợp lệ: ' . $phone);
        }
        return $p;
    }

    /** Gửi 1 tin ZNS. Trả về msg_id. */
    public static function znsSend(array $oa, string $phone, string $templateId, array $params, string $tracking = ''): string
    {
        $oa = self::fresh($oa);
        $res = self::http('POST', self::host('ZALO_ZNS_HOST', 'https://business.openapi.zalo.me') . '/message/template', [],
            ['phone' => self::phone84($phone), 'template_id' => $templateId, 'template_data' => (object) $params, 'tracking_id' => $tracking !== '' ? $tracking : 'crm-' . bin2hex(random_bytes(6))],
            ['access_token' => (string) $oa['access_token']]);
        return (string) ($res['data']['msg_id'] ?? '');
    }
}

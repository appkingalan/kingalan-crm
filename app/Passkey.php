<?php
declare(strict_types=1);

/**
 * Mở CRM bằng khuôn mặt / vân tay của chính điện thoại (WebAuthn, "passkey").
 * Điện thoại tự nhận diện người dùng; CRM chỉ giữ khoá công khai, KHÔNG nhận và KHÔNG lưu ảnh khuôn mặt hay vân tay.
 * Mỗi khoá gắn với 1 tài khoản + 1 máy (cookie ka_dev). Hết phiên thì trang đăng nhập nhớ người dùng và chỉ cần quét, không phải gõ mật khẩu.
 * Mất hiệu lực khi: quản trị chặn / gỡ thiết bị, đổi hoặc đặt lại mật khẩu, khoá tài khoản, người dùng tự tắt.
 */
final class Passkey
{
    private const TTL = 600;        // câu hỏi (challenge) dùng 1 lần, hết hạn sau 10 phút
    private const FRESH = 900;      // vừa gõ mật khẩu trong 15 phút thì bật không phải gõ lại
    private static bool $made = false;

    private static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!$pdo) {
            throw new RuntimeException('Chưa kết nối được cơ sở dữ liệu.');
        }
        if (!self::$made) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_passkeys (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, device_hash CHAR(64) NOT NULL,
                cred_hash CHAR(64) NOT NULL, cred_id TEXT NOT NULL, public_key TEXT NOT NULL, rp VARCHAR(190) NOT NULL, sign_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
                label VARCHAR(120) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_used DATETIME NULL,
                UNIQUE KEY cr (cred_hash), KEY ud (username, device_hash), KEY dv (device_hash)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::$made = true;
        }
        return $pdo;
    }

    private static function q(string $sql, array $p = []): PDOStatement
    {
        $st = self::db()->prepare($sql);
        $st->execute($p);
        return $st;
    }

    public static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function raw(mixed $s): string
    {
        return is_string($s) && strlen($s) < 8000 ? (string) base64_decode(strtr($s, '-_', '+/'), true) : '';
    }

    // ================= Câu hỏi, tên miền =================

    /** Tên miền theo APP_URL; chạy thử trên máy thì localhost. */
    private static function rp(): string
    {
        $h = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        return $h === 'localhost' ? $h : strtolower((string) (parse_url((string) env('APP_URL', 'https://app.kingalan.com.vn'), PHP_URL_HOST) ?: 'app.kingalan.com.vn'));
    }

    private static function originOk(string $o): bool
    {
        return self::rp() === 'localhost' ? (bool) preg_match('#^http://localhost(:\d+)?$#', $o) : $o === 'https://' . self::rp();
    }

    /** Giữ vài câu hỏi gần nhất để mở nhiều tab không đá nhau. */
    private static function challenge(string $for): string
    {
        $c = self::b64(random_bytes(32));
        $_SESSION['_pk'] = array_slice([$c => [$for, time()]] + (array) ($_SESSION['_pk'] ?? []), 0, 6, true);
        return $c;
    }

    /** Kiểm tra phần chung của 2 bước; trả về authenticatorData. */
    private static function verifyClient(string $type, string $for, string $client, string $auth): void
    {
        $c = json_decode($client, true);
        $ch = is_array($c) && is_string($c['challenge'] ?? null) ? $c['challenge'] : '';
        $known = $_SESSION['_pk'][$ch] ?? null;
        unset($_SESSION['_pk'][$ch]); // dùng 1 lần, kể cả khi sai
        if (!$known || $known[0] !== $for || time() - (int) $known[1] > self::TTL) {
            throw new RuntimeException('Trang đã mở quá lâu, tải lại trang rồi quét lại.');
        }
        $flags = strlen($auth) >= 37 ? ord($auth[32]) : 0;
        if (($c['type'] ?? '') !== $type || !self::originOk((string) ($c['origin'] ?? '')) || !hash_equals(hash('sha256', self::rp(), true), substr($auth, 0, 32))) {
            throw new RuntimeException('Yêu cầu không hợp lệ.');
        }
        if (($flags & 5) !== 5) { // người dùng có mặt + điện thoại đã xác minh (khuôn mặt / vân tay / mã khoá máy)
            throw new RuntimeException('Điện thoại chưa xác minh được bạn.');
        }
    }

    // ================= Bật trên máy này =================

    private static function row(string $username): ?array
    {
        return self::q('SELECT * FROM ka_passkeys WHERE username = ? AND device_hash = ?', [$username, Security::deviceHash()])->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function on(string $username): bool
    {
        try {
            return self::row($username) !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /** Có nên mời bật: đang dùng điện thoại, tài khoản có trong CSDL, máy này chưa bật. */
    public static function offer(string $username): bool
    {
        return PhoneHome::phone() && Users::pdo() && Users::find($username) && !self::on($username);
    }

    public static function fresh(): bool
    {
        return time() - (int) ($_SESSION['_pw_at'] ?? 0) < self::FRESH;
    }

    public static function createOptions(array $user): array
    {
        $u = (string) $user['username'];
        return [
            'challenge' => self::challenge('tao:' . $u),
            'rp' => ['id' => self::rp(), 'name' => 'KING ALAN'],
            // Mã người dùng theo từng máy: bật ở Safari rồi bật ở app cài trên cùng iPhone không ghi đè khoá của nhau
            'user' => ['id' => self::b64(hash('sha256', $u . '|' . Security::deviceHash(), true)), 'name' => $u, 'displayName' => (string) $user['name']],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'authenticatorSelection' => ['authenticatorAttachment' => 'platform', 'userVerification' => 'required', 'residentKey' => 'discouraged'],
            'attestation' => 'none', 'timeout' => 120000,
        ];
    }

    /** @param array<string,mixed> $in id, client, auth, key, alg (base64url) */
    public static function register(array $user, array $in): void
    {
        $u = (string) $user['username'];
        $row = Users::find($u);
        if (!$row) {
            throw new RuntimeException('Tài khoản này không bật được mở khoá bằng khuôn mặt.');
        }
        if (!self::fresh()) {
            if (Auth::lockedFor() > 0) {
                throw new RuntimeException('Bạn nhập sai quá nhiều lần. Thử lại sau 5 phút.');
            }
            if (!password_verify((string) ($in['password'] ?? ''), $row['password_hash'])) {
                Auth::registerFail();
                throw new RuntimeException('Mật khẩu không đúng.');
            }
            $_SESSION['_pw_at'] = time();
        }
        $id = self::raw($in['id'] ?? null);
        $auth = self::raw($in['auth'] ?? null);
        $key = self::raw($in['key'] ?? null);
        self::verifyClient('webauthn.create', 'tao:' . $u, self::raw($in['client'] ?? null), $auth);
        $len = strlen($auth) >= 55 ? unpack('n', substr($auth, 53, 2))[1] : 0;
        if (!(ord($auth[32]) & 0x40) || $len < 1 || $len > 1023 || !hash_equals(substr($auth, 55, $len), $id)) {
            throw new RuntimeException('Điện thoại gửi khoá không hợp lệ, thử lại.');
        }
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($key), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $k = $key !== '' ? @openssl_pkey_get_public($pem) : false;
        $d = $k ? openssl_pkey_get_details($k) : [];
        if (!(($d['ec']['curve_name'] ?? '') === 'prime256v1' || (isset($d['rsa']) && ($d['bits'] ?? 0) >= 2048))) {
            throw new RuntimeException('Điện thoại này dùng loại khoá chưa được hỗ trợ.');
        }
        self::q('DELETE FROM ka_passkeys WHERE username = ? AND device_hash = ?', [$u, Security::deviceHash()]);
        self::q('INSERT INTO ka_passkeys (username, device_hash, cred_hash, cred_id, public_key, rp, sign_count, label) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$u, Security::deviceHash(), hash('sha256', $id), self::b64($id), $pem, self::rp(), unpack('N', substr($auth, 33, 4))[1], Security::label((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))]);
        Security::event('khuon-mat', 'thap', $u, 'Bật mở CRM bằng khuôn mặt / vân tay: ' . $row['name'] . ' trên ' . Security::label((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) . ', IP ' . Security::ip());
    }

    // ================= Đăng nhập =================

    /** Những người đã bật trên máy này (máy không bị chặn, tài khoản đang hoạt động). @return list<array<string,mixed>> */
    public static function here(): array
    {
        if (!isset($_COOKIE[Security::COOKIE])) {
            return [];
        }
        try {
            Security::db();
            return self::q("SELECT k.*, u.name FROM ka_passkeys k JOIN users u ON u.username = k.username COLLATE utf8mb4_unicode_ci AND u.active = 1
                JOIN ka_devices d ON d.username = k.username AND d.token_hash = k.device_hash AND d.status = 'trusted'
                WHERE k.device_hash = ? AND k.rp = ? ORDER BY COALESCE(k.last_used, k.created_at) DESC LIMIT 10", [Security::deviceHash(), self::rp()])->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('Passkey::here: ' . $e->getMessage());
            return [];
        }
    }

    public static function loginOptions(array $rows): array
    {
        return [
            'challenge' => self::challenge('vao'), 'rpId' => self::rp(), 'userVerification' => 'required', 'timeout' => 120000,
            'allowCredentials' => array_map(static fn ($r) => ['type' => 'public-key', 'id' => $r['cred_id'], 'transports' => ['internal']], $rows),
        ];
    }

    /** Kiểm tra chữ ký của điện thoại; trả về dòng người dùng. */
    public static function verify(array $in): array
    {
        $client = self::raw($in['client'] ?? null);
        $auth = self::raw($in['auth'] ?? null);
        self::verifyClient('webauthn.get', 'vao', $client, $auth);
        $h = hash('sha256', self::raw($in['id'] ?? null));
        $k = null;
        foreach (self::here() as $r) { // chỉ nhận khoá của đúng máy này
            if (hash_equals($r['cred_hash'], $h)) {
                $k = $r;
            }
        }
        if (!$k || openssl_verify($auth . hash('sha256', $client, true), self::raw($in['sig'] ?? null), $k['public_key'], OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('Chưa mở được bằng khuôn mặt, hãy đăng nhập bằng mật khẩu.');
        }
        $n = unpack('N', substr($auth, 33, 4))[1];
        if (($n > 0 || $k['sign_count'] > 0) && $n <= (int) $k['sign_count']) { // khoá bị sao chép sang máy khác
            self::q('DELETE FROM ka_passkeys WHERE id = ?', [$k['id']]);
            Security::event('khuon-mat', 'cao', (string) $k['username'], 'Khoá mở CRM bằng khuôn mặt có dấu hiệu bị sao chép, đã huỷ: ' . $k['name'] . ', IP ' . Security::ip());
            throw new RuntimeException('Khoá trên máy này không còn dùng được, hãy đăng nhập bằng mật khẩu.');
        }
        self::q('UPDATE ka_passkeys SET sign_count = ?, last_used = NOW() WHERE id = ?', [$n, $k['id']]);
        return Users::find((string) $k['username']) ?? throw new RuntimeException('Không tìm thấy tài khoản.');
    }

    // ================= Huỷ =================

    /** Huỷ khoá của người này; $deviceHash = chỉ một máy. */
    public static function forget(string $username, ?string $deviceHash = null): void
    {
        try {
            self::q('DELETE FROM ka_passkeys WHERE username = ?' . ($deviceHash !== null ? ' AND device_hash = ?' : ''), $deviceHash !== null ? [$username, $deviceHash] : [$username]);
        } catch (Throwable $e) {
            error_log('Passkey::forget: ' . $e->getMessage());
        }
    }

    /** @return list<array<string,mixed>> */
    public static function mine(string $username): array
    {
        return self::q('SELECT id, device_hash, label, created_at, last_used FROM ka_passkeys WHERE username = ? ORDER BY id DESC', [$username])->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function remove(string $username, int $id): void
    {
        self::q('DELETE FROM ka_passkeys WHERE username = ? AND id = ?', [$username, $id]);
    }
}

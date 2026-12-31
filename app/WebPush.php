<?php
declare(strict_types=1);

/**
 * Thông báo đẩy (Web Push) tới điện thoại / máy tính của nhân viên, hiện cả khi CRM đang đóng.
 * - Mỗi thiết bị bấm "Bật thông báo" một lần => trình duyệt cấp địa chỉ nhận, lưu ở ka_push_subs.
 * - Nội dung mã hoá theo RFC 8291 (aes128gcm), xác thực VAPID (RFC 8292); khoá VAPID tự tạo lần đầu, lưu ở ka_settings.
 * - Notify::send() xếp hàng, gửi sau khi đã trả trang nên người giao việc không phải chờ.
 */
final class WebPush
{
    /** Chỉ gửi tới máy chủ thông báo của trình duyệt (địa chỉ do trình duyệt gửi lên, không được cho gọi tuỳ ý). */
    private const HOSTS = '/(^|\.)(fcm\.googleapis\.com|android\.googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)$/i';
    private const SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
    private const TITLES = ['assign' => 'Việc mới được giao', 'tasks' => 'Cập nhật công việc', 'bell' => 'Nhắc việc', 'clock' => 'Nhắc hạn', 'chat' => 'Tin nhắn mới', 'phone' => 'Cuộc gọi', 'video' => 'Cuộc họp'];

    public const HET_HAN = 'HET_HAN';

    /** @var array<string, array<int, array>> username => [id thông báo => nội dung] */
    private static array $queue = [];
    private static bool $hooked = false;

    // ================= Khoá VAPID =================

    /** @return array{pem:string,pub:string}|null */
    private static function keys(): ?array
    {
        static $k = null;
        if ($k !== null) {
            return $k ?: null;
        }
        try {
            $saved = json_decode((string) Settings::get('push_vapid', ''), true);
            if (!is_array($saved) || empty($saved['pem']) || empty($saved['pub'])) {
                $res = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
                if (!$res || !openssl_pkey_export($res, $pem)) {
                    throw new RuntimeException('OpenSSL không tạo được khoá EC: ' . openssl_error_string());
                }
                // INSERT IGNORE rồi đọc lại: 2 người mở cùng lúc vẫn chỉ có 1 khoá
                Records::pdo()->prepare("INSERT IGNORE INTO ka_settings (k, v, updated_by) VALUES ('push_vapid', ?, 'he-thong')")
                    ->execute([json_encode(['pem' => $pem, 'pub' => self::b64(self::point($res))])]);
                $row = Records::query("SELECT v FROM ka_settings WHERE k = 'push_vapid'")[0] ?? null;
                $saved = json_decode((string) ($row['v'] ?? ''), true);
            }
            $k = is_array($saved) && !empty($saved['pem']) ? $saved : [];
        } catch (Throwable $e) {
            error_log('WebPush: ' . $e->getMessage());
            $k = [];
        }
        return $k ?: null;
    }

    /** Khoá công khai cho trình duyệt đăng ký ('' = máy chủ chưa hỗ trợ). */
    public static function publicKey(): string
    {
        return self::keys()['pub'] ?? '';
    }

    // ================= Thiết bị nhận =================

    /** Lưu thiết bị của người đang đăng nhập. Trả lỗi hoặc null. */
    public static function subscribe(string $username, string $endpoint, string $p256dh, string $auth, string $dev, string $label): ?string
    {
        if (!self::allowed($endpoint) || strlen($endpoint) > 1000) {
            return 'Trình duyệt này chưa hỗ trợ nhận thông báo.';
        }
        if (strlen(self::unb64($p256dh)) !== 65 || strlen(self::unb64($auth)) !== 16) {
            return 'Dữ liệu đăng ký thông báo không hợp lệ.';
        }
        // Địa chỉ này Google / Apple đã báo hết hiệu lực: trình duyệt phải xin địa chỉ mới (js/notify.js làm khi nhận HET_HAN)
        if (Records::query('SELECT id FROM ka_push_subs WHERE ep_hash = ? AND gone = 1', [hash('sha256', $endpoint)])) {
            return self::HET_HAN;
        }
        // Mỗi máy + tài khoản 1 dòng; máy đổi người dùng thì chuyển sang người mới
        Records::pdo()->prepare('DELETE FROM ka_push_subs WHERE username = ? AND dev_hash = ? AND ep_hash <> ?')->execute([$username, $dev, hash('sha256', $endpoint)]);
        Records::pdo()->prepare('INSERT INTO ka_push_subs (username, dev_hash, ep_hash, endpoint, p256dh, auth, label) VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE username = VALUES(username), dev_hash = VALUES(dev_hash), p256dh = VALUES(p256dh), auth = VALUES(auth), label = VALUES(label), last_error = NULL')
            ->execute([$username, $dev, hash('sha256', $endpoint), $endpoint, $p256dh, $auth, mb_substr($label, 0, 120)]);
        return null;
    }

    /**
     * Trình duyệt tự đổi địa chỉ nhận khi CRM đang đóng (sw.js pushsubscriptionchange), có thể đã hết phiên đăng nhập:
     * ai biết địa chỉ cũ (chỉ máy đó và máy chủ biết) thì được thay bằng địa chỉ mới.
     */
    public static function renew(string $old, string $endpoint, string $p256dh, string $auth): bool
    {
        if ($old === '' || !self::allowed($endpoint) || strlen($endpoint) > 1000 || strlen(self::unb64($p256dh)) !== 65 || strlen(self::unb64($auth)) !== 16) {
            return false;
        }
        try {
            $st = Records::pdo()->prepare('UPDATE ka_push_subs SET endpoint = ?, ep_hash = ?, p256dh = ?, auth = ?, gone = 0, last_error = NULL WHERE ep_hash = ?');
            $st->execute([$endpoint, hash('sha256', $endpoint), $p256dh, $auth, hash('sha256', $old)]);
            return $st->rowCount() === 1;
        } catch (Throwable) {
            return false; // địa chỉ mới đã được trang đăng ký trước
        }
    }

    /** Số máy đã bật và tình trạng gửi theo hãng, không kèm tên người (in khi deploy). */
    public static function health(): string
    {
        $out = [];
        foreach (['Google / Android' => 'googleapis.com', 'Apple / iPhone' => 'push.apple.com', 'khác' => ''] as $name => $host) {
            $w = $host !== '' ? "endpoint LIKE '%$host%'" : "endpoint NOT LIKE '%googleapis.com%' AND endpoint NOT LIKE '%push.apple.com%'";
            $r = Records::query("SELECT COUNT(*) n, COALESCE(SUM(gone), 0) g, COALESCE(SUM(gone = 0 AND last_ok IS NOT NULL), 0) k, MAX(last_ok) t, MAX(IF(gone = 0, last_error, NULL)) e FROM ka_push_subs WHERE $w")[0];
            if ((int) $r['n']) {
                $out[] = $name . ': ' . $r['n'] . ' máy, ' . $r['k'] . ' máy đã nhận được' . ($r['t'] ? ' (gần nhất ' . $r['t'] . ')' : '') . ', ' . $r['g'] . ' máy hết hạn' . ($r['e'] ? ', lỗi ' . mb_substr((string) $r['e'], 0, 60) : '');
            }
        }
        return $out ? implode('; ', $out) : 'chưa có máy nào bật';
    }

    /** Gỡ thiết bị (tắt thông báo, đăng xuất, bị chặn). */
    public static function forget(string $username, string $dev): void
    {
        try {
            Records::pdo()?->prepare('DELETE FROM ka_push_subs WHERE username = ? AND dev_hash = ?')->execute([$username, $dev]);
        } catch (Throwable) {
        }
    }

    public static function has(string $username, string $dev): bool
    {
        return (bool) Records::query('SELECT id FROM ka_push_subs WHERE username = ? AND dev_hash = ? AND gone = 0 LIMIT 1', [$username, $dev]);
    }

    /** @return array<string,int> username => số thiết bị đã bật thông báo */
    public static function counts(): array
    {
        return array_map('intval', array_column(Records::query('SELECT username, COUNT(*) n FROM ka_push_subs WHERE gone = 0 GROUP BY username'), 'n', 'username'));
    }

    // ================= Gửi =================

    /** Xếp hàng 1 thông báo vừa tạo; gửi khi trang đã trả xong. */
    public static function queue(string $username, int $id, string $icon, string $body, string $title = '', string $tag = ''): void
    {
        if (mb_strtolower($username) !== mb_strtolower(RevLock::owner())) { // tin nằm ngoài màn hình khoá điện thoại: không ghi doanh thu
            $body = RevLock::mask($body, false);
        }
        self::$queue[$username][$id] = ['title' => $title ?: (self::TITLES[$icon] ?? 'KING ALAN AI OS'), 'body' => $body, 'url' => url('thong-bao-mo', ['id' => $id]),
            'tag' => $tag ?: 'ka-' . $id, 'keep' => $icon === 'assign'];
        if (!self::$hooked) {
            self::$hooked = true;
            register_shutdown_function([self::class, 'finish']);
        }
    }

    /** Cuối lượt xử lý: trả trang cho trình duyệt trước rồi mới gửi (mở khoá phiên để người dùng bấm tiếp được ngay). */
    public static function finish(): void
    {
        if (!self::$queue) {
            return;
        }
        if (PHP_SAPI !== 'cli') {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            ignore_user_abort(true);
        }
        try {
            self::flush();
        } catch (Throwable $e) {
            error_log('WebPush: ' . $e->getMessage());
        }
    }

    /** Gửi hết hàng đợi. @return array{sent:int,failed:int,errors:list<string>} */
    public static function flush(): array
    {
        $q = self::$queue;
        self::$queue = [];
        $out = ['sent' => 0, 'failed' => 0, 'errors' => []];
        if (!$q) {
            return $out;
        }
        $in = implode(',', array_fill(0, count($q), '?'));
        // PHP đổi khoá mảng dạng số thành int => ép lại chuỗi khi so tài khoản
        $subs = Records::query("SELECT s.* FROM ka_push_subs s JOIN users u ON u.username = s.username AND u.active = 1 WHERE s.gone = 0 AND s.username IN ($in)", array_map('strval', array_keys($q)));
        // Số trên biểu tượng app ở màn hình chính, cập nhật cả khi app đang đóng
        $unread = array_column($subs ? Records::query("SELECT username, COUNT(*) n FROM ka_notifications WHERE read_at IS NULL AND username IN ($in) GROUP BY username", array_map('strval', array_keys($q))) : [], 'n', 'username');
        $jobs = [];
        foreach ($subs as $s) {
            $list = $q[$s['username']] ?? [];
            if (count($list) > 3) { // nhiều tin một lúc => gộp thành 1
                $last = end($list);
                $list = [['title' => 'Bạn có ' . count($list) . ' thông báo mới', 'body' => $last['body'], 'url' => url('thong-bao'), 'tag' => 'ka-gop', 'keep' => false]];
            }
            foreach ($list as $m) {
                $jobs[] = [$s, $m + ['n' => (int) ($unread[$s['username']] ?? 0)]];
            }
        }
        foreach (array_chunk($jobs, 20) as $chunk) {
            $mh = curl_multi_init();
            $hs = [];
            foreach ($chunk as [$s, $m]) {
                try {
                    $ch = self::request($s, (string) json_encode($m, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                } catch (Throwable $e) {
                    $out['failed']++;
                    $out['errors'][] = $e->getMessage();
                    continue;
                }
                curl_multi_add_handle($mh, $ch);
                $hs[] = [$ch, $s];
            }
            do {
                $st = curl_multi_exec($mh, $run);
                if ($run) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($run && $st === CURLM_OK);
            foreach ($hs as [$ch, $s]) {
                $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                if ($code >= 200 && $code < 300) {
                    $out['sent']++;
                    Records::pdo()->prepare('UPDATE ka_push_subs SET last_ok = NOW(), last_error = NULL WHERE id = ?')->execute([$s['id']]);
                } else {
                    $out['failed']++;
                    $err = 'Mã ' . $code . ' ' . mb_substr(trim(curl_error($ch) . ' ' . strip_tags((string) curl_multi_getcontent($ch))), 0, 200);
                    $out['errors'][] = $err;
                    if ($code === 404 || $code === 410) { // địa chỉ hết hiệu lực: giữ lại dấu để máy đó mở app thì tự xin địa chỉ mới
                        Records::pdo()->prepare('UPDATE ka_push_subs SET gone = 1 WHERE id = ?')->execute([$s['id']]);
                    } else {
                        Records::pdo()->prepare('UPDATE ka_push_subs SET last_error = ? WHERE id = ?')->execute([mb_substr($err, 0, 250), $s['id']]);
                    }
                }
                curl_multi_remove_handle($mh, $ch);
            }
            curl_multi_close($mh);
        }
        return $out;
    }

    private static function request(array $s, string $payload): CurlHandle
    {
        if (!self::allowed((string) $s['endpoint'])) {
            throw new RuntimeException('Địa chỉ nhận thông báo không hợp lệ.');
        }
        $body = self::encrypt($payload, self::unb64((string) $s['p256dh']), self::unb64((string) $s['auth']));
        $ch = curl_init((string) $s['endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 259200', 'Urgency: high',
                'Authorization: ' . self::vapid((string) $s['endpoint'])],
        ]);
        return $ch;
    }

    private static function allowed(string $endpoint): bool
    {
        $u = parse_url($endpoint);
        $host = (string) ($u['host'] ?? '');
        if (env('LINK_ALLOW_PRIVATE') === '1' && $host === '127.0.0.1') {
            return true; // chỉ dùng trong kiểm thử
        }
        return ($u['scheme'] ?? '') === 'https' && !isset($u['port']) && !isset($u['user']) && preg_match(self::HOSTS, $host) === 1;
    }

    // ================= Mã hoá =================

    /** RFC 8291: mã hoá nội dung cho 1 thiết bị. $asKey, $salt chỉ truyền khi kiểm thử theo mẫu của chuẩn. */
    public static function encrypt(string $plain, string $uaPub, string $auth, ?OpenSSLAsymmetricKey $asKey = null, ?string $salt = null): string
    {
        $asKey ??= openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']) ?: null;
        $salt ??= random_bytes(16);
        $peer = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::SPKI) . $uaPub), 64) . '-----END PUBLIC KEY-----');
        $secret = $asKey && $peer ? openssl_pkey_derive($peer, $asKey, 32) : false;
        if ($secret === false) {
            throw new RuntimeException('Không mã hoá được thông báo.');
        }
        $asPub = self::point($asKey);
        $ikm = hash_hkdf('sha256', str_pad($secret, 32, "\0", STR_PAD_LEFT), 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $enc = openssl_encrypt($plain . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
        return $salt . pack('N', 4096) . chr(65) . $asPub . $enc . $tag;
    }

    private static function vapid(string $endpoint): string
    {
        $k = self::keys() ?? throw new RuntimeException('Máy chủ chưa có khoá gửi thông báo.');
        $u = parse_url($endpoint);
        $jwt = self::b64((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . self::b64((string) json_encode([
            'aud' => $u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : ''), 'exp' => time() + 12 * 3600, 'sub' => 'https://app.kingalan.com.vn',
        ], JSON_UNESCAPED_SLASHES));
        if (!openssl_sign($jwt, $der, $k['pem'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Không ký được thông báo.');
        }
        return 'vapid t=' . $jwt . '.' . self::b64(self::rawSig($der)) . ', k=' . $k['pub'];
    }

    /** Chữ ký DER của OpenSSL => r || s (64 byte) như JWT yêu cầu. */
    private static function rawSig(string $der): string
    {
        $p = 2; // SEQUENCE (chữ ký P-256 luôn ngắn hơn 128 byte)
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$p + 1]);
            $out .= str_pad(ltrim(substr($der, $p + 2, $len), "\0"), 32, "\0", STR_PAD_LEFT);
            $p += 2 + $len;
        }
        return $out;
    }

    private static function point(OpenSSLAsymmetricKey $key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'];
        return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    public static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    public static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'));
    }
}

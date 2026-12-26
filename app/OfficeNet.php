<?php
declare(strict_types=1);

/**
 * Wifi công ty: chấm công (vào ca / ra ca) và điểm danh chào cờ chỉ nhận khi máy đang dùng mạng của công ty.
 * Trình duyệt không cho trang web đọc tên wifi, nên CRM nhận ra wifi công ty bằng địa chỉ mạng (IP công khai) của đường truyền:
 * mọi máy nối cùng wifi ra Internet bằng cùng một IP. Quản lý đứng ở công ty bấm 1 nút để lưu mạng đang dùng.
 * Chưa lưu mạng nào => chưa chặn ai. Nhà mạng đổi IP => người bị chặn được ghi lại và báo quản trị cập nhật.
 */
final class OfficeNet
{
    public const MAX = 10;
    private static bool $ready = false;

    private static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!$pdo) {
            throw new RuntimeException('Chưa kết nối CSDL.');
        }
        if (!self::$ready) {
            self::$ready = true;
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_att_denied (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(64) NOT NULL,
                net VARCHAR(64) NOT NULL,
                what VARCHAR(20) NOT NULL,
                created_at DATETIME NOT NULL,
                KEY idx_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
        return $pdo;
    }

    /** Địa chỉ mạng của một IP: IPv4 giữ nguyên; IPv6 lấy dải /64 (mỗi máy trong cùng wifi có IPv6 riêng nhưng chung dải này). */
    public static function net(string $ip): string
    {
        $bin = @inet_pton(trim($ip));
        if ($bin === false) {
            return '';
        }
        if (strlen($bin) === 16 && str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) {
            $bin = substr($bin, 12); // IPv4 viết dạng ::ffff:a.b.c.d
        }
        return strlen($bin) === 4 ? (string) inet_ntop($bin) : inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    /** Mạng của người đang truy cập. Chỉ tin REMOTE_ADDR: các header X-Forwarded-For... người dùng tự đặt giả được. */
    public static function current(): string
    {
        return self::net((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    }

    /** @return array{on:bool,nets:list<array{net:string,label:string,by:string,at:string}>} */
    public static function conf(): array
    {
        $c = json_decode((string) Settings::get('att_wifi', ''), true);
        $nets = [];
        foreach (is_array($c['nets'] ?? null) ? $c['nets'] : [] as $n) {
            if (is_array($n) && ($n['net'] ?? '') !== '') {
                $nets[] = ['net' => (string) $n['net'], 'label' => (string) ($n['label'] ?? ''), 'by' => (string) ($n['by'] ?? ''), 'at' => (string) ($n['at'] ?? '')];
            }
        }
        return ['on' => (bool) ($c['on'] ?? true), 'nets' => $nets];
    }

    private static function save(array $c): void
    {
        Settings::set('att_wifi', json_encode($c, JSON_UNESCAPED_UNICODE));
    }

    /** Đang bắt buộc dùng wifi công ty? (đang bật và đã lưu ít nhất 1 mạng) */
    public static function active(): bool
    {
        $c = self::conf();
        return $c['on'] && $c['nets'];
    }

    /** Người đang truy cập có ở một mạng đã lưu không. */
    public static function here(): bool
    {
        $net = self::current();
        return $net !== '' && in_array($net, array_column(self::conf()['nets'], 'net'), true);
    }

    /**
     * Chặn nếu không ở wifi công ty: trả về câu báo cho người dùng, null nếu được phép.
     * Lần bị chặn được ghi lại; 2 người trở lên cùng bị chặn từ một mạng trong ngày => báo quản trị (có thể nhà mạng vừa đổi IP).
     */
    public static function block(string $username, string $what): ?string
    {
        if (!self::active() || self::here()) {
            return null;
        }
        $net = self::current();
        $pdo = self::db();
        $cnt = static function () use ($pdo, $net): int {
            $st = $pdo->prepare('SELECT COUNT(DISTINCT username) FROM ka_att_denied WHERE net = ? AND created_at >= ?');
            $st->execute([$net, date('Y-m-d 00:00:00')]);
            return (int) $st->fetchColumn();
        };
        $before = $cnt();
        $pdo->prepare('INSERT INTO ka_att_denied (username, net, what, created_at) VALUES (?, ?, ?, ?)')->execute([$username, $net, $what, date('Y-m-d H:i:s')]);
        if ($before === 1 && $cnt() === 2) {
            Security::notifyAdmins('clock', 'Nhiều người không ' . $what . ' được vì CRM không nhận ra wifi (mạng ' . $net . '). Nếu họ đang ở công ty thì nhà mạng đã đổi địa chỉ: nhờ quản lý ở công ty mở Chấm công › Wifi công ty và lưu lại mạng.', url('cham-cong') . '#wifi');
        }
        return 'Chưa ' . $what . ' được: bạn chưa dùng wifi công ty. Kết nối wifi công ty (tắt 4G/5G và VPN) rồi bấm lại. Đi công tác thì nhờ quản lý bù giờ.';
    }

    /** Lưu mạng đang dùng làm wifi công ty. Trả về lỗi hoặc null. */
    public static function add(string $label): ?string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $net = self::current();
        // IP nội bộ hoặc đi qua Cloudflare: mọi khách đều chung IP này, lưu vào là ai cũng chấm công được.
        if ($net === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || !empty($_SERVER['HTTP_CF_RAY'])) {
            return 'Máy chủ không thấy được địa chỉ mạng thật của bạn nên chưa lưu được. Báo người quản trị máy chủ kiểm tra proxy.';
        }
        $c = self::conf();
        if (in_array($net, array_column($c['nets'], 'net'), true)) {
            return 'Mạng này đã được lưu rồi.';
        }
        if (count($c['nets']) >= self::MAX) {
            return 'Tối đa ' . self::MAX . ' mạng. Xoá mạng cũ không dùng nữa trước.';
        }
        $label = trim(mb_substr($label, 0, 60)) ?: 'Wifi công ty';
        $me = (string) Perm::me()['username'];
        $c['nets'][] = ['net' => $net, 'label' => $label, 'by' => $me, 'at' => date('Y-m-d H:i:s')];
        self::save($c);
        self::changed('Thêm wifi công ty "' . $label . '" (mạng ' . $net . ')', $me);
        return null;
    }

    public static function remove(string $net): bool
    {
        $c = self::conf();
        $left = array_values(array_filter($c['nets'], static fn ($n) => $n['net'] !== $net));
        if (count($left) === count($c['nets'])) {
            return false;
        }
        self::save(['on' => $c['on'], 'nets' => $left]);
        self::changed('Xoá wifi công ty (mạng ' . $net . ')' . ($left ? '' : ', không còn mạng nào nên chấm công tạm không giới hạn wifi'), (string) Perm::me()['username']);
        return true;
    }

    public static function toggle(bool $on): void
    {
        self::save(['on' => $on] + self::conf());
        self::changed($on ? 'Bật bắt buộc wifi công ty khi chấm công' : 'Tắt bắt buộc wifi công ty khi chấm công', (string) Perm::me()['username']);
    }

    /** Mọi thay đổi đều vào nhật ký và báo các quản trị khác. */
    private static function changed(string $what, string $me): void
    {
        Records::log('sua', 'cham-cong', 0, $what);
        foreach (Security::admins() as $a) {
            if ($a !== $me) {
                Notify::send($a, 'clock', (Users::names()[$me] ?? $me) . ': ' . $what, url('cham-cong') . '#wifi');
            }
        }
    }

    /** Lần bị chặn 7 ngày gần đây (mỗi người, mỗi mạng, mỗi ngày 1 dòng). */
    public static function denied(int $limit = 10): array
    {
        $st = self::db()->prepare('SELECT username, net, MAX(created_at) AS last_at, COUNT(*) AS n FROM ka_att_denied WHERE created_at >= ?
            GROUP BY username, net, DATE(created_at) ORDER BY MAX(created_at) DESC LIMIT ' . max(1, $limit));
        $st->execute([date('Y-m-d H:i:s', time() - 7 * 86400)]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}

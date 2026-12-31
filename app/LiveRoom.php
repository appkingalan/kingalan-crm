<?php
declare(strict_types=1);

/**
 * Phòng Live: người live, đăng ký lịch theo khung giờ, bấm Bắt đầu / Kết thúc phiên, đơn + doanh thu tự tính từ đơn sàn
 * đã đồng bộ (TikTok Shop / Shopee) trong giờ live của kênh, báo cáo thu nhập (giờ × lương + doanh thu × hoa hồng),
 * quy định và vi phạm đội live. Số liệu đơn KHÔNG lưu cứng: mỗi lần xem tính lại từ bảng đơn sàn, nên lần sau đồng bộ
 * sàn (đơn mới, đơn huỷ) báo cáo tự cập nhật.
 */
final class LiveRoom
{
    /** Khung giờ mặc định (phút tính từ 0h, kết thúc có thể quá 24h = sang ngày sau). */
    public const SLOTS = [[480, 660], [660, 840], [840, 1020], [1020, 1200], [1200, 1380], [1380, 1560]];
    private const NOT_REV = ['tiktok' => ['UNPAID', 'CANCELLED'], 'shopee' => ['UNPAID', 'CANCELLED', 'IN_CANCEL']];
    private const CANCEL = ['tiktok' => ['CANCELLED'], 'shopee' => ['CANCELLED', 'IN_CANCEL']];
    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!$pdo) {
            throw new RuntimeException('Chưa kết nối CSDL.');
        }
        if (!self::$ready) {
            self::$ready = true;
            $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_live_hosts (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                username VARCHAR(60) NULL,
                phone VARCHAR(30) NOT NULL DEFAULT '',
                wage_hour INT UNSIGNED NOT NULL DEFAULT 0,
                commission_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
                photo VARCHAR(120) NOT NULL DEFAULT '',
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_user (username)
            ) $t");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_live_shifts (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                host_id INT UNSIGNED NOT NULL,
                live_date DATE NOT NULL,
                start_min SMALLINT UNSIGNED NOT NULL,
                end_min SMALLINT UNSIGNED NOT NULL,
                created_by VARCHAR(60) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_slot (live_date, start_min),
                KEY idx_host (host_id)
            ) $t");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_live_runs (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                host_id INT UNSIGNED NOT NULL,
                kind VARCHAR(10) NOT NULL DEFAULT 'auto',
                channel VARCHAR(80) NOT NULL DEFAULT '',
                started_at INT UNSIGNED NOT NULL,
                ended_at INT UNSIGNED NULL,
                wage_hour INT UNSIGNED NOT NULL DEFAULT 0,
                commission_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
                m_tiktok_orders INT UNSIGNED NOT NULL DEFAULT 0,
                m_tiktok_revenue DECIMAL(15,2) NOT NULL DEFAULT 0,
                m_shopee_orders INT UNSIGNED NOT NULL DEFAULT 0,
                m_shopee_revenue DECIMAL(15,2) NOT NULL DEFAULT 0,
                note VARCHAR(500) NOT NULL DEFAULT '',
                created_by VARCHAR(60) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                deleted_at DATETIME NULL,
                KEY idx_start (started_at),
                KEY idx_host (host_id)
            ) $t");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_live_rules (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(190) NOT NULL,
                body TEXT NULL,
                fine INT UNSIGNED NOT NULL DEFAULT 0,
                sort INT NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                updated_by VARCHAR(60) NOT NULL DEFAULT '',
                deleted_at DATETIME NULL
            ) $t");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_live_violations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                host_id INT UNSIGNED NOT NULL,
                rule_id INT UNSIGNED NULL,
                vdate DATE NOT NULL,
                fine INT UNSIGNED NOT NULL DEFAULT 0,
                note VARCHAR(500) NOT NULL DEFAULT '',
                created_by VARCHAR(60) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                deleted_at DATETIME NULL,
                KEY idx_date (vdate)
            ) $t");
        }
        return $pdo;
    }

    private static function q(string $sql, array $p = []): array
    {
        $st = self::db()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Truy vấn đọc cho giao diện (bảng Phòng Live). */
    public static function q2(string $sql, array $p = []): array
    {
        return self::q($sql, $p);
    }

    private static function x(string $sql, array $p = []): int
    {
        $st = self::db()->prepare($sql);
        $st->execute($p);
        return $st->rowCount();
    }

    // ---------- Người live ----------

    /** @return array<int,array> id => host */
    public static function hosts(bool $activeOnly = false): array
    {
        $out = [];
        foreach (self::q('SELECT * FROM ka_live_hosts' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY active DESC, name') as $h) {
            $out[(int) $h['id']] = $h;
        }
        return $out;
    }

    public static function host(int $id): ?array
    {
        return self::q('SELECT * FROM ka_live_hosts WHERE id = ?', [$id])[0] ?? null;
    }

    /** Người live gắn với tài khoản đang đăng nhập (nếu có). */
    public static function myHost(): ?array
    {
        $u = (string) (Perm::me()['username'] ?? '');
        return $u === '' ? null : (self::q('SELECT * FROM ka_live_hosts WHERE username = ? AND active = 1 ORDER BY id LIMIT 1', [$u])[0] ?? null);
    }

    /** Tài khoản này đang là người live. */
    public static function isHost(string $username): bool
    {
        return $username !== '' && self::q('SELECT 1 FROM ka_live_hosts WHERE username = ? AND active = 1 LIMIT 1', [$username]) !== [];
    }

    /** Quản lý: mọi người live. Nhân viên: chỉ người live gắn với tài khoản mình. */
    public static function canAct(int $hostId): bool
    {
        if (Perm::managesLive()) {
            return true;
        }
        $me = self::myHost();
        return $me !== null && (int) $me['id'] === $hostId;
    }

    public static function saveHost(array $in, int $id = 0): int
    {
        $name = trim(mb_substr((string) ($in['name'] ?? ''), 0, 120));
        if ($name === '') {
            throw new InvalidArgumentException('Nhập tên người live.');
        }
        $user = trim((string) ($in['username'] ?? ''));
        if ($user !== '' && !isset(Users::names()[$user])) {
            throw new InvalidArgumentException('Tài khoản đăng nhập không tồn tại.');
        }
        $vals = [$name, $user === '' ? null : $user, mb_substr(trim((string) ($in['phone'] ?? '')), 0, 30),
            max(0, (int) preg_replace('/\D/', '', (string) ($in['wage_hour'] ?? '0'))),
            max(0, min(100, (float) str_replace(',', '.', (string) ($in['commission_pct'] ?? '0')))),
            empty($in['inactive']) ? 1 : 0];
        if ($id > 0) {
            self::x('UPDATE ka_live_hosts SET name = ?, username = ?, phone = ?, wage_hour = ?, commission_pct = ?, active = ? WHERE id = ?', [...$vals, $id]);
            Records::log('update', 'live_hosts', $id, 'Sửa người live ' . $name . ' (lương ' . $vals[3] . 'đ/giờ, hoa hồng ' . $vals[4] . '%)');
            return $id;
        }
        self::x('INSERT INTO ka_live_hosts (name, username, phone, wage_hour, commission_pct, active) VALUES (?, ?, ?, ?, ?, ?)', $vals);
        $id = (int) self::db()->lastInsertId();
        Records::log('create', 'live_hosts', $id, 'Thêm người live ' . $name);
        return $id;
    }

    public static function photoDir(): string
    {
        return Records::uploadDir() . '/live-hosts';
    }

    /** Lưu ảnh người live (jpg/png/webp ≤ 4 MB). */
    public static function savePhoto(int $id, array $up): void
    {
        if (($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $up['tmp_name'])) {
            throw new InvalidArgumentException('Chưa chọn ảnh.');
        }
        if ((int) $up['size'] > 4 * 1024 * 1024) {
            throw new InvalidArgumentException('Ảnh tối đa 4 MB.');
        }
        $info = @getimagesize((string) $up['tmp_name']);
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
        if (!$ext) {
            throw new InvalidArgumentException('Chỉ nhận ảnh JPG, PNG hoặc WEBP.');
        }
        $dir = self::photoDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $f = $id . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file((string) $up['tmp_name'], $dir . '/' . $f)) {
            throw new RuntimeException('Không lưu được ảnh trên máy chủ.');
        }
        @chmod($dir . '/' . $f, 0664);
        $old = (string) (self::host($id)['photo'] ?? '');
        self::x('UPDATE ka_live_hosts SET photo = ? WHERE id = ?', [$f, $id]);
        if ($old !== '' && preg_match('/^[\w.-]+$/', $old)) {
            @unlink($dir . '/' . $old);
        }
        Records::log('update', 'live_hosts', $id, 'Đổi ảnh người live');
    }

    /** Ảnh người live: ảnh riêng > ảnh đại diện tài khoản > chữ cái đầu. */
    public static function avatar(?array $h, string $class = 'lr-av'): string
    {
        if (!$h) {
            return '<span class="' . e($class) . '">?</span>';
        }
        if ((string) $h['photo'] !== '') {
            return '<span class="' . e($class) . ' has-img"><img src="' . e(url('phong-live-anh', ['id' => $h['id'], 'v' => substr(md5((string) $h['photo']), 0, 6)])) . '" alt="" loading="lazy"></span>';
        }
        $parts = preg_split('/\s+/u', trim((string) $h['name'])) ?: ['?'];
        $ini = mb_strtoupper(mb_substr((string) end($parts), 0, 1));
        return Avatar::html($h['username'] ?: null, $ini, $class);
    }

    // ---------- Khung giờ + lịch ----------

    /** @return list<array{0:int,1:int}> */
    public static function slots(): array
    {
        $s = json_decode((string) Settings::get('live_slots'), true);
        return is_array($s) && $s ? array_map(static fn ($x) => [(int) $x[0], (int) $x[1]], $s) : self::SLOTS;
    }

    /** "08:00-11:00, 11:00-14:00" => khung giờ. Kết thúc nhỏ hơn bắt đầu = qua đêm. */
    public static function parseSlots(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\n,;]+/', $text) ?: [] as $part) {
            if (!preg_match('/^\s*(\d{1,2})(?:[:hH](\d{2})?)?\s*[-–]\s*(\d{1,2})(?:[:hH](\d{2})?)?\s*$/u', $part, $m)) {
                if (trim($part) !== '') {
                    throw new InvalidArgumentException('Không hiểu khung giờ "' . trim($part) . '". Ghi dạng 08:00-11:00.');
                }
                continue;
            }
            [$a, $b] = [(int) $m[1] * 60 + (int) ($m[2] ?? 0), (int) $m[3] * 60 + (int) ($m[4] ?? 0)];
            if ($a >= 1440 || $b > 1440) {
                throw new InvalidArgumentException('Giờ phải từ 0 đến 24.');
            }
            if ($b <= $a) {
                $b += 1440;
            }
            if ($b - $a > 720) {
                throw new InvalidArgumentException('Một khung giờ tối đa 12 tiếng.');
            }
            $out[] = [$a, $b];
        }
        usort($out, static fn ($x, $y) => $x[0] <=> $y[0]);
        if (!$out) {
            throw new InvalidArgumentException('Nhập ít nhất 1 khung giờ.');
        }
        return $out;
    }

    public static function hm(int $min): string
    {
        return sprintf('%02d:%02d', intdiv($min, 60) % 24, $min % 60);
    }

    public static function slotLabel(int $a, int $b): string
    {
        $h = static fn (int $m) => sprintf('%02dh', intdiv($m, 60) % 24) . ($m % 60 ? sprintf('%02d', $m % 60) : '');
        return $h($a) . ' – ' . $h($b);
    }

    /** Đăng ký 1 ca. Nhân viên chỉ đăng ký cho chính mình; 1 khung giờ / ngày chỉ 1 người. */
    public static function register(int $hostId, string $date, int $start, int $end): int
    {
        $h = self::host($hostId);
        if (!$h || !$h['active']) {
            throw new InvalidArgumentException('Chọn người live.');
        }
        if (!self::canAct($hostId)) {
            throw new InvalidArgumentException('Bạn chỉ đăng ký được lịch cho chính mình.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
            throw new InvalidArgumentException('Ngày live không hợp lệ.');
        }
        if (!Perm::managesLive() && $date < date('Y-m-d')) {
            throw new InvalidArgumentException('Không đăng ký được ngày đã qua.');
        }
        if ($end <= $start || $end - $start > 720 || $start >= 1440) {
            throw new InvalidArgumentException('Khung giờ không hợp lệ.');
        }
        foreach (self::q('SELECT s.*, h.name FROM ka_live_shifts s LEFT JOIN ka_live_hosts h ON h.id = s.host_id WHERE live_date = ?', [$date]) as $s) {
            if ($start < (int) $s['end_min'] && $end > (int) $s['start_min']) {
                throw new InvalidArgumentException('Khung ' . self::slotLabel((int) $s['start_min'], (int) $s['end_min']) . ' ngày ' . date('d/m', strtotime($date)) . ' đã có ' . ($s['name'] ?? 'người khác') . ' đăng ký.');
            }
        }
        self::x('INSERT INTO ka_live_shifts (host_id, live_date, start_min, end_min, created_by) VALUES (?, ?, ?, ?, ?)', [$hostId, $date, $start, $end, Perm::me()['username'] ?? '']);
        $id = (int) self::db()->lastInsertId();
        Records::log('create', 'live_shifts', $id, 'Đăng ký live ' . $h['name'] . ' ' . date('d/m', strtotime($date)) . ' ' . self::slotLabel($start, $end));
        return $id;
    }

    public static function unregister(int $id): void
    {
        $s = self::q('SELECT s.*, h.name FROM ka_live_shifts s LEFT JOIN ka_live_hosts h ON h.id = s.host_id WHERE s.id = ?', [$id])[0] ?? null;
        if (!$s) {
            throw new InvalidArgumentException('Không tìm thấy ca.');
        }
        if (!self::canAct((int) $s['host_id'])) {
            throw new InvalidArgumentException('Bạn chỉ huỷ được ca của chính mình.');
        }
        if (!Perm::managesLive() && $s['live_date'] < date('Y-m-d')) {
            throw new InvalidArgumentException('Ca đã qua, nhờ quản lý chỉnh.');
        }
        self::x('DELETE FROM ka_live_shifts WHERE id = ?', [$id]);
        Records::log('delete', 'live_shifts', $id, 'Huỷ ca live ' . ($s['name'] ?? '') . ' ' . date('d/m', strtotime($s['live_date'])) . ' ' . self::slotLabel((int) $s['start_min'], (int) $s['end_min']));
    }

    /** Lịch 1 tuần (thứ 2 → CN) chứa ngày $monday. */
    public static function week(string $monday): array
    {
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[] = date('Y-m-d', strtotime($monday . " +$i day"));
        }
        $rows = self::q('SELECT * FROM ka_live_shifts WHERE live_date BETWEEN ? AND ? ORDER BY live_date, start_min', [$days[0], $days[6]]);
        $slots = self::slots();
        $grid = [];
        $extra = [];
        $total = 0;
        foreach ($rows as $r) {
            $k = $r['start_min'] . '-' . $r['end_min'];
            $total += (int) $r['end_min'] - (int) $r['start_min'];
            $isSlot = in_array([(int) $r['start_min'], (int) $r['end_min']], $slots, true);
            if ($isSlot) {
                $grid[$k][$r['live_date']] = $r;
            } else {
                $extra[$r['live_date']][] = $r;
            }
        }
        $perDay = array_fill_keys($days, 0);
        foreach ($rows as $r) {
            $perDay[$r['live_date']] += (int) $r['end_min'] - (int) $r['start_min'];
        }
        return ['days' => $days, 'slots' => $slots, 'grid' => $grid, 'extra' => $extra, 'per_day' => $perDay, 'total_min' => $total, 'rows' => $rows];
    }

    /** Ca đăng ký của người live vào lúc $ts (để bắt đầu phiên đúng ca). */
    public static function shiftAt(int $hostId, int $ts): ?array
    {
        foreach ([date('Y-m-d', $ts), date('Y-m-d', $ts - 86400)] as $i => $d) {
            $m = (int) date('G', $ts) * 60 + (int) date('i', $ts) + ($i ? 1440 : 0);
            foreach (self::q('SELECT * FROM ka_live_shifts WHERE host_id = ? AND live_date = ?', [$hostId, $d]) as $s) {
                if ($m >= (int) $s['start_min'] - 30 && $m < (int) $s['end_min']) {
                    return $s;
                }
            }
        }
        return null;
    }

    // ---------- Xem live (mở cửa sổ riêng, hình đi thẳng từ TikTok về máy người xem) ----------

    /**
     * Trang "Bán hàng qua LIVE" trong Seller Center, từ đây vào "Trình quản lý LIVE" (LIVE Dashboard).
     * Không trỏ thẳng shop.tiktok.com/streamer: máy chưa đăng nhập kênh TikTok sẽ bị chuyển sang trang giới thiệu của Mỹ.
     */
    public const LIVE_MANAGER_URL = 'https://seller-vn.tiktok.com/live-selling';

    /** Đọc danh sách tài khoản TikTok từ chữ nhập: @ten, ten hoặc link tiktok.com/@ten, cách nhau bằng dấu phẩy / xuống dòng. */
    public static function parseWatch(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) as $t) {
            $h = preg_match('~^(?:https?://)?(?:www\.|m\.)?tiktok\.com/@([^/?#]+)~i', $t, $m) ? $m[1] : ltrim($t, '@');
            if (!preg_match('/^[A-Za-z0-9_.]{2,24}$/', $h)) {
                throw new InvalidArgumentException('Tài khoản TikTok không hợp lệ: ' . mb_substr($t, 0, 60) . '. Nhập dạng @tentaikhoan hoặc link trang TikTok.');
            }
            $out[strtolower($h)] = strtolower($h);
        }
        if (count($out) > 12) {
            throw new InvalidArgumentException('Tối đa 12 tài khoản.');
        }
        return array_values($out);
    }

    /** Tài khoản để bấm Xem live: quản lý đã cài, chưa cài thì lấy các tài khoản shop đã live 90 ngày qua. */
    public static function watchAccounts(): array
    {
        $s = json_decode((string) Settings::get('live_watch', ''), true);
        if (is_array($s) && $s) {
            return $s;
        }
        try {
            $names = array_unique(array_map(static fn ($r) => strtolower((string) $r['username']), TikTokLive::recent(90)));
        } catch (Throwable) {
            return [];
        }
        return array_slice(array_values(array_filter($names, static fn ($u) => (bool) preg_match('/^[a-z0-9_.]{2,24}$/', $u))), 0, 12);
    }

    /**
     * Tài khoản TikTok của công ty (chữ thường): tài khoản xem live quản lý đã cài + danh sách Kênh aff của công ty.
     * TikTok trả cả phiên live của KOC bên ngoài có gắn sản phẩm shop, nên phải lọc trước khi tính cho người live của mình.
     */
    public static function ownAccounts(): array
    {
        $s = json_decode((string) Settings::get('live_watch', ''), true);
        $out = is_array($s) ? array_map(static fn ($u) => strtolower((string) $u), $s) : [];
        try {
            foreach (Records::query('SELECT username FROM ka_aff_channels') as $r) {
                $out[] = strtolower(ltrim((string) $r['username'], '@'));
            }
        } catch (Throwable) { // chưa có bảng Kênh aff
        }
        return array_values(array_unique(array_filter($out)));
    }

    public static function watchUrl(string $handle): string
    {
        return 'https://www.tiktok.com/@' . rawurlencode($handle) . '/live';
    }

    // ---------- Kênh tính doanh thu ----------

    /** Kênh = shop đã kết nối: ['tiktok:<shop_id>' => 'TikTok · Tên shop', ...]. */
    public static function channels(): array
    {
        $out = [];
        foreach (['tiktok' => 'SELECT shop_id, shop_name FROM tiktok_shops', 'shopee' => 'SELECT shop_id, shop_name FROM shopee_shops'] as $p => $sql) {
            try {
                foreach (Records::query($sql) as $r) {
                    $out[$p . ':' . $r['shop_id']] = ($p === 'tiktok' ? 'TikTok' : 'Shopee') . ' · ' . ($r['shop_name'] ?: $r['shop_id']);
                }
            } catch (Throwable) {
            }
        }
        return $out;
    }

    public static function defaultChannel(): string
    {
        $ch = self::channels();
        $c = (string) Settings::get('live_channel', '');
        return isset($ch[$c]) ? $c : (string) (array_key_first($ch) ?? '');
    }

    public static function channelName(string $c): string
    {
        return self::channels()[$c] ?? ($c === '' ? 'Chưa chọn kênh' : $c);
    }

    // ---------- Phiên live ----------

    public static function active(?int $hostId = null): array
    {
        return self::q('SELECT * FROM ka_live_runs WHERE kind = \'auto\' AND ended_at IS NULL AND deleted_at IS NULL' . ($hostId ? ' AND host_id = ' . (int) $hostId : '') . ' ORDER BY started_at');
    }

    public static function run(int $id): ?array
    {
        return self::q('SELECT * FROM ka_live_runs WHERE id = ? AND deleted_at IS NULL', [$id])[0] ?? null;
    }

    public static function start(int $hostId, string $channel): int
    {
        $h = self::host($hostId);
        if (!$h || !$h['active']) {
            throw new InvalidArgumentException('Chọn người live.');
        }
        if (!self::canAct($hostId)) {
            throw new InvalidArgumentException('Bạn chỉ bắt đầu được phiên live của chính mình.');
        }
        if ($channel === '' || !isset(self::channels()[$channel])) {
            throw new InvalidArgumentException('Chưa có kênh tính doanh thu. Kết nối shop TikTok / Shopee trước, rồi chọn kênh.');
        }
        if (self::active($hostId)) {
            throw new InvalidArgumentException($h['name'] . ' đang có phiên live chưa kết thúc.');
        }
        foreach (self::active() as $r) {
            if ($r['channel'] === $channel) {
                $o = self::host((int) $r['host_id']);
                throw new InvalidArgumentException('Kênh này đang có ' . ($o['name'] ?? 'người khác') . ' live (từ ' . date('H:i', (int) $r['started_at']) . '). Kết thúc phiên đó trước để không tính trùng đơn.');
            }
        }
        self::x('INSERT INTO ka_live_runs (host_id, kind, channel, started_at, wage_hour, commission_pct, created_by) VALUES (?, \'auto\', ?, ?, ?, ?, ?)',
            [$hostId, $channel, time(), (int) $h['wage_hour'], (float) $h['commission_pct'], Perm::me()['username'] ?? '']);
        $id = (int) self::db()->lastInsertId();
        Records::log('create', 'live_runs', $id, 'Bắt đầu live: ' . $h['name'] . ' · ' . self::channelName($channel));
        return $id;
    }

    public static function stop(int $runId): array
    {
        $r = self::run($runId);
        if (!$r || $r['ended_at'] !== null) {
            throw new InvalidArgumentException('Phiên live đã kết thúc hoặc không tồn tại.');
        }
        if (!self::canAct((int) $r['host_id'])) {
            throw new InvalidArgumentException('Bạn chỉ kết thúc được phiên live của chính mình.');
        }
        self::x('UPDATE ka_live_runs SET ended_at = ? WHERE id = ? AND ended_at IS NULL', [max(time(), (int) $r['started_at'] + 1), $runId]);
        $r = self::run($runId);
        $m = self::metrics($r);
        $h = self::host((int) $r['host_id']);
        Records::log('update', 'live_runs', $runId, 'Kết thúc live: ' . ($h['name'] ?? '') . ' · ' . self::dur((int) $r['ended_at'] - (int) $r['started_at']) . ' · ' . $m['orders'] . ' đơn');
        return $m;
    }

    /** Báo cáo thủ công (live Shopee / Facebook / kênh chưa kết nối, hoặc bổ sung số liệu). */
    public static function saveManual(array $in, int $id = 0): int
    {
        $hostId = (int) ($in['host_id'] ?? 0);
        $h = self::host($hostId);
        if (!$h) {
            throw new InvalidArgumentException('Chọn người live.');
        }
        if (!self::canAct($hostId)) {
            throw new InvalidArgumentException('Bạn chỉ báo cáo được phiên của chính mình.');
        }
        $date = (string) ($in['date'] ?? '');
        $a = strtotime($date . ' ' . ($in['from'] ?? ''));
        $b = strtotime($date . ' ' . ($in['to'] ?? ''));
        if (!$a || !$b) {
            throw new InvalidArgumentException('Nhập ngày, giờ bắt đầu và giờ kết thúc.');
        }
        if ($b <= $a) {
            $b += 86400;
        }
        if ($b - $a > 12 * 3600) {
            throw new InvalidArgumentException('Một phiên tối đa 12 tiếng.');
        }
        if ($b > time() + 600) {
            throw new InvalidArgumentException('Chỉ báo cáo phiên đã diễn ra.');
        }
        $n = static fn (string $k) => max(0, (int) preg_replace('/\D/', '', (string) ($in[$k] ?? '0')));
        $vals = [$hostId, $a, $b, $n('tt_orders'), $n('tt_revenue'), $n('sp_orders'), $n('sp_revenue'), mb_substr(trim((string) ($in['note'] ?? '')), 0, 500)];
        if ($id > 0) {
            $old = self::run($id);
            if (!$old || !self::canAct((int) $old['host_id'])) {
                throw new InvalidArgumentException('Không sửa được báo cáo này.');
            }
            if ($old['kind'] !== 'manual') {
                throw new InvalidArgumentException('Phiên tự động không sửa số đơn tay được.');
            }
            self::x('UPDATE ka_live_runs SET host_id = ?, started_at = ?, ended_at = ?, m_tiktok_orders = ?, m_tiktok_revenue = ?, m_shopee_orders = ?, m_shopee_revenue = ?, note = ? WHERE id = ?', [...$vals, $id]);
            Records::log('update', 'live_runs', $id, 'Sửa báo cáo live thủ công ' . $h['name']);
            return $id;
        }
        self::x('INSERT INTO ka_live_runs (host_id, kind, started_at, ended_at, m_tiktok_orders, m_tiktok_revenue, m_shopee_orders, m_shopee_revenue, note, wage_hour, commission_pct, created_by)
            VALUES (?, \'manual\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$vals, (int) $h['wage_hour'], (float) $h['commission_pct'], Perm::me()['username'] ?? '']);
        $id = (int) self::db()->lastInsertId();
        Records::log('create', 'live_runs', $id, 'Báo cáo live thủ công ' . $h['name'] . ' ' . date('d/m H:i', $a));
        return $id;
    }

    /** Quản lý sửa giờ / kênh / lương phiên tự động (VD quên bấm kết thúc). */
    public static function editAuto(int $id, array $in): void
    {
        $r = self::run($id);
        if (!$r || $r['kind'] !== 'auto') {
            throw new InvalidArgumentException('Không tìm thấy phiên.');
        }
        if (!Perm::managesLive()) {
            throw new InvalidArgumentException('Chỉ quản lý sửa được phiên tự động.');
        }
        $date = (string) ($in['date'] ?? date('Y-m-d', (int) $r['started_at']));
        $a = strtotime($date . ' ' . ($in['from'] ?? ''));
        $b = $r['ended_at'] === null && ($in['to'] ?? '') === '' ? null : strtotime($date . ' ' . ($in['to'] ?? ''));
        if (!$a || $b === false) {
            throw new InvalidArgumentException('Giờ không hợp lệ.');
        }
        if ($b !== null && $b <= $a) {
            $b += 86400;
        }
        if ($b !== null && $b - $a > 12 * 3600) {
            throw new InvalidArgumentException('Một phiên tối đa 12 tiếng.');
        }
        $ch = (string) ($in['channel'] ?? $r['channel']);
        if (!isset(self::channels()[$ch])) {
            $ch = $r['channel'];
        }
        $wage = max(0, (int) preg_replace('/\D/', '', (string) ($in['wage_hour'] ?? $r['wage_hour'])));
        $pct = max(0, min(100, (float) str_replace(',', '.', (string) ($in['commission_pct'] ?? $r['commission_pct']))));
        self::x('UPDATE ka_live_runs SET started_at = ?, ended_at = ?, channel = ?, wage_hour = ?, commission_pct = ?, note = ? WHERE id = ?',
            [$a, $b, $ch, $wage, $pct, mb_substr(trim((string) ($in['note'] ?? $r['note'])), 0, 500), $id]);
        Records::log('update', 'live_runs', $id, 'Sửa phiên live ' . date('d/m H:i', $a) . '–' . ($b ? date('H:i', $b) : '…') . ', lương ' . $wage . 'đ/giờ, hoa hồng ' . $pct . '%');
    }

    public static function deleteRun(int $id): void
    {
        $r = self::run($id);
        if (!$r) {
            throw new InvalidArgumentException('Không tìm thấy phiên.');
        }
        if (!Perm::managesLive() && !($r['kind'] === 'manual' && self::canAct((int) $r['host_id']) && $r['created_by'] === (Perm::me()['username'] ?? ''))) {
            throw new InvalidArgumentException('Chỉ quản lý xoá được phiên live.');
        }
        self::x('UPDATE ka_live_runs SET deleted_at = NOW() WHERE id = ?', [$id]);
        Records::log('delete', 'live_runs', $id, 'Xoá phiên live ' . date('d/m H:i', (int) $r['started_at']));
    }

    /**
     * Đang có phiên live trên kênh TikTok: kéo đơn mới của shop đó tối đa 2 phút / lần (chạy nền sau khi trả trang),
     * để số đơn / doanh thu phiên gần thời gian thực thay vì chờ lượt đồng bộ đầy đủ 10 phút.
     */
    public static function quickSync(): void
    {
        if (!function_exists('fastcgi_finish_request') || (int) Settings::get('live_quick_at', '0') > time() - 120) {
            return;
        }
        $shops = [];
        foreach (self::active() as $r) {
            if (preg_match('/^tiktok:(.+)$/', (string) $r['channel'], $m)) {
                $shops[$m[1]] = true;
            }
        }
        if (!$shops || !TikTokShop::configured()) {
            return;
        }
        Settings::set('live_quick_at', (string) time());
        register_shutdown_function(static function () use ($shops): void {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close(); // không khoá các trang khác của người này
            }
            @fastcgi_finish_request();
            ignore_user_abort(true);
            $pdo = Records::pdo();
            if (!$pdo || (int) $pdo->query("SELECT GET_LOCK('ka_tiktok_sync', 0)")->fetchColumn() !== 1) {
                return; // lượt đồng bộ đầy đủ đang chạy: nó cũng kéo đơn
            }
            try {
                foreach (array_keys($shops) as $id) {
                    TikTokShop::syncOrdersQuick((string) $id, 25);
                }
            } catch (Throwable $e) {
                error_log('Live quick sync: ' . $e->getMessage());
            } finally {
                $pdo->query("SELECT RELEASE_LOCK('ka_tiktok_sync')");
            }
        });
    }

    /** Giờ bắt đầu thật (timestamp) của 1 ca đăng ký. */
    public static function shiftTs(array $s): array
    {
        $base = strtotime($s['live_date'] . ' 00:00:00');
        return [$base + (int) $s['start_min'] * 60, $base + (int) $s['end_min'] * 60];
    }

    /** Phiên bắt đầu trễ so với ca đăng ký: số phút trễ (0 = đúng giờ / không có ca). */
    public static function lateMin(array $r): int
    {
        $s = self::shiftAt((int) $r['host_id'], (int) $r['started_at']);
        if (!$s) {
            return 0;
        }
        $late = intdiv((int) $r['started_at'] - self::shiftTs($s)[0], 60);
        return $late >= 5 ? $late : 0;
    }

    /**
     * Chạy theo cron 10 phút / lần: nhắc người live trước ca 40 phút, báo quản lý khi ca đã bắt đầu 10 phút mà chưa ai bấm
     * Bắt đầu, nhắc bấm Kết thúc khi phiên chạy quá giờ ca 45 phút (hoặc quá 6 tiếng không có ca). Mỗi việc nhắc 1 lần.
     */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        self::db();
        $done = json_decode((string) Settings::get('live_nhac', ''), true) ?: [];
        $done = array_filter($done, static fn ($t) => $t > $now - 3 * 86400);
        $mgrs = array_column(Records::query("SELECT username FROM users WHERE level IN ('admin', 'manager') AND active = 1"), 'username');
        $hosts = self::hosts();
        $sent = [];
        $notify = static function (array $users, string $key, string $msg, string $icon) use (&$done, &$sent, $now): void {
            if (isset($done[$key])) {
                return;
            }
            $done[$key] = $now;
            foreach (array_unique(array_filter($users)) as $u) {
                try {
                    Notify::send((string) $u, $icon, $msg, url('phong-live'));
                } catch (Throwable) {
                }
            }
            $sent[] = $msg;
        };
        $shifts = self::q('SELECT * FROM ka_live_shifts WHERE live_date BETWEEN ? AND ?', [date('Y-m-d', $now - 86400), date('Y-m-d', $now + 86400)]);
        foreach ($shifts as $s) {
            $h = $hosts[(int) $s['host_id']] ?? null;
            if (!$h || !$h['active']) {
                continue;
            }
            [$a, $b] = self::shiftTs($s);
            $label = $h['name'] . ' · ca ' . self::slotLabel((int) $s['start_min'], (int) $s['end_min']) . ' ' . date('d/m', $a);
            if ($a > $now && $a - $now <= 40 * 60) {
                $notify([(string) $h['username']], 'nhac-' . $s['id'], 'Sắp tới ca live của bạn: ' . $label . '. Nhớ có mặt trước giờ và bấm Bắt đầu live.', 'clock');
            }
            if ($now >= $a + 600 && $now < $b) {
                $started = (int) (self::q('SELECT COUNT(*) c FROM ka_live_runs WHERE host_id = ? AND deleted_at IS NULL AND started_at >= ? AND started_at < ?', [(int) $h['id'], $a - 1800, $b])[0]['c'] ?? 0);
                if (!$started) {
                    $notify(array_merge($mgrs, [(string) $h['username']]), 'tre-' . $s['id'], 'Chưa bắt đầu live: ' . $label . ' (đã quá giờ ' . intdiv($now - $a, 60) . ' phút).', 'shield');
                }
            }
        }
        foreach (self::active() as $r) {
            $h = $hosts[(int) $r['host_id']] ?? null;
            $s = self::shiftAt((int) $r['host_id'], (int) $r['started_at']);
            $over = $s ? $now - self::shiftTs($s)[1] > 45 * 60 : $now - (int) $r['started_at'] > 6 * 3600;
            if ($over) {
                $notify(array_merge($mgrs, [(string) ($h['username'] ?? '')]), 'quen-' . $r['id'], 'Phiên live của ' . ($h['name'] ?? '?') . ' bắt đầu ' . date('H:i d/m', (int) $r['started_at']) . ' vẫn chưa bấm Kết thúc. Nếu đã xuống live, bấm Kết thúc hoặc quản lý sửa giờ ở Báo cáo phiên.', 'clock');
            }
        }
        // Tổng kết phiên live hôm qua gửi quản lý, 8h–12h sáng (một lần / ngày, chỉ khi hôm qua có phiên)
        $hr = (int) date('G', $now);
        $y = date('Y-m-d', $now - 86400);
        if ($hr >= 8 && $hr < 12 && !isset($done['tong-' . $y])) {
            $runs = array_filter(self::runs($y, $y), static fn ($r) => $r['ended_at'] !== null);
            if ($runs) {
                $g = self::byHost($runs);
                $sec = array_sum(array_column($g, 'sec'));
                $rev = array_sum(array_column($g, 'rev'));
                $ord = array_sum(array_column($g, 'orders'));
                $best = $g[0] ?? null;
                $bn = $best ? ($hosts[$best['host_id']]['name'] ?? '?') : '';
                $msg = 'Tổng kết live ' . date('d/m', $now - 86400) . ': ' . count($runs) . ' phiên, ' . self::dur($sec) . ', ' . num($ord) . ' đơn, '
                    . money_short($rev) . ($best && $best['rev'] > 0 ? '. Hiệu quả nhất: ' . $bn . ' (' . money_short($best['per_hour']) . '/giờ)' : '') . '.';
                $notify($mgrs, 'tong-' . $y, $msg, 'chart');
                $done['tong-' . $y] = $now;
            }
        }
        Settings::set('live_nhac', json_encode($done));
        return $sent;
    }

    public static function dur(int $sec): string
    {
        $sec = max(0, $sec);
        return intdiv($sec, 3600) . ' tiếng ' . intdiv($sec % 3600, 60) . ' phút';
    }

    /** Hoa hồng phiên TikTok tính trên: 'live' = doanh thu TikTok trả riêng cho phiên LIVE (anh Hoàng chọn 29/12/2026), 'shop' = mọi đơn của shop trong giờ live. */
    public static function commBase(): string
    {
        return Settings::get('live_comm_base', 'live') === 'shop' ? 'shop' : 'live';
    }

    /** Đơn / doanh thu của 1 phiên: tự động = tính lại từ đơn sàn trong giờ live; thủ công = số đã nhập. */
    public static function metrics(array $r, ?int $now = null): array
    {
        $now ??= time();
        $a = (int) $r['started_at'];
        $b = $r['ended_at'] === null ? $now : (int) $r['ended_at'];
        $sec = max(0, $b - $a);
        $m = ['sec' => $sec, 'tt_orders' => 0, 'tt_rev' => 0.0, 'sp_orders' => 0, 'sp_rev' => 0.0, 'cancel_orders' => 0, 'cancel_rev' => 0.0, 'from' => $a, 'to' => $b];
        if ($r['kind'] === 'manual') {
            $m['tt_orders'] = (int) $r['m_tiktok_orders'];
            $m['tt_rev'] = (float) $r['m_tiktok_revenue'];
            $m['sp_orders'] = (int) $r['m_shopee_orders'];
            $m['sp_rev'] = (float) $r['m_shopee_revenue'];
        } elseif (preg_match('/^(tiktok|shopee):(.+)$/', (string) $r['channel'], $mm)) {
            $o = self::orders($mm[1], $mm[2], $a, $b);
            $k = $mm[1] === 'tiktok' ? 'tt' : 'sp';
            $m[$k . '_orders'] = $o['orders'];
            $m[$k . '_rev'] = $o['rev'];
            $m['cancel_orders'] = $o['cancel_orders'];
            $m['cancel_rev'] = $o['cancel_rev'];
        }
        $m['orders'] = $m['tt_orders'] + $m['sp_orders'];
        $m['rev'] = $m['tt_rev'] + $m['sp_rev'];
        $m['wage'] = round($sec / 3600 * (int) $r['wage_hour']);
        // Hoa hồng theo số riêng của phiên LIVE: TikTok trả sau, runs() điền vào; ở đây chưa biết thì chưa cộng
        $wait = $r['kind'] === 'auto' && str_starts_with((string) $r['channel'], 'tiktok:') && self::commBase() === 'live';
        // Anh Hoàng chốt 29/12/2026: hoa hồng, target, thưởng chỉ tính TikTok, không tính Shopee
        $m['comm_state'] = $wait ? ($r['ended_at'] === null ? 'dang' : 'cho') : ($r['kind'] === 'auto' && str_starts_with((string) $r['channel'], 'shopee:') ? 'shopee' : 'ok');
        $m['comm_rev'] = $wait ? 0.0 : $m['tt_rev'];
        $m['commission'] = round($m['comm_rev'] * (float) $r['commission_pct'] / 100);
        $m['income'] = $m['wage'] + $m['commission'];
        $m['per_hour'] = $sec > 0 ? $m['rev'] / ($sec / 3600) : 0;
        return $m;
    }

    /** Đơn sàn đặt trong [$a, $b) của 1 shop: đơn hợp lệ (trừ chưa thanh toán, huỷ) + đơn huỷ. Doanh thu = GMV sàn (thiếu thì giá bán × SL). */
    public static function orders(string $platform, string $shopId, int $a, int $b): array
    {
        $out = ['orders' => 0, 'rev' => 0.0, 'cancel_orders' => 0, 'cancel_rev' => 0.0];
        $sql = $platform === 'tiktok'
            ? 'SELECT order_status, items_json, gmv FROM tiktok_orders WHERE shop_id = ? AND create_time >= ? AND create_time < ?'
            : 'SELECT order_status, items_json, NULL AS gmv FROM shopee_orders WHERE shop_id = ? AND create_time >= ? AND create_time < ?';
        try {
            foreach (Records::query($sql, [$shopId, $a, $b]) as $o) {
                $v = $o['gmv'] !== null && (float) $o['gmv'] > 0 ? (float) $o['gmv'] : Metrics::orderValue($o['items_json']);
                if (in_array($o['order_status'], self::CANCEL[$platform], true)) {
                    $out['cancel_orders']++;
                    $out['cancel_rev'] += $v;
                } elseif (!in_array($o['order_status'], self::NOT_REV[$platform], true)) {
                    $out['orders']++;
                    $out['rev'] += $v;
                }
            }
        } catch (Throwable) {
        }
        return $out;
    }

    /**
     * Phiên LIVE TikTok (số liệu chính thức từ TikTok Shop Analytics, bảng tiktok_lives) trùng giờ nhiều nhất với phiên CRM.
     * Chỉ có khi app CRM được cấp quyền Analytics; TikTok trả sau khi phiên kết thúc.
     */
    public static function tiktokLive(array $r): ?array
    {
        if (!preg_match('/^tiktok:(.+)$/', (string) $r['channel'], $m) || $r['ended_at'] === null) {
            return null;
        }
        [$a, $b] = [(int) $r['started_at'], (int) $r['ended_at']];
        try {
            $best = null;
            $bestOv = 0;
            $own = self::ownAccounts();
            foreach (Records::query('SELECT * FROM tiktok_lives WHERE shop_id = ? AND start_time < ? AND end_time > ?', [$m[1], $b, $a]) as $l) {
                if ($own && !in_array(strtolower((string) $l['username']), $own, true)) {
                    continue; // live của KOC bên ngoài
                }
                $ov = min($b, (int) $l['end_time']) - max($a, (int) $l['start_time']);
                if ($ov > $bestOv) {
                    [$best, $bestOv] = [$l, $ov];
                }
            }
            return $best && $bestOv >= 0.3 * ($b - $a) ? $best : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Phiên trong khoảng ngày (theo giờ bắt đầu), kèm số liệu. Nhân viên chỉ thấy phiên của mình. $raw: không tính hoa hồng theo phiên LIVE (LiveResults dùng). */
    public static function runs(string $from, string $to, ?int $hostId = null, bool $raw = false): array
    {
        $p = [strtotime($from . ' 00:00:00'), strtotime($to . ' 00:00:00 +1 day')];
        $sql = 'SELECT * FROM ka_live_runs WHERE deleted_at IS NULL AND started_at >= ? AND started_at < ?';
        if ($hostId !== null) {
            $sql .= ' AND host_id = ?';
            $p[] = $hostId;
        }
        $out = [];
        foreach (self::q($sql . ' ORDER BY started_at DESC', $p) as $r) {
            $r['m'] = self::metrics($r);
            $out[] = $r;
        }
        if (!$raw && array_filter($out, static fn ($r) => $r['m']['comm_state'] === 'cho')) {
            $live = LiveResults::byRun($from, $to);
            foreach ($out as &$r) {
                $l = $live[(int) $r['id']] ?? null;
                if ($r['m']['comm_state'] !== 'cho' || !$l) {
                    continue;
                }
                $r['m']['comm_state'] = $l['state'];
                if ($l['state'] === 'ok') {
                    $r['m']['comm_rev'] = $l['rev'];
                    $r['m']['commission'] = round($l['rev'] * (float) $r['commission_pct'] / 100);
                    $r['m']['income'] = $r['m']['wage'] + $r['m']['commission'];
                }
            }
            unset($r);
        }
        return $out;
    }

    /** Tổng hợp theo người live, xếp theo doanh thu / giờ. */
    public static function byHost(array $runs): array
    {
        $g = [];
        foreach ($runs as $r) {
            $k = (int) $r['host_id'];
            $g[$k] ??= ['host_id' => $k, 'n' => 0, 'sec' => 0, 'tt_orders' => 0, 'tt_rev' => 0.0, 'sp_orders' => 0, 'sp_rev' => 0.0, 'orders' => 0, 'rev' => 0.0, 'income' => 0.0];
            $g[$k]['n']++;
            foreach (['sec', 'tt_orders', 'tt_rev', 'sp_orders', 'sp_rev', 'orders', 'rev', 'income'] as $f) {
                $g[$k][$f] += $r['m'][$f];
            }
        }
        foreach ($g as &$x) {
            $x['per_hour'] = $x['sec'] > 0 ? $x['rev'] / ($x['sec'] / 3600) : 0;
        }
        unset($x);
        usort($g, static fn ($a, $b) => $b['per_hour'] <=> $a['per_hour']);
        return $g;
    }

    /**
     * Hiệu quả theo khung giờ: gom phiên theo khung giờ cố định chứa giờ bắt đầu (ngoài khung = theo giờ tròn),
     * xếp theo doanh thu / giờ để biết khung nào nên dồn người live giỏi.
     */
    public static function bySlot(array $runs): array
    {
        $slots = self::slots();
        $g = [];
        foreach ($runs as $r) {
            $min = (int) date('G', (int) $r['started_at']) * 60 + (int) date('i', (int) $r['started_at']);
            $key = null;
            foreach ($slots as [$a, $b]) {
                if (($min >= $a && $min < $b) || ($b > 1440 && $min + 1440 < $b)) {
                    [$key, $label] = [$a . '-' . $b, self::slotLabel($a, $b)];
                    break;
                }
            }
            if ($key === null) {
                $h = intdiv($min, 60);
                [$key, $label] = ['h' . $h, self::slotLabel($h * 60, $h * 60 + 60) . ' (ngoài khung)'];
            }
            $g[$key] ??= ['key' => $key, 'label' => $label, 'n' => 0, 'sec' => 0, 'orders' => 0, 'rev' => 0.0, 'hosts' => []];
            $g[$key]['n']++;
            $g[$key]['sec'] += $r['m']['sec'];
            $g[$key]['orders'] += $r['m']['orders'];
            $g[$key]['rev'] += $r['m']['rev'];
            $g[$key]['hosts'][(int) $r['host_id']] = true;
        }
        foreach ($g as &$x) {
            $x['per_hour'] = $x['sec'] > 0 ? $x['rev'] / ($x['sec'] / 3600) : 0;
            $x['orders_hour'] = $x['sec'] > 0 ? $x['orders'] / ($x['sec'] / 3600) : 0;
            $x['hosts'] = count($x['hosts']);
        }
        unset($x);
        $g = array_values($g);
        usort($g, static fn ($a, $b) => $b['per_hour'] <=> $a['per_hour']);
        return $g;
    }

    // ---------- Quy định + vi phạm ----------

    public static function rules(): array
    {
        return self::q('SELECT * FROM ka_live_rules WHERE deleted_at IS NULL ORDER BY sort, id');
    }

    public static function saveRule(array $in, int $id = 0): int
    {
        if (!Perm::managesLive()) {
            throw new InvalidArgumentException('Chỉ quản lý sửa được quy định.');
        }
        $title = trim(mb_substr((string) ($in['title'] ?? ''), 0, 190));
        if ($title === '') {
            throw new InvalidArgumentException('Nhập tên quy định.');
        }
        $vals = [$title, trim(mb_substr((string) ($in['body'] ?? ''), 0, 3000)), max(0, (int) preg_replace('/\D/', '', (string) ($in['fine'] ?? '0'))), (int) ($in['sort'] ?? 0), Perm::me()['username'] ?? ''];
        if ($id > 0) {
            self::x('UPDATE ka_live_rules SET title = ?, body = ?, fine = ?, sort = ?, updated_by = ? WHERE id = ?', [...$vals, $id]);
        } else {
            self::x('INSERT INTO ka_live_rules (title, body, fine, sort, updated_by) VALUES (?, ?, ?, ?, ?)', $vals);
            $id = (int) self::db()->lastInsertId();
        }
        Records::log($id ? 'update' : 'create', 'live_rules', $id, 'Quy định live: ' . $title . ' (phạt ' . $vals[2] . 'đ)');
        return $id;
    }

    public static function deleteRule(int $id): void
    {
        if (!Perm::managesLive()) {
            throw new InvalidArgumentException('Chỉ quản lý xoá được quy định.');
        }
        $r = self::q('SELECT * FROM ka_live_rules WHERE id = ? AND deleted_at IS NULL', [$id])[0] ?? null;
        if ($r) {
            self::x('UPDATE ka_live_rules SET deleted_at = NOW() WHERE id = ?', [$id]);
            Records::log('delete', 'live_rules', $id, 'Xoá quy định live: ' . $r['title']);
        }
    }

    public static function violations(int $limit = 30, ?int $hostId = null): array
    {
        $sql = 'SELECT v.*, r.title AS rule_title, r.body AS rule_body FROM ka_live_violations v LEFT JOIN ka_live_rules r ON r.id = v.rule_id WHERE v.deleted_at IS NULL';
        $p = [];
        if ($hostId !== null) {
            $sql .= ' AND v.host_id = ?';
            $p[] = $hostId;
        }
        return self::q($sql . ' ORDER BY v.vdate DESC, v.id DESC LIMIT ' . max(1, $limit), $p);
    }

    public static function addViolation(array $in): int
    {
        if (!Perm::managesLive()) {
            throw new InvalidArgumentException('Chỉ quản lý ghi được vi phạm.');
        }
        $h = self::host((int) ($in['host_id'] ?? 0));
        if (!$h) {
            throw new InvalidArgumentException('Chọn người vi phạm.');
        }
        $rule = self::q('SELECT * FROM ka_live_rules WHERE id = ? AND deleted_at IS NULL', [(int) ($in['rule_id'] ?? 0)])[0] ?? null;
        if (!$rule) {
            throw new InvalidArgumentException('Chọn quy định bị vi phạm.');
        }
        $date = (string) ($in['vdate'] ?? date('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $fineIn = trim((string) ($in['fine'] ?? ''));
        $fine = $fineIn === '' ? (int) $rule['fine'] : max(0, (int) preg_replace('/\D/', '', $fineIn));
        self::x('INSERT INTO ka_live_violations (host_id, rule_id, vdate, fine, note, created_by) VALUES (?, ?, ?, ?, ?, ?)',
            [(int) $h['id'], (int) $rule['id'], $date, $fine, mb_substr(trim((string) ($in['note'] ?? '')), 0, 500), Perm::me()['username'] ?? '']);
        $id = (int) self::db()->lastInsertId();
        Records::log('create', 'live_violations', $id, 'Vi phạm: ' . $h['name'] . ' · ' . $rule['title'] . ' · phạt ' . $fine . 'đ');
        if ((string) $h['username'] !== '') {
            try {
                Notify::send((string) $h['username'], 'shield', 'Vi phạm quy định live: ' . $rule['title'] . ' (' . number_format($fine, 0, ',', '.') . 'đ)', url('phong-live', ['tab' => 'vi-pham']));
            } catch (Throwable) {
            }
        }
        return $id;
    }

    public static function deleteViolation(int $id): void
    {
        if (!Perm::managesLive()) {
            throw new InvalidArgumentException('Chỉ quản lý xoá được vi phạm.');
        }
        $v = self::q('SELECT * FROM ka_live_violations WHERE id = ? AND deleted_at IS NULL', [$id])[0] ?? null;
        if ($v) {
            self::x('UPDATE ka_live_violations SET deleted_at = NOW() WHERE id = ?', [$id]);
            Records::log('delete', 'live_violations', $id, 'Xoá vi phạm ngày ' . $v['vdate']);
        }
    }

    /** Tổng tiền phạt theo người live trong khoảng ngày. */
    public static function fines(string $from, string $to): array
    {
        $out = [];
        foreach (self::q('SELECT host_id, SUM(fine) s, COUNT(*) n FROM ka_live_violations WHERE deleted_at IS NULL AND vdate BETWEEN ? AND ? GROUP BY host_id', [$from, $to]) as $r) {
            $out[(int) $r['host_id']] = ['sum' => (int) $r['s'], 'n' => (int) $r['n']];
        }
        return $out;
    }
}

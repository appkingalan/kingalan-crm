<?php
declare(strict_types=1);

final class AffChannelError extends RuntimeException
{
}

/**
 * Kênh aff của công ty (?p=kenh-aff): số liệu kênh, ngày đăng từng video, tình trạng đăng bài, người quản lý kênh.
 *  - Số kênh + video: TikTok Display API (developers.tiktok.com, KHÁC app TikTok Shop). Mỗi kênh tự đăng nhập cấp quyền 1 lần.
 *      GET  open.tiktokapis.com/v2/user/info/   scope user.info.basic, user.info.profile, user.info.stats
 *      POST open.tiktokapis.com/v2/video/list/  scope video.list (chỉ video công khai, mới nhất trước, 20 video / lượt)
 *    TikTok không duyệt app dùng nội bộ, nên chạy bằng Sandbox: 10 tài khoản / sandbox, vì vậy cho khai báo nhiều bộ khoá (ka_aff_apps).
 *  - Đơn, doanh số cho shop mình + follower khi chưa kết nối: dữ liệu TikTok Shop Affiliate đã có sẵn (tiktok_aff_*).
 * Khoá app và token chỉ nằm trong CSDL, không in ra trang nào.
 */
final class AffChannels
{
    public const SCOPES = 'user.info.basic,user.info.profile,user.info.stats,video.list';
    public const EVERY = 10800;
    /** Mỗi lần cập nhật lại số của video đăng trong bấy nhiêu ngày. */
    public const REFRESH_DAYS = 60;
    /** Tình trạng đăng bài: đăng trong 2 ngày = đều, tới 7 ngày = chậm, lâu hơn = ngưng. */
    public const STATUS = ['deu' => ['Đăng đều', 'ok'], 'cham' => ['Chậm đăng', 'warn'], 'ngung' => ['Ngưng đăng', 'bad'], 'trong' => ['Chưa có video', 'warn'], 'loi' => ['Cần kết nối lại', 'bad'], 'cho' => ['Chờ tải số', ''], 'chua' => ['Chưa kết nối', '']];
    public const SORTS = ['ten' => 'name', 'nay' => 'today', 'dang' => 'last_post', 'v7' => 'v7', 'v30' => 'v30', 'fl' => 'followers', 'xem' => 'views30', 'don' => 'orders30', 'gmv' => 'gmv30'];
    public const VIDEO_SORTS = ['ngay' => 'v.created', 'xem' => 'v.views', 'thich' => 'v.likes', 'bl' => 'v.comments', 'cs' => 'v.shares'];
    private const VIDEO_FIELDS = 'id,create_time,cover_image_url,share_url,video_description,title,duration,view_count,like_count,comment_count,share_count';

    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!self::$ready) {
            $opt = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_aff_apps (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, label VARCHAR(80) NOT NULL DEFAULT '', client_key VARCHAR(120) NOT NULL UNIQUE, client_secret VARCHAR(190) NOT NULL,
                created_by VARCHAR(60) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)$opt");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_aff_channels (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(120) NOT NULL UNIQUE, name VARCHAR(190) NOT NULL DEFAULT '', manager VARCHAR(190) NOT NULL DEFAULT '', note VARCHAR(500) NOT NULL DEFAULT '',
                app_id INT UNSIGNED NULL, open_id VARCHAR(120) NOT NULL DEFAULT '', access_token TEXT NULL, refresh_token TEXT NULL, expires_at INT UNSIGNED NOT NULL DEFAULT 0, refresh_expires_at INT UNSIGNED NOT NULL DEFAULT 0,
                display_name VARCHAR(190) NOT NULL DEFAULT '', avatar_url VARCHAR(1000) NOT NULL DEFAULT '', followers INT UNSIGNED NULL, likes BIGINT UNSIGNED NULL, video_count INT UNSIGNED NULL,
                full_done TINYINT NOT NULL DEFAULT 0, synced_at INT UNSIGNED NOT NULL DEFAULT 0, tried_at INT UNSIGNED NOT NULL DEFAULT 0, need_login TINYINT NOT NULL DEFAULT 0, last_error VARCHAR(500) NOT NULL DEFAULT '',
                connected_by VARCHAR(60) NOT NULL DEFAULT '', connected_at DATETIME NULL, created_by VARCHAR(60) NOT NULL DEFAULT '', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)$opt");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_aff_videos (
                channel_id INT UNSIGNED NOT NULL, id VARCHAR(40) NOT NULL, created INT UNSIGNED NOT NULL, title VARCHAR(500) NOT NULL DEFAULT '', url VARCHAR(500) NOT NULL DEFAULT '', cover VARCHAR(1000) NOT NULL DEFAULT '',
                duration INT UNSIGNED NOT NULL DEFAULT 0, views BIGINT UNSIGNED NOT NULL DEFAULT 0, likes INT UNSIGNED NOT NULL DEFAULT 0, comments INT UNSIGNED NOT NULL DEFAULT 0, shares INT UNSIGNED NOT NULL DEFAULT 0,
                gone TINYINT NOT NULL DEFAULT 0, synced_at INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (channel_id, id), KEY ix_created (created))$opt");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_aff_daily (
                channel_id INT UNSIGNED NOT NULL, day DATE NOT NULL, followers INT UNSIGNED NOT NULL DEFAULT 0, likes BIGINT UNSIGNED NOT NULL DEFAULT 0, video_count INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (channel_id, day))$opt");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_aff_reminds (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, channel_id INT UNSIGNED NOT NULL, day DATE NOT NULL, username VARCHAR(64) NOT NULL, sent_by VARCHAR(64) NOT NULL DEFAULT '', sent_at INT UNSIGNED NOT NULL, KEY ix_day (day, channel_id))$opt");
            self::$ready = true;
        }
        return $pdo;
    }

    private static function q(string $sql, array $p = []): array
    {
        $st = self::db()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    // ------------------------------------------------------------------ Khoá app TikTok for Developers

    /** @return list<array{id:int,label:string,client_key:string,n:int}> không trả khoá bí mật */
    public static function apps(): array
    {
        return self::q('SELECT a.id, a.label, a.client_key, (SELECT COUNT(*) FROM ka_aff_channels c WHERE c.app_id = a.id AND c.refresh_token IS NOT NULL) n FROM ka_aff_apps a ORDER BY a.id');
    }

    public static function saveApp(string $label, string $key, string $secret): void
    {
        $key = trim($key);
        $secret = trim($secret);
        if (!preg_match('/^[A-Za-z0-9_-]{8,100}$/', $key) || !preg_match('/^[A-Za-z0-9_-]{8,150}$/', $secret)) {
            throw new AffChannelError('Client key hoặc Client secret không đúng dạng. Bấm nút chép ở mục Credentials rồi dán lại.');
        }
        self::db()->prepare('INSERT INTO ka_aff_apps (label, client_key, client_secret, created_by) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE label = VALUES(label), client_secret = VALUES(client_secret)')
            ->execute([mb_substr(trim($label), 0, 80), $key, $secret, (string) Perm::me()['username']]);
    }

    public static function deleteApp(int $id): void
    {
        if (self::q('SELECT id FROM ka_aff_channels WHERE app_id = ? AND refresh_token IS NOT NULL LIMIT 1', [$id])) {
            throw new AffChannelError('Còn kênh đang dùng bộ khoá này. Ngắt kết nối các kênh đó trước.');
        }
        self::db()->prepare('DELETE FROM ka_aff_apps WHERE id = ?')->execute([$id]);
    }

    private static function app(int $id): array
    {
        return self::q('SELECT * FROM ka_aff_apps WHERE id = ?', [$id])[0] ?? throw new AffChannelError('Không tìm thấy bộ khoá TikTok for Developers của kênh này.');
    }

    // ------------------------------------------------------------------ Danh sách kênh

    /** Link kênh, @tên hoặc tên trần => tên kênh (chữ thường). */
    public static function username(string $s): string
    {
        $s = trim($s);
        if (preg_match('~tiktok\.com/@([A-Za-z0-9._]{2,60})~i', $s, $m) || preg_match('~^@?([A-Za-z0-9._]{2,60})$~', $s, $m)) {
            return mb_strtolower($m[1]);
        }
        return '';
    }

    /** Thêm nhiều kênh: mỗi dòng "Tên kênh <tab hoặc |> link <tab hoặc |> người quản lý", dán thẳng từ Google Sheet được. Kênh đã có thì giữ nguyên. @return array{new:int,old:int,bad:list<string>} */
    public static function addMany(string $text): array
    {
        $r = ['new' => 0, 'old' => 0, 'bad' => []];
        $st = self::db()->prepare('INSERT IGNORE INTO ka_aff_channels (username, name, manager, created_by) VALUES (?, ?, ?, ?)');
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cells = array_map('trim', preg_split('/\t|\|/', $line) ?: []);
            $user = '';
            $rest = [];
            foreach ($cells as $c) { // ô nào là link / @tên thì là kênh; chỉ có 1 ô thì nhận cả tên trần
                if ($user === '' && (count($cells) === 1 || str_contains($c, 'tiktok.com/') || str_starts_with($c, '@')) && ($u = self::username($c)) !== '') {
                    $user = $u;
                } else {
                    $rest[] = $c;
                }
            }
            if ($user === '') {
                $r['bad'][] = mb_substr(trim($line), 0, 60);
                continue;
            }
            $st->execute([$user, mb_substr($rest[0] ?? '', 0, 190), mb_substr($rest[1] ?? '', 0, 190), (string) Perm::me()['username']]);
            $r[$st->rowCount() ? 'new' : 'old']++;
        }
        return $r;
    }

    public static function find(int $id): ?array
    {
        return self::q('SELECT * FROM ka_aff_channels WHERE id = ?', [$id])[0] ?? null;
    }

    public static function edit(int $id, string $name, string $manager, string $note): void
    {
        self::db()->prepare('UPDATE ka_aff_channels SET name = ?, manager = ?, note = ? WHERE id = ?')->execute([mb_substr(trim($name), 0, 190), mb_substr(trim($manager), 0, 190), mb_substr(trim($note), 0, 500), $id]);
    }

    public static function delete(int $id): void
    {
        self::disconnect($id);
        foreach (['ka_aff_videos' => 'channel_id', 'ka_aff_daily' => 'channel_id', 'ka_aff_channels' => 'id'] as $t => $c) {
            self::db()->prepare("DELETE FROM $t WHERE $c = ?")->execute([$id]);
        }
    }

    /** Tên nhân viên để gợi ý ở ô người quản lý. @return list<string> */
    public static function staff(): array
    {
        return array_values(array_unique(array_filter(array_column(self::q("SELECT name FROM ka_employees WHERE status IS NULL OR status <> 'Nghỉ việc' ORDER BY code, name"), 'name'))));
    }

    /** Mọi kênh kèm số tổng hợp. @return list<array<string,mixed>> */
    public static function all(): array
    {
        $now = time();
        $rows = self::q('SELECT id, username, name, manager, note, app_id, display_name, avatar_url, followers, likes, video_count, full_done, synced_at, need_login, last_error, refresh_token IS NOT NULL connected FROM ka_aff_channels ORDER BY id');
        $v = array_column(self::q('SELECT channel_id, COUNT(*) n, MAX(created) last_post, SUM(created >= ?) v0, SUM(created >= ?) v7, SUM(created >= ?) v30, SUM(IF(created >= ?, views, 0)) views30, SUM(views) views FROM ka_aff_videos WHERE gone = 0 GROUP BY channel_id',
            [strtotime('today'), strtotime('today -6 day'), strtotime('today -29 day'), strtotime('today -29 day')]), null, 'channel_id');
        $old = array_column(self::q('SELECT d.channel_id, d.followers FROM ka_aff_daily d JOIN (SELECT channel_id, MIN(day) m FROM ka_aff_daily WHERE day >= ? AND day < ? GROUP BY channel_id) x ON x.channel_id = d.channel_id AND x.m = d.day',
            [date('Y-m-d', $now - 7 * 86400), date('Y-m-d')]), 'followers', 'channel_id');
        $shop = self::shopStats(array_column($rows, 'username'));
        $who = self::accounts();
        $sent = array_column(self::q('SELECT channel_id, MAX(sent_at) t FROM ka_aff_reminds WHERE day = ? GROUP BY channel_id', [date('Y-m-d')]), 't', 'channel_id');
        foreach ($rows as &$r) {
            $x = $v[$r['id']] ?? [];
            $s = $shop[$r['username']] ?? [];
            $live = (bool) $r['connected'] && (int) $r['synced_at'] > 0;
            $r['last_post'] = (int) ($x['last_post'] ?? 0);
            foreach (['v0', 'v7', 'v30', 'views30', 'views'] as $k) {
                $r[$k] = (int) $r['synced_at'] > 0 ? (int) ($x[$k] ?? 0) : null;
            }
            $r['follow_src'] = $r['followers'] !== null ? 'kenh' : (isset($s['followers']) ? 'shop' : '');
            $r['followers'] = $r['followers'] !== null ? (int) $r['followers'] : (isset($s['followers']) ? (int) $s['followers'] : null);
            $r['follow_up'] = $live && isset($old[$r['id']]) ? $r['followers'] - (int) $old[$r['id']] : null;
            $r['avatar'] = (string) ($s['avatar'] ?? '') ?: (str_starts_with((string) $r['avatar_url'], 'https://') ? (string) $r['avatar_url'] : '');
            $r['orders30'] = (int) ($s['orders'] ?? 0);
            $r['gmv30'] = (float) ($s['gmv'] ?? 0);
            $r['last_order'] = (int) ($s['last_at'] ?? 0);
            $r['status'] = self::status($r, $now);
            $r['today'] = self::today($r);
            $r['user'] = $who[self::key((string) $r['manager'])] ?? '';
            $r['reminded'] = (int) ($sent[$r['id']] ?? 0);
        }
        return $rows;
    }

    public static function status(array $r, int $now): string
    {
        $days = (strtotime(date('Y-m-d', $now)) - strtotime(date('Y-m-d', (int) $r['last_post']))) / 86400; // tính theo ngày lịch, khớp chữ "N ngày trước"
        return match (true) {
            (bool) ($r['need_login'] ?? 0) => 'loi',
            empty($r['connected']) => 'chua',
            (int) $r['synced_at'] === 0 => 'cho',
            (int) $r['last_post'] === 0 => 'trong',
            $days <= 2 => 'deu',
            $days <= 7 => 'cham',
            default => 'ngung',
        };
    }

    // ------------------------------------------------------------------ Báo cáo mỗi ngày + nhắc đăng video

    /** Số video đã đăng hôm nay; null = không rõ (chưa kết nối, lỗi kết nối, hôm nay chưa lấy được số). */
    public static function today(array $c): ?int
    {
        return !empty($c['connected']) && empty($c['need_login']) && (int) $c['synced_at'] >= strtotime('today') ? (int) $c['v0'] : null;
    }

    private static function key(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    /** Họ tên => tài khoản CRM đang hoạt động (theo hồ sơ nhân sự, rồi tới tên tài khoản). @return array<string,string> */
    private static function accounts(): array
    {
        $out = [];
        foreach (self::q('SELECT username, name FROM users WHERE active = 1 UNION ALL SELECT u.username, e.name FROM ka_employees e JOIN users u ON u.username = e.username AND u.active = 1') as $r) {
            $out[self::key((string) $r['name'])] = (string) $r['username'];
        }
        unset($out['']);
        return $out;
    }

    /** Số video từng ngày của từng kênh, mới nhất trước. @return array{days:list<string>,n:array<int,array<string,int>>} */
    public static function daily(int $days): array
    {
        $out = ['days' => [], 'n' => []];
        for ($i = 0; $i < $days; $i++) {
            $out['days'][] = date('Y-m-d', strtotime("today -$i day"));
        }
        foreach (self::q('SELECT channel_id, created FROM ka_aff_videos WHERE gone = 0 AND created >= ?', [strtotime(end($out['days']))]) as $r) {
            $d = date('Y-m-d', (int) $r['created']);
            $out['n'][(int) $r['channel_id']][$d] = ($out['n'][(int) $r['channel_id']][$d] ?? 0) + 1;
        }
        return $out;
    }

    /** Cài đặt nhắc tự động. @return array{on:bool,time:string,target:int} */
    public static function remindSet(): array
    {
        $t = (string) Settings::get('aff_nhac_gio', '17:00');
        return ['on' => Settings::get('aff_nhac', '1') === '1', 'time' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : '17:00', 'target' => max(1, (int) Settings::get('aff_nhac_so', '1'))];
    }

    public static function saveRemindSet(bool $on, string $time, int $target): void
    {
        if (!preg_match('/^(0[6-9]|1\d|2[0-2]):[0-5]\d$/', $time) || $target < 1 || $target > 50) {
            throw new AffChannelError('Giờ nhắc từ 06:00 tới 22:59, số video mỗi ngày từ 1 tới 50.');
        }
        Settings::set('aff_nhac', $on ? '1' : '0');
        Settings::set('aff_nhac_gio', $time);
        Settings::set('aff_nhac_so', (string) $target);
    }

    /** Lấy số mới nhất của kênh trước khi nhắc, kẻo nhắc nhầm kênh vừa đăng. */
    private static function freshen(array $ids, int $deadline): void
    {
        foreach (self::q('SELECT id FROM ka_aff_channels WHERE refresh_token IS NOT NULL AND need_login = 0 AND synced_at < ? ORDER BY synced_at', [time() - 600]) as $c) {
            if (($ids && !in_array((int) $c['id'], $ids, true)) || time() > $deadline - 8) {
                continue;
            }
            try {
                self::sync((int) $c['id'], min($deadline, time() + 30));
            } catch (Throwable $e) {
                error_log('AffChannels remind: ' . $e->getMessage());
            }
        }
    }

    /** Kênh có số mới (trong 30 phút) và chưa đủ video hôm nay. */
    private static function behind(array $c, int $target): bool
    {
        return $c['today'] !== null && $c['today'] < $target && (int) $c['synced_at'] > time() - 1800;
    }

    /** Gửi 1 thông báo gộp cho người quản lý các kênh $list. */
    private static function notify(string $user, array $list, int $target, string $by): void
    {
        $names = array_map(static fn (array $c) => ($c['name'] ?: '@' . $c['username']) . ' (' . $c['today'] . '/' . $target . ')', $list);
        Notify::send($user, 'video', 'Nhắc đăng video hôm nay: ' . implode(', ', array_slice($names, 0, 8)) . (count($names) > 8 ? ' và ' . (count($names) - 8) . ' kênh nữa' : '') . '.', url('kenh-aff', ['tab' => 'ngay']));
        $st = self::db()->prepare('INSERT INTO ka_aff_reminds (channel_id, day, username, sent_by, sent_at) VALUES (?, ?, ?, ?, ?)');
        foreach ($list as $c) {
            $st->execute([$c['id'], date('Y-m-d'), $user, $by, time()]);
        }
    }

    /** Bấm Nhắc 1 kênh. Trả về câu báo kết quả. */
    public static function remind(int $id): string
    {
        $target = self::remindSet()['target'];
        self::freshen([$id], time() + 30);
        $c = array_column(self::all(), null, 'id')[$id] ?? throw new AffChannelError('Kênh này không còn trong danh sách.');
        $name = $c['name'] ?: '@' . $c['username'];
        if ($c['user'] === '') {
            throw new AffChannelError($c['manager'] === '' ? 'Kênh ' . $name . ' chưa có người quản lý. Điền người quản lý rồi nhắc lại.' : $c['manager'] . ' chưa có tài khoản CRM nên chưa nhắc được.');
        }
        if ($c['reminded'] > time() - 900) {
            throw new AffChannelError('Vừa nhắc ' . $c['manager'] . ' lúc ' . date('H:i', $c['reminded']) . '. Chờ 15 phút rồi nhắc lại.');
        }
        if ($c['today'] !== null && $c['today'] >= $target) {
            return $name . ' vừa đăng ' . $c['today'] . ' video hôm nay nên không cần nhắc nữa.';
        }
        if (!self::behind($c, $target)) {
            throw new AffChannelError('Chưa lấy được số mới của ' . $name . ' nên chưa nhắc, tránh nhắc nhầm. ' . ($c['last_error'] ?: 'Kết nối kênh trước.'));
        }
        self::notify($c['user'], [$c], $target, (string) Perm::me()['username']);
        return 'Đã nhắc ' . $c['manager'] . ' đăng video cho ' . $name . '.';
    }

    /** Nhắc tự động mỗi ngày 1 lần vào giờ đã đặt, kèm báo cáo gửi anh Hoàng. Gọi từ cron 10 phút. @return string[] */
    public static function remindCron(?int $now = null): array
    {
        $now ??= time();
        $set = self::remindSet();
        $at = strtotime(date('Y-m-d ', $now) . $set['time']);
        if (!$set['on'] || $now < $at || $now > $at + 7200 || Settings::get('aff_nhac_ngay') === date('Y-m-d', $now) || !self::q('SELECT id FROM ka_aff_channels WHERE refresh_token IS NOT NULL LIMIT 1')) {
            return [];
        }
        Settings::set('aff_nhac_ngay', date('Y-m-d', $now));
        self::freshen([], time() + 180);
        $done = $late = $unknown = $noOne = [];
        $by = [];
        foreach (self::all() as $c) {
            $name = $c['name'] ?: '@' . $c['username'];
            if ($c['today'] !== null && $c['today'] >= $set['target']) {
                $done[] = $name;
            } elseif (self::behind($c, $set['target'])) {
                $late[] = $name;
                if ($c['user'] === '') {
                    $noOne[] = $name;
                } else {
                    $by[$c['user']][] = $c;
                }
            } else {
                $unknown[] = $name;
            }
        }
        foreach ($by as $user => $list) {
            self::notify((string) $user, $list, $set['target'], 'tu-dong');
        }
        $msg = 'Kênh aff hôm nay: ' . count($done) . ' kênh đủ ' . $set['target'] . ' video, ' . count($late) . ' kênh chưa đủ' . ($late ? ' (' . implode(', ', $late) . ')' : '')
            . ($unknown ? ', ' . count($unknown) . ' kênh chưa có số' : '') . '.' . ($noOne ? ' Chưa nhắc được ' . implode(', ', $noOne) . ' vì chưa có người quản lý có tài khoản CRM.' : '');
        if (RevLock::owner() !== '') {
            Notify::send(RevLock::owner(), 'video', $msg, url('kenh-aff', ['tab' => 'ngay']));
        }
        return ['đủ ' . count($done) . ', chưa đủ ' . count($late) . ', chưa có số ' . count($unknown) . ', nhắc ' . count($by) . ' người'];
    }

    /** Đơn 30 ngày cho shop mình và hồ sơ creator đã có từ TikTok Shop Affiliate. @return array<string,array<string,mixed>> */
    private static function shopStats(array $users): array
    {
        if (!$users || !TikTokShop::configured()) {
            return [];
        }
        TikTokCreators::db();
        $in = implode(',', array_fill(0, count($users), '?'));
        $out = [];
        foreach (self::q("SELECT LOWER(creator) u, COUNT(DISTINCT order_id) orders, SUM(IF(returned = 0, gmv, 0)) gmv, MAX(create_time) last_at FROM tiktok_aff_orders WHERE create_time >= ? AND creator IN ($in) GROUP BY LOWER(creator)",
            [time() - 30 * 86400, ...$users]) as $r) {
            $out[$r['u']] = $r;
        }
        foreach (TikTokCreators::profiles($users) as $p) {
            $u = mb_strtolower((string) $p['username']);
            $out[$u] = ($out[$u] ?? []) + ['followers' => $p['followers'], 'avatar' => TikTokCreators::avatar($p)];
        }
        return $out;
    }

    // ------------------------------------------------------------------ Video

    /** Đơn + doanh số cho shop mình của từng video. @return array<string,array{orders:int,gmv:float}> */
    private static function videoOrders(array $ids): array
    {
        if (!$ids || !TikTokShop::configured()) {
            return [];
        }
        TikTokAffiliate::db();
        return array_column(self::q("SELECT content_id, COUNT(DISTINCT order_id) orders, SUM(IF(returned = 0, gmv, 0)) gmv FROM tiktok_aff_orders WHERE content_type = 'VIDEO' AND content_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') GROUP BY content_id', $ids), null, 'content_id');
    }

    /** Video đã đăng, lọc theo kênh / người quản lý / chữ / ngày đăng. @return array{rows:list<array>,total:int} */
    public static function videos(array $f, string $sort, string $dir, int $page, int $per = 30): array
    {
        $w = ['v.gone = 0'];
        $p = [];
        foreach (['kenh' => 'v.channel_id = ?', 'ql' => 'c.manager = ?', 'from' => 'v.created >= ?', 'to' => 'v.created < ?'] as $k => $sql) {
            if (!empty($f[$k])) {
                $w[] = $sql;
                $p[] = $f[$k];
            }
        }
        if (($f['q'] ?? '') !== '') {
            $w[] = '(v.title LIKE ? OR c.name LIKE ? OR c.username LIKE ?)';
            array_push($p, ...array_fill(0, 3, '%' . addcslashes($f['q'], '%_\\') . '%'));
        }
        $from = 'FROM ka_aff_videos v JOIN ka_aff_channels c ON c.id = v.channel_id WHERE ' . implode(' AND ', $w);
        $total = (int) self::q("SELECT COUNT(*) n $from", $p)[0]['n'];
        $rows = self::q("SELECT v.*, c.username, c.name, c.manager $from ORDER BY " . (self::VIDEO_SORTS[$sort] ?? 'v.created') . ($dir === 'asc' ? ' ASC' : ' DESC') . ', v.id DESC LIMIT ' . $per . ' OFFSET ' . max(0, $page - 1) * $per, $p);
        $o = self::videoOrders(array_column($rows, 'id'));
        foreach ($rows as &$r) {
            $r['orders'] = (int) ($o[$r['id']]['orders'] ?? 0);
            $r['gmv'] = (float) ($o[$r['id']]['gmv'] ?? 0);
        }
        return ['rows' => $rows, 'total' => $total];
    }

    /** Số video đăng mỗi ngày. @return array{labels:list<string>,n:list<int>} */
    public static function perDay(int $days, int $channel = 0): array
    {
        $from = strtotime('today -' . ($days - 1) . ' day');
        $m = array_count_values(array_map(static fn (array $r) => date('Y-m-d', (int) $r['created']), self::q('SELECT created FROM ka_aff_videos WHERE gone = 0 AND created >= ?' . ($channel ? ' AND channel_id = ' . $channel : ''), [$from])));
        $out = ['labels' => [], 'n' => []];
        for ($i = 0; $i < $days; $i++) {
            $t = strtotime("+$i day", $from);
            $out['labels'][] = date('d/m', $t);
            $out['n'][] = $m[date('Y-m-d', $t)] ?? 0;
        }
        return $out;
    }

    /** Mã video TikTok có sẵn giờ tạo ở 32 bit đầu; mã lạ => 0. */
    public static function timeOfId(string $id): int
    {
        $t = preg_match('/^\d{18,19}$/', $id) ? ((int) $id) >> 32 : 0;
        return $t > 1400000000 && $t < time() + 86400 ? $t : 0;
    }

    /** Kênh chưa kết nối: các video đã ra đơn cho shop mình (ngày đăng đọc từ mã video). */
    public static function soldVideos(string $username, int $limit = 30): array
    {
        if (!TikTokShop::configured()) {
            return [];
        }
        TikTokAffiliate::db();
        $rows = self::q("SELECT content_id id, COUNT(DISTINCT order_id) orders, SUM(IF(returned = 0, gmv, 0)) gmv, MAX(create_time) last_at FROM tiktok_aff_orders WHERE creator = ? AND content_type = 'VIDEO' AND content_id <> '' GROUP BY content_id", [$username]);
        foreach ($rows as &$r) {
            $r['created'] = self::timeOfId((string) $r['id']);
        }
        unset($r);
        usort($rows, static fn ($a, $b) => $b['created'] <=> $a['created']);
        return array_slice($rows, 0, $limit);
    }

    // ------------------------------------------------------------------ Kết nối (Login Kit)

    private static function host(): string
    {
        return rtrim((string) env('TIKTOK_DEV_API_HOST', 'https://open.tiktokapis.com'), '/');
    }

    public static function redirectUrl(): string
    {
        return rtrim((string) env('APP_URL', 'https://app.kingalan.com.vn'), '/') . '/tiktok-kenh-callback.php';
    }

    /** Link đăng nhập TikTok; luôn hiện trang xác nhận để đổi được sang đúng tài khoản. */
    public static function authUrl(int $appId, string $state): string
    {
        return 'https://www.tiktok.com/v2/auth/authorize/?' . http_build_query(['client_key' => self::app($appId)['client_key'], 'scope' => self::SCOPES, 'response_type' => 'code',
            'redirect_uri' => self::redirectUrl(), 'state' => $state, 'disable_auto_auth' => 1], '', '&', PHP_QUERY_RFC3986);
    }

    /** Đổi mã lấy token rồi gắn vào đúng kênh theo tên tài khoản TikTok vừa đăng nhập. @return array kênh đã kết nối */
    public static function connect(int $channelId, int $appId, string $code): array
    {
        $app = self::app($appId);
        $t = self::token(['client_key' => $app['client_key'], 'client_secret' => $app['client_secret'], 'code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => self::redirectUrl()]);
        $missing = array_diff(explode(',', self::SCOPES), array_map('trim', explode(',', (string) ($t['scope'] ?? ''))));
        if ($missing) {
            throw new AffChannelError('Kênh chưa cấp đủ quyền (thiếu ' . implode(', ', $missing) . '). Kết nối lại và bật hết các mục trên màn hình TikTok.');
        }
        $u = self::userInfo((string) $t['access_token']);
        $user = mb_strtolower((string) ($u['username'] ?? ''));
        $ch = $user !== '' ? (self::q('SELECT * FROM ka_aff_channels WHERE username = ?', [$user])[0] ?? null) : null;
        if (!$ch) {
            $want = self::find($channelId);
            throw new AffChannelError('TikTok đang đăng nhập tài khoản ' . ($user !== '' ? '@' . $user : 'không rõ tên') . ', chưa có trong danh sách' . ($want ? ' (cần @' . $want['username'] . ')' : '') . '. Đổi sang đúng tài khoản trên TikTok rồi kết nối lại, hoặc thêm kênh này vào danh sách.');
        }
        self::db()->prepare("UPDATE ka_aff_channels SET app_id = ?, open_id = ?, need_login = 0, last_error = '', tried_at = 0, connected_by = ?, connected_at = NOW() WHERE id = ?")
            ->execute([$appId, (string) ($t['open_id'] ?? ''), (string) Perm::me()['username'], $ch['id']]);
        self::saveToken((int) $ch['id'], $t);
        self::saveInfo((int) $ch['id'], $u);
        return self::find((int) $ch['id']);
    }

    public static function disconnect(int $id): void
    {
        $ch = self::find($id);
        if ($ch && $ch['refresh_token'] !== null) {
            try { // thu hồi quyền bên TikTok; lỗi thì vẫn xoá token ở CRM
                $app = self::app((int) $ch['app_id']);
                self::http('/v2/oauth/revoke/', http_build_query(['client_key' => $app['client_key'], 'client_secret' => $app['client_secret'], 'token' => $ch['access_token']]), ['Content-Type: application/x-www-form-urlencoded']);
            } catch (Throwable) {
            }
        }
        self::db()->prepare("UPDATE ka_aff_channels SET access_token = NULL, refresh_token = NULL, expires_at = 0, refresh_expires_at = 0, app_id = NULL, open_id = '', need_login = 0, last_error = '' WHERE id = ?")->execute([$id]);
    }

    private static function token(array $body): array
    {
        $r = self::http('/v2/oauth/token/', http_build_query($body), ['Content-Type: application/x-www-form-urlencoded']);
        if (empty($r['access_token']) || empty($r['refresh_token'])) {
            $e = is_string($r['error'] ?? null) ? $r['error'] : 'khong_ro';
            throw new AffChannelError(match ($e) {
                'invalid_client' => 'Client key hoặc Client secret không đúng. Kiểm tra lại bộ khoá đã nhập.',
                'invalid_grant' => 'Mã đăng nhập hoặc kết nối của kênh đã hết hạn. Kết nối lại kênh.',
                default => 'TikTok từ chối (' . $e . '): ' . mb_substr((string) ($r['error_description'] ?? ''), 0, 200),
            }, $e === 'invalid_grant' ? 401 : 0);
        }
        return $r;
    }

    private static function saveToken(int $id, array $t): void
    {
        self::db()->prepare('UPDATE ka_aff_channels SET access_token = ?, refresh_token = ?, expires_at = ?, refresh_expires_at = ? WHERE id = ?')
            ->execute([$t['access_token'], $t['refresh_token'], time() + (int) ($t['expires_in'] ?? 86400), time() + (int) ($t['refresh_expires_in'] ?? 31536000), $id]);
    }

    /** Gọi TikTok, trả JSON. $body null = GET. */
    private static function http(string $path, ?string $body, array $headers): array
    {
        $ch = curl_init(self::host() . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
        if ($body !== null) {
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body]);
        }
        $raw = off_session(static fn () => curl_exec($ch));
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new AffChannelError('Không gọi được TikTok: ' . $err);
        }
        $j = json_decode((string) $raw, true);
        return is_array($j) ? $j : [];
    }

    /** Gọi API có token; lỗi TikTok => câu dễ hiểu (mã 401 = phải đăng nhập lại). */
    private static function api(string $path, string $token, ?array $body = null): array
    {
        $r = self::http($path, $body === null ? null : (string) json_encode($body ?: new stdClass()), ['Authorization: Bearer ' . $token, 'Content-Type: application/json']);
        $code = (string) ($r['error']['code'] ?? 'khong_ro');
        if ($code !== 'ok') {
            throw new AffChannelError(match ($code) {
                'access_token_invalid' => 'Kết nối của kênh không còn hiệu lực. Kết nối lại kênh.',
                'scope_not_authorized', 'scope_permission_missed' => 'Kênh chưa cấp đủ quyền xem số liệu và video. Kết nối lại và bật hết các mục.',
                'rate_limit_exceeded' => 'TikTok báo gọi quá nhanh, CRM tự thử lại sau.',
                default => 'TikTok báo lỗi ' . $code . ': ' . mb_substr((string) ($r['error']['message'] ?? ''), 0, 200),
            }, in_array($code, ['access_token_invalid', 'scope_not_authorized', 'scope_permission_missed'], true) ? 401 : 0);
        }
        return is_array($r['data'] ?? null) ? $r['data'] : [];
    }

    private static function userInfo(string $token): array
    {
        return self::api('/v2/user/info/?fields=open_id,avatar_url,display_name,username,follower_count,likes_count,video_count', $token)['user'] ?? [];
    }

    private static function saveInfo(int $id, array $u): void
    {
        if (!isset($u['follower_count'])) {
            throw new AffChannelError('TikTok không trả về số liệu kênh.');
        }
        $n = [(int) $u['follower_count'], (int) ($u['likes_count'] ?? 0), (int) ($u['video_count'] ?? 0)];
        // Kênh đổi tên TikTok thì đổi theo, để vẫn khớp đơn của shop
        $user = mb_strtolower((string) ($u['username'] ?? ''));
        if ($user !== '' && !self::q('SELECT id FROM ka_aff_channels WHERE username = ? AND id <> ?', [$user, $id])) {
            self::db()->prepare('UPDATE ka_aff_channels SET username = ? WHERE id = ?')->execute([$user, $id]);
        }
        self::db()->prepare('UPDATE ka_aff_channels SET display_name = ?, avatar_url = ?, followers = ?, likes = ?, video_count = ? WHERE id = ?')
            ->execute([mb_substr((string) ($u['display_name'] ?? ''), 0, 190), mb_substr((string) ($u['avatar_url'] ?? ''), 0, 1000), ...$n, $id]);
        self::db()->prepare('REPLACE INTO ka_aff_daily (channel_id, day, followers, likes, video_count) VALUES (?, ?, ?, ?, ?)')->execute([$id, date('Y-m-d'), ...$n]);
    }

    // ------------------------------------------------------------------ Đồng bộ

    /** Lịch chạy nền: hồ sơ creator từ TikTok Shop mỗi ngày, kênh đã kết nối mỗi 3 giờ. @return string[] */
    public static function auto(int $deadline): array
    {
        $out = [];
        self::profiles($deadline);
        foreach (self::q('SELECT id, username, full_done FROM ka_aff_channels WHERE refresh_token IS NOT NULL AND need_login = 0 AND (tried_at < ? OR (full_done = 0 AND tried_at < ?)) ORDER BY tried_at', [time() - self::EVERY, time() - 540]) as $c) {
            if (time() > $deadline - 15) {
                break;
            }
            try {
                $out[] = 'Kênh aff ' . $c['id'] . ': ' . self::sync((int) $c['id'], min($deadline, time() + 60)) . ' video';
            } catch (Throwable $e) {
                $out[] = 'Kênh aff ' . $c['id'] . ' LỖI: ' . mb_substr($e->getMessage(), 0, 160);
            }
        }
        return $out;
    }

    /** Follower, ảnh kênh từ Creator Marketplace của TikTok Shop (dùng được cả khi kênh chưa kết nối), mỗi ngày 1 lần. */
    public static function profiles(int $deadline): int
    {
        if (!TikTokShop::configured() || !($shops = TikTokShop::shops())) {
            return 0;
        }
        TikTokCreators::db();
        $n = 0;
        $shop = null;
        foreach (self::q('SELECT c.username FROM ka_aff_channels c LEFT JOIN tiktok_aff_creators p ON p.username = c.username WHERE p.username IS NULL OR p.market_at < ? ORDER BY c.id LIMIT 15', [time() - 86400]) as $r) {
            if (time() > $deadline - 10) {
                break;
            }
            try {
                $shop ??= TikTokShop::freshShop((string) $shops[0]['shop_id']);
                TikTokCreators::saveMarket($r['username'], TikTokCreators::marketLookup($shop, $r['username']));
                $n++;
            } catch (Throwable $e) { // thiếu quyền / giới hạn tốc độ: để lượt sau
                error_log('AffChannels profiles: ' . $e->getMessage());
                break;
            }
        }
        return $n;
    }

    /** Cập nhật 1 kênh: số kênh, video trong 60 ngày gần nhất, rồi lùi dần về video cũ tới khi đủ. Trả về số video vừa ghi. */
    public static function sync(int $id, int $deadline): int
    {
        // Mã làm mới của TikTok có thể đổi sau mỗi lần dùng: 2 lượt chạy cùng lúc trên 1 kênh sẽ làm mất kết nối
        if ((int) self::q('SELECT GET_LOCK(?, 15) k', ["ka_aff_$id"])[0]['k'] !== 1) {
            throw new AffChannelError('Kênh đang được cập nhật, thử lại sau ít phút.');
        }
        try {
            return self::syncNow($id, $deadline);
        } finally {
            self::q('SELECT RELEASE_LOCK(?)', ["ka_aff_$id"]);
        }
    }

    private static function syncNow(int $id, int $deadline): int
    {
        $ch = self::find($id);
        if (!$ch || $ch['refresh_token'] === null) {
            throw new AffChannelError('Kênh chưa kết nối.');
        }
        self::db()->prepare('UPDATE ka_aff_channels SET tried_at = ? WHERE id = ?')->execute([time(), $id]);
        try {
            $token = (string) $ch['access_token'];
            if ((int) $ch['expires_at'] < time() + 1800) {
                $app = self::app((int) $ch['app_id']);
                $t = self::token(['client_key' => $app['client_key'], 'client_secret' => $app['client_secret'], 'grant_type' => 'refresh_token', 'refresh_token' => $ch['refresh_token']]);
                self::saveToken($id, $t);
                $token = (string) $t['access_token'];
            }
            $u = self::userInfo($token);
            self::saveInfo($id, $u);
            $start = time();
            $floor = $start - self::REFRESH_DAYS * 86400;
            $n = 0;
            [$got, $oldest, $end] = self::pull($id, $token, 0, $floor, $deadline);
            $n += $got;
            if ($end || $oldest <= $floor) { // đã đọc hết khoảng này: video không còn thấy = đã xoá / ẩn
                if ($got > 0 || (int) ($u['video_count'] ?? 0) === 0) {
                    self::db()->prepare('UPDATE ka_aff_videos SET gone = 1 WHERE channel_id = ? AND created >= ? AND synced_at < ?')->execute([$id, $end ? 0 : $floor, $start]);
                }
                $full = $end || (int) $ch['full_done'] === 1;
                if (!$full) {
                    $min = (int) (self::q('SELECT MIN(created) m FROM ka_aff_videos WHERE channel_id = ?', [$id])[0]['m'] ?? 0);
                    [$got, , $full] = self::pull($id, $token, $min * 1000, 0, $deadline);
                    $n += $got;
                }
                self::db()->prepare('UPDATE ka_aff_channels SET full_done = ? WHERE id = ?')->execute([$full ? 1 : 0, $id]);
            }
            self::db()->prepare("UPDATE ka_aff_channels SET synced_at = ?, need_login = 0, last_error = '' WHERE id = ?")->execute([time(), $id]);
            return $n;
        } catch (Throwable $e) {
            self::db()->prepare('UPDATE ka_aff_channels SET last_error = ?, need_login = ? WHERE id = ?')->execute([mb_substr($e->getMessage(), 0, 500), $e instanceof AffChannelError && $e->getCode() === 401 ? 1 : 0, $id]);
            throw $e;
        }
    }

    /** Đọc video từ mới tới cũ, dừng khi qua mốc $floor. @return array{0:int,1:int,2:bool} số video, video cũ nhất, đã hết danh sách */
    private static function pull(int $id, string $token, int $cursor, int $floor, int $deadline): array
    {
        $st = self::db()->prepare('INSERT INTO ka_aff_videos (channel_id, id, created, title, url, cover, duration, views, likes, comments, shares, synced_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE title = VALUES(title), url = VALUES(url), cover = VALUES(cover), views = VALUES(views), likes = VALUES(likes), comments = VALUES(comments), shares = VALUES(shares), gone = 0, synced_at = VALUES(synced_at)');
        $n = 0;
        $oldest = PHP_INT_MAX;
        while (time() < $deadline - 5) {
            $d = self::api('/v2/video/list/?fields=' . self::VIDEO_FIELDS, $token, ['max_count' => 20] + ($cursor ? ['cursor' => $cursor] : []));
            foreach ($d['videos'] ?? [] as $v) {
                $at = (int) ($v['create_time'] ?? 0);
                if (empty($v['id']) || $at <= 0) {
                    continue;
                }
                $st->execute([$id, (string) $v['id'], $at, mb_substr((string) (($v['video_description'] ?? '') ?: ($v['title'] ?? '')), 0, 500), mb_substr((string) ($v['share_url'] ?? ''), 0, 500), mb_substr((string) ($v['cover_image_url'] ?? ''), 0, 1000),
                    (int) ($v['duration'] ?? 0), (int) ($v['view_count'] ?? 0), (int) ($v['like_count'] ?? 0), (int) ($v['comment_count'] ?? 0), (int) ($v['share_count'] ?? 0), time()]);
                $oldest = min($oldest, $at);
                $n++;
            }
            $next = (int) ($d['cursor'] ?? 0);
            if (empty($d['has_more']) || $next === 0 || $next === $cursor) {
                return [$n, $oldest, empty($d['has_more'])];
            }
            if ($oldest <= $floor) {
                break;
            }
            $cursor = $next;
        }
        return [$n, $oldest, false];
    }
}

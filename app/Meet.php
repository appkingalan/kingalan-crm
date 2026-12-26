<?php
declare(strict_types=1);

/**
 * Gọi điện và họp nhóm (thoại / video / chia sẻ màn hình) ngay trong CRM.
 * Hình và tiếng đi thẳng giữa các trình duyệt (WebRTC, mã hoá sẵn); máy chủ chỉ giữ danh sách người họp và chuyển
 * thông tin bắt tay (MySQL + hỏi định kỳ), không cần máy chủ websocket.
 * Đối tác vào bằng link mời: không cần tài khoản, phải được người trong cuộc họp cho vào, chỉ thấy đúng cuộc họp đó.
 */
final class Meet
{
    /** Mỗi máy gửi thẳng cho từng người còn lại, nên quá số này mạng và máy yếu sẽ giật. */
    public const MAX = 8;
    /** Không thấy tín hiệu quá số giây này => coi như đã rời. */
    public const GONE = 25;
    public const RING = 45;
    /** Phòng họp có link dùng được bao lâu. */
    public const LINK_DAYS = 7;
    private const MAX_WAIT = 20;

    // ------------------------------------------------------------------ Cơ sở dữ liệu
    private static function create(PDO $pdo): void
    {
        $o = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $pdo->exec("CREATE TABLE IF NOT EXISTS ka_meets (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, token CHAR(32) NOT NULL, kind VARCHAR(10) NOT NULL DEFAULT 'goi', mode VARCHAR(10) NOT NULL DEFAULT 'video',
            title VARCHAR(160) NOT NULL, room_id INT UNSIGNED NULL, guest_on TINYINT(1) NOT NULL DEFAULT 0, start_at INT UNSIGNED NOT NULL DEFAULT 0,
            created_by VARCHAR(64) NOT NULL, created_ts INT UNSIGNED NOT NULL, talk_ts INT UNSIGNED NULL, ended_ts INT UNSIGNED NULL,
            UNIQUE KEY tk (token), KEY rm (room_id, ended_ts), KEY en (ended_ts)) $o");
        $pdo->exec("CREATE TABLE IF NOT EXISTS ka_meet_people (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, meet_id INT UNSIGNED NOT NULL, pkey CHAR(64) NOT NULL, username VARCHAR(64) NULL, name VARCHAR(120) NOT NULL,
            state VARCHAR(10) NOT NULL, mic TINYINT(1) NOT NULL DEFAULT 0, cam TINYINT(1) NOT NULL DEFAULT 0, screen TINYINT(1) NOT NULL DEFAULT 0,
            joined_ts INT UNSIGNED NOT NULL, seen_ts INT UNSIGNED NOT NULL, KEY ms (meet_id, state, seen_ts)) $o");
        $pdo->exec("CREATE TABLE IF NOT EXISTS ka_meet_signals (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, to_id INT UNSIGNED NOT NULL, from_id INT UNSIGNED NOT NULL, body MEDIUMTEXT NOT NULL,
            ts INT UNSIGNED NOT NULL, KEY t (to_id, id), KEY ts (ts)) $o");
        $pdo->exec("CREATE TABLE IF NOT EXISTS ka_meet_rings (
            meet_id INT UNSIGNED NOT NULL, username VARCHAR(64) NOT NULL, from_user VARCHAR(64) NOT NULL, state VARCHAR(10) NOT NULL DEFAULT 'reo',
            ts INT UNSIGNED NOT NULL, PRIMARY KEY (meet_id, username), KEY us (username, state, ts)) $o");
    }

    /** Chạy câu lệnh; lần đầu chưa có bảng thì tạo rồi chạy lại (bình thường không tốn thêm truy vấn). */
    private static function st(string $sql, array $p = []): PDOStatement
    {
        $pdo = Records::pdo();
        if (!$pdo) {
            throw new MeetError('Chưa kết nối được cơ sở dữ liệu.', 503);
        }
        for ($i = 0; ; $i++) {
            try {
                $st = $pdo->prepare($sql);
                $st->execute($p);
                return $st;
            } catch (PDOException $e) {
                if ($i > 0 || (string) $e->getCode() !== '42S02') {
                    throw $e;
                }
                self::create($pdo);
            }
        }
    }

    private static function rows(string $sql, array $p = []): array
    {
        return self::st($sql, $p)->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function x(string $sql, array $p = []): int
    {
        return self::st($sql, $p)->rowCount();
    }

    // ------------------------------------------------------------------ Người dùng CRM
    /** Nhân viên đang đăng nhập hợp lệ (thiết bị được tin cậy, tài khoản chưa khoá, có quyền chat); không thì null = khách. */
    public static function staff(): ?array
    {
        if (!Auth::check()) {
            return null;
        }
        $u = Auth::user();
        if (!Security::enforce($u) || (Users::pdo() && Perm::me()['active'] === 0) || !Perm::can('chat')) {
            return null;
        }
        return ['username' => (string) $u['username'], 'name' => (string) Perm::me()['name']];
    }

    // ------------------------------------------------------------------ Cuộc họp
    public static function byToken(string $token): ?array
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $token)) {
            return null;
        }
        return self::rows('SELECT * FROM ka_meets WHERE token = ?', [$token])[0] ?? null;
    }

    public static function open(array $m): bool
    {
        return $m['ended_ts'] === null && !($m['kind'] === 'hop' && self::expires($m) < time());
    }

    /** Link họp hết hạn sau LINK_DAYS ngày kể từ giờ hẹn (hoặc lúc tạo nếu không hẹn giờ). */
    public static function expires(array $m): int
    {
        return max((int) $m['start_at'], (int) $m['created_ts']) + self::LINK_DAYS * 86400;
    }

    private static function insert(string $kind, string $mode, string $title, ?int $roomId, bool $guest, int $startAt, string $by): array
    {
        $token = bin2hex(random_bytes(16));
        self::x('INSERT INTO ka_meets (token, kind, mode, title, room_id, guest_on, start_at, created_by, created_ts) VALUES (?,?,?,?,?,?,?,?,?)',
            [$token, $kind, $mode === 'audio' ? 'audio' : 'video', mb_substr($title, 0, 160), $roomId, $guest ? 1 : 0, $startAt, $by, time()]);
        return self::byToken($token);
    }

    /** Bấm gọi trong một phòng chat: đang có cuộc gọi thì vào luôn cuộc đó, chưa có thì tạo và đổ chuông thành viên. */
    public static function call(array $room, string $mode, array $me): array
    {
        self::sweep();
        $lock = 'ka_meet_room_' . (int) $room['id'];
        self::st('SELECT GET_LOCK(?, 5)', [$lock])->fetchAll();
        try {
            if ($m = self::activeFor((int) $room['id'])) {
                return $m;
            }
            $title = $room['kind'] === 'dm' ? 'Cuộc gọi riêng' : 'Họp: ' . $room['title'];
            $m = self::insert('goi', $mode, $title, (int) $room['id'], false, 0, $me['username']);
        } finally {
            self::st('SELECT RELEASE_LOCK(?)', [$lock])->fetchAll();
        }
        self::say((int) $room['id'], $me['username'], ($mode === 'audio' ? '📞 Bắt đầu cuộc gọi thoại' : '🎥 Bắt đầu cuộc gọi video') . '. Bấm "Vào họp" ở đầu khung chat để tham gia.');
        // Phòng ban: chỉ đổ chuông người thuộc phòng (Chat::members gồm cả mọi quản lý). Toàn công ty: chỉ báo trong chat, không réo cả công ty.
        $who = match ($room['kind']) {
            'all' => [],
            'dept' => array_filter(Chat::members($room), static fn ($u) => (int) $u['department_id'] === (int) $room['department_id']),
            default => Chat::members($room),
        };
        self::ring($m, array_column($who, 'username'), $me);
        return $m;
    }

    /** Tạo phòng họp có link mời đối tác (dùng nhiều lần tới khi kết thúc hoặc hết hạn). */
    public static function schedule(string $title, int $startAt, array $me): array
    {
        $title = trim($title) !== '' ? trim($title) : 'Họp với đối tác';
        $m = self::insert('hop', 'video', $title, null, true, $startAt, $me['username']);
        Records::log('moi', 'ka_meets', (int) $m['id'], 'Tạo phòng họp có link mời: ' . $m['title']);
        return $m;
    }

    /** Cuộc gọi đang diễn ra trong phòng chat (kèm số người đang trong đó). */
    public static function activeFor(int $roomId): ?array
    {
        $m = self::rows('SELECT * FROM ka_meets WHERE room_id = ? AND ended_ts IS NULL ORDER BY id DESC LIMIT 1', [$roomId])[0] ?? null;
        if (!$m) {
            return null;
        }
        $m['n'] = count(self::present((int) $m['id']));
        return $m;
    }

    /** Phòng họp có link còn mở do tôi tạo. */
    public static function mine(string $username): array
    {
        $out = [];
        foreach (self::rows("SELECT * FROM ka_meets WHERE created_by = ? AND kind = 'hop' AND ended_ts IS NULL ORDER BY start_at = 0, start_at, id DESC LIMIT 20", [$username]) as $m) {
            if (self::open($m)) {
                $m['n'] = count(self::present((int) $m['id']));
                $out[] = $m;
            }
        }
        return $out;
    }

    public static function link(array $m): string
    {
        return rtrim((string) env('APP_URL', 'https://app.kingalan.com.vn'), '/') . '/?p=hop&t=' . $m['token'];
    }

    public static function present(int $meetId): array
    {
        return self::rows("SELECT * FROM ka_meet_people WHERE meet_id = ? AND state = 'vao' AND seen_ts > ? ORDER BY id", [$meetId, time() - self::GONE]);
    }

    // ------------------------------------------------------------------ Đổ chuông
    public static function ring(array $m, array $usernames, array $me): int
    {
        $names = Users::names();
        $n = 0;
        foreach (array_unique($usernames) as $u) {
            if ($u === $me['username'] || !isset($names[$u])) {
                continue;
            }
            self::x("INSERT INTO ka_meet_rings (meet_id, username, from_user, state, ts) VALUES (?,?,?,'reo',?)
                ON DUPLICATE KEY UPDATE from_user = VALUES(from_user), state = 'reo', ts = VALUES(ts)", [$m['id'], $u, $me['username'], time()]);
            // Kèm giờ gọi để lần gọi sau không bị gộp vào thông báo cũ chưa đọc (Notify chống trùng theo nội dung).
            Notify::send((string) $u, 'phone', $me['name'] . ($m['mode'] === 'audio' ? ' đang gọi thoại' : ' đang gọi video') . ' cho bạn lúc ' . date('H:i:s') . ' (' . $m['title'] . ')', '/?p=hop&t=' . $m['token']);
            $n++;
        }
        return $n;
    }

    /** Cuộc gọi đang réo người này (CRM hỏi vài giây một lần ở mọi trang). */
    public static function incoming(string $username): ?array
    {
        self::sweep();
        $r = self::rows("SELECT r.meet_id, r.from_user, m.token, m.title, m.mode FROM ka_meet_rings r JOIN ka_meets m ON m.id = r.meet_id
            WHERE r.username = ? AND r.state = 'reo' AND r.ts > ? AND m.ended_ts IS NULL ORDER BY r.ts DESC LIMIT 1", [$username, time() - self::RING])[0] ?? null;
        return $r ? ['id' => (int) $r['meet_id'], 'from' => Users::names()[$r['from_user']] ?? $r['from_user'], 'title' => $r['title'], 'mode' => $r['mode'], 'url' => '/?p=hop&t=' . $r['token']] : null;
    }

    public static function decline(int $meetId, string $username): void
    {
        self::x("UPDATE ka_meet_rings SET state = 'tu-choi' WHERE meet_id = ? AND username = ? AND state = 'reo'", [$meetId, $username]);
    }

    // ------------------------------------------------------------------ Vào / rời
    /**
     * Vào cuộc họp. Nhân viên CRM vào thẳng; khách phải chờ được cho vào (trừ khi vừa rớt mạng sau khi đã được duyệt).
     * @return array{pid:int,key:string,state:string}
     */
    public static function join(array $m, ?array $staff, string $guestName, int $oldPid = 0, string $oldKey = ''): array
    {
        if (!self::open($m)) {
            throw new MeetError('Cuộc họp đã kết thúc.', 410);
        }
        $old = $oldPid ? self::person($m, $oldPid, $oldKey) : null;
        if ($old && $old['state'] === 'moi-ra') {
            throw new MeetError('Bạn đã được mời ra khỏi cuộc họp.', 403);
        }
        $state = 'vao';
        if (!$staff) {
            if (!(int) $m['guest_on']) {
                throw new MeetError('Cuộc họp này không nhận khách qua link. Nhờ người mời bật lại link mời.', 403);
            }
            $guestName = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $guestName));
            if ($guestName === '') {
                throw new MeetError('Anh/chị vui lòng nhập tên.', 400);
            }
            // 'roi' = đã được duyệt rồi rớt mạng / tải lại trang: cho vào lại trong vài phút. Chưa duyệt hoặc tự bấm rời ('bo') thì phải xin lại.
            $state = $old && in_array($old['state'], ['vao', 'roi'], true) && (int) $old['seen_ts'] > time() - 300 ? 'vao' : 'cho';
        }
        if ($old) { // thay chỗ cũ của chính người này (rớt mạng, tải lại trang)
            self::x("UPDATE ka_meet_people SET state = 'bo' WHERE id = ?", [$old['id']]);
        }
        if ($state === 'vao') {
            self::checkRoom($m);
        } elseif (count(self::waiting((int) $m['id'])) >= self::MAX_WAIT) {
            throw new MeetError('Đang có quá nhiều người chờ, thử lại sau ít phút.', 429);
        }
        $key = bin2hex(random_bytes(24));
        $now = time();
        self::x('INSERT INTO ka_meet_people (meet_id, pkey, username, name, state, joined_ts, seen_ts) VALUES (?,?,?,?,?,?,?)',
            [$m['id'], hash('sha256', $key), $staff['username'] ?? null, mb_substr($staff['name'] ?? $guestName, 0, 80), $state, $now, $now]);
        $pid = (int) Records::pdo()->lastInsertId();
        if ($staff) {
            self::x("UPDATE ka_meet_rings SET state = 'nghe' WHERE meet_id = ? AND username = ?", [$m['id'], $staff['username']]);
        }
        if ($state === 'cho' && !self::present((int) $m['id'])) { // chưa ai trong phòng: báo người tạo để vào đón khách
            Notify::send((string) $m['created_by'], 'video', 'Khách ' . mb_substr($guestName, 0, 80) . ' đang chờ vào cuộc họp "' . $m['title'] . '" (' . date('H:i d/m') . ')', '/?p=hop&t=' . $m['token']);
        }
        self::markTalk((int) $m['id']);
        return ['pid' => $pid, 'key' => $key, 'state' => $state];
    }

    private static function checkRoom(array $m): void
    {
        if (count(self::present((int) $m['id'])) >= self::MAX) {
            throw new MeetError('Cuộc họp đã đủ ' . self::MAX . ' người.', 409);
        }
    }

    /** Ghi lúc bắt đầu nói chuyện (từ 2 người), dùng tính thời lượng và phân biệt cuộc gọi nhỡ. */
    private static function markTalk(int $meetId): void
    {
        if (count(self::present($meetId)) >= 2) {
            self::x('UPDATE ka_meets SET talk_ts = ? WHERE id = ? AND talk_ts IS NULL', [time(), $meetId]);
        }
    }

    public static function person(array $m, int $pid, string $key): ?array
    {
        $p = self::rows('SELECT * FROM ka_meet_people WHERE id = ? AND meet_id = ?', [$pid, $m['id']])[0] ?? null;
        return $p && hash_equals((string) $p['pkey'], hash('sha256', $key)) ? $p : null;
    }

    public static function waiting(int $meetId): array
    {
        return self::rows("SELECT id, name FROM ka_meet_people WHERE meet_id = ? AND state = 'cho' AND seen_ts > ? ORDER BY id", [$meetId, time() - self::GONE]);
    }

    /** $byChoice: tự bấm Rời; ngược lại là đóng / tải lại trang. */
    public static function leave(array $m, array $p, bool $byChoice): void
    {
        self::x("UPDATE ka_meet_people SET state = IF(state = 'vao' AND ? = 0, 'roi', 'bo') WHERE id = ? AND state IN ('vao','cho','roi')", [$byChoice ? 1 : 0, $p['id']]);
        self::sweep((int) $m['id']);
    }

    // ------------------------------------------------------------------ Nhịp hỏi: gửi / nhận tín hiệu, danh sách người họp
    public static function poll(array $m, array $p, array $ack, array $flags, array $out): array
    {
        $now = time();
        if (!self::open($m)) {
            return ['ended' => true];
        }
        if ($p['state'] === 'moi-ra' || $p['state'] === 'tu-choi') {
            return ['kicked' => $p['state']];
        }
        // Mất tín hiệu quá lâu (máy ngủ, rớt mạng): những người khác đã đóng kết nối với mình => vào lại từ đầu.
        if ($p['state'] === 'bo') {
            return ['left' => true];
        }
        if ($p['state'] === 'roi' || ($p['state'] === 'vao' && (int) $p['seen_ts'] <= $now - self::GONE)) {
            return ['rejoin' => true];
        }
        $on = static fn (string $k): int => empty($flags[$k]) ? 0 : 1;
        self::x('UPDATE ka_meet_people SET seen_ts = ?, mic = ?, cam = ?, screen = ? WHERE id = ?', [$now, $on('mic'), $on('cam'), $on('screen'), $p['id']]);
        if ($p['state'] === 'cho') {
            return ['wait' => true];
        }
        $people = self::present((int) $m['id']);
        $ids = array_map('intval', array_column($people, 'id'));
        foreach (array_slice($out, 0, 200) as $s) {
            $to = (int) ($s['to'] ?? 0);
            $data = $s['data'] ?? null;
            if (!is_array($data)) {
                continue;
            }
            $body = (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (strlen($body) > 60000) {
                continue;
            }
            foreach ($to === 0 ? $ids : [$to] as $t) { // to = 0: gửi cả phòng (tin nhắn trong cuộc họp)
                if ($t !== (int) $p['id'] && in_array($t, $ids, true)) {
                    self::x('INSERT INTO ka_meet_signals (to_id, from_id, body, ts) VALUES (?,?,?,?)', [$t, $p['id'], $body, $now]);
                }
            }
        }
        // Trình duyệt báo đã nhận thì mới xoá: không mất tín hiệu khi rớt gói hoặc khi hai người ghi cùng lúc.
        if ($ack = array_slice(array_values(array_filter(array_map('intval', $ack))), 0, 300)) {
            self::x('DELETE FROM ka_meet_signals WHERE to_id = ? AND id IN (' . implode(',', array_fill(0, count($ack), '?')) . ')', array_merge([$p['id']], $ack));
        }
        $sig = [];
        foreach (self::rows('SELECT id, from_id, body FROM ka_meet_signals WHERE to_id = ? ORDER BY id LIMIT 300', [$p['id']]) as $s) {
            $sig[] = ['id' => (int) $s['id'], 'from' => (int) $s['from_id'], 'data' => json_decode((string) $s['body'], true)];
        }
        $res = ['signals' => $sig, 'people' => array_map(static fn ($x) => ['id' => (int) $x['id'], 'name' => $x['name'], 'guest' => $x['username'] === null,
            'mic' => (int) $x['mic'], 'cam' => (int) $x['cam'], 'screen' => (int) $x['screen']], $people)];
        if ($p['username'] !== null) { // chỉ người trong công ty thấy khách chờ, ai đang được gọi, link mời
            $names = Users::names();
            $res['waiting'] = array_map(static fn ($x) => ['id' => (int) $x['id'], 'name' => $x['name']], self::waiting((int) $m['id']));
            $res['guest_on'] = (int) $m['guest_on'];
            $res['rings'] = [];
            foreach (self::rows('SELECT username, state, ts FROM ka_meet_rings WHERE meet_id = ? AND ts > ?', [$m['id'], $now - 120]) as $r) {
                if ($r['state'] !== 'nghe') {
                    $res['rings'][] = ['name' => $names[$r['username']] ?? $r['username'], 'state' => $r['state'] === 'reo' && (int) $r['ts'] <= $now - self::RING ? 'khong-nghe' : $r['state']];
                }
            }
        }
        return $res;
    }

    // ------------------------------------------------------------------ Quyền của người trong công ty đang họp
    public static function admit(array $m, int $pid, bool $ok): void
    {
        if ($ok) {
            self::checkRoom($m);
        }
        self::x("UPDATE ka_meet_people SET state = ?, seen_ts = IF(? = 'vao', ?, seen_ts) WHERE id = ? AND meet_id = ? AND state = 'cho'",
            [$ok ? 'vao' : 'tu-choi', $ok ? 'vao' : 'tu-choi', time(), $pid, $m['id']]);
        self::markTalk((int) $m['id']);
    }

    /** Mời ra: chỉ áp dụng với khách (nhân viên có tài khoản thì vẫn vào lại được nên không có nghĩa). */
    public static function kick(array $m, int $pid): void
    {
        self::x("UPDATE ka_meet_people SET state = 'moi-ra' WHERE id = ? AND meet_id = ? AND username IS NULL", [$pid, $m['id']]);
    }

    public static function setGuest(array $m, bool $on): void
    {
        self::x('UPDATE ka_meets SET guest_on = ? WHERE id = ?', [$on ? 1 : 0, $m['id']]);
        Records::log('sua', 'ka_meets', (int) $m['id'], ($on ? 'Bật' : 'Tắt') . ' link mời khách: ' . $m['title']);
    }

    public static function canEnd(array $m, array $staff): bool
    {
        return $m['created_by'] === $staff['username'] || Perm::isManager();
    }

    public static function end(array $m): void
    {
        if (!self::x('UPDATE ka_meets SET ended_ts = ? WHERE id = ? AND ended_ts IS NULL', [time(), $m['id']])) {
            return; // người khác vừa kết thúc
        }
        self::x("UPDATE ka_meet_people SET state = 'bo' WHERE meet_id = ? AND state IN ('vao','cho','roi')", [$m['id']]);
        if ($m['room_id'] === null) {
            return;
        }
        if ($m['talk_ts'] !== null) {
            $min = (int) ceil((time() - (int) $m['talk_ts']) / 60);
            self::say((int) $m['room_id'], (string) $m['created_by'], '☎️ Cuộc gọi đã kết thúc (khoảng ' . max(1, $min) . ' phút).');
        } else {
            self::say((int) $m['room_id'], (string) $m['created_by'], '☎️ Cuộc gọi nhỡ lúc ' . date('H:i', (int) $m['created_ts']) . '.');
        }
        $from = Users::names()[$m['created_by']] ?? $m['created_by'];
        foreach (self::rows("SELECT username FROM ka_meet_rings WHERE meet_id = ? AND state = 'reo'", [$m['id']]) as $r) {
            Notify::send((string) $r['username'], 'phone', 'Bạn có cuộc gọi nhỡ từ ' . $from . ' lúc ' . date('H:i d/m', (int) $m['created_ts']) . ' (' . $m['title'] . ')', '/?p=chat&room=' . $m['room_id']);
        }
    }

    /** Dọn: cuộc gọi không còn ai thì kết thúc; tín hiệu cũ xoá. Chạy kèm các lượt hỏi nên không cần cron. */
    public static function sweep(int $only = 0): void
    {
        $now = time();
        $sql = "SELECT m.* FROM ka_meets m WHERE m.ended_ts IS NULL AND m.kind = 'goi' AND m.created_ts < ? AND NOT EXISTS
            (SELECT 1 FROM ka_meet_people p WHERE p.meet_id = m.id AND p.state = 'vao' AND p.seen_ts > ?)";
        // Vừa tạo xong chưa kịp vào thì chờ; người cuối chủ động rời (only) thì kết thúc ngay.
        $args = [$only ? $now + 1 : $now - 90, $now - self::GONE];
        if ($only) {
            $sql .= ' AND m.id = ?';
            $args[] = $only;
        }
        foreach (self::rows($sql, $args) as $m) {
            self::end($m);
        }
        if (random_int(1, 50) === 1) {
            self::x('DELETE FROM ka_meet_signals WHERE ts < ?', [$now - 180]);
        }
    }

    /** Ghi tin vào phòng chat thay mặt người gọi (không dùng Chat::send vì người đang chạy lượt dọn có thể là người khác). */
    private static function say(int $roomId, string $username, string $body): void
    {
        self::x('INSERT INTO ka_chat_messages (room_id, username, body) VALUES (?,?,?)', [$roomId, $username, $body]);
        self::x('UPDATE ka_chat_rooms SET last_at = NOW() WHERE id = ?', [$roomId]);
    }

    // ------------------------------------------------------------------ Máy chủ tìm đường (STUN / TURN)
    /**
     * STUN: chỉ cho trình duyệt biết địa chỉ mạng của chính nó, không đi qua hình / tiếng.
     * TURN (tuỳ chọn, TURN_URLS + TURN_SECRET trong .env, cài bằng bin/cai-turn.sh): chuyển tiếp khi hai mạng chặn kết nối thẳng.
     */
    public static function ice(int $pid): array
    {
        $split = static fn (string $v): array => array_values(array_filter(array_map('trim', explode(',', $v))));
        $ice = [];
        if ($stun = $split((string) env('STUN_URLS', 'stun:stun.l.google.com:19302'))) {
            $ice[] = ['urls' => $stun];
        }
        $turn = $split((string) env('TURN_URLS', ''));
        $secret = (string) env('TURN_SECRET', '');
        if ($turn && $secret !== '') {
            $user = (time() + 12 * 3600) . ':ka' . $pid; // mật khẩu tạm 12 giờ, đúng chuẩn use-auth-secret của coturn
            $ice[] = ['urls' => $turn, 'username' => $user, 'credential' => base64_encode(hash_hmac('sha1', $user, $secret, true))];
        }
        return $ice;
    }

    public static function hasTurn(): bool
    {
        return (string) env('TURN_URLS', '') !== '' && (string) env('TURN_SECRET', '') !== '';
    }
}

/** Lỗi hiện được cho người dùng (kèm mã HTTP). */
final class MeetError extends RuntimeException
{
}

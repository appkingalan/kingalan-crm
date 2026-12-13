<?php
/**
 * Khu thư giãn chibi: nhân vật đi lại giữa 7 khu (ăn vặt, cà phê, game, đọc sách, trồng cây, hồ cá koi, bàn trà đạo),
 * cử chỉ, cây trồng, cá, giá sách và trà đạo. Mọi thứ lưu trong CSDL theo tài khoản (bảng tự tạo, không xoá dữ liệu).
 */
final class Lounge
{
    public const ZONES = [
        'ca-phe' => 'Góc cà phê',
        'an-vat' => 'Khu ăn vặt',
        'game' => 'Khu chơi game',
        'be-ca' => 'Hồ cá koi',
        'doc-sach' => 'Góc đọc sách',
        'tra-dao' => 'Bàn trà đạo',
        'trong-cay' => 'Vườn cây mini',
    ];
    public const SNACKS = ['banh-quy' => 'Bánh quy', 'trai-cay' => 'Đĩa trái cây', 'hat-dieu' => 'Hạt điều', 'khoai-tay' => 'Snack khoai tây', 'kem' => 'Kem ốc quế', 'banh-mi' => 'Bánh mì que'];
    public const DRINKS = ['den-da' => 'Cà phê đen đá', 'bac-xiu' => 'Bạc xỉu', 'cappuccino' => 'Cappuccino', 'latte' => 'Latte', 'ca-cao' => 'Ca cao nóng', 'nuoc-cam' => 'Nước cam'];
    public const TEAS = ['sen' => 'Trà sen Tây Hồ', 'o-long' => 'Trà ô long', 'lai' => 'Trà lài', 'thai-nguyen' => 'Trà Thái Nguyên', 'pho-nhi' => 'Trà phổ nhĩ'];
    public const PLANTS = ['huong-duong' => 'Hoa hướng dương', 'hong' => 'Hoa hồng', 'kim-tien' => 'Cây kim tiền', 'sen-da' => 'Sen đá', 'lan' => 'Hoa lan'];
    public const FISH = ['do' => 'Koi đỏ', 'vang' => 'Cá vàng', 'xanh' => 'Cá xanh ngọc', 'trang' => 'Koi trắng', 'tim' => 'Cá betta tím'];
    public const EMOTES = ['wave' => 'Vẫy tay chào', 'cheer' => 'Cổ vũ', 'clap' => 'Vỗ tay', 'dance' => 'Nhảy múa', 'heart' => 'Thả tim', 'sleep' => 'Ngủ gật'];
    /** Số lần tưới để lên từng giai đoạn: hạt, nảy mầm, cây non, cây lớn, ra nụ, nở hoa. */
    public const STAGES = [0, 1, 3, 6, 10, 14];
    public const STAGE_NAMES = ['Hạt giống', 'Nảy mầm', 'Cây non', 'Cây lớn', 'Ra nụ', 'Nở hoa'];
    /** KA COIN thưởng (mỗi việc tối đa 1 lần/ngày, trừ thu hoạch / đọc xong sách). */
    public const COIN = ['water' => 3, 'feed' => 3, 'tea' => 5, 'harvest' => 30, 'finish' => 20];
    /** Hiện trong cảnh những ai đã vào khu thư giãn trong khoảng này (giờ). */
    public const PRESENCE_HOURS = 3;

    private static bool $ready = false;

    public static function pdo(): ?PDO
    {
        $pdo = Game::pdo();
        if ($pdo && !self::$ready) {
            self::$ready = true;
            $o = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_lounge_presence (username VARCHAR(64) NOT NULL PRIMARY KEY, zone VARCHAR(20) NOT NULL,
                activity VARCHAR(80) NULL, emote VARCHAR(20) NULL, emote_at DATETIME NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)' . $o);
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_lounge_log (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, zone VARCHAR(20) NOT NULL,
                action VARCHAR(20) NOT NULL, detail VARCHAR(190) NULL, coins INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX (username, action, created_at), INDEX (created_at))' . $o);
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_lounge_plants (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, kind VARCHAR(20) NOT NULL,
                name VARCHAR(60) NOT NULL, waters INT NOT NULL DEFAULT 0, last_watered DATETIME NULL, harvested_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (username))' . $o);
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_lounge_fish (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, name VARCHAR(40) NOT NULL,
                color VARCHAR(10) NOT NULL, feeds INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (username))' . $o);
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_lounge_books (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, title VARCHAR(150) NOT NULL, author VARCHAR(100) NULL,
                added_by VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)' . $o);
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_lounge_reads (book_id INT UNSIGNED NOT NULL, username VARCHAR(64) NOT NULL, status VARCHAR(20) NOT NULL,
                started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, finished_at DATETIME NULL, PRIMARY KEY (book_id, username))' . $o);
        }
        return $pdo;
    }

    private static function q(string $sql, array $p = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    private static function one(string $sql, array $p = []): mixed
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        return $st->fetchColumn();
    }

    private static function did(string $user, string $action): bool
    {
        return (int) self::one('SELECT COUNT(*) FROM ka_lounge_log WHERE username = ? AND action = ? AND created_at >= CURDATE()', [$user, $action]) > 0;
    }

    /** Ghi hoạt động, cập nhật vị trí, cộng KA COIN (nếu có). */
    private static function record(string $user, string $zone, string $action, string $detail, int $coins = 0, ?string $activity = null): void
    {
        $pdo = self::pdo();
        $pdo->prepare('INSERT INTO ka_lounge_log (username, zone, action, detail, coins) VALUES (?, ?, ?, ?, ?)')->execute([$user, $zone, $action, mb_substr($detail, 0, 190), $coins]);
        $pdo->prepare('INSERT INTO ka_lounge_presence (username, zone, activity, updated_at) VALUES (?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE zone = VALUES(zone), activity = VALUES(activity), updated_at = NOW()')->execute([$user, $zone, $activity === null ? null : mb_substr($activity, 0, 80)]);
        if ($coins > 0) {
            $pdo->prepare("INSERT INTO ka_coin_ledger (username, amount, reason, note) VALUES (?, ?, 'lounge', ?)")->execute([$user, $coins, mb_substr($detail, 0, 190)]);
        }
    }

    private static function ok(string $user, string $msg, int $coins = 0): array
    {
        return ['ok' => true, 'msg' => $msg . ($coins > 0 ? " (+$coins KA COIN)" : ''), 'coins' => $coins, 'balance' => Game::balance($user), 'state' => self::state($user)];
    }

    private static function fail(string $msg): array
    {
        return ['ok' => false, 'msg' => $msg];
    }

    /** Xử lý một thao tác từ trang (lounge-api). */
    public static function act(string $user, string $act, array $in): array
    {
        if (!self::pdo()) {
            return self::fail('Chưa kết nối cơ sở dữ liệu.');
        }
        $s = static fn (string $k, int $max = 150): string => trim(mb_substr(preg_replace('/\s+/u', ' ', (string) ($in[$k] ?? '')) ?? '', 0, $max));
        $item = $s('item', 30);
        try {
            switch ($act) {
                case 'state':
                    return ['ok' => true, 'state' => self::state($user), 'balance' => Game::balance($user)];
                case 'go':
                    if (!isset(self::ZONES[$item])) {
                        return self::fail('Khu không hợp lệ.');
                    }
                    $cur = self::one('SELECT zone FROM ka_lounge_presence WHERE username = ?', [$user]);
                    if ($cur === $item) {
                        self::pdo()->prepare('UPDATE ka_lounge_presence SET updated_at = NOW() WHERE username = ?')->execute([$user]);
                    } else {
                        self::record($user, $item, 'go', 'Đến ' . self::ZONES[$item]);
                    }
                    return self::ok($user, 'Đã tới ' . self::ZONES[$item]);
                case 'emote':
                    if (!isset(self::EMOTES[$item])) {
                        return self::fail('Cử chỉ không hợp lệ.');
                    }
                    $at = self::one('SELECT emote_at FROM ka_lounge_presence WHERE username = ?', [$user]);
                    if ($at && strtotime((string) $at) > time() - 3) {
                        return self::fail('Chậm lại một chút nhé.');
                    }
                    $zone = self::one('SELECT zone FROM ka_lounge_presence WHERE username = ?', [$user]) ?: 'ca-phe';
                    self::pdo()->prepare('INSERT INTO ka_lounge_presence (username, zone, emote, emote_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())
                        ON DUPLICATE KEY UPDATE emote = VALUES(emote), emote_at = NOW(), updated_at = NOW()')->execute([$user, $zone, $item]);
                    self::pdo()->prepare('INSERT INTO ka_lounge_log (username, zone, action, detail) VALUES (?, ?, ?, ?)')->execute([$user, $zone, 'emote', self::EMOTES[$item]]);
                    return self::ok($user, self::EMOTES[$item]);
                case 'snack':
                    if (!isset(self::SNACKS[$item])) {
                        return self::fail('Món không có trong khu ăn vặt.');
                    }
                    self::record($user, 'an-vat', 'snack', 'Ăn ' . self::SNACKS[$item], 0, 'snack:' . $item);
                    return self::ok($user, 'Mời anh/chị dùng ' . mb_strtolower(self::SNACKS[$item]) . ' 🍪');
                case 'coffee':
                    if (!isset(self::DRINKS[$item])) {
                        return self::fail('Món không có trong menu cà phê.');
                    }
                    self::record($user, 'ca-phe', 'coffee', 'Uống ' . self::DRINKS[$item], 0, 'coffee:' . $item);
                    return self::ok($user, self::DRINKS[$item] . ' đã xong ☕');
                case 'tea':
                    if (!isset(self::TEAS[$item])) {
                        return self::fail('Loại trà không hợp lệ.');
                    }
                    $coins = self::did($user, 'tea') ? 0 : self::COIN['tea'];
                    self::record($user, 'tra-dao', 'tea', 'Pha và thưởng ' . self::TEAS[$item], $coins, 'tea:' . $item);
                    return self::ok($user, 'Hoàn thành nghi thức ' . self::TEAS[$item] . ' 🍵', $coins);
                case 'invite':
                    $to = $s('to', 64);
                    $names = Users::names();
                    if (!isset($names[$to]) || $to === $user) {
                        return self::fail('Chọn đồng nghiệp để mời.');
                    }
                    $tea = self::TEAS[$item] ?? 'trà';
                    if ((int) self::one("SELECT COUNT(*) FROM ka_lounge_log WHERE username = ? AND action = 'invite' AND detail LIKE ? AND created_at >= NOW() - INTERVAL 10 MINUTE", [$user, '%' . $names[$to] . '%']) > 0) {
                        return self::fail('Vừa mời ' . $names[$to] . ' rồi, đợi chút nhé.');
                    }
                    self::record($user, 'tra-dao', 'invite', 'Mời ' . $names[$to] . ' uống ' . mb_strtolower($tea), 0, 'tea:' . (isset(self::TEAS[$item]) ? $item : 'sen'));
                    Notify::send($to, 'coffee', ($names[$user] ?? $user) . ' mời bạn uống ' . mb_strtolower($tea) . ' ở Bàn trà đạo, Khu thư giãn', url('khu-thu-gian', ['khu' => 'tra-dao']));
                    return self::ok($user, 'Đã gửi lời mời tới ' . $names[$to]);
                case 'plant':
                    return self::plant($user, $in, $s);
                case 'adopt':
                case 'feed':
                    return self::fish($user, $act, $s);
                case 'book-add':
                case 'read':
                case 'finish':
                    return self::books($user, $act, $s, (int) ($in['id'] ?? 0));
            }
        } catch (Throwable $e) {
            error_log('Lounge ' . $act . ': ' . $e->getMessage());
            return self::fail('Không lưu được, thử lại sau.');
        }
        return self::fail('Thao tác không hợp lệ.');
    }

    public static function stageOf(int $waters): int
    {
        $st = 0;
        foreach (self::STAGES as $i => $need) {
            if ($waters >= $need) {
                $st = $i;
            }
        }
        return $st;
    }

    private static function plant(string $user, array $in, callable $s): array
    {
        $do = $s('do', 10);
        $mine = self::q('SELECT * FROM ka_lounge_plants WHERE username = ? AND harvested_at IS NULL ORDER BY id DESC LIMIT 1', [$user])[0] ?? null;
        if ($do === 'sow') {
            if ($mine) {
                return self::fail('Anh/chị đang có chậu "' . $mine['name'] . '", chăm đến khi nở hoa rồi thu hoạch nhé.');
            }
            $kind = $s('item', 20);
            if (!isset(self::PLANTS[$kind])) {
                return self::fail('Chọn loại cây.');
            }
            $name = $s('name', 60) ?: self::PLANTS[$kind];
            self::pdo()->prepare('INSERT INTO ka_lounge_plants (username, kind, name) VALUES (?, ?, ?)')->execute([$user, $kind, $name]);
            self::record($user, 'trong-cay', 'sow', 'Gieo hạt ' . self::PLANTS[$kind] . ' "' . $name . '"', 0, 'water');
            Records::log('gieo-cay', 'lounge', 0, 'Khu thư giãn: gieo ' . self::PLANTS[$kind] . ' "' . $name . '"');
            return self::ok($user, 'Đã gieo hạt "' . $name . '" 🌱');
        }
        if (!$mine) {
            return self::fail('Anh/chị chưa có chậu cây, hãy gieo hạt trước.');
        }
        if ($do === 'water') {
            if ($mine['last_watered'] && $mine['last_watered'] >= date('Y-m-d 00:00:00')) {
                return self::fail('Hôm nay đã tưới rồi, mai tưới tiếp nhé.');
            }
            if (self::stageOf((int) $mine['waters']) >= 5) {
                return self::fail('Cây đã nở hoa, bấm "Thu hoạch" để nhận thưởng.');
            }
            $w = (int) $mine['waters'] + 1;
            self::pdo()->prepare('UPDATE ka_lounge_plants SET waters = ?, last_watered = NOW() WHERE id = ?')->execute([$w, $mine['id']]);
            $coins = self::did($user, 'water') ? 0 : self::COIN['water'];
            $st = self::stageOf($w);
            self::record($user, 'trong-cay', 'water', 'Tưới cây "' . $mine['name'] . '" (' . self::STAGE_NAMES[$st] . ')', $coins, 'water');
            $up = $st > self::stageOf((int) $mine['waters']) ? ' Cây đã lên "' . self::STAGE_NAMES[$st] . '"!' : '';
            return self::ok($user, 'Đã tưới cây 💧' . $up, $coins);
        }
        if ($do === 'harvest') {
            if (self::stageOf((int) $mine['waters']) < 5) {
                return self::fail('Cây chưa nở hoa.');
            }
            self::pdo()->prepare('UPDATE ka_lounge_plants SET harvested_at = NOW() WHERE id = ? AND harvested_at IS NULL')->execute([$mine['id']]);
            self::record($user, 'trong-cay', 'harvest', 'Thu hoạch "' . $mine['name'] . '"', self::COIN['harvest'], 'water');
            Records::log('thu-hoach', 'lounge', (int) $mine['id'], 'Khu thư giãn: thu hoạch "' . $mine['name'] . '" (+' . self::COIN['harvest'] . ' KA COIN)');
            return self::ok($user, 'Thu hoạch "' . $mine['name'] . '" 🌻', self::COIN['harvest']);
        }
        return self::fail('Thao tác không hợp lệ.');
    }

    private static function fish(string $user, string $act, callable $s): array
    {
        if ($act === 'adopt') {
            if ((int) self::one('SELECT COUNT(*) FROM ka_lounge_fish WHERE username = ?', [$user]) > 0) {
                return self::fail('Mỗi người nuôi một chú cá trong bể chung.');
            }
            $color = $s('item', 10);
            if (!isset(self::FISH[$color])) {
                return self::fail('Chọn loại cá.');
            }
            $name = $s('name', 40);
            if ($name === '') {
                return self::fail('Đặt tên cho chú cá nhé.');
            }
            self::pdo()->prepare('INSERT INTO ka_lounge_fish (username, name, color) VALUES (?, ?, ?)')->execute([$user, $name, $color]);
            self::record($user, 'be-ca', 'adopt', 'Thả ' . self::FISH[$color] . ' "' . $name . '" vào bể', 0, 'feed');
            Records::log('tha-ca', 'lounge', 0, 'Khu thư giãn: thả ' . self::FISH[$color] . ' "' . $name . '"');
            return self::ok($user, 'Chào mừng "' . $name . '" về hồ cá koi 🐟');
        }
        if (self::did($user, 'feed')) {
            return self::fail('Hôm nay anh/chị đã cho cá ăn rồi, cá no quá sẽ ốm đó.');
        }
        $n = (int) self::one('SELECT COUNT(*) FROM ka_lounge_fish');
        if ($n === 0) {
            return self::fail('Bể chưa có cá nào, hãy thả một chú cá trước.');
        }
        self::pdo()->exec('UPDATE ka_lounge_fish SET feeds = feeds + 1');
        self::record($user, 'be-ca', 'feed', 'Cho ' . $n . ' chú cá ăn', self::COIN['feed'], 'feed');
        return self::ok($user, 'Đàn cá đã được ăn no 🐠', self::COIN['feed']);
    }

    private static function books(string $user, string $act, callable $s, int $id): array
    {
        if ($act === 'book-add') {
            $title = $s('title', 150);
            if (mb_strlen($title) < 2) {
                return self::fail('Nhập tên sách.');
            }
            if ((int) self::one('SELECT COUNT(*) FROM ka_lounge_books WHERE title = ?', [$title]) > 0) {
                return self::fail('Sách này đã có trên giá.');
            }
            self::pdo()->prepare('INSERT INTO ka_lounge_books (title, author, added_by) VALUES (?, ?, ?)')->execute([$title, $s('author', 100) ?: null, $user]);
            $bid = (int) self::pdo()->lastInsertId();
            self::pdo()->prepare("INSERT INTO ka_lounge_reads (book_id, username, status) VALUES (?, ?, 'Đang đọc')")->execute([$bid, $user]);
            self::record($user, 'doc-sach', 'book', 'Đặt sách "' . $title . '" lên giá', 0, 'read:' . $bid);
            Records::log('them-sach', 'lounge', $bid, 'Khu thư giãn: thêm sách "' . $title . '"');
            return self::ok($user, 'Đã đặt "' . $title . '" lên giá sách 📚');
        }
        $book = self::q('SELECT * FROM ka_lounge_books WHERE id = ?', [$id])[0] ?? null;
        if (!$book) {
            return self::fail('Không tìm thấy sách.');
        }
        $cur = self::one('SELECT status FROM ka_lounge_reads WHERE book_id = ? AND username = ?', [$id, $user]);
        if ($act === 'read') {
            if ($cur === false) {
                self::pdo()->prepare("INSERT INTO ka_lounge_reads (book_id, username, status) VALUES (?, ?, 'Đang đọc')")->execute([$id, $user]);
            }
            self::record($user, 'doc-sach', 'read', 'Đọc "' . $book['title'] . '"', 0, 'read:' . $id);
            return self::ok($user, 'Đang đọc "' . $book['title'] . '" 📖');
        }
        if ($cur === false) {
            return self::fail('Bấm "Đọc" trước khi đánh dấu đọc xong.');
        }
        if ($cur === 'Đã đọc xong') {
            return self::fail('Anh/chị đã đọc xong cuốn này rồi.');
        }
        self::pdo()->prepare("UPDATE ka_lounge_reads SET status = 'Đã đọc xong', finished_at = NOW() WHERE book_id = ? AND username = ?")->execute([$id, $user]);
        $coins = self::did($user, 'finish') ? 0 : self::COIN['finish'];
        self::record($user, 'doc-sach', 'finish', 'Đọc xong "' . $book['title'] . '"', $coins, 'read:' . $id);
        Records::log('doc-xong', 'lounge', $id, 'Khu thư giãn: đọc xong "' . $book['title'] . '"');
        return self::ok($user, 'Chúc mừng đã đọc xong "' . $book['title'] . '" 🎉', $coins);
    }

    /** Hồ sơ hiển thị chibi của mọi tài khoản (họ tên, mã, phòng ban, chức vụ, giới tính) – không tạo người giả. */
    private static function people(): array
    {
        $out = [];
        foreach (Users::all(true) as $u) {
            $out[$u['username']] = ['username' => $u['username'], 'name' => $u['name'], 'code' => '', 'position' => '', 'department' => '', 'gender' => null,
                'online' => $u['last_seen'] !== null && strtotime((string) $u['last_seen']) > time() - 600];
        }
        foreach (Live::staff() as $st) {
            if (!empty($st['username']) && isset($out[$st['username']])) {
                $out[$st['username']] = ['username' => $st['username'], 'name' => $st['name'], 'code' => (string) $st['code'], 'position' => (string) $st['position'],
                    'department' => (string) $st['department'], 'gender' => $st['gender'], 'online' => $out[$st['username']]['online'] || $st['online']];
            }
        }
        return $out;
    }

    /** Toàn bộ trạng thái khu thư giãn cho trang (người đang ở đâu, cây, cá, sách, nhật ký hôm nay). */
    public static function state(string $me): array
    {
        if (!self::pdo()) {
            return [];
        }
        $people = self::people();
        $names = array_map(static fn ($p) => $p['name'], $people);
        $presence = [];
        foreach (self::q('SELECT username, zone, activity, emote, emote_at, updated_at FROM ka_lounge_presence WHERE updated_at >= NOW() - INTERVAL ' . self::PRESENCE_HOURS . ' HOUR OR username = ? ORDER BY updated_at', [$me]) as $p) {
            if (!isset($people[$p['username']])) {
                continue;
            }
            $presence[] = ['user' => $p['username'], 'zone' => $p['zone'], 'activity' => $p['activity'], 'emote' => $p['emote'],
                'emoteAgo' => $p['emote_at'] ? time() - strtotime((string) $p['emote_at']) : null, 'ago' => time() - strtotime((string) $p['updated_at'])];
        }
        $plants = [];
        foreach (self::q('SELECT id, username, kind, name, waters, last_watered, created_at FROM ka_lounge_plants WHERE harvested_at IS NULL ORDER BY (username = ?) DESC, id LIMIT 12', [$me]) as $p) {
            $st = self::stageOf((int) $p['waters']);
            $plants[] = ['id' => (int) $p['id'], 'user' => $p['username'], 'owner' => $names[$p['username']] ?? $p['username'], 'kind' => $p['kind'], 'kindName' => self::PLANTS[$p['kind']] ?? $p['kind'],
                'name' => $p['name'], 'waters' => (int) $p['waters'], 'stage' => $st, 'stageName' => self::STAGE_NAMES[$st], 'next' => self::STAGES[$st + 1] ?? null,
                'wateredToday' => $p['last_watered'] !== null && $p['last_watered'] >= date('Y-m-d 00:00:00'),
                'dry' => $st < 5 && strtotime((string) ($p['last_watered'] ?? $p['created_at'])) < time() - 3 * 86400];
        }
        $harvested = (int) self::one('SELECT COUNT(*) FROM ka_lounge_plants WHERE username = ? AND harvested_at IS NOT NULL', [$me]);
        $lastFeed = self::q("SELECT username, created_at FROM ka_lounge_log WHERE action = 'feed' ORDER BY id DESC LIMIT 1")[0] ?? null;
        $fish = array_map(static fn ($f) => ['id' => (int) $f['id'], 'user' => $f['username'], 'owner' => $names[$f['username']] ?? $f['username'], 'name' => $f['name'],
            'color' => $f['color'], 'kindName' => self::FISH[$f['color']] ?? '', 'feeds' => (int) $f['feeds']], self::q('SELECT * FROM ka_lounge_fish ORDER BY id LIMIT 30'));
        $books = [];
        foreach (self::q('SELECT * FROM ka_lounge_books ORDER BY id DESC LIMIT 40') as $b) {
            $books[(int) $b['id']] = ['id' => (int) $b['id'], 'title' => $b['title'], 'author' => $b['author'], 'by' => $names[$b['added_by']] ?? $b['added_by'], 'readers' => [], 'mine' => null];
        }
        if ($books) {
            $ids = implode(',', array_keys($books));
            foreach (self::q("SELECT book_id, username, status FROM ka_lounge_reads WHERE book_id IN ($ids) ORDER BY started_at") as $r) {
                $books[(int) $r['book_id']]['readers'][] = ['name' => $names[$r['username']] ?? $r['username'], 'done' => $r['status'] === 'Đã đọc xong'];
                if ($r['username'] === $me) {
                    $books[(int) $r['book_id']]['mine'] = $r['status'];
                }
            }
        }
        $log = array_map(static fn ($l) => ['user' => $l['username'], 'name' => $names[$l['username']] ?? $l['username'], 'zone' => $l['zone'], 'action' => $l['action'],
            'detail' => $l['detail'], 'coins' => (int) $l['coins'], 'time' => date('H:i', strtotime((string) $l['created_at']))],
            self::q("SELECT username, zone, action, detail, coins, created_at FROM ka_lounge_log WHERE created_at >= CURDATE() AND action <> 'emote' ORDER BY id DESC LIMIT 30"));
        $done = [];
        foreach (self::q("SELECT DISTINCT action FROM ka_lounge_log WHERE username = ? AND created_at >= CURDATE() AND action IN ('water','feed','tea','finish')", [$me]) as $r) {
            $done[$r['action']] = true;
        }
        $used = array_unique(array_merge(array_column($presence, 'user'), array_column($plants, 'user'), array_column($fish, 'user'), [$me]));
        $look = array_values(array_intersect_key($people, array_flip($used)));
        return ['me' => $me, 'presence' => $presence, 'people' => $look, 'plants' => $plants, 'harvested' => $harvested, 'fish' => $fish,
            'lastFeed' => $lastFeed ? ['name' => $names[$lastFeed['username']] ?? $lastFeed['username'], 'ago' => time() - strtotime((string) $lastFeed['created_at'])] : null,
            'books' => array_values($books), 'log' => $log, 'done' => $done, 'coin' => self::COIN];
    }
}

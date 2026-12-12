<?php
/**
 * KA Game Center: KA COIN (sổ cái trong CSDL), kết quả trò chơi, bảng xếp hạng.
 * Bảng tự tạo, không xoá dữ liệu. Số dư = tổng các dòng trong sổ cái.
 */
final class Game
{
    /** Trò chơi chơi được và số KA COIN thưởng. */
    public const GAMES = [
        'caro' => ['name' => 'Cờ caro', 'win' => 20, 'draw' => 5, 'lose' => 0],
        'lat-the' => ['name' => 'Lật thẻ trí nhớ', 'win' => 15, 'draw' => 0, 'lose' => 0],
        'co-vua' => ['name' => 'Cờ vua', 'win' => 30, 'draw' => 10, 'lose' => 0],
        'co-tuong' => ['name' => 'Cờ tướng', 'win' => 30, 'draw' => 10, 'lose' => 0],
        'bong-ban' => ['name' => 'Bóng bàn', 'win' => 15, 'draw' => 0, 'lose' => 0],
        'bida' => ['name' => 'Bida', 'win' => 15, 'draw' => 5, 'lose' => 0],
        'dua-xe' => ['name' => 'Đua xe chibi', 'win' => 15, 'draw' => 5, 'lose' => 0],
    ];
    public const DAILY = 50;          // nhận mỗi ngày
    public const REWARDED_PER_DAY = 10; // số ván được thưởng mỗi ngày cho mỗi trò

    private static bool $ready = false;

    public static function pdo(): ?PDO
    {
        $pdo = Users::pdo();
        if ($pdo && !self::$ready) {
            self::$ready = true;
            $o = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_coin_ledger (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL,
                amount INT NOT NULL, reason VARCHAR(40) NOT NULL, note VARCHAR(190) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX (username), INDEX (created_at))' . $o);
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_tournament_players (tournament_id INT UNSIGNED NOT NULL, username VARCHAR(64) NOT NULL,
                joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (tournament_id, username))' . $o);
            $pdo->exec('CREATE TABLE IF NOT EXISTS ka_game_results (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL,
                game VARCHAR(30) NOT NULL, result VARCHAR(10) NOT NULL, moves INT NULL, seconds INT NULL, coins INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX (username, game), INDEX (created_at))' . $o);
        }
        return $pdo;
    }

    public static function balance(string $user): ?int
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return null;
        }
        $st = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM ka_coin_ledger WHERE username = ?');
        $st->execute([$user]);
        return (int) $st->fetchColumn();
    }

    public static function claimedToday(string $user): bool
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return false;
        }
        $st = $pdo->prepare("SELECT COUNT(*) FROM ka_coin_ledger WHERE username = ? AND reason = 'daily' AND created_at >= CURDATE()");
        $st->execute([$user]);
        return (int) $st->fetchColumn() > 0;
    }

    /** Nhận KA COIN mỗi ngày (1 lần/ngày). */
    public static function claimDaily(string $user): array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return ['ok' => false, 'msg' => 'Chưa kết nối cơ sở dữ liệu.'];
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('SELECT id FROM users WHERE username = ? FOR UPDATE')->execute([$user]); // khoá theo người dùng, tránh nhận trùng
            if (self::claimedToday($user)) {
                $pdo->rollBack();
                return ['ok' => false, 'msg' => 'Hôm nay anh/chị đã nhận rồi, mai quay lại nhé.', 'balance' => self::balance($user)];
            }
            $pdo->prepare("INSERT INTO ka_coin_ledger (username, amount, reason, note) VALUES (?, ?, 'daily', 'Nhận KA COIN hằng ngày')")->execute([$user, self::DAILY]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            return ['ok' => false, 'msg' => 'Không lưu được, thử lại sau.'];
        }
        self::log('nhan-coin', 'Nhận ' . self::DAILY . ' KA COIN hằng ngày');
        return ['ok' => true, 'msg' => '+' . self::DAILY . ' KA COIN', 'balance' => self::balance($user)];
    }

    /** Lưu kết quả 1 ván và cộng KA COIN (tối đa REWARDED_PER_DAY ván có thưởng/ngày/trò). */
    public static function saveResult(string $user, string $game, string $result, ?int $moves, ?int $seconds): array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return ['ok' => false, 'msg' => 'Chưa kết nối cơ sở dữ liệu.'];
        }
        if (!isset(self::GAMES[$game]) || !in_array($result, ['win', 'draw', 'lose'], true)) {
            return ['ok' => false, 'msg' => 'Dữ liệu không hợp lệ.'];
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM ka_game_results WHERE username = ? AND created_at >= NOW() - INTERVAL 5 SECOND');
        $st->execute([$user]);
        if ((int) $st->fetchColumn() > 0) {
            return ['ok' => false, 'msg' => 'Thao tác quá nhanh, thử lại sau vài giây.'];
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM ka_game_results WHERE username = ? AND game = ? AND coins > 0 AND created_at >= CURDATE()');
        $st->execute([$user, $game]);
        $rewarded = (int) $st->fetchColumn();
        $coins = $rewarded < self::REWARDED_PER_DAY ? self::GAMES[$game][$result] : 0;
        $pdo->prepare('INSERT INTO ka_game_results (username, game, result, moves, seconds, coins) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$user, $game, $result, $moves, $seconds, $coins]);
        if ($coins > 0) {
            $label = ['win' => 'Thắng', 'draw' => 'Hoà', 'lose' => 'Thua'][$result];
            $pdo->prepare("INSERT INTO ka_coin_ledger (username, amount, reason, note) VALUES (?, ?, 'game', ?)")
                ->execute([$user, $coins, $label . ' ' . self::GAMES[$game]['name']]);
        }
        self::log('choi-game', self::GAMES[$game]['name'] . ': ' . $result . ($coins ? " (+$coins KA COIN)" : ''));
        $msg = $coins > 0 ? "+$coins KA COIN" : ($rewarded >= self::REWARDED_PER_DAY ? 'Đã đủ ' . self::REWARDED_PER_DAY . ' ván có thưởng hôm nay' : 'Đã lưu kết quả');
        return ['ok' => true, 'coins' => $coins, 'msg' => $msg, 'balance' => self::balance($user)];
    }

    /** Bảng xếp hạng tháng này theo KA COIN kiếm được. $by = 'user' | 'dept'. */
    public static function leaderboard(string $by = 'user', int $limit = 5): ?array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return null;
        }
        $rows = $pdo->query("SELECT username, SUM(amount) total FROM ka_coin_ledger WHERE amount > 0 AND created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
            GROUP BY username ORDER BY total DESC")->fetchAll();
        $names = Users::names();
        if ($by === 'user') {
            return array_map(static fn ($r) => ['name' => $names[$r['username']] ?? $r['username'], 'username' => $r['username'], 'total' => (int) $r['total']],
                array_slice($rows, 0, $limit));
        }
        $dept = [];
        foreach ((class_exists('Live') && method_exists('Live', 'staff')) ? Live::staff() : [] as $s) {
            if (!empty($s['username'])) {
                $dept[$s['username']] = $s['department'] ?: 'Chưa xếp phòng ban';
            }
        }
        $sum = [];
        foreach ($rows as $r) {
            $d = $dept[$r['username']] ?? 'Chưa xếp phòng ban';
            $sum[$d] = ($sum[$d] ?? 0) + (int) $r['total'];
        }
        arsort($sum);
        return array_map(static fn ($n, $t) => ['name' => $n, 'total' => $t], array_keys(array_slice($sum, 0, $limit, true)), array_slice($sum, 0, $limit, true));
    }

    /** Thống kê ván chơi của người dùng. */
    public static function myStats(string $user): array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return [];
        }
        $st = $pdo->prepare('SELECT game, SUM(result = \'win\') w, SUM(result = \'draw\') d, SUM(result = \'lose\') l FROM ka_game_results WHERE username = ? GROUP BY game');
        $st->execute([$user]);
        $out = [];
        foreach ($st->fetchAll() as $r) {
            $out[$r['game']] = ['w' => (int) $r['w'], 'd' => (int) $r['d'], 'l' => (int) $r['l']];
        }
        return $out;
    }

    private static function log(string $action, string $summary): void
    {
        if (class_exists('Records')) {
            Records::log($action, 'game', 0, $summary);
        }
    }

    // ------------------------------------------------------------------ Cửa hàng vật phẩm

    /** Quà đang mở để đổi. */
    public static function rewards(): array
    {
        return Records::ready() ? Records::rows('game_rewards', ['where' => "t.active = 'Đang mở'", 'order' => 'cost ASC', 'limit' => 50]) : [];
    }

    /** Phiếu đổi quà gần đây của một người. */
    public static function myRedemptions(string $user, int $limit = 5): array
    {
        return Records::ready() ? Records::query('SELECT id, reward_name, cost, status, created_at FROM ka_game_redemptions WHERE username = ? ORDER BY id DESC LIMIT ' . (int) $limit, [$user]) : [];
    }

    /** Đổi quà: trừ KA COIN, giảm số lượng, tạo phiếu "Chờ trao" và báo quản lý. */
    public static function redeem(string $user, int $rewardId): array
    {
        $pdo = self::pdo();
        if (!$pdo || !Records::ready()) {
            return ['ok' => false, 'msg' => 'Chưa kết nối cơ sở dữ liệu.'];
        }
        $pdo->beginTransaction();
        try {
            $pdo->prepare('SELECT id FROM users WHERE username = ? FOR UPDATE')->execute([$user]);
            $st = $pdo->prepare("SELECT id, name, cost, stock, active FROM ka_game_rewards WHERE id = ? FOR UPDATE");
            $st->execute([$rewardId]);
            $r = $st->fetch();
            if (!$r || $r['active'] !== 'Đang mở') {
                $pdo->rollBack();
                return ['ok' => false, 'msg' => 'Quà này không còn mở để đổi.'];
            }
            $cost = max(0, (int) $r['cost']);
            if ($r['stock'] !== null && (int) $r['stock'] <= 0) {
                $pdo->rollBack();
                return ['ok' => false, 'msg' => 'Quà này đã hết.'];
            }
            $bal = (int) self::balance($user);
            if ($bal < $cost) {
                $pdo->rollBack();
                return ['ok' => false, 'msg' => 'Chưa đủ KA COIN: cần ' . num($cost) . ', đang có ' . num($bal) . '.', 'balance' => $bal];
            }
            $pdo->prepare("INSERT INTO ka_coin_ledger (username, amount, reason, note) VALUES (?, ?, 'redeem', ?)")->execute([$user, -$cost, mb_substr('Đổi quà: ' . $r['name'], 0, 190)]);
            if ($r['stock'] !== null) {
                $pdo->prepare('UPDATE ka_game_rewards SET stock = stock - 1 WHERE id = ?')->execute([$rewardId]);
            }
            $pdo->prepare("INSERT INTO ka_game_redemptions (reward_name, reward_id, username, cost, status, created_by) VALUES (?, ?, ?, ?, 'Chờ trao', ?)")
                ->execute([$r['name'], $rewardId, $user, $cost, $user]);
            $rid = (int) $pdo->lastInsertId();
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('Game redeem: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Không lưu được, thử lại sau.'];
        }
        $name = Users::names()[$user] ?? $user;
        foreach (Users::all(true) as $u) {
            if (in_array($u['level'], ['admin', 'manager'], true) && $u['username'] !== $user) {
                Notify::send($u['username'], 'gift', $name . ' đổi quà "' . $r['name'] . '" (' . num($cost) . ' KA COIN), cần trao quà', url('ql', ['e' => 'game_redemptions', 'id' => $rid]));
            }
        }
        Records::log('doi-qua', 'game_redemptions', $rid, 'Đổi quà "' . $r['name'] . '" (-' . num($cost) . ' KA COIN)');
        return ['ok' => true, 'msg' => 'Đã đổi "' . $r['name'] . '" (-' . num($cost) . ' KA COIN). Quản lý sẽ trao quà cho anh/chị.', 'balance' => self::balance($user)];
    }

    /** Huỷ phiếu đổi quà: hoàn KA COIN và trả lại số lượng quà. */
    public static function refund(string $user, int $coins, string $note, int $rewardId = 0): void
    {
        $pdo = self::pdo();
        if (!$pdo || $user === '' || $coins <= 0) {
            return;
        }
        $pdo->prepare("INSERT INTO ka_coin_ledger (username, amount, reason, note) VALUES (?, ?, 'refund', ?)")->execute([$user, $coins, mb_substr($note, 0, 190)]);
        if ($rewardId) {
            $pdo->prepare('UPDATE ka_game_rewards SET stock = stock + 1 WHERE id = ? AND stock IS NOT NULL')->execute([$rewardId]);
        }
    }

    // ------------------------------------------------------------------ Giải đấu

    /** Khoá trò chơi theo tên hiển thị (cột game của giải đấu). */
    public static function keyOf(string $name): ?string
    {
        foreach (self::GAMES as $k => $g) {
            if ($g['name'] === $name) {
                return $k;
            }
        }
        return null;
    }

    /** Giải đang diễn ra / sắp diễn ra / vừa kết thúc (30 ngày) kèm bảng điểm. */
    public static function tournaments(string $me): array
    {
        if (!Records::ready() || !self::pdo()) {
            return [];
        }
        $rows = Records::rows('tournaments', ['where' => 't.end_date >= ?', 'params' => [date('Y-m-d', strtotime('-30 day'))], 'order' => 'end_date >= CURDATE() DESC, start_date ASC', 'limit' => 8]);
        foreach ($rows as &$t) {
            $today = date('Y-m-d');
            $t['phase'] = $today < $t['start_date'] ? 'Sắp diễn ra' : ($today > $t['end_date'] ? 'Đã kết thúc' : 'Đang diễn ra');
            $t['players'] = array_column(Records::query('SELECT username FROM ka_tournament_players WHERE tournament_id = ?', [$t['id']]), 'username');
            $t['joined'] = in_array($me, $t['players'], true);
            $t['standings'] = self::standings($t);
            $t['playable'] = self::keyOf((string) $t['game']) !== null;
        }
        return $rows;
    }

    /** Bảng điểm: thắng 3, hoà 1; chỉ tính ván của người đã tham gia, trong thời gian giải. */
    public static function standings(array $t): array
    {
        $key = self::keyOf((string) $t['game']);
        if (!$key) {
            return [];
        }
        $rows = Records::query("SELECT p.username, COALESCE(SUM(r.result = 'win'),0) w, COALESCE(SUM(r.result = 'draw'),0) d, COALESCE(SUM(r.result = 'lose'),0) l
            FROM ka_tournament_players p LEFT JOIN ka_game_results r ON r.username = p.username AND r.game = ? AND r.created_at >= ? AND r.created_at < ? + INTERVAL 1 DAY
            WHERE p.tournament_id = ? GROUP BY p.username", [$key, $t['start_date'], $t['end_date'], $t['id']]);
        $names = Users::names();
        foreach ($rows as &$r) {
            $r['pts'] = 3 * (int) $r['w'] + (int) $r['d'];
            $r['name'] = $names[$r['username']] ?? $r['username'];
        }
        usort($rows, static fn ($a, $b) => [$b['pts'], $b['w'], $a['l']] <=> [$a['pts'], $a['w'], $b['l']]);
        return $rows;
    }

    public static function join(string $user, int $id): array
    {
        $t = Records::ready() ? Records::find('tournaments', $id) : null;
        if (!$t || !self::pdo()) {
            return ['ok' => false, 'msg' => 'Không tìm thấy giải đấu.'];
        }
        if (date('Y-m-d') > $t['end_date']) {
            return ['ok' => false, 'msg' => 'Giải đã kết thúc.'];
        }
        self::pdo()->prepare('INSERT IGNORE INTO ka_tournament_players (tournament_id, username) VALUES (?, ?)')->execute([$id, $user]);
        Records::log('tham-gia', 'tournaments', $id, 'Tham gia giải "' . $t['name'] . '"');
        return ['ok' => true, 'msg' => 'Đã đăng ký giải "' . $t['name'] . '". Chơi ' . $t['game'] . ' trong thời gian giải để ghi điểm.'];
    }

    /** Trao giải cho người nhất khi giải đã kết thúc (quản lý hoặc người tạo giải). */
    public static function award(int $id): array
    {
        $t = Records::ready() ? Records::find('tournaments', $id) : null;
        if (!$t || !self::pdo()) {
            return ['ok' => false, 'msg' => 'Không tìm thấy giải đấu.'];
        }
        if (!Perm::isManager() && ($t['created_by'] ?? '') !== Perm::me()['username']) {
            return ['ok' => false, 'msg' => 'Chỉ quản lý hoặc người tạo giải mới trao giải được.'];
        }
        if (date('Y-m-d') <= $t['end_date']) {
            return ['ok' => false, 'msg' => 'Giải chưa kết thúc (kết thúc ' . date('d/m/Y', strtotime($t['end_date'])) . ').'];
        }
        if (!empty($t['awarded_at'])) {
            return ['ok' => false, 'msg' => 'Giải này đã trao rồi.'];
        }
        $top = self::standings($t)[0] ?? null;
        if (!$top || $top['pts'] <= 0) {
            return ['ok' => false, 'msg' => 'Chưa ai ghi điểm trong giải này.'];
        }
        $pdo = self::pdo();
        $up = $pdo->prepare('UPDATE ka_tournaments SET winner = ?, awarded_at = NOW() WHERE id = ? AND awarded_at IS NULL');
        $up->execute([$top['username'], $id]);
        if ($up->rowCount() !== 1) {
            return ['ok' => false, 'msg' => 'Giải này đã trao rồi.'];
        }
        $prize = max(0, (int) $t['prize']);
        if ($prize > 0) {
            $pdo->prepare("INSERT INTO ka_coin_ledger (username, amount, reason, note) VALUES (?, ?, 'prize', ?)")->execute([$top['username'], $prize, mb_substr('Vô địch giải ' . $t['name'], 0, 190)]);
        }
        Notify::send($top['username'], 'trophy', 'Chúc mừng! Bạn vô địch giải "' . $t['name'] . '"' . ($prize ? ' (+' . num($prize) . ' KA COIN)' : ''), url('khu-thu-gian') . '#giai-dau');
        Records::log('trao-giai', 'tournaments', $id, 'Trao giải "' . $t['name'] . '" cho ' . $top['name'] . ($prize ? ' (+' . num($prize) . ' KA COIN)' : ''));
        return ['ok' => true, 'msg' => 'Đã trao giải cho ' . $top['name'] . '.'];
    }
}

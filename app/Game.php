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
}

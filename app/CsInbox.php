<?php
declare(strict_types=1);

/**
 * Hộp thư khách hàng (Chăm sóc khách hàng): gom tin nhắn khách từ TikTok Shop, Shopee, Facebook Messenger
 * về một chỗ, lưu MySQL, mỗi sàn một tab. Từng sàn có lớp riêng (CsTikTok, CsShopee, CsFacebook) lo việc gọi API;
 * lớp này lo bảng, tìm kiếm, ảnh đại diện và hiển thị chung.
 *
 * Nội dung tin được chuẩn hoá về 1 dạng JSON: text, image, video, cover, product_id, order_id, title, link
 * với type = TEXT | IMAGE | VIDEO | STICKER | PRODUCT | ORDER | SYSTEM | FILE | OTHER.
 */
final class CsInbox
{
    public const PLATFORMS = ['tiktok' => 'TikTok Shop', 'shopee' => 'Shopee', 'facebook' => 'Facebook', 'zalo' => 'Zalo OA'];

    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!self::$ready) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS cs_convs (
                platform VARCHAR(10) NOT NULL,
                account VARCHAR(40) NOT NULL,
                id VARCHAR(80) NOT NULL,
                buyer_id VARCHAR(80) NOT NULL DEFAULT \'\',
                buyer_name VARCHAR(190) NOT NULL DEFAULT \'\',
                avatar_url VARCHAR(1000) NOT NULL DEFAULT \'\',
                avatar_file VARCHAR(120) NOT NULL DEFAULT \'\',
                unread INT UNSIGNED NOT NULL DEFAULT 0,
                last_text VARCHAR(500) NOT NULL DEFAULT \'\',
                last_time INT UNSIGNED NOT NULL DEFAULT 0,
                last_from_buyer TINYINT NOT NULL DEFAULT 0,
                can_reply TINYINT NOT NULL DEFAULT 1,
                extra VARCHAR(500) NOT NULL DEFAULT \'\',
                msgs_at INT UNSIGNED NOT NULL DEFAULT 0,
                seen_at INT UNSIGNED NOT NULL DEFAULT 0,
                full_at INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (platform, account, id),
                KEY idx_last (platform, last_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS cs_msgs (
                platform VARCHAR(10) NOT NULL,
                account VARCHAR(40) NOT NULL,
                id VARCHAR(100) NOT NULL,
                conv_id VARCHAR(80) NOT NULL,
                type VARCHAR(20) NOT NULL DEFAULT \'TEXT\',
                content MEDIUMTEXT NULL,
                from_buyer TINYINT NOT NULL DEFAULT 0,
                sender_name VARCHAR(190) NOT NULL DEFAULT \'\',
                sent_by VARCHAR(60) NOT NULL DEFAULT \'\',
                create_time INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (platform, account, id),
                KEY idx_conv (platform, account, conv_id, create_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS cs_state (
                platform VARCHAR(10) NOT NULL,
                account VARCHAR(40) NOT NULL,
                synced_at INT UNSIGNED NOT NULL DEFAULT 0,
                tried_at INT UNSIGNED NOT NULL DEFAULT 0,
                error TEXT NULL,
                job_json TEXT NULL,
                PRIMARY KEY (platform, account)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            // Bản đầu (PR 72) chưa có 2 cột này: thêm cột, không đụng dữ liệu cũ
            if (!$pdo->query("SHOW COLUMNS FROM cs_convs LIKE 'full_at'")->fetch()) {
                $pdo->exec('ALTER TABLE cs_convs ADD COLUMN full_at INT UNSIGNED NOT NULL DEFAULT 0'); // 0 = chưa lấy hết lịch sử tin
            }
            Records::addIndex('cs_msgs', 'idx_tra_loi', 'create_time, type, platform, account, conv_id, from_buyer, sent_by'); // tốc độ trả lời khách
            if (!$pdo->query("SHOW COLUMNS FROM cs_state LIKE 'job_json'")->fetch()) {
                $pdo->exec('ALTER TABLE cs_state ADD COLUMN job_json TEXT NULL'); // vị trí đang lấy toàn bộ hội thoại cũ
            }
            if (!$pdo->query("SHOW COLUMNS FROM cs_convs LIKE 'notified_at'")->fetch()) {
                $pdo->exec('ALTER TABLE cs_convs ADD COLUMN notified_at INT UNSIGNED NOT NULL DEFAULT 0'); // tin khách mới nhất đã báo người trực
                $pdo->exec('UPDATE cs_convs SET notified_at = last_time');
            }
            self::$ready = true;
        }
        return $pdo;
    }

    public static function q(string $sql, array $p = []): array
    {
        $st = self::db()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    public static function exec(string $sql, array $p = []): void
    {
        self::db()->prepare($sql)->execute($p);
    }

    // ------------------------------------------------------------------ Ghi dữ liệu (các lớp sàn gọi)

    /** Ghi / cập nhật 1 hội thoại. Trả về dòng cũ (null nếu mới) để biết có cần tải tin không. */
    public static function saveConv(string $platform, string $account, string $id, array $set): ?array
    {
        $old = self::q('SELECT * FROM cs_convs WHERE platform = ? AND account = ? AND id = ?', [$platform, $account, $id])[0] ?? null;
        $set['seen_at'] = time();
        foreach (['buyer_name' => 190, 'avatar_url' => 1000, 'last_text' => 500, 'extra' => 500, 'buyer_id' => 80] as $k => $len) {
            if (isset($set[$k])) {
                $set[$k] = mb_substr((string) $set[$k], 0, $len);
            }
        }
        if ($old) {
            // Không xoá tên / ảnh / tin cuối đã có khi lần này sàn không trả
            foreach (['buyer_name', 'avatar_url', 'last_text', 'buyer_id'] as $k) {
                if (array_key_exists($k, $set) && (string) $set[$k] === '') {
                    unset($set[$k]);
                }
            }
            if (isset($set['last_time']) && (int) $set['last_time'] < (int) $old['last_time']) {
                unset($set['last_time'], $set['last_text'], $set['last_from_buyer']);
            }
        }
        $cols = array_keys($set);
        $sql = 'INSERT INTO cs_convs (platform, account, id' . ($cols ? ', ' . implode(', ', $cols) : '') . ') VALUES (?, ?, ?' . str_repeat(', ?', count($cols)) . ')'
            . ' ON DUPLICATE KEY UPDATE ' . ($cols ? implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $cols)) : 'id = id');
        self::exec($sql, array_merge([$platform, $account, $id], array_values($set)));
        return $old;
    }

    /**
     * Ghi tin nhắn đã chuẩn hoá: mỗi phần tử ['id','type','content'(array),'from_buyer','sender_name','create_time','sent_by'?].
     */
    public static function saveMessages(string $platform, string $account, string $convId, array $msgs): int
    {
        $st = self::db()->prepare('INSERT INTO cs_msgs (platform, account, id, conv_id, type, content, from_buyer, sender_name, sent_by, create_time)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE type = VALUES(type), content = VALUES(content), from_buyer = VALUES(from_buyer),
            sender_name = VALUES(sender_name), create_time = VALUES(create_time), sent_by = IF(VALUES(sent_by) <> \'\', VALUES(sent_by), sent_by)');
        $n = 0;
        foreach ($msgs as $m) {
            $id = (string) ($m['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $st->execute([$platform, $account, mb_substr($id, 0, 100), $convId, (string) ($m['type'] ?? 'TEXT'),
                json_encode(array_filter((array) ($m['content'] ?? []), static fn ($v) => $v !== null && $v !== ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                (int) (bool) ($m['from_buyer'] ?? false), mb_substr((string) ($m['sender_name'] ?? ''), 0, 190), mb_substr((string) ($m['sent_by'] ?? ''), 0, 60), (int) ($m['create_time'] ?? 0)]);
            $n++;
        }
        return $n;
    }

    /** Tin cuối của hội thoại tính lại từ bảng tin nhắn (khi đã có tin). */
    public static function refreshLast(string $platform, string $account, string $convId): void
    {
        $m = self::q('SELECT type, content, from_buyer, create_time FROM cs_msgs WHERE platform = ? AND account = ? AND conv_id = ? AND type <> \'SYSTEM\'
            ORDER BY create_time DESC LIMIT 1', [$platform, $account, $convId])[0] ?? null;
        if ($m) {
            self::exec('UPDATE cs_convs SET last_text = ?, last_time = GREATEST(last_time, ?), last_from_buyer = ?, msgs_at = ? WHERE platform = ? AND account = ? AND id = ?',
                [mb_substr(self::preview((string) $m['type'], json_decode((string) $m['content'], true) ?: []), 0, 500), (int) $m['create_time'], (int) $m['from_buyer'], time(), $platform, $account, $convId]);
        } else {
            self::exec('UPDATE cs_convs SET msgs_at = ? WHERE platform = ? AND account = ? AND id = ?', [time(), $platform, $account, $convId]);
        }
    }

    public static function setState(string $platform, string $account, ?string $error): void
    {
        $ok = $error === null;
        self::exec('INSERT INTO cs_state (platform, account, synced_at, tried_at, error) VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE synced_at = IF(VALUES(error) IS NULL, VALUES(synced_at), synced_at), tried_at = VALUES(tried_at), error = VALUES(error)',
            [$platform, $account, $ok ? time() : 0, time(), $error]);
    }

    /** Tiến độ lấy toàn bộ hội thoại cũ của 1 tài khoản: ['token' => vị trí trang, 'done' => đã xong]. */
    public static function job(string $platform, string $account): array
    {
        $r = self::q('SELECT job_json FROM cs_state WHERE platform = ? AND account = ?', [$platform, $account])[0] ?? null;
        return json_decode((string) ($r['job_json'] ?? ''), true) ?: [];
    }

    public static function saveJob(string $platform, string $account, array $job): void
    {
        self::exec('INSERT INTO cs_state (platform, account, job_json) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE job_json = VALUES(job_json)',
            [$platform, $account, json_encode($job)]);
    }

    /** Tiến độ lấy lịch sử (cho trang): số hội thoại đã lấy đủ tin / tổng, danh sách đã quét hết chưa. */
    public static function backfill(string $platform): array
    {
        $r = self::q('SELECT COUNT(*) total, SUM(full_at > 0) full FROM cs_convs WHERE platform = ?', [$platform])[0] ?? [];
        $listDone = true;
        foreach (self::q('SELECT job_json FROM cs_state WHERE platform = ? AND job_json IS NOT NULL', [$platform]) as $s) {
            $j = json_decode((string) $s['job_json'], true) ?: [];
            $listDone = $listDone && !empty($j['done']);
        }
        return ['total' => (int) ($r['total'] ?? 0), 'full' => (int) ($r['full'] ?? 0), 'list_done' => $listDone];
    }

    // ------------------------------------------------------------------ Ảnh đại diện (link sàn có hạn => tải về máy chủ)

    public static function syncAvatars(int $deadline, int $max = 30): int
    {
        $n = 0;
        foreach (self::q("SELECT platform, account, id, avatar_url, avatar_file FROM cs_convs WHERE avatar_url <> '' ORDER BY avatar_file = '' DESC, last_time DESC LIMIT 300") as $r) {
            if ($n >= $max || time() > $deadline - 3) {
                break;
            }
            $file = sha1((string) strtok((string) $r['avatar_url'], '?')) . '.jpg';
            $abs = Records::uploadDir() . '/cs/' . $file;
            if ($r['avatar_file'] === $file && is_file($abs)) {
                continue;
            }
            $n++;
            if (is_file($abs) || ProductImages::download((string) $r['avatar_url'], $abs)) {
                self::exec('UPDATE cs_convs SET avatar_file = ? WHERE platform = ? AND account = ? AND id = ?', [$file, $r['platform'], $r['account'], $r['id']]);
            }
        }
        return $n;
    }

    public static function avatarPath(string $file): ?string
    {
        if (!preg_match('/^[a-f0-9]{40}\.jpg$/', $file)) {
            return null;
        }
        $p = Records::uploadDir() . '/cs/' . $file;
        return is_file($p) ? $p : null;
    }

    /** Ảnh tròn của khách: ảnh thật đã tải về, chưa có thì chữ cái đầu. */
    public static function avatarHtml(array $c, int $size = 40): string
    {
        $st = 'width:' . $size . 'px;height:' . $size . 'px;border-radius:50%;flex:none;object-fit:cover;vertical-align:middle;border:1px solid rgba(242,195,81,.45)';
        if (($c['avatar_file'] ?? '') !== '' && self::avatarPath((string) $c['avatar_file'])) {
            return '<img src="' . e(url('cs-anh', ['f' => $c['avatar_file']])) . '" alt="" loading="lazy" style="' . $st . '">';
        }
        $name = trim((string) ($c['buyer_name'] ?? '')) ?: '?';
        $ch = mb_strtoupper(mb_substr($name, 0, 1));
        return '<span style="' . $st . ';display:inline-flex;align-items:center;justify-content:center;background:rgba(242,195,81,.12);color:#f2c351;font-weight:700;font-size:' . (int) ($size * .42) . 'px">' . e($ch) . '</span>';
    }

    // ------------------------------------------------------------------ Đọc cho trang

    /** Chữ ngắn để xem trước tin cuối. */
    public static function preview(string $type, array $c): string
    {
        return match ($type) {
            'TEXT', 'SYSTEM' => (string) ($c['text'] ?? ''),
            'IMAGE' => '[Hình ảnh]',
            'VIDEO' => '[Video]',
            'STICKER' => '[Nhãn dán]',
            'PRODUCT' => '[Sản phẩm] ' . ($c['title'] ?? ''),
            'ORDER' => '[Đơn hàng] ' . ($c['order_id'] ?? ''),
            'FILE' => '[Tệp] ' . ($c['title'] ?? ''),
            default => (string) ($c['text'] ?? '[Tin nhắn]'),
        };
    }

    public static function where(string $platform, string $filter, string $q, string $account = ''): array
    {
        $w = ['c.platform = ?'];
        $p = [$platform];
        if ($account !== '') {
            $w[] = 'c.account = ?';
            $p[] = $account;
        }
        if ($filter === 'unread') {
            $w[] = 'c.unread > 0';
        } elseif ($filter === 'unreplied') {
            $w[] = 'c.last_from_buyer = 1';
        }
        if ($q !== '') {
            $w[] = '(c.buyer_name LIKE ? OR c.last_text LIKE ? OR c.buyer_id = ? OR EXISTS (SELECT 1 FROM cs_msgs m WHERE m.platform = c.platform AND m.account = c.account AND m.conv_id = c.id AND m.content LIKE ?))';
            array_push($p, "%$q%", "%$q%", $q, '%' . trim(json_encode($q, JSON_UNESCAPED_UNICODE), '"') . '%');
        }
        return [implode(' AND ', $w), $p];
    }

    /** @return array{rows:list<array>, total:int} */
    public static function conversations(string $platform, string $filter, string $q, int $page, int $per = 30, string $account = ''): array
    {
        [$w, $p] = self::where($platform, $filter, $q, $account);
        $total = (int) (self::q("SELECT COUNT(*) n FROM cs_convs c WHERE $w", $p)[0]['n'] ?? 0);
        $rows = self::q("SELECT c.* FROM cs_convs c WHERE $w ORDER BY c.unread > 0 DESC, c.last_time DESC LIMIT " . (int) $per . ' OFFSET ' . (int) (max(0, $page - 1) * $per), $p);
        return ['rows' => $rows, 'total' => $total];
    }

    public static function conversation(string $platform, string $account, string $id): ?array
    {
        return self::q('SELECT * FROM cs_convs WHERE platform = ? AND account = ? AND id = ?', [$platform, $account, $id])[0] ?? null;
    }

    public static function messages(string $platform, string $account, string $convId, int $limit = 300): array
    {
        $rows = self::q('SELECT * FROM cs_msgs WHERE platform = ? AND account = ? AND conv_id = ? ORDER BY create_time DESC, id DESC LIMIT ' . (int) $limit, [$platform, $account, $convId]);
        return array_reverse($rows);
    }

    /** @return array<string,array{total:int,unread_convs:int,unread_msgs:int,unreplied:int}> */
    public static function counts(): array
    {
        $out = [];
        foreach (array_keys(self::PLATFORMS) as $pf) {
            $out[$pf] = ['total' => 0, 'unread_convs' => 0, 'unread_msgs' => 0, 'unreplied' => 0, 'today' => 0];
        }
        $rows = self::q('SELECT platform, COUNT(*) total, SUM(unread > 0) unread_convs, COALESCE(SUM(unread),0) unread_msgs, SUM(last_from_buyer = 1) unreplied,
            SUM(last_time >= ?) today FROM cs_convs GROUP BY platform', [strtotime('today')]);
        foreach ($rows as $r) {
            if (isset($out[$r['platform']])) {
                $out[$r['platform']] = array_map('intval', array_diff_key($r, ['platform' => 1]));
            }
        }
        return $out;
    }

    /**
     * Tốc độ trả lời khách trong $days ngày: mỗi lượt khách nhắn (chuỗi tin liền nhau của khách) tính tới tin đầu tiên của shop.
     * Theo kênh và theo người trả lời (sent_by = gửi từ CRM; trống = trả lời trên app sàn / Zalo / Messenger).
     * @return array{platform: array<string,array>, staff: array<string,array>, waiting: int}
     */
    public static function responseStats(int $days = 7, ?int $now = null): array
    {
        $now ??= time();
        $from = $now - $days * 86400;
        $rows = self::q("SELECT platform, account, conv_id, from_buyer, sent_by, create_time FROM cs_msgs WHERE create_time >= ? AND create_time <= ? AND type <> 'SYSTEM'
            ORDER BY platform, account, conv_id, create_time, id", [$from, $now]);
        $plat = [];
        $staff = [];
        $waiting = 0;
        $add = static function (array &$bucket, string $k, int $rt): void {
            $bucket[$k]['times'][] = $rt;
        };
        $key = '';
        $pending = null;
        $flush = static function () use (&$pending, &$waiting, $now): void {
            if ($pending !== null && $now - $pending > 3600) {
                $waiting++;
            }
        };
        foreach ($rows as $r) {
            $k = $r['platform'] . '|' . $r['account'] . '|' . $r['conv_id'];
            if ($k !== $key) {
                $flush();
                $key = $k;
                $pending = null;
            }
            $t = (int) $r['create_time'];
            if ((int) $r['from_buyer']) {
                $pending ??= $t;
            } elseif ($pending !== null) {
                $rt = max(0, $t - $pending);
                $add($plat, (string) $r['platform'], $rt);
                $add($staff, (string) $r['sent_by'], $rt);
                $pending = null;
            }
        }
        $flush();
        $sum = static function (array $b): array {
            $out = [];
            foreach ($b as $k => $x) {
                $ts = $x['times'];
                sort($ts);
                $n = count($ts);
                $out[$k] = ['n' => $n, 'median' => $ts[intdiv($n, 2)], 'avg' => (int) round(array_sum($ts) / $n),
                    'fast' => (int) round(100 * count(array_filter($ts, static fn ($v) => $v <= 900)) / $n)];
            }
            uasort($out, static fn ($a, $b) => $a['median'] <=> $b['median']);
            return $out;
        };
        return ['platform' => $sum($plat), 'staff' => $sum($staff), 'waiting' => $waiting];
    }

    /**
     * Số điện thoại khách tự gõ trong hội thoại (tin của khách, mới nhất trước), chuẩn hoá 0xxxxxxxxx,
     * kèm khách hàng CRM trùng số (nếu có). @return list<array{phone:string,customer:?array}>
     */
    public static function phones(array $msgs): array
    {
        $found = [];
        foreach (array_reverse($msgs) as $m) {
            if (!(int) $m['from_buyer']) {
                continue;
            }
            $text = (string) ((json_decode((string) $m['content'], true) ?: [])['text'] ?? '');
            if (!preg_match_all('/(?<!\d)(?:\+?84|0)(?:[\s.\-]?\d){9}(?!\d)/', $text, $mm)) {
                continue;
            }
            foreach ($mm[0] as $raw) {
                $d = preg_replace('/\D/', '', $raw) ?? '';
                $d = str_starts_with($d, '84') ? '0' . substr($d, 2) : $d;
                if (preg_match('/^0[35789]\d{8}$/', $d)) {
                    $found[$d] = true;
                }
            }
            if (count($found) >= 3) {
                break;
            }
        }
        $out = [];
        foreach (array_keys($found) as $ph) {
            $c = null;
            try {
                $c = Records::query("SELECT id, name FROM ka_customers WHERE REPLACE(REPLACE(REPLACE(phone, ' ', ''), '.', ''), '-', '') IN (?, ?) ORDER BY id LIMIT 1", [$ph, '84' . substr($ph, 1)])[0] ?? null;
            } catch (Throwable) {
            }
            $out[] = ['phone' => $ph, 'customer' => $c];
        }
        return $out;
    }

    /** 75 giây => "1 phút", 5400 => "1 giờ 30 phút". */
    public static function dur(int $s): string
    {
        if ($s < 60) {
            return $s . ' giây';
        }
        if ($s < 3600) {
            return intdiv($s, 60) . ' phút';
        }
        if ($s < 86400) {
            return intdiv($s, 3600) . ' giờ' . (intdiv($s % 3600, 60) ? ' ' . intdiv($s % 3600, 60) . ' phút' : '');
        }
        return intdiv($s, 86400) . ' ngày' . (intdiv($s % 86400, 3600) ? ' ' . intdiv($s % 86400, 3600) . ' giờ' : '');
    }

    /** Tình trạng từng sàn: đã cấu hình app chưa, tài khoản nào đã kết nối, lần cập nhật, lỗi. */
    public static function status(): array
    {
        $state = [];
        foreach (self::q('SELECT * FROM cs_state') as $r) {
            $state[$r['platform']][$r['account']] = $r;
        }
        $acc = static function (string $pf, string $id, string $name) use ($state): array {
            $s = $state[$pf][$id] ?? [];
            return ['id' => $id, 'name' => $name, 'synced_at' => (int) ($s['synced_at'] ?? 0), 'error' => $s['error'] ?? null];
        };
        $out = [];
        $tt = TikTokShop::configured() ? TikTokShop::shops() : [];
        $out['tiktok'] = ['configured' => TikTokShop::configured(), 'accounts' => array_map(static fn ($s) => $acc('tiktok', (string) $s['shop_id'], (string) ($s['shop_name'] ?: $s['shop_id'])), $tt), 'connect' => url('tiktok')];
        $sp = Shopee::configured() ? Shopee::shops() : [];
        $out['shopee'] = ['configured' => Shopee::configured(), 'accounts' => array_map(static fn ($s) => $acc('shopee', (string) $s['shop_id'], (string) ($s['shop_name'] ?: $s['shop_id'])), $sp), 'connect' => url('shopee')];
        $fb = Facebook::configured() ? Facebook::pages() : [];
        $out['facebook'] = ['configured' => Facebook::configured(), 'accounts' => array_map(static fn ($s) => $acc('facebook', (string) $s['page_id'], (string) $s['name']), $fb), 'connect' => url('fb-ket-noi')];
        $zl = Zalo::configured() ? Zalo::oas() : [];
        $out['zalo'] = ['configured' => Zalo::configured(), 'accounts' => array_map(static fn ($s) => $acc('zalo', (string) $s['oa_id'], (string) $s['name']), $zl), 'connect' => url('zalo-ket-noi')];
        return $out;
    }

    // ------------------------------------------------------------------ Đồng bộ (AutoSync gọi, cron 10 phút)

    /** @return string[] dòng kết quả */
    public static function syncAll(int $deadline, bool $force = false): array
    {
        $out = [];
        $jobs = [];
        if (TikTokShop::configured()) {
            foreach (TikTokShop::shops() as $s) {
                $jobs[] = ['tiktok', (string) $s['shop_id'], (string) $s['shop_name'], static fn (int $d) => CsTikTok::sync($s, $d)];
            }
        }
        if (Shopee::configured()) {
            foreach (Shopee::shops() as $s) {
                $jobs[] = ['shopee', (string) $s['shop_id'], (string) $s['shop_name'], static fn (int $d) => CsShopee::sync($s, $d)];
            }
        }
        if (Facebook::configured()) {
            foreach (Facebook::pages() as $s) {
                $jobs[] = ['facebook', (string) $s['page_id'], (string) $s['name'], static fn (int $d) => CsFacebook::sync($s, $d)];
            }
        }
        if (Zalo::configured()) {
            foreach (Zalo::oas() as $s) {
                $jobs[] = ['zalo', (string) $s['oa_id'], (string) $s['name'], static fn (int $d) => CsZalo::sync($s, $d)];
            }
        }
        $left = count($jobs);
        foreach ($jobs as [$pf, $id, $name, $fn]) {
            // Chia đều thời gian: một shop đang lấy lịch sử dài không được chiếm hết lượt của các trang khác
            $slice = min($deadline, time() + max(15, intdiv(max(0, $deadline - time()), max(1, $left))));
            $left--;
            if (time() > $deadline - 8) {
                break;
            }
            $st = self::q('SELECT error, tried_at FROM cs_state WHERE platform = ? AND account = ?', [$pf, $id])[0] ?? null;
            if (!$force && $st && $st['error'] !== null && (int) $st['tried_at'] > time() - 540) {
                continue; // vừa lỗi (VD thiếu quyền): thử lại ở lượt 10 phút sau
            }
            try {
                $r = $fn($slice);
                self::setState($pf, $id, null);
                $out[] = 'Tin nhắn ' . self::PLATFORMS[$pf] . ' ' . $name . ': ' . $r['convs'] . ' hội thoại, ' . $r['msgs'] . ' tin';
            } catch (Throwable $e) {
                $msg = self::friendly($pf, $e->getMessage());
                self::setState($pf, $id, $msg);
                $out[] = 'Tin nhắn ' . self::PLATFORMS[$pf] . ' ' . $name . ' LỖI: ' . $msg;
            }
        }
        try {
            CsNotify::run(); // tin khách vừa lấy về => báo người trực
        } catch (Throwable $e) {
            error_log('CsNotify: ' . $e->getMessage());
        }
        if (time() < $deadline - 5) {
            try {
                self::syncAvatars($deadline);
            } catch (Throwable $e) {
                error_log('CS avatars: ' . $e->getMessage());
            }
        }
        return $out;
    }

    /** Lỗi thiếu quyền => nói đúng ô cần tích. */
    /** Câu mẫu gợi ý lần đầu (quản lý sửa / xoá được). */
    public const QUICK_DEFAULT = [
        ['Chào khách', 'Dạ em chào {ten} ạ! Shop có thể hỗ trợ gì cho mình ạ?'],
        ['Xin SĐT + địa chỉ', 'Dạ {ten} cho em xin số điện thoại và địa chỉ nhận hàng để em lên đơn cho mình nhé ạ.'],
        ['Đã lên đơn', 'Dạ em đã lên đơn cho {ten} rồi ạ, hàng sẽ được giao trong 2–4 ngày. Mình để ý điện thoại giúp em nhé!'],
        ['Cảm ơn', 'Dạ shop cảm ơn {ten} đã ủng hộ ạ! Dùng thấy ưng mình để lại đánh giá giúp shop nhé ❤️'],
    ];

    /** Câu trả lời nhanh (ka_settings cs_quick). @return list<array{0:string,1:string}> */
    public static function quick(): array
    {
        $raw = Settings::get('cs_quick');
        if ($raw === null || $raw === '') {
            return self::QUICK_DEFAULT;
        }
        $l = json_decode((string) $raw, true);
        return is_array($l) ? array_values(array_filter($l, static fn ($x) => is_array($x) && count($x) === 2)) : self::QUICK_DEFAULT;
    }

    /** Lưu từ ô nhập: mỗi dòng "Tiêu đề | Nội dung". Trả số mẫu đã lưu. */
    public static function saveQuick(string $text): int
    {
        $out = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $parts = array_map('trim', explode('|', $line, 2));
            if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
                $out[] = [mb_substr($parts[0], 0, 30), mb_substr($parts[1], 0, 1000)];
            }
        }
        Settings::set('cs_quick', json_encode(array_slice($out, 0, 30), JSON_UNESCAPED_UNICODE));
        return count(array_slice($out, 0, 30));
    }

    public static function friendly(string $platform, string $msg): string
    {
        $m = strtolower($msg);
        if ($platform === 'tiktok' && (str_contains($m, '105005') || str_contains($m, 'scope') || str_contains($m, 'access denied'))) {
            return 'App CRM trên TikTok Shop chưa có quyền Customer Service. Vào partner.tiktokshop.com > App & Service > app CRM (6m66o6lbpoh0t) > Manage API, tích "Customer Service", lưu, rồi vào trang TikTok Shop của CRM bấm "Kết nối thêm shop". Khoảng 20 phút sau tin nhắn tự về.';
        }
        if ($platform === 'shopee' && (str_contains($m, 'permission') || str_contains($m, 'no_permission') || str_contains($m, 'access denied') || str_contains($m, 'invalid_partner'))) {
            return 'App Shopee chưa được cấp quyền Seller Chat. Trên open.shopee.com > App > app CRM > Permission, xin thêm "Seller Chat" (sellerchat), sau khi Shopee duyệt vào trang Shopee của CRM bấm kết nối lại shop.';
        }
        if ($platform === 'facebook' && (str_contains($m, '(#200)') || str_contains($m, '(#10)') || str_contains($m, 'permission') || str_contains($m, '(#190)') || str_contains($m, 'session has expired'))) {
            return 'Facebook từ chối đọc tin nhắn trang (' . mb_substr($msg, 0, 160) . '). Bấm "Kết nối Facebook" lại và tích đủ các quyền trang + tin nhắn.';
        }
        if ($platform === 'zalo' && (str_contains($m, '-216') || str_contains($m, '-220') || str_contains($m, 'hết hạn hoặc bị thu hồi'))) {
            return 'Kết nối Zalo OA đã hết hạn hoặc bị thu hồi. Quản lý bấm "Kết nối Zalo OA" lại (đăng nhập bằng tài khoản quản trị OA).';
        }
        return $msg;
    }

    // ------------------------------------------------------------------ Thao tác (trang gọi)

    public static function send(string $platform, string $account, string $convId, string $text): void
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 2000) {
            throw new RuntimeException('Tin nhắn trống hoặc dài quá 2.000 ký tự.');
        }
        $c = self::conversation($platform, $account, $convId) ?? throw new RuntimeException('Không tìm thấy hội thoại.');
        $me = (string) (Perm::me()['username'] ?? '');
        $id = match ($platform) {
            'tiktok' => CsTikTok::send($account, $convId, $text),
            'shopee' => CsShopee::send($account, $c, $text),
            'facebook' => CsFacebook::send($account, $c, $text),
            'zalo' => CsZalo::send($account, $c, $text),
        };
        self::saveMessages($platform, $account, $convId, [['id' => $id !== '' ? $id : 'crm-' . bin2hex(random_bytes(6)), 'type' => 'TEXT', 'content' => ['text' => $text],
            'from_buyer' => false, 'sender_name' => '', 'sent_by' => $me, 'create_time' => time()]]);
        self::refreshLast($platform, $account, $convId);
    }

    public static function markRead(string $platform, string $account, string $convId): void
    {
        $c = self::conversation($platform, $account, $convId) ?? throw new RuntimeException('Không tìm thấy hội thoại.');
        match ($platform) {
            'tiktok' => CsTikTok::markRead($account, $convId),
            'shopee' => CsShopee::markRead($account, $c),
            'facebook' => CsFacebook::markRead($account, $c),
            'zalo' => null, // Zalo không có API "đã xem": chỉ đánh dấu trong CRM
        };
        self::exec('UPDATE cs_convs SET unread = 0 WHERE platform = ? AND account = ? AND id = ?', [$platform, $account, $convId]);
    }

    public static function reload(string $platform, string $account, string $convId): int
    {
        $c = self::conversation($platform, $account, $convId) ?? throw new RuntimeException('Không tìm thấy hội thoại.');
        return match ($platform) {
            'tiktok' => CsTikTok::fetchMessages(TikTokShop::freshShop($account), $convId, 0, time() + 45), // lấy hết lịch sử
            'shopee' => CsShopee::fetchMessages(Shopee::freshShop((int) $account), $c, 5),
            'facebook' => CsFacebook::fetchMessages(Facebook::page($account) ?? throw new RuntimeException('Trang Facebook chưa kết nối.'), $c, 0, time() + 45),
            'zalo' => CsZalo::fetchMessages(Zalo::oa($account) ?? throw new RuntimeException('Zalo OA chưa kết nối.'), $convId, 0, time() + 45),
        };
    }

    // ------------------------------------------------------------------ Tra cứu sản phẩm / đơn cho thẻ trong tin

    public static function productInfo(string $platform, string $id): array
    {
        if ($id === '') {
            return [];
        }
        try {
            if ($platform === 'tiktok') {
                $r = self::q("SELECT title, image_thumb, image_url, price FROM tiktok_products WHERE product_id = ? ORDER BY image_url = '' LIMIT 1", [$id])[0] ?? null;
                return $r ? ['title' => $r['title'], 'image' => $r['image_thumb'] ?: $r['image_url'], 'price' => $r['price']] : [];
            }
            if ($platform === 'shopee') {
                $r = self::q("SELECT title, image_url, price FROM shopee_products WHERE item_id = ? ORDER BY image_url = '' LIMIT 1", [(int) $id])[0] ?? null;
                return $r ? ['title' => $r['title'], 'image' => $r['image_url'], 'price' => $r['price']] : [];
            }
        } catch (Throwable) {
        }
        return [];
    }

    public static function orderInfo(string $platform, string $id): array
    {
        if ($id === '') {
            return [];
        }
        try {
            if ($platform === 'tiktok') {
                $r = self::q('SELECT order_status, total_amount FROM tiktok_orders WHERE order_id = ? LIMIT 1', [$id])[0] ?? null;
                return $r ? ['status' => TikTokShop::statusLabel((string) $r['order_status'])[0], 'total' => $r['total_amount']] : [];
            }
            if ($platform === 'shopee') {
                $r = self::q('SELECT order_status, total_amount FROM shopee_orders WHERE order_sn = ? LIMIT 1', [$id])[0] ?? null;
                return $r ? ['status' => Shopee::statusLabel((string) $r['order_status'])[0], 'total' => $r['total_amount']] : [];
            }
        } catch (Throwable) {
        }
        return [];
    }
}

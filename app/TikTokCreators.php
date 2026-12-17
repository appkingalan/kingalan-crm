<?php
declare(strict_types=1);

/**
 * Phần "giống TikTok" của mục KOL/KOC: hồ sơ creator (ảnh, follower, GMV 30 ngày...), hộp thư tin nhắn với creator,
 * sản phẩm đang mở affiliate, duyệt / từ chối mẫu thử. Dữ liệu lấy từ TikTok Shop Affiliate API, lưu MySQL.
 *   - Hộp thư:  GET /affiliate_seller/202412/conversations, GET /affiliate_seller/202412/conversation/{id}/messages,
 *               POST /affiliate_seller/202412/conversations/{id}/messages (gửi), POST /affiliate_seller/202412/conversatons/read
 *               GET /affiliate_seller/202608/conversations/group_counts (số chưa đọc / chưa trả lời)
 *   - Hồ sơ:    POST /affiliate_seller/202608/marketplace_creators/search (keyword = username)  — quyền Read Creator Marketplace
 *   - Sản phẩm: POST /affiliate_seller/202405/open_collaborations/products/search
 *   - Mẫu thử:  POST /affiliate_seller/202507/sample_applications/{id}/review
 * Quyền app: Read/Manage Seller Affiliate Collaboration, Manage Affiliate Messages, Read Creator Marketplace.
 * Ảnh đại diện TikTok có hạn => tải về storage/uploads/creators, xem qua ?p=kol-anh.
 */
final class TikTokCreators
{
    private const CONVS = '/affiliate_seller/202412/conversations';
    private const MSGS = '/affiliate_seller/202412/conversation/%s/messages';
    private const SEND = '/affiliate_seller/202412/conversations/%s/messages';
    private const READ = '/affiliate_seller/202412/conversatons/read'; // TikTok viết sai chính tả trong đường dẫn
    private const COUNTS = '/affiliate_seller/202608/conversations/group_counts';
    private const MARKET = '/affiliate_seller/202608/marketplace_creators/search';
    /** Hợp tác mở CỦA SHOP (202405 products/search là chợ sản phẩm của mọi shop, không dùng). */
    private const PRODUCTS = '/affiliate_seller/202412/open_collaborations/search';
    /** Trang duyệt yêu cầu mẫu trên Affiliate Center của TikTok Shop (dùng khi API duyệt không mở cho shop). */
    public const SAMPLE_CENTER = 'https://affiliate.tiktok.com/product/sample-request?shop_region=VN';
    private const OPEN_CONV = '/affiliate_seller/202508/conversations';
    private const REVIEW = '/affiliate_seller/202507/sample_applications/%s/review';

    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = TikTokAffiliate::db();
        if (!self::$ready) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_aff_creators (
                username VARCHAR(120) PRIMARY KEY,
                open_id VARCHAR(120) NOT NULL DEFAULT \'\',
                im_id VARCHAR(80) NOT NULL DEFAULT \'\',
                nickname VARCHAR(190) NOT NULL DEFAULT \'\',
                avatar_url VARCHAR(1000) NOT NULL DEFAULT \'\',
                avatar_file VARCHAR(120) NOT NULL DEFAULT \'\',
                followers INT UNSIGNED NULL,
                gmv30 DECIMAL(15,2) NULL,
                video_gmv DECIMAL(15,2) NULL,
                live_gmv DECIMAL(15,2) NULL,
                avg_video_views INT UNSIGNED NULL,
                avg_live_uv INT UNSIGNED NULL,
                units_range VARCHAR(40) NOT NULL DEFAULT \'\',
                content_count INT UNSIGNED NULL,
                fulfillment VARCHAR(20) NOT NULL DEFAULT \'\',
                mcn VARCHAR(190) NOT NULL DEFAULT \'\',
                level TINYINT UNSIGNED NULL,
                tags VARCHAR(190) NOT NULL DEFAULT \'\',
                info_at INT UNSIGNED NOT NULL DEFAULT 0,
                market_at INT UNSIGNED NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_im (im_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_aff_convs (
                shop_id VARCHAR(40) NOT NULL,
                id VARCHAR(80) NOT NULL,
                username VARCHAR(120) NOT NULL DEFAULT \'\',
                im_id VARCHAR(80) NOT NULL DEFAULT \'\',
                unread INT UNSIGNED NOT NULL DEFAULT 0,
                last_text VARCHAR(500) NOT NULL DEFAULT \'\',
                last_time INT UNSIGNED NOT NULL DEFAULT 0,
                last_from_creator TINYINT NOT NULL DEFAULT 0,
                msgs_at INT UNSIGNED NOT NULL DEFAULT 0,
                seen_at INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (shop_id, id),
                KEY idx_last (last_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_aff_msgs (
                shop_id VARCHAR(40) NOT NULL,
                id VARCHAR(80) NOT NULL,
                conv_id VARCHAR(80) NOT NULL,
                idx BIGINT NOT NULL DEFAULT 0,
                type VARCHAR(40) NOT NULL DEFAULT \'\',
                content TEXT NULL,
                sender_id VARCHAR(80) NOT NULL DEFAULT \'\',
                from_creator TINYINT NOT NULL DEFAULT 0,
                sent_by VARCHAR(60) NOT NULL DEFAULT \'\',
                create_time INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (shop_id, id),
                KEY idx_conv (conv_id, create_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_aff_products (
                shop_id VARCHAR(40) NOT NULL,
                product_id VARCHAR(40) NOT NULL,
                title VARCHAR(255) NOT NULL DEFAULT \'\',
                image_url VARCHAR(1000) NOT NULL DEFAULT \'\',
                rate DECIMAL(7,2) NULL,
                comm_amount DECIMAL(15,2) NULL,
                price_min DECIMAL(15,2) NULL,
                price_max DECIMAL(15,2) NULL,
                units_sold INT UNSIGNED NULL,
                has_inventory TINYINT NOT NULL DEFAULT 1,
                detail_link VARCHAR(500) NOT NULL DEFAULT \'\',
                seen_at INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (shop_id, product_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            // SĐT / email creator tự nhắn trong hộp thư (lấy từ tin nhắn của creator)
            foreach (['phone' => "VARCHAR(20) NOT NULL DEFAULT ''", 'email' => "VARCHAR(190) NOT NULL DEFAULT ''", 'contact_at' => 'INT UNSIGNED NOT NULL DEFAULT 0'] as $col => $def) {
                if (!(int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tiktok_aff_creators' AND COLUMN_NAME = '$col'")->fetchColumn()) {
                    $pdo->exec("ALTER TABLE tiktok_aff_creators ADD COLUMN $col $def");
                }
            }
            // Cột thêm cho bảng đã có (chỉ thêm, không xoá)
            foreach (['showcase' => 'INT UNSIGNED NULL', 'content_creators' => 'INT UNSIGNED NULL', 'inventory' => 'INT NULL', 'collab_status' => "VARCHAR(30) NOT NULL DEFAULT ''"] as $col => $def) {
                if (!(int) $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tiktok_aff_products' AND COLUMN_NAME = '$col'")->fetchColumn()) {
                    $pdo->exec("ALTER TABLE tiktok_aff_products ADD COLUMN $col $def");
                }
            }
            self::$ready = true;
        }
        return $pdo;
    }

    private static function q(string $sql, array $p = []): array
    {
        $st = self::db()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    // ------------------------------------------------------------------ Hồ sơ creator

    /** Ghi thông tin creator, chỉ đè các ô có giá trị mới (không xoá số cũ khi nguồn không trả). */
    /** Lấy link ảnh từ trường TikTok: chuỗi, hoặc object {url | url_list | thumb_url_list ...}. */
    public static function pickUrl($v): string
    {
        if (is_string($v)) {
            $v = trim($v);
            return preg_match('#^https?://#i', $v) ? mb_substr($v, 0, 1000) : '';
        }
        if (is_array($v)) {
            foreach ($v as $x) {
                $u = self::pickUrl($x);
                if ($u !== '') {
                    return $u;
                }
            }
        }
        return '';
    }

    public static function upsertCreator(string $username, array $set): void
    {
        $username = mb_strtolower(ltrim(trim($username), '@'));
        if ($username === '') {
            return;
        }
        $set = array_filter($set, static fn ($v) => $v !== null && $v !== '');
        $cols = array_keys($set);
        $sql = 'INSERT INTO tiktok_aff_creators (username' . ($cols ? ', ' . implode(', ', $cols) : '') . ') VALUES (?' . str_repeat(', ?', count($cols)) . ')'
            . ' ON DUPLICATE KEY UPDATE ' . ($cols ? implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $cols)) : 'username = username');
        self::db()->prepare($sql)->execute(array_merge([$username], array_values($set)));
    }

    /** @return array<string,array> username(thường) => hồ sơ */
    public static function profiles(array $usernames): array
    {
        $u = array_values(array_unique(array_filter(array_map(static fn ($x) => mb_strtolower((string) $x), $usernames))));
        if (!$u) {
            return [];
        }
        $rows = self::q('SELECT * FROM tiktok_aff_creators WHERE username IN (' . implode(',', array_fill(0, count($u), '?')) . ')', $u);
        return array_column($rows, null, 'username');
    }

    /** Link ảnh đại diện: ảnh đã tải về máy chủ, chưa có thì dùng tạm link TikTok (còn hạn), rỗng nếu không có. */
    public static function avatar(?array $p): string
    {
        if (!$p) {
            return '';
        }
        $f = (string) ($p['avatar_file'] ?? '');
        if (str_starts_with($f, 'creators/') && is_file(Records::uploadDir() . '/' . $f)) {
            return url('kol-anh', ['u' => $p['username'], 'v' => substr(md5($f), 0, 6)]);
        }
        $u = (string) ($p['avatar_url'] ?? '');
        return str_starts_with($u, 'https://') ? $u : '';
    }

    /** Thẻ ảnh tròn (ảnh thật; ảnh lỗi hoặc chưa có thì chữ cái đầu). */
    public static function avatarHtml(?array $p, string $username, int $size = 34): string
    {
        $src = self::avatar($p);
        $st = 'width:' . $size . 'px;height:' . $size . 'px;border-radius:50%;flex:none;object-fit:cover;vertical-align:middle;border:1px solid rgba(242,195,81,.45)';
        $ch = mb_strtoupper(mb_substr(ltrim($username, '@') ?: '?', 0, 1));
        $span = '<span style="' . $st . ';display:inline-flex;align-items:center;justify-content:center;background:rgba(242,195,81,.12);color:#f2c351;font-weight:700;font-size:' . (int) ($size * .42) . 'px">' . e($ch) . '</span>';
        if ($src === '') {
            return $span;
        }
        // Ảnh lỗi (link TikTok hết hạn): ẩn ảnh, hiện chữ cái đầu
        return '<img src="' . e($src) . '" alt="" loading="lazy" referrerpolicy="no-referrer" style="' . $st . '"'
            . ' onerror="this.style.display=\'none\';this.nextElementSibling.style.display=\'inline-flex\'">'
            . str_replace(';display:inline-flex;', ';display:none;', $span);
    }

    /** Tìm creator trên Creator Marketplace theo username, lấy đúng người trùng tên. */
    public static function marketLookup(array $shop, string $username): ?array
    {
        $res = TikTokShop::shopCall($shop, 'POST', self::MARKET, ['page_size' => 12], ['keyword' => $username]);
        foreach ($res['creators'] ?? [] as $c) {
            if (mb_strtolower(ltrim((string) ($c['username'] ?? ''), '@')) === mb_strtolower($username)) {
                return $c;
            }
        }
        return null;
    }

    public static function saveMarket(string $username, ?array $c): void
    {
        $set = ['market_at' => time(), 'info_at' => time()];
        if ($c) {
            $pr = $c['creator_profile'] ?? [];
            $tags = array_filter([!empty($pr['is_official_recommend']) ? 'TikTok đề xuất' : '', !empty($pr['is_fast_growing']) ? 'Tăng trưởng nhanh' : '',
                !empty($pr['is_rising_star']) ? 'Ngôi sao mới' : '', !empty($pr['has_collaborated']) ? 'Đã hợp tác' : '']);
            $ur = $c['units_sold_range'] ?? [];
            $set += [
                'open_id' => (string) ($c['creator_open_id'] ?? ''), 'nickname' => mb_substr((string) ($c['nickname'] ?? ''), 0, 190),
                'avatar_url' => self::pickUrl($c['avatar'] ?? $c['avatar_url'] ?? ''),
                'followers' => isset($c['follower_count']) ? (int) $c['follower_count'] : null,
                'gmv30' => isset($c['gmv']) ? TikTokAffiliate::money($c['gmv']) : null,
                'video_gmv' => isset($c['video_gmv']) ? TikTokAffiliate::money($c['video_gmv']) : null,
                'live_gmv' => isset($c['live_gmv']) ? TikTokAffiliate::money($c['live_gmv']) : null,
                'avg_video_views' => isset($c['avg_ec_video_view_count']) ? (int) $c['avg_ec_video_view_count'] : null,
                'avg_live_uv' => isset($c['avg_ec_live_uv']) ? (int) $c['avg_ec_live_uv'] : null,
                'units_range' => isset($ur['minimum_amount']) ? num((int) $ur['minimum_amount']) . (isset($ur['maximum_amount']) && (int) $ur['maximum_amount'] > 0 ? '–' . num((int) $ur['maximum_amount']) : '+') : null,
                'mcn' => mb_substr((string) ($pr['creator_bind_mcn_name'] ?? ''), 0, 190), 'level' => isset($pr['creator_level']) ? (int) $pr['creator_level'] : null,
                'tags' => mb_substr(implode(', ', $tags), 0, 190),
            ];
        }
        self::upsertCreator($username, $set);
    }

    /** Ảnh đại diện: tải ảnh về máy chủ (link TikTok hết hạn sau vài ngày). Tải lỗi thì đánh dấu '!' và thử lại sau các ảnh mới. */
    private static function syncAvatars(int $deadline, int $max = 25): int
    {
        $n = 0;
        $rows = self::q("SELECT username, avatar_url, avatar_file FROM tiktok_aff_creators WHERE avatar_url <> '' AND avatar_file NOT LIKE 'creators/%'
            ORDER BY avatar_file = '' DESC, updated_at DESC LIMIT " . (int) $max);
        foreach ($rows as $r) {
            if (time() > $deadline - 4) {
                break;
            }
            $rel = 'creators/' . sha1((string) strtok((string) $r['avatar_url'], '?')) . '.jpg';
            $ok = is_file(Records::uploadDir() . '/' . $rel) || ProductImages::download((string) $r['avatar_url'], Records::uploadDir() . '/' . $rel);
            self::db()->prepare('UPDATE tiktok_aff_creators SET avatar_file = ? WHERE username = ?')->execute([$ok ? $rel : '!', $r['username']]);
            $n += $ok ? 1 : 0;
        }
        return $n;
    }

    // ------------------------------------------------------------------ Hộp thư

    /** Nội dung tin (JSON theo loại) => chữ ngắn để xem trước. */
    public static function preview(string $type, ?string $json): string
    {
        $c = json_decode((string) $json, true);
        $c = is_array($c) ? $c : [];
        return match (strtoupper($type)) {
            'TEXT', 'NOTIFICATION', 'SYSTEM' => (string) ($c['content'] ?? ''),
            'IMAGE' => '[Hình ảnh]',
            'EMOTICONS' => '[Nhãn dán]',
            'PRODUCT_CARD' => '[Sản phẩm] ' . self::productTitle((string) ($c['product_id'] ?? '')),
            'TARGET_COLLABORATION_CARD' => '[Lời mời hợp tác]',
            'FREE_SAMPLE_CARD' => '[Yêu cầu mẫu thử]',
            'CRM_TEXT_WITH_IMAGE_CARD', 'CRM_TEXT_WITH_PRODUCTS_CARD' => trim((string) ($c['title'] ?? '') . ' ' . (string) ($c['content'] ?? '')),
            default => '[' . $type . ']',
        };
    }

    public static function productTitle(string $pid): string
    {
        static $cache = [];
        if ($pid === '') {
            return '';
        }
        if (!isset($cache[$pid])) {
            $t = self::q('SELECT title FROM tiktok_products WHERE product_id = ? LIMIT 1', [$pid])[0]['title'] ?? null;
            $t ??= self::q('SELECT title FROM tiktok_aff_products WHERE product_id = ? LIMIT 1', [$pid])[0]['title'] ?? '';
            if ((string) $t === '') {
                return 'Mã ' . $pid; // chưa có tên: không nhớ, lần sau tra lại
            }
            $cache[$pid] = (string) $t;
        }
        return $cache[$pid];
    }

    private static function saveMessages(string $shopId, string $convId, string $creatorIm, array $msgs, string $sentBy = ''): int
    {
        $st = self::db()->prepare('INSERT INTO tiktok_aff_msgs (shop_id, id, conv_id, idx, type, content, sender_id, from_creator, sent_by, create_time)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE idx = VALUES(idx), type = VALUES(type), content = VALUES(content),
            sender_id = VALUES(sender_id), from_creator = VALUES(from_creator), create_time = VALUES(create_time)');
        $n = 0;
        foreach ($msgs as $m) {
            $b = $m['message_body'] ?? $m;
            $id = (string) ($b['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $sender = (string) ($b['sender_id'] ?? '');
            $st->execute([$shopId, $id, $convId, (int) ($m['conversation_index'] ?? 0), strtoupper((string) ($b['type'] ?? '')), (string) ($b['content'] ?? ''),
                $sender, $creatorIm !== '' && $sender === $creatorIm ? 1 : 0, $sentBy, (int) ($b['create_time'] ?? 0)]);
            $n++;
        }
        return $n;
    }

    /** Cập nhật tin cuối của hội thoại từ bảng tin nhắn. */
    private static function refreshLast(string $shopId, string $convId): void
    {
        $m = self::q('SELECT type, content, from_creator, create_time FROM tiktok_aff_msgs WHERE shop_id = ? AND conv_id = ? ORDER BY create_time DESC, idx DESC LIMIT 1', [$shopId, $convId])[0] ?? null;
        if ($m) {
            self::db()->prepare('UPDATE tiktok_aff_convs SET last_text = ?, last_time = ?, last_from_creator = ?, msgs_at = ? WHERE shop_id = ? AND id = ?')
                ->execute([mb_substr(self::preview((string) $m['type'], $m['content']), 0, 500), (int) $m['create_time'], (int) $m['from_creator'], time(), $shopId, $convId]);
            if ((int) $m['from_creator'] === 1) {
                self::scanContacts($convId);
            }
        } else {
            self::db()->prepare('UPDATE tiktok_aff_convs SET msgs_at = ? WHERE shop_id = ? AND id = ?')->execute([time(), $shopId, $convId]);
        }
    }

    /** Lấy 1 trang tin mới nhất (và thêm trang cũ hơn nếu $pages > 1) của 1 hội thoại. */
    public static function fetchMessages(array $shop, string $convId, int $pages = 1): int
    {
        $shopId = (string) $shop['shop_id'];
        $im = (string) (self::q('SELECT im_id FROM tiktok_aff_convs WHERE shop_id = ? AND id = ?', [$shopId, $convId])[0]['im_id'] ?? '');
        $n = 0;
        $token = '';
        for ($i = 0; $i < $pages; $i++) {
            $res = TikTokShop::shopCall($shop, 'GET', sprintf(self::MSGS, rawurlencode($convId)), ['page_size' => 20] + ($token !== '' ? ['page_token' => $token] : []));
            $n += self::saveMessages($shopId, $convId, $im, $res['messages'] ?? []);
            $token = (string) ($res['next_page_token'] ?? '');
            if (empty($res['has_more']) || $token === '') {
                break;
            }
        }
        self::refreshLast($shopId, $convId);
        return $n;
    }

    /** @return array{convs:int, msgs:int} */
    private static function syncInbox(array $shop, int $deadline): array
    {
        $shopId = (string) $shop['shop_id'];
        $old = array_column(self::q('SELECT id, unread, msgs_at, im_id FROM tiktok_aff_convs WHERE shop_id = ?', [$shopId]), null, 'id');
        $up = self::db()->prepare('INSERT INTO tiktok_aff_convs (shop_id, id, username, im_id, unread, seen_at) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE username = VALUES(username), im_id = VALUES(im_id), unread = VALUES(unread), seen_at = VALUES(seen_at)');
        $todo = [];
        $fix = [];
        $token = '';
        $nc = 0;
        for ($page = 0; $page < 25 && time() < $deadline - 6; $page++) {
            // Mặc định TikTok chỉ trả mã hội thoại: phải xin thêm tên, ảnh, mã IM của creator
            $res = TikTokShop::shopCall($shop, 'GET', self::CONVS, ['page_size' => 20, 'only_need_conversation_id' => 'false'] + ($token !== '' ? ['page_token' => $token] : []));
            foreach ($res['conversations'] ?? [] as $c) {
                $id = (string) ($c['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $user = mb_strtolower(ltrim((string) ($c['username'] ?? ''), '@'));
                $unread = (int) ($c['unread_count'] ?? 0);
                $up->execute([$shopId, $id, $user, (string) ($c['creator_im_id'] ?? ''), $unread, time()]);
                self::upsertCreator($user, ['avatar_url' => self::pickUrl($c['avatar'] ?? $c['avatar_url'] ?? $c['creator_avatar'] ?? ''), 'nickname' => mb_substr((string) ($c['nickname'] ?? ''), 0, 190), 'im_id' => (string) ($c['creator_im_id'] ?? '')]);
                $o = $old[$id] ?? null;
                if (!$o || (int) $o['msgs_at'] === 0 || $unread > 0 || $unread !== (int) $o['unread']) {
                    $todo[] = $id;
                } elseif ($o['im_id'] === '' && (string) ($c['creator_im_id'] ?? '') !== '') {
                    $fix[] = $id; // tin đã lưu trước khi biết mã IM của creator: tính lại ai gửi
                }
                $nc++;
            }
            $token = (string) ($res['next_page_token'] ?? '');
            if (empty($res['has_more']) || $token === '') {
                break;
            }
        }
        if ($fix) {
            self::db()->prepare("UPDATE tiktok_aff_msgs m JOIN tiktok_aff_convs c ON c.shop_id = m.shop_id AND c.id = m.conv_id
                SET m.from_creator = (m.sender_id = c.im_id) WHERE m.shop_id = ? AND c.im_id <> '' AND m.sent_by = ''")->execute([$shopId]);
            foreach ($fix as $id) {
                self::refreshLast($shopId, $id);
            }
        }
        $nm = 0;
        foreach (array_slice($todo, 0, 60) as $id) {
            if (time() > $deadline - 5) {
                break;
            }
            $nm += self::fetchMessages($shop, $id);
        }
        return ['convs' => $nc, 'msgs' => $nm];
    }

    /** Gửi tin chữ cho creator (người dùng CRM bấm Gửi). */
    public static function send(string $shopId, string $convId, string $text): void
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 2000) {
            throw new TikTokShopError('Tin nhắn trống hoặc dài quá 2.000 ký tự.');
        }
        $shop = TikTokShop::freshShop($shopId);
        $res = TikTokShop::shopCall($shop, 'POST', sprintf(self::SEND, rawurlencode($convId)), [],
            ['msg_type' => 'TEXT', 'content' => json_encode(['content' => $text], JSON_UNESCAPED_UNICODE)]);
        $me = (string) (Perm::me()['username'] ?? '');
        self::saveMessages($shopId, $convId, '', [['message_body' => ['id' => (string) ($res['message_id'] ?? ('crm-' . bin2hex(random_bytes(6)))), 'type' => 'TEXT',
            'content' => json_encode(['content' => $text], JSON_UNESCAPED_UNICODE), 'sender_id' => 'shop', 'create_time' => time()]]], $me);
        try {
            self::fetchMessages($shop, $convId); // lấy lại để có đúng mã tin TikTok
        } catch (TikTokShopError) {
        }
        self::refreshLast($shopId, $convId);
    }

    /** Tìm SĐT (di động VN) và email trong 1 đoạn chữ. @return array{phone:string, email:string} */
    public static function findContacts(string $text): array
    {
        $phone = '';
        if (preg_match_all('/(?<![\d])(?:\+?\s?84|0)(?:[\s.\-]?\d){9}(?![\d])/u', $text, $m)) {
            foreach ($m[0] as $x) {
                $d = preg_replace('/\D/', '', $x);
                $d = str_starts_with($d, '84') ? '0' . substr($d, 2) : $d;
                if (preg_match('/^0[35789]\d{8}$/', $d)) {
                    $phone = $d;
                }
            }
        }
        $email = preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $text, $e) ? mb_strtolower($e[0]) : '';
        return ['phone' => $phone, 'email' => mb_substr($email, 0, 190)];
    }

    /** Đọc tin creator đã nhắn (1 hội thoại, hoặc tất cả) => lưu SĐT / email mới nhất vào hồ sơ creator. Trả số creator có liên hệ mới. */
    public static function scanContacts(?string $convId = null): int
    {
        $sql = "SELECT c.username, m.type, m.content FROM tiktok_aff_msgs m JOIN tiktok_aff_convs c ON c.shop_id = m.shop_id AND c.id = m.conv_id
            WHERE m.from_creator = 1 AND m.type IN ('TEXT', 'CRM_TEXT_WITH_IMAGE_CARD', 'CRM_TEXT_WITH_PRODUCTS_CARD') AND c.username <> ''
            AND (m.content REGEXP '[0-9]{3}' OR m.content LIKE '%@%')" . ($convId !== null ? ' AND m.conv_id = ?' : '') . ' ORDER BY m.create_time, m.idx';
        $found = [];
        foreach (self::q($sql, $convId !== null ? [$convId] : []) as $r) {
            $f = self::findContacts(self::preview((string) $r['type'], $r['content']));
            foreach ($f as $k => $v) {
                if ($v !== '') {
                    $found[$r['username']][$k] = $v; // tin sau đè tin trước: lấy số mới nhất
                }
            }
        }
        $n = 0;
        $old = self::profiles(array_keys($found));
        foreach ($found as $u => $set) {
            $o = $old[mb_strtolower((string) $u)] ?? [];
            if (($set['phone'] ?? '') === ($o['phone'] ?? '') && ($set['email'] ?? '') === ($o['email'] ?? '')) {
                continue;
            }
            self::upsertCreator((string) $u, $set + ['contact_at' => time()]);
            $n++;
        }
        return $n;
    }

    public static function contactCount(): int
    {
        return (int) (self::q("SELECT COUNT(*) n FROM tiktok_aff_creators WHERE phone <> '' OR email <> ''")[0]['n'] ?? 0);
    }

    /** SĐT / email đã nhập ở danh sách KOL nội bộ (ka_kols, kênh TikTok) => hồ sơ creator còn trống thì điền vào. */
    public static function importKolContacts(): int
    {
        if (!Records::ready()) {
            return 0;
        }
        $n = 0;
        foreach (Records::query("SELECT name, handle, phone FROM ka_kols WHERE phone IS NOT NULL AND phone <> '' AND (platform = 'TikTok' OR handle LIKE '%tiktok%')") as $k) {
            $h = trim((string) $k['handle']);
            $u = preg_match('~@([A-Za-z0-9._]{2,})~', $h, $m) ? $m[1] : (preg_match('~^[A-Za-z0-9._]{2,}$~', $h) ? $h : '');
            $u = mb_strtolower($u);
            if ($u === '') {
                continue;
            }
            $f = self::findContacts((string) $k['phone']);
            $digits = preg_replace('/\D/', '', (string) $k['phone']);
            $phone = $f['phone'] !== '' ? $f['phone'] : (strlen($digits) >= 9 && strlen($digits) <= 11 ? $digits : '');
            $p = self::profiles([$u])[$u] ?? null;
            if (!$p || ($phone === '' && $f['email'] === '') || (($p['phone'] ?? '') !== '' || ($p['email'] ?? '') !== '')) {
                continue; // chỉ điền cho creator đã có trong dữ liệu TikTok và chưa có liên hệ
            }
            self::upsertCreator($u, ['phone' => $phone, 'email' => $f['email'], 'contact_at' => time()]);
            $n++;
        }
        return $n;
    }

    /** Dòng nhỏ "SĐT · email" để hiện dưới tên creator (rỗng nếu chưa có). */
    public static function contactHtml(?array $p): string
    {
        if (!$p || (($p['phone'] ?? '') === '' && ($p['email'] ?? '') === '')) {
            return '';
        }
        $bits = [];
        if (($p['phone'] ?? '') !== '') {
            $bits[] = '<a class="gold" href="tel:' . e($p['phone']) . '" title="SĐT creator nhắn trong hộp thư">☎ ' . e(preg_replace('/^(\d{4})(\d{3})(\d{3})$/', '$1 $2 $3', $p['phone'])) . '</a>'
                . ' <a class="muted" href="https://zalo.me/' . e($p['phone']) . '" target="_blank" rel="noopener">Zalo</a>';
        }
        if (($p['email'] ?? '') !== '') {
            $bits[] = '<a class="muted" href="mailto:' . e($p['email']) . '">' . e($p['email']) . '</a>';
        }
        return '<small style="display:block;margin-top:2px">' . implode(' · ', $bits) . '</small>';
    }

    // ------------------------------------------------------------------ Tin nhắn tự động khi duyệt mẫu

    public const THANKS_DEFAULT = 'Chân thành cảm ơn bạn đã quan tâm sản phẩm Q.P của bên mình! Bạn cho mình xin số Zalo nhé, khi có sản phẩm mới hoặc bên mình chạy ads cho kênh bạn, mình báo và gửi bạn lên clip cho tiện nè.';

    /** Mẫu tin gửi creator ngay sau khi duyệt mẫu (quản lý sửa được; để trống = tắt). */
    public static function thanksText(): string
    {
        return trim((string) Settings::get('kol_mau_tin', self::THANKS_DEFAULT));
    }

    /** Hội thoại với creator trong shop: có sẵn thì dùng, chưa có thì tạo mới trên TikTok (cần creator_open_id). */
    public static function openConversation(string $shopId, string $username): string
    {
        $u = mb_strtolower(ltrim(trim($username), '@'));
        $id = (string) (self::q('SELECT id FROM tiktok_aff_convs WHERE shop_id = ? AND username = ? ORDER BY last_time DESC LIMIT 1', [$shopId, $u])[0]['id'] ?? '');
        if ($id !== '') {
            return $id;
        }
        $shop = TikTokShop::freshShop($shopId);
        $open = (string) (self::profiles([$u])[$u]['open_id'] ?? '');
        if ($open === '') {
            $c = self::marketLookup($shop, $u);
            self::saveMarket($u, $c);
            $open = (string) ($c['creator_open_id'] ?? '');
        }
        if ($open === '') {
            throw new TikTokShopError('Chưa có mã creator (open_id) của @' . $u . ' để mở hội thoại.');
        }
        // Get or Create Creator Conversation (202508): có sẵn thì trả hội thoại cũ, chưa có thì tạo mới
        $res = TikTokShop::shopCall($shop, 'POST', self::OPEN_CONV, [], ['creator_open_id' => $open, 'only_need_conversation_id' => true]);
        $id = (string) ($res['conversation_id'] ?? $res['conversation']['conversation_id'] ?? $res['conversation']['id'] ?? $res['id'] ?? '');
        if ($id === '') {
            throw new TikTokShopError('TikTok không trả mã hội thoại với @' . $u . '.');
        }
        self::db()->prepare('INSERT INTO tiktok_aff_convs (shop_id, id, username, seen_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE username = VALUES(username)')
            ->execute([$shopId, $id, $u, time()]);
        return $id;
    }

    /** Gửi tin cảm ơn cho creator của yêu cầu mẫu vừa duyệt (mỗi yêu cầu 1 lần). Trả username đã gửi, '' nếu mẫu tin đang tắt / đã gửi rồi. */
    public static function sendThanks(string $shopId, string $applicationId): string
    {
        $text = self::thanksText();
        $r = self::q('SELECT creator, thanks_at FROM tiktok_aff_samples WHERE shop_id = ? AND id = ?', [$shopId, $applicationId])[0] ?? null;
        if ($text === '' || !$r || (int) $r['thanks_at'] > 0 || (string) $r['creator'] === '') {
            return '';
        }
        $conv = self::openConversation($shopId, (string) $r['creator']);
        self::send($shopId, $conv, $text);
        self::db()->prepare('UPDATE tiktok_aff_samples SET thanks_at = ? WHERE shop_id = ? AND id = ?')->execute([time(), $shopId, $applicationId]);
        return (string) $r['creator'];
    }

    /** Ngày bật tin cảm ơn tự động (16/12/2026 15:10 giờ VN): mẫu duyệt trước đó không nhắn bù. */
    public const THANKS_FROM = 1797408600;

    /**
     * Mẫu được duyệt NGOÀI CRM (trên TikTok Seller Center / Affiliate Center) cũng tự nhắn cảm ơn: gọi sau mỗi lượt đồng bộ mẫu thử.
     * Mỗi lượt tối đa $max creator; lỗi hẳn (không gửi được) ghi thanks_at = 1 để không thử lại mãi. Trả số tin đã gửi.
     */
    public static function autoThanks(string $shopId, int $deadline, int $max = 15): int
    {
        if (self::thanksText() === '') {
            return 0;
        }
        if (Settings::get('kol_thanks_retry1') === null) { // lần lỗi do sai phiên bản API mở hội thoại (36009004): gửi lại
            self::db()->exec('UPDATE tiktok_aff_samples SET thanks_at = 0 WHERE thanks_at = 1');
            Settings::set('kol_thanks_retry1', '1');
            Settings::set('kol_thanks_err', '');
        }
        $st = "'" . implode("','", TikTokAffiliate::APPROVED_STATES) . "'";
        $rows = self::q("SELECT id FROM tiktok_aff_samples WHERE shop_id = ? AND thanks_at = 0 AND creator <> '' AND status IN ($st)
            AND approved_at >= ? AND approved_at >= ? ORDER BY approved_at LIMIT " . (int) $max, [$shopId, self::THANKS_FROM, time() - 3 * 86400]);
        $n = 0;
        foreach ($rows as $r) {
            if (time() > $deadline - 6) {
                break;
            }
            try {
                if (self::sendThanks($shopId, (string) $r['id']) !== '') {
                    $n++;
                }
            } catch (TikTokShopError $e) {
                if (TikTokAffiliate::transient($e->getMessage())) {
                    break; // giới hạn tốc độ: lượt sau gửi tiếp
                }
                self::db()->prepare('UPDATE tiktok_aff_samples SET thanks_at = 1 WHERE shop_id = ? AND id = ?')->execute([$shopId, (string) $r['id']]);
                Settings::set('kol_thanks_err', date('d/m H:i') . ' ' . mb_substr($e->getMessage(), 0, 300));
            }
        }
        return $n;
    }

    public static function markRead(string $shopId, string $convId): void
    {
        $shop = TikTokShop::freshShop($shopId);
        TikTokShop::shopCall($shop, 'POST', self::READ, [], ['conversation_ids' => [$convId]]);
        self::db()->prepare('UPDATE tiktok_aff_convs SET unread = 0 WHERE shop_id = ? AND id = ?')->execute([$shopId, $convId]);
    }

    /** @return array{rows:list<array>, total:int} */
    /** Hội thoại của đúng 1 creator (khớp chính xác username). */
    public static function conversationOf(string $username): ?array
    {
        return self::q('SELECT c.*, cr.nickname FROM tiktok_aff_convs c LEFT JOIN tiktok_aff_creators cr ON cr.username = c.username WHERE c.username = ? ORDER BY c.last_time DESC LIMIT 1',
            [mb_strtolower(ltrim($username, '@'))])[0] ?? null;
    }

    public static function conversations(string $filter, string $q, int $page, int $per = 30): array
    {
        $w = ['1=1'];
        $p = [];
        if ($filter === 'unread') {
            $w[] = 'c.unread > 0';
        } elseif ($filter === 'unreplied') {
            $w[] = 'c.last_from_creator = 1';
        }
        if ($q !== '') {
            $w[] = '(c.username LIKE ? OR cr.nickname LIKE ? OR c.last_text LIKE ?)';
            array_push($p, "%$q%", "%$q%", "%$q%");
        }
        $ws = implode(' AND ', $w);
        $from = 'FROM tiktok_aff_convs c LEFT JOIN tiktok_aff_creators cr ON cr.username = c.username WHERE ' . $ws;
        $total = (int) (self::q("SELECT COUNT(*) n $from", $p)[0]['n'] ?? 0);
        $rows = self::q("SELECT c.*, cr.nickname $from ORDER BY c.unread > 0 DESC, c.last_time DESC LIMIT " . (int) $per . ' OFFSET ' . (int) (max(0, $page - 1) * $per), $p);
        return ['rows' => $rows, 'total' => $total];
    }

    public static function conversation(string $convId): ?array
    {
        return self::q('SELECT * FROM tiktok_aff_convs WHERE id = ? LIMIT 1', [$convId])[0] ?? null;
    }

    public static function messages(string $shopId, string $convId, int $limit = 200): array
    {
        $rows = self::q('SELECT * FROM tiktok_aff_msgs WHERE shop_id = ? AND conv_id = ? ORDER BY create_time DESC, idx DESC LIMIT ' . (int) $limit, [$shopId, $convId]);
        return array_reverse($rows);
    }

    public static function inboxCounts(): array
    {
        $r = self::q('SELECT COUNT(*) total, SUM(unread > 0) unread_convs, COALESCE(SUM(unread),0) unread_msgs, SUM(last_from_creator = 1) unreplied FROM tiktok_aff_convs')[0] ?? [];
        return array_map('intval', $r);
    }

    // ------------------------------------------------------------------ Sản phẩm mở affiliate

    private static function syncProducts(array $shop, int $deadline): int
    {
        $shopId = (string) $shop['shop_id'];
        $cols = ['title', 'image_url', 'rate', 'comm_amount', 'price_min', 'price_max', 'units_sold', 'has_inventory', 'detail_link', 'showcase', 'content_creators', 'inventory', 'collab_status', 'seen_at'];
        $st = self::db()->prepare('INSERT INTO tiktok_aff_products (shop_id, product_id, ' . implode(', ', $cols) . ') VALUES (?, ?' . str_repeat(', ?', count($cols)) . ')
            ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(static fn ($c) => "$c = VALUES($c)", $cols)));
        $ok = static fn (?float $v) => $v !== null && $v >= 0 && $v < 1e12 ? $v : null;
        $price = static function (array $p) use ($ok): array { // tên trường giá có thể khác nhau: lấy cái đầu tiên có
            foreach (['sale_price', 'sales_price', 'price', 'original_price'] as $k) {
                $v = $p[$k] ?? null;
                if (is_array($v)) {
                    $cur = (string) ($v['currency'] ?? 'VND');
                    $min = $v['minimum_amount'] ?? $v['min_amount'] ?? $v['amount'] ?? $v['sale_price'] ?? null;
                    $max = $v['maximum_amount'] ?? $v['max_amount'] ?? $min;
                    if ($min !== null) {
                        return [$ok(TikTokAffiliate::money(['amount' => $min, 'currency' => $cur])), $ok(TikTokAffiliate::money(['amount' => $max, 'currency' => $cur]))];
                    }
                }
            }
            return [null, null];
        };
        $token = '';
        $n = 0;
        $now = time();
        $complete = false;
        for ($page = 0; $page < 20 && time() < $deadline - 5; $page++) {
            try {
                $res = TikTokShop::shopCall($shop, 'POST', self::PRODUCTS, ['page_size' => 100] + ($token !== '' ? ['page_token' => $token] : []), []);
            } catch (TikTokShopError $e) {
                if ($page === 0) {
                    throw $e;
                }
                error_log('TikTok affiliate open collaborations page ' . ($page + 1) . ': ' . $e->getMessage());
                break;
            }
            foreach ($res['open_collaborations'] ?? [] as $c) {
                $p = $c['product'] ?? [];
                $pid = (string) ($p['id'] ?? '');
                if ($pid === '') {
                    continue;
                }
                $rate = $c['current_commission']['rate'] ?? ($c['commission_rate'] ?? null);
                $rate = is_numeric($rate) && (int) $rate >= 0 && (int) $rate < 1000000 ? round((int) $rate / 100, 2) : null; // 3000 = 30%
                [$pmin, $pmax] = $price($p);
                $inv = isset($p['inventory']) && is_numeric($p['inventory']) ? (int) $p['inventory'] : null;
                $st->execute([$shopId, $pid, mb_substr((string) ($p['title'] ?? ''), 0, 255), mb_substr((string) ($p['main_image_url'] ?? ''), 0, 1000),
                    $rate, $rate !== null && $pmin !== null ? $ok(round($pmin * $rate / 100)) : null, $pmin, $pmax,
                    isset($p['units_sold']) && is_numeric($p['units_sold']) ? min(4294967295, max(0, (int) $p['units_sold'])) : null,
                    $inv === null ? 1 : (int) ($inv > 0), mb_substr((string) ($p['detail_link'] ?? ''), 0, 500),
                    isset($c['showcase_creator_count']) ? max(0, (int) $c['showcase_creator_count']) : null,
                    isset($c['content_creator_count']) ? max(0, (int) $c['content_creator_count']) : null,
                    $inv, mb_substr((string) ($c['status'] ?? ''), 0, 30), $now]);
                $n++;
            }
            $token = (string) ($res['next_page_token'] ?? '');
            if ($token === '' || !($res['open_collaborations'] ?? [])) {
                $complete = true;
                break;
            }
        }
        if ($complete) { // sản phẩm không còn mở hợp tác (hoặc dữ liệu chợ sản phẩm cũ lấy nhầm trước đây): bỏ khỏi danh sách
            self::db()->prepare('DELETE FROM tiktok_aff_products WHERE shop_id = ? AND seen_at < ?')->execute([$shopId, $now]);
        }
        return $n;
    }

    public static function products(): array
    {
        // TikTok không trả giá trong hợp tác mở: lấy giá từ sản phẩm TikTok Shop đã đồng bộ (min/max các SKU) để tính tiền hoa hồng
        $rows = self::q("SELECT p.*, pr.pmin, pr.pmax FROM tiktok_aff_products p
            LEFT JOIN (SELECT product_id, MIN(price) pmin, MAX(price) pmax FROM tiktok_products WHERE price > 0 GROUP BY product_id) pr ON pr.product_id = p.product_id
            WHERE p.seen_at >= ? AND p.collab_status NOT IN ('EXPIRED', 'REMOVED', 'DELETED')
            ORDER BY p.content_creators IS NULL, p.content_creators DESC, p.showcase DESC, p.units_sold DESC, p.rate DESC", [time() - 3 * 86400]);
        foreach ($rows as &$r) {
            if ($r['price_min'] === null && $r['pmin'] !== null) {
                $r['price_min'] = $r['pmin'];
                $r['price_max'] = $r['pmax'];
            }
            if ($r['comm_amount'] === null && $r['price_min'] !== null && $r['rate'] !== null) {
                $r['comm_amount'] = round((float) $r['price_min'] * (float) $r['rate'] / 100);
            }
        }
        return $rows;
    }

    // ------------------------------------------------------------------ Mẫu thử

    public const REJECT_REASONS = ['NOT_MATCH' => 'Creator chưa phù hợp yêu cầu hợp tác', 'OUT_OF_STOCK' => 'Sản phẩm tạm hết hàng', 'OFFLINE' => 'Sản phẩm đã ngừng bán', 'OTHER' => 'Lý do khác'];

    /** Shop tự duyệt được yêu cầu mẫu này qua API không (không do agency gửi, TikTok báo is_approvable). */
    public static function canReview(array $r): bool
    {
        return trim((string) ($r['partner_name'] ?? '')) === '' && ($r['approvable'] ?? null) !== 0 && ($r['approvable'] ?? null) !== '0';
    }

    public static function reviewNote(array $r): string
    {
        if (trim((string) ($r['partner_name'] ?? '')) !== '') {
            return 'Qua agency ' . $r['partner_name'];
        }
        return (string) ($r['why_not'] ?? '') !== '' ? (string) $r['why_not'] : 'TikTok không cho duyệt qua API';
    }

    /** TikTok báo 16022020: yêu cầu do agency gửi => ghi lại để ẩn nút Duyệt ở dòng này. */
    public static function markAgency(string $shopId, string $id): void
    {
        self::db()->prepare("UPDATE tiktok_aff_samples SET approvable = 0, partner_name = IF(partner_name = '', 'đối tác TAP', partner_name) WHERE shop_id = ? AND id = ?")->execute([$shopId, $id]);
    }

    public static function review(string $shopId, string $applicationId, bool $approve, string $reason = ''): void
    {
        if (!$approve && !isset(self::REJECT_REASONS[$reason])) {
            throw new TikTokShopError('Chọn lý do từ chối.');
        }
        $shop = TikTokShop::freshShop($shopId);
        TikTokShop::shopCall($shop, 'POST', sprintf(self::REVIEW, rawurlencode($applicationId)), [],
            $approve ? ['review_result' => 'APPROVE'] : ['review_result' => 'REJECT', 'reject_reason' => $reason]);
        // Ghi người duyệt + giờ duyệt để đếm "Công việc mỗi ngày" theo nhân viên
        self::db()->prepare('UPDATE tiktok_aff_samples SET status = ?, approved_at = ?, rejected_at = ?, approved_by = ? WHERE shop_id = ? AND id = ?')
            ->execute([$approve ? 'AWAITING_SHIPMENT' : 'REJECT_CANCELLED', $approve ? time() : 0, $approve ? 0 : time(), mb_substr((string) (Perm::me()['username'] ?? ''), 0, 60), $shopId, $applicationId]);
    }

    // ------------------------------------------------------------------ Đồng bộ (gọi từ TikTokAffiliate::sync)

    /** Mỗi phần chạy độc lập, lỗi phần nào ghi lỗi phần đó vào $errors. */
    public static function sync(array $shop, int $deadline, array &$s): array
    {
        $out = ['convs' => 0, 'msgs' => 0, 'creators' => 0, 'avatars' => 0, 'products' => 0];
        $run = static function (string $key, int $every, callable $fn) use (&$s, $deadline): void {
            if (time() > $deadline - 8 || (int) ($s['errors']['_at_' . $key] ?? 0) > time() - $every) {
                return;
            }
            try {
                $fn();
                unset($s['errors'][$key], $s['errors']['_fail_' . $key]);
                $s['errors']['_at_' . $key] = time();
            } catch (TikTokShopError $e) {
                if (TikTokAffiliate::transient($e->getMessage())) {
                    $s['errors']['_at_' . $key] = time() - max(0, $every - 600); // giới hạn tốc độ / mạng: thử lại lần sau
                    return;
                }
                $s['errors'][$key] = TikTokAffiliate::friendly($e->getMessage(), $key);
                $s['errors']['_at_' . $key] = time() - max(0, $every - 1800); // lỗi: thử lại sau ~30 phút
            } catch (Throwable $e) { // lỗi lưu dữ liệu...: ghi lại (xem ở ?p=tiktok-check), không chặn các phần sau
                error_log('TikTok creators ' . $key . ': ' . $e->getMessage());
                $s['errors']['_fail_' . $key] = mb_substr(get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 0, 300);
                $s['errors']['_at_' . $key] = time() - max(0, $every - 1800);
            }
        };
        if (time() < $deadline - 10) {
            try {
                $out['avatars'] = self::syncAvatars(min($deadline, time() + 25));
            } catch (Throwable $e) {
                $s['errors']['_fail_avatars'] = mb_substr($e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine(), 0, 300);
            }
        }
        // Dữ liệu cũ lấy nhầm từ chợ sản phẩm (chưa có collab_status): lấy lại ngay, không chờ 1 giờ
        $stale = (int) (self::q("SELECT COUNT(*) n FROM tiktok_aff_products WHERE collab_status = ''")[0]['n'] ?? 0) > 0;
        if ($stale) {
            unset($s['errors']['_at_products']);
        }
        $run('products', 3600, function () use ($shop, $deadline, &$out) {
            $out['products'] = self::syncProducts($shop, $deadline);
        });
        $run('inbox', 0, function () use ($shop, $deadline, &$out) {
            $r = self::syncInbox($shop, $deadline);
            $out['convs'] = $r['convs'];
            $out['msgs'] = $r['msgs'];
        });
        $run('contacts', 21600, function () {
            self::scanContacts(); // SĐT / email creator nhắn (kể cả tin cũ), 6 giờ quét lại 1 lần
            self::importKolContacts();
        });
        $run('creators', 0, function () use ($shop, $deadline, &$out) {
            // Creator ra đơn 30 ngày gần nhất chưa có hồ sơ (hoặc hồ sơ cũ hơn 3 ngày): tối đa 12 người mỗi lần
            $rows = self::q("SELECT a.creator, SUM(a.gmv) g FROM tiktok_aff_orders a LEFT JOIN tiktok_aff_creators c ON c.username = a.creator
                WHERE a.create_time >= ? AND a.creator <> '' AND (c.username IS NULL OR c.market_at < ?) GROUP BY a.creator ORDER BY g DESC LIMIT 12",
                [time() - 30 * 86400, time() - 3 * 86400]);
            foreach ($rows as $r) {
                if (time() > $deadline - 6) {
                    break;
                }
                self::saveMarket((string) $r['creator'], self::marketLookup($shop, (string) $r['creator']));
                $out['creators']++;
            }
        });
        return $out;
    }
}

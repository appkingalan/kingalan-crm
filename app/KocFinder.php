<?php
declare(strict_types=1);

/**
 * Tìm KOC đúng ngành trên Creator Marketplace của TikTok Shop và mời làm affiliate ngay trên CRM.
 *   - Tìm:  POST /affiliate_seller/202608/marketplace_creators/search (lọc theo ngành hàng, follower, view, kiểu nội dung...) — quyền Read Creator Marketplace
 *   - Mời:  POST /affiliate_seller/202508/target_collaborations (kế hoạch hợp tác riêng, tối đa 50 creator mỗi lần) — quyền Manage Seller Affiliate Collaboration
 *   - Ngành: lấy từ sản phẩm bông tẩy trang của shop (GET /product/202309/products/{id} -> category_chains): cấp 1 = Làm đẹp, cấp 2 = nhóm của bông tẩy trang.
 * Mỗi lời mời lưu vào tiktok_aff_invites (ai mời, mời ai, sản phẩm, % hoa hồng) để không mời trùng và đếm công việc.
 */
final class KocFinder
{
    private const SEARCH = '/affiliate_seller/202608/marketplace_creators/search';
    private const CREATE = '/affiliate_seller/202508/target_collaborations';
    private const PRODUCT = '/product/202309/products/%s';
    /** Nhà sáng tạo TikTok gợi ý cho kế hoạch hợp tác riêng (giống "Nhà sáng tạo được đề xuất" trên Seller Center) — quyền Read Creator Marketplace */
    private const RECOMMEND = '/affiliate_seller/202612/target_collaborations/recommended_creators/query';
    private const QUOTA = '/affiliate_seller/202607/creator_outreach/quota';
    public const STRATEGY = ['OVERALL' => 'Phù hợp tổng thể', 'CONTENT' => 'Nội dung giống sản phẩm', 'FOLLOWER_ORDER' => 'Follower hay mua sản phẩm này',
        'FOLLOWER_BROWSE' => 'Follower hay xem sản phẩm này', 'PURCHASE_GROUP' => 'Cùng nhóm khách mua'];
    /** Ngành của creator được coi là mỹ phẩm / làm đẹp (so với tên ngành TikTok trả về). */
    private const BEAUTY_WORDS = ['làm đẹp', 'mỹ phẩm', 'chăm sóc da', 'chăm sóc cá nhân', 'trang điểm', 'skincare', 'skin care', 'beauty', 'makeup', 'make up',
        'personal care', 'cosmetic', 'chăm sóc tóc', 'nước hoa', 'fragrance', 'tẩy trang', 'dưỡng da'];
    /** Từ khoá nhận ra sản phẩm bông tẩy trang trong tên sản phẩm TikTok. */
    private const NICHE_WORDS = ['bông tẩy trang', 'bong tay trang', 'cotton pad', 'bông trang điểm'];
    public const FOLLOWER_MIN = ['' => 'Follower: tất cả', '1000' => 'Từ 1K follower', '5000' => 'Từ 5K', '10000' => 'Từ 10K', '50000' => 'Từ 50K', '100000' => 'Từ 100K'];
    public const FOLLOWER_MAX = ['' => 'Không giới hạn trên', '10000' => 'Dưới 10K (nano)', '50000' => 'Dưới 50K', '100000' => 'Dưới 100K (KOC)', '500000' => 'Dưới 500K', '1000000' => 'Dưới 1 triệu'];
    public const VIEWS = ['' => 'View TB: tất cả', '500' => 'View TB từ 500', '1000' => 'Từ 1.000', '5000' => 'Từ 5.000', '10000' => 'Từ 10.000', '50000' => 'Từ 50.000'];
    public const CONTENT = ['' => 'Video + Live', 'VIDEO' => 'Chuyên video', 'LIVE' => 'Chuyên live'];

    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = TikTokCreators::db();
        if (!self::$ready) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS tiktok_aff_invites (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                shop_id VARCHAR(40) NOT NULL,
                collab_id VARCHAR(60) NOT NULL DEFAULT \'\',
                username VARCHAR(120) NOT NULL,
                open_id VARCHAR(120) NOT NULL DEFAULT \'\',
                products VARCHAR(500) NOT NULL DEFAULT \'\',
                rate DECIMAL(5,2) NULL,
                invited_by VARCHAR(60) NOT NULL DEFAULT \'\',
                created_at INT UNSIGNED NOT NULL DEFAULT 0,
                KEY idx_user (username),
                KEY idx_time (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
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

    // ------------------------------------------------------------------ Ngành hàng

    /** Sản phẩm bông tẩy trang của shop (dùng để lấy đúng ngành hàng). */
    private static function nicheProduct(string $shopId): ?array
    {
        $like = implode(' OR ', array_fill(0, count(self::NICHE_WORDS), 'LOWER(title) LIKE ?'));
        return self::q("SELECT product_id, MIN(title) title FROM tiktok_products WHERE shop_id = ? AND product_id <> '' AND ($like)
            GROUP BY product_id ORDER BY SUM(GREATEST(COALESCE(stock, 0), 0)) DESC LIMIT 1", array_merge([$shopId], array_map(static fn ($w) => "%$w%", self::NICHE_WORDS)))[0] ?? null;
    }

    /**
     * Ngành của bông tẩy trang: ['parent' => id cấp 1, 'parent_name', 'child' => id cấp 2, 'child_name', 'product'].
     * Lưu lại 7 ngày (ka_settings kol_tim_nganh) để không gọi TikTok mỗi lần mở trang.
     */
    public static function niche(array $shop, bool $refresh = false): array
    {
        $saved = json_decode((string) Settings::get('kol_tim_nganh', ''), true);
        if (!$refresh && is_array($saved) && ($saved['parent'] ?? '') !== '' && (int) ($saved['at'] ?? 0) > time() - 7 * 86400) {
            return $saved;
        }
        $p = self::nicheProduct((string) $shop['shop_id']);
        if (!$p) {
            throw new TikTokShopError('Chưa thấy sản phẩm bông tẩy trang nào trong danh sách sản phẩm TikTok đã đồng bộ để lấy ngành hàng.');
        }
        $res = TikTokShop::shopCall($shop, 'GET', sprintf(self::PRODUCT, rawurlencode((string) $p['product_id'])));
        $chain = $res['category_chains'] ?? [];
        $byId = [];
        foreach ($chain as $c) {
            $byId[(string) ($c['id'] ?? '')] = $c;
        }
        $top = null;
        foreach ($chain as $c) {
            if (in_array((string) ($c['parent_id'] ?? ''), ['', '0'], true) || !isset($byId[(string) $c['parent_id']])) {
                $top = $c;
                break;
            }
        }
        if (!$top) {
            throw new TikTokShopError('TikTok không trả ngành hàng của sản phẩm "' . $p['title'] . '".');
        }
        $child = null;
        foreach ($chain as $c) {
            if ((string) ($c['parent_id'] ?? '') === (string) $top['id']) {
                $child = $c;
                break;
            }
        }
        $n = ['parent' => (string) $top['id'], 'parent_name' => (string) ($top['local_name'] ?? $top['name'] ?? ''),
            'child' => (string) ($child['id'] ?? ''), 'child_name' => (string) ($child['local_name'] ?? $child['name'] ?? ''),
            'product' => (string) $p['title'], 'product_id' => (string) $p['product_id'], 'at' => time()];
        Settings::set('kol_tim_nganh', json_encode($n, JSON_UNESCAPED_UNICODE));
        return $n;
    }

    // ------------------------------------------------------------------ Tìm creator

    /**
     * Tìm creator trên Creator Marketplace. $f: nganh (dung | rong), q, fmin, fmax, view, loai (VIDEO|LIVE), moi90 (bool), nhanh (bool).
     * $sk / $tk: search_key + next_page_token của lần trước (trang sau). Hồ sơ trả về được lưu vào tiktok_aff_creators (ảnh, open_id...).
     * @return array{rows:list<array>, next:string, key:string, niche:array}
     */
    public static function search(array $shop, array $f, string $sk = '', string $tk = ''): array
    {
        $niche = self::niche($shop);
        $cat = ['parent_category_id' => $niche['parent']];
        if (($f['nganh'] ?? 'dung') !== 'rong' && $niche['child'] !== '') {
            $cat['child_category_id_list'] = [$niche['child']];
        }
        $body = ['category' => [$cat]];
        if (trim((string) ($f['q'] ?? '')) !== '') {
            $body['keyword'] = ltrim(trim((string) $f['q']), '@');
        }
        $range = array_filter(['count_ge' => (int) ($f['fmin'] ?? 0), 'count_le' => (int) ($f['fmax'] ?? 0)]);
        if ($range) {
            $body['follower_demographics'] = ['count_range' => $range];
        }
        if ((int) ($f['view'] ?? 0) > 0) {
            $body['content_performance'] = ['avg_video_views' => (string) (int) $f['view']];
        }
        $aff = array_filter(['not_invited_l90_days' => !empty($f['moi90']), 'is_fast_growing' => !empty($f['nhanh'])]);
        if ($aff) {
            $body['affiliate_data'] = $aff;
        }
        if (isset(self::CONTENT[$f['loai'] ?? '']) && ($f['loai'] ?? '') !== '') {
            $body['advanced_filters'] = ['content_preference_type' => [(string) $f['loai']]];
        }
        if ($sk !== '') {
            $body['search_key'] = $sk;
        }
        $query = ['page_size' => 20] + ($tk !== '' ? ['page_token' => $tk] : []);
        $res = TikTokShop::shopCall($shop, 'POST', self::SEARCH, $query, $body);
        $rows = [];
        foreach ($res['creators'] ?? [] as $c) {
            $u = mb_strtolower(ltrim((string) ($c['username'] ?? ''), '@'));
            if ($u === '') {
                continue;
            }
            TikTokCreators::saveMarket($u, $c);
            $rows[] = $u;
        }
        return ['rows' => self::decorate($rows), 'next' => (string) ($res['next_page_token'] ?? ''), 'key' => (string) ($res['search_key'] ?? $sk), 'niche' => $niche];
    }

    /**
     * Nhà sáng tạo TikTok gợi ý cho sản phẩm $productId (mặc định: bông tẩy trang). $beautyOnly: chỉ giữ creator có ngành mỹ phẩm / làm đẹp.
     * Trang sau: $rk (recommend_key) + $tk (next_page_token), giữ nguyên sản phẩm + cách gợi ý. Mỗi trang 100 creator.
     * @return array{rows:list<array>, next:string, key:string, niche:array, total:int, product:string}
     */
    public static function recommend(array $shop, string $productId, string $strategy, bool $beautyOnly, string $rk = '', string $tk = ''): array
    {
        $niche = self::niche($shop);
        $productId = preg_replace('/\D/', '', $productId) ?: (string) ($niche['product_id'] ?? '');
        if ($productId === '') {
            throw new TikTokShopError('Chưa chọn sản phẩm để TikTok gợi ý creator.');
        }
        $body = ['matching_strategy' => isset(self::STRATEGY[$strategy]) ? $strategy : 'OVERALL', 'products' => [['product_id' => $productId]]];
        if ($rk !== '') {
            $body['recommend_key'] = $rk;
        }
        $res = TikTokShop::shopCall($shop, 'POST', self::RECOMMEND, ['page_size' => 100] + ($tk !== '' ? ['page_token' => $tk] : []), $body);
        $all = $res['creators'] ?? [];
        $extra = [];
        foreach ($all as $c) {
            $u = mb_strtolower(ltrim((string) ($c['username'] ?? ''), '@'));
            if ($u === '') {
                continue;
            }
            $cats = array_values(array_filter(array_map(static fn ($x) => trim((string) ($x['name'] ?? '')), $c['categories'] ?? [])));
            if ($beautyOnly && !self::isBeauty($c['categories'] ?? [], (string) ($niche['parent'] ?? ''))) {
                continue;
            }
            $pr = $c['creator_profile'] ?? [];
            if (isset($pr['video_play_cnt_30d_med'])) {
                $c['avg_ec_video_view_count'] = $pr['video_play_cnt_30d_med'];
            }
            TikTokCreators::saveMarket($u, $c);
            $g = $c['top_follower_demographics']['major_gender'] ?? [];
            $extra[$u] = ['reason' => (string) ($c['recommend_reason'] ?? ''), 'cats' => $cats, 'units' => isset($c['units_sold']) ? (int) $c['units_sold'] : null,
                'video_url' => (string) ($c['video']['url'] ?? ''), 'video_cover' => (string) ($c['video']['cover'] ?? ''),
                'female' => ($g['gender'] ?? '') === 'FEMALE' && isset($g['percentage']) ? (int) round((int) $g['percentage'] / 100) : null,
                'ages' => implode(', ', array_map(static fn ($a) => str_replace(['AGE_RANGE_', '_AND_ABOVE', '_'], ['', '+', '-'], (string) $a), $c['top_follower_demographics']['age_ranges'] ?? []))];
        }
        $rows = self::decorate(array_keys($extra));
        foreach ($rows as &$r) {
            $r += $extra[$r['username']] ?? [];
        }
        unset($r);
        $title = (string) (self::q('SELECT MIN(title) t FROM tiktok_products WHERE product_id = ?', [$productId])[0]['t'] ?? '');
        return ['rows' => $rows, 'next' => (string) ($res['next_page_token'] ?? ''), 'key' => (string) ($res['recommend_key'] ?? $rk), 'niche' => $niche,
            'total' => count($all), 'product' => $title !== '' ? $title : $productId, 'product_id' => $productId];
    }

    /** Creator thuộc ngành mỹ phẩm / làm đẹp: ngành chính trùng ngành cấp 1 của bông tẩy trang hoặc tên ngành chứa từ khoá làm đẹp. */
    public static function isBeauty(array $cats, string $parentId = ''): bool
    {
        // Chỉ xét ngành CHÍNH (ngành đầu tiên TikTok trả): creator đồ gia dụng có thêm chút làm đẹp không tính
        foreach (array_slice(array_values($cats), 0, 1) as $c) {
            $id = (string) ($c['id'] ?? '');
            $n = mb_strtolower((string) ($c['name'] ?? ''));
            if (($parentId !== '' && $id === $parentId) || array_filter(self::BEAUTY_WORDS, static fn ($w) => str_contains($n, $w))) {
                return true;
            }
        }
        return false;
    }

    /** Lượt mời creator còn lại trong kỳ (TikTok giới hạn theo hạng GMV của shop). null nếu TikTok không trả. */
    public static function quota(array $shop): ?array
    {
        try {
            $d = TikTokShop::shopCall($shop, 'GET', self::QUOTA);
        } catch (TikTokShopError $e) {
            error_log('KOC quota: ' . $e->getMessage());
            return null;
        }
        $d = $d['data'] ?? $d;
        if (!isset($d['quota_sum']) && empty($d['unlimited'])) {
            return null;
        }
        return ['unlimited' => !empty($d['unlimited']), 'sum' => (int) ($d['quota_sum'] ?? 0), 'used' => (int) ($d['quota_use'] ?? 0),
            'left' => max(0, (int) ($d['quota_sum'] ?? 0) - (int) ($d['quota_use'] ?? 0)), 'end' => (int) ($d['end_time'] ?? 0),
            'max_followers' => (int) ($d['reached_max_follower_cnt'] ?? 0)];
    }

    /** Hồ sơ đã lưu + đã mời chưa (khi nào, ai mời) + đã bán cho shop chưa. */
    private static function decorate(array $usernames): array
    {
        if (!$usernames) {
            return [];
        }
        $pf = TikTokCreators::profiles($usernames);
        $in = implode(',', array_fill(0, count($usernames), '?'));
        $inv = array_column(self::q("SELECT username, MAX(created_at) at, SUBSTRING_INDEX(GROUP_CONCAT(invited_by ORDER BY created_at DESC), ',', 1) who
            FROM tiktok_aff_invites WHERE username IN ($in) GROUP BY username", $usernames), null, 'username');
        $sold = array_column(self::q("SELECT creator, COUNT(DISTINCT order_id) n, SUM(gmv) g FROM tiktok_aff_orders WHERE creator IN ($in) AND returned = 0 GROUP BY creator", $usernames), null, 'creator');
        $out = [];
        foreach ($usernames as $u) {
            $p = $pf[$u] ?? ['username' => $u];
            $p['invited_at'] = (int) ($inv[$u]['at'] ?? 0);
            $p['invited_by'] = (string) ($inv[$u]['who'] ?? '');
            $p['shop_orders'] = (int) ($sold[$u]['n'] ?? 0);
            $p['shop_gmv'] = (float) ($sold[$u]['g'] ?? 0);
            $out[] = $p;
        }
        return $out;
    }

    // ------------------------------------------------------------------ Mời làm affiliate

    /** Sản phẩm đang bán của shop để chọn khi mời (bông tẩy trang được chọn sẵn). */
    public static function products(): array
    {
        $rows = self::q("SELECT shop_id, product_id, MIN(title) title, MIN(NULLIF(price, 0)) pmin, MAX(price) pmax, SUM(GREATEST(COALESCE(stock, 0), 0)) stock
            FROM tiktok_products WHERE product_id <> '' AND product_status IN ('', 'ACTIVATE', 'ACTIVE', 'LIVE')
            GROUP BY shop_id, product_id ORDER BY stock DESC, title");
        $rate = array_column(self::q('SELECT product_id, rate FROM tiktok_aff_products WHERE rate IS NOT NULL'), 'rate', 'product_id');
        foreach ($rows as &$r) {
            $t = mb_strtolower((string) $r['title']);
            $r['niche'] = (bool) array_filter(self::NICHE_WORDS, static fn ($w) => str_contains($t, $w));
            $r['open_rate'] = isset($rate[$r['product_id']]) ? (float) $rate[$r['product_id']] : null;
        }
        return $rows;
    }

    public static function defaults(): array
    {
        return [
            'rate' => (string) Settings::get('kol_moi_hh', '15'),
            'days' => (string) Settings::get('kol_moi_ngay', '30'),
            'phone' => (string) Settings::get('kol_moi_sdt', ''),
            'email' => (string) Settings::get('kol_moi_email', ''),
            'msg' => (string) Settings::get('kol_moi_tin', 'Chào bạn! Q.P Cosmétique mời bạn hợp tác bán bông tẩy trang Q.P với hoa hồng ưu đãi riêng, tặng mẫu dùng thử miễn phí. Bạn nhận lời mời và cho shop xin Zalo để hỗ trợ nội dung nhé!'),
        ];
    }

    /**
     * Gửi lời mời hợp tác riêng (target collaboration) cho các creator đã chọn. Mỗi lần tối đa 50 creator (giới hạn TikTok).
     * @param list<string> $usernames @param list<string> $productIds
     * @return array{sent:list<string>, skipped:list<string>, ids:list<string>}
     */
    public static function invite(string $shopId, array $usernames, array $productIds, float $rate, int $days, string $message, string $phone, string $email, bool $sample, bool $autoSample): array
    {
        $usernames = array_values(array_unique(array_filter(array_map(static fn ($u) => mb_strtolower(ltrim(trim((string) $u), '@')), $usernames))));
        $productIds = array_values(array_unique(array_filter(array_map(static fn ($p) => preg_replace('/\D/', '', (string) $p), $productIds))));
        $phone = trim($phone);
        $email = trim($email);
        $message = trim(str_replace("\r\n", "\n", $message));
        if (!$usernames) {
            throw new TikTokShopError('Chọn ít nhất 1 creator để mời.');
        }
        if (!$productIds || count($productIds) > 100) {
            throw new TikTokShopError('Chọn từ 1 đến 100 sản phẩm cho lời mời.');
        }
        if ($rate < 1 || $rate > 80) {
            throw new TikTokShopError('% hoa hồng phải từ 1% đến 80%.');
        }
        if ($phone === '' && $email === '') {
            throw new TikTokShopError('Nhập SĐT hoặc email liên hệ của shop (TikTok bắt buộc, creator thấy trong lời mời).');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new TikTokShopError('Email liên hệ chưa đúng.');
        }
        $days = max(1, min(365, $days));
        $shop = TikTokShop::freshShop($shopId);
        $pf = TikTokCreators::profiles($usernames);
        $open = [];
        $skipped = [];
        foreach ($usernames as $u) {
            $id = (string) ($pf[$u]['open_id'] ?? '');
            if ($id === '') { // chưa có mã creator: tra lại trên Creator Marketplace
                TikTokCreators::saveMarket($u, TikTokCreators::marketLookup($shop, $u));
                $id = (string) (TikTokCreators::profiles([$u])[$u]['open_id'] ?? '');
            }
            if ($id === '') {
                $skipped[] = $u;
            } else {
                $open[$u] = $id;
            }
        }
        if (!$open) {
            throw new TikTokShopError('Không tìm được mã creator trên TikTok của: @' . implode(', @', $skipped) . '.');
        }
        $contact = array_filter(['phone_number' => $phone, 'email' => $email]);
        $products = array_map(static fn ($p) => ['id' => $p, 'target_commission_rate' => (int) round($rate * 100)], $productIds);
        $by = mb_substr((string) (Perm::me()['username'] ?? ''), 0, 60);
        $sent = [];
        $ids = [];
        foreach (array_chunk($open, 50, true) as $i => $chunk) {
            $body = [
                'name' => mb_substr('KOC bông tẩy trang ' . date('d/m H:i') . ($i ? ' #' . ($i + 1) : ''), 0, 40),
                'end_time' => (string) (time() + $days * 86400),
                'products' => $products,
                'creator_user_open_ids' => array_values($chunk),
                'seller_contact_info' => $contact,
                'free_sample_rule' => ['has_free_sample' => $sample, 'is_sample_approval_exempt' => $sample && $autoSample],
                'collaboration_type' => 'STANDARD',
            ] + ($message !== '' ? ['message' => mb_substr($message, 0, 500)] : []);
            $res = TikTokShop::shopCall($shop, 'POST', self::CREATE, [], $body);
            $cid = (string) ($res['target_collaboration']['id'] ?? $res['id'] ?? '');
            $ids[] = $cid;
            $st = self::db()->prepare('INSERT INTO tiktok_aff_invites (shop_id, collab_id, username, open_id, products, rate, invited_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            foreach ($chunk as $u => $oid) {
                $st->execute([$shopId, $cid, $u, $oid, mb_substr(implode(',', $productIds), 0, 500), $rate, $by, time()]);
                $sent[] = $u;
            }
        }
        // Nhớ lựa chọn cho lần mời sau
        Settings::set('kol_moi_hh', (string) $rate);
        Settings::set('kol_moi_ngay', (string) $days);
        Settings::set('kol_moi_sdt', $phone);
        Settings::set('kol_moi_email', $email);
        Settings::set('kol_moi_tin', mb_substr($message, 0, 500));
        return ['sent' => $sent, 'skipped' => $skipped, 'ids' => array_filter($ids)];
    }

    /** Lời mời đã gửi gần đây (mới nhất trước). */
    public static function recent(int $limit = 30): array
    {
        return self::q('SELECT i.*, c.nickname, c.followers FROM tiktok_aff_invites i LEFT JOIN tiktok_aff_creators c ON c.username = i.username
            ORDER BY i.created_at DESC, i.id DESC LIMIT ' . (int) $limit);
    }

    /** Lỗi TikTok khi mời => câu dễ hiểu. */
    public static function friendly(string $msg): string
    {
        $map = [
            '16024019' => 'Hết lượt mời creator của shop trong kỳ này (TikTok giới hạn số lời mời). Thử lại sau hoặc mời ít creator hơn.',
            '16024016' => 'Có creator đã liên kết với 1 shop khác nên không mời được. Bỏ creator đó rồi mời lại.',
            '16024006' => 'Không mời được creator chính thức của shop.',
            '16024008' => 'Có sản phẩm không thuộc shop này.',
            '16024020' => 'Có creator nằm trong danh sách loại trừ của shop. Bỏ creator đó rồi mời lại.',
            '16024021' => 'Có creator vượt giới hạn follower cho lời mời. Bỏ creator đó rồi mời lại.',
            '50001703' => 'Lời nhắn có từ bị TikTok chặn. Sửa lời nhắn rồi gửi lại.',
        ];
        foreach ($map as $code => $text) {
            if (str_contains($msg, (string) $code)) {
                return $text;
            }
        }
        return TikTokAffiliate::friendly($msg, 'creators');
    }
}

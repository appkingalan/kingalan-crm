<?php
declare(strict_types=1);

final class ShopeeAdsError extends RuntimeException
{
}

/**
 * Quảng cáo Shopee (Shopee Ads, quảng cáo sản phẩm tự động / thủ công) qua Shopee Open Platform Ads API,
 * dùng chung app + token của shop đã kết nối ở trang Shopee (app cần quyền "Ads").
 *
 * Lưu: shopee_ads_campaigns (thông tin chiến dịch), shopee_ads_daily (số theo ngày), shopee_ads_hourly (số theo giờ).
 * Trang ?p=shopee-ads hiển thị giống trang Quảng cáo TikTok: chi QC so với đơn thực + tiền về ví từng đơn.
 */
final class ShopeeAds
{
    public const MAX_EDITS_PER_DAY = 6; // sửa liên tục làm Shopee phải học lại
    private static bool $tablesReady = false;

    public static function configured(): bool
    {
        return Shopee::configured();
    }

    public static function db(): PDO
    {
        $pdo = Shopee::db();
        if (!self::$tablesReady) {
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_ads_campaigns (
                campaign_id BIGINT UNSIGNED PRIMARY KEY,
                shop_id BIGINT UNSIGNED NOT NULL,
                ad_type VARCHAR(20) NOT NULL DEFAULT \'\',
                ad_name VARCHAR(255) NOT NULL DEFAULT \'\',
                campaign_status VARCHAR(30) NOT NULL DEFAULT \'\',
                bidding_method VARCHAR(30) NOT NULL DEFAULT \'\',
                placement VARCHAR(30) NOT NULL DEFAULT \'\',
                budget DECIMAL(15,2) NULL,
                roas_target DECIMAL(10,2) NULL,
                item_ids TEXT NULL,
                start_time INT UNSIGNED NOT NULL DEFAULT 0,
                end_time INT UNSIGNED NOT NULL DEFAULT 0,
                synced_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_shop (shop_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_ads_daily (
                campaign_id BIGINT UNSIGNED NOT NULL,
                stat_date DATE NOT NULL,
                shop_id BIGINT UNSIGNED NOT NULL,
                cost DECIMAL(15,2) NOT NULL DEFAULT 0,
                revenue DECIMAL(15,2) NOT NULL DEFAULT 0,
                orders INT NOT NULL DEFAULT 0,
                direct_revenue DECIMAL(15,2) NOT NULL DEFAULT 0,
                direct_orders INT NOT NULL DEFAULT 0,
                impressions BIGINT NOT NULL DEFAULT 0,
                clicks BIGINT NOT NULL DEFAULT 0,
                PRIMARY KEY (campaign_id, stat_date),
                KEY idx_date (stat_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_ads_hourly (
                campaign_id BIGINT UNSIGNED NOT NULL,
                stat_hour DATETIME NOT NULL,
                shop_id BIGINT UNSIGNED NOT NULL,
                cost DECIMAL(15,2) NOT NULL DEFAULT 0,
                revenue DECIMAL(15,2) NOT NULL DEFAULT 0,
                orders INT NOT NULL DEFAULT 0,
                PRIMARY KEY (campaign_id, stat_hour),
                KEY idx_hour (stat_hour)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_ads_edits (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                campaign_id BIGINT UNSIGNED NOT NULL,
                field VARCHAR(20) NOT NULL,
                old_value VARCHAR(60) NOT NULL DEFAULT \'\',
                new_value VARCHAR(60) NOT NULL DEFAULT \'\',
                created_by VARCHAR(64) NOT NULL DEFAULT \'\',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_c (campaign_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_ads_state (
                shop_id BIGINT UNSIGNED PRIMARY KEY,
                synced_at INT UNSIGNED NOT NULL DEFAULT 0,
                last_error TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            // Nhóm sản phẩm dùng chung danh sách nhóm với Quảng cáo TikTok, ghép theo mã sản phẩm Shopee.
            $pdo->exec('CREATE TABLE IF NOT EXISTS shopee_product_group_map (
                item_id VARCHAR(40) PRIMARY KEY,
                group_id INT UNSIGNED NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            TikTokAds::db(); // bảng tiktok_product_groups
            self::$tablesReady = true;
        }
        return $pdo;
    }

    /** Shop + trạng thái đồng bộ quảng cáo (dùng như "tài khoản QC" ở trang TikTok). */
    public static function accounts(): array
    {
        $db = self::db();
        $state = array_column($db->query('SELECT * FROM shopee_ads_state')->fetchAll(), null, 'shop_id');
        $out = [];
        foreach (Shopee::shops() as $s) {
            $st = $state[$s['shop_id']] ?? [];
            $out[] = ['shop_id' => (string) $s['shop_id'], 'shop_name' => (string) ($s['shop_name'] ?: 'Shop ' . $s['shop_id']),
                'synced_at' => (int) ($st['synced_at'] ?? 0), 'last_error' => $st['last_error'] ?? null];
        }
        return $out;
    }

    private static function state(int $shopId, ?string $error, bool $ok): void
    {
        $db = self::db();
        if ($ok) {
            $db->prepare('REPLACE INTO shopee_ads_state (shop_id, synced_at, last_error) VALUES (?, ?, NULL)')->execute([$shopId, time()]);
        } else {
            $db->prepare('INSERT INTO shopee_ads_state (shop_id, last_error) VALUES (?, ?) ON DUPLICATE KEY UPDATE last_error = VALUES(last_error)')->execute([$shopId, $error]);
        }
    }

    private static function api(string $path, array $query, array $shop, ?array $body = null): array
    {
        try {
            return Shopee::call($path, $query, $shop, $body);
        } catch (ShopeeError $e) {
            $m = $e->getMessage();
            if (str_contains($m, 'permission') || str_contains($m, 'no_permission')) {
                $m .= ' — App Shopee chưa có quyền Ads: vào open.shopee.com > App > bật quyền Ads (Marketing), rồi bấm "Kết nối thêm shop" ở trang Shopee để uỷ quyền lại.';
            }
            throw new ShopeeAdsError($m);
        }
    }

    /**
     * Gọi API theo nhóm chiến dịch. Danh sách Shopee trả về có lẫn mã mà chính API số liệu từ chối
     * ("has invalid product ads campaign ids- 123, 456") và 1 mã như vậy làm hỏng cả lô: bỏ đúng các mã đó rồi gọi lại.
     * @param list<string> $chunk
     * @param array<string,true> $bad mã bị từ chối, dùng chung cho các lần gọi sau
     */
    private static function apiIds(string $path, array $query, array $chunk, array &$bad, array $shop): mixed
    {
        while (true) {
            $chunk = array_values(array_filter($chunk, static fn ($id) => !isset($bad[$id])));
            if (!$chunk) {
                return [];
            }
            try {
                return self::api($path, $query + ['campaign_id_list' => implode(',', $chunk)], $shop)['response'] ?? [];
            } catch (ShopeeAdsError $e) {
                $drop = preg_match('/invalid product ads campaign ids?\s*[-:]\s*\[?([\d\s,]+)/i', $e->getMessage(), $m)
                    ? array_intersect(preg_split('/\D+/', $m[1], -1, PREG_SPLIT_NO_EMPTY) ?: [], $chunk) : [];
                if (!$drop) {
                    throw $e; // lỗi khác: báo như cũ
                }
                foreach ($drop as $id) {
                    $bad[$id] = true;
                }
            }
        }
    }

    private static function dmy(string $ymd): string
    {
        return date('d-m-Y', strtotime($ymd));
    }

    private static function normStatus(string $s): string
    {
        return match (strtolower($s)) {
            'ongoing', 'scheduled' => 'ENABLE',
            'paused' => 'DISABLE',
            default => strtoupper($s),
        };
    }

    // ------------------------------------------------------------------ Đồng bộ

    /**
     * Lấy chiến dịch + số liệu $days ngày gần nhất (theo ngày) và theo giờ cho tối đa 3 ngày cuối.
     * @return array{campaigns:int, hours:int, warn:string}
     */
    public static function sync(int $shopId, int $days = 3, bool $hourly = true): array
    {
        $db = self::db();
        try {
            $shop = Shopee::freshShop($shopId);
        } catch (ShopeeError $e) {
            self::state($shopId, $e->getMessage(), false);
            throw new ShopeeAdsError($e->getMessage());
        }
        try {
            // 1) Danh sách chiến dịch
            $ids = [];
            $offset = 0;
            do {
                $r = self::api('/api/v2/ads/get_product_level_campaign_id_list', ['ad_type' => 'all', 'offset' => $offset, 'limit' => 100], $shop)['response'] ?? [];
                foreach ($r['campaign_list'] ?? [] as $c) {
                    if (!empty($c['campaign_id'])) {
                        $ids[] = (string) $c['campaign_id'];
                    }
                }
                $offset += 100;
            } while (!empty($r['has_next_page']) && $offset < 5000);
            $ids = array_values(array_unique($ids));
            // Mã Shopee từ chối được nhớ 1 ngày để không hỏi lại từng mã mỗi 10 phút.
            $badKey = 'sp_ads_bad_' . $shopId;
            $saved = json_decode((string) Settings::get($badKey, ''), true);
            $fresh = is_array($saved) && ($saved['day'] ?? '') === date('Y-m-d');
            $bad = $fresh ? array_fill_keys(array_map('strval', $saved['ids'] ?? []), true) : [];
            $known = $fresh ? count($bad) : -1;

            // 2) Thông tin chiến dịch (tên, trạng thái, ngân sách, ROAS mục tiêu, sản phẩm)
            $up = $db->prepare('INSERT INTO shopee_ads_campaigns (campaign_id, shop_id, ad_type, ad_name, campaign_status, bidding_method, placement, budget, roas_target, item_ids, start_time, end_time)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE shop_id = VALUES(shop_id), ad_type = VALUES(ad_type), ad_name = VALUES(ad_name),
                campaign_status = VALUES(campaign_status), bidding_method = VALUES(bidding_method), placement = VALUES(placement), budget = VALUES(budget),
                roas_target = VALUES(roas_target), item_ids = VALUES(item_ids), start_time = VALUES(start_time), end_time = VALUES(end_time)');
            foreach (array_chunk($ids, 100) as $chunk) {
                $r = self::apiIds('/api/v2/ads/get_product_level_campaign_setting_info', ['info_type_list' => '1,3,4'], $chunk, $bad, $shop);
                foreach ($r['campaign_list'] ?? [] as $c) {
                    $ci = $c['common_info'] ?? [];
                    $items = array_map('strval', $ci['item_id_list'] ?? []);
                    foreach ($c['auto_product_ads_info'] ?? [] as $ap) {
                        if (!empty($ap['item_id'])) {
                            $items[] = (string) $ap['item_id'];
                        }
                    }
                    $budget = $ci['campaign_budget'] ?? null;
                    $roas = $c['auto_bidding_info']['roas_target'] ?? null;
                    $up->execute([(string) $c['campaign_id'], $shopId, (string) ($ci['ad_type'] ?? ''), mb_substr((string) ($ci['ad_name'] ?? ''), 0, 255),
                        (string) ($ci['campaign_status'] ?? ''), (string) ($ci['bidding_method'] ?? ''), (string) ($ci['campaign_placement'] ?? ''),
                        $budget === null || (float) $budget <= 0 ? null : (float) $budget, $roas === null || (float) $roas <= 0 ? null : (float) $roas,
                        json_encode(array_values(array_unique($items))), (int) ($ci['campaign_duration']['start_time'] ?? 0), (int) ($ci['campaign_duration']['end_time'] ?? 0)]);
                }
            }

            // 3) Số liệu theo ngày (tối đa 30 ngày / lần gọi)
            $days = max(1, min(90, $days));
            $end = date('Y-m-d');
            $start = date('Y-m-d', strtotime("-" . ($days - 1) . " day"));
            $daily = $db->prepare('REPLACE INTO shopee_ads_daily (campaign_id, stat_date, shop_id, cost, revenue, orders, direct_revenue, direct_orders, impressions, clicks)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            for ($s = $start; $s <= $end; $s = date('Y-m-d', strtotime($s . ' +30 day'))) {
                $e = min($end, date('Y-m-d', strtotime($s . ' +29 day')));
                foreach (array_chunk($ids, 100) as $chunk) {
                    $rows = self::apiIds('/api/v2/ads/get_product_campaign_daily_performance',
                        ['start_date' => self::dmy($s), 'end_date' => self::dmy($e)], $chunk, $bad, $shop);
                    foreach (self::campaignRows($rows) as $c) {
                        foreach ($c['metrics_list'] ?? [] as $m) {
                            $date = self::ymd((string) ($m['date'] ?? ''));
                            if ($date === null) {
                                continue;
                            }
                            $daily->execute([(string) $c['campaign_id'], $date, $shopId, (float) ($m['expense'] ?? 0), (float) ($m['broad_gmv'] ?? 0),
                                (int) ($m['broad_order'] ?? 0), (float) ($m['direct_gmv'] ?? 0), (int) ($m['direct_order'] ?? 0),
                                (int) ($m['impression'] ?? 0), (int) ($m['clicks'] ?? 0)]);
                        }
                    }
                }
            }

            // 4) Theo giờ cho tối đa 3 ngày cuối
            $hours = 0;
            if ($hourly) {
                $hr = $db->prepare('REPLACE INTO shopee_ads_hourly (campaign_id, stat_hour, shop_id, cost, revenue, orders) VALUES (?, ?, ?, ?, ?, ?)');
                for ($i = 0; $i < min(3, $days); $i++) {
                    $day = date('Y-m-d', strtotime("-$i day"));
                    foreach (array_chunk($ids, 100) as $chunk) {
                        $rows = self::apiIds('/api/v2/ads/get_product_campaign_hourly_performance',
                            ['performance_date' => self::dmy($day)], $chunk, $bad, $shop);
                        foreach (self::campaignRows($rows) as $c) {
                            foreach ($c['metrics_list'] ?? [] as $m) {
                                $h = (int) ($m['hour'] ?? -1);
                                if ($h < 0 || $h > 23) {
                                    continue;
                                }
                                $hr->execute([(string) $c['campaign_id'], sprintf('%s %02d:00:00', $day, $h), $shopId,
                                    (float) ($m['expense'] ?? 0), (float) ($m['broad_gmv'] ?? 0), (int) ($m['broad_order'] ?? 0)]);
                                $hours++;
                            }
                        }
                    }
                }
            }
            if (count($bad) !== $known) {
                Settings::set($badKey, json_encode(['day' => date('Y-m-d'), 'ids' => array_map('strval', array_keys($bad))]));
            }
            self::state($shopId, null, true);
            return ['campaigns' => count($ids), 'hours' => $hours, 'warn' => ''];
        } catch (ShopeeAdsError $e) {
            self::state($shopId, $e->getMessage(), false);
            throw $e;
        }
    }

    /** Shopee trả response là mảng [{shop_id, campaign_list:[...]}] (đôi khi là 1 object): gom lại các chiến dịch. */
    private static function campaignRows(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }
        if (isset($rows['campaign_list'])) {
            $rows = [$rows];
        }
        $out = [];
        foreach ($rows as $r) {
            foreach (($r['campaign_list'] ?? []) as $c) {
                if (!empty($c['campaign_id'])) {
                    $out[] = $c;
                }
            }
        }
        return $out;
    }

    private static function ymd(string $d): ?string
    {
        if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $d, $m)) {
            return "$m[3]-$m[2]-$m[1]";
        }
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
    }

    // ------------------------------------------------------------------ Sửa chiến dịch

    public static function campaign(string $id): ?array
    {
        $st = self::db()->prepare('SELECT * FROM shopee_ads_campaigns WHERE campaign_id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function editsToday(string $campaignId): int
    {
        $st = self::db()->prepare('SELECT COUNT(*) FROM shopee_ads_edits WHERE campaign_id = ? AND created_at >= CURDATE()');
        $st->execute([$campaignId]);
        return (int) $st->fetchColumn();
    }

    /** Sửa trạng thái / ngân sách ngày / ROAS mục tiêu trên Shopee. */
    public static function update(string $campaignId, string $field, string $value): string
    {
        $c = self::campaign($campaignId) ?? throw new ShopeeAdsError('Không tìm thấy chiến dịch.');
        if (self::editsToday($campaignId) >= self::MAX_EDITS_PER_DAY) {
            throw new ShopeeAdsError('Chiến dịch này đã sửa ' . self::MAX_EDITS_PER_DAY . ' lần hôm nay, để mai sửa tiếp cho Shopee kịp học.');
        }
        $shop = Shopee::freshShop((int) $c['shop_id']);
        $body = ['reference_id' => 'ka' . bin2hex(random_bytes(6)), 'campaign_id' => (int) $campaignId];
        $old = '';
        switch ($field) {
            case 'status':
                $body['edit_action'] = $value === 'ENABLE' ? 'resume' : 'pause';
                $old = self::normStatus((string) $c['campaign_status']);
                $msg = $value === 'ENABLE' ? 'Đã bật lại chiến dịch.' : 'Đã tạm dừng chiến dịch.';
                $set = ['campaign_status', $value === 'ENABLE' ? 'ongoing' : 'paused'];
                break;
            case 'budget':
                $v = (int) $value;
                if ($v < 1000) {
                    throw new ShopeeAdsError('Ngân sách ngày không hợp lệ.');
                }
                $body['edit_action'] = 'change_budget';
                $body['budget'] = $v;
                $old = (string) $c['budget'];
                $msg = 'Đã đổi ngân sách ngày thành ' . num($v) . 'đ.';
                $set = ['budget', $v];
                break;
            case 'roas_bid':
                $v = (float) str_replace(',', '.', $value);
                if ($v <= 0 || $v > 100) {
                    throw new ShopeeAdsError('ROAS mục tiêu không hợp lệ.');
                }
                $body['edit_action'] = 'change_roas_target';
                $body['roas_target'] = round($v, 1);
                $old = (string) $c['roas_target'];
                $msg = 'Đã đổi ROAS mục tiêu thành ' . num($v, 1) . '.';
                $set = ['roas_target', round($v, 1)];
                break;
            default:
                throw new ShopeeAdsError('Thao tác không hợp lệ.');
        }
        $path = strtolower((string) $c['ad_type']) === 'auto' ? '/api/v2/ads/edit_auto_product_ads' : '/api/v2/ads/edit_manual_product_ads';
        self::api($path, [], $shop, $body);
        self::db()->prepare("UPDATE shopee_ads_campaigns SET {$set[0]} = ? WHERE campaign_id = ?")->execute([$set[1], $campaignId]);
        self::db()->prepare('INSERT INTO shopee_ads_edits (campaign_id, field, old_value, new_value, created_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$campaignId, $field, $old, (string) $set[1], Perm::me()['username'] ?? '']);
        Records::log('Sửa QC Shopee', 'shopee_ads', 0, ($c['ad_name'] ?: $campaignId) . ': ' . $msg);
        return $msg;
    }

    // ------------------------------------------------------------------ Nhóm sản phẩm

    public static function groups(): array
    {
        self::db();
        return TikTokAds::groups();
    }

    public static function setGroup(string $itemId, int $groupId): void
    {
        if ($itemId === '') {
            throw new ShopeeAdsError('Thiếu mã sản phẩm.');
        }
        if ($groupId <= 0) {
            self::db()->prepare('DELETE FROM shopee_product_group_map WHERE item_id = ?')->execute([$itemId]);
            return;
        }
        if (!isset(self::groups()[$groupId])) {
            throw new ShopeeAdsError('Nhóm không tồn tại.');
        }
        self::db()->prepare('REPLACE INTO shopee_product_group_map (item_id, group_id) VALUES (?, ?)')->execute([$itemId, $groupId]);
    }

    // ------------------------------------------------------------------ Báo cáo cho trang

    /**
     * Gộp số liệu quảng cáo Shopee với đơn Shopee thực trong CRM cho khoảng ngày [from, to] (cùng cấu trúc
     * với TikTokAds::dashboard để trang hiển thị giống hệt). Doanh thu / đơn / giá vốn thực của mỗi nhóm
     * sản phẩm được chia cho các chiến dịch theo tỉ lệ doanh thu Shopee báo của nhóm đó trong từng chiến dịch.
     */
    public static function dashboard(string $from, string $to): array
    {
        $db = self::db();
        $set = TikTokAds::settings();
        $vat = $set['vat_pct'] / 100;
        $groups = self::groups();
        $map = array_column($db->query('SELECT item_id, group_id FROM shopee_product_group_map')->fetchAll(), 'group_id', 'item_id');
        $gkey = static fn (string $pid): string => isset($map[$pid]) && isset($groups[(int) $map[$pid]]) ? 'g' . (int) $map[$pid] : 'p' . $pid;
        $toNext = date('Y-m-d', strtotime($to . ' +1 day'));

        $titles = [];
        foreach ($db->query('SELECT item_id, MAX(title) t FROM shopee_products GROUP BY item_id')->fetchAll() as $p) {
            $titles[(string) $p['item_id']] = (string) $p['t'];
        }

        // --- Chiến dịch + số liệu Shopee báo ---
        $camps = [];
        foreach ($db->query('SELECT * FROM shopee_ads_campaigns ORDER BY ad_name')->fetchAll() as $c) {
            $camps[$c['campaign_id']] = [
                'id' => (string) $c['campaign_id'], 'name' => (string) $c['ad_name'], 'type' => strtoupper((string) $c['ad_type']),
                'status' => self::normStatus((string) $c['campaign_status']), 'raw_status' => (string) $c['campaign_status'],
                'budget' => $c['budget'] !== null ? (float) $c['budget'] : null, 'roas_bid' => $c['roas_target'] !== null ? (float) $c['roas_target'] : null,
                'items' => json_decode((string) ($c['item_ids'] ?? '[]'), true) ?: [],
                'cost' => 0.0, 'tt_rev' => 0.0, 'tt_orders' => 0, 'groups' => [],
                'real_rev' => 0.0, 'payout' => 0.0, 'real_orders' => 0.0, 'cancelled' => 0.0, 'cogs' => 0.0, 'edits' => 0,
            ];
        }
        $st = $db->prepare('SELECT campaign_id, SUM(cost) cost, SUM(revenue) rev, SUM(orders) o FROM shopee_ads_daily WHERE stat_date BETWEEN ? AND ? GROUP BY campaign_id');
        $st->execute([$from, $to]);
        foreach ($st->fetchAll() as $h) {
            if (isset($camps[$h['campaign_id']])) {
                $camps[$h['campaign_id']]['cost'] = (float) $h['cost'];
                $camps[$h['campaign_id']]['tt_rev'] = (float) $h['rev'];
                $camps[$h['campaign_id']]['tt_orders'] = (int) $h['o'];
            }
        }
        foreach ($db->query('SELECT campaign_id, COUNT(*) n FROM shopee_ads_edits WHERE created_at >= CURDATE() GROUP BY campaign_id')->fetchAll() as $e) {
            if (isset($camps[$e['campaign_id']])) {
                $camps[$e['campaign_id']]['edits'] = (int) $e['n'];
            }
        }

        // --- Theo sản phẩm: Shopee báo theo chiến dịch; chiến dịch nhiều sản phẩm thì chia đều cho các sản phẩm ---
        $spu = [];
        $weights = [];
        foreach ($camps as $id => $c) {
            if (!$c['items'] || ($c['cost'] <= 0 && $c['tt_rev'] <= 0)) {
                continue;
            }
            $n = count($c['items']);
            foreach ($c['items'] as $pid) {
                $pid = (string) $pid;
                $spu[$pid] ??= ['product_id' => $pid, 'title' => $titles[$pid] ?? ('Sản phẩm #' . $pid), 'group_id' => isset($map[$pid]) ? (int) $map[$pid] : 0,
                    'campaigns' => [], 'cost' => 0.0, 'tt_rev' => 0.0, 'orders' => 0];
                $spu[$pid]['cost'] += $c['cost'] / $n;
                $spu[$pid]['tt_rev'] += $c['tt_rev'] / $n;
                $spu[$pid]['orders'] += (int) round($c['tt_orders'] / $n);
                $spu[$pid]['campaigns'][$id] = $c['name'] ?: ('#' . $id);
                $weights[$id][$gkey($pid)] = ($weights[$id][$gkey($pid)] ?? 0) + ($c['tt_rev'] > 0 ? $c['tt_rev'] / $n : 0.0);
            }
        }

        // --- Đơn Shopee thực trong CRM theo nhóm sản phẩm ---
        $costBySku = [];
        try {
            foreach (Records::query('SELECT sku, tiktok_sku, shopee_sku, cost FROM ka_products WHERE cost IS NOT NULL AND cost > 0') as $p) {
                foreach ([(string) $p['shopee_sku'], (string) $p['sku'], (string) $p['tiktok_sku']] as $k) {
                    if ($k !== '' && !isset($costBySku[$k])) {
                        $costBySku[$k] = (float) $p['cost'];
                    }
                }
            }
        } catch (Throwable) {
        }
        $real = [];
        $missingCost = [];
        $fin = [];
        $avgRatio = null;
        try {
            $st = $db->prepare('SELECT s.order_sn, s.status, s.settlement FROM shopee_settlements s JOIN shopee_orders o ON o.shop_id = s.shop_id AND o.order_sn = s.order_sn
                WHERE o.create_time >= ? AND o.create_time < ?');
            $st->execute([strtotime($from . ' 00:00:00'), strtotime($toNext . ' 00:00:00')]);
            foreach ($st->fetchAll() as $f) {
                $fin[(string) $f['order_sn']] = [(string) $f['status'], (float) $f['settlement']];
            }
            // Tỉ lệ tính trên giá bán × số lượng, cùng cách với doanh thu bên dưới (total_amount đã trừ voucher sàn, dùng nó thì tiền về ví bị cao)
            $st = $db->prepare("SELECT SUM(s.settlement) st, SUM(COALESCE(o.items_value, o.total_amount)) tot, COUNT(*) n FROM shopee_settlements s JOIN shopee_orders o ON o.shop_id = s.shop_id AND o.order_sn = s.order_sn
                WHERE s.status = ? AND o.create_time >= ? AND o.order_status NOT IN ('CANCELLED', 'UNPAID') AND o.total_amount > 0 AND s.settlement > 0");
            foreach (['SETTLED', 'UNSETTLED'] as $stt) {
                $st->execute([$stt, time() - 30 * 86400]);
                $a = $st->fetch();
                if ($a && (int) $a['n'] >= 5 && (float) $a['tot'] > 0) {
                    $avgRatio = min(1.0, (float) $a['st'] / (float) $a['tot']);
                    break;
                }
            }
        } catch (Throwable) {
        }
        $finCount = ['settled' => 0, 'est' => 0, 'avg' => 0, 'none' => 0];
        $st = $db->prepare('SELECT order_sn, order_status, items_json FROM shopee_orders WHERE create_time >= ? AND create_time < ?');
        $st->execute([strtotime($from . ' 00:00:00'), strtotime($toNext . ' 00:00:00')]);
        $totalOrders = $totalCancelled = $totalUnpaid = 0;
        foreach ($st->fetchAll() as $o) {
            $items = json_decode((string) $o['items_json'], true) ?: [];
            $status = (string) $o['order_status'];
            $isCancel = in_array($status, ['CANCELLED', 'IN_CANCEL'], true);
            $skip = $status === 'UNPAID';
            $totalOrders++;
            $totalCancelled += $isCancel ? 1 : 0;
            $totalUnpaid += $skip ? 1 : 0;
            $lineRev = [];
            foreach ($items as $it) {
                $k = $gkey((string) ($it['product_id'] ?? ''));
                $lineRev[$k] = ($lineRev[$k] ?? 0) + (float) ($it['price'] ?? 0) * (int) ($it['qty'] ?? 1);
                $real[$k] ??= ['rev' => 0.0, 'payout' => 0.0, 'orders' => 0.0, 'cancelled' => 0.0, 'cogs' => 0.0];
                if (!$isCancel && !$skip) {
                    $sku = (string) ($it['sku'] ?? '');
                    if (isset($costBySku[$sku])) {
                        $real[$k]['cogs'] += $costBySku[$sku] * (int) ($it['qty'] ?? 1);
                    } else {
                        $missingCost[$sku !== '' ? $sku : ('#' . ($it['product_id'] ?? ''))] = (string) ($it['name'] ?? '');
                    }
                }
            }
            $v0 = array_sum($lineRev);
            $sum = $v0 ?: 1;
            $payout = null;
            if (!$isCancel && !$skip) {
                $f = $fin[(string) $o['order_sn']] ?? null;
                if ($f !== null) {
                    $payout = $f[1];
                    $finCount[$f[0] === 'SETTLED' ? 'settled' : 'est']++;
                } elseif ($avgRatio !== null) {
                    $payout = array_sum($lineRev) * $avgRatio;
                    $finCount['avg']++;
                } else {
                    $finCount['none']++;
                }
            }
            foreach ($lineRev as $k => $v) {
                $share = count($lineRev) > 1 ? $v / $sum : 1.0;
                if ($isCancel) {
                    $real[$k]['cancelled'] += $share;
                } elseif (!$skip) {
                    $real[$k]['rev'] += $v;
                    // đơn 0đ (hàng mẫu) vẫn bị sàn trừ phí: chia đều cho các nhóm, không để mất
                    $real[$k]['payout'] += $payout === null ? $v : $payout * ($v0 > 0 ? $v / $v0 : 1 / count($lineRev));
                    $real[$k]['orders'] += $share;
                }
            }
        }

        // --- Chia đơn thực cho chiến dịch ---
        $groupTotal = [];
        foreach ($weights as $ws) {
            foreach ($ws as $k => $w) {
                $groupTotal[$k] = ($groupTotal[$k] ?? 0) + $w;
            }
        }
        foreach ($weights as $cid => $ws) {
            foreach ($ws as $k => $w) {
                $share = ($groupTotal[$k] ?? 0) > 0 ? $w / $groupTotal[$k] : 0;
                $g = $real[$k] ?? ['rev' => 0, 'payout' => 0, 'orders' => 0, 'cancelled' => 0, 'cogs' => 0];
                $camps[$cid]['real_rev'] += $g['rev'] * $share;
                $camps[$cid]['payout'] += $g['payout'] * $share;
                $camps[$cid]['real_orders'] += $g['orders'] * $share;
                $camps[$cid]['cancelled'] += $g['cancelled'] * $share;
                $camps[$cid]['cogs'] += $g['cogs'] * $share;
                $label = str_starts_with($k, 'g') ? $groups[(int) substr($k, 1)] : 'Chưa phân loại';
                $camps[$cid]['groups'][$label] = ($camps[$cid]['groups'][$label] ?? 0) + $share;
            }
        }

        // --- Lãi lỗ, nhận định (dùng chung cách tính với Quảng cáo TikTok) ---
        $sum = ['budget' => 0.0, 'cost' => 0.0, 'tt_rev' => 0.0, 'tt_orders' => 0, 'real_rev' => 0.0, 'payout' => 0.0, 'real_orders' => 0.0, 'cancelled' => 0.0, 'cogs' => 0.0, 'profit' => 0.0];
        $feeKnown = $finCount['none'] === 0;
        $counts = ['all' => 0, 'loss' => 0, 'thin' => 0, 'good' => 0, 'up' => 0, 'idle' => 0];
        foreach ($camps as &$c) {
            $c += TikTokAds::judge($c, $vat, $feeKnown);
            if ($c['tip'] !== null) {
                $c['tip'] = str_replace(['ROI mục tiêu', 'TikTok'], ['ROAS mục tiêu', 'Shopee'], $c['tip']);
            }
            if ($c['roas_bid'] === null) {
                $c['suggest'] = null; // chiến dịch đặt giá thầu thủ công: không có ROAS mục tiêu để chỉnh
            }
            $counts[$c['verdict']]++;
            if ($c['verdict'] !== 'idle') {
                $counts['all']++;
            }
            if ($c['status'] === 'ENABLE' && $c['budget'] !== null) {
                $sum['budget'] += $c['budget'];
            }
            foreach (['cost', 'tt_rev', 'tt_orders', 'real_rev', 'payout', 'real_orders', 'cancelled', 'cogs', 'profit'] as $k) {
                $sum[$k] += $c[$k];
            }
        }
        unset($c);
        uasort($camps, static fn ($a, $b) => [$b['cost'], $b['status'] === 'ENABLE'] <=> [$a['cost'], $a['status'] === 'ENABLE']);
        $sum['fee'] = $sum['real_rev'] - $sum['payout'];
        $sum['vat'] = $sum['real_rev'] * $vat;
        $finErr = null;
        $finAt = 0;
        try {
            foreach (Shopee::shops() as $sh) {
                $fs = Shopee::finance((int) $sh['shop_id']);
                $finErr ??= $fs['last_error'];
                $finAt = max($finAt, $fs['synced_at']);
            }
        } catch (Throwable) {
        }
        foreach ($spu as &$s) {
            $s['campaigns'] = implode(', ', $s['campaigns']);
            $s['roi'] = $s['cost'] > 0 ? $s['tt_rev'] / $s['cost'] : null;
        }
        unset($s);
        usort($spu, static fn ($a, $b) => $b['cost'] <=> $a['cost']);

        // --- Theo giờ (ngày cuối của khoảng) ---
        $hourly = array_fill(0, 24, ['cost' => 0.0, 'rev' => 0.0, 'orders' => 0, 'has' => false]);
        $st = $db->prepare('SELECT HOUR(stat_hour) h, SUM(cost) cost, SUM(revenue) rev, SUM(orders) o FROM shopee_ads_hourly WHERE stat_hour >= ? AND stat_hour < ? GROUP BY HOUR(stat_hour)');
        $st->execute([$to . ' 00:00:00', $toNext . ' 00:00:00']);
        foreach ($st->fetchAll() as $h) {
            $i = (int) $h['h'];
            $hourly[$i] = ['cost' => (float) $h['cost'], 'rev' => (float) $h['rev'], 'orders' => (int) $h['o'], 'has' => true];
        }

        return [
            'campaigns' => array_values($camps), 'counts' => $counts, 'sum' => $sum, 'spu' => array_values($spu), 'hasSpu' => false,
            'hourly' => $hourly, 'groups' => $groups, 'settings' => $set, 'rateError' => null,
            'fin' => $finCount, 'avgRatio' => $avgRatio, 'finError' => $finErr, 'finAt' => $finAt,
            'shopOrders' => $totalOrders, 'shopCancelled' => $totalCancelled,
            'shop' => self::shopTotals($real, $totalOrders, $totalCancelled, $totalUnpaid, $sum['cost'], $vat),
            'missingCost' => array_slice($missingCost, 0, 20, true), 'missingCostCount' => count($missingCost),
        ];
    }

    /**
     * Toàn shop trong khoảng ngày (không chia theo chiến dịch): cùng định nghĩa với từng chiến dịch.
     * Doanh thu tổng = giá bán × số lượng của đơn không huỷ / đã thanh toán; tiền về ví theo từng đơn;
     * lãi = tiền về ví − VAT − giá vốn − toàn bộ chi QC.
     */
    private static function shopTotals(array $real, int $all, int $cancelled, int $unpaid, float $adCost, float $vat): array
    {
        $t = ['rev' => 0.0, 'payout' => 0.0, 'cogs' => 0.0];
        foreach ($real as $g) {
            $t['rev'] += $g['rev'];
            $t['payout'] += $g['payout'];
            $t['cogs'] += $g['cogs'];
        }
        $t['orders'] = $all - $cancelled - $unpaid;
        $t['cancelled'] = $cancelled;
        $t['unpaid'] = $unpaid;
        $t['all'] = $all;
        $t['fee'] = $t['rev'] - $t['payout'];
        $t['vat'] = $t['rev'] * $vat;
        $t['cost'] = $adCost;
        $t['profit'] = $t['payout'] - $t['vat'] - $t['cogs'] - $adCost;
        return $t;
    }
}

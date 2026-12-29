<?php
declare(strict_types=1);

/**
 * Tiền trên các sàn (trang Tài chính): tiền trong ví, tiền sẽ quyết toán, tiền đã quyết toán, kèm từng đơn.
 * - Sẽ quyết toán: đúng danh sách "Sẽ quyết toán" của Seller Center (sàn ước tính từng đơn, có lý do chưa trả).
 * - Đã quyết toán: các kỳ quyết toán của sàn + từng giao dịch trong kỳ (số thật).
 * - Ví TikTok: Open API không có số dư ví. CRM lấy số dư xem trên Seller Center tại 1 thời điểm (mốc) rồi cộng kỳ quyết toán
 *   đã vào ví, trừ lệnh rút và tiền quảng cáo trừ thẳng vào ví (GMV Pay) sau mốc đó. Chưa có mốc thì không hiện số.
 * - Ví Shopee: số dư thật Shopee ghi trên giao dịch ví mới nhất.
 * Tiền lưu có dấu như sàn trả về: phí, vận chuyển là số âm; doanh thu + phí + vận chuyển + điều chỉnh = tiền về ví.
 */
final class MarketWallet
{
    public const DAYS = 95; // tải chi tiết từng đơn đã quyết toán trong chừng này ngày
    public const PER_PAGE = 20;
    public const REASONS = [
        'giao' => ['Đang chờ giao hàng', '#35d0c8', 'Đơn đang trên đường tới khách. Giao xong sàn mới bắt đầu tính ngày trả tiền.'],
        'hoan' => ['Đang xử lý trả hàng, hoàn tiền', '#ff5c6c', 'Khách yêu cầu trả hàng hoặc hoàn tiền. Xử lý xong yêu cầu thì sàn mới quyết toán.'],
        'cho' => ['Đã giao, đang chờ quyết toán', '#ff9f43', 'Khách đã nhận hàng, sàn đang giữ tiền tới ngày quyết toán.'],
        'khac' => ['Lý do khác', '#9aa6c2', 'Sàn chưa nêu rõ lý do.'],
    ];
    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo() ?? throw new RuntimeException('Chưa kết nối được cơ sở dữ liệu.');
        if (!self::$ready) {
            $end = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            // Kỳ quyết toán của sàn (TikTok: 1 kỳ / ngày, khoản trừ GMV Pay là kỳ riêng; Shopee: gom theo ngày)
            $pdo->exec("CREATE TABLE IF NOT EXISTS mkt_fin_statements (
                platform VARCHAR(10) NOT NULL, shop_id VARCHAR(40) NOT NULL, id VARCHAR(40) NOT NULL,
                stime INT UNSIGNED NOT NULL DEFAULT 0, ptime INT UNSIGNED NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT '',
                revenue DECIMAL(15,2) NOT NULL DEFAULT 0, fee DECIMAL(15,2) NOT NULL DEFAULT 0, shipping DECIMAL(15,2) NOT NULL DEFAULT 0,
                adjustment DECIMAL(15,2) NOT NULL DEFAULT 0, settlement DECIMAL(15,2) NOT NULL DEFAULT 0,
                lines_at INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (platform, shop_id, id), KEY idx_time (platform, shop_id, stime)$end");
            // Từng giao dịch: state U = sẽ quyết toán (thay mới sau mỗi vòng), S = đã quyết toán
            $pdo->exec("CREATE TABLE IF NOT EXISTS mkt_fin_lines (
                platform VARCHAR(10) NOT NULL, shop_id VARCHAR(40) NOT NULL, state CHAR(1) NOT NULL, line_id VARCHAR(60) NOT NULL, statement_id VARCHAR(40) NOT NULL DEFAULT '',
                type VARCHAR(60) NOT NULL DEFAULT 'ORDER', order_id VARCHAR(40) NOT NULL DEFAULT '', reason VARCHAR(10) NOT NULL DEFAULT '',
                revenue DECIMAL(15,2) NOT NULL DEFAULT 0, fee DECIMAL(15,2) NOT NULL DEFAULT 0, affiliate DECIMAL(15,2) NOT NULL DEFAULT 0, shipping DECIMAL(15,2) NOT NULL DEFAULT 0,
                adjustment DECIMAL(15,2) NOT NULL DEFAULT 0, settlement DECIMAL(15,2) NOT NULL DEFAULT 0,
                order_time INT UNSIGNED NOT NULL DEFAULT 0, delivery_time INT UNSIGNED NOT NULL DEFAULT 0, stime INT UNSIGNED NOT NULL DEFAULT 0,
                eta VARCHAR(60) NOT NULL DEFAULT '', seen_at INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (platform, shop_id, state, line_id, statement_id), KEY idx_state (platform, shop_id, state, stime), KEY idx_stmt (statement_id), KEY idx_order (order_id)$end");
            // Tiền ra / vào ví (TikTok: lệnh rút; Shopee: mọi giao dịch ví, kèm số dư sau giao dịch)
            $pdo->exec("CREATE TABLE IF NOT EXISTS mkt_fin_moves (
                platform VARCHAR(10) NOT NULL, shop_id VARCHAR(40) NOT NULL, id VARCHAR(60) NOT NULL, type VARCHAR(60) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT '',
                amount DECIMAL(15,2) NOT NULL DEFAULT 0, balance DECIMAL(15,2) NULL, order_id VARCHAR(40) NOT NULL DEFAULT '', ctime INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (platform, shop_id, id), KEY idx_time (platform, shop_id, ctime)$end");
            if (!$pdo->query("SHOW COLUMNS FROM mkt_fin_lines LIKE 'refund'")->fetch()) {
                $pdo->exec('ALTER TABLE mkt_fin_lines ADD COLUMN refund DECIMAL(15,2) NULL'); // tiền hàng hoàn sàn ghi trong giao dịch
            }
            if (!$pdo->query("SHOW INDEX FROM mkt_fin_moves WHERE Key_name = 'idx_order'")->fetch()) {
                $pdo->exec('ALTER TABLE mkt_fin_moves ADD KEY idx_order (platform, shop_id, order_id)'); // tìm đơn đã trả tiền chưa
            }
            self::$ready = true;
        }
        return $pdo;
    }

    // ------------------------------------------------------------------ Lưu dữ liệu sàn

    private static function num(mixed $v): float
    {
        return is_numeric($v) ? (float) $v : 0.0;
    }

    /** @param list<array> $rows statements của GET /finance/202309/statements */
    public static function saveStatements(string $shopId, array $rows): void
    {
        $st = self::db()->prepare("INSERT INTO mkt_fin_statements (platform, shop_id, id, stime, ptime, status, revenue, fee, shipping, adjustment, settlement) VALUES ('tiktok', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE stime = VALUES(stime), ptime = VALUES(ptime), status = VALUES(status), revenue = VALUES(revenue), fee = VALUES(fee), shipping = VALUES(shipping), adjustment = VALUES(adjustment), settlement = VALUES(settlement)");
        foreach ($rows as $s) {
            if (empty($s['id'])) {
                continue;
            }
            $st->execute([$shopId, (string) $s['id'], (int) ($s['statement_time'] ?? 0), (int) ($s['payment_time'] ?? 0), (string) ($s['payment_status'] ?? ''), self::num($s['revenue_amount'] ?? 0),
                self::num($s['fee_amount'] ?? 0), self::num($s['shipping_cost_amount'] ?? 0), self::num($s['adjustment_amount'] ?? 0), self::num($s['settlement_amount'] ?? 0)]);
        }
    }

    public static function reasonOf(string $r): string
    {
        return match (true) {
            str_contains($r, 'REFUND') || str_contains($r, 'RETURN') => 'hoan',
            str_contains($r, 'PACKAGE_DELIVERY') => 'giao',
            str_contains($r, 'AWAITING_SETTLEMENT') => 'cho',
            default => 'khac',
        };
    }

    /**
     * Giao dịch từng đơn. $stmt rỗng = danh sách sẽ quyết toán (trường có tiền tố est_).
     * @param int $seen mốc của vòng tải: dòng cũ hơn mốc bị xoá khi vòng tải xong
     */
    public static function saveLines(string $shopId, array $rows, string $stmt, int $seen): void
    {
        $p = $stmt === '' ? 'est_' : '';
        $stime = 0;
        if ($stmt !== '') {
            $q = self::db()->prepare("SELECT stime FROM mkt_fin_statements WHERE platform = 'tiktok' AND shop_id = ? AND id = ?");
            $q->execute([$shopId, $stmt]);
            $stime = (int) $q->fetchColumn();
        }
        $out = [];
        foreach ($rows as $t) {
            $order = (string) ($t['order_id'] ?? $t['adjustment_order_id'] ?? '');
            $id = (string) ($t['id'] ?? $t['adjustment_id'] ?? $order);
            if ($id === '') {
                continue;
            }
            $fees = $t['fee_tax_breakdown']['fee'] ?? [];
            $aff = 0.0;
            foreach (['affiliate_commission_amount', 'affiliate_partner_commission_amount', 'affiliate_ads_commission_amount'] as $k) {
                $aff += self::num($fees[$k] ?? 0);
            }
            $eta = (string) ($t['estimated_settlement'] ?? '');
            $adj = self::num($t[$p . 'adjustment_amount'] ?? 0);
            $sum = $t[$p . 'settlement_amount'] ?? null;
            $out[] = ['tiktok', $shopId, $stmt === '' ? 'U' : 'S', $id, $stmt, mb_substr((string) ($t['type'] ?? 'ORDER'), 0, 60), $order === '0' ? '' : $order,
                $stmt === '' ? self::reasonOf((string) ($t['unsettled_reason'] ?? '')) : '', self::num($t[$p . 'revenue_amount'] ?? 0), self::num($t[$p . 'fee_tax_amount'] ?? 0), $aff,
                self::num($t[$p . 'shipping_cost_amount'] ?? 0), $adj, $sum === null ? $adj : self::num($sum), (int) ($t['order_create_time'] ?? 0), (int) ($t['order_delivery_time'] ?? 0), $stime, mb_substr($eta, 0, 60), $seen, $stmt === '' ? null : TikTokShop::refundOf($t)];
        }
        self::insertLines($out);
    }

    private static function insertLines(array $rows): void
    {
        $cols = ['platform', 'shop_id', 'state', 'line_id', 'statement_id', 'type', 'order_id', 'reason', 'revenue', 'fee', 'affiliate', 'shipping', 'adjustment', 'settlement', 'order_time', 'delivery_time', 'stime', 'eta', 'seen_at', 'refund'];
        foreach (array_chunk($rows, 100) as $chunk) {
            self::db()->prepare('REPLACE INTO mkt_fin_lines (' . implode(', ', $cols) . ') VALUES ' . implode(', ', array_fill(0, count($chunk), '(' . implode(', ', array_fill(0, count($cols), '?')) . ')')))
                ->execute(array_merge(...$chunk));
        }
    }

    /** Đã đọc hết danh sách sẽ quyết toán: bỏ đơn không còn trong danh sách, ghi tổng sàn báo để đối chiếu. */
    public static function closeUnsettled(string $platform, string $shopId, int $seen, ?float $sum = null, ?int $count = null): void
    {
        self::db()->prepare("DELETE FROM mkt_fin_lines WHERE platform = ? AND shop_id = ? AND state = 'U' AND seen_at < ?")->execute([$platform, $shopId, $seen]);
        Settings::set("mkt_unsettled_$platform:$shopId", json_encode(['at' => $seen, 'sum' => $sum, 'count' => $count]));
    }

    /** Đã đọc hết giao dịch của 1 kỳ quyết toán. */
    public static function closeStatement(string $shopId, string $stmt, int $seen): void
    {
        self::db()->prepare("DELETE FROM mkt_fin_lines WHERE platform = 'tiktok' AND shop_id = ? AND state = 'S' AND statement_id = ? AND seen_at < ?")->execute([$shopId, $stmt, $seen]);
        self::db()->prepare("UPDATE mkt_fin_statements SET lines_at = ? WHERE platform = 'tiktok' AND shop_id = ? AND id = ?")->execute([time(), $shopId, $stmt]);
    }

    // ------------------------------------------------------------------ Chạy nền

    private static function state(string $key): array
    {
        $s = json_decode((string) Settings::get('mkt_wallet_sync_' . $key, ''), true);
        return (is_array($s) ? $s : []) + ['at' => 0, 'full' => false, 'error' => ''];
    }

    /** Kỳ quyết toán + lệnh rút (lần đầu tải hết lịch sử sàn cho đọc), rồi chi tiết đơn của các kỳ cũ. */
    public static function auto(int $deadline): array
    {
        $out = [];
        foreach (FlashSale::shops() as $shop) {
            if (time() > $deadline - 20) {
                break;
            }
            $st = self::state($shop['key']);
            try {
                if (time() - $st['at'] >= 540) {
                    if ($shop['platform'] === 'shopee') {
                        if (!self::runShopee($shop['id'], $deadline - 10)) {
                            $out[] = 'Ví ' . $shop['name'] . ': đang tải lịch sử, còn tiếp lần sau';
                        }
                        continue;
                    }
                    self::syncTikTok($shop['id'], $st['full']);
                    Settings::set('mkt_wallet_sync_' . $shop['key'], json_encode(['at' => time(), 'full' => true, 'error' => '']));
                }
                if ($shop['platform'] === 'tiktok' && ($n = self::backfill($shop['id'], $deadline - 15))) {
                    $out[] = 'Ví ' . $shop['name'] . ': thêm chi tiết ' . $n . ' kỳ quyết toán';
                }
            } catch (Throwable $e) {
                Settings::set('mkt_wallet_sync_' . $shop['key'], json_encode(['error' => mb_substr($e->getMessage(), 0, 400)] + $st));
                $out[] = 'Ví ' . $shop['name'] . ' LỖI: ' . mb_substr($e->getMessage(), 0, 160);
            }
        }
        return $out;
    }

    /** Ví 1 shop Shopee, tối đa tới $deadline. @return bool false = lần đầu chưa tải hết lịch sử, lượt sau làm tiếp */
    public static function runShopee(string $shopId, int $deadline): bool
    {
        $key = 'shopee:' . $shopId;
        $st = self::state($key);
        if (time() - $st['at'] < 540) {
            return true;
        }
        $done = self::syncShopee($shopId, $st['full'], $deadline);
        if ($done) {
            Settings::set('mkt_wallet_sync_' . $key, json_encode(['at' => time(), 'full' => true, 'error' => '']));
        }
        return $done;
    }

    /** Đọc mọi trang của 1 API danh sách TikTok, mới nhất trước. */
    private static function pages(array $shop, string $path, array $q, callable $each): void
    {
        $token = '';
        for ($i = 0; $i < 80; $i++) {
            $d = TikTokShop::shopCall($shop, 'GET', $path, $q + ($token !== '' ? ['page_token' => $token] : []));
            $token = (string) ($d['next_page_token'] ?? '');
            if (!$each($d) || $token === '') {
                return;
            }
        }
    }

    private static function syncTikTok(string $shopId, bool $full): void
    {
        $shop = TikTokShop::freshShop($shopId);
        $since = time() - 12 * 86400;
        self::pages($shop, '/finance/202309/statements', ['sort_field' => 'statement_time', 'sort_order' => 'DESC', 'page_size' => 100] + ($full ? ['statement_time_ge' => $since, 'statement_time_lt' => time() + 86400] : []), static function (array $d) use ($shopId): bool {
            self::saveStatements($shopId, $d['statements'] ?? []);
            return (bool) ($d['statements'] ?? []);
        });
        $ins = self::db()->prepare("REPLACE INTO mkt_fin_moves (platform, shop_id, id, type, status, amount, ctime) VALUES ('tiktok', ?, ?, ?, ?, ?, ?)");
        self::pages($shop, '/finance/202309/withdrawals', ['types' => 'WITHDRAW,SETTLE,TRANSFER,REVERSE', 'page_size' => 100] + ($full ? ['create_time_ge' => $since, 'create_time_lt' => time()] : []), static function (array $d) use ($ins, $shopId): bool {
            foreach ($d['withdrawals'] ?? [] as $w) {
                $amt = self::num($w['amount'] ?? 0);
                $ins->execute([$shopId, (string) $w['id'], (string) ($w['type'] ?? ''), (string) ($w['status'] ?? ''), in_array($w['type'] ?? '', ['SETTLE', 'REVERSE'], true) ? $amt : -abs($amt), (int) ($w['create_time'] ?? 0)]);
            }
            return (bool) ($d['withdrawals'] ?? []);
        });
    }

    /** Chi tiết đơn của các kỳ chưa có, kỳ mới trước. */
    private static function backfill(string $shopId, int $deadline): int
    {
        $st = self::db()->prepare("SELECT id FROM mkt_fin_statements WHERE platform = 'tiktok' AND shop_id = ? AND lines_at = 0 AND stime >= ? ORDER BY stime DESC LIMIT 40");
        $st->execute([$shopId, time() - self::DAYS * 86400]);
        $n = 0;
        $shop = null;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            if (time() > $deadline - 25) { // 1 kỳ có thể tới vài chục trang
                break;
            }
            $shop ??= TikTokShop::freshShop($shopId);
            $seen = time();
            self::pages($shop, '/finance/202501/statements/' . rawurlencode((string) $id) . '/statement_transactions', ['sort_field' => 'order_create_time', 'sort_order' => 'ASC', 'page_size' => 100], static function (array $d) use ($shopId, $id, $seen): bool {
                self::saveLines($shopId, $d['transactions'] ?? [], (string) $id, $seen);
                TikTokShop::rollup($shopId, array_column($d['transactions'] ?? [], 'order_id'));
                return (bool) ($d['transactions'] ?? []);
            });
            self::closeStatement($shopId, (string) $id, $seen);
            $n++;
        }
        return $n;
    }

    /** Shopee: giao dịch ví (mỗi lượt gọi 5 ngày, Shopee cho tối đa 15) => số dư, đơn đã trả tiền; đơn chưa trả lấy từ số ước tính đã có. */
    private static function syncShopee(string $shopId, bool $full, int $deadline): bool
    {
        $shop = Shopee::freshShop((int) $shopId);
        $db = self::db();
        $ins = $db->prepare("REPLACE INTO mkt_fin_moves (platform, shop_id, id, type, status, amount, balance, order_id, ctime) VALUES ('shopee', ?, ?, ?, ?, ?, ?, ?, ?)");
        $pull = static function (int $from, int $to) use ($shop, $shopId, $ins): void {
            for ($page = 0; $page < 200; $page++) {
                $r = Shopee::call('/api/v2/payment/get_wallet_transaction_list', ['page_no' => $page, 'page_size' => 100, 'create_time_from' => $from, 'create_time_to' => $to], $shop)['response'] ?? [];
                foreach ($r['transaction_list'] ?? [] as $w) {
                    $id = (string) ($w['transaction_id'] ?? '');
                    $ins->execute([$shopId, $id !== '' && $id !== '0' ? $id : md5(json_encode([$w['create_time'] ?? 0, $w['transaction_type'] ?? '', $w['order_sn'] ?? '', $w['amount'] ?? 0])), (string) ($w['transaction_type'] ?? ''), (string) ($w['status'] ?? ''),
                        self::num($w['amount'] ?? 0), isset($w['current_balance']) ? self::num($w['current_balance']) : null, (string) ($w['order_sn'] ?? ''), (int) ($w['create_time'] ?? 0)]);
                }
                if (empty($r['more'])) {
                    break;
                }
            }
        };
        $now = time();
        $done = true;
        $pull($now - 5 * 86400, $now);
        if (!$full) {
            // Lần đầu: lùi dần 90 ngày, lưu mốc sau mỗi 5 ngày để bị ngắt giữa chừng thì lần sau làm tiếp.
            $backKey = 'mkt_wallet_back_shopee:' . $shopId;
            $to = (int) Settings::get($backKey, '0') ?: $now - 5 * 86400;
            $stop = $now - 90 * 86400;
            while ($to > $stop && time() < $deadline) {
                $from = max($stop, $to - 5 * 86400);
                $pull($from, $to);
                Settings::set($backKey, (string) $from);
                $to = $from;
            }
            $done = $to <= $stop;
        }
        $seen = time();
        $line = static fn (array $r, string $state, string $id, float $sum, array $x): array => ['shopee', $shopId, $state, $id, $x['stmt'] ?? '', 'ORDER', (string) $r['order_sn'], $x['reason'] ?? '', (float) $r['revenue'],
            -(float) $r['fee_tax'] - (float) $r['affiliate'], -(float) $r['affiliate'], -(float) $r['shipping'], $sum - ((float) $r['revenue'] - (float) $r['fee_tax'] - (float) $r['affiliate'] - (float) $r['shipping']), $sum, (int) $r['create_time'], 0, $x['stime'] ?? 0, '', $seen, null];
        $st = $db->prepare("SELECT s.*, o.create_time, o.order_status FROM shopee_settlements s JOIN shopee_orders o ON o.shop_id = s.shop_id AND o.order_sn = s.order_sn
            LEFT JOIN mkt_fin_moves m ON m.platform = 'shopee' AND m.shop_id = s.shop_id AND m.order_id = s.order_sn AND m.type LIKE 'ESCROW%' AND m.amount > 0
            WHERE s.shop_id = ? AND s.status <> 'SETTLED' AND m.id IS NULL AND o.order_status NOT IN ('UNPAID', 'CANCELLED', 'IN_CANCEL')");
        $st->execute([$shopId]);
        self::insertLines(array_map(static fn ($r) => $line($r, 'U', (string) $r['order_sn'], (float) $r['settlement'], ['reason' => ['TO_RETURN' => 'hoan', 'TO_CONFIRM_RECEIVE' => 'cho', 'COMPLETED' => 'cho'][$r['order_status']] ?? 'giao']), $st->fetchAll()));
        self::closeUnsettled('shopee', $shopId, $seen);
        if (!$done) {
            return false; // chưa đủ lịch sử ví: chưa ghi "Đã quyết toán" để không hiện số thiếu
        }
        $st = $db->prepare("SELECT m.id mid, m.amount, m.ctime, m.order_id order_sn, COALESCE(s.revenue, m.amount) revenue, COALESCE(s.fee_tax, 0) fee_tax, COALESCE(s.affiliate, 0) affiliate, COALESCE(s.shipping, 0) shipping, COALESCE(s.order_create_time, 0) create_time
            FROM mkt_fin_moves m LEFT JOIN shopee_settlements s ON s.shop_id = m.shop_id AND s.order_sn = m.order_id WHERE m.platform = 'shopee' AND m.shop_id = ? AND m.type LIKE 'ESCROW%' AND m.order_id <> '' AND m.ctime >= ? AND m.id > ? ORDER BY m.id LIMIT 1000");
        // Từng đợt 1.000 dòng (shop lớn có hàng chục nghìn giao dịch); sau lần đầu chỉ tính lại 40 ngày gần nhất.
        $since = $full ? $now - 40 * 86400 : 0;
        $last = '';
        do {
            $st->execute([$shopId, $since, $last]);
            $rows = $st->fetchAll();
            self::insertLines(array_map(static fn ($r) => $line($r, 'S', (string) $r['mid'], (float) $r['amount'], ['stmt' => date('Y-m-d', (int) $r['ctime']), 'stime' => (int) $r['ctime']]), $rows));
            $last = $rows ? (string) end($rows)['mid'] : '';
        } while (count($rows) === 1000);
        $db->prepare("REPLACE INTO mkt_fin_statements (platform, shop_id, id, stime, ptime, status, revenue, fee, shipping, adjustment, settlement, lines_at)
            SELECT platform, shop_id, statement_id, UNIX_TIMESTAMP(statement_id), MAX(stime), 'SETTLED', SUM(revenue), SUM(fee), SUM(shipping), SUM(adjustment), SUM(settlement), ? FROM mkt_fin_lines
            WHERE platform = 'shopee' AND shop_id = ? AND state = 'S' GROUP BY platform, shop_id, statement_id")->execute([$seen, $shopId]);
        return true;
    }

    // ------------------------------------------------------------------ Số liệu hiển thị

    /** Mốc số dư ví người dùng chép từ Seller Center. @return ?array{at:int,amount:float,by:string} */
    public static function anchor(array $shop): ?array
    {
        $a = json_decode((string) Settings::get('mkt_wallet_anchor_' . $shop['key'], ''), true);
        return is_array($a) && ($a['at'] ?? 0) > 0 ? ['at' => (int) $a['at'], 'amount' => (float) $a['amount'], 'by' => (string) ($a['by'] ?? '')] : null;
    }

    public static function setAnchor(array $shop, float $amount): void
    {
        $was = self::wallet($shop);
        Settings::set('mkt_wallet_anchor_' . $shop['key'], json_encode(['at' => time(), 'amount' => $amount, 'by' => Perm::me()['username'], 'calc' => $was['balance']]));
        Records::log('Cập nhật', 'vi_san', 0, 'Số dư ví ' . $shop['name'] . ': ' . vnd($amount) . ($was['balance'] !== null ? ' (CRM đang tính ' . vnd($was['balance']) . ')' : ''));
    }

    /**
     * Tiền trong ví. TikTok: mốc + tiền quyết toán đã vào ví - rút - GMV Pay sau mốc; Shopee: số dư sau giao dịch ví mới nhất.
     * @return array{balance:?float,anchor:?array,in:float,out:float,ads:float,at:int,error:string}
     */
    public static function wallet(array $shop): array
    {
        $st = self::state($shop['key']);
        $out = ['balance' => null, 'anchor' => null, 'in' => 0.0, 'out' => 0.0, 'ads' => 0.0, 'at' => (int) $st['at'], 'error' => (string) $st['error']];
        $db = self::db();
        if ($shop['platform'] === 'shopee') {
            $q = $db->prepare("SELECT balance FROM mkt_fin_moves WHERE platform = 'shopee' AND shop_id = ? AND balance IS NOT NULL ORDER BY ctime DESC, id DESC LIMIT 1");
            $q->execute([$shop['id']]);
            $v = $q->fetchColumn();
            $out['balance'] = $v === false ? null : (float) $v;
            return $out;
        }
        $a = $out['anchor'] = self::anchor($shop);
        if (!$a) {
            return $out;
        }
        $q = $db->prepare("SELECT COALESCE(SUM(IF(type IN ('SETTLE', 'REVERSE'), amount, 0)), 0) i, COALESCE(SUM(IF(type IN ('SETTLE', 'REVERSE'), 0, amount)), 0) o FROM mkt_fin_moves WHERE platform = 'tiktok' AND shop_id = ? AND ctime > ? AND status NOT IN ('FAILED', 'FAIL')");
        $q->execute([$shop['id'], $a['at']]);
        $m = $q->fetch();
        $q = $db->prepare("SELECT COALESCE(SUM(settlement), 0) FROM mkt_fin_statements WHERE platform = 'tiktok' AND shop_id = ? AND ptime > ? AND " . self::ADS);
        $q->execute([$shop['id'], $a['at']]);
        $out['in'] = (float) $m['i'];
        $out['out'] = (float) $m['o'];
        $out['ads'] = (float) $q->fetchColumn();
        $out['balance'] = $a['amount'] + $out['in'] + $out['out'] + $out['ads'];
        return $out;
    }

    /** Kỳ chỉ có khoản trừ, không có đơn = TikTok trừ tiền quảng cáo thẳng vào ví (GMV Pay). */
    private const ADS = '(revenue = 0 AND fee = 0 AND shipping = 0 AND settlement < 0)';

    /** Sẽ quyết toán theo lý do. $check = tổng sàn báo lúc tải xong danh sách. */
    public static function pending(array $shop): array
    {
        $out = ['sum' => 0.0, 'count' => 0, 'by' => array_fill_keys(array_keys(self::REASONS), ['sum' => 0.0, 'count' => 0]), 'check' => json_decode((string) Settings::get('mkt_unsettled_' . $shop['key'], ''), true) ?: null];
        $q = self::db()->prepare("SELECT reason, SUM(settlement) s, COUNT(*) c FROM mkt_fin_lines WHERE platform = ? AND shop_id = ? AND state = 'U' GROUP BY reason");
        $q->execute([$shop['platform'], $shop['id']]);
        foreach ($q->fetchAll() as $r) {
            $k = isset(self::REASONS[$r['reason']]) ? $r['reason'] : 'khac';
            $out['by'][$k] = ['sum' => $out['by'][$k]['sum'] + (float) $r['s'], 'count' => $out['by'][$k]['count'] + (int) $r['c']];
            $out['sum'] += (float) $r['s'];
            $out['count'] += (int) $r['c'];
        }
        return $out;
    }

    /** Đã quyết toán trong khoảng ngày. ads = trừ quảng cáo vào ví; open = kỳ sàn còn đang tính. */
    public static function settled(array $shop, string $from, string $to): array
    {
        // Khoản trừ quảng cáo tính theo lúc tiền rời ví (ptime): kỳ ghi cuối tháng nhưng trừ sang đầu tháng sau thì thuộc tháng sau, như Seller Center
        $when = 'IF(' . self::ADS . ' AND ptime > 0, ptime, stime)';
        $q = self::db()->prepare('SELECT id, stime, status, revenue, fee, shipping, adjustment, settlement, lines_at, ' . self::ADS . " ads FROM mkt_fin_statements
            WHERE platform = ? AND shop_id = ? AND $when >= ? AND $when < ? AND (settlement <> 0 OR revenue <> 0 OR fee <> 0) ORDER BY stime DESC, id DESC");
        $q->execute([$shop['platform'], $shop['id'], strtotime($from), strtotime($to . ' +1 day')]);
        $out = ['sum' => 0.0, 'revenue' => 0.0, 'fee' => 0.0, 'shipping' => 0.0, 'adjustment' => 0.0, 'ads' => 0.0, 'open' => 0.0, 'missing' => 0, 'rows' => []];
        foreach ($q->fetchAll() as $r) {
            if ($r['ads']) {
                $out['ads'] += (float) $r['settlement'];
            } else {
                $out['sum'] += (float) $r['settlement'];
                foreach (['revenue', 'fee', 'shipping', 'adjustment'] as $k) {
                    $out[$k] += (float) $r[$k];
                }
                $out['open'] += $r['status'] === 'ACCUMULATING' ? (float) $r['settlement'] : 0.0;
                $out['missing'] += (int) $r['lines_at'] === 0 ? 1 : 0;
                $out['rows'][] = $r;
            }
        }
        return $out;
    }

    /**
     * Từng đơn. $f: state U|S, from, to (S), reason (U), stmt (S), q (mã đơn).
     * @return array{rows:list<array>,total:int,sum:float,page:int,pages:int}
     */
    public static function lines(array $shop, array $f, int $page = 1, int $per = self::PER_PAGE): array
    {
        $w = 'l.platform = ? AND l.shop_id = ? AND l.state = ?';
        $a = [$shop['platform'], $shop['id'], $f['state']];
        if ($f['state'] === 'S') {
            $w .= ' AND l.stime >= ? AND l.stime < ?';
            array_push($a, strtotime($f['from']), strtotime($f['to'] . ' +1 day'));
        }
        foreach (['reason' => 'l.reason', 'stmt' => 'l.statement_id'] as $k => $c) {
            if (($f[$k] ?? '') !== '') {
                $w .= " AND $c = ?";
                $a[] = $f[$k];
            }
        }
        if (($f['q'] ?? '') !== '') {
            $w .= ' AND l.order_id LIKE ?';
            $a[] = '%' . addcslashes($f['q'], '%_\\') . '%';
        }
        $db = self::db();
        $q = $db->prepare("SELECT COUNT(*) c, COALESCE(SUM(l.settlement), 0) s FROM mkt_fin_lines l WHERE $w");
        $q->execute($a);
        $t = $q->fetch();
        $pages = max(1, (int) ceil($t['c'] / $per));
        $page = min(max(1, $page), $pages);
        $q = $db->prepare("SELECT l.* FROM mkt_fin_lines l WHERE $w ORDER BY " . ($f['state'] === 'S' ? 'l.stime DESC, ' : '') . 'l.order_time DESC, l.line_id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
        $q->execute($a);
        $rows = $q->fetchAll();
        $ids = array_values(array_unique(array_filter(array_column($rows, 'order_id'))));
        $items = [];
        [$tbl, $id] = $shop['platform'] === 'tiktok' ? ['tiktok_orders', 'order_id'] : ['shopee_orders', 'order_sn'];
        foreach (array_chunk($ids, 500) as $chunk) {
            $q = $db->prepare("SELECT $id id, items_json FROM $tbl WHERE shop_id = ? AND $id IN (" . implode(',', array_fill(0, count($chunk), '?')) . ')');
            $q->execute([$shop['id'], ...$chunk]);
            $items += array_column($q->fetchAll(), 'items_json', 'id');
        }
        foreach ($rows as &$r) {
            $r['items'] = json_decode((string) ($items[$r['order_id']] ?? ''), true) ?: [];
        }
        unset($r);
        return ['rows' => $rows, 'total' => (int) $t['c'], 'sum' => (float) $t['s'], 'page' => $page, 'pages' => $pages];
    }

    /** Tiền ra vào ví gần đây: TikTok gom tiền quyết toán theo kỳ + GMV Pay + lệnh rút; Shopee là giao dịch ví thật. */
    public static function moves(array $shop, int $page = 1, int $per = self::PER_PAGE): array
    {
        $a = [$shop['platform'], $shop['id']];
        $sql = "SELECT id, type, status, amount, balance, order_id, ctime FROM mkt_fin_moves WHERE platform = ? AND shop_id = ? AND type <> 'SETTLE'";
        if ($shop['platform'] === 'tiktok') {
            $sql .= ' UNION ALL SELECT id, IF(' . self::ADS . ", 'GMV_PAY', 'STATEMENT') type, status, settlement amount, NULL balance, '' order_id, IF(" . self::ADS . ', ptime, stime) ctime FROM mkt_fin_statements WHERE platform = ? AND shop_id = ? AND settlement <> 0';
            $a = [...$a, ...$a];
        }
        $q = self::db()->prepare("SELECT COUNT(*) FROM ($sql) m");
        $q->execute($a);
        $n = (int) $q->fetchColumn();
        $pages = max(1, (int) ceil($n / $per));
        $page = min(max(1, $page), $pages);
        $q = self::db()->prepare("SELECT * FROM ($sql) m ORDER BY ctime DESC, id DESC LIMIT $per OFFSET " . (($page - 1) * $per));
        $q->execute($a);
        return ['rows' => $q->fetchAll(), 'total' => $n, 'page' => $page, 'pages' => $pages];
    }

    public static function moveLabel(string $type): string
    {
        return ['STATEMENT' => 'Quyết toán đơn hàng', 'GMV_PAY' => 'Trừ tiền quảng cáo (GMV Pay)', 'WITHDRAW' => 'Rút về ngân hàng', 'TRANSFER' => 'Chuyển tiền', 'REVERSE' => 'Hoàn lại lệnh rút',
            'ESCROW_VERIFIED_ADD' => 'Quyết toán đơn hàng', 'ESCROW_VERIFIED_MINUS' => 'Trừ tiền đơn hàng', 'WITHDRAWAL_CREATED' => 'Rút về ngân hàng', 'WITHDRAWAL_COMPLETED' => 'Rút tiền xong', 'WITHDRAWAL_CANCELLED' => 'Huỷ lệnh rút',
            'PAID_ADS_CHARGE' => 'Trừ tiền quảng cáo', 'PAID_ADS_REFUND' => 'Hoàn tiền quảng cáo', 'ADJUSTMENT_ADD' => 'Điều chỉnh cộng', 'ADJUSTMENT_MINUS' => 'Điều chỉnh trừ'][$type] ?? ucfirst(strtolower(str_replace('_', ' ', $type)));
    }

    /** Khi nào có tiền, đọc từ trường estimated_settlement (mốc giờ hoặc "Delivered + 1 days"). */
    public static function eta(array $line): string
    {
        $v = (string) $line['eta'];
        if (ctype_digit($v) && (int) $v > 0) {
            return 'dự kiến ' . date('d/m/Y', (int) $v);
        }
        return preg_match('/(\d+)\s*day/i', $v, $m) ? 'dự kiến ' . $m[1] . ' ngày sau khi giao' : 'sàn chưa báo ngày trả';
    }

    /** Dữ liệu cho khung trên trang Tài chính ($csv: cùng bộ lọc, trang to để xuất file). */
    public static function page(array $get, bool $csv = false): array
    {
        $g = static fn (string $k): string => is_string($get[$k] ?? null) ? trim($get[$k]) : '';
        $day = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        $today = date('Y-m-d');
        $first = strtotime('first day of last month');
        $presets = ['Tháng này' => [date('Y-m-01'), $today], '7 ngày' => [date('Y-m-d', strtotime('-6 day')), $today], '30 ngày' => [date('Y-m-d', strtotime('-29 day')), $today], 'Tháng trước' => [date('Y-m-01', $first), date('Y-m-t', $first)]];
        $to = $day($g('den')) && $g('den') <= $today ? $g('den') : $today;
        $from = $day($g('tu')) && $g('tu') <= $to ? $g('tu') : min(date('Y-m-01'), $to);
        $from = max($from, date('Y-m-d', strtotime("$to -366 day")));
        $tab = in_array($g('xem'), ['vi', 'se', 'da'], true) ? $g('xem') : 'se';
        $out = ['san' => $g('san') === 'shopee' ? 'shopee' : 'tiktok', 'tab' => $tab, 'from' => $from, 'to' => $to, 'presets' => $presets, 'shops' => [], 'shop' => null, 'error' => '',
            'f' => ['state' => $tab === 'da' ? 'S' : 'U', 'from' => $from, 'to' => $to, 'q' => mb_substr($g('don'), 0, 40)]];
        if ($tab === 'se' && isset(self::REASONS[$g('ly')])) {
            $out['f']['reason'] = $g('ly');
        }
        if ($tab === 'da' && preg_match('/^[\w-]{1,40}$/', $g('ky'))) {
            $out['f']['stmt'] = $g('ky');
        }
        try {
            $out['shops'] = array_values(array_filter(FlashSale::shops(), static fn (array $s) => $s['platform'] === $out['san']));
            $shop = $out['shop'] = array_column($out['shops'], null, 'id')[$g('shop')] ?? ($out['shops'][0] ?? null);
            if ($shop) {
                $out['wallet'] = self::wallet($shop);
                $out['pending'] = self::pending($shop);
                $out['settled'] = self::settled($shop, $from, $to);
                $out['list'] = $tab === 'vi' ? self::moves($shop, (int) $g('tr')) : self::lines($shop, $out['f'], $csv ? 1 : (int) $g('tr'), $csv ? 2000 : self::PER_PAGE);
            }
        } catch (Throwable $e) {
            error_log('tien-san: ' . $e->getMessage());
            $out['error'] = 'Chưa đọc được tiền trên sàn: ' . $e->getMessage();
        }
        return $out;
    }
}

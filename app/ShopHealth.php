<?php
declare(strict_types=1);

/**
 * Tình trạng tài khoản các shop Shopee (?p=tinh-trang-shop), như trang Tình trạng tài khoản của Kênh Người Bán.
 * Lấy từ Shopee Account Health API: hiệu quả hoạt động, điểm phạt trong quý, hình phạt đang áp dụng, đơn giao trễ, sản phẩm cần sửa.
 * Phần nào sàn không trả về thì để trống và báo rõ, không tự suy ra số.
 */
final class ShopHealth
{
    public const SELLER_URL = 'https://banhang.shopee.vn/';
    public const RATING = [1 => ['Kém', 'bad'], 2 => ['Cần cải thiện', 'warn'], 3 => ['Tốt', 'ok'], 4 => ['Xuất sắc', 'ok']];
    public const GROUPS = [1 => 'Thực hiện đơn hàng', 2 => 'Vi phạm đăng bán', 3 => 'Chăm sóc khách hàng'];
    /** Tên phần dữ liệu để báo khi sàn không trả về. */
    public const PARTS = ['points' => 'điểm phạt', 'punish' => 'hình phạt đang áp dụng', 'late' => 'đơn giao trễ', 'issues' => 'sản phẩm cần sửa'];
    private const METRICS = [
        -1 => 'Tin nhắn chưa trả lời', 1 => 'Tỷ lệ giao hàng trễ', 3 => 'Tỷ lệ đơn hàng không thành công', 4 => 'Thời gian chuẩn bị hàng', 11 => 'Tỷ lệ phản hồi chat',
        12 => 'Tỷ lệ sản phẩm đặt trước', 15 => 'Số ngày vi phạm hàng đặt trước', 21 => 'Thời gian phản hồi', 22 => 'Đánh giá shop', 23 => 'Số tin nhắn chưa trả lời',
        25 => 'Tỷ lệ bàn giao nhanh', 27 => 'Tỷ lệ lấy hàng không đúng giờ', 28 => 'Vi phạm tỷ lệ lấy hàng không đúng giờ', 29 => 'Thời gian phản hồi trung bình',
        42 => 'Tỷ lệ huỷ đơn', 43 => 'Tỷ lệ trả hàng / hoàn tiền', 52 => 'Vi phạm đăng bán nghiêm trọng', 53 => 'Vi phạm đăng bán khác', 54 => 'Sản phẩm bị cấm',
        55 => 'Hàng giả / vi phạm sở hữu trí tuệ', 56 => 'Sản phẩm spam', 85 => 'Tỷ lệ giao hàng trễ (giao ngày hôm sau)', 88 => 'Tỷ lệ đơn không thành công (giao ngày hôm sau)',
        91 => 'Tỷ lệ huỷ đơn (giao ngày hôm sau)', 92 => 'Tỷ lệ trả hàng / hoàn tiền (giao ngày hôm sau)', 95 => 'Mức độ hài lòng của khách', 96 => 'Tỷ lệ sản phẩm giao trong ngày',
        97 => 'Tỷ lệ sản phẩm giao ngày hôm sau', 2001 => 'Tỷ lệ bàn giao nhanh (Shopee vận chuyển)', 2002 => 'Tỷ lệ bàn giao nhanh (kho Shopee)', 2003 => 'Tỷ lệ bàn giao nhanh (bên thứ ba)',
        2011 => 'Sản phẩm chất lượng kém', 2030 => 'Tỷ lệ sản phẩm giao hoả tốc', 2031 => 'Tỷ lệ bật miễn phí ship hoả tốc', 2032 => 'Giao hàng thứ Bảy', 2033 => 'Thời gian chuẩn bị hàng (shop ưu tiên)',
    ];
    private const VIOLATIONS = [
        5 => 'Tỷ lệ giao hàng trễ cao', 6 => 'Tỷ lệ đơn không thành công cao', 7 => 'Nhiều đơn không thành công', 8 => 'Nhiều đơn giao trễ', 9 => 'Sản phẩm bị cấm', 10 => 'Hàng giả / vi phạm sở hữu trí tuệ',
        11 => 'Sản phẩm spam', 12 => 'Sao chép hình ảnh', 13 => 'Đăng lại sản phẩm đã bị xoá', 14 => 'Khách mua phải hàng giả từ Mall', 15 => 'Shopee phát hiện hàng giả', 16 => 'Tỷ lệ hàng đặt trước cao',
        17 => 'Gian lận đã xác nhận', 18 => 'Gian lận mã giảm giá', 19 => 'Địa chỉ trả hàng giả', 20 => 'Gian lận vận chuyển', 21 => 'Nhiều tin nhắn không trả lời', 22 => 'Trả lời chat thô lỗ',
        23 => 'Yêu cầu khách huỷ đơn', 24 => 'Trả lời đánh giá thô lỗ', 25 => 'Vi phạm chính sách trả hàng / hoàn tiền', 3026 => 'Dùng sai thương hiệu Shopee', 3028 => 'Tên shop vi phạm',
        3030 => 'Giao dịch ngoài Shopee', 3032 => 'Gửi kiện rỗng / thiếu hàng', 3034 => 'Vi phạm nặng trên Shopee Feed', 3036 => 'Vi phạm nặng trên Shopee Live', 3048 => 'Spam chat',
        3052 => 'Lộ thông tin khách khi trả lời đánh giá', 3054 => 'Tạo đơn ảo', 3056 => 'Hình ảnh khiêu dâm', 3058 => 'Sai ngành hàng', 3060 => 'Tỷ lệ đơn không thành công rất cao',
        3068 => 'Tỷ lệ đơn không thành công cao (giao ngày hôm sau)', 3070 => 'Tỷ lệ giao trễ cao (giao ngày hôm sau)', 3072 => 'Vi phạm tỷ lệ lấy hàng không đúng giờ', 3074 => 'Rủ khách giao dịch ngoài Shopee qua chat',
        3090 => 'Sản phẩm bị cấm (cực nặng)', 3091 => 'Sản phẩm bị cấm (nặng)', 3092 => 'Sản phẩm bị cấm (vừa)', 3093 => 'Sản phẩm bị cấm (nhẹ)', 3094 => 'Hàng giả (cực nặng)', 3095 => 'Hàng giả (nặng)',
        3096 => 'Hàng giả (vừa)', 3097 => 'Hàng giả (nhẹ)', 3098 => 'Spam sản phẩm (cực nặng)', 3099 => 'Spam sản phẩm (nặng)', 3100 => 'Spam sản phẩm (vừa)', 3101 => 'Spam sản phẩm (nhẹ)',
        3145 => 'Tỷ lệ trả hàng / hoàn tiền cao', 4130 => 'Chất lượng sản phẩm kém',
    ];
    private const PUNISHMENTS = [
        103 => 'Sản phẩm không hiện khi xem theo ngành hàng', 104 => 'Sản phẩm không hiện trong tìm kiếm', 105 => 'Không đăng được sản phẩm mới', 106 => 'Không sửa được sản phẩm', 107 => 'Không được tham gia chương trình khuyến mãi',
        108 => 'Không được trợ phí vận chuyển', 109 => 'Tài khoản bị khoá', 600 => 'Sản phẩm không hiện trong tìm kiếm', 601 => 'Sản phẩm bị ẩn khỏi mục gợi ý', 602 => 'Sản phẩm không hiện khi xem theo ngành hàng',
        1109 => 'Bị giảm số sản phẩm được đăng', 1110 => 'Bị giảm số sản phẩm được đăng', 1111 => 'Bị giảm số sản phẩm được đăng', 1112 => 'Bị giảm số sản phẩm được đăng', 2008 => 'Bị giới hạn số đơn mỗi ngày',
    ];
    private const ISSUES = [1 => 'Sản phẩm bị cấm', 2 => 'Hàng giả / nhái', 3 => 'Spam', 4 => 'Hình ảnh không phù hợp', 5 => 'Thiếu thông tin', 6 => 'Cần cải thiện theo chuẩn Mall', 7 => 'Cần cải thiện nội dung'];
    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Shopee::db();
        if (!self::$ready) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS shopee_health (
                shop_id BIGINT UNSIGNED PRIMARY KEY,
                data MEDIUMTEXT NULL,
                synced_at INT UNSIGNED NOT NULL DEFAULT 0,
                tried_at INT UNSIGNED NOT NULL DEFAULT 0,
                last_error TEXT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::$ready = true;
        }
        return $pdo;
    }

    /** Mọi shop Shopee đã kết nối kèm lần tải gần nhất. @return list<array<string,mixed>> */
    public static function all(): array
    {
        if (!Shopee::configured()) {
            return [];
        }
        $out = [];
        foreach (self::db()->query('SELECT s.shop_id, s.shop_name, h.data, h.synced_at, h.tried_at, h.last_error FROM shopee_shops s LEFT JOIN shopee_health h ON h.shop_id = s.shop_id ORDER BY s.connected_at, s.shop_id')->fetchAll() as $r) {
            $data = json_decode((string) $r['data'], true);
            $out[] = ['id' => (string) $r['shop_id'], 'name' => (string) ($r['shop_name'] ?: $r['shop_id']), 'at' => (int) $r['synced_at'], 'tried' => (int) $r['tried_at'],
                'error' => (string) $r['last_error'], 'data' => is_array($data) ? $data : null];
        }
        return $out;
    }

    /** Lịch chạy nền: mỗi shop 3 giờ / lần. */
    public static function auto(int $deadline): array
    {
        $out = [];
        foreach (self::all() as $s) {
            if (time() > $deadline - 20 || time() - $s['tried'] < 10800) {
                continue;
            }
            try {
                self::sync((int) $s['id']);
                $out[] = 'Tình trạng shop ' . $s['name'] . ': đã cập nhật';
            } catch (Throwable $e) {
                $out[] = 'Tình trạng shop ' . $s['name'] . ' LỖI: ' . mb_substr($e->getMessage(), 0, 160);
            }
        }
        return $out;
    }

    /** Tải tình trạng 1 shop. Lỗi phần chính thì giữ số cũ và ghi lỗi. */
    public static function sync(int $shopId): void
    {
        $db = self::db();
        try {
            $row = Shopee::freshShop($shopId);
            $perf = Shopee::call('/api/v2/account_health/get_shop_performance', [], $row)['response'] ?? [];
            if (!is_array($perf['metric_list'] ?? null)) {
                throw new ShopeeError('Shopee không trả về chỉ số hoạt động của shop.');
            }
            $data = ['rating' => (int) ($perf['overall_performance']['rating'] ?? 0), 'metrics' => $perf['metric_list'], 'missing' => []];
            foreach (['points' => ['get_penalty_point_history', 'penalty_point_list', []], 'punish' => ['get_punishment_history', 'punishment_list', ['punishment_status' => 1]],
                'late' => ['get_late_orders', 'late_order_list', []], 'issues' => ['get_listings_with_issues', 'listing_list', []]] as $k => [$api, $list, $q]) {
                try {
                    $data[$k] = self::pages($row, $api, $list, $q);
                } catch (Throwable $e) {
                    $data[$k] = null;
                    $data['missing'][$k] = mb_substr($e->getMessage(), 0, 300);
                }
            }
        } catch (Throwable $e) {
            $db->prepare('INSERT INTO shopee_health (shop_id, tried_at, last_error) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE tried_at = VALUES(tried_at), last_error = VALUES(last_error)')
                ->execute([$shopId, time(), mb_substr($e->getMessage(), 0, 400)]);
            throw $e;
        }
        $db->prepare('REPLACE INTO shopee_health (shop_id, data, synced_at, tried_at, last_error) VALUES (?, ?, ?, ?, NULL)')->execute([$shopId, json_encode($data, JSON_UNESCAPED_UNICODE), time(), time()]);
    }

    /** @return array{total:int,rows:list<array<string,mixed>>} tối đa 500 dòng, total là số sàn báo */
    private static function pages(array $shop, string $api, string $list, array $q): array
    {
        $rows = [];
        $total = 0;
        for ($p = 1; $p <= 5; $p++) {
            $r = Shopee::call('/api/v2/account_health/' . $api, $q + ['page_no' => $p, 'page_size' => 100], $shop)['response'] ?? [];
            $got = $r[$list] ?? [];
            $rows = array_merge($rows, $got);
            $total = max((int) ($r['total_count'] ?? 0), count($rows));
            if (!$got || count($rows) >= $total) {
                break;
            }
        }
        return ['total' => $total, 'rows' => $rows];
    }

    // ------------------------------------------------------------------ Đọc số

    /** Tổng điểm phạt còn tính trong quý (sau khiếu nại); null = sàn chưa trả về. */
    public static function points(?array $data): ?int
    {
        return isset($data['points']) ? (int) array_sum(array_map(static fn (array $r) => (int) ($r['latest_point_num'] ?? $r['original_point_num'] ?? 0), $data['points']['rows'])) : null;
    }

    /** Số chỉ tiêu chưa đạt. */
    public static function failed(array $data): int
    {
        return count(array_filter($data['metrics'], static fn (array $m) => self::pass($m) === false));
    }

    /** Chỉ tiêu đạt hay chưa; null = sàn không đặt chỉ tiêu hoặc chưa có số. */
    public static function pass(array $m): ?bool
    {
        $v = $m['current_period'] ?? null;
        $t = $m['target']['value'] ?? null;
        if (!is_numeric($v) || !is_numeric($t)) {
            return null;
        }
        return match ($m['target']['comparator'] ?? '') {
            '<' => $v < $t, '<=' => $v <= $t, '>' => $v > $t, '>=' => $v >= $t, '=' => (float) $v === (float) $t, default => null,
        };
    }

    public static function value(mixed $v, int $unit): string
    {
        if (!is_numeric($v)) {
            return '—';
        }
        $n = rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
        return $n . match ($unit) { 2 => '%', 3 => ' giây', 4 => ' ngày', 5 => ' giờ', default => '' };
    }

    public static function target(array $m): string
    {
        $t = $m['target'] ?? [];
        return is_numeric($t['value'] ?? null) ? trim(strtr((string) ($t['comparator'] ?? ''), ['<=' => '≤', '>=' => '≥']) . ' ' . self::value($t['value'], (int) ($m['unit'] ?? 1))) : '—';
    }

    public static function metricName(array $m): string
    {
        return self::METRICS[(int) ($m['metric_id'] ?? 0)] ?? ((string) ($m['metric_name'] ?? '') ?: 'Chỉ số ' . ($m['metric_id'] ?? ''));
    }

    public static function violation(array $r): string
    {
        return self::VIOLATIONS[(int) ($r['violation_type'] ?? 0)] ?? 'Vi phạm khác (mã ' . (int) ($r['violation_type'] ?? 0) . ')';
    }

    public static function punishment(array $r): string
    {
        return self::PUNISHMENTS[(int) ($r['punishment_type'] ?? 0)] ?? 'Hình phạt khác (mã ' . (int) ($r['punishment_type'] ?? 0) . ')';
    }

    public static function issue(array $r): string
    {
        return self::ISSUES[(int) ($r['reason'] ?? 0)] ?? 'Lý do khác (mã ' . (int) ($r['reason'] ?? 0) . ')';
    }

    /** Tên sản phẩm theo item_id để danh sách dễ đọc. @return array<string,string> */
    public static function titles(int $shopId): array
    {
        $st = Shopee::db()->prepare('SELECT item_id, MAX(title) FROM shopee_products WHERE shop_id = ? GROUP BY item_id');
        $st->execute([$shopId]);
        return $st->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}

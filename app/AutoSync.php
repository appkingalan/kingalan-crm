<?php
declare(strict_types=1);

/**
 * Tự cập nhật TikTok Shop + Shopee (đơn, SKU, tiền về ví) và quảng cáo (GMV Max, Shopee Ads), không cần bấm "Đồng bộ".
 * - Cron bin/tiktok-sync.php (deploy tự cài crontab mỗi 10 phút) và
 * - dự phòng: ai đang mở CRM mà dữ liệu cũ hơn 10 phút thì chạy nền sau khi đã trả trang.
 * Khoá MySQL GET_LOCK để cron và web không chạy chồng nhau.
 */
final class AutoSync
{
    public const EVERY = 600;

    /** @param int $every số liệu cũ hơn chừng này giây mới chạy */
    public static function due(int $every = self::EVERY): bool
    {
        try {
            return (TikTokShop::configured() || TikTokAds::configured() || Shopee::configured() || Facebook::configured())
                && time() - (int) Settings::get('tt_auto_at', '0') >= $every;
        } catch (Throwable) {
            return false;
        }
    }

    /** Chạy nền sau khi trình duyệt đã nhận trang (cần PHP-FPM; máy chủ thử nghiệm php -S thì bỏ qua). */
    public static function afterResponse(): void
    {
        if (!function_exists('fastcgi_finish_request') || !self::due(2 * self::EVERY + 300)) { // cron 10 phút đang chạy đều thì không chen vào
            return;
        }
        register_shutdown_function(static function (): void {
            WebPush::finish(); // thông báo vừa tạo phải tới nhân viên ngay, không chờ đồng bộ xong
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close(); // đồng bộ mất vài phút: giữ khoá phiên thì mọi trang khác của người này phải chờ
            }
            @fastcgi_finish_request();
            RevLock::$system = true;
            ignore_user_abort(true);
            @set_time_limit(300);
            try {
                self::run(240);
            } catch (Throwable $e) {
                error_log('AutoSync: ' . $e->getMessage());
            }
        });
    }

    /** @return string[] dòng kết quả (rỗng nếu đang có tiến trình khác chạy). */
    public static function run(int $budget = 240, bool $force = false): array
    {
        $pdo = Users::pdo();
        if (!$pdo || (!$force && !self::due())) {
            return [];
        }
        if ((int) $pdo->query("SELECT GET_LOCK('ka_tiktok_sync', 0)")->fetchColumn() !== 1) {
            return [];
        }
        $out = [];
        try {
            Settings::set('tt_auto_at', (string) time());
            $deadline = time() + $budget;
            if (TikTokShop::configured()) {
                foreach (TikTokShop::shops() as $shop) {
                    try {
                        $r = TikTokShop::sync((string) $shop['shop_id'], max(20, min(600, $deadline - time() - 60)));
                        $out[] = 'Shop ' . $shop['shop_name'] . ': ' . $r['orders'] . ' đơn, ' . $r['products'] . ' SKU, ' . $r['finance'] . ' dòng tiền về ví, ' . ($r['affiliate'] ?? 0) . ' dòng affiliate' . ($r['done'] ? '' : ' (còn tiếp lần sau)');
                    } catch (Throwable $e) {
                        $out[] = 'Shop ' . $shop['shop_id'] . ' LỖI: ' . $e->getMessage();
                    }
                }
            }
            if (TikTokShop::configured()) {
                try {
                    foreach (TikTokShop::shops() as $shop) { // tự đối chiếu số đơn với TikTok, thiếu thì tải lại
                        if (time() < $deadline - 30) {
                            $c = TikTokShop::selfCheck(TikTokShop::freshShop((string) $shop['shop_id']), $deadline - 20);
                            $out[] = 'Đối chiếu ' . $shop['shop_name'] . ': ' . ($c['bad'] ?? [] ? 'lệch ' . implode(', ', $c['bad']) : 'khớp');
                        }
                    }
                    TikTokShop::rebuildSkuStats(); // số bán 30 ngày từng SKU cho Sản phẩm / SKU
                    if (time() < $deadline - 30 && ($lv = TikTokLive::sync())) { // số liệu phiên LIVE (Studio Live KA), 2 giờ / lần
                        $out[] = $lv;
                    }
                    ProductImages::apply(); // ảnh mới lấy từ TikTok => gán cho sản phẩm
                } catch (Throwable $e) {
                    $out[] = 'Thống kê SKU LỖI: ' . $e->getMessage();
                }
            }
            if (Settings::get('cost_rules_v', '') !== '3') {
                try {
                    // Bảng giá vốn nhiều loại (12/12): điền 1 lần cho SKU đang trống, giá nhập tay giữ nguyên.
                    $r = CostRules::apply();
                    Settings::set('cost_rules_v', '3');
                    $out[] = 'Giá vốn tự tính: điền ' . $r['updated'] . ' SKU';
                } catch (Throwable $e) {
                    $out[] = 'Giá vốn LỖI: ' . $e->getMessage();
                }
            }
            if (TikTokAds::configured()) {
                foreach (TikTokAds::accounts() as $acc) {
                    if (time() > $deadline - 20) {
                        break;
                    }
                    $stores = json_decode((string) ($acc['stores_json'] ?? ''), true);
                    if ((int) $acc['synced_at'] && !$stores) {
                        continue; // tài khoản không chạy GMV Max: chỉ thử lại khi bấm đồng bộ tay
                    }
                    try {
                        $r = TikTokAds::sync((string) $acc['advertiser_id'], 3);
                        $out[] = 'QC ' . $acc['advertiser_name'] . ': ' . $r['campaigns'] . ' chiến dịch, ' . $r['hours'] . ' dòng theo giờ';
                    } catch (Throwable $e) {
                        $out[] = 'QC ' . $acc['advertiser_id'] . ' LỖI: ' . $e->getMessage();
                    }
                }
                self::cover(date('Y-m-d', strtotime('-2 day')));
                // Số video của chiến dịch (cho bảng danh sách): ít chiến dịch mỗi lượt, có giới hạn thời gian
                foreach (TikTokAds::accounts() as $acc) {
                    if (time() < $deadline - 40 && json_decode((string) ($acc['stores_json'] ?? ''), true)) {
                        // Trang chi tiết các chiến dịch đang chạy hôm nay: lấy sẵn để mở là có số ngay
                        TikTokAds::prewarm((string) $acc['advertiser_id'], min(90, $deadline - time() - 40));
                    }
                    if (time() < $deadline - 40 && json_decode((string) ($acc['stores_json'] ?? ''), true)) {
                        TikTokAds::refreshVideoCounts((string) $acc['advertiser_id'], 4, min(25, $deadline - time() - 30));
                    }
                }
            }
            try {
                $out = array_merge($out, MarketProducts::auto($deadline)); // hiển thị, lượt bấm từng sản phẩm: vài lần gọi, chạy trước Shopee vì tải đơn / ví Shopee hay dùng hết giờ
            } catch (Throwable $e) {
                $out[] = 'Hiệu suất sản phẩm LỖI: ' . $e->getMessage();
            }
            if (TikTokAds::configured() && time() < $deadline - 40) {
                try {
                    $out = array_merge($out, GmvPlan::auto($deadline)); // mục tiêu ROI hôm nay, video nên nhân / loại
                } catch (Throwable $e) {
                    $out[] = 'Kế hoạch GMV Max LỖI: ' . $e->getMessage();
                }
            }
            if (Shopee::configured()) {
                $out = array_merge($out, self::runShopee($deadline));
            }
            try {
                $out = array_merge($out, ProfitRadar::auto($deadline)); // lý do huỷ đơn cho trang Lợi nhuận
            } catch (Throwable $e) {
                $out[] = 'Lý do huỷ LỖI: ' . $e->getMessage();
            }
            try {
                $out = array_merge($out, ShipPrint::auto($deadline)); // đơn chờ giao cho trang In đơn sàn
            } catch (Throwable $e) {
                $out[] = 'Đơn chờ in LỖI: ' . $e->getMessage();
            }
            try {
                $out = array_merge($out, FlashSale::auto($deadline));
            } catch (Throwable $e) {
                $out[] = 'Flash sale LỖI: ' . $e->getMessage();
            }
            try {
                $out = array_merge($out, MarketAnalytics::auto($deadline)); // GMV theo LIVE / Video / Thẻ sản phẩm
            } catch (Throwable $e) {
                $out[] = 'Phân tích shop LỖI: ' . $e->getMessage();
            }
            try {
                $out = array_merge($out, ShopHealth::auto($deadline)); // điểm phạt, chỉ tiêu hoạt động từng shop Shopee
            } catch (Throwable $e) {
                $out[] = 'Tình trạng shop LỖI: ' . $e->getMessage();
            }
            try {
                $out = array_merge($out, MarketWallet::auto($deadline - 45)); // ví, kỳ quyết toán, chi tiết đơn đã quyết toán (chừa giờ cho tin nhắn khách)
            } catch (Throwable $e) {
                $out[] = 'Ví sàn LỖI: ' . $e->getMessage();
            }
            try {
                $out = array_merge($out, AffChannels::auto(min($deadline - 30, time() + 90))); // kênh aff của công ty: số kênh, video mới (chừa giờ cho tin nhắn khách)
            } catch (Throwable $e) {
                $out[] = 'Kênh aff LỖI: ' . $e->getMessage();
            }
            // Tin nhắn khách hàng (TikTok Shop, Shopee, Facebook) cho mục Chăm sóc khách hàng
            if (time() < $deadline - 15) {
                try {
                    $out = array_merge($out, CsInbox::syncAll($deadline));
                } catch (Throwable $e) {
                    $out[] = 'Tin nhắn khách hàng LỖI: ' . $e->getMessage();
                }
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('ka_tiktok_sync')");
        }
        return $out;
    }

    /** Shopee: đơn + SKU + tiền về ví từng shop, rồi quảng cáo 3 ngày gần nhất (theo ngày + theo giờ). */
    private static function runShopee(int $deadline): array
    {
        $out = [];
        foreach (Shopee::shops() as $shop) {
            if (time() > $deadline - 20) {
                break;
            }
            $id = (int) $shop['shop_id'];
            try {
                $r = Shopee::sync($id, max(20, min(600, $deadline - time() - 40)));
                $out[] = 'Shopee ' . $shop['shop_name'] . ': ' . $r['orders'] . ' đơn, ' . $r['products'] . ' SKU, ' . $r['finance'] . ' dòng tiền về ví' . ($r['done'] ? '' : ' (còn tiếp lần sau)');
            } catch (Throwable $e) {
                $out[] = 'Shopee ' . $id . ' LỖI: ' . $e->getMessage();
                continue;
            }
            try { // ví chạy ngay sau đơn: để cuối lượt thì hay hết giờ
                if (!MarketWallet::runShopee((string) $id, min($deadline - 60, time() + 150))) {
                    $out[] = 'Ví Shopee ' . $shop['shop_name'] . ': đang tải lịch sử, còn tiếp lần sau';
                }
            } catch (Throwable $e) {
                $out[] = 'Ví Shopee ' . $id . ' LỖI: ' . mb_substr($e->getMessage(), 0, 160);
            }
            try {
                if (time() < $deadline - 60) {
                    $fresh = Shopee::freshShop($id);
                    $c = Shopee::selfCheck($fresh, min($deadline - 40, time() + 60)); // thiếu đơn nào thì tải bù
                    $out[] = 'Đối chiếu Shopee ' . $shop['shop_name'] . ': ' . (($c['bad'] ?? []) ? 'lệch ' . implode(', ', $c['bad']) : 'khớp');
                    if ($old = Shopee::backfillOrders($fresh, min($deadline - 40, time() + 90))) {
                        $out[] = 'Shopee đơn cũ: thêm ' . $old;
                    }
                }
            } catch (Throwable $e) {
                $out[] = 'Đối chiếu Shopee ' . $id . ' LỖI: ' . $e->getMessage();
            }
            if (time() > $deadline - 15) {
                continue;
            }
            try {
                $r = ShopeeAds::sync($id, 3);
                $out[] = 'QC Shopee ' . $shop['shop_name'] . ': ' . $r['campaigns'] . ' chiến dịch, ' . $r['hours'] . ' dòng theo giờ';
                self::cover(date('Y-m-d', strtotime('-2 day')), 'sp_ads_cover');
            } catch (Throwable $e) {
                $out[] = 'QC Shopee ' . $id . ' LỖI: ' . $e->getMessage();
            }
            if (time() < $deadline - 40) {
                try {
                    $n = ShopeeAffiliate::sync(Shopee::freshShop($id), min($deadline - 30, time() + 90));
                    if ($n !== null) {
                        $out[] = 'Tiếp thị liên kết Shopee ' . $shop['shop_name'] . ': ' . $n . ' dòng';
                    }
                } catch (Throwable $e) {
                    $out[] = 'Tiếp thị liên kết Shopee ' . $id . ' LỖI: ' . $e->getMessage();
                }
            }
        }
        try {
            TikTokShop::rebuildSkuStats('shopee'); // số bán 30 ngày từng SKU cho Sản phẩm / SKU, Kho
        } catch (Throwable $e) {
            $out[] = 'Thống kê SKU Shopee LỖI: ' . $e->getMessage();
        }
        return $out;
    }

    /**
     * Shopee: chọn khoảng ngày chưa có số liệu quảng cáo (trong 90 ngày) => tải theo ngày từ Shopee rồi lưu DB.
     */
    public static function ensureShopeeAds(string $from): int
    {
        if (!Shopee::configured() || !($pdo = Users::pdo())) {
            return 0;
        }
        $want = max($from, date('Y-m-d', strtotime('-90 day')));
        $cover = self::cover(null, 'sp_ads_cover');
        if ($cover !== '' && $want >= $cover) {
            return 0;
        }
        $days = max(3, (int) floor((strtotime('today') - strtotime($want)) / 86400) + 1);
        if ((int) $pdo->query("SELECT GET_LOCK('ka_tiktok_sync', 3)")->fetchColumn() !== 1) {
            return 0;
        }
        @set_time_limit(300);
        $ok = false;
        try {
            foreach (Shopee::shops() as $shop) {
                try {
                    ShopeeAds::sync((int) $shop['shop_id'], $days, $cover === '');
                    $ok = true;
                } catch (Throwable $e) {
                    error_log('AutoSync Shopee ads: ' . $e->getMessage());
                }
            }
            if ($ok) {
                self::cover($want, 'sp_ads_cover');
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('ka_tiktok_sync')");
        }
        return $ok ? $days : 0;
    }

    /** Ngày sớm nhất đã có đủ số liệu quảng cáo (TikTok giữ số theo giờ tối đa ~30 ngày). */
    private static function cover(?string $day = null, string $key = 'tt_ads_cover'): string
    {
        $cur = (string) Settings::get($key, '');
        if ($day !== null && ($cur === '' || $day < $cur)) {
            Settings::set($key, $day);
            return $day;
        }
        return $cur;
    }

    /**
     * Chọn khoảng ngày chưa có số liệu quảng cáo (trong 30 ngày gần nhất) => tải ngay từ TikTok rồi lưu DB,
     * lần sau mở lại lấy từ DB. Trả về số ngày đã tải (0 = đã có sẵn).
     */
    public static function ensureAds(string $from): int
    {
        if (!TikTokAds::configured() || !($pdo = Users::pdo())) {
            return 0;
        }
        $min = date('Y-m-d', strtotime('-30 day'));
        $want = max($from, $min);
        $cover = self::cover();
        if ($cover !== '' && $want >= $cover) {
            return 0;
        }
        $days = (int) floor((strtotime('today') - strtotime($want)) / 86400) + 1;
        if ($days <= 3 && $cover === '') {
            $days = 3;
        }
        if ((int) $pdo->query("SELECT GET_LOCK('ka_tiktok_sync', 3)")->fetchColumn() !== 1) {
            return 0;
        }
        @set_time_limit(300);
        $ok = false;
        try {
            foreach (TikTokAds::accounts() as $acc) {
                $stores = json_decode((string) ($acc['stores_json'] ?? ''), true);
                if ((int) $acc['synced_at'] && !$stores) {
                    continue;
                }
                try {
                    TikTokAds::sync((string) $acc['advertiser_id'], $days);
                    $ok = true;
                } catch (Throwable $e) {
                    error_log('AutoSync ads: ' . $e->getMessage());
                }
            }
            if ($ok) {
                self::cover($want);
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('ka_tiktok_sync')");
        }
        return $ok ? $days : 0;
    }
}

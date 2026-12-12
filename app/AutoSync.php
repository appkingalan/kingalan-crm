<?php
declare(strict_types=1);

/**
 * Tự cập nhật TikTok Shop (đơn, SKU, tiền về ví) + Quảng cáo GMV Max, không cần bấm "Đồng bộ".
 * - Cron bin/tiktok-sync.php (deploy tự cài crontab mỗi 10 phút) và
 * - dự phòng: ai đang mở CRM mà dữ liệu cũ hơn 10 phút thì chạy nền sau khi đã trả trang.
 * Khoá MySQL GET_LOCK để cron và web không chạy chồng nhau.
 */
final class AutoSync
{
    public const EVERY = 600;

    public static function due(): bool
    {
        try {
            return (TikTokShop::configured() || TikTokAds::configured())
                && time() - (int) Settings::get('tt_auto_at', '0') >= self::EVERY;
        } catch (Throwable) {
            return false;
        }
    }

    /** Chạy nền sau khi trình duyệt đã nhận trang (cần PHP-FPM; máy chủ thử nghiệm php -S thì bỏ qua). */
    public static function afterResponse(): void
    {
        if (!function_exists('fastcgi_finish_request') || !self::due()) {
            return;
        }
        register_shutdown_function(static function (): void {
            @fastcgi_finish_request();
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
                        $out[] = 'Shop ' . $shop['shop_name'] . ': ' . $r['orders'] . ' đơn, ' . $r['products'] . ' SKU, ' . $r['finance'] . ' dòng tiền về ví' . ($r['done'] ? '' : ' (còn tiếp lần sau)');
                    } catch (Throwable $e) {
                        $out[] = 'Shop ' . $shop['shop_id'] . ' LỖI: ' . $e->getMessage();
                    }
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
            }
        } finally {
            $pdo->query("SELECT RELEASE_LOCK('ka_tiktok_sync')");
        }
        return $out;
    }

    /** Ngày sớm nhất đã có đủ số liệu quảng cáo (TikTok giữ số theo giờ tối đa ~30 ngày). */
    private static function cover(?string $day = null): string
    {
        $cur = (string) Settings::get('tt_ads_cover', '');
        if ($day !== null && ($cur === '' || $day < $cur)) {
            Settings::set('tt_ads_cover', $day);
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
        if ((int) $pdo->query("SELECT GET_LOCK('ka_tiktok_sync', 25)")->fetchColumn() !== 1) {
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

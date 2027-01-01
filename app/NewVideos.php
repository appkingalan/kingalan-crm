<?php
declare(strict_types=1);

/**
 * Canh video mới của sản phẩm sắp chạy quảng cáo, kể cả video chưa có đơn, chưa quảng cáo.
 *   1) Marketing API /gmv_max/video/get/: video gắn sản phẩm của các tài khoản được phép quảng cáo (30 phút/lần, gần như ngay).
 *   2) Shop Analytics shop_videos/performance: video của mọi KOC (6 giờ/lần, TikTok trả chậm 1-2 ngày).
 * Thấy video mới thì báo chuông cho chủ CRM, mỗi video 1 lần.
 */
final class NewVideos
{
    public const WATCH = ['1738644446848189541' => 'Bông Sợi Mịn'];
    private const KEY = 'tt_video_canh_';
    private const MAX_PAGES = 30;
    private const KEEP = 100;

    /** @return array{videos:array, ads_at:int, ads_err:string, shop_at:int, shop_err:string, shop_cut:bool} */
    public static function state(string $spu): array
    {
        return (json_decode((string) Settings::get(self::KEY . $spu), true) ?: [])
            + ['videos' => [], 'ads_at' => 0, 'ads_err' => '', 'shop_at' => 0, 'shop_err' => '', 'shop_cut' => false];
    }

    /** Gọi từ cron 10 phút và sau mỗi lần deploy. @return string[] dòng log, chỉ có số lượng */
    public static function cron(bool $force = false, ?array $watch = null): array
    {
        $db = TikTokShop::db();
        if (!(int) $db->query("SELECT GET_LOCK('ka_video_canh', 0)")->fetchColumn()) {
            return [];
        }
        $out = [];
        try {
            foreach ($watch ?? self::WATCH as $spu => $name) {
                $spu = (string) $spu;
                $s = self::state($spu);
                $found = [];
                $ran = false;
                if (TikTokAds::configured() && ($force || time() - $s['ads_at'] >= 1800)) {
                    $ran = true;
                    $s['ads_at'] = time();
                    try {
                        $found = TikTokAds::productVideos($spu);
                        $s['ads_err'] = '';
                    } catch (Throwable $e) {
                        $s['ads_err'] = mb_substr($e->getMessage(), 0, 200);
                    }
                }
                if (TikTokShop::configured() && ($force || time() - $s['shop_at'] >= 6 * 3600)) {
                    $ran = true;
                    $s['shop_at'] = time();
                    $s['shop_cut'] = false;
                    $s['shop_err'] = '';
                    foreach (TikTokShop::shops() as $shop) { // 1 shop lỗi không làm mất video của shop khác
                        try {
                            $found += self::fromShop($shop, $spu, $s['shop_cut']);
                        } catch (Throwable $e) {
                            $s['shop_err'] = mb_substr($e->getMessage(), 0, 200);
                        }
                    }
                }
                if (!$ran) {
                    continue;
                }
                $new = array_diff_key($found, $s['videos']);
                foreach ($new as $id => $v) {
                    // Mã video TikTok chứa sẵn giờ đăng (32 bit đầu)
                    $s['videos'][$id] = ['title' => mb_substr($v['title'], 0, 120), 'user' => mb_substr($v['user'], 0, 60), 'posted' => (int) $id >> 32, 'seen' => time()];
                }
                uasort($s['videos'], static fn ($a, $b) => $b['posted'] <=> $a['posted']);
                $s['videos'] = array_slice($s['videos'], 0, self::KEEP, true);
                $new = array_intersect_key($s['videos'], $new); // video cũ rơi khỏi danh sách thì không báo đi báo lại
                Settings::set(self::KEY . $spu, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
                if ($new) {
                    self::tell($name, $new);
                }
                $out[] = 'Canh video ' . $name . ': ' . count($s['videos']) . ' video, mới ' . count($new) . '; tài khoản quảng cáo ' . ($s['ads_err'] === '' ? 'đọc được' : 'LỖI ' . $s['ads_err'])
                    . '; KOC ' . ($s['shop_err'] === '' ? 'đọc được' . ($s['shop_cut'] ? ' (chỉ phần nhiều lượt xem nhất)' : '') : 'LỖI ' . $s['shop_err']);
            }
        } finally {
            $db->query("SELECT RELEASE_LOCK('ka_video_canh')");
        }
        return $out;
    }

    /** Video có gắn sản phẩm trong 7 ngày gần nhất, xếp theo lượt xem nên video chưa có đơn vẫn thấy. */
    private static function fromShop(array $shop, string $spu, bool &$cut): array
    {
        $out = [];
        $until = time() + 60;
        $token = '';
        for ($page = 1; ; $page++) {
            $d = TikTokShop::shopCall($shop, 'GET', '/analytics/202605/shop_videos/performance', ['start_date_ge' => date('Y-m-d', strtotime('-7 day')), 'end_date_lt' => date('Y-m-d'),
                'page_size' => 100, 'sort_field' => 'views', 'sort_order' => 'DESC', 'currency' => 'LOCAL'] + ($token !== '' ? ['page_token' => $token] : []));
            foreach ($d['videos'] ?? [] as $x) {
                if (($id = (string) ($x['id'] ?? '')) !== '' && in_array($spu, array_map('strval', array_column($x['products'] ?? [], 'id')), true)) {
                    $out[$id] = ['title' => (string) ($x['title'] ?? ''), 'user' => ltrim((string) ($x['username'] ?? $x['creator']['username'] ?? ''), '@')];
                }
            }
            $token = (string) ($d['next_page_token'] ?? '');
            if ($token === '' || empty($d['videos'])) {
                return $out;
            }
            if ($page >= self::MAX_PAGES || time() > $until) {
                $cut = true;
                return $out;
            }
        }
    }

    private static function tell(string $name, array $new): void
    {
        $who = array_values(array_unique(array_filter(array_map(static fn ($v) => $v['user'] !== '' ? '@' . $v['user'] : '', $new))));
        $msg = $name . ' có ' . count($new) . ' video mới' . ($who ? ' từ ' . implode(', ', array_slice($who, 0, 5)) . (count($who) > 5 ? '…' : '') : '') . '. Có thể tạo chiến dịch quảng cáo.';
        if (RevLock::owner() !== '') {
            Notify::send(RevLock::owner(), 'video', $msg, url('tiktok-ads', ['tao' => 1]));
        }
    }
}

<?php
declare(strict_types=1);

/**
 * Phân tích video TikTok: lấy số nếu tới kỳ rồi tự đối chiếu. Deploy chạy file này.
 * Log GitHub Actions là công khai (repo public): chỉ in số lượng và tỉ lệ khớp, không in doanh thu, tên shop hay tên video.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
try {
    foreach (VideoReport::cron(200) as $l) {
        echo $l . "\n";
    }
    foreach (TikTokShop::configured() ? TikTokShop::shops() : [] as $i => $shop) {
        $id = (string) $shop['shop_id'];
        $ms = MarketAnalytics::state(FlashSale::shop('tiktok:' . $id) ?? ['key' => '-']);
        echo '  GMV theo loại nội dung: lấy lúc ' . ($ms['at'] ? date('d/m H:i', $ms['at']) : '-') . ($ms['error'] !== '' ? ', lỗi: ' . $ms['error'] : '') . "\n";
        if (!$ms['at'] || !(int) VideoReport::db()->query('SELECT COUNT(*) FROM mkt_shop_perf')->fetchColumn()) { // chưa có số theo loại nội dung: in tên trường TikTok trả về, không in giá trị
            $keys = static function ($v) use (&$keys): string {
                return is_array($v) ? (array_is_list($v) ? '[' . count($v) . ' x ' . ($v ? $keys($v[0]) : '') . ']' : '{' . implode(', ', array_map(static fn ($k) => $k . (is_array($v[$k]) ? ':' . $keys($v[$k]) : ''), array_keys($v))) . '}') : '';
            };
            foreach (['202405', '202509', '202609'] as $ver) {
                try {
                    echo "  shop/performance $ver: " . mb_substr($keys(TikTokShop::shopCall(TikTokShop::freshShop($id), 'GET', "/analytics/$ver/shop/performance", ['start_date_ge' => date('Y-m-d', strtotime('-4 day')),
                        'end_date_lt' => date('Y-m-d', strtotime('-2 day')), 'granularity' => '1D', 'currency' => 'LOCAL'])), 0, 1800) . "\n";
                } catch (Throwable $e) {
                    echo "  shop/performance $ver lỗi: " . mb_substr($e->getMessage(), 0, 200) . "\n";
                }
            }
        }
        $s = VideoReport::state($id);
        echo 'Shop #' . ($i + 1) . ': số tới ' . ($s['latest'] ?: '-') . ($s['error'] !== '' ? ', lỗi: ' . $s['error'] : '') . "\n";
        foreach (VideoReport::WINDOWS as $w) {
            if (!$r = VideoReport::report($id, $w)) {
                echo "  $w ngày: chưa có số\n";
                continue;
            }
            $st = VideoReport::db()->prepare("SELECT data_json FROM mkt_shop_perf WHERE platform = 'tiktok' AND shop_id = ? AND day BETWEEN ? AND ?");
            $st->execute([$id, $r['from'], $r['to']]);
            $type = array_sum(array_map(static fn ($j) => (float) (json_decode((string) $j, true)['types']['VIDEO'] ?? 0), $rows = $st->fetchAll(PDO::FETCH_COLUMN)));
            $pc = static fn (float $a, float $b): string => $b > 0 ? round(100 * $a / $b, 2) . '%' : '-';
            echo "  $w ngày ({$r['from']} - {$r['to']}): " . count($r['videos']) . ' video, ' . $r['sum']['selling'] . ' có đơn, đủ ' . count($r['days']) . ' ngày' . ($r['cut'] ? ', BỊ CẮT' : '')
                . '; cộng từng video / tổng theo ngày ' . $pc($r['sum']['gmv'], $r['cur']['gmv']) . '; tổng theo ngày / nhóm Video của shop (' . count($rows) . ' ngày) ' . $pc($r['cur']['gmv'], $type)
                . '; quảng cáo ' . ($r['ads'] ? 'có, ' . count(array_filter($r['videos'], static fn ($x) => $x['cost'] > 0)) . ' video tiêu tiền' : 'KHÔNG ' . $r['adsError'])
                . '; video có đơn KOC ' . count(array_filter($r['videos'], static fn ($x) => $x['aff_units'] > 0)) . '; nhóm ' . json_encode(array_map(static fn ($a) => $a['n'], $r['act'])) . "\n";
        }
    }
} catch (Throwable $e) {
    echo 'Phân tích video lỗi: ' . $e->getMessage() . "\n";
}

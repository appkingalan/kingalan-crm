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
        $s = VideoReport::state($id);
        echo 'Shop #' . ($i + 1) . ': số tới ' . ($s['latest'] ?: '-') . ($s['error'] !== '' ? ', lỗi: ' . $s['error'] : '') . "\n";
        $n = VideoReport::db()->query("SELECT COUNT(DISTINCT v.id) v, COUNT(DISTINCT v.campaign_id) c, SUM(v.status = '') blank, SUM(v.status = 'EXCLUDED') ex FROM tiktok_video_camps v JOIN tiktok_ads_campaigns c USING (campaign_id)")->fetch();
        echo '  Trong quảng cáo: ' . $n['v'] . ' video, ' . $n['c'] . ' chiến dịch, ' . (int) $n['blank'] . ' chưa rõ trạng thái, ' . (int) $n['ex'] . " đang bị loại\n";
        foreach (VideoReport::WINDOWS as $w) {
            if (!$r = VideoReport::report($id, $w)) {
                echo "  $w ngày: chưa có số\n";
                continue;
            }
            $st = VideoReport::db()->prepare("SELECT data_json FROM mkt_shop_perf WHERE platform = 'tiktok' AND shop_id = ? AND day BETWEEN ? AND ?");
            $st->execute([$id, $r['from'], $r['to']]);
            $type = array_sum(array_map(static fn ($j) => (float) (json_decode((string) $j, true)['types']['VIDEO'] ?? 0), $rows = $st->fetchAll(PDO::FETCH_COLUMN)));
            $all = [0.0, 0.0];
            foreach ($rows as $j) {
                $d = json_decode((string) $j, true);
                $all[0] += array_sum($d['types'] ?? []);
                $all[1] += (float) ($d['gmv'] ?? 0);
            }
            $pc = static fn (float $a, float $b): string => $b > 0 ? round(100 * $a / $b, 2) . '%' : '-';
            echo "  $w ngày ({$r['from']} - {$r['to']}): " . count($r['videos']) . ' video, ' . $r['sum']['selling'] . ' có đơn, đủ ' . count($r['days']) . ' ngày' . ($r['cut'] ? ', BỊ CẮT' : '')
                . '; cộng từng video / tổng theo ngày ' . $pc($r['sum']['gmv'], $r['cur']['gmv']) . '; tổng theo ngày / nhóm Video của shop (' . count($rows) . ' ngày) ' . $pc($r['cur']['gmv'], $type)
                . '; 3 nhóm nội dung / GMV shop ' . $pc($all[0], $all[1]) . '; quảng cáo ' . ($r['ads'] ? 'có, ' . count(array_filter($r['videos'], static fn ($x) => $x['cost'] > 0)) . ' video tiêu tiền' : 'KHÔNG ' . $r['adsError'])
                . '; video có đơn KOC ' . count(array_filter($r['videos'], static fn ($x) => $x['aff_units'] > 0)) . '; nhóm ' . json_encode(array_map(static fn ($a) => $a['n'], $r['act'])) . "\n";
        }
    }
} catch (Throwable $e) {
    echo 'Phân tích video lỗi: ' . $e->getMessage() . "\n";
}

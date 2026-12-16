<?php
declare(strict_types=1);

/**
 * Báo cáo phí sàn thực + giá Q.P cho việc tính giá sản phẩm mới. Deploy chạy file này.
 * Log GitHub Actions là công khai (repo public): kết quả được MÃ HOÁ bằng khoá công khai bên dưới,
 * chỉ người giữ khoá riêng (phiên Claude yêu cầu) đọc được. Không in số liệu thô.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
const FEE_PUB = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEApw8sz978Ttx2lNOFJiBW
+Iekd/CSC/iCpVbmZ7UBnbuyp98/dnJjpRZTeN3ywj7mIzBmDvbk0D3jm5osUCH/
S7sbgg5cFf76dyQrD/Ddetygvq2I3ifecz7ESLvYADfjO9K6waa4CA0MIg3SgQPm
ss7dU7CA74mHefa7N4W/xxlM+eLDmNCbcew1ngLemrQq6rdGsYY05zppMGqnk77i
iXZ/9EVGaBpDB5VTPmlEOTiiv9f1flchbz/KP9DmvNWGTHCTVwuQDCuuZvj9v1U6
wp/J34CLSrAV1CvWF6G9DBDQTIWs+WBk6NMkiRJJ0Mn440UDtg/yk+WaI9YoLqec
JQIDAQAB
-----END PUBLIC KEY-----
PEM;
$out = [];
try {
    $out['fees30'] = Metrics::platformFees(30);
    $out['fees7'] = Metrics::platformFees(7);
    if (TikTokShop::shops()) {
        $d = TikTokAds::dashboard(date('Y-m-d', strtotime('-29 day')), date('Y-m-d'));
        $s = $d['sum'];
        $out['tt_ads30'] = ['cost' => round($s['cost']), 'tt_rev' => round($s['tt_rev']), 'roi_tt' => $s['cost'] > 0 ? round($s['tt_rev'] / $s['cost'], 2) : null,
            'real_rev' => round($s['real_rev']), 'payout' => round($s['payout']), 'fin' => $d['fin'], 'avgRatio' => $d['avgRatio'], 'vat_pct' => $d['settings']['vat_pct'] ?? null,
            'shop' => array_map(static fn ($v) => is_float($v) ? round($v) : $v, $d['shop'])];
    }
    $r = Metrics::productRanking(date('Y-m-d', strtotime('-29 day')), date('Y-m-d'), 'Q.P Cosmétique', false);
    $out['qp_sku30'] = array_map(static fn ($x) => ['name' => $x['name'], 'sku' => $x['sku'], 'qty' => $x['qty'], 'rev' => round($x['rev']),
        'asp' => $x['qty'] > 0 ? round($x['rev'] / $x['qty']) : null, 'ch' => array_map('round', $x['channels'] ?? [])], array_slice($r['rows'], 0, 25));
    $out['qp_products'] = Records::query("SELECT sku, name, unit, price, wholesale_price, cost, status FROM ka_products WHERE brand = 'Q.P Cosmétique' ORDER BY name LIMIT 80");
} catch (Throwable $e) {
    $out['error'] = mb_substr($e->getMessage(), 0, 300);
}
$json = (string) json_encode($out, JSON_UNESCAPED_UNICODE);
$iv = random_bytes(16);
$sealed = '';
$ek = [];
if (!openssl_seal(gzcompress($json, 9), $sealed, $ek, [FEE_PUB], 'aes-256-cbc', $iv)) {
    echo "Phí sàn: không mã hoá được.\n";
    exit(0);
}
echo "FEE-REPORT-BEGIN\n" . chunk_split(base64_encode(base64_encode($ek[0]) . '.' . base64_encode($iv) . '.' . base64_encode($sealed)), 200, "\n") . "FEE-REPORT-END\n";

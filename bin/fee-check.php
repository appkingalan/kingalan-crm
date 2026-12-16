<?php
declare(strict_types=1);

/**
 * Một lần: tách phí sàn thực TikTok 30 ngày theo từng khoản (từ CSDL + giao dịch quyết toán TikTok Finance API).
 * Log GitHub Actions công khai: kết quả MÃ HOÁ bằng khoá công khai bên dưới, không in số thô.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
const FEE_PUB = <<<'PEM'
-----BEGIN PUBLIC KEY-----
MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAxdHASdxynEYpLl/AF5ro
KCDx+CjIFmTmEhm+Jm0Pqmet5vPz6u8lnRzFCg6wYY/CwuYlUW+GYZRlJszTzCH4
zM5ni3UzyhhF8BbTxiFTgFMBpbZuU3VyugBHTZmK2h/2XokA7JloBAEz2WGoqzox
N184GSiaZat+2kdLuJGSEDrK7jsby8opohBenfTK6trAy6pg0qfgohNhmVfFBLk3
Cb5lrGzl296Bv2C5pKkjGi7ZKpvdsCF8iHOj5rW4jQECUuZlDajo1OWk2OgRcEjX
+zEi/vLL3+lq7lNlWmiUqNHXgcPXtq8NJ3rcxSCYz6M4DWUp0urNSVegx8xgsNWP
NwIDAQAB
-----END PUBLIC KEY-----
PEM;
$out = [];
$t0 = time();
try {
    $db = Users::pdo();
    $since = strtotime(date('Y-m-d', strtotime('-29 day')));
    // A. Số đã lưu trong CRM theo đơn (30 ngày, trừ huỷ / chưa thanh toán)
    $st = $db->prepare("SELECT o.items_json, o.total_amount, s.status, s.revenue, s.fee_tax, s.affiliate, s.shipping, s.settlement
        FROM tiktok_orders o LEFT JOIN tiktok_settlements s ON s.shop_id = o.shop_id AND s.order_id = o.order_id
        WHERE o.create_time >= ? AND o.order_status NOT IN ('CANCELLED', 'UNPAID')");
    $st->execute([$since]);
    $a = ['orders' => 0, 'with_fin' => 0, 'khach_tra' => 0.0, 'total_amount' => 0.0, 'kt_fin' => 0.0, 'revenue' => 0.0, 'fee_tax' => 0.0, 'affiliate' => 0.0, 'shipping' => 0.0, 'settlement' => 0.0, 'settled' => 0, 'neg_settlement' => 0, 'neg_sum' => 0.0];
    while ($r = $st->fetch()) {
        $v = Metrics::orderValue($r['items_json']);
        $a['orders']++;
        $a['khach_tra'] += $v;
        $a['total_amount'] += (float) $r['total_amount'];
        if ($r['status'] !== null) {
            $a['with_fin']++;
            $a['kt_fin'] += $v;
            $a['settled'] += $r['status'] === 'SETTLED' ? 1 : 0;
            foreach (['revenue', 'fee_tax', 'affiliate', 'shipping', 'settlement'] as $k) {
                $a[$k] += (float) $r[$k];
            }
            if ((float) $r['settlement'] < 0) {
                $a['neg_settlement']++;
                $a['neg_sum'] += (float) $r['settlement'];
            }
        }
    }
    $out['db'] = array_map(static fn ($x) => is_float($x) ? round($x) : $x, $a);
    // B. Chi tiết từng loại phí từ giao dịch quyết toán (TikTok Finance API)
    $call = new ReflectionMethod(TikTokShop::class, 'call');
    $sum = [];
    $add = function (string $pre, $arr) use (&$sum, &$add): void {
        foreach ((array) $arr as $k => $v) {
            if (is_array($v)) {
                $add($pre . $k . '.', $v);
            } elseif (is_numeric($v)) {
                $sum[$pre . $k] = ($sum[$pre . $k] ?? 0) + (float) $v;
            }
        }
    };
    $nTx = 0;
    $types = [];
    foreach (TikTokShop::shops() as $shop) {
        $tok = (string) $shop['access_token'];
        $cipher = (string) $shop['shop_cipher'];
        $stmts = [];
        $pt = '';
        do {
            $q = ['sort_field' => 'statement_time', 'sort_order' => 'DESC', 'page_size' => 100, 'statement_time_ge' => $since, 'statement_time_lt' => time()];
            if ($pt !== '') {
                $q['page_token'] = $pt;
            }
            $res = $call->invoke(null, 'GET', '/finance/202309/statements', $q, $tok, $cipher);
            foreach ($res['statements'] ?? [] as $s) {
                $stmts[] = (string) $s['id'];
                $add('stmt.', array_intersect_key($s, array_flip(['revenue_amount', 'fee_amount', 'adjustment_amount', 'shipping_cost_amount', 'settlement_amount', 'net_sales_amount'])));
            }
            $pt = (string) ($res['next_page_token'] ?? '');
        } while ($pt !== '' && time() - $t0 < 40);
        $out['statements'] = count($stmts);
        foreach ($stmts as $sid) {
            $pt = '';
            do {
                if (time() - $t0 > 150) {
                    break 2;
                }
                $q = ['sort_field' => 'order_create_time', 'sort_order' => 'ASC', 'page_size' => 100];
                if ($pt !== '') {
                    $q['page_token'] = $pt;
                }
                $res = $call->invoke(null, 'GET', '/finance/202501/statements/' . rawurlencode($sid) . '/statement_transactions', $q, $tok, $cipher);
                foreach ($res['transactions'] ?? [] as $t) {
                    $nTx++;
                    $ty = (string) ($t['type'] ?? '?');
                    $types[$ty] = ($types[$ty] ?? 0) + 1;
                    $add('tx.', array_diff_key($t, array_flip(['order_id', 'id', 'adjustment_id', 'adjustment_order_id', 'order_create_time', 'order_delivery_time', 'currency', 'reserve_status', 'reserve_amount', 'sku_id'])));
                }
                $pt = (string) ($res['next_page_token'] ?? '');
            } while ($pt !== '');
            $out['stmts_done'] = ($out['stmts_done'] ?? 0) + 1;
        }
    }
    $out['tx'] = $nTx;
    $out['types'] = $types;
    $out['sum'] = array_map('round', $sum);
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

<?php
// Máy chủ giả TikTok Shop Finance API cho kiểm thử: php -S 127.0.0.1:8092 tests/mock_tiktok_shop.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$q = $_GET;
if (str_starts_with($path, '/img/')) { // ảnh giả (PNG 40x40)
    header('Content-Type: image/png');
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAACgAAAAoCAIAAAADnC86AAAACXBIWXMAAA7EAAAOxAGVKw4bAAABcklEQVRYhcXNLTzdYQDF8Z9/VJSVlVsUZUVRLFiYQCAQCBO24IYtTJhAIBAsEI5AIGyBQNgCgTDBiqIoyimKoiiKsI99vNzr/l+e53HKOSd922gfO5ZJnuxYfluvvQAM/JHfJbezf3Ug96e1s/9rTx5MaGf3zy95OJWdPfo78mgS+zEMbMnj8e0GMPBDnohsN4aBDflTTLspDKzJ9Wj2czAg+UscuwUMLMtTEezWMLAkT4e2c8HAgjwb1M4LA3PyfDi7AAzMyIuB7GIw8E3+HsIuDANf5ZXKdhkY+CyvVrNLwsCkvF7BLg8DH+XNsnYlGPgg/yxlV4WBMXm7uB0ABkbk3YJ2GBgYkn8XsYPBwIC8n9sOCQPv5cN8dmAY6JOPctjhYaBX/tvKjgIDPfLJs3YsGOiWT5vbEWHgjXzWxI4LA13yeSM7Ogx0yn5ip4CBmnzx0E4EA6/ly3t2Ohh4JV/d2UlhoEO+rtdeAAba5Zt67Ra4tHi34n9HXAAAAABJRU5ErkJggg=='); exit;
}
header('Content-Type: application/json');
$out = static function (array $data, int $code = 0, string $msg = 'Success'): never {
    echo json_encode(['code' => $code, 'message' => $msg, 'data' => $data]);
    exit;
};
if (($_SERVER['HTTP_X_TTS_ACCESS_TOKEN'] ?? '') === 'noscope') { $out([], 105005, 'Access denied. This app has not been granted any access scope required by this endpoint. Add a required scope to the app, reauthorize it, and retry with a new access token.'); }
if (($_SERVER['HTTP_X_TTS_ACCESS_TOKEN'] ?? '') !== 'fin-tok') { $out([], 105002, 'Invalid access token'); }
if (empty($q['sign']) || empty($q['shop_cipher'])) { $out([], 106001, 'sign / shop_cipher required'); }
$tx = static fn (string $oid, string $p, float $rev, float $fee, float $aff, float $ship, float $set) => [
    'type' => 'ORDER', 'order_id' => $oid, 'currency' => 'VND', 'order_create_time' => strtotime('today 09:30'),
    $p . 'revenue_amount' => (string) $rev, $p . 'fee_tax_amount' => (string) -$fee, $p . 'shipping_cost_amount' => (string) -$ship,
    $p . 'settlement_amount' => (string) $set, 'fee_tax_breakdown' => ['fee' => ['affiliate_commission_amount' => (string) -$aff]],
];
switch ($path) {
    case '/finance/202507/orders/unsettled':
        if (($q['sort_field'] ?? '') === '') { $out([], 36009004, 'sort_field required'); }
        // 2 trang: F2 (ước tính) ở trang 1, F1 ở trang 2 (F1 sau đó có số quyết toán thật, không bị ghi đè)
        if (($q['page_token'] ?? '') === '') {
            $out(['transactions' => [$tx('F2', 'est_', 100000, 15000, 5000, 0, 80000), ['type' => 'PLATFORM_PENALTY', 'adjustment_id' => 'A1', 'est_adjustment_amount' => '-5000']], 'next_page_token' => 'p2']);
        }
        $out(['transactions' => [$tx('F1', 'est_', 200000, 30000, 10000, 0, 160000)], 'next_page_token' => '']);
    case '/product/202309/products/IP1':
        $img = static fn (string $n) => ['urls' => ['http://127.0.0.1:8092/img/' . $n . '.png?x-expires=1'], 'thumb_urls' => ['http://127.0.0.1:8092/img/t.png']];
        $out(['id' => 'IP1', 'main_images' => [$img('main')], 'skus' => [
            ['id' => 'IK1', 'seller_sku' => 'IMG-1', 'sales_attributes' => [['name' => 'Loại', 'value_name' => 'Gói', 'sku_img' => $img('goi')]]],
            ['id' => 'IK2', 'seller_sku' => 'IMG-2', 'sales_attributes' => [['name' => 'Loại', 'value_name' => 'Hộp']]],
        ]]);
    case '/finance/202309/statements':
        $out(['statements' => [['id' => 'ST1', 'statement_time' => time() - 3600]], 'next_page_token' => '']);
    case '/finance/202501/statements/ST1/statement_transactions':
        $out(['transactions' => [$tx('F1', '', 200000, 40000, 12000, 8000, 140000)], 'next_page_token' => '']);
}
$out([], 40404, 'unknown path ' . $path);

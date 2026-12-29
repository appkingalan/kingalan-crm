<?php
// Máy chủ giả TikTok Shop Finance API cho kiểm thử: php -S 127.0.0.1:8092 tests/mock_tiktok_shop.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$q = $_GET;
if (str_starts_with($path, '/img/')) { // ảnh giả (PNG 40x40)
    header('Content-Type: image/png');
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAACgAAAAoCAIAAAADnC86AAAACXBIWXMAAA7EAAAOxAGVKw4bAAABcklEQVRYhcXNLTzdYQDF8Z9/VJSVlVsUZUVRLFiYQCAQCBO24IYtTJhAIBAsEI5AIGyBQNgCgTDBiqIoyimKoiiKsI99vNzr/l+e53HKOSd922gfO5ZJnuxYfluvvQAM/JHfJbezf3Ug96e1s/9rTx5MaGf3zy95OJWdPfo78mgS+zEMbMnj8e0GMPBDnohsN4aBDflTTLspDKzJ9Wj2czAg+UscuwUMLMtTEezWMLAkT4e2c8HAgjwb1M4LA3PyfDi7AAzMyIuB7GIw8E3+HsIuDANf5ZXKdhkY+CyvVrNLwsCkvF7BLg8DH+XNsnYlGPgg/yxlV4WBMXm7uB0ABkbk3YJ2GBgYkn8XsYPBwIC8n9sOCQPv5cN8dmAY6JOPctjhYaBX/tvKjgIDPfLJs3YsGOiWT5vbEWHgjXzWxI4LA13yeSM7Ogx0yn5ip4CBmnzx0E4EA6/ly3t2Ohh4JV/d2UlhoEO+rtdeAAba5Zt67Ra4tHi34n9HXAAAAABJRU5ErkJggg=='); exit;
}
if (preg_match('~^/img-nhan/(\w+)\.pdf$~', $path, $mm)) { // nhãn A6 giả, 1 trang ghi mã kiện
    $c = 'BT /F1 28 Tf 30 340 Td (' . $mm[1] . ') Tj ET';
    header('Content-Type: application/pdf');
    $o = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 298 420] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length ' . strlen($c) . " >>\nstream\n$c\nendstream", '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
    $pdf = "%PDF-1.4\n"; $pos = [];
    foreach ($o as $i => $b) { $pos[] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n$b\nendobj\n"; }
    $x = strlen($pdf);
    echo $pdf . "xref\n0 6\n0000000000 65535 f \n" . implode('', array_map(static fn ($p) => sprintf("%010d 00000 n \n", $p), $pos)) . "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$x\n%%EOF";
    exit;
}
header('Content-Type: application/json');
$out = static function (array $data, int $code = 0, string $msg = 'Success'): never {
    echo json_encode(['code' => $code, 'message' => $msg, 'data' => $data]);
    exit;
};
// ---- Đổi app: app cũ (k/s) và app mới (k2/s2), mỗi app chỉ nhận token do chính nó cấp ----
$apps = ['k' => 's', 'k2' => 's2'];
if (str_starts_with($path, '/api/v2/token/')) {
    if (($apps[$q['app_key'] ?? ''] ?? null) !== ($q['app_secret'] ?? '')) { $out([], 36004003, 'app_secret is invalid'); }
    $new = $q['app_key'] === 'k2';
    if (($q['refresh_token'] ?? '') === 'chet' || (isset($q['refresh_token']) && str_starts_with($q['refresh_token'], 'r2') !== $new)) { $out([], 36004004, 'refresh_token is invalid'); }
    $scopes = ['seller.order.info', 'seller.product.basic', 'seller.customer_service'];
    if ($new) { $scopes = ($q['auth_code'] ?? '') === 'thieu' ? ['seller.order.info', 'seller.product.write'] : [...$scopes, 'seller.product.write']; }
    $out(['access_token' => ($new ? 'sw2-' : 'sw1-') . (($q['auth_code'] ?? '') === 'la' ? 'la' : 'ok'), 'refresh_token' => $new ? 'r2' : 'r1', 'access_token_expire_in' => time() + 7 * 86400,
        'refresh_token_expire_in' => time() + 90 * 86400, 'open_id' => $new ? 'OID2' : 'OID1', 'seller_name' => 'Q.P', 'granted_scopes' => $scopes]);
}
if (preg_match('/^sw([12])-(ok|la)$/', $_SERVER['HTTP_X_TTS_ACCESS_TOKEN'] ?? '', $mm)) {
    $k = $mm[1] === '1' ? 'k' : 'k2';
    if (($q['app_key'] ?? '') !== $k) { $out([], 105002, 'access_token does not match app_key'); }
    $p = $q; unset($p['sign']); ksort($p, SORT_STRING); $s = $path;
    foreach ($p as $a => $b) { $s .= $a . $b; }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') { $s .= file_get_contents('php://input'); }
    if (!hash_equals(hash_hmac('sha256', $apps[$k] . $s . $apps[$k], $apps[$k]), $q['sign'] ?? '')) { $out([], 106001, 'sign is invalid'); }
    if ($path === '/authorization/202309/shops') { $out(['shops' => [['id' => $mm[2] === 'la' ? 'KHAC' : 'SW', 'cipher' => 'cph' . $mm[1], 'name' => 'Shop đổi app', 'region' => 'VN']]]); }
    $out(['app' => $k, 'cipher' => $q['shop_cipher'] ?? '']);
}
if (($_SERVER['HTTP_X_TTS_ACCESS_TOKEN'] ?? '') === 'noscope') { $out([], 105005, 'Access denied. This app has not been granted any access scope required by this endpoint. Add a required scope to the app, reauthorize it, and retry with a new access token.'); }
if (($_SERVER['HTTP_X_TTS_ACCESS_TOKEN'] ?? '') !== 'fin-tok') { $out([], 105002, 'Invalid access token'); }
if (empty($q['sign']) || empty($q['shop_cipher'])) { $out([], 106001, 'sign / shop_cipher required'); }
$tx = static fn (string $oid, string $p, float $rev, float $fee, float $aff, float $ship, float $set) => [
    'type' => 'ORDER', 'order_id' => $oid, 'currency' => 'VND', 'order_create_time' => strtotime('today 09:30'),
    $p . 'revenue_amount' => (string) $rev, $p . 'fee_tax_amount' => (string) -$fee, $p . 'shipping_cost_amount' => (string) -$ship,
    $p . 'settlement_amount' => (string) $set, 'fee_tax_breakdown' => ['fee' => ['affiliate_commission_amount' => (string) -$aff]],
];
$body = json_decode((string) file_get_contents('php://input'), true) ?: [];
$m = static fn (string $a) => ['amount' => $a, 'currency' => 'VND'];
$sku = static fn (string $id, string $creator, string $type, string $cid, string $price, int $qty, array $x = []) => $x + [
    'sku_id' => $id, 'creator_username' => $creator, 'content_type' => $type, 'content_id' => $cid, 'product_id' => 'P1', 'seller_sku' => 'SKU-' . $id,
    'sku_name' => 'Sản phẩm ' . $id, 'quantity' => $qty, 'price' => $m($price), 'commission_rate' => '1550', 'settlement_status' => 'To-SETTLE',
    'estimated_commission_base' => $m($price), 'estimated_paid_commission' => $m((string) round((float) str_replace(',', '', $price) * $qty * 0.155)),
];
switch ($path) {
    // ---- Customer Service (tin nhắn khách hàng) ----
    case '/customer_service/202309/conversations':
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $buyer = static fn (string $n, string $av) => [['role' => 'SHOP', 'nickname' => 'Q.P Shop', 'im_user_id' => 'IM-SHOP'], ['role' => 'BUYER', 'nickname' => $n, 'avatar' => $av, 'user_id' => 'U-' . $n, 'im_user_id' => 'IM-' . $n]];
            // 2 trang: trang 1 có TC1, trang 2 (page_token=c2) có TC2
            if (($q['page_token'] ?? '') === 'c2') {
                $out(['next_page_token' => '', 'conversations' => [
                ['id' => 'TC2', 'unread_count' => 0, 'can_send_message' => false, 'create_time' => time() - 86400 * 40, 'participants' => $buyer('Minh', ''),
                    'latest_message' => ['id' => 'TM9', 'type' => 'TEXT', 'content' => '{"content":"Cảm ơn shop"}', 'create_time' => time() - 86400 * 40, 'sender' => ['role' => 'SHOP']]],
                ]]);
            }
            $out(['next_page_token' => 'c2', 'conversations' => [
                ['id' => 'TC1', 'unread_count' => 2, 'can_send_message' => true, 'create_time' => time() - 7200, 'participants' => $buyer('Lan Anh', 'http://127.0.0.1:8092/img/b1.png?x-expires=1'),
                    'latest_message' => ['id' => 'TM3', 'type' => 'TEXT', 'content' => '{"content":"Shop ơi đơn em bao giờ giao?"}', 'create_time' => time() - 600, 'sender' => ['role' => 'BUYER']]],
            ]]);
        }
        break;
    case '/customer_service/202309/conversations/TC1/messages':
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && ((int) ($q['page_size'] ?? 0) < 1 || (int) $q['page_size'] > 10)) { $out([], 36009004, 'PageSize is invalid, check validation rule is: $this > 0 && $this <= 10.'); }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $out(['message_id' => 'TSENT1']);
        }
        $msg = static fn (string $id, string $type, array $c, string $role, int $ago, array $x = []) => $x + ['id' => $id, 'type' => $type, 'content' => json_encode($c, JSON_UNESCAPED_UNICODE),
            'create_time' => time() - $ago, 'is_visible' => true, 'sender' => ['role' => $role, 'nickname' => $role === 'BUYER' ? 'Lan Anh' : 'Q.P Shop']];
        $all = [
            $msg('TM3', 'TEXT', ['content' => 'Shop ơi đơn em bao giờ giao?'], 'BUYER', 600),
            $msg('TM2b', 'ORDER_CARD', ['order_id' => 'O-CS1'], 'BUYER', 700),
            $msg('TM2', 'IMAGE', ['url' => 'http://127.0.0.1:8092/img/sp.png', 'width' => '100', 'height' => '100'], 'BUYER', 800),
            $msg('TM1b', 'PRODUCT_CARD', ['product_id' => 'P-CS1'], 'SHOP', 900, ['plaintext' => "Product card shared:\n* Product ID: P-CS1;\n* Product name: Serum Hana 30ml;"]),
            $msg('TM1', 'TEXT', ['content' => 'Dạ shop chào bạn'], 'ROBOT', 1000),
            $msg('TM0', 'NOTIFICATION', ['content' => 'Hệ thống: đánh giá'], 'SYSTEM', 1100, ['is_visible' => false]),
        ];
        // 2 trang tin: 3 tin mới nhất, rồi trang cũ hơn (page_token=m2)
        ($q['page_token'] ?? '') === 'm2' ? $out(['next_page_token' => '', 'messages' => array_slice($all, 3)]) : $out(['next_page_token' => 'm2', 'messages' => array_slice($all, 0, 3)]);
    case '/customer_service/202309/conversations/TC2/messages':
        if ($_SERVER['REQUEST_METHOD'] === 'GET' && ((int) ($q['page_size'] ?? 0) < 1 || (int) $q['page_size'] > 10)) { $out([], 36009004, 'PageSize is invalid, check validation rule is: $this > 0 && $this <= 10.'); }
        $out(['next_page_token' => '', 'messages' => []]);
    case '/customer_service/202309/conversations/TC1/messages/read':
        $out([]);
    case '/product/202309/products/9001': // 2 kho: kiểm tra chia chênh lệch tồn
        $out(['id' => '9001', 'skus' => [['id' => '91', 'inventory' => [['warehouse_id' => 'W1', 'quantity' => 10], ['warehouse_id' => 'W2', 'quantity' => 40]]], ['id' => '92', 'inventory' => [['warehouse_id' => 'W1', 'quantity' => 5]]]]]);
    case '/product/202309/products/9001/inventory/update':
        file_put_contents('/tmp/ka_mock_products.json', json_encode($body) . "\n", FILE_APPEND);
        $err = array_values(array_filter($body['skus'] ?? [], static fn ($s) => $s['id'] === '92')); // SKU 92 luôn bị từ chối riêng
        $out($err ? ['errors' => [['code' => 1, 'message' => 'failed', 'detail' => ['sku_id' => '92', 'extra_errors' => [['message' => 'sku locked by warehouse']]]]]] : []);
    case '/product/202309/products/9001/prices/update':
        file_put_contents('/tmp/ka_mock_products.json', json_encode($body) . "\n", FILE_APPEND);
        if (($body['skus'][0]['price']['amount'] ?? '') === '77000') { $out([], 12052048, 'The product is in an ongoing promotion'); }
        $out([]);
    case '/analytics/202605/shop_products/performance':
        $out([], 36009009, 'API not found');
    case '/analytics/202509/shop_products/performance':
        $out(['products' => [['id' => ($q['page_token'] ?? '') === 'p2' ? '9002' : '9001', 'total_performance' => ['gmv' => $m('900000'), 'items_sold' => 9, 'product_impressions' => 12000, 'product_clicks' => 600, 'add_cart_count' => 40]]],
            'next_page_token' => ($q['page_token'] ?? '') === 'p2' ? '' : 'p2']);
    case '/analytics/202609/shop/performance': // 1 dòng / ngày, hôm nay chưa chốt
        $rows = [];
        for ($t = strtotime($q['start_date_ge']); $t < strtotime($q['end_date_lt']); $t += 86400) {
            $rows[] = ['start_date' => date('Y-m-d', $t), 'end_date' => date('Y-m-d', $t + 86400), 'sales' => ['gmv' => $m('1000000'), 'live_attributed_gmv' => $m('250000'), 'video_attributed_gmv' => $m('600000'), 'video_gmv' => $m('500000'),
                'product_card_attributed_gmv' => $m('150000'), 'orders_count' => 9, 'items_sold' => 10, 'customers_count' => 8], 'traffic' => ['product_impressions' => 5000, 'product_clicks' => 700]];
        }
        $out(['performance' => ['intervals' => $rows], 'latest_available_date' => date('Y-m-d', strtotime('-1 day'))]);
    case '/analytics/202409/shop_videos/overview_performance': // giống TikTok thật: bản cũ chỉ có ngày, không có số
        $out(['performance' => ['intervals' => [['start_date' => date('Y-m-d', strtotime('-2 day')), 'end_date' => date('Y-m-d', strtotime('-1 day'))]]], 'latest_available_date' => date('Y-m-d', strtotime('-2 day'))]);
    case '/analytics/202509/shop_videos/overview_performance': // mỗi ngày 1.000.000đ từ video, hôm qua chưa chốt
        $rows = [];
        for ($t = strtotime($q['start_date_ge']); $t < strtotime($q['end_date_lt']); $t += 86400) {
            $rows[] = ['start_date' => date('Y-m-d', $t), 'end_date' => date('Y-m-d', $t + 86400), 'gmv' => $m(date('j', $t) === '1' ? '1500000' : '1000000'), 'sku_orders' => 9];
        }
        $out(['performance' => ['intervals' => $rows], 'latest_available_date' => date('Y-m-d', strtotime('-2 day'))]);
    case '/analytics/202605/shop_videos/performance': // gmv = trực tiếp, attributed_gmv = trực tiếp + gián tiếp
        if ((int) ($q['page_size'] ?? 0) > 100) { $out([], 36009005, 'page_size too large'); }
        $vid = static fn (string $n, string $t, string $u, string $gmv, int $units, int $views) => ['id' => '76000000000000000' . $n, 'title' => $t, 'username' => $u, 'gmv' => $m((string) ((int) $gmv * 0.8)), 'attributed_gmv' => $m($gmv), 'sku_orders' => $units, 'items_sold' => $units,
            'views' => $views, 'click_through_rate' => '2.50', 'products' => [['id' => 'P1', 'name' => 'Bông tẩy trang']], 'video_post_time' => date('Y-m-d H:i:s', strtotime('-20 day'))];
        if ($q['end_date_lt'] === date('Y-m-d', strtotime('-8 day'))) { // 7 ngày liền trước
            $out(['videos' => [$vid('05', 'Video đang tụt', 'an.koc', '900000', 12, 9000)], 'next_page_token' => '']);
        }
        $all = [$vid('01', 'Video bán tốt nhất', 'linh.koc', '6000000', 60, 80000), $vid('02', 'Video hoàn nhiều', 'an.koc', '1000000', 10, 7000), $vid('03', '=ROAS thấp', 'qp.official', '500000', 6, 3000),
            $vid('05', 'Video đang tụt', 'an.koc', '100000', 1, 1000), $vid('04', 'Nhiều xem <b>chưa bán</b>', 'moi.koc', '0', 0, 12000), $vid('06', 'Không có gì', 'moi.koc', '0', 0, 100)];
        if ($q['sort_field'] === 'views') { usort($all, static fn ($a, $b) => $b['views'] <=> $a['views']); }
        $p2 = ($q['page_token'] ?? '') === 'v2';
        $out(['videos' => $p2 ? array_slice($all, 2) : array_slice($all, 0, 2), 'next_page_token' => $p2 ? '' : 'v2', 'latest_available_date' => date('Y-m-d', strtotime('-2 day'))]);
    case '/analytics/202509/shop_lives/performance':
        $out([], 36009009, 'API not found'); // giả lập phiên bản cũ không còn => CRM thử bản khác
    case '/analytics/202609/shop_lives/performance':
        $live = static fn (string $id, int $ago, string $gmv, int $orders, int $viewers) => ['id' => $id, 'title' => 'Live bông tẩy trang ' . $id, 'username' => 'qpcosmetique',
            'start_time' => (string) (strtotime('today 20:00') - $ago * 86400), 'end_time' => (string) (strtotime('today 23:30') - $ago * 86400),
            'sales_performance' => ['gmv' => $m($gmv), 'sku_orders' => $orders, 'items_sold' => $orders + 2, 'customers' => $orders - 1, 'click_to_order_rate' => '9%', '24h_live_gmv' => $m($gmv)],
            'interaction_performance' => ['acu' => 40, 'pcu' => 320, 'viewers' => $viewers, 'views' => $viewers * 2, 'avg_viewing_duration' => '52', 'comments' => 210, 'likes' => 3000,
                'shares' => 12, 'new_followers' => 30, 'product_impressions' => 5000, 'product_clicks' => 800, 'click_through_rate' => '16%']];
        if (($q['page_token'] ?? '') === 'L2') {
            $out(['live_stream_sessions' => [$live('LV2', 2, '1500000', 12, 900)], 'next_page_token' => '', 'total_count' => 2, 'latest_available_date' => date('Y-m-d', strtotime('-1 day'))]);
        }
        $out(['live_stream_sessions' => [$live('LV1', 1, '3200000', 25, 1800)], 'next_page_token' => 'L2', 'total_count' => 2, 'latest_available_date' => date('Y-m-d', strtotime('-1 day'))]);
    case '/affiliate_seller/202410/orders/search':
        if (($_SERVER['HTTP_X_TTS_ACCESS_TOKEN'] ?? '') === 'fin-tok' && ($q['page_size'] ?? '') === '') { $out([], 36009004, 'page_size required'); }
        if (empty($body['create_time_ge']) || $body['create_time_lt'] - $body['create_time_ge'] > 90 * 86400) { $out([], 36009005, 'time range must be <= 3 months'); }
        $t = time() - 3600;
        if (($q['page_token'] ?? '') === '') {
            $out(['orders' => [
                ['id' => 'AO1', 'create_time' => $t, 'skus' => [$sku('K1', 'beauty.linh', 'VIDEO', '7400000000000000001', '120,000', 2)]],
                ['id' => 'AO2', 'create_time' => $t - 60, 'skus' => [$sku('K2', '@beauty.linh', 'LIVE', 'L99', '99000', 1, ['settlement_status' => 'SETTLED', 'actual_paid_commission' => $m('20000')])]],
            ], 'next_page_token' => 'a2', 'total_count' => 3]);
        }
        $out(['orders' => [
            ['id' => 'AO3', 'create_time' => $t - 120, 'skus' => [$sku('K1', 'meo.review', 'SHOWCASE', '', '120000', 1, ['fully_return' => 'yes'])]],
        ], 'next_page_token' => '', 'total_count' => 3]);
    case '/affiliate_seller/202508/sample_applications/search':
        $out(['sample_applications' => [
            ['id' => 'SA1', 'status' => 'PENDING', 'commission_rate' => '0.2', 'approve_expiration_time' => time() + 86400,
                'creator' => ['username' => 'meo.review', 'nickname' => 'Mèo Review', 'follower_count' => 15200, 'gmv' => $m('35000000'), 'content_count' => 12],
                'product' => ['id' => 'P1', 'title' => 'Nước tẩy trang Q.P', 'sku_name' => 'Chai 300ml']],
            ['id' => 'SA3', 'status' => 'PENDING', 'commission_rate' => '0.1', 'approve_expiration_time' => time() + 2 * 86400, 'partner_name' => 'Agency ABC', 'is_approvable' => true,
                'creator' => ['username' => 'tap.kol', 'nickname' => 'Tap KOL'], 'product' => ['id' => 'P1', 'title' => 'Nước tẩy trang Q.P']],
            ['id' => 'SA2', 'status' => 'COMPLETED', 'commission_rate' => '0.15', 'order_id' => 'SO2', 'tracking_number' => 'VN123', 'creator' => ['username' => 'beauty.linh'], 'product' => ['id' => 'P1', 'title' => 'Bông tẩy trang', 'sku_name' => 'Gói 150 Miếng Vuông']],
        ], 'next_page_token' => '', 'total_count' => 2]);
    case '/affiliate_seller/202508/conversations': // Get or Create Creator Conversation
        if (($body['creator_open_id'] ?? '') !== 'OPEN-TAP') { $out([], 36009004, 'creator_open_id invalid'); }
        $out(['conversation_id' => 'CV9']);
    case '/affiliate_seller/202412/conversations':
        if (($q['page_size'] ?? '') === '') { $out([], 36009004, 'page_size required'); }
        if (($q['only_need_conversation_id'] ?? 'true') !== 'false') { $out(['conversations' => [['id' => 'CV1'], ['id' => 'CV2']], 'has_more' => false]); } // giống TikTok thật
        $out(['conversations' => [
            ['id' => 'CV1', 'unread_count' => 2, 'username' => 'meo.review', 'avatar' => 'http://127.0.0.1:8092/img/av1.png?x-expires=1', 'creator_im_id' => 'IM-MEO'],
            ['id' => 'CV2', 'unread_count' => 0, 'username' => 'beauty.linh', 'avatar' => 'http://127.0.0.1:8092/img/av2.png', 'creator_im_id' => 'IM-LINH'],
        ], 'has_more' => false, 'next_page_token' => '']);
    case '/affiliate_seller/202412/conversation/CV1/messages':
        $out(['messages' => [
            ['conversation_index' => '3', 'message_body' => ['id' => 'M3', 'type' => 'TEXT', 'content' => '{"content":"Shop gửi mẫu giúp em nhé"}', 'create_time' => time() - 60, 'sender_id' => 'IM-MEO']],
            ['conversation_index' => '2', 'message_body' => ['id' => 'M2', 'type' => 'PRODUCT_CARD', 'content' => '{"product_id":"AFP1"}', 'create_time' => time() - 120, 'sender_id' => 'IM-MEO']],
            ['conversation_index' => '1', 'message_body' => ['id' => 'M1', 'type' => 'TEXT', 'content' => '{"content":"Chào bạn, mời hợp tác"}', 'create_time' => time() - 3600, 'sender_id' => 'SELLER']],
        ], 'has_more' => false]);
    case '/affiliate_seller/202412/conversation/CV2/messages':
        $out(['messages' => [['conversation_index' => '1', 'message_body' => ['id' => 'M9', 'type' => 'TEXT', 'content' => '{"content":"Cảm ơn chị"}', 'create_time' => time() - 7200, 'sender_id' => 'SELLER']]], 'has_more' => false]);
    case '/affiliate_seller/202412/conversation/CV9/messages':
        $out(['messages' => [], 'has_more' => false]);
    case '/affiliate_seller/202412/conversations/CV9/messages':
    case '/affiliate_seller/202412/conversations/CV1/messages':
        $c = json_decode((string) ($body['content'] ?? ''), true);
        if (($body['msg_type'] ?? '') !== 'TEXT' || ($c['content'] ?? '') === '') { $out([], 36009004, 'bad message'); }
        $out(['message_id' => 'SENT1']);
    case '/affiliate_seller/202412/conversatons/read':
        if (($body['conversation_ids'] ?? []) !== ['CV1']) { $out([], 36009004, 'conversation_ids required'); }
        $out([]);
    case '/affiliate_seller/202608/marketplace_creators/search':
        if (!in_array($q['page_size'] ?? '', ['12', '20'], true)) { $out([], 36009004, 'page_size must be 12 or 20'); }
        $kw = (string) ($body['keyword'] ?? '');
        if (isset($body['category'])) { // Tìm KOC theo ngành (tab Tìm KOC & mời)
            $cat = $body['category'][0] ?? [];
            if (($cat['parent_category_id'] ?? '') !== '601450') { $out([], 36009004, 'bad category'); }
            if (($body['affiliate_data']['not_invited_l90_days'] ?? null) !== true) { $out([], 36009004, 'expected not_invited_l90_days'); }
            $exact = ($cat['child_category_id_list'] ?? []) === ['848648'];
            $page2 = ($q['page_token'] ?? '') === 'n2';
            if ($page2 && ($body['search_key'] ?? '') !== 'SK1') { $out([], 36009004, 'search_key required on page 2'); }
            $list = $page2 ? [['username' => 'da.dep.page2', 'nickname' => 'Trang 2', 'creator_open_id' => 'OPEN-P2', 'follower_count' => 3000]]
                : array_values(array_filter([
                    ['username' => 'bong.koc', 'nickname' => 'Bông KOC', 'creator_open_id' => 'OPEN-BONG', 'follower_count' => 45000, 'gmv' => $m('85000000'), 'avg_ec_video_view_count' => 12000,
                        'avatar' => ['url' => 'http://127.0.0.1:8092/img/av3.png'], 'creator_profile' => ['is_fast_growing' => true]],
                    ['username' => 'skin.mai', 'nickname' => 'Mai Skincare', 'creator_open_id' => 'OPEN-MAI', 'follower_count' => 8000],
                    $exact ? null : ['username' => 'son.moi.ha', 'nickname' => 'Hà Son Môi', 'creator_open_id' => 'OPEN-HA', 'follower_count' => 120000],
                ]));
            $out(['creators' => $list, 'next_page_token' => $page2 ? '' : 'n2', 'search_key' => 'SK1']);
        }
        $out(['creators' => $kw === 'beauty.linh' ? [
            ['username' => 'beauty.linh.fake', 'nickname' => 'Khác'],
            ['username' => 'beauty.linh', 'nickname' => 'Linh Beauty', 'avatar' => ['url' => 'http://127.0.0.1:8092/img/av2.png'], 'follower_count' => 250000,
                'gmv' => $m('1500000000'), 'video_gmv' => $m('900000000'), 'live_gmv' => $m('600000000'), 'avg_ec_video_view_count' => 42000,
                'units_sold_range' => ['minimum_amount' => 10000, 'maximum_amount' => 50000], 'creator_open_id' => 'OPEN-LINH',
                'creator_profile' => ['creator_bind_mcn_name' => 'MCN Sao', 'is_fast_growing' => true, 'creator_level' => 5]],
        ] : [], 'next_page_token' => '']);
    case '/affiliate_seller/202412/open_collaborations/search':
        if (($q['page_size'] ?? '') === '') { $out([], 36009004, 'page_size required'); }
        $out(['open_collaborations' => [['id' => 'OC1', 'status' => 'NORMAL', 'current_commission' => ['rate' => 1500], 'showcase_creator_count' => 15, 'content_creator_count' => 10,
            'product' => ['id' => 'AFP1', 'title' => 'Nước tẩy trang Q.P 300ml', 'main_image_url' => 'http://127.0.0.1:8092/img/p1.png', 'status' => 'LIVE', 'inventory' => 1274,
                'sale_price' => ['minimum_amount' => '120000', 'maximum_amount' => '120000', 'currency' => 'VND']]]],
            'next_page_token' => '', 'total_count' => 1]);
    case '/affiliate_seller/202507/sample_applications/SA1/review':
        if (!in_array($body['review_result'] ?? '', ['APPROVE', 'REJECT'], true) || (($body['review_result'] ?? '') === 'REJECT' && empty($body['reject_reason']))) { $out([], 36009004, 'bad review'); }
        $out([]);
    case '/affiliate_seller/202507/sample_applications/SA3/review':
        $out([], 16022020, "Permission Denied. You are not allowed to operate this 'agency sample request': seller has no permission to operate agency sample request.");
    case '/affiliate_seller/202508/target_collaborations/search':
        if (($body['collaboration_status'] ?? '') === '') { $out([], 36009004, 'collaboration_status required'); }
        $out(['target_collaborations' => [['id' => 'TC1', 'name' => 'Tết 2027 – Q.P', 'start_time' => time() - 86400, 'end_time' => time() + 30 * 86400,
            'create_time' => time() - 86400, 'creator_inivited_count' => 12, 'showcase_creator_count' => 5, 'content_creator_count' => 2, 'product_count' => 4,
            'free_sample_rule' => ['has_free_sample' => true]]], 'next_page_token' => '']);
    case '/finance/202507/orders/unsettled':
        if (($q['sort_field'] ?? '') === '') { $out([], 36009004, 'sort_field required'); }
        // 2 trang: F2 (ước tính) ở trang 1, F1 ở trang 2 (F1 sau đó có số quyết toán thật, không bị ghi đè)
        if (($q['page_token'] ?? '') === '') {
            $out(['transactions' => [$tx('F2', 'est_', 100000, 15000, 5000, 0, 80000) + ['id' => 'U2', 'unsettled_reason' => 'WAITING_FOR_PACKAGE_DELIVERY', 'estimated_settlement' => 'Delivered + 1 days'], ['type' => 'PLATFORM_PENALTY', 'adjustment_id' => 'A1', 'est_adjustment_amount' => '-5000']], 'next_page_token' => 'p2']);
        }
        $out(['transactions' => [$tx('F1', 'est_', 200000, 30000, 10000, 0, 160000) + ['id' => 'U1', 'unsettled_reason' => 'ORDER_DELIVERED_AND_AWAITING_SETTLEMENT', 'estimated_settlement' => (string) strtotime('tomorrow')]], 'next_page_token' => '', 'sum_est_settlement_amount' => '235000', 'total_count' => 3]);
    case '/product/202309/products/BTT1': // bông tẩy trang: ngành Làm đẹp (601450) › Chăm sóc da (848648)
        $out(['id' => 'BTT1', 'category_chains' => [
            ['id' => '601450', 'parent_id' => '0', 'local_name' => 'Làm đẹp & Chăm sóc cá nhân', 'is_leaf' => false],
            ['id' => '848648', 'parent_id' => '601450', 'local_name' => 'Chăm sóc da mặt', 'is_leaf' => false],
            ['id' => '999001', 'parent_id' => '848648', 'local_name' => 'Bông tẩy trang', 'is_leaf' => true]]]);
    case '/affiliate_seller/202612/target_collaborations/recommended_creators/query': // nhà sáng tạo TikTok gợi ý
        if (!in_array($q['page_size'] ?? '', ['20', '50', '100'], true) || ($body['products'][0]['product_id'] ?? '') === '') { $out([], 36009004, 'page_size / products required'); }
        $p2 = ($q['page_token'] ?? '') === 'r2';
        if ($p2 && ($body['recommend_key'] ?? '') !== 'RK1') { $out([], 36009004, 'recommend_key required'); }
        $cat = static fn (string $id, string $n) => ['id' => $id, 'name' => $n];
        $out(['creators' => $p2 ? [['username' => 'goi.y.p2', 'nickname' => 'Trang 2', 'creator_open_id' => 'OPEN-GP2', 'follower_count' => 9000, 'categories' => [$cat('601450', 'Làm đẹp & Chăm sóc cá nhân')]]] : [
            ['username' => 'goi.y.da', 'nickname' => 'Da Đẹp Mỗi Ngày', 'creator_open_id' => 'OPEN-GYD', 'follower_count' => 32000, 'gmv' => $m('42000000'), 'units_sold' => 1800,
                'avatar' => ['url' => 'http://127.0.0.1:8092/img/av4.png'], 'categories' => [$cat('601450', 'Làm đẹp & Chăm sóc cá nhân')], 'creator_profile' => ['creator_level' => 3, 'video_play_cnt_30d_med' => 7600],
                'recommend_reason' => 'Follower hay mua sản phẩm tẩy trang', 'video' => ['url' => 'https://www.tiktok.com/@goi.y.da/video/1', 'cover' => ''],
                'top_follower_demographics' => ['age_ranges' => ['AGE_RANGE_18_24'], 'major_gender' => ['gender' => 'FEMALE', 'percentage' => 8200]]],
            ['username' => 'goi.y.son', 'nickname' => 'Son Xinh', 'creator_open_id' => 'OPEN-GYS', 'follower_count' => 15000, 'categories' => [$cat('700001', 'Mỹ phẩm trang điểm')]],
            ['username' => 'goi.y.bep', 'nickname' => 'Bếp Nhà', 'creator_open_id' => 'OPEN-GYB', 'follower_count' => 50000, 'categories' => [$cat('600100', 'Đồ gia dụng')]],
            ['username' => 'bong.koc', 'nickname' => 'Bông KOC', 'creator_open_id' => 'OPEN-BONG', 'follower_count' => 45000, 'categories' => [$cat('601450', 'Làm đẹp')]],
        ], 'next_page_token' => $p2 ? '' : 'r2', 'recommend_key' => 'RK1']);
    case '/affiliate_seller/202607/creator_outreach/quota':
        $out(['data' => ['shop_id' => 'AF', 'quota_type' => 'period quota', 'quota_sum' => '300', 'quota_use' => '120', 'unlimited' => false, 'reached_max_follower_cnt' => '1000000', 'end_time' => (string) (time() + 3 * 86400)]]);
    case '/affiliate_seller/202508/target_collaborations':
        $ids = $body['creator_user_open_ids'] ?? [];
        if (($body['name'] ?? '') === '' || (int) ($body['end_time'] ?? 0) <= time() || !$ids || count($ids) > 50) { $out([], 36009004, 'bad target collaboration'); }
        if (($body['products'][0]['target_commission_rate'] ?? 0) < 100 || !is_string($body['end_time'])) { $out([], 36009004, 'bad commission / end_time'); }
        if (!array_filter($body['seller_contact_info'] ?? []) || !isset($body['free_sample_rule']['has_free_sample'], $body['free_sample_rule']['is_sample_approval_exempt'])) { $out([], 36009004, 'contact / sample rule required'); }
        if (in_array('OPEN-HA', $ids, true)) { $out([], 16024019, 'in sufficient quota to create invitation'); }
        file_put_contents(sys_get_temp_dir() . '/ka_mock_invite.json', json_encode($body));
        $out(['target_collaboration' => ['id' => 'TCNEW' . count($ids)]]);
    case '/product/202309/products/IP1':
        $img = static fn (string $n) => ['urls' => ['http://127.0.0.1:8092/img/' . $n . '.png?x-expires=1'], 'thumb_urls' => ['http://127.0.0.1:8092/img/t.png']];
        $out(['id' => 'IP1', 'main_images' => [$img('main')], 'skus' => [
            ['id' => 'IK1', 'seller_sku' => 'IMG-1', 'sales_attributes' => [['name' => 'Loại', 'value_name' => 'Gói', 'sku_img' => $img('goi')]]],
            ['id' => 'IK2', 'seller_sku' => 'IMG-2', 'sales_attributes' => [['name' => 'Loại', 'value_name' => 'Hộp']]],
        ]]);
    // ---- In đơn sàn: đơn chờ giao (lọc theo order_status), kho, chuẩn bị hàng, nhãn PDF ----
    case '/logistics/202309/warehouses':
        $out(['warehouses' => [['id' => 'W1', 'name' => 'Kho Bình Tân', 'type' => 'SALES_WAREHOUSE'], ['id' => 'W2', 'name' => 'Kho Hà Nội', 'type' => 'SALES_WAREHOUSE']]]);
    case '/fulfillment/202309/packages/search':
        $out(['packages' => [], 'next_page_token' => '', 'total_count' => 0]);
    case '/fulfillment/202309/packages/ship':
        file_put_contents('/tmp/ka_mock_ship.json', json_encode($body) . "\n", FILE_APPEND);
        $errs = [];
        foreach ($body['packages'] ?? [] as $p) {
            if ($p['id'] === 'PK3') { $errs[] = ['code' => 21011001, 'message' => 'package status not allowed', 'detail' => ['package_id' => 'PK3']]; }
        }
        $out($errs ? ['errors' => $errs] : []);
    case '/order/202309/orders/search': // đối chiếu: TikTok có 2 đơn hôm qua (CK1, CK2)
        $all = [['id' => 'CK1', 'status' => 'COMPLETED', 'create_time' => strtotime('yesterday 10:00'), 'payment' => ['original_total_product_price' => '50000', 'seller_discount' => '0', 'platform_discount' => '0', 'total_amount' => '50000'], 'line_items' => []],
            ['id' => 'CK2', 'status' => 'COMPLETED', 'create_time' => strtotime('yesterday 11:00'), 'payment' => ['original_total_product_price' => '60000', 'seller_discount' => '0', 'platform_discount' => '0', 'total_amount' => '60000'], 'line_items' => []]];
        if (isset($body['order_status'])) {
            $list = ($q['shop_cipher'] ?? '') === 'cph-in' ? array_values(array_filter(require __DIR__ . '/fixtures/ship_orders.php', static fn ($o) => $o['status'] === $body['order_status'])) : [];
            $p2 = ($q['page_token'] ?? '') === 's2'; // 2 trang
            $out(['orders' => $p2 ? array_slice($list, 2) : array_slice($list, 0, 2), 'total_count' => count($list), 'next_page_token' => !$p2 && count($list) > 2 ? 's2' : '']);
        }
        $in = array_values(array_filter($all, static fn ($o) => $o['create_time'] >= (int) ($body['create_time_ge'] ?? 0) && $o['create_time'] < (int) ($body['create_time_lt'] ?? PHP_INT_MAX)));
        $out(['orders' => array_slice($in, 0, (int) ($q['page_size'] ?? 100)), 'total_count' => count($in), 'next_page_token' => '']);
    case '/order/202309/orders': // chi tiết đơn (lấy GMV): G3 coi như TikTok không trả
        if (($q['ids'] ?? '') === 'SO2') { // đơn mẫu: 2 đơn vị hàng, shop sẵn sàng giao 2 giờ trước, ĐVVC lấy 1 giờ trước
            $out(['orders' => [['id' => 'SO2', 'status' => 'IN_TRANSIT', 'create_time' => time() - 3 * 3600, 'rts_time' => time() - 2 * 3600, 'collection_time' => time() - 3600,
                'line_items' => [['sku_id' => 'K1', 'product_name' => 'Bông tẩy trang'], ['sku_id' => 'K1', 'product_name' => 'Bông tẩy trang']]]]]);
        }
        $out(['orders' => array_values(array_map(static fn ($id) => ['id' => $id, 'status' => 'COMPLETED', 'payment' => ['original_total_product_price' => '100000', 'seller_discount' => '10000', 'platform_discount' => '5000', 'total_amount' => '85000']],
            array_filter(explode(',', (string) ($q['ids'] ?? '')), static fn ($id) => $id !== 'G3')))]);
    // ---- Flash sale (Promotion API) ---- lưu trạng thái trong tệp tạm
    case '/promotion/202309/activities':
        if (($body['activity_type'] ?? '') !== 'FLASHSALE' || ($body['product_level'] ?? '') !== 'VARIATION' || $body['begin_time'] <= time() || mb_strlen($body['title']) > 50) { $out([], 36009004, 'invalid activity'); }
        $db = json_decode((string) @file_get_contents('/tmp/ka_mock_flash.json'), true) ?: [];
        $id = (string) (7000 + count($db));
        $db[$id] = ['id' => $id, 'status' => 'NOT_START', 'update_time' => 1798529000123, 'products' => []] + $body;
        file_put_contents('/tmp/ka_mock_flash.json', json_encode($db));
        $out(['activity_id' => $id]);
    case '/promotion/202309/activities/search':
        $db = json_decode((string) @file_get_contents('/tmp/ka_mock_flash.json'), true) ?: [];
        $out(['activities' => array_values(array_map(static function ($a) { unset($a['products']); return $a; }, $db)), 'next_page_token' => '', 'total_count' => count($db)]);
    case '/finance/202309/statements':
        $out(['statements' => [['id' => 'ST1', 'statement_time' => time() - 3600, 'payment_time' => time() - 3600, 'payment_status' => 'SETTLED', 'revenue_amount' => '200000', 'fee_amount' => '-52000', 'shipping_cost_amount' => '-8000', 'adjustment_amount' => '0', 'settlement_amount' => '140000'],
            ['id' => 'ADS1', 'statement_time' => time() - 3000, 'payment_time' => time() - 3000, 'payment_status' => 'SETTLED', 'revenue_amount' => '0', 'fee_amount' => '0', 'shipping_cost_amount' => '0', 'adjustment_amount' => '-30000', 'settlement_amount' => '-30000']], 'next_page_token' => '']);
    case '/finance/202309/withdrawals':
        if (($q['types'] ?? '') === '') { $out([], 36009004, 'types required'); }
        $out(['withdrawals' => [['id' => 'W1', 'type' => 'WITHDRAW', 'amount' => '50000', 'status' => 'SUCCESS', 'create_time' => time() - 600], ['id' => 'W0', 'type' => 'SETTLE', 'amount' => '140000', 'status' => 'SUCCESS', 'create_time' => time() - 3500]], 'next_page_token' => '']);
    case '/finance/202501/statements/ADS1/statement_transactions':
        $out(['transactions' => [['id' => 'T9', 'type' => 'GMV_PAYMENT_FOR_TIKTOK_ADS', 'adjustment_id' => 'A9', 'adjustment_amount' => '-30000', 'settlement_amount' => '-30000']], 'next_page_token' => '']);
    case '/finance/202501/statements/ST1/statement_transactions':
        $out(['transactions' => [$tx('F1', '', 200000, 40000, 12000, 8000, 140000) + ['revenue_breakdown' => ['subtotal_before_discount_amount' => '260000', 'seller_discount_amount' => '-20000', 'refund_subtotal_before_discount_amount' => '-50000', 'seller_discount_refund_amount' => '10000']]], 'next_page_token' => '']);
}
if (preg_match('~^/fulfillment/202309/packages/(\w+)/shipping_documents$~', $path, $mm)) {
    if (!in_array($q['document_type'] ?? '', ['SHIPPING_LABEL', 'SHIPPING_LABEL_AND_PACKING_SLIP'], true) || !in_array($q['document_size'] ?? '', ['A6', 'A5'], true)) { $out([], 36009004, 'document_type / document_size invalid'); }
    $out(['doc_url' => 'http://127.0.0.1:8092/img-nhan/' . $mm[1] . '.pdf', 'tracking_number' => 'VN' . $mm[1]]);
}
if (preg_match('~^/promotion/202309/activities/(\d+)(/products|/deactivate)?$~', $path, $mm)) {
    $db = json_decode((string) @file_get_contents('/tmp/ka_mock_flash.json'), true) ?: [];
    $a = $db[$mm[1]] ?? null;
    if (!$a) { $out([], 40404, 'no activity'); }
    if (($mm[2] ?? '') === '/products' && $_SERVER['REQUEST_METHOD'] === 'PUT') {
        foreach ($body['products'] as $p) {
            foreach ($p['skus'] as $s) {
                if ((int) $s['activity_price_amount'] > 200000) { $out([], 36009004, 'price must be lower than the lowest price in 30 days'); }
                if ($p['quantity_limit'] !== -1 || $s['quantity_limit'] === 0) { $out([], 36009004, 'quantity_limit invalid'); }
            }
        }
        $a['products'] = $body['products'];
        $a['update_time'] += 1000;
    } elseif (($mm[2] ?? '') === '/deactivate') {
        $a['status'] = 'DEACTIVATED';
        $a['update_time'] += 1000;
    } else {
        $a['products'] = array_map(static fn ($p) => ['skus' => array_map(static fn ($s) => $s + ['activity_price' => $m($s['activity_price_amount'])], $p['skus'])] + $p, $a['products']);
        $out(['activity_id' => $a['id']] + $a);
    }
    $db[$mm[1]] = $a;
    file_put_contents('/tmp/ka_mock_flash.json', json_encode($db));
    $out(['activity_id' => $a['id'], 'status' => $a['status']]);
}
$out([], 40404, 'unknown path ' . $path);

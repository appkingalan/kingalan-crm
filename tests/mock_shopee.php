<?php
// Máy chủ Shopee Open Platform giả cho kiểm thử: kiểm tra chữ ký, trả dữ liệu mẫu. Chạy: php -S 127.0.0.1:8093 tests/mock_shopee.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
parse_str($_SERVER['QUERY_STRING'] ?? '', $q);
$base = '12345' . $path . ($q['timestamp'] ?? '') . ($q['access_token'] ?? '') . ($q['shop_id'] ?? '');
header('Content-Type: application/json');
$out = static function (array $r): never { echo json_encode(['error' => '', 'message' => '', 'request_id' => 'r'] + $r); exit; };
if (!hash_equals(hash_hmac('sha256', $base, 'testkey'), (string) ($q['sign'] ?? ''))) {
    echo json_encode(['error' => 'error_sign', 'message' => 'Wrong sign']);
    exit;
}
$body = json_decode((string) file_get_contents('php://input'), true) ?: [];
file_put_contents('/tmp/ka_mock_shopee.log', $path . ' ' . ($_SERVER['QUERY_STRING'] ?? '') . ' ' . json_encode($body) . "\n", FILE_APPEND);
$t = strtotime('today 09:30');
$item = static fn ($iid, $mid, $name, $model, $sku, $qty, $price) => ['item_id' => $iid, 'model_id' => $mid, 'item_name' => $name, 'model_name' => $model,
    'model_sku' => $sku, 'item_sku' => '', 'model_quantity_purchased' => $qty, 'model_discounted_price' => $price];
$orders = [
    'SO1' => ['COMPLETED', [$item(101, 1011, 'Bông tẩy trang Q.P', 'Combo 2 hộp', 'QP-BONG-2H', 1, 80000)]],
    'SO2' => ['COMPLETED', [$item(101, 1011, 'Bông tẩy trang Q.P', 'Combo 2 hộp', 'QP-BONG-2H', 1, 80000)]],
    'SO3' => ['READY_TO_SHIP', [$item(102, 0, 'Serum Hana', '', 'SP-HANA', 1, 200000)]],
    'SP5' => ['PROCESSED', [$item(102, 0, 'Serum Hana', '', 'SP-HANA', 2, 200000)]],
    'SO4' => ['CANCELLED', [$item(102, 0, 'Serum Hana', '', 'SP-HANA', 1, 200000)]],
];
// Như Shopee thật: mã lạ trong campaign_id_list làm hỏng cả lô, mỗi lần chỉ báo 1 mã
if (str_contains($path, '/ads/get_product_campaign_')) {
    foreach (['9004', '9005'] as $x) {
        if (in_array($x, explode(',', (string) ($q['campaign_id_list'] ?? '')), true)) {
            echo json_encode(['error' => 'error_param', 'message' => "Wrong parameters. campaign_id_list: has invalid product ads campaign ids- $x;"]);
            exit;
        }
    }
}
switch ($path) {
    // ---- Seller Chat ----
    case '/api/v2/sellerchat/get_conversation_list':
        $out(['response' => ['page_result' => ['page_size' => 50, 'more' => false, 'next_cursor' => ['next_message_time_nano' => '0', 'conversation_id' => '0']], 'conversations' => [
            ['conversation_id' => '9001', 'to_id' => 555, 'to_name' => 'thuy_shopee', 'to_avatar' => 'vn-11134233-abc', 'shop_id' => 777, 'unread_count' => 1,
                'latest_message_id' => 'SM3', 'latest_message_type' => 'text', 'latest_message_content' => ['text' => 'Còn hàng không shop?'], 'latest_message_from_id' => 555,
                'last_message_timestamp' => (time() - 300) * 1000000000],
        ]]]);
    case '/api/v2/sellerchat/get_message':
        $out(['response' => ['page_result' => ['page_size' => 25, 'next_offset' => ''], 'messages' => [
            ['message_id' => 'SM3', 'from_id' => 555, 'to_id' => 888, 'from_shop_id' => 0, 'to_shop_id' => 777, 'message_type' => 'text', 'content' => ['text' => 'Còn hàng không shop?'], 'conversation_id' => '9001', 'created_timestamp' => time() - 300],
            ['message_id' => 'SM2', 'from_id' => 555, 'to_id' => 888, 'message_type' => 'item', 'content' => ['shop_id' => 777, 'item_id' => 101], 'conversation_id' => '9001', 'created_timestamp' => time() - 400],
            ['message_id' => 'SM1', 'from_id' => 888, 'to_id' => 555, 'from_shop_id' => 777, 'message_type' => 'image', 'content' => ['url' => 'https://cf.shopee.vn/file/xyz'], 'conversation_id' => '9001', 'created_timestamp' => time() - 500],
        ]]]);
    case '/api/v2/sellerchat/send_message':
        $out(['response' => ['message_id' => 'SSENT1', 'to_id' => $body['to_id'] ?? 0, 'message_type' => 'text', 'content' => $body['content'] ?? []]]);
    case '/api/v2/sellerchat/read_conversation':
        $out(['response' => []]);
    // ---- Tình trạng tài khoản ---- (shop 781: chưa có quyền; shop 782: thiếu phần điểm phạt)
    case '/api/v2/account_health/get_shop_performance':
        if ($q['shop_id'] === '781') { echo json_encode(['error' => 'error_no_permission', 'message' => 'no permission']); exit; }
        $mt = static fn ($id, $type, $cur, $last, $unit, $cmp, $target) => ['metric_id' => $id, 'metric_type' => $type, 'parent_metric_id' => 0, 'metric_name' => 'M' . $id, 'current_period' => $cur, 'last_period' => $last, 'unit' => $unit, 'target' => ['value' => $target, 'comparator' => $cmp]];
        $out(['response' => ['overall_performance' => ['rating' => 2, 'fulfillment_failed' => 1], 'metric_list' => [
            $mt(3, 1, 12.5, 8, 2, '<', 10), $mt(1, 1, 3.2, 4, 2, '<', 10), $mt(52, 2, 0, 0, 1, '<=', 0), $mt(11, 3, 91, 88, 2, '>=', 80), $mt(9999, 3, null, null, 1, '<', 5)]]]);
    case '/api/v2/account_health/get_penalty_point_history':
        if ($q['shop_id'] === '782') { echo json_encode(['error' => 'error_server', 'message' => 'busy']); exit; }
        $out(['response' => ['total_count' => 101, 'penalty_point_list' => (int) $q['page_no'] === 1 ? array_merge([['issue_time' => $t, 'latest_point_num' => 1, 'original_point_num' => 2, 'reference_id' => 1, 'violation_type' => 6]], array_fill(0, 99, ['issue_time' => $t, 'latest_point_num' => 0, 'original_point_num' => 0, 'violation_type' => 9])) : [['issue_time' => $t, 'latest_point_num' => 2, 'original_point_num' => 2, 'violation_type' => 77]]]]);
    case '/api/v2/account_health/get_punishment_history':
        $out(['response' => ['total_count' => 1, 'punishment_list' => $q['punishment_status'] === '1' ? [['issue_time' => $t, 'start_time' => $t, 'end_time' => $t + 28 * 86400, 'punishment_type' => 107, 'reason' => 1]] : []]]);
    case '/api/v2/account_health/get_late_orders':
        $out(['response' => ['total_count' => 1, 'late_order_list' => [['order_sn' => 'SOTRE1', 'shipping_deadline' => $t - 2 * 86400, 'late_by_days' => 2]]]]);
    case '/api/v2/account_health/get_listings_with_issues':
        $out(['response' => ['total_count' => 1, 'listing_list' => [['item_id' => 101, 'reason' => 5]]]]);
    // ---- Flash sale của shop ----
    case '/api/v2/shop_flash_sale/get_time_slot_id':
        $out(['response' => [['timeslot_id' => 5001, 'start_time' => strtotime('tomorrow 12:00'), 'end_time' => strtotime('tomorrow 18:00')], ['timeslot_id' => 5002, 'start_time' => strtotime('tomorrow 18:00'), 'end_time' => strtotime('tomorrow 21:00')]]]);
    case '/api/v2/shop_flash_sale/get_item_criteria':
        $out(['response' => ['criteria' => [['criteria_id' => 7, 'min_product_rating' => 4, 'min_likes' => -1, 'must_not_pre_order' => true, 'min_order_total' => -1, 'max_days_to_ship' => -1, 'min_repetition_day' => -1, 'min_promo_stock' => 5, 'max_promo_stock' => 1000, 'min_discount' => 5, 'max_discount' => 90, 'min_discount_price' => 100000000, 'max_discount_price' => -1, 'need_lowest_price' => true], ['criteria_id' => 8, 'min_discount' => 50]],
            'pair_ids' => [['criteria_id' => 7, 'category_list' => [['category_id' => 0, 'name' => 'All', 'parent_id' => 0]]]], 'overlap_block_category_ids' => []]]);
    case '/api/v2/shop_flash_sale/create_shop_flash_sale':
        $out(['response' => ['timeslot_id' => $body['timeslot_id'], 'flash_sale_id' => 8001, 'status' => 1]]);
    case '/api/v2/shop_flash_sale/add_shop_flash_sale_items':
        $bad = [];
        foreach ($body['items'] as $i) {
            foreach ($i['models'] ?? [['model_id' => 0, 'stock' => $i['item_stock'] ?? 0]] as $mo) {
                if ($mo['stock'] < 2) { $bad[] = ['item_id' => $i['item_id'], 'model_id' => $mo['model_id'], 'err_code' => 1, 'err_msg' => 'unqualified', 'unqualified_conditions' => [['unqualified_code' => 1, 'unqualified_msg' => 'Promo stock too low']]]; }
            }
        }
        $out(['response' => ['failed_items' => $bad]]);
    case '/api/v2/shop_flash_sale/get_shop_flash_sale_list':
        $out(['response' => ['total_count' => 1, 'flash_sale_list' => (int) $q['type'] === 1 ? [['timeslot_id' => 5001, 'flash_sale_id' => 8001, 'status' => 1, 'start_time' => strtotime('tomorrow 12:00'), 'end_time' => strtotime('tomorrow 18:00'), 'type' => 1]] : []]]);
    case '/api/v2/shop_flash_sale/get_shop_flash_sale_items':
        $out(['response' => ['total_count' => 1, 'models' => [['item_id' => 101, 'model_id' => 1011, 'input_promotion_price' => 70000, 'campaign_stock' => 2, 'purchase_limit' => 1, 'status' => 1]], 'item_info' => [['item_id' => 101, 'item_name' => 'Bông']]]]);
    case '/api/v2/shop_flash_sale/delete_shop_flash_sale':
        $out(['response' => ['flash_sale_id' => $body['flash_sale_id'], 'status' => 0]]);
    case '/api/v2/auth/access_token/get':
        $out(['access_token' => 'new-tok', 'refresh_token' => 'new-ref', 'expire_in' => 14400]);
    case '/api/v2/ams/get_conversion_report':
        if ($q['access_token'] === 'no-ams') { echo json_encode(['error' => 'error_permission', 'message' => 'No permission to current api.']); exit; }
        if ($q['place_order_time_end'] - $q['place_order_time_start'] > 90 * 86400 || $q['page_no'] * $q['page_size'] > 10000) { echo json_encode(['error' => 'error_param', 'message' => 'range']); exit; }
        $in = $t >= $q['place_order_time_start'] && $t <= $q['place_order_time_end'];
        $out(['response' => ['list' => $in ? [['order_sn' => 'SO1', 'affiliate_username' => 'koc_linh', 'affiliate_name' => 'Linh Review', 'affiliate_id' => 5, 'channel' => 'ShopeeVideo',
            'items' => [['item_id' => 101, 'model_id' => 1011, 'purchase_value' => '8000000', 'item_brand_commission' => '800000']]]] : [], 'total_count' => $in ? 1 : 0, 'has_more' => false]]);
    case '/api/v2/order/get_order_list':
        if (isset($q['order_status'])) { // In đơn sàn: hỏi theo trạng thái, tối đa 15 ngày
            if ($q['time_to'] - $q['time_from'] > 15 * 86400) { echo json_encode(['error' => 'error_param', 'message' => 'time range too long']); exit; }
            $now = $q['time_to'] >= time() - 3600;
            $out(['response' => ['order_list' => $now ? [['order_sn' => $q['order_status'] === 'PROCESSED' ? 'SP5' : 'SO3']] : [], 'more' => false, 'next_cursor' => '']]);
        }
        $out(['response' => ['order_list' => array_map(static fn ($sn) => ['order_sn' => $sn], array_values(array_diff(array_keys($orders), ['SP5']))), 'more' => false, 'next_cursor' => '']]);
    case '/api/v2/order/get_order_detail':
        $list = [];
        foreach (explode(',', (string) $q['order_sn_list']) as $sn) {
            [$st, $items] = $orders[$sn];
            $list[] = ['order_sn' => $sn, 'order_status' => $st, 'currency' => 'VND', 'buyer_username' => 'khach_' . $sn, 'create_time' => $t, 'update_time' => $t,
                'pay_time' => $t, 'shipping_carrier' => 'SPX', 'item_list' => $items, 'package_list' => [['package_number' => 'PN' . $sn, 'shipping_carrier' => 'SPX', 'item_list' => array_map(static fn ($i) => ['item_id' => $i['item_id'], 'model_id' => $i['model_id'], 'model_quantity' => $i['model_quantity_purchased'], 'product_location_id' => 'VNZ1'], $items)]],
                'total_amount' => array_sum(array_map(static fn ($i) => $i['model_discounted_price'] * $i['model_quantity_purchased'], $items))];
        }
        $out(['response' => ['order_list' => $list]]);
    case '/api/v2/shop/get_warehouse_detail':
        $out(['response' => [['warehouse_id' => 1, 'warehouse_name' => 'Kho Shopee HCM', 'location_id' => 'VNZ1']]]);
    case '/api/v2/logistics/get_tracking_number':
        $out(['response' => ['tracking_number' => 'SPX' . $q['order_sn']]]);
    case '/api/v2/logistics/get_shipping_document_parameter':
        $out(['response' => ['result_list' => [['order_sn' => $body['order_list'][0]['order_sn'], 'suggest_shipping_document_type' => 'NORMAL_AIR_WAYBILL', 'selectable_shipping_document_type' => ['NORMAL_AIR_WAYBILL', 'THERMAL_AIR_WAYBILL']]]]]);
    case '/api/v2/logistics/create_shipping_document':
        $o = $body['order_list'][0];
        $out(['response' => ['result_list' => [($o['tracking_number'] ?? '') !== '' && $o['shipping_document_type'] === 'THERMAL_AIR_WAYBILL' ? ['order_sn' => $o['order_sn']] : ['order_sn' => $o['order_sn'], 'fail_error' => 'x', 'fail_message' => 'bad request']]]]);
    case '/api/v2/logistics/get_shipping_document_result':
        $out(['response' => ['result_list' => [['order_sn' => $body['order_list'][0]['order_sn'], 'status' => 'READY']]]]);
    case '/api/v2/logistics/download_shipping_document':
        header('Content-Type: application/pdf');
        echo "%PDF-1.4\n% nhan " . $body['order_list'][0]['order_sn'] . ' ' . $body['order_list'][0]['package_number'];
        exit;
    case '/api/v2/product/get_item_list':
        $out(['response' => ['item' => [['item_id' => 101], ['item_id' => 102]], 'has_next_page' => false, 'total_count' => 2]]);
    case '/api/v2/product/get_item_base_info':
        $out(['response' => ['item_list' => [
            ['item_id' => 101, 'item_name' => 'Bông tẩy trang Q.P Cosmétique', 'item_status' => 'NORMAL', 'has_model' => true, 'update_time' => $t],
            ['item_id' => 102, 'item_name' => 'Serum Hana', 'item_sku' => 'SP-HANA', 'item_status' => 'NORMAL', 'has_model' => false, 'update_time' => $t,
                'price_info' => [['current_price' => 200000, 'currency' => 'VND']], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 7]]],
        ]]]);
    case '/api/v2/product/get_model_list':
        $out(['response' => ['tier_variation' => [['name' => 'Loại', 'option_list' => [['option' => '1 hộp'], ['option' => 'Combo 2 hộp']]]],
            'model' => [
                ['model_id' => 1010, 'model_sku' => 'QP-BONG-1H', 'tier_index' => [0], 'price_info' => [['current_price' => 45000, 'original_price' => 60000]], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 50]]],
                ['model_id' => 1011, 'model_sku' => 'QP-BONG-2H', 'tier_index' => [1], 'price_info' => [['current_price' => 80000]], 'stock_info_v2' => ['summary_info' => ['total_available_stock' => 3]]],
            ]]]);
    case '/api/v2/product/get_item_extra_info':
        $out(['response' => ['item_list' => [['item_id' => 101, 'sale' => 320, 'views' => 9100, 'likes' => 45, 'rating_star' => 4.9, 'comment_count' => 88]]]]);
    case '/api/v2/product/update_price':
    case '/api/v2/product/update_stock':
        file_put_contents('/tmp/ka_mock_products.json', json_encode($body) . "\n", FILE_APPEND);
        $out(['response' => ['failure_list' => ($body['stock_list'][0]['model_id'] ?? 0) === 1011 ? [['model_id' => 1011, 'failed_reason' => 'stock below reserved promotion stock']] : [], 'success_list' => []]]);
    case '/api/v2/payment/get_wallet_transaction_list':
        if ((int) $_GET['create_time_to'] - (int) $_GET['create_time_from'] > 15 * 86400) { echo json_encode(['error' => 'error_param', 'message' => 'max 15 days']); exit; }
        $rows = array_values(array_filter([
            ['transaction_id' => 9002, 'transaction_type' => 'WITHDRAWAL_CREATED', 'status' => 'COMPLETED', 'amount' => -20000, 'current_balance' => 340000, 'order_sn' => '', 'create_time' => strtotime('today') - 40000],
            ['transaction_id' => 9001, 'transaction_type' => 'ESCROW_VERIFIED_ADD', 'status' => 'COMPLETED', 'amount' => 60000, 'current_balance' => 360000, 'order_sn' => 'SO1', 'create_time' => strtotime('today') - 50000],
        ], static fn ($r) => $r['create_time'] >= (int) $_GET['create_time_from'] && $r['create_time'] < (int) $_GET['create_time_to']));
        $out(['response' => ['transaction_list' => $rows, 'more' => false]]);
    case '/api/v2/payment/get_escrow_detail_batch':
        $rows = [];
        foreach ($body['order_sn_list'] ?? [] as $sn) {
            $rows[] = ['escrow_detail' => ['order_sn' => $sn, 'order_income' => [
                'escrow_amount' => $sn === 'SO3' ? 150000 : 60000, 'buyer_total_amount' => $sn === 'SO3' ? 200000 : 80000,
                'commission_fee' => 8000, 'service_fee' => 4000, 'seller_transaction_fee' => 3000, 'order_ams_commission_fee' => 5000,
                'actual_shipping_fee' => 30000, 'shopee_shipping_rebate' => 20000, 'buyer_paid_shipping_fee' => 10000]]];
        }
        $out(['response' => $rows]);
    case '/api/v2/ads/get_product_level_campaign_id_list':
        $out(['response' => ['shop_id' => 777, 'has_next_page' => false, 'campaign_list' => [['ad_type' => 'auto', 'campaign_id' => 9001], ['ad_type' => 'manual', 'campaign_id' => 9002], ['ad_type' => 'manual', 'campaign_id' => 9003], ['ad_type' => 'manual', 'campaign_id' => 9004], ['ad_type' => 'manual', 'campaign_id' => 9005]]]]);
    case '/api/v2/ads/get_product_level_campaign_setting_info':
        $out(['response' => ['shop_id' => 777, 'campaign_list' => [
            ['campaign_id' => 9001, 'common_info' => ['ad_type' => 'auto', 'ad_name' => 'QC Bông combo', 'campaign_status' => 'ongoing', 'bidding_method' => 'auto', 'campaign_budget' => 500000, 'item_id_list' => [101]], 'auto_bidding_info' => ['roas_target' => 6]],
            ['campaign_id' => 9002, 'common_info' => ['ad_type' => 'manual', 'ad_name' => 'QC Serum Hana', 'campaign_status' => 'ongoing', 'bidding_method' => 'manual', 'campaign_budget' => 300000, 'item_id_list' => [102]]],
            ['campaign_id' => 9003, 'common_info' => ['ad_type' => 'manual', 'ad_name' => 'QC cũ đã dừng', 'campaign_status' => 'paused', 'campaign_budget' => 0, 'item_id_list' => [102]]],
        ]]]);
    case '/api/v2/ads/get_product_campaign_daily_performance':
        $d = date('d-m-Y');
        $out(['response' => [['shop_id' => 777, 'campaign_list' => [
            ['campaign_id' => 9001, 'metrics_list' => [['date' => $d, 'expense' => 20000, 'broad_gmv' => 240000, 'broad_order' => 3]]],
            ['campaign_id' => 9002, 'metrics_list' => [['date' => $d, 'expense' => 150000, 'broad_gmv' => 200000, 'broad_order' => 1]]],
        ]]]]);
    case '/api/v2/ads/get_product_campaign_hourly_performance':
        $isToday = ($q['performance_date'] ?? '') === date('d-m-Y');
        $out(['response' => [['shop_id' => 777, 'campaign_list' => $isToday ? [
            ['campaign_id' => 9001, 'metrics_list' => [['hour' => 9, 'expense' => 20000, 'broad_gmv' => 240000, 'broad_order' => 3]]],
            ['campaign_id' => 9002, 'metrics_list' => [['hour' => 9, 'expense' => 150000, 'broad_gmv' => 200000, 'broad_order' => 1]]],
        ] : []]]]);
    case '/api/v2/ads/edit_auto_product_ads':
    case '/api/v2/ads/edit_manual_product_ads':
        $out(['response' => [['campaign_id' => $body['campaign_id'] ?? 0]]]);
}
echo json_encode(['error' => 'not_found', 'message' => $path]);

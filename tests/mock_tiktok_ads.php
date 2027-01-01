<?php
// Máy chủ giả TikTok Marketing API cho kiểm thử: php -S 127.0.0.1:8091 tests/mock_tiktok_ads.php
// Ghi lại các lệnh sửa vào /tmp/ka_mock_ads.log để test kiểm tra.
header('Content-Type: application/json');
$path = preg_replace('#^/open_api/v1\.3#', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$body = json_decode((string) file_get_contents('php://input'), true) ?: [];
$q = $_GET;
$out = static function (array $data, int $code = 0, string $msg = 'OK'): never { echo json_encode(['code' => $code, 'message' => $msg, 'data' => $data]); exit; };
$tokenOk = ($_SERVER['HTTP_ACCESS_TOKEN'] ?? '') === 'tok-123';
if ($path === '/oauth2/access_token/') {
    if (($body['auth_code'] ?? '') !== 'good-code' || ($body['secret'] ?? '') !== 'test-secret') { $out([], 40002, 'invalid auth_code'); }
    $out(['access_token' => 'tok-123', 'advertiser_ids' => ['7360194885250727937'], 'scope' => [1, 2]]);
}
if (!$tokenOk) { $out([], 40105, 'Access token is invalid'); }
$today = date('Y-m-d');
switch ($path) {
    case '/advertiser/info/':
        $out(['list' => [['advertiser_id' => '7360194885250727937', 'name' => 'QC Q.P Cosmetique', 'currency' => 'USD', 'timezone' => 'Asia/Ho_Chi_Minh']]]);
    case '/gmv_max/store/list/':
        $out(['store_list' => [['store_id' => '7494000000000001', 'store_name' => 'Q.P Cosmétique', 'store_authorized_bc_id' => 'BC1']]]);
    case '/store/product/get/':
        $out(['store_products' => [
            ['item_group_id' => 'P1', 'title' => 'Serum Hana Heal 20ml', 'product_image_url' => '', 'min_price' => '5', 'max_price' => '5', 'historical_sales' => 900, 'status' => 'AVAILABLE', 'gmv_max_ads_status' => 'OCCUPIED'],
            ['item_group_id' => 'P8', 'title' => 'Sản phẩm hết hàng test', 'product_image_url' => '', 'min_price' => '1', 'max_price' => '1', 'historical_sales' => 10, 'status' => 'AVAILABLE', 'gmv_max_ads_status' => 'UNOCCUPIED'],
            ['item_group_id' => 'P9', 'title' => 'Bông tẩy trang gói lẻ', 'product_image_url' => '', 'min_price' => '1', 'max_price' => '2', 'historical_sales' => 5000, 'status' => 'AVAILABLE', 'gmv_max_ads_status' => 'UNOCCUPIED'],
        ], 'page_info' => ['page' => 1, 'total_page' => 1]]);
    case '/gmv_max/identity/get/':
        $out(['identity_list' => [
            ['identity_id' => 'ID1', 'identity_type' => 'TT_USER', 'display_name' => 'Q.P Official', 'user_name' => 'qp.official', 'product_gmv_max_available' => true, 'live_gmv_max_available' => true],
            ['identity_id' => 'ID2', 'identity_type' => 'BC_AUTH_TT', 'identity_authorized_bc_id' => 'BC1', 'display_name' => 'Hana Review', 'user_name' => 'hana.review', 'product_gmv_max_available' => true, 'live_gmv_max_available' => false],
        ]]);
    case '/gmv_max/video/get/':
        if (empty($q['identity_list']) || $q['sort_field'] !== 'POST_TIME') { $out([], 40002, 'identity_list required'); }
        $out(['item_list' => json_decode($q['spu_id_list'], true) === ['P9'] ? [['item_id' => '7590000000000000001', 'text' => 'Sợi mịn chưa có đơn', 'spu_id_list' => ['P9'], 'identity_info' => ['user_name' => 'qp.official']]] : [], 'page_info' => ['page' => 1, 'total_page' => 1]]);
    case '/gmv_max/bid/recommend/':
        $out(['roas_bid' => 9.5, 'budget' => 40]);
    case '/campaign/gmv_max/create/':
        file_put_contents('/tmp/ka_mock_ads.log', $path . ' ' . json_encode($body) . "\n", FILE_APPEND);
        $out(['campaign_id' => '1899000000000001', 'campaign_name' => $body['campaign_name'] ?? '']);
    case '/gmv_max/campaign/get/':
        $f = json_decode($q['filtering'] ?? '{}', true);
        if (empty($f['gmv_max_promotion_types'])) { $out([], 40002, 'filtering required'); }
        if (is_file('/tmp/ka_mock_nolist')) { $out([], 40001, 'No permission to operate this API'); }
        $out(['list' => [
            ['campaign_id' => '1880085452773394', 'campaign_name' => 'Hana_2610', 'operation_status' => 'ENABLE', 'secondary_status' => 'CAMPAIGN_STATUS_ENABLE', 'gmv_max_promotion_type' => 'PRODUCT_GMV_MAX'],
            ['campaign_id' => '1865786474782033', 'campaign_name' => 'Sp lẻ - 2105', 'operation_status' => 'ENABLE', 'gmv_max_promotion_type' => 'PRODUCT_GMV_MAX'],
            ['campaign_id' => '1824004281170946', 'campaign_name' => 'Hana Auto 1402', 'operation_status' => 'DISABLE', 'gmv_max_promotion_type' => 'PRODUCT_GMV_MAX'],
        ], 'page_info' => ['page' => 1, 'total_page' => 1]]);
    case '/campaign/gmv_max/info/':
        $info = [
            '1880085452773394' => ['budget' => 600, 'roas_bid' => 3.8, 'item_group_ids' => ['P1', 'P2']],
            '1865786474782033' => ['budget' => 200, 'roas_bid' => 6.8, 'item_group_ids' => ['P3']],
            '1824004281170946' => ['budget' => 50, 'roas_bid' => 4, 'item_group_ids' => []],
        ][$q['campaign_id']] ?? null;
        $names = ['1880085452773394' => 'Hana_2610', '1865786474782033' => 'Sp lẻ - 2105', '1824004281170946' => 'Hana Auto 1402'];
        if ($info) { $info += ['campaign_name' => $names[$q['campaign_id']], 'operation_status' => 'ENABLE']; }
        $info ? $out($info + ['store_id' => '7494000000000001']) : $out([], 40002, 'not found');
    case '/gmv_max/report/get/':
        $dims = json_decode($q['dimensions'] ?? '[]', true);
        if (json_decode($q['store_ids'] ?? '[]', true) !== ['7494000000000001']) { $out([], 40002, 'store_ids required'); }
        $list = [];
        $ptypes = json_decode($q['filtering'] ?? '{}', true)['gmv_max_promotion_types'] ?? null;
        if ($ptypes === ['LIVE']) { // giống TikTok: lọc riêng chiến dịch LIVE GMV Max
            if ($dims === ['campaign_id']) {
                $list[] = ['dimensions' => ['campaign_id' => '1890000000000001'], 'metrics' => ['cost' => '40', 'gross_revenue' => '200', 'orders' => '2', 'campaign_name' => 'Live tối 2010', 'operation_status' => 'ENABLE']];
            } elseif ($dims === ['campaign_id', 'stat_time_hour'] && $q['start_date'] === $today) {
                $list[] = ['dimensions' => ['campaign_id' => '1890000000000001', 'stat_time_hour' => $today . ' 09:00:00'], 'metrics' => ['cost' => '40', 'gross_revenue' => '200', 'orders' => '2']];
            }
            $out(['list' => $list, 'page_info' => ['page' => 1, 'total_page' => 1]]);
        }
        if ($dims === ['campaign_id', 'stat_time_hour'] && $q['start_date'] === $today) {
            foreach ([[8, 100, 400, 4], [9, 100, 300, 3], [10, 58, 80, 1]] as [$h, $c, $r, $o]) {
                $list[] = ['dimensions' => ['campaign_id' => '1880085452773394', 'stat_time_hour' => sprintf('%s %02d:00:00', $today, $h)], 'metrics' => ['cost' => (string) $c, 'gross_revenue' => (string) $r, 'orders' => (string) $o]];
            }
            $list[] = ['dimensions' => ['campaign_id' => '1865786474782033', 'stat_time_hour' => $today . ' 09:00:00'], 'metrics' => ['cost' => '1', 'gross_revenue' => '60', 'orders' => '3']];
        } elseif ($dims === ['campaign_id', 'stat_time_day']) {
            $list = [['dimensions' => ['campaign_id' => '1880085452773394', 'stat_time_day' => $today . ' 00:00:00'], 'metrics' => ['cost' => '258', 'gross_revenue' => '780', 'orders' => '8']]];
        } elseif ($dims === ['campaign_id']) {
            // Danh sách chiến dịch qua báo cáo (thuộc tính campaign_name, operation_status...) khi không có quyền campaign/get
            foreach (['1880085452773394' => ['Hana_2610', 258], '1865786474782033' => ['Sp lẻ - 2105', 1], '1824004281170946' => ['Hana Auto 1402', 0]] as $id => [$n, $c]) {
                $list[] = ['dimensions' => ['campaign_id' => $id], 'metrics' => ['cost' => (string) $c, 'gross_revenue' => '0', 'orders' => '0', 'campaign_name' => $n, 'operation_status' => 'ENABLE']];
            }
        } elseif ($dims === ['item_id', 'stat_time_day']) {
            // Video × ngày (cho "kém bao nhiêu ngày"): video 0002 chi 3 ngày gần nhất, chỉ ngày giữa có đơn
            foreach ([[2, 20, 0, 0], [1, 15, 100, 1], [0, 15, 0, 0]] as [$ago, $c, $r, $o]) {
                $list[] = ['dimensions' => ['item_id' => '7400000000000000002', 'stat_time_day' => date('Y-m-d', strtotime("-$ago day")) . ' 00:00:00'],
                    'metrics' => ['cost' => (string) $c, 'gross_revenue' => (string) $r, 'orders' => (string) $o]];
            }
        } elseif ($dims === ['item_group_id'] || $dims === ['item_group_id', 'item_id'] || $dims === ['item_id']) {
            // Chi tiết chiến dịch: theo sản phẩm (tên, ảnh) và theo video
            $cids = json_decode($q['filtering'] ?? '{}', true)['campaign_ids'] ?? [];
            if (count($cids) !== 1) { $out([], 40002, 'Item level report must have at least 1 campaign ID'); }
            $metrics = json_decode($q['metrics'] ?? '[]', true);
            if (count($metrics) !== count(array_unique($metrics))) { $out([], 40002, 'duplicate metrics'); }
            if ($cids[0] === '1880000000000077' && $dims === ['item_id']) { // Phân tích video
                foreach ([['01', 100000, 500000, 5], ['03', 200000, 100000, 1], ['07', 160000, 0, 0], ['08', 1000, 0, 0]] as [$n, $c, $r, $o]) {
                    $list[] = ['dimensions' => ['item_id' => '76000000000000000' . $n], 'metrics' => ['cost' => (string) $c, 'gross_revenue' => (string) $r, 'orders' => (string) $o, 'title' => 'QC ' . $n, 'tt_account_name' => 'qc.koc', 'shop_content_type' => 'VIDEO']];
                }
                $list[] = ['dimensions' => ['item_id' => '-1'], 'metrics' => ['cost' => '999999', 'gross_revenue' => '0', 'orders' => '0', 'shop_content_type' => 'PRODUCT_CARD']];
            }
            if ($cids[0] === '1880085452773394') {
                if ($dims === ['item_group_id']) {
                    $list[] = ['dimensions' => ['item_group_id' => 'P1'], 'metrics' => ['cost' => '200', 'gross_revenue' => '700', 'orders' => '7', 'product_name' => 'Serum Hana Heal 20ml', 'product_image_url' => '', 'product_status' => 'AVAILABLE']];
                    $list[] = ['dimensions' => ['item_group_id' => 'P2'], 'metrics' => ['cost' => '58', 'gross_revenue' => '80', 'orders' => '1', 'product_name' => '-', 'product_image_url' => '-', 'product_status' => 'AVAILABLE']];
                } else {
                    // Giống TikTok thật: kiểu SPU + video không nhận các chỉ số thuộc tính video
                    $attr = array_intersect($metrics, ['title', 'tt_account_name', 'tt_account_profile_image_url', 'tt_account_authorization_type', 'shop_content_type']);
                    if ($dims !== ['item_id'] && $attr) { $out([], 40002, "Invalid metric(s): '[" . implode(' ', $attr) . "]'. Please remove those metrics and retry."); }
                    $vid = static fn ($p, $id, $t, $acc, $st, $c, $r, $o, $im, $cl) => ['dimensions' => ['item_group_id' => $p, 'item_id' => $id], 'metrics' => [
                        'title' => $t, 'tt_account_name' => $acc, 'tt_account_profile_image_url' => '', 'tt_account_authorization_type' => 'AFFILIATE', 'shop_content_type' => 'VIDEO',
                        'creative_delivery_status' => $st, 'cost' => (string) $c, 'gross_revenue' => (string) $r, 'orders' => (string) $o, 'product_impressions' => (string) $im, 'product_clicks' => (string) $cl,
                        'ad_click_rate' => '1.00', 'ad_conversion_rate' => '5.00', 'ad_video_view_rate_2s' => '40.00', 'ad_video_view_rate_6s' => '20.00',
                        'ad_video_view_rate_p25' => '15.00', 'ad_video_view_rate_p50' => '8.00', 'ad_video_view_rate_p75' => '4.00', 'ad_video_view_rate_p100' => '2.00']];
                    $list[] = $vid('P1', '7400000000000000001', 'Review serum Hana cực đỉnh', 'hana.review', 'DELIVERING', 150, 600, 6, 10000, 200);
                    $list[] = $vid('P2', '7400000000000000001', 'Review serum Hana cực đỉnh', 'hana.review', 'DELIVERING', 8, 0, 0, 500, 5);
                    $list[] = $vid('P1', '7400000000000000002', 'Unbox bông tẩy trang', 'qp.official', 'NOT_DELIVERING', 80, 100, 1, 3000, 30);
                    $list[] = $vid('P2', '7400000000000000003', 'Video cũ đã loại', 'qp.official', 'EXCLUDED', 0, 0, 0, 0, 0);
                    $list[] = ['dimensions' => ['item_group_id' => 'P1', 'item_id' => '-1'], 'metrics' => ['shop_content_type' => 'PRODUCT_CARD', 'cost' => '1', 'gross_revenue' => '0', 'orders' => '0']];
                    // Giống TikTok thật: video không tiêu tiền nằm ngoài danh sách chính (bị cắt), chỉ thấy khi lọc theo trạng thái
                    $sts = json_decode($q['filtering'] ?? '{}', true)['creative_delivery_statuses'] ?? null;
                    if ($sts !== null) {
                        $list[] = $vid('P1', '7400000000000000009', 'Video sản phẩm ngừng bán', 'koc.an', 'UNAVAILABLE', 0, 0, 0, 0, 0);
                        $list = array_values(array_filter($list, static fn ($r) => in_array($r['metrics']['creative_delivery_status'] ?? '', $sts, true)));
                    }
                    if ((int) ($q['page_size'] ?? 0) === 1) {
                        $ids = array_unique(array_map(static fn ($r) => $r['dimensions']['item_id'], $list));
                        $out(['list' => [], 'page_info' => ['page' => 1, 'total_page' => 1, 'total_number' => count($ids)]]);
                    }
                    $hidden = $sts === null && $dims === ['item_id'] ? 1 : 0; // 1 video UNAVAILABLE không có trong danh sách chính
                    if ($dims === ['item_id']) { // theo video: gộp các SPU, kèm tên video
                        $by = [];
                        foreach ($list as $row) {
                            $id = $row['dimensions']['item_id'];
                            $m = $row['metrics'];
                            if (isset($by[$id])) {
                                foreach (['cost', 'gross_revenue', 'orders', 'product_impressions', 'product_clicks'] as $k) { $by[$id]['metrics'][$k] = (string) ((float) $by[$id]['metrics'][$k] + (float) $m[$k]); }
                            } else {
                                $by[$id] = ['dimensions' => ['item_id' => $id], 'metrics' => $m + ['product_impressions' => '0', 'product_clicks' => '0']];
                            }
                        }
                        $list = array_values($by);
                    } else {
                        foreach ($list as &$row) { $row['metrics'] = array_intersect_key($row['metrics'], array_flip(array_merge($metrics, ['cost', 'gross_revenue', 'orders']))); }
                        unset($row);
                    }
                }
            }
        } elseif (in_array('item_group_id', $dims, true)) {
            // Giống TikTok thật: báo cáo theo sản phẩm bắt buộc lọc đúng 1+ chiến dịch
            $cids = json_decode($q['filtering'] ?? '{}', true)['campaign_ids'] ?? [];
            if (!$cids || $dims !== ['item_group_id', 'stat_time_day']) { $out([], 40002, 'Item level report must have at least 1 campaign ID'); }
            $all = [
                '1880085452773394' => [['P1', 200, 700, 7], ['P2', 58, 80, 1]],
                '1865786474782033' => [['P3', 1, 60, 3]],
            ];
            foreach ($cids as $cid) {
                foreach ($all[$cid] ?? [] as [$pid, $c, $r, $o]) {
                    $list[] = ['dimensions' => ['item_group_id' => $pid, 'stat_time_day' => $today . ' 00:00:00'], 'metrics' => ['cost' => (string) $c, 'gross_revenue' => (string) $r, 'orders' => (string) $o]];
                }
            }
        }
        $pi = ['page' => 1, 'total_page' => 1];
        if (isset($hidden) && $dims === ['item_id']) {
            $pi['total_number'] = count($list) + $hidden; // như TikTok: tính cả dòng thẻ sản phẩm
        }
        $out(['list' => $list, 'page_info' => $pi]);
    case '/campaign/gmv_max/update/':
    case '/campaign/status/update/':
    case '/campaign/gmv_max/creative/update/':
        file_put_contents('/tmp/ka_mock_ads.log', $path . ' ' . json_encode($body) . "\n", FILE_APPEND);
        if ($path === '/campaign/gmv_max/creative/update/' && ($body['item_list'][0]['item_id'] ?? '') === '7400000000000000008') {
            $out([], 40002, 'Rule count must be below the allowed limit for append rules.'); // danh sách loại đã đầy
        }
        if (in_array('7600000000000000004', array_column($body['item_list'] ?? [], 'item_id'), true)) {
            $out([], 40002, 'item_id 7600000000000000004 is not eligible'); // 1 video hỏng làm TikTok từ chối cả danh sách
        }
        $out(['campaign_id' => $body['campaign_id'] ?? '']);
}
$out([], 40404, 'unknown path ' . $path);

<?php
// Đơn chờ giao giả của shop "cph-in" (dạng TikTok Order API 202309) cho tests/mock_tiktok_shop.php.
$li = static fn (string $sku, string $pkg, int $n, string $st = 'TO_FULFILL', string $id = '') => array_fill(0, $n, ['product_id' => 'P' . $sku, 'sku_id' => ($id ?: 'K' . $sku), 'product_name' => $sku === 'A' ? 'Bông tẩy trang Q.P 150 miếng' : 'Nước tẩy trang Q.P 300ml',
    'sku_name' => $sku === 'A' ? '1 gói' : 'Chai 300ml', 'seller_sku' => 'QP-' . $sku, 'package_id' => $pkg, 'package_status' => $st, 'shipping_provider_name' => 'J&T Express']);
$o = static fn (string $id, string $st, string $wh, array $lines, array $x = []) => $x + ['id' => $id, 'status' => $st, 'warehouse_id' => $wh, 'line_items' => $lines, 'shipping_type' => 'TIKTOK', 'fulfillment_type' => 'FULFILLMENT_BY_SELLER',
    'create_time' => time() - 7200 + (int) substr($id, 2), 'rts_sla_time' => time() + 86400, 'payment' => ['total_amount' => '100000', 'currency' => 'VND']];
return [
    $o('IN1', 'AWAITING_SHIPMENT', 'W1', $li('A', 'PK1', 2)),
    $o('IN2', 'AWAITING_SHIPMENT', 'W1', $li('A', 'PK2', 2, 'TO_FULFILL', 'KA-link2'), ['rts_sla_time' => time() - 3600, 'buyer_message' => 'Giao giờ hành chính']), // cùng SKU người bán, link khác
    $o('IN3', 'AWAITING_SHIPMENT', 'W1', $li('A', 'PK3', 1)),
    $o('IN4', 'AWAITING_SHIPMENT', 'W2', $li('A', 'PK4', 2)),
    $o('IN5', 'AWAITING_SHIPMENT', 'W1', $li('A', 'PK5', 2), ['is_buyer_request_cancel' => true]),
    $o('IN6', 'AWAITING_SHIPMENT', 'W1', $li('B', 'PK6', 1), ['fulfillment_type' => 'FULFILLMENT_BY_TIKTOK']),
    $o('IN7', 'AWAITING_COLLECTION', 'W1', $li('A', 'PK7', 1, 'PROCESSING')), // IN7 + IN8 gộp chung kiện PK7
    $o('IN8', 'AWAITING_COLLECTION', 'W1', $li('B', 'PK7', 1, 'PROCESSING')),
    $o('IN9', 'AWAITING_COLLECTION', 'W1', array_merge($li('B', 'PK9', 1, 'PROCESSING'), $li('A', 'PK9', 1, 'PROCESSING'))),
    $o('IN10', 'PARTIALLY_SHIPPING', 'W2', array_merge($li('A', 'PK10', 1, 'FULFILLING'), $li('B', 'PK11', 1))),
];

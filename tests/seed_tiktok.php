<?php
// Nạp đơn TikTok Shop mẫu vào CSDL kiểm thử (không dùng trên máy chủ thật).
require __DIR__ . '/../app/bootstrap.php';
$db = TikTokShop::db();
$db->exec("INSERT IGNORE INTO tiktok_shops (shop_id, shop_name, access_token, refresh_token) VALUES ('S1', 'Q.P Cosmétique', 'x', 'y')");
$db->exec("REPLACE INTO tiktok_products (shop_id, sku_id, product_id, title, seller_sku, product_status, price, stock) VALUES
  ('S1','K1','P1','Serum Hana Heal 20ml','SKU-A','ACTIVATE',250000,50),('S1','K2','P2','Kem chống nắng UmiSun','SKU-B','ACTIVATE',200000,40),('S1','K3','P3','Bông tẩy trang Dermapad','SKU-C','ACTIVATE',60000,100)");
$t = strtotime('today 09:30');
$ins = $db->prepare('REPLACE INTO tiktok_orders (shop_id, order_id, order_status, total_amount, item_count, items_json, create_time, update_time) VALUES (?,?,?,?,?,?,?,?)');
$item = static fn ($p, $sku, $price, $qty) => ['product_id' => $p, 'sku_id' => '', 'name' => $p, 'model' => '', 'sku' => $sku, 'qty' => $qty, 'price' => $price];
$orders = [
    // 6 đơn serum giao thành công, 1 đơn huỷ
    ...array_map(static fn ($i) => ['O' . $i, 'COMPLETED', [$item('P1', 'SKU-A', 250000, 1)]], range(1, 6)),
    ['O7', 'CANCELLED', [$item('P1', 'SKU-A', 250000, 1)]],
    ['O8', 'AWAITING_SHIPMENT', [$item('P2', 'SKU-B', 200000, 1)]],
    ['O9', 'COMPLETED', [$item('P3', 'SKU-C', 60000, 3)]],
    ['O10', 'UNPAID', [$item('P3', 'SKU-C', 60000, 1)]],
];
foreach ($orders as [$id, $st, $items]) {
    $total = array_sum(array_map(static fn ($i) => $i['price'] * $i['qty'], $items));
    $ins->execute(['S1', $id, $st, $total, count($items), json_encode($items), $t, $t]);
}
Records::pdo()->exec("INSERT IGNORE INTO ka_products (sku, name, cost, tiktok_sku, status) VALUES ('QP-HANA','Serum Hana Heal',50000,'SKU-A','Đang bán'),('QP-BONG','Bông Dermapad',10000,'SKU-C','Đang bán')");
echo "seeded\n";

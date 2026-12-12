<?php
// Thêm SKU TikTok đủ kiểu cho kiểm thử "Lấy SKU từ TikTok Shop" (không dùng trên máy chủ thật).
require __DIR__ . '/../app/bootstrap.php';
$db = TikTokShop::db();
$db->exec("REPLACE INTO tiktok_products (shop_id, sku_id, product_id, title, seller_sku, product_status, price, stock) VALUES
  ('S1','K4','P4','Combo Q.P Cosmétique mini','QP-COMBO','ACTIVATE',150000,5),
  ('S1','K5','P5','Mặt nạ ngủ ALAN Farm','','ACTIVATE',99000,8),
  ('S1','K6','P6','Sữa rửa mặt 100ml','SRM-100','ACTIVATE',120000,9),('S1','K7','P6','Sữa rửa mặt 200ml','SRM-200','SELLER_DEACTIVATED',180000,0),
  ('S1','K8','P8','Hàng đã xoá','OLD-1','DELETED',1000,0),
  ('S1','K10','P10','Bông Tẩy Trang Quốc Dân','BTT-G1','ACTIVATE',43000,50),('S1','K11','P10','Bông Tẩy Trang Quốc Dân','BTT-C4','ACTIVATE',129000,50)");
$db->exec("UPDATE tiktok_products SET variant = 'Combo 4 gói' WHERE sku_id = 'K11'");
// Phân loại của BTT-G1 chỉ có trong dòng hàng của đơn
$db->exec("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, total_amount, item_count, items_json, create_time, update_time) VALUES ('S1','OV1','COMPLETED',43000,1,'[{\"sku\":\"BTT-G1\",\"model\":\"1 gói\",\"qty\":1}]'," . (time() - 90 * 86400) . ", 0)");
// Sản phẩm anh tự nhập trước, chưa điền Mã SKU TikTok, có giá vốn => không được ghi đè
Records::pdo()->exec("INSERT IGNORE INTO ka_products (sku, name, cost, status) VALUES ('QP-COMBO','Combo mini (tự nhập)',70000,'Đang bán')");
echo "seeded\n";

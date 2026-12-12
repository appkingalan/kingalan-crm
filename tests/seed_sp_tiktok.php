<?php
// Thêm SKU TikTok đủ kiểu cho kiểm thử "Lấy SKU từ TikTok Shop" (không dùng trên máy chủ thật).
require __DIR__ . '/../app/bootstrap.php';
$db = TikTokShop::db();
$db->exec("REPLACE INTO tiktok_products (shop_id, sku_id, product_id, title, seller_sku, product_status, price, stock) VALUES
  ('S1','K4','P4','Combo Q.P Cosmétique mini','QP-COMBO','ACTIVATE',150000,5),
  ('S1','K5','P5','Mặt nạ ngủ ALAN Farm','','ACTIVATE',99000,8),
  ('S1','K6','P6','Sữa rửa mặt 100ml','SRM-100','ACTIVATE',120000,9),('S1','K7','P6','Sữa rửa mặt 200ml','SRM-200','SELLER_DEACTIVATED',180000,0),
  ('S1','K8','P8','Hàng đã xoá','OLD-1','DELETED',1000,0),
  ('S1','K10','P10','Bông Tẩy Trang Quốc Dân','BTT-G1','ACTIVATE',43000,50),('S1','K11','P10','Bông Tẩy Trang Quốc Dân','BTT-C4','ACTIVATE',129000,50),
  ('S1','K12','P12','[BKLIVE] Hộp 2in1','DUP-1','SELLER_DEACTIVATED',76000,0),('S1','K13','P13','HỘP 510 MIẾNG 2IN1','DUP-1','ACTIVATE',76000,9)");
$db->exec("UPDATE tiktok_products SET update_time = 100 WHERE sku_id = 'K12'");
$db->exec("UPDATE tiktok_products SET update_time = 200 WHERE sku_id = 'K13'");
// Đơn 3 ngày trước: 2 combo bông + 1 gói; đơn huỷ không tính
$t3 = time() - 3 * 86400;
$db->exec("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, total_amount, item_count, items_json, create_time, update_time) VALUES
  ('S1','OS1','COMPLETED',301000,3,'[{\"sku\":\"BTT-C4\",\"qty\":2,\"price\":129000},{\"sku\":\"BTT-G1\",\"qty\":1,\"price\":43000}]',$t3,0),
  ('S1','OS2','CANCELLED',129000,1,'[{\"sku\":\"BTT-C4\",\"qty\":1,\"price\":129000}]',$t3,0)");
$db->exec("UPDATE tiktok_products SET variant = 'Combo 4 gói' WHERE sku_id = 'K11'");
// Phân loại của BTT-G1 chỉ có trong dòng hàng của đơn
$db->exec("REPLACE INTO tiktok_orders (shop_id, order_id, order_status, total_amount, item_count, items_json, create_time, update_time) VALUES ('S1','OV1','COMPLETED',43000,1,'[{\"sku\":\"BTT-G1\",\"model\":\"1 gói\",\"qty\":1}]'," . (time() - 90 * 86400) . ", 0)");
// Sản phẩm anh tự nhập trước, chưa điền Mã SKU TikTok, có giá vốn => không được ghi đè
Records::pdo()->exec("INSERT IGNORE INTO ka_products (sku, name, cost, status) VALUES ('QP-COMBO','Combo mini (tự nhập)',70000,'Đang bán')");
echo "seeded\n";

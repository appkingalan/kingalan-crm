<?php
declare(strict_types=1);

/**
 * Danh sách thiết lập để CRM chạy đủ: mỗi mục kiểm tra số liệu thật trong CSDL / .env,
 * hiện ở Tổng quan cho quản trị viên cho đến khi xong hết.
 */
final class Setup
{
    /** @return list<array{key:string,label:string,done:bool,detail:string,link:string,icon:string}> */
    public static function items(): array
    {
        $n = static fn (string $sql, array $p = []): int => (int) Records::scalar($sql, $p);
        $active = "(status IS NULL OR status = 'Đang bán')";
        $items = [];
        $add = static function (string $key, string $icon, string $label, bool $done, string $detail, string $link) use (&$items): void {
            $items[] = ['key' => $key, 'icon' => $icon, 'label' => $label, 'done' => $done, 'detail' => $detail, 'link' => $link];
        };

        $staff = $n("SELECT COUNT(*) FROM ka_employees WHERE status IS NULL OR status <> 'Nghỉ việc'");
        $noAcc = $n("SELECT COUNT(*) FROM ka_employees WHERE (status IS NULL OR status <> 'Nghỉ việc') AND (username IS NULL OR username = '')");
        $add('staff', 'users', 'Nhân sự có tài khoản đăng nhập', $staff > 0 && $noAcc === 0,
            $staff === 0 ? 'Chưa có nhân sự nào trong danh sách.' : ($noAcc > 0 ? num($noAcc) . '/' . num($staff) . ' nhân sự chưa gắn tài khoản: chưa nhận việc, chấm công, điểm tuần.' : 'Tất cả ' . num($staff) . ' nhân sự đã có tài khoản.'),
            Perm::isAdmin() ? url('tai-khoan') : url('nhan-su'));

        $prod = $n("SELECT COUNT(*) FROM ka_products WHERE $active");
        // Cùng điều kiện với bộ lọc "Đang bán, thiếu giá vốn" ở danh sách Sản phẩm (bán được trong 30 ngày).
        $sold = Records::def('products')['virtual']['sold30']['sql'] ?? null;
        $noCost = $sold !== null
            ? $n("SELECT COUNT(*) FROM ka_products t WHERE (t.cost IS NULL OR t.cost = 0) AND $sold > 0")
            : $n("SELECT COUNT(*) FROM ka_products WHERE $active AND (cost IS NULL OR cost <= 0)");
        $add('cost', 'coins', 'Giá vốn sản phẩm đang bán', $prod > 0 && $noCost === 0,
            $prod === 0 ? 'Chưa có sản phẩm đang bán.' : ($noCost > 0 ? num($noCost) . ' SKU đang bán ra chưa có giá vốn: lãi lỗ và ROI quảng cáo bị thiếu.' : 'Đủ giá vốn cho ' . num($prod) . ' SKU.'),
            url('ql', ['e' => 'products', 'thieu_gia_von' => 1]));

        $noMin = $n("SELECT COUNT(*) FROM ka_products WHERE $active AND COALESCE(min_stock, 0) <= 0");
        $add('min', 'package', 'Tồn tối thiểu để cảnh báo hết hàng', $prod > 0 && $noMin < $prod,
            $prod === 0 ? 'Chưa có sản phẩm đang bán.' : ($noMin < $prod ? num($prod - $noMin) . '/' . num($prod) . ' SKU đã đặt mức tồn tối thiểu.' : 'Chưa SKU nào có tồn tối thiểu: Kho không cảnh báo hết hàng và không đề xuất nhập.'),
            url('kho'));

        $goals = $n('SELECT COUNT(*) FROM ka_goals WHERE target > 0');
        $add('goal', 'target', 'Mục tiêu doanh thu', $goals > 0,
            $goals > 0 ? num($goals) . ' mục tiêu đang theo dõi.' : 'Chưa đặt mục tiêu: thanh tiến độ ở Tổng quan đang trống.', url('quan-tri-chien-luoc'));

        $hosts = $n('SELECT COUNT(*) FROM ka_live_hosts WHERE active = 1');
        $add('live', 'video', 'Đội live trong Phòng Live', $hosts > 0,
            $hosts > 0 ? num($hosts) . ' người live đang hoạt động.' : 'Chưa thêm người live: chưa tính được giờ live, thu nhập và nhắc ca.', url('phong-live', ['tab' => 'nguoi-live']));

        $tt = $n('SELECT COUNT(*) FROM tiktok_shops');
        $add('tiktok', 'cart', 'Kết nối TikTok Shop', $tt > 0, $tt > 0 ? num($tt) . ' shop đã uỷ quyền, đơn tự đồng bộ 10 phút/lần.' : 'Chưa uỷ quyền shop TikTok.', url('tiktok'));

        $ads = $n('SELECT COUNT(*) FROM tiktok_ads_accounts');
        $add('ads', 'megaphone', 'Kết nối tài khoản quảng cáo TikTok', $ads > 0, $ads > 0 ? num($ads) . ' tài khoản quảng cáo đã kết nối.' : 'Chưa kết nối: chưa có chi phí quảng cáo GMV Max.', url('tiktok-ads'));

        $sp = $n('SELECT COUNT(*) FROM shopee_shops');
        $add('shopee', 'cart', 'Kết nối Shopee', $sp > 0, $sp > 0 ? num($sp) . ' shop đã uỷ quyền.' : 'Chờ Shopee duyệt tài khoản nhà phát triển, sau đó bấm Kết nối shop.', url('shopee'));

        $ai = env('ANTHROPIC_API_KEY') !== null || env('OPENAI_API_KEY') !== null;
        $add('ai', 'bulb', 'KA AI trả lời bằng dữ liệu thật', $ai, $ai ? 'Đã cấu hình khoá AI trên máy chủ.' : 'Thiếu khoá AI trong .env của máy chủ.', url('ka-ai'));

        $guard = class_exists('Security') && Security::guardOn();
        $add('guard', 'shield', 'Duyệt máy lạ khi đăng nhập', $guard, $guard ? 'Đang bật: máy mới phải được quản trị duyệt.' : 'Đang tắt: ai có mật khẩu là vào được từ mọi máy.', url('bao-mat'));

        return $items;
    }
}

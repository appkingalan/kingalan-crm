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

        $noSal = $n("SELECT COUNT(*) FROM ka_employees WHERE (status IS NULL OR status <> 'Nghỉ việc') AND username IS NOT NULL AND username <> '' AND COALESCE(salary, 0) <= 0");
        $add('salary', 'wallet', 'Lương cơ bản để tính bảng lương', $staff > 0 && $noSal === 0,
            $staff === 0 ? 'Chưa có nhân sự.' : ($noSal > 0 ? num($noSal) . ' nhân sự có tài khoản chưa điền "Lương cơ bản": Bảng lương tính ra 0đ.' : 'Đủ lương cơ bản, Bảng lương tự tính theo chấm công.'),
            url('bang-luong'));

        $noBd = $n("SELECT COUNT(*) FROM ka_employees WHERE (status IS NULL OR status <> 'Nghỉ việc') AND (birthday IS NULL OR start_date IS NULL)");
        $add('birthday', 'gift', 'Ngày sinh và ngày vào làm của nhân viên', $staff > 0 && $noBd === 0,
            $staff === 0 ? 'Chưa có nhân sự.' : ($noBd > 0 ? num($noBd) . '/' . num($staff) . ' nhân viên còn thiếu: CRM chưa nhắc được sinh nhật, kỷ niệm ngày vào làm.' : 'Đủ ngày sinh và ngày vào làm, CRM tự nhắc và gửi lời chúc.'),
            url('van-hoa', ['tab' => 'ho-so']));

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

        $co = OrderPrint::company();
        $coOk = $co['address'] !== '' && $co['phone'] !== '';
        $lastOrder = (int) $n('SELECT COALESCE(MAX(id),0) FROM ka_orders');
        $add('company', 'file', 'Thông tin công ty trên phiếu in', $coOk,
            $coOk ? 'Địa chỉ, điện thoại đã có trên đơn / báo giá / phiếu in.' : 'Phiếu in đơn, báo giá còn thiếu địa chỉ, điện thoại (MST, tài khoản ngân hàng nếu có): mở 1 đơn > In đơn > Sửa thông tin công ty.',
            $lastOrder ? url('in-don', ['id' => $lastOrder]) : url('ql', ['e' => 'orders']));

        $open = CashBook::openings();
        $add('cash', 'wallet', 'Số dư đầu kỳ của quỹ', $open !== [],
            $open ? num(count($open)) . ' tài khoản đã có số dư đầu kỳ, sổ quỹ và dự báo dòng tiền tính đúng.' : 'Chưa nhập số dư đầu kỳ: tồn quỹ và dự báo dòng tiền 14 ngày đang tính từ 0.', url('tai-chinh') . '#so-du-quy');

        $bud = Budget::plan();
        $add('budget', 'target', 'Ngân sách chi tháng', $bud !== [],
            $bud ? num(count($bud)) . ' khoản mục có ngân sách, CRM tự cảnh báo khi chạm 80% / vượt.' : 'Chưa đặt ngân sách chi theo khoản mục: CRM chưa cảnh báo được chi vượt.', url('tai-chinh') . '#ngan-sach');

        $comm = Commission::active();
        $add('comm', 'coins', 'Tỉ lệ hoa hồng bán hàng', $comm,
            $comm ? 'Đã đặt cách tính hoa hồng, Bảng lương tự cộng hoa hồng.' : 'Chưa đặt % hoa hồng: cột Hoa hồng ở Thành tích bán hàng và Bảng lương đang trống.', url('kinh-doanh') . '#thanh-tich');

        $debtC = $n("SELECT COUNT(DISTINCT o.customer_id) FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id WHERE o.status <> 'Đã huỷ' AND o.total > COALESCE(o.paid, 0) AND c.credit_limit IS NULL AND COALESCE(c.pay_days, 0) <= 0");
        $add('credit', 'shield', 'Hạn mức + hạn thanh toán cho khách nợ', $debtC === 0,
            $debtC > 0 ? num($debtC) . ' khách đang nợ chưa có "Hạn thanh toán" / "Hạn mức công nợ": CRM chưa biết khi nào là nợ quá hạn để nhắc.' : 'Khách đang nợ đều đã có hạn mức hoặc hạn thanh toán.',
            url('ql', ['e' => 'customers', 'sort' => 'debt', 'dir' => 'desc']));

        $ncc = $n("SELECT COUNT(DISTINCT p.supplier_id) FROM ka_purchase_orders p JOIN ka_suppliers s ON s.id = p.supplier_id WHERE p.status IN ('Đã đặt', 'Đã nhận') AND p.total > COALESCE(p.paid, 0) AND COALESCE(s.pay_days, 0) <= 0");
        $add('ncc', 'calendar', 'Hạn thanh toán nhà cung cấp', $ncc === 0,
            $ncc > 0 ? num($ncc) . ' NCC còn nợ chưa có "Hạn thanh toán": dự báo dòng tiền coi như phải trả ngay.' : 'Các NCC còn nợ đều đã có hạn thanh toán.',
            url('ql', ['e' => 'suppliers']));

        $tt = $n('SELECT COUNT(*) FROM tiktok_shops');
        $add('tiktok', 'cart', 'Kết nối TikTok Shop', $tt > 0, $tt > 0 ? num($tt) . ' shop đã uỷ quyền, đơn tự đồng bộ 10 phút/lần.' : 'Chưa uỷ quyền shop TikTok.', url('tiktok'));

        $ads = $n('SELECT COUNT(*) FROM tiktok_ads_accounts');
        $add('ads', 'megaphone', 'Kết nối tài khoản quảng cáo TikTok', $ads > 0, $ads > 0 ? num($ads) . ' tài khoản quảng cáo đã kết nối.' : 'Chưa kết nối: chưa có chi phí quảng cáo GMV Max.', url('tiktok-ads'));

        $sp = $n('SELECT COUNT(*) FROM shopee_shops');
        $add('shopee', 'cart', 'Kết nối Shopee', $sp > 0, $sp > 0 ? num($sp) . ' shop đã uỷ quyền.' : 'Chờ Shopee duyệt tài khoản nhà phát triển, sau đó bấm Kết nối shop.', url('shopee'));

        $fb = 0;
        $zl = 0;
        try {
            $fb = (int) Facebook::db()->query('SELECT COUNT(*) FROM fb_pages')->fetchColumn();
            $zl = (int) Zalo::db()->query('SELECT COUNT(*) FROM zalo_oas')->fetchColumn();
        } catch (Throwable) {
        }
        $add('fb', 'chat', 'Kết nối Fanpage Facebook', $fb > 0, $fb > 0 ? num($fb) . ' fanpage đã kết nối, tin nhắn khách về CRM.' : 'Chưa kết nối fanpage: tin nhắn Facebook chưa về Tin nhắn khách hàng.', url('tin-nhan-kh'));
        $add('zalo', 'chat', 'Kết nối Zalo OA', $zl > 0, $zl > 0 ? num($zl) . ' Zalo OA đã kết nối.' : (Zalo::configured() ? 'Bấm "Kết nối Zalo OA" ở Tin nhắn khách hàng (tab Zalo).' : 'Cần tạo app trên developers.zalo.me và khai báo ZALO_APP_ID / ZALO_APP_SECRET trên máy chủ (xem Hướng dẫn).'), url('tin-nhan-kh'));

        $ai = env('ANTHROPIC_API_KEY') !== null || env('OPENAI_API_KEY') !== null;
        $add('ai', 'bulb', 'KA AI trả lời bằng dữ liệu thật', $ai, $ai ? 'Đã cấu hình khoá AI trên máy chủ.' : 'Thiếu khoá AI trong .env của máy chủ.', url('ka-ai'));

        $guard = class_exists('Security') && Security::guardOn();
        $add('guard', 'shield', 'Duyệt máy lạ khi đăng nhập', $guard, $guard ? 'Đang bật: máy mới phải được quản trị duyệt.' : 'Đang tắt: ai có mật khẩu là vào được từ mọi máy.', url('bao-mat'));

        return $items;
    }
}

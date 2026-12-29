<?php
/** @var array $info @var array $user */
$db = Users::pdo() !== null;
$accounts = $db ? Users::count() : 0;
$bk = $db ? Backup::status() : [];
$errs = Perm::isAdmin() ? ErrorLog::recent() : [];
$rows = [
    ['database', 'Cơ sở dữ liệu', 'MySQL trên VPS, lưu tài khoản và dữ liệu sàn', $db ? 'ok|Đã kết nối' : 'bad|Chưa kết nối', ''],
    ['users', 'Tài khoản đăng nhập', $db ? $accounts . ' tài khoản trong hệ thống' : 'Đang dùng tài khoản trong file .env', $accounts > 0 ? 'ok|Đang dùng' : 'warn|Chưa có', 'doi-mat-khau'],
    ['video', 'TikTok Shop', 'Đồng bộ đơn hàng và sản phẩm', TikTokShop::configured() ? 'ok|Đã cấu hình' : 'warn|Chưa cấu hình', 'tiktok'],
    ['cart', 'Shopee', 'Đồng bộ đơn hàng và sản phẩm', Shopee::configured() ? 'ok|Đã cấu hình' : 'warn|Chưa cấu hình', 'shopee'],
    ['video', 'TikTok Ads', 'Số liệu quảng cáo GMV Max', TikTokAds::configured() ? 'ok|Đã cấu hình' : 'warn|Chưa cấu hình', 'tiktok-ads'],
    ['chat', 'Facebook Fanpage', 'Tin nhắn khách hàng từ Fanpage', Facebook::configured() ? 'ok|Đã cấu hình' : 'warn|Chưa cấu hình', 'tin-nhan-kh'],
    ['bot', 'KA AI', 'Mô hình AI cho trợ lý điều hành (ANTHROPIC_API_KEY trong .env máy chủ)', Ai::hasKey() ? 'ok|Đã kết nối' : 'warn|Chưa có khoá API: đang trả lời bằng dữ liệu CRM', 'ka-ai'],
    ['shield', 'Phân quyền theo phòng ban', 'Cấp độ (quản trị / quản lý / nhân viên) và phân hệ được dùng của từng tài khoản', $db ? 'ok|Đang dùng' : 'bad|Cần cơ sở dữ liệu', 'tai-khoan'],
    ['shield', 'Sao lưu dữ liệu hằng ngày', ($bk ? Backup::line($bk) : 'Mỗi đêm sau 2 giờ sáng, giữ 14 ngày và 6 tháng gần nhất.') . (Perm::isAdmin() && ($be = (string) ($db ? Settings::get('backup_err', '') : '')) !== '' ? ' Lần thử gần nhất lỗi: ' . $be : ''),
        !$bk ? 'warn|Chưa có bản nào' : (Backup::stale() ? 'bad|Quá 2 ngày chưa sao lưu' : ($bk['key'] === 'khong-doc-duoc' ? 'warn|Thiếu khoá kho mật khẩu' : 'ok|Đang chạy')), ''],
    ['shield', 'Lỗi nhân viên gặp trong 7 ngày', $errs ? 'Nhiều nhất: ' . implode(' · ', array_map(static fn ($x) => (['may-chu' => 'trang lỗi', 'trinh-duyet' => 'nút hoặc màn hình lỗi', 'cham' => 'tải lâu'][$x['kind']] ?? $x['kind']) . ' "' . $x['page'] . '" ' . $x['n'] . ' lần', array_slice($errs, 0, 4)))
        : 'CRM tự ghi lại trang bị lỗi hoặc tải lâu trên máy nhân viên.', $errs ? 'warn|' . count($errs) . ' loại lỗi' : 'ok|Không có lỗi', ''],
    ['database', 'Thùng rác', 'Bản ghi bị xoá vào Thùng rác, khôi phục được', $db ? 'ok|Đang dùng' : 'bad|Cần cơ sở dữ liệu', 'thung-rac'],
    ['crown', 'Thương hiệu & logo', 'KING ALAN Group, Q.P Cosmétique, ALAN Farm', 'ok|Đã cài', 'thuong-hieu'],
];
?>
<div class="dash">
    <?= hero_deco('settings', 'Cài đặt hệ thống', 'Tài khoản · Phân quyền · Kết nối · Thương hiệu', '<div class="hero-btns"><a class="btn-gold" href="' . e(url('doi-mat-khau')) . '">' . icon('lock', 'ico sm') . 'Đổi mật khẩu</a>' . data_tag(true, 'Trạng thái thật') . '</div>') ?>
    <div class="row c4">
        <?= kpi('users', 'Tài khoản', $db ? num($accounts) : '—', '', $db ? 'trong cơ sở dữ liệu' : 'chưa nối cơ sở dữ liệu') ?>
        <?= kpi('package', 'Cơ sở dữ liệu', $db ? 'Đã kết nối' : 'Chưa kết nối') ?>
        <?= kpi('link', 'Kết nối sàn', ((int) TikTokShop::configured() + (int) Shopee::configured()) . '/2', '', 'TikTok Shop, Shopee') ?>
        <?= kpi('crown', 'Thương hiệu', '3', '', 'KING ALAN, Q.P, ALAN Farm') ?>
    </div>
    <div class="dash-grid">
        <div class="dash-col">
            <section class="panel">
                <?= ph('settings', 'Thiết lập', data_tag(true, 'Trạng thái thật')) ?>
                <?php foreach ($rows as [$ic, $n, $d, $st, $link]): ?>
                    <<?= $link ? 'a href="' . e(url($link)) . '"' : 'div' ?> class="brand-row"><span class="logo"><?= icon($ic === 'database' ? 'package' : $ic) ?></span><span><b><?= e($n) ?></b><small><?= e($d) ?></small></span><?= cell_html($st) ?></<?= $link ? 'a' : 'div' ?>>
                <?php endforeach; ?>
            </section>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Cài đặt', 'Em hướng dẫn anh cấu hình tài khoản, kết nối sàn và phân quyền.', [
                ['link', 'Cách kết nối TikTok Shop?'], ['lock', 'Cách đổi mật khẩu?'], ['users', 'Thêm tài khoản nhân viên'],
            ]) ?>
        </div>
    </div>
</div>

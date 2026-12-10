<?php
/** @var array $info @var array $user */
$db = Users::pdo() !== null;
$accounts = $db ? Users::count() : 0;
$rows = [
    ['database', 'Cơ sở dữ liệu', 'MySQL trên VPS, lưu tài khoản và dữ liệu sàn', $db ? 'ok|Đã kết nối' : 'bad|Chưa kết nối', ''],
    ['users', 'Tài khoản đăng nhập', $db ? $accounts . ' tài khoản trong hệ thống' : 'Đang dùng tài khoản trong file .env', $accounts > 0 ? 'ok|Đang dùng' : 'warn|Chưa có', 'doi-mat-khau'],
    ['video', 'TikTok Shop', 'Đồng bộ đơn hàng và sản phẩm', TikTokShop::configured() ? 'ok|Đã cấu hình' : 'warn|Chưa cấu hình', 'tiktok'],
    ['cart', 'Shopee', 'Đồng bộ đơn hàng và sản phẩm', Shopee::configured() ? 'ok|Đã cấu hình' : 'warn|Chưa cấu hình', 'shopee'],
    ['bot', 'KA AI', 'Kết nối mô hình AI cho trợ lý điều hành', 'warn|Sắp có', ''],
    ['shield', 'Phân quyền theo phòng ban', 'Vai trò, quyền xem và duyệt theo phòng ban', 'warn|Sắp có', ''],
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

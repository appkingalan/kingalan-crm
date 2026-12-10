<?php
/** @var array $user @var array $info */
$m = Metrics::ecom();
?>
<div class="dash">
    <div class="row top-ai">
        <section class="hero" style="min-height:0">
            <img src="<?= e(asset('img/art/ai-hero.jpg')) ?>" alt="Trung tâm KA AI: KA Kinh doanh, KA Marketing, KA Tài chính, KA Nhân sự, KA Vận hành" style="width:100%;height:100%;object-fit:cover;display:block">
        </section>
        <section class="panel ai-chat">
            <header class="ai-side-head">
                <img src="<?= e(asset('img/art/robot2.jpg')) ?>" alt="" class="ai-robot" style="width:56px;height:56px">
                <div><strong>Trợ lý KA AI</strong><small><i class="online" style="display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--ok)"></i> Sẵn sàng hỗ trợ 24/7 · bản thử nghiệm</small></div>
            </header>
            <div class="ai-messages" data-ai-inline>
                <div class="msg bot"><?= e(greeting()) ?>, <?= e($user['name']) ?>! Em là KA AI.
                    <?php if ($m['has']): ?>Hôm nay TMĐT đạt <?= e(vnd($m['revenue_today'])) ?> với <?= num($m['orders_today']) ?> đơn (dữ liệu thật TikTok/Shopee).<?php endif; ?>
                    Anh muốn tổng hợp tình hình kinh doanh, xem lịch hay việc cần duyệt?</div>
            </div>
            <div class="ai-suggest">
                <button type="button" data-ai-ask="Doanh thu hôm nay thế nào?">Doanh thu hôm nay</button>
                <button type="button" data-ai-ask="Lịch làm việc hôm nay của tôi?">Lịch hôm nay</button>
                <button type="button" data-ai-ask="Có gì cần tôi phê duyệt?">Việc cần duyệt</button>
                <button type="button" data-ai-ask="Sản phẩm nào sắp hết hàng?">Tồn kho</button>
                <button type="button" data-ai-ask="Soạn caption Tết cho Q.P">Soạn caption</button>
            </div>
            <form class="ai-input" data-ai-form>
                <input type="text" name="q" placeholder="Nhập câu hỏi hoặc yêu cầu cho KA AI..." autocomplete="off">
                <button type="submit" class="btn-gold icon-only" aria-label="Gửi"><?= icon('send') ?></button>
            </form>
        </section>
    </div>

    <div class="row c3">
        <section class="panel">
            <?= ph('bot', 'Chỉ số hiệu suất KA AI', data_tag(false), '(7 ngày qua)') ?>
            <div class="perf">
                <?= ring(96, '#3ecf8e', 130, 'Hiệu suất') ?>
                <ul>
                    <li><?= icon('check', 'ico xs') ?> Xử lý nhiệm vụ: <b>98%</b></li>
                    <li><?= icon('check', 'ico xs') ?> Phản hồi trung bình: <b>1,2 giây</b></li>
                    <li><?= icon('check', 'ico xs') ?> Độ chính xác đề xuất: <b>95%</b></li>
                    <li><?= icon('check', 'ico xs') ?> Mức độ hài lòng: <b>97%</b></li>
                </ul>
            </div>
        </section>
        <section class="panel">
            <?= ph('settings', 'Nhiệm vụ KA AI đang xử lý', data_tag(false), '(5)') ?>
            <div class="hbars">
                <?php foreach ([['Phân tích hiệu quả chiến dịch 12.12', 78], ['Tổng hợp doanh số theo thương hiệu', 65], ['Dự báo tồn kho & đề xuất nhập hàng', 52], ['Đánh giá hiệu suất nhân sự tháng 12', 70], ['Tối ưu chi phí quảng cáo', 88]] as [$n, $v]): ?>
                    <div style="grid-template-columns:1fr 44px"><span><p><?= e($n) ?></p><?= bar($v, $v >= 70 ? 'green' : 'yellow') ?></span><b><?= $v ?>%</b></div>
                <?php endforeach; ?>
            </div>
        </section>
        <section class="panel">
            <?= ph('shield', 'Cảnh báo & Gợi ý thông minh', '<span class="pill red">3</span>') ?>
            <ul class="list alert-list">
                <li><?= icon('shield') ?><span class="t" style="white-space:normal">Tồn kho sản phẩm Q.P sắp dưới mức an toàn (còn 1.200 sản phẩm).</span><a class="pill red" href="<?= e(url('kho')) ?>">Xử lý ngay</a></li>
                <li><?= icon('trending') ?><span class="t" style="white-space:normal">Chi phí quảng cáo tăng 15,8% so với tuần trước.</span><a class="pill gold" href="<?= e(url('marketing')) ?>">Xem phân tích</a></li>
                <li><?= icon('bulb') ?><span class="t" style="white-space:normal">Cơ hội tăng trưởng: mở rộng kênh TikTok Shop cho ALAN Farm.</span><a class="pill gold" href="<?= e(url('tiktok')) ?>">Xem đề xuất</a></li>
            </ul>
        </section>
    </div>

    <?= tiles([
        ['ka-ai', 'KA AI Trung tâm', 'apps'], ['kinh-doanh', 'KA Kinh doanh', 'cart'], ['marketing', 'KA Marketing', 'megaphone'],
        ['tai-chinh', 'KA Tài chính', 'coins'], ['nhan-su', 'KA Nhân sự', 'users'], ['kho', 'KA Vận hành', 'settings'],
        ['tri-thuc', 'Thư viện Prompt', 'book'], ['cong-viec', 'Tự động hóa', 'zap'], ['bao-cao', 'Báo cáo AI', 'chart'], ['cai-dat', 'Cài đặt KA AI', 'settings'],
    ], 'ka-ai') ?>
</div>

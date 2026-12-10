<?php
/** @var array $user @var array $info */
?>
<div class="dash">
    <?= hero('idcard', 'Thư ký CEO', 'Lịch làm việc · Việc cần duyệt · Nhắc việc · Ghi chú của ' . $user['name'], ['tq-ceo.jpg', 'tq-hq.jpg'],
        '<span class="hero-chip">' . icon('calendar', 'ico sm') . e(vn_weekday()) . ', ' . date('d/m/Y') . ' &nbsp;|&nbsp; Tuần ' . (int) date('W') . '</span>') ?>

    <div class="row c4">
        <?= kpi('calendar', 'Lịch hôm nay', '4 cuộc hẹn', '', 'Tiếp theo: 09:00 Họp BGĐ', true, url('lich-lam-viec')) ?>
        <?= kpi('shield', 'Chờ CEO phê duyệt', '6 đề xuất', '', '2 việc khẩn trong hôm nay', true, url('phe-duyet')) ?>
        <?= kpi('bell', 'Nhắc việc', '5 việc', '', '1 việc quá hạn') ?>
        <?= kpi('chat', 'Tin nhắn chưa đọc', '10 tin', '', 'Ban Giám đốc, Marketing, KOL/KOC', true, url('chat')) ?>
    </div>

    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c2">
                <section class="panel">
                    <?= ph('calendar', 'Lịch làm việc hôm nay', more_link('lich-lam-viec') . ' ' . data_tag(false)) ?>
                    <ul class="list">
                        <li><?= icon('clock') ?><time>08:00</time><span class="t">Lễ chào cờ đầu tuần · Sảnh chính</span><span class="pill red">Sự kiện</span></li>
                        <li><?= icon('clock') ?><time>09:00</time><span class="t">Họp Ban Giám đốc · Phòng họp</span><span class="pill blue">Cuộc họp</span></li>
                        <li><?= icon('clock') ?><time>13:30</time><span class="t">Review dự án Q.P · Phòng CEO</span><span class="pill blue">Công việc</span></li>
                        <li><?= icon('clock') ?><time>15:00</time><span class="t">Gặp đối tác Xanh Mart · Online</span><span class="pill green">Đối tác</span></li>
                    </ul>
                </section>
                <section class="panel">
                    <?= ph('shield', 'Việc chờ CEO phê duyệt', more_link('phe-duyet') . ' ' . data_tag(false)) ?>
                    <ul class="list">
                        <li><?= icon('megaphone') ?><span class="t">Ngân sách quảng cáo Tết Q.P · 350 triệu</span><span class="pill red">Khẩn</span></li>
                        <li><?= icon('coins') ?><span class="t">Thanh toán nguyên liệu serum · 412,5 triệu</span><span class="pill red">Khẩn</span></li>
                        <li><?= icon('handshake') ?><span class="t">Hợp đồng NPP miền Trung</span><span class="pill gold">12/12</span></li>
                        <li><?= icon('users') ?><span class="t">Tuyển 3 nhân sự livestream</span><span class="pill gold">13/12</span></li>
                    </ul>
                </section>
            </div>
            <div class="row c2">
                <section class="panel">
                    <?= ph('bell', 'Nhắc việc', data_tag(false)) ?>
                    <ul class="list">
                        <li><?= icon('flag') ?><span class="t">Gửi định hướng chiến dịch Tết cho Marketing</span><span class="pill red">Quá hạn</span></li>
                        <li><?= icon('flag') ?><span class="t">Xem báo cáo tồn kho tháng 11</span><time>Hôm nay</time></li>
                        <li><?= icon('flag') ?><span class="t">Chuẩn bị bài phát biểu tất niên</span><time>20/12</time></li>
                        <li><?= icon('flag') ?><span class="t">Chốt kế hoạch kinh doanh <?= (int) date('Y') + 1 ?></span><time>28/12</time></li>
                        <li><?= icon('flag') ?><span class="t">Ký quyết định thưởng KOC tháng 12</span><time>31/12</time></li>
                    </ul>
                </section>
                <section class="panel">
                    <?= ph('file', 'Ghi chú nhanh') ?>
                    <form data-demo-form="Đã lưu ghi chú (bản thử nghiệm, chưa lưu vào cơ sở dữ liệu)." class="note-form">
                        <textarea rows="6" placeholder="Ghi chú cho thư ký: việc cần nhắc, người cần gọi, ý tưởng..."></textarea>
                        <button class="btn-gold" type="submit"><?= icon('check', 'ico sm') ?>Lưu ghi chú</button>
                    </form>
                </section>
            </div>
        </div>
        <div class="dash-side">
            <?= ai_side('Thư ký AI của CEO', 'Chào ' . $user['name'] . '! Em giúp anh sắp lịch, nhắc việc và tóm tắt những gì cần xử lý trong ngày.', [
                ['calendar', 'Lịch làm việc hôm nay của tôi?'],
                ['shield', 'Có gì cần tôi phê duyệt?'],
                ['file', 'Soạn thư mời họp Ban Giám đốc'],
                ['chat', 'Tóm tắt tin nhắn chưa đọc'],
            ]) ?>
        </div>
    </div>
</div>

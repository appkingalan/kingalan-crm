<?php /** @var array $info @var array $user */ ?>
<div class="dash">
    <?= hero_deco('idcard', 'Nhân sự & KPI', 'Hồ sơ nhân sự · Chấm công · Tuyển dụng · KPI phòng ban', hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['users', 'check', 'user-plus', 'target']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c21">
                <section class="panel">
                    <?= ph('chart', 'KPI trung bình theo phòng ban', data_tag(false), '(%)') ?>
                    <?= chart_bars(['Marketing', 'KOL/KOC', 'TMĐT', 'Kinh doanh', 'Tài chính', 'Kho', 'Hành chính'], [92, 104, 96, 88, 95, 90, 97], ['labels' => true, 'height' => 230, 'plan' => [100, 100, 100, 100, 100, 100, 100]]) ?>
                </section>
                <section class="panel">
                    <?= ph('pie', 'Cơ cấu nhân sự', data_tag(false)) ?>
                    <div class="donut-wrap">
                        <?= chart_donut([['Kinh doanh & TMĐT', 38, '#f2c351'], ['Marketing & KOL', 27, '#2f80ff'], ['Vận hành & Kho', 22, '#46d35a'], ['Văn phòng', 13, '#b9c2d6']], '320', 'nhân viên', 140) ?>
                        <ul class="legend" style="min-width:150px;gap:8px">
                            <li><i style="background:#f2c351;color:#f2c351"></i><span>Kinh doanh & TMĐT</span><b>38%</b></li>
                            <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Marketing & KOL</span><b>27%</b></li>
                            <li><i style="background:#46d35a;color:#46d35a"></i><span>Vận hành & Kho</span><b>22%</b></li>
                            <li><i style="background:#b9c2d6;color:#b9c2d6"></i><span>Văn phòng</span><b>13%</b></li>
                        </ul>
                    </div>
                </section>
            </div>
            <?= table_panel($info['table'], 'target') ?>
            <div class="row c2">
                <?= list_panel($info['side'], 'gift', 'gift') ?>
                <section class="panel">
                    <?= ph('user-plus', 'Tuyển dụng đang mở', data_tag(false)) ?>
                    <ul class="list">
                        <li><?= icon('video') ?><span class="t">Nhân sự livestream (3)</span><span class="pill gold">Chờ CEO duyệt</span></li>
                        <li><?= icon('megaphone') ?><span class="t">Chuyên viên Ads TikTok (1)</span><span class="pill blue">Phỏng vấn</span></li>
                        <li><?= icon('package') ?><span class="t">Nhân viên kho Bình Dương (2)</span><span class="pill green">Đang nhận hồ sơ</span></li>
                    </ul>
                </section>
            </div>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Nhân sự', 'Em theo dõi chấm công, KPI và nhắc các việc tuyển dụng, sinh nhật, đào tạo.', [
                ['target', 'Phòng nào KPI thấp nhất?'], ['users', 'Hôm nay ai nghỉ phép?'], ['user-plus', 'Tiến độ tuyển dụng'], ['gift', 'Sinh nhật tuần này'],
            ]) ?>
        </div>
    </div>
</div>

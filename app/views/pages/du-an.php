<?php /** @var array $info @var array $user */ ?>
<div class="dash">
    <?= hero_deco('layers', 'Quản lý dự án', 'Tiến độ dự án toàn tập đoàn và từng thương hiệu', hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['folder', 'check', 'clock', 'trophy']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c3">
                <?php foreach ([['Ra mắt serum Q.P mùa Tết', 'Marketing', 78, 'qp-cosmetique.png'], ['Mở 20 đại lý ALAN Farm miền Tây', 'Kinh doanh', 45, 'alan-farm.png'], ['Hệ thống KING ALAN AI OS', 'Ban Công nghệ', 20, 'ka-mark.png']] as [$n, $o, $v, $logo]): ?>
                    <section class="panel proj-card">
                        <div class="proj"><img src="<?= e(asset('img/' . $logo)) ?>" alt=""><span><b style="font-size:14.5px"><?= e($n) ?></b><br><small class="muted"><?= e($o) ?></small></span><?= ring($v, $v >= 70 ? '#3ecf8e' : '#f2c351', 64) ?></div>
                        <?= bar($v) ?>
                    </section>
                <?php endforeach; ?>
            </div>
            <?= table_panel($info['table'], 'layers') ?>
            <div class="row c2">
                <section class="panel">
                    <?= ph('pie', 'Trạng thái dự án', data_tag(false)) ?>
                    <div class="donut-wrap">
                        <?= chart_donut([['Đúng tiến độ', 10, '#46d35a'], ['Chậm tiến độ', 3, '#f2c351'], ['Tạm dừng', 1, '#b9c2d6']], '14', 'dự án', 130) ?>
                        <ul class="legend" style="min-width:140px;gap:8px">
                            <li><i style="background:#46d35a;color:#46d35a"></i><span>Đúng tiến độ</span><b>10</b></li>
                            <li><i style="background:#f2c351;color:#f2c351"></i><span>Chậm tiến độ</span><b>3</b></li>
                            <li><i style="background:#b9c2d6;color:#b9c2d6"></i><span>Tạm dừng</span><b>1</b></li>
                        </ul>
                    </div>
                </section>
                <?= list_panel($info['side'], 'flag', 'flag') ?>
            </div>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Dự án', 'Em theo dõi tiến độ, cảnh báo dự án chậm và nhắc các mốc sắp tới.', [
                ['clock', 'Dự án nào đang chậm?'], ['flag', 'Mốc quan trọng tuần này'], ['users', 'Ai đang quá tải việc?'], ['file', 'Báo cáo tiến độ tuần'],
            ]) ?>
        </div>
    </div>
</div>

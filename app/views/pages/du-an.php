<?php /** @var array $info @var array $user */ ?>
<div class="dash">
    <?= hero_deco('layers', 'Quản lý dự án', 'Tiến độ dự án toàn tập đoàn và từng thương hiệu', hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['folder', 'check', 'clock', 'trophy']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c3">
                <?php
                $cards = [['Ra mắt serum Q.P mùa Tết', 'Marketing', 78, 'qp-cosmetique.png', ''], ['Mở 20 đại lý ALAN Farm miền Tây', 'Kinh doanh', 45, 'alan-farm.png', ''], ['Hệ thống KING ALAN AI OS', 'Ban Công nghệ', 20, 'ka-mark.png', '']];
                if (isset($info['cards'])) {
                    $logos = ['Q.P Cosmétique' => 'qp-cosmetique.png', 'ALAN Farm' => 'alan-farm.png'];
                    $cards = array_map(static fn ($p) => [$p['name'], Users::names()[$p['owner']] ?? ($p['status'] ?? ''), (float) $p['progress'], $logos[$p['brand'] ?? ''] ?? 'ka-mark.png', url('ql', ['e' => 'projects', 'id' => $p['id']])], $info['cards']);
                }
                foreach ($cards as [$n, $o, $v, $logo, $href]): ?>
                    <<?= $href ? 'a href="' . e($href) . '"' : 'section' ?> class="panel proj-card">
                        <div class="proj"><img src="<?= e(asset('img/' . $logo)) ?>" alt=""><span><b style="font-size:14.5px"><?= e($n) ?></b><br><small class="muted"><?= e($o) ?></small></span><?= ring($v, $v >= 70 ? '#3ecf8e' : '#f2c351', 64) ?></div>
                        <?= bar($v) ?>
                    </<?= $href ? 'a' : 'section' ?>>
                <?php endforeach; ?>
            </div>
            <?= table_panel($info['table'], 'layers') ?>
            <div class="row c2">
                <section class="panel">
                    <?php $dn = $info['donut'] ?? [['Đúng tiến độ', 10, '#46d35a'], ['Chậm tiến độ', 3, '#f2c351'], ['Tạm dừng', 1, '#b9c2d6']]; $dt = array_sum(array_column($dn, 1)); ?>
                    <?= ph('pie', 'Trạng thái dự án', data_tag(isset($info['donut']))) ?>
                    <div class="donut-wrap">
                        <?= chart_donut($dt ? $dn : [['Chưa có', 1, '#3a4a6b']], num($dt), 'dự án', 130) ?>
                        <ul class="legend" style="min-width:140px;gap:8px">
                            <?php foreach ($dn as [$l, $v, $c]): ?><li><i style="background:<?= $c ?>;color:<?= $c ?>"></i><span><?= e($l) ?></span><b><?= num($v) ?></b></li><?php endforeach; ?>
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

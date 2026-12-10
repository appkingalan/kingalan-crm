<?php /** @var array $info @var array $user */ $real = !empty($info['real']); ?>
<div class="dash">
    <?= hero('video', 'Nội dung & Truyền thông', 'Ý tưởng · Kịch bản · Sản xuất video · Lịch đăng · Hiệu quả nội dung', ['chat-mkt.jpg'], hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['video', 'clock', 'shield', 'eye']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <section class="panel">
                <?= ph('layers', 'Quy trình sản xuất nội dung', data_tag($real)) ?>
                <div class="pipeline">
                    <?php foreach ($info['pipeline'] ?? [['bulb', 'Ý tưởng', 9], ['file', 'Kịch bản', 7], ['video', 'Quay phim', 5], ['layers', 'Dựng phim', 9], ['shield', 'Chờ duyệt', 6], ['send', 'Đã đăng', 50]] as $i => [$ic, $n, $c]): ?>
                        <<?= $real ? 'a href="' . e(url('ql', ['e' => 'contents', 'stage' => $n])) . '"' : 'div' ?> class="pipe-step"><span class="room-ico"><?= icon($ic) ?></span><b><?= $c ?></b><small><?= e($n) ?></small></<?= $real ? 'a' : 'div' ?>>
                    <?php endforeach; ?>
                </div>
            </section>
            <div class="row c21">
                <?php if ($real): ?>
                    <section class="panel">
                        <?= ph('chart', 'Lượt xem theo tuần', data_tag(true), '(nội dung đã đăng)') ?>
                        <?= chart_line($info['weeks']['labels'], $info['weeks']['values'], ['labels' => true, 'height' => 220]) ?>
                    </section>
                    <?= donut_panel('pie', 'Nội dung theo kênh', $info['channels'], num(array_sum(array_column($info['channels'], 1))), 'nội dung') ?>
                <?php else: ?>
                <section class="panel">
                    <?= ph('chart', 'Lượt xem theo tuần', data_tag(false), '(nghìn lượt)') ?>
                    <?= chart_line(['T1', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'T8'], [210, 260, 240, 330, 380, 420, 520, 610], ['labels' => true, 'height' => 220]) ?>
                </section>
                <section class="panel">
                    <?= ph('pie', 'Nội dung theo kênh', data_tag(false)) ?>
                    <div class="donut-wrap">
                        <?= chart_donut([['TikTok', 54, '#f2c351'], ['Facebook / Reels', 24, '#2f80ff'], ['Shopee Video', 14, '#ff7a45'], ['YouTube Shorts', 8, '#46d35a']], '86', 'nội dung', 140) ?>
                        <ul class="legend" style="min-width:150px;gap:8px">
                            <li><i style="background:#f2c351;color:#f2c351"></i><span>TikTok</span><b>54%</b></li>
                            <li><i style="background:#2f80ff;color:#2f80ff"></i><span>Facebook / Reels</span><b>24%</b></li>
                            <li><i style="background:#ff7a45;color:#ff7a45"></i><span>Shopee Video</span><b>14%</b></li>
                            <li><i style="background:#46d35a;color:#46d35a"></i><span>YouTube Shorts</span><b>8%</b></li>
                        </ul>
                    </div>
                </section>
                <?php endif; ?>
            </div>
            <?= table_panel($info['table'], 'calendar') ?>
            <?= list_panel($info['side'], 'bulb', 'bulb') ?>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Nội dung', 'Em gợi ý ý tưởng, viết kịch bản video và nhắc lịch đăng cho phòng Media.', [
                ['bulb', 'Gợi ý 5 ý tưởng video tuần này'], ['file', 'Viết kịch bản review serum Q.P'], ['calendar', 'Lịch đăng tuần này'], ['eye', 'Video nào nhiều lượt xem nhất?'],
            ]) ?>
        </div>
    </div>
</div>

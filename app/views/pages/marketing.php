<?php /** @var array $info @var array $user */ ?>
<div class="dash">
    <?= hero('megaphone', 'Marketing & Quảng cáo', 'Chiến dịch · Ngân sách quảng cáo · Hiệu quả theo kênh', ['chat-mkt.jpg'], hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['wallet', 'trending', 'users', 'coins']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <?php
            $pal = ['#f2c351', '#2f80ff', '#ff7a45', '#46d35a', '#b07cff', '#36d1c4', '#ff5d8f', '#b9c2d6'];
            $bc = $info['by_channel'] ?? []; usort($bc, static fn ($a, $b) => $b['sp'] <=> $a['sp']);
            $mil = static fn ($v) => round((float) $v / 1e6, 1);
            ?>
            <div class="row c21">
                <section class="panel">
                    <?= ph('chart', 'Chi phí & doanh thu quảng cáo theo kênh', data_tag(true), '(triệu đồng, 90 ngày)') ?>
                    <?php if ($bc): ?>
                        <?= chart_bars(array_column($bc, 'ch'), array_map($mil, array_column($bc, 'sp')), ['plan' => array_map($mil, array_column($bc, 'rv')), 'height' => 230, 'labels' => true]) ?>
                        <p class="muted" style="margin:4px 0 0;font-size:12px">Cột vàng: đã chi · nét đứt xanh: doanh thu mang về (từ chiến dịch đã nhập)</p>
                    <?php else: ?>
                        <p class="muted empty">Chưa có chiến dịch nào trong 90 ngày. <a href="<?= e(url('ql', ['e' => 'campaigns', 'new' => 1])) ?>">Tạo chiến dịch</a> · số TikTok Ads thật xem ở <a href="<?= e(url('tiktok-ads')) ?>">Quảng cáo TikTok</a></p>
                    <?php endif; ?>
                </section>
                <section class="panel">
                    <?= ph('pie', 'Ngân sách theo kênh', data_tag(true), '(chiến dịch đang chạy)') ?>
                    <?php $segs = []; foreach ($bc as $i => $r) { if ((float) $r['bud'] > 0) { $segs[] = [(string) $r['ch'], (float) $r['bud'], $pal[count($segs) % 8]]; } } $bt = array_sum(array_column($segs, 1)); ?>
                    <?php if ($segs): ?>
                    <div class="donut-wrap">
                        <?= chart_donut($segs, money_short($bt), 'Ngân sách', 140) ?>
                        <ul class="legend" style="min-width:150px;gap:8px">
                            <?php foreach ($segs as [$n, $v, $col]): ?>
                                <li><i style="background:<?= $col ?>;color:<?= $col ?>"></i><span><?= e($n) ?></span><b><?= num(100 * $v / $bt) ?>%</b></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php else: ?>
                        <p class="muted empty">Chưa có chiến dịch đang chạy có ngân sách.</p>
                    <?php endif; ?>
                </section>
            </div>
            <?php
            // Chiến dịch đang chạy cần xem lại: vượt ngân sách hoặc chi rồi mà doanh thu < chi phí (ROAS < 1)
            try {
                $bad = Records::query("SELECT id, name, channel, budget, spend, revenue FROM ka_campaigns WHERE status = 'Đang chạy' AND spend > 0 AND ((budget > 0 AND spend > budget) OR COALESCE(revenue, 0) < spend) ORDER BY spend - COALESCE(revenue, 0) DESC LIMIT 8");
            } catch (Throwable) {
                $bad = [];
            }
            if ($bad): ?>
                <section class="panel" id="cd-xem-lai">
                    <?= ph('flag', 'Chiến dịch đang chạy cần xem lại', '<span class="pill red">' . count($bad) . '</span>', 'Vượt ngân sách hoặc doanh thu mang về thấp hơn số đã chi (ROAS dưới 1). Cập nhật số mới nhất, hoặc tạm dừng / chỉnh lại.') ?>
                    <ul class="list">
                        <?php foreach ($bad as $c): $sp = (float) $c['spend']; $bd = (float) $c['budget']; $rv = (float) $c['revenue']; ?>
                            <li><?= icon('megaphone') ?><a class="t" href="<?= e(url('ql', ['e' => 'campaigns', 'id' => $c['id']])) ?>"><?= e($c['name']) ?><br><small class="muted"><?= e((string) $c['channel']) ?> · đã chi <?= e(money_short($sp)) ?><?= $bd > 0 ? ' / ngân sách ' . e(money_short($bd)) : '' ?> · doanh thu <?= e(money_short($rv)) ?></small></a>
                                <span><?= $bd > 0 && $sp > $bd ? cell_html('bad|Vượt ' . num(round(100 * ($sp / $bd - 1))) . '%') : '' ?> <?= $rv < $sp ? cell_html('warn|ROAS ' . num($rv / $sp, 1)) : '' ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?= table_panel($info['table'], 'megaphone') ?>
            <div class="row c2">
                <?= list_panel($info['side'], 'calendar', 'calendar') ?>
                <section class="panel">
                    <?= ph('target', 'Hiệu quả theo kênh (ROAS)', more_link_url(url('bao-cao-quang-cao')) . data_tag(true)) ?>
                    <?php $ro = array_values(array_filter(array_map(static fn ($r) => (float) $r['sp'] > 0 ? [$r['ch'], (float) $r['rv'] / (float) $r['sp']] : null, $bc))); usort($ro, static fn ($a, $b) => $b[1] <=> $a[1]); $mx = max(1, ...array_column($ro, 1) ?: [1]); ?>
                    <?php if ($ro): ?>
                    <div class="hbars">
                        <?php foreach ($ro as $i => [$n, $v]): ?>
                            <div><span class="muted"><?= $i + 1 ?>.</span><span><p><?= e($n) ?></p><?= bar($v / $mx * 100, $v >= 4 ? 'green' : ($v >= 1 ? 'yellow' : 'red')) ?></span><b><?= num($v, 1) ?></b></div>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                        <p class="muted empty">Chưa có chiến dịch nào ghi chi phí.</p>
                    <?php endif; ?>
                </section>
            </div>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Marketing', 'Em gợi ý nội dung, tối ưu ngân sách và theo dõi ROAS từng chiến dịch cho anh.', [
                ['sparkles', 'Soạn caption Tết cho Q.P'], ['target', 'Kênh nào ROAS cao nhất?'], ['wallet', 'Đề xuất phân bổ ngân sách'], ['calendar', 'Lịch nội dung tuần này'],
            ]) ?>
        </div>
    </div>
</div>

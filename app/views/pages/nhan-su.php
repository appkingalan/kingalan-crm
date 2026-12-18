<?php /** @var array $info @var array $user */ ?>
<div class="dash">
    <?= hero_deco('idcard', 'Nhân sự & KPI', 'Hồ sơ nhân sự · Chấm công · Tuyển dụng · KPI phòng ban', hero_buttons($info)) ?>
    <?= kpi_row($info['stats'], ['users', 'check', 'user-plus', 'target']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <?php
            $pal = ['#f2c351', '#2f80ff', '#46d35a', '#ff7a45', '#b07cff', '#36d1c4', '#ff5d8f', '#b9c2d6'];
            $kd = $info['kpi_dept'] ?? []; usort($kd, static fn ($a, $b) => $b['v'] <=> $a['v']);
            $sc = $info['structure'] ?? []; usort($sc, static fn ($a, $b) => $b['c'] <=> $a['c']);
            $tot = array_sum(array_column($sc, 'c'));
            $short = static fn (string $n) => mb_strlen($n) > 12 ? mb_substr($n, 0, 11) . '…' : $n;
            ?>
            <div class="row c21">
                <section class="panel">
                    <?= ph('chart', 'KPI trung bình theo phòng ban', data_tag(true), '(% hoàn thành, tháng ' . date('m/Y') . ')') ?>
                    <?php if ($kd): ?>
                        <?= chart_bars(array_map(static fn ($r) => $short((string) $r['n']), $kd), array_map(static fn ($r) => round((float) $r['v']), $kd), ['labels' => true, 'height' => 230, 'plan' => array_fill(0, count($kd), 100)]) ?>
                        <p class="muted" style="margin:4px 0 0;font-size:12px">Cột vàng: % hoàn thành KPI · nét đứt: mục tiêu 100%</p>
                    <?php else: ?>
                        <p class="muted empty">Chưa có KPI nào cho tháng này. <a href="<?= e(url('ql', ['e' => 'kpis', 'new' => 1])) ?>">Giao KPI</a></p>
                    <?php endif; ?>
                </section>
                <section class="panel">
                    <?= ph('pie', 'Cơ cấu nhân sự', data_tag(true)) ?>
                    <?php if ($sc): ?>
                    <div class="donut-wrap">
                        <?php $segs = []; foreach (array_slice($sc, 0, 8) as $i => $r) { $segs[] = [(string) $r['n'], (int) $r['c'], $pal[$i % 8]]; } ?>
                        <?= chart_donut($segs, num($tot), 'nhân sự', 140) ?>
                        <ul class="legend" style="min-width:150px;gap:8px">
                            <?php foreach ($segs as [$n, $c, $col]): ?>
                                <li><i style="background:<?= $col ?>;color:<?= $col ?>"></i><span><?= e($n) ?></span><b><?= num($c) ?></b></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php else: ?>
                        <p class="muted empty">Chưa có hồ sơ nhân sự. <a href="<?= e(url('ql', ['e' => 'employees', 'new' => 1])) ?>">Thêm nhân sự</a></p>
                    <?php endif; ?>
                </section>
            </div>
            <?php try { $slow = KpiAuto::behind(); } catch (Throwable) { $slow = []; } if ($slow): ?>
                <section class="panel" id="kpi-cham">
                    <?= ph('target', 'KPI tháng này đang chậm', '<span class="pill red">' . count($slow) . ' chỉ tiêu</span>', 'Dự báo cuối tháng nếu giữ nhịp hiện tại. Người được giao nhận nhắc ngày 10 và 20 khi dự báo dưới 80%.') ?>
                    <ul class="list">
                        <?php foreach (array_slice($slow, 0, 10) as $k): $pc = $k['pace']; ?>
                            <li><?= icon('target') ?><a class="t" href="<?= e(url('ql', ['e' => 'kpis', 'id' => $k['id']])) ?>"><?= e(($k['emp'] ?: ($k['dept'] ?: 'Cả công ty')) . ' · ' . $k['metric']) ?><br><small class="muted"><?= e('Đạt ' . KpiAuto::fmt((float) $k['actual']) . '/' . KpiAuto::fmt((float) $k['target']) . ' ' . trim((string) ($k['unit'] ?? '')) . ' (' . KpiAuto::fmt($pc['rate']) . '%, đã qua ' . KpiAuto::fmt($pc['time']) . '% tháng) · cần khoảng ' . KpiAuto::fmt($pc['per_day']) . '/ngày') ?></small></a>
                                <span class="pill <?= $pc['state'] === 'bad' ? 'red' : 'gold' ?>">Dự báo <?= num($pc['forecast']) ?>%</span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?= table_panel($info['table'], 'target') ?>
            <div class="row c2">
                <?= list_panel($info['side'], 'gift', 'gift') ?>
                <section class="panel">
                    <?= ph('user-plus', 'Tuyển dụng đang mở', more_link_url(url('ql', ['e' => 'recruitments'])) . data_tag(true)) ?>
                    <?php $deps = Records::options('departments'); $tone = ['Chờ CEO duyệt' => 'gold', 'Phỏng vấn' => 'blue', 'Đang nhận hồ sơ' => 'green']; ?>
                    <?php if (!empty($info['recruit'])): ?>
                    <ul class="list">
                        <?php foreach ($info['recruit'] as $r): ?>
                            <li><?= icon('user-plus') ?><a class="t" href="<?= e(url('ql', ['e' => 'recruitments', 'id' => $r['id']])) ?>"><?= e($r['position']) ?> (<?= num((int) $r['hired']) ?>/<?= num((int) ($r['quantity'] ?: 1)) ?>)<?= !empty($deps[(int) $r['department_id']]) ? ' · ' . e($deps[(int) $r['department_id']]) : '' ?></a><span class="pill <?= $tone[$r['status']] ?? 'blue' ?>"><?= e($r['status']) ?></span></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php else: ?>
                        <p class="muted empty">Chưa có vị trí nào đang tuyển. <a href="<?= e(url('ql', ['e' => 'recruitments', 'new' => 1])) ?>">Mở vị trí tuyển dụng</a></p>
                    <?php endif; ?>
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

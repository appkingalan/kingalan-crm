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
            <?php
            // Nhân sự vào làm 12 tháng (theo ngày vào làm), chỉ khi có dữ liệu thật
            $hire = [];
            try {
                foreach (Records::query("SELECT DATE_FORMAT(start_date, '%Y-%m') m, COUNT(*) c, SUM(status = 'Nghỉ việc') q FROM ka_employees WHERE start_date >= ? GROUP BY m", [date('Y-m-01', strtotime('-11 months', strtotime(date('Y-m-01'))))]) as $r) {
                    $hire[$r['m']] = [(int) $r['c'], (int) $r['q']];
                }
            } catch (Throwable) {
            }
            if (array_sum(array_column($hire, 0)) > 0):
                $hl = $hv = [];
                for ($i = 11; $i >= 0; $i--) { $m = date('Y-m', strtotime("-$i months", strtotime(date('Y-m-01')))); $hl[] = substr($m, 5, 2) . '/' . substr($m, 2, 2); $hv[] = $hire[$m][0] ?? 0; }
                $hN = array_sum($hv); $hQ = array_sum(array_column($hire, 1)); ?>
                <section class="panel" id="vao-lam">
                    <?= ph('user-plus', 'Nhân sự vào làm 12 tháng', '<span class="pill gold">' . num($hN) . ' người</span>', 'Theo ngày vào làm trong hồ sơ.' . ($hQ ? ' Trong số này ' . num($hQ) . ' người đã nghỉ việc (' . num(round(100 * $hQ / $hN)) . '%): xem lại khâu tuyển / thử việc nếu tỉ lệ cao.' : '')) ?>
                    <?= chart_bars($hl, $hv, ['labels' => true, 'height' => 180]) ?>
                </section>
            <?php endif; ?>
            <?php try { $slow = KpiAuto::behind(); } catch (Throwable) { $slow = []; } if ($slow): ?>
                <section class="panel" id="kpi-cham">
                    <?= ph('target', 'KPI tháng này đang chậm', '<span class="pill red">' . count($slow) . ' chỉ tiêu</span>', 'Dự báo cuối tháng nếu giữ nhịp hiện tại. Người được giao nhận nhắc ngày 10 và 20 khi dự báo dưới 80%.') ?>
                    <ul class="list">
                        <?php foreach (array_slice($slow, 0, 10) as $k): $pc = $k['pace']; ?>
                            <li><?= icon('target') ?><a class="t" href="<?= e(url('ql', ['e' => 'kpis', 'id' => $k['id']])) ?>"><?= e(($k['emp'] ?: ($k['dept'] ?: 'Cả công ty')) . ' · ' . $k['metric']) ?><br><small class="muted"><?= e('Đạt ' . RevLock::goal($k, KpiAuto::fmt((float) $k['actual'])) . '/' . RevLock::goal($k, KpiAuto::fmt((float) $k['target'])) . ' ' . trim((string) ($k['unit'] ?? '')) . ' (' . KpiAuto::fmt($pc['rate']) . '%, đã qua ' . KpiAuto::fmt($pc['time']) . '% tháng) · cần khoảng ' . RevLock::goal($k, KpiAuto::fmt($pc['per_day'])) . '/ngày') ?></small></a>
                                <span class="pill <?= $pc['state'] === 'bad' ? 'red' : 'gold' ?>">Dự báo <?= num($pc['forecast']) ?>%</span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?php try { $sdP = StaffDates::probation(14); $sdA = StaffDates::anniversaries(30); $sdC = StaffDates::contracts(30); } catch (Throwable) { $sdP = $sdA = $sdC = []; } if ($sdP || $sdA || $sdC): $sdNm = Users::names(); ?>
                <section class="panel" id="moc-nhan-su">
                    <?= ph('idcard', 'Mốc nhân sự', ($sdC ? '<a class="pill red" href="' . e(url('ql', ['e' => 'employees', 'hd' => 1])) . '" title="Mở danh sách để đổi hàng loạt ngày hết hạn sau khi gia hạn">' . count($sdC) . ' hợp đồng sắp hết hạn ›</a> ' : '') . ($sdP ? '<span class="pill gold">' . count($sdP) . ' sắp hết thử việc</span>' : ''), 'Hợp đồng lao động nhắc trước 30 và 7 ngày. Thử việc ' . StaffDates::probationDays() . ' ngày tính từ ngày vào làm, nhắc trước 7 ngày; kỷ niệm năm làm việc báo đúng ngày.') ?>
                    <?php if (!isset($lvMe)) { $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; } ?>
                    <ul class="list">
                        <?php foreach ($sdC as $c): ?>
                            <li><?= icon('file') ?><a class="t" href="<?= e(url('ql', ['e' => 'employees', 'id' => $c['id']])) ?>"><?= e($c['name']) ?><?= $c['position'] ? ' · ' . e($c['position']) : '' ?><br><small class="<?= $c['in'] < 0 ? 'bad' : 'muted' ?>">Hợp đồng <?= e(mb_strtolower($c['type'] ?: 'lao động')) ?> hết hạn <?= e(date('d/m/Y', strtotime($c['end']))) ?> · <?= $c['in'] < 0 ? 'đã quá ' . num(-$c['in']) . ' ngày' : ($c['in'] === 0 ? 'hôm nay' : 'còn ' . num($c['in']) . ' ngày') ?></small></a>
                                <span class="row-acts"><a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1, 'title' => 'Gia hạn / ký mới hợp đồng ' . $c['name'], 'deadline' => date('Y-m-d\T17:00', strtotime(max(date('Y-m-d', strtotime($c['end'] . ' -3 day')), date('Y-m-d')))), 'priority' => $c['in'] <= 7 ? 'Cao' : 'Bình thường', 'description' => 'Hợp đồng hết hạn ' . date('d/m/Y', strtotime($c['end'])) . '. Đánh giá, thống nhất điều khoản, ký phụ lục gia hạn hoặc hợp đồng mới (sau 2 lần xác định thời hạn phải ký không xác định thời hạn), cập nhật ngày hết hạn trong hồ sơ.', 'back' => url('nhan-su') . '#moc-nhan-su'] + ($c['manager'] ? ['assignee' => $c['manager']] : []))) ?>">Giao gia hạn</a></span></li>
                        <?php endforeach; ?>
                        <?php foreach ($sdP as $p): ?>
                            <li><?= icon('idcard') ?><a class="t" href="<?= e(url('ql', ['e' => 'employees', 'id' => $p['id']])) ?>"><?= e($p['name']) ?><?= $p['position'] ? ' · ' . e($p['position']) : '' ?><br><small class="<?= $p['in'] < 0 ? 'bad' : 'muted' ?>">Hết thử việc <?= e(date('d/m/Y', strtotime($p['end']))) ?> · <?= $p['in'] < 0 ? 'đã quá ' . num(-$p['in']) . ' ngày' : ($p['in'] === 0 ? 'hôm nay' : 'còn ' . num($p['in']) . ' ngày') ?><?= $p['manager'] ? ' · QL: ' . e($sdNm[$p['manager']] ?? $p['manager']) : '' ?></small></a>
                                <span class="row-acts">
                                    <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'tasks', 'new' => 1, 'title' => 'Đánh giá thử việc ' . $p['name'], 'deadline' => date('Y-m-d\T17:00', strtotime(max($p['end'], date('Y-m-d')))), 'priority' => 'Cao', 'description' => 'Thử việc từ ' . date('d/m/Y', strtotime($p['start'])) . ' đến ' . date('d/m/Y', strtotime($p['end'])) . '. Đánh giá kết quả công việc, thái độ, KPI; đề xuất chuyển chính thức hoặc dừng.', 'back' => url('nhan-su') . '#moc-nhan-su'] + ($p['manager'] ? ['assignee' => $p['manager']] : []))) ?>">Giao đánh giá</a>
                                    <?php if (Perm::isManager()): ?><form method="post" action="<?= e(url('ns-chinh-thuc', ['id' => $p['id']])) ?>" class="inline-form" data-confirm="Chuyển <?= e($p['name']) ?> sang nhân viên chính thức?"><?= csrf_field() ?><button class="btn-gold sm">Chính thức</button></form><?php endif; ?>
                                </span></li>
                        <?php endforeach; ?>
                        <?php foreach ($sdA as $a): ?>
                            <li><?= icon('gift') ?><a class="t" href="<?= e(url('ql', ['e' => 'employees', 'id' => $a['id']])) ?>"><?= e($a['name']) ?> tròn <?= num($a['years']) ?> năm làm việc<br><small class="muted"><?= e(date('d/m', strtotime($a['date']))) ?> · <?= $a['in'] === 0 ? 'hôm nay' : 'còn ' . num($a['in']) . ' ngày' ?></small></a><span class="pill green"><?= num($a['years']) ?> năm</span></li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
            <?php try { $lvToday = date('Y-m-d'); $lvSoon = Leave::between($lvToday, date('Y-m-d', strtotime('+14 day'))); $lvMe = Leave::balance((string) $user['username']); $lvAll = Perm::isManager() ? Leave::balances() : []; } catch (Throwable) { $lvSoon = $lvAll = []; $lvMe = null; } if ($lvMe !== null): $lvNow = array_filter($lvSoon, static fn ($l) => $l['status'] === 'Đã duyệt' && $l['from'] <= $lvToday && $l['to'] >= $lvToday); ?>
                <section class="panel" id="nghi-phep">
                    <?= ph('users', 'Nghỉ phép', '<a class="more" href="' . e(url('ql', ['e' => 'approvals', 'new' => 1, 'kind' => Leave::KIND, 'title' => 'Xin nghỉ phép', 'leave_from' => date('Y-m-d', strtotime(date('N', strtotime('+1 day')) === '7' ? '+2 day' : '+1 day')), 'back' => url('nhan-su') . '#nghi-phep'])) . '">' . icon('plus', 'ico xs') . ' Xin nghỉ phép</a>', 'Phép năm ' . num(Leave::quota()) . ' ngày/người, không tính Chủ nhật. Bạn còn ' . num($lvMe['left']) . ' ngày' . ($lvMe['pending'] > 0 ? ' (' . num($lvMe['pending']) . ' ngày đang chờ duyệt)' : '') . '.') ?>
                    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>
                    <p><b><?= $lvNow ? num(count($lvNow)) . ' người nghỉ hôm nay: ' : 'Hôm nay không ai nghỉ phép.' ?></b><?= e(implode(', ', array_column($lvNow, 'name'))) ?></p>
                    <?php if ($lvSoon): ?>
                        <ul class="list">
                            <?php foreach ($lvSoon as $l): ?>
                                <li><?= icon('clock') ?><a class="t" href="<?= e(url('ql', ['e' => 'approvals', 'id' => $l['id']])) ?>"><?= e($l['name']) ?> · <?= e(date('d/m', strtotime($l['from']))) ?><?= $l['to'] !== $l['from'] ? '–' . e(date('d/m', strtotime($l['to']))) : '' ?> (<?= num($l['days']) ?> ngày)<br><small class="muted"><?= e($l['title']) ?></small></a>
                                    <span class="pill <?= $l['status'] === 'Đã duyệt' ? 'green' : 'gold' ?>"><?= e($l['status']) ?></span></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?><p class="muted">14 ngày tới chưa có lịch nghỉ.</p><?php endif; ?>
                    <?php if ($lvAll): ?>
                        <details class="cash-open"><summary>Phép năm <?= date('Y') ?> từng người</summary>
                            <div class="table-wrap"><table class="table"><thead><tr><th>Nhân sự</th><th class="num">Đã nghỉ</th><th class="num">Chờ duyệt</th><th class="num">Còn lại</th></tr></thead><tbody>
                            <?php foreach ($lvAll as $b): ?>
                                <tr><td><?= e($b['name']) ?></td><td class="num"><?= num($b['used']) ?></td><td class="num <?= $b['pending'] > 0 ? 'warn' : 'muted' ?>"><?= $b['pending'] > 0 ? num($b['pending']) : '—' ?></td><td class="num <?= $b['left'] < 0 ? 'bad' : '' ?>"><b><?= num($b['left']) ?></b></td></tr>
                            <?php endforeach; ?>
                            </tbody></table></div>
                            <?php if (Perm::isAdmin()): ?>
                                <form method="post" action="<?= e(url('phep-nam')) ?>" class="form cfo-limit-form" style="margin-top:8px"><?= csrf_field() ?>
                                    <label><span>Phép năm mỗi người (ngày)</span><input name="quota" type="number" min="1" max="60" value="<?= e((string) Leave::quota()) ?>"></label>
                                    <button class="btn-gold"><?= icon('check', 'ico sm') ?> Lưu</button></form>
                            <?php endif; ?>
                        </details>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if (Handover::can() && ($hvList = Handover::pending())): ?>
                <section class="panel" id="ban-giao">
                    <?= ph('users', 'Cần bàn giao', '<span class="pill red">' . num(count($hvList)) . ' người</span>', 'nhân sự đã nghỉ / khoá tài khoản vẫn còn giữ việc, khách, đơn') ?>
                    <?php foreach ($hvList as $hv): $hvFrom = $hv['user']; $hvCounts = $hv['counts']; $hvBack = url('nhan-su') . '#ban-giao'; ?>
                        <div class="hv-row"><a href="<?= e(url('ql', ['e' => 'employees', 'id' => $hv['emp_id']])) ?>"><b><?= e($hv['name']) ?></b></a><?php require APP_PATH . '/views/records/_handover.php'; ?></div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
            <?php $asSt = Records::query("SELECT status, COUNT(*) n, COALESCE(SUM(value),0) v FROM ka_assets WHERE status <> 'Thanh lý' GROUP BY status"); if ($asSt): $asBy = array_column($asSt, null, 'status');
                $asWar = Records::query("SELECT id, name, code, warranty_until FROM ka_assets WHERE status <> 'Thanh lý' AND warranty_until BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY ORDER BY warranty_until LIMIT 8");
                $asFix = Records::query("SELECT a.id, a.name, a.code, a.status, e.name holder FROM ka_assets a LEFT JOIN ka_employees e ON e.id = a.employee_id WHERE a.status IN ('Đang sửa', 'Hỏng') ORDER BY a.status, a.name LIMIT 8");
                $asLeft = Records::query("SELECT a.id, a.name, e.name holder FROM ka_assets a JOIN ka_employees e ON e.id = a.employee_id WHERE e.status = 'Nghỉ việc' AND a.status IN ('Đang dùng', 'Đang sửa') LIMIT 8"); ?>
                <section class="panel" id="tai-san">
                    <?= ph('package', 'Tài sản công ty', '<a class="more" href="' . e(url('ql', ['e' => 'assets'])) . '">Tất cả</a>', num(array_sum(array_column($asSt, 'n'))) . ' tài sản đang quản lý' . (Perm::isManager() ? ' · giá trị mua ' . money_short(array_sum(array_map(static fn ($r) => (float) $r['v'], $asSt))) : '')) ?>
                    <div class="c360-kpi">
                        <?php foreach (['Đang dùng', 'Trong kho', 'Đang sửa', 'Hỏng'] as $asK): ?><div><small><?= e($asK) ?></small><b><a href="<?= e(url('ql', ['e' => 'assets', 'status' => $asK])) ?>"><?= num((int) ($asBy[$asK]['n'] ?? 0)) ?></a></b></div><?php endforeach; ?>
                    </div>
                    <?php if ($asLeft || $asFix || $asWar): ?>
                        <ul class="list">
                            <?php foreach ($asLeft as $a): ?><li><?= icon('package') ?><a class="t" href="<?= e(url('ql', ['e' => 'assets', 'id' => $a['id']])) ?>"><?= e($a['name']) ?><br><small class="bad"><?= e($a['holder']) ?> đã nghỉ việc nhưng còn giữ</small></a><span class="pill red">Thu hồi</span></li><?php endforeach; ?>
                            <?php foreach ($asFix as $a): ?><li><?= icon('package') ?><a class="t" href="<?= e(url('ql', ['e' => 'assets', 'id' => $a['id']])) ?>"><?= e($a['name']) ?><br><small class="muted"><?= e(trim($a['code'] . ($a['holder'] ? ' · ' . $a['holder'] : ''), ' ·')) ?></small></a><span class="pill gold"><?= e($a['status']) ?></span></li><?php endforeach; ?>
                            <?php foreach ($asWar as $a): ?><li><?= icon('clock') ?><a class="t" href="<?= e(url('ql', ['e' => 'assets', 'id' => $a['id']])) ?>"><?= e($a['name']) ?><br><small class="muted">Hết bảo hành <?= e(date('d/m/Y', strtotime($a['warranty_until']))) ?>: kiểm tra, mang đi bảo hành nếu có lỗi</small></a><span class="pill gold">Bảo hành</span></li><?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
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

<?php
/**
 * Tình trạng tài khoản các shop Shopee.
 * @var ?string $flash @var ?string $error @var list<array> $shops @var ?array $shop @var array<string,string> $titles
 */
[$flashTone, $flashMsg] = $flash ? (explode('|', $flash, 2) + [1 => '']) : [null, null];
$d = $shop['data'] ?? null;
$when = static fn ($t) => (int) $t > 0 ? date('d/m/Y', (int) $t) : '—';
$cnt = static fn (?array $x, string $k) => isset($x[$k]) ? num($x[$k]['total']) : '—';
$needScope = $shop && !$d && FlashSale::isScope($shop['error']);
$groups = [];
foreach ($d['metrics'] ?? [] as $m) { $groups[(int) ($m['metric_type'] ?? 0)][] = $m; }
$product = static fn ($id) => $titles[(string) $id] ?? 'Sản phẩm #' . $id;
?>
<div class="dash tta">
    <header class="tta-top">
        <div class="tta-title">
            <span class="tta-ico"><?= icon('shield') ?></span>
            <div>
                <h1>Tình trạng tài khoản <span>shop Shopee</span></h1>
                <p>Hiệu quả hoạt động, điểm phạt, hình phạt và việc cần xử lý của từng shop, lấy từ Shopee.</p>
            </div>
        </div>
        <div class="tta-top-r">
            <a class="btn-ghost sm" href="<?= e(ShopHealth::SELLER_URL) ?>" target="_blank" rel="noopener"><?= icon('link', 'ico sm') ?> Mở Kênh Người Bán</a>
            <?php if ($shops): ?><form method="post" action="<?= e(url('tinh-trang-shop-tai')) ?>"><?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($shop['id']) ?>"><button class="btn-gold sm" type="submit"><?= icon('refresh', 'ico sm') ?> Tải lại từ Shopee</button></form><?php endif; ?>
        </div>
    </header>

    <?php if ($flashMsg): ?><div class="alert <?= e($flashTone) ?>"><?= e($flashMsg) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div><?php endif; ?>

    <?php if (!$shops && !$error): ?>
        <section class="panel" style="text-align:center;padding:36px 20px">
            <?= icon('link', 'ico gold') ?>
            <h2 style="margin:10px 0 6px">Chưa kết nối shop Shopee</h2>
            <p class="muted">Kết nối shop xong, tình trạng tài khoản của từng shop tự hiện ở đây. Trong lúc chờ, xem trực tiếp trên Kênh Người Bán của Shopee.</p>
            <a class="btn-gold" href="<?= e(url('shopee')) ?>">Mở trang kết nối Shopee</a>
        </section>
    <?php endif; ?>

    <?php if ($shops): ?>
    <section class="panel tta-panel">
        <div class="tta-head"><h2><?= icon('store') ?> Các shop Shopee <small><?= num(count($shops)) ?> shop</small></h2></div>
        <div class="tta-wrap">
            <table class="tbl tta-tbl">
                <thead><tr><th>Shop</th><th>Hiệu quả</th><th class="num">Điểm phạt quý</th><th class="num">Chưa đạt</th><th class="num">Hình phạt</th><th class="num">Đơn trễ</th><th class="num">SP cần sửa</th><th>Cập nhật</th></tr></thead>
                <tbody>
                <?php foreach ($shops as $s): $x = $s['data']; [$rl, $rc] = ShopHealth::RATING[$x['rating'] ?? 0] ?? ['Chưa có', '']; $pt = ShopHealth::points($x); ?>
                    <tr>
                        <td class="tta-name"><a class="gold" href="<?= e(url('tinh-trang-shop', ['shop' => $s['id']])) ?>"<?= $s['id'] === $shop['id'] ? ' aria-current="true"' : '' ?>><b><?= e($s['name']) ?></b></a></td>
                        <td data-l="Hiệu quả"><span class="pill <?= e($rc) ?>"><?= e($rl) ?></span></td>
                        <td class="num" data-l="Điểm phạt quý"><?= $pt === null ? '—' : num($pt) ?></td>
                        <td class="num" data-l="Chưa đạt"><?= $x ? num(ShopHealth::failed($x)) : '—' ?></td>
                        <td class="num" data-l="Hình phạt"><?= e($cnt($x, 'punish')) ?></td>
                        <td class="num" data-l="Đơn trễ"><?= e($cnt($x, 'late')) ?></td>
                        <td class="num" data-l="SP cần sửa"><?= e($cnt($x, 'issues')) ?></td>
                        <td data-l="Cập nhật"><?= $s['at'] ? e(date('H:i d/m', $s['at'])) : 'Chưa tải' ?><?php if ($s['error'] !== ''): ?> <span class="pill bad">Lỗi</span><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($needScope): ?>
        <section class="panel">
            <?= ph('shield', 'Shopee chưa cho app đọc tình trạng tài khoản', '<span class="data-tag">Chưa có quyền</span>') ?>
            <ol class="tta-steps">
                <li>Vào open.shopee.com, mở app CRM và bật nhóm quyền <b>Account Health</b>.</li>
                <li>Vào trang <a class="gold" href="<?= e(url('shopee')) ?>">Shopee</a> kết nối lại shop.</li>
                <li>Quay lại đây bấm <b>Tải lại từ Shopee</b>.</li>
            </ol>
        </section>
    <?php elseif ($shop['error'] !== ''): ?>
        <div class="alert bad"><?= e($shop['name']) ?>: lần tải gần nhất bị lỗi<?= $d ? ', đang hiện số lúc ' . e(date('H:i d/m', $shop['at'])) : '' ?>. <?= e($shop['error']) ?></div>
    <?php elseif (!$d): ?>
        <div class="alert warn">Shop <?= e($shop['name']) ?> chưa có số liệu. Bấm "Tải lại từ Shopee" để lấy ngay.</div>
    <?php endif; ?>

    <?php if ($d): ?>
        <?php if ($d['missing']): ?><div class="alert warn">Shopee chưa trả về <?= e(implode(', ', array_map(static fn ($k) => ShopHealth::PARTS[$k] ?? $k, array_keys($d['missing'])))) ?>. <?= e(reset($d['missing'])) ?></div><?php endif; ?>

        <?php foreach ($groups as $g => $list): ?>
        <section class="panel tta-panel">
            <div class="tta-head"><h2><?= icon('activity') ?> <?= e(ShopHealth::GROUPS[$g] ?? 'Chỉ số khác') ?> <small><?= e($shop['name']) ?></small></h2></div>
            <div class="tta-wrap">
                <table class="tbl tta-tbl">
                    <thead><tr><th>Chỉ số</th><th class="num">Hiện tại</th><th class="num">Chỉ tiêu</th><th class="num">Kỳ trước</th><th>Kết quả</th></tr></thead>
                    <tbody>
                    <?php foreach ($list as $m): $u = (int) ($m['unit'] ?? 1); $p = ShopHealth::pass($m); ?>
                        <tr>
                            <td class="tta-name"><?= e(ShopHealth::metricName($m)) ?></td>
                            <td class="num" data-l="Hiện tại"><b><?= e(ShopHealth::value($m['current_period'] ?? null, $u)) ?></b></td>
                            <td class="num" data-l="Chỉ tiêu"><?= e(ShopHealth::target($m)) ?></td>
                            <td class="num" data-l="Kỳ trước"><?= e(ShopHealth::value($m['last_period'] ?? null, $u)) ?></td>
                            <td data-l="Kết quả"><?= $p === null ? '<span class="muted">—</span>' : ($p ? '<span class="pill ok">Đạt</span>' : '<span class="pill bad">Chưa đạt</span>') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endforeach; ?>

        <?php
        $tables = [
            ['punish', 'flag', 'Hình phạt đang áp dụng', 'Shop không bị hình phạt nào.', ['Hình phạt', 'Từ ngày', 'Đến ngày'],
                static fn (array $r) => [ShopHealth::punishment($r), $when($r['start_time'] ?? 0), $when($r['end_time'] ?? 0)]],
            ['points', 'shield', 'Điểm phạt trong quý', 'Quý này shop chưa bị điểm phạt nào.', ['Lý do', 'Ngày phạt', 'Điểm'],
                static fn (array $r) => [ShopHealth::violation($r), $when($r['issue_time'] ?? 0), num((int) ($r['latest_point_num'] ?? 0)) . (($r['original_point_num'] ?? null) !== null && (int) $r['original_point_num'] !== (int) ($r['latest_point_num'] ?? 0) ? ' (ban đầu ' . num((int) $r['original_point_num']) . ')' : '')]],
            ['late', 'clock', 'Đơn giao trễ cần xử lý', 'Không có đơn nào giao trễ.', ['Mã đơn', 'Hạn giao', 'Trễ'],
                static fn (array $r) => [(string) ($r['order_sn'] ?? ''), $when($r['shipping_deadline'] ?? 0), num((int) ($r['late_by_days'] ?? 0)) . ' ngày']],
            ['issues', 'package', 'Sản phẩm cần sửa', 'Không có sản phẩm nào cần sửa.', ['Sản phẩm', 'Lý do'],
                static fn (array $r) => [$product($r['item_id'] ?? ''), ShopHealth::issue($r)]],
        ];
        ?>
        <?php foreach ($tables as [$k, $ico, $title, $empty, $heads, $cells]): if (!isset($d[$k])) { continue; } $rows = array_slice($d[$k]['rows'], 0, 50); ?>
        <section class="panel tta-panel">
            <div class="tta-head"><h2><?= icon($ico) ?> <?= e($title) ?> <small><?= num($d[$k]['total']) ?><?= $d[$k]['total'] > count($rows) ? ', hiện ' . num(count($rows)) . ' dòng đầu' : '' ?></small></h2></div>
            <div class="tta-wrap">
                <table class="tbl tta-tbl">
                    <thead><tr><?php foreach ($heads as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                    <?php if (!$rows): ?><tr><td colspan="<?= count($heads) ?>" class="tta-empty"><?= e($empty) ?></td></tr><?php endif; ?>
                    <?php foreach ($rows as $r): ?><tr><?php foreach ($cells($r) as $i => $c): ?><td<?= $i === 0 ? ' class="tta-name"' : ' data-l="' . e($heads[$i]) . '"' ?>><?= e($c) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php endif; ?>
</div>

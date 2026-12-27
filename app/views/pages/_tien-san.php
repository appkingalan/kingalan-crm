<?php
/**
 * Tiền trên các sàn: ví, sẽ quyết toán, đã quyết toán, bên dưới là đơn chi tiết. Nhúng đầu trang Tài chính.
 * Tham số trên địa chỉ: san (tiktok|shopee), shop, xem (vi|se|da), ly (lý do), ky (kỳ quyết toán), tu, den, don (mã đơn), tr (trang).
 * @var array $ts dữ liệu từ MarketWallet::page()
 */
$tt = $ts['san'] === 'tiktok';
$pf = $tt ? 'TikTok Shop' : 'Shopee';
$tsVnd = static fn (float $v): string => ($v < 0 ? '−' : '') . num(abs(round($v))) . 'đ';
$tsDay = static fn (int $t): string => $t > 0 ? date('d/m/Y', $t) : '—';
$tsQ = array_filter(['san' => $ts['san'], 'shop' => count($ts['shops']) > 1 ? $ts['shop']['id'] ?? '' : '', 'xem' => $ts['tab'], 'tu' => $ts['from'], 'den' => $ts['to']]);
$tsUrl = static fn (array $o): string => url('tai-chinh', array_filter($o + $tsQ, static fn ($v) => $v !== '' && $v !== null)) . '#tien-san';
$S = $ts['settled'] ?? null; $P = $ts['pending'] ?? null; $W = $ts['wallet'] ?? null;
$span = $ts['from'] === $ts['to'] ? date('d/m/Y', strtotime($ts['from'])) : date('d/m', strtotime($ts['from'])) . ' đến ' . date('d/m/Y', strtotime($ts['to']));
?>
<section class="panel tta-panel tsan" id="tien-san">
    <?= ph('wallet', 'Tiền trên các sàn', !empty($ts['shop']) ? data_tag(true, 'Dữ liệu thật từ sàn') : '') ?>
    <?php $flash = flash('tsan'); require APP_PATH . '/views/records/_flash.php'; ?>
    <nav class="spm-san" aria-label="Chọn sàn">
        <?php foreach (['tiktok' => ['tt', 'video', 'TikTok Shop'], 'shopee' => ['sp', 'cart', 'Shopee']] as $k => [$cls, $ic, $lb]): ?>
            <a class="<?= $cls . ($ts['san'] === $k ? ' on' : '') ?>" href="<?= e(url('tai-chinh', ['san' => $k]) . '#tien-san') ?>"<?= $ts['san'] === $k ? ' aria-current="page"' : '' ?>><?= icon($ic, 'ico sm') ?> <?= $lb ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($ts['error']): ?><div class="alert bad"><?= e($ts['error']) ?></div><?php endif; ?>
    <?php if (!$ts['shop'] && !$ts['error']): ?>
        <p class="muted tsan-none">Chưa kết nối shop <?= e($pf) ?> nên chưa có số tiền. <?= $tt ? '' : 'Khi Shopee duyệt tài khoản nhà phát triển và shop được kết nối, tiền ví, tiền quyết toán và từng đơn tự hiện ở đây.' ?> <a class="gold" href="<?= e(url($ts['san'])) ?>">Mở trang <?= e($pf) ?></a></p>
    <?php elseif ($ts['shop'] && $S): ?>
        <?php if (count($ts['shops']) > 1): ?>
            <nav class="tta-presets tsan-shops"><?php foreach ($ts['shops'] as $s): ?><a class="<?= $s['id'] === $ts['shop']['id'] ? 'on' : '' ?>" href="<?= e($tsUrl(['shop' => $s['id']])) ?>"><?= e($s['name']) ?></a><?php endforeach; ?></nav>
        <?php endif; ?>
        <div class="tsan-cards">
            <?php foreach ([
                'vi' => ['Tiền trong ví', $W['balance'] === null ? 'Chưa có số' : $tsVnd($W['balance']), $W['balance'] === null ? ($tt ? 'Cần nhập số dư 1 lần' : 'Chưa có giao dịch ví') : 'Rút được về ngân hàng', '#f2c351'],
                'se' => ['Sẽ quyết toán', $P['check'] ? $tsVnd($P['sum']) : 'Đang tải', $P['check'] ? num($P['count']) . ' đơn, số sàn ước tính' : 'Lần đầu mất vài phút', '#35d0c8'],
                'da' => ['Đã quyết toán', $W['at'] || $S['rows'] ? $tsVnd($S['sum']) : 'Đang tải', 'Từ ' . $span, '#3ecf8e'],
            ] as $k => [$lb, $v, $note, $cl]): ?>
                <a class="tsan-card<?= $ts['tab'] === $k ? ' on' : '' ?>" style="--c:<?= $cl ?>" href="<?= e($tsUrl(['xem' => $k])) ?>"<?= $ts['tab'] === $k ? ' aria-current="true"' : '' ?>>
                    <span><?= e($lb) ?></span><strong><?= e($v) ?></strong><small><?= e($note) ?></small>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($W['error'] !== ''): ?><div class="alert warn">Lần cập nhật gần nhất bị lỗi, số có thể chậm: <?= e($W['error']) ?></div><?php endif; ?>

        <?php if ($ts['tab'] === 'vi'): ?>
            <?php if ($tt): ?>
                <?php if ($W['anchor']): $A = $W['anchor']; ?>
                    <dl class="pts-flow tsan-flow">
                        <div><dt>Số dư trên Seller Center <small>lúc <?= e(date('H:i d/m/Y', $A['at'])) ?></small></dt><dd><?= $tsVnd($A['amount']) ?></dd></div>
                        <div><dt>Tiền quyết toán vào ví sau đó</dt><dd><?= $tsVnd($W['in']) ?></dd></div>
                        <div><dt>Đã rút về ngân hàng sau đó</dt><dd><?= $tsVnd($W['out']) ?></dd></div>
                        <div><dt>TikTok trừ tiền quảng cáo sau đó <small>GMV Pay</small></dt><dd><?= $tsVnd($W['ads']) ?></dd></div>
                        <div class="sum gold"><dt>Tiền trong ví bây giờ</dt><dd><?= $tsVnd((float) $W['balance']) ?></dd></div>
                    </dl>
                <?php endif; ?>
                <p class="muted tsan-note">TikTok không gửi số dư ví cho phần mềm ngoài. CRM lấy số dư bạn xem trên <a class="gold" href="https://seller-vn.tiktok.com/finance/withdraw-new" target="_blank" rel="noopener">Seller Center, mục Số tiền rút</a>, rồi tự cộng trừ mọi khoản vào ra ví TikTok báo sau đó. Khoảng 7h đến 8h sáng TikTok gửi tiền kỳ mới từng phần, số có thể thiếu vài chục phút rồi tự đủ. Sau đó vẫn lệch thì nhập lại số mới.</p>
                <?php if (CashBook::canSet()): ?>
                    <details class="cash-open"<?= $W['anchor'] ? '' : ' open' ?>>
                        <summary>Nhập số dư ví đang thấy trên Seller Center</summary>
                        <form method="post" action="<?= e(url('tien-san-vi')) ?>" class="form cfo-limit-form">
                            <?= csrf_field() ?><input type="hidden" name="shop" value="<?= e($ts['shop']['key']) ?>">
                            <label><span>Tổng số tiền trong ví</span><input name="so_du" inputmode="numeric" placeholder="VD: 458.821.118" data-num required></label>
                            <button class="btn-gold"><?= icon('check', 'ico sm') ?> Lưu số dư</button>
                        </form>
                    </details>
                <?php endif; ?>
            <?php endif; ?>
            <h3 class="tsan-h">Tiền ra vào ví</h3>
            <div class="table-wrap"><table class="table"><thead><tr><th>Thời gian</th><th>Khoản</th><th class="num">Số tiền</th><?php if (!$tt): ?><th class="num">Số dư sau đó</th><?php endif; ?><th>Trạng thái</th><th>Mã</th></tr></thead><tbody>
                <?php foreach ($ts['list']['rows'] as $m): $am = (float) $m['amount']; ?>
                    <tr><td><?= e(date($m['type'] === 'STATEMENT' ? 'd/m/Y' : 'H:i d/m/Y', (int) $m['ctime'])) ?></td>
                        <td class="tsan-k"><?php if ($m['type'] === 'STATEMENT'): $dd = date('Y-m-d', (int) $m['ctime']); ?><a class="gold" href="<?= e($tsUrl(['xem' => 'da', 'ky' => $m['id'], 'tu' => $dd, 'den' => $dd])) ?>"><?= e(MarketWallet::moveLabel($m['type'])) ?></a><?php else: ?><?= e(MarketWallet::moveLabel($m['type'])) ?><?php endif; ?></td>
                        <td class="num <?= $am < 0 ? 'bad' : 'ok' ?>"><b><?= ($am > 0 ? '+' : '') . $tsVnd($am) ?></b></td>
                        <?php if (!$tt): ?><td class="num"><?= $m['balance'] === null ? '—' : $tsVnd((float) $m['balance']) ?></td><?php endif; ?>
                        <td><?= e(['ACCUMULATING' => 'Sàn đang tính', 'SETTLED' => $m['type'] === 'GMV_PAY' ? 'Đã trừ' : 'Đã quyết toán', 'SUCCESS' => 'Đã chuyển', 'COMPLETED' => 'Xong', 'FAILED' => 'Không thành công', 'PROCESSING' => 'Đang xử lý', 'PENDING' => 'Đang chờ'][$m['status']] ?? $m['status']) ?></td>
                        <td class="mono"><?= e($m['order_id'] !== '' ? $m['order_id'] : $m['id']) ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$ts['list']['rows']): ?><tr><td colspan="6" class="muted">Chưa có giao dịch ví. CRM tự tải trong lượt đồng bộ kế tiếp (10 phút một lần).</td></tr><?php endif; ?>
            </tbody></table></div>
        <?php elseif ($ts['tab'] === 'se'): $ly = $ts['f']['reason'] ?? ''; ?>
            <div class="tsan-reasons">
                <?php foreach (MarketWallet::REASONS as $k => [$lb, $cl, $why]): $b = $P['by'][$k]; if ($k === 'khac' && !$b['count']) { continue; } ?>
                    <a class="<?= $ly === $k ? 'on' : '' ?>" style="--c:<?= $cl ?>" href="<?= e($tsUrl(['ly' => $ly === $k ? '' : $k])) ?>" title="<?= $ly === $k ? 'Bấm để xem lại tất cả' : 'Bấm để chỉ xem nhóm này' ?>">
                        <b><i></i><?= e($lb) ?></b><strong><?= $tsVnd($b['sum']) ?></strong><small><?= num($b['count']) ?> đơn. <?= e($why) ?></small></a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="tta-bar-row tsan-range">
                <nav class="tta-presets"><?php foreach ($ts['presets'] as $lb => [$a, $b]): ?><a class="<?= $a === $ts['from'] && $b === $ts['to'] ? 'on' : '' ?>" href="<?= e($tsUrl(['tu' => $a, 'den' => $b])) ?>"><?= e($lb) ?></a><?php endforeach; ?></nav>
                <form method="get" action="/#tien-san" class="tta-range">
                    <input type="hidden" name="p" value="tai-chinh"><input type="hidden" name="xem" value="da"><input type="hidden" name="san" value="<?= e($ts['san']) ?>"><?php if (isset($tsQ['shop'])): ?><input type="hidden" name="shop" value="<?= e($tsQ['shop']) ?>"><?php endif; ?>
                    <input type="date" name="tu" value="<?= e($ts['from']) ?>" max="<?= e(date('Y-m-d')) ?>" aria-label="Từ ngày"><span class="muted">→</span><input type="date" name="den" value="<?= e($ts['to']) ?>" max="<?= e(date('Y-m-d')) ?>" aria-label="Đến ngày">
                    <button class="btn-gold sm">Xem</button>
                </form>
            </div>
            <dl class="pts-flow tsan-flow">
                <div><dt>Doanh thu sàn tính <small>sau giảm giá của shop, đã trừ hàng hoàn</small></dt><dd><?= $tsVnd($S['revenue']) ?></dd></div>
                <div class="minus"><dt>Phí sàn, thuế, hoa hồng affiliate</dt><dd><?= $tsVnd($S['fee']) ?></dd></div>
                <div class="minus"><dt>Vận chuyển</dt><dd><?= $tsVnd($S['shipping']) ?></dd></div>
                <?php if (abs($S['adjustment']) >= 1): ?><div><dt>Điều chỉnh, bồi hoàn</dt><dd><?= $tsVnd($S['adjustment']) ?></dd></div><?php endif; ?>
                <div class="sum gold"><dt>Đã quyết toán <small><?= num(count($S['rows'])) ?> kỳ, từ <?= e($span) ?></small></dt><dd><?= $tsVnd($S['sum']) ?></dd></div>
                <?php if ($S['ads'] < 0): ?><div class="minus"><dt>TikTok trừ tiền quảng cáo từ ví <small>GMV Pay, không nằm trong số trên</small></dt><dd><?= $tsVnd($S['ads']) ?></dd></div>
                    <div class="sum"><dt>Còn lại sau quảng cáo <small>số “Tổng số tiền quyết toán” trên Seller Center</small></dt><dd><?= $tsVnd($S['sum'] + $S['ads']) ?></dd></div><?php endif; ?>
            </dl>
            <?php if ($S['open'] > 0): ?><p class="muted tsan-note">Trong đó <?= $tsVnd($S['open']) ?> là kỳ mới nhất, sàn còn đang tính nên có thể thay đổi.</p><?php endif; ?>
            <?php if ($S['rows']): ?>
                <h3 class="tsan-h">Từng kỳ quyết toán</h3>
                <div class="table-wrap tsan-ky"><table class="table"><thead><tr><th>Ngày</th><th class="num">Doanh thu</th><th class="num">Phí, thuế, hoa hồng</th><th class="num">Vận chuyển</th><th class="num">Điều chỉnh</th><th class="num">Quyết toán</th><th></th></tr></thead><tbody>
                    <?php foreach ($S['rows'] as $r): $on = ($ts['f']['stmt'] ?? '') === (string) $r['id']; ?>
                        <tr<?= $on ? ' class="on"' : '' ?>><td><?= e($tsDay((int) $r['stime'])) ?><?= $r['status'] === 'ACCUMULATING' ? '<br><small class="warn">đang tính</small>' : '' ?></td>
                            <?php foreach (['revenue', 'fee', 'shipping', 'adjustment'] as $c): ?><td class="num"><?= $tsVnd((float) $r[$c]) ?></td><?php endforeach; ?>
                            <td class="num"><b><?= $tsVnd((float) $r['settlement']) ?></b></td>
                            <td><a class="btn-ghost sm" href="<?= e($tsUrl(['ky' => $on ? '' : $r['id']])) ?>"><?= $on ? 'Bỏ chọn' : 'Xem đơn' ?></a></td></tr>
                    <?php endforeach; ?>
                </tbody></table></div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if ($ts['tab'] !== 'vi'): $L = $ts['list']; $se = $ts['tab'] === 'se'; $keep = array_filter(['ly' => $ts['f']['reason'] ?? '', 'ky' => $ts['f']['stmt'] ?? '']); ?>
            <div class="tta-head tsan-lh">
                <h3 class="tsan-h">Đơn chi tiết <small><?= num($L['total']) ?> dòng, tổng <?= $tsVnd($L['sum']) ?></small></h3>
                <div class="tta-tools">
                    <form method="get" action="/#tien-san" class="tta-range"><input type="hidden" name="p" value="tai-chinh"><?php foreach ($tsQ + $keep as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string) $v) ?>"><?php endforeach; ?>
                        <input type="search" name="don" value="<?= e($ts['f']['q']) ?>" placeholder="Tìm mã đơn" aria-label="Tìm mã đơn" class="tta-q"><button class="btn-ghost sm">Tìm</button></form>
                    <a class="btn-ghost sm" href="<?= e(url('tien-san-csv', $tsQ + $keep + array_filter(['don' => $ts['f']['q']]))) ?>"><?= icon('download', 'ico sm') ?> Xuất CSV</a>
                </div>
            </div>
            <?php if (!$se && $S['missing'] > 0): ?><p class="muted tsan-note"><?= num($S['missing']) ?> kỳ trong khoảng này chưa có đơn chi tiết. CRM tự tải dần các kỳ trong <?= MarketWallet::DAYS ?> ngày gần đây, tổng tiền từng kỳ ở trên vẫn đủ.</p><?php endif; ?>
            <div class="table-wrap"><table class="table tsan-tbl"><thead><tr><th>Đơn hàng</th><th><?= $se ? 'Tình trạng' : 'Ngày quyết toán' ?></th><th class="num">Doanh thu</th><th class="num">Phí sàn, thuế</th><th class="num">Affiliate</th><th class="num">Vận chuyển</th><th class="num"><?= $se ? 'Sẽ nhận' : 'Đã nhận' ?></th></tr></thead><tbody>
                <?php foreach ($L['rows'] as $r): $it = $r['items'][0] ?? null; $n = count($r['items']); ?>
                    <tr><td class="tsan-o"><b class="mono"><?= e($r['order_id'] ?: $r['line_id']) ?></b><?php if ($r['type'] !== 'ORDER'): ?> <span class="pill gold">Điều chỉnh</span><?php endif; ?>
                            <?php if ($it): ?><small class="tta-clip"><?= e((string) ($it['name'] ?? '')) ?></small><small class="muted">SL <?= num(array_sum(array_map(static fn ($x) => (int) ($x['qty'] ?? 1), $r['items']))) ?><?= $n > 1 ? ', ' . num($n) . ' loại hàng' : '' ?></small><?php elseif ($r['type'] !== 'ORDER'): ?><small class="muted"><?= e(MarketWallet::moveLabel($r['type'])) ?></small><?php endif; ?>
                            <?php if ($r['order_time'] > 0): ?><small class="muted">Đặt ngày <?= e($tsDay((int) $r['order_time'])) ?></small><?php endif; ?></td>
                        <td><b class="tsan-m"><?= $tsVnd((float) $r['settlement']) ?></b><?php if ($se): ?><?= e((MarketWallet::REASONS[$r['reason']] ?? MarketWallet::REASONS['khac'])[0]) ?><br><small class="muted"><?= e(MarketWallet::eta($r)) ?></small><?php else: ?><?= e($tsDay((int) $r['stime'])) ?><?php endif; ?></td>
                        <td class="num"><?= $tsVnd((float) $r['revenue']) ?></td>
                        <td class="num"><?= $tsVnd((float) $r['fee'] - (float) $r['affiliate']) ?></td>
                        <td class="num"><?= $tsVnd((float) $r['affiliate']) ?></td>
                        <td class="num"><?= $tsVnd((float) $r['shipping']) ?></td>
                        <td class="num"><b><?= $tsVnd((float) $r['settlement']) ?></b><?php if (abs((float) $r['adjustment']) >= 1 && $r['type'] === 'ORDER'): ?><br><small class="muted">điều chỉnh <?= $tsVnd((float) $r['adjustment']) ?></small><?php endif; ?></td></tr>
                <?php endforeach; ?>
                <?php if (!$L['rows']): ?><tr><td colspan="7" class="muted"><?= $ts['f']['q'] !== '' ? 'Không thấy đơn có mã này.' : 'Chưa có đơn nào.' ?></td></tr><?php endif; ?>
            </tbody></table></div>
        <?php endif; ?>
        <?php $L = $ts['list']; if ($L['pages'] > 1): $pg = array_filter(['ly' => $ts['f']['reason'] ?? '', 'ky' => $ts['f']['stmt'] ?? '', 'don' => $ts['f']['q'] ?? '']); ?>
            <nav class="tsan-pager" aria-label="Trang">
                <?php if ($L['page'] > 1): ?><a class="btn-ghost sm" href="<?= e($tsUrl(['tr' => $L['page'] - 1] + $pg)) ?>">Trước</a><?php endif; ?>
                <span class="muted">Trang <?= num($L['page']) ?> / <?= num($L['pages']) ?></span>
                <?php if ($L['page'] < $L['pages']): ?><a class="btn-ghost sm" href="<?= e($tsUrl(['tr' => $L['page'] + 1] + $pg)) ?>">Sau</a><?php endif; ?>
            </nav>
        <?php endif; ?>
        <p class="muted tsan-note">Tự cập nhật khoảng 10 phút một lần<?= $P['check'] ? '. Đơn sẽ quyết toán lấy lúc ' . e(date('H:i d/m', (int) $P['check']['at'])) : '' ?><?= $W['at'] ? '. Ví và kỳ quyết toán lấy lúc ' . e(date('H:i d/m', $W['at'])) : '' ?>.<?php if ($P['check'] && $P['check']['count'] !== null && abs($P['count'] - $P['check']['count']) > 0.01 * max(100, $P['check']['count'])): ?> Sàn báo <?= num($P['check']['count']) ?> đơn, CRM đang có <?= num($P['count']) ?>, lượt sau tự tải lại.<?php endif; ?></p>
    <?php endif; ?>
</section>

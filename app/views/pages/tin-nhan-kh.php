<?php
/**
 * Tin nhắn khách hàng (Chăm sóc khách hàng): hộp thư gom từ TikTok Shop, Shopee, Facebook Messenger, mỗi sàn 1 tab.
 * Dữ liệu thật lấy từ API từng sàn (CsInbox + CsTikTok / CsShopee / CsFacebook), tự cập nhật mỗi 10 phút.
 * ?tab=tiktok|shopee|facebook|zalo  ?loc=unread|unreplied  ?q= tìm  ?acc= lọc shop/trang  ?a=&c= mở 1 hội thoại.
 * @var array $info @var array $user
 */
$tab = array_key_exists($_GET['tab'] ?? '', CsInbox::PLATFORMS) ? (string) $_GET['tab'] : 'tiktok';
$loc = in_array($_GET['loc'] ?? '', ['unread', 'unreplied'], true) ? (string) $_GET['loc'] : '';
$q = trim((string) ($_GET['q'] ?? ''));
$accF = preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($_GET['acc'] ?? ''));
$pg = max(1, (int) ($_GET['trang'] ?? 1));
$cid = mb_substr((string) ($_GET['c'] ?? ''), 0, 80);
$cacc = preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($_GET['a'] ?? ''));
$ilink = static fn (array $set = []) => url('tin-nhan-kh', array_filter($set + ['tab' => $tab, 'loc' => $loc, 'q' => $q, 'acc' => $accF], static fn ($v) => $v !== '' && $v !== null));

$ok = false; $err = '';
try {
    $counts = CsInbox::counts();
    $status = CsInbox::status();
    $res = CsInbox::conversations($tab, $loc, $q, $pg, 30, $accF);
    $cur = $cid !== '' ? CsInbox::conversation($tab, $cacc, $cid) : null;
    if ($cur) {
        Notify::seen(CsNotify::link($tab, (string) $cur['account'], (string) $cur['id']));
    }
    $ok = true;
} catch (Throwable $e) {
    $err = $e->getMessage();
}
$pager = static function (int $total, int $per) use ($pg, $ilink): string {
    $pages = (int) ceil($total / $per);
    if ($pages <= 1) { return ''; }
    $out = '<nav class="rec-pager">';
    for ($i = 1; $i <= $pages; $i++) {
        if ($i === 1 || $i === $pages || abs($i - $pg) <= 2) {
            $out .= '<a class="' . ($i === $pg ? 'on' : '') . '" href="' . e($ilink(['trang' => $i])) . '">' . $i . '</a>';
        } elseif (abs($i - $pg) === 3) {
            $out .= '<span>…</span>';
        }
    }
    return $out . '</nav>';
};
$hasData = $ok && array_sum(array_column($counts, 'total')) > 0;
$btns = '<div class="hero-btns">'
    . '<form method="post" action="' . e(url('cs-dong-bo')) . '" style="display:inline">' . csrf_field() . '<input type="hidden" name="pf" value="' . e($tab) . '"><button class="btn-gold" type="submit">' . icon('download', 'ico sm') . 'Cập nhật ngay</button></form>'
    . '<a class="btn-ghost" href="' . e(url('ql', ['e' => 'cskh_cases'])) . '">' . icon('tasks', 'ico sm') . 'Phiếu CSKH</a>'
    . '<a class="btn-ghost" href="' . e(url('huong-dan', ['m' => 'tin-nhan-kh'])) . '">' . icon('help', 'ico sm') . 'Hướng dẫn</a>'
    . data_tag($hasData, 'Dữ liệu thật từ sàn') . '</div>';
$fmtTime = static fn (int $t) => $t ? date($t >= strtotime('today') ? 'H:i' : ($t >= strtotime('-6 day', strtotime('today')) ? 'd/m H:i' : 'd/m'), $t) : '';
?>
<div class="dash">
    <?= hero_deco('chat', 'Tin nhắn khách hàng', 'Tin nhắn khách từ TikTok Shop, Shopee, Facebook và Zalo OA, giữ nguyên tên, ảnh đại diện và toàn bộ nội dung. Xem và trả lời ngay trong CRM, tự cập nhật mỗi 10 phút.', $btns) ?>

    <?php if (!$ok): ?>
        <section class="panel" style="text-align:center;padding:36px"><?= icon('database', 'ico gold') ?><h2>Chưa đọc được dữ liệu</h2><p class="muted"><?= e($err) ?></p></section>
    <?php else: ?>
        <?php $flash = flash('cs'); require APP_PATH . '/views/records/_flash.php'; ?>

        <section class="panel" style="padding:12px 16px">
            <?= ph('bell', 'Các mục cần lưu ý') ?>
            <div class="row c4" style="margin-top:6px">
                <?php foreach (CsInbox::PLATFORMS as $k => $label): $c = $counts[$k]; $st = $status[$k]; ?>
                    <?= kpi('chat', $label . ': khách chờ đọc', $st['accounts'] ? num($c['unread_convs']) : '—', '',
                        $st['accounts'] ? num($c['unread_msgs']) . ' tin chưa đọc · ' . num($c['unreplied']) . ' chưa trả lời · ' . num($c['total']) . ' hội thoại' : 'Chờ kết nối',
                        true, url('tin-nhan-kh', ['tab' => $k, 'loc' => $c['unread_convs'] ? 'unread' : null])) ?>
                <?php endforeach; ?>
            </div>
        </section>

        <?php $rs = CsInbox::responseStats(7); if ($rs['platform']): $nmU = Users::names(); ?>
            <details class="panel" style="padding:10px 16px"<?= isset($_GET['toc-do']) ? ' open' : '' ?>>
                <summary style="cursor:pointer"><b><?= icon('clock', 'ico sm') ?> Tốc độ trả lời khách 7 ngày</b>
                    <small class="muted">· <?= e(implode(' · ', array_map(static fn ($pf, $x) => (CsInbox::PLATFORMS[$pf] ?? $pf) . ' ' . CsInbox::dur($x['median']), array_keys($rs['platform']), $rs['platform']))) ?><?= $rs['waiting'] ? ' · ' . num($rs['waiting']) . ' khách chờ quá 1 giờ' : '' ?></small></summary>
                <div class="row c2" style="margin-top:10px">
                    <div class="table-wrap"><table class="table"><thead><tr><th>Kênh</th><th class="num">Lượt trả lời</th><th class="num">Trung vị</th><th class="num">Trung bình</th><th class="num">≤ 15 phút</th></tr></thead><tbody>
                        <?php foreach ($rs['platform'] as $pf => $x): ?><tr><td><?= e(CsInbox::PLATFORMS[$pf] ?? $pf) ?></td><td class="num"><?= num($x['n']) ?></td><td class="num"><b><?= e(CsInbox::dur($x['median'])) ?></b></td><td class="num"><?= e(CsInbox::dur($x['avg'])) ?></td><td class="num"><span class="pill <?= $x['fast'] >= 80 ? 'green' : ($x['fast'] >= 50 ? 'gold' : 'red') ?>"><?= num($x['fast']) ?>%</span></td></tr><?php endforeach; ?>
                    </tbody></table></div>
                    <div class="table-wrap"><table class="table"><thead><tr><th>Người trả lời</th><th class="num">Lượt</th><th class="num">Trung vị</th><th class="num">≤ 15 phút</th></tr></thead><tbody>
                        <?php foreach ($rs['staff'] as $u => $x): ?><tr><td><?= $u === '' ? '<span class="muted">Trả lời trên app sàn / Zalo / Messenger</span>' : e($nmU[$u] ?? $u) ?></td><td class="num"><?= num($x['n']) ?></td><td class="num"><b><?= e(CsInbox::dur($x['median'])) ?></b></td><td class="num"><span class="pill <?= $x['fast'] >= 80 ? 'green' : ($x['fast'] >= 50 ? 'gold' : 'red') ?>"><?= num($x['fast']) ?>%</span></td></tr><?php endforeach; ?>
                    </tbody></table></div>
                </div>
                <p class="muted" style="font-size:12.5px;margin:8px 0 0">Mỗi lượt = từ tin đầu tiên của khách (chuỗi tin liền nhau) tới tin trả lời đầu tiên của shop. Trung vị là mức điển hình, ít bị kéo lệch bởi vài tin trả lời rất muộn. Mục tiêu nên đặt: trả lời ≥ 80% khách trong 15 phút giờ hành chính.</p>
            </details>
        <?php endif; ?>

        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center">
            <nav class="tabs">
                <?php foreach (CsInbox::PLATFORMS as $k => $label): $n = $counts[$k]['unread_convs']; ?>
                    <a class="<?= $tab === $k ? 'on' : '' ?>" href="<?= e(url('tin-nhan-kh', ['tab' => $k])) ?>"><?= e($label) ?><?= $n ? ' (' . num($n) . ')' : '' ?></a>
                <?php endforeach; ?>
            </nav>
            <?php $st = $status[$tab]; $last = max(array_merge([0], array_column($st['accounts'], 'synced_at'))); ?>
            <small class="muted"><?= $last ? 'Cập nhật lúc ' . e(date('H:i d/m', $last)) : ($st['accounts'] ? 'Đang chờ lần cập nhật đầu tiên' : '') ?></small>
            <?php $bf = CsInbox::backfill($tab); if (in_array($tab, ['tiktok', 'facebook', 'zalo'], true) && $bf['total'] > 0 && (!$bf['list_done'] || $bf['full'] < $bf['total'])): ?>
                <small class="pill">Đang lấy toàn bộ lịch sử: <?= num($bf['full']) ?>/<?= num($bf['total']) ?> hội thoại đã đủ tin<?= $bf['list_done'] ? '' : ', còn đang quét hội thoại cũ' ?></small>
            <?php endif; ?>
        </div>

        <?php // ---- Tình trạng kết nối của sàn đang xem ----
        $connectMsg = match ($tab) {
            'tiktok' => !$st['configured'] ? 'Chưa khai báo app TikTok Shop trên server.' : (!$st['accounts'] ? 'Chưa kết nối shop TikTok. Vào trang TikTok Shop bấm "Kết nối TikTok Shop".' : ''),
            'shopee' => !$st['configured'] ? 'Shopee: chờ kết nối. Hồ sơ nhà phát triển Shopee đang được duyệt; sau khi có app và kết nối shop, tin nhắn tự về đây.' : (!$st['accounts'] ? 'Chưa kết nối shop Shopee. Vào trang Shopee bấm "Kết nối shop Shopee".' : ''),
            'facebook' => !$st['configured'] ? 'Facebook: chờ kết nối. Cần tạo app trên developers.facebook.com và khai báo FB_APP_ID / FB_APP_SECRET trên server (xem Hướng dẫn).' : (!$st['accounts'] ? 'Chưa kết nối Fanpage nào. Bấm "Kết nối Facebook" và chọn các fanpage của công ty.' : ''),
            'zalo' => !$st['configured'] ? 'Zalo OA: chờ kết nối. Cần tạo app trên developers.zalo.me, liên kết với OA của công ty và khai báo ZALO_APP_ID / ZALO_APP_SECRET trên server (xem Hướng dẫn).' : (!$st['accounts'] ? 'Chưa kết nối Zalo OA nào. Bấm "Kết nối Zalo OA" và đăng nhập bằng tài khoản quản trị OA.' : ''),
        }; ?>
        <?php if ($connectMsg !== ''): ?>
            <section class="panel" style="display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap">
                <p style="margin:0"><?= icon('bell', 'ico sm') ?> <?= e($connectMsg) ?></p>
                <?php if ($tab === 'facebook' && $st['configured'] && Perm::isManager()): ?>
                    <form method="post" action="<?= e(url('fb-ket-noi')) ?>"><?= csrf_field() ?><input type="hidden" name="pf" value="facebook"><button class="btn-gold sm" type="submit"><?= icon('plus', 'ico sm') ?> Kết nối Facebook</button></form>
                <?php elseif ($tab === 'zalo' && $st['configured'] && Perm::isManager()): ?>
                    <form method="post" action="<?= e(url('zalo-ket-noi')) ?>"><?= csrf_field() ?><input type="hidden" name="pf" value="zalo"><button class="btn-gold sm" type="submit"><?= icon('plus', 'ico sm') ?> Kết nối Zalo OA</button></form>
                <?php elseif (!in_array($tab, ['facebook', 'zalo'], true) && $st['configured']): ?>
                    <a class="btn-ghost sm" href="<?= e($st['connect']) ?>">Mở trang <?= e(CsInbox::PLATFORMS[$tab]) ?></a>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <?php foreach ($st['accounts'] as $a): if ($a['error']): ?>
            <section class="panel" style="border-color:rgba(255,122,89,.5)"><p style="margin:0"><?= icon('bell', 'ico sm') ?> <b><?= e($a['name']) ?>:</b> <?= e($a['error']) ?></p></section>
        <?php endif; endforeach; ?>
        <?php if ($tab === 'facebook' && $st['accounts'] && Perm::isManager() && ($fbPicErr = Settings::get('fb_profile_error'))): ?>
            <section class="panel"><p style="margin:0" class="muted"><?= icon('bell', 'ico sm') ?> Ảnh đại diện khách Facebook: <?= e($fbPicErr) ?></p></section>
        <?php endif; ?>
        <?php if ($tab === 'facebook' && $st['accounts']): ?>
            <section class="panel" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:10px 14px">
                <small class="muted">Fanpage đã kết nối:</small>
                <?php foreach ($st['accounts'] as $a): ?>
                    <span class="pill"><?= e($a['name']) ?></span>
                    <?php if (Perm::isManager()): ?><form method="post" action="<?= e(url('fb-ngat')) ?>" style="display:inline" onsubmit="return confirm('Gỡ trang này khỏi CRM? Tin nhắn cũ vẫn giữ.')"><?= csrf_field() ?><input type="hidden" name="pf" value="facebook"><input type="hidden" name="acc" value="<?= e($a['id']) ?>"><button class="btn-ghost sm" type="submit" title="Gỡ kết nối">×</button></form><?php endif; ?>
                <?php endforeach; ?>
                <?php if (Perm::isManager()): ?><form method="post" action="<?= e(url('fb-ket-noi')) ?>" style="margin-left:auto"><?= csrf_field() ?><input type="hidden" name="pf" value="facebook"><button class="btn-ghost sm" type="submit"><?= icon('plus', 'ico sm') ?> Thêm / kết nối lại Fanpage</button></form><?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($tab === 'zalo' && $st['accounts']): ?>
            <section class="panel" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:10px 14px">
                <small class="muted">Zalo OA đã kết nối:</small>
                <?php foreach ($st['accounts'] as $a): ?>
                    <span class="pill"><?= e($a['name']) ?></span>
                    <?php if (Perm::isManager()): ?><form method="post" action="<?= e(url('zalo-ngat')) ?>" style="display:inline" onsubmit="return confirm('Gỡ Zalo OA này khỏi CRM? Tin nhắn cũ vẫn giữ.')"><?= csrf_field() ?><input type="hidden" name="pf" value="zalo"><input type="hidden" name="acc" value="<?= e($a['id']) ?>"><button class="btn-ghost sm" type="submit" title="Gỡ kết nối">×</button></form><?php endif; ?>
                <?php endforeach; ?>
                <?php if (Perm::isManager()): ?><form method="post" action="<?= e(url('zalo-ket-noi')) ?>" style="margin-left:auto"><?= csrf_field() ?><input type="hidden" name="pf" value="zalo"><button class="btn-ghost sm" type="submit"><?= icon('plus', 'ico sm') ?> Thêm / kết nối lại OA</button></form><?php endif; ?>
                <?php if (Perm::isManager()): ?><small class="muted" style="flex-basis:100%">Webhook (để tin khách về ngay, không chờ 10 phút): khai báo <code><?= e(Zalo::webhookUrl()) ?></code> ở mục Webhook của app trên developers.zalo.me và bật sự kiện "Người dùng gửi tin nhắn", "OA gửi tin nhắn".</small><?php endif; ?>
            </section>
            <?php if (Perm::isManager()): $zOa = Zalo::oa((string) $st['accounts'][0]['id']); ?>
                <details class="panel" style="padding:10px 14px">
                    <summary style="cursor:pointer"><b><?= icon('send', 'ico sm') ?> Gửi tin ZNS (thông báo theo mẫu Zalo đã duyệt, gửi tới số điện thoại)</b></summary>
                    <?php $tpls = []; $tplErr = ''; if (isset($_GET['zns']) && $zOa) { try { $tpls = Zalo::znsTemplates($zOa); } catch (Throwable $e) { $tplErr = $e->getMessage(); } } ?>
                    <?php if (!isset($_GET['zns'])): ?>
                        <p class="muted" style="margin:8px 0">ZNS dùng cho xác nhận đơn, nhắc lịch, chăm sóc sau mua. Mỗi tin tính phí theo bảng giá Zalo và chỉ gửi được mẫu đã được Zalo duyệt. <a class="gold" href="<?= e(url('tin-nhan-kh', ['tab' => 'zalo', 'zns' => 1])) ?>#zns">Tải danh sách mẫu ZNS</a></p>
                    <?php elseif ($tplErr !== ''): ?>
                        <p class="bad" style="margin:8px 0" id="zns"><?= e($tplErr) ?></p>
                    <?php elseif (!$tpls): ?>
                        <p class="muted" style="margin:8px 0" id="zns">OA chưa có mẫu ZNS nào được duyệt. Tạo mẫu ở account.zalo.cloud (ZNS) rồi quay lại.</p>
                    <?php else: ?>
                        <form method="post" action="<?= e(url('zalo-zns')) ?>" class="form" id="zns" style="display:grid;gap:8px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));margin-top:8px" onsubmit="return confirm('Gửi tin ZNS (có tính phí) tới số này?')">
                            <?= csrf_field() ?><input type="hidden" name="pf" value="zalo"><input type="hidden" name="acc" value="<?= e((string) $zOa['oa_id']) ?>">
                            <label><span>Mẫu ZNS</span><select name="template_id" required><?php foreach ($tpls as $tp): ?><option value="<?= e($tp['id']) ?>" data-params="<?= e(implode(',', $tp['params'])) ?>"><?= e($tp['name']) ?> (<?= e($tp['id']) ?>)</option><?php endforeach; ?></select></label>
                            <label><span>Số điện thoại khách</span><input name="phone" required placeholder="0912 345 678"></label>
                            <label style="grid-column:1/-1"><span>Tham số mẫu (mỗi dòng: tên = giá trị)</span><textarea name="params" rows="4" placeholder="customer_name = Nguyễn Văn A&#10;order_code = DH0123"><?= e(implode("\n", array_map(static fn ($x) => $x . ' = ', $tpls[0]['params']))) ?></textarea></label>
                            <div><button class="btn-gold" type="submit"><?= icon('send', 'ico sm') ?> Gửi ZNS</button></div>
                        </form>
                        <script>(function(){var f=document.getElementById('zns');if(!f)return;var s=f.querySelector('[name=template_id]'),t=f.querySelector('[name=params]');s.addEventListener('change',function(){var p=(s.selectedOptions[0].dataset.params||'').split(',').filter(Boolean);t.value=p.map(function(x){return x+' = ';}).join('\n');});})();</script>
                    <?php endif; ?>
                </details>
            <?php endif; ?>
        <?php endif; ?>

        <style>
            .cs-inbox { display: grid; grid-template-columns: minmax(270px, 370px) 1fr; gap: 14px; align-items: start; }
            .cs-bub { max-width: 78%; padding: 9px 12px; border-radius: 14px; }
            .cs-bub.me { background: rgba(242,195,81,.16); border: 1px solid rgba(242,195,81,.35); }
            .cs-bub.kh { background: rgba(255,255,255,.05); border: 1px solid var(--line-soft); }
            .cs-card { display: flex; gap: 10px; align-items: center; padding: 8px; border-radius: 10px; background: rgba(0,0,0,.18); border: 1px solid var(--line-soft); min-width: 200px; }
            .cs-card img { width: 52px; height: 52px; border-radius: 8px; object-fit: cover; flex: none; }
            @media (max-width: 860px) { .cs-inbox { grid-template-columns: 1fr; } .cs-inbox.has-c .cs-list-pane { display: none; } .cs-inbox:not(.has-c) .cs-chat-pane { display: none; } .cs-bub { max-width: 90%; } }
        </style>
        <div class="cs-inbox<?= $cur ? ' has-c' : '' ?>">
            <section class="panel cs-list-pane" style="padding:0;overflow:hidden">
                <form method="get" action="/" style="display:flex;gap:6px;padding:10px;border-bottom:1px solid var(--line-soft);flex-wrap:wrap">
                    <input type="hidden" name="p" value="tin-nhan-kh"><input type="hidden" name="tab" value="<?= e($tab) ?>">
                    <label class="rec-search" style="flex:1;min-width:150px"><?= icon('search', 'ico sm') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Tìm tên khách, nội dung tin..."></label>
                    <select name="loc" onchange="this.form.submit()" aria-label="Lọc hội thoại">
                        <?php $cc = $counts[$tab]; foreach (['' => 'Tất cả (' . num($cc['total']) . ')', 'unread' => 'Chưa đọc (' . num($cc['unread_convs']) . ')', 'unreplied' => 'Chưa trả lời (' . num($cc['unreplied']) . ')'] as $k => $l): ?><option value="<?= e($k) ?>" <?= $loc === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                    </select>
                    <?php if (count($st['accounts']) > 1): ?>
                        <select name="acc" onchange="this.form.submit()" aria-label="Lọc theo shop / trang">
                            <option value="">Tất cả <?= $tab === 'facebook' ? 'trang' : ($tab === 'zalo' ? 'OA' : 'shop') ?></option>
                            <?php foreach ($st['accounts'] as $a): ?><option value="<?= e($a['id']) ?>" <?= $accF === $a['id'] ? 'selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </form>
                <?php $accName = array_column($st['accounts'], 'name', 'id'); ?>
                <ul class="list" style="margin:0;padding:0">
                    <?php foreach ($res['rows'] as $r): $on = $cur && $cur['id'] === $r['id'] && $cur['account'] === $r['account']; ?>
                        <li style="padding:0;<?= $on ? 'background:rgba(242,195,81,.08)' : '' ?>">
                            <a href="<?= e($ilink(['a' => $r['account'], 'c' => $r['id'], 'trang' => $pg > 1 ? $pg : null])) ?>" style="display:flex;gap:10px;align-items:center;padding:10px 12px;width:100%;min-width:0">
                                <?= CsInbox::avatarHtml($r, 42) ?>
                                <span style="flex:1;min-width:0">
                                    <span style="display:flex;justify-content:space-between;gap:6px"><b style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($r['buyer_name'] !== '' ? $r['buyer_name'] : 'Khách ' . $r['buyer_id']) ?></b><small class="muted" style="flex:none"><?= e($fmtTime((int) $r['last_time'])) ?></small></span>
                                    <small class="muted" style="display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= $r['last_from_buyer'] || !(int) ($r['msgs_at'] ?? 0) ? '' : 'Shop: ' ?><?= e($r['last_text'] !== '' ? $r['last_text'] : '…') ?></small>
                                    <?php if (count($st['accounts']) > 1): ?><small class="muted" style="font-size:11px"><?= e($accName[$r['account']] ?? $r['account']) ?></small><?php endif; ?>
                                </span>
                                <?php if ((int) $r['unread'] > 0): ?><span class="pill red" style="flex:none"><?= num((int) $r['unread']) ?></span><?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                    <?php if (!$res['rows']): ?><li class="muted" style="padding:16px"><?= $loc !== '' || $q !== '' ? 'Không có hội thoại khớp điều kiện lọc.' : ($st['accounts'] ? 'Chưa có hội thoại nào (tự cập nhật từ ' . e(CsInbox::PLATFORMS[$tab]) . ' mỗi 10 phút).' : 'Chờ kết nối ' . e(CsInbox::PLATFORMS[$tab]) . '.') ?></li><?php endif; ?>
                </ul>
                <?= $pager($res['total'], 30) ?>
            </section>

            <section class="panel cs-chat-pane" style="padding:0;overflow:hidden">
                <?php if ($cur): $msgs = CsInbox::messages($tab, (string) $cur['account'], (string) $cur['id']);
                    $hidden = '<input type="hidden" name="pf" value="' . e($tab) . '"><input type="hidden" name="acc" value="' . e($cur['account']) . '"><input type="hidden" name="conv" value="' . e($cur['id']) . '">';
                    $orderRef = ''; foreach (array_reverse($msgs) as $m) { $mc = json_decode((string) $m['content'], true) ?: []; if (($mc['order_id'] ?? '') !== '') { $orderRef = (string) $mc['order_id']; break; } }
                    $case = url('ql', ['e' => 'cskh_cases', 'new' => 1, 'channel' => in_array($tab, ['facebook', 'zalo'], true) ? 'Facebook / Zalo' : CsInbox::PLATFORMS[$tab], 'customer_name' => $cur['buyer_name'],
                        'order_ref' => $orderRef, 'title' => mb_substr((string) $cur['last_text'], 0, 180), 'back' => $_SERVER['REQUEST_URI'] ?? '']); ?>
                    <header style="display:flex;gap:12px;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid var(--line-soft);flex-wrap:wrap">
                        <span style="display:flex;gap:10px;align-items:center;min-width:0"><?= CsInbox::avatarHtml($cur, 44) ?>
                            <span><b class="gold"><?= e($cur['buyer_name'] !== '' ? $cur['buyer_name'] : 'Khách ' . $cur['buyer_id']) ?></b><br><small class="muted"><?= e(CsInbox::PLATFORMS[$tab]) ?> · <?= e($accName[$cur['account']] ?? $cur['account']) ?></small></span></span>
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                            <form method="post" action="<?= e(url('cs-tai')) ?>"><?= csrf_field() . $hidden ?><button class="btn-ghost sm" type="submit"><?= icon('download', 'ico sm') ?> Tải tin mới / cũ hơn</button></form>
                            <?php if ((int) $cur['unread'] > 0): ?><form method="post" action="<?= e(url('cs-doc')) ?>"><?= csrf_field() . $hidden ?><button class="btn-ghost sm" type="submit"><?= icon('check', 'ico sm') ?> Đánh dấu đã đọc</button></form><?php endif; ?>
                            <a class="btn-ghost sm" href="<?= e($case) ?>"><?= icon('plus', 'ico sm') ?> Tạo phiếu CSKH</a>
                            <a class="btn-ghost sm" href="<?= e($ilink(['a' => null, 'c' => null])) ?>">Đóng</a>
                        </div>
                    </header>
                    <?php $phs = CsInbox::phones($msgs); if ($phs): $canKd = Perm::grants('kinh-doanh'); $back = $_SERVER['REQUEST_URI'] ?? ''; ?>
                        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:8px 16px;border-bottom:1px solid var(--line-soft);background:rgba(242,195,81,.05)">
                            <small class="muted"><?= icon('phone', 'ico sm') ?> Khách đã gửi số:</small>
                            <?php foreach ($phs as $ph): ?>
                                <b class="gold"><?= e($ph['phone']) ?></b>
                                <?php if ($ph['customer']): ?>
                                    <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'customers', 'id' => $ph['customer']['id']])) ?>"><?= icon('user', 'ico sm') ?> Khách cũ: <?= e($ph['customer']['name']) ?></a>
                                    <?php if ($canKd): ?><a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'orders', 'new' => 1, 'customer_id' => (string) $ph['customer']['id'], 'channel' => in_array($tab, ['facebook', 'zalo'], true) ? 'Facebook / Zalo' : 'Khác', 'note' => 'Đơn từ tin nhắn ' . CsInbox::PLATFORMS[$tab], 'back' => $back])) ?>"><?= icon('cart', 'ico sm') ?> Tạo đơn</a><?php endif; ?>
                                <?php elseif ($canKd): ?>
                                    <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'customers', 'new' => 1, 'name' => $cur['buyer_name'], 'phone' => $ph['phone'], 'kind' => 'Khách lẻ', 'source' => Sources::FROM_INBOX[$tab] ?? '', 'status' => 'Đang hoạt động', 'note' => 'Khách nhắn qua ' . CsInbox::PLATFORMS[$tab] . ' (' . ($accName[$cur['account']] ?? $cur['account']) . ')', 'back' => $back])) ?>"><?= icon('user-plus', 'ico sm') ?> Lưu khách hàng</a>
                                <?php endif; ?>
                                <a class="btn-ghost sm" href="tel:<?= e($ph['phone']) ?>" title="Gọi"><?= icon('phone', 'ico sm') ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div style="display:flex;flex-direction:column;gap:8px;padding:14px 16px;max-height:600px;overflow-y:auto" id="csChat">
                        <?php $day = ''; foreach ($msgs as $m): $c = json_decode((string) $m['content'], true) ?: []; $mine = !(int) $m['from_buyer']; $t = (string) $m['type'];
                            if (date('Y-m-d', (int) $m['create_time']) !== $day): $day = date('Y-m-d', (int) $m['create_time']); ?>
                                <div class="muted" style="text-align:center;font-size:12px;margin:6px 0"><?= e(date('d/m/Y', (int) $m['create_time'])) ?></div>
                            <?php endif; ?>
                            <?php if ($t === 'SYSTEM'): ?>
                                <div class="muted" style="text-align:center;font-size:12px;padding:2px 30px"><?= nl2br(e((string) ($c['text'] ?? ''))) ?></div>
                            <?php else: ?>
                                <div style="display:flex;<?= $mine ? 'justify-content:flex-end' : '' ?>">
                                    <div class="cs-bub <?= $mine ? 'me' : 'kh' ?>">
                                        <?php if ($t === 'IMAGE' || ($t === 'STICKER' && ($c['image'] ?? '') !== '')): ?>
                                            <a href="<?= e((string) ($c['image'] ?? '')) ?>" target="_blank" rel="noopener noreferrer"><img src="<?= e((string) ($c['image'] ?? '')) ?>" alt="Ảnh khách gửi" loading="lazy" referrerpolicy="no-referrer" style="max-width:240px;max-height:240px;border-radius:8px;display:block"></a>
                                        <?php elseif ($t === 'VIDEO'): ?>
                                            <?php if (($c['video'] ?? '') !== ''): ?><video src="<?= e((string) $c['video']) ?>" <?= ($c['cover'] ?? '') !== '' ? 'poster="' . e((string) $c['cover']) . '"' : '' ?> controls preload="none" style="max-width:260px;max-height:260px;border-radius:8px;display:block"></video><?php else: ?>[Video]<?php endif; ?>
                                        <?php elseif ($t === 'PRODUCT'): $pi = CsInbox::productInfo($tab, (string) ($c['product_id'] ?? '')); $img = ($pi['image'] ?? '') ?: (string) ($c['image'] ?? ''); ?>
                                            <?php if (($c['text'] ?? '') !== ''): ?><small class="muted" style="display:block;margin-bottom:4px"><?= e((string) $c['text']) ?></small><?php endif; ?>
                                            <a class="cs-card" href="<?= e((string) ($c['link'] ?? '#')) ?>" target="_blank" rel="noopener noreferrer">
                                                <?php if ($img !== ''): ?><img src="<?= e($img) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><?= icon('package', 'ico gold') ?><?php endif; ?>
                                                <span style="min-width:0"><b style="display:block;font-size:13px"><?= e(($pi['title'] ?? '') ?: (($c['title'] ?? '') ?: 'Sản phẩm mã ' . ($c['product_id'] ?? ''))) ?></b><?php if (isset($pi['price']) && $pi['price'] !== null): ?><small class="gold"><?= e(num((float) $pi['price']) . ' đ') ?></small><?php endif; ?></span>
                                            </a>
                                        <?php elseif ($t === 'ORDER'): $oi = CsInbox::orderInfo($tab, (string) ($c['order_id'] ?? '')); ?>
                                            <?php if (($c['text'] ?? '') !== ''): ?><small class="muted" style="display:block;margin-bottom:4px"><?= e((string) $c['text']) ?></small><?php endif; ?>
                                            <div class="cs-card"><?= icon('package', 'ico gold') ?><span><b style="font-size:13px">Đơn <?= e((string) ($c['order_id'] ?? '')) ?></b><?php if ($oi): ?><br><small class="muted"><?= e($oi['status']) ?> · <?= e(num((float) $oi['total']) . ' đ') ?></small><?php endif; ?></span></div>
                                        <?php elseif ($t === 'FILE'): ?>
                                            <?php if (($c['text'] ?? '') !== ''): ?><div style="white-space:pre-wrap;word-break:break-word;margin-bottom:4px"><?= e((string) $c['text']) ?></div><?php endif; ?>
                                            <a class="gold" href="<?= e((string) ($c['link'] ?? '#')) ?>" target="_blank" rel="noopener noreferrer"><?= icon('download', 'ico sm') ?> <?= e((string) ($c['title'] ?? 'Tệp')) ?></a>
                                        <?php else: ?>
                                            <div style="white-space:pre-wrap;word-break:break-word"><?= e((string) ($c['text'] ?? '')) ?></div>
                                        <?php endif; ?>
                                        <?php if (in_array($t, ['IMAGE', 'VIDEO'], true) && ($c['text'] ?? '') !== ''): ?><div style="white-space:pre-wrap;word-break:break-word;margin-top:4px"><?= e((string) $c['text']) ?></div><?php endif; ?>
                                        <small class="muted" style="display:block;margin-top:3px;font-size:11px;text-align:right"><?= e(date('H:i', (int) $m['create_time'])) ?><?= $mine && $m['sent_by'] !== '' ? ' · gửi từ CRM bởi ' . e($m['sent_by']) : ($mine && $m['sender_name'] !== '' ? ' · ' . e($m['sender_name']) : '') ?></small>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <?php if (!$msgs): ?><p class="muted" style="text-align:center">Chưa tải tin nhắn của hội thoại này. Bấm "Tải tin mới / cũ hơn".</p><?php endif; ?>
                    </div>
                    <?php if ((int) $cur['can_reply']): $aiDraft = (int) $cur['last_from_buyer'] && Agents::can('cskh') ? Agents::savedDraft($tab, (string) $cur['account'], (string) $cur['id'], (int) $cur['last_time']) : null; ?>
                        <?php if ($aiDraft): ?><p class="muted" style="margin:0;padding:8px 16px 0;border-top:1px solid var(--line-soft)"><?= icon('sparkles', 'ico sm') ?> AI AGENT KA đã soạn sẵn câu trả lời bên dưới. Anh/chị xem lại, sửa nếu cần rồi bấm Gửi.</p><?php endif; ?>
                        <?php $qk = CsInbox::quick(); $tenKh = trim((string) $cur['buyer_name']) !== '' ? (string) $cur['buyer_name'] : 'anh/chị'; ?>
                        <div class="cs-quick">
                            <?php foreach ($qk as [$qt, $qx]): ?><button type="button" class="chip" data-quick="<?= e(str_replace('{ten}', $tenKh, $qx)) ?>" title="<?= e(str_replace('{ten}', $tenKh, $qx)) ?>"><?= e($qt) ?></button><?php endforeach; ?>
                            <?php if (Perm::isManager()): ?>
                                <details class="cs-quick-edit"><summary class="chip">Sửa mẫu</summary>
                                    <form method="post" action="<?= e(url('cs-mau')) ?>"><?= csrf_field() . $hidden ?>
                                        <textarea name="mau" rows="6" placeholder="Mỗi dòng: Tiêu đề | Nội dung. {ten} = tên khách"><?= e(implode("\n", array_map(static fn ($x) => $x[0] . ' | ' . $x[1], $qk))) ?></textarea>
                                        <small class="muted">Mỗi dòng 1 câu: <b>Tiêu đề | Nội dung</b>. Viết {ten} để tự điền tên khách. Tối đa 30 câu.</small>
                                        <button class="btn-gold sm" type="submit">Lưu câu trả lời nhanh</button>
                                    </form>
                                </details>
                            <?php endif; ?>
                        </div>
                        <form method="post" action="<?= e(url('cs-gui')) ?>" style="display:flex;gap:8px;padding:12px 16px;<?= $aiDraft ? '' : 'border-top:1px solid var(--line-soft)' ?>">
                            <?= csrf_field() . $hidden ?>
                            <textarea name="text" rows="<?= $aiDraft ? 4 : 2 ?>" maxlength="2000" required placeholder="Trả lời <?= e($cur['buyer_name'] ?: 'khách') ?>... (gửi thẳng qua <?= e(CsInbox::PLATFORMS[$tab]) ?>)" style="flex:1;resize:vertical;min-height:44px"><?= e((string) $aiDraft) ?></textarea>
                            <div style="display:flex;flex-direction:column;gap:6px">
                                <?php if (Agents::can('cskh')): ?><button class="btn-ghost sm" type="button" data-agent-draft="<?= e(url('agent-cskh')) ?>" title="AI AGENT KA soạn câu trả lời: tư vấn, báo giá, chốt đơn, xin SĐT / địa chỉ. Anh/chị xem lại rồi bấm Gửi."><?= icon('sparkles', 'ico sm') ?> AI soạn</button><?php endif; ?>
                                <button class="btn-gold" type="submit"><?= icon('send', 'ico sm') ?> Gửi</button>
                            </div>
                        </form>
                    <?php else: ?>
                        <p class="muted" style="margin:0;padding:12px 16px;border-top:1px solid var(--line-soft)"><?= icon('bell', 'ico sm') ?> <?= e(CsInbox::PLATFORMS[$tab]) ?> không cho shop nhắn hội thoại này lúc này (khách lâu không tương tác). Chỉ xem được tin.</p>
                    <?php endif; ?>
                    <script>(function(){var b=document.getElementById('csChat');if(b){b.scrollTop=b.scrollHeight;}
                        document.querySelectorAll('[data-quick]').forEach(function(q){q.addEventListener('click',function(){var t=document.querySelector('form[action*="cs-gui"] textarea[name=text]');if(!t)return;t.value=(t.value.trim()?t.value.replace(/\s+$/,'')+' ':'')+q.dataset.quick;t.focus();});});})();</script>
                <?php else: ?>
                    <div style="padding:30px;text-align:center" class="muted"><?= icon('chat', 'ico gold') ?><p>Chọn một hội thoại để xem toàn bộ tin nhắn và trả lời khách.</p></div>
                <?php endif; ?>
            </section>
        </div>
    <?php endif; ?>
</div>

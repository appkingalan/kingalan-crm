<?php
/** @var array $user */
// Trang chủ điện thoại của nhân viên: 5 ô vừa một màn hình, không phải kéo (app/PhoneHome.php).
$me = (string) $user['username'];
$att = null;
$ev = [];
$chatN = 0;
try { $att = Attendance::row($me, date('Y-m-d')); } catch (Throwable) { }
try { $ev = PhoneHome::today($me); } catch (Throwable) { }
if (Perm::canPage('chat')) { $chatN = Chat::unreadTotal(); }
$ntfN = Notify::unread();
$hm = static fn ($v) => date('H:i', strtotime((string) $v));
$in = $att['in_at'] ?? null;
$out = $att['out_at'] ?? null;
$sub = [
    'lich-lam-viec' => $ev ? $hm($ev[0]['start_at']) . ' ' . $ev[0]['title'] : 'Hôm nay không còn lịch',
    'ka-ai' => 'Hỏi gì cũng được',
    'chat' => $chatN ? 'Có tin chưa đọc' : 'Không có tin mới',
    'thong-bao' => $ntfN ? 'Có thông báo mới' : 'Đã xem hết',
];
$count = ['chat' => $chatN, 'ntf' => $ntfN];
$dow = ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];
?>
<div class="ph">
    <p class="ph-hi"><b><?= e(greeting()) ?>, <?= e($user['name']) ?></b><span><?= e($dow[(int) date('w')] . ', ' . date('d/m')) ?></span></p>
    <?php if (Perm::canPage('cham-cong')): ?>
    <section class="ph-att">
        <a href="<?= e(url('cham-cong')) ?>"><?= icon('clock') ?><span><strong>Chấm công</strong><small><?= e(!$in ? 'Hôm nay chưa vào ca' : 'Vào ca ' . $hm($in) . ($out ? ' · ra ca ' . $hm($out) : '')) ?></small></span></a>
        <?php if (!$in): ?>
            <form method="post" action="<?= e(url('cham-cong-bam')) ?>"><?= csrf_field() ?><button class="btn-gold" type="submit">Vào ca</button></form>
        <?php else: ?>
            <a class="btn-ghost" href="<?= e(url('cham-cong')) ?>"><?= $out ? 'Xem công' : 'Ra ca' ?></a>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <nav class="ph-grid" aria-label="Mục chính">
        <?php foreach (PhoneHome::items() as $i): if ($i['page'] === 'cham-cong') { continue; } $n = $count[$i['n'] ?? ''] ?? 0; ?>
            <a class="ph-tile<?= !empty($i['ai']) ? ' ai' : '' ?>" href="<?= e(url($i['page'])) ?>"<?= !empty($i['ai']) ? ' data-open-ai' : '' ?>>
                <i><?= icon($i['icon']) ?></i>
                <strong><?= e($i['label']) ?></strong>
                <small><?= e($sub[$i['page']]) ?></small>
                <?php if (isset($i['n'])): ?><b class="nb" data-nb="<?= e($i['n']) ?>"<?= $n ? '' : ' hidden' ?>><?= $n > 99 ? '99+' : $n ?></b><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="ph-foot">
        <button type="button" class="btn-ghost sm" data-push-strip hidden></button>
        <button type="button" class="btn-ghost sm" data-toggle-sidebar><?= icon('apps', 'ico sm') ?> Xem thêm</button>
    </div>
</div>

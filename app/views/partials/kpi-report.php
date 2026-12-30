<?php /** Một báo cáo kết quả: chữ, hình, tệp, ý kiến người duyệt. @var array $r dòng ka_work_results (files đã giải mã) @var bool $who hiện tên người gửi */
$kn = Users::names();
[$tone, $lbl] = WorkKpi::STATES[$r['status']] ?? ['mute', $r['status']];
$src = static fn (int $i, bool $dl = false): string => url('kpi-tep', ['r' => $r['id'], 'i' => $i] + ($dl ? ['dl' => 1] : []));
$isImg = static fn (array $f): bool => (bool) preg_match('/\.(jpe?g|png|gif|webp)$/i', (string) $f['f']);
?>
<div class="kp-rep">
    <div class="kp-rep-top"><small class="muted">Báo cáo <?= e(($who ?? false) ? 'của ' . ($kn[$r['username']] ?? $r['username']) . ' · ' : '') ?><?= e(date('H:i d/m/Y', strtotime((string) $r['created_at']))) ?></small> <em class="pill <?= e($tone) ?>"><?= e($lbl) ?></em></div>
    <?php if ((string) $r['body'] !== ''): ?><p class="kp-rep-body"><?= nl2br((string) preg_replace('~https?://[^\s<]+~u', '<a class="gold" href="$0" target="_blank" rel="noopener nofollow">$0</a>', e($r['body']))) ?></p><?php endif; ?>
    <?php if ((string) $r['body'] === '' && !$r['files']): ?><p class="kp-rep-note">Bấm hoàn thành, không kèm báo cáo.</p><?php endif; ?>
    <?php if ($r['files']): ?>
        <div class="kp-files">
            <?php foreach ($r['files'] as $i => $f): ?>
                <?php if ($isImg($f)): ?><a class="img" href="<?= e($src($i)) ?>" target="_blank" rel="noopener" title="<?= e($f['n']) ?>"><img src="<?= e($src($i)) ?>" alt="<?= e($f['n']) ?>" loading="lazy"></a>
                <?php else: ?><a class="doc" href="<?= e($src($i)) ?>" target="_blank" rel="noopener"><?= icon('file', 'ico sm') ?><span><?= e($f['n']) ?></span></a><?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($r['decided_at'] && $r['reviewer']): ?>
        <p class="kp-rep-note <?= $r['status'] === 'lai' ? 'bad' : '' ?>"><b><?= e($kn[$r['reviewer']] ?? $r['reviewer']) ?></b> <?= $r['status'] === 'lai' ? 'báo cần làm lại' : 'đã OK' ?> lúc <?= e(date('H:i d/m', strtotime((string) $r['decided_at']))) ?><?= (string) $r['note'] !== '' ? ': ' . e($r['note']) : '' ?></p>
    <?php endif; ?>
</div>

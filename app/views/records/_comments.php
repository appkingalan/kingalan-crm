<?php /** @var string $e @var int $id @var ?string $back */ $comments = Records::comments($e, $id); ?>
<section class="panel" id="binh-luan">
    <?= ph('chat', 'Trao đổi', '', '(' . count($comments) . ')') ?>
    <div class="rec-comments">
        <?php foreach ($comments as $c): $mine = $c['username'] === Perm::me()['username']; ?>
            <div class="msg <?= $mine ? 'me' : 'other' ?>"><b><?= e(Users::names()[$c['username']] ?? $c['username']) ?></b><?= Records::commentHtml((string) $c['body']) ?><small><?= e(Notify::ago($c['created_at'])) ?></small></div>
        <?php endforeach; ?>
        <?php if (!$comments): ?><p class="muted">Chưa có trao đổi. Bình luận sẽ được báo cho người tạo và người được giao. Gõ @ để nhắc tên đồng nghiệp.</p><?php endif; ?>
    </div>
    <form class="rec-comment-form" method="post" action="<?= e(url('ql-comment')) ?>">
        <?= csrf_field() ?><input type="hidden" name="e" value="<?= e($e) ?>"><input type="hidden" name="id" value="<?= (int) $id ?>">
        <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
        <?php $mu = []; foreach (Users::all() as $u) { if ((int) ($u['active'] ?? 1) === 1 && $u['username'] !== Perm::me()['username']) { $mu[] = [$u['username'], $u['name']]; } } ?>
        <textarea name="body" rows="2" placeholder="Viết bình luận, cập nhật tiến độ... Gõ @ để nhắc tên" required data-mention="<?= e(json_encode($mu, JSON_UNESCAPED_UNICODE)) ?>"></textarea>
        <button class="btn-gold icon-only" aria-label="Gửi"><?= icon('send') ?></button>
    </form>
</section>

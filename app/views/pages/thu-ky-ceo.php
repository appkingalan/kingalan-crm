<?php
/** @var array $user @var array $info */
$me = Perm::me()['username'];
$ready = Records::ready();
$today = $ready ? Records::rows('events', ['where' => 'DATE(t.start_at) = CURDATE()', 'order' => 'start_at ASC', 'limit' => 10]) : [];
$next = $ready ? (Records::rows('events', ['where' => 't.start_at >= NOW()', 'order' => 'start_at ASC', 'limit' => 1])[0] ?? null) : null;
$appr = $ready ? Records::rows('approvals', ['where' => "t.status = 'Chờ duyệt' AND (t.approver = ?" . (Perm::isAdmin() ? ' OR t.approver IS NULL' : '') . ')', 'params' => [$me], 'limit' => 8]) : [];
$urgent = count(array_filter($appr, static fn ($a) => $a['level'] === 'Khẩn cấp'));
$todo = $ready ? Records::rows('tasks', ['where' => "t.assignee = ? AND t.status NOT IN ('Hoàn thành','Tạm dừng')", 'params' => [$me], 'limit' => 8]) : [];
$late = count(array_filter($todo, static fn ($t) => $t['deadline'] && strtotime($t['deadline']) < time()));
$unreadChat = $ready ? Chat::unreadTotal() : 0;
$tone = ['Họp' => 'blue', 'Gặp đối tác' => 'green', 'Sự kiện' => 'red', 'Livestream' => 'gold', 'Đào tạo' => 'purple'];
$back = url('thu-ky-ceo');
?>
<div class="dash">
    <?= hero('idcard', 'Thư ký CEO', 'Lịch làm việc · Việc cần duyệt · Nhắc việc · Ghi chú của ' . $user['name'], ['tq-ceo.jpg', 'tq-hq.jpg'],
        '<span class="hero-chip">' . icon('calendar', 'ico sm') . e(vn_weekday()) . ', ' . date('d/m/Y') . ' &nbsp;|&nbsp; Tuần ' . (int) date('W') . '</span>') ?>

    <div class="row c4">
        <?= kpi('calendar', 'Lịch hôm nay', count($today) . ' cuộc hẹn', '', $next ? 'Tiếp theo: ' . date('H:i', strtotime($next['start_at'])) . ' ' . $next['title'] : 'Chưa có lịch sắp tới', true, url('lich-lam-viec')) ?>
        <?= kpi('shield', 'Chờ CEO phê duyệt', count($appr) . ' đề xuất', '', $urgent ? $urgent . ' việc khẩn' : 'không có việc khẩn', true, url('phe-duyet')) ?>
        <?= kpi('bell', 'Nhắc việc', count($todo) . ' việc', '', $late ? $late . ' việc quá hạn' : 'không có việc quá hạn', true, url('ql', ['e' => 'tasks', 'mine' => 1])) ?>
        <?= kpi('chat', 'Tin nhắn chưa đọc', $unreadChat . ' tin', '', 'Chat nội bộ', true, url('chat')) ?>
    </div>

    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c2">
                <section class="panel">
                    <?= ph('calendar', 'Lịch làm việc hôm nay', '<a class="live-add" href="' . e(url('ql', ['e' => 'events', 'new' => 1, 'back' => $back])) . '">' . icon('plus', 'ico xs') . ' Thêm</a>' . more_link('lich-lam-viec') . ' ' . data_tag(true)) ?>
                    <ul class="list">
                        <?php foreach ($today as $ev): ?>
                            <li><?= icon('clock') ?><time><?= e(date('H:i', strtotime($ev['start_at']))) ?></time><a class="t" href="<?= e(url('ql', ['e' => 'events', 'id' => $ev['id'], 'back' => $back])) ?>"><?= e($ev['title']) ?><?= $ev['location'] ? ' · ' . e($ev['location']) : '' ?></a><span class="pill <?= $tone[$ev['kind']] ?? 'blue' ?>"><?= e($ev['kind']) ?></span></li>
                        <?php endforeach; ?>
                        <?php if (!$today): ?><li class="muted">Hôm nay chưa có lịch.</li><?php endif; ?>
                    </ul>
                </section>
                <section class="panel">
                    <?= ph('shield', 'Việc chờ CEO phê duyệt', more_link('phe-duyet') . ' ' . data_tag(true)) ?>
                    <ul class="list">
                        <?php foreach ($appr as $a): ?>
                            <li><?= icon('shield') ?><a class="t" href="<?= e(url('ql', ['e' => 'approvals', 'id' => $a['id'], 'back' => $back])) ?>"><?= e($a['title']) ?><?= $a['amount'] ? ' · ' . e(money_short((float) $a['amount'])) : '' ?></a><span class="pill <?= $a['level'] === 'Khẩn cấp' ? 'red' : 'gold' ?>"><?= e($a['level'] === 'Khẩn cấp' ? 'Khẩn' : date('d/m', strtotime($a['created_at']))) ?></span></li>
                        <?php endforeach; ?>
                        <?php if (!$appr): ?><li class="muted">Không có đề xuất nào chờ duyệt.</li><?php endif; ?>
                    </ul>
                </section>
            </div>
            <div class="row c2">
                <section class="panel">
                    <?= ph('bell', 'Nhắc việc', '<a class="more" href="' . e(url('ql', ['e' => 'tasks', 'mine' => 1])) . '">Việc của tôi ' . icon('arrow-right', 'ico xs') . '</a>' . data_tag(true)) ?>
                    <ul class="list">
                        <?php foreach ($todo as $t): $over = $t['deadline'] && strtotime($t['deadline']) < time(); ?>
                            <li><?= icon('flag') ?><a class="t" href="<?= e(url('ql', ['e' => 'tasks', 'id' => $t['id'], 'back' => $back])) ?>"><?= e($t['title']) ?></a><?= $over ? '<span class="pill red">Quá hạn</span>' : ($t['deadline'] ? '<time>' . e(date('d/m', strtotime($t['deadline']))) . '</time>' : '') ?></li>
                        <?php endforeach; ?>
                        <?php if (!$todo): ?><li class="muted">Không có việc nào đang chờ anh.</li><?php endif; ?>
                    </ul>
                </section>
                <section class="panel">
                    <?= ph('file', 'Ghi chú nhanh', '<small class="muted">Lưu thành việc của anh</small>') ?>
                    <form method="post" action="<?= e(url('ql-save')) ?>" class="note-form">
                        <?= csrf_field() ?><input type="hidden" name="e" value="tasks"><input type="hidden" name="after" value="back"><input type="hidden" name="back" value="<?= e($back) ?>">
                        <input type="hidden" name="assignee" value="<?= e($me) ?>"><input type="hidden" name="status" value="Cần làm"><input type="hidden" name="priority" value="Bình thường">
                        <input type="text" name="title" required placeholder="Việc cần nhắc (VD: Gọi NPP miền Trung)" style="width:100%;margin-bottom:8px;height:42px;border-radius:11px;border:1px solid rgba(231,182,74,.4);background:rgba(0,0,0,.3);padding:0 12px">
                        <textarea name="description" rows="4" placeholder="Chi tiết: người cần gọi, ý tưởng..."></textarea>
                        <input type="datetime-local" name="deadline" aria-label="Hạn chót" style="width:100%;margin:8px 0;height:42px;border-radius:11px;border:1px solid rgba(231,182,74,.4);background:rgba(0,0,0,.3);padding:0 12px">
                        <button class="btn-gold" type="submit"><?= icon('check', 'ico sm') ?>Lưu ghi chú</button>
                    </form>
                </section>
            </div>
        </div>
        <div class="dash-side">
            <?= ai_side('Thư ký AI của CEO', 'Chào ' . $user['name'] . '! Em giúp anh sắp lịch, nhắc việc và tóm tắt những gì cần xử lý trong ngày.', [
                ['calendar', 'Lịch làm việc hôm nay của tôi?'],
                ['shield', 'Có gì cần tôi phê duyệt?'],
                ['file', 'Soạn thư mời họp Ban Giám đốc'],
                ['chat', 'Tóm tắt tin nhắn chưa đọc'],
            ]) ?>
        </div>
    </div>
</div>

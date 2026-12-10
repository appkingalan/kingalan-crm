<?php
/** @var array $user @var array $info */
$m = Metrics::ecom();
$ready = Ai::ready();
$st = Records::ready() ? Ai::stats(7) : null;
$ideas = Records::ready() && Perm::can('chien-luoc') ? Records::query("SELECT id, title, status, ai_state, ai_at FROM ka_ideas WHERE status IS NULL OR status NOT IN ('Hoàn thành','Huỷ') ORDER BY FIELD(status,'Chờ CEO duyệt','Cần chỉnh sửa','Mới','Đã lập kế hoạch','Đang triển khai'), id DESC LIMIT 6") : [];
$alerts = [];
if (Records::ready()) {
    try {
        $me = $user['username'];
        $n = (int) (Perm::isAdmin() ? Records::scalar("SELECT COUNT(*) FROM ka_approvals WHERE status = 'Chờ duyệt'") : Records::scalar("SELECT COUNT(*) FROM ka_approvals WHERE status = 'Chờ duyệt' AND approver = ?", [$me]));
        if ($n) { $alerts[] = ['shield', $n . ' đề xuất đang chờ anh/chị duyệt.', url('phe-duyet'), 'Duyệt ngay', 'red']; }
        $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE assignee = ? AND status NOT IN ('Hoàn thành','Tạm dừng') AND deadline < NOW()", [$me]);
        if ($n) { $alerts[] = ['tasks', $n . ' việc của anh/chị đã quá hạn.', url('cong-viec'), 'Xem việc', 'red']; }
        if (Perm::can('kho')) {
            $n = (int) Live::stockNumbers()['low'];
            if ($n) { $alerts[] = ['package', $n . ' sản phẩm dưới mức tồn tối thiểu.', url('kho'), 'Xử lý', 'gold']; }
        }
        $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE status NOT IN ('Hoàn thành','Tạm dừng') AND deadline < NOW()");
        if ($n && Perm::isManager()) { $alerts[] = ['trending', 'Toàn công ty có ' . $n . ' việc quá hạn.', url('ql', ['e' => 'tasks']), 'Xem', 'gold']; }
    } catch (Throwable) {
    }
}
?>
<div class="dash">
    <div class="row top-ai">
        <section class="hero" style="min-height:0">
            <img src="<?= e(asset('img/art/ai-hero.jpg')) ?>" alt="Trung tâm KA AI: KA Kinh doanh, KA Marketing, KA Tài chính, KA Nhân sự, KA Vận hành" style="width:100%;height:100%;object-fit:cover;display:block">
        </section>
        <section class="panel ai-chat">
            <header class="ai-side-head">
                <img src="<?= e(asset('img/art/robot2.jpg')) ?>" alt="" class="ai-robot" style="width:56px;height:56px">
                <div style="flex:1"><strong>Trợ lý KA AI</strong>
                    <?php if ($ready): ?><small class="ai-status"><i class="online" style="display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--ok)"></i> Đã kết nối <?= e(Ai::MODEL) ?> · dùng số liệu thật</small>
                    <?php else: ?><small class="ai-status off"><?= icon('lock', 'ico xs') ?> Chưa kết nối mô hình AI: <?= e(Ai::problem()) ?> Em vẫn trả lời được doanh thu, lịch, việc cần duyệt, tồn kho bằng số liệu thật.</small><?php endif; ?></div>
                <a class="btn-ghost" href="<?= e(url('ql', ['e' => 'prompts'])) ?>" title="Prompt mẫu đã lưu"><?= icon('sparkles', 'ico sm') ?> Thư viện Prompt</a>
                <button type="button" class="btn-ghost" data-ai-reset title="Bắt đầu cuộc trò chuyện mới"><?= icon('plus', 'ico sm') ?> Mới</button>
            </header>
            <div class="ai-messages" data-ai-inline>
                <div class="msg bot"><?= e(greeting()) ?>, <?= e($user['name']) ?>! Em là KA AI.
                    <?php if ($m['has']): ?>Hôm nay TMĐT đạt <?= e(vnd($m['revenue_today'])) ?> với <?= num($m['orders_today']) ?> đơn (dữ liệu thật TikTok/Shopee).<?php endif; ?>
                    Anh/chị muốn tổng hợp tình hình kinh doanh, xem lịch, việc cần duyệt hay nhờ em soạn nội dung?</div>
            </div>
            <div class="ai-suggest">
                <button type="button" data-ai-ask="Doanh thu hôm nay thế nào?">Doanh thu hôm nay</button>
                <button type="button" data-ai-ask="Lịch làm việc hôm nay của tôi?">Lịch hôm nay</button>
                <button type="button" data-ai-ask="Có gì cần tôi phê duyệt?">Việc cần duyệt</button>
                <button type="button" data-ai-ask="Sản phẩm nào sắp hết hàng?">Tồn kho</button>
                <button type="button" data-ai-ask="Soạn caption Tết cho Q.P">Soạn caption</button>
            </div>
            <form class="ai-input" data-ai-form>
                <input type="text" name="q" placeholder="Nhập câu hỏi hoặc yêu cầu cho KA AI..." autocomplete="off">
                <button type="submit" class="btn-gold icon-only" aria-label="Gửi"><?= icon('send') ?></button>
            </form>
        </section>
    </div>

    <div class="row c3">
        <section class="panel">
            <?= ph('bot', 'Hoạt động KA AI', data_tag((bool) $st), '(7 ngày qua)') ?>
            <?php if ($st && ($st['questions'] || $st['answers'])): ?>
                <ul class="list">
                    <li><?= icon('chat') ?><span class="t">Câu hỏi đã nhận</span><b><?= num($st['questions']) ?></b></li>
                    <li><?= icon('check') ?><span class="t">Trả lời bằng mô hình AI</span><b><?= num($st['answers']) ?></b></li>
                    <li><?= icon('clock') ?><span class="t">Thời gian trả lời trung bình</span><b><?= $st['ms'] ? num($st['ms'] / 1000, 1) . ' giây' : '—' ?></b></li>
                    <li><?= icon('users') ?><span class="t">Người dùng</span><b><?= num($st['users']) ?></b></li>
                    <li><?= icon('zap') ?><span class="t">Token đã dùng (vào / ra)</span><b><?= num($st['tokens_in']) ?> / <?= num($st['tokens_out']) ?></b></li>
                    <?php if ($st['errors']): ?><li><?= icon('shield') ?><span class="t">Lượt lỗi</span><b><?= num($st['errors']) ?></b></li><?php endif; ?>
                </ul>
            <?php else: ?>
                <p class="muted">Chưa có câu hỏi nào trong 7 ngày qua. Số liệu ở đây được đếm thật từ các lượt hỏi KA AI.</p>
            <?php endif; ?>
        </section>
        <section class="panel">
            <?= ph('bulb', 'Ý tưởng CEO đang xử lý', Perm::can('chien-luoc') ? '<a class="more" href="' . e(url('ql', ['e' => 'ideas', 'new' => 1])) . '">' . icon('plus', 'ico xs') . ' Ý tưởng mới</a>' : '') ?>
            <ul class="list">
                <?php foreach ($ideas as $i): ?>
                    <li><?= icon(Ideas::running($i) ? 'sparkles' : 'bulb') ?><a class="t" href="<?= e(url('y-tuong', ['id' => $i['id']])) ?>"><?= e($i['title']) ?></a><?= cell_html((Records::tone((string) $i['status']) ?? 'info') . '|' . $i['status']) ?></li>
                <?php endforeach; ?>
                <?php if (!$ideas): ?><li class="muted"><?= Perm::can('chien-luoc') ? 'Chưa có ý tưởng nào. Đưa ý tưởng để KA AI phân tích, lập kế hoạch và phân công.' : 'Mục này dành cho tài khoản có quyền Quản trị chiến lược.' ?></li><?php endif; ?>
            </ul>
        </section>
        <section class="panel">
            <?= ph('shield', 'Cảnh báo & việc cần chú ý', $alerts ? '<span class="pill red">' . count($alerts) . '</span>' : '') ?>
            <ul class="list alert-list">
                <?php foreach ($alerts as [$ic, $t, $href, $cta, $tone]): ?>
                    <li><?= icon($ic) ?><span class="t" style="white-space:normal"><?= e($t) ?></span><a class="pill <?= $tone ?>" href="<?= e($href) ?>"><?= e($cta) ?></a></li>
                <?php endforeach; ?>
                <?php if (!$alerts): ?><li class="muted">Không có cảnh báo nào lúc này.</li><?php endif; ?>
            </ul>
        </section>
    </div>

    <?= tiles([
        ['ka-ai', 'KA AI Trung tâm', 'apps'], ['kinh-doanh', 'KA Kinh doanh', 'cart'], ['marketing', 'KA Marketing', 'megaphone'],
        ['tai-chinh', 'KA Tài chính', 'coins'], ['nhan-su', 'KA Nhân sự', 'users'], ['kho', 'KA Vận hành', 'settings'],
        ['tri-thuc', 'Thư viện Prompt', 'book'], ['cong-viec', 'Tự động hóa', 'zap'], ['bao-cao', 'Báo cáo AI', 'chart'], ['cai-dat', 'Cài đặt KA AI', 'settings'],
    ], 'ka-ai') ?>
</div>

<?php
/** Ô "Anh nói sơ qua / dán link": dùng ở Quản trị chiến lược và trang Thêm ý tưởng. @var array $old @var string $pickPb */
$old ??= [];
$pickPb ??= '';
$playbooks = Playbooks::all();
$brands = Records::def('ideas')['fields']['brand']['options'];
$examples = [
    'Nhận brand son môi mới, vận hành TikTok Shop 3 tháng, mở live khi có format win',
    'Chiến dịch Tết cho ALAN Farm, set quà doanh nghiệp, xong trước 20/1',
    'Tăng trưởng Shopee Q.P quý 1/2027, nâng giá trị đơn và mở live 3 ca',
    'Ra mắt nước tẩy trang mới cho Q.P trong 4 tháng',
];
?>
    <form class="panel form cl-quick" id="y-tuong-nhanh" method="post" action="<?= e(url('y-tuong-nhanh')) ?>">
        <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
        <?= ph('sparkles', 'Anh nói sơ qua hoặc dán link, KA lập bảng kế hoạch & phân công', '<span class="muted" style="font-size:12px">' . (Ai::ready() ? 'KA AI + Bộ nhớ dự án' : 'Lập theo Bộ nhớ dự án (KA AI chưa kết nối)') . '</span>') ?>
        <textarea name="text" rows="3" required placeholder="Viết vài chữ (VD: Nhận brand mỹ phẩm mới, TikTok Shop 3 tháng) hoặc dán link: trang web, Google Docs/Slides/Sheets, TikTok, YouTube... KA tự đọc." data-cl-text><?= e((string) ($old['text'] ?? '')) ?></textarea>
        <div class="cl-chips">
            <?php foreach ($examples as $ex): ?><button type="button" class="chip" data-cl-fill="<?= e($ex) ?>"><?= e($ex) ?></button><?php endforeach; ?>
        </div>
        <div class="form-grid cl-opts">
            <label><span>Mẫu kế hoạch</span><select name="playbook"><option value="">Tự nhận diện theo câu nói</option><?php foreach ($playbooks as $k => $p): ?><option value="<?= e($k) ?>" <?= $pickPb === $k ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?></select></label>
            <label><span>Thương hiệu</span><select name="brand"><option value="">Tự nhận diện</option><?php foreach ($brands as $b): ?><option <?= ($old['brand'] ?? '') === $b ? 'selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select></label>
            <label><span>Hạn hoàn thành</span><input type="date" name="deadline" value="<?= e((string) ($old['deadline'] ?? '')) ?>"></label>
            <label><span>Ưu tiên</span><select name="priority"><?php foreach (['Cao', 'Khẩn cấp', 'Bình thường', 'Thấp'] as $p): ?><option <?= ($old['priority'] ?? 'Cao') === $p ? 'selected' : '' ?>><?= $p ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="form-foot">
            <small class="muted">Dán link thì KA tự đọc nội dung (Google Docs/Slides/Sheets cần bật chia sẻ "Bất kỳ ai có đường liên kết"). KA chọn mẫu gần nhất từ các dự án đã làm, chia giai đoạn – việc – hạn – KPI, giao trưởng phòng việc điều phối và chia đều việc thực hiện cho người ít việc nhất. Sửa được trước khi gửi CEO duyệt; CEO duyệt xong mới tạo dự án và giao việc.</small>
            <button class="btn-gold"><?= icon('sparkles', 'ico sm') ?> Lập kế hoạch & phân công</button>
        </div>
    </form>
<script>
document.querySelectorAll('[data-cl-fill]').forEach(function (b) {
    b.addEventListener('click', function () {
        var t = document.querySelector('[data-cl-text]');
        if (t) { t.value = b.getAttribute('data-cl-fill'); t.focus(); }
    });
});
</script>

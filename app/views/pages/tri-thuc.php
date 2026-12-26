<?php /** @var array $info @var array $user */ ?>
<div class="dash">
    <?= hero_deco('book', 'Kho tri thức', 'Quy trình · Tài liệu đào tạo · Chính sách · Kiến thức sản phẩm', hero_buttons($info)) ?>
    <form class="panel kb-search" method="get" action="<?= e(url('ql')) ?>"><?= icon('search') ?><input type="hidden" name="p" value="ql"><input type="hidden" name="e" value="docs"><input type="search" name="q" placeholder="Tìm tài liệu, quy trình, kiến thức sản phẩm..."><button class="btn-ghost" type="submit">Tìm</button><button class="btn-gold" type="button" data-ai-ask="Tìm tài liệu quy trình chốt đơn đại lý"><?= icon('sparkles', 'ico sm') ?>Hỏi KA AI</button></form>
    <?php $flash = flash('rec'); require APP_PATH . '/views/records/_flash.php'; ?>
    <?php if (Perm::isManager()): ?>
        <form class="panel kb-import" method="post" action="<?= e(url('tri-thuc-nhap')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <div><b><?= icon('upload', 'ico sm') ?> Nhập bộ tri thức cho KA AI</b><br><small class="muted">Tải gói .zip (nhiều tệp .md) hoặc từng tệp .md / .txt. Mỗi tệp thành 1 tài liệu; manifest.json (nếu có) quyết định quyền xem. Nhập lại cùng gói thì cập nhật, không tạo trùng.</small></div>
            <input type="file" aria-label="Chọn tệp gói dự án" name="goi[]" accept=".zip,.md,.txt,.json" multiple required>
            <button class="btn-gold" type="submit"><?= icon('upload', 'ico sm') ?>Nhập vào Kho tri thức</button>
        </form>
    <?php endif; ?>
    <?= kpi_row($info['stats'], ['book', 'file', 'idcard', 'eye']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <?php $cats = $info['cats'] ?? null; ?>
            <div class="row c4">
                <?php foreach ([['star', 'Chính sách'], ['package', 'Sản phẩm'], ['settings', 'Quy trình (SOP)'], ['idcard', 'Đào tạo']] as [$ic, $n]): ?>
                    <a class="tile" href="<?= e(url('ql', ['e' => 'docs', 'category' => $n])) ?>" style="height:118px"><?= icon($ic) ?><span><?= e($n) ?><br><small class="muted"><?= $cats !== null ? num($cats[$n] ?? 0) . ' tài liệu' : 'Xem tài liệu' ?></small></span></a>
                <?php endforeach; ?>
            </div>
            <?= table_panel($info['table'], 'file') ?>
            <?php if (isset($info['training'])): ?><?= table_panel($info['training'], 'idcard') ?><?php endif; ?>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Tri thức', 'Em tìm tài liệu, tóm tắt quy trình và soạn tài liệu đào tạo mới.', [
                ['search', 'Quy trình chốt đơn đại lý'], ['file', 'Tóm tắt văn hoá KING ALAN'], ['idcard', 'Soạn bài đào tạo sản phẩm mới'],
            ]) ?>
        </div>
    </div>
</div>

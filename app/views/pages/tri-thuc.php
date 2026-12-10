<?php /** @var array $info @var array $user */ ?>
<div class="dash">
    <?= hero_deco('book', 'Kho tri thức', 'Quy trình · Tài liệu đào tạo · Chính sách · Kiến thức sản phẩm', hero_buttons($info)) ?>
    <section class="panel kb-search"><?= icon('search') ?><input type="search" placeholder="Tìm tài liệu, quy trình, kiến thức sản phẩm..." data-demo-input><button class="btn-gold" type="button" data-ai-ask="Tìm tài liệu quy trình chốt đơn đại lý"><?= icon('sparkles', 'ico sm') ?>Hỏi KA AI</button></section>
    <?= kpi_row($info['stats'], ['book', 'file', 'idcard', 'eye']) ?>
    <div class="dash-grid">
        <div class="dash-col">
            <div class="row c4">
                <?php foreach ([['star', 'Văn hoá & nội quy', '24 tài liệu'], ['package', 'Sản phẩm', '86 tài liệu'], ['settings', 'Quy trình (SOP)', '48 tài liệu'], ['idcard', 'Đào tạo', '12 khoá']] as [$ic, $n, $c]): ?>
                    <button type="button" class="tile" data-demo="<?= e($n) ?>" style="height:118px"><?= icon($ic) ?><span><?= e($n) ?><br><small class="muted"><?= e($c) ?></small></span></button>
                <?php endforeach; ?>
            </div>
            <?= table_panel($info['table'], 'file') ?>
            <section class="panel">
                <?= ph('idcard', 'Khoá đào tạo nổi bật', data_tag(false)) ?>
                <div class="hbars">
                    <?php foreach ([['Ứng dụng KA AI trong công việc', 64], ['Kiến thức sản phẩm Q.P Cosmétique', 92], ['Kỹ năng livestream bán hàng', 78], ['Quy trình chốt đơn đại lý', 85]] as [$n, $v]): ?>
                        <div style="grid-template-columns:minmax(0,1fr) 160px 44px"><span><?= e($n) ?></span><?= bar($v) ?><b><?= $v ?>%</b></div>
                    <?php endforeach; ?>
                </div>
            </section>
        </div>
        <div class="dash-side">
            <?= ai_side('Trợ lý Tri thức', 'Em tìm tài liệu, tóm tắt quy trình và soạn tài liệu đào tạo mới.', [
                ['search', 'Quy trình chốt đơn đại lý'], ['file', 'Tóm tắt văn hoá KING ALAN'], ['idcard', 'Soạn bài đào tạo sản phẩm mới'],
            ]) ?>
        </div>
    </div>
</div>

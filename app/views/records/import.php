<?php
/** Nhập hàng loạt. @var array $def @var ?array $res @var string $step @var list<list<string>> $rows @var ?string $flash */
$fields = Import::fields($def);
$back = url('ql', ['e' => $def['key']]);
?>
<div class="dash">
    <?= hero_deco($def['icon'], 'Nhập ' . $def['title'] . ' từ Excel', 'Dán bảng từ Excel / Google Sheets hoặc tải tệp CSV. CRM tự khớp cột theo tên trường, xem trước kết quả rồi mới lưu.',
        '<div class="hero-btns"><a class="btn-ghost" href="' . e($back) . '">' . icon('arrow-left', 'ico sm') . 'Về danh sách</a><a class="btn-ghost" href="' . e(url('ql-nhap-mau', ['e' => $def['key']])) . '">' . icon('download', 'ico sm') . 'Tải tệp mẫu</a></div>') ?>
    <?php require __DIR__ . '/_flash.php'; ?>

    <?php if ($step === 'chon'): ?>
        <section class="panel">
            <?= ph('upload', 'Bước 1 · Chọn dữ liệu') ?>
            <form method="post" action="<?= e(url('ql-nhap', ['e' => $def['key']])) ?>" enctype="multipart/form-data" class="imp-form">
                <?= csrf_field() ?><input type="hidden" name="buoc" value="xem">
                <label>Dán bảng (gồm dòng tiêu đề) — chọn vùng trong Excel, Ctrl+C rồi Ctrl+V vào đây
                    <textarea name="dan" rows="9" placeholder="<?= e(implode("\t", array_slice(array_column($fields, 'label'), 0, 5))) ?>"></textarea></label>
                <label>Hoặc tải tệp CSV (Excel: Tệp › Lưu thành › CSV UTF-8), tối đa <?= Import::MAX ?> dòng <input type="file" name="tep" accept=".csv,.txt,text/csv"></label>
                <button class="btn-gold" type="submit"><?= icon('search', 'ico xs') ?> Xem trước</button>
            </form>
            <p class="muted" style="font-size:12.5px">Tên cột khớp với tên trường: <?= e(implode(', ', array_map(static fn ($f) => $f['label'] . (!empty($f['required']) ? ' *' : ''), $fields))) ?>.
                Cột liên kết (khách hàng, phòng ban, kho…) và người phụ trách ghi đúng tên đang có trong CRM. Ngày ghi dd/mm/yyyy. Dấu * là bắt buộc.</p>
        </section>
    <?php elseif ($res): ?>
        <section class="panel">
            <?= ph('check', $step === 'xem' ? 'Bước 2 · Xem trước (chưa lưu)' : 'Kết quả nhập', '<span class="pill ' . ($res['errors'] ? 'gold' : 'green') . '">' . $res['ok'] . '/' . $res['total'] . ' dòng ' . ($step === 'xem' ? 'hợp lệ' : 'đã lưu') . '</span>') ?>
            <?php if (!$res['map']): ?>
                <p class="bad">Không khớp được cột nào. Dòng đầu phải là tên trường (tải tệp mẫu để xem).</p>
            <?php else: ?>
                <p class="muted" style="font-size:13px">Cột đã khớp: <?= e(implode(' · ', array_map(static fn ($i, $k) => ($rows[0][$i] ?? '') . ' → ' . $fields[$k]['label'], array_keys($res['map']), $res['map']))) ?>.
                    <?php $skip = array_diff(array_keys($rows[0] ?? []), array_keys($res['map'])); if ($skip): ?>Bỏ qua: <?= e(implode(', ', array_map(static fn ($i) => $rows[0][$i], $skip))) ?>.<?php endif; ?></p>
                <?php if ($step === 'xem'): ?>
                    <div class="tbl-wrap"><table class="tbl rec-tbl"><thead><tr><?php foreach ($res['map'] as $i => $k): ?><th><?= e($fields[$k]['label']) ?></th><?php endforeach; ?></tr></thead>
                        <tbody><?php foreach (array_slice($rows, 1, 5) as $r): ?><tr><?php foreach ($res['map'] as $i => $k): ?><td><?= e(mb_strimwidth((string) ($r[$i] ?? ''), 0, 40, '…')) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
                    <p class="muted" style="font-size:12px">5 dòng đầu. Tổng <?= $res['total'] ?> dòng.</p>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($res['errors']): ?>
                <h4 class="c360-h">Dòng lỗi (sẽ bỏ qua)</h4>
                <ul class="list imp-err"><?php foreach (array_slice($res['errors'], 0, 50) as $er): ?><li><?= icon('x') ?><span class="t">Dòng <?= $er['line'] ?>: <?= e($er['msg']) ?></span></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <div class="c360-btns" style="margin-top:12px">
                <?php if ($step === 'xem' && $res['ok'] > 0): ?>
                    <form method="post" action="<?= e(url('ql-nhap', ['e' => $def['key']])) ?>"><?= csrf_field() ?><input type="hidden" name="buoc" value="luu">
                        <button class="btn-gold" type="submit"><?= icon('check', 'ico xs') ?> Lưu <?= $res['ok'] ?> dòng hợp lệ</button></form>
                <?php endif; ?>
                <a class="btn-ghost" href="<?= e(url('ql-nhap', ['e' => $def['key']])) ?>"><?= icon('upload', 'ico xs') ?> Nhập dữ liệu khác</a>
                <?php if ($step === 'xong'): ?><a class="btn-ghost" href="<?= e($back) ?>"><?= icon('layers', 'ico xs') ?> Xem danh sách</a><?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

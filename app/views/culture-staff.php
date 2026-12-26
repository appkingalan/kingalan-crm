<?php
/**
 * Điền hồ sơ nhân viên: dán cả danh sách hoặc điền từng ô, lưu một lần.
 * @var ?string $flash @var ?string $error @var array $staff @var ?array $paste
 */
$fd = Records::def('employees')['fields'];
$miss = static fn (array $e): bool => !$e['birthday'] || !$e['start_date'] || !$e['gender'] || !$e['phone'];
$lack = count(array_filter($staff ?? [], $miss));
?>
<link rel="stylesheet" href="<?= e(asset('css/culture.css')) ?>">
<div class="dash cul">
    <header class="cul-top"><div><h1>Điền hồ sơ nhân viên</h1><p class="muted">Có ngày sinh và ngày vào làm thì CRM tự nhắc sinh nhật, kỷ niệm và mở chỗ gửi lời chúc.</p></div><a class="btn-ghost sm" href="<?= e(url('van-hoa')) ?>"><?= icon('arrow-left', 'ico sm') ?> Văn hóa công ty</a></header>
    <?php require APP_PATH . '/views/records/_flash.php'; ?>
    <?php if ($error): ?><div class="alert bad"><?= e($error) ?></div></div><?php return; endif; ?>

    <?php if ($paste): ?>
    <section class="panel" id="xem-truoc">
        <?= ph('eye', 'Xem trước, chưa lưu', '<span class="pill gold">' . num(count($paste['changes'])) . ' thay đổi · ' . num(count($paste['rows'])) . ' người</span>') ?>
        <?php if ($paste['errors']): ?><div class="alert warn"><b>Các dòng này sẽ không được lưu:</b><br><?= implode('<br>', array_map('e', array_slice($paste['errors'], 0, 30))) ?></div><?php endif; ?>
        <?php if ($paste['changes']): ?><div class="tbl-wrap"><table class="tbl"><thead><tr><th>Nhân viên</th><th>Thông tin</th><th>Đang có</th><th>Sẽ thành</th></tr></thead><tbody>
            <?php foreach ($paste['changes'] as $c): ?><tr><td><?= e($c['name']) ?></td><td><?= e($c['label']) ?></td><td class="muted"><?= e($c['old'] !== '' ? $c['old'] : 'Trống') ?></td><td><b class="gold"><?= e($c['new']) ?></b></td></tr><?php endforeach; ?>
        </tbody></table></div><?php elseif (!$paste['errors']): ?><p class="muted">Danh sách giống hệt dữ liệu đang có.</p><?php endif; ?>
        <form method="post" action="<?= e(url('van-hoa-luu')) ?>" class="cul-acts"><?= csrf_field() ?><?php if ($paste['changes']): ?><button class="btn-gold" name="paste" value="1"><?= icon('check', 'ico sm') ?> Lưu vào hồ sơ</button><?php endif; ?><button class="btn-ghost" name="paste" value="0">Bỏ, dán lại</button></form>
    </section>
    <?php endif; ?>

    <section class="panel">
        <?= ph('upload', 'Dán cả danh sách') ?>
        <form method="post" action="<?= e(url('van-hoa-dan')) ?>" class="cul-form"><?= csrf_field() ?>
            <p class="muted">Chép bảng từ Excel / Google Sheets (có dòng tiêu đề: Mã nhân viên, Họ tên, Ngày sinh, Giới tính, Ngày vào làm, Điện thoại, Email, Quê quán, Sở thích, Size áo; thiếu cột nào cũng được), hoặc mỗi dòng một người như tin nhắn Zalo: <b>Họ tên - ngày sinh - số điện thoại</b>.</p>
            <textarea name="text" rows="6" required placeholder="Nguyễn Văn A - 12/05/1998 - 0901234567" aria-label="Danh sách nhân viên"></textarea>
            <button class="btn-gold sm"><?= icon('eye', 'ico sm') ?> Xem trước</button>
        </form>
    </section>

    <section class="panel">
        <?= ph('idcard', 'Điền từng người', $lack ? '<span class="pill gold">' . num($lack) . '/' . num(count($staff)) . ' người còn thiếu</span>' : '<span class="pill green">Đã đủ</span>', 'ô trống giữ nguyên dữ liệu cũ') ?>
        <form method="post" action="<?= e(url('van-hoa-luu')) ?>"><?= csrf_field() ?>
            <div class="tbl-wrap"><table class="tbl cul-tbl"><thead><tr><th>Nhân viên</th><th>Ngày sinh</th><th>Giới tính</th><th>Ngày vào làm</th><th>Điện thoại</th><th>Sở thích</th><th>Size áo</th></tr></thead><tbody>
            <?php foreach ($staff as $s): $n = 'hs[' . (int) $s['id'] . ']'; ?>
                <tr><td data-l="Nhân viên"><a href="<?= e(url('ql', ['e' => 'employees', 'id' => $s['id']])) ?>"><b><?= e($s['name']) ?></b></a><small class="muted"><?= e(trim($s['code'] . ' · ' . $s['position'], ' ·')) ?></small></td>
                    <?php foreach (['birthday', 'gender', 'start_date', 'phone', 'hobby', 'shirt_size'] as $k): $v = (string) ($s[$k] ?? ''); $lb = $fd[$k]['label']; ?>
                        <td data-l="<?= e($lb) ?>"><?php if (!empty($fd[$k]['options'])): ?><select name="<?= e($n . '[' . $k . ']') ?>" aria-label="<?= e($lb . ' của ' . $s['name']) ?>"><option value=""></option><?php foreach ($fd[$k]['options'] as $o): ?><option<?= $o === $v ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select>
                            <?php else: ?><input class="<?= $v === '' && $k !== 'hobby' ? 'lack' : '' ?>" type="<?= $fd[$k]['type'] === 'date' ? 'date' : 'text' ?>" name="<?= e($n . '[' . $k . ']') ?>" value="<?= e($v) ?>" aria-label="<?= e($lb . ' của ' . $s['name']) ?>"><?php endif; ?></td>
                    <?php endforeach; ?></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <div class="cul-acts"><button class="btn-gold"><?= icon('check', 'ico sm') ?> Lưu tất cả</button><a class="btn-ghost" href="<?= e(url('ql', ['e' => 'employees', 'new' => 1])) ?>"><?= icon('user-plus', 'ico sm') ?> Thêm nhân viên mới</a></div>
        </form>
    </section>
</div>

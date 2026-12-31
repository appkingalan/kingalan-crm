<?php
/** @var array $def @var ?array $row @var array $values @var array $prefill @var ?string $flash @var string $back */
$old = $_SESSION['_old_input'] ?? null;
unset($_SESSION['_old_input']);
if (is_array($old) && ($old['e'] ?? '') === $def['key']) {
    foreach (array_intersect_key($old, $def['fields']) as $on => $ov) {
        // Dữ liệu vừa gõ còn ở dạng biểu mẫu: dòng sản phẩm là mảng, tiền là "500.000" => đổi về dạng như trong CSDL,
        // kẻo sau khi báo lỗi / cảnh báo bảng hàng bị trống và 500.000 hiện thành 500.
        $of = $def['fields'][$on];
        $values[$on] = match (true) {
            $of['type'] === 'lines' => Records::parse($of, $ov),
            is_array($ov) => null,
            in_array($of['type'], ['money', 'number', 'percent'], true) => Records::parse($of, $ov) ?? $ov,
            $of['type'] === 'datetime' => strtotime((string) $ov) ? $ov : null,
            default => $ov,
        };
    }
}
$values = array_merge($values, $prefill);
$canEdit = !$row || Perm::canEdit($def, $row);
$canDelete = $row && Perm::canDelete($def, $row);
$dis = $canEdit ? '' : ' disabled';
$title = $row ? (string) ($row[$def['label']] ?? ('#' . $row['id'])) : 'Thêm ' . $def['one'];
$products = null;
?>
<div class="dash">
    <?= hero_deco($def['icon'], $title, $def['title'] . ($row ? ' · ' . (isset($def['labels']['created_by']) ? mb_strtolower($def['labels']['created_by']) . ': ' : 'tạo bởi ') . (Users::names()[$row['created_by']] ?? $row['created_by'] ?? '—') . ' lúc ' . date('d/m/Y H:i', strtotime($row['created_at'])) : ''),
        '<div class="hero-btns"><a class="btn-ghost" href="' . e($back) . '">' . icon('arrow-left', 'ico sm') . 'Quay lại</a>'
        . ($row ? '<a class="btn-ghost" href="' . e(url('ql', ['e' => $def['key'], 'new' => 1, 'back' => $back])) . '">' . icon('plus', 'ico sm') . 'Thêm mới</a>' : '') . '</div>') ?>
    <?php require __DIR__ . '/_flash.php'; ?>
    <?php if ($row && !empty($def['overdue']) && Records::isOverdue($def, $row)): // mở 1 mục trễ hạn: báo rõ trễ bao lâu, ai phụ trách
        $odC = $def['overdue']['col']; $odDays = (int) floor((strtotime('today') - strtotime(date('Y-m-d', strtotime((string) $row[$odC])))) / 86400);
        $odWho = (string) ($row[$def['overdue']['who']] ?? ''); ?>
        <div class="cust-alert rec-late-banner"><?= icon('clock', 'ico xs') ?> <b><?= e(ucfirst($def['overdue']['what'])) ?> đã quá hạn<?= $odDays > 0 ? ' ' . num($odDays) . ' ngày' : '' ?></b> · <?= e(Records::colLabel($def, $odC)) ?> <?= e(date(($def['fields'][$odC]['type'] ?? '') === 'datetime' ? 'H:i d/m/Y' : 'd/m/Y', strtotime((string) $row[$odC]))) ?><?= $odWho !== '' ? ' · ' . e(Records::colLabel($def, $def['overdue']['who'])) . ': ' . e(Users::names()[$odWho] ?? $odWho) : '' ?>. Làm xong thì chuyển <?= e(implode(' / ', $def['overdue']['done'])) ?>, không kịp thì dời hạn.
            <?php if ($canEdit && !($def['key'] === 'tasks' && ($row['assignee'] ?? '') === (Perm::me()['username'] ?? '') && ($row['created_by'] ?? '') !== (Perm::me()['username'] ?? '') && !Perm::isManager())): ?>
                <span class="late-move"><?php foreach ([1 => 'Mai', 3 => '+3 ngày', 7 => '+7 ngày'] as $dd => $dl): ?><form method="post" action="<?= e(url('ql-doi-han-nhanh')) ?>"><?= csrf_field() ?><input type="hidden" name="e" value="<?= e($def['key']) ?>"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><input type="hidden" name="days" value="<?= $dd ?>"><input type="hidden" name="back" value="<?= e(url('ql', ['e' => $def['key'], 'id' => $row['id'], 'back' => $back])) ?>"><button class="btn-ghost sm" type="submit" title="Dời hạn tới <?= e(date('d/m', strtotime('+' . $dd . ' day'))) ?>">Dời: <?= e($dl) ?></button></form><?php endforeach; ?></span>
            <?php endif; ?></div>
    <?php endif; ?>

    <div class="rec-detail<?= $row ? '' : ' single' ?>">
        <form class="panel form rec-form" method="post" action="<?= e(url('ql-save')) ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="e" value="<?= e($def['key']) ?>">
            <input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
            <input type="hidden" name="back" value="<?= e($back) ?>">
            <input type="hidden" name="_ver" value="<?= $row ? Records::version($def['key'], (int) $row['id']) : 0 ?>">
            <?php if ($def['key'] === 'approvals' && $row): ?>
                <div class="rec-approve">
                    <?= cell_html((Records::tone((string) $row['status']) ?? 'info') . '|' . ($row['status'] ?: 'Chờ duyệt')) ?>
                    <?php if ($row['decision_note']): ?><span class="muted">Ý kiến: <?= e($row['decision_note']) ?></span><?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="form-grid">
                <?php foreach ($def['fields'] as $name => $f):
                    if (!empty($f['private']) && !Perm::seesPrivate($def)) { continue; }
                    $v = $values[$name] ?? null;
                    $ro = !empty($f['readonly']) || !empty($f['auto']) || (!empty($f['private']) && !Perm::isManager()) || ($row && Records::revHidden($def, $name, $row));
                    if ($ro && !$row) { continue; }
                    $wide = in_array($f['type'], ['textarea', 'lines'], true) || ($f['wide'] ?? false);
                    $req = !empty($f['required']) ? ' required' : '';
                ?>
                    <label class="<?= $wide ? 'span-2' : '' ?>">
                        <span><?= e($f['label']) ?><?= $req ? ' <b class="req">*</b>' : '' ?></span>
                        <?php if ($ro): ?>
                            <div class="rec-ro"><?= Records::display($def, $name, $row) ?></div>
                        <?php elseif ($f['type'] === 'textarea'): ?>
                            <textarea name="<?= e($name) ?>" rows="<?= (int) ($f['rows'] ?? 4) ?>"<?= $req . $dis ?>><?= e($v) ?></textarea>
                        <?php elseif ($f['type'] === 'select'): ?>
                            <select name="<?= e($name) ?>"<?= $req . $dis ?>>
                                <?php if (!$req): ?><option value="">—</option><?php endif; ?>
                                <?php foreach ($f['options'] as $o): ?><option <?= (string) $v === $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?>
                                <?php if ((string) $v !== '' && !in_array((string) $v, $f['options'], true)): ?><option selected><?= e((string) $v) ?></option><?php endif; ?>
                            </select>
                        <?php elseif ($f['type'] === 'user'): ?>
                            <select name="<?= e($name) ?>"<?= $req . $dis ?>>
                                <option value="">— Chọn người —</option>
                                <?php $actU = Users::all(true); foreach ($actU as $u): ?><option value="<?= e($u['username']) ?>" <?= (string) $v === $u['username'] ? 'selected' : '' ?>><?= e($u['name']) ?> · <?= e($u['role']) ?></option><?php endforeach; ?>
                                <?php if ((string) $v !== '' && !in_array((string) $v, array_column($actU, 'username'), true)): // người cũ đã khoá: giữ nguyên, không tự xoá khi lưu ?><option value="<?= e((string) $v) ?>" selected><?= e(Users::names()[(string) $v] ?? (string) $v) ?> (tài khoản đã khoá)</option><?php endif; ?>
                            </select>
                        <?php elseif ($f['type'] === 'ref'): $opts = Records::options($f['ref']);
                            if ((int) $v > 0 && !isset($opts[(int) $v])) { $opts = [(int) $v => Records::refLabel($f['ref'], (int) $v)] + $opts; } // mục nằm ngoài danh sách tải sẵn: vẫn giữ, không tự xoá khi lưu ?>
                            <span class="rec-ref">
                                <select name="<?= e($name) ?>"<?= $req . $dis ?>>
                                    <option value="">— Chọn —</option>
                                    <?php foreach ($opts as $oid => $ol): ?><option value="<?= (int) $oid ?>" <?= (int) $v === $oid ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?>
                                </select>
                                <?php if ($canEdit): ?><a class="icon-btn" title="Thêm mới" href="<?= e(url('ql', ['e' => $f['ref'], 'new' => 1, 'back' => $_SERVER['REQUEST_URI'] ?? ''])) ?>"><?= icon('plus', 'ico sm') ?></a><?php endif; ?>
                            </span>
                        <?php elseif ($f['type'] === 'lines' && !Perm::grants(Perm::of($def))): // chỉ xem: không kèm giá ?>
                            <div class="rec-ro"><?php foreach (is_string($v) ? (json_decode($v, true) ?: []) : [] as $it): ?><div><?= e(Records::refLabel('products', (int) ($it['product_id'] ?? 0))) ?> × <?= e(num((float) ($it['qty'] ?? 0))) ?></div><?php endforeach; ?></div>
                        <?php elseif ($f['type'] === 'lines'):
                            $products ??= Records::rows('products', ['limit' => 1000, 'order' => 'name']);
                            $items = is_string($v) ? (json_decode($v, true) ?: []) : [];
                            $missP = array_diff(array_filter(array_map('intval', array_column($items, 'product_id'))), array_map('intval', array_column($products, 'id')));
                            if ($missP) { // sản phẩm của đơn nằm ngoài 1000 dòng tải sẵn => tải thêm, kẻo lưu lại bị mất dòng hàng
                                $products = array_merge($products, Records::rows('products', ['limit' => 1000, 'where' => 't.id IN (' . implode(',', $missP) . ')']));
                            }
                        ?>
                            <?php $histRef = ['orders' => 'customer_id', 'purchase_orders' => 'supplier_id'][$def['key']] ?? null; ?>
                            <div class="lines" data-lines<?= $histRef ? ' data-hist="' . e(url('gia-cu', ['loai' => $def['key'] === 'orders' ? 'kh' : 'ncc'])) . '" data-hist-ref="' . e($histRef) . '"' : '' ?><?php if ($def['key'] === 'orders') { try { $xs = CrossSell::map(); } catch (Throwable) { $xs = []; } if ($xs) { echo ' data-cross="' . e(json_encode((object) $xs)) . '"'; } } ?>>
                                <table class="tbl">
                                    <thead><tr><th>Sản phẩm</th><th class="num">SL</th><th class="num">Đơn giá</th><th class="num">Thành tiền</th><th></th></tr></thead>
                                    <tbody>
                                        <?php foreach (array_merge($items, [['product_id' => 0, 'qty' => 1, 'price' => 0]]) as $i => $it): ?>
                                            <tr data-line<?= $i === count($items) && $items ? ' data-blank' : '' ?>>
                                                <td><select name="items[product_id][]"<?= $dis ?>><option value="">— Chọn sản phẩm —</option>
                                                    <?php foreach ($products as $p): ?><option value="<?= (int) $p['id'] ?>" data-price="<?= $def['key'] === 'purchase_orders' ? (Perm::isManager() ? (int) $p['cost'] : 0) : (int) ($p['wholesale_price'] ?: $p['price']) ?>" data-retail="<?= (int) $p['price'] ?>" data-whole="<?= (int) $p['wholesale_price'] ?>" data-stock="<?= (float) $p['stock'] ?>" <?= (int) $it['product_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['sku'] . ' · ' . $p['name']) ?> (tồn <?= num((float) $p['stock']) ?>)</option><?php endforeach; ?>
                                                </select></td>
                                                <td><input name="items[qty][]" inputmode="decimal" value="<?= e(num((float) $it['qty'], fmod((float) $it['qty'], 1) ? 2 : 0)) ?>"<?= $dis ?>></td>
                                                <td><input name="items[price][]" inputmode="numeric" value="<?= e(num((float) $it['price'])) ?>"<?= $dis ?>></td>
                                                <td class="num" data-line-total></td>
                                                <td><button type="button" class="icon-btn" data-line-del title="Xoá dòng"<?= $dis ?>><?= icon('x', 'ico sm') ?></button></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                    <tfoot><tr><td colspan="3"><?php if ($canEdit): ?><button type="button" class="btn-ghost sm" data-line-add><?= icon('plus', 'ico sm') ?> Thêm dòng</button><?php endif; ?>
                                        <?php if (!$products): ?><span class="muted">Chưa có sản phẩm. <a class="gold" href="<?= e(url('ql', ['e' => 'products', 'new' => 1])) ?>">Thêm sản phẩm</a></span><?php endif; ?></td>
                                        <td class="num"><b data-lines-sum></b></td><td></td></tr></tfoot>
                                </table>
                            </div>
                        <?php elseif ($f['type'] === 'file'): ?>
                            <?php if ($row && !empty($row[$name]) && Perm::canFile($def)): ?>
                                <span class="rec-file"><a class="gold" href="<?= e(url('tep', ['e' => $def['key'], 'id' => $row['id'], 'f' => $name])) ?>"><?= icon('download', 'ico sm') ?> <?= e(preg_replace('/^[0-9a-f]{10}_/', '', basename((string) $row[$name]))) ?></a>
                                <?php if ($canEdit): ?><label class="rec-check"><input type="checkbox" name="<?= e($name) ?>__remove" value="1"> Gỡ tệp</label><?php endif; ?></span>
                            <?php endif; ?>
                            <?php if (!empty($f['image']) && $row && Records::fileOk($row[$name] ?? null)): ?><img class="rec-photo" alt="" src="<?= e(url('tep', ['e' => $def['key'], 'id' => $row['id'], 'f' => $name, 'xem' => 1, 'v' => substr(md5((string) $row[$name]), 0, 6)])) ?>"><?php endif; ?>
                            <?php if ($canEdit): ?><input type="file" name="<?= e($name) ?>"<?= !empty($f['image']) ? ' accept="image/*"' : '' ?>><?php endif; ?>
                        <?php else:
                            $type = match ($f['type']) { 'date' => 'date', 'datetime' => 'datetime-local', 'email' => 'email', 'phone' => 'tel', default => 'text' };
                            $val = match ($f['type']) {
                                'datetime' => $v ? date('Y-m-d\TH:i', strtotime((string) $v)) : '',
                                'money' => $v !== null && $v !== '' && is_numeric($v) ? num((float) $v) : $v,
                                'number', 'percent' => $v !== null && $v !== '' && is_numeric($v) ? num((float) $v, fmod((float) $v, 1) ? 2 : 0) : $v,
                                default => $v,
                            };
                            $mode = in_array($f['type'], ['money', 'number', 'percent'], true) ? ' inputmode="decimal" data-num' : '';
                        ?>
                            <input type="<?= $type ?>" name="<?= e($name) ?>" value="<?= e($val) ?>"<?= $mode . $req . $dis ?><?= $f['type'] === 'money' ? ' placeholder="VD: 1.500.000 hoặc 1,5tr"' : '' ?><?= !empty($f['suggest']) ? ' list="dl-' . e($name) . '" autocomplete="off"' : '' ?>>
                            <?php if (!empty($f['suggest'])): ?><datalist id="dl-<?= e($name) ?>"><?php foreach ($f['suggest'] === 'db' ? Records::used($def, $name) : $f['suggest'] as $sg): ?><option value="<?= e((string) $sg) ?>"><?php endforeach; ?></datalist><?php endif; ?>
                            <?php if ($f['type'] === 'phone' && $v): ?><?= phone_links((string) $v, false) ?><?php endif; ?>
                            <?php if (($f['pick'] ?? '') === 'people' && !$dis): $pk = array_merge(['Toàn công ty'], array_values(Records::options('departments')), array_column(Users::all(true), 'name')); ?>
                                <span class="pick-chips" data-pick-for="<?= e($name) ?>"><?php foreach (array_slice(array_values(array_unique(array_filter($pk))), 0, 40) as $pv): ?><button type="button" class="chip" data-pick="<?= e((string) $pv) ?>">+ <?= e((string) $pv) ?></button><?php endforeach; ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if (!empty($f['hint'])): ?><small class="muted"><?= e($f['hint']) ?></small><?php endif; ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php if ($canEdit): ?>
                <div class="form-foot">
                    <?php if (!$row): ?><button type="submit" name="after" value="new" class="btn-ghost">Lưu &amp; thêm tiếp</button><?php endif; ?>
                    <button type="submit" name="after" value="back" class="btn-ghost">Lưu &amp; quay lại</button>
                    <?php $canSubmit = $def['key'] === 'contents' && in_array($row['stage'] ?? 'Ý tưởng', ['Ý tưởng', 'Viết kịch bản', 'Quay / thiết kế', 'Dựng / hoàn thiện', ''], true); ?>
                    <button type="submit" class="<?= $canSubmit ? 'btn-ghost' : 'btn-gold' ?>"><?= icon('check', 'ico sm') ?> Lưu</button>
                    <?php if ($canSubmit): ?><button type="submit" name="after" value="gui" class="btn-gold"><?= icon('send', 'ico sm') ?> Gửi duyệt</button><?php endif; ?>
                </div>
            <?php else: ?>
                <p class="muted" style="margin-top:14px"><?= icon('lock', 'ico xs') ?> Bạn chỉ xem được mục này (sửa: người tạo, người được giao hoặc quản lý).</p>
            <?php endif; ?>
        </form>

        <?php if ($row): ?>
            <aside class="rec-side">
                <?php if ($def['key'] === 'docs' && preg_match('#^https?://#i', trim((string) $row['link']))): ?>
                    <section class="panel">
                        <?= ph('book', 'Mở tài liệu') ?>
                        <p class="muted" style="margin-top:0">Trang mở ở tab mới, CRM vẫn giữ nguyên ở tab này.</p>
                        <a class="btn-gold" href="<?= e(trim((string) $row['link'])) ?>" target="_blank" rel="noopener noreferrer"><?= icon('arrow-right', 'ico sm') ?> Mở link</a>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'prompts' && !empty($row['content'])): ?>
                    <section class="panel">
                        <?= ph('sparkles', 'Dùng prompt này') ?>
                        <p class="muted" style="margin-top:0">Gửi nguyên nội dung prompt cho KA AI. Nếu prompt có chỗ trống dạng [..], anh sửa trong khung chat trước khi gửi lại.</p>
                        <button type="button" class="btn-gold" data-ai-ask="<?= e($row['content']) ?>"><?= icon('send', 'ico sm') ?> Gửi cho KA AI</button>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'approvals' && approval_can($row, Perm::me())): ?>
                    <form class="panel form" method="post" action="<?= e(url('ql-duyet')) ?>">
                        <?= ph('shield', 'Duyệt đề xuất') ?>
                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                        <label><span>Ý kiến (không bắt buộc)</span><textarea name="note" rows="2"><?= e($row['decision_note']) ?></textarea></label>
                        <div class="form-foot">
                            <button class="btn-ghost" name="decision" value="Từ chối"><?= icon('x', 'ico sm') ?> Từ chối</button>
                            <button class="btn-gold" name="decision" value="Đã duyệt"><?= icon('check', 'ico sm') ?> Duyệt</button>
                        </div>
                    </form>
                <?php endif; ?>
                <?php if ($def['key'] === 'stock_moves' && Perm::grants('stock_moves') && $row['kind'] !== 'Điều chỉnh'): $pk = $row['kind'] === 'Nhập' ? 'nhập kho' : 'xuất kho'; ?>
                    <section class="panel">
                        <?= ph('file', 'In phiếu ' . $pk) ?>
                        <p class="muted" style="margin-top:0">Phiếu <?= $pk ?> theo mẫu <?= $row['kind'] === 'Nhập' ? '01' : '02' ?>-VT (Thông tư 133), gồm mọi dòng cùng số phiếu <?= e((string) $row['code']) ?>, có chỗ ký thủ kho.</p>
                        <a class="btn-ghost sm" href="<?= e(url('in-phieu-kho', ['id' => $row['id']])) ?>" target="_blank" rel="noopener"><?= icon('file', 'ico xs') ?> In phiếu <?= $pk ?></a>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'transactions' && Perm::grants('transactions')): ?>
                    <section class="panel">
                        <?= ph('file', 'In phiếu ' . mb_strtolower((string) $row['kind'])) ?>
                        <p class="muted" style="margin-top:0">Phiếu <?= e(mb_strtolower((string) $row['kind'])) ?> theo mẫu <?= $row['kind'] === 'Thu' ? '01' : '02' ?>-TT (Thông tư 133), có số tiền bằng chữ và chỗ ký, khổ A5.</p>
                        <a class="btn-ghost sm" href="<?= e(url('in-phieu', ['id' => $row['id']])) ?>" target="_blank" rel="noopener"><?= icon('file', 'ico xs') ?> In phiếu <?= e(mb_strtolower((string) $row['kind'])) ?></a>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'approvals' && Finance::isPayment($row)): ?>
                    <section class="panel">
                        <?= ph('wallet', 'Phân cấp duyệt chi') ?>
                        <p class="muted" style="margin-top:0">Hạn mức CFO tự duyệt: <b><?= Finance::limit() > 0 ? e(vnd(Finance::limit())) . ' / khoản' : 'chưa đặt (mọi khoản lên CEO)' ?></b>.
                            <?= (int) $row['amount'] > Finance::limit() ? 'Khoản này cần <b>CEO</b> duyệt.' : 'Khoản này trong hạn mức của <b>CFO</b>.' ?></p>
                        <?php if ($row['status'] === 'Đã duyệt' && Perm::grants('transactions')): ?>
                            <a class="btn-gold" href="<?= e(url('ql', ['e' => 'transactions', 'new' => 1, 'kind' => 'Chi', 'amount' => (string) (int) $row['amount'], 'note' => 'Chi theo đề xuất đã duyệt: ' . $row['title'], 'back' => $_SERVER['REQUEST_URI'] ?? ''])) ?>"><?= icon('plus', 'ico sm') ?> Lập phiếu chi</a>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'employees'): $held = Records::query("SELECT id, code, name, category, status FROM ka_assets WHERE employee_id = ? AND status <> 'Thanh lý' ORDER BY name", [(int) $row['id']]); ?>
                    <section class="panel">
                        <?= ph('package', 'Tài sản đang giữ', Perm::grants('assets') ? '<a class="more" href="' . e(url('ql', ['e' => 'assets', 'new' => 1, 'employee_id' => $row['id'], 'back' => $_SERVER['REQUEST_URI'] ?? ''])) . '">' . icon('plus', 'ico xs') . ' Giao tài sản</a>' : '') ?>
                        <ul class="list">
                            <?php foreach ($held as $a): ?>
                                <li><?= icon('package') ?><a class="t" href="<?= e(url('ql', ['e' => 'assets', 'id' => $a['id']])) ?>"><?= e($a['name']) ?><br><small class="muted"><?= e(trim($a['code'] . ' · ' . $a['category'], ' ·')) ?></small></a><span class="pill <?= $a['status'] === 'Đang dùng' ? 'green' : 'gold' ?>"><?= e($a['status']) ?></span></li>
                            <?php endforeach; ?>
                            <?php if (!$held): ?><li class="muted">Chưa giữ tài sản nào của công ty.</li><?php endif; ?>
                        </ul>
                        <?php if ($held && ($row['status'] ?? '') === 'Nghỉ việc'): ?><p class="c360-note"><?= cell_html('bad|Cần thu hồi') ?> Nhân sự đã nghỉ việc nhưng còn giữ <?= num(count($held)) ?> tài sản.</p><?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'employees' && $row['username'] && Handover::can() && ($hvCounts = Handover::counts((string) $row['username']))): $hvFrom = (string) $row['username']; $hvBack = $_SERVER['REQUEST_URI'] ?? ''; ?>
                    <section class="panel" id="ban-giao">
                        <?= ph('users', 'Bàn giao công việc', '', ($row['status'] ?? '') === 'Nghỉ việc' ? '(đã nghỉ việc, cần bàn giao)' : '(chuyển sang người khác)') ?>
                        <?php require __DIR__ . '/_handover.php'; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'employees' && $row['username'] && Perm::isManager() && ($lbMe = LateBoard::byPerson((string) $row['username'])[(string) $row['username']] ?? [])): arsort($lbMe); ?>
                    <section class="panel">
                        <?= ph('clock', 'Đang trễ hạn', '<span class="pill red">' . num(array_sum($lbMe)) . ' mục</span>') ?>
                        <div class="lb-chips"><?php foreach ($lbMe as $k => $n): ?><a class="pill red" href="<?= e(LateBoard::link($k, (string) $row['username'])) ?>"><?= e(Records::def($k)['title']) ?> · <?= num($n) ?></a><?php endforeach; ?></div>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'employees' && $row['username']): ?>
                    <section class="panel"><?= ph('user', 'Hồ sơ cá nhân') ?><a class="btn-gold" href="<?= e(url('ho-so', ['u' => $row['username']])) ?>"><?= icon('user', 'ico sm') ?> Xem hồ sơ, việc, KPI, lịch</a></section>
                <?php endif; ?>
                <?php if ($def['key'] === 'ideas'): ?>
                    <section class="panel">
                        <?= ph('bulb', 'Kế hoạch & triển khai') ?>
                        <p class="muted">Phân tích KA AI, kế hoạch, phân công, gửi CEO duyệt, theo dõi và báo cáo nằm ở không gian kế hoạch của ý tưởng.</p>
                        <a class="btn-gold" href="<?= e(url('y-tuong', ['id' => $row['id']])) ?>"><?= icon('flag', 'ico sm') ?> Mở không gian kế hoạch</a>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'approvals' && ($ideaRow = Records::query('SELECT id, title FROM ka_ideas WHERE approval_id = ? LIMIT 1', [(int) $row['id']])[0] ?? null)): ?>
                    <section class="panel">
                        <?= ph('bulb', 'Kế hoạch từ ý tưởng CEO') ?>
                        <p class="muted">Phiếu này duyệt kế hoạch của ý tưởng "<?= e($ideaRow['title']) ?>". Duyệt xong hệ thống tự tạo dự án, hồ sơ và giao việc.</p>
                        <a class="more" href="<?= e(url('y-tuong', ['id' => $ideaRow['id']])) ?>">Xem kế hoạch chi tiết</a>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'projects' && ($pdocs = Records::rows('docs', ['filters' => ['project_id' => $row['id']], 'limit' => 20]))): ?>
                    <section class="panel">
                        <?= ph('book', 'Hồ sơ dự án', '<a class="more" href="' . e(url('ql', ['e' => 'docs', 'new' => 1, 'project_id' => $row['id'], 'back' => $_SERVER['REQUEST_URI'] ?? ''])) . '">' . icon('plus', 'ico xs') . ' Thêm</a>') ?>
                        <ul class="list"><?php foreach ($pdocs as $d): ?><li><?= icon('file') ?><a class="t" href="<?= e(url('ql', ['e' => 'docs', 'id' => $d['id']])) ?>"><?= e($d['title']) ?></a></li><?php endforeach; ?></ul>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'projects'): $ptasks = Records::rows('tasks', ['filters' => ['project_id' => $row['id']], 'limit' => 50]); ?>
                    <section class="panel">
                        <?= ph('tasks', 'Công việc của dự án', '<a class="more" href="' . e(url('ql', ['e' => 'tasks', 'new' => 1, 'project_id' => $row['id'], 'back' => $_SERVER['REQUEST_URI'] ?? ''])) . '">' . icon('plus', 'ico xs') . ' Thêm việc</a>') ?>
                        <ul class="list">
                            <?php foreach ($ptasks as $t): ?>
                                <li><?= icon($t['status'] === 'Hoàn thành' ? 'check' : 'dot') ?><a class="t" href="<?= e(url('ql', ['e' => 'tasks', 'id' => $t['id']])) ?>"><?= e($t['title']) ?><br><small class="muted"><?= e(Users::names()[$t['assignee']] ?? '—') ?><?= $t['deadline'] ? ' · hạn ' . date('d/m', strtotime($t['deadline'])) : '' ?></small></a><?= cell_html((Records::tone((string) $t['status']) ?? 'info') . '|' . $t['status']) ?></li>
                            <?php endforeach; ?>
                            <?php if (!$ptasks): ?><li class="muted">Chưa có công việc nào.</li><?php endif; ?>
                        </ul>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'promotions'): $kmOrders = Records::query("SELECT o.id, o.code, o.order_date, o.total, o.promo_amount, o.status, c.name cname FROM ka_orders o LEFT JOIN ka_customers c ON c.id = o.customer_id WHERE o.promo_id = ? ORDER BY o.order_date DESC, o.id DESC LIMIT 30", [(int) $row['id']]);
                    $kmOk = array_filter($kmOrders, static fn ($o) => $o['status'] !== 'Đã huỷ'); ?>
                    <section class="panel">
                        <?= ph('cart', 'Đơn đã dùng', '<span class="pill gold">' . num(count($kmOk)) . ' đơn</span>') ?>
                        <p class="muted" style="margin:0 0 8px;font-size:12.5px">Doanh số <?= e(money_short(array_sum(array_map(static fn ($o) => (float) $o['total'], $kmOk)))) ?> · đã giảm <?= e(money_short(array_sum(array_map(static fn ($o) => (float) $o['promo_amount'], $kmOk)))) ?></p>
                        <ul class="list">
                            <?php foreach ($kmOrders as $ko): ?>
                                <li><?= icon('cart') ?><a class="t" href="<?= e(url('ql', ['e' => 'orders', 'id' => $ko['id']])) ?>"><?= e($ko['code'] . ' · ' . ($ko['cname'] ?? '')) ?><br><small class="muted"><?= e(date('d/m/Y', strtotime((string) $ko['order_date'])) . ' · ' . vnd((float) $ko['total']) . ((float) $ko['promo_amount'] > 0 ? ' · giảm ' . vnd((float) $ko['promo_amount']) : '')) ?></small></a><?= cell_html(Records::tone((string) $ko['status']) ? Records::tone((string) $ko['status']) . '|' . $ko['status'] : (string) $ko['status']) ?></li>
                            <?php endforeach; ?>
                            <?php if (!$kmOrders): ?><li class="muted">Chưa có đơn nào dùng chương trình này. Chọn ở ô "Khuyến mãi" khi lên đơn.</li><?php endif; ?>
                        </ul>
                        <?php if (Perm::grants('orders')): ?><a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'orders', 'new' => 1, 'promo_id' => $row['id']])) ?>"><?= icon('plus', 'ico sm') ?> Lên đơn với khuyến mãi này</a><?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'customers'): $corders = Records::rows('orders', ['filters' => ['customer_id' => $row['id']], 'limit' => 20]); ?>
                    <section class="panel">
                        <?= ph('cart', 'Đơn hàng', '<a class="more" href="' . e(url('ql', ['e' => 'orders', 'new' => 1, 'customer_id' => $row['id'], 'back' => $_SERVER['REQUEST_URI'] ?? ''])) . '">' . icon('plus', 'ico xs') . ' Tạo đơn</a>') ?>
                        <p class="muted" style="margin:0 0 8px">Doanh số: <b class="gold"><?= e(vnd((float) $row['revenue'])) ?></b> · Công nợ: <b class="<?= $row['debt'] > 0 ? 'gold' : '' ?>"><?= e(vnd((float) $row['debt'])) ?></b>
                            <?php if ($corders && (Perm::isManager() || Perm::owns($def, $row) || Perm::grants('tq-tai-chinh'))): ?> · <a class="gold" href="<?= e(url('cong-no-kh', ['id' => $row['id']])) ?>" target="_blank" rel="noopener" title="Biên bản đối chiếu công nợ (chọn kỳ, in / lưu PDF gửi khách)">Đối chiếu công nợ</a><?php endif; ?></p>
                        <?php try { $sco = SupplierScore::of((int) $row['id']); } catch (Throwable) { $sco = null; } if ($sco): ?><p class="c360-note"><b>Đánh giá 12 tháng</b> <?= cell_html(SupplierScore::tone($sco['grade']) . '|' . $sco['grade']) ?> <small class="muted"><?= e(SupplierScore::line($sco)) ?></small></p><?php endif; ?>
                        <ul class="list">
                            <?php foreach ($corders as $o): ?>
                                <li><?= icon('cart') ?><a class="t" href="<?= e(url('ql', ['e' => 'orders', 'id' => $o['id']])) ?>"><?= e($o['code']) ?> · <?= e(vnd((float) $o['total'])) ?><br><small class="muted"><?= e(date('d/m/Y', strtotime($o['order_date']))) ?></small></a><?= Records::display(Records::def('orders'), 'status', $o) ?></li>
                            <?php endforeach; ?>
                            <?php if (!$corders): ?><li class="muted">Chưa có đơn hàng.</li><?php endif; ?>
                        </ul>
                    </section>
                    <?= view('records/_customer360', ['row' => $row]) ?>
                <?php endif; ?>
                <?php if ($def['key'] === 'suppliers'): $spos = Records::rows('purchase_orders', ['filters' => ['supplier_id' => $row['id']], 'limit' => 20]); ?>
                    <section class="panel">
                        <?= ph('download', 'Đơn mua hàng', '<a class="more" href="' . e(url('ql', ['e' => 'purchase_orders', 'new' => 1, 'supplier_id' => $row['id'], 'back' => $_SERVER['REQUEST_URI'] ?? ''])) . '">' . icon('plus', 'ico xs') . ' Lên đơn mua</a>') ?>
                        <p class="muted" style="margin:0 0 8px">Còn phải trả NCC: <b class="<?= (float) $row['payable'] > 0 ? 'gold' : '' ?>"><?= e(vnd((float) $row['payable'])) ?></b><?php if ($spos && (Perm::isManager() || Perm::grants('tq-tai-chinh'))): ?> · <a class="gold" href="<?= e(url('cong-no-ncc', ['id' => $row['id']])) ?>" target="_blank" rel="noopener" title="Biên bản đối chiếu công nợ với nhà cung cấp (chọn kỳ, in / lưu PDF)">Đối chiếu công nợ</a><?php endif; ?></p>
                        <?php try { $sco = SupplierScore::of((int) $row['id']); } catch (Throwable) { $sco = null; } if ($sco): ?><p class="c360-note"><b>Đánh giá 12 tháng</b> <?= cell_html(SupplierScore::tone($sco['grade']) . '|' . $sco['grade']) ?> <small class="muted"><?= e(SupplierScore::line($sco)) ?></small></p><?php endif; ?>
                        <ul class="list">
                            <?php foreach ($spos as $o): ?>
                                <li><?= icon('download') ?><a class="t" href="<?= e(url('ql', ['e' => 'purchase_orders', 'id' => $o['id']])) ?>"><?= e($o['code']) ?> · <?= e(vnd((float) $o['total'])) ?><br><small class="muted"><?= e(date('d/m/Y', strtotime($o['order_date']))) ?></small></a><?= Records::display(Records::def('purchase_orders'), 'status', $o) ?></li>
                            <?php endforeach; ?>
                            <?php if (!$spos): ?><li class="muted">Chưa có đơn mua hàng.</li><?php endif; ?>
                        </ul>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'employees' && Perm::isAdmin()): ?>
                    <section class="panel">
                        <?= ph('user', 'Tài khoản đăng nhập') ?>
                        <?php if ($row['username']): ?>
                            <p>Đã có tài khoản <b class="gold"><?= e($row['username']) ?></b>.</p>
                            <a class="btn-ghost" href="<?= e(url('tai-khoan', ['id' => (int) Records::scalar('SELECT id FROM users WHERE username = ?', [$row['username']])])) ?>"><?= icon('settings', 'ico sm') ?> Phân quyền / mật khẩu</a>
                        <?php else: ?>
                            <p class="muted">Nhân sự này chưa có tài khoản. Tạo tài khoản và gửi link kích hoạt để họ tự đặt mật khẩu.</p>
                            <a class="btn-gold" href="<?= e(url('tai-khoan', ['new' => 1, 'emp' => $row['id']])) ?>"><?= icon('user-plus', 'ico sm') ?> Tạo tài khoản</a>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'products'): $moves = Records::rows('stock_moves', ['filters' => ['product_id' => $row['id']], 'limit' => 15]); ?>
                    <section class="panel">
                        <?= ph('package', 'Tồn kho: ' . num((float) $row['stock']) . ' ' . ($row['unit'] ?? ''), '<a class="more" href="' . e(url('ql', ['e' => 'stock_moves', 'new' => 1, 'product_id' => $row['id'], 'back' => $_SERVER['REQUEST_URI'] ?? ''])) . '">' . icon('plus', 'ico xs') . ' Nhập / xuất</a>') ?>
                        <?php
                        // Sức bán: tồn đủ bán bao nhiêu ngày theo tốc độ bán 30 ngày (TikTok + đơn tay), lãi gộp / đơn vị
                        $stock = (float) $row['stock'];
                        $sold = (float) ($row['sold30'] ?? 0);
                        try {
                            foreach (Records::query("SELECT items FROM ka_orders WHERE status <> 'Đã huỷ' AND order_date >= ? AND items LIKE ?", [date('Y-m-d', strtotime('-30 days')), '%"product_id":' . (int) $row['id'] . '%']) as $o) {
                                foreach (json_decode((string) $o['items'], true) ?: [] as $it) {
                                    $sold += (int) ($it['product_id'] ?? 0) === (int) $row['id'] ? (float) ($it['qty'] ?? 0) : 0;
                                }
                            }
                        } catch (Throwable) {
                        }
                        $perDay = $sold / 30;
                        $days = $perDay > 0 ? (int) floor(max(0, $stock) / $perDay) : null;
                        $min = (float) ($row['min_stock'] ?? 0);
                        $need = $perDay > 0 ? (int) max(0, ceil($perDay * 45 - $stock)) : (int) max(0, ceil($min * 2 - $stock));
                        $margin = Perm::isManager() && $row['cost'] !== null && (float) $row['cost'] > 0 && (float) $row['price'] > 0 ? (float) $row['price'] - (float) $row['cost'] : null;
                        $dtone = $days === null ? 'info' : ($days < 7 ? 'bad' : ($days < 21 ? 'warn' : 'ok'));
                        ?>
                        <div class="c360-kpi">
                            <div><small>Bán 30 ngày</small><b><?= num($sold) ?></b></div>
                            <div><small>Tồn đủ bán</small><b><?= $days === null ? ($stock > 0 ? 'Chưa bán' : '—') : cell_html($dtone . '|' . ($days > 365 ? '> 1 năm' : $days . ' ngày')) ?></b></div>
                            <?php $rt = Returns::product((int) $row['id']); if ($rt['back'] > 0): ?><div><small>Khách trả 90 ngày</small><b><?= cell_html((($rt['pct'] ?? 100) >= 5 ? 'bad' : 'warn') . '|' . num($rt['back']) . ($rt['pct'] !== null ? ' · ' . num($rt['pct'], 1) . '%' : '')) ?></b></div><?php endif; ?>
                            <?php if ($margin !== null): ?><div><small>Lãi gộp / <?= e($row['unit'] ?: 'đơn vị') ?> (giá lẻ)</small><b><?= e(vnd($margin)) ?> · <?= num($margin / (float) $row['price'] * 100) ?>%</b></div><?php endif; ?>
                        </div>
                        <?php if ($stock < 0): ?><p class="c360-note rec-warn"><?= icon('flag', 'ico xs') ?> <b>Tồn âm <?= e(StockCount::n($stock)) ?>:</b> đã xuất nhiều hơn nhập, thường do thiếu phiếu nhập hoặc nhập nhầm sản phẩm. Kiểm tra phiếu kho bên dưới<?= Perm::grants('stock_moves') ? ' hoặc <a class="gold" href="' . e(url('kiem-ke')) . '">kiểm kê</a> để đưa về số thực tế' : '' ?>.</p><?php endif; ?>
                        <?php if ($margin !== null && $margin < 0 && $row['status'] === 'Đang bán'): ?><p class="c360-note rec-warn"><?= icon('flag', 'ico xs') ?> <b>Giá bán lẻ thấp hơn giá vốn <?= e(vnd(-$margin)) ?>/<?= e($row['unit'] ?: 'đơn vị') ?>:</b> mỗi đơn đều lỗ. Kiểm tra lại giá bán hoặc giá vốn.</p><?php endif; ?>
                        <?php $byWh = Records::query('SELECT w.id, w.name, SUM(m.qty) q FROM ka_stock_moves m JOIN ka_warehouses w ON w.id = m.warehouse_id WHERE m.product_id = ? GROUP BY w.id, w.name HAVING q <> 0 ORDER BY q DESC', [(int) $row['id']]);
                        if (count($byWh) > 1 || ($byWh && (float) $byWh[0]['q'] != $stock)): ?>
                            <p class="c360-note wh-split"><b>Tồn theo kho:</b> <?php foreach ($byWh as $i => $w): ?><?= $i ? ' · ' : '' ?><?= e($w['name']) ?> <b class="<?= (float) $w['q'] < 0 ? 'bad' : '' ?>"><?= e(StockCount::n((float) $w['q'])) ?></b><?php endforeach; ?>
                                <?php if (Perm::grants('chuyen-kho') && count(Records::options('warehouses')) > 1): ?> <a class="more" href="<?= e(url('chuyen-kho', ['tu' => (int) $byWh[0]['id']])) ?>">Chuyển kho</a><?php endif; ?></p>
                        <?php endif; ?>
                        <?php $spP = Perm::grants('purchase_orders') ? (OrderPrint::supplierPrices((int) $row['id'])[(int) $row['id']] ?? []) : []; if ($spP): ?>
                            <p class="c360-note"><b>Giá nhập theo NCC</b> <small class="muted">(lần gần nhất, 12 tháng)</small>: <?php $i = 0; foreach (array_slice($spP, 0, 4) as $sp): ?><?= $i++ ? ' · ' : '' ?><a class="<?= $i === 1 && count($spP) > 1 ? 'gold' : '' ?>" href="<?= e(url('ql', ['e' => 'suppliers', 'id' => $sp['sid']])) ?>"><?= e($sp['name']) ?></a> <b><?= e(vnd($sp['price'])) ?></b> <small class="muted"><?= e($sp['date']) ?><?= $sp['min'] < $sp['price'] ? ', từng ' . e(vnd($sp['min'])) : '' ?></small><?php endforeach; ?></p>
                        <?php endif; ?>
                        <?php try { $xsP = CrossSell::forProduct((int) $row['id']); } catch (Throwable) { $xsP = []; } if ($xsP): ?>
                            <p class="c360-note"><b>Khách hay mua kèm:</b> <?php foreach ($xsP as $i => [$xid, $xn, $xc]): ?><?= $i ? ' · ' : '' ?><a class="gold" href="<?= e(url('ql', ['e' => 'products', 'id' => $xid])) ?>"><?= e($xn) ?></a> <small class="muted">(<?= num($xc) ?> đơn)</small><?php endforeach; ?>
                                <br><small class="muted">Gợi ý làm combo / khuyến mãi mua kèm, nhân viên thấy nút thêm nhanh khi lên đơn.</small></p>
                        <?php endif; ?>
                        <?php if ($need > 0 && ($row['status'] ?? '') !== 'Ngừng' && ($days === null ? $stock < $min : $days < 21) && Perm::grants('approvals')): ?>
                            <p class="c360-note"><?= cell_html($dtone . '|Nên nhập') ?> khoảng <b><?= num($need) ?></b> <?= e($row['unit'] ?: '') ?> để đủ bán ~45 ngày.
                                <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'approvals', 'new' => 1, 'kind' => 'Mua hàng', 'level' => $days !== null && $days < 7 ? 'Cao' : 'Bình thường',
                                    'title' => 'Nhập hàng ' . $row['sku'] . ' (' . date('d/m') . ')', 'amount' => $row['cost'] ? (string) (int) round($need * (float) $row['cost']) : null,
                                    'description' => 'Nhập ' . num($need) . ' ' . ($row['unit'] ?: '') . ' ' . $row['sku'] . ' ' . $row['name'] . ': tồn ' . num($stock) . ', bán 30 ngày ' . num($sold) . ($days !== null ? ', đủ bán ' . $days . ' ngày' : '') . '.', 'back' => $_SERVER['REQUEST_URI'] ?? ''])) ?>"><?= icon('send', 'ico xs') ?> Đề xuất mua</a>
                                <?php if (Perm::isManager() && Perm::grants('purchase_orders')): $lastSup = Records::query('SELECT supplier_id FROM ka_stock_moves WHERE product_id = ? AND supplier_id IS NOT NULL ORDER BY id DESC LIMIT 1', [$row['id']])[0]['supplier_id'] ?? null; ?>
                                    <a class="btn-ghost sm" title="Lên đơn mua nhà cung cấp (NCC lần nhập gần nhất)" href="<?= e(url('ql', ['e' => 'purchase_orders', 'new' => 1, 'supplier_id' => $lastSup, 'items' => json_encode([['product_id' => (int) $row['id'], 'qty' => $need, 'price' => (int) ($row['cost'] ?? 0)]]), 'expected_date' => date('Y-m-d', strtotime('+7 day')), 'back' => $_SERVER['REQUEST_URI'] ?? ''])) ?>"><?= icon('plus', 'ico xs') ?> Lên đơn mua</a>
                                <?php endif; ?></p>
                        <?php endif; ?>
                        <ul class="list">
                            <?php foreach ($moves as $m): ?>
                                <li><?= icon($m['qty'] > 0 ? 'download' : 'upload') ?><span class="t"><?= e($m['kind']) ?> <?= e(num((float) $m['qty'])) ?><br><small class="muted"><?= e(date('d/m/Y', strtotime($m['move_date']))) ?> · <?= e($m['ref_doc'] ?: $m['code']) ?></small></span></li>
                            <?php endforeach; ?>
                            <?php if (!$moves): ?><li class="muted">Chưa có phiếu nhập / xuất.</li><?php endif; ?>
                        </ul>
                    </section>
                <?php endif; ?>

                <?php if ($def['key'] === 'orders' && $row['status'] !== 'Đã huỷ' && ($row['tracking_no'] || (in_array($row['status'], ['Mới', 'Đã xác nhận', 'Đang giao'], true) && Perm::canEdit($def, $row)))): ?>
                    <section class="panel" id="van-chuyen">
                        <?= ph('send', 'Vận chuyển', $row['tracking_no'] ? '<span class="pill ' . ($row['status'] === 'Đã giao' ? 'green' : 'gold') . '">' . e($row['status']) . '</span>' : '') ?>
                        <?php if ($row['tracking_no']): ?>
                            <p style="margin:0 0 8px"><?= e($row['carrier'] ?: 'Mã vận đơn') ?>: <b class="mono"><?= e($row['tracking_no']) ?></b>
                                <button class="btn-ghost sm" type="button" data-copy="<?= e($row['tracking_no']) ?>"><?= icon('file', 'ico xs') ?> Chép mã</button>
                                <a class="btn-ghost sm" target="_blank" rel="noopener" href="<?= e('https://www.google.com/search?q=' . rawurlencode(trim(($row['carrier'] ?? '') . ' tra cứu vận đơn ' . $row['tracking_no']))) ?>"><?= icon('search', 'ico xs') ?> Tra hành trình</a></p>
                        <?php endif; ?>
                        <?php if (in_array($row['status'], ['Mới', 'Đã xác nhận', 'Đang giao'], true) && Perm::canEdit($def, $row)): ?>
                            <form class="pay-form" method="post" action="<?= e(url('don-van-don', ['id' => $row['id']])) ?>">
                                <?= csrf_field() ?>
                                <select name="carrier" aria-label="Đơn vị vận chuyển"><option value="">Đơn vị VC</option><?php foreach ($def['fields']['carrier']['options'] as $cOpt): ?><option<?= ($row['carrier'] ?? '') === $cOpt ? ' selected' : '' ?>><?= e($cOpt) ?></option><?php endforeach; ?></select>
                                <input name="tracking_no" maxlength="60" value="<?= e((string) $row['tracking_no']) ?>" placeholder="Mã vận đơn" aria-label="Mã vận đơn" required>
                                <button class="btn-gold sm" type="submit"><?= icon('check', 'ico xs') ?> Lưu</button>
                            </form>
                            <?php if (!$row['tracking_no']): ?><p class="muted" style="margin:6px 0 0;font-size:12px">Lưu mã vận đơn khi gửi hàng: đơn tự chuyển "Đang giao", khách hỏi là tra được ngay.</p><?php endif; ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'orders' && $row['customer_id'] && !in_array($row['status'], ['Đã giao', 'Đã huỷ'], true) && ($oAlert = trim((string) (Records::query('SELECT alert_note FROM ka_customers WHERE id = ?', [(int) $row['customer_id']])[0]['alert_note'] ?? ''))) !== ''): ?>
                    <p class="cust-alert"><?= icon('pin', 'ico xs') ?> <b>Lưu ý khách:</b> <?= e($oAlert) ?></p>
                <?php endif; ?>
                <?php if ($def['key'] === 'orders' && $row['status'] !== 'Đã huỷ' && (Perm::grants('transactions') || Perm::canEdit($def, $row))): $vi = (string) ($row['vat_invoice'] ?? 'Không cần'); ?>
                    <section class="panel" id="hoa-don">
                        <?= ph('file', 'Hoá đơn VAT', '<span class="pill ' . (['Cần xuất' => 'gold', 'Đã xuất' => 'green'][$vi] ?? 'gray') . '">' . e($vi) . '</span>') ?>
                        <?php if ($vi === 'Không cần'): ?>
                            <form method="post" action="<?= e(url('don-hoa-don', ['id' => $row['id']])) ?>" class="c360-btns"><?= csrf_field() ?><input type="hidden" name="op" value="can">
                                <button class="btn-ghost sm" type="submit"><?= icon('file', 'ico xs') ?> Khách cần hoá đơn VAT</button></form>
                            <p class="muted" style="margin:6px 0 0;font-size:12px">Bấm khi khách xin xuất hoá đơn: đơn hiện trong danh sách "Hoá đơn chờ xuất" của Tài chính. Khách có mã số thuế thì đơn mới tự đánh dấu.</p>
                        <?php else: ?>
                            <?php if ($vi === 'Đã xuất'): ?><p style="margin:0 0 8px">Số hoá đơn <b class="mono"><?= e((string) $row['invoice_no']) ?></b><?= $row['invoice_date'] ? ' · ngày ' . e(date('d/m/Y', strtotime((string) $row['invoice_date']))) : '' ?></p><?php endif; ?>
                            <div class="c360-btns" style="margin-bottom:8px">
                                <button class="btn-ghost sm" type="button" data-copy="<?= e(Invoices::text($row)) ?>"><?= icon('file', 'ico xs') ?> Chép thông tin xuất hoá đơn</button>
                                <?php if ($vi === 'Cần xuất'): ?><form method="post" action="<?= e(url('don-hoa-don', ['id' => $row['id']])) ?>" style="display:contents"><?= csrf_field() ?><button class="btn-ghost sm" name="op" value="khong" type="submit">Không cần nữa</button></form><?php endif; ?>
                            </div>
                            <form class="pay-form" method="post" action="<?= e(url('don-hoa-don', ['id' => $row['id']])) ?>">
                                <?= csrf_field() ?>
                                <input name="invoice_no" maxlength="40" value="<?= e((string) ($row['invoice_no'] ?? '')) ?>" placeholder="Số hoá đơn" aria-label="Số hoá đơn" required>
                                <input type="date" name="invoice_date" value="<?= e((string) ($row['invoice_date'] ?: date('Y-m-d'))) ?>" aria-label="Ngày xuất hoá đơn">
                                <button class="btn-gold sm" type="submit"><?= icon('check', 'ico xs') ?> <?= $vi === 'Đã xuất' ? 'Sửa' : 'Đã xuất' ?></button>
                            </form>
                            <?php $cTax = $row['customer_id'] ? trim((string) (Records::query('SELECT tax_code FROM ka_customers WHERE id = ?', [(int) $row['customer_id']])[0]['tax_code'] ?? '')) : ''; if ($cTax === ''): ?><p class="muted" style="margin:6px 0 0;font-size:12px">Khách chưa có mã số thuế: bổ sung trên hồ sơ khách để chép đủ thông tin cho kế toán.</p><?php endif; ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'orders' && $row['status'] !== 'Đã huỷ' && (float) $row['total'] > 0): $oleft = round((float) $row['total'] - (float) $row['paid']); ?>
                    <section class="panel">
                        <?= ph('wallet', 'Thanh toán', '<span class="pill ' . ($oleft > 0 ? ((float) $row['paid'] > 0 ? 'gold' : 'red') : ($oleft < 0 ? 'red' : 'green')) . '">' . ($oleft > 0 ? ((float) $row['paid'] > 0 ? 'Thu một phần' : 'Chưa thu') : ($oleft < 0 ? 'Thu thừa' : 'Đã thu đủ')) . '</span>') ?>
                        <div class="c360-kpi">
                            <div><small>Đã thu</small><b><?= e(vnd((float) $row['paid'])) ?></b></div>
                            <div><small>Còn phải thu</small><b class="<?= $oleft > 0 ? 'red' : '' ?>"><?= e(vnd(max(0, $oleft))) ?></b></div>
                        </div>
                        <?php if ($oleft < 0): ?><p class="c360-note rec-warn"><?= icon('flag', 'ico xs') ?> <b>Đã thu thừa <?= e(vnd(-$oleft)) ?>:</b> kiểm tra lại số "Đã thanh toán" (nhập nhầm?) hoặc trả lại tiền thừa cho khách bằng phiếu chi.</p><?php endif; ?>
                        <?php if ($oleft > 0 && Perm::canEdit($def, $row)): ?>
                            <form class="pay-form" method="post" action="<?= e(url('don-thu-tien', ['id' => $row['id']])) ?>">
                                <?= csrf_field() ?>
                                <input name="amount" inputmode="numeric" value="<?= e(number_format($oleft, 0, ',', '.')) ?>" aria-label="Số tiền thu" required>
                                <select name="account" aria-label="Nhận vào"><option>Ngân hàng</option><option>Tiền mặt</option><option>Ví sàn TMĐT</option></select>
                                <button class="btn-gold sm" type="submit"><?= icon('check', 'ico xs') ?> Ghi nhận thu</button>
                            </form>
                            <p class="muted" style="margin:6px 0 0;font-size:12px">Cộng vào "Đã thanh toán" và tự tạo phiếu thu trong Tài chính. Khách trả một phần thì sửa số tiền.</p>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if (in_array($def['key'], ['orders', 'purchase_orders'], true) && $row['code']): $isPo = $def['key'] === 'purchase_orders'; $rh = $isPo ? OrderReturn::poHistory((string) $row['code']) : OrderReturn::history((string) $row['code']); $canRet = ($isPo ? OrderReturn::poAllowed($row) : OrderReturn::allowed($row)) && Perm::canEdit($def, $row); if ($rh || $canRet): $ritems = json_decode((string) ($row['items'] ?? ''), true) ?: []; ?>
                    <section class="panel" id="tra-hang">
                        <?= ph($isPo ? 'upload' : 'download', $isPo ? 'Trả hàng cho NCC' : 'Khách trả hàng', (float) $row['returned'] > 0 ? '<span class="pill gold">Đã trả ' . e(money_short((float) $row['returned'])) . '</span>' : '') ?>
                        <?php if ($rh): ?>
                            <ul class="list">
                                <?php foreach ($rh as $h): ?>
                                    <li><?= icon('download') ?><span class="t"><?= e(num((float) $h['qty'])) ?> × <?= e($h['name'] ?? '') ?><br><small class="muted"><?= e(date('d/m/Y', strtotime($h['move_date']))) ?> · <?= e(preg_replace('/^(Khách trả hàng|Trả hàng NCC):\s*/u', '', (string) $h['note'])) ?></small></span><b><?= e(vnd((float) $h['qty'] * (float) $h['unit_cost'])) ?></b></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($canRet): ?>
                            <button class="btn-ghost sm" type="button" data-toggle-recv><?= icon($isPo ? 'upload' : 'download', 'ico xs') ?> <?= $isPo ? 'Ghi trả hàng NCC' : 'Ghi khách trả hàng' ?></button>
                            <form class="recv-form" method="post" action="<?= e(url($isPo ? 'don-mua-tra-hang' : 'don-tra-hang', ['id' => $row['id']])) ?>" data-confirm="<?= $isPo ? 'Ghi trả hàng cho NCC? Đơn mua sẽ giảm, hàng xuất khỏi kho.' : 'Ghi khách trả hàng? Đơn sẽ giảm số lượng và tiền, hàng nhập lại kho.' ?>" hidden>
                                <?= csrf_field() ?>
                                <p class="muted" style="margin:10px 0 6px;font-size:12.5px"><?= $isPo ? 'Nhập số lượng trả lại NCC. CRM giảm đơn mua (tổng tiền, phải trả NCC) và xuất hàng khỏi kho. Trả toàn bộ thì chuyển đơn mua sang "Đã huỷ".' : 'Nhập số lượng khách trả. CRM giảm đơn (tổng tiền, công nợ, lãi tự tính lại) và nhập hàng về kho. Trả toàn bộ thì chuyển đơn sang "Đã huỷ".' ?></p>
                                <div class="recv-rows">
                                    <?php foreach ($ritems as $k => $it): ?>
                                        <label class="recv-row"><span><?= e($it['name'] ?? '') ?> · trên đơn <?= e(num((float) $it['qty'])) ?></span><input name="tra[<?= (int) $k ?>]" type="number" min="0" max="<?= e((string) (float) $it['qty']) ?>" step="any" placeholder="SL trả" aria-label="Số lượng trả"></label>
                                    <?php endforeach; ?>
                                </div>
                                <input name="ly_do" required maxlength="200" placeholder="<?= $isPo ? 'Lý do (VD: hàng lỗi, sai quy cách)' : 'Lý do (VD: hàng lỗi, cận date)' ?>" aria-label="Lý do trả hàng" style="width:100%;margin-bottom:8px">
                                <?php if ((float) $row['paid'] > 0): ?>
                                    <label class="muted" style="display:flex;gap:8px;align-items:center;font-size:12.5px;margin-bottom:8px"><input type="checkbox" name="hoan" value="1"> <?= $isPo ? 'NCC hoàn lại phần đã trả thừa (nếu có), nhận vào' : 'Hoàn lại cho khách phần đã thu thừa (nếu có), chi từ' ?>
                                        <select name="account" aria-label="Chi từ"><option>Ngân hàng</option><option>Tiền mặt</option><option>Ví sàn TMĐT</option></select></label>
                                <?php endif; ?>
                                <button class="btn-gold sm" type="submit"><?= icon('check', 'ico xs') ?> Xác nhận trả hàng</button>
                            </form>
                        <?php endif; ?>
                    </section>
                <?php endif; endif; ?>
                <?php if ($def['key'] === 'recruitments'): $fun = Recruiting::funnel((int) $row['id']); $cands = Records::query("SELECT id, name, phone, stage, interview_at, rating FROM ka_candidates WHERE recruitment_id = ? ORDER BY FIELD(stage,'Hẹn phỏng vấn','Đạt','Đã liên hệ','Mới','Nhận việc','Loại'), interview_at, id DESC LIMIT 50", [(int) $row['id']]); ?>
                    <section class="panel">
                        <?= ph('user-plus', 'Ứng viên', '<a class="more" href="' . e(url('ql', ['e' => 'candidates', 'new' => 1, 'recruitment_id' => $row['id'], 'back' => url('ql', ['e' => 'recruitments', 'id' => $row['id']])])) . '">' . icon('plus', 'ico xs') . ' Thêm ứng viên</a>') ?>
                        <div class="c360-kpi">
                            <?php foreach ($fun as $st => $n): ?><div><small><?= e($st) ?></small><b><?= num($n) ?></b></div><?php endforeach; ?>
                        </div>
                        <ul class="list">
                            <?php foreach ($cands as $c): ?>
                                <li><?= icon('user-plus') ?><a class="t" href="<?= e(url('ql', ['e' => 'candidates', 'id' => $c['id']])) ?>"><?= e($c['name']) ?><br><small class="muted"><?= e(trim(($c['phone'] ?? '') . ($c['interview_at'] ? ' · PV ' . date('H:i d/m', strtotime((string) $c['interview_at'])) : '') . ($c['rating'] ? ' · ' . $c['rating'] : ''), ' ·')) ?></small></a>
                                    <span class="pill <?= ['Nhận việc' => 'green', 'Đạt' => 'green', 'Hẹn phỏng vấn' => 'gold', 'Loại' => 'red'][$c['stage']] ?? 'blue' ?>"><?= e($c['stage']) ?></span></li>
                            <?php endforeach; ?>
                            <?php if (!$cands): ?><li class="muted">Chưa có ứng viên. Bấm "Thêm ứng viên" khi nhận CV.</li><?php endif; ?>
                        </ul>
                        <a class="btn-ghost sm" href="<?= e(url('ql', ['e' => 'candidates', 'recruitment_id' => $row['id'], 'xem' => 'the'])) ?>">Xem dạng thẻ (kéo thả giai đoạn)</a>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'candidates' && in_array($row['stage'], ['Đạt', 'Nhận việc'], true) && Perm::grants('employees')):
                    $crec = $row['recruitment_id'] ? Records::find('recruitments', (int) $row['recruitment_id']) : null;
                    $hasEmp = $row['phone'] ? (int) (Records::query('SELECT COUNT(*) n FROM ka_employees WHERE phone = ?', [$row['phone']])[0]['n'] ?? 0) : 0; ?>
                    <section class="panel">
                        <?= ph('idcard', 'Nhận việc', $hasEmp ? '<span class="pill green">Đã có hồ sơ nhân sự</span>' : '') ?>
                        <?php if (!$hasEmp): ?>
                            <p class="muted" style="margin:0 0 8px">Tạo hồ sơ nhân sự từ ứng viên này (trạng thái Thử việc, ngày vào làm hôm nay; sửa lại nếu khác). CRM tự nhắc đánh giá thử việc.</p>
                            <a class="btn-gold sm" href="<?= e(url('ql', ['e' => 'employees', 'new' => 1, 'name' => $row['name'], 'phone' => (string) $row['phone'], 'email' => (string) $row['email'], 'position' => (string) ($crec['position'] ?? ''), 'department_id' => (string) ($crec['department_id'] ?? ''), 'status' => 'Thử việc', 'start_date' => date('Y-m-d'), 'note' => 'Tuyển từ ứng viên #' . $row['id'] . ($row['source'] ? ' (nguồn ' . $row['source'] . ')' : '')])) ?>"><?= icon('plus', 'ico xs') ?> Tạo hồ sơ nhân sự</a>
                        <?php else: ?><p class="muted" style="margin:0">Số điện thoại này đã có trong Hồ sơ nhân sự.</p><?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'purchase_orders' && $row['status'] === 'Đã huỷ' && (float) $row['paid'] > 0): ?>
                    <p class="cust-alert rec-late-banner"><?= icon('flag', 'ico sm') ?> <b>Đơn mua đã huỷ nhưng vẫn ghi đã trả NCC <?= e(vnd((float) $row['paid'])) ?>.</b> Đòi lại tiền (ghi phiếu thu từ NCC) hoặc sửa số nếu nhập nhầm, để công nợ NCC đúng.</p>
                <?php endif; ?>
                <?php if ($def['key'] === 'purchase_orders' && $row['status'] !== 'Đã huỷ'): $pleft = round((float) $row['total'] - (float) $row['paid']); $pEdit = Perm::canEdit($def, $row); ?>
                    <section class="panel">
                        <?= ph('download', 'Nhận hàng & trả NCC', '<span class="pill ' . ($row['status'] === 'Đã nhận' ? 'green' : 'gold') . '">' . e($row['status'] === 'Đã nhận' ? 'Đã nhận hàng' : 'Chờ hàng về') . '</span>') ?>
                        <div class="c360-kpi">
                            <div><small>Đã trả NCC</small><b><?= e(vnd((float) $row['paid'])) ?></b></div>
                            <div><small>Còn phải trả</small><b class="<?= $pleft > 0 ? 'red' : '' ?>"><?= e(vnd(max(0, $pleft))) ?></b></div>
                        </div>
                        <?php if ($pleft < 0 && (float) $row['total'] > 0): ?><p class="c360-note rec-warn"><?= icon('flag', 'ico xs') ?> <b>Đã trả NCC thừa <?= e(vnd(-$pleft)) ?>:</b> kiểm tra lại số "Đã trả NCC" (nhập nhầm?) hoặc ghi khoản NCC còn nợ lại để trừ đơn sau.</p><?php endif; ?>
                        <div class="c360-btns">
                            <?php if ($pEdit && in_array($row['status'], ['Nháp', 'Đã đặt'], true)): ?>
                                <button class="btn-gold sm" type="button" data-toggle-recv><?= icon('check', 'ico xs') ?> Đã nhận hàng</button>
                            <?php endif; ?>
                            <a class="btn-ghost sm" href="<?= e(url('in-don-mua', ['id' => $row['id']])) ?>" target="_blank" rel="noopener"><?= icon('file', 'ico xs') ?> In đơn đặt hàng</a>
                            <?php if ($row['status'] !== 'Đã huỷ'): $sp = Records::query('SELECT name, contact, phone FROM ka_suppliers WHERE id = ?', [(int) $row['supplier_id']])[0] ?? []; $wh = $row['warehouse_id'] ? (Records::options('warehouses')[(int) $row['warehouse_id']] ?? '') : ''; ?>
                                <?= zalo_msg_btn(OrderPrint::poText($row, (string) ($sp['name'] ?? ''), (string) ($sp['contact'] ?? ''), (string) $wh), (string) ($sp['phone'] ?? ''), 'Gửi NCC qua Zalo', 'btn-ghost sm', 'purchase_orders:' . (int) $row['id'] . ':ncc') ?>
                            <?php endif; ?>
                            <?php $re = array_values(array_filter(json_decode((string) ($row['items'] ?? ''), true) ?: [], static fn ($i) => (float) ($i['qty'] ?? 0) > 0)); if ($re && Perm::grants(Perm::of($def))): ?>
                                <a class="btn-ghost sm" title="Cùng NCC, sản phẩm, số lượng và giá mua lần này" href="<?= e(url('ql', ['e' => 'purchase_orders', 'new' => 1, 'supplier_id' => $row['supplier_id'], 'warehouse_id' => $row['warehouse_id'], 'items' => json_encode($re, JSON_UNESCAPED_UNICODE), 'expected_date' => date('Y-m-d', strtotime('+7 day')), 'note' => 'Đặt lại theo đơn ' . $row['code']])) ?>"><?= icon('refresh', 'ico xs') ?> Đặt lại đơn này</a>
                            <?php endif; ?>
                        </div>
                        <?php if ($pEdit && in_array($row['status'], ['Nháp', 'Đã đặt'], true)): $rNames = Records::options('products'); $rItems = array_values(array_filter(json_decode((string) ($row['items'] ?? ''), true) ?: [], static fn ($i) => (int) ($i['product_id'] ?? 0) > 0)); ?>
                            <form class="recv-form" method="post" action="<?= e(url('don-mua-nhan', ['id' => $row['id']])) ?>" data-confirm="Xác nhận đã nhận đủ hàng? CRM sẽ tạo phiếu nhập kho." hidden>
                                <?= csrf_field() ?>
                                <p class="muted" style="margin:10px 0 6px;font-size:12.5px">Ghi số lô và hạn sử dụng in trên bao bì (không bắt buộc) để CRM nhắc trước khi hàng hết hạn.</p>
                                <div class="recv-rows">
                                    <?php foreach ($rItems as $ri): $rp = (int) $ri['product_id']; ?>
                                        <div class="recv-row"><span><b><?= e($rNames[$rp] ?? ('#' . $rp)) ?></b><small class="muted"> × <?= num((float) $ri['qty']) ?></small></span>
                                            <input name="lo[<?= $rp ?>]" placeholder="Số lô" aria-label="Số lô">
                                            <input type="date" name="hsd[<?= $rp ?>]" aria-label="Hạn sử dụng" title="Hạn sử dụng"></div>
                                    <?php endforeach; ?>
                                </div>
                                <button class="btn-gold sm" type="submit"><?= icon('check', 'ico xs') ?> Xác nhận nhận hàng & nhập kho</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($pleft > 0 && $pEdit): ?>
                            <form class="pay-form" method="post" action="<?= e(url('don-mua-tra', ['id' => $row['id']])) ?>" style="margin-top:10px">
                                <?= csrf_field() ?>
                                <input name="amount" inputmode="numeric" value="<?= e(number_format($pleft, 0, ',', '.')) ?>" aria-label="Số tiền trả" required>
                                <select name="account" aria-label="Trả từ"><option>Ngân hàng</option><option>Tiền mặt</option></select>
                                <button class="btn-ghost sm" type="submit"><?= icon('wallet', 'ico xs') ?> Ghi trả NCC</button>
                            </form>
                            <p class="muted" style="margin:6px 0 0;font-size:12px">Cộng vào "Đã trả NCC" và tự tạo phiếu chi trong Tài chính. Trả một phần thì sửa số tiền.</p>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'orders' && Perm::isManager() && $row['status'] !== 'Đã huỷ'): $pf = Profit::order($row); ?>
                    <section class="panel">
                        <?= ph('chart', 'Lãi gộp đơn', $pf['pct'] !== null ? '<span class="pill ' . ($pf['pct'] < 0 ? 'red' : ($pf['pct'] < 15 ? 'gold' : 'green')) . '">' . num($pf['pct'], 1) . '%</span>' : '', 'Chỉ quản lý xem · theo giá vốn hiện tại') ?>
                        <div class="c360-kpi">
                            <div><small>Doanh thu hàng</small><b><?= e(vnd($pf['rev'])) ?></b></div>
                            <div><small>Giá vốn</small><b><?= e(vnd($pf['cost'])) ?></b></div>
                            <div><small>Lãi gộp</small><b class="<?= $pf['gp'] < 0 ? 'red' : 'gold' ?>"><?= e(vnd($pf['gp'])) ?></b></div>
                        </div>
                        <?php if ($pf['missing']): ?><p class="muted" style="margin:6px 0 0;font-size:12px"><?= $pf['missing'] ?> dòng chưa có giá vốn nên lãi gộp đang tính cao hơn thực tế. Nhập giá vốn ở Sản phẩm / SKU.</p><?php endif; ?>
                        <?php $neg = array_filter($pf['lines'], static fn ($l) => $l['gp'] !== null && $l['gp'] < 0); if ($neg): ?>
                            <p class="c360-note"><?= cell_html('bad|Dưới giá vốn') ?> <?= e(implode('; ', array_map(static fn ($l) => $l['name'] . ' lỗ ' . vnd(-$l['gp']), $neg))) ?></p>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'orders'): ?>
                    <section class="panel">
                        <?= ph('file', 'In / gửi đơn cho khách') ?>
                        <div class="c360-btns">
                            <a class="btn-ghost sm" href="<?= e(url('in-don', ['id' => $row['id'], 'mau' => 'bao-gia'])) ?>" target="_blank" rel="noopener"><?= icon('file', 'ico xs') ?> Báo giá</a>
                            <a class="btn-gold sm" href="<?= e(url('in-don', ['id' => $row['id']])) ?>" target="_blank" rel="noopener"><?= icon('file', 'ico xs') ?> Hoá đơn bán hàng</a>
                            <a class="btn-ghost sm" href="<?= e(url('in-don', ['id' => $row['id'], 'mau' => 'giao-hang'])) ?>" target="_blank" rel="noopener"><?= icon('package', 'ico xs') ?> Phiếu giao hàng</a>
                            <?php $re = OrderPrint::reorderItems((string) ($row['items'] ?? '')); if ($re && Perm::grants(Perm::of($def))): ?>
                                <a class="btn-ghost sm" title="Tạo đơn mới cùng khách, cùng sản phẩm và số lượng, giá theo bảng giá hiện tại" href="<?= e(url('ql', ['e' => 'orders', 'new' => 1, 'customer_id' => $row['customer_id'], 'channel' => $row['channel'], 'items' => json_encode($re, JSON_UNESCAPED_UNICODE), 'note' => 'Đặt lại theo đơn ' . $row['code'], 'back' => url('ql', ['e' => 'orders', 'id' => $row['id']])])) ?>"><?= icon('refresh', 'ico xs') ?> Tạo đơn giống đơn này</a>
                            <?php endif; ?>
                        </div>
                        <?php $cu = $row['customer_id'] ? (Records::query('SELECT name, phone FROM ka_customers WHERE id = ?', [(int) $row['customer_id']])[0] ?? []) : []; ?>
                        <div class="c360-btns" style="margin-top:8px"><?= zalo_msg_btn(OrderPrint::messageText($row, (string) ($cu['name'] ?? '')), (string) ($cu['phone'] ?? ''), 'Gửi xác nhận qua Zalo', 'btn-ghost sm', 'orders:' . (int) $row['id'] . ':xac-nhan') ?><?php $cn = Contact::note('orders', (int) $row['id'], 'xac-nhan', 'đã gửi'); if ($cn): ?><small class="muted"><?= e('Khách ' . $cn) ?></small><?php endif; ?></div>
                        <p class="muted" style="margin:6px 0 0;font-size:12px">Khổ A5, có số tiền bằng chữ. Bấm "In / Lưu PDF" để in hoặc gửi khách qua Zalo. Báo giá ghi hạn hiệu lực 15 ngày.</p>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'tasks' && (($cl = Checklist::items($row)) || Checklist::canEdit($row))): $clEdit = Checklist::canEdit($row); $clDone = count(array_filter($cl, static fn ($x) => $x['d'])); ?>
                    <section class="panel" id="cac-buoc">
                        <?= ph('check', 'Các bước' . ($cl ? ' · ' . $clDone . '/' . count($cl) : '')) ?>
                        <?php if ($cl): ?>
                            <div class="cl-bar"><i style="width:<?= (int) round($clDone * 100 / count($cl)) ?>%"></i></div>
                            <ul class="cl-list">
                                <?php foreach ($cl as $i => $it): ?>
                                    <li class="<?= $it['d'] ? 'done' : '' ?>">
                                        <?php if ($clEdit): ?>
                                            <form method="post" action="<?= e(url('viec-buoc', ['id' => $row['id']])) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="tick"><input type="hidden" name="i" value="<?= $i ?>"><button class="cl-box" type="submit" title="<?= $it['d'] ? 'Bỏ tick' : 'Đánh dấu xong' ?>"><?= $it['d'] ? icon('check', 'ico xs') : '' ?></button></form>
                                        <?php else: ?>
                                            <span class="cl-box"><?= $it['d'] ? icon('check', 'ico xs') : '' ?></span>
                                        <?php endif; ?>
                                        <span class="t"><?= e($it['t']) ?></span>
                                        <?php if ($clEdit): ?>
                                            <form method="post" action="<?= e(url('viec-buoc', ['id' => $row['id']])) ?>"><?= csrf_field() ?><input type="hidden" name="op" value="xoa"><input type="hidden" name="i" value="<?= $i ?>"><button class="cl-del" type="submit" title="Xoá bước" aria-label="Xoá bước">×</button></form>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <?php if ($clEdit && count($cl) < Checklist::MAX): ?>
                            <form method="post" action="<?= e(url('viec-buoc', ['id' => $row['id']])) ?>" class="c360-btns">
                                <?= csrf_field() ?>
                                <input type="hidden" name="op" value="them">
                                <input class="nhac-in" name="buoc" maxlength="150" required placeholder="<?= $cl ? 'Thêm bước' : 'Chia việc thành các bước nhỏ, VD: Gọi NCC hỏi giá' ?>">
                                <button class="btn-ghost sm" type="submit"><?= icon('plus', 'ico xs') ?> Thêm</button>
                            </form>
                        <?php endif; ?>
                        <?php if ($cl && $clDone === count($cl) && ($row['status'] ?? '') !== 'Hoàn thành' && $clEdit): ?>
                            <form method="post" action="<?= e(url('viec-buoc', ['id' => $row['id']])) ?>" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="op" value="xong"><button class="btn-gold sm" type="submit"><?= icon('check', 'ico xs') ?> Xong hết, đánh dấu hoàn thành</button></form>
                        <?php endif; ?>
                        <p class="muted" style="margin:6px 0 0;font-size:12px">Tick bước nào xong thì Tiến độ tự cập nhật. Việc lặp lại sẽ mang theo các bước sang kỳ sau.</p>
                        <?php if (Perm::isManager() || Perm::owns($def, $row)): ?>
                            <form method="post" action="<?= e(url('viec-nhan-ban', ['id' => $row['id']])) ?>" style="margin-top:8px"><?= csrf_field() ?><button class="btn-ghost sm" type="submit" title="Tạo việc mới giống việc này: cùng mô tả, dự án, các bước (bỏ tick), hạn để trống"><?= icon('layers', 'ico xs') ?> Nhân bản việc</button></form>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($def['key'] === 'tasks'):
                    $kpMine = ($row['assignee'] ?? '') === Perm::me()['username'];
                    $kpRev = !$kpMine && (string) ($row['assignee'] ?? '') !== '' && WorkKpi::canReview((string) $row['assignee'], $row);
                    $kpRes = $kpMine || $kpRev ? (WorkKpi::results('task', [(int) $row['id']])[(int) $row['id']] ?? []) : [];
                    $kpWait = ($kpRes[0]['status'] ?? '') === 'cho';
                    $kpSend = $kpMine && !$kpWait && !in_array($row['status'] ?? '', ['Hoàn thành', 'Tạm dừng'], true);
                    if ($kpRes || $kpSend || ($kpRev && ($row['status'] ?? '') === 'Chờ duyệt')): $kpAsk = $kpRev && (($row['status'] ?? '') === 'Chờ duyệt' || ($kpWait && $row['status'] === 'Hoàn thành')); ?>
                    <section class="panel" id="ket-qua" data-id="<?= (int) $row['id'] ?>">
                        <?= ph('check', 'Báo cáo kết quả') ?>
                        <?php foreach ($kpRes as $r): ?><?= view('partials/kpi-report', ['r' => $r, 'who' => true]) ?><?php endforeach; ?>
                        <?php if ($kpAsk): ?><div style="margin-top:10px"><?= view('partials/kpi-decide', ['kind' => 'task', 'id' => (int) $row['id']]) ?></div><?php endif; ?>
                        <?php if ($kpMine && $kpWait): ?><p style="margin:10px 0 0"><button type="button" class="btn-ghost sm" data-kp-back="task">Rút lại để sửa</button></p><?php endif; ?>
                        <?php if ($kpSend): ?><input type="hidden" data-v="title" value="<?= e($row['title']) ?>">
                            <p style="margin:<?= $kpRes ? '10px' : '0' ?> 0 0"><button type="button" class="btn-gold sm" data-kp-send="task"><?= icon('check', 'ico sm') ?> Hoàn thành</button></p>
                            <p class="muted" style="margin:6px 0 0;font-size:12px">Kèm được chữ, hình, tệp. Lead và anh Hoàng nhận thông tin để bấm OK hoặc Cần làm lại.</p><?php endif; ?>
                    </section>
                    <?= view('partials/kpi-dialog') ?>
                <?php endif; endif; ?>
                <?php if ($def['key'] === 'tasks' && !in_array($row['status'] ?? '', ['Hoàn thành', 'Tạm dừng'], true) && (($xp = Extend::pending((int) $row['id'])) || Extend::canAsk($row))): $xn = Users::names(); ?>
                    <section class="panel" id="doi-han">
                        <?= ph('clock', 'Xin dời hạn') ?>
                        <?php if ($xp): ?>
                            <p style="margin:0 0 8px"><b><?= e($xn[$xp['by']] ?? $xp['by']) ?></b> xin dời hạn đến <b><?= e(date('d/m/Y H:i', strtotime($xp['to']))) ?></b><?= $xp['why'] !== '' ? ': ' . e($xp['why']) : '' ?> <small class="muted">(gửi <?= e(date('d/m H:i', strtotime($xp['at']))) ?>)</small></p>
                            <?php if (Extend::canDecide($row)): ?>
                                <form method="post" action="<?= e(url('viec-doi-han', ['id' => $row['id']])) ?>" class="c360-btns">
                                    <?= csrf_field() ?>
                                    <input class="nhac-in" name="ghi_chu" maxlength="200" placeholder="Ghi chú cho người làm (tuỳ chọn)">
                                    <button class="btn-gold sm" name="op" value="dong-y" type="submit"><?= icon('check', 'ico xs') ?> Đồng ý dời hạn</button>
                                    <button class="btn-ghost sm" name="op" value="tu-choi" type="submit">Giữ hạn cũ</button>
                                </form>
                            <?php else: ?>
                                <p class="muted" style="margin:0;font-size:12px">Đang chờ <?= e($xn[$row['created_by']] ?? (string) $row['created_by']) ?> trả lời.</p>
                            <?php endif; ?>
                        <?php else: $late = !empty($row['deadline']) && strtotime((string) $row['deadline']) < time(); ?>
                            <form method="post" action="<?= e(url('viec-doi-han', ['id' => $row['id']])) ?>" class="c360-btns">
                                <?= csrf_field() ?>
                                <input type="hidden" name="op" value="xin">
                                <input type="datetime-local" name="han" required value="<?= e(date('Y-m-d\TH:i', max(time(), !empty($row['deadline']) ? strtotime((string) $row['deadline']) : time()) + 86400)) ?>">
                                <input class="nhac-in" name="ly_do" maxlength="200" required placeholder="Lý do (bắt buộc)">
                                <button class="btn-<?= $late ? 'gold' : 'ghost' ?> sm" type="submit"><?= icon('clock', 'ico xs') ?> Gửi <?= e($xn[$row['created_by']] ?? (string) $row['created_by']) ?></button>
                            </form>
                            <p class="muted" style="margin:6px 0 0;font-size:12px"><?= $late ? 'Việc đã quá hạn. ' : '' ?>Không kịp hạn? Báo sớm cho người giao, họ bấm đồng ý là hạn tự đổi.</p>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if (in_array($def['key'], ['tasks', 'approvals'], true) && ($nTo = Contact::nudgeTarget($def['key'], $row))):
                    $isT = $def['key'] === 'tasks'; $late = $isT && !empty($row['deadline']) && strtotime((string) $row['deadline']) < time();
                    $wait = !$isT && strtotime((string) $row['created_at']) < time() - 86400; $ln = Contact::note($def['key'], (int) $row['id'], $isT ? 'nhac-viec' : 'nhac-duyet', 'Lần nhắc trước:'); ?>
                    <section class="panel">
                        <?= ph('bell', $isT ? 'Nhắc người làm' : 'Nhắc người duyệt') ?>
                        <form method="post" action="<?= e(url('viec-nhac', ['e' => $def['key'], 'id' => $row['id']])) ?>" class="c360-btns">
                            <?= csrf_field() ?>
                            <input class="nhac-in" name="loi" maxlength="200" placeholder="Lời nhắn thêm (tuỳ chọn)">
                            <button class="btn-<?= $late || $wait ? 'gold' : 'ghost' ?> sm" type="submit"><?= icon('bell', 'ico xs') ?> Nhắc <?= e(Users::names()[$nTo] ?? $nTo) ?></button>
                        </form>
                        <p class="muted" style="margin:6px 0 0;font-size:12px"><?= e($ln !== '' ? $ln . '. ' : '') ?>Gửi thông báo cho <?= $isT ? 'người làm' . ($late ? ' (việc đã quá hạn)' : '') : 'người duyệt' . ($wait ? ' (đã chờ hơn 1 ngày)' : '') ?>; nhắc tối đa 1 lần / 2 giờ.</p>
                    </section>
                <?php endif; ?>
                <?= view('records/_comments', ['e' => $def['key'], 'id' => (int) $row['id']]) ?>

                <?php if (Perm::isManager()): $hist = Records::query('SELECT username, action, summary, created_at FROM ka_activity WHERE entity = ? AND record_id = ? ORDER BY id DESC LIMIT 8', [$def['key'], (int) $row['id']]); if ($hist): $hn = Users::names(); ?>
                    <section class="panel rec-hist">
                        <?= ph('activity', 'Lịch sử thay đổi', '<a class="more" href="' . e(url('nhat-ky', ['e' => $def['key']])) . '">Nhật ký</a>') ?>
                        <ul class="list">
                            <?php foreach ($hist as $h): $sum = (string) $h['summary']; $pos = mb_strpos($sum, ': '); ?>
                                <li><?= icon(['tao' => 'plus', 'xoa' => 'trash', 'khoi-phuc' => 'refresh', 'zalo' => 'chat', 'nhac' => 'bell', 'doi-han' => 'clock', 'goi' => 'phone', 'bo-qua' => 'flag'][$h['action']] ?? 'edit') ?><span class="t"><?= e($pos !== false && $h['action'] === 'sua' ? mb_substr($sum, $pos + 2) : $sum) ?><br><small class="muted"><?= e(($hn[$h['username']] ?? $h['username']) . ' · ' . date('d/m/Y H:i', strtotime((string) $h['created_at']))) ?></small></span></li>
                            <?php endforeach; ?>
                        </ul>
                    </section>
                <?php endif; endif; ?>

                <?php if ($canDelete): ?>
                    <form method="post" action="<?= e(url('ql-delete')) ?>" data-confirm="Xoá <?= e($def['one']) ?> này? Mục sẽ vào Thùng rác, khôi phục lại được.">
                        <?= csrf_field() ?><input type="hidden" name="e" value="<?= e($def['key']) ?>"><input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                        <button class="btn-ghost rec-del" type="submit"><?= icon('trash', 'ico sm') ?> Xoá <?= e($def['one']) ?></button>
                    </form>
                <?php endif; ?>
            </aside>
        <?php endif; ?>
    </div>
</div>

<?php
declare(strict_types=1);

/** Nghiệp vụ riêng khi lưu từng loại dữ liệu (tính tổng đơn, xuất kho, thông báo...). */
final class Hooks
{
    /** Cảnh báo người dùng đã bấm "Lưu thêm lần nữa" để vượt qua trong lần lưu này (ghi Nhật ký sau khi lưu). */
    private static array $skipped = [];

    public static function skip(string $what): void
    {
        self::$skipped[] = $what;
    }

    /** @return list<string> */
    public static function takeSkipped(): array
    {
        $s = array_values(array_unique(self::$skipped));
        self::$skipped = [];
        return $s;
    }

    /** Chỉnh dữ liệu trước khi lưu. Trả về chuỗi = lỗi. */
    public static function before(string $key, array $data, ?array $old): array|string
    {
        $d = Records::def($key);
        if (!$old) {
            foreach ($d['fields'] as $name => $f) {
                if (!empty($f['readonly']) && isset($f['default']) && !array_key_exists($name, $data)) {
                    $data[$name] = $f['default'];
                }
                // Ô chọn có giá trị mặc định (vd. trạng thái) mà bỏ trống => dùng mặc định
                if ($f['type'] === 'select' && isset($f['default']) && array_key_exists($name, $data) && $data[$name] === null) {
                    $data[$name] = $f['default'];
                }
            }
        }
        // Số điện thoại nhập ở biểu mẫu thiếu / thừa số => nhắc 1 lần (Lưu thêm lần nữa để vẫn lưu)
        if (($_POST['e'] ?? '') === $key && ($warn = self::phoneCheck($d, $data, $old)) !== null) {
            return $warn;
        }
        // Ngày chứng từ (đơn, đơn mua, thu chi, xuất nhập kho) ở tương lai xa => thường gõ nhầm ngày / năm, nhắc 1 lần
        if (($_POST['e'] ?? '') === $key && ($warn = self::futureDateCheck($d, $data, $old)) !== null) {
            return $warn;
        }
        // Chỉ người tạo mới chuyển mục sang "Riêng tôi" (kẻo người khác giấu mất tài liệu chung)
        if ($old && !empty($d['personal']) && ($data[$d['personal']['col']] ?? null) === $d['personal']['value'] && ($old['created_by'] ?? null) !== Perm::me()['username']) {
            return 'Chỉ người tạo mới đặt "' . $d['personal']['value'] . '" được.';
        }
        switch ($key) {
            case 'customers':
                if (array_key_exists('province', $data) && $data['province'] !== null) {
                    $data['province'] = Regions::norm((string) $data['province']) ?: null;
                }
                // Trùng số điện thoại với khách đã có => báo trước (lưu lại lần nữa nếu đúng là khách khác)
                $ph = CustomerView::phone($data['phone'] ?? '');
                if ($ph !== '' && $ph !== CustomerView::phone($old['phone'] ?? '')) {
                    $dup = Records::query("SELECT id, name FROM ka_customers WHERE id <> ? AND REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '.', ''), '-', ''), '+84', '0') IN (?, ?) LIMIT 1",
                        [(int) ($old['id'] ?? 0), $ph, '84' . substr($ph, 1)])[0] ?? null;
                    if ($dup && ($_SESSION['ka_dup_ok'] ?? '') !== $ph) {
                        $_SESSION['ka_dup_ok'] = $ph;
                        return 'Số ' . $ph . ' đã có ở khách "' . $dup['name'] . '" (mở: Kinh doanh › Khách hàng, tìm ' . $ph . '). Nếu đúng là khách khác, bấm Lưu thêm lần nữa.';
                    }
                    if ($dup) {
                        self::skip('trùng số điện thoại với khách khác');
                    }
                    unset($_SESSION['ka_dup_ok']);
                }
                // Trùng mã số thuế => thường là cùng một công ty tạo 2 hồ sơ
                $mst = preg_replace('/[^0-9A-Za-z-]/', '', (string) ($data['tax_code'] ?? ''));
                if (($_POST['e'] ?? '') === $key && $mst !== '' && $mst !== preg_replace('/[^0-9A-Za-z-]/', '', (string) ($old['tax_code'] ?? ''))) {
                    // MST doanh nghiệp 10 số, chi nhánh 10 số-3 số, cá nhân dùng số CCCD 12 số
                    if (!preg_match('/^\d{10}(-\d{3})?$|^\d{12}$/', $mst)) {
                        if (($_SESSION['ka_dup_ok'] ?? '') !== 'mstf' . $mst) {
                            $_SESSION['ka_dup_ok'] = 'mstf' . $mst;
                            return 'Mã số thuế ' . $mst . ' không đúng dạng (10 số, chi nhánh 10 số-3 số, cá nhân 12 số CCCD): hoá đơn VAT sẽ bị trả lại. Nếu đúng, bấm Lưu thêm lần nữa.';
                        }
                        self::skip('mã số thuế sai dạng');
                    }
                    $dup = Records::query("SELECT name FROM ka_customers WHERE id <> ? AND REPLACE(REPLACE(tax_code, ' ', ''), '.', '') = ? LIMIT 1", [(int) ($old['id'] ?? 0), $mst])[0] ?? null;
                    if ($dup && ($_SESSION['ka_dup_ok'] ?? '') !== 'mst' . $mst) {
                        $_SESSION['ka_dup_ok'] = 'mst' . $mst;
                        return 'Mã số thuế ' . $mst . ' đã có ở khách "' . $dup['name'] . '". Nếu đúng là hồ sơ khác (vd. chi nhánh), bấm Lưu thêm lần nữa.';
                    }
                    if ($dup) {
                        self::skip('trùng mã số thuế với khách khác');
                    }
                }
                break;
            case 'suppliers': // trùng số điện thoại / trùng tên với nhà cung cấp đã có => nhắc 1 lần, tránh công nợ NCC bị chia 2 hồ sơ
                if (($_POST['e'] ?? '') !== $key) {
                    break;
                }
                $ph = CustomerView::phone($data['phone'] ?? '');
                $nm = preg_replace('/\s+/', ' ', trim(Search::fold((string) ($data['name'] ?? ''))));
                $dup = null;
                if ($ph !== '' && $ph !== CustomerView::phone($old['phone'] ?? '')) {
                    $dup = Records::query("SELECT name FROM ka_suppliers WHERE id <> ? AND REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '.', ''), '-', ''), '+84', '0') IN (?, ?) LIMIT 1",
                        [(int) ($old['id'] ?? 0), $ph, '84' . substr($ph, 1)])[0] ?? null;
                    $why = $dup ? 'Số ' . $ph : null;
                }
                if (!$dup && $nm !== '' && $nm !== preg_replace('/\s+/', ' ', trim(Search::fold((string) ($old['name'] ?? ''))))) {
                    foreach (Records::query('SELECT id, name FROM ka_suppliers WHERE id <> ?', [(int) ($old['id'] ?? 0)]) as $x) {
                        if (preg_replace('/\s+/', ' ', trim(Search::fold((string) $x['name']))) === $nm) {
                            $dup = $x;
                            $why = 'Tên này';
                            break;
                        }
                    }
                }
                $sig = 'ncc' . $ph . '|' . $nm;
                if ($dup && ($_SESSION['ka_dup_ok'] ?? '') !== $sig) {
                    $_SESSION['ka_dup_ok'] = $sig;
                    return $why . ' đã có ở nhà cung cấp "' . $dup['name'] . '" (công nợ, đơn mua sẽ bị chia 2 hồ sơ). Nếu đúng là NCC khác, bấm Lưu thêm lần nữa.';
                }
                if ($dup) {
                    self::skip('trùng nhà cung cấp đã có');
                }
                unset($_SESSION['ka_dup_ok']);
                break;
            case 'employees': // ngày sinh / ngày vào làm / hết hạn HĐ vô lý => thường gõ nhầm năm
                if (!empty($old['id']) && (int) ($data['manager_id'] ?? 0) === (int) $old['id']) {
                    return 'Quản lý trực tiếp không thể là chính nhân viên này.';
                }
                if (($_POST['e'] ?? '') !== $key) {
                    break;
                }
                $msg = null;
                $bd = !empty($data['birthday']) ? strtotime((string) $data['birthday']) : false;
                $sd = !empty($data['start_date']) ? strtotime((string) $data['start_date']) : false;
                $ce = !empty($data['contract_end']) ? strtotime((string) $data['contract_end']) : false;
                if ($bd && ($bd > strtotime('-15 years') || $bd < strtotime('-80 years'))) {
                    $msg = 'Ngày sinh ' . date('d/m/Y', $bd) . ' cho ra ' . (int) floor((time() - $bd) / 31557600) . ' tuổi, có thể gõ nhầm năm.';
                } elseif ($sd && $sd > strtotime('+6 months')) {
                    $msg = 'Ngày vào làm ' . date('d/m/Y', $sd) . ' còn hơn 6 tháng nữa, có thể gõ nhầm năm.';
                } elseif ($sd && $ce && $ce < $sd) {
                    $msg = 'Hợp đồng hết hạn (' . date('d/m/Y', $ce) . ') trước ngày vào làm (' . date('d/m/Y', $sd) . ').';
                } elseif ($sd && $bd && $sd < strtotime('+15 years', $bd)) {
                    $msg = 'Ngày vào làm ' . date('d/m/Y', $sd) . ' khi nhân viên chưa đủ 15 tuổi, kiểm tra lại ngày sinh / ngày vào làm.';
                }
                $sig = $msg ? md5($msg) : '';
                if ($msg && ($_SESSION['ka_emp_ok'] ?? '') !== $sig) {
                    $_SESSION['ka_emp_ok'] = $sig;
                    return $msg . ' Nếu đúng, bấm Lưu thêm lần nữa.';
                }
                if ($msg) {
                    self::skip('ngày nhân sự bất thường');
                }
                unset($_SESSION['ka_emp_ok']);
                break;
            case 'game_redemptions':
                if (!$old) {
                    return 'Phiếu đổi quà được tạo khi nhân viên bấm "Đổi" ở Khu thư giãn › Cửa hàng vật phẩm.';
                }
                if (($old['status'] ?? '') === 'Đã huỷ (hoàn coin)' && ($data['status'] ?? '') !== 'Đã huỷ (hoàn coin)') {
                    return 'Phiếu đã huỷ và hoàn KA COIN, không mở lại được.';
                }
                break;
            case 'assets': // giao cho người => Đang dùng; nhập kho / thanh lý => không còn người giữ
                if (!empty($data['employee_id']) && ($data['status'] ?? 'Trong kho') === 'Trong kho' && (int) $data['employee_id'] !== (int) ($old['employee_id'] ?? 0)) {
                    $data['status'] = 'Đang dùng';
                }
                if (in_array($data['status'] ?? '', ['Trong kho', 'Thanh lý'], true)) {
                    $data['employee_id'] = null;
                }
                break;
            case 'tournaments':
                if (!empty($data['end_date']) && !empty($data['start_date']) && $data['end_date'] < $data['start_date']) {
                    return 'Ngày kết thúc phải sau ngày bắt đầu.';
                }
                break;
            case 'orders':
                $sum = 0;
                foreach (json_decode((string) ($data['items'] ?? ''), true) ?: [] as $i) {
                    $sum += $i['qty'] * $i['price'];
                }
                if (!$data['items']) {
                    return 'Đơn hàng cần ít nhất 1 sản phẩm.';
                }
                if (($err = Promotions::apply($data, $old)) !== null) {
                    return $err;
                }
                $data['total'] = (int) round($sum - (int) ($data['discount'] ?? 0) + (int) ($data['shipping'] ?? 0));
                if ($data['total'] < 0) {
                    return 'Chiết khấu (' . vnd((float) ($data['discount'] ?? 0)) . ') lớn hơn tiền hàng (' . vnd((float) $sum) . '), kiểm tra lại.';
                }
                // Vừa nhập mã vận đơn cho đơn chưa giao => tự chuyển "Đang giao"
                $trk = trim((string) ($data['tracking_no'] ?? ''));
                if ($trk !== '' && $trk !== trim((string) ($old['tracking_no'] ?? '')) && in_array($data['status'] ?? 'Mới', ['Mới', 'Đã xác nhận'], true) && ($data['status'] ?? '') === ($old['status'] ?? $data['status'] ?? '')) {
                    $data['status'] = 'Đang giao';
                }
                Invoices::before($data, $old);
                // Đơn mới giống hệt đơn vừa tạo (cùng khách, ngày, tổng) => nghi nhập trùng
                if (($warn = OrderDup::check($data, $old)) !== null) {
                    return $warn;
                }
                // Đơn giá bán gấp ≥ 3 lần giá bán lẻ => nghi gõ thừa số 0
                if (($warn = self::orderPriceCheck($data, $old)) !== null) {
                    return $warn;
                }
                // Bán dưới giá vốn => nhắc trước (Lưu lần nữa để vẫn bán)
                if (($warn = Profit::check($data, $old)) !== null) {
                    return $warn;
                }
                // Vượt hạn mức công nợ / khách đang nợ quá hạn => nhắc trước (Lưu lần nữa để vẫn bán)
                if (($warn = Credit::check($data, $old)) !== null) {
                    return $warn;
                }
                // Giao hàng mà kho xuất không đủ => nhắc trước, gợi ý kho khác (Lưu lần nữa để vẫn xuất)
                if (($warn = WhCheck::check($data, $old)) !== null) {
                    return $warn;
                }
                break;
            case 'products': // giá bán thấp hơn giá vốn => nhắc trước
                if (($warn = Profit::checkProduct($data, $old)) !== null) {
                    return $warn;
                }
                if (($_POST['e'] ?? '') === $key && ($warn = self::barcodeCheck($data, $old)) !== null) {
                    return $warn;
                }
                if (($_POST['e'] ?? '') === $key && ($warn = self::skuMapCheck($data, $old)) !== null) {
                    return $warn;
                }
                break;
            case 'transactions':
                if (($warn = OrderDup::checkTx($data, $old)) !== null) {
                    return $warn;
                }
                if (($warn = self::amountCheck($data, $old)) !== null) {
                    return $warn;
                }
                break;
            case 'promotions':
                if (!empty($data['end_date']) && $data['end_date'] < ($data['start_date'] ?? '')) {
                    return '"Đến ngày" phải từ "Từ ngày" trở đi.';
                }
                if ($data['kind'] === 'Tặng sản phẩm' && empty($data['gift_product_id'])) {
                    return 'Chọn "Sản phẩm tặng" cho khuyến mãi tặng sản phẩm.';
                }
                if ($data['kind'] !== 'Tặng sản phẩm' && (float) ($data['value'] ?? 0) <= 0) {
                    return 'Nhập "Mức giảm" (% hoặc số tiền).';
                }
                if ($data['kind'] === 'Giảm % trên đơn' && (float) $data['value'] > 100) {
                    return 'Giảm % không quá 100.';
                }
                break;
            case 'purchase_orders':
                $items = json_decode((string) ($data['items'] ?? ''), true) ?: [];
                if (!$items) {
                    return 'Đơn mua hàng cần ít nhất 1 sản phẩm.';
                }
                $data['total'] = (int) round(array_sum(array_map(static fn ($i) => $i['qty'] * $i['price'], $items)) + (int) ($data['shipping'] ?? 0));
                if (!empty($data['expected_date']) && !empty($data['order_date']) && $data['expected_date'] < $data['order_date']) {
                    return 'Ngày hẹn giao phải từ ngày đặt trở đi.';
                }
                if ($old && (int) ($old['stock_done'] ?? 0) && $data['status'] === 'Đã nhận' && ($data['items'] ?? '') !== ($old['items'] ?? '')) {
                    return 'Đơn đã nhận hàng (đã có phiếu nhập kho), không sửa sản phẩm được. Nhập thêm bằng đơn mua mới hoặc phiếu điều chỉnh.';
                }
                if (($warn = OrderDup::checkPo($data, $old)) !== null) {
                    return $warn;
                }
                if (($warn = self::poPriceCheck($data, $old)) !== null) {
                    return $warn;
                }
                break;
            case 'stock_moves':
                $q = abs((float) ($data['qty'] ?? 0));
                if ($q == 0) {
                    return 'Số lượng phải khác 0.';
                }
                $data['qty'] = match ($data['kind'] ?? 'Nhập') { 'Xuất' => -$q, 'Nhập' => $q, default => (float) $data['qty'] };
                // Phiếu nhập lô đã hết hạn / sắp hết hạn (< 30 ngày) => nhắc 1 lần (thường gõ nhầm năm, hoặc nhận nhầm lô cũ)
                $exp = (string) ($data['expiry'] ?? '');
                if (!$old && ($_POST['e'] ?? '') === 'stock_moves' && $data['qty'] > 0 && $exp !== '' && ($days = (int) floor((strtotime($exp) - strtotime(date('Y-m-d'))) / 86400)) < 30) {
                    $k = 'exp|' . ($data['product_id'] ?? '') . '|' . $exp;
                    if (($_SESSION['ka_exp_ok'] ?? '') !== $k) {
                        $_SESSION['ka_exp_ok'] = $k;
                        return 'Hạn sử dụng ' . date('d/m/Y', strtotime($exp)) . ($days < 0 ? ' đã qua ' . num(-$days) . ' ngày' : ' chỉ còn ' . num($days) . ' ngày') . '. Kiểm tra lại ngày / năm trên bao bì; nếu đúng là lô cận date, bấm Lưu thêm lần nữa.';
                    }
                    unset($_SESSION['ka_exp_ok']); self::skip('nhập lô hết hạn / cận date');
                }
                // Phiếu xuất tay vượt tồn của kho => nhắc 1 lần (tồn âm làm sai giá trị kho, đề xuất nhập hàng)
                if (!$old && ($_POST['e'] ?? '') === 'stock_moves' && $data['qty'] < 0 && (int) ($data['product_id'] ?? 0) > 0) {
                    $wh = (int) ($data['warehouse_id'] ?? 0);
                    $have = Records::scalar('SELECT COALESCE(SUM(qty), 0) FROM ka_stock_moves WHERE product_id = ?' . ($wh ? ' AND warehouse_id = ?' : ''), $wh ? [(int) $data['product_id'], $wh] : [(int) $data['product_id']]);
                    if ($have + $data['qty'] < 0) {
                        $k = 'sm|' . $data['product_id'] . '|' . $wh . '|' . $data['qty'];
                        if (($_SESSION['ka_neg_stock_ok'] ?? '') !== $k) {
                            $_SESSION['ka_neg_stock_ok'] = $k;
                            $whName = $wh ? (Records::options('warehouses')[$wh] ?? 'Kho') : 'Tất cả kho';
                            return $whName . ' chỉ còn ' . num($have) . ', xuất ' . num(-$data['qty']) . ' sẽ làm tồn âm ' . num($have + $data['qty']) . '. Kiểm tra lại số lượng / kho; nếu đúng (hàng thực tế có nhưng chưa nhập phiếu), bấm Lưu thêm lần nữa.';
                        }
                        unset($_SESSION['ka_neg_stock_ok']); self::skip('xuất kho vượt tồn');
                    }
                }
                break;
            case 'approvals':
                // Đã duyệt / từ chối rồi thì khoá nội dung chính: kẻo duyệt 1 triệu xong sửa thành 50 triệu vẫn là "Đã duyệt"
                if ($old && in_array($old['status'] ?? '', ['Đã duyệt', 'Từ chối'], true)) {
                    foreach (['title', 'kind', 'amount', 'approver', 'leave_from', 'leave_to', 'description'] as $lk) {
                        if (array_key_exists($lk, $data) && (string) ($data[$lk] ?? '') !== (string) ($old[$lk] ?? '')) {
                            return 'Đề xuất ' . mb_strtolower((string) $old['status']) . ' rồi nên không sửa nội dung được. Tạo đề xuất mới, hoặc nhờ người duyệt chuyển về "Chờ duyệt" trước.';
                        }
                    }
                }
                if ($err = Leave::prepare($data)) {
                    return $err;
                }
                if ($err = Payroll::checkAdvance($data, $old)) {
                    return $err;
                }
                // Khoản chi chưa chọn người duyệt: trong hạn mức => CFO, vượt => CEO
                if (!$old && empty($data['approver']) && Finance::isPayment($data) && (int) ($data['amount'] ?? 0) > 0) {
                    $data['approver'] = Finance::route((int) $data['amount']);
                }
                break;
            case 'ecom_settlements':
                if (!empty($data['period_from']) && !empty($data['period_to']) && $data['period_to'] < $data['period_from']) {
                    return '"Đến ngày" phải sau "Từ ngày".';
                }
                // Bỏ trống doanh thu: tự cộng đơn đã đồng bộ của sàn trong kỳ (trừ đơn huỷ / chưa thanh toán)
                if (($data['expected'] ?? null) === null && !empty($data['period_from']) && !empty($data['period_to'])) {
                    $data['expected'] = Finance::platformRevenue((string) $data['platform'], (string) $data['period_from'], (string) $data['period_to']);
                }
                // Đã nhập tiền thực nhận mà còn "Chờ đối soát" => tự xếp Khớp / Lệch (lệch dưới 1.000đ coi như khớp)
                if (($data['received'] ?? null) !== null && ($data['status'] ?? 'Chờ đối soát') === 'Chờ đối soát' && $data['expected'] !== null) {
                    $diff = (int) $data['received'] - ((int) $data['expected'] - (int) ($data['fees'] ?? 0));
                    $data['status'] = abs($diff) < 1000 ? 'Khớp' : 'Lệch cần xử lý';
                }
                break;
            case 'projects':
                if (($data['status'] ?? '') === 'Hoàn thành') {
                    $data['progress'] = 100;
                }
                break;
            case 'contents':
                // Chuyển "Đã đăng" mà chưa dán link bài => không đối chiếu được lượt xem / đơn, nhắc 1 lần
                if ($old && ($_POST['e'] ?? '') === 'contents' && ($data['stage'] ?? '') === 'Đã đăng' && ($old['stage'] ?? '') !== 'Đã đăng' && trim((string) ($data['link'] ?? '')) === '') {
                    $k = 'ctlink|' . (int) ($old['id'] ?? 0) . '|' . ($data['title'] ?? '');
                    if (($_SESSION['ka_ct_ok'] ?? '') !== $k) {
                        $_SESSION['ka_ct_ok'] = $k;
                        return 'Nội dung chuyển "Đã đăng" nhưng chưa có Link bài đăng: sau này không mở lại được bài để cập nhật lượt xem / đơn. Dán link bài; nếu chưa có link, bấm Lưu thêm lần nữa.';
                    }
                    unset($_SESSION['ka_ct_ok']); self::skip('nội dung đã đăng chưa có link');
                }
                break;
            case 'kol_bookings':
                if (($_POST['e'] ?? '') !== 'kol_bookings') {
                    break;
                }
                // Chuyển "Hoàn thành" mà chưa nhập số đơn / doanh thu => hiệu quả KOL và hoa hồng sẽ tính sai, nhắc 1 lần
                if (($data['status'] ?? '') === 'Hoàn thành' && ($old['status'] ?? '') !== 'Hoàn thành' && empty($data['revenue']) && empty($data['orders'])) {
                    $k = 'kolres|' . (int) ($old['id'] ?? 0) . '|' . ($data['title'] ?? '');
                    if (($_SESSION['ka_kol_ok'] ?? '') !== $k) {
                        $_SESSION['ka_kol_ok'] = $k;
                        return 'Buổi này chưa có Số đơn / Doanh thu: báo cáo hiệu quả KOL và hoa hồng phải trả sẽ tính bằng 0. Nhập số liệu buổi live; nếu đúng là không ra đơn, bấm Lưu thêm lần nữa.';
                    }
                    unset($_SESSION['ka_kol_ok']); self::skip('booking hoàn thành chưa có số đơn / doanh thu');
                }
                // Cùng KOL đã có buổi khác trong vòng 2 giờ => trùng lịch, nhắc 1 lần
                if (!empty($data['kol_id']) && !empty($data['air_at']) && ($data['status'] ?? '') !== 'Đã huỷ') {
                    $t = strtotime((string) $data['air_at']);
                    $c = Records::query("SELECT title, air_at FROM ka_kol_bookings WHERE kol_id = ? AND id <> ? AND status <> 'Đã huỷ' AND air_at > ? AND air_at < ? LIMIT 1",
                        [(int) $data['kol_id'], (int) ($old['id'] ?? 0), date('Y-m-d H:i:s', $t - 7200), date('Y-m-d H:i:s', $t + 7200)])[0] ?? null;
                    if ($c && (!$old || (string) $old['air_at'] !== date('Y-m-d H:i:s', $t) || (int) $old['kol_id'] !== (int) $data['kol_id'])) {
                        $k = 'kolclash|' . (int) $data['kol_id'] . '|' . $t;
                        if (($_SESSION['ka_kol_ok'] ?? '') !== $k) {
                            $_SESSION['ka_kol_ok'] = $k;
                            return 'KOL này đã có buổi "' . $c['title'] . '" lúc ' . date('H:i d/m', strtotime((string) $c['air_at'])) . ' (cách dưới 2 giờ). Kiểm tra lại giờ; nếu đúng là 2 buổi, bấm Lưu thêm lần nữa.';
                        }
                        unset($_SESSION['ka_kol_ok']); self::skip('trùng lịch KOL');
                    }
                }
                break;
            case 'goals': // hiện đạt ≥ chỉ tiêu => tự chuyển "Hoàn thành"
                if (array_key_exists('status', $data)) {
                    $data['status'] = self::goalStatus($data['target'] ?? null, $data['current'] ?? null, (string) ($data['status'] ?? ''));
                }
                break;
            case 'tasks':
                if (($data['status'] ?? '') === 'Hoàn thành') {
                    $data['progress'] = 100;
                }
                // Giao việc mới ở biểu mẫu mà hạn đã qua (thường gõ nhầm ngày / năm) => nhắc 1 lần
                $dl = (string) ($data['deadline'] ?? '');
                if (!$old && ($_POST['e'] ?? '') === 'tasks' && $dl !== '' && ($data['status'] ?? '') !== 'Hoàn thành' && strtotime($dl) < strtotime(date('Y-m-d 00:00:00'))) {
                    $k = 'tasks|' . $dl . '|' . ($data['title'] ?? '');
                    if (($_SESSION['ka_past_dl_ok'] ?? '') !== $k) {
                        $_SESSION['ka_past_dl_ok'] = $k;
                        return 'Hạn hoàn thành ' . date('H:i d/m/Y', strtotime($dl)) . ' đã qua, việc sẽ bị tính trễ hạn ngay khi tạo. Kiểm tra lại ngày / năm; nếu đúng (ghi lại việc cũ), bấm Lưu thêm lần nữa.';
                    }
                    unset($_SESSION['ka_past_dl_ok']); self::skip('hạn hoàn thành đã qua');
                }
                break;
        }
        return $data;
    }

    /** Ngày chứng từ (date_col) mới nhập sau hôm nay quá 2 ngày => nhắc 1 lần (báo cáo theo ngày sẽ lệch). */
    public static function futureDateCheck(array $d, array $data, ?array $old, ?int $now = null): ?string
    {
        $col = (string) ($d['date_col'] ?? '');
        if (!in_array($d['key'] ?? '', ['orders', 'purchase_orders', 'transactions', 'stock_moves'], true) || $col === '' || empty($data[$col])) {
            return null;
        }
        $v = substr((string) $data[$col], 0, 10);
        if ($v === substr((string) ($old[$col] ?? ''), 0, 10) || strtotime($v) <= strtotime(date('Y-m-d', $now ?? time())) + 2 * 86400) {
            return null;
        }
        $k = $d['key'] . '|' . $col . '|' . $v;
        if (($_SESSION['ka_future_ok'] ?? '') === $k) {
            unset($_SESSION['ka_future_ok']); self::skip('ngày chứng từ ở tương lai');
            return null;
        }
        $_SESSION['ka_future_ok'] = $k;
        return ($d['fields'][$col]['label'] ?? 'Ngày') . ' ' . date('d/m/Y', strtotime($v)) . ' còn ở tương lai, có thể gõ nhầm ngày / năm (báo cáo doanh thu, sổ quỹ theo ngày sẽ lệch). Kiểm tra lại; nếu đúng, bấm Lưu thêm lần nữa.';
    }

    /** Phiếu thu / chi nhập tay lớn gấp 10 lần phiếu lớn nhất cùng loại + khoản mục trong 180 ngày (≥ 5 phiếu) => nghi gõ thừa số 0, nhắc 1 lần. */
    public static function amountCheck(array $data, ?array $old): ?string
    {
        $amt = (float) ($data['amount'] ?? 0);
        if (($_POST['e'] ?? '') !== 'transactions' || $amt <= 0 || ($old && (float) ($old['amount'] ?? 0) === $amt) || empty($data['category'])) {
            return null;
        }
        $r = Records::query("SELECT COUNT(*) n, MAX(amount) mx FROM ka_transactions WHERE kind = ? AND category = ? AND status <> 'Đã huỷ' AND tx_date >= ? AND id <> ?",
            [(string) ($data['kind'] ?? ''), (string) $data['category'], date('Y-m-d', time() - 180 * 86400), (int) ($old['id'] ?? 0)])[0] ?? null;
        if (!$r || (int) $r['n'] < 5 || $amt < 10 * (float) $r['mx']) {
            return null;
        }
        $k = 'amt|' . $data['category'] . '|' . $amt;
        if (($_SESSION['ka_amt_ok'] ?? '') === $k) {
            unset($_SESSION['ka_amt_ok']); self::skip('số tiền lớn bất thường');
            return null;
        }
        $_SESSION['ka_amt_ok'] = $k;
        return 'Số tiền ' . vnd($amt) . ' lớn gấp ' . num($amt / max(1, (float) $r['mx']), 0) . ' lần phiếu ' . mb_strtolower((string) ($data['kind'] ?? '')) . ' "' . $data['category'] . '" lớn nhất 6 tháng qua (' . vnd((float) $r['mx']) . '). Có thể gõ thừa số 0; nếu đúng, bấm Lưu thêm lần nữa.';
    }

    /** Đơn bán ở biểu mẫu: đơn giá ≥ 3 lần giá bán lẻ của sản phẩm => nghi gõ thừa số 0, nhắc 1 lần. */
    public static function orderPriceCheck(array $data, ?array $old): ?string
    {
        if (($_POST['e'] ?? '') !== 'orders' || ($old && (string) ($old['items'] ?? '') === (string) ($data['items'] ?? ''))) {
            return null;
        }
        $bad = [];
        foreach (json_decode((string) ($data['items'] ?? ''), true) ?: [] as $i) {
            $pid = (int) ($i['product_id'] ?? 0);
            $price = (float) ($i['price'] ?? 0);
            $retail = $pid > 0 ? (float) Records::scalar('SELECT COALESCE(price, 0) FROM ka_products WHERE id = ?', [$pid]) : 0.0;
            if ($retail > 0 && $price >= 3 * $retail) {
                $bad[] = (Records::options('products')[$pid] ?? ('#' . $pid)) . ': ' . vnd($price) . ' (giá lẻ ' . vnd($retail) . ')';
            }
        }
        if (!$bad) {
            return null;
        }
        $k = md5((string) ($data['items'] ?? ''));
        if (($_SESSION['ka_order_price_ok'] ?? '') === $k) {
            unset($_SESSION['ka_order_price_ok']); self::skip('đơn giá gấp 3 lần giá bán lẻ');
            return null;
        }
        $_SESSION['ka_order_price_ok'] = $k;
        return 'Đơn giá cao gấp từ 3 lần giá bán lẻ: ' . implode('; ', array_slice($bad, 0, 3)) . '. Có thể gõ thừa số 0; nếu đúng (giá combo / thùng), bấm Lưu thêm lần nữa.';
    }

    /** Đơn mua NCC: đơn giá lệch ≥ 3 lần giá mua lần trước (hoặc giá vốn) => nghi gõ thừa / thiếu số 0, nhắc 1 lần. */
    public static function poPriceCheck(array $data, ?array $old): ?string
    {
        if (($_POST['e'] ?? '') !== 'purchase_orders' || ($old && (string) ($old['items'] ?? '') === (string) ($data['items'] ?? ''))) {
            return null;
        }
        $bad = [];
        foreach (json_decode((string) ($data['items'] ?? ''), true) ?: [] as $i) {
            $pid = (int) ($i['product_id'] ?? 0);
            $price = (float) ($i['price'] ?? 0);
            if ($pid <= 0 || $price <= 0) {
                continue;
            }
            $ref = 0.0;
            $src = 'giá mua lần trước';
            foreach (Records::query("SELECT items FROM ka_purchase_orders WHERE status <> 'Đã huỷ' AND id <> ? AND items LIKE ? ORDER BY order_date DESC, id DESC LIMIT 5", [(int) ($old['id'] ?? 0), '%' . $pid . '%']) as $po) {
                foreach (json_decode((string) $po['items'], true) ?: [] as $x) {
                    if ((int) ($x['product_id'] ?? 0) === $pid && (float) ($x['price'] ?? 0) > 0) {
                        $ref = (float) $x['price'];
                        break 2;
                    }
                }
            }
            if ($ref <= 0) {
                $ref = (float) Records::scalar('SELECT COALESCE(cost, 0) FROM ka_products WHERE id = ?', [$pid]);
                $src = 'giá vốn';
            }
            if ($ref > 0 && ($price >= 3 * $ref || $price * 3 <= $ref)) {
                $bad[] = (Records::options('products')[$pid] ?? ('#' . $pid)) . ': ' . vnd($price) . ' (' . $src . ' ' . vnd($ref) . ')';
            }
        }
        if (!$bad) {
            return null;
        }
        $k = md5((string) ($data['items'] ?? ''));
        if (($_SESSION['ka_po_price_ok'] ?? '') === $k) {
            unset($_SESSION['ka_po_price_ok']); self::skip('đơn giá mua lệch nhiều so với lần trước');
            return null;
        }
        $_SESSION['ka_po_price_ok'] = $k;
        return 'Đơn giá lệch nhiều so với trước: ' . implode('; ', array_slice($bad, 0, 3)) . '. Có thể gõ thừa / thiếu số 0; nếu đúng (NCC đổi giá), bấm Lưu thêm lần nữa.';
    }

    /** Số điện thoại (ô kiểu phone) mới nhập phải có 9–11 chữ số sau khi bỏ +84 / dấu cách, như nút Gọi / Zalo yêu cầu. */
    /** Mã vạch sản phẩm: trùng sản phẩm khác (quét nhầm hàng) hoặc EAN-13 / EAN-8 sai số kiểm tra (in bao bì lỗi) => nhắc 1 lần. */
    public static function barcodeCheck(array $data, ?array $old): ?string
    {
        $bc = preg_replace('/\s+/', '', (string) ($data['barcode'] ?? ''));
        if ($bc === '' || $bc === preg_replace('/\s+/', '', (string) ($old['barcode'] ?? ''))) {
            unset($_SESSION['ka_bc_ok']);
            return null;
        }
        $msg = null;
        $dup = Records::query("SELECT sku, name FROM ka_products WHERE id <> ? AND REPLACE(barcode, ' ', '') = ? LIMIT 1", [(int) ($old['id'] ?? 0), $bc])[0] ?? null;
        if ($dup) {
            $msg = 'Mã vạch ' . $bc . ' đã gắn cho sản phẩm ' . $dup['sku'] . ' "' . $dup['name'] . '" (quét mã sẽ ra nhầm hàng).';
        } elseif (preg_match('/^\d{8}$|^\d{13}$/', $bc)) {
            $d = array_map('intval', str_split($bc));
            $chk = array_pop($d);
            $sum = 0;
            foreach (array_reverse($d) as $i => $x) {
                $sum += $x * ($i % 2 === 0 ? 3 : 1);
            }
            if ((10 - $sum % 10) % 10 !== $chk) {
                $msg = 'Mã vạch ' . $bc . ' sai số kiểm tra (số cuối phải là ' . ((10 - $sum % 10) % 10) . '), có thể gõ nhầm 1 số.';
            }
        }
        if ($msg === null) {
            unset($_SESSION['ka_bc_ok']);
            return null;
        }
        if (($_SESSION['ka_bc_ok'] ?? '') === $bc) {
            unset($_SESSION['ka_bc_ok']);
            self::skip($dup ? 'mã vạch trùng sản phẩm khác' : 'mã vạch sai số kiểm tra');
            return null;
        }
        $_SESSION['ka_bc_ok'] = $bc;
        return $msg . ' Nếu đúng, bấm Lưu thêm lần nữa.';
    }

    /** Mã SKU / SKU TikTok / SKU Shopee của sản phẩm trùng mã của sản phẩm khác => đơn sàn, tồn kho, giá vốn khớp nhầm hàng. Nhắc 1 lần. */
    public static function skuMapCheck(array $data, ?array $old): ?string
    {
        $labels = ['sku' => 'Mã SKU', 'tiktok_sku' => 'SKU TikTok', 'shopee_sku' => 'SKU Shopee'];
        foreach ($labels as $col => $lb) {
            $v = mb_strtolower(trim((string) ($data[$col] ?? '')));
            if ($v === '' || $v === mb_strtolower(trim((string) ($old[$col] ?? '')))) {
                continue;
            }
            $dup = Records::query('SELECT sku, name FROM ka_products WHERE id <> ? AND (LOWER(TRIM(sku)) = ? OR LOWER(TRIM(tiktok_sku)) = ? OR LOWER(TRIM(shopee_sku)) = ?) LIMIT 1',
                [(int) ($old['id'] ?? 0), $v, $v, $v])[0] ?? null;
            if (!$dup) {
                continue;
            }
            $sig = $col . ':' . $v;
            if (($_SESSION['ka_skumap_ok'] ?? '') === $sig) {
                unset($_SESSION['ka_skumap_ok']);
                self::skip('mã SKU trùng sản phẩm khác');
                return null;
            }
            $_SESSION['ka_skumap_ok'] = $sig;
            return $lb . ' "' . trim((string) $data[$col]) . '" đang là mã của sản phẩm ' . $dup['sku'] . ' "' . $dup['name'] . '": đơn TikTok / Shopee, tồn kho, giá vốn sẽ khớp nhầm hàng. Nếu đúng, bấm Lưu thêm lần nữa.';
        }
        return null;
    }

    public static function phoneCheck(array $d, array $data, ?array $old): ?string
    {
        foreach ($d['fields'] as $name => $f) {
            if (($f['type'] ?? '') !== 'phone' || !array_key_exists($name, $data)) {
                continue;
            }
            $raw = trim((string) $data[$name]);
            if ($raw === '' || $raw === trim((string) ($old[$name] ?? ''))) {
                continue;
            }
            $dg = (string) preg_replace('/\D/', '', $raw);
            if (str_starts_with($dg, '84') && strlen($dg) >= 11) {
                $dg = '0' . substr($dg, 2);
            }
            if (strlen($dg) >= 9 && strlen($dg) <= 11) {
                continue;
            }
            $key = $d['key'] . '|' . $name . '|' . $raw;
            if (($_SESSION['ka_phone_ok'] ?? '') === $key) {
                unset($_SESSION['ka_phone_ok']); self::skip('số điện thoại sai');
                continue;
            }
            $_SESSION['ka_phone_ok'] = $key;
            return $f['label'] . ' "' . $raw . '" có ' . strlen($dg) . ' chữ số, có vẻ chưa đúng (số di động Việt Nam có 10 số, VD 0901 234 567; mỗi ô chỉ ghi 1 số). Nút Gọi / Zalo sẽ không chạy với số này. Nếu đúng, bấm Lưu thêm lần nữa.';
        }
        return null;
    }

    /** Hạn kỳ sau của việc lặp lại (luôn sau thời điểm $now). */
    public static function nextDeadline(string $repeat, ?string $deadline, int $now): ?string
    {
        $step = match ($repeat) { 'Hằng ngày', 'Ngày làm việc (T2–T6)' => '+1 day', 'Hằng tuần' => '+1 week', 'Hằng tháng' => '+1 month', default => null };
        if ($step === null) {
            return null;
        }
        $t = $deadline ? strtotime($deadline) : strtotime(date('Y-m-d 17:00:00', $now));
        $day = (int) date('j', $t);
        $i = 0;
        do {
            $t = strtotime($step, $t);
            if ($repeat === 'Hằng tháng' && (int) date('j', $t) !== $day) { // 31/1 + 1 tháng => cuối tháng 2, không nhảy sang 3/3
                $t = strtotime(date('Y-m-t H:i:s', strtotime('-1 month', strtotime(date('Y-m-01 H:i:s', $t)))));
            }
            while ($repeat === 'Ngày làm việc (T2–T6)' && (int) date('N', $t) >= 6) {
                $t = strtotime('+1 day', $t);
            }
        } while ($t <= $now && ++$i < 500);
        return date('Y-m-d H:i:s', $t);
    }

    /** Việc lặp lại vừa xong => tạo việc kỳ sau (cùng người, dự án, mô tả), không tạo trùng. */
    private static function repeatTask(array $t): void
    {
        $next = self::nextDeadline((string) ($t['repeat'] ?? ''), $t['deadline'] ?? null, time());
        if ($next === null) {
            return;
        }
        if ((int) Records::scalar('SELECT COUNT(*) FROM ka_tasks WHERE title = ? AND COALESCE(assignee, \'\') = ? AND deadline = ?', [$t['title'], (string) $t['assignee'], $next]) > 0) {
            return;
        }
        $in = [];
        foreach (['title', 'assignee', 'department_id', 'project_id', 'phase', 'priority', 'repeat', 'description'] as $c) {
            $in[$c] = (string) ($t[$c] ?? '');
        }
        [$nid] = Records::save('tasks', $in + ['deadline' => $next, 'status' => 'Cần làm', 'progress' => '0']);
        if ($nid && ($cl = Checklist::reset($t)) !== null) {
            Records::pdo()->prepare('UPDATE ka_tasks SET checklist = ? WHERE id = ?')->execute([$cl, (int) $nid]);
        }
    }

    public static function codePrefix(string $key, string $prefix, array $data): string
    {
        return match ($key) {
            'transactions' => ($data['kind'] ?? '') === 'Thu' ? 'PT' : 'PC',
            'stock_moves' => match ($data['kind'] ?? '') { 'Xuất' => 'PX', 'Điều chỉnh' => 'DC', default => 'PN' },
            default => $prefix,
        };
    }

    /** Tài khoản nhận tiền cho phiếu thu tự động (nút "Thu tiền" trên đơn chọn Tiền mặt / Ngân hàng / Ví sàn). */
    public static ?string $payAccount = null;

    public static function after(string $key, int $id, ?array $old, ?array $new): void
    {
        if (!$new) {
            return;
        }
        $me = Perm::me();
        $me['name'] = trim((string) ($me['name'] ?? '')) ?: 'Hệ thống'; // cron / đồng bộ chạy không có người đăng nhập => tin vẫn đọc được
        $link = url('ql', ['e' => $key, 'id' => $id]);
        switch ($key) {
            case 'employees': // nghỉ việc mà còn giữ tài sản công ty => nhắc quản lý thu hồi
                if (!$old) { // nhân viên mới => việc "Nhận việc" kèm các bước chuẩn
                    try {
                        Onboarding::start($id, $new);
                    } catch (Throwable) {
                    }
                }
                // Chuyển phòng ban ở hồ sơ => tài khoản đăng nhập chuyển theo (phòng chat, bảng giao việc); tài khoản đã xếp phòng khác riêng thì giữ.
                if ($old && !empty($new['username']) && (int) $old['department_id'] !== (int) $new['department_id'] && Perm::isManager()) {
                    $u = Users::find((string) $new['username']);
                    if ($u && in_array((int) $u['department_id'], [0, (int) $old['department_id']], true)) {
                        Users::update((int) $u['id'], ['department_id' => (int) $new['department_id'] ?: null]);
                    }
                }
                if (($new['status'] ?? '') === 'Nghỉ việc' && ($old['status'] ?? '') !== 'Nghỉ việc') {
                    if ($old) {
                        try {
                            Onboarding::leave($id, $new);
                        } catch (Throwable) {
                        }
                    }
                    $held = Records::query("SELECT name, code FROM ka_assets WHERE employee_id = ? AND status IN ('Đang dùng', 'Đang sửa')", [$id]);
                    if (!empty($new['username']) && ($cnt = Handover::counts((string) $new['username']))) {
                        $msg = $new['name'] . ' nghỉ việc, còn phụ trách ' . implode(', ', array_map(static fn ($k, $n) => num($n) . ' ' . mb_strtolower(Handover::KINDS[$k][0]), array_keys($cnt), $cnt)) . '. Bàn giao cho người khác.';
                        foreach (Records::query("SELECT username FROM users WHERE active = 1 AND level IN ('admin', 'manager')") as $u) {
                            Notify::send((string) $u['username'], 'users', $msg, $link . '#ban-giao');
                        }
                    }
                    if ($held) {
                        $msg = $new['name'] . ' nghỉ việc, còn giữ ' . count($held) . ' tài sản: ' . implode(', ', array_map(static fn ($a) => $a['name'] . ($a['code'] ? ' (' . $a['code'] . ')' : ''), array_slice($held, 0, 5))) . '. Thu hồi trước khi bàn giao.';
                        foreach (Records::query("SELECT username FROM users WHERE active = 1 AND level IN ('admin', 'manager')") as $u) {
                            Notify::send((string) $u['username'], 'package', $msg, url('ql', ['e' => 'assets', 'employee_id' => $id]));
                        }
                    }
                    $reports = (int) Records::scalar("SELECT COUNT(*) FROM ka_employees WHERE manager_id = ? AND (status IS NULL OR status <> 'Nghỉ việc')", [$id]);
                    if ($reports) {
                        $msg = $new['name'] . ' nghỉ việc, đang là quản lý trực tiếp của ' . $reports . ' nhân viên. Chọn quản lý mới cho họ.';
                        foreach (Records::query("SELECT username FROM users WHERE active = 1 AND level IN ('admin', 'manager')") as $u) {
                            Notify::send((string) $u['username'], 'users', $msg, url('ql', ['e' => 'employees', 'thieu' => 'qly_nghi']));
                        }
                    }
                }
                break;
            case 'candidates':
                // Nhận việc => cập nhật "Đã tuyển được" của vị trí; đủ số lượng => "Đã tuyển đủ"
                if (($old['stage'] ?? null) !== $new['stage'] || (int) ($old['recruitment_id'] ?? 0) !== (int) $new['recruitment_id']) {
                    foreach (array_unique(array_filter([(int) $new['recruitment_id'], (int) ($old['recruitment_id'] ?? 0)])) as $rid) {
                        Recruiting::recount($rid);
                    }
                }
                if ($new['owner'] && $new['owner'] !== $me['username'] && ($old['owner'] ?? null) !== $new['owner']) {
                    Notify::send($new['owner'], 'user-plus', $me['name'] . ' giao bạn phụ trách ứng viên ' . $new['name'], $link);
                }
                break;
            case 'transactions':
                if (($new['kind'] ?? '') === 'Chi' && ($new['status'] ?? '') === 'Đã ghi sổ' && substr((string) $new['tx_date'], 0, 7) === date('Y-m')) {
                    try {
                        Budget::alert((string) ($new['category'] ?? 'Khác'));
                    } catch (Throwable) {
                    }
                }
                break;
            case 'kpis':
                try {
                    KpiAuto::refresh($id);
                } catch (Throwable) {
                }
                break;
            case 'game_redemptions':
                if ($old && $old['status'] !== $new['status']) {
                    if ($new['status'] === 'Đã huỷ (hoàn coin)') {
                        Game::refund((string) $new['username'], (int) $new['cost'], 'Hoàn KA COIN: huỷ đổi "' . $new['reward_name'] . '"', (int) $new['reward_id']);
                    }
                    if ($new['username'] && $new['username'] !== $me['username']) {
                        Notify::send((string) $new['username'], 'gift', 'Phiếu đổi "' . $new['reward_name'] . '": ' . $new['status'], url('khu-thu-gian') . '#cua-hang');
                    }
                }
                break;
            case 'tasks':
                if ($new['assignee'] && $new['assignee'] !== $me['username'] && ($old['assignee'] ?? null) !== $new['assignee']) {
                    Notify::send($new['assignee'], 'assign', $me['name'] . ' giao việc cho bạn: "' . $new['title'] . '"'
                        . ($new['deadline'] ? ' · hạn ' . date('d/m H:i', strtotime($new['deadline'])) : ''), $link);
                    try {
                        $away = Leave::on((string) $new['assignee'], date('Y-m-d')) ?? ($new['deadline'] ? Leave::on((string) $new['assignee'], substr((string) $new['deadline'], 0, 10)) : null);
                        if ($away && $me['username'] !== '') {
                            Notify::send($me['username'], 'clock', $away['name'] . ' nghỉ phép ' . date('d/m', strtotime($away['from'])) . '–' . date('d/m', strtotime($away['to'])) . ': việc "' . $new['title'] . '" có thể chậm, cân nhắc giao người khác.', $link);
                        }
                    } catch (Throwable) {
                    }
                }
                $selfDone = $old && WorkKpi::selfDone($old, $new);
                if ($old && !WorkKpi::$busy && !$selfDone && $old['status'] !== $new['status'] && $new['created_by'] && $new['created_by'] !== $me['username']) {
                    Notify::send($new['created_by'], 'tasks', $me['name'] . ' cập nhật "' . $new['title'] . '": ' . $new['status'], $link);
                }
                // Người giao / quản lý duyệt hoặc trả lại việc => báo người làm
                if ($old && !WorkKpi::$busy && $old['status'] !== $new['status'] && $new['assignee'] && $new['assignee'] !== $me['username'] && ($old['assignee'] ?? null) === $new['assignee']) {
                    $msg = match (true) {
                        $old['status'] === 'Chờ duyệt' && $new['status'] === 'Hoàn thành' => $me['name'] . ' đã duyệt xong "' . $new['title'] . '". Cảm ơn bạn!',
                        $old['status'] === 'Chờ duyệt' => $me['name'] . ' trả lại "' . $new['title'] . '" (' . $new['status'] . '), xem ghi chú / bình luận để sửa tiếp.',
                        default => $me['name'] . ' đổi "' . $new['title'] . '" sang ' . $new['status'] . '.',
                    };
                    Notify::send($new['assignee'], 'tasks', $msg, $link);
                }
                foreach (array_unique(array_filter([(int) ($old['project_id'] ?? 0), (int) $new['project_id']])) as $pid) {
                    self::projectProgress($pid);
                }
                if ($old) {
                    WorkKpi::taskChanged($old, $new);
                    if ($selfDone && !WorkKpi::$busy) {
                        WorkKpi::autoReport($new);
                    }
                }
                // Việc lặp lại chỉ tạo kỳ sau 1 lần: bị yêu cầu làm lại rồi hoàn thành lần nữa thì không tạo thêm
                if ($old && $old['status'] !== 'Hoàn thành' && $new['status'] === 'Hoàn thành' && WorkKpi::reports('task', $id) <= ($selfDone ? 1 : 0)) {
                    self::repeatTask($new);
                }
                break;
            case 'events': // mời người tham dự + báo khi đổi giờ (chỉ lịch chưa diễn ra)
                if (!$new['start_at'] || strtotime((string) $new['start_at']) < time()) {
                    break;
                }
                $when = date('H:i d/m', strtotime((string) $new['start_at'])) . ($new['location'] ? ' tại ' . $new['location'] : '');
                $now = Upcoming::attendees((string) $new['attendees']);
                $before = $old ? Upcoming::attendees((string) $old['attendees']) : [];
                $moved = $old && substr((string) $old['start_at'], 0, 16) !== substr((string) $new['start_at'], 0, 16);
                $away = [];
                $off = null;
                foreach ($now as $u) {
                    if ($u === $me['username'] || $u === $new['created_by']) {
                        continue;
                    }
                    if (!in_array($u, $before, true)) {
                        Notify::send($u, 'calendar', $me['name'] . ' mời bạn: "' . $new['title'] . '" lúc ' . $when . '.', $link);
                    } elseif ($moved) {
                        Notify::send($u, 'calendar', '"' . $new['title'] . '" đổi sang ' . $when . '.', $link);
                    } else {
                        continue;
                    }
                    if (!isset($off)) {
                        $day = substr((string) $new['start_at'], 0, 10);
                        try {
                            $off = array_column(Leave::between($day, $day, true), 'name', 'user');
                        } catch (Throwable) {
                            $off = [];
                        }
                    }
                    if (isset($off[$u])) {
                        $away[] = $off[$u];
                    }
                }
                if ($away && $me['username'] !== '') {
                    Notify::send($me['username'], 'clock', implode(', ', array_slice($away, 0, 5)) . (count($away) > 5 ? ' và ' . (count($away) - 5) . ' người khác' : '') . ' nghỉ phép ngày ' . date('d/m', strtotime((string) $new['start_at'])) . ': cân nhắc đổi lịch "' . $new['title'] . '".', $link);
                }
                break;
            case 'work_reports':
                if (!$old) {
                    $to = $new['receiver'] ? [$new['receiver']] : array_column(array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin'), 'username');
                    foreach ($to as $u) {
                        if ($u !== $me['username']) {
                            Notify::send($u, 'file', $me['name'] . ' gửi ' . mb_strtolower((string) $new['kind']) . ': "' . $new['title'] . '"'
                                . ($new['due_date'] ? ' · cần xử lý trước ' . date('d/m', strtotime($new['due_date'])) : ''), $link);
                        }
                    }
                } elseif ($old['status'] !== $new['status'] && $new['created_by'] && $new['created_by'] !== $me['username']) {
                    Notify::send($new['created_by'], 'file', $me['name'] . ' đã cập nhật báo cáo "' . $new['title'] . '": ' . $new['status'], $link);
                }
                break;
            case 'approvals':
                if (!$old) {
                    $to = $new['approver'] ? [$new['approver']] : array_column(array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin'), 'username');
                    foreach ($to as $u) {
                        if ($u !== $me['username']) {
                            $lv = ($new['kind'] ?? '') === Leave::KIND && !empty($new['leave_from']) ? Leave::balance((string) $new['created_by'], (int) substr((string) $new['leave_from'], 0, 4)) : null;
                            Notify::send($u, 'shield', $me['name'] . ' gửi đề xuất cần duyệt: "' . $new['title'] . '"'
                                . ($new['amount'] ? ' · ' . vnd((float) $new['amount']) : '')
                                . ($lv ? ' · nghỉ ' . num((float) $new['leave_days']) . ' ngày (' . date('d/m', strtotime((string) $new['leave_from'])) . '–' . date('d/m', strtotime((string) ($new['leave_to'] ?: $new['leave_from']))) . '), còn ' . num($lv['left']) . '/' . num($lv['quota']) . ' ngày phép năm' : ''), $link);
                        }
                    }
                }
                break;
            case 'design_requests':
                if ($new['assignee'] && $new['assignee'] !== $me['username'] && ($old['assignee'] ?? null) !== $new['assignee']) {
                    Notify::send($new['assignee'], 'star', $me['name'] . ' gửi yêu cầu thiết kế: "' . $new['title'] . '"'
                        . ($new['deadline'] ? ' · hạn ' . date('d/m', strtotime($new['deadline'])) : ''), $link);
                }
                if ($old && $old['status'] !== $new['status'] && $new['created_by'] && $new['created_by'] !== $me['username']) {
                    Notify::send($new['created_by'], 'star', $me['name'] . ' cập nhật thiết kế "' . $new['title'] . '": ' . $new['status'], $link);
                }
                // Người yêu cầu / quản lý trả về "Cần chỉnh sửa" hoặc duyệt "Hoàn thành" => báo người thiết kế
                if ($old && $old['status'] !== $new['status'] && in_array($new['status'], ['Cần chỉnh sửa', 'Hoàn thành', 'Huỷ'], true)
                    && $new['assignee'] && $new['assignee'] !== $me['username'] && ($old['assignee'] ?? null) === $new['assignee']) {
                    Notify::send($new['assignee'], 'star', $me['name'] . ($new['status'] === 'Cần chỉnh sửa' ? ' trả về cần chỉnh sửa' : ($new['status'] === 'Hoàn thành' ? ' đã duyệt xong' : ' đã huỷ')) . ' thiết kế "' . $new['title'] . '"'
                        . ($new['status'] === 'Cần chỉnh sửa' ? ' · xem bình luận để sửa' : ''), $link . ($new['status'] === 'Cần chỉnh sửa' ? '#binh-luan' : ''));
                }
                break;
            case 'docs': // tài liệu được duyệt => báo người soạn / nhập
                if ($old && ($old['review'] ?? '') === 'Chờ duyệt' && ($new['review'] ?? '') === 'Đã duyệt' && $new['created_by'] && $new['created_by'] !== $me['username']) {
                    Notify::send((string) $new['created_by'], 'book', $me['name'] . ' đã duyệt tài liệu "' . $new['title'] . '". KA AI trả lời theo tài liệu này như thông tin chính thức.', $link);
                }
                break;
            case 'goals':
                // sửa nhanh 1 ô (hiện đạt) chỉ ghi ô đó => tự chuyển "Hoàn thành" ở đây
                if (($st = self::goalStatus($new['target'], $new['current'], (string) $new['status'])) !== $new['status']) {
                    Records::pdo()->prepare('UPDATE ka_goals SET status = ? WHERE id = ?')->execute([$st, $id]);
                    $new['status'] = $st;
                }
                self::goalReached($id, $new, $old['status'] ?? null);
                break;
            case 'projects': // giao người phụ trách mới => báo
                if ($new['status'] === 'Hoàn thành' && (float) $new['progress'] < 100) {
                    Records::pdo()->prepare('UPDATE ka_projects SET progress = 100 WHERE id = ?')->execute([$id]);
                }
                // no break
            case 'campaigns':
                // Đã chi chạm 80% / vượt ngân sách lần đầu => báo người phụ trách + quản trị (1 lần mỗi mốc)
                if ($key === 'campaigns' && (float) $new['budget'] > 0) {
                    $lvl = static fn (?array $r): int => !$r || (float) ($r['budget'] ?? 0) <= 0 ? 0 : ((float) $r['spend'] > (float) $r['budget'] ? 2 : ((float) $r['spend'] >= 0.8 * (float) $r['budget'] ? 1 : 0));
                    $was = $old && (float) ($old['budget'] ?? 0) === (float) $new['budget'] ? $lvl($old) : 0;
                    if (($cur = $lvl($new)) > $was) {
                        $pct = (int) round(100 * (float) $new['spend'] / (float) $new['budget']);
                        $msg = 'Chiến dịch "' . $new['name'] . '" ' . ($cur === 2 ? 'đã chi VƯỢT ngân sách' : 'đã chi ' . $pct . '% ngân sách') . ': ' . money_short((float) $new['spend']) . '/' . money_short((float) $new['budget'])
                            . ((float) $new['revenue'] > 0 && (float) $new['spend'] > 0 ? ' · ROAS ' . number_format((float) $new['revenue'] / (float) $new['spend'], 1, ',', '.') : '') . '. Xem lại hiệu quả trước khi chi tiếp.';
                        $to = array_unique(array_filter([(string) $new['owner'], ...array_column(array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin'), 'username')]));
                        foreach ($to as $u) {
                            if ($u !== $me['username']) {
                                Notify::send($u, 'megaphone', $msg, $link);
                            }
                        }
                    }
                }
                if ($new['owner'] && $new['owner'] !== $me['username'] && ($old['owner'] ?? null) !== $new['owner']) {
                    $isP = $key === 'projects';
                    $dl = $isP ? ($new['deadline'] ?? null) : ($new['end_date'] ?? null);
                    Notify::send($new['owner'], $isP ? 'layers' : 'megaphone', $me['name'] . ' giao anh/chị phụ trách ' . ($isP ? 'dự án' : 'chiến dịch') . ' "' . $new['name'] . '"'
                        . ($dl ? ' · ' . ($isP ? 'hạn ' : 'kết thúc ') . date('d/m', strtotime((string) $dl)) : ''), $isP ? url('du-an', ['id' => $id]) : $link);
                }
                break;
            case 'deals': // giao cơ hội cho người khác => báo; chốt hợp đồng => báo quản trị
                if ($new['owner'] && $new['owner'] !== $me['username'] && ($old['owner'] ?? null) !== $new['owner']) {
                    Notify::send((string) $new['owner'], 'target', $me['name'] . ' giao anh/chị cơ hội "' . $new['name'] . '"'
                        . ((float) $new['value'] > 0 ? ' · ' . money_short((float) $new['value']) : '') . ($new['expected_date'] ? ' · dự kiến chốt ' . date('d/m', strtotime((string) $new['expected_date'])) : ''), $link);
                }
                if ($old && $old['stage'] !== 'Chốt hợp đồng' && $new['stage'] === 'Chốt hợp đồng') {
                    $by = Users::names()[(string) $new['owner']] ?? $me['name'];
                    foreach (array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin') as $u) {
                        if ($u['username'] !== $me['username']) {
                            Notify::send($u['username'], 'target', $by . ' chốt hợp đồng "' . $new['name'] . '"' . ((float) $new['value'] > 0 ? ' · ' . money_short((float) $new['value']) : ''), $link);
                        }
                    }
                }
                break;
            case 'customers': // đổi nhân viên phụ trách => báo người nhận khách
                if ($old && $new['owner'] && $new['owner'] !== $me['username'] && ($old['owner'] ?? null) !== $new['owner']) {
                    Notify::send((string) $new['owner'], 'users', $me['name'] . ' chuyển khách "' . $new['name'] . '" cho anh/chị phụ trách' . (!empty($new['phone']) ? ' · ' . $new['phone'] : ''), $link);
                }
                break;
            case 'assets':
                // Giao tài sản cho nhân viên => người nhận biết (đối chiếu khi nghỉ việc); thu hồi => người giữ cũ biết
                $holder = static fn ($eid): ?string => $eid ? ((string) (Records::query('SELECT username FROM ka_employees WHERE id = ?', [(int) $eid])[0]['username'] ?? '') ?: null) : null;
                if ((int) ($old['employee_id'] ?? 0) !== (int) $new['employee_id']) {
                    $ts = '"' . $new['name'] . '"' . ($new['code'] ? ' (' . $new['code'] . ($new['serial'] ? ', serial ' . $new['serial'] : '') . ')' : '');
                    if (($to = $holder($new['employee_id'])) && $to !== $me['username']) {
                        Notify::send($to, 'package', $me['name'] . ' bàn giao tài sản ' . $ts . ' cho anh/chị giữ. Kiểm tra tình trạng; hỏng / mất báo quản lý ngay.', $link);
                    }
                    if (($from = $holder($old['employee_id'] ?? null)) && $from !== $me['username'] && $from !== ($to ?? null)) {
                        Notify::send($from, 'package', $me['name'] . ' đã ghi nhận thu hồi tài sản ' . $ts . ' từ anh/chị.', $link);
                    }
                }
                break;
            case 'recruitments':
                // Vị trí mới / chuyển "Chờ CEO duyệt" => quản trị (CEO) biết để duyệt; duyệt (mở nhận hồ sơ) hoặc tạm dừng => báo người phụ trách
                $rq = '"' . $new['position'] . '"' . ((int) $new['quantity'] > 0 ? ' (' . (int) $new['quantity'] . ' người' . ($new['salary_range'] ? ', ' . $new['salary_range'] : '') . ')' : '');
                if ($new['status'] === 'Chờ CEO duyệt' && (!$old || $old['status'] !== 'Chờ CEO duyệt')) {
                    foreach (array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin') as $u) {
                        if ($u['username'] !== $me['username']) {
                            Notify::send($u['username'], 'user-plus', $me['name'] . ' đề xuất tuyển ' . $rq . ', chờ anh/chị duyệt: chuyển "Đang nhận hồ sơ" để mở tuyển.', $link);
                        }
                    }
                } elseif ($old && $old['status'] === 'Chờ CEO duyệt' && $new['owner'] && $new['owner'] !== $me['username']) {
                    Notify::send((string) $new['owner'], 'user-plus', $me['name'] . ($new['status'] === 'Tạm dừng' ? ' tạm dừng đề xuất tuyển ' : ' đã duyệt tuyển ') . $rq
                        . ($new['status'] === 'Tạm dừng' ? '' : ': bắt đầu đăng tin, nhận hồ sơ' . ($new['deadline'] ? ' (hạn ' . date('d/m', strtotime((string) $new['deadline'])) . ')' : '')), $link);
                }
                break;
            case 'contents':
                // Gửi duyệt => quản trị biết (kèm lịch đăng); quản trị duyệt / trả về => báo người phụ trách
                // Nhân viên bấm "Gửi duyệt" ngay khi viết mới cũng báo; kịch bản AI tự tạo hàng loạt thì không
                if ($old ? $old['stage'] !== $new['stage'] : ($_POST['e'] ?? '') === 'contents') {
                    $when = $new['publish_at'] ? ' · lịch đăng ' . date('H:i d/m', strtotime((string) $new['publish_at'])) : '';
                    if ($new['stage'] === 'Chờ duyệt') {
                        foreach (array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin') as $u) {
                            if ($u['username'] !== $me['username']) {
                                Notify::send($u['username'], 'video', $me['name'] . ' gửi duyệt nội dung "' . $new['title'] . '" (' . $new['channel'] . ')' . $when, $link);
                            }
                        }
                    } elseif ($old && $old['stage'] === 'Chờ duyệt') {
                        $ok = in_array($new['stage'], ['Đã lên lịch', 'Đã đăng'], true);
                        // Báo cả người phụ trách và người viết
                        foreach (array_diff(array_unique(array_filter([(string) $new['owner'], (string) $new['created_by']], static fn ($u) => isset(Users::names()[$u]))), [$me['username']]) as $u) {
                            Notify::send($u, 'video', $me['name'] . ($ok ? ' đã duyệt' : ' trả về "' . $new['stage'] . '"') . ' nội dung "' . $new['title'] . '"'
                                . ($ok ? $when : ' · xem bình luận để sửa'), $link . ($ok ? '' : '#binh-luan'));
                        }
                    }
                }
                break;
            case 'cskh_cases':
                $who = trim(($new['customer_name'] ? $new['customer_name'] . ', ' : '') . (string) $new['channel'], ', ');
                if ($new['assignee'] && $new['assignee'] !== $me['username'] && ($old['assignee'] ?? null) !== $new['assignee']) {
                    Notify::send((string) $new['assignee'], 'headset', $me['name'] . ' giao phiếu CSKH ' . $new['code'] . ' (' . $new['kind'] . '): "' . $new['title'] . '"' . ($who ? ' · ' . $who : '')
                        . ($new['due_date'] ? ' · hạn ' . date('d/m', strtotime((string) $new['due_date'])) : ''), $link);
                }
                // Khiếu nại / đánh giá xấu / đổi trả mới => quản trị biết sớm (dễ thành điểm shop thấp)
                if (!$old && in_array($new['kind'], ['Khiếu nại', 'Đánh giá xấu', 'Đổi trả / hoàn tiền'], true)) {
                    foreach (array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin') as $u) {
                        if (!in_array($u['username'], [$me['username'], $new['assignee']], true)) {
                            Notify::send($u['username'], 'headset', 'Có ' . mb_strtolower((string) $new['kind']) . ' mới ' . $new['code'] . ': "' . $new['title'] . '"' . ($who ? ' · ' . $who : ''), $link);
                        }
                    }
                }
                if ($old && !in_array($old['status'], ['Đã giải quyết', 'Đóng'], true) && $new['status'] === 'Đã giải quyết' && $new['created_by'] && $new['created_by'] !== $me['username']) {
                    Notify::send((string) $new['created_by'], 'headset', $me['name'] . ' đã giải quyết phiếu CSKH ' . $new['code'] . ': "' . $new['title'] . '"', $link);
                }
                break;
            case 'tickets':
                if ($new['assignee'] && $new['assignee'] !== $me['username'] && ($old['assignee'] ?? null) !== $new['assignee']) {
                    Notify::send($new['assignee'], 'headset', 'Yêu cầu hỗ trợ mới: "' . $new['title'] . '"', $link);
                }
                // Gửi mới mà chưa chọn người xử lý => báo quản trị để giao người
                if (!$old && !$new['assignee']) {
                    foreach (array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin') as $u) {
                        if ($u['username'] !== $me['username']) {
                            Notify::send($u['username'], 'headset', $me['name'] . ' gửi yêu cầu hỗ trợ (' . ($new['priority'] ?: 'Bình thường') . '): "' . $new['title'] . '" · chưa có người xử lý, bấm để giao', $link);
                        }
                    }
                }
                // Xử lý xong => báo người gửi
                if ($old && $old['status'] !== 'Đã xử lý' && $new['status'] === 'Đã xử lý' && $new['created_by'] && $new['created_by'] !== $me['username']) {
                    Notify::send((string) $new['created_by'], 'headset', $me['name'] . ' đã xử lý xong yêu cầu "' . $new['title'] . '"', $link);
                }
                break;
            case 'purchase_orders':
                self::purchaseStock($new);
                // Trả tiền NCC => tự ghi phiếu chi (phần chênh lệch so với lần trước)
                $delta = (int) $new['paid'] - (int) ($old['paid'] ?? 0);
                if ($delta > 0) {
                    $pdo = Records::pdo();
                    $pdo->prepare("INSERT INTO ka_transactions (tx_date, kind, category, amount, account, partner, status, note, created_by) VALUES (CURDATE(), 'Chi', 'Nhập hàng / nguyên liệu', ?, ?, ?, 'Đã ghi sổ', ?, ?)")
                        ->execute([$delta, self::$payAccount ?? 'Ngân hàng', Records::options('suppliers')[(int) $new['supplier_id']] ?? null, 'Trả tiền đơn mua ' . $new['code'] . ' (tự động)', $me['username']]);
                    $tid = (int) $pdo->lastInsertId();
                    $pdo->prepare('UPDATE ka_transactions SET code = ? WHERE id = ?')->execute(['PC' . date('ym') . '-' . str_pad((string) $tid, 4, '0', STR_PAD_LEFT), $tid]);
                }
                break;
            case 'orders':
                self::orderStock($new);
                // Thu tiền đơn hàng => tự ghi phiếu thu vào sổ Tài chính (phần chênh lệch so với lần trước)
                $delta = (int) $new['paid'] - (int) ($old['paid'] ?? 0);
                if ($delta > 0) {
                    $pdo = Records::pdo();
                    $pdo->prepare("INSERT INTO ka_transactions (tx_date, kind, category, amount, account, partner, customer_id, status, note, created_by) VALUES (CURDATE(), 'Thu', 'Bán hàng', ?, ?, ?, ?, 'Đã ghi sổ', ?, ?)")
                        ->execute([$delta, self::$payAccount ?? 'Ngân hàng', Records::options('customers')[(int) $new['customer_id']] ?? null, $new['customer_id'], 'Thu tiền đơn ' . $new['code'] . ' (tự động)', $me['username']]);
                    $tid = (int) $pdo->lastInsertId();
                    $pdo->prepare('UPDATE ka_transactions SET code = ? WHERE id = ?')->execute(['PT' . date('ym') . '-' . str_pad((string) $tid, 4, '0', STR_PAD_LEFT), $tid]);
                }
                break;
        }
        // Giao người phụ trách cho các phân hệ còn lại (tuyển dụng, kho, nội dung, đơn mua NCC, phiên live) => báo người nhận
        $assign = ['recruitments' => ['owner', 'đợt tuyển dụng'], 'warehouses' => ['manager', 'kho (thủ kho)'], 'contents' => ['owner', 'nội dung'],
            'purchase_orders' => ['owner', 'đơn mua NCC'], 'live_sessions' => ['host', 'phiên live (host)']];
        if (isset($assign[$key])) {
            [$f, $what] = $assign[$key];
            $lbl = (string) (Records::def($key)['label'] ?? 'id');
            $to = (string) ($new[$f] ?? '');
            if ($to !== '' && $to !== $me['username'] && (string) ($old[$f] ?? '') !== $to) {
                Notify::send($to, 'assign', $me['name'] . ' giao anh/chị phụ trách ' . $what . ' "' . ($new[$lbl] ?? ('#' . $id)) . '"', $link);
            }
        }
    }

    public static function deleted(string $key, ?array $row): void
    {
        // Xoá đơn => gỡ phiếu kho tự tạo (xuất + khách trả); khôi phục thì dựng lại theo số trên đơn
        if ($key === 'orders' && $row && $row['code']) {
            Records::pdo()->prepare("DELETE FROM ka_stock_moves WHERE ref_doc = ? AND (kind = 'Xuất' OR (kind = 'Nhập' AND code LIKE 'TH-%'))")->execute([$row['code']]);
        }
        if ($key === 'purchase_orders' && $row && $row['code']) {
            Records::pdo()->prepare("DELETE FROM ka_stock_moves WHERE ref_doc = ? AND (kind = 'Nhập' OR (kind = 'Xuất' AND code LIKE 'TN-%'))")->execute([$row['code']]);
        }
        if ($key === 'tasks' && $row && $row['project_id']) {
            self::projectProgress((int) $row['project_id']);
        }
    }

    /** Sau khi khôi phục từ Thùng rác: dựng lại phiếu xuất của đơn đã giao, tính lại tiến độ dự án. */
    public static function restored(string $key, int $id): void
    {
        $row = Records::find($key, $id);
        if (!$row) {
            return;
        }
        // Bản lưu trong Thùng rác còn cờ "đã xuất/nhập kho" trong khi phiếu kho đã bị gỡ => xoá cờ để dựng lại
        if ($key === 'orders' || $key === 'purchase_orders') {
            $t = $key === 'orders' ? 'ka_orders' : 'ka_purchase_orders';
            $kind = $key === 'orders' ? 'Xuất' : 'Nhập';
            if (!Records::scalar('SELECT COUNT(*) FROM ka_stock_moves WHERE ref_doc = ? AND kind = ?', [(string) $row['code'], $kind])) {
                Records::pdo()->prepare("UPDATE $t SET stock_done = 0 WHERE id = ?")->execute([$id]);
                $row['stock_done'] = 0;
            }
        }
        if ($key === 'orders') {
            self::orderStock($row);
        }
        if ($key === 'purchase_orders') {
            self::purchaseStock($row);
        }
        if ($key === 'tasks' && $row['project_id']) {
            self::projectProgress((int) $row['project_id']);
        }
    }

    /** Mục tiêu có chỉ tiêu > 0 và hiện đạt ≥ chỉ tiêu => "Hoàn thành" (trừ khi đang Tạm dừng). */
    public static function goalStatus(mixed $target, mixed $current, string $status): string
    {
        return (float) $target > 0 && $current !== null && $current !== '' && (float) $current >= (float) $target && $status !== 'Tạm dừng' ? 'Hoàn thành' : $status;
    }

    /** Mục tiêu vừa chuyển "Hoàn thành" => báo người phụ trách + quản trị (trừ người vừa cập nhật). */
    public static function goalReached(int $id, array $g, ?string $oldStatus): void
    {
        if ($g['status'] !== 'Hoàn thành' || $oldStatus === 'Hoàn thành') {
            return;
        }
        $me = (string) (Perm::me()['username'] ?? '');
        $to = array_unique(array_filter([(string) $g['owner'], ...array_column(array_filter(Users::all(true), static fn ($u) => $u['level'] === 'admin'), 'username')]));
        foreach ($to as $u) {
            if ($u !== $me) {
                Notify::send($u, 'target', 'Đạt mục tiêu chiến lược "' . $g['name'] . '"' . ((float) $g['target'] > 0 ? ': ' . num((float) $g['current']) . '/' . num((float) $g['target']) . ($g['metric'] ? ' ' . $g['metric'] : '') : ''), url('ql', ['e' => 'goals', 'id' => $id]));
            }
        }
    }

    /** Tiến độ dự án = trung bình tiến độ các việc thuộc dự án. */
    private static function projectProgress(int $pid): void
    {
        $rows = Records::query('SELECT status, progress FROM ka_tasks WHERE project_id = ?', [$pid]);
        if (!$rows) {
            return;
        }
        $sum = 0;
        foreach ($rows as $r) {
            $sum += $r['status'] === 'Hoàn thành' ? 100 : (float) $r['progress'];
        }
        $prog = round($sum / count($rows));
        $p = Records::query('SELECT name, owner, status, deadline FROM ka_projects WHERE id = ?', [$pid])[0] ?? null;
        if (!$p) {
            return;
        }
        // Trạng thái theo việc thật: có việc trễ hạn / quá hạn dự án => "Chậm tiến độ"; hết trễ => "Đúng tiến độ" (không đụng Lên kế hoạch / Tạm dừng / Hoàn thành)
        $st = (string) $p['status'];
        if (in_array($st, ['Đúng tiến độ', 'Chậm tiến độ'], true) && $prog < 100) {
            $late = (int) Records::scalar("SELECT COUNT(*) FROM ka_tasks WHERE project_id = ? AND status <> 'Hoàn thành' AND deadline IS NOT NULL AND deadline < ?", [$pid, date('Y-m-d H:i:s')])
                || ($p['deadline'] && $p['deadline'] < date('Y-m-d'));
            $st = $late ? 'Chậm tiến độ' : 'Đúng tiến độ';
        }
        Records::pdo()->prepare('UPDATE ka_projects SET progress = ?, status = ? WHERE id = ?')->execute([$prog, $st, $pid]);
        // Mọi việc đã xong mà dự án chưa đóng => nhắc người phụ trách chốt dự án
        if ($prog >= 100 && !in_array($st, ['Hoàn thành', 'Tạm dừng'], true) && $p['owner']) {
            Notify::send((string) $p['owner'], 'layers', 'Mọi việc của dự án "' . $p['name'] . '" đã xong. Kiểm tra kết quả rồi chuyển dự án "Hoàn thành".', url('du-an', ['id' => $pid]));
        }
    }

    /** Đơn mua "Đã nhận" => tự tạo phiếu nhập kho (một lần, đơn giá = giá mua, ghi NCC); huỷ / chuyển lại => gỡ phiếu nhập. */
    private static function purchaseStock(array $o): void
    {
        $pdo = Records::pdo();
        if ($o['status'] === 'Đã nhận' && !(int) $o['stock_done']) {
            $wh = $o['warehouse_id'] ?: ($pdo->query('SELECT MIN(id) FROM ka_warehouses')->fetchColumn() ?: null);
            $st = $pdo->prepare('INSERT INTO ka_stock_moves (code, move_date, kind, product_id, warehouse_id, qty, unit_cost, supplier_id, ref_doc, note, created_by) VALUES (?, ?, \'Nhập\', ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach (json_decode((string) $o['items'], true) ?: [] as $i) {
                $st->execute(['PN-' . $o['code'], date('Y-m-d'), $i['product_id'], $wh, abs((float) $i['qty']), $i['price'], $o['supplier_id'], $o['code'], 'Tự động từ đơn mua hàng', Perm::me()['username']]);
            }
            $pdo->prepare('UPDATE ka_purchase_orders SET stock_done = 1 WHERE id = ?')->execute([$o['id']]);
        } elseif ($o['status'] !== 'Đã nhận' && (int) $o['stock_done']) {
            $pdo->prepare("DELETE FROM ka_stock_moves WHERE ref_doc = ? AND (kind = 'Nhập' OR (kind = 'Xuất' AND code LIKE 'TN-%'))")->execute([$o['code']]);
            $pdo->prepare('UPDATE ka_purchase_orders SET stock_done = 0 WHERE id = ?')->execute([$o['id']]);
        }
    }

    /** Đơn "Đã giao" => tự tạo phiếu xuất kho (một lần); đơn huỷ => gỡ phiếu xuất. */
    private static function orderStock(array $o): void
    {
        $pdo = Records::pdo();
        if ($o['status'] === 'Đã giao' && !(int) $o['stock_done']) {
            $wh = $o['warehouse_id'] ?: ($pdo->query('SELECT MIN(id) FROM ka_warehouses')->fetchColumn() ?: null);
            $st = $pdo->prepare('INSERT INTO ka_stock_moves (code, move_date, kind, product_id, warehouse_id, qty, unit_cost, ref_doc, note, created_by) VALUES (?, ?, \'Xuất\', ?, ?, ?, ?, ?, ?, ?)');
            foreach (json_decode((string) $o['items'], true) ?: [] as $i) {
                $st->execute(['PX-' . $o['code'], date('Y-m-d'), $i['product_id'], $wh, -abs((float) $i['qty']), $i['price'], $o['code'], 'Tự động từ đơn hàng', Perm::me()['username']]);
            }
            $pdo->prepare('UPDATE ka_orders SET stock_done = 1 WHERE id = ?')->execute([$o['id']]);
        } elseif ($o['status'] === 'Đã huỷ' && (int) $o['stock_done']) {
            $pdo->prepare("DELETE FROM ka_stock_moves WHERE ref_doc = ? AND (kind = 'Xuất' OR (kind = 'Nhập' AND code LIKE 'TH-%'))")->execute([$o['code']]);
            $pdo->prepare('UPDATE ka_orders SET stock_done = 0 WHERE id = ?')->execute([$o['id']]);
        }
    }
}

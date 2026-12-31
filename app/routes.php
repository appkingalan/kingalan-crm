<?php
declare(strict_types=1);

/**
 * Các trang dữ liệu dùng chung (danh sách, thêm/sửa/xoá, bình luận, phê duyệt, tệp, tài khoản,
 * chat, thông báo). Được nạp từ public/index.php sau khi đã đăng nhập.
 * Biến có sẵn: $page, $method, $shared, $user.
 */

/** Chỉ cho quay về đường dẫn nội bộ. */
/** Duyệt / từ chối 1 đề xuất (đã kiểm quyền). Trả lý do không duyệt được hoặc null. */
function approval_decide(array $row, string $decision, ?string $note, array $user): ?string
{
    $id = (int) $row['id'];
    if ($decision === 'Đã duyệt' && ($why = Finance::blocks($row, $user['username']))) {
        return $why;
    }
    Records::pdo()->prepare('UPDATE ka_approvals SET status = ?, decision_note = ?, approver = COALESCE(approver, ?) WHERE id = ?')
        ->execute([$decision, $note, $user['username'], $id]);
    Records::log('sua', 'approvals', $id, $decision . ' đề xuất "' . $row['title'] . '"');
    Ideas::decided($id, $decision, $note);
    if ($decision === 'Đã duyệt' && $row['kind'] === Payroll::ADVANCE) {
        Payroll::advancePaid(Records::find('approvals', $id) ?? $row);
    }
    if ($row['created_by'] && $row['created_by'] !== $user['username']) {
        Notify::send($row['created_by'], 'shield', $user['name'] . ' ' . mb_strtolower($decision) . ' đề xuất "' . $row['title'] . '"', url('ql', ['e' => 'approvals', 'id' => $id]));
    }
    return null;
}

/** Người này có quyền duyệt đề xuất? Không ai (trừ quản trị) được tự duyệt đề xuất của chính mình. */
function approval_can(array $row, array $user): bool
{
    if (Perm::isAdmin()) {
        return true;
    }
    if (($row['created_by'] ?? null) === $user['username']) {
        return false;
    }
    return $row['approver'] === $user['username'] || (!$row['approver'] && Perm::isManager());
}

function safe_back(mixed $to, string $fallback): string
{
    return is_string($to) && preg_match('#^/(\?[^\s]*)?$#', $to) ? $to : $fallback;
}

function render_page(array $shared, string $title, string $active, string $content): never
{
    echo view('layout', $shared + ['title' => $title, 'active' => $active, 'content' => $content, 'bodyClass' => 'is-module is-dash']);
    exit;
}

function deny(array $shared, string $msg = 'Tài khoản của bạn chưa được cấp quyền vào mục này. Liên hệ quản trị để được cấp quyền.'): never
{
    http_response_code(403);
    render_page($shared, 'Không có quyền', '', view('records/denied', ['msg' => $msg]));
}

function invite_url(string $token): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'app.kingalan.com.vn') . url('kich-hoat', ['t' => $token]);
}

function json_out(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$recRoutes = ['tre-han-nhac', 'ql-doi-han-nhanh', 'viec-nhan-ban', 'kpi-api', 'kpi-tep', 'don-hoa-don', 'viec-buoc', 'chuyen-kho-luu', 'kh-goi', 'ql-duyet-nhieu', 'ql-loc', 'viec-doi-han', 'viec-nhac-het', 'viec-nhac', 'ql-lien-he', 'gia-cap-luu', 'ban-giao', 'bang-luong-luu', 'bang-luong-chot', 'bang-luong-mo', 'cham-cong-bam', 'cham-cong-sua', 'cham-cong-cai', 'cham-cong-wifi', 'cham-cong-csv', 'cong-no-ncc', 'don-van-don', 'don-mua-tra-hang', 'hh-ban-luu', 'don-tra-hang', 'don-buoc', 'ns-chinh-thuc', 'phep-nam', 'ngan-sach-luu', 'so-quy', 'so-quy-dau', 'gia-cu', 'cong-no-kh', 'bang-gia', 'in-don-mua', 'in-phieu', 'in-phieu-kho', 'in-phieu-luong', 'kiem-ke-in', 'don-mua-nhan', 'don-mua-tra', 'khach-trung-gop', 'sp-trung-gop', 'ncc-trung-gop', 'ql-keo', 'ql-nhap', 'ql-nhap-mau', 'ql-hang-loat', 'don-thu-tien', 'kiem-ke-luu', 'tim', 'tim-api', 'in-don', 'in-don-luu', 'thung-rac', 'thung-rac-khoi-phuc', 'nhat-ky', 'tai-khoan-moi', 'ql', 'ql-save', 'ql-delete', 'ql-comment', 'ql-duyet', 'ql-csv', 'tep', 'du-lieu', 'tai-khoan', 'tai-khoan-luu', 'tai-khoan-danh-sach',
    'chat-api', 'chat-file', 'thong-bao-doc', 'thong-bao-mo', 'y-tuong', 'y-tuong-luu', 'y-tuong-ai', 'y-tuong-gui', 'y-tuong-bao-cao', 'y-tuong-trang-thai', 'y-tuong-mau', 'y-tuong-nhanh', 'cl-muc-tieu', 'ai-api', 'tc-han-muc', 'bc-muc-tieu', 'tai-khoan-moi-all', 'ho-so', 'sp-tiktok', 'sp-shopee', 'gia-von-quy-cach', 'tri-thuc-nhap', 'agent-chay', 'agent-cskh', 'agent-chuoi', 'tt-viec', 'du-an-viec', 'giao-viec-api', 'thong-bao-api'];

/** Trả trang cho người dùng ngay, rồi chạy tiếp việc lâu (KA AI) ở nền. Máy chủ không có PHP-FPM => chạy luôn rồi mới chuyển trang. */
function redirect_then(string $to, callable $job): never
{
    @set_time_limit(300);
    ignore_user_abort(true);
    session_write_close();
    if (function_exists('fastcgi_finish_request')) {
        header('Location: ' . $to, true, 303);
        fastcgi_finish_request();
        try { $job(); } catch (Throwable $ex) { error_log('KA AI job: ' . $ex->getMessage()); }
        exit;
    }
    try { $job(); } catch (Throwable $ex) { error_log('KA AI job: ' . $ex->getMessage()); }
    header('Location: ' . $to, true, 303);
    exit;
}

// Tài khoản bị khoá giữa chừng => đăng xuất.
if (Users::pdo() && Perm::me()['active'] === 0) {
    Auth::logout();
    redirect(url('login'));
}
if (Users::pdo()) {
    Users::touch($user['username']);
}

// Chặn trang không có quyền.
if (!Perm::canPage($page)) {
    deny($shared);
}

if (!in_array($page, $recRoutes, true)) {
    return;
}

if (!Records::ready()) {
    render_page($shared, 'Chưa nối cơ sở dữ liệu', '', view('records/denied', ['msg' => 'Chưa kết nối được MySQL: ' . (Users::lastError() ?? 'kiểm tra DB_* trong file .env trên server.')]));
}

$e = (string) ($_GET['e'] ?? $_POST['e'] ?? '');
$def = $e !== '' ? Records::def($e) : null;
$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);

// POST nào cũng phải có mã chống giả mạo.
if ($method === 'POST' && !csrf_valid()) {
    if (in_array($page, ['giao-viec-api', 'thong-bao-api', 'kpi-api'], true) || $page === 'chat-api' || $page === 'ai-api' || $page === 'agent-cskh') {
        json_out(['error' => 'Phiên làm việc đã hết hạn, tải lại trang.'], 419);
    }
    flash('rec', 'bad|Phiên làm việc đã hết hạn, vui lòng thử lại.');
    redirect(safe_back($_POST['back'] ?? null, url('du-lieu')));
}
if ($method === 'POST' && in_array($page, ['ql-save', 'don-thu-tien', 'don-mua-tra', 'don-tra-hang', 'don-mua-tra-hang', 'chuyen-kho-luu', 'kiem-ke-luu', 'kh-goi', 'ql-comment'], true)) {
    dup_guard($page);
}

switch ($page) {
    // ------------------------------------------------------------ Danh mục dữ liệu
    case 'du-lieu':
        render_page($shared, 'Dữ liệu các phân hệ', '', view('records/hub', $shared));

    // ------------------------------------------------------------ Tìm nhanh toàn CRM (Ctrl+K)
    case 'tim-api':
        json_out(['q' => (string) ($_GET['q'] ?? ''), 'groups' => Search::run((string) ($_GET['q'] ?? ''), 4)]);

    // ------------------------------------------------------------ In hoá đơn / phiếu giao hàng
    case 'in-don':
        if (!Perm::can('orders')) {
            deny($shared);
        }
        $o = Records::find('orders', $id);
        if (!$o) {
            flash('rec', 'bad|Không tìm thấy đơn hàng.');
            redirect(url('ql', ['e' => 'orders']));
        }
        echo view('records/print-order', ['o' => $o, 'c' => $o['customer_id'] ? Records::find('customers', (int) $o['customer_id']) : null,
            'co' => OrderPrint::company(), 'mau' => in_array($_GET['mau'] ?? '', ['giao-hang', 'bao-gia'], true) ? (string) $_GET['mau'] : 'hoa-don', 'admin' => Perm::isAdmin()]);
        exit;

    case 'so-quy': // sổ quỹ theo tài khoản (Tiền mặt / Ngân hàng / Ví sàn), in / PDF
        if (!Perm::grants('tq-tai-chinh')) {
            deny($shared, 'Sổ quỹ chỉ dành cho bộ phận Tài chính.');
        }
        $qTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['den'] ?? '')) ? (string) $_GET['den'] : date('Y-m-d');
        $qFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['tu'] ?? '')) ? (string) $_GET['tu'] : date('Y-m-01', strtotime($qTo));
        if ($qFrom > $qTo) {
            [$qFrom, $qTo] = [$qTo, $qFrom];
        }
        $qAcc = in_array($_GET['tk'] ?? '', CashBook::ACCOUNTS, true) ? (string) $_GET['tk'] : '';
        Records::log('xem', 'transactions', 0, 'Xem sổ quỹ ' . ($qAcc ?: 'tất cả tài khoản') . ' ' . date('d/m/Y', strtotime($qFrom)) . ' – ' . date('d/m/Y', strtotime($qTo)));
        echo view('records/cashbook', ['co' => OrderPrint::company(), 'acc' => $qAcc, 'from' => $qFrom, 'to' => $qTo, 'book' => CashBook::book($qAcc, $qFrom, $qTo),
            'openings' => CashBook::openings(), 'canSet' => CashBook::canSet()]);
        exit;

    case 'don-buoc': // chuyển đơn hàng sang bước kế tiếp (Mới → Đã xác nhận → Đang giao → Đã giao)
        $bo = $id ? Records::find('orders', $id) : null;
        $bdef = Records::def('orders');
        if ($method !== 'POST' || !$bo || !Perm::can(Perm::of($bdef)) || !Perm::canEdit($bdef, $bo)) {
            deny($shared, 'Bạn không sửa được đơn này.');
        }
        $bTo = (string) ($_POST['to'] ?? '');
        $bErr = OrderFlow::advance($id, $bTo);
        flash('rec', $bErr ? 'bad|' . $bErr : 'ok|Đơn ' . $bo['code'] . ' đã chuyển "' . $bTo . '".');
        $bBack = (string) ($_POST['back'] ?? '');
        redirect(str_starts_with($bBack, '/') && !str_starts_with($bBack, '//') ? $bBack : url('ql', ['e' => 'orders', 'id' => $id]));

    case 'ns-chinh-thuc': // quản lý chuyển nhân sự thử việc sang chính thức
        $ne = $id ? Records::find('employees', $id) : null;
        if ($method !== 'POST' || !$ne || !Perm::can('employees') || !Perm::isManager()) {
            deny($shared, 'Chỉ quản lý có quyền Nhân sự chuyển chính thức được.');
        }
        if (($ne['status'] ?? '') !== 'Thử việc') {
            flash('rec', 'bad|' . $ne['name'] . ' không còn ở trạng thái Thử việc.');
        } elseif ($nErr = Records::setField('employees', $id, 'status', 'Chính thức', 'chuyển chính thức sau thử việc')) {
            flash('rec', 'bad|' . $nErr);
        } else {
            if (!empty($ne['username']) && $ne['username'] !== $user['username']) {
                Notify::send((string) $ne['username'], 'idcard', 'Chúc mừng bạn đã được chuyển nhân viên chính thức! (' . $user['name'] . ')', url('ho-so'));
            }
            flash('rec', 'ok|Đã chuyển ' . $ne['name'] . ' sang nhân viên chính thức.');
        }
        redirect(url('nhan-su') . '#moc-nhan-su');

    case 'phep-nam': // CEO đặt số ngày phép năm mỗi người
        if ($method !== 'POST' || !Perm::isAdmin()) {
            deny($shared, 'Chỉ CEO / quản trị đặt được phép năm.');
        }
        $pq = max(1, min(60, (int) ($_POST['quota'] ?? 12)));
        Records::log('sua', 'settings', 0, 'Phép năm mỗi người: ' . num(Leave::quota()) . ' → ' . $pq . ' ngày');
        Settings::set('leave_quota', (string) $pq);
        flash('rec', 'ok|Đã đặt phép năm ' . $pq . ' ngày mỗi người.');
        redirect(url('nhan-su') . '#nghi-phep');

    case 'ngan-sach-luu': // CEO / CFO / quản lý tài chính đặt ngân sách chi tháng theo khoản mục
        if ($method !== 'POST' || !CashBook::canSet()) {
            deny($shared, 'Chỉ CEO / quản lý tài chính đặt được ngân sách chi.');
        }
        $bOld = Budget::plan();
        $bNew = Budget::setPlan((array) ($_POST['ns'] ?? []));
        $bDiff = [];
        foreach (array_unique([...array_keys($bOld), ...array_keys($bNew)]) as $bc) {
            if (($bOld[$bc] ?? 0) != ($bNew[$bc] ?? 0)) {
                $bDiff[] = $bc . ': ' . (isset($bOld[$bc]) ? money_short($bOld[$bc]) : 'trống') . ' → ' . (isset($bNew[$bc]) ? money_short($bNew[$bc]) : 'trống');
            }
        }
        if ($bDiff) {
            Records::log('sua', 'settings', 0, 'Ngân sách chi tháng: ' . implode('; ', $bDiff));
        }
        flash('rec', 'ok|Đã lưu ngân sách chi: ' . count($bNew) . ' khoản mục, tổng ' . vnd(array_sum($bNew)) . '/tháng.');
        redirect(url('tai-chinh') . '#ngan-sach');

    case 'so-quy-dau': // khai số dư đầu 1 tài khoản quỹ
        if ($method !== 'POST' || !CashBook::canSet()) {
            deny($shared, 'Chỉ CEO / quản lý tài chính khai được số dư đầu.');
        }
        $qAcc = (string) ($_POST['tk'] ?? '');
        $qDate = (string) ($_POST['ngay'] ?? '');
        $qAmt = (float) Records::parse(['type' => 'money'], $_POST['so_du'] ?? '');
        $old = CashBook::openings()[$qAcc] ?? null;
        if (!CashBook::setOpening($qAcc, $qDate, $qAmt)) {
            flash('rec', 'bad|Chọn tài khoản và ngày hợp lệ.');
        } else {
            Records::log('sua', 'settings', 0, 'Số dư đầu ' . $qAcc . ': ' . ($old ? vnd($old['amount']) . ' ngày ' . date('d/m/Y', strtotime($old['date'])) . ' → ' : '') . vnd($qAmt) . ' ngày ' . date('d/m/Y', strtotime($qDate)));
            flash('rec', 'ok|Đã khai số dư đầu ' . $qAcc . ': ' . vnd($qAmt) . ' ngày ' . date('d/m/Y', strtotime($qDate)) . '.');
        }
        redirect(url('tai-chinh') . '#so-du-quy');

    case 'viec-nhac-het': // quản lý nhắc 1 lần mọi người đang có mục quá hạn (việc, phiếu CSKH, cơ hội, đơn mua): 1 thông báo / người, bỏ mục vừa nhắc < 2 giờ
        $o = $def['overdue'] ?? null;
        if ($method !== 'POST' || !$o || !Perm::isManager() || !Perm::can(Perm::of($def))) {
            deny($shared);
        }
        $who = $o['who'];
        $ow = Records::overdueWhere($def, ['qua_han' => '1']);
        $rows = Records::query("SELECT t.id, t.`{$def['label']}` lb, t.`$who` u FROM `{$def['table']}` t WHERE t.`$who` IS NOT NULL AND t.`$who` <> '' AND t.`$who` <> ? AND {$ow['where']}"
            . " AND t.id NOT IN (SELECT record_id FROM ka_activity WHERE entity = ? AND action = 'nhac' AND created_at > DATE_SUB(NOW(), INTERVAL 2 HOUR)) ORDER BY t.`{$o['col']}`", [$user['username'], $e]);
        $by = [];
        foreach ($rows as $r) {
            $by[$r['u']][] = $r;
        }
        foreach ($by as $u => $list) {
            Notify::send((string) $u, 'bell', $user['name'] . ' nhắc: bạn có ' . count($list) . ' ' . $o['what'] . ' quá hạn: ' . implode('; ', array_map(static fn ($r) => mb_strimwidth((string) $r['lb'], 0, 50, '…'), array_slice($list, 0, 3))) . (count($list) > 3 ? '…' : ''),
                url('ql', ['e' => $e, 'mine' => 1, 'qua_han' => 1]));
            foreach ($list as $r) {
                Contact::log($e, (int) $r['id'], 'nhac-viec');
            }
        }
        flash('rec', $by ? 'ok|Đã nhắc ' . count($by) . ' người, ' . count($rows) . ' mục quá hạn.' : 'info|Không có mục quá hạn nào cần nhắc (mục vừa nhắc trong 2 giờ được bỏ qua).');
        redirect(url('ql', ['e' => $e, 'qua_han' => 1]));

    case 'ql-loc': // lưu / xoá bộ lọc danh sách của riêng mình
        if ($method !== 'POST' || !$def) {
            deny($shared);
        }
        parse_str((string) ($_POST['qs'] ?? ''), $lq);
        if (($_POST['op'] ?? '') === 'xoa') {
            SavedViews::remove($e, (int) ($_POST['i'] ?? -1));
            redirect(url('ql', SavedViews::clean($e, $lq)));
        }
        $err = SavedViews::add($e, (string) ($_POST['ten'] ?? ''), $lq);
        flash('rec', $err !== null ? 'bad|' . $err : 'ok|Đã lưu bộ lọc "' . trim((string) $_POST['ten']) . '". Bấm tên ở trên danh sách để mở lại.');
        redirect(url('ql', SavedViews::clean($e, $lq)));

    case 'viec-nhan-ban': // nhân bản 1 việc (kèm các bước) => mở việc mới để sửa hạn / người làm
        $t = $id ? Records::find('tasks', $id) : null;
        $tdef = Records::def('tasks');
        if ($method !== 'POST' || !$t || !Perm::can('tasks') || !(Perm::isManager() || Perm::owns($tdef, $t))) {
            deny($shared);
        }
        [$nid, $err] = Checklist::duplicate($t);
        flash('rec', $err !== null ? 'bad|' . $err : 'ok|Đã nhân bản việc. Đặt hạn và người làm cho việc mới rồi bấm Lưu.');
        redirect(url('ql', ['e' => 'tasks', 'id' => $nid ?: $id]));

    case 'viec-buoc': // các bước (checklist) của việc: thêm / tick / xoá / xong hết
        $t = $id ? Records::find('tasks', $id) : null;
        if ($method !== 'POST' || !$t) {
            deny($shared);
        }
        $op = (string) ($_POST['op'] ?? '');
        $err = Checklist::apply($t, $op, (string) ($_POST['buoc'] ?? ''), (int) ($_POST['i'] ?? -1));
        if ($err !== null || $op === 'xong') {
            flash('rec', $err !== null ? 'bad|' . $err : 'ok|Đã đánh dấu việc hoàn thành.');
        }
        redirect(url('ql', ['e' => 'tasks', 'id' => $id]) . '#cac-buoc');

    case 'viec-doi-han': // người làm xin dời hạn; người giao / quản lý đồng ý hoặc không
        $t = $id ? Records::find('tasks', $id) : null;
        if ($method !== 'POST' || !$t) {
            deny($shared);
        }
        $op = (string) ($_POST['op'] ?? '');
        $err = $op === 'xin' ? Extend::ask($t, (string) ($_POST['han'] ?? ''), (string) ($_POST['ly_do'] ?? ''))
            : (in_array($op, ['dong-y', 'tu-choi'], true) ? Extend::decide($t, $op === 'dong-y', (string) ($_POST['ghi_chu'] ?? '')) : 'Thao tác không hợp lệ.');
        flash('rec', $err !== null ? 'bad|' . $err : ($op === 'xin' ? 'ok|Đã gửi đề xuất dời hạn cho người giao.' : ($op === 'dong-y' ? 'ok|Đã dời hạn và báo người làm.' : 'info|Đã báo người làm: giữ hạn cũ.')));
        redirect(url('ql', ['e' => 'tasks', 'id' => $id]));

    case 'viec-nhac': // nhắc người làm việc / người duyệt đề xuất (thông báo, tối đa 1 lần / 2 giờ)
        $ne = in_array($e, ['tasks', 'approvals'], true) ? $e : 'tasks';
        $t = $id ? Records::find($ne, $id) : null;
        $who = $t ? Contact::nudgeTarget($ne, $t) : null;
        if ($method !== 'POST' || !$who) {
            deny($shared);
        }
        $kind = $ne === 'tasks' ? 'nhac-viec' : 'nhac-duyet';
        $back = url('ql', ['e' => $ne, 'id' => $id]);
        $last = Contact::last($ne, $id, $kind);
        if ($last && strtotime((string) $last['created_at']) > time() - 7200) {
            flash('rec', 'warn|Vừa nhắc lúc ' . date('H:i', strtotime((string) $last['created_at'])) . ', đợi 2 giờ rồi nhắc lại.');
            redirect($back);
        }
        $loi = trim(mb_substr((string) ($_POST['loi'] ?? ''), 0, 200));
        if ($ne === 'tasks') {
            $dl = !empty($t['deadline']) ? strtotime((string) $t['deadline']) : null;
            $msg = $user['name'] . ' nhắc việc "' . mb_strimwidth((string) $t['title'], 0, 70, '…') . '"' . ($dl ? ($dl < time() ? ' (đã quá hạn ' . date('d/m H:i', $dl) . ')' : ' (hạn ' . date('d/m H:i', $dl) . ')') : '');
        } else {
            $msg = $user['name'] . ' nhờ duyệt "' . mb_strimwidth((string) $t['title'], 0, 70, '…') . '"' . ((float) ($t['amount'] ?? 0) > 0 ? ' (' . vnd((float) $t['amount']) . ')' : '') . ', đã chờ từ ' . date('d/m H:i', strtotime((string) $t['created_at']));
        }
        Notify::send($who, 'bell', $msg . ($loi !== '' ? ': ' . $loi : ''), $back);
        Contact::log($ne, $id, $kind);
        flash('rec', 'ok|Đã gửi nhắc cho ' . (Users::names()[$who] ?? $who) . '.');
        redirect($back);

    case 'ql-lien-he': // ghi nhận đã gửi tin soạn sẵn qua Zalo (nút "... qua Zalo")
        $kind = (string) ($_POST['kind'] ?? '');
        if ($method !== 'POST' || !$def || !$id || !isset(Contact::KINDS[$kind]) || !Perm::can(Perm::of($def)) || !Records::find($e, $id)) {
            json_out(['ok' => false], 403);
        }
        Contact::log($e, $id, $kind);
        json_out(['ok' => true]);

    case 'gia-cu': // giá lần trước theo sản phẩm của 1 khách (đơn bán) hoặc 1 NCC (đơn mua), JSON cho ô dòng sản phẩm
        $gNcc = ($_GET['loai'] ?? '') === 'ncc';
        if (!Perm::can($gNcc ? 'purchase_orders' : 'orders') || $id <= 0) {
            json_out(['items' => []]);
        }
        $gOut = OrderPrint::lastPrices($gNcc ? 'ncc' : 'kh', $id);
        json_out(['items' => (object) $gOut] + ($gNcc ? ['best' => (object) OrderPrint::cheaperElsewhere($id)] : ['tier' => PriceTier::forCustomer($id), 'note' => trim((string) (Records::query('SELECT alert_note FROM ka_customers WHERE id = ?', [$id])[0]['alert_note'] ?? ''))]));

    case 'cong-no-kh': // biên bản đối chiếu công nợ 1 khách (in / PDF)
        $sc = $id ? Records::find('customers', $id) : null;
        $sdef = Records::def('customers');
        if (!$sc || !Perm::can('customers') || !(Perm::isManager() || Perm::owns($sdef, $sc) || Perm::can('tq-tai-chinh'))) {
            deny($shared, 'Bạn không xem được công nợ khách này.');
        }
        $sTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['den'] ?? '')) ? (string) $_GET['den'] : date('Y-m-d');
        $sFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['tu'] ?? '')) ? (string) $_GET['tu'] : date('Y-m-01', strtotime($sTo));
        if ($sFrom > $sTo) {
            [$sFrom, $sTo] = [$sTo, $sFrom];
        }
        $sOrders = Records::query("SELECT code, order_date, total, COALESCE(paid, 0) paid FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ' AND order_date BETWEEN ? AND ? ORDER BY order_date, id", [$id, $sFrom, $sTo]);
        $sOpen = (float) (Records::query("SELECT COALESCE(SUM(total - COALESCE(paid, 0)), 0) v FROM ka_orders WHERE customer_id = ? AND status <> 'Đã huỷ' AND order_date < ?", [$id, $sFrom])[0]['v'] ?? 0);
        $sRec = Records::query("SELECT code, tx_date, amount, note FROM ka_transactions WHERE customer_id = ? AND kind = 'Thu' AND status <> 'Đã huỷ' AND tx_date BETWEEN ? AND ? ORDER BY tx_date, id", [$id, $sFrom, $sTo]);
        $sClose = $sOpen + array_sum(array_map(static fn ($o) => (float) $o['total'] - (float) $o['paid'], $sOrders));
        Records::log('xem', 'customers', $id, 'Xem / in đối chiếu công nợ ' . date('d/m/Y', strtotime($sFrom)) . ' – ' . date('d/m/Y', strtotime($sTo)));
        echo view('records/statement', ['c' => $sc, 'co' => OrderPrint::company(), 'from' => $sFrom, 'to' => $sTo, 'open' => $sOpen, 'orders' => $sOrders, 'receipts' => $sRec, 'close' => $sClose]);
        exit;

    case 'cong-no-ncc': // biên bản đối chiếu công nợ với 1 nhà cung cấp (in / PDF)
        $sc = $id ? Records::find('suppliers', $id) : null;
        if (!$sc || !(Perm::can('suppliers') || Perm::can('tq-tai-chinh')) || !(Perm::isManager() || Perm::can('tq-tai-chinh'))) {
            deny($shared, 'Bạn không xem được công nợ nhà cung cấp.');
        }
        $sTo = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['den'] ?? '')) ? (string) $_GET['den'] : date('Y-m-d');
        $sFrom = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['tu'] ?? '')) ? (string) $_GET['tu'] : date('Y-m-01', strtotime($sTo));
        if ($sFrom > $sTo) {
            [$sFrom, $sTo] = [$sTo, $sFrom];
        }
        $sOrders = Records::query("SELECT code, order_date, total, COALESCE(paid, 0) paid FROM ka_purchase_orders WHERE supplier_id = ? AND status IN ('Đã đặt', 'Đã nhận') AND order_date BETWEEN ? AND ? ORDER BY order_date, id", [$id, $sFrom, $sTo]);
        $sOpen = (float) (Records::query("SELECT COALESCE(SUM(total - COALESCE(paid, 0)), 0) v FROM ka_purchase_orders WHERE supplier_id = ? AND status IN ('Đã đặt', 'Đã nhận') AND order_date < ?", [$id, $sFrom])[0]['v'] ?? 0);
        $sRec = Records::query("SELECT code, tx_date, amount, note FROM ka_transactions WHERE partner = ? AND kind = 'Chi' AND category = 'Nhập hàng / nguyên liệu' AND status <> 'Đã huỷ' AND tx_date BETWEEN ? AND ? ORDER BY tx_date, id", [(string) $sc['name'], $sFrom, $sTo]);
        $sClose = $sOpen + array_sum(array_map(static fn ($o) => (float) $o['total'] - (float) $o['paid'], $sOrders));
        Records::log('xem', 'suppliers', $id, 'Xem / in đối chiếu công nợ NCC ' . date('d/m/Y', strtotime($sFrom)) . ' – ' . date('d/m/Y', strtotime($sTo)));
        echo view('records/statement', ['c' => $sc, 'co' => OrderPrint::company(), 'from' => $sFrom, 'to' => $sTo, 'open' => $sOpen, 'orders' => $sOrders, 'receipts' => $sRec, 'close' => $sClose, 'ncc' => true]);
        exit;

    case 'bang-gia': // bảng giá in / PDF gửi đại lý (không có giá vốn)
        if (!Perm::can('orders') && !Perm::can('products')) {
            deny($shared);
        }
        $bBrands = Records::def('products')['fields']['brand']['options'];
        $bBrand = in_array($_GET['brand'] ?? '', $bBrands, true) ? (string) $_GET['brand'] : '';
        $bLoai = in_array($_GET['loai'] ?? '', ['si', 'le'], true) ? (string) $_GET['loai'] : 'ca-hai';
        $bCk = min(50.0, max(0.0, (float) str_replace(',', '.', (string) ($_GET['ck'] ?? '0'))));
        $bCap = in_array($_GET['cap'] ?? '', PriceTier::kinds(), true) ? (string) $_GET['cap'] : '';
        $bCats = array_map('strval', array_column(Records::query("SELECT DISTINCT category c FROM ka_products WHERE (status IS NULL OR status = 'Đang bán') AND (COALESCE(price, 0) > 0 OR COALESCE(wholesale_price, 0) > 0) AND category IS NOT NULL AND category <> '' ORDER BY c"), 'c'));
        $bCat = in_array($_GET['dm'] ?? '', $bCats, true) ? (string) $_GET['dm'] : '';
        $bArgs = array_values(array_filter([$bBrand, $bCat], static fn ($v) => $v !== ''));
        $bRows = Records::query("SELECT id, sku, name, brand, unit, price, wholesale_price, barcode, image FROM ka_products
            WHERE (status IS NULL OR status = 'Đang bán') AND (COALESCE(price, 0) > 0 OR COALESCE(wholesale_price, 0) > 0)" . ($bBrand !== '' ? ' AND brand = ?' : '') . ($bCat !== '' ? ' AND category = ?' : '') . ' ORDER BY brand, name', $bArgs);
        echo view('records/price-list', ['cats' => $bCats, 'cat' => $bCat, 'rows' => $bRows, 'co' => OrderPrint::company(), 'brand' => $bBrand, 'loai' => $bLoai, 'anh' => ($_GET['anh'] ?? '') === '1', 'brands' => $bBrands, 'ck' => $bCk, 'cap' => $bCap, 'tier' => $bCap !== '' ? PriceTier::conf()[$bCap] : null]);
        exit;

    case 'in-phieu': // phiếu thu / phiếu chi (mẫu 01-TT / 02-TT) in / PDF
        $t = Records::find('transactions', $id);
        if (!Perm::can('transactions') || !$t) {
            deny($shared, 'Không mở được phiếu thu/chi này.');
        }
        $who = trim((string) ($t['partner'] ?? ''));
        $addr = '';
        if ($t['customer_id'] && ($cu = Records::find('customers', (int) $t['customer_id']))) {
            $who = $who !== '' ? $who : (string) $cu['name'];
            $addr = trim(implode(', ', array_filter([(string) ($cu['address'] ?? ''), (string) ($cu['province'] ?? '')])));
        }
        Records::log('xem', 'transactions', $id, 'In phiếu ' . mb_strtolower((string) $t['kind']) . ' ' . $t['code']);
        echo view('records/print-voucher', ['t' => $t, 'co' => OrderPrint::company(), 'who' => $who, 'addr' => $addr, 'maker' => (string) (Users::names()[$t['created_by'] ?? ''] ?? '')]);
        exit;

    case 'in-phieu-kho': // phiếu nhập / xuất kho (mẫu 01-VT / 02-VT): gom các dòng cùng số phiếu, ngày, kho
        $m = Records::find('stock_moves', $id);
        if (!Perm::can('stock_moves') || !$m) {
            deny($shared, 'Không mở được phiếu kho này.');
        }
        $money = Perm::isManager() || Perm::can('tq-tai-chinh');
        $out = $m['kind'] === 'Xuất' || (float) $m['qty'] < 0;
        $lines = Records::query('SELECT m.id, m.qty, m.lot, m.expiry, COALESCE(' . ($out ? 'NULLIF(p.cost, 0), m.unit_cost' : 'm.unit_cost, p.cost') . ', 0) price, p.sku, p.name, p.unit
            FROM ka_stock_moves m JOIN ka_products p ON p.id = m.product_id
            WHERE m.code = ? AND m.kind = ? AND m.move_date = ? AND m.warehouse_id <=> ? ORDER BY m.id', [$m['code'], $m['kind'], $m['move_date'], $m['warehouse_id']]);
        $who = '';
        if ($m['supplier_id']) {
            $who = (string) (Records::query('SELECT name FROM ka_suppliers WHERE id = ?', [(int) $m['supplier_id']])[0]['name'] ?? '');
        } elseif (trim((string) $m['ref_doc']) !== '') {
            $who = (string) (Records::query('SELECT c.name FROM ka_orders o JOIN ka_customers c ON c.id = o.customer_id WHERE o.code = ? LIMIT 1', [(string) $m['ref_doc']])[0]['name'] ?? '');
        }
        Records::log('xem', 'stock_moves', $id, 'In phiếu kho ' . $m['code']);
        echo view('records/print-stock', ['m' => $m, 'lines' => $lines, 'co' => OrderPrint::company(), 'who' => $who, 'money' => $money,
            'wh' => $m['warehouse_id'] ? (string) (Records::options('warehouses')[(int) $m['warehouse_id']] ?? '') : '', 'maker' => (string) (Users::names()[$m['created_by'] ?? ''] ?? '')]);
        exit;

    case 'in-phieu-luong': // phiếu lương đã chốt (của mình, hoặc người khác nếu xem được bảng lương)
        $ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($_GET['thang'] ?? '')) ? (string) $_GET['thang'] : '';
        $who = (string) ($_GET['u'] ?? '') !== '' ? (string) $_GET['u'] : (string) (Perm::me()['username'] ?? '');
        if ($who !== (Perm::me()['username'] ?? '') && !Payroll::canSee()) {
            deny($shared, 'Bạn chỉ in được phiếu lương của mình.');
        }
        $slip = $ym !== '' ? Payroll::slip($who, $ym) : null;
        if (!$slip) {
            flash('rec', 'warn|Phiếu lương tháng này chưa chốt.');
            redirect(url('bang-luong', $ym !== '' ? ['thang' => $ym] : []));
        }
        Records::log('xem', 'bang-luong', 0, 'In phiếu lương ' . $ym . ' của ' . $who);
        echo view('records/print-payslip', ['s' => $slip, 'co' => OrderPrint::company()]);
        exit;

    case 'in-don-mua': // đơn đặt hàng gửi nhà cung cấp
        $o = Records::find('purchase_orders', $id);
        if (!Perm::can('purchase_orders') || !$o) {
            deny($shared, 'Không mở được đơn mua này.');
        }
        echo view('records/print-order', ['o' => $o, 'c' => $o['supplier_id'] ? Records::find('suppliers', (int) $o['supplier_id']) : null,
            'co' => OrderPrint::company(), 'mau' => 'hoa-don', 'admin' => false, 'po' => true]);
        exit;

    case 'don-mua-nhan': // nhận hàng đơn mua => "Đã nhận" (Hooks tự tạo phiếu nhập kho)
    case 'don-mua-tra':  // trả tiền NCC => cộng "Đã trả NCC" + tự tạo phiếu chi
        $po = $id ? Records::find('purchase_orders', $id) : null;
        $pdef = Records::def('purchase_orders');
        $back = url('ql', ['e' => 'purchase_orders', 'id' => $id]);
        if (!$po || $method !== 'POST' || !Perm::can(Perm::of($pdef)) || !Perm::canEdit($pdef, $po)) {
            deny($shared, 'Bạn không sửa được đơn mua này.');
        }
        if ($page === 'don-mua-nhan') {
            if (!in_array($po['status'], ['Nháp', 'Đã đặt'], true)) {
                flash('rec', 'warn|Đơn đang ở trạng thái "' . $po['status'] . '", không nhận hàng được.');
                redirect($back);
            }
            $err = Records::setField('purchase_orders', $id, 'status', 'Đã nhận', 'nhận hàng');
            $nLot = 0;
            if (!$err) { // số lô / hạn dùng từng sản phẩm => ghi vào phiếu nhập vừa tạo
                $lotQ = Records::pdo()->prepare("UPDATE ka_stock_moves SET lot = ?, expiry = ? WHERE ref_doc = ? AND kind = 'Nhập' AND product_id = ?");
                foreach ((array) ($_POST['hsd'] ?? []) + (array) ($_POST['lo'] ?? []) as $lp => $_) {
                    $lLot = trim(mb_substr((string) ($_POST['lo'][$lp] ?? ''), 0, 60));
                    $lExp = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['hsd'][$lp] ?? '')) ? (string) $_POST['hsd'][$lp] : null;
                    if ($lLot !== '' || $lExp) {
                        $lotQ->execute([$lLot !== '' ? $lLot : null, $lExp, $po['code'], (int) $lp]);
                        $nLot++;
                    }
                }
            }
            flash('rec', $err ? 'bad|' . $err : 'ok|Đã nhận hàng: CRM đã tạo phiếu nhập kho cho từng sản phẩm, tồn kho đã cộng' . ($nLot ? ', ghi số lô / hạn dùng cho ' . $nLot . ' sản phẩm' : '') . '.');
            redirect($back);
        }
        $left = round((float) $po['total'] - (float) $po['paid']);
        $amt = (float) (Records::parse(['type' => 'money'], (string) ($_POST['amount'] ?? '')) ?? 0);
        if ($po['status'] === 'Đã huỷ' || $left <= 0) {
            flash('rec', 'warn|Đơn đã huỷ hoặc đã trả đủ.');
            redirect($back);
        }
        if ($amt <= 0 || $amt > $left) {
            flash('rec', 'bad|Số tiền phải lớn hơn 0 và không quá số còn phải trả (' . vnd($left) . ').');
            redirect($back);
        }
        $acc = (string) ($_POST['account'] ?? '');
        Hooks::$payAccount = in_array($acc, ['Tiền mặt', 'Ngân hàng'], true) ? $acc : 'Ngân hàng';
        $err = Records::setField('purchase_orders', $id, 'paid', (string) round((float) $po['paid'] + $amt), 'trả NCC');
        Hooks::$payAccount = null;
        flash('rec', $err ? 'bad|' . $err : 'ok|Đã ghi trả NCC ' . vnd($amt) . ', tự tạo phiếu chi trong Tài chính.' . ($amt >= $left ? ' Đơn đã trả đủ.' : ' Còn phải trả ' . vnd($left - $amt) . '.'));
        redirect($back);

    case 'in-don-luu':
        if ($method === 'POST' && Perm::isAdmin()) {
            OrderPrint::saveCompany($_POST);
            Records::log('sua', 'orders', $id, 'Sửa thông tin công ty in trên hoá đơn');
        }
        redirect(url('in-don', array_filter(['id' => $id, 'mau' => in_array($_POST['mau'] ?? '', ['giao-hang', 'bao-gia'], true) ? (string) $_POST['mau'] : null])));

    case 'tim':
        $sq = trim((string) ($_GET['q'] ?? ''));
        render_page($shared, 'Tìm nhanh', '', view('partials/search-page', ['q' => $sq, 'groups' => Search::run($sq, 10)]));

    case 'nhat-ky':
        // Lọc theo người (u) và/hoặc theo phân hệ dữ liệu (e), có phân trang
        $who = (string) ($_GET['u'] ?? '');
        $ent = Records::def((string) ($_GET['e'] ?? '')) ? (string) $_GET['e'] : '';
        $where = []; $args = [];
        if ($who !== '') { $where[] = 'username = ?'; $args[] = $who; }
        if ($ent !== '') { $where[] = 'entity = ?'; $args[] = $ent; }
        $onlySkip = ($_GET['hd'] ?? '') === 'bo-qua';
        if ($onlySkip) { $where[] = "action = 'bo-qua'"; }
        $wsql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $per = 50;
        $total = (int) Records::scalar('SELECT COUNT(*) FROM ka_activity' . $wsql, $args);
        $pg = max(1, min((int) ($_GET['pg'] ?? 1), max(1, (int) ceil($total / $per))));
        $logs = Records::query('SELECT * FROM ka_activity' . $wsql . ' ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($pg - 1) * $per), $args);
        $names = Users::names();
        $t = ['title' => 'Nhật ký hoạt động' . ($ent !== '' ? ': ' . Records::def($ent)['title'] : '') . ' (' . num($total) . ' thao tác, trang ' . $pg . ')', 'real' => true, 'cols' => ['Thời gian', 'Người thực hiện', 'Thao tác', 'Nội dung'],
            'rows' => array_map(static fn ($l) => [date('d/m/Y H:i', strtotime($l['created_at'])), $names[$l['username']] ?? $l['username'],
                (['tao' => 'ok|Tạo', 'sua' => 'info|Sửa', 'xoa' => 'bad|Xoá', 'moi' => 'warn|Mời', 'ai' => 'info|KA AI', 'trien-khai' => 'ok|Triển khai', 'khoi-phuc' => 'ok|Khôi phục', 'zalo' => 'info|Zalo', 'xuat' => 'warn|Xuất Excel', 'xem' => 'info|Xem / in', 'nhac' => 'warn|Nhắc', 'doi-han' => 'warn|Dời hạn', 'goi' => 'info|Gọi', 'bo-qua' => 'warn|Vượt cảnh báo'][$l['action']] ?? $l['action']), $l['summary']], $logs),
            'links' => array_map(static fn ($l) => Records::def($l['entity']) && $l['action'] !== 'xoa' ? url('ql', ['e' => $l['entity'], 'id' => $l['record_id']]) : '', $logs),
            'empty' => 'Chưa có thao tác nào.'];
        $ents = Records::query('SELECT DISTINCT entity FROM ka_activity ORDER BY entity');
        $filter = '<form class="panel" method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;padding:10px 14px"><input type="hidden" name="p" value="nhat-ky">'
            . '<select name="e"><option value="">Tất cả phân hệ</option>';
        foreach ($ents as $r) {
            if ($d = Records::def((string) $r['entity'])) {
                $filter .= '<option value="' . e($r['entity']) . '"' . ($r['entity'] === $ent ? ' selected' : '') . '>' . e($d['title']) . '</option>';
            }
        }
        $filter .= '</select><select name="u"><option value="">Tất cả người dùng</option>';
        foreach ($names as $un => $nm) {
            $filter .= '<option value="' . e($un) . '"' . ($un === $who ? ' selected' : '') . '>' . e($nm) . '</option>';
        }
        $filter .= '</select><label class="rec-check"><input type="checkbox" name="hd" value="bo-qua"' . ($onlySkip ? ' checked' : '') . '> Chỉ lần vượt cảnh báo</label><button class="btn-gold" type="submit">' . icon('filter', 'ico sm') . 'Lọc</button></form>';
        $pager = '';
        if ($total > $per) {
            $q = array_filter(['e' => $ent, 'u' => $who, 'hd' => $onlySkip ? 'bo-qua' : '']);
            $pager = '<div class="pager" style="display:flex;gap:10px;justify-content:center">'
                . ($pg > 1 ? '<a class="btn-ghost" href="' . e(url('nhat-ky', $q + ['pg' => $pg - 1])) . '">‹ Trang trước</a>' : '')
                . ($pg * $per < $total ? '<a class="btn-ghost" href="' . e(url('nhat-ky', $q + ['pg' => $pg + 1])) . '">Trang sau ›</a>' : '') . '</div>';
        }
        render_page($shared, 'Nhật ký hoạt động', 'cai-dat', '<div class="dash">' . hero_deco('activity', 'Nhật ký hoạt động', 'Ai tạo, sửa, xoá dữ liệu gì và lúc nào. Không ai sửa được nhật ký này.', '<div class="hero-btns">' . data_tag(true) . '</div>') . $filter . table_panel($t, 'activity') . $pager . '</div>');

    case 'ql':
        if (!$def) {
            redirect(url('du-lieu'));
        }
        if (!Perm::can(Perm::of($def)) || (isset($_GET['new']) && !Perm::grants(Perm::of($def)))) {
            deny($shared);
        }
        $active = $def['page'] ?? $def['module'];
        if ($e === 'ideas' && !$id && isset($_GET['new']) && empty($_GET['full'])) {
            // Thêm ý tưởng: chỉ cần viết vài chữ hoặc dán link, KA tự đọc rồi lập kế hoạch + phân công
            $old = $_SESSION['_old_input'] ?? [];
            unset($_SESSION['_old_input']);
            render_page($shared, 'Thêm ý tưởng', 'quan-tri-chien-luoc', '<div class="dash">'
                . hero_deco('bulb', 'Thêm ý tưởng', 'Viết vài chữ hoặc dán link (trang web, Google Docs/Slides/Sheets, TikTok, YouTube...). KA tự đọc, lập bảng kế hoạch và phân công.',
                    '<div class="hero-btns"><a class="btn-ghost" href="' . e(safe_back($_GET['back'] ?? null, url('ql', ['e' => 'ideas']))) . '">' . icon('arrow-left', 'ico sm') . 'Quay lại</a>'
                    . '<a class="btn-ghost" href="' . e(url('ql', ['e' => 'ideas', 'new' => 1, 'full' => 1])) . '">' . icon('settings', 'ico sm') . 'Nhập chi tiết đầy đủ</a></div>')
                . (($f = flash('rec')) ? view('records/_flash', ['flash' => $f]) : '')
                . view('partials/idea-quick', ['old' => $old, 'pickPb' => (string) ($old['playbook'] ?? '')]) . '</div>');
        }
        if ($e === 'projects' && $id && empty($_GET['sua'])) { // xem dự án = không gian dự án (dễ đọc, tick việc); sửa thông tin = ?sua=1
            redirect(url('du-an', ['id' => $id]));
        }
        if ($id || isset($_GET['new'])) {
            $row = $id ? Records::find($e, $id) : null;
            if ($id && !$row) {
                flash('rec', 'bad|Không tìm thấy dữ liệu (có thể đã bị xoá).');
                redirect(url('ql', ['e' => $e]));
            }
            if ($id) {
                Notify::seen(url('ql', ['e' => $e, 'id' => $id]));
            }
            $prefill = [];
            foreach ($def['fields'] as $name => $f) {
                if (isset($_GET[$name]) && is_string($_GET[$name])) {
                    $prefill[$name] = $_GET[$name];
                }
            }
            $content = view('records/form', $shared + ['def' => $def, 'row' => $row, 'values' => ($row ?? Records::defaults($def)) + [], 'prefill' => $prefill,
                'flash' => flash('rec'), 'back' => safe_back($_GET['back'] ?? null, url('ql', ['e' => $e]))]);
            render_page($shared, ($row ? '' : 'Thêm ') . $def['title'], $active, $content);
        }
        $filters = [];
        foreach ($def['filters'] ?? [] as $col) {
            $filters[$col] = (string) ($_GET[$col] ?? '');
        }
        if (($_GET['mine'] ?? '') === '1') {
            $mineCol = $def['own'][0] ?? $def['overdue']['who'] ?? 'created_by'; // đơn mua: "của tôi" = người phụ trách
            $filters[$mineCol] = $user['username'];
        }
        $board = ($_GET['xem'] ?? '') === 'the' && Board::conf($e);
        $per = $board ? Board::LIMIT : 50;
        $pg = $board ? 1 : max(1, (int) ($_GET['trang'] ?? 1));
        $extra = [];
        if ($e === 'products' && ($_GET['sap_het'] ?? '') === '1') { // tồn ≤ mức tối thiểu, đang bán (giống "Đề xuất nhập hàng")
            $extra = Records::andWhere($extra, ['where' => "(t.status IS NULL OR t.status = 'Đang bán') AND COALESCE(t.min_stock, 0) > 0 AND " . $def['virtual']['stock']['sql'] . ' <= t.min_stock']);
        }
        if ($e === 'products' && ($_GET['thieu_gia_von'] ?? '') === '1') {
            // SKU bán được trong 30 ngày nhưng chưa có giá vốn (lãi trên dashboard / trang QC đang thiếu phần này).
            $extra = Records::andWhere($extra, ['where' => '(t.cost IS NULL OR t.cost = 0) AND ' . $def['virtual']['sold30']['sql'] . ' > 0']);
        }
        $extra = Records::andWhere(Records::andWhere(Records::andWhere(Records::andWhere(Records::andWhere($extra, Records::staleWhere($def, $_GET)), Records::overdueWhere($def, $_GET)), Records::unpaidWhere($def, $_GET)), Regions::where($def, $_GET)), DataQuality::where($def, $_GET)); // tỉnh / thiếu dữ liệu / khách lâu chưa liên hệ / việc quá hạn / đơn còn nợ
        if ($def['key'] === 'employees' && ($_GET['hd'] ?? '') === '1') { // lọc hợp đồng sắp hết hạn => hiện cột ngày hết hạn, gần nhất trước
            array_splice($def['list'], max(0, count($def['list']) - 1), 0, ['contract_type', 'contract_end']);
        }
        $uc = $def['unpaid']['col'] ?? null; // lọc "Còn nợ" theo cột tính => hiện cột đó (VD Công nợ khách)
        if ($uc && ($_GET['con_no'] ?? '') === '1' && !in_array($uc, $def['list'], true)) {
            $at = array_search('status', $def['list'], true);
            array_splice($def['list'], $at === false ? count($def['list']) : $at, 0, [$uc]);
        }
        $def['sums'] = array_values(array_intersect($def['sums'] ?? [], $def['list']));
        $range = Records::dateRange($def, $_GET);
        $extra = Records::andWhere($extra, $range);
        $sort = $board ? [] : Records::sortBy($def, $_GET);
        if ($def['key'] === 'employees' && ($_GET['hd'] ?? '') === '1' && !isset($sort['order'])) {
            $sort['order'] = 't.contract_end ASC';
        }
        $data = Records::list($e, ['q' => $_GET['q'] ?? '', 'filters' => $filters, 'limit' => $per, 'offset' => ($pg - 1) * $per] + $extra + (isset($sort['order']) ? ['order' => $sort['order']] : []));
        // Dòng "Tổng" cuối bảng: chỉ các cột tiền cộng được có nghĩa (entities 'sums'); 'sums_by' = chỉ cộng khi đã lọc cột đó (VD Thu – Chi phải lọc Thu hoặc Chi)
        $data['sums'] = !$board && $data['total'] > 1 && !empty($def['sums']) && (empty($def['sums_by']) || ($filters[$def['sums_by']] ?? '') !== '')
            ? Records::sums($e, ['q' => $_GET['q'] ?? '', 'filters' => $filters] + Records::andWhere($extra, ['where' => ($filters['status'] ?? '') === '' ? ($def['sums_where'] ?? '') : '']), $def['sums']) : [];
        // Số mục quá hạn trong đúng phạm vi đang xem (chưa tick ô Quá hạn) => hiện cạnh ô lọc
        $data['late_n'] = !empty($def['overdue']) && ($_GET['qua_han'] ?? '') !== '1'
            ? Records::list($e, ['q' => $_GET['q'] ?? '', 'filters' => $filters, 'limit' => 1] + Records::andWhere($extra, Records::overdueWhere($def, ['qua_han' => '1'])))['total'] : 0;
        $data['sums_note'] = $data['sums'] && !empty($def['sums_where']) && ($filters['status'] ?? '') === '' ? ' (trừ đơn huỷ)' : '';
        if (!empty($def['unpaid']) && isset($data['sums']['total'], $data['sums']['paid']) && $data['sums']['total'] > $data['sums']['paid']) {
            $data['sums_note'] .= ' · còn nợ ' . ($e === 'orders' ? RevLock::money(vnd($data['sums']['total'] - $data['sums']['paid'])) : vnd($data['sums']['total'] - $data['sums']['paid']));
        }
        $content = view('records/list', $shared + ['def' => $def, 'res' => $data, 'range' => $range, 'sort' => $sort, 'filters' => $filters, 'pg' => $pg, 'per' => $per, 'flash' => flash('rec'), 'board' => $board]);
        render_page($shared, $def['title'], $active, $content);

    case 'sp-trung-gop': // gộp sản phẩm trùng mã (quản lý kho)
        if ($method !== 'POST' || !Perm::can('products') || !Perm::isManager()) {
            deny($shared, 'Chỉ quản lý / quản trị gộp sản phẩm được.');
        }
        $keep = (int) ($_POST['keep'] ?? 0);
        $okN = 0; $errs = [];
        foreach (array_unique(array_map('intval', (array) ($_POST['gop'] ?? []))) as $dup) {
            if ($dup === $keep || $dup <= 0) {
                continue;
            }
            $err = ProductDedupe::merge($keep, $dup);
            $err === null ? $okN++ : $errs[] = $err;
        }
        flash('rec', ($errs ? 'warn|' : 'ok|') . ($okN ? 'Đã gộp ' . $okN . ' sản phẩm vào sản phẩm giữ lại (phiếu kho, đơn bán, đơn mua, liên kết đã chuyển; sản phẩm bị gộp nằm trong Thùng rác).' : 'Chưa chọn sản phẩm nào để gộp.') . ($errs ? ' ' . implode(' ', $errs) : ''));
        redirect(url('sp-trung'));

    case 'ncc-trung-gop': // gộp nhà cung cấp trùng (quản lý kho)
        if ($method !== 'POST' || !Perm::can('suppliers') || !Perm::isManager()) {
            deny($shared, 'Chỉ quản lý / quản trị gộp nhà cung cấp được.');
        }
        $keep = (int) ($_POST['keep'] ?? 0);
        $okN = 0; $errs = [];
        foreach (array_unique(array_map('intval', (array) ($_POST['gop'] ?? []))) as $dup) {
            if ($dup === $keep || $dup <= 0) {
                continue;
            }
            $err = SupplierDedupe::merge($keep, $dup);
            $err === null ? $okN++ : $errs[] = $err;
        }
        flash('rec', ($errs ? 'warn|' : 'ok|') . ($okN ? 'Đã gộp ' . $okN . ' nhà cung cấp vào NCC giữ lại (đơn mua, phiếu kho, bình luận đã chuyển; NCC bị gộp nằm trong Thùng rác).' : 'Chưa chọn nhà cung cấp nào để gộp.') . ($errs ? ' ' . implode(' ', $errs) : ''));
        redirect(url('ncc-trung'));

    case 'khach-trung-gop': // gộp khách trùng (quản lý)
        if ($method !== 'POST' || !Perm::can('customers') || !Perm::isManager()) {
            deny($shared, 'Chỉ quản lý / quản trị gộp khách được.');
        }
        $keep = (int) ($_POST['keep'] ?? 0);
        $okN = 0; $errs = [];
        foreach (array_unique(array_map('intval', (array) ($_POST['gop'] ?? []))) as $dup) {
            if ($dup === $keep || $dup <= 0) {
                continue;
            }
            $err = Dedupe::merge($keep, $dup);
            $err === null ? $okN++ : $errs[] = $err;
        }
        flash('rec', ($errs ? 'warn|' : 'ok|') . ($okN ? 'Đã gộp ' . $okN . ' khách vào khách giữ lại (đơn hàng, cơ hội, phiếu thu, CSKH, bình luận đã chuyển; khách bị gộp nằm trong Thùng rác).' : 'Chưa chọn khách nào để gộp.') . ($errs ? ' ' . implode(' ', $errs) : ''));
        redirect(url('khach-trung'));

    case 'ql-keo': // kéo thẻ sang giai đoạn / trạng thái khác (dạng thẻ)
        if (!$def || $method !== 'POST') {
            json_out(['ok' => false, 'error' => 'Sai yêu cầu.']);
        }
        $err = Board::move($e, $id, (string) ($_POST['to'] ?? ''));
        json_out(['ok' => $err === null, 'error' => $err]);

    case 'ql-hang-loat': // đổi trạng thái / người phụ trách... cho nhiều bản ghi cùng lúc (quản lý)
        $back = safe_back($_POST['back'] ?? null, url('ql', ['e' => $e]));
        if (!$def || $method !== 'POST' || !Perm::can(Perm::of($def)) || !Perm::isManager()) {
            deny($shared, 'Chỉ quản lý / quản trị đổi hàng loạt được.');
        }
        $field = (string) ($_POST['field'] ?? '');
        $ids = array_slice(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))), 0, 200);
        if (!$ids || !isset(Records::bulkFields($def)[$field])) {
            flash('rec', 'bad|Chọn ít nhất 1 dòng và trường cần đổi.');
            redirect($back);
        }
        $okN = 0; $errs = []; $moved = 0;
        $val = (string) ($_POST['value'] ?? '');
        Notify::$mute = true; // không gửi N thông báo cho N dòng
        try {
            foreach ($ids as $rid) {
                $row = Records::find($e, $rid);
                if (!$row || !Perm::canEdit($def, $row)) {
                    continue;
                }
                $err = Records::setField($e, $rid, $field, $val);
                $err === null ? $okN++ : $errs[$err] = true;
                $moved += $err === null && (string) ($row[$field] ?? '') !== $val ? 1 : 0;
            }
        } finally {
            Notify::$mute = false;
        }
        // Dời ngày hàng loạt (hạn việc, hạn dự án, ngày chốt...) => mỗi người phụ trách nhận 1 tin tổng hợp (thông báo từng dòng đang tắt)
        if ($moved && in_array($def['fields'][$field]['type'] ?? '', ['date', 'datetime'], true) && ($oc = $def['own'][0] ?? ($def['overdue']['who'] ?? null))) {
            $by = [];
            foreach (Records::query('SELECT `' . $oc . '` u FROM `' . $def['table'] . '` WHERE id IN (' . implode(',', $ids) . ')') as $r) {
                if (($r['u'] ?? '') !== '' && $r['u'] !== (Perm::me()['username'] ?? '')) {
                    $by[(string) $r['u']] = ($by[(string) $r['u']] ?? 0) + 1;
                }
            }
            $when = $val === '' ? 'bỏ trống' : date(($def['fields'][$field]['type'] === 'datetime' ? 'H:i ' : '') . 'd/m/Y', strtotime(str_replace('T', ' ', $val)));
            foreach ($by as $u => $n) {
                Notify::send($u, 'clock', Perm::me()['name'] . ' đổi ' . mb_strtolower(Records::colLabel($def, $field)) . ' của ' . $n . ' ' . $def['one'] . ' của bạn thành ' . $when . '.', url('ql', ['e' => $e, 'mine' => 1]));
            }
        }
        // Giao hàng loạt cho 1 người => 1 tin tổng hợp
        if ($moved && ($def['fields'][$field]['type'] ?? '') === 'user' && $val !== '' && $val !== (Perm::me()['username'] ?? '')) {
            Notify::send($val, 'assign', Perm::me()['name'] . ' giao ' . $moved . ' ' . $def['one'] . ' cho anh/chị (' . Records::colLabel($def, $field) . ')', url('ql', ['e' => $e, $field => $val]));
        }
        flash('rec', ($errs ? 'warn|' : 'ok|') . 'Đã cập nhật ' . $okN . '/' . count($ids) . ' ' . $def['one'] . ' (' . Records::colLabel($def, $field) . ').' . ($errs ? ' Lỗi: ' . implode(' ', array_keys($errs)) : ''));
        redirect($back);

    case 'tre-han-nhac': // quản lý nhắc mọi người đang trễ hạn (mỗi người 1 tin gom mọi loại)
        if ($method !== 'POST' || !Perm::isManager()) {
            deny($shared, 'Chỉ quản lý / quản trị nhắc được.');
        }
        $r = LateBoard::nudgeAll((string) $user['name'], (string) $user['username']);
        if (is_int($r)) {
            Records::log('nhac', 'tasks', 0, 'Nhắc ' . $r . ' người đang trễ hạn');
        }
        flash('rec', is_int($r) ? 'ok|Đã nhắc ' . $r . ' người đang trễ hạn (mỗi người 1 tin).' : 'warn|' . $r);
        redirect(url('giao-viec') . '#tre-han-theo-nguoi');

    case 'ql-doi-han-nhanh': // mục quá hạn: dời hạn nhanh +1 / +3 / +7 ngày tính từ hôm nay (giữ giờ nếu hạn có giờ)
        $id = (int) ($_POST['id'] ?? 0);
        $back = safe_back($_POST['back'] ?? null, url('ql', ['e' => $e, 'id' => $id]));
        $o = $def['overdue'] ?? null;
        $row = $o && $method === 'POST' ? Records::find($e, $id) : null;
        $days = (int) ($_POST['days'] ?? 0);
        if (!$row || !Perm::can(Perm::of($def)) || !Perm::canEdit($def, $row) || !in_array($days, [1, 3, 7], true)) {
            deny($shared, 'Không dời hạn được.');
        }
        $me = (string) (Perm::me()['username'] ?? '');
        if ($e === 'tasks' && ($row['assignee'] ?? '') === $me && ($row['created_by'] ?? '') !== $me && !Perm::isManager()) {
            flash('rec', 'warn|Việc người khác giao: bấm "Xin dời hạn" để người giao đồng ý.');
            redirect($back);
        }
        $col = $o['col'];
        $isDt = ($def['fields'][$col]['type'] ?? '') === 'datetime';
        $old = (string) ($row[$col] ?? '');
        $new = date('Y-m-d', strtotime('+' . $days . ' day')) . ($isDt ? 'T' . ($old !== '' && date('H:i', strtotime($old)) !== '00:00' ? date('H:i', strtotime($old)) : '17:00') : '');
        Notify::$mute = true;
        try {
            $err = Records::setField($e, $id, $col, $new, 'dời hạn nhanh +' . $days . ' ngày');
        } finally {
            Notify::$mute = false;
        }
        if ($err !== null) {
            flash('rec', 'bad|' . $err);
            redirect($back);
        }
        $when = date(($isDt ? 'H:i ' : '') . 'd/m/Y', strtotime(str_replace('T', ' ', $new)));
        $who = (string) ($row[$o['who']] ?? '');
        if ($who !== '' && $who !== $me) {
            Notify::send($who, 'clock', Perm::me()['name'] . ' dời ' . mb_strtolower(Records::colLabel($def, $col)) . ' ' . $def['one'] . ' "' . mb_strimwidth((string) ($row[$def['label']] ?? ''), 0, 60, '…') . '" sang ' . $when . '.', url('ql', ['e' => $e, 'id' => $id]));
        }
        flash('rec', 'ok|Đã dời ' . mb_strtolower(Records::colLabel($def, $col)) . ' sang ' . $when . '.');
        redirect($back);

    case 'ql-nhap-mau': // tệp CSV mẫu (dòng tiêu đề) để điền rồi nhập lại
        if (!$def || !Perm::can(Perm::of($def)) || !Perm::isManager()) {
            deny($shared);
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="mau-nhap-' . $e . '.csv"');
        echo "\xEF\xBB\xBF" . Import::template($def);
        exit;

    case 'ql-nhap': // nhập hàng loạt từ Excel / CSV / dán bảng (quản lý)
        if (!$def || !Perm::can(Perm::of($def)) || !Perm::isManager() || in_array($e, ['orders', 'purchase_orders'], true)) {
            deny($shared, 'Chỉ quản lý / quản trị nhập hàng loạt được (đơn hàng nhập từng đơn vì có dòng sản phẩm).');
        }
        $res = null; $step = 'chon';
        if ($method === 'POST') {
            $text = (string) ($_POST['dan'] ?? '');
            $f = $_FILES['tep'] ?? null;
            if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && ($f['size'] ?? 0) <= 2_000_000) {
                $text = (string) file_get_contents((string) $f['tmp_name']);
            }
            if (($_POST['buoc'] ?? '') === 'luu') {
                $text = (string) ($_SESSION['ka_import'][$e] ?? '');
            }
            $rows = Import::parse($text);
            if (count($rows) < 2) {
                flash('rec', 'bad|Chưa có dữ liệu: cần dòng tiêu đề + ít nhất 1 dòng. Excel: Tệp › Lưu thành › CSV UTF-8, hoặc chọn vùng bảng rồi dán vào ô.');
                redirect(url('ql-nhap', ['e' => $e]));
            }
            if (($_POST['buoc'] ?? '') === 'luu') {
                $res = Import::run($e, $rows, false);
                unset($_SESSION['ka_import'][$e]);
                Records::log('tao', $e, 0, 'Nhập hàng loạt ' . $def['title'] . ': ' . $res['ok'] . '/' . $res['total'] . ' dòng thành công');
                flash('rec', ($res['errors'] ? 'warn|' : 'ok|') . 'Đã nhập ' . $res['ok'] . '/' . $res['total'] . ' ' . $def['one'] . '.' . ($res['errors'] ? ' ' . count($res['errors']) . ' dòng lỗi (xem danh sách bên dưới).' : ''));
                $step = 'xong';
            } else {
                $_SESSION['ka_import'][$e] = mb_substr($text, 0, 1_500_000);
                $res = Import::run($e, $rows, true);
                $step = 'xem';
            }
        }
        render_page($shared, 'Nhập ' . $def['title'], $def['page'] ?? '', view('records/import', $shared + ['def' => $def, 'res' => $res, 'step' => $step,
            'rows' => $res ? array_slice(Import::parse((string) ($_SESSION['ka_import'][$e] ?? ($text ?? ''))), 0, 6) : [], 'flash' => flash('rec')]));

    case 'bang-luong-luu': // lưu phụ cấp / thưởng / khấu trừ / ghi chú + mức phạt đi trễ
    case 'bang-luong-chot': // chốt lương => phiếu chi Chờ duyệt từng người
    case 'bang-luong-mo': // mở lại 1 dòng đã chốt
        $ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($_POST['thang'] ?? '')) ? (string) $_POST['thang'] : date('Y-m');
        $back = url('bang-luong', ['thang' => $ym]);
        if ($method !== 'POST' || !Payroll::canSee()) {
            deny($shared, 'Chỉ CEO / CFO / quản lý tài chính làm bảng lương.');
        }
        if ($page === 'bang-luong-luu') {
            $n = Payroll::save($ym, (array) ($_POST['r'] ?? []));
            if (isset($_POST['late_fine'])) {
                Settings::set('payroll_late_fine', (string) max(0, (int) Records::parse(['type' => 'money'], is_string($_POST['late_fine']) ? $_POST['late_fine'] : '')));
            }
            Records::log('sua', 'bang-luong', 0, 'Cập nhật bảng lương tháng ' . $ym . ' (' . $n . ' người)');
            flash('rec', 'ok|Đã lưu bảng lương tháng ' . date('m/Y', strtotime($ym . '-01')) . '.');
        } elseif ($page === 'bang-luong-chot') {
            $r = Payroll::lock($ym);
            flash('rec', $r['n'] ? 'ok|Đã chốt lương ' . $r['n'] . ' người, tổng ' . vnd($r['total']) . '. Phiếu chi "Lương & thưởng" đang Chờ duyệt ở Thu – Chi; mỗi người đã nhận thông báo phiếu lương.' : 'warn|Không có dòng nào cần chốt (đã chốt hết hoặc thực nhận bằng 0).');
        } else {
            $err = Payroll::unlock($ym, (string) ($_POST['nguoi'] ?? ''));
            flash('rec', $err ? 'bad|' . $err : 'ok|Đã mở lại, phiếu chi cũ chuyển Đã huỷ. Sửa xong bấm Chốt lương lại.');
        }
        redirect($back);

    case 'ban-giao': // chuyển việc / khách / cơ hội... của 1 người sang người khác
        $from = (string) ($_POST['tu'] ?? '');
        $to = (string) ($_POST['den'] ?? '');
        $back = safe_back($_POST['back'] ?? null, url('nhan-su') . '#ban-giao');
        if ($method !== 'POST' || !Handover::can()) {
            deny($shared, 'Chỉ quản lý bàn giao được.');
        }
        $done = Handover::transfer($from, $to, (array) ($_POST['loai'] ?? []));
        flash('rec', $done ? 'ok|Đã bàn giao cho ' . (Users::names()[$to] ?? $to) . ': ' . implode(', ', array_map(static fn ($k, $n) => num($n) . ' ' . mb_strtolower(Handover::KINDS[$k][0]), array_keys($done), $done)) . '.'
            : 'warn|Chưa bàn giao được: chọn người nhận (khác người bàn giao, tài khoản đang hoạt động) và ít nhất 1 mục còn mở.');
        redirect($back);

    case 'gia-cap-luu': // chính sách giá theo loại khách
        if ($method !== 'POST' || !Perm::isManager() || !Perm::can('promotions')) {
            deny($shared, 'Chỉ quản lý kinh doanh cài chính sách giá.');
        }
        $pt = PriceTier::set($_POST);
        Records::log('sua', 'customers', 0, 'Cài chính sách giá theo loại khách: ' . implode(', ', array_map(static fn ($k, $t) => $k . ' ' . PriceTier::label($t), array_keys($pt), $pt)));
        flash('rec', 'ok|Đã lưu chính sách giá. Đơn mới tự điền đơn giá theo loại khách.');
        redirect(url('kinh-doanh') . '#chinh-sach-gia');

    case 'cham-cong-bam': // vào ca / ra ca cho chính mình
        if ($method !== 'POST' || !Perm::canPage('cham-cong') || empty($user['username'])) {
            deny($shared, 'Bạn chưa đăng nhập hoặc không có quyền chấm công.');
        }
        $r = Attendance::punch((string) $user['username']);
        if ($r['kind'] === 'blocked') {
            flash('rec', 'bad|' . $r['msg']);
            redirect(url('cham-cong'));
        }
        flash('rec', $r['kind'] === 'in' ? ($r['late'] ? 'warn|Đã vào ca lúc ' . $r['time'] . ', trễ ' . $r['late'] . ' phút.' : 'ok|Đã vào ca lúc ' . $r['time'] . '. Chúc một ngày làm việc tốt!')
            : ($r['kind'] === 'out' ? ($r['early'] ? 'warn|Đã ra ca lúc ' . $r['time'] . ', về sớm ' . $r['early'] . ' phút' : 'ok|Đã ra ca lúc ' . $r['time']) . ' · làm ' . num($r['hours'], 1) . ' giờ hôm nay.'
            : 'warn|Bạn vừa vào ca lúc ' . $r['time'] . ', đợi ít nhất 1 phút mới ra ca được.'));
        redirect(url('cham-cong'));

    case 'cham-cong-sua': // quản lý sửa / bù giờ chấm công (bắt buộc lý do)
        $back = url('cham-cong', array_filter(['thang' => substr((string) ($_POST['ngay'] ?? ''), 0, 7) ?: null, 'nguoi' => $_POST['nguoi'] ?? null]));
        if ($method !== 'POST' || !Attendance::canManage()) {
            deny($shared, 'Chỉ quản lý sửa được chấm công.');
        }
        $err = Attendance::fix((string) ($_POST['nguoi'] ?? ''), (string) ($_POST['ngay'] ?? ''), trim((string) ($_POST['vao'] ?? '')), trim((string) ($_POST['ra'] ?? '')), (string) ($_POST['ly_do'] ?? ''));
        flash('rec', $err ? 'bad|' . $err : 'ok|Đã lưu giờ chấm công (có ghi nhật ký).');
        redirect($back);

    case 'cham-cong-cai': // giờ làm, phút cho phép trễ, làm thứ 7
        if ($method !== 'POST' || !Attendance::canManage()) {
            deny($shared, 'Chỉ quản lý cài được giờ làm.');
        }
        $c = Attendance::setConf($_POST);
        Records::log('sua', 'cham-cong', 0, 'Cài giờ làm ' . $c['start'] . '–' . $c['end'] . ', cho trễ ' . $c['grace'] . ' phút' . ($c['sat'] ? ', làm thứ 7' : ', nghỉ thứ 7'));
        flash('rec', 'ok|Đã lưu giờ làm: ' . $c['start'] . ' – ' . $c['end'] . ', cho trễ ' . $c['grace'] . ' phút.');
        redirect(url('cham-cong') . '#cai-dat');

    case 'cham-cong-wifi': // wifi công ty được chấm công: lưu mạng đang dùng / xoá / bật tắt
        if ($method !== 'POST' || !Attendance::canManage()) {
            deny($shared, 'Chỉ quản lý cài được wifi công ty.');
        }
        switch ((string) ($_POST['action'] ?? '')) {
            case 'add':
                $err = OfficeNet::add((string) ($_POST['label'] ?? ''));
                flash('rec', $err ? 'bad|' . $err : 'ok|Đã lưu wifi công ty.' . (OfficeNet::active() ? ' Từ giờ chỉ chấm công, điểm danh được khi dùng wifi này.' : ' Bật bắt buộc wifi để bắt đầu áp dụng.'));
                break;
            case 'remove':
                flash('rec', OfficeNet::remove((string) ($_POST['net'] ?? '')) ? 'ok|Đã xoá mạng khỏi danh sách wifi công ty.' : 'bad|Không tìm thấy mạng này.');
                break;
            case 'on':
            case 'off':
                OfficeNet::toggle($_POST['action'] === 'on');
                flash('rec', $_POST['action'] === 'on' ? 'ok|Đã bật: chấm công, điểm danh phải dùng wifi công ty.' : 'ok|Đã tắt: chấm công, điểm danh ở mạng nào cũng được.');
        }
        redirect(url('cham-cong') . '#wifi');

    case 'cham-cong-csv': // xuất bảng công tháng (quản lý)
        if (!Attendance::canManage()) {
            deny($shared, 'Chỉ quản lý xuất được bảng công.');
        }
        $ym = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['thang'] ?? '')) ? (string) $_GET['thang'] : date('Y-m');
        $rows = Attendance::month($ym);
        Records::log('xuat', 'cham-cong', 0, 'Xuất bảng công tháng ' . $ym);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="bang-cong-' . $ym . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        $days = $rows ? array_keys($rows[0]['days']) : [];
        fputcsv($out, array_merge(['Tài khoản', 'Họ tên', 'Ngày làm việc', 'Ngày có mặt', 'Lần trễ', 'Phút trễ', 'Lần về sớm', 'Quên ra ca', 'Vắng không phép', 'Nghỉ phép', 'Giờ làm'], array_map(static fn ($d) => substr($d, 8, 2), $days)));
        foreach ($rows as $r) {
            fputcsv($out, array_map(static fn ($v) => csv_safe((string) $v), array_merge([$r['user'], $r['name'], $r['work'], $r['present'], $r['late'], $r['late_min'], $r['early'], $r['no_out'], $r['absent'], $r['leave'], $r['hours']], array_values($r['days']))));
        }
        exit;

    case 'chuyen-kho-luu': // chuyển hàng giữa 2 kho => phiếu xuất + phiếu nhập
        $from = (int) ($_POST['tu'] ?? 0);
        $to = (int) ($_POST['den'] ?? 0);
        $back = url('chuyen-kho', array_filter(['tu' => $from ?: null, 'den' => $to ?: null]));
        if ($method !== 'POST' || !Perm::can('chuyen-kho')) {
            deny($shared, 'Bạn không có quyền kho.');
        }
        if (!Perm::isManager() && !($from && Records::query('SELECT 1 FROM ka_warehouses WHERE id IN (?, ?) AND manager = ?', [$from, $to, Perm::me()['username']]))) {
            deny($shared, 'Chỉ quản lý hoặc thủ kho của kho đi / kho nhận chuyển kho được.');
        }
        $res = StockTransfer::apply($from, $to, (array) ($_POST['sl'] ?? []), trim((string) ($_POST['ghi_chu'] ?? '')));
        flash('rec', ($res['errors'] ? ($res['lines'] ? 'warn|' : 'bad|') : 'ok|') . ($res['lines'] ? 'Đã chuyển ' . $res['lines'] . ' SKU (' . StockCount::n($res['qty']) . ' sản phẩm), chứng từ ' . $res['ref'] . '.' : ($res['errors'] ? '' : 'Chưa nhập số lượng nào.'))
            . ($res['errors'] ? ' ' . implode('; ', array_slice($res['errors'], 0, 5)) : ''));
        redirect($back);

    case 'kiem-ke-in': // phiếu đếm kiểm kê in giấy (mặc định đếm mù: ẩn tồn hệ thống)
        if (!Perm::can('kiem-ke')) {
            deny($shared, 'Bạn không có quyền kho.');
        }
        $whs = Records::options('warehouses');
        $wh = (int) ($_GET['kho'] ?? 0);
        $wh = isset($whs[$wh]) ? $wh : 0;
        echo view('records/print-count', ['rows' => StockCount::rows($wh ?: null), 'co' => OrderPrint::company(), 'wn' => $wh ? (string) $whs[$wh] : 'Tất cả kho', 'blind' => empty($_GET['ton']), 'wh' => $wh]);
        exit;

    case 'kiem-ke-luu': // ghi kết quả kiểm kê => phiếu điều chỉnh cho phần chênh lệch
        $wh = (int) ($_POST['kho'] ?? 0);
        $back = url('kiem-ke', array_filter(['kho' => $wh ?: null]));
        if ($method !== 'POST' || !Perm::can('kiem-ke')) {
            deny($shared, 'Bạn không có quyền kho.');
        }
        if (!Perm::isManager() && !($wh && Records::query('SELECT 1 FROM ka_warehouses WHERE id = ? AND manager = ?', [$wh, Perm::me()['username']]))) {
            deny($shared, 'Chỉ quản lý hoặc thủ kho của kho này ghi kiểm kê được.');
        }
        $res = StockCount::apply((array) ($_POST['dem'] ?? []), $wh ?: null, trim((string) ($_POST['ghi_chu'] ?? '')));
        flash('rec', ($res['errors'] ? 'warn|' : 'ok|') . ($res['lines'] ? 'Đã tạo ' . $res['lines'] . ' phiếu điều chỉnh: tăng ' . StockCount::n($res['up']) . ', giảm ' . StockCount::n($res['down'])
            . (Perm::isManager() && $res['value'] != 0 ? ', giá trị chênh ' . vnd($res['value']) : '') . '.' : 'Số đếm khớp hệ thống, không cần điều chỉnh.') . ($res['errors'] ? ' Lỗi: ' . implode('; ', array_slice($res['errors'], 0, 5)) : ''));
        redirect($back);

    case 'hh-ban-luu': // CEO / quản lý tài chính cài % hoa hồng nhân viên bán
        if ($method !== 'POST' || !Commission::canSet()) {
            deny($shared, 'Chỉ CEO / quản lý tài chính cài được hoa hồng.');
        }
        $c = Commission::set($_POST);
        Records::log('sua', 'orders', 0, 'Cài hoa hồng nhân viên bán: ' . num($c['pct'], 1) . '% ' . Commission::BASES[$c['base']] . ($c['users'] ? ', ' . count($c['users']) . ' mức riêng' : ''));
        flash('rec', 'ok|Đã lưu cách tính hoa hồng.');
        redirect(url('kinh-doanh') . '#thanh-tich');

    case 'don-hoa-don': // hoá đơn VAT của đơn: đánh dấu cần / không cần, lưu số hoá đơn (=> Đã xuất)
        $order = $id ? Records::find('orders', $id) : null;
        $odef = Records::def('orders');
        if (!$order || $method !== 'POST' || !(Perm::can('transactions') || (Perm::can(Perm::of($odef)) && Perm::canEdit($odef, $order)))) {
            deny($shared, 'Bạn không sửa được hoá đơn của đơn này.');
        }
        $op = (string) ($_POST['op'] ?? '');
        if ($op === 'can' || $op === 'khong') {
            $err = Records::setField('orders', $id, 'vat_invoice', $op === 'can' ? 'Cần xuất' : 'Không cần', 'hoá đơn');
            flash('rec', $err !== null ? 'bad|' . $err : ($op === 'can' ? 'ok|Đã đánh dấu đơn cần xuất hoá đơn: kế toán thấy trong Tài chính.' : 'info|Đã bỏ đánh dấu xuất hoá đơn.'));
        } else {
            $no = trim(mb_substr((string) ($_POST['invoice_no'] ?? ''), 0, 40));
            $dt = (string) ($_POST['invoice_date'] ?? '');
            $err = $no === '' ? 'Nhập số hoá đơn.' : null;
            $err ??= Records::setField('orders', $id, 'invoice_date', preg_match('/^\d{4}-\d{2}-\d{2}$/', $dt) ? $dt : date('Y-m-d'), 'hoá đơn');
            $err ??= Records::setField('orders', $id, 'invoice_no', $no, 'hoá đơn');
            $err ??= Records::setField('orders', $id, 'vat_invoice', 'Đã xuất', 'hoá đơn');
            flash('rec', $err !== null ? 'bad|' . $err : 'ok|Đã lưu hoá đơn số ' . $no . '.');
        }
        redirect(url('ql', ['e' => 'orders', 'id' => $id]) . '#hoa-don');

    case 'don-van-don': // lưu đơn vị vận chuyển + mã vận đơn; đơn Mới / Đã xác nhận => "Đang giao"
        $order = $id ? Records::find('orders', $id) : null;
        $odef = Records::def('orders');
        $back = url('ql', ['e' => 'orders', 'id' => $id]);
        if (!$order || $method !== 'POST' || !Perm::can(Perm::of($odef)) || !Perm::canEdit($odef, $order)) {
            deny($shared, 'Bạn không sửa được đơn này.');
        }
        $trk = trim(mb_substr((string) ($_POST['tracking_no'] ?? ''), 0, 60));
        $car = (string) ($_POST['carrier'] ?? '');
        $err = $trk === '' ? 'Nhập mã vận đơn.' : null;
        if (!$err && in_array($car, $odef['fields']['carrier']['options'], true)) {
            $err = Records::setField('orders', $id, 'carrier', $car, 'vận chuyển');
        }
        $err ??= Records::setField('orders', $id, 'tracking_no', $trk, 'vận chuyển');
        $moved = false;
        if (!$err && in_array($order['status'], ['Mới', 'Đã xác nhận'], true)) {
            $err = Records::setField('orders', $id, 'status', 'Đang giao', 'gửi hàng');
            $moved = !$err;
        }
        flash('rec', $err ? 'bad|' . $err : 'ok|Đã lưu mã vận đơn ' . $trk . ($moved ? ', đơn chuyển "Đang giao".' : '.'));
        redirect($back);

    case 'don-mua-tra-hang': // trả hàng lỗi / thừa cho NCC => giảm đơn mua, xuất kho, NCC hoàn tiền nếu đã trả thừa
        $po = $id ? Records::find('purchase_orders', $id) : null;
        $pdef = Records::def('purchase_orders');
        $back = url('ql', ['e' => 'purchase_orders', 'id' => $id]);
        if (!$po || $method !== 'POST' || !Perm::can(Perm::of($pdef)) || !Perm::canEdit($pdef, $po)) {
            deny($shared, 'Bạn không sửa được đơn mua này.');
        }
        [$err, $val, $ref] = OrderReturn::toSupplier($id, (array) ($_POST['tra'] ?? []), (string) ($_POST['ly_do'] ?? ''), !empty($_POST['hoan']), (string) ($_POST['account'] ?? ''));
        flash('rec', $err ? 'bad|' . $err : 'ok|Đã ghi trả hàng NCC ' . vnd($val) . ': đơn mua đã giảm, hàng đã xuất kho (phiếu TN-' . $po['code'] . ').' . ($ref > 0 ? ' Đã tạo phiếu thu NCC hoàn ' . vnd($ref) . '.' : ''));
        redirect($back);

    case 'don-tra-hang': // khách trả hàng cho đơn đã giao => giảm đơn, nhập lại kho, hoàn tiền nếu đã thu thừa
        $order = $id ? Records::find('orders', $id) : null;
        $odef = Records::def('orders');
        $back = url('ql', ['e' => 'orders', 'id' => $id]);
        if (!$order || $method !== 'POST' || !Perm::can(Perm::of($odef)) || !Perm::canEdit($odef, $order)) {
            deny($shared, 'Bạn không sửa được đơn này.');
        }
        [$err, $val, $ref] = OrderReturn::apply($id, (array) ($_POST['tra'] ?? []), (string) ($_POST['ly_do'] ?? ''), !empty($_POST['hoan']), (string) ($_POST['account'] ?? ''));
        flash('rec', $err ? 'bad|' . $err : 'ok|Đã ghi khách trả hàng ' . vnd($val) . ': đơn đã giảm, hàng đã nhập lại kho (phiếu TH-' . $order['code'] . ').' . ($ref > 0 ? ' Đã tạo phiếu chi hoàn ' . vnd($ref) . ' cho khách.' : ''));
        redirect($back);

    case 'don-thu-tien': // ghi nhận khách trả tiền cho 1 đơn => cộng "Đã thanh toán" + tự tạo phiếu thu
        $order = $id ? Records::find('orders', $id) : null;
        $odef = Records::def('orders');
        $back = url('ql', ['e' => 'orders', 'id' => $id]);
        if (!$order || $method !== 'POST' || !Perm::can(Perm::of($odef)) || !Perm::canEdit($odef, $order)) {
            deny($shared, 'Bạn không sửa được đơn này.');
        }
        $left = round((float) $order['total'] - (float) $order['paid']);
        $amt = (float) (Records::parse(['type' => 'money'], (string) ($_POST['amount'] ?? '')) ?? 0);
        if ($order['status'] === 'Đã huỷ' || $left <= 0) {
            flash('rec', 'warn|Đơn đã huỷ hoặc đã thu đủ.');
            redirect($back);
        }
        if ($amt <= 0 || $amt > $left) {
            flash('rec', 'bad|Số tiền phải lớn hơn 0 và không quá số còn phải thu (' . vnd($left) . ').');
            redirect($back);
        }
        $acc = (string) ($_POST['account'] ?? '');
        Hooks::$payAccount = in_array($acc, ['Tiền mặt', 'Ngân hàng', 'Ví sàn TMĐT'], true) ? $acc : 'Ngân hàng';
        $err = Records::setField('orders', $id, 'paid', (string) round((float) $order['paid'] + $amt), 'thu tiền');
        Hooks::$payAccount = null;
        flash('rec', $err ? 'bad|' . $err : 'ok|Đã ghi nhận thu ' . vnd($amt) . ', tự tạo phiếu thu trong Tài chính.' . ($amt >= $left ? ' Đơn đã thu đủ.' : ' Còn phải thu ' . vnd($left - $amt) . '.'));
        redirect($back);

    case 'ql-save':
        if (!$def || $method !== 'POST' || !Perm::can(Perm::of($def))) {
            deny($shared);
        }
        $row = $id ? Records::find($e, $id) : null;
        if ($row && !Perm::canEdit($def, $row)) {
            deny($shared, 'Bạn chỉ sửa được dữ liệu do mình tạo hoặc được giao.');
        }
        if ($row && isset($_POST['_ver']) && ($chg = Records::changedSince($e, $id, (int) $_POST['_ver']))) { // người khác vừa sửa trong lúc mình đang mở: báo trước, không đè âm thầm
            flash('rec', 'bad|' . $chg . ' Bên dưới vẫn là nội dung bạn đang gõ: bấm Lưu lần nữa để dùng bản của bạn, hoặc mở lại mục này để xem bản mới.');
            $_SESSION['_old_input'] = $_POST;
            redirect(url('ql', ['e' => $e, 'id' => $id, 'sua' => 1, 'back' => $_POST['back'] ?? '']));
        }
        $submit = $e === 'contents' && ($_POST['after'] ?? '') === 'gui'; // nút "Gửi duyệt"
        if ($submit) {
            $hasFile = ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE || (!empty($row['file']) && empty($_POST['file__remove']));
            if (trim((string) ($_POST['script'] ?? '')) === '' && !$hasFile) {
                flash('rec', 'bad|Viết kịch bản hoặc đính kèm tệp trước khi gửi duyệt.');
                $_SESSION['_old_input'] = $_POST;
                redirect(url('ql', ['e' => $e] + ($row ? ['id' => $id] : ['new' => 1]) + ['back' => $_POST['back'] ?? '']));
            }
            $_POST['stage'] = 'Chờ duyệt';
        }
        try {
            [$newId, $err] = Records::save($e, $_POST, $row ? $id : null, $_FILES);
        } catch (Throwable $ex) {
            [$newId, $err] = [$id, 'Lỗi lưu dữ liệu: ' . $ex->getMessage()];
        }
        if ($err) {
            flash('rec', 'bad|' . $err);
            $_SESSION['_old_input'] = $_POST;
            redirect($row ? url('ql', ['e' => $e, 'id' => $id, 'sua' => 1]) : url('ql', ['e' => $e, 'new' => 1, 'back' => $_POST['back'] ?? '']));
        }
        flash('rec', $submit ? 'ok|Đã gửi duyệt. Có kết quả bạn sẽ nhận thông báo.' : 'ok|Đã lưu ' . $def['one'] . '.');
        if ($e === 'ideas' && !$row) {
            redirect(url('y-tuong', ['id' => $newId]));
        }
        if ($e === 'projects' && ($_POST['after'] ?? '') === '') {
            redirect(url('du-an', ['id' => $newId]));
        }
        if (($_POST['after'] ?? '') === 'new') {
            redirect(url('ql', ['e' => $e, 'new' => 1, 'back' => $_POST['back'] ?? '']));
        }
        redirect(($_POST['after'] ?? '') === 'back' ? safe_back($_POST['back'] ?? null, url('ql', ['e' => $e])) : url('ql', ['e' => $e, 'id' => $newId]));

    // ------------------------------------------------------------ Lấy toàn bộ SKU TikTok Shop vào Sản phẩm / SKU (giá vốn để trống)
    case 'sp-tiktok':
        if ($method !== 'POST') {
            redirect(url('ql', ['e' => 'products']));
        }
        try {
            $r = TikTokShop::importProducts();
            $n = (int) Records::scalar('SELECT COUNT(*) FROM tiktok_products');
            flash('rec', $n === 0 ? 'bad|Chưa có SKU TikTok nào trong CRM. Vào Thương mại điện tử > TikTok Shop bấm "Đồng bộ ngay" trước.'
                : 'ok|Đã lấy SKU TikTok Shop: thêm mới ' . $r['created'] . ' sản phẩm, cập nhật ' . $r['linked'] . ' sản phẩm có sẵn (chỉ điền ô Mã SKU TikTok / Giá bán lẻ còn trống), '
                . $r['existing'] . ' SKU đã có đủ' . (!empty($r['status']) ? ', cập nhật trạng thái ' . $r['status'] . ' sản phẩm theo TikTok' : '') . '. Giá vốn để trống, anh nhập dần.');
        } catch (Throwable $ex) {
            flash('rec', 'bad|Không lấy được SKU TikTok: ' . $ex->getMessage());
        }
        redirect(url('ql', ['e' => 'products']));

    // ------------------------------------------------------------ Lấy toàn bộ SKU Shopee vào Sản phẩm / SKU (giá vốn để trống)
    case 'sp-shopee':
        if ($method !== 'POST') {
            redirect(url('ql', ['e' => 'products']));
        }
        try {
            $r = Shopee::importProducts();
            $n = (int) Records::scalar('SELECT COUNT(*) FROM shopee_products');
            flash('rec', $n === 0 ? 'bad|Chưa có SKU Shopee nào trong CRM. Kết nối shop ở Thương mại điện tử > Shopee trước (hệ thống tự đồng bộ mỗi 10 phút).'
                : 'ok|Đã lấy SKU Shopee: thêm mới ' . $r['created'] . ' sản phẩm, cập nhật ' . $r['linked'] . ' sản phẩm có sẵn (chỉ điền ô Mã SKU Shopee / Giá bán lẻ còn trống), '
                . $r['existing'] . ' SKU đã có đủ. Giá vốn để trống, anh nhập dần.');
        } catch (Throwable $ex) {
            flash('rec', 'bad|Không lấy được SKU Shopee: ' . $ex->getMessage());
        }
        redirect(url('ql', ['e' => 'products']));

    // ------------------------------------------------------------ Giá vốn tự tính theo quy cách (gói / hộp...)
    case 'gia-von-quy-cach':
        if ($method !== 'POST' || !Perm::isManager()) {
            deny($shared, 'Chỉ Quản trị / Quản lý được đặt giá vốn theo quy cách.');
        }
        if (isset($_POST['ckey'])) { // bảng nhiều loại sản phẩm
            $rows = [];
            foreach ((array) $_POST['ckey'] as $i => $k) {
                $rows[] = [(string) $k, (string) ($_POST['unit'][$i] ?? ''), (string) ($_POST['unit_cost'][$i] ?? '')];
            }
            CostRules::saveRows($rows);
        } else {
            $units = [];
            foreach ((array) ($_POST['unit'] ?? []) as $i => $u) {
                $units[(string) $u] = (string) ($_POST['unit_cost'][$i] ?? '');
            }
            CostRules::save((string) ($_POST['scope'] ?? ''), $units);
        }
        $r = CostRules::apply();
        flash('rec', 'ok|Đã lưu quy cách. Điền giá vốn cho ' . $r['updated'] . ' SKU' . ($r['kept'] ? ', giữ nguyên ' . $r['kept'] . ' SKU anh đã nhập tay' : '')
            . ($r['unknown'] ? '. Chưa đọc được quy cách (nhập tay): ' . implode(', ', array_slice($r['unknown'], 0, 15)) . (count($r['unknown']) > 15 ? '…' : '') : '') . '.');
        redirect(url('ql', ['e' => 'products']));

    case 'ql-delete':
        $row = $def && $id ? Records::find($e, $id) : null;
        if (!$row || $method !== 'POST' || !Perm::canDelete($def, $row)) {
            deny($shared, 'Bạn chỉ xoá được dữ liệu do mình tạo (quản lý xoá được tất cả).');
        }
        Records::delete($e, $id);
        flash('rec', 'ok|Đã chuyển ' . $def['one'] . ' "' . ($row[$def['label']] ?? '') . '" vào Thùng rác (khôi phục được ở Cài đặt hệ thống > Thùng rác).');
        redirect(url('ql', ['e' => $e]));

    // ------------------------------------------------------------ Thùng rác: dữ liệu đã xoá, khôi phục được
    case 'thung-rac':
        $mods = array_keys(array_filter(Records::defs(), static fn ($d) => Perm::can(Perm::of($d))));
        $where = $mods ? ['entity IN (' . implode(',', array_fill(0, count($mods), '?')) . ')'] : ['1 = 0'];
        $args = $mods;
        if (!Perm::isManager()) { $where[] = 'deleted_by = ?'; $args[] = $user['username']; }
        $ent = in_array((string) ($_GET['e'] ?? ''), $mods, true) ? (string) $_GET['e'] : '';
        if ($ent !== '') { $where[] = 'entity = ?'; $args[] = $ent; }
        $q = trim((string) ($_GET['q'] ?? ''));
        if ($q !== '') { $where[] = 'label LIKE ?'; $args[] = '%' . $q . '%'; }
        $wsql = ' WHERE ' . implode(' AND ', $where);
        $per = 50;
        $total = (int) Records::scalar('SELECT COUNT(*) FROM ka_trash' . $wsql, $args);
        $pg = max(1, min((int) ($_GET['pg'] ?? 1), max(1, (int) ceil($total / $per))));
        $items = Records::query('SELECT id, entity, record_id, label, deleted_by, deleted_at FROM ka_trash' . $wsql . ' ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($pg - 1) * $per), $args);
        render_page($shared, 'Thùng rác', 'cai-dat', view('records/trash', $shared + ['items' => $items, 'total' => $total, 'pg' => $pg, 'per' => $per, 'ent' => $ent, 'q' => $q, 'mods' => $mods, 'flash' => flash('rec')]));

    case 'thung-rac-khoi-phuc':
        $tid = (int) ($_POST['id'] ?? 0);
        $t = $tid ? (Records::query('SELECT * FROM ka_trash WHERE id = ?', [$tid])[0] ?? null) : null;
        $tdef = $t ? Records::def($t['entity']) : null;
        if ($method !== 'POST' || !$t || !$tdef || !Perm::can(Perm::of($tdef)) || (!Perm::isManager() && $t['deleted_by'] !== $user['username'])) {
            deny($shared, 'Bạn chỉ khôi phục được mục do mình xoá (quản lý khôi phục được tất cả).');
        }
        $res = Records::restore($tid);
        if (is_string($res)) {
            flash('rec', 'bad|' . $res);
            redirect(url('thung-rac'));
        }
        flash('rec', 'ok|Đã khôi phục ' . $tdef['one'] . ' "' . $t['label'] . '".');
        redirect(url('ql', ['e' => $res[0], 'id' => $res[1]]));

    case 'ql-comment':
        $row = $def && $id ? Records::find($e, $id) : null;
        if (!$row || $method !== 'POST' || !Perm::can(Perm::of($def))) {
            deny($shared);
        }
        $body = trim((string) ($_POST['body'] ?? ''));
        if ($body !== '') {
            Records::addComment($e, $id, $body);
        }
        redirect(safe_back(strtok((string) ($_POST['back'] ?? ''), '#') ?: null, url('ql', ['e' => $e, 'id' => $id])) . '#binh-luan');

    // ------------------------------------------------------------ Trang dự án: tick việc xong / mở lại
    case 'du-an-viec':
        $def = Records::def('tasks');
        $row = $id ? Records::find('tasks', $id) : null;
        $to = (string) ($_POST['status'] ?? '');
        if (!$row || $method !== 'POST' || !Perm::canEdit($def, $row) || !in_array($to, $def['fields']['status']['options'], true)) {
            deny($shared, 'Bạn chỉ tick được việc mình được giao, mình tạo, hoặc khi là quản lý.');
        }
        if ($row['status'] !== $to) {
            $prog = $to === 'Hoàn thành' ? 100 : ($row['status'] === 'Hoàn thành' ? 0 : (float) $row['progress']);
            Records::pdo()->prepare('UPDATE ka_tasks SET status = ?, progress = ? WHERE id = ?')->execute([$to, $prog, $id]);
            Hooks::after('tasks', $id, $row, Records::find('tasks', $id));
            Records::log('sua', 'tasks', $id, 'Sửa công việc "' . $row['title'] . '": Trạng thái ' . $row['status'] . ' → ' . $to);
            flash('rec', 'ok|' . ($to === 'Hoàn thành' ? 'Đã xong: ' : 'Mở lại: ') . $row['title']);
        }
        redirect(safe_back($_POST['back'] ?? null, url('du-an', ['id' => (int) $row['project_id']])));

    case 'kh-goi': // ghi lại cuộc gọi khách (hồ sơ 360°)
        $c = $id ? Records::find('customers', $id) : null;
        if ($method !== 'POST' || !$c || !Perm::can('customers')) {
            deny($shared);
        }
        [$err, $tid] = CallLog::add($c, (string) ($_POST['kq'] ?? ''), (string) ($_POST['ghi_chu'] ?? ''), (string) ($_POST['hen'] ?? ''));
        if ($err === null && ($_POST['kq'] ?? '') === 'Đã chốt đơn' && Perm::can('orders')) { // chốt rồi => mở luôn đơn mới cho khách này
            flash('rec', 'ok|Đã ghi cuộc gọi. Lên đơn cho ' . $c['name'] . ' ngay bên dưới.');
            redirect(url('ql', ['e' => 'orders', 'new' => 1, 'customer_id' => $id, 'back' => url('ql', ['e' => 'customers', 'id' => $id])]));
        }
        flash('rec', $err !== null ? 'bad|' . $err : 'ok|Đã ghi cuộc gọi.' . ($tid ? ' Đã tạo việc "Gọi lại" cho bạn.' : ''));
        redirect(url('ql', ['e' => 'customers', 'id' => $id]) . '#goi');

    case 'ql-duyet-nhieu': // duyệt nhiều đề xuất đã chọn trên trang Phê duyệt
        if ($method !== 'POST') {
            deny($shared);
        }
        $okN = 0;
        $bad = [];
        foreach (array_slice(array_unique(array_map('intval', (array) ($_POST['ids'] ?? []))), 0, 100) as $aid) {
            $ar = $aid > 0 ? Records::find('approvals', $aid) : null;
            if (!$ar || $ar['status'] !== 'Chờ duyệt' || !approval_can($ar, $user)) {
                continue;
            }
            $why = approval_decide($ar, 'Đã duyệt', null, $user);
            $why === null ? $okN++ : $bad[] = '"' . mb_strimwidth((string) $ar['title'], 0, 40, '…') . '": ' . $why;
        }
        flash('rec', ($bad ? 'warn|' : 'ok|') . 'Đã duyệt ' . $okN . ' đề xuất.' . ($bad ? ' Chưa duyệt được: ' . implode('; ', $bad) : ''));
        redirect(url('phe-duyet'));

    case 'ql-duyet':
        $def = Records::def('approvals');
        $row = $id ? Records::find('approvals', $id) : null;
        $decision = (string) ($_POST['decision'] ?? '');
        if (!$row || $method !== 'POST' || !in_array($decision, ['Đã duyệt', 'Từ chối', 'Chờ duyệt'], true)
            || !approval_can($row, $user)) {
            deny($shared, 'Chỉ người được chỉ định duyệt (hoặc quản trị) mới duyệt được đề xuất này.');
        }
        if (($why = approval_decide($row, $decision, trim((string) ($_POST['note'] ?? '')) ?: null, $user)) !== null) {
            flash('rec', 'bad|' . $why);
            redirect(safe_back($_POST['back'] ?? null, url('ql', ['e' => 'approvals', 'id' => $id])));
        }
        flash('rec', 'ok|Đã cập nhật: ' . $decision . '.');
        redirect(safe_back($_POST['back'] ?? null, url('ql', ['e' => 'approvals', 'id' => $id])));

    case 'ql-csv':
        if (!$def || !Perm::can(Perm::of($def))) {
            deny($shared);
        }
        $filters = [];
        foreach ($def['filters'] ?? [] as $col) {
            $filters[$col] = (string) ($_GET[$col] ?? '');
        }
        if (($_GET['mine'] ?? '') === '1') {
            $filters[$def['own'][0] ?? $def['overdue']['who'] ?? 'created_by'] = $user['username'];
        }
        $csvWhere = ['q' => $_GET['q'] ?? '', 'filters' => $filters, 'limit' => 1000] + Records::andWhere(Records::andWhere(Records::andWhere(Records::andWhere(Records::andWhere(Records::dateRange($def, $_GET), Records::staleWhere($def, $_GET)), Records::overdueWhere($def, $_GET)), Records::unpaidWhere($def, $_GET)), Regions::where($def, $_GET)), DataQuality::where($def, $_GET));
        $rows = [];
        do { // đọc từng 1000 dòng tới hết (trước đây chỉ xuất 1000 dòng đầu mà không báo)
            $part = Records::rows($e, ['offset' => count($rows)] + $csvWhere);
            array_push($rows, ...$part);
        } while (count($part) === 1000 && count($rows) < 100000);
        Records::log('xuat', $e, 0, 'Xuất Excel ' . $def['title'] . ': ' . num(count($rows)) . ' dòng');
        $cols = array_merge(array_keys($def['fields']), array_keys($def['virtual'] ?? []), ['created_by', 'created_at']);
        $cols = array_values(array_filter($cols, static fn ($c) => empty($def['fields'][$c]['private']) || Perm::seesPrivate($def)));
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $e . '-' . date('Ymd-Hi') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // Excel đọc đúng tiếng Việt
        $od = $def['overdue'] ?? null; // danh sách có hạn => thêm cột "Số ngày trễ" (trống nếu chưa trễ / đã xong)
        fputcsv($out, array_merge(array_map(static fn ($c) => Records::colLabel($def, $c), $cols), $od ? ['Số ngày trễ'] : []));
        foreach ($rows as $r) {
            $late = $od && Records::isOverdue($def, $r) ? [(string) max(0, (int) floor((strtotime('today') - strtotime(date('Y-m-d', strtotime((string) $r[$od['col']])))) / 86400))] : ($od ? [''] : []);
            fputcsv($out, array_map('csv_safe', array_merge(array_map(static fn ($c) => Records::plain($def, $c, $r), $cols), $late)));
        }
        exit;

    case 'tep':
        $field = (string) ($_GET['f'] ?? '');
        $row = $def && $id ? Records::find($e, $id) : null;
        if (!$row || !Perm::canFile($def) || ($def['fields'][$field]['type'] ?? '') !== 'file' || empty($row[$field])) {
            deny($shared, 'Không tìm thấy tệp.');
        }
        $path = realpath(Records::uploadDir() . '/' . $row[$field]);
        if (!$path || !str_starts_with($path, realpath(Records::uploadDir()) . DIRECTORY_SEPARATOR)) {
            deny($shared, 'Không tìm thấy tệp.');
        }
        $name = preg_replace('/^[0-9a-f]{10}_/', '', basename($path));
        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        if (!empty($_GET['nho']) && $mime) { // ảnh nhỏ cho danh sách (ảnh gốc TikTok tới 2500px): ảnh nhỏ TikTok, hoặc tự thu nhỏ nếu có GD
            $thumb = $path . '.nho.jpg';
            if (!is_file($thumb) && function_exists('imagecreatefromstring') && ($src = @imagecreatefromstring((string) file_get_contents($path)))) {
                $w = imagesx($src); $h = imagesy($src); $s = 160 / max($w, $h, 1);
                $dst = imagecreatetruecolor(max(1, (int) round($w * min(1, $s))), max(1, (int) round($h * min(1, $s))));
                imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
                @imagejpeg($dst, $thumb, 82);
            }
            if (is_file($thumb)) {
                $path = $thumb;
                $mime = 'image/jpeg';
            }
        }
        if (!empty($_GET['xem']) && $mime) { // xem ảnh ngay trong trang (ảnh sản phẩm)
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . filesize($path));
            header('Cache-Control: private, max-age=86400');
            header('X-Content-Type-Options: nosniff');
            readfile($path);
            exit;
        }
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($path));
        header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name));
        readfile($path);
        exit;

    // ------------------------------------------------------------ Tài khoản & phân quyền
    case 'tai-khoan':
        if (!Perm::managesAccounts()) { // người khác chỉ xem danh sách
            unset($_GET['new'], $_GET['ds'], $_GET['emp']);
            $id = 0;
        }
        $edit = $id ? (array_values(array_filter(Users::all(), static fn ($u) => (int) $u['id'] === $id && Perm::canManageUser($u)))[0] ?? null) : null;
        $content = view('records/accounts', $shared + ['users' => Users::all(), 'edit' => $edit, 'isNew' => isset($_GET['new']), 'flash' => flash('rec')]);
        render_page($shared, 'Tài khoản & phân quyền', 'nhan-su', $content);

    case 'tai-khoan-luu':
        if (!Perm::managesAccounts() || $method !== 'POST') {
            deny($shared);
        }
        $level = is_string($_POST['level'] ?? null) && isset(Perm::LEVELS[$_POST['level']]) ? $_POST['level'] : 'staff';
        // Mục nhỏ được tích; biểu mẫu cũ (chỉ gửi phân hệ lớn) thì tính ra mục nhỏ của phân hệ đó
        $subs = isset($_POST['subs_form']) ? array_filter((array) ($_POST['subs'] ?? []), is_string(...)) : Perm::subsFor(['level' => 'staff', 'modules' => implode(',', array_filter((array) ($_POST['modules'] ?? []), is_string(...)))]);
        $admin = Perm::isAdmin();
        if (!$admin) { // người được uỷ quyền: chỉ nhân viên thường, không cấp phân hệ có tiền / lương / giá nhập
            $was = $id ? (array_values(array_filter(Users::all(), static fn ($u) => (int) $u['id'] === $id))[0] ?? null) : null;
            $emp = Records::find('employees', (int) ($_POST['employee_id'] ?? 0));
            if (($id && (!$was || !Perm::canManageUser($was))) || ($emp && ((string) $emp['username'] !== '' ? $emp['username'] !== ($was['username'] ?? '') : in_array($emp['code'], Perm::ADMIN_ONLY_CODES, true)))) {
                deny($shared, 'Tài khoản này chỉ quản trị sửa được.');
            }
            $level = 'staff';
            $subs = array_merge(array_filter($subs, static fn ($k) => !Perm::adminOnlySub($k)), $was ? array_filter(Perm::subsFor($was), Perm::adminOnlySub(...)) : []);
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        $fields = ['name' => $name, 'role' => trim((string) ($_POST['role'] ?? '')) ?: 'Nhân viên', 'level' => $level,
            'department_id' => (int) ($_POST['department_id'] ?? 0) ?: null, 'email' => trim((string) ($_POST['email'] ?? '')) ?: null,
            'phone' => trim((string) ($_POST['phone'] ?? '')) ?: null, 'active' => isset($_POST['active']) ? 1 : 0];
        $fields += Perm::pack($subs);
        $pass = (string) ($_POST['password'] ?? '');
        $back = $id ? url('tai-khoan', ['id' => $id]) : url('tai-khoan', ['new' => 1]);
        if ($name === '') {
            flash('rec', 'bad|Vui lòng nhập họ tên.');
            redirect($back);
        }
        if ($fields['phone'] !== null && ($p = Search::phone($fields['phone']))) { // SĐT dùng để đăng nhập nên không được trùng
            foreach (Users::all(true) as $u) {
                if ((int) $u['id'] !== $id && Search::phone((string) $u['phone']) === $p) {
                    flash('rec', 'bad|Số điện thoại này đang thuộc tài khoản ' . $u['name'] . '. Mỗi người một số để đăng nhập.');
                    redirect($back);
                }
            }
        }
        $empId = (int) ($_POST['employee_id'] ?? 0);
        if ($id) {
            if ($id === Perm::me()['id'] && ($level !== 'admin' || !$fields['active'])) {
                flash('rec', 'bad|Không thể tự hạ quyền hoặc tự khoá tài khoản quản trị đang dùng.');
                redirect($back);
            }
            if ($pass !== '' && ($msg = Users::validate(null, $pass, (string) ($_POST['password_confirm'] ?? $pass)))) {
                flash('rec', 'bad|' . $msg);
                redirect($back);
            }
            Users::update($id, $fields);
            $u = array_values(array_filter(Users::all(), static fn ($u) => (int) $u['id'] === $id))[0];
            if ($pass !== '') {
                Users::setPassword($u['username'], $pass);
            }
            if ($empId) {
                Records::pdo()->prepare('UPDATE ka_employees SET username = NULL WHERE username = ?')->execute([$u['username']]);
                Records::pdo()->prepare('UPDATE ka_employees SET username = ? WHERE id = ?')->execute([$u['username'], $empId]);
            }
            if (RevLock::isOwner() && isset($_POST['granter_form'])) {
                Perm::setGranter($u['username'], isset($_POST['granter']) && $level !== 'admin' && $fields['active']);
            }
            if (RevLock::isOwner() && isset($_POST['live_form'])) {
                Perm::setLiveManager($u['username'], isset($_POST['live_full']) && $level === 'staff' && $fields['active']);
            }
            if (!$admin) {
                Notify::send(RevLock::owner(), 'user', Perm::me()['name'] . ' vừa sửa tài khoản ' . $name . ($pass !== '' ? ' (đặt mật khẩu mới)' : '') . '.', url('tai-khoan', ['id' => $id]));
            }
            Records::log('sua', 'users', $id, 'Sửa tài khoản ' . $u['username'] . ' (' . $level . ')');
            flash('rec', 'ok|Đã lưu tài khoản ' . $name . ($pass !== '' ? ' (đã đặt mật khẩu mới)' : '') . '.');
            redirect(url('tai-khoan', ['id' => $id]));
        }
        $username = mb_strtolower(trim((string) ($_POST['username'] ?? '')));
        $invite = $pass === '';
        if ($invite) { // không đặt mật khẩu => tạo link mời để nhân viên tự đặt
            $pass = bin2hex(random_bytes(16));
            $_POST['password_confirm'] = $pass;
        }
        if ($msg = Users::validate($username, $pass, (string) ($_POST['password_confirm'] ?? $pass))) {
            flash('rec', 'bad|' . $msg);
            redirect($back);
        }
        if (Users::find($username)) {
            flash('rec', 'bad|Tên đăng nhập "' . $username . '" đã có người dùng.');
            redirect($back);
        }
        Users::create($username, $name, $pass, $fields['role'], $level);
        $new = Users::find($username);
        Users::update((int) $new['id'], $fields);
        if ($empId) {
            Records::pdo()->prepare('UPDATE ka_employees SET username = ? WHERE id = ? AND username IS NULL')->execute([$username, $empId]);
        }
        Notify::send($username, 'user', 'Chào mừng ' . $name . ' đến với KING ALAN AI OS!', url('cong-viec'));
        if (!$admin) {
            Notify::send(RevLock::owner(), 'user', Perm::me()['name'] . ' vừa tạo tài khoản ' . $name . '.', url('tai-khoan', ['id' => $new['id']]));
        }
        Records::log('tao', 'users', (int) $new['id'], 'Tạo tài khoản ' . $username . ' (' . $level . ')');
        if ($invite) {
            $_SESSION['invite_link'] = invite_url(Users::invite((int) $new['id']));
            flash('rec', 'ok|Đã tạo tài khoản ' . $username . '. Gửi link kích hoạt bên dưới cho nhân viên (qua Zalo/email) để họ tự đặt mật khẩu.');
        } else {
            flash('rec', 'ok|Đã tạo tài khoản ' . $username . '. Gửi tên đăng nhập và mật khẩu cho nhân viên để đăng nhập.');
        }
        redirect(url('tai-khoan', ['id' => $new['id']]));

    case 'tai-khoan-danh-sach': // cấp tài khoản hàng loạt: dán danh sách => xem trước => lưu
        if (!Perm::managesAccounts() || $method !== 'POST') {
            deny($shared);
        }
        $op = (string) ($_POST['op'] ?? '');
        if ($op === 'xem') {
            $text = is_string($_POST['text'] ?? null) ? $_POST['text'] : '';
            $list = strlen($text) <= 200000 ? array_slice(StaffAccounts::read($text), 0, 200) : [];
            if (!$list) {
                flash('rec', 'bad|Chưa đọc được danh sách. Dán cả dòng tiêu đề, cần có cột "Họ và tên" và "Số điện thoại".');
            } else {
                $_SESSION['staff_list'] = $list;
            }
        } elseif ($op === 'luu' && !empty($_SESSION['staff_list'])) {
            $pass = is_string($_POST['password'] ?? null) ? trim($_POST['password']) : '';
            $force = isset($_POST['force']);
            if (mb_strlen($pass) < 6) {
                flash('rec', 'bad|Mật khẩu ban đầu cần ít nhất 6 ký tự.');
                redirect(url('tai-khoan', ['ds' => 1]));
            }
            $r = StaffAccounts::apply($_SESSION['staff_list'], $pass, $force);
            unset($_SESSION['staff_list']);
            flash('rec', 'ok|Đã cấp ' . ($r['cap'] + $r['tao']) . ' tài khoản đăng nhập bằng số điện thoại (' . $r['tao'] . ' người mới)'
                . ($r['giu'] ? ', ' . $r['giu'] . ' người đã dùng CRM giữ mật khẩu cũ' : '') . '.' . ($r['loi'] ? ' Chưa cấp được: ' . implode('; ', $r['loi']) . '.' : ''));
            redirect(url('tai-khoan'));
        } else {
            unset($_SESSION['staff_list']);
        }
        redirect(url('tai-khoan', ['ds' => 1]));

    case 'tai-khoan-moi-all':
        if (!Perm::managesAccounts() || $method !== 'POST') {
            deny($shared);
        }
        $list = [];
        foreach (Users::all(true) as $u) {
            if ($u['last_seen'] === null && $u['username'] !== $user['username'] && Perm::canManageUser($u)) {
                $list[] = ['name' => $u['name'], 'username' => $u['username'], 'role' => $u['role'], 'link' => invite_url(Users::invite((int) $u['id'], 14))];
            }
        }
        $_SESSION['invite_links'] = $list;
        Records::log('moi', 'users', 0, 'Tạo link kích hoạt cho ' . count($list) . ' tài khoản chưa đăng nhập');
        flash('rec', 'ok|Đã tạo ' . count($list) . ' link kích hoạt (hiệu lực 14 ngày). Link chỉ hiện một lần, hãy chép gửi riêng cho từng người.');
        redirect(url('tai-khoan'));

    case 'tai-khoan-moi':
        if (!Perm::managesAccounts() || $method !== 'POST' || !$id) {
            deny($shared);
        }
        $was = array_values(array_filter(Users::all(), static fn ($u) => (int) $u['id'] === $id))[0] ?? null;
        if (!$was || !Perm::canManageUser($was)) {
            deny($shared, 'Tài khoản này chỉ quản trị sửa được.');
        }
        $_SESSION['invite_link'] = invite_url(Users::invite($id));
        Records::log('moi', 'users', $id, 'Tạo link kích hoạt mới');
        flash('rec', 'ok|Đã tạo link kích hoạt mới (hiệu lực 7 ngày). Link cũ không dùng được nữa.');
        redirect(url('tai-khoan', ['id' => $id]));

    // ------------------------------------------------------------ Chat
    case 'chat-api':
        if (!Perm::can('chat')) {
            json_out(['error' => 'Không có quyền'], 403);
        }
        session_write_close(); // trang chat hỏi máy chủ liên tục: không giữ khoá phiên, kẻo các trang khác phải chờ
        try {
            json_out(Chat::api((string) ($_GET['a'] ?? $_POST['a'] ?? 'rooms'), $method === 'POST'));
        } catch (ChatError $x) {
            json_out(['error' => $x->getMessage()], $x->getCode() ?: 400);
        }

    case 'chat-file':
        session_write_close();
        $path = !Perm::can('chat') ? null : (isset($_GET['r']) ? Chat::photoPath((int) $_GET['r']) : Chat::filePath((int) ($_GET['m'] ?? 0)));
        if (!$path) {
            deny($shared, 'Không tìm thấy tệp.');
        }
        Chat::serve($path, isset($_GET['dl']));

    // ------------------------------------------------------------ Thông báo
    case 'thong-bao-doc':
        if ($method === 'POST') {
            Notify::markRead();
        }
        redirect(url('thong-bao'));

    case 'thong-bao-api': // khung thông báo trên màn hình + bật / tắt / gửi thử thông báo đẩy trên máy này
        if ($method !== 'POST') {
            json_out(['error' => 'Không hợp lệ.'], 405);
        }
        $me = (string) $user['username'];
        switch ((string) ($_POST['op'] ?? '')) {
            case 'doc':
                Notify::markRead($id ?: null);
                json_out(['ok' => true, 'unread' => Notify::unread()]);
            case 'dang-ky':
                $err = WebPush::subscribe($me, (string) ($_POST['endpoint'] ?? ''), (string) ($_POST['p256dh'] ?? ''), (string) ($_POST['auth'] ?? ''), Security::deviceHash(), Security::label((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')));
                json_out($err === null ? ['ok' => true] : ['error' => $err], $err === null ? 200 : 422);
            case 'huy':
                WebPush::forget($me, Security::deviceHash());
                json_out(['ok' => true]);
            case 'thu':
                if (time() - (int) ($_SESSION['push_test_at'] ?? 0) < 5) {
                    json_out(['error' => 'Vừa gửi thử, đợi vài giây rồi bấm lại.'], 429);
                }
                $_SESSION['push_test_at'] = time();
                Notify::send($me, 'bell', 'Thông báo thử lúc ' . date('H:i:s') . ': máy này nhận được là đã bật đúng.', url('thong-bao'));
                $r = WebPush::flush();
                json_out($r['sent'] ? ['ok' => true, 'sent' => $r['sent']] : ['error' => $r['errors'] ? 'Chưa gửi được: ' . $r['errors'][0] : 'Chưa có máy nào bật thông báo.'], $r['sent'] ? 200 : 422);
        }
        json_out(['error' => 'Thao tác không hợp lệ.'], 400);

    case 'kpi-api': // nhân viên tự điền KPI, gửi báo cáo kết quả; lead duyệt / yêu cầu làm lại
        if ($method !== 'POST') {
            json_out(['error' => 'Không hợp lệ.'], 405);
        }
        $kStr = static fn (string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
        $kKind = $kStr('kind') === 'task' ? 'task' : 'kpi';
        [$kPeriod, $kStart] = WorkKpi::period($_POST['ky'] ?? null, $_POST['ngay'] ?? null);
        $kMsg = '';
        switch ($kStr('op')) {
            case 'them':
                [, $err] = WorkKpi::add($kPeriod, $kStart, $_POST);
                break;
            case 'sua':
                $err = WorkKpi::edit($id, $_POST);
                break;
            case 'so':
                $err = WorkKpi::progress($id, $kStr('actual'));
                break;
            case 'xoa':
                $err = WorkKpi::remove($id);
                break;
            case 'chep':
                [$kn, $err] = WorkKpi::copyLast($kPeriod, $kStart);
                $kMsg = 'Đã chép ' . $kn . ' dòng, số đã làm bắt đầu lại từ 0.';
                break;
            case 'gui':
                $err = WorkKpi::submit($kKind, $id, $kStr('body'), $kStr('actual'), WorkKpi::uploads($_FILES['files'] ?? []));
                $kMsg = Perm::isAdmin() ? 'Đã lưu báo cáo và hoàn thành.' : 'Đã hoàn thành. Lead và anh Hoàng nhận được thông tin để xem.';
                break;
            case 'rut':
                $err = WorkKpi::withdraw($kKind, $id);
                $kMsg = 'Đã rút lại báo cáo. Sửa xong thì gửi lại.';
                break;
            case 'duyet':
            case 'lai':
                $err = WorkKpi::decide($kKind, $id, $kStr('op') === 'duyet', $kStr('note'));
                $kMsg = $kStr('op') === 'duyet' ? 'Đã OK và báo người làm.' : 'Đã báo người làm cần làm lại.';
                break;
            default:
                $err = 'Thao tác không hợp lệ.';
        }
        if ($err === null && $kMsg !== '') {
            flash('rec', 'ok|' . $kMsg);
        }
        json_out($err === null ? ['ok' => true] : ['error' => $err], $err === null ? 200 : 422);

    case 'kpi-tep': // hình, tệp đính kèm báo cáo kết quả
        session_write_close();
        $path = WorkKpi::file((int) ($_GET['r'] ?? 0), (int) ($_GET['i'] ?? 0));
        if (!$path) {
            deny($shared, 'Không tìm thấy tệp, hoặc bạn không phải người gửi / người duyệt báo cáo này.');
        }
        Chat::serve($path, isset($_GET['dl']));

    case 'giao-viec-api': // bảng giao việc: giao mới (1 hoặc nhiều người), kéo thả chuyển người, người nhận bấm Nhận việc
        if ($method !== 'POST') {
            json_out(['error' => 'Không hợp lệ.'], 405);
        }
        switch ((string) ($_POST['op'] ?? '')) {
            case 'giao':
                [$names, $err] = AssignBoard::assign($_POST);
                if ($err !== null && !$names) {
                    json_out(['error' => $err], 422);
                }
                flash('rec', ($err !== null ? 'warn|' : 'ok|') . 'Đã giao việc "' . trim((string) $_POST['title']) . '" và gửi thông báo cho ' . implode(', ', $names) . '.' . ($err !== null ? ' Những người còn lại chưa giao được: ' . $err : ''));
                json_out(['ok' => true]);
            case 'chuyen':
                $to = (string) ($_POST['to'] ?? '');
                $err = AssignBoard::move($id, $to);
                json_out($err === null ? ['ok' => true, 'msg' => 'Đã chuyển việc và báo cho ' . (Users::names()[$to] ?? $to) . '.'] : ['error' => $err], $err === null ? 200 : 422);
            case 'nhan':
                $err = AssignBoard::accept($id);
                json_out($err === null ? ['ok' => true, 'unread' => Notify::unread()] : ['error' => $err], $err === null ? 200 : 422);
        }
        json_out(['error' => 'Thao tác không hợp lệ.'], 400);

    case 'thong-bao-mo':
        $n = Records::query('SELECT * FROM ka_notifications WHERE id = ? AND username = ?', [$id, $user['username']])[0] ?? null;
        if ($n) {
            Notify::markRead($id);
        }
        redirect(safe_back($n['link'] ?? null, url('thong-bao')));
    // ------------------------------------------------------------ Ý tưởng CEO → KA AI → kế hoạch → duyệt → triển khai
    case 'y-tuong-nhanh': // CEO nói sơ qua => ý tưởng + bảng kế hoạch theo bộ nhớ dự án + phân công (KA AI lập lại chi tiết nếu đã kết nối)
        if ($method !== 'POST' || !Perm::can('ideas')) {
            deny($shared, 'Bạn chưa được cấp quyền Quản trị chiến lược.');
        }
        [$newId, $err, $useAi] = Ideas::quick((string) ($_POST['text'] ?? ''), ['brand' => $_POST['brand'] ?? '', 'deadline' => $_POST['deadline'] ?? '',
            'playbook' => $_POST['playbook'] ?? '', 'priority' => $_POST['priority'] ?? '']);
        if ($err) {
            flash('rec', 'bad|' . $err);
            $_SESSION['_old_input'] = $_POST;
            redirect(safe_back($_POST['back'] ?? null, url('quan-tri-chien-luoc')));
        }
        $to = url('y-tuong', ['id' => $newId]);
        $note = Ideas::$readNote ? ' ' . Ideas::$readNote : '';
        if ($useAi && ($_POST['ai'] ?? '1') === '1') {
            flash('rec', 'ok|Đã lập bảng kế hoạch theo bộ nhớ dự án.' . $note . ' KA AI đang lập lại chi tiết hơn (1–3 phút), trang tự cập nhật.');
            Records::pdo()->prepare("UPDATE ka_ideas SET ai_state = 'plan', ai_at = NOW(), ai_note = NULL WHERE id = ?")->execute([$newId]);
            redirect_then($to, static fn () => Ideas::runPlan($newId));
        }
        flash('rec', 'ok|Đã lập bảng kế hoạch và phân công theo bộ nhớ dự án.' . $note . ' Xem lại, sửa nếu cần rồi bấm "Lưu & gửi CEO phê duyệt".');
        redirect($to);
    case 'cl-muc-tieu': // cập nhật nhanh "hiện đạt" của mục tiêu chiến lược ngay trên bản đồ
        $g = $id ? Records::find('goals', $id) : null;
        if ($method !== 'POST' || !$g || !Perm::canEdit(Records::def('goals'), $g)) {
            deny($shared, 'Bạn không sửa được mục tiêu này.');
        }
        $cur = (string) ($_POST['current'] ?? '');
        $st = (string) ($_POST['status'] ?? '');
        $val = $cur !== '' ? Records::parse(['type' => 'number'], $cur) : $g['current'];
        $st = in_array($st, ['Đúng tiến độ', 'Chậm tiến độ', 'Hoàn thành', 'Tạm dừng'], true) ? $st : $g['status'];
        $st = Hooks::goalStatus($g['target'], $val, $st);
        Records::pdo()->prepare('UPDATE ka_goals SET current = ?, status = ? WHERE id = ?')->execute([$val, $st, $id]);
        Hooks::goalReached($id, ['current' => $val, 'status' => $st] + $g, $g['status']);
        Records::log('sua', 'goals', $id, 'Cập nhật mục tiêu "' . $g['name'] . '": hiện đạt ' . num((float) $val) . ($g['target'] ? '/' . num((float) $g['target']) : '') . ' · ' . $st);
        flash('rec', 'ok|Đã cập nhật mục tiêu "' . $g['name'] . '".');
        redirect(url('quan-tri-chien-luoc'));
    case 'y-tuong':
    case 'y-tuong-mau':
    case 'y-tuong-luu':
    case 'y-tuong-ai':
    case 'y-tuong-gui':
    case 'y-tuong-bao-cao':
    case 'y-tuong-trang-thai':
        $def = Ideas::def();
        if (!$id && $page === 'y-tuong') {
            redirect(url('ql', ['e' => 'ideas']));
        }
        $row = $id ? Records::find('ideas', $id) : null;
        if (!$row || !Perm::can('ideas')) {
            deny($shared, $row ? 'Bạn chưa được cấp quyền Quản trị chiến lược.' : 'Không tìm thấy ý tưởng.');
        }
        $here = url('y-tuong', ['id' => $id]);
        if ($page === 'y-tuong') {
            $row = Ideas::sync($row);
            render_page($shared, $row['title'], 'quan-tri-chien-luoc', view('records/idea', $shared + ['idea' => $row, 'flash' => flash('rec')]));
        }
        if ($method !== 'POST') {
            redirect($here);
        }
        $canEdit = Perm::canEdit($def, $row);
        switch ($page) {
            case 'y-tuong-luu':
                if (!Ideas::editable($row)) {
                    deny($shared, 'Kế hoạch đang chờ duyệt / đã triển khai nên không sửa được nữa.');
                }
                Ideas::savePlan($id, $_POST);
                if (($_POST['then'] ?? '') === 'gui') {
                    $err = Ideas::submit($id);
                    flash('rec', $err ? 'bad|' . $err : 'ok|Đã gửi kế hoạch cho CEO phê duyệt.');
                } else {
                    flash('rec', 'ok|Đã lưu kế hoạch.');
                }
                redirect($here);
            case 'y-tuong-mau':
                if (!Ideas::editable($row)) {
                    deny($shared, 'Kế hoạch đang chờ duyệt / đã triển khai nên không lập lại được.');
                }
                Ideas::applyTemplate($id, (string) ($_POST['playbook'] ?? '') ?: null);
                flash('rec', 'ok|Đã lập lại bảng kế hoạch theo mẫu trong Bộ nhớ dự án.');
                redirect($here);
            case 'y-tuong-ai':
                if (!Ideas::editable($row)) {
                    deny($shared, 'Kế hoạch đang chờ duyệt / đã triển khai nên không lập lại được.');
                }
                if (!Ai::ready()) {
                    flash('rec', 'bad|' . Ai::problem() . ' Anh/chị vẫn lập kế hoạch thủ công được ở bảng bên dưới.');
                    redirect($here);
                }
                if (Ideas::running($row)) {
                    redirect($here);
                }
                Records::pdo()->prepare("UPDATE ka_ideas SET ai_state = 'plan', ai_at = NOW(), ai_note = NULL WHERE id = ?")->execute([$id]);
                redirect_then($here, static fn () => Ideas::runPlan($id));
            case 'y-tuong-bao-cao':
                if (!$row['project_id']) {
                    redirect($here);
                }
                Records::pdo()->prepare("UPDATE ka_ideas SET ai_state = 'report', ai_at = NOW(), ai_note = NULL WHERE id = ?")->execute([$id]);
                redirect_then($here, static fn () => Ideas::runReport($id));
            case 'y-tuong-trang-thai':
                $to = (string) ($_POST['status'] ?? '');
                if (!$canEdit || !in_array($to, ['Hoàn thành', 'Huỷ', 'Đang triển khai', 'Cần chỉnh sửa'], true)) {
                    deny($shared);
                }
                if ($to === 'Cần chỉnh sửa' && $row['status'] === 'Chờ CEO duyệt' && $row['approval_id']) {
                    // Rút lại để sửa: phiếu duyệt cũ chuyển "Từ chối" kèm ghi chú
                    Records::pdo()->prepare("UPDATE ka_approvals SET status = 'Từ chối', decision_note = 'Người đề xuất rút lại để chỉnh sửa' WHERE id = ? AND status = 'Chờ duyệt'")->execute([(int) $row['approval_id']]);
                }
                if ($to === 'Đang triển khai' && !$row['project_id']) {
                    deny($shared, 'Ý tưởng chưa được CEO duyệt nên chưa triển khai được.');
                }
                Records::pdo()->prepare('UPDATE ka_ideas SET status = ? WHERE id = ?')->execute([$to, $id]);
                Records::log('sua', 'ideas', $id, 'Chuyển ý tưởng "' . $row['title'] . '" sang: ' . $to);
                flash('rec', 'ok|Đã chuyển sang "' . $to . '".');
                redirect($here);
        }
        redirect($here);

    // ------------------------------------------------------------ KA AI (trò chuyện)
    case 'ai-api':
        $a = (string) ($_GET['a'] ?? $_POST['a'] ?? 'history');
        if ($a === 'history') {
            json_out(['ready' => Ai::ready(), 'problem' => Ai::problem(), 'messages' => array_map(static fn ($m) => ['role' => $m['role'], 'text' => $m['content'],
                'at' => date('H:i d/m', strtotime($m['created_at']))], Ai::history($user['username']))]);
        }
        if ($method !== 'POST') {
            json_out(['error' => 'Sai phương thức.'], 405);
        }
        if ($a === 'reset') {
            Records::pdo()->prepare('UPDATE ka_ai_messages SET archived = 1 WHERE username = ?')->execute([$user['username']]);
            json_out(['ok' => true]);
        }
        $q = trim((string) ($_POST['q'] ?? ''));
        if ($q === '') {
            json_out(['error' => 'Chưa nhập câu hỏi.'], 422);
        }
        @set_time_limit(180);
        session_write_close();
        json_out(Ai::ask($q));
    // ------------------------------------------------------------ Nhập bộ tri thức (.zip / .md) vào Kho tri thức
    // ------------------------------------------------------------ AI AGENT KA: chạy một agent (chạy nền, trang tự cập nhật khi xong)
    case 'agent-chay':
        $ag = (string) ($_POST['agent'] ?? '');
        if ($method !== 'POST' || !isset(Agents::LIST[$ag]) || $ag === 'cskh') {
            redirect(url('ka-ai'));
        }
        if (!Agents::can($ag)) {
            deny($shared, 'Tài khoản chưa được dùng ' . Agents::name($ag) . ' (số liệu doanh số / quảng cáo / giá vốn chỉ CEO và quản lý).');
        }
        if (Agents::needsKey($ag) && !Ai::ready()) {
            flash('rec', 'bad|' . Agents::name($ag) . ' cần mô hình AI: ' . Ai::problem());
            redirect(url('ka-ai', ['agent' => $ag]));
        }
        $in = [];
        foreach (Agents::fields($ag) as [$k]) {
            $in[$k] = mb_substr(trim((string) ($_POST[$k] ?? '')), 0, 20000);
        }
        if ($ag === 'doi-thu') {
            Settings::set('agent_doi_thu_ds', $in['danh_sach']); // dùng cho lần quét tự động mỗi sáng
        }
        if ($ag === 'tang-kenh') {
            Settings::set('media_kenh_ds', $in['kenh']); // link kênh dùng cho lần tự chạy
        }
        $title = $in['doi_thu'] ?? '';
        if (!empty($in['product_id']) && ($pp = Records::find('products', (int) $in['product_id']))) {
            $title = $pp['name'];
        }
        $runId = Agents::start($ag, trim(Agents::name($ag) . ($title !== '' ? ': ' . $title : '')), $in);
        redirect_then(url('ka-ai', ['run' => $runId]), static fn () => Agents::execute($runId));
    case 'tt-viec':
        if ($method !== 'POST' || !Perm::isManager()) {
            deny($shared, 'Chỉ CEO / quản lý cập nhật việc tăng trưởng.');
        }
        if (Growth::setStatus((int) ($_POST['id'] ?? 0), (string) ($_POST['status'] ?? ''), (string) ($_POST['note'] ?? ''), $user['username'])) {
            Records::log('ai', 'ai', (int) $_POST['id'], 'Việc tăng trưởng Q.P: ' . (string) $_POST['status']);
        }
        redirect(url('ka-ai', ['muc' => 'viec']) . '#tang-truong');
    // ------------------------------------------------------------ AI AGENT KA: chạy lại cả chuỗi agent (nút "Chạy lại cả chuỗi ngay")
    case 'agent-chuoi':
        if ($method !== 'POST' || !Perm::isAdmin()) {
            deny($shared, 'Chỉ quản trị được chạy lại cả chuỗi agent.');
        }
        Agents::restartChain();
        Records::log('ai', 'ai', 0, 'Chạy lại cả chuỗi AI AGENT KA');
        flash('rec', 'ok|Đã xếp lịch chạy cả chuỗi: từ lượt cron kế tiếp (≤ 10 phút), mỗi lượt một agent theo thứ tự, cuối cùng là Kết luận cho CEO. Trang này hiện tiến độ.');
        redirect(url('ka-ai'));
    // ------------------------------------------------------------ AI soạn sẵn trả lời tin nhắn khách (JSON)
    case 'agent-cskh':
        if ($method !== 'POST' || !Agents::can('cskh')) {
            json_out(['error' => 'Tài khoản chưa được cấp quyền Chăm sóc khách hàng.'], 403);
        }
        @set_time_limit(150);
        session_write_close();
        json_out(Agents::draftReply(is_string($_POST['pf'] ?? null) && array_key_exists($_POST['pf'], CsInbox::PLATFORMS) ? (string) $_POST['pf'] : 'tiktok',
            preg_replace('/[^0-9A-Za-z_-]/', '', (string) ($_POST['acc'] ?? '')), mb_substr((string) ($_POST['conv'] ?? ''), 0, 80), false, !empty($_POST['moi'])));
    case 'tri-thuc-nhap':
        if ($method !== 'POST' || !Perm::isManager() || !Perm::can('docs')) {
            deny($shared, 'Chỉ Quản trị / Quản lý được nhập bộ tri thức.');
        }
        try {
            $files = Knowledge::readUpload($_FILES['goi'] ?? ['name' => [], 'tmp_name' => [], 'error' => []]);
            if (!$files) {
                throw new RuntimeException('Chưa chọn tệp .zip / .md / .txt hợp lệ.');
            }
            $first = (array) ($_FILES['goi']['name'] ?? []);
            $pack = trim((string) ($_POST['pack'] ?? '')) ?: pathinfo((string) ($first[0] ?? 'tri-thuc'), PATHINFO_FILENAME);
            $r = Knowledge::import($files, $pack);
            flash('rec', 'ok|Đã nhập bộ tri thức "' . $pack . '": ' . $r['tao'] . ' tài liệu mới, ' . $r['cap_nhat'] . ' cập nhật, ' . $r['giu_nguyen'] . ' giữ nguyên'
                . ($r['ke_hoach'] ? '. Kế hoạch dự án: ' . implode('; ', $r['ke_hoach']) : '')
                . ($r['bo_qua'] ? '. Bỏ qua: ' . implode('; ', array_slice($r['bo_qua'], 0, 8)) : '') . '. KA AI đọc được ngay (tài liệu Hạn chế chỉ cho CEO/quản lý).');
        } catch (Throwable $ex) {
            flash('rec', 'bad|Không nhập được: ' . $ex->getMessage());
        }
        redirect(safe_back($_POST['back'] ?? null, url('tri-thuc')));
    // ------------------------------------------------------------ Tài chính: hạn mức duyệt chi của CFO (CEO / quản trị đặt)
    case 'bc-muc-tieu': // CEO đặt mục tiêu doanh số tháng (mọi kênh) cho Báo cáo nhanh
        if ($method !== 'POST' || !Perm::isAdmin()) {
            deny($shared, 'Chỉ CEO / quản trị đặt được mục tiêu doanh số.');
        }
        $ym = preg_match('/^\d{4}-\d{2}$/', (string) ($_POST['ym'] ?? '')) ? (string) $_POST['ym'] : date('Y-m');
        $tg = (int) Records::parse(['type' => 'money'], $_POST['target'] ?? '');
        Settings::set('rev_target_' . $ym, $tg > 0 ? (string) $tg : null);
        Records::log('sua', 'settings', 0, 'Đặt mục tiêu doanh số tháng ' . date('m/Y', strtotime($ym . '-01')) . ': ' . ($tg > 0 ? vnd($tg) : 'bỏ mục tiêu'));
        flash('rec', 'ok|Đã lưu mục tiêu doanh số tháng ' . date('m/Y', strtotime($ym . '-01')) . ': ' . ($tg > 0 ? vnd($tg) : 'chưa đặt') . '.');
        redirect(($_POST['back'] ?? '') === 'loi-nhuan' ? url('loi-nhuan', ['thang' => $ym]) : url('bao-cao'));
    case 'tc-han-muc':
        if ($method !== 'POST' || !Perm::isAdmin()) {
            deny($shared, 'Chỉ CEO / quản trị đặt được hạn mức duyệt chi.');
        }
        $lim = (int) Records::parse(['type' => 'money'], $_POST['limit'] ?? '');
        Settings::set('cfo_limit', (string) max(0, $lim));
        Records::log('sua', 'settings', 0, 'Đặt hạn mức CFO tự duyệt mỗi khoản chi: ' . vnd($lim));
        if (($cfo = Finance::cfo()) && $cfo !== $user['username']) {
            Notify::send($cfo, 'wallet', $user['name'] . ' đặt hạn mức duyệt chi của bạn: ' . vnd($lim) . ' mỗi khoản.', url('tai-chinh'));
        }
        flash('rec', 'ok|Đã đặt hạn mức CFO duyệt: ' . vnd($lim) . ' mỗi khoản.');
        redirect(url('tai-chinh'));
    // ------------------------------------------------------------ Hồ sơ cá nhân
    case 'ho-so':
        $un = (string) ($_GET['u'] ?? $user['username']);
        $acc = Users::find($un);
        $emp = Records::query('SELECT * FROM ka_employees WHERE username = ? LIMIT 1', [$un])[0] ?? null;
        if (!$acc && !$emp) {
            deny($shared, 'Không tìm thấy tài khoản này.');
        }
        render_page($shared, 'Hồ sơ: ' . ($emp['name'] ?? $acc['name']), 'nhan-su', view('records/profile', $shared + ['acc' => $acc, 'emp' => $emp, 'un' => $un, 'flash' => flash('rec')]));
}

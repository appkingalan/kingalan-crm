<?php
declare(strict_types=1);

/**
 * Khoá doanh thu bằng mã PIN. Chỉ anh Hoàng (tài khoản quản trị đầu tiên) luôn thấy số; người khác thấy *** tới khi nhập đúng mã PIN.
 * Số được che ở MÁY CHỦ, trước khi gửi về trình duyệt (trang, biểu đồ, API); tệp xuất và công cụ KA AI bị chặn riêng.
 *
 *  - Trang số liệu (mặc định, kể cả trang mới thêm sau này): che mọi số tiền.
 *  - Trang làm việc (WORK): giữ giá bán, tiền từng đơn, phiếu chi... để nhân viên làm việc; chỉ che số đứng sau chữ doanh thu / doanh số / GMV / lãi
 *    và các cột đánh dấu 'rev' trong entities.php. Cột doanh thu của bảng ở trang loại này phải in qua RevLock::money().
 */
final class RevLock
{
    public const STARS = '***';
    /** Mở khoá bao lâu thì tự khoá lại (giây). */
    public const OPEN_SECONDS = 1800;
    private const MAX_WRONG = 5;

    /** Đang chạy việc nền của hệ thống (đồng bộ, agent tự động): không che, vì kết quả lưu vào CSDL. */
    public static bool $system = false;

    private const WORK = ['office', 'ql', 'tim', 'tim-api', 'phe-duyet', 'cong-viec', 'du-an', 'giao-viec', 'giao-viec-api', 'kpi-api', 'lich-lam-viec', 'thong-bao', 'thong-bao-api', 'thong-bao-moi',
        'chat', 'chat-api', 'hop', 'hop-api', 'hop-goi', 'danh-ba', 'ho-so', 'van-hoa', 'ho-tro', 'ung-dung', 'huong-dan', 'khu-thu-gian', 'game-api', 'lounge-api',
        'in-don', 'in-don-mua', 'in-phieu', 'in-phieu-kho', 'in-phieu-luong', 'in-don-san', 'kiem-ke-in', 'bang-gia', 'gia-cu', 'cong-no-kh', 'cong-no-ncc', 'bang-luong', 'cham-cong',
        'san-pham-san', 'flash-sale', 'kho', 'kiem-ke', 'chuyen-kho', 'khach-trung', 'sp-trung', 'ncc-trung', 'sp-tiktok', 'sp-shopee', 'gia-von-quy-cach', 'tinh-trang-shop', 'kenh-aff',
        'cskh', 'tin-nhan-kh', 'agent-cskh', 'cs-gui', 'cs-doc', 'cs-tai', 'cs-mau', 'kol-gui', 'kol-doc', 'kol-tai', 'kol-mau-tin',
        'y-tuong', 'quan-tri-chien-luoc', 'may-noi-dung', 'dung-video', 'vx-api', 'tri-thuc', 'nhan-su', 'thung-rac', 'nhat-ky', 'du-lieu', 'cai-dat', 'bao-mat', 'tai-khoan', 'doi-mat-khau', 'mo-khoa', 'ma-pin', 'ai-api'];

    /** Công cụ KA AI chỉ để xem doanh thu: khoá thì không chạy. */
    private const AI_BLOCK = ['doanh_thu_san', 'doanh_thu_live', 'ban_hang_trong_ngay', 'san_pham_ban_chay', 'kol_affiliate', 'thanh_tich_ban_hang', 'doanh_so_theo_tinh', 'nguon_khach', 'ket_qua_co_hoi'];

    private const NUM = '(?<![\p{L}\d.,])[-+−]?\d[\d.,]*';
    private const UNIT = '(?:\s|&nbsp;|\x{00A0}|</?(?:b|i|em|small|span|strong)\b[^<>]*>)*+(?:đồng|đ|₫|vnđ|vnd|triệu|tr|tỷ|tỉ|nghìn|ngàn|k)(?![\p{L}\d])';
    private const BIG = '(?<![\p{L}\d.,])[-+−]?\d{1,3}(?:[.,]\d{3}){2,}(?![\d])';
    /** Không đụng vào: mã script, ô nhập liệu (che thì bấm Lưu sẽ ghi đè số thật), đường dẫn, ảnh nhúng. */
    private const SKIP = '<(script|style|textarea|option)\b.*?</\1>|<input\b[^>]*>|\b(?:href|src|srcset|action|id|class|name|data-key|data-href|data-open|content|d|points|style|viewBox|transform|stroke-dasharray)="[^"]*"';
    private const WORDS = 'doanh\s+thu|doanh\s+số|gmv|tiền\s+về|lợi\s+nhuận|(?<!\p{L})lãi(?!\p{L})|tổng\s+mua|đã\s+mua';

    // ================= Ai được xem =================

    /** Tài khoản của anh Hoàng = quản trị được tạo đầu tiên. */
    public static function owner(): string
    {
        static $o = null;
        return $o ??= (string) (Users::pdo()?->query("SELECT username FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")->fetchColumn() ?: '');
    }

    public static function isOwner(): bool
    {
        $u = mb_strtolower((string) (Auth::user()['username'] ?? ''));
        if ($u === '') {
            return false;
        }
        // Tài khoản dự phòng trong .env (chỉ chủ máy chủ có) khi chưa có trong CSDL
        return $u === mb_strtolower(self::owner()) || ($u === mb_strtolower((string) env('KA_ADMIN_USER', '')) && !Users::find($u));
    }

    /** Còn bao nhiêu giây mở khoá (0 = đang khoá). */
    public static function openLeft(): int
    {
        $o = $_SESSION['rev_open'] ?? null;
        return is_array($o) && ($o['u'] ?? '') === (Auth::user()['username'] ?? null) && ($o['v'] ?? '') === Settings::get('rev_pin_v', '') ? max(0, (int) $o['until'] - time()) : 0;
    }

    /** Người đang mở trang có bị che doanh thu không. */
    public static function locked(): bool
    {
        if (self::$system || PHP_SAPI === 'cli' || !Auth::check() || Perm::me()['username'] === Agents::AUTO_USER) {
            return false;
        }
        return !self::livePage() && !self::isOwner() && self::openLeft() === 0;
    }

    /** Chữ ở khung chung (chuông thông báo) khi trang đang mở được miễn khoá: vẫn che doanh thu nơi khác. */
    public static function aside(string $s): string
    {
        return self::livePage() && !self::isOwner() && self::openLeft() === 0 ? self::mask($s, false) : $s;
    }

    /** Trang Studio Live với đội live: anh Hoàng cho xem hết, không cần mã PIN. Trang khác vẫn khoá như mọi người. */
    private static function livePage(): bool
    {
        $p = (string) ($_GET['p'] ?? '');
        return (in_array($p, ['studio-live', 'phong-live', 'phong-live-api', 'phong-live-csv'], true)
            || (in_array($p, ['ql', 'ql-csv'], true) && ($_GET['e'] ?? '') === 'live_sessions')) && Perm::liveTeam();
    }

    // ================= Mã PIN =================

    public static function hasPin(): bool
    {
        return (string) Settings::get('rev_pin', '') !== '';
    }

    /** Đặt / đổi mã PIN (chỉ anh Hoàng). Ai đang mở khoá bằng mã cũ bị khoá lại ngay. Trả về lỗi hoặc null. */
    public static function setPin(string $pin, string $again): ?string
    {
        if (!self::isOwner()) {
            return 'Chỉ tài khoản của anh Hoàng đặt được mã PIN.';
        }
        if (!preg_match('/^\d{6}$/', $pin)) {
            return 'Mã PIN gồm đúng 6 chữ số.';
        }
        if (preg_match('/^(\d)\1+$/', $pin) || str_contains('01234567890', $pin) || str_contains('09876543210', $pin)) {
            return 'Mã PIN này dễ đoán quá (số giống nhau hoặc liền nhau), anh chọn mã khác.';
        }
        if (!hash_equals($pin, $again)) {
            return 'Hai lần nhập mã PIN không khớp.';
        }
        Settings::set('rev_pin', password_hash($pin, PASSWORD_DEFAULT));
        self::closeAll();
        Records::log('sua', 'settings', 0, 'Đặt mã PIN xem doanh thu');
        return null;
    }

    /** Khoá lại ngay với mọi người đang mở. */
    public static function closeAll(): void
    {
        Settings::set('rev_pin_v', bin2hex(random_bytes(8)));
    }

    /** Nhập mã PIN. Trả về lỗi hoặc null (đã mở). */
    public static function open(string $pin): ?string
    {
        $u = (string) Perm::me()['username'];
        if (!self::hasPin()) {
            return 'Anh Hoàng chưa đặt mã PIN nên chưa mở được.';
        }
        // Ghi lượt thử TRƯỚC khi so mã, để gửi nhiều lượt cùng lúc cũng không vượt được giới hạn
        $pdo = Records::pdo();
        $pdo->prepare("INSERT INTO ka_security_events (kind, level, username, title, detail, ref, ip) VALUES ('pin-thu', 'thap', ?, 'Nhập mã PIN doanh thu', '', NULL, ?)")->execute([$u, Security::ip()]);
        $id = (int) $pdo->lastInsertId();
        $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_security_events WHERE kind = 'pin-thu' AND username = ? AND id <= ? AND created_at >= NOW() - INTERVAL 15 MINUTE", [$u, $id]);
        if ($n > self::MAX_WRONG) {
            return 'Nhập sai quá nhiều lần. Đợi 15 phút rồi thử lại.';
        }
        if (!password_verify(trim($pin), (string) Settings::get('rev_pin'))) {
            if ($n === self::MAX_WRONG) {
                $msg = Perm::me()['name'] . ' nhập sai mã PIN doanh thu ' . $n . ' lần.';
                Security::event('pin-sai', 'cao', $u, $msg);
                if (self::owner() !== '') {
                    Notify::send(self::owner(), 'shield', $msg, url('ma-pin'));
                }
            }
            return $n === self::MAX_WRONG ? 'Mã PIN không đúng. Bạn đã hết lượt thử, đợi 15 phút.' : 'Mã PIN không đúng, còn ' . (self::MAX_WRONG - $n) . ' lần thử.';
        }
        $pdo->prepare("UPDATE ka_security_events SET kind = 'pin-mo', title = 'Mở xem doanh thu bằng mã PIN' WHERE id = ?")->execute([$id]);
        $pdo->prepare("UPDATE ka_security_events SET kind = 'pin-cu' WHERE kind = 'pin-thu' AND username = ? AND id < ?")->execute([$u, $id]); // đúng mã thì tính lại lượt thử từ đầu
        $_SESSION['rev_open'] = ['u' => $u, 'v' => (string) Settings::get('rev_pin_v', ''), 'until' => time() + self::OPEN_SECONDS];
        return null;
    }

    public static function close(): void
    {
        unset($_SESSION['rev_open']);
    }

    /** Những lần mở khoá gần đây (cho anh Hoàng xem). */
    public static function recent(int $n = 15): array
    {
        return Records::query("SELECT username, created_at FROM ka_security_events WHERE kind = 'pin-mo' ORDER BY id DESC LIMIT " . $n);
    }

    // ================= Che số =================

    /** In một số doanh thu ở trang làm việc: đang khoá thì thay bằng ***. */
    public static function money(string $s): string
    {
        return self::locked() ? self::STARS : $s;
    }

    /** Mục tiêu / KPI đo bằng doanh thu, doanh số. */
    public static function hidesGoal(array $row): bool
    {
        return preg_match('/doanh\s*(thu|số)|gmv|lợi nhuận|tiền đã thu/iu', implode(' ', [$row['name'] ?? '', $row['metric'] ?? '', $row['source'] ?? ''])) === 1 && self::locked();
    }

    public static function goal(array $row, string $s): string
    {
        return self::hidesGoal($row) ? self::STARS : $s;
    }

    public static function fullPage(string $page): bool
    {
        return match (true) {
            Perm::hidesSales($page) => true,
            $page === 'ql' => ($_GET['e'] ?? '') === 'ecom_settlements',
            $page === 'ai-api' => ($_GET['a'] ?? $_POST['a'] ?? 'history') === 'history', // câu trả lời cũ có thể chứa doanh thu xem lúc đang mở khoá
            default => !in_array($page, self::WORK, true),
        };
    }

    /** Tệp xuất chứa doanh thu: đang khoá thì không cho tải. */
    public static function blocksExport(string $page): bool
    {
        return (str_ends_with($page, '-csv') && !in_array($page, ['cham-cong-csv', 'ql-csv'], true))
            || ($page === 'ql-csv' && in_array($_GET['e'] ?? '', ['orders', 'transactions', 'ecom_settlements'], true))
            || ($page === 'bao-cao' && isset($_GET['csv']));
    }

    /** Che số tiền trong chữ / HTML. $full = che hết; không thì chỉ che số đứng ngay sau chữ doanh thu, doanh số, GMV, lãi... */
    public static function mask(string $s, bool $full): string
    {
        $re = '~(?:' . self::SKIP . ')(*SKIP)(*F)|(?:' . self::NUM . '\s*/\s*)?' . self::NUM . self::UNIT . '|' . self::BIG . '~isu';
        if ($full) {
            $s = preg_replace('~\bdata-v="-?\d+(?:\.\d+)?(?:E\+?\d+)?"~', 'data-v=""', $s);
            $out = $s === null ? null : preg_replace($re, self::STARS, $s);
        } else {
            if (preg_match_all('~' . self::WORDS . '~iu', $s, $w, PREG_OFFSET_CAPTURE) === 0) {
                return $s;
            }
            $at = array_column($w[0] ?? [], 1);
            $i = 0;
            $out = preg_replace_callback($re, static function (array $m) use ($s, $at, &$i): string {
                [$txt, $pos] = $m[0];
                while (isset($at[$i + 1]) && $at[$i + 1] < $pos) {
                    $i++;
                }
                $gap = $pos - $at[$i];
                return $gap > 0 && $gap <= 400 && !preg_match('~</(?:tr|section|header|table|option|select)>~', substr($s, $at[$i], $gap)) ? self::STARS : $txt;
            }, $s, -1, $n, PREG_OFFSET_CAPTURE);
        }
        if ($out === null) { // không che được thì không gửi gì, tuyệt đối không gửi số thật
            error_log('RevLock: ' . preg_last_error_msg());
            return 'Trang này đang khoá doanh thu và chưa hiện được. Nhập mã PIN để xem.';
        }
        return $out;
    }

    /** Che trong dữ liệu nhiều tầng (JSON, kết quả công cụ AI). */
    public static function scrub(mixed $v, bool $full, string $key = ''): mixed
    {
        if (is_array($v) || $v instanceof stdClass) {
            foreach ($v as $k => $x) {
                $y = self::scrub($x, $full, is_int($k) ? $key : (string) $k);
                if (is_array($v)) {
                    $v[$k] = $y;
                } else {
                    $v->$k = $y;
                }
            }
            return $v;
        }
        if (preg_match('/(^|_)(rev|revenue|gmv|income|profit|payout|lai|doanh_(thu|so)|tong_mua|tien_ve\w*|loi_nhuan)($|_|\d)|doanh (thu|số)/iu', $key) && (is_int($v) || is_float($v) || (is_string($v) && preg_match('/\d/', $v)))) {
            return is_string($v) ? self::STARS : null;
        }
        return is_string($v) ? self::mask($v, $full) : $v;
    }

    /** Bộ lọc cuối cùng của mọi trang (index.php gọi 1 lần sau khi đăng nhập). */
    public static function guard(string $page): void
    {
        $cost = Perm::hidesCost($page);
        if (!self::locked() && !$cost) {
            return;
        }
        if (self::blocksExport($page)) {
            flash('pin', 'bad|Tệp này có số doanh thu. Nhập mã PIN rồi tải lại.');
            redirect(url('ma-pin'));
        }
        if (in_array($page, ['tep', 'chat-file', 'vx-file', 'vx-up', 'anh-dai-dien', 'cs-anh', 'kol-anh', 'phong-live-anh'], true)) {
            return; // tệp, ảnh
        }
        $full = $cost || self::fullPage($page);
        $viewOnly = $cost || ($full && Perm::viewOnly($page));
        ob_start(static function (string $out, int $phase) use ($full, $viewOnly): string {
            if ($out === '' || ($phase & PHP_OUTPUT_HANDLER_CLEAN)) {
                return $out;
            }
            $type = 'text/html';
            foreach (headers_list() as $h) {
                if (stripos($h, 'content-type:') === 0) {
                    $type = strtolower($h);
                }
            }
            if (str_contains($type, 'json')) {
                $j = json_decode($out);
                return $j === null ? $out : (string) json_encode(self::scrub($j, $full), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
            }
            if (!str_contains($type, 'text/')) {
                return $out;
            }
            // Người chỉ được xem: số nằm sẵn trong ô nhập, thuộc tính data- cũng bỏ (họ không lưu được nên không sợ ghi đè)
            $out = $viewOnly ? self::blankInputs($out) : $out;
            return self::mask($out, $full);
        });
    }

    private static function blankInputs(string $s): string
    {
        $r = preg_replace_callback('~<input\b[^>]*>~i', static fn (array $m): string => preg_match('/type="(?:hidden|search|date|month|checkbox|radio)"|name="(?:q|tu|den)"/i', $m[0]) ? $m[0]
            : (string) preg_replace('~\bvalue="[-−\d.,\s]*\d[^"]*"~u', 'value="' . self::STARS . '"', $m[0]), $s);
        $r = $r === null ? null : preg_replace('~\bhref="[^"]*new=1[^"]*"~', '', $r); // link lập phiếu điền sẵn số tiền
        return $r === null ? '' : (string) preg_replace('~\bdata-(?:price|cost|retail|whole|v|gia|total|amount)="[^"]*"~', '', $r);
    }

    // ================= Biểu đồ =================

    /** Biểu đồ vẽ bằng số tiền thì bỏ hẳn (hình vẽ cũng chứa số). $fmt = hàm định dạng nhãn trục. */
    public static function hidesChart(callable $fmt): bool
    {
        return self::locked() && self::mask((string) $fmt(123456789.0), true) !== (string) $fmt(123456789.0);
    }

    public static function chartStub(int $height = 160): string
    {
        return '<a class="rev-stub" style="min-height:' . min(240, $height) . 'px" href="' . e(url('ma-pin')) . '">' . icon('lock') . '<b>' . self::STARS . '</b><small>Biểu đồ doanh thu đang khoá. Bấm để nhập mã PIN.</small></a>';
    }

    // ================= KA AI =================

    public static function aiBlocks(string $tool, array $in): bool
    {
        if (!self::locked()) {
            return false;
        }
        return in_array($tool, self::AI_BLOCK, true) || ($tool === 'thong_ke_du_lieu' && !empty($in['cot_tong']) && in_array($in['loai'] ?? '', ['orders', 'transactions', 'customers', 'products', 'campaigns', 'kols', 'kol_bookings', 'contents', 'ecom_settlements', 'live_sessions'], true));
    }

    /** Kết quả công cụ trước khi đưa cho KA AI. */
    public static function aiResult(string $tool, array $in, array $out): array
    {
        if (!self::locked()) {
            return $out;
        }
        if ($tool === 'tra_cuu_du_lieu' && in_array($in['loai'] ?? '', ['orders', 'transactions'], true)) { // cộng nhiều dòng lại là ra doanh thu
            $d = Records::def((string) $in['loai']);
            $hide = array_map(static fn ($c) => Records::colLabel($d, $c), ['total', 'paid', 'amount']);
            foreach ($out['dong'] ?? [] as $i => $r) {
                foreach (array_intersect(array_keys($r), $hide) as $k) {
                    $out['dong'][$i][$k] = self::STARS;
                }
            }
        }
        return self::scrub($out, in_array($tool, ['tong_hop_nhanh', 'tinh_hinh_van_hanh'], true));
    }
}

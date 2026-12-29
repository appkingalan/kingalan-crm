<?php
declare(strict_types=1);

/** Đọc file .env đơn giản (KEY=VALUE, bỏ qua dòng # và dòng trống). */
function load_env(string $file): void
{
    if (!is_readable($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        $_ENV[$key] = $value;
    }
}

function env(string $key, ?string $default = null): ?string
{
    $value = $_ENV[$key] ?? getenv($key);
    return ($value === false || $value === null || $value === '') ? $default : (string) $value;
}

/**
 * Số người Việt gõ: "1.500" = 1500, "12.000,5" = 12000.5, "1,5" hoặc "1.5" = 1.5. Không phải số => null.
 * Dấu chấm theo sau đúng 3 chữ số là dấu phân cách nghìn (đúng cách CRM hiển thị), nên mở ra rồi lưu lại không làm số nhỏ đi 1000 lần.
 */
function vn_number(string $s): ?float
{
    $s = preg_replace('/\s+/u', '', $s) ?? '';
    if (preg_match('/^-?[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/', $s) || substr_count($s, '.') > 1 || (str_contains($s, '.') && str_contains($s, ','))) {
        $s = str_replace('.', '', $s);
    }
    $s = str_replace(',', '.', $s);
    return is_numeric($s) ? (float) $s : null;
}

/** Ngày dạng Y-m-d và có thật trên lịch (2026-13-45 => false). */
function valid_date(mixed $s): bool
{
    return is_string($s) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
}

/** Ô CSV an toàn: chữ bắt đầu bằng = + - @ (không phải số / SĐT) bị Excel hiểu là công thức => thêm dấu nháy đơn ở đầu. */
function csv_safe(string $v): string
{
    return preg_match('/^[=+\-@\t\r]/', $v) && !preg_match('/^[+\-]?[\d\s.,]+$/', $v) ? "'" . $v : $v;
}

/** Escape HTML. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Link nội bộ. Dùng ?p= nên chạy được trên nginx/Apache mà không cần cấu hình rewrite. */
function url(string $page = '', array $query = []): string
{
    if ($page !== '' && $page !== 'office') {
        $query = ['p' => $page] + $query;
    }
    return '/' . ($query ? '?' . http_build_query($query) : '');
}

/** Link tới file tĩnh, kèm phiên bản theo thời gian sửa file để trình duyệt không dùng bản cũ. */
function asset(string $path): string
{
    $file = BASE_PATH . '/public/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string) filemtime($file) : '1';
    return '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

function redirect(string $to): never
{
    if (isset($GLOBALS['_dupKey'])) { // gửi xong mà không báo lỗi / cảnh báo => nhớ lại để bấm đúp không ghi 2 lần
        $msg = (string) ($_SESSION['_flash']['rec'] ?? '');
        if (!preg_match('/^(bad|warn)\|/', $msg)) {
            $_SESSION['_dup'] = array_slice([$GLOBALS['_dupKey'] => [time(), $to]] + (array) ($_SESSION['_dup'] ?? []), 0, 5, true);
        }
    }
    header('Location: ' . $to, true, 302);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $sent = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['_flash'][$key] = $message;
        return null;
    }
    $msg = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $msg;
}

/**
 * Chờ máy chủ ngoài (TikTok, Shopee, Facebook, KA AI...) mà không giữ khoá phiên: các tab CRM khác của cùng người vẫn chạy bình thường.
 * Xong thì mở lại phiên (đọc lại bản mới nhất) để ghi tiếp được thông báo, trạng thái biểu mẫu.
 */
function off_session(callable $do): mixed
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return $do();
    }
    session_write_close();
    try {
        return $do();
    } finally {
        if (!headers_sent()) {
            session_start();
        }
    }
}

/** Hiển thị một view trong app/views, truyền biến qua $data. */
function view(string $name, array $data = []): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    require APP_PATH . '/views/' . $name . '.php';
    return (string) ob_get_clean();
}

/**
 * Bấm đúp nút Lưu / Thu tiền (hoặc mạng chậm bấm lại): biểu mẫu y hệt vừa ghi xong trong vài giây
 * => đưa tới kết quả của lần đầu, không ghi thêm lần nữa. Lần đầu bị báo lỗi / cảnh báo thì vẫn được gửi lại.
 */
function dup_guard(string $page): void
{
    $post = $_POST;
    unset($post['_csrf']);
    $key = sha1($page . '|' . json_encode([$post, array_map(static fn ($f) => [$f['name'] ?? '', $f['size'] ?? 0], $_FILES)], JSON_PARTIAL_OUTPUT_ON_ERROR));
    $hit = $_SESSION['_dup'][$key] ?? null;
    if (is_array($hit) && time() - (int) $hit[0] <= 5) {
        redirect((string) $hit[1]);
    }
    $GLOBALS['_dupKey'] = $key;
}

/** Tham số trên đường dẫn do người dùng / link cũ gửi lên: bỏ dạng mảng và ngày không có thật (31/02, tháng 13) để trang không vỡ. */
function clean_query(array $q): array
{
    foreach ($q as $k => $v) {
        if (!is_string($v) || (preg_match('/^\d{4}-\d{1,2}-\d{1,2}$/', $v) && !valid_date($v))) {
            unset($q[$k]);
        }
    }
    return $q;
}

/** Lỗi bất ngờ: ghi log máy chủ, người dùng thấy trang báo lỗi dễ hiểu thay cho trang trắng (API thì nhận JSON). */
function show_crash(Throwable $ex, string $page): void
{
    if (defined('PAGE_CHECK')) { // bin/page-check.php đang mở thử
        (PAGE_CHECK)($ex);
        return;
    }
    ErrorLog::crash($ex, $page);
    error_log('CRASH ?p=' . $page . ': ' . $ex::class . ' ' . $ex->getMessage() . ' @ ' . str_replace(BASE_PATH . '/', '', $ex->getFile()) . ':' . $ex->getLine());
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $json = str_ends_with($page, '-api') || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: ' . ($json ? 'application/json' : 'text/html') . '; charset=utf-8');
        header('Cache-Control: no-store');
    }
    if ($json) {
        echo json_encode(['ok' => false, 'error' => 'Máy chủ gặp lỗi, anh/chị thử lại sau ít phút.', 'msg' => 'Máy chủ gặp lỗi, thử lại sau ít phút.'], JSON_UNESCAPED_UNICODE);
        return;
    }
    require APP_PATH . '/views/crash.php';
}

/** Lỗi nặng mà PHP không cho bắt (hết bộ nhớ, chạy quá giờ): gọi lúc PHP kết thúc, báo lỗi giống các lỗi khác. */
function fatal_guard(): void
{
    $e = error_get_last();
    if (!$e || !in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }
    ini_set('memory_limit', (string) (memory_get_usage(true) + 64 * 1048576)); // chừa chỗ để vẽ trang báo lỗi
    show_crash(new ErrorException($e['message'], 0, $e['type'], $e['file'], $e['line']), is_string($_GET['p'] ?? null) ? $_GET['p'] : '');
}

/** Icon SVG nét mảnh (bộ icon nằm trong app/icons.php). */
function icon(string $name, string $class = 'ico'): string
{
    static $icons = null;
    $icons ??= require APP_PATH . '/icons.php';
    $body = $icons[$name] ?? $icons['dot'];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
}

/**
 * Gợi ý câu hỏi nhanh cho KA AI theo quyền người dùng (tối đa 6): quản lý thấy điểm nghẽn, doanh thu, công nợ;
 * nhân viên thấy việc của mình, khuyến mãi, doanh số của mình. $agent = trang AI AGENT KA (thêm việc giao / đặt lịch).
 * @return list<array{0:string,1:string}> [nhãn, câu hỏi]
 */
function ai_suggestions(bool $agent = false): array
{
    $mgr = Perm::isManager();
    $ks = Perm::grants('orders');
    $list = [];
    if ($mgr) {
        $list[] = ['Cần xử lý hôm nay', 'Hôm nay có gì cần xử lý?'];
        $list[] = ['Ai đang trễ hạn', 'Ai đang trễ hạn nhiều nhất, trễ những gì?'];
        $list[] = ['Dữ liệu cần sửa', 'Dữ liệu nào còn thiếu hoặc nhập sai cần sửa?'];
        $list[] = ['Doanh thu hôm nay', 'Doanh thu hôm nay thế nào?'];
        $list[] = ['Lãi tháng này', 'Tháng này doanh thu, chi phí quảng cáo và lãi các sàn thế nào? So với tháng trước?'];
        if ($ks) {
            $list[] = ['Ai bán nhiều nhất', 'Ai bán nhiều nhất tháng này?'];
            $list[] = ['Công nợ', 'Khách nào đang nợ nhiều, có nợ quá hạn không?'];
        }
    } else {
        $list[] = ['Việc của tôi', 'Việc của tôi hôm nay?'];
        if ($ks) {
            $list[] = ['Doanh số của tôi', 'Doanh số của tôi tháng này?'];
            $list[] = ['Khuyến mãi', 'Đang có khuyến mãi gì?'];
        }
    }
    $list[] = ['Việc cần duyệt', 'Có gì cần tôi phê duyệt?'];
    if (Perm::grants('products')) {
        $list[] = ['Tồn kho', 'Sản phẩm nào sắp hết hàng?'];
    }
    $list[] = ['Hỏi được gì?', 'KA AI hỏi được những gì?'];
    $list[] = ['Về King Alan', 'Giới thiệu ngắn về King Alan Group và các thương hiệu'];
    if ($agent) { // trang AGENT: luôn có đặt lịch / giao việc
        return [...array_slice($list, 0, 4), ['Đặt lịch họp', 'Đặt lịch họp giao ban 9h sáng mai ở phòng họp'], ['Giao việc', 'Tạo việc cho tôi: kiểm tra tồn kho bông tẩy trang trước 17h hôm nay']];
    }
    return array_slice($list, 0, 6);
}

/** Lời chào theo giờ trong ngày. */
function greeting(): string
{
    $h = (int) date('G');
    return match (true) {
        $h < 11 => 'Chào buổi sáng',
        $h < 14 => 'Chào buổi trưa',
        $h < 18 => 'Chào buổi chiều',
        default => 'Chào buổi tối',
    };
}

function vn_weekday(?int $ts = null): string
{
    $days = ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];
    return $days[(int) date('w', $ts ?? time())];
}

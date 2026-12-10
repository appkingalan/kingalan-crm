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

/** Hiển thị một view trong app/views, truyền biến qua $data. */
function view(string $name, array $data = []): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    require APP_PATH . '/views/' . $name . '.php';
    return (string) ob_get_clean();
}

/** Icon SVG nét mảnh (bộ icon nằm trong app/icons.php). */
function icon(string $name, string $class = 'ico'): string
{
    static $icons = null;
    $icons ??= require APP_PATH . '/icons.php';
    $body = $icons[$name] ?? $icons['dot'];
    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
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

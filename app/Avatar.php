<?php
declare(strict_types=1);

/**
 * Ảnh đại diện của tài khoản. Tệp lưu ngoài public/ (storage/uploads/avatars), tên tệp ghi ở cột users.avatar.
 * Ảnh được cắt vuông + thu về 320px ở trình duyệt; máy chủ kiểm tra lại đúng là ảnh JPEG/PNG/WebP, có GD thì vẽ lại thành JPEG sạch.
 * Ảnh cũ không xoá (giữ dữ liệu), chỉ đổi tên tệp đang dùng.
 */
final class Avatar
{
    private static ?array $map = null;

    public static function dir(): string
    {
        return Records::uploadDir() . '/avatars';
    }

    /** username => tên tệp ảnh (chỉ tài khoản có ảnh). */
    public static function all(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }
        self::$map = [];
        try {
            $pdo = Users::pdo();
            if ($pdo) {
                foreach ($pdo->query("SELECT username, avatar FROM users WHERE avatar IS NOT NULL AND avatar <> ''") as $r) {
                    self::$map[(string) $r['username']] = (string) $r['avatar'];
                }
            }
        } catch (Throwable) {
        }
        return self::$map;
    }

    public static function file(string $username): ?string
    {
        $f = self::all()[$username] ?? '';
        if ($f === '' || !preg_match('/^[a-z0-9._-]+$/i', $f)) {
            return null;
        }
        $abs = self::dir() . '/' . $f;
        return is_file($abs) ? $abs : null;
    }

    /** Đường dẫn ảnh (kèm phiên bản để trình duyệt tải lại khi đổi ảnh), hoặc null. */
    public static function url(?string $username): ?string
    {
        if (!$username || !self::file($username)) {
            return null;
        }
        return url('anh-dai-dien', ['u' => $username, 'v' => substr(md5(self::all()[$username]), 0, 8)]);
    }

    /** Ảnh đại diện hoặc chữ cái đầu khi chưa có ảnh. */
    public static function html(?string $username, string $initials, string $class = 'avatar'): string
    {
        $u = self::url($username);
        $talk = self::talk($username);
        if ($u) {
            return '<span class="' . e($class) . ' has-img"' . $talk . '><img src="' . e($u) . '" alt="" loading="lazy"></span>';
        }
        return '<span class="' . e($class) . '"' . $talk . '>' . e($initials) . '</span>';
    }

    /** Thuộc tính cho ảnh của đồng nghiệp: bấm vào ảnh là mở cửa sổ chat riêng (public/assets/js/chat-dock.js). Rỗng nếu là ảnh của mình, người không có tài khoản, hoặc không có quyền chat. */
    public static function talk(?string $username): string
    {
        if (!$username || !Records::ready() || !Perm::can('chat') || $username === (Perm::me()['username'] ?? '') || !isset(Users::names()[$username])) {
            return '';
        }
        return ' data-talk="' . e($username) . '" data-talk-name="' . e((string) Users::names()[$username]) . '"';
    }

    /** Lưu ảnh tải lên cho tài khoản. Trả về ['ok'=>bool,'msg'=>string]. */
    public static function save(string $username, array $up): array
    {
        $pdo = Users::pdo();
        if (!$pdo || !Users::find($username)) {
            return ['ok' => false, 'msg' => 'Tài khoản này chưa có trong cơ sở dữ liệu nên chưa lưu được ảnh.'];
        }
        $r = self::store($username, $up);
        if (!$r['ok']) {
            return $r;
        }
        $pdo->prepare('UPDATE users SET avatar = ? WHERE username = ?')->execute([$r['name'], $username]);
        self::$map = null;
        if (class_exists('Records') && Records::ready()) {
            Records::log('doi-anh', 'tai-khoan', 0, 'Đổi ảnh đại diện');
        }
        return ['ok' => true, 'msg' => 'Đã đổi ảnh đại diện.', 'url' => self::url($username)];
    }

    /** Kiểm tra, cắt vuông và lưu một ảnh tải lên (ảnh tài khoản, ảnh nhóm chat). Trả về ['ok'=>true,'name'=>tên tệp] hoặc ['ok'=>false,'msg'=>...]. */
    public static function store(string $prefix, array $up): array
    {
        if (($up['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($up['tmp_name'] ?? ''))) {
            return ['ok' => false, 'msg' => 'Chưa nhận được ảnh, hãy chọn lại.'];
        }
        if ((int) $up['size'] > 5 * 1024 * 1024) {
            return ['ok' => false, 'msg' => 'Ảnh lớn hơn 5 MB.'];
        }
        $info = @getimagesize((string) $up['tmp_name']);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($types[$info[2]])) {
            return ['ok' => false, 'msg' => 'Chỉ nhận ảnh JPG, PNG hoặc WebP.'];
        }
        if (!Records::ensureDir(self::dir())) {
            return ['ok' => false, 'msg' => 'Máy chủ không cho ghi thư mục ảnh đại diện.'];
        }
        $base = preg_replace('/[^a-z0-9_-]+/i', '-', $prefix) . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
        $name = '';
        if (function_exists('imagecreatefromstring')) {
            $src = @imagecreatefromstring((string) file_get_contents((string) $up['tmp_name']));
            if ($src) {
                $w = imagesx($src); $h = imagesy($src); $side = min($w, $h);
                $size = min(320, $side);
                $dst = imagecreatetruecolor($size, $size);
                imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $size, $size, $side, $side);
                $name = $base . '.jpg';
                if (!imagejpeg($dst, self::dir() . '/' . $name, 86)) {
                    $name = '';
                }
            }
        }
        if ($name === '') {
            $name = $base . '.' . $types[$info[2]];
            if (!@move_uploaded_file((string) $up['tmp_name'], self::dir() . '/' . $name)) {
                return ['ok' => false, 'msg' => 'Không lưu được ảnh trên máy chủ.'];
            }
        }
        @chmod(self::dir() . '/' . $name, 0666);
        return ['ok' => true, 'name' => $name];
    }

    public static function remove(string $username): array
    {
        $pdo = Users::pdo();
        if (!$pdo) {
            return ['ok' => false, 'msg' => 'Chưa kết nối cơ sở dữ liệu.'];
        }
        $pdo->prepare('UPDATE users SET avatar = NULL WHERE username = ?')->execute([$username]);
        self::$map = null;
        if (class_exists('Records') && Records::ready()) {
            Records::log('bo-anh', 'tai-khoan', 0, 'Bỏ ảnh đại diện');
        }
        return ['ok' => true, 'msg' => 'Đã bỏ ảnh đại diện, dùng lại chữ cái đầu.'];
    }

    /** Gửi tệp ảnh (chỉ cho người đã đăng nhập). */
    public static function serve(string $username): void
    {
        $abs = self::file($username);
        if (!$abs) {
            http_response_code(404);
            exit;
        }
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][strtolower(pathinfo($abs, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($abs));
        header('Cache-Control: private, max-age=2592000');
        header('X-Content-Type-Options: nosniff');
        readfile($abs);
        exit;
    }
}

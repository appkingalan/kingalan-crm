<?php
declare(strict_types=1);

/**
 * Nhập bộ tri thức nội bộ vào Kho tri thức trên server mà KHÔNG để lộ nội dung trên repo công khai.
 * - Lần đầu tạo cặp khoá RSA: khoá riêng chỉ nằm ở storage/kb-private.pem trên server (không có trong git).
 *   Khoá công khai được in ra log deploy để mã hoá gói tri thức.
 * - Gói đã mã hoá (data/kb/*.enc.json: AES-256-GCM, khoá AES bọc bằng RSA-OAEP) chỉ server giải mã được.
 * - Mỗi gói chỉ nhập 1 lần (theo mã băm), nhập lại cùng tài liệu thì cập nhật, không tạo trùng.
 * Deploy tự chạy: php bin/kb-import.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';

$dir = dirname(__DIR__);
$keyFile = $dir . '/storage/kb-private.pem';
if (!is_file($keyFile)) {
    @mkdir($dir . '/storage', 0775, true);
    $k = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    if (!$k || !openssl_pkey_export($k, $pem)) {
        fwrite(STDERR, "Không tạo được khoá RSA.\n");
        exit(1);
    }
    file_put_contents($keyFile, $pem);
    chmod($keyFile, 0600);
    echo "Đã tạo khoá giải mã gói tri thức (storage/kb-private.pem).\n";
}
$priv = openssl_pkey_get_private((string) file_get_contents($keyFile));
$pub = openssl_pkey_get_details($priv)['key'];
echo "KB_PUBLIC_KEY_BEGIN\n" . base64_encode($pub) . "\nKB_PUBLIC_KEY_END\n";

$packs = glob($dir . '/data/kb/*.enc.json') ?: [];
if (!$packs) {
    echo "Không có gói tri thức mã hoá nào cần nhập.\n";
    exit(0);
}
if (!Records::ready()) {
    fwrite(STDERR, "Chưa kết nối được CSDL, bỏ qua nhập tri thức.\n");
    exit(0);
}
// Nhập dưới tên tài khoản quản trị đầu tiên (người tạo tài liệu)
$admin = Records::query("SELECT username, name FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")[0] ?? ['username' => 'he-thong', 'name' => 'Hệ thống'];
(new ReflectionProperty(Perm::class, 'me'))->setValue(null, ['username' => $admin['username'], 'name' => $admin['name'], 'role' => '', 'initials' => 'KA',
    'level' => 'admin', 'modules' => array_keys(Perm::MODULES), 'department_id' => null, 'active' => 1, 'id' => 0]);

foreach ($packs as $f) {
    $raw = (string) file_get_contents($f);
    $flag = 'kb_import_' . substr(hash('sha256', $raw), 0, 16);
    if (Settings::get($flag)) {
        echo basename($f) . ": đã nhập trước đó (" . Settings::get($flag) . ").\n";
        continue;
    }
    $j = json_decode($raw, true);
    $aes = null;
    if (!is_array($j) || !openssl_private_decrypt(base64_decode((string) $j['k']), $aes, $priv, OPENSSL_PKCS1_OAEP_PADDING)) {
        echo basename($f) . ": không giải mã được (gói không dành cho server này).\n";
        continue;
    }
    $zip = openssl_decrypt(base64_decode((string) $j['data']), 'aes-256-gcm', $aes, OPENSSL_RAW_DATA, base64_decode((string) $j['iv']), base64_decode((string) $j['tag']));
    if ($zip === false) {
        echo basename($f) . ": dữ liệu hỏng.\n";
        continue;
    }
    $tmp = tempnam(sys_get_temp_dir(), 'kb');
    file_put_contents($tmp, $zip);
    try {
        $r = Knowledge::import(Knowledge::readZip($tmp), (string) ($j['name'] ?? 'tri-thuc'));
    } finally {
        @unlink($tmp);
    }
    $sum = $r['tao'] . ' mới, ' . $r['cap_nhat'] . ' cập nhật, ' . $r['giu_nguyen'] . ' giữ nguyên, ' . count($r['bo_qua']) . ' bỏ qua';
    Settings::set($flag, date('Y-m-d H:i') . ' · ' . $sum);
    echo basename($f) . ': đã nhập vào Kho tri thức: ' . $sum . ".\n";
}

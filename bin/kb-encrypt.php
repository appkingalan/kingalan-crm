<?php
declare(strict_types=1);

/**
 * Mã hoá gói tri thức (.zip) bằng khoá công khai của server (in trong log deploy, dòng KB_PUBLIC_KEY_BEGIN).
 * Dùng: php bin/kb-encrypt.php <khoá-công-khai-base64> <goi.zip> <data/kb/ten.enc.json> [tên gói]
 * Tệp .enc.json đưa vào repo an toàn: chỉ server có khoá riêng mới giải mã được (bin/kb-import.php).
 */
if (PHP_SAPI !== 'cli' || $argc < 4) {
    fwrite(STDERR, "Dùng: php bin/kb-encrypt.php <khoá-công-khai-base64> <goi.zip> <ra.enc.json> [tên gói]\n");
    exit(1);
}
$pub = openssl_pkey_get_public((string) base64_decode($argv[1]));
$zip = file_get_contents($argv[2]);
if (!$pub || $zip === false) {
    fwrite(STDERR, "Khoá công khai hoặc tệp zip không hợp lệ.\n");
    exit(1);
}
$key = random_bytes(32);
$iv = random_bytes(12);
$tag = '';
$data = openssl_encrypt($zip, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
openssl_public_encrypt($key, $wrapped, $pub, OPENSSL_PKCS1_OAEP_PADDING);
$name = $argv[4] ?? pathinfo($argv[2], PATHINFO_FILENAME);
file_put_contents($argv[3], json_encode(['v' => 1, 'name' => $name, 'k' => base64_encode($wrapped), 'iv' => base64_encode($iv), 'tag' => base64_encode($tag), 'data' => base64_encode($data)], JSON_UNESCAPED_SLASHES) . "\n");
echo "Đã mã hoá: {$argv[3]}\n";

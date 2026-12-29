<?php
declare(strict_types=1);

/**
 * Nhập danh sách kênh aff ban đầu từ tệp đã mã hoá data/aff-channels.enc.json (repo công khai nên không để tên kênh).
 * Khoá giải mã chỉ có trên server (storage/kb-private.pem, do bin/kb-import.php tạo). Mỗi tệp nhập 1 lần. Deploy tự chạy; chỉ in số lượng.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
$file = dirname(__DIR__) . '/data/aff-channels.enc.json';
$priv = @openssl_pkey_get_private((string) @file_get_contents(dirname(__DIR__) . '/storage/kb-private.pem'));
if (is_file($file) && $priv && Records::ready()) {
    $raw = (string) file_get_contents($file);
    $flag = 'aff_channels_' . substr(hash('sha256', $raw), 0, 16);
    $j = json_decode($raw, true);
    if (Settings::get($flag)) {
        echo "Kênh aff: danh sách đã nhập trước đó.\n";
    } elseif (is_array($j) && openssl_private_decrypt(base64_decode((string) $j['k']), $aes, $priv, OPENSSL_PKCS1_OAEP_PADDING)
        && ($text = openssl_decrypt(base64_decode((string) $j['data']), 'aes-256-gcm', $aes, OPENSSL_RAW_DATA, base64_decode((string) $j['iv']), base64_decode((string) $j['tag']))) !== false) {
        $r = AffChannels::addMany($text);
        Settings::set($flag, date('Y-m-d H:i'));
        echo 'Kênh aff: thêm ' . $r['new'] . ', đã có ' . $r['old'] . ', lỗi ' . count($r['bad']) . "\n";
    } else {
        echo "Kênh aff: không giải mã được danh sách.\n";
    }
}
if (Records::ready()) {
    echo 'Kênh aff: tải hồ sơ ' . AffChannels::profiles(time() + 40) . " kênh từ TikTok Shop\n";
    $all = AffChannels::all();
    echo 'Kênh aff: ' . count($all) . ' kênh, ' . count(array_filter($all, static fn ($c) => $c['followers'] !== null)) . ' có follower, ' . count(array_filter($all, static fn ($c) => $c['orders30'] > 0)) . ' có đơn 30 ngày, '
        . count(array_filter($all, static fn ($c) => $c['connected'])) . " đã kết nối\n";
}

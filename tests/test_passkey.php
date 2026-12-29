<?php
// Mở CRM bằng khuôn mặt / vân tay: giả lập điện thoại bằng khoá EC thật, thử đúng và mọi cách giả mạo.
declare(strict_types=1);
$_SERVER['HTTP_HOST'] = 'localhost:8080';
$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile/15E148 Safari/604.1';
$_COOKIE['ka_dev'] = str_repeat('ab', 32);
$_SESSION = [];
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
function ok(bool $c, string $m): void { global $fails; echo $c ? 'OK   ' : 'FAIL ', $m, "\n"; $fails += $c ? 0 : 1; }
function err(callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } }
$pdo = Users::pdo();
$clean = static function () use ($pdo): void { Passkey::forget('pk_nv'); $pdo->exec("DELETE FROM users WHERE username = 'pk_nv'"); Security::q("DELETE FROM ka_devices WHERE username = 'pk_nv'"); Security::q("DELETE FROM ka_security_events WHERE username = 'pk_nv'"); };
$clean();
$pdo->prepare("INSERT INTO users (username, name, role, level, modules, password_hash, active) VALUES ('pk_nv', 'Thử Khuôn Mặt', '', 'staff', 'cong-viec,chat', ?, 1)")->execute([password_hash('matkhau123', PASSWORD_DEFAULT)]);
$u = ['username' => 'pk_nv', 'name' => 'Thử Khuôn Mặt'];
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$der = base64_decode(preg_replace('/-----[^-]+-----|\s/', '', openssl_pkey_get_details($key)['key']));
$cred = random_bytes(20);
$cl = static fn (string $t, string $c, string $o = 'http://localhost:8080') => json_encode(['type' => $t, 'challenge' => $c, 'origin' => $o]);
$ad = static fn (int $flags, int $n, string $rp = 'localhost') => hash('sha256', $rp, true) . chr($flags) . pack('N', $n);
$reg = static fn (string $c, array $x = []) => $x + ['id' => Passkey::b64($cred), 'client' => Passkey::b64($cl('webauthn.create', $c)), 'auth' => Passkey::b64($ad(0x45, 0) . str_repeat("\0", 16) . pack('n', 20) . $cred), 'key' => Passkey::b64($der), 'password' => 'matkhau123'];
$new = static fn () => Passkey::createOptions($u)['challenge'];
$log = static function (?string $c = null, int $flags = 5, int $n = 0, string $o = 'http://localhost:8080', string $rp = 'localhost', $k = null, string $type = 'webauthn.get') use ($cl, $ad, $cred, &$key): array {
    $c ??= Passkey::loginOptions(Passkey::here())['challenge'];
    $a = $ad($flags, $n, $rp); $j = $cl($type, $c, $o);
    openssl_sign($a . hash('sha256', $j, true), $sig, $k ?? $key, OPENSSL_ALGO_SHA256);
    return ['id' => Passkey::b64($cred), 'client' => Passkey::b64($j), 'auth' => Passkey::b64($a), 'sig' => Passkey::b64($sig)];
};
try {
    Security::trustCurrent('pk_nv', 'test');
    ok(str_contains(err(fn () => Passkey::register($u, $reg($new(), ['password' => 'sai-roi']))), 'Mật khẩu'), 'enrol needs the password when not freshly typed');
    ok(err(fn () => Passkey::register($u, $reg('la'))) !== '', 'enrol refuses unknown challenge');
    ok(err(fn () => Passkey::register($u, $reg($new(), ['auth' => Passkey::b64($ad(0x41, 0) . str_repeat("\0", 16) . pack('n', 20) . $cred)]))) !== '', 'enrol needs user verification');
    ok(!Passkey::on('pk_nv') && err(fn () => Passkey::register($u, $reg($new()))) === '' && Passkey::on('pk_nv'), 'enrol works');
    ok(count(Passkey::here()) === 1, 'login page remembers the person on this phone');
    $c = Passkey::loginOptions(Passkey::here())['challenge'];
    ok((Passkey::verify($log($c))['username'] ?? '') === 'pk_nv', 'face login works');
    ok(err(fn () => Passkey::verify($log($c))) !== '', 'same challenge cannot be replayed');
    ok(err(fn () => Passkey::verify($log($new()))) !== '', 'enrol challenge cannot be used to log in');
    ok(err(fn () => Passkey::verify($log(null, 1))) !== '', 'no face / PIN check => refused');
    ok(err(fn () => Passkey::verify($log(null, 5, 0, 'https://app.kinga1an.com.vn'))) !== '', 'fake site refused');
    ok(err(fn () => Passkey::verify($log(null, 5, 0, 'http://localhost:8080', 'evil.vn'))) !== '', 'other domain key refused');
    ok(err(fn () => Passkey::verify($log(null, 5, 0, 'http://localhost:8080', 'localhost', openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])))) !== '', 'wrong key refused');
    ok(err(fn () => Passkey::verify($log(null, 5, 0, 'http://localhost:8080', 'localhost', null, 'webauthn.create'))) !== '', 'wrong type refused');
    $c = Passkey::loginOptions(Passkey::here())['challenge'];
    $_SESSION['_pk'][$c][1] = time() - 700;
    ok(err(fn () => Passkey::verify($log($c))) !== '', 'expired challenge refused');
    $dev = $_COOKIE['ka_dev']; $x = $log(); $_COOKIE['ka_dev'] = str_repeat('cd', 32);
    ok(!Passkey::here() && err(fn () => Passkey::verify($x)) !== '', 'key does not work on another device');
    $_COOKIE['ka_dev'] = $dev;
    $pdo->exec("UPDATE users SET active = 0 WHERE username = 'pk_nv'");
    ok(!Passkey::here(), 'locked account cannot use face login');
    $pdo->exec("UPDATE users SET active = 1 WHERE username = 'pk_nv'");
    $x = $log(); Security::q("UPDATE ka_devices SET status = 'blocked' WHERE username = 'pk_nv'");
    ok(!Passkey::here() && err(fn () => Passkey::verify($x)) !== '', 'blocked device cannot use face login');
    Security::q("UPDATE ka_devices SET status = 'trusted' WHERE username = 'pk_nv'");
    ok(err(fn () => Passkey::verify($log(null, 5, 7))) === '' && err(fn () => Passkey::verify($log(null, 5, 7))) !== '' && !Passkey::on('pk_nv'), 'copied key detected and removed');
    $cred = random_bytes(20); $again = static fn () => Passkey::register($u, ['id' => Passkey::b64($cred), 'auth' => Passkey::b64($ad(0x45, 0) . str_repeat("\0", 16) . pack('n', 20) . $cred)] + $reg($new()));
    $again(); Users::setPassword('pk_nv', 'matkhau456');
    ok(!Passkey::on('pk_nv'), 'changing the password removes face login');
    $_SESSION['_pw_at'] = time(); $again();
    $id = (int) Security::q("SELECT id FROM ka_devices WHERE username = 'pk_nv'")[0]['id'];
    Security::decide($id, 'xoa');
    ok(!Passkey::on('pk_nv'), 'removing the device removes face login');
} finally {
    $clean();
}
echo $fails ? "LỖI $fails\n" : "PASSKEY OK\n";
exit($fails ? 1 : 0);

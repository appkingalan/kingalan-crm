<?php
// Bảng giao việc + thông báo đẩy: mã hoá đúng chuẩn RFC 8291, gửi tới máy của người nhận, gỡ máy hết hạn, trạng thái đã xem.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
Records::ready();

// 1) Ví dụ trong RFC 8291 phụ lục A: cùng khoá + salt phải ra đúng từng byte
$scalar = WebPush::unb64('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw');
$pub = WebPush::unb64('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
$sec1 = hex2bin('30770201010420') . $scalar . hex2bin('a00a06082a8648ce3d030107a144034200') . $pub;
$key = openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($sec1), 64) . '-----END EC PRIVATE KEY-----');
$out = WebPush::encrypt('When I grow up, I want to be a watermelon', WebPush::unb64('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'), WebPush::unb64('BTBZMqHH6r4Tts7J_aSIgg'), $key, WebPush::unb64('DGv6ra1nlYgDCS1FRnbzlw'));
$ok(WebPush::b64($out) === 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', 'RFC 8291 example matches');

// 2) Giao việc => máy của người nhận nhận đúng nội dung (máy chủ thông báo giả, tự giải mã như trình duyệt)
$a = 'gvt_a'; $b = 'gvt_b';
$clean = static function () use ($pdo): void {
    $pdo->exec("DELETE FROM users WHERE username LIKE 'gvt\\_%'"); $pdo->exec("DELETE FROM ka_push_subs WHERE username LIKE 'gvt\\_%'");
    $pdo->exec("DELETE FROM ka_notifications WHERE username LIKE 'gvt\\_%'"); $pdo->exec("DELETE FROM ka_tasks WHERE title LIKE 'GVT %'");
};
$clean();
foreach ([$a => 'Người A', $b => 'Người B'] as $u => $n) { Users::create($u, $n, 'matkhau123', 'NV', 'staff'); }
$log = sys_get_temp_dir() . '/ka_push_' . getmypid() . '.log';
@unlink($log);
$srv = proc_open([PHP_BINARY, '-S', '127.0.0.1:8098', __DIR__ . '/mock_push.php'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, ['PUSH_LOG' => $log] + getenv());
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 8098); $i++) { usleep(100000); }
$ua = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
$ec = openssl_pkey_get_details($ua)['ec'];
$uaPub = "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
$auth = random_bytes(16);
$dev = hash('sha256', 'may-a');
$ok(WebPush::subscribe($a, 'https://evil.example/x', WebPush::b64($uaPub), WebPush::b64($auth), $dev, 'x') !== null, 'unknown push host refused');
$ok(WebPush::subscribe($a, 'https://fcm.googleapis.com.evil.vn/x', WebPush::b64($uaPub), WebPush::b64($auth), $dev, 'x') !== null, 'lookalike host refused');
$ok(WebPush::subscribe($a, 'http://127.0.0.1:8098/ok', WebPush::b64($uaPub), WebPush::b64($auth), $dev, 'Android · Chrome') === null && WebPush::has($a, $dev), 'device subscribed');

[$names, $err] = AssignBoard::assign(['title' => 'GVT quay video', 'nguoi' => [$a, $b], 'deadline' => date('Y-m-d\TH:i', time() + 86400), 'priority' => 'Cao']);
$ok($err === null && $names === ['Người A', 'Người B'], 'one task per person: ' . json_encode([$names, $err], JSON_UNESCAPED_UNICODE));
$r = WebPush::flush();
$ok($r['sent'] === 1 && $r['failed'] === 0, 'pushed to the subscribed device only: ' . json_encode($r));
$req = json_decode((string) @file_get_contents($log), true) ?: [];
$raw = base64_decode($req['body'] ?? '');
$salt = substr($raw, 0, 16); $asPub = substr($raw, 21, 65); $enc = substr($raw, 86);
$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $asPub), 64) . '-----END PUBLIC KEY-----';
$ikm = hash_hkdf('sha256', (string) openssl_pkey_derive($pem, $ua, 32), 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
$plain = openssl_decrypt(substr($enc, 0, -16), 'aes-128-gcm', hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt), OPENSSL_RAW_DATA, hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt), substr($enc, -16));
$msg = json_decode(rtrim((string) $plain, "\x02"), true) ?: [];
$ok(($msg['title'] ?? '') === 'Việc mới được giao' && str_contains($msg['body'] ?? '', 'GVT quay video') && str_contains($msg['url'] ?? '', 'thong-bao-mo'), 'device decrypts the message: ' . json_encode($msg, JSON_UNESCAPED_UNICODE));
// Chữ ký VAPID kiểm được bằng khoá công khai gửi kèm
preg_match('/^vapid t=([^.]+\.[^.]+)\.([^,]+), k=(.+)$/', $req['auth'] ?? '', $m);
$sig = WebPush::unb64($m[2] ?? '');
$int = static function (string $x): string { $x = ltrim($x, "\0"); $x = ord($x[0]) > 127 ? "\0" . $x : $x; return "\x02" . chr(strlen($x)) . $x; };
$der = strlen($sig) === 64 ? $int(substr($sig, 0, 32)) . $int(substr($sig, 32)) : '';
$vp = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . WebPush::unb64($m[3] ?? '')), 64) . '-----END PUBLIC KEY-----';
$ok($der !== '' && openssl_verify($m[1], "\x30" . chr(strlen($der)) . $der, $vp, OPENSSL_ALGO_SHA256) === 1 && ($m[3] ?? '') === WebPush::publicKey(), 'VAPID signature valid');
$claims = json_decode(WebPush::unb64(explode('.', $m[1] ?? '.')[1]), true) ?: [];
$ok(($claims['aud'] ?? '') === 'http://127.0.0.1:8098' && ($claims['exp'] ?? 0) > time() && $claims['exp'] <= time() + 86400, 'VAPID claims');

// 3) Kiểm tra đầu vào
$ok(AssignBoard::assign(['title' => 'GVT x', 'nguoi' => []])[1] !== null, 'needs a person');
$ok(AssignBoard::assign(['title' => ' ', 'nguoi' => [$a]])[1] !== null, 'needs a title');
$ok(AssignBoard::assign(['title' => 'GVT x', 'nguoi' => [$a], 'deadline' => date('Y-m-d\TH:i', time() - 3600)])[1] !== null, 'past deadline refused');
$ok(AssignBoard::assign(['title' => 'GVT x', 'nguoi' => ['khong_co']])[1] !== null, 'unknown person refused');

// 4) Trạng thái đã xem + chuyển người: người mới và người cũ đều được báo
$tid = (int) Records::query("SELECT id FROM ka_tasks WHERE title = 'GVT quay video' AND assignee = ?", [$a])[0]['id'];
$card = static function (int $id): ?array { foreach (AssignBoard::data()['people'] as $p) { foreach ($p['tasks'] as $t) { if ((int) $t['id'] === $id) { return $t; } } } return null; };
$ok(($card($tid)['_state'] ?? '') === 'Chưa xem', 'not seen yet');
$pdo->prepare("UPDATE ka_notifications SET read_at = NOW() WHERE username = ?")->execute([$a]);
$ok(str_starts_with($card($tid)['_state'] ?? '', 'Đã xem'), 'seen after opening');
$ok(AssignBoard::move($tid, $b) === null && ($card($tid)['assignee'] ?? '') === $b, 'moved to B');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND body LIKE '%đã chuyển việc%Người B%'", [$a]) === 1, 'previous person told');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE username = ? AND icon = 'assign' AND link = ?", [$b, url('ql', ['e' => 'tasks', 'id' => $tid])]) === 1, 'new person told');
$ok(AssignBoard::accept($tid) !== null, 'only the assignee can accept');
WebPush::flush();

// 5) Máy đã gỡ (410) thì xoá; tài khoản khoá thì không gửi
$pdo->prepare('UPDATE ka_push_subs SET endpoint = ?, ep_hash = ? WHERE username = ?')->execute(['http://127.0.0.1:8098/gone', hash('sha256', 'http://127.0.0.1:8098/gone'), $a]);
Notify::send($a, 'bell', 'GVT thử 410', '/');
$r = WebPush::flush();
$ok($r['failed'] === 1 && !WebPush::has($a, $dev), 'expired device no longer used');
$ok(WebPush::subscribe($a, 'http://127.0.0.1:8098/gone', WebPush::b64($uaPub), WebPush::b64($auth), $dev, 'x') === WebPush::HET_HAN, 'dead address refused, browser asked for a new one');
$ok(WebPush::renew('http://127.0.0.1:8098/gone', 'http://127.0.0.1:8098/moi', WebPush::b64($uaPub), WebPush::b64($auth)) && WebPush::has($a, $dev), 'address renewed by the service worker without login');
$ok(!WebPush::renew('http://127.0.0.1:8098/la', 'http://127.0.0.1:8098/x', WebPush::b64($uaPub), WebPush::b64($auth)) && !WebPush::renew('http://127.0.0.1:8098/moi', 'https://evil.example/x', WebPush::b64($uaPub), WebPush::b64($auth)), 'unknown old address or foreign host refused');
WebPush::subscribe($a, 'http://127.0.0.1:8098/ok', WebPush::b64($uaPub), WebPush::b64($auth), $dev, 'x');
$pdo->prepare('UPDATE users SET active = 0 WHERE username = ?')->execute([$a]);
Notify::send($a, 'bell', 'GVT khoá', '/');
$ok(WebPush::flush()['sent'] === 0, 'locked account gets nothing');

proc_terminate($srv);
@unlink($log);
$clean();
echo $fails ? "ASSIGN PUSH FAIL\n" : "ASSIGN PUSH OK\n";
exit($fails ? 1 : 0);

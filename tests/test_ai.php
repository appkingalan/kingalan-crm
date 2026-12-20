<?php
// Kiểm thử KA AI có công cụ tra cứu CRM, với máy chủ Claude giả tests/mock_anthropic.php (cổng 8095).
require __DIR__ . '/../app/bootstrap.php';
$_ENV['ANTHROPIC_API_KEY'] = 'test-key';
$_ENV['ANTHROPIC_BASE_URL'] = 'http://127.0.0.1:8095';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$asUser = static function (array $me): void { // đổi người đang hỏi (quyền)
    $p = new ReflectionProperty(Perm::class, 'me');
    $p->setValue(null, $me + ['username' => 'tester', 'name' => 'Tester', 'role' => '', 'initials' => 'T', 'department_id' => null, 'active' => 1, 'id' => 0]);
};
$admin = ['level' => 'admin', 'modules' => array_keys(Perm::MODULES), 'username' => 'hoang', 'name' => 'CEO Hoàng'];
$asUser($admin);
$ok(Ai::ready(), 'AI ready with key + SDK');
$ok(str_contains(Ai::knowledge(), 'Q.P Cosmétique') && str_contains(Ai::knowledge(), 'ALAN Farm') && str_contains(Ai::knowledge(), '038 973 3928'), 'company knowledge loaded');

// Dữ liệu thật để tra
Records::save('products', ['sku' => 'KA-AI-TEST', 'name' => 'Bông tẩy trang thử AI', 'brand' => 'Q.P Cosmétique', 'unit' => 'Gói', 'price' => '55.000', 'cost' => '20000', 'min_stock' => '5', 'status' => 'Đang bán']);
Records::save('docs', ['title' => 'Chính sách đổi trả thử AI', 'category' => 'Chính sách', 'content' => 'Đổi trả trong 3 ngày nếu lỗi nhà sản xuất.']);
Records::save('employees', ['code' => 'KA999', 'name' => 'Nhân viên thử AI', 'position' => 'NV', 'salary' => '9.999.000']);

$ask = static fn (string $q): array => Ai::converse([['role' => 'user', 'content' => $q]]);

// 1. Câu hỏi thường: system có kiến thức công ty + công cụ, có cache
$r = $ask('Giới thiệu King Alan');
$ok($r['error'] === null && str_contains((string) $r['text'], 'KIẾN THỨC CÔNG TY') && str_contains((string) $r['text'], '0825 180 036'), 'knowledge sent in system prompt');
$ok(str_contains((string) $r['text'], 'doanh_thu_san') && str_contains((string) $r['text'], 'tra_cuu_du_lieu') && str_contains((string) $r['text'], 'kol_affiliate'), 'tools sent');
$ok(str_contains((string) $r['text'], 'ephemeral'), 'stable prefix cached');
$sent = json_decode((string) file_get_contents(sys_get_temp_dir() . '/ka_mock_anthropic_last.json'), true);
$ok(($sent['model'] ?? '') === 'claude-opus-5-5' && ($sent['fallbacks'] ?? '') === 'default' && str_contains((string) ($sent['system'][1]['text'] ?? ''), 'DỮ LIỆU THẬT'), 'model, fallback, live context');

$names = array_column($sent['tools'] ?? [], 'name');
$web = array_values(array_filter($sent['tools'] ?? [], static fn ($t) => ($t['name'] ?? '') === 'web_search'))[0] ?? [];
$ok(in_array('web_search', $names, true) && ($web['type'] ?? '') === 'web_search_20260318' && ($web['max_uses'] ?? 0) === 4, 'web search tool sent (snake_case on wire)');
$ok(isset($sent['tools'][0]['input_schema']['properties']), 'custom tool schema sent as input_schema');
$ok(str_contains(Ai::knowledge(), 'Henry Nguyễn') && str_contains(Ai::knowledge(), '0316133221'), 'knowledge has name disambiguation + legal entity');
$r = $ask('NOWEB xin chào');
$sent = json_decode((string) file_get_contents(sys_get_temp_dir() . '/ka_mock_anthropic_last.json'), true);
$ok($r['error'] === null && !in_array('web_search', array_column($sent['tools'] ?? [], 'name'), true), 'retries without web search when org has it disabled');

// 2. Tra sản phẩm thật qua công cụ
$r = $ask('TOOL:tra_cuu_du_lieu:{"loai":"products","tu_khoa":"KA-AI-TEST"}');
$ok($r['tools'] === ['tra_cuu_du_lieu'] && str_contains((string) $r['text'], 'Bông tẩy trang thử AI') && str_contains((string) $r['text'], '55000'), 'product lookup returns real row');
// 3. Thống kê theo nhóm
$r = $ask('TOOL:thong_ke_du_lieu:{"loai":"products","nhom_theo":"brand"}');
$ok(str_contains((string) $r['text'], 'KQ:') && str_contains((string) $r['text'], 'Q.P Cosmétique'), 'stats grouped by brand');
$r = $ask('TOOL:thong_ke_du_lieu:{"loai":"products","nhom_theo":"khong_co"}');
$ok(str_contains((string) $r['text'], 'LOI:'), 'stats rejects unknown column (no SQL injection)');
// 4. Kho tri thức
$r = $ask('TOOL:tim_tai_lieu:{"tu_khoa":"đổi trả"}');
$ok(str_contains((string) $r['text'], 'Đổi trả trong 3 ngày'), 'knowledge base docs search');
// 5. Doanh thu sàn + đơn tay
$r = $ask('TOOL:doanh_thu_san:{"tu_ngay":"2026-12-01","den_ngay":"2026-12-12"}');
$ok(str_contains((string) $r['text'], 'KQ:') && str_contains((string) $r['text'], 'don_tay_dai_ly_si') && str_contains((string) $r['text'], 'TikTok'), 'marketplace revenue tool');
$r = $ask('TOOL:doanh_thu_san:{"tu_ngay":"12/2026","den_ngay":"x"}');
$ok(str_contains((string) $r['text'], 'LOI:'), 'bad date rejected');
foreach (['ban_hang_trong_ngay' => '{"ngay":"2026-12-12"}', 'san_pham_ban_chay' => '{"tu_ngay":"2026-11-12","den_ngay":"2026-12-12"}', 'kol_affiliate' => '{"tu_ngay":"2026-11-12","den_ngay":"2026-12-12"}', 'hop_thu_khach_hang' => '{}'] as $t => $in) {
    $r = $ask("TOOL:$t:$in");
    $ok(str_contains((string) $r['text'], 'KQ:'), "tool $t runs");
}
// 6. Lương: quản lý thấy, nhân viên không thấy
$r = $ask('TOOL:tra_cuu_du_lieu:{"loai":"employees","tu_khoa":"KA999"}');
$ok(str_contains((string) $r['text'], 'Lương') && str_contains((string) $r['text'], '9999000'), 'admin sees salary');
$asUser(['level' => 'staff', 'modules' => array_merge(Perm::BASE, ['nhan-su'])]);
$r = $ask('TOOL:tra_cuu_du_lieu:{"loai":"employees","tu_khoa":"KA999"}');
$ok(str_contains((string) $r['text'], 'Nhân viên thử AI') && !str_contains((string) $r['text'], '9999000'), 'staff does not see salary');
$r = $ask('TOOL:thong_ke_du_lieu:{"loai":"employees","cot_tong":"salary"}');
$ok(str_contains((string) $r['text'], 'LOI:'), 'staff cannot sum salary');
// 7. Không có quyền => báo rõ, không có số
$r = $ask('TOOL:doanh_thu_san:{"tu_ngay":"2026-12-01","den_ngay":"2026-12-12"}');
$ok(str_contains((string) $r['text'], 'LOI:') && str_contains((string) $r['text'], 'không có quyền'), 'no permission for revenue');
$r = $ask('TOOL:tra_cuu_du_lieu:{"loai":"products","tu_khoa":"KA-AI-TEST"}');
$ok(str_contains((string) $r['text'], 'không có quyền') && !str_contains((string) $r['text'], '55000'), 'no permission for products');
// 8. Lưu lịch sử + nhật ký qua Ai::ask
$asUser($admin);
$a = Ai::ask('TOOL:tim_tai_lieu:{"tu_khoa":"đổi trả"}');
$ok(($a['tools'] ?? []) === ['tim_tai_lieu'] && $a['error'] === null, 'ask returns tools used');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_ai_messages WHERE username = 'hoang' AND role = 'assistant' AND content LIKE '%Đổi trả trong 3 ngày%'") >= 1, 'answer saved to history');
$ok((int) Records::scalar("SELECT COUNT(*) FROM ka_activity WHERE action = 'ai' AND summary LIKE '%tim_tai_lieu%'") >= 1, 'AI lookup in activity log');
// 9. Khoá sai => báo rõ
$_ENV['ANTHROPIC_API_KEY'] = 'wrong';
$r = $ask('xin chào');
$ok($r['text'] === null && str_contains((string) $r['error'], 'không hợp lệ'), 'invalid key explained');
// 10. Nhập bộ tri thức (gói tự tạo trong test, không dùng tài liệu thật)
$asUser($admin);
$pack = [
    'README.md' => "# Mục lục\n",
    'manifest.json' => json_encode([['path' => '01_Ho_So/README.md', 'access' => 'internal', 'status' => 'pending_review'], ['path' => '02_Mat/README.md', 'access' => 'secret', 'status' => 'pending_review'], ['path' => '03_Gia/README.md', 'access' => 'restricted', 'status' => 'pending_review']]),
    '01_Ho_So/README.md' => "# 01 — HO SO\nHồ sơ thử nghiệm\n\nChiết khấu đại lý thử nghiệm là 7 phần trăm cho đơn từ 50 thùng.",
    '02_Mat/README.md' => "# 02 — MAT\nTài liệu mật thử nghiệm\n\nMã bí mật thử nghiệm XYZ-SECRET-42.",
    '03_Gia/README.md' => "# 03 — GIA\nGiá thử nghiệm\n\n- Giá bán lẻ gói thử 30.000đ.\n- Giá vốn gói thử 11.000đ, doanh thu thử 99 triệu/ngày.\n- Người phụ trách thử nghiệm: Chị Lan.",
];
$r1 = Knowledge::import($pack, 'GOI_THU');
$ok($r1['tao'] === 3 && count($r1['bo_qua']) === 2, 'knowledge pack imported (3 docs, README + manifest skipped)');
$r2 = Knowledge::import($pack, 'GOI_THU');
$ok($r2['tao'] === 0 && $r2['giu_nguyen'] === 3, 'reimport same pack does not duplicate');
$pack['01_Ho_So/README.md'] .= "\nCập nhật thêm.";
$r3 = Knowledge::import($pack, 'GOI_THU');
$ok($r3['cap_nhat'] === 1 && $r3['giu_nguyen'] === 2, 'changed file updated in place');
$ok((Records::query("SELECT access FROM ka_docs WHERE code = 'GOITHU:03_Gia/README.md'")[0]['access'] ?? '') === 'Nội bộ', 'restricted in manifest => visible to all (CEO rule), lines redacted instead');
$sec = Records::query("SELECT access, review, code FROM ka_docs WHERE code = 'GOITHU:02_Mat/README.md'")[0] ?? [];
$ok(($sec['access'] ?? '') === 'Hạn chế (CEO/quản lý)' && ($sec['review'] ?? '') === 'Chờ duyệt', 'manifest access/status applied');
if (class_exists(ZipArchive::class)) {
    $zp = sys_get_temp_dir() . '/ka_kb_test.zip';
    @unlink($zp);
    $z = new ZipArchive();
    $z->open($zp, ZipArchive::CREATE);
    $z->addFromString('GOI/a/README.md', '# A');
    $z->addFromString('GOI/../evil.md', 'x');
    $z->addFromString('GOI/.hidden.md', 'x');
    $z->addFromString('GOI/b.php', '<?php');
    $z->close();
    $files = Knowledge::readZip($zp);
    $ok(array_keys($files) === ['a/README.md'], 'zip reader keeps only safe text files, strips root');
    $m = new ReflectionMethod(Knowledge::class, 'zipEntries');
    $ent = $m->invoke(null, $zp);
    $got = [];
    foreach ($ent as [$nm, $rd]) { $got[$nm] = $rd(); }
    $ok(($got['GOI/a/README.md'] ?? '') === '# A', 'pure-PHP zip fallback reads deflated entries');
}
$secId = (int) Records::scalar("SELECT id FROM ka_docs WHERE code = 'GOITHU:02_Mat/README.md'");
[$j] = AiTools::run('tim_tai_lieu', ['tu_khoa' => 'XYZ-SECRET-42']);
$ok(str_contains($j, 'XYZ-SECRET-42') && str_contains($j, 'Hạn chế'), 'manager reads restricted doc via AI tool');
$asUser(['level' => 'staff', 'modules' => Perm::BASE]);
[$j] = AiTools::run('tim_tai_lieu', ['tu_khoa' => 'XYZ-SECRET-42']);
$ok(!str_contains($j, 'Mã bí mật') && !str_contains($j, 'Tài liệu mật'), 'staff cannot read restricted doc via AI tool');
[$j, $err] = AiTools::run('tim_tai_lieu', ['id' => $secId]);
$ok($err && !str_contains($j, 'XYZ-SECRET-42'), 'staff cannot open restricted doc by id');
$ok(Records::find('docs', $secId) === null && Records::list('docs', ['q' => 'XYZ-SECRET'])['total'] === 0, 'restricted doc hidden in list/find for staff');
[$j] = AiTools::run('thong_ke_du_lieu', ['loai' => 'docs', 'nhom_theo' => 'title']);
$ok(!str_contains($j, 'MAT') && !str_contains($j, 'mật'), 'restricted doc hidden in stats for staff');
$giaId = (int) Records::scalar("SELECT id FROM ka_docs WHERE code = 'GOITHU:03_Gia/README.md'");
$g = Records::find('docs', $giaId)['content'] ?? '';
$ok(str_contains($g, '30.000đ') && str_contains($g, 'Chị Lan') && !str_contains($g, '11.000đ') && !str_contains($g, '99 triệu') && str_contains($g, '[Ẩn:'), 'staff sees doc but cost/revenue lines hidden');
[$j] = AiTools::run('tim_tai_lieu', ['id' => $giaId]);
$ok(str_contains($j, '30.000đ') && !str_contains($j, '11.000đ'), 'AI tool gives staff redacted doc');
$asUser(['level' => 'staff', 'modules' => array_merge(Perm::BASE, ['kho', 'tmdt', 'kinh-doanh'])]);
[$j] = AiTools::run('tra_cuu_du_lieu', ['loai' => 'products', 'tu_khoa' => 'KA-AI-TEST']);
$ok(str_contains($j, '55000') && !str_contains($j, 'Giá vốn') && !str_contains($j, '20000'), 'staff product lookup hides cost price');
[$j, $err] = AiTools::run('doanh_thu_san', ['tu_ngay' => '2026-12-01', 'den_ngay' => '2026-12-12']);
$ok($err && str_contains($j, 'chỉ CEO'), 'staff with TMĐT module cannot get revenue via KA AI');
[$j, $err] = AiTools::run('tra_cuu_du_lieu', ['loai' => 'orders']);
$ok(!$err && !str_contains($j, 'Tổng tiền'), 'staff order lookup hides money columns');
$asUser(['level' => 'manager', 'modules' => array_keys(Perm::MODULES)]);
$ok(str_contains(Records::find('docs', $giaId)['content'] ?? '', '11.000đ'), 'manager sees full doc');
$asUser(['level' => 'staff', 'modules' => Perm::BASE]);
[$j] = AiTools::run('tim_tai_lieu', ['tu_khoa' => 'zzzkhongco']);
$ok(str_contains($j, 'muc_luc') && str_contains($j, 'thử nghiệm'), 'no match returns doc index');

// 10b. Gói mã hoá nhập qua deploy (bin/kb-import.php): khoá riêng chỉ ở storage/ của server
$root = dirname(__DIR__);
$o1 = (string) shell_exec('php ' . escapeshellarg($root . '/bin/kb-import.php') . ' 2>&1');
$pubB64 = preg_match('/KB_PUBLIC_KEY_BEGIN\n(.+)\nKB_PUBLIC_KEY_END/', $o1, $mm) ? $mm[1] : '';
$ok($pubB64 !== '' && is_file($root . '/storage/kb-private.pem'), 'server key created, public key printed for deploy log');
$zt = sys_get_temp_dir() . '/ka_kb_enc.zip';
@unlink($zt);
if (class_exists(ZipArchive::class) && $pubB64 !== '') {
    $z = new ZipArchive();
    $z->open($zt, ZipArchive::CREATE);
    $z->addFromString('GOI2/README.md', '# Mục lục');
    $z->addFromString('GOI2/01_A/README.md', "# 01 — A\nTài liệu mã hoá thử\n\nNội dung mã hoá thử ENC-OK-77.");
    $z->close();
    @mkdir($root . '/data/kb', 0775, true);
    $enc = $root . '/data/kb/zz-test.enc.json';
    shell_exec('php ' . escapeshellarg($root . '/bin/kb-encrypt.php') . ' ' . escapeshellarg($pubB64) . ' ' . escapeshellarg($zt) . ' ' . escapeshellarg($enc) . ' GOI_MA_HOA');
    $ok(is_file($enc) && !str_contains((string) file_get_contents($enc), 'ENC-OK-77'), 'pack encrypted (no plain text in file)');
    $o2 = (string) shell_exec('php ' . escapeshellarg($root . '/bin/kb-import.php') . ' 2>&1');
    $o3 = (string) shell_exec('php ' . escapeshellarg($root . '/bin/kb-import.php') . ' 2>&1');
    @unlink($enc);
    $ok(str_contains($o2, '1 mới') && str_contains($o3, 'đã nhập trước đó') && (int) Records::scalar("SELECT COUNT(*) FROM ka_docs WHERE content LIKE '%ENC-OK-77%'") === 1, 'server decrypts + imports once');
}

// 11. Chưa có khoá: trả lời từ CRM + Kho tri thức
$_ENV['ANTHROPIC_API_KEY'] = '';
$asUser($admin);
$ok(!Ai::ready(), 'no key => offline mode');
$p = AiOffline::period('top 10 san pham ban chay 7 ngay qua');
$ok($p[0] === date('Y-m-d', strtotime('-6 day')) && $p[1] === date('Y-m-d'), 'period: 7 ngày qua');
$p = AiOffline::period(AiOffline::plain('Lãi tháng trước'));
$ok($p[0] === date('Y-m-d', strtotime('first day of last month')), 'period: tháng trước (accents removed)');
$p = AiOffline::period('doanh thu thang 11/2026');
$ok($p[0] === '2026-11-01' && $p[1] === min('2026-11-30', date('Y-m-d')), 'period: tháng 11/2026');
$a = Ai::ask('Top 10 sản phẩm bán chạy 7 ngày qua?');
$ok(($a['tools'] ?? []) === ['san_pham_ban_chay'] && (str_contains($a['text'], 'Top') || str_contains($a['text'], 'Chưa có đơn')), 'offline: top products answered from CRM');
$a = Ai::ask('Lãi tháng này');
$ok(($a['tools'] ?? []) === ['doanh_thu_san'] && str_contains($a['text'], 'Đơn tay'), 'offline: profit this month');
// Câu hỏi nhiều kỳ + LIVE + thực nhận sau huỷ/hoàn (số thật từ CRM / TikTok)
$q = 'doanh thu live trên kênh chính tháng trước tổng bao nhiêu và hôm nay bao nhiêu, tổng doanh thu và tổng thực tế nhận sau hoàn hủy';
$ps = AiOffline::periods(AiOffline::plain($q));
$ok(count($ps) === 2 && $ps[0][2] === 'tháng trước' && $ps[1][2] === 'hôm nay', 'periods: tháng trước + hôm nay');
$_ENV['TIKTOK_API_HOST'] = 'http://127.0.0.1:8092';
$_ENV['TIKTOK_APP_KEY'] = 'k';
$_ENV['TIKTOK_APP_SECRET'] = 's';
$ok(TikTokShop::configured(), 'tiktok configured for LIVE test');
if (TikTokShop::configured()) {
    TikTokShop::db()->exec("DELETE FROM tiktok_lives WHERE id LIKE 'AITEST%'");
    TikTokLive::save('AITESTSHOP', [
        ['id' => 'AITEST1', 'title' => 'Live sáng', 'username' => 'qp_chinh', 'start_time' => strtotime('today 09:00'), 'end_time' => strtotime('today 11:00'),
            'sales_performance' => ['gmv' => ['amount' => '1234000'], 'sku_orders' => 12, 'items_sold' => 15], 'interaction_performance' => ['viewers' => 900]],
        ['id' => 'AITEST2', 'title' => 'Live phụ', 'username' => 'qp_phu', 'start_time' => strtotime('today 14:00'), 'end_time' => strtotime('today 15:00'),
            'sales_performance' => ['gmv' => ['amount' => '100000'], 'sku_orders' => 1, 'items_sold' => 1], 'interaction_performance' => ['viewers' => 50]],
    ]);
}
$a = Ai::ask($q);
$ok(($a['tools'] ?? []) === ['doanh_thu_live'] && str_contains($a['text'], 'Doanh thu LIVE TikTok tháng trước') && str_contains($a['text'], 'Doanh thu LIVE TikTok hôm nay'), 'offline: LIVE revenue for 2 periods');
if (TikTokShop::configured()) {
    $ok(str_contains($a['text'], 'Kênh chính @qp_chinh: 1 phiên, GMV 1.234.000') && str_contains($a['text'], 'Tổng LIVE của shop: 2 phiên'), 'offline: main LIVE channel = biggest GMV, totals');
    $ok(str_contains($a['text'], 'thực nhận về ví'), 'offline: LIVE answer shows whole-shop received money');
    TikTokShop::db()->exec("DELETE FROM tiktok_lives WHERE id LIKE 'AITEST%'");
}
$a = Ai::ask('Tổng doanh thu tháng trước và hôm nay, thực nhận sau hoàn huỷ bao nhiêu');
$ok(($a['tools'] ?? []) === ['doanh_thu_san'] && substr_count($a['text'], 'Doanh thu ') >= 2 && str_contains($a['text'], 'Đơn huỷ') && str_contains($a['text'], 'Thực nhận'), 'offline: gross vs received after cancels, 2 periods');
[$j, $err] = AiTools::run('doanh_thu_live', ['tu_ngay' => date('Y-m-01'), 'den_ngay' => date('Y-m-d')]);
$ok(!$err && str_contains($j, 'phien_live_shop') && str_contains($j, 'kol_koc_affiliate'), 'tool doanh_thu_live returns JSON');
$a = Ai::ask('Doanh thu hôm nay');
$ok(($a['tools'] ?? []) === ['ban_hang_trong_ngay'] && str_contains($a['text'], 'hôm nay'), 'offline: sales today');
$a = Ai::ask('KOL ra đơn tháng này');
$ok(($a['tools'] ?? []) === ['kol_affiliate'], 'offline: KOL stats');
$a = Ai::ask('chiết khấu đại lý bao nhiêu');
$ok(str_contains($a['text'], '7 phần trăm') && str_contains($a['text'], 'Nguồn'), 'offline: answers from knowledge docs with source');
$a = Ai::ask('hotline Q.P Cosmétique');
$ok(str_contains($a['text'], '0825 180 036'), 'offline: answers from company knowledge');
$a = Ai::ask('có bao nhiêu khách hàng');
$ok(($a['tools'] ?? []) === ['tra_cuu_du_lieu'] && str_contains($a['text'], 'Khách hàng'), 'offline: entity count');
$asUser(['level' => 'staff', 'modules' => Perm::BASE]);
$a = Ai::ask('Doanh thu tháng này');
$ok(str_contains($a['text'], 'chưa được cấp quyền') && !str_contains($a['text'], 'đ,'), 'offline: no permission explained');
$a = Ai::ask('mã bí mật thử nghiệm');
$ok(!str_contains($a['text'], 'XYZ-SECRET-42'), 'offline: staff never sees restricted doc');
$a = Ai::ask('qwerty asdfgh');
$ok(str_contains($a['text'], 'Top 10 sản phẩm'), 'offline: unknown question shows examples');
// 12. AI AGENT KA
$asUser($admin);
$_ENV['ANTHROPIC_API_KEY'] = '';
$rep = Agents::dailyText(date('Y-m-d', strtotime('-1 day')));
$ok(str_contains($rep, 'BÁO CÁO NGÀY') && str_contains($rep, '3 việc nên làm') && str_contains($rep, 'Tồn kho'), 'agent: morning CEO report works without AI key');
$st = Agents::stockText();
$ok(str_contains($st, 'DỰ BÁO TỒN KHO') && str_contains($st, 'Mùa sale'), 'agent: stock forecast works without AI key');
$sd = Agents::saleDays();
$ok(count($sd) >= 2 && $sd[0][0] > date('Y-m-d'), 'agent: upcoming sale days');
$rid = Agents::start('bao-cao', 'Báo cáo thử', ['ngay' => date('Y-m-d')]);
Agents::execute($rid);
$ok((Agents::run($rid)['status'] ?? '') === 'done', 'agent run saved + executed');
$ok(count(Agents::fields('noi-dung')) === 3 && count(Agents::LIST) === 18, 'agent list + fields');
$asUser(['level' => 'staff', 'modules' => array_merge(Perm::BASE, ['marketing'])]);
$ok(!Agents::can('bao-cao') && !Agents::can('quang-cao') && !Agents::can('gia-km') && Agents::can('noi-dung') && Agents::can('live-koc'), 'agent permissions (revenue/ads/cost agents manager-only)');
$ok(Agents::run($rid) === null, 'staff cannot open manager agent run');
$asUser($admin);
$_ENV['ANTHROPIC_API_KEY'] = 'test-key';
$rid = Agents::start('noi-dung', 'Nội dung thử', ['product_id' => (string) Records::scalar("SELECT id FROM ka_products WHERE sku = 'KA-AI-TEST'"), 'loai' => 'seo', 'ghi_chu' => '']);
Agents::execute($rid);
$rr = Agents::run($rid);
$ok(($rr['status'] ?? '') === 'done' && (string) $rr['output'] !== '' && str_contains(Agents::contentPrompt(['product_id' => Records::scalar("SELECT id FROM ka_products WHERE sku = 'KA-AI-TEST'"), 'loai' => 'seo']), 'Bông tẩy trang thử AI'), 'content agent runs with real product data');
$ok(isset(Agents::draftReply('tiktok', 'x', 'khong-co')['error']), 'cskh draft: unknown conversation handled');
// Hành động của agent trong CRM
[$j, $err] = AiTools::run('tao_cong_viec', ['tieu_de' => 'Việc thử AGENT', 'giao_cho' => 'hoang', 'han' => date('Y-m-d', strtotime('+1 day')) . ' 17:00', 'uu_tien' => 'Cao']);
$tid = (int) Records::scalar("SELECT id FROM ka_tasks WHERE title = 'Việc thử AGENT'");
$ok(!$err && $tid > 0 && str_contains($j, 'da_thuc_hien'), 'agent creates task');
[$j, $err] = AiTools::run('tao_cong_viec', ['tieu_de' => 'X', 'giao_cho' => 'nguoi-khong-ton-tai-zzz']);
$ok($err && str_contains($j, 'Không tìm thấy'), 'agent refuses unknown assignee');
[$j, $err] = AiTools::run('tao_lich', ['noi_dung' => 'Họp thử AGENT', 'bat_dau' => date('Y-m-d', strtotime('+1 day')) . ' 09:00', 'loai' => 'Họp']);
$ok(!$err && (int) Records::scalar("SELECT COUNT(*) FROM ka_events WHERE title = 'Họp thử AGENT'") === 1, 'agent creates calendar event');
[$j, $err] = AiTools::run('tao_tai_lieu', ['tieu_de' => 'Biên bản thử AGENT', 'noi_dung' => 'Nội dung biên bản.']);
$ok(!$err && (Records::query("SELECT review FROM ka_docs WHERE title = 'Biên bản thử AGENT'")[0]['review'] ?? '') === 'Chờ duyệt', 'agent saves doc (pending review)');
[$j, $err] = AiTools::run('gui_thong_bao', ['nguoi_nhan' => 'hoang', 'noi_dung' => 'Nhắc thử AGENT']);
$ok(!$err && (int) Records::scalar("SELECT COUNT(*) FROM ka_notifications WHERE body LIKE '%Nhắc thử AGENT%'") >= 1, 'agent sends internal notification');
$asUser(['level' => 'staff', 'modules' => Perm::BASE, 'username' => 'nguoi-khac']);
[$j, $err] = AiTools::run('cap_nhat_cong_viec', ['id' => $tid, 'trang_thai' => 'Hoàn thành']);
$ok($err && str_contains($j, 'không có quyền'), 'staff cannot update someone else\'s task');
$asUser($admin);
[$j, $err] = AiTools::run('cap_nhat_cong_viec', ['id' => $tid, 'trang_thai' => 'Hoàn thành']);
$ok(!$err && (Records::query('SELECT status, progress FROM ka_tasks WHERE id = ?', [$tid])[0]['progress'] ?? 0) == 100, 'agent updates task (done => 100%)');
$r = Ai::converse([['role' => 'user', 'content' => 'TOOL:tao_lich:{"noi_dung":"Họp mock AGENT","bat_dau":"2027-01-05 09:00"}']]);
$ok(in_array('tao_lich', $r['tools'], true) && str_contains((string) $r['text'], 'KQ:'), 'chat agent performs action via tool loop');
// 13. Agent đối thủ quét các sàn + Google (tìm web nhiều lần + đọc trang)
$r = Ai::converse([['role' => 'user', 'content' => 'quét đối thủ']], 3, ['web_uses' => 20, 'fetch' => true]);
$sent = json_decode((string) file_get_contents(sys_get_temp_dir() . '/ka_mock_anthropic_last.json'), true);
$byName = array_column($sent['tools'] ?? [], null, 'name');
$ok($r['error'] === null && ($byName['web_search']['max_uses'] ?? 0) === 20 && ($byName['web_fetch']['type'] ?? '') === 'web_fetch_20260318', 'competitor scan sends web_search x20 + web_fetch');
$r = Ai::converse([['role' => 'user', 'content' => 'NOFETCH quét']], 3, ['web_uses' => 20, 'fetch' => true]);
$sent = json_decode((string) file_get_contents(sys_get_temp_dir() . '/ka_mock_anthropic_last.json'), true);
$names = array_column($sent['tools'] ?? [], 'name');
$ok($r['error'] === null && in_array('web_search', $names, true) && !in_array('web_fetch', $names, true), 'web_fetch disabled on account => retries with search only');
$cp = Agents::competitorPrompt([]);
$ok(str_contains($cp, 'site:shopee.vn') && str_contains($cp, 'TikTok Shop') && str_contains($cp, 'site:lazada.vn') && str_contains($cp, 'Google') && str_contains($cp, 'TỰ TÌM'), 'competitor prompt scans Shopee, TikTok Shop, Lazada, Google; auto-discovers without list');
// 14. Agent tự chạy theo chuỗi + kết luận cuối
$asUser($admin);
Agents::restartChain();
$ok(Agents::nextDue() === 'bao-cao', 'chain: restart => first agent due is morning report (no hour wait)');
$r1 = Agents::autoRun('doi-thu');
$ok($r1['status'] === 'done' && Agents::nextDue() !== 'doi-thu', 'chain: auto competitor run marks period done');
$ok(str_contains(Agents::upstream('gia-km'), 'Theo dõi đối thủ'), 'chain: price agent reads competitor result');
$ok(Agents::autoProduct('noi-dung') > 0, 'auto: agent picks a product itself');
$r2 = Agents::autoRun('noi-dung');
$in2 = json_decode((string) (Records::query('SELECT input FROM ka_agent_runs WHERE id = ?', [$r2['id']])[0]['input'] ?? ''), true);
$ok($r2['status'] === 'done' && (int) ($in2['product_id'] ?? 0) > 0, 'auto: content agent runs with auto-picked product');
$r3 = Agents::autoRun('tong-hop');
$fin = Agents::lastOutput('tong-hop');
$ok($r3['status'] === 'done' && $fin && (int) $fin['id'] === $r3['id'], 'chain: final CEO conclusion produced');
$ok(str_contains(Agents::upstream('tong-hop'), 'Nội dung & SEO'), 'chain: final agent reads all agents');
$ed = Agents::edition(date('Y-m-d'));
$edA = array_column($ed, 'agent');
$ok(($edA[0] ?? '') === 'tong-hop' && in_array('doi-thu', $edA, true) && in_array('noi-dung', $edA, true) && str_contains((string) $ed[0]['output'], (string) $fin['output']) && in_array(date('Y-m-d'), Agents::editionDays(), true), 'edition: full morning bulletin = conclusion first, then every auto run of the day');
$ok(Agents::edition('2001-01-01') === [], 'edition: empty for a day without runs');
$ok(str_contains(Agents::reviewPrompt([]), 'TỰ GOM') && str_contains(Agents::strategyPrompt([]), 'TỰ XÁC ĐỊNH'), 'auto: empty inputs => agents collect data themselves');
$cs = Agents::start('cskh', 'Nháp thử', [], 'tiktok|acc1|conv1');
Agents::finish($cs, 'Bản nháp AI', null);
$ok(Agents::savedDraft('tiktok', 'acc1', 'conv1', time() - 60) === 'Bản nháp AI' && Agents::savedDraft('tiktok', 'acc1', 'conv1', time() + 60) === null, 'cskh: auto draft saved, ignored after newer customer message');
$asUser(['level' => 'staff', 'modules' => array_merge(Perm::BASE, ['marketing'])]);
$ok(Agents::run($r2['id']) !== null && Agents::run($r3['id']) === null, 'auto runs: staff sees shared content run, not CEO conclusion');
$edS = array_column(Agents::edition(date('Y-m-d')), 'agent');
$ok(in_array('noi-dung', $edS, true) && !in_array('tong-hop', $edS, true) && !in_array('doi-thu', $edS, true), 'edition: staff sees only shared agents in the bulletin');
$ok(Agents::upstream('tong-hop') === '' || !str_contains(Agents::upstream('tong-hop'), 'Theo dõi đối thủ'), 'chain: staff context never pulls manager-only results');
$asUser($admin);
// 14b. Đội Media: nghiên cứu → kiểu video → kịch bản (tự vào lịch đăng) → xây kênh
$ok(count(array_intersect(Agents::MEDIA, Agents::SHARED)) === 4 && array_keys(array_filter(Agents::AUTO, static fn ($a) => $a[0] === '6h')) === ['nghien-cuu'], 'media: 4 shared agents, research runs every 6h');
$rp = MediaTeam::researchPrompt([], 'LUOT TRUOC', '');
$ok(str_contains($rp, 'TikTok') && str_contains($rp, 'Facebook') && str_contains($rp, 'Google') && str_contains($rp, 'Shopee') && str_contains($rp, 'LUOT TRUOC') && str_contains($rp, '[MỚI]'), 'media: research prompt scans TikTok/Facebook/Google/marketplaces, compares previous run');
$vd = MediaTeam::videoData();
$ok(!str_contains(json_encode($vd, JSON_UNESCAPED_UNICODE), 'gmv') && isset($vd['ky']), 'media: video data has no money figures');
$ok(str_contains(MediaTeam::formatPrompt([], ''), 'Before / After') && str_contains(MediaTeam::scriptPrompt([], ''), '=== KỊCH BẢN 1 |'), 'media: format + script prompts');
$before = (int) Records::scalar('SELECT COUNT(*) FROM ka_contents');
$scr = "Mở đầu\n=== KỊCH BẢN 1 | Bông tẩy trang không xơ thử nước | TikTok | 16/12/2026 19:00 ===\nSản phẩm: Bông tẩy trang Q.P 120 miếng\nHOOK 0–3 giây: ...\n=== KỊCH BẢN 2 | Mẹ bỉm tẩy trang 30 giây | Facebook Reels | 17/12/2026 11:30 ===\nSản phẩm: Q.P\n=== KỊCH BẢN 3 | KOC review bông | KOC | 17/12 21:00 ===\nBrief\n";
$ok(MediaTeam::saveScripts($scr, 1) === 3 && MediaTeam::saveScripts($scr, 1) === 0, 'media: scripts saved into content calendar once (no duplicates)');
$c1 = Records::query("SELECT channel, stage, publish_at, brand FROM ka_contents WHERE title = 'Mẹ bỉm tẩy trang 30 giây'")[0] ?? [];
$ok((int) Records::scalar('SELECT COUNT(*) FROM ka_contents') === $before + 3 && ($c1['channel'] ?? '') === 'Facebook' && ($c1['stage'] ?? '') === 'Chờ duyệt' && str_starts_with((string) ($c1['publish_at'] ?? ''), '2026-12-17 11:30') && ($c1['brand'] ?? '') === 'Q.P Cosmétique', 'media: script → channel, stage Chờ duyệt, publish time, brand');
$ok(str_contains((string) (Records::query("SELECT script FROM ka_contents WHERE title = 'KOC review bông'")[0]['script'] ?? ''), 'creator affiliate'), 'media: KOC script marked as creator brief');
$rm = Agents::autoRun('nghien-cuu');
$ok($rm['status'] === 'done' && Agents::nextDue() !== 'nghien-cuu', 'media: research auto run marks 6h period done');
$rk = Agents::autoRun('kich-ban');
$ok($rk['status'] === 'done' && str_contains((string) Agents::lastOutput('kich-ban')['output'], 'lịch đăng') && str_contains(Agents::upstream('kich-ban'), 'Nghiên cứu vấn đề khách quan tâm'), 'media: script agent runs, reads research result');
$asUser(['level' => 'staff', 'modules' => array_merge(Perm::BASE, ['marketing'])]);
$ok(Agents::can('kich-ban') && Agents::can('nghien-cuu') && Agents::run($rk['id']) !== null, 'media: marketing staff can use media agents + see auto runs');
$asUser($admin);
// 15. Tăng trưởng Q.P: việc CEO hằng ngày
Growth::board();
Records::pdo()->exec('DELETE FROM ka_growth_actions');
$txt = "CHẨN ĐOÁN: ...\nVIỆC|1|Đổi tiêu đề SEO bông tẩy trang 120 miếng|B1 sửa tiêu đề trên Shopee; B2 TikTok|Lượt xem +20% sau 7 ngày\n- VIỆC|2|Tạo combo 3 gói|Đặt giá combo|Giá trị đơn TB +15%\nKẾT THÚC";
$ok(Growth::parseActions($txt, 1) === 2 && Growth::parseActions($txt, 1) === 0, 'growth: parse VIỆC lines into today actions (no duplicates)');
$ok(!str_contains(Growth::stripActions($txt), 'VIỆC|') && str_contains(Growth::stripActions($txt), 'KẾT THÚC'), 'growth: action lines removed from display text');
$b = Growth::board();
$ok(count($b) === 2 && (int) $b[0]['priority'] === 1, 'growth: board lists today actions by priority');
$ok(Growth::setStatus((int) $b[0]['id'], 'Đã làm', 'Đã sửa xong', 'hoang') && (Growth::history()[0]['status'] ?? '') !== '', 'growth: mark action done with result note');
$k = Growth::kpi();
$ok($k['done'] === 1 && $k['total'] === 2, 'growth: completion rate counted');
$gp = Growth::prompt([]);
$ok(str_contains($gp, 'SỐ 1') && str_contains($gp, 'KHÔNG dựa vào book KOL') && str_contains($gp, 'Đã sửa xong') && str_contains($gp, 'VIỆC|ưu tiên'), 'growth: prompt has goal, no-KOL rule, past results, action format');
$ok(is_int(Growth::watch(true)), 'growth: 2-hour watch runs without AI key');
[$stt, $std] = Growth::stockTask(['ten' => 'P1', 'sku' => 'KA-AI-TEST', 'kenh' => 'TikTok Shop', 'san_pham_crm' => 'Bông tẩy trang thử AI', 'product_id' => null, 'ban_30_ngay' => 6, 'ban_moi_ngay' => 0.2, 'ton_crm' => 0, 'con_du_ngay' => 0, 'nen_nhap_them' => 10]);
$ok(str_contains($stt, 'Hết hàng trong kho: Bông tẩy trang thử AI · SKU KA-AI-TEST') && str_contains($std, 'Mã SKU: KA-AI-TEST') && str_contains($std, 'Tồn kho CRM') && str_contains($std, 'P1') && str_contains($std, 'nhập thêm 10'), 'growth: stockout task names product, SKU, warehouse stock, suggestion');
$wid = (int) Records::save('warehouses', ['name' => 'Kho Thủ Đức thử'])[0];
$pidT = (int) Records::scalar("SELECT id FROM ka_products WHERE sku = 'KA-AI-TEST'");
Records::pdo()->prepare('INSERT INTO ka_stock_moves (code, move_date, kind, product_id, warehouse_id, qty, created_by) VALUES (?, CURDATE(), ?, ?, ?, ?, ?)')->execute(['PT-TEST-1', 'Nhập', $pidT, $wid, 3, 'hoang']);
[, $std2] = Growth::stockTask(['ten' => 'P1', 'sku' => 'KA-AI-TEST', 'san_pham_crm' => 'Bông tẩy trang thử AI', 'product_id' => $pidT, 'ban_30_ngay' => 30, 'ban_moi_ngay' => 1, 'ton_crm' => 3, 'con_du_ngay' => 3, 'nen_nhap_them' => 40]);
$ok(str_contains($std2, 'Kho Thủ Đức thử: 3'), 'growth: stock task lists stock per warehouse');
$ok(Agents::can('tang-truong') && isset(Agents::AUTO['tang-truong']) && in_array('tang-truong', Agents::UPSTREAM['tong-hop'], true), 'growth agent in chain, feeds final conclusion');
// 16. Setup team Live
$pl = LiveTeam::plan();
$ends = array_map(static fn ($x) => [$x['tu'], $x['den']], $pl['ca']);
$okNo = count($ends) === 3 && $ends[0][1] <= $ends[1][0] && $ends[1][1] <= $ends[2][0] && $ends[2][1] <= 24 && $ends[0][0] >= 7;
$ok($okNo && array_sum(array_map(static fn ($x) => $x['den'] - $x['tu'], $pl['ca'])) === 12, 'team live: 3 non-overlapping 4-hour shifts');
$ok($pl['tong_chi'] <= 60000000 && $pl['nhan_su'][0]['luong'] === 18000000 && $pl['nhan_su'][2]['luong'] >= 5310000, 'team live: salary fund respected, lead 18tr, no one under minimum wage');
$ok(max(array_column($pl['ca'], 'tuong_tac')) === 2, 'team live: 2 interactors in hot hours');
$tx = LiveTeam::text($pl);
$ok(str_contains($tx, '23:00–02:00') && str_contains($tx, 'KPI') && str_contains($tx, 'Leader'), 'team live: report has sale night shift, roles, KPI');
$rid = Agents::start('team-live', 'Setup team Live', ['so_ca' => '3', 'gio_moi_ca' => '4', 'quy_luong' => '70.000.000', 'luong_lead' => '18000000']);
Agents::execute($rid);
$ok((Agents::run($rid)['status'] ?? '') === 'done' && LiveTeam::cfg()['quy_luong'] === 70000000, 'team live: runs as agent and saves edited settings');
LiveTeam::save(LiveTeam::DEFAULTS);
// Phí sàn thực (thay mức ước tính 20–37% trong prompt agent giá / tăng trưởng)
$fees = Metrics::platformFees();
$tt = $fees['tiktok'] ?? null;
$ok($tt === null || ($tt['phi_san_pct'] >= 0 && $tt['phi_san_pct'] <= 100 && abs($tt['khach_tra'] - $tt['tien_ve_vi'] - $tt['phi_san']) <= 1), 'real platform fee % = (khách trả − về ví) / khách trả');
$txt = Metrics::platformFeeText();
$ok($tt ? str_contains($txt, 'THỰC TẾ') && str_contains($txt, 'TikTok Shop') : str_contains($txt, '20–37%'), 'fee text uses real % when available: ' . $txt);
$ok(str_contains(Agents::pricePrompt([]), $txt), 'price agent prompt uses real platform fee');
// Công cụ tổng hợp nhanh (dùng lại các bản tổng hợp CRM) + máy chủ AI lỗi => vẫn trả lời bằng số liệu CRM
$qh = AiTools::data('tra_cuu_du_lieu', ['loai' => 'tasks', 'qua_han' => true]);
$ok(str_contains((string) $qh['link'], 'qua_han=1') && !array_filter($qh['dong'], static fn ($r) => ($r['Trạng thái'] ?? '') === 'Hoàn thành'), 'lookup overdue filter');
$dq = AiTools::data('du_lieu_can_sua', []);
$ok(array_key_exists('muc', $dq) && in_array('du_lieu_can_sua', array_column(AiTools::defs(), 'name'), true) && (!$dq['muc'] || str_contains($dq['muc'][0]['link'], 'thieu=')), 'tool du_lieu_can_sua (managers)');
$lp = AiTools::data('tre_han_theo_nguoi', []);
$ok(isset($lp['nguoi'], $lp['link']) && str_contains($lp['link'], 'tre-han-theo-nguoi') && in_array('tre_han_theo_nguoi', array_column(AiTools::defs(), 'name'), true), 'tool tre_han_theo_nguoi (managers)');
$mt = AiTools::data('viec_cua_toi', []);
$ok(isset($mt['viec'], $mt['link']) && str_contains($mt['link'], 'viec-cua-toi') && in_array('viec_cua_toi', array_column(AiTools::defs(), 'name'), true), 'tool viec_cua_toi lists my items');
$a = Ai::ask('TOOL:tong_hop_nhanh:{"cau_hoi":"tôi còn mấy ngày phép"}');
$ok(str_contains((string) $a['text'], 'Phép năm') && in_array('tong_hop_nhanh', $a['tools'], true), 'tool tong_hop_nhanh returns CRM summary');
$a = Ai::ask('tôi còn mấy ngày phép OVERLOAD');
$ok(str_contains((string) $a['text'], 'Phép năm') && str_contains((string) $a['text'], 'Máy chủ AI đang chậm'), 'AI server error falls back to CRM summary: ' . mb_substr((string) $a['text'], 0, 120));
$a = Ai::ask('viết thơ tặng khách OVERLOAD');
$ok(str_starts_with((string) $a['text'], 'Em chưa trả lời được'), 'AI server error without a matching summary still shows the error');
echo $fails ? "FAILS: $fails\n" : "KA AI OK\n";
exit($fails ? 1 : 0);

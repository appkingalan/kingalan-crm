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
echo $fails ? "FAILS: $fails\n" : "KA AI OK\n";
exit($fails ? 1 : 0);

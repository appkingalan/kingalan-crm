<?php
// Kết luận CEO có phần vận hành CRM (điểm nghẽn hôm nay, dòng tiền, ngân sách) dù không có khoá AI.
require __DIR__ . '/../app/bootstrap.php';
$fails = 0;
$ok = static function (bool $c, string $m) use (&$fails): void { echo ($c ? 'OK  ' : 'FAIL') . " $m\n"; $fails += $c ? 0 : 1; };
$pdo = Records::pdo();
$keep = Settings::get('chi_budget');
$pdo->exec("DELETE FROM ka_transactions WHERE note = 'OPT'");
Budget::setPlan(['Vận chuyển' => '1000']);
$pdo->prepare("INSERT INTO ka_transactions (code, tx_date, kind, category, amount, account, status, note) VALUES ('OPT1', ?, 'Chi', 'Vận chuyển', 5000, 'Tiền mặt', 'Đã ghi sổ', 'OPT')")->execute([date('Y-m-d')]);
$t = Agents::opsText();
$ok(str_starts_with($t, 'VẬN HÀNH TRONG CRM HÔM NAY'), 'header');
$ok(str_contains($t, 'Ngân sách chi "Vận chuyển"') && str_contains($t, 'Tồn quỹ'), 'budget + cash lines: ' . $t);
$ok(str_contains((string) file_get_contents(__DIR__ . '/../app/Agents.php'), '$ops = self::opsText();'), 'wired into final text');
$d = AiTools::data('tinh_hinh_van_hanh', []);
$ok(isset($d['viec_can_xu_ly'], $d['dong_tien_14_ngay']) && ($d['ngan_sach_chi'][0]['danh_muc'] ?? '') === 'Vận chuyển', 'KA AI tool tinh_hinh_van_hanh');
$ok(in_array('tinh_hinh_van_hanh', array_column(AiTools::defs(), 'name'), true), 'tool listed for AI');
$a = (string) AiOffline::answer('Hôm nay có gì cần xử lý?');
$ok(str_contains($a, 'Ngân sách Vận chuyển') && (str_contains($a, 'cần xử lý') || str_contains($a, 'không thấy việc')), 'offline answer: ' . $a);
$cd = AiTools::data('cong_no', []);
$ok(isset($cd['tong_phai_thu'], $cd['phai_thu_top'], $cd['phai_tra_ncc'], $cd['dong_tien_14_ngay']), 'KA AI tool cong_no');
$ok(in_array('cong_no', array_column(AiTools::defs(), 'name'), true), 'cong_no listed for AI');
$ca = (string) AiOffline::answer('khách nào đang nợ nhiều nhất?');
$ok(str_contains($ca, 'Tổng phải thu khách') && str_contains($ca, 'Dòng tiền 14 ngày'), 'offline debt answer: ' . mb_substr($ca, 0, 80));
$pdo->exec("DELETE FROM ka_transactions WHERE note = 'OPT'");
Settings::set('chi_budget', $keep);
echo $fails ? "OPSTEXT FAIL\n" : "OPSTEXT OK\n";
exit($fails ? 1 : 0);

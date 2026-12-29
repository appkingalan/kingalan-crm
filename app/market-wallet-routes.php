<?php
declare(strict_types=1);

/**
 * Tiền trên các sàn (khung đầu trang Tài chính): lưu số dư ví, xuất CSV đơn. Được public/index.php nạp sau khi đăng nhập.
 * @var string $page @var string $method @var array $shared
 */
if (in_array($page, ['tien-san-vi', 'tien-san-csv'], true)) {
    if (!Perm::can('tq-tai-chinh')) {
        deny($shared);
    }
    if ($page === 'tien-san-vi') {
        $shop = $method === 'POST' && csrf_valid() && CashBook::canSet() ? FlashSale::shop((string) ($_POST['shop'] ?? '-')) : null;
        $raw = trim((string) ($_POST['so_du'] ?? ''));
        if (!$shop || $shop['platform'] !== 'tiktok' || !preg_match('/\d/', $raw)) {
            flash('tsan', 'err|Chưa lưu được số dư. Kiểm tra lại số tiền rồi thử lại.');
        } else {
            $amount = (float) Records::parse(['type' => 'money'], $raw);
            MarketWallet::setAnchor($shop, $amount);
            flash('tsan', 'ok|Đã lưu số dư ví ' . $shop['name'] . ': ' . vnd($amount) . '. Từ giờ CRM tự cộng trừ tiếp.');
        }
        redirect(url('tai-chinh', ['san' => 'tiktok', 'xem' => 'vi'] + ($shop ? ['shop' => $shop['id']] : [])) . '#tien-san');
    }
    $ts = MarketWallet::page($_GET, true);
    if (!$ts['shop'] || $ts['error'] || $ts['tab'] === 'vi') {
        redirect(url('tai-chinh') . '#tien-san');
    }
    $se = $ts['tab'] === 'se';
    Records::log('Xuất CSV', 'vi_san', 0, ($se ? 'Đơn sẽ quyết toán ' : 'Đơn đã quyết toán ') . $ts['shop']['name']);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . ($se ? 'se-quyet-toan-' : 'da-quyet-toan-') . $ts['san'] . '-' . ($se ? date('Y-m-d') : $ts['from'] . '-' . $ts['to']) . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Mã đơn', 'Loại', 'Sản phẩm', 'Ngày đặt', $se ? 'Tình trạng' : 'Ngày quyết toán', 'Doanh thu', 'Phí sàn, thuế', 'Affiliate', 'Vận chuyển', 'Điều chỉnh', $se ? 'Sẽ nhận' : 'Đã nhận']);
    for ($p = 1; $p <= ($ts['list']['pages'] ?? 1); $p++) {
        $l = $p === 1 ? $ts['list'] : MarketWallet::lines($ts['shop'], $ts['f'], $p, 2000);
        foreach ($l['rows'] as $r) {
            $name = implode('; ', array_map(static fn ($i) => ($i['name'] ?? '') . ' x' . (int) ($i['qty'] ?? 1), $r['items']));
            $name = preg_match('/^[=+\-@]/', $name) ? "'" . $name : $name;
            fputcsv($out, ['="' . ($r['order_id'] ?: $r['line_id']) . '"', $r['type'] === 'ORDER' ? 'Đơn hàng' : 'Điều chỉnh', $name, $r['order_time'] ? date('d/m/Y', (int) $r['order_time']) : '',
                $se ? (MarketWallet::REASONS[$r['reason']] ?? MarketWallet::REASONS['khac'])[0] : date('d/m/Y', (int) $r['stime']), ...array_map(static fn ($v) => (int) round((float) $v), [$r['revenue'], $r['fee'] - $r['affiliate'], $r['affiliate'], $r['shipping'], $r['adjustment'], $r['settlement']])]);
        }
    }
    exit;
}

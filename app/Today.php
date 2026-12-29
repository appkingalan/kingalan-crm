<?php
declare(strict_types=1);

/**
 * "Việc cần xử lý hôm nay" trên Tổng quan (quản lý / quản trị): gom các điểm nghẽn của cả công ty thành 1 danh sách
 * có số lượng + link tới đúng chỗ xử lý. Chỉ hiện mục có việc; mỗi mục lỗi riêng thì bỏ qua.
 */
final class Today
{
    /** @return list<array{key:string,icon:string,tone:string,label:string,detail:string,link:string,n:int}> */
    public static function items(?int $now = null): array
    {
        $now ??= time();
        $out = [];
        $add = static function (string $key, callable $fn) use (&$out): void {
            try {
                if ($it = $fn()) {
                    $out[] = $it + ['key' => $key];
                }
            } catch (Throwable) {
            }
        };
        $add('duyet', static function () use ($now): ?array {
            $r = Records::query("SELECT COUNT(*) n, MIN(created_at) o, COALESCE(SUM(amount),0) s FROM ka_approvals WHERE status = 'Chờ duyệt'")[0] ?? null;
            if (!$r || !(int) $r['n']) {
                return null;
            }
            $days = (int) floor(($now - strtotime((string) $r['o'])) / 86400);
            return ['icon' => 'shield', 'tone' => $days >= 1 ? 'red' : 'gold', 'n' => (int) $r['n'], 'label' => num((int) $r['n']) . ' đề xuất chờ duyệt',
                'detail' => ((float) $r['s'] > 0 ? 'Tổng ' . money_short((float) $r['s']) . ' · ' : '') . ($days >= 1 ? 'cũ nhất chờ ' . $days . ' ngày' : 'mới gửi hôm nay'), 'link' => url('phe-duyet')];
        });
        $add('khach-nhan', static function (): ?array {
            if (!Perm::grantsPage('tin-nhan-kh')) {
                return null;
            }
            $n = (int) Records::scalar('SELECT COUNT(*) FROM cs_convs WHERE last_from_buyer = 1 AND can_reply = 1 AND last_time > ?', [time() - 3 * 86400]);
            return $n ? ['icon' => 'chat', 'tone' => 'red', 'n' => $n, 'label' => num($n) . ' khách nhắn chưa được trả lời', 'detail' => 'Trong 3 ngày gần đây, mọi kênh', 'link' => url('tin-nhan-kh', ['loc' => 'unreplied'])] : null;
        });
        $add('cskh', static function () use ($now): ?array {
            $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_cskh_cases WHERE status NOT IN ('Đã giải quyết', 'Đóng') AND due_date IS NOT NULL AND due_date < ?", [date('Y-m-d', $now)]);
            return $n ? ['icon' => 'headset', 'tone' => 'red', 'n' => $n, 'label' => num($n) . ' phiếu CSKH quá hạn', 'detail' => 'Khiếu nại / đổi trả để lâu dễ thành đánh giá xấu · mở danh sách để nhắc người phụ trách', 'link' => url('ql', ['e' => 'cskh_cases', 'qua_han' => 1])] : null;
        });
        $add('cskh-chua-nhan', static function () use ($now): ?array {
            // Khiếu nại / đánh giá xấu / đổi trả vẫn "Mới" sau 24 giờ: chưa ai bắt tay xử lý
            $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_cskh_cases WHERE status = 'Mới' AND kind IN ('Khiếu nại', 'Đánh giá xấu', 'Đổi trả / hoàn tiền') AND created_at < ?", [date('Y-m-d H:i:s', $now - 86400)]);
            return $n ? ['icon' => 'headset', 'tone' => 'red', 'n' => $n, 'label' => num($n) . ' khiếu nại / đổi trả / đánh giá xấu chưa ai nhận quá 24 giờ',
                'detail' => 'Vẫn ở trạng thái Mới · giao người xử lý và chuyển "Đang xử lý" để khách không chờ', 'link' => url('ql', ['e' => 'cskh_cases', 'status' => 'Mới'])] : null;
        });
        $add('viec', static function () use ($now): ?array {
            $r = Records::query("SELECT COUNT(*) n, COUNT(DISTINCT assignee) p FROM ka_tasks WHERE status NOT IN ('Hoàn thành', 'Tạm dừng') AND deadline < ?", [date('Y-m-d 00:00:00', $now)])[0] ?? null;
            return $r && (int) $r['n'] ? ['icon' => 'tasks', 'tone' => 'gold', 'n' => (int) $r['n'], 'label' => num((int) $r['n']) . ' việc quá hạn', 'detail' => 'Của ' . num((int) $r['p']) . ' người · bấm "Nhắc tất cả" trong danh sách', 'link' => url('ql', ['e' => 'tasks', 'qua_han' => 1])] : null;
        });
        $add('viec-cho-duyet', static function () use ($now): ?array {
            $r = Records::query("SELECT COUNT(*) n, COUNT(DISTINCT created_by) p, MIN(updated_at) o FROM ka_tasks WHERE status = 'Chờ duyệt' AND updated_at < ?", [date('Y-m-d H:i:s', $now - 86400)])[0] ?? null;
            if (!$r || !(int) $r['n']) {
                return null;
            }
            $days = (int) floor(($now - strtotime((string) $r['o'])) / 86400);
            return ['icon' => 'tasks', 'tone' => $days >= 3 ? 'red' : 'gold', 'n' => (int) $r['n'], 'label' => num((int) $r['n']) . ' việc làm xong đang chờ duyệt quá 1 ngày',
                'detail' => 'Người giao (' . num((int) $r['p']) . ' người) cần kiểm tra, chuyển Hoàn thành hoặc trả lại · lâu nhất ' . $days . ' ngày', 'link' => url('ql', ['e' => 'tasks', 'status' => 'Chờ duyệt'])];
        });
        $add('mua-lai', static function () use ($now): ?array {
            $l = CustomerView::dueList(null, 500, $now);
            $late = count(array_filter($l, static fn ($c) => $c['rhythm']['state'] === 'late'));
            return $l ? ['icon' => 'users', 'tone' => $late ? 'red' : 'gold', 'n' => count($l), 'label' => num(count($l)) . ' khách / đại lý đến hạn mua lại', 'detail' => $late ? num($late) . ' khách đã trễ xa chu kỳ mua' : 'Gọi trước khi khách mua chỗ khác', 'link' => url('kinh-doanh') . '#khach-mua-lai'] : null;
        });
        $add('hen-lien-he', static function () use ($now): ?array {
            // Khách đã tới / quá ngày "Hẹn liên hệ lại" (cả công ty), để quản lý thấy ai đang để khách chờ
            $r = Records::query("SELECT COUNT(*) n, COUNT(DISTINCT owner) p, SUM(next_contact < ?) late FROM ka_customers WHERE next_contact IS NOT NULL AND next_contact <= ? AND (status IS NULL OR status <> 'Ngừng')", [date('Y-m-d', $now), date('Y-m-d', $now)])[0] ?? [];
            $n = (int) ($r['n'] ?? 0);
            return $n ? ['icon' => 'phone', 'tone' => (int) $r['late'] ? 'red' : 'gold', 'n' => $n, 'label' => num($n) . ' khách đến hẹn liên hệ lại',
                'detail' => ((int) $r['late'] ? num((int) $r['late']) . ' khách đã quá hẹn · ' : '') . 'của ' . num((int) $r['p']) . ' nhân viên phụ trách', 'link' => url('ql', ['e' => 'customers', 'hen' => 1])] : null;
        });
        $add('co-hoi', static function (): ?array {
            $d = Deals::attention(null, 200);
            return $d ? ['icon' => 'target', 'tone' => 'gold', 'n' => count($d), 'label' => num(count($d)) . ' cơ hội bán hàng cần chăm', 'detail' => 'Tổng ' . money_short(array_sum(array_column($d, 'value'))) . ' đang treo', 'link' => url('kinh-doanh') . '#co-hoi-cham'] : null;
        });
        $add('nhap-hang', static function (): ?array {
            $r = Live::reorder();
            return $r ? ['icon' => 'package', 'tone' => 'red', 'n' => count($r), 'label' => num(count($r)) . ' SKU sắp hết hàng', 'detail' => 'Tồn ≤ mức tối thiểu, có sẵn đề xuất nhập', 'link' => url('kho')] : null;
        });
        $add('don-treo', static function () use ($now): ?array {
            $r = OrderFlow::stuck(null, $now);
            return $r ? ['icon' => 'cart', 'tone' => 'red', 'n' => count($r), 'label' => num(count($r)) . ' đơn hàng bị treo', 'detail' => 'Tổng ' . money_short(array_sum(array_column($r, 'total'))) . ' · ' . $r[0]['code'] . ' ' . $r[0]['status'] . ' ' . $r[0]['days'] . ' ngày', 'link' => url('kinh-doanh') . '#don-treo'] : null;
        });
        $add('giao-hen', static function () use ($now): ?array {
            $r = array_filter(Deliveries::upcoming(Perm::isManager() ? null : (string) Perm::me()['username'], 0, $now), static fn ($d) => $d['days'] <= 0);
            $late = count(array_filter($r, static fn ($d) => $d['days'] < 0));
            return $r ? ['icon' => 'send', 'tone' => $late ? 'red' : 'gold', 'n' => count($r), 'label' => num(count($r)) . ' đơn hẹn giao hôm nay' . ($late ? ' (' . num($late) . ' trễ hẹn)' : ''), 'detail' => implode(', ', array_map(static fn ($d) => $d['code'] . ' ' . $d['customer'], array_slice(array_values($r), 0, 3))), 'link' => url('kinh-doanh') . '#lich-giao'] : null;
        });
        $add('ho-tro', static function () use ($now): ?array {
            $r = TicketSla::late($now);
            $na = count(array_filter($r, static fn ($t) => $t['assignee'] === ''));
            return $r ? ['icon' => 'headset', 'tone' => 'red', 'n' => count($r), 'label' => num(count($r)) . ' yêu cầu hỗ trợ quá hạn xử lý', 'detail' => ($na ? num($na) . ' chưa giao người · ' : '') . mb_strimwidth($r[0]['title'], 0, 50, '…'), 'link' => url('ql', ['e' => 'tickets'])] : null;
        });
        $add('bao-cao', static function () use ($now): ?array {
            // Vướng mắc / đề xuất nhân sự gửi lên mà chưa ai xử lý > 1 ngày, hoặc đã quá "cần xử lý trước ngày"
            $r = Records::query("SELECT COUNT(*) n, SUM(due_date IS NOT NULL AND due_date < ?) late FROM ka_work_reports
                WHERE status IN ('Mới', 'Đã xem', 'Đang xử lý') AND (kind IN ('Vướng mắc cần hỗ trợ', 'Đề xuất') OR due_date IS NOT NULL)
                AND (created_at < ? OR (due_date IS NOT NULL AND due_date < ?))", [date('Y-m-d', $now), date('Y-m-d H:i:s', $now - 86400), date('Y-m-d', $now)])[0] ?? [];
            $n = (int) ($r['n'] ?? 0);
            if (!$n) {
                return null;
            }
            $late = (int) ($r['late'] ?? 0);
            return ['icon' => 'file', 'tone' => $late ? 'red' : 'gold', 'n' => $n, 'label' => num($n) . ' vướng mắc / đề xuất nhân sự gửi chưa được xử lý',
                'detail' => ($late ? num($late) . ' đã quá hạn cần xử lý · ' : '') . 'phản hồi rồi chuyển "Đã xử lý"', 'link' => url('ql', ['e' => 'work_reports'])];
        });
        $add('noi-dung', static function () use ($now): ?array {
            if (!Perm::grants('contents')) {
                return null;
            }
            // Nội dung quá giờ lịch đăng 2 tiếng mà chưa "Đã đăng" + bài chờ duyệt sắp tới giờ đăng (≤ 24h)
            $r = Records::query("SELECT SUM(publish_at < ?) late, SUM(stage = 'Chờ duyệt' AND publish_at >= ? AND publish_at < ?) soon FROM ka_contents
                WHERE stage <> 'Đã đăng' AND publish_at IS NOT NULL AND publish_at < ?", [date('Y-m-d H:i:s', $now - 7200), date('Y-m-d H:i:s', $now - 7200), date('Y-m-d H:i:s', $now + 86400), date('Y-m-d H:i:s', $now + 86400)])[0] ?? [];
            $late = (int) ($r['late'] ?? 0);
            $soon = (int) ($r['soon'] ?? 0);
            if (!$late && !$soon) {
                return null;
            }
            $parts = [];
            if ($late) {
                $parts[] = num($late) . ' nội dung trễ lịch đăng';
            }
            if ($soon) {
                $parts[] = num($soon) . ' bài chờ duyệt sắp tới giờ đăng';
            }
            return ['icon' => 'video', 'tone' => $late ? 'red' : 'gold', 'n' => $late + $soon, 'label' => implode(' · ', $parts),
                'detail' => $late ? 'Đăng ngay hoặc dời lịch; đăng rồi thì chuyển "Đã đăng" + dán link' : 'Duyệt trước giờ đăng để kịp lịch', 'link' => url('ql', ['e' => 'contents'])];
        });
        $add('du-an', static function () use ($now): ?array {
            // Dự án quá hạn chưa xong + dự án còn ≤ 3 ngày mà tiến độ dưới 80%
            $d = date('Y-m-d', $now);
            $r = Records::query("SELECT SUM(deadline < ?) late, SUM(deadline >= ? AND deadline <= ? AND COALESCE(progress,0) < 80) soon, MIN(CASE WHEN deadline < ? THEN name END) first FROM ka_projects
                WHERE status NOT IN ('Hoàn thành', 'Tạm dừng') AND deadline IS NOT NULL AND deadline <= ?", [$d, $d, date('Y-m-d', $now + 3 * 86400), $d, date('Y-m-d', $now + 3 * 86400)])[0] ?? [];
            $late = (int) ($r['late'] ?? 0);
            $soon = (int) ($r['soon'] ?? 0);
            if (!$late && !$soon) {
                return null;
            }
            $parts = [];
            if ($late) {
                $parts[] = num($late) . ' dự án quá hạn chưa xong';
            }
            if ($soon) {
                $parts[] = num($soon) . ' dự án sắp tới hạn, tiến độ dưới 80%';
            }
            return ['icon' => 'layers', 'tone' => $late ? 'red' : 'gold', 'n' => $late + $soon, 'label' => implode(' · ', $parts),
                'detail' => ($late && !empty($r['first']) ? 'VD: ' . $r['first'] . ' · ' : '') . 'Họp người phụ trách: gia hạn, cập nhật tiến độ hoặc đóng dự án', 'link' => url('du-an')];
        });
        $add('thiet-ke', static function () use ($now): ?array {
            if (!Perm::grants('design_requests')) {
                return null;
            }
            // Yêu cầu thiết kế quá hạn giao + chờ duyệt quá 1 ngày
            $r = Records::query("SELECT SUM(deadline IS NOT NULL AND deadline < ?) late, SUM(status = 'Chờ duyệt' AND updated_at < ?) wait FROM ka_design_requests
                WHERE status NOT IN ('Hoàn thành', 'Huỷ')", [date('Y-m-d', $now), date('Y-m-d H:i:s', $now - 86400)])[0] ?? [];
            $late = (int) ($r['late'] ?? 0);
            $wait = (int) ($r['wait'] ?? 0);
            if (!$late && !$wait) {
                return null;
            }
            $parts = [];
            if ($late) {
                $parts[] = num($late) . ' yêu cầu thiết kế quá hạn giao';
            }
            if ($wait) {
                $parts[] = num($wait) . ' thiết kế chờ duyệt quá 1 ngày';
            }
            return ['icon' => 'star', 'tone' => $late ? 'red' : 'gold', 'n' => $late + $wait, 'label' => implode(' · ', $parts),
                'detail' => $wait ? 'Duyệt hoặc chuyển "Cần chỉnh sửa" để designer làm tiếp' : 'Hỏi người thiết kế, dời hạn nếu cần', 'link' => url('ql', ['e' => 'design_requests'])];
        });
        $add('chien-dich', static function () use ($now): ?array {
            if (!Perm::grants('campaigns')) {
                return null;
            }
            // Chiến dịch "Đang chạy" đã qua ngày kết thúc, hoặc đã chi vượt ngân sách
            $r = Records::query("SELECT SUM(end_date IS NOT NULL AND end_date < ?) ended, SUM(budget > 0 AND spend > budget) over_b FROM ka_campaigns WHERE status = 'Đang chạy'", [date('Y-m-d', $now)])[0] ?? [];
            $ended = (int) ($r['ended'] ?? 0);
            $over = (int) ($r['over_b'] ?? 0);
            if (!$ended && !$over) {
                return null;
            }
            $parts = [];
            if ($over) {
                $parts[] = num($over) . ' chiến dịch chi vượt ngân sách';
            }
            if ($ended) {
                $parts[] = num($ended) . ' chiến dịch hết hạn vẫn "Đang chạy"';
            }
            return ['icon' => 'megaphone', 'tone' => $over ? 'red' : 'gold', 'n' => $ended + $over, 'label' => implode(' · ', $parts),
                'detail' => 'Tắt quảng cáo hoặc tăng ngân sách có duyệt; xong thì chuyển "Hoàn thành" + nhập doanh thu mang về', 'link' => $over ? url('marketing') . '#cd-xem-lai' : url('ql', ['e' => 'campaigns', 'qua_han' => '1'])];
        });
        $add('muc-tieu', static function () use ($now): ?array {
            if (!Perm::grants('goals')) {
                return null;
            }
            // Mục tiêu chiến lược quá hạn chưa đạt + còn ≤ 14 ngày mà mới đạt dưới 70% chỉ tiêu
            $d = date('Y-m-d', $now);
            $r = Records::query("SELECT SUM(deadline < ?) late, SUM(deadline >= ? AND COALESCE(current,0) < 0.7 * target) soon FROM ka_goals
                WHERE status NOT IN ('Hoàn thành', 'Tạm dừng') AND deadline IS NOT NULL AND deadline <= ? AND (target IS NULL OR target = 0 OR COALESCE(current,0) < target)", [$d, $d, date('Y-m-d', $now + 14 * 86400)])[0] ?? [];
            $late = (int) ($r['late'] ?? 0);
            $soon = (int) ($r['soon'] ?? 0);
            if (!$late && !$soon) {
                return null;
            }
            $parts = [];
            if ($late) {
                $parts[] = num($late) . ' mục tiêu chiến lược quá hạn chưa đạt';
            }
            if ($soon) {
                $parts[] = num($soon) . ' mục tiêu còn ≤ 14 ngày, đạt dưới 70%';
            }
            return ['icon' => 'target', 'tone' => $late ? 'red' : 'gold', 'n' => $late + $soon, 'label' => implode(' · ', $parts),
                'detail' => 'Cập nhật "Hiện đạt", đổi kế hoạch hành động hoặc dời hạn / chốt kết quả', 'link' => url('ql', ['e' => 'goals'])];
        });
        $add('kol', static function () use ($now): ?array {
            if (!Perm::grants('kol_bookings')) {
                return null;
            }
            // Buổi KOL đã lên sóng > 1 ngày chưa nhập kết quả + sắp lên sóng ≤ 48h mà chưa xác nhận + hoa hồng KOL còn nợ
            $r = Records::query("SELECT SUM(b.status IN ('Lên kế hoạch', 'Đã xác nhận') AND b.air_at < ?) nores,
                    SUM(b.status = 'Lên kế hoạch' AND b.air_at >= ? AND b.air_at < ?) unconf,
                    SUM(CASE WHEN b.status = 'Hoàn thành' THEN GREATEST(0, ROUND(COALESCE(b.revenue,0) * COALESCE(k.commission,0) / 100) - COALESCE(b.commission_paid,0)) ELSE 0 END) owed
                FROM ka_kol_bookings b LEFT JOIN ka_kols k ON k.id = b.kol_id WHERE b.status <> 'Đã huỷ'",
                [date('Y-m-d H:i:s', $now - 86400), date('Y-m-d H:i:s', $now), date('Y-m-d H:i:s', $now + 2 * 86400)])[0] ?? [];
            $nores = (int) ($r['nores'] ?? 0);
            $unconf = (int) ($r['unconf'] ?? 0);
            $owed = (float) ($r['owed'] ?? 0);
            if (!$nores && !$unconf && $owed < 1) {
                return null;
            }
            $parts = [];
            if ($unconf) {
                $parts[] = num($unconf) . ' buổi KOL sắp lên sóng chưa xác nhận';
            }
            if ($nores) {
                $parts[] = num($nores) . ' buổi KOL chưa nhập kết quả';
            }
            if ($owed >= 1) {
                $parts[] = 'hoa hồng KOL còn nợ ' . money_short($owed);
            }
            return ['icon' => 'video', 'tone' => $unconf ? 'red' : 'gold', 'n' => $nores + $unconf + ($owed >= 1 ? 1 : 0), 'label' => implode(' · ', $parts),
                'detail' => 'Chốt lịch với KOL, nhập số đơn + doanh thu sau buổi live, ghi "Hoa hồng đã trả" khi chuyển tiền', 'link' => url('ql', ['e' => 'kol_bookings'])];
        });
        $add('tai-lieu', static function () use ($now): ?array {
            if (!Perm::isManager()) {
                return null;
            }
            // Tài liệu "Chờ duyệt" (AI soạn / nhân viên nhập) => KA AI vẫn đọc nhưng báo chưa duyệt; cũ hơn 1 ngày thì nhắc duyệt
            $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_docs WHERE review = 'Chờ duyệt' AND (access IS NULL OR access <> 'Riêng tôi') AND created_at < ?", [date('Y-m-d H:i:s', $now - 86400)]);
            if (!$n) {
                return null;
            }
            return ['icon' => 'book', 'tone' => 'gold', 'n' => $n, 'label' => num($n) . ' tài liệu tri thức chờ duyệt quá 1 ngày',
                'detail' => 'KA AI đang trả lời theo tài liệu chưa duyệt · đọc lại, sửa rồi chuyển "Đã duyệt"', 'link' => url('ql', ['e' => 'docs', 'review' => 'Chờ duyệt'])];
        });
        $add('het-han', static function () use ($now): ?array {
            $r = array_filter(Expiry::lots(30, $now), static fn ($l) => $l['days'] <= 30);
            $x = count(array_filter($r, static fn ($l) => $l['days'] < 0));
            return $r ? ['icon' => 'package', 'tone' => 'red', 'n' => count($r), 'label' => num(count($r)) . ' lô hàng hết hạn / còn ≤ 30 ngày', 'detail' => ($x ? num($x) . ' lô đã hết hạn · ' : '') . implode(', ', array_slice(array_unique(array_column($r, 'sku')), 0, 3)), 'link' => url('kho') . '#sap-het-han'] : null;
        });
        $add('mua-tre', static function () use ($now): ?array {
            $r = Records::query("SELECT COUNT(*) n, MIN(expected_date) d FROM ka_purchase_orders WHERE status = 'Đã đặt' AND expected_date < ?", [date('Y-m-d', $now)])[0] ?? null;
            $n = (int) ($r['n'] ?? 0);
            return $n ? ['icon' => 'download', 'tone' => 'red', 'n' => $n, 'label' => num($n) . ' đơn mua NCC trễ hẹn giao', 'detail' => 'Trễ nhất từ ' . date('d/m', strtotime((string) $r['d'])) . ' · gọi nhà cung cấp hoặc cập nhật "Đã nhận"', 'link' => url('kho') . '#hang-dang-ve'] : null;
        });
        $add('thu-viec', static function () use ($now): ?array {
            if (!Perm::grants('employees')) {
                return null;
            }
            $r = StaffDates::probation(3, $now);
            return $r ? ['icon' => 'idcard', 'tone' => 'gold', 'n' => count($r), 'label' => num(count($r)) . ' nhân sự sắp / đã hết thử việc', 'detail' => implode(', ', array_slice(array_column($r, 'name'), 0, 3)) . ' · đánh giá, chuyển chính thức', 'link' => url('nhan-su') . '#moc-nhan-su'] : null;
        });
        $add('phong-van', static function () use ($now): ?array {
            if (!Perm::grants('candidates')) {
                return null;
            }
            $d0 = date('Y-m-d 00:00:00', $now);
            $r = Records::query("SELECT SUM(interview_at >= ? AND interview_at < ? AND stage IN ('Mới', 'Đã liên hệ', 'Hẹn phỏng vấn')) hom_nay,
                    SUM(interview_at < ? AND stage = 'Hẹn phỏng vấn') qua, MIN(CASE WHEN interview_at >= ? AND interview_at < ? AND stage IN ('Mới', 'Đã liên hệ', 'Hẹn phỏng vấn') THEN interview_at END) gio
                FROM ka_candidates WHERE interview_at IS NOT NULL", [$d0, date('Y-m-d 00:00:00', $now + 86400), $d0, $d0, date('Y-m-d 00:00:00', $now + 86400)])[0] ?? [];
            $today = (int) ($r['hom_nay'] ?? 0);
            $late = (int) ($r['qua'] ?? 0);
            if (!$today && !$late) {
                return null;
            }
            $parts = [];
            if ($today) {
                $parts[] = num($today) . ' buổi phỏng vấn hôm nay (sớm nhất ' . date('H:i', strtotime((string) $r['gio'])) . ')';
            }
            if ($late) {
                $parts[] = num($late) . ' ứng viên đã qua ngày phỏng vấn chưa ghi kết quả';
            }
            return ['icon' => 'user-plus', 'tone' => $late ? 'red' : 'gold', 'n' => $today + $late, 'label' => implode(' · ', $parts),
                'detail' => $late ? 'Mở ứng viên, chọn Đạt / Loại để CRM cập nhật tin tuyển dụng' : 'Xem CV trước buổi, ghi đánh giá ngay sau buổi',
                'link' => url('ql', ['e' => 'candidates', 'stage' => 'Hẹn phỏng vấn'])];
        });
        $add('tuyen-dung', static function () use ($now): ?array {
            if (!Perm::grants('recruitments')) {
                return null;
            }
            $late = (int) Records::scalar("SELECT COUNT(*) FROM ka_recruitments WHERE status IN ('Đang nhận hồ sơ', 'Phỏng vấn') AND deadline IS NOT NULL AND deadline < ? AND COALESCE(hired, 0) < COALESCE(quantity, 1)", [date('Y-m-d', $now)]);
            $fresh = (int) Records::scalar("SELECT COUNT(*) FROM ka_candidates WHERE stage = 'Mới' AND created_at < ?", [date('Y-m-d H:i:s', $now - 3 * 86400)]);
            if (!$late && !$fresh) {
                return null;
            }
            $parts = [];
            if ($late) {
                $parts[] = num($late) . ' vị trí tuyển dụng quá hạn chưa đủ người';
            }
            if ($fresh) {
                $parts[] = num($fresh) . ' ứng viên mới hơn 3 ngày chưa liên hệ';
            }
            return ['icon' => 'user-plus', 'tone' => $late ? 'red' : 'gold', 'n' => $late + $fresh, 'label' => implode(' · ', $parts),
                'detail' => $late ? 'Gia hạn tuyển, đổi kênh đăng tin hoặc tạm dừng vị trí' : 'Gọi cho ứng viên rồi chuyển "Đã liên hệ" / "Hẹn phỏng vấn"',
                'link' => $late ? url('ql', ['e' => 'recruitments']) : url('ql', ['e' => 'candidates', 'stage' => 'Mới'])];
        });
        $add('hop-dong', static function () use ($now): ?array {
            if (!Perm::grants('employees')) {
                return null;
            }
            $r = StaffDates::contracts(14, $now);
            return $r ? ['icon' => 'file', 'tone' => min(array_column($r, 'in')) <= 7 ? 'red' : 'gold', 'n' => count($r), 'label' => num(count($r)) . ' hợp đồng lao động sắp / đã hết hạn', 'detail' => implode(', ', array_slice(array_column($r, 'name'), 0, 3)) . ' · gia hạn hoặc ký mới', 'link' => url('ql', ['e' => 'employees', 'hd' => 1])] : null;
        });
        $add('km-het', static function () use ($now): ?array {
            $r = Records::query("SELECT COUNT(*) n, MIN(end_date) d, MIN(name) nm FROM ka_promotions WHERE status = 'Đang chạy' AND end_date BETWEEN ? AND ?", [date('Y-m-d', $now), date('Y-m-d', $now + 2 * 86400)])[0] ?? null;
            return $r && (int) $r['n'] ? ['icon' => 'star', 'tone' => 'gold', 'n' => (int) $r['n'], 'label' => num((int) $r['n']) . ' khuyến mãi sắp hết hạn',
                'detail' => $r['nm'] . ' · hết ' . date('d/m', strtotime((string) $r['d'])) . ': gia hạn hoặc báo khách chốt đơn', 'link' => url('kinh-doanh') . '#khuyen-mai'] : null;
        });
        $add('ban-giao', static function (): ?array {
            $p = Handover::pending();
            if (!$p) {
                return null;
            }
            $n = array_sum(array_map(static fn ($x) => array_sum($x['counts']), $p));
            return ['icon' => 'users', 'tone' => 'red', 'n' => count($p), 'label' => num(count($p)) . ' người đã nghỉ còn giữ ' . num($n) . ' việc / khách / đơn',
                'detail' => implode(', ', array_slice(array_column($p, 'name'), 0, 3)) . ' · cần bàn giao cho người khác', 'link' => url('nhan-su') . '#ban-giao'];
        });
        $add('cham-cong', static function () use ($now): ?array {
            if (!Attendance::workday(date('Y-m-d', $now)) || !(int) Records::scalar('SELECT COUNT(*) FROM ka_attendance WHERE att_date >= ?', [date('Y-m-d', $now - 7 * 86400)])) {
                return null; // công ty chưa dùng chấm công thì không báo
            }
            $a = Attendance::absentToday($now);
            return $a ? ['icon' => 'clock', 'tone' => 'gold', 'n' => count($a), 'label' => num(count($a)) . ' người chưa vào ca hôm nay',
                'detail' => implode(', ', array_slice(array_column($a, 'name'), 0, 4)) . (count($a) > 4 ? '…' : '') . ' · không tính người nghỉ phép', 'link' => url('cham-cong')] : null;
        });
        $add('tai-san', static function (): ?array {
            if (!Perm::grants('assets')) {
                return null;
            }
            $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_assets a JOIN ka_employees e ON e.id = a.employee_id WHERE e.status = 'Nghỉ việc' AND a.status IN ('Đang dùng', 'Đang sửa')");
            return $n ? ['icon' => 'package', 'tone' => 'red', 'n' => $n, 'label' => num($n) . ' tài sản chưa thu hồi từ người đã nghỉ việc', 'detail' => 'Thu hồi rồi chuyển tài sản về "Trong kho"', 'link' => url('nhan-su') . '#tai-san'] : null;
        });
        $add('nghi-phep', static function () use ($now): ?array {
            $d = date('Y-m-d', $now);
            $r = Leave::between($d, $d, true);
            return $r ? ['icon' => 'users', 'tone' => 'gold', 'n' => count($r), 'label' => num(count($r)) . ' người nghỉ phép hôm nay', 'detail' => implode(', ', array_slice(array_column($r, 'name'), 0, 4)) . (count($r) > 4 ? '…' : '') . ' · chia lại việc gấp nếu cần', 'link' => url('nhan-su') . '#nghi-phep'] : null;
        });
        $add('ngan-sach', static function () use ($now): ?array {
            if (!Perm::grants('tq-tai-chinh')) {
                return null;
            }
            $r = array_values(array_filter(Budget::status($now)['rows'], static fn ($b) => $b['state'] === 'over'));
            return $r ? ['icon' => 'wallet', 'tone' => 'red', 'n' => count($r), 'label' => num(count($r)) . ' khoản mục vượt ngân sách chi tháng', 'detail' => implode(', ', array_map(static fn ($b) => $b['cat'] . ' ' . num((float) $b['pct'], 0) . '%', array_slice($r, 0, 3))), 'link' => url('tai-chinh') . '#ngan-sach'] : null;
        });
        $add('tra-ncc', static function () use ($now): ?array {
            if (!Perm::grants('tq-tai-chinh')) {
                return null;
            }
            $r = array_filter(Payables::bySupplier($now), static fn ($s) => $s['overdue'] > 0);
            $s = array_sum(array_column($r, 'overdue'));
            return $r ? ['icon' => 'wallet', 'tone' => 'red', 'n' => count($r), 'label' => 'Nợ NCC quá hạn: ' . money_short($s), 'detail' => implode(', ', array_slice(array_column($r, 'name'), 0, 3)) . (count($r) > 3 ? '…' : '') . ' · trả hoặc hẹn lại lịch', 'link' => url('tai-chinh') . '#phai-tra'] : null;
        });
        $add('hoa-don', static function (): ?array {
            if (!Perm::grants('tq-tai-chinh')) {
                return null;
            }
            $r = array_filter(Invoices::pending(200), static fn ($i) => $i['days'] >= 2);
            $old = max(array_column($r, 'days') ?: [0]);
            return $r ? ['icon' => 'file', 'tone' => $old > 7 ? 'red' : 'gold', 'n' => count($r), 'label' => num(count($r)) . ' đơn chờ xuất hoá đơn VAT quá 2 ngày', 'detail' => 'Lâu nhất ' . num($old) . ' ngày · ' . implode(', ', array_slice(array_column($r, 'code'), 0, 3)), 'link' => url('tai-chinh') . '#hoa-don'] : null;
        });
        $add('cong-no', static function (): ?array {
            $d = array_filter(Live::debtAging(500), static fn ($r) => $r['b60'] + $r['b90'] + $r['b90p'] > 0);
            $s = array_sum(array_map(static fn ($r) => $r['b60'] + $r['b90'] + $r['b90p'], $d));
            return $d ? ['icon' => 'wallet', 'tone' => 'red', 'n' => count($d), 'label' => 'Công nợ quá 30 ngày: ' . money_short($s), 'detail' => num(count($d)) . ' khách / đại lý cần thu', 'link' => url('tai-chinh')] : null;
        });
        $add('no-qua-han', static function () use ($now): ?array {
            $r = Credit::risky(null, $now);
            $s = array_sum(array_column($r, 'overdue'));
            return $r ? ['icon' => 'wallet', 'tone' => 'red', 'n' => count($r), 'label' => num(count($r)) . ' khách nợ quá hạn / vượt hạn mức', 'detail' => ($s > 0 ? 'Quá hạn ' . money_short($s) . ' · ' : '') . implode(', ', array_slice(array_column($r, 'name'), 0, 3)) . (count($r) > 3 ? '…' : ''), 'link' => url('kinh-doanh') . '#no-qua-han'] : null;
        });
        $add('sinh-nhat', static function () use ($now): ?array {
            $b = array_filter(Birthdays::customers(null, 1, $now), static fn ($c) => $c['in'] === 0);
            return $b ? ['icon' => 'gift', 'tone' => 'gold', 'n' => count($b), 'label' => num(count($b)) . ' khách sinh nhật hôm nay', 'detail' => implode(', ', array_slice(array_column($b, 'name'), 0, 3)) . (count($b) > 3 ? '…' : '') . ' · gọi chúc + tặng ưu đãi', 'link' => url('kinh-doanh') . '#sinh-nhat-khach'] : null;
        });
        $add('kpi', static function () use ($now): ?array {
            if ((int) date('j', $now) < 5) {
                return null; // đầu tháng chưa đủ dữ liệu để đánh giá nhịp
            }
            $b = array_filter(KpiAuto::behind($now), static fn ($k) => $k['pace']['state'] === 'bad');
            return $b ? ['icon' => 'target', 'tone' => 'red', 'n' => count($b), 'label' => num(count($b)) . ' KPI tháng này khó đạt', 'detail' => 'Dự báo cuối tháng dưới 80% nếu giữ nhịp hiện tại', 'link' => url('nhan-su') . '#kpi-cham'] : null;
        });
        $add('ngu-dong', static function () use ($now): ?array {
            $t = CustomerView::tiers(null, $now);
            $n = $t['tiers']['ngu-dong']['n'];
            $all = array_sum(array_column($t['tiers'], 'n'));
            return $n && $all >= 5 && $n / $all >= 0.2 ? ['icon' => 'users', 'tone' => 'gold', 'n' => $n, 'label' => num($n) . ' khách ngủ đông (> 180 ngày chưa mua)', 'detail' => round(100 * $n / $all) . '% khách từng mua · nên chạy chương trình kích hoạt lại', 'link' => url('kinh-doanh') . '#hang-khach'] : null;
        });
        $add('thieu-gia', static function (): ?array {
            if (!Perm::isManager()) {
                return null;
            }
            $r = Records::query("SELECT SUM(price IS NULL OR price = 0) p, SUM(cost IS NULL OR cost = 0) c FROM ka_products WHERE status = 'Đang bán'")[0] ?? null;
            $p = (int) ($r['p'] ?? 0);
            $c = (int) ($r['c'] ?? 0);
            if (!$p && !$c) {
                return null;
            }
            $parts = array_filter([$c ? num($c) . ' thiếu giá vốn' : '', $p ? num($p) . ' thiếu giá bán' : '']);
            return ['icon' => 'package', 'tone' => 'gold', 'n' => max($p, $c), 'label' => 'Sản phẩm đang bán chưa đủ giá: ' . implode(', ', $parts),
                'detail' => 'Thiếu giá vốn thì lãi gộp, cảnh báo bán dưới giá vốn bị sai · thiếu giá bán thì lên đơn phải gõ tay', 'link' => url('ql', ['e' => 'products', 'thieu' => $c ? 'cost' : 'price'])];
        });
        $add('vuot-canh-bao', static function () use ($now): ?array {
            if (!Perm::isManager()) {
                return null;
            }
            $r = Records::query("SELECT COUNT(*) n, COUNT(DISTINCT username) p FROM ka_activity WHERE action = 'bo-qua' AND created_at >= ?", [date('Y-m-d H:i:s', $now - 86400)])[0] ?? null;
            return $r && (int) $r['n'] ? ['icon' => 'flag', 'tone' => 'gold', 'n' => (int) $r['n'], 'label' => num((int) $r['n']) . ' lần vượt cảnh báo trong 24 giờ qua',
                'detail' => 'Của ' . num((int) $r['p']) . ' người (bán dưới giá vốn, vượt hạn mức, nghi trùng...) · xem lại có đúng không', 'link' => url('nhat-ky', ['hd' => 'bo-qua'])] : null;
        });
        $add('sku-trung', static function (): ?array {
            if (!Perm::isManager() || !Perm::grants('products') || !($d = Records::def('products'))) {
                return null;
            }
            $w = DataQuality::where($d, ['thieu' => 'sku_trung']);
            $r = $w ? Records::query("SELECT t.sku FROM ka_products t WHERE " . $w['where'] . ' ORDER BY t.sku LIMIT 50') : [];
            return $r ? ['icon' => 'package', 'tone' => 'red', 'n' => count($r), 'label' => num(count($r)) . ' sản phẩm trùng mã SKU / SKU sàn',
                'detail' => implode(', ', array_slice(array_unique(array_column($r, 'sku')), 0, 4)) . ' · đơn TikTok / Shopee, tồn kho, giá vốn có thể khớp nhầm hàng: sửa mã hoặc gộp',
                'link' => url('sp-trung')] : null;
        });
        $add('ncc-trung', static function (): ?array {
            if (!Perm::isManager() || !Perm::grants('suppliers')) {
                return null;
            }
            $g = SupplierDedupe::groups(50);
            return $g ? ['icon' => 'store', 'tone' => 'gold', 'n' => count($g), 'label' => num(count($g)) . ' nhóm nhà cung cấp trùng',
                'detail' => implode(', ', array_slice(array_column($g, 'why'), 0, 2)) . ' · công nợ, đơn mua đang chia nhiều hồ sơ: gộp lại', 'link' => url('ncc-trung')] : null;
        });
        $add('khach-trung', static function (): ?array {
            if (!Perm::isManager() || !Perm::grants('customers')) {
                return null;
            }
            $n = Dedupe::phoneGroupCount();
            return $n ? ['icon' => 'users', 'tone' => 'gold', 'n' => $n, 'label' => num($n) . ' nhóm khách hàng trùng số điện thoại',
                'detail' => 'Đơn hàng, công nợ, lịch sử chăm sóc đang bị chia ra nhiều hồ sơ · gộp lại để số liệu khách đúng', 'link' => url('khach-trung')] : null;
        });
        $add('sao-luu', static function (): ?array {
            return Perm::isAdmin() && Backup::stale()
                ? ['icon' => 'shield', 'tone' => 'red', 'n' => 1, 'label' => 'Dữ liệu chưa được sao lưu quá 2 ngày', 'detail' => 'Bình thường CRM tự sao lưu mỗi đêm sau 2 giờ sáng · xem lý do ở Cài đặt hệ thống', 'link' => url('cai-dat')] : null;
        });
        $add('so-tien-sai', static function (): ?array {
            if (!Perm::isManager()) {
                return null;
            }
            $parts = [];
            $link = null;
            foreach ([['products', 'gia_lo', 'SP bán dưới giá vốn'], ['products', 'ton_am', 'SP tồn âm'], ['orders', 'tra_thua', 'đơn thu thừa tiền'], ['purchase_orders', 'tra_thua', 'đơn mua trả thừa NCC'], ['purchase_orders', 'huy_da_tra', 'đơn mua huỷ vẫn ghi đã trả']] as [$e, $k, $lb]) {
                $d = Records::def($e);
                if (!$d || !Perm::grants(Perm::of($d)) || !($w = DataQuality::where($d, ['thieu' => $k]))) {
                    continue;
                }
                $n = (int) Records::scalar("SELECT COUNT(*) FROM {$d['table']} t WHERE " . $w['where']);
                if ($n) {
                    $parts[] = num($n) . ' ' . $lb;
                    $link ??= url('ql', ['e' => $e, 'thieu' => $k]);
                }
            }
            return $parts ? ['icon' => 'flag', 'tone' => 'red', 'n' => count($parts), 'label' => 'Số tiền / tồn kho có thể nhập sai: ' . implode(', ', $parts),
                'detail' => 'Làm sai lãi gộp, công nợ, giá trị kho · mở từng mục ở Dữ liệu còn thiếu để sửa', 'link' => $link] : null;
        });
        $add('tk-khoa-viec', static function (): ?array {
            if (!Perm::isManager()) {
                return null;
            }
            $parts = [];
            $link = null;
            foreach (['tasks' => 'việc chưa xong', 'customers' => 'khách', 'deals' => 'cơ hội'] as $e => $lb) {
                $d = Records::def($e);
                if (!$d || !Perm::grants(Perm::of($d)) || !($w = DataQuality::where($d, ['thieu' => 'tk_khoa']))) {
                    continue;
                }
                $n = (int) Records::scalar("SELECT COUNT(*) FROM {$d['table']} t WHERE " . $w['where']);
                if ($n) {
                    $parts[] = num($n) . ' ' . $lb;
                    $link ??= url('ql', ['e' => $e, 'thieu' => 'tk_khoa']);
                }
            }
            return $parts ? ['icon' => 'user', 'tone' => 'gold', 'n' => count($parts), 'label' => 'Người đã khoá tài khoản vẫn đang giữ ' . implode(', ', $parts),
                'detail' => 'Không ai làm / chăm sóc · ' . (Handover::can() ? 'dùng Bàn giao (Nhân sự) để chuyển hết sang người khác 1 lần' : 'tick chọn cả trang rồi Đổi hàng loạt "Giao cho" / "Phụ trách"'),
                'link' => Handover::can() ? url('nhan-su') . '#ban-giao' : $link] : null;
        });
        $add('tk-nghi', static function (): ?array {
            if (!Perm::isAdmin()) {
                return null;
            }
            $emp = Records::query("SELECT username, name FROM ka_employees WHERE status = 'Nghỉ việc' AND username IS NOT NULL AND username <> ''");
            $act = array_column(Users::all(true), 'id', 'username');
            $r = array_values(array_filter($emp, static fn ($e) => isset($act[$e['username']])));
            return $r ? ['icon' => 'shield', 'tone' => 'red', 'n' => count($r), 'label' => num(count($r)) . ' người đã nghỉ việc vẫn còn đăng nhập CRM được',
                'detail' => implode(', ', array_slice(array_column($r, 'name'), 0, 3)) . (count($r) > 3 ? '…' : '') . ' · mở tài khoản, bỏ tích "Đang hoạt động" để khoá',
                'link' => count($r) === 1 ? url('tai-khoan', ['id' => $act[$r[0]['username']]]) : url('tai-khoan')] : null;
        });
        // Gấp (đỏ) lên đầu, giữ nguyên thứ tự trong cùng mức
        $rank = ['red' => 0, 'gold' => 1];
        usort($out, static fn ($a, $b) => ($rank[$a['tone'] ?? ''] ?? 2) <=> ($rank[$b['tone'] ?? ''] ?? 2));
        return $out;
    }
}

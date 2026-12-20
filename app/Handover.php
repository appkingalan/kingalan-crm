<?php
declare(strict_types=1);

/**
 * Bàn giao khi nhân sự nghỉ việc (hoặc đổi người phụ trách): chuyển một lần việc đang mở, khách hàng, cơ hội,
 * phiếu CSKH, yêu cầu hỗ trợ, đơn chưa giao xong và đề xuất đang chờ người đó duyệt sang người nhận.
 * Đơn đã giao / huỷ giữ nguyên người bán (doanh số, hoa hồng cũ không đổi).
 */
final class Handover
{
    /** kind => [nhãn, bảng, cột người, điều kiện "còn mở"] */
    public const KINDS = [
        'tasks' => ['Việc đang mở', 'ka_tasks', 'assignee', "status NOT IN ('Hoàn thành', 'Tạm dừng')"],
        'customers' => ['Khách hàng phụ trách', 'ka_customers', 'owner', '1 = 1'],
        'deals' => ['Cơ hội đang mở', 'ka_deals', 'owner', "stage NOT IN ('Chốt hợp đồng', 'Thất bại')"],
        'cskh' => ['Phiếu CSKH chưa xong', 'ka_cskh_cases', 'assignee', "status NOT IN ('Đã giải quyết', 'Đóng')"],
        'tickets' => ['Yêu cầu hỗ trợ chưa xong', 'ka_tickets', 'assignee', "status <> 'Đã xử lý'"],
        'orders' => ['Đơn chưa giao xong', 'ka_orders', 'owner', "status IN ('Mới', 'Đã xác nhận', 'Đang giao')"],
        'approvals' => ['Đề xuất chờ người này duyệt', 'ka_approvals', 'approver', "status = 'Chờ duyệt'"],
        'projects' => ['Dự án đang chạy', 'ka_projects', 'owner', "status NOT IN ('Hoàn thành', 'Tạm dừng')"],
        'goals' => ['Mục tiêu đang theo', 'ka_goals', 'owner', "status NOT IN ('Hoàn thành', 'Tạm dừng')"],
        'contents' => ['Nội dung chưa đăng', 'ka_contents', 'owner', "stage <> 'Đã đăng'"],
        'design' => ['Yêu cầu thiết kế chưa xong', 'ka_design_requests', 'assignee', "status NOT IN ('Hoàn thành', 'Huỷ')"],
        'campaigns' => ['Chiến dịch đang chạy', 'ka_campaigns', 'owner', "status NOT IN ('Hoàn thành', 'Tạm dừng')"],
        'purchase' => ['Đơn mua chưa nhận', 'ka_purchase_orders', 'owner', "status IN ('Nháp', 'Đã đặt')"],
        'recruit' => ['Tin tuyển dụng đang mở', 'ka_recruitments', 'owner', "status NOT IN ('Đã tuyển đủ', 'Tạm dừng')"],
        'candidates' => ['Ứng viên đang xử lý', 'ka_candidates', 'owner', "stage NOT IN ('Nhận việc', 'Loại')"],
        'warehouses' => ['Kho đang làm thủ kho', 'ka_warehouses', 'manager', '1 = 1'],
        'lives' => ['Phiên live sắp tới', 'ka_live_sessions', 'host', 'live_date >= CURDATE()'],
    ];

    public static function can(): bool
    {
        return Perm::isManager();
    }

    /** @return array<string, int> kind => số bản ghi người này đang giữ */
    public static function counts(string $username): array
    {
        $out = [];
        foreach (self::KINDS as $k => [, $t, $c, $w]) {
            try {
                $n = (int) Records::scalar("SELECT COUNT(*) FROM $t WHERE $c = ? AND $w", [$username]);
            } catch (Throwable) {
                $n = 0;
            }
            if ($n) {
                $out[$k] = $n;
            }
        }
        return $out;
    }

    /** Chuyển các loại $kinds từ $from sang $to. @return array<string, int> kind => số đã chuyển */
    public static function transfer(string $from, string $to, array $kinds): array
    {
        $names = Users::names();
        $active = array_column(Users::all(true), 'name', 'username');
        if ($from === '' || $from === $to || !isset($active[$to])) {
            return [];
        }
        $pdo = Records::pdo();
        $done = [];
        foreach (array_intersect(array_keys(self::KINDS), $kinds) as $k) {
            [, $t, $c, $w] = self::KINDS[$k];
            $st = $pdo->prepare("UPDATE $t SET $c = ? WHERE $c = ? AND $w");
            $st->execute([$to, $from]);
            if ($st->rowCount()) {
                $done[$k] = $st->rowCount();
            }
        }
        if ($done) {
            $txt = implode(', ', array_map(static fn ($k, $n) => num($n) . ' ' . mb_strtolower(self::KINDS[$k][0]), array_keys($done), $done));
            Records::log('sua', 'ban-giao', 0, 'Bàn giao từ ' . ($names[$from] ?? $from) . ' sang ' . $names[$to] . ': ' . $txt);
            Notify::send($to, 'users', 'Bạn nhận bàn giao từ ' . ($names[$from] ?? $from) . ': ' . $txt . '.', url('ho-so'));
            if (isset($names[$from]) && $from !== (Perm::me()['username'] ?? '')) {
                Notify::send($from, 'users', 'Công việc của bạn đã được bàn giao cho ' . $names[$to] . ': ' . $txt . '.', url('ho-so'));
            }
        }
        return $done;
    }

    /** Người đã nghỉ việc / bị khoá tài khoản mà vẫn còn giữ việc, khách, đơn... @return list<array{user:string,name:string,emp_id:int,counts:array}> */
    public static function pending(): array
    {
        $out = [];
        foreach (Records::query("SELECT e.id, e.name, e.username FROM ka_employees e LEFT JOIN users u ON u.username = e.username
                WHERE e.username IS NOT NULL AND e.username <> '' AND (e.status = 'Nghỉ việc' OR u.active = 0)") as $e) {
            if ($c = self::counts((string) $e['username'])) {
                $out[] = ['user' => (string) $e['username'], 'name' => (string) $e['name'], 'emp_id' => (int) $e['id'], 'counts' => $c];
            }
        }
        return $out;
    }
}

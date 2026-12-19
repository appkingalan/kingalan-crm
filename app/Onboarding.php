<?php
declare(strict_types=1);

/** Nhân viên mới: tự tạo việc "Nhận việc: <tên>" cho người tạo hồ sơ, kèm các bước chuẩn (tắt bằng ka_settings onboarding_off=1). */
final class Onboarding
{
    public const STEPS = [
        'Tạo tài khoản CRM và gắn vào hồ sơ (ô "Tài khoản đăng nhập")',
        'Ký hợp đồng, ghi Loại hợp đồng và ngày hết hạn trên hồ sơ',
        'Ghi lương cơ bản để tính Bảng lương',
        'Bàn giao tài sản (máy, đồng phục, thẻ...) ở Tài sản công ty',
        'Giới thiệu đội, quản lý trực tiếp, nội quy công ty',
        'Hướng dẫn dùng CRM (Hướng dẫn sử dụng, chấm công)',
        'Giao việc tuần đầu và KPI thử việc',
    ];

    public const OFF_STEPS = [
        'Bàn giao việc, khách hàng, cơ hội, đơn đang mở (mục "Cần bàn giao" trên hồ sơ)',
        'Thu hồi tài sản công ty đang giữ',
        'Khoá tài khoản CRM và đổi mật khẩu các tài khoản dùng chung',
        'Chốt chấm công, phép năm còn lại và tạm ứng',
        'Chốt lương, hoa hồng tháng cuối',
        'Thanh lý hợp đồng, bảo hiểm, giấy tờ',
    ];

    /** Nhân viên chuyển "Nghỉ việc" => việc "Nghỉ việc: <tên>" kèm các bước, hạn 3 ngày. */
    public static function leave(int $empId, array $emp): ?int
    {
        if (Settings::get('onboarding_off') === '1') {
            return null;
        }
        $in = ['title' => 'Nghỉ việc: ' . $emp['name'], 'assignee' => (string) (Perm::me()['username'] ?? ''), 'department_id' => (string) ($emp['department_id'] ?? ''), 'priority' => 'Cao',
            'deadline' => date('Y-m-d', strtotime('+3 day')) . 'T17:00', 'status' => 'Cần làm', 'progress' => '0',
            'description' => 'Thủ tục nghỉ việc cho ' . $emp['name'] . ($emp['position'] ? ' (' . $emp['position'] . ')' : '') . '. Hồ sơ: ' . url('ql', ['e' => 'employees', 'id' => $empId])];
        return self::make($in, self::OFF_STEPS);
    }

    private static function make(array $in, array $steps): ?int
    {
        [$tid] = Records::save('tasks', $in);
        if (!$tid) {
            return null;
        }
        Records::pdo()->prepare('UPDATE ka_tasks SET checklist = ? WHERE id = ?')
            ->execute([json_encode(array_map(static fn ($s) => ['t' => $s, 'd' => false], $steps), JSON_UNESCAPED_UNICODE), (int) $tid]);
        return (int) $tid;
    }

    /** Trả id việc đã tạo, null khi tắt / nghỉ việc / lỗi. */
    public static function start(int $empId, array $emp): ?int
    {
        if (Settings::get('onboarding_off') === '1' || ($emp['status'] ?? '') === 'Nghỉ việc') {
            return null;
        }
        $me = (string) (Perm::me()['username'] ?? '');
        $base = !empty($emp['start_date']) && $emp['start_date'] > date('Y-m-d') ? (string) $emp['start_date'] : date('Y-m-d');
        $in = ['title' => 'Nhận việc: ' . $emp['name'], 'assignee' => $me, 'department_id' => (string) ($emp['department_id'] ?? ''), 'priority' => 'Cao',
            'deadline' => date('Y-m-d', strtotime($base . ' +3 day')) . 'T17:00', 'status' => 'Cần làm', 'progress' => '0',
            'description' => 'Chuẩn bị cho nhân viên mới ' . $emp['name'] . ($emp['position'] ? ' (' . $emp['position'] . ')' : '') . (!empty($emp['start_date']) ? ', vào làm ' . date('d/m/Y', strtotime((string) $emp['start_date'])) : '') . '. Hồ sơ: ' . url('ql', ['e' => 'employees', 'id' => $empId])];
        return self::make($in, self::STEPS);
    }
}

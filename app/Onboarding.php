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
        [$tid] = Records::save('tasks', $in);
        if (!$tid) {
            return null;
        }
        Records::pdo()->prepare('UPDATE ka_tasks SET checklist = ? WHERE id = ?')
            ->execute([json_encode(array_map(static fn ($s) => ['t' => $s, 'd' => false], self::STEPS), JSON_UNESCAPED_UNICODE), (int) $tid]);
        return (int) $tid;
    }
}

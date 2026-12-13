<?php
declare(strict_types=1);

/**
 * Luồng Ý tưởng CEO (đặc tả V2.0):
 * CEO đưa ý tưởng → KA AI phân tích → chiến lược → kế hoạch → phân công → CEO phê duyệt
 * → tạo dự án (thư mục) + công việc + hồ sơ kế hoạch → theo dõi → báo cáo → tối ưu.
 */
final class Ideas
{
    /** Giai đoạn đã khoá kế hoạch (không sửa phân công nữa). */
    public const LOCKED = ['Chờ CEO duyệt', 'Đang triển khai', 'Hoàn thành', 'Huỷ'];

    /** Ghi chú kết quả đọc link của lần quick() gần nhất (để báo người dùng). */
    public static ?string $readNote = null;

    public const STEPS = ['Ý tưởng', 'KA AI phân tích', 'Chiến lược', 'Kế hoạch', 'Phân công', 'CEO duyệt', 'Triển khai', 'Theo dõi', 'Báo cáo', 'Tối ưu'];

    public static function def(): array
    {
        return Records::def('ideas');
    }

    /** Bước hiện tại trên thanh tiến trình (0..9). */
    public static function step(array $idea): int
    {
        $plan = self::plan($idea);
        return match ($idea['status'] ?: 'Mới') {
            'Hoàn thành' => $idea['report'] ? 9 : 8,
            'Đang triển khai' => $idea['report'] ? 8 : 7,
            'Chờ CEO duyệt' => 5,
            default => $plan['tasks'] ? 4 : ($idea['analysis'] ? 3 : 0),
        };
    }

    public static function plan(array $idea): array
    {
        $p = json_decode((string) ($idea['plan'] ?? ''), true);
        return (is_array($p) ? $p : []) + ['strategy' => '', 'objectives' => [], 'kpis' => [], 'risks' => [], 'tasks' => []];
    }

    public static function editable(array $idea): bool
    {
        return !in_array($idea['status'], self::LOCKED, true) && Perm::canEdit(self::def(), $idea);
    }

    /** Việc AI đang chạy? (quá 6 phút coi như đã dừng) */
    public static function running(array $idea): bool
    {
        return in_array($idea['ai_state'], ['plan', 'report'], true) && $idea['ai_at'] && strtotime($idea['ai_at']) > time() - 360;
    }

    private static function set(int $id, array $cols): void
    {
        $sets = implode(', ', array_map(static fn ($c) => "`$c` = ?", array_keys($cols)));
        Records::pdo()->prepare("UPDATE ka_ideas SET $sets WHERE id = ?")->execute([...array_values($cols), $id]);
    }

    /** Tài khoản của CEO (nhân sự KA000 đã có tài khoản), nếu có. */
    public static function ceo(): ?string
    {
        $u = Records::query("SELECT username FROM ka_employees WHERE code = 'KA000' AND username IS NOT NULL AND username <> ''")[0]['username'] ?? null;
        return $u && isset(Users::names()[$u]) ? $u : null;
    }

    /** Người nhận mặc định của một phòng: tài khoản trưởng phòng (nếu đã bổ nhiệm và có tài khoản). */
    public static function deptHead(?int $deptId): ?string
    {
        if (!$deptId) {
            return null;
        }
        $r = Records::query('SELECT d.head, e.username FROM ka_departments d LEFT JOIN ka_employees e ON e.id = d.head_employee_id WHERE d.id = ?', [$deptId])[0] ?? null;
        $u = $r['head'] ?? $r['username'] ?? null;
        return $u && isset(Users::names()[$u]) ? $u : null;
    }

    // ------------------------------------------------------------------ Kế hoạch (sửa tay)

    /** Lưu kế hoạch từ biểu mẫu (bảng phân công + chiến lược). */
    public static function savePlan(int $id, array $in): void
    {
        $idea = Records::find('ideas', $id);
        $plan = self::plan($idea);
        $lines = static fn (string $k) => array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', (string) ($in[$k] ?? '')))), 'strlen'));
        $plan['strategy'] = trim(str_replace("\r", '', (string) ($in['strategy'] ?? '')));
        $plan['objectives'] = $lines('objectives');
        $plan['risks'] = $lines('risks');
        $plan['kpis'] = array_map(static function ($l) {
            [$n, $t] = array_pad(array_map('trim', explode(':', $l, 2)), 2, '');
            return ['name' => $n, 'target' => $t];
        }, $lines('kpis'));
        $tasks = [];
        $names = Users::names();
        $depts = Records::options('departments');
        foreach ((array) ($in['t_title'] ?? []) as $i => $title) {
            $title = trim((string) $title);
            if ($title === '') {
                continue;
            }
            $dept = (int) ($in['t_dept'][$i] ?? 0);
            $user = (string) ($in['t_user'][$i] ?? '');
            $due = (string) ($in['t_due'][$i] ?? '');
            $pri = (string) ($in['t_pri'][$i] ?? '');
            $tasks[] = [
                'phase' => mb_substr(trim((string) ($in['t_phase'][$i] ?? '')), 0, 60),
                'title' => mb_substr($title, 0, 250),
                'department_id' => isset($depts[$dept]) ? $dept : null,
                'assignee' => isset($names[$user]) ? $user : null,
                'due' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ? $due : null,
                'priority' => in_array($pri, ['Thấp', 'Bình thường', 'Cao', 'Khẩn cấp'], true) ? $pri : 'Bình thường',
                'description' => mb_substr(trim((string) ($in['t_desc'][$i] ?? '')), 0, 2000),
                'suggest' => mb_substr(trim((string) ($in['t_suggest'][$i] ?? '')), 0, 120),
            ];
        }
        $plan['tasks'] = $tasks;
        $cols = ['plan' => json_encode($plan, JSON_UNESCAPED_UNICODE)];
        if (($idea['status'] ?: 'Mới') === 'Mới' && $tasks) {
            $cols['status'] = 'Đã lập kế hoạch';
        }
        self::set($id, $cols);
        Records::log('sua', 'ideas', $id, 'Cập nhật kế hoạch & phân công cho ý tưởng "' . $idea['title'] . '" (' . count($tasks) . ' việc)');
    }

    // ------------------------------------------------------------------ CEO nói sơ qua => bảng kế hoạch

    /**
     * Tạo ý tưởng từ một câu nói ngắn, lập ngay bảng kế hoạch theo Bộ nhớ dự án (mẫu + dự án cũ) và phân công.
     * Có KA AI thì trả về true để route chạy KA AI lập lại chi tiết ở nền.
     * @return array{0:?int,1:?string,2:bool} [id, lỗi, có chạy KA AI]
     */
    public static function quick(string $text, array $opt = []): array
    {
        $text = trim(str_replace("\r", '', $text));
        $urls = LinkReader::urls($text);
        $own = trim(preg_replace('#https?://\S+#iu', '', $text));
        if (!$urls && mb_strlen($text) < 4) {
            return [null, 'Anh/chị ghi ý tưởng dài hơn một chút (vài chữ là đủ) hoặc dán link.', false];
        }
        // Dán link => tự đọc nội dung trang / tài liệu rồi lập kế hoạch từ đó
        $title = $own !== '' && mb_strlen($own) >= 4 ? Playbooks::title($own) : '';
        $read = [];
        $fail = [];
        foreach ($urls as $u) {
            $r = LinkReader::read($u);
            if ($r['ok']) {
                $read[] = $r;
            } else {
                $fail[] = $u . ': ' . $r['error'];
            }
        }
        if ($urls && !$read && mb_strlen($own) < 4) {
            return [null, 'Không đọc được link. ' . implode(' ', array_map(static fn ($f) => trim(strstr($f, ': ') ?: $f, ': '), $fail)), false];
        }
        if ($title === '') {
            $title = $read ? (Playbooks::title($read[0]['title'] ?: $read[0]['text'])) : Playbooks::title($text);
        }
        $desc = $text;
        foreach ($read as $r) {
            $desc .= "\n\n### Nội dung đọc từ link: " . ($r['title'] ?: $r['url']) . "\n" . $r['url'] . "\n" . $r['text'];
        }
        if ($fail) {
            $desc .= "\n\n### Link chưa đọc được\n- " . implode("\n- ", $fail);
        }
        self::$readNote = $fail ? 'Có link chưa đọc được: ' . implode('; ', $fail) : ($read ? 'Đã đọc ' . count($read) . ' link.' : null);
        $text = $own !== '' ? $own . ($read ? "\n" . implode("\n", array_map(static fn ($r) => $r['title'] . "\n" . mb_substr($r['text'], 0, 3000), $read)) : '') : implode("\n", array_map(static fn ($r) => $r['title'] . "\n" . mb_substr($r['text'], 0, 3000), $read));
        $timing = Playbooks::timing($own !== '' ? $own : $text);
        $brand = (string) ($opt['brand'] ?? '') ?: (string) (Playbooks::brand($text) ?? '');
        $deadline = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($opt['deadline'] ?? '')) ? (string) $opt['deadline'] : (string) ($timing['deadline'] ?? '');
        if ($deadline === '' && $timing['days']) {
            $deadline = date('Y-m-d', strtotime('today +' . $timing['days'] . ' day'));
        }
        [$id, $err] = Records::save('ideas', ['title' => $title, 'description' => mb_substr($desc, 0, 60000), 'brand' => $brand, 'deadline' => $deadline,
            'priority' => (string) ($opt['priority'] ?? '') ?: 'Cao', 'status' => 'Mới']);
        if ($err || !$id) {
            return [null, $err ?: 'Không lưu được ý tưởng.', false];
        }
        self::applyTemplate((int) $id, (string) ($opt['playbook'] ?? '') ?: null);
        return [(int) $id, null, Ai::ready()];
    }

    /** Lập (lại) kế hoạch theo mẫu trong Bộ nhớ dự án, không cần KA AI. */
    public static function applyTemplate(int $id, ?string $key = null): void
    {
        $idea = Records::find('ideas', $id);
        if (!$idea) {
            return;
        }
        if ($key !== null && !isset(Playbooks::all()[$key])) {
            $key = null;
        }
        $d = Playbooks::draft($idea, $key);
        $cols = ['analysis' => $d['analysis'], 'plan' => json_encode($d['plan'], JSON_UNESCAPED_UNICODE), 'ai_state' => null, 'ai_note' => null];
        if (in_array($idea['status'] ?: 'Mới', ['Mới', 'Đã lập kế hoạch', 'Cần chỉnh sửa'], true)) {
            $cols['status'] = 'Đã lập kế hoạch';
        }
        $pb = Playbooks::all()[$d['playbook']];
        if (!$idea['department_id'] && ($lead = $d['plan']['tasks'][0]['department_id'] ?? null)) {
            $cols['department_id'] = $lead;
        }
        self::set($id, $cols);
        Records::log('sua', 'ideas', $id, 'Lập kế hoạch theo mẫu "' . $pb['name'] . '" cho ý tưởng "' . $idea['title'] . '" (' . count($d['plan']['tasks']) . ' việc)');
    }

    /**
     * Nhập một kế hoạch dự án thật (từ gói tri thức trên server, tệp *.plan.json) thành ý tưởng đã có kế hoạch + gửi CEO duyệt.
     * Nhập lại cùng mã: chưa duyệt thì cập nhật kế hoạch, đã duyệt/triển khai thì giữ nguyên.
     * @return string 'tao' | 'cap_nhat' | 'giu_nguyen' | lỗi
     */
    public static function importPlan(array $j, string $code): string
    {
        if (empty($j['title']) || empty($j['tasks']) || !is_array($j['tasks'])) {
            return 'thiếu title/tasks';
        }
        $old = Records::query('SELECT * FROM ka_ideas WHERE code = ? LIMIT 1', [$code])[0] ?? null;
        if ($old && !in_array($old['status'] ?: 'Mới', ['Mới', 'Đã lập kế hoạch', 'Cần chỉnh sửa', 'Chờ CEO duyệt'], true)) {
            return 'giu_nguyen';
        }
        $depts = Playbooks::deptMap();
        $staff = Playbooks::staffByDept();
        $codes = Records::query("SELECT code, username, name FROM ka_employees WHERE code IS NOT NULL AND code <> ''");
        $byCode = array_column($codes, null, 'code');
        $names = Users::names();
        $load = [];
        $tasks = [];
        foreach ($j['tasks'] as $t) {
            $deptId = $depts[$t['dept'] ?? ''] ?? null;
            $s = $byCode[$t['staff'] ?? ''] ?? null;
            if ($s && $s['username'] && isset($names[$s['username']])) {
                [$user, $sug] = [$s['username'], $s['code'] . ' ' . $s['name']];
                $load[$user] = ($load[$user] ?? 0) + 1;
            } else {
                [$user, $sug] = Playbooks::pick($deptId, ($t['lead'] ?? false) === true, $staff, $load);
            }
            $tasks[] = ['phase' => (string) ($t['phase'] ?? ''), 'title' => mb_substr((string) ($t['title'] ?? ''), 0, 250), 'department_id' => $deptId, 'assignee' => $user,
                'due' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($t['due'] ?? '')) ? $t['due'] : null,
                'priority' => in_array($t['priority'] ?? '', ['Thấp', 'Bình thường', 'Cao', 'Khẩn cấp'], true) ? $t['priority'] : 'Bình thường',
                'description' => (string) ($t['description'] ?? ''), 'suggest' => $sug];
        }
        $plan = ['strategy' => (string) ($j['strategy'] ?? ''), 'objectives' => array_values(array_map('strval', (array) ($j['objectives'] ?? []))),
            'kpis' => array_values(array_map(static fn ($k) => ['name' => (string) ($k[0] ?? $k['name'] ?? ''), 'target' => (string) ($k[1] ?? $k['target'] ?? '')], (array) ($j['kpis'] ?? []))),
            'risks' => array_values(array_map('strval', (array) ($j['risks'] ?? []))), 'tasks' => $tasks, 'source' => $code];
        $brand = in_array($j['brand'] ?? '', Records::def('ideas')['fields']['brand']['options'], true) ? $j['brand'] : '';
        $row = ['title' => mb_substr((string) $j['title'], 0, 250), 'brand' => $brand, 'description' => (string) ($j['description'] ?? ''),
            'deadline' => (string) ($j['deadline'] ?? ''), 'priority' => (string) ($j['priority'] ?? 'Cao'), 'department_id' => $depts[$j['dept'] ?? ''] ?? ''];
        if ($old && $old['status'] === 'Chờ CEO duyệt') {
            // Rút phiếu cũ, cập nhật rồi gửi lại
            Records::pdo()->prepare("UPDATE ka_approvals SET status = 'Từ chối', decision_note = 'Cập nhật kế hoạch từ bộ nhớ dự án' WHERE id = ? AND status = 'Chờ duyệt'")->execute([(int) $old['approval_id']]);
        }
        [$id, $err] = Records::save('ideas', $row + ['status' => 'Đã lập kế hoạch'], $old ? (int) $old['id'] : null);
        if ($err || !$id) {
            return (string) $err;
        }
        self::set((int) $id, ['code' => $code, 'plan' => json_encode($plan, JSON_UNESCAPED_UNICODE), 'analysis' => (string) ($j['analysis'] ?? ''), 'status' => 'Đã lập kế hoạch']);
        if (($j['submit'] ?? true) && ($e = self::submit((int) $id))) {
            return $e;
        }
        return $old ? 'cap_nhat' : 'tao';
    }

    // ------------------------------------------------------------------ KA AI

    public static function planSchema(array $deptNames, array $codes): array
    {
        $str = ['type' => 'string'];
        return [
            'type' => 'object',
            'properties' => [
                'analysis' => ['type' => 'string', 'description' => 'Phân tích ý tưởng (markdown, dùng tiêu đề ### và gạch đầu dòng): cơ hội, thách thức, khách hàng mục tiêu, nguồn lực hiện có, đánh giá khả thi.'],
                'strategy' => ['type' => 'string', 'description' => 'Chiến lược và lộ trình triển khai theo giai đoạn (markdown).'],
                'objectives' => ['type' => 'array', 'items' => $str, 'description' => '3-5 mục tiêu đo được.'],
                'kpis' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['name' => $str, 'target' => $str], 'required' => ['name', 'target'], 'additionalProperties' => false]],
                'risks' => ['type' => 'array', 'items' => $str, 'description' => 'Rủi ro kèm cách phòng ngừa.'],
                'tasks' => ['type' => 'array', 'description' => '8-16 đầu việc cụ thể theo thứ tự thực hiện, chia theo giai đoạn.', 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'phase' => ['type' => 'string', 'description' => 'Giai đoạn (VD: Chuẩn bị, Triển khai, Tối ưu, Nhân rộng, Tổng kết).'],
                        'title' => $str,
                        'department' => $deptNames ? ['type' => 'string', 'enum' => $deptNames] : $str,
                        'staff_code' => $codes ? ['type' => 'string', 'enum' => array_merge([''], $codes)] : $str,
                        'due_in_days' => ['type' => 'integer'],
                        'priority' => ['type' => 'string', 'enum' => ['Thấp', 'Bình thường', 'Cao', 'Khẩn cấp']],
                        'description' => ['type' => 'string', 'description' => 'Kết quả cần đạt, tiêu chí hoàn thành.'],
                    ],
                    'required' => ['phase', 'title', 'department', 'staff_code', 'due_in_days', 'priority', 'description'],
                    'additionalProperties' => false,
                ]],
            ],
            'required' => ['analysis', 'strategy', 'objectives', 'kpis', 'risks', 'tasks'],
            'additionalProperties' => false,
        ];
    }

    /** KA AI phân tích ý tưởng và lập kế hoạch + phân công gợi ý. Chạy nền (sau khi đã trả trang cho người dùng). */
    public static function runPlan(int $id): void
    {
        $idea = Records::find('ideas', $id);
        if (!$idea) {
            return;
        }
        $depts = Records::query('SELECT d.id, d.name, d.note, he.name head FROM ka_departments d LEFT JOIN ka_employees he ON he.id = d.head_employee_id ORDER BY d.id');
        $staff = Records::query("SELECT e.code, e.name, e.position, e.username, d.name dept FROM ka_employees e LEFT JOIN ka_departments d ON d.id = e.department_id
            WHERE e.code IS NOT NULL AND (e.status IS NULL OR e.status <> 'Nghỉ việc') ORDER BY e.code");
        $deptIds = array_column($depts, 'id', 'name');
        $byCode = array_column($staff, null, 'code');
        $p = "Ý TƯỞNG CỦA CEO cần phân tích và lập kế hoạch triển khai:\n"
            . 'Tên: ' . $idea['title'] . "\n"
            . ($idea['brand'] ? 'Thương hiệu: ' . $idea['brand'] . "\n" : '')
            . ($idea['budget'] ? 'Ngân sách dự kiến: ' . vnd((float) $idea['budget']) . "\n" : '')
            . ($idea['deadline'] ? 'Mong muốn hoàn thành trước: ' . date('d/m/Y', strtotime($idea['deadline'])) . "\n" : '')
            . 'Mức ưu tiên: ' . ($idea['priority'] ?: 'Cao') . "\n"
            . 'Mô tả: ' . ($idea['description'] ?: '(không có)') . "\n\n"
            . "PHÒNG BAN:\n" . implode("\n", array_map(static fn ($d) => '- ' . $d['name'] . ': ' . ($d['note'] ?: '') . ' (trưởng phòng: ' . ($d['head'] ?: 'chưa bổ nhiệm') . ')', $depts)) . "\n\n"
            . "NHÂN SỰ (mã - tên - chức vụ - phòng):\n" . implode("\n", array_map(static fn ($s) => '- ' . $s['code'] . ' - ' . $s['name'] . ' - ' . $s['position'] . ' - ' . ($s['dept'] ?? ''), $staff)) . "\n\n"
            . Playbooks::prompt($idea['title'] . "\n" . ($idea['description'] ?? '')) . "\n"
            . "Yêu cầu: phân tích thực tế, lập chiến lược và kế hoạch hành động dựa trên bộ nhớ dự án ở trên (cách King Alan đã làm thật). Mỗi đầu việc giao cho đúng phòng ban và gợi ý một nhân sự phù hợp (staff_code, để trống nếu không chắc). "
            . 'Hôm nay là ' . date('d/m/Y') . '; due_in_days tính từ hôm nay' . ($idea['deadline'] ? ' và không vượt quá hạn mong muốn' : '') . '. Không bịa số liệu nội bộ; số liệu thị trường nếu nêu phải ghi là ước tính.';
        $r = Ai::call(Ai::persona(), Ai::context(), [['role' => 'user', 'content' => $p]], [
            'effort' => 'medium', 'max_tokens' => 16000, 'timeout' => 240, 'schema' => self::planSchema(array_keys($deptIds), array_keys($byCode)),
        ]);
        $data = $r['text'] ? json_decode($r['text'], true) : null;
        if (!is_array($data)) {
            self::set($id, ['ai_state' => 'loi', 'ai_note' => mb_substr($r['error'] ?? 'KA AI trả về kết quả không đọc được, thử lại.', 0, 480)]);
            return;
        }
        $limit = $idea['deadline'] ? strtotime($idea['deadline']) : null;
        $tasks = [];
        $staffBy = Playbooks::staffByDept();
        $load = [];
        foreach ((array) $data['tasks'] as $t) {
            $deptId = $deptIds[$t['department'] ?? ''] ?? null;
            $s = $byCode[$t['staff_code'] ?? ''] ?? null;
            if ($s && $s['username'] && isset(Users::names()[$s['username']])) {
                $user = $s['username'];
                $load[$user] = ($load[$user] ?? 0) + 1;
            } else {
                // KA AI không chọn được người có tài khoản => chia cho người ít việc nhất trong phòng
                [$user, $sug] = Playbooks::pick($deptId ? (int) $deptId : null, false, $staffBy, $load);
                $s = $s ?: ($sug ? ['code' => strtok($sug, ' '), 'name' => trim(strstr($sug, ' ') ?: '')] : null);
            }
            $due = strtotime('today +' . max(1, min(365, (int) ($t['due_in_days'] ?? 7))) . ' day');
            if ($limit && $due > $limit) {
                $due = $limit;
            }
            $tasks[] = ['phase' => mb_substr((string) ($t['phase'] ?? ''), 0, 60), 'title' => mb_substr((string) $t['title'], 0, 250), 'department_id' => $deptId ? (int) $deptId : null, 'assignee' => $user, 'due' => date('Y-m-d', $due),
                'priority' => $t['priority'] ?? 'Bình thường', 'description' => (string) ($t['description'] ?? ''), 'suggest' => $s ? $s['code'] . ' ' . $s['name'] : ''];
        }
        $plan = ['strategy' => (string) $data['strategy'], 'objectives' => array_values(array_map('strval', (array) $data['objectives'])),
            'kpis' => array_values(array_filter((array) $data['kpis'], 'is_array')), 'risks' => array_values(array_map('strval', (array) $data['risks'])), 'tasks' => $tasks,
            'ai' => ['model' => $r['model'], 'at' => date('Y-m-d H:i:s'), 'tokens' => $r['tokens_in'] + $r['tokens_out']]];
        $cols = ['analysis' => (string) $data['analysis'], 'plan' => json_encode($plan, JSON_UNESCAPED_UNICODE), 'ai_state' => 'xong', 'ai_note' => null];
        if (in_array($idea['status'] ?: 'Mới', ['Mới', 'Đã lập kế hoạch', 'Cần chỉnh sửa'], true)) {
            $cols['status'] = 'Đã lập kế hoạch';
        }
        self::set($id, $cols);
        Records::log('ai', 'ideas', $id, 'KA AI phân tích & lập kế hoạch cho ý tưởng "' . $idea['title'] . '" (' . count($tasks) . ' việc)');
        if ($idea['created_by'] && $idea['created_by'] !== Perm::me()['username']) {
            Notify::send($idea['created_by'], 'bulb', 'KA AI đã lập xong kế hoạch cho ý tưởng "' . $idea['title'] . '"', url('y-tuong', ['id' => $id]));
        }
    }

    /** Số liệu tiến độ thật của dự án triển khai ý tưởng. */
    public static function progress(array $idea): array
    {
        $pid = (int) $idea['project_id'];
        if (!$pid) {
            return ['has' => false];
        }
        $project = Records::find('projects', $pid);
        $tasks = Records::query('SELECT id, title, assignee, deadline, status, progress FROM ka_tasks WHERE project_id = ? ORDER BY deadline IS NULL, deadline', [$pid]);
        $done = count(array_filter($tasks, static fn ($t) => $t['status'] === 'Hoàn thành'));
        $late = array_values(array_filter($tasks, static fn ($t) => $t['status'] !== 'Hoàn thành' && $t['deadline'] && strtotime($t['deadline']) < time()));
        return ['has' => true, 'project' => $project, 'tasks' => $tasks, 'done' => $done, 'total' => count($tasks), 'late' => $late,
            'pct' => (float) ($project['progress'] ?? 0)];
    }

    /** Báo cáo tiến độ từ số liệu thật (không cần AI). */
    public static function facts(array $idea): string
    {
        $p = self::progress($idea);
        if (!$p['has']) {
            return 'Ý tưởng chưa được duyệt triển khai nên chưa có số liệu tiến độ.';
        }
        $names = Users::names();
        $out = '### Tiến độ (số liệu thật lúc ' . date('H:i d/m/Y') . ")\n"
            . '- Dự án "' . $p['project']['name'] . '": ' . num($p['pct']) . '% · trạng thái ' . $p['project']['status'] . "\n"
            . '- Công việc: hoàn thành ' . $p['done'] . '/' . $p['total'] . ', quá hạn ' . count($p['late']) . "\n";
        foreach ($p['late'] as $t) {
            $out .= '  - Quá hạn: ' . $t['title'] . ' (' . ($names[$t['assignee']] ?? 'chưa giao') . ', hạn ' . date('d/m', strtotime($t['deadline'])) . ")\n";
        }
        $by = [];
        foreach ($p['tasks'] as $t) {
            $k = $names[$t['assignee']] ?? 'Chưa giao';
            $by[$k] ??= [0, 0];
            $by[$k][1]++;
            if ($t['status'] === 'Hoàn thành') {
                $by[$k][0]++;
            }
        }
        foreach ($by as $n => [$d, $all]) {
            $out .= '- ' . $n . ': xong ' . $d . '/' . $all . "\n";
        }
        return $out;
    }

    /** Báo cáo + đề xuất tối ưu (KA AI nếu đã kết nối). Chạy nền. */
    public static function runReport(int $id): void
    {
        $idea = Records::find('ideas', $id);
        if (!$idea) {
            return;
        }
        $facts = self::facts($idea);
        $report = $facts;
        $note = null;
        if (Ai::ready()) {
            $plan = self::plan($idea);
            $r = Ai::call(Ai::persona(), Ai::context(), [['role' => 'user', 'content' => "Ý tưởng: {$idea['title']}\nChiến lược đã duyệt:\n{$plan['strategy']}\n\nMục tiêu: " . implode('; ', $plan['objectives'])
                . "\nKPI: " . implode('; ', array_map(static fn ($k) => ($k['name'] ?? '') . ' ' . ($k['target'] ?? ''), $plan['kpis'])) . "\n\n$facts\n\n"
                . 'Hãy viết đánh giá ngắn về tình hình triển khai và 3-5 đề xuất tối ưu cụ thể (ai làm, làm gì, khi nào). Markdown, dưới 350 chữ.']], ['effort' => 'low', 'max_tokens' => 4000, 'timeout' => 120]);
            if ($r['text']) {
                $report .= "\n### Đánh giá & đề xuất tối ưu (KA AI)\n" . $r['text'];
            } else {
                $note = $r['error'];
            }
        }
        self::set($id, ['report' => $report, 'ai_state' => $note ? 'loi' : 'xong', 'ai_note' => $note ? mb_substr('Báo cáo đã cập nhật số liệu, nhưng KA AI lỗi: ' . $note, 0, 480) : null]);
        Records::log('ai', 'ideas', $id, 'Cập nhật báo cáo tiến độ ý tưởng "' . $idea['title'] . '"');
    }

    // ------------------------------------------------------------------ Duyệt & triển khai

    /** Gửi kế hoạch cho CEO duyệt: tạo phiếu phê duyệt. Trả về lỗi hoặc null. */
    public static function submit(int $id): ?string
    {
        $idea = Records::find('ideas', $id);
        $plan = self::plan($idea);
        if (!$plan['tasks']) {
            return 'Kế hoạch chưa có đầu việc nào. Thêm việc (hoặc nhờ KA AI lập kế hoạch) rồi gửi duyệt.';
        }
        $names = Users::names();
        $desc = 'Ý tưởng: ' . $idea['title'] . "\n" . ($plan['strategy'] ? "\nChiến lược:\n" . $plan['strategy'] . "\n" : '')
            . "\nPhân công (" . count($plan['tasks']) . " việc):\n"
            . implode("\n", array_map(static fn ($t) => '- ' . $t['title'] . ' → ' . ($names[$t['assignee']] ?? 'chưa chọn người') . ($t['due'] ? ' · hạn ' . date('d/m/Y', strtotime($t['due'])) : ''), $plan['tasks']))
            . "\n\nXem chi tiết: " . url('y-tuong', ['id' => $id]);
        [$aid, $err] = Records::save('approvals', ['title' => 'Duyệt kế hoạch: ' . $idea['title'], 'kind' => 'Kế hoạch dự án', 'amount' => $idea['budget'],
            'approver' => self::ceo(), 'level' => in_array($idea['priority'], ['Cao', 'Khẩn cấp'], true) ? 'Cao' : 'Bình thường', 'description' => $desc]);
        if ($err) {
            return $err;
        }
        self::set($id, ['status' => 'Chờ CEO duyệt', 'approval_id' => $aid]);
        return null;
    }

    /** Gọi khi một phiếu phê duyệt có quyết định. */
    public static function decided(int $approvalId, string $decision, ?string $note): void
    {
        $idea = Records::query('SELECT * FROM ka_ideas WHERE approval_id = ? LIMIT 1', [$approvalId])[0] ?? null;
        if (!$idea || $idea['status'] !== 'Chờ CEO duyệt') {
            return;
        }
        $link = url('y-tuong', ['id' => $idea['id']]);
        if ($decision === 'Đã duyệt') {
            self::deploy($idea);
            if ($idea['created_by'] && $idea['created_by'] !== Perm::me()['username']) {
                Notify::send($idea['created_by'], 'check', 'CEO đã duyệt kế hoạch "' . $idea['title'] . '". Dự án và công việc đã được tạo.', $link);
            }
        } elseif ($decision === 'Từ chối') {
            self::set((int) $idea['id'], ['status' => 'Cần chỉnh sửa']);
            if ($idea['created_by'] && $idea['created_by'] !== Perm::me()['username']) {
                Notify::send($idea['created_by'], 'shield', 'Kế hoạch "' . $idea['title'] . '" cần chỉnh sửa' . ($note ? ': ' . $note : ''), $link);
            }
        }
    }

    /** Sau khi duyệt: tạo dự án (thư mục), hồ sơ kế hoạch, công việc cho từng người. */
    public static function deploy(array $idea): void
    {
        $plan = self::plan($idea);
        $id = (int) $idea['id'];
        $last = max(array_merge([0], array_map(static fn ($t) => $t['due'] ? strtotime($t['due']) : 0, $plan['tasks'])));
        [$pid, $err] = Records::save('projects', [
            'name' => $idea['title'], 'brand' => $idea['brand'], 'department_id' => $idea['department_id'], 'owner' => $idea['created_by'],
            'start_date' => date('Y-m-d'), 'deadline' => $idea['deadline'] ?: ($last ? date('Y-m-d', $last) : ''), 'progress' => '0', 'status' => 'Đúng tiến độ',
            'budget' => $idea['budget'], 'description' => "Triển khai ý tưởng CEO đã duyệt.\n\n" . ($plan['strategy'] ?: (string) $idea['description']),
        ]);
        if ($err || !$pid) {
            self::set($id, ['ai_note' => 'Không tạo được dự án: ' . $err]);
            return;
        }
        $names = Users::names();
        $doc = '# ' . $idea['title'] . "\n\n" . ($idea['description'] ? "## Ý tưởng\n" . $idea['description'] . "\n\n" : '')
            . ($idea['analysis'] ? "## Phân tích\n" . $idea['analysis'] . "\n\n" : '') . ($plan['strategy'] ? "## Chiến lược\n" . $plan['strategy'] . "\n\n" : '')
            . ($plan['objectives'] ? "## Mục tiêu\n- " . implode("\n- ", $plan['objectives']) . "\n\n" : '')
            . ($plan['kpis'] ? "## KPI\n" . implode("\n", array_map(static fn ($k) => '- ' . ($k['name'] ?? '') . ': ' . ($k['target'] ?? ''), $plan['kpis'])) . "\n\n" : '')
            . ($plan['risks'] ? "## Rủi ro\n- " . implode("\n- ", $plan['risks']) . "\n\n" : '')
            . "## Phân công\n" . implode("\n", array_map(static fn ($t) => '- ' . (!empty($t['phase']) ? '[' . $t['phase'] . '] ' : '') . $t['title'] . ' → ' . ($names[$t['assignee']] ?? 'chưa giao') . ($t['due'] ? ' (hạn ' . date('d/m/Y', strtotime($t['due'])) . ')' : ''), $plan['tasks']));
        Records::save('docs', ['title' => 'Hồ sơ kế hoạch: ' . $idea['title'], 'category' => 'Kế hoạch dự án', 'project_id' => $pid, 'content' => $doc]);
        foreach ($plan['tasks'] as $t) {
            Records::save('tasks', [
                'title' => $t['title'], 'assignee' => $t['assignee'] ?: self::deptHead($t['department_id'] ? (int) $t['department_id'] : null),
                'department_id' => $t['department_id'], 'project_id' => $pid, 'deadline' => $t['due'] ? $t['due'] . ' 17:00' : '',
                'priority' => $t['priority'], 'status' => 'Cần làm', 'progress' => '0',
                'description' => (!empty($t['phase']) ? 'Giai đoạn: ' . $t['phase'] . "\n" : '') . $t['description'],
            ]);
        }
        self::set($id, ['status' => 'Đang triển khai', 'project_id' => $pid]);
        Records::log('trien-khai', 'ideas', $id, 'Triển khai ý tưởng "' . $idea['title'] . '": tạo dự án #' . $pid . ' và ' . count($plan['tasks']) . ' công việc');
    }

    /** Dự án đã xong 100% => ý tưởng chuyển "Hoàn thành". */
    public static function sync(array $idea): array
    {
        if ($idea['status'] === 'Đang triển khai' && $idea['project_id']) {
            $p = Records::find('projects', (int) $idea['project_id']);
            if ($p && ($p['status'] === 'Hoàn thành' || (float) $p['progress'] >= 100)) {
                self::set((int) $idea['id'], ['status' => 'Hoàn thành']);
                $idea['status'] = 'Hoàn thành';
            }
        }
        return $idea;
    }

    /** Markdown rất gọn (tiêu đề, đậm, gạch đầu dòng) => HTML an toàn. */
    public static function md(?string $text): string
    {
        $html = '';
        $inList = false;
        foreach (explode("\n", str_replace("\r", '', (string) $text)) as $line) {
            $t = rtrim($line);
            $isLi = (bool) preg_match('/^\s*[-*•]\s+(.*)$/u', $t, $m);
            if ($inList && !$isLi) {
                $html .= '</ul>';
                $inList = false;
            }
            $inline = static fn (string $s) => preg_replace('/\*\*(.+?)\*\*/u', '<b>$1</b>', e($s));
            if ($isLi) {
                if (!$inList) {
                    $html .= '<ul>';
                    $inList = true;
                }
                $html .= '<li>' . $inline($m[1]) . '</li>';
            } elseif (preg_match('/^#{1,6}\s+(.*)$/u', $t, $m)) {
                $html .= '<h4>' . $inline($m[1]) . '</h4>';
            } elseif ($t !== '') {
                $html .= '<p>' . $inline($t) . '</p>';
            }
        }
        return $html . ($inList ? '</ul>' : '');
    }
}

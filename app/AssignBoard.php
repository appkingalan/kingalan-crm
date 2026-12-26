<?php
declare(strict_types=1);

/** Bảng giao việc trực quan: mỗi nhân viên một ô, kéo thả việc giữa các ô, giao nhanh cho 1 hoặc nhiều người. */
final class AssignBoard
{
    public const MAX_PEOPLE = 20;

    /**
     * Dữ liệu bảng. $projectId = 0: mọi việc đang mở; > 0: chỉ việc của dự án đó.
     * @return array{people:list<array>,none:list<array>,depts:array<int,string>,projects:array}
     */
    public static function data(int $projectId = 0): array
    {
        $rows = Records::rows('tasks', ['where' => "t.status NOT IN ('Hoàn thành', 'Tạm dừng')", 'filters' => $projectId ? ['project_id' => $projectId] : [], 'limit' => 800,
            'order' => "(t.deadline IS NOT NULL AND t.deadline < NOW()) DESC, FIELD(t.priority, 'Khẩn cấp', 'Cao', 'Bình thường', 'Thấp'), t.deadline IS NULL, t.deadline ASC, t.id DESC"]);
        $work = Workload::all();
        $push = WebPush::counts();
        $depts = Records::options('departments');
        $projects = Records::options('projects');
        $seen = self::seen($rows);
        $by = [];
        $none = [];
        $tdef = Records::def('tasks');
        foreach ($rows as $t) {
            $t['_can'] = Perm::canEdit($tdef, $t);
            $t['_project'] = $projects[(int) $t['project_id']] ?? '';
            [$t['_tone'], $t['_state']] = self::state($t, $seen);
            if ((string) $t['assignee'] === '') {
                $none[] = $t;
            } else {
                $by[(string) $t['assignee']][] = $t;
            }
        }
        $people = [];
        foreach (Users::all(true) as $u) {
            $un = (string) $u['username'];
            $people[] = ['username' => $un, 'name' => $u['name'], 'role' => $u['role'], 'dept' => (int) $u['department_id'], 'dept_name' => $depts[(int) $u['department_id']] ?? '',
                'work' => $work[$un] ?? null, 'tasks' => $by[$un] ?? [], 'push' => $push[$un] ?? 0, 'never' => empty($u['last_seen']),
                'online' => $u['last_seen'] && strtotime((string) $u['last_seen']) > time() - 600];
            unset($by[$un]);
        }
        foreach ($by as $list) { // việc của tài khoản đã khoá / đã xoá => cần giao lại
            foreach ($list as $t) {
                $t['_state'] = 'Người cũ: ' . (Users::names()[$t['assignee']] ?? $t['assignee']);
                $none[] = $t;
            }
        }
        // Trong dự án: người đang có việc của dự án lên đầu; còn lại giữ thứ tự theo phòng ban cho dễ tìm
        usort($people, static fn ($a, $b) => [$projectId && !$a['tasks'] ? 1 : 0, $a['dept_name'] === '' ? 1 : 0, $a['dept_name'], $a['name']]
            <=> [$projectId && !$b['tasks'] ? 1 : 0, $b['dept_name'] === '' ? 1 : 0, $b['dept_name'], $b['name']]);
        return ['people' => $people, 'none' => $none, 'depts' => $depts, 'projects' => $projects];
    }

    /** Người nhận đã mở thông báo giao việc chưa. @return array<string, ?string> "username|link" => giờ xem (null = chưa) */
    private static function seen(array $rows): array
    {
        $links = [];
        $users = [];
        foreach ($rows as $t) {
            if ((string) $t['assignee'] !== '') {
                $links[] = url('ql', ['e' => 'tasks', 'id' => $t['id']]);
                $users[(string) $t['assignee']] = 1;
            }
        }
        if (!$links) {
            return [];
        }
        $out = [];
        foreach (Records::query("SELECT username, link, MAX(read_at) r FROM ka_notifications WHERE icon = 'assign' AND username IN (" . implode(',', array_fill(0, count($users), '?')) . ')
                AND link IN (' . implode(',', array_fill(0, count($links), '?')) . ') GROUP BY username, link', [...array_map('strval', array_keys($users)), ...$links]) as $r) {
            $out[$r['username'] . '|' . $r['link']] = $r['r'];
        }
        return $out;
    }

    /** @return array{0:string,1:string} [màu, chữ] */
    private static function state(array $t, array $seen): array
    {
        if ($t['status'] !== 'Cần làm') {
            return [$t['status'] === 'Chờ duyệt' ? 'gold' : 'info', (string) $t['status']];
        }
        $k = $t['assignee'] . '|' . url('ql', ['e' => 'tasks', 'id' => $t['id']]);
        if (!array_key_exists($k, $seen)) {
            return ['mute', 'Cần làm'];
        }
        return $seen[$k] ? ['ok', 'Đã xem ' . date(date('Y-m-d') === substr($seen[$k], 0, 10) ? 'H:i' : 'd/m', strtotime($seen[$k]))] : ['mute', 'Chưa xem'];
    }

    /** Giao 1 việc cho nhiều người: mỗi người một việc riêng. @return array{0:list<string>,1:?string} [tên người đã giao, lỗi] */
    public static function assign(array $in): array
    {
        $to = array_values(array_unique(array_filter(array_map('strval', (array) ($in['nguoi'] ?? [])))));
        $active = array_column(Users::all(true), null, 'username');
        $title = trim((string) ($in['title'] ?? ''));
        $dl = (string) ($in['deadline'] ?? '');
        if ($title === '') {
            return [[], 'Ghi tên công việc trước đã.'];
        }
        if (!$to) {
            return [[], 'Chọn ít nhất 1 người nhận việc.'];
        }
        if (count($to) > self::MAX_PEOPLE) {
            return [[], 'Mỗi lần giao tối đa ' . self::MAX_PEOPLE . ' người.'];
        }
        foreach ($to as $u) {
            if (!isset($active[$u])) {
                return [[], 'Có người nhận không còn hoạt động, tải lại trang rồi chọn lại.'];
            }
        }
        if ($dl !== '' && (($ts = strtotime($dl)) === false || $ts < time())) {
            return [[], 'Hạn hoàn thành đã qua, chọn lại ngày giờ.'];
        }
        $pid = (int) ($in['project_id'] ?? 0);
        if ($pid && !Records::find('projects', $pid)) {
            return [[], 'Không tìm thấy dự án đã chọn.'];
        }
        $done = [];
        foreach ($to as $u) {
            [, $err] = Records::save('tasks', ['title' => $title, 'assignee' => $u, 'department_id' => (string) ($active[$u]['department_id'] ?? ''), 'project_id' => $pid ? (string) $pid : '',
                'phase' => $pid ? (string) ($in['phase'] ?? '') : '', 'deadline' => $dl, 'priority' => (string) ($in['priority'] ?? 'Bình thường'), 'repeat' => 'Không lặp',
                'status' => 'Cần làm', 'progress' => '0', 'description' => (string) ($in['description'] ?? '')]);
            if ($err !== null) {
                return [$done, $err];
            }
            $done[] = $active[$u]['name'];
        }
        return [$done, null];
    }

    /** Chuyển việc sang người khác (kéo thả). Trả lỗi hoặc null. */
    public static function move(int $id, string $to): ?string
    {
        $t = Records::find('tasks', $id);
        if (!$t) {
            return 'Không tìm thấy công việc (có thể đã bị xoá).';
        }
        if (!Perm::canEdit(Records::def('tasks'), $t)) {
            return 'Chỉ người giao, người đang làm hoặc quản lý chuyển được việc này.';
        }
        $names = array_column(Users::all(true), 'name', 'username');
        if (!isset($names[$to])) {
            return 'Người nhận không còn hoạt động.';
        }
        $old = (string) $t['assignee'];
        if ($old === $to) {
            return null;
        }
        $err = Records::setField('tasks', $id, 'assignee', $to, 'bảng giao việc');
        if ($err === null && $old !== '' && $old !== Perm::me()['username']) {
            Notify::send($old, 'tasks', Perm::me()['name'] . ' đã chuyển việc "' . $t['title'] . '" của bạn sang ' . $names[$to] . '.', url('ql', ['e' => 'tasks', 'id' => $id]));
        }
        return $err;
    }

    /** Người nhận bấm "Nhận việc" trên thông báo. Trả lỗi hoặc null. */
    public static function accept(int $id): ?string
    {
        $t = Records::find('tasks', $id);
        if (!$t || $t['assignee'] !== Perm::me()['username']) {
            return 'Việc này không còn giao cho bạn.';
        }
        Notify::seen(url('ql', ['e' => 'tasks', 'id' => $id]));
        return $t['status'] === 'Cần làm' ? Records::setField('tasks', $id, 'status', 'Đang làm', 'nhận việc') : null;
    }
}

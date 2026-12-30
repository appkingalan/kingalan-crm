<?php
declare(strict_types=1);

/**
 * Nhân viên tự điền KPI / khối lượng việc theo ngày, tuần, tháng; làm xong gửi báo cáo (chữ, hình, tệp) rồi bấm Hoàn thành; lead duyệt.
 * Việc được giao (ka_tasks): người làm bấm Hoàn thành là việc "Hoàn thành" ngay, đồng thời tạo 1 báo cáo chờ xem; lead hoặc anh Hoàng bấm OK, hoặc Cần làm lại => việc về "Đang làm".
 *
 * ka_work_plans   = từng dòng KPI của một người trong một kỳ.
 * ka_work_results = từng lần gửi báo cáo (giữ lại cả lần bị yêu cầu làm lại). kind 'kpi' => ref_id là ka_work_plans.id, 'task' => ka_tasks.id.
 * Trạng thái dòng KPI: dang (đang làm), cho (chờ duyệt), lai (làm lại), duyet (đã duyệt). Báo cáo có thêm rut (người gửi rút lại).
 *
 * Lead của một người = quản lý trực tiếp (hồ sơ nhân sự) + trưởng phòng; quản lý / quản trị duyệt được của mọi người.
 */
final class WorkKpi
{
    public const PERIODS = ['ngay' => 'Ngày', 'tuan' => 'Tuần', 'thang' => 'Tháng'];
    public const STATES = ['dang' => ['info', 'Đang làm'], 'cho' => ['gold', 'Đã xong, chờ xem'], 'lai' => ['bad', 'Cần làm lại'], 'duyet' => ['ok', 'Đã OK'], 'rut' => ['mute', 'Đã rút lại']];
    public const MAX_LINES = 40;
    public const MAX_FILES = 10;

    /** Đang gửi / duyệt báo cáo: Hooks không gửi thêm thông báo "cập nhật việc" (ở đây đã gửi tin riêng, đủ nội dung). */
    public static bool $busy = false;

    private static ?array $people = null;

    // ================= Kỳ =================

    /** Ngày đầu kỳ chứa $day. */
    public static function start(string $period, string $day): string
    {
        return match ($period) {
            'tuan' => Scorecard::monday($day),
            'thang' => substr($day, 0, 7) . '-01',
            default => $day,
        };
    }

    public static function shift(string $period, string $start, int $n): string
    {
        return date('Y-m-d', strtotime(sprintf('%s %+d %s', $start, $n, ['ngay' => 'day', 'tuan' => 'week', 'thang' => 'month'][$period])));
    }

    public static function label(string $period, string $start): string
    {
        $t = strtotime($start);
        return match ($period) {
            'tuan' => 'Tuần ' . date('d/m', $t) . ' – ' . date('d/m/Y', strtotime('+6 day', $t)),
            'thang' => 'Tháng ' . date('m/Y', $t),
            default => ($start === date('Y-m-d') ? 'Hôm nay, ' : ($start === date('Y-m-d', strtotime('-1 day')) ? 'Hôm qua, ' : vn_weekday($t) . ', ')) . date('d/m/Y', $t),
        };
    }

    /** Kỳ hợp lệ lấy từ dữ liệu gửi lên. @return array{string,string} */
    public static function period(mixed $kind, mixed $day): array
    {
        $kind = is_string($kind) && isset(self::PERIODS[$kind]) ? $kind : 'ngay';
        $day = valid_date($day) && abs(strtotime((string) $day) - time()) < 400 * 86400 ? (string) $day : date('Y-m-d');
        return [$kind, self::start($kind, $day)];
    }

    // ================= Ai là lead của ai =================

    /** @return array{leads:array<string,list<string>>, users:array<string,array>} */
    private static function people(): array
    {
        if (self::$people !== null) {
            return self::$people;
        }
        $users = array_column(Users::all(true), null, 'username');
        $emp = [];
        $byId = [];
        foreach (Records::query("SELECT id, username, department_id, manager_id FROM ka_employees WHERE status IS NULL OR status <> 'Nghỉ việc'") as $e) {
            $byId[(int) $e['id']] = $e;
            if ((string) $e['username'] !== '') {
                $emp[(string) $e['username']] = $e;
            }
        }
        $dep = array_column(Records::query('SELECT id, parent_id, head, head_employee_id FROM ka_departments'), null, 'id');
        $leads = [];
        foreach ($users as $un => $u) {
            $un = (string) $un;
            $l = [(string) ($byId[(int) ($emp[$un]['manager_id'] ?? 0)]['username'] ?? '')];
            // Trưởng phòng; chính người đó là trưởng phòng (hoặc phòng chưa có trưởng phòng) thì lên phòng cấp trên
            $d = (int) ($u['department_id'] ?: ($emp[$un]['department_id'] ?? 0));
            for ($i = 0; $d && isset($dep[$d]) && $i < 6; $i++, $d = (int) $dep[$d]['parent_id']) {
                $h = array_filter([(string) $dep[$d]['head'], (string) ($byId[(int) $dep[$d]['head_employee_id']]['username'] ?? '')], static fn ($x) => $x !== '' && isset($users[$x]));
                if ($h && !in_array($un, $h, true)) {
                    array_push($l, ...$h);
                    break;
                }
            }
            $leads[$un] = array_values(array_unique(array_filter($l, static fn ($x) => $x !== '' && $x !== $un && isset($users[$x]))));
        }
        return self::$people = ['leads' => $leads, 'users' => $users];
    }

    public static function reset(): void
    {
        self::$people = null;
    }

    /** Tài khoản lead của một người (không tính quản trị). @return list<string> */
    public static function leadsOf(string $username): array
    {
        return self::people()['leads'][$username] ?? [];
    }

    /** Những người mình xem và duyệt được (không gồm chính mình). @return array<string, array> username => dòng bảng users */
    public static function team(): array
    {
        $me = (string) Perm::me()['username'];
        $p = self::people();
        return array_filter($p['users'], static fn ($u) => $u['username'] !== $me && (Perm::isManager() || in_array($me, $p['leads'][$u['username']] ?? [], true)));
    }

    /** Mình duyệt được kết quả của người này không. $task: thêm người giao việc và người phụ trách dự án. */
    public static function canReview(string $owner, ?array $task = null): bool
    {
        $me = (string) Perm::me()['username'];
        if ($me === '') {
            return false;
        }
        if ($owner === $me) {
            return Perm::isAdmin(); // không ai tự duyệt cho mình, trừ CEO / quản trị (không có cấp trên trong CRM)
        }
        return Perm::isManager() || in_array($me, self::leadsOf($owner), true) || ($task !== null && in_array($me, self::taskBosses($task), true));
    }

    /** @return list<string> người giao việc + người phụ trách dự án của việc */
    private static function taskBosses(array $t): array
    {
        $own = $t['project_id'] ? (string) (Records::query('SELECT owner FROM ka_projects WHERE id = ?', [(int) $t['project_id']])[0]['owner'] ?? '') : '';
        return array_values(array_filter([(string) ($t['created_by'] ?? ''), $own], static fn ($x) => $x !== '' && $x !== $t['assignee']));
    }

    /**
     * Người làm vừa tự bấm Hoàn thành việc của mình (ở bất kỳ chỗ nào trong CRM): việc xong ngay, lead và anh Hoàng nhận thông tin để bấm OK / Cần làm lại.
     * Quản trị thì không cần ai xem lại.
     */
    public static function selfDone(array $old, array $new): bool
    {
        $me = (string) Perm::me()['username'];
        return $old['status'] !== 'Hoàn thành' && $new['status'] === 'Hoàn thành' && $me !== '' && $new['assignee'] === $me && !Perm::isAdmin() && isset(self::people()['users'][$me]);
    }

    // ================= Đọc =================

    public static function plan(int $id): ?array
    {
        return Records::query('SELECT * FROM ka_work_plans WHERE id = ?', [$id])[0] ?? null;
    }

    /** Dòng KPI của nhiều người trong một kỳ. @param list<string> $users @return array<string, list<array>> */
    public static function plans(array $users, string $period, string $start): array
    {
        $out = [];
        if ($users) {
            foreach (Records::query('SELECT * FROM ka_work_plans WHERE period = ? AND start = ? AND username IN (' . implode(',', array_fill(0, count($users), '?')) . ') ORDER BY id', [$period, $start, ...array_map('strval', $users)]) as $r) {
                $out[(string) $r['username']][] = $r;
            }
        }
        return $out;
    }

    /** % đạt của một dòng: theo số nếu có chỉ tiêu, không thì xong / chưa xong. */
    public static function pct(array $p): float
    {
        if ((float) $p['target'] > 0) {
            return 100 * (float) $p['actual'] / (float) $p['target'];
        }
        return $p['status'] === 'duyet' ? 100.0 : 0.0;
    }

    /** Báo cáo của các dòng, mới nhất trước (bỏ bản đã rút). @param list<int> $refs @return array<int, list<array>> */
    public static function results(string $kind, array $refs): array
    {
        $out = [];
        if ($refs) {
            foreach (Records::query("SELECT * FROM ka_work_results WHERE kind = ? AND status <> 'rut' AND ref_id IN (" . implode(',', array_map('intval', $refs)) . ') ORDER BY id DESC', [$kind]) as $r) {
                $r['files'] = json_decode((string) $r['files'], true) ?: [];
                $out[(int) $r['ref_id']][] = $r;
            }
        }
        return $out;
    }

    /** Việc được giao đang mở của mình. @return list<array> */
    public static function myTasks(): array
    {
        return Records::query("SELECT * FROM ka_tasks WHERE assignee = ? AND (status NOT IN ('Hoàn thành', 'Tạm dừng')
            OR (status = 'Hoàn thành' AND id IN (SELECT ref_id FROM ka_work_results WHERE kind = 'task' AND status = 'cho' AND username = ?)))
            ORDER BY status IN ('Chờ duyệt', 'Hoàn thành'), deadline IS NULL, deadline, id DESC LIMIT 60", [(string) Perm::me()['username'], (string) Perm::me()['username']]);
    }

    /** Mọi thứ đang chờ mình duyệt, gửi trước đứng trước. @return list<array{kind:string, id:int, user:string, title:string, sub:string, target:?string, pct:?float, at:string, report:?array}> */
    public static function queue(): array
    {
        $out = [];
        $plans = array_filter(Records::query("SELECT * FROM ka_work_plans WHERE status = 'cho' ORDER BY updated_at LIMIT 500"), static fn ($p) => self::canReview((string) $p['username']));
        $res = self::results('kpi', array_column($plans, 'id'));
        foreach ($plans as $p) {
            $r = $res[(int) $p['id']][0] ?? null;
            $out[] = ['kind' => 'kpi', 'id' => (int) $p['id'], 'user' => (string) $p['username'], 'title' => (string) $p['title'], 'sub' => 'KPI ' . mb_strtolower(self::PERIODS[$p['period']]) . ' · ' . self::label($p['period'], $p['start']),
                'target' => self::amount($p), 'pct' => (float) $p['target'] > 0 ? self::pct($p) : null, 'at' => (string) ($r['created_at'] ?? $p['updated_at']), 'report' => $r];
        }
        $me = (string) Perm::me()['username'];
        $tasks = array_filter(Records::query("SELECT * FROM ka_tasks WHERE assignee IS NOT NULL AND assignee <> ''
            AND (status = 'Chờ duyệt' OR (status = 'Hoàn thành' AND id IN (SELECT ref_id FROM ka_work_results WHERE kind = 'task' AND status = 'cho'))) ORDER BY updated_at LIMIT 500"), static fn ($t) => $t['assignee'] !== $me && self::canReview((string) $t['assignee'], $t));
        $res = self::results('task', array_column($tasks, 'id'));
        $pj = $tasks ? Records::options('projects') : [];
        foreach ($tasks as $t) {
            $r = $res[(int) $t['id']][0] ?? null;
            $r = $r && $r['status'] === 'cho' ? $r : null;
            $out[] = ['kind' => 'task', 'id' => (int) $t['id'], 'user' => (string) $t['assignee'], 'title' => (string) $t['title'], 'sub' => 'Việc được giao' . (isset($pj[(int) $t['project_id']]) ? ' · ' . $pj[(int) $t['project_id']] : '')
                . ($t['deadline'] ? ' · hạn ' . date('d/m H:i', strtotime((string) $t['deadline'])) : ''), 'target' => null, 'pct' => null, 'at' => (string) ($r['created_at'] ?? $t['updated_at']), 'report' => $r];
        }
        usort($out, static fn ($a, $b) => $a['at'] <=> $b['at']);
        return $out;
    }

    /** "12 / 20 video" hoặc "" khi dòng không có chỉ tiêu số. */
    public static function amount(array $p): string
    {
        $u = (string) $p['unit'] !== '' ? ' ' . $p['unit'] : '';
        return (float) $p['target'] > 0 ? self::n((float) $p['actual']) . ' / ' . self::n((float) $p['target']) . $u : '';
    }

    public static function n(float $v): string
    {
        return num($v, abs($v - round($v)) < 0.005 ? 0 : 2);
    }

    // ================= Nhân viên điền =================

    /** @return array{title:string,target:?float,unit:string,note:string}|string dữ liệu sạch hoặc lỗi */
    private static function input(array $in): array|string
    {
        $s = static fn (string $k, int $max): string => mb_substr(trim(is_string($in[$k] ?? null) ? $in[$k] : ''), 0, $max);
        $title = $s('title', 190);
        if ($title === '') {
            return 'Ghi nội dung công việc hoặc chỉ tiêu trước đã.';
        }
        $raw = $s('target', 30);
        $target = $raw === '' ? null : vn_number($raw);
        if ($raw !== '' && ($target === null || $target < 0 || $target > 1e12)) {
            return 'Chỉ tiêu phải là số, bạn đang nhập: ' . $raw;
        }
        return ['title' => $title, 'target' => $target, 'unit' => $s('unit', 40), 'note' => $s('note', 500)];
    }

    /** Thêm 1 dòng KPI cho chính mình. @return array{0:int,1:?string} */
    public static function add(string $period, string $start, array $in): array
    {
        $me = (string) Perm::me()['username'];
        $d = self::input($in);
        if (is_string($d)) {
            return [0, $d];
        }
        if ((int) Records::scalar('SELECT COUNT(*) FROM ka_work_plans WHERE username = ? AND period = ? AND start = ?', [$me, $period, $start]) >= self::MAX_LINES) {
            return [0, 'Mỗi kỳ tối đa ' . self::MAX_LINES . ' dòng.'];
        }
        Records::pdo()->prepare('INSERT INTO ka_work_plans (username, period, start, title, target, unit, note) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$me, $period, $start, $d['title'], $d['target'], $d['unit'], $d['note']]);
        $id = (int) Records::pdo()->lastInsertId();
        Records::log('tao', 'kpi-tu-dien', $id, 'Điền KPI ' . self::label($period, $start) . ': "' . $d['title'] . '"' . ($d['target'] ? ', chỉ tiêu ' . self::n($d['target']) . ' ' . $d['unit'] : ''));
        return [$id, null];
    }

    /** Dòng của mình còn sửa được (chưa gửi duyệt / chưa duyệt). */
    private static function mine(int $id): array|string
    {
        $p = self::plan($id);
        if (!$p || $p['username'] !== Perm::me()['username']) {
            return 'Không tìm thấy dòng KPI này của bạn.';
        }
        return match ($p['status']) {
            'cho' => 'Dòng này đang chờ xem. Bấm "Rút lại" trước rồi sửa.',
            'duyet' => 'Dòng này đã được OK nên không sửa được nữa.',
            default => $p,
        };
    }

    public static function edit(int $id, array $in): ?string
    {
        $p = self::mine($id);
        $d = is_string($p) ? $p : self::input($in);
        if (is_string($d)) {
            return $d;
        }
        Records::pdo()->prepare('UPDATE ka_work_plans SET title = ?, target = ?, unit = ?, note = ? WHERE id = ?')->execute([$d['title'], $d['target'], $d['unit'], $d['note'], $id]);
        Records::log('sua', 'kpi-tu-dien', $id, 'Sửa KPI "' . $p['title'] . '"' . ($p['title'] !== $d['title'] ? ' → "' . $d['title'] . '"' : '')
            . ((float) $p['target'] !== (float) $d['target'] ? ', chỉ tiêu ' . self::n((float) $p['target']) . ' → ' . self::n((float) $d['target']) : ''));
        return null;
    }

    /** Cập nhật số đã làm được trong kỳ. */
    public static function progress(int $id, string $raw): ?string
    {
        $p = self::mine($id);
        if (is_string($p)) {
            return $p;
        }
        $v = trim($raw) === '' ? 0.0 : vn_number($raw);
        if ($v === null || $v < 0 || $v > 1e12) {
            return 'Số đã làm phải là số.';
        }
        Records::pdo()->prepare('UPDATE ka_work_plans SET actual = ? WHERE id = ?')->execute([$v, $id]);
        return null;
    }

    public static function remove(int $id): ?string
    {
        $p = self::mine($id);
        if (is_string($p)) {
            return $p;
        }
        if (self::results('kpi', [$id])) {
            return 'Dòng này đã từng gửi báo cáo nên không xoá được, hãy sửa rồi gửi lại.';
        }
        Records::pdo()->prepare('DELETE FROM ka_work_plans WHERE id = ?')->execute([$id]);
        Records::log('xoa', 'kpi-tu-dien', $id, 'Xoá KPI "' . $p['title'] . '" ' . self::label($p['period'], $p['start']) . ((float) $p['target'] > 0 ? ' (' . self::amount($p) . ')' : ''));
        return null;
    }

    /** Kỳ gần nhất trước đó mà mình đã điền, để chép sang. */
    public static function lastFilled(string $period, string $start): ?string
    {
        return Records::query('SELECT MAX(start) s FROM ka_work_plans WHERE username = ? AND period = ? AND start < ?', [(string) Perm::me()['username'], $period, $start])[0]['s'] ?? null;
    }

    /** Chép các dòng của kỳ gần nhất sang kỳ này (bỏ dòng đã có, số đã làm về 0). @return array{0:int,1:?string} */
    public static function copyLast(string $period, string $start): array
    {
        $me = (string) Perm::me()['username'];
        $from = self::lastFilled($period, $start);
        if ($from === null) {
            return [0, 'Chưa có kỳ nào trước đó để chép.'];
        }
        $have = array_column(self::plans([$me], $period, $start)[$me] ?? [], 'title');
        $n = 0;
        foreach (self::plans([$me], $period, $from)[$me] ?? [] as $p) {
            if (in_array($p['title'], $have, true)) {
                continue;
            }
            [, $err] = self::add($period, $start, ['title' => $p['title'], 'target' => $p['target'] !== null ? str_replace('.', ',', (string) (float) $p['target']) : '', 'unit' => $p['unit'], 'note' => $p['note']]);
            if ($err !== null) {
                return [$n, $err];
            }
            $n++;
        }
        return [$n, $n ? null : 'Các dòng của kỳ trước đã có đủ ở kỳ này.'];
    }

    // ================= Báo cáo kết quả =================

    /** Tổng dung lượng tối đa của một lần gửi (byte), theo giới hạn máy chủ. */
    public static function maxTotal(): int
    {
        $v = trim((string) ini_get('post_max_size'));
        $n = (int) $v * (['k' => 1024, 'm' => 1048576, 'g' => 1073741824][strtolower(substr($v, -1))] ?? 1);
        return $n > 0 ? max(1048576, $n - 100000) : 250 * 1048576;
    }

    /** $_FILES['files'] nhiều tệp => danh sách từng tệp. @return list<array> */
    public static function uploads(array $f): array
    {
        $out = [];
        foreach ((array) ($f['name'] ?? []) as $i => $n) {
            if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $out[] = ['name' => (string) $n, 'tmp_name' => (string) $f['tmp_name'][$i], 'size' => (int) $f['size'][$i], 'error' => (int) $f['error'][$i]];
            }
        }
        return $out;
    }

    /** Người làm bấm "Hoàn thành": lưu báo cáo, chuyển chờ duyệt, báo lead. Trả lỗi hoặc null. */
    public static function submit(string $kind, int $id, string $body, string $actual, array $files): ?string
    {
        $me = Perm::me();
        $un = (string) $me['username'];
        $body = mb_substr(trim($body), 0, 5000);
        $task = null;
        $p = null;
        $v = null;
        if ($kind === 'task') {
            $task = Records::find('tasks', $id);
            if (!$task || $task['assignee'] !== $un) {
                return 'Chỉ người được giao việc này mới gửi báo cáo kết quả.';
            }
            if ($task['status'] === 'Hoàn thành' || self::pending('task', $id)) {
                return 'Việc này đã hoàn thành rồi.';
            }
        } else {
            $p = self::mine($id);
            if (is_string($p)) {
                return $p;
            }
            $v = trim($actual) === '' ? (float) $p['actual'] : vn_number($actual);
            if ($v === null || $v < 0 || $v > 1e12) {
                return 'Kết quả đạt được phải là số.';
            }
        }
        if (count($files) > self::MAX_FILES) {
            return 'Mỗi báo cáo tối đa ' . self::MAX_FILES . ' tệp.';
        }
        $saved = [];
        $undo = static function () use (&$saved): void {
            foreach ($saved as $s) {
                @unlink(Records::uploadDir() . '/' . $s['f']);
            }
        };
        foreach ($files as $f) {
            $r = $f['error'] === UPLOAD_ERR_OK ? Records::storeUpload('work_results', $f) : '!Tệp quá lớn hoặc tải lên bị gián đoạn.';
            if (str_starts_with($r, '!')) {
                $undo();
                return $f['name'] . ': ' . substr($r, 1);
            }
            $saved[] = ['f' => $r, 'n' => mb_substr($f['name'], -120), 's' => $f['size']];
        }
        $title = (string) ($task['title'] ?? $p['title']);
        $self = self::canReview($un, $task);
        $pdo = Records::pdo();
        if ($p) { // giành quyền gửi trước: bấm 2 lần / 2 máy cùng lúc chỉ có 1 báo cáo
            $st = $pdo->prepare("UPDATE ka_work_plans SET status = 'cho', actual = ? WHERE id = ? AND status IN ('dang', 'lai')");
            $st->execute([$v, $id]);
            if (!$st->rowCount()) {
                $undo();
                return 'Báo cáo của dòng này vừa được gửi rồi.';
            }
        }
        $pdo->prepare("INSERT INTO ka_work_results (kind, ref_id, username, body, actual, files, status) VALUES (?, ?, ?, ?, ?, ?, 'cho')")
            ->execute([$p ? 'kpi' : 'task', $id, $un, $body, $v, json_encode($saved, JSON_UNESCAPED_UNICODE)]);
        $rid = (int) $pdo->lastInsertId();
        if ($task && ($err = self::taskStatus($id, 'Hoàn thành', 'người làm hoàn thành', 100)) !== null) {
            $pdo->prepare('DELETE FROM ka_work_results WHERE id = ?')->execute([$rid]);
            $undo();
            return $err;
        }
        Records::log('sua', $p ? 'kpi-tu-dien' : 'tasks', $id, 'Gửi báo cáo kết quả "' . $title . '"' . ($saved ? ' kèm ' . count($saved) . ' tệp' : ''));
        if ($self) { // CEO / quản trị: không có cấp trên để chờ
            return self::decide($p ? 'kpi' : 'task', $id, true, '');
        }
        self::tell($title . '"' . ($p && (float) $p['target'] > 0 ? ' (' . self::amount(['actual' => $v] + $p) . ')' : ''), $task);
        return null;
    }

    /** Người làm bấm Hoàn thành ở chỗ khác (ô tick, thẻ kéo, biểu mẫu, các bước): tạo báo cáo trống để lead / anh Hoàng xem. Gọi từ Hooks. */
    public static function autoReport(array $task): void
    {
        if (self::pending('task', (int) $task['id'])) {
            return;
        }
        Records::pdo()->prepare("INSERT INTO ka_work_results (kind, ref_id, username, body, files, status) VALUES ('task', ?, ?, '', '[]', 'cho')")->execute([(int) $task['id'], (string) $task['assignee']]);
        self::tell($task['title'] . '"', $task);
    }

    /** Báo lead (và người giao việc) từng tin; anh Hoàng nhận 1 tin gộp, chưa đọc thì chỉ cập nhật chứ không kêu thêm. */
    private static function tell(string $what, ?array $task): void
    {
        $me = Perm::me();
        $un = (string) $me['username'];
        $active = self::people()['users'];
        $owner = RevLock::owner();
        $link = url('du-an', ['kt' => 'duyet']) . '#kpi';
        $to = array_values(array_unique(array_filter([...self::leadsOf($un), ...($task ? self::taskBosses($task) : [])], static fn ($u) => $u !== $un && $u !== $owner && isset($active[$u]))));
        foreach ($to as $u) {
            Notify::send((string) $u, 'check', $me['name'] . ' đã hoàn thành "' . $what . ', mời bạn xem và bấm OK hoặc Cần làm lại.', $link);
        }
        if ($owner !== '' && $owner !== $un && !Notify::$mute) {
            $n = (int) Records::scalar("SELECT COUNT(*) FROM ka_work_results WHERE status = 'cho'");
            $body = $me['name'] . ' đã hoàn thành "' . $what . '.' . ($n > 1 ? ' Có ' . $n . ' kết quả đang chờ xem.' : ' Mời anh xem.');
            $old = (int) (Records::query("SELECT id FROM ka_notifications WHERE username = ? AND link = ? AND read_at IS NULL ORDER BY id DESC LIMIT 1", [$owner, $link])[0]['id'] ?? 0);
            if ($old) {
                Records::pdo()->prepare('UPDATE ka_notifications SET body = ?, created_at = NOW() WHERE id = ?')->execute([mb_substr($body, 0, 500), $old]);
            } else {
                Notify::send($owner, 'check', $body, $link);
            }
        }
    }

    /** Số lần đã gửi báo cáo (tính cả lần rút lại). */
    public static function reports(string $kind, int $id): int
    {
        return (int) Records::scalar('SELECT COUNT(*) FROM ka_work_results WHERE kind = ? AND ref_id = ?', [$kind, $id]);
    }

    private static function pending(string $kind, int $id): ?array
    {
        return Records::query("SELECT * FROM ka_work_results WHERE kind = ? AND ref_id = ? AND status = 'cho' ORDER BY id DESC LIMIT 1", [$kind, $id])[0] ?? null;
    }

    /** Đổi trạng thái việc mà không gửi thông báo mặc định. */
    private static function taskStatus(int $id, string $to, string $why, int $progress): ?string
    {
        self::$busy = true;
        try {
            Records::pdo()->prepare('UPDATE ka_tasks SET progress = ? WHERE id = ?')->execute([$progress, $id]); // trước khi đổi trạng thái để tiến độ dự án tính đúng
            return Records::setField('tasks', $id, 'status', $to, $why);
        } finally {
            self::$busy = false;
        }
    }

    /** Người gửi rút báo cáo đang chờ để sửa. */
    public static function withdraw(string $kind, int $id): ?string
    {
        $r = self::pending($kind, $id);
        if (!$r || $r['username'] !== Perm::me()['username']) {
            return 'Không có báo cáo nào của bạn đang chờ xem ở đây (có thể vừa được OK).';
        }
        $st = Records::pdo()->prepare("UPDATE ka_work_results SET status = 'rut' WHERE id = ? AND status = 'cho'");
        $st->execute([$r['id']]);
        if (!$st->rowCount()) {
            return 'Báo cáo vừa được OK, tải lại trang để xem.';
        }
        if ($kind === 'kpi') {
            Records::pdo()->prepare("UPDATE ka_work_plans SET status = 'dang' WHERE id = ? AND status = 'cho'")->execute([$id]);
        } elseif ($err = self::taskStatus($id, 'Đang làm', 'rút lại báo cáo', 90)) {
            return $err;
        }
        Records::log('sua', $kind === 'kpi' ? 'kpi-tu-dien' : 'tasks', $id, 'Rút lại báo cáo kết quả');
        return null;
    }

    /** Lead hoặc quản lý bấm OK / Cần làm lại. Trả lỗi hoặc null. */
    public static function decide(string $kind, int $id, bool $ok, string $note): ?string
    {
        $me = Perm::me();
        $note = mb_substr(trim($note), 0, 500);
        $x = $kind === 'task' ? Records::find('tasks', $id) : self::plan($id);
        $owner = (string) ($x[$kind === 'task' ? 'assignee' : 'username'] ?? '');
        if (!$x || !self::canReview($owner, $kind === 'task' ? $x : null)) {
            return 'Bạn không phải người duyệt của mục này.';
        }
        if ($kind === 'task' ? $x['status'] !== 'Chờ duyệt' && !($x['status'] === 'Hoàn thành' && self::pending('task', $id)) : $x['status'] !== 'cho') {
            return 'Mục này không còn chờ xem (người khác vừa xử lý hoặc người gửi đã rút lại).';
        }
        $pdo = Records::pdo();
        if ($kind === 'kpi') {
            $st = $pdo->prepare("UPDATE ka_work_plans SET status = ? WHERE id = ? AND status = 'cho'");
            $st->execute([$ok ? 'duyet' : 'lai', $id]);
            if (!$st->rowCount()) {
                return 'Mục này vừa được người khác xử lý.';
            }
        } elseif ($err = self::taskStatus($id, $ok ? 'Hoàn thành' : 'Đang làm', $ok ? 'OK kết quả' : 'cần làm lại', $ok ? 100 : 90)) {
            return $err;
        }
        $pdo->prepare("UPDATE ka_work_results SET status = ?, reviewer = ?, note = ?, decided_at = ? WHERE kind = ? AND ref_id = ? AND status = 'cho'")
            ->execute([$ok ? 'duyet' : 'lai', $me['username'], $note, date('Y-m-d H:i:s'), $kind, $id]);
        Records::log('sua', $kind === 'kpi' ? 'kpi-tu-dien' : 'tasks', $id, ($ok ? 'OK' : 'Yêu cầu làm lại') . ' kết quả "' . $x['title'] . '" của ' . (Users::names()[$owner] ?? $owner) . ($note !== '' ? ': ' . $note : ''));
        if ($owner !== $me['username']) {
            Notify::send($owner, $ok ? 'check' : 'flag', $me['name'] . ($ok ? ' đã OK "' : ' báo cần làm lại "') . $x['title'] . '"' . ($note !== '' ? ': ' . $note : ($ok ? '. Cảm ơn bạn!' : '')),
                $kind === 'task' ? url('ql', ['e' => 'tasks', 'id' => $id]) : url('du-an', ['kt' => 'toi', 'ky' => $x['period'], 'ngay' => $x['start']]) . '#kpi');
        }
        return null;
    }

    /** Việc đổi trạng thái ở chỗ khác (biểu mẫu, kéo thẻ) khi báo cáo còn chờ xem => báo cáo đóng theo. Gọi từ Hooks. */
    public static function taskChanged(array $old, array $new): void
    {
        if (self::$busy || $old['status'] === $new['status'] || $new['status'] === 'Chờ duyệt') {
            return;
        }
        $me = (string) Perm::me()['username'];
        $mine = $new['assignee'] === $me;
        if ($new['status'] === 'Hoàn thành' && $mine && !Perm::isAdmin()) {
            return; // tự bấm hoàn thành: báo cáo vẫn chờ người khác xem
        }
        $to = $new['status'] === 'Hoàn thành' ? 'duyet' : ($mine ? 'rut' : 'lai');
        Records::pdo()->prepare("UPDATE ka_work_results SET status = ?, reviewer = ?, decided_at = ? WHERE kind = 'task' AND ref_id = ? AND status = 'cho'")
            ->execute([$to, $me, date('Y-m-d H:i:s'), (int) $new['id']]);
    }

    /** Đường dẫn tệp đính kèm nếu mình được xem: người gửi, lead, quản lý, người giao việc. */
    public static function file(int $rid, int $i): ?string
    {
        $r = Records::query('SELECT * FROM ka_work_results WHERE id = ?', [$rid])[0] ?? null;
        $f = $r ? (json_decode((string) $r['files'], true)[$i]['f'] ?? null) : null;
        if (!$f || !self::sees($r)) {
            return null;
        }
        $base = realpath(Records::uploadDir());
        $path = realpath(Records::uploadDir() . '/' . $f);
        return $base && $path && str_starts_with($path, $base . DIRECTORY_SEPARATOR) ? $path : null;
    }

    /** Mình xem được báo cáo này không. */
    public static function sees(array $r): bool
    {
        return $r['username'] === Perm::me()['username'] || self::canReview((string) $r['username'], $r['kind'] === 'task' ? Records::find('tasks', (int) $r['ref_id']) : null);
    }
}

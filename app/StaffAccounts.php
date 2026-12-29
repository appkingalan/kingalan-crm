<?php
declare(strict_types=1);

/**
 * Cấp tài khoản đăng nhập hàng loạt theo danh sách nhân viên (dán từ Excel): đăng nhập bằng số điện thoại,
 * mật khẩu ban đầu chung, lần đầu vào phải tự đổi. Chỉ đọc họ tên, SĐT, phòng ban, chức danh, giới tính; cột khác bỏ qua.
 */
final class StaffAccounts
{
    private const COLS = [
        'name' => ['ho va ten', 'ho ten', 'ten nhan vien'],
        'phone' => ['so dien thoai', 'dien thoai', 'sdt'],
        'dept' => ['phong ban / bo phan', 'phong ban', 'bo phan'],
        'position' => ['chuc danh', 'chuc vu'],
        'gender' => ['gioi tinh'],
    ];
    private const DEPT_ALIAS = ['cskh' => 'cham soc khach hang', 'ke toan' => 'ke toan', 'live' => 'livestream', 'phong live' => 'livestream', 'team live' => 'livestream', 'live stream' => 'livestream'];

    private static function key(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', Search::fold($s)));
    }

    /** SĐT di động Việt Nam 10 số; Excel hay làm mất số 0 đầu. */
    public static function phone(string $s): ?string
    {
        $p = Search::phone(trim($s)) ?? '';
        if (preg_match('/^[35789]\d{8}$/', $p)) {
            $p = '0' . $p;
        }
        return preg_match('/^0[35789]\d{8}$/', $p) ? $p : null;
    }

    /** Đọc bảng đã dán. @return list<array{name:string,phone:string,dept:string,position:string,gender:string}> */
    public static function read(string $text): array
    {
        $map = [];
        $out = [];
        foreach (Import::parse($text) as $r) {
            if (!$map) { // các dòng tiêu đề công ty phía trên bảng thì bỏ qua
                $h = array_map(self::key(...), $r);
                foreach (self::COLS as $k => $names) {
                    foreach ($h as $i => $v) {
                        if (in_array($v, $names, true)) {
                            $map[$k] = $i;
                            break;
                        }
                    }
                }
                if (!isset($map['name'], $map['phone'])) {
                    $map = [];
                }
                continue;
            }
            $row = [];
            foreach (array_keys(self::COLS) as $k) {
                $row[$k] = isset($map[$k]) ? mb_substr(trim((string) ($r[$map[$k]] ?? '')), 0, 120) : '';
            }
            if ($row['name'] !== '') {
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * Đối chiếu danh sách với CRM, chưa lưu gì.
     * do: 'cap' (tài khoản có sẵn, chưa ai dùng), 'tao' (người mới), 'giu' (đã đăng nhập rồi: chỉ gắn SĐT), 'loi'.
     */
    public static function plan(array $rows): array
    {
        $emps = [];
        foreach (Records::query("SELECT id, code, name, username, phone FROM ka_employees WHERE COALESCE(status, '') <> 'Nghỉ việc'") as $e) {
            $emps[self::key((string) $e['name'])][] = $e;
        }
        $users = array_column(Users::all(), null, 'username');
        $owner = [];
        foreach ($users as $u) {
            if ($p = self::phone((string) $u['phone'])) {
                $owner[$p] = $u['username'];
            }
        }
        $seen = [];
        foreach ($rows as &$r) {
            $m = $emps[self::key($r['name'])] ?? [];
            $e = $m[0] ?? null;
            $u = $e && $e['username'] ? ($users[$e['username']] ?? null) : null;
            $p = self::phone($r['phone']);
            $r['emp'] = $e ? (int) $e['id'] : 0;
            $r['username'] = $u['username'] ?? '';
            $r['msg'] = match (true) {
                $p === null => $r['phone'] === '' ? 'Chưa có số điện thoại' : 'Số điện thoại chưa đúng',
                isset($seen[$p]) => 'Trùng số điện thoại với ' . $seen[$p],
                isset($owner[$p]) && $owner[$p] !== $r['username'] => 'Số này đang thuộc tài khoản ' . $owner[$p],
                count($m) > 1 => 'Có nhiều hồ sơ cùng tên trong CRM',
                !$u && $e && in_array($e['code'], Perm::ADMIN_ONLY_CODES, true) && !Perm::isAdmin() => 'Tài khoản này chỉ quản trị cấp được',
                $u && !Perm::canManageUser($u) && $u['level'] !== 'admin' && !Perm::isAdmin() => 'Tài khoản này chỉ quản trị cấp được',
                $u && !$u['active'] => 'Tài khoản đang bị khoá',
                default => '',
            };
            $r['do'] = $r['msg'] !== '' ? 'loi' : ($u === null ? 'tao' : ($u['level'] === 'admin' || $u['last_seen'] !== null ? 'giu' : 'cap'));
            if ($p !== null) {
                $r['phone'] = $p;
                $seen[$p] ??= $r['name'];
            }
        }
        unset($r);
        return $rows;
    }

    /** Lưu theo kế hoạch. Tài khoản đã có người dùng thì giữ nguyên mật khẩu. @return array{cap:int,tao:int,giu:int,loi:list<string>} */
    public static function apply(array $rows, string $pass, bool $force): array
    {
        $n = ['cap' => 0, 'tao' => 0, 'giu' => 0, 'loi' => []];
        foreach (self::plan($rows) as $r) {
            if ($r['do'] === 'loi') {
                $n['loi'][] = $r['name'] . ' (' . mb_strtolower($r['msg']) . ')';
                continue;
            }
            $username = $r['username'];
            if ($r['do'] === 'tao') {
                $err = self::create($r, $username);
                if ($err !== null) {
                    $n['loi'][] = $r['name'] . ' (' . $err . ')';
                    continue;
                }
            } elseif ($r['emp']) {
                Records::pdo()->prepare("UPDATE ka_employees SET phone = ? WHERE id = ? AND COALESCE(phone, '') = ''")->execute([$r['phone'], $r['emp']]);
            }
            $u = Users::find($username);
            Users::update((int) $u['id'], ['phone' => $r['phone']]);
            if ($r['do'] !== 'giu') {
                Users::setPassword($username, $pass, $force);
            }
            $n[$r['do']]++;
        }
        if (!Perm::isAdmin()) {
            Notify::send(RevLock::owner(), 'user', Perm::me()['name'] . ' vừa cấp ' . ($n['cap'] + $n['tao']) . ' tài khoản theo danh sách.', url('tai-khoan'));
        }
        Records::log('sua', 'users', 0, 'Cấp tài khoản theo danh sách: ' . $n['cap'] . ' tài khoản có sẵn, ' . $n['tao'] . ' tạo mới, ' . $n['giu'] . ' giữ mật khẩu cũ');
        return $n;
    }

    /** Người chưa có tài khoản: tạo hồ sơ nhân sự (nếu chưa có) với mã KA kế tiếp, rồi tạo tài khoản. */
    private static function create(array $r, string &$username): ?string
    {
        $dept = null;
        if ($r['dept'] !== '') {
            $want = self::key($r['dept']);
            $want = self::DEPT_ALIAS[$want] ?? $want;
            foreach (Records::options('departments') as $id => $name) {
                if (self::key((string) $name) === $want) {
                    $dept = [(int) $id, (string) $name];
                    break;
                }
            }
            if (!$dept) {
                [$id, $err] = Records::save('departments', ['name' => $r['dept']]);
                if ($err) {
                    return $err;
                }
                $dept = [(int) $id, $r['dept']];
            }
        }
        $empId = $r['emp'];
        if (!$empId) {
            $max = 0;
            foreach (Records::query("SELECT code FROM ka_employees WHERE code LIKE 'KA%'") as $c) {
                $max = max($max, preg_match('/^KA(\d+)$/i', (string) $c['code'], $m) ? (int) $m[1] : 0);
            }
            [$empId, $err] = Records::save('employees', ['code' => sprintf('KA%03d', $max + 1), 'name' => $r['name'], 'position' => $r['position'] ?: 'Nhân viên',
                'gender' => $r['gender'], 'department_id' => $dept[0] ?? '', 'phone' => $r['phone'], 'status' => 'Chính thức']);
            if ($err) {
                return $err;
            }
        }
        $emp = Records::find('employees', (int) $empId);
        $username = strtolower((string) ($emp['code'] ?? '')) ?: 'nv' . (int) $empId;
        if (Users::find($username)) {
            return 'tên đăng nhập ' . $username . ' đã có người dùng';
        }
        $pos = $r['position'] ?: 'Nhân viên';
        Users::create($username, $r['name'], bin2hex(random_bytes(16)), trim($pos . ' ' . ($dept[1] ?? '')), 'staff');
        Users::update((int) Users::find($username)['id'], ['department_id' => $dept[0] ?? null,
            'modules' => implode(',', array_diff(array_unique(array_merge(Perm::BASE, Records::DEPT_MODULES[$dept[1] ?? ''] ?? [])), Perm::isAdmin() ? [] : Perm::ADMIN_ONLY_MODULES))]);
        Records::pdo()->prepare('UPDATE ka_employees SET username = ? WHERE id = ?')->execute([$username, (int) $empId]);
        return null;
    }
}

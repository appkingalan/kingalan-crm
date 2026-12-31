<?php
declare(strict_types=1);

/**
 * Bộ máy dữ liệu chung cho mọi phân hệ: tự tạo / nâng cấp bảng MySQL theo app/entities.php,
 * đọc danh sách (tìm kiếm, lọc, phân trang), lưu, xoá, bình luận, thông báo.
 */
final class Records
{
    private static ?array $conf = null;
    private static bool $migrated = false;
    private static array $optCache = [];

    public static function conf(): array
    {
        return self::$conf ??= require APP_PATH . '/entities.php';
    }

    public static function defs(): array
    {
        return self::conf()['entities'];
    }

    public static function def(string $key): ?array
    {
        $d = self::defs()[$key] ?? null;
        return $d ? $d + ['key' => $key, 'table' => 'ka_' . $key] : null;
    }

    public static function tone(string $value): ?string
    {
        return self::conf()['tones'][$value] ?? null;
    }

    /** PDO đã sẵn bảng; null nếu chưa nối DB. */
    public static function pdo(): ?PDO
    {
        $pdo = Users::pdo();
        if ($pdo && !self::$migrated) {
            self::$migrated = true;
            self::migrate($pdo);
            try {
                TikTokShop::ensureStatsTable($pdo); // cột Bán 30 ngày của Sản phẩm / SKU đọc bảng này
            } catch (Throwable) {
            }
            self::staffAccounts($pdo);
            Launches::seed($pdo); // dự án ra mắt CEO giao (một lần, có cờ trong ka_settings)
        }
        return $pdo;
    }

    public static function ready(): bool
    {
        try {
            return self::pdo() !== null;
        } catch (Throwable) {
            return false;
        }
    }

    // ------------------------------------------------------------------ Lược đồ

    private static function sqlType(array $f): string
    {
        return match ($f['type']) {
            'textarea' => 'TEXT NULL',
            'lines' => 'MEDIUMTEXT NULL',
            'number' => 'DECIMAL(16,2) NULL',
            'money' => 'BIGINT NULL',
            'percent' => 'DECIMAL(6,2) NULL',
            'date' => 'DATE NULL',
            'datetime' => 'DATETIME NULL',
            'ref' => 'INT UNSIGNED NULL',
            'user' => 'VARCHAR(64) NULL',
            'select' => 'VARCHAR(80) NULL',
            default => 'VARCHAR(255) NULL',
        };
    }

    /** Bảng hệ thống ngoài entities (bình luận, thông báo, chat). */
    private static function systemTables(): array
    {
        return [
            'ka_comments' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, entity VARCHAR(40) NOT NULL, record_id INT UNSIGNED NOT NULL,
                username VARCHAR(64) NOT NULL, body TEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY er (entity, record_id)',
            'ka_notifications' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, icon VARCHAR(30) NULL, body VARCHAR(500) NOT NULL,
                link VARCHAR(255) NULL, read_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY u (username, read_at)',
            'ka_push_subs' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, dev_hash CHAR(64) NOT NULL, ep_hash CHAR(64) NOT NULL,
                endpoint VARCHAR(1000) NOT NULL, p256dh VARCHAR(120) NOT NULL, auth VARCHAR(40) NOT NULL, label VARCHAR(120) NOT NULL DEFAULT \'\', last_ok DATETIME NULL, last_error VARCHAR(250) NULL,
                gone TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY ep (ep_hash), KEY u (username, dev_hash)',
            'ka_chat_rooms' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, kind VARCHAR(20) NOT NULL DEFAULT \'group\',
                department_id INT UNSIGNED NULL, members TEXT NULL, topic VARCHAR(255) NULL, created_by VARCHAR(64) NULL, pin_msg INT UNSIGNED NULL, photo VARCHAR(160) NULL,
                last_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP',
            'ka_chat_messages' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, room_id INT UNSIGNED NOT NULL, username VARCHAR(64) NOT NULL,
                body TEXT NOT NULL, file VARCHAR(255) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, kind VARCHAR(10) NOT NULL DEFAULT \'text\', meta TEXT NULL,
                reply_to INT UNSIGNED NULL, recalled TINYINT(1) NOT NULL DEFAULT 0, cid VARCHAR(32) NULL, rev BIGINT UNSIGNED NOT NULL DEFAULT 0, KEY r (room_id, id), KEY rv (room_id, rev), KEY c (username, cid)',
            'ka_chat_reacts' => 'msg_id INT UNSIGNED NOT NULL, username VARCHAR(64) NOT NULL, emoji VARCHAR(16) NOT NULL, PRIMARY KEY (msg_id, username)',
            'ka_chat_hidden' => 'msg_id INT UNSIGNED NOT NULL, username VARCHAR(64) NOT NULL, PRIMARY KEY (msg_id, username)',
            'ka_activity' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, action VARCHAR(30) NOT NULL, entity VARCHAR(40) NOT NULL,
                record_id INT UNSIGNED NULL, summary VARCHAR(500) NULL, ip VARCHAR(45) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY e (entity, record_id), KEY c (created_at)',
            'ka_ai_messages' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, role VARCHAR(12) NOT NULL, content MEDIUMTEXT NOT NULL,
                model VARCHAR(60) NULL, tokens_in INT UNSIGNED NOT NULL DEFAULT 0, tokens_out INT UNSIGNED NOT NULL DEFAULT 0, ms INT UNSIGNED NOT NULL DEFAULT 0,
                error TINYINT(1) NOT NULL DEFAULT 0, archived TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY u (username, archived, id)',
            'ka_work_plans' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, username VARCHAR(64) NOT NULL, period VARCHAR(5) NOT NULL, start DATE NOT NULL, title VARCHAR(190) NOT NULL,
                target DECIMAL(16,2) NULL, unit VARCHAR(40) NOT NULL DEFAULT \'\', actual DECIMAL(16,2) NOT NULL DEFAULT 0, note VARCHAR(500) NOT NULL DEFAULT \'\', status VARCHAR(8) NOT NULL DEFAULT \'dang\',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, KEY u (username, period, start), KEY p (period, start), KEY s (status)',
            'ka_work_results' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(5) NOT NULL, ref_id INT UNSIGNED NOT NULL, username VARCHAR(64) NOT NULL, body TEXT NOT NULL, actual DECIMAL(16,2) NULL,
                files TEXT NOT NULL, status VARCHAR(8) NOT NULL DEFAULT \'cho\', reviewer VARCHAR(64) NULL, note VARCHAR(500) NULL, decided_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY r (kind, ref_id)',
            'ka_settings' => 'k VARCHAR(60) NOT NULL PRIMARY KEY, v TEXT NULL, updated_by VARCHAR(64) NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            'ka_trash' => 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, entity VARCHAR(40) NOT NULL, record_id INT UNSIGNED NOT NULL, label VARCHAR(255) NULL,
                data MEDIUMTEXT NOT NULL, comments MEDIUMTEXT NULL, deleted_by VARCHAR(64) NULL, deleted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY e (entity), KEY d (deleted_at)',
            'ka_chat_reads' => 'room_id INT UNSIGNED NOT NULL, username VARCHAR(64) NOT NULL, last_id INT UNSIGNED NOT NULL DEFAULT 0, seen_at INT UNSIGNED NOT NULL DEFAULT 0, typing_at INT UNSIGNED NOT NULL DEFAULT 0,
                pinned TINYINT(1) NOT NULL DEFAULT 0, muted TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY (room_id, username)',
        ];
    }

    /** Tạo / bổ sung bảng khi định nghĩa thay đổi (so khớp mã băm, nên bình thường chỉ tốn 1 truy vấn). */
    private static function migrate(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE IF NOT EXISTS ka_schema (k VARCHAR(40) PRIMARY KEY, v VARCHAR(64) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $hash = md5(json_encode([self::defs(), self::systemTables()]) . '7');
        $st = $pdo->prepare('SELECT v FROM ka_schema WHERE k = ?');
        $st->execute(['entities']);
        if ($st->fetchColumn() === $hash) {
            return;
        }
        $opts = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        foreach (self::systemTables() as $t => $cols) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS $t ($cols)$opts");
        }
        // Bảng chat đã có từ trước: thêm cột / chỉ mục mới (không đụng dữ liệu cũ)
        foreach ([
            'ka_chat_rooms' => ['pin_msg' => 'INT UNSIGNED NULL', 'photo' => 'VARCHAR(160) NULL'],
            'ka_chat_messages' => ['kind' => "VARCHAR(10) NOT NULL DEFAULT 'text'", 'meta' => 'TEXT NULL', 'reply_to' => 'INT UNSIGNED NULL', 'recalled' => 'TINYINT(1) NOT NULL DEFAULT 0',
                'cid' => 'VARCHAR(32) NULL, ADD KEY c (username, cid)', 'rev' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD KEY rv (room_id, rev)'],
            'ka_push_subs' => ['gone' => 'TINYINT NOT NULL DEFAULT 0'],
            'ka_chat_reads' => ['seen_at' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'typing_at' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'pinned' => 'TINYINT(1) NOT NULL DEFAULT 0', 'muted' => 'TINYINT(1) NOT NULL DEFAULT 0'],
        ] as $t => $add) {
            $have = array_column($pdo->query("SHOW COLUMNS FROM $t")->fetchAll(), 'Field');
            foreach ($add as $c => $type) {
                if (!in_array($c, $have, true)) {
                    $pdo->exec("ALTER TABLE $t ADD COLUMN $c $type");
                }
            }
        }
        foreach (array_keys(self::defs()) as $key) {
            $d = self::def($key);
            $cols = [];
            foreach ($d['fields'] as $name => $f) {
                $cols[$name] = self::sqlType($f);
            }
            foreach ($d['hidden'] ?? [] as $name => $type) {
                $cols[$name] = $type;
            }
            $cols['created_by'] = 'VARCHAR(64) NULL';
            $cols['created_at'] = 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP';
            $cols['updated_at'] = 'DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP';
            $sql = 'id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
            foreach ($cols as $c => $t) {
                $sql .= ", `$c` $t";
            }
            $pdo->exec("CREATE TABLE IF NOT EXISTS {$d['table']} ($sql)$opts");
            $have = array_column($pdo->query("SHOW COLUMNS FROM {$d['table']}")->fetchAll(), 'Field');
            if (array_diff(array_keys($cols), $have)) {
                self::backup($pdo, $d['table']);
            }
            foreach ($cols as $c => $t) {
                if (!in_array($c, $have, true)) {
                    $pdo->exec("ALTER TABLE {$d['table']} ADD COLUMN `$c` $t");
                }
            }
            // Chỉ mục cho cột liên kết (khách, kho, sản phẩm...): khi dữ liệu lớn, danh sách / công nợ / tồn kho không phải quét cả bảng.
            $idx = array_column($pdo->query("SHOW INDEX FROM {$d['table']} WHERE Seq_in_index = 1")->fetchAll(), 'Column_name');
            foreach ($d['fields'] as $c => $f) {
                if (($f['type'] ?? '') === 'ref' && !in_array($c, $idx, true)) {
                    try {
                        $pdo->exec("ALTER TABLE {$d['table']} ADD INDEX `ix_$c` (`$c`)");
                    } catch (Throwable $e) {
                        error_log("KA index {$d['table']}.$c: " . $e->getMessage()); // không chặn app nếu 1 chỉ mục lỗi
                    }
                }
            }
        }
        self::seed($pdo);
        self::addLiveDept($pdo);
        self::splitSubs($pdo);
        $pdo->prepare('REPLACE INTO ka_schema (k, v) VALUES (?, ?)')->execute(['entities', $hash]);
    }

    /**
     * Dữ liệu khởi tạo theo cơ cấu chính thức (đặc tả V2.0): phòng ban + 15 nhân sự.
     * Chỉ thêm cái còn thiếu (so tên phòng / mã nhân viên), không ghi đè, không tạo trùng, không tạo tài khoản đăng nhập.
     */
    private static function seed(PDO $pdo): void
    {
        $depts = [
            ['Ban điều hành', null, 'Chiến lược, quyết định kinh doanh, phê duyệt ngân sách và dự án'],
            ['Tài chính, Kế toán và Kho vận', null, 'Dòng tiền, ngân sách, thu chi, công nợ, chứng từ, tồn kho, nhập xuất, nhà cung cấp'],
            ['Kế toán', 'Tài chính, Kế toán và Kho vận', 'Thu chi, công nợ, chứng từ, đối soát TMĐT'],
            ['Design', null, 'Nhận diện thương hiệu, bao bì, hình ảnh sản phẩm, thiết kế quảng cáo'],
            ['Ecommerce', null, 'Vận hành TikTok Shop, Shopee, flash sale, livestream'],
            ['MCN/KOL/KOC', null, 'Mạng lưới nhà sáng tạo, booking, affiliate, hoa hồng'],
            ['Digital Marketing', null, 'Quảng cáo, phân tích hiệu quả, ROAS, CPA, CTR'],
            ['Media', null, 'Ý tưởng, kịch bản, quay dựng video, lịch đăng'],
            ['Chăm sóc khách hàng', null, 'Phản hồi, khiếu nại, đánh giá, hoàn trả'],
        ];
        $have = array_column($pdo->query('SELECT id, name FROM ka_departments')->fetchAll(), 'id', 'name');
        $ins = $pdo->prepare('INSERT INTO ka_departments (name, parent_id, note, created_by) VALUES (?, ?, ?, ?)');
        foreach ($depts as [$name, $parent, $note]) {
            if (!isset($have[$name])) {
                $ins->execute([$name, $parent ? ($have[$parent] ?? null) : null, $note, 'he-thong']);
                $have[$name] = (int) $pdo->lastInsertId();
            }
        }
        $staff = [
            ['KA000', 'Nguyễn Bảo Hoàng', 'CEO', 'Ban điều hành', null],
            ['KA014', 'Phạm Thúy Vy', 'CFO', 'Tài chính, Kế toán và Kho vận', 'KA000'],
            ['KA001', 'Đỗ Định Nguyên Vũ', 'Trưởng phòng', 'Design', 'KA000'],
            ['KA002', 'Phạm Nhật Hoàng', 'Trưởng phòng', 'Ecommerce', 'KA000'],
            ['KA003', 'Nguyễn Tấn Tú', 'Nhân viên', 'MCN/KOL/KOC', null],
            ['KA004', 'Trần Thị Lệ Thuỷ', 'Nhân viên', 'Ecommerce', 'KA002'],
            ['KA005', 'Mạc Nữ Kim Thùy', 'Nhân viên', 'Ecommerce', 'KA002'],
            ['KA006', 'Đinh Thị Phương Thảo', 'Nhân viên', 'Chăm sóc khách hàng', null],
            ['KA007', 'Cao Hoàng Diệu Linh', 'Nhân viên', 'Digital Marketing', null],
            ['KA008', 'Nguyễn Huỳnh Bảo', 'Nhân viên', 'Digital Marketing', null],
            ['KA009', 'Đặng Tuyết Nhi', 'Nhân viên', 'Media', null],
            ['KA010', 'Nguyễn Đỗ Duyên', 'Nhân viên', 'Media', null],
            ['KA011', 'Lương Bích Thụy', 'Nhân viên', 'Media', null],
            ['KA012', 'Lê Thị Diễm My', 'Nhân viên', 'Media', null],
            ['KA013', 'Nguyễn Thị Kim Yến', 'Nhân viên', 'Kế toán', 'KA014'],
        ];
        $codes = array_column($pdo->query('SELECT id, code FROM ka_employees WHERE code IS NOT NULL')->fetchAll(), 'id', 'code');
        $names = array_column($pdo->query('SELECT id, name FROM ka_employees')->fetchAll(), 'id', 'name');
        $ins = $pdo->prepare("INSERT INTO ka_employees (code, name, position, department_id, status, created_by) VALUES (?, ?, ?, ?, 'Chính thức', 'he-thong')");
        foreach ($staff as [$code, $name, $pos, $dept]) {
            if (isset($codes[$code])) {
                continue;
            }
            if (isset($names[$name])) { // đã có người này (nhập tay) => chỉ gắn mã, không tạo trùng
                $pdo->prepare('UPDATE ka_employees SET code = ? WHERE id = ? AND code IS NULL')->execute([$code, $names[$name]]);
                $codes[$code] = $names[$name];
                continue;
            }
            $ins->execute([$code, $name, $pos, $have[$dept] ?? null]);
            $codes[$code] = (int) $pdo->lastInsertId();
        }
        foreach ($staff as [$code, , , , $mgr]) {
            if ($mgr && isset($codes[$mgr])) {
                $pdo->prepare('UPDATE ka_employees SET manager_id = ? WHERE id = ? AND manager_id IS NULL')->execute([$codes[$mgr], $codes[$code]]);
            }
        }
        // Trưởng phòng đã xác nhận trong đặc tả; phòng khác để trống = chưa bổ nhiệm.
        foreach (['Ban điều hành' => 'KA000', 'Tài chính, Kế toán và Kho vận' => 'KA014', 'Kế toán' => 'KA014', 'Design' => 'KA001', 'Ecommerce' => 'KA002'] as $d => $code) {
            if (isset($have[$d], $codes[$code])) {
                $pdo->prepare('UPDATE ka_departments SET head_employee_id = ? WHERE id = ? AND head_employee_id IS NULL')->execute([$codes[$code], $have[$d]]);
            }
        }
        if ((int) $pdo->query('SELECT COUNT(*) FROM ka_warehouses')->fetchColumn() === 0) {
            $pdo->exec("INSERT INTO ka_warehouses (name, address, created_by) VALUES ('Kho chính', '', 'he-thong')");
        }
    }

    /**
     * Phòng Livestream (CEO yêu cầu 29/12/2026). Thêm đúng một lần (cờ dept_live), nên đổi tên hay xoá phòng này về sau không bị tạo lại;
     * đã có sẵn phòng live nhập tay thì giữ phòng đó.
     */
    private static function splitSubs(PDO $pdo): void
    {
        if ($pdo->query("SELECT 1 FROM ka_settings WHERE k = 'subs_v2'")->fetchColumn()) {
            return;
        }
        $up = $pdo->prepare('UPDATE users SET subs = ? WHERE id = ?');
        foreach ($pdo->query("SELECT id, subs FROM users WHERE subs IS NOT NULL AND subs <> ''")->fetchAll() as $u) {
            if (($new = Perm::splitSubs($u['subs'])) !== $u['subs']) { $up->execute([$new, $u['id']]); }
        }
        $pdo->exec("REPLACE INTO ka_settings (k, v, updated_by) VALUES ('subs_v2', '1', 'he-thong')");
    }

    private static function addLiveDept(PDO $pdo): void
    {
        if ($pdo->query("SELECT 1 FROM ka_settings WHERE k = 'dept_live'")->fetchColumn()) {
            return;
        }
        $have = false;
        foreach ($pdo->query('SELECT name FROM ka_departments')->fetchAll() as $d) {
            $have = $have || self::isLiveDept((string) $d['name']);
        }
        if (!$have) {
            $pdo->prepare('INSERT INTO ka_departments (name, note, created_by) VALUES (?, ?, ?)')
                ->execute(['Livestream', 'Live bán hàng TikTok, Shopee: lịch ca, người live, kịch bản phiên, báo cáo đơn và doanh thu phiên', 'he-thong']);
        }
        $pdo->exec("REPLACE INTO ka_settings (k, v, updated_by) VALUES ('dept_live', '1', 'he-thong')");
    }

    /** Tên phòng ban là phòng live? ("Livestream", "Live", "Phòng Live", "Studio Live"...) */
    public static function isLiveDept(?string $name): bool
    {
        return (bool) preg_match('/(^|\W)(live|livestream)(\W|$)/iu', (string) $name);
    }

    /** Phân hệ mặc định theo phòng ban (ngoài phân hệ cơ bản ai cũng có). */
    public const DEPT_MODULES = [
        'Ban điều hành' => [],
        'Tài chính, Kế toán và Kho vận' => ['tai-chinh', 'kho', 'bao-cao'],
        'Kế toán' => ['tai-chinh', 'kho'],
        'Design' => ['marketing', 'kho'],
        'Ecommerce' => ['tmdt', 'kinh-doanh', 'kho'],
        'Livestream' => ['tmdt'],
        'MCN/KOL/KOC' => ['marketing'],
        'Digital Marketing' => ['marketing'],
        'Media' => ['marketing'],
        'Chăm sóc khách hàng' => ['kinh-doanh'],
    ];

    /**
     * Tạo tài khoản đăng nhập cho mọi nhân sự có mã mà chưa có tài khoản (một lần, sau khi đã có quản trị viên).
     * Tên đăng nhập = mã nhân sự viết thường (ka001...). Không đặt mật khẩu chung: mật khẩu ngẫu nhiên không ai biết,
     * nhân viên tự đặt mật khẩu qua link kích hoạt do quản trị gửi. CEO (KA000) gắn vào tài khoản quản trị sẵn có.
     */
    private static function staffAccounts(PDO $pdo): void
    {
        try {
            $done = $pdo->query("SELECT v FROM ka_settings WHERE k = 'staff_accounts'")->fetchColumn();
            if ($done) {
                return;
            }
            $admin = $pdo->query("SELECT username FROM users WHERE level = 'admin' AND active = 1 ORDER BY id LIMIT 1")->fetchColumn();
            if (!$admin) {
                return; // chưa cài đặt xong (trang ?p=setup cần bảng users trống)
            }
            $linked = array_flip(array_filter(array_column($pdo->query('SELECT username FROM ka_employees WHERE username IS NOT NULL')->fetchAll(), 'username')));
            $users = array_flip(array_column($pdo->query('SELECT username FROM users')->fetchAll(), 'username'));
            $rows = $pdo->query("SELECT e.id, e.code, e.name, e.position, e.department_id, e.username, d.name dept FROM ka_employees e LEFT JOIN ka_departments d ON d.id = e.department_id
                WHERE e.code IS NOT NULL AND (e.status IS NULL OR e.status <> 'Nghỉ việc') ORDER BY e.code")->fetchAll();
            $made = 0;
            foreach ($rows as $r) {
                if ($r['username'] && isset($users[$r['username']])) {
                    continue; // đã có tài khoản
                }
                if ($r['code'] === 'KA000') {
                    if (!isset($linked[$admin])) {
                        $pdo->prepare('UPDATE ka_employees SET username = ? WHERE id = ?')->execute([$admin, $r['id']]);
                        $pdo->prepare('UPDATE users SET department_id = COALESCE(department_id, ?) WHERE username = ?')->execute([$r['department_id'], $admin]);
                        $linked[$admin] = true;
                    }
                    continue;
                }
                $u = strtolower($r['code']);
                if (!isset($users[$u])) {
                    $mods = array_merge(Perm::BASE, self::DEPT_MODULES[$r['dept'] ?? ''] ?? []);
                    $pdo->prepare("INSERT INTO users (username, name, role, password_hash, level, department_id, modules, active) VALUES (?, ?, ?, ?, 'staff', ?, ?, 1)")
                        ->execute([$u, $r['name'], trim(($r['position'] ?: 'Nhân viên') . ' ' . ($r['dept'] ?? '')), password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
                            $r['department_id'], implode(',', array_unique($mods))]);
                    $users[$u] = true;
                    $made++;
                }
                if (!isset($linked[$u])) {
                    $pdo->prepare('UPDATE ka_employees SET username = ? WHERE id = ?')->execute([$u, $r['id']]);
                    $linked[$u] = true;
                }
            }
            $pdo->prepare("REPLACE INTO ka_settings (k, v, updated_by) VALUES ('staff_accounts', ?, 'he-thong')")->execute([date('Y-m-d H:i:s') . ' · ' . $made]);
            if ($made) {
                $pdo->prepare("INSERT INTO ka_activity (username, action, entity, record_id, summary) VALUES ('he-thong', 'tao', 'users', NULL, ?)")
                    ->execute(['Tạo ' . $made . ' tài khoản đăng nhập cho nhân sự (chờ kích hoạt)']);
            }
        } catch (Throwable $e) {
            error_log('staffAccounts: ' . $e->getMessage());
        }
    }

    /** Sao lưu nguyên bảng sang bak_<bảng>_<thời điểm> trước khi đổi cấu trúc (không bao giờ xoá dữ liệu). */
    private static function backup(PDO $pdo, string $table): void
    {
        $name = 'bak_' . substr($table, 0, 40) . '_' . date('Ymd_His');
        $pdo->exec("CREATE TABLE IF NOT EXISTS `$name` AS SELECT * FROM `$table`");
    }

    /** Ghi nhật ký hoạt động (ai làm gì, lúc nào). */
    public static function log(string $action, string $entity, int $id, string $summary): void
    {
        try {
            self::pdo()?->prepare('INSERT INTO ka_activity (username, action, entity, record_id, summary, ip) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([Perm::me()['username'] ?: 'he-thong', $action, $entity, $id, mb_substr($summary, 0, 500), $_SERVER['REMOTE_ADDR'] ?? null]);
        } catch (Throwable) {
        }
    }

    /** Mốc nhật ký mới nhất của một bản ghi (gắn vào biểu mẫu để biết có ai sửa trong lúc đang mở). */
    public static function version(string $entity, int $id): int
    {
        return (int) self::scalar('SELECT COALESCE(MAX(id), 0) FROM ka_activity WHERE entity = ? AND record_id = ?', [$entity, $id]);
    }

    /** Có người KHÁC sửa bản ghi sau mốc $ver không: câu báo "ai, lúc nào", hoặc null. */
    public static function changedSince(string $entity, int $id, int $ver): ?string
    {
        $r = self::query("SELECT username, created_at FROM ka_activity WHERE entity = ? AND record_id = ? AND id > ? AND action IN ('sua', 'update') AND username NOT IN (?, 'he-thong') ORDER BY id DESC LIMIT 1",
            [$entity, $id, $ver, Perm::me()['username']])[0] ?? null;
        return $r ? (Users::names()[$r['username']] ?? $r['username']) . ' vừa sửa mục này lúc ' . date('H:i d/m', strtotime((string) $r['created_at'])) . '.' : null;
    }

    // ------------------------------------------------------------------ Đọc

    /** Câu SELECT có kèm các cột tính toán (virtual). */
    private static function selectSql(array $d): string
    {
        $sql = 'SELECT t.*';
        foreach ($d['virtual'] ?? [] as $name => $v) {
            $sql .= ', ' . $v['sql'] . ' AS `' . $name . '`';
        }
        return $sql . ' FROM ' . $d['table'] . ' t';
    }

    /**
     * Danh sách. $o: q (từ khoá), filters [cột => giá trị], where (SQL thô + params), order, limit, offset.
     * @return array{rows: array, total: int}
     */
    public static function list(string $key, array $o = []): array
    {
        $d = self::def($key);
        $pdo = self::pdo();
        if (!$d || !$pdo) {
            return ['rows' => [], 'total' => 0];
        }
        [$where, $params] = self::whereSql($d, $o);
        $order = $o['order'] ?? $d['order'] ?? 'id DESC';
        $limit = max(1, min(1000, (int) ($o['limit'] ?? 50)));
        $offset = max(0, (int) ($o['offset'] ?? 0));
        $st = $pdo->prepare(self::selectSql($d) . $where . ' ORDER BY ' . $order . ", t.id DESC LIMIT $limit OFFSET $offset");
        $st->execute($params);
        $rows = array_map(static fn ($r) => self::redactRow($d, $r), $st->fetchAll());
        $total = count($rows) + $offset;
        if (count($rows) === $limit || $offset > 0) {
            $c = $pdo->prepare('SELECT COUNT(*) FROM ' . $d['table'] . ' t' . $where);
            $c->execute($params);
            $total = (int) $c->fetchColumn();
        }
        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Tổng các cột tiền (trường thật, không phải ô ẩn với người không phải quản lý) trên toàn bộ kết quả lọc — dòng "Tổng" cuối bảng danh sách.
     * @param list<string> $cols @return array<string, float>
     */
    public static function sums(string $key, array $o, array $cols): array
    {
        $d = self::def($key);
        $pdo = self::pdo();
        $cols = array_values(array_filter($cols, static fn ($c) => (($d['fields'][$c]['type'] ?? '') === 'money' && (empty($d['fields'][$c]['private']) || Perm::seesPrivate($d)))
            || (($d['virtual'][$c]['type'] ?? '') === 'money' && !isset($d['fields'][$c]))));
        if (!$d || !$pdo || !$cols) {
            return [];
        }
        [$where, $params] = self::whereSql($d, $o);
        $expr = static fn ($c) => isset($d['fields'][$c]) ? 't.`' . $c . '`' : $d['virtual'][$c]['sql'];
        $st = $pdo->prepare('SELECT ' . implode(', ', array_map(static fn ($c) => 'COALESCE(SUM(' . $expr($c) . '), 0) AS `' . $c . '`', $cols)) . ' FROM ' . $d['table'] . ' t' . $where);
        $st->execute($params);
        return array_map('floatval', $st->fetch() ?: []);
    }

    public static function rows(string $key, array $o = []): array
    {
        return self::list($key, $o)['rows'];
    }

    /**
     * Lọc theo khoảng ngày trên cột ngày của thực thể (entities 'date_col'), từ ?tu=Y-m-d &den=Y-m-d.
     * @return array{where?:string, params?:list<string>, tu?:string, den?:string}
     */
    public static function dateRange(array $d, array $get): array
    {
        $col = $d['date_col'] ?? null;
        $ok = static fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false ? $v : '';
        $tu = $ok($get['tu'] ?? '');
        $den = $ok($get['den'] ?? '');
        if (!$col || ($tu === '' && $den === '')) {
            return [];
        }
        $w = []; $p = [];
        if ($tu !== '') { $w[] = "t.`$col` >= ?"; $p[] = $tu; }
        if ($den !== '') { $w[] = "t.`$col` < ?"; $p[] = date('Y-m-d', strtotime($den . ' +1 day')); }
        return ['where' => implode(' AND ', $w), 'params' => $p, 'tu' => $tu, 'den' => $den];
    }

    /**
     * Sắp xếp khi bấm tiêu đề cột: ?sx=<cột trong danh sách>&chieu=tang|giam. Chỉ nhận cột có trong 'list' (an toàn SQL).
     * @return array{order?:string, sx?:string, chieu?:string}
     */
    public static function sortBy(array $d, array $get): array
    {
        $col = (string) ($get['sx'] ?? '');
        if ($col === '' || !in_array($col, $d['list'] ?? [], true) || (!empty($d['fields'][$col]['private']) && !Perm::seesPrivate($d)) || Perm::hides($d, $col)) {
            return [];
        }
        $dir = ($get['chieu'] ?? '') === 'tang' ? 'ASC' : 'DESC';
        $expr = isset($d['virtual'][$col]) ? '`' . $col . '`' : 't.`' . $col . '`';
        return ['order' => $expr . ' ' . $dir, 'sx' => $col, 'chieu' => $dir === 'ASC' ? 'tang' : 'giam'];
    }

    /** Ghép 2 điều kiện where thô (where + params). */
    /** Khách lâu chưa liên hệ (?lau=30|60|90, cột ảo last_touch; tính cả khách chưa từng liên hệ, bỏ khách Ngừng). */
    /** Giá trị đã dùng của 1 cột chữ (hay dùng nhất trước) để gợi ý khi nhập: 'suggest' => 'db'. @return list<string> */
    public static function used(array $d, string $col, int $limit = 60): array
    {
        if (!isset($d['fields'][$col]) || !preg_match('/^[a-z_0-9]+$/', $col)) {
            return [];
        }
        try {
            return array_map('strval', array_column(self::query("SELECT `$col` v, COUNT(*) n FROM {$d['table']} WHERE `$col` IS NOT NULL AND TRIM(`$col`) <> '' GROUP BY `$col` ORDER BY n DESC, v LIMIT " . $limit), 'v'));
        } catch (Throwable) {
            return [];
        }
    }

    public static function staleWhere(array $d, array $get): array
    {
        $n = (int) ($get['lau'] ?? 0);
        if (($d['key'] ?? '') === 'employees' && ($get['hd'] ?? '') === '1' && isset($d['fields']['contract_end'])) { // ?hd=1: hợp đồng đã / sắp hết hạn trong 30 ngày (như khung Mốc nhân sự)
            return ['where' => "t.contract_end IS NOT NULL AND t.contract_end <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND COALESCE(t.status, '') <> 'Nghỉ việc' AND COALESCE(t.contract_type, '') <> 'Không xác định thời hạn'"];
        }
        if (($d['key'] ?? '') === 'customers' && ($get['hen'] ?? '') === '1' && isset($d['fields']['next_contact'])) { // ?hen=1: khách đã tới ngày hẹn liên hệ lại
            $w = "t.next_contact IS NOT NULL AND t.next_contact <= CURDATE() AND (t.status IS NULL OR t.status NOT IN ('Ngừng'))";
            if (!in_array($n, [30, 60, 90], true) || empty($d['virtual']['last_touch'])) {
                return ['where' => $w];
            }
            $lt = $d['virtual']['last_touch']['sql'];
            return ['where' => "$w AND ($lt IS NULL OR $lt < DATE_SUB(CURDATE(), INTERVAL $n DAY))"];
        }
        if (($d['key'] ?? '') !== 'customers' || !in_array($n, [30, 60, 90], true) || empty($d['virtual']['last_touch'])) {
            return [];
        }
        $lt = $d['virtual']['last_touch']['sql'];
        return ['where' => "($lt IS NULL OR $lt < DATE_SUB(CURDATE(), INTERVAL $n DAY)) AND (t.status IS NULL OR t.status NOT IN ('Ngừng'))"];
    }

    /** Mục quá hạn chưa xong (?qua_han=1; entities 'overdue' => col hạn, done = trạng thái đã xong). */
    public static function overdueWhere(array $d, array $get): array
    {
        $o = $d['overdue'] ?? null;
        if (!$o || ($get['qua_han'] ?? '') !== '1') {
            return [];
        }
        $c = $o['col'];
        $type = $d['fields'][$c]['type'] ?? 'date';
        $done = implode(', ', array_map(static fn ($v) => self::pdo()->quote($v), $o['done']));
        $st = $o['status'] ?? 'status';
        return ['where' => "t.`$c` IS NOT NULL AND t.`$c` < " . ($type === 'datetime' ? 'NOW()' : 'CURDATE()') . " AND (t.`$st` IS NULL OR t.`$st` NOT IN ($done))"];
    }

    /** Đơn chưa thu / trả đủ tiền (?con_no=1; entities 'unpaid' => skip = trạng thái bỏ qua). */
    public static function unpaidWhere(array $d, array $get): array
    {
        $u = $d['unpaid'] ?? null;
        if (!$u || ($get['con_no'] ?? '') !== '1') {
            return [];
        }
        if (isset($u['col'], $d['virtual'][$u['col']])) { // cột tính (VD công nợ khách, còn phải trả NCC)
            return ['where' => $d['virtual'][$u['col']]['sql'] . ' > 0'];
        }
        $skip = implode(', ', array_map(static fn ($v) => self::pdo()->quote($v), $u['skip'] ?? []));
        return ['where' => "t.total - COALESCE(t.paid, 0) > 0" . ($skip !== '' ? " AND t.status NOT IN ($skip)" : '')];
    }

    /** 1 dòng đã quá hạn chưa xong (theo entities 'overdue'). */
    public static function isOverdue(array $d, array $row): bool
    {
        $o = $d['overdue'] ?? null;
        $v = $o ? ($row[$o['col']] ?? null) : null;
        if (!$v || in_array((string) ($row[$o['status'] ?? 'status'] ?? ''), $o['done'], true)) {
            return false;
        }
        return ($d['fields'][$o['col']]['type'] ?? 'date') === 'datetime' ? strtotime((string) $v) < time() : (string) $v < date('Y-m-d');
    }

    public static function andWhere(array $a, array $b): array
    {
        $w = array_values(array_filter([$a['where'] ?? '', $b['where'] ?? '']));
        return $w ? ['where' => implode(' AND ', array_map(static fn ($x) => '(' . $x . ')', $w)), 'params' => array_merge($a['params'] ?? [], $b['params'] ?? [])] : [];
    }

    private static function whereSql(array $d, array $o): array
    {
        $w = []; $p = [];
        foreach ($o['filters'] ?? [] as $col => $val) {
            if ($val === '' || $val === null) {
                continue;
            }
            if (isset($d['fields'][$col]) || in_array($col, ['created_by'], true)) {
                $w[] = "t.`$col` = ?"; $p[] = $val;
            }
        }
        $q = trim((string) ($o['q'] ?? ''));
        if ($q !== '') {
            $or = [];
            foreach ($d['search'] ?? [$d['label']] as $col) {
                $or[] = "t.`$col` LIKE ?"; $p[] = '%' . addcslashes($q, '%_\\') . '%';
            }
            $w[] = '(' . implode(' OR ', $or) . ')';
        }
        if (!empty($o['where'])) {
            $w[] = '(' . $o['where'] . ')';
            array_push($p, ...($o['params'] ?? []));
        }
        if (!empty($d['restrict']) && !Perm::isManager()) {
            $w[] = $d['restrict'];
        }
        if (!empty($d['personal'])) {
            $w[] = $d['personal']['sql']; $p[] = Perm::me()['username'];
        }
        if ($sc = Perm::rowScope($d)) {
            $w[] = $sc[0]; array_push($p, ...$sc[1]);
        }
        return [$w ? ' WHERE ' . implode(' AND ', $w) : '', $p];
    }

    public static function find(string $key, int $id): ?array
    {
        $d = self::def($key);
        $pdo = self::pdo();
        if (!$d || !$pdo) {
            return null;
        }
        $restrict = !empty($d['restrict']) && !Perm::isManager() ? ' AND ' . $d['restrict'] : '';
        $personal = !empty($d['personal']) ? ' AND ' . $d['personal']['sql'] : '';
        $sc = Perm::rowScope($d);
        $st = $pdo->prepare(self::selectSql($d) . ' WHERE t.id = ?' . $restrict . $personal . ($sc ? ' AND ' . $sc[0] : ''));
        $st->execute(array_merge($personal ? [$id, Perm::me()['username']] : [$id], $sc[1] ?? []));
        $row = $st->fetch();
        return $row ? self::redactRow($d, $row) : null;
    }

    /** Tên bản ghi để ghi Nhật ký / Thùng rác (người khác đọc được): mục "Riêng tôi" không lộ tên. */
    private static function logName(array $d, ?array $row): string
    {
        return !empty($d['personal']) && ($row[$d['personal']['col']] ?? null) === $d['personal']['value'] ? '(riêng tư)' : (string) ($row[$d['label']] ?? '');
    }

    /** Ẩn dòng số liệu nhạy cảm (doanh thu, quảng cáo, giá vốn) với nhân viên, trừ bản ghi do chính họ tạo (để sửa không mất dữ liệu). */
    private static function redactRow(array $d, array $row): array
    {
        if (empty($d['redact']) || Perm::isManager() || ($row['created_by'] ?? null) === Perm::me()['username']) {
            return $row;
        }
        foreach ($d['redact'] as $c) {
            if (isset($row[$c]) && is_string($row[$c])) {
                $row[$c] = Knowledge::redact($row[$c]);
            }
        }
        return $row;
    }

    /** Giá trị đơn: SUM/COUNT... trên một thực thể. */
    public static function scalar(string $sql, array $params = []): float
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return 0.0;
        }
        try {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            return (float) $st->fetchColumn();
        } catch (Throwable) {
            return 0.0;
        }
    }

    /** Thêm chỉ mục nếu chưa có. Không thêm được thì trang vẫn chạy, chỉ chậm hơn. */
    public static function addIndex(string $table, string $name, string $cols): void
    {
        $pdo = self::pdo();
        try {
            if ($pdo && !$pdo->query("SHOW INDEX FROM {$table} WHERE Key_name = " . $pdo->quote($name))->fetchAll()) {
                $pdo->exec("ALTER TABLE {$table} ADD KEY {$name} ({$cols})");
            }
        } catch (Throwable $e) {
            error_log('Chỉ mục ' . $table . '.' . $name . ': ' . $e->getMessage());
        }
    }

    /** Chạy lần lượt: lượt sau chờ lượt trước xong (tối đa 60 giây), để hai lượt không cùng tạo một dữ liệu. */
    public static function locked(string $name, callable $do): mixed
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return $do();
        }
        $key = $pdo->quote(substr('ka_' . env('DB_DATABASE') . '_' . $name, 0, 64));
        if ((int) $pdo->query("SELECT GET_LOCK($key, 60)")->fetchColumn() !== 1) {
            throw new RuntimeException('Đang có lượt khác chạy. Đợi một phút rồi thử lại.');
        }
        try {
            return $do();
        } finally {
            $pdo->query("SELECT RELEASE_LOCK($key)")->fetchColumn();
        }
    }

    public static function query(string $sql, array $params = []): array
    {
        $pdo = self::pdo();
        if (!$pdo) {
            return [];
        }
        try {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            return $st->fetchAll();
        } catch (Throwable) {
            return [];
        }
    }

    /** id => nhãn cho ô chọn tham chiếu. */
    public static function options(string $key): array
    {
        if (isset(self::$optCache[$key])) {
            return self::$optCache[$key];
        }
        $d = self::def($key);
        $out = [];
        if ($d && self::pdo()) {
            $label = $d['label'];
            $extra = $key === 'products' ? ", sku" : '';
            foreach (self::pdo()->query("SELECT id, `$label` AS l$extra FROM {$d['table']} ORDER BY `$label` LIMIT 2000") as $r) {
                $out[(int) $r['id']] = ($extra ? $r['sku'] . ' · ' : '') . $r['l'];
            }
        }
        return self::$optCache[$key] = $out;
    }

    /** Nhãn của 1 mục tham chiếu, kể cả khi nằm ngoài 2000 mục tải sẵn ở options(). */
    public static function refLabel(string $key, int $id): string
    {
        $opts = self::options($key);
        if (!isset($opts[$id]) && ($d = self::def($key)) && count($opts) >= 2000) {
            $r = self::query('SELECT `' . $d['label'] . '` l' . ($key === 'products' ? ', sku' : '') . ' FROM ' . $d['table'] . ' WHERE id = ?', [$id])[0] ?? null;
            if ($r) {
                self::$optCache[$key][$id] = ($key === 'products' ? $r['sku'] . ' · ' : '') . $r['l'];
            }
        }
        return self::$optCache[$key][$id] ?? ('#' . $id);
    }

    // ------------------------------------------------------------------ Hiển thị

    /** Nhãn của một cột (kể cả cột hệ thống / tính toán). */
    public static function colLabel(array $d, string $col): string
    {
        return $d['fields'][$col]['label'] ?? $d['virtual'][$col]['label'] ?? $d['labels'][$col] ?? match ($col) {
            'created_by' => 'Người tạo', 'created_at' => 'Ngày tạo', 'updated_at' => 'Cập nhật', default => $col,
        };
    }

    public static function colType(array $d, string $col): string
    {
        return $d['fields'][$col]['type'] ?? $d['virtual'][$col]['type'] ?? match ($col) {
            'created_by' => 'user', 'created_at', 'updated_at' => 'datetime', default => 'text',
        };
    }

    /** Cột doanh thu ('rev' trong entities.php) đang bị khoá bằng mã PIN với người đang xem. */
    public static function revHidden(array $d, string $col, ?array $row = null): bool
    {
        if ($row && in_array($d['key'], ['kpis', 'goals'], true) && in_array($col, ['target', 'actual', 'current'], true)) {
            return RevLock::hidesGoal($row);
        }
        if (Perm::hides($d, $col)) {
            return true;
        }
        return !empty(($d['fields'][$col] ?? $d['virtual'][$col] ?? [])['rev']) && RevLock::locked();
    }

    /** Giá trị ô dạng HTML. */
    public static function display(array $d, string $col, array $row): string
    {
        $v = $row[$col] ?? null;
        $type = self::colType($d, $col);
        $f = $d['fields'][$col] ?? [];
        if ($v === null || $v === '') {
            return '<span class="muted">—</span>';
        }
        if (self::revHidden($d, $col, $row)) {
            return '<span class="num">' . RevLock::STARS . '</span>';
        }
        switch ($type) {
            case 'money':
                return '<span class="num">' . e(vnd((float) $v)) . '</span>';
            case 'number':
                return '<span class="num">' . e(num((float) $v, fmod((float) $v, 1) ? 2 : 0)) . '</span>';
            case 'number1':
                return '<span class="num">' . e(num((float) $v, 1)) . '</span>';
            case 'percent':
                $p = (float) $v;
                return '<span class="pcell">' . bar(min(100, $p)) . '<b>' . e(num($p)) . '%</b></span>';
            case 'date':
                return e(date('d/m/Y', strtotime((string) $v)));
            case 'datetime':
                $t = strtotime((string) $v);
                return e(date('Y', $t) === date('Y') ? date('d/m H:i', $t) : date('d/m/Y H:i', $t));
            case 'user':
                return e(Users::names()[$v] ?? $v);
            case 'ref':
                return e(self::refLabel($f['ref'], (int) $v));
            case 'select':
                $tone = self::tone((string) $v);
                return $tone ? cell_html($tone . '|' . $v) : e($v);
            case 'lines':
                $items = json_decode((string) $v, true) ?: [];
                return e(count($items) . ' dòng');
            case 'file':
                if (!empty($d['fields'][$col]['image'])) {
                    return self::fileOk((string) $v) ? '<img class="rec-thumb" loading="lazy" alt="" src="' . e(url('tep', ['e' => $d['key'], 'id' => $row['id'], 'f' => $col, 'xem' => 1, 'nho' => 1, 'v' => substr(md5((string) $v), 0, 6)])) . '">' : '<span class="rec-thumb none" role="img" aria-label="Chưa có ảnh"></span>';
                }
                return e(basename((string) $v));
            case 'textarea':
                return e(mb_strimwidth((string) $v, 0, 80, '…'));
            case 'phone':
                return phone_links((string) $v);
            case 'email':
                return filter_var((string) $v, FILTER_VALIDATE_EMAIL) ? '<a href="mailto:' . e($v) . '">' . e($v) . '</a>' : e($v);
            default:
                return e($v);
        }
    }

    /** Giá trị dạng chữ thuần (xuất CSV). */
    public static function plain(array $d, string $col, array $row): string
    {
        $v = $row[$col] ?? null;
        if ($v === null || $v === '') {
            return '';
        }
        if (self::revHidden($d, $col, $row)) {
            return RevLock::STARS;
        }
        $f = $d['fields'][$col] ?? [];
        return match (self::colType($d, $col)) {
            'user' => Users::names()[$v] ?? (string) $v,
            'ref' => self::refLabel($f['ref'], (int) $v),
            'lines' => implode('; ', array_map(static fn ($i) => ($i['name'] ?? '') . ' x' . ($i['qty'] ?? 0), json_decode((string) $v, true) ?: [])),
            'money', 'number' => (string) (float) $v,
            default => (string) $v,
        };
    }

    // ------------------------------------------------------------------ Ghi

    /** Giá trị mặc định cho biểu mẫu thêm mới. */
    public static function defaults(array $d): array
    {
        $row = [];
        foreach ($d['fields'] as $name => $f) {
            $def = $f['default'] ?? null;
            $row[$name] = match ($def) {
                '@me' => Perm::me()['username'],
                'today' => date('Y-m-d'),
                'now' => date('Y-m-d H:00:00', time() + 3600),
                'month' => date('Y-m'),
                'year' => date('Y'),
                default => $def,
            };
        }
        return $row;
    }

    /**
     * Lưu từ dữ liệu biểu mẫu. Trả về [id, lỗi|null].
     * @param array $in  thường là $_POST
     */
    public static function save(string $key, array $in, ?int $id = null, array $files = []): array
    {
        $d = self::def($key);
        $pdo = self::pdo();
        $old = $id ? self::find($key, $id) : null;
        $data = [];
        foreach ($d['fields'] as $name => $f) {
            if (!empty($f['readonly']) || !empty($f['auto'])) {
                continue;
            }
            if (!empty($f['private']) && !Perm::isManager()) {
                continue;
            }
            if ($old && self::revHidden($d, $name, $old)) { // biểu mẫu chỉ hiện *** => giữ nguyên số cũ
                $data[$name] = $old[$name] ?? null;
                continue;
            }
            if ($f['type'] === 'file') {
                $up = $files[$name] ?? null;
                if ($up && ($up['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $saved = self::storeUpload($key, $up);
                    if (is_string($saved) && str_starts_with($saved, '!')) {
                        return [$id, substr($saved, 1)];
                    }
                    $data[$name] = $saved;
                } elseif (!empty($in[$name . '__remove'])) {
                    $data[$name] = null;
                }
                continue;
            }
            $raw = $in[$name] ?? null;
            $val = self::parse($f, $raw);
            if ($f['type'] === 'select' && $val === null && is_string($raw) && $raw !== '' && $old && (string) ($old[$name] ?? '') === $raw) {
                $val = $raw; // lựa chọn cũ không còn trong danh sách: giữ nguyên, không tự xoá khi lưu
            }
            if ($val === null && isset($in['_ver']) && in_array($f['type'], ['money', 'number', 'percent'], true) && is_string($raw) && trim($raw) !== '') {
                return [$id, '"' . $f['label'] . '" phải là số, bạn đang nhập: ' . mb_substr(trim($raw), 0, 40) . '.'];
            }
            if (!empty($f['required']) && ($val === null || $val === '')) {
                return [$id, 'Vui lòng nhập "' . $f['label'] . '".'];
            }
            if ($f['type'] === 'email' && $val !== null && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
                return [$id, 'Email không hợp lệ.'];
            }
            if (!empty($f['unique']) && $val !== null) {
                $st = $pdo->prepare("SELECT id FROM {$d['table']} WHERE `$name` = ? AND id <> ?");
                $st->execute([$val, (int) $id]);
                if ($st->fetchColumn()) {
                    return [$id, '"' . $f['label'] . '" = ' . $val . ' đã tồn tại.'];
                }
            }
            $data[$name] = $val;
        }

        $data = Hooks::before($key, $data, $old);
        if (is_string($data)) {
            Hooks::takeSkipped(); // chưa lưu => bỏ danh sách cảnh báo đã vượt
            return [$id, $data];
        }

        if ($old) {
            $sets = [];
            foreach (array_keys($data) as $c) {
                $sets[] = "`$c` = ?";
            }
            if ($sets) {
                $pdo->prepare("UPDATE {$d['table']} SET " . implode(', ', $sets) . ' WHERE id = ?')->execute([...array_values($data), $id]);
            }
        } else {
            $data['created_by'] = Perm::me()['username'];
            $cols = '`' . implode('`, `', array_keys($data)) . '`';
            $pdo->prepare("INSERT INTO {$d['table']} ($cols) VALUES (" . rtrim(str_repeat('?, ', count($data)), ', ') . ')')->execute(array_values($data));
            $id = (int) $pdo->lastInsertId();
            foreach ($d['fields'] as $name => $f) {
                if (!empty($f['auto'])) {
                    $prefix = Hooks::codePrefix($key, $f['auto'], $data);
                    $pdo->prepare("UPDATE {$d['table']} SET `$name` = ? WHERE id = ?")->execute([$prefix . date('ym') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT), $id]);
                }
            }
        }
        $new = self::find($key, $id);
        Hooks::after($key, $id, $old, $new);
        $changed = $old ? array_keys(array_filter($data, static fn ($v, $k) => (string) ($old[$k] ?? '') !== (string) $v, ARRAY_FILTER_USE_BOTH)) : [];
        self::log($old ? 'sua' : 'tao', $key, $id, ($old ? 'Sửa ' : 'Tạo ') . $d['one'] . ' "' . self::logName($d, $new) . '"'
            . ($changed ? ': ' . implode(', ', array_map(static fn ($c) => self::changeText($d, $c, $old, $new), $changed)) : ''));
        if ($sk = Hooks::takeSkipped()) { // người dùng bấm "Lưu thêm lần nữa" vượt cảnh báo => quản lý xem lại ở Nhật ký
            self::log('bo-qua', $key, $id, 'Vẫn lưu ' . $d['one'] . ' "' . self::logName($d, $new) . '" dù cảnh báo: ' . implode(', ', $sk));
        }
        return [$id, null];
    }

    /** Trường đổi được hàng loạt trên danh sách: ô chọn / người, hoặc ô số đánh dấu 'bulk' (hạn thanh toán, tồn tối thiểu); không readonly, không riêng tư. @return array<string,array> */
    public static function bulkFields(array $d): array
    {
        return array_filter($d['fields'], static fn ($f) => (in_array($f['type'], ['select', 'user'], true) || (!empty($f['bulk']) && in_array($f['type'], ['number', 'text', 'ref', 'date', 'datetime'], true))) && empty($f['readonly']) && empty($f['auto']) && empty($f['private']));
    }

    /** Đổi 1 trường của 1 bản ghi (dùng cho thao tác hàng loạt): kiểm tra giá trị, chạy hook, ghi nhật ký cũ → mới. Trả lỗi hoặc null. */
    public static function setField(string $key, int $id, string $field, string $raw, ?string $why = null): ?string
    {
        $d = self::def($key);
        $f = $d ? ($why === null ? (self::bulkFields($d)[$field] ?? null) : ($d['fields'][$field] ?? null)) : null;
        if ($f && $why !== null && (!empty($f['readonly']) || !empty($f['auto']) || $f['type'] === 'file')) {
            $f = null;
        }
        $old = $d ? self::find($key, $id) : null;
        if (!$f || !$old) {
            return 'Không đổi được.';
        }
        $val = self::parse($f, $raw);
        if ($val === null && ($raw !== '' || !empty($f['required']))) {
            return 'Giá trị không hợp lệ.';
        }
        if ((string) ($old[$field] ?? '') === (string) $val) {
            return null;
        }
        $data = [];
        foreach ($d['fields'] as $n => $ff) {
            if (empty($ff['readonly']) && empty($ff['auto']) && $ff['type'] !== 'file' && array_key_exists($n, $old)) {
                $data[$n] = $old[$n];
            }
        }
        $data[$field] = $val;
        $chk = Hooks::before($key, $data, $old);
        if (is_string($chk)) {
            return $chk;
        }
        $val = array_key_exists($field, $chk) ? $chk[$field] : $val; // hook chuẩn hoá giá trị (vd. "hcm" => TP. Hồ Chí Minh)
        self::pdo()->prepare("UPDATE {$d['table']} SET `$field` = ? WHERE id = ?")->execute([$val, $id]);
        $new = self::find($key, $id);
        Hooks::after($key, $id, $old, $new);
        self::log('sua', $key, $id, 'Sửa ' . $d['one'] . ' "' . self::logName($d, $new) . '" (' . ($why ?? 'hàng loạt') . '): ' . self::changeText($d, $field, $old, $new));
        return null;
    }

    /** "Trạng thái: Mới → Đã giao" cho trường ngắn (chọn, người, số tiền, ngày...); trường chữ dài chỉ ghi tên trường. */
    private static function changeText(array $d, string $c, array $old, ?array $new): string
    {
        $label = self::colLabel($d, $c);
        $type = self::colType($d, $c);
        if (!in_array($type, ['select', 'user', 'ref', 'money', 'number', 'percent', 'date', 'datetime', 'phone', 'email'], true) || !$new) {
            return $label;
        }
        $fmt = static function (array $row) use ($d, $c, $type): string {
            $v = self::plain($d, $c, $row);
            if ($v === '') {
                return '(trống)';
            }
            if ($type === 'money') {
                return num((float) $v) . 'đ';
            }
            if (in_array($type, ['number', 'percent'], true)) {
                return num((float) $v, fmod((float) $v, 1.0) ? 1 : 0) . ($type === 'percent' ? '%' : '');
            }
            if (($type === 'date' || $type === 'datetime') && ($t = strtotime($v))) {
                return date($type === 'date' || date('H:i', $t) === '00:00' ? 'd/m/Y' : 'd/m/Y H:i', $t);
            }
            return mb_strimwidth($v, 0, 40, '…');
        };
        return $label . ': ' . $fmt($old) . ' → ' . $fmt($new);
    }

    /** Chuyển dữ liệu nhập về giá trị lưu DB. */
    public static function parse(array $f, mixed $raw): mixed
    {
        if (is_array($raw) && $f['type'] !== 'lines') {
            return null;
        }
        switch ($f['type']) {
            case 'money':
            case 'number':
            case 'percent':
                if (is_int($raw) || is_float($raw)) { // số từ code (kiểm kê, chuyển kho...), không phải chữ người dùng gõ
                    return $f['type'] === 'money' ? (int) round($raw) : (float) $raw;
                }
                $s = trim((string) $raw);
                if ($s === '') {
                    return null;
                }
                // Cho phép gõ "1.250.000" hoặc "1,5" hoặc "1.5tr"
                $mult = 1;
                if (preg_match('/(tỷ|ty)$/iu', $s)) { $mult = 1e9; } elseif (preg_match('/(tr|triệu|trieu)$/iu', $s)) { $mult = 1e6; } elseif (preg_match('/k$/i', $s)) { $mult = 1e3; }
                $s = preg_replace('/[^\d,.\-]/', '', $s);
                if ($f['type'] === 'money' && $mult === 1) {
                    // Phần lẻ dán từ Excel ("500000.40", "1.250.000,50", "1,250,000.5") không phải thêm chữ số vào số tiền
                    if (preg_match('/^(-?\d{4,}|-?\d{1,3}(?:\.\d{3})+(?=,)|-?\d{1,3}(?:,\d{3})+(?=\.))[.,](\d{1,2})$/', $s, $m)) {
                        $s = (string) round((float) (str_replace([',', '.'], '', $m[1]) . '.' . $m[2]));
                    }
                    $s = str_replace([',', '.'], '', $s);
                    $n = is_numeric($s) ? (float) $s : null;
                } else {
                    $n = vn_number($s);
                }
                if ($n === null) {
                    return null;
                }
                $n *= $mult;
                return $f['type'] === 'money' ? (int) round($n) : $n;
            case 'date':
                $s = trim((string) $raw);
                return valid_date($s) ? $s : null;
            case 'datetime':
                $s = trim((string) $raw);
                return preg_match('/^\d{4}-\d{2}-\d{2}[T ]([01]\d|2[0-3]):[0-5]\d/', $s) && valid_date(substr($s, 0, 10)) ? str_replace('T', ' ', substr($s, 0, 16)) . ':00' : null;
            case 'ref':
                $n = (int) $raw;
                return $n > 0 ? $n : null;
            case 'select':
                $s = trim((string) $raw);
                return in_array($s, $f['options'], true) ? $s : null;
            case 'user':
                $s = trim((string) $raw);
                return isset(Users::names()[$s]) ? $s : null;
            case 'lines':
                $items = [];
                $rows = is_array($raw) ? $raw : [];
                foreach ($rows['product_id'] ?? [] as $i => $pid) {
                    $qty = vn_number((string) ($rows['qty'][$i] ?? '')) ?? 0.0;
                    $price = (int) preg_replace('/\D/', '', (string) ($rows['price'][$i] ?? 0));
                    $pid = (int) $pid;
                    if ($pid > 0 && $qty > 0) {
                        $items[] = ['product_id' => $pid, 'name' => self::refLabel('products', $pid), 'qty' => $qty, 'price' => $price];
                    }
                }
                return $items ? json_encode($items, JSON_UNESCAPED_UNICODE) : null;
            default:
                $s = trim(str_replace("\r\n", "\n", (string) $raw));
                if ($s === '') {
                    return null;
                }
                return $f['type'] === 'textarea' ? mb_substr($s, 0, 60000) : mb_substr($s, 0, 255);
        }
    }

    /** Xoá = chuyển vào Thùng rác (giữ nguyên dòng dữ liệu, bình luận và tệp đính kèm để khôi phục được). */
    public static function delete(string $key, int $id): void
    {
        $d = self::def($key);
        $pdo = self::pdo();
        $st = $pdo->prepare("SELECT * FROM {$d['table']} WHERE id = ?");
        $st->execute([$id]);
        $raw = $st->fetch();
        if (!$raw) {
            return;
        }
        $row = self::find($key, $id) ?? $raw;
        $st = $pdo->prepare('SELECT * FROM ka_comments WHERE entity = ? AND record_id = ?');
        $st->execute([$key, $id]);
        $label = self::logName($d, $raw);
        $pdo->prepare('INSERT INTO ka_trash (entity, record_id, label, data, comments, deleted_by) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$key, $id, mb_substr($label, 0, 255), json_encode($raw, JSON_UNESCAPED_UNICODE), json_encode($st->fetchAll(), JSON_UNESCAPED_UNICODE), Perm::me()['username'] ?: null]);
        $pdo->prepare("DELETE FROM {$d['table']} WHERE id = ?")->execute([$id]);
        $pdo->prepare('DELETE FROM ka_comments WHERE entity = ? AND record_id = ?')->execute([$key, $id]);
        Hooks::deleted($key, $row);
        self::log('xoa', $key, $id, 'Xoá ' . $d['one'] . ' "' . $label . '" (vào Thùng rác, khôi phục được)');
    }

    /** Khôi phục một mục trong Thùng rác. Trả về [entity, id mới] hoặc chuỗi lỗi. */
    public static function restore(int $trashId): array|string
    {
        $pdo = self::pdo();
        $st = $pdo->prepare('SELECT * FROM ka_trash WHERE id = ?');
        $st->execute([$trashId]);
        $t = $st->fetch();
        $d = $t ? self::def($t['entity']) : null;
        if (!$t || !$d) {
            return 'Không tìm thấy mục này trong Thùng rác.';
        }
        $data = json_decode((string) $t['data'], true) ?: [];
        $cols = array_column($pdo->query("SHOW COLUMNS FROM {$d['table']}")->fetchAll(), 'Field');
        $data = array_intersect_key($data, array_flip($cols));
        $exists = $pdo->prepare("SELECT COUNT(*) FROM {$d['table']} WHERE id = ?");
        $exists->execute([(int) ($data['id'] ?? 0)]);
        if ((int) $exists->fetchColumn() > 0) {
            unset($data['id']);
        }
        if (in_array($t['entity'], ['orders', 'purchase_orders'], true)) {
            $data['stock_done'] = 0;   // phiếu xuất đã gỡ khi xoá; Hooks::restored tạo lại nếu đơn đã giao
        }
        $names = array_keys($data);
        try {
            $pdo->beginTransaction();
            $pdo->prepare("INSERT INTO {$d['table']} (`" . implode('`, `', $names) . '`) VALUES (' . implode(', ', array_fill(0, count($names), '?')) . ')')
                ->execute(array_values($data));
            $newId = (int) ($data['id'] ?? $pdo->lastInsertId());
            $ins = $pdo->prepare('INSERT INTO ka_comments (entity, record_id, username, body, created_at) VALUES (?, ?, ?, ?, ?)');
            foreach (json_decode((string) $t['comments'], true) ?: [] as $c) {
                $ins->execute([$t['entity'], $newId, $c['username'], $c['body'], $c['created_at']]);
            }
            $pdo->prepare('DELETE FROM ka_trash WHERE id = ?')->execute([$trashId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return str_contains($e->getMessage(), 'Duplicate')
                ? 'Không khôi phục được: đã có ' . $d['one'] . ' khác trùng mã (ví dụ trùng SKU). Hãy đổi mã của mục đang có rồi thử lại.'
                : 'Không khôi phục được: ' . $e->getMessage();
        }
        Hooks::restored($t['entity'], $newId);
        self::log('khoi-phuc', $t['entity'], $newId, 'Khôi phục ' . $d['one'] . ' "' . $t['label'] . '" từ Thùng rác');
        return [$t['entity'], $newId];
    }

    // ------------------------------------------------------------------ Tệp

    public static function uploadDir(): string
    {
        return BASE_PATH . '/storage/uploads';
    }

    /** Tệp đã tải lên còn trên máy chủ (để không hiện ảnh vỡ khi tệp bị mất / xoá). */
    public static function fileOk(?string $v): bool
    {
        return $v !== null && $v !== '' && !str_contains($v, '..') && is_file(self::uploadDir() . '/' . $v);
    }

    /**
     * Tạo thư mục trong storage/uploads cho cả web (user www) lẫn cron (user deploy) cùng ghi được.
     * Thư mục do tiến trình này tạo / sở hữu mà người khác chưa ghi được thì mở quyền 0777 (nằm ngoài public/).
     */
    public static function ensureDir(string $dir): bool
    {
        $base = self::uploadDir();
        if (!is_dir($base) && !@mkdir($base, 0775, true)) {
            return false;
        }
        $uid = function_exists('posix_geteuid') ? posix_geteuid() : null;
        $path = $base;
        foreach (array_filter(explode('/', substr($dir, strlen($base))), 'strlen') as $part) {
            $path .= '/' . $part;
            if (!is_dir($path)) {
                if (!@mkdir($path, 0777) && !is_dir($path)) {
                    return false;
                }
                @chmod($path, 0777);
            } elseif (!is_writable($path) || ($uid !== null && @fileowner($path) === $uid && (@fileperms($path) & 0777) !== 0777)) {
                @chmod($path, 0777);
            }
        }
        return is_dir($dir) && is_writable($dir);
    }

    /** Lưu tệp tải lên ngoài thư mục public. Trả về đường dẫn tương đối, hoặc "!lỗi". */
    public static function storeUpload(string $key, array $up): string
    {
        if (($up['size'] ?? 0) > 25 * 1024 * 1024) {
            return '!Tệp lớn hơn 25 MB.';
        }
        $name = preg_replace('/[^\pL\pN._-]+/u', '-', basename((string) $up['name'])) ?: 'tep';
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, ['php', 'phtml', 'phar', 'cgi', 'pl', 'sh', 'exe', 'htaccess'], true)) {
            return '!Không cho phép loại tệp này.';
        }
        $dir = self::uploadDir() . '/' . $key . '/' . date('Y-m');
        if (!self::ensureDir($dir)) {
            return '!Máy chủ không cho ghi thư mục storage/uploads.';
        }
        $rel = $key . '/' . date('Y-m') . '/' . bin2hex(random_bytes(5)) . '_' . mb_substr($name, -120);
        if (!move_uploaded_file($up['tmp_name'], self::uploadDir() . '/' . $rel)) {
            return '!Không lưu được tệp.';
        }
        return $rel;
    }

    // ------------------------------------------------------------------ Bình luận & thông báo

    public static function comments(string $key, int $id): array
    {
        return self::query('SELECT * FROM ka_comments WHERE entity = ? AND record_id = ? ORDER BY id', [$key, $id]);
    }

    public static function addComment(string $key, int $id, string $body): void
    {
        $me = Perm::me();
        self::pdo()->prepare('INSERT INTO ka_comments (entity, record_id, username, body) VALUES (?, ?, ?, ?)')
            ->execute([$key, $id, $me['username'], mb_substr($body, 0, 5000)]);
        $d = self::def($key);
        $row = self::find($key, $id);
        if (!$row) {
            return;
        }
        $label = mb_strimwidth((string) $row[$d['label']], 0, 60, '…');
        $tagged = array_diff(self::mentions($body), [$me['username']]);
        foreach ($tagged as $u) { // @nhắc tên => báo riêng cả khi người đó chưa tham gia
            Notify::send($u, 'chat', $me['name'] . ' nhắc bạn ở ' . $d['one'] . ' "' . $label . '": ' . mb_strimwidth(self::mentionText($body), 0, 90, '…'), url('ql', ['e' => $key, 'id' => $id]) . '#binh-luan');
        }
        $who = array_filter(array_unique(array_merge([$row['created_by'] ?? null], array_map(static fn ($c) => $row[$c] ?? null, $d['own'] ?? []),
            array_column(self::comments($key, $id), 'username'))));
        foreach ($who as $u) {
            if ($u !== $me['username'] && !in_array($u, $tagged, true)) {
                Notify::send($u, 'chat', $me['name'] . ' bình luận ở ' . $d['one'] . ' "' . $label . '": ' . mb_strimwidth(self::mentionText($body), 0, 90, '…'), url('ql', ['e' => $key, 'id' => $id]) . '#binh-luan');
            }
        }
    }

    /** Tài khoản được @nhắc trong nội dung (@username, không phân biệt hoa thường). @return list<string> */
    public static function mentions(string $body): array
    {
        if (!preg_match_all('/(?<![\w@])@([A-Za-z0-9_.\-]{2,64})/u', $body, $m)) {
            return [];
        }
        $users = [];
        foreach (array_keys(Users::names()) as $u) {
            $users[mb_strtolower((string) $u)] = (string) $u;
        }
        $out = [];
        foreach ($m[1] as $t) {
            $t = mb_strtolower(rtrim($t, '.-'));
            if (isset($users[$t])) {
                $out[$users[$t]] = true;
            }
        }
        return array_keys($out);
    }

    /** Nội dung với @username thay bằng @Tên (dùng cho thông báo). */
    public static function mentionText(string $body): string
    {
        $names = Users::names();
        return (string) preg_replace_callback('/(?<![\w@])@([A-Za-z0-9_.\-]{2,64})/u', static function ($m) use ($names) {
            foreach ($names as $u => $n) {
                if (mb_strtolower((string) $u) === mb_strtolower(rtrim($m[1], '.-'))) {
                    return '@' . $n . substr($m[1], strlen(rtrim($m[1], '.-')));
                }
            }
            return $m[0];
        }, $body);
    }

    /** HTML bình luận: escape, xuống dòng, @username tô đậm thành @Tên. */
    public static function commentHtml(string $body): string
    {
        $names = Users::names();
        $html = nl2br(e($body));
        return (string) preg_replace_callback('/(?<![\w@&;])@([A-Za-z0-9_.\-]{2,64})/u', static function ($m) use ($names) {
            $t = rtrim($m[1], '.-');
            foreach ($names as $u => $n) {
                if (mb_strtolower((string) $u) === mb_strtolower($t)) {
                    return '<b class="mention">@' . e((string) $n) . '</b>' . substr($m[1], strlen($t));
                }
            }
            return $m[0];
        }, $html);
    }
}

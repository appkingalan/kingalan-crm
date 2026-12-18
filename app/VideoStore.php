<?php
declare(strict_types=1);

/**
 * Lưu dự án KA Video Editor + tệp video / ảnh / nhạc lên máy chủ để mở được trên mọi máy.
 * Bảng ka_video_projects (JSON dự án, rev tăng mỗi lần lưu) và ka_video_media (tệp ở storage/uploads/video/).
 * Tệp tải lên từng phần (vx-up), xem bằng vx-file (hỗ trợ Range để tua video).
 */
final class VideoStore
{
    public const MAX_FILE = 4 * 1024 * 1024 * 1024; // 4 GB / tệp
    public const CHUNK = 8 * 1024 * 1024;           // phần tải lên tối đa mỗi lượt
    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!$pdo) {
            throw new RuntimeException('Chưa kết nối CSDL.');
        }
        if (!self::$ready) {
            self::$ready = true;
            $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_video_projects (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                name VARCHAR(160) NOT NULL DEFAULT '',
                ratio VARCHAR(8) NOT NULL DEFAULT '9:16',
                data MEDIUMTEXT NOT NULL,
                duration DECIMAL(10,2) NOT NULL DEFAULT 0,
                clips INT UNSIGNED NOT NULL DEFAULT 0,
                rev INT UNSIGNED NOT NULL DEFAULT 1,
                owner VARCHAR(64) NOT NULL DEFAULT '',
                updated_by VARCHAR(64) NOT NULL DEFAULT '',
                content_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY u (updated_at)
            ) $t");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ka_video_media (
                id VARCHAR(32) NOT NULL PRIMARY KEY,
                name VARCHAR(200) NOT NULL DEFAULT '',
                type VARCHAR(10) NOT NULL DEFAULT 'video',
                mime VARCHAR(80) NOT NULL DEFAULT 'application/octet-stream',
                size BIGINT UNSIGNED NOT NULL DEFAULT 0,
                received BIGINT UNSIGNED NOT NULL DEFAULT 0,
                complete TINYINT(1) NOT NULL DEFAULT 0,
                path VARCHAR(255) NOT NULL DEFAULT '',
                duration DECIMAL(10,3) NOT NULL DEFAULT 0,
                w INT UNSIGNED NOT NULL DEFAULT 0,
                h INT UNSIGNED NOT NULL DEFAULT 0,
                logo TINYINT(1) NOT NULL DEFAULT 0,
                src VARCHAR(255) NOT NULL DEFAULT '',
                owner VARCHAR(64) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY c (created_at)
            ) $t");
        }
        return $pdo;
    }

    public static function validId(string $id): bool
    {
        return (bool) preg_match('/^[a-z0-9]{6,32}$/', $id);
    }

    private static function dir(): string
    {
        return Records::uploadDir() . '/video';
    }

    // ------------------------------------------------------------------ dự án

    public static function projects(): array
    {
        $rows = self::db()->query('SELECT id, name, ratio, duration, clips, rev, owner, updated_by, UNIX_TIMESTAMP(updated_at) * 1000 AS updated FROM ka_video_projects ORDER BY updated_at DESC LIMIT 300')->fetchAll(PDO::FETCH_ASSOC);
        $names = Users::names();
        foreach ($rows as &$r) {
            $r['rev'] = (int) $r['rev'];
            $r['clips'] = (int) $r['clips'];
            $r['duration'] = (float) $r['duration'];
            $r['updated'] = (int) $r['updated'];
            $r['owner_name'] = $names[$r['owner']] ?? $r['owner'];
            $r['by_name'] = $names[$r['updated_by']] ?? $r['updated_by'];
        }
        return $rows;
    }

    public static function project(string $id): ?array
    {
        $st = self::db()->prepare('SELECT id, data, rev, updated_by FROM ka_video_projects WHERE id = ?');
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            return null;
        }
        $data = json_decode((string) $r['data'], true);
        return is_array($data) ? ['data' => $data, 'rev' => (int) $r['rev'], 'by' => (string) $r['updated_by'], 'by_name' => Users::names()[$r['updated_by']] ?? $r['updated_by']] : null;
    }

    /** Lưu dự án. $baseRev = rev máy đang có; khác rev trên máy chủ (người khác vừa sửa) thì báo xung đột, trừ khi $force. */
    public static function save(array $p, int $baseRev, bool $force, string $me): array
    {
        $id = (string) ($p['id'] ?? '');
        if (!self::validId($id) || !isset($p['tracks']) || !is_array($p['tracks'])) {
            throw new InvalidArgumentException('Dữ liệu dự án không hợp lệ.');
        }
        $json = json_encode($p, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) > 12 * 1024 * 1024) {
            throw new InvalidArgumentException('Dự án quá lớn.');
        }
        $dur = 0.0;
        $n = 0;
        foreach ($p['tracks'] as $tr) {
            foreach ((array) ($tr['clips'] ?? []) as $c) {
                $n++;
                $dur = max($dur, (float) ($c['start'] ?? 0) + (float) ($c['dur'] ?? 0));
            }
        }
        $pdo = self::db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT rev, updated_by FROM ka_video_projects WHERE id = ? FOR UPDATE');
            $st->execute([$id]);
            $cur = $st->fetch(PDO::FETCH_ASSOC);
            $name = mb_substr(trim((string) ($p['name'] ?? '')) ?: 'Video mới', 0, 160);
            $ratio = mb_substr((string) ($p['ratio'] ?? '9:16'), 0, 8);
            $cid = isset($p['contentId']) ? (int) $p['contentId'] : null;
            if (!$cur) {
                $pdo->prepare('INSERT INTO ka_video_projects (id, name, ratio, data, duration, clips, rev, owner, updated_by, content_id) VALUES (?,?,?,?,?,?,1,?,?,?)')
                    ->execute([$id, $name, $ratio, $json, round($dur, 2), $n, $me, $me, $cid ?: null]);
                $pdo->commit();
                return ['ok' => true, 'rev' => 1];
            }
            if (!$force && (int) $cur['rev'] !== $baseRev) {
                $pdo->rollBack();
                return ['ok' => false, 'conflict' => true, 'rev' => (int) $cur['rev'], 'by_name' => Users::names()[$cur['updated_by']] ?? $cur['updated_by']];
            }
            $rev = (int) $cur['rev'] + 1;
            $pdo->prepare('UPDATE ka_video_projects SET name = ?, ratio = ?, data = ?, duration = ?, clips = ?, rev = ?, updated_by = ?, content_id = ?, updated_at = NOW() WHERE id = ?')
                ->execute([$name, $ratio, $json, round($dur, 2), $n, $rev, $me, $cid ?: null, $id]);
            $pdo->commit();
            return ['ok' => true, 'rev' => $rev];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function deleteProject(string $id): void
    {
        $st = self::db()->prepare('SELECT name FROM ka_video_projects WHERE id = ?');
        $st->execute([$id]);
        $name = $st->fetchColumn();
        self::db()->prepare('DELETE FROM ka_video_projects WHERE id = ?')->execute([$id]);
        if ($name !== false) {
            Records::log('delete', 'video_projects', 0, 'Xoá dự án video "' . $name . '"');
        }
        self::gc();
    }

    // ------------------------------------------------------------------ tệp

    public static function mediaInfo(array $ids): array
    {
        $ids = array_values(array_filter($ids, static fn ($x) => is_string($x) && self::validId($x)));
        if (!$ids) {
            return [];
        }
        $st = self::db()->prepare('SELECT id, name, type, mime, size, received, complete, duration, w, h, logo, src FROM ka_video_media WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute($ids);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[$r['id']] = ['id' => $r['id'], 'name' => $r['name'], 'type' => $r['type'], 'mime' => $r['mime'], 'size' => (int) $r['size'], 'received' => (int) $r['received'],
                'complete' => (bool) $r['complete'], 'duration' => (float) $r['duration'], 'w' => (int) $r['w'], 'h' => (int) $r['h'], 'logo' => (bool) $r['logo'], 'src' => $r['src']];
        }
        return $out;
    }

    /** Dung lượng đã dùng (byte) và còn trống trên ổ máy chủ. */
    public static function usage(): array
    {
        $used = (int) self::db()->query('SELECT COALESCE(SUM(received),0) FROM ka_video_media')->fetchColumn();
        $free = @disk_free_space(is_dir(self::dir()) ? self::dir() : Records::uploadDir());
        return ['used' => $used, 'free' => $free === false ? null : (int) $free];
    }

    /**
     * Nhận một phần tệp (nội dung thô), ghi nối tại $offset. Trả về số byte máy chủ đang có
     * (máy khách dùng để tải tiếp khi bị ngắt), complete = true khi đủ.
     */
    public static function receive(array $meta, int $offset, string $bytes, string $me): array
    {
        $id = (string) ($meta['id'] ?? '');
        if (!self::validId($id)) {
            throw new InvalidArgumentException('Mã tệp không hợp lệ.');
        }
        $size = (int) ($meta['size'] ?? 0);
        $type = in_array($meta['type'] ?? '', ['video', 'image', 'audio'], true) ? (string) $meta['type'] : '';
        if ($size <= 0 || $size > self::MAX_FILE || $type === '') {
            throw new InvalidArgumentException('Tệp không hợp lệ hoặc lớn hơn 4 GB.');
        }
        if (strlen($bytes) > self::CHUNK) {
            throw new InvalidArgumentException('Phần tải lên quá lớn.');
        }
        $pdo = self::db();
        $st = $pdo->prepare('SELECT path, received, complete, size FROM ka_video_media WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row && (int) $row['complete'] === 1) {
            return ['received' => (int) $row['size'], 'complete' => true];
        }
        if (!$row) {
            if ($offset !== 0) {
                return ['received' => 0, 'complete' => false];
            }
            $free = @disk_free_space(Records::uploadDir() ?: BASE_PATH);
            if ($free !== false && $free < $size + 2 * 1024 * 1024 * 1024) {
                throw new RuntimeException('Máy chủ sắp hết dung lượng (còn ' . round($free / 1073741824, 1) . ' GB), không nhận thêm video. Xoá bớt dự án cũ.');
            }
            $dir = self::dir() . '/' . date('Y-m');
            if (!Records::ensureDir($dir)) {
                throw new RuntimeException('Máy chủ không cho ghi thư mục storage/uploads/video.');
            }
            $rel = 'video/' . date('Y-m') . '/' . $id . '.bin';
            $mime = preg_match('#^(video|image|audio)/[a-z0-9.+-]+$#i', (string) ($meta['mime'] ?? '')) ? (string) $meta['mime'] : ($type . '/' . ($type === 'image' ? 'jpeg' : ($type === 'audio' ? 'mpeg' : 'mp4')));
            $pdo->prepare('INSERT INTO ka_video_media (id, name, type, mime, size, received, path, duration, w, h, logo, src, owner) VALUES (?,?,?,?,?,0,?,?,?,?,?,?,?)')
                ->execute([$id, mb_substr((string) ($meta['name'] ?? 'tep'), 0, 200), $type, $mime, $size, $rel, (float) ($meta['duration'] ?? 0), (int) ($meta['w'] ?? 0), (int) ($meta['h'] ?? 0),
                    !empty($meta['logo']) ? 1 : 0, mb_substr((string) ($meta['src'] ?? ''), 0, 255), $me]);
            $row = ['path' => $rel, 'received' => 0, 'complete' => 0, 'size' => $size];
            @touch(Records::uploadDir() . '/' . $rel);
        }
        $file = Records::uploadDir() . '/' . $row['path'];
        clearstatcache(true, $file);
        $have = is_file($file) ? (int) filesize($file) : 0;
        if ($offset !== $have) { // máy khách gửi lệch (mạng chập chờn): báo số byte đang có để gửi tiếp đúng chỗ
            return ['received' => $have, 'complete' => false];
        }
        if ($have + strlen($bytes) > (int) $row['size']) {
            throw new InvalidArgumentException('Tệp gửi lên dài hơn khai báo.');
        }
        if (file_put_contents($file, $bytes, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Không ghi được tệp trên máy chủ.');
        }
        clearstatcache(true, $file);
        $have = (int) filesize($file);
        $done = $have >= (int) $row['size'];
        $pdo->prepare('UPDATE ka_video_media SET received = ?, complete = ? WHERE id = ?')->execute([$have, $done ? 1 : 0, $id]);
        return ['received' => $have, 'complete' => $done];
    }

    /** Phát tệp (có Range để trình duyệt tua video). */
    public static function stream(string $id): void
    {
        $st = self::db()->prepare('SELECT path, mime, name, received FROM ka_video_media WHERE id = ?');
        $st->execute([self::validId($id) ? $id : '']);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        $file = $r ? Records::uploadDir() . '/' . $r['path'] : '';
        if (!$r || !is_file($file)) {
            http_response_code(404);
            echo 'Không tìm thấy tệp';
            return;
        }
        $size = (int) filesize($file);
        $start = 0;
        $end = $size - 1;
        header('Content-Type: ' . $r['mime']);
        header('Accept-Ranges: bytes');
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', (string) $_SERVER['HTTP_RANGE'], $m)) {
            if ($m[1] === '' && $m[2] !== '') {
                $start = max(0, $size - (int) $m[2]);
            } else {
                $start = (int) $m[1];
                if ($m[2] !== '') {
                    $end = min($end, (int) $m[2]);
                }
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header('Content-Range: bytes */' . $size);
                return;
            }
            http_response_code(206);
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        $len = $end - $start + 1;
        header('Content-Length: ' . $len);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $fh = fopen($file, 'rb');
        fseek($fh, $start);
        $left = $len;
        while ($left > 0 && !feof($fh) && !connection_aborted()) {
            $buf = fread($fh, (int) min(1048576, $left));
            if ($buf === false || $buf === '') {
                break;
            }
            echo $buf;
            flush();
            $left -= strlen($buf);
        }
        fclose($fh);
    }

    /** Xoá tệp không còn dự án nào dùng (giữ tệp mới tải 2 ngày để dự án kịp lưu). */
    public static function gc(): int
    {
        $pdo = self::db();
        $used = [];
        foreach ($pdo->query('SELECT data FROM ka_video_projects')->fetchAll(PDO::FETCH_COLUMN) as $json) {
            if (preg_match_all('/"media":"([a-z0-9]{6,32})"/', (string) $json, $m)) {
                foreach ($m[1] as $mid) {
                    $used[$mid] = true;
                }
            }
        }
        $n = 0;
        foreach ($pdo->query('SELECT id, path FROM ka_video_media WHERE created_at < NOW() - INTERVAL 2 DAY')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (isset($used[$r['id']])) {
                continue;
            }
            @unlink(Records::uploadDir() . '/' . $r['path']);
            $pdo->prepare('DELETE FROM ka_video_media WHERE id = ?')->execute([$r['id']]);
            $n++;
        }
        return $n;
    }

    /** Xoá ngay một tệp khỏi máy chủ nếu không dự án nào dùng. */
    public static function deleteMedia(string $id): bool
    {
        if (!self::validId($id)) {
            return false;
        }
        $st = self::db()->prepare('SELECT COUNT(*) FROM ka_video_projects WHERE data LIKE ?');
        $st->execute(['%"media":"' . $id . '"%']);
        if ((int) $st->fetchColumn() > 0) {
            return false;
        }
        $st = self::db()->prepare('SELECT path FROM ka_video_media WHERE id = ?');
        $st->execute([$id]);
        $p = $st->fetchColumn();
        if ($p !== false) {
            @unlink(Records::uploadDir() . '/' . $p);
            self::db()->prepare('DELETE FROM ka_video_media WHERE id = ?')->execute([$id]);
        }
        return true;
    }
}

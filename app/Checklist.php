<?php
declare(strict_types=1);

/**
 * Các bước của 1 công việc (checklist): người làm, người giao hoặc quản lý thêm / tick / xoá bước.
 * Lưu JSON trong cột ẩn ka_tasks.checklist; tiến độ việc tự = % bước đã xong.
 */
final class Checklist
{
    public const MAX = 30;

    /** @return list<array{t:string,d:bool}> */
    public static function items(array $t): array
    {
        $a = json_decode((string) ($t['checklist'] ?? ''), true);
        $out = [];
        foreach (is_array($a) ? $a : [] as $it) {
            if (is_array($it) && trim((string) ($it['t'] ?? '')) !== '') {
                $out[] = ['t' => (string) $it['t'], 'd' => !empty($it['d'])];
            }
        }
        return $out;
    }

    /** "2/5" hoặc '' khi không có bước. */
    public static function count(array $t): string
    {
        $it = self::items($t);
        return $it ? count(array_filter($it, static fn ($x) => $x['d'])) . '/' . count($it) : '';
    }

    /** Nhãn nhỏ "2/5 bước" cho danh sách / thẻ / dự án ('' khi việc không có bước). */
    public static function chip(array $t): string
    {
        $c = self::count($t);
        if ($c === '') {
            return '';
        }
        [$d, $n] = array_map('intval', explode('/', $c));
        return ' <span class="cl-chip' . ($d === $n ? ' all' : '') . '" title="Các bước đã xong">' . icon('check', 'ico xs') . ' ' . e($c) . '</span>';
    }

    public static function canEdit(array $t): bool
    {
        $me = (string) Perm::me()['username'];
        return $me !== '' && (($t['assignee'] ?? '') === $me || ($t['created_by'] ?? '') === $me || Perm::isManager());
    }

    /** Nhân bản việc (cùng người, dự án, mô tả, mức ưu tiên, các bước bỏ tick; hạn để trống). Trả [id mới, lỗi]. */
    public static function duplicate(array $t): array
    {
        $in = [];
        foreach (['title', 'assignee', 'department_id', 'project_id', 'phase', 'priority', 'repeat', 'description'] as $c) {
            $in[$c] = (string) ($t[$c] ?? '');
        }
        [$nid, $err] = Records::save('tasks', $in + ['deadline' => '', 'status' => 'Cần làm', 'progress' => '0']);
        if ($nid && ($cl = self::reset($t)) !== null) {
            Records::pdo()->prepare('UPDATE ka_tasks SET checklist = ? WHERE id = ?')->execute([$cl, (int) $nid]);
        }
        if ($nid) {
            Records::log('tao', 'tasks', (int) $nid, 'Nhân bản từ việc "' . $t['title'] . '" (#' . (int) $t['id'] . ')');
        }
        return [$nid, $err];
    }

    /** Copy danh sách bước, bỏ hết dấu tick (cho việc lặp kỳ sau). */
    public static function reset(array $t): ?string
    {
        $it = self::items($t);
        return $it ? json_encode(array_map(static fn ($x) => ['t' => $x['t'], 'd' => false], $it), JSON_UNESCAPED_UNICODE) : null;
    }

    /** Thao tác: them (text), tick (i), xoa (i), xong (đánh dấu việc hoàn thành). Trả lỗi hoặc null. */
    public static function apply(array $t, string $op, string $text = '', int $i = -1): ?string
    {
        if (!self::canEdit($t)) {
            return 'Bạn không sửa các bước của việc này được.';
        }
        $id = (int) $t['id'];
        if ($op === 'xong') {
            return Records::setField('tasks', $id, 'status', 'Hoàn thành', 'Xong hết các bước');
        }
        $it = self::items($t);
        if ($op === 'them') {
            $lines = array_values(array_filter(array_map(static fn ($l) => trim(mb_substr(trim($l), 0, 150)), preg_split('/\r\n|\r|\n/', $text) ?: []), static fn ($l) => $l !== ''));
            if (!$lines) {
                return 'Nhập nội dung bước.';
            }
            if (count($it) + count($lines) > self::MAX) {
                return 'Tối đa ' . self::MAX . ' bước cho 1 việc.';
            }
            foreach ($lines as $l) {
                $it[] = ['t' => $l, 'd' => false];
            }
        } elseif ($op === 'tick' || $op === 'xoa') {
            if (!isset($it[$i])) {
                return 'Không tìm thấy bước này.';
            }
            if ($op === 'tick') {
                $it[$i]['d'] = !$it[$i]['d'];
            } else {
                array_splice($it, $i, 1);
            }
        } else {
            return 'Thao tác không hợp lệ.';
        }
        Records::pdo()->prepare('UPDATE ka_tasks SET checklist = ? WHERE id = ?')->execute([$it ? json_encode($it, JSON_UNESCAPED_UNICODE) : null, $id]);
        $me = Perm::me();
        if ($op === 'tick') {
            Records::log('sua', 'tasks', $id, ($it[$i]['d'] ? 'Xong bước: ' : 'Bỏ tick bước: ') . $it[$i]['t']);
        } elseif ($op === 'them') {
            Records::log('sua', 'tasks', $id, 'Thêm ' . count($lines) . ' bước vào việc "' . $t['title'] . '"');
            if (($t['assignee'] ?? '') !== '' && $t['assignee'] !== $me['username']) {
                Notify::send((string) $t['assignee'], 'tasks', $me['name'] . ' thêm ' . count($lines) . ' bước vào việc "' . $t['title'] . '"', url('ql', ['e' => 'tasks', 'id' => $id]) . '#cac-buoc');
            }
        }
        // Tiến độ = % bước đã xong (việc đã Hoàn thành giữ 100%).
        if ($it && ($t['status'] ?? '') !== 'Hoàn thành') {
            $pct = (string) round(count(array_filter($it, static fn ($x) => $x['d'])) * 100 / count($it));
            Records::setField('tasks', $id, 'progress', $pct, 'Các bước');
        }
        return null;
    }
}

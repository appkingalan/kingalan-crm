<?php
declare(strict_types=1);

/** Dạng thẻ (kanban) cho danh sách có cột giai đoạn / trạng thái: kéo thả thẻ để đổi giai đoạn. */
final class Board
{
    public const CONF = [
        'deals' => ['col' => 'stage', 'title' => 'name', 'sub' => ['customer_id', 'owner'], 'sum' => 'value'],
        'tasks' => ['col' => 'status', 'title' => 'title', 'sub' => ['assignee', 'deadline', 'priority'], 'sum' => null],
        'candidates' => ['col' => 'stage', 'title' => 'name', 'sub' => ['recruitment_id', 'interview_at', 'owner'], 'sum' => null],
        'cskh_cases' => ['col' => 'status', 'title' => 'title', 'sub' => ['customer_name', 'assignee', 'due_date'], 'sum' => null],
        'design_requests' => ['col' => 'status', 'title' => 'title', 'sub' => ['assignee', 'deadline', 'priority'], 'sum' => null],
        'contents' => ['col' => 'stage', 'title' => 'title', 'sub' => ['created_by', 'channel', 'owner', 'publish_at'], 'sum' => null],
        'campaigns' => ['col' => 'status', 'title' => 'name', 'sub' => ['channel', 'owner', 'end_date'], 'sum' => 'budget'],
        'recruitments' => ['col' => 'status', 'title' => 'position', 'sub' => ['department_id', 'owner', 'deadline'], 'sum' => null],
        'projects' => ['col' => 'status', 'title' => 'name', 'sub' => ['owner', 'deadline', 'progress'], 'sum' => null],
        'tickets' => ['col' => 'status', 'title' => 'title', 'sub' => ['category', 'priority', 'assignee'], 'sum' => null],
        'goals' => ['col' => 'status', 'title' => 'name', 'sub' => ['owner', 'deadline'], 'sum' => null],
        'ideas' => ['col' => 'status', 'title' => 'title', 'sub' => ['brand', 'priority', 'deadline'], 'sum' => null],
    ];
    public const LIMIT = 300;

    public static function conf(string $key): ?array
    {
        return self::CONF[$key] ?? null;
    }

    /** Gom dòng theo cột. @return array<string, array{rows:list<array>,sum:float}> */
    public static function columns(array $def, array $rows): array
    {
        $c = self::conf($def['key']);
        $out = [];
        foreach ($def['fields'][$c['col']]['options'] as $o) {
            $out[$o] = ['rows' => [], 'sum' => 0.0];
        }
        foreach ($rows as $r) {
            $k = (string) ($r[$c['col']] ?? '');
            if (!isset($out[$k])) {
                continue;
            }
            $out[$k]['rows'][] = $r;
            $out[$k]['sum'] += $c['sum'] ? (float) ($r[$c['sum']] ?? 0) : 0;
        }
        return $out;
    }

    /** Kéo thẻ sang cột khác. Trả về lỗi hoặc null. */
    public static function move(string $key, int $id, string $to): ?string
    {
        $c = self::conf($key);
        $def = Records::def($key);
        $row = $def && $c ? Records::find($key, $id) : null;
        if (!$row || !in_array($to, $def['fields'][$c['col']]['options'], true)) {
            return 'Không đổi được.';
        }
        if (!Perm::can(Perm::of($def)) || !Perm::canEdit($def, $row)) {
            return 'Bạn chỉ đổi được ' . $def['one'] . ' mình tạo / được giao, hoặc khi là quản lý.';
        }
        $err = Records::setField($key, $id, $c['col'], $to, 'kéo thả');
        if ($err === null && $key === 'tasks' && $to === 'Hoàn thành') {
            Records::pdo()->prepare('UPDATE ka_tasks SET progress = 100 WHERE id = ?')->execute([$id]);
        }
        return $err;
    }
}

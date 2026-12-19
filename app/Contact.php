<?php
declare(strict_types=1);

/**
 * Nhật ký liên hệ khách / NCC qua tin soạn sẵn (nút "... qua Zalo"): ghi vào ka_activity action 'zalo'
 * để người sau biết đã nhắc chưa, tránh nhắn trùng.
 */
final class Contact
{
    public const KINDS = [
        'xac-nhan' => 'Gửi xác nhận đơn qua Zalo',
        'nhac-no' => 'Nhắc nợ qua Zalo',
        'mua-lai' => 'Hỏi khách nhập thêm qua Zalo',
        'sinh-nhat' => 'Chúc sinh nhật qua Zalo',
        'ncc' => 'Gửi đơn đặt hàng cho NCC qua Zalo',
        'nhac-viec' => 'Nhắc người làm',
        'nhac-duyet' => 'Nhắc người duyệt',
    ];

    public static function log(string $entity, int $id, string $kind): void
    {
        Records::log(str_starts_with($kind, 'nhac-') ? 'nhac' : 'zalo', $entity, $id, self::KINDS[$kind] ?? $kind);
    }

    /** Lần liên hệ gần nhất (loại tuỳ chọn). @return array{summary:string,username:string,created_at:string}|null */
    public static function last(string $entity, int $id, ?string $kind = null): ?array
    {
        $sql = "SELECT summary, username, created_at FROM ka_activity WHERE action IN ('zalo', 'nhac') AND entity = ? AND record_id = ?";
        $args = [$entity, $id];
        if ($kind !== null) {
            $sql .= ' AND summary = ?';
            $args[] = self::KINDS[$kind] ?? $kind;
        }
        return Records::query($sql . ' ORDER BY id DESC LIMIT 1', $args)[0] ?? null;
    }

    /** "đã nhắc 19/12 14:20 (Hoàng)" hoặc ''. */
    public static function note(string $entity, int $id, string $kind, string $verb = 'đã nhắc'): string
    {
        $l = self::last($entity, $id, $kind);
        if (!$l) {
            return '';
        }
        $t = strtotime((string) $l['created_at']);
        return $verb . ' ' . date(date('Y', $t) === date('Y') ? 'd/m H:i' : 'd/m/Y', $t) . ' (' . (Users::names()[$l['username']] ?? $l['username']) . ')';
    }

    /** Người nhận lời nhắc (người làm việc / người duyệt) nếu người đang xem được nhắc, null nếu không. */
    public static function nudgeTarget(string $entity, array $row): ?string
    {
        $me = (string) Perm::me()['username'];
        $mine = Perm::isManager() || ($row['created_by'] ?? '') === $me;
        $to = match ($entity) {
            'tasks' => ($row['status'] ?? '') !== 'Hoàn thành' ? (string) ($row['assignee'] ?? '') : '',
            'approvals' => ($row['status'] ?? '') === 'Chờ duyệt' ? (string) ($row['approver'] ?? '') : '',
            default => '',
        };
        return $mine && $to !== '' && $to !== $me ? $to : null;
    }
}

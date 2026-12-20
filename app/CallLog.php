<?php
declare(strict_types=1);

/** Ghi lại cuộc gọi / liên hệ khách ngay trên hồ sơ 360°: bình luận "📞 …" (tính vào Liên hệ gần nhất) + hẹn gọi lại = việc cho người ghi. */
final class CallLog
{
    public const OUTCOMES = ['Khách quan tâm', 'Đã chốt đơn', 'Hẹn gọi lại', 'Không nghe máy', 'Khách chưa có nhu cầu', 'Sai số / thuê bao'];
    private const PREFIX = '📞 ';

    /** @return array{0:?string,1:?int} [lỗi, id việc hẹn gọi lại] */
    public static function add(array $c, string $outcome, string $note, string $next): array
    {
        if (!in_array($outcome, self::OUTCOMES, true)) {
            return ['Chọn kết quả cuộc gọi.', null];
        }
        $note = trim(mb_substr(str_replace(["\r", "\n"], ' ', $note), 0, 300));
        if ($next !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $next) || $next < date('Y-m-d'))) {
            return ['Ngày hẹn gọi lại phải từ hôm nay trở đi.', null];
        }
        $id = (int) $c['id'];
        $me = Perm::me();
        $body = self::PREFIX . $outcome . ($note !== '' ? ': ' . $note : '') . ($next !== '' ? ' · hẹn gọi lại ' . date('d/m', strtotime($next)) : '');
        Records::pdo()->prepare('INSERT INTO ka_comments (entity, record_id, username, body) VALUES (?, ?, ?, ?)')->execute(['customers', $id, (string) $me['username'], $body]);
        Records::log('goi', 'customers', $id, 'Ghi cuộc gọi "' . $c['name'] . '": ' . $outcome);
        try { // ô "Hẹn liên hệ lại" của khách: có hẹn mới => ghi ngày; gọi xong mà hẹn cũ đã tới => xoá để không nhắc nữa
            if ($next !== '') {
                Records::pdo()->prepare('UPDATE ka_customers SET next_contact = ? WHERE id = ?')->execute([$next, $id]);
            } else {
                Records::pdo()->prepare('UPDATE ka_customers SET next_contact = NULL WHERE id = ? AND next_contact <= CURDATE()')->execute([$id]);
            }
        } catch (Throwable) {
        }
        $tid = null;
        if ($next !== '') {
            [$tid, $err] = Records::save('tasks', ['title' => 'Gọi lại ' . $c['name'] . (!empty($c['phone']) ? ' (' . $c['phone'] . ')' : '') . ($note !== '' ? ' - ' . mb_strimwidth($note, 0, 60, '…') : ''),
                'assignee' => (string) $me['username'], 'deadline' => $next . ' 09:00', 'priority' => 'Bình thường', 'status' => 'Cần làm',
                'description' => 'Hẹn từ cuộc gọi ' . date('d/m H:i') . ' (' . $outcome . '). Khách: ' . url('ql', ['e' => 'customers', 'id' => $id])]);
            if ($err) {
                return ['Đã ghi cuộc gọi nhưng chưa tạo được việc hẹn: ' . $err, null];
            }
        }
        return [null, $tid ? (int) $tid : null];
    }

    /** Vài cuộc gọi gần nhất. @return list<array{body:string,username:string,created_at:string}> */
    public static function recent(int $cid, int $n = 3): array
    {
        return Records::query("SELECT body, username, created_at FROM ka_comments WHERE entity = 'customers' AND record_id = ? AND body LIKE ? ORDER BY id DESC LIMIT " . max(1, $n), [$cid, self::PREFIX . '%']);
    }
}

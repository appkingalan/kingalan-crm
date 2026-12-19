<?php
declare(strict_types=1);

/** Tuyển dụng: đếm ứng viên theo giai đoạn của một vị trí, cập nhật "Đã tuyển được" theo số ứng viên Nhận việc. */
final class Recruiting
{
    public const STAGES = ['Mới', 'Đã liên hệ', 'Hẹn phỏng vấn', 'Đạt', 'Nhận việc', 'Loại'];

    public static function recount(int $rid): void
    {
        $r = Records::query('SELECT id, quantity, hired, status FROM ka_recruitments WHERE id = ?', [$rid])[0] ?? null;
        if (!$r) {
            return;
        }
        $n = (int) (Records::query("SELECT COUNT(*) n FROM ka_candidates WHERE recruitment_id = ? AND stage = 'Nhận việc'", [$rid])[0]['n'] ?? 0);
        if ($n === (int) $r['hired'] && !($n >= max(1, (int) $r['quantity']) && $r['status'] !== 'Đã tuyển đủ')) {
            return;
        }
        $st = $n >= max(1, (int) $r['quantity']) ? 'Đã tuyển đủ' : ($r['status'] === 'Đã tuyển đủ' ? 'Phỏng vấn' : $r['status']);
        Records::pdo()->prepare('UPDATE ka_recruitments SET hired = ?, status = ? WHERE id = ?')->execute([$n, $st, $rid]);
        Records::log('sua', 'recruitments', $rid, 'Đã tuyển được: ' . (int) $r['hired'] . ' → ' . $n . ($st !== $r['status'] ? '; trạng thái ' . $r['status'] . ' → ' . $st : '') . ' (tự cập nhật theo ứng viên)');
    }

    /** @return array<string, int> giai đoạn => số ứng viên */
    public static function funnel(int $rid): array
    {
        $out = array_fill_keys(self::STAGES, 0);
        foreach (Records::query('SELECT stage, COUNT(*) n FROM ka_candidates WHERE recruitment_id = ? GROUP BY stage', [$rid]) as $r) {
            if (isset($out[$r['stage']])) {
                $out[$r['stage']] = (int) $r['n'];
            }
        }
        return $out;
    }
}

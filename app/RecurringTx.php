<?php
declare(strict_types=1);

/**
 * Thu – chi cố định hằng tháng (tiền nhà, điện, internet, phần mềm...): phiếu gốc có "Lặp lại = Hằng tháng",
 * mỗi tháng tới đúng ngày CRM tạo 1 phiếu mới trạng thái "Chờ duyệt" (người duyệt bấm ghi sổ khi đã trả), ghi chú "Lặp hằng tháng từ <số phiếu gốc>".
 * Chỉ phiếu gốc sinh phiếu mới (phiếu sinh ra để "Không lặp"), muốn đổi số tiền thì sửa phiếu gốc.
 */
final class RecurringTx
{
    public const TAG = 'Lặp hằng tháng từ ';

    /** Ngày đến hạn của phiếu gốc trong tháng của $now (giữ ngày, tháng thiếu ngày thì lấy cuối tháng). */
    public static function dueDate(string $origin, int $now): string
    {
        $day = (int) date('j', strtotime($origin));
        $last = (int) date('t', $now);
        return date('Y-m-', $now) . str_pad((string) min($day, $last), 2, '0', STR_PAD_LEFT);
    }

    /** @return list<string> */
    public static function cron(?int $now = null): array
    {
        $now ??= time();
        $today = date('Y-m-d', $now);
        $out = [];
        foreach (Records::query("SELECT * FROM ka_transactions WHERE `repeat` = 'Hằng tháng' AND status <> 'Đã huỷ' AND tx_date < ?", [date('Y-m-01', $now)]) as $t) {
            $due = self::dueDate((string) $t['tx_date'], $now);
            if ($due > $today) {
                continue;
            }
            $tag = self::TAG . $t['code'];
            if ((int) Records::scalar('SELECT COUNT(*) FROM ka_transactions WHERE note LIKE ? AND tx_date >= ? AND tx_date <= ?', ['%' . $tag . '%', date('Y-m-01', $now), date('Y-m-t', $now)]) > 0) {
                continue;
            }
            $in = [];
            foreach (['kind', 'category', 'amount', 'account', 'partner', 'customer_id'] as $c) {
                $in[$c] = (string) ($t[$c] ?? '');
            }
            [$id, $err] = Records::save('transactions', $in + ['tx_date' => $due, 'status' => 'Chờ duyệt', 'repeat' => 'Không lặp',
                'note' => trim($tag . '. ' . preg_replace('/^' . preg_quote(self::TAG, '/') . '\S+\.?\s*/u', '', (string) ($t['note'] ?? '')))]);
            if ($err) {
                continue;
            }
            $msg = ($t['kind'] === 'Thu' ? 'Phiếu thu' : 'Phiếu chi') . ' cố định "' . $t['category'] . ($t['partner'] ? ' - ' . $t['partner'] : '') . '" ' . vnd((float) $t['amount']) . ' tháng ' . date('m/Y', $now) . ' đã tạo, chờ duyệt ghi sổ';
            foreach (array_unique(array_filter([Finance::cfo(), Finance::ceo(), (string) ($t['created_by'] ?? '')])) as $u) {
                Notify::send($u, 'wallet', $msg, url('ql', ['e' => 'transactions', 'id' => $id]));
            }
            $out[] = $msg;
        }
        return $out;
    }
}

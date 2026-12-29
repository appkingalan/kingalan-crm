<?php
declare(strict_types=1);

/**
 * Sổ quỹ: thu chi theo từng tài khoản (Tiền mặt / Ngân hàng / Ví sàn), số dư đầu kỳ, luỹ kế từng dòng, cuối kỳ.
 * Số dư đầu: kế toán khai một lần cho mỗi tài khoản (ngày + số tiền, ka_settings cash_opening);
 * phiếu từ ngày đó trở đi cộng dồn. Chỉ phiếu "Đã ghi sổ" được tính.
 */
final class CashBook
{
    public const ACCOUNTS = ['Tiền mặt', 'Ngân hàng', 'Ví sàn TMĐT'];

    /** @return array<string, array{date: string, amount: float}> */
    public static function openings(): array
    {
        $raw = json_decode((string) Settings::get('cash_opening', ''), true);
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $acc => $o) {
            if (in_array($acc, self::ACCOUNTS, true) && is_array($o) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($o['date'] ?? ''))) {
                $out[$acc] = ['date' => (string) $o['date'], 'amount' => (float) ($o['amount'] ?? 0)];
            }
        }
        return $out;
    }

    /** CEO, CFO hoặc quản lý có quyền Tài chính. */
    public static function canSet(): bool
    {
        return Perm::isAdmin() || (Perm::grants('tq-tai-chinh') && (Perm::isManager() || Finance::cfo() === (Perm::me()['username'] ?? '')));
    }

    public static function setOpening(string $acc, string $date, float $amount): bool
    {
        if (!in_array($acc, self::ACCOUNTS, true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $all = self::openings();
        $all[$acc] = ['date' => $date, 'amount' => $amount];
        Settings::set('cash_opening', json_encode($all, JSON_UNESCAPED_UNICODE));
        return true;
    }

    /** Số dư tài khoản ngay trước ngày $day. Trước ngày khai số dư đầu, tài khoản chưa theo dõi = 0. */
    public static function balanceBefore(string $acc, string $day): float
    {
        $o = self::openings()[$acc] ?? null;
        if ($o && $day <= $o['date']) {
            return 0.0;
        }
        $r = Records::query("SELECT COALESCE(SUM(CASE WHEN kind = 'Thu' THEN amount ELSE -amount END), 0) v FROM ka_transactions
            WHERE status = 'Đã ghi sổ' AND account = ? AND tx_date >= ? AND tx_date < ?", [$acc, $o['date'] ?? '1900-01-01', $day]);
        return ($o['amount'] ?? 0.0) + (float) ($r[0]['v'] ?? 0);
    }

    /**
     * Sổ một tài khoản (hoặc '' = tất cả) trong [from, to], luỹ kế từng dòng.
     * Phiếu trước ngày khai số dư đầu của tài khoản không tính (đã nằm trong số dư khai báo);
     * nếu ngày khai nằm trong kỳ, sổ có thêm dòng "Số dư đầu khai báo".
     * @return array{open: float, rows: list<array>, thu: float, chi: float, close: float}
     */
    public static function book(string $acc, string $from, string $to): array
    {
        $accs = $acc === '' ? self::ACCOUNTS : [$acc];
        $ops = self::openings();
        $open = 0.0;
        foreach ($accs as $a) {
            $open += self::balanceBefore($a, $from);
        }
        $ph = implode(',', array_fill(0, count($accs), '?'));
        $rows = Records::query("SELECT id, code, tx_date, kind, category, amount, account, partner, note FROM ka_transactions
            WHERE status = 'Đã ghi sổ' AND account IN ($ph) AND tx_date BETWEEN ? AND ? ORDER BY tx_date, id", [...$accs, $from, $to]);
        $rows = array_values(array_filter($rows, static fn ($r) => !isset($ops[$r['account']]) || $r['tx_date'] >= $ops[$r['account']]['date']));
        foreach ($accs as $a) {
            if (isset($ops[$a]) && $ops[$a]['date'] >= $from && $ops[$a]['date'] <= $to) {
                $rows[] = ['id' => 0, 'code' => '', 'tx_date' => $ops[$a]['date'], 'kind' => 'Đầu', 'category' => 'Số dư đầu khai báo', 'amount' => $ops[$a]['amount'], 'account' => $a, 'partner' => '', 'note' => ''];
            }
        }
        // Theo ngày; trong ngày: số dư khai báo trước, rồi thu, rồi chi.
        usort($rows, static fn ($x, $y) => [$x['tx_date'], ['Đầu' => 0, 'Thu' => 1, 'Chi' => 2][$x['kind']] ?? 3, (int) $x['id']]
            <=> [$y['tx_date'], ['Đầu' => 0, 'Thu' => 1, 'Chi' => 2][$y['kind']] ?? 3, (int) $y['id']]);
        $bal = $open;
        $thu = $chi = 0.0;
        foreach ($rows as &$r) {
            $amt = (float) $r['amount'];
            if ($r['kind'] === 'Chi') {
                $chi += $amt;
                $bal -= $amt;
            } else {
                $thu += $r['kind'] === 'Thu' ? $amt : 0.0;
                $bal += $amt;
            }
            $r['balance'] = $bal;
        }
        unset($r);
        return ['open' => $open, 'rows' => $rows, 'thu' => $thu, 'chi' => $chi, 'close' => $bal];
    }

    /** Số dư hiện tại từng tài khoản + phát sinh tháng này. @return list<array{acc: string, balance: float, thu: float, chi: float, set: bool}> */
    public static function balances(?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));
        $m1 = date('Y-m-01', strtotime($today));
        $ops = self::openings();
        $out = [];
        foreach (self::ACCOUNTS as $a) {
            $since = isset($ops[$a]) ? max($m1, $ops[$a]['date']) : $m1;
            $r = Records::query("SELECT COALESCE(SUM(CASE WHEN kind = 'Thu' THEN amount END), 0) thu, COALESCE(SUM(CASE WHEN kind = 'Chi' THEN amount END), 0) chi
                FROM ka_transactions WHERE status = 'Đã ghi sổ' AND account = ? AND tx_date BETWEEN ? AND ?", [$a, $since, $today])[0] ?? [];
            $out[] = ['acc' => $a, 'balance' => self::balanceBefore($a, $tomorrow), 'thu' => (float) ($r['thu'] ?? 0), 'chi' => (float) ($r['chi'] ?? 0), 'set' => isset($ops[$a])];
        }
        return $out;
    }
}

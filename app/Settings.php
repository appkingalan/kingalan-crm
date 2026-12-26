<?php
declare(strict_types=1);

/** Cấu hình do quản trị đặt trên web (lưu MySQL, bảng ka_settings). Không chứa bí mật. */
final class Settings
{
    private static ?array $cache = null;

    public static function get(string $k, ?string $default = null): ?string
    {
        if (self::$cache === null) {
            self::$cache = Records::ready() ? array_column(Records::query('SELECT k, v FROM ka_settings'), 'v', 'k') : [];
        }
        return self::$cache[$k] ?? $default;
    }

    public static function set(string $k, ?string $v): void
    {
        Records::pdo()->prepare('REPLACE INTO ka_settings (k, v, updated_by) VALUES (?, ?, ?)')->execute([$k, $v, Perm::me()['username']]);
        self::$cache = null;
    }
}

/** Phân cấp duyệt chi: CFO duyệt trong hạn mức CEO đặt, vượt hạn mức => CEO duyệt. */
final class Finance
{
    public const PAY_KINDS = ['Thanh toán', 'Mua hàng', 'Ngân sách', 'Tạm ứng lương'];

    /** Hạn mức (đồng) mỗi khoản CFO được tự duyệt. 0 = chưa đặt (mọi khoản lên CEO). */
    public static function limit(): int
    {
        return (int) Settings::get('cfo_limit', '0');
    }

    private static function accountOf(string $code): ?string
    {
        $u = Records::query('SELECT username FROM ka_employees WHERE code = ? AND username IS NOT NULL AND username <> \'\'', [$code])[0]['username'] ?? null;
        return $u && isset(Users::names()[$u]) ? $u : null;
    }

    public static function cfo(): ?string
    {
        return self::accountOf('KA014');
    }

    public static function ceo(): ?string
    {
        return self::accountOf('KA000');
    }

    public static function isPayment(array $a): bool
    {
        return in_array($a['kind'] ?? '', self::PAY_KINDS, true);
    }

    /** Ai duyệt khoản chi này. */
    public static function route(int $amount): ?string
    {
        $lim = self::limit();
        return $lim > 0 && $amount <= $lim && self::cfo() ? self::cfo() : self::ceo();
    }

    /** Người đang đăng nhập có được duyệt phiếu này không (xét hạn mức). Trả về lý do nếu không. */
    public static function blocks(array $a, string $username): ?string
    {
        if (!self::isPayment($a) || Perm::isAdmin()) {
            return null;
        }
        if (($a['created_by'] ?? null) === $username) {
            return 'Không tự duyệt khoản chi do chính mình đề xuất, cần CEO duyệt.';
        }
        if ($username !== self::cfo() && !Perm::isManager()) {
            return 'Khoản chi chỉ CFO (trong hạn mức) hoặc CEO duyệt được.';
        }
        if ((int) $a['amount'] > self::limit()) {
            return 'Khoản ' . vnd((float) $a['amount']) . ' vượt hạn mức được duyệt (' . vnd(self::limit()) . '), cần CEO duyệt.';
        }
        return null;
    }

    /** Doanh thu đơn đã đồng bộ của một sàn trong kỳ (đơn vị đồng; sàn chưa nối => 0). */
    public static function platformRevenue(string $platform, string $from, string $to): int
    {
        $table = ['TikTok Shop' => 'tiktok_orders', 'Shopee' => 'shopee_orders'][$platform] ?? null;
        if (!$table) {
            return 0;
        }
        try {
            return (int) Records::scalar("SELECT COALESCE(SUM(total_amount),0) FROM $table WHERE create_time >= ? AND create_time < ? AND order_status NOT IN ('CANCELLED','CANCEL','UNPAID','IN_CANCEL')",
                [strtotime($from), strtotime($to . ' +1 day')]);
        } catch (Throwable) {
            return 0;
        }
    }
}

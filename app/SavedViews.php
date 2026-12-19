<?php
declare(strict_types=1);

/** Bộ lọc đã lưu trên danh sách (riêng từng người): ka_settings 'loc_<username>' = {entity: [{n, q}]}. */
final class SavedViews
{
    public const MAX = 8;

    private static function key(): string
    {
        return 'loc_' . Perm::me()['username'];
    }

    private static function all(): array
    {
        $a = json_decode((string) Settings::get(self::key(), ''), true);
        return is_array($a) ? $a : [];
    }

    /** @return list<array{n:string,q:array<string,string>}> */
    public static function get(string $e): array
    {
        return array_values(array_filter(self::all()[$e] ?? [], static fn ($v) => is_array($v) && isset($v['n'], $v['q']) && is_array($v['q'])));
    }

    /** Chỉ giữ tham số lọc dạng chữ ngắn (bỏ trang, csrf). */
    public static function clean(string $e, array $q): array
    {
        $out = ['e' => $e];
        foreach ($q as $k => $v) {
            if (is_string($k) && is_scalar($v) && preg_match('/^[a-z_]{1,20}$/', $k) && !in_array($k, ['p', 'e', 'pg', 'id', '_csrf'], true) && (string) $v !== '') {
                $out[$k] = mb_substr((string) $v, 0, 100);
            }
        }
        return $out;
    }

    public static function add(string $e, string $name, array $q): ?string
    {
        $name = trim(mb_substr($name, 0, 40));
        $q = self::clean($e, $q);
        if ($name === '' || count($q) < 2) {
            return 'Đặt tên và chọn ít nhất 1 điều kiện lọc.';
        }
        $all = self::all();
        $list = array_values(array_filter(self::get($e), static fn ($v) => $v['n'] !== $name)); // trùng tên = ghi đè
        if (count($list) >= self::MAX) {
            return 'Tối đa ' . self::MAX . ' bộ lọc mỗi danh sách, xoá bớt trước.';
        }
        $list[] = ['n' => $name, 'q' => $q];
        $all[$e] = $list;
        Settings::set(self::key(), json_encode($all, JSON_UNESCAPED_UNICODE));
        return null;
    }

    public static function remove(string $e, int $i): void
    {
        $all = self::all();
        $list = self::get($e);
        array_splice($list, $i, 1);
        $all[$e] = $list;
        Settings::set(self::key(), json_encode($all, JSON_UNESCAPED_UNICODE));
    }

    /** Bộ lọc đang xem có khớp 1 bộ đã lưu không (so tham số, không kể thứ tự). */
    public static function same(array $a, array $b): bool
    {
        ksort($a);
        ksort($b);
        return array_map('strval', $a) === array_map('strval', $b);
    }
}

<?php
declare(strict_types=1);

/**
 * Báo ngay khi khách nhắn tin tới (TikTok Shop, Shopee, Facebook, Zalo OA) cho người trực CSKH + quản lý.
 * - bin/cs-watch.php (cron mỗi phút) dò nhanh trang đầu danh sách hội thoại từng kênh rồi gọi run().
 * - run() chỉ nhìn tin đã lưu trong cs_msgs nên tin về bằng đường nào (dò nhanh, đồng bộ 10 phút, webhook Zalo) cũng báo đúng 1 lần
 *   (cs_convs.notified_at = giờ của tin khách mới nhất đã báo).
 */
final class CsNotify
{
    /** Tin khách cũ hơn mức này không báo nữa (lấy lịch sử cũ, máy chủ vừa chạy lại). */
    private const FRESH = 3600;
    /** Tin của shop đến trong vòng ngần này giây sau tin khách coi là trả lời tự động, vẫn báo người trực. */
    private const ROBOT = 10;

    /** Người nhận: quản lý + tài khoản có quyền Kinh doanh / TMĐT. @return list<string> */
    public static function people(): array
    {
        $out = [];
        foreach (Users::all(true) as $u) {
            $mods = array_map('trim', explode(',', (string) $u['modules']));
            if (in_array($u['level'], ['admin', 'manager'], true) || array_intersect(['kinh-doanh', 'tmdt'], $mods)) {
                $out[] = (string) $u['username'];
            }
        }
        return $out;
    }

    public static function link(string $platform, string $account, string $conv): string
    {
        return url('tin-nhan-kh', ['tab' => $platform, 'a' => $account, 'c' => $conv]);
    }

    /** Hội thoại có tin khách mới, chưa ai trả lời, chưa báo. @return list<array> */
    public static function pending(int $now): array
    {
        $rows = CsInbox::q("SELECT m.platform, m.account, m.conv_id, m.type, m.content, m.from_buyer, m.sender_name, m.sent_by, m.create_time, c.buyer_name, c.notified_at
            FROM cs_msgs m JOIN cs_convs c ON c.platform = m.platform AND c.account = m.account AND c.id = m.conv_id
            WHERE m.create_time > ? AND m.type <> 'SYSTEM' ORDER BY m.create_time, m.id", [$now - self::FRESH]);
        $conv = [];
        foreach ($rows as $r) {
            $k = $r['platform'] . '|' . $r['account'] . '|' . $r['conv_id'];
            $t = (int) $r['create_time'];
            $c = json_decode((string) $r['content'], true) ?: [];
            if ((int) $r['from_buyer']) {
                if (str_starts_with((string) ($c['text'] ?? ''), 'Khách đang xem ')) {
                    continue; // TikTok tự gắn khi khách mở khung chat, chưa phải tin nhắn
                }
                if ($t > (int) $r['notified_at']) {
                    $conv[$k] = ['n' => ($conv[$k]['n'] ?? 0) + 1, 'last' => $t, 'text' => CsInbox::preview((string) $r['type'], $c)] + $r;
                }
            } elseif (isset($conv[$k]) && ((string) $r['sent_by'] !== '' || ($r['sender_name'] !== 'Trả lời tự động' && $t > $conv[$k]['last'] + self::ROBOT))) {
                unset($conv[$k]); // đã có người trả lời
            }
        }
        return array_values($conv);
    }

    /** Báo các tin khách mới. @return int số hội thoại vừa báo */
    public static function run(?int $now = null): int
    {
        $now ??= time();
        $new = [];
        $claim = CsInbox::db()->prepare('UPDATE cs_convs SET notified_at = ? WHERE platform = ? AND account = ? AND id = ? AND notified_at < ?');
        foreach (self::pending($now) as $c) {
            $claim->execute([$c['last'], $c['platform'], $c['account'], $c['conv_id'], $c['last']]);
            if ($claim->rowCount() === 1) { // 2 tiến trình cùng thấy 1 tin: chỉ 1 bên báo
                $new[] = $c;
            }
        }
        if (!$new) {
            return 0;
        }
        $msgs = [];
        if (count($new) > 3) { // nhiều khách nhắn cùng lúc: gộp 1 thông báo
            $names = array_slice(array_filter(array_column($new, 'buyer_name')), 0, 3);
            $msgs[] = [count($new) . ' khách vừa nhắn tin' . ($names ? ': ' . implode(', ', $names) . '...' : ''),
                url('tin-nhan-kh', ['tab' => $new[0]['platform'], 'loc' => 'unreplied']), 'Khách nhắn tin'];
        } else {
            foreach ($new as $c) {
                $pf = CsInbox::PLATFORMS[$c['platform']] ?? $c['platform'];
                $msgs[] = [($c['buyer_name'] !== '' ? $c['buyer_name'] : 'Khách') . ' (' . $pf . '): ' . (mb_strimwidth($c['text'], 0, 160, '…') ?: '[Tin nhắn]') . ($c['n'] > 1 ? ' (' . $c['n'] . ' tin)' : ''),
                    self::link((string) $c['platform'], (string) $c['account'], (string) $c['conv_id']), 'Khách nhắn trên ' . $pf];
            }
        }
        foreach (self::people() as $u) {
            foreach ($msgs as [$body, $link, $title]) {
                Notify::message($u, $body, $link, $title);
            }
        }
        WebPush::flush();
        return count($new);
    }

    /** Đã có người trả lời: tắt thông báo về hội thoại này ở mọi tài khoản. */
    public static function clear(string $platform, string $account, string $conv): void
    {
        try {
            Records::pdo()?->prepare('UPDATE ka_notifications SET read_at = NOW() WHERE read_at IS NULL AND link = ?')->execute([self::link($platform, $account, $conv)]);
        } catch (Throwable) {
        }
    }

    /**
     * Dò nhanh tin mới: mỗi kênh chỉ hỏi trang đầu danh sách hội thoại. Không tự làm mới token (đồng bộ 10 phút lo),
     * để hai tiến trình không cùng dùng 1 refresh token. Zalo đi bằng webhook.
     * @return array<string,array{ok:int,msgs:int,errors:list<string>}>
     */
    public static function watch(int $deadline, bool $all = false): array
    {
        $jobs = [];
        if (TikTokShop::configured()) {
            foreach (TikTokShop::shops() as $s) {
                $jobs[] = ['tiktok', (string) $s['shop_id'], (int) $s['token_expires_at'], static fn () => CsTikTok::sync($s, $deadline, true)];
            }
        }
        if (Shopee::configured()) {
            foreach (Shopee::shops() as $s) {
                $jobs[] = ['shopee', (string) $s['shop_id'], (int) $s['token_expires_at'], static fn () => CsShopee::sync($s, $deadline, true)];
            }
        }
        if (Facebook::configured()) {
            foreach (Facebook::pages() as $i => $s) { // Facebook giới hạn số lần gọi theo trang: mỗi trang 2 phút / lần
                if ($all || $i % 2 === intdiv(time(), 60) % 2) {
                    $jobs[] = ['facebook', (string) $s['page_id'], PHP_INT_MAX, static fn () => CsFacebook::sync($s, $deadline, true)];
                }
            }
        }
        $out = [];
        foreach ($jobs as [$pf, $id, $exp, $fn]) {
            if (time() > $deadline - 8) {
                break;
            }
            if ($exp <= time() + 60) {
                continue; // chờ lượt đồng bộ 10 phút làm mới token
            }
            $st = CsInbox::q('SELECT error, tried_at FROM cs_state WHERE platform = ? AND account = ?', [$pf, $id])[0] ?? null;
            if (!$all && $st && $st['error'] !== null && (int) $st['tried_at'] > time() - 540) {
                continue; // vừa lỗi (VD thiếu quyền): đừng hỏi dồn
            }
            $out[$pf] ??= ['ok' => 0, 'msgs' => 0, 'errors' => []];
            try {
                $r = $fn();
                CsInbox::setState($pf, $id, null);
                $out[$pf]['ok']++;
                $out[$pf]['msgs'] += $r['msgs'];
            } catch (Throwable $e) {
                $msg = CsInbox::friendly($pf, $e->getMessage());
                CsInbox::setState($pf, $id, $msg);
                $out[$pf]['errors'][] = $msg;
            }
        }
        return $out;
    }
}

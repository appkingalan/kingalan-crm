<?php
declare(strict_types=1);

/**
 * Tin nhắn khách hàng TikTok Shop (Customer Service API 202309), dùng chung app CRM + token shop của TikTokShop.
 *   GET  /customer_service/202309/conversations                       (danh sách, có người mua: tên + ảnh)
 *   GET  /customer_service/202309/conversations/{id}/messages          (tin: chữ, ảnh, video, thẻ sản phẩm / đơn...)
 *   POST /customer_service/202309/conversations/{id}/messages          (gửi chữ)
 *   POST /customer_service/202309/conversations/{id}/messages/read     (đánh dấu đã đọc)
 * Quyền app: Customer Service.
 */
final class CsTikTok
{
    private const CONVS = '/customer_service/202309/conversations';
    private const MSGS = '/customer_service/202309/conversations/%s/messages';
    private const READ = '/customer_service/202309/conversations/%s/messages/read';

    /** Chuẩn hoá 1 tin TikTok về dạng chung. */
    public static function normalize(array $m): ?array
    {
        $id = (string) ($m['id'] ?? '');
        if ($id === '' || (array_key_exists('is_visible', $m) && !$m['is_visible'])) {
            return null;
        }
        $c = json_decode((string) ($m['content'] ?? ''), true);
        $c = is_array($c) ? $c : [];
        $role = strtoupper((string) ($m['sender']['role'] ?? ''));
        $t = strtoupper((string) ($m['type'] ?? ''));
        [$type, $content] = match ($t) {
            'TEXT' => ['TEXT', ['text' => (string) ($c['content'] ?? '')]],
            'IMAGE' => ['IMAGE', ['image' => (string) ($c['url'] ?? '')]],
            'EMOTICONS' => ['STICKER', ['image' => (string) ($c['url'] ?? $c['image_url'] ?? '')]],
            'VIDEO' => ['VIDEO', ['video' => (string) ($c['url'] ?? ''), 'cover' => (string) ($c['cover'] ?? '')]],
            'PRODUCT_CARD', 'BUYER_ENTER_FROM_PRODUCT' => ['PRODUCT', ['product_id' => (string) ($c['product_id'] ?? ''), 'text' => $t === 'BUYER_ENTER_FROM_PRODUCT' ? 'Khách đang xem sản phẩm' : '']],
            'ORDER_CARD', 'BUYER_ENTER_FROM_ORDER' => ['ORDER', ['order_id' => (string) ($c['order_id'] ?? ''), 'text' => $t === 'BUYER_ENTER_FROM_ORDER' ? 'Khách đang xem đơn hàng' : '']],
            'RETURN_REFUND_CARD' => ['ORDER', ['order_id' => (string) ($c['order_id'] ?? ''), 'text' => 'Yêu cầu trả hàng / hoàn tiền']],
            'COUPON_CARD' => ['OTHER', ['text' => '[Phiếu giảm giá ' . ($c['coupon_id'] ?? '') . ']']],
            'ALLOCATED_SERVICE', 'NOTIFICATION', 'BUYER_ENTER_FROM_TRANSFER' => ['SYSTEM', ['text' => (string) ($c['content'] ?? '')]],
            default => ['OTHER', ['text' => trim((string) ($m['plaintext'] ?? '')) ?: '[Tin dạng ' . $t . ', xem trên Seller Center]']],
        };
        if ($type === 'PRODUCT') {
            $info = CsInbox::productInfo('tiktok', $content['product_id']);
            $content['title'] = $info['title'] ?? self::plainName((string) ($m['plaintext'] ?? ''));
            $content['image'] = $info['image'] ?? '';
            $content['link'] = 'https://www.tiktok.com/view/product/' . rawurlencode($content['product_id']);
        }
        if (in_array($role, ['SYSTEM', 'ROBOT'], true) && $type === 'TEXT') {
            $type = $role === 'ROBOT' ? 'TEXT' : 'SYSTEM';
        }
        return ['id' => $id, 'type' => $type, 'content' => $content, 'from_buyer' => $role === 'BUYER',
            'sender_name' => $role === 'ROBOT' ? 'Trả lời tự động' : (string) ($m['sender']['nickname'] ?? ''), 'create_time' => (int) ($m['create_time'] ?? 0)];
    }

    private static function plainName(string $plain): string
    {
        return preg_match('/Product name:\s*([^;\n]+)/u', $plain, $mm) ? trim($mm[1]) : '';
    }

    /**
     * Lấy tin của 1 hội thoại, mới nhất trước. $pages = số trang 20 tin (0 = lấy hết lịch sử).
     * Lấy hết mà xong trước $deadline thì đánh dấu full_at.
     */
    public static function fetchMessages(array $shop, string $convId, int $pages = 1, int $deadline = 0): int
    {
        $acc = (string) $shop['shop_id'];
        $n = 0;
        $token = '';
        $done = false;
        for ($i = 0; $pages === 0 || $i < $pages; $i++) {
            if ($deadline && time() > $deadline - 3) {
                break;
            }
            $res = TikTokShop::shopCall($shop, 'GET', sprintf(self::MSGS, rawurlencode($convId)),
                ['page_size' => 10, 'locale' => 'vi-VN', 'need_plaintext' => 'true'] + ($token !== '' ? ['page_token' => $token] : []));
            $n += CsInbox::saveMessages('tiktok', $acc, $convId, array_values(array_filter(array_map([self::class, 'normalize'], $res['messages'] ?? []))));
            $token = (string) ($res['next_page_token'] ?? '');
            if ($token === '' || !($res['messages'] ?? [])) {
                $done = true;
                break;
            }
            if ($i >= 500) { // chặn vòng lặp vô hạn nếu TikTok trả mãi cùng một trang
                break;
            }
        }
        CsInbox::refreshLast('tiktok', $acc, $convId);
        if ($done) {
            CsInbox::exec("UPDATE cs_convs SET full_at = ? WHERE platform = 'tiktok' AND account = ? AND id = ?", [time(), $acc, $convId]);
        }
        return $n;
    }

    /** Ghi 1 hội thoại từ danh sách TikTok. @return array{0:?array,1:int,2:int} [dòng cũ, last_time, unread] */
    private static function saveConvRow(string $acc, array $c): array
    {
        $id = (string) $c['id'];
        $buyer = [];
        foreach ($c['participants'] ?? [] as $p) {
            if (strtoupper((string) ($p['role'] ?? '')) === 'BUYER') {
                $buyer = $p;
            }
        }
        $last = self::normalize($c['latest_message'] ?? []);
        $lastTime = (int) ($c['latest_message']['create_time'] ?? $c['create_time'] ?? 0);
        $unread = (int) ($c['unread_count'] ?? 0);
        $old = CsInbox::saveConv('tiktok', $acc, $id, [
            'buyer_id' => (string) ($buyer['user_id'] ?? $buyer['im_user_id'] ?? ''), 'buyer_name' => (string) ($buyer['nickname'] ?? ''),
            'avatar_url' => (string) ($buyer['avatar'] ?? ''), 'unread' => $unread, 'can_reply' => (int) (bool) ($c['can_send_message'] ?? true),
            'last_time' => $lastTime, 'last_text' => $last ? CsInbox::preview($last['type'], $last['content']) : '', 'last_from_buyer' => (int) ($last['from_buyer'] ?? 0),
        ]);
        return [$old, $lastTime, $unread];
    }

    private static function listPage(array $shop, string $token): array
    {
        return TikTokShop::shopCall($shop, 'GET', self::CONVS, ['page_size' => 20, 'locale' => 'vi-VN'] + ($token !== '' ? ['page_token' => $token] : []));
    }

    /**
     * 1) Hội thoại mới / có tin mới (đầu danh sách) => lấy tin mới.
     * 2) Lấy dần TOÀN BỘ hội thoại cũ (lưu vị trí trang, lần sau chạy tiếp).
     * 3) Hội thoại chưa có đủ lịch sử => lấy hết tin, mới nhất trước.
     * $quick: dò nhanh mỗi phút (CsNotify::watch), chỉ trang đầu + tin mới, không làm mới token.
     * @return array{convs:int, msgs:int}
     */
    public static function sync(array $shop, int $deadline, bool $quick = false): array
    {
        $shop = $quick ? $shop : TikTokShop::freshShop((string) $shop['shop_id']);
        $acc = (string) $shop['shop_id'];
        $todo = [];
        $token = '';
        $nc = 0;
        for ($page = 0; $page < ($quick ? 1 : 15) && time() < $deadline - 6; $page++) {
            $res = self::listPage($shop, $token);
            $stop = false;
            foreach ($res['conversations'] ?? [] as $c) {
                if ((string) ($c['id'] ?? '') === '') {
                    continue;
                }
                [$old, $lastTime, $unread] = self::saveConvRow($acc, $c);
                if (!$old || (int) $old['msgs_at'] <= $lastTime || (!$quick && $unread > 0) || $lastTime > (int) $old['last_time']) {
                    $todo[] = (string) $c['id'];
                } elseif ((int) $old['msgs_at'] > 0) {
                    $stop = true; // danh sách xếp theo tin mới nhất: từ đây trở đi đã có đủ
                }
                $nc++;
            }
            $token = (string) ($res['next_page_token'] ?? '');
            if ($token === '' || ($stop && $page > 0)) {
                break;
            }
        }
        $nm = 0;
        foreach (array_slice($todo, 0, 60) as $id) {
            if (time() > $deadline - 5) {
                break;
            }
            $nm += self::fetchMessages($shop, $id, $quick ? 1 : 2);
        }
        if ($quick) {
            return ['convs' => $nc, 'msgs' => $nm];
        }
        // 2) Toàn bộ hội thoại cũ
        $job = CsInbox::job('tiktok', $acc);
        if (empty($job['done'])) {
            $tok = (string) ($job['token'] ?? '');
            for ($i = 0; $i < 300 && time() < $deadline - 15; $i++) {
                $res = self::listPage($shop, $tok);
                foreach ($res['conversations'] ?? [] as $c) {
                    if ((string) ($c['id'] ?? '') !== '') {
                        self::saveConvRow($acc, $c);
                        $nc++;
                    }
                }
                $next = (string) ($res['next_page_token'] ?? '');
                if ($next === '' || $next === $tok || !($res['conversations'] ?? [])) {
                    $job = ['done' => true, 'at' => time()];
                    break;
                }
                $tok = $next;
                $job = ['token' => $tok, 'done' => false];
                CsInbox::saveJob('tiktok', $acc, $job);
            }
            CsInbox::saveJob('tiktok', $acc, $job);
        }
        // 3) Lấy hết lịch sử tin của từng hội thoại (mới nhất trước)
        foreach (CsInbox::q("SELECT id FROM cs_convs WHERE platform = 'tiktok' AND account = ? AND full_at = 0 ORDER BY last_time DESC LIMIT 300", [$acc]) as $r) {
            if (time() > $deadline - 8) {
                break;
            }
            $nm += self::fetchMessages($shop, (string) $r['id'], 0, $deadline);
        }
        return ['convs' => $nc, 'msgs' => $nm];
    }

    public static function send(string $shopId, string $convId, string $text): string
    {
        $shop = TikTokShop::freshShop($shopId);
        $res = TikTokShop::shopCall($shop, 'POST', sprintf(self::MSGS, rawurlencode($convId)), [],
            ['type' => 'TEXT', 'content' => json_encode(['content' => $text], JSON_UNESCAPED_UNICODE)]);
        return (string) ($res['message_id'] ?? '');
    }

    public static function markRead(string $shopId, string $convId): void
    {
        TikTokShop::shopCall(TikTokShop::freshShop($shopId), 'POST', sprintf(self::READ, rawurlencode($convId)), [], []);
    }
}

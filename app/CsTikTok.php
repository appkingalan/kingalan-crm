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

    public static function fetchMessages(array $shop, string $convId, int $pages = 1): int
    {
        $acc = (string) $shop['shop_id'];
        $n = 0;
        $token = '';
        for ($i = 0; $i < $pages; $i++) {
            $res = TikTokShop::shopCall($shop, 'GET', sprintf(self::MSGS, rawurlencode($convId)),
                ['page_size' => 20, 'locale' => 'vi-VN', 'need_plaintext' => 'true'] + ($token !== '' ? ['page_token' => $token] : []));
            $n += CsInbox::saveMessages('tiktok', $acc, $convId, array_values(array_filter(array_map([self::class, 'normalize'], $res['messages'] ?? []))));
            $token = (string) ($res['next_page_token'] ?? '');
            if ($token === '' || !($res['messages'] ?? [])) {
                break;
            }
        }
        CsInbox::refreshLast('tiktok', $acc, $convId);
        return $n;
    }

    /** @return array{convs:int, msgs:int} */
    public static function sync(array $shop, int $deadline): array
    {
        $shop = TikTokShop::freshShop((string) $shop['shop_id']);
        $acc = (string) $shop['shop_id'];
        $todo = [];
        $token = '';
        $nc = 0;
        for ($page = 0; $page < 15 && time() < $deadline - 6; $page++) {
            $res = TikTokShop::shopCall($shop, 'GET', self::CONVS, ['page_size' => 20, 'locale' => 'vi-VN'] + ($token !== '' ? ['page_token' => $token] : []));
            $stop = false;
            foreach ($res['conversations'] ?? [] as $c) {
                $id = (string) ($c['id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $buyer = [];
                foreach ($c['participants'] ?? [] as $p) {
                    if (strtoupper((string) ($p['role'] ?? '')) === 'BUYER') {
                        $buyer = $p;
                    }
                }
                $last = self::normalize($c['latest_message'] ?? []) ?? null;
                $lastTime = (int) ($c['latest_message']['create_time'] ?? $c['create_time'] ?? 0);
                $unread = (int) ($c['unread_count'] ?? 0);
                $old = CsInbox::saveConv('tiktok', $acc, $id, [
                    'buyer_id' => (string) ($buyer['user_id'] ?? $buyer['im_user_id'] ?? ''), 'buyer_name' => (string) ($buyer['nickname'] ?? ''),
                    'avatar_url' => (string) ($buyer['avatar'] ?? ''), 'unread' => $unread, 'can_reply' => (int) (bool) ($c['can_send_message'] ?? true),
                    'last_time' => $lastTime, 'last_text' => $last ? CsInbox::preview($last['type'], $last['content']) : '', 'last_from_buyer' => (int) ($last['from_buyer'] ?? 0),
                ]);
                if (!$old || (int) $old['msgs_at'] === 0 || $unread > 0 || $lastTime > (int) $old['last_time']) {
                    $todo[] = $id;
                } elseif ($old && $lastTime <= (int) $old['last_time'] && (int) $old['msgs_at'] > 0) {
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
            $nm += self::fetchMessages($shop, $id);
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

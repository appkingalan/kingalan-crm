<?php
declare(strict_types=1);

/**
 * Tin nhắn khách hàng Shopee (Open Platform v2 sellerchat), dùng chung app + token shop của Shopee.
 *   GET  /api/v2/sellerchat/get_conversation_list   (khách: to_name, to_avatar, chưa đọc, tin cuối)
 *   GET  /api/v2/sellerchat/get_message             (tin: chữ, ảnh, nhãn dán, sản phẩm, đơn hàng, video)
 *   POST /api/v2/sellerchat/send_message            (gửi chữ)
 *   POST /api/v2/sellerchat/read_conversation       (đánh dấu đã đọc)
 * Quyền app: Seller Chat.
 */
final class CsShopee
{
    private const CONVS = '/api/v2/sellerchat/get_conversation_list';
    private const MSGS = '/api/v2/sellerchat/get_message';
    private const SEND = '/api/v2/sellerchat/send_message';
    private const READ = '/api/v2/sellerchat/read_conversation';
    private const FILE_HOST = 'https://cf.shopee.vn/file/';

    private static function img(string $u): string
    {
        $u = trim($u);
        if ($u === '' || preg_match('#^https?://#i', $u)) {
            return $u;
        }
        return self::FILE_HOST . rawurlencode($u);
    }

    private static function ts(mixed $t): int
    {
        $t = (int) $t;
        while ($t > 20000000000) { // mili / micro / nano giây => giây
            $t = intdiv($t, 1000);
        }
        return $t;
    }

    public static function normalize(array $m, string $buyerId): ?array
    {
        $id = (string) ($m['message_id'] ?? '');
        if ($id === '') {
            return null;
        }
        $c = $m['content'] ?? [];
        $c = is_array($c) ? $c : [];
        $t = strtolower((string) ($m['message_type'] ?? ''));
        [$type, $content] = match ($t) {
            'text' => ['TEXT', ['text' => (string) ($c['text'] ?? '')]],
            'image' => ['IMAGE', ['image' => self::img((string) ($c['url'] ?? $c['thumb_url'] ?? ''))]],
            'sticker' => ['STICKER', ['text' => '[Nhãn dán]']],
            'video' => ['VIDEO', ['video' => (string) ($c['video_url'] ?? ''), 'cover' => self::img((string) ($c['thumb_url'] ?? ''))]],
            'item', 'product' => ['PRODUCT', ['product_id' => (string) ($c['item_id'] ?? '')]],
            'order' => ['ORDER', ['order_id' => (string) ($c['order_sn'] ?? '')]],
            'notification', 'faq', 'bundle_message', 'add_on_deal_message' => ['SYSTEM', ['text' => (string) ($c['text'] ?? $c['content'] ?? 'Thông báo hệ thống')]],
            default => ['OTHER', ['text' => (string) ($c['text'] ?? '') ?: '[Tin dạng ' . $t . ', xem trên Shopee Seller Centre]']],
        };
        if ($type === 'PRODUCT') {
            $info = CsInbox::productInfo('shopee', $content['product_id']);
            $content['title'] = $info['title'] ?? '';
            $content['image'] = self::img((string) ($info['image'] ?? ''));
            $shop = (string) ($c['shop_id'] ?? '');
            $content['link'] = $shop !== '' ? 'https://shopee.vn/product/' . rawurlencode($shop) . '/' . rawurlencode($content['product_id']) : '';
        }
        return ['id' => $id, 'type' => $type, 'content' => $content, 'from_buyer' => $buyerId !== '' && (string) ($m['from_id'] ?? '') === $buyerId,
            'sender_name' => '', 'create_time' => self::ts($m['created_timestamp'] ?? 0)];
    }

    public static function fetchMessages(array $shop, array $conv, int $pages = 1): int
    {
        $acc = (string) $shop['shop_id'];
        $id = (string) $conv['id'];
        $n = 0;
        $offset = '';
        for ($i = 0; $i < $pages; $i++) {
            $res = Shopee::call(self::MSGS, ['conversation_id' => $id, 'page_size' => 25] + ($offset !== '' ? ['offset' => $offset] : []), $shop)['response'] ?? [];
            $msgs = $res['messages'] ?? [];
            $n += CsInbox::saveMessages('shopee', $acc, $id, array_values(array_filter(array_map(static fn ($m) => self::normalize((array) $m, (string) $conv['buyer_id']), $msgs))));
            $offset = (string) ($res['page_result']['next_offset'] ?? '');
            if ($offset === '' || $offset === '0' || !$msgs) {
                break;
            }
        }
        CsInbox::refreshLast('shopee', $acc, $id);
        return $n;
    }

    /** $quick: dò nhanh mỗi phút (CsNotify::watch), chỉ trang đầu + tin mới, không làm mới token. @return array{convs:int, msgs:int} */
    public static function sync(array $shop, int $deadline, bool $quick = false): array
    {
        $shop = $quick ? $shop : Shopee::freshShop((int) $shop['shop_id']);
        $acc = (string) $shop['shop_id'];
        $todo = [];
        $cursor = '';
        $nc = 0;
        for ($page = 0; $page < ($quick ? 1 : 10) && time() < $deadline - 6; $page++) {
            $res = Shopee::call(self::CONVS, ['direction' => $cursor === '' ? 'latest' : 'older', 'type' => 'all', 'page_size' => 50] + ($cursor !== '' ? ['next_timestamp_nano' => $cursor] : []), $shop)['response'] ?? [];
            $stop = false;
            foreach ($res['conversations'] ?? [] as $c) {
                $id = (string) ($c['conversation_id'] ?? '');
                if ($id === '') {
                    continue;
                }
                $buyer = (string) ($c['to_id'] ?? '');
                $lc = $c['latest_message_content'] ?? [];
                $lt = strtolower((string) ($c['latest_message_type'] ?? ''));
                $last = self::normalize(['message_id' => 'x', 'message_type' => $lt, 'content' => is_array($lc) ? $lc : [], 'from_id' => $c['latest_message_from_id'] ?? ''], $buyer);
                $lastTime = self::ts($c['last_message_timestamp'] ?? 0);
                $unread = (int) ($c['unread_count'] ?? 0);
                $old = CsInbox::saveConv('shopee', $acc, $id, [
                    'buyer_id' => $buyer, 'buyer_name' => (string) ($c['to_name'] ?? ''), 'avatar_url' => self::img((string) ($c['to_avatar'] ?? '')),
                    'unread' => $unread, 'last_time' => $lastTime, 'last_text' => $last ? CsInbox::preview($last['type'], $last['content']) : '',
                    'last_from_buyer' => (int) ($last['from_buyer'] ?? 0), 'extra' => (string) ($c['latest_message_id'] ?? ''),
                ]);
                if (!$old || (int) $old['msgs_at'] <= $lastTime || (!$quick && $unread > 0) || $lastTime > (int) $old['last_time']) {
                    $todo[] = $id;
                } elseif ((int) $old['msgs_at'] > 0) {
                    $stop = true;
                }
                $nc++;
            }
            $pr = $res['page_result'] ?? [];
            $cursor = (string) ($pr['next_cursor']['next_message_time_nano'] ?? '');
            if (empty($pr['more']) || $cursor === '' || $stop) {
                break;
            }
        }
        $nm = 0;
        foreach (array_slice($todo, 0, 60) as $id) {
            if (time() > $deadline - 5) {
                break;
            }
            $conv = CsInbox::conversation('shopee', $acc, $id);
            if ($conv) {
                $nm += self::fetchMessages($shop, $conv);
            }
        }
        return ['convs' => $nc, 'msgs' => $nm];
    }

    public static function send(string $shopId, array $conv, string $text): string
    {
        $shop = Shopee::freshShop((int) $shopId);
        $res = Shopee::call(self::SEND, [], $shop, ['to_id' => (int) $conv['buyer_id'], 'message_type' => 'text', 'content' => ['text' => $text]]);
        return (string) ($res['response']['message_id'] ?? '');
    }

    public static function markRead(string $shopId, array $conv): void
    {
        $last = (string) (CsInbox::q("SELECT id FROM cs_msgs WHERE platform = 'shopee' AND account = ? AND conv_id = ? AND from_buyer = 1 ORDER BY create_time DESC LIMIT 1",
            [$shopId, $conv['id']])[0]['id'] ?? $conv['extra']);
        Shopee::call(self::READ, [], Shopee::freshShop((int) $shopId), ['conversation_id' => (int) $conv['id'], 'last_read_message_id' => $last]);
    }
}

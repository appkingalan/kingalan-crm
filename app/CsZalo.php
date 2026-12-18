<?php
declare(strict_types=1);

/**
 * Tin nhắn Zalo OA (Zalo::oas()), OpenAPI:
 *   GET  /v2.0/oa/listrecentchat?data={"offset","count"<=10}         (tin cuối của từng khách, mới nhất trước)
 *   GET  /v2.0/oa/conversation?data={"user_id","offset","count"<=10} (lịch sử tin với 1 khách)
 *   POST /v3.0/oa/message/cs                                          (trả lời tin tư vấn trong thời hạn Zalo cho phép)
 * + webhook public/zalo-webhook.php ghi tin mới ngay khi khách nhắn.
 * Hội thoại = user_id của khách. src = 1: khách gửi OA, 0: OA gửi khách. time tính bằng mili giây.
 */
final class CsZalo
{
    /** Tin của API conversation / listrecentchat => dạng chung. */
    public static function normalize(array $m): ?array
    {
        $id = (string) ($m['message_id'] ?? '');
        if ($id === '') {
            return null;
        }
        $type = strtolower((string) ($m['type'] ?? 'text'));
        $text = (string) ($m['message'] ?? '');
        $url = (string) ($m['url'] ?? $m['thumb'] ?? '');
        [$t, $c] = match ($type) {
            'photo', 'image' => ['IMAGE', ['image' => $url, 'text' => $text !== 'query:image' ? (string) ($m['description'] ?? '') : '']],
            'gif', 'sticker' => ['STICKER', ['image' => $url]],
            'link', 'links' => ['FILE', ['title' => $text !== '' ? $text : 'Liên kết', 'link' => (string) (($m['links'][0] ?? '') ?: $url)]],
            'voice', 'audio' => ['FILE', ['title' => 'Tin nhắn thoại', 'link' => $url]],
            'video' => ['VIDEO', ['video' => $url, 'cover' => (string) ($m['thumb'] ?? '')]],
            'file' => ['FILE', ['title' => $text !== '' ? $text : 'Tệp đính kèm', 'link' => $url]],
            'location' => ['TEXT', ['text' => '[Vị trí] ' . (string) ($m['location'] ?? '')]],
            default => ['TEXT', ['text' => $text]],
        };
        $fromBuyer = (int) ($m['src'] ?? 1) === 1;
        return ['id' => $id, 'type' => $t, 'content' => $c, 'from_buyer' => $fromBuyer,
            'sender_name' => (string) ($m['from_display_name'] ?? ''), 'create_time' => intdiv((int) ($m['time'] ?? 0), 1000)];
    }

    /** Khách của 1 tin (user_id, tên, ảnh). */
    private static function buyer(array $m): array
    {
        $fromBuyer = (int) ($m['src'] ?? 1) === 1;
        return $fromBuyer
            ? ['id' => (string) ($m['from_id'] ?? ''), 'name' => (string) ($m['from_display_name'] ?? ''), 'avatar' => (string) ($m['from_avatar'] ?? '')]
            : ['id' => (string) ($m['to_id'] ?? ''), 'name' => (string) ($m['to_display_name'] ?? ''), 'avatar' => (string) ($m['to_avatar'] ?? '')];
    }

    /** $pages = 0: lấy hết lịch sử (tới $deadline), xong thì đánh dấu full_at. Mỗi trang 10 tin. */
    public static function fetchMessages(array $oa, string $userId, int $pages = 2, int $deadline = 0): int
    {
        $oid = (string) $oa['oa_id'];
        $n = 0;
        $done = false;
        for ($i = 0; ($pages === 0 || $i < $pages) && $i < 300; $i++) {
            if ($deadline && time() > $deadline - 3) {
                break;
            }
            $res = Zalo::api($oa, 'GET', '/v2.0/oa/conversation', ['user_id' => $userId, 'offset' => $i * 10, 'count' => 10]);
            $rows = (array) ($res['data'] ?? []);
            $n += CsInbox::saveMessages('zalo', $oid, $userId, array_values(array_filter(array_map(static fn ($m) => self::normalize((array) $m), $rows))));
            if (count($rows) < 10) {
                $done = true;
                break;
            }
        }
        CsInbox::refreshLast('zalo', $oid, $userId);
        if ($done) {
            CsInbox::exec("UPDATE cs_convs SET full_at = ? WHERE platform = 'zalo' AND account = ? AND id = ?", [time(), $oid, $userId]);
        }
        return $n;
    }

    /** @return array{convs:int, msgs:int} */
    public static function sync(array $oa, int $deadline): array
    {
        $oid = (string) $oa['oa_id'];
        $todo = [];
        $nc = 0;
        $seen = [];
        // 1) Tin mới nhất (dừng khi gặp hội thoại không có gì mới); lần đầu quét tới 50 trang = 500 khách gần nhất
        $job = CsInbox::job('zalo', $oid);
        $maxPages = empty($job['done']) ? 50 : 10;
        for ($i = 0; $i < $maxPages && time() < $deadline - 6; $i++) {
            $rows = (array) (Zalo::api($oa, 'GET', '/v2.0/oa/listrecentchat', ['offset' => $i * 10, 'count' => 10])['data'] ?? []);
            $stop = false;
            foreach ($rows as $m) {
                $b = self::buyer((array) $m);
                if ($b['id'] === '' || isset($seen[$b['id']])) {
                    continue;
                }
                $seen[$b['id']] = true;
                $t = intdiv((int) ($m['time'] ?? 0), 1000);
                $fromBuyer = (int) ($m['src'] ?? 1) === 1;
                $old = CsInbox::saveConv('zalo', $oid, $b['id'], ['buyer_id' => $b['id'], 'buyer_name' => $b['name'], 'avatar_url' => $b['avatar'],
                    'last_time' => $t, 'last_from_buyer' => (int) $fromBuyer, 'last_text' => CsInbox::preview((string) (self::normalize((array) $m)['type'] ?? 'TEXT'), self::normalize((array) $m)['content'] ?? [])]);
                if (!$old || (int) $old['msgs_at'] === 0 || $t > (int) $old['last_time']) {
                    $todo[] = $b['id'];
                    if ($fromBuyer && $old && $t > (int) $old['last_time']) { // lần quét đầu không đánh dấu chưa đọc cho tin cũ
                        CsInbox::exec("UPDATE cs_convs SET unread = unread + 1 WHERE platform = 'zalo' AND account = ? AND id = ?", [$oid, $b['id']]);
                    }
                } elseif (!empty($job['done'])) {
                    $stop = true;
                }
                $nc++;
            }
            if (count($rows) < 10 || $stop) {
                if (count($rows) < 10) {
                    CsInbox::saveJob('zalo', $oid, ['done' => true, 'at' => time()]);
                }
                break;
            }
        }
        $nm = 0;
        foreach (array_slice($todo, 0, 60) as $uid) {
            if (time() > $deadline - 5) {
                break;
            }
            $nm += self::fetchMessages($oa, $uid);
        }
        // 2) Lấy đủ lịch sử từng hội thoại (mới nhất trước)
        foreach (CsInbox::q("SELECT id FROM cs_convs WHERE platform = 'zalo' AND account = ? AND full_at = 0 ORDER BY last_time DESC LIMIT 200", [$oid]) as $c) {
            if (time() > $deadline - 6) {
                break;
            }
            $nm += self::fetchMessages($oa, (string) $c['id'], 0, $deadline);
        }
        return ['convs' => $nc, 'msgs' => $nm];
    }

    public static function send(string $oaId, array $conv, string $text): string
    {
        $oa = Zalo::oa($oaId) ?? throw new ZaloError('Zalo OA chưa kết nối.');
        $res = Zalo::api($oa, 'POST', '/v3.0/oa/message/cs', [], ['recipient' => ['user_id' => (string) $conv['id']], 'message' => ['text' => $text]]);
        return (string) ($res['data']['message_id'] ?? '');
    }

    /**
     * Sự kiện webhook => ghi tin. Trả về true nếu đã ghi.
     * user_send_* = khách gửi (cộng chưa đọc); oa_send_* = OA gửi (từ app Zalo / CRM khác).
     */
    public static function webhook(array $e): bool
    {
        $name = (string) ($e['event_name'] ?? '');
        $isUser = str_starts_with($name, 'user_send_');
        if (!$isUser && !str_starts_with($name, 'oa_send_')) {
            return false;
        }
        $oaId = (string) ($isUser ? ($e['recipient']['id'] ?? '') : ($e['sender']['id'] ?? ''));
        $uid = (string) ($isUser ? ($e['sender']['id'] ?? '') : ($e['recipient']['id'] ?? ''));
        $msg = (array) ($e['message'] ?? []);
        $mid = (string) ($msg['msg_id'] ?? '');
        if ($oaId === '' || $uid === '' || $mid === '' || !Zalo::oa($oaId)) {
            return false;
        }
        $att = (array) ($msg['attachments'][0] ?? []);
        $pl = (array) ($att['payload'] ?? []);
        $kind = (string) ($att['type'] ?? substr($name, strrpos($name, '_') + 1));
        $text = (string) ($msg['text'] ?? '');
        [$t, $c] = match ($kind) {
            'image' => ['IMAGE', ['image' => (string) ($pl['url'] ?? $pl['thumbnail'] ?? ''), 'text' => $text]],
            'sticker', 'gif' => ['STICKER', ['image' => (string) ($pl['url'] ?? $pl['thumbnail'] ?? '')]],
            'video' => ['VIDEO', ['video' => (string) ($pl['url'] ?? ''), 'cover' => (string) ($pl['thumbnail'] ?? ''), 'text' => $text]],
            'file' => ['FILE', ['title' => (string) ($pl['name'] ?? 'Tệp đính kèm'), 'link' => (string) ($pl['url'] ?? '')]],
            'audio' => ['FILE', ['title' => 'Tin nhắn thoại', 'link' => (string) ($pl['url'] ?? '')]],
            'link' => ['FILE', ['title' => (string) ($pl['title'] ?? 'Liên kết'), 'link' => (string) ($pl['url'] ?? '')]],
            'location' => ['TEXT', ['text' => '[Vị trí] ' . (string) ($pl['coordinates']['latitude'] ?? '') . ',' . (string) ($pl['coordinates']['longitude'] ?? '')]],
            default => ['TEXT', ['text' => $text]],
        };
        $ts = (int) ($e['timestamp'] ?? 0);
        $ts = $ts > 20000000000 ? intdiv($ts, 1000) : ($ts ?: time());
        $old = CsInbox::conversation('zalo', $oaId, $uid);
        CsInbox::saveConv('zalo', $oaId, $uid, ['buyer_id' => $uid]);
        $exists = (bool) CsInbox::q("SELECT 1 FROM cs_msgs WHERE platform = 'zalo' AND account = ? AND id = ?", [$oaId, $mid]);
        CsInbox::saveMessages('zalo', $oaId, $uid, [['id' => $mid, 'type' => $t, 'content' => $c, 'from_buyer' => $isUser, 'sender_name' => '', 'create_time' => $ts]]);
        CsInbox::refreshLast('zalo', $oaId, $uid);
        if ($isUser && !$exists) {
            CsInbox::exec("UPDATE cs_convs SET unread = unread + 1 WHERE platform = 'zalo' AND account = ? AND id = ?", [$oaId, $uid]);
        }
        if (!$old || (string) $old['buyer_name'] === '') {
            // Khách mới: lấy tên + ảnh đại diện (lỗi thì lượt đồng bộ 10 phút sau bổ sung)
            try {
                $d = Zalo::api(Zalo::oa($oaId), 'GET', '/v3.0/oa/user/detail', ['user_id' => $uid])['data'] ?? [];
                CsInbox::saveConv('zalo', $oaId, $uid, ['buyer_name' => (string) ($d['display_name'] ?? ''), 'avatar_url' => (string) ($d['avatar'] ?? ($d['avatars']['240'] ?? ''))]);
            } catch (Throwable) {
            }
        }
        return true;
    }
}

<?php
declare(strict_types=1);

/**
 * Tin nhắn Messenger của các Fanpage đã kết nối (Facebook::pages()), Graph API:
 *   GET  /{page}/conversations?platform=messenger    (hội thoại, người nhắn, chưa đọc, đoạn cuối)
 *   GET  /{conversation}/messages                     (tin: chữ, ảnh, video, tệp, nhãn dán, chia sẻ)
 *   GET  /{psid}?fields=name,profile_pic              (tên + ảnh đại diện khách)
 *   POST /{page}/messages                             (trả lời, trong 24 giờ kể từ tin cuối của khách)
 */
final class CsFacebook
{
    private const CONV_FIELDS = 'id,updated_time,unread_count,snippet,can_reply,participants';
    private const MSG_FIELDS = 'id,created_time,from,to,message,sticker,attachments{mime_type,name,image_data,video_data,file_url},shares{link,name}';

    private static function time(string $iso): int
    {
        $t = strtotime($iso);
        return $t === false ? 0 : $t;
    }

    public static function normalize(array $m, string $pageId): ?array
    {
        $id = (string) ($m['id'] ?? '');
        if ($id === '') {
            return null;
        }
        $text = (string) ($m['message'] ?? '');
        $type = 'TEXT';
        $content = ['text' => $text];
        $att = $m['attachments']['data'][0] ?? null;
        if (!empty($m['sticker'])) {
            $type = 'STICKER';
            $content = ['image' => (string) $m['sticker']];
        } elseif ($att) {
            $mime = (string) ($att['mime_type'] ?? '');
            if (!empty($att['image_data']['url']) || str_starts_with($mime, 'image/')) {
                $type = 'IMAGE';
                $content = ['image' => (string) ($att['image_data']['url'] ?? $att['file_url'] ?? ''), 'text' => $text];
            } elseif (!empty($att['video_data']['url']) || str_starts_with($mime, 'video/')) {
                $type = 'VIDEO';
                $content = ['video' => (string) ($att['video_data']['url'] ?? $att['file_url'] ?? ''), 'cover' => (string) ($att['video_data']['preview_url'] ?? ''), 'text' => $text];
            } else {
                $type = 'FILE';
                $content = ['title' => (string) ($att['name'] ?? 'Tệp đính kèm'), 'link' => (string) ($att['file_url'] ?? ''), 'text' => $text];
            }
        } elseif ($text === '' && !empty($m['shares']['data'][0])) {
            $sh = $m['shares']['data'][0];
            $type = 'FILE';
            $content = ['title' => (string) ($sh['name'] ?? 'Liên kết chia sẻ'), 'link' => (string) ($sh['link'] ?? '')];
        }
        $from = (string) ($m['from']['id'] ?? '');
        return ['id' => $id, 'type' => $type, 'content' => $content, 'from_buyer' => $from !== '' && $from !== $pageId,
            'sender_name' => (string) ($m['from']['name'] ?? ''), 'create_time' => self::time((string) ($m['created_time'] ?? ''))];
    }

    /** $pages = 0: lấy hết lịch sử (tới $deadline), xong thì đánh dấu full_at. */
    public static function fetchMessages(array $page, array $conv, int $pages = 1, int $deadline = 0): int
    {
        $pid = (string) $page['page_id'];
        $id = (string) $conv['id'];
        $n = 0;
        $next = null;
        $done = false;
        for ($i = 0; ($pages === 0 || $i < $pages) && $i < 500; $i++) {
            if ($deadline && time() > $deadline - 3) {
                break;
            }
            $res = $next ? Facebook::call('GET', $next) : Facebook::call('GET', '/' . rawurlencode($id) . '/messages', ['fields' => self::MSG_FIELDS, 'limit' => 25], (string) $page['access_token']);
            $n += CsInbox::saveMessages('facebook', $pid, $id, array_values(array_filter(array_map(static fn ($m) => self::normalize((array) $m, $pid), $res['data'] ?? []))));
            $next = $res['paging']['next'] ?? null;
            if (!$next || !($res['data'] ?? [])) {
                $done = true;
                break;
            }
        }
        CsInbox::refreshLast('facebook', $pid, $id);
        if ($done) {
            CsInbox::exec("UPDATE cs_convs SET full_at = ? WHERE platform = 'facebook' AND account = ? AND id = ?", [time(), $pid, $id]);
        }
        return $n;
    }

    /** Tên + ảnh đại diện khách (cần quyền đọc hồ sơ người nhắn; lỗi thì để chữ cái đầu). */
    private static function profile(array $page, string $psid): array
    {
        try {
            $r = Facebook::call('GET', '/' . rawurlencode($psid), ['fields' => 'name,first_name,last_name,profile_pic'], (string) $page['access_token']);
            $pic = (string) ($r['profile_pic'] ?? '');
            Settings::set('fb_profile_error', $pic !== '' ? null : date('d/m H:i') . ' Facebook không trả ảnh (profile_pic trống)');
            return ['name' => (string) ($r['name'] ?? trim(($r['last_name'] ?? '') . ' ' . ($r['first_name'] ?? ''))), 'pic' => $pic];
        } catch (FacebookError $e) {
            Settings::set('fb_profile_error', date('d/m H:i') . ' ' . mb_substr($e->getMessage(), 0, 300));
            return [];
        }
    }

    /** $quick: dò nhanh mỗi phút (CsNotify::watch), chỉ trang đầu + tin mới, không làm mới token. @return array{convs:int, msgs:int} */
    public static function sync(array $page, int $deadline, bool $quick = false): array
    {
        $pid = (string) $page['page_id'];
        $token = (string) $page['access_token'];
        $todo = [];
        $next = null;
        $nc = 0;
        $profiles = $quick ? 25 : 0; // dò nhanh: ảnh đại diện để lượt 10 phút lấy
        for ($i = 0; $i < ($quick ? 1 : 10) && time() < $deadline - 6; $i++) {
            $res = $next ? Facebook::call('GET', $next) : Facebook::call('GET', '/' . rawurlencode($pid) . '/conversations',
                ['platform' => 'messenger', 'fields' => self::CONV_FIELDS, 'limit' => 25], $token);
            $stop = false;
            foreach ($res['data'] ?? [] as $c) {
                if ((string) ($c['id'] ?? '') === '') {
                    continue;
                }
                [$old, $t, $unread] = self::saveConvRow($page, (array) $c, $profiles, $deadline);
                $id = (string) $c['id'];
                if (!$old || (int) $old['msgs_at'] <= $t || (!$quick && $unread > 0) || $t > (int) $old['last_time']) {
                    $todo[] = $id;
                } elseif ((int) $old['msgs_at'] > 0) {
                    $stop = true;
                }
                $nc++;
            }
            $next = $res['paging']['next'] ?? null;
            if (!$next || $stop) {
                break;
            }
        }
        $nm = 0;
        foreach (array_slice($todo, 0, 60) as $id) {
            if (time() > $deadline - 5) {
                break;
            }
            $conv = CsInbox::conversation('facebook', $pid, $id);
            if ($conv) {
                $nm += self::fetchMessages($page, $conv);
            }
        }
        if ($quick) {
            return ['convs' => $nc, 'msgs' => $nm];
        }
        // 2) Toàn bộ hội thoại cũ (con trỏ "after" lưu lại, lượt sau quét tiếp)
        $job = CsInbox::job('facebook', $pid);
        if (empty($job['done'])) {
            $after = (string) ($job['after'] ?? '');
            for ($i = 0; $i < 400 && time() < $deadline - 12; $i++) {
                $res = Facebook::call('GET', '/' . rawurlencode($pid) . '/conversations',
                    ['platform' => 'messenger', 'fields' => self::CONV_FIELDS, 'limit' => 50] + ($after !== '' ? ['after' => $after] : []), $token);
                foreach ($res['data'] ?? [] as $c) {
                    if ((string) ($c['id'] ?? '') !== '') {
                        self::saveConvRow($page, (array) $c, $profiles, $deadline);
                        $nc++;
                    }
                }
                $cur = (string) ($res['paging']['cursors']['after'] ?? '');
                if (empty($res['paging']['next']) || $cur === '' || $cur === $after || !($res['data'] ?? [])) {
                    $job = ['done' => true, 'at' => time()];
                    break;
                }
                $after = $cur;
                $job = ['after' => $after, 'done' => false];
                CsInbox::saveJob('facebook', $pid, $job);
            }
            CsInbox::saveJob('facebook', $pid, $job);
        }
        // 3) Toàn bộ tin của từng hội thoại (mới nhất trước)
        foreach (CsInbox::q("SELECT * FROM cs_convs WHERE platform = 'facebook' AND account = ? AND full_at = 0 ORDER BY last_time DESC LIMIT 300", [$pid]) as $conv) {
            if (time() > $deadline - 6) {
                break;
            }
            $nm += self::fetchMessages($page, $conv, 0, $deadline);
        }
        return ['convs' => $nc, 'msgs' => $nm];
    }

    /** Ghi 1 hội thoại từ danh sách Facebook (kèm tên + ảnh khách). @return array{0:?array,1:int,2:int} [dòng cũ, updated_time, unread] */
    private static function saveConvRow(array $page, array $c, int &$profiles, int $deadline): array
    {
        $pid = (string) $page['page_id'];
        $id = (string) $c['id'];
        $buyer = [];
        foreach ($c['participants']['data'] ?? [] as $p) {
            if ((string) ($p['id'] ?? '') !== $pid) {
                $buyer = $p;
            }
        }
        $psid = (string) ($buyer['id'] ?? '');
        $t = self::time((string) ($c['updated_time'] ?? ''));
        $unread = (int) ($c['unread_count'] ?? 0);
        $set = ['buyer_id' => $psid, 'buyer_name' => (string) ($buyer['name'] ?? ''), 'unread' => $unread, 'last_time' => $t,
            'last_text' => (string) ($c['snippet'] ?? ''), 'can_reply' => (int) (bool) ($c['can_reply'] ?? true)];
        $old = CsInbox::conversation('facebook', $pid, $id);
        if ($psid !== '' && $profiles < 25 && (!$old || $old['avatar_url'] === '' || (int) $old['msgs_at'] < time() - 3 * 86400) && time() < $deadline - 8) {
            $profiles++;
            $pf = self::profile($page, $psid);
            $set['avatar_url'] = ($pf['pic'] ?? '') ?: (string) ($old['avatar_url'] ?? '');
            $set['buyer_name'] = ($pf['name'] ?? '') ?: $set['buyer_name'];
        }
        CsInbox::saveConv('facebook', $pid, $id, $set);
        return [$old, $t, $unread];
    }

    public static function send(string $pageId, array $conv, string $text): string
    {
        $page = Facebook::page($pageId) ?? throw new FacebookError('Trang Facebook chưa kết nối.');
        if ((string) $conv['buyer_id'] === '') {
            throw new FacebookError('Không xác định được người nhận.');
        }
        $res = Facebook::call('POST', '/' . rawurlencode($pageId) . '/messages', [], (string) $page['access_token'],
            ['recipient' => ['id' => (string) $conv['buyer_id']], 'messaging_type' => 'RESPONSE', 'message' => ['text' => $text]]);
        return (string) ($res['message_id'] ?? '');
    }

    public static function markRead(string $pageId, array $conv): void
    {
        $page = Facebook::page($pageId) ?? throw new FacebookError('Trang Facebook chưa kết nối.');
        try {
            Facebook::call('POST', '/' . rawurlencode($pageId) . '/messages', [], (string) $page['access_token'],
                ['recipient' => ['id' => (string) $conv['buyer_id']], 'sender_action' => 'mark_seen']);
        } catch (FacebookError) {
            // quá 24 giờ thì Facebook không nhận "đã xem": vẫn đánh dấu đã đọc trong CRM
        }
    }
}

<?php
declare(strict_types=1);

/**
 * Bộ não nội dung (?p=may-noi-dung): một câu lệnh => AI tự làm cả chiến dịch nội dung Facebook.
 *  1) Claude viết kế hoạch: kịch bản video AI (từng cảnh + prompt tạo cảnh cho công cụ video AI + lời đọc), bài đăng Fanpage,
 *     bài cho hội nhóm, bộ hướng dẫn "Dự án Claude" để đội media sản xuất tiếp, bộ dựng fanpage mới (khi cần).
 *  2) Tự tạo Dự án + Công việc (giao người phòng Marketing ít việc nhất), bản ghi "Nội dung & lịch đăng", tài liệu trong Kho tri thức.
 *  3) Lịch đăng Fanpage (ce_posts): duyệt (hoặc tự duyệt) => cron tự đăng đúng giờ (chữ / ảnh / video) qua Graph API.
 *  4) Bình luận trên bài đã đăng (ce_comments): kéo về, AI soạn trả lời, gửi (tự gửi nếu bật).
 *  5) Hội nhóm (ce_groups, ce_group_posts): Meta đã đóng API đăng vào nhóm (04/2024) và đăng tự động bằng bot bị khoá tài khoản,
 *     nên AI soạn bài riêng cho từng nhóm + giao việc cho người đăng tay, CRM theo dõi đã đăng / link.
 *  6) Tự chạy hằng tuần (thứ Hai) khi bật: lấy nghiên cứu mới nhất của Đội Media làm đầu vào.
 */
final class ContentEngine
{
    public const POST_STATUS = ['Chờ duyệt', 'Đã duyệt', 'Đã đăng', 'Lỗi', 'Bỏ'];
    public const VIDEO_EXT = ['mp4', 'mov', 'webm', 'm4v'];
    public const IMAGE_EXT = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    private static bool $ready = false;

    public static function db(): PDO
    {
        $pdo = Records::pdo();
        if (!$pdo) {
            throw new RuntimeException('Chưa kết nối CSDL.');
        }
        if (!self::$ready) {
            $pdo->exec("CREATE TABLE IF NOT EXISTS ce_campaigns (
                id INT AUTO_INCREMENT PRIMARY KEY,
                brief TEXT NOT NULL,
                product_id INT NULL,
                page_id VARCHAR(40) NOT NULL DEFAULT '',
                videos TINYINT NOT NULL DEFAULT 3,
                days TINYINT NOT NULL DEFAULT 7,
                new_page TINYINT NOT NULL DEFAULT 0,
                auto TINYINT NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'Đang tạo',
                title VARCHAR(255) NOT NULL DEFAULT '',
                project_id INT NULL,
                plan_json MEDIUMTEXT NULL,
                error TEXT NULL,
                created_by VARCHAR(60) NOT NULL DEFAULT '',
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                done_at DATETIME NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ce_posts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                campaign_id INT NULL,
                content_id INT NULL,
                page_id VARCHAR(40) NOT NULL DEFAULT '',
                kind VARCHAR(10) NOT NULL DEFAULT 'text',
                title VARCHAR(255) NOT NULL DEFAULT '',
                message TEXT NOT NULL,
                media VARCHAR(500) NOT NULL DEFAULT '',
                image_prompt TEXT NULL,
                scheduled_at DATETIME NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Chờ duyệt',
                fb_post_id VARCHAR(80) NOT NULL DEFAULT '',
                error TEXT NULL,
                attempts TINYINT NOT NULL DEFAULT 0,
                approved_by VARCHAR(60) NOT NULL DEFAULT '',
                posted_at DATETIME NULL,
                comments_at INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY due (status, scheduled_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ce_comments (
                comment_id VARCHAR(80) PRIMARY KEY,
                post_id INT NOT NULL,
                page_id VARCHAR(40) NOT NULL DEFAULT '',
                from_name VARCHAR(190) NOT NULL DEFAULT '',
                message TEXT NOT NULL,
                created_time DATETIME NOT NULL,
                reply TEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Mới',
                error TEXT NULL,
                replied_by VARCHAR(60) NOT NULL DEFAULT '',
                replied_at DATETIME NULL,
                KEY st (status, created_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ce_groups (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(190) NOT NULL,
                link VARCHAR(500) NOT NULL DEFAULT '',
                topic VARCHAR(255) NOT NULL DEFAULT '',
                rules TEXT NULL,
                active TINYINT NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $pdo->exec("CREATE TABLE IF NOT EXISTS ce_group_posts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                group_id INT NOT NULL,
                campaign_id INT NULL,
                task_id INT NULL,
                message TEXT NOT NULL,
                due_at DATETIME NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Chờ đăng',
                link VARCHAR(500) NOT NULL DEFAULT '',
                posted_by VARCHAR(60) NOT NULL DEFAULT '',
                posted_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::$ready = true;
        }
        return $pdo;
    }

    // ------------------------------------------------------------------ Cài đặt

    public static function on(string $k, string $default = '0'): bool
    {
        return Settings::get('ce_' . $k, $default) === '1';
    }

    // ------------------------------------------------------------------ 1) Ra lệnh => kế hoạch AI

    /** Lưu lệnh mới (trạng thái Đang tạo). Chạy AI bằng run(). */
    public static function start(array $in, bool $auto = false): int
    {
        $brief = trim((string) ($in['brief'] ?? ''));
        if (mb_strlen($brief) < 8) {
            throw new InvalidArgumentException('Nhập mục tiêu cụ thể hơn (VD: "Tăng nhận diện bông tẩy trang Q.P trên Facebook, ra đơn Shopee").');
        }
        $page = trim((string) ($in['page_id'] ?? ''));
        if ($page !== '' && !Facebook::page($page)) {
            $page = '';
        }
        $st = self::db()->prepare('INSERT INTO ce_campaigns (brief, product_id, page_id, videos, days, new_page, auto, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute([mb_substr($brief, 0, 3000), (int) ($in['product_id'] ?? 0) ?: null, $page, max(1, min(8, (int) ($in['videos'] ?? 3))), max(3, min(30, (int) ($in['days'] ?? 7))),
            !empty($in['new_page']) ? 1 : 0, $auto ? 1 : 0, $auto ? 'tu-dong' : (string) (Perm::me()['username'] ?? '')]);
        $id = (int) self::db()->lastInsertId();
        Records::log('them', 'ce_campaigns', $id, 'Bộ não nội dung: ' . mb_substr($brief, 0, 150));
        return $id;
    }

    public static function campaign(int $id): ?array
    {
        $st = self::db()->prepare('SELECT * FROM ce_campaigns WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public static function campaigns(int $limit = 30): array
    {
        return self::db()->query('SELECT * FROM ce_campaigns ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)))->fetchAll();
    }

    /** Khuôn JSON Claude phải trả (structured output). */
    public static function schema(): array
    {
        $str = ['type' => 'string'];
        $obj = static fn (array $props) => ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false];
        return $obj([
            'project_name' => $str,
            'summary' => $str,
            'audience' => $str,
            'key_message' => $str,
            'videos' => ['type' => 'array', 'items' => $obj([
                'title' => $str, 'hook' => $str, 'duration_s' => ['type' => 'integer'], 'format' => $str,
                'scenes' => ['type' => 'array', 'items' => $obj(['time' => $str, 'visual' => $str, 'ai_prompt' => $str, 'voiceover' => $str, 'on_screen_text' => $str])],
                'caption' => $str, 'hashtags' => $str, 'cta' => $str, 'music' => $str,
            ])],
            'posts' => ['type' => 'array', 'items' => $obj([
                'day' => ['type' => 'integer'], 'time' => $str, 'video_index' => ['type' => 'integer'], 'title' => $str, 'message' => $str, 'image_prompt' => $str,
            ])],
            'group_posts' => ['type' => 'array', 'items' => $obj(['angle' => $str, 'message' => $str])],
            'comment_guide' => $str,
            'claude_project' => $obj(['name' => $str, 'instructions' => $str]),
            'page_kit' => $obj(['needed' => ['type' => 'boolean'], 'name' => $str, 'username' => $str, 'bio' => $str, 'about' => $str, 'cta_button' => $str, 'avatar_brief' => $str, 'cover_brief' => $str, 'first_posts' => $str]),
        ]);
    }

    public static function prompt(array $c): string
    {
        $prod = '';
        if ((int) $c['product_id'] > 0 && ($p = Records::find('products', (int) $c['product_id']))) {
            $prod = "Sản phẩm trọng tâm: {$p['name']}" . (!empty($p['brand']) ? " ({$p['brand']})" : '') . (!empty($p['unit']) ? " · {$p['unit']}" : '')
                . (!empty($p['price']) ? ' · giá bán ' . number_format((float) $p['price'], 0, ',', '.') . 'đ' : '') . (!empty($p['description']) ? "\nMô tả: " . mb_substr((string) $p['description'], 0, 1200) : '') . "\n";
        }
        $page = $c['page_id'] !== '' ? (Facebook::page((string) $c['page_id'])['name'] ?? '') : '';
        $research = '';
        foreach (['nghien-cuu' => 'Nghiên cứu khách hàng mới nhất (Đội Media)', 'tang-kenh' => 'Kế hoạch kênh gần nhất'] as $a => $label) {
            try {
                if ($r = Agents::lastOutput($a, PHP_INT_MAX, 15)) {
                    $research .= "\n$label:\n" . mb_substr((string) $r['output'], 0, 3500) . "\n";
                }
            } catch (Throwable) {
            }
        }
        $groups = array_map(static fn ($g) => $g['name'] . ($g['topic'] ? ' (' . $g['topic'] . ')' : '') . ($g['rules'] ? ' – luật: ' . mb_substr((string) $g['rules'], 0, 200) : ''), self::groups(true));
        $slots = implode(', ', MediaTeam::slots());
        return "Hôm nay " . date('d/m/Y') . ". Bạn là BỘ NÃO NỘI DUNG của King Alan: trưởng phòng content + đạo diễn video AI + social media manager.\n"
            . "LỆNH CỦA CEO: " . $c['brief'] . "\n"
            . $prod
            . ($page !== '' ? "Fanpage đăng bài: $page\n" : "Chưa chọn fanpage đăng bài.\n")
            . "Danh mục sản phẩm đang bán:\n" . MediaTeam::catalog(30) . "\n"
            . "Nội dung đã làm 30 ngày qua (không lặp ý): " . MediaTeam::json(array_slice(MediaTeam::recentTitles(40), 0, 40)) . "\n"
            . "Khung giờ đăng tốt: $slots\n"
            . ($groups ? "Hội nhóm Facebook công ty đang tham gia: " . implode('; ', $groups) . "\n" : '')
            . $research
            . "\nYÊU CẦU (trả đúng khuôn JSON):\n"
            . "- videos: đúng {$c['videos']} video ngắn dọc 9:16 (Reels), 15–45 giây, mỗi video một góc khác nhau (nỗi đau khách, so sánh trước/sau, hướng dẫn dùng, câu chuyện thương hiệu, phản hồi khách…). "
            . "Mỗi cảnh: time (0–3s…), visual (hình cần có), ai_prompt (prompt TIẾNG ANH chi tiết để công cụ tạo video AI như Veo / Kling / Runway / Sora tạo đúng cảnh: chủ thể, hành động, góc máy, ánh sáng, phong cách, 9:16, không chữ trong hình), voiceover (lời đọc tiếng Việt tự nhiên), on_screen_text. Hook 3 giây đầu phải mạnh.\n"
            . "- posts: lịch đăng Fanpage trong {$c['days']} ngày (day = 1..{$c['days']}, time HH:MM theo khung giờ tốt). Mỗi video một bài (video_index = số thứ tự video bắt đầu từ 0), thêm bài chữ/giá trị xen kẽ (video_index = -1), tổng 1 bài/ngày là vừa. message = nội dung đăng hoàn chỉnh (có emoji vừa phải, CTA, hashtag). Bài không có video: image_prompt = prompt TIẾNG ANH để công cụ tạo ảnh AI (Midjourney / Imagen / Gemini) làm ảnh đăng trông như ảnh chụp thật (đời thường, ánh sáng tự nhiên, sản phẩm thật trong tay người dùng), bài video thì để chuỗi rỗng.\n"
            . "- group_posts: 3–5 bài cho hội nhóm, kiểu chia sẻ kinh nghiệm / hỏi đáp có giá trị thật, KHÔNG spam link, KHÔNG giọng quảng cáo lộ liễu (nhóm cấm bán hàng sẽ xoá bài), có thể nhắc thương hiệu tự nhiên.\n"
            . "- comment_guide: cách trả lời bình luận (giọng, cách mời inbox / link mua, câu cấm).\n"
            . "- claude_project: name + instructions = bộ hướng dẫn hoàn chỉnh dán vào một Project trên claude.ai để đội media tiếp tục viết kịch bản, prompt cảnh AI, caption cho chiến dịch này (vai trò, giọng thương hiệu, sản phẩm, quy tắc, định dạng đầu ra).\n"
            . "- page_kit: " . ((int) $c['new_page'] ? 'CEO CẦN FANPAGE MỚI: needed = true, đề xuất tên trang, username, bio ≤ 100 ký tự, giới thiệu, nút CTA, avatar_brief / cover_brief = prompt TIẾNG ANH chi tiết để tạo ảnh đại diện + ảnh bìa bằng AI (kèm 1 câu tiếng Việt mô tả), 9 bài đầu tiên (first_posts, mỗi bài 1 dòng).' : 'needed = false, các trường khác để chuỗi rỗng.') . "\n"
            . "QUY TẮC: chỉ nói công dụng thật (dữ liệu CRM / website chính thức); mỹ phẩm không nói chữa / điều trị; không hứa giá khuyến mãi không có trong dữ liệu; không chê thương hiệu khác; tiếng Việt tự nhiên.";
    }

    /** Gọi AI cho lệnh $id rồi dựng dự án. Chạy nền (redirect_then) hoặc cron. */
    public static function run(int $id): array
    {
        $c = self::campaign($id);
        if (!$c) {
            throw new InvalidArgumentException('Không có lệnh này.');
        }
        $r = Ai::call("Bạn là bộ não nội dung của King Alan. Trả lời đúng khuôn JSON được yêu cầu, tiếng Việt (riêng ai_prompt tiếng Anh).\n\n" . Ai::knowledge(), '',
            [['role' => 'user', 'content' => self::prompt($c)]], ['schema' => self::schema(), 'max_tokens' => 16000, 'timeout' => 280, 'effort' => 'medium']);
        $plan = $r['text'] !== null ? json_decode((string) $r['text'], true) : null;
        if (!is_array($plan)) {
            self::db()->prepare("UPDATE ce_campaigns SET status = 'Lỗi', error = ? WHERE id = ?")->execute([$r['error'] ?? 'AI trả kết quả không đọc được, bấm Chạy lại.', $id]);
            return ['ok' => false, 'error' => $r['error'] ?? 'AI trả kết quả không đọc được.'];
        }
        return self::build($id, $plan);
    }

    /**
     * Dựng từ kế hoạch: Dự án + Công việc + Nội dung & lịch đăng + bài Fanpage + bài hội nhóm + tài liệu.
     * @return array{ok:bool,project_id:int,contents:int,posts:int,tasks:int,group_posts:int}
     */
    public static function build(int $id, array $plan): array
    {
        $c = self::campaign($id);
        $pdo = self::db();
        $brand = null;
        if ((int) $c['product_id'] > 0 && ($p = Records::find('products', (int) $c['product_id']))) {
            $brand = $p['brand'] ?? null;
        }
        $brand = $brand ?: Playbooks::brand((string) $c['brief']);
        $owner = (string) $c['created_by'] !== 'tu-dong' ? (string) $c['created_by'] : '';
        $depts = Playbooks::deptMap();
        $mkt = $depts['mkt'] ?? null;
        $staff = Playbooks::staffByDept();
        $load = [];
        $lead = $mkt ? Ideas::deptHead($mkt) : null;
        $days = (int) $c['days'];
        $name = mb_substr(trim((string) ($plan['project_name'] ?? '')) ?: 'Chiến dịch nội dung ' . date('d/m'), 0, 180);
        [$pid, $err] = Records::save('projects', [
            'name' => $name, 'brand' => $brand ?? '', 'department_id' => $mkt ?: '', 'owner' => $lead ?: $owner,
            'start_date' => date('Y-m-d'), 'deadline' => date('Y-m-d', strtotime('+' . $days . ' day')), 'status' => 'Đúng tiến độ', 'progress' => 0,
            'product_id' => (int) $c['product_id'] ?: '',
            'description' => "Lệnh CEO: {$c['brief']}\n\n" . trim((string) ($plan['summary'] ?? '')) . "\n\nKhách hàng: " . trim((string) ($plan['audience'] ?? ''))
                . "\nThông điệp chính: " . trim((string) ($plan['key_message'] ?? '')) . "\n\n— Bộ não nội dung (lệnh #$id). Lịch đăng Fanpage: " . url('may-noi-dung', ['tab' => 'lich']),
        ]);
        if ($err || !$pid) {
            $pdo->prepare("UPDATE ce_campaigns SET status = 'Lỗi', error = ? WHERE id = ?")->execute(['Không tạo được dự án: ' . (is_array($err) ? implode(', ', $err) : (string) $err), $id]);
            return ['ok' => false, 'project_id' => 0, 'contents' => 0, 'posts' => 0, 'tasks' => 0, 'group_posts' => 0];
        }
        $pid = (int) $pid;
        $tasks = 0;
        $task = static function (string $title, string $phase, int $dueDay, string $prio, string $desc, bool $leadTask = false) use (&$tasks, $pid, $mkt, $staff, &$load, $owner): ?int {
            [$who] = Playbooks::pick($mkt, $leadTask, $staff, $load);
            [$tid, $e] = Records::save('tasks', ['title' => mb_substr($title, 0, 250), 'assignee' => $who ?: $owner, 'department_id' => $mkt ?: '', 'project_id' => $pid, 'phase' => $phase,
                'deadline' => date('Y-m-d 17:00', strtotime('+' . max(0, $dueDay) . ' day')), 'priority' => $prio, 'status' => 'Cần làm', 'progress' => 0, 'description' => $desc]);
            if (!$e && $tid) {
                $tasks++;
                return (int) $tid;
            }
            return null;
        };
        // Tài liệu: hướng dẫn Dự án Claude + bộ dựng fanpage
        $cp = $plan['claude_project'] ?? [];
        $docText = "CÁCH DÙNG: vào claude.ai > Projects > Create project, đặt tên \"" . trim((string) ($cp['name'] ?? $name)) . "\", dán toàn bộ phần HƯỚNG DẪN bên dưới vào ô Project instructions, "
            . "tải thêm ảnh sản phẩm / tài liệu thương hiệu vào Project knowledge. Từ đó mọi đoạn chat trong dự án đều viết đúng giọng và đúng chiến dịch.\n\n=== HƯỚNG DẪN ===\n" . trim((string) ($cp['instructions'] ?? ''));
        Records::save('docs', ['title' => mb_substr('Dự án Claude: ' . (trim((string) ($cp['name'] ?? '')) ?: $name), 0, 250), 'category' => 'Kế hoạch dự án', 'project_id' => $pid, 'content' => $docText, 'source' => 'Bộ não nội dung #' . $id]);
        $kit = $plan['page_kit'] ?? [];
        if (!empty($kit['needed']) || (int) $c['new_page']) {
            $kitText = "Tên trang: {$kit['name']}\nUsername: {$kit['username']}\nBio: {$kit['bio']}\nNút hành động: {$kit['cta_button']}\n\nGiới thiệu:\n{$kit['about']}\n\nẢnh đại diện: {$kit['avatar_brief']}\nẢnh bìa: {$kit['cover_brief']}\n\n9 bài đầu tiên:\n{$kit['first_posts']}\n\n"
                . "SAU KHI TẠO TRANG: vào CRM > Chăm sóc khách hàng > Tin nhắn khách hàng > Facebook, bấm \"Thêm / kết nối lại Fanpage\" và tích trang mới để Bộ não nội dung đăng bài được.";
            Records::save('docs', ['title' => mb_substr('Bộ dựng fanpage mới: ' . ($kit['name'] ?? $name), 0, 250), 'category' => 'Thương hiệu', 'project_id' => $pid, 'content' => $kitText, 'source' => 'Bộ não nội dung #' . $id]);
            $task('Tạo fanpage mới "' . ($kit['name'] ?? '') . '" theo bộ dựng trong Kho tri thức, rồi kết nối vào CRM', '1. Chuẩn bị', 1, 'Cao',
                "Facebook không cho phần mềm tự tạo trang: người làm tạo tay (facebook.com/pages/create) theo tài liệu \"Bộ dựng fanpage mới\" của dự án, rồi kết nối trang vào CRM để hệ thống tự đăng.", true);
        }
        $task('Tạo Dự án Claude cho chiến dịch (dán bộ hướng dẫn)', '1. Chuẩn bị', 1, 'Bình thường', "Mở tài liệu \"Dự án Claude\" của dự án này trong Kho tri thức và làm theo phần CÁCH DÙNG.");
        // Video => Nội dung & lịch đăng + việc sản xuất
        $contentIds = [];
        foreach (array_slice((array) ($plan['videos'] ?? []), 0, 8) as $i => $v) {
            $script = "HOOK: {$v['hook']}\nThời lượng: {$v['duration_s']} giây · Định dạng: {$v['format']}\n\nCẢNH QUAY / CẢNH AI:\n";
            foreach ((array) ($v['scenes'] ?? []) as $k => $s) {
                $script .= 'Cảnh ' . ($k + 1) . " ({$s['time']})\n  Hình: {$s['visual']}\n  Lời đọc: {$s['voiceover']}\n  Chữ trên màn hình: {$s['on_screen_text']}\n  Prompt AI video: {$s['ai_prompt']}\n";
            }
            $script .= "\nCaption: {$v['caption']}\nHashtag: {$v['hashtags']}\nCTA: {$v['cta']}\nNhạc gợi ý: {$v['music']}\n\n— Bộ não nội dung (lệnh #$id).";
            [$cid, $e] = Records::save('contents', ['title' => mb_substr((string) $v['title'], 0, 200), 'brand' => $brand ?? '', 'format' => 'Video ngắn', 'channel' => 'Facebook', 'owner' => '',
                'stage' => 'Quay / thiết kế', 'project_id' => $pid, 'script' => mb_substr($script, 0, 15000)]);
            if ($e || !$cid) {
                continue;
            }
            $contentIds[$i] = (int) $cid;
            $n = $i + 1;
            $task("Video $n: tạo cảnh AI / quay theo kịch bản \"{$v['title']}\"", '2. Sản xuất video', min($days - 1, 1 + $i), 'Cao',
                "Kịch bản + prompt từng cảnh: " . url('ql', ['e' => 'contents', 'id' => $cid]) . "\nDán prompt tiếng Anh của từng cảnh vào công cụ video AI (Veo / Kling / Runway…) hoặc quay thật theo phần Hình. Lời đọc có thể thu ngay trong Dựng video.");
            $task("Video $n: dựng, xuất MP4 và tải lên lịch đăng", '3. Dựng & đăng', min($days - 1, 2 + $i), 'Cao',
                "Dựng trong CRM: " . url('dung-video', ['content' => $cid]) . "\nXuất MP4 rồi vào Bộ não nội dung > Lịch đăng Fanpage, bấm \"Tải video\" ở bài của video này. Bài chỉ tự đăng khi đã có video.");
        }
        // Bài Fanpage
        $posts = 0;
        $slots = MediaTeam::slots();
        $status = self::on('tu_duyet') ? 'Đã duyệt' : 'Chờ duyệt';
        $ins = $pdo->prepare('INSERT INTO ce_posts (campaign_id, content_id, page_id, kind, title, message, image_prompt, scheduled_at, status, approved_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach (array_slice((array) ($plan['posts'] ?? []), 0, 40) as $k => $p) {
            $day = max(1, min($days, (int) ($p['day'] ?? 1)));
            $time = preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim((string) ($p['time'] ?? '')), $m) ? sprintf('%02d:%02d', $m[1], $m[2]) : $slots[$k % count($slots)];
            $at = date('Y-m-d', strtotime("+$day day")) . ' ' . $time . ':00';
            $vi = (int) ($p['video_index'] ?? -1);
            $cid = $contentIds[$vi] ?? null;
            $msg = trim((string) ($p['message'] ?? ''));
            if ($msg === '') {
                continue;
            }
            if (!$cid) { // bài chữ cũng có bản ghi trong Nội dung & lịch đăng để theo dõi chung
                [$cid2, $e] = Records::save('contents', ['title' => mb_substr((string) ($p['title'] ?: mb_substr($msg, 0, 80)), 0, 200), 'brand' => $brand ?? '', 'format' => 'Bài viết', 'channel' => 'Facebook',
                    'owner' => '', 'stage' => 'Chờ duyệt', 'publish_at' => substr($at, 0, 16), 'project_id' => $pid, 'script' => $msg]);
                $cidUse = !$e && $cid2 ? (int) $cid2 : null;
            } else {
                $cidUse = $cid;
                $pdo->prepare('UPDATE ka_contents SET publish_at = ? WHERE id = ? AND publish_at IS NULL')->execute([$at, $cid]);
            }
            $ins->execute([$id, $cidUse, (string) $c['page_id'], $cid ? 'video' : 'text', mb_substr((string) ($p['title'] ?? ''), 0, 250), $msg, $cid ? null : (trim((string) ($p['image_prompt'] ?? '')) ?: null), $at, $status, $status === 'Đã duyệt' ? 'tu-dong' : '']);
            $posts++;
        }
        if ($posts) {
            $task('Duyệt lịch đăng Fanpage của chiến dịch', '1. Chuẩn bị', 0, 'Cao', 'Đọc và sửa nội dung từng bài, bấm Duyệt: ' . url('may-noi-dung', ['tab' => 'lich', 'camp' => $id]) . ($c['page_id'] === '' ? "\nChưa chọn fanpage: chọn trang cho từng bài trước khi duyệt." : ''), true);
        }
        // Hội nhóm: mỗi nhóm một bài (xoay vòng các góc), giao việc đăng tay
        $gp = 0;
        $variants = array_values(array_filter((array) ($plan['group_posts'] ?? []), static fn ($g) => trim((string) ($g['message'] ?? '')) !== ''));
        if ($variants) {
            $gIns = $pdo->prepare('INSERT INTO ce_group_posts (group_id, campaign_id, task_id, message, due_at) VALUES (?, ?, ?, ?, ?)');
            foreach (self::groups(true) as $k => $g) {
                $v = $variants[$k % count($variants)];
                $dueDay = 1 + ($k % max(1, $days - 1));
                $tid = $task('Đăng bài vào nhóm "' . $g['name'] . '"', '4. Hội nhóm', $dueDay, 'Bình thường',
                    "Nội dung soạn sẵn + nút sao chép: " . url('may-noi-dung', ['tab' => 'nhom']) . "\nĐăng bằng tài khoản thật của mình, đọc luật nhóm trước. Đăng xong bấm \"Đã đăng\" và dán link bài.");
                $gIns->execute([(int) $g['id'], $id, $tid, (string) $v['message'], date('Y-m-d 20:00:00', strtotime("+$dueDay day"))]);
                $gp++;
            }
        }
        $pdo->prepare("UPDATE ce_campaigns SET status = 'Xong', title = ?, project_id = ?, plan_json = ?, error = NULL, done_at = NOW() WHERE id = ?")
            ->execute([$name, $pid, json_encode($plan, JSON_UNESCAPED_UNICODE), $id]);
        $msg = "Bộ não nội dung đã tạo dự án \"$name\": " . count($contentIds) . " video, $posts bài Fanpage, $tasks việc" . ($gp ? ", $gp bài hội nhóm" : '') . '.';
        $notify = array_filter(array_unique([$owner, $lead]));
        foreach (Records::query("SELECT username FROM users WHERE active = 1 AND level = 'admin'") as $u) {
            $notify[] = $u['username'];
        }
        foreach (array_unique($notify) as $u) {
            Notify::send($u, 'layers', $msg, url('du-an', ['id' => $pid]));
        }
        return ['ok' => true, 'project_id' => $pid, 'contents' => count($contentIds), 'posts' => $posts, 'tasks' => $tasks, 'group_posts' => $gp];
    }

    // ------------------------------------------------------------------ 2) Lịch đăng Fanpage

    public static function posts(array $o = []): array
    {
        $w = ['1=1'];
        $p = [];
        if (!empty($o['status'])) {
            $w[] = 'status = ?';
            $p[] = $o['status'];
        }
        if (!empty($o['campaign'])) {
            $w[] = 'campaign_id = ?';
            $p[] = (int) $o['campaign'];
        }
        $st = self::db()->prepare('SELECT * FROM ce_posts WHERE ' . implode(' AND ', $w) . " ORDER BY status = 'Đã đăng', status = 'Bỏ', scheduled_at LIMIT " . max(1, min(500, (int) ($o['limit'] ?? 200))));
        $st->execute($p);
        return $st->fetchAll();
    }

    public static function post(int $id): ?array
    {
        $st = self::db()->prepare('SELECT * FROM ce_posts WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** Tệp media của bài: tệp riêng của bài, không có thì tệp gắn ở bản ghi Nội dung. Trả về [đường dẫn tuyệt đối, loại] hoặc null. */
    public static function media(array $post): ?array
    {
        $rel = (string) $post['media'];
        if ($rel === '' && (int) $post['content_id'] > 0) {
            $rel = (string) (Records::query('SELECT file FROM ka_contents WHERE id = ?', [(int) $post['content_id']])[0]['file'] ?? '');
        }
        if ($rel === '' || str_contains($rel, '..')) {
            return null;
        }
        $abs = Records::uploadDir() . '/' . $rel;
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        $kind = in_array($ext, self::VIDEO_EXT, true) ? 'video' : (in_array($ext, self::IMAGE_EXT, true) ? 'photo' : null);
        return $kind && is_file($abs) ? [$abs, $kind] : null;
    }

    public static function savePost(int $id, array $in): void
    {
        $p = self::post($id);
        if (!$p || $p['status'] === 'Đã đăng') {
            throw new InvalidArgumentException('Bài này đã đăng hoặc không còn.');
        }
        $msg = trim((string) ($in['message'] ?? $p['message']));
        $at = strtotime(str_replace('T', ' ', (string) ($in['scheduled_at'] ?? $p['scheduled_at'])));
        if ($msg === '' || !$at) {
            throw new InvalidArgumentException('Cần nội dung và giờ đăng.');
        }
        $page = trim((string) ($in['page_id'] ?? $p['page_id']));
        if ($page !== '' && !Facebook::page($page)) {
            throw new InvalidArgumentException('Fanpage không còn kết nối.');
        }
        self::db()->prepare('UPDATE ce_posts SET message = ?, scheduled_at = ?, page_id = ?, error = IF(status = \'Lỗi\', error, NULL) WHERE id = ?')->execute([$msg, date('Y-m-d H:i:s', $at), $page, $id]);
        if ((int) $p['content_id'] > 0) {
            self::db()->prepare('UPDATE ka_contents SET publish_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', $at), (int) $p['content_id']]);
        }
    }

    public static function setStatus(int $id, string $status): void
    {
        $p = self::post($id);
        if (!$p || $p['status'] === 'Đã đăng' || !in_array($status, ['Chờ duyệt', 'Đã duyệt', 'Bỏ'], true)) {
            throw new InvalidArgumentException('Không đổi được trạng thái bài này.');
        }
        if ($status === 'Đã duyệt' && $p['page_id'] === '') {
            throw new InvalidArgumentException('Chọn fanpage cho bài trước khi duyệt.');
        }
        self::db()->prepare('UPDATE ce_posts SET status = ?, approved_by = ?, attempts = 0, error = NULL WHERE id = ?')
            ->execute([$status, $status === 'Đã duyệt' ? (string) (Perm::me()['username'] ?? '') : '', $id]);
        if ((int) $p['content_id'] > 0) {
            self::db()->prepare('UPDATE ka_contents SET stage = ? WHERE id = ? AND stage <> \'Đã đăng\'')->execute([$status === 'Đã duyệt' ? 'Đã lên lịch' : 'Chờ duyệt', (int) $p['content_id']]);
        }
    }

    public static function attach(int $id, array $up): void
    {
        $p = self::post($id);
        if (!$p || $p['status'] === 'Đã đăng') {
            throw new InvalidArgumentException('Bài này đã đăng hoặc không còn.');
        }
        $ext = strtolower(pathinfo((string) ($up['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, [...self::VIDEO_EXT, ...self::IMAGE_EXT], true)) {
            throw new InvalidArgumentException('Chỉ nhận video (mp4, mov, webm) hoặc ảnh (jpg, png, webp).');
        }
        $rel = Records::storeUpload('contents', $up);
        if (str_starts_with($rel, '!')) {
            throw new InvalidArgumentException(substr($rel, 1));
        }
        self::db()->prepare('UPDATE ce_posts SET media = ?, kind = ?, error = NULL WHERE id = ?')->execute([$rel, in_array($ext, self::VIDEO_EXT, true) ? 'video' : 'photo', $id]);
        if ((int) $p['content_id'] > 0) {
            self::db()->prepare("UPDATE ka_contents SET file = ?, stage = IF(stage IN ('Ý tưởng','Viết kịch bản','Quay / thiết kế','Dựng / hoàn thiện'), 'Chờ duyệt', stage) WHERE id = ?")->execute([$rel, (int) $p['content_id']]);
        }
    }

    /** Giải thích lỗi quyền Facebook bằng tiếng Việt. */
    public static function explain(string $msg): string
    {
        if (preg_match('/pages_manage_posts|pages_manage_engagement|pages_read_user_content|\(#200\)|\(#10\)|permission/i', $msg)) {
            return $msg . ' → Fanpage chưa cấp quyền đăng bài / trả lời bình luận cho CRM: quản trị thêm quyền pages_manage_posts, pages_manage_engagement, pages_read_user_content vào cấu hình Đăng nhập Facebook của app, rồi bấm "Thêm / kết nối lại Fanpage".';
        }
        return $msg;
    }

    /** Đăng một bài ngay. Bài video chưa có tệp video thì không đăng (báo lỗi để người làm tải video lên). */
    public static function publish(int $id): array
    {
        $p = self::post($id);
        if (!$p || $p['status'] === 'Đã đăng') {
            throw new InvalidArgumentException('Bài này đã đăng hoặc không còn.');
        }
        $pdo = self::db();
        $page = $p['page_id'] !== '' ? Facebook::page((string) $p['page_id']) : null;
        try {
            if (!$page) {
                throw new FacebookError('Chưa chọn fanpage hoặc fanpage đã ngắt kết nối.');
            }
            $media = self::media($p);
            if ($p['kind'] === 'video' && (!$media || $media[1] !== 'video')) {
                throw new FacebookError('Bài video chưa có tệp video: dựng xong thì bấm "Tải video" ở bài này.');
            }
            $tok = (string) $page['access_token'];
            $pg = '/' . rawurlencode((string) $p['page_id']);
            if ($media && $media[1] === 'video') {
                $res = Facebook::upload($pg . '/videos', ['description' => (string) $p['message'], 'title' => mb_substr((string) $p['title'], 0, 250)], $tok, $media[0], true);
            } elseif ($media) {
                $res = Facebook::upload($pg . '/photos', ['message' => (string) $p['message']], $tok, $media[0]);
            } else {
                $res = Facebook::upload($pg . '/feed', ['message' => (string) $p['message']], $tok);
            }
            $fbId = (string) ($res['post_id'] ?? $res['id'] ?? '');
            if ($fbId === '') {
                throw new FacebookError('Facebook không trả mã bài đăng.');
            }
            $pdo->prepare("UPDATE ce_posts SET status = 'Đã đăng', fb_post_id = ?, posted_at = NOW(), error = NULL WHERE id = ?")->execute([$fbId, $id]);
            if ((int) $p['content_id'] > 0) {
                $pdo->prepare("UPDATE ka_contents SET stage = 'Đã đăng', link = ?, publish_at = COALESCE(publish_at, NOW()) WHERE id = ?")->execute([self::permalink($fbId), (int) $p['content_id']]);
            }
            Records::log('dang', 'ce_posts', $id, 'Đăng Fanpage ' . $page['name'] . ': ' . mb_substr((string) ($p['title'] ?: $p['message']), 0, 120));
            return ['ok' => true, 'fb_post_id' => $fbId];
        } catch (FacebookError $e) {
            $msg = self::explain($e->getMessage());
            $pdo->prepare("UPDATE ce_posts SET attempts = attempts + 1, error = ?, status = IF(attempts >= 3, 'Lỗi', status) WHERE id = ?")->execute([$msg, $id]);
            return ['ok' => false, 'error' => $msg];
        }
    }

    public static function permalink(string $fbId): string
    {
        return 'https://www.facebook.com/' . rawurlencode($fbId);
    }

    /** Cron: đăng các bài đã duyệt tới giờ (tối đa $max bài / lượt). Bài thiếu video báo người phụ trách 1 lần. */
    public static function publishDue(int $max = 5): array
    {
        if (!Facebook::configured()) {
            return [];
        }
        $out = [];
        $rows = self::db()->query("SELECT id, title, error, attempts, campaign_id FROM ce_posts WHERE status = 'Đã duyệt' AND scheduled_at <= NOW() AND attempts < 3 ORDER BY scheduled_at LIMIT " . max(1, $max))->fetchAll();
        foreach ($rows as $r) {
            $res = self::publish((int) $r['id']);
            $out[] = 'Fanpage: ' . mb_substr((string) $r['title'], 0, 60) . ' => ' . ($res['ok'] ? 'đã đăng' : 'lỗi: ' . $res['error']);
            if (!$res['ok'] && (int) $r['attempts'] === 0) {
                foreach (self::alertUsers((int) $r['campaign_id']) as $u) {
                    Notify::send($u, 'shield', 'Chưa đăng được bài Fanpage "' . mb_substr((string) $r['title'], 0, 60) . '": ' . mb_substr($res['error'], 0, 200), url('may-noi-dung', ['tab' => 'lich']));
                }
            }
        }
        return $out;
    }

    private static function alertUsers(int $campaignId): array
    {
        $u = [];
        if ($campaignId && ($c = self::campaign($campaignId)) && $c['created_by'] !== 'tu-dong') {
            $u[] = (string) $c['created_by'];
        }
        foreach (array_filter(Users::all(true), static fn ($x) => $x['level'] !== 'admin' && Perm::userHas(['level' => 'staff'] + $x, 'contents')) as $r) {
            $u[] = $r['username'];
        }
        return array_values(array_unique(array_filter($u)));
    }

    // ------------------------------------------------------------------ 3) Bình luận

    /** Kéo bình luận mới của bài đã đăng 14 ngày qua (mỗi bài 30 phút / lần), AI soạn trả lời, tự gửi nếu bật. */
    public static function syncComments(int $deadline): array
    {
        if (!Facebook::configured()) {
            return [];
        }
        $pdo = self::db();
        $rows = $pdo->query("SELECT * FROM ce_posts WHERE status = 'Đã đăng' AND fb_post_id <> '' AND posted_at >= NOW() - INTERVAL 14 DAY AND comments_at < " . (time() - 1800) . ' ORDER BY comments_at LIMIT 10')->fetchAll();
        $new = 0;
        $err = null;
        $ins = $pdo->prepare('INSERT IGNORE INTO ce_comments (comment_id, post_id, page_id, from_name, message, created_time) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($rows as $p) {
            if (time() > $deadline) {
                break;
            }
            $page = Facebook::page((string) $p['page_id']);
            if (!$page) {
                continue;
            }
            try {
                $res = Facebook::call('GET', '/' . rawurlencode((string) $p['fb_post_id']) . '/comments', ['fields' => 'id,from{id,name},message,created_time', 'filter' => 'stream', 'order' => 'reverse_chronological', 'limit' => 50], (string) $page['access_token']);
                foreach ($res['data'] ?? [] as $cm) {
                    if (($cm['from']['id'] ?? '') === (string) $p['page_id'] || trim((string) ($cm['message'] ?? '')) === '') {
                        continue; // bình luận của chính trang / chỉ có ảnh
                    }
                    $ins->execute([(string) $cm['id'], (int) $p['id'], (string) $p['page_id'], mb_substr((string) ($cm['from']['name'] ?? 'Khách'), 0, 190), (string) $cm['message'],
                        date('Y-m-d H:i:s', strtotime((string) ($cm['created_time'] ?? 'now')) ?: time())]);
                    $new += $ins->rowCount();
                }
            } catch (FacebookError $e) {
                $err = self::explain($e->getMessage());
            }
            $pdo->prepare('UPDATE ce_posts SET comments_at = ? WHERE id = ?')->execute([time(), (int) $p['id']]);
        }
        Settings::set('ce_comment_error', $err);
        $out = $new || $err ? ['Bình luận Fanpage: ' . $new . ' mới' . ($err ? ' · lỗi: ' . $err : '')] : [];
        if (Ai::ready() && time() < $deadline - 20) {
            $out = array_merge($out, self::draftReplies(8, $deadline));
        }
        return $out;
    }

    public static function comments(string $status = '', int $limit = 100): array
    {
        $sql = 'SELECT c.*, p.title post_title, p.fb_post_id FROM ce_comments c LEFT JOIN ce_posts p ON p.id = c.post_id' . ($status !== '' ? ' WHERE c.status = ?' : '') . ' ORDER BY c.status = \'Đã trả lời\', c.created_time DESC LIMIT ' . max(1, min(300, $limit));
        $st = self::db()->prepare($sql);
        $st->execute($status !== '' ? [$status] : []);
        return $st->fetchAll();
    }

    /** AI soạn trả lời cho bình luận mới; bật "tự trả lời" thì gửi luôn. */
    public static function draftReplies(int $max, int $deadline): array
    {
        $pdo = self::db();
        $rows = $pdo->query("SELECT c.*, p.message post_msg, p.campaign_id FROM ce_comments c JOIN ce_posts p ON p.id = c.post_id WHERE c.status = 'Mới' ORDER BY c.created_time LIMIT " . max(1, $max))->fetchAll();
        $n = 0;
        $sent = 0;
        foreach ($rows as $r) {
            if (time() > $deadline) {
                break;
            }
            $guide = '';
            if ((int) $r['campaign_id'] && ($c = self::campaign((int) $r['campaign_id'])) && $c['plan_json']) {
                $guide = (string) (json_decode((string) $c['plan_json'], true)['comment_guide'] ?? '');
            }
            $res = Ai::call("Bạn là admin fanpage của King Alan, trả lời bình luận khách ngắn gọn (1–3 câu), thân thiện, xưng \"shop\" hoặc \"em\", đúng thông tin thật. "
                . "Hỏi giá / mua: mời nhắn tin cho trang để được tư vấn. Không hứa điều không có trong dữ liệu. Bình luận spam / chửi bới / không cần trả lời: trả đúng chữ BO_QUA.\n" . ($guide !== '' ? "Hướng dẫn của chiến dịch: $guide\n" : '') . "\n" . Ai::knowledge(), '',
                [['role' => 'user', 'content' => "Bài đăng: " . mb_substr((string) $r['post_msg'], 0, 1500) . "\n\nBình luận của {$r['from_name']}: {$r['message']}\n\nViết câu trả lời (chỉ nội dung trả lời)."]], ['max_tokens' => 500, 'timeout' => 60]);
            if ($res['text'] === null) {
                break; // AI lỗi: để lượt sau
            }
            $reply = trim((string) $res['text']);
            if ($reply === '' || preg_match('/^\W*BO_QUA\W*$/u', $reply)) {
                $pdo->prepare("UPDATE ce_comments SET status = 'Bỏ qua', reply = NULL WHERE comment_id = ?")->execute([$r['comment_id']]);
                continue;
            }
            $pdo->prepare("UPDATE ce_comments SET status = 'AI soạn', reply = ? WHERE comment_id = ?")->execute([$reply, $r['comment_id']]);
            $n++;
            if (self::on('tu_tra_loi') && self::reply((string) $r['comment_id'], $reply, 'tu-dong')['ok']) {
                $sent++;
            }
        }
        return $n ? ["Bình luận: AI soạn $n trả lời" . ($sent ? ", đã tự gửi $sent" : '')] : [];
    }

    public static function reply(string $commentId, string $text, ?string $by = null): array
    {
        $pdo = self::db();
        $st = $pdo->prepare('SELECT * FROM ce_comments WHERE comment_id = ?');
        $st->execute([$commentId]);
        $c = $st->fetch();
        $text = trim($text);
        if (!$c || $text === '') {
            return ['ok' => false, 'error' => 'Thiếu nội dung trả lời.'];
        }
        $page = Facebook::page((string) $c['page_id']);
        try {
            if (!$page) {
                throw new FacebookError('Fanpage đã ngắt kết nối.');
            }
            Facebook::upload('/' . rawurlencode($commentId) . '/comments', ['message' => $text], (string) $page['access_token']);
            $pdo->prepare("UPDATE ce_comments SET status = 'Đã trả lời', reply = ?, replied_by = ?, replied_at = NOW(), error = NULL WHERE comment_id = ?")
                ->execute([$text, $by ?? (string) (Perm::me()['username'] ?? ''), $commentId]);
            return ['ok' => true];
        } catch (FacebookError $e) {
            $msg = self::explain($e->getMessage());
            $pdo->prepare('UPDATE ce_comments SET error = ?, reply = ? WHERE comment_id = ?')->execute([$msg, $text, $commentId]);
            return ['ok' => false, 'error' => $msg];
        }
    }

    public static function skipComment(string $commentId): void
    {
        self::db()->prepare("UPDATE ce_comments SET status = 'Bỏ qua' WHERE comment_id = ? AND status <> 'Đã trả lời'")->execute([$commentId]);
    }

    // ------------------------------------------------------------------ 4) Hội nhóm

    public static function groups(bool $activeOnly = false): array
    {
        return self::db()->query('SELECT * FROM ce_groups' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY active DESC, name')->fetchAll();
    }

    public static function saveGroup(array $in, ?int $id = null): int
    {
        $name = trim((string) ($in['name'] ?? ''));
        $link = trim((string) ($in['link'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Nhập tên nhóm.');
        }
        if ($link !== '' && !preg_match('#^https://(www\.|m\.)?facebook\.com/groups/[\w.\-]+/?#i', $link)) {
            throw new InvalidArgumentException('Link nhóm phải dạng https://www.facebook.com/groups/...');
        }
        $v = [mb_substr($name, 0, 190), mb_substr($link, 0, 500), mb_substr(trim((string) ($in['topic'] ?? '')), 0, 255), trim((string) ($in['rules'] ?? '')), !empty($in['active']) || $id === null ? 1 : 0];
        if ($id) {
            self::db()->prepare('UPDATE ce_groups SET name = ?, link = ?, topic = ?, rules = ?, active = ? WHERE id = ?')->execute([...$v, $id]);
            return $id;
        }
        self::db()->prepare('INSERT INTO ce_groups (name, link, topic, rules, active) VALUES (?, ?, ?, ?, ?)')->execute($v);
        return (int) self::db()->lastInsertId();
    }

    public static function deleteGroup(int $id): void
    {
        self::db()->prepare('DELETE FROM ce_groups WHERE id = ?')->execute([$id]);
        self::db()->prepare("DELETE FROM ce_group_posts WHERE group_id = ? AND status = 'Chờ đăng'")->execute([$id]);
    }

    public static function groupPosts(int $limit = 100): array
    {
        return self::db()->query("SELECT gp.*, g.name group_name, g.link group_link, g.rules group_rules FROM ce_group_posts gp JOIN ce_groups g ON g.id = gp.group_id ORDER BY gp.status <> 'Chờ đăng', gp.due_at LIMIT " . max(1, min(300, $limit)))->fetchAll();
    }

    /** Người làm đăng tay xong: lưu link, đóng việc đã giao. */
    public static function markGroupPost(int $id, string $status, string $link = ''): void
    {
        if (!in_array($status, ['Đã đăng', 'Bỏ', 'Chờ đăng'], true)) {
            throw new InvalidArgumentException('Trạng thái không hợp lệ.');
        }
        $link = trim($link);
        if ($link !== '' && !preg_match('#^https://([\w-]+\.)?facebook\.com/#i', $link)) {
            throw new InvalidArgumentException('Link bài phải là link facebook.com.');
        }
        $pdo = self::db();
        $pdo->prepare('UPDATE ce_group_posts SET status = ?, link = ?, posted_by = ?, posted_at = IF(? = \'Đã đăng\', NOW(), NULL) WHERE id = ?')
            ->execute([$status, mb_substr($link, 0, 500), (string) (Perm::me()['username'] ?? ''), $status, $id]);
        $tid = (int) ($pdo->query('SELECT task_id FROM ce_group_posts WHERE id = ' . $id)->fetchColumn() ?: 0);
        if ($tid && $status !== 'Chờ đăng') {
            $pdo->prepare("UPDATE ka_tasks SET status = 'Hoàn thành', progress = 100 WHERE id = ?")->execute([$tid]);
        }
    }

    // ------------------------------------------------------------------ 5) Tự chạy hằng tuần

    /** Sáng thứ Hai (từ 7h) tự ra lệnh cho tuần mới nếu bật; chạy AI luôn (cron có thời gian). */
    public static function weeklyCron(): ?string
    {
        if (!self::on('hang_tuan') || !Ai::ready() || (int) date('N') !== 1 || (int) date('G') < 7) {
            return null;
        }
        $week = date('o-W');
        if (Settings::get('ce_tuan') === $week) {
            return null;
        }
        Settings::set('ce_tuan', $week);
        $pages = Facebook::configured() ? Facebook::pages() : [];
        $page = (string) (Settings::get('ce_page') ?: ($pages[0]['page_id'] ?? ''));
        $brief = trim((string) Settings::get('ce_brief_tuan')) ?: 'Tuần mới: tăng nhận diện thương hiệu và ra đơn cho sản phẩm chủ lực trên Fanpage, dựa trên vấn đề khách đang quan tâm nhất trong nghiên cứu mới nhất của Đội Media.';
        $id = self::start(['brief' => $brief, 'page_id' => $page, 'product_id' => (int) Settings::get('ce_product', '0'), 'videos' => 3, 'days' => 7], true);
        $r = self::run($id);
        return 'Bộ não nội dung tự chạy tuần ' . $week . ': ' . ($r['ok'] ? 'đã tạo dự án #' . $r['project_id'] . ', ' . $r['posts'] . ' bài' : 'lỗi ' . ($r['error'] ?? ''));
    }

    /** Một lượt cron (10 phút): đăng bài tới giờ, kéo bình luận + AI soạn trả lời. Lệnh hằng tuần chạy riêng (weeklyCron) sau đồng bộ sàn. */
    public static function cron(int $budget = 120): array
    {
        $out = [];
        $deadline = time() + $budget;
        try {
            $out = array_merge($out, self::publishDue());
        } catch (Throwable $e) {
            $out[] = 'Đăng Fanpage LỖI: ' . $e->getMessage();
        }
        try {
            $out = array_merge($out, self::syncComments($deadline));
        } catch (Throwable $e) {
            $out[] = 'Bình luận Fanpage LỖI: ' . $e->getMessage();
        }
        return $out;
    }
}

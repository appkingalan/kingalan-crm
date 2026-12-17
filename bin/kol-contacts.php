<?php
declare(strict_types=1);

/**
 * Quét SĐT / email creator đã nhắn trong hộp thư Affiliate + thống kê để kiểm tra. Deploy chạy file này.
 * Log GitHub Actions là công khai (repo public): chỉ in SỐ LƯỢNG và TÊN TRƯỜNG, không in số điện thoại, tên hay nội dung tin.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
try {
    if (!Records::ready()) {
        echo "KOL liên hệ: chưa có CSDL.\n";
        exit(0);
    }
    $db = TikTokCreators::db();
    $n = static fn (string $sql): int => (int) $db->query($sql)->fetchColumn();
    $found = TikTokCreators::scanContacts();
    $found += TikTokCreators::importKolContacts();
    echo 'KOL liên hệ: quét xong, ' . $found . " creator có liên hệ mới.\n";
    echo 'Creator có SĐT: ' . $n("SELECT COUNT(*) FROM tiktok_aff_creators WHERE phone <> ''") . ', có email: ' . $n("SELECT COUNT(*) FROM tiktok_aff_creators WHERE email <> ''") . "\n";
    echo 'Hội thoại: ' . $n('SELECT COUNT(*) FROM tiktok_aff_convs') . ', chưa biết mã IM creator: ' . $n("SELECT COUNT(*) FROM tiktok_aff_convs WHERE im_id = ''") . "\n";
    echo 'Tin nhắn: ' . $n('SELECT COUNT(*) FROM tiktok_aff_msgs') . ', của creator: ' . $n('SELECT COUNT(*) FROM tiktok_aff_msgs WHERE from_creator = 1')
        . ', tin creator có >=9 chữ số: ' . $n("SELECT COUNT(*) FROM tiktok_aff_msgs WHERE from_creator = 1 AND content REGEXP '[0-9][^a-zA-Z]{0,3}[0-9]{3}[^a-zA-Z]{0,3}[0-9]{3}'")
        . ', tin shop có >=9 chữ số: ' . $n("SELECT COUNT(*) FROM tiktok_aff_msgs WHERE from_creator = 0 AND content REGEXP '[0-9][^a-zA-Z]{0,3}[0-9]{3}[^a-zA-Z]{0,3}[0-9]{3}'") . "\n";
    $pc = "SELECT DISTINCT LOWER(creator) FROM tiktok_aff_samples WHERE status = 'PENDING' AND creator <> ''";
    echo 'Mẫu chờ duyệt: ' . $n("SELECT COUNT(*) FROM tiktok_aff_samples WHERE status = 'PENDING'") . ', số creator: ' . $n("SELECT COUNT(*) FROM ($pc) x")
        . ', creator đã có SĐT/email: ' . $n("SELECT COUNT(*) FROM tiktok_aff_creators WHERE (phone <> '' OR email <> '') AND username IN ($pc)")
        . ', creator đã có hội thoại: ' . $n("SELECT COUNT(DISTINCT username) FROM tiktok_aff_convs WHERE username IN ($pc)")
        . ', creator từng nhắn shop: ' . $n("SELECT COUNT(DISTINCT c.username) FROM tiktok_aff_convs c JOIN tiktok_aff_msgs m ON m.shop_id = c.shop_id AND m.conv_id = c.id AND m.from_creator = 1 WHERE c.username IN ($pc)") . "\n";
    echo 'Đã tự nhắn cảm ơn: ' . $n('SELECT COUNT(*) FROM tiktok_aff_samples WHERE thanks_at > 0') . ', duyệt trên CRM từ 16/12: ' . $n("SELECT COUNT(*) FROM tiktok_aff_samples WHERE approved_by <> '' AND approved_at >= 1797408600")
        . ', duyệt (mọi nơi) từ 16/12: ' . $n('SELECT COUNT(*) FROM tiktok_aff_samples WHERE approved_at >= 1797408600') . ', mẫu tin: ' . (TikTokCreators::thanksText() !== '' ? 'bật' : 'tắt')
        . ', lỗi gửi gần nhất: ' . mb_substr(preg_replace('/\d{9,}/', '#', (string) Settings::get('kol_thanks_err', '-')), 0, 160) . "\n";
    $types = $db->query('SELECT type, from_creator, COUNT(*) c FROM tiktok_aff_msgs GROUP BY type, from_creator ORDER BY c DESC LIMIT 12')->fetchAll();
    echo 'Loại tin: ' . implode(', ', array_map(static fn ($r) => $r['type'] . '/' . ((int) $r['from_creator'] ? 'creator' : 'shop') . '=' . $r['c'], $types)) . "\n";
    // Tên trường TikTok trả trong yêu cầu mẫu (không in giá trị) để xem có SĐT / địa chỉ nhận mẫu không
    $keys = [];
    $walk = static function (array $a, string $pre) use (&$walk, &$keys): void {
        foreach ($a as $k => $v) {
            $p = $pre . (is_int($k) ? '[]' : $k);
            if (is_array($v) && $v && substr_count($p, '.') < 3) {
                $walk(array_is_list($v) ? ($v[0] ?? []) : $v, $p . '.');
            } else {
                $keys[$p] = true;
            }
        }
    };
    foreach ($db->query("SELECT raw_json FROM tiktok_aff_samples WHERE raw_json IS NOT NULL AND raw_json <> '' ORDER BY first_seen DESC LIMIT 200") as $r) {
        $a = json_decode((string) $r['raw_json'], true);
        if (is_array($a)) {
            $walk($a, '');
        }
    }
    echo 'Trường trong yêu cầu mẫu: ' . implode(' ', array_keys($keys)) . "\n";
} catch (Throwable $e) {
    echo 'KOL liên hệ lỗi: ' . mb_substr($e->getMessage(), 0, 200) . "\n";
}

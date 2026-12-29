<?php
declare(strict_types=1);

/**
 * Ảnh sản phẩm từ TikTok Shop, không có thì từ Shopee: tải ảnh gốc về storage/uploads/products/tiktok|shopee (link ảnh sàn có hạn), gán vào ô "Ảnh sản phẩm".
 * Chỉ gán khi ô ảnh đang trống hoặc do chính app gán trước đó; ảnh anh tự tải lên được giữ nguyên.
 */
final class ProductImages
{
    /** @return array{set: int, failed: int} */
    public static function apply(int $max = 25): array
    {
        $pdo = Records::pdo();
        $auto = json_decode((string) Settings::get('img_auto', ''), true) ?: [];
        $img = [];
        $thumbs = [];
        foreach ($pdo->query("SELECT seller_sku, sku_id, image_url, image_thumb, product_status FROM tiktok_products WHERE image_url NOT IN ('', '-')
            ORDER BY product_status IN ('ACTIVATE','LIVE') DESC, update_time DESC")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $k = mb_strtolower(trim((string) $r['seller_sku']) ?: (string) $r['sku_id']);
            $img[$k] ??= (string) $r['image_url'];
            $thumbs[$k] ??= (string) $r['image_thumb'];
        }
        $spImg = []; // SKU không có ảnh TikTok thì lấy ảnh Shopee
        try {
            foreach ($pdo->query("SELECT seller_sku, sku_id, image_url FROM shopee_products WHERE image_url <> ''
                ORDER BY product_status = 'NORMAL' DESC, update_time DESC")->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $spImg[mb_strtolower(trim((string) $r['seller_sku']) ?: (string) $r['sku_id'])] ??= (string) $r['image_url'];
            }
        } catch (Throwable) {
            // chưa có bảng Shopee
        }
        $out = ['set' => 0, 'failed' => 0];
        $up = $pdo->prepare('UPDATE ka_products SET image = ? WHERE id = ?');
        foreach ($pdo->query('SELECT id, sku, tiktok_sku, shopee_sku, image FROM ka_products')->fetchAll(PDO::FETCH_ASSOC) as $p) {
            $key = mb_strtolower(trim((string) ($p['tiktok_sku'] ?: $p['sku'])));
            $url = $img[$key] ?? null;
            $dir = 'tiktok';
            if ($url === null) {
                $url = $spImg[mb_strtolower(trim((string) ($p['shopee_sku'] ?: $p['sku'])))] ?? null;
                $dir = 'shopee';
            }
            $id = (string) $p['id'];
            $mine = isset($auto[$id]) && $auto[$id] === (string) $p['image'];
            if ($url === null || ((string) $p['image'] !== '' && !$mine)) {
                continue;
            }
            $rel = 'products/' . $dir . '/' . sha1((string) strtok($url, '?')) . '.jpg';
            // ảnh nhỏ TikTok cho danh sách (máy chủ không cần thư viện GD)
            $t = $thumbs[$key] ?? '';
            if ($t !== '' && $t !== '-' && is_file(Records::uploadDir() . '/' . $rel) && !is_file(Records::uploadDir() . '/' . $rel . '.nho.jpg') && $max > 0) {
                $max--;
                self::download($t, Records::uploadDir() . '/' . $rel . '.nho.jpg');
            }
            if ((string) $p['image'] === $rel) {
                continue;
            }
            if (!is_file(Records::uploadDir() . '/' . $rel)) {
                if ($max-- <= 0 || !self::download($url, Records::uploadDir() . '/' . $rel)) {
                    $out['failed']++;
                    continue;
                }
            }
            $up->execute([$rel, $p['id']]);
            $auto[$id] = $rel;
            $out['set']++;
        }
        Settings::set('img_auto', json_encode($auto));
        return $out;
    }

    public static function download(string $url, string $to): bool
    {
        if (!preg_match('#^https?://#i', $url)) {
            return false;
        }
        if (!Records::ensureDir(dirname($to))) {
            return false;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_USERAGENT => 'KingAlanCRM/1.0']);
        $data = off_session(static fn () => curl_exec($ch));
        $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (!is_string($data) || $code !== 200 || strlen($data) < 100 || strlen($data) > 8 * 1024 * 1024
            || (!str_starts_with($type, 'image/') && @getimagesizefromstring($data) === false)) {
            return false;
        }
        return @file_put_contents($to, $data) !== false;
    }
}

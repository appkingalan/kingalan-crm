<?php
declare(strict_types=1);

/**
 * Xuất hướng dẫn sử dụng (app/guide.php) ra Markdown:
 *   php bin/guide-md.php > docs/HUONG-DAN-SU-DUNG.md
 * Kiểm thử tự động so sánh file docs với nội dung này để hai bản luôn khớp.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$guide = require dirname(__DIR__) . '/app/guide.php';
$out = "# Hướng dẫn sử dụng KING ALAN AI OS\n\n"
    . "Bản này sinh từ `app/guide.php` (cùng nội dung với trang **Cài đặt hệ thống > Hướng dẫn sử dụng** trong ứng dụng, địa chỉ `/?p=huong-dan`).\n\n## Mục lục\n\n";
foreach ($guide as $k => $g) {
    $out .= '- [' . $g['title'] . '](#' . $k . ")\n";
}
foreach ($guide as $k => $g) {
    $out .= "\n<a id=\"$k\"></a>\n\n## " . $g['title'] . "\n\n**Ai dùng:** " . $g['for'] . "\n\n**Dùng để:** " . $g['what'] . "\n\n### Các bước\n\n";
    foreach ($g['steps'] as $i => $s) {
        $out .= ($i + 1) . '. ' . $s . "\n";
    }
    foreach (['auto' => 'Hệ thống tự làm', 'note' => 'Lưu ý'] as $key => $h) {
        if ($g[$key]) {
            $out .= "\n### $h\n\n";
            foreach ($g[$key] as $s) {
                $out .= '- ' . $s . "\n";
            }
        }
    }
    if ($g['links']) {
        $out .= "\n**Mở nhanh:** " . implode(' · ', array_map(static fn ($l) => '`/?p=' . $l[1] . ($l[2] ? '&' . http_build_query($l[2]) : '') . '` (' . $l[0] . ')', $g['links'])) . "\n";
    }
}
echo $out;

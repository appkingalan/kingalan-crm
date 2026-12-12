<?php
declare(strict_types=1);
// Khung chung cho các trang pháp lý công khai (privacy, terms, data-deletion): không cần đăng nhập.
function legal_page(string $title, string $body): void
{
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'
        . htmlspecialchars($title) . ' · KING ALAN CRM</title><style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;max-width:860px;margin:40px auto;padding:0 20px;line-height:1.6;color:#1b2333}'
        . 'h1{color:#0e1b33}h2{margin-top:26px;color:#8a6a12}hr{margin:36px 0;border:0;border-top:1px solid #ddd}nav a{margin-right:14px;color:#8a6a12}</style></head><body>'
        . '<nav><a href="/privacy.php">Chính sách quyền riêng tư / Privacy</a><a href="/terms.php">Điều khoản / Terms</a><a href="/data-deletion.php">Xoá dữ liệu / Data deletion</a></nav>'
        . $body . '<hr><p style="font-size:13px;color:#667">KING ALAN GROUP COMPANY LIMITED · app.kingalan.com.vn · Cập nhật / Updated: 12/12/2026</p></body></html>';
}

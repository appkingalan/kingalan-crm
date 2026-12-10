<?php
declare(strict_types=1);

// Trang tạm để kiểm tra auto-deploy. Sẽ thay bằng CRM thật.
// Đọc commit hiện tại từ .git (không dùng shell_exec vì aaPanel thường tắt hàm này).
$commit = '';
$gitDir = dirname(__DIR__) . '/.git';
$head = @file_get_contents($gitDir . '/HEAD');
if (is_string($head)) {
    $head = trim($head);
    if (str_starts_with($head, 'ref: ')) {
        $ref = @file_get_contents($gitDir . '/' . substr($head, 5));
        $head = is_string($ref) ? trim($ref) : '';
    }
    $commit = substr($head, 0, 7);
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>King Alan CRM</title>
    <style>
        body { font-family: system-ui, sans-serif; display: grid; place-items: center; min-height: 100vh; margin: 0; background: #f5f5f4; color: #1c1917; }
        .card { background: #fff; padding: 2rem 2.5rem; border-radius: 12px; box-shadow: 0 1px 3px rgba(0,0,0,.08); text-align: center; }
        small { color: #78716c; }
    </style>
</head>
<body>
    <div class="card">
        <h1>King Alan CRM</h1>
        <p>Auto-deploy từ GitHub đang hoạt động ✅</p>
        <small>PHP <?= htmlspecialchars(PHP_VERSION) ?><?= $commit !== '' ? ' · commit ' . htmlspecialchars($commit) : '' ?></small>
    </div>
</body>
</html>

<?php
/** Cửa sổ chat nhỏ ở góc phải dưới (iframe do public/assets/js/chat-dock.js mở): cùng khung chat với trang Trò chuyện, bỏ menu và danh sách. @var string $content @var array $user */
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <base target="_top">
    <title>Chat · KING ALAN AI OS</title>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <?php foreach (['app', 'dash', 'records', 'call', 'vip', 'screen', 'chat', 'chat-dock'] as $c): ?><link rel="stylesheet" href="<?= e(asset('css/' . $c . '.css')) ?>">
    <?php endforeach; ?>
    <script>document.documentElement.classList.add('js')</script>
    <script src="<?= e(asset('js/watch.js')) ?>" data-url="<?= e(url('loi-trinh-duyet')) ?>"></script>
</head>
<body class="is-module zl-frame" data-page="chat">
<main class="main" id="main"><?= $content ?></main>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>

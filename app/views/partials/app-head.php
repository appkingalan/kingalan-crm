<?php /** Thẻ head để cài CRM lên điện thoại như app; dùng chung cho trang trong CRM và các trang chưa đăng nhập. */ ?>
<link rel="manifest" href="/manifest.json">
    <link rel="apple-touch-icon" href="<?= e(asset('img/app/icon-180.png')) ?>">
    <meta name="theme-color" content="#060b18">
    <meta name="apple-mobile-web-app-title" content="KING ALAN">
    <script>if (matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) { document.documentElement.classList.add('is-app'); }</script>

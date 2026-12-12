<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/legal.php';
legal_page('Điều khoản dịch vụ', <<<'HTML'
<h1>Điều khoản dịch vụ – KING ALAN CRM</h1>
<p>KING ALAN CRM là phần mềm nội bộ của KING ALAN GROUP COMPANY LIMITED. Chỉ nhân viên được cấp tài khoản mới được dùng; tài khoản là cá nhân, không chia sẻ.</p>
<p>Người dùng chỉ được dùng dữ liệu khách hàng trong CRM để chăm sóc khách hàng và vận hành kinh doanh của công ty, tuân thủ chính sách của TikTok Shop, Shopee, Meta và pháp luật Việt Nam về bảo vệ dữ liệu cá nhân. Mọi thao tác được ghi nhật ký.</p>
<p>Công ty có thể khoá tài khoản vi phạm, thay đổi hoặc ngừng tính năng bất kỳ lúc nào. Dữ liệu được xử lý theo <a href="/privacy.php">Chính sách quyền riêng tư</a>.</p>
<hr>
<h1>Terms of Service – KING ALAN CRM</h1>
<p>KING ALAN CRM is an internal tool of KING ALAN GROUP COMPANY LIMITED. Only employees with company-issued accounts may use it; accounts are personal and must not be shared.</p>
<p>Users may use customer data in the CRM only for customer care and the company's business operations, in compliance with TikTok Shop, Shopee and Meta platform policies and Vietnamese personal data protection law. All actions are logged.</p>
<p>The company may suspend accounts that violate these terms and may change or discontinue features at any time. Data is handled under our <a href="/privacy.php">Privacy Policy</a>.</p>
HTML);

<?php
declare(strict_types=1);

/**
 * Khởi động ứng dụng: đọc .env, mở session an toàn, nạp các hàm dùng chung.
 * Tất cả code PHP nằm ngoài public/ nên trình duyệt không truy cập trực tiếp được.
 */

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', __DIR__);

if (is_file(BASE_PATH . '/vendor/autoload.php')) {
    require BASE_PATH . '/vendor/autoload.php'; // thư viện cài bằng composer (Anthropic SDK)
}
require APP_PATH . '/helpers.php';
require APP_PATH . '/Users.php';
require APP_PATH . '/Auth.php';
require APP_PATH . '/Perm.php';
require APP_PATH . '/Records.php';
require APP_PATH . '/StaffAccounts.php';
require APP_PATH . '/Hooks.php';
require APP_PATH . '/Notify.php';
require APP_PATH . '/WebPush.php';
require APP_PATH . '/Chat.php';
require APP_PATH . '/Meet.php';
require APP_PATH . '/Live.php';
require APP_PATH . '/Ai.php';
require APP_PATH . '/AiTools.php';
require APP_PATH . '/AiOffline.php';
require APP_PATH . '/Agents.php';
require APP_PATH . '/Growth.php';
require APP_PATH . '/LiveTeam.php';
require APP_PATH . '/LiveRoom.php';
require APP_PATH . '/LiveResults.php';
require APP_PATH . '/Scorecard.php';
require APP_PATH . '/Setup.php';
require APP_PATH . '/Birthdays.php';
require APP_PATH . '/LunarVn.php';
require APP_PATH . '/Culture.php';
require APP_PATH . '/Deals.php';
require APP_PATH . '/Reminders.php';
require APP_PATH . '/Search.php';
require APP_PATH . '/CustomerView.php';
require APP_PATH . '/Today.php';
require APP_PATH . '/OrderPrint.php';
require APP_PATH . '/CsAlert.php';
require APP_PATH . '/CsNotify.php';
require APP_PATH . '/Upcoming.php';
require APP_PATH . '/KpiAuto.php';
require APP_PATH . '/StockCount.php';
require APP_PATH . '/Import.php';
require APP_PATH . '/Board.php';
require APP_PATH . '/Dedupe.php';
require APP_PATH . '/ProductDedupe.php';
require APP_PATH . '/SupplierDedupe.php';
require APP_PATH . '/Credit.php';
require APP_PATH . '/Profit.php';
require APP_PATH . '/SalesBoard.php';
require APP_PATH . '/WeeklySales.php';
require APP_PATH . '/CashBook.php';
require APP_PATH . '/Payables.php';
require APP_PATH . '/Budget.php';
require APP_PATH . '/Leave.php';
require APP_PATH . '/StaffDates.php';
require APP_PATH . '/OfficeNet.php';
require APP_PATH . '/Attendance.php';
require APP_PATH . '/Payroll.php';
require APP_PATH . '/Handover.php';
require APP_PATH . '/PriceTier.php';
require APP_PATH . '/Promotions.php';
require APP_PATH . '/AfterSale.php';
require APP_PATH . '/Contact.php';
require APP_PATH . '/Extend.php';
require APP_PATH . '/SavedViews.php';
require APP_PATH . '/CallLog.php';
require APP_PATH . '/StockTransfer.php';
require APP_PATH . '/RecurringTx.php';
require APP_PATH . '/Checklist.php';
require APP_PATH . '/Invoices.php';
require APP_PATH . '/CrossSell.php';
require APP_PATH . '/WhCheck.php';
require APP_PATH . '/PhoneHome.php';
require APP_PATH . '/Passkey.php';
require APP_PATH . '/Deliveries.php';
require APP_PATH . '/Regions.php';
require APP_PATH . '/SupplierScore.php';
require APP_PATH . '/Sources.php';
require APP_PATH . '/OrderDup.php';
require APP_PATH . '/Onboarding.php';
require APP_PATH . '/DataQuality.php';
require APP_PATH . '/Workload.php';
require APP_PATH . '/AssignBoard.php';
require APP_PATH . '/WorkKpi.php';
require APP_PATH . '/LateBoard.php';
require APP_PATH . '/Expiry.php';
require APP_PATH . '/TicketSla.php';
require APP_PATH . '/Recruiting.php';
require APP_PATH . '/OrderFlow.php';
require APP_PATH . '/OrderReturn.php';
require APP_PATH . '/Commission.php';
require APP_PATH . '/Returns.php';
require APP_PATH . '/Zalo.php';
require APP_PATH . '/CsZalo.php';
require APP_PATH . '/MediaTeam.php';
require APP_PATH . '/TikTokLive.php';
require APP_PATH . '/Knowledge.php';
require APP_PATH . '/Ideas.php';
require APP_PATH . '/Playbooks.php';
require APP_PATH . '/LinkReader.php';
require APP_PATH . '/Settings.php';
require APP_PATH . '/ui.php';
require APP_PATH . '/chibi.php';
require APP_PATH . '/Office.php';
require APP_PATH . '/DataCache.php';
require APP_PATH . '/Metrics.php';
require APP_PATH . '/ProfitRadar.php';
require APP_PATH . '/GmvPlan.php';
require APP_PATH . '/Prefs.php';
require APP_PATH . '/Game.php';
require APP_PATH . '/Lounge.php';
require APP_PATH . '/Shopee.php';
require APP_PATH . '/ShopeeAds.php';
require APP_PATH . '/ShopeeAffiliate.php';
require APP_PATH . '/TikTokShop.php';
require APP_PATH . '/TikTokAffiliate.php';
require APP_PATH . '/TikTokCreators.php';
require APP_PATH . '/KocFinder.php';
require APP_PATH . '/AffChannels.php';
require APP_PATH . '/TikTokAds.php';
require APP_PATH . '/Facebook.php';
require APP_PATH . '/CsInbox.php';
require APP_PATH . '/CsTikTok.php';
require APP_PATH . '/CsShopee.php';
require APP_PATH . '/CsFacebook.php';
require APP_PATH . '/FlashSale.php';
require APP_PATH . '/MarketProducts.php';
require APP_PATH . '/MarketAnalytics.php';
require APP_PATH . '/VideoReport.php';
require APP_PATH . '/NewVideos.php';
require APP_PATH . '/ShipPrint.php';
require APP_PATH . '/ShopHealth.php';
require APP_PATH . '/MarketWallet.php';
require APP_PATH . '/AutoSync.php';
require APP_PATH . '/CostRules.php';
require APP_PATH . '/ProductImages.php';
require APP_PATH . '/Avatar.php';
require APP_PATH . '/Launches.php';
require APP_PATH . '/Security.php';
require APP_PATH . '/RevLock.php';
require APP_PATH . '/ContentEngine.php';
require APP_PATH . '/VideoStore.php';
require APP_PATH . '/Backup.php';
require APP_PATH . '/ErrorLog.php';

load_env(BASE_PATH . '/.env');

date_default_timezone_set(env('APP_TIMEZONE', 'Asia/Ho_Chi_Minh'));

if (env('APP_ENV', 'production') !== 'local') {
    ini_set('display_errors', '0');
}

// Chạy bằng dòng lệnh (cron): không cần session/header.
if (PHP_SAPI === 'cli') {
    return;
}

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

session_name('ka_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// Header bảo mật cơ bản cho mọi trang.
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

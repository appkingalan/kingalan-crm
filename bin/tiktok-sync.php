<?php
declare(strict_types=1);

/**
 * Tự đồng bộ TikTok Shop (đơn, SKU, tiền về ví, làm mới token) + Quảng cáo GMV Max 3 ngày gần nhất.
 * Deploy tự cài crontab chạy file này mỗi 10 phút (user SSH). Có thể thêm tay ở aaPanel > Cron:
 *   /www/server/php/83/bin/php /www/wwwroot/app.kingalan.com.vn/bin/tiktok-sync.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/app/bootstrap.php';
set_time_limit(600);
// Phòng Live: nhắc ca sắp tới, báo ca chưa bắt đầu, nhắc bấm Kết thúc (chạy trước vì đồng bộ sàn có thể lâu)
try {
    foreach (LiveRoom::cron() as $line) {
        printf("[%s] Phòng Live: %s\n", date('Y-m-d H:i'), $line);
    }
} catch (Throwable $e) {
    printf("[%s] Phòng Live lỗi: %s\n", date('Y-m-d H:i'), $e->getMessage());
}
// Nhắc việc buổi sáng: việc đến hạn / quá hạn, phiếu CSKH quá hạn (mỗi người 1 thông báo gộp)
try {
    foreach (Reminders::cron() as $m) {
        printf("[%s] Nhắc việc: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Reminders: ' . $e->getMessage() . "\n");
}
// Khách nhắn chờ trả lời quá 20 phút (8h–22h, tối đa 1 lần / giờ) => báo người trực CSKH + quản lý
try {
    foreach (CsAlert::cron() as $m) {
        printf("[%s] Nhắc trả lời khách: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'CsAlert: ' . $e->getMessage() . "\n");
}

// Kênh aff: tới giờ đã đặt thì nhắc người quản lý kênh chưa đăng đủ video, gửi báo cáo ngày cho anh Hoàng
try {
    foreach (AffChannels::remindCron() as $m) {
        printf("[%s] Nhắc kênh aff: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'AffChannels: ' . $e->getMessage() . "\n");
}

// KPI tự tính thực đạt từ dữ liệu thật (30 phút/lần)
try {
    if ($n = KpiAuto::cron()) {
        printf("[%s] KPI tự động: cập nhật %d chỉ tiêu\n", date('Y-m-d H:i'), $n);
    }
    foreach (KpiAuto::paceCron() as $m) {
        printf("[%s] KPI chậm: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'KpiAuto: ' . $e->getMessage() . "\n");
}

// Nhắc lịch sắp tới (30 phút), KOL lên sóng (2 giờ), nhập kết quả KOL sau 1 ngày
try {
    foreach (Upcoming::cron() as $m) {
        printf("[%s] Nhắc lịch: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Upcoming: ' . $e->getMessage() . "\n");
}

// Sinh nhật nhân sự: sáng 8–12h báo cả công ty, nhắc quản trị trước 1 ngày
try {
    foreach (Birthdays::cron() as $m) {
        printf("[%s] Sinh nhật: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Birthdays: ' . $e->getMessage() . "\n");
}
// Văn hóa công ty: chào thành viên mới, chúc ngày lễ / ngày của công ty, nhắc quản trị trước 7 ngày
try {
    foreach (Culture::cron() as $m) {
        printf("[%s] Văn hóa công ty: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Culture: ' . $e->getMessage() . "\n");
}
// Hỏi thăm khách mua lần đầu 3–7 ngày sau khi giao: tạo việc cho người bán
try {
    foreach (AfterSale::cron() as $m) {
        printf("[%s] Hỏi thăm sau mua: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'AfterSale: ' . $e->getMessage() . "\n");
}
// Thu – chi cố định hằng tháng: tới ngày thì tạo phiếu chờ duyệt
try {
    foreach (RecurringTx::cron() as $m) {
        printf("[%s] Thu chi cố định: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'RecurringTx: ' . $e->getMessage() . "\n");
}
// "Khách hay mua kèm": dựng lại cặp sản phẩm mỗi ngày
try {
    CrossSell::cron();
} catch (Throwable $e) {
    fwrite(STDERR, 'CrossSell: ' . $e->getMessage() . "\n");
}
// Yêu cầu hỗ trợ quá hạn xử lý: báo người xử lý một lần
try {
    foreach (TicketSla::cron() as $m) {
        printf("[%s] Hỗ trợ: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'TicketSla: ' . $e->getMessage() . "\n");
}
// Mốc nhân sự: sắp hết thử việc (báo quản lý), kỷ niệm năm làm việc
try {
    foreach (StaffDates::cron() as $m) {
        printf("[%s] Mốc nhân sự: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'StaffDates: ' . $e->getMessage() . "\n");
}
// Cơ hội bán hàng cần chăm: sáng thứ Hai nhắc người phụ trách
try {
    foreach (Deals::cron() as $m) {
        printf("[%s] Cơ hội: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Deals: ' . $e->getMessage() . "\n");
}
// Báo cáo kinh doanh tuần: sáng thứ Hai gửi quản lý
try {
    foreach (WeeklySales::cron() as $m) {
        printf("[%s] Kinh doanh tuần: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'WeeklySales: ' . $e->getMessage() . "\n");
}
// Dữ liệu cần sửa: sáng thứ Hai gửi quản lý
try {
    foreach (DataQuality::cron() as $m) {
        printf("[%s] Dữ liệu cần sửa: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'DataQuality: ' . $e->getMessage() . "\n");
}
// Trễ hạn theo người: sáng thứ Hai gửi quản lý
try {
    foreach (LateBoard::cron() as $m) {
        printf("[%s] Trễ hạn tuần: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'LateBoard: ' . $e->getMessage() . "\n");
}
// Bảng điểm tuần: sáng thứ Hai gửi CEO
try {
    if ($m = Scorecard::cron()) {
        printf("[%s] Bảng điểm: %s\n", date('Y-m-d H:i'), $m);
    }
} catch (Throwable $e) {
    printf("[%s] Bảng điểm lỗi: %s\n", date('Y-m-d H:i'), $e->getMessage());
}
// Bộ não nội dung: đăng bài Fanpage tới giờ (chạy trước đồng bộ sàn cho đúng giờ), bình luận mới + AI soạn trả lời
try {
    foreach (ContentEngine::cron(90) as $line) {
        printf("[%s] Bộ não nội dung: %s\n", date('Y-m-d H:i'), $line);
    }
} catch (Throwable $e) {
    printf("[%s] Bộ não nội dung lỗi: %s\n", date('Y-m-d H:i'), $e->getMessage());
}
foreach (AutoSync::run(540, true) as $line) {
    printf("[%s] %s\n", date('Y-m-d H:i'), $line);
}
// Phân tích video TikTok: TikTok chốt thêm ngày mới thì lấy lại số từng video
try {
    set_time_limit(600);
    foreach (VideoReport::cron(240) as $line) {
        printf("[%s] %s\n", date('Y-m-d H:i'), $line);
    }
} catch (Throwable $e) {
    printf("[%s] Phân tích video lỗi: %s\n", date('Y-m-d H:i'), $e->getMessage());
}
// Chiến dịch chi nhiều mà ROI thấp trong ngày: báo chuông
try {
    foreach (TikTokAds::guardCron() as $line) {
        printf("[%s] %s\n", date('Y-m-d H:i'), $line);
    }
} catch (Throwable $e) {
    printf("[%s] Canh tiền quảng cáo lỗi: %s\n", date('Y-m-d H:i'), $e->getMessage());
}
// Canh video mới của sản phẩm sắp chạy quảng cáo (báo chuông khi có video, kể cả chưa có đơn)
try {
    foreach (NewVideos::cron() as $line) {
        printf("[%s] %s\n", date('Y-m-d H:i'), $line);
    }
} catch (Throwable $e) {
    printf("[%s] Canh video mới lỗi: %s\n", date('Y-m-d H:i'), $e->getMessage());
}
// Bộ não nội dung: sáng thứ Hai tự ra lệnh chiến dịch tuần mới (nếu bật)
try {
    if ($line = ContentEngine::weeklyCron()) {
        printf("[%s] %s\n", date('Y-m-d H:i'), $line);
    }
} catch (Throwable $e) {
    printf("[%s] Bộ não nội dung tuần lỗi: %s\n", date('Y-m-d H:i'), $e->getMessage());
}
// Trung tâm bảo mật: phiên live TikTok ngoài lịch Phòng Live => báo động quản trị
try {
    if ($line = Security::cronLives()) {
        printf("[%s] %s\n", date('Y-m-d H:i'), $line);
    }
} catch (Throwable $e) {
    printf("[%s] Bảo mật lỗi: %s\n", date('Y-m-d H:i'), $e->getMessage());
}
// AI AGENT KA: báo cáo sáng cho CEO (8:00) + quét đối thủ hằng ngày
try {
    if ($line = Agents::dailyCron()) {
        printf("[%s] %s\n", date('Y-m-d H:i'), $line);
    }
} catch (Throwable $e) {
    printf("[%s] Agent báo cáo lỗi: %s\n", date('Y-m-d H:i'), $e->getMessage());
}
// Điền giá trị đơn cho đơn cũ (chỉ lần đầu) + dọn số quảng cáo tạm quá 14 ngày
try {
    if ($n = Metrics::fillValues(time() + 120)) {
        printf("[%s] Điền giá trị đơn: %d\n", date('Y-m-d H:i'), $n);
    }
    if (TikTokAds::configured() && $n = TikTokAds::pruneCache()) {
        printf("[%s] Dọn số quảng cáo tạm: %d\n", date('Y-m-d H:i'), $n);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'FillValues: ' . $e->getMessage() . "\n");
}
// Vừa có số mới: tính sẵn các trang nặng để người mở đầu tiên không phải chờ (DataCache)
try {
    DataCache::prune();
    foreach (['p=tong-quan', 'p=bao-cao', 'p=kol-koc', 'p=hoa-hong'] as $u) {
        exec('timeout 60 ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/page-check.php') . ' --mot ' . escapeshellarg($u) . ' >/dev/null 2>&1');
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'DataCache: ' . $e->getMessage() . "\n");
}
// Sao lưu cơ sở dữ liệu mỗi đêm sau 2h (chạy cuối cùng để không làm chậm nhắc việc và đồng bộ)
try {
    foreach (Backup::cron() as $line) {
        printf("[%s] Sao lưu: %s\n", date('Y-m-d H:i'), $line);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Backup: ' . $e->getMessage() . "\n");
}

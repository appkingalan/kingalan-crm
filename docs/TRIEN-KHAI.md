# Tài liệu triển khai KING ALAN AI OS

Ứng dụng chạy tại https://app.kingalan.com.vn trên VPS aaPanel (PHP 8.3, MySQL). Mã nguồn: repo GitHub `appkingalan/kingalan-crm` (repo **công khai**: không bao giờ đưa mật khẩu, khoá API vào repo).

## 1. Cách code lên máy chủ

1. Mỗi thay đổi đi qua một Pull Request. GitHub Actions chạy kiểm thử tự động (`.github/workflows/test.yml`, MySQL 8 + `tests/run.sh`). Kiểm thử phải đạt mới gộp.
2. Gộp vào nhánh `main` → workflow `Deploy to VPS` (`.github/workflows/deploy.yml`) SSH vào VPS bằng user `ubuntu`, rồi trong `/www/wwwroot/app.kingalan.com.vn`:
   - `git fetch` + `git reset --hard origin/main` (không đụng tới các file không theo dõi: `.env`, `storage/`, `.user.ini`);
   - tạo `storage/uploads` (tệp đính kèm) nếu chưa có;
   - `composer install --no-dev` (thư viện Anthropic cho KA AI; tự tải composer.phar nếu máy chủ chưa có).
3. Lỗi deploy hiện ở tab Actions của repo, kèm giải thích tiếng Việt (`::error::`).
4. Chạy lại deploy bằng tay: Actions → Deploy to VPS → Run workflow.

Secrets của repo (Settings → Secrets and variables → Actions): `VPS_HOST`, `VPS_USER` (= `ubuntu`), `VPS_SSH_KEY` (private key `~/.ssh/github_actions` của ubuntu), `VPS_PORT` (bỏ trống nếu 22).

## 2. Cấu hình máy chủ (`.env`)

File `/www/wwwroot/app.kingalan.com.vn/.env` (cùng cấp thư mục `public`, sửa bằng File Manager của aaPanel). Mẫu: `.env.example`.

| Khoá | Dùng cho | Bắt buộc |
|---|---|---|
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Cơ sở dữ liệu MySQL. `DB_PASSWORD` cũng là mã xác nhận khi tạo tài khoản quản trị đầu tiên (`/?p=setup`). | Có |
| `APP_URL`, `APP_TIMEZONE` | Địa chỉ web (mặc định https://app.kingalan.com.vn), múi giờ (mặc định Asia/Ho_Chi_Minh). | Không |
| `ANTHROPIC_API_KEY` | KA AI (mô hình Claude `claude-opus-5-5`). Thiếu khoá: KA AI báo "chưa kết nối" và chỉ trả lời bằng số liệu có sẵn. | Không |
| `SHOPEE_PARTNER_ID`, `SHOPEE_PARTNER_KEY`, `SHOPEE_ENV` | Kết nối Shopee. | Không |
| `TIKTOK_APP_KEY`, `TIKTOK_APP_SECRET`, `TIKTOK_SERVICE_ID`, `TIKTOK_AUTH_URL` | Kết nối TikTok Shop. | Không |
| `TIKTOK_NEW_APP_KEY`, `TIKTOK_NEW_APP_SECRET`, `TIKTOK_NEW_SERVICE_ID`, `TIKTOK_NEW_AUTH_URL` | App TikTok Shop mới sẽ thay app cũ. Giữ nguyên khoá cũ ở trên, vào trang TikTok Shop bấm "Đổi sang app mới". | Không |
| `TIKTOK_ADS_APP_ID`, `TIKTOK_ADS_SECRET` | Quảng cáo TikTok GMV Max (app TikTok Marketing API riêng trên business-api.tiktok.com, Advertiser redirect URL `https://app.kingalan.com.vn/tiktok-ads-callback.php`, quyền Ad Account Management, Ads Management, Reporting, GMV Max). | Không |
| `TURN_URLS`, `TURN_SECRET` | Gọi điện / họp nhóm qua được mạng chặn kết nối thẳng. Chạy một lần bằng root: `bash bin/cai-turn.sh` (cài coturn trên VPS, tự điền 2 khoá; mở cổng 3478 TCP+UDP và 49160-49400 UDP). | Không |
| `STUN_URLS` | Máy chủ STUN cho cuộc gọi (mặc định của Google; chỉ dò địa chỉ mạng, không đi qua hình / tiếng). | Không |
| `KA_ADMIN_*` | Tài khoản dự phòng khi chưa có cơ sở dữ liệu. | Không |

Sửa `.env` xong không cần deploy lại; lần tải trang sau sẽ dùng giá trị mới.

## 3. Cơ sở dữ liệu và an toàn dữ liệu

- Bảng `ka_*` tự tạo / tự thêm cột theo `app/entities.php` (lần đầu có người mở web sau mỗi lần deploy). Mã lược đồ lưu ở bảng `ka_schema`.
- **Xoá dữ liệu trên giao diện không xoá hẳn**: dòng dữ liệu, bình luận và tệp đính kèm được chuyển vào bảng `ka_trash` (trang Thùng rác) và khôi phục được.
- **Trước mọi lần sửa cấu trúc bảng (ALTER)**, hệ thống tự chép bảng sang bảng sao lưu `bak_<tên bảng>_<ngày giờ>` (`Records::backup()`). Không bao giờ xoá cột hay bảng cũ.
- Tệp đính kèm nằm ở `storage/uploads/` trên máy chủ (không nằm trong Git).
- **Sao lưu tự động mỗi đêm** (`app/Backup.php`, cron 10 phút tự chạy sau 2 giờ sáng): toàn bộ CSDL ra tệp `.sql.gz` trong `~/ka-backup` của user cài cron (đổi bằng `BACKUP_DIR` trong `.env`), ngoài thư mục web, chỉ user đó đọc được. Mỗi bản được khôi phục thử vào bảng tạm `zz_thu_sao_luu_*` và so từng bảng; khớp mới dọn bản cũ (giữ 14 ngày + 6 tháng). Kèm khoá Kho mật khẩu `vault-*.key` (web gói bằng khoá công khai `storage/sao-luu.pub` để cron chép được, `khoa-rieng.pem` trong thư mục sao lưu dùng để mở). Không gồm bảng `bak_*` và tệp trong `storage/uploads/`. Tình trạng hiện ở Cài đặt hệ thống, lỗi thì báo quản trị.
- **Khôi phục cả CSDL**: tạo CSDL trống ở aaPanel, SSH bằng user cài cron rồi chạy `php bin/backup.php --danh-sach` và `php bin/backup.php --khoi-phuc TEP --vao TEN_CSDL_MOI`. Lệnh từ chối CSDL đang có bảng. Kiểm tra xong thì đổi `DB_DATABASE` trong `.env`. Nếu mất `storage/vault.key`: chép lại từ tệp `vault-*.key`.
- Bản sao lưu nằm cùng máy chủ nên không cứu được khi hỏng cả VPS: nên bật thêm sao lưu của aaPanel ra nơi khác, gồm cả `storage/`.
- Khôi phục một bảng từ bản sao lưu (trong phpMyAdmin): `RENAME TABLE ka_x TO ka_x_hong, bak_ka_x_YYYYMMDD_HHMMSS TO ka_x;`.

## 4. Lịch chạy tự động (cron) cho TMĐT

aaPanel → Cron → Add Cron, loại Shell Script, mỗi 30 phút:

```
/www/server/php/83/bin/php /www/wwwroot/app.kingalan.com.vn/bin/shopee-sync.php
/www/server/php/83/bin/php /www/wwwroot/app.kingalan.com.vn/bin/tiktok-sync.php
```

Hai lệnh đồng bộ đơn, sản phẩm và làm mới token của các shop đã kết nối. Lệnh TikTok cũng lấy luôn chiến dịch và số liệu quảng cáo GMV Max 3 ngày gần nhất (nếu đã kết nối tài khoản quảng cáo).

## 5. Tài khoản lần đầu

1. Mở `/?p=setup` (chỉ hiện khi chưa có tài khoản nào), nhập tên, mật khẩu và mã xác nhận = `DB_PASSWORD`.
2. Hệ thống tự tạo 9 phòng ban, 15 nhân sự theo spec V2.0 và tài khoản `ka001` … `ka014` (mật khẩu ngẫu nhiên). Tài khoản CEO (KA000) gắn với quản trị đầu tiên.
3. Vào Cài đặt hệ thống → Tài khoản & phân quyền → "Tạo link kích hoạt cho tất cả", gửi link cho từng người để họ tự đặt mật khẩu.

**Quản trị quên mật khẩu:** aaPanel → Terminal, chạy `bash /www/wwwroot/app.kingalan.com.vn/bin/dat-lai-mat-khau.sh`, gõ tên đăng nhập rồi mật khẩu mới (không hiện ra màn hình). Mọi máy của tài khoản đó bị đăng xuất. Nhân viên quên mật khẩu thì quản trị đặt lại ở Tài khoản & phân quyền.

## 6. Kiểm thử

- Tự động trên mỗi Pull Request (GitHub Actions).
- Chạy trên máy: tạo CSDL trống rồi `DB_DATABASE=... DB_USERNAME=... DB_PASSWORD=... bash tests/run.sh` (không chạy được khi thư mục có file `.env`, để tránh đụng dữ liệu thật).
- Kiểm thử gồm: tạo dữ liệu ở mọi phân hệ, phân quyền, đơn hàng trừ kho, thu tiền, phê duyệt theo hạn mức, nâng cấp lược đồ có sao lưu, đăng xuất / đăng nhập lại vẫn còn dữ liệu, không trang nào còn số mẫu.

## 7. Cấu trúc mã

- `public/index.php`: điều hướng `/?p=trang`. Thư mục web chỉ là `public/` (aaPanel: Running directory = `/public`).
- `app/entities.php`: định nghĩa các loại dữ liệu; `app/Records.php`: lưu, tìm, lọc, phân trang, tạo bảng; `app/Hooks.php`: nghiệp vụ tự động; `app/Live.php`: số liệu cho các trang tổng quan và báo cáo; `app/Perm.php`: phân quyền.
- `app/Ai.php`, `app/Ideas.php`: KA AI và luồng Ý tưởng → Kế hoạch → Dự án.
- `app/guide.php`: nội dung hướng dẫn sử dụng (trang `/?p=huong-dan`); xuất ra `docs/HUONG-DAN-SU-DUNG.md` bằng `php bin/guide-md.php > docs/HUONG-DAN-SU-DUNG.md`.
- Giao diện: `app/views/`, `public/assets/` (văn phòng 3D: `public/assets/js/office.js`).

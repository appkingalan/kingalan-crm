# kingalan-crm

KING ALAN AI OS (PHP 8.3, MySQL) chạy tại https://app.kingalan.com.vn trên VPS aaPanel.

- **Tài liệu triển khai** (deploy, `.env`, sao lưu, cron, kiểm thử): [docs/TRIEN-KHAI.md](docs/TRIEN-KHAI.md)
- **Hướng dẫn sử dụng từng phân hệ**: [docs/HUONG-DAN-SU-DUNG.md](docs/HUONG-DAN-SU-DUNG.md), cũng có trong ứng dụng ở Cài đặt hệ thống → Hướng dẫn sử dụng (`/?p=huong-dan`).

Phần dưới là ghi chú của bản đầu tiên (giữ lại để tham khảo).

CRM King Alan (PHP 8.3) chạy tại https://app.kingalan.com.vn trên VPS aaPanel.

## KING ALAN AI OS – Văn phòng ảo 3D

Bản đầu tiên gồm:

- **Đăng nhập** (tài khoản quản trị khai báo trong `.env` trên server, có CSRF và khoá 5 phút sau 5 lần sai).
- **Văn phòng ảo 3D** (trang chủ): văn phòng isometric vẽ bằng SVG, không cần thư viện ngoài. Nhấp sàn để nhân vật của bạn đi tới (tự tìm đường tránh tường, bàn ghế), nhấp phòng/nhãn phòng để mở bảng thông tin và "Vào phòng", nhấp nhân vật để xem tên/vai trò. Kéo để di chuyển góc nhìn, cuộn chuột hoặc nút +/− để phóng to.
- **Khung giao diện**: thanh trên (Văn phòng ảo 3D, Công việc, Dự án, Trò chuyện, KA AI, Báo cáo, Ứng dụng), thanh bên 13 phân hệ, thanh dưới (Chat nội bộ … KA Kết nối … Hỗ trợ), lịch hôm nay, thẻ trợ lý KA AI.
- **23 trang phân hệ** với **dữ liệu mẫu** (có nhãn "Dữ liệu mẫu"); nội dung nằm trong `app/pages.php`, sẽ thay bằng dữ liệu thật khi nối MySQL.
- **KA AI**: khung trò chuyện với câu trả lời mẫu, chưa nối mô hình AI.

### Tạo tài khoản đăng nhập trên VPS

Tạo file `/www/wwwroot/app.kingalan.com.vn/.env` (cùng cấp thư mục `public`, có thể dùng File Manager của aaPanel) theo mẫu `.env.example`, tối thiểu:

```
KA_ADMIN_USER=hoang
KA_ADMIN_NAME="CEO Hoàng"
KA_ADMIN_PASSWORD_HASH=<mã băm>
```

Tạo mã băm: `php -r 'echo password_hash("MatKhauCuaAnh", PASSWORD_DEFAULT), PHP_EOL;'`. Có thể tạm dùng `KA_ADMIN_PASSWORD=...` (mật khẩu thường) nếu chưa tạo được mã băm.

### Chạy thử trên máy

```
php -S 127.0.0.1:8080 -t public
```

## Cấu trúc

- `public/` – thư mục web công khai (aaPanel: Running directory = `/public`). Mọi thứ ngoài thư mục này (kể cả `.git`, `.env`, `app/`) không truy cập được từ trình duyệt.
  - `index.php` – điều hướng trang (`/?p=ten-trang`, không cần cấu hình rewrite của nginx).
  - `assets/css/app.css`, `assets/js/app.js` – giao diện chung; `assets/js/office.js` – văn phòng 3D; `assets/img/` – logo KING ALAN GROUP, Q.P Cosmétique, ALAN Farm.
- `app/` – code PHP: `bootstrap.php`, `helpers.php`, `Auth.php`, `navigation.php` (menu + danh sách phòng), `pages.php` (nội dung trang), `icons.php`, `views/`.
- `.github/workflows/deploy.yml` – mỗi lần push lên `main`, GitHub Actions SSH vào VPS và chạy `git fetch` + `git reset --hard origin/main` trong `/www/wwwroot/app.kingalan.com.vn`.
- `.env.example` – mẫu cấu hình. File `.env` thật chỉ nằm trên server, không đưa lên GitHub.

## Secrets cần khai báo (Settings → Secrets and variables → Actions)

| Tên | Giá trị |
|---|---|
| `VPS_HOST` | `103.82.32.70` |
| `VPS_USER` | `ubuntu` (kết quả lệnh `whoami` trên VPS) |
| `VPS_PORT` | cổng SSH (bỏ trống nếu là 22) |
| `VPS_SSH_KEY` | private key `~/.ssh/github_actions` tạo trên VPS |

Chạy lại deploy bằng tay: tab **Actions → Deploy to VPS → Run workflow**.
